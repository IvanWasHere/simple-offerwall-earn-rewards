<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\Offers;
use SimpleOfferwall\Models\Surveys;
use SimpleOfferwall\Models\Transactions;
use SimpleOfferwall\Models\UserDevices;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Network\Dto\NormalizedPostback;
use SimpleOfferwall\Support\ExternalIdentifier;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; atomic ledger status transitions must never be served from a cache

/**
 * Provider-independent postback business logic (§11.3–§11.5). Always ends in a HandleResult;
 * the controller always answers HTTP 200 (with the provider's ack) so networks stop retrying.
 */
class PostbackService
{
  /** callback_type → initial status (§11.5). Types not listed are confirmed immediately. */
  public const PENDING_TYPES = ['installation', 'optional', 'iap', 'iaa'];

  public function __construct(private readonly ?object $provider = null, private readonly bool $dryRun = false)
  {
  }

  public function handle(NormalizedPostback $p, string $ip): HandleResult
  {
    $network = $p->network;
    $tid = (string) $p->network_transaction_id;
    if ($tid === '' || (string) $p->external_identifier === '') {
      return new HandleResult('INVALID', ['error' => 'missing transaction id or external identifier']);
    }
    // 0. Ignore rule (map "ignore"): progress / pending notifications are acknowledged but never credited
    if ($p->ignoredReason !== null) {
      return new HandleResult('IGNORED', ['reason' => $p->ignoredReason, 'transaction_id' => $tid]);
    }
    $storedTid = $this->storedTid($p);

    // 1. Idempotency
    if (Transactions::existsByNetworkTid($network, $storedTid)) {
      return new HandleResult('ALREADY_PROCESSED', ['transaction_id' => $storedTid]);
    }

    // 2. User lookup
    $user = Users::findByExternalIdentifier((string) $p->external_identifier);
    if (!$user && ($uid = ExternalIdentifier::parse((string) $p->external_identifier))) {
      $user = Users::findById($uid);
    }
    if (!$user) {
      if (!$this->dryRun) {
        FraudService::logEvent('postback_unknown_user', null, ['network' => $network, 'external' => $p->external_identifier, 'raw' => $p->raw], null, null, null, $ip);
      }
      return new HandleResult('USER_NOT_FOUND', ['external_identifier' => $p->external_identifier]);
    }

    if ($p->unmappedChargebackValue !== null && !$this->dryRun) {
      FraudService::logEvent('postback_unmapped_chargeback', (int) $user->id, ['network' => $network, 'value' => $p->unmappedChargebackValue, 'transaction_id' => $tid]);
    }

    // 3. Fraud: admin rules + device + velocity
    $device = null;
    $deviceId = is_numeric($p->custom_1) ? (int) $p->custom_1 : null;
    if ($deviceId) {
      $device = UserDevices::findById($deviceId);
      if ($device && (int) $device->user_id !== (int) $user->id) {
        $device = null;
      }
    }
    $userCtx = FraudService::userContext($user);
    $decision = new FraudDecision();
    if ($deviceId && !$device) {
      $decision->escalate('review', null, 'unexpected_device');
      if (!$this->dryRun) {
        FraudService::logEvent('unexpected_device', (int) $user->id, ['custom_1' => $p->custom_1, 'device_uuid' => $p->device_uuid, 'advertising_id' => $p->advertising_id, 'network' => $network]);
      }
    }
    if (!$p->isChargeback) {
      $lifetimePending = (float) $user->pending_balance;
      if ($lifetimePending >= (float) Settings::get('velocity.pending_usd_lifetime_review', 200)) {
        $decision->escalate('review', null, 'pending_usd_lifetime');
        if (!$this->dryRun) {
          FraudService::logEvent('velocity_breach', (int) $user->id, ['metric' => 'pending_usd_lifetime', 'value' => $lifetimePending]);
        }
      }
    }
    if (!$this->dryRun) {
      FraudService::evaluate('postback', [
        'user' => $userCtx,
        'postback' => $p->toArray(),
        'device' => $device ? ['id' => (int) $device->id, 'is_banned' => (bool) $device->is_banned, 'ip_is_vpn' => (bool) $device->ip_is_vpn] : ['is_banned' => false],
        'ip' => $ip,
        'device_id' => $device ? (int) $device->id : null,
      ], $decision);
    } else {
      $decision = $this->dryRunRules($decision, $userCtx, $p, $device, $ip);
    }

    if ($decision->action === 'block') {
      if (!$this->dryRun) {
        FraudService::logEvent('postback_blocked', (int) $user->id, ['rule_id' => $decision->ruleId, 'reason' => $decision->reason, 'raw' => $p->raw]);
      }
      return new HandleResult('BLOCKED', ['reason' => $decision->reason, 'decision' => $decision->matches]);
    }

    // 4. Chargeback
    if ($p->isChargeback) {
      return $this->handleChargeback($user, $p, $storedTid);
    }

    // 5. Reward
    $share = RewardCalculator::sharePct($this->provider, (float) Settings::get('reward_share_pct', 70));
    $rewardUsd = RewardCalculator::rewardUsd($this->provider, (float) $p->payout_usd, $p->currency_amount, (float) Settings::get('reward_share_pct', 70));

    // 6. Status
    $type = strtolower((string) ($p->callback_type ?: 'conversion'));
    $holdDays = (array) Settings::get('hold_days_by_callback_type', []);
    $status = in_array($type, self::PENDING_TYPES, true) ? 'pending' : 'confirmed';
    $confirmAfter = null;
    $holdReason = null;
    if ($status === 'pending') {
      $days = (int) ($holdDays[$type] ?? Settings::get('payout_hold_days', 7));
      $confirmAfter = simpleofferwall_now("+{$days} days");
    }
    if ($decision->action === 'review') {
      $status = 'held';
      $holdReason = $decision->reason;
    }
    if ($decision->action === 'void') {
      $status = 'failed';
      $holdReason = $decision->reason;
    }

    [$survey, $offer] = $this->resolveCampaign($user, $p);
    $detail = [
      'user_id' => (int) $user->id,
      'reward_usd' => $rewardUsd,
      'reward_share_pct' => $share,
      'tx_status' => $status,
      'hold_reason' => $holdReason,
      'balance_delta' => $status === 'confirmed' ? $rewardUsd : 0,
      'pending_delta' => in_array($status, ['pending', 'held'], true) ? $rewardUsd : 0,
      'decision' => $decision->matches,
      'normalized' => $p->toArray(),
    ];
    if ($this->dryRun) {
      return new HandleResult('DRY_RUN', $detail);
    }

    // 7. Insert transaction (unique key guards concurrent retries)
    try {
      $txId = Transactions::insertRow([
        'user_id' => (int) $user->id,
        'network' => $network,
        'network_transaction_id' => mb_substr($storedTid, 0, 80),
        'external_identifier' => (string) $p->external_identifier,
        'type' => 'credit',
        'direction' => 'in',
        'payout_usd' => (float) $p->payout_usd,
        'reward_usd' => $rewardUsd,
        'currency_amount' => $p->currency_amount,
        'currency_identifier' => $p->currency_identifier,
        'survey_id' => $survey ? (int) $survey->id : null,
        // our id of the offer: networks can name it differently on the postback (PrimeEarn), and My Tasks and task payouts look it up by this
        'offer_id' => $offer ? (int) $offer->network_offer_id : $p->offer_id,
        'offer_name' => $p->offer_name ? mb_substr($p->offer_name, 0, 255) : ($offer->name ?? null),
        'adslot_id' => $p->adslot_id,
        'device_id' => $device ? (int) $device->id : null,
        'callback_type' => mb_substr($type, 0, 20),
        'callback_ts' => $p->callback_ts ? gmdate('Y-m-d H:i:s', $p->callback_ts + (int) (get_option('gmt_offset') * HOUR_IN_SECONDS)) : null,
        'click_date' => $p->click_date && strtotime($p->click_date) ? gmdate('Y-m-d H:i:s', strtotime($p->click_date)) : null,
        'status' => $status,
        'confirm_after' => $confirmAfter,
        'hold_reason' => $holdReason ? mb_substr($holdReason, 0, 255) : null,
        'raw_payload' => $p->raw,
        'is_chargeback' => 0,
        'created_at' => current_time('mysql'),
      ]);
    } catch (\RuntimeException $e) {
      if (Transactions::existsByNetworkTid($network, $storedTid)) {
        return new HandleResult('ALREADY_PROCESSED', ['transaction_id' => $storedTid]);
      }
      throw $e;
    }

    // 8. Balances
    if ($status === 'confirmed') {
      Users::adjust((int) $user->id, ['balance' => $rewardUsd, 'lifetime_earned' => $rewardUsd]);
    } elseif ($status === 'pending' || $status === 'held') {
      Users::adjust((int) $user->id, ['pending_balance' => $rewardUsd, 'lifetime_earned' => $rewardUsd]);
    }

    // 9. Survey/offer bookkeeping + stats
    if ($status === 'confirmed') {
      ReferralService::commission(Transactions::findById($txId));
    }
    if ($status !== 'failed') {
      if ($survey) {
        Surveys::updateRow((int) $survey->id, ['status' => 'completed', 'completed_at' => current_time('mysql')]);
      }
      StatsService::incrementDaily(['conversions' => 1, 'reward_usd' => $rewardUsd, 'payout_usd' => (float) $p->payout_usd]);
      [$ctype, $cid, $cname] = $this->campaignKey($p, $survey, $offer);
      StatsService::incrementCampaign($network, $ctype, $cid, $cname, ['conversions' => 1, 'reward_usd' => $rewardUsd, 'payout_usd' => (float) $p->payout_usd]);
    }

    return new HandleResult($status === 'failed' ? 'VOIDED' : 'OK', ['transaction' => $txId] + $detail);
  }

  /** §11.4 */
  private function handleChargeback(object $user, NormalizedPostback $p, string $storedTid): HandleResult
  {
    $origTid = (string) ($p->originalTransactionId ?: preg_replace('/^r-/', '', (string) $p->network_transaction_id));
    $orig = $p->matchOriginal ? self::matchOriginal((int) $user->id, $p) : Transactions::findByNetworkTid($p->network, $origTid);
    if (!$orig || $orig->type !== 'credit') {
      if (!$this->dryRun) {
        FraudService::logEvent('chargeback', (int) $user->id, ['result' => 'NO_ORIGINAL_TX', 'transaction_id' => $p->network_transaction_id, 'network' => $p->network]);
      }
      return new HandleResult('NO_ORIGINAL_TX', ['original_transaction_id' => $origTid]);
    }
    if ($this->dryRun) {
      return new HandleResult('DRY_RUN', ['would' => 'CHARGED_BACK', 'original' => (int) $orig->id, 'reward_usd' => -(float) $orig->reward_usd, 'normalized' => $p->toArray()]);
    }
    $result = self::reverseTransaction($orig, $storedTid, (string) $p->chargeback_reason, $p->raw, $p->currency_amount);
    return new HandleResult($result ? 'CHARGED_BACK' : 'ALREADY_PROCESSED', ['original' => (int) $orig->id]);
  }

  /**
   * The credit a reversal without a reference belongs to: same user, network, offer and amount, not reversed yet.
   * The same event wins, then the newest. Null when nothing matches; the chargeback is then logged for an admin.
   */
  private static function matchOriginal(int $userId, NormalizedPostback $p): ?object
  {
    global $wpdb;
    if (!$p->offer_id) {
      return null;
    }
    [$col, $amount] = (float) $p->payout_usd != 0.0 ? ['payout_usd', abs((float) $p->payout_usd)] : ['currency_amount', abs((float) $p->currency_amount)];
    $rows = $wpdb->get_results($wpdb->prepare(
      "SELECT id, raw_payload FROM %i WHERE user_id = %d AND network = %s AND offer_id = %d AND type = 'credit' AND status <> 'reversed' AND ABS(%i - %f) < 0.0001 ORDER BY id DESC LIMIT 200",
      Transactions::t(),
      $userId,
      $p->network,
      $p->offer_id,
      $col,
      $amount
    )) ?: [];
    $event = $p->raw['event'] ?? null;
    foreach ($event !== null ? $rows : [] as $r) {
      if ((json_decode((string) $r->raw_payload, true)['event'] ?? null) === $event) {
        return Transactions::findById((int) $r->id);
      }
    }
    return $rows ? Transactions::findById((int) $rows[0]->id) : null;
  }

  /**
   * Reverse a credit: mirrored chargeback row, balance/pending decrement, survey + stats update.
   * Used by chargeback postbacks and the admin manual reversal.
   */
  public static function reverseTransaction(object $orig, string $reversalTid, string $reason, array $raw = [], ?float $currencyAmount = null): bool
  {
    if (in_array($orig->status, ['reversed'], true)) {
      return false;
    }
    global $wpdb;
    // claim the original atomically so two concurrent chargebacks can't both reverse it
    $claimed = $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'reversed' WHERE id = %d AND status <> 'reversed'", Transactions::t(), $orig->id));
    if ((int) $claimed !== 1) {
      return false;
    }
    $reward = (float) $orig->reward_usd;
    try {
      Transactions::insertRow([
        'user_id' => (int) $orig->user_id,
        'network' => $orig->network,
        'network_transaction_id' => mb_substr($reversalTid, 0, 80),
        'external_identifier' => $orig->external_identifier,
        'type' => 'chargeback',
        'direction' => 'out',
        'payout_usd' => -(float) $orig->payout_usd,
        'reward_usd' => -$reward,
        'currency_amount' => $currencyAmount !== null ? -abs($currencyAmount) : ($orig->currency_amount !== null ? -(float) $orig->currency_amount : null),
        'currency_identifier' => $orig->currency_identifier,
        'survey_id' => $orig->survey_id,
        'offer_id' => $orig->offer_id,
        'offer_name' => $orig->offer_name,
        'adslot_id' => $orig->adslot_id,
        'device_id' => $orig->device_id,
        'callback_type' => 'chargeback',
        'status' => 'reversed',
        'raw_payload' => $raw ?: null,
        'is_chargeback' => 1,
        'chargeback_reason' => $reason !== '' ? mb_substr($reason, 0, 255) : null,
        'created_at' => current_time('mysql'),
      ]);
    } catch (\RuntimeException $e) {
      $wpdb->query($wpdb->prepare('UPDATE %i SET status = %s WHERE id = %d', Transactions::t(), $orig->status, $orig->id));
      return false;
    }

    $uid = (int) $orig->user_id;
    ReferralService::reverseCommission($orig);
    if ($orig->status === 'confirmed') {
      Users::adjust($uid, ['balance' => -$reward, 'lifetime_earned' => -$reward]);
    } elseif (in_array($orig->status, ['pending', 'held'], true)) {
      Users::adjust($uid, ['pending_balance' => -$reward, 'lifetime_earned' => -$reward]);
    }
    if ($orig->status !== 'failed') {
      $user = Users::findById($uid);
      if ($user && (float) $user->balance < 0) {
        FraudService::logEvent('negative_balance', $uid, ['balance' => (float) $user->balance, 'transaction' => (int) $orig->id]);
      }
      FraudService::logEvent('chargeback', $uid, ['transaction' => (int) $orig->id, 'reason' => $reason, 'reward_usd' => $reward]);
      if ($orig->survey_id) {
        Surveys::updateRow((int) $orig->survey_id, ['status' => 'charged_back']);
      }
      StatsService::incrementDaily(['chargebacks' => 1, 'reward_usd' => -$reward, 'payout_usd' => -(float) $orig->payout_usd]);
      if ($orig->offer_id) {
        $ctype = $orig->survey_id ? 'survey' : 'offer';
        StatsService::incrementCampaign($orig->network, $ctype, (int) $orig->offer_id, $orig->offer_name, ['chargebacks' => 1, 'reward_usd' => -$reward, 'payout_usd' => -(float) $orig->payout_usd]);
      }
    }
    return true;
  }

  /** Chargebacks that reuse the original id get a distinct ledger key so the unique index holds. */
  private function storedTid(NormalizedPostback $p): string
  {
    $tid = (string) $p->network_transaction_id;
    if ($p->isChargeback && $p->originalTransactionId === $tid) {
      return 'r-' . $tid;
    }
    return $tid;
  }

  /** @return array{0: ?object, 1: ?object} [survey row, offer row] */
  private function resolveCampaign(object $user, NormalizedPostback $p): array
  {
    $survey = null;
    $offer = null;
    if ($p->offer_id) {
      $survey = Surveys::findOneBy(['user_id' => (int) $user->id, 'network' => $p->network, 'network_survey_id' => (int) $p->offer_id]);
    }
    if (!$survey) {
      if (is_numeric($p->custom_5)) {
        $offer = Offers::findById((int) $p->custom_5);
        $offer = $offer && $offer->network === $p->network ? $offer : null;
      }
      if (!$offer && $p->offer_id) {
        $offer = Offers::findOneBy(['network' => $p->network, 'network_offer_id' => (int) $p->offer_id]);
      }
    }
    return [$survey, $offer];
  }

  private function campaignKey(NormalizedPostback $p, ?object $survey, ?object $offer): array
  {
    if ($survey) {
      return ['survey', (int) $survey->network_survey_id, $p->offer_name ?: ($survey->category ?? null)];
    }
    if ($offer) {
      return ['offer', (int) $offer->network_offer_id, $offer->name];
    }
    $isSurvey = ($this->provider->integration_mode ?? '') === 'survey_api' || $p->callback_type === 'survey';
    return [$isSurvey ? 'survey' : 'offer', (int) $p->offer_id, $p->offer_name];
  }

  /** Dry-run variant of the rules pass: evaluates without writing fraud events. */
  private function dryRunRules(FraudDecision $decision, array $userCtx, NormalizedPostback $p, ?object $device, string $ip): FraudDecision
  {
    foreach (\SimpleOfferwall\Models\FraudRules::findAllBy(['scope' => 'postback', 'is_enabled' => 1], 'id ASC') as $rule) {
      if (RuleEvaluator::evaluate($rule->expression, ['user' => $userCtx, 'postback' => $p->toArray(), 'device' => ['is_banned' => $device ? (bool) $device->is_banned : false], 'ip' => $ip])) {
        $decision->escalate((string) $rule->action, (int) $rule->id, (string) $rule->name);
      }
    }
    return $decision;
  }

  /** Hourly cron (§11.5): promote pending past the hold window. */
  public static function promotePending(): int
  {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT id, user_id, reward_usd FROM %i WHERE status = 'pending' AND confirm_after IS NOT NULL AND confirm_after <= %s LIMIT 500", Transactions::t(), current_time('mysql'))) ?: [];
    $n = 0;
    foreach ($rows as $r) {
      if ((int) $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'confirmed' WHERE id = %d AND status = 'pending'", Transactions::t(), $r->id)) === 1) {
        Users::adjust((int) $r->user_id, ['pending_balance' => -(float) $r->reward_usd, 'balance' => (float) $r->reward_usd]);
        ReferralService::commission(Transactions::findById((int) $r->id));
        $n++;
      }
    }
    return $n;
  }

  /** Admin approves a held/pending transaction → confirmed. */
  public static function approve(object $tx): bool
  {
    global $wpdb;
    if ((int) $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'confirmed', hold_reason = NULL WHERE id = %d AND status IN ('held','pending')", Transactions::t(), $tx->id)) !== 1) {
      return false;
    }
    Users::adjust((int) $tx->user_id, ['pending_balance' => -(float) $tx->reward_usd, 'balance' => (float) $tx->reward_usd]);
    ReferralService::commission(Transactions::findById((int) $tx->id));
    AuditService::log('transaction_approved', 'transaction', (int) $tx->id, ['reward_usd' => (float) $tx->reward_usd]);
    return true;
  }
}
