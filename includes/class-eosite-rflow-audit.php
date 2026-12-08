<?php
/**
 * RankFlow Bulk SEO Title & Meta Description Pixel Auditor + Importer.
 *
 * @package EositeRankflowSeo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Rflow_Audit {

	/**
	 * Wire lightweight frontend fallback meta hooks, REST post meta registration, and Gutenberg SEO Sidebar.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta_fields' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor_sidebar' ) );
		$cfg = eosite_rflow_get_hygiene();
		if ( ! is_admin() && ! empty( $cfg['native_meta_head'] ) ) {
			add_filter( 'pre_get_document_title', array( __CLASS__, 'filter_document_title' ), 20 );
			add_action( 'wp_head', array( __CLASS__, 'output_meta_description' ), 4 );
			add_filter( 'wp_robots', array( __CLASS__, 'filter_singular_noindex' ), 20 );
		}
	}

	/**
	 * Register native RankFlow post meta keys cleanly for the Gutenberg Block Editor REST API.
	 */
	public static function register_meta_fields() {
		if ( ! function_exists( 'register_post_meta' ) ) {
			return;
		}
		$auth = static function () {
			return current_user_can( 'edit_posts' );
		};
		foreach ( array( '_eosite_rflow_meta_title', '_eosite_rflow_meta_desc', '_eosite_rflow_focus_kw', '_eosite_rflow_noindex' ) as $meta_key ) {
			register_post_meta(
				'',
				$meta_key,
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => $auth,
				)
			);
		}
	}

	/**
	 * Enqueue the zero-build Gutenberg Block Editor SERP Sidebar panel.
	 */
	public static function enqueue_editor_sidebar() {
		wp_enqueue_script(
			'eosite-rflow-editor-sidebar',
			EOSITE_RFLOW_URL . 'assets/editor-sidebar.js',
			array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data' ),
			EOSITE_RFLOW_VERSION,
			true
		);
	}

	/**
	 * Emit noindex directive when toggled in the RankFlow Editor Sidebar.
	 *
	 * @param array<string, bool> $robots Core wp_robots map.
	 * @return array<string, bool>
	 */
	public static function filter_singular_noindex( $robots ) {
		if ( is_singular() && '1' === (string) get_post_meta( get_queried_object_id(), '_eosite_rflow_noindex', true ) ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}

	/**
	 * Detect active SEO meta field pair on the site cleanly.
	 *
	 * @return array<string, string>
	 */
	public static function detect_provider_keys() {
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return array(
				'provider' => 'SEOPress',
				'title'    => '_seopress_titles_title',
				'desc'     => '_seopress_titles_desc',
			);
		}
		if ( defined( 'WPSEO_VERSION' ) ) {
			return array(
				'provider' => 'Yoast SEO',
				'title'    => '_yoast_wpseo_title',
				'desc'     => '_yoast_wpseo_metadesc',
			);
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return array(
				'provider' => 'Rank Math',
				'title'    => 'rank_math_title',
				'desc'     => 'rank_math_description',
			);
		}
		return array(
			'provider' => 'Native WordPress',
			'title'    => '_eosite_rflow_meta_title',
			'desc'     => '_eosite_rflow_meta_desc',
		);
	}

	/**
	 * Estimate Google SERP width in pixels cleanly.
	 *
	 * @param string $text   Title or description text.
	 * @param int    $avg_px Average char width.
	 * @return int
	 */
	public static function estimate_px( $text, $avg_px = 9 ) {
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
		return (int) round( $len * $avg_px );
	}

	/**
	 * Apply custom native SEO title if using Native WordPress fallback provider.
	 *
	 * @param string $title Default title.
	 * @return string
	 */
	public static function filter_document_title( $title ) {
		if ( ! is_singular() ) {
			return $title;
		}
		$keys = self::detect_provider_keys();
		if ( 'Native WordPress' !== $keys['provider'] ) {
			return $title;
		}
		$custom = trim( (string) get_post_meta( get_queried_object_id(), '_eosite_rflow_meta_title', true ) );
		return '' !== $custom ? $custom : $title;
	}

	/**
	 * Output native meta description on singular routes if no external SEO suite manages head.
	 */
	public static function output_meta_description() {
		if ( ! is_singular() ) {
			return;
		}
		$keys = self::detect_provider_keys();
		if ( 'Native WordPress' !== $keys['provider'] ) {
			return;
		}
		$desc = trim( (string) get_post_meta( get_queried_object_id(), '_eosite_rflow_meta_desc', true ) );
		if ( '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
		}
	}

	/**
	 * Import existing meta titles and descriptions from external SEO meta keys into native RankFlow keys.
	 *
	 * @return int Number of posts imported.
	 */
	public static function import_legacy_meta() {
		$types = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );

		$posts = get_posts(
			array(
				'post_type'      => array_values( $types ),
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 250,
				'no_found_rows'  => true,
			)
		);

		$title_sources = array( '_seopress_titles_title', '_yoast_wpseo_title', 'rank_math_title', '_rankpulse_meta_title' );
		$desc_sources  = array( '_seopress_titles_desc', '_yoast_wpseo_metadesc', 'rank_math_description', '_rankpulse_meta_desc' );
		$imported      = 0;

		foreach ( $posts as $post ) {
			if ( post_password_required( $post ) ) {
				continue;
			}
			$changed = false;
			if ( '' === trim( (string) get_post_meta( $post->ID, '_eosite_rflow_meta_title', true ) ) ) {
				foreach ( $title_sources as $src_key ) {
					$val = trim( (string) get_post_meta( $post->ID, $src_key, true ) );
					if ( '' !== $val ) {
						update_post_meta( $post->ID, '_eosite_rflow_meta_title', sanitize_text_field( $val ) );
						$changed = true;
						break;
					}
				}
			}
			if ( '' === trim( (string) get_post_meta( $post->ID, '_eosite_rflow_meta_desc', true ) ) ) {
				foreach ( $desc_sources as $src_key ) {
					$val = trim( (string) get_post_meta( $post->ID, $src_key, true ) );
					if ( '' !== $val ) {
						update_post_meta( $post->ID, '_eosite_rflow_meta_desc', sanitize_text_field( $val ) );
						$changed = true;
						break;
					}
				}
			}
			if ( $changed ) {
				++$imported;
			}
		}

		return $imported;
	}

	/**
	 * Audit up to 120 published public non-passworded posts/pages for title & meta description quality.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_audit_rows() {
		$keys  = self::detect_provider_keys();
		$types = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );

		$posts = get_posts(
			array(
				'post_type'      => array_values( $types ),
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 120,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);

		$rows         = array();
		$missing_desc = 0;
		$too_long     = 0;
		$titles_seen  = array();
		$dupes        = 0;

		foreach ( $posts as $post ) {
			if ( post_password_required( $post ) ) {
				continue;
			}
			$meta_t = trim( (string) get_post_meta( $post->ID, $keys['title'], true ) );
			$meta_d = trim( (string) get_post_meta( $post->ID, $keys['desc'], true ) );
			$eff_t  = '' !== $meta_t ? $meta_t : (string) $post->post_title;
			$t_px   = self::estimate_px( $eff_t, 9 );
			$d_px   = self::estimate_px( $meta_d, 6 );

			$flags = array();
			if ( '' === $meta_d ) {
				++$missing_desc;
				$flags[] = 'missing_desc';
			}
			if ( $t_px > 580 || $d_px > 920 ) {
				++$too_long;
				$flags[] = 'truncated';
			}
			$norm_t = strtolower( $eff_t );
			if ( isset( $titles_seen[ $norm_t ] ) ) {
				++$dupes;
				$flags[] = 'duplicate_title';
			}
			$titles_seen[ $norm_t ] = true;

			$rows[] = array(
				'id'         => (int) $post->ID,
				'post_type'  => (string) $post->post_type,
				'post_title' => (string) $post->post_title,
				'meta_title' => $meta_t,
				'meta_desc'  => $meta_d,
				'title_px'   => $t_px,
				'desc_px'    => $d_px,
				'permalink'  => (string) get_permalink( $post->ID ),
				'flags'      => $flags,
			);
		}

		$total   = count( $rows );
		$healthy = 0;
		foreach ( $rows as $r ) {
			if ( empty( $r['flags'] ) ) {
				++$healthy;
			}
		}
		$score = $total > 0 ? (int) round( ( $healthy / $total ) * 100 ) : 100;

		return array(
			'provider'     => $keys['provider'],
			'total'        => $total,
			'healthy'      => $healthy,
			'missing_desc' => $missing_desc,
			'too_long'     => $too_long,
			'dupes'        => $dupes,
			'score'        => $score,
			'rows'         => $rows,
		);
	}
}
