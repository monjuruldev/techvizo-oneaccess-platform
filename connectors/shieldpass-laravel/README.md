# ShieldPass Laravel Connect (`shieldpass/laravel-connect`)

Official ShieldPass connector package for Laravel 10, 11, 12, and 13 applications (including Filament, Nova, Jetstream, Breeze, and custom admin panels).

## Features
- **Passwordless 1-Click HMAC-SHA256 SSO** (`POST /shieldpass/sso/callback`) with atomic `jti` single-use replay protection
- **Live Health & Package Telemetry** (`POST /shieldpass/v1/health`) — Laravel version, PHP version, DB/Cache health, Composer packages, and admin user list
- **Instant Remote Session Revocation** (`POST /shieldpass/v1/revoke`) — destroys `sessions`, revokes Sanctum tokens, rotates `remember_token`, and deactivates offboarded accounts
- **Zero-Downtime Secret Rotation** (`POST /shieldpass/v1/rotate-secret`)
- **Single-Command CLI Pairing** (`php artisan shieldpass:connect "sp_api_..."`)

## Installation

1. Extract `shieldpass-laravel-connect.zip` into `packages/shieldpass-laravel/` inside your Laravel project.
2. Add the local path repository to your app's `composer.json`:
```json
"repositories": [
  { "type": "path", "url": "packages/shieldpass-laravel" }
]
```
3. Install, migrate, and connect:
```bash
composer require shieldpass/laravel-connect:@dev
php artisan migrate
php artisan shieldpass:connect "sp_api_YOUR_KEY_HERE" --admin-path=/admin
```
4. Optional: Publish config to customize your auth guard (`web`, `admin`, `filament`), User model, or role mapping:
```bash
php artisan vendor:publish --tag=shieldpass-config
```
