<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_surveys — see simple-offerwall-plan.md §5.
 * Released migrations are never edited: schema changes go in a new migration.
 */
return new class extends Migration {
  public function up()
  {
    $this->create('ow_earn_reward_surveys', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      network VARCHAR(40) NOT NULL,
      network_survey_id BIGINT NOT NULL,
      network_adslot_id BIGINT NOT NULL,
      user_id BIGINT UNSIGNED NOT NULL,
      category VARCHAR(64) NULL,
      category_icon_svg VARCHAR(255) NULL,
      category_icon_gif VARCHAR(255) NULL,
      cpi DECIMAL(14,4) NOT NULL,
      payout_usd_estimated DECIMAL(14,4) NULL,
      loi INT NULL,
      cr DECIMAL(6,4) NULL,
      rating_average DECIMAL(3,2) NULL,
      rating_count INT NULL,
      missing_qualifications INT NOT NULL DEFAULT 0,
      url VARCHAR(512) NOT NULL,
      status VARCHAR(20) NOT NULL DEFAULT 'shown',
      shown_at DATETIME NOT NULL,
      opened_at DATETIME NULL,
      completed_at DATETIME NULL,
      expires_at DATETIME NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_user_survey (user_id,network,network_survey_id),
      KEY idx_network_survey (network,network_survey_id),
      KEY idx_status (status),
      KEY idx_user (user_id)
    ) {$this->charsetCollate}");
  }
};
