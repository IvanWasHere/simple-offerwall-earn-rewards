<?php

namespace SimpleOfferwall\Network\Dto;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Canonical offer row (§10.5.1) ready for upsert into wp_ow_earn_reward_offers.
 * Array-backed so parsers can fill only the fields their network provides.
 */
final class OfferRow implements \ArrayAccess
{
  public const COLUMNS = [
    'network', 'network_offer_id', 'adslot_id', 'name', 'description', 'icon', 'icon_large', 'video_url', 'video_url_vp9',
    'screenshots', 'landing_page', 'category', 'conversion_type', 'conversion_time', 'max_conversion_time', 'payout',
    'payout_base', 'payout_name', 'payout_usd', 'currency_amount', 'currency_name', 'reward_usd', 'epc', 'rating',
    'button_text', 'platforms', 'platform', 'devices', 'countries', 'state_targeting', 'min_android_version',
    'max_android_version', 'min_ios_version', 'max_ios_version', 'browser_requirements', 'devices_whitelist',
    'devices_blacklist', 'daily_cap', 'tags', 'require_reservation', 'has_installation_callback', 'payment_required',
    'store_id', 'offer_owner', 'score', 'priority', 'offer_complexity', 'offer_status', 'offer_status_days_left',
    'start_date', 'end_date', 'created_at', 'tracking_link_tpl', 'impression_url', 'support_url', 'introduction',
    'rules_requirements', 'conversion_instructions_short', 'conversion_instructions_long', 'i18n', 'cpe_instructions',
    'cpe_total_rewards_currency_name', 'cpe_progressbar_percentage', 'tasks', 'kpi', 'raw_payload',
  ];

  private array $data;

  public function __construct(array $data = [])
  {
    $this->data = array_fill_keys(self::COLUMNS, null);
    foreach ($data as $k => $v) {
      if (in_array($k, self::COLUMNS, true)) {
        $this->data[$k] = $v;
      }
    }
  }

  public function toArray(): array
  {
    return $this->data;
  }

  public function offsetExists(mixed $offset): bool
  {
    return array_key_exists($offset, $this->data);
  }

  public function offsetGet(mixed $offset): mixed
  {
    return $this->data[$offset] ?? null;
  }

  public function offsetSet(mixed $offset, mixed $value): void
  {
    if (in_array($offset, self::COLUMNS, true)) {
      $this->data[$offset] = $value;
    }
  }

  public function offsetUnset(mixed $offset): void
  {
    $this->data[$offset] = null;
  }
}
