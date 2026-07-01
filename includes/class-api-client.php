<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class AAW_Api_Client {

	/**
	 * POST JSON to an endpoint with retry/backoff.
	 *
	 * @return array|WP_Error Decoded JSON body, or WP_Error.
	 */
	public static function post_json( $url, array $headers, array $body, $max_retries = 3, $timeout = 90 ) {
		$attempt = 0;
		$last_error = null;

		while ( $attempt <= $max_retries ) {
			$response = wp_remote_post( $url, array(
				'headers' => array_merge( array( 'Content-Type' => 'application/json' ), $headers ),
				'body'    => wp_json_encode( $body ),
				'timeout' => $timeout,
			) );

			if ( is_wp_error( $response ) ) {
				$last_error = $response;
			} else {
				$code = wp_remote_retrieve_response_code( $response );
				$raw  = wp_remote_retrieve_body( $response );

				if ( $code >= 200 && $code < 300 ) {
					$decoded = json_decode( $raw, true );
					if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
						return new WP_Error( 'aaw_json_error', 'Invalid JSON response from API', array( 'raw' => $raw ) );
					}
					return $decoded;
				}

				if ( 429 === $code ) {
					// Rate limit / quota exhausted. Tag distinctly so callers can
					// requeue the topic instead of marking it permanently failed.
					$last_error = new WP_Error( 'aaw_rate_limited', "API rate limit hit (HTTP 429).", array( 'raw' => $raw ) );
				} elseif ( $code >= 500 ) {
					$last_error = new WP_Error( 'aaw_api_error', "API returned HTTP {$code}", array( 'raw' => $raw ) );
				} else {
					// Fail fast on 4xx auth/validation errors - retrying won't help.
					return new WP_Error( 'aaw_api_error', "API returned HTTP {$code}: {$raw}" );
				}
			}

			$attempt++;
			if ( $attempt <= $max_retries ) {
				// Longer backoff for rate limits (free-tier windows are ~60s): 15s, 30s, 60s.
				$wait = ( $last_error && 'aaw_rate_limited' === $last_error->get_error_code() )
					? 15 * pow( 2, $attempt - 1 )
					: pow( 2, $attempt );
				sleep( $wait );
			}
		}

		return $last_error ?: new WP_Error( 'aaw_unknown_error', 'Unknown API error' );
	}
}