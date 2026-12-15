<?php

namespace SimpleOfferwall\Support;

if (!defined('ABSPATH')) {
  exit();
}

/** Google reCAPTCHA v3 verification (§8.2, Q8). */
class Recaptcha
{
  public static function enabled(): bool
  {
    return Settings::get('recaptcha_site_key') && Settings::get('recaptcha_secret_key');
  }

  public static function passes(?string $token, string $ip): bool
  {
    if (!self::enabled() || !$token) {
      return false;
    }
    $r = (new HttpClient())->post('https://www.google.com/recaptcha/api/siteverify', [
      'secret' => Settings::get('recaptcha_secret_key'),
      'response' => $token,
      'remoteip' => $ip,
    ], [], 5);
    $score = (float) ($r['json']['score'] ?? 0);
    return !empty($r['json']['success']) && $score >= (float) Settings::get('recaptcha_threshold', 0.7);
  }
}
