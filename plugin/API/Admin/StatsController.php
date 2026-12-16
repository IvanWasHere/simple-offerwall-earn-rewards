<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Models\FraudEvents;
use SimpleOfferwall\Services\StatsService;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; admin dashboard shows live figures

class StatsController extends BaseController
{
  private function period(): string
  {
    $p = (string) $this->param('period', 'today');
    return in_array($p, ['today', 'yesterday', '7d', '30d'], true) ? $p : 'today';
  }

  /** §14.5 signup card: {count, previous_count, delta_pct, direction, series} */
  public function signups()
  {
    return $this->run(fn() => StatsService::periodCard('signups', $this->period()));
  }

  /** Generic card for conversions / payout volume / … */
  public function card()
  {
    return $this->run(function () {
      $metric = (string) $this->param('metric', 'signups');
      if (!in_array($metric, StatsService::DAILY_COLUMNS, true)) {
        $metric = 'signups';
      }
      return StatsService::periodCard($metric, $this->period());
    });
  }

  /**
   * Every daily counter for a range, zero-filled, plus range totals and the previous
   * equal-length period's totals (for the dashboard performance chart).
   */
  public function timeseries()
  {
    return $this->run(function () {
      global $wpdb;
      $days = in_array($this->int('days', 30), [7, 14, 30, 90, 180, 365], true) ? $this->int('days', 30) : 30;
      $today = current_time('Y-m-d');
      $to = $today;
      $from = gmdate('Y-m-d', strtotime($today) - ($days - 1) * DAY_IN_SECONDS);
      $pTo = gmdate('Y-m-d', strtotime($from) - DAY_IN_SECONDS);
      $pFrom = gmdate('Y-m-d', strtotime($pTo) - ($days - 1) * DAY_IN_SECONDS);
      $cols = StatsService::DAILY_COLUMNS;
      $t = simpleofferwall_table('daily_stats');
      $colList = implode(', ', $cols);
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $colList only holds the StatsService::DAILY_COLUMNS constant
      $rows = $wpdb->get_results($wpdb->prepare("SELECT day, {$colList} FROM %i WHERE day BETWEEN %s AND %s", $t, $from, $to), OBJECT_K) ?: [];
      $out = [];
      $totals = array_fill_keys($cols, 0.0);
      for ($ts = strtotime($from); $ts <= strtotime($to); $ts += DAY_IN_SECONDS) {
        $d = gmdate('Y-m-d', $ts);
        $row = ['day' => $d];
        foreach ($cols as $c) {
          $v = isset($rows[$d]) ? (float) $rows[$d]->$c : 0.0;
          $row[$c] = in_array($c, StatsService::MONEY_COLUMNS, true) ? round($v, 2) : (int) $v;
          $totals[$c] += $v;
        }
        $row['margin_usd'] = round($row['payout_usd'] - $row['reward_usd'], 2);
        $out[] = $row;
      }
      $sums = implode(', ', array_map(fn($c) => "COALESCE(SUM({$c}),0) AS {$c}", $cols));
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $sums is built only from the StatsService::DAILY_COLUMNS constant
      $prev = (array) $wpdb->get_row($wpdb->prepare("SELECT {$sums} FROM %i WHERE day BETWEEN %s AND %s", $t, $pFrom, $pTo));
      $fmt = function (array $a) use ($cols) {
        $r = [];
        foreach ($cols as $c) {
          $r[$c] = in_array($c, StatsService::MONEY_COLUMNS, true) ? round((float) ($a[$c] ?? 0), 2) : (int) ($a[$c] ?? 0);
        }
        $r['margin_usd'] = round($r['payout_usd'] - $r['reward_usd'], 2);
        return $r;
      };
      return ['from' => $from, 'to' => $to, 'previous_from' => $pFrom, 'previous_to' => $pTo, 'days' => $out, 'totals' => $fmt($totals), 'previous_totals' => $fmt($prev)];
    });
  }

  public function overview()
  {
    return $this->run(function () {
      global $wpdb;
      $u = simpleofferwall_table('users');
      $today = current_time('Y-m-d');
      $users = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) total, SUM(status='active') active, SUM(status='banned') banned FROM %i WHERE role = 'user'", $u));
      $pending = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) n, COALESCE(SUM(amount_usd),0) total FROM %i WHERE status IN ('requested','approved','processing')", simpleofferwall_table('payouts')));
      $held = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status = 'held'", simpleofferwall_table('transactions')));
      $openTickets = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status IN ('open','in_review')", simpleofferwall_table('support_tickets')));
      $criticalToday = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE severity IN ('warning','critical') AND created_at >= %s", FraudEvents::t(), $today . ' 00:00:00'));
      $reconciled = $wpdb->get_row($wpdb->prepare("SELECT detail, created_at FROM %i WHERE action = 'stats_reconciled' AND created_at >= %s ORDER BY id DESC LIMIT 1", simpleofferwall_table('audit_log'), simpleofferwall_now('-2 days')));
      return [
        'users' => ['total' => (int) $users->total, 'active' => (int) $users->active, 'banned' => (int) $users->banned],
        'conversions_today' => StatsService::periodCard('conversions', 'today'),
        'revenue_today' => StatsService::periodCard('payout_usd', 'today'),
        'earnings_today' => StatsService::periodCard('reward_usd', 'today'),
        'payouts_pending' => ['count' => (int) $pending->n, 'total_usd' => round((float) $pending->total, 2)],
        'held_transactions' => $held,
        'open_tickets' => $openTickets,
        'fraud_alerts_today' => $criticalToday,
        'reconciliation_note' => $reconciled ? ['at' => $reconciled->created_at, 'detail' => json_decode((string) $reconciled->detail, true)] : null,
        'series_30d' => [
          'signups' => StatsService::series('signups', gmdate('Y-m-d', strtotime($today) - 29 * DAY_IN_SECONDS), $today),
          'conversions' => StatsService::series('conversions', gmdate('Y-m-d', strtotime($today) - 29 * DAY_IN_SECONDS), $today),
          'payout_usd' => StatsService::series('payout_usd', gmdate('Y-m-d', strtotime($today) - 29 * DAY_IN_SECONDS), $today),
          'reward_usd' => StatsService::series('reward_usd', gmdate('Y-m-d', strtotime($today) - 29 * DAY_IN_SECONDS), $today),
        ],
      ];
    });
  }
}
