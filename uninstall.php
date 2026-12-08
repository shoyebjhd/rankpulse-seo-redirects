<?php
/**
 * Uninstall cleanup for EOSITE RankFlow – Technical SEO, Schema & IndexNow.
 *
 * @package EositeRankflowSeo
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eosite_rflow_hygiene' );
delete_option( 'eosite_rflow_redirects' );
delete_option( 'eosite_rflow_404_log' );
delete_option( 'eosite_rflow_link_rules' );
delete_option( 'eosite_rflow_link_settings' );
delete_option( 'eosite_rflow_schema_settings' );
delete_option( 'eosite_rflow_indexnow_settings' );
delete_option( 'eosite_rflow_indexnow_log' );
delete_transient( 'eosite_rflow_redirect_hits' );
delete_post_meta_by_key( '_eosite_rflow_meta_title' );
delete_post_meta_by_key( '_eosite_rflow_meta_desc' );
delete_post_meta_by_key( '_eosite_rflow_focus_kw' );
wp_clear_scheduled_hook( 'eosite_rflow_flush_hits' );
