<?php

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own custom tables; one-time schema migration

use SimpleOfferwall\WPBones\Database\Migration;

/* wp_ow_earn_reward_providers.public_name: the network name users see; empty = display_name (the admin title). */
return new class extends Migration {
  public function up()
  {
    global $wpdb;
    $table = $this->table('ow_earn_reward_providers');
    if (!$wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, 'public_name'))) {
      $this->query("ALTER TABLE `{$table}` ADD COLUMN public_name VARCHAR(120) NULL AFTER display_name");
    }
  }
};
