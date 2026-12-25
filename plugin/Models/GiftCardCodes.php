<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_gift_card_codes (plan §5). */
class GiftCardCodes extends BaseModel
{
  protected $table = 'ow_earn_reward_gift_card_codes';
}
