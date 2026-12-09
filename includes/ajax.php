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
    'sscc_set_paid_out', 'sscc_get_members', 'sscc_update_member', 'sscc_remove_member',
    'sscc_save_family_settings', 'sscc_claim_account', 'sscc_resolve_unsynced',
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
        'settings' => sscc_get_family_settings( $fid ),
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
    if ( $ctx['family']['role'] !== 'admin' && $ctx['family']['kid_id'] ) {
        wp_send_json_error( [ 'message' => 'Ask a parent to change tasks.' ], 403 );
    }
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
    if ( $ctx['family']['role'] !== 'admin' && $ctx['family']['kid_id'] && $ctx['family']['kid_id'] !== $kid_id ) {
        wp_send_json_error( [ 'message' => 'You can only tick your own chart.' ], 403 );
    }

    sscc_lock_family( $fid );

    // Ticks made offline carry the week they were made in. If that week has been
    // archived since, the tick doesn't change the archive: it's kept as an unsynced
    // change for a parent to apply or discard in Past Weeks.
    $week_of   = sanitize_text_field( wp_unslash( $_POST['week_of'] ?? '' ) );
    $live_row  = sscc_get_chart_data( $fid, 'week_of' );
    $live_week = $live_row ? $live_row['data'] : sscc_monday_of_week();
    if ( $week_of !== '' && $week_of !== $live_week ) {
        sscc_keep_unsynced_tick( $ctx, $week_of, $kid_id, $task_id, $day, $value, $live_week );
    }

    $row  = sscc_get_chart_data( $fid, 'kids' );
    $kids = sscc_set_kid_check( $row ? $row['data'] : [], $kid_id, $task_id, $day, $value );
    if ( $kids === null ) wp_send_json_error( [ 'message' => 'That task no longer exists. Reloading…', 'code' => 'conflict' ], 409 );
    wp_send_json_success( [ 'rev' => sscc_set_chart_data( $fid, 'kids', $kids, $ctx['uid'] ), 'weekOf' => $live_week ] );
}

/**
 * Store a late offline tick as an unsynced change on its archived week. Sends the
 * JSON response and exits. The caller holds the family lock.
 */
function sscc_keep_unsynced_tick( $ctx, $week_of, $kid_id, $task_id, $day, $value, $live_week ) {
    global $wpdb;
    $fid    = $ctx['family']['id'];
    $exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sscc_archives WHERE family_id = %d AND week_of = %s LIMIT 1", $fid, $week_of ) );
    if ( ! $exists ) {
        wp_send_json_error( [ 'message' => 'That week is no longer on the chart.', 'code' => 'week_archived' ], 409 );
    }
    $user = sscc_get_auth_user();
    $by   = $user ? ( sscc_is_guest_email( $user['email'] ) ? 'Guest' : $user['email'] ) : '';
    $row  = sscc_get_chart_data( $fid, 'unsynced' );
    $list = sscc_unsynced_add( $row ? $row['data'] : [], [
        'id'      => sscc_uid( 'u_' ),
        'week_of' => $week_of,
        'kid_id'  => $kid_id,
        'task_id' => $task_id,
        'day'     => $day,
        'value'   => (bool) $value,
        'by'      => $by,
        'at'      => current_time( 'mysql' ),
    ] );
    sscc_set_chart_data( $fid, 'unsynced', $list, $ctx['uid'] );
    $kids = sscc_get_chart_data( $fid, 'kids' );
    wp_send_json_success( [ 'queued' => true, 'rev' => $kids ? $kids['rev'] : 0, 'weekOf' => $live_week ] );
}

/**
 * A parent applies (apply=1) or discards (apply=0) unsynced changes of one archived week.
 */
function sscc_ajax_sscc_resolve_unsynced() {
    global $wpdb;
    $ctx        = sscc_check_family_admin();
    $fid        = $ctx['family']['id'];
    $archive_id = intval( $_POST['archive_id'] ?? 0 );
    $ids        = array_filter( array_map( 'sanitize_text_field', explode( ',', wp_unslash( $_POST['ids'] ?? '' ) ) ) );
    $apply      = ! empty( $_POST['apply'] ) && $_POST['apply'] !== '0';

    sscc_lock_family( $fid );
    $t   = "{$wpdb->prefix}sscc_archives";
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT week_of, archive_json FROM $t WHERE id = %d AND family_id = %d", $archive_id, $fid ) );
    if ( ! $row ) wp_send_json_error( [ 'message' => 'Archive not found.' ] );

    $list_row = sscc_get_chart_data( $fid, 'unsynced' );
    list( $kids, $rest, $skipped ) = sscc_unsynced_resolve( $list_row ? $list_row['data'] : [], $row->week_of, $ids, $apply, json_decode( (string) $row->archive_json, true ) ?: [] );
    if ( $apply ) {
        $wpdb->update( $t, [ 'archive_json' => wp_json_encode( $kids ), 'earnings_json' => wp_json_encode( sscc_week_earnings( $kids ) ) ],
            [ 'id' => $archive_id, 'family_id' => $fid ], [ '%s', '%s' ], [ '%d', '%d' ] );
    }
    sscc_set_chart_data( $fid, 'unsynced', $rest, $ctx['uid'] );
    wp_send_json_success( [
        'kids'     => $kids,
        'earnings' => sscc_week_earnings( $kids ),
        'unsynced' => sscc_unsynced_for_week( $rest, $row->week_of ),
        'skipped'  => $skipped,
    ] );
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

/**
 * Archive a family's live week and start the next one. Used by the Archive
 * button and by the automatic weekly archive. The caller holds the family lock.
 * Returns [ newWeekOf, kids, rev ], or null if $expected_week no longer matches.
 */
function sscc_archive_family_week( $fid, $uid, $expected_week = '' ) {
    global $wpdb;
    $week_row = sscc_get_chart_data( $fid, 'week_of' );
    $kids_row = sscc_get_chart_data( $fid, 'kids' );
    $week_of  = $week_row ? $week_row['data'] : sscc_monday_of_week();
    $kids     = $kids_row ? $kids_row['data'] : [];

    // A second tap (or another device) that arrives after the week moved on is refused.
    if ( $expected_week !== '' && $expected_week !== $week_of ) return null;

    // 1. Save the snapshot (replace an existing snapshot of the same week rather than duplicating it).
    $t        = "{$wpdb->prefix}sscc_archives";
    $snapshot = [ 'archive_json' => wp_json_encode( $kids ), 'earnings_json' => wp_json_encode( sscc_week_earnings( $kids ) ), 'archived_by' => $uid ];
    $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE family_id = %d AND week_of = %s LIMIT 1", $fid, $week_of ) );
    if ( $existing ) {
        $wpdb->update( $t, $snapshot, [ 'id' => (int) $existing ], [ '%s', '%s', '%d' ], [ '%d' ] );
    } else {
        $wpdb->insert( $t, [ 'family_id' => $fid, 'week_of' => $week_of ] + $snapshot, [ '%d', '%s', '%s', '%s', '%d' ] );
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

    return [ $new_week, $new_kids, sscc_set_chart_data( $fid, 'kids', $new_kids, $uid ) ];
}

function sscc_ajax_sscc_archive_week() {
    $ctx = sscc_check_family_admin();
    $fid = $ctx['family']['id'];
    sscc_lock_family( $fid );

    $result = sscc_archive_family_week( $fid, $ctx['uid'], sanitize_text_field( wp_unslash( $_POST['week_of'] ?? '' ) ) );
    if ( ! $result ) wp_send_json_error( [ 'message' => 'That week was already archived.', 'code' => 'conflict' ], 409 );

    list( $new_week, $new_kids, $rev ) = $result;
    wp_send_json_success( [ 'newWeekOf' => $new_week, 'kids' => $new_kids, 'rev' => $rev ] );
}

// ── Archive Endpoints (List, Get, Edit, Make Current) ───────────────────────
function sscc_ajax_sscc_get_archives() {
    global $wpdb;
    $ctx  = sscc_check_family_auth();
    // Only the list and each week's earnings: a week's full chart is loaded when it's opened.
    $rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, week_of, archived_at, earnings_json, paid_json FROM {$wpdb->prefix}sscc_archives WHERE family_id = %d ORDER BY week_of DESC", $ctx['family']['id'] ) );
    // Parents also get each week's unsynced changes (late offline ticks) to review.
    $unsynced = [];
    if ( $ctx['family']['role'] === 'admin' ) {
        $u        = sscc_get_chart_data( $ctx['family']['id'], 'unsynced' );
        $unsynced = $u ? $u['data'] : [];
    }
    $archives = array_map( function( $r ) use ( $unsynced ) {
        return [
            'unsynced'    => sscc_unsynced_for_week( $unsynced, $r->week_of ),
            'id'          => (int) $r->id,
            'week_of'     => $r->week_of,
            'archived_at' => $r->archived_at,
            'earnings'    => json_decode( (string) $r->earnings_json, true ) ?: [],
            'paid'        => json_decode( (string) $r->paid_json, true ) ?: [],
        ];
    }, $rows );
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

    $kids = sscc_sanitize_kids( $data );
    $wpdb->update( "{$wpdb->prefix}sscc_archives",
        [ 'archive_json' => wp_json_encode( $kids ), 'earnings_json' => wp_json_encode( sscc_week_earnings( $kids ) ) ],
        [ 'id' => $archive_id, 'family_id' => $ctx['family']['id'] ], [ '%s', '%s' ], [ '%d', '%d' ] );
    wp_send_json_success( [ 'earnings' => sscc_week_earnings( $kids ) ] );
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
            [ 'week_of' => $live_week['data'], 'archive_json' => wp_json_encode( $live_kids['data'] ),
              'earnings_json' => wp_json_encode( sscc_week_earnings( $live_kids['data'] ) ), 'paid_json' => null, 'archived_by' => $uid ],
            [ 'id' => $archive_id, 'family_id' => $fid ], [ '%s', '%s', '%s', '%s', '%d' ], [ '%d', '%d' ] );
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
    global $wpdb; // kid accounts linked to the removed kid go back to seeing the whole family
    $wpdb->update( "{$wpdb->prefix}sscc_members", [ 'kid_id' => null ], [ 'family_id' => $fid, 'kid_id' => $kid_id ] );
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
        'id' => add_query_arg( 'sscc_view', 'app', home_url( '/' ) ),
        'start_url' => add_query_arg( 'sscc_view', 'app', home_url( '/' ) ),
        'scope' => sscc_site_path(),
        'background_color' => '#111111', 'theme_color' => '#111111',
        'icons' => [
            [ 'src' => SSCC_URL . 'assets/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any' ],
            [ 'src' => SSCC_URL . 'assets/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any' ],
            [ 'src' => SSCC_URL . 'assets/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable' ],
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

// ── Earnings: paid-out marks ────────────────────────────────────────────────
function sscc_ajax_sscc_set_paid_out() {
    global $wpdb;
    $ctx        = sscc_check_family_admin();
    $fid        = $ctx['family']['id'];
    $archive_id = intval( $_POST['archive_id'] ?? 0 );
    $kid_id     = sanitize_text_field( wp_unslash( $_POST['kid_id'] ?? '' ) );
    $paid       = ! empty( $_POST['paid'] ) && $_POST['paid'] !== '0';

    sscc_lock_family( $fid );
    $t   = "{$wpdb->prefix}sscc_archives";
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT paid_json FROM $t WHERE id = %d AND family_id = %d", $archive_id, $fid ) );
    if ( ! $row || $kid_id === '' ) wp_send_json_error( [ 'message' => 'Archive not found.' ] );

    $ids = json_decode( (string) $row->paid_json, true ) ?: [];
    $ids = array_values( array_diff( $ids, [ $kid_id ] ) );
    if ( $paid ) $ids[] = $kid_id;
    $wpdb->update( $t, [ 'paid_json' => wp_json_encode( $ids ) ], [ 'id' => $archive_id ], [ '%s' ], [ '%d' ] );
    wp_send_json_success( [ 'paid' => $ids ] );
}

// ── Family members (admin) ──────────────────────────────────────────────────
function sscc_ajax_sscc_get_members() {
    global $wpdb;
    $ctx  = sscc_check_family_admin();
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT m.user_id, m.role, m.kid_id, u.email FROM {$wpdb->prefix}sscc_members m
         JOIN {$wpdb->prefix}sscc_users u ON u.id = m.user_id
         WHERE m.family_id = %d ORDER BY m.id ASC", $ctx['family']['id'] ) );
    wp_send_json_success( [ 'members' => array_map( function( $r ) use ( $ctx ) {
        return [
            'user_id' => (int) $r->user_id,
            'email'   => sscc_is_guest_email( $r->email ) ? 'Guest (invite link)' : $r->email,
            'role'    => $r->role,
            'kid_id'  => $r->kid_id ?: null,
            'is_me'   => (int) $r->user_id === (int) $ctx['uid'],
        ];
    }, $rows ) ] );
}

function sscc_family_admin_count( $fid ) {
    global $wpdb;
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sscc_members WHERE family_id = %d AND role = 'admin'", $fid ) );
}

/**
 * Change a member's role, and link them to one kid (a kid account) or unlink them.
 * A member linked to a kid sees and ticks only that kid's chart.
 */
function sscc_ajax_sscc_update_member() {
    global $wpdb;
    $ctx     = sscc_check_family_admin();
    $fid     = $ctx['family']['id'];
    $user_id = intval( $_POST['user_id'] ?? 0 );
    $role    = ( ( $_POST['role'] ?? '' ) === 'admin' ) ? 'admin' : 'member';
    $kid_id  = sanitize_text_field( wp_unslash( $_POST['kid_id'] ?? '' ) );

    $t      = "{$wpdb->prefix}sscc_members";
    $member = $wpdb->get_row( $wpdb->prepare( "SELECT role FROM $t WHERE family_id = %d AND user_id = %d", $fid, $user_id ) );
    if ( ! $member ) wp_send_json_error( [ 'message' => 'Member not found.' ] );
    if ( $member->role === 'admin' && $role !== 'admin' && sscc_family_admin_count( $fid ) <= 1 ) {
        wp_send_json_error( [ 'message' => 'A family needs at least one admin.' ] );
    }
    if ( $kid_id !== '' ) {
        $kids = sscc_get_chart_data( $fid, 'kids' );
        if ( ! in_array( $kid_id, array_column( $kids ? $kids['data'] : [], 'id' ), true ) ) wp_send_json_error( [ 'message' => 'Kid not found.' ] );
    }
    $wpdb->update( $t, [ 'role' => $role, 'kid_id' => ( $role === 'member' && $kid_id !== '' ) ? $kid_id : null ],
        [ 'family_id' => $fid, 'user_id' => $user_id ] );
    wp_send_json_success();
}

function sscc_ajax_sscc_remove_member() {
    global $wpdb;
    $ctx     = sscc_check_family_admin();
    $fid     = $ctx['family']['id'];
    $user_id = intval( $_POST['user_id'] ?? 0 );
    if ( $user_id === (int) $ctx['uid'] ) wp_send_json_error( [ 'message' => 'Use "Leave Family" to remove yourself.' ] );
    $wpdb->delete( "{$wpdb->prefix}sscc_members", [ 'family_id' => $fid, 'user_id' => $user_id ], [ '%d', '%d' ] );
    wp_send_json_success();
}

// ── Family settings ─────────────────────────────────────────────────────────
function sscc_get_family_settings( $fid ) {
    $row = sscc_get_chart_data( $fid, 'settings' );
    $s   = $row && is_array( $row['data'] ) ? $row['data'] : [];
    return [ 'autoArchive' => ! empty( $s['autoArchive'] ) ];
}

function sscc_ajax_sscc_save_family_settings() {
    $ctx = sscc_check_family_admin();
    $settings = [ 'autoArchive' => ! empty( $_POST['auto_archive'] ) && $_POST['auto_archive'] !== '0' ];
    sscc_set_chart_data( $ctx['family']['id'], 'settings', $settings, $ctx['uid'] );
    wp_send_json_success( [ 'settings' => $settings ] );
}

// ── Guest accounts: add an email so the account works on other devices ─────
function sscc_is_guest_email( $email ) {
    return (bool) preg_match( '/@guest\.invalid$/', (string) $email );
}

function sscc_ajax_sscc_claim_account() {
    global $wpdb;
    $uid   = sscc_check_auth();
    $user  = sscc_get_auth_user();
    $email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
    $pass  = (string) wp_unslash( $_POST['password'] ?? '' );

    if ( ! sscc_is_guest_email( $user['email'] ) ) wp_send_json_error( [ 'message' => 'This account already has an email.' ] );
    if ( ! is_email( $email ) || strlen( $pass ) < 6 ) wp_send_json_error( [ 'message' => 'Please provide a valid email and a password of at least 6 characters.' ] );
    if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sscc_users WHERE email = %s", $email ) ) ) {
        wp_send_json_error( [ 'message' => 'That email already has an account. Log out, then log in with it.' ] );
    }

    $hash = wp_hash_password( $pass );
    $wpdb->update( "{$wpdb->prefix}sscc_users", [ 'email' => $email, 'pass_hash' => $hash ], [ 'id' => $uid ], [ '%s', '%s' ], [ '%d' ] );
    sscc_set_auth_cookie( [ 'id' => $uid, 'email' => $email, 'pass_hash' => $hash ] );
    wp_send_json_success( [ 'email' => $email ] );
}

// ── Automatic weekly archive (per family, opt-in) ──────────────────────────
add_action( 'sscc_auto_archive', 'sscc_run_auto_archive' );
add_action( 'init', function() {
    if ( ! wp_next_scheduled( 'sscc_auto_archive' ) ) wp_schedule_event( time() + 300, 'hourly', 'sscc_auto_archive' );
} );

/**
 * Hourly: any family that turned on automatic archiving and whose live week is
 * before this week (in the site's time zone) gets archived, as if a parent
 * pressed Archive & New Week early on Monday.
 */
function sscc_run_auto_archive() {
    global $wpdb;
    $this_monday = sscc_monday_of_week();
    $rows = $wpdb->get_results( "SELECT family_id, data_json FROM {$wpdb->prefix}sscc_chart_data WHERE data_key = 'settings'" );
    foreach ( $rows as $r ) {
        $settings = json_decode( $r->data_json, true );
        if ( empty( $settings['autoArchive'] ) ) continue;
        $fid  = (int) $r->family_id;
        $week = sscc_get_chart_data( $fid, 'week_of' );
        if ( ! $week || $week['data'] >= $this_monday ) continue;

        $name = $wpdb->prefix . 'sscc_family_' . $fid;
        if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $name ) ) ) continue;
        sscc_archive_family_week( $fid, 0, $week['data'] );
        $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
    }
}
