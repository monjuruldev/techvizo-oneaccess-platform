<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class OneAccess_SSO {

    /**
     * Guard flag so OneAccess_Activity does not duplicate-log SSO logins on wp_login.
     *
     * @var bool
     */
    public static $in_sso_login = false;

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
     * WP user IDs whose passwords were rotated in this request and should sync to OneAccess on shutdown.
     *
     * @var array<int, int>
     */
    private static $dirty_credential_user_ids = array();

    public function register() {
        // Intercept POST /?oneaccess_sso=callback before template rendering
        add_action( 'init', array( $this, 'handle_sso_callback' ), 1 );

        // Enforce strict expiry for ephemeral OneAccess login sessions
        add_action( 'init', array( $this, 'enforce_ephemeral_session_expiry' ), 5 );

        // Cap auth cookie expiration & capture session token during SSO ephemeral logins
        add_filter( 'auth_cookie_expiration', array( $this, 'filter_ephemeral_cookie_expiration' ), 999, 3 );
        add_action( 'set_logged_in_cookie', array( $this, 'capture_sso_session_token' ), 10, 1 );

        // Destroy ephemeral session credentials & rotate WP password hash on logout
        add_action( 'wp_logout', array( $this, 'handle_ephemeral_logout' ), 10, 1 );

        // Sync any background-rotated encrypted credentials to OneAccess cleanly at shutdown
        add_action( 'shutdown', array( __CLASS__, 'flush_rotated_credentials_to_platform' ), 98 );

        // Block native WordPress password login & password reset for revoked/managed OneAccess accounts
        add_filter( 'authenticate', array( $this, 'guard_managed_account_login' ), 30, 3 );
        add_filter( 'allow_password_reset', array( $this, 'block_managed_password_reset' ), 10, 2 );
    }

    public function handle_sso_callback() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! isset( $_GET['oneaccess_sso'] ) || $_GET['oneaccess_sso'] !== 'callback' ) {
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
            $this->fail_sso( 'invalid_method', 'OneAccess login requests must be submitted via HTTPS POST.' );
        }

        $settings = OneAccess_Storage::get_settings();
        $secret   = OneAccess_Storage::get_site_secret();

        if ( empty( $settings['connected'] ) || empty( $settings['site_key'] ) || empty( $secret ) ) {
            $this->fail_sso( 'not_connected', 'This WordPress site is not currently connected to OneAccess.' );
        }

        if ( ! empty( $settings['require_https'] ) && ! OneAccess_Crypto::is_https_request() ) {
            $this->fail_sso( 'https_required', 'HTTPS is enforced by Techvizo/RMB Connect.' );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $token    = isset( $_POST['oneaccess_token'] ) ? trim( wp_unslash( $_POST['oneaccess_token'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $site_key = isset( $_POST['oneaccess_site_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['oneaccess_site_key'] ) ) ) : '';

        if ( $token === '' || ! hash_equals( $settings['site_key'], $site_key ) ) {
            OneAccess_Storage::log_event( 'sso.rejected', 'failure', 'Missing token or mismatched site_key.' );
            $this->fail_sso( 'bad_request', 'Invalid authentication request.' );
        }

        $payload = OneAccess_Crypto::verify_sso_token( $token, $settings['site_key'], $secret, (int) $settings['clock_skew'] );
        if ( is_wp_error( $payload ) ) {
            OneAccess_Storage::log_event( 'sso.rejected', 'failure', $payload->get_error_message() );
            $this->fail_sso( $payload->get_error_code(), $payload->get_error_message() );
        }

        $jti = (string) $payload['jti'];

        // Atomic single-use replay protection in custom DB table
        if ( ! OneAccess_Storage::consume_jti( $jti, (int) $payload['exp'] ) ) {
            OneAccess_Storage::log_event(
                'sso.replay_blocked',
                'failure',
                'Blocked reused one-click authentication token.',
                array(
                    'employee_id'    => $payload['employee_id'],
                    'employee_email' => $payload['employee_email'],
                )
            );
            $this->report_outcome_to_platform( $settings, $secret, $jti, 'rejected', 'Token already used (replay blocked)' );
            $this->fail_sso( 'token_reused', 'This one-click authentication link has already been used. Launch a fresh login from OneAccess.' );
        }

        $requested_role = sanitize_key( (string) $payload['wp_role'] );
        $allowed_roles  = is_array( $settings['allowed_roles'] ) ? $settings['allowed_roles'] : array( 'administrator', 'editor', 'shop_manager' );

        if ( ! in_array( $requested_role, $allowed_roles, true ) || ! get_role( $requested_role ) ) {
            $reason = 'Requested WordPress role (' . $requested_role . ') is not permitted on this website.';
            OneAccess_Storage::log_event(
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
            OneAccess_Storage::apply_security_policy( $payload['wp_security_policy'] );
        }
        $security_policy   = OneAccess_Storage::get_security_policy();
        $ephemeral_enabled = ! empty( $security_policy['session_destroy_after_login'] );
        $ephemeral_ttl_sec = max( 300, (int) $security_policy['session_ttl_minutes'] * 60 );

        self::$in_sso_login           = true;
        self::$last_sso_session_token = '';
        $wp_user                      = $this->resolve_login_user( $payload, $requested_role, $settings );
        if ( is_wp_error( $wp_user ) ) {
            self::$in_sso_login = false;
            OneAccess_Storage::log_event( 'sso.provision_failed', 'failure', $wp_user->get_error_message() );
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
            delete_user_meta( $wp_user->ID, '_oneaccess_temp_pass_hash' );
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

        OneAccess_Storage::log_event(
            'sso.login_success',
            'success',
            $ephemeral_enabled
                ? 'One-click ephemeral login established via OneAccess (single-use temporary session password active; auto-destroy in ' . (int) $security_policy['session_ttl_minutes'] . ' min & on logout).'
                : 'One-click login session established via OneAccess.',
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
     * 1) Explicit mapped wp_user_id chosen in OneAccess / site default connected user
     * 2) Existing WP user linked by _oneaccess_employee_id or matching employee email
     * 3) Saved site default_wp_user_id (if its WP role aligns with the authorized role)
     * 4) First non-revoked existing WP user holding the authorized role
     *
     * @return WP_User|WP_Error
     */
    private function resolve_login_user( array $payload, $wp_role, array $settings ) {
        $employee_id    = absint( $payload['employee_id'] );
        $employee_email = sanitize_email( (string) $payload['employee_email'] );
        $target_wp_id   = isset( $payload['wp_user_id'] ) ? absint( $payload['wp_user_id'] ) : 0;

        // 1. Explicit WP User ID selected in OneAccess or mapped to the site's default user
        if ( $target_wp_id > 0 ) {
            $explicit = get_user_by( 'id', $target_wp_id );
            if ( $explicit instanceof WP_User && $explicit->exists() ) {
                if ( get_user_meta( $explicit->ID, '_oneaccess_revoked', true ) === '1' ) {
                    return new WP_Error( 'user_revoked', 'The mapped WordPress user is currently locked by OneAccess.' );
                }
                return $explicit;
            }
        }

        // 2. Previously linked OneAccess user or matching email already present in WordPress (never auto-creates)
        $matches = get_users(
            array(
                'meta_key'   => '_oneaccess_employee_id',
                'meta_value' => (string) $employee_id,
                'number'     => 1,
            )
        );
        $user = ! empty( $matches ) ? $matches[0] : ( is_email( $employee_email ) ? get_user_by( 'email', $employee_email ) : false );

        if ( $user instanceof WP_User && $user->exists() ) {
            if ( get_user_meta( $user->ID, '_oneaccess_revoked', true ) === '1' ) {
                return new WP_Error( 'user_revoked', 'Access for this WordPress account is currently revoked.' );
            }
            if ( get_user_meta( $user->ID, '_oneaccess_managed', true ) === '1' ) {
                $user->set_role( $wp_role );
                update_user_meta( $user->ID, '_oneaccess_last_login', gmdate( 'Y-m-d H:i:s' ) );
            }
            return $user;
        }

        // 3. Connected site default WP user (when its role matches or for administrators)
        $default_id = isset( $settings['default_wp_user_id'] ) ? absint( $settings['default_wp_user_id'] ) : 0;
        if ( $default_id > 0 ) {
            $default_user = get_user_by( 'id', $default_id );
            if ( $default_user instanceof WP_User && $default_user->exists() && get_user_meta( $default_user->ID, '_oneaccess_revoked', true ) !== '1' ) {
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
            if ( $candidate instanceof WP_User && $candidate->exists() && get_user_meta( $candidate->ID, '_oneaccess_revoked', true ) !== '1' ) {
                return $candidate;
            }
        }

        return new WP_Error(
            'no_matching_wp_user',
            "No existing WordPress user found for role '{$wp_role}' on this website. Assign a specific existing WordPress user in OneAccess or create one in WordPress Users."
        );
    }

    /**
     * Prevent revoked or OneAccess-managed accounts from bypassing OneAccess via wp-login.php password auth.
     */
    public function guard_managed_account_login( $user, $username, $password ) {
        if ( $user instanceof WP_User ) {
            if ( get_user_meta( $user->ID, '_oneaccess_revoked', true ) === '1' ) {
                return new WP_Error( 'oneaccess_revoked', 'Access for this account has been revoked centrally by Techvizo/RMB OneAccess.' );
            }
            if ( get_user_meta( $user->ID, '_oneaccess_managed', true ) === '1' ) {
                return new WP_Error( 'oneaccess_sso_only', 'This managed account must sign in exclusively through Techvizo/RMB OneAccess.' );
            }
        }

        return $user;
    }

    public function block_managed_password_reset( $allow, $user_id ) {
        if ( get_user_meta( $user_id, '_oneaccess_managed', true ) === '1' || get_user_meta( $user_id, '_oneaccess_revoked', true ) === '1' ) {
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
     * Store per-token expiry metadata for an ephemeral OneAccess session.
     */
    private function record_ephemeral_session( $user_id, $session_token, $jti, $expires_at ) {
        $user_id  = absint( $user_id );
        $sessions = get_user_meta( $user_id, '_oneaccess_ephemeral_sessions', true );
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

        update_user_meta( $user_id, '_oneaccess_ephemeral_sessions', $sessions );
    }

    /**
     * Enforce strict expiry for ephemeral OneAccess sessions: destroy expired WP session token & rotate password hash.
     */
    public function enforce_ephemeral_session_expiry() {
        if ( ! is_user_logged_in() ) {
            return;
        }

        $user_id  = get_current_user_id();
        $sessions = get_user_meta( $user_id, '_oneaccess_ephemeral_sessions', true );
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
        update_user_meta( $user_id, '_oneaccess_ephemeral_sessions', $sessions );

        wp_clear_auth_cookie();
        wp_set_current_user( 0 );
        self::rotate_user_password_hash( $user_id, 'ephemeral_session_expired' );

        OneAccess_Storage::log_event(
            'sso.ephemeral_session_destroyed',
            'success',
            'Ephemeral OneAccess WordPress login session expired; session token destroyed and account password rotated.',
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

        $policy   = OneAccess_Storage::get_security_policy();
        $sessions = get_user_meta( $uid, '_oneaccess_ephemeral_sessions', true );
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
            update_user_meta( $uid, '_oneaccess_ephemeral_sessions', $sessions );
        }

        delete_user_meta( $uid, '_oneaccess_temp_pass_hash' );
        self::rotate_user_password_hash( $uid, 'ephemeral_logout' );

        OneAccess_Storage::log_event(
            'sso.ephemeral_logout_destroyed',
            'success',
            'WordPress session ended; session destroyed and account password immediately rotated.',
            array( 'wp_user_id' => $uid )
        );
    }

    /**
     * Rotate WordPress account password hashes for all roles configured in the synced OneAccess policy
     * whenever the configured rotation interval has elapsed.
     *
     * @param bool             $force            Force rotation regardless of elapsed interval.
     * @param array<int, int>  $exclude_user_ids Optional WP user IDs to skip (e.g. rotated separately during SSO login).
     * @return int Number of WordPress accounts rotated.
     */
    public static function rotate_due_passwords( $force = false, array $exclude_user_ids = array() ) {
        $settings = OneAccess_Storage::get_settings();
        if ( empty( $settings['connected'] ) ) {
            return 0;
        }

        $policy = OneAccess_Storage::get_security_policy();
        if ( empty( $policy['password_rotation_enabled'] ) || empty( $policy['password_rotation_roles'] ) ) {
            return 0;
        }

        $interval_seconds = max( 900, (int) $policy['password_rotation_interval_minutes'] * 60 );
        $last_run         = isset( $policy['last_password_rotation_at'] ) ? (int) $policy['last_password_rotation_at'] : 0;

        if ( ! $force && $last_run > 0 && ( time() - $last_run ) < $interval_seconds ) {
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
                $user_last_rot_raw = (string) get_user_meta( $uid, '_oneaccess_password_rotated_at', true );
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

        $settings                              = OneAccess_Storage::get_settings();
        $settings['last_password_rotation_at'] = $now;
        OneAccess_Storage::save_settings( $settings );

        if ( $rotated > 0 ) {
            OneAccess_Storage::log_event(
                'wp.passwords_rotated',
                'success',
                'Rotated passwords for ' . $rotated . ' WordPress account(s) across roles [' . implode( ', ', $policy['password_rotation_roles'] ) . '] (interval: ' . (int) $policy['password_rotation_interval_minutes'] . ' min, source: ' . $policy['source'] . ').'
            );
        }

        return $rotated;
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

        if ( ! function_exists( 'wp_hash_password' ) || ! function_exists( 'wp_generate_password' ) ) {
            require_once ABSPATH . WPINC . '/pluggable.php';
        }

        $raw_password = ( is_string( $plaintext_password ) && $plaintext_password !== '' )
            ? $plaintext_password
            : wp_generate_password( 24, true, false );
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
        update_user_meta( $uid, '_oneaccess_password_rotated_at', gmdate( 'c' ) );
        OneAccess_Storage::store_rotated_password_meta( $uid, $raw_password, $reason );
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
     * Push any background-rotated encrypted WordPress credentials (cron, logout, expiry) to OneAccess.
     */
    public static function flush_rotated_credentials_to_platform() {
        if ( empty( self::$dirty_credential_user_ids ) ) {
            return;
        }

        $settings = OneAccess_Storage::get_settings();
        $secret   = OneAccess_Storage::get_site_secret();

        if ( empty( $settings['connected'] ) || empty( $settings['platform_url'] ) || empty( $settings['site_key'] ) || $secret === '' ) {
            self::$dirty_credential_user_ids = array();
            return;
        }

        $ids = array_values( self::$dirty_credential_user_ids );
        self::$dirty_credential_user_ids = array();

        $credentials = OneAccess_Storage::export_encrypted_wp_credentials( $ids );
        if ( empty( $credentials ) ) {
            return;
        }

        $path     = '/api/v1/plugin/sync-wp-credentials';
        $endpoint = rtrim( $settings['platform_url'], '/' ) . $path;
        $raw_body = wp_json_encode( array( 'wp_rotated_credentials' => $credentials ) );
        $headers  = OneAccess_Crypto::build_request_headers(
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
                'sslverify' => OneAccess_Updater::platform_sslverify( $settings ),
                'headers'   => $headers,
                'body'      => $raw_body,
            )
        );
    }

    /**
     * Send signed login confirmation or rejection back to the OneAccess Laravel API.
     */
    private function report_outcome_to_platform( array $settings, $secret, $jti, $outcome, $reason = '', $wp_user_id = null ) {
        $endpoint = ! empty( $settings['confirm_endpoint'] )
            ? $settings['confirm_endpoint']
            : ( ! empty( $settings['platform_url'] ) ? rtrim( $settings['platform_url'], '/' ) . '/api/v1/plugin/confirm-login' : '' );

        if ( $endpoint === '' ) {
            return;
        }

        $sync_ids    = array_values( array_unique( array_filter( array_merge( array_values( self::$dirty_credential_user_ids ), $wp_user_id ? array( absint( $wp_user_id ) ) : array() ) ) ) );
        $credentials = ! empty( $sync_ids ) ? OneAccess_Storage::export_encrypted_wp_credentials( $sync_ids ) : array();
        if ( ! empty( $sync_ids ) ) {
            self::clear_dirty_credentials( $sync_ids );
        }

        $body_data = array(
            'jti'                    => $jti,
            'outcome'                => $outcome,
            'reason'                 => $reason,
            'wp_user_id'             => $wp_user_id,
            'client_ip'              => OneAccess_Storage::client_ip(),
            'wp_rotated_credentials' => $credentials,
        );

        $raw_body = wp_json_encode( $body_data );
        $headers  = OneAccess_Crypto::build_request_headers(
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
                'sslverify' => OneAccess_Updater::platform_sslverify( $settings ),
                'headers'   => $headers,
                'body'      => $raw_body,
            )
        );
    }

    private function fail_sso( $code, $message ) {
        wp_die(
            '<h1>OneAccess Authentication Rejected</h1><p>' . esc_html( $message ) . '</p><p><small>Error code: ' . esc_html( $code ) . '</small></p>',
            'OneAccess Authentication Failed',
            array( 'response' => 403 )
        );
    }
}
