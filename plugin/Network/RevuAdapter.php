<?php

namespace SimpleOfferwall\Network;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * RevU (Revenue Universe) hosted offerwall preset — https://revu.co/docs/offerwall-integration
 *
 * Wall URL (current docs): https://wall.revenueuniverse.com/[Offerwall ID]/offers/[User ID]
 * Postback URL to set in the RevU Publisher Portal (Configure Postbacks):
 *   <postback url>?actionid=$actionid$&uid=$uid$&rate=$rate$&currency=$currency$&status=$status$
 *     &campaign=$campaign$&name=$name$&ip=$ip$
 * $status$: 1 = completed, 2 = reversed ($rate$ / $currency$ negative). No signature is documented: security is
 * RevU's IP allowlist + HTTPS. The IPs below come from RevU's (legacy) docs; the current docs say to ask your
 * account manager for the complete list, so check them. A 2xx response whose body is not FAIL(ED/URE) = success.
 */
class RevuAdapter extends IframeAdapter
{
  public const WHITELIST = ['67.205.168.172', '157.230.64.48', '104.248.49.78', '206.189.253.134', '206.189.231.33', '66.187.72.90', '66.187.72.91', '66.187.72.92', '66.187.72.93', '66.187.72.94'];

  public function getNetworkCode(): string
  {
    return 'revu';
  }

  public function getDisplayName(): string
  {
    return 'RevU (Revenue Universe)';
  }

  protected function defaultUrlTemplate(): string
  {
    return 'https://wall.revenueuniverse.com/{app_id}/offers/{external_identifier}';
  }

  public function getAdminSettingsSchema(): array
  {
    return [
      self::field('app_id', 'Offerwall ID (Publisher Portal → Offerwall tab)', 'text', true),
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
        // RevU documents no dedicated transaction id; $actionid$ is the network action id of the lead
        'network_transaction_id' => 'actionid',
        'external_identifier' => 'uid',
        'payout_usd' => ['param' => 'rate', 'cast' => 'float'],
        'currency_amount' => $opt('currency', 'float'),
        'offer_id' => $opt('campaign', 'int'),
        'offer_name' => $opt('name'),
        'ip' => $opt('ip'),
      ],
      'chargeback' => ['mode' => 'value_map', 'field' => 'status', 'value_map' => ['1' => false, '2' => true]],
      'signature' => ['type' => 'none'],
      'ack' => ['status' => 200, 'body' => 'OK'],
    ];
  }

  public function getSamplePostback(): array
  {
    return [
      'actionid' => 'rv_test_' . substr(md5((string) microtime(true)), 0, 8),
      'uid' => 'sowpl-1',
      'rate' => '1.20',
      'currency' => '120',
      'status' => '1',
      'campaign' => '98765',
      'name' => 'Puzzle Quest',
      'ip' => '203.0.113.44',
    ];
  }
}
