<?php
declare(strict_types=1);

/* ---------------------------------------------------------------- osoite: a kohde has no page of its own (ADR-0005) */

test(
	'osoite: a link to a kohde leads to its card on the matkailusivu of its language',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		travel_pages();
		run_sync();
		assert_same( 'http://example.test/kulttuuri-ja-vapaa-aika/matkailu/#kohde-sup-lautojen-vuokraus', get_permalink( kohde( SUP, 'fi' ) ) );
		assert_same( 'http://example.test/en/culture-and-leisure/tourism/#kohde-rent-a-sup-board', get_permalink( kohde( SUP, 'en' ) ) );
		assert_same( 'http://example.test/uk/kultura/turyzm/#kohde-sup-lautojen-vuokraus', get_permalink( kohde( SUP, 'uk' ) ) );
	}
);

test(
	'osoite: a link to a kohde leads to its page when it has a published one in that language',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		travel_pages();
		run_sync();
		$pages = page_versions(
			array(
				'fi' => 'Melonta',
				'en' => 'Paddling',
			)
		);
		editor_saves( kohde( SUP )->ID, array( Vfd_Fields::PAGE => $pages['fi'] ) );

		assert_same( 'http://example.test/melonta/', get_permalink( kohde( SUP, 'fi' ) ) );
		assert_same( 'http://example.test/en/paddling/', get_permalink( kohde( SUP, 'en' ) ) );
		assert_same( 'http://example.test/uk/kultura/turyzm/#kohde-sup-lautojen-vuokraus', get_permalink( kohde( SUP, 'uk' ) ), 'the page has no Ukrainian version: the card' );

		wp_update_post(
			array(
				'ID'          => $pages['en'],
				'post_status' => 'draft',
			)
		);
		assert_same( 'http://example.test/en/culture-and-leisure/tourism/#kohde-rent-a-sup-board', get_permalink( kohde( SUP, 'en' ) ), 'a draft page: the card' );
	}
);

test(
	'osoite: the anchor function gives the id of the card that the link ends in',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		$pages = travel_pages();
		run_sync();
		foreach ( array( 'fi', 'en', 'uk' ) as $lang ) {
			$kohde = kohde( SUP, $lang );
			assert_same( get_permalink( $pages[ $lang ]['travel'] ) . '#' . vfd_product_anchor( $kohde->ID ), get_permalink( $kohde ), $lang );
		}
		assert_same( 'kohde-sup-lautojen-vuokraus', vfd_product_anchor( kohde( SUP )->ID ) );
		assert_same( '', vfd_product_anchor( $pages['fi']['travel'] ), 'not a kohde' );
		assert_same( '', vfd_product_anchor( 999999 ), 'no such post' );
	}
);

test(
	'osoite: without a published matkailusivu in the language the link leads to the front page of the language',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		run_sync();
		assert_same( 'http://example.test/', get_permalink( kohde( SUP, 'fi' ) ), 'no matkailusivu chosen' );
		assert_same( 'http://example.test/en/', get_permalink( kohde( SUP, 'en' ) ) );

		$pages = travel_pages();
		wp_update_post(
			array(
				'ID'          => $pages['en']['travel'],
				'post_status' => 'draft',
			)
		);
		assert_same( 'http://example.test/en/', get_permalink( kohde( SUP, 'en' ) ), 'a draft matkailusivu has no cards to show' );
		assert_same( 'http://example.test/kulttuuri-ja-vapaa-aika/matkailu/#kohde-sup-lautojen-vuokraus', get_permalink( kohde( SUP, 'fi' ) ) );
	}
);

test(
	'osoite: without Polylang the link leads to the one matkailusivu, or to the front page',
	function () {
		sync_setup( array( fixture( SUP ) ), array(), false );
		run_sync();
		assert_same( 'http://example.test/', get_permalink( kohde( SUP ) ) );
		$travel = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Matkailu',
			)
		);
		Vfd_Settings::update( array( 'travel_page' => $travel ) );
		assert_same( 'http://example.test/matkailu/#kohde-sup-lautojen-vuokraus', get_permalink( kohde( SUP ) ) );
	}
);

test(
	'osoite: a kohde that is not published keeps the address WordPress gives it',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		travel_pages();
		run_sync();
		$id = kohde( SUP )->ID;
		foreach ( array( 'draft', 'pending', 'future', 'private' ) as $status ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => $status,
				)
			);
			assert_same( 'http://example.test/?vfd_product=sup-lautojen-vuokraus', get_permalink( $id ), $status );
		}
	}
);

/** A visitor asks for the own address of a post, as in ?vfd_product=<slug>. */
function request_for( int $post_id, bool $preview = false ): array {
	$GLOBALS['wpt']['queried']   = $post_id;
	$GLOBALS['wpt']['preview']   = $preview;
	$GLOBALS['wpt']['redirects'] = array();
	do_action( 'template_redirect' );
	return $GLOBALS['wpt']['redirects'];
}

test(
	'osoite: a request for the own address of a kohde is redirected for good to where its link leads',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		travel_pages();
		run_sync();
		$page = a_page( 'Melonta' );
		editor_saves( kohde( SUP )->ID, array( Vfd_Fields::PAGE => $page ) );

		assert_same(
			array(
				array(
					'location' => 'http://example.test/melonta/',
					'status'   => 301,
				),
			),
			request_for( kohde( SUP, 'fi' )->ID ),
			'kohteen sivu'
		);
		assert_same(
			array(
				array(
					'location' => 'http://example.test/en/culture-and-leisure/tourism/#kohde-rent-a-sup-board',
					'status'   => 301,
				),
			),
			request_for( kohde( SUP, 'en' )->ID ),
			'the card'
		);
	}
);

test(
	'osoite: a preview and an editor\'s unpublished kohde are shown as WordPress shows them',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		$pages = travel_pages();
		run_sync();
		$id = kohde( SUP )->ID;

		assert_same( array(), request_for( $id, true ), 'preview of a published kohde' );
		assert_same( array(), request_for( $pages['fi']['travel'] ), 'a page' );
		assert_same( array(), request_for( 0 ), 'nothing singular' );

		// WordPress serves an unpublished post only to a user who may read it.
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		assert_same( array(), request_for( $id ), 'a draft' );
	}
);

test(
	'sivukartta: kohteet are in neither WordPress\'s sitemap nor The SEO Framework\'s',
	function () {
		sync_setup( array() );
		$types = array(
			'page'               => new stdClass(),
			Vfd_Store::POST_TYPE => new stdClass(),
		);
		assert_same( array( 'page' ), array_keys( apply_filters( 'wp_sitemaps_post_types', $types ) ) );
		assert_same( array( 'post', 'page' ), array_values( apply_filters( 'the_seo_framework_sitemap_supported_post_types', array( 'post', Vfd_Store::POST_TYPE, 'page' ) ) ) );
	}
);

test(
	'sisältötyyppi: kohteet stay viewable and in the site search, and do not opt in to Markdown',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		Vfd_Store::register();
		run_sync();
		$args = $GLOBALS['wpt']['post_types'][ Vfd_Store::POST_TYPE ];
		assert_true( is_post_type_viewable( Vfd_Store::POST_TYPE ), 'GenerateBlocks lists and reads only viewable post types' );
		assert_same( true, $args['public'] );
		assert_same( false, $args['exclude_from_search'] ?? ! $args['public'], 'found by the site search' );
		assert_same( false, post_type_supports( Vfd_Store::POST_TYPE, 'accept-markdown' ) );
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- the hook belongs to CircleOne Markdown-vastaukset, which names it with a slash
		assert_same( "# SUP\n", apply_filters( 'accept_markdown/output', "# SUP\n", kohde( SUP ) ), 'nothing is added to the Markdown of a kohde' );
	}
);

/* ---------------------------------------------------------------- ei sivupuuta */

test(
	'sivupuu: kohteet are not pages of the page tree when the matkailusivu is set',
	function () {
		sync_setup( sakyla_products() );
		$pages = travel_pages();
		run_sync();
		$manual = manual_kohde( 'Katismaan saari' );
		editor_saves( $manual );

		$listed = array( get_post( $pages['fi']['section'] ), get_post( $pages['fi']['travel'] ) );
		$args   = array(
			'child_of' => $pages['fi']['travel'],
			'parent'   => -1,
		);
		assert_same( $listed, apply_filters( 'get_pages', $listed, $args ) );
		foreach ( kohteet() as $kohde ) {
			assert_same( 0, $kohde->post_parent, $kohde->post_title );
		}
	}
);

test(
	'matkailusivu: vfd_get_travel_products returns the published kohteet of a language in alphabetical order',
	function () {
		sync_setup( sakyla_products() );
		run_sync();
		assert_same( array( 'Family Cottage', 'Hirsihuvila Metso', 'Kalastuspäivä oppaan kanssa', 'SUP-lautojen vuokraus', 'Säkylän kirkko' ), array_map( static fn( $p ) => $p->post_title, vfd_get_travel_products() ) );
		assert_same( array( 'Family Cottage', 'Fishing day with guide', 'Rent a SUP-board', 'Säkylän kirkko', 'Villa "Metso"' ), array_map( static fn( $p ) => $p->post_title, vfd_get_travel_products( 'en' ) ), 'same language only' );

		$GLOBALS['wpt']['pll']['current'] = 'uk';
		assert_same( 5, count( vfd_get_travel_products() ) );
		assert_same( 'uk', Vfd_Lang::of_post( vfd_get_travel_products()[0]->ID ), 'the current language by default' );
	}
);

test(
	'matkailusivu: vfd_get_travel_products leaves out piilotetut and unpublished kohteet',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		editor_saves( kohde( SUP )->ID, array( Vfd_Fields::HIDE => 1 ) );
		wp_update_post(
			array(
				'ID'          => kohde( METSO )->ID,
				'post_status' => 'draft',
			)
		);
		assert_same( array( 'Family Cottage', 'Kalastuspäivä oppaan kanssa', 'Säkylän kirkko' ), array_map( static fn( $p ) => $p->post_title, vfd_get_travel_products() ) );
	}
);

test(
	'matkailusivu: Finnish alphabetical order puts å, ä and ö after z',
	function () {
		assert_true( Vfd_Travel_Page::compare_titles( 'Säkylän kirkko', 'Sup' ) > 0 );
		assert_true( Vfd_Travel_Page::compare_titles( 'Ähtäri', 'Zoo' ) > 0 );
		assert_true( Vfd_Travel_Page::compare_titles( 'Öljy', 'Ähtäri' ) > 0 );
	}
);

/* ---------------------------------------------------------------- asetukset */

test(
	'asetukset: the first save of the settings keeps the lists and takes the matkailusivu into use',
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
				'city_code'   => '783',
				'always_ids'  => HARJU . "\n",
				'never_ids'   => METSO,
				'travel_page' => (string) $travel,
			)
		);
		assert_same( array( HARJU ), Vfd_Settings::always_ids(), 'WordPress sanitises a first save twice' );
		assert_same( array( METSO ), Vfd_Settings::never_ids() );
		assert_same( 'http://example.test/matkailu/#kohde-sup-lautojen-vuokraus', get_permalink( kohde( SUP ) ) );
		assert_true( ! array_key_exists( 'tree_enabled', Vfd_Settings::all() ), 'the page tree setting is gone' );
	}
);

test(
	'matkailusivu: choosing another matkailusivu moves the links of every kohde to it',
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
		assert_same( 'http://example.test/matkailu/#kohde-sup-lautojen-vuokraus', get_permalink( kohde( SUP ) ) );
		Vfd_Settings::update( array( 'travel_page' => $new ) );
		assert_same( 'http://example.test/nahtavaa/#kohde-sup-lautojen-vuokraus', get_permalink( kohde( SUP ) ) );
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

test(
	'matkailusivu: relinking its Polylang group does not move the links of the kohteet of a language',
	function () {
		sync_setup( array( fixture( SUP ) ) );
		$pages = travel_pages();
		run_sync();
		$contact = a_page( 'Contact', 'en' );
		relink_en_travel( $pages, $contact );

		assert_same( $pages['en']['travel'], Vfd_Travel_Page::page_id( 'en' ) );
		editor_saves( kohde( SUP, 'en' )->ID );
		assert_same( 'http://example.test/en/culture-and-leisure/tourism/#kohde-rent-a-sup-board', get_permalink( kohde( SUP, 'en' ) ) );
	}
);

test(
	'matkailusivu: unlinking the version of a language keeps it as the matkailusivu of the language',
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
		$kohde = manual_kohde( 'My kohde', 'en' );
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
		$tourism = a_page( 'Visit', 'en' );
		relink_en_travel( $pages, $tourism );
		assert_same( $pages['en']['travel'], Vfd_Travel_Page::page_id( 'en' ) );

		admin_saves_settings();

		assert_same( $tourism, Vfd_Travel_Page::page_id( 'en' ) );
		assert_same( 'http://example.test/en/visit/#kohde-rent-a-sup-board', get_permalink( kohde( SUP, 'en' ) ) );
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
		Vfd_Travel_Page::register();
		$sights = page_versions(
			array(
				'fi' => 'Nähtävää',
				'en' => 'Sights',
			)
		);
		update_option(
			Vfd_Settings::OPTION,
			Vfd_Admin::sanitize(
				array(
					'api_key'     => '',
					'travel_page' => $sights['fi'],
				) + Vfd_Settings::all()
			),
			false
		);

		assert_same( $sights['en'], Vfd_Travel_Page::page_id( 'en' ) );
		assert_same( 'http://example.test/en/sights/#kohde-rent-a-sup-board', get_permalink( kohde( SUP, 'en' ) ) );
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
			$other = a_page( 'Contact', 'en', $status );
			relink_en_travel( $pages, $other ); // any user who may edit a post can link it

			assert_same( 0, Vfd_Travel_Page::page_id( 'en' ), $status );
			run_sync();
			editor_saves( kohde( SUP, 'en' )->ID );
			assert_same( 'http://example.test/en/', get_permalink( kohde( SUP, 'en' ) ), "$status: the link does not lead to it" );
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

/* ---------------------------------------------------------------- päivitys versiosta 0.8.2 */

/** A site as 0.8.2 left it: kohteet under the matkailusivu, its paths stored, the page tree setting saved. */
function site_of_0_8_2(): array {
	sync_setup( array( fixture( SUP ) ) );
	$pages = travel_pages();
	run_sync();
	$manual = manual_kohde( 'Katismaan saari' );
	foreach ( kohteet() as $kohde ) {
		$kohde->post_parent = $pages[ Vfd_Lang::of_post( $kohde->ID ) ]['travel'];
	}
	wp_trash_post( kohde( SUP, 'uk' )->ID );
	Vfd_Settings::update( array( 'tree_enabled' => true ) );
	update_option( 'vfd_travel_paths', array( 'fi' => array( 'id' => $pages['fi']['travel'] ) ) );
	update_option( 'vfd_flush_rewrite', 1 );
	update_option( 'rewrite_rules', array( '^kulttuuri\-ja\-vapaa\-aika/matkailu/([^/]+)/?$' => 'index.php?vfd_product=$matches[1]&lang=fi' ) );
	return array( $pages, $manual );
}

test(
	'päivitys: updating from 0.8.2 clears the parents of kohteet, the stored paths, the page tree setting and the rewrite rules',
	function () {
		[$pages, $manual] = site_of_0_8_2();

		Vfd_Upgrade::run();

		foreach ( kohteet( null, Vfd_Store::ALL_STATUSES ) as $kohde ) {
			assert_same( 0, $kohde->post_parent, $kohde->post_title . ' ' . $kohde->post_status );
		}
		assert_same( $pages['fi']['section'], get_post( $pages['fi']['travel'] )->post_parent, 'pages keep their parents' );
		assert_same( false, get_option( 'vfd_travel_paths' ) );
		assert_same( false, get_option( 'vfd_flush_rewrite' ) );
		assert_same( false, get_option( 'rewrite_rules' ), 'WordPress builds the rules again on the next request, without the old ones' );
		assert_true( ! array_key_exists( 'tree_enabled', (array) get_option( Vfd_Settings::OPTION ) ) );
		assert_same( $pages['fi']['travel'], Vfd_Settings::get( 'travel_page' ), 'the matkailusivu stays' );
		assert_same( $pages['en']['travel'], Vfd_Travel_Page::page_id( 'en' ), 'and its pinned language versions' );
		assert_same( Vfd_Upgrade::VERSION, get_option( Vfd_Upgrade::OPTION ) );
		assert_same( 'http://example.test/kulttuuri-ja-vapaa-aika/matkailu/#kohde-katismaan-saari', get_permalink( $manual ) );
	}
);

test(
	'päivitys: the upgrade runs once',
	function () {
		site_of_0_8_2();
		Vfd_Upgrade::run();
		update_option( 'rewrite_rules', array( 'rule' => 'query' ) );

		Vfd_Upgrade::run();

		assert_same( array( 'rule' => 'query' ), get_option( 'rewrite_rules' ) );
	}
);

test(
	'päivitys: a new site has nothing to upgrade',
	function () {
		sync_setup( array() );
		Vfd_Upgrade::run();
		assert_same( Vfd_Upgrade::VERSION, get_option( Vfd_Upgrade::OPTION ) );
	}
);
