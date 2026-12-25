<?php
declare(strict_types=1);

/* ---------------------------------------------------------------- kohteen sivu */

test(
	'kohteen sivu: the side group has a picker that takes one page or nothing',
	function () {
		wp_reset_world();
		Vfd_Fields::register();
		$field = wpt_acf_field( Vfd_Fields::key( Vfd_Fields::PAGE ) );
		assert_same( 'post_object', $field['type'] ?? null );
		assert_same( array( 'page' ), $field['post_type'] );
		assert_same( 0, $field['multiple'] );
		assert_same( 1, $field['allow_null'] );
		$side = array_map( static fn( $f ) => $f['name'], $GLOBALS['wpt']['acf_groups'][ Vfd_Fields::GROUP_SIDE ]['fields'] );
		assert_same( array( Vfd_Fields::SOURCE, Vfd_Fields::DATAHUB_ID, Vfd_Fields::HIDE, Vfd_Fields::PAGE ), $side, 'beside piilotus' );
	}
);

test(
	'kohteen sivu: only a page is stored',
	function () {
		sync_setup( array() );
		$kohde = manual_kohde( 'Katismaan saari' );
		$other = manual_kohde( 'Kesäkahvila' );
		$page  = a_page( 'Melonta' );

		editor_saves( $kohde, array( Vfd_Fields::PAGE => (string) $page ) );
		assert_same( $page, field( $kohde, Vfd_Fields::PAGE ), 'the form sends the id as text' );

		editor_saves( $kohde, array( Vfd_Fields::PAGE => $other ) );
		assert_same( '', field( $kohde, Vfd_Fields::PAGE ), 'a kohde is not a page' );
	}
);

test(
	'kohteen sivu: a version has the published page of its own language',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		run_sync();
		$pages = page_versions(
			array(
				'fi' => 'Melonta',
				'en' => 'Paddling',
			)
		);

		editor_saves( kohde( SUP )->ID, array( Vfd_Fields::PAGE => $pages['fi'] ) );

		assert_same( $pages['fi'], Vfd_Page::of( kohde( SUP, 'fi' )->ID ) );
		assert_same( $pages['fi'], field( kohde( SUP, 'en' ), Vfd_Fields::PAGE ), 'every version stores the chosen page as it is' );
		assert_same( $pages['en'], Vfd_Page::of( kohde( SUP, 'en' )->ID ), 'its English version' );
		assert_same( 0, Vfd_Page::of( kohde( SUP, 'uk' )->ID ), 'the page has no Ukrainian version' );
	}
);

test(
	'kohteen sivu: a page chosen in another language version gives every version its own',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		run_sync();
		$pages = page_versions(
			array(
				'fi' => 'Melonta',
				'en' => 'Paddling',
			)
		);

		editor_saves( kohde( SUP, 'en' )->ID, array( Vfd_Fields::PAGE => $pages['en'] ) );

		assert_same( $pages['fi'], Vfd_Page::of( kohde( SUP, 'fi' )->ID ) );
		assert_same( $pages['en'], Vfd_Page::of( kohde( SUP, 'en' )->ID ) );
	}
);

test(
	'kohteen sivu: without Polylang the page itself is used',
	function () {
		sync_setup( array( fixture( SUP ) ), array(), false );
		run_sync();
		$page = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Melonta',
			)
		);

		editor_saves( kohde( SUP )->ID, array( Vfd_Fields::PAGE => $page ) );

		assert_same( $page, Vfd_Page::of( kohde( SUP )->ID ) );
	}
);

test(
	'kohteen sivu: a kohde has no page when none is chosen or the chosen one is not a published page',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		run_sync();
		$id = kohde( SUP )->ID;
		assert_same( 0, Vfd_Page::of( $id ), 'nothing chosen' );
		assert_same( 0, Vfd_Page::of( 999999 ), 'no such kohde' );

		$page = a_page( 'Melonta', 'fi', 'draft' );
		editor_saves( $id, array( Vfd_Fields::PAGE => $page ) );
		assert_same( 0, Vfd_Page::of( $id ), 'a draft' );

		wp_update_post(
			array(
				'ID'          => $page,
				'post_status' => 'publish',
			)
		);
		assert_same( $page, Vfd_Page::of( $id ), 'published' );

		wp_trash_post( $page );
		assert_same( 0, Vfd_Page::of( $id ), 'in the trash' );

		wp_delete_post( $page, true );
		assert_same( 0, Vfd_Page::of( $id ), 'deleted' );

		// Written past the form: whatever is stored, only a page counts.
		update_post_meta( $id, Vfd_Fields::PAGE, kohde( SUP, 'en' )->ID );
		assert_same( 0, Vfd_Page::of( $id ), 'not a page' );
	}
);

test(
	'kohteen sivu: neither sync changes the page of a DataHub-kohde or a käsin lisätty kohde',
	function () {
		$client = sync_setup( sakyla_products() );
		run_sync();
		$page   = a_page( 'Melonta' );
		$manual = manual_kohde( 'Katismaan saari' );
		editor_saves( kohde( SUP )->ID, array( Vfd_Fields::PAGE => $page ) );
		editor_saves( $manual, array( Vfd_Fields::PAGE => $page ) );

		$client->products = array_map( static fn( $p ) => $p['id'] === SUP ? renamed( $p, 'fi', 'SUP-laudat' ) : $p, sakyla_products() );
		foreach ( array( Vfd_Sync_Mode::Incremental, Vfd_Sync_Mode::Full ) as $mode ) {
			run_sync( $mode );
			assert_same( 'SUP-laudat', kohde( SUP )->post_title, $mode->value . ': the sync wrote the kohde' );
			foreach ( array( 'fi', 'en', 'uk' ) as $lang ) {
				assert_same( $page, field( kohde( SUP, $lang ), Vfd_Fields::PAGE ), $mode->value . ": $lang" );
			}
			assert_same( $page, field( $manual, Vfd_Fields::PAGE ), $mode->value . ': käsin lisätty kohde' );
		}
	}
);

test(
	'kohteen sivu: a language version the sync makes later gets the page of the kohde',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		Fake_Translator::$available = false;
		run_sync();
		$page = a_page( 'Melonta' );
		editor_saves( kohde( SUP )->ID, array( Vfd_Fields::PAGE => $page ) );
		assert_same( null, kohde( SUP, 'uk' ) );

		Fake_Translator::$available = true;
		run_sync();

		assert_same( $page, field( kohde( SUP, 'uk' ), Vfd_Fields::PAGE ) );
	}
);

test(
	'kohteen sivu: the list of kohteet has the column Sivu with the page of each version',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		run_sync();
		$columns = Vfd_Editor::columns(
			array(
				'cb'    => '',
				'title' => 'Otsikko',
				'date'  => 'Päiväys',
			)
		);
		assert_same( array( 'cb', 'title', 'vfd_source', 'vfd_page', 'date' ), array_keys( $columns ) );
		assert_same( 'Sivu', $columns['vfd_page'] );
		assert_same( '', column_of( 'vfd_page', kohde( SUP ) ), 'no page' );

		$pages = page_versions(
			array(
				'fi' => 'Melonta & <b>SUP</b>',
				'en' => 'Paddling',
			)
		);
		editor_saves( kohde( SUP )->ID, array( Vfd_Fields::PAGE => $pages['fi'] ) );
		assert_same( 'Melonta &amp; &lt;b&gt;SUP&lt;/b&gt;', column_of( 'vfd_page', kohde( SUP ) ), 'a user who may not edit the page gets its name' );

		log_in( 'editor' );
		assert_same( '<a href="http://example.test/wp-admin/post.php?post=' . $pages['fi'] . '&amp;action=edit">Melonta &amp; &lt;b&gt;SUP&lt;/b&gt;</a>', column_of( 'vfd_page', kohde( SUP ) ) );
		assert_contains( '>Paddling</a>', column_of( 'vfd_page', kohde( SUP, 'en' ) ) );
		$uk = column_of( 'vfd_page', kohde( SUP, 'uk' ) );
		assert_contains( '>Melonta &amp; &lt;b&gt;SUP&lt;/b&gt;</a>', $uk, 'the chosen page' );
		assert_contains( 'ei julkaistua sivua tällä kielellä', $uk );
	}
);
