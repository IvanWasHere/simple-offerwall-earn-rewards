<?php

namespace SimpleOfferwall\Network;

if (!defined('ABSPATH')) {
  exit();
}

/** Shared by the BitLabs survey and offer adapters — https://developer.bitlabs.ai/docs/callbacks */
final class BitlabsDefaults
{
  public const API_BASE = 'https://api.bitlabs.ai/v2/client/';
  /** Published callback sources; 20.76.54.40/29 written out, the whitelist compares single addresses. */
  public const WHITELIST = [
    '20.76.54.40', '20.76.54.41', '20.76.54.42', '20.76.54.43', '20.76.54.44', '20.76.54.45', '20.76.54.46', '20.76.54.47',
    '18.199.243.90', '18.157.62.114', '18.193.24.206',
  ];

  public static function headers(string $token, string $uid, string $userAgent): array
  {
    return ['X-Api-Token' => $token, 'X-User-Id' => $uid, 'User-Agent' => $userAgent, 'Accept' => 'application/json'];
  }

  /**
   * HMAC-SHA1 of the complete callback URL exactly as sent, without &hash=, keyed with the App Secret.
   * REF names the original transaction on a reconciliation; stateful offer callbacks keep the same TX instead.
   */
  public static function postbackMap(bool $offers): array
  {
    $opt = fn(string $p, ?string $cast = null) => array_filter(['param' => $p, 'cast' => $cast, 'optional' => true], fn($v) => $v !== null);
    $map = [
      'transport' => 'get_query',
      'fields' => [
        'network_transaction_id' => 'tx',
        'external_identifier' => 'uid',
        'payout_usd' => ['param' => 'usd', 'cast' => 'float'],
        'currency_amount' => $opt('val', 'float'),
        'callback_type' => $opt('type'),
        'ip' => $opt('ip'),
        'custom_1' => $opt('custom_1'),
      ],
      'chargeback' => ['mode' => 'value_map', 'field' => 'type', 'value_map' => ['COMPLETE' => false, 'SCREENOUT' => false, 'START_BONUS' => false, 'RECONCILIATION' => true], 'original_field' => 'ref'],
      'signature' => ['type' => 'param_hash', 'param' => 'hash', 'algorithm' => 'hmac_sha1', 'payload' => 'raw_url', 'secret_ref' => 'app_secret'],
      'ack' => ['status' => 200, 'body' => 'OK'],
    ];
    if (!$offers) {
      $map['fields']['offer_id'] = $opt('survey_id', 'crc32'); // survey ids are UUIDs
      return $map;
    }
    $map['fields'] += ['offer_id' => $opt('offer_id', 'int'), 'offer_name' => $opt('offer_name'), 'task_uuid' => $opt('task_id')];
    $map['chargeback'] = [
      'mode' => 'value_map',
      'field' => 'offer_state',
      'value_map' => ['COMPLETED' => false, 'NONE' => false, 'PENDING' => false, 'RECONCILED' => true],
      'also' => ['type' => ['RECONCILIATION']],
      'original_field' => 'ref',
    ];
    $map['ignore'] = ['field' => 'offer_state', 'values' => ['PENDING']];
    return $map;
  }

  /** Query string for the callback URL in the BitLabs dashboard; BitLabs appends &hash= itself. */
  public static function callbackQuery(bool $offers): string
  {
    $common = 'uid=[%USER:UID%]&tx=[%TX%]&val=[%VALUE:CURRENCY%]&usd=[%VALUE:USD%]&type=[%ACTIVITY:TYPE%]&ref=[%REF%]&ip=[%USER:IP_ADDRESS%]';
    return $common . ($offers
      ? '&offer_id=[%OFFER:ID%]&offer_name=[%OFFER:NAME%]&task_id=[%OFFER:TASK:ID%]&offer_state=[%OFFER:TASK:STATE%]'
      : '&survey_id=[%SURVEY:ID%]');
  }

  public static function rewardModeField(): array
  {
    return ['key' => 'reward_mode', 'label' => 'User reward: "share" = BitLabs USD payout × reward share %; "currency" = credit the amount BitLabs reports (set your BitLabs app currency to match your coin rate)', 'type' => 'select', 'required' => false, 'in' => 'extra', 'options' => ['share', 'currency']];
  }

  /** "1,250" → 1250.0 (BitLabs formats values for display). */
  public static function number($v): ?float
  {
    $v = str_replace([',', ' '], '', (string) $v);
    return is_numeric($v) ? (float) $v : null;
  }

  /** Append one custom callback parameter, URL-encoded inside $param (surveys: tags, offers: s4). */
  public static function tagUrl(string $url, string $param, string $key, $value): string
  {
    if ($value === null || $value === '' || preg_match('/[?&]' . preg_quote($param, '/') . '=/', $url)) {
      return $url;
    }
    return $url . (str_contains($url, '?') ? '&' : '?') . $param . '=' . rawurlencode($key . '=' . $value);
  }

  public static function samplePostback(bool $offers): array
  {
    return [
      'uid' => 'sowpl-1',
      'tx' => 'bl_test_' . substr(md5((string) microtime(true)), 0, 8),
      'val' => '120',
      'usd' => '1.20',
      'type' => 'COMPLETE',
      'ref' => '',
      'ip' => '203.0.113.44',
    ] + ($offers
      ? ['offer_id' => '698523', 'offer_name' => 'Example offer', 'task_id' => '1a80d65a-33ee-4e8b-8105-ac33845777bd', 'offer_state' => 'COMPLETED']
      : ['survey_id' => 'b722f121-484b-4182-832c-849fa5e86cfc']);
  }
}
