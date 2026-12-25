<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_support_tickets — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_support_tickets', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      user_id BIGINT UNSIGNED NOT NULL,
      category VARCHAR(20) NOT NULL,
      subject VARCHAR(191) NOT NULL,
      message TEXT NOT NULL,
      status VARCHAR(20) NOT NULL DEFAULT 'open',
      transaction_id BIGINT UNSIGNED NULL,
      network VARCHAR(40) NULL,
      network_campaign_id BIGINT NULL,
      amount_claimed_usd DECIMAL(14,4) NULL,
      admin_response TEXT NULL,
      granted_reward_usd DECIMAL(14,4) NULL,
      granted_tx_id BIGINT UNSIGNED NULL,
      resolved_by BIGINT UNSIGNED NULL,
      resolved_at DATETIME NULL,
      created_at DATETIME NOT NULL,
      updated_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      KEY idx_user (user_id),
      KEY idx_status (status,created_at),
      KEY idx_created (created_at)
    ) {$this->charsetCollate}");
  }
};
