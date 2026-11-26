<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class OneAccess_Crypto {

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
            'X-OneAccess-Site-Key'  => $site_key,
            'X-OneAccess-Timestamp' => $timestamp,
            'X-OneAccess-Nonce'     => $nonce,
            'X-OneAccess-Signature' => $signature,
        );
    }

    /**
     * Verify signed REST request coming from the central OneAccess Laravel server.
     *
     * @return true|WP_Error
     */
    public static function verify_rest_request( WP_REST_Request $request, $expected_path ) {
        $settings = OneAccess_Storage::get_settings();
        $secret   = OneAccess_Storage::get_site_secret();

        if ( empty( $settings['site_key'] ) || empty( $secret ) ) {
            return new WP_Error( 'oneaccess_not_configured', 'Techvizo/RMB Connect is not configured on this site.', array( 'status' => 401 ) );
        }

        if ( ! empty( $settings['require_https'] ) && ! is_ssl() ) {
            return new WP_Error( 'oneaccess_https_required', 'HTTPS is required for OneAccess requests.', array( 'status' => 403 ) );
        }

        $site_key  = (string) $request->get_header( 'x_oneaccess_site_key' );
        $timestamp = (string) $request->get_header( 'x_oneaccess_timestamp' );
        $nonce     = (string) $request->get_header( 'x_oneaccess_nonce' );
        $signature = (string) $request->get_header( 'x_oneaccess_signature' );

        if ( ! hash_equals( $settings['site_key'], $site_key ) ) {
            OneAccess_Storage::log_event( 'rest.auth_failed', 'failure', 'Rejected REST request with mismatched site_key.' );
            return new WP_Error( 'oneaccess_bad_site_key', 'Site key mismatch.', array( 'status' => 401 ) );
        }

        if ( $timestamp === '' || ! ctype_digit( $timestamp ) || $nonce === '' || $signature === '' ) {
            return new WP_Error( 'oneaccess_missing_headers', 'Missing authentication headers.', array( 'status' => 401 ) );
        }

        $skew = max( 10, (int) $settings['clock_skew'] );
        if ( abs( time() - (int) $timestamp ) > $skew ) {
            OneAccess_Storage::log_event( 'rest.timestamp_expired', 'failure', 'Rejected REST request outside allowed timestamp skew window.' );
            return new WP_Error( 'oneaccess_timestamp_skew', 'Request timestamp outside allowed clock skew window.', array( 'status' => 401 ) );
        }

        $raw_body = $request->get_body();
        $expected = self::compute_request_signature( $secret, $request->get_method(), $expected_path, $timestamp, $nonce, $raw_body );

        if ( ! hash_equals( $expected, $signature ) ) {
            OneAccess_Storage::log_event( 'rest.bad_signature', 'failure', 'Rejected REST request with invalid HMAC signature.' );
            return new WP_Error( 'oneaccess_bad_signature', 'Invalid HMAC signature.', array( 'status' => 401 ) );
        }

        // Atomic replay check on request nonce
        $nonce_key = 'rest_' . hash( 'sha256', $nonce );
        if ( ! OneAccess_Storage::consume_jti( $nonce_key, time() + ( $skew * 3 ) ) ) {
            OneAccess_Storage::log_event( 'rest.replay_blocked', 'failure', 'Blocked replayed REST API nonce.' );
            return new WP_Error( 'oneaccess_replay', 'Replayed request nonce rejected.', array( 'status' => 401 ) );
        }

        return true;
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
}
