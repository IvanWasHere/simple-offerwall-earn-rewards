<?php

/**
 * Plugin Name: Simple Offerwall Earn Rewards
 * Plugin URI: https://ivanwashere.github.io/simple-offerwall-earn-rewards/
 * Description: Turns WordPress into a Get-Paid-To portal: independent user accounts, ayeT-Studios surveys and offers, multiple networks, postbacks, payouts, fraud prevention, support tickets and a shoutbox.
 * Version: 0.1.0
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * Author: SimpleOfferwall
 * License: GPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: simple-offerwall-earn-rewards
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
  exit();
}

define('OW_EARN_REWARD_PLUGIN_FILE', __FILE__);
define('OW_EARN_REWARD_PLUGIN_DIR', __DIR__);
define('OW_EARN_REWARD_VERSION', '0.1.0');

// vendor/ is not in the git repository, only in the release zip: a source checkout would otherwise be a fatal error.
if (!is_readable(__DIR__ . '/vendor/autoload.php')) {
  $ow_earn_reward_missing_vendor = static function () {
    return __('Simple Offerwall Earn Rewards cannot run because its vendor/ folder is missing. You probably installed the source code instead of the release zip. Install simple-offerwall-earn-rewards-<version>.zip from the GitHub Releases page, or run "composer install --no-dev" in the plugin folder.', 'simple-offerwall-earn-rewards');
  };

  // Refuse activation: the real activation hook (tables, default accounts) is not loaded and would be skipped.
  register_activation_hook(__FILE__, static function () use ($ow_earn_reward_missing_vendor) {
    wp_die(esc_html($ow_earn_reward_missing_vendor()), '', ['back_link' => true]);
  });

  // Already active (e.g. an incomplete upload): stay active but idle until the files are back.
  add_action('admin_notices', static function () use ($ow_earn_reward_missing_vendor) {
    if (current_user_can('activate_plugins')) {
      printf('<div class="notice notice-error"><p>%s</p></div>', esc_html($ow_earn_reward_missing_vendor()));
    }
  });

  return;
}

require_once __DIR__ . '/bootstrap/autoload.php';
