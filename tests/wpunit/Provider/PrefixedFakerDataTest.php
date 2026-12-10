<?php
/**
 * Tests for the data of the bundled, namespace-prefixed copy of Faker.
 *
 * @since 0.12.0
 *
 * @package FakerPress\Tests\Provider
 */

namespace FakerPress\Tests\Provider;

use FakerPress\ThirdParty\Faker\Provider\en_US\Company;

/**
 * Class PrefixedFakerDataTest
 *
 * Strauss prefixes the namespaces of the bundled packages. Words that are data, not code, have to come
 * out of that untouched: a job title that happens to be the name of a namespace is still a job title.
 *
 * @since 0.12.0
 */
class PrefixedFakerDataTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * It should keep the en_US job titles as Faker ships them.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 *
	 * @return void
	 */
	public function it_should_keep_the_job_titles_free_of_the_namespace_prefix(): void {
		$property = new \ReflectionProperty( Company::class, 'jobTitleFormat' );
		$property->setAccessible( true );
		$job_titles = $property->getValue();

		$this->assertContains( 'Composer', $job_titles );

		$prefixed = array_filter(
			$job_titles,
			static function ( string $job_title ): bool {
				return strpos( $job_title, 'ThirdParty' ) !== false || strpos( $job_title, '\\' ) !== false;
			}
		);

		$this->assertSame( [], array_values( $prefixed ), 'A job title was rewritten with the namespace prefix.' );
	}
}
