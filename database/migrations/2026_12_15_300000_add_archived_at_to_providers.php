<?php

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own custom tables; one-time schema migration

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_providers.archived_at: networks with transactions can't be deleted, only archived
 * (hidden from admin lists, disabled, their offers hidden from users).
 */
return new class extends Migration {
  public function up()
  {
    global $wpdb;
    $table = $this->table('ow_earn_reward_providers');
    if (!$wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, 'archived_at'))) {
      $this->query("ALTER TABLE `{$table}` ADD COLUMN archived_at DATETIME NULL AFTER is_configured");
    }
  }
};
