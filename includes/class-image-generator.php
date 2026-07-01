<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class AAW_Image_Generator {

	protected $settings;

	public function __construct() {
		$this->settings = get_option( 'aaw_settings', array() );
	}

	/**
	 * Generate an image and attach it to the given post as featured image.
	 *
	 * @return int|WP_Error Attachment ID or WP_Error.
	 */
	public function generate_and_attach( $image_prompt, $post_id, $filename_hint = 'featured-image' ) {
		$provider = $this->settings['image_provider'] ?? 'gemini';

		$image_bytes = ( 'openai' === $provider )
			? $this->call_openai_image( $image_prompt )
			: $this->call_gemini_image( $image_prompt );

		if ( is_wp_error( $image_bytes ) ) {
			return $image_bytes;
		}

		return $this->sideload_image( $image_bytes, $post_id, $filename_hint );
	}

	/* -------------------- Gemini / Imagen -------------------- */

	protected function call_gemini_image( $prompt ) {
		$api_key = $this->settings['gemini_api_key'] ?? '';
		$model   = $this->settings['gemini_image_model'] ?? 'imagen-3.0-generate-002';

		if ( empty( $api_key ) ) {
			return new WP_Error( 'aaw_no_key', 'Gemini API key is not configured.' );
		}

		$url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:predict?key={$api_key}";

		$body = array(
			'instances'  => array( array( 'prompt' => $prompt ) ),
			'parameters' => array( 'sampleCount' => 1 ),
		);

		$result = AAW_Api_Client::post_json( $url, array(), $body, 1, 120 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$b64 = $result['predictions'][0]['bytesBase64Encoded'] ?? null;
		if ( ! $b64 ) {
			return new WP_Error( 'aaw_image_empty', 'Gemini image API returned no image data.', $result );
		}

		return base64_decode( $b64 );
	}

	/* -------------------- OpenAI / DALL-E -------------------- */

	protected function call_openai_image( $prompt ) {
		$api_key = $this->settings['openai_api_key'] ?? '';
		$model   = $this->settings['openai_image_model'] ?? 'dall-e-3';

		if ( empty( $api_key ) ) {
			return new WP_Error( 'aaw_no_key', 'OpenAI API key is not configured.' );
		}

		$url = 'https://api.openai.com/v1/images/generations';

		$body = array(
			'model'  => $model,
			'prompt' => $prompt,
			'n'      => 1,
			'size'   => '1024x1024',
		);

		$result = AAW_Api_Client::post_json( $url, array( 'Authorization' => 'Bearer ' . $api_key ), $body, 1, 120 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$image_url = $result['data'][0]['url'] ?? null;
		if ( ! $image_url ) {
			return new WP_Error( 'aaw_image_empty', 'OpenAI image API returned no image URL.', $result );
		}

		$download = wp_remote_get( $image_url, array( 'timeout' => 60 ) );
		if ( is_wp_error( $download ) ) {
			return $download;
		}

		return wp_remote_retrieve_body( $download );
	}

	/* -------------------- Fallback: Unsplash stock photo -------------------- */

	public function fallback_stock_image( $query, $post_id, $filename_hint = 'featured-image' ) {
		$access_key = $this->settings['unsplash_access_key'] ?? '';
		if ( empty( $access_key ) ) {
			return new WP_Error( 'aaw_no_fallback', 'No Unsplash fallback key configured.' );
		}

		$url = 'https://api.unsplash.com/photos/random?query=' . rawurlencode( $query ) . '&orientation=landscape';
		$response = wp_remote_get( $url, array(
			'headers' => array( 'Authorization' => 'Client-ID ' . $access_key ),
			'timeout' => 30,
		) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$image_url = $data['urls']['regular'] ?? null;
		if ( ! $image_url ) {
			return new WP_Error( 'aaw_no_fallback_image', 'Unsplash returned no image.' );
		}

		$download = wp_remote_get( $image_url, array( 'timeout' => 60 ) );
		if ( is_wp_error( $download ) ) {
			return $download;
		}

		return $this->sideload_image( wp_remote_retrieve_body( $download ), $post_id, $filename_hint );
	}

	/* -------------------- Shared: sideload raw bytes into Media Library -------------------- */

	protected function sideload_image( $image_bytes, $post_id, $filename_hint ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		$upload_dir = wp_upload_dir();
		$filename   = sanitize_file_name( $filename_hint . '-' . time() . '.png' );
		$file_path  = trailingslashit( $upload_dir['path'] ) . $filename;

		file_put_contents( $file_path, $image_bytes );

		$file_array = array(
			'name'     => $filename,
			'tmp_name' => $file_path,
		);

		// media_handle_sideload expects an uploaded tmp file; since we wrote directly
		// to the uploads dir, insert it as an attachment directly instead.
		$filetype = wp_check_filetype( $filename, null );
		$attachment = array(
			'post_mime_type' => $filetype['type'],
			'post_title'     => sanitize_file_name( $filename_hint ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		$attach_id = wp_insert_attachment( $attachment, $file_path, $post_id );
		if ( is_wp_error( $attach_id ) ) {
			return $attach_id;
		}

		$attach_data = wp_generate_attachment_metadata( $attach_id, $file_path );
		wp_update_attachment_metadata( $attach_id, $attach_data );

		set_post_thumbnail( $post_id, $attach_id );

		return $attach_id;
	}
}