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

if (!function_exists('simpleofferwall_now')) {
  /** Current site-local datetime as 'Y-m-d H:i:s' (MySQL DATETIME). */
  function simpleofferwall_now(string $modify = ''): string
  {
    $ts = current_time('timestamp');
    if ($modify !== '') {
      $ts = strtotime($modify, $ts);
    }
    return gmdate('Y-m-d H:i:s', $ts);
  }
}

if (!function_exists('simpleofferwall_table')) {
  /** Full table name with the WordPress prefix: simpleofferwall_table('users') → wp_ow_earn_reward_users. */
  function simpleofferwall_table(string $name): string
  {
    global $wpdb;
    return $wpdb->prefix . 'ow_earn_reward_' . $name;
  }
}

/*
|--------------------------------------------------------------------------
| User-dashboard theme API (theme-docs.md). Stable for theme authors: prefer
| these over calling plugin classes directly.
|--------------------------------------------------------------------------
*/

if (!function_exists('simpleofferwall_theme_enqueue_app')) {
  /**
   * Enqueue a theme's own SPA: $script / $style are paths relative to the theme folder.
   * Prints window.SOW_CONFIG before the script. Call it at the top of simpleofferwall.php.
   */
  function simpleofferwall_theme_enqueue_app(array $theme, string $script, string $style = ''): void
  {
    \SimpleOfferwall\Services\ThemeService::enqueueThemeApp($theme, $script, $style);
  }
}

if (!function_exists('simpleofferwall_theme_enqueue_default_spa')) {
  /** Re-skin route: enqueue the plugin's bundled SPA (+ the theme's `stylesheet`, if the definition has one). */
  function simpleofferwall_theme_enqueue_default_spa(array $theme): void
  {
    \SimpleOfferwall\Services\ThemeService::enqueueSpa($theme);
  }
}

if (!function_exists('simpleofferwall_theme_config')) {
  /** The public SPA config (same as GET /config and window.SOW_CONFIG). */
  function simpleofferwall_theme_config(): array
  {
    return \SimpleOfferwall\Services\ThemeService::userConfig();
  }
}

if (!function_exists('simpleofferwall_dashboard_url')) {
  /** Absolute URL of the user dashboard, optionally of a sub-path (e.g. 'withdraw'). */
  function simpleofferwall_dashboard_url(string $path = ''): string
  {
    return home_url(trailingslashit(\SimpleOfferwall\Support\Settings::userBase()) . ltrim($path, '/'));
  }
}
