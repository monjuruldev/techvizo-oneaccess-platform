#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLATFORM_DIR="$ROOT_DIR/platform"
DIST_DIR="$ROOT_DIR/dist"
STAGE_DIR="$ROOT_DIR/dist/.stage-shieldpass"
ARCHIVE_PATH="$DIST_DIR/shieldpass-laravel-cpanel-installable.zip"

echo "==> 1/4 Building Platform Connectors (WordPress, Shopify, Laravel, Magento .zip)..."
bash "$ROOT_DIR/scripts/build-connectors.sh"

echo "==> 2/4 Building production React + Tailwind frontend assets..."
(
    cd "$PLATFORM_DIR"
    npm run build
)

echo "==> 3/4 Preparing clean cPanel installable staging tree..."
rm -rf "$STAGE_DIR" "$ARCHIVE_PATH"
mkdir -p "$STAGE_DIR"

# Copy Laravel application excluding dev/local artifacts
rsync -a \
    --exclude=".git" \
    --exclude="node_modules" \
    --exclude=".env" \
    --exclude="database/*.sqlite" \
    --exclude="storage/app/installed.lock" \
    --exclude="storage/logs/*.log" \
    --exclude="storage/framework/cache/data/*" \
    --exclude="storage/framework/sessions/*" \
    --exclude="storage/framework/views/*.php" \
    --exclude="bootstrap/cache/*.php" \
    --exclude=".phpunit.result.cache" \
    --exclude="tests" \
    "$PLATFORM_DIR/" "$STAGE_DIR/"

# Ensure required writable directories exist with .gitkeep
mkdir -p \
    "$STAGE_DIR/storage/app/plugins" \
    "$STAGE_DIR/storage/framework/cache/data" \
    "$STAGE_DIR/storage/framework/sessions" \
    "$STAGE_DIR/storage/framework/views" \
    "$STAGE_DIR/storage/logs" \
    "$STAGE_DIR/bootstrap/cache"

# Copy embedded WP plugin zip & production .env template with a unique generated APP_KEY
cp "$DIST_DIR/shieldpass-connect.zip" "$STAGE_DIR/storage/app/plugins/shieldpass-connect.zip"
cp "$PLATFORM_DIR/.env.example" "$STAGE_DIR/.env"
FRESH_KEY="$(php -r 'echo "base64:".base64_encode(random_bytes(32));')"
php -r '$f=$argv[1]; $k=$argv[2]; $c=file_get_contents($f); $c=preg_replace("/^APP_KEY=.*$/m","APP_KEY=".$k,$c,1); file_put_contents($f,$c);' "$STAGE_DIR/.env" "$FRESH_KEY"

# Optimize production autoloader inside staging copy (no dev packages)
echo "==> 4/4 Installing optimized production Composer vendor dependencies in staging..."
(
    cd "$STAGE_DIR"
    composer install --no-dev --optimize-autoloader --no-interaction --no-scripts
)

echo "==> Creating $ARCHIVE_PATH..."
(
    cd "$STAGE_DIR"
    zip -rq "$ARCHIVE_PATH" . -x "*.DS_Store" "*__MACOSX*"
)

rm -rf "$STAGE_DIR"

echo "==> Production cPanel Laravel installable archive ready:"
ls -lh "$ARCHIVE_PATH"
