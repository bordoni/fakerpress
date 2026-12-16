<?php
/**
 * Admin view for the settings page, including the delete-all-generated-data action.
 *
 * @package FakerPress
 */

namespace FakerPress\Admin\View;

use FakerPress\Admin;
use FakerPress\Admin\Erase_Count;
use FakerPress\Module\Attachment;
use FakerPress\Module\Comment;
use FakerPress\Admin\View\Factory as View_Factory;
use FakerPress\Module\Factory;
use FakerPress\Module\Post;
use FakerPress\Module\Term;
use FakerPress\Module\User;
use FakerPress\Plugin;
use function FakerPress\get_generate_capability;
use function FakerPress\get_request_var;
use function FakerPress\is_role_capability;
use function FakerPress\make;
use const FakerPress\GENERATE_CAPABILITY_OPTION;

defined( 'ABSPATH' ) || exit;

/**
 * Admin view for the settings page.
 *
 * @since 0.6.4
 *
 * @package FakerPress\Admin\View
 */
class Settings_View extends Abstract_View {
	/**
	 * Resolves the modules erase walks, so ones removed or replaced with the `fakerpress.modules` filter are respected.
	 *
	 * @since 0.11.0
	 *
	 * @var Factory
	 */
	protected Factory $modules;

	/**
	 * Builds the view.
	 *
	 * @since 0.11.0
	 *
	 * @param Factory $modules The module factory.
	 */
	public function __construct( Factory $modules ) {
		$this->modules = $modules;
	}

	/**
	 * @inheritDoc
	 */
	public static function get_slug(): string {
		return 'settings';
	}

	/**
	 * @inheritDoc
	 */
	public static function get_menu_slug(): string {
		return Plugin::$slug;
	}

	/**
	 * @inheritDoc
	 */
	public function is_top_menu(): bool {
		return true;
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return esc_attr__( 'FakerPress', 'fakerpress' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return esc_attr__( 'Settings', 'fakerpress' );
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
	public function get_capability_required(): string {
		return 'manage_options';
	}

	/**
	 * Gets the capability for the FakerPress top menu, which every FakerPress page sits under.
	 *
	 * Administrators always reach it, whatever the generate capability is. Other users need a page in the menu
	 * they can open, and get that page's capability; the Settings page itself stays for administrators.
	 *
	 * @since 0.12.0
	 *
	 * @return string
	 */
	public function get_menu_capability(): string {
		if ( current_user_can( $this->get_capability_required() ) ) {
			return $this->get_capability_required();
		}

		foreach ( make( View_Factory::class )->get_all() as $view ) {
			if ( $view !== $this && $view instanceof Abstract_View && $view->has_menu() && $view->current_user_can_access() ) {
				return $view->get_capability_required();
			}
		}

		return 'do_not_allow';
	}

	/**
	 * @inheritDoc
	 */
	public function get_menu_priority(): int {
		return 0;
	}

	/**
	 * @inheritDoc
	 *
	 * @since 0.12.0 Adds the generate capability setting and the capabilities it offers.
	 */
	protected function get_page_data(): array {
		$saved   = get_option( GENERATE_CAPABILITY_OPTION );
		$saved   = is_role_capability( $saved ) ? $saved : 'manage_options';
		$options = [
			'manage_options'    => __( 'Administrators', 'fakerpress' ),
			'edit_others_posts' => __( 'Editors and Administrators', 'fakerpress' ),
			'publish_posts'     => __( 'Authors, Editors and Administrators', 'fakerpress' ),
			'edit_posts'        => __( 'Everyone who can edit posts and has the capability of a generator', 'fakerpress' ),
		];

		// A capability saved by other means still shows as the current choice.
		$options += [ $saved => __( 'Custom capability', 'fakerpress' ) ];

		return [
			'erase_phrase'                  => 'Let it Go!',
			'generate_capability'           => $saved,
			'generate_capability_effective' => get_generate_capability(),
			'generate_capabilities'         => array_map(
				static function ( $capability, $roles ) {
					return [
						'value' => $capability,
						'label' => $roles,
					];
				},
				array_keys( $options ),
				$options
			),
		];
	}

	/**
	 * Saves the capability required to generate.
	 *
	 * Only administrators change it, and only to a capability one of the site's roles has: anything else
	 * would lock every user out of the generators.
	 *
	 * @since 0.12.0
	 *
	 * @param mixed $capability The posted capability.
	 *
	 * @return object The admin message that was added.
	 */
	protected function save_generate_capability( mixed $capability ): object {
		if ( ! current_user_can( $this->get_capability_required() ) ) {
			return Admin::add_message( __( 'You do not have the permissions to change this setting.', 'fakerpress' ), 'error' );
		}

		if ( ! is_role_capability( $capability ) ) {
			return Admin::add_message( __( 'That is not a capability any role on this site has, so the setting was not changed.', 'fakerpress' ), 'error' );
		}

		update_option( GENERATE_CAPABILITY_OPTION, $capability );

		return Admin::add_message( __( 'Settings saved.', 'fakerpress' ), 'success' );
	}

	/**
	 * @inheritDoc
	 */
	public function parse_request() {
		// The Abstract just checks for a nonce actually super handy.
		if ( ! parent::parse_request() ) {
			return null;
		}

		if ( is_string( get_request_var( [ 'fakerpress', 'actions', 'save' ] ) ) ) {
			return $this->save_generate_capability( get_request_var( [ 'fakerpress', 'generate_capability' ] ) );
		}

		// After this point we are safe to say that we have a good POST request.
		$erase_intention = is_string( get_request_var( [ 'fakerpress', 'actions', 'delete' ] ) );
		$erase_check     = in_array(
			strtolower( get_request_var( [ 'fakerpress', 'erase_phrase' ] ) ),
			[
				'let it go',
				'let it go!',
			] 
		);

		if ( ! $erase_intention ) {
			return false;
		}

		if ( ! $erase_check ) {
			return Admin::add_message( __( 'The verification to erase the data has failed, you have to let it go...', 'fakerpress' ), 'error' );
		}

		if ( ! current_user_can( $this->get_capability_required() ) ) {
			return Admin::add_message( __( 'You do not have the permissions to let it go!', 'fakerpress' ), 'error' );
		}

		$counts = $this->erase();
		$labels = [
			/* translators: %s: Number of comments. */
			Comment::get_slug()    => _n_noop( '%s comment', '%s comments', 'fakerpress' ),
			/* translators: %s: Number of posts. */
			Post::get_slug()       => _n_noop( '%s post', '%s posts', 'fakerpress' ),
			/* translators: %s: Number of attachments. */
			Attachment::get_slug() => _n_noop( '%s attachment', '%s attachments', 'fakerpress' ),
			/* translators: %s: Number of terms. */
			Term::get_slug()       => _n_noop( '%s term', '%s terms', 'fakerpress' ),
			/* translators: %s: Number of users. */
			User::get_slug()       => _n_noop( '%s user', '%s users', 'fakerpress' ),
		];

		$deleted     = [];
		$kept        = [];
		$failed      = [];
		$unconfirmed = [];

		foreach ( $counts as $slug => $count ) {
			$label     = $labels[ $slug ];
			$deleted[] = sprintf( translate_nooped_plural( $label, $count->deleted, 'fakerpress' ), number_format_i18n( $count->deleted ) );

			if ( $count->kept > 0 ) {
				$kept[] = sprintf( translate_nooped_plural( $label, $count->kept, 'fakerpress' ), number_format_i18n( $count->kept ) );
			}

			if ( $count->failed > 0 ) {
				$failed[] = sprintf( translate_nooped_plural( $label, $count->failed, 'fakerpress' ), number_format_i18n( $count->failed ) );
			}

			if ( $count->unconfirmed > 0 ) {
				$unconfirmed[] = sprintf( translate_nooped_plural( $label, $count->unconfirmed, 'fakerpress' ), number_format_i18n( $count->unconfirmed ) );
			}
		}

		if ( $kept ) {
			/* translators: %l: List of item counts, like "2 posts and 1 attachment". */
			Admin::add_message( wp_sprintf( __( 'Kept %l because of comments not marked as generated by FakerPress. Permanently delete those comments and erase again, or delete the items yourself.', 'fakerpress' ), $kept ), 'warning' );
		}

		if ( $unconfirmed ) {
			/* translators: %l: List of item counts, like "2 posts and 1 attachment". */
			Admin::add_message( wp_sprintf( __( 'Kept %l that FakerPress may not have generated. Versions before 0.9.0 could mark your own content as generated by mistake. Delete the ones you do not need yourself.', 'fakerpress' ), $unconfirmed ), 'warning' );
		}

		if ( $failed ) {
			/* translators: %l: List of item counts, like "2 posts and 1 attachment". */
			Admin::add_message( wp_sprintf( __( 'Could not erase %l.', 'fakerpress' ), $failed ), 'error' );
		}

		/* translators: %l: List of item counts, like "5 posts, 3 attachments and 0 users". */
		return Admin::add_message( wp_sprintf( __( 'Erased %l.', 'fakerpress' ), $deleted ), 'success' );
	}

	/**
	 * Permanently deletes everything FakerPress can confirm it generated, and counts the results per module.
	 *
	 * Comments go first so the ones on generated posts are counted as comments, not lost with their post.
	 * Items FakerPress did not generate are never touched. Callers check the nonce and the capability first.
	 *
	 * @since 0.11.0
	 * @since 0.12.0 Users, comments and terms FakerPress cannot confirm it generated count as unconfirmed.
	 *
	 * @return array<string,Erase_Count> Counts keyed by module slug; modules that are not registered are left out.
	 */
	public function erase(): array {
		$slugs  = [ Comment::get_slug(), Post::get_slug(), Attachment::get_slug(), Term::get_slug(), User::get_slug() ];
		$counts = [];

		foreach ( $slugs as $slug ) {
			$module = $this->modules->get( $slug );

			if ( ! $module ) {
				continue;
			}

			$count   = [
				'deleted'     => 0,
				'kept'        => 0,
				'failed'      => 0,
				'unconfirmed' => 0,
			];
			$is_post = in_array( $slug, [ Post::get_slug(), Attachment::get_slug() ], true );
			$results = (array) $module::delete( $module::fetch() );

			// Term results are grouped by taxonomy, so walk the leaves.
			array_walk_recursive(
				$results,
				function ( $result, $id ) use ( &$count, $is_post, $slug ) {
					if ( $result && ! is_wp_error( $result ) ) {
						++$count['deleted'];
						return;
					}

					if ( $this->is_unconfirmed( $slug, (int) $id ) ) {
						++$count['unconfirmed'];
						return;
					}

					++$count[ $is_post && Comment::has_unflagged( (int) $id ) ? 'kept' : 'failed' ];
				}
			);

			$counts[ $slug ] = new Erase_Count( $count['deleted'], $count['kept'], $count['failed'], $count['unconfirmed'] );
		}

		return $counts;
	}

	/**
	 * Whether an item erase kept still exists and is one FakerPress cannot confirm it generated.
	 *
	 * The account running the erase is never erased, so it counts as one too.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug Slug of the module the item belongs to.
	 * @param int    $id   Item ID.
	 *
	 * @return bool
	 */
	protected function is_unconfirmed( string $slug, int $id ): bool {
		if ( $slug === User::get_slug() ) {
			$user = get_userdata( $id );

			return $user && ( $id === get_current_user_id() || ! User::is_generated( $user ) );
		}

		if ( $slug === Comment::get_slug() ) {
			$comment = get_comment( $id );

			return $comment && ! Comment::is_generated( $comment );
		}

		if ( $slug === Term::get_slug() ) {
			$term = get_term( $id );

			return $term instanceof \WP_Term && ! Term::is_generated( $term, Term::get_legacy_list() );
		}

		// A module FakerPress does not know has no proof to check.
		if ( ! in_array( $slug, [ Post::get_slug(), Attachment::get_slug() ], true ) ) {
			return false;
		}

		$post = get_post( $id );

		return $post && ! Post::is_generated( $post );
	}
}
