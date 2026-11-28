#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLUGIN_DIR="$ROOT_DIR/wp-plugin/shieldpax-connect"
DIST_DIR="$ROOT_DIR/dist"
LARAVEL_PLUGIN_DIR="$ROOT_DIR/platform/storage/app/plugins"
LARAVEL_BUNDLED_DIR="$ROOT_DIR/platform/resources/plugins"
ZIP_NAME="shieldpax-connect.zip"

echo "==> Lint-checking WordPress plugin PHP files..."
find "$PLUGIN_DIR" -name "*.php" -print0 | xargs -0 -n1 php -l

mkdir -p "$DIST_DIR" "$LARAVEL_PLUGIN_DIR" "$LARAVEL_BUNDLED_DIR"
STAGE="$(mktemp -d "$DIST_DIR/.stage-wordpress.XXXXXXXX")"
trap 'rm -rf "$STAGE"' EXIT

echo "==> Packaging $ZIP_NAME..."
# WordPress upgrades identify an installed plugin by its directory and entry file.
cp -R "$PLUGIN_DIR" "$STAGE/shieldpass-connect"
mv "$STAGE/shieldpass-connect/shieldpax-connect.php" "$STAGE/shieldpass-connect/shieldpass-connect.php"
(
    cd "$STAGE"
    zip -rq "$ZIP_NAME" "shieldpass-connect" -x "*.DS_Store" "*__MACOSX*"
)
unzip -tq "$STAGE/$ZIP_NAME"
mv "$STAGE/$ZIP_NAME" "$DIST_DIR/$ZIP_NAME"

cp "$DIST_DIR/$ZIP_NAME" "$LARAVEL_PLUGIN_DIR/$ZIP_NAME"
cp "$DIST_DIR/$ZIP_NAME" "$LARAVEL_BUNDLED_DIR/$ZIP_NAME"

echo "==> Built WordPress plugin archive:"
ls -lh "$DIST_DIR/$ZIP_NAME"
echo "==> Synced to Laravel storage: $LARAVEL_PLUGIN_DIR/$ZIP_NAME"
echo "==> Bundled inside Laravel resources: $LARAVEL_BUNDLED_DIR/$ZIP_NAME"
