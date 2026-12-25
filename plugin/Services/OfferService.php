<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\OfferImpressions;
use SimpleOfferwall\Models\Offers;
use SimpleOfferwall\Models\Providers;
use SimpleOfferwall\Models\Transactions;
use SimpleOfferwall\Network\Dto\OfferListRequest;
use SimpleOfferwall\Network\Dto\OfferRow;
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
  /** The device the user is on right now. */
  private static function deviceContext(?\WP_REST_Request $req): array
  {
    $ua = ClientContext::userAgent($req);
    $hints = ClientContext::clientHints($req);
    return [
      'platform' => DeviceDetector::platform($ua, $hints),
      'device' => DeviceDetector::deviceType($ua, $hints),
      'is_mac' => DeviceDetector::isMac($ua, $hints),
      'os_version' => DeviceDetector::osVersion($ua, $hints),
      'browser' => DeviceDetector::browser($ua),
      'make' => null,
      'model' => $hints['model'] ?? null,
    ];
  }

  /** wrong_device: the portal offers to share the page with one of open_on instead of starting the offer here. */
  private static function deviceFit(array $o, array $ctx): array
  {
    $wrong = !OfferMatcher::matchesThisDevice($o, $ctx);
    return ['wrong_device' => $wrong, 'open_on' => $wrong ? OfferMatcher::devicesFor($o) : []];
  }

  public static function userContext(object $user, \WP_REST_Request $req): array
  {
    global $wpdb;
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
      'clicked_offer_ids' => $clicked,
      'clicks_today' => $clicksToday,
      'hidden_categories' => (array) Settings::get('hidden_offer_categories', []),
      'hidden_conversion_types' => (array) Settings::get('hidden_conversion_types', []),
    ] + self::deviceContext($req);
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
        if (!OfferMatcher::matchesUser($o, $ctx)) {
          continue;
        }
        $fit = self::deviceFit($o, $ctx);
        // offers for the user's other devices are listed too, as long as some device can run them
        if ($fit['wrong_device'] ? $fit['open_on'] : OfferMatcher::matches($o, $ctx)) {
          $offers[] = $fit + self::toSpa($o, 'static_api');
        }
      }
    }

    // offerwall_api — fetched per user (cached 60s). The network already targeted the list, so it is shown
    // without our matcher.
    foreach (Providers::enabled(['offerwall_api']) as $p) {
      $key = 'ow_earn_reward_owapi_' . $user->id . '_' . $p->code . '_' . md5($sort);
      $ids = get_transient($key);
      if (!is_array($ids)) {
        $ids = [];
        try {
          $ids = self::fetchForUser($user, $p, $req, $sort, $num);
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
        $own = UserOfferService::map((int) $user->id, $ids);
        foreach ($rows as $row) {
          $o = (array) Offers::hydrate($row);
          if (!in_array((int) $o['id'], $ctx['clicked_offer_ids'], true)) {
            $offers[] = self::toSpa(UserOfferService::overlay($o, $own[$p->code . ':' . (int) $o['network_offer_id']] ?? null), 'offerwall_api');
          }
        }
      }
    }

    $offers = array_values(array_filter($offers, function ($o) use ($fNetwork, $fCategory, $fType) {
      return (!$fNetwork || $o['network'] === $fNetwork) && (!$fCategory || $o['category'] === $fCategory) && (!$fType || $o['conversion_type'] === $fType);
    }));
    $offers = OfferMatcher::sort($offers, $sort);
    usort($offers, fn($a, $b) => $a['wrong_device'] <=> $b['wrong_device']); // what works here comes first
    $offers = array_slice($offers, 0, $num);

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
    $provider = Providers::findByCode((string) $o['network']);
    $currencyAmount = $o['payout'] ?? $o['currency_amount'] ?? null;
    return [
      'id' => is_numeric($o['id'] ?? null) ? (int) $o['id'] : $o['id'],
      'source' => $mode,
      'wrong_device' => false,
      'open_on' => [],
      'network' => $o['network'],
      'provider_name' => $provider ? Providers::publicName($provider) : '',
      'network_offer_id' => (int) $o['network_offer_id'],
      'name' => (string) $o['name'],
      'description' => (string) ($o['description'] ?? ''),
      'icon' => $o['icon'] ?? null,
      'category' => $o['category'] ?? null,
      'conversion_type' => $o['conversion_type'] ?? null,
      'conversion_time' => isset($o['conversion_time']) ? (int) $o['conversion_time'] : null,
      'platforms' => (array) ($o['platforms'] ?? []),
      'reward_usd' => $reward,
      'reward_display' => $reward > 0
        ? number_format(Settings::toCurrency($reward), 0) . ' ' . Settings::get('currency_name_plural')
        : ($o['payout_name'] ?? ($currencyAmount !== null ? $currencyAmount . ' ' . ($o['currency_name'] ?? '') : '')),
      'epc' => isset($o['epc']) ? (float) $o['epc'] : null,
      'rating' => $o['rating'] ?? null,
      'tasks' => OfferTasks::forUser((object) $o, $provider, (float) Settings::get('reward_share_pct', 70)),
      'instructions' => $o['conversion_instructions_short'] ?? null,
    ];
  }

  /**
   * Ask an offerwall_api network for this user's offers. What all users share goes to wp_ow_earn_reward_offers,
   * the user's own link, payout and progress to wp_ow_earn_reward_user_offers.
   * @return int[] network offer ids; throws when the network can't be reached
   */
  private static function fetchForUser(object $user, object $p, \WP_REST_Request $req, string $sort, int $num): array
  {
    $adapter = NetworkRegistry::instantiate($p);
    if (!$adapter) {
      return [];
    }
    $hints = ClientContext::clientHints($req);
    $list = $adapter->getOfferList($user, new OfferListRequest(ClientContext::ip(), ClientContext::userAgent($req), ClientContext::language($req), $hints ? wp_json_encode($hints) : null, DeviceService::activeDeviceId((int) $user->id), $sort, $num));
    $share = (float) Settings::get('reward_share_pct', 70);
    $rows = [];
    foreach ($list as $row) {
      if ((int) ($row['network_offer_id'] ?? 0) <= 0 || (string) ($row['tracking_link_tpl'] ?? '') === '') {
        continue;
      }
      $row['network'] = $p->code;
      $row['reward_usd'] = RewardCalculator::rewardUsd($p, (float) ($row['payout_usd'] ?? 0), isset($row['payout']) ? (float) $row['payout'] : null, $share);
      $rows[(int) $row['network_offer_id']] = $row;
    }
    UserOfferService::save((int) $user->id, $p->code, array_values($rows));
    foreach ($rows as $row) {
      OfferCatalogService::upsert(new OfferRow(UserOfferService::shared($row)));
    }
    return array_keys($rows);
  }

  /**
   * The user's own tracking link of an offerwall_api offer, fetched again when it is missing or over an hour old.
   * Null when the network doesn't offer it to this user: another user's link would credit that user.
   */
  private static function ownLink(object $user, object $provider, object $offer, \WP_REST_Request $req): ?string
  {
    $find = fn() => UserOfferService::find((int) $user->id, $offer->network, (int) $offer->network_offer_id);
    $own = $find();
    $tried = 'ow_earn_reward_owlink_' . $user->id . '_' . $provider->code;
    if ((!$own || strtotime($own->updated_at) < current_time('timestamp') - HOUR_IN_SECONDS) && !get_transient($tried)) {
      set_transient($tried, 1, 60);
      try {
        self::fetchForUser($user, $provider, $req, 'epc', 100);
        $own = $find();
      } catch (\Throwable $e) {
        if (!$own) {
          throw $e;
        }
        SurveyService::recordProviderError($provider, wp_specialchars_decode($e->getMessage(), ENT_QUOTES));
      }
    }
    return $own && $own->click_url !== '' ? $own->click_url : null;
  }

  /** One offer, for the link users share with their other device. Offers they already started count too. */
  public static function show(object $user, int $offerId, \WP_REST_Request $req): array
  {
    $offer = Offers::findById($offerId);
    $provider = $offer ? Providers::findByCode($offer->network) : null;
    $gone = !$offer || !in_array($offer->offer_status, ['active', 'new'], true) || !in_array($provider, Providers::enabled(['static_api', 'offerwall_api']), true);
    $own = null;
    if (!$gone && $provider->integration_mode === 'offerwall_api') {
      $own = UserOfferService::find((int) $user->id, $offer->network, (int) $offer->network_offer_id);
      $gone = !$own; // the network never offered it to this user
    } elseif (!$gone) {
      $gone = !OfferMatcher::matchesUser((array) $offer, ['clicked_offer_ids' => []] + self::userContext($user, $req));
    }
    if ($gone) {
      throw new ApiException('ow_earn_reward_not_found', esc_html__('This task is not available for your account.', 'simple-offerwall-earn-rewards'), 404);
    }
    $o = (array) $offer;
    return self::deviceFit($o, self::deviceContext($req)) + self::toSpa(UserOfferService::overlay($o, $own), $provider->integration_mode);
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
    // adapters with per-user tracking links fetch a fresh one for this user; other offerwall_api networks use the link
    // saved for this user, static_api the shared template
    try {
      $adapter = NetworkRegistry::instantiate($provider);
      $url = $adapter ? $adapter->resolveClickUrl($user, $offer, $custom) : null;
      $tpl = $url !== null ? '' : ($provider->integration_mode === 'offerwall_api' ? self::ownLink($user, $provider, $offer, $req) : (string) $offer->tracking_link_tpl);
    } catch (\Throwable $e) {
      SurveyService::recordProviderError($provider, wp_specialchars_decode($e->getMessage(), ENT_QUOTES));
      throw new ApiException('ow_earn_reward_offer_unavailable', esc_html__('This offer could not be opened right now. Please try again.', 'simple-offerwall-earn-rewards'), 503);
    }
    if ($tpl === null) {
      throw new ApiException('ow_earn_reward_not_found', esc_html__('This offer is no longer available.', 'simple-offerwall-earn-rewards'), 404);
    }
    $url = $url ?? OfferMatcher::buildClickUrl($tpl, $extId, $custom);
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
  public static function startedTasks(object $user, ?\WP_REST_Request $req = null): array
  {
    global $wpdb;
    $device = self::deviceContext($req);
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
    $own = UserOfferService::map((int) $user->id, array_column($rows, 'network_offer_id'));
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
      $o = (array) Offers::hydrate($row);
      $items[] = self::deviceFit($o, $device) + self::toSpa(UserOfferService::overlay($o, $own[$row->network . ':' . (int) $row->network_offer_id] ?? null), 'started') + [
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
          'name' => Providers::publicName($p),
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
