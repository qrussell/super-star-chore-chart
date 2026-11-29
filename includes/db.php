<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// Bump when the schema or a data repair changes; sscc_maybe_upgrade() runs on the next request.
const SSCC_DB_VERSION = '3';

// ── Family Helper ───────────────────────────────────────────────────────────
function sscc_get_user_family( $user_id ) {
    global $wpdb;
    $row = $wpdb->get_row( $wpdb->prepare(
        "SELECT f.id, f.family_name, m.role, m.kid_id,
         (SELECT COUNT(*) FROM {$wpdb->prefix}sscc_members WHERE family_id = f.id) as member_count
         FROM {$wpdb->prefix}sscc_members m
         JOIN {$wpdb->prefix}sscc_families f ON f.id = m.family_id
         WHERE m.user_id = %d
         ORDER BY m.id ASC LIMIT 1",
        $user_id
    ) );
    return $row ? [ 'id' => (int) $row->id, 'name' => $row->family_name, 'role' => $row->role, 'kid_id' => $row->kid_id ?: null, 'member_count' => (int) $row->member_count ] : null;
}

/**
 * Make the longest-standing member an admin when a family has members but no admin.
 */
function sscc_ensure_family_admin( $family_id ) {
    global $wpdb;
    $t = "{$wpdb->prefix}sscc_members";
    $has_admin = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE family_id = %d AND role = 'admin' LIMIT 1", $family_id ) );
    if ( $has_admin ) return;
    $first = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE family_id = %d ORDER BY id ASC LIMIT 1", $family_id ) );
    if ( $first ) $wpdb->update( $t, [ 'role' => 'admin' ], [ 'id' => (int) $first ], [ '%s' ], [ '%d' ] );
}

// ── Database Schema Setup ───────────────────────────────────────────────────
// dbDelta needs two spaces after PRIMARY KEY and one field per line.
function sscc_create_tables() {
    global $wpdb;
    $c = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    dbDelta( "CREATE TABLE {$wpdb->prefix}sscc_users (
        id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        email varchar(100) NOT NULL,
        pass_hash varchar(255) NOT NULL,
        reset_token_hash varchar(64) NULL DEFAULT NULL,
        reset_expires datetime NULL DEFAULT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY email (email),
        KEY reset_token_hash (reset_token_hash)
    ) $c;" );

    dbDelta( "CREATE TABLE {$wpdb->prefix}sscc_families (
        id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        family_name varchar(100) NOT NULL,
        pass_hash varchar(255) NOT NULL,
        created_by bigint(20) UNSIGNED NOT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY family_name (family_name)
    ) $c;" );

    dbDelta( "CREATE TABLE {$wpdb->prefix}sscc_members (
        id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        family_id bigint(20) UNSIGNED NOT NULL,
        user_id bigint(20) UNSIGNED NOT NULL,
        role varchar(20) NOT NULL DEFAULT 'member',
        kid_id varchar(40) NULL DEFAULT NULL,
        joined_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY family_user (family_id,user_id),
        UNIQUE KEY user_id (user_id)
    ) $c;" );

    dbDelta( "CREATE TABLE {$wpdb->prefix}sscc_chart_data (
        id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        family_id bigint(20) UNSIGNED NOT NULL,
        data_key varchar(60) NOT NULL,
        data_json longtext NOT NULL,
        rev bigint(20) UNSIGNED NOT NULL DEFAULT 1,
        updated_by bigint(20) UNSIGNED NOT NULL,
        updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY family_key (family_id,data_key)
    ) $c;" );

    dbDelta( "CREATE TABLE {$wpdb->prefix}sscc_archives (
        id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        family_id bigint(20) UNSIGNED NOT NULL,
        week_of varchar(10) NOT NULL,
        archive_json longtext NOT NULL,
        earnings_json text NULL,
        paid_json text NULL,
        archived_by bigint(20) UNSIGNED NOT NULL,
        archived_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY family_week (family_id,week_of)
    ) $c;" );
}

// ── Upgrades ────────────────────────────────────────────────────────────────
// The activation hook doesn't run when the plugin is updated in place, so the
// schema version is checked on every load instead.
add_action( 'plugins_loaded', 'sscc_maybe_upgrade' );
function sscc_maybe_upgrade() {
    $installed = get_option( 'sscc_db_version', '1' );
    if ( $installed === SSCC_DB_VERSION ) return;

    // Data fixes that must run BEFORE dbDelta adds the new unique key.
    if ( version_compare( $installed, '2', '<' ) ) sscc_upgrade_members_v2();

    sscc_create_tables();

    if ( version_compare( $installed, '2', '<' ) ) sscc_upgrade_data_v2();
    if ( version_compare( $installed, '3', '<' ) ) sscc_upgrade_data_v3();

    update_option( 'sscc_db_version', SSCC_DB_VERSION );
}

/**
 * v2, before the schema change: remove member rows for user id 0 (left behind by
 * the old invite-link bug) and keep only each user's first family membership.
 * Before 2.5.0 every member could manage the family, so existing members become
 * admins to keep what they can do; new invite-link joins are plain members.
 */
function sscc_upgrade_members_v2() {
    global $wpdb;
    $t = "{$wpdb->prefix}sscc_members";
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) return;

    $wpdb->query( "DELETE FROM $t WHERE user_id = 0" );
    $wpdb->query( "DELETE m1 FROM $t m1 JOIN $t m2 ON m1.user_id = m2.user_id AND m1.id > m2.id" );
    $wpdb->query( "UPDATE $t SET role = 'admin'" );
}

/**
 * v2, after the schema change: clear old plain-text reset tokens, drop the unused
 * magic-token table, and repair kids whose ids don't match their family's template.
 */
function sscc_upgrade_data_v2() {
    global $wpdb;
    $users = "{$wpdb->prefix}sscc_users";
    if ( $wpdb->get_var( "SHOW COLUMNS FROM $users LIKE 'reset_token'" ) ) {
        $wpdb->query( "ALTER TABLE $users DROP COLUMN reset_token" );
    }
    $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sscc_magic_tokens" );

    $family_ids = $wpdb->get_col( "SELECT DISTINCT family_id FROM {$wpdb->prefix}sscc_chart_data WHERE data_key = 'kids'" );
    foreach ( $family_ids as $fid ) {
        $defs = sscc_get_chart_data( $fid, 'defaults' );
        $kids = sscc_get_chart_data( $fid, 'kids' );
        if ( ! $defs || ! $kids || ! is_array( $defs['data'] ) || ! is_array( $kids['data'] ) ) continue;

        $fixed = array_map( function( $kid ) use ( $defs ) {
            return sscc_align_kid_to_defaults( $kid, $defs['data'] );
        }, $kids['data'] );
        if ( $fixed !== $kids['data'] ) sscc_set_chart_data( $fid, 'kids', $fixed, 0 );
    }
}

/**
 * v3: store each archived week's per-kid earnings for the earnings history.
 */
function sscc_upgrade_data_v3() {
    global $wpdb;
    $t    = "{$wpdb->prefix}sscc_archives";
    $rows = $wpdb->get_results( "SELECT id, archive_json FROM $t WHERE earnings_json IS NULL" );
    foreach ( $rows as $r ) {
        $wpdb->update( $t, [ 'earnings_json' => wp_json_encode( sscc_week_earnings( json_decode( $r->archive_json, true ) ) ) ], [ 'id' => (int) $r->id ], [ '%s' ], [ '%d' ] );
    }
}

// ── Chart data access ───────────────────────────────────────────────────────
function sscc_get_chart_data( $family_id, $key ) {
    global $wpdb;
    $row = $wpdb->get_row( $wpdb->prepare(
        "SELECT data_json, rev, updated_at FROM {$wpdb->prefix}sscc_chart_data
         WHERE family_id = %d AND data_key = %s",
        $family_id, $key
    ) );
    return $row ? [ 'data' => json_decode( $row->data_json, true ), 'rev' => (int) $row->rev, 'updated_at' => $row->updated_at ] : null;
}

/**
 * Save one chart value. Each save raises the row's `rev` by one, which is what
 * other devices poll for. Returns the new rev.
 */
function sscc_set_chart_data( $family_id, $key, $data, $user_id ) {
    global $wpdb;
    $t = "{$wpdb->prefix}sscc_chart_data";
    $wpdb->query( $wpdb->prepare(
        "INSERT INTO $t (family_id, data_key, data_json, rev, updated_by, updated_at)
         VALUES (%d, %s, %s, 1, %d, %s)
         ON DUPLICATE KEY UPDATE data_json = VALUES(data_json), rev = rev + 1,
                                 updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)",
        $family_id, $key, wp_json_encode( $data ), $user_id, current_time( 'mysql' )
    ) );
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT rev FROM $t WHERE family_id = %d AND data_key = %s", $family_id, $key ) );
}

/**
 * Seed a new family's week, template and first kid. Used by the app and the admin page.
 */
function sscc_seed_family( $family_id, $user_id ) {
    $data = sscc_new_family_data( 'kid_' . substr( md5( uniqid( (string) $family_id, true ) ), 0, 6 ) );
    sscc_set_chart_data( $family_id, 'week_of',  sscc_monday_of_week(), $user_id );
    sscc_set_chart_data( $family_id, 'defaults', $data['defaults'], $user_id );
    sscc_set_chart_data( $family_id, 'kids',     $data['kids'], $user_id );
}

/**
 * Hold a per-family MySQL lock for the rest of this request, so two saves for the
 * same family don't read-modify-write over each other. MySQL releases it when the
 * request's connection closes; it is also released at shutdown.
 */
function sscc_lock_family( $family_id ) {
    global $wpdb;
    static $held = [];
    if ( isset( $held[ $family_id ] ) ) return;

    $name = $wpdb->prefix . 'sscc_family_' . (int) $family_id;
    if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $name ) ) ) {
        wp_send_json_error( [ 'message' => 'The chart is busy. Please try again.' ], 503 );
    }
    $held[ $family_id ] = true;
    register_shutdown_function( function() use ( $name ) {
        global $wpdb;
        $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
    } );
}
