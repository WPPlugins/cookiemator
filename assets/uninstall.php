<?php
/**
 * Fired when the plugin is uninstalled.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$rgcookies_timestamp = wp_next_scheduled( 'rgcookies_periodic_scan_cron_hook' );
if ( $rgcookies_timestamp ) {
	wp_unschedule_event( $rgcookies_timestamp, 'rgcookies_periodic_scan_cron_hook' );
}