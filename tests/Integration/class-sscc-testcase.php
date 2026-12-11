<?php
/**
 * Base class for the integration tests: no test reaches the internet, and
 * helpers to make a chart page and render it.
 *
 * @package SuperStarChoreChart
 */

/**
 * Integration test case.
 */
abstract class SSCC_TestCase extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_filter( 'pre_http_request', array( $this, 'no_http' ), 10, 3 );
		// Divi 5 asks WordPress.org for translations on every front-end load;
		// answer with none instead of a failed request (which raises a warning).
		add_filter( 'translations_api', array( $this, 'no_translations' ) );
		$_SERVER['HTTP_HOST']   = WP_TESTS_DOMAIN;
		$_SERVER['REQUEST_URI'] = '/';
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'no_http' ), 10 );
		remove_filter( 'translations_api', array( $this, 'no_translations' ) );
		$this->reset_assets();
		parent::tear_down();
	}

	/**
	 * Every HTTP request fails: the plugin must not need the internet to render.
	 *
	 * @param false|array $pre  Short-circuit value.
	 * @param array       $args Request arguments.
	 * @param string      $url  URL.
	 * @return WP_Error
	 */
	public function no_http( $pre, $args, $url ) {
		return new WP_Error( 'http_request_failed', 'No internet in tests: ' . $url );
	}

	/**
	 * No translations to install.
	 *
	 * @return array
	 */
	public function no_translations() {
		return array( 'translations' => array() );
	}

	/**
	 * Make a published page.
	 *
	 * @param string $content Post content.
	 * @param array  $meta    Post meta.
	 * @return int Page id.
	 */
	protected function page( $content, array $meta = array() ) {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $content,
				'meta_input'   => $meta,
			)
		);
	}

	/**
	 * Visit a page and run the front end's script hooks, as WordPress does
	 * when it renders the page.
	 *
	 * @param int $id Page id.
	 */
	protected function visit( $id ) {
		$this->reset_assets();
		$this->go_to( get_permalink( $id ) );
		do_action( 'wp_enqueue_scripts' );
	}

	/**
	 * The page's content as the theme prints it (the_content filters).
	 *
	 * @param int $id Page id.
	 * @return string
	 */
	protected function content_of( $id ) {
		$post = get_post( $id );
		setup_postdata( $post );
		$html = apply_filters( 'the_content', $post->post_content );
		wp_reset_postdata();
		return $html;
	}

	/**
	 * Forget enqueued scripts and styles between visits.
	 */
	protected function reset_assets() {
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}
}
