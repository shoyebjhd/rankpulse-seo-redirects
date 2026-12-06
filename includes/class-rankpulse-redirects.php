<?php
/**
 * RankPulse Lightweight 301/302 Redirect Engine & Live 404 Monitor
 *
 * @package RankPulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RankPulse_Redirects {

	/**
	 * Wire fast pre-render redirect lookup and passive 404 monitor.
	 */
	public static function init() {
		if ( is_admin() ) {
			return;
		}
		add_action( 'template_redirect', array( __CLASS__, 'handle_request' ), 2 );
	}

	/**
	 * Retrieve normalized redirect rules.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_rules() {
		$raw = get_option( RANKPULSE_OPT_REDIRECTS, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Retrieve recent 404 hits log capped safely at 100 unique URLs.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_404_log() {
		$raw = get_option( RANKPULSE_OPT_404, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Match incoming path against exact or wildcard redirects, or log legitimate 404 misses.
	 */
	public static function handle_request() {
		$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '/';
		$path    = '/' . ltrim( (string) wp_parse_url( $req_uri, PHP_URL_PATH ), '/' );
		$path    = rtrim( $path, '/' );
		if ( '' === $path ) {
			$path = '/';
		}

		$rules = self::get_rules();
		if ( ! empty( $rules ) ) {
			foreach ( $rules as $id => $rule ) {
				$src  = '/' . trim( (string) ( $rule['source'] ?? '' ), '/' );
				$dest = trim( (string) ( $rule['target'] ?? '' ) );
				$code = in_array( (int) ( $rule['code'] ?? 301 ), array( 301, 302, 410 ), true ) ? (int) $rule['code'] : 301;
				if ( '/' === $src && '/' !== $path ) {
					continue;
				}

				$matched_url = '';
				if ( false !== strpos( $src, '*' ) ) {
					$prefix = rtrim( strstr( $src, '*', true ), '/' );
					if ( '' !== $prefix && 0 === strpos( $path, $prefix ) ) {
						$tail        = ltrim( substr( $path, strlen( $prefix ) ), '/' );
						$matched_url = str_replace( '$1', $tail, $dest );
					}
				} elseif ( strtolower( $src ) === strtolower( $path ) ) {
					$matched_url = $dest;
				}

				if ( '' !== $matched_url || 410 === $code ) {
					$rules[ $id ]['hits'] = (int) ( $rule['hits'] ?? 0 ) + 1;
					update_option( RANKPULSE_OPT_REDIRECTS, $rules, false );

					if ( 410 === $code ) {
						status_header( 410 );
						nocache_headers();
						exit;
					}
					$abs_dest = 0 === strpos( $matched_url, 'http' ) ? $matched_url : home_url( '/' . ltrim( $matched_url, '/' ) );
					$dest_p   = '/' . trim( (string) wp_parse_url( $abs_dest, PHP_URL_PATH ), '/' );
					if ( strtolower( $dest_p ) !== strtolower( $path ) ) {
						wp_safe_redirect( esc_url_raw( $abs_dest ), $code );
						exit;
					}
				}
			}
		}

		if ( is_404() ) {
			$hygiene = rankpulse_get_hygiene();
			if ( empty( $hygiene['log_404_hits'] ) ) {
				return;
			}
			// Ignore noise asset/bot probes cleanly while capturing broken page links.
			if ( preg_match( '/\.(?:png|jpg|jpeg|gif|webp|ico|css|js|map|txt|xml)$/i', $path ) ) {
				return;
			}
			$log  = self::get_404_log();
			$key  = md5( strtolower( $path ) );
			$ref  = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) ) : '';
			$hits = isset( $log[ $key ]['hits'] ) ? (int) $log[ $key ]['hits'] + 1 : 1;

			$log[ $key ] = array(
				'path'      => sanitize_text_field( $path ),
				'hits'      => $hits,
				'referer'   => $ref,
				'last_seen' => gmdate( 'Y-m-d H:i' ),
			);
			if ( count( $log ) > 100 ) {
				uasort(
					$log,
					function ( $a, $b ) {
						return strcmp( (string) ( $b['last_seen'] ?? '' ), (string) ( $a['last_seen'] ?? '' ) );
					}
				);
				$log = array_slice( $log, 0, 100, true );
			}
			update_option( RANKPULSE_OPT_404, $log, false );
		}
	}
}
