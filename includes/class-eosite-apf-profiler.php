<?php
/**
 * Autoload Profiler, Core Options Whitelist, Site Health & 14-Day Trend Engine.
 *
 * @package EositeAutoloadProfiler
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Apf_Profiler {

	/**
	 * Wire Site Health check and daily snapshot cron hook.
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'register_site_health' ) );
		add_action( 'eosite_apf_daily_snapshot', array( __CLASS__, 'record_daily_snapshot' ) );
	}

	/**
	 * Default budget and alert settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_settings() {
		return array(
			'autoload_warn_kb' => 800,
			'email_alert'      => 0,
			'alert_email'      => '',
		);
	}

	/**
	 * Retrieve merged settings safely.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$saved = get_option( EOSITE_APF_OPT_CFG, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_default_settings() );
	}

	/**
	 * Protected core WordPress options that cannot have autoload toggled off.
	 *
	 * @return array<int, string>
	 */
	public static function get_protected_options() {
		global $wpdb;
		return array(
			'siteurl',
			'home',
			'blogname',
			'blogdescription',
			'users_can_register',
			'admin_email',
			'start_of_week',
			'use_balanceTags',
			'use_smilies',
			'require_name_email',
			'comments_notify',
			'posts_per_rss',
			'rss_use_excerpt',
			'mailserver_url',
			'mailserver_login',
			'mailserver_pass',
			'mailserver_port',
			'default_category',
			'default_comment_status',
			'default_ping_status',
			'default_pingback_flag',
			'posts_per_page',
			'date_format',
			'time_format',
			'links_updated_date_format',
			'comment_moderation',
			'moderation_notify',
			'permalink_structure',
			'rewrite_rules',
			'hack_file',
			'blog_charset',
			'active_plugins',
			'category_base',
			'ping_sites',
			'comment_max_links',
			'gmt_offset',
			'default_email_category',
			'template',
			'stylesheet',
			'comment_registration',
			'html_type',
			'use_trackback',
			'default_role',
			'db_version',
			'uploads_use_yearmonth_folders',
			'upload_path',
			'blog_public',
			'default_link_category',
			'show_on_front',
			'tag_base',
			'show_avatars',
			'avatar_rating',
			'upload_url_path',
			'thumbnail_size_w',
			'thumbnail_size_h',
			'thumbnail_crop',
			'medium_size_w',
			'medium_size_h',
			'large_size_w',
			'large_size_h',
			'cron',
			$wpdb->prefix . 'user_roles',
			'wp_user_roles',
			'sidebars_widgets',
			'widget_block',
		);
	}

	/**
	 * Attribute an option key to its probable plugin or WordPress subsystem.
	 *
	 * @param string $option_name Option key.
	 * @return string
	 */
	public static function detect_vendor( $option_name ) {
		$name = strtolower( (string) $option_name );
		if ( 0 === strpos( $name, '_transient_' ) || 0 === strpos( $name, '_site_transient_' ) ) {
			return __( 'Transients Cache', 'eosite-autoload-profiler' );
		}
		$map = array(
			'woocommerce_'  => 'WooCommerce',
			'wc_'           => 'WooCommerce',
			'elementor'     => 'Elementor',
			'jet_'          => 'Jet Plugins',
			'wp_seo'        => 'SEO Suite',
			'yoast'         => 'SEO Suite',
			'seopress'      => 'SEO Suite',
			'rank_math'     => 'SEO Suite',
			'eosite_'       => 'EOSITE Suite',
			'litespeed'     => 'Page Cache',
			'wprocket'      => 'Page Cache',
			'wordfence'     => 'Security Suite',
			'action_sched'  => 'Action Scheduler',
			'rewrite_rules' => 'WordPress Core',
			'wp_user_roles' => 'WordPress Core',
			'cron'          => 'WordPress Core',
			'theme_mods_'   => 'Active/Old Theme',
			'widget_'       => 'Widgets / Blocks',
			'fs_'           => 'Licensing SDK',
		);
		foreach ( $map as $prefix => $vendor ) {
			if ( false !== strpos( $name, $prefix ) ) {
				return $vendor;
			}
		}
		if ( in_array( $name, array( 'siteurl', 'home', 'blogname', 'blogdescription', 'template', 'stylesheet', 'permalink_structure', 'active_plugins', 'sidebars_widgets', 'recently_edited', 'uninstall_plugins' ), true ) ) {
			return 'WordPress Core';
		}
		return __( 'Plugin / Custom', 'eosite-autoload-profiler' );
	}

	/**
	 * Measure WordPress 6.6-7.1 compatible autoload totals and top keys safely.
	 *
	 * @param int $top_limit Max heaviest rows to return.
	 * @return array<string, mixed>
	 */
	public static function measure_autoload( $top_limit = 40 ) {
		global $wpdb;

		$top_limit = max( 5, min( 80, absint( $top_limit ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$summary = $wpdb->get_row(
			"SELECT COUNT(*) AS row_count, COALESCE(SUM(LENGTH(option_value)), 0) AS total_bytes FROM {$wpdb->options} WHERE autoload IN ('yes', 'on', 'auto', 'auto-on')"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$all_rows = $wpdb->get_results(
			"SELECT option_name, autoload, LENGTH(option_value) AS byte_len FROM {$wpdb->options} WHERE autoload IN ('yes', 'on', 'auto', 'auto-on') ORDER BY LENGTH(option_value) DESC LIMIT 200",
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$expired_transients = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				time()
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$disabled_count = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->options} WHERE autoload IN ('no', 'off', 'auto-off')"
		);

		$protected    = self::get_protected_options();
		$vendor_bytes = array();
		$top_keys     = array();

		if ( is_array( $all_rows ) ) {
			foreach ( $all_rows as $idx => $r ) {
				$opt_name = (string) ( $r['option_name'] ?? '' );
				$bytes    = (int) ( $r['byte_len'] ?? 0 );
				$vendor   = self::detect_vendor( $opt_name );

				if ( ! isset( $vendor_bytes[ $vendor ] ) ) {
					$vendor_bytes[ $vendor ] = 0;
				}
				$vendor_bytes[ $vendor ] += $bytes;

				if ( $idx < $top_limit ) {
					$top_keys[] = array(
						'option_name' => $opt_name,
						'autoload'    => (string) ( $r['autoload'] ?? '' ),
						'bytes'       => $bytes,
						'kb'          => round( $bytes / 1024, 1 ),
						'vendor'      => $vendor,
						'protected'   => in_array( $opt_name, $protected, true ),
					);
				}
			}
		}

		arsort( $vendor_bytes );
		$vendors = array();
		foreach ( array_slice( $vendor_bytes, 0, 6, true ) as $vname => $vbytes ) {
			$vendors[] = array(
				'name'  => $vname,
				'bytes' => $vbytes,
				'kb'    => round( $vbytes / 1024, 1 ),
			);
		}

		$total_bytes = isset( $summary->total_bytes ) ? (int) $summary->total_bytes : 0;
		$total_kb    = round( $total_bytes / 1024, 1 );
		$cfg         = self::get_settings();
		$warn_kb     = max( 200, (int) $cfg['autoload_warn_kb'] );
		$score       = 100;
		if ( $total_kb > $warn_kb ) {
			$score = max( 18, (int) round( 100 - min( 75, ( ( $total_kb - $warn_kb ) / max( 1, $warn_kb ) ) * 55 ) ) );
		} elseif ( $total_kb > ( $warn_kb * 0.65 ) ) {
			$score = (int) round( 100 - ( ( $total_kb - ( $warn_kb * 0.65 ) ) / max( 1, $warn_kb * 0.35 ) ) * 22 );
		}
		if ( $expired_transients > 40 ) {
			$score = max( 10, $score - 8 );
		}

		return array(
			'total_bytes'        => $total_bytes,
			'total_kb'           => $total_kb,
			'row_count'          => isset( $summary->row_count ) ? (int) $summary->row_count : 0,
			'disabled_count'     => $disabled_count,
			'expired_transients' => $expired_transients,
			'score'              => $score,
			'warn_kb'            => $warn_kb,
			'vendors'            => $vendors,
			'top_keys'           => $top_keys,
		);
	}

	/**
	 * Safely toggle an option's autoload value using WordPress 6.6+ API when available.
	 *
	 * @param string $key  Option key.
	 * @param string $mode 'off' or 'yes'.
	 * @return array<string, mixed> Result payload.
	 */
	public static function toggle_option_autoload( $key, $mode = 'off' ) {
		$key = sanitize_text_field( (string) $key );
		if ( '' === $key || in_array( $key, self::get_protected_options(), true ) ) {
			return array(
				'ok'      => false,
				'code'    => 400,
				'message' => __( 'Core WordPress option is protected and cannot be modified.', 'eosite-autoload-profiler' ),
			);
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$prev = (string) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				$key
			)
		);
		if ( '' === $prev ) {
			return array(
				'ok'      => false,
				'code'    => 404,
				'message' => __( 'Option key not found.', 'eosite-autoload-profiler' ),
			);
		}

		$target_bool  = ( 'yes' === $mode || 'on' === $mode );
		$target_state = $target_bool ? 'on' : 'off';

		if ( function_exists( 'wp_set_option_autoload_values' ) ) {
			wp_set_option_autoload_values( array( $key => $target_bool ) );
		} else {
			$target_state = $target_bool ? 'yes' : 'off';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$updated = $wpdb->update(
				$wpdb->options,
				array( 'autoload' => $target_state ),
				array( 'option_name' => $key ),
				array( '%s' ),
				array( '%s' )
			);
			if ( false === $updated ) {
				return array(
					'ok'      => false,
					'code'    => 500,
					'message' => __( 'Database update failed.', 'eosite-autoload-profiler' ),
				);
			}
			wp_cache_delete( 'alloptions', 'options' );
		}

		$undo = get_option( EOSITE_APF_OPT_UNDO, array() );
		if ( ! is_array( $undo ) ) {
			$undo = array();
		}
		array_unshift(
			$undo,
			array(
				'option_name' => $key,
				'from'        => $prev,
				'to'          => $target_state,
				'ts'          => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
			)
		);
		update_option( EOSITE_APF_OPT_UNDO, array_slice( $undo, 0, 30 ), false );

		return array(
			'ok'          => true,
			'code'        => 200,
			'option_name' => $key,
			'autoload'    => $target_state,
			'message'     => sprintf(
				/* translators: 1: option key, 2: new autoload state */
				__( 'Updated "%1$s" autoload -> %2$s.', 'eosite-autoload-profiler' ),
				$key,
				$target_state
			),
		);
	}

	/**
	 * Record daily autoload KB snapshot for the 14-day trend sparkline and send alert if configured.
	 *
	 * @param array<string, mixed>|null $stats Optional precomputed stats array.
	 */
	public static function record_daily_snapshot( $stats = null ) {
		if ( ! is_array( $stats ) ) {
			$stats = self::measure_autoload( 10 );
		}
		$trend = get_option( EOSITE_APF_OPT_TREND, array() );
		if ( ! is_array( $trend ) ) {
			$trend = array();
		}
		$today           = gmdate( 'Y-m-d' );
		$trend[ $today ] = array(
			'date' => $today,
			'kb'   => (float) ( $stats['total_kb'] ?? 0 ),
			'rows' => (int) ( $stats['row_count'] ?? 0 ),
		);
		if ( count( $trend ) > 14 ) {
			$trend = array_slice( $trend, -14, 14, true );
		}
		update_option( EOSITE_APF_OPT_TREND, $trend, false );

		$cfg = self::get_settings();
		if ( ! empty( $cfg['email_alert'] ) && (float) $stats['total_kb'] > (int) $cfg['autoload_warn_kb'] ) {
			if ( ! get_transient( 'eosite_apf_alert_sent' ) ) {
				$to = '' !== trim( (string) $cfg['alert_email'] ) ? sanitize_email( (string) $cfg['alert_email'] ) : sanitize_email( (string) get_option( 'admin_email' ) );
				if ( is_email( $to ) ) {
					wp_mail(
						$to,
						sprintf( '[%s] Autoload Budget Exceeded (%s KB)', get_bloginfo( 'name' ), $stats['total_kb'] ),
						sprintf( "Your site wp_options autoloaded payload is %s KB across %d rows (threshold: %d KB).\nOpen Tools -> Autoload Profiler to inspect and clean up bloated keys.", $stats['total_kb'], $stats['row_count'], $cfg['autoload_warn_kb'] )
					);
					set_transient( 'eosite_apf_alert_sent', 1, DAY_IN_SECONDS );
				}
			}
		}
	}

	/**
	 * Register Site Health check under Tools -> Site Health.
	 *
	 * @param array<string, array<string, mixed>> $tests Existing tests.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_site_health( $tests ) {
		$tests['direct']['eosite_apf_autoload_budget'] = array(
			'label' => __( 'EOSITE Autoload Profiler: Options Budget Check', 'eosite-autoload-profiler' ),
			'test'  => array( __CLASS__, 'site_health_callback' ),
		);
		return $tests;
	}

	/**
	 * Site Health callback evaluating autoloaded options footprint.
	 *
	 * @return array<string, mixed>
	 */
	public static function site_health_callback() {
		$stats  = self::measure_autoload( 10 );
		$budget = (int) $stats['warn_kb'];
		$status = $stats['total_kb'] > $budget ? 'recommended' : 'good';

		return array(
			'label'       => sprintf(
				/* translators: 1: Total autoload KB, 2: Option count */
				__( 'Autoloaded wp_options size is %1$s KB across %2$d rows', 'eosite-autoload-profiler' ),
				number_format_i18n( $stats['total_kb'], 1 ),
				(int) $stats['row_count']
			),
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Performance', 'eosite-autoload-profiler' ),
				'color' => 'good' === $status ? 'green' : 'orange',
			),
			'description' => sprintf(
				'<p>%s</p>',
				esc_html__( 'Keep autoloaded options under your target KB budget to reduce memory pressure and TTFB on every WordPress request.', 'eosite-autoload-profiler' )
			),
			'actions'     => sprintf(
				'<p><a href="%s" class="button">%s</a></p>',
				esc_url( admin_url( 'tools.php?page=eosite-autoload-profiler' ) ),
				esc_html__( 'Open Autoload Profiler', 'eosite-autoload-profiler' )
			),
			'test'        => 'eosite_apf_autoload_budget',
		);
	}

	/**
	 * Compare current autoload KB against the most recent recorded snapshot.
	 *
	 * @param float|null $current_kb Optional current KB override.
	 * @return array<string, mixed>
	 */
	public static function compute_snapshot_delta( $current_kb = null ) {
		if ( null === $current_kb ) {
			$stats      = self::measure_autoload( 5 );
			$current_kb = (float) $stats['total_kb'];
		}
		$trend = get_option( EOSITE_APF_OPT_TREND, array() );
		if ( ! is_array( $trend ) || empty( $trend ) ) {
			return array(
				'has_prev' => false,
				'prev_kb'  => (float) $current_kb,
				'delta_kb' => 0.0,
			);
		}
		$values = array_values( $trend );
		$prev   = count( $values ) >= 2 ? $values[ count( $values ) - 2 ] : $values[ count( $values ) - 1 ];
		$prev_k = (float) ( is_array( $prev ) ? ( $prev['kb'] ?? $current_kb ) : $current_kb );

		return array(
			'has_prev' => true,
			'prev_kb'  => round( $prev_k, 1 ),
			'delta_kb' => round( (float) $current_kb - $prev_k, 1 ),
		);
	}

	/**
	 * Evaluate budget compliance and return structured status + top offender.
	 *
	 * @return array<string, mixed>
	 */
	public static function check_budget_status() {
		$stats = self::measure_autoload( 10 );
		$delta = self::compute_snapshot_delta( (float) $stats['total_kb'] );
		$top   = ! empty( $stats['top_keys'][0] ) ? $stats['top_keys'][0] : array();

		return array(
			'ok'                 => (float) $stats['total_kb'] <= (int) $stats['warn_kb'],
			'total_kb'           => (float) $stats['total_kb'],
			'warn_kb'            => (int) $stats['warn_kb'],
			'delta_kb'           => (float) $delta['delta_kb'],
			'row_count'          => (int) $stats['row_count'],
			'expired_transients' => (int) $stats['expired_transients'],
			'score'              => (int) $stats['score'],
			'top_offender'       => (string) ( $top['option_name'] ?? '' ),
			'top_offender_kb'    => (float) ( $top['kb'] ?? 0 ),
		);
	}

	/**
	 * Export portable JSON settings blueprint.
	 *
	 * @return array<string, mixed>
	 */
	public static function export_blueprint() {
		return array(
			'plugin'      => 'eosite-autoload-profiler',
			'version'     => EOSITE_APF_VERSION,
			'exported_at' => gmdate( 'c' ),
			'settings'    => self::get_settings(),
		);
	}

	/**
	 * Validate and apply imported JSON settings blueprint.
	 *
	 * @param array<string, mixed> $payload Decoded JSON payload.
	 * @return array<string, mixed>
	 */
	public static function import_blueprint( $payload ) {
		if ( ! is_array( $payload ) || empty( $payload ) ) {
			return array(
				'ok'      => false,
				'code'    => 400,
				'message' => __( 'Invalid settings JSON payload.', 'eosite-autoload-profiler' ),
			);
		}
		if ( isset( $payload['plugin'] ) && 'eosite-autoload-profiler' !== (string) $payload['plugin'] ) {
			return array(
				'ok'      => false,
				'code'    => 400,
				'message' => __( 'Blueprint JSON belongs to a different plugin.', 'eosite-autoload-profiler' ),
			);
		}
		$src     = isset( $payload['settings'] ) && is_array( $payload['settings'] ) ? $payload['settings'] : $payload;
		$current = self::get_settings();
		$clean   = array(
			'autoload_warn_kb' => max( 200, min( 4096, absint( $src['autoload_warn_kb'] ?? $current['autoload_warn_kb'] ) ) ),
			'email_alert'      => ! empty( $src['email_alert'] ) ? 1 : 0,
			'alert_email'      => sanitize_email( (string) ( $src['alert_email'] ?? $current['alert_email'] ) ),
		);
		update_option( EOSITE_APF_OPT_CFG, $clean, false );

		return array(
			'ok'       => true,
			'code'     => 200,
			'settings' => $clean,
			'message'  => __( 'Autoload Profiler blueprint imported cleanly.', 'eosite-autoload-profiler' ),
		);
	}
}
