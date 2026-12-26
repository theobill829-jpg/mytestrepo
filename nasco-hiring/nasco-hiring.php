<?php
/**
 * Plugin Name: Nasco Hiring
 * Description: Careers page with online job applications, and a private Hiring section where the hotel manages jobs and applicants.
 * Version: 1.0.0
 * Author: Nasco Hotel
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: nasco-hiring
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NHR_VERSION', '1.0.0' );
define( 'NHR_DB_VERSION', '1' );
define( 'NHR_DIR', plugin_dir_path( __FILE__ ) );
define( 'NHR_URL', plugin_dir_url( __FILE__ ) );
define( 'NHR_CAP', 'nasco_hiring' );

require_once NHR_DIR . 'includes/core.php';
require_once NHR_DIR . 'includes/files.php';
require_once NHR_DIR . 'includes/access.php';
require_once NHR_DIR . 'includes/mail.php';
require_once NHR_DIR . 'includes/frontend.php';
if ( is_admin() ) {
	require_once NHR_DIR . 'includes/admin.php';
	require_once NHR_DIR . 'includes/admin-applicants.php';
	require_once NHR_DIR . 'includes/admin-jobs.php';
	require_once NHR_DIR . 'includes/admin-settings.php';
}

register_activation_hook( __FILE__, 'nhr_install' );
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'nhr_daily_cleanup' );
	}
);

/** Tables, role, careers page and daily clean-up. Safe to run again. */
function nhr_install() {
	nhr_install_tables();
	nhr_install_role();
	nhr_ensure_page();
	nhr_files_dir();
	if ( ! wp_next_scheduled( 'nhr_daily_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nhr_daily_cleanup' );
	}
	update_option( 'nhr_db_version', NHR_DB_VERSION );
}

add_action(
	'init',
	function () {
		if ( get_option( 'nhr_db_version' ) !== NHR_DB_VERSION ) {
			nhr_install();
		}
	}
);
