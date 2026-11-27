#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DIST_DIR="$ROOT_DIR/dist"
RES_CONN_DIR="$ROOT_DIR/platform/resources/connectors"

mkdir -p "$DIST_DIR" "$RES_CONN_DIR"

echo "==> 1/3 Building WordPress / WooCommerce Connector (shieldpass-connect.zip)..."
bash "$ROOT_DIR/scripts/build-wp-plugin.sh"

echo "==> 2/3 Lint-checking & packaging Laravel Connector (shieldpass-laravel-connect.zip)..."
find "$ROOT_DIR/connectors/shieldpass-laravel" -name "*.php" -print0 | xargs -0 -n1 php -l
rm -f "$DIST_DIR/shieldpass-laravel-connect.zip"
(
    cd "$ROOT_DIR/connectors"
    zip -rq "$DIST_DIR/shieldpass-laravel-connect.zip" "shieldpass-laravel" -x "*.DS_Store" "*__MACOSX*"
)
cp "$DIST_DIR/shieldpass-laravel-connect.zip" "$RES_CONN_DIR/shieldpass-laravel-connect.zip"
ls -lh "$DIST_DIR/shieldpass-laravel-connect.zip"

echo "==> 3/4 Lint-checking & packaging Magento 2 / Adobe Commerce Module (shieldpass-magento-connect.zip)..."
find "$ROOT_DIR/connectors/shieldpass-magento" -name "*.php" -print0 | xargs -0 -n1 php -l
find "$ROOT_DIR/connectors/shieldpass-magento" -name "*.xml" -print0 | xargs -0 -n1 php -r 'libxml_use_internal_errors(true); if (simplexml_load_file($argv[1]) === false) { fwrite(STDERR, "Invalid XML: ".$argv[1]."\n"); exit(1); } echo "Valid XML: ".$argv[1]."\n";'
rm -f "$DIST_DIR/shieldpass-magento-connect.zip"
(
    cd "$ROOT_DIR/connectors"
    zip -rq "$DIST_DIR/shieldpass-magento-connect.zip" "shieldpass-magento" -x "*.DS_Store" "*__MACOSX*"
)
cp "$DIST_DIR/shieldpass-magento-connect.zip" "$RES_CONN_DIR/shieldpass-magento-connect.zip"
ls -lh "$DIST_DIR/shieldpass-magento-connect.zip"

echo "==> 4/4 Packaging Installable Shopify App Manifest (shieldpass-shopify-app.zip)..."
rm -f "$DIST_DIR/shieldpass-shopify-app.zip"
(
    cd "$ROOT_DIR/connectors"
    zip -rq "$DIST_DIR/shieldpass-shopify-app.zip" "shieldpass-shopify" -x "*.DS_Store" "*__MACOSX*"
)
cp "$DIST_DIR/shieldpass-shopify-app.zip" "$RES_CONN_DIR/shieldpass-shopify-app.zip"
ls -lh "$DIST_DIR/shieldpass-shopify-app.zip"

echo "==> All 4 ShieldPass connectors built and synced cleanly!"
