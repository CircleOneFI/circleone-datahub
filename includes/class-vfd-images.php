<?php

/**
 * DataHub images in the media library.
 *
 * Each image is downloaded once and recognised later by its original URL
 * (attachment meta `_vfd_source_url`). The cover photo becomes the featured
 * image and the others the gallery, in DataHub order, on every language
 * version. Images a product no longer has are deleted unless another kohde
 * still uses them. A failed download is logged and skipped: it never stops
 * the sync.
 *
 * With Polylang's media translation an image has one media library row per
 * language. The downloaded row carries `_vfd_source_url` and is the
 * original; its language versions are made here, belong to the plugin like
 * the original and are deleted with it. Each language version of a kohde
 * points to the row of its own language (in_language()).
 *
 * Alt texts: an alt text written on the site wins. What DataHub last gave
 * is kept in `_vfd_alt`, and the alt text of an image is written only when
 * it is empty or still that value. An image of a kohde without an alt text
 * is described to readers by the kohde (fallback_alt()); that text is
 * never stored.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Images {

	public const META_SOURCE_URL = '_vfd_source_url';
	public const META_COPYRIGHT  = 'vfd_copyright';

	/** Hosts images are downloaded from, over https: DataHub's image service. The filter `vfd_image_hosts` can add hosts. */
	public const IMAGE_HOSTS = array( 'cdn-datahub.visitfinland.com' );
	/** The alt text DataHub last gave for the image, on the original. */
	public const META_ALT = '_vfd_alt';

	private const ALT_KEY = '_wp_attachment_image_alt';

	/** The plugin itself is reading the stored alt text: no fallback. */
	private static bool $reading_alt = false;

	public static function register(): void {
		add_filter( 'get_post_metadata', array( self::class, 'fallback_alt' ), 10, 4 );
	}

	/**
	 * Bring the images of a product's language versions in line with DataHub.
	 *
	 * @param array<string, int> $group lang => post id
	 * @return array{downloads: int, failed: int, deleted: int}
	 */
	public static function sync( array $group, array $product ): array {
		$result = array(
			'downloads' => 0,
			'failed'    => 0,
			'deleted'   => 0,
		);
		$posts  = array_values( array_filter( $group, static fn( $id ) => get_post_status( $id ) !== 'trash' ) );
		if ( ! $posts ) {
			return $result;
		}
		$parent = Vfd_Store::primary( $group );

		$images = array_values( array_filter( (array) ( $product['productImages'] ?? array() ), static fn( $i ) => is_array( $i ) && ! empty( $i['originalUrl'] ) ) );
		usort( $images, static fn( $a, $b ) => (int) ( $a['orderIndex'] ?? 0 ) <=> (int) ( $b['orderIndex'] ?? 0 ) );
		$cover_index = 0;
		foreach ( $images as $index => $image ) {
			if ( ! empty( $image['coverPhoto'] ) ) {
				$cover_index = $index;
				break;
			}
		}

		$old = array();
		foreach ( $posts as $post_id ) {
			$old = array_merge( $old, array_map( array( self::class, 'original' ), self::used_by( $post_id ) ) );
		}

		$cover   = 0;
		$gallery = array();
		foreach ( $images as $index => $image ) {
			$attachment_id = self::attachment_for( $image, $parent, $result );
			if ( ! $attachment_id ) {
				continue;
			}
			if ( $index === $cover_index ) {
				$cover = $attachment_id;
			} else {
				$gallery[] = $attachment_id;
			}
		}

		Vfd_Store::$writing = true;
		try {
			foreach ( $posts as $post_id ) {
				$lang = Vfd_Lang::of_post( $post_id );
				if ( $cover ) {
					set_post_thumbnail( $post_id, self::in_language( $cover, $lang, $post_id ) );
				} elseif ( (int) get_post_thumbnail_id( $post_id ) && self::is_ours( (int) get_post_thumbnail_id( $post_id ) ) ) {
					delete_post_thumbnail( $post_id );
				}
				update_field( Vfd_Fields::key( Vfd_Fields::GALLERY ), self::all_in_language( $gallery, $lang, $post_id ), $post_id );
			}
		} finally {
			Vfd_Store::$writing = false;
		}

		$keep    = array_merge( array( $cover ), $gallery );
		$removed = array_unique( array_diff( $old, $keep ) );
		$in_use  = $removed ? self::used_ids() : array();
		foreach ( $removed as $attachment_id ) {
			if ( self::is_ours( $attachment_id ) && ! isset( $in_use[ $attachment_id ] ) ) {
				self::delete( $attachment_id );
				++$result['deleted'];
			}
		}
		return $result;
	}

	/* ------------------------------------------------------------ kieliversiot */

	/**
	 * The media library row a language version of a kohde uses for an image.
	 * A missing row is created for an image of the plugin; for an image an
	 * editor uploaded the rows are the editor's, and the image itself is
	 * used when it has none in the language. $kohde is the language version
	 * the row is for: a row of the plugin that is attached to nothing is
	 * attached to it.
	 */
	public static function in_language( int $attachment_id, string $lang, int $kohde = 0 ): int {
		$ours    = self::is_ours( $attachment_id );
		$version = self::row_in( $attachment_id, $lang, $ours );
		if ( ! $ours || $version === $attachment_id ) {
			return $version;
		}
		// Polylang copies the file and the alt text to a new row; the photographer is ours to copy.
		$copyright = (string) get_post_meta( $attachment_id, self::META_COPYRIGHT, true );
		if ( $copyright !== '' && ! metadata_exists( 'post', $version, self::META_COPYRIGHT ) ) {
			update_post_meta( $version, self::META_COPYRIGHT, $copyright );
		}
		// And it attaches the row to the kohde of the language only when that kohde was already linked.
		if ( $kohde && ! (int) ( get_post( $version )->post_parent ?? 0 ) ) {
			wp_update_post(
				array(
					'ID'          => $version,
					'post_parent' => $kohde,
				)
			);
		}
		return $version;
	}

	/**
	 * @param mixed $attachment_ids A gallery as stored: ids, or nothing.
	 * @return int[]
	 */
	public static function all_in_language( mixed $attachment_ids, string $lang, int $kohde = 0 ): array {
		$ids = array_filter( array_map( 'intval', (array) ( $attachment_ids ?: array() ) ) );
		return array_values( array_map( static fn( $id ) => self::in_language( $id, $lang, $kohde ), $ids ) );
	}

	/**
	 * Point the featured image and the gallery of every language version of
	 * every kohde to the media library rows of its own language. For a site
	 * where media translation was turned on after the kohteet were made: the
	 * sync does this for DataHub-kohteet, and a käsin lisätty kohde gets it
	 * only when its Finnish version is saved.
	 *
	 * @return array<int, array{post_id: int, lang: string, kohde: string, images: int}> the versions that changed, or with $dry_run would
	 */
	public static function relink( bool $dry_run = false ): array {
		$rows = array();
		if ( ! Vfd_Lang::translates_media() ) {
			return $rows;
		}
		foreach ( Vfd_Store::query( array() ) as $post_id ) {
			$lang    = Vfd_Lang::of_post( $post_id );
			$thumb   = (int) get_post_thumbnail_id( $post_id );
			$gallery = array_values( array_filter( array_map( 'intval', (array) ( Vfd_Fields::get( $post_id, Vfd_Fields::GALLERY ) ?: array() ) ) ) );
			// A dry run asks only for the rows that exist; the real run makes the missing rows of the plugin's images.
			$row         = static fn( int $id ) => $dry_run ? self::row_in( $id, $lang ) : self::in_language( $id, $lang, $post_id );
			$new_thumb   = $thumb ? $row( $thumb ) : 0;
			$new_gallery = array_map( $row, $gallery );
			$changed     = (int) ( $new_thumb !== $thumb ) + count( array_diff_assoc( $new_gallery, $gallery ) );
			if ( ! $changed ) {
				continue;
			}
			$rows[] = array(
				'post_id' => $post_id,
				'lang'    => $lang,
				'kohde'   => (string) get_post( $post_id )->post_title,
				'images'  => $changed,
			);
			if ( $dry_run ) {
				continue;
			}
			Vfd_Store::$writing = true;
			try {
				if ( $new_thumb !== $thumb ) {
					set_post_thumbnail( $post_id, $new_thumb );
				}
				if ( $new_gallery !== $gallery ) {
					update_field( Vfd_Fields::key( Vfd_Fields::GALLERY ), $new_gallery, $post_id );
				}
			} finally {
				Vfd_Store::$writing = false;
			}
		}
		return $rows;
	}

	/**
	 * The row of an image in a language, from its Polylang group: only a row
	 * of the same file is a language version of it, because any user who may
	 * edit a post can link another image into the group. Otherwise the image
	 * itself.
	 */
	private static function row_in( int $attachment_id, string $lang, bool $create = false ): int {
		$version = Vfd_Lang::media_in( $attachment_id, $lang, $create );
		return $version === $attachment_id || self::same_file( $version, $attachment_id ) ? $version : $attachment_id;
	}

	/** Polylang's language versions of an image share its file (`_wp_attached_file`); an image linked into the group has a file of its own. */
	private static function same_file( int $a, int $b ): bool {
		$file = (string) get_post_meta( $a, '_wp_attached_file', true );
		return $file !== '' && $file === (string) get_post_meta( $b, '_wp_attached_file', true );
	}

	/** The downloaded row of an image of the plugin, given any of its language versions. Other images are their own original. */
	public static function original( int $attachment_id ): int {
		if ( ! $attachment_id || self::has_source( $attachment_id ) || ! Vfd_Lang::translates_media() ) {
			return $attachment_id;
		}
		foreach ( Vfd_Lang::translations( $attachment_id ) as $id ) {
			if ( self::has_source( $id ) && self::same_file( $id, $attachment_id ) ) {
				return $id;
			}
		}
		return $attachment_id;
	}

	/** @return int[] The other language versions of an image: the rows of its Polylang group with the same file. */
	private static function versions( int $attachment_id ): array {
		if ( ! Vfd_Lang::translates_media() ) {
			return array();
		}
		return array_values( array_filter( Vfd_Lang::translations( $attachment_id ), static fn( $id ) => $id !== $attachment_id && self::same_file( $id, $attachment_id ) ) );
	}

	/** Delete an image of the plugin in every language. The file goes with the last row. */
	public static function delete( int $attachment_id ): bool {
		$original = self::original( $attachment_id );
		foreach ( self::versions( $original ) as $id ) {
			wp_delete_attachment( $id, true );
		}
		return (bool) wp_delete_attachment( $original, true );
	}

	private static function has_source( int $attachment_id ): bool {
		return (string) get_post_meta( $attachment_id, self::META_SOURCE_URL, true ) !== '';
	}

	/**
	 * An image address the sync may download: https on a host of IMAGE_HOSTS,
	 * with no user name or port. Companies give DataHub the image addresses,
	 * and the download runs on the server, so it never goes anywhere else.
	 */
	private static function is_image_service( string $url ): bool {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || strtolower( (string) ( $parts['scheme'] ?? '' ) ) !== 'https' || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) ) {
			return false;
		}
		$hosts = array_map( 'strtolower', (array) apply_filters( 'vfd_image_hosts', self::IMAGE_HOSTS ) );
		return in_array( strtolower( (string) ( $parts['host'] ?? '' ) ), $hosts, true );
	}

	/** Existing attachment for a DataHub image, or a fresh download. 0 when the download failed. */
	private static function attachment_for( array $image, int $parent_id, array &$result ): int {
		$url           = (string) $image['originalUrl'];
		$alt           = Vfd_Fields::text( $image['altText'] ?? '' );
		$copyright     = Vfd_Fields::text( $image['copyright'] ?? '' );
		$attachment_id = self::find( $url );

		if ( ! $attachment_id ) {
			self::load_media_functions();
			$download = (string) ( ( $image['largeUrl'] ?? '' ) ?: $url );
			if ( ! self::is_image_service( $download ) ) {
				++$result['failed'];
				Vfd_Logger::log(
					'Image skipped: not an https address on the DataHub image service',
					array(
						'url'  => $download,
						'post' => $parent_id,
					)
				);
				return 0;
			}
			++$result['downloads'];
			$attachment_id = media_sideload_image( $download, $parent_id, $alt !== '' ? $alt : null, 'id' );
			if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
				++$result['failed'];
				Vfd_Logger::log(
					'Image download failed: ' . ( is_wp_error( $attachment_id ) ? $attachment_id->get_error_message() : 'unknown error' ),
					array(
						'url'  => $download,
						'post' => $parent_id,
					)
				);
				return 0;
			}
			$attachment_id = (int) $attachment_id;
			update_post_meta( $attachment_id, self::META_SOURCE_URL, $url );
		}
		if ( Vfd_Lang::translates_media() && ! Vfd_Lang::has_language( $attachment_id ) ) {
			// Downloaded before media translation was turned on, or Polylang gave it no language.
			Vfd_Lang::set_post_language( $attachment_id, Vfd_Lang::of_post( $parent_id ) );
		}

		$versions = self::versions( $attachment_id );
		// An alt text written on the site wins: DataHub's is written only over an empty one or over what DataHub gave last.
		// Before META_ALT existed nothing says what DataHub gave, so an alt text that differs from DataHub's is taken as local.
		$known = metadata_exists( 'post', $attachment_id, self::META_ALT );
		$last  = $known ? (string) get_post_meta( $attachment_id, self::META_ALT, true ) : $alt;
		foreach ( array_merge( array( $attachment_id ), $versions ) as $id ) {
			$current = self::stored_alt( $id );
			if ( $current !== $alt && ( trim( $current ) === '' || $current === $last ) ) {
				update_post_meta( $id, self::ALT_KEY, $alt );
			}
		}
		if ( ! $known || $last !== $alt ) {
			update_post_meta( $attachment_id, self::META_ALT, $alt );
		}
		$old_copyright = (string) get_post_meta( $attachment_id, self::META_COPYRIGHT, true );
		foreach ( array_merge( array( $attachment_id ), $versions ) as $id ) {
			if ( (string) get_post_meta( $id, self::META_COPYRIGHT, true ) === $copyright ) {
				continue;
			}
			update_post_meta( $id, self::META_COPYRIGHT, $copyright );
			// The photographer is the caption, unless the caption of a language version was rewritten.
			if ( $id === $attachment_id || in_array( (string) get_post( $id )->post_excerpt, array( '', $old_copyright, $copyright ), true ) ) {
				wp_update_post(
					array(
						'ID'           => $id,
						'post_excerpt' => $copyright,
					)
				);
			}
		}
		return $attachment_id;
	}

	/* ------------------------------------------------------------ alt-tekstit */

	/** The alt text stored for an image, without the fallback readers get. */
	public static function stored_alt( int $attachment_id ): string {
		$before            = self::$reading_alt;
		self::$reading_alt = true;
		try {
			return (string) get_post_meta( $attachment_id, self::ALT_KEY, true );
		} finally {
			self::$reading_alt = $before;
		}
	}

	/**
	 * Readers get an alt text for an image of a kohde that has none: the name
	 * of the kohde for its featured image and "Perhemökki, kuva 2/13" for a
	 * gallery image, in the language of the language version. WordPress,
	 * GenerateBlocks and ACF all read the alt text from this meta, so the
	 * answer is given here. Nothing is stored, and wp-admin, the REST API,
	 * cron and WP-CLI see the alt text as it is: empty.
	 */
	public static function fallback_alt( mixed $value, mixed $object_id = 0, mixed $meta_key = '', mixed $single = false ): mixed {
		if ( $value !== null || $meta_key !== self::ALT_KEY || self::$reading_alt || ! self::for_readers() ) {
			return $value;
		}
		$attachment_id = (int) $object_id;
		if ( trim( self::stored_alt( $attachment_id ) ) !== '' ) {
			return $value;
		}
		$text = self::fallback_text( $attachment_id );
		return $text === '' ? $value : array( $text );
	}

	private static function for_readers(): bool {
		return ! is_admin() && ! wp_doing_cron() && ! wp_is_serving_rest_request() && ! ( defined( 'WP_CLI' ) && WP_CLI );
	}

	private static function fallback_text( int $attachment_id ): string {
		$kohde = self::kohde_showing( $attachment_id );
		$name  = $kohde ? trim( wp_strip_all_tags( (string) get_post( $kohde )->post_title ) ) : '';
		if ( $name === '' ) {
			return '';
		}
		$thumb = (int) get_post_thumbnail_id( $kohde );
		if ( $thumb === $attachment_id ) {
			return $name;
		}
		$gallery = array_values( array_filter( array_map( 'intval', (array) ( get_post_meta( $kohde, Vfd_Fields::GALLERY, true ) ?: array() ) ) ) );
		$index   = array_search( $attachment_id, $gallery, true );
		if ( $index === false ) {
			return '';
		}
		$word = match ( Vfd_Lang::of_post( $kohde ) ) {
			'fi'    => 'kuva',
			'uk'    => 'зображення',
			default => 'image',
		};
		// The featured image is the first image of the kohde, the gallery follows it.
		$first = $thumb ? 1 : 0;
		return sprintf( '%s, %s %d/%d', $name, $word, $index + 1 + $first, count( $gallery ) + $first );
	}

	/**
	 * The kohde an image is shown for: the one being shown if the image is
	 * its own, otherwise the one it is attached to. The second is used only
	 * when it is published: the image may be on a page anyone can read, and
	 * the name of a draft, hidden or private kohde must not be told there.
	 */
	private static function kohde_showing( int $attachment_id ): int {
		$shown    = (int) get_the_ID();
		$attached = (int) ( get_post( $attachment_id )->post_parent ?? 0 );
		foreach ( array( $shown, $attached ) as $post_id ) {
			if ( ! $post_id || get_post_type( $post_id ) !== Vfd_Store::POST_TYPE || ! in_array( $attachment_id, self::used_by( $post_id ), true ) ) {
				continue;
			}
			if ( $post_id === $shown || get_post_status( $post_id ) === 'publish' ) {
				return $post_id;
			}
		}
		return 0;
	}

	private static function load_media_functions(): void {
		if ( ! function_exists( 'media_sideload_image' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
	}

	public static function find( string $url ): int {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::META_SOURCE_URL,
				'meta_value'     => $url,
				'lang'           => '',
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/** An image this plugin downloaded, or a language version of one. */
	public static function is_ours( int $attachment_id ): bool {
		return self::has_source( self::original( $attachment_id ) );
	}

	/** @return int[] Featured image and gallery of a post. */
	public static function used_by( int $post_id ): array {
		// Raw meta, not get_field(): on uninstall the ACF field group is not registered.
		$ids   = array_map( 'intval', (array) ( get_post_meta( $post_id, Vfd_Fields::GALLERY, true ) ?: array() ) );
		$thumb = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb ) {
			$ids[] = $thumb;
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Every image a kohde uses as featured image or in its gallery. An image
	 * of the plugin is listed by its original, whichever language is used.
	 *
	 * @return array<int, true>
	 */
	public static function used_ids(): array {
		$ids = array();
		foreach ( Vfd_Store::query( array() ) as $post_id ) {
			foreach ( self::used_by( $post_id ) as $id ) {
				$ids[ self::original( $id ) ] = true;
			}
		}
		return $ids;
	}

	/** @return int[] Every image this plugin downloaded: the originals, not their language versions. */
	public static function all_ours(): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_key'       => self::META_SOURCE_URL,
					'lang'           => '',
				)
			)
		);
	}
}
