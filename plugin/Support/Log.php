<?php

namespace SimpleOfferwall\Support;

if (!defined('ABSPATH')) {
  exit();
}

/** Thin wrapper over the WP Bones logger() with a safe fallback. */
class Log
{
  public static function __callStatic($level, $args)
  {
    $message = '[SimpleOfferwall] ' . (string) ($args[0] ?? '');
    $context = $args[1] ?? [];
    if ($context) {
      $message .= ' ' . wp_json_encode($context);
    }
    try {
      if (function_exists('SimpleOfferwall') && SimpleOfferwall()) {
        SimpleOfferwall()->log()->{$level}($message);
        return;
      }
    } catch (\Throwable $e) {
      // fall through
    }
    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- last-resort fallback when the WP Bones logger is unavailable
    error_log($message);
  }
}
