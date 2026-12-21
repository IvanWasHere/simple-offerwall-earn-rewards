<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; rankings and idempotent prize slots must be read live

/** Survey / offer leaderboards, daily & monthly, with optional automatic prize payouts. */
class LeaderboardService
{
  public const BOARDS = ['surveys' => 'survey', 'offers' => 'offer'];

  /** [from, to, periodKey, secondsLeft] in site time. $offset = -1 → the previous period. */
  public static function bounds(string $period, int $offset = 0): array
  {
    $now = current_time('timestamp');
    if ($period === 'monthly') {
      $start = strtotime(gmdate('Y-m-01', $now) . " {$offset} month");
      $end = strtotime(gmdate('Y-m-01', $start) . ' +1 month');
      return [gmdate('Y-m-d 00:00:00', $start), gmdate('Y-m-d 00:00:00', $end), gmdate('Y-m', $start), max(0, $end - $now)];
    }
    $start = strtotime(gmdate('Y-m-d', $now)) + $offset * DAY_IN_SECONDS;
    $end = $start + DAY_IN_SECONDS;
    return [gmdate('Y-m-d 00:00:00', $start), gmdate('Y-m-d 00:00:00', $end), gmdate('Y-m-d', $start), max(0, $end - $now)];
  }

  public static function prizes(string $board, string $period): array
  {
    $all = (array) Settings::get('leaderboard_prizes', []);
    return array_map('intval', (array) ($all[$board][$period] ?? []));
  }

  /** Total prize coins per period over all boards (0 while prizes are off). @return array{daily:int, monthly:int} */
  public static function prizePools(): array
  {
    $out = ['daily' => 0, 'monthly' => 0];
    if (Settings::get('leaderboard_prizes_enabled', false)) {
      foreach (array_keys($out) as $period) {
        foreach (array_keys(self::BOARDS) as $board) {
          $out[$period] += array_sum(self::prizes($board, $period));
        }
      }
    }
    return $out;
  }

  /** @return array<int, array{user_id:int, earned_coins:int}> ranked */
  public static function ranking(string $board, string $from, string $to, int $limit): array
  {
    global $wpdb;
    $kind = self::BOARDS[$board] ?? 'offer';
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $kind is whitelisted via self::BOARDS and kindSql() returns a fixed SQL fragment only
    $rows = $wpdb->get_results($wpdb->prepare(
      "SELECT t.user_id, SUM(t.reward_usd) usd FROM %i t JOIN %i u ON u.id = t.user_id
        WHERE t.type = 'credit' AND t.status IN ('confirmed','pending','held') AND t.created_at >= %s AND t.created_at < %s
          AND u.status = 'active' AND u.role = 'user'" . RewardsService::kindSql($kind, 't') . "
        GROUP BY t.user_id HAVING usd > 0 ORDER BY usd DESC, MIN(t.id) ASC LIMIT %d",
      simpleofferwall_table('transactions'),
      Users::t(),
      $from,
      $to,
      $limit
    )) ?: [];
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
    return array_map(fn($r) => ['user_id' => (int) $r->user_id, 'earned_coins' => CoinLedger::toCoins((float) $r->usd)], $rows);
  }

  public static function board(string $board, string $period, ?object $viewer = null): array
  {
    $board = isset(self::BOARDS[$board]) ? $board : 'surveys';
    $period = $period === 'monthly' ? 'monthly' : 'daily';
    [$from, $to, $key, $left] = self::bounds($period);
    $size = max(3, min(100, (int) Settings::get('leaderboard_size', 25)));
    $prizes = Settings::get('leaderboard_prizes_enabled', false) ? self::prizes($board, $period) : [];
    $ranking = self::ranking($board, $from, $to, $size);
    $entries = [];
    foreach ($ranking as $i => $r) {
      $u = Users::findById($r['user_id']);
      $entries[] = [
        'rank' => $i + 1,
        'name' => $u ? Users::publicName($u) : 'Anonymous',
        'avatar_color' => Users::avatarColor($r['user_id']),
        'initial' => mb_strtoupper(mb_substr($u ? Users::publicName($u) : 'A', 0, 1)),
        'earned_coins' => $r['earned_coins'],
        'bonus_coins' => $prizes[$i] ?? 0,
        'is_you' => $viewer && (int) $viewer->id === $r['user_id'],
      ];
    }
    $you = null;
    if ($viewer) {
      $all = self::ranking($board, $from, $to, 100000);
      foreach ($all as $i => $r) {
        if ($r['user_id'] === (int) $viewer->id) {
          $you = ['rank' => $i + 1, 'earned_coins' => $r['earned_coins']];
        }
      }
    }
    $pool = function (string $b, string $p) {
      return Settings::get('leaderboard_prizes_enabled', false) ? array_sum(self::prizes($b, $p)) : 0;
    };
    return [
      'board' => $board,
      'period' => $period,
      'period_key' => $key,
      'resets_in_sec' => $left,
      'prizes_enabled' => (bool) Settings::get('leaderboard_prizes_enabled', false),
      'prize_pool_coins' => ['surveys' => $pool('surveys', $period), 'offers' => $pool('offers', $period)],
      'entries' => $entries,
      'you' => $you,
    ];
  }

  /** Cron: pay the prizes of the periods that just ended (idempotent per slot). */
  public static function payoutEnded(): int
  {
    if (!Settings::get('leaderboard_prizes_enabled', false)) {
      return 0;
    }
    global $wpdb;
    $paid = 0;
    foreach (['daily', 'monthly'] as $period) {
      [$from, $to, $key] = self::bounds($period, -1);
      foreach (array_keys(self::BOARDS) as $board) {
        $prizes = self::prizes($board, $period);
        foreach (self::ranking($board, $from, $to, count($prizes)) as $i => $r) {
          $bonus = $prizes[$i] ?? 0;
          if ($bonus <= 0) {
            continue;
          }
          $ins = $wpdb->query($wpdb->prepare('INSERT IGNORE INTO %i (board, period, period_key, rank_pos, user_id, earned_coins, bonus_coins, created_at) VALUES (%s, %s, %s, %d, %d, %d, %d, %s)', simpleofferwall_table('leaderboard_payouts'), $board, $period, $key, $i + 1, $r['user_id'], $r['earned_coins'], $bonus, current_time('mysql')));
          if ((int) $ins !== 1) {
            continue;
          }
          /* translators: 1: rank position, 2: leaderboard name, 3: period key */
          $tx = CoinLedger::credit($r['user_id'], CoinLedger::toUsd($bonus), 'bonus', 'bonus', "lb-{$board}-{$period}-{$key}-" . ($i + 1), sprintf(__('Leaderboard prize: #%1$d %2$s (%3$s)', 'simple-offerwall-earn-rewards'), $i + 1, $board, $key));
          $wpdb->update(simpleofferwall_table('leaderboard_payouts'), ['transaction_id' => $tx], ['board' => $board, 'period' => $period, 'period_key' => $key, 'rank_pos' => $i + 1]);
          $paid++;
        }
      }
    }
    if ($paid) {
      AuditService::log('leaderboard_prizes_paid', 'leaderboard', null, ['count' => $paid], 'system', null);
    }
    return $paid;
  }
}
