<?php
/**
 * Runs a whole erase through the REST endpoint, the way the Settings page does.
 *
 * @since 0.12.1
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests\Traits;

use FakerPress\Admin\Erase_Count;
use WP_REST_Request;

/**
 * Trait Erases_Over_REST
 *
 * @since 0.12.1
 */
trait Erases_Over_REST {

	/**
	 * Calls the erase endpoint until it reports done, and returns the counts per module.
	 *
	 * Deleted items add up over the requests. What stays is what the last request walked past, which is
	 * every item left when the run is small enough to finish without a resume cursor.
	 *
	 * @since 0.12.1
	 *
	 * @return array<string,Erase_Count> Counts keyed by module slug.
	 */
	protected function erase_all(): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
		}

		$deleted = [];
		$last    = [];

		for ( $request = 0; $request < 100; $request++ ) {
			$response = rest_do_request( new WP_REST_Request( 'POST', '/fakerpress/v1/erase' ) );
			$data     = $response->get_data()['data'] ?? null;

			$this->assertSame( 200, $response->get_status(), 'The erase request failed.' );

			foreach ( $data['batch'] as $line ) {
				$deleted[ $line['type'] ] = ( $deleted[ $line['type'] ] ?? 0 ) + $line['deleted'];
				$last[ $line['type'] ]    = $line;
			}

			if ( $data['done'] ) {
				break;
			}
		}

		$this->assertTrue( $data['done'], 'The erase never finished.' );

		$counts = [];

		foreach ( $deleted as $slug => $count ) {
			$counts[ $slug ] = new Erase_Count( $count, $last[ $slug ]['kept'], $last[ $slug ]['failed'], $last[ $slug ]['unconfirmed'] );
		}

		return $counts;
	}
}
