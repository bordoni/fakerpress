<?php
/**
 * Admin view for the posts generator page.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Admin;
use FakerPress\Module\Post;
use FakerPress\Plugin;
use FakerPress\Provider\Image\Placeholder;
use FakerPress\Provider\Image\LoremPicsum;
use function FakerPress\get_request_var;
use function FakerPress\make;

/**
 * Admin view for the posts generator page: React mount point plus the legacy form handler.
 *
 * @since 0.6.4
 *
 * @package FakerPress\Admin\View
 */
class Post_View extends Abstract_View {
	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'posts';
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return esc_attr__( 'Posts', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return esc_attr__( 'Generate Posts', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function has_menu(): bool {
		return true;
	}

	/**
	 * @inheritDoc
	 */
	protected function get_page_data(): array {
		$post_types = get_post_types( [ 'public' => true ], 'objects' );
		$taxonomies = get_taxonomies( [ 'public' => true ], 'objects' );

		// Pre-fill a default taxonomy rule mirroring the stable generator
		// ( categories + tags when those taxonomies exist on the site ).
		$default_taxonomy_names = array_values(
			array_intersect( [ 'category', 'post_tag' ], array_keys( $taxonomies ) )
		);

		$default_taxonomy = empty( $default_taxonomy_names )
			? []
			: [
				[
					'taxonomies' => $default_taxonomy_names,
					'terms'      => [],
					'rate'       => 85,
					'qty'        => [
						'min' => 1,
						'max' => 4,
					],
				],
			];

		/**
		 * Filters the default taxonomy rules pre-filled in the post generator.
		 *
		 * @since 0.9.1
		 *
		 * @param array $default_taxonomy Default taxonomy rule definitions.
		 */
		$default_taxonomy = apply_filters( 'fakerpress.posts.default_taxonomy', $default_taxonomy );

		return [
			'post_types'          => array_map(
				static function ( $pt ) {
					$default_meta = post_type_supports( $pt->name, 'thumbnail' )
						? [
							[
								'type'   => 'attachment',
								'name'   => '_thumbnail_id',
								'weight' => 75,
								'config' => [
									'store'     => 'id',
									'providers' => implode( ',', [ Placeholder::ID, LoremPicsum::ID ] ),
								],
							],
						]
						: [];

					/**
					 * Filters the default meta rules pre-filled in the post generator for a post type.
					 *
					 * @since 0.9.1
					 *
					 * @param array  $default_meta Default meta rule definitions, each with `type`, `name` and `config`.
					 * @param string $post_type    The post type name.
					 */
					$default_meta = apply_filters( 'fakerpress.posts.default_meta', $default_meta, $pt->name );

					return [
						'name'         => $pt->name,
						'label'        => $pt->label,
						'default_meta' => $default_meta,
					];
				},
				$post_types
			),
			'taxonomies'          => array_map(
				static function ( $tax ) {
					return [
						'name'  => $tax->name,
						'label' => $tax->label,
					];
				},
				$taxonomies 
			),
			'comment_statuses'    => [ 'open', 'closed' ],
			'html_tags'           => [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'div', 'p', 'blockquote', 'a', 'img' ],
			'image_providers'     => [
				[
					'value' => Placeholder::ID,
					'label' => 'Placehold.co',
				],
				[
					'value' => LoremPicsum::ID,
					'label' => 'Lorem Picsum',
				],
			],
			'default_taxonomy'    => $default_taxonomy,
			'has_openai_key'      => $this->has_openai_key(),
			// The key is site-wide: only users who can manage the site may spend it.
			'can_use_openai'      => current_user_can( 'manage_options' ) && $this->has_openai_key(),
			// Settings has the same capability requirement, otherwise users get a link they cannot open.
			'can_manage_openai'   => current_user_can( 'manage_options' ),
			'openai_settings_url' => Plugin::admin_url( [ 'view' => Settings_View::get_slug() ] ),
		];
	}

	/**
	 * Whether the site has an OpenAI API key saved.
	 *
	 * Only this boolean reaches the browser, never the key.
	 *
	 * @since 0.11.0
	 *
	 * @return bool
	 */
	private function has_openai_key(): bool {
		$api_key = Plugin::get( [ 'openai', 'api_key' ], '' );

		return is_string( $api_key ) && '' !== trim( $api_key );
	}

	/**
	 * Format the Administration edit link for each post instance.
	 *
	 * @since 0.6.0
	 *
	 * @param int $id ID of the post.
	 *
	 * @return string
	 */
	public function format_link( $id ) {
		return '<a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . absint( $id ) . '</a>';
	}

	/**
	 * Reads the module request from the form, dropping the settings the current user may not use.
	 *
	 * The AI switch spends the site's key, so the deprecated form only offers it to users who can
	 * manage the site, matching the REST endpoint.
	 *
	 * @since 0.11.0
	 *
	 * @return array The request the Post module reads.
	 */
	protected function get_module_request(): array {
		$request = (array) get_request_var( Plugin::$slug, [] );

		if ( ! current_user_can( 'manage_options' ) ) {
			unset( $request['use_ai'] );
		}

		return $request;
	}

	/**
	 * @inheritDoc
	 * @deprecated 0.11.0 Use the REST API endpoint /fakerpress/v1/posts/generate instead.
	 */
	public function parse_request() {
		// The Abstract just checks for a nonce actually super handy.
		if ( ! parent::parse_request() ) {
			return null;
		}

		_deprecated_function( __METHOD__, '0.11.0', 'the REST API endpoint /fakerpress/v1/posts/generate' );

		// After this point we are safe to say that we have a good POST request.
		$results = make( Post::class )->parse_request( $this->get_request_qty(), $this->get_module_request() );

		if ( is_wp_error( $results ) ) {
			return Admin::add_message( $results->get_error_message(), 'error' );
		}

		$results = (array) $results;

		if ( ! empty( $results ) ) {
			return Admin::add_message(
				sprintf(
					/* translators: 1: Number of items created, 2: Item type label (singular or plural), 3: Comma-separated links to the new items. */
					__( 'Faked %1$d new %2$s: [ %3$s ]', 'fakerpress' ),
					count( $results ),
					_n( 'post', 'posts', count( $results ), 'fakerpress' ),
					implode( ', ', array_map( [ $this, 'format_link' ], $results ) )
				)
			);
		}

		return null;
	}
}
