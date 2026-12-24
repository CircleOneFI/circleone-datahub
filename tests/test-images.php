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

/* ---------------------------------------------------------------- kuvien kieliversiot (Polylangin mediatuki) */

test(
	'kuvien kielet: each language version of a DataHub-kohde gets the image in its own language',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		media_languages_on();
		run_sync();
		$cover = Vfd_Images::find( SUP_COVER );
		$other = Vfd_Images::find( SUP_OTHER );
		assert_same( 'fi', pll_get_post_language( $cover ), 'the downloaded image has the language of the kohde' );
		assert_same( array( 'en', 'fi', 'uk' ), array_keys( image_versions( $cover ) ), 'one row per language' );
		foreach ( array( 'fi', 'en', 'uk' ) as $lang ) {
			$version = kohde( SUP, $lang );
			assert_same( image_versions( $cover )[ $lang ], get_post_thumbnail_id( $version->ID ), "$lang featured image" );
			assert_same( array( image_versions( $other )[ $lang ] ), field( $version, Vfd_Fields::GALLERY ), "$lang gallery" );
		}
		$uk = image_versions( $cover )['uk'];
		assert_same( get_post_meta( $cover, '_wp_attached_file', true ), get_post_meta( $uk, '_wp_attached_file', true ), 'the same file' );
		assert_same( 'SUP board in the lake Pyhäjärvi säkylä', get_post_meta( $uk, '_wp_attachment_image_alt', true ), 'alt text copied' );
		assert_same( 'Kristalliranta', get_post_meta( $uk, Vfd_Images::META_COPYRIGHT, true ), 'photographer on every row' );
		assert_same( kohde( SUP, 'uk' )->ID, get_post( $uk )->post_parent, 'attached to the kohde of its language' );
		assert_same( 2, count( $GLOBALS['wpt']['downloads'] ), 'nothing downloaded twice' );

		run_sync();
		assert_same( 6, count( library() ), 'a second run creates nothing' );
		assert_same( 2, count( $GLOBALS['wpt']['downloads'] ) );
	}
);

test(
	'kuvien kielet: the image of a kohde that DataHub has only in English is English',
	function () {
		sync_setup( array( fixture( COTTAGE ) ) );
		media_languages_on();
		run_sync();
		$cover = get_post_thumbnail_id( kohde( COTTAGE, 'en' )->ID );
		assert_same( 'en', pll_get_post_language( $cover ) );
		assert_true( Vfd_Images::is_ours( $cover ) );
		foreach ( array( 'fi', 'uk' ) as $lang ) {
			$thumb = get_post_thumbnail_id( kohde( COTTAGE, $lang )->ID );
			assert_same( $lang, pll_get_post_language( $thumb ), "$lang version of the image" );
			assert_same( image_versions( $cover )[ $lang ], $thumb );
		}
	}
);

test(
	'kuvien kielet: images downloaded before media translation was turned on get languages in the next sync',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		run_sync();
		$cover = Vfd_Images::find( SUP_COVER );
		assert_same( false, pll_get_post_language( $cover ) );
		media_languages_on();
		run_sync();
		assert_same( 'fi', pll_get_post_language( $cover ) );
		assert_same( $cover, get_post_thumbnail_id( kohde( SUP, 'fi' )->ID ) );
		assert_same( image_versions( $cover )['en'], get_post_thumbnail_id( kohde( SUP, 'en' )->ID ) );
		assert_same( image_versions( $cover )['uk'], get_post_thumbnail_id( kohde( SUP, 'uk' )->ID ) );
	}
);

test(
	'kuvien kielet: an image removed from DataHub is deleted in every language',
	function () {
		$client = sync_setup( array( fixture( SUP ) ) );
		media_languages_on();
		run_sync();
		assert_same( 6, count( library() ) );
		assert_true( Vfd_Images::is_ours( image_versions( Vfd_Images::find( SUP_COVER ) )['uk'] ), 'a language version is ours too' );

		$sup                  = fixture( SUP );
		$sup['productImages'] = array();
		$client->products     = array( $sup );
		run_sync();
		assert_same( array(), library(), 'no rows left in the library' );
		foreach ( array( 'fi', 'en', 'uk' ) as $lang ) {
			assert_same( 0, get_post_thumbnail_id( kohde( SUP, $lang )->ID ), $lang );
			assert_same( array(), field( kohde( SUP, $lang ), Vfd_Fields::GALLERY ) ?: array(), $lang );
		}
	}
);

test(
	'kuvien kielet: an image another kohde uses in any language is kept in every language',
	function () {
		$client = sync_setup( array( fixture( SUP ) ) );
		media_languages_on();
		run_sync();
		$cover  = image_versions( Vfd_Images::find( SUP_COVER ) );
		$manual = manual_kohde( 'Beach', 'en' );
		set_post_thumbnail( $manual, $cover['en'] ); // an editor reused the English row

		$sup                  = fixture( SUP );
		$sup['productImages'] = array();
		$client->products     = array( $sup );
		run_sync();
		sort( $cover );
		assert_same( $cover, library(), 'the cover photo stays, the other image is gone' );
	}
);

test(
	'kuvien kielet: a changed DataHub alt text reaches the language versions that still had the old one',
	function () {
		$client = sync_setup( array( fixture( SUP ) ) );
		media_languages_on();
		run_sync();
		$cover = image_versions( Vfd_Images::find( SUP_COVER ) );
		update_post_meta( $cover['en'], '_wp_attachment_image_alt', 'A SUP board on Lake Pyhäjärvi' ); // translated by hand

		$sup = fixture( SUP );
		foreach ( $sup['productImages'] as &$image ) {
			if ( $image['originalUrl'] === SUP_COVER ) {
				$image['altText']   = 'SUP-lauta Pyhäjärvellä';
				$image['copyright'] = 'Säkylän kunta';
			}
		}
		unset( $image );
		$sup['updatedAt'] = gmdate( 'Y-m-d\TH:i:s+00:00', time() + 60 );
		$client->products = array( $sup );
		run_sync();
		assert_same( 'SUP-lauta Pyhäjärvellä', get_post_meta( $cover['fi'], '_wp_attachment_image_alt', true ) );
		assert_same( 'SUP-lauta Pyhäjärvellä', get_post_meta( $cover['uk'], '_wp_attachment_image_alt', true ), 'an untouched copy follows' );
		assert_same( 'A SUP board on Lake Pyhäjärvi', get_post_meta( $cover['en'], '_wp_attachment_image_alt', true ), 'a translated alt text stays' );
		foreach ( $cover as $lang => $id ) {
			assert_same( 'Säkylän kunta', get_post_meta( $id, Vfd_Images::META_COPYRIGHT, true ), "$lang photographer" );
			assert_same( 'Säkylän kunta', get_post( $id )->post_excerpt, "$lang caption" );
		}
	}
);

test(
	'kuvien kielet: the versions of a käsin lisätty kohde use the language versions an image has',
	function () {
		sync_setup( array() );
		media_languages_on();
		$cover   = an_image( 'ranta.jpg', 'fi', array( 'en' ) ); // no Ukrainian version
		$gallery = an_image( 'laituri.jpg', 'fi', array( 'en', 'uk' ) );
		$id      = manual_kohde( 'Uimaranta', 'fi', array( Vfd_Fields::GALLERY => array( $gallery['fi'] ) ) );
		set_post_thumbnail( $id, $cover['fi'] );
		run_sync();
		$versions = Vfd_Store::versions( $id );
		assert_same( $cover['en'], get_post_thumbnail_id( $versions['en'] ) );
		assert_same( $cover['fi'], get_post_thumbnail_id( $versions['uk'] ), 'the original when the image has no version in the language' );
		assert_same( array( $gallery['en'] ), field( $versions['en'], Vfd_Fields::GALLERY ) );
		assert_same( array( $gallery['uk'] ), field( $versions['uk'], Vfd_Fields::GALLERY ) );
		assert_same( 5, count( library() ), 'no rows are created for an image the editor uploaded' );

		$new = an_image( 'kesa.jpg', 'fi', array( 'en', 'uk' ) );
		set_post_thumbnail( $id, $new['fi'] );
		editor_saves( $id, array( Vfd_Fields::GALLERY => array( $cover['fi'], $gallery['fi'] ) ) );
		assert_same( $new['uk'], get_post_thumbnail_id( $versions['uk'] ), 'a changed featured image follows in the right language' );
		assert_same( array( $cover['en'], $gallery['en'] ), field( $versions['en'], Vfd_Fields::GALLERY ) );
		assert_same( array( $cover['fi'], $gallery['uk'] ), field( $versions['uk'], Vfd_Fields::GALLERY ) );
	}
);

test(
	'kuvien kielet: removing the plugin deletes the language versions of DataHub images too',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		media_languages_on();
		$own = an_image( 'oma.jpg', 'fi', array( 'en' ) );
		run_sync();
		assert_same( 8, count( library() ) );
		$result = Vfd_Uninstaller::run();
		sort( $own );
		assert_same( $own, library(), 'only the image an editor uploaded is left' );
		assert_same( 2, $result['images'], 'counted as images, not as rows' );
	}
);

test(
	'kuvien kielet: relink points the versions that existed before media translation to the rows of their language',
	function () {
		sync_setup( array() );
		$image = wp_insert_post(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'post_title'  => 'ranta.jpg',
			)
		);
		update_post_meta( $image, '_wp_attached_file', '2026/12/ranta.jpg' );
		$id = manual_kohde( 'Uimaranta', 'fi', array( Vfd_Fields::GALLERY => array( $image ) ) );
		set_post_thumbnail( $id, $image );
		run_sync();
		$versions = Vfd_Store::versions( $id );
		assert_same( $image, get_post_thumbnail_id( $versions['en'] ), 'one row for every language so far' );

		// Media translation is turned on and the image gets its language versions, as Polylang or a script makes them.
		media_languages_on();
		pll_set_post_language( $image, 'fi' );
		$en = PLL()->model->post->create_media_translation( $image, 'en' );
		$uk = PLL()->model->post->create_media_translation( $image, 'uk' );

		$rows = Vfd_Images::relink( true );
		assert_same( array( $versions['en'], $versions['uk'] ), array_column( $rows, 'post_id' ) );
		assert_same( array( 2, 2 ), array_column( $rows, 'images' ), 'featured image and one gallery image each' );
		assert_same( $image, get_post_thumbnail_id( $versions['en'] ), 'a dry run changes nothing' );

		assert_same( $rows, Vfd_Images::relink() );
		assert_same( $en, get_post_thumbnail_id( $versions['en'] ) );
		assert_same( array( $uk ), field( $versions['uk'], Vfd_Fields::GALLERY ) );
		assert_same( $image, get_post_thumbnail_id( $id ), 'the Finnish version keeps the Finnish row' );
		assert_same( array(), Vfd_Images::relink(), 'nothing left to change' );
	}
);

/* ---------------------------------------------------------------- Polylangin synkronointi */

test(
	'polylang: the synchronisation of custom fields never applies to the fields of a kohde',
	function () {
		sync_setup( array() );
		$setting = static fn( string $polylang, array $field ) => apply_filters( 'pll_acf_default_translation_setting', $polylang, $field );
		$url     = array(
			'key'  => Vfd_Fields::key( 'vfd_website_url' ),
			'type' => 'url',
		);
		assert_same( 'copy_once', $setting( 'sync', $url ), 'a kohde field is copied once, as without the Polylang setting' );
		assert_same( 'copy_once', $setting( 'sync', array( 'key' => Vfd_Fields::key( 'vfd_extra_links_url' ) ) ), 'sub fields of repeaters too' );
		assert_same( 'copy_once', $setting( 'copy_once', $url ) );
		assert_same( 'translate', $setting( 'translate', array( 'key' => Vfd_Fields::key( 'vfd_phone' ) ) ), 'text fields are left as Polylang has them' );
		assert_same( 'sync', $setting( 'sync', array( 'key' => 'field_of_another_plugin' ) ), 'fields of others are not touched' );
	}
);

test(
	'polylang: the konekäännös flag is not copied from one language version to another',
	function () {
		sync_setup( array() );
		$keys = apply_filters( 'pll_copy_post_metas', array( 'some_field', Vfd_Store::META_MACHINE_TRANSLATED, '_thumbnail_id' ), true, 1, 2, 'en' );
		assert_same( array( 'some_field', '_thumbnail_id' ), $keys );
	}
);

test(
	'polylang: kohteet are left out of the re-translate plugin, which would go past the kohde rules',
	function () {
		sync_setup( array() );
		$supports = static fn( string $post_type ) => apply_filters( 'circleone_polylang_retranslate_supports_post_type', true, $post_type );

		assert_same( false, $supports( Vfd_Store::POST_TYPE ) );
		assert_same( true, $supports( 'page' ), 'other post types are not touched' );
	}
);

/* ---------------------------------------------------------------- alt-tekstit: paikallinen voittaa */

/** SUP with another alt text on its cover photo, changed in DataHub now. */
function sup_with_alt( string $alt ): array {
	$sup = fixture( SUP );
	foreach ( $sup['productImages'] as &$image ) {
		if ( $image['originalUrl'] === SUP_COVER ) {
			$image['altText'] = $alt;
		}
	}
	unset( $image );
	$sup['updatedAt'] = gmdate( 'Y-m-d\TH:i:s+00:00', time() + 60 );
	return $sup;
}

function alt_of( int $attachment_id ): string {
	return Vfd_Images::stored_alt( $attachment_id );
}

test(
	'alt: an alt text written on the site wins over DataHub',
	function () {
		$client = sync_setup( array( fixture( SUP ) ), array(), false );
		run_sync();
		$cover = Vfd_Images::find( SUP_COVER );
		assert_same( 'SUP board in the lake Pyhäjärvi säkylä', alt_of( $cover ) );
		assert_same( 'SUP board in the lake Pyhäjärvi säkylä', get_post_meta( $cover, Vfd_Images::META_ALT, true ), 'what DataHub said is kept beside the alt text' );

		update_post_meta( $cover, '_wp_attachment_image_alt', 'SUP-lauta Pyhäjärvellä' ); // an editor
		$client->products = array( sup_with_alt( 'A SUP board' ) );
		run_sync();
		assert_same( 'SUP-lauta Pyhäjärvellä', alt_of( $cover ), 'the local alt text stays' );
		assert_same( 'A SUP board', get_post_meta( $cover, Vfd_Images::META_ALT, true ) );

		update_post_meta( $cover, '_wp_attachment_image_alt', '' ); // the editor empties it
		run_sync();
		assert_same( 'A SUP board', alt_of( $cover ), 'an empty alt text gets the one from DataHub' );

		$client->products = array( sup_with_alt( 'A SUP board on the lake' ) );
		run_sync();
		assert_same( 'A SUP board on the lake', alt_of( $cover ), 'and follows DataHub while it is the same as DataHub last gave' );
	}
);

test(
	'alt: on a site synced by an older version an alt text that differs from DataHub is local',
	function () {
		$client = sync_setup( array( fixture( SUP ) ), array(), false );
		run_sync();
		$cover = Vfd_Images::find( SUP_COVER );
		$other = Vfd_Images::find( SUP_OTHER );
		delete_post_meta( $cover, Vfd_Images::META_ALT ); // as before the DataHub alt text was stored
		delete_post_meta( $other, Vfd_Images::META_ALT );
		update_post_meta( $cover, '_wp_attachment_image_alt', 'Paikallinen teksti' );

		run_sync();
		assert_same( 'Paikallinen teksti', alt_of( $cover ), 'not replaced' );
		assert_same( 'SUP board in the lake Pyhäjärvi säkylä', get_post_meta( $cover, Vfd_Images::META_ALT, true ), 'DataHub alt text stored from now on' );
		assert_same( 'SUP-Boarding at the summertime', alt_of( $other ), 'an alt text that is the one from DataHub is left as it is' );

		$client->products = array( sup_with_alt( 'A SUP board' ) );
		run_sync();
		assert_same( 'Paikallinen teksti', alt_of( $cover ), 'still local after DataHub changes' );
	}
);

/* ---------------------------------------------------------------- alt-tekstit: varateksti */

/** The alt text a theme or a block gets for an image: WordPress, GenerateBlocks and ACF all read this meta. */
function shown_alt( int $attachment_id ): string {
	return (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
}

test(
	'varateksti: an image without an alt text is described by the kohde, and nothing is stored',
	function () {
		sync_setup( array(), array(), false );
		$cover = an_image( 'ranta.jpg' )['fi'];
		$one   = an_image( 'laituri.jpg' )['fi'];
		$two   = an_image( 'sauna.jpg' )['fi'];
		$id    = manual_kohde( 'Uimaranta', 'fi', array( Vfd_Fields::GALLERY => array( $one, $two ) ) );
		set_post_thumbnail( $id, $cover );
		update_post_meta( $two, '_wp_attachment_image_alt', 'Rantasauna' );

		$GLOBALS['wpt']['queried'] = $id;
		assert_same( 'Uimaranta', shown_alt( $cover ), 'the featured image gets the name of the kohde' );
		assert_same( 'Uimaranta, kuva 2/3', shown_alt( $one ), 'a gallery image its place among the images' );
		assert_same( 'Rantasauna', shown_alt( $two ), 'an alt text that exists is used' );
		assert_same( '', alt_of( $cover ), 'nothing stored' );
		assert_same( false, metadata_exists( 'post', $one, '_wp_attachment_image_alt' ) );

		delete_post_thumbnail( $id );
		assert_same( 'Uimaranta, kuva 1/2', shown_alt( $one ), 'without a featured image the gallery starts at one' );
	}
);

test(
	'varateksti: the text is in the language of the language version',
	function () {
		sync_setup( array() );
		$image = an_image( 'laituri.jpg' )['fi'];
		$id    = manual_kohde( 'Uimaranta', 'fi', array( Vfd_Fields::GALLERY => array( $image ) ) );
		run_sync();
		$versions = Vfd_Store::versions( $id );
		wp_update_post(
			array(
				'ID'         => $versions['en'],
				'post_title' => 'Beach',
			)
		);
		$GLOBALS['wpt']['queried'] = $versions['en'];
		assert_same( 'Beach, image 1/1', shown_alt( $image ) );
		$GLOBALS['wpt']['queried'] = $versions['uk'];
		assert_same( 'Uimaranta, зображення 1/1', shown_alt( $image ) );
	}
);

test(
	'varateksti: only for the images of a kohde, and only for readers',
	function () {
		sync_setup( array( fixture( METSO ) ), array(), false );
		run_sync();
		$metso   = kohde( METSO );
		$gallery = field( $metso, Vfd_Fields::GALLERY );
		$empty   = array_values( array_filter( $gallery, static fn( $id ) => alt_of( $id ) === '' ) )[0];
		$place   = array_search( $empty, $gallery, true ) + 2;
		$text    = sprintf( 'Hirsihuvila Metso, kuva %d/%d', $place, count( $gallery ) + 1 );

		$GLOBALS['wpt']['queried'] = $metso->ID;
		assert_same( $text, shown_alt( $empty ) );

		$page                      = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Etusivu',
			)
		);
		$GLOBALS['wpt']['queried'] = $page;
		assert_same( $text, shown_alt( $empty ), 'on another page the image is described by the kohde it is attached to' );
		assert_same( '', shown_alt( an_image( 'muu.jpg' )['fi'] ), 'an image of no kohde has no alt text' );

		wp_update_post(
			array(
				'ID'          => $metso->ID,
				'post_status' => 'draft',
			)
		);
		assert_same( '', shown_alt( $empty ), 'the name of a kohde that is not published is not told on another page' );
		wp_update_post(
			array(
				'ID'          => $metso->ID,
				'post_status' => 'publish',
			)
		);

		$GLOBALS['wpt']['queried']  = $metso->ID;
		$GLOBALS['wpt']['is_admin'] = true;
		assert_same( '', shown_alt( $empty ), 'wp-admin shows that the alt text is missing' );
		$GLOBALS['wpt']['is_admin'] = false;

		run_sync();
		assert_same( '', alt_of( $empty ), 'the sync does not take the text for an alt text' );
	}
);

/* ---------------------------------------------------------------- vieraat kuvat kuvan käännösryhmässä */

/**
 * Any user who may edit a post can relink a Polylang group: here an editor's
 * image in uk takes the place of the uk version of the plugin's cover image,
 * and Polylang lets go of the old uk row.
 *
 * @return array{cover: array<string, int>, foreign: int, page: int, client: Fake_Client}
 */
function foreign_image_in_cover_group(): array {
	$client = sync_setup( array( fixture( SUP ) ) );
	media_languages_on();
	run_sync();
	$cover   = image_versions( Vfd_Images::find( SUP_COVER ) );
	$foreign = an_image( 'kunnantalo.jpg', 'uk' )['uk'];
	wp_update_post(
		array(
			'ID'           => $foreign,
			'post_excerpt' => '',
		)
	);
	$page = wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'post_title'  => 'Kunnantalo',
		)
	);
	set_post_thumbnail( $page, $foreign );
	unset( $GLOBALS['wpt']['pll']['groups'][ $cover['uk'] ] );
	pll_save_post_translations(
		array(
			'fi' => $cover['fi'],
			'en' => $cover['en'],
			'uk' => $foreign,
		)
	);
	return array(
		'cover'   => $cover,
		'foreign' => $foreign,
		'page'    => $page,
		'client'  => $client,
	);
}

test(
	'kuvien kielet: an image linked into the group of a plugin image is not the plugin\'s',
	function () {
		['foreign' => $foreign, 'cover' => $cover] = foreign_image_in_cover_group();
		assert_same( false, Vfd_Images::is_ours( $foreign ) );
		assert_same( $foreign, Vfd_Images::original( $foreign ) );
		assert_true( Vfd_Images::is_ours( $cover['en'] ), 'the real language versions still are' );
	}
);

test(
	'kuvien kielet: the sync neither shows nor writes an image linked into the group of a plugin image',
	function () {
		['foreign' => $foreign, 'cover' => $cover] = foreign_image_in_cover_group();
		run_sync( Vfd_Sync_Mode::Full );
		assert_true( get_post_thumbnail_id( kohde( SUP, 'uk' )->ID ) !== $foreign, 'the uk version does not show it' );
		assert_same( $cover['en'], get_post_thumbnail_id( kohde( SUP, 'en' )->ID ) );
		assert_same( 0, (int) get_post( $foreign )->post_parent );
		assert_same( '', (string) get_post( $foreign )->post_excerpt );
		assert_same( false, metadata_exists( 'post', $foreign, Vfd_Images::META_COPYRIGHT ) );
	}
);

test(
	'kuvien kielet: an image linked into the group of a plugin image stays when DataHub drops the image',
	function () {
		['foreign' => $foreign, 'page' => $page, 'client' => $client, 'cover' => $cover] = foreign_image_in_cover_group();
		$sup                  = fixture( SUP );
		$sup['productImages'] = array();
		$client->products     = array( $sup );
		run_sync();
		assert_true( get_post( $foreign ) !== null, 'the editor\'s image is not deleted' );
		assert_same( $foreign, get_post_thumbnail_id( $page ) );
		assert_same( null, get_post( $cover['fi'] ), 'the plugin\'s own rows are gone' );
		assert_same( null, get_post( $cover['en'] ) );
	}
);
