<?php

namespace SimpleOfferwall\Services;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Pure evaluator for the §8.4 JSON expression grammar:
 *   {"and": [...]} | {"or": [...]} | {"not": {...}} | {"field": "user.age_days", "op": "<", "value": 7}
 * Operators: == != > < >= <= in not_in contains. Short-circuited.
 */
class RuleEvaluator
{
  public const OPERATORS = ['==', '!=', '>', '<', '>=', '<=', 'in', 'not_in', 'contains'];

  public static function evaluate($expr, array $context): bool
  {
    if (!is_array($expr)) {
      return false;
    }
    if (isset($expr['and'])) {
      foreach ((array) $expr['and'] as $sub) {
        if (!self::evaluate($sub, $context)) {
          return false;
        }
      }
      return true;
    }
    if (isset($expr['or'])) {
      foreach ((array) $expr['or'] as $sub) {
        if (self::evaluate($sub, $context)) {
          return true;
        }
      }
      return false;
    }
    if (isset($expr['not'])) {
      return !self::evaluate($expr['not'], $context);
    }
    if (!isset($expr['field'], $expr['op'])) {
      return false;
    }
    $actual = self::resolve($context, (string) $expr['field']);
    return self::compare($actual, (string) $expr['op'], $expr['value'] ?? null);
  }

  public static function resolve(array $context, string $path)
  {
    if (array_key_exists($path, $context)) {
      return $context[$path];
    }
    $cur = $context;
    foreach (explode('.', $path) as $seg) {
      if (is_array($cur) && array_key_exists($seg, $cur)) {
        $cur = $cur[$seg];
      } elseif (is_object($cur) && isset($cur->$seg)) {
        $cur = $cur->$seg;
      } else {
        return null;
      }
    }
    return $cur;
  }

  public static function compare($actual, string $op, $expected): bool
  {
    $norm = function ($v) {
      if (is_bool($v)) {
        return $v ? 1 : 0;
      }
      if (is_string($v) && is_numeric($v)) {
        return $v + 0;
      }
      return $v;
    };
    switch ($op) {
      case '==':
        return $norm($actual) == $norm($expected);
      case '!=':
        return $norm($actual) != $norm($expected);
      case '>':
        return $actual !== null && $norm($actual) > $norm($expected);
      case '<':
        return $actual !== null && $norm($actual) < $norm($expected);
      case '>=':
        return $actual !== null && $norm($actual) >= $norm($expected);
      case '<=':
        return $actual !== null && $norm($actual) <= $norm($expected);
      case 'in':
        return in_array(is_string($actual) ? strtoupper($actual) : $actual, array_map(fn($v) => is_string($v) ? strtoupper($v) : $v, (array) $expected), false);
      case 'not_in':
        return !in_array(is_string($actual) ? strtoupper($actual) : $actual, array_map(fn($v) => is_string($v) ? strtoupper($v) : $v, (array) $expected), false);
      case 'contains':
        if (is_array($actual)) {
          return in_array($expected, $actual, false);
        }
        return is_string($actual) && $expected !== null && stripos($actual, (string) $expected) !== false;
    }
    return false;
  }

  /** Validate a rule expression tree; returns error string or null. */
  public static function validate($expr, int $depth = 0): ?string
  {
    if ($depth > 10) {
      return 'expression too deep';
    }
    if (!is_array($expr)) {
      return 'expression must be an object';
    }
    foreach (['and', 'or'] as $k) {
      if (isset($expr[$k])) {
        if (!is_array($expr[$k]) || !$expr[$k]) {
          return "'{$k}' must be a non-empty array";
        }
        foreach ($expr[$k] as $sub) {
          if ($e = self::validate($sub, $depth + 1)) {
            return $e;
          }
        }
        return null;
      }
    }
    if (isset($expr['not'])) {
      return self::validate($expr['not'], $depth + 1);
    }
    if (empty($expr['field']) || !is_string($expr['field'])) {
      return 'condition needs a field';
    }
    if (!in_array($expr['op'] ?? '', self::OPERATORS, true)) {
      return 'unknown operator ' . ($expr['op'] ?? '');
    }
    return null;
  }
}
