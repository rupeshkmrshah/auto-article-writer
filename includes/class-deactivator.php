<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class AAW_Deactivator {
	public static function deactivate() {
		$timestamp = wp_next_scheduled( 'aaw_master_cron_tick' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'aaw_master_cron_tick' );
		}
		// Tables and options are intentionally kept; see uninstall.php for full removal.
	}
}