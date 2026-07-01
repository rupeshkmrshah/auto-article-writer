<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class AAW_Admin_Menu {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_aaw_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_aaw_save_topics', array( $this, 'handle_save_topics' ) );
		add_action( 'admin_post_aaw_save_category_schedule', array( $this, 'handle_save_category_schedule' ) );
		add_action( 'admin_post_aaw_import_csv', array( $this, 'handle_import_csv' ) );
		add_action( 'admin_post_aaw_delete_topic', array( $this, 'handle_delete_topic' ) );
		add_action( 'admin_post_aaw_run_now', array( $this, 'handle_run_now' ) );
	}

	public function register_menu() {
		add_menu_page( 'Auto Article Writer', 'Auto Article Writer', 'manage_options', 'aaw-dashboard', array( $this, 'render_topics_page' ), 'dashicons-edit-page', 30 );
		add_submenu_page( 'aaw-dashboard', 'Topics by Category', 'Topics by Category', 'manage_options', 'aaw-dashboard', array( $this, 'render_topics_page' ) );
		add_submenu_page( 'aaw-dashboard', 'Schedule Status', 'Schedule Status', 'manage_options', 'aaw-schedule', array( $this, 'render_schedule_page' ) );
		add_submenu_page( 'aaw-dashboard', 'Activity Log', 'Activity Log', 'manage_options', 'aaw-logs', array( $this, 'render_logs_page' ) );
		add_submenu_page( 'aaw-dashboard', 'Settings', 'Settings', 'manage_options', 'aaw-settings', array( $this, 'render_settings_page' ) );
	}

	public function enqueue_assets( $hook ) {
		if ( strpos( $hook, 'aaw-' ) === false ) {
			return;
		}
		wp_enqueue_style( 'aaw-admin', AAW_PLUGIN_URL . 'admin/assets/admin.css', array(), AAW_VERSION );
		wp_enqueue_script( 'aaw-admin', AAW_PLUGIN_URL . 'admin/assets/admin.js', array( 'jquery' ), AAW_VERSION, true );
	}

	/* -------------------- Renderers -------------------- */

	public function render_topics_page() {
		include AAW_PLUGIN_DIR . 'admin/views/topics-page.php';
	}
	public function render_schedule_page() {
		include AAW_PLUGIN_DIR . 'admin/views/schedule-status-page.php';
	}
	public function render_logs_page() {
		include AAW_PLUGIN_DIR . 'admin/views/logs-page.php';
	}
	public function render_settings_page() {
		include AAW_PLUGIN_DIR . 'admin/views/settings-page.php';
	}

	/* -------------------- Handlers -------------------- */

	public function handle_save_settings() {
		check_admin_referer( 'aaw_save_settings' );
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

		$existing = get_option( 'aaw_settings', array() );

		$settings = array(
			'content_provider'      => sanitize_text_field( $_POST['content_provider'] ?? 'gemini' ),
			'image_provider'        => sanitize_text_field( $_POST['image_provider'] ?? 'gemini' ),
			'gemini_api_key'        => sanitize_text_field( $_POST['gemini_api_key'] ?? '' ),
			'gemini_text_model'     => sanitize_text_field( $_POST['gemini_text_model'] ?? 'gemini-2.0-flash' ),
			'gemini_image_model'    => sanitize_text_field( $_POST['gemini_image_model'] ?? 'imagen-3.0-generate-002' ),
			'openai_api_key'        => sanitize_text_field( $_POST['openai_api_key'] ?? '' ),
			'openai_text_model'     => sanitize_text_field( $_POST['openai_text_model'] ?? 'gpt-4o-mini' ),
			'openai_image_model'    => sanitize_text_field( $_POST['openai_image_model'] ?? 'dall-e-3' ),
			'unsplash_access_key'   => sanitize_text_field( $_POST['unsplash_access_key'] ?? '' ),
			'default_post_status'   => sanitize_text_field( $_POST['default_post_status'] ?? 'draft' ),
			'default_author_id'     => (int) ( $_POST['default_author_id'] ?? 1 ),
			'author_strategy'       => sanitize_text_field( $_POST['author_strategy'] ?? 'fixed' ),
			'author_pool'           => isset( $_POST['author_pool'] ) ? array_map( 'intval', (array) $_POST['author_pool'] ) : array(),
			'min_word_count'        => (int) ( $_POST['min_word_count'] ?? 800 ),
			'max_word_count'        => (int) ( $_POST['max_word_count'] ?? 1200 ),
			'prompt_template'       => wp_kses_post( wp_unslash( $_POST['prompt_template'] ?? '' ) ),
			'image_prompt_template' => sanitize_text_field( wp_unslash( $_POST['image_prompt_template'] ?? '' ) ),
			'duplicate_threshold'   => (int) ( $_POST['duplicate_threshold'] ?? 82 ),
			'inter_request_delay'   => (int) ( $_POST['inter_request_delay'] ?? 8 ),
		);

		update_option( 'aaw_settings', array_merge( $existing, $settings ) );

		wp_safe_redirect( admin_url( 'admin.php?page=aaw-settings&saved=1' ) );
		exit;
	}

	public function handle_save_topics() {
		check_admin_referer( 'aaw_save_topics' );
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

		$category_id = (int) ( $_POST['category_id'] ?? 0 );
		$topics_raw  = wp_unslash( $_POST['topics_bulk'] ?? '' );
		$topics      = array_filter( array_map( 'trim', explode( "\n", $topics_raw ) ) );

		$result = array( 'inserted' => 0, 'skipped_duplicates' => array() );
		if ( $category_id && ! empty( $topics ) ) {
			$result = AAW_Topic_Manager::add_topics_to_category( $category_id, $topics );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=aaw-dashboard&inserted=' . $result['inserted'] . '&skipped=' . count( $result['skipped_duplicates'] ) ) );
		exit;
	}

	public function handle_save_category_schedule() {
		check_admin_referer( 'aaw_save_category_schedule' );
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

		$category_id = (int) ( $_POST['category_id'] ?? 0 );
		if ( $category_id ) {
			AAW_Category_Settings::save( $category_id, array(
				'automation_enabled' => isset( $_POST['automation_enabled'] ) ? 1 : 0,
				'frequency'          => sanitize_text_field( $_POST['frequency'] ?? 'daily' ),
				'posts_per_run'      => (int) ( $_POST['posts_per_run'] ?? 1 ),
				'run_time'           => sanitize_text_field( $_POST['run_time'] ?? '09:00' ),
				'run_day'            => sanitize_text_field( $_POST['run_day'] ?? 'monday' ),
				'run_date_of_month'  => (int) ( $_POST['run_date_of_month'] ?? 1 ),
				'default_author_id'  => ! empty( $_POST['default_author_id'] ) ? (int) $_POST['default_author_id'] : null,
			) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=aaw-schedule&saved=1' ) );
		exit;
	}

	public function handle_import_csv() {
		check_admin_referer( 'aaw_import_csv' );
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

		if ( empty( $_FILES['csv_file']['tmp_name'] ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=aaw-dashboard&csv_error=1' ) );
			exit;
		}

		$rows = array();
		if ( ( $handle = fopen( $_FILES['csv_file']['tmp_name'], 'r' ) ) !== false ) {
			$header = fgetcsv( $handle );
			while ( ( $data = fgetcsv( $handle ) ) !== false ) {
				if ( count( $data ) >= 2 ) {
					$rows[] = array( 'category' => $data[0], 'topic' => $data[1] );
				}
			}
			fclose( $handle );
		}

		$allow_new = isset( $_POST['allow_new_categories'] );
		AAW_Topic_Manager::bulk_import( $rows, $allow_new );

		wp_safe_redirect( admin_url( 'admin.php?page=aaw-dashboard&csv_imported=1' ) );
		exit;
	}

	public function handle_delete_topic() {
		check_admin_referer( 'aaw_delete_topic' );
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

		$topic_id = (int) ( $_GET['topic_id'] ?? 0 );
		if ( $topic_id ) {
			AAW_Topic_Manager::delete_topic( $topic_id );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=aaw-dashboard&deleted=1' ) );
		exit;
	}

	public function handle_run_now() {
		check_admin_referer( 'aaw_run_now' );
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

		$category_id = (int) ( $_GET['category_id'] ?? 0 );
		if ( $category_id ) {
			$scheduler = new AAW_Scheduler();
			$cat_settings = AAW_Category_Settings::get( $category_id );
			$scheduler->run_category( $cat_settings );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=aaw-schedule&ran=1' ) );
		exit;
	}
}