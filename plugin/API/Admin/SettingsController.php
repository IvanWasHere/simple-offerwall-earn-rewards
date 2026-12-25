<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Models\Transactions;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Services\AuditService;
use SimpleOfferwall\Services\ThemeService;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\ExternalIdentifier;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; one-off bulk rewrite of external identifiers

class SettingsController extends BaseController
{
  public function show()
  {
    return $this->run(fn() => Settings::masked() + ['_meta' => [
      'prefix_locked' => Transactions::anyExist(),
      'using_fallback_key' => \SimpleOfferwall\Support\Crypto::usingFallbackKey(),
      'user_url' => home_url(Settings::userBase()),
      'admin_url' => home_url(Settings::adminBase()),
      'delete_on_uninstall_armed' => get_option('simpleofferwall_delete_data_on_uninstall') === 'DELETE',
    ]]);
  }

  public function update()
  {
    return $this->run(function () {
      $in = $this->body();
      unset($in['_meta'], $in['active_theme']);
      $allowed = array_keys(Settings::defaults());
      $in = array_intersect_key($in, array_flip($allowed));
      $old = Settings::all();

      if (isset($in['external_identifier_prefix']) && $in['external_identifier_prefix'] !== $old['external_identifier_prefix']) {
        $prefix = strtolower((string) $in['external_identifier_prefix']);
        if (!ExternalIdentifier::isValidPrefix($prefix)) {
          throw new ApiException('ow_earn_reward_invalid_prefix', 'The prefix must be exactly 5 letters or digits.', 422);
        }
        if (Transactions::anyExist()) {
          throw new ApiException('ow_earn_reward_prefix_locked', 'The prefix cannot change once transactions exist: it would break attribution of conversions already sent.', 409);
        }
        $in['external_identifier_prefix'] = $prefix;
      }
      foreach (['user_endpoint', 'admin_endpoint'] as $ep) {
        if (isset($in[$ep])) {
          $v = '/' . trim(preg_replace('#[^a-z0-9/_-]#i', '', (string) $in[$ep]), '/');
          if ($v === '/' || str_starts_with($v, '/wp-')) {
            throw new ApiException('ow_earn_reward_invalid_endpoint', esc_html("Invalid {$ep}."), 422);
          }
          $in[$ep] = $v;
        }
      }
      foreach (['reward_share_pct' => [0, 100], 'min_payout_usd' => [0, 100000], 'max_payout_usd' => [0, 100000], 'shoutbox_min_days' => [0, 365], 'shoutbox_rate_per_hour' => [1, 100], 'shoutbox_max_length' => [1, 280], 'session_days' => [1, 365], 'usd_to_currency_rate' => [0.0001, 1000000]] as $k => [$min, $max]) {
        if (isset($in[$k]) && (!is_numeric($in[$k]) || $in[$k] < $min || $in[$k] > $max)) {
          throw new ApiException('ow_earn_reward_invalid_setting', esc_html("{$k} must be between {$min} and {$max}."), 422);
        }
      }
      if (isset($in['shoutbox_min_lifetime_earned_usd']) && (float) $in['shoutbox_min_lifetime_earned_usd'] < 0) {
        throw new ApiException('ow_earn_reward_invalid_setting', 'shoutbox_min_lifetime_earned_usd must be ≥ 0.', 422);
      }
      if (isset($in['trusted_proxy_header']) && !in_array($in['trusted_proxy_header'], ['', 'HTTP_X_FORWARDED_FOR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP'], true)) {
        throw new ApiException('ow_earn_reward_invalid_setting', 'Unsupported proxy header.', 422);
      }
      if (array_key_exists('faq_items', $in)) {
        foreach (is_array($in['faq_items']) ? $in['faq_items'] : [] as $i => $item) {
          if (is_array($item) && mb_strlen(trim((string) ($item['answer'] ?? ''))) > Settings::FAQ_ANSWER_MAX) {
            throw new ApiException('ow_earn_reward_invalid_setting', esc_html(sprintf('FAQ question %d: the answer is longer than %d characters.', $i + 1, Settings::FAQ_ANSWER_MAX)), 422);
          }
        }
        $in['faq_items'] = Settings::sanitizeFaq($in['faq_items']);
      }
      if (array_key_exists('footer_links', $in)) {
        $in['footer_links'] = Settings::sanitizeFooterLinks($in['footer_links']);
      }
      if (isset($in['velocity'])) {
        if (!is_array($in['velocity'])) {
          throw new ApiException('ow_earn_reward_invalid_setting', 'Invalid velocity limits.', 422);
        }
        $known = array_keys((array) Settings::defaults()['velocity']);
        $clean = [];
        foreach ($in['velocity'] as $k => $v) {
          if (!in_array($k, $known, true)) {
            continue;
          }
          if (!is_numeric($v) || (int) $v < 0 || (int) $v > 100000) {
            throw new ApiException('ow_earn_reward_invalid_setting', esc_html("{$k} must be a whole number of 0 or more (0 = no limit)."), 422);
          }
          $clean[$k] = (int) $v;
        }
        $in['velocity'] = $clean + (array) $old['velocity'];
      }
      if (array_key_exists('footer_brand_html', $in)) {
        if (mb_strlen((string) $in['footer_brand_html']) > Settings::FOOTER_BRAND_MAX) {
          throw new ApiException('ow_earn_reward_invalid_setting', 'The footer text is too long.', 422);
        }
        $in['footer_brand_html'] = Settings::sanitizeFooterBrand($in['footer_brand_html']);
      }
      if (isset($in['footer_links_title'])) {
        $in['footer_links_title'] = mb_substr(trim(sanitize_text_field((string) $in['footer_links_title'])), 0, 40);
      }
      $new = Settings::update($in);
      if ($new['external_identifier_prefix'] !== $old['external_identifier_prefix']) {
        global $wpdb;
        $wpdb->query($wpdb->prepare("UPDATE %i SET external_identifier = CONCAT(%s, '-', id)", Users::t(), $new['external_identifier_prefix']));
      }
      if ($new['user_endpoint'] !== $old['user_endpoint'] || $new['admin_endpoint'] !== $old['admin_endpoint']) {
        update_option('simpleofferwall_flush_rewrite', 1);
      }
      $changed = array_keys(array_filter($in, fn($v, $k) => ($old[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));
      AuditService::log('settings_updated', 'settings', null, ['keys' => $changed]);
      return $this->show();
    });
  }

  public function themes()
  {
    return $this->run(fn() => ThemeService::adminList());
  }

  public function activateTheme()
  {
    return $this->run(function () {
      ThemeService::activate((string) ($this->body()['slug'] ?? ''));
      return ['ok' => true, 'active' => Settings::activeTheme()];
    });
  }

  public function shoutboxSettings()
  {
    return $this->run(fn() => array_intersect_key(Settings::all(), array_flip(['shoutbox_enabled', 'shoutbox_min_days', 'shoutbox_min_lifetime_earned_usd', 'shoutbox_rate_per_hour', 'shoutbox_max_length', 'shoutbox_block_urls', 'shoutbox_profanity_list'])));
  }

  public function updateShoutboxSettings()
  {
    return $this->run(function () {
      $in = array_intersect_key($this->body(), array_flip(['shoutbox_enabled', 'shoutbox_min_days', 'shoutbox_min_lifetime_earned_usd', 'shoutbox_rate_per_hour', 'shoutbox_max_length', 'shoutbox_block_urls', 'shoutbox_profanity_list']));
      $checks = ['shoutbox_min_days' => [0, 365], 'shoutbox_rate_per_hour' => [1, 100], 'shoutbox_max_length' => [1, 500]];
      foreach ($checks as $k => [$min, $max]) {
        if (isset($in[$k]) && (!is_numeric($in[$k]) || $in[$k] < $min || $in[$k] > $max)) {
          throw new ApiException('ow_earn_reward_invalid_setting', esc_html("{$k} must be between {$min} and {$max}."), 422);
        }
      }
      if (isset($in['shoutbox_max_length'])) {
        $in['shoutbox_max_length'] = min(280, (int) $in['shoutbox_max_length']); // column is VARCHAR(280)
      }
      if (isset($in['shoutbox_min_lifetime_earned_usd']) && (float) $in['shoutbox_min_lifetime_earned_usd'] < 0) {
        throw new ApiException('ow_earn_reward_invalid_setting', 'Minimum earnings must be ≥ 0.', 422);
      }
      if (isset($in['shoutbox_profanity_list'])) {
        // prohibited words: one per line or comma separated; trimmed, lower-cased, de-duplicated
        $list = is_string($in['shoutbox_profanity_list']) ? preg_split('/[\n,]+/', $in['shoutbox_profanity_list']) : (array) $in['shoutbox_profanity_list'];
        $list = array_map(fn($w) => mb_strtolower(trim(sanitize_text_field((string) $w))), $list);
        $in['shoutbox_profanity_list'] = array_values(array_unique(array_filter($list, fn($w) => $w !== '' && mb_strlen($w) <= 60)));
      }
      Settings::update($in);
      AuditService::log('shoutbox_settings_updated', 'settings', null, ['keys' => array_keys($in)]);
      return $this->shoutboxSettings();
    });
  }

  public function audit()
  {
    return $this->run(function () {
      [$page, $per] = $this->page();
      $where = '1=1';
      $args = [];
      if ($a = sanitize_text_field((string) $this->param('action', ''))) {
        $where .= ' AND action = %s';
        $args[] = $a;
      }
      if ($tt = sanitize_key((string) $this->param('target_type', ''))) {
        $where .= ' AND target_type = %s';
        $args[] = $tt;
        if ($tid = $this->int('target_id')) {
          $where .= ' AND target_id = %d';
          $args[] = $tid;
        }
      }
      return \SimpleOfferwall\Models\AuditLog::paginate($where, $args, $page, $per);
    });
  }

  /** Danger zone: arm/disarm data deletion on uninstall (typed confirmation). */
  public function dangerZone()
  {
    return $this->run(function () {
      $in = $this->body();
      if (!empty($in['arm'])) {
        if (($in['confirm'] ?? '') !== 'DELETE') {
          throw new ApiException('ow_earn_reward_confirm_required', 'Type DELETE to confirm.', 422);
        }
        update_option('simpleofferwall_delete_data_on_uninstall', 'DELETE', false);
        AuditService::log('uninstall_data_deletion_armed', 'settings');
      } else {
        delete_option('simpleofferwall_delete_data_on_uninstall');
        AuditService::log('uninstall_data_deletion_disarmed', 'settings');
      }
      return ['armed' => get_option('simpleofferwall_delete_data_on_uninstall') === 'DELETE'];
    });
  }
}
