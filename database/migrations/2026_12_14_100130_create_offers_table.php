<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_offers — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_offers', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      network VARCHAR(40) NOT NULL,
      network_offer_id BIGINT NOT NULL,
      adslot_id BIGINT NOT NULL,
      name VARCHAR(255) NOT NULL,
      description TEXT NULL,
      icon VARCHAR(512) NULL,
      icon_large VARCHAR(512) NULL,
      video_url VARCHAR(512) NULL,
      video_url_vp9 VARCHAR(512) NULL,
      screenshots LONGTEXT NULL,
      landing_page VARCHAR(512) NULL,
      category VARCHAR(64) NULL,
      conversion_type VARCHAR(20) NOT NULL,
      conversion_time INT NULL,
      max_conversion_time INT NULL,
      payout DECIMAL(14,4) NULL,
      payout_base DECIMAL(14,4) NULL,
      payout_name VARCHAR(64) NULL,
      payout_usd DECIMAL(14,4) NULL,
      currency_amount DECIMAL(14,4) NULL,
      currency_name VARCHAR(40) NULL,
      reward_usd DECIMAL(14,4) NOT NULL,
      epc DECIMAL(10,4) NULL,
      rating VARCHAR(8) NULL,
      button_text VARCHAR(32) NULL,
      platforms LONGTEXT NOT NULL,
      platform VARCHAR(20) NULL,
      devices LONGTEXT NOT NULL,
      countries LONGTEXT NOT NULL,
      state_targeting LONGTEXT NULL,
      min_android_version VARCHAR(20) NULL,
      max_android_version VARCHAR(20) NULL,
      min_ios_version VARCHAR(20) NULL,
      max_ios_version VARCHAR(20) NULL,
      browser_requirements LONGTEXT NULL,
      devices_whitelist LONGTEXT NULL,
      devices_blacklist LONGTEXT NULL,
      daily_cap INT NULL,
      tags LONGTEXT NULL,
      require_reservation TINYINT(1) NOT NULL DEFAULT 0,
      has_installation_callback TINYINT(1) NOT NULL DEFAULT 0,
      payment_required TINYINT(1) NOT NULL DEFAULT 0,
      store_id VARCHAR(120) NULL,
      offer_owner INT NULL,
      score INT NULL,
      priority INT NULL,
      offer_complexity VARCHAR(20) NULL,
      offer_status VARCHAR(20) NOT NULL DEFAULT 'active',
      offer_status_days_left INT NULL,
      start_date DATETIME NULL,
      end_date DATETIME NULL,
      created_at DATETIME NULL,
      tracking_link_tpl VARCHAR(1024) NOT NULL,
      impression_url VARCHAR(512) NULL,
      support_url VARCHAR(512) NULL,
      introduction TEXT NULL,
      rules_requirements TEXT NULL,
      conversion_instructions_short TEXT NULL,
      conversion_instructions_long TEXT NULL,
      i18n LONGTEXT NULL,
      cpe_instructions LONGTEXT NULL,
      cpe_total_rewards_currency_name VARCHAR(40) NULL,
      cpe_progressbar_percentage VARCHAR(8) NULL,
      tasks LONGTEXT NULL,
      kpi LONGTEXT NULL,
      raw_payload LONGTEXT NULL,
      first_seen_at DATETIME NOT NULL,
      last_refreshed_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_network_offer (network,network_offer_id),
      KEY idx_adslot_status (adslot_id,offer_status),
      KEY idx_status (offer_status),
      KEY idx_refresh (last_refreshed_at),
      KEY idx_conversion_type (conversion_type)
    ) {$this->charsetCollate}");
  }
};
