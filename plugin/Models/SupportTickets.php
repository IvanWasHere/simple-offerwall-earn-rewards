<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_support_tickets (plan §5). */
class SupportTickets extends BaseModel
{
  protected $table = 'ow_earn_reward_support_tickets';
}
