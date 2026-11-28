<?php
/**
 * Plugin Name:       ShieldPax Connect
 * Plugin URI:        https://shieldpass.app
 * Description:       Official WordPress & WooCommerce connector plugin for ShieldPax. Provides passwordless single-use HMAC-SHA256 one-click SSO, Direct wp-login.php Shield, scheduled password rotation, ephemeral sessions, WordPress user management lock, live activity syncing, instant remote session revocation, and signed native auto-updates.
 * Version:           1.3.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            ShieldPax
 * License:           Proprietary
 * Text Domain:       shieldpass-connect
 */

if ( ! defined( 'ABSPATH' ) || defined( 'SHIELDPASS_CONNECT_VERSION' ) ) {
    exit;
}

define( 'SHIELDPASS_CONNECT_VERSION', '1.3.3' );
define( 'SHIELDPASS_CONNECT_FILE', __FILE__ );
define( 'SHIELDPASS_CONNECT_BASENAME', plugin_basename( __FILE__ ) );
define( 'SHIELDPASS_CONNECT_SLUG', dirname( SHIELDPASS_CONNECT_BASENAME ) );
define( 'SHIELDPASS_CONNECT_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHIELDPASS_CONNECT_URL', plugin_dir_url( __FILE__ ) );
define( 'SHIELDPASS_CONNECT_OPTION_KEY', 'shieldpass_connect_settings' );

require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpax-storage.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpax-crypto.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpax-activity.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpax-sso.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpax-rest.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpax-updater.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpax-admin.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpax-diagnostics.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpax-login.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpax-folder.php';

/**
 * Register a 15-minute WP-Cron recurrence for password rotation checks.
 *
 * @param array<string, array<string, mixed>> $schedules
 * @return array<string, array<string, mixed>>
 */
function shieldpass_connect_cron_schedules( $schedules ) {
    if ( ! isset( $schedules['shieldpass_15min'] ) ) {
        $schedules['shieldpass_15min'] = array(
            'interval' => 15 * MINUTE_IN_SECONDS,
            'display'  => 'Every 15 Minutes (ShieldPax Password Rotation)',
        );
    }

    return $schedules;
}
add_filter( 'cron_schedules', 'shieldpass_connect_cron_schedules' );

/**
 * Plugin activation: create custom tables for atomic replay protection and local audit logs.
 */
function shieldpass_connect_activate() {
    ShieldPass_Storage::install_tables();
    if ( ! wp_next_scheduled( 'shieldpass_connect_cleanup_tokens' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'shieldpass_connect_cleanup_tokens' );
    }
    $policy = ShieldPass_Storage::get_security_policy();
    if ( ! empty( $policy['password_rotation_enabled'] ) && ! empty( $policy['password_rotation_roles'] ) ) {
        if ( ! wp_next_scheduled( 'shieldpass_connect_rotate_passwords' ) ) {
            wp_schedule_event( time() + 60, 'shieldpass_15min', 'shieldpass_connect_rotate_passwords' );
        }
    }
}
register_activation_hook( __FILE__, 'shieldpass_connect_activate' );

/**
 * Plugin deactivation: clear scheduled cleanup & rotation events.
 */
function shieldpass_connect_deactivate() {
    wp_clear_scheduled_hook( 'shieldpass_connect_cleanup_tokens' );
    wp_clear_scheduled_hook( 'shieldpass_connect_rotate_passwords' );
}
register_deactivation_hook( __FILE__, 'shieldpass_connect_deactivate' );

/**
 * Bootstrap plugin components.
 */
function shieldpass_connect_init() {
    add_action( 'shieldpass_connect_cleanup_tokens', array( 'ShieldPass_Storage', 'cleanup_expired_tokens' ) );
    add_action( 'shieldpass_connect_rotate_passwords', array( 'ShieldPass_SSO', 'rotate_due_passwords' ) );

    ShieldPass_Updater::maybe_sync_version_change();

    $activity = new ShieldPass_Activity();
    $sso      = new ShieldPass_SSO();
    $rest     = new ShieldPass_REST();
    $updater  = new ShieldPass_Updater();
    $admin    = new ShieldPass_Admin();

    $activity->register();
    $sso->register();
    $rest->register();
    $updater->register();
    $admin->register();
    ShieldPax_Diagnostics::register();
    ShieldPax_Login::register();
    ShieldPax_Folder::register();
}
add_action( 'plugins_loaded', 'shieldpass_connect_init' );
