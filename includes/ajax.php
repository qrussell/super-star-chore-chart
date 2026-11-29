<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// ── Authentication Checks ───────────────────────────────────────────────────
function sscc_check_auth() {
    if ( ! check_ajax_referer( 'sscc_nonce', 'nonce', false ) ) {
        wp_send_json_error( [ 'message' => 'Invalid security token.', 'code' => 'bad_nonce' ], 403 );
    }
    $user = sscc_get_auth_user();
    if ( ! $user ) {
        wp_send_json_error( [ 'message' => 'You must be logged in to the Chore Chart.' ], 401 );
    }
    return $user['id'];
}

function sscc_check_family_auth() {
    $uid    = sscc_check_auth();
    $family = sscc_get_user_family( $uid );
    if ( ! $family ) {
        wp_send_json_error( [ 'message' => 'You are not in a family.' ], 403 );
    }
    return [ 'uid' => $uid, 'family' => $family ];
}

/**
 * Family admins (parents) manage the template, kids, archives, invites and the
 * family password. Plain members (people who joined through an invite link) can
 * tick boxes and edit personal tasks.
 */
function sscc_check_family_admin() {
    $ctx = sscc_check_family_auth();
    if ( $ctx['family']['role'] !== 'admin' ) {
        wp_send_json_error( [ 'message' => 'Only a family admin can do that.' ], 403 );
    }
    return $ctx;
}

function sscc_is_valid_family_password( $pass ) {
    return strlen( $pass ) >= 8;
}

// ── Register all actions for NOPRIV ─────────────────────────────────────────
// Auth is the app's own cookie, not a WordPress login, so every action is nopriv.
$sscc_actions = [
    'sscc_create_family', 'sscc_join_family',    'sscc_leave_family',
    'sscc_get_state',     'sscc_save_chart',      'sscc_save_defaults',
    'sscc_archive_week',  'sscc_get_archives',    'sscc_poll',
    'sscc_add_kid',       'sscc_remove_kid',      'sscc_rename_kid',
    'sscc_manifest',      'sscc_get_magic_link',  'sscc_get_archive_by_id',
    'sscc_change_family_password', 'sscc_toggle_check',
    'sscc_update_archive', 'sscc_make_current',
];
foreach ( $sscc_actions as $action ) {
    add_action( "wp_ajax_{$action}", "sscc_ajax_{$action}" );
    add_action( "wp_ajax_nopriv_{$action}", "sscc_ajax_{$action}" );
}

// ── Magic (Invite) Link ─────────────────────────────────────────────────────
function sscc_ajax_sscc_get_magic_link() {
    $ctx   = sscc_check_family_admin();
    $token = wp_generate_password( 32, false );
    set_transient( 'sscc_magic_' . $token, (int) $ctx['family']['id'], 7 * DAY_IN_SECONDS );
    wp_send_json_success( [ 'url' => sscc_add_query_arg_url( 'magic', $token ) ] );
}

// ── Create Family ───────────────────────────────────────────────────────────
function sscc_ajax_sscc_create_family() {
    global $wpdb;
    $uid = sscc_check_auth();
    if ( sscc_get_user_family( $uid ) ) wp_send_json_error( [ 'message' => 'You are already in a family. Leave it first.' ] );

    $name = sanitize_text_field( wp_unslash( $_POST['family_name'] ?? '' ) );
    $pass = sanitize_text_field( wp_unslash( $_POST['family_pass'] ?? '' ) );
    if ( strlen( $name ) < 2 || ! sscc_is_valid_family_password( $pass ) ) {
        wp_send_json_error( [ 'message' => 'Family name needs 2+ characters and the password 8+ characters.' ] );
    }

    $exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sscc_families WHERE family_name = %s", $name ) );
    if ( $exists ) wp_send_json_error( [ 'message' => 'That family name is already taken.' ] );

    $wpdb->insert( "{$wpdb->prefix}sscc_families", [ 'family_name' => $name, 'pass_hash' => wp_hash_password( $pass ), 'created_by' => $uid ], [ '%s', '%s', '%d' ] );
    $fid = (int) $wpdb->insert_id;
    if ( ! $fid ) wp_send_json_error( [ 'message' => 'Could not create the family. Please try again.' ] );

    $wpdb->insert( "{$wpdb->prefix}sscc_members", [ 'family_id' => $fid, 'user_id' => $uid, 'role' => 'admin' ], [ '%d', '%d', '%s' ] );
    sscc_seed_family( $fid, $uid );

    wp_send_json_success( [ 'family' => [ 'id' => $fid, 'name' => $name, 'role' => 'admin' ] ] );
}

// ── Join & Leave Family ─────────────────────────────────────────────────────
function sscc_ajax_sscc_join_family() {
    global $wpdb;
    $uid = sscc_check_auth();
    if ( sscc_get_user_family( $uid ) ) wp_send_json_error( [ 'message' => 'Leave your current family before joining another.' ] );

    $name    = sanitize_text_field( wp_unslash( $_POST['family_name'] ?? '' ) );
    $pass    = sanitize_text_field( wp_unslash( $_POST['family_pass'] ?? '' ) );
    $buckets = [ 'join_ip_' . sscc_client_ip() => 10, 'join_family_' . $name => 5 ];
    sscc_enforce_throttle( $buckets, 15 );

    $row = $wpdb->get_row( $wpdb->prepare( "SELECT id, pass_hash FROM {$wpdb->prefix}sscc_families WHERE family_name = %s", $name ) );
    if ( ! $row || ! wp_check_password( $pass, $row->pass_hash ) ) {
        sscc_record_failure( $buckets, 15 * MINUTE_IN_SECONDS );
        wp_send_json_error( [ 'message' => 'Family name or password is incorrect.' ] );
    }

    // Knowing the family password is what makes someone a parent, so they join as admin.
    $wpdb->insert( "{$wpdb->prefix}sscc_members", [ 'family_id' => $row->id, 'user_id' => $uid, 'role' => 'admin' ], [ '%d', '%d', '%s' ] );
    wp_send_json_success( [ 'family' => [ 'id' => (int) $row->id, 'name' => $name, 'role' => 'admin' ] ] );
}

function sscc_ajax_sscc_leave_family() {
    global $wpdb;
    $uid    = sscc_check_auth();
    $family = sscc_get_user_family( $uid );
    if ( ! $family ) wp_send_json_error( [ 'message' => 'Not in a family.' ] );
    $wpdb->delete( "{$wpdb->prefix}sscc_members", [ 'family_id' => $family['id'], 'user_id' => $uid ], [ '%d', '%d' ] );
    sscc_ensure_family_admin( $family['id'] ); // the last admin leaving promotes someone else
    wp_send_json_success( [] );
}

// ── State Handlers ──────────────────────────────────────────────────────────
function sscc_ajax_sscc_get_state() {
    $ctx  = sscc_check_family_auth();
    $fid  = $ctx['family']['id'];
    $week = sscc_get_chart_data( $fid, 'week_of' );
    $kids = sscc_get_chart_data( $fid, 'kids' );
    $defs = sscc_get_chart_data( $fid, 'defaults' );
    wp_send_json_success( [
        'weekOf'   => $week ? $week['data'] : sscc_monday_of_week(),
        'kids'     => $kids ? $kids['data'] : [],
        'defaults' => $defs ? $defs['data'] : sscc_default_categories(),
        'rev'      => $kids ? $kids['rev'] : 0,
        'family'   => $ctx['family'],
    ] );
}

/**
 * A plain member may only change checkmarks and personal tasks. Kids (which ones,
 * their names) come from the saved chart, and shared task details from the template.
 */
function sscc_restrict_member_kids( $incoming, $saved, $defs ) {
    $by_id = [];
    foreach ( $incoming as $k ) $by_id[ $k['id'] ] = $k;

    $shared = [];
    foreach ( $defs as $cat ) foreach ( $cat['tasks'] ?? [] as $t ) $shared[ $t['id'] ] = $t;

    $out = [];
    foreach ( $saved as $kid ) {
        $next = $kid;
        if ( isset( $by_id[ $kid['id'] ] ) ) {
            $next['categories'] = $by_id[ $kid['id'] ]['categories'];
            foreach ( $next['categories'] as &$cat ) {
                foreach ( $cat['tasks'] as &$t ) {
                    if ( $t['scope'] === 'shared' && isset( $shared[ $t['id'] ] ) ) {
                        foreach ( [ 'name', 'isPaid', 'amount', 'unit' ] as $f ) $t[ $f ] = $shared[ $t['id'] ][ $f ] ?? $t[ $f ];
                    }
                }
                unset( $t );
            }
            unset( $cat );
        }
        $out[] = $next;
    }
    return $out;
}

/**
 * Save the whole kids list (edit mode). The client sends the `base_rev` it last
 * loaded; if someone else saved since, the save is refused so it can't overwrite
 * their change, and the client reloads.
 */
function sscc_ajax_sscc_save_chart() {
    $ctx  = sscc_check_family_auth();
    $fid  = $ctx['family']['id'];
    $data = sscc_decode_json_field( wp_unslash( $_POST['kids'] ?? '' ) );
    if ( $data === null ) wp_send_json_error( [ 'message' => 'Invalid data.' ] );
    $kids = sscc_sanitize_kids( $data );

    sscc_lock_family( $fid );
    $current = sscc_get_chart_data( $fid, 'kids' );
    $rev     = $current ? $current['rev'] : 0;
    if ( isset( $_POST['base_rev'] ) && (int) $_POST['base_rev'] !== $rev ) {
        wp_send_json_error( [ 'message' => 'Someone else changed the chart, so your last change was not saved. Please make it again.', 'code' => 'conflict' ], 409 );
    }

    if ( $ctx['family']['role'] !== 'admin' ) {
        $defs = sscc_get_chart_data( $fid, 'defaults' );
        $kids = sscc_restrict_member_kids( $kids, $current ? $current['data'] : [], $defs ? $defs['data'] : [] );
    }

    wp_send_json_success( [ 'rev' => sscc_set_chart_data( $fid, 'kids', $kids, $ctx['uid'] ) ] );
}

/**
 * Tick or untick one box. Applied to the saved chart on the server, so two people
 * ticking boxes at the same time don't overwrite each other.
 */
function sscc_ajax_sscc_toggle_check() {
    $ctx     = sscc_check_family_auth();
    $fid     = $ctx['family']['id'];
    $kid_id  = sanitize_text_field( wp_unslash( $_POST['kid_id'] ?? '' ) );
    $task_id = sanitize_text_field( wp_unslash( $_POST['task_id'] ?? '' ) );
    $day     = sanitize_key( $_POST['day'] ?? '' );
    $value   = ! empty( $_POST['value'] ) && $_POST['value'] !== 'false';
    if ( ! in_array( $day, SSCC_DAYS, true ) ) wp_send_json_error( [ 'message' => 'Invalid day.' ] );

    sscc_lock_family( $fid );
    $row   = sscc_get_chart_data( $fid, 'kids' );
    $kids  = $row ? $row['data'] : [];
    $found = false;
    foreach ( $kids as &$kid ) {
        if ( ( $kid['id'] ?? '' ) !== $kid_id ) continue;
        foreach ( $kid['categories'] as &$cat ) {
            foreach ( $cat['tasks'] as &$task ) {
                if ( ( $task['id'] ?? '' ) === $task_id ) {
                    $task['checks']         = sscc_sanitize_checks( $task['checks'] ?? null );
                    $task['checks'][ $day ] = $value;
                    $found = true;
                    break 3;
                }
            }
        }
    }
    unset( $kid, $cat, $task );

    if ( ! $found ) wp_send_json_error( [ 'message' => 'That task no longer exists. Reloading…', 'code' => 'conflict' ], 409 );
    wp_send_json_success( [ 'rev' => sscc_set_chart_data( $fid, 'kids', $kids, $ctx['uid'] ) ] );
}

function sscc_ajax_sscc_save_defaults() {
    $ctx  = sscc_check_family_admin();
    $fid  = $ctx['family']['id'];
    $uid  = $ctx['uid'];
    $data = sscc_decode_json_field( wp_unslash( $_POST['defaults'] ?? '' ) );
    if ( $data === null ) wp_send_json_error( [ 'message' => 'Invalid data.' ] );
    $defs = sscc_clone_defaults( sscc_sanitize_categories( $data ) );

    sscc_lock_family( $fid );
    sscc_set_chart_data( $fid, 'defaults', $defs, $uid );

    // Apply to the live week now, keeping this week's checkmarks and personal tasks.
    $kids_row = sscc_get_chart_data( $fid, 'kids' );
    $rev      = $kids_row ? $kids_row['rev'] : 0;
    if ( $kids_row && ! empty( $kids_row['data'] ) ) {
        $kids = array_map( function( $kid ) use ( $defs ) {
            return sscc_merge_kid_with_defaults( $kid, $defs, true );
        }, $kids_row['data'] );
        $rev = sscc_set_chart_data( $fid, 'kids', $kids, $uid );
    }

    wp_send_json_success( [ 'rev' => $rev ] );
}

// ── Archive Week ────────────────────────────────────────────────────────────
function sscc_ajax_sscc_archive_week() {
    global $wpdb;
    $ctx = sscc_check_family_admin();
    $fid = $ctx['family']['id'];
    $uid = $ctx['uid'];

    sscc_lock_family( $fid );
    $week_row = sscc_get_chart_data( $fid, 'week_of' );
    $kids_row = sscc_get_chart_data( $fid, 'kids' );
    $week_of  = $week_row ? $week_row['data'] : sscc_monday_of_week();
    $kids     = $kids_row ? $kids_row['data'] : [];

    // The client says which week it is archiving. A second tap (or another
    // device) that arrives after the week already moved on is refused.
    $client_week = sanitize_text_field( wp_unslash( $_POST['week_of'] ?? '' ) );
    if ( $client_week !== '' && $client_week !== $week_of ) {
        wp_send_json_error( [ 'message' => 'That week was already archived.', 'code' => 'conflict' ], 409 );
    }

    // 1. Save the snapshot (replace an existing snapshot of the same week rather than duplicating it).
    $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sscc_archives WHERE family_id = %d AND week_of = %s LIMIT 1", $fid, $week_of ) );
    if ( $existing ) {
        $wpdb->update( "{$wpdb->prefix}sscc_archives", [ 'archive_json' => wp_json_encode( $kids ), 'archived_by' => $uid ], [ 'id' => (int) $existing ], [ '%s', '%d' ], [ '%d' ] );
    } else {
        $wpdb->insert( "{$wpdb->prefix}sscc_archives", [ 'family_id' => $fid, 'week_of' => $week_of, 'archive_json' => wp_json_encode( $kids ), 'archived_by' => $uid ], [ '%d', '%s', '%s', '%d' ] );
    }

    // 2. Next week, but never behind the calendar.
    $new_week = sscc_next_week_of( $week_of );
    sscc_set_chart_data( $fid, 'week_of', $new_week, $uid );

    // 3. Fresh template for each kid, keeping personal tasks (checks cleared).
    $defs_row = sscc_get_chart_data( $fid, 'defaults' );
    $defs     = $defs_row ? $defs_row['data'] : sscc_default_categories();
    $new_kids = array_map( function( $kid ) use ( $defs ) {
        return sscc_merge_kid_with_defaults( $kid, $defs, false );
    }, $kids );

    $rev = sscc_set_chart_data( $fid, 'kids', $new_kids, $uid );
    wp_send_json_success( [ 'newWeekOf' => $new_week, 'kids' => $new_kids, 'rev' => $rev ] );
}

// ── Archive Endpoints (List, Get, Edit, Make Current) ───────────────────────
function sscc_ajax_sscc_get_archives() {
    global $wpdb;
    $ctx  = sscc_check_family_auth();
    $rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, week_of, archived_at, archive_json FROM {$wpdb->prefix}sscc_archives WHERE family_id = %d ORDER BY week_of DESC LIMIT 52", $ctx['family']['id'] ) );
    $archives = array_map( function( $r ) { return [ 'id' => (int) $r->id, 'week_of' => $r->week_of, 'archived_at' => $r->archived_at, 'kids' => json_decode( $r->archive_json, true ) ]; }, $rows );
    wp_send_json_success( [ 'archives' => $archives ] );
}

function sscc_ajax_sscc_get_archive_by_id() {
    global $wpdb;
    $ctx        = sscc_check_family_auth();
    $archive_id = intval( $_POST['archive_id'] ?? 0 );
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT archive_json FROM {$wpdb->prefix}sscc_archives WHERE id = %d AND family_id = %d", $archive_id, $ctx['family']['id'] ) );
    if ( ! $row ) wp_send_json_error( [ 'message' => 'Archive not found.' ] );
    wp_send_json_success( [ 'kids' => json_decode( $row->archive_json, true ) ] );
}

function sscc_ajax_sscc_update_archive() {
    global $wpdb;
    $ctx        = sscc_check_family_admin();
    $archive_id = intval( $_POST['archive_id'] ?? 0 );
    $data       = sscc_decode_json_field( wp_unslash( $_POST['kids'] ?? '' ) );
    if ( $data === null || ! $archive_id ) wp_send_json_error( [ 'message' => 'Invalid data.' ] );

    $wpdb->update( "{$wpdb->prefix}sscc_archives", [ 'archive_json' => wp_json_encode( sscc_sanitize_kids( $data ) ) ], [ 'id' => $archive_id, 'family_id' => $ctx['family']['id'] ], [ '%s' ], [ '%d', '%d' ] );
    wp_send_json_success();
}

/**
 * Restore an archived week as the live week. The current live week is archived in
 * its place (a swap), so no week is lost.
 */
function sscc_ajax_sscc_make_current() {
    global $wpdb;
    $ctx        = sscc_check_family_admin();
    $fid        = $ctx['family']['id'];
    $uid        = $ctx['uid'];
    $archive_id = intval( $_POST['archive_id'] ?? 0 );

    sscc_lock_family( $fid );
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT week_of, archive_json FROM {$wpdb->prefix}sscc_archives WHERE id = %d AND family_id = %d", $archive_id, $fid ) );
    if ( ! $row ) wp_send_json_error( [ 'message' => 'Archive not found.' ] );

    $live_week = sscc_get_chart_data( $fid, 'week_of' );
    $live_kids = sscc_get_chart_data( $fid, 'kids' );

    // 1. Put the live week into this archive row (the swap).
    if ( $live_week && $live_kids ) {
        $wpdb->update( "{$wpdb->prefix}sscc_archives",
            [ 'week_of' => $live_week['data'], 'archive_json' => wp_json_encode( $live_kids['data'] ), 'archived_by' => $uid ],
            [ 'id' => $archive_id, 'family_id' => $fid ], [ '%s', '%s', '%d' ], [ '%d', '%d' ] );
    } else {
        $wpdb->delete( "{$wpdb->prefix}sscc_archives", [ 'id' => $archive_id, 'family_id' => $fid ], [ '%d', '%d' ] );
    }

    // 2. Make the archived week live.
    sscc_set_chart_data( $fid, 'week_of', $row->week_of, $uid );
    $rev = sscc_set_chart_data( $fid, 'kids', json_decode( $row->archive_json, true ) ?: [], $uid );
    wp_send_json_success( [ 'rev' => $rev ] );
}

// ── Polling & Kids ──────────────────────────────────────────────────────────
function sscc_ajax_sscc_poll() {
    $ctx = sscc_check_family_auth();
    $row = sscc_get_chart_data( $ctx['family']['id'], 'kids' );
    $rev = $row ? $row['rev'] : 0;
    wp_send_json_success( [ 'changed' => $rev !== intval( $_POST['rev'] ?? -1 ), 'rev' => $rev ] );
}

function sscc_ajax_sscc_add_kid() {
    $ctx  = sscc_check_family_admin();
    $fid  = $ctx['family']['id'];
    $name = sscc_clean_text( wp_unslash( $_POST['kid_name'] ?? '' ), 40 );
    if ( $name === '' ) $name = 'New Kid';

    sscc_lock_family( $fid );
    $defs_row = sscc_get_chart_data( $fid, 'defaults' );
    $defs     = $defs_row ? $defs_row['data'] : sscc_default_categories();
    $kids_row = sscc_get_chart_data( $fid, 'kids' );
    $kids     = $kids_row ? $kids_row['data'] : [];
    $kids[]   = [ 'id' => sscc_uid( 'kid_' ), 'name' => $name, 'categories' => sscc_clone_defaults( $defs ) ];
    $rev      = sscc_set_chart_data( $fid, 'kids', $kids, $ctx['uid'] );
    wp_send_json_success( [ 'kids' => $kids, 'rev' => $rev ] );
}

function sscc_ajax_sscc_remove_kid() {
    $ctx    = sscc_check_family_admin();
    $fid    = $ctx['family']['id'];
    $kid_id = sanitize_text_field( wp_unslash( $_POST['kid_id'] ?? '' ) );

    sscc_lock_family( $fid );
    $kids_row = sscc_get_chart_data( $fid, 'kids' );
    $kids     = array_values( array_filter( $kids_row ? $kids_row['data'] : [], function( $k ) use ( $kid_id ) { return $k['id'] !== $kid_id; } ) );
    $rev      = sscc_set_chart_data( $fid, 'kids', $kids, $ctx['uid'] );
    wp_send_json_success( [ 'kids' => $kids, 'rev' => $rev ] );
}

function sscc_ajax_sscc_rename_kid() {
    $ctx    = sscc_check_family_admin();
    $fid    = $ctx['family']['id'];
    $kid_id = sanitize_text_field( wp_unslash( $_POST['kid_id'] ?? '' ) );
    $name   = sscc_clean_text( wp_unslash( $_POST['kid_name'] ?? '' ), 40 );
    if ( $name === '' ) wp_send_json_error( [ 'message' => 'Name required.' ] );

    sscc_lock_family( $fid );
    $kids_row = sscc_get_chart_data( $fid, 'kids' );
    $kids     = $kids_row ? $kids_row['data'] : [];
    foreach ( $kids as &$k ) { if ( $k['id'] === $kid_id ) { $k['name'] = $name; break; } }
    unset( $k );
    $rev = sscc_set_chart_data( $fid, 'kids', $kids, $ctx['uid'] );
    wp_send_json_success( [ 'kids' => $kids, 'rev' => $rev ] );
}

// ── Web App Manifest & Family Password ──────────────────────────────────────
function sscc_ajax_sscc_manifest() {
    header( 'Content-Type: application/manifest+json' );
    echo wp_json_encode( [
        'name' => 'Super Star Chore Chart', 'short_name' => 'Chores', 'display' => 'standalone',
        'start_url' => add_query_arg( 'sscc_view', 'app', home_url( '/' ) ),
        'background_color' => '#111111', 'theme_color' => '#111111',
        'icons' => [
            [ 'src' => SSCC_URL . 'assets/icon.png', 'sizes' => '500x500', 'type' => 'image/png', 'purpose' => 'any' ],
        ],
    ] );
    exit;
}

function sscc_ajax_sscc_change_family_password() {
    global $wpdb;
    $ctx      = sscc_check_family_admin();
    $new_pass = sanitize_text_field( wp_unslash( $_POST['new_password'] ?? '' ) );
    if ( ! sscc_is_valid_family_password( $new_pass ) ) wp_send_json_error( [ 'message' => 'Family password must be at least 8 characters.' ] );
    $wpdb->update( "{$wpdb->prefix}sscc_families", [ 'pass_hash' => wp_hash_password( $new_pass ) ], [ 'id' => $ctx['family']['id'] ], [ '%s' ], [ '%d' ] );
    wp_send_json_success();
}
