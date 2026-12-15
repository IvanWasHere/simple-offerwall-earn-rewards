<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Support\Crypto;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * User-SPA theme registry (§13.2–§13.4). Themes register via the `simpleofferwall_themes` filter;
 * the template prints <div id="sow-root"> and calls ThemeService::enqueueSpa().
 */
class ThemeService
{
  public static function themes(): array
  {
    $default = [
      'default' => [
        'name' => 'SimpleOfferwall Default',
        'description' => 'Light colour scheme with blue accents.',
        'screenshot' => plugins_url('assets/themes/default/screenshot.svg', SOW_PLUGIN_FILE),
        'template' => SOW_PLUGIN_DIR . '/assets/themes/default/index.php',
        'assets_url' => plugins_url('assets/themes/default/', SOW_PLUGIN_FILE),
        'stylesheet' => 'theme.css',
      ],
    ];
    return (array) apply_filters('simpleofferwall_themes', $default);
  }

  public static function active(): array
  {
    $themes = self::themes();
    $slug = Settings::activeTheme();
    $theme = $themes[$slug] ?? $themes['default'];
    if (empty($theme['template']) || !file_exists($theme['template'])) {
      $theme = $themes['default'];
    }
    return $theme + ['slug' => isset($themes[$slug]) ? $slug : 'default'];
  }

  public static function activate(string $slug): void
  {
    if (!isset(self::themes()[$slug])) {
      throw new \SimpleOfferwall\Support\ApiException('sow_unknown_theme', 'Unknown theme', 404);
    }
    update_option(Settings::ACTIVE_THEME_OPTION, $slug, true);
    update_option('simpleofferwall_flush_rewrite', 1);
    AuditService::log('theme_activated', 'theme', null, ['slug' => $slug]);
  }

  public static function bundleUrl(string $app, string $file): string
  {
    return plugins_url("assets/dist/{$app}/{$file}", SOW_PLUGIN_FILE);
  }

  public static function bundleVersion(string $app): string
  {
    $f = SOW_PLUGIN_DIR . "/assets/dist/{$app}/main.js";
    return file_exists($f) ? (string) filemtime($f) : SOW_VERSION;
  }

  /** The window.SOW_CONFIG object for the user SPA. */
  public static function userConfig(): array
  {
    return [
      'apiBase' => esc_url_raw(rest_url('simpleofferwall/v1')),
      'userBaseUrl' => Settings::userBase(),
      'siteName' => get_bloginfo('name'),
      'currency' => Settings::get('currency'),
      'currencySingular' => Settings::get('currency_name_singular'),
      'currencyPlural' => Settings::get('currency_name_plural'),
      'usdToCurrency' => (float) Settings::get('usd_to_currency_rate', 100),
      'rememberMe' => (bool) Settings::get('remember_me_enabled'),
      'recaptchaSiteKey' => (string) Settings::get('recaptcha_site_key'),
      'shoutboxEnabled' => (bool) Settings::get('shoutbox_enabled'),
      'theme' => self::active()['slug'],
    ];
  }

  /** Theme contract helper (§13.4): enqueue the SPA bundle (filterable) + the theme stylesheet. */
  public static function enqueueSpa(array $theme): void
  {
    $ver = self::bundleVersion('user');
    $url = apply_filters('simpleofferwall_user_bundle_url', self::bundleUrl('user', 'main.js'));
    wp_enqueue_style('sow-user-bundle', self::bundleUrl('user', 'main.css'), [], $ver);
    if (!empty($theme['stylesheet'])) {
      wp_enqueue_style('sow-theme', trailingslashit($theme['assets_url']) . $theme['stylesheet'], ['sow-user-bundle'], $ver);
    }
    wp_enqueue_script('sow-user-bundle', $url, [], $ver, true);
    wp_add_inline_script('sow-user-bundle', 'window.SOW_CONFIG = ' . wp_json_encode(self::userConfig()) . ';', 'before');
    if (Settings::get('recaptcha_site_key')) {
      wp_enqueue_script('google-recaptcha', 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode((string) Settings::get('recaptcha_site_key')), [], null, true);
    }
  }

  /** Admin SPA config (§13.5). */
  public static function adminConfig(string $page, bool $standalone): array
  {
    return [
      'apiBase' => esc_url_raw(rest_url('simpleofferwall/v1')),
      'nonce' => $standalone ? '' : wp_create_nonce('wp_rest'),
      'page' => $page,
      'standalone' => $standalone,
      'authMode' => $standalone ? 'token' : 'wp',
      'settingsOnly' => !$standalone,
      'portalAdminUrl' => home_url(Settings::adminBase() . '/'),
      'siteName' => get_bloginfo('name'),
      'adminUrl' => admin_url('admin.php'),
      'adminBaseUrl' => Settings::adminBase(),
      'siteUrl' => home_url('/'),
      'currencyPlural' => Settings::get('currency_name_plural'),
      'usingFallbackKey' => Crypto::usingFallbackKey(),
      'version' => SOW_VERSION,
    ];
  }

  public static function enqueueAdmin(string $page, bool $standalone = false): void
  {
    $ver = self::bundleVersion('admin');
    wp_enqueue_style('sow-admin-bundle', self::bundleUrl('admin', 'main.css'), [], $ver);
    wp_enqueue_script('sow-admin-bundle', self::bundleUrl('admin', 'main.js'), [], $ver, true);
    wp_add_inline_script('sow-admin-bundle', 'window.SOW_ADMIN = ' . wp_json_encode(self::adminConfig($page, $standalone)) . ';', 'before');
  }
}
