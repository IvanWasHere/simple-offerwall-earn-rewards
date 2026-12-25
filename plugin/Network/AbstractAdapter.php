<?php

namespace SimpleOfferwall\Network;

use SimpleOfferwall\Network\Dto\OfferListRequest;
use SimpleOfferwall\Network\Dto\SurveyListResponse;
use SimpleOfferwall\Network\Dto\SurveyRequest;
use SimpleOfferwall\Support\HttpClient;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Shared adapter behaviour. A concrete adapter is built from its wp_ow_earn_reward_providers row
 * plus decrypted credentials (§5.12) — nothing provider-specific lives in wp_options.
 */
abstract class AbstractAdapter implements NetworkAdapterInterface
{
  public function __construct(
    protected ?object $provider = null,
    protected array $credentials = [],
    protected ?HttpClient $http = null,
  ) {
    $this->http = $http ?? (class_exists(HttpClient::class) && function_exists('wp_remote_get') ? new HttpClient() : null);
  }

  public function provider(): ?object
  {
    return $this->provider;
  }

  public function credential(string $key, $default = null)
  {
    $v = $this->credentials[$key] ?? null;
    return $v === null || $v === '' ? $default : $v;
  }

  public function extra(string $key, $default = null)
  {
    $extra = $this->provider->extra_settings ?? [];
    $extra = is_array($extra) ? $extra : [];
    return array_key_exists($key, $extra) && $extra[$key] !== '' ? $extra[$key] : $default;
  }

  public function getAdslot(): int
  {
    return (int) $this->credential('adslot_id', 0);
  }

  public function getSurveyList(SurveyRequest $req): SurveyListResponse
  {
    throw new UnsupportedOperation(static::class . ' does not support survey_api');
  }

  public function validateProfileHash(array $params, string $hash): bool
  {
    return false;
  }

  public function getProfileQuestions(): array
  {
    return [];
  }

  public function getOfferList(object $user, OfferListRequest $req): array
  {
    throw new UnsupportedOperation(static::class . ' does not support offerwall_api');
  }

  public function fetchOfferCatalog(): array
  {
    throw new UnsupportedOperation(static::class . ' does not support static_api');
  }

  /** JSON → canonical offer parser for offer APIs (static_api / offerwall_api); null otherwise. */
  public function getOfferParser(): ?\SimpleOfferwall\Network\Parsers\OfferParserInterface
  {
    return null;
  }

  public function getCatalogRefreshIntervalSec(): int
  {
    return max(300, (int) ($this->provider->catalog_refresh_interval_sec ?? 600) ?: 600);
  }

  public function buildOfferwallUrl(object $user, array $opts = []): string
  {
    throw new UnsupportedOperation(static::class . ' does not support iframe/redirect');
  }

  public function getDefaultWhitelistIps(): array
  {
    return [];
  }

  public function getPostbackWhitelistIps(): array
  {
    $list = $this->provider->ip_whitelist ?? null;
    return is_array($list) && $list ? array_values($list) : $this->getDefaultWhitelistIps();
  }

  /** Fetch a fresh whitelist from the network; null = not supported / failed. */
  public function refreshWhitelistIps(): ?array
  {
    return null;
  }

  public function getPostbackEndpoint(): string
  {
    return '/postback/' . ($this->provider->provider_hash ?? '');
  }

  public function getDefaultPostbackMap(): ?array
  {
    return null;
  }

  /** Query string (with the network's macros) to append to the postback URL in its dashboard; null = nothing to configure. */
  public function getCallbackQueryTemplate(): ?string
  {
    return null;
  }

  public function getSamplePostback(): array
  {
    return [];
  }

  /**
   * Generic param-hash verification driven by the map's signature block (§11.6.1):
   *  - include: canonical field names (resolved through the map's field specs) concatenated in order;
   *    empty → http_build_query of every raw param except the hash param, sorted by key.
   *  - payload "full_url": this network's postback URL + "?" + the query (http_build_query, original order) without
   *    the hash param and any "exclude" params, e.g. networks that sign SHA1(fullUrlWithoutHash . salt).
   *  - payload "raw_url": the postback URL + the query string byte for byte as received, without the hash param
   *    (networks that sign the URL they call, where re-encoding would change it).
   *  - "separator": put after every included field, e.g. "-" → md5(a-b-secret).
   *  - hmac_sha256 / hmac_sha1: hash_hmac(alg, payload, secret); sha256/sha1/md5: hash(alg, payload . secret).
   */
  public function verifyPostbackSignature(array $raw, array $signatureSpec, array $fieldSpecs = []): bool
  {
    if (($signatureSpec['type'] ?? 'none') === 'none') {
      return true;
    }
    $param = (string) ($signatureSpec['param'] ?? 'hash');
    $given = (string) ($raw[$param] ?? '');
    $secret = (string) $this->credential((string) ($signatureSpec['secret_ref'] ?? 'secret'), '');
    if ($given === '' || $secret === '') {
      return false;
    }
    $include = (array) ($signatureSpec['include'] ?? []);
    $exclude = array_merge([$param], array_map('strval', (array) ($signatureSpec['exclude'] ?? [])));
    if (($signatureSpec['payload'] ?? 'params') === 'full_url') {
      $params = array_diff_key($raw, array_flip($exclude));
      $base = $this->provider ? \SimpleOfferwall\Services\NetworkRegistry::postbackUrl($this->provider) : '';
      $payload = $base . ($params ? (str_contains($base, '?') ? '&' : '?') . http_build_query($params) : '');
    } elseif (($signatureSpec['payload'] ?? 'params') === 'raw_url') {
      $query = $this->rawQuery($raw, $param);
      if ($query === null) {
        return false;
      }
      $base = $this->provider ? strtok(\SimpleOfferwall\Services\NetworkRegistry::postbackUrl($this->provider), '?') : '';
      $payload = $base . '?' . preg_replace('/(?:^|&)' . preg_quote($param, '/') . '=[^&]*/', '', $query);
    } elseif ($include) {
      $sep = (string) ($signatureSpec['separator'] ?? '');
      $payload = '';
      foreach ($include as $canonical) {
        $spec = $fieldSpecs[$canonical] ?? $canonical;
        $source = is_array($spec) ? ($spec['param'] ?? $spec['json'] ?? $canonical) : $spec;
        $payload .= (string) self::dataGet($raw, (string) $source) . $sep;
      }
    } else {
      $params = array_diff_key($raw, array_flip($exclude));
      ksort($params);
      $payload = http_build_query($params);
    }
    $expected = match ($signatureSpec['algorithm'] ?? 'hmac_sha256') {
      'sha256' => hash('sha256', $payload . $secret),
      'sha1' => sha1($payload . $secret),
      'md5' => md5($payload . $secret),
      'hmac_sha1' => hash_hmac('sha1', $payload, $secret),
      default => hash_hmac('sha256', $payload, $secret),
    };
    return hash_equals(strtolower($expected), strtolower($given));
  }

  /**
   * The current request's query string, untouched, when $raw came from it. Null when $raw holds a parameter that is
   * not in the query (e.g. smuggled in through a body), because the signature would not cover it. For payloads that
   * did not arrive as a request (admin "Test postback") the query is rebuilt from the parameters.
   */
  private function rawQuery(array $raw, string $param): ?string
  {
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- hashed byte for byte, never output or stored
    $query = (string) wp_parse_url('http://x' . wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
    parse_str($query, $parsed);
    if (!isset($parsed[$param]) || $parsed[$param] !== ($raw[$param] ?? null)) {
      return isset($parsed[$param]) ? null : http_build_query($raw);
    }
    return array_diff_key($raw, $parsed) ? null : $query;
  }

  /**
   * Click-time hook for API offers: return a fresh, user-specific tracking URL for $offer (a wp_ow_earn_reward_offers row),
   * or null to use the saved tracking_link_tpl with {external_identifier} filled in (the default).
   * Networks whose tracking links are personalised in a way the template can't express override this.
   * $custom are our click parameters (custom_1 … custom_5: device id, user id, adslot, offer ids).
   */
  public function resolveClickUrl(object $user, object $offer, array $custom): ?string
  {
    return null;
  }

  /** Dot-path read: dataGet(['offer' => ['id' => 5]], 'offer.id') → 5 */
  public static function dataGet(array $data, string $path)
  {
    if (array_key_exists($path, $data)) {
      return $data[$path];
    }
    $cur = $data;
    foreach (explode('.', $path) as $seg) {
      if (!is_array($cur) || !array_key_exists($seg, $cur)) {
        return null;
      }
      $cur = $cur[$seg];
    }
    return $cur;
  }

  /** Map field schema helpers for getAdminSettingsSchema(). */
  protected static function field(string $key, string $label, string $type = 'text', bool $required = false, string $in = 'credentials', array $extra = []): array
  {
    return ['key' => $key, 'label' => $label, 'type' => $type, 'required' => $required, 'in' => $in] + $extra;
  }

  /** Portal display fields shared by every network (Earn page wall tiles). */
  public static function displayFields(bool $isWall = true): array
  {
    $fields = [
      self::field('logo_url', $isWall ? 'Wall logo URL (Earn page tile)' : 'Provider logo URL (shown on survey / offer cards)', 'text', false, 'extra'),
      self::field('bonus_pct', 'Bonus badge % (display only, e.g. 50 → "+50%")', 'number', false, 'extra'),
    ];
    // only hosted offerwalls (iframe / redirect) are wall tiles; API providers feed native cards
    if ($isWall) {
      $fields[] = self::field('hot', 'Show in "Hot Walls"', 'bool', false, 'extra');
      $fields[] = self::field('category', 'Tile category', 'select', false, 'extra', ['options' => ['offers', 'surveys']]);
    }
    $fields[] = self::field('description', 'Short description', 'text', false, 'extra');
    return $fields;
  }

  /** Hosted offerwall (wall tile) vs API provider (native cards). */
  public function isWall(): bool
  {
    return in_array($this->getIntegrationMode(), ['iframe', 'redirect'], true);
  }

  /** Adapter schema + display fields (deduplicated by key). */
  public function fullSchema(): array
  {
    $out = [];
    foreach (array_merge($this->getAdminSettingsSchema(), self::displayFields($this->isWall())) as $f) {
      $out[$f['key']] = $out[$f['key']] ?? $f;
    }
    return array_values($out);
  }

  /** Required credential/extra keys all present → is_configured (§5.12). */
  public function isConfigured(): bool
  {
    foreach ($this->getAdminSettingsSchema() as $f) {
      if (empty($f['required'])) {
        continue;
      }
      $v = $f['in'] === 'extra' ? $this->extra($f['key']) : $this->credential($f['key']);
      if ($v === null || $v === '' || $v === []) {
        return false;
      }
    }
    return true;
  }
}
