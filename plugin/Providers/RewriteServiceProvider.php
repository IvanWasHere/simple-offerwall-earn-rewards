<?php

namespace SimpleOfferwall\Providers;

use SimpleOfferwall\Services\ThemeService;
use SimpleOfferwall\Support\Settings;
use SimpleOfferwall\WPBones\Support\ServiceProvider;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Custom endpoints (§15.1): /surveys(/…) → user SPA via the active theme, /survey/admin(/…) → admin SPA.
 * Registered from the plugin's init callback, so rules are added directly here.
 */
class RewriteServiceProvider extends ServiceProvider
{
  public function register()
  {
    self::addRules();
    add_filter('query_vars', fn($v) => array_merge($v, ['ow_earn_reward_page', 'ow_earn_reward_path']));
    add_action('template_redirect', [$this, 'serve'], 0);
    // every request, not just wp-admin: endpoints can also be changed from the standalone admin panel
    add_action('wp_loaded', function () {
      if (get_option('simpleofferwall_flush_rewrite')) {
        delete_option('simpleofferwall_flush_rewrite');
        self::addRules();
        flush_rewrite_rules(false);
      }
    });
  }

  public static function addRules(): void
  {
    $user = trim(Settings::userBase(), '/');
    $admin = trim(Settings::adminBase(), '/');
    add_rewrite_rule('^' . preg_quote($admin, '#') . '/?$', 'index.php?ow_earn_reward_page=admin_home', 'top');
    add_rewrite_rule('^' . preg_quote($admin, '#') . '/(.+)?$', 'index.php?ow_earn_reward_page=admin_app&ow_earn_reward_path=$matches[1]', 'top');
    // alias: <user endpoint>/admin (e.g. /surveys/admin) also opens the admin panel
    if ($user . '/admin' !== $admin) {
      add_rewrite_rule('^' . preg_quote($user, '#') . '/admin/?$', 'index.php?ow_earn_reward_page=admin_home', 'top');
    }
    add_rewrite_rule('^' . preg_quote($user, '#') . '/?$', 'index.php?ow_earn_reward_page=user_home', 'top');
    add_rewrite_rule('^' . preg_quote($user, '#') . '/(.+)?$', 'index.php?ow_earn_reward_page=user_app&ow_earn_reward_path=$matches[1]', 'top');
  }

  public function serve(): void
  {
    $page = get_query_var('ow_earn_reward_page');
    if (!$page) {
      return;
    }
    nocache_headers();
    if (in_array($page, ['admin_home', 'admin_app'], true)) {
      $this->serveAdmin();
    } else {
      $this->serveUser();
    }
    exit;
  }

  private function serveUser(): void
  {
    status_header(200);
    $theme = ThemeService::active();
    include $theme['template'];
  }

  /**
   * Independent admin panel on /survey/admin (§1.2): its own login with plugin admin accounts
   * (wp_ow_earn_reward_users.role = 'admin'), separate from WordPress users. The SPA shows a login screen and
   * authenticates every /admin/* call with a bearer token (AdminGate).
   */
  private function serveAdmin(): void
  {
    status_header(200);
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    ThemeService::enqueueAdmin('dashboard', true);
    ?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
  <meta charset="<?php bloginfo('charset'); ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title><?php echo esc_html(get_bloginfo('name')); ?> — SimpleOfferwall admin</title>
  <?php wp_print_styles(); ?>
  <?php wp_print_head_scripts(); ?>
</head>
<body class="sow-admin-standalone">
  <div id="sow-admin-root"></div>
  <?php wp_print_footer_scripts(); ?>
</body>
</html>
<?php
  }
}
