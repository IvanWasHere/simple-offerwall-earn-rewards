<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Models\SupportTickets;
use SimpleOfferwall\Models\Transactions;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Services\StatsService;
use SimpleOfferwall\Services\TaskPayoutService;
use SimpleOfferwall\Services\TicketService;
use SimpleOfferwall\Support\ApiException;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; admin ticket queue must show live data

/** Ticket queue + detail + actions (§14.8). */
class TicketsController extends BaseController
{
  public function index()
  {
    return $this->run(function () {
      global $wpdb;
      [$page, $per] = $this->page();
      $t = SupportTickets::t();
      $statuses = array_filter(array_map('sanitize_key', explode(',', (string) $this->param('status', 'open,in_review'))));
      $where = '1=1';
      $args = [];
      if ($statuses && !in_array('all', $statuses, true)) {
        $where .= ' AND tk.status IN (' . implode(',', array_fill(0, count($statuses), '%s')) . ')';
        $args = array_merge($args, $statuses);
      }
      if ($uid = $this->int('user_id')) {
        $where .= ' AND tk.user_id = %d';
        $args[] = $uid;
      }
      $order = match ((string) $this->param('sort', 'age')) {
        'amount' => 'tk.amount_claimed_usd DESC',
        'newest' => 'tk.id DESC',
        default => 'tk.created_at ASC',
      };
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is built from fixed SQL with %s/%d placeholders only; $args holds exactly one value per placeholder
      $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i tk WHERE {$where}", $t, ...$args));
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is built from fixed SQL with %s/%d placeholders only (one $args value each); $order comes from a fixed match() whitelist
      $rows = $wpdb->get_results($wpdb->prepare("SELECT tk.*, u.email FROM %i tk LEFT JOIN %i u ON u.id = tk.user_id WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d", $t, Users::t(), ...array_merge($args, [$per, ($page - 1) * $per]))) ?: [];
      $items = array_map(fn($r) => TicketService::toPublic($r) + ['user_id' => (int) $r->user_id, 'email' => $r->email, 'age_hours' => (int) floor((current_time('timestamp') - strtotime($r->created_at)) / 3600)], $rows);
      $today = current_time('Y-m-d');
      return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => $per,
        'counters' => [
          'open' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status = 'open'", $t)),
          'in_review' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status = 'in_review'", $t)),
          'resolved_today' => (int) StatsService::sum('tickets_resolved', $today, $today),
        ],
      ];
    });
  }

  public function show()
  {
    return $this->run(function () {
      global $wpdb;
      $t = SupportTickets::findById($this->int('id')) ?? throw new ApiException('ow_earn_reward_not_found', esc_html__('Ticket not found', 'simple-offerwall-earn-rewards'), 404);
      $user = Users::findById((int) $t->user_id);
      $tx = $t->transaction_id ? Transactions::findById((int) $t->transaction_id) : null;
      $evidence = [];
      if ($t->network_campaign_id) {
        $evidence = $wpdb->get_results($wpdb->prepare(
          "SELECT 'offer' kind, i.event, i.created_at, i.device_id, i.ip FROM %i i JOIN %i o ON o.id = i.offer_id
            WHERE i.user_id = %d AND o.network_offer_id = %d AND i.event <> 'shown'
           UNION ALL
           SELECT 'survey', 'opened', f.created_at, f.device_id, f.ip FROM %i f WHERE f.user_id = %d AND f.event_type = 'survey_opened' AND CAST(JSON_EXTRACT(f.detail, '$.survey_id') AS UNSIGNED) = %d
           ORDER BY created_at DESC LIMIT 100",
          simpleofferwall_table('offer_impressions'),
          simpleofferwall_table('offers'),
          $t->user_id,
          $t->network_campaign_id,
          simpleofferwall_table('fraud_events'),
          $t->user_id,
          $t->network_campaign_id
        )) ?: [];
      }
      $since30 = simpleofferwall_now('-30 days');
      $snapshot = $user ? [
        'user_id' => (int) $user->id,
        'email' => $user->email,
        'status' => $user->status,
        'balance' => (float) $user->balance,
        'lifetime_earned' => (float) $user->lifetime_earned,
        'created_at' => $user->created_at,
        'devices' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE user_id = %d', simpleofferwall_table('user_devices'), $user->id)),
        'distinct_ips' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(DISTINCT ip) FROM %i WHERE user_id = %d', simpleofferwall_table('user_devices'), $user->id)),
        'vpn_devices' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE user_id = %d AND ip_is_vpn = 1', simpleofferwall_table('user_devices'), $user->id)),
        'prior_tickets' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE user_id = %d AND id <> %d', SupportTickets::t(), $user->id, $t->id)),
        'prior_grants_30d' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id = %d AND status = 'resolved_granted' AND resolved_at >= %s", SupportTickets::t(), $user->id, $since30)),
        'prior_granted_usd' => (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(granted_reward_usd),0) FROM %i WHERE user_id = %d AND status = 'resolved_granted'", SupportTickets::t(), $user->id)),
        'fraud_events_30d' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id = %d AND severity <> 'info' AND created_at >= %s", simpleofferwall_table('fraud_events'), $user->id, $since30)),
      ] : null;
      if ($snapshot) {
        $snapshot['repeat_claimer_warning'] = $snapshot['prior_grants_30d'] >= 2;
      }
      // offer tickets: every task of the offer, to pay any of them
      $offerTasks = $user && $t->network && $t->network_campaign_id ? TaskPayoutService::forUser((int) $user->id, $t->network, (int) $t->network_campaign_id) : null;
      return [
        'task_payouts' => $offerTasks && $offerTasks['tasks'] ? $offerTasks : null,
        'requested_tasks' => TaskPayoutService::forTicket((int) $t->id),
        'ticket' => TicketService::toPublic($t) + ['user_id' => (int) $t->user_id, 'resolved_by' => $t->resolved_by ? (int) $t->resolved_by : null, 'granted_tx_id' => $t->granted_tx_id ? (int) $t->granted_tx_id : null],
        'transaction' => $tx ? array_merge((array) $tx, ['raw_payload' => is_array($tx->raw_payload) ? array_slice($tx->raw_payload, 0, 30, true) : $tx->raw_payload]) : null,
        'click_evidence' => $evidence,
        'user_snapshot' => $snapshot,
      ];
    });
  }

  public function review()
  {
    return $this->run(fn() => TicketService::toPublic(TicketService::startReview($this->int('id'))));
  }

  public function grant()
  {
    return $this->run(function () {
      $in = $this->body();
      return TicketService::toPublic(TicketService::resolveAsGranted($this->int('id'), (float) ($in['amount_usd'] ?? 0), (string) ($in['response'] ?? '')));
    });
  }

  public function reject()
  {
    return $this->run(fn() => TicketService::toPublic(TicketService::reject($this->int('id'), (string) ($this->body()['response'] ?? ''))));
  }

  public function close()
  {
    return $this->run(fn() => TicketService::toPublic(TicketService::close($this->int('id'), (string) ($this->body()['response'] ?? ''))));
  }
}
