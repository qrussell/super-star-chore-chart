<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Login, registration, logout and password reset for app users.
 * Forms on the chart page send a `security` nonce (action sscc_auth_nonce).
 */

function sscc_check_auth_nonce() {
    if ( ! check_ajax_referer( 'sscc_auth_nonce', 'security', false ) ) {
        wp_send_json_error( [ 'message' => 'This page has expired. Please reload and try again.' ], 403 );
    }
}

/**
 * Handle Custom Email Registration
 */
function sscc_user_register() {
    global $wpdb;
    sscc_check_auth_nonce();

    $ip_key = 'register_ip_' . sscc_client_ip();
    sscc_enforce_throttle( [ $ip_key => 10 ], 60 );

    $email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
    $pass  = (string) wp_unslash( $_POST['password'] ?? '' );

    if ( ! is_email( $email ) || strlen( $pass ) < 6 ) {
        wp_send_json_error( [ 'message' => 'Please provide a valid email and a password of at least 6 characters.' ] );
    }

    sscc_throttle_hit( $ip_key, HOUR_IN_SECONDS );

    $exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sscc_users WHERE email = %s", $email ) );
    if ( $exists ) {
        wp_send_json_error( [ 'message' => 'Email already registered. Please log in.' ] );
    }

    $hash     = wp_hash_password( $pass );
    $inserted = $wpdb->insert( "{$wpdb->prefix}sscc_users", [
        'email'     => $email,
        'pass_hash' => $hash,
    ], [ '%s', '%s' ] );

    if ( ! $inserted ) {
        wp_send_json_error( [ 'message' => 'Failed to create account. Please try again.' ] );
    }

    sscc_set_auth_cookie( [ 'id' => $wpdb->insert_id, 'email' => $email, 'pass_hash' => $hash ] );
    wp_send_json_success();
}
add_action( 'wp_ajax_nopriv_sscc_user_register', 'sscc_user_register' );
add_action( 'wp_ajax_sscc_user_register', 'sscc_user_register' );

/**
 * Handle Custom Email Login
 */
function sscc_user_login() {
    global $wpdb;
    sscc_check_auth_nonce();

    $email   = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
    $pass    = (string) wp_unslash( $_POST['password'] ?? '' );
    $buckets = [ 'login_ip_' . sscc_client_ip() => 20, 'login_email_' . $email => 5 ];
    sscc_enforce_throttle( $buckets, 15 );

    $user = $wpdb->get_row( $wpdb->prepare( "SELECT id, email, pass_hash FROM {$wpdb->prefix}sscc_users WHERE email = %s", $email ), ARRAY_A );

    if ( ! $user || ! wp_check_password( $pass, $user['pass_hash'] ) ) {
        sscc_record_failure( $buckets, 15 * MINUTE_IN_SECONDS );
        wp_send_json_error( [ 'message' => 'Invalid email or password.' ] );
    }

    sscc_throttle_clear( 'login_email_' . $email );
    sscc_set_auth_cookie( $user );
    wp_send_json_success();
}
add_action( 'wp_ajax_nopriv_sscc_user_login', 'sscc_user_login' );
add_action( 'wp_ajax_sscc_user_login', 'sscc_user_login' );

/**
 * Handle Custom Logout
 */
function sscc_user_logout() {
    sscc_check_auth_nonce();
    sscc_clear_auth_cookie();
    wp_send_json_success();
}
add_action( 'wp_ajax_nopriv_sscc_user_logout', 'sscc_user_logout' );
add_action( 'wp_ajax_sscc_user_logout', 'sscc_user_logout' );

/**
 * Email a one-hour, single-use reset link. Only a hash of the token is stored.
 */
function sscc_forgot_password() {
    global $wpdb;
    sscc_check_auth_nonce();

    $email   = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
    $buckets = [ 'forgot_ip_' . sscc_client_ip() => 10, 'forgot_email_' . $email => 3 ];
    sscc_enforce_throttle( $buckets, 60 );
    if ( ! is_email( $email ) ) wp_send_json_error( [ 'message' => 'Invalid email address.' ] );
    sscc_record_failure( $buckets, HOUR_IN_SECONDS );

    $user = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sscc_users WHERE email = %s", $email ) );
    if ( $user ) {
        $token = wp_generate_password( 32, false );
        $wpdb->update( "{$wpdb->prefix}sscc_users", [
            'reset_token_hash' => sscc_hash_reset_token( $token ),
            'reset_expires'    => gmdate( 'Y-m-d H:i:s', time() + SSCC_RESET_LIFETIME ),
        ], [ 'id' => $user->id ], [ '%s', '%s' ], [ '%d' ] );

        $reset_link = sscc_add_query_arg_url( 'reset', $token );
        wp_mail(
            $email,
            'Chore Chart Password Reset',
            "You requested a password reset for your Chore Chart account.\n\n" .
            "Click here to set a new password. The link works once and expires in 1 hour:\n" . $reset_link .
            "\n\nIf you didn't ask for this, you can ignore this email."
        );
    }
    // Same answer whether or not the email exists.
    wp_send_json_success();
}
add_action( 'wp_ajax_nopriv_sscc_forgot_password', 'sscc_forgot_password' );
add_action( 'wp_ajax_sscc_forgot_password', 'sscc_forgot_password' );

function sscc_save_new_password() {
    global $wpdb;
    sscc_check_auth_nonce();

    $ip_key = 'reset_ip_' . sscc_client_ip();
    sscc_enforce_throttle( [ $ip_key => 10 ], 15 );

    $token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
    $pass  = (string) wp_unslash( $_POST['password'] ?? '' ); // not sanitized: must match what login compares
    if ( strlen( $pass ) < 6 ) wp_send_json_error( [ 'message' => 'Password must be at least 6 characters.' ] );

    $user = $token === '' ? null : $wpdb->get_row( $wpdb->prepare(
        "SELECT id, email, reset_token_hash FROM {$wpdb->prefix}sscc_users WHERE reset_token_hash = %s AND reset_expires > %s",
        sscc_hash_reset_token( $token ), gmdate( 'Y-m-d H:i:s' )
    ), ARRAY_A );

    if ( ! $user || ! hash_equals( $user['reset_token_hash'], sscc_hash_reset_token( $token ) ) ) {
        sscc_throttle_hit( $ip_key, 15 * MINUTE_IN_SECONDS );
        wp_send_json_error( [ 'message' => 'Invalid or expired link. Please request a new password reset.' ] );
    }

    $hash = wp_hash_password( $pass );
    $wpdb->update( "{$wpdb->prefix}sscc_users",
        [ 'pass_hash' => $hash, 'reset_token_hash' => null, 'reset_expires' => null ],
        [ 'id' => $user['id'] ]
    );

    // The new password hash signs out every other device; log in this one.
    sscc_set_auth_cookie( [ 'id' => $user['id'], 'email' => $user['email'], 'pass_hash' => $hash ] );
    wp_send_json_success();
}
add_action( 'wp_ajax_nopriv_sscc_save_new_password', 'sscc_save_new_password' );
add_action( 'wp_ajax_sscc_save_new_password', 'sscc_save_new_password' );
