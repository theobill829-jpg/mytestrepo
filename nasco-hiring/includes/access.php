<?php
/**
 * Who may see applicants: administrators, and "Hiring staff" accounts that can do nothing else.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function nhr_install_role() {
	add_role(
		'nasco_hiring',
		'Hiring staff',
		array(
			'read'  => true,
			NHR_CAP => true,
		)
	);
	$admin = get_role( 'administrator' );
	if ( $admin ) {
		$admin->add_cap( NHR_CAP );
	}
}

function nhr_is_hiring_only( $user ) {
	return $user instanceof WP_User && $user->has_cap( NHR_CAP ) && ! $user->has_cap( 'edit_posts' );
}

/**
 * Nasco Booking counts only people who can edit posts as staff. Everyone else is sent out of
 * wp-admin to My Account, and may come in through the guest sign-in, past the WordPress password
 * and two-step check. Hiring staff are staff, so its nb_is_staff() question alone gets a yes.
 * Nothing else sees the extra permission.
 */
add_filter(
	'user_has_cap',
	function ( $all, $caps, $args ) {
		if ( empty( $all[ NHR_CAP ] ) || ! empty( $all['edit_posts'] ) || 'edit_posts' !== ( $args[0] ?? '' ) ) {
			return $all;
		}
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 12 ) as $call ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			if ( 'nb_is_staff' === $call['function'] ) {
				$all['edit_posts'] = true;
				break;
			}
		}
		return $all;
	},
	10,
	3
);

/** Hiring staff land on the applicants list, and see only Hiring and their own profile. */
add_filter(
	'login_redirect',
	function ( $to, $requested, $user ) {
		return nhr_is_hiring_only( $user ) && ( ! $requested || untrailingslashit( $requested ) === untrailingslashit( admin_url() ) ) ? admin_url( 'admin.php?page=nasco-hiring' ) : $to;
	},
	50,
	3
);

add_action(
	'load-index.php',
	function () {
		if ( nhr_is_hiring_only( wp_get_current_user() ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=nasco-hiring' ) );
			exit;
		}
	}
);

add_action(
	'admin_menu',
	function () {
		if ( ! nhr_is_hiring_only( wp_get_current_user() ) ) {
			return;
		}
		foreach ( (array) $GLOBALS['menu'] as $item ) {
			if ( ! in_array( $item[2], array( 'nasco-hiring', 'profile.php' ), true ) ) {
				remove_menu_page( $item[2] );
			}
		}
	},
	9999
);
