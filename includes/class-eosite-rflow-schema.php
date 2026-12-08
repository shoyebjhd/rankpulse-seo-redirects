<?php
/**
 * RankFlow JSON-LD Schema.org Structured Data Graph & WooCommerce Product Schema Engine.
 *
 * @package EositeRankflowSeo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Rflow_Schema {

	/**
	 * Wire frontend JSON-LD @graph output when enabled.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			add_action( 'wp_head', array( __CLASS__, 'output_schema_graph' ), 12 );
		}
	}

	/**
	 * Retrieve saved Schema.org configuration merged with clean defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$defaults = array(
			'enabled'            => 0,
			'entity_type'        => 'Organization',
			'entity_name'        => get_bloginfo( 'name' ),
			'logo_url'           => '',
			'same_as'            => '',
			'article_type'       => 'Article',
			'breadcrumbs'        => 1,
			'search_action'      => 1,
			'woocommerce_schema' => 1,
		);
		$saved = get_option( 'eosite_rflow_schema_settings', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	/**
	 * Build WooCommerce Product JSON-LD entity for a product post ID.
	 *
	 * @param int $post_id Product post ID.
	 * @return array<string, mixed>|null
	 */
	public static function build_product_node( $post_id ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return null;
		}
		$post_url = (string) get_permalink( $post_id );
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
		$price    = (string) $product->get_price();

		$node = array(
			'@type'       => 'Product',
			'@id'         => $post_url . '#product',
			'name'        => wp_strip_all_tags( (string) $product->get_name() ),
			'url'         => $post_url,
			'description' => wp_trim_words( wp_strip_all_tags( (string) ( $product->get_short_description() ? $product->get_short_description() : $product->get_description() ) ), 40 ),
		);

		$sku = (string) $product->get_sku();
		if ( '' !== $sku ) {
			$node['sku'] = sanitize_text_field( $sku );
		}
		$thumb = get_the_post_thumbnail_url( $post_id, 'large' );
		if ( $thumb ) {
			$node['image'] = esc_url_raw( $thumb );
		}
		if ( '' !== $price ) {
			$node['offers'] = array(
				'@type'         => 'Offer',
				'price'         => $price,
				'priceCurrency' => $currency,
				'availability'  => $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
				'url'           => $post_url,
			);
		}
		$rating_cnt = (int) $product->get_review_count();
		$rating_avg = (float) $product->get_average_rating();
		if ( $rating_cnt > 0 && $rating_avg > 0 ) {
			$node['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => (string) $rating_avg,
				'reviewCount' => $rating_cnt,
			);
		}
		return $node;
	}

	/**
	 * Build Schema.org @graph payload cleanly.
	 *
	 * @param bool $preview Whether generating sample preview inside WP-Admin.
	 * @return array<string, mixed>
	 */
	public static function build_graph( $preview = false ) {
		$cfg      = self::get_settings();
		$site_url = trailingslashit( home_url( '/' ) );
		$org_id   = $site_url . '#eosite-rflow-entity';
		$web_id   = $site_url . '#eosite-rflow-website';

		$same_as = array_values(
			array_filter(
				array_map( 'esc_url_raw', preg_split( '/[\r\n,]+/', (string) $cfg['same_as'] ) )
			)
		);

		$entity = array(
			'@type' => in_array( $cfg['entity_type'], array( 'Organization', 'Person', 'LocalBusiness' ), true ) ? $cfg['entity_type'] : 'Organization',
			'@id'   => $org_id,
			'name'  => '' !== trim( (string) $cfg['entity_name'] ) ? $cfg['entity_name'] : get_bloginfo( 'name' ),
			'url'   => $site_url,
		);
		if ( '' !== trim( (string) $cfg['logo_url'] ) ) {
			$entity['logo'] = esc_url_raw( (string) $cfg['logo_url'] );
		}
		if ( ! empty( $same_as ) ) {
			$entity['sameAs'] = $same_as;
		}

		$website = array(
			'@type'     => 'WebSite',
			'@id'       => $web_id,
			'url'       => $site_url,
			'name'      => get_bloginfo( 'name' ),
			'publisher' => array( '@id' => $org_id ),
		);
		if ( ! empty( $cfg['search_action'] ) ) {
			$website['potentialAction'] = array(
				'@type'       => 'SearchAction',
				'target'      => $site_url . '?s={search_term_string}',
				'query-input' => 'required name=search_term_string',
			);
		}

		$graph = array( $entity, $website );

		if ( $preview || is_singular() ) {
			$post_id    = $preview ? 0 : get_queried_object_id();
			$post_type  = $preview ? 'post' : (string) get_post_type( $post_id );
			$post_title = $preview ? __( 'Sample Technical Guide Title', 'eosite-rankflow-seo' ) : get_the_title( $post_id );
			$post_url   = $preview ? $site_url . 'sample-guide/' : (string) get_permalink( $post_id );

			if ( ! $preview && 'product' === $post_type && ! empty( $cfg['woocommerce_schema'] ) ) {
				$prod_node = self::build_product_node( $post_id );
				if ( is_array( $prod_node ) ) {
					$graph[] = $prod_node;
				}
			} elseif ( 'None' !== $cfg['article_type'] && ( $preview || 'post' === $post_type ) ) {
				$article = array(
					'@type'            => in_array( $cfg['article_type'], array( 'Article', 'TechArticle', 'BlogPosting' ), true ) ? $cfg['article_type'] : 'Article',
					'@id'              => $post_url . '#article',
					'headline'         => wp_strip_all_tags( (string) $post_title ),
					'mainEntityOfPage' => $post_url,
					'publisher'        => array( '@id' => $org_id ),
					'datePublished'    => $preview ? gmdate( 'c' ) : get_the_date( 'c', $post_id ),
					'dateModified'     => $preview ? gmdate( 'c' ) : get_the_modified_date( 'c', $post_id ),
				);
				$thumb = $post_id > 0 ? get_the_post_thumbnail_url( $post_id, 'large' ) : '';
				if ( $thumb ) {
					$article['image'] = esc_url_raw( $thumb );
				}
				$graph[] = $article;
			}

			if ( ! empty( $cfg['breadcrumbs'] ) ) {
				$graph[] = array(
					'@type'           => 'BreadcrumbList',
					'@id'             => $post_url . '#breadcrumb',
					'itemListElement' => array(
						array(
							'@type'    => 'ListItem',
							'position' => 1,
							'name'     => __( 'Home', 'eosite-rankflow-seo' ),
							'item'     => $site_url,
						),
						array(
							'@type'    => 'ListItem',
							'position' => 2,
							'name'     => wp_strip_all_tags( (string) $post_title ),
							'item'     => $post_url,
						),
					),
				);
			}
		}

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
	}

	/**
	 * Evaluate Schema.org @graph completeness and emit a structured health score.
	 *
	 * @param array<string, mixed>|null $graph Optional pre-built graph payload.
	 * @return array<string, mixed>
	 */
	public static function validate_graph( $graph = null ) {
		$cfg = self::get_settings();
		if ( ! is_array( $graph ) ) {
			$graph = self::build_graph( true );
		}
		$nodes = isset( $graph['@graph'] ) && is_array( $graph['@graph'] ) ? $graph['@graph'] : array();

		$entity_node  = null;
		$website_node = null;
		$article_node = null;
		$crumb_node   = null;

		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$type = (string) ( $node['@type'] ?? '' );
			if ( in_array( $type, array( 'Organization', 'Person', 'LocalBusiness' ), true ) ) {
				$entity_node = $node;
			} elseif ( 'WebSite' === $type ) {
				$website_node = $node;
			} elseif ( in_array( $type, array( 'Article', 'TechArticle', 'BlogPosting' ), true ) ) {
				$article_node = $node;
			} elseif ( 'BreadcrumbList' === $type ) {
				$crumb_node = $node;
			}
		}

		$has_context = ( 'https://schema.org' === (string) ( $graph['@context'] ?? '' ) );
		$is_enabled  = ! empty( $cfg['enabled'] );
		$has_entity  = is_array( $entity_node ) && '' !== trim( (string) ( $entity_node['name'] ?? '' ) ) && '' !== trim( (string) ( $entity_node['url'] ?? '' ) );
		$has_logo    = is_array( $entity_node ) && '' !== trim( (string) ( $entity_node['logo'] ?? '' ) );
		$has_website = is_array( $website_node ) && ! empty( $website_node['potentialAction'] );
		$has_content = is_array( $article_node ) && '' !== trim( (string) ( $article_node['headline'] ?? '' ) );
		$has_crumbs  = is_array( $crumb_node ) && ! empty( $crumb_node['itemListElement'] );
		$has_same_as = is_array( $entity_node ) && ! empty( $entity_node['sameAs'] );

		$checks = array(
			array(
				'key'    => 'enabled',
				'label'  => __( 'Schema.org head output enabled', 'eosite-rankflow-seo' ),
				'ok'     => $is_enabled,
				'points' => $is_enabled ? 20 : 0,
				'max'    => 20,
				'hint'   => __( 'Enable "Output JSON-LD Graph in <head>" so crawlers can read structured data.', 'eosite-rankflow-seo' ),
			),
			array(
				'key'    => 'entity',
				'label'  => __( 'Publisher Entity (@id, name, url)', 'eosite-rankflow-seo' ),
				'ok'     => $has_context && $has_entity,
				'points' => ( $has_context && $has_entity ) ? 20 : 0,
				'max'    => 20,
				'hint'   => __( 'Provide a valid Publisher Entity Type and Entity Name.', 'eosite-rankflow-seo' ),
			),
			array(
				'key'    => 'logo',
				'label'  => __( 'Publisher Logo URL', 'eosite-rankflow-seo' ),
				'ok'     => $has_logo,
				'points' => $has_logo ? 15 : 0,
				'max'    => 15,
				'hint'   => __( 'Add a high-res Brand Logo URL for rich Organization/Article snippets.', 'eosite-rankflow-seo' ),
			),
			array(
				'key'    => 'search_action',
				'label'  => __( 'WebSite + Sitelinks SearchAction', 'eosite-rankflow-seo' ),
				'ok'     => $has_website,
				'points' => $has_website ? 15 : 0,
				'max'    => 15,
				'hint'   => __( 'Enable WebSite SearchAction to advertise site search.', 'eosite-rankflow-seo' ),
			),
			array(
				'key'    => 'article',
				'label'  => __( 'Singular Article / TechArticle Node', 'eosite-rankflow-seo' ),
				'ok'     => $has_content,
				'points' => $has_content ? 15 : 0,
				'max'    => 15,
				'hint'   => __( 'Select Article, TechArticle, or BlogPosting for singular posts.', 'eosite-rankflow-seo' ),
			),
			array(
				'key'    => 'breadcrumbs',
				'label'  => __( 'BreadcrumbList Navigation Graph', 'eosite-rankflow-seo' ),
				'ok'     => $has_crumbs,
				'points' => $has_crumbs ? 10 : 0,
				'max'    => 10,
				'hint'   => __( 'Enable BreadcrumbList schema for SERP path display.', 'eosite-rankflow-seo' ),
			),
			array(
				'key'    => 'same_as',
				'label'  => __( 'Entity sameAs Social Profiles', 'eosite-rankflow-seo' ),
				'ok'     => $has_same_as,
				'points' => $has_same_as ? 5 : 0,
				'max'    => 5,
				'hint'   => __( 'Add authoritative social/Wikidata profile URLs in sameAs.', 'eosite-rankflow-seo' ),
			),
		);

		$score = 0;
		foreach ( $checks as $chk ) {
			$score += (int) $chk['points'];
		}
		$score = min( 100, max( 0, $score ) );

		return array(
			'score'  => $score,
			'grade'  => $score >= 85 ? 'A' : ( $score >= 65 ? 'B' : 'C' ),
			'valid'  => $has_context && ! empty( $nodes ) && $has_entity && is_array( $website_node ),
			'nodes'  => count( $nodes ),
			'checks' => $checks,
		);
	}

	/**
	 * Output consolidated JSON-LD graph cleanly via wp_print_inline_script_tag.
	 */
	public static function output_schema_graph() {
		$cfg = self::get_settings();
		if ( empty( $cfg['enabled'] ) || ! function_exists( 'wp_print_inline_script_tag' ) ) {
			return;
		}
		$json = wp_json_encode( self::build_graph( false ), JSON_UNESCAPED_SLASHES );
		if ( is_string( $json ) && '' !== $json ) {
			wp_print_inline_script_tag(
				$json,
				array(
					'type' => 'application/ld+json',
					'id'   => 'eosite-rflow-jsonld-graph',
				)
			);
		}
	}
}
