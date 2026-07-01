<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class AAW_Logger {

	public static function log( $message, $level = 'info', $topic_id = null, $category_id = null, $post_id = null ) {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'aaw_logs',
			array(
				'topic_id'    => $topic_id,
				'category_id' => $category_id,
				'post_id'     => $post_id,
				'level'       => $level,
				'message'     => $message,
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s' )
		);
	}

	public static function get_recent( $limit = 50 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aaw_logs';
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d", $limit ) );
	}
}