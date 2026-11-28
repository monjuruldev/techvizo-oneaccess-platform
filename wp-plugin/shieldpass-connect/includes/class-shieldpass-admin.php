<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ShieldPass_Admin {

    public function register() {
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_action( 'in_admin_header', array( $this, 'suppress_external_admin_notices' ), 999 );
        add_filter( 'plugin_action_links_' . SHIELDPASS_CONNECT_BASENAME, array( $this, 'plugin_action_links' ), 999 );
        add_filter( 'network_admin_plugin_action_links_' . SHIELDPASS_CONNECT_BASENAME, array( $this, 'plugin_action_links' ), 999 );

        // Hard lock: prevent plugin deactivation & deletion in WordPress while connected to ShieldPass
        add_action( 'load-plugins.php', array( $this, 'guard_plugin_deactivation_and_deletion' ), 1 );
        add_action( 'wp_ajax_delete-plugin', array( $this, 'guard_ajax_delete_plugin' ), 1 );

        // Admin form handlers
        add_action( 'admin_post_shieldpass_auto_connect', array( $this, 'handle_auto_connect' ) );
        add_action( 'admin_post_shieldpass_test_connection', array( $this, 'handle_test_connection' ) );
        add_action( 'admin_post_shieldpass_disconnect_site', array( $this, 'handle_disconnect_site' ) );
        add_action( 'admin_post_shieldpass_check_updates', array( $this, 'handle_check_updates' ) );
        add_action( 'admin_post_shieldpass_export_logs', array( $this, 'handle_export_logs' ) );
        add_action( 'admin_post_shieldpass_dismiss_error', array( $this, 'handle_dismiss_error' ) );

        // AJAX live filtering, pagination, and inline disconnect handlers
        add_action( 'wp_ajax_shieldpass_filter_logs', array( $this, 'ajax_filter_logs' ) );
        add_action( 'wp_ajax_shieldpass_filter_users', array( $this, 'ajax_filter_users' ) );
        add_action( 'wp_ajax_shieldpass_disconnect_site', array( $this, 'ajax_disconnect_site' ) );
    }

    /**
     * Keep our plugin screen clean by hiding external WordPress/third-party notices above the shell;
     * all ShieldPass errors, warnings, and notices render neatly inside the plugin UI.
     */
    public function suppress_external_admin_notices() {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || $screen->id !== 'settings_page_shieldpass-connect' ) {
            return;
        }

        remove_all_actions( 'admin_notices' );
        remove_all_actions( 'all_admin_notices' );
        remove_all_actions( 'user_admin_notices' );
        remove_all_actions( 'network_admin_notices' );
    }

    public static function is_locked_connected() {
        $settings = ShieldPass_Storage::get_settings();
        return ! empty( $settings['connected'] ) && ShieldPass_Storage::get_site_secret() !== '';
    }

    public function plugin_action_links( array $links ) {
        $settings_url = admin_url( 'options-general.php?page=shieldpass-connect' );
        $activity_url = admin_url( 'options-general.php?page=shieldpass-connect&tab=activity' );

        if ( self::is_locked_connected() ) {
            unset( $links['deactivate'], $links['delete'] );
            $links['shieldpass_locked'] = '<span style="color:#059669;font-weight:600;" title="Only an authorized ShieldPass Administrator can disconnect this site.">Locked by ShieldPass</span>';
        }

        array_unshift(
            $links,
            '<a href="' . esc_url( $settings_url ) . '"><strong>Settings &amp; Connection</strong></a>',
            '<a href="' . esc_url( $activity_url ) . '">Activity Logs</a>'
        );

        return $links;
    }

    /**
     * Block direct URL or bulk deactivation / deletion of ShieldPass Connect while connected.
     */
    public function guard_plugin_deactivation_and_deletion() {
        ShieldPass_Updater::verify_live_unlock_if_needed( false );

        if ( ! self::is_locked_connected() ) {
            return;
        }

        $target = SHIELDPASS_CONNECT_BASENAME;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $action2 = isset( $_REQUEST['action2'] ) ? sanitize_key( wp_unslash( $_REQUEST['action2'] ) ) : '';

        // Single deactivate
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $single_plugin = isset( $_REQUEST['plugin'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['plugin'] ) ) : '';
        if ( $action === 'deactivate' && $single_plugin === $target ) {
            ShieldPass_Storage::log_event( 'security.deactivate_blocked', 'failure', 'Blocked WordPress plugin deactivation attempt while connected to ShieldPass.' );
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
                ShieldPass_Storage::log_event( 'security.bulk_action_blocked', 'failure', 'Blocked bulk ' . $action . ' attempt on connected ShieldPass plugin.' );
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
        if ( $plugin === SHIELDPASS_CONNECT_BASENAME ) {
            ShieldPass_Storage::log_event( 'security.delete_blocked', 'failure', 'Blocked AJAX plugin deletion attempt while connected to ShieldPass.' );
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
            'shieldpass-connect',
            array( $this, 'render_page' )
        );
    }

    /**
     * One-Click Connect using ONLY the ShieldPass API Key (embeds Platform URL + secret key).
     */
    public function handle_auto_connect() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'shieldpass_auto_connect_action', 'shieldpass_auto_connect_nonce' );

        if ( self::is_locked_connected() ) {
            $this->redirect_notice( 'error', 'This website is already connected and locked. Only an Admin or Super Admin in ShieldPass can disconnect it.', 'connection' );
        }

        $api_key      = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
        $override_url = isset( $_POST['platform_url_override'] ) ? rtrim( esc_url_raw( wp_unslash( $_POST['platform_url_override'] ) ), '/' ) : '';

        if ( $api_key === '' ) {
            $this->redirect_notice( 'error', 'Please paste your ShieldPass API Key.', 'connection' );
        }

        $platform_url     = '';
        $registration_key = $api_key;
        $pairing = strpos( $api_key, 'sp_pair_' ) === 0;

        if ( $pairing || strpos( $api_key, 'sp_api_' ) === 0 ) {
            $decoded_json = ShieldPass_Crypto::base64url_decode( substr( $api_key, $pairing ? 8 : 7 ) );
            $decoded      = is_string( $decoded_json ) ? json_decode( $decoded_json, true ) : null;
            if ( ! is_array( $decoded ) || empty( $decoded['url'] ) || empty( $decoded['key'] ) ) {
                $msg = 'Invalid ShieldPass API Key format. Copy the complete API Key from ShieldPass -> Integration Settings.';
                ShieldPass_Storage::set_last_error( $msg );
                $this->redirect_notice( 'error', $msg, 'connection' );
            }
            $platform_url     = rtrim( esc_url_raw( (string) $decoded['url'] ), '/' );
            $registration_key = trim( (string) $decoded['key'] );
        }

        if ( $override_url !== '' ) {
            $platform_url = $override_url;
        }

        if ( $platform_url === '' ) {
            $msg = 'Invalid API Key: missing ShieldPass server URL. Copy the full sp_api_... key from ShieldPass -> Integration Settings.';
            ShieldPass_Storage::set_last_error( $msg );
            $this->redirect_notice( 'error', $msg, 'connection' );
        }

        if ( stripos( $platform_url, 'https://' ) !== 0 ) {
            $this->redirect_notice( 'error', 'ShieldPass enrollment requires an HTTPS server URL.', 'connection' );
        }

        $connection_secret = bin2hex( random_bytes( 32 ) );

        global $wp_version;
        $inventory       = ShieldPass_REST::collect_inventory( true );
        $connecting_user = wp_get_current_user();
        $default_wp_user = ShieldPass_REST::default_wp_user( $connecting_user );

        $payload = array(
            'api_key'           => $api_key,
            'registration_key'  => $registration_key,
            'connection_secret' => $connection_secret,
            'site_name'         => get_bloginfo( 'name' ) ?: wp_parse_url( home_url(), PHP_URL_HOST ),
            'site_url'          => home_url(),
            'admin_path'        => '/wp-admin/',
            'platform_type'     => class_exists( 'WooCommerce' ) ? 'woocommerce' : 'wordpress',
            'wp_version'        => $wp_version,
            'wp_new_version'    => $inventory['wp_new_version'],
            'plugin_version'    => SHIELDPASS_CONNECT_VERSION,
            'php_version'       => PHP_VERSION,
            'is_https'          => ShieldPass_Crypto::is_https_request(),
            'wp_users'          => ShieldPass_REST::collect_wp_users(),
            'default_wp_user'   => $default_wp_user,
            'installed_plugins' => $inventory['installed_plugins'],
            'installed_themes'  => $inventory['installed_themes'],
            'recent_logs'       => ShieldPass_Storage::export_recent_logs( 50 ),
        );

        $endpoint = '/api/v1/plugin/auto-connect';
        if ( $pairing ) {
            if ( empty( $decoded['site'] ) ) {
                $this->redirect_notice( 'error', 'Invalid ShieldPass pairing code.', 'connection' );
            }
            $endpoint = '/api/v1/plugin/pair';
            unset( $payload['api_key'], $payload['registration_key'] );
            $payload['site_key'] = (string) $decoded['site'];
            $payload['pairing_token'] = $registration_key;
        }

        $response = wp_remote_post(
            $platform_url . $endpoint,
            array(
                'timeout'   => 20,
                'sslverify' => true,
                'redirection' => 0,
                'headers'   => array(
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                ),
                'body'      => wp_json_encode( $payload ),
            )
        );

        if ( is_wp_error( $response ) ) {
            $err = 'Could not reach ShieldPass platform (' . $platform_url . '): ' . $response->get_error_message();
            ShieldPass_Storage::set_last_error( $err );
            ShieldPass_Storage::log_event( 'site.connect_failed', 'failure', $err );
            $this->redirect_notice( 'error', $err, 'connection' );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code !== 200 || empty( $body['site_key'] ) ) {
            $msg = is_array( $body ) && ! empty( $body['message'] ) ? $body['message'] : 'Connection rejected (HTTP ' . $code . ').';
            ShieldPass_Storage::set_last_error( $msg );
            ShieldPass_Storage::log_event( 'site.connect_failed', 'failure', $msg );
            $this->redirect_notice( 'error', $msg, 'connection' );
        }

        $settings                             = ShieldPass_Storage::get_settings();
        $settings['connected']                = true;
        $settings['platform_url']             = esc_url_raw( (string) ( $body['platform_url'] ?? $platform_url ) );
        ShieldPass_Storage::apply_remote_branding( $settings, is_array( $body ) ? $body : array() );
        $settings['site_key']                 = sanitize_text_field( (string) $body['site_key'] );
        $settings['confirm_endpoint']         = esc_url_raw( (string) ( $body['confirm_endpoint'] ?? '' ) );
        $settings['default_wp_user_id']       = isset( $body['default_wp_user_id'] ) ? absint( $body['default_wp_user_id'] ) : ( $default_wp_user ? absint( $default_wp_user['id'] ) : 0 );
        $settings['default_wp_user_login']    = sanitize_text_field( (string) ( $body['default_wp_user_login'] ?? ( $default_wp_user['user_login'] ?? '' ) ) );
        $settings['default_wp_role']          = sanitize_key( (string) ( $body['default_wp_role'] ?? ( $default_wp_user['wp_role'] ?? 'administrator' ) ) );
        $settings['require_https']            = ShieldPass_Crypto::is_https_request() || stripos( home_url(), 'https://' ) === 0;
        $settings['connected_at']             = gmdate( 'c' );
        $settings['last_heartbeat_at']        = gmdate( 'c' );
        $settings['installed_plugin_version'] = SHIELDPASS_CONNECT_VERSION;
        $settings['last_error']               = '';
        $settings['last_error_at']            = '';
        ShieldPass_Storage::set_site_secret( $settings, (string) ( $body['site_secret'] ?? $connection_secret ) );
        ShieldPass_Storage::save_settings( $settings );

        if ( ! empty( $body['wp_security_policy'] ) && is_array( $body['wp_security_policy'] ) ) {
            ShieldPass_Storage::apply_security_policy( $body['wp_security_policy'] );
            ShieldPass_SSO::rotate_due_passwords( false );
        }

        ShieldPass_Storage::log_event( 'site.auto_connected', 'success', 'Website automatically registered via API Key, synced inventory, and locked with ShieldPass.' );
        $this->redirect_notice( 'success', 'Connected & Locked! This website, plugins, themes, and activity logs are now synced with ShieldPass.', 'connection' );
    }

    public function handle_test_connection() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'shieldpass_test_conn_action', 'shieldpass_test_conn_nonce' );

        $result = ShieldPass_Updater::send_heartbeat();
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
        check_admin_referer( 'shieldpass_disconnect_site_action', 'shieldpass_disconnect_site_nonce' );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $password = isset( $_POST['sp_disconnect_password'] )
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            ? wp_unslash( $_POST['sp_disconnect_password'] )
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            : ( isset( $_POST['sp_super_admin_password'] ) ? wp_unslash( $_POST['sp_super_admin_password'] ) : '' );

        $result = ShieldPass_Updater::request_remote_disconnect( $password );
        $this->redirect_notice( $result['ok'] ? 'success' : 'error', $result['message'], 'connection' );
    }

    /**
     * AJAX disconnect handler so password errors show cleanly inside the popup without reloading the page.
     */
    public function ajax_disconnect_site() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
        }
        check_ajax_referer( 'shieldpass_disconnect_site_action', 'nonce' );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $password = isset( $_POST['sp_disconnect_password'] ) ? (string) wp_unslash( $_POST['sp_disconnect_password'] ) : '';
        $result   = ShieldPass_Updater::request_remote_disconnect( $password );

        if ( ! empty( $result['ok'] ) ) {
            $redirect_url = add_query_arg(
                array(
                    'page'           => 'shieldpass-connect',
                    'tab'            => 'connection',
                    'sp_notice_type' => 'success',
                    'sp_notice_msg'  => rawurlencode( $result['message'] ),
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
        check_admin_referer( 'shieldpass_check_updates_action', 'shieldpass_check_updates_nonce' );

        delete_transient( ShieldPass_Updater::CACHE_KEY );
        ShieldPass_Updater::clear_wp_update_response();
        $result = ShieldPass_Updater::check_now( true );
        delete_site_transient( 'update_plugins' );
        wp_update_plugins();

        if ( is_wp_error( $result ) ) {
            $this->redirect_notice( 'error', $result->get_error_message(), 'updates' );
        }

        $is_newer = ! empty( $result['version'] ) && version_compare( SHIELDPASS_CONNECT_VERSION, (string) $result['version'], '<' );
        $msg      = $is_newer
            ? 'New release v' . $result['version'] . ' is available! Click "Install Update Now" below.'
            : 'You are running the latest release (v' . SHIELDPASS_CONNECT_VERSION . ').';

        $this->redirect_notice( 'success', $msg, 'updates' );
    }

    public function handle_dismiss_error() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'shieldpass_dismiss_error_action', 'shieldpass_dismiss_error_nonce' );

        ShieldPass_Storage::clear_last_error();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'connection';
        $this->redirect_notice( 'success', 'Cleared last error notice.', $tab );
    }

    public function handle_export_logs() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'shieldpass_export_logs_action', 'shieldpass_export_logs_nonce' );

        $query = ShieldPass_Storage::query_logs(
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
        header( 'Content-Disposition: attachment; filename="shieldpass-wp-activity-' . gmdate( 'Ymd-His' ) . '.csv"' );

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
        check_ajax_referer( 'shieldpass_ajax_filter', 'nonce' );

        $event    = isset( $_POST['sp_event'] ) ? sanitize_text_field( wp_unslash( $_POST['sp_event'] ) ) : '';
        $status   = isset( $_POST['sp_status'] ) ? sanitize_key( wp_unslash( $_POST['sp_status'] ) ) : '';
        $search   = isset( $_POST['sp_search'] ) ? sanitize_text_field( wp_unslash( $_POST['sp_search'] ) ) : '';
        $per_page = isset( $_POST['sp_per_page'] ) ? absint( $_POST['sp_per_page'] ) : 15;
        if ( ! in_array( $per_page, array( 15, 25, 50, 100 ), true ) ) {
            $per_page = 15;
        }
        $paged = isset( $_POST['sp_paged'] ) ? max( 1, absint( $_POST['sp_paged'] ) ) : 1;

        $result   = ShieldPass_Storage::query_logs(
            array(
                'event'    => $event,
                'status'   => $status,
                'search'   => $search,
                'per_page' => $per_page,
                'paged'    => $paged,
            )
        );
        $base_url = admin_url( 'options-general.php?page=shieldpass-connect' );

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
                        'sp_event'    => $event,
                        'sp_status'   => $status,
                        'sp_search'   => $search,
                        'sp_per_page' => $per_page,
                    ),
                    'sp_paged',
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
        check_ajax_referer( 'shieldpass_ajax_filter', 'nonce' );

        $search = isset( $_POST['sp_user_search'] ) ? sanitize_text_field( wp_unslash( $_POST['sp_user_search'] ) ) : '';
        $status = isset( $_POST['sp_user_status'] ) ? sanitize_key( wp_unslash( $_POST['sp_user_status'] ) ) : '';
        $paged  = isset( $_POST['sp_users_paged'] ) ? max( 1, absint( $_POST['sp_users_paged'] ) ) : 1;

        $data     = $this->query_managed_users( $search, $status, $paged, 15 );
        $base_url = admin_url( 'options-general.php?page=shieldpass-connect' );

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
                        'sp_user_search' => $search,
                        'sp_user_status' => $status,
                    ),
                    'sp_users_paged',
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
            ShieldPass_Updater::verify_live_unlock_if_needed( true );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'connection';
        $valid_tabs = array( 'connection', 'activity', 'users', 'updates' );
        if ( ! in_array( $active_tab, $valid_tabs, true ) ) {
            $active_tab = 'connection';
        }

        $settings      = ShieldPass_Storage::get_settings();
        $has_secret    = ShieldPass_Storage::get_site_secret() !== '';
        $is_connected  = self::is_locked_connected();
        $stats         = ShieldPass_Storage::log_stats();
        $update_cache  = get_transient( ShieldPass_Updater::CACHE_KEY );
        $has_update    = is_array( $update_cache )
            && ! empty( $update_cache['version'] )
            && version_compare( SHIELDPASS_CONNECT_VERSION, (string) $update_cache['version'], '<' );
        $managed_count = count(
            get_users(
                array(
                    'meta_key' => '_shieldpass_employee_id',
                    'fields'   => 'ID',
                )
            )
        );

        $base_url = admin_url( 'options-general.php?page=shieldpass-connect' );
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
            #sp-connect-app {
                font-family: -apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", Roboto, sans-serif;
                max-width: 1200px;
                margin: 20px 20px 28px 0;
                color: #09090b;
            }
            #sp-connect-app * { box-sizing: border-box; }
            .sp-shell {
                display: grid;
                grid-template-columns: 248px minmax(0, 1fr);
                min-height: 640px;
                background: #ffffff;
                border: 1px solid #e4e4e7;
                border-radius: 16px;
                overflow: hidden;
                box-shadow: 0 2px 8px rgba(9, 9, 11, 0.04);
            }
            .sp-sidebar {
                display: flex;
                flex-direction: column;
                background: #fafafa;
                border-inline-end: 1px solid #e4e4e7;
                padding: 20px 14px 16px;
            }
            .sp-brand {
                display: flex;
                align-items: center;
                gap: 10px;
                padding: 4px 8px 16px;
                border-bottom: 1px solid #e4e4e7;
                margin-bottom: 14px;
            }
            .sp-brand-mark {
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
            .sp-brand-title { font-size: 13.5px; font-weight: 600; color: #09090b; line-height: 1.2; }
            .sp-brand-sub { font-size: 11px; color: #71717a; margin-top: 2px; }
            .sp-status-pill {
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
            .sp-status-pill.is-connected { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
            .sp-status-pill.is-disconnected { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
            .sp-status-dot { width: 7px; height: 7px; border-radius: 999px; background: currentColor; }
            .sp-side-nav { display: flex; flex-direction: column; gap: 4px; flex: 1; }
            .sp-side-tab {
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
            .sp-side-tab:hover { background: #f4f4f5; color: #09090b; }
            .sp-side-tab:focus-visible { outline: 2px solid #0284c7; outline-offset: 2px; }
            .sp-side-tab[aria-current="page"] { background: #09090b; color: #ffffff; font-weight: 600; }
            .sp-side-tab[aria-current="page"]::before {
                content: "";
                position: absolute;
                inset-inline-start: 0;
                inset-block: 8px;
                inline-size: 3px;
                border-radius: 999px;
                background: #38bdf8;
            }
            .sp-side-tab-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
            .sp-side-tab-badge {
                font-size: 11px;
                font-weight: 600;
                padding: 1px 7px;
                border-radius: 999px;
                background: #e4e4e7;
                color: #3f3f46;
            }
            .sp-side-tab[aria-current="page"] .sp-side-tab-badge { background: rgba(255,255,255,0.18); color: #ffffff; }
            .sp-side-tab-badge.is-amber { background: #fef3c7; color: #92400e; }
            .sp-side-footer {
                margin-top: 16px;
                padding: 12px 8px 0;
                border-top: 1px solid #e4e4e7;
                font-size: 11px;
                color: #71717a;
                line-height: 1.5;
            }
            .sp-content { padding: 28px 32px; background: #ffffff; min-width: 0; }
            .sp-header {
                display: flex;
                flex-wrap: wrap;
                justify-content: space-between;
                align-items: flex-start;
                gap: 12px;
                padding-bottom: 18px;
                border-bottom: 1px solid #f4f4f5;
                margin-bottom: 20px;
            }
            .sp-header h2 { margin: 0; font-size: 18px; font-weight: 600; letter-spacing: -0.015em; color: #09090b; }
            .sp-header p { margin: 4px 0 0; font-size: 13px; color: #71717a; }
            .sp-alerts-stack { display: flex; flex-direction: column; gap: 10px; margin-bottom: 18px; }
            .sp-alert {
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
            .sp-alert-body { display: flex; align-items: flex-start; gap: 10px; flex: 1; min-width: 220px; }
            .sp-alert-actions { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
            .sp-alert-success { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
            .sp-alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
            .sp-alert-warning { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; }
            .sp-card {
                border: 1px solid #e4e4e7;
                border-radius: 14px;
                padding: 20px 22px;
                background: #ffffff;
                margin-bottom: 18px;
            }
            .sp-card-dark-accent { border: 1.5px solid #18181b; background: #fafafa; }
            .sp-card-title { margin: 0 0 4px; font-size: 15px; font-weight: 600; color: #09090b; }
            .sp-card-sub { margin: 0 0 16px; font-size: 13px; color: #71717a; }
            .sp-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 24px; }
            .sp-kv-label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: #71717a; margin-bottom: 3px; }
            .sp-kv-val { font-size: 13px; color: #09090b; word-break: break-word; }
            .sp-kv-val code { background: #f4f4f5; padding: 2px 6px; border-radius: 6px; font-size: 12px; color: #18181b; }

            /* Premium Non-Native Form Controls (override WP Admin native forms.css) */
            #sp-connect-app .sp-field-wrap { position: relative; display: flex; align-items: center; }
            #sp-connect-app .sp-field-icon {
                position: absolute;
                inset-inline-start: 12px;
                color: #a1a1aa;
                pointer-events: none;
                display: inline-flex;
            }
            #sp-connect-app input[type="text"].sp-input,
            #sp-connect-app input[type="search"].sp-input,
            #sp-connect-app input[type="url"].sp-input,
            #sp-connect-app select.sp-select {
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
            #sp-connect-app input.sp-input-has-icon { padding-inline-start: 36px !important; }
            #sp-connect-app input.sp-input::placeholder { color: #a1a1aa !important; }
            #sp-connect-app input.sp-input:hover,
            #sp-connect-app select.sp-select:hover { border-color: #a1a1aa !important; }
            #sp-connect-app input.sp-input:focus,
            #sp-connect-app select.sp-select:focus {
                outline: none !important;
                border-color: #09090b !important;
                box-shadow: 0 0 0 3px rgba(9, 9, 11, 0.08) !important;
            }
            #sp-connect-app select.sp-select {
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
                #sp-connect-app select.sp-select,
                #sp-connect-app select.sp-select::picker(select) {
                    appearance: base-select !important;
                }
                #sp-connect-app select.sp-select {
                    background-image: none !important;
                    padding-inline-end: 12px !important;
                    align-items: center;
                    justify-content: space-between;
                    gap: 6px;
                    white-space: nowrap !important;
                    overflow: hidden !important;
                    text-overflow: ellipsis !important;
                }
                #sp-connect-app select.sp-select::picker-icon {
                    color: #71717a;
                    margin-inline-start: auto;
                    flex-shrink: 0;
                    transition: transform 0.15s ease;
                }
                #sp-connect-app select.sp-select:open::picker-icon { transform: rotate(180deg); }
                #sp-connect-app select.sp-select::picker(select) {
                    border: 1px solid #e4e4e7;
                    border-radius: 12px;
                    padding: 4px;
                    background: #ffffff;
                    box-shadow: 0 12px 28px rgba(9, 9, 11, 0.12);
                    margin-block-start: 4px;
                }
                #sp-connect-app select.sp-select option {
                    white-space: nowrap !important;
                    overflow: hidden !important;
                    text-overflow: ellipsis !important;
                    padding: 6px 10px;
                    border-radius: 8px;
                    font-size: 12.5px;
                    line-height: 1.35;
                    color: #18181b;
                }
                #sp-connect-app select.sp-select option:hover { background: #f4f4f5; }
                #sp-connect-app select.sp-select option::checkmark { color: #0284c7; }
            }

            .sp-filter-bar {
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
            .sp-btn {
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
            .sp-btn-sm { min-height: 32px; padding: 0 11px; font-size: 12px; border-radius: 8px; }
            .sp-btn-primary { background: #09090b; color: #ffffff; }
            .sp-btn-primary:hover { background: #27272a; color: #ffffff; }
            .sp-btn-secondary { background: #ffffff; color: #18181b; border-color: #d4d4d8; }
            .sp-btn-secondary:hover { background: #f4f4f5; color: #09090b; }
            .sp-kpi-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-bottom: 16px; }
            .sp-kpi { border: 1px solid #e4e4e7; border-radius: 12px; padding: 14px 16px; background: #fafafa; }
            .sp-kpi-label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: #71717a; }
            .sp-kpi-val { font-size: 22px; font-weight: 600; margin-top: 4px; color: #09090b; font-variant-numeric: tabular-nums; }
            .sp-table-wrap { border: 1px solid #e4e4e7; border-radius: 12px; overflow-x: auto; transition: opacity 0.15s ease; }
            .sp-table-wrap.is-loading { opacity: 0.52; pointer-events: none; }
            .sp-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
            .sp-table th {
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
            .sp-table td { padding: 11px 14px; border-bottom: 1px solid #f4f4f5; color: #27272a; vertical-align: top; }
            .sp-table tr:last-child td { border-bottom: 0; }
            .sp-pill { display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; }
            .sp-pill-green { background: #ecfdf5; color: #065f46; }
            .sp-pill-red { background: #fef2f2; color: #991b1b; }
            .sp-pill-gray { background: #f4f4f5; color: #3f3f46; }
            .sp-pagination {
                display: flex;
                flex-wrap: wrap;
                justify-content: space-between;
                align-items: center;
                gap: 10px;
                margin-top: 14px;
                font-size: 12.5px;
                color: #71717a;
            }
            .sp-page-list { display: flex; flex-wrap: wrap; align-items: center; gap: 5px; }
            .sp-page-btn {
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
            .sp-page-btn:hover { background: #f4f4f5; color: #09090b; border-color: #d4d4d8; }
            .sp-page-btn.is-active { background: #09090b; color: #ffffff; border-color: #09090b; }
            .sp-page-btn.is-disabled { opacity: 0.45; pointer-events: none; background: #fafafa; }
            @media (forced-colors: active) {
                .sp-side-tab[aria-current="page"] { border: 2px solid Highlight; }
                .sp-side-tab[aria-current="page"]::before { background: Highlight; }
            }
            @media (max-width: 860px) {
                .sp-shell { grid-template-columns: 1fr; }
                .sp-sidebar { border-inline-end: 0; border-bottom: 1px solid #e4e4e7; }
                .sp-side-nav { flex-direction: row; overflow-x: auto; }
                .sp-side-tab { white-space: nowrap; }
                .sp-content { padding: 20px; }
                .sp-grid-2, .sp-kpi-grid { grid-template-columns: 1fr 1fr; }
            }
        </style>

        <div id="sp-connect-app" class="wrap">
            <div class="sp-shell">
                <!-- Left Minimalist Navigation Sidebar -->
                <aside class="sp-sidebar">
                    <?php
                    $sp_brand_name   = ! empty( $settings['platform_name'] ) ? (string) $settings['platform_name'] : 'ShieldPass';
                    $sp_tagline      = ! empty( $settings['brand_tagline'] ) ? (string) $settings['brand_tagline'] : '';
                    $sp_use_text     = ! empty( $settings['use_text_logo'] );
                    $sp_icon_url     = ! empty( $settings['platform_icon_url'] )
                        ? (string) $settings['platform_icon_url']
                        : ( SHIELDPASS_CONNECT_URL . 'assets/shieldpass-icon.svg' );
                    $sp_logo_url     = ! empty( $settings['platform_logo_url'] )
                        ? (string) $settings['platform_logo_url']
                        : ( SHIELDPASS_CONNECT_URL . 'assets/shieldpass-logo-light.svg' );
                    $sp_split        = ShieldPass_Storage::split_brand_wordmark( $sp_brand_name );
                    ?>
                    <div class="sp-brand" style="display:block;padding:18px 18px 14px;">
                        <?php if ( $sp_use_text ) : ?>
                            <div style="display:flex;align-items:center;gap:9px;min-width:0;">
                                <img src="<?php echo esc_url( $sp_icon_url ); ?>" alt="<?php echo esc_attr( $sp_brand_name ); ?>" style="width:32px;height:32px;border-radius:8px;object-fit:contain;display:block;flex-shrink:0;" />
                                <div style="min-width:0;line-height:1.15;">
                                    <div style="font-family:'Outfit',ui-sans-serif,system-ui,sans-serif;font-size:17px;font-weight:800;letter-spacing:-0.03em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                                        <span style="color:#09090b;"><?php echo esc_html( $sp_split['primary'] ); ?></span><?php if ( $sp_split['accent'] !== '' ) : ?><span style="color:#0284c7;"><?php echo esc_html( $sp_split['accent'] ); ?></span><?php endif; ?>
                                    </div>
                                    <?php if ( $sp_tagline !== '' ) : ?>
                                        <div style="margin-top:2px;font-size:10px;font-weight:500;color:#52525b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo esc_html( $sp_tagline ); ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php else : ?>
                            <img src="<?php echo esc_url( $sp_logo_url ); ?>" alt="<?php echo esc_attr( $sp_brand_name ); ?>" style="height:28px;width:auto;display:block;max-width:100%;object-fit:contain;" />
                        <?php endif; ?>
                        <div class="sp-brand-sub" style="margin-top:6px;"><?php echo esc_html( $sp_brand_name ); ?> Connect • v<?php echo esc_html( SHIELDPASS_CONNECT_VERSION ); ?></div>
                    </div>

                    <div class="sp-status-pill <?php echo $is_connected ? 'is-connected' : 'is-disconnected'; ?>">
                        <span class="sp-status-dot" aria-hidden="true"></span>
                        <span><?php echo $is_connected ? 'Connected &amp; Locked' : 'Not Connected'; ?></span>
                    </div>

                    <nav class="sp-side-nav" aria-label="ShieldPass Connect settings">
                        <?php foreach ( $tabs as $key => $tab ) : ?>
                            <?php $is_active = ( $active_tab === $key ); ?>
                            <a
                                href="<?php echo esc_url( add_query_arg( 'tab', $key, $base_url ) ); ?>"
                                class="sp-side-tab"
                                <?php echo $is_active ? 'aria-current="page"' : ''; ?>
                            >
                                <span class="sp-side-tab-left">
                                    <?php echo $tab['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <span><?php echo esc_html( $tab['label'] ); ?></span>
                                </span>
                                <?php if ( $tab['badge'] !== null ) : ?>
                                    <span class="sp-side-tab-badge <?php echo ! empty( $tab['tone'] ) ? 'is-' . esc_attr( $tab['tone'] ) : ''; ?>">
                                        <?php echo esc_html( $tab['badge'] ); ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>

                    <div class="sp-side-footer">
                        WP <?php echo esc_html( $wp_version ); ?> • PHP <?php echo esc_html( PHP_VERSION ); ?><br>
                        <?php echo is_ssl() ? 'HTTPS Active' : 'HTTP (Non-SSL)'; ?> • <?php echo class_exists( 'WooCommerce' ) ? 'WooCommerce' : 'WordPress'; ?>
                    </div>
                </aside>

                <!-- Right Content Pane -->
                <main class="sp-content">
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
        $notice_type = isset( $_GET['sp_notice_type'] ) ? sanitize_key( wp_unslash( $_GET['sp_notice_type'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $notice_msg  = isset( $_GET['sp_notice_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['sp_notice_msg'] ) ) : '';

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
            $dismiss_form .= '<input type="hidden" name="action" value="shieldpass_dismiss_error">';
            $dismiss_form .= '<input type="hidden" name="tab" value="' . esc_attr( $active_tab ) . '">';
            $dismiss_form .= wp_nonce_field( 'shieldpass_dismiss_error_action', 'shieldpass_dismiss_error_nonce', true, false );
            $dismiss_form .= '<button type="submit" class="sp-btn sp-btn-secondary sp-btn-sm">Dismiss</button></form>';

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
                'message' => 'This WordPress site is not yet connected to ShieldPass. Paste your ShieldPass API Key in the Connection tab.',
                'actions' => '<a href="' . esc_url( add_query_arg( 'tab', 'connection', $base_url ) ) . '" class="sp-btn sp-btn-primary sp-btn-sm">Connect Now</a>',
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
            $unsynced = ShieldPass_Storage::unsynced_count();
            if ( $unsynced > 0 ) {
                $sync_btn  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0;">';
                $sync_btn .= '<input type="hidden" name="action" value="shieldpass_test_connection">';
                $sync_btn .= wp_nonce_field( 'shieldpass_test_conn_action', 'shieldpass_test_conn_nonce', true, false );
                $sync_btn .= '<button type="submit" class="sp-btn sp-btn-secondary sp-btn-sm">Sync Now</button></form>';

                $alerts[] = array(
                    'type'    => 'warning',
                    'title'   => 'Pending Log Sync:',
                    'message' => $unsynced . ' local WordPress activity log(s) have not been synced to the central ShieldPass platform yet.',
                    'actions' => $sync_btn,
                );
            }
        }

        $recent_failures = ShieldPass_Storage::recent_failure_count( 24 );
        if ( $recent_failures > 0 && $active_tab !== 'activity' ) {
            $alerts[] = array(
                'type'    => 'warning',
                'title'   => 'Security / Activity Warning:',
                'message' => $recent_failures . ' failed or blocked event(s) recorded on this site in the last 24 hours.',
                'actions' => '<a href="' . esc_url( add_query_arg( array( 'tab' => 'activity', 'sp_status' => 'failure' ), $base_url ) ) . '" class="sp-btn sp-btn-secondary sp-btn-sm">Inspect Failures</a>',
            );
        }

        if ( $has_update && $active_tab !== 'updates' ) {
            $alerts[] = array(
                'type'    => 'warning',
                'title'   => 'Plugin Update Available:',
                'message' => 'ShieldPass Connect v' . (string) $update_cache['version'] . ' is published on your ShieldPass platform (running v' . SHIELDPASS_CONNECT_VERSION . ').',
                'actions' => '<a href="' . esc_url( add_query_arg( 'tab', 'updates', $base_url ) ) . '" class="sp-btn sp-btn-primary sp-btn-sm">View Update</a>',
            );
        }

        if ( empty( $alerts ) ) {
            return;
        }

        echo '<div class="sp-alerts-stack" role="region" aria-label="Plugin alerts and notices">';
        foreach ( $alerts as $a ) {
            $cls = $a['type'] === 'error' ? 'sp-alert-error' : ( $a['type'] === 'warning' ? 'sp-alert-warning' : 'sp-alert-success' );
            echo '<div class="sp-alert ' . esc_attr( $cls ) . '" role="' . ( $a['type'] === 'error' ? 'alert' : 'status' ) . '">';
            echo '<div class="sp-alert-body"><div><strong>' . esc_html( $a['title'] ) . '</strong> ' . esc_html( $a['message'] ) . '</div></div>';
            if ( ! empty( $a['actions'] ) ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo '<div class="sp-alert-actions">' . $a['actions'] . '</div>';
            }
            echo '</div>';
        }
        echo '</div>';
    }

    private function render_connection_tab( array $settings, $has_secret, $is_connected, array $stats ) {
        global $wp_version;
        ?>
        <div class="sp-header">
            <div>
                <h2>Connection &amp; Diagnostics</h2>
                <p>Link this WordPress site to ShieldPass with a single encrypted API key.</p>
            </div>
            <?php if ( $has_secret ) : ?>
                <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
                        <input type="hidden" name="action" value="shieldpass_test_connection">
                        <?php wp_nonce_field( 'shieldpass_test_conn_action', 'shieldpass_test_conn_nonce' ); ?>
                        <button type="submit" class="sp-btn sp-btn-primary">Sync Inventory, Logs &amp; Check Lock Status</button>
                    </form>
                    <?php if ( $is_connected ) : ?>
                        <button
                            type="button"
                            id="sp-open-disconnect-btn"
                            class="sp-btn sp-btn-secondary"
                            style="border-color:#fca5a5;color:#991b1b;background:#fef2f2;"
                        >
                            Disconnect Website
                        </button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ( ! $is_connected ) : ?>
            <div class="sp-card sp-card-dark-accent">
                <h3 class="sp-card-title">Connect This Website</h3>
                <p class="sp-card-sub">
                    Paste a <strong>ShieldPass API Key</strong> or the registered website’s <strong>one-time pairing code</strong> and click <strong>Connect Website</strong>. Your site, installed plugins, themes, and activity logs will sync automatically.
                </p>

                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="shieldpass_auto_connect">
                    <?php wp_nonce_field( 'shieldpass_auto_connect_action', 'shieldpass_auto_connect_nonce' ); ?>

                    <label for="sp_api_key" style="display:block;font-size:12.5px;font-weight:600;margin-bottom:6px;color:#18181b;">
                        ShieldPass API Key or Pairing Code <span style="color:#dc2626;">*</span>
                    </label>
                    <input
                        id="sp_api_key"
                        name="api_key"
                        type="text"
                        required
                        autocomplete="off"
                        spellcheck="false"
                        placeholder="sp_api_..."
                        class="sp-input"
                        style="width:100%;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;margin-bottom:10px;"
                    >

                    <details style="margin-bottom:16px;">
                        <summary style="cursor:pointer;color:#71717a;font-size:12px;">Optional: Override ShieldPass Server URL (Local / Docker dev)</summary>
                        <div style="margin-top:8px;">
                            <input
                                name="platform_url_override"
                                type="url"
                                placeholder="e.g. https://login.wmihosting.com"
                                class="sp-input"
                                style="width:100%;max-width:440px;"
                            >
                        </div>
                    </details>

                    <button type="submit" class="sp-btn sp-btn-primary">Connect Website</button>
                </form>
            </div>
        <?php else : ?>
            <div class="sp-alert sp-alert-success" style="margin-bottom:18px;">
                <span>
                    <strong>Protected Connection Active:</strong> Managed by <strong><?php echo esc_html( $settings['platform_name'] ); ?></strong>. Plugin deactivation and removal remain locked until authorized with your <strong>WordPress Admin password</strong> or an authorized <strong>ShieldPass password</strong>.
                </span>
            </div>

            <dialog id="sp-disconnect-modal" style="border:1px solid #e4e4e7;border-radius:16px;padding:0;max-width:420px;width:calc(100% - 32px);box-shadow:0 20px 50px rgba(9,9,11,0.18);">
                <form id="sp-disconnect-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
                    <input type="hidden" name="action" value="shieldpass_disconnect_site">
                    <?php wp_nonce_field( 'shieldpass_disconnect_site_action', 'shieldpass_disconnect_site_nonce' ); ?>
                    <div style="padding:18px 20px;border-bottom:1px solid #f4f4f5;display:flex;align-items:center;justify-content:space-between;gap:12px;">
                        <div>
                            <h3 style="margin:0;font-size:15px;font-weight:700;color:#09090b;">Disconnect Website?</h3>
                            <div style="font-size:12px;color:#71717a;margin-top:2px;">WP Admin or ShieldPass password required</div>
                        </div>
                        <button type="button" id="sp-disc-close" class="sp-btn sp-btn-secondary sp-btn-sm">Cancel</button>
                    </div>
                    <div style="padding:18px 20px;display:flex;flex-direction:column;gap:12px;">
                        <p style="margin:0;font-size:12.5px;color:#3f3f46;line-height:1.5;">
                            Enter your <strong>WordPress Admin password</strong> OR the <strong>ShieldPass password</strong> of a Super Admin, Admin, or employee assigned to this website/project.
                        </p>
                        <div id="sp-disc-error" role="alert" style="display:none;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:10px;padding:10px 12px;font-size:12.5px;line-height:1.45;"></div>
                        <div>
                            <label for="sp_disc_pass" style="display:block;font-size:12px;font-weight:600;color:#18181b;margin-bottom:5px;">
                                Password <span style="color:#dc2626;">*</span>
                            </label>
                            <input
                                id="sp_disc_pass"
                                name="sp_disconnect_password"
                                type="password"
                                required
                                autocomplete="current-password"
                                placeholder="Enter WP Admin or ShieldPass password"
                                class="sp-input"
                                style="width:100%;"
                            >
                        </div>
                        <div style="display:flex;justify-content:flex-end;gap:8px;padding-top:6px;border-top:1px solid #f4f4f5;">
                            <button type="button" id="sp-disc-cancel" class="sp-btn sp-btn-secondary">Cancel</button>
                            <button type="submit" id="sp-disc-submit" class="sp-btn" style="background:#dc2626;color:#ffffff;">Authorize &amp; Disconnect</button>
                        </div>
                    </div>
                </form>
            </dialog>
            <script>
            (function() {
                var openBtn = document.getElementById('sp-open-disconnect-btn');
                var dialog = document.getElementById('sp-disconnect-modal');
                var form = document.getElementById('sp-disconnect-form');
                var closeBtn = document.getElementById('sp-disc-close');
                var cancelBtn = document.getElementById('sp-disc-cancel');
                var passInput = document.getElementById('sp_disc_pass');
                var errBox = document.getElementById('sp-disc-error');
                var submitBtn = document.getElementById('sp-disc-submit');
                var ajaxNonce = <?php echo wp_json_encode( wp_create_nonce( 'shieldpass_disconnect_site_action' ) ); ?>;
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
                            showError('Please enter your WordPress Admin or ShieldPass password.');
                            if (passInput) passInput.focus();
                            return;
                        }
                        if (submitBtn) {
                            submitBtn.disabled = true;
                            submitBtn.textContent = 'Authorizing...';
                        }
                        var fd = new FormData();
                        fd.append('action', 'shieldpass_disconnect_site');
                        fd.append('nonce', ajaxNonce);
                        fd.append('sp_disconnect_password', pwd);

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

        <div class="sp-card">
            <h3 class="sp-card-title">Connection Telemetry</h3>
            <p class="sp-card-sub">Live transport, encryption, and endpoint configuration for this WordPress installation.</p>

            <div class="sp-grid-2">
                <div>
                    <div class="sp-kv-label">Status</div>
                    <div class="sp-kv-val">
                        <?php echo $is_connected ? '<span class="sp-pill sp-pill-green">Connected &amp; Locked</span>' : '<span class="sp-pill sp-pill-red">Disconnected</span>'; ?>
                    </div>
                </div>
                <div>
                    <div class="sp-kv-label">Central Platform</div>
                    <div class="sp-kv-val"><code><?php echo esc_html( $settings['platform_url'] ?: 'Not configured' ); ?></code></div>
                </div>
                <div>
                    <div class="sp-kv-label">Site Key</div>
                    <div class="sp-kv-val"><code><?php echo esc_html( $settings['site_key'] ?: 'Not assigned' ); ?></code></div>
                </div>
                <div>
                    <div class="sp-kv-label">Secret Storage</div>
                    <div class="sp-kv-val">
                        <?php echo $has_secret ? '<span class="sp-pill sp-pill-green">AES-256-GCM Encrypted</span>' : '<span class="sp-pill sp-pill-gray">Not configured</span>'; ?>
                    </div>
                </div>
                <div>
                    <div class="sp-kv-label">Connected At (UTC)</div>
                    <div class="sp-kv-val"><?php echo esc_html( $settings['connected_at'] ?: '—' ); ?></div>
                </div>
                <div>
                    <div class="sp-kv-label">Last Heartbeat (UTC)</div>
                    <div class="sp-kv-val">
                        <?php echo esc_html( $settings['last_heartbeat_at'] ?: '—' ); ?>
                        <?php if ( ! empty( $settings['last_heartbeat_latency_ms'] ) ) : ?>
                            <strong>(<?php echo (int) $settings['last_heartbeat_latency_ms']; ?>ms)</strong>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="sp-kv-label">SSO Callback Endpoint</div>
                    <div class="sp-kv-val"><code><?php echo esc_html( home_url( '/?shieldpass_sso=callback' ) ); ?></code></div>
                </div>
                <div>
                    <div class="sp-kv-label">Signed REST Namespace</div>
                    <div class="sp-kv-val"><code><?php echo esc_html( rest_url( 'shieldpass/v1/' ) ); ?></code></div>
                </div>
                <div>
                    <div class="sp-kv-label">Environment</div>
                    <div class="sp-kv-val">WP <?php echo esc_html( $wp_version ); ?> • PHP <?php echo esc_html( PHP_VERSION ); ?> • Plugin v<?php echo esc_html( SHIELDPASS_CONNECT_VERSION ); ?></div>
                </div>
                <div>
                    <div class="sp-kv-label">Default SSO Login User</div>
                    <div class="sp-kv-val">
                        <?php if ( ! empty( $settings['default_wp_user_login'] ) ) : ?>
                            <code><?php echo esc_html( $settings['default_wp_user_login'] ); ?></code>
                            <?php if ( ! empty( $settings['default_wp_role'] ) ) : ?>
                                <span class="sp-pill sp-pill-blue" style="margin-left:6px;"><?php echo esc_html( $settings['default_wp_role'] ); ?></span>
                            <?php endif; ?>
                        <?php else : ?>
                            —
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="sp-kv-label">Activity Stream</div>
                    <div class="sp-kv-val">
                        <strong><?php echo (int) $stats['total']; ?></strong> logged • <strong><?php echo (int) $stats['logins_success']; ?></strong> logins • <strong><?php echo (int) $stats['failures']; ?></strong> blocked
                    </div>
                </div>
            </div>
        </div>

        <?php
        $sec_policy = ShieldPass_Storage::get_security_policy();
        $last_rot   = ! empty( $sec_policy['last_password_rotation_at'] ) ? gmdate( 'Y-m-d H:i:s \U\T\C', (int) $sec_policy['last_password_rotation_at'] ) : 'Pending next cycle';
        ?>
        <div class="sp-card">
            <h3 class="sp-card-title">Synced WordPress Password Rotation &amp; Ephemeral Session Policy</h3>
            <p class="sp-card-sub">
                Managed centrally from ShieldPass (<?php echo $sec_policy['source'] === 'company' ? '<strong>Company Override</strong>' : '<strong>Global Settings</strong>'; ?>). Synced automatically on login, verify, and heartbeat.
            </p>
            <div class="sp-grid-2">
                <div>
                    <div class="sp-kv-label">Automatic Password Rotation</div>
                    <div class="sp-kv-val">
                        <?php if ( ! empty( $sec_policy['password_rotation_enabled'] ) ) : ?>
                            <span class="sp-pill sp-pill-green">Active — Every <?php echo (int) $sec_policy['password_rotation_interval_minutes']; ?> min</span>
                        <?php else : ?>
                            <span class="sp-pill sp-pill-gray">Off</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="sp-kv-label">Protected WP Roles</div>
                    <div class="sp-kv-val">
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
                    <div class="sp-kv-label">Ephemeral Session Destroyer</div>
                    <div class="sp-kv-val">
                        <?php if ( ! empty( $sec_policy['session_destroy_after_login'] ) ) : ?>
                            <span class="sp-pill sp-pill-green">Active — Destroy after <?php echo (int) $sec_policy['session_ttl_minutes']; ?> min &amp; on logout</span>
                        <?php else : ?>
                            <span class="sp-pill sp-pill-gray">Off (Standard WP Session)</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="sp-kv-label">Last Scheduled Password Rotation</div>
                    <div class="sp-kv-val"><?php echo esc_html( $last_rot ); ?></div>
                </div>
                <div>
                    <div class="sp-kv-label">Direct wp-login.php Block</div>
                    <div class="sp-kv-val">
                        <?php if ( ! empty( $sec_policy['block_wp_login_page'] ) ) : ?>
                            <?php
                            $block_title = ! empty( $sec_policy['block_wp_login_title'] )
                                ? $sec_policy['block_wp_login_title']
                                : 'Direct WordPress Login Disabled';
                            ?>
                            <span class="sp-pill sp-pill-green">Blocked — <?php echo esc_html( $block_title ); ?></span>
                        <?php else : ?>
                            <span class="sp-pill sp-pill-gray">Off (Standard wp-login.php allowed)</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="sp-kv-label">Portal Link on Blocked Screen</div>
                    <div class="sp-kv-val">
                        <?php
                        $block_link = ! empty( $sec_policy['block_wp_login_platform_url'] )
                            ? $sec_policy['block_wp_login_platform_url']
                            : ( ! empty( $settings['platform_url'] ) ? $settings['platform_url'] : '—' );
                        echo esc_html( $block_link );
                        ?>
                    </div>
                </div>
                <div>
                    <div class="sp-kv-label">WordPress User Creation &amp; Editing</div>
                    <div class="sp-kv-val">
                        <?php if ( ! empty( $sec_policy['block_wp_user_management'] ) ) : ?>
                            <span class="sp-pill sp-pill-green">Locked — WP users cannot be created or edited locally</span>
                        <?php else : ?>
                            <span class="sp-pill sp-pill-gray">Allowed (Standard WP user editing permitted)</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    private function render_activity_tab( $base_url, array $stats ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $filter_event  = isset( $_GET['sp_event'] ) ? sanitize_text_field( wp_unslash( $_GET['sp_event'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $filter_status = isset( $_GET['sp_status'] ) ? sanitize_key( wp_unslash( $_GET['sp_status'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $filter_search = isset( $_GET['sp_search'] ) ? sanitize_text_field( wp_unslash( $_GET['sp_search'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $per_page      = isset( $_GET['sp_per_page'] ) ? absint( $_GET['sp_per_page'] ) : 15;
        if ( ! in_array( $per_page, array( 15, 25, 50, 100 ), true ) ) {
            $per_page = 15;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $paged = isset( $_GET['sp_paged'] ) ? max( 1, absint( $_GET['sp_paged'] ) ) : 1;

        $events     = ShieldPass_Storage::distinct_events();
        $result     = ShieldPass_Storage::query_logs(
            array(
                'event'    => $filter_event,
                'status'   => $filter_status,
                'search'   => $filter_search,
                'per_page' => $per_page,
                'paged'    => $paged,
            )
        );
        $ajax_nonce = wp_create_nonce( 'shieldpass_ajax_filter' );
        ?>
        <div class="sp-header">
            <div>
                <h2>Activity Logs</h2>
                <p>Live AJAX-filtered audit trail of WordPress &amp; ShieldPass SSO events synced to your central platform.</p>
            </div>
            <form id="sp-export-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="shieldpass_export_logs">
                <input type="hidden" name="event" id="sp-exp-event" value="<?php echo esc_attr( $filter_event ); ?>">
                <input type="hidden" name="status" id="sp-exp-status" value="<?php echo esc_attr( $filter_status ); ?>">
                <input type="hidden" name="search" id="sp-exp-search" value="<?php echo esc_attr( $filter_search ); ?>">
                <?php wp_nonce_field( 'shieldpass_export_logs_action', 'shieldpass_export_logs_nonce' ); ?>
                <button type="submit" class="sp-btn sp-btn-secondary">Export CSV</button>
            </form>
        </div>

        <div class="sp-kpi-grid">
            <div class="sp-kpi">
                <div class="sp-kpi-label">Total Events</div>
                <div class="sp-kpi-val"><?php echo (int) $stats['total']; ?></div>
            </div>
            <div class="sp-kpi">
                <div class="sp-kpi-label">SSO Logins</div>
                <div class="sp-kpi-val" style="color:#065f46;"><?php echo (int) $stats['logins_success']; ?></div>
            </div>
            <div class="sp-kpi">
                <div class="sp-kpi-label">Blocked / Failed</div>
                <div class="sp-kpi-val" style="color:#991b1b;"><?php echo (int) $stats['failures']; ?></div>
            </div>
            <div class="sp-kpi">
                <div class="sp-kpi-label">Revocations</div>
                <div class="sp-kpi-val" style="color:#92400e;"><?php echo (int) $stats['revocations']; ?></div>
            </div>
        </div>

        <form id="sp-logs-filter-form" method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="sp-filter-bar">
            <input type="hidden" name="page" value="shieldpass-connect">
            <input type="hidden" name="tab" value="activity">

            <div class="sp-field-wrap" style="flex:1;min-width:210px;">
                <span class="sp-field-icon" aria-hidden="true">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </span>
                <input id="sp-f-search" type="search" name="sp_search" value="<?php echo esc_attr( $filter_search ); ?>" placeholder="Search actor, IP, message..." class="sp-input sp-input-has-icon" style="width:100%;">
            </div>

            <select id="sp-f-event" name="sp_event" aria-label="Filter by event" class="sp-select" style="min-width:170px;">
                <option value="">All Events</option>
                <?php foreach ( $events as $ev ) : ?>
                    <option value="<?php echo esc_attr( $ev ); ?>" <?php selected( $filter_event, $ev ); ?>><?php echo esc_html( $ev ); ?></option>
                <?php endforeach; ?>
            </select>

            <select id="sp-f-status" name="sp_status" aria-label="Filter by status" class="sp-select" style="min-width:130px;">
                <option value="">All Statuses</option>
                <option value="success" <?php selected( $filter_status, 'success' ); ?>>Success</option>
                <option value="failure" <?php selected( $filter_status, 'failure' ); ?>>Failure</option>
            </select>

            <select id="sp-f-per-page" name="sp_per_page" aria-label="Rows per page" class="sp-select" style="min-width:110px;">
                <?php foreach ( array( 15, 25, 50, 100 ) as $pp ) : ?>
                    <option value="<?php echo (int) $pp; ?>" <?php selected( $per_page, $pp ); ?>><?php echo (int) $pp; ?> / page</option>
                <?php endforeach; ?>
            </select>

            <button type="button" id="sp-f-reset" class="sp-btn sp-btn-secondary">Reset</button>
        </form>

        <div id="sp-logs-table-wrap" class="sp-table-wrap">
            <table class="sp-table">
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
                <tbody id="sp-logs-tbody">
                    <?php echo $this->build_log_rows_html( $result['items'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </tbody>
            </table>
        </div>

        <div id="sp-logs-pagination">
            <?php
            echo $this->build_pagination_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                $result['paged'],
                $result['pages'],
                $result['total'],
                $result['per_page'],
                $base_url,
                array(
                    'tab'         => 'activity',
                    'sp_event'    => $filter_event,
                    'sp_status'   => $filter_status,
                    'sp_search'   => $filter_search,
                    'sp_per_page' => $per_page,
                ),
                'sp_paged',
                'logs'
            );
            ?>
        </div>

        <dialog id="sp-log-modal" style="border:1px solid #e4e4e7;border-radius:16px;padding:0;max-width:520px;width:calc(100% - 32px);box-shadow:0 20px 50px rgba(9,9,11,0.18);">
            <div style="padding:18px 20px;border-bottom:1px solid #f4f4f5;display:flex;align-items:center;justify-content:space-between;gap:12px;">
                <div>
                    <h3 id="sp-m-event" style="margin:0;font-size:15px;font-weight:700;color:#09090b;">Activity Log Details</h3>
                    <div id="sp-m-time" style="font-size:12px;color:#71717a;margin-top:2px;"></div>
                </div>
                <button type="button" id="sp-m-close" class="sp-btn sp-btn-secondary sp-btn-sm">Close</button>
            </div>
            <div style="padding:18px 20px;font-size:12.5px;color:#27272a;">
                <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;background:#fafafa;border:1px solid #e4e4e7;border-radius:12px;padding:12px;margin-bottom:14px;">
                    <div><strong style="display:block;font-size:11px;color:#71717a;text-transform:uppercase;">Status</strong><span id="sp-m-status"></span></div>
                    <div><strong style="display:block;font-size:11px;color:#71717a;text-transform:uppercase;">IP Address</strong><code id="sp-m-ip"></code></div>
                    <div style="grid-column:span 2;"><strong style="display:block;font-size:11px;color:#71717a;text-transform:uppercase;">Actor</strong><span id="sp-m-actor"></span></div>
                </div>
                <div style="font-size:11px;font-weight:600;color:#71717a;text-transform:uppercase;margin-bottom:6px;">Full Message</div>
                <div id="sp-m-message" style="background:#ffffff;border:1px solid #e4e4e7;border-radius:12px;padding:12px;white-space:pre-wrap;word-break:break-word;line-height:1.55;"></div>
            </div>
        </dialog>

        <script>
        (function() {
            var dialog = document.getElementById('sp-log-modal');
            var closeBtn = document.getElementById('sp-m-close');
            var tbodyEl = document.getElementById('sp-logs-tbody');
            if (dialog && tbodyEl) {
                tbodyEl.addEventListener('click', function(e) {
                    var btn = e.target.closest('[data-sp-log-msg]');
                    if (!btn) return;
                    document.getElementById('sp-m-event').textContent = btn.getAttribute('data-sp-log-event') || 'Activity Log';
                    document.getElementById('sp-m-time').textContent = btn.getAttribute('data-sp-log-time') || '';
                    document.getElementById('sp-m-status').textContent = btn.getAttribute('data-sp-log-status') || '';
                    document.getElementById('sp-m-ip').textContent = btn.getAttribute('data-sp-log-ip') || '—';
                    document.getElementById('sp-m-actor').textContent = btn.getAttribute('data-sp-log-actor') || '—';
                    document.getElementById('sp-m-message').textContent = btn.getAttribute('data-sp-log-msg') || '';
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
            var form = document.getElementById('sp-logs-filter-form');
            var wrap = document.getElementById('sp-logs-table-wrap');
            var tbody = document.getElementById('sp-logs-tbody');
            var pager = document.getElementById('sp-logs-pagination');
            if (!form || !tbody || !pager || typeof ajaxurl === 'undefined') return;

            var searchEl = document.getElementById('sp-f-search');
            var eventEl = document.getElementById('sp-f-event');
            var statusEl = document.getElementById('sp-f-status');
            var perPageEl = document.getElementById('sp-f-per-page');
            var resetBtn = document.getElementById('sp-f-reset');
            var timer = null;
            var nonce = <?php echo wp_json_encode( $ajax_nonce ); ?>;

            function fetchLogs(page) {
                wrap.classList.add('is-loading');
                var fd = new FormData();
                fd.append('action', 'shieldpass_filter_logs');
                fd.append('nonce', nonce);
                fd.append('sp_search', searchEl.value || '');
                fd.append('sp_event', eventEl.value || '');
                fd.append('sp_status', statusEl.value || '');
                fd.append('sp_per_page', perPageEl.value || '15');
                fd.append('sp_paged', String(page || 1));

                document.getElementById('sp-exp-search').value = searchEl.value || '';
                document.getElementById('sp-exp-event').value = eventEl.value || '';
                document.getElementById('sp-exp-status').value = statusEl.value || '';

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
                var btn = e.target.closest('[data-sp-page]');
                if (!btn) return;
                e.preventDefault();
                fetchLogs(parseInt(btn.getAttribute('data-sp-page'), 10) || 1);
            });
        })();
        </script>
        <?php
    }

    private function render_users_tab( $base_url ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $search = isset( $_GET['sp_user_search'] ) ? sanitize_text_field( wp_unslash( $_GET['sp_user_search'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $status = isset( $_GET['sp_user_status'] ) ? sanitize_key( wp_unslash( $_GET['sp_user_status'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $paged  = isset( $_GET['sp_users_paged'] ) ? max( 1, absint( $_GET['sp_users_paged'] ) ) : 1;

        $data       = $this->query_managed_users( $search, $status, $paged, 15 );
        $ajax_nonce = wp_create_nonce( 'shieldpass_ajax_filter' );
        ?>
        <div class="sp-header">
            <div>
                <h2>Managed Users (<?php echo (int) $data['total']; ?>)</h2>
                <p>Team accounts provisioned and role-synced via ShieldPass. Native password login &amp; resets are disabled.</p>
            </div>
        </div>

        <form id="sp-users-filter-form" method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="sp-filter-bar">
            <input type="hidden" name="page" value="shieldpass-connect">
            <input type="hidden" name="tab" value="users">

            <div class="sp-field-wrap" style="flex:1;min-width:210px;">
                <span class="sp-field-icon" aria-hidden="true">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </span>
                <input id="sp-u-search" type="search" name="sp_user_search" value="<?php echo esc_attr( $search ); ?>" placeholder="Search username or email..." class="sp-input sp-input-has-icon" style="width:100%;">
            </div>

            <select id="sp-u-status" name="sp_user_status" aria-label="Filter user status" class="sp-select" style="min-width:140px;">
                <option value="">All Statuses</option>
                <option value="active" <?php selected( $status, 'active' ); ?>>Active</option>
                <option value="revoked" <?php selected( $status, 'revoked' ); ?>>Revoked</option>
            </select>

            <button type="button" id="sp-u-reset" class="sp-btn sp-btn-secondary">Reset</button>
        </form>

        <div id="sp-users-table-wrap" class="sp-table-wrap">
            <table class="sp-table">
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
                <tbody id="sp-users-tbody">
                    <?php echo $this->build_user_rows_html( $data['items'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </tbody>
            </table>
        </div>

        <div id="sp-users-pagination">
            <?php
            echo $this->build_pagination_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                $data['paged'],
                $data['pages'],
                $data['total'],
                $data['per_page'],
                $base_url,
                array(
                    'tab'            => 'users',
                    'sp_user_search' => $search,
                    'sp_user_status' => $status,
                ),
                'sp_users_paged',
                'users'
            );
            ?>
        </div>

        <script>
        (function() {
            var form = document.getElementById('sp-users-filter-form');
            var wrap = document.getElementById('sp-users-table-wrap');
            var tbody = document.getElementById('sp-users-tbody');
            var pager = document.getElementById('sp-users-pagination');
            if (!form || !tbody || !pager || typeof ajaxurl === 'undefined') return;

            var searchEl = document.getElementById('sp-u-search');
            var statusEl = document.getElementById('sp-u-status');
            var resetBtn = document.getElementById('sp-u-reset');
            var timer = null;
            var nonce = <?php echo wp_json_encode( $ajax_nonce ); ?>;

            function fetchUsers(page) {
                wrap.classList.add('is-loading');
                var fd = new FormData();
                fd.append('action', 'shieldpass_filter_users');
                fd.append('nonce', nonce);
                fd.append('sp_user_search', searchEl.value || '');
                fd.append('sp_user_status', statusEl.value || '');
                fd.append('sp_users_paged', String(page || 1));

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
                var btn = e.target.closest('[data-sp-page]');
                if (!btn) return;
                e.preventDefault();
                fetchUsers(parseInt(btn.getAttribute('data-sp-page'), 10) || 1);
            });
        })();
        </script>
        <?php
    }

    private function render_updates_tab( array $settings, $update_cache, $has_update ) {
        $upgrade_url = wp_nonce_url(
            self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( SHIELDPASS_CONNECT_BASENAME ) ),
            'upgrade-plugin_' . SHIELDPASS_CONNECT_BASENAME
        );
        ?>
        <div class="sp-header">
            <div>
                <h2>Plugin Updates</h2>
                <p>Signed self-hosted releases delivered directly from your central ShieldPass platform.</p>
            </div>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="shieldpass_check_updates">
                <?php wp_nonce_field( 'shieldpass_check_updates_action', 'shieldpass_check_updates_nonce' ); ?>
                <button type="submit" class="sp-btn sp-btn-primary">Check for Updates</button>
            </form>
        </div>

        <div class="sp-card">
            <div class="sp-grid-2">
                <div>
                    <div class="sp-kv-label">Installed Version</div>
                    <div class="sp-kv-val"><code>v<?php echo esc_html( SHIELDPASS_CONNECT_VERSION ); ?></code></div>
                </div>
                <div>
                    <div class="sp-kv-label">Latest Platform Release</div>
                    <div class="sp-kv-val">
                        <?php if ( is_array( $update_cache ) && ! empty( $update_cache['version'] ) ) : ?>
                            <code>v<?php echo esc_html( (string) $update_cache['version'] ); ?></code>
                            <?php if ( $has_update ) : ?>
                                <span class="sp-pill" style="background:#fef3c7;color:#92400e;margin-left:6px;">Update Available</span>
                            <?php else : ?>
                                <span class="sp-pill sp-pill-green" style="margin-left:6px;">Up to Date</span>
                            <?php endif; ?>
                        <?php else : ?>
                            <span style="color:#71717a;">Not checked yet</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div class="sp-kv-label">Last Checked (UTC)</div>
                    <div class="sp-kv-val"><?php echo esc_html( $settings['last_update_check_at'] ?: 'Never' ); ?></div>
                </div>
                <?php if ( is_array( $update_cache ) && ! empty( $update_cache['sha256'] ) ) : ?>
                    <div>
                        <div class="sp-kv-label">SHA-256 Digest</div>
                        <div class="sp-kv-val"><code><?php echo esc_html( (string) $update_cache['sha256'] ); ?></code></div>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ( is_array( $update_cache ) && ! empty( $update_cache['changelog'] ) ) : ?>
                <div style="margin-top:18px;padding-top:16px;border-top:1px solid #f4f4f5;">
                    <div class="sp-kv-label">Changelog</div>
                    <div style="font-size:13px;color:#3f3f46;white-space:pre-line;margin-top:4px;"><?php echo esc_html( (string) $update_cache['changelog'] ); ?></div>
                </div>
            <?php endif; ?>

            <?php if ( $has_update ) : ?>
                <div style="margin-top:18px;">
                    <a href="<?php echo esc_url( $upgrade_url ); ?>" class="sp-btn sp-btn-primary">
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
            $pill = $row->status === 'success' ? 'sp-pill-green' : 'sp-pill-red';
            $html .= '<tr>';
            $html .= '<td style="white-space:nowrap;color:#71717a;">' . esc_html( $row->created_at ) . '</td>';
            $html .= '<td><code>' . esc_html( $row->event ) . '</code></td>';
            $html .= '<td><span class="sp-pill ' . $pill . '">' . esc_html( ucfirst( $row->status ) ) . '</span></td>';
            $html .= '<td>' . esc_html( $row->employee_email ?: '—' );
            if ( ! empty( $row->wp_role ) ) {
                $html .= '<div style="font-size:11px;color:#71717a;">' . esc_html( $row->wp_role ) . '</div>';
            }
            $html .= '</td>';
            $html .= '<td><code>' . esc_html( $row->ip_address ?: '—' ) . '</code></td>';
            $actor_label = ( $row->employee_email ?: 'System' ) . ( ! empty( $row->wp_role ) ? ' (' . $row->wp_role . ')' : '' );
            $html .= '<td><button type="button" data-sp-log-msg="' . esc_attr( (string) $row->message ) . '" data-sp-log-event="' . esc_attr( (string) $row->event ) . '" data-sp-log-time="' . esc_attr( (string) $row->created_at ) . '" data-sp-log-status="' . esc_attr( ucfirst( (string) $row->status ) ) . '" data-sp-log-ip="' . esc_attr( (string) ( $row->ip_address ?: '—' ) ) . '" data-sp-log-actor="' . esc_attr( $actor_label ) . '" style="all:unset;cursor:pointer;color:#18181b;text-decoration:underline dotted #a1a1aa;text-underline-offset:3px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;max-width:340px;" title="Click to read full message">' . esc_html( $row->message ) . '</button></td>';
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
                'meta_key' => '_shieldpass_employee_id',
                'orderby'  => 'login',
                'order'    => 'ASC',
            )
        );

        $filtered = array();
        $q        = strtolower( trim( (string) $search ) );
        foreach ( $all as $u ) {
            $revoked = get_user_meta( $u->ID, '_shieldpass_revoked', true ) === '1';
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
            return '<tr><td colspan="7" style="text-align:center;color:#71717a;padding:28px;">No ShieldPass managed users match your filter.</td></tr>';
        }

        $html = '';
        foreach ( $users as $u ) {
            $revoked  = get_user_meta( $u->ID, '_shieldpass_revoked', true ) === '1';
            $sessions = WP_Session_Tokens::get_instance( $u->ID )->get_all();
            $sess_cnt = is_array( $sessions ) ? count( $sessions ) : 0;

            $html .= '<tr>';
            $html .= '<td><strong>' . esc_html( $u->user_login ) . '</strong></td>';
            $html .= '<td>' . esc_html( $u->user_email ) . '</td>';
            $html .= '<td>#' . esc_html( get_user_meta( $u->ID, '_shieldpass_employee_id', true ) ) . '</td>';
            $html .= '<td><code>' . esc_html( implode( ', ', (array) $u->roles ) ?: 'None' ) . '</code></td>';
            $html .= '<td>' . (int) $sess_cnt . '</td>';
            $html .= '<td><span class="sp-pill ' . ( $revoked ? 'sp-pill-red' : 'sp-pill-green' ) . '">' . ( $revoked ? 'Revoked' : 'Active' ) . '</span></td>';
            $html .= '<td style="color:#71717a;">' . esc_html( get_user_meta( $u->ID, '_shieldpass_last_login', true ) ?: '—' ) . '</td>';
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

        $html  = '<nav class="sp-pagination" aria-label="Pagination">';
        $html .= '<span>Showing <strong>' . (int) $from . '–' . (int) $to . '</strong> of <strong>' . (int) $total . '</strong></span>';

        if ( $pages > 1 ) {
            $html .= '<div class="sp-page-list">';

            // Prev
            if ( $paged > 1 ) {
                $prev_url = add_query_arg( array_merge( $query_args, array( $page_param => $paged - 1 ) ), $base_url );
                $html    .= '<a class="sp-page-btn" href="' . esc_url( $prev_url ) . '" data-sp-page="' . (int) ( $paged - 1 ) . '" data-sp-kind="' . esc_attr( $kind ) . '">&larr; Prev</a>';
            } else {
                $html .= '<span class="sp-page-btn is-disabled">&larr; Prev</span>';
            }

            // Compact numbered window
            $window = array_unique( array_filter( array( 1, $paged - 1, $paged, $paged + 1, $pages ), function ( $p ) use ( $pages ) {
                return $p >= 1 && $p <= $pages;
            } ) );
            sort( $window );

            $prev_num = 0;
            foreach ( $window as $num ) {
                if ( $prev_num > 0 && $num - $prev_num > 1 ) {
                    $html .= '<span class="sp-page-btn is-disabled">&hellip;</span>';
                }
                if ( $num === $paged ) {
                    $html .= '<span class="sp-page-btn is-active" aria-current="page">' . (int) $num . '</span>';
                } else {
                    $p_url = add_query_arg( array_merge( $query_args, array( $page_param => $num ) ), $base_url );
                    $html .= '<a class="sp-page-btn" href="' . esc_url( $p_url ) . '" data-sp-page="' . (int) $num . '" data-sp-kind="' . esc_attr( $kind ) . '">' . (int) $num . '</a>';
                }
                $prev_num = $num;
            }

            // Next
            if ( $paged < $pages ) {
                $next_url = add_query_arg( array_merge( $query_args, array( $page_param => $paged + 1 ) ), $base_url );
                $html    .= '<a class="sp-page-btn" href="' . esc_url( $next_url ) . '" data-sp-page="' . (int) ( $paged + 1 ) . '" data-sp-kind="' . esc_attr( $kind ) . '">Next &rarr;</a>';
            } else {
                $html .= '<span class="sp-page-btn is-disabled">Next &rarr;</span>';
            }

            $html .= '</div>';
        }

        $html .= '</nav>';
        return $html;
    }

    private function redirect_notice( $type, $message, $tab = 'connection' ) {
        $url = add_query_arg(
            array(
                'page'           => 'shieldpass-connect',
                'tab'            => $tab,
                'sp_notice_type' => $type,
                'sp_notice_msg'  => rawurlencode( $message ),
            ),
            admin_url( 'options-general.php' )
        );
        wp_safe_redirect( $url );
        exit;
    }
}
