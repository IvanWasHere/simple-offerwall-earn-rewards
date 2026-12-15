<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_sow_campaign_daily_stats (plan §5). */
class CampaignDailyStats extends BaseModel
{
  protected $table = 'sow_campaign_daily_stats';
}
