<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ShieldPax_Folder {
    private const OLD_ENTRY = 'shieldpass-connect/shieldpass-connect.php';
    private const NEW_ENTRY = 'shieldpax-connect/shieldpax-connect.php';

    public static function register() {
        add_action( 'admin_post_shieldpax_move_folder', array( __CLASS__, 'handle' ) );
    }

    public static function render() {
        if ( SHIELDPASS_CONNECT_BASENAME !== self::OLD_ENTRY || is_multisite() || ! current_user_can( 'update_plugins' ) ) {
            return;
        }
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sp-card">
            <h3 class="sp-card-title">Move to the ShieldPax plugin folder</h3>
            <p class="sp-card-sub">Keep this site's connection and settings while moving the active plugin to <code>shieldpax-connect</code>.</p>
            <input type="hidden" name="action" value="shieldpax_move_folder">
            <?php wp_nonce_field( 'shieldpax_move_folder' ); ?>
            <button type="submit" class="sp-btn sp-btn-secondary">Move Plugin Folder</button>
        </form>
        <?php
    }

    public static function handle() {
        if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'update_plugins' ) ) {
            wp_die( 'You do not have permission to move this plugin.', '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'shieldpax_move_folder' );

        if ( SHIELDPASS_CONNECT_BASENAME !== self::OLD_ENTRY || is_multisite() ) {
            wp_die( 'This installation cannot run the folder move.', '', array( 'response' => 409 ) );
        }

        $result = self::move_plugin();
        wp_safe_redirect( add_query_arg( array(
            'page' => 'shieldpass-connect',
            'tab' => 'connection',
            'sp_notice_type' => is_wp_error( $result ) ? 'error' : 'success',
            'sp_notice_msg' => rawurlencode( is_wp_error( $result ) ? $result->get_error_message() : 'ShieldPax is active from the shieldpax-connect folder.' ),
        ), admin_url( 'options-general.php' ) ) );
        exit;
    }

    private static function move_plugin() {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        $root = trailingslashit( WP_PLUGIN_DIR );
        $source = $root . dirname( self::OLD_ENTRY );
        $target = $root . dirname( self::NEW_ENTRY );
        $lock = @fopen( $root . '.shieldpax-move.lock', 'c' );
        if ( $lock === false ) {
            return new WP_Error( 'plugin_folder_read_only', 'The WordPress plugins directory must be writable to move the plugin.' );
        }

        try {
            if ( ! flock( $lock, LOCK_EX | LOCK_NB ) || file_exists( $target ) || is_link( $target )
                || is_link( $source ) || ! is_plugin_active( self::OLD_ENTRY ) ) {
                return new WP_Error( 'plugin_folder_conflict', 'The plugin cannot move while another move is running or the ShieldPax folder already exists.' );
            }
            if ( get_filesystem_method( array(), $root ) !== 'direct' || ! WP_Filesystem( false, $root ) ) {
                return new WP_Error( 'plugin_folder_access', 'Direct WordPress filesystem access is required for a safe plugin move.' );
            }

            global $wp_filesystem;
            $suffix = wp_generate_uuid4();
            $stage = $root . '.shieldpax-staging-' . $suffix;
            if ( ! $wp_filesystem->mkdir( $stage ) ) {
                return new WP_Error( 'plugin_folder_stage', 'Could not prepare the new folder. The current plugin is still active.' );
            }
            $installed = false;
            try {
                $copied = copy_dir( $source, $stage );
                if ( is_wp_error( $copied )
                    || ! $wp_filesystem->move( $stage . '/' . basename( self::OLD_ENTRY ), $stage . '/' . basename( self::NEW_ENTRY ) )
                    || ! $wp_filesystem->move( $stage, $target ) ) {
                    return new WP_Error( 'plugin_folder_copy', 'Could not copy the plugin. The current plugin is still active.' );
                }
                $installed = true;

                $active = (array) get_option( 'active_plugins', array() );
                foreach ( $active as &$entry ) {
                    if ( $entry === self::OLD_ENTRY ) {
                        $entry = self::NEW_ENTRY;
                    }
                }
                unset( $entry );
                $active = array_values( array_unique( $active ) );
                if ( ! in_array( self::NEW_ENTRY, $active, true ) || ! update_option( 'active_plugins', $active ) ) {
                    return new WP_Error( 'plugin_folder_activate', 'Could not switch the active plugin. The current plugin is still active.' );
                }
                $installed = false;
                $retired = $wp_filesystem->move( $source, $root . '.shieldpax-previous-' . $suffix );
                delete_transient( ShieldPass_Updater::CACHE_KEY );
                wp_clean_plugins_cache();

                return $retired
                    ? true
                    : new WP_Error( 'plugin_folder_retire', 'ShieldPax is active from the shieldpax-connect folder. The old inactive folder could not be moved and may be removed by your host.' );
            } finally {
                if ( $installed ) {
                    $wp_filesystem->delete( $target, true );
                }
                if ( $wp_filesystem->is_dir( $stage ) ) {
                    $wp_filesystem->delete( $stage, true );
                }
            }
        } finally {
            fclose( $lock );
        }
    }
}
