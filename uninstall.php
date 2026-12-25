<?php

/*
|--------------------------------------------------------------------------
| Uninstall (plugin deleted from the Plugins screen)
|--------------------------------------------------------------------------
|
| Tables are never dropped automatically (§15.3). Data is removed only when an
| administrator explicitly armed it in Settings → Danger zone by typing the
| confirmation phrase (option simpleofferwall_delete_data_on_uninstall = 'DELETE').
|
*/

if (!defined('WP_UNINSTALL_PLUGIN')) {
  exit();
}

if (get_option('simpleofferwall_delete_data_on_uninstall') !== 'DELETE') {
  return;
}

global $wpdb;
$simpleofferwall_tables = ['users', 'user_devices', 'user_sessions', 'user_profile_answers', 'surveys', 'transactions', 'payouts', 'gift_card_codes', 'fraud_events', 'fraud_rules', 'audit_log', 'providers', 'offers', 'user_offers', 'offer_impressions', 'daily_stats', 'campaign_daily_stats', 'support_tickets', 'task_payouts', 'shoutbox_messages', 'bonus_codes', 'bonus_code_redemptions', 'quest_claims', 'leaderboard_payouts'];
foreach ($simpleofferwall_tables as $simpleofferwall_table) {
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall: drop the plugin's own tables
  $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'ow_earn_reward_' . $simpleofferwall_table));
}
foreach (['simpleofferwall_settings', 'simpleofferwall_active_theme', 'simpleofferwall_fallback_key', 'simpleofferwall_adapters_sig', 'simpleofferwall_flush_rewrite', 'simpleofferwall_delete_data_on_uninstall'] as $simpleofferwall_option) {
  delete_option($simpleofferwall_option);
}
// WP Bones migration bookkeeping lives in an option named after the plugin slug
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: bulk-delete the plugin's options and transients
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'simpleofferwall\_%' OR option_name LIKE 'simple\_offerwall\_%' OR option_name LIKE '\_transient\_ow\_earn\_reward\_%' OR option_name LIKE '\_transient\_timeout\_ow\_earn\_reward\_%'");
