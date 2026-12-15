<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_sow_shoutbox_messages (plan §5). */
class ShoutboxMessages extends BaseModel
{
  protected $table = 'sow_shoutbox_messages';
}
