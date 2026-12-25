<?php
/**
 * Fixture REST endpoint used by the Registry and controller tests.
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests\Fixtures;

use FakerPress\REST\Abstract_Endpoint;

/**
 * A REST endpoint without routes, enough to check it is built and returned.
 */
class Test_Endpoint extends Abstract_Endpoint {

	/**
	 * @inheritDoc
	 */
	public function get_base_route(): string {
		return '/test';
	}

	/**
	 * @inheritDoc
	 */
	protected function get_routes() {
		return [];
	}

	/**
	 * @inheritDoc
	 */
	protected function get_endpoint_args(): array {
		return [];
	}

	/**
	 * @inheritDoc
	 */
	public function get_request_schema() {
		return [];
	}

	/**
	 * @inheritDoc
	 */
	public function get_response_schema() {
		return [];
	}
}
