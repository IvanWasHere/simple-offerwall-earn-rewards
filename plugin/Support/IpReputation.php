<?php

namespace SimpleOfferwall\Support;

use SimpleOfferwall\Models\Providers;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Layer 2 (§8.2): IP country + VPN/proxy/datacenter detection.
 * Primary: ipapi.co (free); optional ipinfo.io token. Behind Cloudflare the country comes from its header.
 */
class IpReputation
{
  private const VPN_PATTERNS = ['hosting', 'vpn', 'datacenter', 'data center', 'ovh', 'digitalocean', 'amazon', 'google cloud', 'microsoft', 'hetzner', 'linode', 'vultr', 'proxy', 'm247', 'choopa', 'leaseweb'];

  /** @return array{country: ?string, is_vpn: bool, org: ?string} is_vpn is only judged when VPN detection is on */
  public static function lookup(string $ip): array
  {
    $empty = ['country' => null, 'is_vpn' => false, 'org' => null];
    $vpn = (bool) Settings::get('vpn_detection_enabled', false);
    if (!$vpn && !Settings::get('country_detection_enabled', true)) {
      return $empty;
    }
    $cf = $ip === ClientContext::ip() ? self::cloudflareCountry() : null;
    if ($cf && !$vpn) {
      return ['country' => $cf] + $empty; // no outside request needed
    }
    if (!ClientContext::isPublicIp($ip)) {
      // on a developer's own computer the visitor's address is the server's own public one
      return self::isLocalSite() ? ['country' => self::fetch(null)['country']] + $empty : $empty;
    }
    // no outside request before the site has a network, unless VPN detection was turned on
    if (!$vpn && !Providers::enabled()) {
      return $empty;
    }
    $r = self::fetch($ip);
    return ['country' => $cf ?: $r['country'], 'is_vpn' => $vpn && $r['is_vpn'], 'org' => $r['org']];
  }

  /** Ask the lookup service about an IP; null = the address this server uses. Cached 30 days, failures 15 minutes. */
  private static function fetch(?string $ip): array
  {
    $key = 'ow_earn_reward_iprep2_' . ($ip === null ? 'self' : md5($ip));
    $cached = get_transient($key);
    if (is_array($cached)) {
      return $cached;
    }
    $path = $ip === null ? '' : rawurlencode($ip) . '/';
    $http = new HttpClient();
    if (Settings::get('vpn_provider') === 'ipinfo' && Settings::get('ipinfo_token')) {
      $r = $http->get('https://ipinfo.io/' . $path . 'json', ['token' => Settings::get('ipinfo_token')], [], 5)['json'] ?: [];
      $org = (string) ($r['org'] ?? '');
      $country = self::validCountry($r['country'] ?? null);
      $privacy = $r['privacy'] ?? [];
      $isVpn = !empty($privacy['vpn']) || !empty($privacy['proxy']) || !empty($privacy['hosting']) || self::orgLooksLikeVpn($org);
    } else {
      $r = $http->get('https://ipapi.co/' . $path . 'json/', [], ['User-Agent' => 'SimpleOfferwall/1.0'], 5)['json'] ?: [];
      $r = empty($r['error']) ? $r : [];
      $org = trim(($r['org'] ?? '') . ' ' . ($r['asn'] ?? ''));
      $country = self::validCountry($r['country_code'] ?? null);
      $isVpn = self::orgLooksLikeVpn($org);
    }
    $result = ['country' => $country, 'is_vpn' => $isVpn, 'org' => $org ?: null];
    set_transient($key, $result, $country ? 30 * DAY_IN_SECONDS : 15 * MINUTE_IN_SECONDS);
    return $result;
  }

  /** Cloudflare already knows the country. Only trusted when the site is set up to run behind Cloudflare. */
  private static function cloudflareCountry(): ?string
  {
    if (Settings::get('trusted_proxy_header', '') !== 'HTTP_CF_CONNECTING_IP' || empty($_SERVER['HTTP_CF_IPCOUNTRY'])) {
      return null;
    }
    return self::validCountry(sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_CF_IPCOUNTRY'])));
  }

  /** Two letters, without the codes for "unknown" (XX) and Tor (T1). */
  public static function validCountry($code): ?string
  {
    $code = is_string($code) ? strtoupper(trim($code)) : '';
    return preg_match('/^[A-Z]{2}$/', $code) && $code !== 'XX' ? $code : null;
  }

  private static function isLocalSite(): bool
  {
    $host = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
    return wp_get_environment_type() === 'local' || preg_match('/(^|\.)(localhost|test)$/', $host) === 1;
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
