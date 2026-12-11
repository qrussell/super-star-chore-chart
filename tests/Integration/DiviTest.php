<?php
/**
 * The chore chart inside the real Divi theme. Runs only when Divi is installed
 * in the test site and active (SSCC_TEST_THEME=Divi), which the integration-divi
 * CI job does twice, with Divi 4 and with Divi 5, from the private test fixtures
 * repository (gitlab.cielocloud.dev/lab/wp-test-fixtures, themes/divi4/ and
 * themes/divi5/). Elsewhere these tests are skipped.
 *
 * Parents put [chore_chart] in a Divi Text or Code module, so the plugin has to
 * find the shortcode inside Divi's layout to load its app, and Divi has to
 * render it.
 *
 * @package SuperStarChoreChart
 */

/**
 * Real Divi.
 */
class DiviTest extends SSCC_TestCase {

	public function set_up() {
		parent::set_up();
		if ( 'Divi' !== get_template() ) {
			$this->markTestSkipped( 'Divi is not installed: run with SSCC_TEST_THEME=Divi (see tests/README.md).' );
		}
	}

	/**
	 * What Divi loaded, for failure messages.
	 *
	 * @return string
	 */
	private function divi_state() {
		return wp_json_encode(
			array(
				'divi_version'     => wp_get_theme( 'Divi' )->get( 'Version' ),
				'et_builder_ready' => did_action( 'et_builder_ready' ),
				'd5_enabled'       => $this->is_divi5(),
				'et_pb_text'       => shortcode_exists( 'et_pb_text' ),
				'chore_chart'      => shortcode_exists( 'chore_chart' ),
				'chart_page'       => sscc_is_chart_page(),
			)
		);
	}

	private function is_divi5() {
		return function_exists( 'et_builder_d5_enabled' ) && et_builder_d5_enabled();
	}

	/**
	 * Divi loads its builder modules on the front end; make sure they are there.
	 */
	private function load_builder() {
		if ( ! did_action( 'et_builder_ready' ) && function_exists( 'et_builder_add_main_elements' ) ) {
			et_builder_add_main_elements();
		}
	}

	/**
	 * A Divi 4 layout (shortcodes, as the Divi 4 builder saves it).
	 *
	 * @param string $module 'text' or 'code'.
	 * @return int Page id.
	 */
	private function divi4_page( $module = 'text' ) {
		$inner = 'code' === $module
			? '[et_pb_code _builder_version="4.27.6"][chore_chart][/et_pb_code]'
			: '[et_pb_text _builder_version="4.27.6"]<p>Our chores</p><p>[chore_chart]</p>[/et_pb_text]';
		return $this->page(
			'[et_pb_section fb_built="1" _builder_version="4.27.6"][et_pb_row _builder_version="4.27.6"]'
			. '[et_pb_column type="4_4" _builder_version="4.27.6"]' . $inner
			. '[/et_pb_column][/et_pb_row][/et_pb_section]',
			array( '_et_pb_use_builder' => 'on' )
		);
	}

	/**
	 * A Divi 5 layout (blocks, as the Divi 5 builder saves it).
	 *
	 * @return int Page id.
	 */
	private function divi5_page() {
		$text = array( 'content' => array( 'innerContent' => array( 'desktop' => array( 'value' => '<p>Our chores</p><p>[chore_chart]</p>' ) ) ) );
		return $this->page(
			'<!-- wp:divi/placeholder --><!-- wp:divi/section --><!-- wp:divi/row -->'
			. '<!-- wp:divi/column {"module":{"advanced":{"type":{"desktop":{"value":"4_4"}}}}} -->'
			. '<!-- wp:divi/text ' . wp_json_encode( $text ) . ' /-->'
			. '<!-- /wp:divi/column --><!-- /wp:divi/row --><!-- /wp:divi/section --><!-- /wp:divi/placeholder -->',
			array( '_et_pb_use_builder' => 'on' )
		);
	}

	public function test_divi_is_active() {
		$this->assertSame( 'Divi', get_template() );
		$this->assertTrue( function_exists( 'et_setup_theme' ) || defined( 'ET_CORE_VERSION' ), 'Divi\'s code is loaded. ' . $this->divi_state() );
	}

	public function test_divi4_text_module_loads_the_app() {
		$id = $this->divi4_page( 'text' );
		$this->visit( $id );
		$this->assertTrue( sscc_is_chart_page(), 'The chart page is found inside a Divi Text module. ' . $this->divi_state() );
		$this->assertTrue( wp_script_is( 'sscc-app', 'enqueued' ), $this->divi_state() );
		$this->assertTrue( wp_style_is( 'sscc-app', 'enqueued' ), $this->divi_state() );
	}

	public function test_divi4_text_module_renders_the_chart() {
		$id = $this->divi4_page( 'text' );
		$this->visit( $id );
		$this->load_builder();
		$html = $this->content_of( $id );
		$this->assertStringContainsString( 'id="ssc-login-form"', $html, $this->divi_state() );
		$this->assertStringNotContainsString( '[chore_chart]', $html, 'The shortcode is not left as text. ' . $this->divi_state() );
	}

	public function test_divi4_code_module_renders_the_chart() {
		$id = $this->divi4_page( 'code' );
		$this->visit( $id );
		$this->load_builder();
		$this->assertTrue( sscc_is_chart_page(), $this->divi_state() );
		$this->assertStringContainsString( 'id="ssc-login-form"', $this->content_of( $id ), $this->divi_state() );
	}

	public function test_divi5_text_module_loads_the_app() {
		if ( ! $this->is_divi5() ) {
			$this->markTestSkipped( 'This Divi is not Divi 5.' );
		}
		$id = $this->divi5_page();
		$this->visit( $id );
		$this->assertTrue( sscc_is_chart_page(), 'The chart page is found inside a Divi 5 Text module. ' . $this->divi_state() );
		$this->assertTrue( wp_script_is( 'sscc-app', 'enqueued' ), $this->divi_state() );
	}

	public function test_divi5_text_module_renders_the_chart() {
		if ( ! $this->is_divi5() ) {
			$this->markTestSkipped( 'This Divi is not Divi 5.' );
		}
		$id = $this->divi5_page();
		$this->visit( $id );
		$html = $this->content_of( $id );
		$this->assertStringContainsString( 'id="ssc-login-form"', $html, $this->divi_state() );
		$this->assertStringNotContainsString( '[chore_chart]', $html, $this->divi_state() );
	}

	public function test_full_width_template_renders_with_divi_header_and_footer() {
		$id = $this->page( '[chore_chart]', array( '_wp_page_template' => 'sscc-full-width.php' ) );
		$this->visit( $id );
		$template = apply_filters( 'template_include', get_page_template() );
		$this->assertSame( SSCC_DIR . 'templates/full-width.php', $template );

		ob_start();
		include $template;
		$html = ob_get_clean();
		$this->assertStringContainsString( 'id="ssc-login-form"', $html, $this->divi_state() );
		$this->assertStringContainsString( 'id="page-container"', $html, 'Divi\'s header is printed. ' . $this->divi_state() );
	}
}
