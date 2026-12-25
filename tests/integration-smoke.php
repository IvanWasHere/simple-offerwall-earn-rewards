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

global $wpdb;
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

  // --- offerwall_api: two users, one offer (in-process, ayeT is faked) ------------------
  $api = NetworkRegistry::create(['type' => 'offerwall_api', 'adapter' => 'ayetstudios_offerwall', 'name' => 'Smoke API', 'code' => 'smoke_owapi_' . time()]);
  Providers::updateRow((int) $api->id, ['credentials_encrypted' => Crypto::encryptArray(['adslot_id' => 990001]), 'is_enabled' => 1, 'is_configured' => 1]);
  Providers::flushCache();
  $other = AuthService::createUser('smoke-b' . time() . '@example.com', 'secret123', '127.0.0.1', 'DE', false);
  $calls = 0;
  $fake = function ($pre, $args, $url) use (&$calls, $user) {
    if (!str_contains($url, '/offerwall_api/990001')) {
      // the dev site's own offerwall_api networks: no offers, no real request
      return str_contains($url, '/offerwall_api/') ? ['headers' => [], 'cookies' => [], 'filename' => null, 'response' => ['code' => 200, 'message' => 'OK'], 'body' => '{"offers":[]}'] : $pre;
    }
    $calls++;
    parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $q);
    $isA = $q['external_identifier'] === $user->external_identifier;
    $offer = fn(int $id) => ['id' => $id, 'name' => "Game {$id}", 'payout' => 10, 'payout_name' => '10 Points', 'conversion_type' => 'cpe', 'epc' => 99999, 'offer_status' => $isA ? 'started' : 'new', 'tracking_link' => "https://ayet.test/go/{$id}/TOKEN-" . ($isA ? 'A' : 'B') . '?x=1',
      'cpe_instructions' => [['name' => 'Level 5', 'uuid' => 'l5', 'payout' => 10, 'currency' => 'Points', 'completed' => $isA, 'status' => $isA ? 'completed' : 'available']]];
    return ['headers' => [], 'cookies' => [], 'filename' => null, 'response' => ['code' => 200, 'message' => 'OK'], 'body' => wp_json_encode(['offers' => $isA ? [$offer(990501), $offer(990503), $offer(990502)] : [$offer(990501), $offer(990503)]])];
  };
  add_filter('pre_http_request', $fake, 1, 3);
  $OS = \SimpleOfferwall\Services\OfferService::class;
  $rq = new WP_REST_Request('GET', '/');
  $rq->set_param('network', $api->code);
  $seen = fn(object $u) => array_column($OS::listForUser($u, $rq)['offers'], null, 'network_offer_id');
  $b = $seen($other);
  $ok($b[990501]['provider_name'] === 'Smoke API', 'an offer names its provider: the title when there is no public name');
  Providers::updateRow((int) $api->id, ['public_name' => 'Acme Offers']);
  Providers::flushCache();
  $a = $seen($user); // A loads last: the shared row was last written by A's response
  $ok($a[990501]['provider_name'] === 'Acme Offers', 'the public name replaces it');
  $ok(count($a) === 3 && count($b) === 2, 'each user gets only the offers ayeT returned for them');
  $b = $seen($other);
  $ok($a[990501]['tasks'][0]['completed'] === true && $b[990501]['tasks'][0]['completed'] === false, 'task progress is not shared between users');
  $urlB = $OS::open($other, (string) $b[990501]['id'], $rq)['redirect_url'];
  $urlA = $OS::open($user, (string) $a[990501]['id'], $rq)['redirect_url'];
  $ok(str_contains($urlB, 'TOKEN-B') && str_contains($urlB, 'external_identifier=' . $other->external_identifier) && !str_contains($urlB, 'TOKEN-A'), "B is sent through B's own link although A loaded the offer last");
  $ok(str_contains($urlA, 'TOKEN-A') && !str_contains($urlA, 'TOKEN-B'), "A can open the offer A already started, through A's link");
  $denied = 0;
  $n = $calls;
  for ($i = 0; $i < 2; $i++) {
    try {
      $OS::open($other, (string) $a[990502]['id'], $rq);
    } catch (\SimpleOfferwall\Support\ApiException $e) {
      $denied++;
    }
  }
  $ok($denied === 2 && $calls === $n + 1, "an offer that is not on B's list is refused, asking ayeT only once a minute");
  $mine = fn(object $u) => current(array_filter($OS::startedTasks($u)['items'], fn($o) => $o['network_offer_id'] === 990501));
  $ok($mine($user)['tasks'][0]['completed'] === true && $mine($other)['tasks'][0]['completed'] === false && $mine($user)['available'], 'My Tasks shows each user their own progress');
  $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}ow_earn_reward_user_offers WHERE user_id = %d", $user->id));
  delete_transient('ow_earn_reward_owlink_' . $user->id . '_' . $api->code);
  $ok(str_contains($OS::open($user, (string) $a[990501]['id'], $rq)['redirect_url'], 'TOKEN-A'), 'a missing link is fetched again for the same user');
  $sharedRow = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}ow_earn_reward_offers WHERE network_offer_id = 990501");
  $ok(!str_contains((string) wp_json_encode($sharedRow), 'TOKEN-'), 'the shared offer holds no personal link');
  // B converts on two offers: two credits for B on the right offers, nothing for A
  $convertsTwice = function (object $net, string $label, array $offers, callable $postback, object $winner, object $loser) use ($OS, $ok, $wpdb) {
    $map = NetworkRegistry::instantiate($net)->getDefaultPostbackMap();
    $send = function (int $i) use ($net, $map, $offers, $postback, $winner) {
      $p = (new \SimpleOfferwall\Services\PostbackParamMapper($map))->apply($postback($winner, $offers[$i], "smoke-{$net->id}-{$i}", (string) ($i + 1)));
      $p->network = $net->code;
      return (new \SimpleOfferwall\Services\PostbackService($net))->handle($p, '127.0.0.1')->status;
    };
    $before = [(float) Users::findById((int) $winner->id)->lifetime_earned, (float) Users::findById((int) $loser->id)->lifetime_earned];
    $states = [$send(0), $send(1), $send(0)];
    $rows = $wpdb->get_results($wpdb->prepare("SELECT user_id, offer_id, reward_usd FROM {$wpdb->prefix}ow_earn_reward_transactions WHERE network = %s AND type = 'credit' ORDER BY id", $net->code));
    $ok($states === ['OK', 'OK', 'ALREADY_PROCESSED'] && array_map('intval', array_column($rows, 'user_id')) === [(int) $winner->id, (int) $winner->id], "{$label}: B converts on two offers, both credit B, a repeat credits nothing");
    $ok(array_map('intval', array_column($rows, 'offer_id')) === array_map(fn($o) => (int) $o->network_offer_id, $offers) && abs((float) $rows[1]->reward_usd - 2 * (float) $rows[0]->reward_usd) < 0.001, "{$label}: each credit is saved on its own offer with its own amount");
    $earned = function (object $u) use ($OS, $net, $offers) {
      $items = array_column(array_filter($OS::startedTasks($u)['items'], fn($t) => $t['network'] === $net->code), null, 'network_offer_id');
      return array_map(fn($o) => ($items[(int) $o->network_offer_id]['earned_coins'] ?? -1) + ($items[(int) $o->network_offer_id]['pending_coins'] ?? 0), $offers);
    };
    [$x, $y] = $earned($winner);
    $sum = (float) $rows[0]->reward_usd + (float) $rows[1]->reward_usd;
    $ok($x > 0 && abs($y - 2 * $x) <= 1 && array_sum(array_map(fn($v) => max(0, $v), $earned($loser))) == 0, "{$label}: My Tasks shows both rewards to B and none to A");
    $ok(abs((float) Users::findById((int) $winner->id)->lifetime_earned - $before[0] - $sum) < 0.001 && (float) Users::findById((int) $loser->id)->lifetime_earned === $before[1], "{$label}: only B's earnings went up, by both rewards");
  };
  Users::updateRow((int) $other->id, ['created_at' => simpleofferwall_now('-30 days')]);
  $OS::open($other, (string) $b[990503]['id'], $rq);
  $pair = array_map(fn($id) => \SimpleOfferwall\Models\Offers::findOneBy(['network' => $api->code, 'network_offer_id' => $id]), [990501, 990503]);
  $ayetPostback = fn($u, $o, $tid, $usd) => ['transaction_id' => $tid, 'external_identifier' => $u->external_identifier, 'payout_usd' => $usd, 'offer_id' => $o->network_offer_id, 'callback_type' => 'conversion', 'custom_5' => $o->id];
  $convertsTwice(Providers::findByCode($api->code), 'ayetstudios_offerwall', $pair, $ayetPostback, $other, $user);
  remove_filter('pre_http_request', $fake, 1);

  // --- the other offer APIs: two users, one offer (in-process, the networks are faked) ---
  $people = ['A' => Users::findById((int) $user->id), 'B' => Users::findById((int) $other->id)];
  $who = fn($ext) => $ext === $people['A']->external_identifier ? 'A' : ($ext === $people['B']->external_identifier ? 'B' : 'UNKNOWN');
  $prime = ['smoke990601', 'smoke990602'];
  $cases = [
    'torox' => ['type' => 'static_api', 'creds' => ['source_id' => '990001', 'token' => 'T', 'postback_secret' => 'S'], 'ids' => [990601, 990611],
      'reply' => fn($url, $q, $h) => str_contains($url, '/partner/user/click') ? ['ok' => true, 'clickUrl' => "https://torox.test/c?o={$q['campaign_id']}&t=TOKEN-" . $who($q['uid'] ?? '')] : null,
      'postback' => fn($u, $o, $tid, $usd) => ['id' => $tid, 'oid' => $o->network_offer_id, 'user_id' => $u->external_identifier, 'payout' => $usd, 'amount' => '100', 'subid2' => $o->id]],
    'bitlabs_offers' => ['type' => 'offerwall_api', 'creds' => ['api_token' => 'T', 'app_secret' => 'S'], 'ids' => [990602, 990612],
      'reply' => function ($url, $q, $h) use ($who) {
        $u = $who($h['X-User-Id'] ?? '');
        $o = fn($id) => ['id' => $id, 'anchor' => 'Bit', 'epc' => 99999, 'click_url' => "https://bitlabs.test/c?o={$id}&t=TOKEN-{$u}", 'support_url' => "https://bitlabs.test/s?t=TOKEN-{$u}", 'events' => [['name' => 'Install', 'payout' => '1', 'status' => $u === 'A' ? 'completed' : 'open']]];
        // A has already started the offer, so BitLabs also returns A's link to carry on
        return ['data' => ['offers' => [$o(990602), $o(990612)], 'started_offers' => $u === 'A' ? [['id' => 990602, 'continue_url' => 'https://bitlabs.test/go?t=TOKEN-A']] : []]];
      },
      'postback' => fn($u, $o, $tid, $usd) => ['uid' => $u->external_identifier, 'tx' => $tid, 'usd' => $usd, 'val' => '100', 'type' => 'COMPLETE', 'offer_state' => 'COMPLETED', 'offer_id' => $o->network_offer_id]],
    'primeearn_offers' => ['type' => 'offerwall_api', 'creds' => ['app_token' => 'T', 'app' => 'x', 'salt' => 's'], 'ids' => array_map([\SimpleOfferwall\Network\Parsers\PrimeearnOffersApiParser::class, 'numericId'], $prime),
      'reply' => function ($url, $q, $h) use ($who, $prime) {
        $o = fn($hash) => ['id' => $hash, 'title' => 'Prime', 'category' => 'game', 'cpa_total' => 1, 'reward' => 100, 'platforms' => ['web', 'android', 'ios'], 'tracking_url' => "https://prime.test/c?o={$hash}&t=TOKEN-" . $who($q['external_user_id'] ?? '')];
        $one = basename((string) wp_parse_url($url, PHP_URL_PATH));
        return ['data' => in_array($one, $prime, true) ? $o($one) : array_map($o, $prime)];
      },
      // PrimeEarn's own numeric offer_id is not the id we save (that comes from the hash); subid5 names our row
      'postback' => fn($u, $o, $tid, $usd) => ['user' => $u->external_identifier, 'tx_id' => $tid, 'payout' => $usd, 'reward' => '100', 'status' => 'COMPLETED', 'offer_id' => 4821 + (int) substr($tid, -1), 'subid5' => $o->id]],
    'ayetstudios_static' => ['type' => 'static_api', 'creds' => ['adslot_id' => 990001, 'api_key' => 'k'], 'ids' => [990604, 990614], 'reply' => fn() => null,
      'postback' => $ayetPostback],
  ];
  $extra = [];
  foreach ($cases as $adapter => $c) {
    $net = NetworkRegistry::create(['type' => $c['type'], 'adapter' => $adapter, 'name' => "Smoke {$adapter}", 'code' => 'smoke_' . substr($adapter, 0, 12) . '_' . time()]);
    $extra[] = $net;
    Providers::updateRow((int) $net->id, ['credentials_encrypted' => Crypto::encryptArray($c['creds']), 'is_enabled' => 1, 'is_configured' => 1]);
    Providers::flushCache();
    $net = Providers::findByCode($net->code);
    if ($c['type'] === 'static_api') {
      // one catalog row per offer for everybody
      foreach ($c['ids'] as $id) {
        $row = $adapter === 'torox'
          ? (new \SimpleOfferwall\Network\Parsers\ToroxApiParser())->parseOffer(['offerId' => $id, 'name' => 'Torox', 'payout' => 1, 'geos' => 'AA', 'os' => 'mobile,web'], 990001)
          : (new AyetstudiosStaticApiParser())->parseOffer(['id' => $id, 'name' => 'Static', 'payout_usd' => 1, 'tracking_link' => "https://ayet.test/pub/{$id}?external_identifier={subid}&gaid={gaid}"], 990001);
        $row['network'] = $net->code;
        $row['reward_usd'] = 0.7;
        OfferCatalogService::upsert($row);
      }
    }
    $fakeNet = function ($pre, $args, $url) use ($c) {
      if (!preg_match('/torox|bitlabs|primeearn|ayetstudios/', $url)) {
        return $pre;
      }
      parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $q);
      return ['headers' => [], 'cookies' => [], 'filename' => null, 'response' => ['code' => 200, 'message' => 'OK'], 'body' => wp_json_encode($c['reply']($url, $q, (array) $args['headers']) ?? ['offers' => []])];
    };
    add_filter('pre_http_request', $fakeNet, 1, 3);
    if ($c['type'] === 'offerwall_api') {
      $rq->set_param('network', $net->code);
      foreach (['B', 'A'] as $k) { // A loads last
        $OS::listForUser($people[$k], $rq);
      }
    }
    $saved = array_map(fn($id) => \SimpleOfferwall\Models\Offers::findOneBy(['network' => $net->code, 'network_offer_id' => $id]), $c['ids']);
    $ok(count(array_filter($saved)) === 2 && !str_contains((string) wp_json_encode($saved), 'TOKEN-'), "{$adapter}: the shared offers hold no personal links");
    $mark = fn(string $k) => $adapter === 'ayetstudios_static' ? 'external_identifier=' . $people[$k]->external_identifier . '&' : "TOKEN-{$k}";
    foreach (['B' => 'A', 'A' => 'B'] as $k => $not) {
      $links = array_map(fn($o) => $OS::open($people[$k], (string) $o->id, $rq)['redirect_url'], $saved);
      $ok($links[0] !== $links[1] && !array_filter($links, fn($l) => !str_contains($l, $mark($k)) || str_contains($l, $mark($not))), "{$adapter}: user {$k} is sent through {$k}'s own link on both offers");
    }
    $convertsTwice($net, $adapter, $saved, $c['postback'], $people['B'], $people['A']);
    remove_filter('pre_http_request', $fakeNet, 1);
  }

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
  foreach (array_merge(isset($api) ? [$api] : [], $extra ?? []) as $net) {
    // networks with transactions can't be deleted: drop the test ones first
    $wpdb->delete("{$wpdb->prefix}ow_earn_reward_transactions", ['network' => $net->code]);
    NetworkRegistry::delete($net);
  }
  echo "providers restored\n";
}

echo $fail ? "FAILED: {$fail}\n" : "ALL PASSED\n";
