<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_user_sessions (§5.3) — self-managed bearer sessions, token stored hashed. */
class UserSessions extends BaseModel
{
  protected $table = 'ow_earn_reward_user_sessions';

  public static function findActiveByTokenHash(string $tokenHash): ?object
  {
    $row = self::db()->get_row(self::db()->prepare(
      'SELECT * FROM ' . self::t() . ' WHERE token_hash = %s AND revoked_at IS NULL AND expires_at > %s LIMIT 1',
      $tokenHash,
      current_time('mysql')
    ));
    return $row ?: null;
  }

  /** Sliding expiry, refreshed on every authenticated call (§7.3). */
  public static function touch(int $id, int $days): void
  {
    $now = current_time('mysql');
    self::db()->update(self::t(), [
      'last_used_at' => $now,
      'expires_at' => gmdate('Y-m-d H:i:s', current_time('timestamp') + $days * DAY_IN_SECONDS),
    ], ['id' => $id]);
  }

  public static function revoke(int $id): void
  {
    self::db()->update(self::t(), ['revoked_at' => current_time('mysql')], ['id' => $id]);
  }

  public static function revokeAllForUser(int $userId): void
  {
    self::db()->query(self::db()->prepare('UPDATE ' . self::t() . ' SET revoked_at = %s WHERE user_id = %d AND revoked_at IS NULL', current_time('mysql'), $userId));
  }

  public static function pruneExpired(): int
  {
    return (int) self::db()->query(self::db()->prepare('DELETE FROM ' . self::t() . ' WHERE expires_at < %s OR (revoked_at IS NOT NULL AND revoked_at < %s)', current_time('mysql'), simpleofferwall_now('-7 days')));
  }
}
