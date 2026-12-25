<?php

namespace SimpleOfferwall\Support;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Lightweight UA + client-hints parsing for offer targeting (§10.5.4) and the
 * ayeT-Studios `targeting` parameter. Pure functions, unit-tested.
 */
class DeviceDetector
{
  /** android | ios | desktop */
  public static function platform(string $ua, ?array $hints = null): string
  {
    $hp = strtolower((string) ($hints['platform'] ?? ''));
    if ($hp === 'android') {
      return 'android';
    }
    if (in_array($hp, ['ios', 'ipados'], true)) {
      return 'ios';
    }
    if (preg_match('/android/i', $ua)) {
      return 'android';
    }
    if (preg_match('/iphone|ipad|ipod/i', $ua)) {
      return 'ios';
    }
    return 'desktop';
  }

  /** phone | tablet | desktop */
  public static function deviceType(string $ua, ?array $hints = null): string
  {
    if (isset($hints['mobile']) && $hints['mobile'] === true) {
      return 'phone';
    }
    // iPads send a Mac user agent; the portal names them in the hints
    if (strtolower((string) ($hints['platform'] ?? '')) === 'ipados' || preg_match('/ipad|tablet/i', $ua) || (preg_match('/android/i', $ua) && !preg_match('/mobile/i', $ua))) {
      return 'tablet';
    }
    if (preg_match('/mobile|iphone|ipod|android/i', $ua)) {
      return 'phone';
    }
    return 'desktop';
  }

  public static function isMac(string $ua, ?array $hints = null): bool
  {
    $hp = strtolower((string) ($hints['platform'] ?? ''));
    return $hp !== '' ? in_array($hp, ['macos', 'mac os x'], true) : (bool) preg_match('/macintosh/i', $ua);
  }

  /** ayeT-Studios targeting enum: desktop / android_phone / android_tablet / ios_phone / ios_tablet */
  public static function ayetTargeting(string $ua, ?array $hints = null): string
  {
    $platform = self::platform($ua, $hints);
    if ($platform === 'desktop') {
      return 'desktop';
    }
    $type = self::deviceType($ua, $hints) === 'tablet' ? 'tablet' : 'phone';
    return "{$platform}_{$type}";
  }

  public static function osVersion(string $ua, ?array $hints = null): ?string
  {
    if (!empty($hints['platformVersion'])) {
      return (string) $hints['platformVersion'];
    }
    if (preg_match('/Android\s([\d.]+)/i', $ua, $m)) {
      return $m[1];
    }
    if (preg_match('/OS\s(\d+[_\d]*)\slike Mac OS X/i', $ua, $m)) {
      return str_replace('_', '.', $m[1]);
    }
    return null;
  }

  /** ['name' => 'chrome', 'version' => '120.0'] */
  public static function browser(string $ua): array
  {
    $map = [
      'edge' => '/Edg(?:e|A|iOS)?\/([\d.]+)/',
      'opera' => '/OPR\/([\d.]+)/',
      'samsung' => '/SamsungBrowser\/([\d.]+)/',
      'firefox' => '/(?:Firefox|FxiOS)\/([\d.]+)/',
      'chrome' => '/(?:Chrome|CriOS)\/([\d.]+)/',
      'safari' => '/Version\/([\d.]+).*Safari/',
    ];
    foreach ($map as $name => $re) {
      if (preg_match($re, $ua, $m)) {
        return ['name' => $name, 'version' => $m[1]];
      }
    }
    return ['name' => 'other', 'version' => null];
  }

  /** Inclusive version range check; null bounds are open. */
  public static function versionInRange(?string $version, ?string $min, ?string $max): bool
  {
    if ($version === null || $version === '') {
      return true; // unknown → do not exclude
    }
    if ($min !== null && $min !== '' && version_compare($version, $min, '<')) {
      return false;
    }
    if ($max !== null && $max !== '' && version_compare($version, $max, '>')) {
      return false;
    }
    return true;
  }
}
