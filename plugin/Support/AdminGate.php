<?php

namespace SimpleOfferwall\Support;

use SimpleOfferwall\Services\AuthService;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Permission for /admin/* REST routes: a WordPress administrator (cookie + nonce, used by the
 * wp-admin Settings page) OR a plugin admin account (role='admin') with a bearer token, used by
 * the independent admin panel at /survey/admin.
 */
class AdminGate
{
  /** The plugin admin of the current request, if authenticated by token. */
  public static ?object $admin = null;

  public static function check(\WP_REST_Request $request)
  {
    if (current_user_can('manage_options')) {
      return true;
    }
    $auth = AuthService::authenticateAdmin($request);
    if ($auth) {
      self::$admin = $auth[0];
      return true;
    }
    return new \WP_Error('ow_earn_reward_admin_unauthorized', __('Please log in to the admin panel.', 'simple-offerwall-earn-rewards'), ['status' => 401]);
  }

  /** Only real WordPress administrators (the wp-admin Settings page). */
  public static function wpOnly()
  {
    return current_user_can('manage_options') ? true : new \WP_Error('rest_forbidden', 'Forbidden', ['status' => 403]);
  }

  /** [actorType, actorId] for the audit log. */
  public static function actor(): array
  {
    if (self::$admin) {
      return ['plugin_admin', (int) self::$admin->id];
    }
    $wp = function_exists('get_current_user_id') ? get_current_user_id() : 0;
    return $wp ? ['admin', $wp] : ['system', null];
  }

  /** Numeric id stored in approved_by/resolved_by/hidden_by columns (WP user id, or sow user id for plugin admins). */
  public static function actorId(): ?int
  {
    return self::actor()[1];
  }
}
