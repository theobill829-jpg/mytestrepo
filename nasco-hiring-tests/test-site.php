<?php
/* Test site only (copy to wp-content/mu-plugins): keeps emails in a file, and copies Nasco Booking's staff rule. */
add_filter( 'pre_wp_mail', function ( $n, $a ) { file_put_contents( WP_CONTENT_DIR . '/mail.log', wp_json_encode( $a ) . "\n", FILE_APPEND ); return true; }, 10, 2 );
function nb_is_staff( $user ) { return $user && ( user_can( $user, 'edit_posts' ) || user_can( $user, 'manage_options' ) ); }
add_action( 'admin_init', function () {
	if ( ! wp_doing_ajax() && 'admin-post.php' !== $GLOBALS['pagenow'] && is_user_logged_in() && ! nb_is_staff( wp_get_current_user() ) ) { wp_safe_redirect( home_url( '/my-account/' ) ); exit; }
} );
