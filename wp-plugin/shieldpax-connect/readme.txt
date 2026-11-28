=== ShieldPax Connect ===
Contributors: shieldpass
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.3.5
License: Proprietary

Official WordPress & WooCommerce connector plugin linking client websites with the ShieldPax centralised access & security platform.

== Description ==
ShieldPax Connect enables authorised team members to access WordPress & WooCommerce admin dashboards via one-click, single-use signed tokens issued from the central ShieldPax platform—without storing or sharing WordPress administrator passwords.

Features:
* Single-field ShieldPax API Key connection with automatic connection lock
* HMAC-SHA256 signed authentication request validation
* Atomic single-use token replay protection backed by a dedicated database table
* Per-employee managed WordPress user provisioning & role enforcement
* Direct wp-login.php Shield, scheduled password rotation, ephemeral sessions, and WordPress user management lock
* Remote session destruction (`WP_Session_Tokens`) on employee offboarding
* Live WordPress activity capture (logins, plugin/theme/core changes, user & content changes, settings) synced automatically to central ShieldPax Activity Logs
* Installed plugin/theme/core update inventory telemetry & signed native auto-updates

== Installation ==
1. Upload `shieldpax-connect.zip` via Plugins -> Add New -> Upload Plugin.
2. Activate the plugin.
3. Navigate to Settings -> ShieldPax Connect.
4. Paste your ShieldPax API Key or the pairing code for this website and click Connect Website. The ShieldPax server must use HTTPS.

== Changelog ==
= 1.3.5 =
* Move manual sync to the Client Websites page in ShieldPax.

= 1.3.4 =
* Add local recovery login for manually rotated, non-managed accounts on single-site WordPress installs.
* Preserve a recovery account's password during automatic and session-based rotations.

= 1.3.3 =
* Install fresh downloads in the shieldpax-connect folder and offer an in-place folder move for existing single-site installations.
* Add Health Check and Sync All with progress on the Connection tab.
* Restyle the native WordPress login and password reset screens with local ShieldPax assets.

= 1.3.2 =
* Update the plugin name and local branding assets to ShieldPax.

= 1.3.1 =
* Generate the signing key on the WordPress server during verified HTTPS enrollment.
* Allow single-use pairing codes for websites already registered in ShieldPax.
