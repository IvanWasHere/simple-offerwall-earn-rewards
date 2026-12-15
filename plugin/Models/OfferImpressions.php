<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_sow_offer_impressions (plan §5). */
class OfferImpressions extends BaseModel
{
  protected $table = 'sow_offer_impressions';
}
