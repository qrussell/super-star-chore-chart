<?php
if ( ! defined( "ABSPATH" ) ) exit; // only runs under tests/bootstrap.php
use PHPUnit\Framework\TestCase;

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) define( 'MINUTE_IN_SECONDS', 60 );
if ( ! function_exists( 'add_action' ) ) { function add_action() {} }
if ( ! function_exists( 'is_email' ) ) { function is_email( $e ) { return (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); } }
if ( ! class_exists( 'WP_Error' ) ) {
    class WP_Error {
        private $msg;
        public function __construct( $code = '', $msg = '' ) { $this->msg = $msg; }
        public function get_error_message() { return $this->msg; }
    }
}
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $x ) { return $x instanceof WP_Error; } }
require_once dirname( __DIR__ ) . '/includes/google.php';

final class GoogleTest extends TestCase {

    private function claims( $over = [] ) {
        return array_merge( [
            'iss'            => 'https://accounts.google.com',
            'aud'            => 'client-1',
            'exp'            => 2000,
            'nonce'          => 'n0nce',
            'email'          => 'Parent@Example.com',
            'email_verified' => true,
        ], $over );
    }

    public function test_valid_token_gives_lowercased_email() {
        $this->assertSame( 'parent@example.com', sscc_google_check_claims( $this->claims(), 'client-1', 'n0nce', 1000 ) );
    }

    public function test_wrong_audience_issuer_nonce_or_expired_is_rejected() {
        foreach ( [ [ 'aud' => 'other' ], [ 'iss' => 'https://evil.example' ], [ 'nonce' => 'x' ], [ 'exp' => 100 ], [ 'nonce' => null ] ] as $bad ) {
            $r = sscc_google_check_claims( $this->claims( $bad ), 'client-1', 'n0nce', 1000 );
            $this->assertTrue( is_wp_error( $r ), json_encode( $bad ) );
            $this->assertSame( 'bad_token', $r->get_error_message() );
        }
    }

    public function test_unverified_email_is_rejected() {
        foreach ( [ [ 'email_verified' => false ], [ 'email_verified' => null ], [ 'email' => 'not-an-email' ] ] as $bad ) {
            $r = sscc_google_check_claims( $this->claims( $bad ), 'client-1', 'n0nce', 1000 );
            $this->assertSame( 'unverified', $r->get_error_message() );
        }
    }

    public function test_jwt_payload_decodes_base64url() {
        $payload = [ 'email' => 'a+b@example.com', 'x' => str_repeat( '?', 5 ) ];
        $jwt = 'h.' . sscc_base64url( json_encode( $payload ) ) . '.s';
        $this->assertSame( $payload, sscc_jwt_payload( $jwt ) );
        $this->assertNull( sscc_jwt_payload( 'not-a-jwt' ) );
    }
}
