<?php
/**
 * Tests for the recent runs index.
 *
 * @since 0.12.1
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests;

use FakerPress\Run;
use FakerPress\Run_Index;
use FakerPress\UUID;

use function FakerPress\make;

/**
 * Class RunIndexTest
 *
 * Tests the option that keeps the most recent runs, newest first.
 *
 * @since 0.12.1
 */
class RunIndexTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Remove the index between tests.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		delete_option( Run_Index::OPTION );

		parent::tear_down();
	}

	/**
	 * Verify that the first batch creates the entry with its module, start and item count.
	 *
	 * @test
	 */
	public function it_should_record_the_first_batch(): void {
		$run_id = UUID::v7( 1725000000123 );

		$run = make( Run_Index::class )->record( $run_id, 'posts', 15, 1 );

		$this->assertInstanceOf( Run::class, $run );
		$this->assertSame( $run_id, $run->run_id );
		$this->assertSame( 'posts', $run->module );
		$this->assertSame( 15, $run->items );
		$this->assertSame( 1, $run->batches );
		$this->assertSame( gmdate( 'Y-m-d\TH:i:s', 1725000000 ) . '.123Z', $run->started );
		$this->assertNull( $run->finished );
	}

	/**
	 * Verify that the seed a run was started with is stored, kept on later batches and survives finishing it.
	 *
	 * @test
	 */
	public function it_should_store_the_seed_on_the_first_batch_and_keep_it(): void {
		$run_id = UUID::v7( 1725000000000 );
		$index  = make( Run_Index::class );

		$this->assertNull( $index->record( UUID::v7( 1725000000001 ), 'posts', 1, 1 )->seed );

		$first = $index->record( $run_id, 'posts', 15, 1, 0 );

		$this->assertSame( 0, $first->seed );
		$this->assertSame( 0, $first->to_array()['seed'] );

		// A later batch cannot change the seed the run was started with.
		$second = $index->record( $run_id, 'posts', 5, 1, 99 );
		$run    = $index->finish( $run_id );

		$this->assertSame( 0, $second->seed );
		$this->assertSame( 0, $run->seed );
		$this->assertSame( 0, $index->get( $run_id )->seed );
	}

	/**
	 * Verify that a stored entry without a seed still reads as an unseeded run.
	 *
	 * @test
	 */
	public function it_should_read_an_entry_without_a_seed_as_unseeded(): void {
		$entry = [
			'run_id'   => UUID::v7(),
			'module'   => 'posts',
			'user_id'  => 1,
			'started'  => '2026-12-01T12:00:00.000Z',
			'items'    => 1,
			'batches'  => 1,
			'finished' => null,
		];

		$run = Run::from_array( $entry );

		$this->assertInstanceOf( Run::class, $run );
		$this->assertNull( $run->seed );
		$this->assertNull( Run::from_array( array_merge( $entry, [ 'seed' => null ] ) )->seed );
		$this->assertSame( 42, Run::from_array( array_merge( $entry, [ 'seed' => 42 ] ) )->seed );
	}

	/**
	 * Verify that later batches add to the same entry instead of creating another one.
	 *
	 * @test
	 */
	public function it_should_add_batches_to_the_same_run(): void {
		$run_id = UUID::v7( 1725000000000 );
		$index  = make( Run_Index::class );

		$index->record( $run_id, 'posts', 15, 1 );
		$run = $index->record( $run_id, 'posts', 5, 1 );

		$this->assertSame( 20, $run->items );
		$this->assertSame( 2, $run->batches );
		$this->assertCount( 1, $index->get_recent() );
	}

	/**
	 * Verify that uppercase IDs are stored under the lowercase form.
	 *
	 * @test
	 */
	public function it_should_store_ids_in_lowercase(): void {
		$run_id = UUID::v7( 1725000000000 );
		$index  = make( Run_Index::class );

		$index->record( strtoupper( $run_id ), 'posts', 1, 1 );

		$this->assertNotNull( $index->get( $run_id ) );
		$this->assertNotNull( $index->get( strtoupper( $run_id ) ) );
	}

	/**
	 * Verify that values that are not version 7 UUIDs are not recorded.
	 *
	 * @test
	 */
	public function it_should_ignore_values_that_are_not_version_7_uuids(): void {
		$index = make( Run_Index::class );

		$this->assertNull( $index->record( wp_generate_uuid4(), 'posts', 1, 1 ) );
		$this->assertNull( $index->record( 'not-a-uuid', 'posts', 1, 1 ) );
		$this->assertSame( [], $index->get_recent() );
	}

	/**
	 * Verify that the index keeps only the newest runs.
	 *
	 * @test
	 */
	public function it_should_cap_the_history(): void {
		$index = make( Run_Index::class );
		$ids   = [];

		for ( $i = 0; $i < Run_Index::MAX_RUNS + 10; $i++ ) {
			$ids[] = UUID::v7( 1725000000000 + $i );
			$index->record( $ids[ $i ], 'posts', 1, 1 );
		}

		$recent = $index->get_recent();

		$this->assertCount( Run_Index::MAX_RUNS, $recent );
		$this->assertArrayNotHasKey( $ids[0], $recent );
		$this->assertArrayHasKey( $ids[ Run_Index::MAX_RUNS + 9 ], $recent );

		// Adding a run old enough to be dropped still returns its entry instead of an unset key.
		$dropped = $index->record( $ids[0], 'posts', 1, 1 );

		$this->assertInstanceOf( Run::class, $dropped );
		$this->assertSame( $ids[0], $dropped->run_id );
	}

	/**
	 * Verify that runs come back newest first.
	 *
	 * @test
	 */
	public function it_should_return_runs_newest_first(): void {
		$index  = make( Run_Index::class );
		$first  = UUID::v7( 1725000000000 );
		$second = UUID::v7( 1725000000001 );

		$index->record( $first, 'posts', 1, 1 );
		$index->record( $second, 'users', 1, 1 );

		$this->assertSame( [ $second, $first ], array_keys( $index->get_recent() ) );
	}

	/**
	 * Verify that the order comes from the run ID, not from the order entries were added.
	 *
	 * @test
	 */
	public function it_should_sort_the_index_by_the_run_id(): void {
		$index = make( Run_Index::class );
		$newer = UUID::v7( 1725000000100 );
		$older = UUID::v7( 1725000000000 );

		$index->record( $newer, 'posts', 1, 1 );
		$index->record( $older, 'users', 1, 1 );

		$this->assertSame( [ $newer, $older ], array_keys( $index->get_recent() ) );
	}

	/**
	 * Verify that finishing a run stores the time and keeps the entry.
	 *
	 * @test
	 */
	public function it_should_finish_a_run(): void {
		$run_id = UUID::v7( 1725000000000 );
		$index  = make( Run_Index::class );

		$index->record( $run_id, 'posts', 3, 1 );
		$run = $index->finish( $run_id );

		$this->assertInstanceOf( Run::class, $run );
		$this->assertNotEmpty( $run->finished );

		// Finishing again is harmless and keeps the entry.
		$again = $index->finish( $run_id );

		$this->assertInstanceOf( Run::class, $again );
		$this->assertSame( $run->finished, $again->finished );
	}

	/**
	 * Verify that finishing a run the index does not know returns null.
	 *
	 * @test
	 */
	public function it_should_not_finish_an_unknown_run(): void {
		$this->assertNull( make( Run_Index::class )->finish( UUID::v7() ) );
	}

	/**
	 * Verify that the index stores who started a run.
	 *
	 * @test
	 */
	public function it_should_store_the_user_who_started_the_run(): void {
		$run = make( Run_Index::class )->record( UUID::v7(), 'posts', 1, 42 );

		$this->assertSame( 42, $run->user_id );
	}

	/**
	 * Verify that a write keeps a run another request added after this one cached the option.
	 *
	 * @test
	 */
	public function it_should_keep_runs_written_by_another_request(): void {
		global $wpdb;

		$first  = UUID::v7( 1725000000000 );
		$second = UUID::v7( 1725000000001 );
		$index  = make( Run_Index::class );

		$index->record( $first, 'posts', 1, 1 );

		// This request caches the index with only the first run.
		$this->assertCount( 1, get_option( Run_Index::OPTION ) );

		// Another request adds a run straight in the database, so the cached copy here is stale.
		$runs            = get_option( Run_Index::OPTION );
		$runs[ $second ] = array_merge( $runs[ $first ], [ 'run_id' => $second ] );
		$wpdb->update( $wpdb->options, [ 'option_value' => maybe_serialize( $runs ) ], [ 'option_name' => Run_Index::OPTION ] );

		$index->record( $first, 'posts', 1, 1 );

		wp_cache_delete( Run_Index::OPTION, 'options' );
		$stored = get_option( Run_Index::OPTION );

		$this->assertArrayHasKey( $second, $stored );
		$this->assertSame( 2, $stored[ $first ]['batches'] );
	}

	/**
	 * Verify that get_recent() returns at most the number of runs asked for, newest first.
	 *
	 * @test
	 */
	public function it_should_limit_the_recent_runs(): void {
		$index = make( Run_Index::class );
		$ids   = [];

		for ( $i = 0; $i < 3; $i++ ) {
			$ids[] = UUID::v7( 1725000000000 + $i );
			$index->record( $ids[ $i ], 'posts', 1, 1 );
		}

		$this->assertSame( [ $ids[2], $ids[1] ], array_keys( $index->get_recent( 2 ) ) );
		$this->assertSame( [ $ids[2] ], array_keys( $index->get_recent( 0 ) ), 'A limit below one returns one run.' );
	}

	/**
	 * Verify that the start and finish times share the millisecond format.
	 *
	 * @test
	 */
	public function it_should_store_start_and_finish_with_milliseconds(): void {
		$index  = make( Run_Index::class );
		$run_id = UUID::v7();

		$index->record( $run_id, 'posts', 1, 1 );
		$run = $index->finish( $run_id );

		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/', $run->started );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/', $run->finished );
		$this->assertGreaterThanOrEqual( 0, strcmp( $run->finished, $run->started ) );
	}

	/**
	 * Verify that the cap drops finished runs before an older run that is still open.
	 *
	 * @test
	 */
	public function it_should_keep_an_open_run_past_the_cap(): void {
		$index = make( Run_Index::class );
		$open  = UUID::v7( 1725000000000 );

		$index->record( $open, 'posts', 15, 1 );

		for ( $i = 1; $i <= Run_Index::MAX_RUNS; $i++ ) {
			$id = UUID::v7( 1725000000000 + $i );
			$index->record( $id, 'posts', 1, 1 );
			$index->finish( $id );
		}

		$this->assertInstanceOf( Run::class, $index->get( $open ) );
		$this->assertCount( Run_Index::MAX_RUNS, get_option( Run_Index::OPTION ) );
	}

	/**
	 * Verify that a batch is not added to a run another user or module started, and still counts on a run finished meanwhile.
	 *
	 * @test
	 */
	public function it_should_not_add_a_batch_the_run_does_not_accept(): void {
		$index  = make( Run_Index::class );
		$run_id = UUID::v7();

		$index->record( $run_id, 'posts', 1, 1 );

		$this->assertNull( $index->record( $run_id, 'users', 1, 1 ) );
		$this->assertNull( $index->record( $run_id, 'posts', 1, 2 ) );

		$index->finish( $run_id );

		// A batch let in before the finish still counts: its items carry the run ID.
		$this->assertSame( 2, $index->record( $run_id, 'posts', 1, 1 )->items );
	}

	/**
	 * Verify that a write that loses the race to another request starts over and keeps both runs.
	 *
	 * @test
	 */
	public function it_should_keep_both_runs_when_another_request_writes_first(): void {
		global $wpdb;

		$index = make( Run_Index::class );
		$first = UUID::v7( 1725000000000 );
		$other = UUID::v7( 1725000000001 );
		$mine  = UUID::v7( 1725000000002 );

		$index->record( $first, 'posts', 1, 1 );

		// Right before this request writes, another request adds its run.
		$raced = false;
		$race  = static function ( $query ) use ( &$raced, $wpdb, $other ) {
			if ( $raced || ! str_starts_with( $query, "UPDATE {$wpdb->options} SET option_value" ) ) {
				return $query;
			}

			$raced           = true;
			$runs            = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", Run_Index::OPTION ) ) );
			$runs[ $other ]  = array_merge( reset( $runs ), [ 'run_id' => $other ] );
			$wpdb->update( $wpdb->options, [ 'option_value' => maybe_serialize( $runs ) ], [ 'option_name' => Run_Index::OPTION ] );

			return $query;
		};
		add_filter( 'query', $race );

		$run = $index->record( $mine, 'posts', 1, 1 );

		remove_filter( 'query', $race );

		$this->assertTrue( $raced );
		$this->assertInstanceOf( Run::class, $run );
		$this->assertSame( [ $mine, $other, $first ], array_keys( $index->get_recent() ) );
	}

	/**
	 * Verify that the first write creates the option without autoloading it.
	 *
	 * @test
	 */
	public function it_should_create_the_index_without_autoloading_it(): void {
		global $wpdb;

		make( Run_Index::class )->record( UUID::v7(), 'posts', 1, 1 );

		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Run_Index::OPTION ) );

		$this->assertContains( $autoload, [ 'off', 'no' ] );
		$this->assertCount( 1, get_option( Run_Index::OPTION ) );
	}


	/**
	 * Verify that a malformed stored entry is not read as a run.
	 *
	 * @test
	 */
	public function it_should_ignore_malformed_entries(): void {
		$run_id = UUID::v7();
		$entry  = [
			'run_id'   => $run_id,
			'module'   => 'posts',
			'user_id'  => 1,
			'started'  => '2026-12-01T12:00:00.000Z',
			'items'    => 1,
			'batches'  => 1,
			'finished' => null,
		];

		$this->assertInstanceOf( Run::class, Run::from_array( $entry ) );
		$this->assertNull( Run::from_array( array_merge( $entry, [ 'module' => [ 'posts' ] ] ) ) );
		$this->assertNull( Run::from_array( array_merge( $entry, [ 'finished' => 1 ] ) ) );
		$this->assertNull( Run::from_array( array_merge( $entry, [ 'seed' => '42' ] ) ) );
		$this->assertNull( Run::from_array( array_merge( $entry, [ 'items' => '1' ] ) ) );
		$this->assertNull( Run::from_array( 'not an entry' ) );
	}
}
