<?php
declare(strict_types=1);

/** @return string[] Sorted names of the kategoriat of a language. */
function kategoriat( string $lang = '' ): array {
	$names = array_map(
		static fn( $t ) => $t->name,
		get_terms(
			array(
				'taxonomy'   => Vfd_Store::TAXONOMY,
				'hide_empty' => false,
				'lang'       => $lang,
			)
		)
	);
	sort( $names );
	return $names;
}

/** @return string[] Sorted names of a post's kategoriat. */
function kategoriat_of( WP_Post|int $post ): array {
	$names = array_map( static fn( $id ) => get_term( (int) $id )->name, wp_get_object_terms( is_object( $post ) ? $post->ID : $post, Vfd_Store::TAXONOMY, array( 'fields' => 'ids' ) ) );
	sort( $names );
	return $names;
}

/* ---------------------------------------------------------------- kategoriat (#19) */

test(
	'kategoriat: the first sync creates the five kategoriat in every language, linked as translations',
	function () {
		sync_setup( array() );
		run_sync();
		assert_same( array( 'Elämykset ja hyvinvointi', 'Kulttuuri ja nähtävyydet', 'Luonto ja ulkoilu', 'Majoitus', 'Ruoka ja ostokset' ), kategoriat( 'fi' ) );
		assert_same( array( 'Accommodation', 'Culture and sights', 'Experiences and wellbeing', 'Food and shopping', 'Nature and outdoors' ), kategoriat( 'en' ) );
		assert_same( 5, count( kategoriat( 'uk' ) ) );
		$fi = get_terms(
			array(
				'taxonomy'   => Vfd_Store::TAXONOMY,
				'hide_empty' => false,
				'lang'       => 'fi',
				'name'       => 'Majoitus',
			)
		)[0];
		assert_same( 'Accommodation', get_term( pll_get_term( $fi->term_id, 'en' ) )->name );
		assert_same( 'Проживання', get_term( pll_get_term( $fi->term_id, 'uk' ) )->name );
	}
);

test(
	'kategoriat: a later sync creates no duplicates, also after the editor renamed one',
	function () {
		sync_setup( array() );
		run_sync();
		$fi = get_terms(
			array(
				'taxonomy'   => Vfd_Store::TAXONOMY,
				'hide_empty' => false,
				'lang'       => 'fi',
				'name'       => 'Majoitus',
			)
		)[0];
		wp_update_term( $fi->term_id, Vfd_Store::TAXONOMY, array( 'name' => 'Majoittuminen' ) );
		run_sync();
		assert_same( 15, count( kategoriat() ) );
		assert_true( in_array( 'Majoittuminen', kategoriat( 'fi' ), true ) );
	}
);

test(
	'kategoriat: a kategoria the editor deleted in every language stays deleted',
	function () {
		sync_setup( array() );
		run_sync();
		foreach ( get_terms(
			array(
				'taxonomy'   => Vfd_Store::TAXONOMY,
				'hide_empty' => false,
				'lang'       => '',
			)
		) as $term ) {
			if ( in_array( $term->name, array( 'Ruoka ja ostokset', 'Food and shopping', 'Їжа та покупки' ), true ) ) {
				wp_delete_term( $term->term_id, Vfd_Store::TAXONOMY );
			}
		}
		run_sync();
		assert_same( array( 'Elämykset ja hyvinvointi', 'Kulttuuri ja nähtävyydet', 'Luonto ja ulkoilu', 'Majoitus' ), kategoriat( 'fi' ) );
		assert_same( 12, count( kategoriat() ) );
	}
);

test(
	'kategoriat: a new site language gets translations of the kategoriat, with the English names',
	function () {
		sync_setup( array() );
		run_sync();
		$GLOBALS['wpt']['pll']['languages'][] = 'sv';
		run_sync();
		assert_same( array( 'Accommodation', 'Culture and sights', 'Experiences and wellbeing', 'Food and shopping', 'Nature and outdoors' ), kategoriat( 'sv' ) );
		$fi = get_terms(
			array(
				'taxonomy'   => Vfd_Store::TAXONOMY,
				'hide_empty' => false,
				'lang'       => 'fi',
				'name'       => 'Majoitus',
			)
		)[0];
		assert_same( 'Accommodation', get_term( pll_get_term( $fi->term_id, 'sv' ) )->name );
		assert_same( 20, count( kategoriat() ) );
	}
);

test(
	'kategoriat: without Polylang the kategoriat are created once in the site language',
	function () {
		sync_setup( array(), array(), false );
		run_sync();
		run_sync();
		assert_same( array( 'Elämykset ja hyvinvointi', 'Kulttuuri ja nähtävyydet', 'Luonto ja ulkoilu', 'Majoitus', 'Ruoka ja ostokset' ), kategoriat() );
	}
);

test(
	'kategoriat: a kategoria the editor deleted in one language is not recreated there when a language is added',
	function () {
		sync_setup( array() );
		run_sync();
		wp_delete_term(
			get_terms(
				array(
					'taxonomy'   => Vfd_Store::TAXONOMY,
					'hide_empty' => false,
					'lang'       => 'fi',
					'name'       => 'Ruoka ja ostokset',
				)
			)[0]->term_id,
			Vfd_Store::TAXONOMY
		);
		$GLOBALS['wpt']['pll']['languages'][] = 'sv';
		run_sync();
		assert_same( 4, count( kategoriat( 'fi' ) ) );
		assert_same( 5, count( kategoriat( 'sv' ) ) );
	}
);

test(
	'kategoriat: an editor\'s own kategoria with the same name is taken into use',
	function () {
		sync_setup( array( fixture( METSO ) ) );
		$own = wpt_add_term( Vfd_Store::TAXONOMY, 'Majoitus', 'fi' );
		run_sync();
		assert_same( 15, count( kategoriat() ) );
		assert_same( 'Accommodation', get_term( pll_get_term( $own, 'en' ) )->name );
		assert_same( array( $own ), wp_get_object_terms( kohde( METSO )->ID, Vfd_Store::TAXONOMY ) );
	}
);

/* ---------------------------------------------------------------- kohteet kategorioihin (#20) */

function sakyla_sync(): Fake_Client {
	$client = sync_setup( array_merge( sakyla_products(), array( harjureitti() ) ), array( 'always_ids' => array( HARJU ) ) );
	run_sync();
	return $client;
}

test(
	'kategoriat: the kohteet of Säkylä get the kategoriat of their DataHub tags',
	function () {
		sakyla_sync();
		assert_same( array( 'Majoitus' ), kategoriat_of( kohde( METSO ) ) );
		assert_same( array( 'Accommodation' ), kategoriat_of( kohde( COTTAGE, 'en' ) ), 'pet_friendly is not a kategoria' );
		assert_same( array( 'Luonto ja ulkoilu' ), kategoriat_of( kohde( FISHING ) ) );
		assert_same( array( 'Luonto ja ulkoilu' ), kategoriat_of( kohde( SUP ) ) );
		assert_same( array( 'Luonto ja ulkoilu' ), kategoriat_of( kohde( HARJU ) ) );
		assert_same( array( 'Kulttuuri ja nähtävyydet' ), kategoriat_of( kohde( CHURCH ) ) );
	}
);

test(
	'kategoriat: machine translated versions get the kategoriat in their own language',
	function () {
		sakyla_sync();
		assert_same( array( 'Проживання' ), kategoriat_of( kohde( METSO, 'uk' ) ) );
		assert_same( array( 'Accommodation' ), kategoriat_of( kohde( METSO, 'en' ) ) );
		assert_same( array( 'Culture and sights' ), kategoriat_of( kohde( CHURCH, 'en' ) ), 'church has only a fi text' );
	}
);

test(
	'kategoriat: a kohde can be in several kategoriat',
	function () {
		$metso                = fixture( METSO );
		$metso['productTags'] = array( array( 'tag' => 'cottages_villas' ), array( 'tag' => 'fishing_hunting' ), array( 'tag' => 'sauna_experience' ) );
		sync_setup( array( $metso ) );
		run_sync();
		assert_same( array( 'Elämykset ja hyvinvointi', 'Luonto ja ulkoilu', 'Majoitus' ), kategoriat_of( kohde( METSO ) ) );
	}
);

test(
	'kategoriat: without a tag that has a kategoria the kohdetyyppi decides, otherwise none',
	function () {
		$sup                   = fixture( SUP );
		$sup['productTags']    = array( array( 'tag' => 'pet_friendly' ) );
		$church                = fixture( CHURCH );
		$church['productTags'] = array();
		$church['type']        = 'venue';
		sync_setup( array( $sup, $church ) );
		run_sync();
		assert_same( array( 'Elämykset ja hyvinvointi' ), kategoriat_of( kohde( SUP ) ), 'experience' );
		assert_same( array(), kategoriat_of( kohde( CHURCH ) ), 'venue has no kategoria' );
	}
);

test(
	'kategoriat: what the editor changes or removes is not touched by later syncs',
	function () {
		$client  = sakyla_sync();
		$culture = get_terms(
			array(
				'taxonomy'   => Vfd_Store::TAXONOMY,
				'hide_empty' => false,
				'lang'       => 'fi',
				'name'       => 'Kulttuuri ja nähtävyydet',
			)
		)[0];
		wp_set_object_terms( kohde( METSO )->ID, array( $culture->term_id ), Vfd_Store::TAXONOMY );
		editor_saves( kohde( METSO )->ID );
		wp_set_object_terms( kohde( SUP )->ID, array(), Vfd_Store::TAXONOMY );
		editor_saves( kohde( SUP )->ID );
		$client->products = array_map( static fn( $p ) => renamed( $p, 'fi', $p['productInformations'][0]['name'] . ' 2' ), array_merge( sakyla_products(), array( harjureitti() ) ) );
		run_sync();
		assert_same( array( 'Kulttuuri ja nähtävyydet' ), kategoriat_of( kohde( METSO ) ) );
		assert_same( array( 'Culture and sights' ), kategoriat_of( kohde( METSO, 'en' ) ) );
		assert_same( array(), kategoriat_of( kohde( SUP ) ) );
		assert_same( array(), kategoriat_of( kohde( SUP, 'en' ) ) );
	}
);

test(
	'kategoriat: a DataHub-kohde that already has kategoriat keeps them',
	function () {
		sync_setup( array( fixture( METSO ) ) );
		$own = wpt_add_term( Vfd_Store::TAXONOMY, 'Omat', 'fi' );
		run_sync(); // creates the kohde and assigns
		foreach ( Vfd_Store::group( METSO ) as $post_id ) {
			delete_post_meta( $post_id, Vfd_Categories::META_ASSIGNED ); // as before this feature
		}
		wp_set_object_terms( kohde( METSO )->ID, array( $own ), Vfd_Store::TAXONOMY );
		run_sync();
		assert_same( array( 'Omat' ), kategoriat_of( kohde( METSO ) ) );
	}
);

test(
	'kategoriat: a käsin lisätty kohde gets no kategoriat by itself',
	function () {
		sakyla_sync();
		$id = manual_kohde( 'Katismaan saari', 'fi', array(), '<!-- wp:paragraph --><p>Saari</p><!-- /wp:paragraph -->' );
		editor_saves( $id );
		run_sync();
		assert_same( array(), kategoriat_of( $id ) );
		foreach ( Vfd_Lang::translations( $id ) as $post_id ) {
			assert_same( array(), kategoriat_of( $post_id ) );
		}
	}
);
