<?php
/**
 * uninstall.php: data is removed only when the setting asks for it.
 *
 * The test suite turns DROP TABLE into DROP TEMPORARY TABLE, so the queries
 * are recorded instead of checking that the tables are gone.
 *
 * @package SuperStarChoreChart
 */

/**
 * Uninstall.
 */
class UninstallTest extends SSCC_TestCase {

	/**
	 * Queries run during uninstall.
	 *
	 * @var string[]
	 */
	private $queries = array();

	public function record( $query ) {
		$this->queries[] = $query;
		return $query;
	}

	private function uninstall() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'super-star-chore-chart/super-star-chore-chart.php' );
		}
		$this->queries = array();
		add_filter( 'query', array( $this, 'record' ) );
		include SSCC_DIR . 'uninstall.php';
		remove_filter( 'query', array( $this, 'record' ) );
		return implode( "\n", $this->queries );
	}

	public function test_keeps_everything_by_default() {
		update_option( 'sscc_settings', array( 'poll_interval' => 15 ) );
		$sql = $this->uninstall();
		$this->assertStringNotContainsString( 'DROP TABLE', $sql );
		$this->assertNotFalse( get_option( 'sscc_settings' ) );
	}

	public function test_deletes_tables_and_options_when_asked() {
		global $wpdb;
		update_option( 'sscc_settings', array( 'delete_on_uninstall' => 1 ) );
		$sql = $this->uninstall();
		foreach ( array( 'sscc_users', 'sscc_families', 'sscc_members', 'sscc_chart_data', 'sscc_archives' ) as $table ) {
			$this->assertStringContainsString( $wpdb->prefix . $table, $sql );
		}
		$this->assertFalse( get_option( 'sscc_settings' ) );
		$this->assertFalse( get_option( 'sscc_db_version' ) );
	}
}
