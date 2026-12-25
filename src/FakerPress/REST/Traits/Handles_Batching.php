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

use FakerPress\Exceptions\Run_Query_Failed;
use FakerPress\Module\Attachment;
use FakerPress\Run_Index;
use FakerPress\Run_Item_Count;
use FakerPress\Run_Items;
use FakerPress\Seed;
use FakerPress\UUID;

use function FakerPress\make;

defined( 'ABSPATH' ) || exit;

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
	 * The index the runs are kept in.
	 *
	 * @since 0.12.1
	 *
	 * @var ?Run_Index
	 */
	protected ?Run_Index $run_index = null;

	/**
	 * The attachment module, which makes the attachments a batch creates on the side.
	 *
	 * @since 0.12.1
	 *
	 * @var ?Attachment
	 */
	protected ?Attachment $attachment_module = null;

	/**
	 * Counts what a run has on the site.
	 *
	 * @since 0.12.2
	 *
	 * @var ?Run_Items
	 */
	protected ?Run_Items $run_items = null;

	/**
	 * Builds the endpoint with what the batches need.
	 *
	 * @since 0.12.1
	 * @since 0.12.2 Adds `$run_items`.
	 *
	 * The container passes them all. All are optional because endpoints outside this plugin use the trait and are
	 * built with `new`, or have a constructor of their own; those get the shared instances on first use.
	 *
	 * @param ?Run_Index  $run_index         Optional. The index the runs are kept in.
	 * @param ?Attachment $attachment_module Optional. The attachment module, the same instance the meta and HTML providers use.
	 * @param ?Run_Items  $run_items         Optional. Counts what a run has on the site.
	 */
	public function __construct( ?Run_Index $run_index = null, ?Attachment $attachment_module = null, ?Run_Items $run_items = null ) {
		$this->run_index         = $run_index;
		$this->attachment_module = $attachment_module;
		$this->run_items         = $run_items;
	}

	/**
	 * Gets the run index, the injected one or, for an endpoint built without it, the shared one.
	 *
	 * @since 0.12.1
	 *
	 * @return Run_Index
	 */
	protected function get_run_index(): Run_Index {
		return $this->run_index ??= make( Run_Index::class );
	}

	/**
	 * Gets the attachment module, the injected one or, for an endpoint built without it, the shared one.
	 *
	 * @since 0.12.1
	 *
	 * @return Attachment
	 */
	protected function get_attachment_module(): Attachment {
		return $this->attachment_module ??= make( Attachment::class );
	}

	/**
	 * Gets the class that counts what a run has, the injected one or, for an endpoint built without it, the shared one.
	 *
	 * @since 0.12.2
	 *
	 * @return Run_Items
	 */
	protected function get_run_items(): Run_Items {
		return $this->run_items ??= make( Run_Items::class );
	}

	/**
	 * Calculate the quantity to generate with batching support.
	 *
	 * @since 0.9.0
	 *
	 * @param array $params Request parameters.
	 * @param mixed $module The module instance.
	 *
	 * @return array Array containing quantity, offset, total, and is_capped.
	 */
	protected function calculate_batched_quantity( $params, $module ) {
		// Apply the requested locale before any get_faker() call below, so the
		// generator is built with the right locale on first instantiation. parse_request()
		// sets it again later, but that runs after this method may have already cached
		// an en_US faker via numberBetween() for a qty range.
		if ( isset( $params['locale'] ) ) {
			$module->set_locale( $params['locale'] );
		}

		$allowed = $module->get_amount_allowed();
		$offset  = absint( $params['offset'] ?? 0 );
		$total   = absint( $params['total'] ?? 0 );
		$qty     = $total;

		// If no total is set, calculate from quantity or qty range.
		if ( ! $total ) {
			$qty = $params['quantity'] ?? 10;

			// Handle quantity range.
			if ( isset( $params['qty'] ) && is_array( $params['qty'] ) ) {
				$min = absint( $params['qty']['min'] ?? 1 );
				$max = max( absint( $params['qty']['max'] ?? $min ), $min );
				$qty = $module->get_faker()->numberBetween( $min, $max );
			}
			$total = $qty;
		}

		$is_capped = false;

		// Check if we need to cap the quantity.
		if ( $qty > $allowed ) {
			$is_capped = true;
			$qty       = $allowed;

			// Adjust for final batch.
			if ( $total < $offset + $allowed ) {
				$qty      += $total - ( $offset + $allowed );
				$is_capped = false;
			}
		}

		// Ensure minimum quantity.
		$qty = max( 1, $qty );

		return [
			'quantity'  => $qty,
			'offset'    => $offset,
			'total'     => $total,
			'is_capped' => $is_capped,
		];
	}

	/**
	 * Meta values the last batch generated but did not save, one entry per meta key.
	 *
	 * @since 0.12.0
	 *
	 * @var array<string,array{key:string,message:string,count:int}>
	 */
	protected array $meta_skipped = [];

	/**
	 * Runs the module for one batch.
	 *
	 * Term and comment counts are deferred while the batch runs and updated once at the end. An exception
	 * thrown while generating becomes a WP_Error here, so the module keeps throwing for other callers.
	 *
	 * @since 0.11.0
	 * @since 0.12.0 Collects the meta values that were not saved, for build_batched_response_data().
	 * @since 0.12.1 Sets the run ID on the module for the batch only, so items saved outside a batch are
	 *               never stamped with an ID from an earlier run.
	 *
	 * @param \FakerPress\Module\Abstract_Module $module   The module to run.
	 * @param int                                $quantity How many items to generate in this batch.
	 * @param array                              $params   Request parameters for the module.
	 * @param string                             $run_id   The run ID the items of this batch belong to.
	 *
	 * @return array|\WP_Error IDs of the generated items, or the error that stopped the batch.
	 */
	protected function run_batched_generation( \FakerPress\Module\Abstract_Module $module, int $quantity, array $params, string $run_id = '' ): array|\WP_Error {
		// Every module defines parse_request(), but with its own signature, so it isn't on the base class.
		if ( ! method_exists( $module, 'parse_request' ) ) {
			return new \WP_Error( 'fakerpress_module_cannot_generate', __( 'This module cannot generate items.', 'fakerpress' ), [ 'status' => 500 ] );
		}

		$terms_were_deferred    = wp_defer_term_counting();
		$comments_were_deferred = wp_defer_comment_counting();

		wp_defer_term_counting( true );
		wp_defer_comment_counting( true );

		// Modules are singletons, so the run ID only lives on them while the batch runs. Attachments a batch makes
		// on the side, such as featured or inline images, come from the attachment module, so it joins the run too.
		$stamped = [ $module ];
		$media   = $this->get_attachment_module();
		if ( $media !== $module ) {
			$stamped[] = $media;
		}

		$previous_run_ids = [];
		foreach ( $stamped as $index => $stamped_module ) {
			$previous_run_ids[ $index ] = $stamped_module->get_run_id();
			$stamped_module->set_run_id( $run_id );
		}

		$this->meta_skipped = [];
		$collect            = function ( $key, $reason ): void {
			$this->meta_skipped[ $key ] ??= [
				'key'     => (string) $key,
				'message' => (string) $reason,
				'count'   => 0,
			];
			++$this->meta_skipped[ $key ]['count'];
		};

		add_action( 'fakerpress.module.meta.value_refused', $collect, 10, 2 );

		try {
			return $module->parse_request( $quantity, $params );
		} catch ( \Throwable $exception ) {
			return new \WP_Error(
				'fakerpress_generation_failed',
				sprintf(
					/* translators: %s: Message of the error that stopped the generation. */
					__( 'Generation stopped by an error: %s', 'fakerpress' ),
					$exception->getMessage()
				),
				[ 'status' => 500 ]
			);
		} finally {
			// Put back what was there, so a batch started from inside another one does not unstamp the outer one.
			foreach ( $stamped as $index => $stamped_module ) {
				$stamped_module->set_run_id( $previous_run_ids[ $index ] );
			}
			remove_action( 'fakerpress.module.meta.value_refused', $collect );

			// Turning deferral off updates the counts queued during the batch.
			if ( ! $terms_were_deferred ) {
				wp_defer_term_counting( false );
			}
			if ( ! $comments_were_deferred ) {
				wp_defer_comment_counting( false );
			}
		}
	}

	/**
	 * Gets the errors of the items that failed to save in the last batch.
	 *
	 * @since 0.11.0
	 *
	 * @param \FakerPress\Module\Abstract_Module $module The module that ran the batch.
	 *
	 * @return array[] One `code` and `message` per failed item.
	 */
	protected function get_batched_errors( \FakerPress\Module\Abstract_Module $module ): array {
		$errors = $module->get_errors();

		return array_values(
			array_map(
				static function ( $error ) {
					return [
						'code'    => (string) $error->get_error_code(),
						'message' => $error->get_error_message(),
					];
				},
				array_filter( $errors, 'is_wp_error' )
			)
		);
	}

	/**
	 * Resolves the run ID for a batch.
	 *
	 * The first batch has no ID, so one is minted here: a client never picks its own. Later batches send the
	 * ID back, and it is only used when it names a run in the index that the current user started with the
	 * same module and has not finished. Anything else gets the same "not found" error, so a request cannot
	 * tell another user's run from one that does not exist.
	 *
	 * @since 0.12.1
	 * @since 0.12.2 Rejects a later batch whose seed differs from the seed recorded for the run.
	 *
	 * @param array  $params Request parameters.
	 * @param string $module The slug of the module the batch runs.
	 *
	 * @return string|\WP_Error The run ID, or the error when the sent one is not usable.
	 */
	protected function resolve_run_id( array $params, string $module ): string|\WP_Error {
		$sent = is_string( $params['run_id'] ?? null ) ? strtolower( $params['run_id'] ) : '';

		if ( $sent === '' ) {
			return UUID::v7();
		}

		if ( ! UUID::is_v7( $sent ) ) {
			return new \WP_Error(
				'fakerpress_invalid_run_id',
				__( 'The run ID is not a valid UUID v7.', 'fakerpress' ),
				[ 'status' => 400 ]
			);
		}

		$run = $this->get_run_index()->get( $sent );

		if ( $run === null || ! $run->accepts_batch( $module, get_current_user_id() ) ) {
			return new \WP_Error(
				'fakerpress_run_not_found',
				__( 'No run matches this ID.', 'fakerpress' ),
				[ 'status' => 400 ]
			);
		}

		$sent_seed = isset( $params['seed'] ) ? (int) $params['seed'] : null;

		if ( $sent_seed !== $run->seed ) {
			return new \WP_Error(
				'fakerpress_run_seed_mismatch',
				__( 'The seed does not match the seed this run was started with.', 'fakerpress' ),
				[ 'status' => 400 ]
			);
		}

		return $sent;
	}

	/**
	 * Gets the seed a batch uses: the one recorded for its run, or the one the request sent for a new run.
	 *
	 * @since 0.12.2
	 *
	 * @param array  $params Request parameters.
	 * @param string $run_id The run ID.
	 *
	 * @return ?int The seed, or null when the run is not seeded.
	 */
	protected function resolve_run_seed( array $params, string $run_id ): ?int {
		$run = $this->get_run_index()->get( $run_id );

		if ( $run !== null ) {
			return $run->seed;
		}

		return isset( $params['seed'] ) ? (int) $params['seed'] : null;
	}

	/**
	 * Runs one batch: works out its quantity, seeds the generator when the run is seeded, and generates.
	 *
	 * A seeded run derives a seed per batch, so every batch and the items it makes on the side repeat when the
	 * same settings are sent again. Every module's generator draws from PHP's shared random source, so seeding
	 * the module the batch runs seeds the whole batch. The previous seed is put back after the batch.
	 *
	 * @since 0.12.2
	 *
	 * @param \FakerPress\Module\Abstract_Module $module The module to run.
	 * @param array                              $params Request parameters for the module.
	 * @param string                             $run_id The run ID the items of this batch belong to.
	 *
	 * @return array An array with `batch_info`, `results` and `seed`.
	 */
	protected function run_batch( \FakerPress\Module\Abstract_Module $module, array $params, string $run_id ): array {
		$run   = $this->get_run_index()->get( $run_id );
		$batch = $run->batches ?? 0;
		$seed  = $this->resolve_run_seed( $params, $run_id );

		// Modules are singletons, so the seed only lives on the module while the batch runs.
		$previous_seed = $module->get_seed();
		$module->set_seed( null === $seed ? null : Seed::derive( $seed, 'batch', (string) $batch ) );

		try {
			$batch_info = $this->calculate_batched_quantity( $params, $module );
			$results    = $this->run_batched_generation( $module, $batch_info['quantity'], $params, $run_id );
		} finally {
			// Put back what was there, so a batch started from inside another one does not unseed the outer one.
			$module->set_seed( $previous_seed );
		}

		return [
			'batch_info' => $batch_info,
			'results'    => $results,
			'seed'       => $seed,
		];
	}

	/**
	 * Adds one batch to the recent runs index.
	 *
	 * @since 0.12.1
	 * @since 0.12.2 Forwards the seed the run was started with.
	 *
	 * @param string $run_id The run ID.
	 * @param string $module The module slug that generated the batch.
	 * @param int    $items  How many items the batch generated.
	 * @param ?int   $seed   Optional. The seed the run was started with, or null when it was not seeded.
	 *
	 * @return ?string The run ID, or null when the index could not store the batch. The response then leaves the
	 *                 run ID out, so the client does not send back an ID the next batch would refuse.
	 */
	protected function record_run_batch( string $run_id, string $module, int $items, ?int $seed = null ): ?string {
		return $this->get_run_index()->record( $run_id, $module, $items, get_current_user_id(), $seed ) ? $run_id : null;
	}

	/**
	 * Builds the error response for a batch that stopped, and records what it saved before that.
	 *
	 * @since 0.12.2
	 *
	 * @param \WP_Error $error  The error that stopped the batch.
	 * @param string    $run_id The run ID of the batch.
	 * @param string    $module The module slug that generated the batch.
	 *
	 * @return \WP_REST_Response With the run ID and how many items the batch saved, unless the run has nothing on the site.
	 */
	protected function stopped_batch_response( \WP_Error $error, string $run_id, string $module ): \WP_REST_Response {
		$status = $error->get_error_data()['status'] ?? 400;
		$data   = [ 'status' => $status ];

		try {
			$counts = $this->get_run_items()->count( $run_id );
		} catch ( Run_Query_Failed $exception ) {
			// It may have saved something, and without the run ID nobody could find that.
			$counts = null;
		}

		if ( $counts !== [] ) {
			$made  = array_sum( array_map( static fn( Run_Item_Count $count ): int => $count->type->value === $module ? $count->count : 0, $counts ?? [] ) );
			$known = $this->get_run_index()->get( $run_id )->items ?? 0;

			$saved = max( 0, $made - $known );

			$this->record_run_batch( $run_id, $module, $saved );
			$data['run_id']    = $run_id;
			$data['generated'] = $saved;
		}

		return $this->error_response( $error->get_error_message(), $error->get_error_code(), $status, $data );
	}

	/**
	 * Build batched response data.
	 *
	 * @since 0.9.0
	 * @since 0.10.0 Adds `items` and `list_url` when the item type is given.
	 * @since 0.11.0 Adds `failed` and `errors` for the items that failed to save.
	 * @since 0.12.0 Adds `meta_skipped` for the meta values that were not saved.
	 * @since 0.12.1 Adds the run ID the client sends back on later batches.
	 * @since 0.12.2 Adds the seed when the run is seeded.
	 *
	 * @param array       $results         The generation results.
	 * @param array       $batch_info      Batching information from calculate_batched_quantity.
	 * @param array       $formatted_links Formatted links for the generated items.
	 * @param float       $generation_time Time taken for generation.
	 * @param string|null $item_type       Type of item (post, user, term, comment or attachment), to describe each one.
	 * @param array[]     $errors          Failed items from get_batched_errors().
	 * @param array[]     $warnings        What the request asked for and was left out, from Warnings::get().
	 * @param string|null $run_id          The run ID the generated items belong to.
	 * @param int|null    $seed            The seed the run was started with, or null when it was not seeded.
	 *
	 * @since 0.12.0 Adds `warnings`.
	 *
	 * @return array
	 */
	protected function build_batched_response_data( $results, $batch_info, $formatted_links, $generation_time, $item_type = null, $errors = [], $warnings = [], ?string $run_id = null, ?int $seed = null ) {
		$response_data = [
			'generated'    => count( $results ),
			'failed'       => count( $errors ),
			'errors'       => $errors,
			'meta_skipped' => array_values( $this->meta_skipped ),
			'warnings'     => $warnings,
			'ids'          => $results,
			'links'        => $formatted_links,
			'time'         => round( $generation_time, 3 ),
		];

		if ( $run_id !== null ) {
			$response_data['run_id'] = $run_id;
		}

		if ( $seed !== null ) {
			$response_data['seed'] = $seed;
		}

		if ( null !== $item_type ) {
			$response_data['items']    = $this->describe_generated_items( $item_type, $results );
			$response_data['list_url'] = $this->get_generated_items_list_url( $item_type, $response_data['items'] );
		}

		// Add batching information if this is a batched request.
		if ( $batch_info['is_capped'] || $batch_info['offset'] > 0 ) {
			$response_data['is_capped'] = $batch_info['is_capped'];
			$response_data['offset']    = $batch_info['offset'] + $batch_info['quantity'];
			$response_data['total']     = $batch_info['total'];
		}

		return $response_data;
	}

	/**
	 * Format success message with batching information.
	 *
	 * @since 0.9.0
	 * @since 0.11.0 Adds how many items failed and why.
	 * @since 0.12.0 Adds which meta values were not saved and why.
	 *
	 * @param int     $generated_count Number of items generated in this batch.
	 * @param string  $item_type       Type of items (posts, users, etc.).
	 * @param array   $batch_info      Batching information.
	 * @param array[] $errors          Failed items from get_batched_errors().
	 * @param array[] $warnings        What the request asked for and was left out, from Warnings::get().
	 *
	 * @since 0.12.0 Adds how many values of the request were left out.
	 *
	 * @return string
	 */
	protected function format_batched_success_message( $generated_count, $item_type, $batch_info, $errors = [], $warnings = [] ) {
		$message = sprintf(
			/* translators: 1: Number of items generated, 2: Item type label (singular or plural). */
			__( 'Successfully generated %1$d %2$s.', 'fakerpress' ),
			$generated_count,
			$this->get_batched_item_label( $item_type, $generated_count )
		);

		// Add batching information if this is part of a larger batch.
		if ( $batch_info['is_capped'] || $batch_info['offset'] > 0 ) {
			$current_total = $batch_info['offset'] + $batch_info['quantity'];
			$message      .= ' ' . sprintf(
				/* translators: 1: Number of items generated so far, 2: Total number of items requested. */
				__( '(Batch %1$d of %2$d total)', 'fakerpress' ),
				$current_total,
				$batch_info['total']
			);
		}

		if ( $errors ) {
			$message .= ' ' . sprintf(
				/* translators: 1: Number of items that failed, 2: Error message of the first failed item. */
				_n( '%1$d failed: %2$s', '%1$d failed, first error: %2$s', count( $errors ), 'fakerpress' ),
				count( $errors ),
				$errors[0]['message']
			);
		}

		foreach ( $this->meta_skipped as $skipped ) {
			$message .= ' ' . sprintf(
				/* translators: 1: Meta key, 2: Reason the value was not saved. */
				__( 'The meta "%1$s" was not saved: %2$s.', 'fakerpress' ),
				$skipped['key'],
				$skipped['message']
			);
		}

		if ( $warnings ) {
			$message .= ' ' . sprintf(
				/* translators: %d: Number of values in the request that were left out. */
				_n( '%d value in the request was left out, see "warnings".', '%d values in the request were left out, see "warnings".', count( $warnings ), 'fakerpress' ),
				count( $warnings )
			);
		}

		return $message;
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
