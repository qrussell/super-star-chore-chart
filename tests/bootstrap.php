<?php
/**
 * Minimal WordPress stand-ins so the pure functions in includes/chart.php can be
 * tested without a WordPress install.
 */
if ( PHP_SAPI !== 'cli' ) exit;

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['sscc_test_tz'] = 'UTC';

function wp_timezone() { return new DateTimeZone( $GLOBALS['sscc_test_tz'] ); }
function wp_rand() { return mt_rand(); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }

require_once dirname( __DIR__ ) . '/includes/chart.php';
