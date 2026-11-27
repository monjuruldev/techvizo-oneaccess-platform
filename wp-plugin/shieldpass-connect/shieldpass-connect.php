<?php
/**
 * Plugin Name:       ShieldPass Connect
 * Plugin URI:        https://shieldpass.app
 * Description:       Official WordPress & WooCommerce connector plugin for ShieldPass. Provides passwordless single-use HMAC-SHA256 one-click SSO, Direct wp-login.php Shield, scheduled password rotation, ephemeral sessions, WordPress user management lock, live activity syncing, instant remote session revocation, and signed native auto-updates.
 * Version:           1.3.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            ShieldPass
 * License:           Proprietary
 * Text Domain:       shieldpass-connect
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SHIELDPASS_CONNECT_VERSION', '1.3.0' );
define( 'SHIELDPASS_CONNECT_FILE', __FILE__ );
define( 'SHIELDPASS_CONNECT_BASENAME', plugin_basename( __FILE__ ) );
define( 'SHIELDPASS_CONNECT_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHIELDPASS_CONNECT_URL', plugin_dir_url( __FILE__ ) );
define( 'SHIELDPASS_CONNECT_OPTION_KEY', 'shieldpass_connect_settings' );

require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpass-storage.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpass-crypto.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpass-activity.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpass-sso.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpass-rest.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpass-updater.php';
require_once SHIELDPASS_CONNECT_DIR . 'includes/class-shieldpass-admin.php';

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
            'display'  => 'Every 15 Minutes (ShieldPass Password Rotation)',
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
}
add_action( 'plugins_loaded', 'shieldpass_connect_init' );
