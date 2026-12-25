<?php

namespace SimpleOfferwall\Models;

use SimpleOfferwall\Support\Crypto;

if (!defined('ABSPATH')) {
  exit();
}

/** wp_ow_earn_reward_providers (§5.12) — the networks registry, single source of truth. */
class Providers extends BaseModel
{
  protected $table = 'ow_earn_reward_providers';

  protected static array $jsonColumns = ['postback_param_map', 'ip_whitelist', 'extra_settings'];

  /** Per-request in-memory cache (§5.18). */
  private static ?array $all = null;

  public static function all_(): array
  {
    if (self::$all === null) {
      $rows = self::db()->get_results('SELECT * FROM ' . self::t() . ' ORDER BY sort_order ASC, id ASC') ?: [];
      self::$all = array_map([self::class, 'hydrate'], $rows);
    }
    return self::$all;
  }

  public static function flushCache(): void
  {
    self::$all = null;
  }

  public static function findByCode(string $code): ?object
  {
    foreach (self::all_() as $p) {
      if ($p->code === $code) {
        return $p;
      }
    }
    return null;
  }

  public static function findByProviderHash(string $hash): ?object
  {
    foreach (self::all_() as $p) {
      if (hash_equals((string) $p->provider_hash, $hash)) {
        return $p;
      }
    }
    return null;
  }

  /** @return object[] enabled + configured providers, optionally of given modes */
  public static function enabled(array $modes = []): array
  {
    return array_values(array_filter(self::all_(), fn($p) => (int) $p->is_enabled === 1 && (int) $p->is_configured === 1 && empty($p->archived_at) && (!$modes || in_array($p->integration_mode, $modes, true))));
  }

  /** The network name users see. */
  public static function publicName(object $provider): string
  {
    $name = trim((string) ($provider->public_name ?? ''));
    return $name !== '' ? $name : (string) $provider->display_name;
  }

  public static function credentials(object $provider): array
  {
    return Crypto::decryptArray($provider->credentials_encrypted ?? null);
  }

  public static function generateHash(): string
  {
    $chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
    do {
      $hash = '';
      for ($i = 0; $i < 6; $i++) {
        $hash .= $chars[random_int(0, strlen($chars) - 1)];
      }
      $exists = self::db()->get_var(self::db()->prepare('SELECT 1 FROM ' . self::t() . ' WHERE provider_hash = %s', $hash));
    } while ($exists);
    return $hash;
  }

  public static function updateRow(int $id, array $data): bool
  {
    $data['updated_at'] = current_time('mysql');
    $ok = parent::updateRow($id, $data);
    self::flushCache();
    return $ok;
  }
}
