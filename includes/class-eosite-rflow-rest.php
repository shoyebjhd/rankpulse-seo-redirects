<?php
/**
 * Authenticated REST API & CSV Export Handlers for EOSITE RankFlow SEO.
 *
 * @package EositeRankflowSeo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Rflow_Rest {

	/**
	 * Wire REST endpoints and CSV export handlers.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_post_eosite_rflow_export_csv', array( __CLASS__, 'handle_export_csv' ) );
	}

	/**
	 * Capability check for all admin endpoints.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Register RankFlow REST routes.
	 */
	public static function register_routes() {
		$routes = array(
			'/save-meta'        => 'handle_save_meta',
			'/autofill-desc'    => 'handle_autofill_desc',
			'/import-meta'      => 'handle_import_meta',
			'/save-link-rule'   => 'handle_save_link_rule',
			'/delete-link-rule' => 'handle_delete_link_rule',
			'/save-link-cfg'    => 'handle_save_link_cfg',
			'/save-schema'      => 'handle_save_schema',
			'/save-redirect'    => 'handle_save_redirect',
			'/delete-redirect'  => 'handle_delete_redirect',
			'/clear-404'        => 'handle_clear_404',
			'/indexnow-submit'  => 'handle_indexnow_submit',
			'/indexnow-save'    => 'handle_indexnow_save',
			'/audit-sitemap'    => 'handle_audit_sitemap',
			'/save-hygiene'     => 'handle_save_hygiene',
		);

		foreach ( $routes as $route => $method ) {
			register_rest_route(
				'eosite-rflow/v1',
				$route,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'callback'            => array( __CLASS__, $method ),
				)
			);
		}
	}

	/**
	 * Save individual post SEO title & description.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_save_meta( WP_REST_Request $req ) {
		$b       = (array) $req->get_json_params();
		$post_id = absint( $b['post_id'] ?? 0 );
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Post not found.', 'eosite-rankflow-seo' ) ), 404 );
		}
		$title = sanitize_text_field( (string) ( $b['meta_title'] ?? '' ) );
		$desc  = sanitize_text_field( (string) ( $b['meta_desc'] ?? '' ) );
		$keys  = Eosite_Rflow_Audit::detect_provider_keys();

		update_post_meta( $post_id, $keys['title'], $title );
		update_post_meta( $post_id, $keys['desc'], $desc );

		return rest_ensure_response( array( 'message' => __( 'SEO metadata saved cleanly.', 'eosite-rankflow-seo' ) ) );
	}

	/**
	 * Auto-fill missing meta descriptions from post excerpts/content.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_autofill_desc() {
		$keys  = Eosite_Rflow_Audit::detect_provider_keys();
		$types = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );

		$posts = get_posts(
			array(
				'post_type'      => array_values( $types ),
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 80,
				'no_found_rows'  => true,
			)
		);

		$filled = 0;
		foreach ( $posts as $post ) {
			if ( post_password_required( $post ) ) {
				continue;
			}
			$existing = trim( (string) get_post_meta( $post->ID, $keys['desc'], true ) );
			if ( '' !== $existing ) {
				continue;
			}
			$raw_txt = '' !== trim( (string) $post->post_excerpt )
				? trim( (string) $post->post_excerpt )
				: trim( wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ) );
			$raw_txt = trim( (string) preg_replace( '/\s+/', ' ', $raw_txt ) );
			if ( '' === $raw_txt ) {
				continue;
			}
			$snippet = mb_substr( $raw_txt, 0, 152 );
			if ( mb_strlen( $raw_txt ) > 152 ) {
				$snippet = trim( (string) preg_replace( '/\s+\S*$/', '', $snippet ) ) . '...';
			}
			update_post_meta( $post->ID, $keys['desc'], sanitize_text_field( $snippet ) );
			++$filled;
		}

		return rest_ensure_response(
			array(
				'filled'  => $filled,
				'message' => sprintf(
					/* translators: %d: number of meta descriptions generated. */
					__( 'Generated %d missing meta descriptions.', 'eosite-rankflow-seo' ),
					$filled
				),
			)
		);
	}

	/**
	 * Import existing SEO titles/descriptions from other SEO meta keys.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_import_meta() {
		$count = Eosite_Rflow_Audit::import_legacy_meta();
		return rest_ensure_response(
			array(
				'imported' => $count,
				'message'  => sprintf(
					/* translators: %d: number of posts imported. */
					__( 'Imported existing SEO metadata for %d posts.', 'eosite-rankflow-seo' ),
					$count
				),
			)
		);
	}

	/**
	 * Save internal auto-link rule.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_save_link_rule( WP_REST_Request $req ) {
		$b      = (array) $req->get_json_params();
		$kw     = sanitize_text_field( (string) ( $b['keyword'] ?? '' ) );
		$target = esc_url_raw( (string) ( $b['target'] ?? '' ) );
		if ( '' === $kw || '' === $target ) {
			return new WP_REST_Response( array( 'message' => __( 'Keyword and target URL are required.', 'eosite-rankflow-seo' ) ), 400 );
		}
		$id         = 'lr_' . substr( md5( strtolower( $kw ) ), 0, 10 );
		$rules      = Eosite_Rflow_Linker::get_rules();
		$rules[ $id ] = array(
			'id'      => $id,
			'keyword' => $kw,
			'target'  => $target,
			'new_tab' => ! empty( $b['new_tab'] ) ? 1 : 0,
		);
		update_option( 'eosite_rflow_link_rules', $rules, false );
		return rest_ensure_response( array( 'message' => __( 'Internal link rule saved.', 'eosite-rankflow-seo' ) ) );
	}

	/**
	 * Delete internal link rule.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_delete_link_rule( WP_REST_Request $req ) {
		$b     = (array) $req->get_json_params();
		$id    = sanitize_key( (string) ( $b['id'] ?? '' ) );
		$rules = Eosite_Rflow_Linker::get_rules();
		unset( $rules[ $id ] );
		update_option( 'eosite_rflow_link_rules', $rules, false );
		return rest_ensure_response( array( 'message' => __( 'Link rule removed.', 'eosite-rankflow-seo' ) ) );
	}

	/**
	 * Save internal linker settings.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_save_link_cfg( WP_REST_Request $req ) {
		$b    = (array) $req->get_json_params();
		$data = array(
			'enabled'          => ! empty( $b['enabled'] ) ? 1 : 0,
			'max_per_post'     => max( 1, min( 20, absint( $b['max_per_post'] ?? 5 ) ) ),
			'max_same_keyword' => max( 1, min( 5, absint( $b['max_same_keyword'] ?? 1 ) ) ),
			'case_sensitive'   => ! empty( $b['case_sensitive'] ) ? 1 : 0,
		);
		update_option( 'eosite_rflow_link_settings', $data, false );
		return rest_ensure_response( array( 'message' => __( 'Auto-linker settings saved.', 'eosite-rankflow-seo' ) ) );
	}

	/**
	 * Save Schema.org configuration and return refreshed JSON-LD preview.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_save_schema( WP_REST_Request $req ) {
		$b    = (array) $req->get_json_params();
		$data = array(
			'enabled'            => ! empty( $b['enabled'] ) ? 1 : 0,
			'entity_type'        => in_array( $b['entity_type'] ?? '', array( 'Organization', 'Person', 'LocalBusiness' ), true ) ? $b['entity_type'] : 'Organization',
			'entity_name'        => sanitize_text_field( (string) ( $b['entity_name'] ?? get_bloginfo( 'name' ) ) ),
			'logo_url'           => esc_url_raw( (string) ( $b['logo_url'] ?? '' ) ),
			'same_as'            => sanitize_textarea_field( (string) ( $b['same_as'] ?? '' ) ),
			'article_type'       => in_array( $b['article_type'] ?? '', array( 'Article', 'TechArticle', 'BlogPosting', 'None' ), true ) ? $b['article_type'] : 'Article',
			'breadcrumbs'        => ! empty( $b['breadcrumbs'] ) ? 1 : 0,
			'search_action'      => ! empty( $b['search_action'] ) ? 1 : 0,
			'woocommerce_schema' => ! empty( $b['woocommerce_schema'] ) ? 1 : 0,
		);
		update_option( 'eosite_rflow_schema_settings', $data, false );
		return rest_ensure_response(
			array(
				'preview' => wp_json_encode( Eosite_Rflow_Schema::build_graph( true ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
				'message' => __( 'Schema.org JSON-LD graph updated.', 'eosite-rankflow-seo' ),
			)
		);
	}

	/**
	 * Save redirect or 410 rule.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_save_redirect( WP_REST_Request $req ) {
		$b      = (array) $req->get_json_params();
		$source = '/' . ltrim( sanitize_text_field( (string) ( $b['source'] ?? '' ) ), '/' );
		$target = sanitize_text_field( (string) ( $b['target'] ?? '' ) );
		$code   = in_array( (int) ( $b['code'] ?? 301 ), array( 301, 302, 410 ), true ) ? (int) $b['code'] : 301;
		if ( '/' === $source || ( 410 !== $code && '' === $target ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Source path and destination (for 301/302) are required.', 'eosite-rankflow-seo' ) ), 400 );
		}
		$id           = 'rd_' . substr( md5( strtolower( $source ) ), 0, 10 );
		$rules        = Eosite_Rflow_Redirects::get_rules();
		$rules[ $id ] = array(
			'id'     => $id,
			'source' => $source,
			'target' => $target,
			'code'   => $code,
			'hits'   => (int) ( $rules[ $id ]['hits'] ?? 0 ),
		);
		update_option( EOSITE_RFLOW_OPT_REDIRECTS, $rules, false );
		return rest_ensure_response( array( 'message' => __( 'Redirect rule saved.', 'eosite-rankflow-seo' ) ) );
	}

	/**
	 * Delete redirect rule.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_delete_redirect( WP_REST_Request $req ) {
		$b     = (array) $req->get_json_params();
		$id    = sanitize_key( (string) ( $b['id'] ?? '' ) );
		$rules = Eosite_Rflow_Redirects::get_rules();
		unset( $rules[ $id ] );
		update_option( EOSITE_RFLOW_OPT_REDIRECTS, $rules, false );
		return rest_ensure_response( array( 'message' => __( 'Redirect deleted.', 'eosite-rankflow-seo' ) ) );
	}

	/**
	 * Clear 404 monitor log.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_clear_404() {
		update_option( EOSITE_RFLOW_OPT_404, array(), false );
		return rest_ensure_response( array( 'message' => __( '404 monitor log cleared.', 'eosite-rankflow-seo' ) ) );
	}

	/**
	 * Submit manual batch of URLs to IndexNow.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_indexnow_submit( WP_REST_Request $req ) {
		$b     = (array) $req->get_json_params();
		$raw   = (string) ( $b['urls'] ?? '' );
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$urls  = array_filter( array_map( 'trim', (array) $lines ) );
		$res   = Eosite_Rflow_Indexnow::submit_urls( $urls, 'manual-batch' );
		if ( ! empty( $res['ok'] ) ) {
			return rest_ensure_response( $res );
		}
		return new WP_REST_Response( $res, 400 );
	}

	/**
	 * Save IndexNow & crawl-budget archive headers.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_indexnow_save( WP_REST_Request $req ) {
		$b   = (array) $req->get_json_params();
		$key = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) ( $b['api_key'] ?? '' ) );
		$cur = Eosite_Rflow_Indexnow::get_settings();
		$cfg = array(
			'api_key'           => '' !== $key ? $key : $cur['api_key'],
			'auto_ping_publish' => ! empty( $b['auto_ping_publish'] ) ? 1 : 0,
			'ping_types'        => sanitize_text_field( (string) ( $b['ping_types'] ?? 'post,page,product' ) ),
			'noindex_feeds'     => ! empty( $b['noindex_feeds'] ) ? 1 : 0,
			'noindex_search'    => ! empty( $b['noindex_search'] ) ? 1 : 0,
			'noindex_author'    => ! empty( $b['noindex_author'] ) ? 1 : 0,
			'noindex_date'      => ! empty( $b['noindex_date'] ) ? 1 : 0,
		);
		update_option( EOSITE_RFLOW_OPT_INDEXNOW, $cfg, false );
		return rest_ensure_response( array( 'message' => __( 'IndexNow and crawl hygiene settings saved.', 'eosite-rankflow-seo' ) ) );
	}

	/**
	 * Probe site XML sitemap dynamically without hardcoding URLs.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_audit_sitemap( WP_REST_Request $req ) {
		$b       = (array) $req->get_json_params();
		$default = Eosite_Rflow_Indexnow::get_sitemap_index_url();
		$target  = '' !== trim( (string) ( $b['sitemap_url'] ?? '' ) )
			? esc_url_raw( (string) $b['sitemap_url'] )
			: $default;

		if ( ! wp_http_validate_url( $target ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Invalid or disallowed sitemap URL.', 'eosite-rankflow-seo' ) ), 400 );
		}
		$res = wp_safe_remote_get( $target, array( 'timeout' => 8 ) );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 500 );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = (string) wp_remote_retrieve_body( $res );
		preg_match_all( '#<loc>([^<]+)</loc>#i', $body, $m );
		$locs = array_slice( $m[1] ?? array(), 0, 20 );

		return rest_ensure_response(
			array(
				'url'     => $target,
				'status'  => $code,
				'found'   => count( $m[1] ?? array() ),
				'samples' => $locs,
				'message' => sprintf(
					/* translators: 1: HTTP status, 2: total <loc> entries found. */
					__( 'Sitemap HTTP %1$d — %2$d entries detected.', 'eosite-rankflow-seo' ),
					$code,
					count( $m[1] ?? array() )
				),
			)
		);
	}

	/**
	 * Save head hygiene toggles.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_save_hygiene( WP_REST_Request $req ) {
		$b    = (array) $req->get_json_params();
		$data = array(
			'disable_comments' => ! empty( $b['disable_comments'] ) ? 1 : 0,
			'disable_xmlrpc'   => ! empty( $b['disable_xmlrpc'] ) ? 1 : 0,
			'clean_head_links' => ! empty( $b['clean_head_links'] ) ? 1 : 0,
			'disable_emojis'   => ! empty( $b['disable_emojis'] ) ? 1 : 0,
			'disable_feeds'    => ! empty( $b['disable_feeds'] ) ? 1 : 0,
			'log_404_hits'     => ! empty( $b['log_404_hits'] ) ? 1 : 0,
			'native_meta_head' => ! empty( $b['native_meta_head'] ) ? 1 : 0,
		);
		update_option( EOSITE_RFLOW_OPT_HYGIENE, $data, false );
		return rest_ensure_response( array( 'message' => __( 'Head hygiene settings saved.', 'eosite-rankflow-seo' ) ) );
	}

	/**
	 * Export CSV with formula-injection protection.
	 */
	public static function handle_export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'eosite-rankflow-seo' ), 403 );
		}
		check_admin_referer( 'eosite_rflow_csv_nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified via check_admin_referer above.
		$kind = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : 'audit';
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="eosite-rankflow-' . $kind . '.csv"' );

		$safe = static function ( $val ) {
			$str = (string) $val;
			return preg_match( '/^[=+\-@\t\r]/', $str ) ? "'" . $str : $str;
		};
		$row_to_csv = static function ( array $fields ) {
			$escaped = array();
			foreach ( $fields as $f ) {
				$escaped[] = '"' . str_replace( '"', '""', (string) $f ) . '"';
			}
			return implode( ',', $escaped );
		};

		$lines = array();
		if ( 'links' === $kind ) {
			$lines[] = $row_to_csv( array( 'ID', 'Title', 'Type', 'Inbound', 'Outbound', 'URL' ) );
			$graph   = Eosite_Rflow_Linker::analyze_link_graph();
			foreach ( $graph['rows'] as $r ) {
				$lines[] = $row_to_csv( array( $r['id'], $safe( $r['title'] ), $r['type'], $r['inbound'], $r['outbound'], $safe( $r['url'] ) ) );
			}
		} elseif ( 'redirects' === $kind ) {
			$lines[] = $row_to_csv( array( 'Source', 'Target', 'Code', 'Hits' ) );
			foreach ( Eosite_Rflow_Redirects::get_rules() as $r ) {
				$lines[] = $row_to_csv( array( $safe( $r['source'] ?? '' ), $safe( $r['target'] ?? '' ), (int) ( $r['code'] ?? 301 ), (int) ( $r['hits'] ?? 0 ) ) );
			}
		} else {
			$lines[] = $row_to_csv( array( 'ID', 'Type', 'Post Title', 'SEO Title', 'Meta Description', 'Title px', 'Desc px', 'Flags', 'URL' ) );
			$audit   = Eosite_Rflow_Audit::get_audit_rows();
			foreach ( $audit['rows'] as $r ) {
				$lines[] = $row_to_csv( array( $r['id'], $r['post_type'], $safe( $r['post_title'] ), $safe( $r['meta_title'] ), $safe( $r['meta_desc'] ), $r['title_px'], $r['desc_px'], implode( ';', $r['flags'] ), $safe( $r['permalink'] ) ) );
			}
		}
		echo implode( "\r\n", $lines ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- RFC 4180 CSV download with formula-injection neutralization.
		exit;
	}
}
