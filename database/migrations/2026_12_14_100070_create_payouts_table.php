<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_payouts — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_payouts', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      user_id BIGINT UNSIGNED NOT NULL,
      method VARCHAR(20) NOT NULL,
      amount_usd DECIMAL(14,4) NOT NULL,
      fee_usd DECIMAL(14,4) NOT NULL DEFAULT 0,
      currency VARCHAR(10) NOT NULL DEFAULT 'USD',
      destination VARCHAR(255) NOT NULL,
      gift_card_code_id BIGINT UNSIGNED NULL,
      status VARCHAR(20) NOT NULL DEFAULT 'requested',
      external_payout_id VARCHAR(80) NULL,
      requested_at DATETIME NOT NULL,
      approved_at DATETIME NULL,
      approved_by BIGINT UNSIGNED NULL,
      processed_at DATETIME NULL,
      processor_note VARCHAR(255) NULL,
      rejection_reason VARCHAR(255) NULL,
      audit_payload LONGTEXT NULL,
      PRIMARY KEY  (id),
      KEY idx_user (user_id),
      KEY idx_status (status),
      KEY idx_requested (requested_at)
    ) {$this->charsetCollate}");
  }
};
