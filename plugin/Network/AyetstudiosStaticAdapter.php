<?php

namespace SimpleOfferwall\Network;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * ayeT-Studios Static API (static_api mode) — cron-fetched catalog, we do the targeting (§10.5.3/4).
 */
class AyetstudiosStaticAdapter extends AbstractAdapter
{
  public const API_BASE = 'https://www.ayetstudios.com/offers/get/';

  public function getNetworkCode(): string
  {
    return 'ayetstudios_static';
  }

  public function getIntegrationMode(): string
  {
    return 'static_api';
  }

  public function getDisplayName(): string
  {
    return 'ayeT-Studios Static API';
  }

  public function getOfferParser(): ?\SimpleOfferwall\Network\Parsers\OfferParserInterface
  {
    return new \SimpleOfferwall\Network\Parsers\AyetstudiosStaticApiParser();
  }

  public function getAdminSettingsSchema(): array
  {
    return [
      self::field('adslot_id', 'Adslot ID', 'number', true),
      self::field('api_key', 'Static API key', 'secret', true),
      self::field('country_prefilter', 'Country pre-filter (ISO2, comma separated)', 'text', false, 'extra'),
      self::field('platform_prefilter', 'Platform pre-filter (android,ios,desktop,web)', 'text', false, 'extra'),
      self::field('conversion_type_filter', 'Conversion types (cpi,cpe,cpa…)', 'text', false, 'extra'),
      AyetstudiosDefaults::rewardModeField(),
    ];
  }

  /** @return array[] raw upstream offer objects */
  public function fetchOfferCatalog(): array
  {
    $r = $this->http->get(self::API_BASE . rawurlencode((string) $this->getAdslot()), ['apiKey' => $this->credential('api_key')], [], 30);
    if ($r['error'] || $r['status'] !== 200 || !is_array($r['json'])) {
      throw new \RuntimeException(esc_html('static_api error: ' . ($r['error'] ?: 'HTTP ' . $r['status'])));
    }
    $offers = $r['json']['offers'] ?? ($r['json'] === array_values($r['json']) ? $r['json'] : []);
    $offers = array_values(array_filter((array) $offers, 'is_array'));

    $csv = fn($v) => array_filter(array_map('trim', explode(',', strtolower((string) $v))));
    $countries = array_map('strtoupper', $csv($this->extra('country_prefilter', '')));
    $platforms = $csv($this->extra('platform_prefilter', ''));
    $types = $csv($this->extra('conversion_type_filter', ''));
    return array_values(array_filter($offers, function ($o) use ($countries, $platforms, $types) {
      if ($countries && !empty($o['countries']) && !array_intersect($countries, array_map('strtoupper', (array) $o['countries']))) {
        return false;
      }
      if ($platforms && !empty($o['platforms']) && !array_intersect($platforms, (array) $o['platforms'])) {
        return false;
      }
      if ($types && !in_array(strtolower((string) ($o['conversion_type'] ?? '')), $types, true)) {
        return false;
      }
      return true;
    }));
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
