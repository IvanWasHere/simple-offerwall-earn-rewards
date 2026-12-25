<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_daily_stats — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_daily_stats', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      day DATE NOT NULL,
      signups INT NOT NULL DEFAULT 0,
      logins INT NOT NULL DEFAULT 0,
      clicks INT NOT NULL DEFAULT 0,
      conversions INT NOT NULL DEFAULT 0,
      chargebacks INT NOT NULL DEFAULT 0,
      reward_usd DECIMAL(14,4) NOT NULL DEFAULT 0,
      payout_usd DECIMAL(14,4) NOT NULL DEFAULT 0,
      manual_credits INT NOT NULL DEFAULT 0,
      payout_requests INT NOT NULL DEFAULT 0,
      payout_requested_usd DECIMAL(14,4) NOT NULL DEFAULT 0,
      payout_paid INT NOT NULL DEFAULT 0,
      payout_paid_usd DECIMAL(14,4) NOT NULL DEFAULT 0,
      fraud_events INT NOT NULL DEFAULT 0,
      tickets_opened INT NOT NULL DEFAULT 0,
      tickets_resolved INT NOT NULL DEFAULT 0,
      tickets_granted_usd DECIMAL(14,4) NOT NULL DEFAULT 0,
      shoutbox_messages INT NOT NULL DEFAULT 0,
      updated_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_day (day)
    ) {$this->charsetCollate}");
  }
};
