<?php
if ( ! defined( 'ABSPATH' ) ) exit;
$logs = AAW_Logger::get_recent( 100 );
?>
<div class="wrap aaw-wrap">
	<h1>Activity Log</h1>
	<div class="aaw-card">
		<table class="widefat striped">
			<thead>
				<tr><th>Time</th><th>Level</th><th>Category</th><th>Post</th><th>Message</th></tr>
			</thead>
			<tbody>
				<?php if ( empty( $logs ) ) : ?>
					<tr><td colspan="5">No activity yet.</td></tr>
				<?php endif; ?>
				<?php foreach ( $logs as $log ) :
					$cat = $log->category_id ? get_term( $log->category_id, 'category' ) : null;
				?>
					<tr>
						<td><?php echo esc_html( $log->created_at ); ?></td>
						<td><span class="aaw-badge aaw-badge-<?php echo esc_attr( $log->level ); ?>"><?php echo esc_html( ucfirst( $log->level ) ); ?></span></td>
						<td><?php echo $cat && ! is_wp_error( $cat ) ? esc_html( $cat->name ) : '—'; ?></td>
						<td><?php if ( $log->post_id ) : ?><a href="<?php echo esc_url( get_edit_post_link( $log->post_id ) ); ?>">#<?php echo (int) $log->post_id; ?></a><?php else : ?>—<?php endif; ?></td>
						<td><?php echo esc_html( $log->message ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>