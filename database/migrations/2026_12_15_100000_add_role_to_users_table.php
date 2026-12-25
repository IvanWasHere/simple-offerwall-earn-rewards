<?php

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own custom tables; one-time schema migration

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_users.role: 'user' (portal user) | 'admin' (plugin admin, logs in at /survey/admin).
 */
return new class extends Migration {
  public function up()
  {
    global $wpdb;
    $table = $this->table('ow_earn_reward_users');
    $has = $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, 'role'));
    if (!$has) {
      $this->query("ALTER TABLE `{$table}` ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'user' AFTER status, ADD KEY idx_role (role)");
    }
  }
};
