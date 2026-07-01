<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class AAW_Topic_Manager {

	protected static function table() {
		global $wpdb;
		return $wpdb->prefix . 'aaw_topics';
	}

	protected static function normalize_hash( $topic_text ) {
		$normalized = strtolower( trim( preg_replace( '/\s+/', ' ', $topic_text ) ) );
		return md5( $normalized );
	}

	/**
	 * Add multiple topics to a category at once, skipping exact duplicates.
	 *
	 * @return array { inserted => int, skipped_duplicates => array }
	 */
	public static function add_topics_to_category( $category_id, array $topics, $priority = 0 ) {
		global $wpdb;
		$table     = self::table();
		$inserted  = 0;
		$skipped   = array();

		foreach ( $topics as $raw ) {
			$topic_text = trim( wp_strip_all_tags( $raw ) );
			if ( '' === $topic_text ) {
				continue;
			}
			$hash = self::normalize_hash( $topic_text );

			$exists = $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM {$table} WHERE category_id = %d AND topic_hash = %s LIMIT 1",
				$category_id, $hash
			) );

			if ( $exists ) {
				$skipped[] = $topic_text;
				continue;
			}

			$wpdb->insert( $table, array(
				'category_id' => $category_id,
				'topic_text'  => $topic_text,
				'topic_hash'  => $hash,
				'status'      => 'pending',
				'priority'    => $priority,
				'created_at'  => current_time( 'mysql' ),
			), array( '%d', '%s', '%s', '%s', '%d', '%s' ) );

			$inserted++;
		}

		return array( 'inserted' => $inserted, 'skipped_duplicates' => $skipped );
	}

	public static function get_pending_topics( $category_id, $limit = 10 ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE category_id = %d AND status = 'pending' ORDER BY priority DESC, created_at ASC LIMIT %d",
			$category_id, $limit
		) );
	}

	public static function count_pending( $category_id ) {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE category_id = %d AND status = 'pending'",
			$category_id
		) );
	}

	/**
	 * Atomically claim a topic for processing so overlapping cron runs
	 * cannot pick up the same topic twice.
	 */
	public static function claim_topic( $topic_id ) {
		global $wpdb;
		$table = self::table();
		$updated = $wpdb->query( $wpdb->prepare(
			"UPDATE {$table} SET status = 'processing', processed_at = %s WHERE id = %d AND status = 'pending'",
			current_time( 'mysql' ), $topic_id
		) );
		return (bool) $updated; // false if another process already claimed it.
	}

	public static function mark_status( $topic_id, $status, $post_id = null, $fail_reason = null ) {
		global $wpdb;
		$table = self::table();
		$data  = array(
			'status'       => $status,
			'processed_at' => current_time( 'mysql' ),
		);
		$formats = array( '%s', '%s' );

		if ( null !== $post_id ) {
			$data['generated_post_id'] = $post_id;
			$formats[] = '%d';
		}
		if ( null !== $fail_reason ) {
			$data['fail_reason'] = $fail_reason;
			$formats[] = '%s';
		}

		$wpdb->update( $table, $data, array( 'id' => $topic_id ), $formats, array( '%d' ) );
	}

	public static function get_all_grouped() {
		global $wpdb;
		$table = self::table();
		$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY category_id, priority DESC, created_at ASC" );

		$grouped = array();
		foreach ( $rows as $row ) {
			$grouped[ $row->category_id ][] = $row;
		}
		return $grouped;
	}

	public static function delete_topic( $topic_id ) {
		global $wpdb;
		return $wpdb->delete( self::table(), array( 'id' => $topic_id ), array( '%d' ) );
	}

	/**
	 * Bulk import from CSV rows: array of ['category' => name, 'topic' => text].
	 * Category names are resolved/created against WP categories.
	 */
	public static function bulk_import( array $rows, $allow_new_categories = true ) {
		$by_category = array();
		foreach ( $rows as $row ) {
			$cat_name = trim( $row['category'] ?? '' );
			$topic    = trim( $row['topic'] ?? '' );
			if ( '' === $cat_name || '' === $topic ) {
				continue;
			}

			$term = get_term_by( 'name', $cat_name, 'category' );
			if ( ! $term ) {
				if ( ! $allow_new_categories ) {
					continue;
				}
				$created = wp_insert_term( $cat_name, 'category' );
				if ( is_wp_error( $created ) ) {
					continue;
				}
				$cat_id = $created['term_id'];
			} else {
				$cat_id = $term->term_id;
			}

			$by_category[ $cat_id ][] = $topic;
		}

		$summary = array();
		foreach ( $by_category as $cat_id => $topics ) {
			$summary[ $cat_id ] = self::add_topics_to_category( $cat_id, $topics );
		}
		return $summary;
	}
}