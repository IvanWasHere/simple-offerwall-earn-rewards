<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Models\UserSessions;
use SimpleOfferwall\Services\AuthService;
use SimpleOfferwall\Support\AdminGate;
use SimpleOfferwall\Support\Crypto;

if (!defined('ABSPATH')) {
  exit();
}

/** Login for plugin admin accounts (/survey/admin) + the one-time default-credentials notice. */
class AdminAuthController extends BaseController
{
  public function login()
  {
    return $this->run(fn() => AuthService::adminLogin($this->body()));
  }

  public function me()
  {
    return $this->run(function () {
      if (AdminGate::$admin) {
        return ['id' => (int) AdminGate::$admin->id, 'email' => AdminGate::$admin->email, 'role' => 'admin', 'via' => 'token'];
      }
      $wp = wp_get_current_user();
      return ['id' => (int) $wp->ID, 'email' => $wp->user_email, 'role' => 'wp_admin', 'via' => 'wordpress'];
    });
  }

  public function logout()
  {
    return $this->run(function () {
      [, $sess] = AuthService::authenticateAdmin($this->request) ?? [null, null];
      if ($sess) {
        UserSessions::revoke((int) $sess->id);
      }
      return ['ok' => true];
    });
  }

  public function seededCredentials()
  {
    return $this->run(fn() => ['items' => Crypto::decryptArray(get_option('simpleofferwall_seeded_credentials') ?: null)]);
  }

  public function dismissSeededCredentials()
  {
    return $this->run(function () {
      delete_option('simpleofferwall_seeded_credentials');
      \SimpleOfferwall\Services\AuditService::log('seeded_credentials_dismissed', 'settings');
      return ['ok' => true];
    });
  }
}
