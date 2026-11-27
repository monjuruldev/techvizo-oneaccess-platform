<?php
/**
 * Plugin Name:       Techvizo/RMB Connect (OneAccess)
 * Plugin URI:        https://techvizo.com
 * Description:       Secure connector plugin for the Techvizo/RMB OneAccess centralised website access platform. Validates single-use signed authentication tokens, enforces permitted WordPress roles, supports scheduled WP password rotation & ephemeral post-login session destruction, captures & syncs live WordPress activity logs, supports instant remote session revocation, and checks OneAccess for signed plugin updates.
 * Version:           1.2.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Techvizo/RMB
 * License:           Proprietary
 * Text Domain:       techvizo-rmb-connect
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ONEACCESS_CONNECT_VERSION', '1.2.3' );
define( 'ONEACCESS_CONNECT_FILE', __FILE__ );
define( 'ONEACCESS_CONNECT_BASENAME', plugin_basename( __FILE__ ) );
define( 'ONEACCESS_CONNECT_DIR', plugin_dir_path( __FILE__ ) );
define( 'ONEACCESS_CONNECT_OPTION_KEY', 'oneaccess_connect_settings' );

require_once ONEACCESS_CONNECT_DIR . 'includes/class-oneaccess-storage.php';
require_once ONEACCESS_CONNECT_DIR . 'includes/class-oneaccess-crypto.php';
require_once ONEACCESS_CONNECT_DIR . 'includes/class-oneaccess-activity.php';
require_once ONEACCESS_CONNECT_DIR . 'includes/class-oneaccess-sso.php';
require_once ONEACCESS_CONNECT_DIR . 'includes/class-oneaccess-rest.php';
require_once ONEACCESS_CONNECT_DIR . 'includes/class-oneaccess-updater.php';
require_once ONEACCESS_CONNECT_DIR . 'includes/class-oneaccess-admin.php';

/**
 * Register a 15-minute WP-Cron recurrence for password rotation checks.
 *
 * @param array<string, array<string, mixed>> $schedules
 * @return array<string, array<string, mixed>>
 */
function oneaccess_connect_cron_schedules( $schedules ) {
    if ( ! isset( $schedules['oneaccess_15min'] ) ) {
        $schedules['oneaccess_15min'] = array(
            'interval' => 15 * MINUTE_IN_SECONDS,
            'display'  => 'Every 15 Minutes (OneAccess Password Rotation)',
        );
    }

    return $schedules;
}
add_filter( 'cron_schedules', 'oneaccess_connect_cron_schedules' );

/**
 * Plugin activation: create custom tables for atomic replay protection and local audit logs.
 */
function oneaccess_connect_activate() {
    OneAccess_Storage::install_tables();
    if ( ! wp_next_scheduled( 'oneaccess_connect_cleanup_tokens' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'oneaccess_connect_cleanup_tokens' );
    }
    $policy = OneAccess_Storage::get_security_policy();
    if ( ! empty( $policy['password_rotation_enabled'] ) && ! empty( $policy['password_rotation_roles'] ) ) {
        if ( ! wp_next_scheduled( 'oneaccess_connect_rotate_passwords' ) ) {
            wp_schedule_event( time() + 60, 'oneaccess_15min', 'oneaccess_connect_rotate_passwords' );
        }
    }
}
register_activation_hook( __FILE__, 'oneaccess_connect_activate' );

/**
 * Plugin deactivation: clear scheduled cleanup & rotation events.
 */
function oneaccess_connect_deactivate() {
    wp_clear_scheduled_hook( 'oneaccess_connect_cleanup_tokens' );
    wp_clear_scheduled_hook( 'oneaccess_connect_rotate_passwords' );
}
register_deactivation_hook( __FILE__, 'oneaccess_connect_deactivate' );

/**
 * Bootstrap plugin components.
 */
function oneaccess_connect_init() {
    add_action( 'oneaccess_connect_cleanup_tokens', array( 'OneAccess_Storage', 'cleanup_expired_tokens' ) );
    add_action( 'oneaccess_connect_rotate_passwords', array( 'OneAccess_SSO', 'rotate_due_passwords' ) );

    OneAccess_Updater::maybe_sync_version_change();

    $activity = new OneAccess_Activity();
    $sso      = new OneAccess_SSO();
    $rest     = new OneAccess_REST();
    $updater  = new OneAccess_Updater();
    $admin    = new OneAccess_Admin();

    $activity->register();
    $sso->register();
    $rest->register();
    $updater->register();
    $admin->register();
}
add_action( 'plugins_loaded', 'oneaccess_connect_init' );
