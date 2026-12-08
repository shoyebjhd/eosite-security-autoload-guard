<?php
/**
 * Authenticated REST API Endpoints for EOSITE Autoload Profiler.
 *
 * @package EositeAutoloadProfiler
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Apf_Rest {

	/**
	 * Register REST routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Capability check for all admin endpoints.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Register Autoload Profiler REST endpoints.
	 */
	public static function register_routes() {
		$routes = array(
			'/inspect-option'  => 'handle_inspect_option',
			'/toggle-autoload' => 'handle_toggle_autoload',
			'/purge-db'        => 'handle_purge_db',
			'/cron-action'     => 'handle_cron_action',
		);
		foreach ( $routes as $route => $method ) {
			register_rest_route(
				'eosite-apf/v1',
				$route,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'callback'            => array( __CLASS__, $method ),
				)
			);
		}
	}

	/**
	 * Inspect an option's serialized or JSON payload safely.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_inspect_option( WP_REST_Request $req ) {
		$b   = (array) $req->get_json_params();
		$key = sanitize_text_field( (string) ( $b['option_name'] ?? '' ) );
		if ( '' === $key ) {
			return new WP_REST_Response( array( 'message' => __( 'Invalid option name.', 'eosite-autoload-profiler' ) ), 400 );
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
			return new WP_REST_Response( array( 'message' => __( 'Option not found.', 'eosite-autoload-profiler' ) ), 404 );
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
			$formatted = substr( $formatted, 0, 12000 ) . "\n\n... [truncated cleanly at 12,000 bytes]";
		}

		return rest_ensure_response(
			array(
				'option_name' => (string) $row['option_name'],
				'autoload'    => (string) $row['autoload'],
				'bytes'       => strlen( $raw ),
				'vendor'      => Eosite_Apf_Profiler::detect_vendor( $key ),
				'preview'     => $formatted,
			)
		);
	}

	/**
	 * Toggle option autoload state cleanly.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_toggle_autoload( WP_REST_Request $req ) {
		$b    = (array) $req->get_json_params();
		$key  = sanitize_text_field( (string) ( $b['option_name'] ?? '' ) );
		$mode = sanitize_key( (string) ( $b['mode'] ?? 'off' ) );
		$res  = Eosite_Apf_Profiler::toggle_option_autoload( $key, $mode );
		return new WP_REST_Response( $res, (int) $res['code'] );
	}

	/**
	 * Execute database cleanup task safely.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_purge_db( WP_REST_Request $req ) {
		$b    = (array) $req->get_json_params();
		$kind = sanitize_key( (string) ( $b['kind'] ?? 'transients' ) );

		switch ( $kind ) {
			case 'revisions':
				$n = Eosite_Apf_Cleaner::purge_revisions();
				return rest_ensure_response(
					array(
						'purged'  => $n,
						/* translators: %d: number of revisions purged */
						'message' => sprintf( __( 'Purged %d post revisions and auto-drafts.', 'eosite-autoload-profiler' ), $n ),
					)
				);
			case 'orphan_postmeta':
				$n = Eosite_Apf_Cleaner::purge_orphan_postmeta();
				return rest_ensure_response(
					array(
						'purged'  => $n,
						/* translators: %d: number of orphaned postmeta rows deleted */
						'message' => sprintf( __( 'Removed %d orphaned wp_postmeta rows.', 'eosite-autoload-profiler' ), $n ),
					)
				);
			case 'wc_sessions':
				$n = Eosite_Apf_Cleaner::purge_wc_sessions();
				if ( $n < 0 ) {
					return rest_ensure_response( array( 'purged' => 0, 'message' => __( 'WooCommerce sessions table not present.', 'eosite-autoload-profiler' ) ) );
				}
				return rest_ensure_response(
					array(
						'purged'  => $n,
						/* translators: %d: number of WooCommerce session rows purged */
						'message' => sprintf( __( 'Purged %d expired WooCommerce session rows.', 'eosite-autoload-profiler' ), $n ),
					)
				);
			case 'transients':
			default:
				$n = Eosite_Apf_Cleaner::purge_expired_transients();
				return rest_ensure_response(
					array(
						'purged'  => $n,
						/* translators: %d: number of expired transients deleted */
						'message' => sprintf( __( 'Purged %d expired transients from wp_options.', 'eosite-autoload-profiler' ), $n ),
					)
				);
		}
	}

	/**
	 * Run or unschedule a WP-Cron event via REST.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_cron_action( WP_REST_Request $req ) {
		$b   = (array) $req->get_json_params();
		$res = Eosite_Apf_Cleaner::handle_cron_action(
			sanitize_key( (string) ( $b['action'] ?? 'run' ) ),
			sanitize_text_field( (string) ( $b['hook'] ?? '' ) ),
			absint( $b['timestamp'] ?? 0 ),
			(string) ( $b['args'] ?? '[]' )
		);
		return new WP_REST_Response( $res, (int) $res['code'] );
	}
}
