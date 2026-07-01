<?php
if ( ! defined( 'ABSPATH' ) ) exit;
$s = get_option( 'aaw_settings', array() );
$users = get_users( array( 'capability' => 'publish_posts' ) );
?>
<div class="wrap aaw-wrap">
	<h1>Auto Article Writer — Settings</h1>

	<?php if ( isset( $_GET['saved'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>
	<?php endif; ?>

	<form method="post" action="<?php echo admin_url( 'admin-post.php' ); ?>">
		<?php wp_nonce_field( 'aaw_save_settings' ); ?>
		<input type="hidden" name="action" value="aaw_save_settings" />

		<div class="aaw-card">
			<h2>AI Providers</h2>
			<p>
				<label><strong>Content generation provider</strong></label><br>
				<select name="content_provider">
					<option value="gemini" <?php selected( $s['content_provider'] ?? '', 'gemini' ); ?>>Google Gemini (free tier available)</option>
					<option value="openai" <?php selected( $s['content_provider'] ?? '', 'openai' ); ?>>OpenAI ChatGPT</option>
				</select>
			</p>
			<p>
				<label><strong>Image generation provider</strong></label><br>
				<select name="image_provider">
					<option value="gemini" <?php selected( $s['image_provider'] ?? '', 'gemini' ); ?>>Google Gemini / Imagen</option>
					<option value="openai" <?php selected( $s['image_provider'] ?? '', 'openai' ); ?>>OpenAI DALL-E</option>
				</select>
			</p>

			<h3>Gemini</h3>
			<p><label>API Key</label><br>
			<input type="password" name="gemini_api_key" value="<?php echo esc_attr( $s['gemini_api_key'] ?? '' ); ?>" class="regular-text" placeholder="Get free key at aistudio.google.com/apikey" /></p>
			<p><label>Text model</label><br>
			<input type="text" name="gemini_text_model" value="<?php echo esc_attr( $s['gemini_text_model'] ?? 'gemini-2.5-flash' ); ?>" class="regular-text" />
			<small>Free-tier friendly: <code>gemini-2.5-flash</code> or <code>gemini-2.5-flash-lite</code> (higher RPM). Avoid <code>gemini-2.0-flash</code> — retired.</small></p>
			<p><label>Image model</label><br>
			<input type="text" name="gemini_image_model" value="<?php echo esc_attr( $s['gemini_image_model'] ?? 'imagen-3.0-generate-002' ); ?>" class="regular-text" /></p>

			<h3>OpenAI</h3>
			<p><label>API Key</label><br>
			<input type="password" name="openai_api_key" value="<?php echo esc_attr( $s['openai_api_key'] ?? '' ); ?>" class="regular-text" /></p>
			<p><label>Text model</label><br>
			<input type="text" name="openai_text_model" value="<?php echo esc_attr( $s['openai_text_model'] ?? 'gpt-4o-mini' ); ?>" class="regular-text" /></p>
			<p><label>Image model</label><br>
			<input type="text" name="openai_image_model" value="<?php echo esc_attr( $s['openai_image_model'] ?? 'dall-e-3' ); ?>" class="regular-text" /></p>

			<h3>Fallback Stock Image (optional)</h3>
			<p><label>Unsplash Access Key</label><br>
			<input type="password" name="unsplash_access_key" value="<?php echo esc_attr( $s['unsplash_access_key'] ?? '' ); ?>" class="regular-text" />
			<small>Used only if AI image generation fails.</small></p>
		</div>

		<div class="aaw-card">
			<h2>Publishing Defaults</h2>
			<p>
				<label><strong>Post status after generation</strong></label><br>
				<select name="default_post_status">
					<option value="draft" <?php selected( $s['default_post_status'] ?? '', 'draft' ); ?>>Draft (recommended — review before publishing)</option>
					<option value="pending" <?php selected( $s['default_post_status'] ?? '', 'pending' ); ?>>Pending Review</option>
					<option value="publish" <?php selected( $s['default_post_status'] ?? '', 'publish' ); ?>>Publish Immediately</option>
				</select>
			</p>

			<p>
				<label><strong>Author selection strategy</strong></label><br>
				<select name="author_strategy">
					<option value="fixed" <?php selected( $s['author_strategy'] ?? '', 'fixed' ); ?>>Fixed single author</option>
					<option value="round_robin" <?php selected( $s['author_strategy'] ?? '', 'round_robin' ); ?>>Round robin across pool</option>
					<option value="random" <?php selected( $s['author_strategy'] ?? '', 'random' ); ?>>Random from pool</option>
				</select>
			</p>

			<p>
				<label><strong>Default / fixed author</strong></label><br>
				<select name="default_author_id">
					<?php foreach ( $users as $u ) : ?>
						<option value="<?php echo esc_attr( $u->ID ); ?>" <?php selected( $s['default_author_id'] ?? 0, $u->ID ); ?>><?php echo esc_html( $u->display_name ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>

			<p>
				<label><strong>Author pool</strong> (for round robin / random)</label><br>
				<select name="author_pool[]" multiple size="5" style="min-width:250px;">
					<?php $pool = $s['author_pool'] ?? array(); ?>
					<?php foreach ( $users as $u ) : ?>
						<option value="<?php echo esc_attr( $u->ID ); ?>" <?php echo in_array( $u->ID, $pool ) ? 'selected' : ''; ?>><?php echo esc_html( $u->display_name ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>

			<p>
				<label><strong>Word count range</strong></label><br>
				Min <input type="number" name="min_word_count" value="<?php echo esc_attr( $s['min_word_count'] ?? 800 ); ?>" style="width:80px;" />
				Max <input type="number" name="max_word_count" value="<?php echo esc_attr( $s['max_word_count'] ?? 1200 ); ?>" style="width:80px;" />
			</p>

			<p>
				<label><strong>Duplicate title similarity threshold (%)</strong></label><br>
				<input type="number" name="duplicate_threshold" min="50" max="100" value="<?php echo esc_attr( $s['duplicate_threshold'] ?? 82 ); ?>" style="width:80px;" />
				<small>Higher = stricter matching required to flag as duplicate.</small>
			</p>

			<p>
				<label><strong>Delay between topics in a run (seconds)</strong></label><br>
				<input type="number" name="inter_request_delay" min="0" max="120" value="<?php echo esc_attr( $s['inter_request_delay'] ?? 8 ); ?>" style="width:80px;" />
				<small>Free-tier APIs allow only ~10-15 requests/minute. Spacing topics out avoids HTTP 429 rate-limit errors. If you still hit 429s, raise this. Rate-limited topics are automatically requeued for the next run, not lost.</small>
			</p>
		</div>

		<div class="aaw-card">
			<h2>Prompt Templates</h2>
			<p><label><strong>Article prompt</strong> — placeholders: <code>{topic}</code> <code>{category}</code> <code>{min_words}</code> <code>{max_words}</code></label><br>
			<textarea name="prompt_template" rows="10" class="large-text"><?php echo esc_textarea( $s['prompt_template'] ?? '' ); ?></textarea></p>

			<p><label><strong>Featured image prompt</strong> — placeholders: <code>{title}</code> <code>{excerpt}</code></label><br>
			<input type="text" name="image_prompt_template" value="<?php echo esc_attr( $s['image_prompt_template'] ?? '' ); ?>" class="large-text" /></p>
		</div>

		<p><button type="submit" class="button button-primary button-hero">Save Settings</button></p>
	</form>
</div>