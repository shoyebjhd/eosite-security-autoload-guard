<?php
/**
 * Admin Studio v2 UI for EOSITE Autoload Profiler & DB Optimizer.
 *
 * @package EositeAutoloadProfiler
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Apf_Admin {

	/**
	 * Wire admin menu, assets, and plugin action link.
	 */
	public static function init() {
		add_filter( 'plugin_action_links_' . EOSITE_APF_BASENAME, array( __CLASS__, 'action_links' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_dashboard_widget' ) );
	}

	/**
	 * Register WP-Admin Dashboard Health Widget for administrators.
	 */
	public static function register_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'eosite_apf_health_widget',
			__( 'EOSITE Autoload Health', 'eosite-autoload-profiler' ),
			array( __CLASS__, 'render_dashboard_widget' )
		);
	}

	/**
	 * Render compact wp_options autoload health widget on WP Dashboard.
	 */
	public static function render_dashboard_widget() {
		$stats  = Eosite_Apf_Profiler::measure_autoload( 5 );
		$status = $stats['total_kb'] <= $stats['warn_kb']
			? __( 'Healthy', 'eosite-autoload-profiler' )
			: __( 'Over Budget', 'eosite-autoload-profiler' );
		?>
		<p>
			<strong><?php esc_html_e( 'Autoload Footprint:', 'eosite-autoload-profiler' ); ?></strong>
			<?php echo esc_html( number_format_i18n( (float) $stats['total_kb'], 1 ) . ' KB / ' . (int) $stats['warn_kb'] . ' KB (' . $status . ')' ); ?>
		</p>
		<p>
			<strong><?php esc_html_e( 'DB Health Score:', 'eosite-autoload-profiler' ); ?></strong>
			<?php echo esc_html( (int) $stats['score'] . '/100' ); ?>
			&bull;
			<strong><?php esc_html_e( 'Active Rows:', 'eosite-autoload-profiler' ); ?></strong>
			<?php echo esc_html( (string) (int) $stats['row_count'] ); ?>
			&bull;
			<strong><?php esc_html_e( 'Expired Transients:', 'eosite-autoload-profiler' ); ?></strong>
			<?php echo esc_html( (string) (int) $stats['expired_transients'] ); ?>
		</p>
		<p>
			<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'tools.php?page=eosite-autoload-profiler' ) ); ?>">
				<?php esc_html_e( 'Open Autoload Profiler', 'eosite-autoload-profiler' ); ?>
			</a>
		</p>
		<?php
	}

	/**
	 * Add direct Studio link on Plugins screen.
	 *
	 * @param array<int, string> $links Existing plugin action links.
	 * @return array<int, string>
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'tools.php?page=eosite-autoload-profiler' ) ),
				esc_html__( 'Open Profiler', 'eosite-autoload-profiler' )
			)
		);
		return $links;
	}

	/**
	 * Register Tools -> Autoload Profiler page.
	 */
	public static function register_menu() {
		add_management_page(
			__( 'EOSITE Autoload Profiler', 'eosite-autoload-profiler' ),
			__( 'Autoload Profiler', 'eosite-autoload-profiler' ),
			'manage_options',
			'eosite-autoload-profiler',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Enqueue Studio CSS & JS strictly on this screen.
	 *
	 * @param string $hook Current admin screen suffix.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'tools_page_eosite-autoload-profiler' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'eosite-apf-admin', EOSITE_APF_URL . 'assets/admin.css', array(), EOSITE_APF_VERSION );
		wp_enqueue_script( 'eosite-apf-admin', EOSITE_APF_URL . 'assets/admin.js', array(), EOSITE_APF_VERSION, true );
		wp_localize_script(
			'eosite-apf-admin',
			'EOSITE_APF_ADMIN',
			array(
				'restRoot' => esc_url_raw( rest_url( 'eosite-apf/v1/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'i18n'     => array(
					'loading' => __( 'Loading option payload...', 'eosite-autoload-profiler' ),
					'copied'  => __( 'Diagnostic JSON snapshot copied.', 'eosite-autoload-profiler' ),
					'confirm' => __( 'Disable autoload for this option? Protected core options cannot be altered.', 'eosite-autoload-profiler' ),
					'unsched' => __( 'Unschedule this WP-Cron event?', 'eosite-autoload-profiler' ),
				),
			)
		);
	}

	/**
	 * Build SVG polyline points for the 14-day autoload trend sparkline.
	 *
	 * @param array<string, array<string, mixed>> $trend Trend points.
	 * @return string
	 */
	private static function build_sparkline_points( $trend ) {
		if ( count( $trend ) < 2 ) {
			return '';
		}
		$vals  = array_values( array_map( static function ( $row ) { return (float) ( $row['kb'] ?? 0 ); }, $trend ) );
		$min_v = min( $vals );
		$max_v = max( $vals );
		$span  = max( 1.0, $max_v - $min_v );
		$count = count( $vals );
		$pts   = array();

		foreach ( $vals as $i => $v ) {
			$x     = round( ( $i / max( 1, $count - 1 ) ) * 300, 1 );
			$y     = round( 52 - ( ( $v - $min_v ) / $span ) * 44, 1 );
			$pts[] = $x . ',' . $y;
		}
		return implode( ' ', $pts );
	}

	/**
	 * Save budget & alert settings if submitted.
	 *
	 * @return string Notice text.
	 */
	private static function maybe_save_settings() {
		if ( ! isset( $_POST['eosite_apf_save_budget'] ) || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		check_admin_referer( 'eosite_apf_budget_nonce' );
		$next = array(
			'autoload_warn_kb' => isset( $_POST['autoload_warn_kb'] ) ? max( 200, min( 4096, absint( wp_unslash( $_POST['autoload_warn_kb'] ) ) ) ) : 800,
			'email_alert'      => isset( $_POST['email_alert'] ) ? 1 : 0,
			'alert_email'      => isset( $_POST['alert_email'] ) ? sanitize_email( wp_unslash( $_POST['alert_email'] ) ) : '',
		);
		update_option( EOSITE_APF_OPT_CFG, $next, false );
		return __( 'Autoload budget and alert preferences saved.', 'eosite-autoload-profiler' );
	}

	/**
	 * Render Autoload Profiler Studio v2 Dashboard.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notice_msg = self::maybe_save_settings();
		$cfg        = Eosite_Apf_Profiler::get_settings();
		$stats      = Eosite_Apf_Profiler::measure_autoload( 40 );
		$counts     = Eosite_Apf_Cleaner::get_cleanup_counts();
		$crons      = Eosite_Apf_Cleaner::get_cron_events();
		$undo       = get_option( EOSITE_APF_OPT_UNDO, array() );
		$undo       = is_array( $undo ) ? $undo : array();
		$trend      = get_option( EOSITE_APF_OPT_TREND, array() );
		$trend      = is_array( $trend ) ? $trend : array();
		if ( empty( $trend ) ) {
			Eosite_Apf_Profiler::record_daily_snapshot( $stats );
			$trend = (array) get_option( EOSITE_APF_OPT_TREND, array() );
		}

		$score      = (int) $stats['score'];
		$ring_circ  = 251.3;
		$ring_dash  = round( ( $score / 100 ) * $ring_circ, 1 );
		$score_tone = $score >= 85 ? 'good' : ( $score >= 60 ? 'warn' : 'crit' );
		$pct_budget = min( 100, (int) round( ( $stats['total_kb'] / max( 1, (int) $stats['warn_kb'] ) ) * 100 ) );
		$palette    = array( '#6366f1', '#10b981', '#a855f7', '#f59e0b', '#ec4899', '#64748b' );
		$spark_pts  = self::build_sparkline_points( $trend );

		$export = wp_json_encode(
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
		<div class="wrap eosite-apf-studio">
			<div class="eosite-apf-toast <?php echo '' !== $notice_msg ? 'is-visible' : ''; ?>" id="eosite-apf-toast" role="status" aria-live="polite"><?php echo esc_html( $notice_msg ); ?></div>

			<div class="eosite-apf-hero">
				<div>
					<div class="eosite-apf-kicker">
						<span class="eosite-apf-dot" aria-hidden="true"></span>
						<?php esc_html_e( 'DATABASE AUTOLOAD PROFILER & CRON STUDIO', 'eosite-autoload-profiler' ); ?>
						<span class="eosite-apf-ver">v<?php echo esc_html( EOSITE_APF_VERSION ); ?></span>
					</div>
					<h1><?php esc_html_e( 'EOSITE Autoload Profiler & DB Optimizer', 'eosite-autoload-profiler' ); ?></h1>
					<p><?php esc_html_e( 'Pinpoint wp_options autoload bloat by plugin vendor, inspect serialized payloads safely, toggle autoload via WordPress 6.6+ APIs with undo rollback, and manage WP-Cron queues.', 'eosite-autoload-profiler' ); ?></p>
				</div>
				<div class="eosite-apf-hero-actions">
					<button type="button" class="eosite-apf-btn eosite-apf-btn-primary eosite-apf-purge-btn" data-kind="transients">
						<?php esc_html_e( 'Purge Expired Transients', 'eosite-autoload-profiler' ); ?>
					</button>
					<button type="button" class="eosite-apf-btn eosite-apf-btn-ghost" id="eosite-apf-copy-report" data-report="<?php echo esc_attr( (string) $export ); ?>">
						<?php esc_html_e( 'Copy JSON Snapshot', 'eosite-autoload-profiler' ); ?>
					</button>
					<button type="button" class="eosite-apf-btn eosite-apf-btn-ghost" id="eosite-apf-export-audit">
						<?php esc_html_e( 'Download Audit JSON', 'eosite-autoload-profiler' ); ?>
					</button>
				</div>
			</div>

			<div class="eosite-apf-checklist">
				<div class="eosite-apf-step <?php echo $stats['total_kb'] <= $stats['warn_kb'] ? 'is-done' : ''; ?>">
					<span class="eosite-apf-step-num">1</span>
					<div>
						<strong><?php esc_html_e( 'Autoload Memory Budget', 'eosite-autoload-profiler' ); ?></strong>
						<span><?php echo esc_html( sprintf( /* translators: 1: current KB, 2: target KB */ __( '%1$s KB of %2$d KB target', 'eosite-autoload-profiler' ), number_format_i18n( $stats['total_kb'], 1 ), (int) $stats['warn_kb'] ) ); ?></span>
					</div>
				</div>
				<div class="eosite-apf-step <?php echo 0 === $stats['expired_transients'] ? 'is-done' : ''; ?>">
					<span class="eosite-apf-step-num">2</span>
					<div>
						<strong><?php esc_html_e( 'Transients Hygiene', 'eosite-autoload-profiler' ); ?></strong>
						<span><?php echo esc_html( sprintf( /* translators: %d: expired transient count */ __( '%d expired transients queued', 'eosite-autoload-profiler' ), (int) $stats['expired_transients'] ) ); ?></span>
					</div>
				</div>
				<div class="eosite-apf-step is-done">
					<span class="eosite-apf-step-num">3</span>
					<div>
						<strong><?php esc_html_e( 'Core Safeguards Active', 'eosite-autoload-profiler' ); ?></strong>
						<span><?php esc_html_e( 'Core options & WP cron hooks locked against accidental edits', 'eosite-autoload-profiler' ); ?></span>
					</div>
				</div>
			</div>

			<div class="eosite-apf-kpi-grid">
				<div class="eosite-apf-card eosite-apf-gauge-card eosite-apf-tone-<?php echo esc_attr( $score_tone ); ?>">
					<svg class="eosite-apf-ring" viewBox="0 0 100 100" aria-hidden="true">
						<circle class="eosite-apf-ring-bg" cx="50" cy="50" r="40"></circle>
						<circle class="eosite-apf-ring-fg" cx="50" cy="50" r="40" stroke-dasharray="<?php echo esc_attr( $ring_dash . ' ' . $ring_circ ); ?>"></circle>
					</svg>
					<div>
						<div class="eosite-apf-kpi-lbl"><?php esc_html_e( 'DB Health Score', 'eosite-autoload-profiler' ); ?></div>
						<div class="eosite-apf-kpi-val"><?php echo esc_html( (string) $score ); ?><span>/100</span></div>
						<div class="eosite-apf-kpi-sub"><?php echo esc_html( $pct_budget . '% ' . __( 'of budget used', 'eosite-autoload-profiler' ) ); ?></div>
					</div>
				</div>

				<div class="eosite-apf-card">
					<div class="eosite-apf-kpi-lbl"><?php esc_html_e( 'Autoload Footprint', 'eosite-autoload-profiler' ); ?></div>
					<?php $apf_delta = Eosite_Apf_Profiler::compute_snapshot_delta( (float) $stats['total_kb'] ); ?>
					<div class="eosite-apf-kpi-val"><?php echo esc_html( number_format_i18n( $stats['total_kb'], 1 ) ); ?> <span>KB</span></div>
					<div class="eosite-apf-bar-track"><div class="eosite-apf-bar-fill" style="width:<?php echo esc_attr( (string) $pct_budget ); ?>%;"></div></div>
					<?php /* translators: 1: Configured limit KB, 2: Delta vs previous snapshot KB */ ?>
					<div class="eosite-apf-kpi-sub"><?php echo esc_html( sprintf( __( 'Target <= %1$d KB · Delta: %2$+.1f KB', 'eosite-autoload-profiler' ), (int) $stats['warn_kb'], (float) $apf_delta['delta_kb'] ) ); ?></div>
				</div>

				<div class="eosite-apf-card">
					<div class="eosite-apf-kpi-lbl"><?php esc_html_e( 'Active / Off Options', 'eosite-autoload-profiler' ); ?></div>
					<div class="eosite-apf-kpi-val"><?php echo esc_html( (string) $stats['row_count'] ); ?> <span>/ <?php echo esc_html( (string) $stats['disabled_count'] ); ?></span></div>
					<div class="eosite-apf-kpi-sub"><?php esc_html_e( 'Eager (yes/on/auto) vs non-autoload', 'eosite-autoload-profiler' ); ?></div>
				</div>

				<div class="eosite-apf-card">
					<div class="eosite-apf-kpi-lbl"><?php esc_html_e( 'Cleanable DB Bloat', 'eosite-autoload-profiler' ); ?></div>
					<div class="eosite-apf-kpi-val"><?php echo esc_html( (string) ( $stats['expired_transients'] + $counts['revisions'] + $counts['orphan_postmeta'] ) ); ?></div>
					<div class="eosite-apf-kpi-sub"><?php esc_html_e( 'Transients + revisions + orphan meta', 'eosite-autoload-profiler' ); ?></div>
				</div>
			</div>

			<?php if ( ! empty( $stats['vendors'] ) ) : ?>
				<div class="eosite-apf-panel" style="margin-bottom:16px;">
					<div class="eosite-apf-panel-head">
						<h2><?php esc_html_e( 'Autoload Footprint by Plugin / Subsystem', 'eosite-autoload-profiler' ); ?></h2>
						<span class="eosite-apf-muted"><?php esc_html_e( 'Top contributors loaded on every page request', 'eosite-autoload-profiler' ); ?></span>
					</div>
					<div class="eosite-apf-stacked-bar" aria-label="<?php esc_attr_e( 'Vendor storage breakdown', 'eosite-autoload-profiler' ); ?>">
						<?php
						$denom = max( 1, (int) $stats['total_bytes'] );
						foreach ( $stats['vendors'] as $vi => $v ) :
							$w     = max( 3, round( ( $v['bytes'] / $denom ) * 100, 1 ) );
							$color = $palette[ $vi % count( $palette ) ];
							?>
							<div class="eosite-apf-stack-seg" style="width:<?php echo esc_attr( (string) $w ); ?>%;background:<?php echo esc_attr( $color ); ?>;" title="<?php echo esc_attr( $v['name'] . ': ' . $v['kb'] . ' KB' ); ?>"></div>
						<?php endforeach; ?>
					</div>
					<div class="eosite-apf-legend">
						<?php foreach ( $stats['vendors'] as $vi => $v ) : ?>
							<span class="eosite-apf-legend-item">
								<i style="background:<?php echo esc_attr( $palette[ $vi % count( $palette ) ] ); ?>;"></i>
								<strong><?php echo esc_html( $v['name'] ); ?></strong>
								<span><?php echo esc_html( $v['kb'] . ' KB' ); ?></span>
							</span>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="eosite-apf-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Autoload Profiler Sections', 'eosite-autoload-profiler' ); ?>">
				<button type="button" role="tab" aria-selected="true" class="eosite-apf-tab is-active" data-tab="inspector"><?php esc_html_e( 'Options & Vendor Profiler', 'eosite-autoload-profiler' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-apf-tab" data-tab="cleaner"><?php esc_html_e( 'Database Cleaner', 'eosite-autoload-profiler' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-apf-tab" data-tab="tables"><?php esc_html_e( 'DB Tables & Overhead', 'eosite-autoload-profiler' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-apf-tab" data-tab="cron"><?php esc_html_e( 'WP-Cron Controller', 'eosite-autoload-profiler' ); ?> (<?php echo esc_html( (string) count( $crons ) ); ?>)</button>
				<button type="button" role="tab" aria-selected="false" class="eosite-apf-tab" data-tab="history"><?php esc_html_e( 'History, Trend & Alerts', 'eosite-autoload-profiler' ); ?></button>
			</div>

			<div class="eosite-apf-tab-pane is-active" role="tabpanel" data-pane="inspector">
				<div class="eosite-apf-panel">
					<div class="eosite-apf-panel-head">
						<h2><?php esc_html_e( 'Heaviest Autoloaded Keys (Top 40)', 'eosite-autoload-profiler' ); ?></h2>
						<input type="search" id="eosite-apf-filter-input" class="eosite-apf-search" placeholder="<?php esc_attr_e( 'Filter option key or vendor...', 'eosite-autoload-profiler' ); ?>">
					</div>
					<div class="eosite-apf-table-wrap">
						<table class="eosite-apf-table" id="eosite-apf-options-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Option Key', 'eosite-autoload-profiler' ); ?></th>
									<th><?php esc_html_e( 'Vendor', 'eosite-autoload-profiler' ); ?></th>
									<th><?php esc_html_e( 'Autoload', 'eosite-autoload-profiler' ); ?></th>
									<th><?php esc_html_e( 'Size (KB)', 'eosite-autoload-profiler' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'eosite-autoload-profiler' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $stats['top_keys'] as $row ) : ?>
									<tr data-search="<?php echo esc_attr( strtolower( $row['option_name'] . ' ' . $row['vendor'] ) ); ?>">
										<td><code><?php echo esc_html( $row['option_name'] ); ?></code></td>
										<td><span class="eosite-apf-pill"><?php echo esc_html( $row['vendor'] ); ?></span></td>
										<td><code><?php echo esc_html( $row['autoload'] ); ?></code></td>
										<td><strong><?php echo esc_html( number_format_i18n( $row['kb'], 1 ) ); ?> KB</strong></td>
										<td class="eosite-apf-row-actions">
											<button type="button" class="eosite-apf-btn-sm eosite-apf-inspect-btn" data-opt="<?php echo esc_attr( $row['option_name'] ); ?>"><?php esc_html_e( 'View Payload', 'eosite-autoload-profiler' ); ?></button>
											<?php if ( ! empty( $row['protected'] ) ) : ?>
												<span class="eosite-apf-lock-tag"><?php esc_html_e( 'Core Protected', 'eosite-autoload-profiler' ); ?></span>
											<?php else : ?>
												<button type="button" class="eosite-apf-btn-sm eosite-apf-btn-warn eosite-apf-toggle-btn" data-opt="<?php echo esc_attr( $row['option_name'] ); ?>" data-mode="off"><?php esc_html_e( 'Set Off', 'eosite-autoload-profiler' ); ?></button>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<div class="eosite-apf-tab-pane" role="tabpanel" data-pane="cleaner">
				<div class="eosite-apf-cleaner-grid">
					<div class="eosite-apf-card">
						<div class="eosite-apf-kpi-lbl"><?php esc_html_e( 'Expired Transients', 'eosite-autoload-profiler' ); ?></div>
						<div class="eosite-apf-kpi-val"><?php echo esc_html( number_format_i18n( $stats['expired_transients'] ) ); ?></div>
						<p class="eosite-apf-muted"><?php esc_html_e( 'Safely removes expired transient rows via core delete_transient().', 'eosite-autoload-profiler' ); ?></p>
						<button type="button" class="eosite-apf-btn eosite-apf-btn-primary eosite-apf-purge-btn" data-kind="transients"><?php esc_html_e( 'Purge Expired Transients', 'eosite-autoload-profiler' ); ?></button>
					</div>
					<div class="eosite-apf-card">
						<div class="eosite-apf-kpi-lbl"><?php esc_html_e( 'Post Revisions & Auto-Drafts', 'eosite-autoload-profiler' ); ?></div>
						<div class="eosite-apf-kpi-val"><?php echo esc_html( number_format_i18n( $counts['revisions'] ) ); ?></div>
						<p class="eosite-apf-muted"><?php esc_html_e( 'Deletes up to 300 historical revisions & auto-drafts cleanly.', 'eosite-autoload-profiler' ); ?></p>
						<button type="button" class="eosite-apf-btn eosite-apf-btn-primary eosite-apf-purge-btn" data-kind="revisions"><?php esc_html_e( 'Purge Revisions', 'eosite-autoload-profiler' ); ?></button>
					</div>
					<div class="eosite-apf-card">
						<div class="eosite-apf-kpi-lbl"><?php esc_html_e( 'Orphaned Postmeta Rows', 'eosite-autoload-profiler' ); ?></div>
						<div class="eosite-apf-kpi-val"><?php echo esc_html( number_format_i18n( $counts['orphan_postmeta'] ) ); ?></div>
						<p class="eosite-apf-muted"><?php esc_html_e( 'Removes postmeta rows whose parent post no longer exists.', 'eosite-autoload-profiler' ); ?></p>
						<button type="button" class="eosite-apf-btn eosite-apf-btn-primary eosite-apf-purge-btn" data-kind="orphan_postmeta"><?php esc_html_e( 'Clean Orphan Postmeta', 'eosite-autoload-profiler' ); ?></button>
					</div>
					<div class="eosite-apf-card">
						<div class="eosite-apf-kpi-lbl"><?php esc_html_e( 'Expired WooCommerce Sessions', 'eosite-autoload-profiler' ); ?></div>
						<div class="eosite-apf-kpi-val"><?php echo esc_html( number_format_i18n( $counts['wc_sessions'] ) ); ?></div>
						<p class="eosite-apf-muted"><?php esc_html_e( 'Purges expired session rows when WooCommerce is installed.', 'eosite-autoload-profiler' ); ?></p>
						<button type="button" class="eosite-apf-btn eosite-apf-btn-primary eosite-apf-purge-btn" data-kind="wc_sessions"><?php esc_html_e( 'Purge WC Sessions', 'eosite-autoload-profiler' ); ?></button>
					</div>
				</div>
			</div>

			<div class="eosite-apf-tab-pane" role="tabpanel" data-pane="tables">
				<?php $db_tables = Eosite_Apf_Cleaner::inspect_db_tables(); ?>
				<div class="eosite-apf-panel">
					<div class="eosite-apf-panel-head">
						<h2><?php esc_html_e( 'Database Table Footprint, Overhead & Orphan Detector', 'eosite-autoload-profiler' ); ?></h2>
						<span class="eosite-apf-muted"><?php echo esc_html( sprintf( '%d tables · %.1f KB total · %.1f KB overhead · %d suspected orphan(s)', $db_tables['table_count'], $db_tables['total_kb'], $db_tables['overhead_kb'], $db_tables['orphan_count'] ) ); ?></span>
					</div>
					<div class="eosite-apf-table-wrap">
						<table class="eosite-apf-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Table Name', 'eosite-autoload-profiler' ); ?></th>
									<th><?php esc_html_e( 'Engine / Owner', 'eosite-autoload-profiler' ); ?></th>
									<th><?php esc_html_e( 'Rows', 'eosite-autoload-profiler' ); ?></th>
									<th><?php esc_html_e( 'Total / Overhead', 'eosite-autoload-profiler' ); ?></th>
									<th><?php esc_html_e( 'Action', 'eosite-autoload-profiler' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $db_tables['tables'] as $tbl ) : ?>
									<tr>
										<td>
											<code><?php echo esc_html( (string) $tbl['name'] ); ?></code>
											<?php if ( ! empty( $tbl['orphan_suspect'] ) ) : ?>
												<span class="eosite-apf-pill is-crit"><?php esc_html_e( 'Orphan Suspect', 'eosite-autoload-profiler' ); ?></span>
											<?php endif; ?>
										</td>
										<td><span class="eosite-apf-pill"><?php echo esc_html( $tbl['engine'] . ' · ' . $tbl['owner'] ); ?></span></td>
										<td><?php echo esc_html( number_format_i18n( (int) $tbl['rows'] ) ); ?></td>
										<td><strong><?php echo esc_html( number_format_i18n( (float) $tbl['total_kb'], 1 ) ); ?> KB</strong> / <?php echo esc_html( number_format_i18n( (float) $tbl['overhead_kb'], 1 ) ); ?> KB</td>
										<td><button type="button" class="eosite-apf-btn-sm eosite-apf-opt-table-btn" data-table="<?php echo esc_attr( (string) $tbl['name'] ); ?>"><?php esc_html_e( 'Optimize Table', 'eosite-autoload-profiler' ); ?></button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<div class="eosite-apf-tab-pane" role="tabpanel" data-pane="cron">
				<div class="eosite-apf-panel">
					<div class="eosite-apf-panel-head">
						<h2><?php esc_html_e( 'WP-Cron Schedule Controller', 'eosite-autoload-profiler' ); ?></h2>
						<span class="eosite-apf-muted"><?php esc_html_e( 'Run overdue hooks immediately or unschedule orphaned plugin crons.', 'eosite-autoload-profiler' ); ?></span>
					</div>
					<div class="eosite-apf-table-wrap">
						<table class="eosite-apf-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Hook Name', 'eosite-autoload-profiler' ); ?></th>
									<th><?php esc_html_e( 'Schedule', 'eosite-autoload-profiler' ); ?></th>
									<th><?php esc_html_e( 'Status', 'eosite-autoload-profiler' ); ?></th>
									<th><?php esc_html_e( 'Next Run', 'eosite-autoload-profiler' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'eosite-autoload-profiler' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $crons as $ev ) : ?>
									<tr>
										<td><code><?php echo esc_html( $ev['hook'] ); ?></code></td>
										<td><span class="eosite-apf-pill"><?php echo esc_html( $ev['schedule'] ); ?></span></td>
										<td>
											<?php if ( ! empty( $ev['overdue'] ) ) : ?>
												<span class="eosite-apf-pill is-crit"><?php esc_html_e( 'Overdue', 'eosite-autoload-profiler' ); ?></span>
											<?php else : ?>
												<span class="eosite-apf-pill is-good"><?php esc_html_e( 'Queued', 'eosite-autoload-profiler' ); ?></span>
											<?php endif; ?>
										</td>
										<td><?php echo esc_html( $ev['is_past'] ? $ev['next_in'] . ' ago' : 'in ' . $ev['next_in'] ); ?></td>
										<td class="eosite-apf-row-actions">
											<button type="button" class="eosite-apf-btn-sm eosite-apf-cron-btn" data-action="run" data-hook="<?php echo esc_attr( $ev['hook'] ); ?>" data-ts="<?php echo esc_attr( (string) $ev['timestamp'] ); ?>" data-args="<?php echo esc_attr( $ev['args_json'] ); ?>"><?php esc_html_e( 'Run Now', 'eosite-autoload-profiler' ); ?></button>
											<?php if ( ! empty( $ev['protected'] ) ) : ?>
												<span class="eosite-apf-lock-tag"><?php esc_html_e( 'Core', 'eosite-autoload-profiler' ); ?></span>
											<?php else : ?>
												<button type="button" class="eosite-apf-btn-sm eosite-apf-btn-warn eosite-apf-cron-btn" data-action="unschedule" data-hook="<?php echo esc_attr( $ev['hook'] ); ?>" data-ts="<?php echo esc_attr( (string) $ev['timestamp'] ); ?>" data-args="<?php echo esc_attr( $ev['args_json'] ); ?>"><?php esc_html_e( 'Unschedule', 'eosite-autoload-profiler' ); ?></button>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<div class="eosite-apf-tab-pane" role="tabpanel" data-pane="history">
				<div class="eosite-apf-two-col">
					<div class="eosite-apf-panel">
						<h2><?php esc_html_e( '14-Day Autoload Footprint Trend & Alerts', 'eosite-autoload-profiler' ); ?></h2>
						<?php if ( '' !== $spark_pts ) : ?>
							<svg class="eosite-apf-sparkline" viewBox="0 0 300 60" aria-label="<?php esc_attr_e( '14-day autoload trend', 'eosite-autoload-profiler' ); ?>">
								<polyline fill="none" stroke="#4f46e5" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" points="<?php echo esc_attr( $spark_pts ); ?>"></polyline>
							</svg>
						<?php else : ?>
							<p class="eosite-apf-muted"><?php esc_html_e( 'Daily snapshots will populate the trend line automatically over the coming days.', 'eosite-autoload-profiler' ); ?></p>
						<?php endif; ?>

						<form method="post" action="" class="eosite-apf-form">
							<?php wp_nonce_field( 'eosite_apf_budget_nonce' ); ?>
							<label><?php esc_html_e( 'Target Autoload Budget (KB)', 'eosite-autoload-profiler' ); ?><input type="number" name="autoload_warn_kb" min="200" max="4096" value="<?php echo esc_attr( (string) $cfg['autoload_warn_kb'] ); ?>"></label>
							<label class="eosite-apf-inline-check"><input type="checkbox" name="email_alert" value="1" <?php checked( 1, (int) $cfg['email_alert'] ); ?>> <?php esc_html_e( 'Send daily email alert if autoload exceeds budget', 'eosite-autoload-profiler' ); ?></label>
							<label><?php esc_html_e( 'Alert Recipient Email (blank = site admin)', 'eosite-autoload-profiler' ); ?><input type="email" name="alert_email" value="<?php echo esc_attr( (string) $cfg['alert_email'] ); ?>"></label>
							<p><button type="submit" name="eosite_apf_save_budget" class="eosite-apf-btn eosite-apf-btn-primary"><?php esc_html_e( 'Save Budget & Alerts', 'eosite-autoload-profiler' ); ?></button></p>
						</form>

						<div style="margin-top:14px;padding-top:12px;border-top:1px solid #e2e8f0;">
							<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
								<strong><?php esc_html_e( 'Settings Blueprint (JSON)', 'eosite-autoload-profiler' ); ?></strong>
								<button type="button" class="eosite-apf-btn-sm" id="eosite-apf-export-bp"><?php esc_html_e( 'Export Blueprint', 'eosite-autoload-profiler' ); ?></button>
							</div>
							<textarea id="eosite-apf-bp-textarea" rows="3" style="width:100%;margin-bottom:8px;font-family:monospace;font-size:12px;" placeholder="<?php esc_attr_e( 'Paste Autoload Profiler settings JSON here to import...', 'eosite-autoload-profiler' ); ?>"></textarea>
							<button type="button" class="eosite-apf-btn-sm" id="eosite-apf-import-bp"><?php esc_html_e( 'Import Blueprint JSON', 'eosite-autoload-profiler' ); ?></button>
						</div>
					</div>

					<div class="eosite-apf-panel">
						<h2><?php esc_html_e( 'Autoload Change History & 1-Click Undo', 'eosite-autoload-profiler' ); ?></h2>
						<div class="eosite-apf-table-wrap">
							<table class="eosite-apf-table">
								<thead><tr><th><?php esc_html_e( 'Option Key', 'eosite-autoload-profiler' ); ?></th><th><?php esc_html_e( 'Change', 'eosite-autoload-profiler' ); ?></th><th><?php esc_html_e( 'Restore', 'eosite-autoload-profiler' ); ?></th></tr></thead>
								<tbody>
									<?php if ( empty( $undo ) ) : ?>
										<tr><td colspan="3"><?php esc_html_e( 'No autoload changes recorded yet.', 'eosite-autoload-profiler' ); ?></td></tr>
									<?php else : ?>
										<?php foreach ( $undo as $entry ) : ?>
											<tr>
												<td><code><?php echo esc_html( (string) ( $entry['option_name'] ?? '' ) ); ?></code><br><small><?php echo esc_html( (string) ( $entry['ts'] ?? '' ) ); ?></small></td>
												<td><code><?php echo esc_html( (string) ( $entry['from'] ?? '' ) . ' -> ' . (string) ( $entry['to'] ?? '' ) ); ?></code></td>
												<td><button type="button" class="eosite-apf-btn-sm eosite-apf-toggle-btn" data-opt="<?php echo esc_attr( (string) ( $entry['option_name'] ?? '' ) ); ?>" data-mode="yes"><?php esc_html_e( 'Restore On', 'eosite-autoload-profiler' ); ?></button></td>
											</tr>
										<?php endforeach; ?>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
					</div>
				</div>
			</div>

			<div class="eosite-apf-modal" id="eosite-apf-payload-modal" role="dialog" aria-modal="true" aria-labelledby="eosite-apf-modal-title" hidden>
				<div class="eosite-apf-modal-card">
					<div class="eosite-apf-modal-head">
						<h3 id="eosite-apf-modal-title"><?php esc_html_e( 'Option Payload Inspector', 'eosite-autoload-profiler' ); ?></h3>
						<button type="button" class="eosite-apf-btn-sm" id="eosite-apf-modal-close" aria-label="<?php esc_attr_e( 'Close modal', 'eosite-autoload-profiler' ); ?>">&times;</button>
					</div>
					<div class="eosite-apf-modal-meta" id="eosite-apf-modal-meta"></div>
					<pre class="eosite-apf-code-pre" id="eosite-apf-modal-body"></pre>
				</div>
			</div>
		</div>
		<?php
	}
}
