<?php

/*
|--------------------------------------------------------------------------
| SimpleOfferwall REST routes — /wp-json/simpleofferwall/v1/*  (plan §6)
|--------------------------------------------------------------------------
|
| User routes are public at the WP level; bearer-token auth happens inside the
| controllers (AuthService::authenticate, §7.4). Admin routes require
| manage_options via WP cookie + X-WP-Nonce (§6.4). Postbacks are anonymous
| and IP/signature-restricted inside PostbackController (§11).
|
*/

use SimpleOfferwall\WPBones\Routing\API\Route;

if (!defined('ABSPATH')) {
  exit();
}

$public = ['permission_callback' => '__return_true'];
$admin = ['permission_callback' => [\SimpleOfferwall\Support\AdminGate::class, 'check']];
$wpAdmin = ['permission_callback' => [\SimpleOfferwall\Support\AdminGate::class, 'wpOnly']];
$c = fn(string $class, string $method) => '\\SimpleOfferwall\\API\\' . $class . '@' . $method;

// ---- user-facing (§6.1) ----------------------------------------------------
Route::get('/config', $c('MeController', 'config'), $public);
Route::post('/auth/register', $c('AuthController', 'register'), $public);
Route::post('/auth/login', $c('AuthController', 'login'), $public);
Route::post('/auth/logout', $c('AuthController', 'logout'), $public);
Route::get('/me', $c('MeController', 'me'), $public);
Route::get('/me/profile-questions', $c('MeController', 'profileQuestions'), $public);
Route::post('/me/profile-answers', $c('MeController', 'profileAnswers'), $public);
Route::get('/me/transactions', $c('MeController', 'transactions'), $public);
Route::get('/me/networks', $c('MeController', 'networks'), $public);
Route::get('/me/payouts', $c('PayoutsController', 'list'), $public);
Route::post('/me/payouts', $c('PayoutsController', 'create'), $public);
Route::get('/me/payout-methods', $c('PayoutsController', 'methods'), $public);
Route::get('/me/tickets', $c('TicketsController', 'list'), $public);
Route::post('/me/tickets', $c('TicketsController', 'create'), $public);
Route::get('/me/tickets/(?P<id>\d+)', $c('TicketsController', 'show'), $public);
Route::get('/me/shoutbox', $c('ShoutboxController', 'feed'), $public);
Route::post('/me/shoutbox', $c('ShoutboxController', 'post'), $public);
Route::get('/surveys', $c('SurveysController', 'list'), $public);
Route::post('/surveys/open', $c('SurveysController', 'open'), $public);
Route::get('/offers', $c('OffersController', 'list'), $public);
Route::post('/offers/(?P<id>[A-Za-z0-9_-]+)/open', $c('OffersController', 'open'), $public);

// ---- portal redesign: profile, rewards, leaderboard, live feed -------------------
$pc = fn(string $m) => $c('PortalController', $m);
Route::get('/live-feed', $pc('liveFeed'), $public);
Route::get('/leaderboard', $pc('leaderboard'), $public);
Route::get('/me/profile', $pc('profile'), $public);
Route::put('/me/profile', $pc('updateProfile'), $public);
Route::post('/me/delete-account', $pc('deleteAccount'), $public);
Route::get('/me/earnings-chart', $pc('earningsChart'), $public);
Route::get('/me/achievements', $pc('achievements'), $public);
Route::get('/me/notifications', $pc('notifications'), $public);
Route::get('/me/walls', $pc('walls'), $public);
Route::get('/me/providers', $pc('providers'), $public);
Route::get('/me/referrals', $pc('referrals'), $public);
Route::put('/me/referral-code', $pc('changeReferralCode'), $public);
Route::get('/me/daily-bonus', $pc('dailyBonus'), $public);
Route::post('/me/daily-bonus/claim', $pc('claimDailyBonus'), $public);
Route::get('/me/quests', $pc('quests'), $public);
Route::post('/me/quests/(?P<key>[A-Za-z0-9_-]+)/claim', $pc('claimQuest'), $public);
Route::post('/me/bonus-code', $pc('redeemCode'), $public);

// ---- postbacks (§6.3) — one dispatcher keyed on the provider hash ------------
Route::request(['GET', 'POST'], '/postback/(?P<hash>[A-Za-z0-9_-]{1,64})', $c('PostbackController', 'dispatch'), $public);

// ---- admin (§6.2) -------------------------------------------------------------
$a = fn(string $class, string $method) => $c('Admin\\' . $class, $method);

Route::post('/admin/auth/login', $a('AdminAuthController', 'login'), $public);
Route::post('/admin/auth/logout', $a('AdminAuthController', 'logout'), $public);
Route::get('/admin/auth/me', $a('AdminAuthController', 'me'), $admin);
Route::get('/admin/seeded-credentials', $a('AdminAuthController', 'seededCredentials'), $wpAdmin);
Route::post('/admin/seeded-credentials/dismiss', $a('AdminAuthController', 'dismissSeededCredentials'), $wpAdmin);

Route::get('/admin/settings', $a('SettingsController', 'show'), $admin);
Route::put('/admin/settings', $a('SettingsController', 'update'), $admin);
Route::get('/admin/themes', $a('SettingsController', 'themes'), $admin);
Route::put('/admin/active-theme', $a('SettingsController', 'activateTheme'), $admin);
Route::get('/admin/shoutbox/settings', $a('SettingsController', 'shoutboxSettings'), $admin);
Route::put('/admin/shoutbox/settings', $a('SettingsController', 'updateShoutboxSettings'), $admin);
Route::post('/admin/danger-zone', $a('SettingsController', 'dangerZone'), $admin);
Route::get('/admin/audit-log', $a('SettingsController', 'audit'), $admin);

Route::get('/admin/users', $a('UsersController', 'index'), $admin);
Route::post('/admin/users', $a('UsersController', 'create'), $admin);
Route::get('/admin/users/(?P<id>\d+)', $a('UsersController', 'show'), $admin);
Route::put('/admin/users/(?P<id>\d+)', $a('UsersController', 'update'), $admin);
Route::post('/admin/users/(?P<id>\d+)/grant-reward', $a('UsersController', 'grantReward'), $admin);
Route::post('/admin/users/(?P<id>\d+)/mute-shoutbox', $a('UsersController', 'mute'), $admin);
Route::post('/admin/users/(?P<id>\d+)/sessions/(?P<session_id>\d+)/revoke', $a('UsersController', 'revokeSession'), $admin);
Route::post('/admin/users/(?P<id>\d+)/devices/(?P<device_id>\d+)/ban', $a('UsersController', 'banDevice'), $admin);
Route::get('/admin/users/(?P<id>\d+)/tab/(?P<tab>[a-z-]+)', $a('UsersController', 'tab'), $admin);

Route::get('/admin/stats/signups', $a('StatsController', 'signups'), $admin);
Route::get('/admin/stats/card', $a('StatsController', 'card'), $admin);
Route::get('/admin/stats/timeseries', $a('StatsController', 'timeseries'), $admin);
Route::get('/admin/stats/overview', $a('StatsController', 'overview'), $admin);

Route::get('/admin/campaigns', $a('CampaignsController', 'index'), $admin);
Route::get('/admin/campaigns/(?P<network>[a-z0-9_]+)/(?P<campaign_id>\d+)/stats', $a('CampaignsController', 'stats'), $admin);

Route::get('/admin/tickets', $a('TicketsController', 'index'), $admin);
Route::get('/admin/tickets/(?P<id>\d+)', $a('TicketsController', 'show'), $admin);
Route::post('/admin/tickets/(?P<id>\d+)/review', $a('TicketsController', 'review'), $admin);
Route::post('/admin/tickets/(?P<id>\d+)/grant-reward', $a('TicketsController', 'grant'), $admin);
Route::post('/admin/tickets/(?P<id>\d+)/reject', $a('TicketsController', 'reject'), $admin);
Route::post('/admin/tickets/(?P<id>\d+)/close', $a('TicketsController', 'close'), $admin);

Route::get('/admin/shoutbox', $a('ShoutboxController', 'feed'), $admin);
Route::post('/admin/shoutbox/(?P<id>\d+)/hide', $a('ShoutboxController', 'hide'), $admin);
Route::post('/admin/shoutbox/(?P<id>\d+)/unhide', $a('ShoutboxController', 'unhide'), $admin);

Route::get('/admin/transactions', $a('TransactionsController', 'index'), $admin);
Route::post('/admin/transactions/(?P<id>\d+)/reverse', $a('TransactionsController', 'reverse'), $admin);
Route::post('/admin/transactions/(?P<id>\d+)/approve', $a('TransactionsController', 'approve'), $admin);

Route::get('/admin/payouts', $a('PayoutsController', 'index'), $admin);
Route::post('/admin/payouts/(?P<id>\d+)/approve', $a('PayoutsController', 'approve'), $admin);
Route::post('/admin/payouts/(?P<id>\d+)/reject', $a('PayoutsController', 'reject'), $admin);
Route::post('/admin/payouts/(?P<id>\d+)/mark-paid', $a('PayoutsController', 'markPaid'), $admin);
Route::post('/admin/payouts/paypal-export', $a('PayoutsController', 'paypalExport'), $admin);
Route::get('/admin/gift-cards', $a('PayoutsController', 'giftCards'), $admin);
Route::post('/admin/gift-cards/import', $a('PayoutsController', 'importGiftCards'), $admin);

Route::get('/admin/bonus-codes', $a('BonusCodesController', 'index'), $admin);
Route::post('/admin/bonus-codes', $a('BonusCodesController', 'create'), $admin);
Route::put('/admin/bonus-codes/(?P<id>\d+)', $a('BonusCodesController', 'update'), $admin);
Route::delete('/admin/bonus-codes/(?P<id>\d+)', $a('BonusCodesController', 'delete'), $admin);
Route::get('/admin/leaderboard-payouts', $a('BonusCodesController', 'leaderboardPayouts'), $admin);

Route::get('/admin/fraud/rules', $a('FraudController', 'rules'), $admin);
Route::post('/admin/fraud/rules', $a('FraudController', 'createRule'), $admin);
Route::post('/admin/fraud/rules/test', $a('FraudController', 'testRule'), $admin);
Route::put('/admin/fraud/rules/(?P<id>\d+)', $a('FraudController', 'updateRule'), $admin);
Route::delete('/admin/fraud/rules/(?P<id>\d+)', $a('FraudController', 'deleteRule'), $admin);
Route::get('/admin/fraud/events', $a('FraudController', 'events'), $admin);
Route::get('/admin/fraud/whitelist-ips', $a('FraudController', 'whitelistIps'), $admin);
Route::post('/admin/fraud/refresh-whitelist', $a('FraudController', 'refreshWhitelist'), $admin);

Route::get('/admin/media', $a('MediaController', 'index'), $admin);
Route::post('/admin/media', $a('MediaController', 'upload'), $admin);

Route::get('/admin/offers', $a('OffersController', 'index'), $admin);
Route::get('/admin/offers/(?P<id>\d+)', $a('OffersController', 'show'), $admin);

Route::get('/admin/networks', $a('NetworksController', 'index'), $admin);
Route::post('/admin/networks', $a('NetworksController', 'create'), $admin);
Route::get('/admin/network-adapters', $a('NetworksController', 'adapters'), $admin);
Route::delete('/admin/networks/(?P<code>[a-z0-9_]+)', $a('NetworksController', 'delete'), $admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/archive', $a('NetworksController', 'archive'), $admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/unarchive', $a('NetworksController', 'unarchive'), $admin);
Route::get('/admin/networks/(?P<code>[a-z0-9_]+)', $a('NetworksController', 'show'), $admin);
Route::put('/admin/networks/(?P<code>[a-z0-9_]+)', $a('NetworksController', 'update'), $admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/test-postback', $a('NetworksController', 'testPostback'), $admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/regenerate-hash', $a('NetworksController', 'regenerateHash'), $admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/reveal', $a('NetworksController', 'reveal'), $admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/clear-error', $a('NetworksController', 'clearError'), $admin);
Route::get('/admin/networks/(?P<code>[a-z0-9_]+)/whitelist-ips', $a('NetworksController', 'whitelistIps'), $admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/refresh-whitelist', $a('NetworksController', 'refreshWhitelist'), $admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/refresh-catalog', $a('NetworksController', 'refreshCatalog'), $admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/refresh-profilers', $a('NetworksController', 'refreshProfilers'), $admin);

// §17.4 dev dry-run: payload against a provider's map without writing anything
Route::post('/admin/postback/dry-run', function ($request) {
  $code = sanitize_key((string) $request->get_param('network'));
  $request->set_param('code', $code ?: 'ayetstudios');
  return (new \SimpleOfferwall\API\Admin\NetworksController($request, 'simpleofferwall/v1'))->testPostback();
}, $admin);
