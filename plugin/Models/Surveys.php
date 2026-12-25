<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_surveys (plan §5). */
class Surveys extends BaseModel
{
  protected $table = 'ow_earn_reward_surveys';
}
