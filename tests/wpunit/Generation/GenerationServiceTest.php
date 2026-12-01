<?php
/**
 * Tests for the generation service.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Tests\Generation
 */

namespace FakerPress\Tests\Generation;

use FakerPress\Exceptions\Module_Not_Found_Exception;
use FakerPress\Generation\Generation_Request;
use FakerPress\Generation\Generation_Service;

use function FakerPress\make;

/**
 * Class GenerationServiceTest
 *
 * @since 0.11.2
 */
class GenerationServiceTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * The service under test.
	 *
	 * @since 0.11.2
	 *
	 * @var Generation_Service
	 */
	private Generation_Service $service;

	/**
	 * Set up each test.
	 *
	 * @since 0.11.2
	 */
	public function set_up(): void {
		parent::set_up();

		$this->service = make( Generation_Service::class );
	}

	/**
	 * A caller outside REST generates items and gets a typed result back.
	 *
	 * @test
	 */
	public function it_should_generate_items_without_a_rest_request(): void {
		$result = $this->service->generate(
			Generation_Request::from_params(
				'post',
				[
					'quantity'   => 2,
					'post_types' => 'post',
				]
			)
		);

		$this->assertSame( 'post', $result->get_item_type() );
		$this->assertSame( 2, $result->get_generated() );
		$this->assertCount( 2, $result->get_ids() );
		$this->assertCount( 2, $result->get_links() );
		$this->assertSame( 0, $result->get_failed() );
		$this->assertSame( [], $result->get_failures() );
		$this->assertSame( 2, $result->get_batch()->get_quantity() );
		$this->assertNull( $result->get_run_id() );

		foreach ( $result->get_ids() as $post_id ) {
			$this->assertSame( 'post', get_post_type( $post_id ) );
		}
	}

	/**
	 * The run ID the caller sends comes back on the result and nowhere else.
	 *
	 * @test
	 */
	public function it_should_pass_the_run_id_through(): void {
		$result = $this->service->generate(
			Generation_Request::from_params(
				'post',
				[
					'quantity' => 1,
					'run_id'   => 'run-267',
				]
			)
		);

		$this->assertSame( 'run-267', $result->get_run_id() );
	}

	/**
	 * Failed inserts are reported as typed failures instead of disappearing.
	 *
	 * @test
	 */
	public function it_should_collect_the_failures_the_module_kept(): void {
		add_filter( 'wp_insert_post_empty_content', '__return_true' );

		$result = $this->service->generate( Generation_Request::from_params( 'post', [ 'quantity' => 2 ] ) );

		$this->assertSame( 0, $result->get_generated() );
		$this->assertSame( 2, $result->get_failed() );
		$this->assertSame( 'empty_content', $result->get_failures()[0]->get_code() );
	}

	/**
	 * Callers outside REST ask for the capability themselves, so the service never depends on a current user.
	 *
	 * @test
	 */
	public function it_should_return_the_capability_the_item_type_needs(): void {
		$this->assertSame( 'publish_posts', $this->service->get_required_permission( 'post' ) );
		$this->assertSame( 'upload_files', $this->service->get_required_permission( 'attachment' ) );
	}

	/**
	 * An item type with no module is a typed exception, not a fatal.
	 *
	 * @test
	 */
	public function it_should_refuse_an_item_type_without_a_module(): void {
		$this->expectException( Module_Not_Found_Exception::class );

		$this->service->generate( Generation_Request::from_params( 'widget', [ 'quantity' => 1 ] ) );
	}
}
