<?php
/**
 * RankPulse Admin Studio & AJAX Handlers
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
			__( 'RankPulse', 'rankpulse' ),
			__( 'RankPulse', 'rankpulse' ),
			'manage_options',
			'rankpulse',
			array( __CLASS__, 'render_page' ),
			'dashicons-chart-line',
			67
		);
	}

	/**
	 * Enqueue Studio CSS & JS on RankPulse screen only.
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
	 * Verify AJAX capability & nonce.
	 */
	private static function guard_ajax() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rankpulse' ) ), 403 );
		}
		check_ajax_referer( 'rankpulse_nonce', 'nonce' );
	}

	/**
	 * AJAX: Update a post's SEO title & description directly without changing its permalink slug.
	 */
	public static function ajax_save_meta() {
		self::guard_ajax();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via guard_ajax().
		$post_id = absint( wp_unslash( $_POST['post_id'] ?? 0 ) );
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Post not found.', 'rankpulse' ) ), 404 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via guard_ajax().
		$title = sanitize_text_field( (string) wp_unslash( $_POST['meta_title'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via guard_ajax().
		$desc = sanitize_text_field( (string) wp_unslash( $_POST['meta_desc'] ?? '' ) );

		$keys = RankPulse_Audit::detect_provider_keys();
		update_post_meta( $post_id, $keys['title'], $title );
		update_post_meta( $post_id, $keys['desc'], $desc );

		wp_send_json_success(
			array(
				'message'  => __( 'SEO meta updated without changing URL slug.', 'rankpulse' ),
				'provider' => $keys['provider'],
			)
		);
	}

	/**
	 * AJAX: Save 301/302/410 redirect rule cleanly.
	 */
	public static function ajax_save_redirect() {
		self::guard_ajax();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via guard_ajax().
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
		self::guard_ajax();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via guard_ajax().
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
		self::guard_ajax();
		update_option( RANKPULSE_OPT_404, array(), false );
		wp_send_json_success( array( 'message' => __( '404 log cleared.', 'rankpulse' ) ) );
	}

	/**
	 * AJAX: Save comment & bloat hygiene toggles cleanly.
	 */
	public static function ajax_save_hygiene() {
		self::guard_ajax();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via guard_ajax().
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
	 * Render RankPulse Technical SEO Studio interface.
	 */
	public static function render_page() {
		$audit     = RankPulse_Audit::get_audit_rows();
		$rules     = RankPulse_Redirects::get_rules();
		$log_404   = RankPulse_Redirects::get_404_log();
		$hygiene   = rankpulse_get_hygiene();
		$score     = (int) $audit['score'];
		$dash_off  = 175.9 - ( 175.9 * min( 100, max( 0, $score ) ) / 100 );
		$tone      = $score >= 85 ? 'rp-tone-good' : ( $score >= 60 ? 'rp-tone-warn' : 'rp-tone-crit' );
		?>
		<div class="wrap rp-studio">
			<div class="rp-hero">
				<div>
					<div class="rp-kicker">
						<span class="rp-dot"></span>
						<span><?php esc_html_e( 'Technical SEO, Redirects & Bloat Hygiene Studio', 'rankpulse' ); ?></span>
						<span class="rp-ver"><?php echo esc_html( 'v' . RANKPULSE_VERSION ); ?></span>
					</div>
					<h1><?php esc_html_e( 'RankPulse SEO & Hygiene Engine', 'rankpulse' ); ?></h1>
					<p>
						<?php
						/* translators: %s: detected SEO provider name (SEOPress, Yoast SEO, Rank Math, or Native WordPress). */
						echo esc_html( sprintf( __( 'Audit SERP pixel widths inline (%s detected), manage zero-bloat 301 redirects & 404 traps, and disable unneeded comment/head bloat.', 'rankpulse' ), $audit['provider'] ) );
						?>
					</p>
				</div>
				<div class="rp-hero-actions">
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
					<div class="rp-kpi-lbl"><?php esc_html_e( 'Missing Descriptions', 'rankpulse' ); ?></div>
					<div class="rp-kpi-val"><?php echo esc_html( (string) (int) $audit['missing_desc'] ); ?></div>
					<div class="rp-kpi-sub"><?php echo esc_html( (string) (int) $audit['too_long'] ); ?> <?php esc_html_e( 'pixel-truncated URLs', 'rankpulse' ); ?></div>
				</div>
				<div class="rp-card">
					<div class="rp-kpi-lbl"><?php esc_html_e( 'Active Redirects', 'rankpulse' ); ?></div>
					<div class="rp-kpi-val"><?php echo esc_html( (string) count( $rules ) ); ?></div>
					<div class="rp-kpi-sub"><?php esc_html_e( 'Pre-query fast router', 'rankpulse' ); ?></div>
				</div>
				<div class="rp-card">
					<div class="rp-kpi-lbl"><?php esc_html_e( 'Logged 404 Paths', 'rankpulse' ); ?></div>
					<div class="rp-kpi-val"><?php echo esc_html( (string) count( $log_404 ) ); ?></div>
					<div class="rp-kpi-sub"><?php esc_html_e( '1-click convert to 301', 'rankpulse' ); ?></div>
				</div>
			</div>

			<div class="rp-tabs">
				<button type="button" class="rp-tab is-active" data-tab="audit"><?php esc_html_e( 'Bulk SERP Meta Auditor', 'rankpulse' ); ?></button>
				<button type="button" class="rp-tab" data-tab="redirects"><?php esc_html_e( '301 Redirects & 404 Monitor', 'rankpulse' ); ?></button>
				<button type="button" class="rp-tab" data-tab="hygiene"><?php esc_html_e( 'Disable Comments & Bloat Cleaner', 'rankpulse' ); ?></button>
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
											<input type="text" class="rp-input rp-meta-title" value="<?php echo esc_attr( $row['meta_title'] ); ?>" placeholder="<?php echo esc_attr( $row['post_title'] ); ?>">
											<div class="rp-px-meter"><span><?php echo esc_html( $row['title_px'] . 'px / 580px' ); ?></span></div>
										</td>
										<td>
											<textarea rows="2" class="rp-input rp-meta-desc" placeholder="<?php esc_attr_e( 'Write a compelling 130–155 char SERP summary...', 'rankpulse' ); ?>"><?php echo esc_textarea( $row['meta_desc'] ); ?></textarea>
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
						<h3 style="margin-top:20px;"><?php esc_html_e( 'Active Redirect Rules', 'rankpulse' ); ?></h3>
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
								<strong><?php esc_html_e( 'Clean <head> Bloat Meta Links', 'rankpulse' ); ?></strong>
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
			<div class="rp-toast" id="rp-toast" role="status" aria-live="polite"></div>
		</div>
		<?php
	}
}
