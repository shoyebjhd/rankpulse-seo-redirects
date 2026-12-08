<?php
/**
 * Plugin Name:       EOSITE RankFlow – Technical SEO, Schema & IndexNow
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Complete technical SEO suite: live editor SERP pixel preview, bulk meta auditor, automated internal linking & orphan detector, JSON-LD Schema.org graph with WooCommerce Product schema, 301/410 redirects & 404 monitor, IndexNow instant pinging, and head hygiene.
 * Version:           2.5.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eosite-rankflow-seo
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_RFLOW_VERSION', '2.5.0' );
define( 'EOSITE_RFLOW_PATH', plugin_dir_path( __FILE__ ) );
define( 'EOSITE_RFLOW_URL', plugin_dir_url( __FILE__ ) );
define( 'EOSITE_RFLOW_BASENAME', plugin_basename( __FILE__ ) );
define( 'EOSITE_RFLOW_OPT_HYGIENE', 'eosite_rflow_hygiene' );
define( 'EOSITE_RFLOW_OPT_REDIRECTS', 'eosite_rflow_redirects' );
define( 'EOSITE_RFLOW_OPT_404', 'eosite_rflow_404_log' );
define( 'EOSITE_RFLOW_OPT_INDEXNOW', 'eosite_rflow_indexnow_settings' );
define( 'EOSITE_RFLOW_OPT_IN_LOG', 'eosite_rflow_indexnow_log' );

require_once EOSITE_RFLOW_PATH . 'includes/class-eosite-rflow-audit.php';
require_once EOSITE_RFLOW_PATH . 'includes/class-eosite-rflow-linker.php';
require_once EOSITE_RFLOW_PATH . 'includes/class-eosite-rflow-schema.php';
require_once EOSITE_RFLOW_PATH . 'includes/class-eosite-rflow-redirects.php';
require_once EOSITE_RFLOW_PATH . 'includes/class-eosite-rflow-indexnow.php';
require_once EOSITE_RFLOW_PATH . 'includes/class-eosite-rflow-hygiene.php';
require_once EOSITE_RFLOW_PATH . 'includes/class-eosite-rflow-rest.php';
require_once EOSITE_RFLOW_PATH . 'includes/class-eosite-rflow-admin.php';
require_once EOSITE_RFLOW_PATH . 'includes/class-eosite-rflow-cli.php';

/**
 * Retrieve hygiene settings merged with safe defaults.
 *
 * @return array<string, int>
 */
function eosite_rflow_get_hygiene() {
	$defaults = array(
		'disable_comments' => 0,
		'disable_xmlrpc'   => 0,
		'clean_head_links' => 1,
		'disable_emojis'   => 0,
		'disable_feeds'    => 0,
		'log_404_hits'     => 1,
		'native_meta_head' => 1,
	);
	$saved = get_option( EOSITE_RFLOW_OPT_HYGIENE, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, $defaults );
}

/**
 * Activation hook: seed non-autoloaded option entries and IndexNow key.
 */
function eosite_rflow_activate() {
	if ( false === get_option( EOSITE_RFLOW_OPT_HYGIENE, false ) ) {
		add_option( EOSITE_RFLOW_OPT_HYGIENE, eosite_rflow_get_hygiene(), '', false );
	}
	if ( false === get_option( EOSITE_RFLOW_OPT_REDIRECTS, false ) ) {
		add_option( EOSITE_RFLOW_OPT_REDIRECTS, array(), '', false );
	}
	if ( false === get_option( EOSITE_RFLOW_OPT_404, false ) ) {
		add_option( EOSITE_RFLOW_OPT_404, array(), '', false );
	}
	if ( false === get_option( EOSITE_RFLOW_OPT_INDEXNOW, false ) ) {
		add_option( EOSITE_RFLOW_OPT_INDEXNOW, Eosite_Rflow_Indexnow::get_default_settings(), '', false );
	}
	if ( ! wp_next_scheduled( 'eosite_rflow_flush_hits' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'eosite_rflow_flush_hits' );
	}
}
register_activation_hook( __FILE__, 'eosite_rflow_activate' );

/**
 * Deactivation hook: flush buffered redirect hits and unschedule cron.
 */
function eosite_rflow_deactivate() {
	Eosite_Rflow_Redirects::flush_hit_buffer();
	wp_clear_scheduled_hook( 'eosite_rflow_flush_hits' );
}
register_deactivation_hook( __FILE__, 'eosite_rflow_deactivate' );

/**
 * Boot all RankFlow modules.
 */
function eosite_rflow_boot() {
	Eosite_Rflow_Audit::init();
	Eosite_Rflow_Linker::init();
	Eosite_Rflow_Schema::init();
	Eosite_Rflow_Redirects::init();
	Eosite_Rflow_Indexnow::init();
	Eosite_Rflow_Hygiene::init();
	Eosite_Rflow_Rest::init();
	if ( is_admin() ) {
		Eosite_Rflow_Admin::init();
	}
	Eosite_Rflow_Cli::init();
}
add_action( 'plugins_loaded', 'eosite_rflow_boot' );
