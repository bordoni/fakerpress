<?php
/**
 * Admin view for the posts generator page.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Module\Post;
use FakerPress\Provider\Image\Placeholder;
use FakerPress\Provider\Image\LoremPicsum;

use function FakerPress\make;

defined( 'ABSPATH' ) || exit;

/**
 * Admin view for the posts generator page: the React mount point and its page data.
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
		// Only the post types the user can generate, so the picker never offers one the request would leave out.
		$post_types = array_intersect_key( get_post_types( [ 'public' => true ], 'objects' ), array_flip( Post::get_creatable_post_types() ) );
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
			'post_types'        => array_map(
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
			'taxonomies'        => array_map(
				static function ( $tax ) {
					return [
						'name'  => $tax->name,
						'label' => $tax->label,
					];
				},
				$taxonomies 
			),
			'comment_statuses'  => [ 'open', 'closed' ],
			'html_tags'         => [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'div', 'p', 'blockquote', 'a', 'img' ],
			'image_providers'   => [
				[
					'value' => Placeholder::ID,
					'label' => 'Placehold.co',
				],
				[
					'value' => LoremPicsum::ID,
					'label' => 'Lorem Picsum',
				],
			],
			'default_taxonomy'  => $default_taxonomy,
			// Only a boolean reaches the browser, never any provider credential.
			'has_ai_provider'   => $this->has_ai_provider(),
			// The provider is shared site-wide: only users who can manage the site may spend it.
			'can_use_ai'        => current_user_can( 'manage_options' ) && $this->has_ai_provider(),
			// The Connectors screen has the same capability requirement, otherwise users get a link they cannot open.
			'can_manage_ai'     => current_user_can( 'manage_options' ),
			'ai_connectors_url' => admin_url( 'options-connectors.php' ),
		];
	}

	/**
	 * Whether a provider for AI text generation is connected on this site.
	 *
	 * @since 0.11.0
	 *
	 * @return bool
	 */
	private function has_ai_provider(): bool {
		return make( \FakerPress\Utils\AI_Content::class )->is_available();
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
}
