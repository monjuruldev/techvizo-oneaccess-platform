<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Captures key WordPress site activities and syncs all local audit logs
 * securely to the central ShieldPax platform over HMAC-signed HTTPS.
 */
class ShieldPass_Activity {

    /**
     * Whether new local logs were recorded during this request and need syncing on shutdown.
     *
     * @var bool
     */
    private static $dirty = false;

    /**
     * Re-entrancy guard while pushing logs.
     *
     * @var bool
     */
    private static $syncing = false;

    /**
     * Track post types ignored for transition_post_status to avoid noisy internal logs.
     *
     * @var array<int, string>
     */
    private static $ignored_post_types = array(
        'revision',
        'nav_menu_item',
        'custom_css',
        'customize_changeset',
        'oembed_cache',
        'user_request',
        'wp_block',
        'wp_template',
        'wp_template_part',
        'wp_global_styles',
        'wp_navigation',
        'scheduled-action',
    );

    /**
     * Sensitive WordPress options monitored for changes.
     *
     * @var array<int, string>
     */
    private static $watched_options = array(
        'siteurl',
        'home',
        'admin_email',
        'users_can_register',
        'default_role',
        'blogname',
    );

    public function register() {
        // Authentication events
        add_action( 'wp_login', array( $this, 'on_wp_login' ), 20, 2 );
        add_action( 'wp_login_failed', array( $this, 'on_wp_login_failed' ), 20, 2 );
        add_action( 'wp_logout', array( $this, 'on_wp_logout' ), 20, 1 );

        // Plugin & theme lifecycle events
        add_action( 'activated_plugin', array( $this, 'on_plugin_activated' ), 20, 2 );
        add_action( 'deactivated_plugin', array( $this, 'on_plugin_deactivated' ), 20, 2 );
        add_action( 'switch_theme', array( $this, 'on_switch_theme' ), 20, 3 );
        add_action( 'upgrader_process_complete', array( $this, 'on_upgrader_complete' ), 20, 2 );

        // User management events
        add_action( 'user_register', array( $this, 'on_user_register' ), 20, 1 );
        add_action( 'deleted_user', array( $this, 'on_user_deleted' ), 20, 3 );
        add_action( 'set_user_role', array( $this, 'on_set_user_role' ), 20, 3 );

        // Content events (posts, pages, WooCommerce products, etc.)
        add_action( 'transition_post_status', array( $this, 'on_transition_post_status' ), 20, 3 );

        // Critical WordPress option changes
        add_action( 'updated_option', array( $this, 'on_option_updated' ), 20, 3 );

        // Push batched unsynced logs cleanly once at request shutdown
        add_action( 'shutdown', array( __CLASS__, 'flush_unsynced_logs' ), 99 );
    }

    /**
     * Mark that a new local log was recorded so shutdown pushes it to ShieldPax.
     */
    public static function mark_dirty( $event = '' ) {
        if ( self::$syncing ) {
            return;
        }

        // Skip auto-push for connection failure noise when not yet connected
        if ( in_array( $event, array( 'site.connect_failed', 'site.heartbeat_failed' ), true ) ) {
            return;
        }

        self::$dirty = true;
    }

    /**
     * Push any unsynced local audit logs to ShieldPax POST /api/v1/plugin/sync-logs.
     *
     * @return bool
     */
    public static function flush_unsynced_logs( $force = false, $through_id = PHP_INT_MAX ) {
        if ( self::$syncing || ( ! $force && ! self::$dirty ) ) {
            return false;
        }

        $settings = ShieldPass_Storage::get_settings();
        $secret   = ShieldPass_Storage::get_site_secret();

        if ( empty( $settings['connected'] ) || empty( $settings['platform_url'] ) || empty( $settings['site_key'] ) || $secret === '' ) {
            return false;
        }

        $after_id = isset( $settings['last_synced_log_id'] ) ? absint( $settings['last_synced_log_id'] ) : 0;
        $logs     = ShieldPass_Storage::unsynced_logs( $after_id, 50, $through_id );

        if ( empty( $logs ) ) {
            self::$dirty = false;
            return true;
        }

        self::$syncing = true;

        $path     = '/api/v1/plugin/sync-logs';
        $endpoint = rtrim( $settings['platform_url'], '/' ) . $path;
        $raw_body = wp_json_encode( array( 'logs' => $logs ) );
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
                'blocking'  => true,
                'sslverify' => ShieldPass_Updater::platform_sslverify( $settings ),
                'headers'   => $headers,
                'body'      => $raw_body,
            )
        );

        $ok = false;
        $result = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_wp_error( $response ) && (int) wp_remote_retrieve_response_code( $response ) === 200
            && ( $result['status'] ?? '' ) === 'synced' ) {
            $max_id = $after_id;
            foreach ( $logs as $entry ) {
                if ( isset( $entry['id'] ) && (int) $entry['id'] > $max_id ) {
                    $max_id = (int) $entry['id'];
                }
            }
            $settings = ShieldPass_Storage::get_settings();
            $settings['last_synced_log_id'] = max( $max_id, absint( $settings['last_synced_log_id'] ?? 0 ) );
            if ( ! empty( $settings['last_error'] ) && strpos( (string) $settings['last_error'], 'Activity log sync' ) === 0 ) {
                $settings['last_error']    = '';
                $settings['last_error_at'] = '';
            }
            ShieldPass_Storage::save_settings( $settings );
            self::$dirty = false;
            $ok          = true;
        } elseif ( ! is_wp_error( $response ) && ShieldPass_Updater::handle_remote_unlock_response( $settings, $secret, $result ) ) {
            self::$dirty = false;
        } else {
            $err_msg = is_wp_error( $response )
                ? $response->get_error_message()
                : ( 'HTTP ' . (int) wp_remote_retrieve_response_code( $response ) );
            ShieldPass_Storage::set_last_error( 'Activity log sync failed: ' . $err_msg );
        }

        self::$syncing = false;
        return $ok;
    }

    public function on_wp_login( $user_login, $user ) {
        if ( class_exists( 'ShieldPass_SSO' ) && ShieldPass_SSO::$in_sso_login ) {
            return;
        }

        $ctx = self::user_context( $user instanceof WP_User ? $user : null );
        ShieldPass_Storage::log_event(
            'wp.user_login',
            'success',
            'Native WordPress login by user ' . sanitize_text_field( (string) $user_login ) . '.',
            $ctx
        );
    }

    public function on_wp_login_failed( $username, $error = null ) {
        $reason = ( is_wp_error( $error ) && $error->get_error_code() ) ? ' (' . $error->get_error_code() . ')' : '';
        $uname  = sanitize_text_field( (string) $username );
        ShieldPass_Storage::log_event(
            'wp.login_failed',
            'failure',
            'Failed WordPress login attempt for "' . $uname . '"' . $reason . '.',
            array(
                'employee_email' => is_email( $uname ) ? $uname : null,
            )
        );
    }

    public function on_wp_logout( $user_id = 0 ) {
        $user = $user_id ? get_user_by( 'id', absint( $user_id ) ) : wp_get_current_user();
        $ctx  = self::user_context( $user instanceof WP_User && $user->ID > 0 ? $user : null );
        $name = ( $user instanceof WP_User && $user->ID > 0 ) ? $user->user_login : 'unknown';

        ShieldPass_Storage::log_event(
            'wp.user_logout',
            'success',
            'WordPress user ' . $name . ' signed out.',
            $ctx
        );
    }

    public function on_plugin_activated( $plugin, $network_wide = false ) {
        $label = self::plugin_label( $plugin );
        ShieldPass_Storage::log_event(
            'wp.plugin_activated',
            'success',
            'Activated WordPress plugin: ' . $label . ( $network_wide ? ' (network-wide)' : '' ) . '.',
            self::current_actor_context()
        );
    }

    public function on_plugin_deactivated( $plugin, $network_wide = false ) {
        $label = self::plugin_label( $plugin );
        ShieldPass_Storage::log_event(
            'wp.plugin_deactivated',
            'success',
            'Deactivated WordPress plugin: ' . $label . ( $network_wide ? ' (network-wide)' : '' ) . '.',
            self::current_actor_context()
        );
    }

    public function on_switch_theme( $new_name, $new_theme = null, $old_theme = null ) {
        $old_name = ( $old_theme instanceof WP_Theme ) ? $old_theme->get( 'Name' ) : '';
        $msg      = $old_name !== ''
            ? 'Switched WordPress theme from "' . $old_name . '" to "' . $new_name . '".'
            : 'Switched WordPress theme to "' . $new_name . '".';

        ShieldPass_Storage::log_event(
            'wp.theme_switched',
            'success',
            $msg,
            self::current_actor_context()
        );
    }

    public function on_upgrader_complete( $upgrader, $options ) {
        if ( ! is_array( $options ) || empty( $options['type'] ) || empty( $options['action'] ) ) {
            return;
        }

        $type   = sanitize_key( (string) $options['type'] );
        $action = sanitize_key( (string) $options['action'] );
        $ctx    = self::current_actor_context();

        if ( $type === 'plugin' ) {
            $items = array();
            if ( ! empty( $options['plugins'] ) && is_array( $options['plugins'] ) ) {
                foreach ( $options['plugins'] as $p ) {
                    $items[] = self::plugin_label( $p );
                }
            } elseif ( ! empty( $options['plugin'] ) ) {
                $items[] = self::plugin_label( $options['plugin'] );
            }
            $list  = ! empty( $items ) ? implode( ', ', array_slice( $items, 0, 10 ) ) : 'plugin';
            $event = $action === 'install' ? 'wp.plugin_installed' : 'wp.plugin_updated';
            $verb  = $action === 'install' ? 'Installed' : 'Updated';

            ShieldPass_Storage::log_event( $event, 'success', $verb . ' WordPress plugin(s): ' . $list . '.', $ctx );
        } elseif ( $type === 'theme' ) {
            $themes = ! empty( $options['themes'] ) && is_array( $options['themes'] ) ? implode( ', ', array_slice( $options['themes'], 0, 10 ) ) : 'theme';
            $event  = $action === 'install' ? 'wp.theme_installed' : 'wp.theme_updated';
            $verb   = $action === 'install' ? 'Installed' : 'Updated';

            ShieldPass_Storage::log_event( $event, 'success', $verb . ' WordPress theme(s): ' . $themes . '.', $ctx );
        } elseif ( $type === 'core' ) {
            global $wp_version;
            ShieldPass_Storage::log_event(
                'wp.core_updated',
                'success',
                'Updated WordPress core (current version: ' . $wp_version . ').',
                $ctx
            );
        }
    }

    public function on_user_register( $user_id ) {
        if ( class_exists( 'ShieldPass_SSO' ) && ShieldPass_SSO::$in_sso_login ) {
            return;
        }

        $created = get_user_by( 'id', absint( $user_id ) );
        $label   = $created ? ( $created->user_login . ' <' . $created->user_email . '>' ) : ( 'User #' . absint( $user_id ) );
        $roles   = ( $created && is_array( $created->roles ) ) ? implode( ', ', $created->roles ) : 'none';

        ShieldPass_Storage::log_event(
            'wp.user_created',
            'success',
            'Created WordPress user ' . $label . ' (role: ' . $roles . ').',
            self::current_actor_context()
        );
    }

    public function on_user_deleted( $user_id, $reassign = null, $user = null ) {
        $label = ( $user instanceof WP_User )
            ? ( $user->user_login . ' <' . $user->user_email . '>' )
            : ( 'User #' . absint( $user_id ) );

        ShieldPass_Storage::log_event(
            'wp.user_deleted',
            'success',
            'Deleted WordPress user ' . $label . '.',
            self::current_actor_context()
        );
    }

    public function on_set_user_role( $user_id, $role, $old_roles ) {
        if ( class_exists( 'ShieldPass_SSO' ) && ShieldPass_SSO::$in_sso_login ) {
            return;
        }
        // Ignore initial role assignment during brand-new user creation or internal revocation
        if ( empty( $old_roles ) || $role === '' ) {
            return;
        }

        $target   = get_user_by( 'id', absint( $user_id ) );
        $label    = $target ? $target->user_login : ( 'User #' . absint( $user_id ) );
        $previous = is_array( $old_roles ) ? implode( ', ', $old_roles ) : 'none';

        ShieldPass_Storage::log_event(
            'wp.user_role_changed',
            'success',
            'Changed WordPress role for ' . $label . ' from "' . $previous . '" to "' . sanitize_key( (string) $role ) . '".',
            self::current_actor_context()
        );
    }

    public function on_transition_post_status( $new_status, $old_status, $post ) {
        if ( ! ( $post instanceof WP_Post ) ) {
            return;
        }
        if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
            return;
        }
        if ( in_array( $post->post_type, self::$ignored_post_types, true ) ) {
            return;
        }
        if ( in_array( $new_status, array( 'auto-draft', 'inherit' ), true ) ) {
            return;
        }

        $title     = $post->post_title !== '' ? wp_strip_all_tags( $post->post_title ) : ( '#' . $post->ID );
        $type_obj  = get_post_type_object( $post->post_type );
        $type_name = ( $type_obj && ! empty( $type_obj->labels->singular_name ) ) ? $type_obj->labels->singular_name : $post->post_type;
        $ctx       = self::current_actor_context();

        if ( $new_status === 'publish' && $old_status !== 'publish' ) {
            ShieldPass_Storage::log_event(
                'wp.post_published',
                'success',
                'Published ' . $type_name . ': "' . $title . '" (ID #' . $post->ID . ').',
                $ctx
            );
        } elseif ( $new_status === 'publish' && $old_status === 'publish' ) {
            ShieldPass_Storage::log_event(
                'wp.post_updated',
                'success',
                'Updated published ' . $type_name . ': "' . $title . '" (ID #' . $post->ID . ').',
                $ctx
            );
        } elseif ( $new_status === 'trash' && $old_status !== 'trash' ) {
            ShieldPass_Storage::log_event(
                'wp.post_trashed',
                'success',
                'Moved ' . $type_name . ' to trash: "' . $title . '" (ID #' . $post->ID . ').',
                $ctx
            );
        } elseif ( $old_status === 'publish' && $new_status !== 'publish' ) {
            ShieldPass_Storage::log_event(
                'wp.post_unpublished',
                'success',
                'Unpublished ' . $type_name . ': "' . $title . '" (' . $old_status . ' -> ' . $new_status . ').',
                $ctx
            );
        }
    }

    public function on_option_updated( $option, $old_value, $value ) {
        if ( ! in_array( (string) $option, self::$watched_options, true ) ) {
            return;
        }
        if ( $old_value === $value ) {
            return;
        }

        $new_display = is_scalar( $value ) ? (string) $value : wp_json_encode( $value );
        ShieldPass_Storage::log_event(
            'wp.settings_changed',
            'success',
            'Updated WordPress setting "' . sanitize_key( (string) $option ) . '" to "' . substr( $new_display, 0, 120 ) . '".',
            self::current_actor_context()
        );
    }

    /**
     * Extract actor context for the currently signed-in WordPress user.
     *
     * @return array<string, mixed>
     */
    private static function current_actor_context() {
        $user = wp_get_current_user();
        if ( ! ( $user instanceof WP_User ) || $user->ID <= 0 ) {
            return array();
        }

        return self::user_context( $user );
    }

    /**
     * @param WP_User|null $user
     * @return array<string, mixed>
     */
    private static function user_context( $user ) {
        if ( ! ( $user instanceof WP_User ) || $user->ID <= 0 ) {
            return array();
        }

        $emp_id = get_user_meta( $user->ID, '_shieldpass_employee_id', true );
        $role   = ( is_array( $user->roles ) && ! empty( $user->roles ) ) ? (string) reset( $user->roles ) : null;

        $ctx = array(
            'wp_user_id'     => $user->ID,
            'employee_email' => $user->user_email,
            'wp_role'        => $role,
        );

        if ( $emp_id !== '' && is_numeric( $emp_id ) ) {
            $ctx['employee_id'] = absint( $emp_id );
        }

        return $ctx;
    }

    private static function plugin_label( $plugin_file ) {
        $plugin_file = (string) $plugin_file;
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $all = get_plugins();
        if ( isset( $all[ $plugin_file ]['Name'] ) && $all[ $plugin_file ]['Name'] !== '' ) {
            return wp_strip_all_tags( (string) $all[ $plugin_file ]['Name'] );
        }

        return $plugin_file;
    }
}
