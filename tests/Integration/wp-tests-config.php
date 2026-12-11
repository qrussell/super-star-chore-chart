<?php
/**
 * WordPress test suite configuration for the integration tests.
 *
 * The database comes from environment variables, so the same file works on a
 * laptop, in GitLab CI and in GitHub Actions. The tests empty the database's
 * tables: never point them at a database that holds anything you need.
 *
 *   WP_TESTS_DB_NAME  (default wordpress_test)
 *   WP_TESTS_DB_USER  (default root)
 *   WP_TESTS_DB_PASS  (default empty)
 *   WP_TESTS_DB_HOST  (default 127.0.0.1)
 *
 * @package SuperStarChoreChart
 */

$sscc_env = static function ( $name, $default ) {
	$value = getenv( $name );
	return false === $value ? $default : $value;
};

// WordPress itself, installed by Composer (johnpbloch/wordpress-core).
define( 'ABSPATH', dirname( __DIR__, 2 ) . '/vendor/johnpbloch/wordpress-core/' );

define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );

define( 'DB_NAME', $sscc_env( 'WP_TESTS_DB_NAME', 'wordpress_test' ) );
define( 'DB_USER', $sscc_env( 'WP_TESTS_DB_USER', 'root' ) );
define( 'DB_PASSWORD', $sscc_env( 'WP_TESTS_DB_PASS', '' ) );
define( 'DB_HOST', $sscc_env( 'WP_TESTS_DB_HOST', '127.0.0.1' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );

foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $sscc_key ) {
	define( $sscc_key, 'sscc-tests-' . $sscc_key );
}
