<?php
/**
 * Plugin Name:       RankPulse
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Complete technical SEO suite replacing multiple heavy plugins: Bulk SERP Meta Pixel Auditor (SEOPress/Yoast/Rank Math sync), Automated Internal Linking & Orphan Detector, JSON-LD Schema.org Graph Builder, Pre-Query 301 Redirects with 404 Monitor, and Disable Comments & Head Bloat Cleaner.
 * Version:           2.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rankpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RANKPULSE_VERSION', '2.0.0' );
define( 'RANKPULSE_PATH', plugin_dir_path( __FILE__ ) );
define( 'RANKPULSE_URL', plugin_dir_url( __FILE__ ) );
define( 'RANKPULSE_BASENAME', plugin_basename( __FILE__ ) );
define( 'RANKPULSE_OPT_HYGIENE', 'rankpulse_hygiene' );
define( 'RANKPULSE_OPT_REDIRECTS', 'rankpulse_redirects' );
define( 'RANKPULSE_OPT_404', 'rankpulse_404_log' );

require_once RANKPULSE_PATH . 'includes/class-rankpulse-audit.php';
require_once RANKPULSE_PATH . 'includes/class-rankpulse-linker.php';
require_once RANKPULSE_PATH . 'includes/class-rankpulse-schema.php';
require_once RANKPULSE_PATH . 'includes/class-rankpulse-redirects.php';
require_once RANKPULSE_PATH . 'includes/class-rankpulse-hygiene.php';
require_once RANKPULSE_PATH . 'includes/class-rankpulse-admin.php';

/**
 * Retrieve hygiene toggles merged with defaults.
 *
 * @return array<string, int>
 */
function rankpulse_get_hygiene() {
	$defaults = array(
		'disable_comments'  => 0,
		'disable_xmlrpc'    => 1,
		'clean_head_links'  => 1,
		'disable_emojis'    => 0,
		'disable_feeds'     => 0,
		'log_404_hits'      => 1,
		'native_meta_head'  => 1,
	);
	$saved = get_option( RANKPULSE_OPT_HYGIENE, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, $defaults );
}

/**
 * Initialize default plugin options with autoload disabled where appropriate.
 */
function rankpulse_activate() {
	if ( false === get_option( RANKPULSE_OPT_HYGIENE, false ) ) {
		add_option( RANKPULSE_OPT_HYGIENE, rankpulse_get_hygiene(), '', 'no' );
	}
	if ( false === get_option( RANKPULSE_OPT_REDIRECTS, false ) ) {
		add_option( RANKPULSE_OPT_REDIRECTS, array(), '', 'no' );
	}
	if ( false === get_option( RANKPULSE_OPT_404, false ) ) {
		add_option( RANKPULSE_OPT_404, array(), '', 'no' );
	}
}
register_activation_hook( __FILE__, 'rankpulse_activate' );

/**
 * Add direct link to RankPulse Studio in Plugins screen.
 *
 * @param array<int, string> $links Existing plugin action links.
 * @return array<int, string>
 */
function rankpulse_action_links( $links ) {
	array_unshift(
		$links,
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=rankpulse' ) ),
			esc_html__( 'SEO & Redirects', 'rankpulse' )
		)
	);
	return $links;
}
add_filter( 'plugin_action_links_' . RANKPULSE_BASENAME, 'rankpulse_action_links' );

RankPulse_Audit::init();
RankPulse_Linker::init();
RankPulse_Schema::init();
RankPulse_Redirects::init();
RankPulse_Hygiene::init();
if ( is_admin() ) {
	RankPulse_Admin::init();
}
