<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Models\Payouts;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Services\GiftCardService;
use SimpleOfferwall\Services\PayoutService;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; the admin payout queue must show live data

class PayoutsController extends BaseController
{
  public function index()
  {
    return $this->run(function () {
      global $wpdb;
      [$page, $per] = $this->page();
      $t = Payouts::t();
      $where = '1=1';
      $args = [];
      $statuses = array_filter(array_map('sanitize_key', explode(',', (string) $this->param('status', ''))));
      if ($statuses && !in_array('all', $statuses, true)) {
        $where .= ' AND p.status IN (' . implode(',', array_fill(0, count($statuses), '%s')) . ')';
        $args = array_merge($args, $statuses);
      }
      if ($m = sanitize_key((string) $this->param('method', ''))) {
        $where .= ' AND p.method = %s';
        $args[] = $m;
      }
      if ($uid = $this->int('user_id')) {
        $where .= ' AND p.user_id = %d';
        $args[] = $uid;
      }
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is built from fixed SQL with %s/%d placeholders only
      $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i p WHERE {$where}", $t, ...$args));
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is built from fixed SQL with %s/%d placeholders only
      $rows = $wpdb->get_results($wpdb->prepare("SELECT p.*, u.email, u.status AS user_status FROM %i p LEFT JOIN %i u ON u.id = p.user_id WHERE {$where} ORDER BY p.id DESC LIMIT %d OFFSET %d", $t, Users::t(), ...array_merge($args, [$per, ($page - 1) * $per]))) ?: [];
      return [
        'items' => array_map(fn($r) => PayoutService::toPublic(Payouts::hydrate($r), false) + ['user_id' => (int) $r->user_id, 'email' => $r->email, 'user_status' => $r->user_status, 'processor_note' => $r->processor_note], $rows),
        'total' => $total,
        'page' => $page,
        'per_page' => $per,
      ];
    });
  }

  public function approve()
  {
    return $this->run(fn() => PayoutService::toPublic(PayoutService::approve($this->int('id')), false));
  }

  public function reject()
  {
    return $this->run(fn() => PayoutService::toPublic(PayoutService::reject($this->int('id'), (string) ($this->body()['reason'] ?? '')), false));
  }

  public function markPaid()
  {
    return $this->run(function () {
      $in = $this->body();
      return PayoutService::toPublic(PayoutService::markPaid($this->int('id'), isset($in['external_payout_id']) ? sanitize_text_field((string) $in['external_payout_id']) : null, isset($in['note']) ? sanitize_text_field((string) $in['note']) : null), false);
    });
  }

  public function paypalExport()
  {
    return $this->run(fn() => PayoutService::paypalCsv(array_map('intval', (array) ($this->body()['ids'] ?? []))));
  }

  public function giftCards()
  {
    return $this->run(fn() => ['inventory' => GiftCardService::inventory(), 'brands' => \SimpleOfferwall\Support\Settings::get('gift_card_brands', [])]);
  }

  public function importGiftCards()
  {
    return $this->run(function () {
      $in = $this->body();
      $csv = (string) ($in['csv'] ?? '');
      $files = $this->request->get_file_params();
      if ($csv === '' && !empty($files['file']['tmp_name']) && is_uploaded_file($files['file']['tmp_name'])) {
        $csv = (string) file_get_contents($files['file']['tmp_name']);
      }
      return GiftCardService::import($csv, isset($in['brand']) ? sanitize_key((string) $in['brand']) : null, isset($in['face_value_usd']) ? (float) $in['face_value_usd'] : null);
    });
  }
}
