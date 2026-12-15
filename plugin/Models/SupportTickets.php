<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_sow_support_tickets (plan §5). */
class SupportTickets extends BaseModel
{
  protected $table = 'sow_support_tickets';
}
