<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$categories = get_categories( array( 'hide_empty' => false ) );
$users      = get_users( array( 'capability' => 'publish_posts' ) );
$edit_cat   = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : 0;
?>
<div class="wrap aaw-wrap">
	<h1>Schedule Status</h1>

	<?php if ( isset( $_GET['saved'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p>Schedule saved.</p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['ran'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p>Category run triggered manually.</p></div>
	<?php endif; ?>

	<div class="aaw-card">
		<table class="widefat striped">
			<thead>
				<tr>
					<th>Category</th>
					<th>Automation</th>
					<th>Frequency</th>
					<th>Pending Topics</th>
					<th>Last Run</th>
					<th>Next Run</th>
					<th>Status</th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $categories as $cat ) :
					$s = AAW_Category_Settings::get( $cat->term_id );
					$pending = AAW_Topic_Manager::count_pending( $cat->term_id );
					$enabled = ! empty( $s->automation_enabled );
				?>
					<tr>
						<td><strong><?php echo esc_html( $cat->name ); ?></strong></td>
						<td><?php echo $enabled ? '✅ On' : '⏸ Off'; ?></td>
						<td><?php echo esc_html( ucfirst( $s->frequency ) ); ?> (<?php echo (int) $s->posts_per_run; ?>/run)</td>
						<td><?php echo (int) $pending; ?></td>
						<td><?php echo $s->last_run_at ? esc_html( $s->last_run_at ) : '—'; ?></td>
						<td><?php echo $s->next_run_at ? esc_html( $s->next_run_at ) : '—'; ?></td>
						<td>
							<?php if ( ! $enabled ) : ?>
								<span class="aaw-badge">Disabled</span>
							<?php elseif ( 0 === $pending ) : ?>
								<span class="aaw-badge aaw-badge-failed">⚠️ No pending topics</span>
							<?php else : ?>
								<span class="aaw-badge aaw-badge-published">✅ Ready</span>
							<?php endif; ?>
						</td>
						<td>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=aaw-schedule&edit=' . $cat->term_id ) ); ?>">Edit</a>
							<?php if ( $pending > 0 ) : ?>
								| <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=aaw_run_now&category_id=' . $cat->term_id ), 'aaw_run_now' ) ); ?>" onclick="return confirm('Run this category now?');">Run Now</a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<?php if ( $edit_cat ) :
		$s = AAW_Category_Settings::get( $edit_cat );
		$cat = get_term( $edit_cat, 'category' );
	?>
	<div class="aaw-card">
		<h2>Edit Schedule: <?php echo esc_html( $cat->name ); ?></h2>
		<form method="post" action="<?php echo admin_url( 'admin-post.php' ); ?>">
			<?php wp_nonce_field( 'aaw_save_category_schedule' ); ?>
			<input type="hidden" name="action" value="aaw_save_category_schedule" />
			<input type="hidden" name="category_id" value="<?php echo esc_attr( $edit_cat ); ?>" />

			<p><label><input type="checkbox" name="automation_enabled" <?php checked( $s->automation_enabled, 1 ); ?> /> Enable automation for this category</label></p>

			<p>
				<label><strong>Frequency</strong></label><br>
				<select name="frequency">
					<?php foreach ( array( 'hourly' => 'Every Hour', 'daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly' ) as $val => $label ) : ?>
						<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $s->frequency, $val ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>

			<p>
				<label><strong>Posts per run</strong></label><br>
				<input type="number" name="posts_per_run" min="1" max="50" value="<?php echo esc_attr( $s->posts_per_run ); ?>" />
				<small>Capped automatically to however many pending topics actually exist — never invents extra topics.</small>
			</p>

			<p>
				<label><strong>Run time</strong> (for daily/weekly/monthly)</label><br>
				<input type="time" name="run_time" value="<?php echo esc_attr( $s->run_time ); ?>" />
			</p>

			<p>
				<label><strong>Run day</strong> (for weekly)</label><br>
				<select name="run_day">
					<?php foreach ( array( 'monday','tuesday','wednesday','thursday','friday','saturday','sunday' ) as $day ) : ?>
						<option value="<?php echo esc_attr( $day ); ?>" <?php selected( $s->run_day, $day ); ?>><?php echo esc_html( ucfirst( $day ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>

			<p>
				<label><strong>Default author for this category</strong> (optional override)</label><br>
				<select name="default_author_id">
					<option value="">-- Use global author strategy --</option>
					<?php foreach ( $users as $u ) : ?>
						<option value="<?php echo esc_attr( $u->ID ); ?>" <?php selected( $s->default_author_id, $u->ID ); ?>><?php echo esc_html( $u->display_name ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>

			<p><button type="submit" class="button button-primary">Save Schedule</button></p>
		</form>
	</div>
	<?php endif; ?>
</div>