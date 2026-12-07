<?php
/**
 * Plugin Name:       Autoload Sentinel
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Visual database health studio and security hardening suite: audit WordPress 6.6-7.1 wp_options autoload bloat by plugin vendor, inspect serialized payloads safely, toggle autoload safely with core whitelists, purge expired transients, monitor WP-Cron schedules, and lock down XML-RPC, REST user enumeration & security headers.
 * Version:           2.3.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       autoload-sentinel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ASENT_VERSION', '2.3.1' );
define( 'ASENT_URL', plugin_dir_url( __FILE__ ) );
define( 'ASENT_OPTION', 'eosite_guard_settings' );
define( 'ASENT_ROLLBACK_OPT', 'asent_autoload_undo_log' );

/**
 * Retrieve plugin settings merged with safe defaults (stored non-autoloaded).
 *
 * @return array<string, int>
 */
function asent_get_settings() {
	$defaults = array(
		'disable_xmlrpc'    => 1,
		'block_author_enum' => 1,
		'block_rest_users'  => 1,
		'send_sec_headers'  => 1,
		'hide_wp_generator' => 1,
		'autoload_warn_kb'  => 800,
	);
	$saved = get_option( ASENT_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, $defaults );
}

/**
 * Protected core WordPress options that cannot have autoload toggled off.
 *
 * @return array<int, string>
 */
function asent_protected_options() {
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
 * Add direct action link inside Plugins screen.
 *
 * @param array<int, string> $links Existing plugin action links.
 * @return array<int, string>
 */
function asent_plugin_action_links( $links ) {
	array_unshift(
		$links,
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'tools.php?page=autoload-sentinel' ) ),
			esc_html__( 'Open Studio', 'autoload-sentinel' )
		)
	);
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'asent_plugin_action_links' );

/**
 * Attribute an option key to its probable plugin or WordPress subsystem.
 *
 * @param string $option_name Option key.
 * @return string
 */
function asent_detect_vendor( $option_name ) {
	$name = strtolower( $option_name );
	if ( 0 === strpos( $name, '_transient_' ) || 0 === strpos( $name, '_site_transient_' ) ) {
		return __( 'Transients Cache', 'autoload-sentinel' );
	}
	$map = array(
		'woocommerce_'  => 'WooCommerce',
		'wc_'           => 'WooCommerce',
		'elementor'     => 'Elementor',
		'jet_'          => 'Crocoblock Jet*',
		'wp_seo'        => 'SEO Plugin',
		'yoast'         => 'Yoast SEO',
		'seopress'      => 'SEOPress',
		'rank_math'     => 'Rank Math',
		'litespeed'     => 'LiteSpeed Cache',
		'wprocket'      => 'WP Rocket',
		'wordfence'     => 'Wordfence',
		'action_sched'  => 'Action Scheduler',
		'rewrite_rules' => 'WordPress Core',
		'wp_user_roles' => 'WordPress Core',
		'cron'          => 'WordPress Core',
		'theme_mods_'   => 'Active/Old Theme',
		'widget_'       => 'Widgets / Blocks',
		'fs_'           => 'Freemius SDK',
	);
	foreach ( $map as $prefix => $vendor ) {
		if ( false !== strpos( $name, $prefix ) ) {
			return $vendor;
		}
	}
	if ( in_array( $name, array( 'active_plugins', 'sidebars_widgets', 'recently_edited', 'uninstall_plugins' ), true ) ) {
		return 'WordPress Core';
	}
	return __( 'Plugin / Custom', 'autoload-sentinel' );
}

/**
 * Query WordPress 6.6-7.1 compatible autoload totals and vendor groups safely.
 *
 * @param int $top_limit Number of heaviest rows to return.
 * @return array<string, mixed>
 */
function asent_measure_autoload( $top_limit = 35 ) {
	global $wpdb;

	$top_limit = max( 5, min( 60, absint( $top_limit ) ) );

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

	$protected    = asent_protected_options();
	$vendor_bytes = array();
	$top_keys     = array();

	if ( is_array( $all_rows ) ) {
		foreach ( $all_rows as $idx => $r ) {
			$opt_name = (string) ( $r['option_name'] ?? '' );
			$bytes    = (int) ( $r['byte_len'] ?? 0 );
			$vendor   = asent_detect_vendor( $opt_name );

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
	$cfg         = asent_get_settings();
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
 * Inspect upcoming scheduled WP-Cron hooks cleanly.
 *
 * @return array<int, array<string, mixed>>
 */
function asent_get_cron_events() {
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
				$list[] = array(
					'hook'      => (string) $hook,
					'timestamp' => (int) $timestamp,
					'schedule'  => isset( $details['schedule'] ) && '' !== (string) $details['schedule'] ? (string) $details['schedule'] : 'once',
					'overdue'   => (int) $timestamp < ( $now - 300 ),
					'next_in'   => human_time_diff( $now, (int) $timestamp ),
					'is_past'   => (int) $timestamp < $now,
				);
			}
		}
	}
	return array_slice( $list, 0, 35 );
}

/**
 * Register Site Health check under Tools -> Site Health.
 */
function asent_register_site_health( $tests ) {
	$tests['direct']['asent_autoload_budget'] = array(
		'label' => __( 'Autoload Sentinel: Options Budget Check', 'autoload-sentinel' ),
		'test'  => 'asent_site_health_callback',
	);
	return $tests;
}
add_filter( 'site_status_tests', 'asent_register_site_health' );

/**
 * Site Health callback evaluating autoloaded options footprint.
 *
 * @return array<string, mixed>
 */
function asent_site_health_callback() {
	$stats  = asent_measure_autoload( 10 );
	$budget = (int) $stats['warn_kb'];
	$status = $stats['total_kb'] > $budget ? 'recommended' : 'good';

	return array(
		'label'       => sprintf(
			/* translators: 1: Total autoload KB, 2: Option count */
			__( 'Autoloaded wp_options size is %1$s KB across %2$d rows', 'autoload-sentinel' ),
			number_format_i18n( $stats['total_kb'], 1 ),
			(int) $stats['row_count']
		),
		'status'      => $status,
		'badge'       => array(
			'label' => __( 'Performance', 'autoload-sentinel' ),
			'color' => 'good' === $status ? 'green' : 'orange',
		),
		'description' => sprintf(
			'<p>%s</p>',
			esc_html__( 'Keep autoloaded options under 800 KB to avoid database memory stalls and slower TTFB on every request. Open Tools -> Autoload Sentinel for visual vendor breakdown and safe 1-click cleanup.', 'autoload-sentinel' )
		),
		'actions'     => sprintf(
			'<p><a href="%s" class="button">%s</a></p>',
			esc_url( admin_url( 'tools.php?page=autoload-sentinel' ) ),
			esc_html__( 'Open Autoload Sentinel Studio', 'autoload-sentinel' )
		),
		'test'        => 'asent_autoload_budget',
	);
}

/**
 * Enforce configured runtime hardening rules cleanly.
 */
function asent_apply_hardening() {
	$cfg = asent_get_settings();

	if ( ! empty( $cfg['disable_xmlrpc'] ) ) {
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter(
			'wp_headers',
			static function ( $headers ) {
				unset( $headers['X-Pingback'] );
				return $headers;
			}
		);
	}

	if ( ! empty( $cfg['hide_wp_generator'] ) ) {
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'the_generator', '__return_empty_string' );
	}

	if ( ! empty( $cfg['block_rest_users'] ) ) {
		add_filter(
			'rest_endpoints',
			static function ( $endpoints ) {
				if ( ! is_user_logged_in() ) {
					unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
				}
				return $endpoints;
			}
		);
	}

	if ( ! empty( $cfg['block_author_enum'] ) ) {
		add_action(
			'init',
			static function () {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( ! is_admin() && isset( $_GET['author'] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$raw = sanitize_text_field( wp_unslash( $_GET['author'] ) );
					if ( is_numeric( $raw ) ) {
						wp_die(
							esc_html__( 'Author enumeration is disabled.', 'autoload-sentinel' ),
							esc_html__( 'Forbidden', 'autoload-sentinel' ),
							array( 'response' => 403 )
						);
					}
				}
			}
		);
	}

	if ( ! empty( $cfg['send_sec_headers'] ) ) {
		add_action(
			'send_headers',
			static function () {
				if ( is_admin() || headers_sent() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
					return;
				}
				if ( function_exists( 'header_remove' ) ) {
					header_remove( 'X-Powered-By' );
				}
				header( 'X-Content-Type-Options: nosniff', false );
				header( 'X-Frame-Options: SAMEORIGIN', false );
				header( 'Referrer-Policy: strict-origin-when-cross-origin', false );
				header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()', false );
			},
			20
		);
	}
}
add_action( 'plugins_loaded', 'asent_apply_hardening', 5 );

/**
 * Enqueue dedicated Studio CSS & JS strictly on the Autoload Sentinel screen.
 *
 * @param string $hook Current admin screen suffix.
 */
function asent_enqueue_assets( $hook ) {
	if ( 'tools_page_autoload-sentinel' !== $hook ) {
		return;
	}
	wp_enqueue_style( 'asent-admin', ASENT_URL . 'assets/admin.css', array(), ASENT_VERSION );
	wp_enqueue_script( 'asent-admin', ASENT_URL . 'assets/admin.js', array(), ASENT_VERSION, true );
	wp_localize_script(
		'asent-admin',
		'ASENT_DATA',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'asent_ajax_nonce' ),
			'i18n'    => array(
				'loading' => __( 'Loading option payload...', 'autoload-sentinel' ),
				'copied'  => __( 'Diagnostic JSON copied to clipboard!', 'autoload-sentinel' ),
				'confirm' => __( 'Disable autoload for this option? Protected core options are whitelisted and safe.', 'autoload-sentinel' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'asent_enqueue_assets' );

/**
 * AJAX: Inspect option value payload safely.
 */
function asent_ajax_inspect_option() {
	check_ajax_referer( 'asent_ajax_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized', 'autoload-sentinel' ) ), 403 );
	}
	$key = isset( $_POST['option_name'] ) ? sanitize_text_field( wp_unslash( $_POST['option_name'] ) ) : '';
	if ( '' === $key ) {
		wp_send_json_error( array( 'message' => __( 'Invalid option name.', 'autoload-sentinel' ) ), 400 );
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT option_name, autoload, option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
			$key
		),
		ARRAY_A
	);
	if ( ! is_array( $row ) ) {
		wp_send_json_error( array( 'message' => __( 'Option not found.', 'autoload-sentinel' ) ), 404 );
	}
	$raw       = (string) ( $row['option_value'] ?? '' );
	$parsed    = maybe_unserialize( $raw );
	$formatted = is_array( $parsed ) || is_object( $parsed )
		? wp_json_encode( $parsed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES )
		: $raw;
	if ( ! is_string( $formatted ) ) {
		$formatted = $raw;
	}
	if ( strlen( $formatted ) > 12000 ) {
		$formatted = substr( $formatted, 0, 12000 ) . "\n\n... [truncated cleanly at 12,000 bytes for UI safety]";
	}
	wp_send_json_success(
		array(
			'option_name' => (string) $row['option_name'],
			'autoload'    => (string) $row['autoload'],
			'bytes'       => strlen( $raw ),
			'vendor'      => asent_detect_vendor( $key ),
			'preview'     => $formatted,
		)
	);
}
add_action( 'wp_ajax_asent_inspect_option', 'asent_ajax_inspect_option' );

/**
 * AJAX: Toggle option autoload state safely ('off' or 'yes') with undo history.
 */
function asent_ajax_toggle_autoload() {
	check_ajax_referer( 'asent_ajax_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized', 'autoload-sentinel' ) ), 403 );
	}
	$key  = isset( $_POST['option_name'] ) ? sanitize_text_field( wp_unslash( $_POST['option_name'] ) ) : '';
	$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'off';
	if ( '' === $key || in_array( $key, asent_protected_options(), true ) ) {
		wp_send_json_error( array( 'message' => __( 'Core WordPress option is protected and cannot be modified.', 'autoload-sentinel' ) ), 400 );
	}
	$target_state = ( 'yes' === $mode ) ? 'yes' : 'off';

	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$prev = (string) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
			$key
		)
	);
	if ( '' === $prev ) {
		wp_send_json_error( array( 'message' => __( 'Option key not found.', 'autoload-sentinel' ) ), 404 );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$updated = $wpdb->update(
		$wpdb->options,
		array( 'autoload' => $target_state ),
		array( 'option_name' => $key ),
		array( '%s' ),
		array( '%s' )
	);

	if ( false === $updated ) {
		wp_send_json_error( array( 'message' => __( 'Database update failed.', 'autoload-sentinel' ) ), 500 );
	}
	wp_cache_delete( 'alloptions', 'options' );

	$undo = get_option( ASENT_ROLLBACK_OPT, array() );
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
	update_option( ASENT_ROLLBACK_OPT, array_slice( $undo, 0, 30 ), false );

	wp_send_json_success(
		array(
			'option_name' => $key,
			'autoload'    => $target_state,
			'message'     => sprintf(
				/* translators: 1: option key, 2: new autoload state */
				__( 'Updated "%1$s" autoload -> %2$s.', 'autoload-sentinel' ),
				$key,
				$target_state
			),
		)
	);
}
add_action( 'wp_ajax_asent_toggle_autoload', 'asent_ajax_toggle_autoload' );

/**
 * Register Tools -> Autoload Sentinel Studio screen (plus legacy slug redirect compatibility).
 */
function asent_register_admin_menu() {
	add_management_page(
		__( 'Autoload Sentinel Studio', 'autoload-sentinel' ),
		__( 'Autoload Sentinel', 'autoload-sentinel' ),
		'manage_options',
		'autoload-sentinel',
		'asent_render_admin_page'
	);
}
add_action( 'admin_menu', 'asent_register_admin_menu' );

/**
 * Render Autoload Sentinel Studio dashboard.
 */
function asent_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$notice_msg = '';

	if ( isset( $_POST['asent_purge_transients'] ) && check_admin_referer( 'asent_transients_nonce' ) ) {
		global $wpdb;
		$now = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$expired_keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d LIMIT 500",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$now
			)
		);
		$deleted = 0;
		if ( is_array( $expired_keys ) ) {
			foreach ( $expired_keys as $timeout_key ) {
				$tname = substr( (string) $timeout_key, strlen( '_transient_timeout_' ) );
				if ( '' !== $tname && delete_transient( $tname ) ) {
					$deleted++;
				}
			}
		}
		/* translators: %d: Number of expired transients deleted */
		$notice_msg = sprintf( __( 'Safely purged %d expired transients from wp_options.', 'autoload-sentinel' ), $deleted );
	}

	if ( isset( $_POST['asent_purge_revisions'] ) && check_admin_referer( 'asent_revisions_nonce' ) ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rev_ids = $wpdb->get_col(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('revision','auto-draft') LIMIT 300"
		);
		$purged = 0;
		if ( is_array( $rev_ids ) ) {
			foreach ( $rev_ids as $rid ) {
				if ( wp_delete_post( (int) $rid, true ) ) {
					$purged++;
				}
			}
		}
		/* translators: %d: Number of old post revisions and auto-drafts purged */
		$notice_msg = sprintf( __( 'Purged %d post revisions & auto-drafts cleanly.', 'autoload-sentinel' ), $purged );
	}

	if ( isset( $_POST['asent_purge_wc_sessions'] ) && check_admin_referer( 'asent_wc_sess_nonce' ) ) {
		global $wpdb;
		$sess_tbl = $wpdb->prefix . 'woocommerce_sessions';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sess_tbl ) );
		if ( $exists === $sess_tbl ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows_del   = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$sess_tbl} WHERE session_expiry < %d LIMIT 2000", time() ) );
			/* translators: %d: Number of expired WooCommerce session rows purged */
			$notice_msg = sprintf( __( 'Purged %d expired WooCommerce session rows cleanly.', 'autoload-sentinel' ), $rows_del );
		} else {
			$notice_msg = __( 'WooCommerce sessions table not present on this site.', 'autoload-sentinel' );
		}
	}

	if ( isset( $_POST['asent_save_submit'] ) && check_admin_referer( 'asent_save_settings_nonce' ) ) {
		$next = array(
			'disable_xmlrpc'    => isset( $_POST['disable_xmlrpc'] ) ? 1 : 0,
			'block_author_enum' => isset( $_POST['block_author_enum'] ) ? 1 : 0,
			'block_rest_users'  => isset( $_POST['block_rest_users'] ) ? 1 : 0,
			'send_sec_headers'  => isset( $_POST['send_sec_headers'] ) ? 1 : 0,
			'hide_wp_generator' => isset( $_POST['hide_wp_generator'] ) ? 1 : 0,
			'autoload_warn_kb'  => isset( $_POST['autoload_warn_kb'] ) ? max( 200, min( 4096, absint( wp_unslash( $_POST['autoload_warn_kb'] ) ) ) ) : 800,
		);
		update_option( ASENT_OPTION, $next, false );
		$notice_msg = __( 'Runtime hardening & budget settings saved.', 'autoload-sentinel' );
	}

	$cfg   = asent_get_settings();
	$stats = asent_measure_autoload( 35 );
	$crons = asent_get_cron_events();
	$undo  = get_option( ASENT_ROLLBACK_OPT, array() );
	if ( ! is_array( $undo ) ) {
		$undo = array();
	}

	$score      = (int) $stats['score'];
	$ring_circ  = 251.3;
	$ring_dash  = round( ( $score / 100 ) * $ring_circ, 1 );
	$score_tone = $score >= 85 ? 'good' : ( $score >= 60 ? 'warn' : 'crit' );
	$pct_budget = min( 100, (int) round( ( $stats['total_kb'] / max( 1, (int) $stats['warn_kb'] ) ) * 100 ) );
	$palette    = array( '#6366f1', '#10b981', '#a855f7', '#f59e0b', '#ec4899', '#64748b' );
	$export     = wp_json_encode(
		array(
			'generated_at'       => gmdate( 'c' ),
			'wp_version'         => get_bloginfo( 'version' ),
			'total_autoload_kb'  => $stats['total_kb'],
			'autoload_rows'      => $stats['row_count'],
			'expired_transients' => $stats['expired_transients'],
			'vendors'            => $stats['vendors'],
			'top_options'        => $stats['top_keys'],
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
	);
	?>
	<div class="wrap as-studio">
		<?php if ( '' !== $notice_msg ) : ?>
			<div class="as-toast is-visible" role="status"><?php echo esc_html( $notice_msg ); ?></div>
		<?php else : ?>
			<div class="as-toast" id="asent-toast" role="status"></div>
		<?php endif; ?>

		<div class="as-hero">
			<div class="as-hero-left">
				<div class="as-kicker">
					<span class="as-dot"></span>
					<?php esc_html_e( 'DATABASE AUTOLOAD & HARDENING STUDIO', 'autoload-sentinel' ); ?>
					<span class="as-ver">v<?php echo esc_html( ASENT_VERSION ); ?></span>
				</div>
				<h1><?php esc_html_e( 'Autoload Sentinel', 'autoload-sentinel' ); ?></h1>
				<p><?php esc_html_e( 'Visual wp_options autoload profiler with plugin-vendor attribution, safe payload inspection, 1-click non-autoload optimization, WP-Cron monitor, and edge hardening.', 'autoload-sentinel' ); ?></p>
			</div>
			<div class="as-hero-actions">
				<form method="post" action="">
					<?php wp_nonce_field( 'asent_transients_nonce' ); ?>
					<button type="submit" name="asent_purge_transients" class="as-btn as-btn-primary">
						<?php esc_html_e( 'Purge Expired Transients', 'autoload-sentinel' ); ?>
					</button>
				</form>
				<form method="post" action="">
					<?php wp_nonce_field( 'asent_revisions_nonce' ); ?>
					<button type="submit" name="asent_purge_revisions" class="as-btn as-btn-ghost">
						<?php esc_html_e( 'Purge Revisions', 'autoload-sentinel' ); ?>
					</button>
				</form>
				<form method="post" action="">
					<?php wp_nonce_field( 'asent_wc_sess_nonce' ); ?>
					<button type="submit" name="asent_purge_wc_sessions" class="as-btn as-btn-ghost">
						<?php esc_html_e( 'Purge WC Sessions', 'autoload-sentinel' ); ?>
					</button>
				</form>
				<button type="button" class="as-btn as-btn-ghost" id="asent-copy-report" data-report="<?php echo esc_attr( (string) $export ); ?>">
					<?php esc_html_e( 'Copy JSON Snapshot', 'autoload-sentinel' ); ?>
				</button>
			</div>
		</div>

		<div class="as-kpi-grid">
			<div class="as-card as-gauge-card as-tone-<?php echo esc_attr( $score_tone ); ?>">
				<svg class="as-ring" viewBox="0 0 100 100" aria-hidden="true">
					<circle class="as-ring-bg" cx="50" cy="50" r="40"></circle>
					<circle class="as-ring-fg" cx="50" cy="50" r="40" stroke-dasharray="<?php echo esc_attr( $ring_dash . ' ' . $ring_circ ); ?>"></circle>
				</svg>
				<div>
					<div class="as-kpi-lbl"><?php esc_html_e( 'DB Health Score', 'autoload-sentinel' ); ?></div>
					<div class="as-kpi-val"><?php echo esc_html( (string) $score ); ?><span>/100</span></div>
					<div class="as-kpi-sub"><?php echo esc_html( $pct_budget . '% ' . __( 'of budget used', 'autoload-sentinel' ) ); ?></div>
				</div>
			</div>

			<div class="as-card">
				<div class="as-kpi-lbl"><?php esc_html_e( 'Autoload Footprint', 'autoload-sentinel' ); ?></div>
				<div class="as-kpi-val"><?php echo esc_html( number_format_i18n( $stats['total_kb'], 1 ) ); ?> <small>KB</small></div>
				<div class="as-bar-track"><div class="as-bar-fill" style="width:<?php echo esc_attr( (string) $pct_budget ); ?>%;"></div></div>
				/* translators: %d: Configured wp_options autoload warning limit in kilobytes. */
				<div class="as-kpi-sub"><?php echo esc_html( sprintf( __( 'Target threshold: <= %d KB', 'autoload-sentinel' ), (int) $stats['warn_kb'] ) ); ?></div>
			</div>

			<div class="as-card">
				<div class="as-kpi-lbl"><?php esc_html_e( 'Active / Off Options', 'autoload-sentinel' ); ?></div>
				<div class="as-kpi-val"><?php echo esc_html( (string) $stats['row_count'] ); ?> <small>/ <?php echo esc_html( (string) $stats['disabled_count'] ); ?></small></div>
				<div class="as-kpi-sub"><?php esc_html_e( 'WP 6.6-7.1 auto + yes vs off', 'autoload-sentinel' ); ?></div>
			</div>

			<div class="as-card">
				<div class="as-kpi-lbl"><?php esc_html_e( 'Expired Transients', 'autoload-sentinel' ); ?></div>
				<div class="as-kpi-val"><?php echo esc_html( (string) $stats['expired_transients'] ); ?></div>
				<div class="as-kpi-sub"><?php esc_html_e( 'Safe zero-risk cleanup queue', 'autoload-sentinel' ); ?></div>
			</div>
		</div>

		<?php if ( ! empty( $stats['vendors'] ) ) : ?>
			<div class="as-panel">
				<div class="as-panel-head">
					<h2><?php esc_html_e( 'Autoload Footprint by Plugin / Subsystem', 'autoload-sentinel' ); ?></h2>
					<span class="as-muted"><?php esc_html_e( 'Top contributors loaded on every page request', 'autoload-sentinel' ); ?></span>
				</div>
				<div class="as-stacked-bar" aria-label="<?php esc_attr_e( 'Vendor storage breakdown', 'autoload-sentinel' ); ?>">
					<?php
					$denom = max( 1, (int) $stats['total_bytes'] );
					foreach ( $stats['vendors'] as $vi => $v ) :
						$w     = max( 3, round( ( $v['bytes'] / $denom ) * 100, 1 ) );
						$color = $palette[ $vi % count( $palette ) ];
						?>
						<div class="as-stack-seg" style="width:<?php echo esc_attr( (string) $w ); ?>%;background:<?php echo esc_attr( $color ); ?>;" title="<?php echo esc_attr( $v['name'] . ': ' . $v['kb'] . ' KB' ); ?>"></div>
					<?php endforeach; ?>
				</div>
				<div class="as-legend">
					<?php foreach ( $stats['vendors'] as $vi => $v ) : ?>
						<span class="as-legend-item">
							<i style="background:<?php echo esc_attr( $palette[ $vi % count( $palette ) ] ); ?>;"></i>
							<strong><?php echo esc_html( $v['name'] ); ?></strong>
							<span><?php echo esc_html( $v['kb'] . ' KB' ); ?></span>
						</span>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>

		<div class="as-tabs" role="tablist">
			<button type="button" class="as-tab is-active" data-tab="inspector" role="tab" aria-selected="true"><?php esc_html_e( 'Options Inspector', 'autoload-sentinel' ); ?></button>
			<button type="button" class="as-tab" data-tab="cron" role="tab" aria-selected="false"><?php esc_html_e( 'WP-Cron Schedule', 'autoload-sentinel' ); ?> (<?php echo esc_html( (string) count( $crons ) ); ?>)</button>
			<button type="button" class="as-tab" data-tab="hardening" role="tab" aria-selected="false"><?php esc_html_e( 'Hardening & Budget', 'autoload-sentinel' ); ?></button>
			<button type="button" class="as-tab" data-tab="rollback" role="tab" aria-selected="false"><?php esc_html_e( 'Change Log', 'autoload-sentinel' ); ?> (<?php echo esc_html( (string) count( $undo ) ); ?>)</button>
		</div>

		<div class="as-tab-pane is-active" data-pane="inspector">
			<div class="as-panel">
				<div class="as-panel-head">
					<h2><?php esc_html_e( 'Heaviest Autoloaded Keys (Top 35)', 'autoload-sentinel' ); ?></h2>
					<input type="search" id="asent-filter-input" class="as-search" placeholder="<?php esc_attr_e( 'Filter option key or vendor...', 'autoload-sentinel' ); ?>">
				</div>
				<div class="as-table-wrap">
					<table class="as-table" id="asent-options-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Option Key', 'autoload-sentinel' ); ?></th>
								<th><?php esc_html_e( 'Vendor', 'autoload-sentinel' ); ?></th>
								<th><?php esc_html_e( 'State', 'autoload-sentinel' ); ?></th>
								<th><?php esc_html_e( 'Size (KB)', 'autoload-sentinel' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'autoload-sentinel' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $stats['top_keys'] as $row ) : ?>
								<tr data-search="<?php echo esc_attr( strtolower( $row['option_name'] . ' ' . $row['vendor'] ) ); ?>">
									<td><code><?php echo esc_html( $row['option_name'] ); ?></code></td>
									<td><span class="as-pill"><?php echo esc_html( $row['vendor'] ); ?></span></td>
									<td><span class="as-badge-state" data-state="<?php echo esc_attr( $row['autoload'] ); ?>"><?php echo esc_html( $row['autoload'] ); ?></span></td>
									<td><strong><?php echo esc_html( number_format_i18n( $row['kb'], 1 ) ); ?> KB</strong></td>
									<td class="as-row-actions">
										<button type="button" class="as-btn-sm as-inspect-btn" data-opt="<?php echo esc_attr( $row['option_name'] ); ?>"><?php esc_html_e( 'View Payload', 'autoload-sentinel' ); ?></button>
										<?php if ( ! empty( $row['protected'] ) ) : ?>
											<span class="as-lock-tag"><?php esc_html_e( 'Core Protected', 'autoload-sentinel' ); ?></span>
										<?php else : ?>
											<button type="button" class="as-btn-sm as-btn-warn as-toggle-btn" data-opt="<?php echo esc_attr( $row['option_name'] ); ?>" data-mode="off"><?php esc_html_e( 'Set Off', 'autoload-sentinel' ); ?></button>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>

		<div class="as-tab-pane" data-pane="cron">
			<div class="as-panel">
				<div class="as-panel-head">
					<h2><?php esc_html_e( 'Scheduled WP-Cron Hooks', 'autoload-sentinel' ); ?></h2>
					<span class="as-muted"><?php esc_html_e( 'Inspect stalled or frequent background tasks', 'autoload-sentinel' ); ?></span>
				</div>
				<div class="as-table-wrap">
					<table class="as-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Hook Name', 'autoload-sentinel' ); ?></th>
								<th><?php esc_html_e( 'Recurrence', 'autoload-sentinel' ); ?></th>
								<th><?php esc_html_e( 'Status', 'autoload-sentinel' ); ?></th>
								<th><?php esc_html_e( 'Next Run', 'autoload-sentinel' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $crons as $ev ) : ?>
								<tr>
									<td><code><?php echo esc_html( $ev['hook'] ); ?></code></td>
									<td><span class="as-pill"><?php echo esc_html( $ev['schedule'] ); ?></span></td>
									<td>
										<?php if ( ! empty( $ev['overdue'] ) ) : ?>
											<span class="as-pill is-crit"><?php esc_html_e( 'Overdue', 'autoload-sentinel' ); ?></span>
										<?php else : ?>
											<span class="as-pill is-good"><?php esc_html_e( 'Queued', 'autoload-sentinel' ); ?></span>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( $ev['is_past'] ? $ev['next_in'] . ' ago' : 'in ' . $ev['next_in'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>

		<div class="as-tab-pane" data-pane="hardening">
			<div class="as-panel">
				<div class="as-panel-head">
					<h2><?php esc_html_e( 'Runtime Hardening & Alert Threshold', 'autoload-sentinel' ); ?></h2>
				</div>
				<form method="post" action="" class="as-form">
					<?php wp_nonce_field( 'asent_save_settings_nonce' ); ?>
					<div class="as-toggle-grid">
						<label class="as-toggle-card">
							<input type="checkbox" name="disable_xmlrpc" value="1" <?php checked( 1, (int) $cfg['disable_xmlrpc'] ); ?>>
							<div>
								<strong><?php esc_html_e( 'Disable XML-RPC & X-Pingback', 'autoload-sentinel' ); ?></strong>
								<span><?php esc_html_e( 'Blocks brute-force multicall floods without touching REST API.', 'autoload-sentinel' ); ?></span>
							</div>
						</label>
						<label class="as-toggle-card">
							<input type="checkbox" name="block_author_enum" value="1" <?php checked( 1, (int) $cfg['block_author_enum'] ); ?>>
							<div>
								<strong><?php esc_html_e( 'Block ?author=N User Enumeration', 'autoload-sentinel' ); ?></strong>
								<span><?php esc_html_e( 'Prevents automated username harvesting scans.', 'autoload-sentinel' ); ?></span>
							</div>
						</label>
						<label class="as-toggle-card">
							<input type="checkbox" name="block_rest_users" value="1" <?php checked( 1, (int) $cfg['block_rest_users'] ); ?>>
							<div>
								<strong><?php esc_html_e( 'Hide /wp/v2/users from Guests', 'autoload-sentinel' ); ?></strong>
								<span><?php esc_html_e( 'Preserves Gutenberg & admin functionality for logged-in users.', 'autoload-sentinel' ); ?></span>
							</div>
						</label>
						<label class="as-toggle-card">
							<input type="checkbox" name="send_sec_headers" value="1" <?php checked( 1, (int) $cfg['send_sec_headers'] ); ?>>
							<div>
								<strong><?php esc_html_e( 'Emit HTTP Security Headers', 'autoload-sentinel' ); ?></strong>
								<span><?php esc_html_e( 'Adds nosniff, SAMEORIGIN, Referrer & Permissions policies.', 'autoload-sentinel' ); ?></span>
							</div>
						</label>
						<label class="as-toggle-card">
							<input type="checkbox" name="hide_wp_generator" value="1" <?php checked( 1, (int) $cfg['hide_wp_generator'] ); ?>>
							<div>
								<strong><?php esc_html_e( 'Remove WP Generator & X-Powered-By', 'autoload-sentinel' ); ?></strong>
								<span><?php esc_html_e( 'Conceals core/PHP stack fingerprinting headers.', 'autoload-sentinel' ); ?></span>
							</div>
						</label>
						<div class="as-toggle-card">
							<div>
								<strong><label for="asent_warn_kb"><?php esc_html_e( 'Site Health Alert Threshold (KB)', 'autoload-sentinel' ); ?></label></strong>
								<input type="number" id="asent_warn_kb" name="autoload_warn_kb" min="200" max="4096" value="<?php echo esc_attr( (string) $cfg['autoload_warn_kb'] ); ?>" class="regular-text">
							</div>
						</div>
					</div>
					<p><button type="submit" name="asent_save_submit" class="as-btn as-btn-primary"><?php esc_html_e( 'Save Configuration', 'autoload-sentinel' ); ?></button></p>
				</form>
			</div>
		</div>

		<div class="as-tab-pane" data-pane="rollback">
			<div class="as-panel">
				<div class="as-panel-head">
					<h2><?php esc_html_e( 'Autoload Change History & Undo', 'autoload-sentinel' ); ?></h2>
					<span class="as-muted"><?php esc_html_e( '1-click rollback if any plugin expects eager loading', 'autoload-sentinel' ); ?></span>
				</div>
				<div class="as-table-wrap">
					<table class="as-table">
						<thead><tr><th><?php esc_html_e( 'Option Key', 'autoload-sentinel' ); ?></th><th><?php esc_html_e( 'Change', 'autoload-sentinel' ); ?></th><th><?php esc_html_e( 'Timestamp', 'autoload-sentinel' ); ?></th><th><?php esc_html_e( 'Rollback', 'autoload-sentinel' ); ?></th></tr></thead>
						<tbody>
							<?php if ( empty( $undo ) ) : ?>
								<tr><td colspan="4"><?php esc_html_e( 'No autoload changes recorded yet.', 'autoload-sentinel' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $undo as $entry ) : ?>
									<tr>
										<td><code><?php echo esc_html( (string) ( $entry['option_name'] ?? '' ) ); ?></code></td>
										<td><code><?php echo esc_html( (string) ( $entry['from'] ?? '' ) . ' -> ' . (string) ( $entry['to'] ?? '' ) ); ?></code></td>
										<td><?php echo esc_html( (string) ( $entry['ts'] ?? '' ) ); ?></td>
										<td><button type="button" class="as-btn-sm as-toggle-btn" data-opt="<?php echo esc_attr( (string) ( $entry['option_name'] ?? '' ) ); ?>" data-mode="yes"><?php esc_html_e( 'Restore Yes', 'autoload-sentinel' ); ?></button></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>

		<div class="as-modal" id="asent-payload-modal" hidden>
			<div class="as-modal-card">
				<div class="as-modal-head">
					<h3 id="asent-modal-title"><?php esc_html_e( 'Option Payload Inspector', 'autoload-sentinel' ); ?></h3>
					<button type="button" class="as-btn-sm" id="asent-modal-close">&times;</button>
				</div>
				<div class="as-modal-meta" id="asent-modal-meta"></div>
				<pre class="as-code-pre" id="asent-modal-body"></pre>
			</div>
		</div>
	</div>
	<?php
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	\WP_CLI::add_command(
		'autoload-sentinel',
		static function ( $args, $assoc_args ) {
			$limit = isset( $assoc_args['limit'] ) ? absint( $assoc_args['limit'] ) : 15;
			$stats = asent_measure_autoload( $limit );
			\WP_CLI::line(
				sprintf(
					'Autoload Total: %s KB across %d rows (Score: %d/100, Expired Transients: %d)',
					$stats['total_kb'],
					$stats['row_count'],
					$stats['score'],
					$stats['expired_transients']
				)
			);
			\WP_CLI\Utils\format_items( 'table', $stats['top_keys'], array( 'option_name', 'vendor', 'autoload', 'kb' ) );
		}
	);
}
