<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ShieldPax_Diagnostics {
    private const LOG_BATCH = 50;
    private const VAULT_BATCH = 100;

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
            <p class="sp-card-sub">Check the live connection or sync site inventory, users, pending activity and encrypted vault records.</p>
            <div style="display:flex;flex-wrap:wrap;gap:8px;">
                <button type="button" class="sp-btn sp-btn-secondary" data-operation="health">Health Check</button>
                <button type="button" class="sp-btn sp-btn-primary" data-operation="start">Sync All</button>
            </div>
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

        $operation = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
        $settings = ShieldPass_Storage::get_settings();
        if ( $operation === 'health' ) {
            $start = microtime( true );
            $result = self::send( '/api/v1/plugin/status', array( 'plugin_version' => SHIELDPASS_CONNECT_VERSION ), 'connected', $settings );
            if ( is_wp_error( $result ) ) {
                self::send_error( $result );
            }
            wp_send_json_success( array(
                'progress' => 100,
                'message' => sprintf( 'ShieldPax connection verified in %d ms.', (int) round( ( microtime( true ) - $start ) * 1000 ) ),
            ) );
        }

        $key_prefix = 'shieldpax_sync_' . get_current_user_id() . '_';
        $site = hash( 'sha256', (string) $settings['site_key'] );
        if ( $operation === 'start' ) {
            $window = ShieldPass_Storage::sync_log_window();
            $users = get_users( array( 'fields' => 'ID', 'meta_key' => '_shieldpass_rotated_pass_enc', 'orderby' => 'ID', 'order' => 'ASC' ) );
            $run = array(
                'id' => wp_generate_uuid4(),
                'site' => $site,
                'last_log' => $window['last_id'],
                'log_batches' => (int) ceil( $window['count'] / self::LOG_BATCH ),
                'users' => array_map( 'absint', $users ),
                'done' => 0,
            );
            $run['total'] = 1 + $run['log_batches'] + (int) ceil( count( $run['users'] ) / self::VAULT_BATCH );
            if ( ! set_transient( $key_prefix . $run['id'], $run, 30 * MINUTE_IN_SECONDS ) ) {
                wp_send_json_error( array( 'message' => 'Could not start sync. Check WordPress database access.' ), 500 );
            }
            wp_send_json_success( array( 'run' => $run['id'], 'progress' => 0, 'message' => 'Syncing site inventory and WordPress users…' ) );
        }

        $run_id = isset( $_POST['run'] ) ? sanitize_text_field( wp_unslash( $_POST['run'] ) ) : '';
        if ( $operation !== 'next' || ! wp_is_uuid( $run_id, 4 ) ) {
            wp_send_json_error( array( 'message' => 'This sync expired. Start Sync All again.' ), 409 );
        }
        $key = $key_prefix . $run_id;
        $run = get_transient( $key );
        if ( ! is_array( $run ) || $run['site'] !== $site ) {
            wp_send_json_error( array( 'message' => 'This sync expired. Start Sync All again.' ), 409 );
        }

        $result = self::sync_next( $run, $settings );
        if ( is_wp_error( $result ) ) {
            delete_transient( $key );
            self::send_error( $result );
        }
        $run['done']++;
        $progress = (int) floor( 100 * $run['done'] / $run['total'] );
        if ( $progress === 100 ) {
            delete_transient( $key );
        } elseif ( ! set_transient( $key, $run, 30 * MINUTE_IN_SECONDS ) ) {
            wp_send_json_error( array( 'message' => 'Sync stopped because its progress could not be saved. Start Sync All again.' ), 500 );
        }

        wp_send_json_success( array(
            'progress' => $progress,
            'message' => $progress === 100 ? 'Sync complete.' : $result,
        ) );
    }

    private static function sync_next( array $run, array $settings ) {
        $completed = $run['done'];
        if ( $completed === 0 ) {
            $result = ShieldPass_Updater::send_heartbeat( false );
            if ( empty( $result['ok'] ) || ! empty( $result['unlocked'] ) ) {
                return new WP_Error( 'sync_inventory_failed', $result['message'] );
            }

            return 'Site inventory and WordPress users synced.';
        }
        if ( $completed <= $run['log_batches'] ) {
            return ShieldPass_Activity::flush_unsynced_logs( true, $run['last_log'] )
                ? sprintf( 'Synced activity batch %d of %d.', $completed, $run['log_batches'] )
                : new WP_Error( 'sync_logs_failed', 'The activity log batch was not accepted by ShieldPax.' );
        }

        $offset = ( $completed - $run['log_batches'] - 1 ) * self::VAULT_BATCH;
        $ids = array_slice( $run['users'], $offset, self::VAULT_BATCH );
        $credentials = ShieldPass_Storage::export_encrypted_wp_credentials( $ids );
        if ( count( $credentials ) !== count( $ids ) ) {
            return new WP_Error( 'vault_records_changed', 'Some vault records changed or could not be read. Check the vault and run Sync All again.' );
        }
        $result = self::send( '/api/v1/plugin/sync-wp-credentials', array( 'wp_rotated_credentials' => $credentials ), 'synced', $settings );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        if ( (int) ( $result['stored'] ?? 0 ) !== count( $credentials ) ) {
            return new WP_Error( 'credential_sync_incomplete', 'ShieldPax could not store every encrypted password record in this batch.' );
        }

        return 'Encrypted vault batch synced.';
    }

    private static function send( $path, array $payload, $expected, array $settings ) {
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
            return new WP_Error( 'diagnostic_unreachable', 'WordPress could not reach ShieldPax. Check the connection and try again.' );
        }
        $status = wp_remote_retrieve_response_code( $response );
        $result = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ShieldPass_Updater::handle_remote_unlock_response( $settings, $secret, $result ) ) {
            return new WP_Error( 'diagnostic_disconnected', 'ShieldPax authorized a remote disconnect. Reconnect before syncing.' );
        }
        if ( $status !== 200 || ! is_array( $result ) || ( $result['status'] ?? '' ) !== $expected ) {
            return new WP_Error( 'diagnostic_rejected', sprintf( 'ShieldPax did not confirm the request (HTTP %d).', $status ) );
        }

        return $result;
    }

    private static function send_error( WP_Error $error ) {
        wp_send_json_error( array( 'message' => $error->get_error_message() ), 502 );
    }
}
