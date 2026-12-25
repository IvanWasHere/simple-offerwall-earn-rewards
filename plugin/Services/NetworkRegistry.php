<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\Providers;
use SimpleOfferwall\Network\AbstractAdapter;
use SimpleOfferwall\Network\AyetstudiosAdapter;
use SimpleOfferwall\Network\AyetstudiosOfferwallAdapter;
use SimpleOfferwall\Network\AyetstudiosStaticAdapter;
use SimpleOfferwall\Network\BitlabsOffersAdapter;
use SimpleOfferwall\Network\BitlabsSurveysAdapter;
use SimpleOfferwall\Network\PrimeearnAdapter;
use SimpleOfferwall\Network\PrimeearnOffersAdapter;
use SimpleOfferwall\Network\LootablyAdapter;
use SimpleOfferwall\Network\AdgateAdapter;
use SimpleOfferwall\Network\RevuAdapter;
use SimpleOfferwall\Network\TimewallAdapter;
use SimpleOfferwall\Network\ToroxAdapter;
use SimpleOfferwall\Network\GenericOfferwallAdapter;
use SimpleOfferwall\Support\ApiException;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; admin network lifecycle changes must act on live rows

/**
 * Adapter registration (simpleofferwall_networks filter, §9.2) and its sync into
 * wp_ow_earn_reward_providers (§5.12). Also instantiates adapters from provider rows.
 */
class NetworkRegistry
{
  /**
   * Adapter registry (simpleofferwall_networks filter, §9.2): adapter key => class.
   * An adapter knows one API's JSON structure (survey_api / offerwall_api / static_api) or, for
   * hosted offerwalls, is the generic offerwall adapter. Several networks may share one adapter.
   * @return array<string, class-string<AbstractAdapter>>
   */
  public static function registered(): array
  {
    $defaults = [
      'ayetstudios' => AyetstudiosAdapter::class,
      'ayetstudios_offerwall' => AyetstudiosOfferwallAdapter::class,
      'ayetstudios_static' => AyetstudiosStaticAdapter::class,
      'generic_offerwall' => GenericOfferwallAdapter::class,
      'timewall' => TimewallAdapter::class,
      'primeearn' => PrimeearnAdapter::class,
      'primeearn_offers' => PrimeearnOffersAdapter::class,
      'torox' => ToroxAdapter::class,
      'bitlabs_offers' => BitlabsOffersAdapter::class,
      'bitlabs_surveys' => BitlabsSurveysAdapter::class,
      'lootably' => LootablyAdapter::class,
      'adgate' => AdgateAdapter::class,
      'revu' => RevuAdapter::class,
    ];
    $list = apply_filters('simpleofferwall_networks', $defaults);
    $out = [];
    foreach ((array) $list as $key => $def) {
      // accept 'key' => Class::class or 'key' => [Class::class, 'display_name' => …]
      $class = is_array($def) ? ($def[0] ?? $def['class'] ?? null) : $def;
      if (is_string($class) && class_exists($class) && is_subclass_of($class, AbstractAdapter::class)) {
        $out[(string) $key] = $class;
      }
    }
    return $out;
  }

  /** Adapter catalogue for the admin "Add network" dialog. */
  public static function adapterCatalogue(): array
  {
    $out = [];
    foreach (self::registered() as $key => $class) {
      $probe = new $class();
      $out[] = ['key' => $key, 'name' => $probe->getDisplayName(), 'mode' => $probe->getIntegrationMode(), 'is_api' => !$probe->isWall(), 'generic' => $class === GenericOfferwallAdapter::class];
    }
    return $out;
  }

  /** Resolve a network row's adapter key (stored in adapter_class; legacy rows stored the FQCN). */
  public static function adapterKey(object $provider): ?string
  {
    $reg = self::registered();
    $stored = (string) ($provider->adapter_class ?? '');
    if (isset($reg[$stored])) {
      return $stored;
    }
    $byClass = array_search(ltrim($stored, '\\'), array_map(fn($c) => ltrim($c, '\\'), $reg), true);
    if ($byClass !== false) {
      return (string) $byClass;
    }
    return isset($reg[$provider->code]) ? (string) $provider->code : null;
  }

  /**
   * Keep existing network rows pointing at valid adapters (legacy FQCN → key). Rows are never
   * created automatically any more: the admin adds networks. Rows whose adapter disappeared are disabled.
   */
  public static function syncRegisteredAdapters(): void
  {
    foreach (Providers::all_() as $p) {
      $key = self::adapterKey($p);
      if ($key === null) {
        if ((int) $p->is_enabled === 1) {
          Providers::updateRow((int) $p->id, ['is_enabled' => 0]);
        }
        continue;
      }
      if ($p->adapter_class !== $key) {
        Providers::updateRow((int) $p->id, ['adapter_class' => $key]);
      }
    }
  }

  /**
   * Create a network. API types need an adapter matching the type; offerwalls use the generic one.
   * @param array{type: string, adapter?: string, name: string, code?: string} $in
   */
  public static function create(array $in): object
  {
    $type = (string) ($in['type'] ?? '');
    if (!in_array($type, ['survey_api', 'offerwall_api', 'static_api', 'iframe', 'redirect'], true)) {
      throw new ApiException('ow_earn_reward_invalid_type', 'Choose a network type.', 422);
    }
    $reg = self::registered();
    if (in_array($type, ['iframe', 'redirect'], true)) {
      // offerwalls: a preset wall adapter (URL template + postback map built in) or the generic one
      $key = (string) ($in['adapter'] ?? '');
      if ($key === '' || !isset($reg[$key]) || !(new $reg[$key]())->isWall()) {
        $key = 'generic_offerwall';
      }
    } else {
      $key = (string) ($in['adapter'] ?? '');
      if (!isset($reg[$key])) {
        throw new ApiException('ow_earn_reward_invalid_adapter', 'Choose the adapter that parses this API.', 422);
      }
      $probe = new $reg[$key]();
      if ($probe->getIntegrationMode() !== $type) {
        throw new ApiException('ow_earn_reward_invalid_adapter', esc_html('That adapter handles ' . $probe->getIntegrationMode() . ', not ' . $type . '.'), 422);
      }
    }
    $name = trim(sanitize_text_field((string) ($in['name'] ?? '')));
    if ($name === '' || mb_strlen($name) > 120) {
      throw new ApiException('ow_earn_reward_invalid_name', 'Name is required (max 120 characters).', 422);
    }
    $code = strtolower(trim((string) ($in['code'] ?? '')));
    if ($code === '') {
      $code = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(remove_accents($name))), '_');
    }
    if (!preg_match('/^[a-z0-9_]{2,40}$/', $code) || in_array($code, ['admin', 'bonus', 'referral'], true)) {
      throw new ApiException('ow_earn_reward_invalid_code', 'Code: 2–40 lowercase letters, digits or underscores (not admin/bonus/referral).', 422);
    }
    if (Providers::findByCode($code)) {
      throw new ApiException('ow_earn_reward_code_taken', 'A network with this code already exists.', 409);
    }
    $now = current_time('mysql');
    $hash = Providers::generateHash();
    $id = Providers::insertRow([
      'code' => $code,
      'provider_hash' => $hash,
      'display_name' => $name,
      'adapter_class' => $key,
      'integration_mode' => $type,
      'is_enabled' => 0,
      'is_configured' => 0,
      'postback_endpoint' => '/postback/' . $hash,
      'catalog_refresh_interval_sec' => $type === 'static_api' ? 600 : null,
      'sort_order' => count(Providers::all_()) * 10,
      'created_at' => $now,
      'updated_at' => $now,
    ]);
    Providers::flushCache();
    AuditService::log('network_created', 'provider', $id, ['code' => $code, 'type' => $type, 'adapter' => $key]);
    return Providers::findById($id);
  }

  public static function hasTransactions(object $provider): bool
  {
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare('SELECT 1 FROM %i WHERE network = %s LIMIT 1', simpleofferwall_table('transactions'), $provider->code));
  }

  /**
   * Archive: the network keeps its history (transactions, stats) but disappears from the admin
   * list and the portal — disabled, postback answers 410, its saved offers are hidden.
   */
  public static function archive(object $provider): void
  {
    global $wpdb;
    Providers::updateRow((int) $provider->id, ['is_enabled' => 0, 'archived_at' => current_time('mysql')]);
    $wpdb->query($wpdb->prepare("UPDATE %i SET offer_status = 'archived' WHERE network = %s AND offer_status <> 'archived'", simpleofferwall_table('offers'), $provider->code));
    AuditService::log('network_archived', 'provider', (int) $provider->id, ['code' => $provider->code]);
  }

  /** Restore an archived network (comes back disabled; offers visible again once it's enabled). */
  public static function unarchive(object $provider): void
  {
    global $wpdb;
    Providers::updateRow((int) $provider->id, ['archived_at' => null]);
    $wpdb->query($wpdb->prepare("UPDATE %i SET offer_status = 'active' WHERE network = %s AND offer_status = 'archived'", simpleofferwall_table('offers'), $provider->code));
    AuditService::log('network_unarchived', 'provider', (int) $provider->id, ['code' => $provider->code]);
  }

  /** Delete a network that never produced a transaction; otherwise it can only be archived. */
  public static function delete(object $provider): void
  {
    global $wpdb;
    if (self::hasTransactions($provider)) {
      throw new ApiException('ow_earn_reward_has_history', 'This network has transactions, so it can only be archived (its history must keep a valid reference).', 409);
    }
    $wpdb->delete(simpleofferwall_table('offers'), ['network' => $provider->code]);
    UserOfferService::deleteFor(['network' => $provider->code]);
    Providers::deleteRow((int) $provider->id);
    Providers::flushCache();
    AuditService::log('network_deleted', 'provider', (int) $provider->id, ['code' => $provider->code]);
  }

  public static function instantiate(object $provider): ?AbstractAdapter
  {
    $key = self::adapterKey($provider);
    if ($key === null) {
      return null;
    }
    $class = self::registered()[$key];
    return new $class($provider, Providers::credentials($provider));
  }

  public static function adapterFor(string $code): ?AbstractAdapter
  {
    $p = Providers::findByCode($code);
    return $p ? self::instantiate($p) : null;
  }

  /** Postback map: provider override → adapter default (§11.6). */
  public static function postbackMap(object $provider, AbstractAdapter $adapter): ?array
  {
    $map = $provider->postback_param_map ?? null;
    return is_array($map) && $map ? $map : $adapter->getDefaultPostbackMap();
  }

  public static function postbackUrl(object $provider): string
  {
    return rest_url('simpleofferwall/v1/postback/' . $provider->provider_hash);
  }

  /** Recompute is_configured after a credentials/extra change. */
  public static function recomputeConfigured(object $provider): bool
  {
    $adapter = self::instantiate($provider);
    $configured = $adapter ? $adapter->isConfigured() : false;
    Providers::updateRow((int) $provider->id, ['is_configured' => $configured ? 1 : 0]);
    return $configured;
  }

  /** live = enabled + configured + postback in the last 24h (§14.4). */
  public static function status(object $p): string
  {
    if (!(int) $p->is_configured) {
      return 'not_configured';
    }
    if ((int) $p->is_enabled && $p->last_postback_at && strtotime($p->last_postback_at) >= current_time('timestamp') - DAY_IN_SECONDS) {
      return 'live';
    }
    return 'configured';
  }
}
