<?php

namespace SimpleOfferwall\Network\Parsers;

use SimpleOfferwall\Network\Dto\OfferRow;

if (!defined('ABSPATH')) {
  exit();
}

/** /offers/offerwall_api/{adslot} → canonical row (§10.5.2 table). */
class AyetstudiosOfferwallApiParser extends AbstractAyetParser
{
  public function parseOffer(array $o, int $adslotId): OfferRow
  {
    $row = $this->common($o, $adslotId);
    $row['network'] = 'ayetstudios_offerwall';
    $row['payout'] = $this->num($o['payout'] ?? null);
    $row['payout_base'] = $this->num($o['payout_base'] ?? null);
    $row['payout_name'] = $o['payout_name'] ?? null;
    $row['payout_usd'] = null;       // offerwall_api returns no USD values
    $row['currency_amount'] = null;
    $firstTaskCurrency = is_array($o['cpe_instructions'][0] ?? null) ? ($o['cpe_instructions'][0]['currency'] ?? null) : null;
    $row['currency_name'] = $o['cpe_total_rewards_currency_name'] ?? $firstTaskCurrency;
    $row['button_text'] = isset($o['button_text']) ? (string) $o['button_text'] : null;
    $row['daily_cap'] = null;
    $row['require_reservation'] = !empty($o['require_reservation']) ? 1 : 0;
    $row['priority'] = isset($o['priority']) ? (int) $o['priority'] : null;
    $row['offer_status'] = (string) ($o['offer_status'] ?? 'active') ?: 'active';
    $row['offer_status_days_left'] = isset($o['offer_status_days_left']) ? (int) $o['offer_status_days_left'] : null;
    $row['introduction'] = null;
    $row['rules_requirements'] = null;
    $row['cpe_instructions'] = $o['cpe_instructions'] ?? null;
    $row['cpe_total_rewards_currency_name'] = $o['cpe_total_rewards_currency_name'] ?? null;
    $row['cpe_progressbar_percentage'] = isset($o['cpe_progressbar_percentage']) ? (string) $o['cpe_progressbar_percentage'] : null;
    $row['tasks'] = null;
    if (empty($row['conversion_instructions_long']) && !empty($o['conversion_instructions'])) {
      $row['conversion_instructions_long'] = (string) $o['conversion_instructions'];
    }
    if (empty($row['category']) && !empty($o['tags']['categories'][0])) {
      $row['category'] = (string) $o['tags']['categories'][0];
    }
    if (!$row['platforms'] && !empty($o['platform'])) {
      $row['platforms'] = [(string) $o['platform']];
    }
    $row['reward_usd'] = 0.0; // set by the caller (share / currency reward mode)
    return new OfferRow($row);
  }
}
