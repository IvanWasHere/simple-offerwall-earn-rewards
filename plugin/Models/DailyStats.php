<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_daily_stats (plan §5). */
class DailyStats extends BaseModel
{
  protected $table = 'ow_earn_reward_daily_stats';
}
