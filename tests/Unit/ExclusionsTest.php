<?php
/**
 * Exclusion list fingerprints and validation.
 *
 * @package IWorksIE\SearchReplace
 */

namespace IWorksIE\SearchReplace\Tests\Unit;

use IWorksIE\SearchReplace\Support\Exclusions;
use PHPUnit\Framework\TestCase;

final class ExclusionsTest extends TestCase {

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function samples() {
		return array(
			array(
				'table'   => 'wp_posts',
				'column'  => 'post_content',
				'key'     => '12',
				'row_key' => array( 'ID' => '12' ),
			),
			array(
				'table'   => 'wp_posts',
				'column'  => 'post_excerpt',
				'key'     => '12',
				'row_key' => array( 'ID' => 12 ),
			),
		);
	}

	public function test_fingerprint_treats_string_and_int_keys_as_the_same_cell() {
		$from_array = Exclusions::fingerprint( 'wp_posts', 'post_content', array( 'ID' => 12 ) );
		$from_json  = Exclusions::fingerprint( 'wp_posts', 'post_content', '{"ID":"12"}' );
		$this->assertNotSame( '', $from_array );
		$this->assertSame( $from_array, $from_json );
	}

	public function test_validate_keeps_a_sample_row_and_rejects_a_forged_item() {
		$built = Exclusions::validate(
			array(
				array(
					'table'  => 'wp_posts',
					'column' => 'post_content',
					'key'    => '{"ID":"12"}',
				),
				array(
					'table'  => 'wp_posts',
					'column' => 'post_content',
					'key'    => '{"ID":"99999"}',
				),
			),
			$this->samples()
		);
		$this->assertCount( 1, $built['items'] );
		$this->assertSame( 'wp_posts', $built['items'][0]['table'] );
		$this->assertSame( 'post_content', $built['items'][0]['column'] );
		$this->assertSame( array( 'ID' => '12' ), $built['items'][0]['key'] );
		$this->assertCount( 1, $built['rejected'] );
		$this->assertSame( '99999', Exclusions::key_array( $built['rejected'][0]['key'] )['ID'] );
	}

	public function test_contains_matches_the_stored_exclusion() {
		$built = Exclusions::validate(
			array(
				array(
					'table'  => 'wp_posts',
					'column' => 'post_excerpt',
					'key'    => array( 'ID' => '12' ),
				),
			),
			$this->samples()
		);
		$this->assertTrue( Exclusions::contains( $built['items'], 'wp_posts', 'post_excerpt', array( 'ID' => 12 ) ) );
		$this->assertFalse( Exclusions::contains( $built['items'], 'wp_posts', 'post_content', array( 'ID' => 12 ) ) );
	}

	public function test_empty_or_unknown_items_are_rejected() {
		$built = Exclusions::validate(
			array(
				'not-an-array',
				array(
					'table'  => '',
					'column' => 'post_content',
					'key'    => '{"ID":"12"}',
				),
			),
			$this->samples()
		);
		$this->assertSame( array(), $built['items'] );
		$this->assertCount( 2, $built['rejected'] );
	}
}
