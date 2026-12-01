<?php
/**
 * Runs a generation request against a module.
 *
 * @package FakerPress
 */

namespace FakerPress\Generation;

use FakerPress\Exceptions\Generation_Exception;
use FakerPress\Exceptions\Generation_Failed_Exception;
use FakerPress\Exceptions\Module_Cannot_Generate_Exception;
use FakerPress\Exceptions\Module_Not_Found_Exception;
use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Factory;
use FakerPress\Module\Interface_Generatable_Module;
use Throwable;

/**
 * Class Generation_Service.
 *
 * The one place that runs a module: the REST endpoints call it, and so can WP-CLI commands,
 * add-ons and tests. It resolves the module, works out the batch, defers term and comment
 * counting, turns errors into typed exceptions and returns a typed result.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Generation
 */
final class Generation_Service {

	/**
	 * Maps the item types the API uses to the module slugs.
	 *
	 * @since 0.11.2
	 *
	 * @var array<string, string>
	 */
	private const MODULE_SLUGS = [
		'post'       => 'posts',
		'user'       => 'users',
		'term'       => 'terms',
		'comment'    => 'comments',
		'attachment' => 'attachments',
	];

	/**
	 * Builds the service.
	 *
	 * @since 0.11.2
	 *
	 * @param Factory             $modules          Registry of the generation modules.
	 * @param Batch_Calculator    $batch_calculator Works out how many items one batch generates.
	 * @param Generated_Item_Links $links           Builds the admin links for the created items.
	 */
	public function __construct(
		private Factory $modules,
		private Batch_Calculator $batch_calculator,
		private Generated_Item_Links $links
	) {}

	/**
	 * Gets the capability a caller needs to generate the item type.
	 *
	 * Callers outside REST run it themselves, so a WP-CLI command does not depend on a current user.
	 *
	 * @since 0.11.2
	 *
	 * @throws Module_Not_Found_Exception When no module is registered for the item type.
	 *
	 * @param string $item_type Item type: post, user, term, comment or attachment.
	 *
	 * @return string
	 */
	public function get_required_permission( string $item_type ): string {
		return $this->get_module( $item_type )::get_permission_required();
	}

	/**
	 * Generates one batch of items.
	 *
	 * @since 0.11.2
	 *
	 * @throws Module_Not_Found_Exception          When no module is registered for the item type.
	 * @throws Module_Cannot_Generate_Exception    When the module does not generate items.
	 * @throws Generation_Exception                When the module refuses the request.
	 * @throws Generation_Failed_Exception         When a module, provider or hook throws.
	 *
	 * @param Generation_Request $request The generation request.
	 *
	 * @return Generation_Result
	 */
	public function generate( Generation_Request $request ): Generation_Result {
		$module = $this->get_module( $request->get_item_type() );

		if ( ! $module instanceof Interface_Generatable_Module ) {
			throw new Module_Cannot_Generate_Exception();
		}

		$batch = $this->batch_calculator->calculate( $request, $module->get_amount_allowed(), $module->get_faker() );

		$terms_were_deferred    = wp_defer_term_counting();
		$comments_were_deferred = wp_defer_comment_counting();

		wp_defer_term_counting( true );
		wp_defer_comment_counting( true );

		$start_time = microtime( true );

		try {
			$ids = $module->parse_request( $batch->get_quantity(), $request->get_params() );
		} catch ( Throwable $exception ) {
			throw new Generation_Failed_Exception( $exception );
		} finally {
			// Turning deferral off updates the counts queued during the batch.
			if ( ! $terms_were_deferred ) {
				wp_defer_term_counting( false );
			}
			if ( ! $comments_were_deferred ) {
				wp_defer_comment_counting( false );
			}
		}

		if ( is_wp_error( $ids ) ) {
			throw Generation_Exception::from_wp_error( $ids );
		}

		$failures = array_map(
			[ Item_Failure::class, 'from_wp_error' ],
			array_values( array_filter( $module->get_errors(), 'is_wp_error' ) )
		);

		return new Generation_Result(
			$request->get_item_type(),
			array_values( $ids ),
			$this->links->get_links( $request->get_item_type(), $ids ),
			microtime( true ) - $start_time,
			$failures,
			$batch,
			$request->get_run_id()
		);
	}

	/**
	 * Resolves the module that generates the item type.
	 *
	 * @since 0.11.2
	 *
	 * @throws Module_Not_Found_Exception When no module is registered for the item type.
	 *
	 * @param string $item_type Item type: post, user, term, comment or attachment.
	 *
	 * @return Abstract_Module
	 */
	private function get_module( string $item_type ): Abstract_Module {
		$slug   = self::MODULE_SLUGS[ $item_type ] ?? $item_type;
		$module = $this->modules->get( $slug );

		if ( empty( $module ) ) {
			throw new Module_Not_Found_Exception( $item_type );
		}

		return $module;
	}
}
