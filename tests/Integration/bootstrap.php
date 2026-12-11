<?php
/**
 * Bootstrap for the integration tests: a real WordPress (the official test
 * suite from wp-phpunit/wp-phpunit) with the plugin loaded as an active plugin.
 *
 * Run with: composer test:integration (needs a MySQL or MariaDB database, see
 * tests/Integration/wp-tests-config.php and tests/README.md).
 *
 * @package SuperStarChoreChart
 */

$sscc_root = dirname( __DIR__, 2 );

if ( ! file_exists( $sscc_root . '/vendor/wp-phpunit/wp-phpunit/includes/functions.php' ) ) {
	fwrite( STDERR, "The WordPress test suite is missing. Run composer install first.\n" );
	exit( 1 );
}

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $sscc_root . '/vendor/yoast/phpunit-polyfills' );

require_once $sscc_root . '/vendor/wp-phpunit/wp-phpunit/includes/functions.php';

// A real theme for the tests, such as Divi (the integration-divi CI job installs
// it from the private test fixtures repository): SSCC_TEST_THEME=Divi.
$sscc_theme = getenv( 'SSCC_TEST_THEME' );
if ( $sscc_theme ) {
	$sscc_use_theme = static function () use ( $sscc_theme ) {
		return $sscc_theme;
	};
	tests_add_filter( 'pre_option_template', $sscc_use_theme );
	tests_add_filter( 'pre_option_stylesheet', $sscc_use_theme );
}

// Load the plugin as WordPress would. Its tables are created on plugins_loaded
// (sscc_maybe_upgrade), before the tests start.
tests_add_filter(
	'muplugins_loaded',
	static function () use ( $sscc_root ) {
		require $sscc_root . '/super-star-chore-chart.php';
	}
);

require $sscc_root . '/vendor/wp-phpunit/wp-phpunit/includes/bootstrap.php';

require_once __DIR__ . '/class-sscc-testcase.php';
