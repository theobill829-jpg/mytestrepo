<?php
/**
 * Data: settings, jobs, applications, notes and the 12-month clean-up.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function nhr_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'nhr_' . $name;
}

function nhr_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		'CREATE TABLE ' . nhr_table( 'jobs' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		title varchar(150) NOT NULL,
		duties text NOT NULL,
		requirements text NOT NULL,
		closes_on date DEFAULT NULL,
		closed tinyint(1) NOT NULL DEFAULT 0,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id)
		) $charset;"
	);
	dbDelta(
		'CREATE TABLE ' . nhr_table( 'applications' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		reference varchar(20) NOT NULL,
		job_id bigint(20) unsigned NOT NULL DEFAULT 0,
		job_title varchar(150) NOT NULL,
		name varchar(120) NOT NULL,
		phone varchar(40) NOT NULL,
		phone_key varchar(9) NOT NULL,
		email varchar(190) NOT NULL DEFAULT '',
		experience varchar(20) NOT NULL,
		message text NOT NULL,
		cv_file varchar(80) NOT NULL,
		cv_name varchar(190) NOT NULL,
		stage varchar(20) NOT NULL DEFAULT 'new',
		fingerprint char(40) NOT NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY reference (reference),
		KEY stage (stage),
		KEY job_id (job_id),
		KEY fingerprint (fingerprint),
		KEY created_at (created_at)
		) $charset;"
	);
	dbDelta(
		'CREATE TABLE ' . nhr_table( 'notes' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		application_id bigint(20) unsigned NOT NULL,
		user_name varchar(120) NOT NULL,
		note text NOT NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY application_id (application_id)
		) $charset;"
	);
}

/* -------------------------------------------------------------------------
 * Settings and fixed lists
 * ---------------------------------------------------------------------- */

function nhr_settings() {
	$booking = get_option( 'nb_settings', array() );
	$email   = is_array( $booking ) && ! empty( $booking['notify_email'] ) ? $booking['notify_email'] : get_option( 'admin_email' );
	return wp_parse_args(
		(array) get_option( 'nhr_settings', array() ),
		array(
			'notify_email' => $email,
			'keep_months'  => 12,
		)
	);
}

function nhr_stages() {
	return array(
		'new'         => 'New',
		'shortlisted' => 'Shortlisted',
		'interview'   => 'Interview',
		'hired'       => 'Hired',
		'rejected'    => 'Not selected',
	);
}

function nhr_experience_options() {
	return array(
		'none' => 'No work experience yet',
		'0-1'  => 'Less than 1 year',
		'1-3'  => '1 to 3 years',
		'3-5'  => '3 to 5 years',
		'5+'   => 'More than 5 years',
	);
}

function nhr_date( $ymd ) {
	return $ymd ? mysql2date( 'j F Y', $ymd ) : '';
}

/* -------------------------------------------------------------------------
 * Jobs
 * ---------------------------------------------------------------------- */

function nhr_get_job( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . nhr_table( 'jobs' ) . ' WHERE id = %d', $id ) );
}

/** Closing date is the last day people can apply, in the hotel's time zone. */
function nhr_job_is_open( $job ) {
	return $job && ! (int) $job->closed && ( ! $job->closes_on || $job->closes_on >= current_time( 'Y-m-d' ) );
}

function nhr_get_jobs( $open_only = false ) {
	global $wpdb;
	$jobs = $wpdb->get_results( 'SELECT * FROM ' . nhr_table( 'jobs' ) . ' ORDER BY id DESC' );
	return $open_only ? array_values( array_filter( $jobs, 'nhr_job_is_open' ) ) : $jobs;
}

/** @return int|WP_Error Job id. */
function nhr_save_job( $data, $id = 0 ) {
	global $wpdb;
	$title = trim( sanitize_text_field( $data['title'] ?? '' ) );
	$date  = trim( (string) ( $data['closes_on'] ?? '' ) );
	if ( '' === $title ) {
		return new WP_Error( 'nhr_job', 'Please give the job a title.' );
	}
	if ( '' !== $date ) {
		$d = DateTime::createFromFormat( '!Y-m-d', $date );
		if ( ! $d || $d->format( 'Y-m-d' ) !== $date ) {
			return new WP_Error( 'nhr_job', 'That closing date is not a real date.' );
		}
	}
	$row = array(
		'title'        => mb_substr( $title, 0, 150 ),
		'duties'       => sanitize_textarea_field( $data['duties'] ?? '' ),
		'requirements' => sanitize_textarea_field( $data['requirements'] ?? '' ),
		'closes_on'    => '' === $date ? null : $date,
	);
	if ( $id ) {
		$ok = $wpdb->update( nhr_table( 'jobs' ), $row, array( 'id' => $id ) );
	} else {
		$row['created_at'] = current_time( 'mysql' );
		$ok                = $wpdb->insert( nhr_table( 'jobs' ), $row );
		$id                = (int) $wpdb->insert_id;
	}
	return false === $ok ? new WP_Error( 'nhr_job', 'The job could not be saved. Please try again.' ) : (int) $id;
}

function nhr_set_job_closed( $id, $closed ) {
	global $wpdb;
	return false !== $wpdb->update( nhr_table( 'jobs' ), array( 'closed' => $closed ? 1 : 0 ), array( 'id' => $id ) );
}

/* -------------------------------------------------------------------------
 * Applications
 * ---------------------------------------------------------------------- */

/** Last nine digits, so 054 123 4567 and +233 54 123 4567 are the same phone. */
function nhr_phone_key( $phone ) {
	$digits = preg_replace( '/\D/', '', (string) $phone );
	return strlen( $digits ) >= 9 ? substr( $digits, -9 ) : '';
}

/** Number for wa.me links; local numbers are taken as Ghanaian. */
function nhr_wa_number( $phone ) {
	$digits = preg_replace( '/\D/', '', (string) $phone );
	if ( 0 === strpos( $digits, '00' ) ) {
		return substr( $digits, 2 );
	}
	if ( 10 === strlen( $digits ) && '0' === $digits[0] ) {
		return '233' . substr( $digits, 1 );
	}
	return 9 === strlen( $digits ) ? '233' . $digits : $digits;
}

/**
 * Check and store one application.
 *
 * @param int   $job_id 0 for a general application.
 * @param array $data   name, phone, email, experience, message (unslashed).
 * @param array $file   One entry of $_FILES.
 * @return array|WP_Error id, reference and new (false for a repeated tap). Error data lists messages by field.
 */
function nhr_apply( $job_id, $data, $file ) {
	global $wpdb;
	$title = 'General application';
	if ( $job_id ) {
		$job = nhr_get_job( $job_id );
		if ( ! nhr_job_is_open( $job ) ) {
			return new WP_Error( 'nhr_closed', 'Sorry, this job is no longer open, so your application was not sent.', array() );
		}
		$title = $job->title;
	}

	$name       = trim( sanitize_text_field( $data['name'] ?? '' ) );
	$phone      = trim( sanitize_text_field( $data['phone'] ?? '' ) );
	$email      = trim( (string) ( $data['email'] ?? '' ) );
	$experience = (string) ( $data['experience'] ?? '' );
	$message    = trim( sanitize_textarea_field( $data['message'] ?? '' ) );
	$errors     = array();

	if ( mb_strlen( $name ) < 2 || mb_strlen( $name ) > 120 ) {
		$errors['name'] = 'Please enter your full name.';
	}
	$digits = strlen( preg_replace( '/\D/', '', $phone ) );
	if ( $digits < 9 || $digits > 15 || strlen( $phone ) > 40 || ! preg_match( '/^[0-9+() .\/-]+$/', $phone ) ) {
		$errors['phone'] = 'Please enter one phone number we can call, for example 054 123 4567.';
	}
	if ( '' !== $email && ( ! is_email( $email ) || strlen( $email ) > 190 ) ) {
		$errors['email'] = 'This email address does not look right. Correct it, or leave it empty.';
	}
	if ( ! isset( nhr_experience_options()[ $experience ] ) ) {
		$errors['experience'] = 'Please choose your work experience.';
	}
	if ( mb_strlen( $message ) > 3000 ) {
		$errors['message'] = 'Please shorten your message to 3,000 characters.';
	}
	$ext = nhr_check_cv( $file );
	if ( is_wp_error( $ext ) ) {
		$errors['cv'] = $ext->get_error_message();
	}
	if ( $errors ) {
		return new WP_Error( 'nhr_fields', 'Please check the highlighted answers. Your application has not been sent yet.', $errors );
	}

	// A double tap on Send (or a refresh) sends exactly the same thing twice.
	$fingerprint = sha1( implode( '|', array( $job_id, $name, $phone, $email, $experience, $message, sha1_file( $file['tmp_name'] ) ) ) );
	$lock        = 'nhr_' . $fingerprint;
	$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) );
	$result = nhr_store_application( $fingerprint, compact( 'job_id', 'title', 'name', 'phone', 'email', 'experience', 'message' ), $file, $ext );
	$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	return $result;
}

function nhr_store_application( $fingerprint, $a, $file, $ext ) {
	global $wpdb;
	$table = nhr_table( 'applications' );
	$since = wp_date( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
	$same  = $wpdb->get_row( $wpdb->prepare( "SELECT id, reference FROM $table WHERE fingerprint = %s AND created_at > %s", $fingerprint, $since ) );
	if ( $same ) {
		return array(
			'id'        => (int) $same->id,
			'reference' => $same->reference,
			'new'       => false,
		);
	}

	$failed = new WP_Error( 'nhr_store', 'Sorry, something went wrong on our side and your application was not sent. Please try again, or call the hotel.', array() );
	$stored = nhr_save_cv( $file['tmp_name'], $ext );
	if ( ! $stored ) {
		return $failed;
	}
	$reference = 'NHJ-' . strtoupper( substr( bin2hex( random_bytes( 4 ) ), 0, 7 ) );
	$ok        = $wpdb->insert(
		$table,
		array(
			'reference'   => $reference,
			'job_id'      => $a['job_id'],
			'job_title'   => $a['title'],
			'name'        => $a['name'],
			'phone'       => $a['phone'],
			'phone_key'   => nhr_phone_key( $a['phone'] ),
			'email'       => $a['email'],
			'experience'  => $a['experience'],
			'message'     => $a['message'],
			'cv_file'     => $stored,
			'cv_name'     => mb_substr( sanitize_file_name( $file['name'] ), -190 ),
			'fingerprint' => $fingerprint,
			'created_at'  => current_time( 'mysql' ),
		)
	);
	if ( ! $ok ) {
		wp_delete_file( nhr_files_dir() . '/' . $stored );
		return $failed;
	}
	return array(
		'id'        => (int) $wpdb->insert_id,
		'reference' => $reference,
		'new'       => true,
	);
}

function nhr_get_application( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . nhr_table( 'applications' ) . ' WHERE id = %d', $id ) );
}

/** SQL conditions for the applicants list. $f: s, job ('' any, '0' general), stage. */
function nhr_where( $f, $with_stage = true ) {
	global $wpdb;
	$where = array( '1=1' );
	$s     = trim( (string) ( $f['s'] ?? '' ) );
	if ( '' !== $s ) {
		$like = '%' . $wpdb->esc_like( $s ) . '%';
		$sql  = $wpdb->prepare( 'name LIKE %s OR email LIKE %s OR phone LIKE %s OR reference LIKE %s', $like, $like, $like, $like );
		if ( nhr_phone_key( $s ) && preg_match( '/^[0-9+() .\/-]+$/', $s ) ) {
			$sql .= $wpdb->prepare( ' OR phone_key = %s', nhr_phone_key( $s ) );
		}
		$where[] = "($sql)";
	}
	if ( isset( $f['job'] ) && '' !== (string) $f['job'] ) {
		$where[] = $wpdb->prepare( 'job_id = %d', $f['job'] );
	}
	if ( $with_stage && ! empty( $f['stage'] ) ) {
		$where[] = $wpdb->prepare( 'stage = %s', $f['stage'] );
	}
	return implode( ' AND ', $where );
}

/** @return array total and rows. $per_page 0 returns everything. */
function nhr_find_applications( $f, $page = 1, $per_page = 25 ) {
	global $wpdb;
	$from  = 'FROM ' . nhr_table( 'applications' ) . ' WHERE ' . nhr_where( $f );
	$limit = $per_page ? $wpdb->prepare( ' LIMIT %d OFFSET %d', $per_page, ( max( 1, $page ) - 1 ) * $per_page ) : '';
	return array(
		'total' => (int) $wpdb->get_var( "SELECT COUNT(*) $from" ),
		'rows'  => $wpdb->get_results( "SELECT * $from ORDER BY id DESC$limit" ),
	);
}

/** Applicants in each stage, for the same search and job. */
function nhr_stage_counts( $f = array() ) {
	global $wpdb;
	$rows = $wpdb->get_results( 'SELECT stage, COUNT(*) AS n FROM ' . nhr_table( 'applications' ) . ' WHERE ' . nhr_where( $f, false ) . ' GROUP BY stage', OBJECT_K );
	$out  = array();
	foreach ( nhr_stages() as $key => $label ) {
		$out[ $key ] = isset( $rows[ $key ] ) ? (int) $rows[ $key ]->n : 0;
	}
	return $out;
}

function nhr_set_stage( $id, $stage ) {
	global $wpdb;
	if ( ! isset( nhr_stages()[ $stage ] ) ) {
		return false;
	}
	return false !== $wpdb->update( nhr_table( 'applications' ), array( 'stage' => $stage ), array( 'id' => $id ) );
}

function nhr_get_notes( $id ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . nhr_table( 'notes' ) . ' WHERE application_id = %d ORDER BY id DESC', $id ) );
}

function nhr_add_note( $id, $note, $user_id ) {
	global $wpdb;
	$note = trim( sanitize_textarea_field( $note ) );
	$user = get_userdata( $user_id );
	return '' !== $note && $wpdb->insert(
		nhr_table( 'notes' ),
		array(
			'application_id' => $id,
			'user_name'      => $user ? $user->display_name : '',
			'note'           => $note,
			'created_at'     => current_time( 'mysql' ),
		)
	);
}

/** Remove an application with its CV and notes. */
function nhr_delete_application( $id ) {
	global $wpdb;
	$app = nhr_get_application( $id );
	if ( ! $app ) {
		return false;
	}
	$path = nhr_cv_path( $app );
	if ( is_file( $path ) ) {
		wp_delete_file( $path );
		if ( is_file( $path ) ) {
			return false; // Keep the record, so the CV is not left behind unnoticed.
		}
	}
	$wpdb->delete( nhr_table( 'notes' ), array( 'application_id' => $id ) );
	return (bool) $wpdb->delete( nhr_table( 'applications' ), array( 'id' => $id ) );
}

add_action( 'nhr_daily_cleanup', 'nhr_cleanup' );
function nhr_cleanup() {
	global $wpdb;
	$months = (int) nhr_settings()['keep_months'];
	if ( $months < 1 ) {
		return;
	}
	$before = current_datetime()->modify( "-$months months" )->format( 'Y-m-d H:i:s' );
	$ids    = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . nhr_table( 'applications' ) . ' WHERE created_at < %s LIMIT 500', $before ) );
	array_map( 'nhr_delete_application', array_map( 'intval', $ids ) );
}

/** Excel runs cells that start with these signs as formulas; a leading quote keeps them as text. */
function nhr_csv_cell( $value ) {
	$value = (string) $value;
	return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
}
