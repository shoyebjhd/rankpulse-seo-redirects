<?php
/**
 * RankFlow Automated Internal Linking Engine & Orphan Content Scanner.
 *
 * @package EositeRankflowSeo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Rflow_Linker {

	/**
	 * Wire safe non-destructive frontend internal auto-linker.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			add_filter( 'the_content', array( __CLASS__, 'inject_internal_links' ), 22 );
		}
	}

	/**
	 * Retrieve saved auto-link rules.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_rules() {
		$raw = get_option( 'eosite_rflow_link_rules', array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Retrieve global internal linker settings.
	 *
	 * @return array<string, int>
	 */
	public static function get_settings() {
		$defaults = array(
			'enabled'          => 1,
			'max_per_post'     => 5,
			'max_same_keyword' => 1,
			'case_sensitive'   => 0,
		);
		$saved = get_option( 'eosite_rflow_link_settings', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	/**
	 * Inject configured keyword -> internal URL anchors safely into text nodes only.
	 *
	 * @param string $content Post HTML content.
	 * @return string
	 */
	public static function inject_internal_links( $content ) {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() || ! is_string( $content ) || '' === trim( $content ) ) {
			return $content;
		}
		$cfg = self::get_settings();
		if ( empty( $cfg['enabled'] ) ) {
			return $content;
		}
		$rules = self::get_rules();
		if ( empty( $rules ) ) {
			return $content;
		}

		$current_url = untrailingslashit( (string) get_permalink() );
		$max_total   = max( 1, min( 20, (int) $cfg['max_per_post'] ) );
		$max_same    = max( 1, min( 5, (int) $cfg['max_same_keyword'] ) );
		$cs          = ! empty( $cfg['case_sensitive'] );

		uasort(
			$rules,
			static function ( $a, $b ) {
				return strlen( (string) ( $b['keyword'] ?? '' ) ) <=> strlen( (string) ( $a['keyword'] ?? '' ) );
			}
		);

		$parts = preg_split(
			'/(<(?:a|h[1-6]|code|pre|script|style|figcaption|textarea|button)\b[^>]*>.*?<\/(?:a|h[1-6]|code|pre|script|style|figcaption|textarea|button)>|<[^>]+>)/is',
			$content,
			-1,
			PREG_SPLIT_DELIM_CAPTURE
		);
		if ( ! is_array( $parts ) ) {
			return $content;
		}

		$total_inserted = 0;
		$rule_hits      = array();

		foreach ( $parts as $idx => $chunk ) {
			if ( $total_inserted >= $max_total ) {
				break;
			}
			if ( '' === $chunk || '<' === $chunk[0] ) {
				continue;
			}

			foreach ( $rules as $rid => $rule ) {
				if ( $total_inserted >= $max_total ) {
					break;
				}
				$kw     = trim( (string) ( $rule['keyword'] ?? '' ) );
				$target = trim( (string) ( $rule['target'] ?? '' ) );
				if ( '' === $kw || '' === $target ) {
					continue;
				}
				$abs_target = 0 === strpos( $target, 'http' ) ? $target : home_url( '/' . ltrim( $target, '/' ) );
				if ( untrailingslashit( $abs_target ) === $current_url ) {
					continue;
				}
				$used = (int) ( $rule_hits[ $rid ] ?? 0 );
				if ( $used >= $max_same ) {
					continue;
				}

				$mod      = $cs ? 'u' : 'iu';
				$pattern  = '/(?<!\w)(' . preg_quote( $kw, '/' ) . ')(?!\w)/' . $mod;
				$rel      = ! empty( $rule['new_tab'] ) ? ' rel="noopener"' : '';
				$tgt      = ! empty( $rule['new_tab'] ) ? ' target="_blank"' : '';
				$replaced = 0;

				$chunk = (string) preg_replace_callback(
					$pattern,
					static function ( $m ) use ( $abs_target, $rel, $tgt, &$replaced, &$used, $max_same, &$total_inserted, $max_total ) {
						if ( $used >= $max_same || $total_inserted >= $max_total ) {
							return $m[0];
						}
						++$replaced;
						++$used;
						++$total_inserted;
						return '<a href="' . esc_url( $abs_target ) . '" class="eosite-rflow-autolink"' . $tgt . $rel . '>' . $m[1] . '</a>';
					},
					$chunk,
					$max_same - $used
				);

				if ( $replaced > 0 ) {
					$rule_hits[ $rid ] = $used;
					$parts[ $idx ]     = $chunk;
				}
			}
		}

		return implode( '', $parts );
	}

	/**
	 * Build internal link graph across published public non-passworded posts & pages.
	 *
	 * @return array<string, mixed>
	 */
	public static function analyze_link_graph() {
		$types = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );

		$posts = get_posts(
			array(
				'post_type'      => array_values( $types ),
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 100,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);

		$site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$inbound   = array();
		$outbound  = array();
		$by_path   = array();
		$eligible  = array();

		foreach ( $posts as $post ) {
			if ( post_password_required( $post ) ) {
				continue;
			}
			$eligible[]                     = $post;
			$path                           = '/' . trim( (string) wp_parse_url( (string) get_permalink( $post->ID ), PHP_URL_PATH ), '/' ) . '/';
			$inbound[ $post->ID ]           = 0;
			$outbound[ $post->ID ]          = 0;
			$by_path[ strtolower( $path ) ] = (int) $post->ID;
		}

		foreach ( $eligible as $post ) {
			if ( preg_match_all( '/<a\b[^>]*href=["\']([^"\']+)["\']/i', (string) $post->post_content, $m ) ) {
				foreach ( $m[1] as $href ) {
					$h_host = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
					if ( '' !== $h_host && $h_host !== $site_host ) {
						continue;
					}
					++$outbound[ $post->ID ];
					$t_path = '/' . trim( (string) wp_parse_url( $href, PHP_URL_PATH ), '/' ) . '/';
					$key    = strtolower( $t_path );
					if ( isset( $by_path[ $key ] ) && $by_path[ $key ] !== (int) $post->ID ) {
						++$inbound[ $by_path[ $key ] ];
					}
				}
			}
		}

		$rows    = array();
		$orphans = 0;
		foreach ( $eligible as $post ) {
			$in_c  = (int) ( $inbound[ $post->ID ] ?? 0 );
			$out_c = (int) ( $outbound[ $post->ID ] ?? 0 );
			if ( 0 === $in_c ) {
				++$orphans;
			}
			$rows[] = array(
				'id'       => (int) $post->ID,
				'title'    => (string) $post->post_title,
				'type'     => (string) $post->post_type,
				'url'      => (string) get_permalink( $post->ID ),
				'edit_url' => (string) get_edit_post_link( $post->ID ),
				'inbound'  => $in_c,
				'outbound' => $out_c,
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return $a['inbound'] <=> $b['inbound'];
			}
		);

		return array(
			'total_pages' => count( $rows ),
			'orphan_cnt'  => $orphans,
			'rows'        => $rows,
		);
	}
}
