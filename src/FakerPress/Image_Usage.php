<?php
/**
 * Finds which images of a run the site uses.
 *
 * @package FakerPress
 */

namespace FakerPress;

use FakerPress\Exceptions\Run_Query_Failed;
use FakerPress\Module\Abstract_Module;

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
					$this->find_by_id_in_content( $ids, $run_id )
				)
			)
		);
	}

	/**
	 * Finds which images of a run have other images of it in their meta, where a meta rule can store them.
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

		$values = array_combine( $ids, $ids );

		foreach ( $ids as $id ) {
			$url = wp_get_attachment_url( $id );

			if ( $url ) {
				$values[ $url ] = $id;
			}
		}

		$rows    = $this->items->read(
			"SELECT held.post_id AS holder, held.meta_value AS value FROM {$wpdb->postmeta} held
				WHERE held.post_id IN ( {$this->get_images_of_run_sql()} ) AND held.meta_value IN ( {$this->get_placeholders( $values )} )",
			[ Abstract_Module::RUN_ID_META_KEY, strtolower( $run_id ), ...array_map( 'strval', array_keys( $values ) ) ]
		);
		$holders = [];

		foreach ( $rows as $row ) {
			// The database compares text more loosely than PHP does.
			$image = $values[ $row->value ] ?? null;

			if ( $image && $image !== (int) $row->holder ) {
				$holders[ $image ][] = (int) $row->holder;
			}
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
		$run      = [ Abstract_Module::RUN_ID_META_KEY, strtolower( $run_id ) ];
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

		$own_keys = $this->get_placeholders( self::OWN_KEYS );
		$rows     = $this->items->read(
			"SELECT DISTINCT meta_key AS name, meta_value AS value FROM {$wpdb->postmeta}
				WHERE meta_key NOT IN ( {$own_keys} ) AND {$has_id} AND meta_key REGEXP %s AND post_id NOT IN ( {$this->get_images_of_run_sql()} )",
			[ ...self::OWN_KEYS, ...$id_args, self::IMAGE_KEYS, Abstract_Module::RUN_ID_META_KEY, strtolower( $run_id ) ]
		);

		foreach ( [ $wpdb->termmeta, $wpdb->usermeta, $wpdb->commentmeta ] as $table ) {
			$rows = array_merge( $rows, $this->items->read( "SELECT DISTINCT meta_key AS name, meta_value AS value FROM {$table} WHERE {$has_id} AND meta_key REGEXP %s", [ ...$id_args, self::IMAGE_KEYS ] ) );
		}

		[ $has_id, $id_args ] = $this->get_id_condition( 'option_value', $ids );

		$rows = array_merge( $rows, $this->items->read( "SELECT option_name AS name, option_value AS value FROM {$wpdb->options} WHERE option_name REGEXP %s AND {$has_id}", [ '^(widget_|theme_mods_|options_|site_logo$|site_icon$)', ...$id_args ] ) );
		$held = [];

		foreach ( $rows as $row ) {
			$held = array_merge( $held, $this->get_ids_in( $row->value, $row->name ) );
		}

		return array_intersect( $ids, $held );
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

		$held  = [];
		$after = 0;

		// Content can be long, so only a few posts are in memory at a time.
		do {
			$rows = $this->items->read(
				"SELECT ID, post_content AS value FROM {$wpdb->posts} WHERE ID > %d AND ( ID > %d OR post_modified_gmt >= %s )
					AND {$has_id} AND ( post_content LIKE CAST( %s AS BINARY ) OR post_content LIKE CAST( %s AS BINARY ) ) ORDER BY ID LIMIT 200",
				[ $after, min( $ids ), $this->get_start( $run_id ), ...$id_args, '%[%=%]%', '%<!-- wp:%{%' ]
			);

			foreach ( $rows as $row ) {
				$held  = array_merge( $held, array_intersect( $ids, $this->get_ids_in( $row->value, '' ) ) );
				$after = (int) $row->ID;
			}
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
	 * @return int[]
	 */
	protected function get_ids_in( $value, string $key ): array {
		if ( is_string( $value ) ) {
			// Without classes, so reading a value never runs code.
			$data  = is_serialized( $value ) ? @unserialize( $value, [ 'allowed_classes' => false ] ) : json_decode( $value, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- A broken value has no IDs, and maybe_unserialize() creates objects.
			$value = is_array( $data ) || is_object( $data ) ? $data : $value;
		}

		if ( is_array( $value ) || is_object( $value ) ) {
			$ids = [];

			foreach ( (array) $value as $name => $child ) {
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

		preg_match_all( '/(?<![\w-])(?:ids|include|[\w-]*(?:' . self::IMAGE_KEYS . ')[\w-]*)"?\s*[=:]\s*["\'\[\s]*(\d[\d,\s]*)/i', (string) $value, $lists );

		return wp_parse_id_list( implode( ',', $lists[1] ) );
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
	 * Gets the query for the IDs of the images of a run, with placeholders for the meta key and the run ID.
	 *
	 * @since 0.12.2
	 *
	 * @return string
	 */
	protected function get_images_of_run_sql(): string {
		global $wpdb;

		return "SELECT run.post_id FROM {$wpdb->postmeta} run INNER JOIN {$wpdb->posts} image ON image.ID = run.post_id AND image.post_type = 'attachment' WHERE run.meta_key = %s AND run.meta_value = %s";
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
