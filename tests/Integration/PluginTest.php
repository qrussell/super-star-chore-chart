<?php
/**
 * The plugin inside a real WordPress: its tables, activation, the [chore_chart]
 * page and its assets. Runs with the default theme, and again under Divi 4 and
 * Divi 5 in the integration-divi CI job.
 *
 * @package SuperStarChoreChart
 */

/**
 * Plugin basics.
 */
class PluginTest extends SSCC_TestCase {

	public function test_tables_are_created_on_load() {
		global $wpdb;
		foreach ( array( 'sscc_users', 'sscc_families', 'sscc_members', 'sscc_chart_data', 'sscc_archives' ) as $table ) {
			$name = $wpdb->prefix . $table;
			$this->assertSame( $name, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ), "Table $name exists." );
		}
		$this->assertSame( SSCC_DB_VERSION, get_option( 'sscc_db_version' ) );
	}

	public function test_activation_adds_settings_and_the_chart_page_once() {
		delete_option( 'sscc_settings' );
		sscc_activate();
		sscc_activate();

		$this->assertSame( 15, get_option( 'sscc_settings' )['poll_interval'] );
		$pages = get_posts(
			array(
				'post_type'   => 'page',
				'name'        => 'chore-chart',
				'post_status' => 'any',
			)
		);
		$this->assertCount( 1, $pages );
		$this->assertSame( '[chore_chart]', $pages[0]->post_content );
	}

	public function test_shortcode_shows_the_login_form_to_visitors() {
		$html = do_shortcode( '[chore_chart]' );
		$this->assertStringContainsString( 'id="ssc-login-form"', $html );
		$this->assertStringContainsString( 'id="sscc_security_nonce"', $html );
	}

	public function test_chart_page_loads_the_app_and_is_never_cached() {
		$id = $this->page( '<p>Our chores</p>[chore_chart]' );
		$this->visit( $id );

		$this->assertTrue( sscc_is_chart_page() );
		$this->assertTrue( wp_script_is( 'sscc-app', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'sscc-app', 'enqueued' ) );
		$this->assertStringContainsString( 'var SSCC = ', implode( '', (array) wp_scripts()->get_data( 'sscc-app', 'before' ) ) );
		$this->assertStringContainsString( 'id="ssc-login-form"', $this->content_of( $id ) );

		ob_start();
		sscc_mobile_web_app_meta();
		$this->assertStringContainsString( 'action=sscc_manifest', ob_get_clean() );
	}

	public function test_other_pages_load_nothing() {
		$this->visit( $this->page( '<p>About us</p>' ) );
		$this->assertFalse( sscc_is_chart_page() );
		$this->assertFalse( wp_script_is( 'sscc-app', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'sscc-app', 'enqueued' ) );
	}

	public function test_full_width_template_is_offered_and_used() {
		$this->assertArrayHasKey( 'sscc-full-width.php', wp_get_theme()->get_page_templates( null, 'page' ) );

		$id = $this->page( '[chore_chart]', array( '_wp_page_template' => 'sscc-full-width.php' ) );
		$this->go_to( get_permalink( $id ) );
		$this->assertSame( SSCC_DIR . 'templates/full-width.php', apply_filters( 'template_include', get_page_template() ) );
	}
}
