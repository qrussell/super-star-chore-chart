<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * App-user authentication helpers.
 *
 * Cookie format: base64( uid | expires | hmac )
 * The HMAC covers the user id, expiry, email and a fragment of the password
 * hash, so changing the password (or the email) signs out every device, and a
 * stolen cookie stops working after it expires.
 */

const SSCC_AUTH_COOKIE   = 'sscc_user_auth';
const SSCC_AUTH_LIFETIME = 30 * DAY_IN_SECONDS;

function sscc_auth_signature( $uid, $expires, $email, $pass_hash ) {
    $frag = substr( (string) $pass_hash, 8, 4 );
    return hash_hmac( 'sha256', $uid . '|' . $expires . '|' . strtolower( $email ) . '|' . $frag, wp_salt( 'auth' ) );
}

function sscc_cookie_options( $expires ) {
    return [
        'expires'  => $expires,
        'path'     => COOKIEPATH ? COOKIEPATH : '/',
        'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
        'secure'   => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

/**
 * Log an app user in on this browser. $user needs id, email and pass_hash.
 */
function sscc_set_auth_cookie( $user ) {
    $user    = (array) $user;
    $expires = time() + SSCC_AUTH_LIFETIME;
    $sig     = sscc_auth_signature( $user['id'], $expires, $user['email'], $user['pass_hash'] );
    $value   = base64_encode( (int) $user['id'] . '|' . $expires . '|' . $sig );

    if ( ! headers_sent() ) {
        setcookie( SSCC_AUTH_COOKIE, $value, sscc_cookie_options( $expires ) );
    }
    $_COOKIE[ SSCC_AUTH_COOKIE ] = $value; // visible to the rest of this request
}

function sscc_clear_auth_cookie() {
    if ( ! headers_sent() ) {
        setcookie( SSCC_AUTH_COOKIE, '', sscc_cookie_options( time() - YEAR_IN_SECONDS ) );
    }
    unset( $_COOKIE[ SSCC_AUTH_COOKIE ] );
}

/**
 * The logged-in app user as [ 'id' => int, 'email' => string ], or null.
 * Only these two fields are returned, because the result is sent to the browser.
 */
function sscc_get_auth_user() {
    static $cache = [];
    if ( empty( $_COOKIE[ SSCC_AUTH_COOKIE ] ) || ! is_string( $_COOKIE[ SSCC_AUTH_COOKIE ] ) ) return null;

    $raw = wp_unslash( $_COOKIE[ SSCC_AUTH_COOKIE ] );
    if ( array_key_exists( $raw, $cache ) ) return $cache[ $raw ];

    $cache[ $raw ] = null;
    $parts = explode( '|', (string) base64_decode( $raw, true ) );
    if ( count( $parts ) !== 3 ) return null;

    list( $uid, $expires, $sig ) = $parts;
    $uid     = (int) $uid;
    $expires = (int) $expires;
    if ( $uid <= 0 || $expires < time() ) return null;

    global $wpdb;
    $user = $wpdb->get_row( $wpdb->prepare(
        "SELECT id, email, pass_hash FROM {$wpdb->prefix}sscc_users WHERE id = %d",
        $uid
    ), ARRAY_A );
    if ( ! $user ) return null;

    if ( ! hash_equals( sscc_auth_signature( $user['id'], $expires, $user['email'], $user['pass_hash'] ), (string) $sig ) ) {
        return null;
    }

    $cache[ $raw ] = [ 'id' => (int) $user['id'], 'email' => $user['email'] ];
    return $cache[ $raw ];
}

// ── Throttling (brute-force protection) ─────────────────────────────────────

function sscc_client_ip() {
    // REMOTE_ADDR only: forwarded-for headers can be forged by the client.
    return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
}

function sscc_throttle_key( $key ) {
    return 'sscc_rl_' . md5( strtolower( $key ) );
}

function sscc_is_throttled( $key, $max ) {
    return (int) get_transient( sscc_throttle_key( $key ) ) >= $max;
}

function sscc_throttle_hit( $key, $window ) {
    $t = sscc_throttle_key( $key );
    set_transient( $t, (int) get_transient( $t ) + 1, $window );
}

function sscc_throttle_clear( $key ) {
    delete_transient( sscc_throttle_key( $key ) );
}

/**
 * Stop the request when any of the given [ key => max ] buckets is full.
 */
function sscc_enforce_throttle( array $buckets, $minutes ) {
    foreach ( $buckets as $key => $max ) {
        if ( sscc_is_throttled( $key, $max ) ) {
            wp_send_json_error( [ 'message' => sprintf( 'Too many attempts. Please wait %d minutes and try again.', $minutes ) ], 429 );
        }
    }
}

function sscc_record_failure( array $buckets, $window ) {
    foreach ( array_keys( $buckets ) as $key ) sscc_throttle_hit( $key, $window );
}

// ── Password reset tokens ───────────────────────────────────────────────────

const SSCC_RESET_LIFETIME = HOUR_IN_SECONDS;

function sscc_hash_reset_token( $token ) {
    return hash_hmac( 'sha256', (string) $token, wp_salt( 'auth' ) );
}

// ── Chart page URL ──────────────────────────────────────────────────────────

/**
 * Permalink of the first published page that holds [chore_chart].
 */
function sscc_chart_page_url() {
    static $url = null;
    if ( $url !== null ) return $url;

    $page = get_page_by_path( 'chore-chart' );
    if ( $page && $page->post_status === 'publish' && has_shortcode( $page->post_content, 'chore_chart' ) ) {
        return $url = get_permalink( $page->ID );
    }
    foreach ( get_pages() as $p ) {
        if ( has_shortcode( $p->post_content, 'chore_chart' ) ) {
            return $url = get_permalink( $p->ID );
        }
    }
    return $url = home_url( '/chore-chart/' );
}

function sscc_add_query_arg_url( $key, $value ) {
    return add_query_arg( $key, rawurlencode( $value ), sscc_chart_page_url() );
}
