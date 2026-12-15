#!/usr/bin/env bash
# Refresh static_api offer catalogs with step-by-step logs.
#   scripts/refresh-offers.sh               # all static_api networks
#   scripts/refresh-offers.sh ayet_static   # only these network codes
set -euo pipefail
PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd)"
WP_ROOT="$(cd "$PLUGIN_DIR/../../.." && pwd)"
exec wp --path="$WP_ROOT" eval-file "$PLUGIN_DIR/scripts/refresh-offers.php" "$@"
