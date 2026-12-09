<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Chart data logic: validation, the template (defaults) merge, and week dates.
 * These functions only transform arrays, so they are covered by tests/.
 */

const SSCC_DAYS          = [ 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ];
const SSCC_MAX_JSON_SIZE = 512000; // bytes accepted for one chart save
const SSCC_MAX_AMOUNT    = 10000;

function sscc_uid( $prefix = 'id_' ) {
    return $prefix . substr( md5( uniqid( '', true ) . wp_rand() ), 0, 8 );
}

function sscc_empty_checks() {
    return array_fill_keys( SSCC_DAYS, false );
}

// ── Validation ──────────────────────────────────────────────────────────────

function sscc_clean_text( $v, $max ) {
    $v = is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
    return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
}

function sscc_clean_id( $v, $fallback_prefix = 'id_' ) {
    $v = is_scalar( $v ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $v ) : '';
    $v = substr( $v, 0, 40 );
    return $v !== '' ? $v : sscc_uid( $fallback_prefix );
}

function sscc_sanitize_checks( $checks ) {
    $out = sscc_empty_checks();
    if ( is_array( $checks ) ) {
        foreach ( SSCC_DAYS as $d ) $out[ $d ] = ! empty( $checks[ $d ] );
    }
    return $out;
}

function sscc_sanitize_task( $t ) {
    if ( ! is_array( $t ) ) return null;
    $amount = is_numeric( $t['amount'] ?? null ) ? (float) $t['amount'] : 0.0;
    return [
        'id'     => sscc_clean_id( $t['id'] ?? '' ),
        'name'   => sscc_clean_text( $t['name'] ?? '', 80 ),
        'isPaid' => ! empty( $t['isPaid'] ),
        'amount' => round( max( 0, min( SSCC_MAX_AMOUNT, $amount ) ), 2 ),
        'unit'   => ( ( $t['unit'] ?? '' ) === 'flat' ) ? 'flat' : 'day',
        'scope'  => ( ( $t['scope'] ?? '' ) === 'personal' ) ? 'personal' : 'shared',
        'checks' => sscc_sanitize_checks( $t['checks'] ?? null ),
    ];
}

function sscc_sanitize_categories( $cats ) {
    if ( ! is_array( $cats ) ) return [];
    $out = [];
    foreach ( array_slice( array_values( $cats ), 0, 50 ) as $c ) {
        if ( ! is_array( $c ) ) continue;
        $tasks = [];
        foreach ( array_slice( array_values( is_array( $c['tasks'] ?? null ) ? $c['tasks'] : [] ), 0, 100 ) as $t ) {
            $clean = sscc_sanitize_task( $t );
            if ( $clean ) $tasks[] = $clean;
        }
        $out[] = [
            'id'        => sscc_clean_id( $c['id'] ?? '' ),
            'name'      => sscc_clean_text( $c['name'] ?? '', 60 ),
            'isPaidCat' => ! empty( $c['isPaidCat'] ),
            'tasks'     => $tasks,
        ];
    }
    return $out;
}

function sscc_sanitize_kids( $kids ) {
    if ( ! is_array( $kids ) ) return [];
    $out = [];
    foreach ( array_slice( array_values( $kids ), 0, 30 ) as $k ) {
        if ( ! is_array( $k ) ) continue;
        $out[] = [
            'id'         => sscc_clean_id( $k['id'] ?? '', 'kid_' ),
            'name'       => sscc_clean_text( $k['name'] ?? '', 40 ),
            'categories' => sscc_sanitize_categories( $k['categories'] ?? [] ),
        ];
    }
    return $out;
}

/**
 * Decode a JSON POST field into an array, or null if it's missing, too big or invalid.
 */
function sscc_decode_json_field( $raw ) {
    if ( ! is_string( $raw ) || $raw === '' || strlen( $raw ) > SSCC_MAX_JSON_SIZE ) return null;
    $data = json_decode( $raw, true );
    return is_array( $data ) ? $data : null;
}

// ── Template (defaults) ─────────────────────────────────────────────────────

function sscc_default_categories() {
    $task = function( $name, $paid = false, $amount = 0 ) {
        return [ 'id' => sscc_uid(), 'name' => $name, 'isPaid' => $paid, 'amount' => $amount, 'unit' => 'day', 'scope' => 'shared', 'checks' => sscc_empty_checks() ];
    };
    return [
        [ 'id' => sscc_uid(), 'name' => 'Personal Care & Gear', 'isPaidCat' => false, 'tasks' => [
            $task( 'Make my bed' ),
            $task( 'Get dressed & ready' ),
        ] ],
        [ 'id' => sscc_uid(), 'name' => 'Shared Spaces & Meals', 'isPaidCat' => false, 'tasks' => [
            $task( 'Set the dinner table' ),
        ] ],
        [ 'id' => sscc_uid(), 'name' => 'Brain Gigs 💡', 'isPaidCat' => true, 'tasks' => [
            $task( 'Read for 20 minutes', true, 0.25 ),
        ] ],
    ];
}

/**
 * A kid's copy of the template: same category and task ids, all shared, no checks.
 */
function sscc_clone_defaults( $defs ) {
    foreach ( $defs as &$cat ) {
        foreach ( $cat['tasks'] as &$task ) {
            $task['checks'] = sscc_empty_checks();
            $task['scope']  = 'shared';
        }
        unset( $task );
    }
    unset( $cat );
    return $defs;
}

/**
 * Starting data for a new family. The kid is cloned from the SAME template that
 * is stored as the defaults, so category and task ids match.
 */
function sscc_new_family_data( $first_kid_id ) {
    $defs = sscc_default_categories();
    return [
        'defaults' => $defs,
        'kids'     => [ [ 'id' => $first_kid_id, 'name' => 'Kid 1', 'categories' => sscc_clone_defaults( $defs ) ] ],
    ];
}

/**
 * Rebuild one kid's categories from the template.
 *
 * - Shared tasks come from the template. With $keep_checks, a shared task keeps
 *   this kid's checkmarks when its id is unchanged.
 * - Personal tasks are always kept. They go back into the template category with
 *   the same id; if that category is gone, their old category is kept (with only
 *   the personal tasks) after the template categories, so nothing is lost.
 */
function sscc_merge_kid_with_defaults( $kid, $defs, $keep_checks ) {
    $old_cats = is_array( $kid['categories'] ?? null ) ? $kid['categories'] : [];

    $old_checks = [];
    foreach ( $old_cats as $cat ) {
        foreach ( $cat['tasks'] ?? [] as $t ) {
            if ( ( $t['scope'] ?? 'shared' ) !== 'personal' && isset( $t['id'] ) ) {
                $old_checks[ $t['id'] ] = $t['checks'] ?? sscc_empty_checks();
            }
        }
    }

    $new_cats = sscc_clone_defaults( $defs );
    $cat_idx  = [];
    foreach ( $new_cats as $i => &$cat ) {
        $cat_idx[ $cat['id'] ] = $i;
        if ( $keep_checks ) {
            foreach ( $cat['tasks'] as &$t ) {
                if ( isset( $old_checks[ $t['id'] ] ) ) $t['checks'] = $old_checks[ $t['id'] ];
            }
            unset( $t );
        }
    }
    unset( $cat );

    $orphans = [];
    foreach ( $old_cats as $cat ) {
        $personal = [];
        foreach ( $cat['tasks'] ?? [] as $t ) {
            if ( ( $t['scope'] ?? 'shared' ) !== 'personal' ) continue;
            if ( ! $keep_checks ) $t['checks'] = sscc_empty_checks();
            $personal[] = $t;
        }
        if ( ! $personal ) continue;

        if ( isset( $cat['id'], $cat_idx[ $cat['id'] ] ) ) {
            $i = $cat_idx[ $cat['id'] ];
            $new_cats[ $i ]['tasks'] = array_merge( $new_cats[ $i ]['tasks'], $personal );
        } else {
            $cat['tasks'] = $personal;
            $orphans[]    = $cat;
        }
    }

    $kid['categories'] = array_merge( $new_cats, $orphans );
    return $kid;
}

/**
 * Repair for families created before 2.5.0, whose kids got their own random
 * category/task ids instead of the template's. Categories and shared tasks are
 * matched to the template by name and given the template's ids. A non-personal
 * task with no template match becomes personal, so the next merge keeps it.
 */
function sscc_align_kid_to_defaults( $kid, $defs ) {
    $norm = function( $s ) { return strtolower( trim( (string) $s ) ); };

    $def_by_id = $def_by_name = [];
    foreach ( $defs as $d ) {
        $def_by_id[ $d['id'] ] = $d;
        $def_by_name[ $norm( $d['name'] ) ] = $d;
    }

    foreach ( $kid['categories'] as &$cat ) {
        $def = $def_by_id[ $cat['id'] ?? '' ] ?? ( $def_by_name[ $norm( $cat['name'] ?? '' ) ] ?? null );
        if ( $def ) $cat['id'] = $def['id'];

        $task_by_id = $task_by_name = [];
        foreach ( $def['tasks'] ?? [] as $dt ) {
            $task_by_id[ $dt['id'] ] = $dt;
            $task_by_name[ $norm( $dt['name'] ) ] = $dt;
        }

        foreach ( $cat['tasks'] as &$t ) {
            if ( ( $t['scope'] ?? '' ) === 'personal' ) continue;
            $dt = $task_by_id[ $t['id'] ?? '' ] ?? ( $task_by_name[ $norm( $t['name'] ?? '' ) ] ?? null );
            if ( $dt ) {
                $t['id']    = $dt['id'];
                $t['scope'] = 'shared';
            } else {
                $t['scope'] = 'personal';
            }
        }
        unset( $t );
    }
    unset( $cat );
    return $kid;
}

// ── Dates ───────────────────────────────────────────────────────────────────

/**
 * Monday (Y-m-d) of the week holding $date, in the site's time zone. Today if null.
 */
function sscc_monday_of_week( $date = null ) {
    $tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
    try {
        $d = $date ? new DateTimeImmutable( $date, $tz ) : new DateTimeImmutable( 'now', $tz );
    } catch ( Exception $e ) {
        $d = new DateTimeImmutable( 'now', $tz );
    }
    $dow = (int) $d->format( 'N' );
    return $d->modify( '-' . ( $dow - 1 ) . ' days' )->format( 'Y-m-d' );
}

/**
 * The week after $week_of, but never earlier than the current week, so a family
 * that skipped a few weeks lands on this week instead of staying behind.
 */
function sscc_next_week_of( $week_of, $today_monday = null ) {
    $next  = sscc_monday_of_week( date( 'Y-m-d', strtotime( $week_of . ' 12:00:00' ) + 7 * DAY_IN_SECONDS ) );
    $today = $today_monday ?: sscc_monday_of_week();
    return $next > $today ? $next : $today;
}

// ── Earnings ────────────────────────────────────────────────────────────────

/**
 * What a kid earned in one week: paid tasks (or tasks in a paid category) pay
 * their amount per ticked day, or once for a "flat" task with any tick.
 */
function sscc_kid_earnings( $kid ) {
    $total = 0.0;
    foreach ( $kid['categories'] ?? [] as $cat ) {
        foreach ( $cat['tasks'] ?? [] as $t ) {
            if ( empty( $t['isPaid'] ) && empty( $cat['isPaidCat'] ) ) continue;
            $done   = count( array_filter( (array) ( $t['checks'] ?? [] ) ) );
            $amount = (float) ( $t['amount'] ?? 0 );
            $total += ( ( $t['unit'] ?? 'day' ) === 'flat' ) ? ( $done > 0 ? $amount : 0 ) : $done * $amount;
        }
    }
    return round( $total, 2 );
}

/**
 * Per-kid earnings for an archived week, stored with the archive so the history
 * list never has to load every week's full chart.
 */
function sscc_week_earnings( $kids ) {
    $out = [];
    foreach ( is_array( $kids ) ? $kids : [] as $kid ) {
        if ( ! is_array( $kid ) || ! isset( $kid['id'] ) ) continue;
        $out[] = [ 'kid_id' => (string) $kid['id'], 'name' => (string) ( $kid['name'] ?? '' ), 'total' => sscc_kid_earnings( $kid ) ];
    }
    return $out;
}

/**
 * Set one checkbox (kid, task, day) in a kids array. Returns the updated array,
 * or null when that kid or task isn't there (it was removed meanwhile).
 */
function sscc_set_kid_check( $kids, $kid_id, $task_id, $day, $value ) {
    if ( ! in_array( $day, SSCC_DAYS, true ) || ! is_array( $kids ) ) return null;
    foreach ( $kids as $ki => $kid ) {
        if ( ( $kid['id'] ?? '' ) !== $kid_id ) continue;
        foreach ( $kid['categories'] ?? [] as $ci => $cat ) {
            foreach ( $cat['tasks'] ?? [] as $ti => $task ) {
                if ( ( $task['id'] ?? '' ) !== $task_id ) continue;
                $checks         = sscc_sanitize_checks( $task['checks'] ?? null );
                $checks[ $day ] = (bool) $value;
                $kids[ $ki ]['categories'][ $ci ]['tasks'][ $ti ]['checks'] = $checks;
                return $kids;
            }
        }
    }
    return null;
}

/**
 * Unsynced changes: ticks made offline that reached the server after their week
 * had been archived. They're kept beside the archive, not in it, until a parent
 * applies or discards them. One entry per box; a later tick on the same box
 * replaces the earlier one. The list is capped (oldest dropped).
 */
function sscc_unsynced_add( $list, $entry, $max = 200 ) {
    $list = is_array( $list ) ? $list : [];
    $same = function( $a ) use ( $entry ) {
        return ( $a['week_of'] ?? '' ) === $entry['week_of'] && ( $a['kid_id'] ?? '' ) === $entry['kid_id']
            && ( $a['task_id'] ?? '' ) === $entry['task_id'] && ( $a['day'] ?? '' ) === $entry['day'];
    };
    $list   = array_values( array_filter( $list, function( $a ) use ( $same ) { return ! $same( $a ); } ) );
    $list[] = $entry;
    return count( $list ) > $max ? array_slice( $list, -$max ) : $list;
}

/** The entries for one week, in the order they arrived. */
function sscc_unsynced_for_week( $list, $week_of ) {
    return array_values( array_filter( is_array( $list ) ? $list : [], function( $a ) use ( $week_of ) {
        return ( $a['week_of'] ?? '' ) === $week_of;
    } ) );
}

/**
 * Apply or discard some entries of one archived week. Returns
 * [ kids (with the applied ticks), remaining list, number skipped because the task is gone ].
 */
function sscc_unsynced_resolve( $list, $week_of, $ids, $apply, $kids ) {
    $ids     = array_map( 'strval', (array) $ids );
    $rest    = [];
    $skipped = 0;
    foreach ( is_array( $list ) ? $list : [] as $a ) {
        if ( ( $a['week_of'] ?? '' ) !== $week_of || ! in_array( (string) ( $a['id'] ?? '' ), $ids, true ) ) {
            $rest[] = $a;
            continue;
        }
        if ( ! $apply ) continue;
        $next = sscc_set_kid_check( $kids, $a['kid_id'] ?? '', $a['task_id'] ?? '', $a['day'] ?? '', ! empty( $a['value'] ) );
        if ( $next === null ) $skipped++;
        else $kids = $next;
    }
    return [ $kids, $rest, $skipped ];
}
