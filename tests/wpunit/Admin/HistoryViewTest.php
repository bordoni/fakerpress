<?php
/**
 * Tests for the generation history admin view.
 *
 * @since 0.11.1
 *
 * @package FakerPress\Tests\Admin
 */

namespace FakerPress\Tests\Admin;

use FakerPress\Admin\View\Factory;
use FakerPress\Admin\View\History_View;

use function FakerPress\make;

/**
 * Class HistoryViewTest
 *
 * @since 0.11.1
 */
class HistoryViewTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Verify that the view is registered with the slug the React page expects.
	 *
	 * @test
	 */
	public function it_should_register_the_history_view(): void {
		$view = make( Factory::class )->get( 'history' );

		$this->assertInstanceOf( History_View::class, $view );
		$this->assertSame( 'history', $view::get_slug() );
		$this->assertStringContainsString( 'data-page="history"', $view->render_view() );
	}

	/**
	 * Verify that erasing runs stays behind the administrator capability.
	 *
	 * @test
	 */
	public function it_should_require_manage_options(): void {
		$this->assertSame( 'manage_options', make( History_View::class )->get_capability_required() );
	}
}
