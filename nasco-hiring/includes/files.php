<?php
/**
 * CV files: checks, private storage and the permission-checked download.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NHR_CV_TYPES = array(
	'pdf'  => 'application/pdf',
	'doc'  => 'application/msword',
	'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
	'jpg'  => 'image/jpeg',
	'png'  => 'image/png',
);

function nhr_cv_max_bytes() {
	return min( 10 * MB_IN_BYTES, wp_max_upload_size() );
}

/**
 * Private folder beside the website folder, where no web address reaches it.
 * If the host does not allow that, a locked folder inside uploads. The choice is remembered.
 */
function nhr_files_dir() {
	$outside = dirname( untrailingslashit( ABSPATH ) ) . '/nasco-hiring-files';
	$inside  = wp_upload_dir( null, false )['basedir'] . '/nasco-hiring-files';
	$mode    = get_option( 'nhr_files_mode' );
	if ( ! $mode ) {
		$mode = wp_mkdir_p( $outside ) && wp_is_writable( $outside ) ? 'outside' : 'inside';
		update_option( 'nhr_files_mode', $mode );
	}
	$dir = 'outside' === $mode ? $outside : $inside;
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	if ( 'inside' === $mode && ! file_exists( $dir . '/.htaccess' ) ) {
		file_put_contents( $dir . '/.htaccess', "Require all denied\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	return $dir;
}

function nhr_cv_path( $app ) {
	return nhr_files_dir() . '/' . basename( $app->cv_file );
}

/** @return string|WP_Error File type (key of NHR_CV_TYPES), judged by the contents and not only the name. */
function nhr_check_cv( $file ) {
	$error   = isset( $file['error'] ) && is_int( $file['error'] ) ? $file['error'] : UPLOAD_ERR_NO_FILE;
	$too_big = new WP_Error( 'nhr_cv_big', sprintf( 'This file is too big. The limit is %s.', size_format( nhr_cv_max_bytes() ) ) );
	if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
		return $too_big;
	}
	if ( UPLOAD_ERR_NO_FILE === $error ) {
		return new WP_Error( 'nhr_cv_none', 'Please add your CV. A clear photo of a paper CV is fine.' );
	}
	if ( UPLOAD_ERR_OK !== $error || empty( $file['size'] ) || ! is_readable( $file['tmp_name'] ) ) {
		return new WP_Error( 'nhr_cv_upload', 'Your CV did not upload fully. Please choose it again.' );
	}
	if ( $file['size'] > nhr_cv_max_bytes() ) {
		return $too_big;
	}

	$ext  = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
	$ext  = 'jpeg' === $ext ? 'jpg' : $ext;
	$head = (string) file_get_contents( $file['tmp_name'], false, null, 0, 1024 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$ok   = false;
	if ( 'pdf' === $ext ) {
		$ok = false !== strpos( $head, '%PDF-' );
	} elseif ( 'doc' === $ext ) {
		$ok = 0 === strpos( $head, "\xD0\xCF\x11\xE0" );
	} elseif ( 'docx' === $ext ) {
		$zip = class_exists( 'ZipArchive' ) ? new ZipArchive() : null;
		$ok  = 0 === strpos( $head, "PK\x03\x04" );
		if ( $ok && $zip ) {
			$ok = true === $zip->open( $file['tmp_name'] ) && false !== $zip->locateName( 'word/document.xml' );
		}
	} elseif ( 'jpg' === $ext || 'png' === $ext ) {
		$info = @getimagesize( $file['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$ok   = $info && ( 'jpg' === $ext ? IMAGETYPE_JPEG : IMAGETYPE_PNG ) === $info[2];
	}
	return $ok ? $ext : new WP_Error( 'nhr_cv_type', 'We could not read this file. Please send a PDF, a Word document, or a JPG or PNG photo.' );
}

/** @return string Stored file name, or '' when it could not be saved. */
function nhr_save_cv( $tmp, $ext ) {
	$name = bin2hex( random_bytes( 16 ) ) . '.' . $ext;
	$path = nhr_files_dir() . '/' . $name;
	if ( ! @copy( $tmp, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return '';
	}
	chmod( $path, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $name;
}

add_action( 'admin_post_nhr_cv', 'nhr_send_cv' );
function nhr_send_cv() {
	$id = absint( $_GET['id'] ?? 0 );
	if ( ! current_user_can( NHR_CAP ) ) {
		wp_die( 'You do not have access to this file.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'nhr_cv_' . $id );
	$app  = nhr_get_application( $id );
	$path = $app ? nhr_cv_path( $app ) : '';
	if ( ! $app || ! is_file( $path ) ) {
		wp_die( 'This CV is no longer on the website.', '', array( 'response' => 404 ) );
	}
	$ext    = pathinfo( $path, PATHINFO_EXTENSION );
	$inline = in_array( $ext, array( 'pdf', 'jpg', 'png' ), true );
	$name   = sanitize_file_name( remove_accents( $app->name ) . ' CV ' . $app->reference ) . '.' . $ext;
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	nocache_headers();
	header( 'Content-Type: ' . NHR_CV_TYPES[ $ext ] );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . $name . '"' );
	header( 'Content-Length: ' . filesize( $path ) );
	readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}
