<?php
/**
 * Plugin Name:       EOSITE Autoload Profiler & DB Optimizer
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Visual wp_options autoload bloat profiler with plugin vendor attribution, safe payload inspector, WordPress 6.6+ autoload toggle & undo history, 14-day trend sparkline, orphan postmeta/transient/revision cleaner, Site Health test, and WP-Cron controller.
 * Version:           2.6.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eosite-autoload-profiler
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_APF_VERSION', '2.6.0' );
define( 'EOSITE_APF_PATH', plugin_dir_path( __FILE__ ) );
define( 'EOSITE_APF_URL', plugin_dir_url( __FILE__ ) );
define( 'EOSITE_APF_BASENAME', plugin_basename( __FILE__ ) );
define( 'EOSITE_APF_OPT_CFG', 'eosite_apf_settings' );
define( 'EOSITE_APF_OPT_UNDO', 'eosite_apf_undo_log' );
define( 'EOSITE_APF_OPT_TREND', 'eosite_apf_trend_log' );

require_once EOSITE_APF_PATH . 'includes/class-eosite-apf-profiler.php';
require_once EOSITE_APF_PATH . 'includes/class-eosite-apf-cleaner.php';
require_once EOSITE_APF_PATH . 'includes/class-eosite-apf-rest.php';
require_once EOSITE_APF_PATH . 'includes/class-eosite-apf-admin.php';
require_once EOSITE_APF_PATH . 'includes/class-eosite-apf-cli.php';

/**
 * Retrieve plugin settings merged with safe defaults.
 *
 * @return array<string, mixed>
 */
function eosite_apf_get_settings() {
	return Eosite_Apf_Profiler::get_settings();
}

/**
 * Activation hook: seed non-autoloaded settings and schedule daily snapshot cron.
 */
function eosite_apf_activate() {
	if ( false === get_option( EOSITE_APF_OPT_CFG, false ) ) {
		add_option( EOSITE_APF_OPT_CFG, Eosite_Apf_Profiler::get_default_settings(), '', false );
	}
	if ( ! wp_next_scheduled( 'eosite_apf_daily_snapshot' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'eosite_apf_daily_snapshot' );
	}
}
register_activation_hook( __FILE__, 'eosite_apf_activate' );

/**
 * Deactivation hook: unschedule daily cron cleanly.
 */
function eosite_apf_deactivate() {
	wp_clear_scheduled_hook( 'eosite_apf_daily_snapshot' );
}
register_deactivation_hook( __FILE__, 'eosite_apf_deactivate' );

/**
 * Boot all Autoload Profiler modules.
 */
function eosite_apf_boot() {
	Eosite_Apf_Profiler::init();
	Eosite_Apf_Rest::init();
	if ( is_admin() ) {
		Eosite_Apf_Admin::init();
	}
	Eosite_Apf_Cli::init();
}
add_action( 'plugins_loaded', 'eosite_apf_boot' );
