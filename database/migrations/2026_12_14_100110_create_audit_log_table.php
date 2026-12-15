<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_sow_audit_log — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('sow_audit_log', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      actor_type VARCHAR(20) NOT NULL,
      actor_id BIGINT UNSIGNED NULL,
      action VARCHAR(80) NOT NULL,
      target_type VARCHAR(40) NULL,
      target_id BIGINT UNSIGNED NULL,
      detail LONGTEXT NULL,
      created_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      KEY idx_action (action),
      KEY idx_target (target_type,target_id)
    ) {$this->charsetCollate}");
  }
};
