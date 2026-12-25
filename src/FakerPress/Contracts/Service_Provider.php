<?php
/**
 * Base service provider for the FakerPress container.
 *
 * @package FakerPress
 */

namespace FakerPress\Contracts;

use FakerPress\ThirdParty\lucatume\DI52\ServiceProvider as DI52_Service_Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract class for Service Providers.
 *
 * @since TBD
 */
abstract class Service_Provider extends DI52_Service_Provider {
	// Intentionally empty.
}
