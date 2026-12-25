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

require_once __DIR__ . '/bootstrap/autoload.php';
