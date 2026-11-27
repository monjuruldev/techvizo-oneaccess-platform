# WordPress & WooCommerce Integration Guide — ShieldPass

Connect any WordPress 6.0+ or WooCommerce website to ShieldPass for passwordless 1-click SSO, Direct `wp-login.php` Shield, WP User Management Lock, encrypted password vault rotation, live plugin/theme inventory, and instant remote session revocation.

## Requirements
- WordPress `6.0+` and PHP `7.4+` (PHP `8.1+` recommended)
- Valid HTTPS / SSL certificate (recommended; enforced when ShieldPass HTTPS-only policy is active)

## Installation (1-Click API Key)
1. Download **`shieldpass-connect.zip`** from **ShieldPass → Integration Settings** or **WP Plugin & Connectors** (`/connectors/wordpress/download`).
2. In WordPress Admin, open **Plugins → Add New → Upload Plugin**, select `shieldpass-connect.zip`, click **Install Now**, and click **Activate**.
3. Copy your **ShieldPass Connection API Key** (`sp_api_...`) from **Integration Settings** (Global Server), **Companies**, or **Branches**.
4. In WordPress Admin, go to **Settings → ShieldPass Connect**, paste your `sp_api_...` key, and click **Connect Website**.
5. ShieldPass automatically registers the site, syncs plugins/themes/users, and locks connection settings so only a ShieldPass Administrator can disconnect it.

## Security Endpoints & Protocol
- **SSO Callback:** `POST /?shieldpass_sso=callback` (`shieldpass_token`, `shieldpass_site_key`)
- **Signed REST API:** `/wp-json/shieldpass/v1/{verify,health,revoke,restore,provision-user,rotate-secret,rotate-wp-password,disconnect}`
- **WAF Fallbacks:** Automatically retries `/?rest_route=/shieldpass/v1/...`, `/?shieldpass_api=...`, and `/wp-admin/admin-ajax.php?action=shieldpass_api&endpoint=...`
- **HMAC Headers:** `X-ShieldPass-Site-Key`, `X-ShieldPass-Timestamp`, `X-ShieldPass-Nonce`, `X-ShieldPass-Signature`

## Emergency Local Bypass (`wp-config.php`)
If ShieldPass is unreachable during hosting recovery, temporarily add to `wp-config.php`:
```php
define('SHIELDPASS_BYPASS_LOGIN_BLOCK', true);
define('SHIELDPASS_BYPASS_USER_LOCK', true);
```
Remove both lines immediately after recovery.
