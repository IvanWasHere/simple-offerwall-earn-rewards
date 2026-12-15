<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\Transactions;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

/** Coin ↔ USD helpers and confirmed system credits (bonuses, referrals, prizes). */
class CoinLedger
{
  public static function rate(): float
  {
    return (float) Settings::get('usd_to_currency_rate', 100) ?: 100;
  }

  public static function toUsd(float $coins): float
  {
    return round($coins / self::rate(), 4);
  }

  public static function toCoins(float $usd): int
  {
    return (int) round($usd * self::rate());
  }

  /**
   * Confirmed in-credit that isn't a network conversion. $tid must be unique per network.
   * Returns the transaction id, or null if this tid was already credited (idempotent).
   */
  public static function credit(int $userId, float $usd, string $type, string $network, string $tid, string $label, array $payload = []): ?int
  {
    if (Transactions::existsByNetworkTid($network, $tid)) {
      return null;
    }
    $user = Users::findById($userId);
    if (!$user) {
      return null;
    }
    try {
      $id = Transactions::insertRow([
        'user_id' => $userId,
        'network' => $network,
        'network_transaction_id' => mb_substr($tid, 0, 80),
        'external_identifier' => $user->external_identifier,
        'type' => $type,
        'direction' => $usd >= 0 ? 'in' : 'out',
        'payout_usd' => 0,
        'reward_usd' => round($usd, 4),
        'offer_name' => mb_substr($label, 0, 255),
        'callback_type' => mb_substr($type, 0, 20),
        'status' => 'confirmed',
        'raw_payload' => $payload ?: null,
        'created_at' => current_time('mysql'),
      ]);
    } catch (\RuntimeException $e) {
      return null; // unique key race: already credited
    }
    Users::adjust($userId, ['balance' => $usd, 'lifetime_earned' => $usd]);
    StatsService::incrementDaily(['reward_usd' => $usd]);
    return $id;
  }
}
