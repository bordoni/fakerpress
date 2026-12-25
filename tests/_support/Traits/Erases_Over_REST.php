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
	 * Calls the erase endpoint until it reports done, following its cursor, and returns the counts per module.
	 *
	 * Deleted items add up over the requests. Items that stay are walked past again by later requests, so they
	 * are counted once each by ID.
	 *
	 * @since 0.12.1
	 *
	 * @param array $params Extra body parameters for every request, such as `batch_size`.
	 *
	 * @return array<string,Erase_Count> Counts keyed by module slug.
	 */
	protected function erase_all( array $params = [] ): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
		}

		$deleted = [];
		$stayed  = [];
		$next    = null;
		$data    = [ 'done' => false ];

		for ( $request = 0; $request < 1000 && ! $data['done']; $request++ ) {
			$body = [ 'force' => true ] + $params;

			if ( $next ) {
				$body['next_module'] = $next['module'];
				$body['next_offset'] = $next['offset'];
			}

			$rest = new WP_REST_Request( 'POST', '/fakerpress/v1/erase' );
			$rest->set_body_params( $body );

			$response = rest_do_request( $rest );

			$this->assertSame( 200, $response->get_status(), 'The erase request failed.' );

			$data = $response->get_data()['data'];
			$next = $data['next'];

			foreach ( $data['batch'] as $line ) {
				$type             = $line['type'];
				$deleted[ $type ] = ( $deleted[ $type ] ?? 0 ) + $line['deleted'];

				foreach ( [ 'kept', 'unconfirmed', 'failed' ] as $reason ) {
					foreach ( $line[ "{$reason}_ids" ] as $id ) {
						$stayed[ $type ][ $reason ][ $id ] = true;
					}
				}
			}
		}

		$this->assertTrue( $data['done'], 'The erase never finished.' );

		$counts = [];

		foreach ( $deleted as $type => $count ) {
			$counts[ $type ] = new Erase_Count(
				$count,
				count( $stayed[ $type ]['kept'] ?? [] ),
				count( $stayed[ $type ]['failed'] ?? [] ),
				count( $stayed[ $type ]['unconfirmed'] ?? [] )
			);
		}

		return $counts;
	}
}
