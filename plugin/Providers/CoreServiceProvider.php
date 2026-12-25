<?php

namespace SimpleOfferwall\Providers;

use SimpleOfferwall\Support\Crypto;
use SimpleOfferwall\Support\Mailer;
use SimpleOfferwall\WPBones\Support\ServiceProvider;

if (!defined('ABSPATH')) {
  exit();
}

/** Mail queue worker, REST CORS/auth headers, admin notices. */
class CoreServiceProvider extends ServiceProvider
{
  public function register()
  {
    add_action(Mailer::HOOK, [Mailer::class, 'send'], 10, 3);

    // let the SPA send Authorization / X-Client-Hints through the REST API
    add_filter('rest_allowed_cors_headers', fn($h) => array_merge($h, ['X-Client-Hints', 'X-SOW-Token']));

    // never cache our REST responses (balances, tokens)
    add_filter('rest_post_dispatch', function ($response, $server, $request) {
      if (str_starts_with($request->get_route(), '/simpleofferwall/v1') && $response instanceof \WP_REST_Response) {
        $response->header('Cache-Control', 'no-store, private');
      }
      return $response;
    }, 10, 3);

    add_action('admin_notices', function () {
      if (!current_user_can('manage_options') || !Crypto::usingFallbackKey()) {
        return;
      }
      $screen = function_exists('get_current_screen') ? get_current_screen() : null;
      // our own pages show the warning inside the admin SPA
      if (!$screen || $screen->id !== 'plugins') {
        return;
      }
      echo '<div class="notice notice-warning"><p><strong>SimpleOfferwall:</strong> '
        . esc_html__('Secrets are encrypted with a key stored in the database. For better security add OW_EARN_REWARD_ENCRYPTION_KEY to wp-config.php (generate one with vendor/bin/generate-defuse-key) — existing secrets must then be re-entered.', 'simple-offerwall-earn-rewards')
        . '</p></div>';
    });
  }
}
