<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_user_offers: the personal part of an offerwall_api offer, one row per user and offer. */
class UserOffers extends BaseModel
{
  protected $table = 'ow_earn_reward_user_offers';

  protected static array $jsonColumns = ['details'];
}
