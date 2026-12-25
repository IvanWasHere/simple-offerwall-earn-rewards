<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Support\DeviceDetector;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Pure user-targeting matcher for static_api offers (§10.5.4). Unit-tested.
 * $ctx: country, state, platform, device, is_mac, os_version, browser{name,version}, make, model,
 *       clicked_offer_ids[], clicks_today[offer_id => n], hidden_categories[], hidden_conversion_types[]
 */
class OfferMatcher
{
  public static function matches(array $o, array $ctx): bool
  {
    return self::matchesUser($o, $ctx)
      && self::matchesThisDevice($o, $ctx)
      && self::matchesOsVersion($o, $ctx['platform'] ?? null, $ctx['os_version'] ?? null)
      && self::matchesBrowser($o, $ctx['browser'] ?? null)
      && self::matchesDeviceList($o, $ctx['make'] ?? null, $ctx['model'] ?? null);
  }

  /** Everything that does not depend on the device in use: the user could do this offer, maybe on another device. */
  public static function matchesUser(array $o, array $ctx): bool
  {
    return self::matchesCountry($o, $ctx['country'] ?? null)
      && self::matchesState($o, $ctx['state'] ?? null)
      && !in_array((int) $o['id'], (array) ($ctx['clicked_offer_ids'] ?? []), true)
      && self::notCappedToday($o, (int) (($ctx['clicks_today'] ?? [])[(int) $o['id']] ?? 0))
      && !in_array((string) ($o['category'] ?? ''), (array) ($ctx['hidden_categories'] ?? []), true)
      && !in_array((string) ($o['conversion_type'] ?? ''), (array) ($ctx['hidden_conversion_types'] ?? []), true);
  }

  public static function matchesThisDevice(array $o, array $ctx): bool
  {
    return self::matchesPlatform($o, $ctx['platform'] ?? null)
      && self::matchesDevice($o, $ctx['device'] ?? null, $ctx['is_mac'] ?? null);
  }

  /** @return string[] the kinds of device the offer runs on */
  public static function devicesFor(array $o): array
  {
    $kinds = [
      'android_phone' => ['platform' => 'android', 'device' => 'phone'],
      'android_tablet' => ['platform' => 'android', 'device' => 'tablet'],
      'iphone' => ['platform' => 'ios', 'device' => 'phone'],
      'ipad' => ['platform' => 'ios', 'device' => 'tablet'],
      'windows' => ['platform' => 'desktop', 'device' => 'desktop', 'is_mac' => false],
      'mac' => ['platform' => 'desktop', 'device' => 'desktop', 'is_mac' => true],
    ];
    return array_keys(array_filter($kinds, fn($k) => self::matchesThisDevice($o, $k)));
  }

  public static function matchesCountry(array $o, ?string $country): bool
  {
    $list = array_map('strtoupper', (array) ($o['countries'] ?? []));
    return !$list || ($country && in_array(strtoupper($country), $list, true));
  }

  public static function matchesState(array $o, ?string $state): bool
  {
    $list = array_map('strtoupper', (array) ($o['state_targeting'] ?? []));
    return !$list || $state === null || in_array(strtoupper($state), $list, true);
  }

  public static function matchesPlatform(array $o, ?string $platform): bool
  {
    $list = array_map('strtolower', (array) ($o['platforms'] ?? []));
    if (!$list || !$platform) {
      return true;
    }
    // 'web' offers are available everywhere a browser is
    return in_array($platform, $list, true) || in_array('web', $list, true);
  }

  /** Networks list computers as "desktop" or, like ayeT, as "pc" and "mac". $isMac null = unknown, either fits. */
  public static function matchesDevice(array $o, ?string $device, ?bool $isMac = null): bool
  {
    $list = array_map('strtolower', (array) ($o['devices'] ?? []));
    if (!$list || !$device) {
      return true;
    }
    if ($device === 'desktop') {
      $names = $isMac === null ? ['desktop', 'pc', 'mac'] : ['desktop', $isMac ? 'mac' : 'pc'];
      return (bool) array_intersect($names, $list);
    }
    return in_array($device, $list, true);
  }

  public static function matchesOsVersion(array $o, ?string $platform, ?string $ver): bool
  {
    if ($platform === 'android') {
      return DeviceDetector::versionInRange($ver, $o['min_android_version'] ?? null, $o['max_android_version'] ?? null);
    }
    if ($platform === 'ios') {
      return DeviceDetector::versionInRange($ver, $o['min_ios_version'] ?? null, $o['max_ios_version'] ?? null);
    }
    return true;
  }

  public static function matchesBrowser(array $o, ?array $browser): bool
  {
    $reqs = (array) ($o['browser_requirements'] ?? []);
    if (!$reqs || !$browser) {
      return true;
    }
    foreach ($reqs as $r) {
      if (!is_array($r)) {
        continue;
      }
      if (strtolower((string) ($r['browser'] ?? '')) === $browser['name']
        && DeviceDetector::versionInRange($browser['version'] ?? null, $r['min_version'] ?? null, $r['max_version'] ?? null)) {
        return true;
      }
    }
    return false;
  }

  public static function matchesDeviceList(array $o, ?string $make, ?string $model): bool
  {
    $eq = fn($a, $b) => $a !== null && $b !== null && strcasecmp((string) $a, (string) $b) === 0;
    $white = (array) ($o['devices_whitelist'] ?? []);
    $black = (array) ($o['devices_blacklist'] ?? []);
    foreach ($black as $d) {
      if (is_array($d) && ($eq($d['model'] ?? null, $model) || (!isset($d['model']) && $eq($d['make'] ?? null, $make)))) {
        return false;
      }
    }
    if (!$white) {
      return true;
    }
    if ($model === null && $make === null) {
      return true; // unknown device: don't exclude
    }
    foreach ($white as $d) {
      if (is_array($d) && ($eq($d['model'] ?? null, $model) || (!isset($d['model']) && $eq($d['make'] ?? null, $make)))) {
        return true;
      }
    }
    return false;
  }

  public static function notCappedToday(array $o, int $clicksToday): bool
  {
    $cap = $o['daily_cap'] ?? null;
    return $cap === null || $cap === '' || (int) $cap <= 0 || $clicksToday < (int) $cap;
  }

  public static function sort(array $offers, string $sort): array
  {
    $key = in_array($sort, ['epc', 'reward_usd', 'conversion_time', 'rating'], true) ? $sort : 'epc';
    usort($offers, function ($a, $b) use ($key) {
      $va = (float) ($a[$key] ?? 0);
      $vb = (float) ($b[$key] ?? 0);
      return $key === 'conversion_time' ? $va <=> $vb : $vb <=> $va;
    });
    return $offers;
  }

  /** Substitute {external_identifier} (static_api) or append it (offerwall_api) + custom_1..5 (§10.5.5). */
  public static function buildClickUrl(string $tpl, string $extId, array $custom): string
  {
    $url = str_replace('{external_identifier}', rawurlencode($extId), $tpl, $filled);
    // drop parameters that still hold a placeholder (e.g. gaid={gaid}); external_identifier is added back below
    $url = preg_replace('/(?<=[?&])[^=&#?]+=\{\w+\}(?:&|(?=#|$))/', '', $url);
    $url = rtrim($url, '?&');
    if (!$filled && !preg_match('/[?&]external_identifier=/', $url)) {
      $url .= (str_contains($url, '?') ? '&' : '?') . 'external_identifier=' . rawurlencode($extId);
    }
    $custom = array_filter($custom, fn($v) => $v !== null && $v !== '');
    if ($custom) {
      $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($custom);
    }
    return $url;
  }
}
