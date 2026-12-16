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
}
