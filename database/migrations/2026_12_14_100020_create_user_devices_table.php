<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_user_devices — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_user_devices', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      user_id BIGINT UNSIGNED NOT NULL,
      fingerprint_hash CHAR(64) NOT NULL,
      ip VARCHAR(45) NOT NULL,
      ip_country CHAR(2) NULL,
      ip_is_vpn TINYINT(1) NOT NULL DEFAULT 0,
      user_agent VARCHAR(255) NOT NULL,
      client_hints TEXT NULL,
      language VARCHAR(64) NULL,
      is_first_device TINYINT(1) NOT NULL DEFAULT 0,
      is_banned TINYINT(1) NOT NULL DEFAULT 0,
      first_seen_at DATETIME NOT NULL,
      last_seen_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      KEY idx_user (user_id),
      KEY idx_fp (fingerprint_hash),
      KEY idx_ip (ip),
      KEY idx_seen (last_seen_at)
    ) {$this->charsetCollate}");
  }
};
