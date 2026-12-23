<?php
/**
 * Tests for what undoing a run deletes and keeps, one case at a time.
 *
 * @since 0.12.2
 *
 * @package FakerPress\Tests
 */

namespace FakerPress\Tests;

use FakerPress\Exceptions\Run_Undo_Stopped;
use FakerPress\Kept_Reason;
use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Attachment;
use FakerPress\Run_Index;
use FakerPress\Run_Items;
use FakerPress\Run_Item_Type;
use FakerPress\Run_Undo;
use FakerPress\UUID;

use function FakerPress\make;

/**
 * Class RunUndoTest
 *
 * @since 0.12.2
 */
class RunUndoTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * The run every test undoes. No index lists it.
	 *
	 * @since 0.12.2
	 *
	 * @var string
	 */
	private string $run_id;

	/**
	 * Set up each test.
	 *
	 * @since 0.12.2
	 */
	public function set_up(): void {
		parent::set_up();
		$this->run_id = UUID::v7();
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	/**
	 * Deletes the files the test made.
	 *
	 * @since 0.12.2
	 */
	public function tear_down(): void {
		$this->remove_added_uploads();
		unregister_taxonomy( 'fp_user_group' );
		parent::tear_down();
	}

	/**
	 * Marks an item as made by a run, the way the modules do.
	 *
	 * @since 0.12.2
	 *
	 * @param string  $type   Meta type: post, comment, term or user.
	 * @param int     $id     Item ID.
	 * @param ?string $run_id Optional. The run. Defaults to the one under test.
	 *
	 * @return int The item ID.
	 */
	private function stamp( string $type, int $id, ?string $run_id = null ): int {
		add_metadata( $type, $id, 'fakerpress_flag', 1 );
		add_metadata( $type, $id, Abstract_Module::META_KEY_MODULE, "{$type}s" );
		add_metadata( $type, $id, Abstract_Module::RUN_ID_META_KEY, $run_id ?? $this->run_id );

		return $id;
	}

	/**
	 * Makes a generated image with a file.
	 *
	 * @since 0.12.2
	 *
	 * @param string $name File name.
	 *
	 * @return int Attachment ID.
	 */
	private function make_image( string $name ): int {
		$upload = wp_upload_bits( $name, null, 'image' );
		$id     = static::factory()->attachment->create_object(
			[
				'file'           => $upload['file'],
				'guid'           => $upload['url'],
				'post_mime_type' => 'image/gif',
			]
		);

		add_post_meta( $id, 'fakerpress_flag', 1 );
		add_post_meta( $id, Attachment::$meta_key_original_url, 'https://placehold.co/1x1.png' );
		add_post_meta( $id, Abstract_Module::RUN_ID_META_KEY, $this->run_id );

		return $id;
	}

	/**
	 * Undoes the run in one batch.
	 *
	 * @since 0.12.2
	 *
	 * @return array{0: array, 1: array} What was deleted and what was kept.
	 */
	private function undo(): array {
		$batch = make( Run_Undo::class )->undo_batch( $this->run_id, 100 );

		$this->assertNull( $batch->next_type );

		return [ $batch->deleted, $batch->kept ];
	}

	/**
	 * Only items with the flag and the ID of the run are found.
	 *
	 * @test
	 */
	public function it_should_only_delete_flagged_items_of_the_run(): void {
		$post      = $this->stamp( 'post', static::factory()->post->create() );
		$trashed   = $this->stamp( 'post', static::factory()->post->create( [ 'post_status' => 'trash' ] ) );
		$other_run = $this->stamp( 'post', static::factory()->post->create(), UUID::v7() );
		$unflagged = static::factory()->post->create();
		add_post_meta( $unflagged, Abstract_Module::RUN_ID_META_KEY, $this->run_id );

		$this->assertSame( [ [ 'posts' => 2 ], [] ], $this->undo() );
		$this->assertNull( get_post( $post ) );
		$this->assertNull( get_post( $trashed ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $other_run ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $unflagged ) );
	}

	/**
	 * A post stays with a comment a person wrote, and with one another run generated.
	 *
	 * @test
	 */
	public function it_should_keep_posts_with_comments_from_outside_the_run(): void {
		$real      = $this->stamp( 'post', static::factory()->post->create() );
		$other_run = $this->stamp( 'post', static::factory()->post->create() );
		$own       = $this->stamp( 'post', static::factory()->post->create() );

		$comments = [
			static::factory()->comment->create( [ 'comment_post_ID' => $real ] ),
			$this->stamp( 'comment', static::factory()->comment->create( [ 'comment_post_ID' => $other_run ] ), UUID::v7() ),
		];
		$this->stamp( 'comment', static::factory()->comment->create( [ 'comment_post_ID' => $own ] ) );

		$this->assertSame(
			[
				[
					'comments' => 1,
					'posts'    => 1,
				],
				[ 'posts' => [ Kept_Reason::HAS_COMMENTS->value => [ $other_run, $real ] ] ],
			],
			$this->undo()
		);

		foreach ( $comments as $comment ) {
			$this->assertInstanceOf( \WP_Comment::class, get_comment( $comment ) );
		}
	}

	/**
	 * WordPress moves the children of what it deletes, so a parent of something that stays is kept.
	 *
	 * @test
	 */
	public function it_should_keep_what_something_that_stays_is_nested_under(): void {
		$page    = $this->stamp( 'post', static::factory()->post->create( [ 'post_type' => 'page' ] ) );
		$child   = static::factory()->post->create( [ 'post_type' => 'page', 'post_parent' => $page ] );
		$comment = $this->stamp( 'comment', static::factory()->comment->create() );
		$reply   = static::factory()->comment->create( [ 'comment_parent' => $comment ] );
		$term    = $this->stamp( 'term', static::factory()->category->create() );
		$nested  = static::factory()->category->create( [ 'parent' => $term ] );
		$children = Kept_Reason::HAS_CHILDREN->value;

		$this->assertSame(
			[
				[],
				[
					'comments' => [ $children => [ $comment ] ],
					'posts'    => [ $children => [ $page ] ],
					'terms'    => [ $children => [ $term ] ],
				],
			],
			$this->undo()
		);
		$this->assertSame( $page, get_post( $child )->post_parent );
		$this->assertSame( $comment, (int) get_comment( $reply )->comment_parent );
		$this->assertSame( $term, get_term( $nested )->parent );
	}

	/**
	 * Nesting inside the run is no reason to keep anything, unless the child itself stays.
	 *
	 * @test
	 */
	public function it_should_delete_nested_items_of_the_run_together(): void {
		$parent = $this->stamp( 'term', static::factory()->category->create() );
		$child  = $this->stamp( 'term', static::factory()->category->create( [ 'parent' => $parent ] ) );
		$above  = $this->stamp( 'term', static::factory()->category->create() );
		$used   = $this->stamp( 'term', static::factory()->category->create( [ 'parent' => $above ] ) );
		static::factory()->post->create( [ 'post_category' => [ $used ] ] );

		$this->assertSame(
			[
				[ 'terms' => 2 ],
				[
					'terms' => [
						Kept_Reason::IN_USE->value       => [ $used ],
						Kept_Reason::HAS_CHILDREN->value => [ $above ],
					],
				],
			],
			$this->undo()
		);
		$this->assertNull( get_term( $parent ) );
		$this->assertNull( get_term( $child ) );
		$this->assertSame( $above, get_term( $used )->parent );
	}

	/**
	 * A child older than its parent has its turn first, so a parent is never deleted from above something that stays.
	 *
	 * @test
	 */
	public function it_should_keep_a_parent_newer_than_a_child_that_stays(): void {
		$child  = $this->stamp( 'term', static::factory()->category->create() );
		$parent = $this->stamp( 'term', static::factory()->category->create() );
		wp_update_term( $child, 'category', [ 'parent' => $parent ] );
		static::factory()->post->create( [ 'post_category' => [ $child ] ] );

		$page   = $this->stamp( 'post', static::factory()->post->create( [ 'post_type' => 'page' ] ) );
		$above  = $this->stamp( 'post', static::factory()->post->create( [ 'post_type' => 'page' ] ) );
		wp_update_post(
			[
				'ID'          => $page,
				'post_parent' => $above,
			]
		);
		static::factory()->comment->create( [ 'comment_post_ID' => $page ] );

		// One item per batch, so the parent and the child are not in the same one.
		$undo  = make( Run_Undo::class );
		$batch = $undo->undo_batch( $this->run_id, 1 );
		while ( $batch->next_type ) {
			$this->assertSame( [], $batch->deleted );
			$batch = $undo->undo_batch( $this->run_id, 1, $batch->next_type, $batch->next_before );
		}

		$this->assertSame( $parent, get_term( $child )->parent );
		$this->assertSame( $above, get_post( $page )->post_parent );
	}

	/**
	 * A parent made after its child, which moving terms by hand does, still goes in one pass.
	 *
	 * @test
	 */
	public function it_should_delete_a_parent_newer_than_its_child(): void {
		$child  = $this->stamp( 'term', static::factory()->category->create() );
		$parent = $this->stamp( 'term', static::factory()->category->create() );
		wp_update_term( $child, 'category', [ 'parent' => $parent ] );

		$this->assertSame( [ [ 'terms' => 2 ], [] ], $this->undo() );
	}

	/**
	 * An image stays when a post outside the run features it or has any size of it in the content.
	 *
	 * @test
	 */
	public function it_should_keep_images_other_content_uses(): void {
		$older_but_edited = static::factory()->post->create( [ 'post_date' => '2020-01-01 00:00:00' ] );

		$featured = $this->make_image( 'featured.gif' );
		$inline   = $this->make_image( 'inline.gif' );
		$edited   = $this->make_image( 'edited.gif' );
		$unused   = $this->make_image( 'unused.gif' );
		$file     = get_attached_file( $unused );

		$inline_url = wp_get_attachment_url( $inline );
		// What WordPress records for an image it scaled down.
		update_attached_file( $inline, str_replace( 'inline.gif', 'inline-scaled.gif', get_attached_file( $inline ) ) );
		$cdn_url  = 'https://cdn.example.org' . wp_parse_url( str_replace( 'inline.gif', 'inline-300x200.webp', $inline_url ), PHP_URL_PATH );
		$post     = static::factory()->post->create( [ 'post_content' => '<img src="' . $cdn_url . '" />' ] );

		add_post_meta( $post, '_thumbnail_id', $featured );
		wp_update_post(
			[
				'ID'           => $older_but_edited,
				'post_content' => '<img src="' . wp_get_attachment_url( $edited ) . '" />',
			]
		);

		[ $deleted, $kept ] = $this->undo();

		$this->assertSame( [ 'attachments' => 1 ], $deleted );
		$this->assertSame( [ 'attachments' => [ Kept_Reason::IN_USE->value => [ $edited, $inline, $featured ] ] ], $kept );
		$this->assertSame( (string) $featured, get_post_meta( $post, '_thumbnail_id', true ) );
		$this->assertNull( get_post( $unused ) );
		$this->assertFileDoesNotExist( $file );
	}

	/**
	 * An image is found wherever the site keeps one: by its ID where that is an image, and by its file name anywhere.
	 *
	 * @test
	 */
	public function it_should_find_images_in_meta_galleries_and_options(): void {
		$post  = static::factory()->post->create();
		$used  = [];
		$image = function ( string $name ) use ( &$used ): int {
			$used[] = $this->make_image( "{$name}.gif" );

			return end( $used );
		};

		// Images far above any other number, so only real references match.
		static::factory()->post->create( [ 'import_id' => 70000 ] );

		update_post_meta( $post, 'hero_image', $image( 'custom-field' ) );
		update_post_meta( $post, '_product_image_gallery', '1,' . $image( 'product' ) . ',2' );
		update_post_meta( $post, 'gallery', [ [ 'id' => (string) $image( 'serialized' ) ] ] );
		update_post_meta( $post, '_builder', wp_slash( wp_json_encode( [ 'url' => str_replace( 'builder.gif', 'builder-300x200.gif', wp_get_attachment_url( $image( 'builder' ) ) ) ] ) ) );
		update_post_meta( $post, '_page_data', wp_slash( wp_json_encode( [ [ 'settings' => [ 'hero_image' => $image( 'nested-json' ) ] ] ] ) ) );
		update_option( 'acme_logo_id', $image( 'plain-option' ) );
		static::factory()->post->create( [ 'post_content' => '<!-- wp:acf/slider {"data":{"gallery":["3","' . $image( 'quoted-list' ) . '"]}} /-->' ] );
		static::factory()->post->create( [ 'post_content' => '<!-- wp:group --><!-- wp:acme/hero {"image":{"id":' . $image( 'nested-block' ) . '}} /--><!-- /wp:group -->' ] );
		// A word this long made a pattern that goes back over it give up.
		static::factory()->post->create( [ 'post_content' => str_repeat( 'image', 40000 ) . ' [gallery ids="' . $image( 'long-word' ) . '"]' ] );
		$album = static::factory()->post->create();
		wp_update_post(
			[
				'ID'          => $image( 'uploaded-elsewhere' ),
				'post_parent' => $album,
			]
		);
		static::factory()->post->create( [ 'post_content' => "[gallery columns=\"2\" ID=\" {$album} \"]" ] );
		$widget_album = static::factory()->post->create();
		wp_update_post(
			[
				'ID'          => $image( 'uploaded-for-widget' ),
				'post_parent' => $widget_album,
			]
		);
		update_option( 'widget_text', [ 2 => [ 'text' => wp_get_attachment_url( $image( 'text-widget' ) ) . "[gallery id='{$widget_album}']" ] ] );
		update_option( 'options_footer_text', '[gallery ids="' . $image( 'options-page' ) . '"]' );
		static::factory()->post->create( [ 'post_content' => '<!-- wp:acme/avatar {"id":' . $image( 'image-block' ) . '} /-->' ] );
		static::factory()->post->create( [ 'post_content' => '[card count="1" 2x_image="' . $image( 'digit-name' ) . '"] {"hero_image":"100","16x9_thumbnail":"' . $image( 'digit-json' ) . '"}' ] );
		$no_file = $image( 'no-file' );
		delete_post_meta( $no_file, '_wp_attached_file' );
		$served = [
			$no_file                 => 'https://cdn.example.org/f/no-file',
			$image( 'opaque' )       => 'https://cdn.example.org/f/8d1c',
			$image( 'opaque-json' )  => 'https://cdn.example.org/f/9e2d',
			$image( 'other-folder' ) => 'https://cdn.example.org/media/other-folder.gif',
		];
		add_filter( 'wp_get_attachment_url', static fn( $url, $id ) => $served[ $id ] ?? $url, 10, 2 );
		update_post_meta( $post, 'anything', 'https://cdn.example.org/f/8d1c?w=300' );
		update_post_meta( $post, 'anything_json', wp_slash( '{"src":"https:\/\/cdn.example.org\/f\/9e2d"}' ) );
		update_post_meta( $post, 'anything_more', 'https://cdn.example.org/f/no-file' );
		update_post_meta( $post, 'anything_else', 'https://cdn.example.org/media/other-folder-300x200.gif' );
		static::factory()->post->create( [ 'post_content' => '<div data-gallery="3 ' . $image( 'spaced-list' ) . '"></div>' ] );
		update_post_meta( $post, 'custom_markup', '<div data-gallery="3 ' . $image( 'spaced-meta' ) . '"></div>' );
		static::factory()->post->create( [ 'post_content' => '<!-- wp:acme/gallery {"items":[{"id":' . $image( 'item-id' ) . '},' . $image( 'item' ) . ']} /-->' ] );
		static::factory()->post->create( [ 'post_content' => '<!-- wp:acf/gallery {"data":{"items_0_file":' . $image( 'item-field' ) . '}} /-->' ] );
		static::factory()->post->create( [ 'post_content' => '[single_image id="' . $image( 'image-shortcode' ) . '" title="Photos [2024"]' ] );
		static::factory()->post->create( [ 'post_content' => "[card image='{\"id\":" . $image( 'json-attribute' ) . ",\"size\":\"full\"}']" ] );
		static::factory()->post->create( [ 'post_content' => '[Gallery id="' . $image( 'other-gallery' ) . '"]' ] );
		static::factory()->post->create( [ 'post_content' => '[draft: see [single_image id="' . $image( 'after-bracket' ) . '"]' ] );
		foreach ( [ 'closed' => '[gallery/]', 'bracket' => '[gallery title="Photos [2024"]', 'nbsp' => "[gallery\u{a0}columns=\"2\"]" ] as $name => $gallery ) {
			wp_update_post(
				[
					'ID'          => $image( "uploaded-{$name}" ),
					'post_parent' => static::factory()->post->create( [ 'post_content' => $gallery ] ),
				]
			);
		}
		update_option( 'acme_settings', [ 'header' => [ 'logo' => $image( 'nested-option' ) ] ] );
		$object_album = static::factory()->post->create();
		wp_update_post(
			[
				'ID'          => $image( 'uploaded-for-object' ),
				'post_parent' => $object_album,
			]
		);
		static::factory()->post->create( [ 'post_content' => '[gallery ids=",' . $image( 'comma-first' ) . ',x,' . $image( 'after-word' ) . "\"][playlist ids=\"3,\u{a0}" . $image( 'after-nbsp' ) . '"]' ] );
		static::factory()->post->create( [ 'post_content' => "[gallery ids=\"3\" cover_image='{\"id\":" . $image( 'gallery-cover' ) . "}']" ] );
		// A protected property, which JSON leaves out, next to a gallery that names only a post.
		$GLOBALS['wpdb']->insert(
			$GLOBALS['wpdb']->postmeta,
			[
				'post_id'    => $post,
				'meta_key'   => 'object',
				'meta_value' => "O:9:\"Acme_Hero\":2:{s:11:\"\0*\0image_id\";i:" . $image( 'protected-property' ) . ';s:4:"text";s:' . strlen( "[gallery id='{$object_album}']" ) . ":\"[gallery id='{$object_album}']\";}",
			]
		);
		$hidden_album = static::factory()->post->create();
		wp_update_post(
			[
				'ID'          => $image( 'uploaded-for-hidden' ),
				'post_parent' => $hidden_album,
			]
		);
		// JSON inside the property, so its quotes are escaped.
		$hidden = wp_json_encode( [ 'text' => "[gallery id=\"{$hidden_album}\"]" ] );
		$GLOBALS['wpdb']->insert(
			$GLOBALS['wpdb']->postmeta,
			[
				'post_id'    => $post,
				'meta_key'   => 'hidden',
				'meta_value' => "O:9:\"Acme_Hero\":1:{s:7:\"\0*\0text\";s:" . strlen( $hidden ) . ":\"{$hidden}\";}",
			]
		);
		// Saved as a decimal, and what only a class says is an image.
		update_option( 'acme_decimal', [ 'hero_image' => (float) $image( 'decimal' ) ] );
		$payload = sprintf( '{"image_id":%d}', $image( 'custom-format' ) );
		foreach (
			[
				sprintf( "a:1:{i:0;O:9:\"AcmeImage\":1:{s:13:\"\0AcmeImage\0id\";i:%d;}}", $image( 'class-name' ) ),
				sprintf( 'a:1:{s:4:"hero";C:4:"Acme":%d:{%s}}', strlen( $payload ), $payload ),
				'a:1:{i:0;i:1;} <a data-image="' . $image( 'after-array' ) . '" title="x";}',
				'O:4:"Acme":0:{} [gallery ids="' . $image( 'after-object' ) . '"];',
				sprintf( 'O:4:"Acme":2:{s:27:"__PHP_Incomplete_Class_Name";O:4:"Acme":0:{}s:5:"image";i:%d;}', $image( 'named-by-object' ) ),
				sprintf( 'O:4:"Acme":2:{s:27:"__PHP_Incomplete_Class_Name";a:0:{}s:5:"image";i:%d;}', $image( 'named-by-array' ) ),
				sprintf( 'a:2:{s:4:"hero";i:%d;', $image( 'cut-off' ) ) . 's:1:"x";}',
				's:3:"foo"; <a data-image="' . $image( 'after-text' ) . '" title="x";',
			] as $value
		) {
			$GLOBALS['wpdb']->insert(
				$GLOBALS['wpdb']->postmeta,
				[
					'post_id'    => $post,
					'meta_key'   => 'settings',
					'meta_value' => $value,
				]
			);
		}
		// Values inside each other, as plugins store them.
		$nested_album = static::factory()->post->create();
		wp_update_post(
			[
				'ID'          => $image( 'nested-value' ),
				'post_parent' => $nested_album,
			]
		);
		$nested = wp_json_encode( [ 'text' => "[gallery id=\"{$nested_album}\"]" ] );
		for ( $i = 0; $i < 12; $i++ ) {
			$nested = serialize( [ $nested ] );
		}
		$GLOBALS['wpdb']->insert(
			$GLOBALS['wpdb']->postmeta,
			[
				'post_id'    => $post,
				'meta_key'   => 'deep',
				'meta_value' => $nested,
			]
		);
		static::factory()->post->create( [ 'post_content' => str_repeat( 's:999999:"', 20000 ) . '[gallery] ' . $image( 'broken-value' ) . '";' ] );
		$endless_album = static::factory()->post->create();
		wp_update_post(
			[
				'ID'          => $image( 'uploaded-for-endless' ),
				'post_parent' => $endless_album,
			]
		);
		$endless_text = "[gallery id='{$endless_album}']";
		$GLOBALS['wpdb']->insert(
			$GLOBALS['wpdb']->postmeta,
			[
				'post_id'    => $post,
				'meta_key'   => 'endless_album',
				'meta_value' => 'a:2:{s:4:"text";s:' . strlen( $endless_text ) . ":\"{$endless_text}\";s:6:\"itself\";R:1;}",
			]
		);
		// An array inside itself, which WordPress cannot save but a plugin can.
		$GLOBALS['wpdb']->insert(
			$GLOBALS['wpdb']->postmeta,
			[
				'post_id'    => $post,
				'meta_key'   => 'endless',
				'meta_value' => 'a:2:{s:7:"gallery";a:1:{i:0;i:' . $image( 'endless' ) . ';}s:6:"itself";R:1;}',
			]
		);
		wp_update_post(
			[
				'ID'          => $image( 'uploaded-to' ),
				'post_parent' => static::factory()->post->create( [ 'post_content' => '[gallery]' ] ),
			]
		);
		update_term_meta( static::factory()->category->create(), 'thumbnail_id', $image( 'term' ) );
		update_user_meta( get_current_user_id(), 'avatar', $image( 'user' ) );
		update_option( 'widget_media_gallery', [ 2 => [ 'ids' => [ $image( 'widget' ) ] ] ] );
		static::factory()->post->create( [ 'post_content' => '[gallery ids="1,' . $image( 'shortcode' ) . '"]' ] );
		static::factory()->post->create( [ 'post_content' => '<!-- wp:gallery {"ids":[' . $image( 'block' ) . ',2]} /-->' ] );
		static::factory()->post->create( [ 'post_content' => "[gallery\n ids = '3, " . $image( 'spaced-shortcode' ) . "']" ] );
		static::factory()->post->create( [ 'post_content' => '<!-- wp:acme/hero {"data":{"hero_image":' . $image( 'block-field' ) . '}} /-->' ] );
		static::factory()->post->create( [ 'post_excerpt' => wp_get_attachment_url( $image( 'excerpt' ) ) ] );
		static::factory()->comment->create( [ 'comment_content' => wp_get_attachment_url( $image( 'comment' ) ) ] );
		static::factory()->category->create( [ 'description' => wp_get_attachment_url( $image( 'description' ) ) ] );
		update_option( 'widget_media_image', [ 2 => [ 'attachment_id' => $image( 'image-widget' ) ] ] );
		update_option( 'widget_block', [ 2 => [ 'content' => '[gallery ids="' . $image( 'block-widget' ) . '"]' ] ] );
		set_theme_mod( 'header_image_data', (object) [ 'attachment_id' => $image( 'header' ) ] );

		static::factory()->post->create( [ 'post_content' => str_repeat( '<p>Lorem 7 ipsum. </p>', 20000 ) . '[gallery ids="' . $image( 'long-content' ) . '"]' ] );

		// A gallery that names its images shows no others.
		$named = static::factory()->post->create( [ 'post_content' => '[gallery ids="3"]' ] );

		$unused = $this->make_image( 'unused.gif' );
		static::factory()->post->create( [ 'post_content' => "[gallery id=\"{$named}\" exclude=\"{$unused}\"/]" ] );
		// The ID of a user or a term, a time, an image left out, and how dark a cover is.
		static::factory()->post->create( [ 'post_content' => "[acme_gallery ids=\"3\" interval=\"{$unused}\" speed=\"{$unused}\" delay=\"{$unused}\" duration=\"{$unused}\" exclude=\"{$unused}\"]<!-- wp:acme/gallery {\"termId\":{$unused}} /-->" ] );
		// Open shortcodes that never end, which takes minutes when each is searched to the end.
		update_post_meta( $post, 'endless_text', '{' . str_repeat( "[gallery {$unused}", 60000 ) );
		static::factory()->post->create( [ 'post_content' => '<!-- wp:avatar {"userId":' . $unused . '} /--><!-- wp:cover {"dimRatio":' . $unused . '} --><!-- /wp:cover -->' ] );
		wp_update_post(
			[
				'ID'          => $unused,
				'post_parent' => $named,
			]
		);
		// Numbers that are not images, though they are the same.
		update_post_meta( $post, '_price', $unused );
		update_post_meta( $post, 'logo_width', $unused );
		update_post_meta( $post, 'hero_image_ratio', $unused );
		set_theme_mod( 'nav_menu_locations', [ 'primary' => $unused ] );
		// What a plugin records on the image about itself.
		update_post_meta( $unused, '_optimized_url', wp_get_attachment_url( $unused ) );
		update_post_meta( $post, 'hero_image_caption', "{$unused} things" );
		static::factory()->post->create( [ 'post_content' => "It costs {$unused}, [gallery ids=\"1{$unused}\"]" ] );

		[ $deleted, $kept ] = $this->undo();

		$this->assertEqualsCanonicalizing( $used, $kept['attachments'][ Kept_Reason::IN_USE->value ] );
		$this->assertSame( [ 'attachments' => 1 ], $deleted );
		$this->assertNull( get_post( $unused ) );
	}

	/**
	 * An image another image of the run holds in its meta stays when that one does, and goes when that one goes.
	 *
	 * @test
	 */
	public function it_should_keep_images_that_images_it_keeps_hold(): void {
		$inner  = $this->make_image( 'inner.gif' );
		$holder = $this->make_image( 'holder.gif' );
		$middle = $this->make_image( 'middle.gif' );
		update_post_meta( $middle, 'anything', $inner );
		update_post_meta( $holder, 'anything', wp_get_attachment_url( $middle ) );
		update_post_meta( $inner, 'anything', $holder );
		static::factory()->comment->create( [ 'comment_post_ID' => $holder ] );

		$gone      = $this->make_image( 'gone.gif' );
		$gone_with = $this->make_image( 'gone-with.gif' );
		update_post_meta( $gone_with, 'anything', $gone );

		// One item per batch, so none of them is in the same one.
		$undo    = make( Run_Undo::class );
		$batch   = $undo->undo_batch( $this->run_id, 1 );
		$deleted = 0;
		while ( $batch->next_type ) {
			$deleted += $batch->deleted['attachments'] ?? 0;
			$batch    = $undo->undo_batch( $this->run_id, 1, $batch->next_type, $batch->next_before );
		}

		$this->assertSame( 2, $deleted );
		foreach ( [ $inner, $holder, $middle ] as $id ) {
			$this->assertInstanceOf( \WP_Post::class, get_post( $id ) );
		}
	}

	/**
	 * Values nested to take forever stop nothing: what they could use stays, and everything else goes.
	 *
	 * @test
	 * @dataProvider endless_values
	 *
	 * @param callable $nest  Puts a value inside another one.
	 * @param int      $times How often.
	 */
	public function it_should_keep_what_a_value_that_takes_too_long_could_use( callable $nest, int $times ): void {
		// IDs above the lengths that are in the values.
		static::factory()->post->create( [ 'import_id' => 900000 ] );
		$post  = $this->stamp( 'post', static::factory()->post->create() );
		$other = $this->stamp( 'term', static::factory()->category->create() );
		$image = $this->make_image( 'could-be-used.gif' );
		$value = "[gallery ids=\"{$image}\"] \"{$post}\"";

		for ( $i = 0; $i < $times; $i++ ) {
			$value = $nest( $value );
		}

		$GLOBALS['wpdb']->insert(
			$GLOBALS['wpdb']->postmeta,
			[
				'post_id'    => static::factory()->post->create(),
				'meta_key'   => 'image',
				'meta_value' => $value,
			]
		);

		// Of the same batch, but the value does not have their numbers.
		$this->stamp( 'post', static::factory()->post->create() );
		$this->make_image( 'not-in-it.gif' );

		[ $deleted, $kept ] = $this->undo();

		$this->assertSame(
			[
				'posts'       => 1,
				'terms'       => 1,
				'attachments' => 1,
			],
			$deleted
		);
		$this->assertNull( get_term( $other ) );
		$this->assertSame( [ $image ], $kept['attachments'][ Kept_Reason::IN_USE->value ] );
		$this->assertSame( [ $post ], $kept['posts'][ Kept_Reason::IN_USE->value ] );
	}

	/**
	 * Ways to put values inside each other.
	 *
	 * @since 0.12.2
	 *
	 * @return array<string, array{0: callable, 1: int}>
	 */
	public static function endless_values(): array {
		$block = static function ( string $value ): string {
			$attributes = json_encode( [ 'a' => $value ], JSON_HEX_TAG | JSON_HEX_QUOT );

			return serialize( '<!-- wp:x ' . str_replace( '\\\\', '\u005c', $attributes ) . ' /-->' );
		};

		return [
			'arrays'            => [ static fn( string $value ): string => serialize( [ $value ] ), 2000 ],
			'references'        => [
				// A name that looks like the format PHP stores values in changes nothing.
				static function ( string $value ): string {
					$data = [ $value ];
					for ( $i = 0; $i < 28; $i++ ) {
						$inner = $data;
						unset( $data );
						$data = [ &$inner, ';s:8:"' => &$inner ];
						unset( $inner );
					}

					return serialize( $data );
				},
				1,
			],
			'quotes'            => [ static fn( string $value ): string => serialize( [ str_starts_with( $value, 'a:' ) ? $value : $value . str_repeat( ' a="1"', 25000 ) ] ), 1500 ],
			'padded references' => [
				static function ( string $value ): string {
					$data = [ 1 ];
					for ( $i = 0; $i < 28; $i++ ) {
						$inner = $data;
						unset( $data );
						$data = [ &$inner, &$inner ];
						unset( $inner );
					}

					return serialize( [ $data, str_repeat( 'x', 500000 ), $value ] );
				},
				1,
			],
			'null byte'         => [ static fn( string $value ): string => serialize( [ "\0", $value ] ), 2000 ],
			'blocks and values' => [ $block, 30 ],
		];
	}

	/**
	 * A long list of short texts is not a nested value, though its numbers are those of images.
	 *
	 * @test
	 */
	public function it_should_read_long_lists_to_the_end(): void {
		$images = [];

		for ( $i = 0; $i < 3; $i++ ) {
			$images[] = $this->make_image( "list-{$i}.gif" );
		}

		$spaced_album = static::factory()->post->create();
		$spaced       = $this->make_image( 'spaced.gif' );
		wp_update_post(
			[
				'ID'          => $spaced,
				'post_parent' => $spaced_album,
			]
		);
		$GLOBALS['wpdb']->insert(
			$GLOBALS['wpdb']->postmeta,
			[
				'post_id'    => static::factory()->post->create(),
				'meta_key'   => 'spaced',
				'meta_value' => "\n" . serialize( wp_json_encode( [ 'text' => "[gallery id=\"{$spaced_album}\"]" ] ) ),
			]
		);

		$dates = array_fill( $images[0] - 1000, 2500, '2026-12-23 10:00:00' );
		update_option( 'acme_schedule', $dates );
		static::factory()->post->create( [ 'post_content' => wp_slash( '<!-- wp:acme/list ' . json_encode( [ 'urls' => wp_json_encode( array_map( static fn( int $i ): string => "https://a.co/{$i}", array_keys( $dates ) ) ) ], JSON_HEX_QUOT ) . ' /-->' ) ] );
		update_option( 'acme_style', [ 'defaults' => [], 'off' => 'b:0;', 'width' => $images[0], 'format;S:seconds' => 'color:red;r:5px', 'message' => 'NOTICE:1:"ready"' ] );
		static::factory()->post->create( [ 'post_content' => str_repeat( "[time at=12:00 id={$images[0]}]", 1000 ) ] );
		update_option( 'acme_urls', wp_json_encode( [ 'urls' => array_map( static fn( int $i ): string => "https://a.co/{$i}", array_keys( $dates ) ) ] ) );
		update_post_meta( static::factory()->post->create(), 'image', [ 'padded' => sprintf( '%09d', $images[1] ) ] );
		$GLOBALS['wpdb']->insert(
			$GLOBALS['wpdb']->postmeta,
			[
				'post_id'    => static::factory()->post->create(),
				'meta_key'   => 'object',
				'meta_value' => sprintf( "O:4:\"Acme\":1:{s:11:\"\0*\0image_id\";s:9:\"%09d\";}", $images[2] ),
			]
		);

		[ $deleted, $kept ] = $this->undo();

		$this->assertSame( [ 'attachments' => 1 ], $deleted );
		$this->assertSame( [ $spaced, $images[2], $images[1] ], $kept['attachments'][ Kept_Reason::IN_USE->value ] );
	}

	/**
	 * Reading an enum would load its class, so what is stored with one stays.
	 *
	 * @test
	 */
	public function it_should_not_load_the_class_of_a_stored_enum(): void {
		$image  = $this->make_image( 'with-enum.gif' );
		$loaded = [];
		$loader = static function ( string $name ) use ( &$loaded ): void {
			$loaded[] = $name;
		};
		$GLOBALS['wpdb']->insert(
			$GLOBALS['wpdb']->postmeta,
			[
				'post_id'    => static::factory()->post->create(),
				'meta_key'   => 'settings',
				'meta_value' => sprintf( 'a:2:{s:4:"size";E:13:"AcmeSize:Wide";s:5:"image";i:%d;}', $image ),
			]
		);

		spl_autoload_register( $loader );
		try {
			[ , $kept ] = $this->undo();
		} finally {
			spl_autoload_unregister( $loader );
		}

		$this->assertNotContains( 'AcmeSize', $loaded );
		$this->assertSame( [ $image ], $kept['attachments'][ Kept_Reason::IN_USE->value ] );
	}

	/**
	 * A gallery that is in a value many times is looked up once.
	 *
	 * @test
	 */
	public function it_should_look_up_a_repeated_gallery_once(): void {
		$album = static::factory()->post->create();
		$image = $this->make_image( 'repeated.gif' );
		wp_update_post(
			[
				'ID'          => $image,
				'post_parent' => $album,
			]
		);
		update_option( 'acme_galleries', array_fill( 0, 50, "[gallery id='{$album}']" ) );

		$lookups = 0;
		$count   = static function ( string $query ) use ( &$lookups, $album ): string {
			$lookups += (int) str_contains( $query, "post_parent = {$album} AND post_type = 'attachment'" );

			return $query;
		};

		add_filter( 'query', $count );
		[ , $kept ] = $this->undo();
		remove_filter( 'query', $count );

		$this->assertSame( 1, $lookups );
		$this->assertSame( [ $image ], $kept['attachments'][ Kept_Reason::IN_USE->value ] );
	}

	/**
	 * On a network, a user who had left the site when a hook failed counts as deleted, though the account stays.
	 *
	 * @test
	 */
	public function it_should_count_a_user_who_left_the_site_before_the_error(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs on a multisite install only.' );
		}

		$user = $this->stamp( 'user', static::factory()->user->create() );
		add_action(
			'deleted_user',
			static function (): void {
				throw new \Error( 'Broken plugin.' );
			}
		);

		try {
			$this->undo();
			$this->fail( 'The error did not stop the undo.' );
		} catch ( Run_Undo_Stopped $exception ) {
			$this->assertSame( [ 'users' => 1 ], $exception->batch->deleted );
		}

		$this->assertInstanceOf( \WP_User::class, get_userdata( $user ) );
	}

	/**
	 * An image stays when the image that holds it could not be deleted or is not marked as generated anymore.
	 *
	 * @test
	 */
	public function it_should_keep_an_image_whose_holder_could_not_be_deleted(): void {
		$held     = $this->make_image( 'held.gif' );
		$refused  = $this->make_image( 'refused.gif' );
		$adopted  = $this->make_image( 'adopted.gif' );
		$unmarked = $this->make_image( 'unmarked.gif' );
		update_post_meta( $refused, 'anything', $held );
		update_post_meta( $unmarked, 'cover', $adopted );
		$described = $this->make_image( 'described.gif' );
		wp_update_post(
			[
				'ID'           => $refused,
				'post_content' => wp_get_attachment_url( $described ),
			]
		);
		$album    = static::factory()->post->create();
		$uploaded = $this->make_image( 'uploaded.gif' );
		wp_update_post(
			[
				'ID'          => $uploaded,
				'post_parent' => $album,
			]
		);
		update_post_meta( $refused, 'text', "[gallery id=\"{$album}\"]" );
		// Shows what was uploaded to it, without a number in its description.
		$shows_own = $this->make_image( 'shows-own.gif' );
		$own       = $this->make_image( 'own.gif' );
		wp_update_post(
			[
				'ID'           => $shows_own,
				'post_content' => '[gallery]',
			]
		);
		wp_update_post(
			[
				'ID'          => $own,
				'post_parent' => $shows_own,
			]
		);
		static::factory()->comment->create( [ 'comment_post_ID' => $shows_own ] );
		$captioned = $this->make_image( 'captioned.gif' );
		$in_it     = $this->make_image( 'in-it.gif' );
		wp_update_post(
			[
				'ID'           => $captioned,
				'post_excerpt' => '[gallery]',
			]
		);
		wp_update_post(
			[
				'ID'          => $in_it,
				'post_parent' => $captioned,
			]
		);
		static::factory()->comment->create( [ 'comment_post_ID' => $captioned ] );
		// Both go, though the one that shows the other as its upload is newer.
		$older  = $this->make_image( 'older.gif' );
		$parent = $this->make_image( 'parent.gif' );
		wp_update_post(
			[
				'ID'           => $parent,
				'post_content' => '[gallery]',
			]
		);
		wp_update_post(
			[
				'ID'          => $older,
				'post_parent' => $parent,
			]
		);
		// Goes with the image that shows it.
		$shown = $this->make_image( 'shown.gif' );
		$shows = $this->make_image( 'shows.gif' );
		wp_update_post(
			[
				'ID'           => $shows,
				'post_content' => "[gallery ids=\"{$shown}\"]",
			]
		);
		$listed = $this->make_image( 'listed.gif' );
		update_post_meta( $refused, 'gallery', [ [ 'id' => $listed ] ] );
		delete_post_meta( $unmarked, 'fakerpress_flag' );
		add_filter( 'pre_delete_attachment', static fn( $delete, \WP_Post $post ) => $post->ID === $refused ? false : $delete, 10, 2 );

		$this->assertSame(
			[
				[ 'attachments' => 4 ],
				[
					'attachments' => [
						Kept_Reason::FAILED->value => [ $refused ],
						Kept_Reason::IN_USE->value => [ $listed, $in_it, $own, $uploaded, $described, $adopted, $held ],
						Kept_Reason::HAS_COMMENTS->value => [ $captioned, $shows_own ],
					],
				],
			],
			$this->undo()
		);
	}

	/**
	 * A post stays with its images when a gallery in another post shows them, and not for a gallery of its own.
	 *
	 * @test
	 */
	public function it_should_keep_a_post_whose_images_another_post_shows(): void {
		$images  = [];
		$make    = function ( string $content = '' ) use ( &$images ): int {
			$post            = $this->stamp( 'post', static::factory()->post->create( [ 'post_content' => $content ] ) );
			$images[ $post ] = $this->make_image( "of-{$post}.gif" );
			wp_update_post(
				[
					'ID'          => $images[ $post ],
					'post_parent' => $post,
				]
			);

			return $post;
		};
		$gallery = static fn( int $of ): string => "[gallery id=\"{$of}\"]";

		$by_post   = $make();
		$by_widget = $make();
		$by_block  = $make();
		$by_meta   = $make();
		$by_kept   = $make();
		$kept      = $make( $gallery( $by_kept ) );
		static::factory()->comment->create( [ 'comment_post_ID' => $kept ] );

		static::factory()->post->create( [ 'post_content' => $gallery( $by_post ) ] );
		static::factory()->post->create( [ 'post_content' => wp_slash( serialize_block( [ 'blockName' => 'acme/tab', 'attrs' => [ 'content' => $gallery( $by_block ) ], 'innerContent' => [] ] ) ) ] );
		update_option( 'widget_block', [ 2 => [ 'content' => $gallery( $by_widget ) ] ] );
		update_post_meta( static::factory()->post->create(), '_builder', wp_slash( wp_json_encode( [ 'text' => $gallery( $by_meta ) ] ) ) );

		// These go: shown by themselves, or by a post that goes, whichever is newer.
		$own = $make();
		wp_update_post(
			[
				'ID'           => $own,
				'post_content' => $gallery( $own ),
			]
		);
		$older = $make();
		$make( $gallery( $older ) );
		$shows_newer = $make();
		wp_update_post(
			[
				'ID'           => $shows_newer,
				'post_content' => $gallery( $make() ),
			]
		);
		// An image of the run shows this one, and has its turn later.
		$by_image = $make();
		$image    = $this->make_image( 'with-gallery.gif' );
		update_post_meta( $image, 'text', $gallery( $by_image ) );
		static::factory()->comment->create( [ 'comment_post_ID' => $image ] );
		// It has no uploads, so the gallery is empty with or without it.
		$empty = $this->stamp( 'post', static::factory()->post->create() );
		static::factory()->post->create( [ 'post_content' => $gallery( $empty ) ] );

		$by_caption = $make();
		static::factory()->attachment->create( [ 'post_excerpt' => $gallery( $by_caption ) ] );

		$stay                = [ $by_caption, $by_image, $by_post, $by_widget, $by_block, $by_meta, $by_kept ];
		[ $deleted, $found ] = $this->undo();

		$this->assertSame(
			[
				'posts'       => 6,
				'attachments' => 6,
			],
			$deleted
		);
		$this->assertEqualsCanonicalizing( $stay, $found['posts'][ Kept_Reason::IN_USE->value ] );
		$this->assertSame( [ $kept ], $found['posts'][ Kept_Reason::HAS_COMMENTS->value ] );

		foreach ( $stay as $post ) {
			$this->assertInstanceOf( \WP_Post::class, get_post( $images[ $post ] ), "The image of {$post}." );
			$this->assertSame( $post, get_post( $images[ $post ] )->post_parent );
		}
	}

	/**
	 * Posts that show each other in a row all stay when something outside the run shows the last, one item per batch.
	 *
	 * @test
	 */
	public function it_should_keep_a_row_of_posts_that_show_each_other(): void {
		$row  = [];
		$kept = [];

		for ( $i = 0; $i < 3; $i++ ) {
			$post   = $this->stamp( 'post', static::factory()->post->create() );
			$row[]  = $post;
			$image  = $this->make_image( "row-{$i}.gif" );
			$kept[] = $image;
			wp_update_post(
				[
					'ID'          => $image,
					'post_parent' => $post,
				]
			);
		}

		foreach ( [ 1, 2 ] as $i ) {
			update_post_meta( $row[ $i - 1 ], 'text', "[gallery id=\"{$row[ $i ]}\"]" );
		}
		static::factory()->post->create( [ 'post_content' => "[gallery id=\"{$row[0]}\"]" ] );

		$undo  = make( Run_Undo::class );
		$batch = $undo->undo_batch( $this->run_id, 1 );
		while ( $batch->next_type ) {
			$batch = $undo->undo_batch( $this->run_id, 1, $batch->next_type, $batch->next_before );
		}

		foreach ( [ ...$row, ...$kept ] as $id ) {
			$this->assertInstanceOf( \WP_Post::class, get_post( $id ) );
		}
	}

	/**
	 * What a Navigation block links to stays, and an ID that is of another kind of item does not count.
	 *
	 * @test
	 */
	public function it_should_keep_what_a_navigation_block_links_to(): void {
		$page  = $this->stamp( 'post', static::factory()->post->create( [ 'post_type' => 'page' ] ) );
		$other = $this->stamp( 'post', static::factory()->post->create( [ 'post_type' => 'page' ] ) );
		$term  = $this->stamp( 'term', static::factory()->category->create() );
		static::factory()->post->create(
			[
				'post_type'    => 'wp_navigation',
				'post_content' => '<!-- wp:navigation-link {"label":"Page","type":"page","id":' . $page . ',"kind":"post-type"} /-->'
					. '<!-- wp:navigation-submenu {"label":"Term","type":"category","id":' . $term . ',"kind":"taxonomy"} --><!-- /wp:navigation-submenu -->'
					. '<!-- wp:navigation-link {"label":"Other","type":"category","id":' . $other . ',"kind":"taxonomy"} /-->',
			]
		);
		$in_page = $this->stamp( 'post', static::factory()->post->create( [ 'post_type' => 'page' ] ) );
		static::factory()->post->create( [ 'post_content' => '<!-- wp:group --><!-- wp:navigation --><!-- wp:navigation-link { "id": ' . $in_page . ', "kind": "post-type" } /--><!-- /wp:navigation --><!-- /wp:group -->' ] );

		$this->assertSame( [ 'posts' => 1 ], $this->undo()[0] );
		$this->assertNull( get_post( $other ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $in_page ) );
	}

	/**
	 * What a navigation menu links to stays, because WordPress deletes the menu item with it.
	 *
	 * @test
	 */
	public function it_should_keep_what_a_menu_links_to(): void {
		$menu = wp_create_nav_menu( 'Main' );
		$page = $this->stamp( 'post', static::factory()->post->create( [ 'post_type' => 'page' ] ) );
		$term = $this->stamp( 'term', static::factory()->category->create() );
		$item = static fn( string $type, string $object, int $id ): int => wp_update_nav_menu_item(
			$menu,
			0,
			[
				'menu-item-type'      => $type,
				'menu-item-object'    => $object,
				'menu-item-object-id' => $id,
				'menu-item-status'    => 'publish',
			]
		);
		$items = [ $item( 'post_type', 'page', $page ), $item( 'taxonomy', 'category', $term ) ];

		$this->assertSame( [], $this->undo()[0] );
		$this->assertSame( $items, wp_list_pluck( wp_get_nav_menu_items( $menu ), 'ID' ) );
	}

	/**
	 * What the run made for an item that stays is kept with it, by ID or by address, and other images are not.
	 *
	 * @test
	 */
	public function it_should_keep_the_images_of_what_it_keeps(): void {
		$stays = $this->stamp( 'post', static::factory()->post->create() );
		$goes  = $this->stamp( 'post', static::factory()->post->create() );
		$owner = $this->stamp( 'user', static::factory()->user->create( [ 'user_email' => 'owner@example.com' ] ) );
		static::factory()->comment->create( [ 'comment_post_ID' => $stays ] );
		static::factory()->post->create( [ 'post_author' => $owner ] );

		$photo  = $this->make_image( 'photo.gif' );
		$unused = $this->make_image( 'unused.gif' );
		$avatar = $this->make_image( 'avatar.gif' );
		$cover = $this->make_image( 'linked-cover.gif' );

		add_post_meta( $stays, 'photo', wp_get_attachment_url( $photo ) );
		add_post_meta( $goes, 'photo', $unused );
		add_user_meta( $owner, 'avatar', $avatar );
		add_post_meta( $unused, 'cover', $cover );

		$this->assertSame(
			[
				[
					'posts'       => 1,
					'attachments' => 2,
				],
				[
					'posts'       => [ Kept_Reason::HAS_COMMENTS->value => [ $stays ] ],
					'users'       => [ Kept_Reason::OWNS_CONTENT->value => [ $owner ] ],
					'attachments' => [ Kept_Reason::IN_USE->value => [ $avatar, $photo ] ],
				],
			],
			$this->undo()
		);
	}

	/**
	 * Images go through the attachment module, which leaves files that belong to something else on disk.
	 *
	 * @test
	 */
	public function it_should_not_delete_a_file_the_attachment_does_not_own(): void {
		$real  = wp_upload_bits( 'real.gif', null, 'image' )['file'];
		$image = $this->make_image( 'generated.gif' );
		update_attached_file( $image, $real );

		$this->assertSame( [ 'attachments' => 1 ], $this->undo()[0] );
		$this->assertNull( get_post( $image ) );
		$this->assertFileExists( $real );
	}

	/**
	 * A user stays while a post or a comment is theirs, and the signed-in user always does.
	 *
	 * @test
	 */
	public function it_should_keep_users_who_own_content_and_the_current_user(): void {
		$users = [];
		foreach ( [ 'poster', 'commenter', 'linker', 'current', 'idle' ] as $name ) {
			$users[ $name ] = $this->stamp( 'user', static::factory()->user->create( [ 'role' => 'administrator', 'user_email' => "{$name}@example.com" ] ) );
		}

		$post = static::factory()->post->create( [ 'post_author' => $users['poster'] ] );
		static::factory()->comment->create( [ 'user_id' => $users['commenter'] ] );
		$GLOBALS['wpdb']->insert(
			$GLOBALS['wpdb']->links,
			[
				'link_url'   => 'https://example.org',
				'link_owner' => $users['linker'],
			]
		);
		wp_set_current_user( $users['current'] );

		$this->assertEquals(
			[
				[ 'users' => 1 ],
				[
					'users' => [
						Kept_Reason::CURRENT_USER->value => [ $users['current'] ],
						Kept_Reason::OWNS_CONTENT->value => [ $users['linker'], $users['commenter'], $users['poster'] ],
					],
				],
			],
			$this->undo()
		);
		$this->assertSame( $users['poster'], (int) get_post( $post )->post_author );
		$this->assertInstanceOf( \WP_User::class, get_userdata( $users['current'] ) );
	}

	/**
	 * An item that no longer looks generated stays, such as an account someone put their own address on.
	 *
	 * @test
	 */
	public function it_should_keep_what_fakerpress_cannot_confirm_it_generated(): void {
		$user = $this->stamp( 'user', static::factory()->user->create( [ 'user_email' => 'jane@real.test' ] ) );

		$this->assertSame( [ [], [ 'users' => [ Kept_Reason::NOT_CONFIRMED->value => [ $user ] ] ] ], $this->undo() );
	}

	/**
	 * An item WordPress does not delete is reported, whatever the filter that stopped it returned.
	 *
	 * @test
	 */
	public function it_should_report_what_could_not_be_deleted(): void {
		$post = $this->stamp( 'post', static::factory()->post->create() );
		add_filter( 'pre_delete_post', static fn( $check, $item ) => $item, 10, 2 );

		$this->assertSame( [ [], [ 'posts' => [ Kept_Reason::FAILED->value => [ $post ] ] ] ], $this->undo() );
	}

	/**
	 * A term of a taxonomy whose plugin is off cannot be deleted, so it is reported and does not stop the undo.
	 *
	 * @test
	 */
	public function it_should_report_terms_of_an_unregistered_taxonomy(): void {
		register_taxonomy( 'fp_gone', 'post' );
		$term = $this->stamp( 'term', static::factory()->term->create( [ 'taxonomy' => 'fp_gone' ] ) );
		unregister_taxonomy( 'fp_gone' );

		$this->assertSame( [ [], [ 'terms' => [ Kept_Reason::FAILED->value => [ $term ] ] ] ], $this->undo() );
	}

	/**
	 * Batches walk past what stays, and starting over after a stop finishes the job.
	 *
	 * @test
	 */
	public function it_should_resume_from_the_cursor_and_start_over(): void {
		$posts = [];
		for ( $i = 0; $i < 5; $i++ ) {
			$posts[] = $this->stamp( 'post', static::factory()->post->create() );
		}
		static::factory()->comment->create( [ 'comment_post_ID' => $posts[4] ] );

		$undo  = make( Run_Undo::class );
		$first = $undo->undo_batch( $this->run_id, 2 );

		$this->assertSame( [ 'posts' => 1 ], $first->deleted );
		$this->assertSame( [ Run_Item_Type::POSTS, $posts[3] ], [ $first->next_type, $first->next_before ] );

		$second = $undo->undo_batch( $this->run_id, 2, $first->next_type, $first->next_before );

		$this->assertSame( [ 'posts' => 2 ], $second->deleted );
		$this->assertSame( [], $second->kept );

		$this->assertSame( [ [ 'posts' => 1 ], [ 'posts' => [ Kept_Reason::HAS_COMMENTS->value => [ $posts[4] ] ] ] ], $this->undo() );
	}

	/**
	 * Undoing closes the run, so a generator that is still going cannot add to it.
	 *
	 * @test
	 */
	public function it_should_close_a_run_that_is_still_open(): void {
		$runs = make( Run_Index::class );
		$runs->record( $this->run_id, 'posts', 1, get_current_user_id() );

		$this->undo();

		$this->assertFalse( $runs->get( $this->run_id )->accepts_batch( 'posts', get_current_user_id() ) );
	}

	/**
	 * Deleting a post cleans up the terms of taxonomies its post type does not have, and leaves other objects alone.
	 *
	 * @test
	 */
	public function it_should_take_deleted_posts_out_of_every_term(): void {
		register_taxonomy( 'fp_user_group', [ 'user', 'post' ] );

		$page  = $this->stamp( 'post', static::factory()->post->create( [ 'post_type' => 'page' ] ) );
		$tag   = static::factory()->tag->create();
		$group = static::factory()->term->create( [ 'taxonomy' => 'fp_user_group' ] );
		wp_set_object_terms( $page, [ $tag ], 'post_tag' );
		$user_with_the_same_id = $page;
		wp_set_object_terms( $user_with_the_same_id, [ $group ], 'fp_user_group' );

		$this->undo();

		$this->assertSame( [], get_objects_in_term( $tag, 'post_tag' ) );
		$this->assertSame( [ (string) $page ], get_objects_in_term( $group, 'fp_user_group' ) );
	}

	/**
	 * What depends on something is undone before it, and images last, since any other item can hold one.
	 *
	 * @test
	 */
	public function it_should_undo_dependents_before_what_they_depend_on(): void {
		$this->assertSame( [ 'comments', 'posts', 'terms', 'users', 'attachments' ], array_column( Run_Item_Type::cases(), 'value' ) );
	}

	/**
	 * Counts are per post type and taxonomy, and leave out what is gone.
	 *
	 * @test
	 */
	public function it_should_count_the_items_of_a_run(): void {
		$this->stamp( 'post', static::factory()->post->create() );
		$this->stamp( 'post', static::factory()->post->create() );
		$this->stamp( 'post', static::factory()->post->create( [ 'post_type' => 'page' ] ) );
		$this->stamp( 'post', static::factory()->post->create(), UUID::v7() );
		$this->stamp( 'term', static::factory()->tag->create() );
		$this->stamp( 'post', 999999 );
		$this->make_image( 'counted.gif' );

		$counts = array_map( static fn( $count ) => [ $count->type->value, $count->subtype, $count->count ], make( Run_Items::class )->count( strtoupper( $this->run_id ) ) );

		$this->assertSame(
			[
				[ 'posts', 'post', 2 ],
				[ 'posts', 'page', 1 ],
				[ 'terms', 'post_tag', 1 ],
				[ 'attachments', 'attachment', 1 ],
			],
			$counts
		);
	}
}
