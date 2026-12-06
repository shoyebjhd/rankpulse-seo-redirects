<?php
/**
 * Uninstall cleanup for RankPulse.
 *
 * @package RankPulse
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'rankpulse_hygiene' );
delete_option( 'rankpulse_redirects' );
delete_option( 'rankpulse_404_log' );
delete_option( 'rankpulse_link_rules' );
delete_option( 'rankpulse_link_settings' );
delete_option( 'rankpulse_schema_settings' );
