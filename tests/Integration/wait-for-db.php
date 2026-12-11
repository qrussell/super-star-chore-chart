<?php
/**
 * Wait (up to a minute) until the test database accepts connections. CI starts
 * the database service alongside the job, and it may still be starting.
 *
 * @package SuperStarChoreChart
 */

$sscc_host = getenv( 'WP_TESTS_DB_HOST' ) ? getenv( 'WP_TESTS_DB_HOST' ) : '127.0.0.1';
$sscc_user = getenv( 'WP_TESTS_DB_USER' ) ? getenv( 'WP_TESTS_DB_USER' ) : 'root';
$sscc_pass = getenv( 'WP_TESTS_DB_PASS' ) ? getenv( 'WP_TESTS_DB_PASS' ) : '';

mysqli_report( MYSQLI_REPORT_OFF );
for ( $sscc_i = 0; $sscc_i < 60; $sscc_i++ ) {
	$sscc_db = @mysqli_connect( $sscc_host, $sscc_user, $sscc_pass );
	if ( $sscc_db ) {
		echo "Database is ready.\n";
		exit( 0 );
	}
	sleep( 1 );
}
fwrite( STDERR, "The database at $sscc_host did not answer within a minute.\n" );
exit( 1 );
