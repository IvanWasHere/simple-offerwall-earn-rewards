<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_transactions (§5.6) — append-only ledger. */
class Transactions extends BaseModel
{
  protected $table = 'ow_earn_reward_transactions';

  protected static array $jsonColumns = ['raw_payload'];

  public static function findByNetworkTid(string $network, string $tid): ?object
  {
    return self::findOneBy(['network' => $network, 'network_transaction_id' => $tid]);
  }

  public static function existsByNetworkTid(string $network, string $tid): bool
  {
    return (bool) self::db()->get_var(self::db()->prepare('SELECT 1 FROM ' . self::t() . ' WHERE network = %s AND network_transaction_id = %s LIMIT 1', $network, $tid));
  }

  public static function anyExist(): bool
  {
    return (bool) self::db()->get_var('SELECT 1 FROM ' . self::t() . ' LIMIT 1');
  }

  /** Sum of pending rewards credited to a user since a datetime (velocity §8.3/§8.5). */
  public static function pendingSince(int $userId, string $since): float
  {
    return (float) self::db()->get_var(self::db()->prepare(
      "SELECT COALESCE(SUM(reward_usd),0) FROM " . self::t() . " WHERE user_id = %d AND status IN ('pending','held') AND direction = 'in' AND created_at >= %s",
      $userId,
      $since
    ));
  }

  public static function toPublic(object $t): array
  {
    return [
      'id' => (int) $t->id,
      'network' => $t->network,
      'type' => $t->type,
      'direction' => $t->direction,
      'reward_usd' => round((float) $t->reward_usd, 4),
      'offer_id' => $t->offer_id !== null ? (int) $t->offer_id : null,
      'offer_name' => $t->offer_name,
      'callback_type' => $t->callback_type,
      'status' => $t->status,
      'is_chargeback' => (bool) $t->is_chargeback,
      'created_at' => $t->created_at,
    ];
  }
}
