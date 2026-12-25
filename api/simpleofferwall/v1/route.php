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

$simpleofferwall_public = ['permission_callback' => '__return_true'];
$simpleofferwall_admin = ['permission_callback' => [\SimpleOfferwall\Support\AdminGate::class, 'check']];
$simpleofferwall_wp_admin = ['permission_callback' => [\SimpleOfferwall\Support\AdminGate::class, 'wpOnly']];
$simpleofferwall_c = fn(string $class, string $method) => '\\SimpleOfferwall\\API\\' . $class . '@' . $method;

// ---- user-facing (§6.1) ----------------------------------------------------
Route::get('/config', $simpleofferwall_c('MeController', 'config'), $simpleofferwall_public);
Route::post('/auth/register', $simpleofferwall_c('AuthController', 'register'), $simpleofferwall_public);
Route::post('/auth/login', $simpleofferwall_c('AuthController', 'login'), $simpleofferwall_public);
Route::post('/auth/logout', $simpleofferwall_c('AuthController', 'logout'), $simpleofferwall_public);
Route::get('/me', $simpleofferwall_c('MeController', 'me'), $simpleofferwall_public);
Route::get('/me/profile-questions', $simpleofferwall_c('MeController', 'profileQuestions'), $simpleofferwall_public);
Route::post('/me/profile-answers', $simpleofferwall_c('MeController', 'profileAnswers'), $simpleofferwall_public);
Route::get('/me/transactions', $simpleofferwall_c('MeController', 'transactions'), $simpleofferwall_public);
Route::get('/me/networks', $simpleofferwall_c('MeController', 'networks'), $simpleofferwall_public);
Route::get('/me/payouts', $simpleofferwall_c('PayoutsController', 'list'), $simpleofferwall_public);
Route::post('/me/payouts', $simpleofferwall_c('PayoutsController', 'create'), $simpleofferwall_public);
Route::get('/me/payout-methods', $simpleofferwall_c('PayoutsController', 'methods'), $simpleofferwall_public);
Route::get('/me/tickets', $simpleofferwall_c('TicketsController', 'list'), $simpleofferwall_public);
Route::post('/me/tickets', $simpleofferwall_c('TicketsController', 'create'), $simpleofferwall_public);
Route::get('/me/tickets/(?P<id>\d+)', $simpleofferwall_c('TicketsController', 'show'), $simpleofferwall_public);
Route::get('/me/shoutbox', $simpleofferwall_c('ShoutboxController', 'feed'), $simpleofferwall_public);
Route::post('/me/shoutbox', $simpleofferwall_c('ShoutboxController', 'post'), $simpleofferwall_public);
Route::get('/surveys', $simpleofferwall_c('SurveysController', 'list'), $simpleofferwall_public);
Route::post('/surveys/open', $simpleofferwall_c('SurveysController', 'open'), $simpleofferwall_public);
Route::get('/offers', $simpleofferwall_c('OffersController', 'list'), $simpleofferwall_public);
Route::get('/offers/(?P<id>\d+)', $simpleofferwall_c('OffersController', 'show'), $simpleofferwall_public);
Route::post('/offers/(?P<id>[A-Za-z0-9_-]+)/open', $simpleofferwall_c('OffersController', 'open'), $simpleofferwall_public);

// ---- portal redesign: profile, rewards, leaderboard, live feed -------------------
$simpleofferwall_pc = fn(string $m) => $simpleofferwall_c('PortalController', $m);
Route::get('/live-feed', $simpleofferwall_pc('liveFeed'), $simpleofferwall_public);
Route::get('/leaderboard', $simpleofferwall_pc('leaderboard'), $simpleofferwall_public);
Route::get('/me/profile', $simpleofferwall_pc('profile'), $simpleofferwall_public);
Route::put('/me/profile', $simpleofferwall_pc('updateProfile'), $simpleofferwall_public);
Route::post('/me/delete-account', $simpleofferwall_pc('deleteAccount'), $simpleofferwall_public);
Route::get('/me/earnings-chart', $simpleofferwall_pc('earningsChart'), $simpleofferwall_public);
Route::get('/me/tasks', $simpleofferwall_pc('tasks'), $simpleofferwall_public);
Route::get('/me/tasks/(?P<id>\d+)', $simpleofferwall_pc('offerTasks'), $simpleofferwall_public);
Route::get('/me/achievements', $simpleofferwall_pc('achievements'), $simpleofferwall_public);
Route::get('/me/notifications', $simpleofferwall_pc('notifications'), $simpleofferwall_public);
Route::get('/me/walls', $simpleofferwall_pc('walls'), $simpleofferwall_public);
Route::get('/me/providers', $simpleofferwall_pc('providers'), $simpleofferwall_public);
Route::get('/me/referrals', $simpleofferwall_pc('referrals'), $simpleofferwall_public);
Route::put('/me/referral-code', $simpleofferwall_pc('changeReferralCode'), $simpleofferwall_public);
Route::get('/me/daily-bonus', $simpleofferwall_pc('dailyBonus'), $simpleofferwall_public);
Route::post('/me/daily-bonus/claim', $simpleofferwall_pc('claimDailyBonus'), $simpleofferwall_public);
Route::get('/me/quests', $simpleofferwall_pc('quests'), $simpleofferwall_public);
Route::post('/me/quests/(?P<key>[A-Za-z0-9_-]+)/claim', $simpleofferwall_pc('claimQuest'), $simpleofferwall_public);
Route::post('/me/bonus-code', $simpleofferwall_pc('redeemCode'), $simpleofferwall_public);

// ---- postbacks (§6.3) — one dispatcher keyed on the provider hash ------------
Route::request(['GET', 'POST'], '/postback/(?P<hash>[A-Za-z0-9_-]{1,64})', $simpleofferwall_c('PostbackController', 'dispatch'), $simpleofferwall_public);

// ---- admin (§6.2) -------------------------------------------------------------
$simpleofferwall_a = fn(string $class, string $method) => $simpleofferwall_c('Admin\\' . $class, $method);

Route::post('/admin/auth/login', $simpleofferwall_a('AdminAuthController', 'login'), $simpleofferwall_public);
Route::post('/admin/auth/logout', $simpleofferwall_a('AdminAuthController', 'logout'), $simpleofferwall_public);
Route::get('/admin/auth/me', $simpleofferwall_a('AdminAuthController', 'me'), $simpleofferwall_admin);
Route::get('/admin/seeded-credentials', $simpleofferwall_a('AdminAuthController', 'seededCredentials'), $simpleofferwall_wp_admin);
Route::post('/admin/seeded-credentials/dismiss', $simpleofferwall_a('AdminAuthController', 'dismissSeededCredentials'), $simpleofferwall_wp_admin);

Route::get('/admin/settings', $simpleofferwall_a('SettingsController', 'show'), $simpleofferwall_admin);
Route::put('/admin/settings', $simpleofferwall_a('SettingsController', 'update'), $simpleofferwall_admin);
Route::get('/admin/themes', $simpleofferwall_a('SettingsController', 'themes'), $simpleofferwall_admin);
Route::put('/admin/active-theme', $simpleofferwall_a('SettingsController', 'activateTheme'), $simpleofferwall_admin);
Route::get('/admin/shoutbox/settings', $simpleofferwall_a('SettingsController', 'shoutboxSettings'), $simpleofferwall_admin);
Route::put('/admin/shoutbox/settings', $simpleofferwall_a('SettingsController', 'updateShoutboxSettings'), $simpleofferwall_admin);
Route::post('/admin/danger-zone', $simpleofferwall_a('SettingsController', 'dangerZone'), $simpleofferwall_admin);
Route::get('/admin/audit-log', $simpleofferwall_a('SettingsController', 'audit'), $simpleofferwall_admin);

Route::get('/admin/users', $simpleofferwall_a('UsersController', 'index'), $simpleofferwall_admin);
Route::post('/admin/users', $simpleofferwall_a('UsersController', 'create'), $simpleofferwall_admin);
Route::get('/admin/users/(?P<id>\d+)', $simpleofferwall_a('UsersController', 'show'), $simpleofferwall_admin);
Route::put('/admin/users/(?P<id>\d+)', $simpleofferwall_a('UsersController', 'update'), $simpleofferwall_admin);
Route::post('/admin/users/(?P<id>\d+)/grant-reward', $simpleofferwall_a('UsersController', 'grantReward'), $simpleofferwall_admin);
Route::get('/admin/users/(?P<id>\d+)/task-payouts', $simpleofferwall_a('UsersController', 'taskPayouts'), $simpleofferwall_admin);
Route::post('/admin/users/(?P<id>\d+)/task-payouts', $simpleofferwall_a('UsersController', 'payTasks'), $simpleofferwall_admin);
Route::post('/admin/users/(?P<id>\d+)/mute-shoutbox', $simpleofferwall_a('UsersController', 'mute'), $simpleofferwall_admin);
Route::post('/admin/users/(?P<id>\d+)/sessions/(?P<session_id>\d+)/revoke', $simpleofferwall_a('UsersController', 'revokeSession'), $simpleofferwall_admin);
Route::post('/admin/users/(?P<id>\d+)/devices/(?P<device_id>\d+)/ban', $simpleofferwall_a('UsersController', 'banDevice'), $simpleofferwall_admin);
Route::get('/admin/users/(?P<id>\d+)/tab/(?P<tab>[a-z-]+)', $simpleofferwall_a('UsersController', 'tab'), $simpleofferwall_admin);

Route::get('/admin/stats/signups', $simpleofferwall_a('StatsController', 'signups'), $simpleofferwall_admin);
Route::get('/admin/stats/card', $simpleofferwall_a('StatsController', 'card'), $simpleofferwall_admin);
Route::get('/admin/stats/timeseries', $simpleofferwall_a('StatsController', 'timeseries'), $simpleofferwall_admin);
Route::get('/admin/stats/overview', $simpleofferwall_a('StatsController', 'overview'), $simpleofferwall_admin);

Route::get('/admin/campaigns', $simpleofferwall_a('CampaignsController', 'index'), $simpleofferwall_admin);
Route::get('/admin/campaigns/(?P<network>[a-z0-9_]+)/(?P<campaign_id>\d+)/stats', $simpleofferwall_a('CampaignsController', 'stats'), $simpleofferwall_admin);

Route::get('/admin/tickets', $simpleofferwall_a('TicketsController', 'index'), $simpleofferwall_admin);
Route::get('/admin/tickets/(?P<id>\d+)', $simpleofferwall_a('TicketsController', 'show'), $simpleofferwall_admin);
Route::post('/admin/tickets/(?P<id>\d+)/review', $simpleofferwall_a('TicketsController', 'review'), $simpleofferwall_admin);
Route::post('/admin/tickets/(?P<id>\d+)/grant-reward', $simpleofferwall_a('TicketsController', 'grant'), $simpleofferwall_admin);
Route::post('/admin/tickets/(?P<id>\d+)/reject', $simpleofferwall_a('TicketsController', 'reject'), $simpleofferwall_admin);
Route::post('/admin/tickets/(?P<id>\d+)/close', $simpleofferwall_a('TicketsController', 'close'), $simpleofferwall_admin);

Route::get('/admin/shoutbox', $simpleofferwall_a('ShoutboxController', 'feed'), $simpleofferwall_admin);
Route::post('/admin/shoutbox/(?P<id>\d+)/hide', $simpleofferwall_a('ShoutboxController', 'hide'), $simpleofferwall_admin);
Route::post('/admin/shoutbox/(?P<id>\d+)/unhide', $simpleofferwall_a('ShoutboxController', 'unhide'), $simpleofferwall_admin);

Route::get('/admin/transactions', $simpleofferwall_a('TransactionsController', 'index'), $simpleofferwall_admin);
Route::post('/admin/transactions/(?P<id>\d+)/reverse', $simpleofferwall_a('TransactionsController', 'reverse'), $simpleofferwall_admin);
Route::post('/admin/transactions/(?P<id>\d+)/approve', $simpleofferwall_a('TransactionsController', 'approve'), $simpleofferwall_admin);

Route::get('/admin/payouts', $simpleofferwall_a('PayoutsController', 'index'), $simpleofferwall_admin);
Route::post('/admin/payouts/(?P<id>\d+)/approve', $simpleofferwall_a('PayoutsController', 'approve'), $simpleofferwall_admin);
Route::post('/admin/payouts/(?P<id>\d+)/reject', $simpleofferwall_a('PayoutsController', 'reject'), $simpleofferwall_admin);
Route::post('/admin/payouts/(?P<id>\d+)/mark-paid', $simpleofferwall_a('PayoutsController', 'markPaid'), $simpleofferwall_admin);
Route::post('/admin/payouts/paypal-export', $simpleofferwall_a('PayoutsController', 'paypalExport'), $simpleofferwall_admin);
Route::get('/admin/gift-cards', $simpleofferwall_a('PayoutsController', 'giftCards'), $simpleofferwall_admin);
Route::post('/admin/gift-cards/import', $simpleofferwall_a('PayoutsController', 'importGiftCards'), $simpleofferwall_admin);

Route::get('/admin/bonus-codes', $simpleofferwall_a('BonusCodesController', 'index'), $simpleofferwall_admin);
Route::post('/admin/bonus-codes', $simpleofferwall_a('BonusCodesController', 'create'), $simpleofferwall_admin);
Route::put('/admin/bonus-codes/(?P<id>\d+)', $simpleofferwall_a('BonusCodesController', 'update'), $simpleofferwall_admin);
Route::delete('/admin/bonus-codes/(?P<id>\d+)', $simpleofferwall_a('BonusCodesController', 'delete'), $simpleofferwall_admin);
Route::get('/admin/leaderboard-payouts', $simpleofferwall_a('BonusCodesController', 'leaderboardPayouts'), $simpleofferwall_admin);

Route::get('/admin/fraud/rules', $simpleofferwall_a('FraudController', 'rules'), $simpleofferwall_admin);
Route::post('/admin/fraud/rules', $simpleofferwall_a('FraudController', 'createRule'), $simpleofferwall_admin);
Route::post('/admin/fraud/rules/test', $simpleofferwall_a('FraudController', 'testRule'), $simpleofferwall_admin);
Route::put('/admin/fraud/rules/(?P<id>\d+)', $simpleofferwall_a('FraudController', 'updateRule'), $simpleofferwall_admin);
Route::delete('/admin/fraud/rules/(?P<id>\d+)', $simpleofferwall_a('FraudController', 'deleteRule'), $simpleofferwall_admin);
Route::get('/admin/fraud/events', $simpleofferwall_a('FraudController', 'events'), $simpleofferwall_admin);
Route::get('/admin/fraud/whitelist-ips', $simpleofferwall_a('FraudController', 'whitelistIps'), $simpleofferwall_admin);
Route::post('/admin/fraud/refresh-whitelist', $simpleofferwall_a('FraudController', 'refreshWhitelist'), $simpleofferwall_admin);

Route::get('/admin/media', $simpleofferwall_a('MediaController', 'index'), $simpleofferwall_admin);
Route::post('/admin/media', $simpleofferwall_a('MediaController', 'upload'), $simpleofferwall_admin);

Route::get('/admin/offers', $simpleofferwall_a('OffersController', 'index'), $simpleofferwall_admin);
Route::get('/admin/offers/(?P<id>\d+)', $simpleofferwall_a('OffersController', 'show'), $simpleofferwall_admin);

Route::get('/admin/networks', $simpleofferwall_a('NetworksController', 'index'), $simpleofferwall_admin);
Route::post('/admin/networks', $simpleofferwall_a('NetworksController', 'create'), $simpleofferwall_admin);
Route::get('/admin/network-adapters', $simpleofferwall_a('NetworksController', 'adapters'), $simpleofferwall_admin);
Route::delete('/admin/networks/(?P<code>[a-z0-9_]+)', $simpleofferwall_a('NetworksController', 'delete'), $simpleofferwall_admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/archive', $simpleofferwall_a('NetworksController', 'archive'), $simpleofferwall_admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/unarchive', $simpleofferwall_a('NetworksController', 'unarchive'), $simpleofferwall_admin);
Route::get('/admin/networks/(?P<code>[a-z0-9_]+)', $simpleofferwall_a('NetworksController', 'show'), $simpleofferwall_admin);
Route::put('/admin/networks/(?P<code>[a-z0-9_]+)', $simpleofferwall_a('NetworksController', 'update'), $simpleofferwall_admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/test-postback', $simpleofferwall_a('NetworksController', 'testPostback'), $simpleofferwall_admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/regenerate-hash', $simpleofferwall_a('NetworksController', 'regenerateHash'), $simpleofferwall_admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/reveal', $simpleofferwall_a('NetworksController', 'reveal'), $simpleofferwall_admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/clear-error', $simpleofferwall_a('NetworksController', 'clearError'), $simpleofferwall_admin);
Route::get('/admin/networks/(?P<code>[a-z0-9_]+)/whitelist-ips', $simpleofferwall_a('NetworksController', 'whitelistIps'), $simpleofferwall_admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/refresh-whitelist', $simpleofferwall_a('NetworksController', 'refreshWhitelist'), $simpleofferwall_admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/refresh-catalog', $simpleofferwall_a('NetworksController', 'refreshCatalog'), $simpleofferwall_admin);
Route::post('/admin/networks/(?P<code>[a-z0-9_]+)/refresh-profilers', $simpleofferwall_a('NetworksController', 'refreshProfilers'), $simpleofferwall_admin);

// §17.4 dev dry-run: payload against a provider's map without writing anything
Route::post('/admin/postback/dry-run', function ($request) {
  $code = sanitize_key((string) $request->get_param('network'));
  $request->set_param('code', $code ?: 'ayetstudios');
  return (new \SimpleOfferwall\API\Admin\NetworksController($request, 'simpleofferwall/v1'))->testPostback();
}, $simpleofferwall_admin);
