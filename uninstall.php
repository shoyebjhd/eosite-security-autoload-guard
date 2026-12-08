<?php
/**
 * Uninstall cleanup for EOSITE Autoload Profiler & DB Optimizer.
 *
 * @package EositeAutoloadProfiler
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eosite_apf_settings' );
delete_option( 'eosite_apf_undo_log' );
delete_option( 'eosite_apf_trend_log' );
delete_transient( 'eosite_apf_alert_sent' );
wp_clear_scheduled_hook( 'eosite_apf_daily_snapshot' );
