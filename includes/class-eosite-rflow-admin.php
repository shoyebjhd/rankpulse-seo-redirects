<?php
/**
 * Admin Studio v2 UI & Live Post Editor SERP Metabox for EOSITE RankFlow SEO.
 *
 * @package EositeRankflowSeo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Rflow_Admin {

	/**
	 * Wire admin menu, assets, plugin links, and Post Editor SERP metabox.
	 */
	public static function init() {
		add_filter( 'plugin_action_links_' . EOSITE_RFLOW_BASENAME, array( __CLASS__, 'action_links' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_serp_metabox' ) );
		add_action( 'save_post', array( __CLASS__, 'save_serp_metabox' ) );
	}

	/**
	 * Add direct Studio link on Plugins screen.
	 *
	 * @param array<int, string> $links Existing plugin action links.
	 * @return array<int, string>
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=eosite-rankflow-seo' ) ),
				esc_html__( 'RankFlow Studio', 'eosite-rankflow-seo' )
			)
		);
		return $links;
	}

	/**
	 * Register top-level RankFlow menu screen.
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'EOSITE RankFlow SEO', 'eosite-rankflow-seo' ),
			__( 'RankFlow SEO', 'eosite-rankflow-seo' ),
			'manage_options',
			'eosite-rankflow-seo',
			array( __CLASS__, 'render_page' ),
			'dashicons-chart-line',
			67
		);
	}

	/**
	 * Enqueue Studio CSS & JS on Studio screen and post editor screens.
	 *
	 * @param string $hook Current admin hook suffix.
	 */
	public static function enqueue_assets( $hook ) {
		$allowed = array( 'toplevel_page_eosite-rankflow-seo', 'post.php', 'post-new.php' );
		if ( ! in_array( $hook, $allowed, true ) ) {
			return;
		}
		wp_enqueue_style( 'eosite-rflow-admin', EOSITE_RFLOW_URL . 'assets/admin.css', array(), EOSITE_RFLOW_VERSION );
		wp_enqueue_script( 'eosite-rflow-admin', EOSITE_RFLOW_URL . 'assets/admin.js', array(), EOSITE_RFLOW_VERSION, true );
		wp_localize_script(
			'eosite-rflow-admin',
			'EOSITE_RFLOW_ADMIN',
			array(
				'restRoot' => esc_url_raw( rest_url( 'eosite-rflow/v1/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'i18n'     => array(
					'saved'    => __( 'Saved cleanly.', 'eosite-rankflow-seo' ),
					'copied'   => __( 'Copied to clipboard.', 'eosite-rankflow-seo' ),
					'checking' => __( 'Probing XML sitemap...', 'eosite-rankflow-seo' ),
					'err'      => __( 'Request failed.', 'eosite-rankflow-seo' ),
				),
			)
		);
	}

	/**
	 * Register Live Google SERP Preview Metabox on public post types.
	 */
	public static function register_serp_metabox() {
		$types = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );
		foreach ( $types as $pt ) {
			add_meta_box(
				'eosite-rflow-serp-box',
				__( 'EOSITE RankFlow – Live SERP Preview', 'eosite-rankflow-seo' ),
				array( __CLASS__, 'render_serp_metabox' ),
				$pt,
				'normal',
				'default'
			);
		}
	}

	/**
	 * Render Live Post Editor SERP Snippet Preview Metabox.
	 *
	 * @param WP_Post $post Current post object.
	 */
	public static function render_serp_metabox( $post ) {
		wp_nonce_field( 'eosite_rflow_mb_save', 'eosite_rflow_mb_nonce' );
		$keys  = Eosite_Rflow_Audit::detect_provider_keys();
		$title = (string) get_post_meta( $post->ID, $keys['title'], true );
		$desc  = (string) get_post_meta( $post->ID, $keys['desc'], true );
		$kw    = (string) get_post_meta( $post->ID, '_eosite_rflow_focus_kw', true );
		$url   = (string) get_permalink( $post->ID );
		$eff_t = '' !== trim( $title ) ? $title : (string) $post->post_title;
		$eff_d = '' !== trim( $desc ) ? $desc : __( 'Add a compelling meta description to control how search engines summarize this page.', 'eosite-rankflow-seo' );
		?>
		<div class="eosite-rflow-metabox" data-site-name="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
			<div class="eosite-rflow-serp-card">
				<div class="eosite-rflow-serp-url"><?php echo esc_html( $url ); ?></div>
				<div class="eosite-rflow-serp-title" id="eosite-rflow-mb-prev-title"><?php echo esc_html( $eff_t ); ?></div>
				<div class="eosite-rflow-serp-desc" id="eosite-rflow-mb-prev-desc"><?php echo esc_html( $eff_d ); ?></div>
			</div>
			<div class="eosite-rflow-mb-fields">
				<label>
					<span><?php esc_html_e( 'Focus Keyword', 'eosite-rankflow-seo' ); ?> <em id="eosite-rflow-mb-kw-badge" class="eosite-rflow-pill"></em></span>
					<input type="text" id="eosite-rflow-mb-kw" name="eosite_rflow_focus_kw" value="<?php echo esc_attr( $kw ); ?>" placeholder="<?php esc_attr_e( 'e.g. technical seo checklist', 'eosite-rankflow-seo' ); ?>">
				</label>
				<label>
					<span><?php esc_html_e( 'SEO Title', 'eosite-rankflow-seo' ); ?> (<code id="eosite-rflow-mb-t-px"><?php echo esc_html( Eosite_Rflow_Audit::estimate_px( $eff_t, 9 ) . 'px / 580px' ); ?></code>)</span>
					<input type="text" id="eosite-rflow-mb-title" name="eosite_rflow_meta_title" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php echo esc_attr( $post->post_title ); ?>">
				</label>
				<label>
					<span><?php esc_html_e( 'Meta Description', 'eosite-rankflow-seo' ); ?> (<code id="eosite-rflow-mb-d-px"><?php echo esc_html( Eosite_Rflow_Audit::estimate_px( $desc, 6 ) . 'px / 920px' ); ?></code>)</span>
					<textarea id="eosite-rflow-mb-desc" name="eosite_rflow_meta_desc" rows="2" placeholder="<?php esc_attr_e( 'Summarize page value in 135-155 characters...', 'eosite-rankflow-seo' ); ?>"><?php echo esc_textarea( $desc ); ?></textarea>
				</label>
			</div>
		</div>
		<?php
	}

	/**
	 * Save Post Editor SERP Metabox fields safely.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_serp_metabox( $post_id ) {
		if ( ! isset( $_POST['eosite_rflow_mb_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['eosite_rflow_mb_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'eosite_rflow_mb_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$keys = Eosite_Rflow_Audit::detect_provider_keys();
		if ( isset( $_POST['eosite_rflow_meta_title'] ) ) {
			update_post_meta( $post_id, $keys['title'], sanitize_text_field( wp_unslash( $_POST['eosite_rflow_meta_title'] ) ) );
		}
		if ( isset( $_POST['eosite_rflow_meta_desc'] ) ) {
			update_post_meta( $post_id, $keys['desc'], sanitize_text_field( wp_unslash( $_POST['eosite_rflow_meta_desc'] ) ) );
		}
		if ( isset( $_POST['eosite_rflow_focus_kw'] ) ) {
			update_post_meta( $post_id, '_eosite_rflow_focus_kw', sanitize_text_field( wp_unslash( $_POST['eosite_rflow_focus_kw'] ) ) );
		}
	}

	/**
	 * Render 6-Tab Studio v2 Dashboard.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$audit     = Eosite_Rflow_Audit::get_audit_rows();
		$graph     = Eosite_Rflow_Linker::analyze_link_graph();
		$link_rules = Eosite_Rflow_Linker::get_rules();
		$link_cfg  = Eosite_Rflow_Linker::get_settings();
		$schema        = Eosite_Rflow_Schema::get_settings();
		$schema_graph  = Eosite_Rflow_Schema::build_graph( true );
		$schema_js     = wp_json_encode( $schema_graph, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		$schema_health = Eosite_Rflow_Schema::validate_graph( $schema_graph );
		$redirects     = Eosite_Rflow_Redirects::get_rules();
		$logs_404  = Eosite_Rflow_Redirects::get_404_log();
		$in_cfg    = Eosite_Rflow_Indexnow::get_settings();
		$in_log    = get_option( EOSITE_RFLOW_OPT_IN_LOG, array() );
		$in_log    = is_array( $in_log ) ? $in_log : array();
		$hygiene   = eosite_rflow_get_hygiene();
		$sitemap   = Eosite_Rflow_Indexnow::get_sitemap_index_url();
		$key_url   = home_url( '/' . $in_cfg['api_key'] . '.txt' );

		$score      = (int) $audit['score'];
		$ring_dash  = round( ( $score / 100 ) * 251.3, 1 );
		$score_tone = $score >= 85 ? 'good' : ( $score >= 60 ? 'warn' : 'crit' );
		$csv_nonce  = wp_create_nonce( 'eosite_rflow_csv_nonce' );
		?>
		<div class="wrap eosite-rflow-studio">
			<div class="eosite-rflow-toast" id="eosite-rflow-toast" role="status" aria-live="polite"></div>

			<div class="eosite-rflow-hero">
				<div>
					<div class="eosite-rflow-kicker">
						<span class="eosite-rflow-dot" aria-hidden="true"></span>
						<?php esc_html_e( 'TECHNICAL SEO, SCHEMA, REDIRECTS & INDEXNOW', 'eosite-rankflow-seo' ); ?>
						<span class="eosite-rflow-ver">v<?php echo esc_html( EOSITE_RFLOW_VERSION ); ?></span>
					</div>
					<h1><?php esc_html_e( 'EOSITE RankFlow SEO Studio', 'eosite-rankflow-seo' ); ?></h1>
					<p><?php esc_html_e( 'Audit SERP pixel widths, automate internal links, emit Schema.org + WooCommerce JSON-LD graphs, route 301/410 redirects, and ping IndexNow instantaneously.', 'eosite-rankflow-seo' ); ?></p>
				</div>
				<div class="eosite-rflow-hero-actions">
					<button type="button" class="eosite-rflow-btn eosite-rflow-btn-ghost" id="eosite-rflow-import-btn"><?php esc_html_e( 'Import Existing SEO Meta', 'eosite-rankflow-seo' ); ?></button>
					<button type="button" class="eosite-rflow-btn eosite-rflow-btn-primary" id="eosite-rflow-autofill-btn"><?php esc_html_e( 'Auto-Fill Missing Descriptions', 'eosite-rankflow-seo' ); ?></button>
				</div>
			</div>

			<div class="eosite-rflow-checklist" aria-label="<?php esc_attr_e( 'SEO Setup Checklist', 'eosite-rankflow-seo' ); ?>">
				<div class="eosite-rflow-step <?php echo $score >= 70 ? 'is-done' : ''; ?>">
					<span class="eosite-rflow-step-num">1</span>
					<div>
						<strong><?php esc_html_e( 'SERP Meta Hygiene', 'eosite-rankflow-seo' ); ?></strong>
						<span><?php echo esc_html( sprintf( /* translators: %s: active provider */ __( 'Syncing with %s', 'eosite-rankflow-seo' ), $audit['provider'] ) ); ?></span>
					</div>
				</div>
				<div class="eosite-rflow-step <?php echo ! empty( $schema['enabled'] ) ? 'is-done' : ''; ?>">
					<span class="eosite-rflow-step-num">2</span>
					<div>
						<strong><?php esc_html_e( 'Structured Data Graph', 'eosite-rankflow-seo' ); ?></strong>
						<span><?php echo ! empty( $schema['enabled'] ) ? esc_html__( 'JSON-LD Graph + Product Schema active', 'eosite-rankflow-seo' ) : esc_html__( 'Configure Schema.org Graph tab', 'eosite-rankflow-seo' ); ?></span>
					</div>
				</div>
				<div class="eosite-rflow-step <?php echo ! empty( $in_cfg['auto_ping_publish'] ) ? 'is-done' : ''; ?>">
					<span class="eosite-rflow-step-num">3</span>
					<div>
						<strong><?php esc_html_e( 'Instant IndexNow Discovery', 'eosite-rankflow-seo' ); ?></strong>
						<span><?php echo ! empty( $in_cfg['auto_ping_publish'] ) ? esc_html__( 'Auto-ping on publish enabled', 'eosite-rankflow-seo' ) : esc_html__( 'Enable auto-ping in IndexNow tab', 'eosite-rankflow-seo' ); ?></span>
					</div>
				</div>
			</div>

			<div class="eosite-rflow-kpi-grid">
				<div class="eosite-rflow-card eosite-rflow-gauge-card eosite-rflow-tone-<?php echo esc_attr( $score_tone ); ?>">
					<svg class="eosite-rflow-ring" viewBox="0 0 100 100" aria-hidden="true">
						<circle class="eosite-rflow-ring-bg" cx="50" cy="50" r="40"></circle>
						<circle class="eosite-rflow-ring-fg" cx="50" cy="50" r="40" stroke-dasharray="<?php echo esc_attr( $ring_dash . ' 251.3' ); ?>"></circle>
					</svg>
					<div>
						<div class="eosite-rflow-kpi-lbl"><?php esc_html_e( 'SERP Health Score', 'eosite-rankflow-seo' ); ?></div>
						<div class="eosite-rflow-kpi-val"><?php echo esc_html( (string) $score ); ?><span>%</span></div>
						<div class="eosite-rflow-kpi-sub"><?php echo esc_html( $audit['healthy'] . ' / ' . $audit['total'] . ' ' . __( 'healthy pages', 'eosite-rankflow-seo' ) ); ?></div>
					</div>
				</div>
				<div class="eosite-rflow-card">
					<div class="eosite-rflow-kpi-lbl"><?php esc_html_e( 'Orphan Pages (0 Inbound)', 'eosite-rankflow-seo' ); ?></div>
					<div class="eosite-rflow-kpi-val"><?php echo esc_html( (string) $graph['orphan_cnt'] ); ?></div>
					<div class="eosite-rflow-kpi-sub"><?php echo esc_html( count( $link_rules ) . ' ' . __( 'active keyword rules', 'eosite-rankflow-seo' ) ); ?></div>
				</div>
				<div class="eosite-rflow-card">
					<div class="eosite-rflow-kpi-lbl"><?php esc_html_e( '301 / 410 Rules & 404s', 'eosite-rankflow-seo' ); ?></div>
					<div class="eosite-rflow-kpi-val"><?php echo esc_html( (string) count( $redirects ) ); ?> <span>/ <?php echo esc_html( (string) count( $logs_404 ) ); ?></span></div>
					<div class="eosite-rflow-kpi-sub"><?php esc_html_e( 'Redirect rules / logged 404s', 'eosite-rankflow-seo' ); ?></div>
				</div>
				<div class="eosite-rflow-card">
					<div class="eosite-rflow-kpi-lbl"><?php esc_html_e( 'IndexNow Pings Logged', 'eosite-rankflow-seo' ); ?></div>
					<div class="eosite-rflow-kpi-val"><?php echo esc_html( (string) count( $in_log ) ); ?></div>
					<div class="eosite-rflow-kpi-sub"><?php echo ! empty( $in_cfg['auto_ping_publish'] ) ? esc_html__( 'Auto-ping active', 'eosite-rankflow-seo' ) : esc_html__( 'Manual mode', 'eosite-rankflow-seo' ); ?></div>
				</div>
			</div>

			<div class="eosite-rflow-tabs" role="tablist" aria-label="<?php esc_attr_e( 'RankFlow Modules', 'eosite-rankflow-seo' ); ?>">
				<button type="button" role="tab" aria-selected="true" class="eosite-rflow-tab is-active" data-tab="audit"><?php esc_html_e( 'SERP Meta Auditor', 'eosite-rankflow-seo' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-rflow-tab" data-tab="links"><?php esc_html_e( 'Internal Links & Orphans', 'eosite-rankflow-seo' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-rflow-tab" data-tab="schema"><?php esc_html_e( 'Schema.org Graph', 'eosite-rankflow-seo' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-rflow-tab" data-tab="redirects"><?php esc_html_e( 'Redirects & 404 Monitor', 'eosite-rankflow-seo' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-rflow-tab" data-tab="indexnow"><?php esc_html_e( 'IndexNow & Crawl Budget', 'eosite-rankflow-seo' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-rflow-tab" data-tab="hygiene"><?php esc_html_e( 'Head Hygiene & Tools', 'eosite-rankflow-seo' ); ?></button>
			</div>

			<div class="eosite-rflow-tab-pane is-active" role="tabpanel" data-pane="audit">
				<div class="eosite-rflow-panel">
					<div class="eosite-rflow-panel-head">
						<h2><?php esc_html_e( 'Bulk SERP Title & Meta Description Pixel Auditor', 'eosite-rankflow-seo' ); ?></h2>
						<div class="eosite-rflow-filters">
							<input type="search" id="eosite-rflow-audit-search" class="eosite-rflow-search" placeholder="<?php esc_attr_e( 'Search post title...', 'eosite-rankflow-seo' ); ?>">
							<button type="button" class="eosite-rflow-filter is-active" data-filter="all"><?php esc_html_e( 'All', 'eosite-rankflow-seo' ); ?></button>
							<button type="button" class="eosite-rflow-filter" data-filter="issues"><?php esc_html_e( 'Issues Only', 'eosite-rankflow-seo' ); ?></button>
							<button type="button" class="eosite-rflow-filter" data-filter="missing_desc"><?php esc_html_e( 'Missing Desc', 'eosite-rankflow-seo' ); ?></button>
							<a class="eosite-rflow-btn-sm" href="<?php echo esc_url( admin_url( 'admin-post.php?action=eosite_rflow_export_csv&kind=audit&_wpnonce=' . $csv_nonce ) ); ?>"><?php esc_html_e( 'Export CSV', 'eosite-rankflow-seo' ); ?></a>
						</div>
					</div>
					<div class="eosite-rflow-table-wrap">
						<table class="eosite-rflow-table" id="eosite-rflow-audit-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Post / Type', 'eosite-rankflow-seo' ); ?></th>
									<th><?php esc_html_e( 'SEO Title (<= 580px)', 'eosite-rankflow-seo' ); ?></th>
									<th><?php esc_html_e( 'Meta Description (<= 920px)', 'eosite-rankflow-seo' ); ?></th>
									<th><?php esc_html_e( 'Save', 'eosite-rankflow-seo' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $audit['rows'] as $row ) : ?>
									<tr class="eosite-rflow-audit-row" data-post="<?php echo esc_attr( (string) $row['id'] ); ?>" data-flags="<?php echo esc_attr( implode( ' ', $row['flags'] ) ); ?>" data-title="<?php echo esc_attr( strtolower( $row['post_title'] ) ); ?>">
										<td>
											<strong><?php echo esc_html( $row['post_title'] ); ?></strong><br>
											<span class="eosite-rflow-pill"><?php echo esc_html( $row['post_type'] ); ?></span>
											<?php if ( in_array( 'missing_desc', $row['flags'], true ) ) : ?>
												<span class="eosite-rflow-pill eosite-rflow-pill-warn"><?php esc_html_e( 'No Desc', 'eosite-rankflow-seo' ); ?></span>
											<?php endif; ?>
										</td>
										<td>
											<input type="text" class="eosite-rflow-input eosite-rflow-meta-title" value="<?php echo esc_attr( $row['meta_title'] ); ?>" placeholder="<?php echo esc_attr( $row['post_title'] ); ?>">
											<div class="eosite-rflow-px-meter"><span><?php echo esc_html( $row['title_px'] . 'px / 580px' ); ?></span></div>
										</td>
										<td>
											<input type="text" class="eosite-rflow-input eosite-rflow-meta-desc" value="<?php echo esc_attr( $row['meta_desc'] ); ?>" placeholder="<?php esc_attr_e( 'Write concise SERP meta description...', 'eosite-rankflow-seo' ); ?>">
											<div class="eosite-rflow-px-meter"><span><?php echo esc_html( $row['desc_px'] . 'px / 920px' ); ?></span></div>
										</td>
										<td><button type="button" class="eosite-rflow-btn-sm eosite-rflow-save-meta-btn"><?php esc_html_e( 'Save', 'eosite-rankflow-seo' ); ?></button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<div class="eosite-rflow-tab-pane" role="tabpanel" data-pane="links">
				<div class="eosite-rflow-two-col">
					<div class="eosite-rflow-panel">
						<h2><?php esc_html_e( 'Add Internal Auto-Link Rule', 'eosite-rankflow-seo' ); ?></h2>
						<form id="eosite-rflow-link-rule-form" class="eosite-rflow-form-grid">
							<label><?php esc_html_e( 'Target Keyword / Phrase', 'eosite-rankflow-seo' ); ?><input type="text" name="keyword" id="eosite-rflow-kw-input" required placeholder="technical seo audit"></label>
							<label><?php esc_html_e( 'Target URL or Relative Path', 'eosite-rankflow-seo' ); ?><input type="text" name="target" id="eosite-rflow-kw-target" required placeholder="/guides/seo-audit/"></label>
							<label class="eosite-rflow-inline-check"><input type="checkbox" name="new_tab" value="1"> <?php esc_html_e( 'Open link in new tab (noopener)', 'eosite-rankflow-seo' ); ?></label>
							<button type="submit" class="eosite-rflow-btn eosite-rflow-btn-primary"><?php esc_html_e( 'Save Link Rule', 'eosite-rankflow-seo' ); ?></button>
						</form>
						<form id="eosite-rflow-link-cfg-form" class="eosite-rflow-form-grid">
							<label class="eosite-rflow-inline-check"><input type="checkbox" name="enabled" value="1" <?php checked( 1, (int) $link_cfg['enabled'] ); ?>> <?php esc_html_e( 'Enable Automatic Text-Node Linking', 'eosite-rankflow-seo' ); ?></label>
							<label><?php esc_html_e( 'Max Auto-Links Per Post', 'eosite-rankflow-seo' ); ?><input type="number" name="max_per_post" min="1" max="20" value="<?php echo esc_attr( (string) $link_cfg['max_per_post'] ); ?>"></label>
							<button type="submit" class="eosite-rflow-btn-sm"><?php esc_html_e( 'Save Linker Settings', 'eosite-rankflow-seo' ); ?></button>
						</form>
						<table class="eosite-rflow-table">
							<tbody>
								<?php foreach ( $link_rules as $rid => $lr ) : ?>
									<tr>
										<td><strong><?php echo esc_html( (string) $lr['keyword'] ); ?></strong></td>
										<td><code><?php echo esc_html( (string) $lr['target'] ); ?></code></td>
										<td><button type="button" class="eosite-rflow-btn-sm eosite-rflow-btn-danger eosite-rflow-del-lr-btn" data-id="<?php echo esc_attr( $rid ); ?>"><?php esc_html_e( 'Delete', 'eosite-rankflow-seo' ); ?></button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<div class="eosite-rflow-panel">
						<div class="eosite-rflow-panel-head">
							<h2><?php esc_html_e( 'Site Link Graph & Orphan Detector', 'eosite-rankflow-seo' ); ?></h2>
							<a class="eosite-rflow-btn-sm" href="<?php echo esc_url( admin_url( 'admin-post.php?action=eosite_rflow_export_csv&kind=links&_wpnonce=' . $csv_nonce ) ); ?>"><?php esc_html_e( 'Export CSV', 'eosite-rankflow-seo' ); ?></a>
						</div>
						<table class="eosite-rflow-table">
							<thead><tr><th><?php esc_html_e( 'Page', 'eosite-rankflow-seo' ); ?></th><th><?php esc_html_e( 'In / Out', 'eosite-rankflow-seo' ); ?></th><th><?php esc_html_e( 'Action', 'eosite-rankflow-seo' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( array_slice( $graph['rows'], 0, 25 ) as $gr ) : ?>
									<tr>
										<td><strong><?php echo esc_html( $gr['title'] ); ?></strong></td>
										<td><span class="eosite-rflow-pill <?php echo 0 === $gr['inbound'] ? 'eosite-rflow-pill-warn' : 'eosite-rflow-pill-good'; ?>"><?php echo esc_html( $gr['inbound'] . ' / ' . $gr['outbound'] ); ?></span></td>
										<td><button type="button" class="eosite-rflow-btn-sm eosite-rflow-prefill-link-btn" data-kw="<?php echo esc_attr( $gr['title'] ); ?>" data-url="<?php echo esc_attr( $gr['url'] ); ?>"><?php esc_html_e( 'Build Rule', 'eosite-rankflow-seo' ); ?></button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<div class="eosite-rflow-tab-pane" role="tabpanel" data-pane="schema">
				<div class="eosite-rflow-two-col">
					<div class="eosite-rflow-panel">
						<h2><?php esc_html_e( 'Schema.org JSON-LD @graph Builder', 'eosite-rankflow-seo' ); ?></h2>
						<form id="eosite-rflow-schema-form" class="eosite-rflow-form-grid">
							<label class="eosite-rflow-inline-check"><input type="checkbox" name="enabled" value="1" <?php checked( 1, (int) $schema['enabled'] ); ?>> <?php esc_html_e( 'Output JSON-LD Graph in <head>', 'eosite-rankflow-seo' ); ?></label>
							<label><?php esc_html_e( 'Publisher Entity Type', 'eosite-rankflow-seo' ); ?>
								<select name="entity_type">
									<option value="Organization" <?php selected( 'Organization', $schema['entity_type'] ); ?>>Organization</option>
									<option value="Person" <?php selected( 'Person', $schema['entity_type'] ); ?>>Person</option>
									<option value="LocalBusiness" <?php selected( 'LocalBusiness', $schema['entity_type'] ); ?>>LocalBusiness</option>
								</select>
							</label>
							<label><?php esc_html_e( 'Entity Name', 'eosite-rankflow-seo' ); ?><input type="text" name="entity_name" value="<?php echo esc_attr( (string) $schema['entity_name'] ); ?>"></label>
							<label><?php esc_html_e( 'Logo URL', 'eosite-rankflow-seo' ); ?><input type="url" name="logo_url" value="<?php echo esc_attr( (string) $schema['logo_url'] ); ?>"></label>
							<label><?php esc_html_e( 'Article Schema Type', 'eosite-rankflow-seo' ); ?>
								<select name="article_type">
									<option value="Article" <?php selected( 'Article', $schema['article_type'] ); ?>>Article</option>
									<option value="TechArticle" <?php selected( 'TechArticle', $schema['article_type'] ); ?>>TechArticle</option>
									<option value="BlogPosting" <?php selected( 'BlogPosting', $schema['article_type'] ); ?>>BlogPosting</option>
									<option value="None" <?php selected( 'None', $schema['article_type'] ); ?>>None</option>
								</select>
							</label>
							<label class="eosite-rflow-inline-check"><input type="checkbox" name="breadcrumbs" value="1" <?php checked( 1, (int) $schema['breadcrumbs'] ); ?>> <?php esc_html_e( 'Emit BreadcrumbList Schema', 'eosite-rankflow-seo' ); ?></label>
							<label class="eosite-rflow-inline-check"><input type="checkbox" name="search_action" value="1" <?php checked( 1, (int) $schema['search_action'] ); ?>> <?php esc_html_e( 'Emit WebSite SearchAction', 'eosite-rankflow-seo' ); ?></label>
							<label class="eosite-rflow-inline-check"><input type="checkbox" name="woocommerce_schema" value="1" <?php checked( 1, (int) $schema['woocommerce_schema'] ); ?>> <?php esc_html_e( 'Emit WooCommerce Product + Offer + Rating Schema', 'eosite-rankflow-seo' ); ?></label>
							<button type="submit" class="eosite-rflow-btn eosite-rflow-btn-primary"><?php esc_html_e( 'Save & Refresh Schema', 'eosite-rankflow-seo' ); ?></button>
						</form>
					</div>
					<div class="eosite-rflow-panel">
						<div class="eosite-rflow-panel-head">
							<h2><?php esc_html_e( 'Schema Completeness & Live JSON-LD Preview', 'eosite-rankflow-seo' ); ?></h2>
							<span class="eosite-rflow-pill <?php echo (int) $schema_health['score'] >= 85 ? 'eosite-rflow-pill-good' : 'eosite-rflow-pill-warn'; ?>" id="eosite-rflow-schema-score">
								<?php echo esc_html( sprintf( '%d%% (%s)', (int) $schema_health['score'], (string) $schema_health['grade'] ) ); ?>
							</span>
						</div>
						<ul class="eosite-rflow-health-list" id="eosite-rflow-schema-checks">
							<?php foreach ( $schema_health['checks'] as $chk ) : ?>
								<li class="<?php echo ! empty( $chk['ok'] ) ? 'is-ok' : 'is-warn'; ?>">
									<strong><?php echo esc_html( (string) $chk['label'] ); ?></strong>
									<span><?php echo ! empty( $chk['ok'] ) ? esc_html( '+' . (int) $chk['points'] . ' pts' ) : esc_html( (string) $chk['hint'] ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
						<pre class="eosite-rflow-code-pre" id="eosite-rflow-schema-pre"><?php echo esc_html( (string) $schema_js ); ?></pre>
					</div>
				</div>
			</div>

			<div class="eosite-rflow-tab-pane" role="tabpanel" data-pane="redirects">
				<div class="eosite-rflow-two-col">
					<div class="eosite-rflow-panel">
						<div class="eosite-rflow-panel-head">
							<h2><?php esc_html_e( '301 / 302 / 410 Redirect Rules', 'eosite-rankflow-seo' ); ?></h2>
							<a class="eosite-rflow-btn-sm" href="<?php echo esc_url( admin_url( 'admin-post.php?action=eosite_rflow_export_csv&kind=redirects&_wpnonce=' . $csv_nonce ) ); ?>"><?php esc_html_e( 'Export CSV', 'eosite-rankflow-seo' ); ?></a>
						</div>
						<form id="eosite-rflow-redirect-form" class="eosite-rflow-form-grid">
							<label><?php esc_html_e( 'Source Path (supports trailing * wildcard)', 'eosite-rankflow-seo' ); ?><input type="text" name="source" id="eosite-rflow-rd-src" required placeholder="/old-blog/*"></label>
							<label><?php esc_html_e( 'Target Path or URL (optional for 410 Gone)', 'eosite-rankflow-seo' ); ?><input type="text" name="target" placeholder="/articles/$1"></label>
							<label><?php esc_html_e( 'HTTP Status', 'eosite-rankflow-seo' ); ?>
								<select name="code">
									<option value="301">301 Moved Permanently</option>
									<option value="302">302 Temporary Redirect</option>
									<option value="410">410 Gone (De-index)</option>
								</select>
							</label>
							<button type="submit" class="eosite-rflow-btn eosite-rflow-btn-primary"><?php esc_html_e( 'Save Redirect Rule', 'eosite-rankflow-seo' ); ?></button>
						</form>
						<div class="eosite-rflow-csv-import-box">
							<div class="eosite-rflow-panel-head">
								<h3><?php esc_html_e( 'Bulk CSV Redirect Import', 'eosite-rankflow-seo' ); ?></h3>
								<input type="file" id="eosite-rflow-rd-csv-file" accept=".csv,text/csv" class="eosite-rflow-file-input">
							</div>
							<textarea id="eosite-rflow-rd-csv-text" class="eosite-rflow-input" rows="3" placeholder="/old-page,/new-page,301&#10;/retired-post,,410"></textarea>
							<div class="eosite-rflow-inline-actions">
								<button type="button" id="eosite-rflow-rd-csv-btn" class="eosite-rflow-btn-sm"><?php esc_html_e( 'Import Redirects CSV', 'eosite-rankflow-seo' ); ?></button>
								<span class="eosite-rflow-muted"><?php esc_html_e( 'Columns: source,target,code (301/302/410)', 'eosite-rankflow-seo' ); ?></span>
							</div>
						</div>
						<table class="eosite-rflow-table">
							<tbody>
								<?php foreach ( $redirects as $id => $rd ) : ?>
									<tr>
										<td><code><?php echo esc_html( (string) $rd['source'] ); ?></code></td>
										<td><code><?php echo esc_html( (string) $rd['target'] ); ?></code></td>
										<td><span class="eosite-rflow-pill"><?php echo esc_html( (string) $rd['code'] ); ?></span></td>
										<td><button type="button" class="eosite-rflow-btn-sm eosite-rflow-btn-danger eosite-rflow-del-rd-btn" data-id="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Delete', 'eosite-rankflow-seo' ); ?></button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<div class="eosite-rflow-panel">
						<div class="eosite-rflow-panel-head">
							<h2><?php esc_html_e( '404 Broken URL Monitor', 'eosite-rankflow-seo' ); ?></h2>
							<button type="button" class="eosite-rflow-btn-sm" id="eosite-rflow-clear-404"><?php esc_html_e( 'Clear Log', 'eosite-rankflow-seo' ); ?></button>
						</div>
						<table class="eosite-rflow-table">
							<tbody>
								<?php if ( empty( $logs_404 ) ) : ?>
									<tr><td><?php esc_html_e( 'No 404 misses logged yet.', 'eosite-rankflow-seo' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( $logs_404 as $item ) : ?>
										<tr>
											<td><code><?php echo esc_html( (string) ( $item['path'] ?? '' ) ); ?></code></td>
											<td><?php echo esc_html( (string) ( $item['hits'] ?? 1 ) ); ?></td>
											<td><button type="button" class="eosite-rflow-btn-sm eosite-rflow-prefill-404" data-path="<?php echo esc_attr( (string) ( $item['path'] ?? '' ) ); ?>"><?php esc_html_e( 'Make 301', 'eosite-rankflow-seo' ); ?></button></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<div class="eosite-rflow-tab-pane" role="tabpanel" data-pane="indexnow">
				<div class="eosite-rflow-two-col">
					<div class="eosite-rflow-panel">
						<h2><?php esc_html_e( 'IndexNow Key & Archive Crawl Hygiene', 'eosite-rankflow-seo' ); ?></h2>
						<p class="eosite-rflow-muted"><?php esc_html_e( 'Virtual Key URL:', 'eosite-rankflow-seo' ); ?> <a href="<?php echo esc_url( $key_url ); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html( $key_url ); ?></code></a></p>
						<form id="eosite-rflow-indexnow-cfg-form" class="eosite-rflow-form-grid">
							<label><?php esc_html_e( 'IndexNow Key (32 hex/alphanumeric)', 'eosite-rankflow-seo' ); ?><input type="text" name="api_key" value="<?php echo esc_attr( (string) $in_cfg['api_key'] ); ?>"></label>
							<label><?php esc_html_e( 'Auto-Ping Post Types (comma-separated)', 'eosite-rankflow-seo' ); ?><input type="text" name="ping_types" value="<?php echo esc_attr( (string) $in_cfg['ping_types'] ); ?>"></label>
							<label class="eosite-rflow-inline-check"><input type="checkbox" name="auto_ping_publish" value="1" <?php checked( 1, (int) $in_cfg['auto_ping_publish'] ); ?>> <?php esc_html_e( 'Auto-ping IndexNow when posts publish', 'eosite-rankflow-seo' ); ?></label>
							<label class="eosite-rflow-inline-check"><input type="checkbox" name="noindex_feeds" value="1" <?php checked( 1, (int) $in_cfg['noindex_feeds'] ); ?>> <?php esc_html_e( 'X-Robots-Tag: noindex on RSS feeds', 'eosite-rankflow-seo' ); ?></label>
							<label class="eosite-rflow-inline-check"><input type="checkbox" name="noindex_search" value="1" <?php checked( 1, (int) $in_cfg['noindex_search'] ); ?>> <?php esc_html_e( 'X-Robots-Tag: noindex on internal ?s= search', 'eosite-rankflow-seo' ); ?></label>
							<label class="eosite-rflow-inline-check"><input type="checkbox" name="noindex_date" value="1" <?php checked( 1, (int) $in_cfg['noindex_date'] ); ?>> <?php esc_html_e( 'X-Robots-Tag: noindex on date archives', 'eosite-rankflow-seo' ); ?></label>
							<button type="submit" class="eosite-rflow-btn eosite-rflow-btn-primary"><?php esc_html_e( 'Save IndexNow Settings', 'eosite-rankflow-seo' ); ?></button>
						</form>
					</div>
					<div class="eosite-rflow-panel">
						<h2><?php esc_html_e( 'Batch URL Submitter & Live Sitemap Check', 'eosite-rankflow-seo' ); ?></h2>
						<form id="eosite-rflow-indexnow-submit-form" class="eosite-rflow-form-grid">
							<label><?php esc_html_e( 'Submit URLs (one per line, max 500)', 'eosite-rankflow-seo' ); ?>
								<textarea name="urls" rows="4" placeholder="<?php echo esc_attr( home_url( '/sample-post/' ) ); ?>"></textarea>
							</label>
							<button type="submit" class="eosite-rflow-btn eosite-rflow-btn-primary"><?php esc_html_e( 'Ping IndexNow Now', 'eosite-rankflow-seo' ); ?></button>
						</form>
						<div class="eosite-rflow-sitemap-box">
							<input type="url" id="eosite-rflow-sitemap-url" value="<?php echo esc_attr( $sitemap ); ?>" class="eosite-rflow-input">
							<button type="button" id="eosite-rflow-audit-sitemap-btn" class="eosite-rflow-btn-sm"><?php esc_html_e( 'Audit Sitemap', 'eosite-rankflow-seo' ); ?></button>
						</div>
						<pre class="eosite-rflow-code-pre" id="eosite-rflow-sitemap-out" style="max-height:180px;margin-top:10px;"><?php esc_html_e( 'Click "Audit Sitemap" to inspect live XML sitemap entries.', 'eosite-rankflow-seo' ); ?></pre>
					</div>
				</div>
			</div>

			<div class="eosite-rflow-tab-pane" role="tabpanel" data-pane="hygiene">
				<div class="eosite-rflow-panel">
					<h2><?php esc_html_e( 'Head Bloat Cleaner & Comment Disabler', 'eosite-rankflow-seo' ); ?></h2>
					<form id="eosite-rflow-hygiene-form">
						<div class="eosite-rflow-toggle-grid">
							<label class="eosite-rflow-toggle-card"><input type="checkbox" name="native_meta_head" value="1" <?php checked( 1, (int) $hygiene['native_meta_head'] ); ?>><div><strong><?php esc_html_e( 'Native SERP Meta Output', 'eosite-rankflow-seo' ); ?></strong><span><?php esc_html_e( 'Outputs SEO title & description when no other SEO suite is active.', 'eosite-rankflow-seo' ); ?></span></div></label>
							<label class="eosite-rflow-toggle-card"><input type="checkbox" name="clean_head_links" value="1" <?php checked( 1, (int) $hygiene['clean_head_links'] ); ?>><div><strong><?php esc_html_e( 'Clean WordPress <head> Links', 'eosite-rankflow-seo' ); ?></strong><span><?php esc_html_e( 'Strips generator, RSD, WLW, shortlink & oEmbed clutter.', 'eosite-rankflow-seo' ); ?></span></div></label>
							<label class="eosite-rflow-toggle-card"><input type="checkbox" name="disable_comments" value="1" <?php checked( 1, (int) $hygiene['disable_comments'] ); ?>><div><strong><?php esc_html_e( 'Disable Comments Sitewide', 'eosite-rankflow-seo' ); ?></strong><span><?php esc_html_e( 'Closes comments, removes menus & blocks REST comments.', 'eosite-rankflow-seo' ); ?></span></div></label>
							<label class="eosite-rflow-toggle-card"><input type="checkbox" name="disable_xmlrpc" value="1" <?php checked( 1, (int) $hygiene['disable_xmlrpc'] ); ?>><div><strong><?php esc_html_e( 'Disable XML-RPC & Pingbacks', 'eosite-rankflow-seo' ); ?></strong><span><?php esc_html_e( 'Reduces automated brute-force & pingback traffic.', 'eosite-rankflow-seo' ); ?></span></div></label>
							<label class="eosite-rflow-toggle-card"><input type="checkbox" name="disable_emojis" value="1" <?php checked( 1, (int) $hygiene['disable_emojis'] ); ?>><div><strong><?php esc_html_e( 'Strip Legacy Emoji Scripts', 'eosite-rankflow-seo' ); ?></strong><span><?php esc_html_e( 'Removes unnecessary frontend emoji detection JS/CSS.', 'eosite-rankflow-seo' ); ?></span></div></label>
							<label class="eosite-rflow-toggle-card"><input type="checkbox" name="log_404_hits" value="1" <?php checked( 1, (int) $hygiene['log_404_hits'] ); ?>><div><strong><?php esc_html_e( 'Enable 404 Broken URL Monitor', 'eosite-rankflow-seo' ); ?></strong><span><?php esc_html_e( 'Logs non-asset 404 misses for fast 301 conversion.', 'eosite-rankflow-seo' ); ?></span></div></label>
						</div>
						<p><button type="submit" class="eosite-rflow-btn eosite-rflow-btn-primary"><?php esc_html_e( 'Save Hygiene Settings', 'eosite-rankflow-seo' ); ?></button></p>
					</form>
					<hr class="eosite-rflow-sep">
					<div class="eosite-rflow-panel-head">
						<h2><?php esc_html_e( 'RankFlow Settings JSON Export & Import', 'eosite-rankflow-seo' ); ?></h2>
						<button type="button" class="eosite-rflow-btn-sm" id="eosite-rflow-export-json-btn"><?php esc_html_e( 'Export Settings JSON', 'eosite-rankflow-seo' ); ?></button>
					</div>
					<p class="eosite-rflow-muted"><?php esc_html_e( 'Back up or migrate Hygiene, Internal Links, Schema, Redirects, and IndexNow settings as portable JSON.', 'eosite-rankflow-seo' ); ?></p>
					<div class="eosite-rflow-form-grid">
						<input type="file" id="eosite-rflow-import-json-file" accept=".json,application/json">
						<textarea id="eosite-rflow-import-json-text" rows="4" placeholder="<?php esc_attr_e( 'Paste exported RankFlow settings JSON here or pick a .json file above...', 'eosite-rankflow-seo' ); ?>"></textarea>
						<div><button type="button" class="eosite-rflow-btn eosite-rflow-btn-primary" id="eosite-rflow-import-json-btn"><?php esc_html_e( 'Import Settings JSON', 'eosite-rankflow-seo' ); ?></button></div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
