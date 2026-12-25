<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Services\AuditService;
use SimpleOfferwall\Support\ApiException;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; admin CRUD must always read fresh rows

/** Admin CRUD for bonus codes + leaderboard payout history. */
class BonusCodesController extends BaseController
{
  private function t(): string
  {
    return simpleofferwall_table('bonus_codes');
  }

  public function index()
  {
    return $this->run(function () {
      global $wpdb;
      return ['items' => $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC LIMIT 500', $this->t())) ?: []];
    });
  }

  private function validated(array $in, bool $create): array
  {
    $d = [];
    if ($create || isset($in['code'])) {
      $code = strtoupper(trim((string) ($in['code'] ?? '')));
      if (!preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) {
        throw new ApiException('ow_earn_reward_invalid_code', 'Code: 3–40 letters, digits, dashes or underscores.', 422);
      }
      $d['code'] = $code;
    }
    if ($create || isset($in['reward_coins'])) {
      $r = (int) ($in['reward_coins'] ?? 0);
      if ($r <= 0 || $r > 10000000) {
        throw new ApiException('ow_earn_reward_invalid_reward', 'Reward must be a positive number of coins.', 422);
      }
      $d['reward_coins'] = $r;
    }
    if (array_key_exists('max_uses', $in)) {
      $d['max_uses'] = $in['max_uses'] === null || $in['max_uses'] === '' ? null : max(1, (int) $in['max_uses']);
    }
    if (array_key_exists('min_lifetime_coins', $in)) {
      $d['min_lifetime_coins'] = max(0, (int) $in['min_lifetime_coins']);
    }
    if (array_key_exists('expires_at', $in)) {
      $d['expires_at'] = $in['expires_at'] ? gmdate('Y-m-d H:i:s', strtotime((string) $in['expires_at'])) : null;
    }
    if (array_key_exists('is_active', $in)) {
      $d['is_active'] = $in['is_active'] ? 1 : 0;
    }
    if (array_key_exists('note', $in)) {
      $d['note'] = mb_substr(sanitize_text_field((string) $in['note']), 0, 191) ?: null;
    }
    return $d;
  }

  public function create()
  {
    return $this->run(function () {
      global $wpdb;
      $d = $this->validated($this->body(), true) + ['is_active' => 1, 'created_at' => current_time('mysql')];
      if ($wpdb->get_var($wpdb->prepare('SELECT 1 FROM %i WHERE code = %s', $this->t(), $d['code']))) {
        throw new ApiException('ow_earn_reward_code_exists', 'That code already exists.', 409);
      }
      $wpdb->insert($this->t(), $d);
      AuditService::log('bonus_code_created', 'bonus_code', (int) $wpdb->insert_id, $d);
      return $this->response($wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $this->t(), $wpdb->insert_id)), 201);
    });
  }

  public function update()
  {
    return $this->run(function () {
      global $wpdb;
      $id = $this->int('id');
      if (!$wpdb->get_var($wpdb->prepare('SELECT 1 FROM %i WHERE id = %d', $this->t(), $id))) {
        throw new ApiException('ow_earn_reward_not_found', 'Code not found', 404);
      }
      $d = $this->validated($this->body(), false);
      unset($d['code']);
      if ($d) {
        $wpdb->update($this->t(), $d, ['id' => $id]);
      }
      AuditService::log('bonus_code_updated', 'bonus_code', $id, $d);
      return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $this->t(), $id));
    });
  }

  public function delete()
  {
    return $this->run(function () {
      global $wpdb;
      $id = $this->int('id');
      $wpdb->delete($this->t(), ['id' => $id]);
      AuditService::log('bonus_code_deleted', 'bonus_code', $id);
      return ['ok' => true];
    });
  }

  public function leaderboardPayouts()
  {
    return $this->run(function () {
      global $wpdb;
      return ['items' => $wpdb->get_results($wpdb->prepare('SELECT p.*, u.email FROM %i p LEFT JOIN %i u ON u.id = p.user_id ORDER BY p.id DESC LIMIT 300', simpleofferwall_table('leaderboard_payouts'), simpleofferwall_table('users'))) ?: []];
    });
  }
}
