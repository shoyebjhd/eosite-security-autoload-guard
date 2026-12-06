<?php
/**
 * Uninstall cleanup for EOSITE Guard - Security & Autoload Monitor.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eosite_guard_settings' );
