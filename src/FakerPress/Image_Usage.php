<?php
/**
 * Finds which images of a run the site uses.
 *
 * @package FakerPress
 */

namespace FakerPress;

use FakerPress\Exceptions\Run_Query_Failed;
use FakerPress\Module\Abstract_Module;
use FakerPress\Module\Attachment;

defined( 'ABSPATH' ) || exit;

/**
 * Finds which images of a run something else on the site refers to.
 *
 * An image can be named by its file, in content, meta and options, or by its ID. A number is only taken for an
 * image ID where it is one: in a gallery, and in meta whose key says it holds an image.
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
	 * Matches the end of the keys that hold a number about an image instead of its ID, such as `logo_width`.
	 *
	 * @since 0.12.2
	 *
	 * @var string
	 */
	protected const NUMBER_KEYS = 'width|height|size|crop|count|columns|_w|_h|_x|_y';

	/**
	 * The meta in which an attachment records its own files.
	 *
	 * @since 0.12.2
	 *
	 * @var string[]
	 */
	protected const OWN_KEYS = [ '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes' ];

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
					$this->find_by_id_in_content( $ids, $run_id ),
					$this->find_in_gallery_of_parent( $ids )
				)
			)
		);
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
		global $wpdb;

		$holders = [];
		$seen    = $ids;

		while ( $ids ) {
			$names = [];

			foreach ( $ids as $id ) {
				$name = $this->get_name_all_sizes_share( (string) get_post_meta( $id, '_wp_attached_file', true ) );

				if ( $name !== '' ) {
					$names[ $id ] = $name;
				}
			}

			$is_id    = "meta_value IN ( {$this->get_placeholders( $ids )} )";
			$patterns = array_map( [ $this, 'contains' ], array_values( $names ) );
			$by_name  = static fn( string $column ): string => $names ? implode( ' OR ', array_fill( 0, count( $names ), "{$column} LIKE CAST( %s AS BINARY )" ) ) : '1 = 0';
			$run      = $this->get_images_of_run_args( $run_id );
			$rows     = array_merge(
				$this->items->read(
					"SELECT post_id AS holder, meta_value AS value FROM {$wpdb->postmeta}
						WHERE post_id IN ( {$this->get_images_of_run_sql()} ) AND meta_key NOT IN ( {$this->get_placeholders( self::OWN_KEYS )} )
						AND ( {$is_id} OR {$by_name( 'meta_value' )} )",
					[ ...$run, ...self::OWN_KEYS, ...array_map( 'strval', $ids ), ...$patterns ]
				),
				$this->items->read(
					"SELECT ID AS holder, CONCAT( post_content, ' ', post_excerpt ) AS value FROM {$wpdb->posts}
						WHERE ID IN ( {$this->get_images_of_run_sql()} ) AND ( {$by_name( 'post_content' )} OR {$by_name( 'post_excerpt' )} )",
					[ ...$run, ...$patterns, ...$patterns ]
				)
			);
			$found    = [];

			foreach ( $rows as $row ) {
				$holder = (int) $row->holder;

				foreach ( $ids as $id ) {
					$is_held = $row->value === (string) $id || ( isset( $names[ $id ] ) && str_contains( $row->value, $names[ $id ] ) );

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
	 * Finds the images in the meta of what is left of the run. A meta rule can store an image under any key.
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

		return array_intersect( $ids, array_map( 'intval', $found ) );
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

		$names   = [];
		$folders = [];

		foreach ( $ids as $id ) {
			$file = (string) get_post_meta( $id, '_wp_attached_file', true );
			$name = $this->get_name_all_sizes_share( $file );

			if ( $name !== '' ) {
				$names[ $id ]                = $this->contains( $name );
				$folders[ dirname( $file ) ] = true;
			}
		}

		if ( ! $names ) {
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
		$in_folder = [];

		foreach ( isset( $folders['.'] ) ? [ '' ] : array_keys( $folders ) as $folder ) {
			$in_folder[] = $this->contains( $folder );
			$in_folder[] = $this->contains( str_replace( '/', '\\/', $folder ) );
		}

		foreach ( $locations as [ $column, $rows, $args ] ) {
			// Compared as bytes: with the collation of the table this takes many times longer.
			$matches = implode( ', ', array_map( static fn( int $id ): string => "MAX( {$column} LIKE CAST( %s AS BINARY ) ) AS image_{$id}", array_keys( $names ) ) );
			$folder  = implode( ' OR ', array_fill( 0, count( $in_folder ), "{$column} LIKE CAST( %s AS BINARY )" ) );
			$result  = $this->items->read( "SELECT {$matches} FROM {$rows} AND ( {$folder} )", [ ...array_values( $names ), ...$args, ...$in_folder ] );

			foreach ( array_keys( $names ) as $id ) {
				if ( ! empty( $result[0]->{"image_{$id}"} ) ) {
					$found[] = $id;
				}
			}
		}

		return $found;
	}

	/**
	 * Finds the images whose ID is in a meta field or an option that holds images, alone or in a list.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]  $ids    Attachment IDs.
	 * @param string $run_id The run ID.
	 *
	 * @return int[] The IDs that were found.
	 */
	protected function find_by_id_in_meta( array $ids, string $run_id ): array {
		global $wpdb;

		[ $has_id, $id_args ] = $this->get_id_condition( 'meta_value', $ids );

		// Under a key that holds images, or under any key when the value can have such a key inside.
		$condition = "{$has_id} AND ( meta_key REGEXP %s OR meta_value LIKE CAST( %s AS BINARY ) )";
		$args      = [ ...$id_args, self::IMAGE_KEYS, '%{%' ];
		$own_keys  = $this->get_placeholders( self::OWN_KEYS );
		$held      = array_merge(
			$this->read_ids(
				$ids,
				"SELECT meta_id AS row_id, meta_key AS name, meta_value AS value FROM {$wpdb->postmeta}
					WHERE meta_id > %d AND meta_key NOT IN ( {$own_keys} ) AND {$condition} AND post_id NOT IN ( {$this->get_images_of_run_sql()} )",
				[ ...self::OWN_KEYS, ...$args, ...$this->get_images_of_run_args( $run_id ) ]
			),
			$this->read_ids( $ids, "SELECT meta_id AS row_id, meta_key AS name, meta_value AS value FROM {$wpdb->termmeta} WHERE meta_id > %d AND {$condition}", $args ),
			$this->read_ids( $ids, "SELECT umeta_id AS row_id, meta_key AS name, meta_value AS value FROM {$wpdb->usermeta} WHERE umeta_id > %d AND {$condition}", $args ),
			$this->read_ids( $ids, "SELECT meta_id AS row_id, meta_key AS name, meta_value AS value FROM {$wpdb->commentmeta} WHERE meta_id > %d AND {$condition}", $args )
		);

		[ $has_id, $id_args ] = $this->get_id_condition( 'option_value', $ids );

		return array_merge(
			$held,
			$this->read_ids(
				$ids,
				"SELECT option_id AS row_id, option_name AS name, option_value AS value FROM {$wpdb->options}
					WHERE option_id > %d AND option_name NOT LIKE %s AND ( option_name REGEXP %s OR option_value LIKE CAST( %s AS BINARY ) ) AND {$has_id}",
				[ $this->contains( '_transient_' ), self::IMAGE_KEYS, '%{%', ...$id_args ]
			)
		);
	}

	/**
	 * Finds the images the content of posts names by ID only, in a gallery or in the settings of a block.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]  $ids    Attachment IDs.
	 * @param string $run_id The run ID.
	 *
	 * @return int[] The IDs that were found.
	 */
	protected function find_by_id_in_content( array $ids, string $run_id ): array {
		global $wpdb;

		[ $has_id, $id_args ] = $this->get_id_condition( 'post_content', $ids );

		return $this->read_ids(
			$ids,
			"SELECT ID AS row_id, '' AS name, post_content AS value FROM {$wpdb->posts} WHERE ID > %d AND ( ID > %d OR post_modified_gmt >= %s )
				AND {$has_id} AND ( post_content LIKE CAST( %s AS BINARY ) OR post_content LIKE CAST( %s AS BINARY ) )",
			[ min( $ids ), $this->get_start( $run_id ), ...$id_args, '%[%=%]%', '%<!-- wp:%{%' ]
		);
	}

	/**
	 * Finds the images uploaded to a post whose gallery shows all of them, in that post or in one that names it.
	 *
	 * @since 0.12.2
	 *
	 * @param int[] $ids Attachment IDs.
	 *
	 * @throws Run_Query_Failed When the database could not answer.
	 *
	 * @return int[] The IDs that were found.
	 */
	protected function find_in_gallery_of_parent( array $ids ): array {
		global $wpdb;

		$rows    = $this->items->read( "SELECT ID, post_parent FROM {$wpdb->posts} WHERE post_parent > 0 AND ID IN ( {$this->get_placeholders( $ids )} )", $ids );
		$parents = array_map( 'intval', array_column( $rows, 'post_parent', 'ID' ) );

		if ( ! $parents ) {
			return [];
		}

		$names_parent = implode( ' OR ', array_fill( 0, count( $parents ), 'post_content LIKE %s' ) );
		$posts        = $this->items->read(
			"SELECT ID, post_content AS value FROM {$wpdb->posts} WHERE ( post_content LIKE %s OR post_content LIKE %s )
				AND ( ID IN ( {$this->get_placeholders( $parents )} ) OR {$names_parent} )",
			[ '%[gallery%', '%[playlist%', ...array_values( $parents ), ...array_map( [ $this, 'contains' ], array_map( 'strval', array_values( $parents ) ) ) ]
		);
		$shown        = [];

		foreach ( $posts as $post ) {
			$shown[] = (int) $post->ID;
			preg_match_all( '/\[(?:gallery|playlist)\s[^\]]*?\bid\s*=\s*["\']?(\d+)/', $post->value, $named );
			$shown = array_merge( $shown, array_map( 'intval', $named[1] ) );
		}

		return array_keys( array_intersect( $parents, $shown ) );
	}

	/**
	 * Reads the image IDs in stored values. Values can be long, so only a few are in memory at a time.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]             $ids   The IDs to look for.
	 * @param string            $query Selects `row_id`, `name` and `value`, with the `row_id` to start after as the first placeholder.
	 * @param array<int|string> $args  The values of the other placeholders.
	 *
	 * @return int[] The IDs that were found.
	 */
	protected function read_ids( array $ids, string $query, array $args ): array {
		$held  = [];
		$after = 0;

		do {
			$rows = $this->items->read( "{$query} ORDER BY row_id LIMIT 200", [ $after, ...$args ] );

			foreach ( $rows as $row ) {
				$held  = array_merge( $held, array_intersect( $ids, $this->get_ids_in( $row->value, $row->name ) ) );
				$after = (int) $row->row_id;
			}

			$held = array_unique( $held );
		} while ( $rows );

		return $held;
	}

	/**
	 * Gets the image IDs in a stored value: a number or a list with commas under a key that holds images, in an
	 * array or JSON at any depth, or in the attributes of a shortcode or a block.
	 *
	 * @since 0.12.2
	 *
	 * @param mixed  $value The value.
	 * @param string $key   The keys that lead to it, with slashes in between.
	 *
	 * @throws Run_Query_Failed When the value could not be searched.
	 *
	 * @return int[]
	 */
	protected function get_ids_in( mixed $value, string $key ): array {
		if ( is_string( $value ) && is_serialized( $value ) ) {
			// Without classes, so reading a value never runs code. JSON has no references, so it cannot be endless.
			$data = json_decode( (string) json_encode( @unserialize( $value, [ 'allowed_classes' => false ] ) ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.WP.AlternativeFunctions.json_encode_json_encode -- maybe_unserialize() creates objects, wp_json_encode() follows a value inside itself, and a broken value is handled below.

			if ( ! is_array( $data ) ) {
				// It cannot be read, so any number in it can be an image.
				return wp_parse_id_list( preg_replace( '/\D+/', ',', $value ) );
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
			$holds_images = preg_match( '~' . self::IMAGE_KEYS . '|/ids(?:/|$)~i', $key ) && ! preg_match( '~(?:' . self::NUMBER_KEYS . ')$~i', $key );

			return $holds_images ? wp_parse_id_list( (string) $value ) : [];
		}

		if ( is_int( $value ) ) {
			return [];
		}

		$ids = $this->get_ids_in_blocks( str_contains( $value, '<!-- wp:' ) ? parse_blocks( $value ) : [] );

		// Each name is matched whole and never again, or a long word would make this take forever.
		if ( preg_match_all( '/(?<![\w-])([\w-]++)"?\s*+[=:]\s*+["\'\[\s]*+(\d[\d,\s"\']*+)/', $value, $matches, PREG_SET_ORDER ) === false ) {
			throw new Run_Query_Failed( __( 'Some content is too long to tell which images it uses.', 'fakerpress' ) );
		}

		foreach ( $matches as [ , $name, $list ] ) {
			if ( preg_match( '~^(?:ids|include)$|' . self::IMAGE_KEYS . '~i', $name ) ) {
				$ids = array_merge( $ids, wp_parse_id_list( str_replace( [ '"', "'" ], '', $list ) ) );
			}
		}

		return $ids;
	}

	/**
	 * Gets the image IDs in the attributes of blocks, those inside other blocks included.
	 *
	 * @since 0.12.2
	 *
	 * @param array[] $blocks Parsed blocks.
	 *
	 * @throws Run_Query_Failed When a value could not be searched.
	 *
	 * @return int[]
	 */
	protected function get_ids_in_blocks( array $blocks ): array {
		$ids = [];

		foreach ( $blocks as $block ) {
			$ids = array_merge( $ids, $this->get_ids_in( $block['attrs'], '' ), $this->get_ids_in_blocks( $block['innerBlocks'] ) );
		}

		return $ids;
	}

	/**
	 * Gets the SQL condition for a column that can have one of some IDs in it, also as part of a longer number.
	 *
	 * Not a regular expression: MySQL stops with an error when one takes long, which long content makes it do.
	 *
	 * @since 0.12.2
	 *
	 * @param string $column The column.
	 * @param int[]  $ids    IDs.
	 *
	 * @return array{0: string, 1: string[]} The condition, and the values of its placeholders.
	 */
	protected function get_id_condition( string $column, array $ids ): array {
		$like = "{$column} LIKE CAST( %s AS BINARY )";
		$any  = implode( ' OR ', array_fill( 0, count( $ids ), $like ) );

		// The digits all of them start with rule out most rows in one comparison.
		return [
			"{$like} AND ( {$any} )",
			array_map( [ $this, 'contains' ], [ $this->get_common_start( $ids ), ...array_map( 'strval', array_values( $ids ) ) ] ),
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
	 * Gets the part of the file name that every size of an image has.
	 *
	 * @since 0.12.2
	 *
	 * @param string $file The file the attachment records.
	 *
	 * @return string The name without its extension, empty when the attachment has no file.
	 */
	protected function get_name_all_sizes_share( string $file ): string {
		return (string) preg_replace( '/(?:-(?:scaled|rotated|e\d+))+$/D', '', pathinfo( $file, PATHINFO_FILENAME ) );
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
