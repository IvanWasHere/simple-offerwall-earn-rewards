<?php

namespace SimpleOfferwall\Support;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Fire-and-forget mail (§5.16): queued as a single WP-cron event so a broken mailer
 * never blocks the request.
 */
class Mailer
{
  public const HOOK = 'ow_earn_reward_send_mail';

  public static function queue(string $to, string $subject, string $body): void
  {
    if (!is_email($to)) {
      return;
    }
    wp_schedule_single_event(time(), self::HOOK, [$to, $subject, $body]);
  }

  public static function send(string $to, string $subject, string $body): void
  {
    try {
      wp_mail($to, $subject, $body);
    } catch (\Throwable $e) {
      Log::error('mail failed: ' . $e->getMessage());
    }
  }

  public static function adminEmail(): string
  {
    return (string) (Settings::get('admin_email') ?: get_option('admin_email'));
  }
}
