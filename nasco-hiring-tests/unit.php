<?php
/* Run on a test site: wp eval-file nasco-hiring-tests/unit.php   (writes to that site's database) */
$fail = 0;
function t( $name, $ok ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { $fail++; } }
function tmpf( $bytes ) { $f = tempnam( sys_get_temp_dir(), 'nhr' ); file_put_contents( $f, $bytes ); return $f; }
function up( $name, $bytes, $err = 0 ) { return array( 'name' => $name, 'tmp_name' => tmpf( $bytes ), 'error' => $err, 'size' => strlen( $bytes ) ); }
global $wpdb;
foreach ( array( 'jobs', 'applications', 'notes' ) as $x ) { $wpdb->query( 'TRUNCATE ' . nhr_table( $x ) ); }

/* Jobs */
$today = current_time( 'Y-m-d' );
$open  = nhr_save_job( array( 'title' => 'Waiter', 'duties' => "Serve\nClean", 'requirements' => 'SHS', 'closes_on' => $today ) );
$past  = nhr_save_job( array( 'title' => 'Cook', 'closes_on' => '2020-01-01' ) );
$none  = nhr_save_job( array( 'title' => 'Porter', 'closes_on' => '' ) );
t( 'job open on its closing day', nhr_job_is_open( nhr_get_job( $open ) ) );
t( 'job shut after closing date', ! nhr_job_is_open( nhr_get_job( $past ) ) );
t( 'job without date stays open', nhr_job_is_open( nhr_get_job( $none ) ) );
t( 'only open jobs listed', 2 === count( nhr_get_jobs( true ) ) );
nhr_set_job_closed( $none, true );
t( 'closed job leaves list', 1 === count( nhr_get_jobs( true ) ) );
t( 'title required', is_wp_error( nhr_save_job( array( 'title' => ' ' ) ) ) );
t( 'impossible date refused', is_wp_error( nhr_save_job( array( 'title' => 'X', 'closes_on' => '2027-02-31' ) ) ) );
nhr_save_job( array( 'title' => 'Porter', 'closes_on' => '' ), $none );
t( 'editing keeps a job closed', ! nhr_job_is_open( nhr_get_job( $none ) ) );

/* CV checks */
$pdf = "%PDF-1.4\n%test\n";
t( 'pdf accepted', ! is_wp_error( nhr_check_cv( up( 'My CV.PDF', $pdf ) ) ) );
t( 'fake pdf refused', is_wp_error( nhr_check_cv( up( 'cv.pdf', 'MZ hello' ) ) ) );
t( 'fake jpg refused', is_wp_error( nhr_check_cv( up( 'cv.jpg', $pdf ) ) ) );
t( 'php refused', is_wp_error( nhr_check_cv( up( 'cv.php', '<?php echo 1;' ) ) ) );
t( 'html refused', is_wp_error( nhr_check_cv( up( 'cv.html', '<b>' ) ) ) );
t( 'zip named docx refused', is_wp_error( nhr_check_cv( up( 'cv.docx', "PK\x03\x04 nothing" ) ) ) );
t( 'missing file refused', is_wp_error( nhr_check_cv( array( 'name' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0 ) ) ) );
t( 'too big for php', 'nhr_cv_big' === nhr_check_cv( array( 'name' => 'a.pdf', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0 ) )->get_error_code() );
$im = imagecreatetruecolor( 5, 5 ); ob_start(); imagepng( $im ); $png = ob_get_clean(); ob_start(); imagejpeg( $im ); $jpg = ob_get_clean();
t( 'png accepted', ! is_wp_error( nhr_check_cv( up( 'cv.png', $png ) ) ) );
t( 'jpeg accepted', ! is_wp_error( nhr_check_cv( up( 'cv.jpeg', $jpg ) ) ) );
$z = tempnam( sys_get_temp_dir(), 'z' ); $za = new ZipArchive(); $za->open( $z, ZipArchive::OVERWRITE ); $za->addFromString( 'word/document.xml', '<x/>' ); $za->close();
t( 'docx accepted', ! is_wp_error( nhr_check_cv( up( 'cv.docx', file_get_contents( $z ) ) ) ) );
t( 'doc accepted', ! is_wp_error( nhr_check_cv( up( 'cv.doc', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1xxxx" ) ) ) );
t( 'cv folder outside web root', 0 !== strpos( wp_normalize_path( nhr_files_dir() ), wp_normalize_path( ABSPATH ) ) );

/* Applications */
$form = array( 'name' => "Ama O'Neil", 'phone' => '054 123 4567', 'email' => 'ama@example.com', 'experience' => '1-3', 'message' => 'Hello' );
$a = nhr_apply( $open, $form, up( 'cv.pdf', $pdf ) );
$row = nhr_get_application( is_array( $a ) ? $a['id'] : 0 );
t( 'application stored', $row && "Ama O'Neil" === $row->name && 'new' === $row->stage && 'Waiter' === $row->job_title );
t( 'cv file on disk', $row && is_file( nhr_cv_path( $row ) ) );
$b = nhr_apply( $open, $form, up( 'cv.pdf', $pdf ) );
t( 'double tap gives one application', $b['id'] === $a['id'] && false === $b['new'] );
$c = nhr_apply( $open, $form, up( 'cv.pdf', $pdf . 'corrected' ) );
t( 'corrected cv is a new application', $c['id'] !== $a['id'] );
$e = nhr_apply( $past, $form, up( 'cv.pdf', $pdf ) );
t( 'closed job refused', is_wp_error( $e ) && 'nhr_closed' === $e->get_error_code() );
t( 'unknown job refused', is_wp_error( nhr_apply( 9999, $form, up( 'cv.pdf', $pdf ) ) ) );
$bad = nhr_apply( 0, array( 'name' => '', 'phone' => '12', 'email' => 'nope', 'experience' => 'zz' ), array() );
t( 'every bad field reported', is_wp_error( $bad ) && array( 'name', 'phone', 'email', 'experience', 'cv' ) === array_keys( $bad->get_error_data() ) );
$g = nhr_apply( 0, array( 'name' => 'Kofi', 'phone' => '+233 20 111 2222', 'email' => '', 'experience' => 'none' ), up( 'cv.pdf', $pdf ) );
t( 'general application without email', is_array( $g ) && 'General application' === nhr_get_application( $g['id'] )->job_title );

/* Search, stages, notes */
t( 'search by phone in another format', 2 === nhr_find_applications( array( 's' => '+233541234567' ) )['total'] );
t( 'search by name', 1 === nhr_find_applications( array( 's' => 'kofi' ) )['total'] );
t( 'percent sign is plain text in search', 0 === nhr_find_applications( array( 's' => '%' ) )['total'] );
t( 'filter general', 1 === nhr_find_applications( array( 'job' => '0' ) )['total'] );
t( 'filter job', 2 === nhr_find_applications( array( 'job' => (string) $open ) )['total'] );
t( 'stage change', nhr_set_stage( $a['id'], 'interview' ) && 1 === nhr_find_applications( array( 'stage' => 'interview' ) )['total'] );
t( 'unknown stage refused', ! nhr_set_stage( $a['id'], 'boss' ) );
t( 'stage names', array( 'New', 'Shortlisted', 'Interview', 'Hired', 'Not selected' ) === array_values( nhr_stages() ) );
nhr_add_note( $a['id'], 'Good', 1 );
t( 'note saved', 1 === count( nhr_get_notes( $a['id'] ) ) );

/* Small helpers */
t( 'whatsapp local', '233541234567' === nhr_wa_number( '054 123 4567' ) );
t( 'whatsapp international', '233201112222' === nhr_wa_number( '+233 20 111 2222' ) );
t( 'whatsapp 00', '447700900123' === nhr_wa_number( '0044 7700 900123' ) );
t( 'excel formula neutralised', "'=1+1" === nhr_csv_cell( '=1+1' ) && "'+233" === nhr_csv_cell( '+233' ) && 'Ama' === nhr_csv_cell( 'Ama' ) );

/* Retention */
$path = nhr_cv_path( $row );
$wpdb->update( nhr_table( 'applications' ), array( 'created_at' => gmdate( 'Y-m-d H:i:s', strtotime( '-13 months' ) ) ), array( 'id' => $a['id'] ) );
update_option( 'nhr_settings', array( 'keep_months' => 0 ) ); nhr_cleanup();
t( 'keep forever keeps', (bool) nhr_get_application( $a['id'] ) );
update_option( 'nhr_settings', array( 'keep_months' => 12 ) ); nhr_cleanup();
t( 'old application, cv and notes removed', ! nhr_get_application( $a['id'] ) && ! is_file( $path ) && ! nhr_get_notes( $a['id'] ) );
t( 'recent application kept', (bool) nhr_get_application( $c['id'] ) );

/* Access */
$u = get_user_by( 'login', 'hr_unit' ); $uid = $u ? $u->ID : wp_insert_user( array( 'user_login' => 'hr_unit', 'user_pass' => wp_generate_password(), 'role' => 'nasco_hiring' ) );
t( 'hiring role can hire', user_can( $uid, NHR_CAP ) );
t( 'hiring role cannot edit site', ! user_can( $uid, 'edit_posts' ) && ! user_can( $uid, 'edit_pages' ) && ! user_can( $uid, 'manage_options' ) && ! user_can( $uid, 'upload_files' ) );
t( 'administrator can hire', user_can( 1, NHR_CAP ) );
if ( ! function_exists( 'nb_is_staff' ) ) { function nb_is_staff( $user ) { return $user && ( user_can( $user, 'edit_posts' ) || user_can( $user, 'manage_options' ) ); } }
t( 'booking plugin sees hiring staff as staff', nb_is_staff( get_userdata( $uid ) ) );
$s = get_user_by( 'login', 'guest_unit' ); $sid = $s ? $s->ID : wp_insert_user( array( 'user_login' => 'guest_unit', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
t( 'guests are still guests', ! nb_is_staff( get_userdata( $sid ) ) && ! user_can( $sid, NHR_CAP ) );
echo $fail ? "\n$fail FAILED\n" : "\nALL PASSED\n";
exit( $fail ? 1 : 0 );
