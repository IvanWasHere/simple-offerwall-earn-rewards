<?php

namespace SimpleOfferwall\Network\Parsers;

use SimpleOfferwall\Network\Dto\OfferRow;

if (!defined('ABSPATH')) {
  exit();
}

/** Torox GET /partner/campaigns object → canonical row. reward_usd is set by the catalog service. */
class ToroxApiParser implements OfferParserInterface
{
  /** Torox os → our platforms ("web" is desktop only at Torox, "mobile" is iOS and Android). */
  private const OS = ['ios' => ['ios'], 'android' => ['android'], 'mobile' => ['ios', 'android'], 'web' => ['desktop']];

  public function parseOffer(array $o, int $adslotId): OfferRow
  {
    $id = (int) ($o['offerId'] ?? 0);
    $list = fn($v) => array_values(array_filter(array_map('trim', is_array($v) ? $v : explode(',', (string) $v)), 'strlen'));
    $platforms = [];
    foreach ($list($o['os'] ?? '') as $os) {
      $platforms = array_merge($platforms, self::OS[strtolower($os)] ?? []);
    }
    $countries = array_map('strtoupper', $list($o['geos'] ?? ''));
    $verticals = $list($o['verticalNames'] ?? '');
    $num = fn($v) => is_numeric($v) ? (float) $v : null;
    $cta = trim((string) ($o['callToAction'] ?? ''));

    $events = array_values(array_filter((array) ($o['events'] ?? []), 'is_array'));
    usort($events, fn($a, $b) => (int) ($a['orderId'] ?? 0) <=> (int) ($b['orderId'] ?? 0));

    return new OfferRow([
      'network_offer_id' => $id,
      'adslot_id' => $adslotId,
      'name' => mb_substr(trim((string) ($o['name'] ?? '')) ?: "Offer {$id}", 0, 255),
      'description' => isset($o['description']) ? (string) $o['description'] : null,
      'icon' => $o['image'] ?? null,
      'icon_large' => $o['coverImage'] ?? null,
      'landing_page' => isset($o['landingUrl']) && strlen((string) $o['landingUrl']) <= 512 ? (string) $o['landingUrl'] : null,
      'category' => $verticals ? mb_substr($verticals[0], 0, 64) : 'Other',
      'conversion_type' => strtolower((string) ($o['payoutType'] ?? '')) ?: 'cpa',
      'payout_usd' => $num($o['payout'] ?? null),
      'currency_amount' => $num($o['amount'] ?? null),
      'platforms' => array_values(array_unique($platforms)),
      'devices' => [],
      'countries' => in_array('AA', $countries, true) ? [] : $countries, // AA = all countries
      'store_id' => isset($o['packageId']) ? mb_substr((string) $o['packageId'], 0, 120) : null,
      'tags' => $verticals,
      'rules_requirements' => isset($o['disclaimer']) ? (string) $o['disclaimer'] : null,
      'conversion_instructions_short' => $cta !== '' ? $cta : null,
      // names only: the event amounts are publisher revenue / placement currency, not this site's reward
      'tasks' => $events ? array_map(fn($e) => ['name' => (string) ($e['eventName'] ?? '')], $events) : null,
      'offer_status' => 'active',
      // never opened: ToroxAdapter::resolveClickUrl() asks Torox for a link per user and click
      'tracking_link_tpl' => 'https://torox.io/?campaign_id=' . $id,
      'reward_usd' => 0.0,
      'raw_payload' => $o,
    ]);
  }
}
