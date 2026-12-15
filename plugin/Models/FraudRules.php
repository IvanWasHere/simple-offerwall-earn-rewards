<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_sow_fraud_rules (plan §5). */
class FraudRules extends BaseModel
{
  protected $table = 'sow_fraud_rules';

  protected static array $jsonColumns = ['expression'];
}
