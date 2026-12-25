<?php

namespace SimpleOfferwall\Network\Parsers;

use SimpleOfferwall\Network\Dto\OfferRow;

if (!defined('ABSPATH')) {
  exit();
}

/** Pure function: one upstream offer object → canonical row (§10.5.2). No DB, no I/O. */
interface OfferParserInterface
{
  public function parseOffer(array $rawOffer, int $adslotId): OfferRow;
}
