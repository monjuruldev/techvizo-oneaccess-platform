# WordPress & WooCommerce Integration Guide — ShieldPax

Connect any WordPress 6.0+ or WooCommerce website to ShieldPax for passwordless 1-click SSO, Direct `wp-login.php` Shield, WP User Management Lock, encrypted password vault rotation, live plugin/theme inventory, and instant remote session revocation.

## Requirements
- WordPress `6.0+` and PHP `7.4+` (PHP `8.1+` recommended)
- Valid HTTPS / SSL certificate (recommended; enforced when ShieldPax HTTPS-only policy is active)

## Installation (1-Click API Key)
1. Download **`shieldpax-connect.zip`** from **ShieldPax → Integration Settings** or **WP Plugin & Connectors** (`/connectors/wordpress/download`).
2. In WordPress Admin, open **Plugins → Add New → Upload Plugin**, select `shieldpax-connect.zip`, click **Install Now**, and click **Activate**.
3. Copy your **ShieldPax Connection API Key** (`sp_api_...`) from **Integration Settings** (Global Server), **Companies**, or **Branches**.
4. In WordPress Admin, go to **Settings → ShieldPax Connect**, paste your `sp_api_...` key, and click **Connect Website**.
5. ShieldPax automatically registers the site, syncs plugins/themes/users, and locks connection settings so only a ShieldPax Administrator can disconnect it.

New installations use the `shieldpax-connect` folder. Existing ShieldPass Connect installations can update in place. After updating, open **Settings → ShieldPax Connect → Connection → Move Plugin Folder** on a writable single-site installation to move to the renamed folder and keep the existing connection and settings. For multisite and managed deployments, have the hosting administrator handle the path change.

In ShieldPax, open **Client Websites** and sync a single site, choose several sites and click **Sync Selected**, or click **Sync All Sites** to sync every eligible site you manage. This sends the current ShieldPax branding and WordPress security policy and refreshes the site's inventory and users. The progress bar reflects completed sites, and any failures appear below it. The WordPress **Connection** tab provides **Health Check**.

## WordPress recovery login

On single-site installs with ShieldPax Connect 1.3.4 or later, open **WordPress Passwords** in ShieldPax, verify your ShieldPax password, and use **Rotate Password** on a local WordPress account while the site is connected. If the account already has a manually rotated password, **Sync** verifies it for recovery. Use the username and password displayed in the unlocked vault at **Open WordPress Recovery Login**. WordPress authenticates locally, including when the ShieldPax connector is unreachable.

Rotations are paused whenever WordPress cannot verify the ShieldPax API connection. Manually enrolled recovery accounts keep their passwords during automatic and session-based rotations. If someone changes a password directly in WordPress, reconnect and rotate it from the vault to restore recovery access. The vault retains the last synced value during a connector outage. A site must have synced a recovery credential before it can be retrieved from ShieldPax.

## Security Endpoints & Protocol
- **SSO Callback:** `POST /?shieldpass_sso=callback` (`shieldpass_token`, `shieldpass_site_key`)
- **Signed REST API:** `/wp-json/shieldpass/v1/{verify,health,revoke,restore,provision-user,rotate-secret,rotate-wp-password,disconnect}`
- **WAF Fallbacks:** Automatically retries `/?rest_route=/shieldpass/v1/...`, `/?shieldpass_api=...`, and `/wp-admin/admin-ajax.php?action=shieldpass_api&endpoint=...`
- **HMAC Headers:** `X-ShieldPass-Site-Key`, `X-ShieldPass-Timestamp`, `X-ShieldPass-Nonce`, `X-ShieldPass-Signature`

## Emergency Local Bypass (`wp-config.php`)
If ShieldPax is unreachable during hosting recovery, temporarily add to `wp-config.php`:
```php
define('SHIELDPASS_BYPASS_LOGIN_BLOCK', true);
define('SHIELDPASS_BYPASS_USER_LOCK', true);
```
Remove both lines immediately after recovery.
