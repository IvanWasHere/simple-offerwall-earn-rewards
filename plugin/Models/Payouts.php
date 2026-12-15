<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_sow_payouts (plan §5). */
class Payouts extends BaseModel
{
  protected $table = 'sow_payouts';

  protected static array $jsonColumns = ['audit_payload'];
}
