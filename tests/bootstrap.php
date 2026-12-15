<?php

/**
 * Unit-test bootstrap: no WordPress. Only pure classes are tested here (§17.1);
 * the handful of WP helpers they touch are stubbed below. DB-backed services are
 * covered by the integration flow (see tests/integration-smoke.sh).
 */

define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);

$GLOBALS['sow_test_options'] = [];

function wp_json_encode($data, $flags = 0) { return json_encode($data, $flags); }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); }
function get_option($k, $d = false) { return $GLOBALS['sow_test_options'][$k] ?? $d; }
function update_option($k, $v) { $GLOBALS['sow_test_options'][$k] = $v; return true; }
function add_option($k, $v) { $GLOBALS['sow_test_options'][$k] = $v; return true; }
function current_time($type) { return $type === 'timestamp' ? time() : gmdate($type === 'mysql' ? 'Y-m-d H:i:s' : $type); }
function apply_filters($tag, $value) { return $value; }
function is_email($e) { return (bool) filter_var($e, FILTER_VALIDATE_EMAIL); }
function __($s) { return $s; }

require __DIR__ . '/../vendor/autoload.php';

function sow_fixture(string $name): array
{
  return json_decode(file_get_contents(__DIR__ . '/fixtures/' . $name), true);
}
