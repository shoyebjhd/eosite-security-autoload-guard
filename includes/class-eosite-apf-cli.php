<?php
/**
 * WP-CLI Commands for EOSITE Autoload Profiler.
 *
 * @package EositeAutoloadProfiler
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Apf_Cli {

	/**
	 * Register WP-CLI commands when available.
	 */
	public static function init() {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}
		WP_CLI::add_command( 'eosite-apf status', array( __CLASS__, 'cmd_status' ) );
		WP_CLI::add_command( 'eosite-apf purge-transients', array( __CLASS__, 'cmd_purge_transients' ) );
	}

	/**
	 * Display autoload budget summary and heaviest keys.
	 */
	public static function cmd_status() {
		$stats = Eosite_Apf_Profiler::measure_autoload( 15 );
		WP_CLI::line(
			sprintf(
				'EOSITE Autoload Profiler v%s | Total: %s KB across %d rows | Score: %d/100 | Expired Transients: %d',
				EOSITE_APF_VERSION,
				$stats['total_kb'],
				$stats['row_count'],
				$stats['score'],
				$stats['expired_transients']
			)
		);
		WP_CLI\Utils\format_items( 'table', $stats['top_keys'], array( 'option_name', 'vendor', 'autoload', 'kb' ) );
	}

	/**
	 * Purge expired transients via CLI.
	 */
	public static function cmd_purge_transients() {
		$deleted = Eosite_Apf_Cleaner::purge_expired_transients();
		WP_CLI::success( sprintf( 'Purged %d expired transients from wp_options.', $deleted ) );
	}
}
