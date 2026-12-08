<?php
/**
 * The View details listing: readme.txt sections and .wordpress-org images.
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false ); }
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $s ) { return esc_html( $s ); }
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $s ) { return (string) $s; }
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
}

require_once dirname( __DIR__, 1 ) . '/includes/class-sscc-update-details.php';

class UpdateDetailsTest extends TestCase {

	private function root() {
		return dirname( __DIR__, 1 );
	}

	public function test_readme_has_every_view_details_tab() {
		$parsed = SSCC_Update_Details::parse( file_get_contents( $this->root() . '/readme.txt' ) );
		foreach ( array( 'description', 'installation', 'faq', 'changelog' ) as $tab ) {
			$this->assertNotEmpty( $parsed['sections'][ $tab ] ?? '', "readme.txt needs a $tab section" );
		}
		$this->assertNotEmpty( $parsed['screenshots'], 'readme.txt needs a Screenshots section' );
		foreach ( array( 'requires at least', 'tested up to', 'requires php', 'stable tag', 'contributors', 'tags' ) as $header ) {
			$this->assertNotEmpty( $parsed['headers'][ $header ] ?? '', "readme.txt needs the $header header" );
		}
		$this->assertNotEmpty( $parsed['short_description'] );
		$this->assertLessThanOrEqual( 150, strlen( $parsed['short_description'] ), 'Short description over 150 characters' );
	}

	public function test_every_screenshot_and_image_exists() {
		$parsed = SSCC_Update_Details::parse( file_get_contents( $this->root() . '/readme.txt' ) );
		$dir    = $this->root() . '/.wordpress-org/';
		foreach ( array_keys( $parsed['screenshots'] ) as $i ) {
			$this->assertFileExists( $dir . 'screenshot-' . ( $i + 1 ) . '.png' );
		}
		$this->assertFileDoesNotExist( $dir . 'screenshot-' . ( count( $parsed['screenshots'] ) + 1 ) . '.png', 'Screenshot without a caption in readme.txt' );
		foreach ( array( 'banner-772x250.png', 'banner-1544x500.png', 'icon-128x128.png', 'icon-256x256.png' ) as $file ) {
			$this->assertFileExists( $dir . $file );
		}
	}

	public function test_markdown_is_escaped_and_formatted() {
		$html = SSCC_Update_Details::inline( 'Use **bold**, *em*, `[code]` and [a link](https://example.com/) <script>' );
		$this->assertStringContainsString( '<strong>bold</strong>', $html );
		$this->assertStringContainsString( '<em>em</em>', $html );
		$this->assertStringContainsString( '<code>[code]</code>', $html );
		$this->assertStringContainsString( '<a href="https://example.com/" target="_blank">a link</a>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}
}
