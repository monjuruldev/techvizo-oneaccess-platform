<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class OneAccess_Admin {

    public function register() {
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_filter( 'plugin_action_links_' . ONEACCESS_CONNECT_BASENAME, array( $this, 'plugin_action_links' ), 999 );
        add_filter( 'network_admin_plugin_action_links_' . ONEACCESS_CONNECT_BASENAME, array( $this, 'plugin_action_links' ), 999 );

        // Hard lock: prevent plugin deactivation & deletion in WordPress while connected to OneAccess
        add_action( 'load-plugins.php', array( $this, 'guard_plugin_deactivation_and_deletion' ), 1 );
        add_action( 'wp_ajax_delete-plugin', array( $this, 'guard_ajax_delete_plugin' ), 1 );

        // Admin form handlers
        add_action( 'admin_post_oneaccess_auto_connect', array( $this, 'handle_auto_connect' ) );
        add_action( 'admin_post_oneaccess_test_connection', array( $this, 'handle_test_connection' ) );
        add_action( 'admin_post_oneaccess_check_updates', array( $this, 'handle_check_updates' ) );
        add_action( 'admin_post_oneaccess_export_logs', array( $this, 'handle_export_logs' ) );
    }

    public static function is_locked_connected() {
        $settings = OneAccess_Storage::get_settings();
        return ! empty( $settings['connected'] ) && OneAccess_Storage::get_site_secret() !== '';
    }

    public function plugin_action_links( array $links ) {
        $settings_url = admin_url( 'options-general.php?page=techvizo-oneaccess-connect' );
        $activity_url = admin_url( 'options-general.php?page=techvizo-oneaccess-connect&tab=activity' );

        if ( self::is_locked_connected() ) {
            // While connected, remove Deactivate and Delete actions from the Plugins table
            unset( $links['deactivate'], $links['delete'] );
            $links['oneaccess_locked'] = '<span style="color:#0a7d32;font-weight:600;" title="Only an Administrator or Super Administrator in OneAccess can disconnect this site.">Locked by OneAccess</span>';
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
            OneAccess_Storage::log_event( 'security.deactivate_blocked', 'failure', 'Blocked WordPress plugin deactivation attempt while connected to OneAccess.' );
            wp_die(
                '<h1>Plugin Protected by Techvizo/RMB OneAccess</h1><p>This website is actively connected to <strong>Techvizo/RMB OneAccess</strong>. Only an <strong>Administrator or Super Administrator</strong> in the central OneAccess dashboard can disconnect this website before the plugin may be deactivated or deleted.</p><p><a href="' . esc_url( admin_url( 'plugins.php' ) ) . '" class="button">Back to Plugins</a></p>',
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
                        '<h1>Plugin Protected by Techvizo/RMB OneAccess</h1><p><strong>Techvizo/RMB Connect</strong> cannot be deactivated or deleted while connected. Disconnect this website from the central OneAccess dashboard first.</p><p><a href="' . esc_url( admin_url( 'plugins.php' ) ) . '" class="button">Back to Plugins</a></p>',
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
            OneAccess_Storage::log_event( 'security.delete_blocked', 'failure', 'Blocked AJAX plugin deletion attempt while connected to OneAccess.' );
            wp_send_json_error(
                array( 'errorMessage' => 'Techvizo/RMB Connect is locked while connected. Disconnect this site from OneAccess first.' ),
                403
            );
        }
    }

    public function add_menu() {
        add_options_page(
            'Techvizo/RMB Connect',
            'OneAccess Connect',
            'manage_options',
            'techvizo-oneaccess-connect',
            array( $this, 'render_page' )
        );
    }

    /**
     * One-Click Connect using ONLY the OneAccess API Key (embeds Platform URL + secret key).
     * Automatically registers this website on OneAccess, syncs plugins & themes, and locks the plugin.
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

        // Decode embedded platform URL and key from oa_api_... bundle
        if ( strpos( $api_key, 'oa_api_' ) === 0 ) {
            $decoded_json = OneAccess_Crypto::base64url_decode( substr( $api_key, 7 ) );
            $decoded      = is_string( $decoded_json ) ? json_decode( $decoded_json, true ) : null;
            if ( ! is_array( $decoded ) || empty( $decoded['url'] ) || empty( $decoded['key'] ) ) {
                $this->redirect_notice( 'error', 'Invalid OneAccess API Key format. Copy the complete API Key from OneAccess -> Integration Settings.', 'connection' );
            }
            $platform_url     = rtrim( esc_url_raw( (string) $decoded['url'] ), '/' );
            $registration_key = trim( (string) $decoded['key'] );
        }

        if ( $override_url !== '' ) {
            $platform_url = $override_url;
        }

        if ( $platform_url === '' ) {
            $this->redirect_notice( 'error', 'Invalid API Key: missing OneAccess server URL. Copy the full oa_api_... key from OneAccess -> Integration Settings.', 'connection' );
        }

        $require_https = stripos( $platform_url, 'https://' ) === 0;

        global $wp_version;
        $inventory = OneAccess_REST::collect_inventory( true );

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
            'is_https'          => is_ssl(),
            'installed_plugins' => $inventory['installed_plugins'],
            'installed_themes'  => $inventory['installed_themes'],
            'recent_logs'       => OneAccess_Storage::export_recent_logs( 50 ),
        );

        $response = wp_remote_post(
            $platform_url . '/api/v1/plugin/auto-connect',
            array(
                'timeout'   => 20,
                'sslverify' => $require_https,
                'headers'   => array(
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                ),
                'body'      => wp_json_encode( $payload ),
            )
        );

        if ( is_wp_error( $response ) ) {
            OneAccess_Storage::log_event( 'site.connect_failed', 'failure', 'Auto-connect failed: ' . $response->get_error_message() );
            $this->redirect_notice( 'error', 'Could not reach OneAccess platform (' . $platform_url . '): ' . $response->get_error_message(), 'connection' );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code !== 200 || empty( $body['site_secret'] ) || empty( $body['site_key'] ) ) {
            $msg = is_array( $body ) && ! empty( $body['message'] ) ? $body['message'] : 'Connection rejected (HTTP ' . $code . ').';
            OneAccess_Storage::log_event( 'site.connect_failed', 'failure', $msg );
            $this->redirect_notice( 'error', $msg, 'connection' );
        }

        $settings                      = OneAccess_Storage::get_settings();
        $settings['connected']         = true;
        $settings['platform_url']      = esc_url_raw( (string) ( $body['platform_url'] ?? $platform_url ) );
        $settings['platform_name']     = sanitize_text_field( (string) ( $body['platform_name'] ?? 'Techvizo/RMB OneAccess' ) );
        $settings['site_key']          = sanitize_text_field( (string) $body['site_key'] );
        $settings['confirm_endpoint']  = esc_url_raw( (string) ( $body['confirm_endpoint'] ?? '' ) );
        $settings['require_https']     = $require_https;
        $settings['connected_at']      = gmdate( 'c' );
        $settings['last_heartbeat_at'] = gmdate( 'c' );
        OneAccess_Storage::set_site_secret( $settings, (string) $body['site_secret'] );
        OneAccess_Storage::save_settings( $settings );

        OneAccess_Storage::log_event( 'site.auto_connected', 'success', 'Website automatically registered via API Key, synced inventory, and locked with OneAccess.' );
        $this->redirect_notice( 'success', 'Connected & Locked! This website and all installed plugins & themes are now synced with Techvizo/RMB OneAccess.', 'connection' );
    }

    public function handle_test_connection() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'oneaccess_test_conn_action', 'oneaccess_test_conn_nonce' );

        $result = OneAccess_Updater::send_heartbeat();
        $this->redirect_notice( $result['ok'] ? 'success' : 'error', $result['message'] . ' (Plugins, themes & activity logs synced)', 'connection' );
    }

    public function handle_check_updates() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'oneaccess_check_updates_action', 'oneaccess_check_updates_nonce' );

        $result = OneAccess_Updater::check_now( true );
        delete_site_transient( 'update_plugins' );
        wp_update_plugins();

        if ( is_wp_error( $result ) ) {
            $this->redirect_notice( 'error', $result->get_error_message(), 'updates' );
        }

        $msg = ! empty( $result['update_available'] )
            ? 'New release v' . $result['version'] . ' is available! Click "Install Update Now" below.'
            : 'You are running the latest release (v' . ONEACCESS_CONNECT_VERSION . ').';

        $this->redirect_notice( 'success', $msg, 'updates' );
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

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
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
        $has_update    = is_array( $update_cache ) && ! empty( $update_cache['update_available'] ) && version_compare( ONEACCESS_CONNECT_VERSION, (string) $update_cache['version'], '<' );
        $managed_count = count(
            get_users(
                array(
                    'meta_key' => '_oneaccess_employee_id',
                    'fields'   => 'ID',
                )
            )
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $notice_type = isset( $_GET['oa_notice_type'] ) ? sanitize_key( wp_unslash( $_GET['oa_notice_type'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $notice_msg  = isset( $_GET['oa_notice_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['oa_notice_msg'] ) ) : '';

        $base_url = admin_url( 'options-general.php?page=techvizo-oneaccess-connect' );
        global $wp_version;

        $tabs = array(
            'connection' => array(
                'label' => 'Connection',
                'desc'  => 'API key & diagnostics',
                'badge' => null,
                'icon'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
            ),
            'activity'   => array(
                'label' => 'Activity Logs',
                'desc'  => 'Live WP & SSO audit',
                'badge' => (string) (int) $stats['total'],
                'icon'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>',
            ),
            'users'      => array(
                'label' => 'Managed Users',
                'desc'  => 'Synced team accounts',
                'badge' => (string) (int) $managed_count,
                'icon'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
            ),
            'updates'    => array(
                'label' => 'Plugin Updates',
                'desc'  => 'Signed releases',
                'badge' => $has_update ? 'New' : null,
                'tone'  => $has_update ? 'amber' : '',
                'icon'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>',
            ),
        );
        ?>
        <style>
            #oa-connect-app {
                font-family: -apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", Roboto, sans-serif;
                max-width: 1180px;
                margin: 20px 20px 24px 0;
                color: #09090b;
            }
            #oa-connect-app * { box-sizing: border-box; }
            .oa-shell {
                display: grid;
                grid-template-columns: 248px minmax(0, 1fr);
                min-height: 620px;
                background: #ffffff;
                border: 1px solid #e4e4e7;
                border-radius: 16px;
                overflow: hidden;
                box-shadow: 0 1px 3px rgba(9, 9, 11, 0.04);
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
                width: 34px;
                height: 34px;
                border-radius: 10px;
                background: #09090b;
                color: #ffffff;
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            .oa-brand-title {
                font-size: 13.5px;
                font-weight: 600;
                color: #09090b;
                line-height: 1.2;
            }
            .oa-brand-sub {
                font-size: 11px;
                color: #71717a;
                margin-top: 2px;
            }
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
            .oa-side-tab[aria-current="page"] {
                background: #09090b;
                color: #ffffff;
                font-weight: 600;
            }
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
            .oa-side-tab[aria-current="page"] .oa-side-tab-badge {
                background: rgba(255,255,255,0.18);
                color: #ffffff;
            }
            .oa-side-tab-badge.is-amber { background: #fef3c7; color: #92400e; }
            .oa-side-footer {
                margin-top: 16px;
                padding: 12px 8px 0;
                border-top: 1px solid #e4e4e7;
                font-size: 11px;
                color: #71717a;
                line-height: 1.5;
            }
            .oa-content {
                padding: 28px 32px;
                background: #ffffff;
                min-width: 0;
            }
            .oa-header {
                display: flex;
                flex-wrap: wrap;
                justify-content: space-between;
                align-items: flex-start;
                gap: 12px;
                padding-bottom: 18px;
                border-bottom: 1px solid #f4f4f5;
                margin-bottom: 22px;
            }
            .oa-header h2 {
                margin: 0;
                font-size: 18px;
                font-weight: 600;
                letter-spacing: -0.015em;
                color: #09090b;
            }
            .oa-header p { margin: 4px 0 0; font-size: 13px; color: #71717a; }
            .oa-alert {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                padding: 12px 16px;
                border-radius: 12px;
                font-size: 13px;
                margin-bottom: 18px;
            }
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
            .oa-card-dark-accent {
                border: 1.5px solid #09090b;
                background: #fafafa;
            }
            .oa-card-title {
                margin: 0 0 4px;
                font-size: 15px;
                font-weight: 600;
                color: #09090b;
            }
            .oa-card-sub { margin: 0 0 16px; font-size: 13px; color: #71717a; }
            .oa-grid-2 {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 14px 24px;
            }
            .oa-kv-label {
                font-size: 11px;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #71717a;
                margin-bottom: 3px;
            }
            .oa-kv-val { font-size: 13px; color: #09090b; word-break: break-word; }
            .oa-kv-val code {
                background: #f4f4f5;
                padding: 2px 6px;
                border-radius: 6px;
                font-size: 12px;
                color: #18181b;
            }
            .oa-btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 6px;
                min-height: 38px;
                padding: 0 16px;
                border-radius: 10px;
                font-size: 13px;
                font-weight: 600;
                text-decoration: none;
                cursor: pointer;
                border: 1px solid transparent;
                transition: background 0.15s ease, border-color 0.15s ease;
            }
            .oa-btn-primary { background: #09090b; color: #ffffff; }
            .oa-btn-primary:hover { background: #27272a; color: #ffffff; }
            .oa-btn-secondary { background: #ffffff; color: #18181b; border-color: #d4d4d8; }
            .oa-btn-secondary:hover { background: #f4f4f5; color: #09090b; }
            .oa-input {
                width: 100%;
                min-height: 42px;
                padding: 8px 12px;
                border: 1px solid #d4d4d8;
                border-radius: 10px;
                background: #ffffff;
                font-size: 13px;
                color: #09090b;
            }
            .oa-input:focus { outline: 2px solid #09090b; outline-offset: 1px; border-color: #09090b; }
            .oa-kpi-grid {
                display: grid;
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 12px;
                margin-bottom: 18px;
            }
            .oa-kpi {
                border: 1px solid #e4e4e7;
                border-radius: 12px;
                padding: 14px 16px;
                background: #fafafa;
            }
            .oa-kpi-label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: #71717a; }
            .oa-kpi-val { font-size: 22px; font-weight: 600; margin-top: 4px; color: #09090b; font-variant-numeric: tabular-nums; }
            .oa-table-wrap {
                border: 1px solid #e4e4e7;
                border-radius: 12px;
                overflow-x: auto;
            }
            .oa-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 12.5px;
            }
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
            .oa-table td {
                padding: 11px 14px;
                border-bottom: 1px solid #f4f4f5;
                color: #27272a;
                vertical-align: top;
            }
            .oa-table tr:last-child td { border-bottom: 0; }
            .oa-pill {
                display: inline-flex;
                align-items: center;
                padding: 2px 8px;
                border-radius: 999px;
                font-size: 11px;
                font-weight: 600;
            }
            .oa-pill-green { background: #ecfdf5; color: #065f46; }
            .oa-pill-red { background: #fef2f2; color: #991b1b; }
            .oa-pill-gray { background: #f4f4f5; color: #3f3f46; }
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
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>
                        </div>
                        <div>
                            <div class="oa-brand-title">OneAccess Connect</div>
                            <div class="oa-brand-sub">Techvizo/RMB • v<?php echo esc_html( ONEACCESS_CONNECT_VERSION ); ?></div>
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
                    <?php if ( $notice_msg !== '' ) : ?>
                        <div class="oa-alert <?php echo $notice_type === 'error' ? 'oa-alert-error' : 'oa-alert-success'; ?>" role="status">
                            <span><?php echo esc_html( $notice_msg ); ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ( $has_update && $active_tab !== 'updates' ) : ?>
                        <div class="oa-alert oa-alert-warning" role="status">
                            <span>
                                <strong>Update Available:</strong> OneAccess Connect <strong>v<?php echo esc_html( (string) $update_cache['version'] ); ?></strong> is ready to install.
                            </span>
                            <a href="<?php echo esc_url( add_query_arg( 'tab', 'updates', $base_url ) ); ?>" class="oa-btn oa-btn-primary">View Update</a>
                        </div>
                    <?php endif; ?>

                    <?php
                    if ( $active_tab === 'activity' ) {
                        $this->render_activity_tab( $base_url, $stats );
                    } elseif ( $active_tab === 'users' ) {
                        $this->render_users_tab();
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

    private function render_connection_tab( array $settings, $has_secret, $is_connected, array $stats ) {
        global $wp_version;
        ?>
        <div class="oa-header">
            <div>
                <h2>Connection &amp; Diagnostics</h2>
                <p>Link this WordPress site to Techvizo/RMB OneAccess with a single encrypted API key.</p>
            </div>
            <?php if ( $has_secret ) : ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="oneaccess_test_connection">
                    <?php wp_nonce_field( 'oneaccess_test_conn_action', 'oneaccess_test_conn_nonce' ); ?>
                    <button type="submit" class="oa-btn oa-btn-primary">Sync Inventory &amp; Logs Now</button>
                </form>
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
                        style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;margin-bottom:10px;"
                    >

                    <details style="margin-bottom:16px;">
                        <summary style="cursor:pointer;color:#71717a;font-size:12px;">Optional: Override OneAccess Server URL (Local / Docker dev)</summary>
                        <div style="margin-top:8px;">
                            <input
                                name="platform_url_override"
                                type="url"
                                placeholder="e.g. https://login.wmihosting.com"
                                class="oa-input"
                                style="max-width:440px;"
                            >
                        </div>
                    </details>

                    <button type="submit" class="oa-btn oa-btn-primary">Connect Website</button>
                </form>
            </div>
        <?php else : ?>
            <div class="oa-alert oa-alert-success">
                <span>
                    <strong>Protected Connection Active:</strong> Managed by <strong><?php echo esc_html( $settings['platform_name'] ); ?></strong>. Plugin deactivation and removal are locked inside WordPress until an Administrator disconnects this site from OneAccess.
                </span>
            </div>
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
                    <div class="oa-kv-label">Activity Stream</div>
                    <div class="oa-kv-val">
                        <strong><?php echo (int) $stats['total']; ?></strong> logged • <strong><?php echo (int) $stats['logins_success']; ?></strong> logins • <strong><?php echo (int) $stats['failures']; ?></strong> blocked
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
        $paged         = isset( $_GET['oa_paged'] ) ? max( 1, absint( $_GET['oa_paged'] ) ) : 1;

        $events = OneAccess_Storage::distinct_events();
        $result = OneAccess_Storage::query_logs(
            array(
                'event'    => $filter_event,
                'status'   => $filter_status,
                'search'   => $filter_search,
                'per_page' => 25,
                'paged'    => $paged,
            )
        );
        ?>
        <div class="oa-header">
            <div>
                <h2>Activity Logs</h2>
                <p>All local WordPress &amp; OneAccess SSO events — synced automatically to your central OneAccess dashboard.</p>
            </div>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="oneaccess_export_logs">
                <input type="hidden" name="event" value="<?php echo esc_attr( $filter_event ); ?>">
                <input type="hidden" name="status" value="<?php echo esc_attr( $filter_status ); ?>">
                <input type="hidden" name="search" value="<?php echo esc_attr( $filter_search ); ?>">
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

        <form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:14px;">
            <input type="hidden" name="page" value="techvizo-oneaccess-connect">
            <input type="hidden" name="tab" value="activity">
            <input type="search" name="oa_search" value="<?php echo esc_attr( $filter_search ); ?>" placeholder="Search actor, IP, message..." class="oa-input" style="max-width:240px;min-height:36px;">
            <select name="oa_event" class="oa-input" style="max-width:200px;min-height:36px;">
                <option value="">All Events</option>
                <?php foreach ( $events as $ev ) : ?>
                    <option value="<?php echo esc_attr( $ev ); ?>" <?php selected( $filter_event, $ev ); ?>><?php echo esc_html( $ev ); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="oa_status" class="oa-input" style="max-width:140px;min-height:36px;">
                <option value="">All Statuses</option>
                <option value="success" <?php selected( $filter_status, 'success' ); ?>>Success</option>
                <option value="failure" <?php selected( $filter_status, 'failure' ); ?>>Failure</option>
            </select>
            <button type="submit" class="oa-btn oa-btn-primary" style="min-height:36px;">Filter</button>
            <?php if ( $filter_event !== '' || $filter_status !== '' || $filter_search !== '' ) : ?>
                <a href="<?php echo esc_url( add_query_arg( 'tab', 'activity', $base_url ) ); ?>" class="oa-btn oa-btn-secondary" style="min-height:36px;">Reset</a>
            <?php endif; ?>
        </form>

        <div class="oa-table-wrap">
            <table class="oa-table">
                <thead>
                    <tr>
                        <th>UTC Time</th>
                        <th>Event</th>
                        <th>Status</th>
                        <th>Actor</th>
                        <th>IP</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $result['items'] ) ) : ?>
                        <tr><td colspan="6" style="text-align:center;color:#71717a;padding:24px;">No activity logs match your filter.</td></tr>
                    <?php else : ?>
                        <?php foreach ( $result['items'] as $row ) : ?>
                            <tr>
                                <td style="white-space:nowrap;color:#71717a;"><?php echo esc_html( $row->created_at ); ?></td>
                                <td><code><?php echo esc_html( $row->event ); ?></code></td>
                                <td>
                                    <span class="oa-pill <?php echo $row->status === 'success' ? 'oa-pill-green' : 'oa-pill-red'; ?>">
                                        <?php echo esc_html( ucfirst( $row->status ) ); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php echo esc_html( $row->employee_email ?: '—' ); ?>
                                    <?php if ( ! empty( $row->wp_role ) ) : ?>
                                        <div style="font-size:11px;color:#71717a;"><?php echo esc_html( $row->wp_role ); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><code><?php echo esc_html( $row->ip_address ?: '—' ); ?></code></td>
                                <td><?php echo esc_html( $row->message ); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ( $result['pages'] > 1 ) : ?>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;font-size:12.5px;color:#71717a;">
                <span>Page <?php echo (int) $result['paged']; ?> of <?php echo (int) $result['pages']; ?> (<?php echo (int) $result['total']; ?> events)</span>
                <div style="display:flex;gap:8px;">
                    <?php if ( $result['paged'] > 1 ) : ?>
                        <a class="oa-btn oa-btn-secondary" style="min-height:34px;" href="<?php echo esc_url( add_query_arg( array( 'tab' => 'activity', 'oa_event' => $filter_event, 'oa_status' => $filter_status, 'oa_search' => $filter_search, 'oa_paged' => $result['paged'] - 1 ), $base_url ) ); ?>">&larr; Previous</a>
                    <?php endif; ?>
                    <?php if ( $result['paged'] < $result['pages'] ) : ?>
                        <a class="oa-btn oa-btn-secondary" style="min-height:34px;" href="<?php echo esc_url( add_query_arg( array( 'tab' => 'activity', 'oa_event' => $filter_event, 'oa_status' => $filter_status, 'oa_search' => $filter_search, 'oa_paged' => $result['paged'] + 1 ), $base_url ) ); ?>">Next &rarr;</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif;
    }

    private function render_users_tab() {
        $managed_users = get_users(
            array(
                'meta_key' => '_oneaccess_employee_id',
            )
        );
        ?>
        <div class="oa-header">
            <div>
                <h2>Managed Users (<?php echo count( $managed_users ); ?>)</h2>
                <p>Team accounts provisioned and role-synced via OneAccess. Native password login &amp; resets are disabled.</p>
            </div>
        </div>

        <div class="oa-table-wrap">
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
                <tbody>
                    <?php if ( empty( $managed_users ) ) : ?>
                        <tr><td colspan="7" style="text-align:center;color:#71717a;padding:24px;">No OneAccess managed users provisioned on this site yet.</td></tr>
                    <?php else : ?>
                        <?php foreach ( $managed_users as $u ) : ?>
                            <?php
                            $revoked  = get_user_meta( $u->ID, '_oneaccess_revoked', true ) === '1';
                            $sessions = WP_Session_Tokens::get_instance( $u->ID )->get_all();
                            $sess_cnt = is_array( $sessions ) ? count( $sessions ) : 0;
                            ?>
                            <tr>
                                <td><strong><?php echo esc_html( $u->user_login ); ?></strong></td>
                                <td><?php echo esc_html( $u->user_email ); ?></td>
                                <td>#<?php echo esc_html( get_user_meta( $u->ID, '_oneaccess_employee_id', true ) ); ?></td>
                                <td><code><?php echo esc_html( implode( ', ', (array) $u->roles ) ?: 'None' ); ?></code></td>
                                <td><?php echo (int) $sess_cnt; ?></td>
                                <td>
                                    <span class="oa-pill <?php echo $revoked ? 'oa-pill-red' : 'oa-pill-green'; ?>">
                                        <?php echo $revoked ? 'Revoked' : 'Active'; ?>
                                    </span>
                                </td>
                                <td style="color:#71717a;"><?php echo esc_html( get_user_meta( $u->ID, '_oneaccess_last_login', true ) ?: '—' ); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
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
