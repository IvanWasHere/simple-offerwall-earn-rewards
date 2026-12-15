<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_sow_user_devices (plan §5). */
class UserDevices extends BaseModel
{
  protected $table = 'sow_user_devices';
}
