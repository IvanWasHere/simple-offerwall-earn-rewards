<?php

/**
 * Unit-test bootstrap: no WordPress. Only pure classes are tested here (§17.1);
 * the handful of WP helpers they touch are stubbed below. DB-backed services are
 * covered by the integration flow (see tests/integration-smoke.sh).
 */

define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);

$GLOBALS['ow_earn_reward_test_options'] = [];

function wp_json_encode($data, $flags = 0) { return json_encode($data, $flags); }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); }
function get_option($k, $d = false) { return $GLOBALS['ow_earn_reward_test_options'][$k] ?? $d; }
function update_option($k, $v) { $GLOBALS['ow_earn_reward_test_options'][$k] = $v; return true; }
function add_option($k, $v) { $GLOBALS['ow_earn_reward_test_options'][$k] = $v; return true; }
function current_time($type) { return $type === 'timestamp' ? time() : gmdate($type === 'mysql' ? 'Y-m-d H:i:s' : $type); }
function apply_filters($tag, $value) { return $value; }
function is_email($e) { return (bool) filter_var($e, FILTER_VALIDATE_EMAIL); }
function __($s) { return $s; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function wp_kses($s, $allowed) {
  // test stub: keep allowed tags, drop their disallowed attributes and javascript: links
  $s = strip_tags((string) $s, array_map(fn($t) => "<{$t}>", array_keys($allowed)));
  return preg_replace_callback('/<(\w+)([^>]*)>/', function ($m) use ($allowed) {
    $keep = '';
    preg_match_all('/(\w+)="([^"]*)"/', $m[2], $attrs, PREG_SET_ORDER);
    foreach ($attrs as [, $name, $val]) {
      if (isset($allowed[strtolower($m[1])][strtolower($name)]) && !preg_match('/^\s*javascript:/i', $val)) $keep .= " {$name}=\"{$val}\"";
    }
    return "<{$m[1]}{$keep}>";
  }, $s);
}
function sanitize_text_field($s) { return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $s))); }
function esc_url_raw($url, $protocols = null) {
  $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
  return ($protocols === null || in_array($scheme, $protocols, true)) ? str_replace([' ', '"', "'", '<', '>'], ['%20', '', '', '', ''], $url) : '';
}

require __DIR__ . '/../vendor/autoload.php';

function ow_earn_reward_fixture(string $name): array
{
  return json_decode(file_get_contents(__DIR__ . '/fixtures/' . $name), true);
}
