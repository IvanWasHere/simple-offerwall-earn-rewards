<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\Transactions;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; uniqueness checks and reversals must hit the database directly

/** Referral links, welcome bonus and the % commission on referred users' earnings. */
class ReferralService
{
  public static function generateCode(): string
  {
    global $wpdb;
    do {
      $code = (string) random_int(100000000000, 999999999999) . random_int(1000, 9999);
      $exists = $wpdb->get_var($wpdb->prepare('SELECT 1 FROM %i WHERE referral_code = %s', Users::t(), $code));
    } while ($exists);
    return $code;
  }

  public static function link(object $user): string
  {
    return home_url(Settings::userBase() . '/r/' . rawurlencode((string) $user->referral_code));
  }

  public static function ensureCode(object $user): string
  {
    if (!empty($user->referral_code)) {
      return (string) $user->referral_code;
    }
    $code = self::generateCode();
    Users::updateRow((int) $user->id, ['referral_code' => $code]);
    return $code;
  }

  public static function changeCode(object $user, string $code): string
  {
    $code = trim($code);
    if (!preg_match('/^[A-Za-z0-9_-]{4,40}$/', $code)) {
      throw new ApiException('ow_earn_reward_invalid_code', esc_html__('Use 4–40 letters, digits, dashes or underscores.', 'simple-offerwall-earn-rewards'), 422);
    }
    $other = Users::findOneBy(['referral_code' => $code]);
    if ($other && (int) $other->id !== (int) $user->id) {
      throw new ApiException('ow_earn_reward_code_taken', esc_html__('That referral code is already taken.', 'simple-offerwall-earn-rewards'), 409);
    }
    Users::updateRow((int) $user->id, ['referral_code' => $code]);
    return $code;
  }

  /** On signup: attach the referrer and pay the welcome bonus to the new user. */
  public static function attach(object $newUser, ?string $code, string $ip): void
  {
    $code = trim((string) $code);
    if ($code === '') {
      return;
    }
    $ref = Users::findOneBy(['referral_code' => $code]);
    if (!$ref || (int) $ref->id === (int) $newUser->id || ($ref->role ?? 'user') !== 'user' || $ref->status !== 'active') {
      return;
    }
    // self-referral guard: same signup IP as the referrer's devices
    if (DeviceService::ipUsedByOthers($ip, (int) $newUser->id) > 0 && $ref->signup_ip === $ip) {
      FraudService::logEvent('referral_same_ip', (int) $newUser->id, ['referrer' => (int) $ref->id]);
      return;
    }
    Users::updateRow((int) $newUser->id, ['referred_by' => (int) $ref->id]);
    $coins = (int) Settings::get('referral_welcome_coins', 100);
    if ($coins > 0) {
      CoinLedger::credit((int) $newUser->id, CoinLedger::toUsd($coins), 'bonus', 'bonus', 'welcome-' . $newUser->id, __('Referral welcome bonus', 'simple-offerwall-earn-rewards'));
    }
  }

  /** Commission for the referrer of $userId on a confirmed credit transaction. */
  public static function commission(object $tx): void
  {
    $pct = (float) Settings::get('referral_commission_pct', 10);
    if ($pct <= 0 || $tx->type !== 'credit' || (float) $tx->reward_usd <= 0) {
      return;
    }
    $user = Users::findById((int) $tx->user_id);
    if (!$user || empty($user->referred_by)) {
      return;
    }
    $usd = round((float) $tx->reward_usd * $pct / 100, 4);
    if ($usd <= 0) {
      return;
    }
    /* translators: %s: public name of the referred user */
    $id = CoinLedger::credit((int) $user->referred_by, $usd, 'referral', 'referral', 'ref-' . $tx->id, sprintf(__('Referral commission from %s', 'simple-offerwall-earn-rewards'), Users::publicName($user)), ['referred_user' => (int) $user->id, 'transaction' => (int) $tx->id]);
    if ($id) {
      Users::adjust((int) $user->referred_by, ['referral_earned_usd' => $usd]);
    }
  }

  /** Claw back a commission when its source credit is reversed. */
  public static function reverseCommission(object $origTx): void
  {
    $c = Transactions::findByNetworkTid('referral', 'ref-' . $origTx->id);
    if (!$c || $c->status === 'reversed') {
      return;
    }
    global $wpdb;
    if ((int) $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'reversed' WHERE id = %d AND status <> 'reversed'", Transactions::t(), $c->id)) !== 1) {
      return;
    }
    $usd = (float) $c->reward_usd;
    CoinLedger::credit((int) $c->user_id, -$usd, 'referral', 'referral', 'r-ref-' . $origTx->id, __('Referral commission reversed (chargeback)', 'simple-offerwall-earn-rewards'));
    Users::adjust((int) $c->user_id, ['referral_earned_usd' => -$usd]);
  }

  public static function stats(object $user): array
  {
    global $wpdb;
    return [
      'code' => self::ensureCode($user),
      'link' => self::link(Users::findById((int) $user->id)),
      'users_referred' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE referred_by = %d', Users::t(), $user->id)),
      'total_earned_coins' => CoinLedger::toCoins((float) $user->referral_earned_usd),
      'commission_pct' => (float) Settings::get('referral_commission_pct', 10),
      'welcome_coins' => (int) Settings::get('referral_welcome_coins', 100),
    ];
  }
}
