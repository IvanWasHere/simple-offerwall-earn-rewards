<?php

// Composer autoloads this file (also under PHPUnit, before ABSPATH exists): only define, never exit.
if (!defined('ABSPATH')) {
  return;
}

/*
|--------------------------------------------------------------------------
| Global helper functions
|--------------------------------------------------------------------------
*/

if (!function_exists('sow_now')) {
  /** Current site-local datetime as 'Y-m-d H:i:s' (MySQL DATETIME). */
  function sow_now(string $modify = ''): string
  {
    $ts = current_time('timestamp');
    if ($modify !== '') {
      $ts = strtotime($modify, $ts);
    }
    return gmdate('Y-m-d H:i:s', $ts);
  }
}

if (!function_exists('sow_table')) {
  /** Full table name with the WordPress prefix: sow_table('users') → wp_sow_users. */
  function sow_table(string $name): string
  {
    global $wpdb;
    return $wpdb->prefix . 'sow_' . $name;
  }
}
