<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class OneAccess_REST {

    public function register() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    public function register_routes() {
        $namespace = 'oneaccess/v1';

        register_rest_route(
            $namespace,
            '/verify',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'handle_verify' ),
                'permission_callback' => function ( WP_REST_Request $req ) {
                    return OneAccess_Crypto::verify_rest_request( $req, '/wp-json/oneaccess/v1/verify' );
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
                    return OneAccess_Crypto::verify_rest_request( $req, '/wp-json/oneaccess/v1/health' );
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
                    return OneAccess_Crypto::verify_rest_request( $req, '/wp-json/oneaccess/v1/revoke' );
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
                    return OneAccess_Crypto::verify_rest_request( $req, '/wp-json/oneaccess/v1/restore' );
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
                    return OneAccess_Crypto::verify_rest_request( $req, '/wp-json/oneaccess/v1/disconnect' );
                },
            )
        );
    }

    public function handle_verify( WP_REST_Request $request ) {
        $params   = $request->get_json_params();
        $settings = OneAccess_Storage::get_settings();

        if ( ! empty( $params['platform_url'] ) ) {
            $settings['platform_url'] = esc_url_raw( (string) $params['platform_url'] );
        }
        if ( ! empty( $params['platform_name'] ) ) {
            $settings['platform_name'] = sanitize_text_field( (string) $params['platform_name'] );
        }
        if ( ! empty( $params['callback_confirm_url'] ) ) {
            $settings['confirm_endpoint'] = esc_url_raw( (string) $params['callback_confirm_url'] );
        }

        $settings['connected']         = true;
        $settings['connected_at']      = gmdate( 'c' );
        $settings['last_heartbeat_at'] = gmdate( 'c' );
        OneAccess_Storage::save_settings( $settings );

        OneAccess_Storage::log_event( 'site.verified', 'success', 'Verified secure connection with OneAccess central platform.' );

        return new WP_REST_Response( self::telemetry_payload( 'verified', true ), 200 );
    }

    public function handle_health( WP_REST_Request $request ) {
        $params        = $request->get_json_params();
        $force_refresh = is_array( $params ) && ! empty( $params['force_refresh'] );

        $settings                      = OneAccess_Storage::get_settings();
        $settings['last_heartbeat_at'] = gmdate( 'c' );
        OneAccess_Storage::save_settings( $settings );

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
                    'meta_key'   => '_oneaccess_employee_id',
                    'meta_value' => (string) $employee_id,
                )
            );
        }

        if ( empty( $users ) && $employee_email !== '' ) {
            $by_email = get_user_by( 'email', $employee_email );
            if ( $by_email && get_user_meta( $by_email->ID, '_oneaccess_managed', true ) === '1' ) {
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

            update_user_meta( $wp_user->ID, '_oneaccess_revoked', '1' );
            $wp_user->set_role( '' );
            $revoked_user_ids[] = $wp_user->ID;
        }

        OneAccess_Storage::log_event(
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
                    'meta_key'   => '_oneaccess_employee_id',
                    'meta_value' => (string) $employee_id,
                )
            )
            : array();

        foreach ( $users as $wp_user ) {
            delete_user_meta( $wp_user->ID, '_oneaccess_revoked' );
            if ( get_role( $wp_role ) ) {
                $wp_user->set_role( $wp_role );
            }
        }

        OneAccess_Storage::log_event(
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
     * Only the central OneAccess platform (Admin / Super Admin) can invoke signed disconnect,
     * which unlocks plugin deactivation/deletion in WordPress.
     */
    public function handle_disconnect( WP_REST_Request $request ) {
        $settings              = OneAccess_Storage::get_settings();
        $settings['connected'] = false;
        OneAccess_Storage::set_site_secret( $settings, '' );
        OneAccess_Storage::save_settings( $settings );
        delete_transient( OneAccess_Updater::CACHE_KEY );

        OneAccess_Storage::log_event( 'site.disconnected', 'success', 'Disconnected by OneAccess Administrator. Plugin deactivation/deletion is now unlocked.' );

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

    public static function telemetry_payload( $status, $force_refresh = false ) {
        global $wp_version;

        $managed_count = count(
            get_users(
                array(
                    'meta_key' => '_oneaccess_employee_id',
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
            'plugin_version'    => ONEACCESS_CONNECT_VERSION,
            'woocommerce'       => class_exists( 'WooCommerce' ),
            'is_https'          => is_ssl(),
            'managed_users'     => $managed_count,
            'installed_plugins' => $inventory['installed_plugins'],
            'installed_themes'  => $inventory['installed_themes'],
            'recent_logs'       => OneAccess_Storage::export_recent_logs( 50 ),
            'server_time'       => time(),
        );
    }
}
