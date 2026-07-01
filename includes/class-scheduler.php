<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class AAW_Scheduler {

	const LOCK_KEY = 'aaw_cron_lock';

	public function __construct() {
		add_action( 'aaw_master_cron_tick', array( $this, 'run_tick' ) );
		add_action( 'aaw_process_single_topic', array( $this, 'process_topic' ), 10, 3 );
	}

	/**
	 * Runs on the 15-min master ticker. Checks every category with automation
	 * enabled and processes it if it's due, capped to pending topics available.
	 */
	public function run_tick() {
		if ( get_transient( self::LOCK_KEY ) ) {
			AAW_Logger::log( 'Master tick skipped - another run is already in progress.', 'warning' );
			return;
		}
		set_transient( self::LOCK_KEY, true, 10 * MINUTE_IN_SECONDS );

		try {
			$categories = AAW_Category_Settings::get_all_enabled();

			foreach ( $categories as $cat_settings ) {
				if ( ! AAW_Category_Settings::is_due( $cat_settings ) ) {
					continue;
				}
				$this->run_category( $cat_settings );
			}
		} finally {
			delete_transient( self::LOCK_KEY );
		}
	}

	/**
	 * Process a single category run: publish up to posts_per_run articles,
	 * strictly capped by how many pending topics actually exist.
	 */
	public function run_category( $cat_settings ) {
		$category_id   = (int) $cat_settings->category_id;
		$target_count  = max( 1, (int) $cat_settings->posts_per_run );
		$pending_count = AAW_Topic_Manager::count_pending( $category_id );

		if ( 0 === $pending_count ) {
			AAW_Logger::log( 'No pending topics - skipped run.', 'info', null, $category_id );
			AAW_Category_Settings::update_run_times( $category_id, current_time( 'mysql' ), $this->calc_next_run( $cat_settings ) );
			return;
		}

		$actual_count = min( $target_count, $pending_count );
		$topics = AAW_Topic_Manager::get_pending_topics( $category_id, $actual_count );

		AAW_Logger::log( "Run started: {$actual_count} of {$pending_count} pending topics will be processed.", 'info', null, $category_id );

		$settings = get_option( 'aaw_settings', array() );
		$delay    = isset( $settings['inter_request_delay'] ) ? max( 0, (int) $settings['inter_request_delay'] ) : 8;

		$first = true;
		foreach ( $topics as $topic ) {
			if ( ! $first && $delay > 0 ) {
				// Space out topics so we don't stack API calls and trip RPM limits.
				sleep( $delay );
			}
			$first = false;
			$this->process_topic( $topic->id, $category_id, $cat_settings );
		}

		AAW_Category_Settings::update_run_times( $category_id, current_time( 'mysql' ), $this->calc_next_run( $cat_settings ) );
	}

	/**
	 * Full pipeline for one topic: claim -> duplicate check -> generate content
	 * -> generate image -> select author -> publish.
	 */
	public function process_topic( $topic_id, $category_id, $cat_settings = null ) {
		global $wpdb;

		// Atomic claim prevents double-processing under overlapping cron runs.
		if ( ! AAW_Topic_Manager::claim_topic( $topic_id ) ) {
			AAW_Logger::log( "Topic {$topic_id} already claimed by another run - skipped.", 'warning', $topic_id, $category_id );
			return;
		}

		$topic_row = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}aaw_topics WHERE id = %d", $topic_id
		) );
		if ( ! $topic_row ) {
			return;
		}

		$category = get_term( $category_id, 'category' );
		$category_name = $category && ! is_wp_error( $category ) ? $category->name : 'General';

		try {
			// 1. Generate article content.
			$generator = new AAW_Content_Generator();
			$article = $generator->generate( $topic_row->topic_text, $category_name );

			if ( is_wp_error( $article ) ) {
				if ( 'aaw_rate_limited' === $article->get_error_code() ) {
					$this->requeue_topic( $topic_id, $category_id, 'Content generation rate-limited (HTTP 429) - requeued for next run.' );
				} else {
					$this->fail_topic( $topic_id, $category_id, 'Content generation failed: ' . $article->get_error_message() );
				}
				return;
			}

			// 2. Duplicate check against existing posts.
			$dup = AAW_Duplicate_Checker::find_similar( $article['title'], $category_id );
			if ( $dup ) {
				$this->fail_topic( $topic_id, $category_id, "Duplicate of existing post #{$dup['post_id']} ({$dup['similarity']}% similar): {$dup['title']}" );
				return;
			}

			// 3. Select author.
			$author_id = AAW_Author_Selector::select_author( $category_id );

			// 4. Publish the post (draft or publish per settings).
			$post_id = AAW_Post_Publisher::publish( $article, $category_id, $author_id );
			if ( is_wp_error( $post_id ) ) {
				$this->fail_topic( $topic_id, $category_id, 'Post creation failed: ' . $post_id->get_error_message() );
				return;
			}

			// 5. Generate + attach featured image (non-fatal if it fails).
			$image_gen = new AAW_Image_Generator();
			$image_prompt = $generator->generate_image_prompt( $article['title'], $article['excerpt'] );
			$attach_result = $image_gen->generate_and_attach( $image_prompt, $post_id, $article['title'] );

			if ( is_wp_error( $attach_result ) ) {
				AAW_Logger::log( 'Primary image generation failed: ' . $attach_result->get_error_message() . ' - trying stock fallback.', 'warning', $topic_id, $category_id, $post_id );
				$fallback = $image_gen->fallback_stock_image( $category_name, $post_id, $article['title'] );
				if ( is_wp_error( $fallback ) ) {
					AAW_Logger::log( 'Fallback image also failed: ' . $fallback->get_error_message(), 'warning', $topic_id, $category_id, $post_id );
				}
			}

			AAW_Topic_Manager::mark_status( $topic_id, 'published', $post_id );
			AAW_Logger::log( "Published successfully as post #{$post_id}.", 'success', $topic_id, $category_id, $post_id );

		} catch ( Exception $e ) {
			$this->fail_topic( $topic_id, $category_id, 'Unexpected error: ' . $e->getMessage() );
		}
	}

	protected function fail_topic( $topic_id, $category_id, $reason ) {
		AAW_Topic_Manager::mark_status( $topic_id, 'failed', null, $reason );
		AAW_Logger::log( $reason, 'error', $topic_id, $category_id );
	}

	/**
	 * Rate-limit errors are transient, not a real failure of the topic -
	 * put it back to 'pending' so the next scheduled/manual run retries it,
	 * rather than burning it as permanently failed.
	 */
	protected function requeue_topic( $topic_id, $category_id, $reason ) {
		AAW_Topic_Manager::mark_status( $topic_id, 'pending', null, $reason );
		AAW_Logger::log( $reason, 'warning', $topic_id, $category_id );
	}

	protected function calc_next_run( $cat_settings ) {
		$now = current_time( 'timestamp' );
		switch ( $cat_settings->frequency ) {
			case 'hourly':  return date( 'Y-m-d H:i:s', $now + HOUR_IN_SECONDS );
			case 'weekly':  return date( 'Y-m-d H:i:s', $now + WEEK_IN_SECONDS );
			case 'monthly': return date( 'Y-m-d H:i:s', $now + 30 * DAY_IN_SECONDS );
			case 'daily':
			default:        return date( 'Y-m-d H:i:s', $now + DAY_IN_SECONDS );
		}
	}
}