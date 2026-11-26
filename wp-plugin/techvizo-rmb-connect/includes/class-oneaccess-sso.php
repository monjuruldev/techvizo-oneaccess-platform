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

    public function register() {
        // Intercept POST /?oneaccess_sso=callback before template rendering
        add_action( 'init', array( $this, 'handle_sso_callback' ), 1 );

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

        self::$in_sso_login = true;
        $wp_user            = $this->resolve_login_user( $payload, $requested_role, $settings );
        if ( is_wp_error( $wp_user ) ) {
            self::$in_sso_login = false;
            OneAccess_Storage::log_event( 'sso.provision_failed', 'failure', $wp_user->get_error_message() );
            $this->report_outcome_to_platform( $settings, $secret, $jti, 'rejected', $wp_user->get_error_message() );
            $this->fail_sso( $wp_user->get_error_code(), $wp_user->get_error_message() );
        }

        // Establish WordPress authenticated session
        wp_clear_auth_cookie();
        wp_set_current_user( $wp_user->ID, $wp_user->user_login );
        wp_set_auth_cookie( $wp_user->ID, false, OneAccess_Crypto::is_https_request() );
        do_action( 'wp_login', $wp_user->user_login, $wp_user );
        self::$in_sso_login = false;

        OneAccess_Storage::log_event(
            'sso.login_success',
            'success',
            'One-click login session established via OneAccess.',
            array(
                'employee_id'    => $payload['employee_id'],
                'employee_email' => $payload['employee_email'],
                'wp_user_id'     => $wp_user->ID,
                'wp_role'        => $requested_role,
            )
        );

        $this->report_outcome_to_platform( $settings, $secret, $jti, 'consumed', '', $wp_user->ID );

        $redirect_path = ! empty( $payload['redirect_to'] ) ? (string) $payload['redirect_to'] : '/wp-admin/';
        if ( strpos( $redirect_path, 'http://' ) === 0 || strpos( $redirect_path, 'https://' ) === 0 ) {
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
     * Send signed login confirmation or rejection back to the OneAccess Laravel API.
     */
    private function report_outcome_to_platform( array $settings, $secret, $jti, $outcome, $reason = '', $wp_user_id = null ) {
        $endpoint = ! empty( $settings['confirm_endpoint'] )
            ? $settings['confirm_endpoint']
            : ( ! empty( $settings['platform_url'] ) ? rtrim( $settings['platform_url'], '/' ) . '/api/v1/plugin/confirm-login' : '' );

        if ( $endpoint === '' ) {
            return;
        }

        $body_data = array(
            'jti'        => $jti,
            'outcome'    => $outcome,
            'reason'     => $reason,
            'wp_user_id' => $wp_user_id,
            'client_ip'  => OneAccess_Storage::client_ip(),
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
