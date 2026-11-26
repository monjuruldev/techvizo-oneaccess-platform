=== Techvizo/RMB Connect (OneAccess) ===
Contributors: techvizo
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.1.6
License: Proprietary

Secure connector plugin linking WordPress & WooCommerce client websites with the Techvizo/RMB OneAccess centralised platform.

== Description ==
Techvizo/RMB Connect enables authorised Techvizo/RMB employees to access WordPress & WooCommerce admin dashboards via one-click, single-use signed tokens issued from the central OneAccess platform—without storing or sharing WordPress administrator passwords.

Features:
* Single-field OneAccess API Key connection with automatic connection lock
* HMAC-SHA256 signed authentication request validation
* Atomic single-use token replay protection backed by a dedicated database table
* Per-employee managed WordPress user provisioning & role enforcement
* Remote session destruction (`WP_Session_Tokens`) on employee offboarding
* Live WordPress activity capture (logins, plugin/theme/core changes, user & content changes, settings) synced automatically to central OneAccess Activity Logs
* Installed plugin/theme/core update inventory telemetry

== Installation ==
1. Upload `techvizo-rmb-connect.zip` via Plugins -> Add New -> Upload Plugin.
2. Activate the plugin.
3. Navigate to Settings -> OneAccess Connect.
4. Paste your OneAccess API Key from OneAccess -> Integration Settings and click Connect Website.
