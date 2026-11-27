# ShieldPass Platform

Centralised Multi-Platform Client Website Access & Management Platform for **WordPress**, **WooCommerce**, **Shopify**, **Laravel**, and **Magento / Adobe Commerce** agencies.

## Architecture

- **`platform/`** — Production Laravel 13 + Inertia.js + React + Tailwind CSS + MySQL central dashboard with built-in cPanel Web Installer (`/install`), TOTP & Email OTP 2FA, multi-tenant RBAC, encrypted integration secrets, one-click signed SSO handoff, immediate offboarding revocation, health monitoring, cPanel/WHM launcher, and CSV audit export.
- **`wp-plugin/shieldpass-connect/`** — Official WordPress & WooCommerce Connector Plugin (`ShieldPass Connect` v1.3.0) with HMAC-SHA256 signature verification, atomic replay protection, Direct `wp-login.php` Shield, WP User Lock, scheduled password rotation, and instant remote `WP_Session_Tokens` destruction.
- **`connectors/shieldpass-laravel/`** — Official Laravel 10–13 Connector Package (`shieldpass/laravel-connect` v1.0.0) with `php artisan shieldpass:connect`, passwordless HMAC-SHA256 SSO (`/shieldpass/sso/callback`), Filament/Nova/Breeze guard support, DB/Cache/Composer telemetry, and instant session + Sanctum token revocation.
- **`connectors/shieldpass-magento/`** — Official Magento 2.4+ & Adobe Commerce Module (`ShieldPass_Connect` v1.0.0) with `bin/magento shieldpass:connect`, passwordless Admin SSO (`/shieldpass/sso/callback`), encrypted `core_config_data` secrets, edition/module/admin-user telemetry (`/rest/V1/shieldpass/*`), and instant `admin_user_session` + OAuth revocation (plus native Magento 2 REST API Integration Bearer Token fallback).
- **`connectors/shieldpass-shopify/`** — Official Installable Shopify App (`ShieldPass Connect` v1.0.0) with `shopify.app.toml` CLI manifest, Shopify Partners OAuth 2.0 1-click install (`/shopify/install`, `/shopify/callback`), embedded Shopify Admin screen (`/shopify/app`), real-time HMAC-verified webhooks (`/api/v1/shopify/webhooks`), mandatory GDPR compliance webhooks (`/api/v1/shopify/gdpr`), encrypted Admin API Access Token (`shpat_...`), Collaborator Code tracking, and **Shopify Plus Multipass** (AES-128-CBC + HMAC-SHA256) SSO.
- **`dist/`** — Ready-to-install build archives:
  - `dist/shieldpass-laravel-cpanel-installable.zip` — Upload directly to cPanel & open `/install` in your browser.
  - `dist/shieldpass-cpanel-update-patch.zip` — In-place cPanel update archive (preserves `.env`, `storage`, `vendor`).
  - `dist/shieldpass-connect.zip` — WordPress & WooCommerce connector plugin (`v1.3.0`).
  - `dist/shieldpass-shopify-app.zip` — Installable Shopify App CLI package (`shopify.app.toml` + `README.md`, `v1.0.0`).
  - `dist/shieldpass-laravel-connect.zip` — Laravel Composer connector package (`v1.0.0`).
  - `dist/shieldpass-magento-connect.zip` — Magento 2 / Adobe Commerce module (`v1.0.0`).

## Integration Documentation

Every platform guide is available both as interactive popups inside the ShieldPass dashboard (**Integrations**, **WP Plugin**, **Website Details**, **Support**) and as standalone Markdown documentation:

- [WordPress & WooCommerce Integration Guide](docs/wordpress-integration.md)
- [Shopify Installable App & OAuth Integration Guide](docs/shopify-integration.md)
- [Laravel Connector Integration Guide](docs/laravel-integration.md)
- [Magento 2 / Adobe Commerce Integration Guide](docs/magento-integration.md)

## Security Model (Zero Stored WordPress Passwords)

1. Employees sign into the central **ShieldPass** platform (Email + Password + TOTP / Email 2FA).
2. Team members only see client websites explicitly assigned to them with their permitted WordPress role.
3. Clicking **Login to WP** generates a short-lived (default 60s), single-use, HMAC-SHA256 signed token bound to a specific `site_key` and `jti` nonce, delivered via HTTPS `POST` handoff (never in `GET` URLs or logs).
4. `ShieldPass Connect` validates the signature, timestamp, and site key, atomically consumes the `jti` in `{prefix}shieldpass_used_tokens`, provisions/syncs the employee's managed WordPress user with the permitted role, establishes the WP auth session, and reports confirmation back to ShieldPass.
5. Deactivating/offboarding an employee immediately kills central sessions, invalidates unused tokens, revokes permissions, and dispatches signed `POST /wp-json/shieldpass/v1/revoke` calls to destroy active WordPress sessions across every connected site (with automatic cron retry for temporarily unreachable sites).

## Quick Start (Local Development)

```bash
cd platform
composer install
npm install && npm run build
cp .env.example .env
# Update DB_* settings in .env for your local MySQL server (or sqlite for quick local testing)
php artisan key:generate
php artisan migrate
php artisan shieldpass:create-admin --lock
php artisan serve
```

Or leave `storage/app/installed.lock` absent and visit `http://127.0.0.1:8000/install` to walk through the 4-step Web Installer GUI.

## Packaging Installable Releases

```bash
# Build all platform connector archives (WordPress, Laravel, Magento)
bash scripts/build-connectors.sh

# Build full cPanel installable Laravel archive (dist/shieldpass-laravel-cpanel-installable.zip)
bash scripts/build-cpanel-installer.sh
```

See [DEPLOYMENT.md](DEPLOYMENT.md) for step-by-step cPanel installation, cron setup, and WordPress pairing instructions.
