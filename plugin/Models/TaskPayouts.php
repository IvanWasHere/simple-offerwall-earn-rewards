<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_task_payouts: requested, paid and rejected payouts of single offer tasks. */
class TaskPayouts extends BaseModel
{
  protected $table = 'ow_earn_reward_task_payouts';
}
