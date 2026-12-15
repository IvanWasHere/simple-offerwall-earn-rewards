<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_sow_offers (plan §5). */
class Offers extends BaseModel
{
  protected $table = 'sow_offers';

  protected static array $jsonColumns = ['screenshots', 'platforms', 'devices', 'countries', 'state_targeting', 'browser_requirements', 'devices_whitelist', 'devices_blacklist', 'tags', 'i18n', 'cpe_instructions', 'tasks', 'kpi', 'raw_payload'];
}
