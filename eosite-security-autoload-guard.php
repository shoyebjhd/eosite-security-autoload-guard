<?php
/**
 * Plugin Name:       EOSITE Guard - Security & Autoload Monitor
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Lightweight WordPress Site Health & WP-CLI monitor for WordPress 6.6+ wp_options autoload bloat (yes/on/auto/auto-on), HTTP security headers, XML-RPC hardening, REST & author enumeration blocking.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Tested up to:      6.7
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eosite-security-autoload-guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_GUARD_VERSION', '1.1.0' );
define( 'EOSITE_GUARD_OPTION', 'eosite_guard_settings' );

/**
 * Retrieve plugin settings merged with safe defaults (stored non-autoloaded).
 *
 * @return array<string, int>
 */
function eosite_guard_get_settings() {
	$defaults = array(
		'disable_xmlrpc'     => 1,
		'block_author_enum'  => 1,
		'block_rest_users'   => 1,
		'send_sec_headers'   => 1,
		'hide_wp_generator'  => 1,
		'autoload_warn_kb'   => 800,
	);
	$saved = get_option( EOSITE_GUARD_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, $defaults );
}

/**
 * Add direct Settings link inside Plugins list table.
 *
 * @param array<int, string> $links Existing plugin action links.
 * @return array<int, string>
 */
function eosite_guard_plugin_action_links( $links ) {
	$url = admin_url( 'tools.php?page=eosite-guard' );
	array_unshift(
		$links,
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( $url ),
			esc_html__( 'Inspect & Configure', 'eosite-security-autoload-guard' )
		)
	);
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'eosite_guard_plugin_action_links' );

/**
 * Query WordPress 6.6+ compatible autoload totals cleanly (yes, on, auto, auto-on).
 *
 * @param int $top_limit Number of top serialized options to inspect.
 * @return array{total_bytes:int, total_kb:float, row_count:int, top_keys:array<int, array<string, mixed>>}
 */
function eosite_guard_measure_autoload( $top_limit = 10 ) {
	global $wpdb;

	$autoload_flags = array( 'yes', 'on', 'auto', 'auto-on' );
	$placeholders   = implode( ',', array_fill( 0, count( $autoload_flags ), '%s' ) );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	$summary = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT COUNT(*) AS row_count, COALESCE(SUM(LENGTH(option_value)), 0) AS total_bytes FROM {$wpdb->options} WHERE autoload IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$autoload_flags
		)
	);

	$top_limit = max( 1, min( 25, absint( $top_limit ) ) );
	$params    = array_merge( $autoload_flags, array( $top_limit ) );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT option_name, autoload, ROUND(LENGTH(option_value) / 1024, 1) AS kb FROM {$wpdb->options} WHERE autoload IN ({$placeholders}) ORDER BY LENGTH(option_value) DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$params
		),
		ARRAY_A
	);

	$total_bytes = isset( $summary->total_bytes ) ? (int) $summary->total_bytes : 0;
	return array(
		'total_bytes' => $total_bytes,
		'total_kb'    => round( $total_bytes / 1024, 1 ),
		'row_count'   => isset( $summary->row_count ) ? (int) $summary->row_count : 0,
		'top_keys'    => is_array( $rows ) ? $rows : array(),
	);
}

/**
 * Filter XML-RPC availability.
 *
 * @param bool $enabled Current filter state.
 * @return bool
 */
function eosite_guard_filter_xmlrpc( $enabled ) {
	$cfg = eosite_guard_get_settings();
	return ! empty( $cfg['disable_xmlrpc'] ) ? false : (bool) $enabled;
}
add_filter( 'xmlrpc_enabled', 'eosite_guard_filter_xmlrpc' );

/**
 * Remove X-Pingback HTTP header when XML-RPC is disabled.
 *
 * @param array<string, string> $headers Response headers.
 * @return array<string, string>
 */
function eosite_guard_filter_wp_headers( $headers ) {
	$cfg = eosite_guard_get_settings();
	if ( ! empty( $cfg['disable_xmlrpc'] ) && is_array( $headers ) ) {
		unset( $headers['X-Pingback'] );
	}
	return $headers;
}
add_filter( 'wp_headers', 'eosite_guard_filter_wp_headers' );

/**
 * Strip WordPress version leaks and block ?author=N enumeration.
 */
function eosite_guard_init_hardening() {
	$cfg = eosite_guard_get_settings();
	if ( ! empty( $cfg['hide_wp_generator'] ) ) {
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'the_generator', '__return_empty_string' );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! empty( $cfg['block_author_enum'] ) && ! is_admin() && isset( $_GET['author'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$author_raw = sanitize_text_field( wp_unslash( $_GET['author'] ) );
		if ( is_numeric( $author_raw ) ) {
			wp_die(
				esc_html__( 'Author enumeration requests are disabled for security.', 'eosite-security-autoload-guard' ),
				esc_html__( 'Forbidden', 'eosite-security-autoload-guard' ),
				array( 'response' => 403 )
			);
		}
	}
}
add_action( 'init', 'eosite_guard_init_hardening' );

/**
 * Hide REST API user endpoints from unauthenticated visitors.
 *
 * @param array<string, mixed> $endpoints Registered REST routes.
 * @return array<string, mixed>
 */
function eosite_guard_filter_rest_users( $endpoints ) {
	$cfg = eosite_guard_get_settings();
	if ( ! empty( $cfg['block_rest_users'] ) && ! is_user_logged_in() && is_array( $endpoints ) ) {
		unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
	}
	return $endpoints;
}
add_filter( 'rest_endpoints', 'eosite_guard_filter_rest_users' );

/**
 * Emit non-destructive baseline HTTP security headers cleanly.
 */
function eosite_guard_send_security_headers() {
	if ( is_admin() || headers_sent() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}
	$cfg = eosite_guard_get_settings();
	if ( empty( $cfg['send_sec_headers'] ) ) {
		return;
	}
	if ( function_exists( 'header_remove' ) ) {
		@header_remove( 'X-Powered-By' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
	header( 'X-Content-Type-Options: nosniff', false );
	header( 'X-Frame-Options: SAMEORIGIN', false );
	header( 'Referrer-Policy: strict-origin-when-cross-origin', false );
	header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()', false );
}
add_action( 'send_headers', 'eosite_guard_send_security_headers', 20 );

/**
 * Register Site Health tests under Tools -> Site Health.
 *
 * @param array<string, array<string, mixed>> $tests Core Site Health tests.
 * @return array<string, array<string, mixed>>
 */
function eosite_guard_register_site_health_tests( $tests ) {
	$tests['direct']['eosite_guard_autoload'] = array(
		'label' => __( 'EOSITE Autoloaded Options Budget', 'eosite-security-autoload-guard' ),
		'test'  => 'eosite_guard_site_health_autoload_test',
	);
	$tests['direct']['eosite_guard_security'] = array(
		'label' => __( 'EOSITE Security & Enumeration Guard', 'eosite-security-autoload-guard' ),
		'test'  => 'eosite_guard_site_health_security_test',
	);
	return $tests;
}
add_filter( 'site_status_tests', 'eosite_guard_register_site_health_tests' );

/**
 * Site Health test for WordPress 6.6+ autoloaded wp_options bloat.
 *
 * @return array<string, mixed>
 */
function eosite_guard_site_health_autoload_test() {
	$cfg     = eosite_guard_get_settings();
	$warn_kb = max( 300, absint( $cfg['autoload_warn_kb'] ) );
	$stats   = eosite_guard_measure_autoload( 5 );
	$is_ok   = ( $stats['total_kb'] <= $warn_kb );

	return array(
		'label'       => $is_ok
			? sprintf(
				/* translators: 1: current autoload KB, 2: threshold KB */
				__( 'Autoloaded options are lean (%1$s KB / %2$d KB budget)', 'eosite-security-autoload-guard' ),
				number_format_i18n( $stats['total_kb'], 1 ),
				$warn_kb
			)
			: sprintf(
				/* translators: 1: current autoload KB, 2: threshold KB */
				__( 'Autoloaded wp_options bloat detected (%1$s KB exceeds %2$d KB)', 'eosite-security-autoload-guard' ),
				number_format_i18n( $stats['total_kb'], 1 ),
				$warn_kb
			),
		'status'      => $is_ok ? 'good' : 'recommended',
		'badge'       => array(
			'label' => __( 'Performance', 'eosite-security-autoload-guard' ),
			'color' => $is_ok ? 'green' : 'orange',
		),
		'description' => sprintf(
			'<p>%s</p>',
			sprintf(
				/* translators: 1: row count, 2: KB size */
				esc_html__( 'Currently %1$d rows across yes/on/auto/auto-on autoload states load %2$s KB on every WordPress bootstrap.', 'eosite-security-autoload-guard' ),
				$stats['row_count'],
				number_format_i18n( $stats['total_kb'], 1 )
			)
		),
		'actions'     => sprintf(
			'<p><a href="%s">%s</a></p>',
			esc_url( admin_url( 'tools.php?page=eosite-guard' ) ),
			esc_html__( 'Inspect heaviest autoload keys in Tools -> EOSITE Guard', 'eosite-security-autoload-guard' )
		),
		'test'        => 'eosite_guard_autoload',
	);
}

/**
 * Site Health test for XML-RPC, enumeration, and header locks.
 *
 * @return array<string, mixed>
 */
function eosite_guard_site_health_security_test() {
	$cfg          = eosite_guard_get_settings();
	$all_good     = ( ! empty( $cfg['disable_xmlrpc'] ) && ! empty( $cfg['block_author_enum'] ) && ! empty( $cfg['block_rest_users'] ) && ! empty( $cfg['send_sec_headers'] ) );

	return array(
		'label'       => $all_good
			? __( 'XML-RPC, enumeration blocking, and security headers active', 'eosite-security-autoload-guard' )
			: __( 'Some EOSITE Guard protections are disabled', 'eosite-security-autoload-guard' ),
		'status'      => $all_good ? 'good' : 'recommended',
		'badge'       => array(
			'label' => __( 'Security', 'eosite-security-autoload-guard' ),
			'color' => $all_good ? 'blue' : 'orange',
		),
		'description' => '<p>' . esc_html__( 'Monitors lightweight WordPress hardening defaults without heavy PHP firewalls or background bloat.', 'eosite-security-autoload-guard' ) . '</p>',
		'actions'     => sprintf(
			'<p><a href="%s">%s</a></p>',
			esc_url( admin_url( 'tools.php?page=eosite-guard' ) ),
			esc_html__( 'Review Guard settings', 'eosite-security-autoload-guard' )
		),
		'test'        => 'eosite_guard_security',
	);
}

/**
 * Register clean read-only & settings screen under Tools -> EOSITE Guard.
 */
function eosite_guard_admin_menu() {
	add_management_page(
		__( 'EOSITE Guard - Security & Autoload', 'eosite-security-autoload-guard' ),
		__( 'EOSITE Guard', 'eosite-security-autoload-guard' ),
		'manage_options',
		'eosite-guard',
		'eosite_guard_render_admin_page'
	);
}
add_action( 'admin_menu', 'eosite_guard_admin_menu' );

/**
 * Render Tools -> EOSITE Guard administration screen.
 */
function eosite_guard_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( isset( $_POST['eosite_guard_save'] ) && check_admin_referer( 'eosite_guard_save_action', 'eosite_guard_nonce' ) ) {
		$next = array(
			'disable_xmlrpc'    => isset( $_POST['disable_xmlrpc'] ) ? 1 : 0,
			'block_author_enum' => isset( $_POST['block_author_enum'] ) ? 1 : 0,
			'block_rest_users'  => isset( $_POST['block_rest_users'] ) ? 1 : 0,
			'send_sec_headers'  => isset( $_POST['send_sec_headers'] ) ? 1 : 0,
			'hide_wp_generator' => isset( $_POST['hide_wp_generator'] ) ? 1 : 0,
			'autoload_warn_kb'  => isset( $_POST['autoload_warn_kb'] ) ? max( 300, min( 5000, absint( wp_unslash( $_POST['autoload_warn_kb'] ) ) ) ) : 800,
		);
		update_option( EOSITE_GUARD_OPTION, $next, false );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'EOSITE Guard settings updated.', 'eosite-security-autoload-guard' ) . '</p></div>';
	}

	$cfg   = eosite_guard_get_settings();
	$stats = eosite_guard_measure_autoload( 15 );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'EOSITE Guard - Security & Autoload Monitor', 'eosite-security-autoload-guard' ); ?></h1>
		<p><?php esc_html_e( 'Inspect WordPress 6.6+ autoloaded wp_options weight cleanly without heavy dashboard bloat.', 'eosite-security-autoload-guard' ); ?></p>

		<h2><?php esc_html_e( 'Current Autoload Summary', 'eosite-security-autoload-guard' ); ?></h2>
		<p>
			<strong><?php esc_html_e( 'Total Autoloaded Size:', 'eosite-security-autoload-guard' ); ?></strong>
			<?php echo esc_html( number_format_i18n( $stats['total_kb'], 1 ) . ' KB' ); ?>
			(<?php echo esc_html( sprintf( /* translators: %d: option row count */ __( '%d rows', 'eosite-security-autoload-guard' ), $stats['row_count'] ) ); ?>)
			&mdash;
			<?php if ( $stats['total_kb'] <= (int) $cfg['autoload_warn_kb'] ) : ?>
				<span style="color:#007017;font-weight:600;"><?php esc_html_e( 'Healthy', 'eosite-security-autoload-guard' ); ?></span>
			<?php else : ?>
				<span style="color:#b32d2e;font-weight:600;"><?php esc_html_e( 'Over Budget', 'eosite-security-autoload-guard' ); ?></span>
			<?php endif; ?>
		</p>

		<?php if ( ! empty( $stats['top_keys'] ) ) : ?>
			<table class="widefat striped" style="max-width:820px;margin-bottom:24px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Option Name', 'eosite-security-autoload-guard' ); ?></th>
						<th><?php esc_html_e( 'Autoload Value', 'eosite-security-autoload-guard' ); ?></th>
						<th><?php esc_html_e( 'Size (KB)', 'eosite-security-autoload-guard' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $stats['top_keys'] as $row ) : ?>
						<tr>
							<td><code><?php echo esc_html( (string) $row['option_name'] ); ?></code></td>
							<td><code><?php echo esc_html( (string) $row['autoload'] ); ?></code></td>
							<td><?php echo esc_html( (string) $row['kb'] ); ?> KB</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<form method="post" action="">
			<?php wp_nonce_field( 'eosite_guard_save_action', 'eosite_guard_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Hardening Toggles', 'eosite-security-autoload-guard' ); ?></th>
					<td>
						<label><input type="checkbox" name="disable_xmlrpc" value="1" <?php checked( 1, (int) $cfg['disable_xmlrpc'] ); ?>> <?php esc_html_e( 'Disable XML-RPC & X-Pingback', 'eosite-security-autoload-guard' ); ?></label><br>
						<label><input type="checkbox" name="block_author_enum" value="1" <?php checked( 1, (int) $cfg['block_author_enum'] ); ?>> <?php esc_html_e( 'Block ?author=N User Enumeration', 'eosite-security-autoload-guard' ); ?></label><br>
						<label><input type="checkbox" name="block_rest_users" value="1" <?php checked( 1, (int) $cfg['block_rest_users'] ); ?>> <?php esc_html_e( 'Hide /wp/v2/users REST Endpoint from Guests', 'eosite-security-autoload-guard' ); ?></label><br>
						<label><input type="checkbox" name="send_sec_headers" value="1" <?php checked( 1, (int) $cfg['send_sec_headers'] ); ?>> <?php esc_html_e( 'Send X-Content-Type-Options, XFO & Referrer headers', 'eosite-security-autoload-guard' ); ?></label><br>
						<label><input type="checkbox" name="hide_wp_generator" value="1" <?php checked( 1, (int) $cfg['hide_wp_generator'] ); ?>> <?php esc_html_e( 'Remove WordPress version generator tag', 'eosite-security-autoload-guard' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="autoload_warn_kb"><?php esc_html_e( 'Autoload Budget Warning (KB)', 'eosite-security-autoload-guard' ); ?></label></th>
					<td><input type="number" id="autoload_warn_kb" name="autoload_warn_kb" min="300" max="5000" value="<?php echo esc_attr( (string) $cfg['autoload_warn_kb'] ); ?>" class="small-text"> KB</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save Settings', 'eosite-security-autoload-guard' ), 'primary', 'eosite_guard_save' ); ?>
		</form>

		<hr style="max-width:820px;margin:24px 0;">
		<p>
			<?php esc_html_e( 'Pair with our free external diagnostics:', 'eosite-security-autoload-guard' ); ?>
			<a href="https://eosite.com/tools/autoload-bloat-analyzer/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Autoload Bloat Analyzer', 'eosite-security-autoload-guard' ); ?></a> &middot;
			<a href="https://eosite.com/tools/security-headers/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'CSP & Security Headers Generator', 'eosite-security-autoload-guard' ); ?></a> &middot;
			<a href="https://eosite.com/tools/speed-audit/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( '40-Point Speed & SSL Check', 'eosite-security-autoload-guard' ); ?></a>
		</p>
	</div>
	<?php
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'eosite-guard',
		static function() {
			$stats = eosite_guard_measure_autoload( 15 );
			WP_CLI::line( sprintf( 'Autoloaded wp_options: %s KB across %d rows', $stats['total_kb'], $stats['row_count'] ) );
			if ( ! empty( $stats['top_keys'] ) ) {
				WP_CLI\Utils\format_items( 'table', $stats['top_keys'], array( 'option_name', 'autoload', 'kb' ) );
			}
		}
	);
}
