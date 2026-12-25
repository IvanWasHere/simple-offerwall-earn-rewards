<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Network\AbstractAdapter;
use SimpleOfferwall\Network\Dto\NormalizedPostback;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Generic per-provider postback mapping (§11.6): raw request params/body → NormalizedPostback,
 * driven entirely by the provider's postback_param_map. Pure — unit-tested.
 */
final class PostbackParamMapper
{
  public function __construct(private readonly array $map)
  {
  }

  /** Networks with string ids (UUIDs, hashes): a stable unsigned CRC32, because our id columns are integers. */
  public static function numericId(string $id): int
  {
    return ctype_digit($id) ? (int) $id : ($id === '' ? 0 : (int) sprintf('%u', crc32($id)));
  }

  /** Raw params for a transport: query (+form for GET/POST mixes), form body, or JSON body. */
  public static function extractRaw(\WP_REST_Request $req, string $transport): array
  {
    return match ($transport) {
      'post_json' => (array) ($req->get_json_params() ?? json_decode((string) $req->get_body(), true) ?? []),
      'post_form' => array_merge((array) $req->get_query_params(), (array) $req->get_body_params()),
      default => array_merge((array) $req->get_body_params(), (array) $req->get_query_params()),
    };
  }

  public function apply(array $raw): NormalizedPostback
  {
    $n = new NormalizedPostback();
    foreach ((array) ($this->map['fields'] ?? []) as $canonical => $spec) {
      $value = $this->read($raw, $spec);
      $cast = is_array($spec) ? ($spec['cast'] ?? null) : null;
      $n->set((string) $canonical, $this->cast($value, $cast));
    }

    $cb = (array) ($this->map['chargeback'] ?? []);
    $mode = (string) ($cb['mode'] ?? 'none');
    $is = false;
    if ($mode === 'bool_field' && !empty($cb['field'])) {
      $v = AbstractAdapter::dataGet($raw, (string) $cb['field']);
      $true = array_map('strval', (array) ($cb['true_values'] ?? ['1', 'true']));
      $is = $v !== null && in_array(strtolower((string) $v), array_map('strtolower', $true), true);
    } elseif ($mode === 'value_map' && !empty($cb['field'])) {
      $v = AbstractAdapter::dataGet($raw, (string) $cb['field']);
      $vm = (array) ($cb['value_map'] ?? []);
      if ($v !== null && array_key_exists((string) $v, $vm)) {
        $is = (bool) $vm[(string) $v];
      } elseif ($v !== null && $v !== '') {
        $n->unmappedChargebackValue = (string) $v;
      }
    } elseif ($mode === 'negative') {
      $is = (float) $n->payout_usd < 0 || (float) $n->currency_amount < 0;
    }
    // "also": {"param": ["VALUE", …]} — further params that mark a chargeback
    foreach ((array) ($cb['also'] ?? []) as $field => $values) {
      $v = AbstractAdapter::dataGet($raw, (string) $field);
      $is = $is || ($v !== null && in_array(strtolower((string) $v), array_map(fn($x) => strtolower((string) $x), (array) $values), true));
    }
    $prefix = (string) ($cb['prefix'] ?? '');
    $tid = (string) $n->network_transaction_id;
    // case-insensitive: some networks document "r-" but send "R-"
    if ($prefix !== '' && $tid !== '' && stripos($tid, $prefix) === 0) {
      $is = true;
      $n->originalTransactionId = substr($tid, strlen($prefix));
    } elseif ($is && $mode === 'negative') {
      $n->matchOriginal = true;
    } elseif ($is) {
      $ref = !empty($cb['original_field']) ? AbstractAdapter::dataGet($raw, (string) $cb['original_field']) : null;
      $n->originalTransactionId = is_scalar($ref) && (string) $ref !== '' ? (string) $ref : $tid;
    }
    $n->isChargeback = $is;
    if ($is) {
      if (!empty($cb['reason_field'])) {
        $n->set('chargeback_reason', AbstractAdapter::dataGet($raw, (string) $cb['reason_field']) ?? $n->chargeback_reason);
      }
      if (!empty($cb['date_field'])) {
        $n->set('chargeback_date', AbstractAdapter::dataGet($raw, (string) $cb['date_field']) ?? $n->chargeback_date);
      }
    }
    $n->ignoredReason = $this->ignoredReason($raw, $tid);
    $n->raw = $raw;
    return $n;
  }

  /**
   * Optional "ignore" rule: postbacks that must be acknowledged but never credited, e.g. progress or pending
   * notifications that a network sends before the final conversion.
   *   "ignore": {"field": "status", "values": ["IN_PROGRESS", "PENDING"], "tid_prefixes": ["u-", "p-"]}
   * Values and prefixes match case-insensitively. Returns a reason when the postback is to be ignored.
   */
  private function ignoredReason(array $raw, string $tid): ?string
  {
    $ig = $this->map['ignore'] ?? null;
    if (!is_array($ig) || !$ig) {
      return null;
    }
    if (!empty($ig['field']) && !empty($ig['values'])) {
      $v = AbstractAdapter::dataGet($raw, (string) $ig['field']);
      if ($v !== null && $v !== '' && in_array(strtolower((string) $v), array_map(fn($x) => strtolower((string) $x), (array) $ig['values']), true)) {
        return $ig['field'] . '=' . $v;
      }
    }
    foreach ((array) ($ig['tid_prefixes'] ?? []) as $px) {
      $px = (string) $px;
      if ($px !== '' && $tid !== '' && stripos($tid, $px) === 0) {
        return 'transaction id prefix ' . $px;
      }
    }
    return null;
  }

  private function read(array $raw, $spec)
  {
    if (is_string($spec)) {
      return AbstractAdapter::dataGet($raw, $spec);
    }
    if (!is_array($spec)) {
      return null;
    }
    $path = $spec['json'] ?? $spec['param'] ?? null;
    $value = $path !== null ? AbstractAdapter::dataGet($raw, (string) $path) : null;
    if (($value === null || $value === '') && array_key_exists('default', $spec)) {
      return $spec['default'];
    }
    return $value;
  }

  private function cast($value, ?string $cast)
  {
    if ($value === null || $value === '') {
      return null;
    }
    return match ($cast) {
      'int' => is_numeric($value) ? (int) $value : null,
      'float' => is_numeric($value) ? (float) $value : null,
      'crc32' => is_scalar($value) ? self::numericId((string) $value) : null,
      'bool' => in_array(strtolower((string) $value), ['1', 'true', 'yes'], true) ? '1' : '0',
      default => $value,
    };
  }

  /**
   * Map validation on save (§11.6.4): required canonical fields must be mapped; unknown
   * canonical names rejected. @return string[] errors
   */
  public static function validateMap($map): array
  {
    $errors = [];
    if (!is_array($map)) {
      return ['map must be a JSON object'];
    }
    if (!in_array($map['transport'] ?? '', ['get_query', 'post_form', 'post_json'], true)) {
      $errors[] = 'transport must be get_query, post_form or post_json';
    }
    $fields = $map['fields'] ?? null;
    if (!is_array($fields)) {
      return array_merge($errors, ['fields must be an object']);
    }
    foreach ($fields as $canonical => $spec) {
      if (!in_array($canonical, NormalizedPostback::CANONICAL_FIELDS, true)) {
        $errors[] = "unknown canonical field '{$canonical}'";
      }
      if (!is_string($spec) && !(is_array($spec) && (isset($spec['param']) || isset($spec['json'])))) {
        $errors[] = "field '{$canonical}' needs a param name or json path";
      }
      if (is_array($spec) && isset($spec['cast']) && !in_array($spec['cast'], ['int', 'float', 'bool', 'crc32'], true)) {
        $errors[] = "field '{$canonical}' has an unknown cast";
      }
    }
    foreach (NormalizedPostback::REQUIRED_FIELDS as $req) {
      if (!isset($fields[$req])) {
        $errors[] = "required field '{$req}' is not mapped";
      }
    }
    $cb = $map['chargeback'] ?? [];
    if ($cb && !in_array($cb['mode'] ?? '', ['bool_field', 'value_map', 'prefix', 'negative', 'none'], true)) {
      $errors[] = 'chargeback.mode must be bool_field, value_map, prefix, negative or none';
    }
    $sig = $map['signature'] ?? ['type' => 'none'];
    if (!in_array($sig['type'] ?? 'none', ['none', 'param_hash'], true)) {
      $errors[] = 'signature.type must be none or param_hash';
    } elseif (($sig['type'] ?? 'none') === 'param_hash') {
      if (empty($sig['param'])) {
        $errors[] = 'signature.param is required';
      }
      if (!in_array($sig['algorithm'] ?? 'hmac_sha256', ['hmac_sha256', 'hmac_sha1', 'sha256', 'sha1', 'md5'], true)) {
        $errors[] = 'signature.algorithm must be hmac_sha256, hmac_sha1, sha256, sha1 or md5';
      }
      if (isset($sig['payload']) && !in_array($sig['payload'], ['params', 'full_url', 'raw_url'], true)) {
        $errors[] = 'signature.payload must be params, full_url or raw_url';
      }
    }
    if (isset($map['ignore'])) {
      $ig = $map['ignore'];
      if (!is_array($ig)) {
        $errors[] = 'ignore must be an object';
      } else {
        if (isset($ig['values']) && (empty($ig['field']) || !is_array($ig['values']))) {
          $errors[] = 'ignore needs a field and a values list';
        }
        if (isset($ig['tid_prefixes']) && !is_array($ig['tid_prefixes'])) {
          $errors[] = 'ignore.tid_prefixes must be a list';
        }
      }
    }
    return $errors;
  }
}
