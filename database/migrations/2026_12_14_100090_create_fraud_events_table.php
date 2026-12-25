<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_fraud_events — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_fraud_events', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      event_type VARCHAR(40) NOT NULL,
      user_id BIGINT UNSIGNED NULL,
      device_id BIGINT UNSIGNED NULL,
      ip VARCHAR(45) NULL,
      severity VARCHAR(10) NOT NULL DEFAULT 'info',
      rule_id INT NULL,
      detail LONGTEXT NULL,
      created_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      KEY idx_user (user_id),
      KEY idx_event (event_type),
      KEY idx_created (created_at)
    ) {$this->charsetCollate}");
  }
};
