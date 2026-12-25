<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_campaign_daily_stats (plan §5). */
class CampaignDailyStats extends BaseModel
{
  protected $table = 'ow_earn_reward_campaign_daily_stats';
}
