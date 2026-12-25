<?php

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own custom tables; one-time schema migration and backfill

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * Engagement features: public profile, referrals, daily bonus streak, quests, bonus codes,
 * leaderboard prize payouts.
 */
return new class extends Migration {
  public function up()
  {
    global $wpdb;
    $users = $this->table('ow_earn_reward_users');
    $cols = array_map('strtolower', (array) $wpdb->get_col($wpdb->prepare('DESCRIBE %i', $users), 0));
    $add = [
      'display_name' => "VARCHAR(40) NULL AFTER email",
      'profile_public' => "TINYINT(1) NOT NULL DEFAULT 1 AFTER display_name",
      'referral_code' => "VARCHAR(40) NULL AFTER profile_public",
      'referred_by' => "BIGINT UNSIGNED NULL AFTER referral_code",
      'referral_earned_usd' => "DECIMAL(14,4) NOT NULL DEFAULT 0 AFTER lifetime_paid_out",
      'daily_streak' => "INT NOT NULL DEFAULT 0 AFTER referral_earned_usd",
      'last_daily_claim' => "DATE NULL AFTER daily_streak",
      'ui_prefs' => "TEXT NULL AFTER last_daily_claim",
      'last_seen_at' => "DATETIME NULL AFTER last_login_at",
    ];
    foreach ($add as $col => $def) {
      if (!in_array($col, $cols, true)) {
        $this->query("ALTER TABLE `{$users}` ADD COLUMN {$col} {$def}");
      }
    }
    $idx = (array) $wpdb->get_col($wpdb->prepare('SHOW INDEX FROM %i', $users), 2);
    if (!in_array('uniq_referral_code', $idx, true)) {
      $this->query("ALTER TABLE `{$users}` ADD UNIQUE KEY uniq_referral_code (referral_code), ADD KEY idx_referred_by (referred_by)");
    }
    // backfill referral codes
    foreach ((array) $wpdb->get_col($wpdb->prepare('SELECT id FROM %i WHERE referral_code IS NULL', $users)) as $id) {
      $wpdb->update($users, ['referral_code' => \SimpleOfferwall\Services\ReferralService::generateCode()], ['id' => (int) $id]);
    }

    $this->create('ow_earn_reward_bonus_codes', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      code VARCHAR(40) NOT NULL,
      reward_coins INT NOT NULL,
      max_uses INT NULL,
      uses INT NOT NULL DEFAULT 0,
      min_lifetime_coins INT NOT NULL DEFAULT 0,
      expires_at DATETIME NULL,
      is_active TINYINT(1) NOT NULL DEFAULT 1,
      note VARCHAR(191) NULL,
      created_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_code (code)
    ) {$this->charsetCollate}");

    $this->create('ow_earn_reward_bonus_code_redemptions', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      code_id BIGINT UNSIGNED NOT NULL,
      user_id BIGINT UNSIGNED NOT NULL,
      transaction_id BIGINT UNSIGNED NULL,
      created_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_code_user (code_id,user_id),
      KEY idx_user (user_id)
    ) {$this->charsetCollate}");

    $this->create('ow_earn_reward_quest_claims', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      user_id BIGINT UNSIGNED NOT NULL,
      quest_key VARCHAR(60) NOT NULL,
      period_key VARCHAR(20) NOT NULL,
      reward_coins INT NOT NULL,
      transaction_id BIGINT UNSIGNED NULL,
      created_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_claim (user_id,quest_key,period_key)
    ) {$this->charsetCollate}");

    $this->create('ow_earn_reward_leaderboard_payouts', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      board VARCHAR(20) NOT NULL,
      period VARCHAR(10) NOT NULL,
      period_key VARCHAR(20) NOT NULL,
      rank_pos INT NOT NULL,
      user_id BIGINT UNSIGNED NOT NULL,
      earned_coins INT NOT NULL,
      bonus_coins INT NOT NULL,
      transaction_id BIGINT UNSIGNED NULL,
      created_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_slot (board,period,period_key,rank_pos),
      KEY idx_user (user_id)
    ) {$this->charsetCollate}");
  }
};
