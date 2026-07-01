<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class AAW_Activator {

	public static function activate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		// Topics bank table.
		$topics_table = $wpdb->prefix . 'aaw_topics';
		$sql1 = "CREATE TABLE {$topics_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			category_id BIGINT UNSIGNED NOT NULL,
			topic_text TEXT NOT NULL,
			topic_hash CHAR(32) NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			priority INT NOT NULL DEFAULT 0,
			generated_post_id BIGINT UNSIGNED NULL,
			fail_reason TEXT NULL,
			created_at DATETIME NOT NULL,
			processed_at DATETIME NULL,
			PRIMARY KEY  (id),
			KEY category_status (category_id, status),
			UNIQUE KEY uniq_cat_hash (category_id, topic_hash)
		) {$charset_collate};";
		dbDelta( $sql1 );

		// Per-category automation settings.
		$settings_table = $wpdb->prefix . 'aaw_category_settings';
		$sql2 = "CREATE TABLE {$settings_table} (
			category_id BIGINT UNSIGNED NOT NULL,
			automation_enabled TINYINT(1) NOT NULL DEFAULT 0,
			frequency VARCHAR(20) NOT NULL DEFAULT 'daily',
			posts_per_run INT NOT NULL DEFAULT 1,
			run_time VARCHAR(5) NOT NULL DEFAULT '09:00',
			run_day VARCHAR(10) NULL,
			run_date_of_month INT NULL,
			default_author_id BIGINT UNSIGNED NULL,
			last_run_at DATETIME NULL,
			next_run_at DATETIME NULL,
			PRIMARY KEY  (category_id)
		) {$charset_collate};";
		dbDelta( $sql2 );

		// Activity / generation log.
		$log_table = $wpdb->prefix . 'aaw_logs';
		$sql3 = "CREATE TABLE {$log_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			topic_id BIGINT UNSIGNED NULL,
			category_id BIGINT UNSIGNED NULL,
			post_id BIGINT UNSIGNED NULL,
			level VARCHAR(10) NOT NULL DEFAULT 'info',
			message TEXT NOT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at)
		) {$charset_collate};";
		dbDelta( $sql3 );

		update_option( 'aaw_db_version', AAW_DB_VERSION );

		// Sensible defaults.
		if ( false === get_option( 'aaw_settings' ) ) {
			update_option( 'aaw_settings', array(
				'content_provider'      => 'gemini',
				'image_provider'        => 'gemini',
				'gemini_api_key'        => '',
				'gemini_text_model'     => 'gemini-2.5-flash',
				'gemini_image_model'    => 'imagen-3.0-generate-002',
				'inter_request_delay'   => 8,
				'openai_api_key'        => '',
				'openai_text_model'     => 'gpt-4o-mini',
				'openai_image_model'    => 'dall-e-3',
				'default_post_status'   => 'draft',
				'default_author_id'     => get_current_user_id() ?: 1,
				'author_pool'           => array(),
				'author_strategy'       => 'fixed',
				'min_word_count'        => 800,
				'max_word_count'        => 1200,
				'prompt_template'       => "Write a well-structured, engaging, SEO-friendly blog article for the '{category}' category on the topic: \"{topic}\".\n\nRequirements:\n- Compelling title (do not repeat the topic verbatim)\n- Use proper headings (H2/H3)\n- {min_words}-{max_words} words\n- Natural tone, no filler, no repetition\n- End with a short conclusion\n\nReturn STRICT JSON only, no markdown fences, in this shape:\n{\"title\": \"...\", \"content_html\": \"...\", \"excerpt\": \"...\", \"meta_description\": \"...\", \"tags\": [\"...\", \"...\"]}",
				'image_prompt_template' => 'A high quality, editorial-style featured image for a blog article titled "{title}". No text or watermarks in the image.',
				'duplicate_threshold'   => 82,
			) );
		}

		if ( ! wp_next_scheduled( 'aaw_master_cron_tick' ) ) {
			wp_schedule_event( time(), 'aaw_every_run_check', 'aaw_master_cron_tick' );
		}
	}
}