<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_user_sessions — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_user_sessions', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      user_id BIGINT UNSIGNED NOT NULL,
      token_hash CHAR(64) NOT NULL,
      device_id BIGINT UNSIGNED NULL,
      ip VARCHAR(45) NOT NULL,
      user_agent VARCHAR(255) NULL,
      created_at DATETIME NOT NULL,
      last_used_at DATETIME NOT NULL,
      expires_at DATETIME NOT NULL,
      revoked_at DATETIME NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_token (token_hash),
      KEY idx_user (user_id),
      KEY idx_expires (expires_at)
    ) {$this->charsetCollate}");
  }
};
