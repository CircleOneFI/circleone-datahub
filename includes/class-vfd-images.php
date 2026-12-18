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
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Images {

	public const META_SOURCE_URL = '_vfd_source_url';
	public const META_COPYRIGHT  = 'vfd_copyright';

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
			$old = array_merge( $old, self::used_by( $post_id ) );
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
				if ( $cover ) {
					set_post_thumbnail( $post_id, $cover );
				} elseif ( (int) get_post_thumbnail_id( $post_id ) && self::is_ours( (int) get_post_thumbnail_id( $post_id ) ) ) {
					delete_post_thumbnail( $post_id );
				}
				update_field( Vfd_Fields::key( Vfd_Fields::GALLERY ), $gallery, $post_id );
			}
		} finally {
			Vfd_Store::$writing = false;
		}

		$keep    = array_merge( array( $cover ), $gallery );
		$removed = array_unique( array_diff( $old, $keep ) );
		$in_use  = $removed ? self::used_ids() : array();
		foreach ( $removed as $attachment_id ) {
			if ( self::is_ours( $attachment_id ) && ! isset( $in_use[ $attachment_id ] ) ) {
				wp_delete_attachment( $attachment_id, true );
				++$result['deleted'];
			}
		}
		return $result;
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

		if ( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) !== $alt ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
		}
		if ( (string) get_post_meta( $attachment_id, self::META_COPYRIGHT, true ) !== $copyright ) {
			update_post_meta( $attachment_id, self::META_COPYRIGHT, $copyright );
			wp_update_post(
				array(
					'ID'           => $attachment_id,
					'post_excerpt' => $copyright,
				)
			);
		}
		return $attachment_id;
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

	public static function is_ours( int $attachment_id ): bool {
		return (string) get_post_meta( $attachment_id, self::META_SOURCE_URL, true ) !== '';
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

	/** @return array<int, true> Every attachment a kohde uses as featured image or in its gallery. */
	public static function used_ids(): array {
		$ids = array();
		foreach ( Vfd_Store::query( array() ) as $post_id ) {
			foreach ( self::used_by( $post_id ) as $id ) {
				$ids[ $id ] = true;
			}
		}
		return $ids;
	}

	/** @return int[] Every image this plugin downloaded. */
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
