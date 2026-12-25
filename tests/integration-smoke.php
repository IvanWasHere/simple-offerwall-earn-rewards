<?php
/**
 * Integration smoke test (§17.2) against a running dev site. Run from the WP root:
 *
 *   wp eval-file wp-content/plugins/<plugin-folder>/tests/integration-smoke.php
 *
 * It creates a throwaway user + fixtures, exercises the real HTTP API (REST + postbacks from
 * 127.0.0.1, temporarily whitelisted) and restores provider settings afterwards. Test rows are
 * tagged with emails "smoke-*@example.com" / network ids 990000+.
 */

use SimpleOfferwall\Models\Providers;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Network\Parsers\AyetstudiosStaticApiParser;
use SimpleOfferwall\Services\AuthService;
use SimpleOfferwall\Services\DeviceService;
use SimpleOfferwall\Services\NetworkRegistry;
use SimpleOfferwall\Services\OfferCatalogService;
use SimpleOfferwall\Support\Crypto;

$base = rest_url('simpleofferwall/v1');
$fail = 0;
$ok = function (bool $cond, string $label) use (&$fail) {
  echo ($cond ? "  ✔ " : "  ✘ ") . $label . "\n";
  if (!$cond) {
    $fail++;
  }
};
$http = function (string $method, string $path, array $body = null, ?string $token = null) use ($base) {
  $args = ['method' => $method, 'sslverify' => false, 'timeout' => 30, 'headers' => ['Content-Type' => 'application/json']];
  if ($token) {
    $args['headers']['Authorization'] = 'Bearer ' . $token;
  }
  if ($body !== null) {
    $args['body'] = wp_json_encode($body);
  }
  $r = wp_remote_request(str_starts_with($path, 'http') ? $path : $base . $path, $args);
  if (is_wp_error($r)) {
    return [0, $r->get_error_message()];
  }
  $raw = wp_remote_retrieve_body($r);
  $json = json_decode($raw, true);
  return [(int) wp_remote_retrieve_response_code($r), $json ?? $raw];
};

echo "SimpleOfferwall integration smoke\n";
NetworkRegistry::syncRegisteredAdapters();

// --- snapshot providers we touch, configure them for the test -------------------
$codes = ['ayetstudios', 'ayetstudios_static'];
$snapshot = [];
foreach ($codes as $code) {
  $p = Providers::findByCode($code);
  $snapshot[$code] = ['is_enabled' => $p->is_enabled, 'is_configured' => $p->is_configured, 'credentials_encrypted' => $p->credentials_encrypted, 'ip_whitelist' => $p->ip_whitelist];
  $creds = Providers::credentials($p) + ['adslot_id' => '17330', 'api_key' => 'smoke-key'];
  Providers::updateRow((int) $p->id, ['credentials_encrypted' => Crypto::encryptArray($creds), 'ip_whitelist' => array_values(array_unique(array_merge((array) ($p->ip_whitelist ?: []), ['127.0.0.1', '::1']))), 'is_enabled' => 1, 'is_configured' => 1]);
}
$ayet = Providers::findByCode('ayetstudios');
$static = Providers::findByCode('ayetstudios_static');

try {
  // --- user -----------------------------------------------------------------------
  $email = 'smoke-' . time() . '@example.com';
  $user = AuthService::createUser($email, 'secret123', '127.0.0.1', 'DE', false);
  Users::updateRow((int) $user->id, ['created_at' => simpleofferwall_now('-30 days')]);
  [$device] = DeviceService::record((int) $user->id, hash('sha256', 'smoke' . $user->id), '127.0.0.1', 'Mozilla/5.0 (Linux; Android 13; Pixel 7) Mobile', null, 'en', 'DE', false, true);
  $token = AuthService::createSession((int) $user->id, (int) $device->id, '127.0.0.1', 'smoke');
  $ext = $user->external_identifier;
  echo "user #{$user->id} {$ext}\n";

  [$s, $me] = $http('GET', '/me', null, $token);
  $ok($s === 200 && $me['email'] === $email, 'GET /me authenticates with bearer token');
  [$s] = $http('GET', '/me', null, str_repeat('a', 64));
  $ok($s === 401, 'invalid token → 401');

  // --- unguessable postback endpoints -----------------------------------------------
  [$s1, $b1] = $http('GET', '/postback/aaaaaa?transaction_id=x');
  [$s2, $b2] = $http('GET', '/postback/ayetstudios?transaction_id=x');
  $ok($s1 === 410 && $s2 === 410 && $b1 === $b2, 'unknown hash and code-name probing → identical 410');

  // --- static_api offer flow (§17.2) --------------------------------------------------
  $parser = new AyetstudiosStaticApiParser();
  foreach (json_decode(file_get_contents(__DIR__ . '/fixtures/static_api_offers.json'), true) as $raw) {
    $raw['id'] += 990000;
    $row = $parser->parseOffer($raw, 17330);
    $row['network'] = 'ayetstudios_static';
    $row['reward_usd'] = round((float) $row['payout_usd'] * 0.7, 2);
    OfferCatalogService::upsert($row);
  }
  $ua = 'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Mobile Safari/537.36';
  $r = wp_remote_get($base . '/offers?num=50', ['sslverify' => false, 'headers' => ['Authorization' => "Bearer {$token}", 'User-Agent' => $ua]]);
  $offers = json_decode(wp_remote_retrieve_body($r), true)['offers'] ?? [];
  $ids = array_column($offers, 'network_offer_id');
  $ok(in_array(999001, $ids, true) && in_array(999002, $ids, true), 'GET /offers returns DE/Android-targeted static offers');
  $offer = current(array_filter($offers, fn($o) => $o['network_offer_id'] === 999001));
  [$s, $open] = $http('POST', "/offers/{$offer['id']}/open", [], $token);
  $ok($s === 200 && str_contains($open['redirect_url'] ?? '', 'external_identifier=' . $ext) && str_contains($open['redirect_url'], 'custom_5=' . $offer['id']), 'POST /offers/{id}/open substitutes external_identifier + custom_1..5');
  $r = wp_remote_get($base . '/offers?num=50', ['sslverify' => false, 'headers' => ['Authorization' => "Bearer {$token}", 'User-Agent' => $ua]]);
  $ok(!in_array(999001, array_column(json_decode(wp_remote_retrieve_body($r), true)['offers'] ?? [], 'network_offer_id'), true), 'clicked offer is excluded afterwards');

  $tid = 'smoke_' . wp_generate_password(8, false);
  $q = http_build_query(['transaction_id' => $tid, 'external_identifier' => $ext, 'payout_usd' => '1.20', 'currency_amount' => '120', 'offer_id' => 999001, 'offer_name' => 'Install Puzzle Game', 'adslot_id' => 17330, 'is_chargeback' => 0, 'callback_type' => 'conversion', 'callback_ts' => time(), 'custom_1' => $device->id, 'custom_5' => $offer['id']]);
  [$s, $body] = $http('GET', '/postback/' . $static->provider_hash . '?' . $q);
  $ok($s === 200 && $body === 'OK', 'conversion postback acked with OK');
  $tx = \SimpleOfferwall\Models\Transactions::findByNetworkTid('ayetstudios_static', $tid);
  $ok($tx && $tx->type === 'credit' && $tx->status === 'confirmed' && (float) $tx->reward_usd === 0.84, 'credit transaction linked to the offer (reward 0.84)');
  [$s] = $http('GET', '/postback/' . $static->provider_hash . '?' . $q);
  $ok(\SimpleOfferwall\Models\Transactions::countBy(['network' => 'ayetstudios_static', 'network_transaction_id' => $tid]) === 1, 'retry is idempotent');
  $ok(abs((float) Users::findById((int) $user->id)->balance - 0.84) < 0.001, 'balance credited');

  // pending callback type
  $tid2 = 'smoke_' . wp_generate_password(8, false);
  $http('GET', '/postback/' . $static->provider_hash . '?' . http_build_query(['transaction_id' => $tid2, 'external_identifier' => $ext, 'payout_usd' => '1.00', 'offer_id' => 999002, 'callback_type' => 'installation', 'callback_ts' => time()]));
  $tx2 = \SimpleOfferwall\Models\Transactions::findByNetworkTid('ayetstudios_static', $tid2);
  $ok($tx2 && $tx2->status === 'pending' && $tx2->confirm_after, 'installation callback → pending with hold window');

  // unknown user
  [$s] = $http('GET', '/postback/' . $ayet->provider_hash . '?' . http_build_query(['transaction_id' => 'smoke_unknown_' . time(), 'external_identifier' => 'sowpl-99999999', 'payout_usd' => '1']));
  $ok($s === 200, 'unknown user still answers 200');

  // chargeback
  [$s] = $http('GET', '/postback/' . $static->provider_hash . '?' . http_build_query(['transaction_id' => 'r-' . $tid, 'external_identifier' => $ext, 'payout_usd' => '-1.20', 'is_chargeback' => 1, 'chargeback_reason' => 'smoke', 'callback_type' => 'chargeback']));
  $ok(abs((float) Users::findById((int) $user->id)->balance) < 0.001, 'chargeback reverses the credit');

  // --- tickets ------------------------------------------------------------------------
  [$s, $t] = $http('POST', '/me/tickets', ['category' => 'missing_reward', 'subject' => 'Smoke ticket', 'message' => 'I completed the offer but got nothing', 'network' => 'ayetstudios_static', 'network_campaign_id' => 999002, 'amount_claimed_usd' => 0.7], $token);
  $ok($s === 201 && $t['status'] === 'open', 'POST /me/tickets creates an open ticket');
  [$s, $e] = $http('POST', '/me/tickets', ['category' => 'missing_reward', 'subject' => 'Again', 'message' => 'Same offer one more time', 'network_campaign_id' => 999002], $token);
  $ok($s === 429, 'second ticket for the same campaign in 24h is rejected');
  wp_set_current_user(1);
  $granted = \SimpleOfferwall\Services\TicketService::resolveAsGranted((int) $t['id'], 0.7, 'Credited after review');
  $ok($granted->status === 'resolved_granted' && $granted->granted_tx_id, 'admin grant resolves the ticket with an adjustment transaction');
  try {
    \SimpleOfferwall\Services\TicketService::resolveAsGranted((int) $t['id'], 0.7, 'again');
    $ok(false, 'ticket cannot be granted twice');
  } catch (\SimpleOfferwall\Support\ApiException $ex) {
    $ok($ex->status === 409, 'ticket cannot be granted twice');
  }

  // --- task payouts -------------------------------------------------------------------
  $o2 = \SimpleOfferwall\Models\Offers::findOneBy(['network' => 'ayetstudios_static', 'network_offer_id' => 999002]);
  $svc = \SimpleOfferwall\Services\TaskPayoutService::class;
  $bal = fn() => round((float) Users::findById((int) $user->id)->balance, 4);
  $tries = function (callable $fn): int {
    try {
      $fn();
      return 0;
    } catch (\SimpleOfferwall\Support\ApiException $ex) {
      return $ex->status;
    }
  };
  [$s] = $http('GET', "/me/tasks/{$o2->id}", null, $token);
  $ok($s === 404, 'tasks of an offer the user never started → 404');
  $http('POST', "/offers/{$o2->id}/open", [], $token);
  [$s, $ot] = $http('GET', "/me/tasks/{$o2->id}", null, $token);
  $ok($s === 200 && array_column($ot['tasks'], 'coins') === [\SimpleOfferwall\Services\CoinLedger::toCoins(0.7), \SimpleOfferwall\Services\CoinLedger::toCoins(1.75)] && !str_contains(wp_json_encode($ot), '2.5'), 'GET /me/tasks/{id} lists every task with the user reward only');
  [$k5, $k10] = array_column($ot['tasks'], 'key');
  [$s] = $http('POST', '/me/tickets', ['offer_id' => $o2->id, 'tasks' => ['nope']], $token);
  $ok($s === 422, 'unknown task → 422');
  [$s, $tt] = $http('POST', '/me/tickets', ['offer_id' => $o2->id, 'tasks' => [$k5, $k10], 'amount_claimed_usd' => 999], $token);
  $ok($s === 201 && $tt['category'] === 'task_payout' && count($tt['tasks']) === 2 && abs($tt['amount_claimed_usd'] - 2.45) < 0.001, 'a ticket can request several tasks; the amount comes from the offer');
  [$s] = $http('POST', '/me/tickets', ['offer_id' => $o2->id, 'tasks' => [$k5]], $token);
  $ok($s === 409, 'a requested task cannot be requested twice');
  $ok($tries(fn() => \SimpleOfferwall\Services\TicketService::resolveAsGranted((int) $tt['id'], 1, 'x')) === 409, 'a task ticket cannot be granted as a lump sum');
  $before = $bal();
  $pay = fn(array $tasks, ...$rest) => $svc::pay((int) $user->id, 'ayetstudios_static', 999002, $tasks, ...$rest);
  $ok($tries(fn() => $pay([['key' => $k5, 'amount_usd' => 0.7], ['key' => $k10, 'amount_usd' => 0]], (int) $tt['id'])) === 422 && $bal() === $before, 'one invalid amount pays nothing');
  $ok($tries(fn() => $pay([['key' => $k5, 'amount_usd' => 1], ['key' => $k5, 'amount_usd' => 1]])) === 409 && $bal() === $before, 'the same task twice in one payout pays nothing');
  $pay([['key' => $k5, 'amount_usd' => 0.7]], (int) $tt['id']);
  $tk = \SimpleOfferwall\Models\SupportTickets::findById((int) $tt['id']);
  $ok($tk->status === 'in_review' && abs($bal() - $before - 0.7) < 0.0001, 'paying one task keeps the ticket open for the other');
  $ok($tries(fn() => $pay([['key' => $k10, 'amount_usd' => 1], ['key' => $k5, 'amount_usd' => 1]])) === 409 && abs($bal() - $before - 0.7) < 0.0001, 'a paid task cannot be paid again, and nothing else in that payout is');
  // same guard at database level: a stale page that still believes the task is unpaid
  $m = new \ReflectionMethod($svc, 'payOne');
  $m->setAccessible(true);
  $stale = ['key' => $k5, 'name' => 'Level 5', 'reward_usd' => 0.7, 'amount' => 0.7];
  global $wpdb;
  $wpdb->suppress_errors(true);
  $ok($tries(fn() => $svc::transaction(fn() => $m->invoke(null, (int) $user->id, 'ayetstudios_static', 999002, 'x', $stale, null))) === 409 && abs($bal() - $before - 0.7) < 0.0001, 'concurrent payouts of one task credit it once');
  $wpdb->suppress_errors(false);
  \SimpleOfferwall\Services\TicketService::reject((int) $tt['id'], 'Level 10 was not reached');
  $tk = \SimpleOfferwall\Models\SupportTickets::findById((int) $tt['id']);
  $ok($tk->status === 'resolved_granted' && abs((float) $tk->granted_reward_usd - 0.7) < 0.0001, 'rejecting the rest keeps the paid task granted');
  [, $ot] = $http('GET', "/me/tasks/{$o2->id}", null, $token);
  $ok(array_column($ot['tasks'], 'status') === ['paid', 'rejected'] && array_column($ot['tasks'], 'requestable') === [false, true], 'a rejected task can be requested again, a paid one cannot');
  // without a ticket, several tasks at once
  $o1tasks = $svc::forUser((int) $user->id, 'ayetstudios_static', 999001)['tasks'];
  $ok(count($o1tasks) === 1 && $o1tasks[0]['key'] === 'offer', 'an offer without a task list is payable as one task');
  $r = $pay([['key' => $k10, 'amount_usd' => 1.75]]);
  $ok($r['paid'] === 1 && abs($bal() - $before - 2.45) < 0.0001 && $svc::paidForTicket((int) $tt['id']) == 0.7, 'admin pays a task without a request; the resolved ticket is untouched');
  $svc::pay((int) $user->id, 'ayetstudios_static', 999001, [['key' => 'offer', 'amount_usd' => 0.5]]);
  \SimpleOfferwall\Models\Offers::deleteRow((int) $o2->id);
  $gone = $svc::forUser((int) $user->id, 'ayetstudios_static', 999002)['tasks'];
  $ok(array_column($gone, 'status') === ['paid', 'paid'], 'payouts are remembered after the offer is deleted');
  \SimpleOfferwall\Services\UsersService::grantReward((int) $user->id, round($before - $bal(), 2), 'smoke: undo task payouts');

  // --- shoutbox -----------------------------------------------------------------------
  [$s, $feed] = $http('GET', '/me/shoutbox', null, $token);
  $ok($s === 200 && $feed['can_post'] === false && $feed['eligibility']['earned_left'] > 0, 'shoutbox readable, posting locked below the earnings threshold');
  [$s] = $http('POST', '/me/shoutbox', ['message' => 'hello'], $token);
  $ok($s === 403, 'ineligible post → 403');

  // --- payout gating ------------------------------------------------------------------
  [$s, $err] = $http('POST', '/me/payouts', ['method' => 'paypal', 'amount_usd' => 5, 'destination' => 'smoke@example.com'], $token);
  $ok($s === 422 && ($err['code'] ?? '') === 'ow_earn_reward_insufficient_balance', 'payout refused with insufficient balance');
  \SimpleOfferwall\Services\UsersService::grantReward((int) $user->id, 10, 'smoke credit');
  [$s, $p] = $http('POST', '/me/payouts', ['method' => 'paypal', 'amount_usd' => 5, 'destination' => 'smoke@example.com'], $token);
  $ok($s === 201 && $p['status'] === 'requested', 'payout request accepted after a grant');
  [$s] = $http('POST', '/me/payouts', ['method' => 'paypal', 'amount_usd' => 5, 'destination' => 'smoke@example.com'], $token);
  $ok($s === 429, 'second payout in 24h → velocity limit');
  $rej = \SimpleOfferwall\Services\PayoutService::reject((int) $p['id'], 'smoke');
  $ok($rej->status === 'rejected' && abs((float) Users::findById((int) $user->id)->balance - 10.7) < 0.001, 'reject refunds the escrow');

  // --- user SPA page --------------------------------------------------------------------
  $page = wp_remote_get(home_url('/surveys/dashboard'), ['sslverify' => false]);
  $html = wp_remote_retrieve_body($page);
  $ok(wp_remote_retrieve_response_code($page) === 200 && str_contains($html, 'id="sow-root"') && str_contains($html, 'SOW_CONFIG'), '/surveys/dashboard serves the SPA shell');
} finally {
  foreach ($snapshot as $code => $data) {
    Providers::updateRow((int) Providers::findByCode($code)->id, $data);
  }
  global $wpdb;
  $wpdb->query("DELETE FROM {$wpdb->prefix}ow_earn_reward_offers WHERE network_offer_id >= 990000");
  echo "providers restored\n";
}

echo $fail ? "FAILED: {$fail}\n" : "ALL PASSED\n";
