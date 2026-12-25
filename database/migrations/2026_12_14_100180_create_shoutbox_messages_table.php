<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_shoutbox_messages — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_shoutbox_messages', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      user_id BIGINT UNSIGNED NOT NULL,
      message VARCHAR(280) NOT NULL,
      is_hidden TINYINT(1) NOT NULL DEFAULT 0,
      hidden_by BIGINT UNSIGNED NULL,
      hidden_at DATETIME NULL,
      created_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      KEY idx_user (user_id),
      KEY idx_visible (is_hidden,id)
    ) {$this->charsetCollate}");
  }
};
