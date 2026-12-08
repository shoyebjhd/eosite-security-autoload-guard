<?php
/**
 * Database Cleaner & WP-Cron Schedule Controller for EOSITE Autoload Profiler.
 *
 * @package EositeAutoloadProfiler
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Apf_Cleaner {

	/**
	 * Core WordPress cron hooks protected from accidental unscheduling.
	 *
	 * @var array<int, string>
	 */
	const PROTECTED_CRON_HOOKS = array(
		'wp_version_check',
		'wp_update_plugins',
		'wp_update_themes',
		'wp_scheduled_delete',
		'wp_privacy_delete_old_export_files',
		'recovery_mode_clean_expired_keys',
		'wp_site_health_scheduled_check',
		'eosite_apf_daily_snapshot',
	);

	/**
	 * Count cleanable database items safely for display in the Cleaner tab.
	 *
	 * @return array<string, int>
	 */
	public static function get_cleanup_counts() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$revisions = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('revision','auto-draft')"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$orphan_meta = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL"
		);

		$wc_sessions = 0;
		$sess_tbl    = $wpdb->prefix . 'woocommerce_sessions';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sess_tbl ) );
		if ( $exists === $sess_tbl ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wc_sessions = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE session_expiry < %d', $sess_tbl, time() ) );
		}

		return array(
			'revisions'       => $revisions,
			'orphan_postmeta' => $orphan_meta,
			'wc_sessions'     => $wc_sessions,
		);
	}

	/**
	 * Purge up to 500 expired transients safely via core delete_transient().
	 *
	 * @return int Deleted transient count.
	 */
	public static function purge_expired_transients() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$expired_keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d LIMIT 500",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				time()
			)
		);
		$deleted = 0;
		if ( is_array( $expired_keys ) ) {
			foreach ( $expired_keys as $timeout_key ) {
				$tname = substr( (string) $timeout_key, strlen( '_transient_timeout_' ) );
				if ( '' !== $tname && delete_transient( $tname ) ) {
					++$deleted;
				}
			}
		}
		return $deleted;
	}

	/**
	 * Purge up to 300 old revisions and auto-drafts via wp_delete_post().
	 *
	 * @return int Purged post count.
	 */
	public static function purge_revisions() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rev_ids = $wpdb->get_col(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('revision','auto-draft') LIMIT 300"
		);
		$purged = 0;
		if ( is_array( $rev_ids ) ) {
			foreach ( $rev_ids as $rid ) {
				if ( wp_delete_post( (int) $rid, true ) ) {
					++$purged;
				}
			}
		}
		return $purged;
	}

	/**
	 * Purge up to 1,000 orphaned wp_postmeta rows safely.
	 *
	 * @return int Deleted row count.
	 */
	public static function purge_orphan_postmeta() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL LIMIT %d",
				1000
			)
		);
	}

	/**
	 * Purge expired WooCommerce session rows safely.
	 *
	 * @return int Deleted rows count (or -1 if WooCommerce sessions table absent).
	 */
	public static function purge_wc_sessions() {
		global $wpdb;
		$sess_tbl = $wpdb->prefix . 'woocommerce_sessions';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sess_tbl ) );
		if ( $exists !== $sess_tbl ) {
			return -1;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE session_expiry < %d LIMIT 2000', $sess_tbl, time() ) );
	}

	/**
	 * Check whether a WP-Cron hook is protected from unscheduling.
	 *
	 * @param string $hook Hook name.
	 * @return bool
	 */
	public static function is_protected_cron( $hook ) {
		return in_array( sanitize_text_field( (string) $hook ), self::PROTECTED_CRON_HOOKS, true );
	}

	/**
	 * Inspect upcoming scheduled WP-Cron hooks cleanly.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_cron_events() {
		$crons = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$list  = array();
		$now   = time();
		if ( ! is_array( $crons ) ) {
			return $list;
		}
		foreach ( $crons as $timestamp => $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( $hooks as $hook => $instances ) {
				if ( ! is_array( $instances ) ) {
					continue;
				}
				foreach ( $instances as $sig => $details ) {
					$args   = isset( $details['args'] ) && is_array( $details['args'] ) ? $details['args'] : array();
					$list[] = array(
						'hook'      => (string) $hook,
						'sig'       => (string) $sig,
						'args_json' => (string) wp_json_encode( $args ),
						'timestamp' => (int) $timestamp,
						'schedule'  => isset( $details['schedule'] ) && '' !== (string) $details['schedule'] ? (string) $details['schedule'] : 'once',
						'overdue'   => (int) $timestamp < ( $now - 300 ),
						'next_in'   => human_time_diff( $now, (int) $timestamp ),
						'is_past'   => (int) $timestamp < $now,
						'protected' => self::is_protected_cron( (string) $hook ),
					);
				}
			}
		}
		return array_slice( $list, 0, 50 );
	}

	/**
	 * Run or unschedule a specific WP-Cron event safely.
	 *
	 * @param string $action    'run' or 'unschedule'.
	 * @param string $hook      Hook name.
	 * @param int    $timestamp Event timestamp.
	 * @param string $args_json JSON-encoded event arguments.
	 * @return array<string, mixed>
	 */
	public static function handle_cron_action( $action, $hook, $timestamp, $args_json = '[]' ) {
		$hook = sanitize_text_field( (string) $hook );
		$args = json_decode( (string) $args_json, true );
		$args = is_array( $args ) ? $args : array();

		if ( '' === $hook ) {
			return array( 'ok' => false, 'code' => 400, 'message' => __( 'Invalid cron hook.', 'eosite-autoload-profiler' ) );
		}

		if ( 'unschedule' === $action ) {
			if ( self::is_protected_cron( $hook ) ) {
				return array( 'ok' => false, 'code' => 400, 'message' => __( 'Core WordPress cron hooks cannot be unscheduled.', 'eosite-autoload-profiler' ) );
			}
			$ok = wp_unschedule_event( absint( $timestamp ), $hook, $args );
			return array(
				'ok'      => (bool) $ok,
				'code'    => $ok ? 200 : 404,
				'message' => $ok
					/* translators: %s: cron hook name */
					? sprintf( __( 'Unscheduled cron event "%s".', 'eosite-autoload-profiler' ), $hook )
					: __( 'Could not locate matching cron event instance.', 'eosite-autoload-profiler' ),
			);
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Admin-triggered on-demand execution of an existing scheduled WP-Cron hook.
		do_action_ref_array( $hook, $args );
		return array(
			'ok'      => true,
			'code'    => 200,
			'message' => sprintf(
				/* translators: %s: cron hook name */
				__( 'Executed cron hook "%s" on demand.', 'eosite-autoload-profiler' ),
				$hook
			),
		);
	}

	/**
	 * Inspect database tables (SHOW TABLE STATUS) with InnoDB/MyISAM size, overhead, and orphan detection.
	 *
	 * @return array<string, mixed>
	 */
	public static function inspect_db_tables() {
		global $wpdb;
		$like = $wpdb->esc_like( $wpdb->prefix ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $like ), ARRAY_A );

		$active_str = strtolower( implode( ' ', (array) get_option( 'active_plugins', array() ) ) );
		$core_set   = array(
			'commentmeta', 'comments', 'links', 'options', 'postmeta', 'posts',
			'term_relationships', 'term_taxonomy', 'termmeta', 'terms', 'usermeta', 'users',
		);
		$plugin_sigs = array(
			'yoast_'           => array( 'Yoast SEO', 'wordpress-seo' ),
			'rank_math_'       => array( 'Rank Math', 'seo-by-rank-math' ),
			'seopress_'        => array( 'SEOPress', 'wp-seopress' ),
			'aioseo_'          => array( 'AIOSEO', 'all-in-one-seo-pack' ),
			'wf'               => array( 'Wordfence', 'wordfence' ),
			'redirection_'     => array( 'Redirection', 'redirection' ),
			'e_events'         => array( 'Elementor', 'elementor' ),
			'e_submissions'    => array( 'Elementor Pro', 'elementor-pro' ),
			'wc_'              => array( 'WooCommerce', 'woocommerce' ),
			'woocommerce_'     => array( 'WooCommerce', 'woocommerce' ),
			'actionscheduler_' => array( 'Action Scheduler', 'woocommerce' ),
			'litespeed_'       => array( 'LiteSpeed Cache', 'litespeed-cache' ),
			'wpforms_'         => array( 'WPForms', 'wpforms' ),
			'gf_'              => array( 'Gravity Forms', 'gravityforms' ),
		);

		$tables       = array();
		$total_kb     = 0.0;
		$overhead_kb  = 0.0;
		$orphan_count = 0;

		foreach ( (array) $rows as $r ) {
			if ( ! is_array( $r ) || empty( $r['Name'] ) ) {
				continue;
			}
			$name    = (string) $r['Name'];
			$short   = 0 === strpos( $name, $wpdb->prefix ) ? substr( $name, strlen( $wpdb->prefix ) ) : $name;
			$data_b  = (int) ( $r['Data_length'] ?? 0 );
			$idx_b   = (int) ( $r['Index_length'] ?? 0 );
			$free_b  = (int) ( $r['Data_free'] ?? 0 );
			$row_kb  = round( ( $data_b + $idx_b ) / 1024, 1 );
			$ovh_kb  = round( $free_b / 1024, 1 );
			$total_kb    += $row_kb;
			$overhead_kb += $ovh_kb;

			$owner   = in_array( $short, $core_set, true ) ? 'WordPress Core' : 'Plugin / Custom';
			$orphan  = false;
			if ( 'WordPress Core' !== $owner ) {
				foreach ( $plugin_sigs as $pfx => $meta ) {
					if ( 0 === strpos( strtolower( $short ), $pfx ) ) {
						$owner = $meta[0];
						if ( false === strpos( $active_str, $meta[1] ) ) {
							$orphan = true;
							++$orphan_count;
						}
						break;
					}
				}
			}

			$tables[] = array(
				'name'           => $name,
				'engine'         => sanitize_text_field( (string) ( $r['Engine'] ?? 'InnoDB' ) ),
				'rows'           => absint( $r['Rows'] ?? 0 ),
				'data_kb'        => round( $data_b / 1024, 1 ),
				'index_kb'       => round( $idx_b / 1024, 1 ),
				'overhead_kb'    => $ovh_kb,
				'total_kb'       => $row_kb,
				'owner'          => $owner,
				'orphan_suspect' => $orphan,
			);
		}

		usort(
			$tables,
			static function ( $a, $b ) {
				return $b['total_kb'] <=> $a['total_kb'];
			}
		);

		return array(
			'table_count'  => count( $tables ),
			'total_kb'     => round( $total_kb, 1 ),
			'overhead_kb'  => round( $overhead_kb, 1 ),
			'orphan_count' => $orphan_count,
			'tables'       => array_slice( $tables, 0, 80 ),
		);
	}

	/**
	 * Safely run OPTIMIZE TABLE against a strictly whitelisted site table.
	 *
	 * @param string $table_name Target table name.
	 * @return array<string, mixed>
	 */
	public static function optimize_table( $table_name ) {
		global $wpdb;
		$table_name = trim( (string) $table_name );
		if ( '' === $table_name || ! preg_match( '/^[a-zA-Z0-9_]+$/', $table_name ) ) {
			return array( 'ok' => false, 'code' => 400, 'message' => __( 'Invalid table identifier.', 'eosite-autoload-profiler' ) );
		}
		$like = $wpdb->esc_like( $wpdb->prefix ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$allowed = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
		if ( ! in_array( $table_name, $allowed, true ) ) {
			return array( 'ok' => false, 'code' => 404, 'message' => __( 'Table not found in site prefix whitelist.', 'eosite-autoload-profiler' ) );
		}
		$safe = esc_sql( $table_name );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Strictly matched against live SHOW TABLES whitelist.
		$wpdb->query( "OPTIMIZE TABLE `{$safe}`" );

		return array(
			'ok'      => true,
			'code'    => 200,
			'table'   => $table_name,
			/* translators: %s: optimized database table name */
			'message' => sprintf( __( 'Optimized table "%s" cleanly.', 'eosite-autoload-profiler' ), $table_name ),
		);
	}
}
