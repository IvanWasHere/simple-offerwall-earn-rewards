<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\OfferImpressions;
use SimpleOfferwall\Models\Offers;
use SimpleOfferwall\Models\Providers;
use SimpleOfferwall\Models\SupportTickets;
use SimpleOfferwall\Models\TaskPayouts;
use SimpleOfferwall\Models\Transactions;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Support\AdminGate;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\Mailer;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; money moves here, so every read and state change must be live

/**
 * Payouts of single offer tasks: users request them in a ticket, admins pay any number of them at once.
 * Every task is paid at most once per user (unique active_key), as its own ledger transaction.
 */
class TaskPayoutService
{
  /** Ticket category of a task payout request; set by the server only. */
  public const CATEGORY = 'task_payout';

  private static function activeKey(int $userId, string $network, int $campaign, string $taskKey): string
  {
    return sha1("{$userId}:{$network}:{$campaign}:{$taskKey}");
  }

  /**
   * Every task of an offer with its state for this user.
   * status: available | requested | paid | rejected | credited / credit_pending (the network already sent the reward)
   */
  public static function forUser(int $userId, string $network, int $campaign, ?object $offer = null): array
  {
    global $wpdb;
    $offer ??= Offers::findOneBy(['network' => $network, 'network_offer_id' => $campaign]);
    // offerwall_api payouts can differ per user
    $offer = $offer ? (object) UserOfferService::overlay((array) $offer, UserOfferService::find($userId, $network, $campaign)) : null;
    $tasks = $offer ? OfferTasks::list($offer, Providers::findByCode($network), (float) Settings::get('reward_share_pct', 70)) : [];
    $rows = TaskPayouts::findAllBy(['user_id' => $userId, 'network' => $network, 'network_offer_id' => $campaign], 'id ASC');
    $byKey = [];
    foreach ($rows as $r) {
      // the newest row wins, but a rejected one never hides an open request or a payout
      if (!isset($byKey[$r->task_key]) || $r->status !== 'rejected' || $byKey[$r->task_key]->status === 'rejected') {
        $byKey[$r->task_key] = $r;
      }
    }
    // tasks the network has since removed (or the whole offer): keep the ones with a history
    foreach (array_diff_key($byKey, array_flip(array_column($tasks, 'key'))) as $key => $r) {
      $tasks[] = ['key' => (string) $key, 'name' => $r->task_name, 'reward_usd' => $r->requested_usd !== null ? (float) $r->requested_usd : null, 'network_reward' => null, 'ids' => []];
    }
    $credits = $wpdb->get_results($wpdb->prepare(
      "SELECT id, status, raw_payload FROM %i WHERE user_id = %d AND network = %s AND offer_id = %d AND type = 'credit' AND status IN ('confirmed','pending','held') ORDER BY id DESC LIMIT 500",
      Transactions::t(),
      $userId,
      $network,
      $campaign
    )) ?: [];
    $credits = array_map([Transactions::class, 'hydrate'], $credits);

    $items = [];
    foreach ($tasks as $t) {
      $row = $byKey[$t['key']] ?? null;
      $status = $row->status ?? 'available';
      $txId = $row->transaction_id ?? null;
      if ($status !== 'paid') {
        foreach ($credits as $c) {
          // with a single task every credit of the offer is for that task
          if (count($tasks) === 1 || OfferTasks::isNamedIn($t, $c->raw_payload)) {
            $credit = $c->status === 'confirmed' ? 'credited' : 'credit_pending';
            $txId = (int) $c->id;
            break;
          }
        }
      }
      $items[] = [
        'key' => $t['key'],
        'name' => $t['name'],
        'reward_usd' => $t['reward_usd'],
        'network_reward' => $t['network_reward'],
        'status' => $status,
        // reported next to the status: a requested task can also have been credited in the meantime
        'network_credit' => $credit ?? null,
        'ticket_id' => $row && $row->ticket_id ? (int) $row->ticket_id : null,
        'transaction_id' => $txId ? (int) $txId : null,
        'paid_usd' => $row && $row->paid_usd !== null ? (float) $row->paid_usd : null,
        'resolved_at' => $row->resolved_at ?? null,
      ];
      unset($credit);
    }
    return [
      'network' => $network,
      'network_offer_id' => $campaign,
      'offer_name' => (string) ($offer->name ?? ($rows ? end($rows)->offer_name : '')),
      'tasks' => $items,
    ];
  }

  /** GET /me/tasks/{id}: what the user may ask for. Publisher-side details stay on the server. */
  public static function forPortal(object $user, int $offerId): array
  {
    $offer = self::openedOffer($user, $offerId);
    $res = self::forUser((int) $user->id, $offer->network, (int) $offer->network_offer_id, $offer);
    return [
      'offer_id' => (int) $offer->id,
      'offer_name' => $res['offer_name'],
      'tasks' => array_map(fn($t) => [
        'key' => $t['key'],
        'name' => $t['name'],
        'coins' => $t['reward_usd'] !== null ? CoinLedger::toCoins($t['reward_usd']) : null,
        'network_reward' => $t['network_reward'],
        'status' => $t['status'] !== 'paid' && $t['network_credit'] ? $t['network_credit'] : $t['status'],
        'requestable' => self::requestable($t),
      ], $res['tasks']),
    ];
  }

  private static function requestable(array $t): bool
  {
    return in_array($t['status'], ['available', 'rejected'], true) && !$t['network_credit'] && $t['reward_usd'] !== 0.0;
  }

  private static function openedOffer(object $user, int $offerId): object
  {
    $offer = Offers::findById($offerId);
    if (!$offer || !OfferImpressions::countBy(['user_id' => (int) $user->id, 'offer_id' => $offerId, 'event' => 'clicked'])) {
      throw new ApiException('ow_earn_reward_not_found', esc_html__('You have not started this offer.', 'simple-offerwall-earn-rewards'), 404);
    }
    return $offer;
  }

  /**
   * Check the tasks of a new ticket.
   * @return array{offer: object, tasks: array, amount: ?float}
   */
  public static function validateRequest(object $user, int $offerId, array $keys): array
  {
    $offer = self::openedOffer($user, $offerId);
    $keys = array_unique(array_map('strval', array_filter($keys, 'is_scalar')));
    if (!$keys) {
      throw new ApiException('ow_earn_reward_no_tasks', esc_html__('Please select at least one task.', 'simple-offerwall-earn-rewards'), 422);
    }
    $byKey = array_column(self::forUser((int) $user->id, $offer->network, (int) $offer->network_offer_id, $offer)['tasks'], null, 'key');
    $tasks = [];
    foreach ($keys as $key) {
      if (!isset($byKey[$key])) {
        throw new ApiException('ow_earn_reward_invalid_task', esc_html__('This task is no longer part of the offer. Please reload the page.', 'simple-offerwall-earn-rewards'), 422);
      }
      if (!self::requestable($byKey[$key])) {
        /* translators: %s: task name */
        throw new ApiException('ow_earn_reward_task_not_requestable', sprintf(esc_html__('"%s" was already requested or rewarded.', 'simple-offerwall-earn-rewards'), esc_html($byKey[$key]['name'])), 409);
      }
      $tasks[] = $byKey[$key];
    }
    $known = array_filter(array_column($tasks, 'reward_usd'), fn($v) => $v !== null);
    return ['offer' => $offer, 'tasks' => $tasks, 'amount' => $known ? round(array_sum($known), 4) : null];
  }

  /** Attach the validated tasks to a new ticket. Call inside transaction(). */
  public static function addToTicket(int $userId, int $ticketId, object $offer, array $tasks): void
  {
    foreach ($tasks as $t) {
      self::insert($userId, $ticketId, $offer->network, (int) $offer->network_offer_id, (string) $offer->name, $t, ['status' => 'requested']);
    }
  }

  private static function insert(int $userId, ?int $ticketId, string $network, int $campaign, string $offerName, array $task, array $set): int
  {
    $now = current_time('mysql');
    $key = self::activeKey($userId, $network, $campaign, $task['key']);
    try {
      return TaskPayouts::insertRow($set + [
        'user_id' => $userId,
        'ticket_id' => $ticketId,
        'network' => $network,
        'network_offer_id' => $campaign,
        'offer_name' => mb_substr($offerName, 0, 255),
        'task_key' => $task['key'],
        'task_name' => mb_substr($task['name'], 0, 255),
        'active_key' => $key,
        'requested_usd' => $task['reward_usd'],
        'created_at' => $now,
        'updated_at' => $now,
      ]);
    } catch (\RuntimeException $e) {
      if (!TaskPayouts::findOneBy(['active_key' => $key])) {
        throw $e;
      }
      /* translators: %s: task name */
      throw new ApiException('ow_earn_reward_task_not_requestable', sprintf(esc_html__('"%s" was already requested or rewarded.', 'simple-offerwall-earn-rewards'), esc_html($task['name'])), 409);
    }
  }

  /** All or nothing: a failure in $fn undoes every write it made. */
  public static function transaction(callable $fn)
  {
    global $wpdb;
    $wpdb->query('START TRANSACTION');
    try {
      $result = $fn();
      if ($wpdb->query('COMMIT') === false) {
        throw new \RuntimeException('COMMIT failed');
      }
      return $result;
    } catch (\Throwable $e) {
      $wpdb->query('ROLLBACK');
      throw $e;
    }
  }

  public static function forTicket(int $ticketId): array
  {
    return array_map(fn($r) => [
      'key' => $r->task_key,
      'name' => $r->task_name,
      'status' => $r->status,
      'reward_usd' => $r->paid_usd !== null ? (float) $r->paid_usd : ($r->requested_usd !== null ? (float) $r->requested_usd : null),
    ], TaskPayouts::findAllBy(['ticket_id' => $ticketId], 'id ASC'));
  }

  /** Reject the open requests of a ticket; the user may ask for these tasks again. */
  public static function rejectOpen(int $ticketId): int
  {
    global $wpdb;
    $now = current_time('mysql');
    return (int) $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'rejected', active_key = NULL, resolved_by = %d, resolved_at = %s, updated_at = %s WHERE ticket_id = %d AND status = 'requested'", TaskPayouts::t(), AdminGate::actorId() ?: 0, $now, $now, $ticketId));
  }

  public static function paidForTicket(int $ticketId): float
  {
    global $wpdb;
    return (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(paid_usd), 0) FROM %i WHERE ticket_id = %d AND status = 'paid'", TaskPayouts::t(), $ticketId));
  }

  /**
   * Admin: pay one or more tasks of an offer, requested by the user or not.
   *
   * A ticket is resolved once none of its tasks is waiting. $finish rejects the tasks of $ticketId that were
   * not selected, so that ticket is always resolved.
   *
   * @param array<int, array{key?: string, amount_usd?: float}> $items
   */
  public static function pay(int $userId, string $network, int $campaign, array $items, ?int $ticketId = null, bool $finish = false, string $response = ''): array
  {
    $user = Users::findById($userId) ?? throw new ApiException('ow_earn_reward_not_found', 'User not found', 404);
    $response = trim(sanitize_textarea_field($response));
    if ($ticketId) {
      $ticket = SupportTickets::findById($ticketId);
      if (!$ticket || (int) $ticket->user_id !== $userId || $ticket->network !== $network || (int) $ticket->network_campaign_id !== $campaign) {
        throw new ApiException('ow_earn_reward_not_found', 'This ticket is not about this offer.', 404);
      }
      if (!in_array($ticket->status, ['open', 'in_review'], true)) {
        throw new ApiException('ow_earn_reward_invalid_state', 'Ticket was already resolved.', 409);
      }
    }
    $list = self::forUser($userId, $network, $campaign);
    $byKey = array_column($list['tasks'], null, 'key');
    $selected = [];
    foreach ($items as $item) {
      $key = is_array($item) && is_scalar($item['key'] ?? null) ? (string) $item['key'] : '';
      $task = $byKey[$key] ?? throw new ApiException('ow_earn_reward_invalid_task', 'Unknown task. Reload the page and try again.', 422);
      $amount = is_numeric($item['amount_usd'] ?? null) ? round((float) $item['amount_usd'], 4) : 0.0;
      if ($amount <= 0 || !is_finite($amount)) {
        throw new ApiException('ow_earn_reward_invalid_amount', sprintf('Enter a positive amount for "%s".', esc_html($task['name'])), 422);
      }
      if ($task['status'] === 'paid' || isset($selected[$key])) {
        throw new ApiException('ow_earn_reward_task_already_paid', sprintf('"%s" was already paid.', esc_html($task['name'])), 409);
      }
      $selected[$key] = ['amount' => $amount] + $task;
    }
    if (!$selected) {
      throw new ApiException('ow_earn_reward_no_tasks', 'Select at least one task.', 422);
    }

    [$total, $declined] = self::transaction(function () use ($userId, $network, $campaign, $list, $selected, $ticketId, $finish, $response) {
      $perTicket = $ticketId ? [$ticketId => 0.0] : [];
      foreach ($selected as $t) {
        $paidTicket = self::payOne($userId, $network, $campaign, $list['offer_name'], $t, $ticketId);
        if ($paidTicket) {
          $perTicket[$paidTicket] = ($perTicket[$paidTicket] ?? 0) + $t['amount'];
        }
      }
      $declined = $ticketId && $finish ? array_map(fn($r) => $r->task_name, TaskPayouts::findAllBy(['ticket_id' => $ticketId, 'status' => 'requested'], 'id ASC')) : [];
      if ($declined) {
        self::rejectOpen($ticketId);
      }
      foreach ($perTicket as $id => $amount) {
        self::settleTicket((int) $id, $amount, $response !== '' ? $response : self::summary($selected, $declined));
      }
      $total = round(array_sum(array_column($selected, 'amount')), 4);
      AuditService::log('task_payouts', 'user', $userId, ['network' => $network, 'campaign' => $campaign, 'ticket_id' => $ticketId, 'total_usd' => $total, 'tasks' => array_map(fn($t) => ['name' => $t['name'], 'amount_usd' => $t['amount']], array_values($selected))]);
      FraudService::logEvent('manual_credit', $userId, ['amount_usd' => $total, 'reason' => 'Task payouts: ' . $list['offer_name']], 'info');
      return [$total, $declined];
    });

    $body = self::summary($selected, $declined) . ($response !== '' ? "\n\n" . $response : '');
    /* translators: %s: offer name */
    Mailer::queue($user->email, sprintf(__('Your task reward for %s', 'simple-offerwall-earn-rewards'), $list['offer_name']), $body);
    return ['paid' => count($selected), 'total_usd' => $total, 'declined' => count($declined)] + self::forUser($userId, $network, $campaign);
  }

  /** Mark one task paid and credit it. Returns the ticket the task belongs to. */
  private static function payOne(int $userId, string $network, int $campaign, string $offerName, array $t, ?int $ticketId): ?int
  {
    global $wpdb;
    $now = current_time('mysql');
    $paid = ['status' => 'paid', 'paid_usd' => $t['amount'], 'resolved_by' => AdminGate::actorId() ?: 0, 'resolved_at' => $now];
    $key = self::activeKey($userId, $network, $campaign, $t['key']);
    // an open request is claimed atomically; without one the unique key stops a second payout
    $claimed = (int) $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'paid', paid_usd = %f, resolved_by = %d, resolved_at = %s, updated_at = %s WHERE active_key = %s AND status = 'requested'", TaskPayouts::t(), $paid['paid_usd'], $paid['resolved_by'], $now, $now, $key));
    if ($claimed !== 1) {
      self::insert($userId, $ticketId, $network, $campaign, $offerName, $t, $paid);
    }
    $row = TaskPayouts::findOneBy(['active_key' => $key]);
    $txId = CoinLedger::credit($userId, $t['amount'], 'adjustment', 'admin', 'task-' . $key, $t['name'] . ' (' . $offerName . ')', [
      'source' => self::CATEGORY,
      'admin_id' => AdminGate::actorId(),
      'network' => $network,
      'campaign' => $campaign,
      'task' => $t['name'],
      'ticket_id' => $row->ticket_id,
    ]);
    if (!$txId) {
      throw new ApiException('ow_earn_reward_task_already_paid', sprintf('"%s" could not be credited.', esc_html($t['name'])), 409);
    }
    TaskPayouts::updateRow((int) $row->id, ['transaction_id' => $txId]);
    StatsService::incrementDaily(['manual_credits' => 1]);
    return $row->ticket_id ? (int) $row->ticket_id : null;
  }

  private static function settleTicket(int $ticketId, float $paidNow, string $response): void
  {
    $granted = self::paidForTicket($ticketId);
    $set = ['granted_reward_usd' => $granted > 0 ? (string) round($granted, 4) : null];
    if (TaskPayouts::countBy(['ticket_id' => $ticketId, 'status' => 'requested']) > 0) {
      $set += ['status' => 'in_review'];
    } else {
      $set += ['status' => $granted > 0 ? 'resolved_granted' : 'resolved_rejected', 'admin_response' => $response, 'resolved_at' => current_time('mysql'), 'resolved_by' => (string) (AdminGate::actorId() ?: 0)];
      StatsService::incrementDaily(['tickets_resolved' => 1]);
    }
    TicketService::claim($ticketId, ['open', 'in_review'], $set);
    if ($paidNow > 0) {
      StatsService::incrementDaily(['tickets_granted_usd' => $paidNow]);
    }
  }

  private static function summary(array $selected, array $declined): string
  {
    $lines = array_map(fn($t) => sprintf('- %s: %s %s', $t['name'], number_format(CoinLedger::toCoins($t['amount'])), Settings::get('currency_name_plural')), array_values($selected));
    return __('We credited these tasks to your balance:', 'simple-offerwall-earn-rewards') . "\n" . implode("\n", $lines)
      . ($declined ? "\n\n" . __('We could not approve:', 'simple-offerwall-earn-rewards') . "\n- " . implode("\n- ", $declined) : '');
  }
}
