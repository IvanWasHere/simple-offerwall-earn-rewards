<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\Payouts;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Payout\CryptoPayoutMethod;
use SimpleOfferwall\Payout\GiftCardPayoutMethod;
use SimpleOfferwall\Payout\PaypalPayoutMethod;
use SimpleOfferwall\Payout\PayoutMethodInterface;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\Mailer;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; payout state changes are atomic and must never be cached

/** Payout requests and admin fulfilment (§12). */
class PayoutService
{
  /** @return array<string, PayoutMethodInterface> */
  public static function methods(): array
  {
    $list = apply_filters('simpleofferwall_payout_methods', [
      'paypal' => PaypalPayoutMethod::class,
      'giftcard' => GiftCardPayoutMethod::class,
      'crypto' => CryptoPayoutMethod::class,
    ]);
    $out = [];
    foreach ((array) $list as $code => $class) {
      if (is_string($class) && class_exists($class)) {
        $m = new $class();
        if ($m instanceof PayoutMethodInterface) {
          $out[$code] = $m;
        }
      }
    }
    return $out;
  }

  public static function methodsForUser(object $user): array
  {
    $out = [];
    foreach (self::methods() as $code => $m) {
      $out[] = [
        'method' => $code,
        'label' => $m->getLabel(),
        'fee_pct' => $m->getFeePercent(),
        'min_amount' => $m->getMinAmount(),
        'max_amount' => $m->getMaxAmount(),
        'is_enabled' => $m->isEnabledForUser($user),
        'min_coins' => CoinLedger::toCoins($m->getMinAmount()),
        'max_coins' => CoinLedger::toCoins($m->getMaxAmount()),
        'coins_per_usd' => CoinLedger::rate(),
        'image_url' => (string) (((array) Settings::get('payout_method_images', []))[$code] ?? ''),
      ] + $m->describe();
    }
    return $out;
  }

  /** §12.2 — input: method, amount_usd, destination, currency? */
  public static function create(object $user, array $input): object
  {
    $methods = self::methods();
    $code = (string) ($input['method'] ?? '');
    $method = $methods[$code] ?? null;
    if (!$method || !$method->isEnabledForUser($user)) {
      throw new ApiException('ow_earn_reward_invalid_method', esc_html__('This payout method is not available.', 'simple-offerwall-earn-rewards'), 422);
    }
    $amount = round((float) ($input['amount_usd'] ?? 0), 2);
    if ($amount < $method->getMinAmount() || $amount > $method->getMaxAmount()) {
      /* translators: 1: minimum payout amount in USD, 2: maximum payout amount in USD */
      throw new ApiException('ow_earn_reward_invalid_amount', sprintf(esc_html__('Amount must be between $%1$s and $%2$s.', 'simple-offerwall-earn-rewards'), esc_html(number_format($method->getMinAmount(), 2)), esc_html(number_format($method->getMaxAmount(), 2))), 422);
    }
    $destination = trim(sanitize_text_field((string) ($input['destination'] ?? '')));
    $valid = $method->validateDestination($destination, $input);
    if ($valid !== true) {
      throw new ApiException('ow_earn_reward_invalid_destination', esc_html((string) $valid), 422);
    }
    $fee = round($amount * $method->getFeePercent() / 100, 2);
    $total = $amount + $fee;

    // velocity: payout requests per 24h
    global $wpdb;
    $recent = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id = %d AND requested_at >= %s AND status <> 'cancelled'", Payouts::t(), $user->id, simpleofferwall_now('-1 day')));
    if (FraudService::velocityExceeded('payout_requests_per_day', $recent, (int) Settings::get('velocity.payout_requests_per_day', 1), (int) $user->id)) {
      throw new ApiException('ow_earn_reward_velocity', esc_html__('You can request one payout per 24 hours.', 'simple-offerwall-earn-rewards'), 429);
    }
    $ageDays = Users::ageDays($user);
    $minAge = (int) Settings::get('payout_min_account_age_days', 7);
    if ($ageDays < $minAge) {
      FraudService::logEvent('payout_blocked', (int) $user->id, ['reason' => 'account_age', 'age_days' => $ageDays]);
      /* translators: %d: minimum account age in days */
      throw new ApiException('ow_earn_reward_too_new', sprintf(esc_html__('Your account must be at least %d days old to request a payout.', 'simple-offerwall-earn-rewards'), esc_html($minAge)), 403);
    }
    $decision = FraudService::evaluate('payout', ['user' => FraudService::userContext($user), 'amount_usd' => $amount, 'method' => $code, 'destination' => $destination]);
    if ($decision->isBlocked()) {
      FraudService::logEvent('payout_blocked', (int) $user->id, ['reason' => $decision->reason, 'rule_id' => $decision->ruleId]);
      throw new ApiException('ow_earn_reward_payout_blocked', esc_html__('Your payout request could not be accepted. Please contact support.', 'simple-offerwall-earn-rewards'), 403);
    }

    $wpdb->query('START TRANSACTION');
    try {
      if (!Users::deductIfAvailable((int) $user->id, $total)) {
        throw new ApiException('ow_earn_reward_insufficient_balance', esc_html__('Your balance is too low for this payout.', 'simple-offerwall-earn-rewards'), 422);
      }
      $now = current_time('mysql');
      $payoutId = Payouts::insertRow([
        'user_id' => (int) $user->id,
        'method' => $code,
        'amount_usd' => $amount,
        'fee_usd' => $fee,
        'currency' => $code === 'crypto' ? mb_substr((string) $input['currency'], 0, 10) : 'USD',
        'destination' => mb_substr($destination, 0, 255),
        'status' => 'requested',
        'requested_at' => $now,
        'audit_payload' => ['decision' => $decision->matches, 'ip' => \SimpleOfferwall\Support\ClientContext::ip()],
      ]);
      if ($code === 'giftcard') {
        $codeId = GiftCardService::reserve($destination, $amount, $payoutId);
        Payouts::updateRow($payoutId, ['gift_card_code_id' => $codeId]);
      }
      $wpdb->query('COMMIT');
    } catch (\Throwable $e) {
      $wpdb->query('ROLLBACK');
      throw $e;
    }
    if ($code !== 'crypto') {
      Users::updateRow((int) $user->id, ['payout_method' => $code, 'payout_address' => $code === 'paypal' ? $destination : $user->payout_address]);
    } else {
      Users::updateRow((int) $user->id, ['payout_method' => $code, 'payout_address' => $destination]);
    }
    if ($decision->action === 'review' || $decision->action === 'flag') {
      AuditService::log('payout_flagged', 'payout', $payoutId, ['reason' => $decision->reason], 'system', null);
    }
    AuditService::log('payout_requested', 'payout', $payoutId, ['amount_usd' => $amount, 'method' => $code], 'user', (int) $user->id);
    StatsService::incrementDaily(['payout_requests' => 1, 'payout_requested_usd' => $amount]);
    return Payouts::findById($payoutId);
  }

  public static function toPublic(object $p, bool $forOwner = true): array
  {
    $out = [
      'id' => (int) $p->id,
      'method' => $p->method,
      'amount_usd' => round((float) $p->amount_usd, 2),
      'fee_usd' => round((float) $p->fee_usd, 2),
      'currency' => $p->currency,
      'destination' => $p->destination,
      'status' => $p->status,
      'requested_at' => $p->requested_at,
      'approved_at' => $p->approved_at,
      'processed_at' => $p->processed_at,
      'rejection_reason' => $p->rejection_reason,
      'external_payout_id' => $p->external_payout_id,
    ];
    if ($forOwner && $p->method === 'giftcard' && $p->gift_card_code_id && in_array($p->status, ['approved', 'paid'], true)) {
      $out['gift_card_code'] = GiftCardService::reveal((int) $p->gift_card_code_id);
    }
    return $out;
  }

  private static function mustBe(object $p, array $statuses): void
  {
    if (!in_array($p->status, $statuses, true)) {
      /* translators: %s: current payout status */
      throw new ApiException('ow_earn_reward_invalid_state', sprintf(esc_html__('Payout is %s.', 'simple-offerwall-earn-rewards'), esc_html($p->status)), 409);
    }
  }

  public static function approve(int $id): object
  {
    $p = Payouts::findById($id) ?? throw new ApiException('ow_earn_reward_not_found', 'Payout not found', 404);
    self::mustBe($p, ['requested']);
    $method = self::methods()[$p->method] ?? null;
    $result = $method ? $method->initiate($p) : new \SimpleOfferwall\Payout\PayoutResult('approved');
    $now = current_time('mysql');
    Payouts::updateRow($id, ['status' => 'approved', 'approved_at' => $now, 'approved_by' => \SimpleOfferwall\Support\AdminGate::actorId(), 'external_payout_id' => $result->externalId, 'processor_note' => $result->note]);
    AuditService::log('payout_approved', 'payout', $id, ['result' => $result->status]);
    if ($result->status === 'paid') {
      return self::markPaid($id, $result->externalId, $result->note);
    }
    if ($result->status === 'processing') {
      Payouts::updateRow($id, ['status' => 'processing']);
    }
    return Payouts::findById($id);
  }

  public static function reject(int $id, string $reason): object
  {
    $p = Payouts::findById($id) ?? throw new ApiException('ow_earn_reward_not_found', 'Payout not found', 404);
    self::mustBe($p, ['requested', 'approved', 'processing']);
    if (trim($reason) === '') {
      throw new ApiException('ow_earn_reward_reason_required', 'A rejection reason is required.', 422);
    }
    global $wpdb;
    $claimed = $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'rejected', rejection_reason = %s, processed_at = %s WHERE id = %d AND status IN ('requested','approved','processing')", Payouts::t(), mb_substr($reason, 0, 255), current_time('mysql'), $id));
    if ((int) $claimed !== 1) {
      throw new ApiException('ow_earn_reward_invalid_state', 'Payout changed state, reload.', 409);
    }
    Users::adjust((int) $p->user_id, ['balance' => (float) $p->amount_usd + (float) $p->fee_usd]); // refund escrow
    if ($p->gift_card_code_id) {
      GiftCardService::release((int) $p->gift_card_code_id);
    }
    AuditService::log('payout_rejected', 'payout', $id, ['reason' => $reason]);
    $user = Users::findById((int) $p->user_id);
    if ($user) {
      Mailer::queue($user->email, __('Your payout request was rejected', 'simple-offerwall-earn-rewards'), sprintf(__("Your payout request #%1\$d was rejected and $%2\$s was returned to your balance.\n\nReason: %3\$s", 'simple-offerwall-earn-rewards'), $id, number_format((float) $p->amount_usd + (float) $p->fee_usd, 2), $reason));
    }
    return Payouts::findById($id);
  }

  public static function markPaid(int $id, ?string $externalId, ?string $note = null): object
  {
    $p = Payouts::findById($id) ?? throw new ApiException('ow_earn_reward_not_found', 'Payout not found', 404);
    self::mustBe($p, ['requested', 'approved', 'processing']);
    global $wpdb;
    $claimed = $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'paid', processed_at = %s, external_payout_id = COALESCE(NULLIF(%s,''), external_payout_id), processor_note = COALESCE(NULLIF(%s,''), processor_note) WHERE id = %d AND status IN ('requested','approved','processing')", Payouts::t(), current_time('mysql'), (string) $externalId, (string) $note, $id));
    if ((int) $claimed !== 1) {
      throw new ApiException('ow_earn_reward_invalid_state', 'Payout changed state, reload.', 409);
    }
    if (!$p->approved_at) {
      Payouts::updateRow($id, ['approved_at' => current_time('mysql'), 'approved_by' => \SimpleOfferwall\Support\AdminGate::actorId()]);
    }
    if ($p->gift_card_code_id) {
      GiftCardService::markUsed((int) $p->gift_card_code_id);
    }
    Users::adjust((int) $p->user_id, ['lifetime_paid_out' => (float) $p->amount_usd]);
    StatsService::incrementDaily(['payout_paid' => 1, 'payout_paid_usd' => (float) $p->amount_usd]);
    AuditService::log('payout_paid', 'payout', $id, ['external_payout_id' => $externalId]);
    $user = Users::findById((int) $p->user_id);
    if ($user) {
      Mailer::queue($user->email, __('Your payout has been sent', 'simple-offerwall-earn-rewards'), sprintf(__("Your payout #%1\$d of $%2\$s via %3\$s has been sent.", 'simple-offerwall-earn-rewards'), $id, number_format((float) $p->amount_usd, 2), $p->method));
    }
    return Payouts::findById($id);
  }

  /** PayPal mass-pay CSV (§12.3); selected requested/approved PayPal payouts move to processing. */
  public static function paypalCsv(array $ids): array
  {
    $rows = [];
    $lines = ["recipient_email,amount,currency,note,sender_item_id"];
    foreach ($ids as $id) {
      $p = Payouts::findById((int) $id);
      if (!$p || $p->method !== 'paypal' || !in_array($p->status, ['requested', 'approved'], true)) {
        continue;
      }
      $lines[] = implode(',', [self::csv($p->destination), number_format((float) $p->amount_usd, 2, '.', ''), 'USD', self::csv('Payout #' . $p->id), $p->id]);
      Payouts::updateRow((int) $p->id, ['status' => 'processing', 'approved_at' => $p->approved_at ?: current_time('mysql'), 'approved_by' => $p->approved_by ?: (\SimpleOfferwall\Support\AdminGate::actorId())]);
      $rows[] = (int) $p->id;
    }
    AuditService::log('paypal_csv_exported', 'payout', null, ['ids' => $rows]);
    return ['filename' => 'paypal-payouts-' . current_time('Ymd-His') . '.csv', 'csv' => implode("\n", $lines) . "\n", 'count' => count($rows), 'ids' => $rows];
  }

  private static function csv(string $v): string
  {
    $v = ltrim($v, '=+-@'); // CSV injection guard
    return '"' . str_replace('"', '""', $v) . '"';
  }
}
