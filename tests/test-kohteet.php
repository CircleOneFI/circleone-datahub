<?php
declare(strict_types=1);

/* ---------------------------------------------------------------- poistuneet (#7) */

test(
	'poistunut: täysi synkronointi drafts and marks a kohde gone from DataHub, and deletes nothing',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		run_sync();
		$client->products = array_values( array_filter( sakyla_products(), static fn( $p ) => $p['id'] !== METSO ) );
		$state            = run_sync();
		assert_same( 1, $state['counts']['departed'] );
		assert_same( 'draft', kohde( METSO )->post_status );
		assert_true( Vfd_Store::is_departed( kohde( METSO )->ID ) );
		assert_same( 5, count( kohteet() ), 'nothing deleted' );
	}
);

test(
	'poistunut: a kohde that returns to DataHub is published again',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		run_sync();
		$client->products = array_values( array_filter( sakyla_products(), static fn( $p ) => $p['id'] !== METSO ) );
		run_sync();
		$client->products = sakyla_products();
		run_sync();
		assert_same( 'publish', kohde( METSO )->post_status );
		assert_same( false, Vfd_Store::is_departed( kohde( METSO )->ID ) );
	}
);

test(
	'poistunut: a returning kohde gets back the status it had, not always publish',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		run_sync();
		wp_update_post(
			array(
				'ID'          => kohde( METSO )->ID,
				'post_status' => 'private',
			)
		);
		wp_update_post(
			array(
				'ID'          => kohde( SUP )->ID,
				'post_status' => 'draft',
			)
		);
		$client->products = array_values( array_filter( sakyla_products(), static fn( $p ) => ! in_array( $p['id'], array( METSO, SUP ), true ) ) );
		run_sync();
		assert_same( 'draft', kohde( METSO )->post_status );
		$client->products = sakyla_products();
		run_sync();
		assert_same( 'private', kohde( METSO )->post_status, 'private stays private' );
		assert_same( 'draft', kohde( SUP )->post_status, 'an editor\'s draft stays a draft' );
		assert_same( false, Vfd_Store::is_departed( kohde( SUP )->ID ) );
	}
);

test(
	'poistunut: muutossynkronointi never marks kohteet poistunut',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		run_sync();
		$client->products = array();
		run_sync( Vfd_Sync_Mode::Incremental );
		assert_same( 5, count( kohteet( null, array( 'publish' ) ) ) );
	}
);

test(
	'poistunut: an empty DataHub answer marks nothing poistunut',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		run_sync();
		$client->products = array();
		run_sync();
		assert_same( 5, count( kohteet( null, array( 'publish' ) ) ) );
	}
);

/* ---------------------------------------------------------------- piilotettu (#7) */

test(
	'piilotettu: a piilotettu kohde is drafted and the sync never publishes it',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		run_sync();
		editor_saves( kohde( SUP )->ID, array( Vfd_Fields::HIDE => 1 ) );
		assert_same( 'draft', kohde( SUP )->post_status );

		$client->products = array_map( static fn( $p ) => $p['id'] === SUP ? renamed( $p, 'fi', 'SUP uusi nimi' ) : $p, sakyla_products() );
		run_sync();
		run_sync( Vfd_Sync_Mode::Incremental );
		assert_same( 'draft', kohde( SUP )->post_status );
		assert_same( 'SUP uusi nimi', kohde( SUP )->post_title, 'DataHub-kentät still update' );
	}
);

test(
	'piilotettu: a piilotettu poistunut kohde stays hidden when it returns',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		run_sync();
		editor_saves( kohde( SUP )->ID, array( Vfd_Fields::HIDE => 1 ) );
		$client->products = array_values( array_filter( sakyla_products(), static fn( $p ) => $p['id'] !== SUP ) );
		run_sync();
		$client->products = sakyla_products();
		run_sync();
		assert_same( 'draft', kohde( SUP )->post_status );
	}
);

test(
	'piilotettu: lifting piilotus publishes the kohde again',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		editor_saves( kohde( SUP )->ID, array( Vfd_Fields::HIDE => 1 ) );
		editor_saves( kohde( SUP )->ID, array( Vfd_Fields::HIDE => 0 ) );
		assert_same( 'publish', kohde( SUP )->post_status );
	}
);

test(
	'piilotettu: piilotus applies to every language version',
	function () {
		sync_setup( sakyla_products() );
		run_sync();
		editor_saves( kohde( SUP, 'en' )->ID, array( Vfd_Fields::HIDE => 1 ) );
		foreach ( array( 'fi', 'en', 'uk' ) as $lang ) {
			assert_same( 'draft', kohde( SUP, $lang )->post_status, $lang );
			assert_same( true, (bool) field( kohde( SUP, $lang ), Vfd_Fields::HIDE ), $lang );
		}
	}
);

/* ---------------------------------------------------------------- roskakori (#7) */

test(
	'roskakori: the sync neither restores nor recreates a kohde in the trash',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		run_sync();
		wp_trash_post( kohde( CHURCH )->ID );
		$client->products = array_map( static fn( $p ) => $p['id'] === CHURCH ? renamed( $p, 'fi', 'Säkylän kirkko (uusi)' ) : $p, sakyla_products() );
		run_sync();
		run_sync( Vfd_Sync_Mode::Incremental );
		assert_same( 'trash', kohde( CHURCH )->post_status );
		assert_same( 4, count( kohteet() ), 'no new copy' );
	}
);

test(
	'roskakori: a trashed language version is not recreated by konekäännös',
	function () {
		sync_setup( sakyla_products() );
		run_sync();
		wp_trash_post( kohde( CHURCH, 'uk' )->ID );
		Fake_Translator::reset();
		run_sync();
		assert_same( 'trash', kohde( CHURCH, 'uk' )->post_status );
		assert_same( array(), array_filter( Fake_Translator::$sent, static fn( $s ) => $s['target'] === 'uk' && str_contains( $s['text'], 'kirkko' ) ) );
	}
);

/* ---------------------------------------------------------------- käsin lisätyt (#11) */

test(
	'käsin lisätty: the sync never touches a käsin lisätty kohde',
	function () {
		sync_setup( sakyla_products(), array(), false );
		$id = manual_kohde( 'Katismaan saari', 'fi', array( 'vfd_phone' => '040 123 4567' ) );
		run_sync();
		run_sync();
		assert_same( 'publish', get_post_status( $id ) );
		assert_same( 'Katismaan saari', get_post( $id )->post_title );
		assert_same( '040 123 4567', field( $id, 'vfd_phone' ) );
		assert_same( 'manual', field( $id, Vfd_Fields::SOURCE ) );
		assert_same( false, Vfd_Store::is_departed( $id ) );
	}
);

test(
	'käsin lisätty: a new kohde saved by an editor is marked käsin lisätty',
	function () {
		sync_setup( array(), array(), false );
		$id = wp_insert_post(
			array(
				'post_type'   => Vfd_Store::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => 'Köyliönjärven retkiluistelurata',
			)
		);
		editor_saves( $id );
		assert_same( Vfd_Source::Manual, Vfd_Source::of_post( $id ) );
	}
);

test(
	'käsin lisätty: a DataHub-id makes it a DataHub-kohde and keeps the paikalliset kentät',
	function () {
		sync_setup( sakyla_products(), array(), false );
		$term = wpt_add_term( Vfd_Store::TAXONOMY, 'Nähtävyydet' );
		$id   = manual_kohde(
			'Kirkko',
			'fi',
			array(
				Vfd_Fields::EXTRA_INFO => '<p>Avoinna kesäisin</p>',
				'vfd_phone'            => '000',
			)
		);
		wp_set_object_terms( $id, array( $term ), Vfd_Store::TAXONOMY );
		editor_saves( $id, array( Vfd_Fields::DATAHUB_ID => strtoupper( CHURCH ) ) );
		run_sync();

		assert_same( 5, count( kohteet() ), 'no duplicate' );
		assert_same( $id, kohde( CHURCH )->ID );
		assert_same( 'datahub', field( $id, Vfd_Fields::SOURCE ) );
		assert_same( 'Säkylän kirkko', get_post( $id )->post_title, 'DataHub-kentät overwritten' );
		assert_same( '+359400000004', field( $id, 'vfd_phone' ), 'DataHub phone replaces the editor\'s' );
		assert_same( '<p>Avoinna kesäisin</p>', field( $id, Vfd_Fields::EXTRA_INFO ) );
		assert_same( array( $term ), wp_get_object_terms( $id, Vfd_Store::TAXONOMY ) );
	}
);

test(
	'käsin lisätty: a DataHub-id makes every language version of it a version of the DataHub-kohde',
	function () {
		sync_setup( sakyla_products() );
		$fi = manual_kohde( 'Kirkko', 'fi' );
		$en = manual_kohde( 'Church', 'en' );
		Vfd_Lang::link(
			array(
				'fi' => $fi,
				'en' => $en,
			)
		);
		log_in( 'editor' );
		editor_saves( $fi, array( Vfd_Fields::DATAHUB_ID => CHURCH ) );
		log_out();
		run_sync();

		$group = Vfd_Store::group( CHURCH );
		assert_same( array( $fi, $en ), array( $group['fi'], $group['en'] ) );
		assert_same( 'datahub', field( $en, Vfd_Fields::SOURCE ) );
		assert_same( 5, count( kohteet( 'en' ) ), 'no duplicate' );
	}
);

test(
	'käsin lisätty: a DataHub-id reaches only the language versions its user may edit',
	function () {
		sync_setup( sakyla_products() );
		$fi   = manual_kohde( 'Kirkko', 'fi' );
		$en   = manual_kohde( 'Church', 'en' );
		$user = log_in( 'contributor' );
		written_by( $fi, $user, 'draft' );
		Vfd_Lang::link(
			array(
				'fi' => $fi,
				'en' => $en,
			)
		);
		editor_saves( $fi, array( Vfd_Fields::DATAHUB_ID => CHURCH ) );

		assert_same( CHURCH, field( $fi, Vfd_Fields::DATAHUB_ID ) );
		assert_same( '', (string) field( $en, Vfd_Fields::DATAHUB_ID ), 'the published English version of another user' );
	}
);

/* ---------------------------------------------------------------- kategoriat (#12) */

test(
	'kategoriat: the sync never changes an editor\'s kategoriat',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		run_sync();
		$a = wpt_add_term( Vfd_Store::TAXONOMY, 'Majoitus' );
		$b = wpt_add_term( Vfd_Store::TAXONOMY, 'Ravintolat' );
		wp_set_object_terms( kohde( METSO )->ID, array( $a, $b ), Vfd_Store::TAXONOMY );
		$client->products = array_map( static fn( $p ) => $p['id'] === METSO ? renamed( $p, 'fi', 'Metso' ) : $p, sakyla_products() );
		run_sync();
		run_sync( Vfd_Sync_Mode::Incremental );
		assert_same( array( $a, $b ), wp_get_object_terms( kohde( METSO )->ID, Vfd_Store::TAXONOMY ) );
	}
);

test(
	'kategoriat: a new language version gets the translated kategoriat of the Finnish version',
	function () {
		sync_setup( sakyla_products() );
		$fi = wpt_add_term( Vfd_Store::TAXONOMY, 'Majoitus', 'fi' );
		$en = wpt_add_term( Vfd_Store::TAXONOMY, 'Accommodation', 'en' );
		$GLOBALS['wpt']['pll']['term_groups'][ $fi ] = array(
			'fi' => $fi,
			'en' => $en,
		);
		$GLOBALS['wpt']['pll']['term_groups'][ $en ] = array(
			'fi' => $fi,
			'en' => $en,
		);
		$id = manual_kohde( 'Leirintäalue' );
		wp_set_object_terms( $id, array( $fi ), Vfd_Store::TAXONOMY );
		run_sync();
		$en_id = Vfd_Store::versions( $id )['en'] ?? 0;
		assert_true( $en_id > 0, 'en version machine translated' );
		assert_same( array( $en ), wp_get_object_terms( $en_id, Vfd_Store::TAXONOMY ) );
	}
);
