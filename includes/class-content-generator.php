<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class AAW_Content_Generator {

	protected $settings;

	public function __construct() {
		$this->settings = get_option( 'aaw_settings', array() );
	}

	/**
	 * Generate an article for a topic within a category.
	 *
	 * @return array|WP_Error { title, content_html, excerpt, meta_description, tags }
	 */
	public function generate( $topic_text, $category_name ) {
		$prompt = $this->build_prompt( $topic_text, $category_name );

		$provider = $this->settings['content_provider'] ?? 'gemini';

		$raw_text = ( 'openai' === $provider )
			? $this->call_openai( $prompt )
			: $this->call_gemini( $prompt );

		if ( is_wp_error( $raw_text ) ) {
			return $raw_text;
		}

		$parsed = $this->parse_json_response( $raw_text );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		return $parsed;
	}

	protected function build_prompt( $topic_text, $category_name ) {
		$template = $this->settings['prompt_template'] ?? '';
		$min      = $this->settings['min_word_count'] ?? 800;
		$max      = $this->settings['max_word_count'] ?? 1200;

		return str_replace(
			array( '{topic}', '{category}', '{min_words}', '{max_words}' ),
			array( $topic_text, $category_name, $min, $max ),
			$template
		);
	}

	protected function parse_json_response( $text ) {
		// Strip markdown code fences if the model added them despite instructions.
		$text = trim( $text );
		$text = preg_replace( '/^```(json)?/i', '', $text );
		$text = preg_replace( '/```$/', '', $text );
		$text = trim( $text );

		$data = json_decode( $text, true );

		if ( null === $data || ! isset( $data['title'], $data['content_html'] ) ) {
			return new WP_Error( 'aaw_parse_error', 'Could not parse article JSON from AI response.', array( 'raw' => $text ) );
		}

		return array(
			'title'             => wp_strip_all_tags( $data['title'] ),
			'content_html'      => wp_kses_post( $data['content_html'] ),
			'excerpt'           => isset( $data['excerpt'] ) ? wp_strip_all_tags( $data['excerpt'] ) : '',
			'meta_description'  => isset( $data['meta_description'] ) ? wp_strip_all_tags( $data['meta_description'] ) : '',
			'tags'              => isset( $data['tags'] ) && is_array( $data['tags'] ) ? array_map( 'sanitize_text_field', $data['tags'] ) : array(),
		);
	}

	/* -------------------- Gemini -------------------- */

	protected function call_gemini( $prompt ) {
		$api_key = $this->settings['gemini_api_key'] ?? '';
		$model   = $this->settings['gemini_text_model'] ?? 'gemini-2.0-flash';

		if ( empty( $api_key ) ) {
			return new WP_Error( 'aaw_no_key', 'Gemini API key is not configured.' );
		}

		$url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}";

		$body = array(
			'contents' => array(
				array( 'parts' => array( array( 'text' => $prompt ) ) ),
			),
			'generationConfig' => array(
				'temperature'      => 0.8,
				'responseMimeType' => 'application/json',
			),
		);

		$result = AAW_Api_Client::post_json( $url, array(), $body );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$text = $result['candidates'][0]['content']['parts'][0]['text'] ?? null;
		if ( ! $text ) {
			return new WP_Error( 'aaw_empty_response', 'Gemini returned an empty response.', $result );
		}

		return $text;
	}

	/* -------------------- OpenAI -------------------- */

	protected function call_openai( $prompt ) {
		$api_key = $this->settings['openai_api_key'] ?? '';
		$model   = $this->settings['openai_text_model'] ?? 'gpt-4o-mini';

		if ( empty( $api_key ) ) {
			return new WP_Error( 'aaw_no_key', 'OpenAI API key is not configured.' );
		}

		$url = 'https://api.openai.com/v1/chat/completions';

		$body = array(
			'model'           => $model,
			'messages'        => array(
				array( 'role' => 'system', 'content' => 'You are a professional blog article writer. Always respond with valid JSON only, no markdown fences.' ),
				array( 'role' => 'user', 'content' => $prompt ),
			),
			'temperature'     => 0.8,
			'response_format' => array( 'type' => 'json_object' ),
		);

		$result = AAW_Api_Client::post_json( $url, array( 'Authorization' => 'Bearer ' . $api_key ), $body );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$text = $result['choices'][0]['message']['content'] ?? null;
		if ( ! $text ) {
			return new WP_Error( 'aaw_empty_response', 'OpenAI returned an empty response.', $result );
		}

		return $text;
	}

	/**
	 * Secondary, lightweight call: generate a concise image prompt from title+excerpt.
	 */
	public function generate_image_prompt( $title, $excerpt ) {
		$template = $this->settings['image_prompt_template'] ?? 'A featured image for a blog article titled "{title}".';
		return str_replace( array( '{title}', '{excerpt}' ), array( $title, $excerpt ), $template );
	}
}