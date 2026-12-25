<?php

namespace SimpleOfferwall\Models;

use SimpleOfferwall\WPBones\Database\Model;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Base for every wp_ow_earn_reward_* model: the WP Bones query builder (Users::where(...)->get())
 * plus prepared-statement helpers for the hot paths (atomic counters, upserts, pagination).
 * All SQL goes through $wpdb->prepare() (§16).
 */
abstract class BaseModel extends Model
{
  /** Columns stored as JSON text and decoded on read. */
  protected static array $jsonColumns = [];

  public static function t(): string
  {
    global $wpdb;
    return $wpdb->prefix . (new \ReflectionClass(static::class))->getDefaultProperties()['table'];
  }

  public static function db(): \wpdb
  {
    global $wpdb;
    return $wpdb;
  }

  public static function findById(int $id): ?object
  {
    $row = self::db()->get_row(self::db()->prepare('SELECT * FROM ' . static::t() . ' WHERE id = %d', $id));
    return $row ? static::hydrate($row) : null;
  }

  public static function findOneBy(array $where): ?object
  {
    [$sql, $args] = self::whereSql($where);
    $row = self::db()->get_row(self::db()->prepare('SELECT * FROM ' . static::t() . " WHERE {$sql} LIMIT 1", ...$args));
    return $row ? static::hydrate($row) : null;
  }

  public static function findAllBy(array $where, string $orderBy = 'id DESC', int $limit = 500): array
  {
    [$sql, $args] = self::whereSql($where);
    $orderBy = self::safeOrder($orderBy);
    $args[] = $limit;
    $rows = self::db()->get_results(self::db()->prepare('SELECT * FROM ' . static::t() . " WHERE {$sql} ORDER BY {$orderBy} LIMIT %d", ...$args));
    return array_map([static::class, 'hydrate'], $rows ?: []);
  }

  public static function insertRow(array $data): int
  {
    $data = static::encodeJson($data);
    $ok = self::db()->insert(static::t(), $data);
    if ($ok === false) {
      throw new \RuntimeException(esc_html('DB insert failed on ' . static::t() . ': ' . self::db()->last_error));
    }
    return (int) self::db()->insert_id;
  }

  public static function updateRow(int $id, array $data): bool
  {
    $data = static::encodeJson($data);
    return self::db()->update(static::t(), $data, ['id' => $id]) !== false;
  }

  public static function deleteRow(int $id): bool
  {
    return self::db()->delete(static::t(), ['id' => $id]) !== false;
  }

  public static function countBy(array $where): int
  {
    [$sql, $args] = self::whereSql($where);
    $q = 'SELECT COUNT(*) FROM ' . static::t() . " WHERE {$sql}";
    return (int) self::db()->get_var($args ? self::db()->prepare($q, ...$args) : $q);
  }

  /**
   * Paginate with a raw WHERE fragment (placeholders + args).
   * @return array{items: array, total: int, page: int, per_page: int}
   */
  public static function paginate(string $where, array $args, int $page, int $perPage, string $orderBy = 'id DESC', string $select = '*'): array
  {
    $page = max(1, $page);
    $perPage = max(1, min(200, $perPage));
    $orderBy = self::safeOrder($orderBy);
    $where = $where ?: '1=1';
    $countSql = 'SELECT COUNT(*) FROM ' . static::t() . " WHERE {$where}";
    $total = (int) self::db()->get_var($args ? self::db()->prepare($countSql, ...$args) : $countSql);
    $sql = "SELECT {$select} FROM " . static::t() . " WHERE {$where} ORDER BY {$orderBy} LIMIT %d OFFSET %d";
    $rows = self::db()->get_results(self::db()->prepare($sql, ...array_merge($args, [$perPage, ($page - 1) * $perPage])));
    return [
      'items' => array_map([static::class, 'hydrate'], $rows ?: []),
      'total' => $total,
      'page' => $page,
      'per_page' => $perPage,
    ];
  }

  public static function hydrate(object $row): object
  {
    foreach (static::$jsonColumns as $col) {
      if (property_exists($row, $col) && is_string($row->$col)) {
        $decoded = json_decode($row->$col, true);
        $row->$col = $decoded === null && $row->$col !== 'null' ? $row->$col : $decoded;
      }
    }
    return $row;
  }

  protected static function encodeJson(array $data): array
  {
    foreach ($data as $k => $v) {
      if (in_array($k, static::$jsonColumns, true) && $v !== null && !is_string($v)) {
        $data[$k] = wp_json_encode($v);
      } elseif (is_bool($v)) {
        $data[$k] = $v ? 1 : 0;
      }
    }
    return $data;
  }

  /** ['status' => 'active', 'user_id' => 4] → ["status = %s AND user_id = %d", args] */
  protected static function whereSql(array $where): array
  {
    if (!$where) {
      return ['1=1', []];
    }
    $parts = [];
    $args = [];
    foreach ($where as $col => $val) {
      $col = preg_replace('/[^a-z0-9_]/i', '', (string) $col);
      if ($val === null) {
        $parts[] = "{$col} IS NULL";
      } elseif (is_array($val)) {
        $parts[] = "{$col} IN (" . implode(',', array_fill(0, count($val), is_int(reset($val)) ? '%d' : '%s')) . ')';
        array_push($args, ...array_values($val));
      } else {
        $parts[] = "{$col} = " . (is_int($val) ? '%d' : (is_float($val) ? '%f' : '%s'));
        $args[] = $val;
      }
    }
    return [implode(' AND ', $parts), $args];
  }

  /** Allow only "col [ASC|DESC], col2 ..." in ORDER BY. */
  protected static function safeOrder(string $orderBy): string
  {
    $parts = [];
    foreach (explode(',', $orderBy) as $p) {
      if (preg_match('/^\s*([a-z0-9_.]+)(\s+(asc|desc))?\s*$/i', $p, $m)) {
        $parts[] = $m[1] . (isset($m[3]) ? ' ' . strtoupper($m[3]) : '');
      }
    }
    return $parts ? implode(', ', $parts) : 'id DESC';
  }
}
