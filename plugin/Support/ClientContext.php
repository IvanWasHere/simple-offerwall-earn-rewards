<?php

namespace SimpleOfferwall\Support;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Request facts about the browser/user: IP, UA, language, client hints.
 */
class ClientContext
{
  public static function ip(): string
  {
    $header = (string) Settings::get('trusted_proxy_header', '');
    if ($header !== '' && !empty($_SERVER[$header])) {
      $ip = trim(explode(',', sanitize_text_field(wp_unslash((string) $_SERVER[$header])))[0]);
      if (filter_var($ip, FILTER_VALIDATE_IP)) {
        return $ip;
      }
    }
    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])) : '0.0.0.0';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
  }

  public static function userAgent(?\WP_REST_Request $req = null): string
  {
    $ua = $req ? (string) $req->get_header('user_agent') : '';
    if ($ua === '') {
      $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_USER_AGENT'])) : '';
    }
    return mb_substr(sanitize_text_field($ua), 0, 255);
  }

  public static function language(?\WP_REST_Request $req = null): string
  {
    $lang = $req ? (string) $req->get_header('accept_language') : '';
    if ($lang === '') {
      $lang = isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_ACCEPT_LANGUAGE'])) : '';
    }
    return mb_substr(sanitize_text_field($lang), 0, 64);
  }

  /** JSON string sent by the SPA in X-Client-Hints (navigator.userAgentData high entropy values). */
  public static function clientHints(?\WP_REST_Request $req = null): ?array
  {
    $raw = $req ? (string) $req->get_header('x_client_hints') : '';
    if ($raw === '') {
      return null;
    }
    $data = json_decode(wp_unslash($raw), true);
    return is_array($data) ? $data : null;
  }

  public static function isPublicIp(string $ip): bool
  {
    return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
  }
}
