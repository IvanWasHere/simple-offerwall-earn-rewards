<?php

namespace SimpleOfferwall\Network;

use SimpleOfferwall\Network\Dto\OfferListRequest;
use SimpleOfferwall\Network\Parsers\AyetstudiosOfferwallApiParser;
use SimpleOfferwall\Support\DeviceDetector;
use SimpleOfferwall\Support\ExternalIdentifier;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * ayeT-Studios Offerwall API (offerwall_api mode) — per-user, real-time, cached 60s (§9.2, §10.5).
 */
class AyetstudiosOfferwallAdapter extends AbstractAdapter
{
  public const API_BASE = 'https://www.ayetstudios.com/offers/offerwall_api/';

  public function getNetworkCode(): string
  {
    return 'ayetstudios_offerwall';
  }

  public function getIntegrationMode(): string
  {
    return 'offerwall_api';
  }

  public function getDisplayName(): string
  {
    return 'ayeT-Studios Offerwall API';
  }

  public function getOfferParser(): ?\SimpleOfferwall\Network\Parsers\OfferParserInterface
  {
    return new AyetstudiosOfferwallApiParser();
  }

  public function getAdminSettingsSchema(): array
  {
    return [
      self::field('adslot_id', 'Adslot ID (Offerwall API adslot)', 'number', true),
      self::field('offer_sorting', 'Default offer_sorting', 'select', false, 'extra', ['options' => ['payout', 'ecpm', 'epc', 'conversion_rate']]),
      self::field('num_offers', 'num_offers (offers per request)', 'number', false, 'extra'),
      self::field('minimum_payout', 'minimum_payout', 'number', false, 'extra'),
      self::field('include_cpe', 'include_cpe (multi-step engagement offers)', 'bool', false, 'extra'),
      self::field('include_mobile_offers', 'include_mobile_offers', 'bool', false, 'extra'),
      self::field('request_live_networks', 'request_live_networks', 'bool', false, 'extra'),
      AyetstudiosDefaults::rewardModeField(),
    ];
  }

  /** Our portal sort → ayeT offer_sorting. */
  public static function offerSorting(string $sort, string $default = ''): ?string
  {
    $map = ['epc' => 'epc', 'payout' => 'payout', 'payout_usd' => 'payout', 'reward_usd' => 'payout', 'ecpm' => 'ecpm', 'conversion_rate' => 'conversion_rate', 'cr' => 'conversion_rate'];
    return $map[$sort] ?? ($default !== '' ? $default : null);
  }

  /**
   * GET https://www.ayetstudios.com/offers/offerwall_api/{adslot} — parameters as documented by
   * ayeT (external_identifier, device/browser, user_agent, client_hints, ip, num_offers,
   * offer_sorting, minimum_payout, language, include_cpe, include_mobile_offers, request_live_networks).
   */
  public function buildOfferParams(object $user, OfferListRequest $req): array
  {
    $hints = $req->clientHints ? json_decode($req->clientHints, true) : null;
    $hints = is_array($hints) ? $hints : null;
    $ua = $req->userAgent;
    $browser = DeviceDetector::browser($ua);
    $params = [
      'external_identifier' => ExternalIdentifier::forUser($user),
      'user_agent' => $ua,
      'os' => DeviceDetector::platform($ua, $hints),
      'os_version' => DeviceDetector::osVersion($ua, $hints),
      'browser' => $browser['name'] !== 'other' ? $browser['name'] : null,
      'browser_version' => $browser['version'],
      'device_model' => $hints['model'] ?? null,
      'client_hints' => $req->clientHints,
      'language' => $req->language !== '' ? $req->language : null,
      'num_offers' => (int) $this->extra('num_offers', max(10, $req->num)),
      'offer_sorting' => self::offerSorting($req->sort, (string) $this->extra('offer_sorting', '')),
      'minimum_payout' => $this->extra('minimum_payout'),
      'include_cpe' => $this->extra('include_cpe', true) ? 'true' : null,
      'include_mobile_offers' => $this->extra('include_mobile_offers', true) ? 'true' : null,
      'request_live_networks' => $this->extra('request_live_networks') ? 'true' : null,
    ];
    if (filter_var($req->ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
      $params['ip'] = $req->ip;
    }
    return array_filter($params, fn($v) => $v !== null && $v !== '' && $v !== 0);
  }

  /** @return array[] canonical offer arrays; tracking links are made user-neutral by OfferService. */
  public function getOfferList(object $user, OfferListRequest $req): array
  {
    $r = $this->http->get(self::API_BASE . rawurlencode((string) $this->getAdslot()), $this->buildOfferParams($user, $req), [], 20);
    if ($r['error'] || $r['status'] !== 200) {
      $msg = $r['error'] ?: (is_array($r['json']) ? (string) ($r['json']['error'] ?? $r['json']['message'] ?? '') : '');
      throw new \RuntimeException(esc_html('offerwall_api HTTP ' . $r['status'] . ($msg !== '' ? ': ' . $msg : '')));
    }
    $offers = is_array($r['json']['offers'] ?? null) ? $r['json']['offers'] : [];
    $parser = $this->getOfferParser();
    return array_values(array_map(fn($o) => $parser->parseOffer($o, $this->getAdslot())->toArray(), array_filter($offers, 'is_array')));
  }

  public function getDefaultWhitelistIps(): array
  {
    return AyetstudiosDefaults::WHITELIST;
  }

  public function refreshWhitelistIps(): ?array
  {
    return AyetstudiosDefaults::fetchWhitelist($this->http);
  }

  public function getDefaultPostbackMap(): ?array
  {
    return AyetstudiosDefaults::postbackMap();
  }

  public function getSamplePostback(): array
  {
    return ['callback_type' => 'conversion'] + AyetstudiosDefaults::samplePostback();
  }
}
