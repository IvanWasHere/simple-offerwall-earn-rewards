<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\UserOffers;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom table; links and progress must be live

/**
 * Keeps users apart for offerwall_api networks. These return an offer for one user: the tracking link credits
 * that user, and status and task progress are theirs. shared() is what may go into the offers table that all
 * users read; the rest is saved per user and laid over the shared offer again when that user reads it.
 */
class UserOfferService
{
  /** Per-user values shown instead of the shared ones. */
  private const OVERLAY = ['payout', 'payout_base', 'payout_name', 'payout_usd', 'currency_amount', 'reward_usd', 'cpe_instructions', 'cpe_progressbar_percentage'];

  /** Keys of the networks' raw offers that hold a personal link or the user's state. */
  private const RAW_PERSONAL = ['tracking_link', 'tracking_url', 'click_url', 'continue_url', 'impression_url', 'support_url', 'offer_status', 'offer_status_days_left', 'offer_status_expiration_time', 'rewarded_amount', 'cpe_progressbar_percentage'];

  /** A task nobody has worked on yet. */
  private const TASK_RESET = ['completed' => false, 'percentage' => 0, 'status' => 'available', 'streak_progress' => null, 'remaining_time' => null];

  /** The offer without anything that belongs to the user it was fetched for. */
  public static function shared(array $row): array
  {
    $row['tracking_link_tpl'] = ''; // never opened: every user has their own link
    $row['impression_url'] = null;
    $row['support_url'] = null;
    $row['offer_status'] = 'active';
    $row['offer_status_days_left'] = null;
    $row['cpe_progressbar_percentage'] = null;
    $row['cpe_instructions'] = self::resetTasks($row['cpe_instructions'] ?? null);
    if (is_array($row['raw_payload'] ?? null)) {
      $row['raw_payload'] = array_diff_key($row['raw_payload'], array_flip(self::RAW_PERSONAL));
      if (isset($row['raw_payload']['cpe_instructions'])) {
        $row['raw_payload']['cpe_instructions'] = self::resetTasks($row['raw_payload']['cpe_instructions']);
      }
    }
    return $row;
  }

  private static function resetTasks($tasks)
  {
    if (!is_array($tasks)) {
      return $tasks;
    }
    return array_map(fn($t) => is_array($t) ? array_merge($t, array_intersect_key(self::TASK_RESET, $t)) : $t, $tasks);
  }

  /** The user's own part of the offer, as stored in `details`. */
  public static function personal(array $row): array
  {
    $keep = array_merge(self::OVERLAY, ['offer_status', 'offer_status_days_left']);
    return array_filter(array_intersect_key($row, array_flip($keep)), fn($v) => $v !== null);
  }

  /** Lay a user's own values over the shared offer. */
  public static function overlay(array $offer, ?object $own): array
  {
    $details = $own && is_array($own->details) ? $own->details : [];
    return array_merge($offer, array_intersect_key($details, array_flip(self::OVERLAY)));
  }

  /** Save the offers one network returned for one user. @param array[] $rows complete offer rows of that user */
  public static function save(int $userId, string $network, array $rows): void
  {
    global $wpdb;
    $now = current_time('mysql');
    foreach (array_chunk($rows, 50) as $chunk) {
      $args = [UserOffers::t()];
      foreach ($chunk as $row) {
        array_push($args, $userId, $network, (int) $row['network_offer_id'], (string) $row['tracking_link_tpl'], wp_json_encode((object) self::personal($row)), $now, $now);
      }
      $values = implode(', ', array_fill(0, count($chunk), '(%d, %s, %d, %s, %s, %s, %s)'));
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $values is only a list of placeholders, one group per row
      $ok = $wpdb->query($wpdb->prepare("INSERT INTO %i (user_id, network, network_offer_id, click_url, details, created_at, updated_at) VALUES {$values} ON DUPLICATE KEY UPDATE click_url = VALUES(click_url), details = VALUES(details), updated_at = VALUES(updated_at)", ...$args));
      if ($ok === false) {
        throw new \RuntimeException(esc_html('Saving user offers failed: ' . $wpdb->last_error));
      }
    }
  }

  public static function find(int $userId, string $network, int $networkOfferId): ?object
  {
    return UserOffers::findOneBy(['user_id' => $userId, 'network' => $network, 'network_offer_id' => $networkOfferId]);
  }

  /** @return array<string, object> this user's rows, keyed "network:network_offer_id" */
  public static function map(int $userId, array $networkOfferIds): array
  {
    $ids = array_values(array_unique(array_map('intval', $networkOfferIds)));
    $out = [];
    foreach ($ids ? UserOffers::findAllBy(['user_id' => $userId, 'network_offer_id' => $ids], 'id ASC', 5000) : [] as $r) {
      $out[$r->network . ':' . (int) $r->network_offer_id] = $r;
    }
    return $out;
  }

  /** Daily, with the shared offers: rows not returned for this user for N days. */
  public static function prune(): int
  {
    global $wpdb;
    $days = (int) Settings::get('offer_max_age_days', 14);
    return (int) $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE updated_at < %s', UserOffers::t(), simpleofferwall_now("-{$days} days")));
  }

  public static function deleteFor(array $where): void
  {
    global $wpdb;
    $wpdb->delete(UserOffers::t(), $where);
  }
}
