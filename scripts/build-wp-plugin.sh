#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLUGIN_DIR="$ROOT_DIR/wp-plugin/techvizo-rmb-connect"
DIST_DIR="$ROOT_DIR/dist"
LARAVEL_PLUGIN_DIR="$ROOT_DIR/platform/storage/app/plugins"
LARAVEL_BUNDLED_DIR="$ROOT_DIR/platform/resources/plugins"
ZIP_NAME="techvizo-rmb-connect.zip"

echo "==> Lint-checking WordPress plugin PHP files..."
find "$PLUGIN_DIR" -name "*.php" -print0 | xargs -0 -n1 php -l

mkdir -p "$DIST_DIR" "$LARAVEL_PLUGIN_DIR" "$LARAVEL_BUNDLED_DIR"
rm -f "$DIST_DIR/$ZIP_NAME"

echo "==> Packaging $ZIP_NAME..."
(
    cd "$ROOT_DIR/wp-plugin"
    zip -rq "$DIST_DIR/$ZIP_NAME" "techvizo-rmb-connect" -x "*.DS_Store" "*__MACOSX*"
)

cp "$DIST_DIR/$ZIP_NAME" "$LARAVEL_PLUGIN_DIR/$ZIP_NAME"
cp "$DIST_DIR/$ZIP_NAME" "$LARAVEL_BUNDLED_DIR/$ZIP_NAME"

echo "==> Built WordPress plugin archive:"
ls -lh "$DIST_DIR/$ZIP_NAME"
echo "==> Synced to Laravel storage: $LARAVEL_PLUGIN_DIR/$ZIP_NAME"
echo "==> Bundled inside Laravel resources: $LARAVEL_BUNDLED_DIR/$ZIP_NAME"
