<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\OfferImpressions;
use SimpleOfferwall\Models\Offers;
use SimpleOfferwall\Models\Providers;
use SimpleOfferwall\Models\Transactions;
use SimpleOfferwall\Network\Dto\OfferListRequest;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\ClientContext;
use SimpleOfferwall\Support\DeviceDetector;
use SimpleOfferwall\Support\ExternalIdentifier;
use SimpleOfferwall\Support\IpReputation;
use SimpleOfferwall\Support\Log;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; click caps and targeting need live data

/**
 * GET /offers and POST /offers/{id}/open (§10.5.4, §10.5.5), plus the iframe/redirect network cards.
 */
class OfferService
{
  public static function userContext(object $user, \WP_REST_Request $req): array
  {
    global $wpdb;
    $ua = ClientContext::userAgent($req);
    $hints = ClientContext::clientHints($req);
    $clicked = array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT DISTINCT offer_id FROM %i WHERE user_id = %d AND event = 'clicked'", OfferImpressions::t(), $user->id)) ?: []);
    $today = current_time('Y-m-d') . ' 00:00:00';
    $capRows = $wpdb->get_results($wpdb->prepare("SELECT offer_id, COUNT(*) n FROM %i WHERE event = 'clicked' AND created_at >= %s GROUP BY offer_id", OfferImpressions::t(), $today)) ?: [];
    $clicksToday = [];
    foreach ($capRows as $r) {
      $clicksToday[(int) $r->offer_id] = (int) $r->n;
    }
    return [
      'country' => $user->country_code ?: IpReputation::country(ClientContext::ip()),
      'state' => null,
      'platform' => DeviceDetector::platform($ua, $hints),
      'device' => DeviceDetector::deviceType($ua, $hints),
      'os_version' => DeviceDetector::osVersion($ua, $hints),
      'browser' => DeviceDetector::browser($ua),
      'make' => null,
      'model' => $hints['model'] ?? null,
      'clicked_offer_ids' => $clicked,
      'clicks_today' => $clicksToday,
      'hidden_categories' => (array) Settings::get('hidden_offer_categories', []),
      'hidden_conversion_types' => (array) Settings::get('hidden_conversion_types', []),
    ];
  }

  public static function listForUser(object $user, \WP_REST_Request $req): array
  {
    $num = min(100, max(1, (int) ($req->get_param('num') ?: 20)));
    $sort = (string) ($req->get_param('sort') ?: 'epc');
    $fNetwork = sanitize_key((string) $req->get_param('network'));
    $fCategory = sanitize_text_field((string) $req->get_param('category'));
    $fType = sanitize_key((string) $req->get_param('conversion_type'));
    $ctx = self::userContext($user, $req);

    // static_api — cached catalog, we target
    $staticCodes = array_map(fn($p) => $p->code, Providers::enabled(['static_api']));
    $offers = [];
    if ($staticCodes) {
      global $wpdb;
      $in = implode(',', array_fill(0, count($staticCodes), '%s'));
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is only a list of %s placeholders
      $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE network IN ({$in}) AND offer_status IN ('active','new') AND (end_date IS NULL OR end_date > %s) LIMIT 20000", Offers::t(), ...array_merge($staticCodes, [current_time('mysql')]))) ?: [];
      foreach ($rows as $row) {
        $o = (array) Offers::hydrate($row);
        if (OfferMatcher::matches($o, $ctx)) {
          $offers[] = self::toSpa($o, 'static_api');
        }
      }
    }

    // offerwall_api — fetched per user (cached 60s) and saved as campaigns in wp_ow_earn_reward_offers;
    // the network already targeted the list, so these rows are shown without our matcher.
    foreach (Providers::enabled(['offerwall_api']) as $p) {
      $key = 'ow_earn_reward_owapi_' . $user->id . '_' . $p->code . '_' . md5($sort);
      $ids = get_transient($key);
      if (!is_array($ids)) {
        $ids = [];
        try {
          $adapter = NetworkRegistry::instantiate($p);
          $hints = ClientContext::clientHints($req);
          $list = $adapter->getOfferList($user, new OfferListRequest(ClientContext::ip(), ClientContext::userAgent($req), ClientContext::language($req), $hints ? wp_json_encode($hints) : null, DeviceService::activeDeviceId((int) $user->id), $sort, $num));
          $share = RewardCalculator::sharePct($p, (float) Settings::get('reward_share_pct', 70));
          foreach ($list as $row) {
            $row = new \SimpleOfferwall\Network\Dto\OfferRow($row);
            $row['network'] = $p->code;
            // links come back personalised for THIS user; the saved campaign must not carry
            // their id — store a placeholder that the click flow fills in for each user (§10.5.5)
            foreach (['tracking_link_tpl', 'impression_url', 'support_url'] as $f) {
              if (!empty($row[$f])) {
                $row[$f] = self::neutralizeLink((string) $row[$f], ExternalIdentifier::forUser($user));
              }
            }
            $row['reward_usd'] = RewardCalculator::rewardUsd($p, (float) ($row['payout_usd'] ?? 0), $row['payout'] !== null ? (float) $row['payout'] : null, (float) Settings::get('reward_share_pct', 70));
            if ((int) $row['network_offer_id'] > 0 && $row['tracking_link_tpl'] !== '') {
              OfferCatalogService::upsert($row);
              $ids[] = (int) $row['network_offer_id'];
            }
          }
          set_transient($key, $ids, 60);
        } catch (\Throwable $e) {
          SurveyService::recordProviderError($p, wp_specialchars_decode($e->getMessage(), ENT_QUOTES));
        }
      }
      if ($ids) {
        global $wpdb;
        $in = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in is only a list of %d placeholders, one per spread $ids value
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE network = %s AND network_offer_id IN ({$in})", Offers::t(), $p->code, ...$ids)) ?: [];
        foreach ($rows as $row) {
          $o = (array) Offers::hydrate($row);
          if (!in_array((int) $o['id'], $ctx['clicked_offer_ids'], true)) {
            $offers[] = self::toSpa($o, 'offerwall_api');
          }
        }
      }
    }

    $offers = array_values(array_filter($offers, function ($o) use ($fNetwork, $fCategory, $fType) {
      return (!$fNetwork || $o['network'] === $fNetwork) && (!$fCategory || $o['category'] === $fCategory) && (!$fType || $o['conversion_type'] === $fType);
    }));
    $offers = array_slice(OfferMatcher::sort($offers, $sort), 0, $num);

    // shown impressions for cached offers (dedup / analytics)
    foreach ($offers as $o) {
      if (is_int($o['id'])) {
        OfferImpressions::insertRow(['user_id' => (int) $user->id, 'offer_id' => $o['id'], 'event' => 'shown', 'device_id' => null, 'ip' => ClientContext::ip(), 'created_at' => current_time('mysql')]);
      }
    }
    return [
      'offers' => $offers,
      'filters' => ['country' => $ctx['country'], 'platform' => $ctx['platform'], 'device' => $ctx['device'], 'sort' => $sort, 'num' => $num],
    ];
  }

  private static function toSpa(array $o, string $mode): array
  {
    $reward = (float) ($o['reward_usd'] ?? 0);
    $currencyAmount = $o['payout'] ?? $o['currency_amount'] ?? null;
    return [
      'id' => is_numeric($o['id'] ?? null) ? (int) $o['id'] : $o['id'],
      'source' => $mode,
      'network' => $o['network'],
      'network_offer_id' => (int) $o['network_offer_id'],
      'name' => (string) $o['name'],
      'description' => (string) ($o['description'] ?? ''),
      'icon' => $o['icon'] ?? null,
      'category' => $o['category'] ?? null,
      'conversion_type' => $o['conversion_type'] ?? null,
      'conversion_time' => isset($o['conversion_time']) ? (int) $o['conversion_time'] : null,
      'platforms' => (array) ($o['platforms'] ?? []),
      'reward_usd' => $reward,
      'payout_usd' => isset($o['payout_usd']) ? (float) $o['payout_usd'] : null,
      'reward_display' => $reward > 0
        ? number_format(Settings::toCurrency($reward), 0) . ' ' . Settings::get('currency_name_plural')
        : ($o['payout_name'] ?? ($currencyAmount !== null ? $currencyAmount . ' ' . ($o['currency_name'] ?? '') : '')),
      'epc' => isset($o['epc']) ? (float) $o['epc'] : null,
      'rating' => $o['rating'] ?? null,
      'tasks' => $o['tasks'] ?? $o['cpe_instructions'] ?? null,
      'instructions' => $o['conversion_instructions_short'] ?? null,
    ];
  }

  /** Replace a user's external identifier (raw or URL-encoded) with the {external_identifier} placeholder. */
  public static function neutralizeLink(string $url, string $extId): string
  {
    return str_replace([rawurlencode($extId), urlencode($extId), $extId], '{external_identifier}', $url);
  }

  /** §10.5.5 — offer ids are wp_ow_earn_reward_offers.id for both static_api and offerwall_api campaigns. */
  public static function open(object $user, string $offerId, \WP_REST_Request $req): array
  {
    $deviceId = DeviceService::activeDeviceId((int) $user->id);
    $extId = ExternalIdentifier::forUser($user);

    $offer = ctype_digit($offerId) ? Offers::findById((int) $offerId) : null;
    if (!$offer || !in_array($offer->offer_status, ['active', 'new'], true)) {
      throw new ApiException('ow_earn_reward_not_found', esc_html__('This offer is no longer available.', 'simple-offerwall-earn-rewards'), 404);
    }
    $provider = Providers::findByCode($offer->network);
    if (!$provider || !(int) $provider->is_enabled) {
      throw new ApiException('ow_earn_reward_not_found', esc_html__('This offer is no longer available.', 'simple-offerwall-earn-rewards'), 404);
    }
    $o = (array) $offer;
    if (!OfferMatcher::notCappedToday($o, self::clicksToday((int) $offer->id))) {
      throw new ApiException('ow_earn_reward_capped', esc_html__('This offer reached its daily cap. Try again tomorrow.', 'simple-offerwall-earn-rewards'), 410);
    }
    $custom = [
      'custom_1' => $deviceId,
      'custom_2' => (int) $user->id,
      'custom_3' => (int) $offer->adslot_id,
      'custom_4' => (int) $offer->network_offer_id,
      'custom_5' => (int) $offer->id,
    ];
    // adapters with per-user tracking links fetch a fresh one for this user; others use the saved template
    try {
      $adapter = NetworkRegistry::instantiate($provider);
      $url = $adapter ? $adapter->resolveClickUrl($user, $offer, $custom) : null;
    } catch (\Throwable $e) {
      SurveyService::recordProviderError($provider, wp_specialchars_decode($e->getMessage(), ENT_QUOTES));
      throw new ApiException('ow_earn_reward_offer_unavailable', esc_html__('This offer could not be opened right now. Please try again.', 'simple-offerwall-earn-rewards'), 503);
    }
    $url = $url ?? OfferMatcher::buildClickUrl((string) $offer->tracking_link_tpl, $extId, $custom);
    OfferImpressions::insertRow(['user_id' => (int) $user->id, 'offer_id' => (int) $offer->id, 'event' => 'clicked', 'device_id' => $deviceId, 'ip' => ClientContext::ip(), 'created_at' => current_time('mysql')]);
    FraudService::logEvent('offer_clicked', (int) $user->id, ['offer_id' => (int) $offer->id], 'info', null, $deviceId);
    StatsService::incrementDaily(['clicks' => 1]);
    StatsService::incrementCampaign($offer->network, 'offer', (int) $offer->network_offer_id, $offer->name, ['clicks' => 1]);
    return ['redirect_url' => $url];
  }

  /**
   * "My tasks": the newest 100 offers this user opened, with the rewards credited for them.
   * Opened offers are hidden from listForUser(), so this is where users find them again.
   */
  public static function startedTasks(object $user): array
  {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
      "SELECT o.*, c.started_at FROM (SELECT offer_id, MIN(created_at) AS started_at FROM %i WHERE user_id = %d AND event = 'clicked' GROUP BY offer_id ORDER BY started_at DESC LIMIT 100) c JOIN %i o ON o.id = c.offer_id ORDER BY c.started_at DESC",
      OfferImpressions::t(),
      $user->id,
      Offers::t()
    )) ?: [];
    if (!$rows) {
      return ['items' => [], 'pending_coins' => 0, 'earned_coins' => 0];
    }
    // the ledger stores the network's campaign id, not wp_ow_earn_reward_offers.id
    $credits = $wpdb->get_results($wpdb->prepare(
      "SELECT network, offer_id, SUM(CASE WHEN status = 'confirmed' THEN reward_usd ELSE 0 END) AS earned, SUM(CASE WHEN status IN ('pending','held') THEN reward_usd ELSE 0 END) AS pending FROM %i WHERE user_id = %d AND type = 'credit' AND offer_id IS NOT NULL GROUP BY network, offer_id",
      Transactions::t(),
      $user->id
    )) ?: [];
    $byOffer = [];
    foreach ($credits as $c) {
      $byOffer[$c->network . ':' . (int) $c->offer_id] = $c;
    }
    $live = array_map(fn($p) => $p->code, Providers::enabled(['static_api', 'offerwall_api']));
    $items = [];
    $earned = 0.0;
    $pending = 0.0;
    foreach ($rows as $row) {
      $startedAt = (string) $row->started_at;
      $credit = $byOffer[$row->network . ':' . (int) $row->network_offer_id] ?? null;
      $e = (float) ($credit->earned ?? 0);
      $p = (float) ($credit->pending ?? 0);
      $earned += $e;
      $pending += $p;
      $items[] = self::toSpa((array) Offers::hydrate($row), 'started') + [
        'started_at' => $startedAt,
        'earned_coins' => CoinLedger::toCoins($e),
        'pending_coins' => CoinLedger::toCoins($p),
        'available' => in_array($row->offer_status, ['active', 'new'], true) && in_array($row->network, $live, true),
      ];
    }
    return ['items' => $items, 'pending_coins' => CoinLedger::toCoins($pending), 'earned_coins' => CoinLedger::toCoins($earned)];
  }

  private static function clicksToday(int $offerId): int
  {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE offer_id = %d AND event = 'clicked' AND created_at >= %s", OfferImpressions::t(), $offerId, current_time('Y-m-d') . ' 00:00:00'));
  }

  /** One card per enabled iframe/redirect network (§9.2). */
  public static function networkCards(object $user): array
  {
    $cards = [];
    foreach (Providers::enabled(['iframe', 'redirect']) as $p) {
      $adapter = NetworkRegistry::instantiate($p);
      if (!$adapter) {
        continue;
      }
      try {
        $cards[] = [
          'code' => $p->code,
          'name' => $p->display_name,
          'mode' => $p->integration_mode,
          'open_mode' => $p->integration_mode === 'redirect' ? 'new_tab' : (string) $adapter->extra('open_mode', 'iframe'),
          'url' => $adapter->buildOfferwallUrl($user),
          'sandbox' => (string) $adapter->extra('sandbox_flags', 'allow-scripts allow-same-origin allow-popups allow-forms allow-popups-to-escape-sandbox'),
          'description' => (string) $adapter->extra('description', ''),
          'logo_url' => (string) $adapter->extra('logo_url', ''),
        ];
      } catch (\Throwable $e) {
        Log::warning("network card {$p->code}: " . $e->getMessage());
      }
    }
    return $cards;
  }
}
