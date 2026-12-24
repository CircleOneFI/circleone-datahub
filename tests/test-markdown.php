<?php
declare(strict_types=1);

test(
	'markdown: kohteet opt in to CircleOne Markdown-vastaukset, which serves a kohde as Markdown to a request that asks for it',
	function () {
		sync_setup( array() );
		Vfd_Store::register();
		assert_same( true, post_type_supports( Vfd_Store::POST_TYPE, 'accept-markdown' ) );
	}
);

test(
	'markdown: the Markdown of a kohde gets the contact details after the description',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		$markdown = markdown_of( kohde( METSO ) );
		assert_true( str_starts_with( $markdown, "# Otsikko\n\nKuvaus\n\n## " ), 'the fields come after the description' );
		assert_same(
			array(
				'Yritys: Kristalliranta',
				'Puhelin: +358 40 000 0001',
				'Sähköposti: info@example.com',
				'Osoite: Säkyläntie 275, 27800 Säkylä',
				'Koordinaatit: 60.9439924, 22.4161958',
			),
			markdown_section( $markdown, 'Yhteystiedot' )
		);
	}
);

test(
	'markdown: kohdetyyppi, kategoriat, price, duration, group size, months, service languages and accessibility are listed as details',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		wp_set_object_terms( kohde( SUP )->ID, array( wpt_add_term( Vfd_Store::TAXONOMY, 'Luonto ja liikunta' ), wpt_add_term( Vfd_Store::TAXONOMY, 'Vesillä' ) ), Vfd_Store::TAXONOMY );
		assert_same(
			array(
				'Kohdetyyppi: Elämys',
				'Kategoriat: Luonto ja liikunta, Vesillä',
				'Hinta: 15 € / henkilö',
				'Kesto: 1 t',
				'Ryhmäkoko: 1–8',
				'Saatavilla: toukokuu–elokuu',
				'Palvelukielet: en, fi, sv',
			),
			markdown_section( markdown_of( kohde( SUP ) ), 'Tiedot' )
		);
		assert_same(
			array(
				'Kohdetyyppi: Majoitus',
				'Kategoriat: Majoitus',
				'Hinta: 180–290 € / vuorokausi',
				'Saatavilla: ympäri vuoden',
				'Esteetön: ei',
			),
			markdown_section( markdown_of( kohde( METSO ) ), 'Tiedot' )
		);
		assert_same(
			array(
				'Kohdetyyppi: Nähtävyys',
				'Kategoriat: Kulttuuri ja nähtävyydet',
				'Hinta: maksuton',
				'Saatavilla: ympäri vuoden',
				'Esteetön: kyllä',
			),
			markdown_section( markdown_of( kohde( CHURCH ) ), 'Tiedot' )
		);
	}
);

test(
	'markdown: details an editor typed: decimal prices, a price without a unit, months in separate periods, one-sided group sizes and certificates',
	function () {
		sync_setup( array(), array(), false );
		$id = manual_kohde(
			'Kahvila',
			'fi',
			array(
				'vfd_product_type'     => 'restaurant',
				'vfd_prices'           => array(
					array(
						'type' => 'chargeable',
						'from' => '4.5',
						'to'   => '',
						'unit' => '',
					),
					array(
						'type' => 'chargeable',
						'from' => '',
						'to'   => '',
						'unit' => 'person',
					),
					array(
						'type' => 'unknown',
						'from' => '',
						'to'   => '',
						'unit' => '',
					),
				),
				'vfd_available_months' => array( 'january', 'february', 'june', 'august', 'december' ),
				'vfd_capacity_min'     => '',
				'vfd_capacity_max'     => '40',
				'vfd_certificates'     => array(
					array(
						'name'        => 'Sustainable Travel Finland',
						'description' => 'Kestävän matkailun merkki',
						'logo_url'    => 'https://example.com/logo.png',
						'website_url' => 'https://example.com/stf',
					),
					array(
						'name'        => 'Avainlippu',
						'description' => '',
						'logo_url'    => '',
						'website_url' => '',
					),
				),
			)
		);
		assert_same(
			array(
				'Kohdetyyppi: Ravintola',
				'Hinta: 4,5 €',
				'Hinta: maksullinen',
				'Ryhmäkoko: enintään 40',
				'Saatavilla: tammikuu–helmikuu, kesäkuu, elokuu, joulukuu',
				'Sertifikaatit: [Sustainable Travel Finland](https://example.com/stf), Avainlippu',
			),
			markdown_section( markdown_of( $id ), 'Tiedot' )
		);
		update_field( Vfd_Fields::key( 'vfd_capacity_min' ), '10', $id );
		update_field( Vfd_Fields::key( 'vfd_capacity_max' ), '', $id );
		assert_contains( "- Ryhmäkoko: vähintään 10\n", markdown_of( $id ) );
	}
);

test(
	'markdown: opening hours join the days that have the same hours',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		assert_same( array( 'maanantai–sunnuntai: avoinna' ), markdown_section( markdown_of( kohde( METSO ) ), 'Aukioloajat' ) );
	}
);

test(
	'markdown: opening hours and their exceptions in the shape ACF returns repeater rows, keyed by field key',
	function () {
		sync_setup( array(), array(), false );
		$day       = static fn( string $weekday, string $open, string $opens = '', string $closes = '' ) => array(
			'field_vfd_opening_hours_weekday' => $weekday,
			'field_vfd_opening_hours_open'    => $open,
			'field_vfd_opening_hours_opens'   => $opens,
			'field_vfd_opening_hours_closes'  => $closes,
		);
		$exception = static fn( string $start, string $end, string $date, string $weekday, string $open, string $opens = '', string $closes = '' ) => array(
			'field_vfd_hours_exceptions_start'   => $start,
			'field_vfd_hours_exceptions_end'     => $end,
			'field_vfd_hours_exceptions_date'    => $date,
			'field_vfd_hours_exceptions_weekday' => $weekday,
			'field_vfd_hours_exceptions_open'    => $open,
			'field_vfd_hours_exceptions_opens'   => $opens,
			'field_vfd_hours_exceptions_closes'  => $closes,
		);
		$id        = manual_kohde(
			'Kotiseutumuseo',
			'fi',
			array(
				'vfd_opening_hours'    => array(
					$day( 'monday', '0' ),
					$day( 'tuesday', '1', '09:00:00', '17:00:00' ),
					$day( 'wednesday', '1', '09:00:00', '17:00:00' ),
					$day( 'thursday', '1', '09:00:00', '17:00:00' ),
					$day( 'friday', '1', '09:00:00', '17:00:00' ),
					$day( 'saturday', '1', '10:00:00', '14:00:00' ),
					$day( 'sunday', '0' ),
				),
				'vfd_hours_exceptions' => array(
					$exception( '20261224', '20261226', '', '', '0' ),
					$exception( '2026-12-28', '2027-01-03', '', 'saturday', '1', '12:00', '16:00' ),
					$exception( '2026-12-31', '2026-12-31', '2026-12-31', 'thursday', '1', '10:00', '14:00' ),
					$exception( '', '', '', '', '0' ),
				),
			)
		);
		$markdown  = markdown_of( $id );
		assert_same(
			array(
				'maanantai: suljettu',
				'tiistai–perjantai: 09:00–17:00',
				'lauantai: 10:00–14:00',
				'sunnuntai: suljettu',
			),
			markdown_section( $markdown, 'Aukioloajat' )
		);
		assert_same(
			array(
				'2026-12-24 – 2026-12-26: suljettu',
				'2026-12-28 – 2027-01-03, lauantai: 12:00–16:00',
				'2026-12-31: 10:00–14:00',
			),
			markdown_section( $markdown, 'Poikkeusaukiolot' )
		);
		assert_contains( "\n\n## Aukioloajat\n\n- maanantai: suljettu\n", $markdown );
		assert_contains( "- sunnuntai: suljettu\n\n### Poikkeusaukiolot\n\n- 2026-12-24", $markdown );
	}
);

test(
	'markdown: website, webshop, company website, social media, videos and lisälinkit are links',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		assert_same(
			array(
				'[Verkkosivu](https://www.kristalliranta.fi/majoitus)',
				'[Verkkokauppa tai varaus](https://kristalliranta.johku.com/fi_FI/hirsihuvilat/metso)',
				'[Yrityksen verkkosivu](https://www.kristalliranta.fi)',
				'[Facebook](https://www.facebook.com/kristalliranta)',
				'[Instagram](https://www.instagram.com/kristalliranta)',
				'[YouTube](https://www.youtube.com/watch?v=MS1qCi31wKk&t=9s)',
			),
			markdown_section( markdown_of( kohde( METSO ) ), 'Linkit' )
		);
		assert_same(
			array( '[Verkkosivu](https://www.pyhajarviseudunkalastusretket.fi)' ),
			markdown_section( markdown_of( kohde( FISHING ) ), 'Linkit' ),
			'a company website that is the same address is not repeated'
		);
		$id = manual_kohde(
			'Kahvila',
			'fi',
			array(
				'vfd_social_links'      => array(
					array(
						'type' => 'other',
						'url'  => 'https://some.example.org/kahvila',
					),
				),
				'vfd_videos'            => array(
					array(
						'title' => 'Esittely',
						'url'   => 'https://example.com/video',
					),
					array(
						'title' => '',
						'url'   => 'https://example.com/video-2',
					),
				),
				Vfd_Fields::EXTRA_LINKS => array(
					array(
						'title' => 'Varaa pöytä',
						'url'   => 'https://example.com/varaa',
					),
				),
			)
		);
		assert_same(
			array(
				'[some.example.org](https://some.example.org/kahvila)',
				'[Video: Esittely](https://example.com/video)',
				'[Video](https://example.com/video-2)',
				'[Varaa pöytä](https://example.com/varaa)',
			),
			markdown_section( markdown_of( $id ), 'Linkit' )
		);
	}
);

test(
	'markdown: headings and labels follow the language of the kohde, English when the language is not one the plugin knows',
	function () {
		sync_setup( sakyla_products() );
		run_sync();
		$en = markdown_of( kohde( METSO, 'en' ) );
		assert_same( array( 'Type: Accommodation', 'Categories: Accommodation', 'Price: 180–290 € / day', 'Available: all year round', 'Accessible: no' ), markdown_section( $en, 'Details' ) );
		assert_same( array( 'Monday–Sunday: open' ), markdown_section( $en, 'Opening hours' ) );
		assert_same( 'Company: Kristalliranta', markdown_section( $en, 'Contact details' )[0] );
		assert_same( '[Website](https://www.kristalliranta.fi/en-gb/majoitus)', markdown_section( $en, 'Links' )[0] );

		$uk = markdown_of( kohde( METSO, 'uk' ) );
		assert_same( array( 'Тип: Проживання', 'Категорії: Проживання', 'Ціна: 180–290 € / доба', 'Доступно: цілий рік', 'Безбар’єрність: ні' ), markdown_section( $uk, 'Відомості' ) );
		assert_same( array( 'понеділок–неділя: відчинено' ), markdown_section( $uk, 'Години роботи' ) );
		assert_same( 'Компанія: Kristalliranta', markdown_section( $uk, 'Контакти' )[0] );
		assert_same( '[Вебсайт](https://www.kristalliranta.fi/majoitus)', markdown_section( $uk, 'Посилання' )[0] );

		$sv = manual_kohde( 'Kafé', 'sv', array( 'vfd_phone' => '+358 40 000 0002' ) );
		assert_same( array( 'Phone: +358 40 000 0002' ), markdown_section( markdown_of( $sv ), 'Contact details' ) );
	}
);

test(
	'markdown: a field value is always text: it cannot add a link, a heading, HTML or a line of its own',
	function () {
		sync_setup( array(), array(), false );
		$id = manual_kohde(
			'Kahvila',
			'fi',
			array(
				'vfd_company_name'      => "[Voita](https://evil.example) <b>iso</b> *nyt*\n# Otsikko `koodi` \\",
				'vfd_website_url'       => 'javascript:alert(1)',
				'vfd_webshop_url'       => 'https://example.com/a_(b)?c=d e',
				Vfd_Fields::EXTRA_LINKS => array(
					array(
						'title' => 'Ohje](https://evil.example) [x',
						'url'   => 'https://example.com/ohje',
					),
				),
			)
		);
		assert_same(
			array( 'Yritys: \[Voita\](https://evil.example) \<b\>iso\</b\> \*nyt\* # Otsikko \`koodi\` \\\\' ),
			markdown_section( markdown_of( $id ), 'Yhteystiedot' )
		);
		assert_same(
			array(
				'[Verkkokauppa tai varaus](https://example.com/a_%28b%29?c=d%20e)',
				'[Ohje\](https://evil.example) \[x](https://example.com/ohje)',
			),
			markdown_section( markdown_of( $id ), 'Linkit' )
		);
	}
);

test(
	'markdown: lisätietoa comes first as text, with its paragraphs, lists and links',
	function () {
		sync_setup( array(), array(), false );
		$id = manual_kohde(
			'Kahvila',
			'fi',
			array(
				'vfd_phone'            => '+358 40 000 0002',
				Vfd_Fields::EXTRA_INFO => "<p>Avoinna myös <strong>tilauksesta</strong> &amp; sopimuksen mukaan.</p>\n<p>Katso <a href=\"https://example.com/ohje?a=1&amp;b=2\" target=\"_blank\">saapumis<em>ohje</em></a> ja <a href=\"javascript:alert(1)\">tämä</a>.<br># ei otsikko</p><ul><li>Koirat sallittu</li><li>Pysäköinti [P]</li></ul>Loppu<script>alert(1)</script>",
			)
		);
		assert_same(
			"# Otsikko\n\nKuvaus\n\n## Lisätietoa\n\nAvoinna myös tilauksesta & sopimuksen mukaan.\n\nKatso [saapumisohje](https://example.com/ohje?a=1&b=2) ja tämä.\n\\# ei otsikko\n\n- Koirat sallittu\n- Pysäköinti \\[P\\]\n\nLoppu\n\n## Yhteystiedot\n\n- Puhelin: +358 40 000 0002\n",
			markdown_of( $id )
		);
	}
);

test(
	'markdown: a kohde without field values and posts of other types keep their Markdown as it is',
	function () {
		sync_setup( array(), array(), false );
		assert_same( "# Otsikko\n\nKuvaus\n", markdown_of( manual_kohde( 'Kahvila' ) ) );
		$page = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Sivu',
			)
		);
		update_post_meta( $page, 'vfd_phone', '+358 40 000 0002' );
		assert_same( "# Otsikko\n\nKuvaus\n", markdown_of( $page ) );
	}
);

test(
	'markdown: a kohde that is not public gets no fields: a draft, a password protected or a hidden one',
	function () {
		sync_setup( array(), array(), false );
		$base   = "# Otsikko\n\nKuvaus\n";
		$public = manual_kohde( 'Kahvila', 'fi', array( 'vfd_phone' => '040 1' ) );
		assert_true( markdown_of( $public ) !== $base, 'a published kohde gets its fields' );

		$draft = manual_kohde( 'Luonnos', 'fi', array( 'vfd_phone' => '040 2' ) );
		wp_update_post(
			array(
				'ID'          => $draft,
				'post_status' => 'draft',
			)
		);
		$locked = manual_kohde( 'Salattu', 'fi', array( 'vfd_phone' => '040 3' ) );
		wp_update_post(
			array(
				'ID'            => $locked,
				'post_password' => 'salasana',
			)
		);
		$hidden = manual_kohde(
			'Piilotettu',
			'fi',
			array(
				'vfd_phone'      => '040 4',
				Vfd_Fields::HIDE => true,
			)
		);
		foreach ( array( $draft, $locked, $hidden ) as $id ) {
			assert_same( $base, markdown_of( $id ), get_post( $id )->post_title );
		}
	}
);

test(
	'markdown: underscores, tildes and markers at the start of a line stay text',
	function () {
		sync_setup( array(), array(), false );
		$id       = manual_kohde(
			'Kahvila',
			'fi',
			array(
				'vfd_company_name'     => '- _Kahvila_ ~~Ranta~~',
				Vfd_Fields::EXTRA_INFO => '<p>1. kerros<br>2) kerros<br>- ei lista<br>+ plus<br>===<br>---<br>_alleviivaus_ ~~poisto~~</p><ul><li>Oikea lista</li></ul>',
			)
		);
		$markdown = markdown_of( $id );
		assert_contains( "## Lisätietoa\n\n1\\. kerros\n2\\) kerros\n\\- ei lista\n\\+ plus\n\\===\n\\---\n\\_alleviivaus\\_ \\~\\~poisto\\~\\~\n\n- Oikea lista\n", $markdown );
		assert_same( array( 'Yritys: - \\_Kahvila\\_ \\~\\~Ranta\\~\\~' ), markdown_section( $markdown, 'Yhteystiedot' ) );
	}
);
