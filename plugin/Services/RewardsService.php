<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; balances, claims and code uses must be read live, never from a cache

/** Daily bonus streak, quests and bonus codes (Rewards page). All amounts configured in coins. */
class RewardsService
{
  /** Coins a user earned from offers/surveys (credits that weren't reversed/failed) since a datetime. */
  public static function earnedCoinsSince(int $userId, string $since, ?string $until = null, ?string $kind = null): float
  {
    global $wpdb;
    $sql = "SELECT COALESCE(SUM(reward_usd),0) FROM %i WHERE user_id = %d AND type = 'credit' AND status IN ('confirmed','pending','held') AND created_at >= %s";
    $args = [simpleofferwall_table('transactions'), $userId, $since];
    if ($until) {
      $sql .= ' AND created_at < %s';
      $args[] = $until;
    }
    $sql .= self::kindSql($kind);
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is fixed SQL with %i/%d/%s placeholders plus a fixed kindSql() fragment
    return CoinLedger::toCoins((float) $wpdb->get_var($wpdb->prepare($sql, ...$args)));
  }

  /**
   * survey = credit linked to a survey row or a survey callback; offer = everything else.
   * Returns only fixed SQL fragments (no user input; $alias is always a hard-coded table alias),
   * so it is safe to append to prepared SQL here and in LeaderboardService.
   */
  public static function kindSql(?string $kind, string $alias = ''): string
  {
    $a = $alias ? $alias . '.' : '';
    return match ($kind) {
      'survey' => " AND ({$a}survey_id IS NOT NULL OR {$a}callback_type = 'survey')",
      'offer' => " AND ({$a}survey_id IS NULL AND ({$a}callback_type IS NULL OR {$a}callback_type <> 'survey'))",
      default => '',
    };
  }

  // ------------------------------------------------------------------ daily bonus

  public static function dailyStatus(object $user): array
  {
    $level = LevelService::describe(CoinLedger::toCoins((float) $user->lifetime_earned), (int) Settings::get('xp_level_base', 100));
    $today = current_time('Y-m-d');
    $yesterday = gmdate('Y-m-d', strtotime($today) - DAY_IN_SECONDS);
    $last = $user->last_daily_claim ?: null;
    $claimedToday = $last === $today;
    $continuing = $last === $yesterday || $claimedToday;
    $streak = $continuing ? (int) $user->daily_streak : 0;
    $nextDay = $claimedToday ? $streak + 1 : $streak + 1;
    $mults = array_map('floatval', (array) Settings::get('daily_bonus_multipliers', [1]));
    $base = LevelService::baseBonus($level['level'], (array) Settings::get('daily_bonus_base_by_level', ['0' => 10]));
    $mult = LevelService::multiplier($nextDay, $mults);
    $minEarned = (int) Settings::get('daily_bonus_min_earned_coins_30d', 1000);
    $earned30 = self::earnedCoinsSince((int) $user->id, simpleofferwall_now('-30 days'));
    $steps = [];
    foreach ($mults as $i => $m) {
      $steps[] = ['day' => $i + 1, 'multiplier' => $m, 'coins' => (int) round($base * $m), 'last' => $i === count($mults) - 1];
    }
    $levels = [];
    foreach ((array) Settings::get('daily_bonus_base_by_level', []) as $min => $coins) {
      $levels[] = ['level' => (int) $min, 'coins' => (int) $coins];
    }
    usort($levels, fn($a, $b) => $a['level'] <=> $b['level']);
    return [
      'enabled' => (bool) Settings::get('daily_bonus_enabled', true),
      'streak' => $streak,
      'claimed_today' => $claimedToday,
      'next_day' => $nextDay,
      'base_coins' => $base,
      'multiplier' => $mult,
      'next_claim_coins' => (int) round($base * $mult),
      'eligible' => $earned30 >= $minEarned,
      'min_earned_coins_30d' => $minEarned,
      'earned_coins_30d' => (int) $earned30,
      'next_reset_in_sec' => strtotime($today . ' +1 day') - current_time('timestamp'),
      'steps' => $steps,
      'levels' => $levels,
      'level' => $level,
    ];
  }

  public static function claimDaily(object $user): array
  {
    $s = self::dailyStatus($user);
    if (!$s['enabled']) {
      throw new ApiException('ow_earn_reward_disabled', esc_html__('The daily bonus is disabled.', 'simple-offerwall-earn-rewards'), 403);
    }
    if ($s['claimed_today']) {
      throw new ApiException('ow_earn_reward_already_claimed', esc_html__('You already claimed today. Come back tomorrow!', 'simple-offerwall-earn-rewards'), 409);
    }
    if (!$s['eligible']) {
      /* translators: %s: minimum number of coins */
      throw new ApiException('ow_earn_reward_not_eligible', sprintf(esc_html__('Earn at least %s coins in 30 days to claim the daily bonus.', 'simple-offerwall-earn-rewards'), esc_html(number_format($s['min_earned_coins_30d']))), 403);
    }
    $today = current_time('Y-m-d');
    global $wpdb;
    // atomic: only one claim per day even with parallel requests
    $ok = $wpdb->query($wpdb->prepare('UPDATE %i SET last_daily_claim = %s, daily_streak = %d WHERE id = %d AND (last_daily_claim IS NULL OR last_daily_claim <> %s)', Users::t(), $today, $s['next_day'], $user->id, $today));
    if ((int) $ok !== 1) {
      throw new ApiException('ow_earn_reward_already_claimed', esc_html__('You already claimed today. Come back tomorrow!', 'simple-offerwall-earn-rewards'), 409);
    }
    /* translators: 1: streak day number, 2: bonus multiplier */
    CoinLedger::credit((int) $user->id, CoinLedger::toUsd($s['next_claim_coins']), 'bonus', 'bonus', 'daily-' . $user->id . '-' . $today, sprintf(__('Daily bonus (day %1$d, %2$sx)', 'simple-offerwall-earn-rewards'), $s['next_day'], $s['multiplier']));
    return self::dailyStatus(Users::findById((int) $user->id)) + ['claimed_coins' => $s['next_claim_coins']];
  }

  // ------------------------------------------------------------------ quests

  public static function periodBounds(string $period): array
  {
    $now = current_time('timestamp');
    if ($period === 'weekly') {
      $start = strtotime('monday this week', $now);
      $end = $start + WEEK_IN_SECONDS;
      return [gmdate('Y-m-d 00:00:00', $start), gmdate('Y-m-d 00:00:00', $end), 'w' . gmdate('o-W', $start), $end - $now];
    }
    $start = strtotime(gmdate('Y-m-d', $now));
    return [gmdate('Y-m-d 00:00:00', $start), gmdate('Y-m-d 00:00:00', $start + DAY_IN_SECONDS), 'd' . gmdate('Y-m-d', $start), $start + DAY_IN_SECONDS - $now];
  }

  public static function questProgress(object $user, array $q, string $from, string $to): int
  {
    global $wpdb;
    $t = simpleofferwall_table('transactions');
    switch ($q['goal'] ?? '') {
      case 'earn_coins':
        return (int) self::earnedCoinsSince((int) $user->id, $from, $to);
      case 'earn_on_network':
        return CoinLedger::toCoins((float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(reward_usd),0) FROM %i WHERE user_id = %d AND type = 'credit' AND status IN ('confirmed','pending','held') AND created_at >= %s AND created_at < %s AND network = %s", $t, $user->id, $from, $to, (string) ($q['network'] ?? ''))));
      case 'complete_surveys':
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- kindSql() returns a fixed SQL fragment only
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id = %d AND type = 'credit' AND status IN ('confirmed','pending','held') AND created_at >= %s AND created_at < %s" . self::kindSql('survey'), $t, $user->id, $from, $to));
      case 'complete_offers':
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- kindSql() returns a fixed SQL fragment only
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id = %d AND type = 'credit' AND status IN ('confirmed','pending','held') AND created_at >= %s AND created_at < %s" . self::kindSql('offer'), $t, $user->id, $from, $to));
      case 'distinct_walls':
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT network) FROM %i WHERE user_id = %d AND type = 'credit' AND status IN ('confirmed','pending','held') AND created_at >= %s AND created_at < %s", $t, $user->id, $from, $to));
    }
    return 0;
  }

  public static function quests(object $user): array
  {
    global $wpdb;
    $out = ['enabled' => (bool) Settings::get('quests_enabled', true), 'daily' => [], 'weekly' => [], 'resets' => []];
    foreach (['daily', 'weekly'] as $period) {
      [$from, $to, $key, $left] = self::periodBounds($period);
      $out['resets'][$period] = $left;
      foreach ((array) Settings::get('quests', []) as $q) {
        if (($q['period'] ?? 'daily') !== $period || empty($q['key'])) {
          continue;
        }
        $progress = self::questProgress($user, $q, $from, $to);
        $target = max(1, (int) ($q['target'] ?? 1));
        $claimed = (bool) $wpdb->get_var($wpdb->prepare('SELECT 1 FROM %i WHERE user_id = %d AND quest_key = %s AND period_key = %s', simpleofferwall_table('quest_claims'), $user->id, $q['key'], $key));
        $out[$period][] = [
          'key' => $q['key'],
          'title' => (string) ($q['title'] ?? $q['key']),
          'goal' => $q['goal'] ?? '',
          'network' => $q['network'] ?? null,
          'target' => $target,
          'progress' => min($progress, $target),
          'reward_coins' => (int) ($q['reward_coins'] ?? 0),
          'cta' => (string) ($q['cta'] ?? 'offers'),
          'completed' => $progress >= $target,
          'claimed' => $claimed,
        ];
      }
    }
    return $out;
  }

  public static function claimQuest(object $user, string $questKey): array
  {
    if (!Settings::get('quests_enabled', true)) {
      throw new ApiException('ow_earn_reward_disabled', esc_html__('Quests are disabled.', 'simple-offerwall-earn-rewards'), 403);
    }
    $def = null;
    foreach ((array) Settings::get('quests', []) as $q) {
      if (($q['key'] ?? '') === $questKey) {
        $def = $q;
      }
    }
    if (!$def) {
      throw new ApiException('ow_earn_reward_not_found', esc_html__('Quest not found.', 'simple-offerwall-earn-rewards'), 404);
    }
    [$from, $to, $period] = self::periodBounds($def['period'] ?? 'daily');
    if (self::questProgress($user, $def, $from, $to) < max(1, (int) $def['target'])) {
      throw new ApiException('ow_earn_reward_not_completed', esc_html__('This quest is not completed yet.', 'simple-offerwall-earn-rewards'), 409);
    }
    global $wpdb;
    $coins = (int) ($def['reward_coins'] ?? 0);
    $ins = $wpdb->query($wpdb->prepare('INSERT IGNORE INTO %i (user_id, quest_key, period_key, reward_coins, created_at) VALUES (%d, %s, %s, %d, %s)', simpleofferwall_table('quest_claims'), $user->id, $questKey, $period, $coins, current_time('mysql')));
    if ((int) $ins !== 1) {
      throw new ApiException('ow_earn_reward_already_claimed', esc_html__('Quest reward already claimed.', 'simple-offerwall-earn-rewards'), 409);
    }
    /* translators: %s: quest title */
    $tx = CoinLedger::credit((int) $user->id, CoinLedger::toUsd($coins), 'bonus', 'bonus', "quest-{$user->id}-{$questKey}-{$period}", sprintf(__('Quest: %s', 'simple-offerwall-earn-rewards'), $def['title'] ?? $questKey));
    $wpdb->update(simpleofferwall_table('quest_claims'), ['transaction_id' => $tx], ['user_id' => $user->id, 'quest_key' => $questKey, 'period_key' => $period]);
    return ['claimed_coins' => $coins] + self::quests(Users::findById((int) $user->id));
  }

  // ------------------------------------------------------------------ bonus codes

  public static function redeemCode(object $user, string $code): array
  {
    global $wpdb;
    $code = strtoupper(trim($code));
    $t = simpleofferwall_table('bonus_codes');
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE code = %s', $t, $code));
    if (!$row || !(int) $row->is_active || ($row->expires_at && strtotime($row->expires_at) < current_time('timestamp'))) {
      throw new ApiException('ow_earn_reward_invalid_code', esc_html__('This bonus code is invalid or expired.', 'simple-offerwall-earn-rewards'), 404);
    }
    if (CoinLedger::toCoins((float) $user->lifetime_earned) < (int) $row->min_lifetime_coins) {
      /* translators: %s: minimum lifetime coins */
      throw new ApiException('ow_earn_reward_not_eligible', sprintf(esc_html__('Earn at least %s coins to use this code.', 'simple-offerwall-earn-rewards'), esc_html(number_format((int) $row->min_lifetime_coins))), 403);
    }
    // consume one use atomically
    if ((int) $wpdb->query($wpdb->prepare('UPDATE %i SET uses = uses + 1 WHERE id = %d AND is_active = 1 AND (max_uses IS NULL OR uses < max_uses)', $t, $row->id)) !== 1) {
      throw new ApiException('ow_earn_reward_code_exhausted', esc_html__('This bonus code has been fully redeemed.', 'simple-offerwall-earn-rewards'), 410);
    }
    $ins = $wpdb->query($wpdb->prepare('INSERT IGNORE INTO %i (code_id, user_id, created_at) VALUES (%d, %d, %s)', simpleofferwall_table('bonus_code_redemptions'), $row->id, $user->id, current_time('mysql')));
    if ((int) $ins !== 1) {
      $wpdb->query($wpdb->prepare('UPDATE %i SET uses = uses - 1 WHERE id = %d', $t, $row->id));
      throw new ApiException('ow_earn_reward_already_redeemed', esc_html__('You already used this code.', 'simple-offerwall-earn-rewards'), 409);
    }
    /* translators: %s: bonus code */
    $tx = CoinLedger::credit((int) $user->id, CoinLedger::toUsd((int) $row->reward_coins), 'bonus', 'bonus', "code-{$row->id}-{$user->id}", sprintf(__('Bonus code %s', 'simple-offerwall-earn-rewards'), $code));
    $wpdb->update(simpleofferwall_table('bonus_code_redemptions'), ['transaction_id' => $tx], ['code_id' => $row->id, 'user_id' => $user->id]);
    return ['ok' => true, 'reward_coins' => (int) $row->reward_coins];
  }
}
