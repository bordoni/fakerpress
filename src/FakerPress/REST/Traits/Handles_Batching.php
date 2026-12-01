<?php
/**
 * Trait for handling batching functionality in REST API endpoints.
 *
 * Provides common batching logic for generation endpoints to handle
 * large requests that need to be split into smaller batches.
 *
 * @since TBD
 * @package FakerPress
 */

namespace FakerPress\REST\Traits;

use FakerPress\Exceptions\Generation_Exception;
use FakerPress\Generation\Generation_Request;
use FakerPress\Generation\Generation_Result;
use FakerPress\Generation\Generation_Service;
use FakerPress\Generation\Item_Failure;
use WP_Error;

/**
 * Trait Handles_Batching
 *
 * Provides batching functionality for generation endpoints.
 *
 * @since 0.9.0
 */
trait Handles_Batching {
	use Describes_Generated_Items;

	/**
	 * The service that runs the generation.
	 *
	 * Each endpoint using this trait receives the service in its constructor and assigns it here.
	 *
	 * @since 0.11.2
	 *
	 * @var Generation_Service
	 */
	protected Generation_Service $generation_service;

	/**
	 * Runs a generation request and turns a typed exception into a WP_Error for the response.
	 *
	 * @since 0.11.2
	 *
	 * @param string $item_type Item type: post, user, term, comment or attachment.
	 * @param array  $params    Parameters the module reads.
	 *
	 * @return Generation_Result|WP_Error The result, or the error to report.
	 */
	protected function run_generation( string $item_type, array $params ): Generation_Result|WP_Error {
		try {
			return $this->generation_service->generate( Generation_Request::from_params( $item_type, $params ) );
		} catch ( Generation_Exception $exception ) {
			return new WP_Error(
				$exception->get_error_code(),
				$exception->getMessage(),
				[ 'status' => $exception->get_status() ]
			);
		}
	}

	/**
	 * Checks the capability the module needs to generate the item type.
	 *
	 * @since 0.11.2
	 *
	 * @param string $item_type Item type: post, user, term, comment or attachment.
	 *
	 * @return WP_Error|null The error to report, or null when the current user can generate the item type.
	 */
	protected function get_generation_permission_error( string $item_type ): ?WP_Error {
		try {
			$permission_required = $this->generation_service->get_required_permission( $item_type );
		} catch ( Generation_Exception $exception ) {
			return new WP_Error(
				$exception->get_error_code(),
				$exception->getMessage(),
				[ 'status' => $exception->get_status() ]
			);
		}

		if ( current_user_can( $permission_required ) ) {
			return null;
		}

		return new WP_Error(
			'insufficient_permissions',
			sprintf(
				/* translators: 1: Name of the WordPress capability the current user is missing, 2: Translated item type in plural, such as "posts". */
				__( 'Your user needs the "%1$s" permission to generate %2$s.', 'fakerpress' ),
				$permission_required,
				$this->get_batched_item_label( $item_type, 2 )
			),
			[ 'status' => 403 ]
		);
	}

	/**
	 * Build batched response data.
	 *
	 * @since 0.9.0
	 * @since 0.10.0 Adds `items` and `list_url` when the item type is given.
	 * @since 0.11.0 Adds `failed` and `errors` for the items that failed to save.
	 * @since 0.11.2 Reads the result object and adds `run_id`.
	 *
	 * @param Generation_Result $result    The generation result.
	 * @param string|null       $item_type Type of item (post, user, term, comment or attachment), to describe each one.
	 *
	 * @return array
	 */
	protected function build_batched_response_data( Generation_Result $result, ?string $item_type = null ): array {
		$ids = $result->get_ids();

		$response_data = [
			'generated' => $result->get_generated(),
			'failed'    => $result->get_failed(),
			'errors'    => $this->format_generation_failures( $result->get_failures() ),
			'ids'       => $ids,
			'links'     => $result->get_links(),
			'time'      => round( $result->get_time(), 3 ),
			'run_id'    => $result->get_run_id(),
		];

		if ( null !== $item_type ) {
			$response_data['items']    = $this->describe_generated_items( $item_type, $ids );
			$response_data['list_url'] = $this->get_generated_items_list_url( $item_type, $response_data['items'] );
		}

		$batch = $result->get_batch();

		// Add batching information if this is a batched request.
		if ( $batch->is_capped() || $batch->get_offset() > 0 ) {
			$response_data['is_capped'] = $batch->is_capped();
			$response_data['offset']    = $batch->get_next_offset();
			$response_data['total']     = $batch->get_total();
		}

		return $response_data;
	}

	/**
	 * Format success message with batching information.
	 *
	 * @since 0.9.0
	 * @since 0.11.0 Adds how many items failed and why.
	 * @since 0.11.2 Reads the result object.
	 *
	 * @param Generation_Result $result    The generation result.
	 * @param string            $item_type Type of items (post, user, etc.).
	 *
	 * @return string
	 */
	protected function format_batched_success_message( Generation_Result $result, string $item_type ): string {
		$message = sprintf(
			/* translators: 1: Number of items generated, 2: Item type label (singular or plural). */
			__( 'Successfully generated %1$d %2$s.', 'fakerpress' ),
			$result->get_generated(),
			$this->get_batched_item_label( $item_type, $result->get_generated() )
		);

		$batch = $result->get_batch();

		// Add batching information if this is part of a larger batch.
		if ( $batch->is_capped() || $batch->get_offset() > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: 1: Number of items attempted so far, 2: Total number of items requested. */
				__( '(Batch %1$d of %2$d total)', 'fakerpress' ),
				$batch->get_next_offset(),
				$batch->get_total()
			);
		}

		$failures = $result->get_failures();

		if ( $failures ) {
			$message .= ' ' . sprintf(
				/* translators: 1: Number of items that failed, 2: Error message of the first failed item. */
				_n( '%1$d failed: %2$s', '%1$d failed, first error: %2$s', count( $failures ), 'fakerpress' ),
				count( $failures ),
				$failures[0]->get_message()
			);
		}

		return $message;
	}

	/**
	 * Formats the failures for the response.
	 *
	 * @since 0.11.2
	 *
	 * @param Item_Failure[] $failures One entry per item that failed to save.
	 *
	 * @return array[] One `code` and `message` per failed item.
	 */
	protected function format_generation_failures( array $failures ): array {
		return array_map(
			static function ( Item_Failure $failure ) {
				return [
					'code'    => $failure->get_code(),
					'message' => $failure->get_message(),
				];
			},
			$failures
		);
	}

	/**
	 * Gets the translated singular or plural label for a generated item type.
	 *
	 * Each known type uses a literal `_n()` call so the strings can be extracted for translation.
	 *
	 * @since 0.10.0
	 *
	 * @param string $item_type Type of item: post, user, term, comment or attachment.
	 * @param int    $count     Number of items, used to pick the singular or plural form.
	 *
	 * @return string The label for the item type.
	 */
	protected function get_batched_item_label( $item_type, $count ) {
		switch ( $item_type ) {
			case 'post':
				return _n( 'post', 'posts', $count, 'fakerpress' );
			case 'user':
				return _n( 'user', 'users', $count, 'fakerpress' );
			case 'term':
				return _n( 'term', 'terms', $count, 'fakerpress' );
			case 'comment':
				return _n( 'comment', 'comments', $count, 'fakerpress' );
			case 'attachment':
				return _n( 'attachment', 'attachments', $count, 'fakerpress' );
			default:
				// Unknown types keep the untranslated label with a plural "s", as _n() did without a translation.
				return 1 === (int) $count ? $item_type : $item_type . 's';
		}
	}
}
