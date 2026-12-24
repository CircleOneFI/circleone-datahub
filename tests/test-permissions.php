<?php
declare(strict_types=1);

/**
 * Saving one language version writes to the others (piilotus, kategoriat,
 * shared fields). A logged-in user changes only the versions they may edit.
 * Cron and WP-CLI have no user and act as the site, like the sync.
 */

/** A käsin lisätty kohde in Finnish and English, linked as language versions. */
function two_versions(): array {
	$fi = manual_kohde( 'Kesäkahvila', 'fi', array( 'vfd_phone' => '040 000 0001' ) );
	$en = manual_kohde( 'Summer café', 'en', array( 'vfd_phone' => '040 000 0001' ) );
	Vfd_Lang::link(
		array(
			'fi' => $fi,
			'en' => $en,
		)
	);
	return array( $fi, $en );
}

test(
	'oikeudet: hiding your own version does not hide a version you may not edit',
	function () {
		sync_setup( array() );
		[$fi, $en] = two_versions();
		$user      = log_in( 'contributor' );
		written_by( $en, $user, 'draft' );

		editor_saves( $en, array( Vfd_Fields::HIDE => 1 ) );

		assert_same( 'publish', get_post( $fi )->post_status, 'the published Finnish version of another user' );
		assert_same( false, (bool) field( $fi, Vfd_Fields::HIDE ) );
		assert_same( true, (bool) field( $en, Vfd_Fields::HIDE ), 'your own version is hidden' );
	}
);

test(
	'oikeudet: saving your own version does not copy its fields to a version you may not edit',
	function () {
		sync_setup( array() );
		[$fi, $en] = two_versions();
		$user      = log_in( 'contributor' );
		written_by( $fi, $user, 'draft' );

		editor_saves( $fi, array( 'vfd_phone' => '050 999 9999' ) );

		assert_same( '040 000 0001', field( $en, 'vfd_phone' ), 'the published English version of another user' );
	}
);

test(
	'oikeudet: a toimittaja who may edit every version still changes them all',
	function () {
		sync_setup( array() );
		[$fi, $en] = two_versions();
		log_in( 'editor' );

		editor_saves(
			$fi,
			array(
				'vfd_phone'      => '050 999 9999',
				Vfd_Fields::HIDE => 1,
			)
		);

		assert_same( '050 999 9999', field( $en, 'vfd_phone' ) );
		assert_same( 'draft', get_post( $en )->post_status );
		editor_saves( $en, array( Vfd_Fields::HIDE => 0 ) );
		assert_same( 'publish', get_post( $fi )->post_status );
		assert_same( 'publish', get_post( $en )->post_status );
	}
);

test(
	'oikeudet: lifting piilotus without the right to publish leaves the kohde waiting for review',
	function () {
		sync_setup( array() );
		[$fi, $en] = two_versions();
		editor_saves( $fi, array( Vfd_Fields::HIDE => 1 ) ); // hidden by the site: both are drafts that were published
		$user = log_in( 'contributor' );
		written_by( $fi, $user );
		written_by( $en, $user );

		editor_saves( $fi, array( Vfd_Fields::HIDE => 0 ), array( 'post_title' => 'Tarkistamaton nimi' ) );

		assert_same( 'pending', get_post( $fi )->post_status );
		assert_same( 'pending', get_post( $en )->post_status );
	}
);

/* ---------------------------------------------------------------- the sync acts as the site */

test(
	'oikeudet: a Polylang link a contributor adds to a DataHub-kohde does not make the sync write to other posts',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		run_sync();
		$group = Vfd_Store::group( SUP );
		$page  = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Sivu',
				'post_content' => '<p>Sivun teksti</p>',
			)
		);
		pll_set_post_language( $page, 'en' );
		$user = log_in( 'contributor' );
		$own  = manual_kohde( 'Oma luonnos', 'uk' );
		written_by( $own, $user, 'draft' );
		Vfd_Lang::link(
			array(
				'uk' => $own,
				'fi' => $group['fi'],
				'en' => $page,
			)
		); // what Polylang saves for the contributor: it checks the language of the linked posts only
		log_out();

		run_sync();

		assert_same( $group, Vfd_Store::group( SUP ) );
		assert_same( 'Sivu', get_post( $page )->post_title );
		assert_same( '<p>Sivun teksti</p>', get_post( $page )->post_content );
		assert_same( '', get_post_meta( $page, Vfd_Fields::SOURCE, true ) );
		assert_same( 'manual', field( $own, Vfd_Fields::SOURCE ) );
		foreach ( array( 'en', 'uk' ) as $lang ) {
			assert_same( 'publish', get_post( $group[ $lang ] )->post_status, $lang );
			assert_same( false, Vfd_Store::is_departed( $group[ $lang ] ), $lang );
		}
	}
);

test(
	'oikeudet: a DataHub-id a contributor types into their own kohde does not take a trashed version\'s place',
	function () {
		sync_setup( array( fixture( METSO ) ) );
		run_sync();
		editor_saves( kohde( METSO )->ID, array( Vfd_Fields::EXTRA_INFO => '<p>Toimittajan teksti</p>' ) );
		run_sync( Vfd_Sync_Mode::Incremental );
		$group = Vfd_Store::group( METSO );
		$extra = array_map( static fn( $id ) => field( $id, Vfd_Fields::EXTRA_INFO ), $group );
		wp_trash_post( $group['fi'] );
		$user = log_in( 'contributor' );
		$own  = manual_kohde( 'Oma kohde', 'fi' );
		written_by( $own, $user, 'pending' );
		editor_saves(
			$own,
			array(
				Vfd_Fields::DATAHUB_ID => METSO,
				Vfd_Fields::EXTRA_INFO => '<p>Contributorin teksti</p>',
			)
		);
		log_out();

		run_sync();

		assert_same( $group, Vfd_Store::group( METSO ) );
		assert_same( 'manual', field( $own, Vfd_Fields::SOURCE ) );
		foreach ( array( 'en', 'uk' ) as $lang ) {
			assert_same( $extra[ $lang ], field( $group[ $lang ], Vfd_Fields::EXTRA_INFO ), $lang );
		}
	}
);
