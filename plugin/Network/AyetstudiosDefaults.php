<?php

namespace SimpleOfferwall\Network;

if (!defined('ABSPATH')) {
  exit();
}

/** Shared ayeT-Studios constants: whitelist (§3.4) and identity postback map (§11.6.3). */
final class AyetstudiosDefaults
{
  public const WHITELIST = ['51.79.101.241', '158.69.185.134', '158.69.185.154', '35.165.166.40', '35.166.159.131', '52.40.3.140'];
  public const WHITELIST_URL = 'https://docs.ayetstudios.com/v/product-docs/callbacks-and-testing/callbacks/ip-whitelist';

  public static function postbackMap(): array
  {
    $opt = fn(string $p, ?string $cast = null) => array_filter(['param' => $p, 'cast' => $cast, 'optional' => true], fn($v) => $v !== null);
    return [
      'transport' => 'get_query',
      'fields' => [
        'network_transaction_id' => 'transaction_id',
        'external_identifier' => 'external_identifier',
        'payout_usd' => ['param' => 'payout_usd', 'cast' => 'float'],
        'currency_amount' => ['param' => 'currency_amount', 'cast' => 'float'],
        'currency_identifier' => 'currency_identifier',
        'currency_conversion_rate' => $opt('currency_conversion_rate', 'float'),
        'offer_id' => ['param' => 'offer_id', 'cast' => 'int'],
        'offer_name' => 'offer_name',
        'adslot_id' => ['param' => 'adslot_id', 'cast' => 'int'],
        'placement_identifier' => $opt('placement_identifier'),
        'sub_id' => $opt('sub_id'),
        'ip' => $opt('ip'),
        'device_uuid' => $opt('device_uuid'),
        'device_make' => $opt('device_make'),
        'device_model' => $opt('device_model'),
        'advertising_id' => $opt('advertising_id'),
        'store_id' => $opt('store_id'),
        'event_name' => $opt('event_name'),
        'event_value' => $opt('event_value', 'float'),
        'task_name' => $opt('task_name'),
        'task_uuid' => $opt('task_uuid'),
        'callback_type' => 'callback_type',
        'callback_ts' => ['param' => 'callback_ts', 'cast' => 'int'],
        'click_date' => $opt('click_date'),
        'custom_1' => $opt('custom_1'),
        'custom_2' => $opt('custom_2'),
        'custom_3' => $opt('custom_3'),
        'custom_4' => $opt('custom_4'),
        'custom_5' => $opt('custom_5'),
      ],
      'chargeback' => ['mode' => 'bool_field', 'field' => 'is_chargeback', 'prefix' => 'r-', 'true_values' => ['1', 'true'], 'reason_field' => 'chargeback_reason', 'date_field' => 'chargeback_date'],
      'signature' => ['type' => 'none'],
      'ack' => ['status' => 200, 'body' => 'OK'],
    ];
  }

  /** Admin field: how users are rewarded for this adslot. */
  public static function rewardModeField(): array
  {
    return ['key' => 'reward_mode', 'label' => 'User reward: "share" = payout_usd × reward share %; "currency" = credit the coins ayeT reports (cpi / currency_amount — set your adslot currency to match your coin rate)', 'type' => 'select', 'required' => false, 'in' => 'extra', 'options' => ['share', 'currency']];
  }

  /** Appendix C.1 sample (used by the admin "Test postback" button). */
  public static function samplePostback(): array
  {
    return [
      'transaction_id' => 'ayt_test_' . substr(md5((string) microtime(true)), 0, 8),
      'external_identifier' => 'sowpl-1',
      'user_id' => '900112',
      'placement_identifier' => 'offerwall_main',
      'adslot_id' => '17330',
      'sub_id' => 'PL-1',
      'ip' => '203.0.113.44',
      'offer_id' => '6232459',
      'offer_name' => 'Technology survey Q4',
      'is_chargeback' => '0',
      'callback_type' => 'survey',
      'callback_ts' => (string) time(),
      'click_date' => gmdate('Y-m-d H:i:s'),
      'payout_usd' => '1.34',
      'currency_amount' => '32.21',
      'currency_identifier' => 'Coins',
      'currency_conversion_rate' => '24.04',
      'custom_1' => '',
    ];
  }

  /** Re-fetch the docs page and extract IPv4 addresses; null unless it looks sane. */
  public static function fetchWhitelist($http): ?array
  {
    if (!$http) {
      return null;
    }
    $r = $http->get(self::WHITELIST_URL, [], ['User-Agent' => 'SimpleOfferwall/1.0'], 10);
    if ($r['status'] !== 200 || !preg_match_all('/\b(?:\d{1,3}\.){3}\d{1,3}\b/', $r['body'], $m)) {
      return null;
    }
    $ips = array_values(array_unique(array_filter($m[0], fn($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))));
    return count($ips) >= 3 ? $ips : null;
  }
}
