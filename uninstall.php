<?php
/**
 * Uninstall cleanup for Autoload Sentinel - Security & Options Monitor.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eosite_guard_settings' );
delete_option( 'asent_autoload_undo_log' );

