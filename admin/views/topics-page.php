<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$categories = get_categories( array( 'hide_empty' => false ) );
$grouped    = AAW_Topic_Manager::get_all_grouped();
?>
<div class="wrap aaw-wrap">
	<h1>Topics by Category</h1>

	<?php if ( isset( $_GET['inserted'] ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php echo (int) $_GET['inserted']; ?> topic(s) added.
			<?php if ( ! empty( $_GET['skipped'] ) ) : ?>
				<?php echo (int) $_GET['skipped']; ?> duplicate(s) skipped.
			<?php endif; ?></p>
		</div>
	<?php endif; ?>
	<?php if ( isset( $_GET['csv_imported'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p>CSV imported successfully.</p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['deleted'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p>Topic deleted.</p></div>
	<?php endif; ?>

	<div class="aaw-columns">

		<div class="aaw-col aaw-col-add">
			<div class="aaw-card">
				<h2>Add Topics to a Category</h2>
				<form method="post" action="<?php echo admin_url( 'admin-post.php' ); ?>">
					<?php wp_nonce_field( 'aaw_save_topics' ); ?>
					<input type="hidden" name="action" value="aaw_save_topics" />

					<label for="aaw_category_id"><strong>Category</strong></label>
					<select name="category_id" id="aaw_category_id" required>
						<option value="">-- Select category --</option>
						<?php foreach ( $categories as $cat ) : ?>
							<option value="<?php echo esc_attr( $cat->term_id ); ?>"><?php echo esc_html( $cat->name ); ?></option>
						<?php endforeach; ?>
					</select>

					<label for="aaw_topics_bulk"><strong>Topics</strong> (one per line)</label>
					<textarea name="topics_bulk" id="aaw_topics_bulk" rows="8" placeholder="Best laptops for programmers in 2026
How AI is changing software development
Top 5 cybersecurity threats this year" required></textarea>

					<p><button type="submit" class="button button-primary">Save Topics</button></p>
				</form>
			</div>

			<div class="aaw-card">
				<h2>Bulk Import (CSV)</h2>
				<p>CSV format: two columns, header row <code>category,topic</code></p>
				<form method="post" action="<?php echo admin_url( 'admin-post.php' ); ?>" enctype="multipart/form-data">
					<?php wp_nonce_field( 'aaw_import_csv' ); ?>
					<input type="hidden" name="action" value="aaw_import_csv" />
					<input type="file" name="csv_file" accept=".csv" required />
					<p><label><input type="checkbox" name="allow_new_categories" checked /> Auto-create categories that don't exist</label></p>
					<p><button type="submit" class="button">Import CSV</button></p>
				</form>
			</div>
		</div>

		<div class="aaw-col aaw-col-list">
			<div class="aaw-card">
				<h2>Existing Topic Bank</h2>
				<?php if ( empty( $grouped ) ) : ?>
					<p>No topics added yet.</p>
				<?php else : ?>
					<?php foreach ( $grouped as $cat_id => $topics ) :
						$cat = get_term( $cat_id, 'category' );
						$cat_name = $cat && ! is_wp_error( $cat ) ? $cat->name : "Category #{$cat_id}";
						$pending_count = count( array_filter( $topics, fn( $t ) => 'pending' === $t->status ) );
					?>
						<details class="aaw-category-group" <?php echo $pending_count ? 'open' : ''; ?>>
							<summary><strong><?php echo esc_html( $cat_name ); ?></strong> — <?php echo count( $topics ); ?> topics (<?php echo $pending_count; ?> pending)</summary>
							<table class="widefat striped">
								<thead>
									<tr><th>Topic</th><th>Status</th><th>Post</th><th></th></tr>
								</thead>
								<tbody>
									<?php foreach ( $topics as $t ) : ?>
										<tr>
											<td><?php echo esc_html( $t->topic_text ); ?></td>
											<td><span class="aaw-badge aaw-badge-<?php echo esc_attr( $t->status ); ?>"><?php echo esc_html( ucfirst( $t->status ) ); ?></span>
												<?php if ( 'failed' === $t->status && $t->fail_reason ) : ?>
													<br><small><?php echo esc_html( $t->fail_reason ); ?></small>
												<?php endif; ?>
											</td>
											<td><?php if ( $t->generated_post_id ) : ?>
												<a href="<?php echo esc_url( get_edit_post_link( $t->generated_post_id ) ); ?>">Edit Post</a>
											<?php endif; ?></td>
											<td>
												<?php if ( 'pending' === $t->status ) : ?>
												<a class="aaw-delete-link" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=aaw_delete_topic&topic_id=' . $t->id ), 'aaw_delete_topic' ) ); ?>" onclick="return confirm('Delete this topic?');">Delete</a>
												<?php endif; ?>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</details>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
		</div>

	</div>
</div>