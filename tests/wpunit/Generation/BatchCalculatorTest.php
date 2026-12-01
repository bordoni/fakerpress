<?php
/**
 * Tests for the batch calculator.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Tests\Generation
 */

namespace FakerPress\Tests\Generation;

use FakerPress\Generation\Batch_Calculator;
use FakerPress\Generation\Generation_Request;
use FakerPress\ThirdParty\Faker\Factory as Faker_Factory;

/**
 * Class BatchCalculatorTest
 *
 * @since 0.11.2
 */
class BatchCalculatorTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * The calculator under test.
	 *
	 * @since 0.11.2
	 *
	 * @var Batch_Calculator
	 */
	private Batch_Calculator $calculator;

	/**
	 * Set up each test.
	 *
	 * @since 0.11.2
	 */
	public function set_up(): void {
		parent::set_up();

		$this->calculator = new Batch_Calculator();
	}

	/**
	 * A quantity below the module limit runs as one batch.
	 *
	 * @test
	 */
	public function it_should_generate_the_requested_quantity_when_it_is_below_the_limit(): void {
		$batch = $this->calculator->calculate(
			Generation_Request::from_params( 'post', [ 'quantity' => 10 ] ),
			15,
			Faker_Factory::create()
		);

		$this->assertSame( 10, $batch->get_quantity() );
		$this->assertSame( 0, $batch->get_offset() );
		$this->assertSame( 10, $batch->get_total() );
		$this->assertFalse( $batch->is_capped() );
	}

	/**
	 * A caller with no quantity and no range gets ten items, as the endpoints did.
	 *
	 * @test
	 */
	public function it_should_default_to_ten_items_without_a_quantity_or_range(): void {
		$batch = $this->calculator->calculate( Generation_Request::from_params( 'user', [] ), 15, Faker_Factory::create() );

		$this->assertSame( 10, $batch->get_quantity() );
		$this->assertSame( 10, $batch->get_total() );
	}

	/**
	 * A range with one value always picks that value.
	 *
	 * @test
	 */
	public function it_should_pick_the_quantity_from_the_range(): void {
		$batch = $this->calculator->calculate(
			Generation_Request::from_params( 'term', [ 'qty' => [ 'min' => 4, 'max' => 4 ] ] ),
			15,
			Faker_Factory::create()
		);

		$this->assertSame( 4, $batch->get_quantity() );
		$this->assertSame( 4, $batch->get_total() );
	}

	/**
	 * A quantity above the limit is capped, and the response tells the caller to keep going.
	 *
	 * @test
	 */
	public function it_should_cap_the_quantity_at_the_module_limit(): void {
		$batch = $this->calculator->calculate(
			Generation_Request::from_params( 'post', [ 'quantity' => 20 ] ),
			15,
			Faker_Factory::create()
		);

		$this->assertSame( 15, $batch->get_quantity() );
		$this->assertTrue( $batch->is_capped() );
		$this->assertSame( 15, $batch->get_next_offset() );
		$this->assertSame( 20, $batch->get_total() );
	}

	/**
	 * The last batch only generates what is left of the total.
	 *
	 * @test
	 */
	public function it_should_generate_the_rest_of_the_total_in_the_last_batch(): void {
		$batch = $this->calculator->calculate(
			Generation_Request::from_params(
				'post',
				[
					'offset' => 15,
					'total'  => 20,
				]
			),
			15,
			Faker_Factory::create()
		);

		$this->assertSame( 5, $batch->get_quantity() );
		$this->assertFalse( $batch->is_capped() );
		$this->assertSame( 20, $batch->get_next_offset() );
	}

	/**
	 * A quantity below one still generates one item, as the endpoints did.
	 *
	 * @test
	 */
	public function it_should_never_return_less_than_one_item(): void {
		$batch = $this->calculator->calculate(
			Generation_Request::from_params( 'post', [ 'quantity' => 0 ] ),
			15,
			Faker_Factory::create()
		);

		$this->assertSame( 1, $batch->get_quantity() );
	}
}
