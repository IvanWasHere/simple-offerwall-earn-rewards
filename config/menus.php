<?php

if (!defined('ABSPATH')) {
  exit();
}

/*
|--------------------------------------------------------------------------
| wp-admin menu
|--------------------------------------------------------------------------
|
| wp-admin only hosts the plugin Settings. The full admin panel (users, tickets,
| payouts, networks, fraud, …) is the independent panel at /survey/admin, which
| logs in with plugin admin accounts (wp_ow_earn_reward_users.role = 'admin').
|
*/

return [
  'simple-offerwall' => [
    'page_title' => 'SimpleOfferwall Settings',
    'menu_title' => 'SimpleOfferwall',
    'capability' => 'manage_options',
    'icon' => 'dashicons-money-alt',
    'position' => 58,
    'items' => [
      'settings' => ['page_title' => 'SimpleOfferwall Settings', 'menu_title' => 'Settings', 'route' => ['get' => 'AdminPageController@settings']],
    ],
  ],
];
