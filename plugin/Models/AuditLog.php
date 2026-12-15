<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_sow_audit_log (plan §5). */
class AuditLog extends BaseModel
{
  protected $table = 'sow_audit_log';

  protected static array $jsonColumns = ['detail'];
}
