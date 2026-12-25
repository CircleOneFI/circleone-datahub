<?php
declare(strict_types=1);

/* ---------------------------------------------------------------- URL:t (#13) */

test(
	'matkailusivu: a kohde URL is under the matkailusivu of its language',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		travel_pages();
		run_sync();
		assert_same( 'http://example.test/kulttuuri-ja-vapaa-aika/matkailu/sup-lautojen-vuokraus/', get_permalink( kohde( SUP, 'fi' ) ) );
		assert_same( 'http://example.test/en/culture-and-leisure/tourism/rent-a-sup-board/', Vfd_Travel_Page::url( kohde( SUP, 'en' ) ) );
		assert_same( 'http://example.test/uk/kultura/turyzm/sup-lautojen-vuokraus/', Vfd_Travel_Page::url( kohde( SUP, 'uk' ) ) );
	}
);

test(
	'matkailusivu: the ancestors of a kohde are the matkailusivu and the pages above it',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		$pages = travel_pages();
		run_sync();
		assert_same( array( $pages['fi']['travel'], $pages['fi']['section'] ), get_post_ancestors( kohde( SUP, 'fi' ) ) );
		assert_same( array( $pages['en']['travel'], $pages['en']['section'] ), get_post_ancestors( kohde( SUP, 'en' ) ) );
	}
);

test(
	'matkailusivu: a rewrite rule per language maps the path to the kohde',
	function () {
		sync_setup( array() );
		travel_pages();
		$GLOBALS['wpt']['rewrite'] = array();
		Vfd_Travel_Page::register();
		assert_same( 'index.php?vfd_product=$matches[1]&lang=fi', $GLOBALS['wpt']['rewrite']['^kulttuuri\-ja\-vapaa\-aika/matkailu/([^/]+)/?$'] );
		assert_same( 'index.php?vfd_product=$matches[1]&lang=en', $GLOBALS['wpt']['rewrite']['^en/culture\-and\-leisure/tourism/([^/]+)/?$'] );
	}
);

/** A new request: rules are registered from the stored paths, a pending flush happens now. */
function next_request(): void {
	$GLOBALS['wpt']['rewrite'] = array();
	Vfd_Travel_Page::register();
}

test(
	'matkailusivu: renaming the matkailusivu updates the paths, the rules and the URLs',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		$pages = travel_pages();
		run_sync();
		next_request();
		$flushed = $GLOBALS['wpt']['flushed'];
		wp_update_post(
			array(
				'ID'        => $pages['fi']['travel'],
				'post_name' => 'matkailijalle',
			)
		);
		// This request registered the old path's rule at init, before the page was saved.
		Vfd_Travel_Page::on_page_saved( $pages['fi']['travel'] );
		assert_same( 'http://example.test/kulttuuri-ja-vapaa-aika/matkailijalle/sup-lautojen-vuokraus/', get_permalink( kohde( SUP, 'fi' ) ) );

		next_request();
		assert_same( $flushed + 1, $GLOBALS['wpt']['flushed'], 'rules flushed once, on the next request' );
		assert_true( isset( $GLOBALS['wpt']['flushed_rules']['^kulttuuri\\-ja\\-vapaa\\-aika/matkailijalle/([^/]+)/?$'] ), 'new path rule' );
		assert_same( false, isset( $GLOBALS['wpt']['flushed_rules']['^kulttuuri\\-ja\\-vapaa\\-aika/matkailu/([^/]+)/?$'] ), 'the old path rule is gone from the flushed rules' );

		Vfd_Travel_Page::on_page_saved( $pages['fi']['travel'] );
		$other = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Muu',
			)
		);
		Vfd_Travel_Page::on_page_saved( $other );
		next_request();
		assert_same( $flushed + 1, $GLOBALS['wpt']['flushed'], 'no flush when nothing changed or for unrelated pages' );
	}
);

test(
	'asetukset: the first save of the settings keeps the lists and sets up the matkailusivu',
	function () {
		sync_setup( array( fixture( SUP ) ), array(), false );
		run_sync();
		$travel = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Matkailu',
			)
		);
		delete_option( Vfd_Settings::OPTION ); // a site where the settings were never saved
		add_filter( 'sanitize_option_' . Vfd_Settings::OPTION, array( 'Vfd_Admin', 'sanitize' ) );
		Vfd_Travel_Page::register();

		update_option(
			Vfd_Settings::OPTION,
			array(
				'city_code'    => '783',
				'always_ids'   => HARJU . "\n",
				'never_ids'    => METSO,
				'travel_page'  => (string) $travel,
				'tree_enabled' => '1',
			)
		);
		assert_same( array( HARJU ), Vfd_Settings::always_ids(), 'WordPress sanitises a first save twice' );
		assert_same( array( METSO ), Vfd_Settings::never_ids() );
		assert_same( $travel, Vfd_Travel_Page::paths()['fi']['id'] ?? null, 'paths stored on the first save' );
		assert_same( $travel, kohde( SUP )->post_parent, 'kohteet moved under the matkailusivu' );
	}
);

test(
	'matkailusivu: choosing another matkailusivu moves every kohde under it',
	function () {
		sync_setup( array( fixture( SUP ) ), array(), false );
		$old = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Matkailu',
			)
		);
		$new = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Nähtävää',
			)
		);
		Vfd_Settings::update( array( 'travel_page' => $old ) );
		run_sync();
		assert_same( $old, kohde( SUP )->post_parent );
		$before = Vfd_Settings::all();
		Vfd_Settings::update( array( 'travel_page' => $new ) );
		Vfd_Travel_Page::on_settings_saved( $before, Vfd_Settings::all() );
		assert_same( $new, kohde( SUP )->post_parent );
		assert_same( 'http://example.test/nahtavaa/sup-lautojen-vuokraus/', get_permalink( kohde( SUP ) ) );
	}
);

test(
	'matkailusivu: a real child page of the matkailusivu still works beside the kohteet',
	function () {
		sync_setup( array( fixture( SUP ) ), array(), false );
		$travel = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Matkailu',
			)
		);
		$child  = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Kartta',
				'post_parent' => $travel,
			)
		);
		Vfd_Settings::update( array( 'travel_page' => $travel ) );
		Vfd_Travel_Page::refresh_paths();
		run_sync();
		assert_same( array( 'page_id' => $child ), Vfd_Travel_Page::prefer_real_child_page( array( 'vfd_product' => 'kartta' ) ) );
		assert_same( array( 'vfd_product' => 'sup-lautojen-vuokraus' ), Vfd_Travel_Page::prefer_real_child_page( array( 'vfd_product' => 'sup-lautojen-vuokraus' ) ) );
	}
);

test(
	'matkailusivu: a käsin lisätty kohde is placed under the matkailusivu when saved',
	function () {
		sync_setup( array() );
		$pages = travel_pages();
		$id    = manual_kohde( 'Katismaan saari' );
		editor_saves( $id );
		assert_same( $pages['fi']['travel'], get_post( $id )->post_parent );
	}
);

/* ---------------------------------------------------------------- sivupuu (#14) */

function page_list( array $args = array() ): array {
	$pages = array_values( array_filter( $GLOBALS['wpt']['posts'], static fn( $p ) => $p->post_type === 'page' && $p->post_status === 'publish' && Vfd_Lang::of_post( $p->ID ) === Vfd_Lang::current() ) );
	return Vfd_Tree::filter_pages(
		$pages,
		$args + array(
			'sort_column'  => 'menu_order,post_title',
			'hierarchical' => 1,
			'child_of'     => 0,
			'parent'       => -1,
		)
	);
}

function child_titles( array $pages, int $parent_id ): array {
	return array_values( array_map( static fn( $p ) => $p->post_title, array_filter( $pages, static fn( $p ) => $p->post_parent === $parent_id ) ) );
}

test(
	'sivupuu: published kohteet are children of the matkailusivu in alphabetical order',
	function () {
		sync_setup( sakyla_products() );
		$pages = travel_pages();
		run_sync();
		$GLOBALS['wpt']['pll']['current'] = 'fi';
		assert_same( array( 'Family Cottage', 'Hirsihuvila Metso', 'Kalastuspäivä oppaan kanssa', 'SUP-lautojen vuokraus', 'Säkylän kirkko' ), child_titles( page_list(), $pages['fi']['travel'] ) );
		$GLOBALS['wpt']['pll']['current'] = 'en';
		Vfd_Tree::flush_cache();
		assert_same( array( 'Family Cottage', 'Fishing day with guide', 'Rent a SUP-board', 'Säkylän kirkko', 'Villa "Metso"' ), child_titles( page_list(), $pages['en']['travel'] ), 'same language only' );
	}
);

test(
	'sivupuu: Finnish alphabetical order puts å, ä and ö after z',
	function () {
		assert_true( Vfd_Tree::compare_titles( 'Säkylän kirkko', 'Sup' ) > 0 );
		assert_true( Vfd_Tree::compare_titles( 'Ähtäri', 'Zoo' ) > 0 );
		assert_true( Vfd_Tree::compare_titles( 'Öljy', 'Ähtäri' ) > 0 );
	}
);

test(
	'sivupuu: piilotetut and unpublished kohteet are left out',
	function () {
		sync_setup( sakyla_products(), array(), false );
		$travel = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Matkailu',
			)
		);
		Vfd_Settings::update( array( 'travel_page' => $travel ) );
		run_sync();
		editor_saves( kohde( SUP )->ID, array( Vfd_Fields::HIDE => 1 ) );
		wp_update_post(
			array(
				'ID'          => kohde( METSO )->ID,
				'post_status' => 'draft',
			)
		);
		Vfd_Tree::flush_cache();
		assert_same( array( 'Family Cottage', 'Kalastuspäivä oppaan kanssa', 'Säkylän kirkko' ), child_titles( page_list(), $travel ) );
	}
);

test(
	'sivupuu: wp-admin and REST requests get no kohteet',
	function () {
		sync_setup( sakyla_products(), array(), false );
		$travel = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Matkailu',
			)
		);
		Vfd_Settings::update( array( 'travel_page' => $travel ) );
		run_sync();
		$GLOBALS['wpt']['is_admin'] = true;
		assert_same( array(), child_titles( page_list(), $travel ), 'parent page dropdown' );
		$GLOBALS['wpt']['is_admin'] = false;
		$GLOBALS['wpt']['is_rest']  = true;
		assert_same( array(), child_titles( page_list(), $travel ), 'block editor' );
	}
);

test(
	'sivupuu: the setting turns it off',
	function () {
		sync_setup( sakyla_products(), array( 'tree_enabled' => false ), false );
		$travel = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Matkailu',
			)
		);
		Vfd_Settings::update( array( 'travel_page' => $travel ) );
		run_sync();
		assert_same( array(), child_titles( page_list(), $travel ) );
	}
);

test(
	'sivupuu: only queries that contain the matkailusivu or ask for its children get kohteet',
	function () {
		sync_setup( sakyla_products(), array(), false );
		$travel = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Matkailu',
			)
		);
		$other  = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Asuminen',
			)
		);
		Vfd_Settings::update( array( 'travel_page' => $travel ) );
		run_sync();
		$other_page = array( get_post( $other ) );
		assert_same( $other_page, Vfd_Tree::filter_pages( $other_page, array( 'parent' => -1 ) ), 'matkailusivu not in the result' );
		assert_same( 5, count( Vfd_Tree::filter_pages( array(), array( 'child_of' => $travel ) ) ), 'children of the matkailusivu' );
		assert_same( 5, count( Vfd_Tree::filter_pages( array(), array( 'parent' => $travel ) ) ) );
		assert_same( 1, count( Vfd_Tree::filter_pages( array( get_post( $travel ) ), array( 'parent' => 0 ) ) ), 'top level only' );
		assert_same( 1, count( Vfd_Tree::filter_pages( array( get_post( $travel ) ), array( 'include' => array( $travel ) ) ) ) );
	}
);

test(
	'sivupuu: the open kohde is marked current and the matkailusivu as its parent',
	function () {
		sync_setup( array( fixture( SUP ) ), array(), false );
		$travel = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Matkailu',
			)
		);
		Vfd_Settings::update( array( 'travel_page' => $travel ) );
		run_sync();
		$GLOBALS['wpt']['queried'] = kohde( SUP )->ID;
		assert_same( array( 'page_item', 'current_page_item' ), Vfd_Tree::filter_css_class( array( 'page_item' ), kohde( SUP ) ) );
		assert_same( array( 'page_item', 'current_page_ancestor', 'current_page_parent' ), Vfd_Tree::filter_css_class( array( 'page_item' ), get_post( $travel ) ) );
		assert_same( array( 'aria-current' => 'page' ), Vfd_Tree::filter_link_attributes( array(), kohde( SUP ) ) );
	}
);

test(
	'sivupuu: vfd_get_travel_products returns the kohteet of the current language',
	function () {
		sync_setup( sakyla_products() );
		travel_pages();
		run_sync();
		$GLOBALS['wpt']['pll']['current'] = 'en';
		Vfd_Tree::flush_cache();
		assert_same( 5, count( vfd_get_travel_products() ) );
		assert_same( 'en', Vfd_Lang::of_post( vfd_get_travel_products()[0]->ID ) );
		assert_same( 5, count( vfd_get_travel_products( 'uk' ) ) );
	}
);

/* ---------------------------------------------------------------- the matkailusivu of other languages is pinned */

/** Any user who may edit a post can relink a Polylang group: here an unrelated published en page takes the place of the en matkailusivu. */
function relink_en_travel( array $pages, int $other ): void {
	pll_save_post_translations(
		array(
			'fi' => $pages['fi']['travel'],
			'en' => $other,
			'uk' => $pages['uk']['travel'],
		)
	);
}

/** An administrator saves the settings form without changing anything: the form leaves the API key empty. */
function admin_saves_settings(): void {
	update_option( Vfd_Settings::OPTION, Vfd_Admin::sanitize( array( 'api_key' => '' ) + Vfd_Settings::all() ), false );
}

function en_page( string $title, string $type = 'page' ): int {
	$id = wp_insert_post(
		array(
			'post_type'   => $type,
			'post_status' => 'publish',
			'post_title'  => $title,
		)
	);
	pll_set_post_language( $id, 'en' );
	return $id;
}

test(
	'matkailusivu: relinking its Polylang group does not move the kohteet of a language',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		$pages = travel_pages();
		run_sync();
		$contact = en_page( 'Contact' );
		relink_en_travel( $pages, $contact );

		assert_same( $pages['en']['travel'], Vfd_Travel_Page::page_id( 'en' ) );
		editor_saves( kohde( SUP, 'en' )->ID );
		assert_same( $pages['en']['travel'], kohde( SUP, 'en' )->post_parent );
		Vfd_Travel_Page::on_page_saved( $pages['fi']['travel'] );
		assert_same( 'en/culture-and-leisure/tourism', Vfd_Travel_Page::paths()['en']['path'] );
	}
);

test(
	'matkailusivu: unlinking the version of a language keeps its kohteet under it',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		$pages = travel_pages();
		run_sync();
		pll_save_post_translations(
			array(
				'fi' => $pages['fi']['travel'],
				'uk' => $pages['uk']['travel'],
			)
		);
		unset( $GLOBALS['wpt']['pll']['groups'][ $pages['en']['travel'] ] );

		assert_same( $pages['en']['travel'], Vfd_Travel_Page::page_id( 'en' ) );
	}
);

test(
	'matkailusivu: a version that is not a page is never the matkailusivu',
	function () {
		sync_setup( array() );
		$pages = travel_pages();
		$kohde = en_page( 'My kohde', Vfd_Store::POST_TYPE );
		relink_en_travel( $pages, $kohde );
		admin_saves_settings();

		assert_same( 0, Vfd_Travel_Page::page_id( 'en' ) );
	}
);

test(
	'matkailusivu: saving the settings takes the language versions of the matkailusivu again',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		$pages = travel_pages();
		run_sync();
		$tourism = en_page( 'Visit' );
		relink_en_travel( $pages, $tourism );
		assert_same( $pages['en']['travel'], Vfd_Travel_Page::page_id( 'en' ) );

		admin_saves_settings();

		assert_same( $tourism, Vfd_Travel_Page::page_id( 'en' ) );
		assert_same( $tourism, kohde( SUP, 'en' )->post_parent );
	}
);

/** The matkailusivu has no English version when the settings are saved. */
function travel_pages_without_en(): array {
	$pages = travel_pages();
	pll_save_post_translations(
		array(
			'fi' => $pages['fi']['travel'],
			'uk' => $pages['uk']['travel'],
		)
	);
	unset( $GLOBALS['wpt']['pll']['groups'][ $pages['en']['travel'] ] );
	admin_saves_settings();
	return $pages;
}

test(
	'matkailusivu: a language version made after the settings were saved is used once an administrator saves them',
	function () {
		sync_setup( array() );
		$pages = travel_pages_without_en();
		assert_same( 0, Vfd_Travel_Page::page_id( 'en' ) );

		relink_en_travel( $pages, $pages['en']['travel'] );
		assert_same( 0, Vfd_Travel_Page::page_id( 'en' ), 'not before' );
		assert_same( array( 'en' => $pages['en']['travel'] ), Vfd_Travel_Page::pending_pins(), 'the settings page shows what the save takes' );

		admin_saves_settings();
		assert_same( $pages['en']['travel'], Vfd_Travel_Page::page_id( 'en' ) );
		assert_same( array(), Vfd_Travel_Page::pending_pins() );

		wp_trash_post( $pages['uk']['travel'] );
		$uk = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		pll_set_post_language( $uk, 'uk' );
		pll_save_post_translations(
			array(
				'fi' => $pages['fi']['travel'],
				'uk' => $uk,
			)
		);
		unset( $GLOBALS['wpt']['pll']['groups'][ $pages['en']['travel'] ] );
		assert_same(
			array(
				'en' => 0,
				'uk' => $uk,
			),
			Vfd_Travel_Page::pending_pins(),
			'unlinked and relinked versions'
		);
	}
);

test(
	'matkailusivu: choosing another matkailusivu takes its language versions',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		travel_pages();
		run_sync();
		$fi = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Nähtävää',
			)
		);
		pll_set_post_language( $fi, 'fi' );
		$en = en_page( 'Sights' );
		pll_save_post_translations(
			array(
				'fi' => $fi,
				'en' => $en,
			)
		);
		$before = Vfd_Settings::all();
		update_option(
			Vfd_Settings::OPTION,
			Vfd_Admin::sanitize(
				array(
					'api_key'     => '',
					'travel_page' => $fi,
				) + $before
			),
			false
		);
		Vfd_Travel_Page::on_settings_saved( $before, Vfd_Settings::all() );

		assert_same( $en, Vfd_Travel_Page::page_id( 'en' ) );
		assert_same( $en, kohde( SUP, 'en' )->post_parent );
		assert_same( 0, Vfd_Travel_Page::page_id( 'uk' ), 'the new page has no Ukrainian version' );
	}
);

test(
	'matkailusivu: a page linked into its Polylang group never becomes the matkailusivu of a language without one',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		$pages = travel_pages_without_en();
		run_sync();
		foreach ( array( 'publish', 'draft' ) as $status ) {
			$other = en_page( 'Contact' );
			wp_update_post(
				array(
					'ID'          => $other,
					'post_status' => $status,
				)
			);
			relink_en_travel( $pages, $other ); // any user who may edit a post can link it

			assert_same( 0, Vfd_Travel_Page::page_id( 'en' ), $status );
			run_sync();
			editor_saves( kohde( SUP, 'en' )->ID );
			assert_same( 0, kohde( SUP, 'en' )->post_parent, "$status: no parent" );
			Vfd_Travel_Page::on_page_saved( $other );
			assert_true( ! isset( Vfd_Travel_Page::paths()['en'] ), "$status: no path" );
			assert_same( 0, Vfd_Travel_Page::page_id( 'en' ), "$status: not pinned by any of it" );
		}
	}
);

test(
	'matkailusivu: a trashed version of a language is not its matkailusivu',
	function () {
		sync_setup( array() );
		$pages = travel_pages();
		assert_same( $pages['en']['travel'], Vfd_Travel_Page::page_id( 'en' ) );
		wp_trash_post( $pages['en']['travel'] );

		assert_same( 0, Vfd_Travel_Page::page_id( 'en' ) );
	}
);
