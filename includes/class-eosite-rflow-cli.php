<?php
/**
 * WP-CLI Commands for EOSITE RankFlow SEO.
 *
 * @package EositeRankflowSeo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Rflow_Cli {

	/**
	 * Register WP-CLI commands when available.
	 */
	public static function init() {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}
		WP_CLI::add_command( 'eosite-rflow audit', array( __CLASS__, 'cmd_audit' ) );
		WP_CLI::add_command( 'eosite-rflow ping', array( __CLASS__, 'cmd_ping' ) );
		WP_CLI::add_command( 'eosite-rflow export-settings', array( __CLASS__, 'cmd_export_settings' ) );
	}

	/**
	 * Print SEO health audit summary.
	 */
	public static function cmd_audit() {
		$audit = Eosite_Rflow_Audit::get_audit_rows();
		$graph = Eosite_Rflow_Linker::analyze_link_graph();
		WP_CLI::line( sprintf( 'EOSITE RankFlow v%s | Provider: %s', EOSITE_RFLOW_VERSION, $audit['provider'] ) );
		WP_CLI::line( sprintf( 'SERP Health Score: %d%% (%d/%d healthy, %d missing desc, %d orphans)', $audit['score'], $audit['healthy'], $audit['total'], $audit['missing_desc'], $graph['orphan_cnt'] ) );
	}

	/**
	 * Ping a single URL via IndexNow.
	 *
	 * @param array<int, string> $args Positional args (URL).
	 */
	public static function cmd_ping( $args ) {
		$url = isset( $args[0] ) ? esc_url_raw( (string) $args[0] ) : home_url( '/' );
		$res = Eosite_Rflow_Indexnow::submit_urls( array( $url ), 'wp-cli' );
		if ( ! empty( $res['ok'] ) ) {
			WP_CLI::success( $res['message'] );
		} else {
			WP_CLI::warning( $res['message'] );
		}
	}

	/**
	 * Export all RankFlow settings as JSON.
	 */
	public static function cmd_export_settings() {
		$json = wp_json_encode( Eosite_Rflow_Rest::export_settings_payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		WP_CLI::line( (string) $json );
	}
}
