<?php
/**
 * Tests for the Meta module.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Module
 */

namespace FakerPress\Tests\Module;

use FakerPress\Module\Meta;

/**
 * Class MetaTest
 *
 * @since 0.11.0
 */
class MetaTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Meta values are not fetchable, so fetch() returns an empty array instead of raising a TypeError.
	 *
	 * @test
	 */
	public function it_should_fetch_nothing(): void {
		$this->assertSame( [], Meta::fetch() );
		$this->assertSame( [], Meta::fetch( [ 'qty' => 5 ] ) );
	}
}
