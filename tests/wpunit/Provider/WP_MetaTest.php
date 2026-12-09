<?php
/**
 * Tests for the WP_Meta Faker provider.
 *
 * Locks in the fix for the wp.org bug report:
 * "Fatal error when using date option in meta field rules" where calling
 * meta_type_date triggered "Class 'FakerPress\Provider\Chronos' not found"
 * because Chronos was not imported into the file's namespace.
 *
 * @since 0.9.1
 *
 * @package FakerPress\Tests\Provider
 */

namespace FakerPress\Tests\Provider;

use FakerPress\Provider\WP_Meta;
use FakerPress\ThirdParty\Cake\Chronos\Chronos;
use FakerPress\ThirdParty\Faker\Factory;
use FakerPress\ThirdParty\Faker\Generator;

/**
 * Class WP_MetaTest
 *
 * @since 0.9.1
 */
class WP_MetaTest extends \Codeception\TestCase\WPTestCase {

	/**
	 * Build a Faker generator with the WP_Meta provider attached.
	 *
	 * @since 0.9.1
	 *
	 * @return Generator
	 */
	private function make_generator(): Generator {
		$faker = Factory::create();
		$faker->addProvider( new WP_Meta( $faker ) );

		return $faker;
	}

	/**
	 * Verify meta_type_date returns a formatted string inside the requested interval.
	 *
	 * @test
	 */
	public function it_should_generate_a_date_meta_value_with_default_format(): void {
		$faker  = $this->make_generator();
		$min    = '2020-01-01';
		$max    = '2020-12-31';
		$result = $faker->meta_type_date(
			[
				'min' => $min,
				'max' => $max,
			],
			'Y-m-d H:i:s',
			100
		);

		$this->assertIsString( $result );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $result );

		$generated = Chronos::parse( $result );
		$this->assertTrue( $generated->greaterThanOrEquals( Chronos::parse( $min )->startOfDay() ) );
		$this->assertTrue( $generated->lessThanOrEquals( Chronos::parse( $max )->endOfDay() ) );
	}

	/**
	 * Verify that an invalid min date falls back to today rather than fataling.
	 *
	 * @test
	 */
	public function it_should_fall_back_to_today_when_min_is_invalid(): void {
		$faker = $this->make_generator();

		$result = $faker->meta_type_date(
			[
				'min' => 'not-a-date',
				'max' => Chronos::today()->addDays( 30 )->toDateString(),
			],
			'Y-m-d H:i:s',
			100
		);

		$this->assertIsString( $result );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $result );
	}

	/**
	 * Verify the route the Meta module actually takes — calling meta_type_date via
	 * Faker's Generator::format, which is what triggered the original fatal in the
	 * user's stack trace.
	 *
	 * @test
	 */
	public function it_should_handle_meta_type_date_via_faker_generator(): void {
		$faker = $this->make_generator();

		$result = $faker->format(
			'meta_type_date',
			[
				[
					'min' => '2021-06-01',
					'max' => '2021-06-30',
				],
				'Y-m-d H:i:s',
				100,
			]
		);

		$this->assertIsString( $result );
		$this->assertMatchesRegularExpression( '/^2021-06-\d{2} \d{2}:\d{2}:\d{2}$/', $result );
	}

	/**
	 * The `wp_query` meta type picks only among the posts the current user can read.
	 *
	 * @since 0.12.0
	 *
	 * @test
	 */
	public function it_should_only_pick_posts_the_user_can_read_with_wp_query(): void {
		// A site that lets authors generate.
		update_option( 'fakerpress_generate_capability', 'edit_posts' );

		$admin_id  = static::factory()->user->create( [ 'role' => 'administrator' ] );
		$author_id = static::factory()->user->create( [ 'role' => 'author' ] );
		$create    = static function ( int $user_id, string $status, string $title ): int {
			$post_id = static::factory()->post->create(
				[
					'post_author' => $user_id,
					'post_status' => $status,
					'post_title'  => $title,
				]
			);
			update_post_meta( $post_id, 'fp_budget', $title );

			return $post_id;
		};

		$private   = $create( $admin_id, 'private', 'Quarterplan private' );
		$draft     = $create( $admin_id, 'draft', 'Quarterplan draft' );
		$pending   = $create( $admin_id, 'pending', 'Quarterplan pending' );
		$published = $create( $admin_id, 'publish', 'Quarterplan published' );
		$own_draft = $create( $author_id, 'draft', 'Quarterplan own draft' );
		$own_post  = $create( $author_id, 'publish', 'Quarterplan own post' );
		$faker     = $this->make_generator();

		// Every post, asked for by status and search, and by a meta condition.
		$by_status = static function ( int $post_id ): array {
			return [
				'p'           => $post_id,
				'post_status' => get_post_status( $post_id ),
				's'           => 'Quarterplan',
			];
		};
		$by_meta   = static function ( int $post_id ): array {
			return [
				'post_status' => 'any',
				'meta_query'  => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Test query.
					[
						'key'     => 'fp_budget',
						'value'   => '^' . get_post( $post_id )->post_title . '$',
						'compare' => 'REGEXP',
					],
				],
			];
		};

		wp_set_current_user( $author_id );

		foreach ( [ $private, $draft, $pending ] as $hidden ) {
			$this->assertNull( $faker->meta_type_wp_query( $by_status( $hidden ), 100 ), get_post_status( $hidden ) );
			$this->assertNull( $faker->meta_type_wp_query( $by_meta( $hidden ), 100 ), get_post_status( $hidden ) );
			$this->assertNull( $faker->meta_type_wp_query( "p={$hidden}&post_status=any", 100 ), get_post_status( $hidden ) );
		}

		foreach ( [ $published, $own_draft, $own_post ] as $readable ) {
			$this->assertSame( $readable, $faker->meta_type_wp_query( $by_status( $readable ), 100 ), get_the_title( $readable ) );
			$this->assertSame( $readable, $faker->meta_type_wp_query( $by_meta( $readable ), 100 ), get_the_title( $readable ) );
		}

		// A query that matches posts of both kinds only ever picks a readable one.
		for ( $i = 0; $i < 20; $i++ ) {
			$this->assertContains( $faker->meta_type_wp_query( 'post_status=any&s=Quarterplan', 100 ), [ $published, $own_draft, $own_post ] );
		}

		// Published is not enough for a revision or for a post type without public pages: those take the right to edit.
		register_post_type( 'fp_internal', [ 'public' => false ] );

		$revision = _wp_put_post_revision( $published );
		$internal = static::factory()->post->create(
			[
				'post_author' => $admin_id,
				'post_type'   => 'fp_internal',
				'post_status' => 'publish',
				'post_title'  => 'Quarterplan internal',
			]
		);
		$by_id    = static function ( int $post_id ): string {
			return 'p=' . $post_id . '&post_type=' . get_post_type( $post_id ) . '&post_status=any,inherit';
		};

		$this->assertNull( $faker->meta_type_wp_query( $by_id( $revision ), 100 ), 'revision' );
		$this->assertNull( $faker->meta_type_wp_query( $by_id( $internal ), 100 ), 'internal post type' );
		$this->assertNull( $faker->meta_type_wp_query( 'post_type=revision&post_status=inherit&s=Quarterplan', 100 ), 'revision by search' );

		// An administrator picks every one of them, as before.
		wp_set_current_user( $admin_id );

		$this->assertSame( $revision, $faker->meta_type_wp_query( $by_id( $revision ), 100 ), 'revision' );
		$this->assertSame( $internal, $faker->meta_type_wp_query( $by_id( $internal ), 100 ), 'internal post type' );

		unregister_post_type( 'fp_internal' );

		foreach ( [ $private, $draft, $pending, $published, $own_draft, $own_post ] as $post_id ) {
			$this->assertSame( $post_id, $faker->meta_type_wp_query( $by_status( $post_id ), 100 ), get_the_title( $post_id ) );
			$this->assertSame( $post_id, $faker->meta_type_wp_query( $by_meta( $post_id ), 100 ), get_the_title( $post_id ) );
		}
	}
}
