<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_task_payouts: one row per offer task a user asked to be paid for, or an admin paid.
 *
 * active_key is set while a row is requested or paid and NULL once rejected, so its unique index allows one
 * open request and one payout per user and task. It is built from the network's campaign id: rows of
 * wp_ow_earn_reward_offers are deleted when a campaign goes away and get a new id if it comes back.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_task_payouts', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      user_id BIGINT UNSIGNED NOT NULL,
      ticket_id BIGINT UNSIGNED NULL,
      network VARCHAR(40) NOT NULL,
      network_offer_id BIGINT NOT NULL,
      offer_name VARCHAR(255) NOT NULL,
      task_key VARCHAR(40) NOT NULL,
      task_name VARCHAR(255) NOT NULL,
      active_key CHAR(40) NULL,
      status VARCHAR(20) NOT NULL DEFAULT 'requested',
      requested_usd DECIMAL(14,4) NULL,
      paid_usd DECIMAL(14,4) NULL,
      transaction_id BIGINT UNSIGNED NULL,
      resolved_by BIGINT UNSIGNED NULL,
      resolved_at DATETIME NULL,
      created_at DATETIME NOT NULL,
      updated_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_active (active_key),
      KEY idx_ticket (ticket_id),
      KEY idx_user_offer (user_id,network,network_offer_id)
    ) {$this->charsetCollate}");
  }
};
