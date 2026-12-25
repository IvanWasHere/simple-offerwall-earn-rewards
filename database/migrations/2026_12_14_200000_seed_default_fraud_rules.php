<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * Appendix A — default fraud rules, seeded once.
 */
return new class extends Migration {
  public function up()
  {
    if (!$this->isEmpty('ow_earn_reward_fraud_rules')) {
      return;
    }

    $rules = [
      ['signup', 'Block signup from VPN', ['field' => 'ip_is_vpn', 'op' => '==', 'value' => true], 'block'],
      ['signup', 'Block duplicate fingerprint (30d)', ['field' => 'duplicate_fp_30d', 'op' => '==', 'value' => true], 'block'],
      ['signup', 'Soft-block duplicate IP (30d)', ['field' => 'duplicate_ip_30d', 'op' => '==', 'value' => true], 'review'],
      ['postback', 'Hold high pending USD/day', ['field' => 'user.pending_today_usd', 'op' => '>', 'value' => 50], 'review'],
      ['postback', 'Block banned device', ['field' => 'device.is_banned', 'op' => '==', 'value' => true], 'void'],
      // no account-age payout rule: Settings → Payouts → "Min account age for payouts" handles that (one place to change it)
      ['payout', 'Block country blacklist', ['field' => 'user.country_code', 'op' => 'in', 'value' => ['RU', 'IR', 'KP']], 'block'],
      ['ticket', 'Flag repeat reward-grant claimers', ['field' => 'user.tickets_granted_last_30d', 'op' => '>=', 'value' => 2], 'review'],
    ];

    global $wpdb;
    $now = current_time('mysql');
    foreach ($rules as [$scope, $name, $expr, $action]) {
      $sql = $wpdb->prepare('(name, scope, expression, action, is_enabled, created_at, updated_at) VALUES (%s, %s, %s, %s, 1, %s, %s)', $name, $scope, wp_json_encode($expr), $action, $now, $now);
      $this->insert('ow_earn_reward_fraud_rules', $sql);
    }
  }
};
