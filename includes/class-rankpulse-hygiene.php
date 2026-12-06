<?php
/**
 * RankPulse Comment Disabler & WordPress Head Bloat Hygiene Suite
 *
 * @package RankPulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RankPulse_Hygiene {

	/**
	 * Apply lightweight WordPress bloat removal filters according to settings.
	 */
	public static function init() {
		$cfg = rankpulse_get_hygiene();

		if ( ! empty( $cfg['disable_comments'] ) ) {
			add_action( 'admin_init', array( __CLASS__, 'strip_post_type_comments' ) );
			add_filter( 'comments_open', '__return_false', 20, 2 );
			add_filter( 'pings_open', '__return_false', 20, 2 );
			add_filter( 'comments_array', '__return_empty_array', 10, 2 );
			add_action( 'admin_menu', array( __CLASS__, 'remove_comments_menu' ) );
			add_action( 'init', array( __CLASS__, 'remove_admin_bar_comments' ) );
			add_filter( 'rest_endpoints', array( __CLASS__, 'disable_rest_comments' ) );
		}

		if ( ! empty( $cfg['disable_xmlrpc'] ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'pings_open', '__return_false', 20, 2 );
		}

		if ( ! empty( $cfg['clean_head_links'] ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			remove_action( 'wp_head', 'rsd_link' );
			remove_action( 'wp_head', 'wlwmanifest_link' );
			remove_action( 'wp_head', 'wp_shortlink_wp_head' );
			remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
			remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 10 );
		}

		if ( ! empty( $cfg['disable_emojis'] ) ) {
			add_action( 'init', array( __CLASS__, 'strip_emojis' ) );
		}

		if ( ! empty( $cfg['disable_feeds'] ) ) {
			foreach ( array( 'do_feed', 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'redirect_unused_feeds' ), 1 );
			}
			remove_action( 'wp_head', 'feed_links', 2 );
			remove_action( 'wp_head', 'feed_links_extra', 3 );
		}
	}

	/**
	 * Strip comment/trackback post type support sitewide.
	 */
	public static function strip_post_type_comments() {
		foreach ( get_post_types() as $post_type ) {
			if ( post_type_supports( $post_type, 'comments' ) ) {
				remove_post_type_support( $post_type, 'comments' );
				remove_post_type_support( $post_type, 'trackbacks' );
			}
		}
	}

	/**
	 * Remove Comments admin sidebar link.
	 */
	public static function remove_comments_menu() {
		remove_menu_page( 'edit-comments.php' );
	}

	/**
	 * Remove admin bar comment icon cleanly.
	 */
	public static function remove_admin_bar_comments() {
		if ( is_admin_bar_showing() ) {
			remove_action( 'admin_bar_menu', 'wp_admin_bar_comments_menu', 60 );
		}
	}

	/**
	 * Disable anonymous/automated REST `/wp/v2/comments` endpoints cleanly.
	 *
	 * @param array<string, mixed> $endpoints Registered REST routes.
	 * @return array<string, mixed>
	 */
	public static function disable_rest_comments( $endpoints ) {
		unset( $endpoints['/wp/v2/comments'], $endpoints['/wp/v2/comments/(?P<id>[\d]+)'] );
		return $endpoints;
	}

	/**
	 * Strip legacy WordPress emoji inline script & DNS prefetch.
	 */
	public static function strip_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		add_filter( 'emoji_svg_url', '__return_false' );
	}

	/**
	 * Safely redirect unused feeds back to homepage instead of serving duplicate thin archives.
	 */
	public static function redirect_unused_feeds() {
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}
}
