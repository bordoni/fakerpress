<?php
/**
 * Tests for the legacy Fields factory.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Fields
 */

namespace FakerPress\Tests\Fields;

use FakerPress\Fields\Factory;
use FakerPress\Fields\Raw_Field;

use function FakerPress\make;

/**
 * Class FactoryTest
 *
 * @since 0.11.0
 */
class FactoryTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Expects the deprecation notice of each legacy field file that hasn't loaded yet.
	 *
	 * @since 0.11.0
	 *
	 * @inheritDoc
	 */
	public function setUp(): void {
		parent::setUp();

		// Each legacy field file reports itself once, the first time it loads, so the first test here may load them.
		$files = [
			'src/FakerPress/Fields/Factory.php'         => \FakerPress\Fields\Factory::class,
			'src/FakerPress/Fields/Field_Interface.php' => \FakerPress\Fields\Field_Interface::class,
			'src/FakerPress/Fields/Field_Abstract.php'  => \FakerPress\Fields\Field_Abstract::class,
			'src/FakerPress/Fields/Raw_Field.php'       => \FakerPress\Fields\Raw_Field::class,
			'src/FakerPress/Fields/Fieldset_Field.php'  => \FakerPress\Fields\Fieldset_Field::class,
		];

		foreach ( $files as $file => $class ) {
			if ( ! class_exists( $class, false ) && ! interface_exists( $class, false ) ) {
				$this->setExpectedDeprecated( $file );
			}
		}
	}

	/**
	 * An unknown type gives an empty class name, not a TypeError.
	 *
	 * @test
	 */
	public function it_should_return_an_empty_class_for_an_unknown_type(): void {
		$factory = make( Factory::class );

		$this->assertSame( '', $factory->get_field_class_for_type( 'not-a-type' ) );
		$this->assertFalse( $factory->is_valid_field_config( [ 'type' => 'not-a-type' ] ) );
	}

	/**
	 * A config with an unknown type gives a WP_Error, not an array of errors.
	 *
	 * @test
	 */
	public function it_should_return_an_error_for_a_config_with_an_unknown_type(): void {
		$result = make( Factory::class )->make( [ 'type' => 'not-a-type' ] );

		$this->assertWPError( $result );
		$this->assertSame( 'fakerpress-fields-factory-invalid-type', $result->get_error_code() );
	}

	/**
	 * A known type still builds its field.
	 *
	 * @test
	 */
	public function it_should_build_a_field_for_a_known_type(): void {
		$field = make( Factory::class )->make( [ 'type' => Raw_Field::get_slug() ] );

		$this->assertInstanceOf( Raw_Field::class, $field );
	}

	/**
	 * A null type is still one bad config, and a list may key a field as `type`.
	 *
	 * @test
	 */
	public function it_should_tell_a_bad_config_from_a_list_keyed_by_type(): void {
		$factory = make( Factory::class );

		$this->assertWPError( $factory->make( [ 'type' => null ] ) );

		$list = $factory->make( [ 'type' => [ 'type' => Raw_Field::get_slug() ] ] );

		$this->assertIsArray( $list );
		$this->assertInstanceOf( Raw_Field::class, $list['type'] );
	}
}
