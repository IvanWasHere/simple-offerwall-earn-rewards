<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_sow_providers.archived_at: networks with transactions can't be deleted, only archived
 * (hidden from admin lists, disabled, their offers hidden from users).
 */
return new class extends Migration {
  public function up()
  {
    global $wpdb;
    $table = $this->table('sow_providers');
    if (!$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$table}` LIKE %s", 'archived_at'))) {
      $this->query("ALTER TABLE `{$table}` ADD COLUMN archived_at DATETIME NULL AFTER is_configured");
    }
  }
};
