<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_offers (plan §5). */
class Offers extends BaseModel
{
  protected $table = 'ow_earn_reward_offers';

  protected static array $jsonColumns = ['screenshots', 'platforms', 'devices', 'countries', 'state_targeting', 'browser_requirements', 'devices_whitelist', 'devices_blacklist', 'tags', 'i18n', 'cpe_instructions', 'tasks', 'kpi', 'raw_payload'];
}
