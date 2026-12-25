<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\Transactions;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Models\UserSessions;
use SimpleOfferwall\Support\ApiException;

if (!defined('ABSPATH')) {
  exit();
}

/** Admin user operations (§14.6). */
class UsersService
{
  /**
   * Manual credit / clawback. Creates an `adjustment` transaction, moves balance + lifetime_earned,
   * writes audit_log + fraud_event('manual_credit') and bumps stats. Returns the transaction id.
   */
  public static function grantReward(int $userId, float $amount, string $reason, bool $allowNegative = false, string $source = 'admin', bool $countAsManualCredit = true): int
  {
    $user = Users::findById($userId) ?? throw new ApiException('ow_earn_reward_not_found', 'User not found', 404);
    $amount = round($amount, 2);
    $reason = trim($reason);
    if ($reason === '') {
      throw new ApiException('ow_earn_reward_reason_required', 'A reason is required.', 422);
    }
    if ($amount == 0.0) {
      throw new ApiException('ow_earn_reward_invalid_amount', 'Amount must not be zero.', 422);
    }
    if ($amount < 0 && !$allowNegative && (float) $user->balance + $amount < 0) {
      throw new ApiException('ow_earn_reward_negative_balance', 'This clawback would make the balance negative. Tick "allow negative balance" to proceed.', 422);
    }
    $txId = Transactions::insertRow([
      'user_id' => $userId,
      'network' => 'admin',
      'network_transaction_id' => 'manual-' . wp_generate_uuid4(),
      'external_identifier' => $user->external_identifier,
      'type' => 'adjustment',
      'direction' => $amount >= 0 ? 'in' : 'out',
      'payout_usd' => 0,
      'reward_usd' => $amount,
      'offer_name' => mb_substr($reason, 0, 255),
      'callback_type' => $source,
      'status' => 'confirmed',
      'raw_payload' => ['reason' => $reason, 'admin_id' => \SimpleOfferwall\Support\AdminGate::actorId(), 'source' => $source],
      'created_at' => current_time('mysql'),
    ]);
    Users::adjust($userId, ['balance' => $amount, 'lifetime_earned' => $amount]);
    AuditService::log('grant_reward', 'user', $userId, ['amount_usd' => $amount, 'reason' => $reason, 'transaction_id' => $txId, 'source' => $source]);
    FraudService::logEvent('manual_credit', $userId, ['amount_usd' => $amount, 'reason' => $reason, 'transaction_id' => $txId], 'info');
    if ($countAsManualCredit) {
      StatsService::incrementDaily(['manual_credits' => 1, 'reward_usd' => $amount]);
    }
    return $txId;
  }

  public static function setStatus(int $userId, string $status, ?string $reason): object
  {
    if (!in_array($status, ['active', 'banned', 'locked'], true)) {
      throw new ApiException('ow_earn_reward_invalid_status', 'Invalid status', 422);
    }
    $user = Users::findById($userId) ?? throw new ApiException('ow_earn_reward_not_found', 'User not found', 404);
    if ($status !== 'active' && trim((string) $reason) === '') {
      throw new ApiException('ow_earn_reward_reason_required', 'A reason is required to block a user.', 422);
    }
    Users::updateRow($userId, ['status' => $status, 'ban_reason' => $status === 'active' ? null : mb_substr((string) $reason, 0, 255), 'updated_at' => current_time('mysql')]);
    if ($status !== 'active') {
      UserSessions::revokeAllForUser($userId);
    }
    AuditService::log($status === 'active' ? 'user_unblocked' : 'user_blocked', 'user', $userId, ['from' => $user->status, 'to' => $status, 'reason' => $reason]);
    FraudService::logEvent($status === 'active' ? 'manual_unban' : 'manual_ban', $userId, ['reason' => $reason]);
    return Users::findById($userId);
  }

  public static function mute(int $userId, int $days): object
  {
    Users::findById($userId) ?? throw new ApiException('ow_earn_reward_not_found', 'User not found', 404);
    if ($days < 0 || $days > 365) {
      throw new ApiException('ow_earn_reward_invalid_days', 'Days must be between 0 and 365.', 422);
    }
    $until = $days === 0 ? null : simpleofferwall_now("+{$days} days");
    Users::updateRow($userId, ['shoutbox_muted_until' => $until]);
    AuditService::log($days === 0 ? 'shoutbox_unmuted' : 'shoutbox_muted', 'user', $userId, ['days' => $days]);
    FraudService::logEvent('shoutbox_muted', $userId, ['days' => $days, 'until' => $until], 'info');
    return Users::findById($userId);
  }
}
