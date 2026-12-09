<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Optional "Sign in with Google" for parents.
 *
 * Off by default. The site owner creates their own Google OAuth client and
 * enters its ID and secret under Settings > Chore Chart. Google sign-in never
 * creates accounts: it logs in the existing app user whose email matches the
 * Google account's verified email. Kids' accounts (linked to a kid) and guest
 * accounts can't use it; they keep using email and password or invite links.
 *
 * Flow (OpenID Connect authorization code flow with PKCE):
 *   1. ?sscc_google=start   stores state, nonce and PKCE verifier, then redirects to Google.
 *   2. ?sscc_google=callback checks state, swaps the code for an ID token
 *      server-to-server, checks the token's claims, then sets the app's own
 *      login cookie (sscc_set_auth_cookie), exactly like a password login.
 */

const SSCC_GOOGLE_AUTH_URL  = 'https://accounts.google.com/o/oauth2/v2/auth';
const SSCC_GOOGLE_TOKEN_URL = 'https://oauth2.googleapis.com/token';
const SSCC_GOOGLE_STATE_COOKIE = 'sscc_google_state';
const SSCC_GOOGLE_STATE_LIFETIME = 10 * MINUTE_IN_SECONDS;

/** Client ID and secret, or null when Google sign-in is off or not set up. */
function sscc_google_config() {
    $o = get_option( 'sscc_settings', [] );
    if ( empty( $o['google_enabled'] ) || empty( $o['google_client_id'] ) || empty( $o['google_client_secret'] ) ) {
        return null;
    }
    return [ 'client_id' => $o['google_client_id'], 'client_secret' => $o['google_client_secret'] ];
}

function sscc_google_enabled() {
    return sscc_google_config() !== null;
}

/** The redirect URI the site owner registers in Google Cloud Console. */
function sscc_google_redirect_uri() {
    return add_query_arg( 'sscc_google', 'callback', home_url( '/' ) );
}

/** Where the Google button sends the browser; $return is the page to come back to. */
function sscc_google_start_url( $return = '' ) {
    $args = [ 'sscc_google' => 'start' ];
    if ( $return !== '' ) $args['return'] = rawurlencode( $return );
    return add_query_arg( $args, home_url( '/' ) );
}

function sscc_base64url( $bin ) {
    return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' );
}

/** Decode the payload of a JWT without checking its signature (see sscc_google_check_claims). */
function sscc_jwt_payload( $jwt ) {
    $parts = explode( '.', (string) $jwt );
    if ( count( $parts ) !== 3 ) return null;
    $json = base64_decode( strtr( $parts[1], '-_', '+/' ), true );
    $data = $json === false ? null : json_decode( $json, true );
    return is_array( $data ) ? $data : null;
}

/**
 * Check an ID token's claims. The token came straight from Google's token
 * endpoint over TLS in exchange for our client secret, so OpenID Connect Core
 * 3.1.3.7 lets us skip the signature check; the claims still must match.
 * Returns the lower-cased verified email, or a WP_Error.
 */
function sscc_google_check_claims( $claims, $client_id, $nonce, $now = null ) {
    $now = $now === null ? time() : $now;
    if ( ! is_array( $claims ) ) return new WP_Error( 'sscc_google', 'bad_token' );
    if ( ! in_array( $claims['iss'] ?? '', [ 'https://accounts.google.com', 'accounts.google.com' ], true ) ) return new WP_Error( 'sscc_google', 'bad_token' );

    $aud = $claims['aud'] ?? '';
    if ( is_array( $aud ) ? ! in_array( $client_id, $aud, true ) : $aud !== $client_id ) return new WP_Error( 'sscc_google', 'bad_token' );
    if ( (int) ( $claims['exp'] ?? 0 ) < $now - 60 ) return new WP_Error( 'sscc_google', 'bad_token' );
    if ( ! is_string( $claims['nonce'] ?? null ) || ! hash_equals( (string) $nonce, $claims['nonce'] ) ) return new WP_Error( 'sscc_google', 'bad_token' );

    $verified = $claims['email_verified'] ?? false;
    $email    = strtolower( trim( (string) ( $claims['email'] ?? '' ) ) );
    if ( ( $verified !== true && $verified !== 'true' ) || ! is_email( $email ) ) return new WP_Error( 'sscc_google', 'unverified' );

    return $email;
}

add_action( 'init', 'sscc_google_route', 1 );
function sscc_google_route() {
    if ( ! isset( $_GET['sscc_google'] ) || wp_doing_ajax() ) return;
    $step = sanitize_key( wp_unslash( $_GET['sscc_google'] ) );
    if ( $step === 'start' ) sscc_google_start();
    if ( $step === 'callback' ) sscc_google_callback();
}

/** Send the browser back to the chart with a notice (see sscc_render_shortcode). */
function sscc_google_finish( $notice, $return = '' ) {
    $url = $return !== '' ? $return : sscc_chart_page_url();
    nocache_headers();
    wp_safe_redirect( add_query_arg( 'sscc_notice', $notice, remove_query_arg( [ 'sscc_notice', 'nocache' ], $url ) ) );
    exit;
}

function sscc_google_start() {
    $cfg    = sscc_google_config();
    $return = isset( $_GET['return'] ) ? esc_url_raw( wp_unslash( $_GET['return'] ) ) : '';
    $return = $return !== '' ? wp_validate_redirect( $return, '' ) : '';
    if ( ! $cfg ) sscc_google_finish( 'google_off', $return );

    if ( sscc_is_throttled( 'google_ip_' . sscc_client_ip(), 30 ) ) sscc_google_finish( 'google_throttled', $return );

    $state    = wp_generate_password( 32, false );
    $nonce    = wp_generate_password( 32, false );
    $verifier = wp_generate_password( 64, false );

    set_transient( 'sscc_gstate_' . hash( 'sha256', $state ), [
        'nonce'    => $nonce,
        'verifier' => $verifier,
        'return'   => $return,
    ], SSCC_GOOGLE_STATE_LIFETIME );

    // Binds the login to this browser, so a link with someone else's state can't be replayed here.
    if ( ! headers_sent() ) {
        setcookie( SSCC_GOOGLE_STATE_COOKIE, $state, sscc_cookie_options( time() + SSCC_GOOGLE_STATE_LIFETIME ) );
    }

    $url = add_query_arg( array_map( 'rawurlencode', [
        'client_id'             => $cfg['client_id'],
        'redirect_uri'          => sscc_google_redirect_uri(),
        'response_type'         => 'code',
        'scope'                 => 'openid email',
        'state'                 => $state,
        'nonce'                 => $nonce,
        'code_challenge'        => sscc_base64url( hash( 'sha256', $verifier, true ) ),
        'code_challenge_method' => 'S256',
        'prompt'                => 'select_account',
    ] ), SSCC_GOOGLE_AUTH_URL );

    nocache_headers();
    add_filter( 'allowed_redirect_hosts', 'sscc_google_allow_host' );
    wp_safe_redirect( $url );
    exit;
}

/** Lets wp_safe_redirect() send the browser to Google's sign-in page. */
function sscc_google_allow_host( $hosts ) {
    $hosts[] = 'accounts.google.com';
    return $hosts;
}

function sscc_google_callback() {
    global $wpdb;
    $cfg = sscc_google_config();

    $state  = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
    $cookie = isset( $_COOKIE[ SSCC_GOOGLE_STATE_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ SSCC_GOOGLE_STATE_COOKIE ] ) ) : '';
    if ( ! headers_sent() ) {
        setcookie( SSCC_GOOGLE_STATE_COOKIE, '', sscc_cookie_options( time() - YEAR_IN_SECONDS ) );
    }

    $key    = 'sscc_gstate_' . hash( 'sha256', $state );
    $saved  = $state !== '' ? get_transient( $key ) : false;
    if ( $saved ) delete_transient( $key ); // single use
    $return = is_array( $saved ) ? (string) $saved['return'] : '';

    if ( ! $cfg ) sscc_google_finish( 'google_off', $return );
    if ( ! is_array( $saved ) || $cookie === '' || ! hash_equals( $state, $cookie ) ) sscc_google_finish( 'google_failed', $return );
    if ( isset( $_GET['error'] ) ) sscc_google_finish( 'google_cancelled', $return ); // e.g. access_denied

    $ip_key = 'google_ip_' . sscc_client_ip();
    if ( sscc_is_throttled( $ip_key, 30 ) ) sscc_google_finish( 'google_throttled', $return );
    sscc_throttle_hit( $ip_key, 15 * MINUTE_IN_SECONDS );

    $code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
    if ( $code === '' ) sscc_google_finish( 'google_failed', $return );

    $res = wp_remote_post( SSCC_GOOGLE_TOKEN_URL, [
        'timeout' => 15,
        'body'    => [
            'code'          => $code,
            'client_id'     => $cfg['client_id'],
            'client_secret' => $cfg['client_secret'],
            'redirect_uri'  => sscc_google_redirect_uri(),
            'grant_type'    => 'authorization_code',
            'code_verifier' => $saved['verifier'],
        ],
    ] );
    $body = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
    if ( ! is_array( $body ) || empty( $body['id_token'] ) ) sscc_google_finish( 'google_failed', $return );

    $email = sscc_google_check_claims( sscc_jwt_payload( $body['id_token'] ), $cfg['client_id'], $saved['nonce'] );
    if ( is_wp_error( $email ) ) {
        sscc_google_finish( $email->get_error_message() === 'unverified' ? 'google_unverified' : 'google_failed', $return );
    }

    $user = $wpdb->get_row( $wpdb->prepare(
        "SELECT id, email, pass_hash FROM {$wpdb->prefix}sscc_users WHERE LOWER(email) = %s",
        $email
    ), ARRAY_A );
    if ( ! $user || sscc_is_guest_email( $user['email'] ) ) sscc_google_finish( 'google_no_account', $return );

    // Parents only: an account that is linked to a kid keeps using its password.
    $family = sscc_get_user_family( $user['id'] );
    if ( $family && $family['role'] !== 'admin' && $family['kid_id'] ) sscc_google_finish( 'google_kid_account', $return );

    sscc_throttle_clear( $ip_key );
    sscc_set_auth_cookie( $user );
    sscc_google_finish( 'google_signed_in', $return );
}
