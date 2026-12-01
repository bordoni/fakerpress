<?php
/**
 * Tests for the generation config file loader.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Tests\CLI
 */

namespace FakerPress\Tests\CLI;

use FakerPress\CLI\Argument_Parser;
use FakerPress\CLI\Config_File;
use FakerPress\Exceptions\Invalid_Config_Exception;

/**
 * Class ConfigFileTest
 *
 * @since 0.11.2
 */
class ConfigFileTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * The loader under test.
	 *
	 * @var Config_File
	 */
	private Config_File $config;

	/**
	 * @inheritDoc
	 */
	public function set_up(): void {
		parent::set_up();

		$this->config = new Config_File( new Argument_Parser() );
	}

	/**
	 * A valid config becomes normalised steps in the order they were declared.
	 *
	 * @test
	 */
	public function it_should_parse_a_generation_set(): void {
		$set = $this->config->parse(
			(string) wp_json_encode(
				[
					'steps' => [
						[
							'module'   => 'users',
							'quantity' => 5,
							'params'   => [ 'roles' => [ 'subscriber' ] ],
						],
						[
							'module'   => 'posts',
							'quantity' => 20,
							'params'   => [
								'post_types'  => [ 'post' ],
								'post_status' => 'publish',
							],
						],
					],
				]
			)
		);

		$steps = $set->get_steps();

		$this->assertCount( 2, $steps );
		$this->assertSame( 'user', $steps[0]->get_item_type() );
		$this->assertSame( 5, $steps[0]->get_quantity() );
		$this->assertSame( 'subscriber', $steps[0]->get_params()['roles'] );
		$this->assertSame( 'post', $steps[1]->get_item_type() );
		$this->assertSame( 'post', $steps[1]->get_params()['post_types'] );
		$this->assertSame( 25, $set->get_total_quantity() );
	}

	/**
	 * Malformed JSON is reported as a config error, not as a PHP warning.
	 *
	 * @test
	 */
	public function it_should_refuse_malformed_json(): void {
		$this->expectException( Invalid_Config_Exception::class );

		$this->config->parse( '{ "steps": [ ' );
	}

	/**
	 * A missing file is a config error with the path in the message.
	 *
	 * @test
	 */
	public function it_should_refuse_a_missing_file(): void {
		$this->expectException( Invalid_Config_Exception::class );

		$this->config->load( '/tmp/fakerpress-config-that-does-not-exist.json' );
	}

	/**
	 * A config file can be read from disk and validated before any generation.
	 *
	 * @test
	 */
	public function it_should_load_a_config_from_disk(): void {
		$path = tempnam( sys_get_temp_dir(), 'fp-config-' );
		file_put_contents( $path, wp_json_encode( [ 'steps' => [ [ 'module' => 'posts', 'quantity' => 1 ] ] ] ) );

		$set = $this->config->load( $path );

		$this->assertSame( 'post', $set->get_steps()[0]->get_item_type() );
		$this->assertSame( 1, $set->get_steps()[0]->get_quantity() );
	}

	/**
	 * The document must be an object with a non-empty steps array.
	 *
	 * @test
	 */
	public function it_should_validate_the_document_structure(): void {
		$invalid = [
			'a list'            => [ [ 'module' => 'posts' ] ],
			'no steps'          => [ 'prepared' => true ],
			'unknown keys'      => [ 'steps' => [], 'extra' => true ],
			'steps not a list'  => [ 'steps' => [ 'module' => 'posts' ] ],
			'empty steps'       => [ 'steps' => [] ],
			'step not an object' => [ 'steps' => [ [ 'posts', 5 ] ] ],
		];

		foreach ( $invalid as $label => $data ) {
			try {
				$this->config->from_array( $data );
				$this->fail( 'Config should be rejected: ' . $label );
			} catch ( Invalid_Config_Exception $exception ) {
				$this->assertNotSame( '', $exception->getMessage() );
			}
		}
	}

	/**
	 * Each step needs a module, a quantity and only the keys the loader understands.
	 *
	 * @test
	 */
	public function it_should_validate_each_step(): void {
		$invalid = [
			'missing module'    => [ 'quantity' => 5 ],
			'unknown step key'  => [ 'module' => 'posts', 'quantity' => 5, 'qty' => [ 1, 2 ] ],
			'missing quantity'  => [ 'module' => 'posts' ],
			'zero quantity'     => [ 'module' => 'posts', 'quantity' => 0 ],
			'float quantity'    => [ 'module' => 'posts', 'quantity' => 1.5 ],
			'params list'       => [ 'module' => 'posts', 'quantity' => 5, 'params' => [ 'post', 'page' ] ],
			'null params'       => [ 'module' => 'posts', 'quantity' => 5, 'params' => null ],
			'reserved param'    => [ 'module' => 'posts', 'quantity' => 5, 'params' => [ 'quantity' => 5 ] ],
			'unknown param'     => [ 'module' => 'posts', 'quantity' => 5, 'params' => [ 'post_typos' => 'post' ] ],
			'unknown module'    => [ 'module' => 'widgets', 'quantity' => 5 ],
		];

		foreach ( $invalid as $label => $step ) {
			try {
				$this->config->from_array( [ 'steps' => [ $step ] ] );
				$this->fail( 'Step should be rejected: ' . $label );
			} catch ( Invalid_Config_Exception $exception ) {
				$this->assertStringContainsString( 'steps[0]', $exception->getMessage(), $label );
			}
		}
	}

	/**
	 * Empty steps can leave params out entirely, and an empty object is accepted.
	 *
	 * @test
	 */
	public function it_should_allow_a_step_without_params(): void {
		$set = $this->config->from_array( [ 'steps' => [ [ 'module' => 'terms', 'quantity' => 2 ] ] ] );

		$this->assertSame( [], $set->get_steps()[0]->get_params() );

		$set = $this->config->from_array( [ 'steps' => [ [ 'module' => 'terms', 'quantity' => 2, 'params' => [] ] ] ] );

		$this->assertSame( [], $set->get_steps()[0]->get_params() );
	}

	/**
	 * Two valid quantities that add up beyond PHP_INT_MAX are rejected before generation.
	 *
	 * @test
	 */
	public function it_should_refuse_a_total_quantity_that_overflows(): void {
		$this->expectException( Invalid_Config_Exception::class );

		$this->config->from_array(
			[
				'steps' => [
					[ 'module' => 'terms', 'quantity' => PHP_INT_MAX ],
					[ 'module' => 'terms', 'quantity' => 1 ],
				],
			]
		);
	}
}
