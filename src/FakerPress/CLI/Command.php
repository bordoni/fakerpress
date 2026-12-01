<?php
/**
 * WP-CLI commands for generating fake content.
 *
 * @package FakerPress
 */

namespace FakerPress\CLI;

use FakerPress\Exceptions\Invalid_Config_Exception;
use FakerPress\Module\Factory;
use FakerPress\Module\Interface_Generatable_Module;
use JsonException;
use WP_CLI;
use WP_CLI\Utils;

/**
 * Class Command.
 *
 * The class does not extend WP_CLI_Command on purpose: the provider registers only the three public
 * methods as commands, so helper methods stay internal and the class is usable in tests without a
 * WP-CLI runtime.
 *
 * @since 0.11.2
 *
 * @package FakerPress\CLI
 */
final class Command {

	/**
	 * Formats the `generate` and `generate-set` commands accept.
	 *
	 * @var string[]
	 */
	private const OUTPUT_FORMATS = [ 'summary', 'json', 'ids', 'table' ];

	/**
	 * Formats the `modules` command accepts.
	 *
	 * @var string[]
	 */
	private const LIST_FORMATS = [ 'table', 'json', 'csv' ];

	/**
	 * Builds the command.
	 *
	 * @since 0.11.2
	 *
	 * @param Argument_Parser $argument_parser Validates module names and parameters.
	 * @param Config_File     $config_file     Loads a JSON generation set.
	 * @param Runner          $runner          Runs the steps through the generation service.
	 * @param Factory         $modules         Lists the registered generation modules.
	 */
	public function __construct(
		private Argument_Parser $argument_parser,
		private Config_File $config_file,
		private Runner $runner,
		private Factory $modules
	) {}

	/**
	 * Generates items for one module.
	 *
	 * ## OPTIONS
	 *
	 * <module>
	 * : Module to generate: posts, users, terms, comments or attachments.
	 *
	 * [--quantity=<quantity>]
	 * : How many items to generate in total. Defaults to 10.
	 *
	 * [--params=<json>]
	 * : Module parameters as a JSON object. Individual flags override these values.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: summary
	 * options:
	 *   - summary
	 *   - json
	 *   - ids
	 *   - table
	 * ---
	 *
	 * [--post_types=<post_types>]
	 * : Post types to sample from, as a comma-separated list.
	 *
	 * [--post_type=<post_type>]
	 * : Alias for --post_types, for a single post type.
	 *
	 * [--post_status=<post_status>]
	 * : Status of the generated posts.
	 *
	 * [--author=<author>]
	 * : Author user IDs to sample from, as a comma-separated list.
	 *
	 * [--author_ids=<author_ids>]
	 * : Alias for --author.
	 *
	 * [--comment_status=<comment_status>]
	 * : Comment statuses to sample from, as a comma-separated list.
	 *
	 * [--interval_date=<json>]
	 * : Date range as a JSON object with min and max.
	 *
	 * [--content_size=<size>]
	 * : Content size, as a number or a JSON [min, max] pair.
	 *
	 * [--excerpt_size=<size>]
	 * : Excerpt size, as a number or a JSON [min, max] pair.
	 *
	 * [--use_html]
	 * : Whether the generated content contains HTML.
	 *
	 * [--html_tags=<html_tags>]
	 * : HTML tags to use in the content, as a comma-separated list.
	 *
	 * [--post_parent=<post_parent>]
	 * : Parent post IDs to sample from, as a comma-separated list.
	 *
	 * [--images_origin=<images_origin>]
	 * : Image providers for the content, as a comma-separated list.
	 *
	 * [--taxonomy=<json>]
	 * : Taxonomy assignment rules as a JSON array of rule objects.
	 *
	 * [--meta=<json>]
	 * : Meta rules as a JSON array of objects with a type and a name.
	 *
	 * [--roles=<roles>]
	 * : User roles to sample from, as a comma-separated list.
	 *
	 * [--role=<role>]
	 * : Alias for --roles, for a single role.
	 *
	 * [--description_size=<size>]
	 * : User description size, as a number or a JSON [min, max] pair.
	 *
	 * [--taxonomies=<taxonomies>]
	 * : Taxonomies to sample from for terms, as a comma-separated list.
	 *
	 * [--size=<size>]
	 * : Term name size, as a number or a JSON [min, max] pair.
	 *
	 * [--type=<type>]
	 * : Comment types to sample from, as a comma-separated list.
	 *
	 * [--comment_approved=<comment_approved>]
	 * : Comment status as 1, 0, spam or trash.
	 *
	 * [--provider=<provider>]
	 * : Attachment image provider, placeholder or lorempicsum.
	 *
	 * [--width=<json>]
	 * : Attachment width, as a number or a JSON [min, max] pair.
	 *
	 * [--height=<json>]
	 * : Attachment height, as a number or a JSON [min, max] pair.
	 *
	 * [--aspect_ratio=<aspect_ratio>]
	 * : Attachment aspect ratio.
	 *
	 * [--generate_alt_text]
	 * : Whether to generate alt text for attachments.
	 *
	 * [--generate_caption]
	 * : Whether to generate captions for attachments.
	 *
	 * [--generate_description]
	 * : Whether to generate descriptions for attachments.
	 *
	 * [--date_range=<json>]
	 * : Attachment date range as a JSON object with min and max.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fakerpress generate posts --quantity=20 --post_types=post,page --post_status=publish
	 *     wp fakerpress generate users --quantity=5 --roles=subscriber
	 *     wp fakerpress generate posts --quantity=2 --params='{"post_types":["post"]}' --format=json
	 *     wp fakerpress generate posts --quantity=2 --taxonomy='[{"taxonomies":["category"],"rate":100}]'
	 *
	 * @since 0.11.2
	 *
	 * @param array $args       Positional arguments; the first one is the module.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public function generate( array $args, array $assoc_args ): void {
		try {
			$item_type = $this->argument_parser->normalize_item_type( (string) ( $args[0] ?? '' ) );
			$quantity  = $this->argument_parser->parse_quantity( $assoc_args['quantity'] ?? 10 );
			$params    = $this->argument_parser->parse( $item_type, $this->collect_params( $item_type, $assoc_args ) );
			$format    = $this->output_format( $assoc_args, self::OUTPUT_FORMATS );

			$run = $this->runner->run(
				new Generation_Set(
					[
						new Generation_Step( $item_type, $params, $quantity ),
					]
				)
			);

			$this->output( $run, $format );
		} catch ( Invalid_Config_Exception $exception ) {
			WP_CLI::error( $exception->getMessage() );
		}
	}

	/**
	 * Generates every step of a JSON config file.
	 *
	 * The whole file is validated before the first item is generated. The run is not a transaction:
	 * if a later step fails, the items generated by earlier steps stay in the database.
	 *
	 * ## OPTIONS
	 *
	 * --config=<path>
	 * : Path to the JSON config file.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: summary
	 * options:
	 *   - summary
	 *   - json
	 *   - ids
	 *   - table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp fakerpress generate-set --config=/path/to/dataset.json
	 *     wp fakerpress generate-set --config=/path/to/dataset.json --format=json
	 *
	 * ## CONFIG
	 *
	 *     {
	 *       "steps": [
	 *         { "module": "users", "quantity": 5, "params": { "roles": [ "subscriber" ] } },
	 *         { "module": "posts", "quantity": 20, "params": { "post_types": [ "post" ], "post_status": "publish" } }
	 *       ]
	 *     }
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When --config is missing; caught and reported as a command error.
	 *
	 * @param array $args       Positional arguments; none are expected.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public function generate_set( array $args, array $assoc_args ): void {
		try {
			if ( ! isset( $assoc_args['config'] ) ) {
				throw new Invalid_Config_Exception( __( 'The --config path is required.', 'fakerpress' ) );
			}

			$format = $this->output_format( $assoc_args, self::OUTPUT_FORMATS );
			$set    = $this->config_file->load( (string) $assoc_args['config'] );
			$run    = $this->runner->run( $set );

			$this->output( $run, $format );
		} catch ( Invalid_Config_Exception $exception ) {
			WP_CLI::error( $exception->getMessage() );
		}
	}

	/**
	 * Lists the modules that can generate items.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp fakerpress modules
	 *     wp fakerpress modules --format=json
	 *
	 * @since 0.11.2
	 *
	 * @param array $args       Positional arguments; none are expected.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public function modules( array $args, array $assoc_args ): void {
		try {
			$format = $this->output_format( $assoc_args, self::LIST_FORMATS );
		} catch ( Invalid_Config_Exception $exception ) {
			WP_CLI::error( $exception->getMessage() );
		}

		Utils\format_items(
			$format,
			$this->get_module_rows(),
			[ 'module', 'item_type', 'per_batch', 'parameters' ]
		);
	}

	/**
	 * Builds one row per module that can generate items.
	 *
	 * @since 0.11.2
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_module_rows(): array {
		$rows = [];

		foreach ( $this->argument_parser->get_modules() as $slug => $item_type ) {
			$module = $this->modules->get( $slug );

			if ( ! $module instanceof Interface_Generatable_Module ) {
				continue;
			}

			$parameters = $this->argument_parser->get_parameter_names( $item_type );
			sort( $parameters );

			$rows[] = [
				'module'     => $slug,
				'item_type'  => $item_type,
				'per_batch'  => $module->get_amount_allowed(),
				'parameters' => implode( ', ', $parameters ),
			];
		}

		return $rows;
	}

	/**
	 * Merges the `--params` JSON and the individual module flags.
	 *
	 * Aliases are resolved inside each source before the merge, so `--role=editor` overrides a `roles`
	 * value in `--params` instead of looking like a request that sent both names. A source that sends an
	 * alias and its canonical name still fails validation.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When `--params` is not a JSON object.
	 *
	 * @param string               $item_type  Item type, used to resolve parameter aliases.
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 *
	 * @return array<string, mixed>
	 */
	private function collect_params( string $item_type, array $assoc_args ): array {
		$params = [];

		if ( isset( $assoc_args['params'] ) ) {
			if ( ! is_string( $assoc_args['params'] ) ) {
				throw new Invalid_Config_Exception( __( 'The --params value must be a JSON object.', 'fakerpress' ) );
			}

			$trimmed = ltrim( $assoc_args['params'] );

			// Checking the JSON type directly keeps {} valid while [] and null are refused.
			if ( '' === $trimmed || '{' !== $trimmed[0] ) {
				throw new Invalid_Config_Exception( __( 'The --params value must be a JSON object.', 'fakerpress' ) );
			}

			try {
				$params = json_decode( $assoc_args['params'], true, 512, JSON_THROW_ON_ERROR );
			} catch ( JsonException $exception ) {
				throw new Invalid_Config_Exception(
					sprintf(
						/* translators: %s: Reason the JSON parser rejected the parameters. */
						__( 'The --params value is not valid JSON: %s.', 'fakerpress' ),
						$exception->getMessage()
					),
					0,
					$exception
				);
			}

			if ( ! is_array( $params ) ) {
				throw new Invalid_Config_Exception( __( 'The --params value must be a JSON object.', 'fakerpress' ) );
			}

			$params = $this->argument_parser->resolve_parameter_names( $item_type, $params );
		}

		$flags       = array_diff_key( $assoc_args, array_flip( [ 'quantity', 'params', 'format' ] ) );
		$flag_params = [];

		foreach ( $flags as $name => $value ) {
			$flag_params[ $name ] = is_string( $value ) ? $this->decode_json_value( $value ) : $value;
		}

		$flag_params = $this->argument_parser->resolve_parameter_names( $item_type, $flag_params );

		return array_replace( $params, $flag_params );
	}

	/**
	 * Decodes a flag value that holds a JSON object or array.
	 *
	 * Nested settings such as a taxonomy rule or a date range do not fit in a comma-separated flag,
	 * so they are passed as JSON. A value that is not valid JSON stays a string and is validated by
	 * the argument parser like any other flag.
	 *
	 * @since 0.11.2
	 *
	 * @param string $value Flag value.
	 *
	 * @return mixed
	 */
	private function decode_json_value( string $value ) {
		$trimmed = ltrim( $value );

		if ( '' === $trimmed || ( '[' !== $trimmed[0] && '{' !== $trimmed[0] ) ) {
			return $value;
		}

		try {
			return json_decode( $value, true, 512, JSON_THROW_ON_ERROR );
		} catch ( JsonException $exception ) {
			return $value;
		}
	}

	/**
	 * Validates the output format.
	 *
	 * @since 0.11.2
	 *
	 * @throws Invalid_Config_Exception When the format is not one the command supports.
	 *
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 * @param string[]             $allowed    Formats the command supports.
	 *
	 * @return string
	 */
	private function output_format( array $assoc_args, array $allowed ): string {
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'summary';

		if ( 'summary' === $format && ! in_array( 'summary', $allowed, true ) ) {
			$format = 'table';
		}

		if ( ! in_array( $format, $allowed, true ) ) {
			throw new Invalid_Config_Exception(
				sprintf(
					/* translators: 1: Format the caller asked for, 2: Formats the command accepts. */
					__( 'Unknown format "%1$s". Use one of: %2$s.', 'fakerpress' ),
					$format,
					implode( ', ', $allowed )
				)
			);
		}

		return $format;
	}

	/**
	 * Writes the run in the requested format and sets the exit code.
	 *
	 * @since 0.11.2
	 *
	 * @param Run_Result $run    The run to report.
	 * @param string     $format One of the supported output formats.
	 *
	 * @return void
	 */
	private function output( Run_Result $run, string $format ): void {
		switch ( $format ) {
			case 'json':
				WP_CLI::line( (string) wp_json_encode( $run->to_array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
				break;
			case 'ids':
				WP_CLI::line( implode( ' ', $run->get_ids() ) );
				break;
			case 'table':
				Utils\format_items(
					'table',
					array_map(
						static fn( Step_Result $step ): array => [
							'module'    => $step->get_item_type(),
							'requested' => $step->get_requested(),
							'generated' => $step->get_generated(),
							'failed'    => $step->get_failed(),
							'batches'   => $step->get_batches(),
							'ids'       => implode( ' ', $step->get_ids() ),
							'time'      => round( $step->get_time(), 3 ),
						],
						$run->get_steps()
					),
					[ 'module', 'requested', 'generated', 'failed', 'batches', 'ids', 'time' ]
				);
				break;
			case 'summary':
			default:
				$this->output_summary( $run );
				break;
		}

		// The summary writes its own warning, so a script that reads JSON gets the message on stderr only.
		if ( 'summary' !== $format && null !== $run->get_error() ) {
			WP_CLI::warning( $run->get_error() );
		}

		if ( ! $run->is_success() ) {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Writes a human summary of the run.
	 *
	 * @since 0.11.2
	 *
	 * @param Run_Result $run The run to report.
	 *
	 * @return void
	 */
	private function output_summary( Run_Result $run ): void {
		foreach ( $run->get_steps() as $step ) {
			WP_CLI::log(
				sprintf(
					/* translators: 1: Items created, 2: Items requested, 3: Item label, 4: Number of batches, 5: Seconds the step took. */
					__( 'Generated %1$d of %2$d %3$s in %4$d batch(es), %5$s seconds.', 'fakerpress' ),
					$step->get_generated(),
					$step->get_requested(),
					$this->get_item_label( $step->get_item_type(), $step->get_requested() ),
					$step->get_batches(),
					number_format_i18n( $step->get_time(), 3 )
				)
			);

			if ( $step->get_ids() ) {
				WP_CLI::log( 'IDs: ' . implode( ' ', $step->get_ids() ) );
			}

			foreach ( $step->get_failures() as $failure ) {
				WP_CLI::warning( sprintf( '%s: %s', $failure->get_code(), $failure->get_message() ) );
			}
		}

		if ( ! $run->is_success() ) {
			if ( null !== $run->get_error() ) {
				WP_CLI::warning( $run->get_error() );
			} else {
				WP_CLI::warning(
					sprintf(
						/* translators: 1: Items that failed, 2: Items that were created. */
						__( '%1$d item(s) failed. %2$d item(s) were generated in total.', 'fakerpress' ),
						$run->get_failed(),
						$run->get_generated()
					)
				);
			}

			return;
		}

		WP_CLI::success(
			sprintf(
				/* translators: 1: Items that were created, 2: Seconds the run took. */
				__( 'Generated %1$d item(s) in %2$s seconds.', 'fakerpress' ),
				$run->get_generated(),
				number_format_i18n( $run->get_time(), 3 )
			)
		);
	}

	/**
	 * Gets the translated singular or plural label for an item type.
	 *
	 * @since 0.11.2
	 *
	 * @param string $item_type Item type.
	 * @param int    $count     Number of items, used to pick the singular or plural form.
	 *
	 * @return string
	 */
	private function get_item_label( string $item_type, int $count ): string {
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
				return 1 === $count ? $item_type : $item_type . 's';
		}
	}
}
