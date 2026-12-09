<?php
if ( ! defined( "ABSPATH" ) ) exit; // only runs under tests/bootstrap.php
use PHPUnit\Framework\TestCase;

final class ChartTest extends TestCase {

    private function task( $id, $name, $scope = 'shared', $checks = [] ) {
        return [ 'id' => $id, 'name' => $name, 'isPaid' => false, 'amount' => 0, 'unit' => 'day', 'scope' => $scope,
                 'checks' => array_merge( sscc_empty_checks(), $checks ) ];
    }

    private function defs() {
        return [
            [ 'id' => 'c1', 'name' => 'Morning', 'isPaidCat' => false, 'tasks' => [ $this->task( 't1', 'Make bed' ) ] ],
            [ 'id' => 'c2', 'name' => 'Evening', 'isPaidCat' => false, 'tasks' => [ $this->task( 't2', 'Dishes' ) ] ],
        ];
    }

    private function taskNames( $kid ) {
        $out = [];
        foreach ( $kid['categories'] as $c ) foreach ( $c['tasks'] as $t ) $out[] = $c['id'] . ':' . $t['name'];
        return $out;
    }

    public function test_new_family_kid_matches_template_ids() {
        $data = sscc_new_family_data( 'kid_1' );
        $this->assertSame( array_column( $data['defaults'], 'id' ), array_column( $data['kids'][0]['categories'], 'id' ) );
        $this->assertSame( $data['defaults'][0]['tasks'][0]['id'], $data['kids'][0]['categories'][0]['tasks'][0]['id'] );
    }

    public function test_personal_task_survives_template_save_in_new_family() {
        $data = sscc_new_family_data( 'kid_1' );
        $kid  = $data['kids'][0];
        $kid['categories'][0]['tasks'][] = $this->task( 'p1', 'Feed fish', 'personal', [ 'mon' => true ] );

        $merged = sscc_merge_kid_with_defaults( $kid, $data['defaults'], true );
        $this->assertContains( $data['defaults'][0]['id'] . ':Feed fish', $this->taskNames( $merged ) );
    }

    public function test_merge_keeps_shared_checks_when_asked() {
        $kid = [ 'id' => 'k', 'name' => 'A', 'categories' => sscc_clone_defaults( $this->defs() ) ];
        $kid['categories'][0]['tasks'][0]['checks']['tue'] = true;

        $this->assertTrue( sscc_merge_kid_with_defaults( $kid, $this->defs(), true )['categories'][0]['tasks'][0]['checks']['tue'] );
        $this->assertFalse( sscc_merge_kid_with_defaults( $kid, $this->defs(), false )['categories'][0]['tasks'][0]['checks']['tue'] );
    }

    public function test_archive_merge_clears_personal_checks_but_keeps_task() {
        $kid = [ 'id' => 'k', 'name' => 'A', 'categories' => sscc_clone_defaults( $this->defs() ) ];
        $kid['categories'][1]['tasks'][] = $this->task( 'p1', 'Piano', 'personal', [ 'wed' => true ] );

        $merged = sscc_merge_kid_with_defaults( $kid, $this->defs(), false );
        $piano  = $merged['categories'][1]['tasks'][1];
        $this->assertSame( 'Piano', $piano['name'] );
        $this->assertFalse( $piano['checks']['wed'] );
    }

    public function test_personal_task_kept_when_its_category_is_removed_from_template() {
        $kid = [ 'id' => 'k', 'name' => 'A', 'categories' => sscc_clone_defaults( $this->defs() ) ];
        $kid['categories'][1]['tasks'][] = $this->task( 'p1', 'Piano', 'personal' );

        $defs = [ $this->defs()[0] ]; // "Evening" deleted from the template
        $merged = sscc_merge_kid_with_defaults( $kid, $defs, true );
        $this->assertSame( [ 'c1:Make bed', 'c2:Piano' ], $this->taskNames( $merged ) );
    }

    public function test_removed_shared_task_is_dropped() {
        $kid  = [ 'id' => 'k', 'name' => 'A', 'categories' => sscc_clone_defaults( $this->defs() ) ];
        $defs = $this->defs();
        $defs[1]['tasks'] = [];
        $this->assertSame( [ 'c1:Make bed' ], $this->taskNames( sscc_merge_kid_with_defaults( $kid, $defs, true ) ) );
    }

    public function test_align_repairs_mismatched_ids_by_name() {
        $kid = [ 'id' => 'k', 'name' => 'A', 'categories' => [
            [ 'id' => 'old1', 'name' => 'morning ', 'isPaidCat' => false, 'tasks' => [
                [ 'id' => 'x1', 'name' => 'Make bed', 'checks' => [ 'mon' => true ] ],     // old data: no scope
                $this->task( 'p1', 'Feed fish', 'personal' ),
                [ 'id' => 'x2', 'name' => 'Something custom', 'checks' => [] ],            // no template match
            ] ],
        ] ];

        $fixed = sscc_align_kid_to_defaults( $kid, $this->defs() );
        $cat   = $fixed['categories'][0];
        $this->assertSame( 'c1', $cat['id'] );
        $this->assertSame( [ 't1', 'shared' ], [ $cat['tasks'][0]['id'], $cat['tasks'][0]['scope'] ] );
        $this->assertSame( 'personal', $cat['tasks'][2]['scope'] );

        // After repair, a template save keeps the custom and personal tasks and the shared check.
        $merged = sscc_merge_kid_with_defaults( $fixed, $this->defs(), true );
        $this->assertSame( [ 'c1:Make bed', 'c1:Feed fish', 'c1:Something custom', 'c2:Dishes' ], $this->taskNames( $merged ) );
        $this->assertTrue( $merged['categories'][0]['tasks'][0]['checks']['mon'] );
    }

    public function test_sanitize_kids_whitelists_fields_and_types() {
        $kids = sscc_sanitize_kids( [ [
            'id' => 'kid_1"><script>', 'name' => '<b>Sam</b>', 'evil' => 1,
            'categories' => [ [ 'id' => 'c1', 'name' => 'Cat', 'isPaidCat' => 'yes', 'tasks' => [
                [ 'id' => 't1', 'name' => 'Task', 'amount' => '"><img>', 'unit' => 'hour', 'scope' => 'x', 'checks' => [ 'mon' => 1, 'foo' => true ] ],
                [ 'id' => 't2', 'amount' => 99999 ],
                'not a task',
            ] ] ],
        ] ] );

        $this->assertSame( [ 'id', 'name', 'categories' ], array_keys( $kids[0] ) );
        $this->assertSame( 'kid_1script', $kids[0]['id'] );
        $this->assertSame( 'Sam', $kids[0]['name'] );
        $t = $kids[0]['categories'][0]['tasks'];
        $this->assertCount( 2, $t );
        $this->assertSame( 0.0, $t[0]['amount'] );
        $this->assertSame( [ 'day', 'shared' ], [ $t[0]['unit'], $t[0]['scope'] ] );
        $this->assertSame( array_keys( sscc_empty_checks() ), array_keys( $t[0]['checks'] ) );
        $this->assertTrue( $t[0]['checks']['mon'] );
        $this->assertArrayNotHasKey( 'foo', $t[0]['checks'] );
        $this->assertEquals( SSCC_MAX_AMOUNT, $t[1]['amount'] );
    }

    public function test_decode_json_field_limits() {
        $this->assertNull( sscc_decode_json_field( '' ) );
        $this->assertNull( sscc_decode_json_field( 'not json' ) );
        $this->assertNull( sscc_decode_json_field( '"string"' ) );
        $this->assertNull( sscc_decode_json_field( str_repeat( ' ', SSCC_MAX_JSON_SIZE + 1 ) . '[]' ) );
        $this->assertSame( [ 1 ], sscc_decode_json_field( '[1]' ) );
    }

    public function test_monday_of_week_uses_site_time_zone() {
        $GLOBALS['sscc_test_tz'] = 'America/Chicago';
        $this->assertSame( '2026-11-23', sscc_monday_of_week( '2026-11-29' ) ); // Sunday
        $this->assertSame( '2026-11-30', sscc_monday_of_week( '2026-11-30' ) ); // Monday
        $this->assertSame( '2026-11-23', sscc_monday_of_week( '2026-11-25' ) );
        $GLOBALS['sscc_test_tz'] = 'UTC';
    }

    public function test_next_week_never_falls_behind_today() {
        $this->assertSame( '2026-11-30', sscc_next_week_of( '2026-11-23', '2026-11-23' ) );
        $this->assertSame( '2026-11-23', sscc_next_week_of( '2026-10-05', '2026-11-23' ) );
        $this->assertSame( '2026-12-07', sscc_next_week_of( '2026-11-30', '2026-11-23' ) );
    }

    public function test_kid_earnings_per_day_flat_and_paid_category() {
        $kid = [ 'id' => 'k', 'name' => 'A', 'categories' => [
            [ 'id' => 'c1', 'name' => 'Chores', 'isPaidCat' => false, 'tasks' => [
                [ 'id' => 't1', 'isPaid' => true,  'amount' => 0.5, 'unit' => 'day',  'checks' => [ 'mon' => true, 'tue' => true, 'wed' => false ] ],
                [ 'id' => 't2', 'isPaid' => true,  'amount' => 3,   'unit' => 'flat', 'checks' => [ 'fri' => true, 'sat' => true ] ],
                [ 'id' => 't3', 'isPaid' => false, 'amount' => 9,   'unit' => 'day',  'checks' => [ 'mon' => true ] ],
            ] ],
            [ 'id' => 'c2', 'name' => 'Gigs', 'isPaidCat' => true, 'tasks' => [
                [ 'id' => 't4', 'isPaid' => false, 'amount' => 0.25, 'unit' => 'day', 'checks' => [ 'sun' => true ] ],
            ] ],
        ] ];
        $this->assertSame( 4.25, sscc_kid_earnings( $kid ) );
        $this->assertSame( [ [ 'kid_id' => 'k', 'name' => 'A', 'total' => 4.25 ] ], sscc_week_earnings( [ $kid, 'junk' ] ) );
    }

    public function test_set_kid_check_sets_one_box_only() {
        $kids = [ [ 'id' => 'k1', 'name' => 'A', 'categories' => sscc_clone_defaults( $this->defs() ) ],
                  [ 'id' => 'k2', 'name' => 'B', 'categories' => sscc_clone_defaults( $this->defs() ) ] ];
        $out  = sscc_set_kid_check( $kids, 'k2', 't2', 'wed', true );
        $this->assertTrue( $out[1]['categories'][1]['tasks'][0]['checks']['wed'] );
        $this->assertFalse( $out[1]['categories'][1]['tasks'][0]['checks']['tue'] );
        $this->assertFalse( $out[0]['categories'][1]['tasks'][0]['checks']['wed'] );

        $back = sscc_set_kid_check( $out, 'k2', 't2', 'wed', false );
        $this->assertFalse( $back[1]['categories'][1]['tasks'][0]['checks']['wed'] );
    }

    public function test_set_kid_check_returns_null_for_missing_task_kid_or_bad_day() {
        $kids = [ [ 'id' => 'k1', 'name' => 'A', 'categories' => sscc_clone_defaults( $this->defs() ) ] ];
        $this->assertNull( sscc_set_kid_check( $kids, 'k1', 'gone', 'mon', true ) );
        $this->assertNull( sscc_set_kid_check( $kids, 'nope', 't1', 'mon', true ) );
        $this->assertNull( sscc_set_kid_check( $kids, 'k1', 't1', 'someday', true ) );
    }

    private function late( $id, $week, $task, $day, $value ) {
        return [ 'id' => $id, 'week_of' => $week, 'kid_id' => 'k1', 'task_id' => $task, 'day' => $day, 'value' => $value ];
    }

    public function test_unsynced_add_keeps_one_entry_per_box_and_caps_the_list() {
        $list = sscc_unsynced_add( [], $this->late( 'u1', '2026-12-07', 't1', 'mon', true ) );
        $list = sscc_unsynced_add( $list, $this->late( 'u2', '2026-12-07', 't2', 'mon', true ) );
        $list = sscc_unsynced_add( $list, $this->late( 'u3', '2026-12-07', 't1', 'mon', false ) );
        $this->assertSame( [ 'u2', 'u3' ], array_column( $list, 'id' ) );
        $this->assertFalse( $list[1]['value'] );

        $list = sscc_unsynced_add( $list, $this->late( 'u4', '2026-11-30', 't1', 'tue', true ), 2 );
        $this->assertSame( [ 'u3', 'u4' ], array_column( $list, 'id' ) );
        $this->assertSame( [ 'u4' ], array_column( sscc_unsynced_for_week( $list, '2026-11-30' ), 'id' ) );
    }

    public function test_unsynced_resolve_applies_or_discards_only_the_chosen_week_and_ids() {
        $kids = [ [ 'id' => 'k1', 'name' => 'A', 'categories' => sscc_clone_defaults( $this->defs() ) ] ];
        $list = [ $this->late( 'u1', '2026-12-07', 't1', 'mon', true ), $this->late( 'u2', '2026-12-07', 'gone', 'mon', true ),
                  $this->late( 'u3', '2026-12-07', 't2', 'fri', true ), $this->late( 'u4', '2026-11-30', 't1', 'mon', true ) ];

        list( $out, $rest, $skipped ) = sscc_unsynced_resolve( $list, '2026-12-07', [ 'u1', 'u2', 'u4' ], true, $kids );
        $this->assertTrue( $out[0]['categories'][0]['tasks'][0]['checks']['mon'] );
        $this->assertFalse( $out[0]['categories'][1]['tasks'][0]['checks']['fri'] ); // u3 not chosen
        $this->assertSame( 1, $skipped );                                            // u2: task removed
        $this->assertSame( [ 'u3', 'u4' ], array_column( $rest, 'id' ) );            // u4 is another week

        list( $same, $rest2 ) = sscc_unsynced_resolve( $rest, '2026-12-07', [ 'u3' ], false, $kids );
        $this->assertSame( $kids, $same );
        $this->assertSame( [ 'u4' ], array_column( $rest2, 'id' ) );
    }
}
