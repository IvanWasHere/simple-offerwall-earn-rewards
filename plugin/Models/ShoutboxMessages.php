<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_shoutbox_messages (plan §5). */
class ShoutboxMessages extends BaseModel
{
  protected $table = 'ow_earn_reward_shoutbox_messages';
}
