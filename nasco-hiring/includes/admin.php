<?php
/**
 * Hiring section of wp-admin: menu, shared helpers and messages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function nhr_admin_url( $page = 'nasco-hiring', $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
}

/** Permission and form check for every action that changes something. */
function nhr_guard( $action, $cap = NHR_CAP ) {
	if ( ! current_user_can( $cap ) ) {
		wp_die( 'You do not have access to this.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( $action );
}

function nhr_back( $url, $message ) {
	wp_safe_redirect( add_query_arg( 'nhr_msg', $message, $url ) );
	exit;
}

function nhr_form_open( $action, $nonce, $attrs = '' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $attrs . '><input type="hidden" name="action" value="' . esc_attr( $action ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
	wp_nonce_field( $nonce );
}

function nhr_show_message() {
	$messages = array(
		'stage'    => 'Stage updated.',
		'note'     => 'Note added.',
		'deleted'  => 'Application, CV and notes deleted.',
		'job'      => 'Job saved.',
		'closed'   => 'Job closed. It no longer shows on the careers page.',
		'opened'   => 'Job opened again.',
		'settings' => 'Settings saved.',
		'failed'   => 'That did not work, so nothing was changed. Please try again.',
	);
	$key = sanitize_key( $_GET['nhr_msg'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( isset( $messages[ $key ] ) ) {
		printf( '<div class="notice notice-%s"><p>%s</p></div>', 'failed' === $key ? 'error' : 'success', esc_html( $messages[ $key ] ) );
	}
}

add_action(
	'admin_menu',
	function () {
		$new   = current_user_can( NHR_CAP ) ? nhr_stage_counts()['new'] : 0;
		$badge = $new ? ' <span class="awaiting-mod">' . (int) $new . '</span>' : '';
		add_menu_page( 'Hiring', 'Hiring' . $badge, NHR_CAP, 'nasco-hiring', 'nhr_page_applicants', 'dashicons-groups', 28 );
		add_submenu_page( 'nasco-hiring', 'Applicants', 'Applicants', NHR_CAP, 'nasco-hiring', 'nhr_page_applicants' );
		add_submenu_page( 'nasco-hiring', 'Jobs', 'Jobs', NHR_CAP, 'nasco-hiring-jobs', 'nhr_page_jobs' );
		add_submenu_page( 'nasco-hiring', 'Hiring settings', 'Settings', 'manage_options', 'nasco-hiring-settings', 'nhr_page_settings' );
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( false !== strpos( $hook, 'nasco-hiring' ) ) {
			wp_enqueue_style( 'nasco-hiring-admin', NHR_URL . 'assets/admin.css', array(), NHR_VERSION );
		}
	}
);
