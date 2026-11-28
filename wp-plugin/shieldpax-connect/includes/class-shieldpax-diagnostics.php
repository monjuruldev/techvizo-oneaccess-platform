<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ShieldPax_Diagnostics {
    public static function register() {
        add_action( 'wp_ajax_shieldpax_diagnostics', array( __CLASS__, 'ajax' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
    }

    public static function enqueue( $hook ) {
        if ( $hook === 'settings_page_shieldpass-connect' ) {
            wp_enqueue_script( 'shieldpax-diagnostics', SHIELDPASS_CONNECT_URL . 'assets/diagnostics.js', array(), SHIELDPASS_CONNECT_VERSION, true );
        }
    }

    public static function render() {
        ?>
        <div class="sp-card" id="sp-diagnostics" data-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'shieldpax_diagnostics' ) ); ?>">
            <h3 class="sp-card-title">Connection diagnostics</h3>
            <p class="sp-card-sub">Check the live ShieldPax connection.</p>
            <button type="button" class="sp-btn sp-btn-secondary">Health Check</button>
            <div id="sp-diagnostic-progress" style="margin-top:14px;" hidden>
                <div style="display:flex;align-items:center;gap:10px;">
                    <progress max="100" value="0" aria-label="Diagnostic progress" style="width:min(360px,85%);accent-color:#0284c7;height:14px;"></progress>
                    <output>0%</output>
                </div>
                <p role="status" aria-live="polite" style="margin:.45rem 0 0;"></p>
            </div>
        </div>
        <?php
    }

    public static function ajax() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
        }
        check_ajax_referer( 'shieldpax_diagnostics', 'nonce' );
        if ( ! ShieldPass_Admin::is_locked_connected() ) {
            wp_send_json_error( array( 'message' => 'Connect this site to ShieldPax before running diagnostics.' ), 409 );
        }

        if ( isset( $_POST['operation'] ) && $_POST['operation'] !== 'health' ) {
            wp_send_json_error( array( 'message' => 'Run website sync from ShieldPax Client Websites.' ), 400 );
        }
        $start = microtime( true );
        $settings = ShieldPass_Storage::get_settings();
        $path = '/api/v1/plugin/status';
        $payload = array( 'plugin_version' => SHIELDPASS_CONNECT_VERSION );
        $secret = ShieldPass_Storage::get_site_secret();
        $body = wp_json_encode( $payload );
        $response = wp_remote_post( rtrim( $settings['platform_url'], '/' ) . $path, array(
            'timeout' => 12,
            'redirection' => 0,
            'sslverify' => ShieldPass_Updater::platform_sslverify( $settings ),
            'headers' => ShieldPass_Crypto::build_request_headers( $settings['site_key'], $secret, 'POST', $path, $body ),
            'body' => $body,
        ) );
        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array( 'message' => 'WordPress could not reach ShieldPax. Check the connection and try again.' ), 502 );
        }
        $status = wp_remote_retrieve_response_code( $response );
        $result = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ShieldPass_Updater::handle_remote_unlock_response( $settings, $secret, $result ) ) {
            wp_send_json_error( array( 'message' => 'ShieldPax authorized a remote disconnect.' ), 502 );
        }
        if ( $status !== 200 || ! is_array( $result ) || ( $result['status'] ?? '' ) !== 'connected' ) {
            wp_send_json_error( array( 'message' => sprintf( 'ShieldPax did not confirm the request (HTTP %d).', $status ) ), 502 );
        }

        wp_send_json_success( array(
            'progress' => 100,
            'message' => sprintf( 'ShieldPax connection verified in %d ms.', (int) round( ( microtime( true ) - $start ) * 1000 ) ),
        ) );
    }
}
