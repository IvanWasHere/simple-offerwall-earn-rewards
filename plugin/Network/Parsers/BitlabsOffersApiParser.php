<?php

namespace SimpleOfferwall\Network\Parsers;

use SimpleOfferwall\Network\BitlabsDefaults;
use SimpleOfferwall\Network\Dto\OfferRow;

if (!defined('ABSPATH')) {
  exit();
}

/** BitLabs GET /v2/client/offers object → canonical row. */
class BitlabsOffersApiParser implements OfferParserInterface
{
  public function parseOffer(array $o, int $adslotId): OfferRow
  {
    $id = (int) ($o['id'] ?? 0);
    $events = array_values(array_filter((array) ($o['events'] ?? []), 'is_array'));
    $payouts = array_filter(array_map(fn($e) => BitlabsDefaults::number($e['payout'] ?? null), $events), fn($v) => $v !== null);
    $categories = array_values(array_filter(array_map('strval', (array) ($o['categories'] ?? []))));
    $requirements = trim((string) ($o['requirements'] ?? ''));
    $expires = !empty($o['offer_expires_at']) ? strtotime((string) $o['offer_expires_at']) : false;

    // links and progress are personal to the user who fetched the list; this row is shared by everyone
    $raw = array_diff_key($o, array_flip(['click_url', 'continue_url', 'impression_url', 'support_url']));
    $raw['events'] = array_map(fn($e) => array_diff_key($e, array_flip(['status', 'timestamp', 'time_played', 'hash'])), $events);

    return new OfferRow([
      'network_offer_id' => $id,
      'adslot_id' => $adslotId,
      'name' => mb_substr(trim((string) ($o['anchor'] ?? $o['product_name'] ?? '')) ?: "Offer {$id}", 0, 255),
      'description' => isset($o['description']) ? (string) $o['description'] : null,
      'icon' => $o['icon_url'] ?? null,
      'category' => !empty($o['is_game']) ? 'Games' : mb_substr($categories[0] ?? 'Other', 0, 64),
      'conversion_type' => count($events) > 1 ? 'cpe' : 'cpa',
      'payout' => BitlabsDefaults::number($o['total_points'] ?? null),          // app currency (currency reward mode)
      'payout_usd' => $payouts ? round(array_sum($payouts), 4) : null,          // sum of all events
      'epc' => BitlabsDefaults::number($o['epc'] ?? null),
      'platforms' => [],                                                        // targeted by BitLabs (ip + user agent)
      'devices' => [],
      'countries' => [],
      'tags' => $categories,
      'rules_requirements' => $requirements !== '' ? $requirements : null,
      'conversion_instructions_short' => $requirements !== '' ? $requirements : null,
      'tasks' => $events ? array_map(fn($e) => ['name' => (string) ($e['name'] ?? '')], $events) : null,
      'end_date' => $expires ? gmdate('Y-m-d H:i:s', $expires) : null,
      'offer_status' => 'active',
      // never opened: BitlabsOffersAdapter::resolveClickUrl() fetches the clicking user's own link
      'tracking_link_tpl' => BitlabsDefaults::API_BASE . 'offers?offer_ids=' . $id,
      'reward_usd' => 0.0,
      'raw_payload' => $raw,
    ]);
  }
}
