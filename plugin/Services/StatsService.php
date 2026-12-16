<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\CampaignDailyStats;
use SimpleOfferwall\Models\DailyStats;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; atomic counters and live dashboard sums must not be cached

/**
 * Event-driven counters (§5.15). Every increment is one atomic
 * INSERT … ON DUPLICATE KEY UPDATE col = col + VALUES(col) — no read-modify-write.
 */
class StatsService
{
  public const DAILY_COLUMNS = ['signups', 'logins', 'clicks', 'conversions', 'chargebacks', 'reward_usd', 'payout_usd', 'manual_credits', 'payout_requests', 'payout_requested_usd', 'payout_paid', 'payout_paid_usd', 'fraud_events', 'tickets_opened', 'tickets_resolved', 'tickets_granted_usd', 'shoutbox_messages'];
  public const CAMPAIGN_COLUMNS = ['clicks', 'conversions', 'chargebacks', 'reward_usd', 'payout_usd'];
  public const MONEY_COLUMNS = ['reward_usd', 'payout_usd', 'payout_requested_usd', 'payout_paid_usd', 'tickets_granted_usd'];

  /** incrementDaily(['signups' => 1]) */
  public static function incrementDaily(array $deltas, ?string $day = null): void
  {
    $deltas = array_intersect_key($deltas, array_flip(self::DAILY_COLUMNS));
    if (!$deltas) {
      return;
    }
    global $wpdb;
    $day = $day ?? current_time('Y-m-d');
    $cols = array_keys($deltas);
    $placeholders = array_map(fn($c) => in_array($c, self::MONEY_COLUMNS, true) ? '%f' : '%d', $cols);
    $sets = implode(', ', array_map(fn($c) => "{$c} = {$c} + VALUES({$c})", $cols));
    $colList = implode(', ', $cols);
    $valList = implode(', ', $placeholders);
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $colList/$sets only contain names from the DAILY_COLUMNS whitelist, $valList only %d/%f placeholders
    $wpdb->query($wpdb->prepare("INSERT INTO %i (day, {$colList}, updated_at) VALUES (%s, {$valList}, %s) ON DUPLICATE KEY UPDATE {$sets}, updated_at = VALUES(updated_at)", DailyStats::t(), $day, ...array_values($deltas), ...[current_time('mysql')]));
  }

  /** Per-campaign counter, keyed on (network, network_campaign_id, day). */
  public static function incrementCampaign(string $network, string $type, int $campaignId, ?string $campaignName, array $deltas, ?string $day = null): void
  {
    $deltas = array_intersect_key($deltas, array_flip(self::CAMPAIGN_COLUMNS));
    if (!$deltas || $campaignId <= 0) {
      return;
    }
    global $wpdb;
    $day = $day ?? current_time('Y-m-d');
    $cols = array_keys($deltas);
    $placeholders = array_map(fn($c) => in_array($c, self::MONEY_COLUMNS, true) ? '%f' : '%d', $cols);
    $sets = implode(', ', array_map(fn($c) => "{$c} = {$c} + VALUES({$c})", $cols));
    $colList = implode(', ', $cols);
    $valList = implode(', ', $placeholders);
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $colList/$sets only contain names from the CAMPAIGN_COLUMNS whitelist, $valList only %d/%f placeholders
    $wpdb->query($wpdb->prepare("INSERT INTO %i (network, campaign_type, network_campaign_id, campaign_name, day, {$colList}, updated_at) VALUES (%s, %s, %d, NULLIF(%s,''), %s, {$valList}, %s) ON DUPLICATE KEY UPDATE {$sets}, campaign_name = COALESCE(campaign_name, VALUES(campaign_name)), updated_at = VALUES(updated_at)", CampaignDailyStats::t(), $network, $type, $campaignId, $campaignName ? mb_substr($campaignName, 0, 255) : null, $day, ...array_values($deltas), ...[current_time('mysql')]));
  }

  /** Sum one metric over an inclusive day range. */
  public static function sum(string $metric, string $from, string $to): float
  {
    if (!in_array($metric, self::DAILY_COLUMNS, true)) {
      return 0;
    }
    global $wpdb;
    return (float) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(%i),0) FROM %i WHERE day BETWEEN %s AND %s', $metric, DailyStats::t(), $from, $to));
  }

  /** Zero-filled daily series for a metric. */
  public static function series(string $metric, string $from, string $to): array
  {
    global $wpdb;
    if (!in_array($metric, self::DAILY_COLUMNS, true)) {
      return [];
    }
    $rows = $wpdb->get_results($wpdb->prepare('SELECT day, %i AS v FROM %i WHERE day BETWEEN %s AND %s', $metric, DailyStats::t(), $from, $to), OBJECT_K) ?: [];
    return self::zeroFill(array_map(fn($r) => (float) $r->v, $rows), $from, $to);
  }

  public static function zeroFill(array $byDay, string $from, string $to): array
  {
    $out = [];
    for ($ts = strtotime($from); $ts <= strtotime($to); $ts += DAY_IN_SECONDS) {
      $d = gmdate('Y-m-d', $ts);
      $out[] = ['day' => $d, 'value' => (float) ($byDay[$d] ?? 0)];
    }
    return $out;
  }

  /**
   * Period windows (§14.5): [from, to, prevFrom, prevTo] for today | yesterday | 7d | 30d.
   */
  public static function periodWindows(string $period, string $today): array
  {
    $d = fn(int $offset) => gmdate('Y-m-d', strtotime($today) - $offset * DAY_IN_SECONDS);
    return match ($period) {
      'yesterday' => [$d(1), $d(1), $d(2), $d(2)],
      '7d' => [$d(6), $d(0), $d(13), $d(7)],
      '30d' => [$d(29), $d(0), $d(59), $d(30)],
      default => [$d(0), $d(0), $d(1), $d(1)],
    };
  }

  /** Comparison rule (§14.5): delta % to 1 decimal, direction more|less|same. */
  public static function compare(float $count, float $previous): array
  {
    if ($previous == 0.0) {
      if ($count == 0.0) {
        return ['delta_pct' => 0.0, 'direction' => 'same'];
      }
      return ['delta_pct' => null, 'direction' => 'more'];
    }
    $delta = ($count - $previous) / $previous * 100;
    if (abs($delta) < 0.05) {
      return ['delta_pct' => 0.0, 'direction' => 'same'];
    }
    return ['delta_pct' => round($delta, 1), 'direction' => $delta > 0 ? 'more' : 'less'];
  }

  /** One dashboard card: {count, previous_count, delta_pct, direction, series}. */
  public static function periodCard(string $metric, string $period): array
  {
    [$from, $to, $pFrom, $pTo] = self::periodWindows($period, current_time('Y-m-d'));
    $count = self::sum($metric, $from, $to);
    $prev = self::sum($metric, $pFrom, $pTo);
    return [
      'metric' => $metric,
      'period' => $period,
      'count' => in_array($metric, self::MONEY_COLUMNS, true) ? round($count, 2) : (int) $count,
      'previous_count' => in_array($metric, self::MONEY_COLUMNS, true) ? round($prev, 2) : (int) $prev,
      'series' => array_map(fn($p) => $p['value'], self::series($metric, $from, $to)),
    ] + self::compare($count, $prev);
  }
}
