<?php
/**
 * Tests for the WP_Comment provider.
 *
 * @since 0.11.0
 *
 * @package FakerPress\Tests\Provider
 */

namespace FakerPress\Tests\Provider;

use FakerPress\Provider\WP_Comment;
use FakerPress\ThirdParty\Faker\Factory;

/**
 * Class WP_CommentTest
 *
 * @since 0.11.0
 */
class WP_CommentTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * The generated email and URL are whole, with no character cut off the end.
	 *
	 * @test
	 */
	public function it_should_generate_whole_author_emails_and_urls(): void {
		$faker = Factory::create();
		$faker->addProvider( new WP_Comment( $faker ) );

		$faker->seed( 260 );
		$expected_email = $faker->safeEmail();
		$expected_url   = $faker->url();

		$faker->seed( 260 );
		$this->assertSame( $expected_email, $faker->comment_author_email() );
		$this->assertSame( $expected_url, $faker->comment_author_url() );
	}

	/**
	 * An author name passed in is used as is.
	 *
	 * @test
	 */
	public function it_should_use_a_passed_author_name(): void {
		$faker = Factory::create();
		$faker->addProvider( new WP_Comment( $faker ) );

		$this->assertSame( 'Maria Rossi', $faker->comment_author( 'Maria Rossi' ) );
	}

	/**
	 * A random author name is generated when none is given.
	 *
	 * @test
	 */
	public function it_should_generate_an_author_name_when_none_is_given(): void {
		$faker = Factory::create();
		$faker->addProvider( new WP_Comment( $faker ) );

		$this->assertNotSame( '', $faker->comment_author() );
	}

	/**
	 * A user ID is picked from the list given, never from every user.
	 *
	 * @test
	 */
	public function it_should_pick_a_user_id_from_the_given_list(): void {
		$faker = Factory::create();
		$faker->addProvider( new WP_Comment( $faker ) );

		$user_ids = [ 7, 11 ];

		for ( $i = 0; $i < 10; $i++ ) {
			$this->assertContains( $faker->user_id( $user_ids ), $user_ids );
		}
	}

	/**
	 * Every user of the current site is a candidate when no list is given.
	 *
	 * @test
	 */
	public function it_should_pick_from_every_site_user_when_no_list_is_given(): void {
		$faker = Factory::create();
		$faker->addProvider( new WP_Comment( $faker ) );

		$user_ids = array_map( 'intval', get_users( [ 'fields' => 'ID' ] ) );

		for ( $i = 0; $i < 10; $i++ ) {
			$this->assertContains( $faker->user_id(), $user_ids );
		}
	}
}
