<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\UserDevices;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; device/IP fraud lookups must reflect live data

/** Layer 1 (§8.1): device + IP log. */
class DeviceService
{
  /** Server-side fingerprint hash from the SPA-provided components (§8.1). */
  public static function fingerprintHash(array $fp): string
  {
    $hints = is_array($fp['client_hints'] ?? null) ? $fp['client_hints'] : (is_array($fp['clientHints'] ?? null) ? $fp['clientHints'] : []);
    return hash('sha256', json_encode([
      'ua' => (string) ($fp['ua'] ?? ''),
      'screen' => (string) ($fp['screen'] ?? ''),
      'tz' => (string) ($fp['tz'] ?? ''),
      'canvas' => (string) ($fp['canvas'] ?? ''),
      'brands' => $hints['brands'] ?? [],
      'platform' => $hints['platform'] ?? '',
      'model' => $hints['model'] ?? '',
    ]));
  }

  /** Other users that used this fingerprint within N days. */
  public static function fingerprintUsedByOthers(string $hash, ?int $exceptUserId, int $days = 30): int
  {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare(
      'SELECT COUNT(DISTINCT user_id) FROM %i WHERE fingerprint_hash = %s AND user_id <> %d AND last_seen_at >= %s',
      UserDevices::t(),
      $hash,
      (int) $exceptUserId,
      simpleofferwall_now("-{$days} days")
    ));
  }

  public static function ipUsedByOthers(string $ip, ?int $exceptUserId, int $days = 30): int
  {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare(
      'SELECT COUNT(DISTINCT user_id) FROM %i WHERE ip = %s AND user_id <> %d AND last_seen_at >= %s',
      UserDevices::t(),
      $ip,
      (int) $exceptUserId,
      simpleofferwall_now("-{$days} days")
    ));
  }

  /**
   * Find or create the device row for (user, fingerprint, ip). Returns [device, isNewDevice, isNewIp].
   */
  public static function record(int $userId, string $fpHash, string $ip, string $ua, ?array $hints, string $language, ?string $country, bool $isVpn, bool $first = false): array
  {
    global $wpdb;
    $now = current_time('mysql');
    $isNewIp = !(bool) $wpdb->get_var($wpdb->prepare('SELECT 1 FROM %i WHERE user_id = %d AND ip = %s LIMIT 1', UserDevices::t(), $userId, $ip));
    $device = UserDevices::findOneBy(['user_id' => $userId, 'fingerprint_hash' => $fpHash, 'ip' => $ip]);
    if ($device) {
      UserDevices::updateRow((int) $device->id, ['last_seen_at' => $now, 'user_agent' => mb_substr($ua, 0, 255)]);
      return [UserDevices::findById((int) $device->id), false, false];
    }
    $isNewDevice = !(bool) $wpdb->get_var($wpdb->prepare('SELECT 1 FROM %i WHERE user_id = %d AND fingerprint_hash = %s LIMIT 1', UserDevices::t(), $userId, $fpHash));
    $id = UserDevices::insertRow([
      'user_id' => $userId,
      'fingerprint_hash' => $fpHash,
      'ip' => $ip,
      'ip_country' => $country,
      'ip_is_vpn' => $isVpn ? 1 : 0,
      'user_agent' => mb_substr($ua ?: 'unknown', 0, 255),
      'client_hints' => $hints ? wp_json_encode($hints) : null,
      'language' => mb_substr($language, 0, 64) ?: null,
      'is_first_device' => $first ? 1 : 0,
      'is_banned' => 0,
      'first_seen_at' => $now,
      'last_seen_at' => $now,
    ]);
    return [UserDevices::findById($id), $isNewDevice, $isNewIp];
  }

  /** Distinct devices (fingerprints) a user logged in from in the last 24h. */
  public static function devicesLast24h(int $userId): int
  {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(DISTINCT fingerprint_hash) FROM %i WHERE user_id = %d AND last_seen_at >= %s', UserDevices::t(), $userId, simpleofferwall_now('-1 day')));
  }

  /** Latest non-banned device of the user (for custom_1). */
  public static function activeDeviceId(int $userId): ?int
  {
    global $wpdb;
    $id = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE user_id = %d AND is_banned = 0 ORDER BY last_seen_at DESC LIMIT 1', UserDevices::t(), $userId));
    return $id ? (int) $id : null;
  }
}
