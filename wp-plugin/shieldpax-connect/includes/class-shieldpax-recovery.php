<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ShieldPax_Recovery {
    private const PARAM = 'shieldpax_recovery';
    private static $requested = false;

    public static function register() {
        add_action( 'login_form', array( __CLASS__, 'render_form_field' ) );
        add_filter( 'authenticate', array( __CLASS__, 'authenticate' ), PHP_INT_MAX, 3 );
    }

    public static function allow_form( $action ) {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        $input = $method === 'POST' ? $_POST : $_GET;
        self::$requested = ! is_multisite() && $action === 'login'
            && in_array( $method, array( 'GET', 'POST' ), true )
            && ( $input[ self::PARAM ] ?? '' ) === '1';

        return self::$requested;
    }

    public static function login_url() {
        return add_query_arg( self::PARAM, '1', site_url( 'wp-login.php', 'login' ) );
    }

    public static function render_form_field() {
        if ( self::$requested ) {
            echo '<input type="hidden" name="shieldpax_recovery" value="1">';
        }
    }

    public static function can_use_vault( WP_User $user ) {
        return ! is_multisite() && $user->exists() && ! empty( $user->roles )
            && get_user_meta( $user->ID, '_shieldpass_managed', true ) !== '1'
            && get_user_meta( $user->ID, '_shieldpass_revoked', true ) !== '1';
    }

    public static function is_enrolled( WP_User $user ) {
        return self::can_use_vault( $user )
            && get_user_meta( $user->ID, '_shieldpass_password_rotation_reason', true ) === 'manual_rotation';
    }

    public static function authenticate( $user, $username, $password ) {
        if ( ! self::$requested || ! ( $user instanceof WP_User ) ) {
            return $user;
        }

        $encrypted = (string) get_user_meta( $user->ID, '_shieldpass_rotated_pass_enc', true );
        $stored = $encrypted !== '' ? ShieldPass_Storage::decrypt_local( $encrypted ) : '';
        if ( ! self::can_use_vault( $user ) || $stored === '' || ! is_string( $password )
            || ! hash_equals( $stored, $password ) || ! wp_check_password( $password, $user->user_pass, $user->ID ) ) {
            return new WP_Error( 'shieldpax_recovery_denied', 'The WordPress recovery credentials are invalid.' );
        }

        return $user;
    }
}
