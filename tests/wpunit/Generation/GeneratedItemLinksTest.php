<?php
/**
 * Tests for the admin links the generation result carries.
 *
 * @since 0.11.2
 *
 * @package FakerPress\Tests\Generation
 */

namespace FakerPress\Tests\Generation;

use FakerPress\Generation\Generated_Item_Links;

/**
 * Class GeneratedItemLinksTest
 *
 * @since 0.11.2
 */
class GeneratedItemLinksTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * The formatter under test.
	 *
	 * @since 0.11.2
	 *
	 * @var Generated_Item_Links
	 */
	private Generated_Item_Links $links;

	/**
	 * Set up each test.
	 *
	 * @since 0.11.2
	 */
	public function set_up(): void {
		parent::set_up();

		$this->links = new Generated_Item_Links();
	}

	/**
	 * A generated post links to its edit screen.
	 *
	 * @test
	 */
	public function it_should_link_a_post_to_its_edit_screen(): void {
		$post_id = static::factory()->post->create();

		$links = $this->links->get_links( 'post', [ $post_id ] );

		$this->assertSame( '<a href="' . esc_url( get_edit_post_link( $post_id ) ) . '">' . $post_id . '</a>', $links[0] );
	}

	/**
	 * A generated user links to its profile screen.
	 *
	 * @test
	 */
	public function it_should_link_a_user_to_their_profile_screen(): void {
		$user_id = static::factory()->user->create();

		$links = $this->links->get_links( 'user', [ $user_id ] );

		$this->assertSame( '<a href="' . esc_url( get_edit_user_link( $user_id ) ) . '">' . $user_id . '</a>', $links[0] );
	}

	/**
	 * A generated comment links to its edit screen.
	 *
	 * @test
	 */
	public function it_should_link_a_comment_to_its_edit_screen(): void {
		$post_id    = static::factory()->post->create();
		$comment_id = static::factory()->comment->create( [ 'comment_post_ID' => $post_id ] );

		$links = $this->links->get_links( 'comment', [ $comment_id ] );

		$this->assertStringStartsWith( '<a href="', $links[0] );
		$this->assertStringEndsWith( '>' . $comment_id . '</a>', $links[0] );
	}

	/**
	 * A generated attachment links to its edit screen.
	 *
	 * @test
	 */
	public function it_should_link_an_attachment_to_its_edit_screen(): void {
		$attachment_id = static::factory()->attachment->create();

		$links = $this->links->get_links( 'attachment', [ $attachment_id ] );

		$this->assertStringStartsWith( '<a href="', $links[0] );
		$this->assertStringEndsWith( '>' . $attachment_id . '</a>', $links[0] );
	}

	/**
	 * A term has no edit screen in this list, so its ID is the link, as the term view returned.
	 *
	 * @test
	 */
	public function it_should_render_a_term_as_its_id(): void {
		$term_id = static::factory()->term->create();

		$this->assertSame( [ (string) $term_id ], $this->links->get_links( 'term', [ $term_id ] ) );
	}

	/**
	 * The links keep the order of the IDs and one entry per ID.
	 *
	 * @test
	 */
	public function it_should_return_one_link_per_id_in_order(): void {
		$first  = static::factory()->post->create();
		$second = static::factory()->post->create();

		$links = $this->links->get_links( 'post', [ $first, $second ] );

		$this->assertCount( 2, $links );
		$this->assertStringContainsString( '>' . $first . '</a>', $links[0] );
		$this->assertStringContainsString( '>' . $second . '</a>', $links[1] );
	}
}
