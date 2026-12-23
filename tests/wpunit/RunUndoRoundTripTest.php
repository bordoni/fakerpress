<?php
/**
 * The round trip that decides whether undoing a run can be trusted.
 *
 * @since 0.12.2
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests;

use FakerPress\Module\Abstract_Module;
use FakerPress\Tests\Traits\Mocks_Image_Requests;
use FakerPress\Tests\Traits\REST_Test_Case;
use FakerPress\Tests\Traits\Undoes_Runs;

/**
 * Class RunUndoRoundTripTest
 *
 * Real content, a first generation of every type, a second one that uses parts of the first, then the first
 * is undone. Compares the whole database and the uploads folder, not only what the endpoints report.
 *
 * @since 0.12.2
 */
class RunUndoRoundTripTest extends \Codeception\TestCase\WPTestCase {
	use Mocks_Image_Requests;
	use REST_Test_Case;
	use Undoes_Runs;

	/**
	 * The tables with items, each with its ID column.
	 *
	 * @since 0.12.2
	 *
	 * @var array<string, string>
	 */
	private const TABLES = [
		'posts'              => 'ID',
		'postmeta'           => 'post_id',
		'comments'           => 'comment_ID',
		'commentmeta'        => 'comment_id',
		'terms'              => 'term_id',
		'termmeta'           => 'term_id',
		'term_taxonomy'      => 'term_id',
		'term_relationships' => 'object_id',
		'users'              => 'ID',
		'usermeta'           => 'user_id',
	];

	/**
	 * Set up each test.
	 *
	 * @since 0.12.2
	 */
	public function set_up(): void {
		parent::set_up();
		$this->init_rest_server();
		$this->mock_image_requests();
		$this->set_admin_user();
	}

	/**
	 * Deletes the files the test made.
	 *
	 * @since 0.12.2
	 */
	public function tear_down(): void {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * Undoing the first of two generations leaves the real content and the second generation as they were.
	 *
	 * @test
	 */
	public function it_should_undo_one_generation_and_change_nothing_else(): void {
		$this->seed_real_content();

		$real       = $this->get_rows();
		$real_files = $this->get_uploads();

		$first = $this->generate_everything();

		$this->assertSame( 2, $first['posts']['batches'], 'The posts run should take more than one batch.' );
		$this->assertSame( 2, $first['comments']['batches'], 'The comments run should take more than one batch.' );
		$this->assertRunMadeAttachmentsOnTheSide( $first['posts'] );

		// The second generation writes as a user, and files posts under a term, of the first.
		$second = $this->generate_everything( $first['users']['ids'][0], $first['terms']['ids'][0] );

		$first_items  = $this->get_stamped_ids( $first );
		$second_items = $this->get_stamped_ids( $second );
		$expected     = $this->find_what_has_to_stay( $first, $first_items, $second );
		$before       = $this->get_rows();
		$first_files  = $this->get_files_of( $first_items['post'] );

		$this->assertNotEmpty( $expected['term'] );
		$this->assertNotEmpty( $expected['user'] );

		$kept = [
			'comment' => [],
			'post'    => [],
			'term'    => [],
			'user'    => [],
		];

		// An odd batch size, so batches end in the middle of a type.
		foreach ( [ 'comments', 'posts', 'attachments', 'terms', 'users' ] as $module ) {
			$undone = $this->undo_run( $first[ $module ]['run_id'], 7 );

			foreach ( $undone['kept'] as $type => $reasons ) {
				$this->assertArrayNotHasKey( 'failed', $reasons );
				$this->assertArrayNotHasKey( 'not_confirmed', $reasons );

				$object          = in_array( $type, [ 'posts', 'attachments' ], true ) ? 'post' : rtrim( $type, 's' );
				$kept[ $object ] = array_merge( $kept[ $object ], ...array_values( $reasons ) );
			}
		}

		// Nothing of the first generation is left, except what the rest of the site needs, and every such item was reported.
		foreach ( $this->get_stamped_ids( $first ) as $object => $left ) {
			$this->assertEqualsCanonicalizing( $expected[ $object ], $left, "Left over of type {$object}." );
			$this->assertEqualsCanonicalizing( $left, $kept[ $object ], "Reported as kept of type {$object}." );
		}

		$after = $this->get_rows();

		// Every row that is not of the first generation is the same as before: the real content and the second generation.
		$this->assertSameRows( $this->without( $before, $first_items ), $this->without( $after, $first_items ) );
		$this->assertSame( $second_items, $this->get_stamped_ids( $second ) );

		// And the real content is the same as before anything was generated.
		foreach ( $real as $table => $rows ) {
			$this->assertSame( [], array_diff_key( $rows, $after[ $table ] ), "Rows missing from {$table}." );
			$this->assertSame( $rows, array_intersect_key( $after[ $table ], $rows ), "Rows changed in {$table}." );
		}

		// No meta or relationship of a deleted item stays behind.
		$gone = [];
		foreach ( $first_items as $object => $ids ) {
			$gone[ $object ] = array_diff( $ids, $expected[ $object ] );
		}
		$this->assertSameRows( $this->without( $after, $gone ), $after );

		// The files of the deleted images are gone, and no other.
		$files = $this->get_uploads();
		$this->assertSame( [], array_diff( $real_files, $files ) );
		$this->assertSame( [], array_values( array_intersect( array_diff( $first_files, $this->get_files_of( $expected['post'] ) ), $files ) ) );
		foreach ( array_merge( $second_items['post'], $expected['post'] ) as $id ) {
			$this->assertTrue( get_post_type( $id ) !== 'attachment' || file_exists( get_attached_file( $id ) ), "The file of attachment {$id} is gone." );
		}

		$this->assertCountsMatch();

		// Undoing again changes nothing.
		foreach ( $first as $run ) {
			$this->assertSame( [], $this->undo_run( $run['run_id'] )['deleted'] );
		}
		$this->assertSameRows( $after, $this->get_rows() );
	}

	/**
	 * With no second generation, undoing brings the site back to exactly what it was.
	 *
	 * @test
	 */
	public function it_should_leave_only_the_real_content_when_nothing_uses_the_runs(): void {
		$this->seed_real_content();

		$real  = $this->get_rows();
		$files = $this->get_uploads();
		$first = $this->generate_everything();

		foreach ( [ 'comments', 'posts', 'attachments', 'terms', 'users' ] as $module ) {
			$this->assertSame( [], $this->undo_run( $first[ $module ]['run_id'] )['kept'], $module );
		}

		$this->assertSameRows( $real, $this->get_rows() );
		$this->assertSame( $files, $this->get_uploads() );
		$this->assertCountsMatch();
	}

	/**
	 * Makes content by hand: an author, terms, a page with a child, a post with an image, comments with a reply.
	 *
	 * @since 0.12.2
	 */
	private function seed_real_content(): void {
		$author     = static::factory()->user->create( [ 'role' => 'author' ] );
		$category   = static::factory()->category->create( [ 'name' => 'Real category' ] );
		$child      = static::factory()->category->create( [ 'parent' => $category ] );
		$tag        = static::factory()->tag->create();
		$page       = static::factory()->post->create( [ 'post_type' => 'page' ] );
		$attachment = $this->make_real_image();

		static::factory()->post->create(
			[
				'post_type'   => 'page',
				'post_parent' => $page,
			]
		);

		$post = static::factory()->post->create(
			[
				'post_author'   => $author,
				'post_category' => [ $category, $child ],
				'post_content'  => wp_get_attachment_image( $attachment, 'full' ),
			]
		);
		wp_set_object_terms( $post, [ $tag ], 'post_tag' );
		set_post_thumbnail( $post, $attachment );
		update_post_meta( $post, 'price', '10' );

		$comment = static::factory()->comment->create( [ 'comment_post_ID' => $post ] );
		static::factory()->comment->create(
			[
				'comment_post_ID' => $post,
				'comment_parent'  => $comment,
				'user_id'         => $author,
			]
		);
	}

	/**
	 * Uploads an image the way a person would.
	 *
	 * @since 0.12.2
	 *
	 * @return int Attachment ID.
	 */
	private function make_real_image(): int {
		$upload = wp_upload_bits( 'real.gif', null, $this->mock_image_request( false, [] )['body'] );

		$this->assertFalse( $upload['error'] );

		return static::factory()->attachment->create_object(
			[
				'file'           => $upload['file'],
				'post_mime_type' => 'image/gif',
			]
		);
	}

	/**
	 * Runs all five generators, one run each.
	 *
	 * @since 0.12.2
	 *
	 * @param ?int $author Optional. The author of the posts.
	 * @param ?int $term   Optional. The tag of the posts.
	 *
	 * @return array<string, array{run_id: string, ids: int[], batches: int}> The runs keyed by generator.
	 */
	private function generate_everything( ?int $author = null, ?int $term = null ): array {
		$image = static fn( string $name, string $store ): array => [
			'type'      => 'attachment',
			'name'      => $name,
			'store'     => $store,
			'providers' => 'placeholder',
			'weight'    => 100,
		];

		$runs['users'] = $this->generate_run(
			'users',
			[
				'quantity' => 17,
				'roles'    => 'author',
				'meta'     => [ $image( 'avatar', 'id' ) ],
			]
		);
		$runs['terms'] = $this->generate_run(
			'terms',
			[
				'quantity'   => 16,
				'taxonomies' => 'post_tag',
			]
		);
		$runs['posts'] = $this->generate_run(
			'posts',
			[
				'quantity'      => 18,
				'post_types'    => 'post,page',
				'author'        => (string) ( $author ?? get_current_user_id() ),
				'use_html'      => true,
				'html_tags'     => 'p,img',
				'images_origin' => 'placeholder',
				'taxonomy'      => [
					[
						'taxonomies' => 'post_tag',
						'terms'      => (string) ( $term ?? $runs['terms']['ids'][1] ),
						'rate'       => 100,
						'qty'        => [
							'min' => 1,
							'max' => 1,
						],
					],
				],
				'meta'          => [ $image( '_thumbnail_id', 'id' ), $image( 'photo', 'url' ) ],
			]
		);

		$runs['attachments'] = $this->generate_run(
			'attachments',
			[
				'quantity' => 3,
				'provider' => 'placeholder',
			]
		);
		$runs['comments']    = $this->generate_run(
			'comments',
			[
				'quantity'   => 25,
				'post_types' => 'post,page',
			]
		);

		return $runs;
	}

	/**
	 * Works out, without the code under test, which items of the first generation the rest of the site needs.
	 *
	 * @since 0.12.2
	 *
	 * @param array $first       The first generation.
	 * @param array $first_items Its item IDs, keyed by object type.
	 * @param array $second      The second generation.
	 *
	 * @return array<string, int[]> Item IDs keyed by object type.
	 */
	private function find_what_has_to_stay( array $first, array $first_items, array $second ): array {
		$stay = [
			'comment' => [],
			'post'    => [],
			'term'    => [],
			'user'    => [],
		];

		$posts  = $first['posts']['ids'];
		$images = array_diff( $first_items['post'], $posts );

		// Posts the second comments run commented on.
		foreach ( $second['comments']['ids'] as $comment ) {
			$post = (int) get_comment( $comment )->comment_post_ID;
			if ( in_array( $post, $posts, true ) ) {
				$stay['post'][] = $post;
			}
		}
		$stay['post'] = array_unique( $stay['post'] );

		// What the posts that stay use, whichever run they are from.
		$staying = array_merge( $second['posts']['ids'], $stay['post'] );

		foreach ( $staying as $post ) {
			$stay['user'][] = (int) get_post( $post )->post_author;
			$stay['term']   = array_merge( $stay['term'], wp_get_object_terms( $post, 'post_tag', [ 'fields' => 'ids' ] ) );
		}

		foreach ( $images as $image ) {
			$url = wp_get_attachment_url( $image );

			foreach ( $staying as $post ) {
				if ( (int) get_post_thumbnail_id( $post ) === $image || get_post_meta( $post, 'photo', true ) === $url || str_contains( get_post( $post )->post_content, $url ) ) {
					$stay['post'][] = $image;
				}
			}

			foreach ( array_unique( $stay['user'] ) as $user ) {
				if ( (int) get_user_meta( $user, 'avatar', true ) === $image ) {
					$stay['post'][] = $image;
				}
			}
		}

		foreach ( $stay as $object => $ids ) {
			$stay[ $object ] = array_values( array_unique( array_intersect( $ids, $first_items[ $object ] ) ) );
		}

		return $stay;
	}

	/**
	 * Finds everything the runs stamped, attachments made along the way included.
	 *
	 * @since 0.12.2
	 *
	 * @param array $runs Runs from generate_everything().
	 *
	 * @return array<string, int[]> Item IDs keyed by object type.
	 */
	private function get_stamped_ids( array $runs ): array {
		global $wpdb;

		$run_ids = array_column( $runs, 'run_id' );
		$ids     = [];

		foreach ( [ 'comment', 'post', 'term', 'user' ] as $object ) {
			$ids[ $object ] = [];

			foreach ( $run_ids as $run_id ) {
				$ids[ $object ] = array_merge(
					$ids[ $object ],
					array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT {$object}_id FROM {$wpdb->{$object . 'meta'}} WHERE meta_key = %s AND meta_value = %s", Abstract_Module::RUN_ID_META_KEY, $run_id ) ) )
				);
			}

			sort( $ids[ $object ] );
		}

		return $ids;
	}

	/**
	 * Reads every row of the item tables, without the two cached counts, which assertCountsMatch() checks.
	 *
	 * @since 0.12.2
	 *
	 * @return array<string, array<string, array>> Rows keyed by table, then by their primary key.
	 */
	private function get_rows(): array {
		global $wpdb;

		$tables = [];

		foreach ( self::TABLES as $table => $id ) {
			$tables[ $table ] = [];

			foreach ( $wpdb->get_results( "SELECT * FROM {$wpdb->$table}", ARRAY_A ) as $row ) {
				unset( $row['comment_count'], $row['count'] );

				$key = $row['umeta_id'] ?? $row['meta_id'] ?? null;
				$key = $table === 'term_relationships' ? "{$row['object_id']}-{$row['term_taxonomy_id']}" : ( $key ?? $row[ $id ] );

				$tables[ $table ][ "row-{$key}" ] = $row;
			}

			ksort( $tables[ $table ] );
		}

		return $tables;
	}

	/**
	 * Leaves the rows of some items out.
	 *
	 * @since 0.12.2
	 *
	 * @param array $tables Rows from get_rows().
	 * @param array $items  Item IDs keyed by object type.
	 *
	 * @return array
	 */
	private function without( array $tables, array $items ): array {
		$objects = [
			'posts'              => 'post',
			'postmeta'           => 'post',
			'comments'           => 'comment',
			'commentmeta'        => 'comment',
			'terms'              => 'term',
			'termmeta'           => 'term',
			'term_taxonomy'      => 'term',
			'term_relationships' => 'post',
			'users'              => 'user',
			'usermeta'           => 'user',
		];

		foreach ( $tables as $table => $rows ) {
			$ids              = array_flip( $items[ $objects[ $table ] ] );
			$tables[ $table ] = array_filter( $rows, static fn( array $row ): bool => ! isset( $ids[ (int) $row[ self::TABLES[ $table ] ] ] ) );
		}

		return $tables;
	}

	/**
	 * Asserts that two sets of rows are the same, listing only the ones that differ.
	 *
	 * @since 0.12.2
	 *
	 * @param array $expected Rows from get_rows().
	 * @param array $actual   Rows from get_rows().
	 */
	private function assertSameRows( array $expected, array $actual ): void {
		foreach ( $expected as $table => $rows ) {
			$missing = array_udiff_assoc( $rows, $actual[ $table ], static fn( array $a, array $b ): int => $a <=> $b );
			$added   = array_udiff_assoc( $actual[ $table ], $rows, static fn( array $a, array $b ): int => $a <=> $b );

			$this->assertSame( [], $missing, "Rows missing from {$table}, or as they were." );
			$this->assertSame( [], $added, "Rows added to {$table}, or as they are now." );
		}
	}

	/**
	 * Lists the files in the uploads folder.
	 *
	 * @since 0.12.2
	 *
	 * @return string[] Paths.
	 */
	private function get_uploads(): array {
		$files = list_files( wp_get_upload_dir()['basedir'] );
		$files = array_values( array_filter( $files, 'is_file' ) );
		sort( $files );

		return $files;
	}

	/**
	 * Lists the files of the attachments among some posts.
	 *
	 * @since 0.12.2
	 *
	 * @param int[] $ids Post IDs.
	 *
	 * @return string[] Paths.
	 */
	private function get_files_of( array $ids ): array {
		return array_values( array_filter( array_map( 'get_attached_file', $ids ) ) );
	}

	/**
	 * Asserts that a posts run also made featured, meta and inline images.
	 *
	 * @since 0.12.2
	 *
	 * @param array $run The posts run.
	 */
	private function assertRunMadeAttachmentsOnTheSide( array $run ): void {
		$items  = array_column( $this->get_run_items( $run['run_id'] )->get_data()['data']['items'], 'count', 'subtype' );
		$inline = 0;

		foreach ( $run['ids'] as $id ) {
			$image = (int) get_post_thumbnail_id( $id );

			$this->assertSame( $run['run_id'], get_post_meta( $image, Abstract_Module::RUN_ID_META_KEY, true ) );
			$this->assertFileExists( get_attached_file( $image ) );
			$this->assertNotEmpty( get_post_meta( $id, 'photo', true ) );

			$inline += substr_count( get_post( $id )->post_content, '<img' );
		}

		$this->assertGreaterThan( 0, $inline );
		$this->assertSame( 18, ( $items['post'] ?? 0 ) + ( $items['page'] ?? 0 ) );
		$this->assertGreaterThan( 36, $items['attachment'], 'One featured and one meta image per post, plus the inline ones.' );
	}

	/**
	 * Asserts that the comment count of every post and the count of every term are right.
	 *
	 * @since 0.12.2
	 */
	private function assertCountsMatch(): void {
		global $wpdb;

		$this->assertSame(
			[],
			$wpdb->get_col( "SELECT ID FROM {$wpdb->posts} p WHERE comment_count <> ( SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_post_ID = p.ID AND comment_approved = '1' )" )
		);
		$this->assertSame(
			[],
			$wpdb->get_col( "SELECT term_id FROM {$wpdb->term_taxonomy} tt WHERE taxonomy = 'post_tag' AND count <> ( SELECT COUNT(*) FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE tr.term_taxonomy_id = tt.term_taxonomy_id AND p.post_status = 'publish' AND p.post_type = 'post' )" )
		);
	}
}
