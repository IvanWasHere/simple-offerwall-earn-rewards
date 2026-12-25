<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_users — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_users', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      external_identifier VARCHAR(64) NOT NULL,
      email VARCHAR(191) NOT NULL,
      email_normalized VARCHAR(191) NOT NULL,
      password_hash VARCHAR(255) NOT NULL,
      password_algo VARCHAR(16) NOT NULL DEFAULT 'argon2id',
      status VARCHAR(20) NOT NULL DEFAULT 'active',
      ban_reason VARCHAR(255) NULL,
      balance DECIMAL(14,4) NOT NULL DEFAULT 0,
      pending_balance DECIMAL(14,4) NOT NULL DEFAULT 0,
      lifetime_earned DECIMAL(14,4) NOT NULL DEFAULT 0,
      lifetime_paid_out DECIMAL(14,4) NOT NULL DEFAULT 0,
      country_code CHAR(2) NULL,
      signup_ip VARCHAR(45) NOT NULL,
      signup_device_id BIGINT UNSIGNED NULL,
      email_verified_at DATETIME NULL,
      profile_completed_at DATETIME NULL,
      payout_method VARCHAR(20) NOT NULL DEFAULT 'paypal',
      payout_address VARCHAR(255) NULL,
      payout_method_verified_at DATETIME NULL,
      shoutbox_muted_until DATETIME NULL,
      created_by_admin TINYINT(1) NOT NULL DEFAULT 0,
      admin_note VARCHAR(255) NULL,
      created_at DATETIME NOT NULL,
      updated_at DATETIME NOT NULL,
      last_login_at DATETIME NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_external (external_identifier),
      UNIQUE KEY uniq_email (email_normalized),
      KEY idx_status (status),
      KEY idx_country (country_code)
    ) {$this->charsetCollate}");
  }
};
