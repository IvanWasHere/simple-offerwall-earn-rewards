#!/usr/bin/env bash
# Build the installable plugin zip: <out>/simple-offerwall-earn-rewards-<version>.zip
#
#   .github/scripts/build-release.sh                 # version from the plugin header
#   .github/scripts/build-release.sh 0.1.0           # must match the plugin header (CI passes the tag)
#   SKIP_ASSETS=1 .github/scripts/build-release.sh   # use the committed assets/dist instead of rebuilding
#   OUT_DIR=/tmp/out .github/scripts/build-release.sh
#
# Works on a temporary copy of the tracked files: your working tree and local vendor/ are never touched.
# Everything listed in .distignore (website, docs/screenshots, tests, React sources, tooling) is left out.
set -euo pipefail

SLUG="simple-offerwall-earn-rewards"
ROOT="$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"
OUT_DIR="${OUT_DIR:-$ROOT/build}"
HEADER_VERSION="$(sed -nE 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([^[:space:]]+).*/\1/p' "$ROOT/simple-offerwall-earn-rewards.php" | head -1)"
VERSION="${1:-$HEADER_VERSION}"
VERSION="${VERSION#v}"

log() { printf '\n\033[1;34m▶ %s\033[0m\n' "$*"; }
fail() { printf '\n\033[1;31m✖ %s\033[0m\n' "$*" >&2; exit 1; }

[ -n "$HEADER_VERSION" ] || fail "Could not read 'Version:' from simple-offerwall-earn-rewards.php"
[ "$VERSION" = "$HEADER_VERSION" ] || fail "Version $VERSION does not match the plugin header ($HEADER_VERSION). Bump 'Version:' in simple-offerwall-earn-rewards.php first."
grep -q "define('OW_EARN_REWARD_VERSION', '$HEADER_VERSION')" "$ROOT/simple-offerwall-earn-rewards.php" || fail "OW_EARN_REWARD_VERSION in simple-offerwall-earn-rewards.php does not match Version: $HEADER_VERSION"
STABLE_TAG="$(sed -nE 's/^Stable tag:[[:space:]]*([^[:space:]]+).*/\1/p' "$ROOT/readme.txt" | head -1)"
[ -z "$STABLE_TAG" ] || [ "$STABLE_TAG" = "$HEADER_VERSION" ] || echo "⚠ readme.txt 'Stable tag: $STABLE_TAG' differs from $HEADER_VERSION"

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
SRC="$WORK/src"
PKG="$WORK/pkg/$SLUG"
mkdir -p "$SRC" "$PKG" "$OUT_DIR"

log "Copying tracked files (version $VERSION)"
(cd "$ROOT" && git ls-files -z --cached --others --exclude-standard | rsync -a --from0 --files-from=- ./ "$SRC/")

if [ "${SKIP_ASSETS:-0}" != "1" ]; then
  for app in user admin; do
    log "Building React app: $app"
    (cd "$SRC/resources/react/$app" && npm ci --no-audit --no-fund --loglevel=error && npm run build)
  done
fi

log "Installing production PHP dependencies"
# the post-autoload-dump hook runs "bones rename", which rewrites WP Bones to the SimpleOfferwall\WPBones namespace;
# regenerate the optimized autoloader afterwards (without scripts) so the class map uses the renamed classes
(cd "$SRC" && composer install --no-dev --prefer-dist --no-interaction --no-progress \
  && composer dump-autoload --no-dev --optimize --no-scripts --no-interaction)

log "Assembling package (excluding .distignore)"
rsync -a --exclude-from="$ROOT/.distignore" "$SRC/" "$PKG/"

# WordPress.org / Plugin Check reject hidden files anywhere (vendor packages can ship .gitignore, .editorconfig, …)
find "$PKG" -mindepth 1 -name '.*' -prune -exec rm -rf {} +
# …and shell scripts, signing keys and other development files that Composer packages ship. Licence files stay.
rm -rf "$PKG/vendor/paragonie/random_compat/"{build-phar.sh,dist,psalm.xml} \
       "$PKG/vendor/defuse/php-encryption/"{dist,docs} \
       "$PKG/vendor/wpbones/wpbones/src/Console/"{bin,stubs}

log "Verifying package"
for must in simple-offerwall-earn-rewards.php uninstall.php readme.txt LICENSE languages vendor/autoload.php \
            assets/dist/user/main.js assets/dist/user/main.css assets/dist/admin/main.js assets/dist/admin/main.css \
            assets/themes/default/index.php resources/views/admin/app.php; do
  [ -e "$PKG/$must" ] || fail "Missing from package: $must"
done
for never in website docs tests scripts theme-docs.md simple-offerwall-plan.md deploy.php phpunit.xml.dist .gitignore .distignore resources/react .github node_modules bones; do
  [ ! -e "$PKG/$never" ] || fail "Must not be in package: $never"
done
if find "$PKG" -name node_modules -o -name '*.jpg' -path '*screenshots*' | grep -q .; then fail "Package contains node_modules or screenshots"; fi
BAD="$(find "$PKG" -type f \( -name '*.sh' -o -name '*.phar*' -o -name '*.asc' -o -name '*.sig' -o -name '*.stub' -o -name '*.exe' -o -name '*.bat' -o -name '*.zip' -o -name '*.gz' -o -name '*.tar' -o -name Makefile \))"
[ -z "$BAD" ] || fail "Files WordPress.org may reject: $BAD"
[ ! -d "$PKG/vendor/phpunit" ] || fail "Dev dependencies (phpunit) found in vendor/"
grep -rq "namespace SimpleOfferwall\\\\WPBones" "$PKG/vendor/wpbones/wpbones/src" || fail "WP Bones namespace was not renamed (bones rename)"
php -r '
  $l = require $argv[1] . "/vendor/autoload.php";
  foreach (["SimpleOfferwall\\WPBones\\Database\\Model", "SimpleOfferwall\\Services\\ThemeService", "SimpleOfferwall\\API\\Admin\\MediaController", "Defuse\\Crypto\\Crypto"] as $c) {
    if (!$l->findFile($c)) { fwrite(STDERR, "autoloader cannot resolve $c\n"); exit(1); }
  }' "$PKG" || fail "Autoloader check failed"
find "$PKG" -name '*.php' -not -path '*/vendor/*' -print0 | xargs -0 -n1 php -l >/dev/null || fail "PHP syntax error"

ZIP="$OUT_DIR/$SLUG-$VERSION.zip"
log "Creating $ZIP"
rm -f "$ZIP"
(cd "$WORK/pkg" && zip -qrX "$ZIP" "$SLUG")
echo "size: $(du -h "$ZIP" | cut -f1), files: $(unzip -l "$ZIP" | tail -1 | awk '{print $2}')"

# expose to GitHub Actions
if [ -n "${GITHUB_OUTPUT:-}" ]; then
  { echo "zip=$ZIP"; echo "version=$VERSION"; } >> "$GITHUB_OUTPUT"
fi
