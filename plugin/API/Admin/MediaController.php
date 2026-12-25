<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Services\AuditService;
use SimpleOfferwall\Support\ApiException;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * WordPress media library access for the admin SPA (offerwall logos, etc.).
 * The standalone admin authenticates with plugin tokens, not a WP session, so wp.media cannot be used there:
 * these endpoints list and upload image attachments behind AdminGate instead.
 */
class MediaController extends BaseController
{
  /** Raster images only: SVG can carry scripts. */
  private const MIMES = [
    'jpg|jpeg|jpe' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
  ];

  public function index()
  {
    return $this->run(function () {
      [$page, $per] = $this->page();
      $per = min(60, $per);
      $q = new \WP_Query([
        'post_type' => 'attachment',
        'post_status' => 'inherit',
        'post_mime_type' => array_values(self::MIMES),
        's' => sanitize_text_field((string) $this->param('search', '')),
        'posts_per_page' => $per,
        'paged' => $page,
        'orderby' => 'date',
        'order' => 'DESC',
        'no_found_rows' => false,
      ]);
      return [
        'items' => array_map([self::class, 'toPublic'], $q->posts),
        'total' => (int) $q->found_posts,
        'page' => $page,
        'per_page' => $per,
      ];
    });
  }

  public function upload()
  {
    return $this->run(function () {
      $files = $this->request->get_file_params();
      if (empty($files['file']) || !is_array($files['file'])) {
        throw new ApiException('ow_earn_reward_no_file', 'Choose an image to upload.', 422);
      }
      $file = $files['file'];
      if (!empty($file['error'])) {
        throw new ApiException('ow_earn_reward_upload_failed', 'The upload failed (PHP error ' . (int) $file['error'] . ').', 422);
      }
      $check = wp_check_filetype_and_ext((string) $file['tmp_name'], (string) $file['name'], self::MIMES);
      if (empty($check['type']) || !in_array($check['type'], self::MIMES, true)) {
        throw new ApiException('ow_earn_reward_invalid_image', 'Only JPG, PNG, GIF and WebP images can be uploaded.', 422);
      }
      require_once ABSPATH . 'wp-admin/includes/file.php';
      require_once ABSPATH . 'wp-admin/includes/media.php';
      require_once ABSPATH . 'wp-admin/includes/image.php';
      $id = media_handle_upload('file', 0, [], ['test_form' => false, 'mimes' => self::MIMES]);
      if (is_wp_error($id)) {
        throw new ApiException('ow_earn_reward_upload_failed', esc_html($id->get_error_message()), 422);
      }
      AuditService::log('media_uploaded', 'attachment', (int) $id, ['name' => sanitize_file_name((string) $file['name'])]);
      return $this->response(self::toPublic(get_post($id)), 201);
    });
  }

  private static function toPublic(\WP_Post $p): array
  {
    $thumb = wp_get_attachment_image_src($p->ID, 'thumbnail');
    $meta = wp_get_attachment_metadata($p->ID) ?: [];
    return [
      'id' => (int) $p->ID,
      'title' => get_the_title($p),
      'filename' => wp_basename((string) get_attached_file($p->ID)),
      'url' => (string) wp_get_attachment_url($p->ID),
      'thumb' => $thumb ? (string) $thumb[0] : (string) wp_get_attachment_url($p->ID),
      'width' => (int) ($meta['width'] ?? 0),
      'height' => (int) ($meta['height'] ?? 0),
      'mime' => (string) $p->post_mime_type,
      'date' => (string) $p->post_date,
    ];
  }
}
