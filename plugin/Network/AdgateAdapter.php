<?php

namespace SimpleOfferwall\Network;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * AdGate Rewards hosted offerwall preset — https://docs.prodegeads.com/postbacks/postback-information
 *
 * Postback URL to set in the AdGate Rewards wall settings (macros are filled by AdGate):
 *   <postback url>?conversion_id={conversion_id}&user_id={s1}&payout={payout}&points={points}&state={state}
 *     &offer_id={offer_id}&offer_name={vc_title}&ip={session_ip}
 * {state}: approved | pending | rejected (rejected = reversal of a pending/approved conversion; reversals are only
 * sent when {state} is in the URL). No signature is documented: security is the published IP list + a unique URL.
 * AdGate expects HTTP 200 and retries up to 5 times, 5 minutes apart.
 */
class AdgateAdapter extends IframeAdapter
{
  /** Postback source IPs published by AdGate Media / Prodege. */
  public const WHITELIST = ['52.42.57.125', '54.186.70.83', '52.39.181.185', '54.190.14.75', '52.11.36.128', '54.191.9.88', '3.21.111.51', '3.135.140.42', '3.133.245.65'];

  public function getNetworkCode(): string
  {
    return 'adgate';
  }

  public function getDisplayName(): string
  {
    return 'AdGate Rewards';
  }

  protected function defaultUrlTemplate(): string
  {
    return 'https://wall.adgaterewards.com/{app_id}/{external_identifier}';
  }

  public function getAdminSettingsSchema(): array
  {
    return [
      self::field('app_id', 'Offer wall code (from your AdGate Rewards wall URL)', 'text', true),
      self::field('url_template', 'Offerwall URL template ({app_id}, {external_identifier})', 'text', false, 'extra', ['placeholder' => $this->defaultUrlTemplate()]),
      self::field('open_mode', 'Open mode', 'select', false, 'extra', ['options' => ['iframe', 'new_tab']]),
      self::field('sandbox_flags', 'iframe sandbox flags', 'text', false, 'extra', ['placeholder' => 'allow-scripts allow-same-origin allow-popups allow-forms']),
    ];
  }

  public function getDefaultWhitelistIps(): array
  {
    return self::WHITELIST;
  }

  public function getDefaultPostbackMap(): ?array
  {
    $opt = fn(string $p, ?string $cast = null) => array_filter(['param' => $p, 'cast' => $cast, 'optional' => true], fn($v) => $v !== null);
    return [
      'transport' => 'get_query',
      'fields' => [
        'network_transaction_id' => 'conversion_id',
        'external_identifier' => 'user_id',
        'payout_usd' => ['param' => 'payout', 'cast' => 'float'],
        'currency_amount' => $opt('points', 'float'),
        'offer_id' => $opt('offer_id', 'int'),
        'offer_name' => $opt('offer_name'),
        'ip' => $opt('ip'),
      ],
      'chargeback' => ['mode' => 'value_map', 'field' => 'state', 'value_map' => ['approved' => false, 'pending' => false, 'rejected' => true]],
      'ignore' => ['field' => 'state', 'values' => ['pending']],
      'signature' => ['type' => 'none'],
      'ack' => ['status' => 200, 'body' => 'OK'],
    ];
  }

  public function getSamplePostback(): array
  {
    return [
      'conversion_id' => 'ag_test_' . substr(md5((string) microtime(true)), 0, 8),
      'user_id' => 'sowpl-1',
      'payout' => '0.75',
      'points' => '75',
      'state' => 'approved',
      'offer_id' => '4821',
      'offer_name' => 'Puzzle Quest',
      'ip' => '203.0.113.44',
    ];
  }
}
