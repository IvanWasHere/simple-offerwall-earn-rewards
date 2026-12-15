<?php

namespace SimpleOfferwall\Support;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The canonical external identifier `<prefix>-<user_id>` (§2.2).
 */
final class ExternalIdentifier
{
  public static function prefix(): string
  {
    return (string) Settings::get('external_identifier_prefix', 'sowpl');
  }

  public static function forUserId(int $userId, ?string $prefix = null): string
  {
    return ($prefix ?? self::prefix()) . '-' . $userId;
  }

  public static function forUser(object $user): string
  {
    return self::forUserId((int) $user->id);
  }

  public static function parse(string $extId, ?string $prefix = null): ?int
  {
    $prefix = $prefix ?? self::prefix();
    if (!str_starts_with($extId, $prefix . '-')) {
      return null;
    }
    $id = substr($extId, strlen($prefix) + 1);
    return ctype_digit($id) && $id !== '' ? (int) $id : null;
  }

  public static function isValidPrefix(string $prefix): bool
  {
    return (bool) preg_match('/^[a-z0-9]{5}$/i', $prefix);
  }
}
