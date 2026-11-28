<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ShieldPass_Updater {

    const CACHE_KEY            = 'shieldpass_connect_update_cache';
    const STATUS_TRANSIENT_KEY = 'shieldpass_connect_live_status';
    const CACHE_TTL            = 21600; // 6 hours

    public function register() {
        add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject_update' ) );
        add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
        add_filter( 'upgrader_source_selection', array( $this, 'normalize_source_dir' ), 10, 4 );
        add_action( 'upgrader_process_complete', array( $this, 'after_upgrade' ), 10, 2 );
    }

    /**
     * Detect plugin upgrades on disk (both 1-click updater and manual ZIP upload/replace),
     * purge stale update transients immediately so WordPress stops showing "Update Available",
     * and report the new version back to ShieldPax cleanly.
     */
    public static function maybe_sync_version_change() {
        $settings = ShieldPass_Storage::get_settings();
        $recorded = isset( $settings['installed_plugin_version'] ) ? (string) $settings['installed_plugin_version'] : '';

        if ( $recorded === SHIELDPASS_CONNECT_VERSION ) {
            // Also guard against any stale update cache claiming an older/equal version is an update
            $cached = get_transient( self::CACHE_KEY );
            if ( is_array( $cached ) && ! empty( $cached['version'] ) && version_compare( SHIELDPASS_CONNECT_VERSION, (string) $cached['version'], '>=' ) ) {
                if ( ! empty( $cached['update_available'] ) ) {
                    $cached['update_available'] = false;
                    set_transient( self::CACHE_KEY, $cached, self::CACHE_TTL );
                }
                self::clear_wp_update_response();
            }
            return;
        }

        // Plugin version changed (fresh install or upgraded via 1-click / ZIP replace)
        delete_transient( self::CACHE_KEY );
        self::clear_wp_update_response();

        if ( is_admin() ) {
            ShieldPass_Storage::install_tables();
        }

        $settings['installed_plugin_version'] = SHIELDPASS_CONNECT_VERSION;
        $settings['last_error']               = '';
        $settings['last_error_at']            = '';
        ShieldPass_Storage::save_settings( $settings );

        if ( $recorded !== '' ) {
            ShieldPass_Storage::log_event(
                'plugin.upgraded',
                'success',
                'ShieldPax Connect updated from v' . $recorded . ' to v' . SHIELDPASS_CONNECT_VERSION . '.'
            );

            if ( ! empty( $settings['connected'] ) && ShieldPass_Storage::get_site_secret() !== '' ) {
                add_action( 'shutdown', array( __CLASS__, 'send_heartbeat' ), 50 );
            }
        }
    }

    /**
     * Remove any stale update notice entry for this plugin from WordPress's update_plugins site transient.
     */
    public static function clear_wp_update_response() {
        $site_transient = get_site_transient( 'update_plugins' );
        if ( is_object( $site_transient ) && isset( $site_transient->response[ SHIELDPASS_CONNECT_BASENAME ] ) ) {
            $item = $site_transient->response[ SHIELDPASS_CONNECT_BASENAME ];
            $ver  = ( is_object( $item ) && ! empty( $item->new_version ) ) ? (string) $item->new_version : '';
            if ( $ver === '' || version_compare( SHIELDPASS_CONNECT_VERSION, $ver, '>=' ) ) {
                unset( $site_transient->response[ SHIELDPASS_CONNECT_BASENAME ] );
                set_site_transient( 'update_plugins', $site_transient );
            }
        }
    }

    /**
     * Poll the central ShieldPax platform for the latest signed release metadata.
     *
     * @param bool $force Bypass transient cache.
     * @return array|WP_Error
     */
    public static function check_now( $force = false ) {
        if ( ! $force ) {
            $cached = get_transient( self::CACHE_KEY );
            if ( is_array( $cached ) && ! empty( $cached['version'] ) ) {
                $is_newer = version_compare( SHIELDPASS_CONNECT_VERSION, (string) $cached['version'], '<' );
                if ( (bool) ( $cached['update_available'] ?? false ) !== $is_newer ) {
                    $cached['update_available'] = $is_newer;
                    $cached['current_version']  = SHIELDPASS_CONNECT_VERSION;
                    set_transient( self::CACHE_KEY, $cached, self::CACHE_TTL );
                    if ( ! $is_newer ) {
                        self::clear_wp_update_response();
                    }
                }
                return $cached;
            }
        }

        $settings = ShieldPass_Storage::get_settings();
        $secret   = ShieldPass_Storage::get_site_secret();

        if ( empty( $settings['connected'] ) || empty( $settings['platform_url'] ) || empty( $settings['site_key'] ) || empty( $secret ) ) {
            return new WP_Error( 'not_connected', 'Connect this website to ShieldPax first to check for plugin updates.' );
        }

        global $wp_version;
        $path     = '/api/v1/plugin/update/check';
        $endpoint = rtrim( $settings['platform_url'], '/' ) . $path;
        $raw_body = wp_json_encode(
            array(
                'current_version' => SHIELDPASS_CONNECT_VERSION,
                'plugin_basename' => SHIELDPASS_CONNECT_BASENAME,
                'wp_version'      => $wp_version,
                'php_version'     => PHP_VERSION,
            )
        );

        $headers = ShieldPass_Crypto::build_request_headers(
            $settings['site_key'],
            $secret,
            'POST',
            $path,
            $raw_body
        );

        $response = wp_remote_post(
            $endpoint,
            array(
                'timeout'   => 12,
                'sslverify' => self::platform_sslverify( $settings ),
                'headers'   => $headers,
                'body'      => $raw_body,
            )
        );

        if ( is_wp_error( $response ) ) {
            $err = 'Update check failed: ' . $response->get_error_message();
            ShieldPass_Storage::set_last_error( $err );
            ShieldPass_Storage::log_event( 'plugin.update_check_failed', 'failure', $err );
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        $data        = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( self::handle_remote_unlock_response( $settings, ShieldPass_Storage::get_site_secret(), $data ) ) {
            return new WP_Error( 'site_disconnected', 'Disconnected and unlocked per ShieldPax Administrator.' );
        }

        if ( $status_code !== 200 || ! is_array( $data ) || empty( $data['version'] ) ) {
            $msg = is_array( $data ) && ! empty( $data['message'] ) ? $data['message'] : 'Update server returned HTTP ' . $status_code;
            ShieldPass_Storage::set_last_error( 'Update check failed: ' . $msg );
            ShieldPass_Storage::log_event( 'plugin.update_check_failed', 'failure', $msg );
            return new WP_Error( 'update_check_failed', $msg );
        }

        // Always compute update availability against the real running plugin version constant
        $data['current_version']  = SHIELDPASS_CONNECT_VERSION;
        $data['update_available'] = version_compare( SHIELDPASS_CONNECT_VERSION, (string) $data['version'], '<' );
        $data['checked_at']       = gmdate( 'c' );
        set_transient( self::CACHE_KEY, $data, self::CACHE_TTL );

        if ( ! $data['update_available'] ) {
            self::clear_wp_update_response();
        }

        $settings['last_update_check_at'] = $data['checked_at'];
        $settings['last_error']           = '';
        $settings['last_error_at']        = '';
        ShieldPass_Storage::save_settings( $settings );

        if ( $force ) {
            ShieldPass_Storage::log_event(
                'plugin.update_checked',
                'success',
                ! empty( $data['update_available'] )
                    ? 'Update available: v' . $data['version'] . ' (installed v' . SHIELDPASS_CONNECT_VERSION . ').'
                    : 'Plugin is up to date (v' . SHIELDPASS_CONNECT_VERSION . ').'
            );
        }

        return $data;
    }

    /**
     * Inject update info into WordPress native plugin updater transient.
     */
    public function inject_update( $transient ) {
        if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
            return $transient;
        }

        $remote = self::check_now( false );
        if ( is_wp_error( $remote ) || ! is_array( $remote ) ) {
            return $transient;
        }

        $plugin_file = SHIELDPASS_CONNECT_BASENAME;
        $local_icons = array(
            'svg'     => plugins_url( 'assets/shieldpax-icon.svg', SHIELDPASS_CONNECT_FILE ),
            '2x'      => plugins_url( 'assets/icon-256x256.png', SHIELDPASS_CONNECT_FILE ),
            '1x'      => plugins_url( 'assets/icon-256x256.png', SHIELDPASS_CONNECT_FILE ),
            'default' => plugins_url( 'assets/icon-256x256.png', SHIELDPASS_CONNECT_FILE ),
        );
        $icons       = ( ! empty( $remote['icons'] ) && is_array( $remote['icons'] ) ) ? $remote['icons'] : $local_icons;
        $item        = (object) array(
            'id'           => 'shieldpass/shieldpass-connect',
            'slug'         => SHIELDPASS_CONNECT_SLUG,
            'plugin'       => $plugin_file,
            'new_version'  => (string) $remote['version'],
            'url'          => (string) ( ShieldPass_Storage::get_settings()['platform_url'] ?? '' ),
            'package'      => (string) ( $remote['download_url'] ?? '' ),
            'icons'        => $icons,
            'requires'     => (string) ( $remote['requires'] ?? '6.0' ),
            'tested'       => (string) ( $remote['tested'] ?? '6.7' ),
            'requires_php' => (string) ( $remote['requires_php'] ?? '7.4' ),
        );

        if ( ! empty( $remote['update_available'] ) && version_compare( SHIELDPASS_CONNECT_VERSION, $remote['version'], '<' ) ) {
            $transient->response[ $plugin_file ] = $item;
            unset( $transient->no_update[ $plugin_file ] );
        } else {
            $transient->no_update[ $plugin_file ] = $item;
            unset( $transient->response[ $plugin_file ] );
        }

        return $transient;
    }

    /**
     * Populate the native WordPress "View version details" modal.
     */
    public function plugin_info( $result, $action, $args ) {
        if ( $action !== 'plugin_information' || empty( $args->slug ) || $args->slug !== SHIELDPASS_CONNECT_SLUG ) {
            return $result;
        }

        $remote = self::check_now( false );
        if ( is_wp_error( $remote ) || ! is_array( $remote ) ) {
            return $result;
        }

        $changelog_html = nl2br( esc_html( (string) ( $remote['changelog'] ?? 'See ShieldPax Integration Settings for release notes.' ) ) );
        $local_icons    = array(
            'svg'     => plugins_url( 'assets/shieldpax-icon.svg', SHIELDPASS_CONNECT_FILE ),
            '2x'      => plugins_url( 'assets/icon-256x256.png', SHIELDPASS_CONNECT_FILE ),
            '1x'      => plugins_url( 'assets/icon-256x256.png', SHIELDPASS_CONNECT_FILE ),
            'default' => plugins_url( 'assets/icon-256x256.png', SHIELDPASS_CONNECT_FILE ),
        );
        $icons          = ( ! empty( $remote['icons'] ) && is_array( $remote['icons'] ) ) ? $remote['icons'] : $local_icons;

        return (object) array(
            'name'          => 'ShieldPax Connect',
            'slug'          => SHIELDPASS_CONNECT_SLUG,
            'version'       => (string) $remote['version'],
            'author'        => 'ShieldPax',
            'icons'         => $icons,
            'requires'      => (string) ( $remote['requires'] ?? '6.0' ),
            'tested'        => (string) ( $remote['tested'] ?? '6.7' ),
            'requires_php'  => (string) ( $remote['requires_php'] ?? '7.4' ),
            'last_updated'  => (string) ( $remote['last_updated'] ?? '' ),
            'download_link' => (string) ( $remote['download_url'] ?? '' ),
            'sections'      => array(
                'description' => 'Official WordPress & WooCommerce connector plugin for the ShieldPax passwordless SSO & WP Shield security platform.',
                'changelog'   => '<h4>Version ' . esc_html( (string) $remote['version'] ) . '</h4><p>' . $changelog_html . '</p>',
            ),
        );
    }

    /**
     * Keep WordPress upgrades on the currently registered plugin path.
     */
    public function normalize_source_dir( $source, $remote_source, $upgrader, $hook_extra = array() ) {
        if ( empty( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== SHIELDPASS_CONNECT_BASENAME ) {
            return $source;
        }

        $desired = trailingslashit( $remote_source ) . SHIELDPASS_CONNECT_SLUG . '/';
        if ( trailingslashit( $source ) === $desired ) {
            return $source;
        }

        global $wp_filesystem;
        if ( $wp_filesystem && $wp_filesystem->move( $source, $desired, true ) ) {
            return $desired;
        }

        return $source;
    }

    /**
     * After upgrading (via 1-click updater OR manual ZIP upload/replace), purge cached update metadata
     * and defer version heartbeat until the next request loads the new plugin version constant.
     */
    public function after_upgrade( $upgrader, $options ) {
        if ( empty( $options['type'] ) || $options['type'] !== 'plugin' ) {
            return;
        }

        $action  = isset( $options['action'] ) ? (string) $options['action'] : '';
        $matched = false;

        if ( $action === 'update' ) {
            $plugins = isset( $options['plugins'] ) && is_array( $options['plugins'] ) ? $options['plugins'] : array();
            if ( in_array( SHIELDPASS_CONNECT_BASENAME, $plugins, true ) ) {
                $matched = true;
            } elseif ( ! empty( $options['plugin'] ) && $options['plugin'] === SHIELDPASS_CONNECT_BASENAME ) {
                $matched = true;
            }
        } elseif ( $action === 'install' ) {
            // Manual Upload Plugin -> Replace current with uploaded
            if ( is_object( $upgrader ) && method_exists( $upgrader, 'plugin_info' ) ) {
                $installed_file = (string) $upgrader->plugin_info();
                if ( $installed_file === SHIELDPASS_CONNECT_BASENAME ) {
                    $matched = true;
                }
            }
        }

        if ( ! $matched ) {
            return;
        }

        delete_transient( self::CACHE_KEY );
        self::clear_wp_update_response();

        // Reset recorded version so the very next request (running the NEW PHP files) triggers maybe_sync_version_change()
        $settings                             = ShieldPass_Storage::get_settings();
        $settings['installed_plugin_version'] = '';
        ShieldPass_Storage::save_settings( $settings );
    }

    /**
     * Send a live signed heartbeat to ShieldPax and return latency + result.
     *
     * @return array{ok: bool, latency_ms: int, message: string}
     */
    public static function send_heartbeat( $include_bulk = true ) {
        $settings = ShieldPass_Storage::get_settings();
        $secret   = ShieldPass_Storage::get_site_secret();

        if ( empty( $settings['platform_url'] ) || empty( $settings['site_key'] ) || empty( $secret ) ) {
            return array(
                'ok'         => false,
                'latency_ms' => 0,
                'message'    => 'Missing Platform URL, Site Key, or Site Secret.',
            );
        }

        global $wp_version;
        $path      = '/api/v1/plugin/heartbeat';
        $endpoint  = rtrim( $settings['platform_url'], '/' ) . $path;
        $inventory = ShieldPass_REST::collect_inventory( true );
        $raw_body  = wp_json_encode(
            array(
                'wp_version'        => $wp_version,
                'wp_new_version'    => $inventory['wp_new_version'],
                'plugin_version'    => SHIELDPASS_CONNECT_VERSION,
                'php_version'       => PHP_VERSION,
                'is_https'          => ShieldPass_Crypto::is_https_request(),
                'wp_users'          => ShieldPass_REST::collect_wp_users(),
                'default_wp_user'   => ShieldPass_REST::default_wp_user(),
                'installed_plugins'      => $inventory['installed_plugins'],
                'installed_themes'       => $inventory['installed_themes'],
                'recent_logs'            => $include_bulk ? ShieldPass_Storage::export_recent_logs( 50 ) : array(),
                'wp_rotated_credentials' => $include_bulk ? ShieldPass_Storage::export_encrypted_wp_credentials() : array(),
            )
        );

        $headers = ShieldPass_Crypto::build_request_headers(
            $settings['site_key'],
            $secret,
            'POST',
            $path,
            $raw_body
        );

        $start    = microtime( true );
        $response = wp_remote_post(
            $endpoint,
            array(
                'timeout'   => 12,
                'redirection' => 0,
                'sslverify' => self::platform_sslverify( $settings ),
                'headers'   => $headers,
                'body'      => $raw_body,
            )
        );
        $latency_ms = (int) round( ( microtime( true ) - $start ) * 1000 );

        if ( is_wp_error( $response ) ) {
            $err = 'Heartbeat error: ' . $response->get_error_message();
            ShieldPass_Storage::set_last_error( $err );
            ShieldPass_Storage::log_event( 'site.heartbeat_failed', 'failure', $err );
            return array(
                'ok'         => false,
                'latency_ms' => $latency_ms,
                'message'    => $response->get_error_message(),
            );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( self::handle_remote_unlock_response( $settings, $secret, $body ) ) {
            return array(
                'ok'         => true,
                'unlocked'   => true,
                'latency_ms' => $latency_ms,
                'message'    => 'Disconnected and unlocked per ShieldPax Administrator.',
            );
        }

        if ( $code === 200 && is_array( $body ) && ( $body['status'] ?? '' ) === 'ok' ) {
            $settings['connected']                 = true;
            $settings['last_heartbeat_at']         = gmdate( 'c' );
            $settings['last_heartbeat_latency_ms'] = $latency_ms;
            $settings['last_error']                = '';
            $settings['last_error_at']             = '';
            if ( is_array( $body ) ) {
                ShieldPass_Storage::apply_remote_branding( $settings, $body );
            }
            ShieldPass_Storage::save_settings( $settings );

            if ( is_array( $body ) && ! empty( $body['wp_security_policy'] ) && is_array( $body['wp_security_policy'] ) ) {
                ShieldPass_Storage::apply_security_policy( $body['wp_security_policy'] );
                if ( $include_bulk ) {
                    ShieldPass_SSO::rotate_due_passwords( false );
                }
            }

            ShieldPass_Storage::log_event( 'site.heartbeat_ok', 'success', 'Verified signed connection heartbeat with ShieldPax (' . $latency_ms . 'ms).' );

            return array(
                'ok'         => true,
                'latency_ms' => $latency_ms,
                'message'    => 'Connection verified with ShieldPax (' . $latency_ms . 'ms).',
            );
        }

        $err  = is_array( $body ) && ! empty( $body['message'] ) ? $body['message'] : 'HTTP ' . $code;
        ShieldPass_Storage::set_last_error( 'Heartbeat rejected: ' . $err );
        ShieldPass_Storage::log_event( 'site.heartbeat_failed', 'failure', 'Heartbeat rejected: ' . $err );

        return array(
            'ok'         => false,
            'latency_ms' => $latency_ms,
            'message'    => $err,
        );
    }

    /**
     * Determine whether outbound HTTPS verification should be enforced when contacting the platform.
     *
     * @param array<string, mixed> $settings
     * @return bool
     */
    public static function platform_sslverify( array $settings ) {
        return ! empty( $settings['platform_url'] ) && stripos( (string) $settings['platform_url'], 'https://' ) === 0;
    }

    /**
     * Request remote disconnect & unlock directly from ShieldPax by verifying either the logged-in
     * WordPress Administrator's password OR an authorized ShieldPax password (Super Admin, Admin, or
     * active employee assigned to this website/project), with recovery challenge support if secrets drifted.
     *
     * @return array{ok: bool, message: string}
     */
    public static function request_remote_disconnect( $password ) {
        $settings = ShieldPass_Storage::get_settings();
        $secret   = ShieldPass_Storage::get_site_secret();

        if ( empty( $settings['connected'] ) || empty( $settings['platform_url'] ) || empty( $settings['site_key'] ) || empty( $secret ) ) {
            return array(
                'ok'      => false,
                'message' => 'This WordPress site is not actively connected to ShieldPax.',
            );
        }

        if ( trim( (string) $password ) === '' ) {
            return array(
                'ok'      => false,
                'message' => 'A valid WordPress Admin or ShieldPax password is required to disconnect.',
            );
        }

        $wp_user     = wp_get_current_user();
        $wp_admin_ok = false;
        if ( $wp_user instanceof WP_User && $wp_user->exists() && user_can( $wp_user, 'manage_options' ) ) {
            if ( wp_check_password( (string) $password, $wp_user->user_pass, $wp_user->ID ) ) {
                $wp_admin_ok = true;
            } else {
                $wp_admins = get_users(
                    array(
                        'role'   => 'administrator',
                        'number' => 10,
                    )
                );
                foreach ( $wp_admins as $adm ) {
                    if ( $adm instanceof WP_User && wp_check_password( (string) $password, $adm->user_pass, $adm->ID ) ) {
                        $wp_admin_ok = true;
                        break;
                    }
                }
            }
        }
        $challenge     = bin2hex( random_bytes( 16 ) );
        $path          = '/api/v1/plugin/remote-disconnect';
        $endpoint      = rtrim( $settings['platform_url'], '/' ) . $path;
        $raw_body      = wp_json_encode(
            array(
                'site_key'             => $settings['site_key'],
                'password'             => $wp_admin_ok ? '' : (string) $password,
                'wp_admin_verified'    => $wp_admin_ok,
                'disconnect_challenge' => $challenge,
                'wp_user_login'        => $wp_user ? (string) $wp_user->user_login : '',
                'wp_user_email'        => $wp_user ? (string) $wp_user->user_email : '',
            )
        );
        $headers  = ShieldPass_Crypto::build_request_headers(
            $settings['site_key'],
            $secret,
            'POST',
            $path,
            $raw_body
        );

        $response = wp_remote_post(
            $endpoint,
            array(
                'timeout'   => 12,
                'sslverify' => self::platform_sslverify( $settings ),
                'headers'   => $headers,
                'body'      => $raw_body,
            )
        );

        if ( ! is_wp_error( $response ) ) {
            $body = json_decode( wp_remote_retrieve_body( $response ), true );

            if ( self::handle_remote_unlock_response( $settings, $secret, $body ) ) {
                return array(
                    'ok'      => true,
                    'message' => 'Authorized! Website disconnected in ShieldPax and unlocked in WordPress.',
                );
            }

            if ( is_array( $body )
                && ( $body['action'] ?? '' ) === 'unlock'
                && ! empty( $body['recovery_proof'] )
                && ! empty( $body['ts'] )
                && ctype_digit( (string) $body['ts'] )
                && abs( time() - (int) $body['ts'] ) <= 120
                && hash_equals( hash_hmac( 'sha256', "recovery\n" . $settings['site_key'] . "\n" . $body['ts'], $challenge ), (string) $body['recovery_proof'] )
            ) {
                ShieldPass_REST::unlock_locally( 'authorized_recovery_disconnect' );
                return array(
                    'ok'      => true,
                    'message' => 'Recovery disconnect authorized! Website disconnected and WordPress plugin unlocked.',
                );
            }

            if ( ! $wp_admin_ok ) {
                $code = wp_remote_retrieve_response_code( $response );
                $err  = is_array( $body ) && ! empty( $body['message'] ) ? $body['message'] : 'Disconnect rejected (HTTP ' . $code . ').';
                ShieldPass_Storage::set_last_error( $err );
                ShieldPass_Storage::log_event( 'site.disconnect_rejected', 'failure', $err );

                return array(
                    'ok'      => false,
                    'message' => $err,
                );
            }
        } elseif ( ! $wp_admin_ok ) {
            $err = 'Could not reach ShieldPax to authorize disconnect: ' . $response->get_error_message();
            ShieldPass_Storage::set_last_error( $err );
            ShieldPass_Storage::log_event( 'site.disconnect_failed', 'failure', $err );
            return array(
                'ok'      => false,
                'message' => $err,
            );
        }

        // Local fallback when WordPress Admin authenticated with their own WP password even if ShieldPax was unreachable or secret drifted
        ShieldPass_REST::unlock_locally( 'Disconnected by WordPress Administrator (' . ( $wp_user ? $wp_user->user_login : 'admin' ) . ').' );
        return array(
            'ok'      => true,
            'message' => 'Unlocked in WordPress via Administrator password verification.',
        );
    }

    /**
     * Lightweight live status check against ShieldPax so removed or disconnected sites unlock immediately
     * when opening WP Admin -> Plugins or Settings -> ShieldPax Connect.
     *
     * @param bool $force Bypass the 10-second check throttle.
     * @return bool True if still verified connected, false if unlocked or not connected.
     */
    public static function verify_live_unlock_if_needed( $force = false ) {
        $settings = ShieldPass_Storage::get_settings();
        $secret   = ShieldPass_Storage::get_site_secret();

        if ( empty( $settings['connected'] ) || empty( $settings['platform_url'] ) || empty( $settings['site_key'] ) || empty( $secret ) ) {
            return false;
        }

        if ( ! $force && get_transient( self::STATUS_TRANSIENT_KEY ) === 'connected' ) {
            return true;
        }

        $path     = '/api/v1/plugin/status';
        $endpoint = rtrim( $settings['platform_url'], '/' ) . $path;
        $raw_body = wp_json_encode(
            array(
                'site_key'       => $settings['site_key'],
                'plugin_version' => SHIELDPASS_CONNECT_VERSION,
            )
        );
        $headers  = ShieldPass_Crypto::build_request_headers(
            $settings['site_key'],
            $secret,
            'POST',
            $path,
            $raw_body
        );

        $response = wp_remote_post(
            $endpoint,
            array(
                'timeout'   => 4,
                'sslverify' => self::platform_sslverify( $settings ),
                'headers'   => $headers,
                'body'      => $raw_body,
            )
        );

        if ( is_wp_error( $response ) ) {
            return true;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( self::handle_remote_unlock_response( $settings, $secret, $body ) ) {
            return false;
        }

        if ( $code === 200 ) {
            if ( is_array( $body ) ) {
                ShieldPass_Storage::apply_remote_branding( $settings, $body );
                ShieldPass_Storage::save_settings( $settings );
            }
            if ( is_array( $body ) && ! empty( $body['wp_security_policy'] ) && is_array( $body['wp_security_policy'] ) ) {
                ShieldPass_Storage::apply_security_policy( $body['wp_security_policy'] );
            }
            set_transient( self::STATUS_TRANSIENT_KEY, 'connected', 10 );
        }

        return true;
    }

    /**
     * Handle a signed remote disconnect/unlock command returned from the platform.
     *
     * @param array<string, mixed> $settings
     * @param string               $secret
     * @param mixed                $data
     * @return bool
     */
    public static function handle_remote_unlock_response( array $settings, $secret, $data ) {
        if ( ! is_array( $data ) || ( $data['action'] ?? '' ) !== 'unlock' ) {
            return false;
        }

        $site_key   = $settings['site_key'] ?? '';
        $ts         = $data['ts'] ?? '';
        $unlock_sig = $data['unlock_sig'] ?? '';

        if ( ! ShieldPass_Crypto::verify_unlock_signature( $site_key, $secret, $ts, $unlock_sig ) ) {
            return false;
        }

        ShieldPass_REST::unlock_locally( 'remote_platform_unlock' );
        return true;
    }
}
