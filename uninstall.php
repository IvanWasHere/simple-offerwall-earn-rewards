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
$tables = ['users', 'user_devices', 'user_sessions', 'user_profile_answers', 'surveys', 'transactions', 'payouts', 'gift_card_codes', 'fraud_events', 'fraud_rules', 'audit_log', 'providers', 'offers', 'offer_impressions', 'daily_stats', 'campaign_daily_stats', 'support_tickets', 'shoutbox_messages'];
foreach ($tables as $t) {
  $wpdb->query('DROP TABLE IF EXISTS `' . esc_sql($wpdb->prefix . 'sow_' . $t) . '`');
}
foreach (['simpleofferwall_settings', 'simpleofferwall_active_theme', 'simpleofferwall_fallback_key', 'simpleofferwall_adapters_sig', 'simpleofferwall_flush_rewrite', 'simpleofferwall_delete_data_on_uninstall'] as $opt) {
  delete_option($opt);
}
// WP Bones migration bookkeeping lives in an option named after the plugin slug
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'simpleofferwall\_%' OR option_name LIKE 'simple\_offerwall\_%' OR option_name LIKE '\_transient\_sow\_%' OR option_name LIKE '\_transient\_timeout\_sow\_%'");
