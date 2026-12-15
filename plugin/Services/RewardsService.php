<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

/** Daily bonus streak, quests and bonus codes (Rewards page). All amounts configured in coins. */
class RewardsService
{
  /** Coins a user earned from offers/surveys (credits that weren't reversed/failed) since a datetime. */
  public static function earnedCoinsSince(int $userId, string $since, ?string $until = null, ?string $kind = null): float
  {
    global $wpdb;
    $sql = "SELECT COALESCE(SUM(reward_usd),0) FROM " . sow_table('transactions') . " WHERE user_id = %d AND type = 'credit' AND status IN ('confirmed','pending','held') AND created_at >= %s";
    $args = [$userId, $since];
    if ($until) {
      $sql .= ' AND created_at < %s';
      $args[] = $until;
    }
    $sql .= self::kindSql($kind);
    return CoinLedger::toCoins((float) $wpdb->get_var($wpdb->prepare($sql, ...$args)));
  }

  /** survey = credit linked to a survey row or a survey callback; offer = everything else. */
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
    $earned30 = self::earnedCoinsSince((int) $user->id, sow_now('-30 days'));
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
      throw new ApiException('sow_disabled', __('The daily bonus is disabled.', 'simple-offerwall'), 403);
    }
    if ($s['claimed_today']) {
      throw new ApiException('sow_already_claimed', __('You already claimed today. Come back tomorrow!', 'simple-offerwall'), 409);
    }
    if (!$s['eligible']) {
      throw new ApiException('sow_not_eligible', sprintf(__('Earn at least %s coins in 30 days to claim the daily bonus.', 'simple-offerwall'), number_format($s['min_earned_coins_30d'])), 403);
    }
    $today = current_time('Y-m-d');
    global $wpdb;
    // atomic: only one claim per day even with parallel requests
    $ok = $wpdb->query($wpdb->prepare('UPDATE ' . Users::t() . ' SET last_daily_claim = %s, daily_streak = %d WHERE id = %d AND (last_daily_claim IS NULL OR last_daily_claim <> %s)', $today, $s['next_day'], $user->id, $today));
    if ((int) $ok !== 1) {
      throw new ApiException('sow_already_claimed', __('You already claimed today. Come back tomorrow!', 'simple-offerwall'), 409);
    }
    CoinLedger::credit((int) $user->id, CoinLedger::toUsd($s['next_claim_coins']), 'bonus', 'bonus', 'daily-' . $user->id . '-' . $today, sprintf(__('Daily bonus (day %1$d, %2$sx)', 'simple-offerwall'), $s['next_day'], $s['multiplier']));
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
    $t = sow_table('transactions');
    $base = "FROM {$t} WHERE user_id = %d AND type = 'credit' AND status IN ('confirmed','pending','held') AND created_at >= %s AND created_at < %s";
    $args = [$user->id, $from, $to];
    switch ($q['goal'] ?? '') {
      case 'earn_coins':
        return (int) self::earnedCoinsSince((int) $user->id, $from, $to);
      case 'earn_on_network':
        return CoinLedger::toCoins((float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(reward_usd),0) {$base} AND network = %s", ...array_merge($args, [(string) ($q['network'] ?? '')]))));
      case 'complete_surveys':
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) {$base}" . self::kindSql('survey'), ...$args));
      case 'complete_offers':
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) {$base}" . self::kindSql('offer'), ...$args));
      case 'distinct_walls':
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT network) {$base}", ...$args));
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
        $claimed = (bool) $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . sow_table('quest_claims') . ' WHERE user_id = %d AND quest_key = %s AND period_key = %s', $user->id, $q['key'], $key));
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
      throw new ApiException('sow_disabled', __('Quests are disabled.', 'simple-offerwall'), 403);
    }
    $def = null;
    foreach ((array) Settings::get('quests', []) as $q) {
      if (($q['key'] ?? '') === $questKey) {
        $def = $q;
      }
    }
    if (!$def) {
      throw new ApiException('sow_not_found', __('Quest not found.', 'simple-offerwall'), 404);
    }
    [$from, $to, $period] = self::periodBounds($def['period'] ?? 'daily');
    if (self::questProgress($user, $def, $from, $to) < max(1, (int) $def['target'])) {
      throw new ApiException('sow_not_completed', __('This quest is not completed yet.', 'simple-offerwall'), 409);
    }
    global $wpdb;
    $coins = (int) ($def['reward_coins'] ?? 0);
    $ins = $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . sow_table('quest_claims') . ' (user_id, quest_key, period_key, reward_coins, created_at) VALUES (%d, %s, %s, %d, %s)', $user->id, $questKey, $period, $coins, current_time('mysql')));
    if ((int) $ins !== 1) {
      throw new ApiException('sow_already_claimed', __('Quest reward already claimed.', 'simple-offerwall'), 409);
    }
    $tx = CoinLedger::credit((int) $user->id, CoinLedger::toUsd($coins), 'bonus', 'bonus', "quest-{$user->id}-{$questKey}-{$period}", sprintf(__('Quest: %s', 'simple-offerwall'), $def['title'] ?? $questKey));
    $wpdb->update(sow_table('quest_claims'), ['transaction_id' => $tx], ['user_id' => $user->id, 'quest_key' => $questKey, 'period_key' => $period]);
    return ['claimed_coins' => $coins] + self::quests(Users::findById((int) $user->id));
  }

  // ------------------------------------------------------------------ bonus codes

  public static function redeemCode(object $user, string $code): array
  {
    global $wpdb;
    $code = strtoupper(trim($code));
    $t = sow_table('bonus_codes');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE code = %s", $code));
    if (!$row || !(int) $row->is_active || ($row->expires_at && strtotime($row->expires_at) < current_time('timestamp'))) {
      throw new ApiException('sow_invalid_code', __('This bonus code is invalid or expired.', 'simple-offerwall'), 404);
    }
    if (CoinLedger::toCoins((float) $user->lifetime_earned) < (int) $row->min_lifetime_coins) {
      throw new ApiException('sow_not_eligible', sprintf(__('Earn at least %s coins to use this code.', 'simple-offerwall'), number_format((int) $row->min_lifetime_coins)), 403);
    }
    // consume one use atomically
    $sql = "UPDATE {$t} SET uses = uses + 1 WHERE id = %d AND is_active = 1 AND (max_uses IS NULL OR uses < max_uses)";
    if ((int) $wpdb->query($wpdb->prepare($sql, $row->id)) !== 1) {
      throw new ApiException('sow_code_exhausted', __('This bonus code has been fully redeemed.', 'simple-offerwall'), 410);
    }
    $ins = $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . sow_table('bonus_code_redemptions') . ' (code_id, user_id, created_at) VALUES (%d, %d, %s)', $row->id, $user->id, current_time('mysql')));
    if ((int) $ins !== 1) {
      $wpdb->query($wpdb->prepare("UPDATE {$t} SET uses = uses - 1 WHERE id = %d", $row->id));
      throw new ApiException('sow_already_redeemed', __('You already used this code.', 'simple-offerwall'), 409);
    }
    $tx = CoinLedger::credit((int) $user->id, CoinLedger::toUsd((int) $row->reward_coins), 'bonus', 'bonus', "code-{$row->id}-{$user->id}", sprintf(__('Bonus code %s', 'simple-offerwall'), $code));
    $wpdb->update(sow_table('bonus_code_redemptions'), ['transaction_id' => $tx], ['code_id' => $row->id, 'user_id' => $user->id]);
    return ['ok' => true, 'reward_coins' => (int) $row->reward_coins];
  }
}
