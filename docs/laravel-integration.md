# Laravel Integration Guide — ShieldPass

Connect Laravel 10, 11, 12, and 13 applications (including **Filament**, **Laravel Nova**, **Jetstream**, **Breeze**, and custom admin panels) with passwordless 1-click HMAC-SHA256 SSO, health/package telemetry, and instant remote session & Sanctum token revocation.

## Requirements
- PHP `8.2+` and Laravel `10.x` – `13.x`
- HTTPS enabled in production

## Step-by-Step Installation
1. Download **`shieldpass-laravel-connect.zip`** from **ShieldPass → Connectors / Integration Settings** (`/connectors/laravel/download`).
2. Extract it into `packages/shieldpass-laravel/` inside your client Laravel repository.
3. Register the path repository in the client app's `composer.json`:
   ```json
   "repositories": [
     { "type": "path", "url": "packages/shieldpass-laravel" }
   ]
   ```
4. Require the package, run the migrations for replay protection and encrypted connector state, and auto-connect with your `sp_api_...` key:
   ```bash
   composer require shieldpass/laravel-connect:@dev
   php artisan migrate
   php artisan shieldpass:connect "sp_api_YOUR_KEY_HERE" --admin-path=/admin
   ```
5. Optional: Publish `config/shieldpass-connect.php` to customize your auth guard (`web`, `admin`, `filament`), User model, or role mapping:
   ```bash
   php artisan vendor:publish --tag=shieldpass-config
   ```

## Protocol & Security Endpoints
- **SSO Callback:** `POST /shieldpass/sso/callback` (CSRF-exempt; strictly verified by HMAC-SHA256 signature + atomic `shieldpass_used_tokens` JTI consumption)
- **Signed Management API:** `POST /shieldpass/v1/{verify,health,revoke,restore,provision-user,rotate-secret,disconnect}`
- **Instant Revocation:** Deletes DB `sessions` rows, deletes Sanctum `personal_access_tokens`, rotates `remember_token`, and sets `is_active = false` if present.

The connector stores new credentials and rotations in the encrypted connection record. Upgrading installations can keep their existing environment settings until they reconnect, rotate, or disconnect. Run the package migrations before those operations.
