<?php
/**
 * Plugin Name: EOSITE Guard - Security & Autoload Monitor
 * Plugin URI: https://github.com/shoyebjhd/eosite-security-autoload-guard
 * Description: Lightweight WordPress Site Health & WP-CLI monitor for WordPress 6.6+ wp_options autoload bloat (yes/on/auto), HTTP security headers, XML-RPC hardening, and author enumeration blocking.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Tested up to: 6.7
 * Requires PHP: 7.4
 * Author: Abdullah Al Shoyeb
 * Author URI: https://eosite.com/about/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: eosite-guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_GUARD_VERSION', '1.0.0' );
define( 'EOSITE_GUARD_OPTION', 'eosite_guard_settings' );

/**
 * Retrieve plugin settings with safe defaults (non-autoloaded).
 *
 * @return array<string, mixed>
 */
function eosite_guard_get_settings() {
	$defaults = array(
		'disable_xmlrpc'     => 1,
		'block_author_enum'  => 1,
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
 * Query WordPress 6.6+ compatible autoload totals cleanly (`yes`, `on`, `auto`, `auto-on`).
 *
 * @param int $top_limit Number of top serialized options to inspect.
 * @return array{total_bytes:int, total_kb:float, row_count:int, top_keys:array<int, array{option_name:string, autoload:string, kb:float}>}
 */
function eosite_guard_measure_autoload( $top_limit = 10 ) {
	global $wpdb;

	$autoload_flags = array( 'yes', 'on', 'auto', 'auto-on' );
	$placeholders   = implode( ',', array_fill( 0, count( $autoload_flags ), '%s' ) );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$summary = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT COUNT(*) AS row_count, COALESCE(SUM(LENGTH(option_value)), 0) AS total_bytes FROM {$wpdb->options} WHERE autoload IN ({$placeholders})",
			$autoload_flags
		)
	);

	$top_limit = max( 1, min( 25, absint( $top_limit ) ) );
	$params    = array_merge( $autoload_flags, array( $top_limit ) );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT option_name, autoload, ROUND(LENGTH(option_value) / 1024, 1) AS kb FROM {$wpdb->options} WHERE autoload IN ({$placeholders}) ORDER BY LENGTH(option_value) DESC LIMIT %d",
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
 * Enforce configurable XML-RPC, generator, and user-enumeration hardening.
 */
add_filter( 'xmlrpc_enabled', function( $enabled ) {
	$cfg = eosite_guard_get_settings();
	return ! empty( $cfg['disable_xmlrpc'] ) ? false : $enabled;
} );

add_filter( 'wp_headers', function( $headers ) {
	$cfg = eosite_guard_get_settings();
	if ( ! empty( $cfg['disable_xmlrpc'] ) ) {
		unset( $headers['X-Pingback'] );
	}
	return $headers;
} );

add_action( 'init', function() {
	$cfg = eosite_guard_get_settings();
	if ( ! empty( $cfg['hide_wp_generator'] ) ) {
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'the_generator', '__return_empty_string' );
	}
	if ( ! empty( $cfg['block_author_enum'] ) && ! is_admin() && isset( $_REQUEST['author'] ) && is_numeric( $_REQUEST['author'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		wp_die(
			esc_html__( 'Author enumeration requests are disabled for security.', 'eosite-guard' ),
			esc_html__( 'Forbidden', 'eosite-guard' ),
			array( 'response' => 403 )
		);
	}
} );

add_action( 'send_headers', function() {
	if ( is_admin() || headers_sent() ) {
		return;
	}
	$cfg = eosite_guard_get_settings();
	if ( empty( $cfg['send_sec_headers'] ) ) {
		return;
	}
	if ( function_exists( 'header_remove' ) ) {
		@header_remove( 'X-Powered-By' );
	}
	header( 'X-Content-Type-Options: nosniff', false );
	header( 'X-Frame-Options: SAMEORIGIN', false );
	header( 'Referrer-Policy: strict-origin-when-cross-origin', false );
	header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()', false );
}, 20 );

/**
 * Integrate cleanly into WordPress Core Site Health (`Tools -> Site Health`).
 */
add_filter( 'site_status_tests', function( $tests ) {
	$tests['direct']['eosite_guard_autoload'] = array(
		'label' => __( 'EOSITE Autoloaded Options Budget', 'eosite-guard' ),
		'test'  => 'eosite_guard_site_health_autoload_test',
	);
	$tests['direct']['eosite_guard_security'] = array(
		'label' => __( 'EOSITE Security & Enumeration Guard', 'eosite-guard' ),
		'test'  => 'eosite_guard_site_health_security_test',
	);
	return $tests;
} );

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

	$result = array(
		'label'       => $is_ok
			? sprintf(
				/* translators: 1: current autoload KB, 2: threshold KB */
				__( 'Autoloaded options are lean (%1$s KB / %2$d KB budget)', 'eosite-guard' ),
				number_format_i18n( $stats['total_kb'], 1 ),
				$warn_kb
			)
			: sprintf(
				/* translators: 1: current autoload KB, 2: threshold KB */
				__( 'Autoloaded wp_options bloat detected (%1$s KB exceeds %2$d KB)', 'eosite-guard' ),
				number_format_i18n( $stats['total_kb'], 1 ),
				$warn_kb
			),
		'status'      => $is_ok ? 'good' : 'recommended',
		'badge'       => array(
			'label' => __( 'Performance', 'eosite-guard' ),
			'color' => $is_ok ? 'green' : 'orange',
		),
		'description' => sprintf(
			'<p>%s</p>',
			sprintf(
				/* translators: 1: row count, 2: KB size */
				esc_html__( 'Currently %1$d rows across yes/on/auto autoload states load %2$s KB on every WordPress bootstrap.', 'eosite-guard' ),
				$stats['row_count'],
				number_format_i18n( $stats['total_kb'], 1 )
			)
		),
		'actions'     => sprintf(
			'<p><a href="%s">%s</a></p>',
			esc_url( admin_url( 'tools.php?page=eosite-guard' ) ),
			esc_html__( 'Inspect heaviest autoload keys in Tools -> EOSITE Guard', 'eosite-guard' )
		),
		'test'        => 'eosite_guard_autoload',
	);

	return $result;
}

/**
 * Site Health test for XML-RPC, file editing, and author enumeration locks.
 *
 * @return array<string, mixed>
 */
function eosite_guard_site_health_security_test() {
	$cfg          = eosite_guard_get_settings();
	$xmlrpc_off   = ! empty( $cfg['disable_xmlrpc'] );
	$enum_blocked = ! empty( $cfg['block_author_enum'] );
	$headers_on   = ! empty( $cfg['send_sec_headers'] );
	$all_good     = ( $xmlrpc_off && $enum_blocked && $headers_on );

	return array(
		'label'       => $all_good
			? __( 'XML-RPC, enumeration blocking, and security headers active', 'eosite-guard' )
			: __( 'Some EOSITE Guard protections are disabled', 'eosite-guard' ),
		'status'      => $all_good ? 'good' : 'recommended',
		'badge'       => array(
			'label' => __( 'Security', 'eosite-guard' ),
			'color' => $all_good ? 'blue' : 'orange',
		),
		'description' => '<p>' . esc_html__( 'Monitors lightweight WordPress hardening defaults without heavy PHP firewalls or background bloat.', 'eosite-guard' ) . '</p>',
		'actions'     => sprintf(
			'<p><a href="%s">%s</a></p>',
			esc_url( admin_url( 'tools.php?page=eosite-guard' ) ),
			esc_html__( 'Review Guard settings', 'eosite-guard' )
		),
		'test'        => 'eosite_guard_security',
	);
}

/**
 * Register clean read-only & settings screen under `Tools -> EOSITE Guard`.
 */
add_action( 'admin_menu', function() {
	add_management_page(
		__( 'EOSITE Guard - Security & Autoload', 'eosite-guard' ),
		__( 'EOSITE Guard', 'eosite-guard' ),
		'manage_options',
		'eosite-guard',
		'eosite_guard_render_admin_page'
	);
} );

/**
 * Handle settings form submissions safely and render the Tools page.
 */
function eosite_guard_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( isset( $_POST['eosite_guard_save'] ) && check_admin_referer( 'eosite_guard_save_action', 'eosite_guard_nonce' ) ) {
		$next = array(
			'disable_xmlrpc'    => isset( $_POST['disable_xmlrpc'] ) ? 1 : 0,
			'block_author_enum' => isset( $_POST['block_author_enum'] ) ? 1 : 0,
			'send_sec_headers'  => isset( $_POST['send_sec_headers'] ) ? 1 : 0,
			'hide_wp_generator' => isset( $_POST['hide_wp_generator'] ) ? 1 : 0,
			'autoload_warn_kb'  => isset( $_POST['autoload_warn_kb'] ) ? max( 300, min( 5000, absint( wp_unslash( $_POST['autoload_warn_kb'] ) ) ) ) : 800,
		);
		update_option( EOSITE_GUARD_OPTION, $next, false );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'EOSITE Guard settings updated.', 'eosite-guard' ) . '</p></div>';
	}

	$cfg   = eosite_guard_get_settings();
	$stats = eosite_guard_measure_autoload( 12 );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'EOSITE Guard - Security & Autoload Monitor', 'eosite-guard' ); ?></h1>
		<p><?php esc_html_e( 'Inspect WordPress 6.6+ autoloaded wp_options weight cleanly without heavy dashboard bloat.', 'eosite-guard' ); ?></p>

		<h2><?php esc_html_e( 'Current Autoload Summary', 'eosite-guard' ); ?></h2>
		<p>
			<strong><?php esc_html_e( 'Total Autoloaded Size:', 'eosite-guard' ); ?></strong>
			<?php echo esc_html( number_format_i18n( $stats['total_kb'], 1 ) . ' KB' ); ?>
			(<?php echo esc_html( sprintf( '%d rows', $stats['row_count'] ) ); ?>)
			&mdash;
			<?php if ( $stats['total_kb'] <= (int) $cfg['autoload_warn_kb'] ) : ?>
				<span style="color:#007017;font-weight:600;"><?php esc_html_e( 'Healthy', 'eosite-guard' ); ?></span>
			<?php else : ?>
				<span style="color:#b32d2e;font-weight:600;"><?php esc_html_e( 'Over Budget', 'eosite-guard' ); ?></span>
			<?php endif; ?>
		</p>

		<?php if ( ! empty( $stats['top_keys'] ) ) : ?>
			<table class="widefat striped" style="max-width:780px;margin-bottom:24px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Option Name', 'eosite-guard' ); ?></th>
						<th><?php esc_html_e( 'Autoload Value', 'eosite-guard' ); ?></th>
						<th><?php esc_html_e( 'Size (KB)', 'eosite-guard' ); ?></th>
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
					<th scope="row"><?php esc_html_e( 'Hardening Toggles', 'eosite-guard' ); ?></th>
					<td>
						<label><input type="checkbox" name="disable_xmlrpc" value="1" <?php checked( 1, (int) $cfg['disable_xmlrpc'] ); ?>> <?php esc_html_e( 'Disable XML-RPC & X-Pingback', 'eosite-guard' ); ?></label><br>
						<label><input type="checkbox" name="block_author_enum" value="1" <?php checked( 1, (int) $cfg['block_author_enum'] ); ?>> <?php esc_html_e( 'Block ?author=N User Enumeration', 'eosite-guard' ); ?></label><br>
						<label><input type="checkbox" name="send_sec_headers" value="1" <?php checked( 1, (int) $cfg['send_sec_headers'] ); ?>> <?php esc_html_e( 'Send X-Content-Type-Options, XFO & Referrer headers', 'eosite-guard' ); ?></label><br>
						<label><input type="checkbox" name="hide_wp_generator" value="1" <?php checked( 1, (int) $cfg['hide_wp_generator'] ); ?>> <?php esc_html_e( 'Remove WordPress version generator tag', 'eosite-guard' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="autoload_warn_kb"><?php esc_html_e( 'Autoload Budget Warning (KB)', 'eosite-guard' ); ?></label></th>
					<td><input type="number" id="autoload_warn_kb" name="autoload_warn_kb" min="300" max="5000" value="<?php echo esc_attr( (string) $cfg['autoload_warn_kb'] ); ?>" class="small-text"> KB</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save Settings', 'eosite-guard' ), 'primary', 'eosite_guard_save' ); ?>
		</form>

		<hr style="max-width:780px;margin:24px 0;">
		<p>
			<?php esc_html_e( 'Need external HTTP security header, SSL expiry, DNS DMARC, and origin TTFB testing?', 'eosite-guard' ); ?>
			<a href="https://eosite.com/tools/speed-audit/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Launch EOSITE Free 40-Point Audit', 'eosite-guard' ); ?></a> &middot;
			<a href="https://eosite.com/tools/security-headers/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'CSP & Security Headers Generator', 'eosite-guard' ); ?></a>
		</p>
	</div>
	<?php
}

/**
 * Optional WP-CLI diagnostic command (`wp eosite-guard status`).
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'eosite-guard', function() {
		$stats = eosite_guard_measure_autoload( 10 );
		WP_CLI::line( sprintf( 'Autoloaded wp_options: %s KB across %d rows', $stats['total_kb'], $stats['row_count'] ) );
		if ( ! empty( $stats['top_keys'] ) ) {
			WP_CLI\Utils\format_items( 'table', $stats['top_keys'], array( 'option_name', 'autoload', 'kb' ) );
		}
	} );
}
