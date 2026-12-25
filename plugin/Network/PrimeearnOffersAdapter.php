<?php

namespace SimpleOfferwall\Network;

use SimpleOfferwall\Network\Dto\OfferListRequest;
use SimpleOfferwall\Network\Parsers\PrimeearnOffersApiParser;
use SimpleOfferwall\Support\ClientContext;
use SimpleOfferwall\Support\DeviceDetector;
use SimpleOfferwall\Support\ExternalIdentifier;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * PrimeEarn Rewarded Offers API (offerwall_api mode) — https://docs.primeearn.com/offers/api
 *
 *   GET https://partners.primeearn.com/{app_token}/api/v1/offers         offers available to the user
 *   GET https://partners.primeearn.com/{app_token}/api/v1/offers/{hash}  one offer (fresh per-user tracking_url)
 *   required query: app, external_user_id, output=API, ip; optional: platform (ios|android|web), limit,
 *   placement, shash = md5(external_user_id . salt).
 *
 * Offers are per user and their tracking_url is personalised, so the click flow fetches a fresh link for the
 * clicking user (resolveClickUrl) instead of reusing the saved one. Postbacks: tx_id prefixes carry the status
 * (none = COMPLETED, u- in progress, p- pending, c- pending reversed, r- reconciled/chargeback); see
 * getDefaultPostbackMap().
 */
class PrimeearnOffersAdapter extends AbstractAdapter
{
  public const API_BASE = 'https://partners.primeearn.com/';
  /** Postback source IPs published by PrimeEarn (Rewards & Postback Setup). */
  public const WHITELIST = ['168.119.57.82', '49.12.33.196', '49.13.14.251'];

  public function getNetworkCode(): string
  {
    return 'primeearn_offers';
  }

  public function getIntegrationMode(): string
  {
    return 'offerwall_api';
  }

  public function getDisplayName(): string
  {
    return 'PrimeEarn Offers API';
  }

  public function getOfferParser(): ?\SimpleOfferwall\Network\Parsers\OfferParserInterface
  {
    return new PrimeearnOffersApiParser();
  }

  public function getAdminSettingsSchema(): array
  {
    return [
      self::field('app_token', 'App token (partner token from the PrimeEarn dashboard — keep secret)', 'secret', true),
      self::field('app', 'App hash (the "app" identifier of your integration)', 'text', true),
      self::field('salt', 'Security Hash Salt (signs API requests with shash; also the postback hash secret)', 'secret', false),
      self::field('platform', 'Platform sent to PrimeEarn (empty = detect from the user\'s device)', 'select', false, 'extra', ['options' => ['web', 'android', 'ios']]),
      self::field('limit', 'Offers per request (limit)', 'number', false, 'extra'),
      self::field('placement', 'Placement label (e.g. main_menu)', 'text', false, 'extra'),
      [
        'key' => 'reward_mode',
        'label' => 'User reward: "share" = PrimeEarn USD payout × reward share %; "currency" = credit the reward PrimeEarn reports (set your app currency in PrimeEarn to match your coin rate)',
        'type' => 'select',
        'required' => false,
        'in' => 'extra',
        'options' => ['share', 'currency'],
      ],
    ];
  }

  private function endpoint(string $path = ''): string
  {
    return self::API_BASE . rawurlencode((string) $this->credential('app_token', '')) . '/api/v1/offers' . $path;
  }

  /** Query parameters shared by the list and details calls. */
  public function baseParams(object $user, string $ip): array
  {
    $ext = ExternalIdentifier::forUser($user);
    $params = [
      'app' => (string) $this->credential('app', ''),
      'external_user_id' => $ext,
      'output' => 'API',
      'ip' => $ip,
      'placement' => $this->extra('placement'),
    ];
    $salt = (string) $this->credential('salt', '');
    if ($salt !== '') {
      $params['shash'] = md5($ext . $salt);
    }
    return array_filter($params, fn($v) => $v !== null && $v !== '');
  }

  /** Configured platform, or detected from the device: android / ios, everything else = web. */
  public function platformFor(string $ua, ?string $clientHints): string
  {
    $forced = (string) $this->extra('platform', '');
    if (in_array($forced, ['web', 'android', 'ios'], true)) {
      return $forced;
    }
    $hints = $clientHints ? json_decode($clientHints, true) : null;
    $p = DeviceDetector::platform($ua, is_array($hints) ? $hints : null);
    return in_array($p, ['android', 'ios'], true) ? $p : 'web';
  }

  /** @return array[] canonical offer arrays */
  public function getOfferList(object $user, OfferListRequest $req): array
  {
    $params = $this->baseParams($user, $req->ip) + [
      'platform' => $this->platformFor($req->userAgent, $req->clientHints),
      'limit' => (int) $this->extra('limit', max(20, $req->num)),
    ];
    $json = $this->request($this->endpoint(), $params);
    if ($json === null) {
      return []; // VPN detected for this user: nothing to show, not a network error
    }
    $offers = is_array($json['data'] ?? null) ? $json['data'] : [];
    $parser = $this->getOfferParser();
    return array_values(array_map(
      fn($o) => $parser->parseOffer($o, 0)->toArray(),
      array_filter($offers, fn($o) => is_array($o) && !empty($o['id']) && !empty($o['tracking_url']))
    ));
  }

  /** Fresh tracking_url for the clicking user (offer details call), with our click params as subid1…subid5. */
  public function resolveClickUrl(object $user, object $offer, array $custom): ?string
  {
    $raw = is_array($offer->raw_payload ?? null) ? $offer->raw_payload : (json_decode((string) ($offer->raw_payload ?? ''), true) ?: []);
    $hash = (string) ($raw['id'] ?? '');
    if ($hash === '') {
      return null; // not a PrimeEarn API row — fall back to the saved template
    }
    $json = $this->request($this->endpoint('/' . rawurlencode($hash)), $this->baseParams($user, ClientContext::ip()));
    $url = is_array($json['data'] ?? null) ? (string) ($json['data']['tracking_url'] ?? '') : '';
    if ($url === '') {
      throw new \RuntimeException($json === null ? 'PrimeEarn: VPN detected for this user' : 'PrimeEarn: offer details returned no tracking_url');
    }
    // subidN are returned as plain query params on the postback (mapped to custom_1 … custom_5)
    $subs = [];
    foreach (array_values($custom) as $i => $v) {
      if ($v !== null && $v !== '') {
        $subs['subid' . ($i + 1)] = (string) $v;
      }
    }
    return $subs ? $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($subs) : $url;
  }

  /**
   * GET + error handling. Returns the decoded body, or null when PrimeEarn reports vpn_detected
   * (HTTP 200 with result=error, type=vpn_detected). Throws on transport / HTTP / API errors.
   */
  private function request(string $url, array $params): ?array
  {
    $r = $this->http->get($url, $params, ['Accept' => 'application/json'], 20);
    $json = is_array($r['json']) ? $r['json'] : null;
    if ($r['error'] || $r['status'] !== 200 || $json === null) {
      $msg = $r['error'] ?: (string) ($json['message'] ?? $json['error'] ?? '');
      throw new \RuntimeException(esc_html('PrimeEarn offers API HTTP ' . $r['status'] . ($msg !== '' ? ': ' . $msg : '')));
    }
    if (($json['result'] ?? '') === 'error') {
      if (($json['type'] ?? '') === 'vpn_detected') {
        return null;
      }
      throw new \RuntimeException(esc_html('PrimeEarn offers API: ' . (string) ($json['message'] ?? $json['type'] ?? 'error')));
    }
    return $json;
  }

  public function getDefaultWhitelistIps(): array
  {
    return self::WHITELIST;
  }

  /**
   * PrimeEarn "games & offers" postback. Credit only COMPLETED (tx_id without prefix); acknowledge but ignore
   * IN_PROGRESS (u-), PENDING (p-) and PENDING_RECONCILED (c-); RECONCILED (r-/R-) reverses the original credit.
   * Signature: off by default (IP whitelist). To verify PrimeEarn's hash = SHA1(full URL without hash/shash + salt),
   * set "signature": {"type":"param_hash","param":"hash","algorithm":"sha1","payload":"full_url","exclude":["shash"],
   * "secret_ref":"salt"} after confirming it against a real postback.
   */
  public function getDefaultPostbackMap(): ?array
  {
    $opt = fn(string $p, ?string $cast = null) => array_filter(['param' => $p, 'cast' => $cast, 'optional' => true], fn($v) => $v !== null);
    return [
      'transport' => 'get_query',
      'fields' => [
        'network_transaction_id' => 'tx_id',
        'external_identifier' => 'user',
        'payout_usd' => ['param' => 'payout', 'cast' => 'float'],
        'currency_amount' => $opt('reward', 'float'),
        'currency_identifier' => $opt('user_currency'),
        'offer_id' => $opt('offer_id', 'int'),
        'offer_name' => $opt('offer_name'),
        'task_name' => $opt('task_name'),
        'task_uuid' => $opt('task_uuid'),
        'event_name' => $opt('task_type'),
        'ip' => $opt('ip_address'),
        'custom_1' => $opt('subid1'),
        'custom_2' => $opt('subid2'),
        'custom_3' => $opt('subid3'),
        'custom_4' => $opt('subid4'),
        'custom_5' => $opt('subid5'),
      ],
      'chargeback' => ['mode' => 'prefix', 'prefix' => 'r-'],
      'ignore' => [
        'field' => 'status',
        'values' => ['IN_PROGRESS', 'PENDING', 'PENDING_RECONCILED'],
        'tid_prefixes' => ['u-', 'p-', 'c-'],
      ],
      'signature' => ['type' => 'none'],
      'ack' => ['status' => 200, 'body' => 'OK'],
    ];
  }

  public function getSamplePostback(): array
  {
    return [
      'user' => 'sowpl-1',
      'tx_id' => 'pe_test_' . substr(md5((string) microtime(true)), 0, 10),
      'type' => '7',
      'status' => 'COMPLETED',
      'payout' => '1.25',
      'reward' => '125',
      'user_currency' => 'USD',
      'offer_id' => '4821',
      'offer_name' => 'Puzzle Quest',
      'task_name' => 'Reach level 10',
      'task_type' => 'event',
      'platform' => 'desktop',
      'ip_address' => '203.0.113.44',
    ];
  }
}
