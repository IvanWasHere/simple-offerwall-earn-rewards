<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_sow_daily_stats (plan §5). */
class DailyStats extends BaseModel
{
  protected $table = 'sow_daily_stats';
}
