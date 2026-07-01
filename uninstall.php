<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$tables = array(
	$wpdb->prefix . 'aaw_topics',
	$wpdb->prefix . 'aaw_category_settings',
	$wpdb->prefix . 'aaw_logs',
);

foreach ( $tables as $table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
}

delete_option( 'aaw_settings' );
delete_option( 'aaw_db_version' );
delete_option( 'aaw_author_rr_index' );

$timestamp = wp_next_scheduled( 'aaw_master_cron_tick' );
if ( $timestamp ) {
	wp_unschedule_event( $timestamp, 'aaw_master_cron_tick' );
}
