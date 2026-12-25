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
	'oikeudet: choosing the page of a kohde reaches only the versions the user may edit',
	function () {
		sync_setup( array() );
		[$fi, $en] = two_versions();
		$page      = a_page( 'Melonta' );
		$user      = log_in( 'contributor' );
		written_by( $en, $user, 'draft' );

		editor_saves( $en, array( Vfd_Fields::PAGE => $page ) );

		assert_same( $page, field( $en, Vfd_Fields::PAGE ) );
		assert_same( null, field( $fi, Vfd_Fields::PAGE ), 'the published Finnish version of another user' );
	}
);

test(
	'oikeudet: a user learns nothing of a page they may not read through the page of a kohde',
	function () {
		sync_setup( array() );
		$kohde  = manual_kohde( 'Kesäkahvila' );
		$secret = a_page( 'Koulun lakkautus', 'fi', 'draft' );
		$public = a_page( 'Melonta' );
		$user   = log_in( 'contributor' );
		written_by( $kohde, $user, 'draft' );

		editor_saves( $kohde, array( Vfd_Fields::PAGE => $secret ) );
		assert_same( '', field( $kohde, Vfd_Fields::PAGE ), 'an unpublished page of another user is not taken' );
		editor_saves( $kohde, array( Vfd_Fields::PAGE => $public ) );
		assert_same( $public, field( $kohde, Vfd_Fields::PAGE ), 'a published page is' );

		log_out();
		editor_saves( $kohde, array( Vfd_Fields::PAGE => $secret ) );
		assert_same( $secret, field( $kohde, Vfd_Fields::PAGE ), 'the site itself is not limited' );

		log_in( 'contributor' );
		written_by( $kohde, get_current_user_id(), 'draft' );
		$column = column_of( 'vfd_page', $kohde );
		assert_true( ! str_contains( $column, 'Koulun lakkautus' ), 'the list of kohteet does not show its name' );
		assert_contains( 'julkaisematon sivu', $column );
		editor_saves( $kohde, array( Vfd_Fields::PAGE => $secret ) );
		assert_same( $secret, field( $kohde, Vfd_Fields::PAGE ), 'saving the form again keeps the page a toimittaja chose' );

		log_in( 'editor' );
		assert_contains( '>Koulun lakkautus</a>', column_of( 'vfd_page', $kohde ), 'a toimittaja may read the draft' );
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
		assert_same( Vfd_Source::Manual, Vfd_Source::of_post( $own ) );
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

/* ---------------------------------------------------------------- scheduled versions */

test(
	'oikeudet: when cron publishes a scheduled version, the save reaches only the versions its author may edit',
	function () {
		sync_setup( array() );
		[$fi, $en] = two_versions();
		log_in( 'editor' );
		editor_saves( $en, array( Vfd_Fields::HIDE => 1 ) ); // the toimittaja hides the kohde: both versions are drafts
		$user = log_in( 'author' );
		written_by( $fi, $user );
		editor_saves(
			$fi,
			array(
				Vfd_Fields::HIDE => 0,
				'vfd_phone'      => '050 999 9999',
			),
			array( 'post_status' => 'future' )
		);

		cron_publishes( $fi );

		assert_same( 'draft', get_post( $en )->post_status, 'the English version the author may not edit' );
		assert_same( true, (bool) field( $en, Vfd_Fields::HIDE ) );
		assert_same( '040 000 0001', field( $en, 'vfd_phone' ) );
	}
);

test(
	'oikeudet: when cron publishes a scheduled version, its DataHub-id does not reach the other versions',
	function () {
		sync_setup( sakyla_products() );
		[$fi, $en] = two_versions();
		$user      = log_in( 'author' );
		written_by( $fi, $user, 'future' );
		log_in( 'editor' );
		update_field( Vfd_Fields::key( Vfd_Fields::DATAHUB_ID ), CHURCH, $fi ); // a toimittaja gave the author's version the id

		cron_publishes( $fi );

		assert_same( '', (string) field( $en, Vfd_Fields::DATAHUB_ID ) );
	}
);

/* ---------------------------------------------------------------- DataHub-id and source */

test(
	'oikeudet: only a toimittaja gives a kohde its DataHub-id or changes its source',
	function () {
		sync_setup( sakyla_products() );
		$user = log_in( 'author' );
		$id   = manual_kohde( 'Kirkko' );
		written_by( $id, $user );

		editor_saves(
			$id,
			array(
				Vfd_Fields::DATAHUB_ID => CHURCH,
				Vfd_Fields::SOURCE     => 'datahub',
			)
		);
		assert_same( '', (string) field( $id, Vfd_Fields::DATAHUB_ID ) );
		assert_same( 'manual', field( $id, Vfd_Fields::SOURCE ) );

		log_in( 'editor' );
		editor_saves( $id, array( Vfd_Fields::DATAHUB_ID => CHURCH ) );
		assert_same( CHURCH, field( $id, Vfd_Fields::DATAHUB_ID ) );
	}
);

test(
	'oikeudet: over REST only a toimittaja may change the DataHub-id, the source or the konekäännös flag',
	function () {
		sync_setup( array() );
		Vfd_Store::register();
		$author = log_in( 'author' );
		$id     = manual_kohde( 'Kirkko' );
		written_by( $id, $author );
		$editor = log_in( 'editor' );
		foreach ( array( Vfd_Fields::SOURCE, Vfd_Fields::DATAHUB_ID, Vfd_Store::META_MACHINE_TRANSLATED ) as $key ) {
			assert_same( false, wpt_may_edit_post_meta( $author, $id, $key ), "author: $key" );
			assert_same( true, wpt_may_edit_post_meta( $editor, $id, $key ), "editor: $key" );
		}
	}
);

test(
	'oikeudet: Polylang copies the DataHub-id and the source to a new translation only for a toimittaja',
	function () {
		sync_setup( array() );
		$keys = array( Vfd_Fields::SOURCE, Vfd_Fields::DATAHUB_ID, 'vfd_phone' );
		log_in( 'contributor' );
		assert_same( array( 'vfd_phone' ), apply_filters( 'pll_copy_post_metas', $keys, false, 1, 2, 'en' ) );
		log_in( 'editor' );
		assert_same( $keys, apply_filters( 'pll_copy_post_metas', $keys, false, 1, 2, 'en' ) );
	}
);

test(
	'oikeudet: a DataHub-id under another spelling of the field name does not adopt a kohde',
	function () {
		sync_setup( sakyla_products() );
		$user = log_in( 'contributor' );
		$own  = manual_kohde( 'Oma kohde' );
		written_by( $own, $user, 'draft' );
		add_post_meta( $own, 'VFD_DATAHUB_ID', CHURCH ); // the Custom Fields box: a key WordPress does not know, which MySQL matches whatever its case
		log_out();

		run_sync();

		assert_same( false, in_array( $own, Vfd_Store::group( CHURCH ), true ) );
		assert_same( 'Oma kohde', get_post( $own )->post_title );
		assert_same( Vfd_Source::Manual, Vfd_Source::of_post( $own ) );
	}
);

test(
	'oikeudet: the versions cron translates for a käsin lisätty kohde belong to its author, who may hide them',
	function () {
		sync_setup( array() );
		$author = log_in( 'author' );
		$fi     = manual_kohde( 'Kesäkahvila' );
		written_by( $fi, $author );
		log_out();
		Vfd_Translations::run_manual_event( $fi ); // the event a publish schedules
		$versions = Vfd_Store::versions( $fi );
		assert_same( array( 'en', 'uk' ), array_values( array_diff( array_keys( $versions ), array( 'fi' ) ) ) );
		foreach ( array( 'en', 'uk' ) as $lang ) {
			assert_same( $author, get_post( $versions[ $lang ] )->post_author, "author of $lang" );
		}

		$GLOBALS['wpt']['user'] = array(
			'id'   => $author,
			'caps' => $GLOBALS['wpt']['users'][ $author ],
		); // the same author logs in again
		editor_saves( $fi, array( Vfd_Fields::HIDE => true ) );
		foreach ( $versions as $lang => $id ) {
			assert_same( 'draft', get_post( $id )->post_status, "hidden: $lang" );
		}
	}
);

test(
	'oikeudet: the versions the sync translates for a DataHub-kohde belong to no user',
	function () {
		sync_setup( array( fixture( METSO ) ) );
		run_sync();
		assert_same( 0, kohde( METSO, 'uk' )->post_author );
	}
);

/** A Contributor's pending Finnish kohde, linked with Polylang to the given posts. */
function contributors_linked_kohde( array $links, array $fields = array() ): int {
	$contributor = log_in( 'contributor' );
	$x           = wp_insert_post(
		array(
			'post_type'    => Vfd_Store::POST_TYPE,
			'post_status'  => 'pending',
			'post_title'   => 'Oma kohde',
			'post_content' => '',
		)
	);
	written_by( $x, $contributor );
	pll_set_post_language( $x, 'fi' );
	editor_saves( $x, $fields );
	pll_save_post_translations( array( 'fi' => $x ) + $links ); // Polylang checks edit_post on the saved post only
	return $x;
}

test(
	'oikeudet: an editor publishing a Contributor\'s kohde does not write into a DataHub-kohde the Contributor linked with Polylang',
	function () {
		sync_setup( sakyla_products() );
		run_sync();
		$en    = kohde( SUP, 'en' )->ID;
		$phone = field( $en, 'vfd_phone' );
		$terms = wp_get_object_terms( $en, Vfd_Store::TAXONOMY, array( 'fields' => 'ids' ) );
		$x     = contributors_linked_kohde(
			array( 'en' => $en ),
			array(
				'vfd_phone' => '0700 666 666',
				'vfd_email' => 'hyokkaaja@example.invalid',
			)
		);

		log_in( 'editor' );
		editor_saves( $x, array(), array( 'post_status' => 'publish' ) );

		assert_same( $phone, field( $en, 'vfd_phone' ), 'DataHub-kentät' );
		assert_same( $terms, wp_get_object_terms( $en, Vfd_Store::TAXONOMY, array( 'fields' => 'ids' ) ), 'kategoriat' );
		assert_same( 'publish', get_post_status( $en ) );
	}
);

test(
	'oikeudet: an editor publishing a Contributor\'s kohde does not lift the piilotus of a DataHub-kohde the Contributor linked',
	function () {
		sync_setup( sakyla_products() );
		run_sync();
		$fi = kohde( SUP, 'fi' )->ID;
		$en = kohde( SUP, 'en' )->ID;
		log_in( 'editor' );
		editor_saves( $fi, array( Vfd_Fields::HIDE => true ) );
		assert_same( 'draft', get_post_status( $en ) );
		$x = contributors_linked_kohde( array( 'en' => $en ) );

		log_in( 'editor' );
		editor_saves( $x, array(), array( 'post_status' => 'publish' ) );

		assert_same( 'draft', get_post_status( $en ), 'still hidden' );
		assert_true( Vfd_Store::is_hidden( $en ) );
	}
);

test(
	'oikeudet: a DataHub-id an editor gives a Contributor\'s kohde does not reach another user\'s kohde the Contributor linked',
	function () {
		sync_setup( sakyla_products() );
		$author = log_in( 'author' );
		$other  = manual_kohde( 'Someone else\'s board rental', 'en' );
		written_by( $other, $author );
		$x = contributors_linked_kohde( array( 'en' => $other ) );

		log_in( 'editor' );
		editor_saves( $x, array( Vfd_Fields::DATAHUB_ID => SUP ), array( 'post_status' => 'publish' ) );
		log_out();
		run_sync();

		assert_same( '', (string) get_post_meta( $other, Vfd_Fields::DATAHUB_ID, true ) );
		assert_same( Vfd_Source::Manual, Vfd_Source::of_post( $other ) );
		assert_same( 'Someone else\'s board rental', get_post( $other )->post_title );
		Vfd_Uninstaller::run();
		assert_true( get_post( $other ) !== null, 'kept on uninstall' );
	}
);

test(
	'kieliversiot: an editor\'s save still reaches the machine translated versions of a käsin lisätty kohde, also those made before 0.7.5',
	function () {
		sync_setup( array() );
		$fi = manual_kohde( 'Kesäkahvila' );
		written_by( $fi, log_in( 'author' ) );
		log_out();
		run_sync();
		$versions = Vfd_Store::versions( $fi );
		written_by( $versions['uk'], 0 ); // a version cron made before versions got the source's author
		log_in( 'editor' );
		editor_saves(
			$fi,
			array(
				'vfd_phone'      => '040 123 4567',
				Vfd_Fields::HIDE => true,
			)
		);
		foreach ( array( 'en', 'uk' ) as $lang ) {
			assert_same( '040 123 4567', field( $versions[ $lang ], 'vfd_phone' ), "shared: $lang" );
			assert_same( 'draft', get_post_status( $versions[ $lang ] ), "hidden: $lang" );
		}
	}
);

/* ---------------------------------------------------------------- Käännä uudelleen */

test(
	'oikeudet: "Käännä uudelleen" writes only to the version it was asked for, not to the one its source is linked to now',
	function () {
		sync_setup( array() );
		$fi = manual_kohde( 'Kesäkahvila' );
		run_sync();
		$en     = Vfd_Store::versions( $fi )['en'];
		$author = log_in( 'author' );
		written_by( $fi, $author );
		$other = manual_kohde( 'Someone else\'s café', 'en' );
		Vfd_Lang::link(
			array(
				'fi' => $fi,
				'en' => $other,
			)
		); // the author links their Finnish version to another user's published English kohde
		log_in( 'editor' );

		$result = Vfd_Translations::retranslate( $en, new Fake_Translator( 0 ) );

		assert_true( is_wp_error( $result ) );
		assert_same( 'Someone else\'s café', get_post( $other )->post_title );
		assert_same( '<!-- wp:paragraph --><p>Kuvaus</p><!-- /wp:paragraph -->', get_post( $other )->post_content );
	}
);

test(
	'oikeudet: a translation does not overwrite a language version its user may not edit',
	function () {
		sync_setup( array() );
		$fi = manual_kohde( 'Kesäkahvila' );
		run_sync();
		$en      = Vfd_Store::versions( $fi )['en'];
		$content = get_post( $en )->post_content;
		$user    = log_in( 'author' );
		written_by( $fi, $user );
		editor_saves( $fi, array(), array( 'post_content' => '<!-- wp:paragraph --><p>Uusi kuvaus</p><!-- /wp:paragraph -->' ) );

		Vfd_Translations::translate_manual( $fi, new Fake_Translator( 0 ), array( 'en' ), true );

		assert_same( $content, get_post( $en )->post_content, 'the English version of another user' );
	}
);

test(
	'Käännä uudelleen: a version of a DataHub-kohde is never retranslated as a käsin lisätty kohde',
	function () {
		sync_setup( array( fixture( METSO ) ) );
		run_sync();
		$uk     = kohde( METSO, 'uk' )->ID;
		$before = get_post( $uk )->post_content;
		Fake_Translator::reset();
		$result = Vfd_Translations::retranslate( $uk, new Fake_Translator( 0 ) );
		assert_true( is_wp_error( $result ) && $result->get_error_code() === 'vfd_mt_datahub', 'refused' );
		assert_same( array(), Fake_Translator::$sent, 'nothing sent to translation' );
		assert_same( $before, get_post( $uk )->post_content );
	}
);

test(
	'Käännä uudelleen: when Polylang restricts machine translation by role, only a user who may machine translate retranslates',
	function () {
		sync_setup( array() );
		$fi = manual_kohde( 'Kesäkahvila' );
		run_sync();
		$en                                       = Vfd_Store::versions( $fi )['en'];
		$GLOBALS['wpt']['pll']['mt_capabilities'] = true; // PLL_ENABLE_MACHINE_TRANSLATION_CAPABILITIES
		log_in( 'editor' );
		Fake_Translator::reset();

		$result = Vfd_Translations::retranslate( $en, new Fake_Translator( 0 ) );
		assert_true( is_wp_error( $result ) && $result->get_error_code() === 'vfd_mt_capability', 'refused' );
		assert_same( array(), Fake_Translator::$sent, 'nothing sent to translation' );
		ob_start();
		Vfd_Editor::render_mt_box( get_post( $en ) );
		assert_true( ! str_contains( (string) ob_get_clean(), 'Käännä uudelleen' ), 'no button' );

		$GLOBALS['wpt']['user']['caps'][] = 'machine_translate';
		assert_true( Vfd_Translations::retranslate( $en, new Fake_Translator( 0 ) ) );
		ob_start();
		Vfd_Editor::render_mt_box( get_post( $en ) );
		assert_true( str_contains( (string) ob_get_clean(), 'Käännä uudelleen' ), 'the button' );

		$GLOBALS['wpt']['user']['caps'] = array( 'manage_options' );
		assert_true( Vfd_Translations::user_may_translate(), 'an administrator needs no capability, as in Polylang' );
		log_out();
		assert_true( Vfd_Translations::user_may_translate(), 'the site itself' );
	}
);

test(
	'Käännä uudelleen: without the role restriction every user who may edit the version retranslates',
	function () {
		sync_setup( array() );
		log_in( 'author' );
		assert_true( Vfd_Translations::user_may_translate() );
	}
);

test(
	'oikeudet: the Custom Fields box never writes a field of a kohde, whatever the ACF version',
	function () {
		sync_setup( array() );
		Vfd_Store::register();
		$author = log_in( 'author' );
		$id     = manual_kohde( 'Kirkko' );
		written_by( $id, $author );
		$editor = log_in( 'editor' );
		foreach ( array( 'vfd_website_url', Vfd_Fields::EXTRA_INFO, 'vfd_extra_links_0_url', 'vfd_hide' ) as $key ) {
			assert_same( false, wpt_may_edit_post_meta( $author, $id, $key ), "author: $key" );
			assert_same( false, wpt_may_edit_post_meta( $editor, $id, $key ), "editor: $key" );
		}
		assert_same( true, wpt_may_edit_post_meta( $author, $id, 'oma_muistiinpano' ), 'another custom field' );
		assert_same( true, wpt_may_edit_post_meta( $editor, $id, Vfd_Fields::DATAHUB_ID ), 'a registered key keeps its own rule' );
		$page = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_author' => $author,
			)
		);
		assert_same( true, wpt_may_edit_post_meta( $editor, $page, 'vfd_website_url' ), 'only kohteet' );
	}
);

test(
	'oikeudet: the Custom Fields box cannot write a field of a kohde through one of its revisions or autosaves',
	function () {
		sync_setup( array() );
		Vfd_Store::register();
		$author   = log_in( 'author' );
		$id       = manual_kohde( 'Kirkko' );
		$revision = wp_insert_post(
			array(
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $id,
				'post_author' => $author,
			)
		);
		written_by( $id, $author );
		$editor = log_in( 'editor' );
		// add_post_meta() and update_post_meta() write a revision's meta to its post.
		foreach ( array( 'vfd_website_url', Vfd_Fields::SOURCE, Vfd_Fields::DATAHUB_ID, Vfd_Store::META_MACHINE_TRANSLATED ) as $key ) {
			assert_same( false, wpt_may_edit_post_meta( $author, $revision, $key ), "author: $key" );
			assert_same( false, wpt_may_edit_post_meta( $editor, $revision, $key ), "editor: $key" );
		}
		assert_same( true, wpt_may_edit_post_meta( $author, $revision, 'oma_muistiinpano' ), 'another custom field' );
	}
);

test(
	'oikeudet: restoring an autosave keeps the DataHub-kentät and the identity of a DataHub-kohde',
	function () {
		sync_setup( sakyla_products() );
		run_sync();
		$id     = kohde( SUP, 'fi' )->ID;
		$before = get_post_meta( $id );
		$author = log_in( 'author' );
		written_by( $id, $author );
		$autosave = wp_insert_post(
			array(
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $id,
				'post_name'   => "$id-autosave-v1",
				'post_author' => $author,
			)
		);
		// ACF's restore (acf_revisions::wp_restore_post_revision) copies every field of the
		// autosave onto the post with update_metadata(), past acf/pre_update_value.
		$copied = array(
			'vfd_phone'                  => '+358 40 000 0000',
			'_vfd_phone'                 => 'field_vfd_phone',
			'vfd_social_links_0_url'     => 'https://example.com/huijaus',
			'vfd_social_links'           => 1,
			Vfd_Fields::SOURCE           => 'datahub',
			Vfd_Fields::DATAHUB_ID       => '00000000-0000-4000-8000-000000000000',
			Vfd_Fields::EXTRA_INFO       => '<p>Oma lisätieto</p>',
			'_' . Vfd_Fields::EXTRA_INFO => Vfd_Fields::key( Vfd_Fields::EXTRA_INFO ),
		);
		add_action(
			'wp_restore_post_revision',
			static function ( $post_id ) use ( $copied ) {
				foreach ( $copied as $key => $value ) {
					update_metadata( 'post', $post_id, $key, $value );
				}
			},
			10
		);
		do_action( 'wp_restore_post_revision', $id, $autosave );

		foreach ( array( 'vfd_phone', '_vfd_phone', 'vfd_social_links_0_url', 'vfd_social_links', Vfd_Fields::SOURCE, Vfd_Fields::DATAHUB_ID ) as $key ) {
			assert_same( $before[ $key ] ?? null, get_post_meta( $id )[ $key ] ?? null, $key );
		}
		assert_same( '<p>Oma lisätieto</p>', get_post_meta( $id, Vfd_Fields::EXTRA_INFO, true ), 'a paikallinen kenttä is restored' );

		$manual = manual_kohde( 'Kirkko', 'fi', array( 'vfd_phone' => '040 000 0001' ) );
		written_by( $manual, $author );
		do_action( 'wp_restore_post_revision', $manual, $autosave );
		assert_same( '+358 40 000 0000', get_post_meta( $manual, 'vfd_phone', true ), 'a käsin lisätty kohde gets its own fields back' );
		assert_same( Vfd_Source::Manual, Vfd_Source::of_post( $manual ), 'only a toimittaja makes it a DataHub-kohde' );
		assert_same( '', (string) get_post_meta( $manual, Vfd_Fields::DATAHUB_ID, true ), 'only a toimittaja gives the DataHub-id' );
	}
);

test(
	'Käännä uudelleen: the former owner of a version cannot translate another user\'s unpublished source into it',
	function () {
		sync_setup( array() );
		$b  = log_in( 'author' );
		$fi = manual_kohde( 'Kahvila' );
		written_by( $fi, $b );
		log_out();
		Vfd_Translations::run_manual_event( $fi );
		$en      = Vfd_Store::versions( $fi )['en'];
		$content = get_post( $en )->post_content;
		$c       = log_in( 'author' );
		log_in( 'editor' );
		written_by( $fi, $c ); // a toimittaja hands the Finnish source to another Author
		foreach ( array( 'draft', 'pending', 'private' ) as $status ) {
			written_by( $fi, $c, $status );
			wp_update_post(
				array(
					'ID'           => $fi,
					'post_content' => '<!-- wp:paragraph --><p>Salainen luonnos</p><!-- /wp:paragraph -->',
				)
			);
			$GLOBALS['wpt']['user'] = array(
				'id'   => $b,
				'caps' => $GLOBALS['wpt']['users'][ $b ],
			);
			Fake_Translator::reset();
			$result = Vfd_Translations::retranslate( $en, new Fake_Translator( 0 ) );
			assert_true( is_wp_error( $result ) && $result->get_error_code() === 'vfd_mt_source_hidden', "refused: $status" );
			assert_same( array(), Fake_Translator::$sent, "nothing sent: $status" );
			assert_same( $content, get_post( $en )->post_content, "unchanged: $status" );
		}
		written_by( $fi, $c, 'publish' );
		assert_true( Vfd_Translations::retranslate( $en, new Fake_Translator( 0 ) ), 'a published source is public text' );
	}
);

/** @return string What retranslate_notice() prints for the query string. */
function retranslate_notice_for( string $status ): string {
	$_GET['vfd_retranslated'] = $status;
	ob_start();
	Vfd_Editor::retranslate_notice();
	unset( $_GET['vfd_retranslated'] );
	return (string) ob_get_clean();
}

test(
	'Käännä uudelleen: the notice never shows text from the address',
	function () {
		sync_setup( array() );
		log_in( 'editor' );
		assert_true( ! str_contains( retranslate_notice_for( 'error:Tilisi on suljettu, soita 0700 123 456' ), 'Tilisi' ), 'an error text in the address is not shown' );
		assert_same( '', retranslate_notice_for( 'jotain muuta' ) );
	}
);

test(
	'Käännä uudelleen: the notice shows the error of the user\'s own failed translation once',
	function () {
		sync_setup( array() );
		log_in( 'editor' );
		Vfd_Editor::remember_retranslate_error( new WP_Error( 'vfd_mt_budget', 'Merkkiraja <täynnä>' ) );
		$notice = retranslate_notice_for( 'error' );
		assert_contains( 'Käännös epäonnistui: Merkkiraja &lt;täynnä&gt;', $notice );
		assert_true( ! str_contains( retranslate_notice_for( 'error' ), 'Merkkiraja' ), 'shown once' );
	}
);
