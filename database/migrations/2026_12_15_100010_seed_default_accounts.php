<?php

if (!defined('ABSPATH')) {
  exit();
}

use SimpleOfferwall\WPBones\Database\Migration;

/*
 * Default accounts, seeded once on activation: one plugin admin + two portal users.
 * Passwords are random; they are kept (encrypted) in the option
 * simpleofferwall_seeded_credentials so the wp-admin Settings page can show them once.
 */
return new class extends Migration {
  public function up()
  {
    $accounts = [
      ['admin@example.com', 'admin'],
      ['user1@example.com', 'user'],
      ['user2@example.com', 'user'],
    ];
    $shown = [];
    foreach ($accounts as [$email, $role]) {
      if (\SimpleOfferwall\Models\Users::findByEmail($email)) {
        continue;
      }
      $password = wp_generate_password(16, false, false);
      $user = \SimpleOfferwall\Services\AuthService::createUser($email, $password, '127.0.0.1', null, true, [
        'role' => $role,
        'admin_note' => 'Default account created on activation',
      ]);
      \SimpleOfferwall\Services\DeviceService::record((int) $user->id, hash('sha256', 'seeded-' . $user->id), '127.0.0.1', 'seeded-on-activation', null, '', null, false, true);
      $shown[] = ['email' => $email, 'password' => $password, 'role' => $role];
    }
    if ($shown) {
      update_option('simpleofferwall_seeded_credentials', \SimpleOfferwall\Support\Crypto::encryptArray($shown), false);
    }
  }
};
