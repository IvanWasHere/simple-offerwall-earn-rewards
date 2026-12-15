<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\OfferImpressions;
use SimpleOfferwall\Models\Offers;
use SimpleOfferwall\Models\Providers;
use SimpleOfferwall\Network\Dto\OfferRow;
use SimpleOfferwall\Network\Parsers\AyetstudiosOfferwallApiParser;
use SimpleOfferwall\Network\Parsers\AyetstudiosStaticApiParser;
use SimpleOfferwall\Network\Parsers\OfferParserInterface;
use SimpleOfferwall\Support\Log;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

/** static_api catalog refresh (§10.5.3). */
class OfferCatalogService
{
  public static function parsers(): array
  {
    // adapter key => parser class; adapters provide their own parser, this filter overrides it
    return (array) apply_filters('simpleofferwall_offer_parsers', []);
  }

  public static function parserFor(string $network): ?OfferParserInterface
  {
    $class = self::parsers()[$network] ?? null;
    return $class && class_exists($class) ? new $class() : null;
  }

  /** Cron entry: refresh every due static_api provider. */
  public static function refreshDue(): void
  {
    foreach (Providers::enabled(['static_api']) as $p) {
      $interval = max(300, (int) ($p->catalog_refresh_interval_sec ?: 600));
      if ($p->last_refresh_at && strtotime($p->last_refresh_at) + $interval > current_time('timestamp') + 30) {
        continue;
      }
      self::refresh($p->code);
    }
  }

  /**
   * @param callable(string): void|null $log optional progress reporter (CLI); silent when null
   * @return array{ok: bool, count: int, expired: int, error: ?string}
   */
  public static function refresh(string $code, ?callable $log = null): array
  {
    $log ??= static fn(string $m) => null;
    $started = microtime(true);
    $provider = Providers::findByCode($code);
    $log($provider ? "Network {$code}: {$provider->display_name} (mode {$provider->integration_mode}, adapter {$provider->adapter_class})" : "Network {$code}: not found");
    $adapter = $provider ? NetworkRegistry::instantiate($provider) : null;
    // the adapter knows its API's JSON structure; the filter can override per adapter key
    $parser = $adapter ? (self::parserFor((string) $provider->adapter_class) ?? $adapter->getOfferParser()) : null;
    if (!$provider || !$adapter || !$parser) {
      $log('Aborted: provider, adapter or parser missing');
      return ['ok' => false, 'count' => 0, 'expired' => 0, 'error' => 'provider, adapter or parser missing'];
    }
    $log('Parser: ' . get_class($parser));
    try {
      $adslot = $adapter->getAdslot();
      $log("Fetching catalog for adslot {$adslot}…");
      $t = microtime(true);
      $raw = $adapter->fetchOfferCatalog();
      $log(sprintf('Fetched %d raw offers in %.2fs', count($raw), microtime(true) - $t));
      $share = RewardCalculator::sharePct($provider, (float) Settings::get('reward_share_pct', 70));
      $log("Reward share: {$share}%");
      $seen = [];
      $count = 0;
      $skipped = 0;
      foreach ($raw as $r) {
        $row = $parser->parseOffer($r, $adslot);
        if ((int) $row['network_offer_id'] <= 0 || $row['tracking_link_tpl'] === '') {
          $skipped++;
          $log(sprintf('  skip  #%s %s (missing offer id or tracking link)', $row['network_offer_id'] ?? '?', $row['name'] ?? ''));
          continue;
        }
        $row['network'] = $code;
        $row['reward_usd'] = RewardCalculator::rewardUsd($provider, (float) ($row['payout_usd'] ?? 0), $row['currency_amount'] !== null ? (float) $row['currency_amount'] : null, (float) Settings::get('reward_share_pct', 70));
        self::upsert($row);
        $seen[] = (int) $row['network_offer_id'];
        $count++;
        $log(sprintf('  saved #%d %s — payout $%.4f, reward $%.4f', $row['network_offer_id'], mb_strimwidth((string) ($row['name'] ?? ''), 0, 60, '…'), (float) ($row['payout_usd'] ?? 0), (float) $row['reward_usd']));
      }
      $expired = self::markGoneAsExpired($code, $adslot, $seen);
      $log("Marked {$expired} offers no longer returned as expired");
      Providers::updateRow((int) $provider->id, ['last_refresh_at' => current_time('mysql'), 'last_refresh_count' => $count, 'last_error' => null, 'last_error_at' => null]);
      $log(sprintf('Done: %d saved, %d skipped, %d expired in %.2fs', $count, $skipped, $expired, microtime(true) - $started));
      return ['ok' => true, 'count' => $count, 'expired' => $expired, 'error' => null];
    } catch (\Throwable $e) {
      Providers::updateRow((int) $provider->id, ['last_refresh_at' => current_time('mysql'), 'last_error' => $e->getMessage(), 'last_error_at' => current_time('mysql')]);
      Log::error("catalog refresh {$code}: " . $e->getMessage());
      $log('Failed: ' . $e->getMessage());
      return ['ok' => false, 'count' => 0, 'expired' => 0, 'error' => $e->getMessage()];
    }
  }

  /** INSERT … ON DUPLICATE KEY UPDATE on uniq(network, network_offer_id). */
  public static function upsert(OfferRow $row): void
  {
    global $wpdb;
    $data = $row->toArray();
    $now = current_time('mysql');
    foreach (['screenshots', 'platforms', 'devices', 'countries', 'state_targeting', 'browser_requirements', 'devices_whitelist', 'devices_blacklist', 'tags', 'i18n', 'cpe_instructions', 'tasks', 'kpi', 'raw_payload'] as $j) {
      if ($data[$j] !== null && !is_string($data[$j])) {
        $data[$j] = wp_json_encode($data[$j]);
      }
    }
    foreach (['platforms', 'devices', 'countries'] as $req) {
      $data[$req] = $data[$req] ?? '[]';
    }
    $data['offer_status'] = $data['offer_status'] ?: 'active';
    $data['last_refreshed_at'] = $now;
    $data = array_filter($data, fn($v) => $v !== null);
    $cols = array_keys($data);
    $insertCols = array_merge($cols, ['first_seen_at']);
    $values = array_merge(array_values($data), [$now]);
    $updates = implode(', ', array_map(fn($c) => "`{$c}` = VALUES(`{$c}`)", array_diff($cols, ['network', 'network_offer_id'])));
    $placeholders = implode(', ', array_fill(0, count($values), '%s'));
    $sql = 'INSERT INTO ' . Offers::t() . ' (`' . implode('`, `', $insertCols) . "`) VALUES ({$placeholders}) ON DUPLICATE KEY UPDATE {$updates}";
    $wpdb->query($wpdb->prepare($sql, ...$values));
  }

  public static function markGoneAsExpired(string $network, int $adslot, array $seenIds): int
  {
    global $wpdb;
    $sql = "UPDATE " . Offers::t() . " SET offer_status = 'expired' WHERE network = %s AND adslot_id = %d AND offer_status IN ('active','new')";
    $args = [$network, $adslot];
    if ($seenIds) {
      $sql .= ' AND network_offer_id NOT IN (' . implode(',', array_fill(0, count($seenIds), '%d')) . ')';
      $args = array_merge($args, $seenIds);
    }
    return (int) $wpdb->query($wpdb->prepare($sql, ...$args));
  }

  /** Daily: end_date passed → ended; not refreshed for N days → deleted. */
  public static function expireOld(): array
  {
    global $wpdb;
    $ended = (int) $wpdb->query($wpdb->prepare("UPDATE " . Offers::t() . " SET offer_status = 'ended' WHERE end_date IS NOT NULL AND end_date < %s AND offer_status <> 'ended'", current_time('mysql')));
    $days = (int) Settings::get('offer_max_age_days', 14);
    $deleted = (int) $wpdb->query($wpdb->prepare('DELETE FROM ' . Offers::t() . ' WHERE last_refreshed_at < %s', sow_now("-{$days} days")));
    return ['ended' => $ended, 'deleted' => $deleted];
  }

  public static function pruneImpressions(): int
  {
    global $wpdb;
    return (int) $wpdb->query($wpdb->prepare('DELETE FROM ' . OfferImpressions::t() . ' WHERE created_at < %s', sow_now('-90 days')));
  }
}
