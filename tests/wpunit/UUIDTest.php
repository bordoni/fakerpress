<?php
/**
 * Tests for the UUID helper.
 *
 * @since 0.12.1
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests;

use FakerPress\UUID;

/**
 * Class UUIDTest
 *
 * Tests the version 7 UUID layout and the helpers that read it.
 *
 * @since 0.12.1
 */
class UUIDTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Verify that a built UUID has the version 7 layout in canonical form.
	 *
	 * @test
	 */
	public function it_should_build_a_version_7_uuid(): void {
		$uuid = UUID::v7();

		$this->assertMatchesRegularExpression(
			'/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
			$uuid
		);
	}

	/**
	 * Verify that the timestamp given is the one stored in the UUID.
	 *
	 * @test
	 */
	public function it_should_store_the_given_timestamp(): void {
		$timestamp_ms = 1725000000123;
		$uuid         = UUID::v7( $timestamp_ms );

		$this->assertSame( $timestamp_ms, UUID::timestamp_ms( $uuid ) );
	}

	/**
	 * Verify that UUIDs built later sort later.
	 *
	 * @test
	 */
	public function it_should_sort_uuids_by_time(): void {
		$earlier = UUID::v7( 1725000000000 );
		$later   = UUID::v7( 1725000000001 );

		$this->assertLessThan( 0, strcmp( $earlier, $later ) );
	}

	/**
	 * Verify that two UUIDs built in the same millisecond still differ.
	 *
	 * @test
	 */
	public function it_should_keep_the_random_bits(): void {
		$first  = UUID::v7( 1725000000000 );
		$second = UUID::v7( 1725000000000 );

		$this->assertNotSame( $first, $second );
	}

	/**
	 * Verify that version 4 and malformed values are rejected.
	 *
	 * @test
	 */
	public function it_should_reject_values_that_are_not_version_7_uuids(): void {
		$this->assertFalse( UUID::is_v7( wp_generate_uuid4() ) );
		$this->assertFalse( UUID::is_v7( 'not-a-uuid' ) );
		$this->assertFalse( UUID::is_v7( '' ) );
		$this->assertFalse( UUID::is_v7( '01936c1e-8f2a-7c3b-9d4e-5f60718293a' ) );
		$this->assertFalse( UUID::is_v7( UUID::v7() . "\n" ), 'A trailing newline is not part of a UUID.' );
		$this->assertFalse( UUID::is_v7( '01936c1e-8f2a-7c3b-cd4e-5f60718293a4' ), 'The variant bits have to be 10.' );
	}

	/**
	 * Verify that the check accepts uppercase UUIDs, which the endpoints lowercase before use.
	 *
	 * @test
	 */
	public function it_should_accept_uppercase_uuids(): void {
		$uuid = UUID::v7( 1725000000000 );

		$this->assertTrue( UUID::is_v7( strtoupper( $uuid ) ) );
		$this->assertSame( UUID::timestamp_ms( $uuid ), UUID::timestamp_ms( strtoupper( $uuid ) ) );
	}

	/**
	 * Verify that reading the timestamp of a value that is not a version 7 UUID returns null.
	 *
	 * @test
	 */
	public function it_should_return_null_for_an_invalid_timestamp(): void {
		$this->assertNull( UUID::timestamp_ms( wp_generate_uuid4() ) );
		$this->assertNull( UUID::timestamp_ms( 'not-a-uuid' ) );
	}

	/**
	 * Verify that a list of UUIDs sorts in the order of their timestamps, whatever their random bits.
	 *
	 * @test
	 */
	public function it_should_sort_a_list_of_uuids_by_time(): void {
		$expected = [];
		for ( $i = 0; $i < 50; $i++ ) {
			// Steps of 20 ms that cross 2^32 ms, so a carry into the upper timestamp bytes is covered.
			$expected[] = UUID::v7( 4294967000 + $i * 20 );
		}

		$sorted = $expected;
		shuffle( $sorted );
		sort( $sorted, SORT_STRING );

		$this->assertSame( $expected, $sorted );
	}
}
