<?php
/**
 * Finds which images of a run the site uses.
 *
 * @package FakerPress
 */

namespace FakerPress;

use FakerPress\Exceptions\Run_Query_Failed;
use FakerPress\Exceptions\Value_Too_Complex;
use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Attachment;
use FakerPress\Module\Post;

defined( 'ABSPATH' ) || exit;

/**
 * Finds which images of a run something else on the site refers to.
 *
 * An image can be named by its file, in content, meta and options, or by its ID. A number is only taken for an
 * image ID where it is one: in a gallery, and under a name that says it holds an image.
 *
 * @since 0.12.2
 */
class Image_Usage {

	/**
	 * Matches the meta keys that hold images, such as `_thumbnail_id`, `hero_image` or `_product_image_gallery`.
	 *
	 * @since 0.12.2
	 *
	 * @var string
	 */
	protected const IMAGE_KEYS = 'image|img|photo|picture|thumb|gallery|logo|icon|avatar|banner|cover|hero|background|poster|portrait|media|attachment|slide';

	/**
	 * Matches the end of the keys that hold a number about an image, or the ID of something else, such as `logo_width`.
	 *
	 * @since 0.12.2
	 *
	 * @var string
	 */
	protected const NUMBER_KEYS = 'width|height|size|crop|count|columns|ratio|interval|speed|delay|duration|exclude|user_?id|term_?id|_w|_h|_x|_y';

	/**
	 * The meta in which an attachment records its own files.
	 *
	 * @since 0.12.2
	 *
	 * @var string[]
	 */
	protected const OWN_KEYS = [ '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes' ];

	/**
	 * The posts whose uploads a gallery in the value read last shows.
	 *
	 * @since 0.12.2
	 *
	 * @var int[]
	 */
	protected array $shown_posts = [];

	/**
	 * How many more characters can be read to find out what the current value uses.
	 *
	 * @since 0.12.2
	 *
	 * @var int
	 */
	protected int $budget = 0;

	/**
	 * How many more texts can be searched to find that out.
	 *
	 * @since 0.12.2
	 *
	 * @var int
	 */
	protected int $texts = 0;

	/**
	 * The IDs to look for in the current value, as keys.
	 *
	 * @since 0.12.2
	 *
	 * @var array<int, int>
	 */
	protected array $wanted = [];

	/**
	 * Builds the finder.
	 *
	 * @since 0.12.2
	 *
	 * @param Run_Items $items Finds the items of a run, and runs the queries.
	 */
	public function __construct( protected readonly Run_Items $items ) {}

	/**
	 * Finds which images of a run are used by something that is not an image of the same run. See `find_holders()` for those.
	 *
	 * Everything else of the run had its turn before the images, so what is left of it counts as part of the site.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]  $ids    Attachment IDs.
	 * @param string $run_id The run the images are from.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return int[] The IDs of the images that are used.
	 */
	public function find_used( array $ids, string $run_id ): array {
		if ( ! $ids ) {
			return [];
		}

		return array_values(
			array_unique(
				array_merge(
					$this->find_in_meta_of_run( $ids, $run_id ),
					$this->find_by_name( $ids, $run_id ),
					$this->find_by_id_in_meta( $ids, $run_id ),
					$this->find_by_id_in_content( $ids, $run_id )
				)
			)
		);
	}

	/**
	 * Finds the posts of a run whose uploads a gallery somewhere else shows. Deleting such a post would empty the
	 * gallery. The gallery can be in another post of the run, which can be shown in turn, so those are looked up too.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]  $ids    Post IDs.
	 * @param string $run_id The run the posts are from.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return Shown_Posts
	 */
	public function find_shown_posts( array $ids, string $run_id ): Shown_Posts {
		$used    = [];
		$holders = [];
		$seen    = $ids;

		while ( $ids ) {
			$found  = [];
			$shown  = $this->find_galleries_of( $ids, $run_id );
			$of_run = $this->find_posts_of_run( array_merge( [], ...array_values( $shown ) ), $run_id );

			foreach ( $shown as $id => $by ) {
				$holders[ $id ] = array_values( array_unique( array_intersect( $by, $of_run ) ) );
				$found          = array_merge( $found, $holders[ $id ] );

				if ( array_diff( $by, $of_run ) ) {
					$used[] = $id;
				}
			}

			$ids  = array_values( array_diff( array_unique( $found ), $seen ) );
			$seen = array_merge( $seen, $ids );
		}

		return new Shown_Posts( $used, $holders );
	}

	/**
	 * Finds the galleries that show the uploads of a post by naming it, except those of the post itself.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]  $ids    Post IDs.
	 * @param string $run_id The run the posts are from.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return array<int, int[]> IDs of the posts with such a gallery, 0 when it is not in a post, keyed by the ID of the post it shows.
	 */
	protected function find_galleries_of( array $ids, string $run_id ): array {
		global $wpdb;

		$where_new = "( ID > %d OR post_modified_gmt >= %s ) AND post_type <> 'revision'";
		$args_new  = [ min( $ids ), $this->get_start( $run_id ) ];
		$sources   = [
			[ $wpdb->posts, 'ID', "''", 'post_content', $where_new, $args_new, 'ID' ],
			[ $wpdb->posts, 'ID', "''", 'post_excerpt', $where_new, $args_new, 'ID' ],
			// Images have their turn after the posts, so nobody knows yet whether one that shows a post stays.
			...$this->get_sources( $run_id, true ),
		];
		$shown = [];

		foreach ( $sources as [ $table, $row_id, $key, $value, $where, $args, $holder ] ) {
			$has_id = implode( ' OR ', array_fill( 0, count( $ids ), "{$value} LIKE CAST( %s AS BINARY )" ) );
			$rows   = $this->read_rows(
				"SELECT {$row_id} AS row_id, {$key} AS name, {$value} AS value, {$holder} AS holder FROM {$table} WHERE {$row_id} > %d
					AND ( {$value} LIKE CAST( %s AS BINARY ) OR {$value} LIKE CAST( %s AS BINARY ) ) AND ( {$has_id} ) AND {$where}",
				[ '%[gallery%', '%[playlist%', ...array_map( [ $this, 'contains' ], array_map( 'strval', $ids ) ), ...$args ]
			);

			foreach ( $rows as $row ) {
				$this->read_value( $row->value, $row->name, 0, $ids );

				foreach ( array_diff( array_intersect( $ids, $this->shown_posts ), [ (int) $row->holder ] ) as $id ) {
					$shown[ $id ][] = (int) $row->holder;
				}
			}
		}

		return $shown;
	}

	/**
	 * Finds which posts are from a run.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]  $ids    Post IDs.
	 * @param string $run_id The run ID.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return int[]
	 */
	protected function find_posts_of_run( array $ids, string $run_id ): array {
		global $wpdb;

		$rows = $ids ? $this->items->read(
			"SELECT run.post_id AS id FROM {$wpdb->postmeta} run INNER JOIN {$wpdb->posts} item ON item.ID = run.post_id AND item.post_type <> 'attachment'
				INNER JOIN {$wpdb->postmeta} flag ON flag.post_id = run.post_id AND flag.meta_key = %s AND flag.meta_value = '1'
				WHERE run.meta_key = %s AND run.meta_value = %s AND run.post_id IN ( {$this->get_placeholders( $ids )} )",
			[ Post::get_flag(), Abstract_Module::RUN_ID_META_KEY, strtolower( $run_id ), ...array_values( $ids ) ]
		) : [];

		return array_map( 'intval', array_column( $rows, 'id' ) );
	}

	/**
	 * Gets where meta and options are stored.
	 *
	 * @since 0.12.2
	 *
	 * @param string $run_id      The run ID.
	 * @param bool   $with_images Whether to include what images of the run hold. For images that is up to `find_holders()`.
	 *
	 * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: array<int|string>, 6: string}> The table, its columns with the row ID, the name and the value, a condition, the values of its placeholders, and the column with the post it is of.
	 */
	protected function get_sources( string $run_id, bool $with_images ): array {
		global $wpdb;

		$where = "meta_key NOT IN ( {$this->get_placeholders( self::OWN_KEYS )} )";
		$args  = self::OWN_KEYS;

		if ( ! $with_images ) {
			$where .= " AND post_id NOT IN ( {$this->get_images_of_run_sql()} )";
			$args   = [ ...$args, ...$this->get_images_of_run_args( $run_id ) ];
		}

		return [
			[ $wpdb->postmeta, 'meta_id', 'meta_key', 'meta_value', $where, $args, 'post_id' ],
			[ $wpdb->termmeta, 'meta_id', 'meta_key', 'meta_value', '1 = %d', [ 1 ], '0' ],
			[ $wpdb->usermeta, 'umeta_id', 'meta_key', 'meta_value', '1 = %d', [ 1 ], '0' ],
			[ $wpdb->commentmeta, 'meta_id', 'meta_key', 'meta_value', '1 = %d', [ 1 ], '0' ],
			[ $wpdb->options, 'option_id', 'option_name', 'option_value', 'option_name NOT LIKE %s', [ $this->contains( '_transient_' ) ], '0' ],
		];
	}

	/**
	 * Finds which images of a run have other images of it in their meta or description. An image can hold one that
	 * holds another, so those of the holders are looked up too.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]  $ids    Attachment IDs.
	 * @param string $run_id The run the images are from.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return array<int, int[]> IDs of the images that hold an image, keyed by the ID of the image they hold.
	 */
	public function find_holders( array $ids, string $run_id ): array {
		$holders = [];
		$seen    = $ids;

		while ( $ids ) {
			$texts = $this->get_texts( $ids );
			$found = [];

			foreach ( $this->read_values_of_images( $ids, $texts, $run_id ) as $row ) {
				$holder = (int) $row->holder;
				$held   = $this->read_value( $row->value, $row->name, $holder, $ids );

				foreach ( $ids as $id ) {
					// A meta rule can store an image under any key.
					$is_held = $row->value === (string) $id || in_array( $id, $held, true );

					foreach ( $texts[ $id ] as $text ) {
						$is_held = $is_held || str_contains( $row->value, $text );
					}

					if ( $is_held && $id !== $holder ) {
						$holders[ $id ][] = $holder;
						$found[]          = $holder;
					}
				}
			}

			$ids  = array_values( array_diff( array_unique( $found ), $seen ) );
			$seen = array_merge( $seen, $ids );
		}

		return $holders;
	}

	/**
	 * Reads the meta, descriptions and captions of the images of a run that can have some of its images in them.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]                $ids    Attachment IDs to look for.
	 * @param array<int, string[]> $texts  What names each of them, from `get_texts()`.
	 * @param string               $run_id The run ID.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return object[] Rows with the `holder`, the `name` of the field and its `value`.
	 */
	protected function read_values_of_images( array $ids, array $texts, string $run_id ): array {
		global $wpdb;

		// Read first: with a subquery here MySQL goes through all meta, which takes half a minute on a large site.
		$run = array_column( $this->items->read( $this->get_images_of_run_sql(), $this->get_images_of_run_args( $run_id ) ), 'post_id' );

		if ( ! $run ) {
			return [];
		}

		$images   = $this->get_placeholders( $run );
		$parents  = $this->get_parents( $ids );
		$patterns = array_map( [ $this, 'contains' ], array_merge( array_map( 'strval', [ ...$ids, ...$parents ] ), ...array_values( $texts ) ) );
		$has_any  = static fn( string $column ): string => implode( ' OR ', array_fill( 0, count( $patterns ), "{$column} LIKE CAST( %s AS BINARY )" ) );

		return array_merge(
			$this->items->read(
				"SELECT post_id AS holder, meta_key AS name, meta_value AS value FROM {$wpdb->postmeta}
					WHERE post_id IN ( {$images} ) AND meta_key NOT IN ( {$this->get_placeholders( self::OWN_KEYS )} ) AND ( {$has_any( 'meta_value' )} )",
				[ ...$run, ...self::OWN_KEYS, ...$patterns ]
			),
			$this->items->read( "SELECT ID AS holder, '' AS name, post_content AS value FROM {$wpdb->posts} WHERE ID IN ( {$images} ) AND ( {$has_any( 'post_content' )} OR ID IN ( {$this->get_placeholders( [ 0, ...$parents ] )} ) )", [ ...$run, ...$patterns, 0, ...$parents ] ),
			$this->items->read( "SELECT ID AS holder, '' AS name, post_excerpt AS value FROM {$wpdb->posts} WHERE ID IN ( {$images} ) AND ( {$has_any( 'post_excerpt' )} OR ID IN ( {$this->get_placeholders( [ 0, ...$parents ] )} ) )", [ ...$run, ...$patterns, 0, ...$parents ] )
		);
	}

	/**
	 * Finds the images in the meta of what is left of the run. A meta rule can store an image under any key.
	 *
	 * This and the other finders return lists without gaps: array_merge() of PHP 8.3 and 8.4 corrupts memory when the
	 * first list has gaps, as array_intersect() and array_unique() leave them.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]  $ids    Attachment IDs.
	 * @param string $run_id The run ID.
	 *
	 * @return int[] The IDs that were found.
	 */
	protected function find_in_meta_of_run( array $ids, string $run_id ): array {
		$found = [];

		foreach ( [ Run_Item_Type::COMMENTS, Run_Item_Type::POSTS, Run_Item_Type::TERMS, Run_Item_Type::USERS ] as $holder ) {
			$found = array_merge( $found, $this->items->find_meta_values( $holder, $run_id, array_map( 'strval', $ids ) ) );
		}

		return array_values( array_intersect( $ids, array_map( 'intval', $found ) ) );
	}

	/**
	 * Finds the images whose file is named in content, meta or an option, in any size and format.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]  $ids    Attachment IDs.
	 * @param string $run_id The run ID.
	 *
	 * @return int[] The IDs that were found.
	 */
	protected function find_by_name( array $ids, string $run_id ): array {
		global $wpdb;

		$texts = array_filter( $this->get_texts( $ids ) );

		if ( ! $texts ) {
			return [];
		}

		$own_keys = $this->get_placeholders( self::OWN_KEYS );
		$images   = $this->get_images_of_run_sql();
		$run      = $this->get_images_of_run_args( $run_id );
		$found    = [];

		// Only posts made or changed since the images can have them.
		$posts      = "{$wpdb->posts} WHERE ( ID > %d OR post_modified_gmt >= %s ) AND ID NOT IN ( {$images} )";
		$posts_args = [ min( $ids ), $this->get_start( $run_id ), ...$run ];
		$locations  = [
			[ 'post_content', $posts, $posts_args ],
			[ 'post_excerpt', $posts, $posts_args ],
			[ 'comment_content', "{$wpdb->comments} WHERE 1 = %d", [ 1 ] ],
			[ 'description', "{$wpdb->term_taxonomy} WHERE 1 = %d", [ 1 ] ],
			[ 'meta_value', "{$wpdb->postmeta} WHERE meta_key NOT IN ( {$own_keys} ) AND post_id NOT IN ( {$images} )", [ ...self::OWN_KEYS, ...$run ] ],
			[ 'meta_value', "{$wpdb->termmeta} WHERE 1 = %d", [ 1 ] ],
			[ 'meta_value', "{$wpdb->usermeta} WHERE 1 = %d", [ 1 ] ],
			[ 'meta_value', "{$wpdb->commentmeta} WHERE 1 = %d", [ 1 ] ],
			[ 'option_value', "{$wpdb->options} WHERE option_name NOT LIKE %s", [ $this->contains( '_transient_' ) ] ],
		];

		// Finding the uploads folder first rules out nearly every row before the many comparisons. JSON escapes its slashes.
		$first    = [];
		$patterns = [];
		$matches  = [];

		foreach ( $texts as $id => $named_by ) {
			$folder       = dirname( (string) get_post_meta( $id, '_wp_attached_file', true ) );
			$folder       = $folder === '.' ? '' : $folder;
			$is_in_folder = $folder !== '' && str_contains( (string) wp_get_attachment_url( $id ), $folder );
			// A plugin can serve an image from somewhere else.
			$first          = array_merge( $first, $is_in_folder ? [ $folder, str_replace( '/', '\\/', $folder ), ...array_slice( $named_by, 1 ) ] : $named_by );
			$patterns       = array_merge( $patterns, $named_by );
			$matches[ $id ] = implode( ' OR ', array_fill( 0, count( $named_by ), '{column} LIKE CAST( %s AS BINARY )' ) );
		}

		$first   = array_values( array_unique( $first ) );
		$args_of = fn( array $values ): array => array_map( [ $this, 'contains' ], $values );
		$columns = implode( ', ', array_map( static fn( int $id, string $named ): string => "MAX( {$named} ) AS image_{$id}", array_keys( $matches ), $matches ) );
		$any     = implode( ' OR ', array_fill( 0, count( $first ), '{column} LIKE CAST( %s AS BINARY )' ) );

		foreach ( $locations as [ $column, $rows, $args ] ) {
			// Compared as bytes: with the collation of the table this takes many times longer.
			$query  = str_replace( '{column}', $column, "SELECT {$columns} FROM {$rows} AND ( {$any} )" );
			$result = $this->items->read( $query, [ ...$args_of( $patterns ), ...$args, ...$args_of( $first ) ] );

			foreach ( array_keys( $texts ) as $id ) {
				if ( ! empty( $result[0]->{"image_{$id}"} ) ) {
					$found[] = $id;
				}
			}
		}

		return $found;
	}

	/**
	 * Finds the images whose ID is in a meta field or an option.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]  $ids    Attachment IDs.
	 * @param string $run_id The run ID.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return int[] The IDs that were found.
	 */
	protected function find_by_id_in_meta( array $ids, string $run_id ): array {
		$held = [];

		foreach ( $this->get_sources( $run_id, false ) as [ $table, $row_id, $key, $value, $where, $args ] ) {
			[ $has_id, $id_args ] = $this->get_id_condition( $value, $ids );

			// Under a key that holds images, or under any key when the value can name what is inside it.
			$held = array_merge(
				$held,
				$this->read_ids(
					$ids,
					"SELECT {$row_id} AS row_id, {$key} AS name, {$value} AS value FROM {$table} WHERE {$row_id} > %d AND {$has_id}
						AND ( {$key} REGEXP %s OR {$value} LIKE CAST( %s AS BINARY ) OR {$value} LIKE CAST( %s AS BINARY ) ) AND {$where}",
					[ ...$id_args, self::IMAGE_KEYS, '%{%', '%=%', ...$args ]
				)
			);
		}

		return $held;
	}

	/**
	 * Finds the images the content or excerpt of posts shows without their file name, in a gallery or in the settings of
	 * a block.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]  $ids    Attachment IDs.
	 * @param string $run_id The run ID.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return int[] The IDs that were found.
	 */
	protected function find_by_id_in_content( array $ids, string $run_id ): array {
		global $wpdb;

		$parents = $this->get_parents( $ids );
		$held    = [];

		foreach ( [ 'post_content', 'post_excerpt' ] as $column ) {
			[ $has_id, $id_args ] = $this->get_id_condition( $column, $ids );

			// Only a post made or changed since the images can name them, but an older gallery can show what was uploaded to a post.
			$held = array_merge(
				$held,
				$this->read_ids(
					$ids,
					"SELECT ID AS row_id, '' AS name, {$column} AS value, ID AS post_id FROM {$wpdb->posts} WHERE ID > %d AND (
						( ( ID > %d OR post_modified_gmt >= %s ) AND {$has_id} )
						OR ( ( {$column} LIKE CAST( %s AS BINARY ) OR {$column} LIKE CAST( %s AS BINARY ) ) AND ( ID IN ( {$this->get_placeholders( [ 0, ...$parents ] )} ) OR {$has_id} ) )
					) AND ID NOT IN ( {$this->get_images_of_run_sql()} )",
					[ min( $ids ), $this->get_start( $run_id ), ...$id_args, '%[gallery%', '%[playlist%', 0, ...$parents, ...$id_args, ...$this->get_images_of_run_args( $run_id ) ]
				)
			);
		}

		return array_values( array_unique( $held ) );
	}

	/**
	 * Gets the posts images were uploaded to. A gallery can show all images of a post by naming only the post.
	 *
	 * @since 0.12.2
	 *
	 * @param int[] $ids Attachment IDs.
	 *
	 * @return int[] Post IDs.
	 */
	protected function get_parents( array $ids ): array {
		return array_values( array_unique( array_filter( array_map( 'wp_get_post_parent_id', $ids ) ) ) );
	}

	/**
	 * Reads the image IDs in stored values.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]             $ids   The IDs to look for.
	 * @param string            $query Selects `row_id`, `name`, `value` and for content `post_id`, see `read_rows()`.
	 * @param array<int|string> $args  The values of its other placeholders.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return int[] The IDs that were found.
	 */
	protected function read_ids( array $ids, string $query, array $args ): array {
		$held = [];

		foreach ( $this->read_rows( $query, $args ) as $row ) {
			$held = array_values( array_unique( array_merge( $held, array_intersect( $ids, $this->read_value( $row->value, $row->name, (int) ( $row->post_id ?? 0 ), $ids ) ) ) ) );
		}

		return $held;
	}

	/**
	 * Reads rows with values that can be long, so only a few are in memory at a time.
	 *
	 * @since 0.12.2
	 *
	 * @param string            $query Selects a `row_id`, with the one to start after as the first placeholder.
	 * @param array<int|string> $args  The values of the other placeholders.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return \Generator<object>
	 */
	protected function read_rows( string $query, array $args ): \Generator {
		$after = 0;

		do {
			$rows = $this->items->read( "{$query} ORDER BY row_id LIMIT 200", [ $after, ...$args ] );

			foreach ( $rows as $row ) {
				$after = (int) $row->row_id;
				yield $row;
			}
		} while ( $rows );
	}

	/**
	 * Reads the image IDs in a stored value, and the posts whose uploads it shows into `$shown_posts`.
	 *
	 * Values can be inside each other without end, by accident or because somebody wants to stop an undo. One that
	 * takes too much to read counts as using everything it has the number of: that deletes nothing by mistake.
	 *
	 * @since 0.12.2
	 *
	 * @param string $value   The value.
	 * @param string $key     The name it is stored under.
	 * @param int    $post_id The post it is the content of, or 0.
	 * @param int[]  $ids     The IDs of the images or posts to look for.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return int[]
	 */
	protected function read_value( string $value, string $key, int $post_id, array $ids ): array {
		// Values inside each other are read once more each time, and a long list has many texts that are read once.
		$this->budget      = 100000 + 10 * strlen( $value );
		$this->texts       = 2000 + 4 * ( substr_count( $value, '"' ) + substr_count( $value, "'" ) + substr_count( $value, '[' ) );
		$this->wanted      = array_flip( $ids );
		$this->shown_posts = [];

		try {
			return $this->get_ids_in( $value, $key, $post_id );
		} catch ( Value_Too_Complex $exception ) {
			// Anywhere, also next to other digits: the quotes in a block are stored as `\u0022`.
			$has_id            = static fn( int $id ): bool => $id > 0 && ( $id === $post_id || str_contains( $value, (string) $id ) );
			$this->shown_posts = array_values( array_filter( $ids, $has_id ) );

			// By its own number, or by that of the post it was uploaded to, for a gallery.
			return array_values( array_filter( $ids, static fn( int $id ): bool => $has_id( $id ) || $has_id( (int) wp_get_post_parent_id( $id ) ) ) );
		}
	}

	/**
	 * Gets the image IDs in a stored value: a number or a list with commas under a name that holds images, in an
	 * array or JSON at any depth, in blocks, in shortcodes or in the attributes of HTML.
	 *
	 * @since 0.12.2
	 *
	 * @param mixed  $value   The value.
	 * @param string $key     The names that lead to it, with slashes in between.
	 * @param int    $post_id Optional. The post the value is the content of.
	 *
	 * @throws Value_Too_Complex When finding out takes too much.
	 *
	 * @return int[]
	 */
	protected function get_ids_in( mixed $value, string $key, int $post_id = 0 ): array {
		// A long name is searched again for each value under it.
		$this->budget -= ( is_string( $value ) ? strlen( $value ) : 0 ) + max( 0, strlen( $key ) - 200 );

		if ( $this->budget < 0 ) {
			throw new Value_Too_Complex( 'The value has too many values inside each other.' );
		}

		if ( is_string( $value ) && is_serialized( $value ) ) {
			// Without classes, so reading a value never runs code.
			[ $strings, $structure ] = $this->split_serialized( $value );

			// References can make a short value endless, so one with them is not decoded. Nor is one PHP did not write.
			$data = preg_match( '/(?<![^;{])[RrSC]:/', $structure ) ? null : json_decode( (string) json_encode( @unserialize( $value, [ 'allowed_classes' => false ] ) ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.WP.AlternativeFunctions.json_encode_json_encode -- maybe_unserialize() creates objects, wp_json_encode() repairs what cannot be encoded, and a broken value is handled below.

			// The names of private properties have null bytes around them, and JSON leaves those properties out.
			if ( ! is_array( $data ) || str_contains( $value, "\0" ) ) {
				// It cannot be read in full, so any number in it can be an image, and each text in it is read on its own.
				$ids = array_merge( array_keys( array_intersect_key( $this->wanted, $this->get_numbers( $value ) ) ), $this->get_ids_in_text( $value, $post_id ) );

				foreach ( $strings as $text ) {
					$ids = array_merge( $ids, $this->get_ids_in( $text, $key, $post_id ) );
				}

				return $ids;
			}

			$value = $data;
		}

		if ( is_string( $value ) ) {
			$data  = json_decode( $value, true );
			$value = is_array( $data ) ? $data : $value;
		}

		if ( is_array( $value ) ) {
			$ids = [];

			foreach ( $value as $name => $child ) {
				$ids = array_merge( $ids, $this->get_ids_in( $child, "{$key}/{$name}" ) );
			}

			return $ids;
		}

		if ( ! is_int( $value ) && ! is_string( $value ) ) {
			return [];
		}

		if ( preg_match( '/^[\d,\s]+$/D', (string) $value ) ) {
			$holds_images = preg_match( '~' . self::IMAGE_KEYS . '|(?:^|/)(?:ids|include)(?:/|$)~i', $key ) && ! preg_match( '~(?:' . self::NUMBER_KEYS . ')$~i', $key );

			return $holds_images ? wp_parse_id_list( (string) $value ) : [];
		}

		return is_string( $value ) ? $this->get_ids_in_text( $value, $post_id ) : [];
	}

	/**
	 * Gets the whole numbers in a text.
	 *
	 * @since 0.12.2
	 *
	 * @param string $text The text.
	 *
	 * @return array<int, int> The numbers, as keys.
	 */
	protected function get_numbers( string $text ): array {
		return array_flip( array_map( 'intval', (array) preg_split( '/\D+/', $text ) ) );
	}

	/**
	 * Splits a serialized value into the texts in it, those in private properties included, and the rest.
	 *
	 * @since 0.12.2
	 *
	 * @param string $value The serialized value.
	 *
	 * @return array{0: string[], 1: string} The texts, and the value without them.
	 */
	protected function split_serialized( string $value ): array {
		$strings   = [];
		$structure = '';
		$offset    = 0;
		$length    = strlen( $value );

		while ( $offset < $length && preg_match( '/(?<![^;{])s:(\d++):"/', $value, $found, PREG_OFFSET_CAPTURE, $offset ) ) {
			$start      = $found[0][1] + strlen( $found[0][0] );
			$size       = (int) $found[1][0];
			$structure .= substr( $value, $offset, $start - $offset );
			$offset     = $start;

			// A text cannot be longer than what is left of the value.
			if ( $size <= $length - $start ) {
				$strings[] = substr( $value, $start, $size );
				$offset    = $start + $size;
			}
		}

		return [ $strings, $structure . substr( $value, $offset ) ];
	}

	/**
	 * Gets the image IDs in text with blocks, shortcodes or HTML.
	 *
	 * @since 0.12.2
	 *
	 * @param string $text    The text.
	 * @param int    $post_id The post it is the content of, or 0.
	 *
	 * @throws Value_Too_Complex When finding out takes too much.
	 *
	 * @return int[]
	 */
	protected function get_ids_in_text( string $text, int $post_id ): array {
		if ( strpbrk( $text, '[=:' ) === false ) {
			return [];
		}

		if ( --$this->texts < 0 ) {
			throw new Value_Too_Complex( 'The value has too many texts inside each other.' );
		}

		$ids = $this->get_ids_in_blocks( str_contains( $text, '<!-- wp:' ) ? parse_blocks( $text ) : [] );
		// After the last bracket no shortcode ends, so none of the open ones there is searched for its end.
		$closed    = substr( $text, 0, (int) strrpos( $text, ']' ) + 1 );
		$other_tag = '\[(?!(?:gallery|playlist)(?![\w-]))([\w-]++)';
		// With a bracket in an attribute, and after text in brackets that is not a shortcode.
		$shortcodes = array_merge( $this->match_all( "/{$other_tag}([^\]]*+)\]/", $closed ), $this->match_all( "/{$other_tag}([^\[\]]*+)\]/", $closed ) );
		// A list ends before a number that starts the next name, such as `2x_image`.
		$attributes = $this->match_all( '/(?<![\w-])([\w-]++)"?\s*+[=:]\s*+["\'\[\s]*+(\d++(?![\w-])(?:[\s"\',]++\d++(?![\w-]))*+)/', $text );

		foreach ( $attributes as [ , $name, $list ] ) {
			$ids = array_merge( $ids, $this->get_ids_in( str_replace( [ '"', "'" ], '', $list ), $name ) );
		}

		// The name of a shortcode or a block says what is in it.
		foreach ( $shortcodes as [ , $tag, $inside ] ) {
			$ids = array_merge( $ids, $this->get_ids_in( $this->get_attributes( $inside ), $tag ) );
		}

		$galleries = [];

		foreach ( $this->match_all( '/\[(?:gallery|playlist)(?![\w-])([^\]]*+)\]/', $closed ) as [ , $inside ] ) {
			$attributes = $this->get_attributes( $inside );
			$named      = wp_parse_id_list( ( $attributes['ids'] ?? '' ) . ',' . ( $attributes['include'] ?? '' ) );
			$ids        = array_merge( $ids, $named, $this->get_ids_in( $attributes, '' ) );

			// It shows everything uploaded to a post, unless it names the images.
			if ( ! array_filter( $named ) ) {
				$galleries[ (int) ( $attributes['id'] ?? $post_id ) ][ $attributes['exclude'] ?? '' ] = true;
			}
		}

		foreach ( $galleries as $shown_post => $excludes ) {
			$uploads = $this->get_uploads_of( $shown_post );

			foreach ( array_keys( $excludes ) as $exclude ) {
				$shown = array_diff( $uploads, wp_parse_id_list( (string) $exclude ) );
				$ids   = array_merge( $ids, $shown );

				if ( $shown ) {
					$this->shown_posts[] = $shown_post;
				}
			}
		}

		return $ids;
	}

	/**
	 * Reads the attributes of a shortcode.
	 *
	 * @since 0.12.2
	 *
	 * @param string $inside What is between its name and the closing bracket.
	 *
	 * @return array<int|string, string>
	 */
	protected function get_attributes( string $inside ): array {
		return (array) shortcode_parse_atts( rtrim( $inside, " \n\r\t/" ) );
	}

	/**
	 * Gets the image IDs in the attributes of blocks, those inside other blocks included.
	 *
	 * @since 0.12.2
	 *
	 * @param array[] $blocks Parsed blocks.
	 *
	 * @throws Run_Query_Failed  When the database could not answer.
	 * @throws Value_Too_Complex When finding out takes too much.
	 *
	 * @return int[]
	 */
	protected function get_ids_in_blocks( array $blocks ): array {
		$ids = [];

		foreach ( $blocks as $block ) {
			$ids = array_merge(
				$ids,
				$this->get_ids_in( $block['attrs'], (string) $block['blockName'] ),
				$this->get_ids_in_blocks( $block['innerBlocks'] )
			);
		}

		return $ids;
	}

	/**
	 * Gets the IDs of what was uploaded to a post.
	 *
	 * @since 0.12.2
	 *
	 * @param int $post_id Post ID.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return int[]
	 */
	protected function get_uploads_of( int $post_id ): array {
		global $wpdb;

		$rows = $post_id ? $this->items->read( "SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'attachment'", [ $post_id ] ) : [];

		return array_map( 'intval', array_column( $rows, 'ID' ) );
	}

	/**
	 * Finds every match of a pattern, and makes sure that all of the text was searched.
	 *
	 * @since 0.12.2
	 *
	 * @param string $pattern The pattern.
	 * @param string $text    The text.
	 *
	 * @throws Value_Too_Complex When PHP gave up on the text.
	 *
	 * @return array<int, string[]>
	 */
	protected function match_all( string $pattern, string $text ): array {
		if ( preg_match_all( $pattern, $text, $matches, PREG_SET_ORDER ) === false ) {
			throw new Value_Too_Complex( 'PHP gave up on searching the value.' );
		}

		return $matches;
	}

	/**
	 * Gets the SQL condition for a column that can have the ID of an image, or of a post it was uploaded to, in it,
	 * also as part of a longer number.
	 *
	 * Not a regular expression: MySQL stops with an error when one takes long, which long content makes it do.
	 *
	 * @since 0.12.2
	 *
	 * @param string $column The column.
	 * @param int[]  $ids    Attachment IDs.
	 *
	 * @return array{0: string, 1: string[]} The condition, and the values of its placeholders.
	 */
	protected function get_id_condition( string $column, array $ids ): array {
		$parents = $this->get_parents( $ids );
		$like    = "{$column} LIKE CAST( %s AS BINARY )";
		$any     = static fn( array $of ): string => implode( ' OR ', array_fill( 0, count( $of ), $like ) );

		// The digits all images start with rule out most rows in one comparison.
		$condition = "( {$like} AND ( {$any( $ids )} ) )" . ( $parents ? " OR ( ( {$column} LIKE '%%[gallery%%' OR {$column} LIKE '%%[playlist%%' ) AND ( {$any( $parents )} ) )" : '' );

		return [
			"( {$condition} )",
			array_map( [ $this, 'contains' ], array_map( 'strval', [ $this->get_common_start( $ids ), ...array_values( $ids ), ...$parents ] ) ),
		];
	}

	/**
	 * Gets the query for the IDs of the images of a run. Its placeholders take `get_images_of_run_args()`.
	 *
	 * @since 0.12.2
	 *
	 * @return string
	 */
	protected function get_images_of_run_sql(): string {
		global $wpdb;

		return "SELECT run.post_id FROM {$wpdb->postmeta} run INNER JOIN {$wpdb->posts} image ON image.ID = run.post_id AND image.post_type = 'attachment'
			INNER JOIN {$wpdb->postmeta} flag ON flag.post_id = run.post_id AND flag.meta_key = %s AND flag.meta_value = '1' WHERE run.meta_key = %s AND run.meta_value = %s";
	}

	/**
	 * Gets the values for the placeholders of `get_images_of_run_sql()`.
	 *
	 * @since 0.12.2
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return string[]
	 */
	protected function get_images_of_run_args( string $run_id ): array {
		return [ Attachment::get_flag(), Abstract_Module::RUN_ID_META_KEY, strtolower( $run_id ) ];
	}

	/**
	 * Gets the texts that name images: the part of the file name every size has, and the address when a plugin
	 * serves the file under one without that name.
	 *
	 * @since 0.12.2
	 *
	 * @param int[] $ids Attachment IDs.
	 *
	 * @return array<int, string[]> Texts keyed by attachment ID, none for one without a file or an address.
	 */
	protected function get_texts( array $ids ): array {
		$texts = [];

		foreach ( $ids as $id ) {
			$file = pathinfo( (string) get_post_meta( $id, '_wp_attached_file', true ), PATHINFO_FILENAME );
			$name = (string) preg_replace( '/(?:-(?:scaled|rotated|e\d+))+$/D', '', $file );
			$url  = (string) wp_get_attachment_url( $id );

			$texts[ $id ] = $name === '' ? [] : [ $name ];

			if ( $url !== '' && ( $name === '' || ! str_contains( $url, $name ) ) ) {
				// JSON escapes the slashes.
				array_push( $texts[ $id ], $url, str_replace( '/', '\\/', $url ) );
			}
		}

		return $texts;
	}

	/**
	 * Gets the first digits all IDs have in common. A value without them has none of the IDs.
	 *
	 * @since 0.12.2
	 *
	 * @param int[] $ids IDs.
	 *
	 * @return string The digits, empty when there are none.
	 */
	protected function get_common_start( array $ids ): string {
		$ids = array_map( 'strval', $ids );
		sort( $ids, SORT_STRING );

		$first = $ids[0];
		$last  = (string) end( $ids );

		return substr( $first, 0, strspn( $first ^ $last, "\0" ) );
	}

	/**
	 * Builds the LIKE pattern for text that can be anywhere in a value.
	 *
	 * @since 0.12.2
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	protected function contains( string $text ): string {
		global $wpdb;

		return '%' . $wpdb->esc_like( $text ) . '%';
	}

	/**
	 * Gets when a run started, the way WordPress stores dates.
	 *
	 * @since 0.12.2
	 *
	 * @param string $run_id The run ID.
	 *
	 * @return string Date and time in GMT.
	 */
	protected function get_start( string $run_id ): string {
		return gmdate( 'Y-m-d H:i:s', intdiv( (int) UUID::timestamp_ms( $run_id ), 1000 ) );
	}

	/**
	 * Gets one text placeholder per value, for an IN list.
	 *
	 * @since 0.12.2
	 *
	 * @param array $values The values.
	 *
	 * @return string
	 */
	protected function get_placeholders( array $values ): string {
		return implode( ', ', array_fill( 0, count( $values ), '%s' ) );
	}
}
