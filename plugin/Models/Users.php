<?php

namespace SimpleOfferwall\Models;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_users (§5.1) — the GPT portal user, independent of wp_users. */
class Users extends BaseModel
{
  protected $table = 'ow_earn_reward_users';

  public static function findByEmail(string $email): ?object
  {
    return self::findOneBy(['email_normalized' => self::normalizeEmail($email)]);
  }

  public static function findByExternalIdentifier(string $extId): ?object
  {
    return self::findOneBy(['external_identifier' => $extId]);
  }

  public static function normalizeEmail(string $email): string
  {
    return strtolower(trim($email));
  }

  /** Atomic balance arithmetic — never read-modify-write. */
  public static function adjust(int $id, array $deltas): void
  {
    $allowed = ['balance', 'pending_balance', 'lifetime_earned', 'lifetime_paid_out'];
    $sets = [];
    $args = [];
    foreach ($deltas as $col => $delta) {
      if (!in_array($col, $allowed, true) || (float) $delta == 0.0) {
        continue;
      }
      $sets[] = "{$col} = {$col} + %f";
      $args[] = (float) $delta;
    }
    if (!$sets) {
      return;
    }
    $args[] = current_time('mysql');
    $args[] = $id;
    self::db()->query(self::db()->prepare('UPDATE ' . self::t() . ' SET ' . implode(', ', $sets) . ', updated_at = %s WHERE id = %d', ...$args));
  }

  /**
   * Deduct from balance only if enough is available (payout escrow). Returns true on success.
   */
  public static function deductIfAvailable(int $id, float $amount): bool
  {
    $affected = self::db()->query(self::db()->prepare(
      'UPDATE ' . self::t() . ' SET balance = balance - %f, updated_at = %s WHERE id = %d AND balance >= %f',
      $amount,
      current_time('mysql'),
      $id,
      $amount
    ));
    return (int) $affected === 1;
  }

  /** Public, safe projection for the SPA. */
  public static function toPublic(object $u): array
  {
    return [
      'id' => (int) $u->id,
      'email' => $u->email,
      'display_name' => $u->display_name ?? null,
      'public_name' => self::publicName($u, false),
      'profile_public' => (bool) ($u->profile_public ?? 1),
      'avatar_color' => self::avatarColor((int) $u->id),
      'status' => $u->status,
      'balance' => round((float) $u->balance, 4),
      'pending_balance' => round((float) $u->pending_balance, 4),
      'lifetime_earned' => round((float) $u->lifetime_earned, 4),
      'lifetime_paid_out' => round((float) $u->lifetime_paid_out, 4),
      'country_code' => $u->country_code,
      'payout_method' => $u->payout_method,
      'payout_address' => $u->payout_address,
      'profile_completed' => !empty($u->profile_completed_at),
      'created_at' => $u->created_at,
      'last_login_at' => $u->last_login_at,
      'payout_available_at' => self::payoutAvailableAt($u),
    ];
  }

  /**
   * When a new account may request its first payout (Settings → Payouts → min account age), in the same
   * site-local 'Y-m-d H:i:s' format as created_at; null once the account is old enough.
   */
  public static function payoutAvailableAt(object $u): ?string
  {
    $minAge = (int) \SimpleOfferwall\Support\Settings::get('payout_min_account_age_days', 7);
    if ($minAge <= 0 || self::ageDays($u) >= $minAge) {
      return null;
    }
    return gmdate('Y-m-d H:i:s', strtotime((string) $u->created_at . ' UTC') + $minAge * DAY_IN_SECONDS);
  }

  /** Name shown to other users: display name, else masked email; private profiles stay anonymous. */
  public static function publicName(object $u, bool $respectPrivacy = true): string
  {
    if ($respectPrivacy && isset($u->profile_public) && (int) $u->profile_public === 0) {
      return 'Anonymous';
    }
    $name = trim((string) ($u->display_name ?? ''));
    if ($name !== '') {
      return $name;
    }
    // own view: masked email; public view (ticker, leaderboard): neutral handle
    return $respectPrivacy ? 'User #' . (int) ($u->user_id ?? $u->id) : self::maskEmail((string) $u->email);
  }

  /** Chat username: the display name, else "User #id" — never the email. */
  public static function chatName(object $u, ?int $id = null): string
  {
    $name = trim((string) ($u->display_name ?? ''));
    return $name !== '' ? $name : 'User #' . (int) ($id ?? $u->id);
  }

  /** jo***n@gmail.com — never the raw address (§5.17). */
  public static function maskEmail(string $email): string
  {
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    $len = mb_strlen($local);
    if ($len <= 2) {
      $masked = mb_substr($local, 0, 1) . '***';
    } else {
      $masked = mb_substr($local, 0, 2) . '***' . mb_substr($local, -1);
    }
    return $masked . ($domain !== '' ? '@' . $domain : '');
  }

  /** Stable avatar color derived from the user id (hash → hue). */
  public static function avatarColor(int $userId): string
  {
    $hue = hexdec(substr(md5('sow-avatar-' . $userId), 0, 6)) % 360;
    return "hsl({$hue}, 65%, 50%)";
  }

  public static function ageDays(object $u): int
  {
    $created = strtotime((string) $u->created_at);
    return (int) floor((current_time('timestamp') - $created) / DAY_IN_SECONDS);
  }
}
