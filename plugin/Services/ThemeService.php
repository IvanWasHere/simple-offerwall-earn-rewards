<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Support\Crypto;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * User-SPA theme registry (§13.2–§13.4). Three sources, merged in this order:
 *  1. the built-in `default` theme (assets/themes/default);
 *  2. WordPress themes in wp-content/themes whose style.css declares `SimpleOfferwall Theme: <contract>`
 *     and that ship a `simpleofferwall.php` template (slug `wp:<theme-folder>`), see theme-docs.md;
 *  3. anything added through the `simpleofferwall_themes` filter.
 * A template prints <div id="sow-root">, and either calls ThemeService::enqueueSpa() (re-skin the bundled SPA)
 * or simpleofferwall_theme_enqueue_app() (its own SPA).
 */
class ThemeService
{
  /** Theme contract version this plugin implements: the `SimpleOfferwall Theme` header must be ≤ this. */
  public const CONTRACT = 1;
  /** style.css header that marks a WordPress theme as a SimpleOfferwall user-dashboard theme. */
  public const HEADER = 'SimpleOfferwall Theme';
  /** Template file a compatible WordPress theme must have in its root folder. */
  public const TEMPLATE_FILE = 'simpleofferwall.php';
  public const WP_PREFIX = 'wp:';

  private static ?array $cache = null;

  /** Usable themes, keyed by slug. */
  public static function themes(): array
  {
    if (self::$cache !== null) {
      return self::$cache;
    }
    $default = [
      'default' => [
        'name' => 'SimpleOfferwall Default',
        'description' => 'Card dashboard with a side menu, live activity bar, level program and light and dark modes.',
        'screenshot' => plugins_url('assets/themes/default/screenshot.png', OW_EARN_REWARD_PLUGIN_FILE),
        'template' => OW_EARN_REWARD_PLUGIN_DIR . '/assets/themes/default/index.php',
        'dir' => OW_EARN_REWARD_PLUGIN_DIR . '/assets/themes/default',
        'assets_url' => plugins_url('assets/themes/default/', OW_EARN_REWARD_PLUGIN_FILE),
        'stylesheet' => 'theme.css',
        'source' => 'plugin',
        'version' => OW_EARN_REWARD_VERSION,
        'author' => 'SimpleOfferwall',
      ],
    ];
    foreach (self::scanWpThemes() as $slug => $t) {
      if ($t['compatible']) {
        $default[$slug] = $t;
      }
    }
    $themes = (array) apply_filters('simpleofferwall_themes', $default);
    foreach ($themes as $slug => &$t) {
      $t = (array) $t + ['source' => 'filter', 'version' => '', 'author' => '', 'stylesheet' => '', 'description' => '', 'screenshot' => ''];
    }
    unset($t);
    return self::$cache = $themes;
  }

  /**
   * WordPress themes that declare the SimpleOfferwall header, compatible or not.
   * @return array<string,array> slug => theme definition + compatible + issues[]
   */
  public static function scanWpThemes(): array
  {
    if (!function_exists('wp_get_themes')) {
      return [];
    }
    $out = [];
    foreach (wp_get_themes(['errors' => null]) as $folder => $wpTheme) {
      /** @var \WP_Theme $wpTheme */
      $dir = $wpTheme->get_stylesheet_directory();
      // read the header straight from style.css: WP_Theme caches headers, possibly before any extra_theme_headers filter
      $declared = is_file($dir . '/style.css') ? trim((string) (get_file_data($dir . '/style.css', ['c' => self::HEADER])['c'] ?? '')) : '';
      if ($declared === '') {
        continue;
      }
      $issues = [];
      if (!ctype_digit($declared) || (int) $declared < 1) {
        $issues[] = sprintf('Invalid "%s" header "%s": expected a contract number such as 1.', self::HEADER, $declared);
      } elseif ((int) $declared > self::CONTRACT) {
        $issues[] = sprintf('Needs theme contract %d; this plugin version supports up to %d. Update SimpleOfferwall.', (int) $declared, self::CONTRACT);
      }
      if (!is_file($dir . '/' . self::TEMPLATE_FILE)) {
        $issues[] = sprintf('Missing %s in the theme folder.', self::TEMPLATE_FILE);
      }
      if ($wpTheme->errors()) {
        $issues[] = $wpTheme->errors()->get_error_message();
      }
      $out[self::WP_PREFIX . (string) $folder] = [
        'name' => ((string) $wpTheme->get('Name')) ?: (string) $folder,
        'description' => wp_strip_all_tags((string) $wpTheme->get('Description')),
        'screenshot' => (string) $wpTheme->get_screenshot(),
        'template' => $dir . '/' . self::TEMPLATE_FILE,
        'dir' => $dir,
        'assets_url' => trailingslashit($wpTheme->get_stylesheet_directory_uri()),
        'stylesheet' => '',
        'source' => 'wp_theme',
        'version' => (string) $wpTheme->get('Version'),
        'author' => wp_strip_all_tags((string) $wpTheme->get('Author')),
        'contract' => (int) $declared,
        'compatible' => !$issues,
        'issues' => $issues,
      ];
    }
    return $out;
  }

  /** Admin listing: usable themes plus WordPress themes that declare the header but cannot be used. */
  public static function adminList(): array
  {
    $active = self::active()['slug'];
    $out = [];
    foreach (self::themes() as $slug => $t) {
      $out[] = self::describe((string) $slug, $t, $slug === $active, true, []);
    }
    foreach (self::scanWpThemes() as $slug => $t) {
      if (!$t['compatible']) {
        $out[] = self::describe($slug, $t, false, false, $t['issues']);
      }
    }
    return $out;
  }

  private static function describe(string $slug, array $t, bool $active, bool $compatible, array $issues): array
  {
    return [
      'slug' => $slug,
      'name' => (string) ($t['name'] ?? $slug),
      'description' => (string) ($t['description'] ?? ''),
      'screenshot' => (string) ($t['screenshot'] ?? ''),
      'source' => (string) ($t['source'] ?? 'filter'),
      'version' => (string) ($t['version'] ?? ''),
      'author' => (string) ($t['author'] ?? ''),
      'active' => $active,
      'compatible' => $compatible,
      'issues' => array_values($issues),
    ];
  }

  public static function active(): array
  {
    $themes = self::themes();
    $slug = Settings::activeTheme();
    if (!isset($themes[$slug]) || empty($themes[$slug]['template']) || !file_exists($themes[$slug]['template'])) {
      $slug = 'default';
    }
    return $themes[$slug] + ['slug' => $slug];
  }

  public static function activate(string $slug): void
  {
    $themes = self::themes();
    if (!isset($themes[$slug])) {
      $wp = self::scanWpThemes()[$slug] ?? null;
      if ($wp) {
        throw new \SimpleOfferwall\Support\ApiException('ow_earn_reward_incompatible_theme', esc_html__('This theme is not compatible:', 'simple-offerwall-earn-rewards') . ' ' . esc_html(implode(' ', $wp['issues'])), 422);
      }
      throw new \SimpleOfferwall\Support\ApiException('ow_earn_reward_unknown_theme', esc_html__('Unknown theme', 'simple-offerwall-earn-rewards'), 404);
    }
    if (empty($themes[$slug]['template']) || !file_exists($themes[$slug]['template'])) {
      throw new \SimpleOfferwall\Support\ApiException('ow_earn_reward_incompatible_theme', 'The theme template file is missing.', 422);
    }
    update_option(Settings::ACTIVE_THEME_OPTION, $slug, true);
    update_option('simpleofferwall_flush_rewrite', 1);
    AuditService::log('theme_activated', 'theme', null, ['slug' => $slug]);
  }

  public static function bundleUrl(string $app, string $file): string
  {
    return plugins_url("assets/dist/{$app}/{$file}", OW_EARN_REWARD_PLUGIN_FILE);
  }

  public static function bundleVersion(string $app): string
  {
    $f = OW_EARN_REWARD_PLUGIN_DIR . "/assets/dist/{$app}/main.js";
    return file_exists($f) ? (string) filemtime($f) : OW_EARN_REWARD_VERSION;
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
      'racePrizes' => LeaderboardService::prizePools(),
      'footerBrandHtml' => Settings::sanitizeFooterBrand(Settings::get('footer_brand_html', '')),
      'footerLinksTitle' => (string) Settings::get('footer_links_title', ''),
      'faq' => Settings::faqItems(),
      'footerLinks' => Settings::sanitizeFooterLinks(Settings::get('footer_links', [])),
      'theme' => self::active()['slug'],
      'themeAssetsUrl' => (string) (self::active()['assets_url'] ?? ''),
      'themeContract' => self::CONTRACT,
    ];
  }

  /** Theme contract helper (§13.4): enqueue the SPA bundle (filterable) + the theme stylesheet. */
  public static function enqueueSpa(array $theme): void
  {
    $ver = self::bundleVersion('user');
    $url = apply_filters('simpleofferwall_user_bundle_url', self::bundleUrl('user', 'main.js'));
    wp_enqueue_style('ow-earn-reward-user-bundle', self::bundleUrl('user', 'main.css'), [], $ver);
    if (!empty($theme['stylesheet'])) {
      wp_enqueue_style('ow-earn-reward-theme', trailingslashit($theme['assets_url']) . $theme['stylesheet'], ['ow-earn-reward-user-bundle'], $ver);
    }
    wp_enqueue_script('ow-earn-reward-user-bundle', $url, ['react', 'react-dom', 'react-jsx-runtime'], $ver, true);
    wp_add_inline_script('ow-earn-reward-user-bundle', 'window.SOW_CONFIG = ' . wp_json_encode(self::userConfig()) . ';', 'before');
    if (Settings::get('recaptcha_site_key')) {
      wp_enqueue_script('google-recaptcha', 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode((string) Settings::get('recaptcha_site_key')), [], OW_EARN_REWARD_VERSION, true);
    }
  }

  /**
   * Theme contract helper for themes that ship their OWN app (§13.4, theme-docs.md): enqueues the theme's script
   * (+ optional stylesheet) with window.SOW_CONFIG printed before it, and reCAPTCHA when configured.
   * Paths are relative to the theme folder; the file's mtime is the cache-busting version.
   */
  public static function enqueueThemeApp(array $theme, string $script, string $style = ''): void
  {
    $base = trailingslashit((string) $theme['assets_url']);
    $dir = rtrim((string) ($theme['dir'] ?? ''), '/');
    $ver = fn(string $rel) => $dir && is_file("{$dir}/{$rel}") ? (string) filemtime("{$dir}/{$rel}") : OW_EARN_REWARD_VERSION;
    if ($style !== '') {
      wp_enqueue_style('ow-earn-reward-theme-app', $base . ltrim($style, '/'), [], $ver($style));
    }
    wp_enqueue_script('ow-earn-reward-theme-app', $base . ltrim($script, '/'), [], $ver($script), true);
    wp_add_inline_script('ow-earn-reward-theme-app', 'window.SOW_CONFIG = ' . wp_json_encode(self::userConfig()) . ';', 'before');
    if (Settings::get('recaptcha_site_key')) {
      wp_enqueue_script('google-recaptcha', 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode((string) Settings::get('recaptcha_site_key')), [], OW_EARN_REWARD_VERSION, true);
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
      'version' => OW_EARN_REWARD_VERSION,
    ];
  }

  public static function enqueueAdmin(string $page, bool $standalone = false): void
  {
    $ver = self::bundleVersion('admin');
    // WordPress's own editor (TinyMCE + quicktags) for the WYSIWYG fields; also prints on the standalone admin page
    wp_enqueue_editor();
    wp_enqueue_style('ow-earn-reward-admin-bundle', self::bundleUrl('admin', 'main.css'), [], $ver);
    wp_enqueue_script('ow-earn-reward-admin-bundle', self::bundleUrl('admin', 'main.js'), ['react', 'react-dom', 'react-jsx-runtime'], $ver, true);
    wp_add_inline_script('ow-earn-reward-admin-bundle', 'window.OW_EARN_REWARD_ADMIN = ' . wp_json_encode(self::adminConfig($page, $standalone)) . ';', 'before');
  }
}
