<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_sow_users.role: 'user' (portal user) | 'admin' (plugin admin, logs in at /survey/admin).
 */
return new class extends Migration {
  public function up()
  {
    global $wpdb;
    $table = $this->table('sow_users');
    $has = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$table}` LIKE %s", 'role'));
    if (!$has) {
      $this->query("ALTER TABLE `{$table}` ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'user' AFTER status, ADD KEY idx_role (role)");
    }
  }
};
