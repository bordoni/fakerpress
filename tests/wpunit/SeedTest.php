<?php
/**
 * Tests for deriving a batch seed from a run seed.
 *
 * @since 0.12.2
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests;

use FakerPress\Seed;

/**
 * Class SeedTest
 *
 * Tests that Seed::derive() is stable and spread out across batches and modules.
 *
 * @since 0.12.2
 */
class SeedTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Verify that the same seed and parts always derive the same batch seed.
	 *
	 * @test
	 */
	public function it_should_derive_the_same_seed_for_the_same_parts(): void {
		$this->assertSame(
			Seed::derive( 42, 'batch', '0', 'posts' ),
			Seed::derive( 42, 'batch', '0', 'posts' )
		);
		$this->assertSame(
			Seed::derive( 0, 'batch', '3', 'meta' ),
			Seed::derive( 0, 'batch', '3', 'meta' )
		);
	}

	/**
	 * Verify that the derived seed is a non-negative int Faker accepts.
	 *
	 * @test
	 */
	public function it_should_derive_a_non_negative_integer(): void {
		foreach ( [ 0, 1, 42, PHP_INT_MAX ] as $seed ) {
			$derived = Seed::derive( $seed, 'batch', '0', 'posts' );

			$this->assertIsInt( $derived );
			$this->assertGreaterThanOrEqual( 0, $derived );
			$this->assertLessThanOrEqual( 268435455, $derived );
		}
	}

	/**
	 * Verify that a different batch, module or run seed derives a different seed.
	 *
	 * @test
	 */
	public function it_should_derive_a_different_seed_for_different_parts(): void {
		$base = Seed::derive( 42, 'batch', '0', 'posts' );

		$this->assertNotSame( $base, Seed::derive( 43, 'batch', '0', 'posts' ) );
		$this->assertNotSame( $base, Seed::derive( 42, 'batch', '1', 'posts' ) );
		$this->assertNotSame( $base, Seed::derive( 42, 'batch', '0', 'meta' ) );
		$this->assertNotSame( $base, Seed::derive( 42, 'batch', '0', 'attachment' ) );
	}
}
