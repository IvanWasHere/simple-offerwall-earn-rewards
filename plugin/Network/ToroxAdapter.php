<?php

namespace SimpleOfferwall\Network;

use SimpleOfferwall\Network\Parsers\ToroxApiParser;
use SimpleOfferwall\Support\ClientContext;
use SimpleOfferwall\Support\ExternalIdentifier;
use SimpleOfferwall\Support\IpReputation;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Torox Publisher API (static_api mode) — https://torox.io/publisher-integration-guide/
 *
 *   GET /partner/campaigns    full catalog for the placement (not paginated) → saved, targeted by us
 *   GET /partner/user/click   click URL for one user; HTTP 200 with ok=false when the offer is unavailable
 *   GET /click/r              signed redirect; Torox takes the country from the visitor's IP
 *
 * Click links are per user and are never saved. Postbacks: see getDefaultPostbackMap().
 */
class ToroxAdapter extends AbstractAdapter
{
  public const API_BASE = 'https://api.wall.torox.io';
  public const API_BASE_STAGING = 'https://api.wall.stage.torox.io';
  /** "The ONLY IP we'll be sending postbacks from" (publisher guide). */
  public const WHITELIST = ['44.212.211.226'];

  public function getNetworkCode(): string
  {
    return 'torox';
  }

  public function getIntegrationMode(): string
  {
    return 'static_api';
  }

  public function getDisplayName(): string
  {
    return 'Torox Publisher API';
  }

  public function getOfferParser(): ?\SimpleOfferwall\Network\Parsers\OfferParserInterface
  {
    return new ToroxApiParser();
  }

  public function getAdminSettingsSchema(): array
  {
    return [
      self::field('source_id', 'Source ID (app placement ID)', 'text', true),
      self::field('token', 'App key (API token)', 'secret', true),
      self::field('postback_secret', 'Placement secret key (verifies postbacks; may be the same as the app key)', 'secret', true),
      self::field('environment', 'Environment', 'select', false, 'extra', ['options' => ['production', 'staging']]),
      self::field('geo_filter', 'Only these countries (ISO2, comma separated; empty = all)', 'text', false, 'extra'),
      self::field('os_filter', 'Only these platforms (ios,android,web; empty = all)', 'text', false, 'extra'),
      [
        'key' => 'reward_mode',
        'label' => 'User reward: "share" = Torox payout × reward share %; "currency" = credit the amount Torox reports (set your placement currency to match your coin rate)',
        'type' => 'select',
        'required' => false,
        'in' => 'extra',
        'options' => ['share', 'currency'],
      ],
    ];
  }

  public function getAdslot(): int
  {
    return (int) $this->credential('source_id', 0);
  }

  private function base(): string
  {
    return $this->extra('environment') === 'staging' ? self::API_BASE_STAGING : self::API_BASE;
  }

  /** @return array[] raw campaign objects */
  public function fetchOfferCatalog(): array
  {
    $csv = fn($v) => implode(',', array_filter(array_map('trim', explode(',', (string) $v))));
    $params = array_filter([
      'source_id' => (string) $this->credential('source_id', ''),
      'token' => (string) $this->credential('token', ''),
      'goals' => 'all',
      'geo' => strtoupper($csv($this->extra('geo_filter', ''))),
      'os' => strtolower($csv($this->extra('os_filter', ''))),
    ], fn($v) => $v !== '');
    $r = $this->http->get($this->base() . '/partner/campaigns', $params, ['Accept' => 'application/json'], 60);
    if ($r['error'] || $r['status'] !== 200 || !is_array($r['json'])) {
      throw new \RuntimeException(esc_html('Torox campaigns: ' . ($r['error'] ?: 'HTTP ' . $r['status'])));
    }
    $offers = array_values(array_filter($r['json'], fn($o) => is_array($o) && !empty($o['offerId'])));
    if (!$offers) {
      // Torox also answers [] on internal failures: keep the saved catalog instead of expiring all of it
      throw new \RuntimeException('Torox returned no campaigns; the saved offers were kept. Check the source ID and filters if this continues.');
    }
    return $offers;
  }

  public function resolveClickUrl(object $user, object $offer, array $custom): ?string
  {
    $uid = ExternalIdentifier::forUser($user);
    $campaign = (string) $offer->network_offer_id;
    $geo = strtoupper((string) (($user->country_code ?? '') ?: IpReputation::country(ClientContext::ip())));
    // returned on the postback as subid1…3 (Torox has three)
    $subs = array_filter(
      ['subid1' => $custom['custom_1'] ?? null, 'subid2' => $custom['custom_5'] ?? null, 'subid3' => $custom['custom_2'] ?? null],
      fn($v) => $v !== null && $v !== ''
    );
    if ($geo === '') {
      return $this->signedRedirectUrl($campaign, $uid, time(), $subs);
    }
    $r = $this->http->get($this->base() . '/partner/user/click', [
      'source_id' => (string) $this->credential('source_id', ''),
      'token' => (string) $this->credential('token', ''),
      'uid' => $uid,
      'geo' => $geo,
      'campaign_id' => $campaign,
    ], ['Accept' => 'application/json'], 15);
    $url = (string) ($r['json']['clickUrl'] ?? '');
    if ($r['error'] || $r['status'] !== 200 || ($r['json']['ok'] ?? false) !== true || !preg_match('#^https?://#i', $url)) {
      throw new \RuntimeException(esc_html('Torox click URL: ' . ($r['error'] ?: ($r['json']['error'] ?? 'HTTP ' . $r['status']))));
    }
    return $subs ? $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($subs) : $url;
  }

  /** sig = HMAC-SHA256("source|campaign|uid|ts", app key); extra parameters go after sig. Valid for 24 hours. */
  public function signedRedirectUrl(string $campaignId, string $uid, int $ts, array $subs = []): string
  {
    $source = (string) $this->credential('source_id', '');
    $sig = hash_hmac('sha256', "{$source}|{$campaignId}|{$uid}|{$ts}", (string) $this->credential('token', ''));
    return $this->base() . '/click/r?' . http_build_query(['source_id' => $source, 'campaign_id' => $campaignId, 'uid' => $uid, 'ts' => $ts, 'sig' => $sig] + $subs);
  }

  public function getDefaultWhitelistIps(): array
  {
    return self::WHITELIST;
  }

  /**
   * sig = MD5(oid-user_id-placement key). It does not cover the amount, so the IP whitelist stays on as well.
   * Reversals (off by default at Torox) have a negative amount/payout and a NEW id without a reference to the
   * original, so mode "negative" matches them to the user's credit for the same offer and amount.
   */
  public function getDefaultPostbackMap(): ?array
  {
    $opt = fn(string $p, ?string $cast = null) => array_filter(['param' => $p, 'cast' => $cast, 'optional' => true], fn($v) => $v !== null);
    return [
      'transport' => 'get_query',
      'fields' => [
        'network_transaction_id' => 'id',
        'external_identifier' => 'user_id',
        'payout_usd' => ['param' => 'payout', 'cast' => 'float'],
        'currency_amount' => $opt('amount', 'float'),
        'currency_identifier' => $opt('currency_name'),
        'offer_id' => ['param' => 'oid', 'cast' => 'int'],
        'offer_name' => $opt('o_name'),
        'task_name' => $opt('event'),
        'store_id' => $opt('package_id'),
        'ip' => $opt('ip_address'),
        'callback_ts' => $opt('conversion_ts', 'int'),
        'custom_1' => $opt('subid1'),
        'custom_5' => $opt('subid2'),
        'custom_2' => $opt('subid3'),
      ],
      'chargeback' => ['mode' => 'negative'],
      'signature' => ['type' => 'param_hash', 'param' => 'sig', 'algorithm' => 'md5', 'secret_ref' => 'postback_secret', 'include' => ['offer_id', 'external_identifier'], 'separator' => '-'],
      'ack' => ['status' => 200, 'body' => '1'],
    ];
  }

  public function getSamplePostback(): array
  {
    return [
      'id' => 'tx_test_' . substr(md5((string) microtime(true)), 0, 8),
      'oid' => '19661864',
      'user_id' => 'sowpl-1',
      'amount' => '60',
      'currency_name' => 'Coins',
      'payout' => '0.60',
      'o_name' => 'Legend of Mushroom',
      'event' => 'Open the game',
      'ip_address' => '203.0.113.44',
      'click_ts' => (string) (time() - 600),
      'conversion_ts' => (string) time(),
      'sig' => md5('19661864-sowpl-1-' . (string) $this->credential('postback_secret', '')),
    ];
  }
}
