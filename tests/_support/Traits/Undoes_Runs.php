<?php
/**
 * Generates and undoes whole runs through the REST endpoints, the way the generate button does.
 *
 * @since 0.12.2
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests\Traits;

use WP_REST_Request;

/**
 * Trait Undoes_Runs
 *
 * Needs REST_Test_Case.
 *
 * @since 0.12.2
 */
trait Undoes_Runs {

	/**
	 * Sends every batch of one generation, and returns its run ID with the IDs the responses listed.
	 *
	 * @since 0.12.2
	 *
	 * @param string $module The generator, such as `posts`.
	 * @param array  $params Request parameters.
	 *
	 * @return array{run_id: string, ids: int[], batches: int}
	 */
	protected function generate_run( string $module, array $params ): array {
		$ids     = [];
		$batches = 0;

		do {
			$response = $this->dispatch_rest_request( 'POST', "/fakerpress/v1/{$module}/generate", $params );
			$this->assert_success_response( $response );

			$data = $response->get_data()['data'];
			$this->assertSame( [], $data['errors'] );

			$ids    = array_merge( $ids, $data['ids'] );
			$params = array_merge(
				$params,
				[
					'offset' => $data['offset'] ?? 0,
					'total'  => $data['total'] ?? 0,
					'run_id' => $data['run_id'],
				]
			);
			++$batches;
		} while ( ! empty( $data['is_capped'] ) && $data['offset'] < $data['total'] );

		$this->assert_success_response( $this->dispatch_rest_request( 'POST', '/fakerpress/v1/runs/finish', [ 'run_id' => $data['run_id'] ] ) );

		return [
			'run_id'  => $data['run_id'],
			'ids'     => array_map( 'intval', $ids ),
			'batches' => $batches,
		];
	}

	/**
	 * Undoes a run, following the cursor until it is done.
	 *
	 * @since 0.12.2
	 *
	 * @param string $run_id     The run ID.
	 * @param int    $batch_size Items per request.
	 *
	 * @return array{deleted: array<string, int>, kept: array<string, array<string, int[]>>, requests: int} What was deleted by type, and the IDs that were kept by type and reason.
	 */
	protected function undo_run( string $run_id, int $batch_size = 50 ): array {
		$deleted  = [];
		$kept     = [];
		$next     = null;
		$requests = 0;

		do {
			$response = $this->dispatch_rest_request(
				'POST',
				'/fakerpress/v1/runs/undo',
				[
					'run_id'     => $run_id,
					'force'      => true,
					'batch_size' => $batch_size,
				] + ( $next ? [
					'next_type'   => $next['type'],
					'next_before' => $next['before'],
				] : [] )
			);
			$this->assert_success_response( $response );
			$this->assertLessThan( 1000, ++$requests, 'The undo never finished.' );

			$data = $response->get_data()['data'];
			$next = $data['next'];

			$this->assertSame( $next === null, $data['done'] );

			foreach ( (array) $data['deleted'] as $type => $count ) {
				$deleted[ $type ] = ( $deleted[ $type ] ?? 0 ) + $count;
			}

			foreach ( $data['kept'] as $line ) {
				$this->assertNotSame( '', $line['message'] );
				$kept[ $line['type'] ][ $line['reason'] ] = array_merge( $kept[ $line['type'] ][ $line['reason'] ] ?? [], $line['ids'] );
			}
		} while ( ! $data['done'] );

		return [
			'deleted'  => $deleted,
			'kept'     => $kept,
			'requests' => $requests,
		];
	}

	/**
	 * Asks what a run has on the site.
	 *
	 * @since 0.12.2
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return \WP_REST_Response
	 */
	protected function get_run_items( string $run_id ): \WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/fakerpress/v1/runs/items' );
		$request->set_query_params( [ 'run_id' => $run_id ] );

		return rest_get_server()->dispatch( $request );
	}
}
