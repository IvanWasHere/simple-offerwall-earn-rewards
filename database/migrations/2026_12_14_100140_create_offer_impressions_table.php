<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_offer_impressions — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_offer_impressions', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      user_id BIGINT UNSIGNED NOT NULL,
      offer_id BIGINT UNSIGNED NOT NULL,
      event VARCHAR(20) NOT NULL,
      device_id BIGINT UNSIGNED NULL,
      ip VARCHAR(45) NULL,
      created_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      KEY idx_user_offer (user_id,offer_id),
      KEY idx_offer_event (offer_id,event,created_at),
      KEY idx_user_event (user_id,event,created_at)
    ) {$this->charsetCollate}");
  }
};
