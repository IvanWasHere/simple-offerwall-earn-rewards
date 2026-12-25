<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_transactions — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_transactions', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      user_id BIGINT UNSIGNED NOT NULL,
      network VARCHAR(40) NOT NULL,
      network_transaction_id VARCHAR(80) NOT NULL,
      external_identifier VARCHAR(64) NOT NULL,
      type VARCHAR(20) NOT NULL,
      direction VARCHAR(6) NOT NULL,
      payout_usd DECIMAL(14,4) NOT NULL,
      reward_usd DECIMAL(14,4) NOT NULL,
      currency_amount DECIMAL(14,4) NULL,
      currency_identifier VARCHAR(40) NULL,
      survey_id BIGINT NULL,
      offer_id BIGINT NULL,
      offer_name VARCHAR(255) NULL,
      adslot_id BIGINT NULL,
      device_id BIGINT UNSIGNED NULL,
      callback_type VARCHAR(20) NULL,
      callback_ts DATETIME NULL,
      click_date DATETIME NULL,
      status VARCHAR(20) NOT NULL DEFAULT 'pending',
      confirm_after DATETIME NULL,
      hold_reason VARCHAR(255) NULL,
      raw_payload LONGTEXT NULL,
      is_chargeback TINYINT(1) NOT NULL DEFAULT 0,
      chargeback_reason VARCHAR(255) NULL,
      created_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_network_tid (network,network_transaction_id),
      KEY idx_user (user_id),
      KEY idx_status (status),
      KEY idx_created (created_at),
      KEY idx_survey (survey_id)
    ) {$this->charsetCollate}");
  }
};
