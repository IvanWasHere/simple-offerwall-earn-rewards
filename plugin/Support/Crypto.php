<?php

namespace SimpleOfferwall\Support;

use Defuse\Crypto\Crypto as Defuse;
use Defuse\Crypto\Key;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Secrets at rest (§16): Defuse\Crypto with the OW_EARN_REWARD_ENCRYPTION_KEY wp-config constant.
 * Ciphertext is stored base64-encoded raw binary so it fits TEXT/VARBINARY columns safely.
 *
 * If the constant is missing a random key is generated once and kept in wp_options
 * (an admin notice asks the admin to move it into wp-config.php).
 */
class Crypto
{
  public const FALLBACK_OPTION = 'simpleofferwall_fallback_key';

  private static ?Key $key = null;

  public static function usingFallbackKey(): bool
  {
    return !defined('OW_EARN_REWARD_ENCRYPTION_KEY') || !OW_EARN_REWARD_ENCRYPTION_KEY;
  }

  public static function key(): Key
  {
    if (self::$key) {
      return self::$key;
    }
    if (!self::usingFallbackKey()) {
      return self::$key = Key::loadFromAsciiSafeString(OW_EARN_REWARD_ENCRYPTION_KEY);
    }
    $stored = get_option(self::FALLBACK_OPTION);
    if (!$stored) {
      $stored = Key::createNewRandomKey()->saveToAsciiSafeString();
      add_option(self::FALLBACK_OPTION, $stored, '', false);
    }
    return self::$key = Key::loadFromAsciiSafeString($stored);
  }

  public static function encrypt(string $plain): string
  {
    return base64_encode(Defuse::encrypt($plain, self::key(), true));
  }

  public static function decrypt(?string $cipher): ?string
  {
    if ($cipher === null || $cipher === '') {
      return null;
    }
    try {
      return Defuse::decrypt(base64_decode($cipher), self::key(), true);
    } catch (\Throwable $e) {
      Log::error('decrypt failed: ' . $e->getMessage());
      return null;
    }
  }

  public static function encryptArray(array $data): string
  {
    return self::encrypt(wp_json_encode($data));
  }

  public static function decryptArray(?string $cipher): array
  {
    $plain = self::decrypt($cipher);
    $data = $plain ? json_decode($plain, true) : null;
    return is_array($data) ? $data : [];
  }

  /** "abcd1234xyz" → "ab*******yz" */
  public static function mask(?string $value): string
  {
    $value = (string) $value;
    if ($value === '') {
      return '';
    }
    if (strlen($value) <= 4) {
      return str_repeat('*', strlen($value));
    }
    return substr($value, 0, 2) . str_repeat('*', max(4, strlen($value) - 4)) . substr($value, -2);
  }
}
