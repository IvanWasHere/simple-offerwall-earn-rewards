<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\Providers;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; per-user profile stats must reflect the live ledger

/** Profile page data, earnings chart, achievements, notifications, live feed and the walls list. */
class ProfileService
{
  public static function profile(object $u): array
  {
    global $wpdb;
    $t = simpleofferwall_table('transactions');
    $xp = CoinLedger::toCoins((float) $u->lifetime_earned);
    return Users::toPublic($u) + [
      'balance_coins' => CoinLedger::toCoins((float) $u->balance),
      'pending_coins' => CoinLedger::toCoins((float) $u->pending_balance),
      'level' => LevelService::describe(max(0, $xp), (int) Settings::get('xp_level_base', 100)),
      'stats' => [
        'total_earnings_coins' => $xp,
        'completed_offers' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id = %d AND type = 'credit' AND status IN ('confirmed','pending','held')", $t, $u->id)),
        'users_referred' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE referred_by = %d', Users::t(), $u->id)),
        'earnings_30d_coins' => CoinLedger::toCoins((float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(reward_usd),0) FROM %i WHERE user_id = %d AND direction = 'in' AND status IN ('confirmed','pending','held') AND created_at >= %s", $t, $u->id, simpleofferwall_now('-30 days')))),
        'referral_earnings_coins' => CoinLedger::toCoins((float) ($u->referral_earned_usd ?? 0)),
      ],
      'ui_prefs' => json_decode((string) ($u->ui_prefs ?? ''), true) ?: new \stdClass(),
      'referral' => ReferralService::stats($u),
    ];
  }

  public static function update(object $u, array $in): array
  {
    $f = [];
    if (array_key_exists('display_name', $in)) {
      $name = trim(sanitize_text_field((string) $in['display_name']));
      if (mb_strlen($name) > 40) {
        throw new ApiException('ow_earn_reward_invalid_name', esc_html__('Display name: maximum 40 characters.', 'simple-offerwall-earn-rewards'), 422);
      }
      $words = (array) Settings::get('shoutbox_profanity_list', []);
      if ($name !== '' && ShoutboxService::filter($name, true, $words) !== $name) {
        throw new ApiException('ow_earn_reward_invalid_name', esc_html__('Please choose another display name.', 'simple-offerwall-earn-rewards'), 422);
      }
      $f['display_name'] = $name !== '' ? $name : null;
    }
    if (array_key_exists('profile_public', $in)) {
      $f['profile_public'] = $in['profile_public'] ? 1 : 0;
    }
    if (array_key_exists('country_code', $in)) {
      $c = strtoupper(substr(sanitize_text_field((string) $in['country_code']), 0, 2));
      $f['country_code'] = preg_match('/^[A-Z]{2}$/', $c) ? $c : null;
    }
    if (isset($in['ui_prefs']) && is_array($in['ui_prefs'])) {
      $allowed = ['theme', 'language', 'balance_animation', 'earn_sound', 'local_currency', 'activity_bar'];
      $prefs = array_intersect_key($in['ui_prefs'], array_flip($allowed));
      $f['ui_prefs'] = wp_json_encode(array_merge(json_decode((string) ($u->ui_prefs ?? ''), true) ?: [], $prefs));
    }
    if ($f) {
      $f['updated_at'] = current_time('mysql');
      Users::updateRow((int) $u->id, $f);
    }
    return self::profile(Users::findById((int) $u->id));
  }

  /** Delete own account: anonymise, revoke sessions; ledger kept for accounting. */
  public static function deleteAccount(object $u, string $password): void
  {
    if (!password_verify($password, $u->password_hash)) {
      throw new ApiException('ow_earn_reward_invalid_password', esc_html__('Password is incorrect.', 'simple-offerwall-earn-rewards'), 403);
    }
    Users::updateRow((int) $u->id, [
      'status' => 'deleted',
      'email' => 'deleted-' . $u->id . '@deleted.invalid',
      'email_normalized' => 'deleted-' . $u->id . '@deleted.invalid',
      'display_name' => null,
      'profile_public' => 0,
      'payout_address' => null,
      'password_hash' => wp_hash_password(wp_generate_password(32)),
      'updated_at' => current_time('mysql'),
    ]);
    \SimpleOfferwall\Models\UserSessions::revokeAllForUser((int) $u->id);
    AuditService::log('account_deleted_by_user', 'user', (int) $u->id, [], 'user', (int) $u->id);
  }

  /** Earnings chart: range 24h (hourly buckets) | 7d | 30d (daily). Coins. $type limits it to one ledger type (e.g. 'referral'). */
  public static function earningsChart(object $u, string $range, string $type = ''): array
  {
    global $wpdb;
    $typeLike = $type !== '' ? $wpdb->esc_like($type) : '%';
    $t = simpleofferwall_table('transactions');
    $now = current_time('timestamp');
    if ($range === '24h') {
      $start = $now - 23 * HOUR_IN_SECONDS;
      $start = $start - ($start % HOUR_IN_SECONDS);
      $rows = $wpdb->get_results($wpdb->prepare("SELECT DATE_FORMAT(created_at, '%%Y-%%m-%%d %%H:00') b, SUM(reward_usd) v FROM %i WHERE user_id = %d AND type LIKE %s AND direction = 'in' AND status IN ('confirmed','pending','held') AND created_at >= %s GROUP BY b", $t, $u->id, $typeLike, gmdate('Y-m-d H:i:s', $start)), OBJECT_K) ?: [];
      $points = [];
      for ($ts = $start; $ts <= $now; $ts += HOUR_IN_SECONDS) {
        $k = gmdate('Y-m-d H:00', $ts);
        $points[] = ['t' => $k, 'coins' => CoinLedger::toCoins((float) ($rows[$k]->v ?? 0))];
      }
      return ['range' => '24h', 'bucket' => 'hour', 'points' => $points];
    }
    $days = $range === '30d' ? 30 : 7;
    $from = gmdate('Y-m-d', $now - ($days - 1) * DAY_IN_SECONDS);
    $rows = $wpdb->get_results($wpdb->prepare("SELECT DATE(created_at) b, SUM(reward_usd) v FROM %i WHERE user_id = %d AND type LIKE %s AND direction = 'in' AND status IN ('confirmed','pending','held') AND created_at >= %s GROUP BY b", $t, $u->id, $typeLike, $from . ' 00:00:00'), OBJECT_K) ?: [];
    $points = [];
    for ($ts = strtotime($from); $ts <= $now; $ts += DAY_IN_SECONDS) {
      $k = gmdate('Y-m-d', $ts);
      $points[] = ['t' => $k, 'coins' => CoinLedger::toCoins((float) ($rows[$k]->v ?? 0))];
    }
    return ['range' => $days . 'd', 'bucket' => 'day', 'points' => $points];
  }

  public static function achievements(object $u): array
  {
    $p = self::profile($u);
    $s = $p['stats'];
    global $wpdb;
    $withdrawals = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id = %d AND status = 'paid'", simpleofferwall_table('payouts'), $u->id));
    $defs = [
      ['first_offer', 'First steps', 'Complete your first offer or survey', $s['completed_offers'], 1],
      ['offers_10', 'Getting serious', 'Complete 10 offers or surveys', $s['completed_offers'], 10],
      ['offers_100', 'Task master', 'Complete 100 offers or surveys', $s['completed_offers'], 100],
      ['coins_1000', 'Coin collector', 'Earn 1,000 coins', $s['total_earnings_coins'], 1000],
      ['coins_10000', 'Coin hoarder', 'Earn 10,000 coins', $s['total_earnings_coins'], 10000],
      ['first_withdrawal', 'Cashing out', 'Complete your first withdrawal', $withdrawals, 1],
      ['streak_7', 'On fire', 'Reach a 7-day bonus streak', (int) $u->daily_streak, 7],
      ['referral_1', 'Recruiter', 'Refer your first friend', $s['users_referred'], 1],
      ['level_5', 'Level 5', 'Reach level 5', $p['level']['level'], 5],
    ];
    return array_map(fn($d) => ['key' => $d[0], 'title' => $d[1], 'description' => $d[2], 'progress' => min((int) $d[3], $d[4]), 'target' => $d[4], 'unlocked' => (int) $d[3] >= $d[4]], $defs);
  }

  /** Bell: recent credits, payout status changes and ticket answers. */
  public static function notifications(object $u): array
  {
    global $wpdb;
    $items = [];
    foreach ($wpdb->get_results($wpdb->prepare("SELECT id, type, reward_usd, offer_name, status, created_at FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT 15", simpleofferwall_table('transactions'), $u->id)) ?: [] as $t) {
      $coins = CoinLedger::toCoins((float) $t->reward_usd);
      $items[] = ['id' => 'tx-' . $t->id, 'kind' => $coins >= 0 ? 'earned' : 'reversed', 'title' => ($coins >= 0 ? '+' : '') . number_format($coins) . ' coins', 'body' => (string) $t->offer_name, 'status' => $t->status, 'at' => $t->created_at];
    }
    foreach ($wpdb->get_results($wpdb->prepare("SELECT id, method, amount_usd, status, COALESCE(processed_at, approved_at, requested_at) at FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT 5", simpleofferwall_table('payouts'), $u->id)) ?: [] as $p) {
      $items[] = ['id' => 'po-' . $p->id, 'kind' => 'payout', 'title' => sprintf('Withdrawal #%d %s', $p->id, $p->status), 'body' => strtoupper($p->method) . ' · ' . number_format(CoinLedger::toCoins((float) $p->amount_usd)) . ' coins', 'status' => $p->status, 'at' => $p->at];
    }
    foreach ($wpdb->get_results($wpdb->prepare("SELECT id, subject, status, resolved_at FROM %i WHERE user_id = %d AND resolved_at IS NOT NULL ORDER BY id DESC LIMIT 5", simpleofferwall_table('support_tickets'), $u->id)) ?: [] as $tk) {
      $items[] = ['id' => 'tk-' . $tk->id, 'kind' => 'ticket', 'title' => 'Support ticket answered', 'body' => $tk->subject, 'status' => $tk->status, 'at' => $tk->resolved_at];
    }
    usort($items, fn($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
    return array_slice($items, 0, 20);
  }

  /** Public live ticker of recent earnings (no emails; private profiles anonymous). */
  public static function liveFeed(int $limit = 30): array
  {
    if (!Settings::get('live_feed_enabled', true)) {
      return [];
    }
    $cached = get_transient('ow_earn_reward_live_feed');
    if (is_array($cached)) {
      return $cached;
    }
    global $wpdb;
    $names = [];
    foreach (Providers::all_() as $p) {
      $names[$p->code] = $p->display_name;
    }
    $rows = $wpdb->get_results($wpdb->prepare(
      "SELECT t.id, t.user_id, t.network, t.reward_usd, t.created_at, u.email, u.display_name, u.profile_public FROM %i t JOIN %i u ON u.id = t.user_id
        WHERE t.type IN ('credit','bonus') AND t.direction = 'in' AND t.status IN ('confirmed','pending') AND u.role = 'user' ORDER BY t.id DESC LIMIT %d",
      simpleofferwall_table('transactions'),
      Users::t(),
      $limit
    )) ?: [];
    $out = array_map(fn($r) => [
      'id' => (int) $r->id,
      'name' => Users::publicName($r),
      'initial' => mb_strtoupper(mb_substr(Users::publicName($r), 0, 1)),
      'avatar_color' => Users::avatarColor((int) $r->user_id),
      'coins' => CoinLedger::toCoins((float) $r->reward_usd),
      'source' => $names[$r->network] ?? ($r->network === 'bonus' ? 'Bonus' : ucfirst((string) $r->network)),
      'at' => $r->created_at,
    ], $rows);
    set_transient('ow_earn_reward_live_feed', $out, 15);
    return $out;
  }

  /**
   * Hosted offerwalls (iframe / redirect networks) as wall tiles for the Earn page.
   * API providers (survey_api / offerwall_api / static_api) are not walls: their surveys and
   * offers are native cards; see providers().
   */
  public static function walls(object $user): array
  {
    $out = [];
    foreach (Providers::enabled(['iframe', 'redirect']) as $p) {
      $a = NetworkRegistry::instantiate($p);
      if (!$a) {
        continue;
      }
      $out[] = [
        'code' => $p->code,
        'name' => $p->display_name,
        'mode' => $p->integration_mode,
        'category' => $a->extra('category') === 'surveys' ? 'Surveys' : 'Offers',
        'logo_url' => (string) $a->extra('logo_url', ''),
        'bonus_pct' => (int) $a->extra('bonus_pct', 0),
        'hot' => (bool) $a->extra('hot', false),
        'description' => (string) $a->extra('description', ''),
        'action' => [
          'type' => $p->integration_mode === 'redirect' || $a->extra('open_mode') === 'new_tab' ? 'new_tab' : 'iframe',
          'url' => $a->buildOfferwallUrl($user),
          'sandbox' => (string) $a->extra('sandbox_flags', 'allow-scripts allow-same-origin allow-popups allow-forms allow-popups-to-escape-sandbox'),
        ],
      ];
    }
    return $out;
  }

  /** API providers' display data (logo + bonus badge) for survey / offer cards and banners. */
  public static function providers(): array
  {
    $out = [];
    foreach (Providers::enabled(['survey_api', 'offerwall_api', 'static_api']) as $p) {
      $a = NetworkRegistry::instantiate($p);
      if (!$a) {
        continue;
      }
      $out[] = [
        'code' => $p->code,
        'name' => $p->display_name,
        'mode' => $p->integration_mode,
        'kind' => $p->integration_mode === 'survey_api' ? 'surveys' : 'offers',
        'logo_url' => (string) $a->extra('logo_url', ''),
        'bonus_pct' => (int) $a->extra('bonus_pct', 0),
        'description' => (string) $a->extra('description', ''),
      ];
    }
    return $out;
  }
}
