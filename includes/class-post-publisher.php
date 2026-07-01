<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class AAW_Post_Publisher {

	/**
	 * @param array $article  { title, content_html, excerpt, meta_description, tags }
	 * @return int|WP_Error Post ID or WP_Error.
	 */
	public static function publish( array $article, $category_id, $author_id ) {
		$settings = get_option( 'aaw_settings', array() );
		$status   = $settings['default_post_status'] ?? 'draft';

		$postarr = array(
			'post_title'   => $article['title'],
			'post_content' => $article['content_html'],
			'post_excerpt' => $article['excerpt'],
			'post_status'  => $status,
			'post_author'  => $author_id,
			'post_category'=> array( $category_id ),
			'post_type'    => 'post',
			'tags_input'   => $article['tags'] ?? array(),
		);

		$post_id = wp_insert_post( $postarr, true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// SEO meta - works with Yoast and RankMath field conventions.
		if ( ! empty( $article['meta_description'] ) ) {
			update_post_meta( $post_id, '_yoast_wpseo_metadesc', $article['meta_description'] );
			update_post_meta( $post_id, 'rank_math_description', $article['meta_description'] );
		}

		update_post_meta( $post_id, '_aaw_generated', 1 );
		update_post_meta( $post_id, '_aaw_generated_at', current_time( 'mysql' ) );

		return $post_id;
	}
}