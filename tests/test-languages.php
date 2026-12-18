<?php
declare(strict_types=1);

/* ---------------------------------------------------------------- kieliversiot (#15) */

test(
	'kielet: a kohde with fi and en gets two linked posts with the DataHub texts',
	function () {
		sync_setup( array( fixture( METSO ) ) );
		Fake_Translator::$available = false;
		run_sync();
		$fi = kohde( METSO, 'fi' );
		$en = kohde( METSO, 'en' );
		assert_same( 'Hirsihuvila Metso', $fi->post_title );
		assert_same( 'Villa "Metso"', $en->post_title );
		assert_same(
			array(
				'fi' => $fi->ID,
				'en' => $en->ID,
			),
			pll_get_post_translations( $fi->ID )
		);
		assert_same( 'https://www.kristalliranta.fi/en-gb/majoitus', field( $en, 'vfd_website_url' ), 'language specific link' );
		assert_same( null, kohde( METSO, 'uk' ), 'no konekäännös available' );
	}
);

test(
	'kielet: a kohde with only an English text gets only an en post without konekäännös',
	function () {
		sync_setup( array( fixture( COTTAGE ) ) );
		Fake_Translator::$available = false;
		run_sync();
		assert_same( null, kohde( COTTAGE, 'fi' ) );
		assert_same( 'Family Cottage', kohde( COTTAGE, 'en' )->post_title );
	}
);

test(
	'kielet: kielestä riippumattomat kentät and piilotus are the same in every version',
	function () {
		sync_setup( array( fixture( METSO ) ) );
		run_sync();
		editor_saves( kohde( METSO )->ID, array( Vfd_Fields::HIDE => 1 ) );
		editor_saves( kohde( METSO )->ID, array( Vfd_Fields::HIDE => 0 ) );
		run_sync();
		$fi = kohde( METSO, 'fi' );
		foreach ( array( 'en', 'uk' ) as $lang ) {
			$version = kohde( METSO, $lang );
			foreach ( array( 'vfd_phone', 'vfd_email', 'vfd_street_address', 'vfd_latitude', 'vfd_social_links', 'vfd_prices', Vfd_Fields::GALLERY, Vfd_Fields::HIDE ) as $name ) {
				assert_same( field( $fi, $name ), field( $version, $name ), "$lang $name" );
			}
			assert_same( get_post_thumbnail_id( $fi->ID ), get_post_thumbnail_id( $version->ID ), "$lang thumbnail" );
		}
	}
);

test(
	'kielet: without Polylang the plugin works in one language',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		assert_same( 5, count( kohteet() ) );
		assert_same( 'Family Cottage', kohde( COTTAGE, 'fi' )->post_title, 'the only text is used' );
		assert_same( array(), Fake_Translator::$sent, 'nothing translated' );
	}
);

/* ---------------------------------------------------------------- konekäännös DataHub (#16) */

test(
	'konekäännös: only the missing languages are translated, uk always',
	function () {
		sync_setup( array( fixture( METSO ), fixture( COTTAGE ), fixture( CHURCH ) ) );
		$state = run_sync();
		assert_same( 'UK:Hirsihuvila Metso', kohde( METSO, 'uk' )->post_title, 'uk from Finnish' );
		assert_same( 'Villa "Metso"', kohde( METSO, 'en' )->post_title, 'DataHub en kept' );
		assert_same( 'FI:Family Cottage', kohde( COTTAGE, 'fi' )->post_title, 'fi from English' );
		assert_same( 'UK:Family Cottage', kohde( COTTAGE, 'uk' )->post_title );
		assert_same( 'EN:Säkylän kirkko', kohde( CHURCH, 'en' )->post_title );
		$sources = array();
		foreach ( Fake_Translator::$sent as $s ) {
			$sources[ $s['target'] . ':' . $s['text'] ] = $s['source'];
		}
		assert_same( 'fi', $sources['uk:Hirsihuvila Metso'], 'uk from Finnish when there is one' );
		assert_same( 'en', $sources['uk:Family Cottage'], 'uk from English when Finnish is missing' );
		assert_same( 5, $state['counts']['translated'] );
		assert_same( '1', get_post_meta( kohde( METSO, 'uk' )->ID, Vfd_Store::META_MACHINE_TRANSLATED, true ) );
		assert_same( '', get_post_meta( kohde( METSO, 'en' )->ID, Vfd_Store::META_MACHINE_TRANSLATED, true ) );
		foreach ( array( 'fi', 'en', 'uk' ) as $lang ) {
			assert_same( 'publish', kohde( METSO, $lang )->post_status );
		}
		assert_same( 3, count( pll_get_post_translations( kohde( COTTAGE, 'en' )->ID ) ) );
	}
);

test(
	'konekäännös: unchanged text is not translated again, a changed field is',
	function () {
		$client = sync_setup( array( fixture( METSO ) ) );
		run_sync();
		$first = count( Fake_Translator::$sent );
		assert_true( $first > 0 );
		run_sync();
		run_sync( Vfd_Sync_Mode::Incremental );
		assert_same( $first, count( Fake_Translator::$sent ), 'no requests for unchanged texts' );

		$client->products = array( renamed( fixture( METSO ), 'fi', 'Huvila Metso' ) );
		run_sync();
		$new = array_slice( Fake_Translator::$sent, $first );
		assert_same(
			array(
				array(
					'source' => 'fi',
					'target' => 'uk',
					'text'   => 'Huvila Metso',
				),
			),
			$new,
			'only the changed title'
		);
		assert_same( 'UK:Huvila Metso', kohde( METSO, 'uk' )->post_title );
	}
);

test(
	'konekäännös: when DataHub gets a text for a translated language the DataHub text wins',
	function () {
		$client = sync_setup( array( fixture( CHURCH ) ) );
		run_sync();
		assert_same( 'EN:Säkylän kirkko', kohde( CHURCH, 'en' )->post_title );
		$church                          = fixture( CHURCH );
		$church['productInformations'][] = array(
			'language'    => 'en',
			'name'        => 'Säkylä Church',
			'description' => 'A medieval church.',
			'url'         => null,
			'webshopUrl'  => null,
		);
		$client->products                = array( $church );
		$en_id                           = kohde( CHURCH, 'en' )->ID;
		run_sync();
		assert_same( $en_id, kohde( CHURCH, 'en' )->ID, 'same post' );
		assert_same( 'Säkylä Church', kohde( CHURCH, 'en' )->post_title );
		assert_same( '', get_post_meta( $en_id, Vfd_Store::META_MACHINE_TRANSLATED, true ) );
	}
);

test(
	'konekäännös: the character budget limits one run',
	function () {
		sync_setup( sakyla_products(), array( 'char_budget' => 400 ) );
		$state = run_sync();
		assert_same( 'finished', $state['status'] );
		assert_true( $state['mt_chars'] <= 400, 'budget respected: ' . $state['mt_chars'] );
		assert_true( $state['mt_chars'] > 0 );
		assert_true( count( kohteet( 'uk' ) ) < 5, 'some versions wait for the next run' );
	}
);

test(
	'konekäännös: addresses, phone numbers, emails and URLs are never sent',
	function () {
		sync_setup( sakyla_products() );
		run_sync();
		$sent = implode( "\n", array_map( static fn( $s ) => $s['text'], Fake_Translator::$sent ) );
		foreach ( array( 'info@example.com', '+358 40 000 0001', 'Säkyläntie 275', 'https://www.kristalliranta.fi' ) as $never ) {
			assert_same( false, str_contains( $sent, $never ), $never );
		}
	}
);

test(
	'konekäännös: nothing is translated when it is off or unavailable',
	function () {
		sync_setup( sakyla_products(), array( 'translation_enabled' => false ) );
		Fake_Translator::$available = false;
		run_sync();
		assert_same( array(), Fake_Translator::$sent );
		assert_same( 0, count( kohteet( 'uk' ) ) );
	}
);

test(
	'konekäännös: readers see a notice that can be filtered away',
	function () {
		sync_setup( array( fixture( METSO ) ) );
		run_sync();
		$GLOBALS['wpt']['queried'] = kohde( METSO, 'uk' )->ID;
		assert_contains( 'vfd-machine-translated', Vfd_Translations::prepend_notice( '<p>x</p>' ) );
		$GLOBALS['wpt']['queried'] = kohde( METSO, 'en' )->ID;
		assert_same( '<p>x</p>', Vfd_Translations::prepend_notice( '<p>x</p>' ), 'DataHub text has no notice' );
		$GLOBALS['wpt']['queried'] = kohde( METSO, 'uk' )->ID;
		add_filter( 'vfd_machine_translation_notice', static fn() => '' );
		assert_same( '<p>x</p>', Vfd_Translations::prepend_notice( '<p>x</p>' ) );
	}
);

/* ---------------------------------------------------------------- konekäännös käsin lisätyt (#17) */

test(
	'käsin lisätty konekäännös: the missing versions are created once',
	function () {
		sync_setup( array() );
		$id = manual_kohde(
			'Katismaan saari',
			'fi',
			array(
				'vfd_phone'             => '040 1',
				Vfd_Fields::EXTRA_LINKS => array(
					array(
						'title' => 'Kartta',
						'url'   => 'https://example.test/kartta',
					),
				),
			)
		);
		run_sync();
		$versions = Vfd_Store::versions( $id );
		assert_same( array( 'fi', 'en', 'uk' ), array_keys( $versions ) );
		assert_same( 'EN:Katismaan saari', get_post( $versions['en'] )->post_title );
		assert_same( '<!-- wp:paragraph -->UK:<p>Kuvaus</p><!-- /wp:paragraph -->', get_post( $versions['uk'] )->post_content, 'block comments are not sent' );
		assert_same( '040 1', field( $versions['en'], 'vfd_phone' ) );
		assert_same(
			array(
				array(
					'title' => 'EN:Kartta',
					'url'   => 'https://example.test/kartta',
				),
			),
			field( $versions['en'], Vfd_Fields::EXTRA_LINKS )
		);
		assert_same( 'manual', field( $versions['en'], Vfd_Fields::SOURCE ) );
	}
);

test(
	'käsin lisätty konekäännös: an existing version is never overwritten by the sync',
	function () {
		sync_setup( array() );
		$id = manual_kohde( 'Katismaan saari' );
		run_sync();
		$en = Vfd_Store::versions( $id )['en'];
		wp_update_post(
			array(
				'ID'         => $en,
				'post_title' => 'Katismaa Island',
			)
		);
		editor_saves( $id, array(), array( 'post_title' => 'Katismaan saari ja laavu' ) );
		$sent = count( Fake_Translator::$sent );
		run_sync();
		assert_same( 'Katismaa Island', get_post( $en )->post_title );
		assert_same( $sent, count( Fake_Translator::$sent ) );
	}
);

test(
	'käsin lisätty konekäännös: a changed Finnish version is flagged and "Käännä uudelleen" overwrites',
	function () {
		sync_setup( array() );
		$id = manual_kohde( 'Katismaan saari' );
		run_sync();
		$uk = Vfd_Store::versions( $id )['uk'];
		assert_same( false, Vfd_Translations::source_changed( $uk ) );
		editor_saves( $id, array(), array( 'post_title' => 'Katismaan saari ja laavu' ) );
		assert_true( Vfd_Translations::source_changed( $uk ), 'suomenkielinen versio muuttunut' );

		assert_true( Vfd_Translations::retranslate( $uk, new Fake_Translator( 0 ) ) );
		assert_same( 'UK:Katismaan saari ja laavu', get_post( $uk )->post_title );
		assert_same( false, Vfd_Translations::source_changed( $uk ) );
		assert_same( $uk, Vfd_Store::versions( $id )['uk'], 'same post overwritten' );
	}
);

test(
	'käsin lisätty konekäännös: only published kohteet are queued',
	function () {
		sync_setup( array() );
		$id = manual_kohde( 'Luonnos' );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		run_sync();
		assert_same( array( 'fi' ), array_keys( Vfd_Store::versions( $id ) ) );
	}
);

test(
	'käsin lisätty: kielestä riippumattomat kentät follow the Finnish version',
	function () {
		sync_setup( array() );
		$id = manual_kohde( 'Katismaan saari', 'fi', array( 'vfd_phone' => '040 1' ) );
		run_sync();
		editor_saves( $id, array( 'vfd_phone' => '040 2' ) );
		foreach ( Vfd_Store::versions( $id ) as $version ) {
			assert_same( '040 2', field( $version, 'vfd_phone' ) );
		}
	}
);

test(
	'konekäännös: the dry run lists what would be sent and costs nothing',
	function () {
		$client                     = sync_setup( array( fixture( METSO ) ) );
		Fake_Translator::$available = false;
		run_sync();
		$group   = Vfd_Store::group( METSO );
		$pending = Vfd_Translations::pending_datahub( fixture( METSO ), $group, Vfd_Sync::missing_languages( fixture( METSO ), $group ) );
		assert_same( array( 'uk' ), array_keys( $pending ) );
		$info = Vfd_Fields::info( fixture( METSO ), 'fi' );
		assert_same( mb_strlen( $info['name'] ) + mb_strlen( str_replace( array( "\r\n\r\n", "\n\n" ), '', trim( $info['description'] ) ) ) > 0, $pending['uk'] > 0 );
		assert_same( array(), Fake_Translator::$sent );
	}
);

test(
	'konekäännös: plain DataHub text is sent as HTML and comes back as plain text',
	function () {
		$church                                   = fixture( CHURCH );
		$church['productInformations'][0]['name'] = 'Kirkko & kahvila';
		sync_setup( array( $church ) );
		run_sync();
		assert_same( 'Kirkko &amp; kahvila', Fake_Translator::$sent[0]['text'] );
		assert_same( 'EN:Kirkko & kahvila', kohde( CHURCH, 'en' )->post_title );
	}
);

/* ---------------------------------------------------------------- lisätietoa (#21) */

test(
	'lisätietoa: the Finnish lisätietoa of a DataHub-kohde is machine translated into the other versions',
	function () {
		sync_setup( array( fixture( METSO ) ) );
		run_sync();
		editor_saves( kohde( METSO )->ID, array( Vfd_Fields::EXTRA_INFO => '<p>Sauna lämpiää tilauksesta.</p>' ) );
		run_sync( Vfd_Sync_Mode::Incremental );
		assert_same( '<p>Sauna lämpiää tilauksesta.</p>', field( kohde( METSO ), Vfd_Fields::EXTRA_INFO ) );
		assert_same( 'EN:<p>Sauna lämpiää tilauksesta.</p>', field( kohde( METSO, 'en' ), Vfd_Fields::EXTRA_INFO ), 'en has a DataHub text of its own' );
		assert_same( 'UK:<p>Sauna lämpiää tilauksesta.</p>', field( kohde( METSO, 'uk' ), Vfd_Fields::EXTRA_INFO ) );
	}
);

/** A synced METSO whose Finnish lisätietoa is translated. */
function metso_with_extra_info( string $text = '<p>Sauna</p>' ): void {
	sync_setup( array( fixture( METSO ) ) );
	run_sync();
	editor_saves( kohde( METSO )->ID, array( Vfd_Fields::EXTRA_INFO => $text ) );
	run_sync( Vfd_Sync_Mode::Incremental );
}

/** @return string[] Texts sent to konekäännös that are lisätietoa. */
function extra_info_sent(): array {
	return array_values( array_map( static fn( $s ) => $s['text'], array_filter( Fake_Translator::$sent, static fn( $s ) => str_contains( $s['text'], '<p>' ) ) ) );
}

test(
	'lisätietoa: a changed Finnish text is translated again, an unchanged one costs nothing',
	function () {
		metso_with_extra_info();
		Fake_Translator::$sent = array();
		run_sync( Vfd_Sync_Mode::Incremental );
		assert_same( array(), extra_info_sent(), 'unchanged' );
		editor_saves( kohde( METSO )->ID, array( Vfd_Fields::EXTRA_INFO => '<p>Sauna ja palju</p>' ) );
		run_sync( Vfd_Sync_Mode::Incremental );
		assert_same( 'EN:<p>Sauna ja palju</p>', field( kohde( METSO, 'en' ), Vfd_Fields::EXTRA_INFO ) );
		assert_same( 'UK:<p>Sauna ja palju</p>', field( kohde( METSO, 'uk' ), Vfd_Fields::EXTRA_INFO ) );
	}
);

test(
	'lisätietoa: a version whose lisätietoa the editor wrote keeps it',
	function () {
		metso_with_extra_info();
		editor_saves( kohde( METSO, 'en' )->ID, array( Vfd_Fields::EXTRA_INFO => '<p>Sauna on request.</p>' ) );
		editor_saves( kohde( METSO )->ID, array( Vfd_Fields::EXTRA_INFO => '<p>Sauna ja palju</p>' ) );
		run_sync( Vfd_Sync_Mode::Incremental );
		assert_same( '<p>Sauna on request.</p>', field( kohde( METSO, 'en' ), Vfd_Fields::EXTRA_INFO ) );
		assert_same( 'UK:<p>Sauna ja palju</p>', field( kohde( METSO, 'uk' ), Vfd_Fields::EXTRA_INFO ) );
	}
);

test(
	'lisätietoa: emptying the Finnish text empties the translations',
	function () {
		metso_with_extra_info();
		editor_saves( kohde( METSO )->ID, array( Vfd_Fields::EXTRA_INFO => '' ) );
		run_sync( Vfd_Sync_Mode::Incremental );
		assert_same( '', (string) field( kohde( METSO, 'en' ), Vfd_Fields::EXTRA_INFO ) );
		assert_same( '', (string) field( kohde( METSO, 'uk' ), Vfd_Fields::EXTRA_INFO ) );
	}
);

test(
	'lisätietoa: an editor\'s save does not copy it to the other versions, piilotus still reaches them',
	function () {
		metso_with_extra_info();
		editor_saves(
			kohde( METSO )->ID,
			array(
				Vfd_Fields::EXTRA_INFO => '<p>Uusi</p>',
				Vfd_Fields::HIDE       => 1,
			)
		);
		assert_same( 'EN:<p>Sauna</p>', field( kohde( METSO, 'en', ), Vfd_Fields::EXTRA_INFO ), 'until the next sync' );
		assert_true( (bool) field( kohde( METSO, 'uk' ), Vfd_Fields::HIDE ) );
	}
);

test(
	'lisätietoa: a lisätietoa copied into every version before this change is translated',
	function () {
		sync_setup( array( fixture( METSO ) ) );
		run_sync();
		foreach ( Vfd_Store::group( METSO ) as $post_id ) {
			update_field( Vfd_Fields::key( Vfd_Fields::EXTRA_INFO ), '<p>Sauna</p>', $post_id ); // as the old propagation left it
		}
		run_sync( Vfd_Sync_Mode::Incremental );
		assert_same( 'EN:<p>Sauna</p>', field( kohde( METSO, 'en' ), Vfd_Fields::EXTRA_INFO ) );
	}
);

test(
	'lisätietoa: the translation queue shows its characters',
	function () {
		sync_setup( array( fixture( METSO ) ) );
		run_sync();
		editor_saves( kohde( METSO )->ID, array( Vfd_Fields::EXTRA_INFO => '<p>Sauna</p>' ) );
		assert_same(
			array(
				'en' => mb_strlen( '<p>Sauna</p>' ),
				'uk' => mb_strlen( '<p>Sauna</p>' ),
			),
			Vfd_Translations::pending_extra_info( Vfd_Store::group( METSO ) )
		);
	}
);

test(
	'lisätietoa: the versions of a käsin lisätty kohde keep their own after a save',
	function () {
		sync_setup( array() );
		$id = manual_kohde( 'Katismaan saari', 'fi', array( Vfd_Fields::EXTRA_INFO => '<p>Laavu</p>' ) );
		editor_saves( $id );
		run_sync();
		$en = Vfd_Lang::translations( $id )['en'];
		assert_same( 'EN:<p>Laavu</p>', field( $en, Vfd_Fields::EXTRA_INFO ) );
		editor_saves( $id, array( Vfd_Fields::EXTRA_INFO => '<p>Laavu ja kota</p>' ) );
		assert_same( 'EN:<p>Laavu</p>', field( $en, Vfd_Fields::EXTRA_INFO ) );
		assert_true( Vfd_Translations::source_changed( $en ), 'the editor is told the Finnish version changed' );
	}
);
