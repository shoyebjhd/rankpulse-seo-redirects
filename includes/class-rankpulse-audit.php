<?php
/**
 * RankPulse Bulk SEO Title & Meta Description Pixel Auditor
 *
 * @package RankPulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RankPulse_Audit {

	/**
	 * Wire lightweight frontend fallback meta hooks when enabled.
	 */
	public static function init() {
		$cfg = rankpulse_get_hygiene();
		if ( ! is_admin() && ! empty( $cfg['native_meta_head'] ) ) {
			add_filter( 'pre_get_document_title', array( __CLASS__, 'filter_document_title' ), 20 );
			add_action( 'wp_head', array( __CLASS__, 'output_meta_description' ), 4 );
		}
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
			'title'    => '_rankpulse_meta_title',
			'desc'     => '_rankpulse_meta_desc',
		);
	}

	/**
	 * Estimate Google SERP title width in pixels cleanly.
	 *
	 * @param string $text Title or description text.
	 * @param int    $avg_px Average char width (approx 8.8px for titles, 6.2px for descriptions).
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
		$custom = trim( (string) get_post_meta( get_queried_object_id(), '_rankpulse_meta_title', true ) );
		return '' !== $custom ? $custom : $title;
	}

	/**
	 * Output native meta description on singular routes if no major SEO plugin manages head.
	 */
	public static function output_meta_description() {
		if ( ! is_singular() ) {
			return;
		}
		$keys = self::detect_provider_keys();
		if ( 'Native WordPress' !== $keys['provider'] ) {
			return;
		}
		$desc = trim( (string) get_post_meta( get_queried_object_id(), '_rankpulse_meta_desc', true ) );
		if ( '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
		}
	}

	/**
	 * Audit up to 120 published public posts/pages for title & meta description quality.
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
