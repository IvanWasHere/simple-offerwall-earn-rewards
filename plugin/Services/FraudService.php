<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\FraudEvents;
use SimpleOfferwall\Models\FraudRules;
use SimpleOfferwall\Support\ClientContext;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Four fraud layers (§8): device/IP log, VPN detection, velocity limits, admin rules engine.
 * Callers build a context array; evaluate() runs the enabled rules of the scope.
 */
class FraudService
{
  public const SEVERITY = [
    'signup_blocked' => 'critical', 'login_blocked' => 'critical', 'duplicate_fp' => 'warning', 'duplicate_ip' => 'warning',
    'vpn_detected' => 'warning', 'velocity_breach' => 'warning', 'chargeback' => 'warning', 'manual_ban' => 'warning',
    'postback_ip_blocked' => 'critical', 'postback_signature_failed' => 'critical', 'postback_blocked' => 'critical',
    'postback_unknown_user' => 'warning', 'unexpected_device' => 'warning', 'negative_balance' => 'critical',
    'rule_match' => 'warning', 'shoutbox_rate_limited' => 'info', 'shoutbox_muted' => 'info', 'manual_credit' => 'info',
    'postback_unmapped_chargeback' => 'warning', 'payout_blocked' => 'warning', 'ticket_flagged' => 'info',
  ];

  /** Evaluate the admin rules (§8.4) of a scope against a context. */
  public static function evaluate(string $scope, array $context, ?FraudDecision $decision = null): FraudDecision
  {
    $decision = $decision ?? new FraudDecision();
    if (!Settings::get('fraud_rules_enabled', true)) {
      return $decision;
    }
    $rules = FraudRules::findAllBy(['scope' => $scope, 'is_enabled' => 1], 'id ASC', 200);
    foreach ($rules as $rule) {
      if (RuleEvaluator::evaluate($rule->expression, $context)) {
        $decision->escalate((string) $rule->action, (int) $rule->id, (string) $rule->name);
        self::logEvent('rule_match', self::ctxUserId($context), [
          'scope' => $scope,
          'rule' => $rule->name,
          'action' => $rule->action,
          'expression' => $rule->expression,
        ], null, (int) $rule->id, $context['device_id'] ?? null, $context['ip'] ?? null);
      }
    }
    return $decision;
  }

  public static function logEvent(string $type, ?int $userId, array $detail = [], ?string $severity = null, ?int $ruleId = null, ?int $deviceId = null, ?string $ip = null): void
  {
    try {
      FraudEvents::insertRow([
        'event_type' => substr($type, 0, 40),
        'user_id' => $userId,
        'device_id' => $deviceId,
        'ip' => $ip ?? (isset($_SERVER['REMOTE_ADDR']) ? ClientContext::ip() : null),
        'severity' => $severity ?? (self::SEVERITY[$type] ?? 'info'),
        'rule_id' => $ruleId,
        'detail' => $detail ?: null,
        'created_at' => current_time('mysql'),
      ]);
      StatsService::incrementDaily(['fraud_events' => 1]);
    } catch (\Throwable $e) {
      \SimpleOfferwall\Support\Log::error('fraud event failed: ' . $e->getMessage());
    }
  }

  /** Count fraud events of a type for a user (or ip) since a datetime — velocity helper. */
  public static function countEvents(string $type, ?int $userId, string $since, ?string $ip = null): int
  {
    global $wpdb;
    $sql = 'SELECT COUNT(*) FROM ' . FraudEvents::t() . ' WHERE event_type = %s AND created_at >= %s';
    $args = [$type, $since];
    if ($userId !== null) {
      $sql .= ' AND user_id = %d';
      $args[] = $userId;
    }
    if ($ip !== null) {
      $sql .= ' AND ip = %s';
      $args[] = $ip;
    }
    return (int) $wpdb->get_var($wpdb->prepare($sql, ...$args));
  }

  /** Velocity breach helper: logs and returns true when $count >= $limit. */
  public static function velocityExceeded(string $metric, int $count, int $limit, ?int $userId, array $extra = []): bool
  {
    if ($limit > 0 && $count >= $limit) {
      self::logEvent('velocity_breach', $userId, ['metric' => $metric, 'count' => $count, 'limit' => $limit] + $extra);
      return true;
    }
    return false;
  }

  private static function ctxUserId(array $ctx): ?int
  {
    $u = $ctx['user'] ?? null;
    if (is_array($u) && isset($u['id'])) {
      return (int) $u['id'];
    }
    if (is_object($u) && isset($u->id)) {
      return (int) $u->id;
    }
    return isset($ctx['user_id']) ? (int) $ctx['user_id'] : null;
  }

  /** User facts exposed to rules as `user.*`. */
  public static function userContext(object $user): array
  {
    global $wpdb;
    $since30 = sow_now('-30 days');
    return [
      'id' => (int) $user->id,
      'status' => $user->status,
      'country_code' => $user->country_code,
      'balance' => (float) $user->balance,
      'pending_balance' => (float) $user->pending_balance,
      'lifetime_earned' => (float) $user->lifetime_earned,
      'lifetime_paid_out' => (float) $user->lifetime_paid_out,
      'age_days' => \SimpleOfferwall\Models\Users::ageDays($user),
      'created_by_admin' => (bool) ($user->created_by_admin ?? false),
      'pending_today_usd' => \SimpleOfferwall\Models\Transactions::pendingSince((int) $user->id, current_time('Y-m-d') . ' 00:00:00'),
      'tickets_granted_last_30d' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . sow_table('support_tickets') . " WHERE user_id = %d AND status = 'resolved_granted' AND resolved_at >= %s", $user->id, $since30)),
      'device_count' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . sow_table('user_devices') . ' WHERE user_id = %d', $user->id)),
    ];
  }
}
