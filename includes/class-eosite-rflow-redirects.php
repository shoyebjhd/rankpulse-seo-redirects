<?php
/**
 * RankFlow 301/302/410 Redirect Engine, Loop Guard & 404 Monitor.
 *
 * @package EositeRankflowSeo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Rflow_Redirects {

	/**
	 * Wire redirect handling, buffered hit flushes, and passive 404 logging.
	 */
	public static function init() {
		add_action( 'eosite_rflow_flush_hits', array( __CLASS__, 'flush_hit_buffer' ) );
		if ( ! is_admin() ) {
			add_action( 'template_redirect', array( __CLASS__, 'handle_request' ), 2 );
		}
	}

	/**
	 * Retrieve normalized redirect rules.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_rules() {
		$raw = get_option( EOSITE_RFLOW_OPT_REDIRECTS, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Retrieve recent 404 hits log capped safely at 100 unique URLs.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_404_log() {
		$raw = get_option( EOSITE_RFLOW_OPT_404, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Normalize request path cleanly with subdirectory prefix stripped.
	 *
	 * @param string $raw_uri Raw REQUEST_URI string.
	 * @return string
	 */
	public static function normalize_path( $raw_uri ) {
		$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$req_path  = trim( (string) wp_parse_url( (string) $raw_uri, PHP_URL_PATH ), '/' );
		if ( '' !== $home_path && 0 === strpos( $req_path, $home_path ) ) {
			$req_path = ltrim( substr( $req_path, strlen( $home_path ) ), '/' );
		}
		return '' === $req_path ? '/' : '/' . $req_path;
	}

	/**
	 * Match a path cleanly against exact and wildcard redirect rules.
	 *
	 * @param string                             $path  Normalized site-relative path.
	 * @param array<string, array<string,mixed>> $rules Redirect rules map.
	 * @return array<string, mixed>|null Matched action or null if no rule matched.
	 */
	public static function match_rule( $path, $rules ) {
		foreach ( $rules as $id => $rule ) {
			$src  = '/' . trim( (string) ( $rule['source'] ?? '' ), '/' );
			$dest = trim( (string) ( $rule['target'] ?? '' ) );
			$code = in_array( (int) ( $rule['code'] ?? 301 ), array( 301, 302, 410 ), true ) ? (int) $rule['code'] : 301;
			if ( '/' === $src && '/' !== $path ) {
				continue;
			}

			$is_match    = false;
			$matched_url = '';

			if ( false !== strpos( $src, '*' ) ) {
				$prefix = rtrim( (string) strstr( $src, '*', true ), '/' );
				if ( '' !== $prefix && ( $path === $prefix || 0 === strpos( $path, $prefix . '/' ) ) ) {
					$is_match    = true;
					$tail        = ltrim( substr( $path, strlen( $prefix ) ), '/' );
					$matched_url = str_replace( '$1', $tail, $dest );
				}
			} elseif ( strtolower( $src ) === strtolower( $path ) ) {
				$is_match    = true;
				$matched_url = $dest;
			}

			if ( $is_match ) {
				return array(
					'id'     => $id,
					'code'   => $code,
					'target' => $matched_url,
				);
			}
		}

		return null;
	}

	/**
	 * Buffer redirect hits in a transient before writing wp_options.
	 *
	 * @param string $rule_id Matched rule ID.
	 */
	private static function record_hit( $rule_id ) {
		$buf             = get_transient( 'eosite_rflow_redirect_hits' );
		$buf             = is_array( $buf ) ? $buf : array();
		$buf[ $rule_id ] = (int) ( $buf[ $rule_id ] ?? 0 ) + 1;
		set_transient( 'eosite_rflow_redirect_hits', $buf, DAY_IN_SECONDS );
		if ( array_sum( $buf ) >= 20 ) {
			self::flush_hit_buffer();
		}
	}

	/**
	 * Flush buffered redirect hit increments into persistent option.
	 */
	public static function flush_hit_buffer() {
		$buf = get_transient( 'eosite_rflow_redirect_hits' );
		if ( ! is_array( $buf ) || empty( $buf ) ) {
			return;
		}
		delete_transient( 'eosite_rflow_redirect_hits' );
		$rules = self::get_rules();
		$dirty = false;
		foreach ( $buf as $id => $cnt ) {
			if ( isset( $rules[ $id ] ) ) {
				$rules[ $id ]['hits'] = (int) ( $rules[ $id ]['hits'] ?? 0 ) + (int) $cnt;
				$dirty                = true;
			}
		}
		if ( $dirty ) {
			update_option( EOSITE_RFLOW_OPT_REDIRECTS, $rules, false );
		}
	}

	/**
	 * Parse and upsert redirect rules from an in-memory CSV string (zero fopen).
	 *
	 * @param string $csv_text Raw CSV contents (`source,target,code[,hits]`).
	 * @return array<string, mixed>
	 */
	public static function import_csv( $csv_text ) {
		$lines = preg_split( '/\R/', (string) $csv_text );
		if ( ! is_array( $lines ) ) {
			$lines = array();
		}

		$rules    = self::get_rules();
		$imported = 0;
		$updated  = 0;
		$skipped  = 0;
		$errors   = array();
		$row_num  = 0;

		foreach ( $lines as $raw_line ) {
			$line = trim( (string) $raw_line );
			if ( '' === $line ) {
				continue;
			}
			++$row_num;
			$cols = str_getcsv( $line );
			if ( ! is_array( $cols ) || empty( $cols ) ) {
				++$skipped;
				continue;
			}

			$col0 = trim( (string) ( $cols[0] ?? '' ) );
			$col1 = trim( (string) ( $cols[1] ?? '' ) );
			if ( 1 === $row_num && 'source' === strtolower( $col0 ) && 'target' === strtolower( $col1 ) ) {
				continue;
			}

			if ( preg_match( '#^https?://#i', $col0 ) ) {
				$source = self::normalize_path( $col0 );
			} else {
				$source = '/' . ltrim( sanitize_text_field( $col0 ), '/' );
			}

			$code_raw = isset( $cols[2] ) && '' !== trim( (string) $cols[2] ) ? trim( (string) $cols[2] ) : '301';
			$code     = ctype_digit( $code_raw ) ? (int) $code_raw : 0;
			if ( ! in_array( $code, array( 301, 302, 410 ), true ) ) {
				++$skipped;
				$errors[] = sprintf(
					/* translators: 1: row number, 2: status code. */
					__( 'Row %1$d: invalid status code "%2$s" (expected 301, 302, or 410).', 'eosite-rankflow-seo' ),
					$row_num,
					sanitize_text_field( $code_raw )
				);
				continue;
			}

			if ( '' === $col0 || '/' === $source ) {
				++$skipped;
				$errors[] = sprintf(
					/* translators: %d: row number. */
					__( 'Row %d: invalid or root source path.', 'eosite-rankflow-seo' ),
					$row_num
				);
				continue;
			}

			$target = '';
			if ( 410 !== $code ) {
				if ( '' === $col1 ) {
					++$skipped;
					$errors[] = sprintf(
						/* translators: %d: row number. */
						__( 'Row %d: target URL/path is required for 301/302.', 'eosite-rankflow-seo' ),
						$row_num
					);
					continue;
				}
				if ( preg_match( '#^https?://#i', $col1 ) ) {
					if ( ! wp_http_validate_url( $col1 ) ) {
						++$skipped;
						$errors[] = sprintf(
							/* translators: %d: row number. */
							__( 'Row %d: invalid target URL.', 'eosite-rankflow-seo' ),
							$row_num
						);
						continue;
					}
					$target      = esc_url_raw( $col1 );
					$target_path = self::normalize_path( (string) wp_parse_url( $target, PHP_URL_PATH ) );
					$target_host = strtolower( (string) wp_parse_url( $target, PHP_URL_HOST ) );
					$site_host   = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
					if ( $target_host === $site_host && strtolower( $target_path ) === strtolower( $source ) ) {
						++$skipped;
						$errors[] = sprintf(
							/* translators: %d: row number. */
							__( 'Row %d: self-redirect loop detected.', 'eosite-rankflow-seo' ),
							$row_num
						);
						continue;
					}
				} else {
					$target = '/' . ltrim( sanitize_text_field( $col1 ), '/' );
					if ( strtolower( $target ) === strtolower( $source ) ) {
						++$skipped;
						$errors[] = sprintf(
							/* translators: %d: row number. */
							__( 'Row %d: self-redirect loop detected.', 'eosite-rankflow-seo' ),
							$row_num
						);
						continue;
					}
				}
			}

			$id   = 'rd_' . substr( md5( strtolower( $source ) ), 0, 10 );
			$hits = isset( $cols[3] ) ? absint( $cols[3] ) : 0;
			if ( isset( $rules[ $id ] ) ) {
				++$updated;
				$hits = max( $hits, (int) ( $rules[ $id ]['hits'] ?? 0 ) );
			} else {
				++$imported;
			}

			$rules[ $id ] = array(
				'id'     => $id,
				'source' => $source,
				'target' => $target,
				'code'   => $code,
				'hits'   => $hits,
			);
		}

		if ( $imported > 0 || $updated > 0 ) {
			update_option( EOSITE_RFLOW_OPT_REDIRECTS, $rules, false );
		}

		return array(
			'imported' => $imported,
			'updated'  => $updated,
			'skipped'  => $skipped,
			'errors'   => array_slice( $errors, 0, 20 ),
			'total'    => count( $rules ),
		);
	}

	/**
	 * Match incoming path against redirects or log legitimate 404 misses.
	 */
	public static function handle_request() {
		$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '/';
		$path    = self::normalize_path( $req_uri );
		$rules   = self::get_rules();

		if ( ! empty( $rules ) ) {
			$matched = self::match_rule( $path, $rules );
			if ( is_array( $matched ) ) {
				self::record_hit( (string) $matched['id'] );
				$code = (int) $matched['code'];

				if ( 410 === $code ) {
					status_header( 410 );
					nocache_headers();
					header( 'X-Robots-Tag: noindex, nofollow' );
					wp_die(
						esc_html__( 'This resource has been permanently removed (HTTP 410 Gone).', 'eosite-rankflow-seo' ),
						esc_html__( '410 Gone', 'eosite-rankflow-seo' ),
						array( 'response' => 410 )
					);
				}

				$matched_url = (string) $matched['target'];
				if ( '' !== $matched_url ) {
					$abs_dest = 0 === strpos( $matched_url, 'http' ) ? $matched_url : home_url( '/' . ltrim( $matched_url, '/' ) );
					$dest_p   = self::normalize_path( (string) wp_parse_url( $abs_dest, PHP_URL_PATH ) );
					if ( strtolower( $dest_p ) !== strtolower( $path ) ) {
						wp_safe_redirect( esc_url_raw( $abs_dest ), $code );
						exit;
					}
				}
			}
		}

		if ( is_404() ) {
			$hygiene = eosite_rflow_get_hygiene();
			if ( empty( $hygiene['log_404_hits'] ) ) {
				return;
			}
			if ( preg_match( '/\.(?:png|jpg|jpeg|gif|webp|avif|ico|css|js|map|txt|xml)$/i', $path ) ) {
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
					static function ( $a, $b ) {
						return strcmp( (string) ( $b['last_seen'] ?? '' ), (string) ( $a['last_seen'] ?? '' ) );
					}
				);
				$log = array_slice( $log, 0, 100, true );
			}
			update_option( EOSITE_RFLOW_OPT_404, $log, false );
		}
	}
}
