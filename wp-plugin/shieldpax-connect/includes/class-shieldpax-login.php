<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ShieldPax_Login {
    public static function register() {
        add_action( 'login_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
        add_filter( 'login_body_class', array( __CLASS__, 'body_class' ) );
        add_filter( 'login_headerurl', array( __CLASS__, 'home_url' ) );
        add_filter( 'login_headertext', array( __CLASS__, 'site_name' ) );
    }

    public static function enqueue() {
        wp_enqueue_style( 'shieldpax-login', SHIELDPASS_CONNECT_URL . 'assets/login.css', array( 'login' ), SHIELDPASS_CONNECT_VERSION );
    }

    public static function body_class( $classes ) {
        $classes[] = 'shieldpax-login';

        return $classes;
    }

    public static function home_url() {
        return home_url( '/' );
    }

    public static function site_name() {
        return esc_html( get_bloginfo( 'name' ) );
    }
}
