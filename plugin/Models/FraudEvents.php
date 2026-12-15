<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_sow_fraud_events (plan §5). */
class FraudEvents extends BaseModel
{
  protected $table = 'sow_fraud_events';

  protected static array $jsonColumns = ['detail'];
}
