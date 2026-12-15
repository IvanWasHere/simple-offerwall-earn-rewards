<?php

/**
 * Plugin Name: SimpleOfferwall
 * Plugin URI: https://example.com/simple-offerwall
 * Description: Turns WordPress into a Get-Paid-To portal: independent user accounts, ayeT-Studios surveys and offers, multiple networks, postbacks, payouts, fraud prevention, support tickets and a shoutbox.
 * Version: 1.2.1
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: SimpleOfferwall
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: simple-offerwall
 * Domain Path: languages
 */

if (!defined('ABSPATH')) {
  exit();
}

define('SOW_PLUGIN_FILE', __FILE__);
define('SOW_PLUGIN_DIR', __DIR__);
define('SOW_VERSION', '1.2.1');

require_once __DIR__ . '/bootstrap/autoload.php';
