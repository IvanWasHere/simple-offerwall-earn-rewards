<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_fraud_events (plan §5). */
class FraudEvents extends BaseModel
{
  protected $table = 'ow_earn_reward_fraud_events';

  protected static array $jsonColumns = ['detail'];
}
