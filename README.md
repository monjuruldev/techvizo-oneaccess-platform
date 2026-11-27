# ShieldPass Platform

Centralised Client Website Access & Management Platform for WordPress and WooCommerce agencies.

## Architecture

- **`platform/`** — Production Laravel 13 + Inertia.js + React + Tailwind CSS + MySQL central dashboard with built-in cPanel Web Installer (`/install`), TOTP & Email OTP 2FA, multi-tenant RBAC, encrypted integration secrets, one-click signed SSO handoff, immediate offboarding revocation, health monitoring, and CSV audit export.
- **`wp-plugin/shieldpass-connect/`** — Custom WordPress Connector Plugin (`ShieldPass Connect`) with HMAC-SHA256 signature verification, atomic DB-backed single-use token replay protection, managed per-employee WordPress user provisioning & role sync, Direct wp-login.php Shield, scheduled password rotation, ephemeral sessions, and instant remote `WP_Session_Tokens` destruction.
- **`dist/`** — Ready-to-install build archives:
  - `dist/shieldpass-laravel-cpanel-installable.zip` — Upload directly to cPanel & open `/install` in your browser.
  - `dist/shieldpass-connect.zip` — Upload directly in WordPress Admin → Plugins → Add New → Upload Plugin (also downloadable from ShieldPass → WP Plugin / Integration Settings).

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
# Build installable WordPress plugin archive (dist/shieldpass-connect.zip)
bash scripts/build-wp-plugin.sh

# Build full cPanel installable Laravel archive (dist/shieldpass-laravel-cpanel-installable.zip)
bash scripts/build-cpanel-installer.sh
```

See [DEPLOYMENT.md](DEPLOYMENT.md) for step-by-step cPanel installation, cron setup, and WordPress pairing instructions.
