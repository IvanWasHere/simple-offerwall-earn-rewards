<?php

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; one-time data fix

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * Earlier versions seeded a payout fraud rule "Block account < 7d old" that duplicated the
 * "Min account age for payouts" setting: lowering the setting had no effect and users only saw
 * "Your payout request could not be accepted". Disable that rule (not delete: an admin can turn it
 * back on under Fraud → Rules), but only while it is still the untouched default.
 */
return new class extends Migration {
  public function up()
  {
    global $wpdb;
    $table = $this->table('ow_earn_reward_fraud_rules');
    if (!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table))) {
      return;
    }
    $default = wp_json_encode(['field' => 'user.age_days', 'op' => '<', 'value' => 7]);
    $wpdb->query($wpdb->prepare(
      "UPDATE %i SET is_enabled = 0, updated_at = %s WHERE scope = 'payout' AND name = %s AND expression = %s AND action = 'block' AND is_enabled = 1",
      $table,
      current_time('mysql'),
      'Block account < 7d old',
      $default
    ));
  }
};
