<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class AAW_Category_Settings {

	protected static function table() {
		global $wpdb;
		return $wpdb->prefix . 'aaw_category_settings';
	}

	public static function get( $category_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM " . self::table() . " WHERE category_id = %d", $category_id
		) );

		if ( ! $row ) {
			return (object) array(
				'category_id'        => $category_id,
				'automation_enabled' => 0,
				'frequency'          => 'daily',
				'posts_per_run'      => 1,
				'run_time'           => '09:00',
				'run_day'            => 'monday',
				'run_date_of_month'  => 1,
				'default_author_id'  => null,
				'last_run_at'        => null,
				'next_run_at'        => null,
			);
		}
		return $row;
	}

	public static function get_all() {
		global $wpdb;
		return $wpdb->get_results( "SELECT * FROM " . self::table() );
	}

	public static function get_all_enabled() {
		global $wpdb;
		return $wpdb->get_results( "SELECT * FROM " . self::table() . " WHERE automation_enabled = 1" );
	}

	public static function save( $category_id, array $data ) {
		global $wpdb;
		$table = self::table();

		$defaults = array(
			'automation_enabled' => 0,
			'frequency'          => 'daily',
			'posts_per_run'      => 1,
			'run_time'           => '09:00',
			'run_day'            => 'monday',
			'run_date_of_month'  => 1,
			'default_author_id'  => null,
		);
		$data = wp_parse_args( $data, $defaults );

		$exists = $wpdb->get_var( $wpdb->prepare(
			"SELECT category_id FROM {$table} WHERE category_id = %d", $category_id
		) );

		$row = array(
			'automation_enabled' => (int) $data['automation_enabled'],
			'frequency'          => sanitize_text_field( $data['frequency'] ),
			'posts_per_run'      => (int) $data['posts_per_run'],
			'run_time'           => sanitize_text_field( $data['run_time'] ),
			'run_day'            => sanitize_text_field( $data['run_day'] ),
			'run_date_of_month'  => (int) $data['run_date_of_month'],
			'default_author_id'  => $data['default_author_id'] ? (int) $data['default_author_id'] : null,
		);

		if ( $exists ) {
			$wpdb->update( $table, $row, array( 'category_id' => $category_id ) );
		} else {
			$row['category_id'] = $category_id;
			$wpdb->insert( $table, $row );
		}

		self::recalculate_next_run( $category_id );
	}

	public static function update_run_times( $category_id, $last_run, $next_run ) {
		global $wpdb;
		$wpdb->update(
			self::table(),
			array( 'last_run_at' => $last_run, 'next_run_at' => $next_run ),
			array( 'category_id' => $category_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Determine if a category is "due" to run right now based on its
	 * frequency setting and last_run_at.
	 */
	public static function is_due( $settings ) {
		if ( empty( $settings->automation_enabled ) ) {
			return false;
		}

		$now = current_time( 'timestamp' );

		if ( empty( $settings->last_run_at ) ) {
			return true; // never run before.
		}

		$last_run = strtotime( $settings->last_run_at );

		switch ( $settings->frequency ) {
			case 'hourly':
				return ( $now - $last_run ) >= HOUR_IN_SECONDS;

			case 'daily':
				return ( $now - $last_run ) >= DAY_IN_SECONDS;

			case 'weekly':
				return ( $now - $last_run ) >= WEEK_IN_SECONDS;

			case 'monthly':
				return ( $now - $last_run ) >= ( 30 * DAY_IN_SECONDS );

			default:
				return false;
		}
	}

	protected static function recalculate_next_run( $category_id ) {
		$settings = self::get( $category_id );
		$now = current_time( 'timestamp' );
		$next = $now;

		switch ( $settings->frequency ) {
			case 'hourly':
				$next = $now + HOUR_IN_SECONDS;
				break;
			case 'daily':
				$next = strtotime( 'tomorrow ' . $settings->run_time, $now );
				break;
			case 'weekly':
				$next = strtotime( 'next ' . $settings->run_day . ' ' . $settings->run_time, $now );
				break;
			case 'monthly':
				$next = strtotime( '+1 month', $now );
				break;
		}

		self::update_run_times( $category_id, null, date( 'Y-m-d H:i:s', $next ) );
	}
}