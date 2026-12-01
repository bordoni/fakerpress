<?php
/**
 * Tests for the typed generation request.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Tests\Generation
 */

namespace FakerPress\Tests\Generation;

use FakerPress\Exceptions\Invalid_Generation_Request_Exception;
use FakerPress\Generation\Generation_Request;

/**
 * Class GenerationRequestTest
 *
 * @since 0.11.2
 */
class GenerationRequestTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Values arrive as strings from a CLI command and are typed when the request is built.
	 *
	 * @test
	 */
	public function it_should_read_the_quantity_and_batching_values(): void {
		$request = Generation_Request::from_params(
			'post',
			[
				'quantity' => '7',
				'offset'   => '15',
				'total'    => '30',
			]
		);

		$this->assertSame( 'post', $request->get_item_type() );
		$this->assertSame( 7, $request->get_quantity() );
		$this->assertSame( 15, $request->get_offset() );
		$this->assertSame( 30, $request->get_total() );
		$this->assertNull( $request->get_quantity_range() );
	}

	/**
	 * A caller that sends no quantity gets no quantity, not a made up one.
	 *
	 * @test
	 */
	public function it_should_leave_the_quantity_empty_when_the_caller_does_not_send_one(): void {
		$request = Generation_Request::from_params( 'user', [] );

		$this->assertNull( $request->get_quantity() );
		$this->assertSame( 0, $request->get_offset() );
		$this->assertSame( 0, $request->get_total() );
	}

	/**
	 * The quantity range keeps the highest value at or above the lowest.
	 *
	 * @test
	 */
	public function it_should_read_a_quantity_range(): void {
		$request = Generation_Request::from_params( 'term', [ 'qty' => [ 'min' => 3, 'max' => 1 ] ] );
		$range   = $request->get_quantity_range();

		$this->assertNotNull( $range );
		$this->assertSame( 3, $range->get_min() );
		$this->assertSame( 3, $range->get_max() );
	}

	/**
	 * The run ID crosses the boundary untouched so the caller can correlate the response.
	 *
	 * @test
	 */
	public function it_should_keep_the_run_id_when_the_caller_sends_one(): void {
		$request = Generation_Request::from_params( 'comment', [ 'run_id' => 'run-42' ] );

		$this->assertSame( 'run-42', $request->get_run_id() );
	}

	/**
	 * A quantity that is not a number is refused when the request is built, not deep in a module.
	 *
	 * @test
	 */
	public function it_should_refuse_a_quantity_that_is_not_a_number(): void {
		$this->expectException( Invalid_Generation_Request_Exception::class );

		Generation_Request::from_params( 'post', [ 'quantity' => 'many' ] );
	}

	/**
	 * A decimal quantity is refused, because a batch counts whole items.
	 *
	 * @test
	 */
	public function it_should_refuse_a_quantity_that_is_not_a_whole_number(): void {
		$this->expectException( Invalid_Generation_Request_Exception::class );

		Generation_Request::from_params( 'post', [ 'quantity' => '1.9' ] );
	}

	/**
	 * A boolean is refused instead of being cast to a quantity.
	 *
	 * @test
	 */
	public function it_should_refuse_a_boolean_quantity(): void {
		$this->expectException( Invalid_Generation_Request_Exception::class );

		Generation_Request::from_params( 'post', [ 'quantity' => true ] );
	}

	/**
	 * A whole number written with leading zeros keeps its decimal meaning.
	 *
	 * @test
	 */
	public function it_should_read_a_quantity_with_leading_zeros(): void {
		$request = Generation_Request::from_params( 'post', [ 'quantity' => '007' ] );

		$this->assertSame( 7, $request->get_quantity() );
	}

	/**
	 * A negative quantity is refused instead of reaching the batch calculator.
	 *
	 * @test
	 */
	public function it_should_refuse_a_negative_quantity(): void {
		$this->expectException( Invalid_Generation_Request_Exception::class );

		Generation_Request::from_params( 'post', [ 'quantity' => '-5' ] );
	}
}
