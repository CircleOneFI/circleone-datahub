<?php
declare(strict_types=1);

const SUP_COVER = 'https://cdn-datahub.visitfinland.com/images/94e4ddd0-8aa4-11ed-966e-1d832acf86e6.jpeg';
const SUP_OTHER = 'https://cdn-datahub.visitfinland.com/images/17e146b0-8aa5-11ed-966e-1d832acf86e6.jpeg';

test(
	'kuvat: the cover photo is the featured image and the others are the gallery in DataHub order',
	function () {
		sync_setup( array( fixture( SUP ), fixture( FISHING ) ), array(), false );
		run_sync();
		$sup   = kohde( SUP );
		$cover = get_post_thumbnail_id( $sup->ID );
		assert_same( SUP_COVER, get_post_meta( $cover, Vfd_Images::META_SOURCE_URL, true ) );
		$gallery = field( $sup, Vfd_Fields::GALLERY );
		assert_same( 1, count( $gallery ) );
		assert_same( SUP_OTHER, get_post_meta( $gallery[0], Vfd_Images::META_SOURCE_URL, true ) );

		// Fishing: the cover photo is the second image; the gallery keeps the rest in order.
		$fishing = fixture( FISHING );
		$cover   = array_values( array_filter( $fishing['productImages'], static fn( $i ) => $i['coverPhoto'] ) )[0]['originalUrl'];
		assert_same( $cover, get_post_meta( get_post_thumbnail_id( kohde( FISHING )->ID ), Vfd_Images::META_SOURCE_URL, true ) );
		$expected = array_values( array_map( static fn( $i ) => $i['originalUrl'], array_filter( $fishing['productImages'], static fn( $i ) => ! $i['coverPhoto'] ) ) );
		usort( $fishing['productImages'], static fn( $a, $b ) => $a['orderIndex'] <=> $b['orderIndex'] );
		$expected = array_values( array_map( static fn( $i ) => $i['originalUrl'], array_filter( $fishing['productImages'], static fn( $i ) => ! $i['coverPhoto'] ) ) );
		assert_same( $expected, array_map( static fn( $id ) => get_post_meta( $id, Vfd_Images::META_SOURCE_URL, true ), field( kohde( FISHING ), Vfd_Fields::GALLERY ) ) );
	}
);

test(
	'kuvat: images are downloaded once and the large size is used',
	function () {
		sync_setup( array( fixture( SUP ) ), array(), false );
		run_sync();
		run_sync();
		assert_same( array( SUP_COVER . '?s=1920', SUP_OTHER . '?s=1920' ), $GLOBALS['wpt']['downloads'] );
	}
);

test(
	'kuvat: alt text and the photographer are stored',
	function () {
		sync_setup( array( fixture( SUP ) ), array(), false );
		run_sync();
		$cover = get_post_thumbnail_id( kohde( SUP )->ID );
		assert_same( 'SUP board in the lake Pyhäjärvi säkylä', get_post_meta( $cover, '_wp_attachment_image_alt', true ) );
		assert_same( 'Kristalliranta', get_post_meta( $cover, Vfd_Images::META_COPYRIGHT, true ) );
		assert_same( 'Kristalliranta', get_post( $cover )->post_excerpt, 'caption' );
	}
);

test(
	'kuvat: an image removed from DataHub is deleted unless another kohde uses it',
	function () {
		$client = sync_setup( array( fixture( SUP ) ), array(), false );
		run_sync();
		$other  = Vfd_Images::find( SUP_OTHER );
		$manual = manual_kohde( 'Uimaranta' );
		set_post_thumbnail( $manual, Vfd_Images::find( SUP_COVER ) ); // an editor reused the cover photo

		$sup                  = fixture( SUP );
		$sup['productImages'] = array();
		$client->products     = array( $sup );
		run_sync();
		assert_same( null, get_post( $other ), 'unused image deleted' );
		assert_true( get_post( Vfd_Images::find( SUP_COVER ) ) !== null, 'image used by another kohde kept' );
		assert_same( 0, get_post_thumbnail_id( kohde( SUP )->ID ) );
	}
);

test(
	'kuvat: a failed download is logged and does not stop the sync',
	function () {
		sync_setup( array( fixture( SUP ), fixture( METSO ) ), array(), false );
		$GLOBALS['wpt']['fail_urls'] = array( SUP_COVER . '?s=1920' );
		$state                       = run_sync();
		assert_same( 'finished', $state['status'] );
		assert_same( 0, $state['errors'] );
		assert_same( 1, $state['counts']['image_errors'] );
		assert_same( 0, get_post_thumbnail_id( kohde( SUP )->ID ) );
		assert_true( get_post_thumbnail_id( kohde( METSO )->ID ) > 0 );

		$GLOBALS['wpt']['fail_urls'] = array();
		run_sync();
		assert_same( SUP_COVER, get_post_meta( get_post_thumbnail_id( kohde( SUP )->ID ), Vfd_Images::META_SOURCE_URL, true ), 'retried by the next run' );
	}
);

test(
	'kuvat: every language version has the same images',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		run_sync();
		$fi = kohde( SUP, 'fi' );
		foreach ( array( 'en', 'uk' ) as $lang ) {
			assert_same( get_post_thumbnail_id( $fi->ID ), get_post_thumbnail_id( kohde( SUP, $lang )->ID ), $lang );
			assert_same( field( $fi, Vfd_Fields::GALLERY ), field( kohde( SUP, $lang ), Vfd_Fields::GALLERY ), $lang );
		}
		assert_same( 2, count( $GLOBALS['wpt']['downloads'] ) );
	}
);
