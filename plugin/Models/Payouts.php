<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_payouts (plan §5). */
class Payouts extends BaseModel
{
  protected $table = 'ow_earn_reward_payouts';

  protected static array $jsonColumns = ['audit_payload'];
}
