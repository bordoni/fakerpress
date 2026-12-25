<?php
/**
 * Tests for seeding the Faker generator of a module.
 *
 * @since 0.12.2
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Factory;
use FakerPress\Module\Meta;
use FakerPress\Module\Post;

use function FakerPress\make;

/**
 * Class ModuleSeedTest
 *
 * Tests that a seeded module repeats its values, keeps the seed across a locale change,
 * treats zero as a seed and goes back to random values when the seed is cleared.
 *
 * @since 0.12.2
 */
class ModuleSeedTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Clear the seed and locale on the singleton modules between tests.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( [ 'posts', 'users', 'terms', 'comments', 'attachments' ] as $slug ) {
			make( Factory::class )->get( $slug )->set_seed( null )->set_locale( null );
		}
		make( Meta::class )->set_seed( null )->set_locale( null );

		parent::tear_down();
	}

	/**
	 * Verify that the same seed repeats the same values.
	 *
	 * @test
	 */
	public function it_should_repeat_the_same_values_for_the_same_seed(): void {
		$module = make( Post::class );

		$module->set_seed( 42 );
		$first = [ $module->get_faker()->sentence(), $module->get_faker()->paragraph(), $module->get_faker()->word() ];

		$module->set_seed( 42 );
		$second = [ $module->get_faker()->sentence(), $module->get_faker()->paragraph(), $module->get_faker()->word() ];

		$this->assertSame( 42, $module->get_seed() );
		$this->assertSame( $first, $second );

		$module->set_seed( 43 );
		$third = [ $module->get_faker()->sentence(), $module->get_faker()->paragraph(), $module->get_faker()->word() ];

		$this->assertNotSame( $first, $third );
	}

	/**
	 * Verify that zero is a seed, not the same as no seed.
	 *
	 * @test
	 */
	public function it_should_treat_zero_as_a_seed(): void {
		$module = make( Post::class );

		$module->set_seed( 0 );
		$this->assertSame( 0, $module->get_seed() );
		$first = [ $module->get_faker()->sentence(), $module->get_faker()->word() ];

		$module->set_seed( 0 );
		$this->assertSame( $first, [ $module->get_faker()->sentence(), $module->get_faker()->word() ] );
	}

	/**
	 * Verify that setting a seed on a module that has no generator yet applies it right away.
	 *
	 * @test
	 */
	public function it_should_apply_the_seed_when_the_module_has_no_generator_yet(): void {
		$module = make( Post::class )->set_locale( null );
		$module->set_seed( 21 );

		$first = [ $module->get_faker()->sentence(), $module->get_faker()->word() ];

		$module->set_seed( 21 );

		$this->assertSame( $first, [ $module->get_faker()->sentence(), $module->get_faker()->word() ] );
	}

	/**
	 * Verify that a locale change rebuilds the generator without rewinding the seeded stream.
	 *
	 * A rewind would make meta values generated after a locale change start over from the batch seed and
	 * depend on whether the meta module already had a generator from an earlier request.
	 *
	 * @test
	 */
	public function it_should_keep_the_stream_when_the_locale_rebuilds_the_generator(): void {
		$module = make( Post::class )->set_locale( null )->set_seed( 7 );

		$first = $module->get_faker()->word();

		// Switching to the default locale rebuilds the generator; the stream carries on at the second draw.
		$module->set_locale( 'en_US' );
		$second = $module->get_faker()->word();

		$module->set_seed( 7 );
		$expected = [ $module->get_faker()->word(), $module->get_faker()->word() ];

		$this->assertSame( $expected[0], $first );
		$this->assertSame( $expected[1], $second );
	}

	/**
	 * Verify that clearing the seed makes the values random again.
	 *
	 * @test
	 */
	public function it_should_go_back_to_random_values_when_the_seed_is_cleared(): void {
		$module = make( Post::class );
		$module->set_seed( 42 );
		$module->get_faker()->sentence();

		$module->set_seed( null );
		$this->assertNull( $module->get_seed() );
		$this->assertNotNull( $module->get_faker() );

		$first = [ $module->get_faker()->sentence(), $module->get_faker()->paragraph() ];

		$module->set_seed( null );

		$this->assertNotSame( $first, [ $module->get_faker()->sentence(), $module->get_faker()->paragraph() ] );
	}

	/**
	 * Verify that clearing the seed after a locale change resets the shared random source.
	 *
	 * A locale change drops the cached generator, so clearing the seed then has to reach a fresh one.
	 *
	 * @test
	 */
	public function it_should_reset_randomness_when_the_seed_is_cleared_after_a_locale_change(): void {
		$module = make( Post::class )->set_locale( null );
		$module->set_seed( 42 );
		$module->get_faker()->word();

		$module->set_locale( 'en_US' )->set_seed( null );
		$this->assertNull( $module->get_seed() );

		$cleared = [ $module->get_faker()->sentence(), $module->get_faker()->sentence(), $module->get_faker()->sentence() ];

		$module->set_seed( 42 );
		$module->get_faker()->word();
		$seeded = [ $module->get_faker()->sentence(), $module->get_faker()->sentence(), $module->get_faker()->sentence() ];

		$this->assertNotSame( $seeded, $cleared );
	}

	/**
	 * Verify that set_seed() is chainable.
	 *
	 * @test
	 */
	public function it_should_return_the_module_from_set_seed(): void {
		$module = make( Post::class );

		$this->assertSame( $module, $module->set_seed( 1 ) );
	}
}
