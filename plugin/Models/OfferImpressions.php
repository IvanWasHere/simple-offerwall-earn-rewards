<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_offer_impressions (plan §5). */
class OfferImpressions extends BaseModel
{
  protected $table = 'ow_earn_reward_offer_impressions';
}
