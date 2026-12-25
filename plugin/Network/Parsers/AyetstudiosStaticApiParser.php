<?php

namespace SimpleOfferwall\Network\Parsers;

use SimpleOfferwall\Network\Dto\OfferRow;

if (!defined('ABSPATH')) {
  exit();
}

/** /offers/get/{adslot}?apiKey=… → canonical row (§10.5.2 table). reward_usd is set by the catalog service. */
class AyetstudiosStaticApiParser extends AbstractAyetParser
{
  public function parseOffer(array $o, int $adslotId): OfferRow
  {
    $row = $this->common($o, $adslotId);
    $row['network'] = 'ayetstudios_static';
    $row['payout_usd'] = $this->num($o['payout_usd'] ?? null);
    $row['currency_amount'] = $this->num($o['currency_amount'] ?? null);
    $row['currency_name'] = $o['currency_name'] ?? null;
    $row['daily_cap'] = isset($o['daily_cap']) && is_numeric($o['daily_cap']) ? (int) $o['daily_cap'] : null;
    $row['introduction'] = $o['introduction'] ?? null;
    $row['rules_requirements'] = $o['rules_requirements'] ?? null;
    $row['tasks'] = $o['tasks'] ?? null;
    $row['cpe_instructions'] = null;  // static_api uses `tasks`
    // not returned by static_api
    $row['payout'] = null;
    $row['payout_base'] = null;
    $row['payout_name'] = null;
    $row['button_text'] = null;
    $row['offer_status'] = 'active';
    $row['offer_status_days_left'] = null;
    $row['priority'] = null;
    $row['require_reservation'] = 0;
    $row['reward_usd'] = 0.0;
    return new OfferRow($row);
  }
}
