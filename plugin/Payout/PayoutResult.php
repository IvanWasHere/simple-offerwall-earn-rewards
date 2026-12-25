<?php

namespace SimpleOfferwall\Payout;

if (!defined('ABSPATH')) {
  exit();
}

final class PayoutResult
{
  /** @param string $status new payout status: approved|processing|paid */
  public function __construct(public string $status = 'approved', public ?string $externalId = null, public ?string $note = null)
  {
  }
}
