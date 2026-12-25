<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\SupportTickets;
use SimpleOfferwall\Models\Transactions;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\Mailer;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; ticket velocity counts and atomic state claims must be live

/** Support tickets (§5.16, §14.8). */
class TicketService
{
  public const CATEGORIES = ['missing_reward', 'payout', 'account', 'other'];

  public static function create(object $user, array $input): object
  {
    // a request to be paid for single tasks of an offer the user started
    $request = !empty($input['tasks']) ? TaskPayoutService::validateRequest($user, (int) ($input['offer_id'] ?? 0), (array) $input['tasks']) : null;
    $category = $request ? TaskPayoutService::CATEGORY : (in_array($input['category'] ?? '', self::CATEGORIES, true) ? $input['category'] : 'other');
    $subject = trim(sanitize_text_field((string) ($input['subject'] ?? '')));
    if ($request && $subject === '') {
      /* translators: %s: offer name */
      $subject = mb_substr(sprintf(__('Task payout: %s', 'simple-offerwall-earn-rewards'), $request['offer']->name), 0, 191);
    }
    $message = trim(sanitize_textarea_field((string) ($input['message'] ?? '')));
    if ($subject === '' || mb_strlen($subject) > 191) {
      throw new ApiException('ow_earn_reward_invalid_subject', esc_html__('Please enter a subject (max 191 characters).', 'simple-offerwall-earn-rewards'), 422);
    }
    if ((!$request && mb_strlen($message) < 10) || mb_strlen($message) > 5000) {
      throw new ApiException('ow_earn_reward_invalid_message', esc_html__('Please describe the problem (10–5000 characters).', 'simple-offerwall-earn-rewards'), 422);
    }
    $txId = !empty($input['transaction_id']) ? (int) $input['transaction_id'] : null;
    if ($txId) {
      $tx = Transactions::findById($txId);
      if (!$tx || (int) $tx->user_id !== (int) $user->id) {
        $txId = null;
      }
    }
    $network = !empty($input['network']) ? sanitize_key((string) $input['network']) : null;
    $campaign = !empty($input['network_campaign_id']) ? (int) $input['network_campaign_id'] : null;
    $claimed = isset($input['amount_claimed_usd']) && is_numeric($input['amount_claimed_usd']) ? max(0, round((float) $input['amount_claimed_usd'], 2)) : null;
    if ($request) {
      $network = $request['offer']->network;
      $campaign = (int) $request['offer']->network_offer_id;
      $claimed = $request['amount'];
    }

    global $wpdb;
    $hourLimit = (int) Settings::get('velocity.tickets_per_hour', 0);
    if ($hourLimit > 0) {
      $lastHour = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE user_id = %d AND created_at >= %s', SupportTickets::t(), $user->id, simpleofferwall_now('-1 hour')));
      if (FraudService::velocityExceeded('tickets_per_hour', $lastHour, $hourLimit, (int) $user->id)) {
        throw new ApiException('ow_earn_reward_velocity', esc_html__("You've reached the limit of support tickets for this hour. Please try again later.", 'simple-offerwall-earn-rewards'), 429);
      }
    }
    $since = simpleofferwall_now('-1 day');
    $today = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE user_id = %d AND created_at >= %s', SupportTickets::t(), $user->id, $since));
    if (FraudService::velocityExceeded('tickets_per_day', $today, (int) Settings::get('velocity.tickets_per_day', 3), (int) $user->id)) {
      throw new ApiException('ow_earn_reward_velocity', esc_html__("You've reached the limit of support tickets for today. Please try again tomorrow.", 'simple-offerwall-earn-rewards'), 429);
    }
    // task requests are limited per task instead: the tasks of one offer are completed on different days
    if ($campaign && !$request) {
      $same = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE user_id = %d AND network_campaign_id = %d AND created_at >= %s', SupportTickets::t(), $user->id, $campaign, $since));
      if (FraudService::velocityExceeded('tickets_per_campaign_day', $same, (int) Settings::get('velocity.tickets_per_campaign_day', 1), (int) $user->id, ['campaign' => $campaign])) {
        throw new ApiException('ow_earn_reward_velocity', esc_html__("You've already opened a ticket for this offer today.", 'simple-offerwall-earn-rewards'), 429);
      }
    }
    $now = current_time('mysql');
    $row = [
      'user_id' => (int) $user->id,
      'category' => $category,
      'subject' => $subject,
      'message' => $message,
      'status' => 'open',
      'transaction_id' => $txId,
      'network' => $network ? mb_substr($network, 0, 40) : null,
      'network_campaign_id' => $campaign,
      'amount_claimed_usd' => $claimed,
      'created_at' => $now,
      'updated_at' => $now,
    ];
    if ($request) {
      $id = TaskPayoutService::transaction(function () use ($row, $user, $request) {
        $id = SupportTickets::insertRow($row);
        TaskPayoutService::addToTicket((int) $user->id, $id, $request['offer'], $request['tasks']);
        return $id;
      });
      $message = trim("Tasks:\n- " . implode("\n- ", array_column($request['tasks'], 'name')) . "\n\n" . $message);
    } else {
      $id = SupportTickets::insertRow($row);
    }
    $decision = FraudService::evaluate('ticket', ['user' => FraudService::userContext($user), 'category' => $category, 'amount_claimed_usd' => (float) $claimed]);
    if ($decision->matches) {
      FraudService::logEvent('ticket_flagged', (int) $user->id, ['ticket_id' => $id, 'reason' => $decision->reason], 'info', $decision->ruleId);
    }
    StatsService::incrementDaily(['tickets_opened' => 1]);
    Mailer::queue(Mailer::adminEmail(), sprintf('[%s] New support ticket #%d: %s', get_bloginfo('name'), $id, $subject), sprintf("User: %s\nCategory: %s\n\n%s\n\n%s", $user->email, $category, $message, home_url(Settings::adminBase() . '/#/tickets/' . $id)));
    return SupportTickets::findById($id);
  }

  public static function toPublic(object $t): array
  {
    return [
      'id' => (int) $t->id,
      'category' => $t->category,
      'subject' => $t->subject,
      'message' => $t->message,
      'status' => $t->status,
      'transaction_id' => $t->transaction_id ? (int) $t->transaction_id : null,
      'network' => $t->network,
      'network_campaign_id' => $t->network_campaign_id ? (int) $t->network_campaign_id : null,
      'amount_claimed_usd' => $t->amount_claimed_usd !== null ? (float) $t->amount_claimed_usd : null,
      'admin_response' => $t->admin_response,
      'granted_reward_usd' => $t->granted_reward_usd !== null ? (float) $t->granted_reward_usd : null,
      'resolved_at' => $t->resolved_at,
      'created_at' => $t->created_at,
      'updated_at' => $t->updated_at,
    ];
  }

  private static function load(int $id, array $statuses): object
  {
    $t = SupportTickets::findById($id) ?? throw new ApiException('ow_earn_reward_not_found', esc_html__('Ticket not found', 'simple-offerwall-earn-rewards'), 404);
    if (!in_array($t->status, $statuses, true)) {
      /* translators: %s: current ticket status */
      throw new ApiException('ow_earn_reward_invalid_state', sprintf(esc_html__('Ticket is already %s.', 'simple-offerwall-earn-rewards'), esc_html($t->status)), 409);
    }
    return $t;
  }

  /** Atomically move a ticket between states (prevents double resolution). */
  public static function claim(int $id, array $from, array $set): void
  {
    global $wpdb;
    $set['updated_at'] = current_time('mysql');
    $cols = [];
    $args = [];
    foreach ($set as $k => $v) {
      $cols[] = $v === null ? '%i = NULL' : '%i = %s';
      $args[] = $k;
      if ($v !== null) {
        $args[] = $v;
      }
    }
    $in = implode(',', array_fill(0, count($from), '%s'));
    $args = array_merge($args, [$id], $from);
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $cols holds only '%i = %s' / '%i = NULL' and $in only '%s' placeholders
    $n = $wpdb->query($wpdb->prepare('UPDATE %i SET ' . implode(', ', $cols) . " WHERE id = %d AND status IN ({$in})", SupportTickets::t(), ...$args));
    if ((int) $n !== 1) {
      throw new ApiException('ow_earn_reward_invalid_state', esc_html__('Ticket was already resolved.', 'simple-offerwall-earn-rewards'), 409);
    }
  }

  public static function startReview(int $id): object
  {
    self::load($id, ['open']);
    self::claim($id, ['open'], ['status' => 'in_review']);
    AuditService::log('ticket_review', 'ticket', $id);
    return SupportTickets::findById($id);
  }

  public static function resolveAsGranted(int $id, float $amount, string $response): object
  {
    $t = self::load($id, ['open', 'in_review']);
    if (trim($response) === '') {
      throw new ApiException('ow_earn_reward_response_required', 'A response to the user is required.', 422);
    }
    if ($amount <= 0) {
      throw new ApiException('ow_earn_reward_invalid_amount', 'Amount must be positive.', 422);
    }
    if (TaskPayoutService::forTicket($id)) {
      // a lump sum would leave the tasks unpaid, so they could be requested and paid again
      throw new ApiException('ow_earn_reward_use_task_payouts', 'This ticket is about single tasks: pay the tasks instead.', 409);
    }
    self::claim($id, ['open', 'in_review'], ['status' => 'resolved_granted', 'resolved_at' => current_time('mysql'), 'resolved_by' => (string) (\SimpleOfferwall\Support\AdminGate::actorId() ?: 0)]);
    $txId = UsersService::grantReward((int) $t->user_id, $amount, sprintf('Support ticket #%d: %s', $id, $t->subject), false, 'ticket', true);
    SupportTickets::updateRow($id, ['granted_reward_usd' => round($amount, 2), 'granted_tx_id' => $txId, 'admin_response' => $response]);
    StatsService::incrementDaily(['tickets_resolved' => 1, 'tickets_granted_usd' => round($amount, 2)]);
    AuditService::log('ticket_granted', 'ticket', $id, ['amount_usd' => $amount, 'transaction_id' => $txId]);
    /* translators: 1: credited amount in USD, 2: admin response to the user */
    self::notifyUser($t, sprintf(__("Good news! We credited $%1\$s to your balance.\n\n%2\$s", 'simple-offerwall-earn-rewards'), number_format($amount, 2), $response));
    return SupportTickets::findById($id);
  }

  public static function reject(int $id, string $response): object
  {
    $t = self::load($id, ['open', 'in_review']);
    if (trim($response) === '') {
      throw new ApiException('ow_earn_reward_response_required', 'A response is required when rejecting.', 422);
    }
    // tasks of this ticket that were already paid stay paid: only the rest is rejected
    $status = TaskPayoutService::paidForTicket($id) > 0 ? 'resolved_granted' : 'resolved_rejected';
    self::claim($id, ['open', 'in_review'], ['status' => $status, 'admin_response' => $response, 'resolved_at' => current_time('mysql'), 'resolved_by' => (string) (\SimpleOfferwall\Support\AdminGate::actorId() ?: 0)]);
    TaskPayoutService::rejectOpen($id);
    StatsService::incrementDaily(['tickets_resolved' => 1]);
    AuditService::log('ticket_rejected', 'ticket', $id);
    self::notifyUser($t, $response);
    return SupportTickets::findById($id);
  }

  public static function close(int $id, string $response = ''): object
  {
    self::load($id, ['open', 'in_review']);
    self::claim($id, ['open', 'in_review'], ['status' => 'closed', 'admin_response' => $response !== '' ? $response : null, 'resolved_at' => current_time('mysql'), 'resolved_by' => (string) (\SimpleOfferwall\Support\AdminGate::actorId() ?: 0)]);
    TaskPayoutService::rejectOpen($id);
    AuditService::log('ticket_closed', 'ticket', $id);
    return SupportTickets::findById($id);
  }

  private static function notifyUser(object $t, string $body): void
  {
    $user = Users::findById((int) $t->user_id);
    if ($user) {
      /* translators: %d: support ticket ID */
      Mailer::queue($user->email, sprintf(__('Update on your support ticket #%d', 'simple-offerwall-earn-rewards'), $t->id), $body);
    }
  }
}
