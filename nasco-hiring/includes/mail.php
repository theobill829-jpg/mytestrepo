<?php
/**
 * Emails: one to the hotel, one to the applicant. Sent with wp_mail, so they go through Nasco Mail.
 * The hotel's email holds no CV or message, because emails are kept in inboxes and logs for years.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function nhr_send_emails( $id ) {
	$app = nhr_get_application( $id );
	if ( ! $app ) {
		return;
	}
	$to = nhr_settings()['notify_email'];
	if ( is_email( $to ) ) {
		wp_mail(
			$to,
			sprintf( 'New job application: %s (%s)', $app->name, $app->job_title ),
			"A new job application has arrived.\n\n"
			. "Name: {$app->name}\n"
			. "Job: {$app->job_title}\n"
			. "Phone: {$app->phone}\n"
			. "Reference: {$app->reference}\n\n"
			. "Read the CV and full application (you will need to log in):\n"
			. admin_url( 'admin.php?page=nasco-hiring&id=' . $app->id ) . "\n"
		);
	}
	if ( is_email( $app->email ) ) {
		$what = $app->job_id ? "for the job of {$app->job_title}" : 'for future jobs';
		wp_mail(
			$app->email,
			'We have received your application – Nasco Hotel',
			"Hello {$app->name},\n\n"
			. "Thank you for applying to Nasco Hotel, Koforidua. We have received your application {$what}.\n\n"
			. "Your reference is {$app->reference}.\n\n"
			. "We will call or email you if you are chosen for the next step.\n\n"
			. "Nasco Hotel, Koforidua\n"
		);
	}
}
