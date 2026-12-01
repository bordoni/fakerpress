<?php
/**
 * Registers the FakerPress WP-CLI commands.
 *
 * @package FakerPress
 */

namespace FakerPress\CLI;

use FakerPress\Contracts\Service_Provider;
use WP_CLI;

use function FakerPress\make;

/**
 * Class Provider.
 *
 * The provider is registered on every request but does nothing unless the process is WP-CLI, so the
 * plugin does not load the command class or the WP_CLI API on web requests.
 *
 * @since 0.11.2
 *
 * @package FakerPress\CLI
 */
final class Provider extends Service_Provider {

	/**
	 * Registers the commands with WP-CLI.
	 *
	 * @since 0.11.2
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( WP_CLI::class ) ) {
			return;
		}

		$command = make( Command::class );

		WP_CLI::add_command( 'fakerpress generate', [ $command, 'generate' ] );
		WP_CLI::add_command( 'fakerpress generate-set', [ $command, 'generate_set' ] );
		WP_CLI::add_command( 'fakerpress modules', [ $command, 'modules' ] );
	}
}
