<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_audit_log (plan §5). */
class AuditLog extends BaseModel
{
  protected $table = 'ow_earn_reward_audit_log';

  protected static array $jsonColumns = ['detail'];
}
