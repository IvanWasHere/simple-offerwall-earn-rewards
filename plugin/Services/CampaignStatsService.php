<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\CampaignDailyStats;
use SimpleOfferwall\Models\DailyStats;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; analytics and reconciliation need live, uncached figures

/**
 * Campaign analytics (§14.7) + reconciliation (§5.15.6).
 */
class CampaignStatsService
{
  /**
   * High / Medium / Low tertile indicator (§14.7).
   * @param float[] $history trailing daily values (excluding the day being classified)
   * @return array{indicator: ?string, p33: ?float, p66: ?float}
   */
  public static function indicator(float $value, array $history, int $minDays = 10): array
  {
    $history = array_values(array_map('floatval', $history));
    if (count($history) < $minDays || !array_filter($history, fn($v) => $v != 0.0)) {
      return ['indicator' => null, 'p33' => null, 'p66' => null];
    }
    sort($history);
    $p33 = self::percentile($history, 33.333);
    $p66 = self::percentile($history, 66.666);
    $indicator = $value >= $p66 ? 'high' : ($value >= $p33 ? 'medium' : 'low');
    return ['indicator' => $indicator, 'p33' => round($p33, 4), 'p66' => round($p66, 4)];
  }

  /** Linear-interpolated percentile of a sorted array. */
  public static function percentile(array $sorted, float $p): float
  {
    $n = count($sorted);
    if ($n === 0) {
      return 0.0;
    }
    $rank = ($p / 100) * ($n - 1);
    $lo = (int) floor($rank);
    $hi = (int) ceil($rank);
    return $sorted[$lo] + ($sorted[$hi] - $sorted[$lo]) * ($rank - $lo);
  }

  public static function rangeStart(string $range): string
  {
    $days = max(1, (int) $range);
    return gmdate('Y-m-d', strtotime(current_time('Y-m-d')) - ($days - 1) * DAY_IN_SECONDS);
  }

  /** Campaign list (§14.7) — reads only wp_ow_earn_reward_campaign_daily_stats. */
  public static function listCampaigns(int $days, string $sort, string $search, int $page, int $perPage, int $window = 30): array
  {
    global $wpdb;
    $t = CampaignDailyStats::t();
    $from = self::rangeStart((string) $days);
    $sort = in_array($sort, ['clicks', 'conversions', 'chargebacks', 'reward_usd', 'payout_usd', 'margin'], true) ? $sort : 'payout_usd';
    $where = 'day >= %s';
    $args = [$from];
    if ($search !== '') {
      $where .= ' AND (campaign_name LIKE %s OR network_campaign_id = %d)';
      $args[] = '%' . $wpdb->esc_like($search) . '%';
      $args[] = (int) $search;
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is built from fixed SQL with %s/%d placeholders only (one $args value each)
    $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM (SELECT 1 FROM %i WHERE {$where} GROUP BY network, network_campaign_id) x", $t, ...$args));
    $order = $sort === 'margin' ? '(SUM(payout_usd) - SUM(reward_usd))' : "SUM({$sort})";
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is built from fixed SQL with %s/%d placeholders only; $order is built from the $sort whitelist above
    $rows = $wpdb->get_results($wpdb->prepare(
      "SELECT network, campaign_type, network_campaign_id, MAX(campaign_name) AS campaign_name,
              SUM(clicks) clicks, SUM(conversions) conversions, SUM(chargebacks) chargebacks,
              SUM(reward_usd) reward_usd, SUM(payout_usd) payout_usd
         FROM %i WHERE {$where}
        GROUP BY network, campaign_type, network_campaign_id
        ORDER BY {$order} DESC LIMIT %d OFFSET %d",
      $t,
      ...array_merge($args, [$perPage, (max(1, $page) - 1) * $perPage])
    )) ?: [];
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
    $items = [];
    foreach ($rows as $r) {
      $payout = (float) $r->payout_usd;
      $reward = (float) $r->reward_usd;
      $series = self::dailyRows($r->network, (int) $r->network_campaign_id, $window + 1);
      $today = end($series) ?: null;
      $indicators = [];
      foreach (['clicks', 'reward_usd', 'payout_usd'] as $m) {
        $hist = array_map(fn($d) => $d[$m], array_slice($series, 0, -1));
        $indicators[$m] = self::indicator($today ? (float) $today[$m] : 0.0, $hist)['indicator'];
      }
      $items[] = [
        'network' => $r->network,
        'campaign_type' => $r->campaign_type,
        'campaign_id' => (int) $r->network_campaign_id,
        'campaign_name' => $r->campaign_name,
        'clicks' => (int) $r->clicks,
        'conversions' => (int) $r->conversions,
        'chargebacks' => (int) $r->chargebacks,
        'reward_usd' => round($reward, 4),
        'payout_usd' => round($payout, 4),
        'margin_usd' => round($payout - $reward, 4),
        'margin_pct' => $payout > 0 ? round(($payout - $reward) / $payout * 100, 1) : null,
        'indicators' => $indicators,
      ];
    }
    return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage];
  }

  /** Zero-filled per-day rows for one campaign, oldest first, ending today. */
  public static function dailyRows(string $network, int $campaignId, int $days): array
  {
    global $wpdb;
    $from = self::rangeStart((string) $days);
    $rows = $wpdb->get_results($wpdb->prepare(
      'SELECT day, clicks, conversions, chargebacks, reward_usd, payout_usd FROM %i WHERE network = %s AND network_campaign_id = %d AND day >= %s',
      CampaignDailyStats::t(),
      $network,
      $campaignId,
      $from
    ), OBJECT_K) ?: [];
    $out = [];
    for ($ts = strtotime($from); $ts <= strtotime(current_time('Y-m-d')); $ts += DAY_IN_SECONDS) {
      $d = gmdate('Y-m-d', $ts);
      $r = $rows[$d] ?? null;
      $out[] = [
        'day' => $d,
        'clicks' => $r ? (int) $r->clicks : 0,
        'conversions' => $r ? (int) $r->conversions : 0,
        'chargebacks' => $r ? (int) $r->chargebacks : 0,
        'reward_usd' => $r ? round((float) $r->reward_usd, 4) : 0.0,
        'payout_usd' => $r ? round((float) $r->payout_usd, 4) : 0.0,
      ];
    }
    return $out;
  }

  /** Campaign detail (§14.7): daily datatable + sparkline series + per-day indicator for `metric`. */
  public static function campaignDetail(string $network, int $campaignId, int $days, string $metric, int $window): array
  {
    $metric = in_array($metric, ['clicks', 'reward_usd', 'payout_usd'], true) ? $metric : 'clicks';
    $all = self::dailyRows($network, $campaignId, $days + $window);
    $rows = [];
    $count = count($all);
    for ($i = max(0, $count - $days); $i < $count; $i++) {
      $hist = array_map(fn($d) => $d[$metric], array_slice($all, max(0, $i - $window), min($window, $i)));
      $rows[] = $all[$i] + self::indicator((float) $all[$i][$metric], $hist);
    }
    $sparks = [];
    foreach (['clicks', 'reward_usd', 'payout_usd'] as $m) {
      $sparks[$m] = array_map(fn($r) => $r[$m], $rows);
    }
    global $wpdb;
    $name = $wpdb->get_var($wpdb->prepare('SELECT MAX(campaign_name) FROM %i WHERE network = %s AND network_campaign_id = %d', CampaignDailyStats::t(), $network, $campaignId));
    return ['network' => $network, 'campaign_id' => $campaignId, 'campaign_name' => $name, 'metric' => $metric, 'window' => $window, 'rows' => $rows, 'sparklines' => $sparks];
  }

  /**
   * Recompute one day's rows from the raw tables and self-heal drift (§5.15.6).
   * Returns the list of corrected [table, key, column, from, to] differences.
   */
  public static function reconcileDay(string $day): array
  {
    global $wpdb;
    $start = $day . ' 00:00:00';
    $end = $day . ' 23:59:59';
    $diffs = [];

    $truth = [
      'signups' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE role = 'user' AND created_at BETWEEN %s AND %s", simpleofferwall_table('users'), $start, $end)),
      'conversions' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE type = 'credit' AND created_at BETWEEN %s AND %s", simpleofferwall_table('transactions'), $start, $end)),
      'chargebacks' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE type = 'chargeback' AND created_at BETWEEN %s AND %s", simpleofferwall_table('transactions'), $start, $end)),
      'payout_requests' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE requested_at BETWEEN %s AND %s', simpleofferwall_table('payouts'), $start, $end)),
    ];
    $current = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE day = %s', DailyStats::t(), $day), ARRAY_A) ?: [];
    $fix = [];
    foreach ($truth as $col => $val) {
      $have = (int) ($current[$col] ?? 0);
      if ($have !== $val) {
        $fix[$col] = $val - $have;
        $diffs[] = ['table' => 'daily_stats', 'key' => $day, 'column' => $col, 'from' => $have, 'to' => $val];
      }
    }
    if ($fix) {
      StatsService::incrementDaily($fix, $day);
    }

    // campaign conversions/chargebacks by (network, offer_id)
    $rows = $wpdb->get_results($wpdb->prepare(
      "SELECT network, offer_id, MAX(offer_name) name, SUM(type='credit') conv, SUM(type='chargeback') cb FROM %i
        WHERE type IN ('credit','chargeback') AND offer_id IS NOT NULL AND offer_id > 0 AND created_at BETWEEN %s AND %s GROUP BY network, offer_id",
      simpleofferwall_table('transactions'),
      $start,
      $end
    )) ?: [];
    foreach ($rows as $r) {
      $cur = $wpdb->get_row($wpdb->prepare('SELECT conversions, chargebacks, campaign_type FROM %i WHERE network = %s AND network_campaign_id = %d AND day = %s', CampaignDailyStats::t(), $r->network, $r->offer_id, $day));
      $dc = (int) $r->conv - (int) ($cur->conversions ?? 0);
      $db = (int) $r->cb - (int) ($cur->chargebacks ?? 0);
      if ($dc || $db) {
        StatsService::incrementCampaign($r->network, $cur->campaign_type ?? 'offer', (int) $r->offer_id, $r->name, array_filter(['conversions' => $dc, 'chargebacks' => $db]), $day);
        $diffs[] = ['table' => 'campaign_daily_stats', 'key' => "{$r->network}:{$r->offer_id}:{$day}", 'column' => 'conversions/chargebacks', 'from' => [(int) ($cur->conversions ?? 0), (int) ($cur->chargebacks ?? 0)], 'to' => [(int) $r->conv, (int) $r->cb]];
      }
    }

    if ($diffs) {
      AuditService::log('stats_reconciled', 'daily_stats', null, ['day' => $day, 'diffs' => $diffs], 'system', null);
      \SimpleOfferwall\Support\Log::warning("stats reconciled for {$day}", ['diffs' => $diffs]);
    }
    return $diffs;
  }
}
