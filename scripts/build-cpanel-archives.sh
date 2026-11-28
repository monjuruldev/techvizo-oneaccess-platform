#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLATFORM_DIR="$ROOT_DIR/platform"
DIST_DIR="$ROOT_DIR/dist"
mkdir -p "$DIST_DIR"
STAGE="$(mktemp -d "$DIST_DIR/.stage-shieldpass.XXXXXXXX")"
trap 'rm -rf "$STAGE"' EXIT

mkdir -p "$STAGE/platform"
cd "$PLATFORM_DIR"
test -s public/build/manifest.json
rsync -aR --no-links \
    --exclude='.DS_Store' --exclude='__MACOSX' --exclude='*.log' \
    --exclude='.env*' --exclude='*.sqlite*' --exclude='*.db*' \
    --exclude='/bootstrap/cache/***' --exclude='*.pem' --exclude='*.key' \
    app/ bootstrap/ config/ database/migrations/ database/factories/ database/seeders/ \
    resources/ routes/ public/build/ public/brand/ public/index.php public/.htaccess \
    public/favicon.svg public/favicon.ico public/apple-touch-icon.png public/robots.txt \
    artisan composer.json composer.lock .htaccess "$STAGE/platform/"

(cd "$STAGE/platform" && zip -rq "$STAGE/shieldpass-cpanel-update-patch.zip" .)
cp .env.example "$STAGE/platform/.env.example"
grep -Eq '^APP_KEY=[[:space:]]*$' "$STAGE/platform/.env.example"
mkdir -p "$STAGE/platform"/{bootstrap/cache,storage/app/{private,public,plugins},storage/framework/{cache/data,sessions,views},storage/logs}
cp "$DIST_DIR/shieldpass-connect.zip" "$STAGE/platform/storage/app/plugins/"
(
    cd "$STAGE/platform"
    composer install --no-dev --optimize-autoloader --no-interaction --no-scripts
    zip -rq "$STAGE/shieldpass-laravel-cpanel-installable.zip" .
)
for archive in shieldpass-cpanel-update-patch.zip shieldpass-laravel-cpanel-installable.zip; do
    unzip -tq "$STAGE/$archive"
    mv "$STAGE/$archive" "$DIST_DIR/$archive"
done
