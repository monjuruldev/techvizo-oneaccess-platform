<?php
/**
 * Plugin Name:       Techvizo/RMB Connect (OneAccess)
 * Plugin URI:        https://techvizo.com
 * Description:       Secure connector plugin for the Techvizo/RMB OneAccess centralised website access platform. Validates single-use signed authentication tokens, enforces permitted WordPress roles, captures & syncs live WordPress activity logs, supports instant remote session revocation, and checks OneAccess for signed plugin updates.
 * Version:           1.1.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Techvizo/RMB
 * License:           Proprietary
 * Text Domain:       techvizo-rmb-connect
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ONEACCESS_CONNECT_VERSION', '1.1.1' );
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
 * Plugin activation: create custom tables for atomic replay protection and local audit logs.
 */
function oneaccess_connect_activate() {
    OneAccess_Storage::install_tables();
    if ( ! wp_next_scheduled( 'oneaccess_connect_cleanup_tokens' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'oneaccess_connect_cleanup_tokens' );
    }
}
register_activation_hook( __FILE__, 'oneaccess_connect_activate' );

/**
 * Plugin deactivation: clear scheduled cleanup event.
 */
function oneaccess_connect_deactivate() {
    $timestamp = wp_next_scheduled( 'oneaccess_connect_cleanup_tokens' );
    if ( $timestamp ) {
        wp_unschedule_event( $timestamp, 'oneaccess_connect_cleanup_tokens' );
    }
}
register_deactivation_hook( __FILE__, 'oneaccess_connect_deactivate' );

/**
 * Bootstrap plugin components.
 */
function oneaccess_connect_init() {
    add_action( 'oneaccess_connect_cleanup_tokens', array( 'OneAccess_Storage', 'cleanup_expired_tokens' ) );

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
