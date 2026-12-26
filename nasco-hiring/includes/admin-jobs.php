<?php
/**
 * Jobs: the list, and adding, editing, closing and reopening a job.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function nhr_page_jobs() {
	// phpcs:disable WordPress.Security.NonceVerification
	$edit = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : null;
	// phpcs:enable
	echo '<div class="wrap nhr-admin">';
	if ( null !== $edit ) {
		nhr_job_form( $edit );
	} else {
		nhr_jobs_list();
	}
	echo '</div>';
}

function nhr_jobs_list() {
	?>
	<h1 class="wp-heading-inline">Jobs</h1>
	<a class="page-title-action" href="<?php echo esc_url( nhr_admin_url( 'nasco-hiring-jobs', array( 'edit' => 0 ) ) ); ?>">Add job</a>
	<a class="page-title-action" href="<?php echo esc_url( nhr_page_url() ); ?>" target="_blank" rel="noopener">See careers page</a>
	<hr class="wp-header-end">
	<?php nhr_show_message(); ?>
	<table class="wp-list-table widefat striped nhr-table">
		<thead><tr><th>Job</th><th>Closing date</th><th>Status</th><th>Applicants</th><th>Actions</th></tr></thead>
		<tbody>
		<?php
		$jobs = nhr_get_jobs();
		if ( ! $jobs ) {
			echo '<tr><td colspan="5">No jobs yet. Add one and it shows on the careers page straight away. Until then, people can send a general application.</td></tr>';
		}
		foreach ( $jobs as $job ) :
			$open = nhr_job_is_open( $job );
			$url  = nhr_admin_url( 'nasco-hiring-jobs', array( 'edit' => $job->id ) );
			?>
			<tr>
				<td><a class="row-title" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $job->title ); ?></a></td>
				<td data-label="Closing date"><?php echo esc_html( $job->closes_on ? nhr_date( $job->closes_on ) : 'None' ); ?></td>
				<td data-label="Status"><?php echo esc_html( $open ? 'Open' : ( (int) $job->closed ? 'Closed' : 'Closing date passed' ) ); ?></td>
				<td data-label="Applicants"><a href="<?php echo esc_url( nhr_admin_url( 'nasco-hiring', array( 'job' => $job->id ) ) ); ?>"><?php echo (int) array_sum( nhr_stage_counts( array( 'job' => $job->id ) ) ); ?></a></td>
				<td class="nhr-row-actions">
					<a href="<?php echo esc_url( $url ); ?>">Edit</a>
					<?php if ( $open || (int) $job->closed ) : ?>
						<?php nhr_form_open( 'nhr_job_status', 'nhr_job_status_' . $job->id ); ?>
							<input type="hidden" name="id" value="<?php echo (int) $job->id; ?>">
							<input type="hidden" name="closed" value="<?php echo $open ? 1 : 0; ?>">
							<button class="button-link"><?php echo $open ? 'Close' : 'Open again'; ?></button>
						</form>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

function nhr_job_form( $id ) {
	$job = $id ? nhr_get_job( $id ) : null;
	if ( $id && ! $job ) {
		echo '<h1>Job not found</h1>';
		return;
	}
	// Give back what was typed when saving did not work.
	$draft = get_transient( 'nhr_draft_' . get_current_user_id() );
	$error = '';
	if ( is_array( $draft ) ) {
		delete_transient( 'nhr_draft_' . get_current_user_id() );
		$error = $draft['error'];
		$job   = (object) $draft['data'];
	}
	?>
	<p><a href="<?php echo esc_url( nhr_admin_url( 'nasco-hiring-jobs' ) ); ?>">&larr; All jobs</a></p>
	<h1><?php echo $id ? 'Edit job' : 'Add job'; ?></h1>
	<?php
	if ( $error ) {
		echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
	}
	nhr_form_open( 'nhr_job', 'nhr_job_' . $id );
	?>
		<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="nhr-title">Job title</label></th><td><input type="text" id="nhr-title" name="title" class="regular-text" maxlength="150" required placeholder="e.g. Receptionist" value="<?php echo esc_attr( $job->title ?? '' ); ?>"></td></tr>
			<tr><th scope="row"><label for="nhr-duties">Duties</label></th><td><textarea id="nhr-duties" name="duties" rows="6" class="large-text"><?php echo esc_textarea( $job->duties ?? '' ); ?></textarea><p class="description">One per line. Each line becomes a bullet point.</p></td></tr>
			<tr><th scope="row"><label for="nhr-req">Requirements</label></th><td><textarea id="nhr-req" name="requirements" rows="6" class="large-text"><?php echo esc_textarea( $job->requirements ?? '' ); ?></textarea><p class="description">One per line.</p></td></tr>
			<tr><th scope="row"><label for="nhr-closes">Closing date</label></th><td><input type="date" id="nhr-closes" name="closes_on" value="<?php echo esc_attr( $job->closes_on ?? '' ); ?>"><p class="description">The last day people can apply. Leave empty to keep the job open until you close it.</p></td></tr>
		</table>
		<?php submit_button( 'Save job' ); ?>
	</form>
	<?php
}

add_action(
	'admin_post_nhr_job',
	function () {
		$id = absint( $_POST['id'] ?? 0 );
		nhr_guard( 'nhr_job_' . $id );
		$data = array();
		foreach ( array( 'title', 'duties', 'requirements', 'closes_on' ) as $key ) {
			$data[ $key ] = sanitize_textarea_field( wp_unslash( $_POST[ $key ] ?? '' ) );
		}
		$result = $id && ! nhr_get_job( $id ) ? new WP_Error( 'nhr_job', 'This job no longer exists.' ) : nhr_save_job( $data, $id );
		if ( is_wp_error( $result ) ) {
			set_transient(
				'nhr_draft_' . get_current_user_id(),
				array(
					'error' => $result->get_error_message(),
					'data'  => $data,
				),
				10 * MINUTE_IN_SECONDS
			);
			wp_safe_redirect( nhr_admin_url( 'nasco-hiring-jobs', array( 'edit' => $id ) ) );
			exit;
		}
		nhr_back( nhr_admin_url( 'nasco-hiring-jobs' ), 'job' );
	}
);

add_action(
	'admin_post_nhr_job_status',
	function () {
		$id = absint( $_POST['id'] ?? 0 );
		nhr_guard( 'nhr_job_status_' . $id );
		$closed = ! empty( $_POST['closed'] );
		nhr_back( nhr_admin_url( 'nasco-hiring-jobs' ), nhr_set_job_closed( $id, $closed ) ? ( $closed ? 'closed' : 'opened' ) : 'failed' );
	}
);
