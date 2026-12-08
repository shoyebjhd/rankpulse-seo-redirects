<?php
/**
 * RankFlow IndexNow Instant Discovery, Key Serving, Archive X-Robots-Tag & Sitemap Auditor.
 *
 * @package EositeRankflowSeo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Rflow_Indexnow {

	/**
	 * Wire key verification file, archive crawl headers & auto-ping hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'serve_key_file' ), 0 );
		add_action( 'send_headers', array( __CLASS__, 'emit_crawl_headers' ), 10 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_post_publish' ), 20, 3 );
	}

	/**
	 * Default IndexNow & crawl-budget settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_settings() {
		return array(
			'api_key'           => wp_generate_password( 32, false, false ),
			'auto_ping_publish' => 0,
			'ping_types'        => 'post,page,product',
			'noindex_feeds'     => 1,
			'noindex_search'    => 1,
			'noindex_author'    => 0,
			'noindex_date'      => 1,
		);
	}

	/**
	 * Retrieve merged IndexNow settings cleanly.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$saved = get_option( EOSITE_RFLOW_OPT_INDEXNOW, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_default_settings() );
	}

	/**
	 * Resolve WordPress Sitemap index URL dynamically without hardcoding.
	 *
	 * @return string
	 */
	public static function get_sitemap_index_url() {
		if ( function_exists( 'wp_sitemaps_get_server' ) ) {
			$server = wp_sitemaps_get_server();
			if ( $server && isset( $server->index ) && method_exists( $server->index, 'get_index_url' ) ) {
				$url = (string) $server->index->get_index_url();
				if ( '' !== $url ) {
					return $url;
				}
			}
		}
		return home_url( '/' );
	}

	/**
	 * Serve virtual `/{key}.txt` IndexNow verification file safely (subdirectory-aware).
	 */
	public static function serve_key_file() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '/';
		$path    = Eosite_Rflow_Redirects::normalize_path( $req_uri );

		$cfg = self::get_settings();
		$key = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $cfg['api_key'] );
		if ( '' !== $key && '/' . $key . '.txt' === $path ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'X-Robots-Tag: noindex' );
			echo esc_html( $key );
			exit;
		}
	}

	/**
	 * Emit safe X-Robots-Tag noindex headers on low-value crawl traps when enabled.
	 */
	public static function emit_crawl_headers() {
		if ( is_admin() || headers_sent() ) {
			return;
		}
		$cfg = self::get_settings();
		$hit = ( ! empty( $cfg['noindex_feeds'] ) && is_feed() )
			|| ( ! empty( $cfg['noindex_search'] ) && is_search() )
			|| ( ! empty( $cfg['noindex_author'] ) && is_author() )
			|| ( ! empty( $cfg['noindex_date'] ) && is_date() );

		if ( $hit ) {
			header( 'X-Robots-Tag: noindex, follow', true );
		}
	}

	/**
	 * Auto-ping IndexNow whenever eligible public non-passworded posts publish.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Previous post status.
	 * @param WP_Post $post       Post object.
	 */
	public static function on_post_publish( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || ! ( $post instanceof WP_Post ) ) {
			return;
		}
		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) || '' !== (string) $post->post_password ) {
			return;
		}
		$cfg = self::get_settings();
		if ( empty( $cfg['auto_ping_publish'] ) ) {
			return;
		}
		$allowed = array_filter( array_map( 'trim', explode( ',', (string) $cfg['ping_types'] ) ) );
		if ( ! in_array( $post->post_type, $allowed, true ) ) {
			return;
		}
		if ( get_transient( 'eosite_rflow_ping_' . (int) $post->ID ) ) {
			return;
		}
		$permalink = get_permalink( $post->ID );
		if ( $permalink ) {
			set_transient( 'eosite_rflow_ping_' . (int) $post->ID, 1, 60 );
			self::submit_urls( array( $permalink ), 'auto:' . $old_status . '->publish' );
		}
	}

	/**
	 * Submit up to 500 same-host URLs to IndexNow API cleanly.
	 *
	 * @param array<int, string> $urls    List of canonical URLs.
	 * @param string             $trigger Origin trigger description.
	 * @return array<string, mixed>
	 */
	public static function submit_urls( $urls, $trigger = 'manual' ) {
		$cfg   = self::get_settings();
		$key   = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $cfg['api_key'] );
		$host  = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$clean = array();

		foreach ( (array) $urls as $u ) {
			$u = esc_url_raw( trim( (string) $u ) );
			if ( '' !== $u && (string) wp_parse_url( $u, PHP_URL_HOST ) === $host ) {
				$clean[] = $u;
			}
		}
		$clean = array_values( array_unique( $clean ) );
		if ( empty( $clean ) || '' === $key || '' === $host ) {
			return array(
				'ok'      => false,
				'code'    => 0,
				'count'   => 0,
				'message' => __( 'No valid same-host URLs or API key.', 'eosite-rankflow-seo' ),
			);
		}

		$payload = array(
			'host'        => $host,
			'key'         => $key,
			'keyLocation' => home_url( '/' . $key . '.txt' ),
			'urlList'     => array_slice( $clean, 0, 500 ),
		);

		$res = wp_safe_remote_post(
			'https://api.indexnow.org/indexnow',
			array(
				'timeout' => 8,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode( $payload ),
			)
		);

		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$ok   = in_array( $code, array( 200, 202 ), true );
		$log  = get_option( EOSITE_RFLOW_OPT_IN_LOG, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift(
			$log,
			array(
				'time'    => gmdate( 'Y-m-d H:i:s' ),
				'trigger' => sanitize_text_field( $trigger ),
				'code'    => $code,
				'count'   => count( $clean ),
				'sample'  => $clean[0],
			)
		);
		update_option( EOSITE_RFLOW_OPT_IN_LOG, array_slice( $log, 0, 40 ), false );

		return array(
			'ok'      => $ok,
			'code'    => $code,
			'count'   => count( $clean ),
			'message' => $ok
				/* translators: 1: HTTP status code, 2: submitted URL count. */
				? sprintf( __( 'IndexNow accepted HTTP %1$d (%2$d URL).', 'eosite-rankflow-seo' ), $code, count( $clean ) )
				/* translators: %d: HTTP status code returned. */
				: sprintf( __( 'IndexNow returned HTTP %d.', 'eosite-rankflow-seo' ), $code ),
		);
	}
}
