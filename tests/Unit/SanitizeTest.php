<?php
/**
 * Tests for Sanitize::term().
 *
 * @package Cokama\SearchReplace
 */

namespace Cokama\SearchReplace\Tests\Unit;

use Cokama\SearchReplace\Support\RunConfig;
use Cokama\SearchReplace\Support\Sanitize;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Cokama\SearchReplace\Support\Sanitize
 */
final class SanitizeTest extends TestCase {

	/**
	 * @return array<string,array{0:string,1:string}>
	 */
	public function keep_provider() {
		return array(
			'html'       => array( '<iframe src="x">', '<iframe src="x">' ),
			'urlencoded' => array( '%3A%2F', '%3A%2F' ),
			'ampersand'  => array( 'AT&T', 'AT&T' ),
			'entity'     => array( '&amp;', '&amp;' ),
			'emoji'      => array( "hello \xF0\x9F\x98\x80", "hello \xF0\x9F\x98\x80" ),
			'tab'        => array( "a\tb", "a\tb" ),
			'multiline'  => array( "a\nb\nc", "a\nb\nc" ),
			'crlf'       => array( "a\r\nb", "a\r\nb" ),
		);
	}

	/**
	 * @dataProvider keep_provider
	 * @param string $in  Input.
	 * @param string $out Expected.
	 */
	public function test_keeps_byte_for_byte( $in, $out ) {
		$this->assertSame( $out, Sanitize::term( $in ) );
	}

	public function test_strips_nul_and_bell() {
		$this->assertSame( 'ab', Sanitize::term( "a\0b\x07" ) );
	}

	public function test_invalid_utf8_empty() {
		$this->assertSame( '', Sanitize::term( "a\x80b" ) );
	}

	public function test_non_scalar_empty() {
		$this->assertSame( '', Sanitize::term( array( 'x' ) ) );
	}

	public function test_over_length_marked_for_runconfig() {
		$long = str_repeat( 'x', RunConfig::MAX_LENGTH + 50 );
		$out  = Sanitize::term( $long );
		$this->assertSame( RunConfig::MAX_LENGTH + 1, strlen( $out ) );
	}
}
