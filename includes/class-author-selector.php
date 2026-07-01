<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class AAW_Author_Selector {

	public static function select_author( $category_id ) {
		$settings = get_option( 'aaw_settings', array() );

		// 1. Category-level override takes priority if set.
		$cat_settings = AAW_Category_Settings::get( $category_id );
		if ( ! empty( $cat_settings->default_author_id ) ) {
			return (int) $cat_settings->default_author_id;
		}

		$strategy = $settings['author_strategy'] ?? 'fixed';
		$pool     = ! empty( $settings['author_pool'] ) ? array_map( 'intval', $settings['author_pool'] ) : array();

		switch ( $strategy ) {
			case 'round_robin':
				if ( empty( $pool ) ) {
					break;
				}
				$last_index = (int) get_option( 'aaw_author_rr_index', -1 );
				$next_index = ( $last_index + 1 ) % count( $pool );
				update_option( 'aaw_author_rr_index', $next_index );
				return $pool[ $next_index ];

			case 'random':
				if ( empty( $pool ) ) {
					break;
				}
				return $pool[ array_rand( $pool ) ];

			case 'fixed':
			default:
				break;
		}

		return (int) ( $settings['default_author_id'] ?? 1 );
	}
}