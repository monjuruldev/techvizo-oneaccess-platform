<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ShieldPass_Storage {

    public static function tokens_table() {
        global $wpdb;
        return $wpdb->prefix . 'shieldpass_used_tokens';
    }

    public static function logs_table() {
        global $wpdb;
        return $wpdb->prefix . 'shieldpass_audit_logs';
    }

    public static function install_tables() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $tokens_table    = self::tokens_table();
        $logs_table      = self::logs_table();

        $sql_tokens = "CREATE TABLE {$tokens_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            jti VARCHAR(80) NOT NULL,
            expires_at INT(11) UNSIGNED NOT NULL,
            used_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_jti (jti),
            KEY idx_expires_at (expires_at)
        ) {$charset_collate};";

        $sql_logs = "CREATE TABLE {$logs_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            event VARCHAR(64) NOT NULL,
            status VARCHAR(20) NOT NULL,
            employee_id BIGINT(20) UNSIGNED NULL,
            employee_email VARCHAR(190) NULL,
            wp_user_id BIGINT(20) UNSIGNED NULL,
            wp_role VARCHAR(40) NULL,
            ip_address VARCHAR(45) NULL,
            message VARCHAR(500) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_created_at (created_at),
            KEY idx_event (event)
        ) {$charset_collate};";

        dbDelta( $sql_tokens );
        dbDelta( $sql_logs );
    }

    /**
     * Atomically record a token JTI or nonce to prevent replay attacks.
     * Returns true ONLY on the first consumption; returns false if already used.
     */
    public static function consume_jti( $jti, $expires_at ) {
        global $wpdb;

        $table = self::tokens_table();
        $now   = gmdate( 'Y-m-d H:i:s' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $inserted = $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO {$table} (jti, expires_at, used_at) VALUES (%s, %d, %s)",
                substr( (string) $jti, 0, 80 ),
                (int) $expires_at,
                $now
            )
        );

        return (int) $inserted === 1;
    }

    public static function cleanup_expired_tokens() {
        global $wpdb;
        $table  = self::tokens_table();
        $cutoff = time() - 300;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query(
            $wpdb->prepare( "DELETE FROM {$table} WHERE expires_at < %d", $cutoff )
        );
    }

    public static function log_event( $event, $status, $message, $context = array() ) {
        global $wpdb;
        $table = self::logs_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->insert(
            $table,
            array(
                'event'          => substr( sanitize_text_field( (string) $event ), 0, 64 ),
                'status'         => substr( sanitize_text_field( (string) $status ), 0, 20 ),
                'employee_id'    => isset( $context['employee_id'] ) ? absint( $context['employee_id'] ) : null,
                'employee_email' => isset( $context['employee_email'] ) ? sanitize_email( (string) $context['employee_email'] ) : null,
                'wp_user_id'     => isset( $context['wp_user_id'] ) ? absint( $context['wp_user_id'] ) : null,
                'wp_role'        => isset( $context['wp_role'] ) ? sanitize_key( (string) $context['wp_role'] ) : null,
                'ip_address'     => self::client_ip(),
                'message'        => substr( sanitize_text_field( (string) $message ), 0, 500 ),
                'created_at'     => gmdate( 'Y-m-d H:i:s' ),
            ),
            array( '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s', '%s' )
        );

        $insert_id = (int) $wpdb->insert_id;

        if ( $insert_id > 0 && class_exists( 'ShieldPass_Activity' ) ) {
            ShieldPass_Activity::mark_dirty( (string) $event );
        }

        return $insert_id;
    }

    public static function recent_logs( $limit = 50 ) {
        global $wpdb;
        $table = self::logs_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", absint( $limit ) )
        );
    }

    /**
     * Fetch unsynced local audit logs after a given ID formatted for central ShieldPax ingestion.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function unsynced_logs( $after_id = 0, $limit = 50, $through_id = PHP_INT_MAX ) {
        global $wpdb;
        $table = self::logs_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE id > %d AND id <= %d ORDER BY id ASC LIMIT %d",
                absint( $after_id ),
                absint( $through_id ),
                max( 1, min( 100, absint( $limit ) ) )
            )
        );

        return self::format_logs_for_sync( is_array( $rows ) ? $rows : array() );
    }

    /**
     * Fetch latest local audit logs formatted for central ShieldPax telemetry/heartbeat sync.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function export_recent_logs( $limit = 50 ) {
        $rows = self::recent_logs( max( 1, min( 100, absint( $limit ) ) ) );
        if ( ! is_array( $rows ) ) {
            return array();
        }

        return self::format_logs_for_sync( array_reverse( $rows ) );
    }

    /**
     * @param array<int, object> $rows
     * @return array<int, array<string, mixed>>
     */
    private static function format_logs_for_sync( array $rows ) {
        $out = array();
        foreach ( $rows as $row ) {
            $out[] = array(
                'id'             => (int) $row->id,
                'event'          => (string) $row->event,
                'status'         => (string) $row->status,
                'employee_id'    => $row->employee_id !== null && $row->employee_id !== '' ? (int) $row->employee_id : null,
                'employee_email' => $row->employee_email ? (string) $row->employee_email : null,
                'wp_user_id'     => $row->wp_user_id !== null && $row->wp_user_id !== '' ? (int) $row->wp_user_id : null,
                'wp_role'        => $row->wp_role ? (string) $row->wp_role : null,
                'ip_address'     => $row->ip_address ? (string) $row->ip_address : null,
                'message'        => (string) $row->message,
                'created_at'     => (string) $row->created_at,
            );
        }

        return $out;
    }

    /**
     * Filterable, paginated query over all plugin audit logs.
     *
     * @return array{items: array, total: int, pages: int, paged: int, per_page: int}
     */
    public static function query_logs( array $args = array() ) {
        global $wpdb;
        $table    = self::logs_table();
        $event    = isset( $args['event'] ) ? sanitize_text_field( (string) $args['event'] ) : '';
        $status   = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : '';
        $search   = isset( $args['search'] ) ? sanitize_text_field( (string) $args['search'] ) : '';
        $per_page = max( 1, min( 200, isset( $args['per_page'] ) ? absint( $args['per_page'] ) : 25 ) );
        $paged    = max( 1, isset( $args['paged'] ) ? absint( $args['paged'] ) : 1 );

        $where  = array( '1=1' );
        $params = array();

        if ( $event !== '' ) {
            $where[]  = 'event = %s';
            $params[] = $event;
        }

        if ( $status !== '' ) {
            $where[]  = 'status = %s';
            $params[] = $status;
        }

        if ( $search !== '' ) {
            $like     = '%' . $wpdb->esc_like( $search ) . '%';
            $where[]  = '(employee_email LIKE %s OR ip_address LIKE %s OR message LIKE %s OR event LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $where_sql = implode( ' AND ', $where );

        $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
        if ( ! empty( $params ) ) {
            $count_sql = $wpdb->prepare( $count_sql, $params );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
        $total = (int) $wpdb->get_var( $count_sql );

        $offset      = ( $paged - 1 ) * $per_page;
        $data_params = array_merge( $params, array( $per_page, $offset ) );
        $data_sql    = $wpdb->prepare(
            "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d",
            $data_params
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
        $items = $wpdb->get_results( $data_sql );

        return array(
            'items'    => is_array( $items ) ? $items : array(),
            'total'    => $total,
            'pages'    => max( 1, (int) ceil( $total / $per_page ) ),
            'paged'    => $paged,
            'per_page' => $per_page,
        );
    }

    public static function log_stats() {
        global $wpdb;
        $table = self::logs_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $row = $wpdb->get_row(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN event = 'sso.login_success' AND status = 'success' THEN 1 ELSE 0 END) AS logins_success,
                SUM(CASE WHEN status = 'failure' THEN 1 ELSE 0 END) AS failures,
                SUM(CASE WHEN event = 'session.revoked' THEN 1 ELSE 0 END) AS revocations
            FROM {$table}"
        );

        return array(
            'total'          => $row ? (int) $row->total : 0,
            'logins_success' => $row ? (int) $row->logins_success : 0,
            'failures'       => $row ? (int) $row->failures : 0,
            'revocations'    => $row ? (int) $row->revocations : 0,
        );
    }

    public static function recent_failure_count( $hours = 24 ) {
        global $wpdb;
        $table  = self::logs_table();
        $cutoff = gmdate( 'Y-m-d H:i:s', time() - ( max( 1, absint( $hours ) ) * HOUR_IN_SECONDS ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE status = 'failure' AND created_at >= %s",
                $cutoff
            )
        );
    }

    public static function sync_log_window() {
        global $wpdb;
        $table = self::logs_table();
        $settings = self::get_settings();
        $after = absint( $settings['last_synced_log_id'] ?? 0 );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $window = $wpdb->get_row( $wpdb->prepare(
            "SELECT COUNT(*) AS log_count, MAX(id) AS last_id FROM {$table} WHERE id > %d",
            $after
        ), ARRAY_A );

        return array(
            'count' => (int) ( $window['log_count'] ?? 0 ),
            'last_id' => (int) ( $window['last_id'] ?? $after ),
        );
    }

    public static function unsynced_count() {
        global $wpdb;
        $table    = self::logs_table();
        $settings = self::get_settings();
        $after_id = isset( $settings['last_synced_log_id'] ) ? absint( $settings['last_synced_log_id'] ) : 0;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE id > %d", $after_id )
        );
    }

    public static function set_last_error( $message ) {
        $settings                  = self::get_settings();
        $settings['last_error']    = substr( sanitize_text_field( (string) $message ), 0, 500 );
        $settings['last_error_at'] = gmdate( 'c' );
        self::save_settings( $settings );
    }

    public static function clear_last_error() {
        $settings = self::get_settings();
        if ( ! empty( $settings['last_error'] ) || ! empty( $settings['last_error_at'] ) ) {
            $settings['last_error']    = '';
            $settings['last_error_at'] = '';
            self::save_settings( $settings );
        }
    }

    public static function distinct_events() {
        global $wpdb;
        $table = self::logs_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $col = $wpdb->get_col( "SELECT DISTINCT event FROM {$table} ORDER BY event ASC" );
        return is_array( $col ) ? $col : array();
    }

    public static function get_settings() {
        $defaults = array(
            'connected'                 => false,
            'platform_url'              => '',
            'platform_name'             => 'ShieldPax',
            'brand_tagline'             => '',
            'use_text_logo'             => false,
            'platform_logo_url'         => '',
            'platform_logo_dark_url'    => '',
            'platform_icon_url'         => '',
            'site_key'                  => '',
            'site_secret_enc'           => '',
            'confirm_endpoint'          => '',
            'require_https'             => true,
            'clock_skew'                => 30,
            'allowed_roles'             => array( 'administrator', 'shop_manager', 'editor', 'author', 'contributor', 'subscriber' ),
            'default_wp_user_id'        => 0,
            'default_wp_user_login'     => '',
            'default_wp_role'           => '',
            'connected_at'              => '',
            'last_heartbeat_at'         => '',
            'last_heartbeat_latency_ms' => null,
            'last_update_check_at'      => '',
            'last_synced_log_id'                    => 0,
            'installed_plugin_version'              => '',
            'last_error'                            => '',
            'last_error_at'                         => '',
            'wp_policy_source'                      => 'global',
            'wp_password_rotation_enabled'          => false,
            'wp_password_rotation_roles'            => array( 'administrator', 'editor', 'author', 'contributor' ),
            'wp_password_rotation_interval_minutes' => 60,
            'wp_session_destroy_after_login'        => false,
            'wp_session_ttl_minutes'                => 60,
            'wp_block_login_page'                   => false,
            'wp_block_login_title'                  => '',
            'wp_block_login_message'                => '',
            'wp_block_login_platform_url'           => '',
            'wp_block_user_management'              => true,
            'last_password_rotation_at'             => 0,
        );

        $saved = get_option( SHIELDPASS_CONNECT_OPTION_KEY, array() );
        if ( ! is_array( $saved ) ) {
            $saved = array();
        }

        return wp_parse_args( $saved, $defaults );
    }

    public static function save_settings( array $settings ) {
        update_option( SHIELDPASS_CONNECT_OPTION_KEY, $settings, false );
    }

    /**
     * Synchronize dynamic white-label platform name, tagline, and logo URLs sent by the control plane.
     *
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $payload
     */
    public static function apply_remote_branding( array &$settings, array $payload ) {
        if ( isset( $payload['platform_name'] ) && trim( (string) $payload['platform_name'] ) !== '' ) {
            $settings['platform_name'] = sanitize_text_field( (string) $payload['platform_name'] );
        }
        if ( array_key_exists( 'brand_tagline', $payload ) ) {
            $settings['brand_tagline'] = sanitize_text_field( (string) $payload['brand_tagline'] );
        }
        if ( array_key_exists( 'use_text_logo', $payload ) ) {
            $settings['use_text_logo'] = filter_var( $payload['use_text_logo'], FILTER_VALIDATE_BOOLEAN );
        }
        if ( array_key_exists( 'platform_logo_url', $payload ) ) {
            $settings['platform_logo_url'] = $payload['platform_logo_url'] !== ''
                ? esc_url_raw( (string) $payload['platform_logo_url'] )
                : '';
        }
        if ( array_key_exists( 'platform_logo_dark_url', $payload ) ) {
            $settings['platform_logo_dark_url'] = $payload['platform_logo_dark_url'] !== ''
                ? esc_url_raw( (string) $payload['platform_logo_dark_url'] )
                : '';
        }
        if ( array_key_exists( 'platform_icon_url', $payload ) ) {
            $settings['platform_icon_url'] = $payload['platform_icon_url'] !== ''
                ? esc_url_raw( (string) $payload['platform_icon_url'] )
                : '';
        }
    }

    /**
     * Split a dynamic platform name into primary + sky-accented tail segments (e.g. Shield + Pax).
     *
     * @return array{primary: string, accent: string}
     */
    public static function split_brand_wordmark( $name ) {
        $clean = trim( (string) $name );
        if ( $clean === '' ) {
            $clean = 'ShieldPax';
        }
        $last_space = strrpos( $clean, ' ' );
        if ( $last_space !== false && $last_space > 0 ) {
            return array(
                'primary' => substr( $clean, 0, $last_space + 1 ),
                'accent'  => substr( $clean, $last_space + 1 ),
            );
        }
        if ( preg_match( '/^(.+?)([A-Z][a-z0-9]+)$/', $clean, $m ) ) {
            return array(
                'primary' => $m[1],
                'accent'  => $m[2],
            );
        }

        return array(
            'primary' => $clean,
            'accent'  => '',
        );
    }

    /**
     * Return the normalized WordPress password rotation & ephemeral session policy synced from ShieldPax.
     *
     * @return array<string, mixed>
     */
    public static function get_security_policy() {
        $settings = self::get_settings();
        $roles    = isset( $settings['wp_password_rotation_roles'] ) && is_array( $settings['wp_password_rotation_roles'] )
            ? array_values( array_unique( array_filter( array_map( 'sanitize_key', $settings['wp_password_rotation_roles'] ) ) ) )
            : array();

        return array(
            'source'                             => ( isset( $settings['wp_policy_source'] ) && $settings['wp_policy_source'] === 'company' ) ? 'company' : 'global',
            'password_rotation_enabled'          => ! empty( $settings['wp_password_rotation_enabled'] ),
            'password_rotation_roles'            => $roles,
            'password_rotation_interval_minutes' => max( 15, min( 525600, isset( $settings['wp_password_rotation_interval_minutes'] ) ? (int) $settings['wp_password_rotation_interval_minutes'] : 60 ) ),
            'session_destroy_after_login'        => ! empty( $settings['wp_session_destroy_after_login'] ),
            'session_ttl_minutes'                => max( 5, min( 525600, isset( $settings['wp_session_ttl_minutes'] ) ? (int) $settings['wp_session_ttl_minutes'] : 60 ) ),
            'block_wp_login_page'                => ! empty( $settings['wp_block_login_page'] ),
            'block_wp_login_title'               => isset( $settings['wp_block_login_title'] ) ? (string) $settings['wp_block_login_title'] : '',
            'block_wp_login_message'             => isset( $settings['wp_block_login_message'] ) ? (string) $settings['wp_block_login_message'] : '',
            'block_wp_login_platform_url'        => isset( $settings['wp_block_login_platform_url'] ) ? (string) $settings['wp_block_login_platform_url'] : '',
            'block_wp_user_management'           => array_key_exists( 'wp_block_user_management', $settings ) ? ! empty( $settings['wp_block_user_management'] ) : true,
            'last_password_rotation_at'          => isset( $settings['last_password_rotation_at'] ) ? (int) $settings['last_password_rotation_at'] : 0,
        );
    }

    /**
     * Persist a synced WP security policy payload received from ShieldPax and update WP-Cron schedule accordingly.
     *
     * @param array<string, mixed> $policy
     * @return array<string, mixed>
     */
    public static function apply_security_policy( array $policy ) {
        $settings = self::get_settings();

        $allowed = is_array( $settings['allowed_roles'] ) ? $settings['allowed_roles'] : array( 'administrator', 'shop_manager', 'editor', 'author', 'contributor', 'subscriber' );
        $raw_roles = isset( $policy['password_rotation_roles'] ) && is_array( $policy['password_rotation_roles'] )
            ? $policy['password_rotation_roles']
            : array();
        $clean_roles = array();
        foreach ( $raw_roles as $slug ) {
            $key = sanitize_key( (string) $slug );
            if ( $key !== '' && in_array( $key, $allowed, true ) && ! in_array( $key, $clean_roles, true ) ) {
                $clean_roles[] = $key;
            }
        }

        $rotation_enabled = ! empty( $policy['password_rotation_enabled'] ) && ! empty( $clean_roles );
        $interval         = isset( $policy['password_rotation_interval_minutes'] )
            ? max( 15, min( 525600, (int) $policy['password_rotation_interval_minutes'] ) )
            : 60;
        $session_destroy  = ! empty( $policy['session_destroy_after_login'] );
        $session_ttl      = isset( $policy['session_ttl_minutes'] )
            ? max( 5, min( 525600, (int) $policy['session_ttl_minutes'] ) )
            : 60;
        $source           = ( isset( $policy['source'] ) && $policy['source'] === 'company' ) ? 'company' : 'global';

        $settings['wp_policy_source']                      = $source;
        $settings['wp_password_rotation_enabled']          = $rotation_enabled;
        $settings['wp_password_rotation_roles']            = $clean_roles;
        $settings['wp_password_rotation_interval_minutes'] = $interval;
        $settings['wp_session_destroy_after_login']        = $session_destroy;
        $settings['wp_session_ttl_minutes']                = $session_ttl;

        if ( array_key_exists( 'block_wp_login_page', $policy ) ) {
            $settings['wp_block_login_page'] = ! empty( $policy['block_wp_login_page'] );
        }
        if ( array_key_exists( 'block_wp_login_title', $policy ) ) {
            $settings['wp_block_login_title'] = substr( sanitize_text_field( (string) $policy['block_wp_login_title'] ), 0, 160 );
        }
        if ( array_key_exists( 'block_wp_login_message', $policy ) ) {
            $settings['wp_block_login_message'] = substr( sanitize_textarea_field( (string) $policy['block_wp_login_message'] ), 0, 500 );
        }
        if ( array_key_exists( 'block_wp_login_platform_url', $policy ) ) {
            $settings['wp_block_login_platform_url'] = esc_url_raw( trim( (string) $policy['block_wp_login_platform_url'] ) );
        }
        if ( array_key_exists( 'block_wp_user_management', $policy ) ) {
            $settings['wp_block_user_management'] = ! empty( $policy['block_wp_user_management'] );
        }

        self::save_settings( $settings );

        if ( $rotation_enabled ) {
            if ( ! wp_next_scheduled( 'shieldpass_connect_rotate_passwords' ) ) {
                wp_schedule_event( time() + 60, 'shieldpass_15min', 'shieldpass_connect_rotate_passwords' );
            }
        } else {
            wp_clear_scheduled_hook( 'shieldpass_connect_rotate_passwords' );
        }

        return self::get_security_policy();
    }

    public static function get_site_secret() {
        $settings = self::get_settings();
        if ( empty( $settings['site_secret_enc'] ) ) {
            return '';
        }

        return self::decrypt_secret( $settings['site_secret_enc'] );
    }

    public static function set_site_secret( array &$settings, $plain_secret ) {
        $settings['site_secret_enc'] = $plain_secret !== '' ? self::encrypt_secret( $plain_secret ) : '';
    }

    public static function encrypt_local( $plaintext ) {
        return is_string( $plaintext ) && $plaintext !== '' ? self::encrypt_secret( $plaintext ) : '';
    }

    public static function decrypt_local( $stored ) {
        return is_string( $stored ) && $stored !== '' ? self::decrypt_secret( $stored ) : '';
    }

    /**
     * Store a locally AES-256-GCM encrypted copy of a ShieldPax-rotated WordPress user password
     * so authorized Super Admin / Admin / Company Admin accounts can reveal it after password verification.
     */
    public static function store_rotated_password_meta( $user_id, $plaintext_password, $reason = 'rotated', $current_hash = '' ) {
        $uid = absint( $user_id );
        if ( $uid <= 0 || ! is_string( $plaintext_password ) || $plaintext_password === '' ) {
            return;
        }

        $enc = self::encrypt_local( $plaintext_password );
        if ( $enc !== '' ) {
            update_user_meta( $uid, '_shieldpass_rotated_pass_enc', $enc );
            update_user_meta( $uid, '_shieldpass_password_rotation_reason', sanitize_key( (string) $reason ) );
            if ( $current_hash !== '' ) {
                update_user_meta( $uid, '_shieldpax_vault_password_fingerprint', hash( 'sha256', $current_hash . '|' . $enc ) );
            }
        }
    }

    /**
     * Export ShieldPax-rotated WordPress credentials re-encrypted with the site's 256-bit site_secret
     * for secure sync to the central ShieldPax encrypted vault.
     *
     * @param array<int, int> $user_ids Optional subset of WP user IDs to export.
     * @return array<int, array<string, mixed>>
     */
    public static function export_encrypted_wp_credentials( array $user_ids = array() ) {
        $site_secret = self::get_site_secret();
        if ( $site_secret === '' ) {
            return array();
        }

        $query_args = array(
            'meta_key' => '_shieldpass_rotated_pass_enc',
            'number'   => 200,
        );

        $clean_ids = array_values( array_filter( array_map( 'absint', $user_ids ) ) );
        if ( ! empty( $clean_ids ) ) {
            $query_args['include'] = $clean_ids;
        }

        $users = get_users( $query_args );
        $out   = array();

        foreach ( $users as $u ) {
            if ( ! ( $u instanceof WP_User ) || ! $u->exists() ) {
                continue;
            }
            $stored_local = (string) get_user_meta( $u->ID, '_shieldpass_rotated_pass_enc', true );
            if ( $stored_local === '' ) {
                continue;
            }

            $plain = self::decrypt_local( $stored_local );
            if ( $plain === '' ) {
                continue;
            }

            $login_state = ShieldPax_Recovery::can_use_vault( $u ) && self::matches_current_password( $u, $stored_local, $plain )
                ? 'recovery'
                : 'unavailable';
            $rotated_at = (string) get_user_meta( $u->ID, '_shieldpass_password_rotated_at', true );
            $revision = (int) get_user_meta( $u->ID, '_shieldpax_password_revision', true );
            if ( $revision <= 0 ) {
                $revision = (int) strtotime( $rotated_at ) * 1000000;
            }

            $transit_enc = ShieldPass_Crypto::encrypt_for_platform( $plain, $site_secret );
            $plain       = null;
            unset( $plain );

            if ( $transit_enc === '' ) {
                continue;
            }

            $roles = is_array( $u->roles ) ? array_values( $u->roles ) : array();
            $out[] = array(
                'wp_user_id'      => (int) $u->ID,
                'wp_user_login'   => (string) $u->user_login,
                'wp_user_email'   => (string) $u->user_email,
                'wp_role'         => ! empty( $roles ) ? (string) $roles[0] : 'subscriber',
                'password_enc'    => $transit_enc,
                'rotation_reason' => (string) get_user_meta( $u->ID, '_shieldpass_password_rotation_reason', true ),
                'rotated_at'      => $rotated_at,
                'password_login_state' => $login_state,
                'password_revision'    => $revision > 0 ? $revision : null,
            );
        }

        return $out;
    }

    private static function matches_current_password( WP_User $user, $encrypted, $plaintext ) {
        $fingerprint = hash( 'sha256', $user->user_pass . '|' . $encrypted );
        if ( hash_equals( (string) get_user_meta( $user->ID, '_shieldpax_vault_password_fingerprint', true ), $fingerprint ) ) {
            return true;
        }
        if ( ! wp_check_password( $plaintext, $user->user_pass, $user->ID ) ) {
            return false;
        }
        update_user_meta( $user->ID, '_shieldpax_vault_password_fingerprint', $fingerprint );

        return true;
    }

    private static function encryption_key() {
        $material = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . '|' . ( defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : '' ) . '|' . ABSPATH;
        return hash( 'sha256', $material, true );
    }

    private static function encrypt_secret( $plaintext ) {
        if ( function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
            $iv  = random_bytes( 12 );
            $tag = '';
            $ct  = openssl_encrypt( $plaintext, 'aes-256-gcm', self::encryption_key(), OPENSSL_RAW_DATA, $iv, $tag );
            if ( $ct !== false ) {
                return 'v1:' . base64_encode( $iv . $tag . $ct );
            }
        }

        return 'raw:' . base64_encode( $plaintext );
    }

    private static function decrypt_secret( $stored ) {
        if ( strpos( $stored, 'v1:' ) === 0 && function_exists( 'openssl_decrypt' ) ) {
            $blob = base64_decode( substr( $stored, 3 ), true );
            if ( $blob !== false && strlen( $blob ) > 28 ) {
                $iv  = substr( $blob, 0, 12 );
                $tag = substr( $blob, 12, 16 );
                $ct  = substr( $blob, 28 );
                $pt  = openssl_decrypt( $ct, 'aes-256-gcm', self::encryption_key(), OPENSSL_RAW_DATA, $iv, $tag );
                return $pt === false ? '' : $pt;
            }
        }

        if ( strpos( $stored, 'raw:' ) === 0 ) {
            $pt = base64_decode( substr( $stored, 4 ), true );
            return $pt === false ? '' : $pt;
        }

        return '';
    }

    public static function client_ip() {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        return substr( $ip, 0, 45 );
    }
}
