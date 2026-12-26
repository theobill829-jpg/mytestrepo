<?php
/**
 * Applicants: the list, one applicant's page, stage, notes, delete and the Excel download.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function nhr_filters() {
	$get = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification
	$str = function ( $key ) use ( $get ) {
		return is_string( $get[ $key ] ?? null ) ? sanitize_text_field( $get[ $key ] ) : '';
	};
	return array(
		's'     => $str( 's' ),
		'job'   => '' === $str( 'job' ) ? '' : (string) absint( $str( 'job' ) ),
		'stage' => isset( nhr_stages()[ $str( 'stage' ) ] ) ? $str( 'stage' ) : '',
	);
}

function nhr_page_applicants() {
	$id = absint( $_GET['id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( $id ) {
		nhr_page_applicant( $id );
		return;
	}
	$f       = nhr_filters();
	$counts  = nhr_stage_counts( $f );
	$page    = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$found   = nhr_find_applications( $f, $page );
	$keep    = array_filter( $f, 'strlen' );
	$exp     = nhr_experience_options();
	$stages  = nhr_stages();
	$no_tab  = array_diff_key( $keep, array( 'stage' => 1 ) );
	?>
	<div class="wrap nhr-admin">
		<h1 class="wp-heading-inline">Applicants</h1>
		<?php if ( $found['total'] ) : ?>
			<a class="page-title-action" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'nhr_export' ), $keep ), admin_url( 'admin-post.php' ) ), 'nhr_export' ) ); ?>">Download for Excel</a>
		<?php endif; ?>
		<hr class="wp-header-end">
		<?php nhr_show_message(); ?>
		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( nhr_admin_url( 'nasco-hiring', $no_tab ) ); ?>"<?php echo '' === $f['stage'] ? ' class="current" aria-current="page"' : ''; ?>>All <span class="count">(<?php echo (int) array_sum( $counts ); ?>)</span></a></li>
			<?php foreach ( $stages as $key => $label ) : ?>
				<li>| <a href="<?php echo esc_url( nhr_admin_url( 'nasco-hiring', array_merge( $no_tab, array( 'stage' => $key ) ) ) ); ?>"<?php echo $key === $f['stage'] ? ' class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?> <span class="count">(<?php echo (int) $counts[ $key ]; ?>)</span></a></li>
			<?php endforeach; ?>
		</ul>
		<form method="get" class="nhr-filter">
			<input type="hidden" name="page" value="nasco-hiring">
			<?php if ( $f['stage'] ) : ?>
				<input type="hidden" name="stage" value="<?php echo esc_attr( $f['stage'] ); ?>">
			<?php endif; ?>
			<label class="screen-reader-text" for="nhr-s">Search applicants</label>
			<input type="search" id="nhr-s" name="s" placeholder="Name, phone, email or reference" value="<?php echo esc_attr( $f['s'] ); ?>">
			<label class="screen-reader-text" for="nhr-job">Job</label>
			<select id="nhr-job" name="job">
				<option value="">All jobs</option>
				<option value="0"<?php selected( $f['job'], '0' ); ?>>General applications</option>
				<?php foreach ( nhr_get_jobs() as $job ) : ?>
					<option value="<?php echo (int) $job->id; ?>"<?php selected( $f['job'], (string) $job->id ); ?>><?php echo esc_html( $job->title . ( nhr_job_is_open( $job ) ? '' : ' (closed)' ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<button class="button">Search</button>
			<?php if ( $keep ) : ?>
				<a href="<?php echo esc_url( nhr_admin_url() ); ?>">Clear</a>
			<?php endif; ?>
		</form>
		<table class="wp-list-table widefat striped nhr-table">
			<thead><tr><th>Applicant</th><th>Job</th><th>Experience</th><th>Applied</th><th>Stage</th></tr></thead>
			<tbody>
			<?php if ( ! $found['rows'] ) : ?>
				<tr><td colspan="5">
				<?php if ( $keep ) : ?>
					No applicants match. <a href="<?php echo esc_url( nhr_admin_url() ); ?>">Show all applicants</a>
				<?php else : ?>
					No applications yet. They appear here as soon as someone applies on the <a href="<?php echo esc_url( nhr_page_url() ); ?>">careers page</a>.
				<?php endif; ?>
				</td></tr>
			<?php endif; ?>
			<?php foreach ( $found['rows'] as $app ) : ?>
				<tr>
					<td><a class="row-title" href="<?php echo esc_url( nhr_admin_url( 'nasco-hiring', array( 'id' => $app->id ) ) ); ?>"><?php echo esc_html( $app->name ); ?></a><br><?php echo esc_html( $app->phone ); ?></td>
					<td data-label="Job"><?php echo esc_html( $app->job_title ); ?></td>
					<td data-label="Experience"><?php echo esc_html( $exp[ $app->experience ] ?? '' ); ?></td>
					<td data-label="Applied"><?php echo esc_html( nhr_date( $app->created_at ) ); ?></td>
					<td data-label="Stage"><span class="nhr-stage nhr-stage-<?php echo esc_attr( $app->stage ); ?>"><?php echo esc_html( $stages[ $app->stage ] ?? '' ); ?></span></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%', nhr_admin_url( 'nasco-hiring', $keep ) ),
				'format'  => '',
				'current' => $page,
				'total'   => (int) ceil( $found['total'] / 25 ),
			)
		);
		echo $links ? '<div class="tablenav"><div class="tablenav-pages">' . $links . '</div></div>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput
		?>
	</div>
	<?php
}

function nhr_page_applicant( $id ) {
	$app = nhr_get_application( $id );
	echo '<div class="wrap nhr-admin"><p><a href="' . esc_url( nhr_admin_url() ) . '">&larr; All applicants</a></p>';
	if ( ! $app ) {
		echo '<h1>Applicant not found</h1><p>This application has been deleted.</p></div>';
		return;
	}
	$cv = wp_nonce_url( admin_url( 'admin-post.php?action=nhr_cv&id=' . $id ), 'nhr_cv_' . $id );
	?>
	<h1><?php echo esc_html( $app->name ); ?></h1>
	<?php nhr_show_message(); ?>
	<p class="nhr-sub"><?php echo esc_html( $app->job_title . ', applied ' . nhr_date( $app->created_at ) . ', reference ' . $app->reference ); ?></p>
	<p class="nhr-actions">
		<a class="button button-primary" href="<?php echo esc_url( $cv ); ?>" target="_blank" rel="noopener">Open CV</a>
		<a class="button" href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $app->phone ) ); ?>">Call</a>
		<a class="button" href="<?php echo esc_url( 'https://wa.me/' . nhr_wa_number( $app->phone ) ); ?>" target="_blank" rel="noopener">WhatsApp</a>
		<?php if ( $app->email ) : ?>
			<a class="button" href="<?php echo esc_url( 'mailto:' . $app->email ); ?>">Email</a>
		<?php endif; ?>
	</p>
	<div class="nhr-cols">
		<div class="nhr-panel">
			<h2>Application</h2>
			<dl>
				<dt>Phone</dt><dd><?php echo esc_html( $app->phone ); ?></dd>
				<dt>Email</dt><dd><?php echo esc_html( $app->email ? $app->email : 'Not given' ); ?></dd>
				<dt>Work experience</dt><dd><?php echo esc_html( nhr_experience_options()[ $app->experience ] ?? '' ); ?></dd>
				<dt>Why they want to work with us</dt><dd><?php echo $app->message ? nl2br( esc_html( $app->message ) ) : 'Nothing written'; ?></dd>
			</dl>
		</div>
		<div>
			<div class="nhr-panel">
				<h2>Stage</h2>
				<?php nhr_form_open( 'nhr_stage', 'nhr_stage_' . $id, 'class="nhr-stage-form"' ); ?>
					<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
					<label class="screen-reader-text" for="nhr-stage">Stage</label>
					<select id="nhr-stage" name="stage">
						<?php foreach ( nhr_stages() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"<?php selected( $app->stage, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<button class="button">Update stage</button>
				</form>
				<p class="description">The applicant is not told about stage changes.</p>
			</div>
			<div class="nhr-panel">
				<h2>Private notes</h2>
				<?php nhr_form_open( 'nhr_note', 'nhr_note_' . $id ); ?>
					<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
					<label class="screen-reader-text" for="nhr-note">New note</label>
					<textarea id="nhr-note" name="note" rows="3" class="widefat" required></textarea>
					<p><button class="button">Add note</button></p>
				</form>
				<?php foreach ( nhr_get_notes( $id ) as $note ) : ?>
					<div class="nhr-note"><p><?php echo nl2br( esc_html( $note->note ) ); ?></p><small><?php echo esc_html( $note->user_name . ', ' . mysql2date( 'j F Y, H:i', $note->created_at ) ); ?></small></div>
				<?php endforeach; ?>
			</div>
			<?php nhr_form_open( 'nhr_delete', 'nhr_delete_' . $id, 'onsubmit="return confirm(\'Delete this application, the CV and all notes? This cannot be undone.\')"' ); ?>
				<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
				<button class="button-link button-link-delete">Delete this application</button>
			</form>
		</div>
	</div>
	</div>
	<?php
}

add_action(
	'admin_post_nhr_stage',
	function () {
		$id = absint( $_POST['id'] ?? 0 );
		nhr_guard( 'nhr_stage_' . $id );
		$ok = nhr_get_application( $id ) && nhr_set_stage( $id, sanitize_key( $_POST['stage'] ?? '' ) );
		nhr_back( nhr_admin_url( 'nasco-hiring', array( 'id' => $id ) ), $ok ? 'stage' : 'failed' );
	}
);

add_action(
	'admin_post_nhr_note',
	function () {
		$id = absint( $_POST['id'] ?? 0 );
		nhr_guard( 'nhr_note_' . $id );
		$ok = nhr_get_application( $id ) && nhr_add_note( $id, (string) wp_unslash( $_POST['note'] ?? '' ), get_current_user_id() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		nhr_back( nhr_admin_url( 'nasco-hiring', array( 'id' => $id ) ), $ok ? 'note' : 'failed' );
	}
);

add_action(
	'admin_post_nhr_delete',
	function () {
		$id = absint( $_POST['id'] ?? 0 );
		nhr_guard( 'nhr_delete_' . $id );
		nhr_back( nhr_admin_url(), nhr_delete_application( $id ) ? 'deleted' : 'failed' );
	}
);

add_action(
	'admin_post_nhr_export',
	function () {
		nhr_guard( 'nhr_export' );
		$rows   = nhr_find_applications( nhr_filters(), 1, 0 )['rows'];
		$stages = nhr_stages();
		$exp    = nhr_experience_options();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="nasco-applicants-' . current_time( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- lets Excel read accents.
		fputcsv( $out, array( 'Reference', 'Applied', 'Name', 'Phone', 'Email', 'Job', 'Experience', 'Stage', 'Message' ), ',', '"', '' );
		foreach ( $rows as $a ) {
			fputcsv( $out, array_map( 'nhr_csv_cell', array( $a->reference, $a->created_at, $a->name, $a->phone, $a->email, $a->job_title, $exp[ $a->experience ] ?? '', $stages[ $a->stage ] ?? '', $a->message ) ), ',', '"', '' );
		}
		exit;
	}
);
