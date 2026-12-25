<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_campaign_daily_stats — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_campaign_daily_stats', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      network VARCHAR(40) NOT NULL,
      campaign_type VARCHAR(10) NOT NULL,
      network_campaign_id BIGINT NOT NULL,
      campaign_name VARCHAR(255) NULL,
      day DATE NOT NULL,
      clicks INT NOT NULL DEFAULT 0,
      conversions INT NOT NULL DEFAULT 0,
      chargebacks INT NOT NULL DEFAULT 0,
      reward_usd DECIMAL(14,4) NOT NULL DEFAULT 0,
      payout_usd DECIMAL(14,4) NOT NULL DEFAULT 0,
      updated_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_campaign_day (network,network_campaign_id,day),
      KEY idx_day (day),
      KEY idx_name (campaign_name)
    ) {$this->charsetCollate}");
  }
};
