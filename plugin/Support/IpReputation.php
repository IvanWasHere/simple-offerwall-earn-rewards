<?php

namespace SimpleOfferwall\Support;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Layer 2 (§8.2): IP country + VPN/proxy/datacenter detection.
 * Primary: ipapi.co (free); optional ipinfo.io token. Cached 30 days per IP in a transient.
 */
class IpReputation
{
  private const VPN_PATTERNS = ['hosting', 'vpn', 'datacenter', 'data center', 'ovh', 'digitalocean', 'amazon', 'google cloud', 'microsoft', 'hetzner', 'linode', 'vultr', 'proxy', 'm247', 'choopa', 'leaseweb'];

  /** @return array{country: ?string, is_vpn: bool, org: ?string} */
  public static function lookup(string $ip): array
  {
    $empty = ['country' => null, 'is_vpn' => false, 'org' => null];
    if (!ClientContext::isPublicIp($ip) || !Settings::get('vpn_detection_enabled', false)) {
      return $empty;
    }
    $key = 'ow_earn_reward_iprep_' . md5($ip);
    $cached = get_transient($key);
    if (is_array($cached)) {
      return $cached;
    }
    $http = new HttpClient();
    $result = $empty;
    if (Settings::get('vpn_provider') === 'ipinfo' && Settings::get('ipinfo_token')) {
      $r = $http->get('https://ipinfo.io/' . rawurlencode($ip) . '/json', ['token' => Settings::get('ipinfo_token')], [], 5);
      if ($r['json']) {
        $org = (string) ($r['json']['org'] ?? '');
        $privacy = $r['json']['privacy'] ?? [];
        $result = [
          'country' => isset($r['json']['country']) ? strtoupper(substr($r['json']['country'], 0, 2)) : null,
          'is_vpn' => !empty($privacy['vpn']) || !empty($privacy['proxy']) || !empty($privacy['hosting']) || self::orgLooksLikeVpn($org),
          'org' => $org ?: null,
        ];
      }
    } else {
      $r = $http->get('https://ipapi.co/' . rawurlencode($ip) . '/json/', [], ['User-Agent' => 'SimpleOfferwall/1.0'], 5);
      if ($r['json'] && empty($r['json']['error'])) {
        $org = trim(($r['json']['org'] ?? '') . ' ' . ($r['json']['asn'] ?? ''));
        $result = [
          'country' => isset($r['json']['country_code']) ? strtoupper(substr($r['json']['country_code'], 0, 2)) : null,
          'is_vpn' => self::orgLooksLikeVpn($org),
          'org' => $org ?: null,
        ];
      }
    }
    set_transient($key, $result, 30 * DAY_IN_SECONDS);
    return $result;
  }

  public static function orgLooksLikeVpn(string $org): bool
  {
    $org = strtolower($org);
    foreach (self::VPN_PATTERNS as $p) {
      if ($org !== '' && str_contains($org, $p)) {
        return true;
      }
    }
    return false;
  }

  public static function country(string $ip): ?string
  {
    return self::lookup($ip)['country'];
  }

  /** Whether VPN blocking applies to a country (vpn_block_countries: ['*'] = everywhere). */
  public static function vpnBlockApplies(?string $country): bool
  {
    $list = (array) Settings::get('vpn_block_countries', ['*']);
    return in_array('*', $list, true) || ($country && in_array(strtoupper($country), array_map('strtoupper', $list), true));
  }
}
