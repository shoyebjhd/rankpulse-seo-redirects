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
