#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DIST_DIR="$ROOT_DIR/dist"
RES_CONN_DIR="$ROOT_DIR/platform/resources/connectors"

mkdir -p "$DIST_DIR" "$RES_CONN_DIR"

echo "==> 1/3 Building WordPress / WooCommerce Connector (shieldpax-connect.zip)..."
bash "$ROOT_DIR/scripts/build-wp-plugin.sh"

echo "==> 2/3 Lint-checking & packaging Laravel Connector (shieldpax-laravel-connect.zip)..."
find "$ROOT_DIR/connectors/shieldpax-laravel" -name "*.php" -print0 | xargs -0 -n1 php -l
rm -f "$DIST_DIR/shieldpax-laravel-connect.zip"
(
    cd "$ROOT_DIR/connectors"
    zip -rq "$DIST_DIR/shieldpax-laravel-connect.zip" "shieldpax-laravel" -x "*.DS_Store" "*__MACOSX*"
)
cp "$DIST_DIR/shieldpax-laravel-connect.zip" "$RES_CONN_DIR/shieldpax-laravel-connect.zip"
ls -lh "$DIST_DIR/shieldpax-laravel-connect.zip"

echo "==> 3/4 Lint-checking & packaging Magento 2 / Adobe Commerce Module (shieldpax-magento-connect.zip)..."
find "$ROOT_DIR/connectors/shieldpax-magento" -name "*.php" -print0 | xargs -0 -n1 php -l
find "$ROOT_DIR/connectors/shieldpax-magento" -name "*.xml" -print0 | xargs -0 -n1 php -r 'libxml_use_internal_errors(true); if (simplexml_load_file($argv[1]) === false) { fwrite(STDERR, "Invalid XML: ".$argv[1]."\n"); exit(1); } echo "Valid XML: ".$argv[1]."\n";'
rm -f "$DIST_DIR/shieldpax-magento-connect.zip"
(
    cd "$ROOT_DIR/connectors"
    zip -rq "$DIST_DIR/shieldpax-magento-connect.zip" "shieldpax-magento" -x "*.DS_Store" "*__MACOSX*"
)
cp "$DIST_DIR/shieldpax-magento-connect.zip" "$RES_CONN_DIR/shieldpax-magento-connect.zip"
ls -lh "$DIST_DIR/shieldpax-magento-connect.zip"

echo "==> 4/4 Packaging Installable Shopify App Manifest (shieldpax-shopify-app.zip)..."
rm -f "$DIST_DIR/shieldpax-shopify-app.zip"
(
    cd "$ROOT_DIR/connectors"
    zip -rq "$DIST_DIR/shieldpax-shopify-app.zip" "shieldpax-shopify" -x "*.DS_Store" "*__MACOSX*"
)
cp "$DIST_DIR/shieldpax-shopify-app.zip" "$RES_CONN_DIR/shieldpax-shopify-app.zip"
ls -lh "$DIST_DIR/shieldpax-shopify-app.zip"

echo "==> All 4 ShieldPax connectors built and synced cleanly!"
