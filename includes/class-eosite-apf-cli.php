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
		WP_CLI::add_command( 'eosite-apf alert-check', array( __CLASS__, 'cmd_alert_check' ) );
		WP_CLI::add_command( 'eosite-apf export-audit', array( __CLASS__, 'cmd_export_audit' ) );
		WP_CLI::add_command( 'eosite-apf tables', array( __CLASS__, 'cmd_tables' ) );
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

	/**
	 * Evaluate autoload budget threshold and warn if exceeded.
	 */
	public static function cmd_alert_check() {
		$st = Eosite_Apf_Profiler::check_budget_status();
		$msg = sprintf(
			'Autoload: %.1f KB / %d KB budget (delta: %+.1f KB) | Score: %d/100 | Top: %s (%.1f KB)',
			$st['total_kb'],
			$st['warn_kb'],
			$st['delta_kb'],
			$st['score'],
			$st['top_offender'],
			$st['top_offender_kb']
		);
		if ( ! empty( $st['ok'] ) ) {
			WP_CLI::success( $msg );
		} else {
			WP_CLI::warning( 'OVER BUDGET — ' . $msg );
		}
	}

	/**
	 * Print full JSON audit snapshot for automation pipelines.
	 */
	public static function cmd_export_audit() {
		$stats = Eosite_Apf_Profiler::measure_autoload( 40 );
		WP_CLI::line(
			(string) wp_json_encode(
				array(
					'plugin'    => 'eosite-autoload-profiler',
					'version'   => EOSITE_APF_VERSION,
					'budget'    => Eosite_Apf_Profiler::check_budget_status(),
					'vendors'   => $stats['vendors'],
					'top_keys'  => $stats['top_keys'],
					'blueprint' => Eosite_Apf_Profiler::export_blueprint(),
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
			)
		);
	}

	/**
	 * Display database table sizes, overhead, and suspected orphaned plugin tables.
	 */
	public static function cmd_tables() {
		$info = Eosite_Apf_Cleaner::inspect_db_tables();
		WP_CLI::line( sprintf( 'Tables: %d | Total: %.1f KB | Overhead: %.1f KB | Suspected Orphans: %d', $info['table_count'], $info['total_kb'], $info['overhead_kb'], $info['orphan_count'] ) );
		WP_CLI\Utils\format_items( 'table', $info['tables'], array( 'name', 'engine', 'rows', 'total_kb', 'overhead_kb', 'owner' ) );
	}
}
