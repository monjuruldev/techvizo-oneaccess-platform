<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class OneAccess_Admin {

    public function register() {
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_action( 'in_admin_header', array( $this, 'suppress_external_admin_notices' ), 999 );
        add_filter( 'plugin_action_links_' . ONEACCESS_CONNECT_BASENAME, array( $this, 'plugin_action_links' ), 999 );
        add_filter( 'network_admin_plugin_action_links_' . ONEACCESS_CONNECT_BASENAME, array( $this, 'plugin_action_links' ), 999 );

        // Hard lock: prevent plugin deactivation & deletion in WordPress while connected to OneAccess
        add_action( 'load-plugins.php', array( $this, 'guard_plugin_deactivation_and_deletion' ), 1 );
        add_action( 'wp_ajax_delete-plugin', array( $this, 'guard_ajax_delete_plugin' ), 1 );

        // Admin form handlers
        add_action( 'admin_post_oneaccess_auto_connect', array( $this, 'handle_auto_connect' ) );
        add_action( 'admin_post_oneaccess_test_connection', array( $this, 'handle_test_connection' ) );
        add_action( 'admin_post_oneaccess_disconnect_site', array( $this, 'handle_disconnect_site' ) );
        add_action( 'admin_post_oneaccess_check_updates', array( $this, 'handle_check_updates' ) );
        add_action( 'admin_post_oneaccess_export_logs', array( $this, 'handle_export_logs' ) );
        add_action( 'admin_post_oneaccess_dismiss_error', array( $this, 'handle_dismiss_error' ) );

        // AJAX live filtering, pagination, and inline disconnect handlers
        add_action( 'wp_ajax_oneaccess_filter_logs', array( $this, 'ajax_filter_logs' ) );
        add_action( 'wp_ajax_oneaccess_filter_users', array( $this, 'ajax_filter_users' ) );
        add_action( 'wp_ajax_oneaccess_disconnect_site', array( $this, 'ajax_disconnect_site' ) );
    }

    /**
     * Keep our plugin screen clean by hiding external WordPress/third-party notices above the shell;
     * all OneAccess errors, warnings, and notices render neatly inside the plugin UI.
     */
    public function suppress_external_admin_notices() {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || $screen->id !== 'settings_page_techvizo-oneaccess-connect' ) {
            return;
        }

        remove_all_actions( 'admin_notices' );
        remove_all_actions( 'all_admin_notices' );
        remove_all_actions( 'user_admin_notices' );
        remove_all_actions( 'network_admin_notices' );
    }

    public static function is_locked_connected() {
        $settings = OneAccess_Storage::get_settings();
        return ! empty( $settings['connected'] ) && OneAccess_Storage::get_site_secret() !== '';
    }

    public function plugin_action_links( array $links ) {
        $settings_url = admin_url( 'options-general.php?page=techvizo-oneaccess-connect' );
        $activity_url = admin_url( 'options-general.php?page=techvizo-oneaccess-connect&tab=activity' );

        if ( self::is_locked_connected() ) {
            unset( $links['deactivate'], $links['delete'] );
            $links['oneaccess_locked'] = '<span style="color:#059669;font-weight:600;" title="Only an authorized ShieldPass Administrator can disconnect this site.">Locked by ShieldPass</span>';
        }

        array_unshift(
            $links,
            '<a href="' . esc_url( $settings_url ) . '"><strong>Settings &amp; Connection</strong></a>',
            '<a href="' . esc_url( $activity_url ) . '">Activity Logs</a>'
        );

        return $links;
    }

    /**
     * Block direct URL or bulk deactivation / deletion of Techvizo/RMB Connect while connected.
     */
    public function guard_plugin_deactivation_and_deletion() {
        OneAccess_Updater::verify_live_unlock_if_needed( false );

        if ( ! self::is_locked_connected() ) {
            return;
        }

        $target = ONEACCESS_CONNECT_BASENAME;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $action2 = isset( $_REQUEST['action2'] ) ? sanitize_key( wp_unslash( $_REQUEST['action2'] ) ) : '';

        // Single deactivate
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $single_plugin = isset( $_REQUEST['plugin'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['plugin'] ) ) : '';
        if ( $action === 'deactivate' && $single_plugin === $target ) {
            OneAccess_Storage::log_event( 'security.deactivate_blocked', 'failure', 'Blocked WordPress plugin deactivation attempt while connected to ShieldPass.' );
            wp_die(
                '<h1>Plugin Protected by ShieldPass</h1><p>This website is actively connected to <strong>ShieldPass</strong>. Only an authorized <strong>Administrator or Super Administrator</strong> in the central ShieldPass dashboard can disconnect this website before the plugin may be deactivated or deleted.</p><p><a href="' . esc_url( admin_url( 'plugins.php' ) ) . '" class="button">Back to Plugins</a></p>',
                'Deactivation Blocked',
                array( 'response' => 403 )
            );
        }

        // Bulk deactivate or delete
        $is_bulk_block = in_array( $action, array( 'deactivate-selected', 'delete-selected' ), true )
            || in_array( $action2, array( 'deactivate-selected', 'delete-selected' ), true );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( $is_bulk_block && isset( $_POST['checked'] ) && is_array( $_POST['checked'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $checked = array_map( 'sanitize_text_field', wp_unslash( $_POST['checked'] ) );
            if ( in_array( $target, $checked, true ) ) {
                OneAccess_Storage::log_event( 'security.bulk_action_blocked', 'failure', 'Blocked bulk ' . $action . ' attempt on connected OneAccess plugin.' );
                $_POST['checked'] = array_values( array_diff( $checked, array( $target ) ) );
                if ( empty( $_POST['checked'] ) ) {
                    wp_die(
                        '<h1>Plugin Protected by ShieldPass</h1><p><strong>ShieldPass Connect</strong> cannot be deactivated or deleted while connected. Disconnect this website from the central ShieldPass dashboard first.</p><p><a href="' . esc_url( admin_url( 'plugins.php' ) ) . '" class="button">Back to Plugins</a></p>',
                        'Action Blocked',
                        array( 'response' => 403 )
                    );
                }
            }
        }
    }

    public function guard_ajax_delete_plugin() {
        if ( ! self::is_locked_connected() ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $plugin = isset( $_POST['plugin'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) : '';
        if ( $plugin === ONEACCESS_CONNECT_BASENAME ) {
            OneAccess_Storage::log_event( 'security.delete_blocked', 'failure', 'Blocked AJAX plugin deletion attempt while connected to ShieldPass.' );
            wp_send_json_error(
                array( 'errorMessage' => 'ShieldPass Connect is locked while connected. Disconnect this site from ShieldPass first.' ),
                403
            );
        }
    }

    public function add_menu() {
        add_options_page(
            'ShieldPass Connect',
            'ShieldPass Connect',
            'manage_options',
            'techvizo-oneaccess-connect',
            array( $this, 'render_page' )
        );
    }

    /**
     * One-Click Connect using ONLY the OneAccess API Key (embeds Platform URL + secret key).
     */
    public function handle_auto_connect() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'oneaccess_auto_connect_action', 'oneaccess_auto_connect_nonce' );

        if ( self::is_locked_connected() ) {
            $this->redirect_notice( 'error', 'This website is already connected and locked. Only an Admin or Super Admin in OneAccess can disconnect it.', 'connection' );
        }

        $api_key      = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
        $override_url = isset( $_POST['platform_url_override'] ) ? rtrim( esc_url_raw( wp_unslash( $_POST['platform_url_override'] ) ), '/' ) : '';

        if ( $api_key === '' ) {
            $this->redirect_notice( 'error', 'Please paste your OneAccess API Key.', 'connection' );
        }

        $platform_url     = '';
        $registration_key = $api_key;

        if ( strpos( $api_key, 'oa_api_' ) === 0 ) {
            $decoded_json = OneAccess_Crypto::base64url_decode( substr( $api_key, 7 ) );
            $decoded      = is_string( $decoded_json ) ? json_decode( $decoded_json, true ) : null;
            if ( ! is_array( $decoded ) || empty( $decoded['url'] ) || empty( $decoded['key'] ) ) {
                $msg = 'Invalid OneAccess API Key format. Copy the complete API Key from OneAccess -> Integration Settings.';
                OneAccess_Storage::set_last_error( $msg );
                $this->redirect_notice( 'error', $msg, 'connection' );
            }
            $platform_url     = rtrim( esc_url_raw( (string) $decoded['url'] ), '/' );
            $registration_key = trim( (string) $decoded['key'] );
        }

        if ( $override_url !== '' ) {
            $platform_url = $override_url;
        }

        if ( $platform_url === '' ) {
            $msg = 'Invalid API Key: missing OneAccess server URL. Copy the full oa_api_... key from OneAccess -> Integration Settings.';
            OneAccess_Storage::set_last_error( $msg );
            $this->redirect_notice( 'error', $msg, 'connection' );
        }

        $platform_sslverify = stripos( $platform_url, 'https://' ) === 0;

        global $wp_version;
        $inventory       = OneAccess_REST::collect_inventory( true );
        $connecting_user = wp_get_current_user();
        $default_wp_user = OneAccess_REST::default_wp_user( $connecting_user );

        $payload = array(
            'api_key'           => $api_key,
            'registration_key'  => $registration_key,
            'site_name'         => get_bloginfo( 'name' ) ?: wp_parse_url( home_url(), PHP_URL_HOST ),
            'site_url'          => home_url(),
            'admin_path'        => '/wp-admin/',
            'platform_type'     => class_exists( 'WooCommerce' ) ? 'woocommerce' : 'wordpress',
            'wp_version'        => $wp_version,
            'wp_new_version'    => $inventory['wp_new_version'],
            'plugin_version'    => ONEACCESS_CONNECT_VERSION,
            'php_version'       => PHP_VERSION,
            'is_https'          => OneAccess_Crypto::is_https_request(),
            'wp_users'          => OneAccess_REST::collect_wp_users(),
            'default_wp_user'   => $default_wp_user,
            'installed_plugins' => $inventory['installed_plugins'],
            'installed_themes'  => $inventory['installed_themes'],
            'recent_logs'       => OneAccess_Storage::export_recent_logs( 50 ),
        );

        $response = wp_remote_post(
            $platform_url . '/api/v1/plugin/auto-connect',
            array(
                'timeout'   => 20,
                'sslverify' => $platform_sslverify,
                'headers'   => array(
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                ),
                'body'      => wp_json_encode( $payload ),
            )
        );

        if ( is_wp_error( $response ) ) {
            $err = 'Could not reach OneAccess platform (' . $platform_url . '): ' . $response->get_error_message();
            OneAccess_Storage::set_last_error( $err );
            OneAccess_Storage::log_event( 'site.connect_failed', 'failure', $err );
            $this->redirect_notice( 'error', $err, 'connection' );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code !== 200 || empty( $body['site_secret'] ) || empty( $body['site_key'] ) ) {
            $msg = is_array( $body ) && ! empty( $body['message'] ) ? $body['message'] : 'Connection rejected (HTTP ' . $code . ').';
            OneAccess_Storage::set_last_error( $msg );
            OneAccess_Storage::log_event( 'site.connect_failed', 'failure', $msg );
            $this->redirect_notice( 'error', $msg, 'connection' );
        }

        $settings                             = OneAccess_Storage::get_settings();
        $settings['connected']                = true;
        $settings['platform_url']             = esc_url_raw( (string) ( $body['platform_url'] ?? $platform_url ) );
        $settings['platform_name']            = sanitize_text_field( (string) ( $body['platform_name'] ?? 'Techvizo/RMB OneAccess' ) );
        $settings['site_key']                 = sanitize_text_field( (string) $body['site_key'] );
        $settings['confirm_endpoint']         = esc_url_raw( (string) ( $body['confirm_endpoint'] ?? '' ) );
        $settings['default_wp_user_id']       = isset( $body['default_wp_user_id'] ) ? absint( $body['default_wp_user_id'] ) : ( $default_wp_user ? absint( $default_wp_user['id'] ) : 0 );
        $settings['default_wp_user_login']    = sanitize_text_field( (string) ( $body['default_wp_user_login'] ?? ( $default_wp_user['user_login'] ?? '' ) ) );
        $settings['default_wp_role']          = sanitize_key( (string) ( $body['default_wp_role'] ?? ( $default_wp_user['wp_role'] ?? 'administrator' ) ) );
        $settings['require_https']            = OneAccess_Crypto::is_https_request() || stripos( home_url(), 'https://' ) === 0;
        $settings['connected_at']             = gmdate( 'c' );
        $settings['last_heartbeat_at']        = gmdate( 'c' );
        $settings['installed_plugin_version'] = ONEACCESS_CONNECT_VERSION;
        $settings['last_error']               = '';
        $settings['last_error_at']            = '';
        OneAccess_Storage::set_site_secret( $settings, (string) $body['site_secret'] );
        OneAccess_Storage::save_settings( $settings );

        if ( ! empty( $body['wp_security_policy'] ) && is_array( $body['wp_security_policy'] ) ) {
            OneAccess_Storage::apply_security_policy( $body['wp_security_policy'] );
            OneAccess_SSO::rotate_due_passwords( false );
        }

        OneAccess_Storage::log_event( 'site.auto_connected', 'success', 'Website automatically registered via API Key, synced inventory, and locked with OneAccess.' );
        $this->redirect_notice( 'success', 'Connected & Locked! This website, plugins, themes, and activity logs are now synced with Techvizo/RMB OneAccess.', 'connection' );
    }

    public function handle_test_connection() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'oneaccess_test_conn_action', 'oneaccess_test_conn_nonce' );

        $result = OneAccess_Updater::send_heartbeat();
        if ( ! empty( $result['unlocked'] ) ) {
            $msg = $result['message'];
        } else {
            $msg = $result['ok']
                ? $result['message'] . ' (Plugins, themes & activity logs synced)'
                : $result['message'];
        }

        $this->redirect_notice( $result['ok'] ? 'success' : 'error', $msg, 'connection' );
    }

    public function handle_disconnect_site() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'oneaccess_disconnect_site_action', 'oneaccess_disconnect_site_nonce' );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $password = isset( $_POST['oa_disconnect_password'] )
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            ? wp_unslash( $_POST['oa_disconnect_password'] )
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            : ( isset( $_POST['oa_super_admin_password'] ) ? wp_unslash( $_POST['oa_super_admin_password'] ) : '' );

        $result = OneAccess_Updater::request_remote_disconnect( $password );
        $this->redirect_notice( $result['ok'] ? 'success' : 'error', $result['message'], 'connection' );
    }

    /**
     * AJAX disconnect handler so password errors show cleanly inside the popup without reloading the page.
     */
    public function ajax_disconnect_site() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
        }
        check_ajax_referer( 'oneaccess_disconnect_site_action', 'nonce' );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $password = isset( $_POST['oa_disconnect_password'] ) ? (string) wp_unslash( $_POST['oa_disconnect_password'] ) : '';
        $result   = OneAccess_Updater::request_remote_disconnect( $password );

        if ( ! empty( $result['ok'] ) ) {
            $redirect_url = add_query_arg(
                array(
                    'page'           => 'techvizo-oneaccess-connect',
                    'tab'            => 'connection',
                    'oa_notice_type' => 'success',
                    'oa_notice_msg'  => rawurlencode( $result['message'] ),
                ),
                admin_url( 'options-general.php' )
            );
            wp_send_json_success(
                array(
                    'message'      => $result['message'],
                    'redirect_url' => $redirect_url,
                )
            );
        }

        wp_send_json_error( array( 'message' => $result['message'] ), 403 );
    }

    public function handle_check_updates() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'oneaccess_check_updates_action', 'oneaccess_check_updates_nonce' );

        delete_transient( OneAccess_Updater::CACHE_KEY );
        OneAccess_Updater::clear_wp_update_response();
        $result = OneAccess_Updater::check_now( true );
        delete_site_transient( 'update_plugins' );
        wp_update_plugins();

        if ( is_wp_error( $result ) ) {
            $this->redirect_notice( 'error', $result->get_error_message(), 'updates' );
        }

        $is_newer = ! empty( $result['version'] ) && version_compare( ONEACCESS_CONNECT_VERSION, (string) $result['version'], '<' );
        $msg      = $is_newer
            ? 'New release v' . $result['version'] . ' is available! Click "Install Update Now" below.'
            : 'You are running the latest release (v' . ONEACCESS_CONNECT_VERSION . ').';

        $this->redirect_notice( 'success', $msg, 'updates' );
    }

    public function handle_dismiss_error() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'oneaccess_dismiss_error_action', 'oneaccess_dismiss_error_nonce' );

        OneAccess_Storage::clear_last_error();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'connection';
        $this->redirect_notice( 'success', 'Cleared last error notice.', $tab );
    }

    public function handle_export_logs() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'oneaccess_export_logs_action', 'oneaccess_export_logs_nonce' );

        $query = OneAccess_Storage::query_logs(
            array(
                // phpcs:ignore WordPress.Security.NonceVerification.Missing
                'event'    => isset( $_POST['event'] ) ? sanitize_text_field( wp_unslash( $_POST['event'] ) ) : '',
                // phpcs:ignore WordPress.Security.NonceVerification.Missing
                'status'   => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '',
                // phpcs:ignore WordPress.Security.NonceVerification.Missing
                'search'   => isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '',
                'per_page' => 200,
                'paged'    => 1,
            )
        );

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="oneaccess-wp-activity-' . gmdate( 'Ymd-His' ) . '.csv"' );

        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, array( 'ID', 'UTC Time', 'Event', 'Status', 'Employee ID', 'Employee Email', 'WP User ID', 'WP Role', 'IP Address', 'Message' ) );
        foreach ( $query['items'] as $row ) {
            fputcsv(
                $out,
                array(
                    $row->id,
                    $row->created_at,
                    $row->event,
                    $row->status,
                    $row->employee_id,
                    $row->employee_email,
                    $row->wp_user_id,
                    $row->wp_role,
                    $row->ip_address,
                    $row->message,
                )
            );
        }
        fclose( $out );
        exit;
    }

    /**
     * AJAX endpoint for instant live filtering & pagination of Activity Logs without reloading WP Admin.
     */
    public function ajax_filter_logs() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
        }
        check_ajax_referer( 'oneaccess_ajax_filter', 'nonce' );

        $event    = isset( $_POST['oa_event'] ) ? sanitize_text_field( wp_unslash( $_POST['oa_event'] ) ) : '';
        $status   = isset( $_POST['oa_status'] ) ? sanitize_key( wp_unslash( $_POST['oa_status'] ) ) : '';
        $search   = isset( $_POST['oa_search'] ) ? sanitize_text_field( wp_unslash( $_POST['oa_search'] ) ) : '';
        $per_page = isset( $_POST['oa_per_page'] ) ? absint( $_POST['oa_per_page'] ) : 15;
        if ( ! in_array( $per_page, array( 15, 25, 50, 100 ), true ) ) {
            $per_page = 15;
        }
        $paged = isset( $_POST['oa_paged'] ) ? max( 1, absint( $_POST['oa_paged'] ) ) : 1;

        $result   = OneAccess_Storage::query_logs(
            array(
                'event'    => $event,
                'status'   => $status,
                'search'   => $search,
                'per_page' => $per_page,
                'paged'    => $paged,
            )
        );
        $base_url = admin_url( 'options-general.php?page=techvizo-oneaccess-connect' );

        wp_send_json_success(
            array(
                'rows_html'       => $this->build_log_rows_html( $result['items'] ),
                'pagination_html' => $this->build_pagination_html(
                    $result['paged'],
                    $result['pages'],
                    $result['total'],
                    $result['per_page'],
                    $base_url,
                    array(
                        'tab'         => 'activity',
                        'oa_event'    => $event,
                        'oa_status'   => $status,
                        'oa_search'   => $search,
                        'oa_per_page' => $per_page,
                    ),
                    'oa_paged',
                    'logs'
                ),
                'total'           => $result['total'],
                'paged'           => $result['paged'],
                'pages'           => $result['pages'],
            )
        );
    }

    /**
     * AJAX endpoint for live search, status filter & pagination of Managed Users.
     */
    public function ajax_filter_users() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
        }
        check_ajax_referer( 'oneaccess_ajax_filter', 'nonce' );

        $search = isset( $_POST['oa_user_search'] ) ? sanitize_text_field( wp_unslash( $_POST['oa_user_search'] ) ) : '';
        $status = isset( $_POST['oa_user_status'] ) ? sanitize_key( wp_unslash( $_POST['oa_user_status'] ) ) : '';
        $paged  = isset( $_POST['oa_users_paged'] ) ? max( 1, absint( $_POST['oa_users_paged'] ) ) : 1;

        $data     = $this->query_managed_users( $search, $status, $paged, 15 );
        $base_url = admin_url( 'options-general.php?page=techvizo-oneaccess-connect' );

        wp_send_json_success(
            array(
                'rows_html'       => $this->build_user_rows_html( $data['items'] ),
                'pagination_html' => $this->build_pagination_html(
                    $data['paged'],
                    $data['pages'],
                    $data['total'],
                    $data['per_page'],
                    $base_url,
                    array(
                        'tab'            => 'users',
                        'oa_user_search' => $search,
                        'oa_user_status' => $status,
                    ),
                    'oa_users_paged',
                    'users'
                ),
                'total'           => $data['total'],
            )
        );
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( self::is_locked_connected() ) {
            OneAccess_Updater::verify_live_unlock_if_needed( true );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'connection';
        $valid_tabs = array( 'connection', 'activity', 'users', 'updates' );
        if ( ! in_array( $active_tab, $valid_tabs, true ) ) {
            $active_tab = 'connection';
        }

        $settings      = OneAccess_Storage::get_settings();
        $has_secret    = OneAccess_Storage::get_site_secret() !== '';
        $is_connected  = self::is_locked_connected();
        $stats         = OneAccess_Storage::log_stats();
        $update_cache  = get_transient( OneAccess_Updater::CACHE_KEY );
        $has_update    = is_array( $update_cache )
            && ! empty( $update_cache['version'] )
            && version_compare( ONEACCESS_CONNECT_VERSION, (string) $update_cache['version'], '<' );
        $managed_count = count(
            get_users(
                array(
                    'meta_key' => '_oneaccess_employee_id',
                    'fields'   => 'ID',
                )
            )
        );

        $base_url = admin_url( 'options-general.php?page=techvizo-oneaccess-connect' );
        global $wp_version;

        $tabs = array(
            'connection' => array(
                'label' => 'Connection',
                'badge' => null,
                'icon'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
            ),
            'activity'   => array(
                'label' => 'Activity Logs',
                'badge' => (string) (int) $stats['total'],
                'icon'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>',
            ),
            'users'      => array(
                'label' => 'Managed Users',
                'badge' => (string) (int) $managed_count,
                'icon'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
            ),
            'updates'    => array(
                'label' => 'Plugin Updates',
                'badge' => $has_update ? 'New' : null,
                'tone'  => $has_update ? 'amber' : '',
                'icon'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>',
            ),
        );
        ?>
        <style>
            #oa-connect-app {
                font-family: -apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", Roboto, sans-serif;
                max-width: 1200px;
                margin: 20px 20px 28px 0;
                color: #09090b;
            }
            #oa-connect-app * { box-sizing: border-box; }
            .oa-shell {
                display: grid;
                grid-template-columns: 248px minmax(0, 1fr);
                min-height: 640px;
                background: #ffffff;
                border: 1px solid #e4e4e7;
                border-radius: 16px;
                overflow: hidden;
                box-shadow: 0 2px 8px rgba(9, 9, 11, 0.04);
            }
            .oa-sidebar {
                display: flex;
                flex-direction: column;
                background: #fafafa;
                border-inline-end: 1px solid #e4e4e7;
                padding: 20px 14px 16px;
            }
            .oa-brand {
                display: flex;
                align-items: center;
                gap: 10px;
                padding: 4px 8px 16px;
                border-bottom: 1px solid #e4e4e7;
                margin-bottom: 14px;
            }
            .oa-brand-mark {
                width: 36px;
                height: 36px;
                border-radius: 10px;
                background: transparent;
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
                overflow: hidden;
            }
            .oa-brand-title { font-size: 13.5px; font-weight: 600; color: #09090b; line-height: 1.2; }
            .oa-brand-sub { font-size: 11px; color: #71717a; margin-top: 2px; }
            .oa-status-pill {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                font-size: 11.5px;
                font-weight: 600;
                padding: 5px 10px;
                border-radius: 999px;
                margin: 0 6px 14px;
                width: fit-content;
            }
            .oa-status-pill.is-connected { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
            .oa-status-pill.is-disconnected { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
            .oa-status-dot { width: 7px; height: 7px; border-radius: 999px; background: currentColor; }
            .oa-side-nav { display: flex; flex-direction: column; gap: 4px; flex: 1; }
            .oa-side-tab {
                position: relative;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                padding: 10px 12px;
                border-radius: 10px;
                text-decoration: none;
                color: #52525b;
                font-size: 13px;
                font-weight: 500;
                transition: background 0.15s ease, color 0.15s ease;
            }
            .oa-side-tab:hover { background: #f4f4f5; color: #09090b; }
            .oa-side-tab:focus-visible { outline: 2px solid #0284c7; outline-offset: 2px; }
            .oa-side-tab[aria-current="page"] { background: #09090b; color: #ffffff; font-weight: 600; }
            .oa-side-tab[aria-current="page"]::before {
                content: "";
                position: absolute;
                inset-inline-start: 0;
                inset-block: 8px;
                inline-size: 3px;
                border-radius: 999px;
                background: #38bdf8;
            }
            .oa-side-tab-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
            .oa-side-tab-badge {
                font-size: 11px;
                font-weight: 600;
                padding: 1px 7px;
                border-radius: 999px;
                background: #e4e4e7;
                color: #3f3f46;
            }
            .oa-side-tab[aria-current="page"] .oa-side-tab-badge { background: rgba(255,255,255,0.18); color: #ffffff; }
            .oa-side-tab-badge.is-amber { background: #fef3c7; color: #92400e; }
            .oa-side-footer {
                margin-top: 16px;
                padding: 12px 8px 0;
                border-top: 1px solid #e4e4e7;
                font-size: 11px;
                color: #71717a;
                line-height: 1.5;
            }
            .oa-content { padding: 28px 32px; background: #ffffff; min-width: 0; }
            .oa-header {
                display: flex;
                flex-wrap: wrap;
                justify-content: space-between;
                align-items: flex-start;
                gap: 12px;
                padding-bottom: 18px;
                border-bottom: 1px solid #f4f4f5;
                margin-bottom: 20px;
            }
            .oa-header h2 { margin: 0; font-size: 18px; font-weight: 600; letter-spacing: -0.015em; color: #09090b; }
            .oa-header p { margin: 4px 0 0; font-size: 13px; color: #71717a; }
            .oa-alerts-stack { display: flex; flex-direction: column; gap: 10px; margin-bottom: 18px; }
            .oa-alert {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                padding: 12px 16px;
                border-radius: 12px;
                font-size: 13px;
                line-height: 1.45;
            }
            .oa-alert-body { display: flex; align-items: flex-start; gap: 10px; flex: 1; min-width: 220px; }
            .oa-alert-actions { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
            .oa-alert-success { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
            .oa-alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
            .oa-alert-warning { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; }
            .oa-card {
                border: 1px solid #e4e4e7;
                border-radius: 14px;
                padding: 20px 22px;
                background: #ffffff;
                margin-bottom: 18px;
            }
            .oa-card-dark-accent { border: 1.5px solid #18181b; background: #fafafa; }
            .oa-card-title { margin: 0 0 4px; font-size: 15px; font-weight: 600; color: #09090b; }
            .oa-card-sub { margin: 0 0 16px; font-size: 13px; color: #71717a; }
            .oa-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 24px; }
            .oa-kv-label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: #71717a; margin-bottom: 3px; }
            .oa-kv-val { font-size: 13px; color: #09090b; word-break: break-word; }
            .oa-kv-val code { background: #f4f4f5; padding: 2px 6px; border-radius: 6px; font-size: 12px; color: #18181b; }

            /* Premium Non-Native Form Controls (override WP Admin native forms.css) */
            #oa-connect-app .oa-field-wrap { position: relative; display: flex; align-items: center; }
            #oa-connect-app .oa-field-icon {
                position: absolute;
                inset-inline-start: 12px;
                color: #a1a1aa;
                pointer-events: none;
                display: inline-flex;
            }
            #oa-connect-app input[type="text"].oa-input,
            #oa-connect-app input[type="search"].oa-input,
            #oa-connect-app input[type="url"].oa-input,
            #oa-connect-app select.oa-select {
                appearance: none !important;
                -webkit-appearance: none !important;
                min-height: 40px !important;
                height: auto !important;
                padding: 8px 14px !important;
                border: 1px solid #e4e4e7 !important;
                border-radius: 11px !important;
                background-color: #ffffff !important;
                color: #09090b !important;
                font-size: 12.5px !important;
                font-weight: 450 !important;
                line-height: 1.35 !important;
                box-shadow: 0 1px 2px rgba(9, 9, 11, 0.03) !important;
                transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease !important;
                max-width: 100% !important;
                min-width: 0 !important;
            }
            #oa-connect-app input.oa-input-has-icon { padding-inline-start: 36px !important; }
            #oa-connect-app input.oa-input::placeholder { color: #a1a1aa !important; }
            #oa-connect-app input.oa-input:hover,
            #oa-connect-app select.oa-select:hover { border-color: #a1a1aa !important; }
            #oa-connect-app input.oa-input:focus,
            #oa-connect-app select.oa-select:focus {
                outline: none !important;
                border-color: #09090b !important;
                box-shadow: 0 0 0 3px rgba(9, 9, 11, 0.08) !important;
            }
            #oa-connect-app select.oa-select {
                padding-inline-end: 34px !important;
                cursor: pointer;
                white-space: nowrap !important;
                overflow: hidden !important;
                text-overflow: ellipsis !important;
                background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2371717a' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E") !important;
                background-repeat: no-repeat !important;
                background-position: right 10px center !important;
                background-size: 15px 15px !important;
            }
            @supports (appearance: base-select) {
                #oa-connect-app select.oa-select,
                #oa-connect-app select.oa-select::picker(select) {
                    appearance: base-select !important;
                }
                #oa-connect-app select.oa-select {
                    background-image: none !important;
                    padding-inline-end: 12px !important;
                    align-items: center;
                    justify-content: space-between;
                    gap: 6px;
                    white-space: nowrap !important;
                    overflow: hidden !important;
                    text-overflow: ellipsis !important;
                }
                #oa-connect-app select.oa-select::picker-icon {
                    color: #71717a;
                    margin-inline-start: auto;
                    flex-shrink: 0;
                    transition: transform 0.15s ease;
                }
                #oa-connect-app select.oa-select:open::picker-icon { transform: rotate(180deg); }
                #oa-connect-app select.oa-select::picker(select) {
                    border: 1px solid #e4e4e7;
                    border-radius: 12px;
                    padding: 4px;
                    background: #ffffff;
                    box-shadow: 0 12px 28px rgba(9, 9, 11, 0.12);
                    margin-block-start: 4px;
                }
                #oa-connect-app select.oa-select option {
                    white-space: nowrap !important;
                    overflow: hidden !important;
                    text-overflow: ellipsis !important;
                    padding: 6px 10px;
                    border-radius: 8px;
                    font-size: 12.5px;
                    line-height: 1.35;
                    color: #18181b;
                }
                #oa-connect-app select.oa-select option:hover { background: #f4f4f5; }
                #oa-connect-app select.oa-select option::checkmark { color: #0284c7; }
            }

            .oa-filter-bar {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 10px;
                padding: 12px 14px;
                background: #fafafa;
                border: 1px solid #e4e4e7;
                border-radius: 12px;
                margin-bottom: 14px;
            }
            .oa-btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 6px;
                min-height: 38px;
                padding: 0 15px;
                border-radius: 10px;
                font-size: 13px;
                font-weight: 600;
                text-decoration: none;
                cursor: pointer;
                border: 1px solid transparent;
                transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
            }
            .oa-btn-sm { min-height: 32px; padding: 0 11px; font-size: 12px; border-radius: 8px; }
            .oa-btn-primary { background: #09090b; color: #ffffff; }
            .oa-btn-primary:hover { background: #27272a; color: #ffffff; }
            .oa-btn-secondary { background: #ffffff; color: #18181b; border-color: #d4d4d8; }
            .oa-btn-secondary:hover { background: #f4f4f5; color: #09090b; }
            .oa-kpi-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-bottom: 16px; }
            .oa-kpi { border: 1px solid #e4e4e7; border-radius: 12px; padding: 14px 16px; background: #fafafa; }
            .oa-kpi-label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: #71717a; }
            .oa-kpi-val { font-size: 22px; font-weight: 600; margin-top: 4px; color: #09090b; font-variant-numeric: tabular-nums; }
            .oa-table-wrap { border: 1px solid #e4e4e7; border-radius: 12px; overflow-x: auto; transition: opacity 0.15s ease; }
            .oa-table-wrap.is-loading { opacity: 0.52; pointer-events: none; }
            .oa-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
            .oa-table th {
                text-align: left;
                padding: 10px 14px;
                font-size: 11px;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #71717a;
                background: #fafafa;
                border-bottom: 1px solid #e4e4e7;
                white-space: nowrap;
            }
            .oa-table td { padding: 11px 14px; border-bottom: 1px solid #f4f4f5; color: #27272a; vertical-align: top; }
            .oa-table tr:last-child td { border-bottom: 0; }
            .oa-pill { display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; }
            .oa-pill-green { background: #ecfdf5; color: #065f46; }
            .oa-pill-red { background: #fef2f2; color: #991b1b; }
            .oa-pill-gray { background: #f4f4f5; color: #3f3f46; }
            .oa-pagination {
                display: flex;
                flex-wrap: wrap;
                justify-content: space-between;
                align-items: center;
                gap: 10px;
                margin-top: 14px;
                font-size: 12.5px;
                color: #71717a;
            }
            .oa-page-list { display: flex; flex-wrap: wrap; align-items: center; gap: 5px; }
            .oa-page-btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-width: 34px;
                min-height: 34px;
                padding: 0 10px;
                border-radius: 9px;
                border: 1px solid #e4e4e7;
                background: #ffffff;
                color: #3f3f46;
                font-size: 12px;
                font-weight: 600;
                text-decoration: none;
                cursor: pointer;
                transition: background 0.12s ease, border-color 0.12s ease;
            }
            .oa-page-btn:hover { background: #f4f4f5; color: #09090b; border-color: #d4d4d8; }
            .oa-page-btn.is-active { background: #09090b; color: #ffffff; border-color: #09090b; }
            .oa-page-btn.is-disabled { opacity: 0.45; pointer-events: none; background: #fafafa; }
            @media (forced-colors: active) {
                .oa-side-tab[aria-current="page"] { border: 2px solid Highlight; }
                .oa-side-tab[aria-current="page"]::before { background: Highlight; }
            }
            @media (max-width: 860px) {
                .oa-shell { grid-template-columns: 1fr; }
                .oa-sidebar { border-inline-end: 0; border-bottom: 1px solid #e4e4e7; }
                .oa-side-nav { flex-direction: row; overflow-x: auto; }
                .oa-side-tab { white-space: nowrap; }
                .oa-content { padding: 20px; }
                .oa-grid-2, .oa-kpi-grid { grid-template-columns: 1fr 1fr; }
            }
        </style>

        <div id="oa-connect-app" class="wrap">
            <div class="oa-shell">
                <!-- Left Minimalist Navigation Sidebar -->
                <aside class="oa-sidebar">
                    <div class="oa-brand">
                        <div class="oa-brand-mark" aria-hidden="true">
                            <svg width="36" height="36" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="sp-admin-g" x1="16" y1="48" x2="48" y2="24" gradientUnits="userSpaceOnUse"><stop offset="0%" stop-color="#10B981"/><stop offset="100%" stop-color="#06B6D4"/></linearGradient></defs><rect width="64" height="64" rx="16" fill="#0F172A"/><path d="M46.5 24.8V18.2L32 11.8L17.5 18.2V28.4C17.5 31.2 19 33.6 21.4 35.1L31.5 41.2V44.4L37.4 39.2L31.5 34.4V37.2L23.5 32.3C22.4 31.6 21.8 30.5 21.8 29.2V21.1L32 16.6L42.2 21.1V24.8H46.5Z" fill="#FFFFFF"/><path d="M17.5 35.6C18.8 43.4 24.6 49.4 32 52.6C39.9 49.2 46.5 42.4 46.5 33.4C46.5 30.8 45.1 28.4 42.8 27L32.6 20.8V17.8L26.8 22.9L32.6 27.6V24.9L40.4 29.6C41.5 30.3 42.2 31.4 42.2 32.8C42.2 39.6 37.5 45.1 32 47.8C26.9 45.4 22.9 40.9 21.8 35.6H17.5Z" fill="url(#sp-admin-g)"/></svg>
                        </div>
                        <div>
                            <div class="oa-brand-title">ShieldPass Connect</div>
                            <div class="oa-brand-sub">ShieldPass • v<?php echo esc_html( ONEACCESS_CONNECT_VERSION ); ?></div>
                        </div>
                    </div>

                    <div class="oa-status-pill <?php echo $is_connected ? 'is-connected' : 'is-disconnected'; ?>">
                        <span class="oa-status-dot" aria-hidden="true"></span>
                        <span><?php echo $is_connected ? 'Connected &amp; Locked' : 'Not Connected'; ?></span>
                    </div>

                    <nav class="oa-side-nav" aria-label="OneAccess Connect settings">
                        <?php foreach ( $tabs as $key => $tab ) : ?>
                            <?php $is_active = ( $active_tab === $key ); ?>
                            <a
                                href="<?php echo esc_url( add_query_arg( 'tab', $key, $base_url ) ); ?>"
                                class="oa-side-tab"
                                <?php echo $is_active ? 'aria-current="page"' : ''; ?>
                            >
                                <span class="oa-side-tab-left">
                                    <?php echo $tab['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <span><?php echo esc_html( $tab['label'] ); ?></span>
                                </span>
                                <?php if ( $tab['badge'] !== null ) : ?>
                                    <span class="oa-side-tab-badge <?php echo ! empty( $tab['tone'] ) ? 'is-' . esc_attr( $tab['tone'] ) : ''; ?>">
                                        <?php echo esc_html( $tab['badge'] ); ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>

                    <div class="oa-side-footer">
                        WP <?php echo esc_html( $wp_version ); ?> • PHP <?php echo esc_html( PHP_VERSION ); ?><br>
                        <?php echo is_ssl() ? 'HTTPS Active' : 'HTTP (Non-SSL)'; ?> • <?php echo class_exists( 'WooCommerce' ) ? 'WooCommerce' : 'WordPress'; ?>
                    </div>
                </aside>

                <!-- Right Content Pane -->
                <main class="oa-content">
                    <?php $this->render_inline_alerts( $settings, $is_connected, $active_tab, $base_url, $update_cache, $has_update ); ?>

                    <?php
                    if ( $active_tab === 'activity' ) {
                        $this->render_activity_tab( $base_url, $stats );
                    } elseif ( $active_tab === 'users' ) {
                        $this->render_users_tab( $base_url );
                    } elseif ( $active_tab === 'updates' ) {
                        $this->render_updates_tab( $settings, $update_cache, $has_update );
                    } else {
                        $this->render_connection_tab( $settings, $has_secret, $is_connected, $stats );
                    }
                    ?>
                </main>
            </div>
        </div>
        <?php
    }

    /**
     * Surface ALL errors, warnings, and notices cleanly inside the plugin UI.
     */
    private function render_inline_alerts( array $settings, $is_connected, $active_tab, $base_url, $update_cache, $has_update ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $notice_type = isset( $_GET['oa_notice_type'] ) ? sanitize_key( wp_unslash( $_GET['oa_notice_type'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $notice_msg  = isset( $_GET['oa_notice_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['oa_notice_msg'] ) ) : '';

        $alerts = array();

        if ( $notice_msg !== '' ) {
            $alerts[] = array(
                'type'    => in_array( $notice_type, array( 'error', 'warning', 'success' ), true ) ? $notice_type : 'success',
                'title'   => $notice_type === 'error' ? 'Error:' : ( $notice_type === 'warning' ? 'Warning:' : 'Done:' ),
                'message' => $notice_msg,
                'actions' => '',
            );
        }

        if ( ! empty( $settings['last_error'] ) && $settings['last_error'] !== $notice_msg ) {
            $dismiss_form  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0;">';
            $dismiss_form .= '<input type="hidden" name="action" value="oneaccess_dismiss_error">';
            $dismiss_form .= '<input type="hidden" name="tab" value="' . esc_attr( $active_tab ) . '">';
            $dismiss_form .= wp_nonce_field( 'oneaccess_dismiss_error_action', 'oneaccess_dismiss_error_nonce', true, false );
            $dismiss_form .= '<button type="submit" class="oa-btn oa-btn-secondary oa-btn-sm">Dismiss</button></form>';

            $alerts[] = array(
                'type'    => 'error',
                'title'   => 'Last Plugin Error' . ( ! empty( $settings['last_error_at'] ) ? ' (' . esc_html( $settings['last_error_at'] ) . ')' : '' ) . ':',
                'message' => (string) $settings['last_error'],
                'actions' => $dismiss_form,
            );
        }

        if ( ! $is_connected && $active_tab !== 'connection' ) {
            $alerts[] = array(
                'type'    => 'warning',
                'title'   => 'Not Connected:',
                'message' => 'This WordPress site is not yet connected to OneAccess. Paste your OneAccess API Key in the Connection tab.',
                'actions' => '<a href="' . esc_url( add_query_arg( 'tab', 'connection', $base_url ) ) . '" class="oa-btn oa-btn-primary oa-btn-sm">Connect Now</a>',
            );
        }

        if ( $is_connected && ! is_ssl() && ! empty( $settings['require_https'] ) ) {
            $alerts[] = array(
                'type'    => 'warning',
                'title'   => 'HTTPS Policy Warning:',
                'message' => 'HTTPS enforcement is enabled, but this WordPress site is currently served over HTTP. One-click SSO callbacks will be rejected until SSL/HTTPS is active.',
                'actions' => '',
            );
        }

        if ( $is_connected ) {
            $unsynced = OneAccess_Storage::unsynced_count();
            if ( $unsynced > 0 ) {
                $sync_btn  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0;">';
                $sync_btn .= '<input type="hidden" name="action" value="oneaccess_test_connection">';
                $sync_btn .= wp_nonce_field( 'oneaccess_test_conn_action', 'oneaccess_test_conn_nonce', true, false );
                $sync_btn .= '<button type="submit" class="oa-btn oa-btn-secondary oa-btn-sm">Sync Now</button></form>';

                $alerts[] = array(
                    'type'    => 'warning',
                    'title'   => 'Pending Log Sync:',
                    'message' => $unsynced . ' local WordPress activity log(s) have not been synced to the central OneAccess platform yet.',
                    'actions' => $sync_btn,
                );
            }
        }

        $recent_failures = OneAccess_Storage::recent_failure_count( 24 );
        if ( $recent_failures > 0 && $active_tab !== 'activity' ) {
            $alerts[] = array(
                'type'    => 'warning',
                'title'   => 'Security / Activity Warning:',
                'message' => $recent_failures . ' failed or blocked event(s) recorded on this site in the last 24 hours.',
                'actions' => '<a href="' . esc_url( add_query_arg( array( 'tab' => 'activity', 'oa_status' => 'failure' ), $base_url ) ) . '" class="oa-btn oa-btn-secondary oa-btn-sm">Inspect Failures</a>',
            );
        }

        if ( $has_update && $active_tab !== 'updates' ) {
            $alerts[] = array(
                'type'    => 'warning',
                'title'   => 'Plugin Update Available:',
                'message' => 'OneAccess Connect v' . (string) $update_cache['version'] . ' is published on your OneAccess platform (running v' . ONEACCESS_CONNECT_VERSION . ').',
                'actions' => '<a href="' . esc_url( add_query_arg( 'tab', 'updates', $base_url ) ) . '" class="oa-btn oa-btn-primary oa-btn-sm">View Update</a>',
            );
        }

        if ( empty( $alerts ) ) {
            return;
        }

        echo '<div class="oa-alerts-stack" role="region" aria-label="Plugin alerts and notices">';
        foreach ( $alerts as $a ) {
            $cls = $a['type'] === 'error' ? 'oa-alert-error' : ( $a['type'] === 'warning' ? 'oa-alert-warning' : 'oa-alert-success' );
            echo '<div class="oa-alert ' . esc_attr( $cls ) . '" role="' . ( $a['type'] === 'error' ? 'alert' : 'status' ) . '">';
            echo '<div class="oa-alert-body"><div><strong>' . esc_html( $a['title'] ) . '</strong> ' . esc_html( $a['message'] ) . '</div></div>';
            if ( ! empty( $a['actions'] ) ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo '<div class="oa-alert-actions">' . $a['actions'] . '</div>';
            }
            echo '</div>';
        }
        echo '</div>';
    }

    private function render_connection_tab( array $settings, $has_secret, $is_connected, array $stats ) {
        global $wp_version;
        ?>
        <div class="oa-header">
            <div>
                <h2>Connection &amp; Diagnostics</h2>
                <p>Link this WordPress site to Techvizo/RMB OneAccess with a single encrypted API key.</p>
            </div>
            <?php if ( $has_secret ) : ?>
                <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
                        <input type="hidden" name="action" value="oneaccess_test_connection">
                        <?php wp_nonce_field( 'oneaccess_test_conn_action', 'oneaccess_test_conn_nonce' ); ?>
                        <button type="submit" class="oa-btn oa-btn-primary">Sync Inventory, Logs &amp; Check Lock Status</button>
                    </form>
                    <?php if ( $is_connected ) : ?>
                        <button
                            type="button"
                            id="oa-open-disconnect-btn"
                            class="oa-btn oa-btn-secondary"
                            style="border-color:#fca5a5;color:#991b1b;background:#fef2f2;"
                        >
                            Disconnect Website
                        </button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ( ! $is_connected ) : ?>
            <div class="oa-card oa-card-dark-accent">
                <h3 class="oa-card-title">Connect This Website</h3>
                <p class="oa-card-sub">
                    Paste your <strong>OneAccess API Key</strong> from OneAccess &rarr; <em>Integration Settings</em> and click <strong>Connect Website</strong>. Your site, installed plugins, themes, and activity logs will sync automatically.
                </p>

                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="oneaccess_auto_connect">
                    <?php wp_nonce_field( 'oneaccess_auto_connect_action', 'oneaccess_auto_connect_nonce' ); ?>

                    <label for="oa_api_key" style="display:block;font-size:12.5px;font-weight:600;margin-bottom:6px;color:#18181b;">
                        OneAccess API Key <span style="color:#dc2626;">*</span>
                    </label>
                    <input
                        id="oa_api_key"
                        name="api_key"
                        type="text"
                        required
                        autocomplete="off"
                        spellcheck="false"
                        placeholder="oa_api_..."
                        class="oa-input"
                        style="width:100%;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;margin-bottom:10px;"
                    >

                    <details style="margin-bottom:16px;">
                        <summary style="cursor:pointer;color:#71717a;font-size:12px;">Optional: Override OneAccess Server URL (Local / Docker dev)</summary>
                        <div style="margin-top:8px;">
                            <input
                                name="platform_url_override"
                                type="url"
                                placeholder="e.g. https://login.wmihosting.com"
                                class="oa-input"
                                style="width:100%;max-width:440px;"
                            >
                        </div>
                    </details>

                    <button type="submit" class="oa-btn oa-btn-primary">Connect Website</button>
                </form>
            </div>
        <?php else : ?>
            <div class="oa-alert oa-alert-success" style="margin-bottom:18px;">
                <span>
                    <strong>Protected Connection Active:</strong> Managed by <strong><?php echo esc_html( $settings['platform_name'] ); ?></strong>. Plugin deactivation and removal remain locked until authorized with your <strong>WordPress Admin password</strong> or an authorized <strong>OneAccess password</strong>.
                </span>
            </div>

            <dialog id="oa-disconnect-modal" style="border:1px solid #e4e4e7;border-radius:16px;padding:0;max-width:420px;width:calc(100% - 32px);box-shadow:0 20px 50px rgba(9,9,11,0.18);">
                <form id="oa-disconnect-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
                    <input type="hidden" name="action" value="oneaccess_disconnect_site">
                    <?php wp_nonce_field( 'oneaccess_disconnect_site_action', 'oneaccess_disconnect_site_nonce' ); ?>
                    <div style="padding:18px 20px;border-bottom:1px solid #f4f4f5;display:flex;align-items:center;justify-content:space-between;gap:12px;">
                        <div>
                            <h3 style="margin:0;font-size:15px;font-weight:700;color:#09090b;">Disconnect Website?</h3>
                            <div style="font-size:12px;color:#71717a;margin-top:2px;">WP Admin or OneAccess password required</div>
                        </div>
                        <button type="button" id="oa-disc-close" class="oa-btn oa-btn-secondary oa-btn-sm">Cancel</button>
                    </div>
                    <div style="padding:18px 20px;display:flex;flex-direction:column;gap:12px;">
                        <p style="margin:0;font-size:12.5px;color:#3f3f46;line-height:1.5;">
                            Enter your <strong>WordPress Admin password</strong> OR the <strong>OneAccess password</strong> of a Super Admin, Admin, or employee assigned to this website/project.
                        </p>
                        <div id="oa-disc-error" role="alert" style="display:none;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:10px;padding:10px 12px;font-size:12.5px;line-height:1.45;"></div>
                        <div>
                            <label for="oa_disc_pass" style="display:block;font-size:12px;font-weight:600;color:#18181b;margin-bottom:5px;">
                                Password <span style="color:#dc2626;">*</span>
                            </label>
                            <input
                                id="oa_disc_pass"
                                name="oa_disconnect_password"
                                type="password"
                                required
                                autocomplete="current-password"
                                placeholder="Enter WP Admin or OneAccess password"
                                class="oa-input"
                                style="width:100%;"
                            >
                        </div>
                        <div style="display:flex;justify-content:flex-end;gap:8px;padding-top:6px;border-top:1px solid #f4f4f5;">
                            <button type="button" id="oa-disc-cancel" class="oa-btn oa-btn-secondary">Cancel</button>
                            <button type="submit" id="oa-disc-submit" class="oa-btn" style="background:#dc2626;color:#ffffff;">Authorize &amp; Disconnect</button>
                        </div>
                    </div>
                </form>
            </dialog>
            <script>
            (function() {
                var openBtn = document.getElementById('oa-open-disconnect-btn');
                var dialog = document.getElementById('oa-disconnect-modal');
                var form = document.getElementById('oa-disconnect-form');
                var closeBtn = document.getElementById('oa-disc-close');
                var cancelBtn = document.getElementById('oa-disc-cancel');
                var passInput = document.getElementById('oa_disc_pass');
                var errBox = document.getElementById('oa-disc-error');
                var submitBtn = document.getElementById('oa-disc-submit');
                var ajaxNonce = <?php echo wp_json_encode( wp_create_nonce( 'oneaccess_disconnect_site_action' ) ); ?>;
                if (!openBtn || !dialog) return;

                function clearError() {
                    if (errBox) {
                        errBox.style.display = 'none';
                        errBox.textContent = '';
                    }
                }
                function showError(msg) {
                    if (errBox) {
                        errBox.textContent = msg;
                        errBox.style.display = 'block';
                    }
                }
                function closeModal() {
                    clearError();
                    if (passInput) passInput.value = '';
                    if (typeof dialog.close === 'function') dialog.close();
                    else dialog.removeAttribute('open');
                }
                openBtn.addEventListener('click', function() {
                    clearError();
                    if (typeof dialog.showModal === 'function') dialog.showModal();
                    else dialog.setAttribute('open', 'open');
                    if (passInput) setTimeout(function() { passInput.focus(); }, 20);
                });
                if (closeBtn) closeBtn.addEventListener('click', closeModal);
                if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
                dialog.addEventListener('click', function(e) {
                    if (e.target === dialog) closeModal();
                });

                if (form && typeof ajaxurl !== 'undefined') {
                    form.addEventListener('submit', function(e) {
                        e.preventDefault();
                        clearError();
                        var pwd = passInput ? passInput.value : '';
                        if (!pwd.trim()) {
                            showError('Please enter your WordPress Admin or OneAccess password.');
                            if (passInput) passInput.focus();
                            return;
                        }
                        if (submitBtn) {
                            submitBtn.disabled = true;
                            submitBtn.textContent = 'Authorizing...';
                        }
                        var fd = new FormData();
                        fd.append('action', 'oneaccess_disconnect_site');
                        fd.append('nonce', ajaxNonce);
                        fd.append('oa_disconnect_password', pwd);

                        fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
                            .then(function(r) {
                                return r.json().catch(function() {
                                    return { success: false, data: { message: 'Unexpected server response (HTTP ' + r.status + ').' } };
                                });
                            })
                            .then(function(res) {
                                if (res && res.success) {
                                    window.location.href = (res.data && res.data.redirect_url) ? res.data.redirect_url : window.location.href;
                                    return;
                                }
                                var errMsg = (res && res.data && res.data.message) ? res.data.message : 'Disconnect rejected. Verify your password.';
                                showError(errMsg);
                                if (passInput) {
                                    passInput.value = '';
                                    passInput.focus();
                                }
                            })
                            .catch(function() {
                                showError('Network request failed while disconnecting. Please try again.');
                            })
                            .finally(function() {
                                if (submitBtn) {
                                    submitBtn.disabled = false;
                                    submitBtn.textContent = 'Authorize & Disconnect';
                                }
                            });
                    });
                }
            })();
            </script>
        <?php endif; ?>

        <div class="oa-card">
            <h3 class="oa-card-title">Connection Telemetry</h3>
            <p class="oa-card-sub">Live transport, encryption, and endpoint configuration for this WordPress installation.</p>

            <div class="oa-grid-2">
                <div>
                    <div class="oa-kv-label">Status</div>
                    <div class="oa-kv-val">
                        <?php echo $is_connected ? '<span class="oa-pill oa-pill-green">Connected &amp; Locked</span>' : '<span class="oa-pill oa-pill-red">Disconnected</span>'; ?>
                    </div>
                </div>
                <div>
                    <div class="oa-kv-label">Central Platform</div>
                    <div class="oa-kv-val"><code><?php echo esc_html( $settings['platform_url'] ?: 'Not configured' ); ?></code></div>
                </div>
                <div>
                    <div class="oa-kv-label">Site Key</div>
                    <div class="oa-kv-val"><code><?php echo esc_html( $settings['site_key'] ?: 'Not assigned' ); ?></code></div>
                </div>
                <div>
                    <div class="oa-kv-label">Secret Storage</div>
                    <div class="oa-kv-val">
                        <?php echo $has_secret ? '<span class="oa-pill oa-pill-green">AES-256-GCM Encrypted</span>' : '<span class="oa-pill oa-pill-gray">Not configured</span>'; ?>
                    </div>
                </div>
                <div>
                    <div class="oa-kv-label">Connected At (UTC)</div>
                    <div class="oa-kv-val"><?php echo esc_html( $settings['connected_at'] ?: '—' ); ?></div>
                </div>
                <div>
                    <div class="oa-kv-label">Last Heartbeat (UTC)</div>
                    <div class="oa-kv-val">
                        <?php echo esc_html( $settings['last_heartbeat_at'] ?: '—' ); ?>
                        <?php if ( ! empty( $settings['last_heartbeat_latency_ms'] ) ) : ?>
                            <strong>(<?php echo (int) $settings['last_heartbeat_latency_ms']; ?>ms)</strong>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="oa-kv-label">SSO Callback Endpoint</div>
                    <div class="oa-kv-val"><code><?php echo esc_html( home_url( '/?oneaccess_sso=callback' ) ); ?></code></div>
                </div>
                <div>
                    <div class="oa-kv-label">Signed REST Namespace</div>
                    <div class="oa-kv-val"><code><?php echo esc_html( rest_url( 'oneaccess/v1/' ) ); ?></code></div>
                </div>
                <div>
                    <div class="oa-kv-label">Environment</div>
                    <div class="oa-kv-val">WP <?php echo esc_html( $wp_version ); ?> • PHP <?php echo esc_html( PHP_VERSION ); ?> • Plugin v<?php echo esc_html( ONEACCESS_CONNECT_VERSION ); ?></div>
                </div>
                <div>
                    <div class="oa-kv-label">Default SSO Login User</div>
                    <div class="oa-kv-val">
                        <?php if ( ! empty( $settings['default_wp_user_login'] ) ) : ?>
                            <code><?php echo esc_html( $settings['default_wp_user_login'] ); ?></code>
                            <?php if ( ! empty( $settings['default_wp_role'] ) ) : ?>
                                <span class="oa-pill oa-pill-blue" style="margin-left:6px;"><?php echo esc_html( $settings['default_wp_role'] ); ?></span>
                            <?php endif; ?>
                        <?php else : ?>
                            —
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="oa-kv-label">Activity Stream</div>
                    <div class="oa-kv-val">
                        <strong><?php echo (int) $stats['total']; ?></strong> logged • <strong><?php echo (int) $stats['logins_success']; ?></strong> logins • <strong><?php echo (int) $stats['failures']; ?></strong> blocked
                    </div>
                </div>
            </div>
        </div>

        <?php
        $sec_policy = OneAccess_Storage::get_security_policy();
        $last_rot   = ! empty( $sec_policy['last_password_rotation_at'] ) ? gmdate( 'Y-m-d H:i:s \U\T\C', (int) $sec_policy['last_password_rotation_at'] ) : 'Pending next cycle';
        ?>
        <div class="oa-card">
            <h3 class="oa-card-title">Synced WordPress Password Rotation &amp; Ephemeral Session Policy</h3>
            <p class="oa-card-sub">
                Managed centrally from OneAccess (<?php echo $sec_policy['source'] === 'company' ? '<strong>Company Override</strong>' : '<strong>Global Settings</strong>'; ?>). Synced automatically on login, verify, and heartbeat.
            </p>
            <div class="oa-grid-2">
                <div>
                    <div class="oa-kv-label">Automatic Password Rotation</div>
                    <div class="oa-kv-val">
                        <?php if ( ! empty( $sec_policy['password_rotation_enabled'] ) ) : ?>
                            <span class="oa-pill oa-pill-green">Active — Every <?php echo (int) $sec_policy['password_rotation_interval_minutes']; ?> min</span>
                        <?php else : ?>
                            <span class="oa-pill oa-pill-gray">Off</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="oa-kv-label">Protected WP Roles</div>
                    <div class="oa-kv-val">
                        <?php if ( ! empty( $sec_policy['password_rotation_enabled'] ) && ! empty( $sec_policy['password_rotation_roles'] ) ) : ?>
                            <?php foreach ( $sec_policy['password_rotation_roles'] as $r_slug ) : ?>
                                <code style="margin-right:4px;"><?php echo esc_html( $r_slug ); ?></code>
                            <?php endforeach; ?>
                        <?php else : ?>
                            —
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="oa-kv-label">Ephemeral Session Destroyer</div>
                    <div class="oa-kv-val">
                        <?php if ( ! empty( $sec_policy['session_destroy_after_login'] ) ) : ?>
                            <span class="oa-pill oa-pill-green">Active — Destroy after <?php echo (int) $sec_policy['session_ttl_minutes']; ?> min &amp; on logout</span>
                        <?php else : ?>
                            <span class="oa-pill oa-pill-gray">Off (Standard WP Session)</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="oa-kv-label">Last Scheduled Password Rotation</div>
                    <div class="oa-kv-val"><?php echo esc_html( $last_rot ); ?></div>
                </div>
                <div>
                    <div class="oa-kv-label">Direct wp-login.php Block</div>
                    <div class="oa-kv-val">
                        <?php if ( ! empty( $sec_policy['block_wp_login_page'] ) ) : ?>
                            <?php
                            $block_title = ! empty( $sec_policy['block_wp_login_title'] )
                                ? $sec_policy['block_wp_login_title']
                                : 'Direct WordPress Login Disabled';
                            ?>
                            <span class="oa-pill oa-pill-green">Blocked — <?php echo esc_html( $block_title ); ?></span>
                        <?php else : ?>
                            <span class="oa-pill oa-pill-gray">Off (Standard wp-login.php allowed)</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="oa-kv-label">Portal Link on Blocked Screen</div>
                    <div class="oa-kv-val">
                        <?php
                        $block_link = ! empty( $sec_policy['block_wp_login_platform_url'] )
                            ? $sec_policy['block_wp_login_platform_url']
                            : ( ! empty( $settings['platform_url'] ) ? $settings['platform_url'] : '—' );
                        echo esc_html( $block_link );
                        ?>
                    </div>
                </div>
                <div>
                    <div class="oa-kv-label">WordPress User Creation &amp; Editing</div>
                    <div class="oa-kv-val">
                        <?php if ( ! empty( $sec_policy['block_wp_user_management'] ) ) : ?>
                            <span class="oa-pill oa-pill-green">Locked — WP users cannot be created or edited locally</span>
                        <?php else : ?>
                            <span class="oa-pill oa-pill-gray">Allowed (Standard WP user editing permitted)</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    private function render_activity_tab( $base_url, array $stats ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $filter_event  = isset( $_GET['oa_event'] ) ? sanitize_text_field( wp_unslash( $_GET['oa_event'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $filter_status = isset( $_GET['oa_status'] ) ? sanitize_key( wp_unslash( $_GET['oa_status'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $filter_search = isset( $_GET['oa_search'] ) ? sanitize_text_field( wp_unslash( $_GET['oa_search'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $per_page      = isset( $_GET['oa_per_page'] ) ? absint( $_GET['oa_per_page'] ) : 15;
        if ( ! in_array( $per_page, array( 15, 25, 50, 100 ), true ) ) {
            $per_page = 15;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $paged = isset( $_GET['oa_paged'] ) ? max( 1, absint( $_GET['oa_paged'] ) ) : 1;

        $events     = OneAccess_Storage::distinct_events();
        $result     = OneAccess_Storage::query_logs(
            array(
                'event'    => $filter_event,
                'status'   => $filter_status,
                'search'   => $filter_search,
                'per_page' => $per_page,
                'paged'    => $paged,
            )
        );
        $ajax_nonce = wp_create_nonce( 'oneaccess_ajax_filter' );
        ?>
        <div class="oa-header">
            <div>
                <h2>Activity Logs</h2>
                <p>Live AJAX-filtered audit trail of WordPress &amp; OneAccess SSO events synced to your central platform.</p>
            </div>
            <form id="oa-export-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="oneaccess_export_logs">
                <input type="hidden" name="event" id="oa-exp-event" value="<?php echo esc_attr( $filter_event ); ?>">
                <input type="hidden" name="status" id="oa-exp-status" value="<?php echo esc_attr( $filter_status ); ?>">
                <input type="hidden" name="search" id="oa-exp-search" value="<?php echo esc_attr( $filter_search ); ?>">
                <?php wp_nonce_field( 'oneaccess_export_logs_action', 'oneaccess_export_logs_nonce' ); ?>
                <button type="submit" class="oa-btn oa-btn-secondary">Export CSV</button>
            </form>
        </div>

        <div class="oa-kpi-grid">
            <div class="oa-kpi">
                <div class="oa-kpi-label">Total Events</div>
                <div class="oa-kpi-val"><?php echo (int) $stats['total']; ?></div>
            </div>
            <div class="oa-kpi">
                <div class="oa-kpi-label">SSO Logins</div>
                <div class="oa-kpi-val" style="color:#065f46;"><?php echo (int) $stats['logins_success']; ?></div>
            </div>
            <div class="oa-kpi">
                <div class="oa-kpi-label">Blocked / Failed</div>
                <div class="oa-kpi-val" style="color:#991b1b;"><?php echo (int) $stats['failures']; ?></div>
            </div>
            <div class="oa-kpi">
                <div class="oa-kpi-label">Revocations</div>
                <div class="oa-kpi-val" style="color:#92400e;"><?php echo (int) $stats['revocations']; ?></div>
            </div>
        </div>

        <form id="oa-logs-filter-form" method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="oa-filter-bar">
            <input type="hidden" name="page" value="techvizo-oneaccess-connect">
            <input type="hidden" name="tab" value="activity">

            <div class="oa-field-wrap" style="flex:1;min-width:210px;">
                <span class="oa-field-icon" aria-hidden="true">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </span>
                <input id="oa-f-search" type="search" name="oa_search" value="<?php echo esc_attr( $filter_search ); ?>" placeholder="Search actor, IP, message..." class="oa-input oa-input-has-icon" style="width:100%;">
            </div>

            <select id="oa-f-event" name="oa_event" aria-label="Filter by event" class="oa-select" style="min-width:170px;">
                <option value="">All Events</option>
                <?php foreach ( $events as $ev ) : ?>
                    <option value="<?php echo esc_attr( $ev ); ?>" <?php selected( $filter_event, $ev ); ?>><?php echo esc_html( $ev ); ?></option>
                <?php endforeach; ?>
            </select>

            <select id="oa-f-status" name="oa_status" aria-label="Filter by status" class="oa-select" style="min-width:130px;">
                <option value="">All Statuses</option>
                <option value="success" <?php selected( $filter_status, 'success' ); ?>>Success</option>
                <option value="failure" <?php selected( $filter_status, 'failure' ); ?>>Failure</option>
            </select>

            <select id="oa-f-per-page" name="oa_per_page" aria-label="Rows per page" class="oa-select" style="min-width:110px;">
                <?php foreach ( array( 15, 25, 50, 100 ) as $pp ) : ?>
                    <option value="<?php echo (int) $pp; ?>" <?php selected( $per_page, $pp ); ?>><?php echo (int) $pp; ?> / page</option>
                <?php endforeach; ?>
            </select>

            <button type="button" id="oa-f-reset" class="oa-btn oa-btn-secondary">Reset</button>
        </form>

        <div id="oa-logs-table-wrap" class="oa-table-wrap">
            <table class="oa-table">
                <thead>
                    <tr>
                        <th>UTC Time</th>
                        <th>Event</th>
                        <th>Status</th>
                        <th>Actor</th>
                        <th>IP</th>
                        <th>Message</th>
                    </tr>
                </thead>
                <tbody id="oa-logs-tbody">
                    <?php echo $this->build_log_rows_html( $result['items'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </tbody>
            </table>
        </div>

        <div id="oa-logs-pagination">
            <?php
            echo $this->build_pagination_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                $result['paged'],
                $result['pages'],
                $result['total'],
                $result['per_page'],
                $base_url,
                array(
                    'tab'         => 'activity',
                    'oa_event'    => $filter_event,
                    'oa_status'   => $filter_status,
                    'oa_search'   => $filter_search,
                    'oa_per_page' => $per_page,
                ),
                'oa_paged',
                'logs'
            );
            ?>
        </div>

        <dialog id="oa-log-modal" style="border:1px solid #e4e4e7;border-radius:16px;padding:0;max-width:520px;width:calc(100% - 32px);box-shadow:0 20px 50px rgba(9,9,11,0.18);">
            <div style="padding:18px 20px;border-bottom:1px solid #f4f4f5;display:flex;align-items:center;justify-content:space-between;gap:12px;">
                <div>
                    <h3 id="oa-m-event" style="margin:0;font-size:15px;font-weight:700;color:#09090b;">Activity Log Details</h3>
                    <div id="oa-m-time" style="font-size:12px;color:#71717a;margin-top:2px;"></div>
                </div>
                <button type="button" id="oa-m-close" class="oa-btn oa-btn-secondary oa-btn-sm">Close</button>
            </div>
            <div style="padding:18px 20px;font-size:12.5px;color:#27272a;">
                <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;background:#fafafa;border:1px solid #e4e4e7;border-radius:12px;padding:12px;margin-bottom:14px;">
                    <div><strong style="display:block;font-size:11px;color:#71717a;text-transform:uppercase;">Status</strong><span id="oa-m-status"></span></div>
                    <div><strong style="display:block;font-size:11px;color:#71717a;text-transform:uppercase;">IP Address</strong><code id="oa-m-ip"></code></div>
                    <div style="grid-column:span 2;"><strong style="display:block;font-size:11px;color:#71717a;text-transform:uppercase;">Actor</strong><span id="oa-m-actor"></span></div>
                </div>
                <div style="font-size:11px;font-weight:600;color:#71717a;text-transform:uppercase;margin-bottom:6px;">Full Message</div>
                <div id="oa-m-message" style="background:#ffffff;border:1px solid #e4e4e7;border-radius:12px;padding:12px;white-space:pre-wrap;word-break:break-word;line-height:1.55;"></div>
            </div>
        </dialog>

        <script>
        (function() {
            var dialog = document.getElementById('oa-log-modal');
            var closeBtn = document.getElementById('oa-m-close');
            var tbodyEl = document.getElementById('oa-logs-tbody');
            if (dialog && tbodyEl) {
                tbodyEl.addEventListener('click', function(e) {
                    var btn = e.target.closest('[data-oa-log-msg]');
                    if (!btn) return;
                    document.getElementById('oa-m-event').textContent = btn.getAttribute('data-oa-log-event') || 'Activity Log';
                    document.getElementById('oa-m-time').textContent = btn.getAttribute('data-oa-log-time') || '';
                    document.getElementById('oa-m-status').textContent = btn.getAttribute('data-oa-log-status') || '';
                    document.getElementById('oa-m-ip').textContent = btn.getAttribute('data-oa-log-ip') || '—';
                    document.getElementById('oa-m-actor').textContent = btn.getAttribute('data-oa-log-actor') || '—';
                    document.getElementById('oa-m-message').textContent = btn.getAttribute('data-oa-log-msg') || '';
                    if (typeof dialog.showModal === 'function') {
                        dialog.showModal();
                    } else {
                        dialog.setAttribute('open', 'open');
                    }
                });
                if (closeBtn) {
                    closeBtn.addEventListener('click', function() {
                        if (typeof dialog.close === 'function') dialog.close();
                        else dialog.removeAttribute('open');
                    });
                }
                dialog.addEventListener('click', function(e) {
                    if (e.target === dialog && typeof dialog.close === 'function') dialog.close();
                });
            }
        })();
        </script>
        <script>
        (function() {
            var form = document.getElementById('oa-logs-filter-form');
            var wrap = document.getElementById('oa-logs-table-wrap');
            var tbody = document.getElementById('oa-logs-tbody');
            var pager = document.getElementById('oa-logs-pagination');
            if (!form || !tbody || !pager || typeof ajaxurl === 'undefined') return;

            var searchEl = document.getElementById('oa-f-search');
            var eventEl = document.getElementById('oa-f-event');
            var statusEl = document.getElementById('oa-f-status');
            var perPageEl = document.getElementById('oa-f-per-page');
            var resetBtn = document.getElementById('oa-f-reset');
            var timer = null;
            var nonce = <?php echo wp_json_encode( $ajax_nonce ); ?>;

            function fetchLogs(page) {
                wrap.classList.add('is-loading');
                var fd = new FormData();
                fd.append('action', 'oneaccess_filter_logs');
                fd.append('nonce', nonce);
                fd.append('oa_search', searchEl.value || '');
                fd.append('oa_event', eventEl.value || '');
                fd.append('oa_status', statusEl.value || '');
                fd.append('oa_per_page', perPageEl.value || '15');
                fd.append('oa_paged', String(page || 1));

                document.getElementById('oa-exp-search').value = searchEl.value || '';
                document.getElementById('oa-exp-event').value = eventEl.value || '';
                document.getElementById('oa-exp-status').value = statusEl.value || '';

                fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
                    .then(function(r) { return r.json(); })
                    .then(function(res) {
                        if (res && res.success && res.data) {
                            tbody.innerHTML = res.data.rows_html;
                            pager.innerHTML = res.data.pagination_html;
                        }
                    })
                    .finally(function() { wrap.classList.remove('is-loading'); });
            }

            form.addEventListener('submit', function(e) { e.preventDefault(); fetchLogs(1); });
            searchEl.addEventListener('input', function() {
                clearTimeout(timer);
                timer = setTimeout(function() { fetchLogs(1); }, 260);
            });
            eventEl.addEventListener('change', function() { fetchLogs(1); });
            statusEl.addEventListener('change', function() { fetchLogs(1); });
            perPageEl.addEventListener('change', function() { fetchLogs(1); });
            resetBtn.addEventListener('click', function() {
                searchEl.value = '';
                eventEl.value = '';
                statusEl.value = '';
                perPageEl.value = '15';
                fetchLogs(1);
            });
            pager.addEventListener('click', function(e) {
                var btn = e.target.closest('[data-oa-page]');
                if (!btn) return;
                e.preventDefault();
                fetchLogs(parseInt(btn.getAttribute('data-oa-page'), 10) || 1);
            });
        })();
        </script>
        <?php
    }

    private function render_users_tab( $base_url ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $search = isset( $_GET['oa_user_search'] ) ? sanitize_text_field( wp_unslash( $_GET['oa_user_search'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $status = isset( $_GET['oa_user_status'] ) ? sanitize_key( wp_unslash( $_GET['oa_user_status'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $paged  = isset( $_GET['oa_users_paged'] ) ? max( 1, absint( $_GET['oa_users_paged'] ) ) : 1;

        $data       = $this->query_managed_users( $search, $status, $paged, 15 );
        $ajax_nonce = wp_create_nonce( 'oneaccess_ajax_filter' );
        ?>
        <div class="oa-header">
            <div>
                <h2>Managed Users (<?php echo (int) $data['total']; ?>)</h2>
                <p>Team accounts provisioned and role-synced via OneAccess. Native password login &amp; resets are disabled.</p>
            </div>
        </div>

        <form id="oa-users-filter-form" method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="oa-filter-bar">
            <input type="hidden" name="page" value="techvizo-oneaccess-connect">
            <input type="hidden" name="tab" value="users">

            <div class="oa-field-wrap" style="flex:1;min-width:210px;">
                <span class="oa-field-icon" aria-hidden="true">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </span>
                <input id="oa-u-search" type="search" name="oa_user_search" value="<?php echo esc_attr( $search ); ?>" placeholder="Search username or email..." class="oa-input oa-input-has-icon" style="width:100%;">
            </div>

            <select id="oa-u-status" name="oa_user_status" aria-label="Filter user status" class="oa-select" style="min-width:140px;">
                <option value="">All Statuses</option>
                <option value="active" <?php selected( $status, 'active' ); ?>>Active</option>
                <option value="revoked" <?php selected( $status, 'revoked' ); ?>>Revoked</option>
            </select>

            <button type="button" id="oa-u-reset" class="oa-btn oa-btn-secondary">Reset</button>
        </form>

        <div id="oa-users-table-wrap" class="oa-table-wrap">
            <table class="oa-table">
                <thead>
                    <tr>
                        <th>WP Username</th>
                        <th>Email</th>
                        <th>Employee ID</th>
                        <th>WP Role</th>
                        <th>Sessions</th>
                        <th>Status</th>
                        <th>Last Login (UTC)</th>
                    </tr>
                </thead>
                <tbody id="oa-users-tbody">
                    <?php echo $this->build_user_rows_html( $data['items'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </tbody>
            </table>
        </div>

        <div id="oa-users-pagination">
            <?php
            echo $this->build_pagination_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                $data['paged'],
                $data['pages'],
                $data['total'],
                $data['per_page'],
                $base_url,
                array(
                    'tab'            => 'users',
                    'oa_user_search' => $search,
                    'oa_user_status' => $status,
                ),
                'oa_users_paged',
                'users'
            );
            ?>
        </div>

        <script>
        (function() {
            var form = document.getElementById('oa-users-filter-form');
            var wrap = document.getElementById('oa-users-table-wrap');
            var tbody = document.getElementById('oa-users-tbody');
            var pager = document.getElementById('oa-users-pagination');
            if (!form || !tbody || !pager || typeof ajaxurl === 'undefined') return;

            var searchEl = document.getElementById('oa-u-search');
            var statusEl = document.getElementById('oa-u-status');
            var resetBtn = document.getElementById('oa-u-reset');
            var timer = null;
            var nonce = <?php echo wp_json_encode( $ajax_nonce ); ?>;

            function fetchUsers(page) {
                wrap.classList.add('is-loading');
                var fd = new FormData();
                fd.append('action', 'oneaccess_filter_users');
                fd.append('nonce', nonce);
                fd.append('oa_user_search', searchEl.value || '');
                fd.append('oa_user_status', statusEl.value || '');
                fd.append('oa_users_paged', String(page || 1));

                fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
                    .then(function(r) { return r.json(); })
                    .then(function(res) {
                        if (res && res.success && res.data) {
                            tbody.innerHTML = res.data.rows_html;
                            pager.innerHTML = res.data.pagination_html;
                        }
                    })
                    .finally(function() { wrap.classList.remove('is-loading'); });
            }

            form.addEventListener('submit', function(e) { e.preventDefault(); fetchUsers(1); });
            searchEl.addEventListener('input', function() {
                clearTimeout(timer);
                timer = setTimeout(function() { fetchUsers(1); }, 260);
            });
            statusEl.addEventListener('change', function() { fetchUsers(1); });
            resetBtn.addEventListener('click', function() {
                searchEl.value = '';
                statusEl.value = '';
                fetchUsers(1);
            });
            pager.addEventListener('click', function(e) {
                var btn = e.target.closest('[data-oa-page]');
                if (!btn) return;
                e.preventDefault();
                fetchUsers(parseInt(btn.getAttribute('data-oa-page'), 10) || 1);
            });
        })();
        </script>
        <?php
    }

    private function render_updates_tab( array $settings, $update_cache, $has_update ) {
        $upgrade_url = wp_nonce_url(
            self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( ONEACCESS_CONNECT_BASENAME ) ),
            'upgrade-plugin_' . ONEACCESS_CONNECT_BASENAME
        );
        ?>
        <div class="oa-header">
            <div>
                <h2>Plugin Updates</h2>
                <p>Signed self-hosted releases delivered directly from your central OneAccess platform.</p>
            </div>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="oneaccess_check_updates">
                <?php wp_nonce_field( 'oneaccess_check_updates_action', 'oneaccess_check_updates_nonce' ); ?>
                <button type="submit" class="oa-btn oa-btn-primary">Check for Updates</button>
            </form>
        </div>

        <div class="oa-card">
            <div class="oa-grid-2">
                <div>
                    <div class="oa-kv-label">Installed Version</div>
                    <div class="oa-kv-val"><code>v<?php echo esc_html( ONEACCESS_CONNECT_VERSION ); ?></code></div>
                </div>
                <div>
                    <div class="oa-kv-label">Latest Platform Release</div>
                    <div class="oa-kv-val">
                        <?php if ( is_array( $update_cache ) && ! empty( $update_cache['version'] ) ) : ?>
                            <code>v<?php echo esc_html( (string) $update_cache['version'] ); ?></code>
                            <?php if ( $has_update ) : ?>
                                <span class="oa-pill" style="background:#fef3c7;color:#92400e;margin-left:6px;">Update Available</span>
                            <?php else : ?>
                                <span class="oa-pill oa-pill-green" style="margin-left:6px;">Up to Date</span>
                            <?php endif; ?>
                        <?php else : ?>
                            <span style="color:#71717a;">Not checked yet</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="oa-kv-label">Last Checked (UTC)</div>
                    <div class="oa-kv-val"><?php echo esc_html( $settings['last_update_check_at'] ?: 'Never' ); ?></div>
                </div>
                <?php if ( is_array( $update_cache ) && ! empty( $update_cache['sha256'] ) ) : ?>
                    <div>
                        <div class="oa-kv-label">SHA-256 Digest</div>
                        <div class="oa-kv-val"><code><?php echo esc_html( (string) $update_cache['sha256'] ); ?></code></div>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ( is_array( $update_cache ) && ! empty( $update_cache['changelog'] ) ) : ?>
                <div style="margin-top:18px;padding-top:16px;border-top:1px solid #f4f4f5;">
                    <div class="oa-kv-label">Changelog</div>
                    <div style="font-size:13px;color:#3f3f46;white-space:pre-line;margin-top:4px;"><?php echo esc_html( (string) $update_cache['changelog'] ); ?></div>
                </div>
            <?php endif; ?>

            <?php if ( $has_update ) : ?>
                <div style="margin-top:18px;">
                    <a href="<?php echo esc_url( $upgrade_url ); ?>" class="oa-btn oa-btn-primary">
                        Install Update v<?php echo esc_html( (string) $update_cache['version'] ); ?> Now
                    </a>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * @param array<int, object> $items
     */
    private function build_log_rows_html( array $items ) {
        if ( empty( $items ) ) {
            return '<tr><td colspan="6" style="text-align:center;color:#71717a;padding:28px;">No activity logs match your filter.</td></tr>';
        }

        $html = '';
        foreach ( $items as $row ) {
            $pill = $row->status === 'success' ? 'oa-pill-green' : 'oa-pill-red';
            $html .= '<tr>';
            $html .= '<td style="white-space:nowrap;color:#71717a;">' . esc_html( $row->created_at ) . '</td>';
            $html .= '<td><code>' . esc_html( $row->event ) . '</code></td>';
            $html .= '<td><span class="oa-pill ' . $pill . '">' . esc_html( ucfirst( $row->status ) ) . '</span></td>';
            $html .= '<td>' . esc_html( $row->employee_email ?: '—' );
            if ( ! empty( $row->wp_role ) ) {
                $html .= '<div style="font-size:11px;color:#71717a;">' . esc_html( $row->wp_role ) . '</div>';
            }
            $html .= '</td>';
            $html .= '<td><code>' . esc_html( $row->ip_address ?: '—' ) . '</code></td>';
            $actor_label = ( $row->employee_email ?: 'System' ) . ( ! empty( $row->wp_role ) ? ' (' . $row->wp_role . ')' : '' );
            $html .= '<td><button type="button" data-oa-log-msg="' . esc_attr( (string) $row->message ) . '" data-oa-log-event="' . esc_attr( (string) $row->event ) . '" data-oa-log-time="' . esc_attr( (string) $row->created_at ) . '" data-oa-log-status="' . esc_attr( ucfirst( (string) $row->status ) ) . '" data-oa-log-ip="' . esc_attr( (string) ( $row->ip_address ?: '—' ) ) . '" data-oa-log-actor="' . esc_attr( $actor_label ) . '" style="all:unset;cursor:pointer;color:#18181b;text-decoration:underline dotted #a1a1aa;text-underline-offset:3px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;max-width:340px;" title="Click to read full message">' . esc_html( $row->message ) . '</button></td>';
            $html .= '</tr>';
        }

        return $html;
    }

    /**
     * @return array{items: array<int, WP_User>, total: int, pages: int, paged: int, per_page: int}
     */
    private function query_managed_users( $search, $status, $paged, $per_page ) {
        $all = get_users(
            array(
                'meta_key' => '_oneaccess_employee_id',
                'orderby'  => 'login',
                'order'    => 'ASC',
            )
        );

        $filtered = array();
        $q        = strtolower( trim( (string) $search ) );
        foreach ( $all as $u ) {
            $revoked = get_user_meta( $u->ID, '_oneaccess_revoked', true ) === '1';
            if ( $status === 'active' && $revoked ) {
                continue;
            }
            if ( $status === 'revoked' && ! $revoked ) {
                continue;
            }
            if ( $q !== '' ) {
                $hay = strtolower( $u->user_login . ' ' . $u->user_email . ' ' . $u->display_name );
                if ( strpos( $hay, $q ) === false ) {
                    continue;
                }
            }
            $filtered[] = $u;
        }

        $total  = count( $filtered );
        $pages  = max( 1, (int) ceil( $total / $per_page ) );
        $paged  = max( 1, min( $paged, $pages ) );
        $offset = ( $paged - 1 ) * $per_page;

        return array(
            'items'    => array_slice( $filtered, $offset, $per_page ),
            'total'    => $total,
            'pages'    => $pages,
            'paged'    => $paged,
            'per_page' => $per_page,
        );
    }

    /**
     * @param array<int, WP_User> $users
     */
    private function build_user_rows_html( array $users ) {
        if ( empty( $users ) ) {
            return '<tr><td colspan="7" style="text-align:center;color:#71717a;padding:28px;">No OneAccess managed users match your filter.</td></tr>';
        }

        $html = '';
        foreach ( $users as $u ) {
            $revoked  = get_user_meta( $u->ID, '_oneaccess_revoked', true ) === '1';
            $sessions = WP_Session_Tokens::get_instance( $u->ID )->get_all();
            $sess_cnt = is_array( $sessions ) ? count( $sessions ) : 0;

            $html .= '<tr>';
            $html .= '<td><strong>' . esc_html( $u->user_login ) . '</strong></td>';
            $html .= '<td>' . esc_html( $u->user_email ) . '</td>';
            $html .= '<td>#' . esc_html( get_user_meta( $u->ID, '_oneaccess_employee_id', true ) ) . '</td>';
            $html .= '<td><code>' . esc_html( implode( ', ', (array) $u->roles ) ?: 'None' ) . '</code></td>';
            $html .= '<td>' . (int) $sess_cnt . '</td>';
            $html .= '<td><span class="oa-pill ' . ( $revoked ? 'oa-pill-red' : 'oa-pill-green' ) . '">' . ( $revoked ? 'Revoked' : 'Active' ) . '</span></td>';
            $html .= '<td style="color:#71717a;">' . esc_html( get_user_meta( $u->ID, '_oneaccess_last_login', true ) ?: '—' ) . '</td>';
            $html .= '</tr>';
        }

        return $html;
    }

    /**
     * Build accessible numbered pagination bar with AJAX attributes + non-JS href fallback.
     */
    private function build_pagination_html( $paged, $pages, $total, $per_page, $base_url, array $query_args, $page_param, $kind ) {
        if ( $total <= 0 ) {
            return '';
        }

        $from = ( ( $paged - 1 ) * $per_page ) + 1;
        $to   = min( $total, $paged * $per_page );

        $html  = '<nav class="oa-pagination" aria-label="Pagination">';
        $html .= '<span>Showing <strong>' . (int) $from . '–' . (int) $to . '</strong> of <strong>' . (int) $total . '</strong></span>';

        if ( $pages > 1 ) {
            $html .= '<div class="oa-page-list">';

            // Prev
            if ( $paged > 1 ) {
                $prev_url = add_query_arg( array_merge( $query_args, array( $page_param => $paged - 1 ) ), $base_url );
                $html    .= '<a class="oa-page-btn" href="' . esc_url( $prev_url ) . '" data-oa-page="' . (int) ( $paged - 1 ) . '" data-oa-kind="' . esc_attr( $kind ) . '">&larr; Prev</a>';
            } else {
                $html .= '<span class="oa-page-btn is-disabled">&larr; Prev</span>';
            }

            // Compact numbered window
            $window = array_unique( array_filter( array( 1, $paged - 1, $paged, $paged + 1, $pages ), function ( $p ) use ( $pages ) {
                return $p >= 1 && $p <= $pages;
            } ) );
            sort( $window );

            $prev_num = 0;
            foreach ( $window as $num ) {
                if ( $prev_num > 0 && $num - $prev_num > 1 ) {
                    $html .= '<span class="oa-page-btn is-disabled">&hellip;</span>';
                }
                if ( $num === $paged ) {
                    $html .= '<span class="oa-page-btn is-active" aria-current="page">' . (int) $num . '</span>';
                } else {
                    $p_url = add_query_arg( array_merge( $query_args, array( $page_param => $num ) ), $base_url );
                    $html .= '<a class="oa-page-btn" href="' . esc_url( $p_url ) . '" data-oa-page="' . (int) $num . '" data-oa-kind="' . esc_attr( $kind ) . '">' . (int) $num . '</a>';
                }
                $prev_num = $num;
            }

            // Next
            if ( $paged < $pages ) {
                $next_url = add_query_arg( array_merge( $query_args, array( $page_param => $paged + 1 ) ), $base_url );
                $html    .= '<a class="oa-page-btn" href="' . esc_url( $next_url ) . '" data-oa-page="' . (int) ( $paged + 1 ) . '" data-oa-kind="' . esc_attr( $kind ) . '">Next &rarr;</a>';
            } else {
                $html .= '<span class="oa-page-btn is-disabled">Next &rarr;</span>';
            }

            $html .= '</div>';
        }

        $html .= '</nav>';
        return $html;
    }

    private function redirect_notice( $type, $message, $tab = 'connection' ) {
        $url = add_query_arg(
            array(
                'page'           => 'techvizo-oneaccess-connect',
                'tab'            => $tab,
                'oa_notice_type' => $type,
                'oa_notice_msg'  => rawurlencode( $message ),
            ),
            admin_url( 'options-general.php' )
        );
        wp_safe_redirect( $url );
        exit;
    }
}
