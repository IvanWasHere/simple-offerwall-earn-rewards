<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_sow_gift_card_codes (plan §5). */
class GiftCardCodes extends BaseModel
{
  protected $table = 'sow_gift_card_codes';
}
