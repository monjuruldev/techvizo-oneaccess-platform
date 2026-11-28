<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ShieldPass_SSO {

    /**
     * Guard flag so ShieldPass_Activity does not duplicate-log SSO logins on wp_login.
     *
     * @var bool
     */
    public static $in_sso_login = false;

    /**
     * Guard flag so ShieldPax's own signed role provisioning / password rotation bypasses the WP User Lock.
     *
     * @var bool
     */
    public static $in_internal_user_op = false;

    /**
     * Active ephemeral auth cookie TTL (seconds) during an SSO callback with Session Destroyer enabled.
     *
     * @var int|null
     */
    private static $ephemeral_cookie_ttl = null;

    /**
     * Captures the newly issued WP_Session_Tokens token created by wp_set_auth_cookie() during SSO login.
     *
     * @var string
     */
    private static $last_sso_session_token = '';

    /**
     * WP user IDs whose passwords were rotated in this request and should sync to ShieldPax on shutdown.
     *
     * @var array<int, int>
     */
    private static $dirty_credential_user_ids = array();
    private static $rotation_connection = array();

    public function register() {
        // Intercept POST /?shieldpass_sso=callback before template rendering
        add_action( 'init', array( $this, 'handle_sso_callback' ), 1 );

        // Enforce strict expiry for ephemeral ShieldPax login sessions
        add_action( 'init', array( $this, 'enforce_ephemeral_session_expiry' ), 5 );

        // Cap auth cookie expiration & capture session token during SSO ephemeral logins
        add_filter( 'auth_cookie_expiration', array( $this, 'filter_ephemeral_cookie_expiration' ), 999, 3 );
        add_action( 'set_logged_in_cookie', array( $this, 'capture_sso_session_token' ), 10, 1 );

        // Destroy ephemeral session credentials & rotate WP password hash on logout
        add_action( 'wp_logout', array( $this, 'handle_ephemeral_logout' ), 10, 1 );

        // Sync any background-rotated encrypted credentials to ShieldPax cleanly at shutdown
        add_action( 'shutdown', array( __CLASS__, 'flush_rotated_credentials_to_platform' ), 98 );

        // Block direct access to wp-login.php when enabled in ShieldPax security policy
        add_action( 'login_init', array( $this, 'guard_wp_login_page' ), 1 );

        // Block WordPress user creation, editing, deletion, and customization when locked by ShieldPax global/company policy
        add_filter( 'map_meta_cap', array( $this, 'guard_wp_user_capabilities' ), 999, 4 );
        add_action( 'load-user-new.php', array( $this, 'guard_wp_user_admin_screens' ), 1 );
        add_action( 'load-user-edit.php', array( $this, 'guard_wp_user_admin_screens' ), 1 );
        add_action( 'load-profile.php', array( $this, 'guard_wp_user_admin_screens' ), 1 );
        add_action( 'load-users.php', array( $this, 'guard_wp_users_list_mutations' ), 1 );
        add_action( 'admin_menu', array( $this, 'hide_locked_wp_user_submenus' ), 999 );
        add_filter( 'rest_pre_dispatch', array( $this, 'guard_wp_users_rest_api' ), 10, 3 );
        add_filter( 'show_password_fields', array( $this, 'guard_wp_password_fields' ), 999 );

        // Block native WordPress password login & password reset for revoked/managed ShieldPax accounts
        add_filter( 'authenticate', array( $this, 'guard_managed_account_login' ), 30, 3 );
        add_filter( 'allow_password_reset', array( $this, 'block_managed_password_reset' ), 10, 2 );
    }

    /**
     * Returns true when WordPress user creation, editing, and customization is currently locked by ShieldPax policy.
     */
    public static function is_wp_user_management_locked() {
        if ( self::$in_internal_user_op || self::$in_sso_login ) {
            return false;
        }
        if ( defined( 'SHIELDPASS_BYPASS_USER_LOCK' ) && SHIELDPASS_BYPASS_USER_LOCK ) {
            return false;
        }
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            return false;
        }

        $settings = ShieldPass_Storage::get_settings();
        if ( empty( $settings['connected'] ) ) {
            return false;
        }

        $policy = ShieldPass_Storage::get_security_policy();

        return ! empty( $policy['block_wp_user_management'] );
    }

    /**
     * Deny WordPress user creation, editing, role promotion, and deletion capabilities when locked by ShieldPax.
     *
     * @param array<int, string> $caps
     * @param string             $cap
     * @param int                $user_id
     * @param array<int, mixed>  $args
     * @return array<int, string>
     */
    public function guard_wp_user_capabilities( $caps, $cap, $user_id, $args ) {
        if ( ! self::is_wp_user_management_locked() ) {
            return $caps;
        }

        $blocked_caps = array(
            'create_users',
            'add_users',
            'edit_users',
            'edit_user',
            'delete_users',
            'delete_user',
            'promote_users',
            'promote_user',
            'remove_users',
            'remove_user',
        );

        if ( in_array( (string) $cap, $blocked_caps, true ) ) {
            return array( 'do_not_allow' );
        }

        return $caps;
    }

    /**
     * Hide "Add New User" and "Profile" submenus when WP User Lock is active.
     */
    public function hide_locked_wp_user_submenus() {
        if ( ! self::is_wp_user_management_locked() ) {
            return;
        }
        remove_submenu_page( 'users.php', 'user-new.php' );
        remove_submenu_page( 'users.php', 'profile.php' );
    }

    /**
     * Block direct access to user-new.php, user-edit.php, and profile.php when WP User Lock is active.
     */
    public function guard_wp_user_admin_screens() {
        if ( ! self::is_wp_user_management_locked() ) {
            return;
        }

        $screen_file = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : 'users';
        ShieldPass_Storage::log_event(
            'security.wp_user_mgmt_blocked',
            'blocked',
            'Blocked WordPress user customization screen (' . $screen_file . ') by ShieldPax global policy.',
            array( 'wp_user_id' => get_current_user_id() )
        );

        wp_die(
            '<h1>WordPress User Management Locked</h1><p>Creating, editing, deleting, or customizing WordPress users is disabled on this website by <strong>ShieldPax</strong> security policy.</p><p>User access and roles are managed centrally from the ShieldPax platform by an authorized Administrator.</p><p><a href="' . esc_url( admin_url() ) . '" class="button button-primary">Return to Dashboard</a></p>',
            'WordPress User Management Locked',
            array( 'response' => 403 )
        );
    }

    /**
     * Allow read-only viewing of users.php while blocking any POST/bulk delete/role-change mutations.
     */
    public function guard_wp_users_list_mutations() {
        if ( ! self::is_wp_user_management_locked() ) {
            return;
        }

        $method = strtoupper( $_SERVER['REQUEST_METHOD'] ?? 'GET' );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $action  = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $action2 = isset( $_REQUEST['action2'] ) ? sanitize_key( wp_unslash( $_REQUEST['action2'] ) ) : '';
        $mutating_actions = array( 'delete', 'dodelete', 'remove', 'doremove', 'promote', 'resetpassword', 'adduser', 'createuser' );

        if ( $method === 'POST' || in_array( $action, $mutating_actions, true ) || in_array( $action2, $mutating_actions, true ) ) {
            ShieldPass_Storage::log_event(
                'security.wp_user_mgmt_blocked',
                'blocked',
                'Blocked WordPress user mutation on users.php (method=' . $method . ', action=' . ( $action ?: $action2 ?: 'post' ) . ').',
                array( 'wp_user_id' => get_current_user_id() )
            );

            wp_die(
                '<h1>WordPress User Management Locked</h1><p>Modifying, promoting, or deleting WordPress users is blocked by <strong>ShieldPax</strong> global policy.</p><p><a href="' . esc_url( admin_url( 'users.php' ) ) . '" class="button">Back to Users</a></p>',
                'WordPress User Management Locked',
                array( 'response' => 403 )
            );
        }
    }

    /**
     * Block write operations on the WordPress core REST API /wp/v2/users endpoints while WP User Lock is active.
     *
     * @param mixed           $result
     * @param WP_REST_Server  $server
     * @param WP_REST_Request $request
     * @return mixed
     */
    public function guard_wp_users_rest_api( $result, $server, $request ) {
        if ( ! self::is_wp_user_management_locked() ) {
            return $result;
        }

        if ( $request instanceof WP_REST_Request ) {
            $route  = (string) $request->get_route();
            $method = strtoupper( (string) $request->get_method() );
            if ( strpos( $route, '/wp/v2/users' ) === 0 && ! in_array( $method, array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) {
                ShieldPass_Storage::log_event(
                    'security.wp_user_mgmt_blocked',
                    'blocked',
                    'Blocked WP REST API user mutation (' . $method . ' ' . $route . ') by ShieldPax policy.',
                    array( 'wp_user_id' => get_current_user_id() )
                );

                return new WP_Error(
                    'shieldpass_wp_user_mgmt_locked',
                    'WordPress user creation, editing, and deletion are locked by ShieldPax security policy.',
                    array( 'status' => 403 )
                );
            }
        }

        return $result;
    }

    /**
     * Hide password change fields when WP User Lock is active.
     */
    public function guard_wp_password_fields( $show ) {
        if ( self::is_wp_user_management_locked() ) {
            return false;
        }

        return $show;
    }

    /**
     * Block direct access to /wp-login.php with a branded ShieldPax portal page when enabled.
     * Allows logout, password-protected public posts, ShieldPax SSO callback, and emergency wp-config bypass.
     */
    public function guard_wp_login_page() {
        if ( self::$in_sso_login ) {
            return;
        }
        if ( wp_doing_cron() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            return;
        }
        if ( defined( 'SHIELDPASS_BYPASS_LOGIN_BLOCK' ) && SHIELDPASS_BYPASS_LOGIN_BLOCK ) {
            return;
        }

        // Only the native login action accepts the recovery form and still authenticates locally.
        $action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login';
        if ( ShieldPax_Recovery::allow_form( $action ) ) {
            return;
        }

        $settings = ShieldPass_Storage::get_settings();
        if ( empty( $settings['connected'] ) ) {
            return;
        }

        $policy = ShieldPass_Storage::get_security_policy();
        if ( empty( $policy['block_wp_login_page'] ) ) {
            return;
        }

        if ( in_array( $action, array( 'logout', 'postpass' ), true ) ) {
            return;
        }

        $platform_name = ! empty( $settings['platform_name'] ) ? (string) $settings['platform_name'] : 'ShieldPax';
        $platform_url  = ! empty( $policy['block_wp_login_platform_url'] )
            ? (string) $policy['block_wp_login_platform_url']
            : ( ! empty( $settings['platform_url'] ) ? (string) $settings['platform_url'] : '' );
        $title         = ! empty( $policy['block_wp_login_title'] )
            ? (string) $policy['block_wp_login_title']
            : 'Direct WordPress Login Disabled';
        $message       = ! empty( $policy['block_wp_login_message'] )
            ? (string) $policy['block_wp_login_message']
            : 'Direct WordPress login is disabled by ShieldPax security policy. Please sign in through the ShieldPax portal to access this website.';
        $site_name     = get_bloginfo( 'name' );

        ShieldPass_Storage::log_event(
            'login_page.blocked',
            'blocked',
            'Blocked direct access to wp-login.php (' . strtoupper( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) . ', action=' . $action . ').'
        );

        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        status_header( 403 );
        nocache_headers();
        if ( ! headers_sent() ) {
            header( 'Content-Type: text/html; charset=utf-8' );
            header( 'X-Robots-Tag: noindex, nofollow' );
            header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
        }

        $platform_icon = ! empty( $settings['platform_icon_url'] )
            ? (string) $settings['platform_icon_url']
            : ( SHIELDPASS_CONNECT_URL . 'assets/shieldpax-icon.svg' );
        $platform_logo = ! empty( $settings['platform_logo_url'] )
            ? (string) $settings['platform_logo_url']
            : ( SHIELDPASS_CONNECT_URL . 'assets/shieldpax-logo-light.svg' );
        $use_text_logo = ! empty( $settings['use_text_logo'] );
        $tagline_text  = ! empty( $settings['brand_tagline'] ) ? (string) $settings['brand_tagline'] : '';
        $brand_split   = ShieldPass_Storage::split_brand_wordmark( $platform_name );

        $logo_markup = $use_text_logo
            ? '<div style="margin:0 auto 18px;display:inline-flex;align-items:center;gap:10px;text-align:left;">'
                . '<img src="' . esc_url( $platform_icon ) . '" alt="' . esc_attr( $platform_name ) . '" style="width:40px;height:40px;border-radius:10px;object-fit:contain;display:block;flex-shrink:0;">'
                . '<div style="line-height:1.15;">'
                . '<div style="font-size:21px;font-weight:800;letter-spacing:-0.03em;"><span style="color:#09090b;">' . esc_html( $brand_split['primary'] ) . '</span>'
                . ( $brand_split['accent'] !== '' ? '<span style="color:#0284c7;">' . esc_html( $brand_split['accent'] ) . '</span>' : '' )
                . '</div>'
                . ( $tagline_text !== '' ? '<div style="margin-top:2px;font-size:11px;font-weight:500;color:#52525b;">' . esc_html( $tagline_text ) . '</div>' : '' )
                . '</div></div>'
            : '<div style="margin:0 auto 18px;display:flex;justify-content:center;"><img src="' . esc_url( $platform_logo ) . '" alt="' . esc_attr( $platform_name ) . '" style="height:36px;max-width:240px;width:auto;display:block;object-fit:contain;"></div>';

        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow">'
            . ( ! empty( $settings['platform_icon_url'] ) ? '<link rel="icon" href="' . esc_url( (string) $settings['platform_icon_url'] ) . '">' : '' )
            . '<title>' . esc_html( $site_name . ' — ' . $title ) . '</title>'
            . '<style>'
            . '*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;'
            . 'background:#f4f5f7;color:#18181b;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;}'
            . '.card{width:100%;max-width:460px;background:#fff;border:1px solid #e4e4e7;border-radius:18px;padding:32px;'
            . 'box-shadow:0 12px 32px rgba(24,24,27,.07);text-align:center;}'
            . '.badge{width:56px;height:56px;margin:0 auto 18px;border-radius:14px;overflow:hidden;'
            . 'display:flex;align-items:center;justify-content:center;box-shadow:0 8px 20px rgba(15,23,42,.18);}'
            . 'h1{margin:0 0 8px;font-size:20px;line-height:1.3;color:#09090b;}'
            . '.site{margin:0 0 18px;font-size:12px;font-weight:600;color:#71717a;text-transform:uppercase;letter-spacing:.06em;}'
            . '.msg{margin:0 0 24px;font-size:14px;line-height:1.65;color:#3f3f46;background:#fafafa;border:1px solid #e4e4e7;'
            . 'border-radius:12px;padding:14px 16px;text-align:left;}'
            . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;padding:0 22px;'
            . 'border-radius:12px;background:#0f172a;color:#fff;text-decoration:none;font-size:14px;font-weight:600;}'
            . '.btn:hover{background:#1e293b;}'
            . '.url{margin-top:12px;font-size:11px;color:#71717a;word-break:break-all;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;}'
            . '.foot{margin-top:22px;padding-top:16px;border-top:1px solid #f4f4f5;font-size:11px;color:#a1a1aa;}'
            . '</style></head><body><main class="card">'
            . $logo_markup
            . '<p class="site">' . esc_html( $site_name ) . '</p>'
            . '<h1>' . esc_html( $title ) . '</h1>'
            . '<div class="msg">' . nl2br( esc_html( $message ) ) . '</div>';

        if ( $platform_url !== '' ) {
            echo '<a class="btn" href="' . esc_url( $platform_url ) . '">Sign in via ' . esc_html( $platform_name ) . ' &rarr;</a>'
                . '<div class="url">' . esc_html( $platform_url ) . '</div>';
        }

        if ( ! is_multisite() ) {
            echo '<p><a href="' . esc_url( ShieldPax_Recovery::login_url() ) . '">WordPress Recovery Login</a></p>';
        }

        echo '<div class="foot">Protected by ' . esc_html( $platform_name ) . '</div>'
            . '</main></body></html>';
        exit;
    }

    public function handle_sso_callback() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! isset( $_GET['shieldpass_sso'] ) || $_GET['shieldpass_sso'] !== 'callback' ) {
            return;
        }

        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        nocache_headers();
        if ( ! headers_sent() ) {
            header( 'X-LiteSpeed-Cache-Control: no-cache' );
            header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
        }

        if ( strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) {
            $this->fail_sso( 'invalid_method', 'ShieldPax login requests must be submitted via HTTPS POST.' );
        }

        $settings = ShieldPass_Storage::get_settings();
        $secret   = ShieldPass_Storage::get_site_secret();

        if ( empty( $settings['connected'] ) || empty( $settings['site_key'] ) || empty( $secret ) ) {
            $this->fail_sso( 'not_connected', 'This WordPress site is not currently connected to ShieldPax.' );
        }

        if ( ! empty( $settings['require_https'] ) && ! ShieldPass_Crypto::is_https_request() ) {
            $this->fail_sso( 'https_required', 'HTTPS is enforced by ShieldPax Connect.' );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $token    = isset( $_POST['shieldpass_token'] ) ? trim( wp_unslash( $_POST['shieldpass_token'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $site_key = isset( $_POST['shieldpass_site_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['shieldpass_site_key'] ) ) ) : '';

        if ( $token === '' || ! hash_equals( $settings['site_key'], $site_key ) ) {
            ShieldPass_Storage::log_event( 'sso.rejected', 'failure', 'Missing token or mismatched site_key.' );
            $this->fail_sso( 'bad_request', 'Invalid authentication request.' );
        }

        $payload = ShieldPass_Crypto::verify_sso_token( $token, $settings['site_key'], $secret, (int) $settings['clock_skew'] );
        if ( is_wp_error( $payload ) ) {
            ShieldPass_Storage::log_event( 'sso.rejected', 'failure', $payload->get_error_message() );
            $this->fail_sso( $payload->get_error_code(), $payload->get_error_message() );
        }

        $jti = (string) $payload['jti'];

        // Atomic single-use replay protection in custom DB table
        if ( ! ShieldPass_Storage::consume_jti( $jti, (int) $payload['exp'] ) ) {
            ShieldPass_Storage::log_event(
                'sso.replay_blocked',
                'failure',
                'Blocked reused one-click authentication token.',
                array(
                    'employee_id'    => $payload['employee_id'],
                    'employee_email' => $payload['employee_email'],
                )
            );
            $this->report_outcome_to_platform( $settings, $secret, $jti, 'rejected', 'Token already used (replay blocked)' );
            $this->fail_sso( 'token_reused', 'This one-click authentication link has already been used. Launch a fresh login from ShieldPax.' );
        }

        $requested_role = sanitize_key( (string) $payload['wp_role'] );
        $allowed_roles  = is_array( $settings['allowed_roles'] ) ? $settings['allowed_roles'] : array( 'administrator', 'editor', 'shop_manager' );

        if ( ! in_array( $requested_role, $allowed_roles, true ) || ! get_role( $requested_role ) ) {
            $reason = 'Requested WordPress role (' . $requested_role . ') is not permitted on this website.';
            ShieldPass_Storage::log_event(
                'sso.role_denied',
                'failure',
                $reason,
                array(
                    'employee_id'    => $payload['employee_id'],
                    'employee_email' => $payload['employee_email'],
                    'wp_role'        => $requested_role,
                )
            );
            $this->report_outcome_to_platform( $settings, $secret, $jti, 'rejected', $reason );
            $this->fail_sso( 'role_not_allowed', $reason );
        }

        // Sync live WP password rotation & ephemeral session policy embedded in the signed SSO token
        if ( ! empty( $payload['wp_security_policy'] ) && is_array( $payload['wp_security_policy'] ) ) {
            ShieldPass_Storage::apply_security_policy( $payload['wp_security_policy'] );
        }
        $security_policy   = ShieldPass_Storage::get_security_policy();
        $ephemeral_enabled = ! empty( $security_policy['session_destroy_after_login'] );
        $ephemeral_ttl_sec = max( 300, (int) $security_policy['session_ttl_minutes'] * 60 );

        self::$in_sso_login           = true;
        self::$last_sso_session_token = '';
        $wp_user                      = $this->resolve_login_user( $payload, $requested_role, $settings );
        if ( is_wp_error( $wp_user ) ) {
            self::$in_sso_login = false;
            ShieldPass_Storage::log_event( 'sso.provision_failed', 'failure', $wp_user->get_error_message() );
            $this->report_outcome_to_platform( $settings, $secret, $jti, 'rejected', $wp_user->get_error_message() );
            $this->fail_sso( $wp_user->get_error_code(), $wp_user->get_error_message() );
        }

        // 1. Run scheduled role password rotation BEFORE issuing the new auth cookie
        //    (WordPress signs auth cookies with substr($user->user_pass, 8, 4), so rotating
        //    a user's password AFTER wp_set_auth_cookie() immediately invalidates the cookie).
        self::rotate_due_passwords( false, $ephemeral_enabled ? array( $wp_user->ID ) : array() );

        // 2. Ephemeral Login Session Destroyer: generate a fresh single-use temporary password,
        //    write its hash to wp_users BEFORE creating the auth cookie, discard the plaintext
        //    immediately, and cap the auth cookie TTL to session_ttl_minutes.
        if ( $ephemeral_enabled ) {
            if ( ! function_exists( 'wp_hash_password' ) || ! function_exists( 'wp_generate_password' ) ) {
                require_once ABSPATH . WPINC . '/pluggable.php';
            }
            $ephemeral_temp_password = wp_generate_password( 24, true, false );
            self::rotate_user_password_hash( $wp_user->ID, 'ephemeral_session_login', $ephemeral_temp_password );
            $ephemeral_temp_password    = null;
            unset( $ephemeral_temp_password );
            delete_user_meta( $wp_user->ID, '_shieldpass_temp_pass_hash' );
            self::$ephemeral_cookie_ttl = $ephemeral_ttl_sec;
        }

        // Re-fetch fresh WP_User from DB after any password rotation so wp_set_auth_cookie()
        // signs the cookie with the exact current user_pass fragment.
        clean_user_cache( $wp_user->ID );
        $fresh_wp_user = get_user_by( 'id', $wp_user->ID );
        if ( $fresh_wp_user instanceof WP_User && $fresh_wp_user->exists() ) {
            $wp_user = $fresh_wp_user;
        }

        // 3. Establish WordPress authenticated session using WordPress Core's exact cookie scheme
        //    (matches auth_redirect() / wp_validate_auth_cookie() even behind Cloudflare Flexible SSL).
        $secure_cookie = is_ssl() || ( function_exists( 'force_ssl_admin' ) && force_ssl_admin() );
        wp_clear_auth_cookie();
        wp_set_current_user( $wp_user->ID, $wp_user->user_login );
        wp_set_auth_cookie( $wp_user->ID, false, $secure_cookie );
        self::$ephemeral_cookie_ttl = null;

        if ( $ephemeral_enabled ) {
            // Track this specific session token with hard auto-destroy expiry; on logout or expiry
            // the session token is destroyed and user_pass is rotated again.
            $this->record_ephemeral_session( $wp_user->ID, self::$last_sso_session_token, $jti, time() + $ephemeral_ttl_sec );
        }

        do_action( 'wp_login', $wp_user->user_login, $wp_user );
        self::$in_sso_login = false;

        ShieldPass_Storage::log_event(
            'sso.login_success',
            'success',
            $ephemeral_enabled
                ? 'One-click ephemeral login established via ShieldPax (single-use temporary session password active; auto-destroy in ' . (int) $security_policy['session_ttl_minutes'] . ' min & on logout).'
                : 'One-click login session established via ShieldPax.',
            array(
                'employee_id'    => $payload['employee_id'],
                'employee_email' => $payload['employee_email'],
                'wp_user_id'     => $wp_user->ID,
                'wp_role'        => $requested_role,
            )
        );

        $this->report_outcome_to_platform( $settings, $secret, $jti, 'consumed', '', $wp_user->ID );

        $redirect_path = ! empty( $payload['redirect_to'] ) ? (string) $payload['redirect_to'] : '/wp-admin/';
        $trimmed_path  = trim( $redirect_path, '/' );
        if ( strpos( $redirect_path, 'http://' ) === 0 || strpos( $redirect_path, 'https://' ) === 0 || $trimmed_path === '' || $trimmed_path === 'wp-admin' ) {
            $redirect_url = admin_url();
        } else {
            $redirect_url = home_url( '/' . ltrim( $redirect_path, '/' ) );
        }

        wp_safe_redirect( $redirect_url );
        exit;
    }

    /**
     * Resolve an existing WordPress user to sign into without creating unwanted new WP accounts.
     *
     * Priority:
     * 1) Explicit mapped wp_user_id chosen in ShieldPax / site default connected user
     * 2) Existing WP user linked by _shieldpass_employee_id or matching employee email
     * 3) Saved site default_wp_user_id (if its WP role aligns with the authorized role)
     * 4) First non-revoked existing WP user holding the authorized role
     *
     * @return WP_User|WP_Error
     */
    private function resolve_login_user( array $payload, $wp_role, array $settings ) {
        $employee_id    = absint( $payload['employee_id'] );
        $employee_email = sanitize_email( (string) $payload['employee_email'] );
        $target_wp_id   = isset( $payload['wp_user_id'] ) ? absint( $payload['wp_user_id'] ) : 0;

        // 1. Explicit WP User ID selected in ShieldPax or mapped to the site's default user
        if ( $target_wp_id > 0 ) {
            $explicit = get_user_by( 'id', $target_wp_id );
            if ( $explicit instanceof WP_User && $explicit->exists() ) {
                if ( get_user_meta( $explicit->ID, '_shieldpass_revoked', true ) === '1' ) {
                    return new WP_Error( 'user_revoked', 'The mapped WordPress user is currently locked by ShieldPax.' );
                }
                return $explicit;
            }
        }

        // 2. Previously linked ShieldPax user or matching email already present in WordPress (never auto-creates)
        $matches = get_users(
            array(
                'meta_key'   => '_shieldpass_employee_id',
                'meta_value' => (string) $employee_id,
                'number'     => 1,
            )
        );
        $user = ! empty( $matches ) ? $matches[0] : ( is_email( $employee_email ) ? get_user_by( 'email', $employee_email ) : false );

        if ( $user instanceof WP_User && $user->exists() ) {
            if ( get_user_meta( $user->ID, '_shieldpass_revoked', true ) === '1' ) {
                return new WP_Error( 'user_revoked', 'Access for this WordPress account is currently revoked.' );
            }
            if ( get_user_meta( $user->ID, '_shieldpass_managed', true ) === '1' ) {
                $user->set_role( $wp_role );
                update_user_meta( $user->ID, '_shieldpass_last_login', gmdate( 'Y-m-d H:i:s' ) );
            }
            return $user;
        }

        // 3. Connected site default WP user (when its role matches or for administrators)
        $default_id = isset( $settings['default_wp_user_id'] ) ? absint( $settings['default_wp_user_id'] ) : 0;
        if ( $default_id > 0 ) {
            $default_user = get_user_by( 'id', $default_id );
            if ( $default_user instanceof WP_User && $default_user->exists() && get_user_meta( $default_user->ID, '_shieldpass_revoked', true ) !== '1' ) {
                $roles = is_array( $default_user->roles ) ? $default_user->roles : array();
                if ( in_array( $wp_role, $roles, true ) ) {
                    return $default_user;
                }
            }
        }

        // 4. First active existing WordPress account holding the permitted role
        $role_matches = get_users(
            array(
                'role'    => $wp_role,
                'orderby' => 'ID',
                'order'   => 'ASC',
                'number'  => 20,
            )
        );
        foreach ( $role_matches as $candidate ) {
            if ( $candidate instanceof WP_User && $candidate->exists() && get_user_meta( $candidate->ID, '_shieldpass_revoked', true ) !== '1' ) {
                return $candidate;
            }
        }

        // 5. Auto-provision a dedicated ShieldPax-managed WordPress account when explicitly authorized
        if ( ! empty( $payload['auto_create_wp_user'] ) ) {
            $provisioned = self::provision_managed_user( $payload, $wp_role, $settings );
            if ( is_wp_error( $provisioned ) ) {
                return $provisioned;
            }
            return $provisioned['user'];
        }

        return new WP_Error(
            'no_matching_wp_user',
            "No existing WordPress user found for role '{$wp_role}' on this website. Assign a specific existing WordPress user, enable 'Create Role Account' in ShieldPax, or create one in WordPress Users."
        );
    }

    /**
     * Create (or update/unlock) a secure ShieldPax-managed WordPress user holding the requested role.
     * Never modifies or downgrades existing non-managed WordPress accounts (such as client owner admins).
     *
     * @param  array<string, mixed> $payload
     * @param  string               $wp_role
     * @param  array<string, mixed> $settings
     * @return array{user: WP_User, created: bool}|WP_Error
     */
    public static function provision_managed_user( array $payload, $wp_role, array $settings ) {
        $prev_op                   = self::$in_internal_user_op;
        self::$in_internal_user_op = true;
        try {
            return self::do_provision_managed_user( $payload, $wp_role, $settings );
        } finally {
            self::$in_internal_user_op = $prev_op;
        }
    }

    private static function do_provision_managed_user( array $payload, $wp_role, array $settings ) {
        $role          = sanitize_key( (string) $wp_role );
        $allowed_roles = is_array( $settings['allowed_roles'] )
            ? $settings['allowed_roles']
            : array( 'administrator', 'shop_manager', 'editor', 'author', 'contributor', 'subscriber' );

        if ( ! in_array( $role, $allowed_roles, true ) || ! get_role( $role ) ) {
            return new WP_Error(
                'role_not_available',
                "WordPress role '{$role}' is not installed or allowed on this website."
            );
        }

        $employee_id    = isset( $payload['employee_id'] ) ? absint( $payload['employee_id'] ) : 0;
        $employee_email = isset( $payload['employee_email'] ) ? sanitize_email( (string) $payload['employee_email'] ) : '';
        $employee_name  = isset( $payload['employee_name'] ) ? sanitize_text_field( (string) $payload['employee_name'] ) : '';

        // 1. Reuse existing ShieldPax-managed user for this employee if already created
        if ( $employee_id > 0 ) {
            $existing = get_users(
                array(
                    'meta_key'   => '_shieldpass_employee_id',
                    'meta_value' => (string) $employee_id,
                    'number'     => 1,
                )
            );
            if ( ! empty( $existing ) && $existing[0] instanceof WP_User && $existing[0]->exists() ) {
                $wp_user = $existing[0];
                if ( get_user_meta( $wp_user->ID, '_shieldpass_managed', true ) === '1' ) {
                    delete_user_meta( $wp_user->ID, '_shieldpass_revoked' );
                    $wp_user->set_role( $role );
                    update_user_meta( $wp_user->ID, '_shieldpass_role', $role );
                    if ( $employee_name !== '' && $wp_user->display_name !== $employee_name ) {
                        wp_update_user(
                            array(
                                'ID'           => $wp_user->ID,
                                'display_name' => $employee_name,
                            )
                        );
                    }
                    clean_user_cache( $wp_user->ID );
                    $refreshed = get_user_by( 'id', $wp_user->ID );

                    return array(
                        'user'    => ( $refreshed instanceof WP_User ) ? $refreshed : $wp_user,
                        'created' => false,
                    );
                }
            }
        }

        if ( ! function_exists( 'wp_generate_password' ) ) {
            require_once ABSPATH . WPINC . '/pluggable.php';
        }

        // Build clean, collision-free username
        $base_raw = '';
        if ( $employee_email !== '' && strpos( $employee_email, '@' ) !== false ) {
            $base_raw = substr( $employee_email, 0, strpos( $employee_email, '@' ) );
        } elseif ( $employee_name !== '' ) {
            $base_raw = $employee_name;
        } else {
            $base_raw = 'user';
        }
        $base_login = sanitize_user( 'sp_' . preg_replace( '/[^a-z0-9._-]+/i', '_', strtolower( $base_raw ) ) . '_' . $role, true );
        $base_login = trim( substr( $base_login, 0, 48 ), '._-' );
        if ( $base_login === '' ) {
            $base_login = 'sp_' . $role;
        }

        $login   = $base_login;
        $attempt = 0;
        while ( username_exists( $login ) && $attempt < 20 ) {
            $attempt++;
            $login = substr( $base_login, 0, 42 ) . '_' . $attempt;
        }
        if ( username_exists( $login ) ) {
            $login = 'sp_' . $role . '_' . wp_rand( 10000, 99999 );
        }

        // Use employee email if available and unused; otherwise build a safe non-colliding alias
        // so we never hijack or alter a client's real WordPress administrator account.
        $target_email = is_email( $employee_email ) ? $employee_email : '';
        if ( $target_email === '' || email_exists( $target_email ) ) {
            $host = wp_parse_url( home_url(), PHP_URL_HOST );
            $host = is_string( $host ) && $host !== '' ? preg_replace( '/[^a-z0-9.-]/i', '', strtolower( $host ) ) : 'shieldpax.local';
            if ( strpos( $host, '.' ) === false ) {
                $host .= '.local';
            }

            if ( $target_email !== '' && strpos( $target_email, '@' ) !== false ) {
                list( $local_part, $domain_part ) = explode( '@', $target_email, 2 );
                $alias = sanitize_email( $local_part . '+sp-' . $role . '-' . ( $employee_id ?: wp_rand( 100, 999 ) ) . '@' . $domain_part );
                if ( is_email( $alias ) && ! email_exists( $alias ) ) {
                    $target_email = $alias;
                } else {
                    $target_email = sanitize_email( $login . '@' . $host );
                }
            } else {
                $target_email = sanitize_email( $login . '@' . $host );
            }
        }

        $display = $employee_name !== '' ? $employee_name : ucfirst( $role ) . ' (ShieldPax)';
        $new_id  = wp_insert_user(
            array(
                'user_login'   => $login,
                'user_pass'    => wp_generate_password( 32, true, true ),
                'user_email'   => $target_email,
                'display_name' => $display,
                'nickname'     => $display,
                'role'         => $role,
            )
        );

        if ( is_wp_error( $new_id ) ) {
            return $new_id;
        }

        $uid = absint( $new_id );
        update_user_meta( $uid, '_shieldpass_managed', '1' );
        if ( $employee_id > 0 ) {
            update_user_meta( $uid, '_shieldpass_employee_id', (string) $employee_id );
        }
        update_user_meta( $uid, '_shieldpass_role', $role );
        update_user_meta( $uid, '_shieldpass_created_at', gmdate( 'c' ) );

        $created_user = get_user_by( 'id', $uid );
        if ( ! ( $created_user instanceof WP_User ) || ! $created_user->exists() ) {
            return new WP_Error( 'provision_lookup_failed', 'Managed WordPress user was created but could not be loaded.' );
        }

        ShieldPass_Storage::log_event(
            'wp.user_provisioned',
            'success',
            'Auto-created ShieldPax-managed WordPress user @' . $created_user->user_login . ' with role ' . $role . '.',
            array(
                'employee_id'    => $employee_id,
                'employee_email' => $employee_email,
                'wp_user_id'     => $created_user->ID,
                'wp_role'        => $role,
            )
        );

        return array(
            'user'    => $created_user,
            'created' => true,
        );
    }

    /**
     * Prevent revoked or ShieldPax-managed accounts from bypassing ShieldPax via wp-login.php password auth.
     */
    public function guard_managed_account_login( $user, $username, $password ) {
        if ( $user instanceof WP_User ) {
            if ( get_user_meta( $user->ID, '_shieldpass_revoked', true ) === '1' ) {
                return new WP_Error( 'shieldpass_revoked', 'Access for this account has been revoked centrally by ShieldPax.' );
            }
            if ( get_user_meta( $user->ID, '_shieldpass_managed', true ) === '1' ) {
                return new WP_Error( 'shieldpass_sso_only', 'This managed account must sign in exclusively through ShieldPax.' );
            }
        }

        return $user;
    }

    public function block_managed_password_reset( $allow, $user_id ) {
        if ( get_user_meta( $user_id, '_shieldpass_managed', true ) === '1' || get_user_meta( $user_id, '_shieldpass_revoked', true ) === '1' ) {
            return false;
        }
        return $allow;
    }

    /**
     * Cap WordPress auth cookie lifetime during ephemeral SSO login.
     */
    public function filter_ephemeral_cookie_expiration( $expiration, $user_id, $remember ) {
        if ( self::$ephemeral_cookie_ttl !== null && self::$ephemeral_cookie_ttl > 0 ) {
            return (int) self::$ephemeral_cookie_ttl;
        }

        return $expiration;
    }

    /**
     * Capture the WP session token generated inside wp_set_auth_cookie() during SSO login.
     */
    public function capture_sso_session_token( $logged_in_cookie ) {
        if ( ! self::$in_sso_login ) {
            return;
        }

        $parsed = wp_parse_auth_cookie( (string) $logged_in_cookie, 'logged_in' );
        if ( is_array( $parsed ) && ! empty( $parsed['token'] ) ) {
            self::$last_sso_session_token = (string) $parsed['token'];
        }
    }

    /**
     * Store per-token expiry metadata for an ephemeral ShieldPax session.
     */
    private function record_ephemeral_session( $user_id, $session_token, $jti, $expires_at ) {
        $user_id  = absint( $user_id );
        $sessions = get_user_meta( $user_id, '_shieldpass_ephemeral_sessions', true );
        if ( ! is_array( $sessions ) ) {
            $sessions = array();
        }

        // Prune stale entries older than 24h past expiry
        $prune_before = time() - DAY_IN_SECONDS;
        foreach ( $sessions as $tok => $entry ) {
            if ( ! is_array( $entry ) || ( isset( $entry['expires_at'] ) && (int) $entry['expires_at'] < $prune_before ) ) {
                unset( $sessions[ $tok ] );
            }
        }

        $key              = $session_token !== '' ? hash( 'sha256', (string) $session_token ) : 'jti_' . sanitize_key( (string) $jti );
        $sessions[ $key ] = array(
            'jti'        => (string) $jti,
            'started_at' => time(),
            'expires_at' => (int) $expires_at,
        );

        update_user_meta( $user_id, '_shieldpass_ephemeral_sessions', $sessions );
    }

    /**
     * Enforce strict expiry for ephemeral ShieldPax sessions: destroy expired WP session token & rotate password hash.
     */
    public function enforce_ephemeral_session_expiry() {
        if ( ! is_user_logged_in() ) {
            return;
        }

        $user_id  = get_current_user_id();
        $sessions = get_user_meta( $user_id, '_shieldpass_ephemeral_sessions', true );
        if ( ! is_array( $sessions ) || empty( $sessions ) ) {
            return;
        }

        $token = function_exists( 'wp_get_session_token' ) ? (string) wp_get_session_token() : '';
        if ( $token === '' ) {
            return;
        }

        $hash_key = hash( 'sha256', $token );
        if ( ! isset( $sessions[ $hash_key ] ) || ! is_array( $sessions[ $hash_key ] ) ) {
            return;
        }

        $expires_at = isset( $sessions[ $hash_key ]['expires_at'] ) ? (int) $sessions[ $hash_key ]['expires_at'] : 0;
        if ( $expires_at <= 0 || time() < $expires_at ) {
            return;
        }

        // Ephemeral session expired -> destroy WP session token and rotate password hash
        if ( class_exists( 'WP_Session_Tokens' ) ) {
            WP_Session_Tokens::get_instance( $user_id )->destroy( $token );
        }
        unset( $sessions[ $hash_key ] );
        update_user_meta( $user_id, '_shieldpass_ephemeral_sessions', $sessions );

        wp_clear_auth_cookie();
        wp_set_current_user( 0 );
        self::rotate_user_password_hash( $user_id, 'ephemeral_session_expired' );

        ShieldPass_Storage::log_event(
            'sso.ephemeral_session_destroyed',
            'success',
            'Ephemeral ShieldPax WordPress login session expired; session token destroyed and account password rotated.',
            array( 'wp_user_id' => $user_id )
        );

        if ( is_admin() && ! wp_doing_ajax() ) {
            wp_safe_redirect( wp_login_url() );
            exit;
        }
    }

    /**
     * On WordPress logout, destroy ephemeral session metadata and immediately rotate the user's WP password hash.
     */
    public function handle_ephemeral_logout( $user_id = 0 ) {
        $uid = $user_id ? absint( $user_id ) : get_current_user_id();
        if ( $uid <= 0 ) {
            return;
        }

        $policy   = ShieldPass_Storage::get_security_policy();
        $sessions = get_user_meta( $uid, '_shieldpass_ephemeral_sessions', true );
        if ( ! is_array( $sessions ) ) {
            $sessions = array();
        }

        $token        = function_exists( 'wp_get_session_token' ) ? (string) wp_get_session_token() : '';
        $hash_key     = $token !== '' ? hash( 'sha256', $token ) : '';
        $is_ephemeral = ( $hash_key !== '' && isset( $sessions[ $hash_key ] ) );

        if ( ! $is_ephemeral && empty( $policy['session_destroy_after_login'] ) ) {
            return;
        }

        if ( $token !== '' && class_exists( 'WP_Session_Tokens' ) ) {
            WP_Session_Tokens::get_instance( $uid )->destroy( $token );
        }
        if ( $is_ephemeral ) {
            unset( $sessions[ $hash_key ] );
            update_user_meta( $uid, '_shieldpass_ephemeral_sessions', $sessions );
        }

        delete_user_meta( $uid, '_shieldpass_temp_pass_hash' );
        self::rotate_user_password_hash( $uid, 'ephemeral_logout' );

        ShieldPass_Storage::log_event(
            'sso.ephemeral_logout_destroyed',
            'success',
            'WordPress session ended; session destroyed and account password immediately rotated.',
            array( 'wp_user_id' => $uid )
        );
    }

    /**
     * Rotate WordPress account password hashes for all roles configured in the synced ShieldPax policy
     * whenever the configured rotation interval has elapsed.
     *
     * @param bool             $force            Force rotation regardless of elapsed interval.
     * @param array<int, int>  $exclude_user_ids Optional WP user IDs to skip (e.g. rotated separately during SSO login).
     * @return int Number of WordPress accounts rotated.
     */
    public static function rotate_due_passwords( $force = false, array $exclude_user_ids = array() ) {
        $settings = ShieldPass_Storage::get_settings();
        if ( empty( $settings['connected'] ) ) {
            return 0;
        }

        $policy = ShieldPass_Storage::get_security_policy();
        if ( empty( $policy['password_rotation_enabled'] ) || empty( $policy['password_rotation_roles'] ) ) {
            return 0;
        }

        $interval_seconds = max( 900, (int) $policy['password_rotation_interval_minutes'] * 60 );
        $last_run         = isset( $policy['last_password_rotation_at'] ) ? (int) $policy['last_password_rotation_at'] : 0;

        if ( ! $force && $last_run > 0 && ( time() - $last_run ) < $interval_seconds ) {
            return 0;
        }
        if ( ! self::rotation_connection_ready() ) {
            return 0;
        }

        $exclude_map = array();
        foreach ( $exclude_user_ids as $ex_id ) {
            $ex_int = absint( $ex_id );
            if ( $ex_int > 0 ) {
                $exclude_map[ $ex_int ] = true;
            }
        }

        $users = get_users(
            array(
                'role__in' => $policy['password_rotation_roles'],
                'fields'   => array( 'ID', 'user_login' ),
                'number'   => 500,
            )
        );

        $rotated = 0;
        $now     = time();
        foreach ( $users as $u ) {
            if ( ! isset( $u->ID ) ) {
                continue;
            }
            $uid = (int) $u->ID;
            if ( isset( $exclude_map[ $uid ] ) ) {
                continue;
            }

            // Skip accounts that were already rotated within this interval (e.g. active ephemeral login)
            if ( ! $force ) {
                $user_last_rot_raw = (string) get_user_meta( $uid, '_shieldpass_password_rotated_at', true );
                if ( $user_last_rot_raw !== '' ) {
                    $user_last_rot = strtotime( $user_last_rot_raw );
                    if ( $user_last_rot !== false && ( $now - $user_last_rot ) < $interval_seconds ) {
                        continue;
                    }
                }
            }

            if ( self::rotate_user_password_hash( $uid, 'scheduled_rotation' ) ) {
                $rotated++;
            }
        }

        $settings                              = ShieldPass_Storage::get_settings();
        $settings['last_password_rotation_at'] = $now;
        ShieldPass_Storage::save_settings( $settings );

        if ( $rotated > 0 ) {
            ShieldPass_Storage::log_event(
                'wp.passwords_rotated',
                'success',
                'Rotated passwords for ' . $rotated . ' WordPress account(s) across roles [' . implode( ', ', $policy['password_rotation_roles'] ) . '] (interval: ' . (int) $policy['password_rotation_interval_minutes'] . ' min, source: ' . $policy['source'] . ').'
            );
        }

        return $rotated;
    }

    public static function rotation_connection_ready() {
        $settings = ShieldPass_Storage::get_settings();
        $secret   = ShieldPass_Storage::get_site_secret();
        if ( empty( $settings['connected'] ) || empty( $settings['platform_url'] ) || empty( $settings['site_key'] ) || $secret === '' ) {
            return false;
        }

        $connection = hash( 'sha256', $settings['site_key'] . '|' . $settings['platform_url'] . '|' . $secret );
        if ( array_key_exists( $connection, self::$rotation_connection ) ) {
            return self::$rotation_connection[ $connection ];
        }

        $path = '/api/v1/plugin/sync-wp-credentials';
        $body = wp_json_encode( array( 'wp_rotated_credentials' => array() ) );
        $response = wp_remote_post( rtrim( $settings['platform_url'], '/' ) . $path, array(
            'timeout' => 5,
            'redirection' => 0,
            'sslverify' => ShieldPass_Updater::platform_sslverify( $settings ),
            'headers' => ShieldPass_Crypto::build_request_headers( $settings['site_key'], $secret, 'POST', $path, $body ),
            'body' => $body,
        ) );
        $data = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ShieldPass_Updater::handle_remote_unlock_response( $settings, $secret, $data ) ) {
            return false;
        }

        return self::$rotation_connection[ $connection ] = wp_remote_retrieve_response_code( $response ) === 200
            && ( $data['status'] ?? '' ) === 'synced' && ( $data['connection_status'] ?? '' ) === 'connected';
    }

    /**
     * Replace a WordPress user's stored password hash with a fresh high-entropy random password hash
     * directly in $wpdb->users (invalidating any static password and pending reset keys).
     *
     * @param int         $user_id
     * @param string      $reason
     * @param string|null $plaintext_password Optional single-use password to hash (discarded immediately after hashing).
     * @return bool
     */
    public static function rotate_user_password_hash( $user_id, $reason = 'scheduled_rotation', $plaintext_password = null ) {
        global $wpdb;

        $uid = absint( $user_id );
        if ( $uid <= 0 ) {
            return false;
        }
        $user = get_user_by( 'id', $uid );
        if ( ! ( $user instanceof WP_User ) || get_user_meta( $uid, '_shieldpass_revoked', true ) === '1'
            || ( $reason !== 'manual_rotation' && ShieldPax_Recovery::is_enrolled( $user ) ) ) {
            return false;
        }
        if ( ! self::rotation_connection_ready() ) {
            return false;
        }

        if ( ! function_exists( 'wp_hash_password' ) || ! function_exists( 'wp_generate_password' ) ) {
            require_once ABSPATH . WPINC . '/pluggable.php';
        }

        $raw_password = ( is_string( $plaintext_password ) && $plaintext_password !== '' )
            ? $plaintext_password
            : wp_generate_password( 24, true, false );
        $revision = (int) ( microtime( true ) * 1000000 );
        $new_hash = wp_hash_password( $raw_password );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $updated = $wpdb->update(
            $wpdb->users,
            array(
                'user_pass'           => $new_hash,
                'user_activation_key' => '',
            ),
            array( 'ID' => $uid ),
            array( '%s', '%s' ),
            array( '%d' )
        );

        if ( $updated === false ) {
            $raw_password = null;
            unset( $raw_password );
            return false;
        }

        clean_user_cache( $uid );
        if ( function_exists( 'wp_cache_delete' ) ) {
            wp_cache_delete( $uid, 'users' );
        }
        update_user_meta( $uid, '_shieldpass_password_rotated_at', gmdate( 'c' ) );
        ShieldPass_Storage::store_rotated_password_meta( $uid, $raw_password, $reason, $new_hash );
        update_user_meta( $uid, '_shieldpax_password_revision', (string) $revision );
        $raw_password = null;
        unset( $raw_password );

        self::$dirty_credential_user_ids[ $uid ] = $uid;

        return true;
    }

    /**
     * Mark specific WP user IDs as already synced so shutdown does not send a duplicate request.
     *
     * @param array<int, int> $user_ids
     */
    public static function clear_dirty_credentials( array $user_ids = array() ) {
        if ( empty( $user_ids ) ) {
            self::$dirty_credential_user_ids = array();
            return;
        }
        foreach ( $user_ids as $uid ) {
            unset( self::$dirty_credential_user_ids[ absint( $uid ) ] );
        }
    }

    /**
     * Push any background-rotated encrypted WordPress credentials (cron, logout, expiry) to ShieldPax.
     */
    public static function flush_rotated_credentials_to_platform() {
        if ( empty( self::$dirty_credential_user_ids ) ) {
            return;
        }

        $settings = ShieldPass_Storage::get_settings();
        $secret   = ShieldPass_Storage::get_site_secret();

        if ( empty( $settings['connected'] ) || empty( $settings['platform_url'] ) || empty( $settings['site_key'] ) || $secret === '' ) {
            self::$dirty_credential_user_ids = array();
            return;
        }

        $ids = array_values( self::$dirty_credential_user_ids );
        self::$dirty_credential_user_ids = array();

        $credentials = ShieldPass_Storage::export_encrypted_wp_credentials( $ids );
        if ( empty( $credentials ) ) {
            return;
        }

        $path     = '/api/v1/plugin/sync-wp-credentials';
        $endpoint = rtrim( $settings['platform_url'], '/' ) . $path;
        $raw_body = wp_json_encode( array( 'wp_rotated_credentials' => $credentials ) );
        $headers  = ShieldPass_Crypto::build_request_headers(
            $settings['site_key'],
            $secret,
            'POST',
            $path,
            $raw_body
        );

        wp_remote_post(
            $endpoint,
            array(
                'timeout'   => 6,
                'blocking'  => false,
                'sslverify' => ShieldPass_Updater::platform_sslverify( $settings ),
                'headers'   => $headers,
                'body'      => $raw_body,
            )
        );
    }

    /**
     * Send signed login confirmation or rejection back to the ShieldPax Laravel API.
     */
    private function report_outcome_to_platform( array $settings, $secret, $jti, $outcome, $reason = '', $wp_user_id = null ) {
        $endpoint = ! empty( $settings['confirm_endpoint'] )
            ? $settings['confirm_endpoint']
            : ( ! empty( $settings['platform_url'] ) ? rtrim( $settings['platform_url'], '/' ) . '/api/v1/plugin/confirm-login' : '' );

        if ( $endpoint === '' ) {
            return;
        }

        $sync_ids    = array_values( array_unique( array_filter( array_merge( array_values( self::$dirty_credential_user_ids ), $wp_user_id ? array( absint( $wp_user_id ) ) : array() ) ) ) );
        $credentials = ! empty( $sync_ids ) ? ShieldPass_Storage::export_encrypted_wp_credentials( $sync_ids ) : array();
        if ( ! empty( $sync_ids ) ) {
            self::clear_dirty_credentials( $sync_ids );
        }

        $body_data = array(
            'jti'                    => $jti,
            'outcome'                => $outcome,
            'reason'                 => $reason,
            'wp_user_id'             => $wp_user_id,
            'client_ip'              => ShieldPass_Storage::client_ip(),
            'wp_rotated_credentials' => $credentials,
        );

        $raw_body = wp_json_encode( $body_data );
        $headers  = ShieldPass_Crypto::build_request_headers(
            $settings['site_key'],
            $secret,
            'POST',
            '/api/v1/plugin/confirm-login',
            $raw_body
        );

        wp_remote_post(
            $endpoint,
            array(
                'timeout'   => 6,
                'blocking'  => true,
                'sslverify' => ShieldPass_Updater::platform_sslverify( $settings ),
                'headers'   => $headers,
                'body'      => $raw_body,
            )
        );
    }

    private function fail_sso( $code, $message ) {
        wp_die(
            '<h1>ShieldPax Authentication Rejected</h1><p>' . esc_html( $message ) . '</p><p><small>Error code: ' . esc_html( $code ) . '</small></p>',
            'ShieldPax Authentication Failed',
            array( 'response' => 403 )
        );
    }
}
