=== ShieldPass Connect ===
Contributors: shieldpass
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.3.1
License: Proprietary

Official WordPress & WooCommerce connector plugin linking client websites with the ShieldPass centralised access & security platform.

== Description ==
ShieldPass Connect enables authorised team members to access WordPress & WooCommerce admin dashboards via one-click, single-use signed tokens issued from the central ShieldPass platform—without storing or sharing WordPress administrator passwords.

Features:
* Single-field ShieldPass API Key connection with automatic connection lock
* HMAC-SHA256 signed authentication request validation
* Atomic single-use token replay protection backed by a dedicated database table
* Per-employee managed WordPress user provisioning & role enforcement
* Direct wp-login.php Shield, scheduled password rotation, ephemeral sessions, and WordPress user management lock
* Remote session destruction (`WP_Session_Tokens`) on employee offboarding
* Live WordPress activity capture (logins, plugin/theme/core changes, user & content changes, settings) synced automatically to central ShieldPass Activity Logs
* Installed plugin/theme/core update inventory telemetry & signed native auto-updates

== Installation ==
1. Upload `shieldpass-connect.zip` via Plugins -> Add New -> Upload Plugin.
2. Activate the plugin.
3. Navigate to Settings -> ShieldPass Connect.
4. Paste your ShieldPass API Key or the pairing code for this website and click Connect Website. The ShieldPass server must use HTTPS.

== Changelog ==
= 1.3.1 =
* Generate the signing key on the WordPress server during verified HTTPS enrollment.
* Allow single-use pairing codes for websites already registered in ShieldPass.
