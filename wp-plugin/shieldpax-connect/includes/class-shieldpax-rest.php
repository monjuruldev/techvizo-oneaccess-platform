<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ShieldPass_REST {

    public function register() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
        add_action( 'init', array( $this, 'handle_query_api_fallback' ), 0 );
        add_action( 'wp_ajax_shieldpass_api', array( $this, 'handle_admin_ajax_api_fallback' ) );
        add_action( 'wp_ajax_nopriv_shieldpass_api', array( $this, 'handle_admin_ajax_api_fallback' ) );
    }

    /**
     * Admin-AJAX fallback (`/wp-admin/admin-ajax.php?action=shieldpass_api&endpoint=disconnect`)
     * for WAFs or cache layers that block `/wp-json/` and home query parameters.
     */
    public function handle_admin_ajax_api_fallback() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $endpoint = isset( $_REQUEST['endpoint'] ) ? sanitize_key( wp_unslash( $_REQUEST['endpoint'] ) ) : '';
        if ( $endpoint === '' ) {
            wp_send_json( array( 'message' => 'Missing ShieldPax endpoint parameter.' ), 400 );
        }

        $this->dispatch_fallback_endpoint( $endpoint );
    }

    /**
     * Query-string API fallback (`POST /?shieldpass_api=disconnect` etc.) for sites using Plain Permalinks
     * or security plugins/WAF rules that block unauthenticated POST requests to `/wp-json/`.
     */
    public function handle_query_api_fallback() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! isset( $_GET['shieldpass_api'] ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $endpoint = sanitize_key( wp_unslash( $_GET['shieldpass_api'] ) );
        $this->dispatch_fallback_endpoint( $endpoint );
    }

    /**
     * Authenticate and dispatch a fallback ShieldPax API endpoint with no-cache headers.
     *
     * @param string $endpoint
     */
    private function dispatch_fallback_endpoint( $endpoint ) {
        if ( function_exists( 'nocache_headers' ) ) {
            nocache_headers();
        }
        if ( ! headers_sent() ) {
            header( 'X-LiteSpeed-Cache-Control: no-cache' );
        }

        $routes = array(
            'verify'             => array( 'method' => array( $this, 'handle_verify' ), 'allow_http' => false ),
            'health'             => array( 'method' => array( $this, 'handle_health' ), 'allow_http' => false ),
            'revoke'             => array( 'method' => array( $this, 'handle_revoke' ), 'allow_http' => true ),
            'restore'            => array( 'method' => array( $this, 'handle_restore' ), 'allow_http' => false ),
            'rotate-secret'      => array( 'method' => array( $this, 'handle_rotate_secret' ), 'allow_http' => true ),
            'rotate-wp-password' => array( 'method' => array( $this, 'handle_rotate_wp_password' ), 'allow_http' => false ),
            'provision-user'     => array( 'method' => array( $this, 'handle_provision_user' ), 'allow_http' => false ),
            'disconnect'         => array( 'method' => array( $this, 'handle_disconnect' ), 'allow_http' => true ),
        );

        if ( ! isset( $routes[ $endpoint ] ) ) {
            wp_send_json( array( 'message' => 'Unknown ShieldPax API endpoint.' ), 404 );
        }

        $method    = strtoupper( $_SERVER['REQUEST_METHOD'] ?? 'GET' );
        $raw_body  = file_get_contents( 'php://input' );
        $site_key  = isset( $_SERVER['HTTP_X_SHIELDPASS_SITE_KEY'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SHIELDPASS_SITE_KEY'] ) ) : '';
        $timestamp = isset( $_SERVER['HTTP_X_SHIELDPASS_TIMESTAMP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SHIELDPASS_TIMESTAMP'] ) ) : '';
        $nonce     = isset( $_SERVER['HTTP_X_SHIELDPASS_NONCE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SHIELDPASS_NONCE'] ) ) : '';
        $signature = isset( $_SERVER['HTTP_X_SHIELDPASS_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SHIELDPASS_SIGNATURE'] ) ) : '';

        $verified = ShieldPass_Crypto::verify_raw_rest_request(
            $method,
            '/wp-json/shieldpass/v1/' . $endpoint,
            $site_key,
            $timestamp,
            $nonce,
            $signature,
            is_string( $raw_body ) ? $raw_body : '',
            $routes[ $endpoint ]['allow_http']
        );

        if ( is_wp_error( $verified ) ) {
            $err_data = $verified->get_error_data();
            $status   = is_array( $err_data ) && ! empty( $err_data['status'] ) ? (int) $err_data['status'] : 401;
            wp_send_json( array( 'code' => $verified->get_error_code(), 'message' => $verified->get_error_message() ), $status );
        }

        $req = new WP_REST_Request( $method, '/shieldpass/v1/' . $endpoint );
        $req->set_body( is_string( $raw_body ) ? $raw_body : '' );
        $req->set_header( 'Content-Type', 'application/json' );

        $resp = call_user_func( $routes[ $endpoint ]['method'], $req );
        if ( $resp instanceof WP_REST_Response ) {
            wp_send_json( $resp->get_data(), $resp->get_status() );
        }

        wp_send_json( $resp, 200 );
    }

    public function register_routes() {
        $namespace = 'shieldpass/v1';

        register_rest_route(
            $namespace,
            '/verify',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'handle_verify' ),
                'permission_callback' => function ( WP_REST_Request $req ) {
                    return ShieldPass_Crypto::verify_rest_request( $req, '/wp-json/shieldpass/v1/verify' );
                },
            )
        );

        register_rest_route(
            $namespace,
            '/health',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'handle_health' ),
                'permission_callback' => function ( WP_REST_Request $req ) {
                    return ShieldPass_Crypto::verify_rest_request( $req, '/wp-json/shieldpass/v1/health' );
                },
            )
        );

        register_rest_route(
            $namespace,
            '/revoke',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'handle_revoke' ),
                'permission_callback' => function ( WP_REST_Request $req ) {
                    return ShieldPass_Crypto::verify_rest_request( $req, '/wp-json/shieldpass/v1/revoke', true );
                },
            )
        );

        register_rest_route(
            $namespace,
            '/restore',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'handle_restore' ),
                'permission_callback' => function ( WP_REST_Request $req ) {
                    return ShieldPass_Crypto::verify_rest_request( $req, '/wp-json/shieldpass/v1/restore' );
                },
            )
        );

        register_rest_route(
            $namespace,
            '/rotate-secret',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'handle_rotate_secret' ),
                'permission_callback' => function ( WP_REST_Request $req ) {
                    return ShieldPass_Crypto::verify_rest_request( $req, '/wp-json/shieldpass/v1/rotate-secret', true );
                },
            )
        );

        register_rest_route(
            $namespace,
            '/rotate-wp-password',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'handle_rotate_wp_password' ),
                'permission_callback' => function ( WP_REST_Request $req ) {
                    return ShieldPass_Crypto::verify_rest_request( $req, '/wp-json/shieldpass/v1/rotate-wp-password' );
                },
            )
        );

        register_rest_route(
            $namespace,
            '/provision-user',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'handle_provision_user' ),
                'permission_callback' => function ( WP_REST_Request $req ) {
                    return ShieldPass_Crypto::verify_rest_request( $req, '/wp-json/shieldpass/v1/provision-user' );
                },
            )
        );

        register_rest_route(
            $namespace,
            '/disconnect',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'handle_disconnect' ),
                'permission_callback' => function ( WP_REST_Request $req ) {
                    return ShieldPass_Crypto::verify_rest_request( $req, '/wp-json/shieldpass/v1/disconnect', true );
                },
            )
        );
    }

    public function handle_verify( WP_REST_Request $request ) {
        $params   = $request->get_json_params();
        $settings = ShieldPass_Storage::get_settings();

        if ( ! empty( $params['platform_url'] ) ) {
            $settings['platform_url'] = esc_url_raw( (string) $params['platform_url'] );
        }
        if ( is_array( $params ) ) {
            ShieldPass_Storage::apply_remote_branding( $settings, $params );
        }
        if ( ! empty( $params['callback_confirm_url'] ) ) {
            $settings['confirm_endpoint'] = esc_url_raw( (string) $params['callback_confirm_url'] );
        }

        $settings['connected']         = true;
        $settings['connected_at']      = gmdate( 'c' );
        $settings['last_heartbeat_at'] = gmdate( 'c' );
        ShieldPass_Storage::save_settings( $settings );

        if ( is_array( $params ) && ! empty( $params['wp_security_policy'] ) && is_array( $params['wp_security_policy'] ) ) {
            ShieldPass_Storage::apply_security_policy( $params['wp_security_policy'] );
            ShieldPass_SSO::rotate_due_passwords( false );
        }

        ShieldPass_Storage::log_event( 'site.verified', 'success', 'Verified secure connection with ShieldPax central platform.' );

        return new WP_REST_Response( self::telemetry_payload( 'verified', true ), 200 );
    }

    public function handle_health( WP_REST_Request $request ) {
        $params        = $request->get_json_params();
        $force_refresh = is_array( $params ) && ! empty( $params['force_refresh'] );

        $settings                      = ShieldPass_Storage::get_settings();
        $settings['last_heartbeat_at'] = gmdate( 'c' );
        if ( is_array( $params ) ) {
            ShieldPass_Storage::apply_remote_branding( $settings, $params );
        }
        ShieldPass_Storage::save_settings( $settings );

        if ( is_array( $params ) && ! empty( $params['wp_security_policy'] ) && is_array( $params['wp_security_policy'] ) ) {
            ShieldPass_Storage::apply_security_policy( $params['wp_security_policy'] );
            ShieldPass_SSO::rotate_due_passwords( false );
        }

        return new WP_REST_Response( self::telemetry_payload( 'healthy', $force_refresh ), 200 );
    }

    /**
     * Immediately destroy all WordPress sessions and lock the employee's WordPress account.
     */
    public function handle_revoke( WP_REST_Request $request ) {
        $params         = $request->get_json_params();
        $employee_id    = isset( $params['employee_id'] ) ? absint( $params['employee_id'] ) : 0;
        $employee_email = isset( $params['employee_email'] ) ? sanitize_email( (string) $params['employee_email'] ) : '';
        $reason         = isset( $params['reason'] ) ? sanitize_text_field( (string) $params['reason'] ) : 'revoked';

        $users = array();
        if ( $employee_id > 0 ) {
            $users = get_users(
                array(
                    'meta_key'   => '_shieldpass_employee_id',
                    'meta_value' => (string) $employee_id,
                )
            );
        }

        if ( empty( $users ) && $employee_email !== '' ) {
            $by_email = get_user_by( 'email', $employee_email );
            if ( $by_email && get_user_meta( $by_email->ID, '_shieldpass_managed', true ) === '1' ) {
                $users = array( $by_email );
            }
        }

        $sessions_destroyed = 0;
        $revoked_user_ids   = array();

        foreach ( $users as $wp_user ) {
            $manager = WP_Session_Tokens::get_instance( $wp_user->ID );
            $all     = $manager->get_all();
            $sessions_destroyed += is_array( $all ) ? count( $all ) : 0;
            $manager->destroy_all();

            update_user_meta( $wp_user->ID, '_shieldpass_revoked', '1' );
            $wp_user->set_role( '' );
            $revoked_user_ids[] = $wp_user->ID;
        }

        ShieldPass_Storage::log_event(
            'session.revoked',
            'success',
            'Remote revocation executed (' . $reason . '). Destroyed ' . $sessions_destroyed . ' session(s).',
            array(
                'employee_id'    => $employee_id,
                'employee_email' => $employee_email,
                'wp_user_id'     => ! empty( $revoked_user_ids ) ? $revoked_user_ids[0] : null,
            )
        );

        return new WP_REST_Response(
            array(
                'status'             => 'revoked',
                'sessions_destroyed' => $sessions_destroyed,
                'wp_users_affected'  => count( $revoked_user_ids ),
            ),
            200
        );
    }

    public function handle_restore( WP_REST_Request $request ) {
        $params      = $request->get_json_params();
        $employee_id = isset( $params['employee_id'] ) ? absint( $params['employee_id'] ) : 0;
        $wp_role     = isset( $params['wp_role'] ) ? sanitize_key( (string) $params['wp_role'] ) : 'editor';

        $users = $employee_id > 0
            ? get_users(
                array(
                    'meta_key'   => '_shieldpass_employee_id',
                    'meta_value' => (string) $employee_id,
                )
            )
            : array();

        foreach ( $users as $wp_user ) {
            delete_user_meta( $wp_user->ID, '_shieldpass_revoked' );
            if ( get_role( $wp_role ) ) {
                $wp_user->set_role( $wp_role );
            }
        }

        ShieldPass_Storage::log_event(
            'user.restored',
            'success',
            'Restored managed WordPress account access.',
            array(
                'employee_id' => $employee_id,
                'wp_role'     => $wp_role,
            )
        );

        return new WP_REST_Response( array( 'status' => 'restored', 'affected' => count( $users ) ), 200 );
    }

    /**
     * Rotate the site encryption secret in-place when requested by an authorized Super Administrator,
     * keeping the site seamlessly connected without unlocking or re-pairing.
     */
    public function handle_rotate_secret( WP_REST_Request $request ) {
        $params     = $request->get_json_params();
        $new_secret = is_array( $params ) && isset( $params['new_secret'] ) ? trim( (string) $params['new_secret'] ) : '';

        if ( strlen( $new_secret ) < 32 ) {
            return new WP_REST_Response( array( 'message' => 'Invalid replacement site secret.' ), 422 );
        }

        $settings                      = ShieldPass_Storage::get_settings();
        $settings['connected']         = true;
        $settings['last_heartbeat_at'] = gmdate( 'c' );
        $settings['last_error']        = '';
        $settings['last_error_at']     = '';
        ShieldPass_Storage::set_site_secret( $settings, $new_secret );
        ShieldPass_Storage::save_settings( $settings );

        ShieldPass_Storage::log_event(
            'site.secret_rotated',
            'success',
            'Rotated site encryption secret seamlessly with ShieldPax without disconnecting.'
        );

        return new WP_REST_Response(
            array(
                'status'         => 'rotated',
                'connected'      => true,
                'plugin_version' => SHIELDPASS_CONNECT_VERSION,
            ),
            200
        );
    }

    /**
     * Rotate a specific WordPress user's password on demand (requested by an authorized Super Admin,
     * Server Admin, or Company Admin in ShieldPax) and return the AES-256-GCM encrypted credential.
     */
    public function handle_rotate_wp_password( WP_REST_Request $request ) {
        $params     = $request->get_json_params();
        $wp_user_id = is_array( $params ) && isset( $params['wp_user_id'] ) ? absint( $params['wp_user_id'] ) : 0;
        $actor_mail = is_array( $params ) && ! empty( $params['actor_email'] ) ? sanitize_email( (string) $params['actor_email'] ) : '';

        if ( $wp_user_id <= 0 ) {
            return new WP_REST_Response( array( 'message' => 'A valid WordPress user ID is required.' ), 422 );
        }

        $wp_user = get_user_by( 'id', $wp_user_id );
        if ( ! ( $wp_user instanceof WP_User ) || ! $wp_user->exists() ) {
            return new WP_REST_Response( array( 'message' => 'WordPress user not found.' ), 404 );
        }
        if ( get_user_meta( $wp_user->ID, '_shieldpass_revoked', true ) === '1' ) {
            return new WP_REST_Response( array( 'message' => 'This WordPress account has been revoked.' ), 403 );
        }
        if ( ! ShieldPass_SSO::rotation_connection_ready() ) {
            return new WP_REST_Response( array( 'message' => 'ShieldPax could not verify the connection. The WordPress password was kept.' ), 503 );
        }
        $secret = ShieldPass_Storage::get_site_secret();
        $password = wp_generate_password( 24, true, false );
        if ( ShieldPass_Crypto::encrypt_for_platform( $password, $secret ) === '' ) {
            return new WP_REST_Response( array( 'message' => 'Encrypted vault sync is unavailable. The WordPress password was kept.' ), 503 );
        }

        $ok = ShieldPass_SSO::rotate_user_password_hash( $wp_user->ID, 'manual_rotation', $password );
        if ( ! $ok ) {
            return new WP_REST_Response( array( 'message' => 'Failed to rotate WordPress user password.' ), 500 );
        }

        $exported = ShieldPass_Storage::export_encrypted_wp_credentials( array( $wp_user->ID ) );
        if ( empty( $exported ) ) {
            return new WP_REST_Response( array( 'message' => 'WordPress could not export the rotated password.' ), 500 );
        }

        ShieldPass_Storage::log_event(
            'wp.password_rotated_manual',
            'success',
            'Manually rotated WordPress password for @' . $wp_user->user_login . ( $actor_mail !== '' ? ' by ' . $actor_mail : '' ) . '.',
            array(
                'wp_user_id'     => $wp_user->ID,
                'employee_email' => $actor_mail,
            )
        );

        return new WP_REST_Response(
            array(
                'status'                 => 'rotated',
                'wp_user_id'             => (int) $wp_user->ID,
                'wp_rotated_credentials' => $exported,
            ),
            200
        );
    }

    /**
     * Provision (or update role for) a ShieldPax-managed WordPress user directly from ShieldPax
     * when assigning website access or approving an access request for a role that does not yet exist on the site.
     */
    public function handle_provision_user( WP_REST_Request $request ) {
        $params   = $request->get_json_params();
        $wp_role  = is_array( $params ) && isset( $params['wp_role'] ) ? sanitize_key( (string) $params['wp_role'] ) : '';
        $settings = ShieldPass_Storage::get_settings();

        if ( $wp_role === '' ) {
            return new WP_REST_Response( array( 'message' => 'WordPress role is required.' ), 422 );
        }

        $result = ShieldPass_SSO::provision_managed_user( is_array( $params ) ? $params : array(), $wp_role, $settings );
        if ( is_wp_error( $result ) ) {
            return new WP_REST_Response(
                array(
                    'code'    => $result->get_error_code(),
                    'message' => $result->get_error_message(),
                ),
                422
            );
        }

        /** @var WP_User $wp_user */
        $wp_user = $result['user'];

        return new WP_REST_Response(
            array(
                'status'   => $result['created'] ? 'created' : 'updated',
                'created'  => (bool) $result['created'],
                'wp_user'  => array(
                    'id'           => (int) $wp_user->ID,
                    'user_login'   => (string) $wp_user->user_login,
                    'user_email'   => (string) $wp_user->user_email,
                    'display_name' => (string) ( $wp_user->display_name ?: $wp_user->user_login ),
                    'wp_role'      => $wp_role,
                ),
                'wp_users' => self::collect_wp_users(),
            ),
            200
        );
    }

    /**
     * Unlock the plugin locally when authorized by the ShieldPax central server.
     */
    public static function unlock_locally( $reason = 'Disconnected by ShieldPax Administrator. Plugin deactivation/deletion is now unlocked.' ) {
        $settings                          = ShieldPass_Storage::get_settings();
        $settings['connected']             = false;
        $settings['site_key']              = '';
        $settings['default_wp_user_id']    = 0;
        $settings['default_wp_user_login'] = '';
        $settings['default_wp_role']       = '';
        $settings['last_error']            = '';
        $settings['last_error_at']         = '';
        ShieldPass_Storage::set_site_secret( $settings, '' );
        ShieldPass_Storage::save_settings( $settings );
        wp_clear_scheduled_hook( 'shieldpass_connect_rotate_passwords' );
        delete_transient( ShieldPass_Updater::CACHE_KEY );
        delete_transient( ShieldPass_Updater::STATUS_TRANSIENT_KEY );
        ShieldPass_Updater::clear_wp_update_response();

        ShieldPass_Storage::log_event( 'site.disconnected', 'success', $reason );
    }

    /**
     * Only the central ShieldPax platform (Admin / Super Admin) can invoke signed disconnect,
     * which unlocks plugin deactivation/deletion in WordPress.
     */
    public function handle_disconnect( WP_REST_Request $request ) {
        self::unlock_locally();

        return new WP_REST_Response( array( 'status' => 'disconnected' ), 200 );
    }

    /**
     * Collect live installed plugins, themes, and WordPress core update status.
     *
     * @return array{installed_plugins: array, installed_themes: array, wp_new_version: string|null}
     */
    public static function collect_inventory( $force_refresh = false ) {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        if ( ! function_exists( 'get_core_updates' ) ) {
            require_once ABSPATH . 'wp-admin/includes/update.php';
        }

        if ( $force_refresh ) {
            if ( function_exists( 'wp_update_plugins' ) ) {
                wp_update_plugins();
            }
            if ( function_exists( 'wp_update_themes' ) ) {
                wp_update_themes();
            }
            if ( function_exists( 'wp_version_check' ) ) {
                wp_version_check();
            }
        }

        // Installed Plugins + Update status
        $all_plugins    = get_plugins();
        $plugin_updates = get_site_transient( 'update_plugins' );
        $plugin_resp    = ( is_object( $plugin_updates ) && isset( $plugin_updates->response ) && is_array( $plugin_updates->response ) )
            ? $plugin_updates->response
            : array();

        $installed_plugins = array();
        foreach ( $all_plugins as $plugin_file => $meta ) {
            $update_obj  = isset( $plugin_resp[ $plugin_file ] ) ? $plugin_resp[ $plugin_file ] : null;
            $new_version = ( is_object( $update_obj ) && ! empty( $update_obj->new_version ) ) ? (string) $update_obj->new_version : null;

            $installed_plugins[] = array(
                'slug'             => (string) $plugin_file,
                'name'             => wp_strip_all_tags( (string) ( $meta['Name'] ?? $plugin_file ) ),
                'version'          => (string) ( $meta['Version'] ?? '' ),
                'new_version'      => $new_version,
                'update_available' => $new_version !== null && version_compare( (string) ( $meta['Version'] ?? '0' ), $new_version, '<' ),
                'is_active'        => is_plugin_active( $plugin_file ),
                'author'           => wp_strip_all_tags( (string) ( $meta['Author'] ?? '' ) ),
            );
        }

        // Installed Themes + Update status
        $all_themes    = wp_get_themes();
        $active_slug   = get_stylesheet();
        $theme_updates = get_site_transient( 'update_themes' );
        $theme_resp    = ( is_object( $theme_updates ) && isset( $theme_updates->response ) && is_array( $theme_updates->response ) )
            ? $theme_updates->response
            : array();

        $installed_themes = array();
        foreach ( $all_themes as $slug => $theme_obj ) {
            $version     = (string) $theme_obj->get( 'Version' );
            $new_version = ( isset( $theme_resp[ $slug ] ) && is_array( $theme_resp[ $slug ] ) && ! empty( $theme_resp[ $slug ]['new_version'] ) )
                ? (string) $theme_resp[ $slug ]['new_version']
                : null;

            $installed_themes[] = array(
                'slug'             => (string) $slug,
                'name'             => wp_strip_all_tags( (string) $theme_obj->get( 'Name' ) ),
                'version'          => $version,
                'new_version'      => $new_version,
                'update_available' => $new_version !== null && version_compare( $version ?: '0', $new_version, '<' ),
                'is_active'        => ( (string) $slug === (string) $active_slug ),
                'author'           => wp_strip_all_tags( (string) $theme_obj->get( 'Author' ) ),
            );
        }

        // WordPress Core Update status
        global $wp_version;
        $wp_new_version = null;
        $core_updates   = get_core_updates( array( 'dismissed' => false ) );
        if ( is_array( $core_updates ) ) {
            foreach ( $core_updates as $upd ) {
                if ( is_object( $upd ) && isset( $upd->response ) && $upd->response === 'upgrade' && ! empty( $upd->current ) ) {
                    if ( version_compare( $wp_version, (string) $upd->current, '<' ) ) {
                        $wp_new_version = (string) $upd->current;
                        break;
                    }
                }
            }
        }

        return array(
            'installed_plugins' => $installed_plugins,
            'installed_themes'  => $installed_themes,
            'wp_new_version'    => $wp_new_version,
        );
    }

    /**
     * Collect existing active WordPress users with their primary role for ShieldPax mapping.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function collect_wp_users() {
        $wp_roles_obj = function_exists( 'wp_roles' ) ? wp_roles() : null;
        $role_names   = ( $wp_roles_obj && is_array( $wp_roles_obj->role_names ) ) ? $wp_roles_obj->role_names : array();

        $users = get_users(
            array(
                'orderby' => 'ID',
                'order'   => 'ASC',
                'number'  => 500,
            )
        );

        $list = array();
        foreach ( $users as $u ) {
            if ( ! ( $u instanceof WP_User ) ) {
                continue;
            }
            if ( get_user_meta( $u->ID, '_shieldpass_revoked', true ) === '1' ) {
                continue;
            }
            $roles   = is_array( $u->roles ) ? array_values( $u->roles ) : array();
            $primary = ! empty( $roles ) ? (string) $roles[0] : 'subscriber';
            $label   = isset( $role_names[ $primary ] ) ? translate_user_role( $role_names[ $primary ] ) : ucfirst( str_replace( '_', ' ', $primary ) );

            $list[] = array(
                'id'                   => (int) $u->ID,
                'user_login'           => (string) $u->user_login,
                'user_email'           => (string) $u->user_email,
                'display_name'         => (string) ( $u->display_name ?: $u->user_login ),
                'wp_role'              => $primary,
                'role_label'           => wp_strip_all_tags( (string) $label ),
                'roles'                => $roles,
                'is_shieldpass_managed' => get_user_meta( $u->ID, '_shieldpass_managed', true ) === '1',
            );
        }

        return $list;
    }

    /**
     * Resolve the default WordPress login user for this site (the connecting user, stored default, or first admin).
     *
     * @param  WP_User|null $preferred
     * @return array<string, mixed>|null
     */
    public static function default_wp_user( $preferred = null ) {
        $user = ( $preferred instanceof WP_User && $preferred->exists() && $preferred->ID > 0 ) ? $preferred : null;

        if ( ! $user ) {
            $settings   = ShieldPass_Storage::get_settings();
            $stored_id  = isset( $settings['default_wp_user_id'] ) ? absint( $settings['default_wp_user_id'] ) : 0;
            if ( $stored_id > 0 ) {
                $candidate = get_user_by( 'id', $stored_id );
                if ( $candidate instanceof WP_User && $candidate->exists() ) {
                    $user = $candidate;
                }
            }
        }

        if ( ! $user && function_exists( 'wp_get_current_user' ) ) {
            $cur = wp_get_current_user();
            if ( $cur instanceof WP_User && $cur->exists() && $cur->ID > 0 ) {
                $user = $cur;
            }
        }

        if ( ! $user ) {
            $admins = get_users(
                array(
                    'role'    => 'administrator',
                    'orderby' => 'ID',
                    'order'   => 'ASC',
                    'number'  => 1,
                )
            );
            if ( ! empty( $admins ) && $admins[0] instanceof WP_User ) {
                $user = $admins[0];
            }
        }

        if ( ! $user ) {
            return null;
        }

        $roles   = is_array( $user->roles ) ? array_values( $user->roles ) : array();
        $primary = ! empty( $roles ) ? (string) $roles[0] : 'administrator';

        return array(
            'id'           => (int) $user->ID,
            'user_login'   => (string) $user->user_login,
            'user_email'   => (string) $user->user_email,
            'display_name' => (string) ( $user->display_name ?: $user->user_login ),
            'wp_role'      => $primary,
        );
    }

    public static function telemetry_payload( $status, $force_refresh = false ) {
        global $wp_version;

        $managed_count = count(
            get_users(
                array(
                    'meta_key' => '_shieldpass_employee_id',
                    'fields'   => 'ID',
                )
            )
        );

        $inventory = self::collect_inventory( $force_refresh );

        return array(
            'status'            => $status,
            'wp_version'        => $wp_version,
            'wp_new_version'    => $inventory['wp_new_version'],
            'php_version'       => PHP_VERSION,
            'plugin_version'    => SHIELDPASS_CONNECT_VERSION,
            'woocommerce'       => class_exists( 'WooCommerce' ),
            'is_https'          => ShieldPass_Crypto::is_https_request(),
            'managed_users'     => $managed_count,
            'wp_users'          => self::collect_wp_users(),
            'default_wp_user'   => self::default_wp_user(),
            'installed_plugins'      => $inventory['installed_plugins'],
            'installed_themes'       => $inventory['installed_themes'],
            'recent_logs'            => ShieldPass_Storage::export_recent_logs( 50 ),
            'wp_security_policy'     => ShieldPass_Storage::get_security_policy(),
            'wp_rotated_credentials' => ShieldPass_Storage::export_encrypted_wp_credentials(),
            'server_time'            => time(),
        );
    }
}
