<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Models\Providers;
use SimpleOfferwall\Network\Dto\NormalizedPostback;
use SimpleOfferwall\Services\AuditService;
use SimpleOfferwall\Services\NetworkRegistry;
use SimpleOfferwall\Services\OfferCatalogService;
use SimpleOfferwall\Services\PostbackParamMapper;
use SimpleOfferwall\Services\PostbackService;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\ClientContext;
use SimpleOfferwall\Support\Crypto;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; admin network stats are aggregated on demand

/** Networks management (§14.4) over wp_ow_earn_reward_providers. */
class NetworksController extends BaseController
{
  private function provider(): object
  {
    $p = Providers::findByCode(sanitize_key((string) $this->param('code')));
    return $p ?? throw new ApiException('ow_earn_reward_not_found', 'Network not found', 404);
  }

  private function summary(object $p): array
  {
    return [
      'id' => (int) $p->id,
      'code' => $p->code,
      'display_name' => $p->display_name,
      'public_name' => $p->public_name ?? null,
      'provider_hash' => $p->provider_hash,
      'integration_mode' => $p->integration_mode,
      'adapter' => NetworkRegistry::adapterKey($p),
      'adapter_name' => ($a = NetworkRegistry::instantiate($p)) ? $a->getDisplayName() : null,
      'is_enabled' => (bool) $p->is_enabled,
      'archived_at' => $p->archived_at ?? null,
      'has_transactions' => NetworkRegistry::hasTransactions($p),
      'is_configured' => (bool) $p->is_configured,
      'status' => NetworkRegistry::status($p),
      'reward_share_pct' => $p->reward_share_pct !== null ? (float) $p->reward_share_pct : null,
      'effective_reward_share_pct' => $p->reward_share_pct !== null ? (float) $p->reward_share_pct : (float) Settings::get('reward_share_pct', 70),
      'postback_url' => NetworkRegistry::postbackUrl($p),
      'last_postback_at' => $p->last_postback_at,
      'last_postback_status' => $p->last_postback_status,
      'last_error' => $p->last_error,
      'last_error_at' => $p->last_error_at,
      'last_refresh_at' => $p->last_refresh_at,
      'last_refresh_count' => $p->last_refresh_count !== null ? (int) $p->last_refresh_count : null,
      'catalog_refresh_interval_sec' => $p->catalog_refresh_interval_sec !== null ? (int) $p->catalog_refresh_interval_sec : null,
      'sort_order' => (int) $p->sort_order,
    ];
  }

  public function index()
  {
    return $this->run(function () {
      NetworkRegistry::syncRegisteredAdapters();
      global $wpdb;
      $from = gmdate('Y-m-d', strtotime(current_time('Y-m-d')) - (max(1, min(365, $this->int('days', 30))) - 1) * DAY_IN_SECONDS) . ' 00:00:00';
      $agg = $wpdb->get_results($wpdb->prepare(
        "SELECT network, SUM(type='credit') conversions, SUM(type='chargeback') chargebacks,
                SUM(CASE WHEN type IN ('credit','chargeback') THEN payout_usd ELSE 0 END) payout_usd,
                SUM(CASE WHEN type IN ('credit','chargeback') THEN reward_usd ELSE 0 END) reward_usd
           FROM %i WHERE created_at >= %s AND network <> 'admin' GROUP BY network",
        simpleofferwall_table('transactions'),
        $from
      ), OBJECT_K) ?: [];
      $byNetwork = [];
      $totals = ['conversions' => 0, 'chargebacks' => 0, 'payout_usd' => 0.0, 'reward_usd' => 0.0];
      foreach ($agg as $code => $r) {
        $row = ['network' => $code, 'conversions' => (int) $r->conversions, 'chargebacks' => (int) $r->chargebacks, 'payout_usd' => round((float) $r->payout_usd, 2), 'reward_usd' => round((float) $r->reward_usd, 2)];
        $byNetwork[] = $row;
        foreach ($totals as $k => $_) {
          $totals[$k] += $row[$k];
        }
      }
      $totals['chargeback_rate'] = $totals['conversions'] ? round($totals['chargebacks'] / $totals['conversions'] * 100, 2) : 0;
      $showArchived = (bool) $this->param('archived', false);
      $list = array_values(array_filter(Providers::all_(), fn($p) => $showArchived || empty($p->archived_at)));
      return ['networks' => array_map([$this, 'summary'], $list), 'archived_count' => count(array_filter(Providers::all_(), fn($p) => !empty($p->archived_at))), 'stats' => ['totals' => $totals, 'by_network' => $byNetwork]];
    });
  }

  /** Adapter catalogue for the "Add network" dialog. */
  public function adapters()
  {
    return $this->run(fn() => NetworkRegistry::adapterCatalogue());
  }

  public function create()
  {
    return $this->run(fn() => $this->response($this->summary(NetworkRegistry::create($this->body())), 201));
  }

  public function archive()
  {
    return $this->run(function () {
      NetworkRegistry::archive($this->provider());
      return $this->summary(Providers::findByCode((string) $this->param('code')));
    });
  }

  public function unarchive()
  {
    return $this->run(function () {
      NetworkRegistry::unarchive($this->provider());
      return $this->summary(Providers::findByCode((string) $this->param('code')));
    });
  }

  public function delete()
  {
    return $this->run(function () {
      NetworkRegistry::delete($this->provider());
      return ['ok' => true];
    });
  }

  public function show()
  {
    return $this->run(function () {
      $p = $this->provider();
      $adapter = NetworkRegistry::instantiate($p);
      $creds = Providers::credentials($p);
      $schema = $adapter ? $adapter->fullSchema() : [];
      $values = ['credentials' => [], 'extra' => is_array($p->extra_settings) ? $p->extra_settings : []];
      foreach ($schema as $f) {
        if ($f['in'] === 'credentials') {
          $v = $creds[$f['key']] ?? '';
          $values['credentials'][$f['key']] = $f['type'] === 'secret' ? Crypto::mask((string) $v) : $v;
        }
      }
      unset($values['extra']['profiler_questions_cache']);
      return $this->summary($p) + [
        'schema' => $schema,
        'values' => ['credentials' => (object) $values['credentials'], 'extra' => (object) $values['extra']],
        'ip_whitelist' => $adapter ? $adapter->getPostbackWhitelistIps() : [],
        'ip_whitelist_custom' => is_array($p->ip_whitelist) ? $p->ip_whitelist : null,
        'ip_whitelist_refreshed_at' => $p->ip_whitelist_refreshed_at,
        'postback_param_map' => $p->postback_param_map,
        'default_postback_map' => $adapter ? $adapter->getDefaultPostbackMap() : null,
        'effective_postback_map' => $adapter ? NetworkRegistry::postbackMap($p, $adapter) : null,
        'canonical_fields' => NormalizedPostback::CANONICAL_FIELDS,
        'required_fields' => NormalizedPostback::REQUIRED_FIELDS,
        'callback_url_template' => $adapter && ($q = $adapter->getCallbackQueryTemplate()) !== null ? NetworkRegistry::postbackUrl($p) . (str_contains(NetworkRegistry::postbackUrl($p), '?') ? '&' : '?') . $q : null,
        'sample_postback' => $adapter ? $adapter->getSamplePostback() : [],
      ];
    });
  }

  public function update()
  {
    return $this->run(function () {
      $p = $this->provider();
      $adapter = NetworkRegistry::instantiate($p) ?? throw new ApiException('ow_earn_reward_no_adapter', 'Adapter not registered', 409);
      $in = $this->body();
      $data = [];
      if (array_key_exists('is_enabled', $in)) {
        if ($in['is_enabled'] && !empty($p->archived_at)) {
          throw new ApiException('ow_earn_reward_archived', 'Restore this network from the archive before enabling it.', 409);
        }
        $data['is_enabled'] = $in['is_enabled'] ? 1 : 0;
      }
      if (array_key_exists('reward_share_pct', $in)) {
        $v = $in['reward_share_pct'];
        if ($v !== null && $v !== '' && (!is_numeric($v) || $v < 0 || $v > 100)) {
          throw new ApiException('ow_earn_reward_invalid_share', 'Reward share must be 0–100 or empty.', 422);
        }
        $data['reward_share_pct'] = $v === '' || $v === null ? null : round((float) $v, 2);
      }
      if (isset($in['display_name'])) {
        $data['display_name'] = mb_substr(trim(sanitize_text_field((string) $in['display_name'])), 0, 120);
        if ($data['display_name'] === '') {
          throw new ApiException('ow_earn_reward_invalid_name', 'The title cannot be empty.', 422);
        }
      }
      if (array_key_exists('public_name', $in)) {
        $name = mb_substr(trim(sanitize_text_field((string) $in['public_name'])), 0, 120);
        $data['public_name'] = $name !== '' ? $name : null; // empty = users see the title
      }
      if (isset($in['sort_order'])) {
        $data['sort_order'] = (int) $in['sort_order'];
      }
      if (isset($in['catalog_refresh_interval_sec'])) {
        $data['catalog_refresh_interval_sec'] = max(300, (int) $in['catalog_refresh_interval_sec']);
      }
      $schema = [];
      foreach ($adapter->fullSchema() as $f) {
        $schema[$f['key']] = $f;
      }
      if (isset($in['credentials']) && is_array($in['credentials'])) {
        $creds = Providers::credentials($p);
        foreach ($in['credentials'] as $k => $v) {
          if (!isset($schema[$k]) || $schema[$k]['in'] !== 'credentials') {
            continue;
          }
          if ($schema[$k]['type'] === 'secret' && is_string($v) && $v !== '' && preg_match('/^\*+$|^.{2}\*{4,}.{2}$/', $v)) {
            continue; // masked placeholder sent back unchanged
          }
          $creds[$k] = is_string($v) ? trim($v) : $v;
        }
        $data['credentials_encrypted'] = Crypto::encryptArray($creds);
      }
      if (isset($in['extra']) && is_array($in['extra'])) {
        $extra = is_array($p->extra_settings) ? $p->extra_settings : [];
        foreach ($in['extra'] as $k => $v) {
          if (!isset($schema[$k]) || $schema[$k]['in'] !== 'extra') {
            continue;
          }
          if ($schema[$k]['type'] === 'json' && is_string($v) && trim($v) !== '') {
            $decoded = json_decode($v, true);
            if (!is_array($decoded)) {
              throw new ApiException('ow_earn_reward_invalid_json', esc_html("{$schema[$k]['label']} must be valid JSON."), 422);
            }
            $v = $decoded;
          }
          $extra[$k] = $v;
        }
        $data['extra_settings'] = $extra;
      }
      if (array_key_exists('ip_whitelist', $in)) {
        $list = is_string($in['ip_whitelist']) ? preg_split('/[\s,]+/', $in['ip_whitelist']) : (array) $in['ip_whitelist'];
        $list = array_values(array_unique(array_filter(array_map('trim', $list), fn($ip) => filter_var($ip, FILTER_VALIDATE_IP))));
        $data['ip_whitelist'] = $list ?: null;
      }
      if (array_key_exists('postback_param_map', $in)) {
        $map = $in['postback_param_map'];
        if (is_string($map)) {
          $map = trim($map) === '' ? null : json_decode($map, true);
        }
        if ($map !== null) {
          if ($errors = PostbackParamMapper::validateMap($map)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- message is escaped; $errors is structured JSON data for the REST response, not HTML output
            throw new ApiException('ow_earn_reward_invalid_map', esc_html(implode('; ', $errors)), 422, ['errors' => $errors]);
          }
        }
        $data['postback_param_map'] = $map;
      }
      Providers::updateRow((int) $p->id, $data);
      $p = Providers::findByCode($p->code);
      $configured = NetworkRegistry::recomputeConfigured($p);
      if (!empty($data['is_enabled']) && !$configured) {
        Providers::updateRow((int) $p->id, ['is_enabled' => 0]);
        throw new ApiException('ow_earn_reward_not_configured', 'Fill in the required settings before enabling this network.', 422);
      }
      $log = array_keys($data);
      AuditService::log('network_updated', 'provider', (int) $p->id, ['code' => $p->code, 'fields' => $log]);
      $this->request->set_param('code', $p->code);
      return $this->show();
    });
  }

  public function regenerateHash()
  {
    return $this->run(function () {
      $p = $this->provider();
      $hash = Providers::generateHash();
      Providers::updateRow((int) $p->id, ['provider_hash' => $hash, 'postback_endpoint' => '/postback/' . $hash]);
      AuditService::log('provider_hash_regenerated', 'provider', (int) $p->id, ['code' => $p->code, 'old' => $p->provider_hash]);
      return $this->summary(Providers::findByCode($p->code));
    });
  }

  public function reveal()
  {
    return $this->run(function () {
      $p = $this->provider();
      $key = sanitize_key((string) ($this->body()['key'] ?? ''));
      $creds = Providers::credentials($p);
      AuditService::log('secret_revealed', 'provider', (int) $p->id, ['code' => $p->code, 'key' => $key]);
      return ['key' => $key, 'value' => $creds[$key] ?? '', 'expires_in' => 30];
    });
  }

  public function clearError()
  {
    return $this->run(function () {
      $p = $this->provider();
      Providers::updateRow((int) $p->id, ['last_error' => null, 'last_error_at' => null]);
      return ['ok' => true];
    });
  }

  /**
   * Synthetic postback dry-run (§14.4): mapper → NormalizedPostback → PostbackService in dry-run.
   * Writes no transaction; writes an audit_log entry.
   */
  public function testPostback()
  {
    return $this->run(function () {
      $p = $this->provider();
      $adapter = NetworkRegistry::instantiate($p) ?? throw new ApiException('ow_earn_reward_no_adapter', 'Adapter not registered', 409);
      $in = $this->body();
      $map = $in['map'] ?? NetworkRegistry::postbackMap($p, $adapter);
      if (is_string($map)) {
        $map = json_decode($map, true);
      }
      if ($errors = PostbackParamMapper::validateMap($map)) {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- message is escaped; $errors is structured JSON data for the REST response, not HTML output
        throw new ApiException('ow_earn_reward_invalid_map', esc_html(implode('; ', $errors)), 422, ['errors' => $errors]);
      }
      $payload = $in['payload'] ?? $adapter->getSamplePostback();
      if (is_string($payload)) {
        $decoded = json_decode($payload, true);
        if (is_array($decoded)) {
          $payload = $decoded;
        } else {
          parse_str(ltrim(wp_parse_url($payload, PHP_URL_QUERY) ?: $payload, '?'), $payload);
        }
      }
      $payload = (array) $payload;
      $sig = (array) ($map['signature'] ?? ['type' => 'none']);
      $sigOk = ($sig['type'] ?? 'none') === 'none' ? null : $adapter->verifyPostbackSignature($payload, $sig, (array) ($map['fields'] ?? []));
      $normalized = (new PostbackParamMapper($map))->apply($payload);
      $normalized->network = $p->code;
      $ip = ClientContext::ip();
      $result = (new PostbackService($p, true))->handle($normalized, $ip);
      AuditService::log('test_postback', 'provider', (int) $p->id, ['code' => $p->code, 'result' => $result->status]);
      return [
        'normalized' => $normalized->toArray(),
        'signature_valid' => $sigOk,
        'ip' => $ip,
        'ip_whitelisted' => in_array($ip, $adapter->getPostbackWhitelistIps(), true),
        'result' => $result->toArray(),
      ];
    });
  }

  public function whitelistIps()
  {
    return $this->run(function () {
      $p = $this->provider();
      $a = NetworkRegistry::instantiate($p);
      return ['ips' => $a ? $a->getPostbackWhitelistIps() : [], 'refreshed_at' => $p->ip_whitelist_refreshed_at];
    });
  }

  public function refreshWhitelist()
  {
    return $this->run(fn() => self::refreshProviderWhitelist($this->provider()));
  }

  public static function refreshProviderWhitelist(object $p): array
  {
    $a = NetworkRegistry::instantiate($p);
    $ips = $a ? $a->refreshWhitelistIps() : null;
    if ($ips) {
      Providers::updateRow((int) $p->id, ['ip_whitelist' => $ips, 'ip_whitelist_refreshed_at' => current_time('mysql')]);
      return ['ok' => true, 'ips' => $ips];
    }
    return ['ok' => false, 'ips' => $a ? $a->getPostbackWhitelistIps() : [], 'message' => 'No refresh source for this network (or the fetch failed); the current list is kept.'];
  }

  public function refreshCatalog()
  {
    return $this->run(function () {
      $p = $this->provider();
      if ($p->integration_mode !== 'static_api') {
        throw new ApiException('ow_earn_reward_invalid_mode', 'Only static_api networks have a catalog.', 409);
      }
      return OfferCatalogService::refresh($p->code);
    });
  }

  public function refreshProfilers()
  {
    return $this->run(function () {
      $p = $this->provider();
      $a = NetworkRegistry::instantiate($p);
      if (!$a || !method_exists($a, 'fetchProfileQuestions')) {
        throw new ApiException('ow_earn_reward_invalid_mode', 'This network has no profiler questions.', 409);
      }
      $q = $a->fetchProfileQuestions();
      if ($q === null) {
        throw new ApiException('ow_earn_reward_fetch_failed', 'No profilers URL configured or fetch failed.', 409);
      }
      $extra = is_array($p->extra_settings) ? $p->extra_settings : [];
      $extra['profiler_questions_cache'] = $q;
      Providers::updateRow((int) $p->id, ['extra_settings' => $extra]);
      return ['ok' => true, 'count' => count($q)];
    });
  }
}
