<?php

/*
 * Refresh static_api offer catalogs from the shell, printing each step.
 *
 *   wp --path=<wp-root> eval-file scripts/refresh-offers.php                 # every static_api network (enabled or not, not archived)
 *   wp --path=<wp-root> eval-file scripts/refresh-offers.php ayet_static     # only the given network code(s)
 *   php scripts/refresh-offers.php [code …]                                  # without WP-CLI
 */

if (!defined('ABSPATH')) {
  if (PHP_SAPI !== 'cli') {
    exit();
  }
  $wpLoad = dirname(__DIR__, 4) . '/wp-load.php';
  if (!is_file($wpLoad)) {
    fwrite(STDERR, "wp-load.php not found at {$wpLoad}\n");
    exit(1);
  }
  $args = array_slice($argv, 1);
  require $wpLoad;
}

use SimpleOfferwall\Models\Providers;
use SimpleOfferwall\Services\OfferCatalogService;

if (!class_exists(OfferCatalogService::class)) {
  fwrite(STDERR, "SimpleOfferwall is not active — activate the plugin first.\n");
  exit(1);
}

$log = function (string $msg): void {
  $line = '[' . date('H:i:s') . '] ' . $msg;
  class_exists('WP_CLI') ? WP_CLI::log($line) : print($line . PHP_EOL);
};

$codes = array_values(array_filter((array) ($args ?? [])));
if (!$codes) {
  $codes = array_map(fn($p) => $p->code, array_filter(Providers::all_(), fn($p) => $p->integration_mode === 'static_api' && empty($p->archived_at)));
  $log('No network given — refreshing all static_api networks: ' . ($codes ? implode(', ', $codes) : '(none)'));
}

$failed = 0;
foreach ($codes as $code) {
  $log(str_repeat('─', 60));
  $result = OfferCatalogService::refresh((string) $code, $log);
  $failed += $result['ok'] ? 0 : 1;
}
$log(str_repeat('─', 60));
$log(sprintf('Finished %d network(s), %d failed', count($codes), $failed));

if ($failed && class_exists('WP_CLI')) {
  WP_CLI::halt(1);
}
exit($failed ? 1 : 0);
