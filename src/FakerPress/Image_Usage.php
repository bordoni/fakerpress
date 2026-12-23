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
	protected const IMAGE_KEYS = 'image|img|photo|picture|thumb|gallery|logo|icon|avatar|banner|cover|hero|background|poster|media|attachment|slide';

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
	 * Finds which images of a run are used by something that is not an image of the same run.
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
					$this->find_in_galleries( $ids, $run_id )
				)
			)
		);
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

		$own_keys  = $this->get_placeholders( self::OWN_KEYS );
		$found     = [];
		$locations = [
			// Only posts made or changed since the images can have them.
			[ 'post_content', "{$wpdb->posts} WHERE ( ID > %d OR post_modified_gmt >= %s )", [ min( $ids ), $this->get_start( $run_id ) ] ],
			[ 'meta_value', "{$wpdb->postmeta} WHERE meta_key NOT IN ( {$own_keys} )", self::OWN_KEYS ],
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
	 * Finds the images whose ID is in a meta field that holds images, alone or in a list.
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

		$any_id   = '(^|[^0-9])(' . implode( '|', $ids ) . ')([^0-9]|$)';
		$own_keys = $this->get_placeholders( self::OWN_KEYS );
		$digits   = $this->contains( $this->get_common_start( $ids ) );
		$rows     = $this->items->read(
			"SELECT DISTINCT held.meta_value AS value FROM {$wpdb->postmeta} held
				INNER JOIN {$wpdb->posts} holder ON holder.ID = held.post_id
				LEFT JOIN {$wpdb->postmeta} run ON run.post_id = held.post_id AND run.meta_key = %s AND run.meta_value = %s
				WHERE ( run.meta_id IS NULL OR holder.post_type <> 'attachment' ) AND held.meta_key NOT IN ( {$own_keys} )
				AND held.meta_value LIKE CAST( %s AS BINARY ) AND held.meta_key REGEXP %s AND held.meta_value REGEXP %s",
			[ Abstract_Module::RUN_ID_META_KEY, strtolower( $run_id ), ...self::OWN_KEYS, $digits, self::IMAGE_KEYS, $any_id ]
		);

		foreach ( [ $wpdb->termmeta, $wpdb->usermeta, $wpdb->commentmeta ] as $table ) {
			$rows = array_merge( $rows, $this->items->read( "SELECT DISTINCT meta_value AS value FROM {$table} WHERE meta_value LIKE CAST( %s AS BINARY ) AND meta_key REGEXP %s AND meta_value REGEXP %s", [ $digits, self::IMAGE_KEYS, $any_id ] ) );
		}

		$rows = array_merge( $rows, $this->items->read( "SELECT option_value AS value FROM {$wpdb->options} WHERE option_name = 'widget_media_gallery' AND option_value REGEXP %s", [ $any_id ] ) );

		$held = [];

		foreach ( $rows as $row ) {
			$held = array_merge( $held, $this->get_ids_in( (string) $row->value ) );
		}

		return array_intersect( $ids, $held );
	}

	/**
	 * Finds the images in the galleries and playlists of posts, which can list their images by ID only.
	 *
	 * @since 0.12.2
	 *
	 * @param int[]  $ids    Attachment IDs.
	 * @param string $run_id The run ID.
	 *
	 * @return int[] The IDs that were found.
	 */
	protected function find_in_galleries( array $ids, string $run_id ): array {
		global $wpdb;

		$rows = $this->items->read(
			"SELECT post_content AS value FROM {$wpdb->posts} WHERE ( ID > %d OR post_modified_gmt >= %s ) AND post_content REGEXP %s",
			[ min( $ids ), $this->get_start( $run_id ), '(ids|include)"?[=:]["\'\[ ]*[0-9, ]*(' . implode( '|', $ids ) . ')([^0-9]|$)' ]
		);
		$held = [];

		foreach ( $rows as $row ) {
			preg_match_all( '/\b(?:ids|include)"?[=:]["\'\[ ]*([\d, ]+)/', (string) $row->value, $lists );
			$held = array_merge( $held, wp_parse_id_list( implode( ',', $lists[1] ) ) );
		}

		return array_intersect( $ids, $held );
	}

	/**
	 * Gets the IDs a meta value holds: a number, a list with commas, or either inside an array or JSON.
	 *
	 * @since 0.12.2
	 *
	 * @param string $value The stored value.
	 *
	 * @return int[]
	 */
	protected function get_ids_in( string $value ): array {
		$ids  = [];
		$data = maybe_unserialize( $value );
		$data = is_string( $data ) ? ( json_decode( $data, true ) ?? $data ) : $data;
		$data = is_array( $data ) ? $data : [ $data ];

		array_walk_recursive(
			$data,
			static function ( $leaf ) use ( &$ids ): void {
				if ( ( is_int( $leaf ) || is_string( $leaf ) ) && preg_match( '/^[\d, ]+$/D', (string) $leaf ) ) {
					$ids = array_merge( $ids, wp_parse_id_list( (string) $leaf ) );
				}
			}
		);

		return $ids;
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
