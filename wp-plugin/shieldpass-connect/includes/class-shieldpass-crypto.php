<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ShieldPass_Crypto {

    public static function base64url_encode( $data ) {
        return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
    }

    public static function base64url_decode( $data ) {
        $remainder = strlen( $data ) % 4;
        if ( $remainder !== 0 ) {
            $data .= str_repeat( '=', 4 - $remainder );
        }
        return base64_decode( strtr( $data, '-_', '+/' ), true );
    }

    public static function compute_request_signature( $secret, $method, $path, $timestamp, $nonce, $raw_body = '' ) {
        $canonical = implode(
            "\n",
            array(
                strtoupper( (string) $method ),
                '/' . ltrim( (string) $path, '/' ),
                (string) $timestamp,
                (string) $nonce,
                hash( 'sha256', (string) $raw_body ),
            )
        );

        return hash_hmac( 'sha256', $canonical, (string) $secret );
    }

    public static function build_request_headers( $site_key, $secret, $method, $path, $raw_body = '' ) {
        $timestamp = (string) time();
        $nonce     = bin2hex( random_bytes( 16 ) );
        $signature = self::compute_request_signature( $secret, $method, $path, $timestamp, $nonce, $raw_body );

        return array(
            'Content-Type'          => 'application/json',
            'Accept'                => 'application/json',
            'X-ShieldPass-Site-Key'  => $site_key,
            'X-ShieldPass-Timestamp' => $timestamp,
            'X-ShieldPass-Nonce'     => $nonce,
            'X-ShieldPass-Signature' => $signature,
        );
    }

    /**
     * Accurately detect HTTPS behind reverse proxies, load balancers, and Cloudflare SSL.
     *
     * @return bool
     */
    public static function is_https_request() {
        if ( function_exists( 'is_ssl' ) && is_ssl() ) {
            return true;
        }
        if ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && strtolower( (string) $_SERVER['HTTP_X_FORWARDED_PROTO'] ) === 'https' ) {
            return true;
        }
        if ( isset( $_SERVER['HTTP_X_FORWARDED_SSL'] ) && strtolower( (string) $_SERVER['HTTP_X_FORWARDED_SSL'] ) === 'on' ) {
            return true;
        }
        if ( isset( $_SERVER['HTTP_CF_VISITOR'] ) && strpos( (string) $_SERVER['HTTP_CF_VISITOR'], '"scheme":"https"' ) !== false ) {
            return true;
        }
        return false;
    }

    /**
     * Verify signed REST request coming from the central ShieldPass Laravel server.
     *
     * @return true|WP_Error
     */
    public static function verify_rest_request( WP_REST_Request $request, $expected_path, $allow_signed_over_http = false ) {
        return self::verify_raw_rest_request(
            (string) $request->get_method(),
            (string) $expected_path,
            (string) $request->get_header( 'x_shieldpass_site_key' ),
            (string) $request->get_header( 'x_shieldpass_timestamp' ),
            (string) $request->get_header( 'x_shieldpass_nonce' ),
            (string) $request->get_header( 'x_shieldpass_signature' ),
            (string) $request->get_body(),
            $allow_signed_over_http
        );
    }

    /**
     * Verify raw HMAC-signed server-to-server request (shared by WP REST API and query fallback).
     *
     * @return true|WP_Error
     */
    public static function verify_raw_rest_request( $method, $expected_path, $site_key, $timestamp, $nonce, $signature, $raw_body = '', $allow_signed_over_http = false ) {
        $settings = ShieldPass_Storage::get_settings();
        $secret   = ShieldPass_Storage::get_site_secret();

        if ( empty( $settings['site_key'] ) || empty( $secret ) ) {
            return new WP_Error( 'shieldpass_not_configured', 'ShieldPass Connect is not configured on this site.', array( 'status' => 401 ) );
        }

        if ( ! $allow_signed_over_http && ! empty( $settings['require_https'] ) && ! self::is_https_request() ) {
            return new WP_Error( 'shieldpass_https_required', 'HTTPS is required for ShieldPass requests.', array( 'status' => 403 ) );
        }

        if ( ! hash_equals( (string) $settings['site_key'], (string) $site_key ) ) {
            ShieldPass_Storage::log_event( 'rest.auth_failed', 'failure', 'Rejected REST request with mismatched site_key.' );
            return new WP_Error( 'shieldpass_bad_site_key', 'Site key mismatch.', array( 'status' => 401 ) );
        }

        if ( $timestamp === '' || ! ctype_digit( (string) $timestamp ) || $nonce === '' || $signature === '' ) {
            return new WP_Error( 'shieldpass_missing_headers', 'Missing authentication headers.', array( 'status' => 401 ) );
        }

        $skew = max( 10, (int) $settings['clock_skew'] );
        if ( abs( time() - (int) $timestamp ) > $skew ) {
            ShieldPass_Storage::log_event( 'rest.timestamp_expired', 'failure', 'Rejected REST request outside allowed timestamp skew window.' );
            return new WP_Error( 'shieldpass_timestamp_skew', 'Request timestamp outside allowed clock skew window.', array( 'status' => 401 ) );
        }

        $expected = self::compute_request_signature( $secret, $method, $expected_path, $timestamp, $nonce, $raw_body );

        if ( ! hash_equals( $expected, (string) $signature ) ) {
            ShieldPass_Storage::log_event( 'rest.bad_signature', 'failure', 'Rejected REST request with invalid HMAC signature.' );
            return new WP_Error( 'shieldpass_bad_signature', 'Invalid HMAC signature.', array( 'status' => 401 ) );
        }

        // Atomic replay check on request nonce
        $nonce_key = 'rest_' . hash( 'sha256', (string) $nonce );
        if ( ! ShieldPass_Storage::consume_jti( $nonce_key, time() + ( $skew * 3 ) ) ) {
            ShieldPass_Storage::log_event( 'rest.replay_blocked', 'failure', 'Blocked replayed REST API nonce.' );
            return new WP_Error( 'shieldpass_replay', 'Replayed request nonce rejected.', array( 'status' => 401 ) );
        }

        return true;
    }

    /**
     * Verify signed remote unlock proof returned by ShieldPass when an Admin disconnects the site.
     *
     * @return bool
     */
    public static function verify_unlock_signature( $site_key, $secret, $ts, $sig, $clock_skew = 120 ) {
        if ( $site_key === '' || $secret === '' || $sig === '' || ! ctype_digit( (string) $ts ) ) {
            return false;
        }
        if ( abs( time() - (int) $ts ) > max( 30, (int) $clock_skew ) ) {
            return false;
        }
        $expected = hash_hmac( 'sha256', "unlock\n{$site_key}\n{$ts}", (string) $secret );
        return hash_equals( $expected, (string) $sig );
    }

    /**
     * Verify signed SSO login token payload and signature.
     *
     * @return array|WP_Error
     */
    public static function verify_sso_token( $token, $site_key, $secret, $clock_skew = 30 ) {
        $parts = explode( '.', (string) $token );
        if ( count( $parts ) !== 2 ) {
            return new WP_Error( 'malformed_token', 'Malformed authentication token.' );
        }

        list( $encoded_payload, $encoded_sig ) = $parts;
        $expected_sig = self::base64url_encode( hash_hmac( 'sha256', $encoded_payload, $secret, true ) );

        if ( ! hash_equals( $expected_sig, $encoded_sig ) ) {
            return new WP_Error( 'invalid_signature', 'Authentication token signature verification failed.' );
        }

        $json = self::base64url_decode( $encoded_payload );
        if ( $json === false ) {
            return new WP_Error( 'invalid_encoding', 'Token payload decoding failed.' );
        }

        $payload = json_decode( $json, true );
        if ( ! is_array( $payload ) ) {
            return new WP_Error( 'invalid_json', 'Token payload is not valid JSON.' );
        }

        $required = array( 'site_key', 'jti', 'iat', 'exp', 'employee_id', 'employee_email', 'wp_role' );
        foreach ( $required as $field ) {
            if ( empty( $payload[ $field ] ) ) {
                return new WP_Error( 'missing_claim', 'Missing required claim: ' . $field );
            }
        }

        if ( ! hash_equals( (string) $site_key, (string) $payload['site_key'] ) ) {
            return new WP_Error( 'site_key_mismatch', 'Token was not issued for this WordPress website.' );
        }

        $now  = time();
        $skew = max( 10, (int) $clock_skew );

        if ( $now > ( (int) $payload['exp'] + $skew ) ) {
            return new WP_Error( 'token_expired', 'Authentication token has expired.' );
        }

        if ( (int) $payload['iat'] > ( $now + $skew ) ) {
            return new WP_Error( 'token_future', 'Authentication token timestamp is in the future.' );
        }

        return $payload;
    }

    /**
     * Encrypt a rotated WordPress password for transit to ShieldPass using AES-256-GCM
     * keyed by the website's shared 256-bit site_secret (matches Laravel SigningService::decryptFromSite).
     *
     * @param string $plaintext
     * @param string $secret
     * @return string
     */
    public static function encrypt_for_platform( $plaintext, $secret ) {
        if ( ! is_string( $plaintext ) || $plaintext === '' || ! is_string( $secret ) || $secret === '' ) {
            return '';
        }

        if ( ! function_exists( 'openssl_encrypt' ) || ! in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
            return '';
        }

        $key = hash( 'sha256', "shieldpass-wp-cred\n" . $secret, true );
        $iv  = random_bytes( 12 );
        $tag = '';
        $ct  = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );

        if ( $ct === false ) {
            return '';
        }

        return 'g1:' . base64_encode( $iv . $tag . $ct );
    }
}
