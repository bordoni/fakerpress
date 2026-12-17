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
	 * Verify that the seed is applied when the generator is built after the seed is set.
	 *
	 * @test
	 */
	public function it_should_apply_the_seed_when_the_generator_is_built_later(): void {
		$module = make( Post::class )->set_locale( null );
		$module->set_seed( 21 );

		$first = [ $module->get_faker()->sentence(), $module->get_faker()->word() ];

		// Changing the locale drops the generator, so the next one is built with the seed.
		$module->set_seed( 21 )->set_locale( 'fr_FR' )->set_locale( null );

		$this->assertSame( $first, [ $module->get_faker()->sentence(), $module->get_faker()->word() ] );
	}

	/**
	 * Verify that the seed survives a locale change that rebuilds the generator.
	 *
	 * @test
	 */
	public function it_should_keep_the_seed_when_the_locale_rebuilds_the_generator(): void {
		$module = make( Post::class )->set_locale( 'fr_FR' );
		$module->set_seed( 7 );
		$french_first = [ $module->get_faker()->sentence(), $module->get_faker()->word() ];

		$module = $module->set_locale( 'en_US' );
		$module->get_faker()->sentence();
		$module->set_seed( 7 );

		// The rebuild on the next call must seed the new generator again, not continue the old stream.
		$module->set_locale( 'fr_FR' );

		$this->assertSame( $french_first, [ $module->get_faker()->sentence(), $module->get_faker()->word() ] );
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
	 * Verify that set_seed() is chainable.
	 *
	 * @test
	 */
	public function it_should_return_the_module_from_set_seed(): void {
		$module = make( Post::class );

		$this->assertSame( $module, $module->set_seed( 1 ) );
	}
}
