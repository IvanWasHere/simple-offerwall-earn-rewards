<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\ShoutboxMessages;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; the chat feed and rate limits must be read live

/** Public chat with earned posting privileges (§5.17, §14.9). */
class ShoutboxService
{
  /**
   * Pure eligibility math (unit-tested). ≥ semantics on both thresholds.
   * @return array{ok: bool, days_left: int, earned_left: float, muted_until: ?string, reason: ?string}
   */
  public static function eligibility(object $u, int $minDays, float $minEarned, int $nowTs): array
  {
    $ageDays = (int) floor(($nowTs - strtotime((string) $u->created_at)) / 86400);
    $daysLeft = max(0, $minDays - $ageDays);
    $earnedLeft = max(0.0, round($minEarned - (float) $u->lifetime_earned, 2));
    $muted = $u->shoutbox_muted_until && strtotime((string) $u->shoutbox_muted_until) > $nowTs ? (string) $u->shoutbox_muted_until : null;
    $reason = null;
    if ($u->status !== 'active') {
      $reason = 'banned';
    } elseif ($muted) {
      $reason = 'muted';
    } elseif ($daysLeft > 0 || $earnedLeft > 0) {
      $reason = 'threshold';
    }
    return ['ok' => $reason === null, 'days_left' => $daysLeft, 'earned_left' => $earnedLeft, 'muted_until' => $muted, 'reason' => $reason];
  }

  public static function canPost(object $u): array
  {
    return self::eligibility($u, (int) Settings::get('shoutbox_min_days', 7), (float) Settings::get('shoutbox_min_lifetime_earned_usd', 5), current_time('timestamp'));
  }

  /** Replacement for every prohibited word. */
  public const CENSOR = 'xxx';

  /** Filter text: trim, block/strip URLs, censor prohibited words as "xxx". Pure. */
  public static function filter(string $msg, bool $blockUrls, array $words): string
  {
    $msg = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($msg)));
    if ($blockUrls) {
      $msg = trim(preg_replace('#\b(?:https?://|www\.)\S+|\b[a-z0-9-]+\.(?:com|net|org|io|ru|xyz|info|biz|co|me|gg|ly)\b\S*#iu', '[link removed]', $msg));
    }
    foreach ($words as $w) {
      $w = trim((string) $w);
      if ($w !== '') {
        // whole words/phrases, case-insensitive, Unicode-aware (letters/digits around it don't match)
        $msg = preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '(?![\p{L}\p{N}])/iu', self::CENSOR, $msg);
      }
    }
    return $msg;
  }

  public static function feed(?int $before, int $limit, bool $admin = false, ?int $userId = null, bool $includeHidden = false): array
  {
    global $wpdb;
    $limit = max(1, min(100, $limit));
    // optional filters are folded into constant conditions so the whole statement stays a single prepared query
    $showHidden = $admin && $includeHidden ? 1 : 0;
    $before = (int) $before;
    $filterUser = $admin && $userId ? (int) $userId : 0;
    $rows = $wpdb->get_results($wpdb->prepare(
      'SELECT m.*, u.email, u.display_name FROM %i m LEFT JOIN %i u ON u.id = m.user_id WHERE (%d = 1 OR m.is_hidden = 0) AND (%d = 0 OR m.id < %d) AND (%d = 0 OR m.user_id = %d) ORDER BY m.id DESC LIMIT %d',
      ShoutboxMessages::t(),
      Users::t(),
      $showHidden,
      $before,
      $before,
      $filterUser,
      $filterUser,
      $limit
    )) ?: [];
    $out = [];
    foreach ($rows as $r) {
      $item = [
        'id' => (int) $r->id,
        // username shown in chat (display name or "User #id"); the email is never sent to users
        'sender_name' => Users::chatName($r, (int) $r->user_id),
        'sender_masked' => Users::chatName($r, (int) $r->user_id),
        'sender_color' => Users::avatarColor((int) $r->user_id),
        'message' => $r->message,
        'created_at' => $r->created_at,
      ];
      if ($admin) {
        $item += ['user_id' => (int) $r->user_id, 'email' => $r->email, 'is_hidden' => (bool) $r->is_hidden, 'hidden_by' => $r->hidden_by ? (int) $r->hidden_by : null, 'hidden_at' => $r->hidden_at];
      }
      $out[] = $item;
    }
    return $out;
  }

  public static function post(object $user, string $message): array
  {
    if (!Settings::get('shoutbox_enabled', true)) {
      throw new ApiException('ow_earn_reward_shoutbox_disabled', esc_html__('The chat is disabled.', 'simple-offerwall-earn-rewards'), 403);
    }
    $elig = self::canPost($user);
    if (!$elig['ok']) {
      if ($elig['reason'] === 'muted') {
        FraudService::logEvent('shoutbox_muted', (int) $user->id, ['attempt' => true], 'info');
      }
      // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the 4th argument is structured eligibility data for the JSON error payload, not output
      throw new ApiException('ow_earn_reward_not_eligible', $elig['reason'] === 'muted' ? esc_html__('You are muted in the chat.', 'simple-offerwall-earn-rewards') : esc_html__('You cannot post in the chat yet.', 'simple-offerwall-earn-rewards'), 403, ['eligibility' => $elig]);
    }
    $max = (int) Settings::get('shoutbox_max_length', 280);
    $raw = trim($message);
    if ($raw === '' || mb_strlen($raw) > $max) {
      /* translators: %d: maximum message length in characters */
      throw new ApiException('ow_earn_reward_invalid_message', sprintf(esc_html__('Messages must be 1–%d characters.', 'simple-offerwall-earn-rewards'), (int) $max), 422);
    }
    $clean = self::filter($raw, (bool) Settings::get('shoutbox_block_urls', true), (array) Settings::get('shoutbox_profanity_list', []));
    if ($clean === '' || $clean === '[link removed]') {
      throw new ApiException('ow_earn_reward_invalid_message', esc_html__('Links are not allowed in the chat.', 'simple-offerwall-earn-rewards'), 422);
    }
    global $wpdb;
    $count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE user_id = %d AND created_at >= %s', ShoutboxMessages::t(), $user->id, simpleofferwall_now('-1 hour')));
    $rate = (int) Settings::get('shoutbox_rate_per_hour', 10);
    if ($count >= $rate) {
      FraudService::logEvent('shoutbox_rate_limited', (int) $user->id, ['count' => $count, 'limit' => $rate], 'info');
      throw new ApiException('ow_earn_reward_rate_limited', esc_html__('You are posting too fast. Please wait a bit.', 'simple-offerwall-earn-rewards'), 429);
    }
    $id = ShoutboxMessages::insertRow(['user_id' => (int) $user->id, 'message' => mb_substr($clean, 0, 280), 'is_hidden' => 0, 'created_at' => current_time('mysql')]);
    StatsService::incrementDaily(['shoutbox_messages' => 1]);
    return self::feed($id + 1, 1)[0] ?? ['id' => $id, 'message' => $clean];
  }

  public static function setHidden(int $id, bool $hidden): void
  {
    $m = ShoutboxMessages::findById($id) ?? throw new ApiException('ow_earn_reward_not_found', 'Message not found', 404);
    ShoutboxMessages::updateRow($id, $hidden ? ['is_hidden' => 1, 'hidden_by' => \SimpleOfferwall\Support\AdminGate::actorId(), 'hidden_at' => current_time('mysql')] : ['is_hidden' => 0, 'hidden_by' => null, 'hidden_at' => null]);
    AuditService::log($hidden ? 'shoutbox_hide' : 'shoutbox_unhide', 'shoutbox_message', $id, ['user_id' => (int) $m->user_id, 'message' => $m->message]);
    if ($hidden) {
      FraudService::logEvent('shoutbox_hidden', (int) $m->user_id, ['message_id' => $id, 'message' => $m->message], 'info');
    }
  }

  public static function prune(): int
  {
    global $wpdb;
    return (int) $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE created_at < %s', ShoutboxMessages::t(), simpleofferwall_now('-12 months')));
  }
}
