<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_fraud_rules (plan §5). */
class FraudRules extends BaseModel
{
  protected $table = 'ow_earn_reward_fraud_rules';

  protected static array $jsonColumns = ['expression'];
}
