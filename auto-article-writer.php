<?php
/**
 * Plugin Name: Auto Article Writer
 * Plugin URI:  https://github.com/rupeshkmrshah
 * Description: Automates full article creation - AI content generation (Gemini/OpenAI), featured image generation, category-based topic banks, author selection, and scheduled publishing.
 * Version:     1.0.0
 * Author:      Rupesh Shah
 * License:     GPL v2 or later
 * Text Domain: auto-article-writer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'AAW_VERSION', '1.0.0' );
define( 'AAW_PLUGIN_FILE', __FILE__ );
define( 'AAW_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AAW_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AAW_DB_VERSION', '1.0' );

/**
 * Autoload plugin classes.
 */
spl_autoload_register( function ( $class ) {
	if ( strpos( $class, 'AAW_' ) !== 0 ) {
		return;
	}
	$name = strtolower( str_replace( '_', '-', $class ) );
	$name = str_replace( 'aaw-', '', $name );

	$paths = array(
		AAW_PLUGIN_DIR . 'includes/class-' . $name . '.php',
		AAW_PLUGIN_DIR . 'admin/class-' . $name . '.php',
	);

	foreach ( $paths as $path ) {
		if ( file_exists( $path ) ) {
			require_once $path;
			return;
		}
	}
} );

/**
 * Activation / Deactivation hooks.
 */
register_activation_hook( __FILE__, array( 'AAW_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AAW_Deactivator', 'deactivate' ) );

/**
 * Custom cron intervals (weekly / monthly are not native to WP-Cron).
 */
add_filter( 'cron_schedules', function ( $schedules ) {
	if ( ! isset( $schedules['aaw_weekly'] ) ) {
		$schedules['aaw_weekly'] = array(
			'interval' => 7 * DAY_IN_SECONDS,
			'display'  => __( 'Once Weekly (AAW)', 'auto-article-writer' ),
		);
	}
	if ( ! isset( $schedules['aaw_monthly'] ) ) {
		$schedules['aaw_monthly'] = array(
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => __( 'Once Monthly (AAW)', 'auto-article-writer' ),
		);
	}
	if ( ! isset( $schedules['aaw_every_run_check'] ) ) {
		// Master ticker: checks every 15 min which categories are actually due.
		$schedules['aaw_every_run_check'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 Minutes (AAW master check)', 'auto-article-writer' ),
		);
	}
	return $schedules;
} );

/**
 * Boot the plugin.
 */
function aaw_init_plugin() {
	// Core services.
	new AAW_Scheduler();

	// Admin only.
	if ( is_admin() ) {
		new AAW_Admin_Menu();
	}
}
add_action( 'plugins_loaded', 'aaw_init_plugin' );