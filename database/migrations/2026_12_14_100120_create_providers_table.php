<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_providers — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_providers', "(
      id INT UNSIGNED NOT NULL AUTO_INCREMENT,
      code VARCHAR(40) NOT NULL,
      provider_hash CHAR(6) NOT NULL,
      display_name VARCHAR(120) NOT NULL,
      adapter_class VARCHAR(191) NOT NULL,
      integration_mode VARCHAR(20) NOT NULL,
      is_enabled TINYINT(1) NOT NULL DEFAULT 0,
      is_configured TINYINT(1) NOT NULL DEFAULT 0,
      credentials_encrypted TEXT NULL,
      reward_share_pct DECIMAL(5,2) NULL,
      postback_endpoint VARCHAR(191) NULL,
      postback_param_map LONGTEXT NULL,
      ip_whitelist LONGTEXT NULL,
      ip_whitelist_refreshed_at DATETIME NULL,
      catalog_refresh_interval_sec INT NULL,
      last_refresh_at DATETIME NULL,
      last_refresh_count INT NULL,
      last_error TEXT NULL,
      last_error_at DATETIME NULL,
      last_postback_at DATETIME NULL,
      last_postback_status VARCHAR(20) NULL,
      sort_order INT NOT NULL DEFAULT 0,
      extra_settings LONGTEXT NULL,
      created_at DATETIME NOT NULL,
      updated_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_code (code),
      UNIQUE KEY uniq_provider_hash (provider_hash),
      KEY idx_enabled_mode (is_enabled,integration_mode)
    ) {$this->charsetCollate}");
  }
};
