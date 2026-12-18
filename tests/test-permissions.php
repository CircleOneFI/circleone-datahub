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
