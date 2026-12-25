<?php

namespace SimpleOfferwall\Network\Parsers;

use SimpleOfferwall\Network\Dto\OfferRow;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * PrimeEarn Rewarded Offers API (v1.6) — GET /{app_token}/api/v1/offers → canonical row.
 *
 * List offer fields: id (string hash), title, icon, large_image_url, genre, sub_genre, category (game|other),
 * platforms[], reward (user reward in the app's currency, incl. bonus), tracking_url (per user), ranking,
 * cpi / advertiser_cpm / cpa_total (USD), package_name, performance_d0/d7/d30.
 */
class PrimeearnOffersApiParser implements OfferParserInterface
{
  /**
   * PrimeEarn offer ids are string hashes; wp_ow_earn_reward_offers.network_offer_id is a BIGINT, so we store a stable
   * unsigned CRC32 of the hash. The hash itself stays in raw_payload['id'] (used to fetch per-user click links).
   */
  public static function numericId(string $hash): int
  {
    return (int) sprintf('%u', crc32($hash));
  }

  public function parseOffer(array $o, int $adslotId): OfferRow
  {
    $hash = (string) ($o['id'] ?? '');
    $isGame = strtolower((string) ($o['category'] ?? '')) === 'game';
    $payoutUsd = is_numeric($o['cpa_total'] ?? null) ? (float) $o['cpa_total'] : (is_numeric($o['cpi'] ?? null) ? (float) $o['cpi'] : null);
    $platforms = array_values(array_filter(array_map('strtolower', array_map('strval', (array) ($o['platforms'] ?? $o['platform'] ?? [])))));

    return new OfferRow([
      'network_offer_id' => $hash !== '' ? self::numericId($hash) : 0,
      'adslot_id' => $adslotId,
      'name' => trim((string) ($o['title'] ?? $o['app_name'] ?? '')) ?: 'Offer',
      'description' => isset($o['offer_description']) ? (string) $o['offer_description'] : null,
      'icon' => $o['icon'] ?? null,
      'icon_large' => $o['large_image_url'] ?? null,
      'category' => $isGame ? ((string) ($o['genre'] ?? '') ?: 'Games') : 'Other',
      // CPI offers pay on install; everything else is multi-step engagement (sum of task revenue = cpa_total)
      'conversion_type' => is_numeric($o['cpi'] ?? null) && !is_numeric($o['cpa_total'] ?? null) ? 'cpi' : 'cpe',
      'payout' => is_numeric($o['reward'] ?? null) ? (float) $o['reward'] : null,   // app currency (currency reward mode)
      'payout_usd' => $payoutUsd,
      'platforms' => $platforms,
      'devices' => [],
      'countries' => [],                                                             // geo is targeted by PrimeEarn (ip)
      'store_id' => isset($o['package_name']) ? (string) $o['package_name'] : null,
      'score' => isset($o['ranking']) && $o['ranking'] !== null ? (string) $o['ranking'] : null,
      'tags' => array_values(array_filter([$o['genre'] ?? null, $o['sub_genre'] ?? null])),
      'offer_status' => 'active',
      'tracking_link_tpl' => (string) ($o['tracking_url'] ?? ''),
      'reward_usd' => 0.0,                                                           // set by OfferService (reward mode)
      'raw_payload' => $o,
    ]);
  }
}
