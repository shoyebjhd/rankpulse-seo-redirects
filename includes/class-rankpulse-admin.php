<?php
/**
 * RankPulse Admin Studio & AJAX Handlers (SERP Audit, Internal Linking, Schema & Redirects)
 *
 * @package RankPulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RankPulse_Admin {

	/**
	 * Register Admin menu, assets, and AJAX endpoints.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_rankpulse_save_meta', array( __CLASS__, 'ajax_save_meta' ) );
		add_action( 'wp_ajax_rankpulse_autofill_desc', array( __CLASS__, 'ajax_autofill_desc' ) );
		add_action( 'wp_ajax_rankpulse_save_link_rule', array( __CLASS__, 'ajax_save_link_rule' ) );
		add_action( 'wp_ajax_rankpulse_delete_link_rule', array( __CLASS__, 'ajax_delete_link_rule' ) );
		add_action( 'wp_ajax_rankpulse_save_link_cfg', array( __CLASS__, 'ajax_save_link_cfg' ) );
		add_action( 'wp_ajax_rankpulse_save_schema', array( __CLASS__, 'ajax_save_schema' ) );
		add_action( 'wp_ajax_rankpulse_save_redirect', array( __CLASS__, 'ajax_save_redirect' ) );
		add_action( 'wp_ajax_rankpulse_delete_redirect', array( __CLASS__, 'ajax_delete_redirect' ) );
		add_action( 'wp_ajax_rankpulse_clear_404', array( __CLASS__, 'ajax_clear_404' ) );
		add_action( 'wp_ajax_rankpulse_save_hygiene', array( __CLASS__, 'ajax_save_hygiene' ) );
	}

	/**
	 * Register top-level RankPulse screen.
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'RankPulse SEO', 'rankpulse' ),
			__( 'RankPulse', 'rankpulse' ),
			'manage_options',
			'rankpulse',
			array( __CLASS__, 'render_page' ),
			'dashicons-chart-line',
			67
		);
	}

	/**
	 * Enqueue Studio CSS & JS cleanly on RankPulse screen only.
	 *
	 * @param string $hook Current admin hook suffix.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'toplevel_page_rankpulse' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'rankpulse-admin', RANKPULSE_URL . 'assets/admin.css', array(), RANKPULSE_VERSION );
		wp_enqueue_script( 'rankpulse-admin', RANKPULSE_URL . 'assets/admin.js', array(), RANKPULSE_VERSION, true );
		wp_localize_script(
			'rankpulse-admin',
			'RankPulseAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'rankpulse_nonce' ),
			)
		);
	}

	/**
	 * AJAX: Update a post's SEO title & description directly without changing its permalink slug.
	 */
	public static function ajax_save_meta() {
		check_ajax_referer( 'rankpulse_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rankpulse' ) ), 403 );
		}
		$post_id = absint( wp_unslash( $_POST['post_id'] ?? 0 ) );
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Post not found.', 'rankpulse' ) ), 404 );
		}
		$title = sanitize_text_field( (string) wp_unslash( $_POST['meta_title'] ?? '' ) );
		$desc  = sanitize_text_field( (string) wp_unslash( $_POST['meta_desc'] ?? '' ) );

		$keys = RankPulse_Audit::detect_provider_keys();
		update_post_meta( $post_id, $keys['title'], $title );
		update_post_meta( $post_id, $keys['desc'], $desc );

		wp_send_json_success( array( 'message' => __( 'SEO meta updated without changing URL slug.', 'rankpulse' ) ) );
	}

	/**
	 * AJAX: Auto-populate missing meta descriptions from clean post excerpts (up to 40 posts per batch).
	 */
	public static function ajax_autofill_desc() {
		check_ajax_referer( 'rankpulse_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rankpulse' ) ), 403 );
		}
		$keys  = RankPulse_Audit::detect_provider_keys();
		$types = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );

		$posts = get_posts(
			array(
				'post_type'      => array_values( $types ),
				'post_status'    => 'publish',
				'posts_per_page' => 80,
				'no_found_rows'  => true,
			)
		);

		$filled = 0;
		foreach ( $posts as $post ) {
			$existing = trim( (string) get_post_meta( $post->ID, $keys['desc'], true ) );
			if ( '' !== $existing ) {
				continue;
			}
			$raw_txt = trim( (string) ( '' !== trim( (string) $post->post_excerpt ) ? $post->post_excerpt : wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ) ) );
			$raw_txt = (string) preg_replace( '/\s+/', ' ', $raw_txt );
			if ( '' === $raw_txt ) {
				continue;
			}
			$snippet = wp_trim_words( $raw_txt, 22, '...' );
			if ( function_exists( 'mb_substr' ) && mb_strlen( $snippet ) > 155 ) {
				$snippet = mb_substr( $snippet, 0, 152 ) . '...';
			}
			update_post_meta( $post->ID, $keys['desc'], sanitize_text_field( $snippet ) );
			++$filled;
			if ( $filled >= 40 ) {
				break;
			}
		}

		wp_send_json_success(
			array(
				'filled'  => $filled,
				'message' => sprintf(
					/* translators: %d: number of posts whose missing SEO meta description was populated. */
					__( 'Auto-filled %d missing meta description(s) cleanly.', 'rankpulse' ),
					$filled
				),
			)
		);
	}

	/**
	 * AJAX: Save internal keyword auto-link rule cleanly.
	 */
	public static function ajax_save_link_rule() {
		check_ajax_referer( 'rankpulse_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rankpulse' ) ), 403 );
		}
		$raw     = wp_unslash( $_POST );
		$kw      = trim( sanitize_text_field( (string) ( $raw['keyword'] ?? '' ) ) );
		$target  = trim( sanitize_text_field( (string) ( $raw['target'] ?? '' ) ) );
		$new_tab = ! empty( $raw['new_tab'] ) ? 1 : 0;

		if ( '' === $kw || '' === $target ) {
			wp_send_json_error( array( 'message' => __( 'Keyword and Target URL are required.', 'rankpulse' ) ), 400 );
		}

		$rules         = RankPulse_Linker::get_rules();
		$rid           = 'lr_' . substr( md5( strtolower( $kw ) ), 0, 10 );
		$rules[ $rid ] = array(
			'id'      => $rid,
			'keyword' => $kw,
			'target'  => $target,
			'new_tab' => $new_tab,
		);
		update_option( 'rankpulse_link_rules', $rules, false );
		wp_send_json_success( array( 'message' => __( 'Internal auto-link rule saved.', 'rankpulse' ) ) );
	}

	/**
	 * AJAX: Delete internal auto-link rule.
	 */
	public static function ajax_delete_link_rule() {
		check_ajax_referer( 'rankpulse_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rankpulse' ) ), 403 );
		}
		$rid   = sanitize_key( (string) wp_unslash( $_POST['id'] ?? '' ) );
		$rules = RankPulse_Linker::get_rules();
		unset( $rules[ $rid ] );
		update_option( 'rankpulse_link_rules', $rules, false );
		wp_send_json_success( array( 'message' => __( 'Internal link rule removed.', 'rankpulse' ) ) );
	}

	/**
	 * AJAX: Save global internal linker caps.
	 */
	public static function ajax_save_link_cfg() {
		check_ajax_referer( 'rankpulse_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rankpulse' ) ), 403 );
		}
		$raw   = wp_unslash( $_POST );
		$clean = array(
			'enabled'          => ! empty( $raw['enabled'] ) ? 1 : 0,
			'max_per_post'     => max( 1, min( 20, absint( $raw['max_per_post'] ?? 5 ) ) ),
			'max_same_keyword' => max( 1, min( 5, absint( $raw['max_same_keyword'] ?? 1 ) ) ),
			'case_sensitive'   => ! empty( $raw['case_sensitive'] ) ? 1 : 0,
		);
		update_option( 'rankpulse_link_settings', $clean, false );
		wp_send_json_success( array( 'message' => __( 'Internal linker settings saved.', 'rankpulse' ) ) );
	}

	/**
	 * AJAX: Save JSON-LD Schema Graph configuration.
	 */
	public static function ajax_save_schema() {
		check_ajax_referer( 'rankpulse_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rankpulse' ) ), 403 );
		}
		$raw          = wp_unslash( $_POST );
		$entity_type  = in_array( $raw['entity_type'] ?? '', array( 'Organization', 'Person', 'LocalBusiness' ), true ) ? $raw['entity_type'] : 'Organization';
		$article_type = in_array( $raw['article_type'] ?? '', array( 'Article', 'TechArticle', 'BlogPosting', 'None' ), true ) ? $raw['article_type'] : 'Article';

		$clean = array(
			'enabled'       => ! empty( $raw['enabled'] ) ? 1 : 0,
			'entity_type'   => $entity_type,
			'entity_name'   => sanitize_text_field( (string) ( $raw['entity_name'] ?? '' ) ),
			'logo_url'      => esc_url_raw( (string) ( $raw['logo_url'] ?? '' ) ),
			'same_as'       => sanitize_textarea_field( (string) ( $raw['same_as'] ?? '' ) ),
			'article_type'  => $article_type,
			'breadcrumbs'   => ! empty( $raw['breadcrumbs'] ) ? 1 : 0,
			'search_action' => ! empty( $raw['search_action'] ) ? 1 : 0,
		);
		update_option( 'rankpulse_schema_settings', $clean, false );
		wp_send_json_success(
			array(
				'message' => __( 'JSON-LD Schema settings saved.', 'rankpulse' ),
				'preview' => wp_json_encode( RankPulse_Schema::build_graph( true ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
			)
		);
	}

	/**
	 * AJAX: Save 301/302/410 redirect rule cleanly.
	 */
	public static function ajax_save_redirect() {
		check_ajax_referer( 'rankpulse_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rankpulse' ) ), 403 );
		}
		$raw  = wp_unslash( $_POST );
		$src  = '/' . ltrim( sanitize_text_field( (string) ( $raw['source'] ?? '' ) ), '/' );
		$dest = sanitize_text_field( (string) ( $raw['target'] ?? '' ) );
		$code = in_array( (int) ( $raw['code'] ?? 301 ), array( 301, 302, 410 ), true ) ? (int) $raw['code'] : 301;

		if ( '/' === $src || ( '' === $dest && 410 !== $code ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter valid source and target paths.', 'rankpulse' ) ), 400 );
		}

		$rules         = RankPulse_Redirects::get_rules();
		$rid           = 'r_' . substr( md5( strtolower( $src ) ), 0, 10 );
		$rules[ $rid ] = array(
			'id'     => $rid,
			'source' => $src,
			'target' => $dest,
			'code'   => $code,
			'hits'   => isset( $rules[ $rid ]['hits'] ) ? (int) $rules[ $rid ]['hits'] : 0,
		);
		update_option( RANKPULSE_OPT_REDIRECTS, $rules, false );
		wp_send_json_success( array( 'message' => __( 'Redirect rule saved.', 'rankpulse' ) ) );
	}

	/**
	 * AJAX: Delete a redirect rule.
	 */
	public static function ajax_delete_redirect() {
		check_ajax_referer( 'rankpulse_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rankpulse' ) ), 403 );
		}
		$rid   = sanitize_key( (string) wp_unslash( $_POST['id'] ?? '' ) );
		$rules = RankPulse_Redirects::get_rules();
		unset( $rules[ $rid ] );
		update_option( RANKPULSE_OPT_REDIRECTS, $rules, false );
		wp_send_json_success( array( 'message' => __( 'Redirect deleted.', 'rankpulse' ) ) );
	}

	/**
	 * AJAX: Clear logged 404 entries.
	 */
	public static function ajax_clear_404() {
		check_ajax_referer( 'rankpulse_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rankpulse' ) ), 403 );
		}
		update_option( RANKPULSE_OPT_404, array(), false );
		wp_send_json_success( array( 'message' => __( '404 log cleared.', 'rankpulse' ) ) );
	}

	/**
	 * AJAX: Save comment & bloat hygiene toggles cleanly.
	 */
	public static function ajax_save_hygiene() {
		check_ajax_referer( 'rankpulse_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rankpulse' ) ), 403 );
		}
		$raw   = wp_unslash( $_POST );
		$clean = array(
			'disable_comments' => ! empty( $raw['disable_comments'] ) ? 1 : 0,
			'disable_xmlrpc'   => ! empty( $raw['disable_xmlrpc'] ) ? 1 : 0,
			'clean_head_links' => ! empty( $raw['clean_head_links'] ) ? 1 : 0,
			'disable_emojis'   => ! empty( $raw['disable_emojis'] ) ? 1 : 0,
			'disable_feeds'    => ! empty( $raw['disable_feeds'] ) ? 1 : 0,
			'log_404_hits'     => ! empty( $raw['log_404_hits'] ) ? 1 : 0,
			'native_meta_head' => ! empty( $raw['native_meta_head'] ) ? 1 : 0,
		);
		update_option( RANKPULSE_OPT_HYGIENE, $clean, false );
		wp_send_json_success( array( 'message' => __( 'Hygiene & SEO flags saved.', 'rankpulse' ) ) );
	}

	/**
	 * Render RankPulse 5-Tab Technical SEO Studio.
	 */
	public static function render_page() {
		$audit      = RankPulse_Audit::get_audit_rows();
		$link_graph = RankPulse_Linker::analyze_link_graph();
		$link_rules = RankPulse_Linker::get_rules();
		$link_cfg   = RankPulse_Linker::get_settings();
		$schema_cfg = RankPulse_Schema::get_settings();
		$schema_pre = wp_json_encode( RankPulse_Schema::build_graph( true ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		$rules      = RankPulse_Redirects::get_rules();
		$log_404    = RankPulse_Redirects::get_404_log();
		$hygiene    = rankpulse_get_hygiene();
		$score      = (int) $audit['score'];
		$dash_off   = 175.9 - ( 175.9 * min( 100, max( 0, $score ) ) / 100 );
		$tone       = $score >= 85 ? 'rp-tone-good' : ( $score >= 60 ? 'rp-tone-warn' : 'rp-tone-crit' );
		?>
		<div class="wrap rp-studio">
			<div class="rp-hero">
				<div>
					<div class="rp-kicker">
						<span class="rp-dot"></span>
						<span><?php esc_html_e( 'TECHNICAL SEO, INTERNAL LINKING, SCHEMA & REDIRECT STUDIO', 'rankpulse' ); ?></span>
						<span class="rp-ver"><?php echo esc_html( 'v' . RANKPULSE_VERSION ); ?></span>
					</div>
					<h1><?php esc_html_e( 'RankPulse SEO Suite', 'rankpulse' ); ?></h1>
					<p>
						<?php
						/* translators: %s: detected SEO provider name (SEOPress, Yoast SEO, Rank Math, or Native WordPress). */
						echo esc_html( sprintf( __( 'Inline SERP pixel auditor (%s detected), automated internal linking & orphan detector, Schema.org JSON-LD graph, wildcard 301s & bloat cleaner.', 'rankpulse' ), $audit['provider'] ) );
						?>
					</p>
				</div>
				<div class="rp-hero-actions">
					<button type="button" class="rp-btn rp-btn-ghost" id="rp-autofill-btn"><?php esc_html_e( 'Auto-Fill Missing Meta', 'rankpulse' ); ?></button>
					<button type="button" class="rp-btn rp-btn-primary" id="rp-export-csv-btn"><?php esc_html_e( 'Export Audit CSV', 'rankpulse' ); ?></button>
				</div>
			</div>

			<div class="rp-kpi-grid">
				<div class="rp-card rp-gauge-card <?php echo esc_attr( $tone ); ?>">
					<svg class="rp-ring" viewBox="0 0 68 68" aria-hidden="true">
						<circle class="rp-ring-bg" cx="34" cy="34" r="28"></circle>
						<circle class="rp-ring-fg" cx="34" cy="34" r="28" stroke-dasharray="175.9" stroke-dashoffset="<?php echo esc_attr( number_format( $dash_off, 1 ) ); ?>"></circle>
					</svg>
					<div>
						<div class="rp-kpi-lbl"><?php esc_html_e( 'SERP Meta Health', 'rankpulse' ); ?></div>
						<div class="rp-kpi-val"><?php echo esc_html( (string) $score ); ?><span>%</span></div>
						<div class="rp-kpi-sub"><?php echo esc_html( $audit['healthy'] . ' / ' . $audit['total'] . ' ' . __( 'URLs clean', 'rankpulse' ) ); ?></div>
					</div>
				</div>
				<div class="rp-card">
					<div class="rp-kpi-lbl"><?php esc_html_e( 'Orphan Pages (0 In-Links)', 'rankpulse' ); ?></div>
					<div class="rp-kpi-val"><?php echo esc_html( (string) (int) $link_graph['orphan_cnt'] ); ?> <span>/ <?php echo esc_html( (string) (int) $link_graph['total_pages'] ); ?></span></div>
					<div class="rp-kpi-sub"><?php echo esc_html( count( $link_rules ) . ' ' . __( 'auto-link rules active', 'rankpulse' ) ); ?></div>
				</div>
				<div class="rp-card">
					<div class="rp-kpi-lbl"><?php esc_html_e( 'Schema.org Graph', 'rankpulse' ); ?></div>
					<div class="rp-kpi-val"><?php echo ! empty( $schema_cfg['enabled'] ) ? esc_html__( 'LIVE', 'rankpulse' ) : esc_html__( 'OFF', 'rankpulse' ); ?></div>
					<div class="rp-kpi-sub"><?php echo esc_html( $schema_cfg['entity_type'] . ' + ' . $schema_cfg['article_type'] ); ?></div>
				</div>
				<div class="rp-card">
					<div class="rp-kpi-lbl"><?php esc_html_e( 'Redirects & 404 Log', 'rankpulse' ); ?></div>
					<div class="rp-kpi-val"><?php echo esc_html( (string) count( $rules ) ); ?> <span>/ <?php echo esc_html( (string) count( $log_404 ) ); ?> 404s</span></div>
					<div class="rp-kpi-sub"><?php esc_html_e( 'Pre-query wildcard 301 router', 'rankpulse' ); ?></div>
				</div>
			</div>

			<div class="rp-tabs">
				<button type="button" class="rp-tab is-active" data-tab="audit"><?php esc_html_e( 'Bulk SERP Meta Auditor', 'rankpulse' ); ?></button>
				<button type="button" class="rp-tab" data-tab="linking"><?php esc_html_e( 'Internal Linking & Orphans', 'rankpulse' ); ?></button>
				<button type="button" class="rp-tab" data-tab="schema"><?php esc_html_e( 'JSON-LD Schema Builder', 'rankpulse' ); ?></button>
				<button type="button" class="rp-tab" data-tab="redirects"><?php esc_html_e( '301 Redirects & 404 Monitor', 'rankpulse' ); ?></button>
				<button type="button" class="rp-tab" data-tab="hygiene"><?php esc_html_e( 'Disable Comments & Hygiene', 'rankpulse' ); ?></button>
			</div>

			<section class="rp-pane is-active" data-pane="audit">
				<div class="rp-panel">
					<div class="rp-panel-head">
						<h2><?php esc_html_e( 'Inline SERP Title & Meta Description Editor', 'rankpulse' ); ?></h2>
						<div class="rp-filters">
							<button type="button" class="rp-filter is-active" data-filter="all"><?php esc_html_e( 'All URLs', 'rankpulse' ); ?></button>
							<button type="button" class="rp-filter" data-filter="issues"><?php esc_html_e( 'Needs Attention', 'rankpulse' ); ?></button>
							<button type="button" class="rp-filter" data-filter="missing_desc"><?php esc_html_e( 'Missing Description', 'rankpulse' ); ?></button>
						</div>
					</div>
					<div class="rp-table-wrap">
						<table class="rp-table" id="rp-audit-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Page / Type', 'rankpulse' ); ?></th>
									<th><?php esc_html_e( 'SEO Title (<= 580px)', 'rankpulse' ); ?></th>
									<th><?php esc_html_e( 'Meta Description (<= 920px)', 'rankpulse' ); ?></th>
									<th><?php esc_html_e( 'Save', 'rankpulse' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $audit['rows'] as $row ) : ?>
									<?php $flags_str = implode( ' ', (array) $row['flags'] ); ?>
									<tr class="rp-audit-row" data-post="<?php echo esc_attr( (string) $row['id'] ); ?>" data-flags="<?php echo esc_attr( $flags_str ); ?>" data-title="<?php echo esc_attr( $row['post_title'] ); ?>">
										<td>
											<strong><?php echo esc_html( $row['post_title'] ); ?></strong>
											<div class="rp-kpi-sub"><?php echo esc_html( strtoupper( $row['post_type'] ) ); ?> · <a href="<?php echo esc_url( $row['permalink'] ); ?>" target="_blank"><?php esc_html_e( 'View', 'rankpulse' ); ?></a></div>
										</td>
										<td>
											<input type="text" class="rp-input rp-meta-title" aria-label="<?php esc_attr_e( 'SEO Title', 'rankpulse' ); ?>" value="<?php echo esc_attr( $row['meta_title'] ); ?>" placeholder="<?php echo esc_attr( $row['post_title'] ); ?>">
											<div class="rp-px-meter"><span><?php echo esc_html( $row['title_px'] . 'px / 580px' ); ?></span></div>
										</td>
										<td>
											<textarea rows="2" class="rp-input rp-meta-desc" aria-label="<?php esc_attr_e( 'Meta Description', 'rankpulse' ); ?>" placeholder="<?php esc_attr_e( 'Write a compelling 130–155 char SERP summary...', 'rankpulse' ); ?>"><?php echo esc_textarea( $row['meta_desc'] ); ?></textarea>
											<div class="rp-px-meter"><span><?php echo esc_html( $row['desc_px'] . 'px / 920px' ); ?></span></div>
										</td>
										<td>
											<button type="button" class="rp-btn-sm rp-save-meta-btn"><?php esc_html_e( 'Save Meta', 'rankpulse' ); ?></button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			</section>

			<section class="rp-pane" data-pane="linking">
				<div class="rp-two-col">
					<div class="rp-panel">
						<div class="rp-panel-head">
							<h2><?php esc_html_e( 'Keyword -> Internal Link Automation Rules', 'rankpulse' ); ?></h2>
						</div>
						<form id="rp-link-rule-form" class="rp-form-grid">
							<label>
								<span><?php esc_html_e( 'Exact Anchor Keyword / Phrase*', 'rankpulse' ); ?></span>
								<input type="text" name="keyword" id="rp-kw-input" required placeholder="WordPress speed optimization">
							</label>
							<label>
								<span><?php esc_html_e( 'Target Internal URL or Path*', 'rankpulse' ); ?></span>
								<input type="text" name="target" id="rp-kw-target" required placeholder="/woocommerce-speed-optimization/">
							</label>
							<label class="rp-inline-check">
								<input type="checkbox" name="new_tab" value="1">
								<span><?php esc_html_e( 'Open link in new tab (target="_blank")', 'rankpulse' ); ?></span>
							</label>
							<div>
								<button type="submit" class="rp-btn rp-btn-primary"><?php esc_html_e( 'Add Auto-Link Rule', 'rankpulse' ); ?></button>
							</div>
						</form>

						<form id="rp-link-cfg-form" class="rp-form-grid" style="margin-top:16px;padding-top:14px;border-top:1px solid #e2e8f0;">
							<label class="rp-inline-check">
								<input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $link_cfg['enabled'] ) ); ?>>
								<span><?php esc_html_e( 'Enable Safe Content Auto-Linking (skips headings & existing anchors)', 'rankpulse' ); ?></span>
							</label>
							<label>
								<span><?php esc_html_e( 'Max Auto-Links Per Post', 'rankpulse' ); ?></span>
								<input type="number" name="max_per_post" min="1" max="20" value="<?php echo esc_attr( (string) (int) $link_cfg['max_per_post'] ); ?>">
							</label>
							<label>
								<span><?php esc_html_e( 'Max Repeats Per Keyword', 'rankpulse' ); ?></span>
								<input type="number" name="max_same_keyword" min="1" max="5" value="<?php echo esc_attr( (string) (int) $link_cfg['max_same_keyword'] ); ?>">
							</label>
							<div><button type="submit" class="rp-btn-sm"><?php esc_html_e( 'Save Link Caps', 'rankpulse' ); ?></button></div>
						</form>

						<h3 style="margin-top:16px;"><?php esc_html_e( 'Active Keyword Rules', 'rankpulse' ); ?></h3>
						<?php if ( empty( $link_rules ) ) : ?>
							<p class="rp-kpi-sub"><?php esc_html_e( 'No auto-link rules configured yet. Click "Prefill Link" on any Orphan row on the right!', 'rankpulse' ); ?></p>
						<?php else : ?>
							<div class="rp-table-wrap">
								<table class="rp-table">
									<thead><tr><th><?php esc_html_e( 'Keyword', 'rankpulse' ); ?></th><th><?php esc_html_e( 'Target URL', 'rankpulse' ); ?></th><th></th></tr></thead>
									<tbody>
										<?php foreach ( $link_rules as $rid => $lr ) : ?>
											<tr>
												<td><strong><?php echo esc_html( (string) $lr['keyword'] ); ?></strong></td>
												<td><code><?php echo esc_html( (string) $lr['target'] ); ?></code></td>
												<td><button type="button" class="rp-btn-sm rp-btn-danger rp-del-lr-btn" data-id="<?php echo esc_attr( $rid ); ?>"><?php esc_html_e( 'Remove', 'rankpulse' ); ?></button></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
					</div>

					<div class="rp-panel">
						<div class="rp-panel-head">
							<h2><?php esc_html_e( 'Site Link Graph & Orphan Pages Detector', 'rankpulse' ); ?></h2>
							<div class="rp-filters">
								<span class="rp-kpi-sub"><?php esc_html_e( 'Sorted ascending by Inbound Links', 'rankpulse' ); ?></span>
								<button type="button" class="rp-btn-sm" id="rp-export-graph-btn"><?php esc_html_e( 'Export Graph CSV', 'rankpulse' ); ?></button>
							</div>
						</div>
						<div class="rp-table-wrap">
							<table class="rp-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Post / Page', 'rankpulse' ); ?></th>
										<th><?php esc_html_e( 'In', 'rankpulse' ); ?></th>
										<th><?php esc_html_e( 'Out', 'rankpulse' ); ?></th>
										<th><?php esc_html_e( 'Action', 'rankpulse' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( array_slice( (array) $link_graph['rows'], 0, 50 ) as $lg ) : ?>
										<tr>
											<td>
												<strong><?php echo esc_html( $lg['title'] ); ?></strong>
												<div class="rp-kpi-sub"><?php echo esc_html( strtoupper( $lg['type'] ) ); ?></div>
											</td>
											<td><span class="rp-pill <?php echo 0 === (int) $lg['inbound'] ? 'rp-pill-warn' : 'rp-pill-good'; ?>"><?php echo esc_html( (string) (int) $lg['inbound'] ); ?></span></td>
											<td><?php echo esc_html( (string) (int) $lg['outbound'] ); ?></td>
											<td>
												<button type="button" class="rp-btn-sm rp-prefill-link-btn" data-kw="<?php echo esc_attr( $lg['title'] ); ?>" data-url="<?php echo esc_attr( (string) wp_make_link_relative( $lg['url'] ) ); ?>"><?php esc_html_e( 'Prefill Link', 'rankpulse' ); ?></button>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>
				</div>
			</section>

			<section class="rp-pane" data-pane="schema">
				<div class="rp-two-col">
					<form id="rp-schema-form" class="rp-panel">
						<div class="rp-panel-head">
							<h2><?php esc_html_e( 'Schema.org JSON-LD @graph Configuration', 'rankpulse' ); ?></h2>
						</div>
						<div class="rp-toggle-grid">
							<label class="rp-toggle-card">
								<input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $schema_cfg['enabled'] ) ); ?>>
								<div>
									<strong><?php esc_html_e( 'Enable RankPulse JSON-LD Graph', 'rankpulse' ); ?></strong>
									<span><?php esc_html_e( 'Outputs unified @graph schema in wp_head (keep off if another SEO plugin already prints schema).', 'rankpulse' ); ?></span>
								</div>
							</label>
							<label class="rp-toggle-card">
								<input type="checkbox" name="breadcrumbs" value="1" <?php checked( ! empty( $schema_cfg['breadcrumbs'] ) ); ?>>
								<div>
									<strong><?php esc_html_e( 'Include BreadcrumbList Schema', 'rankpulse' ); ?></strong>
									<span><?php esc_html_e( 'Generates 2-step hierarchical breadcrumb JSON-LD on singular pages.', 'rankpulse' ); ?></span>
								</div>
							</label>
							<label class="rp-toggle-card">
								<input type="checkbox" name="search_action" value="1" <?php checked( ! empty( $schema_cfg['search_action'] ) ); ?>>
								<div>
									<strong><?php esc_html_e( 'Include Sitelinks SearchAction', 'rankpulse' ); ?></strong>
									<span><?php esc_html_e( 'Adds WebSite potentialAction search target cleanly.', 'rankpulse' ); ?></span>
								</div>
							</label>
						</div>
						<div class="rp-form-grid">
							<label>
								<span><?php esc_html_e( 'Primary Entity Type', 'rankpulse' ); ?></span>
								<select name="entity_type">
									<option value="Organization" <?php selected( $schema_cfg['entity_type'], 'Organization' ); ?>>Organization</option>
									<option value="Person" <?php selected( $schema_cfg['entity_type'], 'Person' ); ?>>Person / Creator</option>
									<option value="LocalBusiness" <?php selected( $schema_cfg['entity_type'], 'LocalBusiness' ); ?>>LocalBusiness</option>
								</select>
							</label>
							<label>
								<span><?php esc_html_e( 'Default Singular Post Schema', 'rankpulse' ); ?></span>
								<select name="article_type">
									<option value="Article" <?php selected( $schema_cfg['article_type'], 'Article' ); ?>>Article</option>
									<option value="TechArticle" <?php selected( $schema_cfg['article_type'], 'TechArticle' ); ?>>TechArticle</option>
									<option value="BlogPosting" <?php selected( $schema_cfg['article_type'], 'BlogPosting' ); ?>>BlogPosting</option>
									<option value="None" <?php selected( $schema_cfg['article_type'], 'None' ); ?>>None</option>
								</select>
							</label>
							<label>
								<span><?php esc_html_e( 'Brand / Author Name', 'rankpulse' ); ?></span>
								<input type="text" name="entity_name" value="<?php echo esc_attr( (string) $schema_cfg['entity_name'] ); ?>">
							</label>
							<label>
								<span><?php esc_html_e( 'Publisher Logo URL', 'rankpulse' ); ?></span>
								<input type="url" name="logo_url" value="<?php echo esc_attr( (string) $schema_cfg['logo_url'] ); ?>" placeholder="https://example.com/logo.png">
							</label>
							<label>
								<span><?php esc_html_e( 'Social Profiles sameAs (1 URL per line)', 'rankpulse' ); ?></span>
								<textarea name="same_as" rows="3" placeholder="https://github.com/...&#10;https://www.linkedin.com/in/..."><?php echo esc_textarea( (string) $schema_cfg['same_as'] ); ?></textarea>
							</label>
						</div>
						<button type="submit" class="rp-btn rp-btn-primary"><?php esc_html_e( 'Save Schema Graph Settings', 'rankpulse' ); ?></button>
					</form>

					<div class="rp-panel">
						<div class="rp-panel-head">
							<h2><?php esc_html_e( 'Live JSON-LD Output Preview', 'rankpulse' ); ?></h2>
							<a class="rp-btn-sm" href="https://search.google.com/test/rich-results" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Rich Results Test', 'rankpulse' ); ?></a>
						</div>
						<pre class="rp-code-pre" id="rp-schema-preview"><?php echo esc_html( (string) $schema_pre ); ?></pre>
					</div>
				</div>
			</section>

			<section class="rp-pane" data-pane="redirects">
				<div class="rp-two-col">
					<form id="rp-redirect-form" class="rp-panel">
						<div class="rp-panel-head">
							<h2><?php esc_html_e( 'Add 301 / 302 / 410 Redirect', 'rankpulse' ); ?></h2>
						</div>
						<div class="rp-form-grid">
							<label>
								<span><?php esc_html_e( 'Source Path (supports * wildcard)*', 'rankpulse' ); ?></span>
								<input type="text" name="source" id="rp-red-src" required placeholder="/old-slug/ or /blog/*">
							</label>
							<label>
								<span><?php esc_html_e( 'Target Path or URL (supports $1)*', 'rankpulse' ); ?></span>
								<input type="text" name="target" id="rp-red-dest" placeholder="/new-slug/ or /articles/$1">
							</label>
							<label>
								<span><?php esc_html_e( 'HTTP Status Code', 'rankpulse' ); ?></span>
								<select name="code">
									<option value="301"><?php esc_html_e( '301 Permanent Redirect', 'rankpulse' ); ?></option>
									<option value="302"><?php esc_html_e( '302 Temporary Redirect', 'rankpulse' ); ?></option>
									<option value="410"><?php esc_html_e( '410 Content Gone', 'rankpulse' ); ?></option>
								</select>
							</label>
						</div>
						<button type="submit" class="rp-btn rp-btn-primary"><?php esc_html_e( 'Save Redirect Rule', 'rankpulse' ); ?></button>
						<div class="rp-panel-head" style="margin-top:20px;">
							<h3 style="margin:0;"><?php esc_html_e( 'Active Redirect Rules', 'rankpulse' ); ?></h3>
							<button type="button" class="rp-btn-sm" id="rp-export-redirects-btn"><?php esc_html_e( 'Export 301 CSV', 'rankpulse' ); ?></button>
						</div>
						<?php if ( empty( $rules ) ) : ?>
							<p class="rp-kpi-sub"><?php esc_html_e( 'No redirect rules saved yet.', 'rankpulse' ); ?></p>
						<?php else : ?>
							<div class="rp-table-wrap">
								<table class="rp-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'From -> To', 'rankpulse' ); ?></th>
											<th><?php esc_html_e( 'Code', 'rankpulse' ); ?></th>
											<th><?php esc_html_e( 'Hits', 'rankpulse' ); ?></th>
											<th></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $rules as $rid => $rule ) : ?>
											<tr>
												<td><code><?php echo esc_html( $rule['source'] ); ?></code> -> <code><?php echo esc_html( $rule['target'] ); ?></code></td>
												<td><?php echo esc_html( (string) (int) $rule['code'] ); ?></td>
												<td><?php echo esc_html( (string) (int) $rule['hits'] ); ?></td>
												<td><button type="button" class="rp-btn-sm rp-btn-danger rp-del-red-btn" data-id="<?php echo esc_attr( $rid ); ?>"><?php esc_html_e( 'Remove', 'rankpulse' ); ?></button></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
					</form>

					<div class="rp-panel">
						<div class="rp-panel-head">
							<h2><?php esc_html_e( 'Live 404 Error Monitor', 'rankpulse' ); ?></h2>
							<button type="button" class="rp-btn-sm" id="rp-clear-404-btn"><?php esc_html_e( 'Clear Log', 'rankpulse' ); ?></button>
						</div>
						<?php if ( empty( $log_404 ) ) : ?>
							<p class="rp-kpi-sub"><?php esc_html_e( 'Zero unresolved 404 page hits captured.', 'rankpulse' ); ?></p>
						<?php else : ?>
							<div class="rp-table-wrap">
								<table class="rp-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Missing Path', 'rankpulse' ); ?></th>
											<th><?php esc_html_e( 'Hits', 'rankpulse' ); ?></th>
											<th><?php esc_html_e( 'Last Seen', 'rankpulse' ); ?></th>
											<th><?php esc_html_e( 'Action', 'rankpulse' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $log_404 as $entry ) : ?>
											<tr>
												<td><code><?php echo esc_html( (string) $entry['path'] ); ?></code></td>
												<td><?php echo esc_html( (string) (int) $entry['hits'] ); ?></td>
												<td><?php echo esc_html( (string) $entry['last_seen'] ); ?></td>
												<td><button type="button" class="rp-btn-sm rp-fix-404-btn" data-path="<?php echo esc_attr( (string) $entry['path'] ); ?>"><?php esc_html_e( '1-Click 301', 'rankpulse' ); ?></button></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
					</div>
				</div>
			</section>

			<section class="rp-pane" data-pane="hygiene">
				<form id="rp-hygiene-form" class="rp-panel">
					<div class="rp-panel-head">
						<h2><?php esc_html_e( 'Zero-Bloat WordPress Hygiene Toggles', 'rankpulse' ); ?></h2>
					</div>
					<div class="rp-toggle-grid">
						<label class="rp-toggle-card">
							<input type="checkbox" name="disable_comments" value="1" <?php checked( ! empty( $hygiene['disable_comments'] ) ); ?>>
							<div>
								<strong><?php esc_html_e( 'Disable Comments Sitewide', 'rankpulse' ); ?></strong>
								<span><?php esc_html_e( 'Strips comments/trackbacks post support, admin menu, admin bar & /wp/v2/comments REST route.', 'rankpulse' ); ?></span>
							</div>
						</label>
						<label class="rp-toggle-card">
							<input type="checkbox" name="disable_xmlrpc" value="1" <?php checked( ! empty( $hygiene['disable_xmlrpc'] ) ); ?>>
							<div>
								<strong><?php esc_html_e( 'Disable XML-RPC & Pingbacks', 'rankpulse' ); ?></strong>
								<span><?php esc_html_e( 'Blocks brute-force XML-RPC amplification and trackback spam.', 'rankpulse' ); ?></span>
							</div>
						</label>
						<label class="rp-toggle-card">
							<input type="checkbox" name="clean_head_links" value="1" <?php checked( ! empty( $hygiene['clean_head_links'] ) ); ?>>
							<div>
								<strong><?php esc_html_e( 'Clean Head Bloat Meta Links', 'rankpulse' ); ?></strong>
								<span><?php esc_html_e( 'Removes generator version, RSD, WLWManifest, shortlink & oEmbed discovery noise.', 'rankpulse' ); ?></span>
							</div>
						</label>
						<label class="rp-toggle-card">
							<input type="checkbox" name="disable_emojis" value="1" <?php checked( ! empty( $hygiene['disable_emojis'] ) ); ?>>
							<div>
								<strong><?php esc_html_e( 'Disable Legacy Emoji Scripts', 'rankpulse' ); ?></strong>
								<span><?php esc_html_e( 'Eliminates inline emoji detection JS & CSS from wp_head on every load.', 'rankpulse' ); ?></span>
							</div>
						</label>
						<label class="rp-toggle-card">
							<input type="checkbox" name="disable_feeds" value="1" <?php checked( ! empty( $hygiene['disable_feeds'] ) ); ?>>
							<div>
								<strong><?php esc_html_e( 'Redirect Unused RSS/Atom Feeds (301)', 'rankpulse' ); ?></strong>
								<span><?php esc_html_e( 'Prevents scrapers and thin feed archives on brochure/business sites.', 'rankpulse' ); ?></span>
							</div>
						</label>
						<label class="rp-toggle-card">
							<input type="checkbox" name="log_404_hits" value="1" <?php checked( ! empty( $hygiene['log_404_hits'] ) ); ?>>
							<div>
								<strong><?php esc_html_e( 'Capture Passive 404 Hits', 'rankpulse' ); ?></strong>
								<span><?php esc_html_e( 'Records broken HTML route hits cleanly (ignores static assets, capped at 100 items).', 'rankpulse' ); ?></span>
							</div>
						</label>
					</div>
					<button type="submit" class="rp-btn rp-btn-primary"><?php esc_html_e( 'Save Hygiene Settings', 'rankpulse' ); ?></button>
				</form>
			</section>
			<div class="sp-toast rp-toast" id="rp-toast" role="status" aria-live="polite"></div>
		</div>
		<?php
	}
}
