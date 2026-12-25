<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_gift_card_codes — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_gift_card_codes', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      brand VARCHAR(40) NOT NULL,
      face_value_usd DECIMAL(14,4) NOT NULL,
      code_encrypted VARBINARY(255) NOT NULL,
      code_hash CHAR(64) NOT NULL,
      status VARCHAR(20) NOT NULL DEFAULT 'available',
      reserved_for_payout_id BIGINT UNSIGNED NULL,
      used_at DATETIME NULL,
      uploaded_at DATETIME NOT NULL,
      uploaded_by BIGINT UNSIGNED NULL,
      PRIMARY KEY  (id),
      KEY idx_brand_face (brand,face_value_usd),
      KEY idx_status (status),
      UNIQUE KEY uniq_code (code_hash)
    ) {$this->charsetCollate}");
  }
};
