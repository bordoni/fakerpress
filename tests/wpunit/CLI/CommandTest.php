<?php
/**
 * Tests for the WP-CLI command class.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Tests\CLI
 */

namespace FakerPress\Tests\CLI;

use FakerPress\CLI\Command;
use FakerPress\Exceptions\Invalid_Config_Exception;
use ReflectionMethod;

use function FakerPress\make;

/**
 * Class CommandTest
 *
 * @since 0.11.2
 */
class CommandTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * The container can build the command and every collaborator it needs.
	 *
	 * @test
	 */
	public function it_should_be_resolvable_from_the_container(): void {
		$this->assertInstanceOf( Command::class, make( Command::class ) );
	}

	/**
	 * Module listings include every generatable module and the parameters it accepts.
	 *
	 * @test
	 */
	public function it_should_list_the_generation_modules(): void {
		$rows = make( Command::class )->get_module_rows();

		$this->assertSame( [ 'posts', 'users', 'terms', 'comments', 'attachments' ], array_column( $rows, 'module' ) );

		$posts = $rows[0];

		$this->assertSame( 'post', $posts['item_type'] );
		$this->assertSame( 15, $posts['per_batch'] );
		$this->assertStringContainsString( 'post_types', $posts['parameters'] );
		$this->assertStringContainsString( 'taxonomy', $posts['parameters'] );
		$this->assertStringContainsString( 'roles', $rows[1]['parameters'] );
	}

	/**
	 * A flag overrides a JSON parameter, even when the JSON used an alias.
	 *
	 * @test
	 */
	public function it_should_let_a_flag_override_a_json_parameter(): void {
		$params = $this->collect_params(
			'user',
			[
				'params' => '{"roles":["subscriber"]}',
				'role'   => 'editor',
			]
		);

		$this->assertSame( [ 'roles' => 'editor' ], $params );

		$params = $this->collect_params(
			'user',
			[
				'params' => '{"role":"subscriber","description_size":5}',
				'role'   => 'editor',
			]
		);

		$this->assertSame( [ 'roles' => 'editor', 'description_size' => 5 ], $params );
	}

	/**
	 * Nested flags decode JSON, and control arguments stay out of the module parameters.
	 *
	 * @test
	 */
	public function it_should_decode_nested_flags_and_drop_control_arguments(): void {
		$params = $this->collect_params(
			'post',
			[
				'quantity'      => '16',
				'format'        => 'json',
				'post_types'    => 'post',
				'interval_date' => '{"min":"-30 days","max":"now"}',
			]
		);

		$this->assertSame( 'post', $params['post_types'] );
		$this->assertSame( [ 'min' => '-30 days', 'max' => 'now' ], $params['interval_date'] );
		$this->assertArrayNotHasKey( 'quantity', $params );
		$this->assertArrayNotHasKey( 'format', $params );
	}

	/**
	 * `--params` must be a JSON object, not a list, a scalar or null.
	 *
	 * @test
	 */
	public function it_should_refuse_a_params_value_that_is_not_an_object(): void {
		foreach ( [ '[]', 'null', '"text"', '5', '' ] as $json ) {
			try {
				$this->collect_params( 'post', [ 'params' => $json ] );
				$this->fail( 'Invalid --params value should be rejected: ' . $json );
			} catch ( Invalid_Config_Exception $exception ) {
				$this->assertNotSame( '', $exception->getMessage() );
			}
		}

		$this->assertSame( [], $this->collect_params( 'post', [ 'params' => '{}' ] ) );
	}

	/**
	 * Sends a value to the private parameter merger the command uses before validation.
	 *
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 *
	 * @return array<string, mixed>
	 */
	private function collect_params( string $item_type, array $assoc_args ): array {
		$method = new ReflectionMethod( Command::class, 'collect_params' );
		$method->setAccessible( true );

		return $method->invoke( make( Command::class ), $item_type, $assoc_args );
	}
}
