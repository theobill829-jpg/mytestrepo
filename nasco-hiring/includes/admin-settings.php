<?php
/**
 * Hiring settings, for administrators.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function nhr_page_settings() {
	$s = nhr_settings();
	?>
	<div class="wrap nhr-admin">
		<h1>Hiring settings</h1>
		<?php
		nhr_show_message();
		nhr_form_open( 'nhr_settings', 'nhr_settings' );
		?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="nhr-notify">Email for new applications</label></th><td><input type="email" id="nhr-notify" name="notify_email" class="regular-text" required value="<?php echo esc_attr( $s['notify_email'] ); ?>"></td></tr>
				<tr><th scope="row"><label for="nhr-keep">Delete applications after</label></th><td><input type="number" id="nhr-keep" name="keep_months" class="small-text" min="0" max="120" required value="<?php echo (int) $s['keep_months']; ?>"> months<p class="description">CVs and notes are deleted too, and cannot be brought back. A lower number removes older applications within a day. Use 0 to keep everything.</p></td></tr>
			</table>
			<?php submit_button( 'Save settings' ); ?>
		</form>
		<h2>Hiring logins</h2>
		<p>To give someone access to Hiring and nothing else on the website, <a href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>">add a user</a> and choose the role <strong>Hiring staff</strong>.</p>
	</div>
	<?php
}

add_action(
	'admin_post_nhr_settings',
	function () {
		nhr_guard( 'nhr_settings', 'manage_options' );
		$email = sanitize_email( wp_unslash( $_POST['notify_email'] ?? '' ) );
		$keep  = wp_unslash( $_POST['keep_months'] ?? '' );
		if ( ! is_email( $email ) || ! is_string( $keep ) || ! ctype_digit( $keep ) || (int) $keep > 120 ) {
			nhr_back( nhr_admin_url( 'nasco-hiring-settings' ), 'failed' );
		}
		update_option(
			'nhr_settings',
			array(
				'notify_email' => $email,
				'keep_months'  => (int) $keep,
			)
		);
		nhr_back( nhr_admin_url( 'nasco-hiring-settings' ), 'settings' );
	}
);
