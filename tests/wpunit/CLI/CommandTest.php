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
}
