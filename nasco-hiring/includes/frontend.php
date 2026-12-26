<?php
/**
 * Careers page: open jobs, job details, the application form and the confirmation.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * The page itself
 * ---------------------------------------------------------------------- */

function nhr_ensure_page() {
	$id = (int) get_option( 'nhr_page_id' );
	if ( $id && get_post( $id ) ) {
		return;
	}
	$id = wp_insert_post(
		array(
			'post_title'     => 'Careers',
			'post_name'      => 'careers',
			'post_content'   => '[nasco_careers]',
			'post_status'    => 'publish',
			'post_type'      => 'page',
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		)
	);
	if ( $id && ! is_wp_error( $id ) ) {
		update_option( 'nhr_page_id', (int) $id );
		update_post_meta( $id, '_rp_description', 'Work at Nasco Hotel in Koforidua. See open jobs and apply online with your CV, from your phone or computer.' );
	}
}

function nhr_page_url( $args = array() ) {
	$url = get_permalink( (int) get_option( 'nhr_page_id' ) );
	return add_query_arg( $args, $url ? $url : home_url( '/careers/' ) );
}

function nhr_is_careers_page() {
	$id = (int) get_option( 'nhr_page_id' );
	return $id && is_page( $id );
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( nhr_is_careers_page() ) {
			wp_enqueue_style( 'nasco-hiring', NHR_URL . 'assets/hiring.css', array(), NHR_VERSION );
		}
	}
);

/* Careers link in the site's footer link rows: after the guides (0), before the legal row (1). */
add_action(
	'wp_footer',
	function () {
		if ( 'publish' !== get_post_status( (int) get_option( 'nhr_page_id' ) ) ) {
			return;
		}
		echo '<nav class="nasco-legal nasco-guides-links" aria-label="Careers"><a href="' . esc_url( nhr_page_url() ) . '">Careers at Nasco Hotel</a></nav>';
	},
	0
);

/* -------------------------------------------------------------------------
 * Receiving an application
 * ---------------------------------------------------------------------- */

/** What the form shows again after a problem. */
function nhr_form_state( $set = null ) {
	static $state = array(
		'error'  => '',
		'fields' => array(),
		'values' => array(),
	);
	if ( null !== $set ) {
		$state = array_merge( $state, $set );
	}
	return $state;
}

add_action( 'template_redirect', 'nhr_receive', 5 );
function nhr_receive() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! nhr_is_careers_page() ) {
		return;
	}
	nocache_headers();

	// When a file is over PHP's own limit, PHP throws the whole form away.
	if ( ! $_POST && ! empty( $_SERVER['CONTENT_LENGTH'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		nhr_form_state( array( 'error' => sprintf( 'Your CV file is too big, so nothing was sent. Please choose a file under %s and fill in the form again.', size_format( nhr_cv_max_bytes() ) ) ) );
		return;
	}

	// Visitors have no login to protect, so there is no nonce: a cached page would make it expire.
	$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! isset( $post['nhr_apply'] ) ) {
		return;
	}
	$values = array();
	foreach ( array( 'name', 'phone', 'email', 'experience', 'message' ) as $key ) {
		$raw            = $post[ 'nhr_' . $key ] ?? '';
		$values[ $key ] = is_string( $raw ) ? $raw : '';
	}
	nhr_form_state( array( 'values' => $values ) );

	if ( ! empty( $post['nhr_website'] ) ) { // Hidden box that only robots fill in.
		nhr_form_state( array( 'error' => 'Your application could not be sent. Please call the hotel.' ) );
		return;
	}
	$ip    = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	$key   = 'nhr_rl_' . md5( $ip );
	$count = (int) get_transient( $key );
	if ( $count >= 20 ) { // Generous, because many people share one address on mobile networks.
		nhr_form_state( array( 'error' => 'Too many applications have come from your connection. Please try again in an hour.' ) );
		return;
	}

	$job_id = is_string( $post['nhr_job'] ?? null ) ? absint( $post['nhr_job'] ) : 0;
	$file   = isset( $_FILES['nhr_cv'] ) && is_string( $_FILES['nhr_cv']['name'] ?? null ) ? $_FILES['nhr_cv'] : array(); // phpcs:ignore WordPress.Security
	$result = nhr_apply( $job_id, $values, $file );
	if ( is_wp_error( $result ) ) {
		nhr_form_state(
			array(
				'error'  => $result->get_error_message(),
				'fields' => (array) $result->get_error_data(),
			)
		);
		return;
	}
	if ( $result['new'] ) {
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		nhr_send_emails( $result['id'] );
	}
	wp_safe_redirect( nhr_page_url( array( 'applied' => $result['reference'] ) ) . '#nhr' );
	exit;
}

/* -------------------------------------------------------------------------
 * What visitors see
 * ---------------------------------------------------------------------- */

add_shortcode( 'nasco_careers', 'nhr_shortcode' );
function nhr_shortcode() {
	// phpcs:disable WordPress.Security.NonceVerification
	$get     = wp_unslash( $_GET );
	$applied = is_string( $get['applied'] ?? null ) ? $get['applied'] : '';
	$job_id  = is_string( $get['job'] ?? null ) ? absint( $get['job'] ) : 0;
	$general = 'general' === ( $get['apply'] ?? '' );
	// phpcs:enable
	ob_start();
	echo '<div class="nhr" id="nhr">';
	if ( preg_match( '/^NHJ-[0-9A-F]{7}$/', $applied ) ) {
		nhr_show_confirmation( $applied );
	} elseif ( $job_id ) {
		nhr_show_job( $job_id );
	} elseif ( $general ) {
		echo '<p class="nhr-back"><a href="' . esc_url( nhr_page_url() ) . '">&larr; All jobs</a></p>';
		echo '<h2>General application</h2><p>Send us your details and CV. If a job comes up that suits you, we will contact you.</p>';
		nhr_show_form( 0 );
	} else {
		nhr_show_jobs();
	}
	echo '</div>';
	return ob_get_clean();
}

function nhr_show_confirmation( $reference ) {
	?>
	<div class="nhr-done" role="status">
		<h2>Thank you. We have your application.</h2>
		<p>Your reference is <strong><?php echo esc_html( $reference ); ?></strong>. Please write it down.</p>
		<p>If you gave an email address, a confirmation is on its way to you. We will call or email you if you are chosen for the next step.</p>
	</div>
	<p><a href="<?php echo esc_url( nhr_page_url() ); ?>">Back to all jobs</a></p>
	<?php
}

function nhr_show_jobs() {
	$jobs = nhr_get_jobs( true );
	nhr_show_error();
	if ( ! $jobs ) {
		?>
		<h2>No open jobs right now</h2>
		<p>You can still send us your details and CV. If a job comes up that suits you, we will contact you.</p>
		<p><a class="nhr-btn" href="<?php echo esc_url( nhr_page_url( array( 'apply' => 'general' ) ) . '#nhr' ); ?>">Send a general application</a></p>
		<?php
		return;
	}
	echo '<p>Join the team that looks after our guests in Koforidua. Choose a job to read more and apply online. You do not need an account.</p><h2>Open jobs</h2><ul class="nhr-jobs">';
	foreach ( $jobs as $job ) {
		printf(
			'<li><a href="%s"><span class="nhr-job-title">%s</span><span class="nhr-job-date">%s</span><span class="nhr-job-go">View and apply</span></a></li>',
			esc_url( nhr_page_url( array( 'job' => $job->id ) ) . '#nhr' ),
			esc_html( $job->title ),
			esc_html( $job->closes_on ? 'Apply by ' . nhr_date( $job->closes_on ) : 'Open until filled' )
		);
	}
	echo '</ul>';
}

function nhr_show_job( $id ) {
	$job = nhr_get_job( $id );
	echo '<p class="nhr-back"><a href="' . esc_url( nhr_page_url() ) . '">&larr; All jobs</a></p>';
	if ( ! nhr_job_is_open( $job ) ) {
		if ( nhr_form_state()['error'] ) {
			nhr_show_error();
		} else {
			echo '<h2>This job is no longer open</h2>';
		}
		echo '<p>Please see <a href="' . esc_url( nhr_page_url() ) . '">the jobs that are open now</a>.</p>';
		return;
	}
	echo '<h2>' . esc_html( $job->title ) . '</h2>';
	echo '<p class="nhr-meta">' . esc_html( $job->closes_on ? 'Apply by ' . nhr_date( $job->closes_on ) : 'Open until filled' ) . '</p>';
	nhr_show_lines( 'What you will do', $job->duties );
	nhr_show_lines( 'What we ask for', $job->requirements );
	echo '<h3 class="nhr-apply-title">Apply for this job</h3>';
	nhr_show_form( (int) $job->id );
}

/** One line is a sentence; several lines become a list. */
function nhr_show_lines( $title, $text ) {
	$lines = array_filter( array_map( 'trim', preg_split( '/\R/', (string) $text ) ) );
	if ( ! $lines ) {
		return;
	}
	echo '<h3>' . esc_html( $title ) . '</h3>';
	if ( 1 === count( $lines ) ) {
		echo '<p>' . esc_html( reset( $lines ) ) . '</p>';
		return;
	}
	echo '<ul class="nhr-lines">';
	foreach ( $lines as $line ) {
		echo '<li>' . esc_html( preg_replace( '/^[-*•]\s*/u', '', $line ) ) . '</li>';
	}
	echo '</ul>';
}

function nhr_show_error() {
	$error = nhr_form_state()['error'];
	if ( $error ) {
		echo '<div class="nhr-error" id="nhr-error" role="alert" tabindex="-1">' . esc_html( $error ) . '</div>';
	}
}

function nhr_show_form( $job_id ) {
	$state = nhr_form_state();
	$v     = $state['values'];
	$e     = $state['fields'];
	if ( $e && empty( $e['cv'] ) ) {
		$e['cv'] = 'Please choose your CV again. Browsers do not keep the file.';
	}
	$months = (int) nhr_settings()['keep_months'];
	$max    = nhr_cv_max_bytes();
	$attr   = function ( $key ) use ( $e ) {
		return isset( $e[ $key ] ) ? ' aria-invalid="true" aria-describedby="nhr-' . $key . '-error"' : '';
	};
	$error  = function ( $key ) use ( $e ) {
		if ( isset( $e[ $key ] ) ) {
			echo '<span class="nhr-field-error" id="nhr-' . esc_attr( $key ) . '-error">' . esc_html( $e[ $key ] ) . '</span>';
		}
	};
	nhr_show_error();
	// phpcs:disable WordPress.Security.EscapeOutput -- $attr holds fixed text only.
	?>
	<form class="nhr-form" id="nhr-form" method="post" enctype="multipart/form-data" novalidate action="<?php echo esc_url( nhr_page_url( $job_id ? array( 'job' => $job_id ) : array( 'apply' => 'general' ) ) . '#nhr-error' ); ?>" data-max="<?php echo (int) $max; ?>">
		<input type="hidden" name="nhr_apply" value="1">
		<input type="hidden" name="nhr_job" value="<?php echo (int) $job_id; ?>">
		<p class="nhr-hp" aria-hidden="true"><label>Leave this empty <input type="text" name="nhr_website" tabindex="-1" autocomplete="off"></label></p>
		<div class="nhr-field">
			<label for="nhr-name">Full name</label>
			<input type="text" id="nhr-name" name="nhr_name" autocomplete="name" maxlength="120" required value="<?php echo esc_attr( $v['name'] ?? '' ); ?>"<?php echo $attr( 'name' ); ?>>
			<?php $error( 'name' ); ?>
		</div>
		<div class="nhr-field">
			<label for="nhr-phone">Phone number</label>
			<input type="tel" id="nhr-phone" name="nhr_phone" autocomplete="tel" maxlength="40" required value="<?php echo esc_attr( $v['phone'] ?? '' ); ?>"<?php echo $attr( 'phone' ); ?>>
			<?php $error( 'phone' ); ?>
		</div>
		<div class="nhr-field">
			<label for="nhr-email">Email <span class="nhr-opt">(if you have one)</span></label>
			<input type="email" id="nhr-email" name="nhr_email" autocomplete="email" maxlength="190" value="<?php echo esc_attr( $v['email'] ?? '' ); ?>"<?php echo $attr( 'email' ); ?>>
			<?php $error( 'email' ); ?>
		</div>
		<div class="nhr-field">
			<label for="nhr-experience">Work experience</label>
			<select id="nhr-experience" name="nhr_experience" required<?php echo $attr( 'experience' ); ?>>
				<option value="">Please choose</option>
				<?php foreach ( nhr_experience_options() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>"<?php selected( $v['experience'] ?? '', $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php $error( 'experience' ); ?>
		</div>
		<div class="nhr-field nhr-wide">
			<label for="nhr-message">Why would you like to work with us? <span class="nhr-opt">(optional)</span></label>
			<textarea id="nhr-message" name="nhr_message" rows="5" maxlength="3000"<?php echo $attr( 'message' ); ?>><?php echo esc_textarea( $v['message'] ?? '' ); ?></textarea>
			<?php $error( 'message' ); ?>
		</div>
		<div class="nhr-field nhr-wide">
			<label for="nhr-cv">Your CV</label>
			<input type="file" id="nhr-cv" name="nhr_cv" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" required<?php echo $attr( 'cv' ); ?>>
			<span class="nhr-hint">PDF, Word document, or a clear photo of a paper CV. Up to <?php echo esc_html( size_format( $max ) ); ?>.</span>
			<?php $error( 'cv' ); ?>
		</div>
		<div class="nhr-wide">
			<button type="submit" class="nhr-btn">Send application</button>
			<p class="nhr-hint">Only our hiring staff can see your details and CV. <?php echo $months ? esc_html( sprintf( 'We delete them after %s.', 1 === $months ? '1 month' : $months . ' months' ) ) : ''; ?> <a href="<?php echo esc_url( home_url( '/privacy/' ) ); ?>">Privacy Policy</a></p>
		</div>
	</form>
	<script>
	(function () {
		var form = document.getElementById('nhr-form'), cv = document.getElementById('nhr-cv'), btn = form.querySelector('button'), max = +form.dataset.max;
		var err = document.getElementById('nhr-error'); if (err) err.focus();
		function check() {
			var big = cv.files[0] && cv.files[0].size > max;
			cv.setCustomValidity(big ? 'This file is too big. The limit is ' + Math.floor(max / 1048576) + ' MB.' : '');
			return !big;
		}
		cv.addEventListener('change', function () { if (!check()) cv.reportValidity(); });
		form.addEventListener('submit', function (ev) {
			if (!check()) { ev.preventDefault(); cv.reportValidity(); return; }
			btn.disabled = true; btn.textContent = 'Sending…';
		});
		window.addEventListener('pageshow', function () { btn.disabled = false; btn.textContent = 'Send application'; });
	})();
	</script>
	<?php
	// phpcs:enable
}
