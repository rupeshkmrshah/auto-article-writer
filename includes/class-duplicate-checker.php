<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class AAW_Duplicate_Checker {

	/**
	 * Check if a title is too similar to any existing published/draft post.
	 *
	 * @return array|false false if unique, else ['post_id' => int, 'title' => string, 'similarity' => float]
	 */
	public static function find_similar( $title, $category_id = null ) {
		$settings   = get_option( 'aaw_settings', array() );
		$threshold  = $settings['duplicate_threshold'] ?? 82; // percent

		$args = array(
			'post_type'      => 'post',
			'post_status'    => array( 'publish', 'draft', 'pending', 'future' ),
			'posts_per_page' => 200,
			'fields'         => 'ids',
		);
		if ( $category_id ) {
			$args['cat'] = $category_id;
		}

		$existing_ids = get_posts( $args );

		foreach ( $existing_ids as $post_id ) {
			$existing_title = get_the_title( $post_id );
			$percent = 0;
			similar_text( strtolower( $title ), strtolower( $existing_title ), $percent );

			if ( $percent >= $threshold ) {
				return array(
					'post_id'    => $post_id,
					'title'      => $existing_title,
					'similarity' => round( $percent, 1 ),
				);
			}
		}

		return false;
	}
}