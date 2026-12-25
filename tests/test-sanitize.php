<?php
declare(strict_types=1);

/**
 * Companies type the DataHub texts themselves, so the sync cleans every value
 * before it saves it: plain text in text fields, only web addresses in links.
 */

/** Metso with harmful values in every place a company can type into. */
function harmful_metso(): array {
	$product = fixture( METSO );
	foreach ( $product['productInformations'] as &$info ) {
		$info['name']       = 'Hirsihuvila <script>alert(1)</script>Metso';
		$info['url']        = 'javascript:alert(1)';
		$info['webshopUrl'] = ' https://kauppa.example/metso ';
	}
	unset( $info );
	$product['contactDetails'][0]['phone']       = '<b>040</b> 000 0001';
	$product['contactDetails'][0]['email']       = "info@example.com\n<img src=x onerror=alert(1)>";
	$product['postalAddresses'][0]['streetName'] = '<i>Säkyläntie</i> 275';
	$product['postalAddresses'][0]['postalCode'] = '27800<script>x</script>';
	$product['postalAddresses'][0]['city']       = "Säkylä\t<br>";
	$product['company']['businessName']          = 'Kristalli<u>ranta</u>';
	$product['company']['websiteUrl']            = 'data:text/html,<script>alert(1)</script>';
	$product['socialMedia']['socialMediaLinks']  = array(
		array(
			'linkType'     => 'facebook',
			'verifiedLink' => array( 'url' => 'javascript:alert(1)' ),
		),
		array(
			'linkType'     => '<b>instagram</b>',
			'verifiedLink' => array( 'url' => 'https://www.instagram.com/esimerkki' ),
		),
	);
	$product['productTags']                      = array(
		array( 'tag' => 'cottages_villas' ),
		array( 'tag' => '<b>pet_friendly</b>' ),
	);
	$product['productAvailabilityLanguages']     = array(
		array( 'language' => 'fi' ),
		array( 'language' => '<u>en</u>' ),
	);
	$product['productCertificates']              = array(
		array(
			'certificate'        => 'stf',
			'certificateDetails' => array(
				'name'        => '<b>Merkki</b>',
				'description' => "Rivi 1\n<script>alert(1)</script>Rivi 2",
				'logoUrl'     => 'javascript:alert(1)',
				'websiteUrl'  => 'https://merkki.example/',
			),
		),
	);
	$product['productVideos']                    = array(
		array(
			'title' => 'Paha',
			'url'   => 'javascript:alert(1)',
		),
		array(
			'title' => '<b>Esittely</b>',
			'url'   => 'https://video.example/1',
		),
	);
	$product['productImages'][0]['altText']      = 'Huvila <script>alert(1)</script>järvellä';
	$product['productImages'][0]['copyright']    = '<a href="javascript:alert(1)">Kuvaaja</a>';
	return $product;
}

test(
	'puhdistus: the name of a DataHub-kohde is saved as plain text in every language version',
	function () {
		sync_setup( array( harmful_metso() ), array( 'translate_names' => true ) );
		run_sync();
		assert_same( 'Hirsihuvila Metso', kohde( METSO, 'fi' )->post_title );
		assert_same( 'Hirsihuvila Metso', kohde( METSO, 'en' )->post_title );
		assert_same( 'UK:Hirsihuvila Metso', kohde( METSO, 'uk' )->post_title, 'the machine translated version too' );

		Vfd_Settings::update( array( 'translate_names' => false ) );
		run_sync();
		assert_same( 'Hirsihuvila Metso', kohde( METSO, 'uk' )->post_title, 'and the name copied from the source' );
	}
);

test(
	'puhdistus: text fields of a DataHub-kohde are saved as plain text',
	function () {
		sync_setup( array( harmful_metso() ), array(), false );
		run_sync();
		$metso = kohde( METSO );
		assert_same( '040 000 0001', field( $metso, 'vfd_phone' ) );
		assert_same( 'info@example.com', field( $metso, 'vfd_email' ) );
		assert_same( 'Säkyläntie 275', field( $metso, 'vfd_street_address' ) );
		assert_same( '27800', field( $metso, 'vfd_postal_code' ) );
		assert_same( 'Säkylä', field( $metso, 'vfd_city' ) );
		assert_same( 'Kristalliranta', field( $metso, 'vfd_company_name' ) );
		assert_same( 'cottages_villas, pet_friendly', field( $metso, 'vfd_datahub_tags' ) );
		assert_same( 'fi, en', field( $metso, 'vfd_service_languages' ) );
	}
);

test(
	'puhdistus: a link that is not a web address is left empty, and its row is dropped',
	function () {
		sync_setup( array( harmful_metso() ), array(), false );
		run_sync();
		$metso = kohde( METSO );
		assert_same( '', field( $metso, 'vfd_website_url' ), 'javascript: address' );
		assert_same( 'https://kauppa.example/metso', field( $metso, 'vfd_webshop_url' ) );
		assert_same( '', field( $metso, 'vfd_company_website' ), 'data: address' );
		assert_same(
			array(
				array(
					'type' => 'instagram',
					'url'  => 'https://www.instagram.com/esimerkki',
				),
			),
			field( $metso, 'vfd_social_links' )
		);
		assert_same(
			array(
				array(
					'title' => 'Esittely',
					'url'   => 'https://video.example/1',
				),
			),
			field( $metso, 'vfd_videos' )
		);
	}
);

test(
	'puhdistus: a certificate keeps its line breaks but no markup, and only web addresses',
	function () {
		sync_setup( array( harmful_metso() ), array(), false );
		run_sync();
		assert_same(
			array(
				array(
					'name'        => 'Merkki',
					'description' => "Rivi 1\nRivi 2",
					'logo_url'    => '',
					'website_url' => 'https://merkki.example/',
				),
			),
			field( kohde( METSO ), 'vfd_certificates' )
		);
	}
);

test(
	'puhdistus: the alt text and the copyright of an image are saved as plain text',
	function () {
		sync_setup( array( harmful_metso() ), array(), false );
		run_sync();
		$product = harmful_metso();
		$image   = 0;
		foreach ( $GLOBALS['wpt']['posts'] as $post ) {
			if ( $post->post_type === 'attachment' && get_post_meta( $post->ID, Vfd_Images::META_SOURCE_URL, true ) === $product['productImages'][0]['originalUrl'] ) {
				$image = $post->ID;
			}
		}
		assert_true( $image > 0, 'the image was imported' );
		assert_same( 'Huvila järvellä', get_post_meta( $image, '_wp_attachment_image_alt', true ) );
		assert_same( 'Kuvaaja', get_post_meta( $image, Vfd_Images::META_COPYRIGHT, true ) );
		assert_same( 'Kuvaaja', get_post( $image )->post_excerpt );
	}
);

test(
	'puhdistus: a kohde synced before the cleaning is rewritten once, although DataHub did not change',
	function () {
		$client = sync_setup( array( fixture( METSO ) ), array(), false );
		run_sync();
		$metso = kohde( METSO );
		// As an older version of the plugin stored it.
		update_field( Vfd_Fields::key( 'vfd_website_url' ), 'javascript:alert(1)', $metso->ID );
		$older = md5( wp_json_encode( fixture( METSO ) ) . '|1|fi|fi' );
		update_post_meta( $metso->ID, Vfd_Store::META_HASH, $older );

		run_sync();

		assert_same( 'https://www.kristalliranta.fi/majoitus', field( kohde( METSO ), 'vfd_website_url' ) );
	}
);

test(
	'puhdistus: prices and opening hours hold no markup either',
	function () {
		$product                                = fixture( METSO );
		$product['productPricings']             = array(
			array(
				'pricingType' => '<b>chargeable</b>',
				'fromPrice'   => 120,
				'toPrice'     => 180,
				'pricingUnit' => '<i>night</i>',
			),
		);
		$product['businessHours']['default']    = array(
			array(
				'weekday' => '<b>monday</b>',
				'open'    => true,
				'opens'   => '<b>09:00:00',
				'closes'  => '17:00:00',
			),
		);
		$product['businessHours']['exceptions'] = array(
			array(
				'start'        => '2026-12-24<script>x</script>',
				'end'          => '<b>2026-12-26</b>',
				'openingHours' => array(
					array(
						'weekday' => '<u>thursday</u>',
						'date'    => '<i>2026-12-24</i>',
						'open'    => true,
						'opens'   => '10:00:00',
						'closes'  => '<b>14:00:00</b>',
					),
				),
			),
		);
		sync_setup( array( $product ), array(), false );
		run_sync();
		$metso = kohde( METSO );
		assert_same(
			array(
				array(
					'type' => 'chargeable',
					'from' => '120',
					'to'   => '180',
					'unit' => 'night',
				),
			),
			field( $metso, 'vfd_prices' )
		);
		assert_same(
			array(
				array(
					'weekday' => 'monday',
					'open'    => 1,
					'opens'   => '09:00',
					'closes'  => '17:00',
				),
			),
			field( $metso, 'vfd_opening_hours' )
		);
		assert_same(
			array(
				array(
					'start'   => '2026-12-24',
					'end'     => '2026-12-26',
					'weekday' => 'thursday',
					'date'    => '2026-12-24',
					'open'    => 1,
					'opens'   => '10:00',
					'closes'  => '14:00',
				),
			),
			field( $metso, 'vfd_hours_exceptions' )
		);
	}
);

test(
	'puhdistus: a name that is only markup is no name, so that language has no DataHub text',
	function () {
		$product = fixture( METSO );
		foreach ( $product['productInformations'] as &$info ) {
			if ( $info['language'] === 'en' ) {
				$info['name'] = '<script>alert(1)</script>';
			}
		}
		unset( $info );
		sync_setup( array( $product ) );
		run_sync();
		assert_same( 'Hirsihuvila Metso', kohde( METSO, 'fi' )->post_title );
		assert_same( 'Hirsihuvila Metso', kohde( METSO, 'en' )->post_title, 'the Finnish name instead' );
		assert_same( '1', get_post_meta( kohde( METSO, 'en' )->ID, Vfd_Store::META_MACHINE_TRANSLATED, true ), 'machine translated from Finnish' );
	}
);

/** C0 and C1 control characters other than a line break: a terminal may act on them. */
const CONTROL_CHARACTERS = '/[\x00-\x09\x0B-\x1F\x7F\x{80}-\x{9F}]/u';

test(
	'puhdistus: control characters in DataHub text are not saved',
	function () {
		$product                               = renamed( fixture( METSO ), 'fi', "Metso \u{9B}2J\u{1B}[0m\u{07}" );
		$product['contactDetails'][0]['phone'] = "040\u{9B}31m 000 0001";
		$product['productInformations'][0]['description']                       = "Rivi 1\u{1B}[2J\nRivi 2\u{85}";
		$product['productCertificates'][0]['certificateDetails']['description'] = "Rivi 1\u{1B}[2J\r\nRivi 2\u{9B}";
		sync_setup( array( $product ), array( 'translate_names' => true ) );
		run_sync();
		assert_same( 'Metso 2J[0m', kohde( METSO, 'fi' )->post_title );
		assert_same( 'UK:Metso 2J[0m', kohde( METSO, 'uk' )->post_title, 'the machine translated version too' );
		assert_same( '04031m 000 0001', field( kohde( METSO, 'fi' ), 'vfd_phone' ) );
		assert_same( 0, preg_match( CONTROL_CHARACTERS, kohde( METSO, 'fi' )->post_content ), 'the description keeps no control character' );
		assert_same( "Rivi 1[2J\nRivi 2", field( kohde( METSO, 'fi' ), 'vfd_certificates' )[0]['description'], 'several lines keep their line breaks only' );
	}
);

test(
	'puhdistus: a control character inside a tag does not make the tag after cleaning',
	function () {
		foreach ( array( "\x0B", "\x0C", "\t", "\r", "\u{85}", "\u{9B}" ) as $c ) {
			$tag = "<{$c}img src=x onerror=alert(1)>";
			assert_true( ! str_contains( Vfd_Fields::text( "Nimi $tag" ), '<img' ), 'text: ' . bin2hex( $c ) );
			assert_true( ! str_contains( Vfd_Fields::lines( "Rivi 1\n$tag" ), '<img' ), 'lines: ' . bin2hex( $c ) );
		}
		assert_same( "Rivi 1\nRivi 2\nRivi 3", Vfd_Fields::lines( "Rivi 1\r\nRivi 2\rRivi 3" ), 'line breaks of any kind stay' );
		assert_same( 'Sarake 1 Sarake 2', Vfd_Fields::text( "Sarake 1\tSarake 2" ), 'a tab is a space' );
	}
);

test(
	'WP-CLI: a name typed with control characters does not reach the operator\'s terminal',
	function () {
		sync_setup( array() );
		$image = wp_insert_post(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'post_title'  => 'ranta.jpg',
			)
		);
		update_post_meta( $image, '_wp_attached_file', '2026/12/ranta.jpg' );
		// WordPress keeps C1 characters in a title an editor types.
		$id = manual_kohde( "Uimaranta \u{9B}2J\u{1B}[31m", 'fi', array( Vfd_Fields::GALLERY => array( $image ) ) );
		set_post_thumbnail( $id, $image );

		$out = cli_output( 'translate', array( 'dry-run' => true ) );
		assert_true( str_contains( $out, 'Uimaranta' ), 'the queue lists the kohde' );
		assert_same( 0, preg_match( CONTROL_CHARACTERS, $out ), 'translate --dry-run' );

		run_sync();
		$en = Vfd_Store::versions( $id )['en'];
		wp_update_post(
			array(
				'ID'         => $en,
				'post_title' => "Beach \u{9B}2J",
			)
		);
		$out = cli_output( 'reset_names', array( 'dry-run' => true ) );
		assert_true( str_contains( $out, 'Beach' ), 'the old name is listed' );
		assert_same( 0, preg_match( CONTROL_CHARACTERS, $out ), 'reset-names --dry-run' );

		media_languages_on();
		pll_set_post_language( $image, 'fi' );
		PLL()->model->post->create_media_translation( $image, 'en' );
		$out = cli_output( 'relink_images', array( 'dry-run' => true ) );
		assert_true( str_contains( $out, 'Beach' ), 'the version is listed' );
		assert_same( 0, preg_match( CONTROL_CHARACTERS, $out ), 'relink-images --dry-run' );
	}
);

test(
	'puhdistus: a less-than sign that opens no tag stays, as the entity WordPress stores',
	function () {
		$product = fixture( METSO );
		foreach ( $product['productInformations'] as &$info ) {
			$info['name'] = 'Kahvila & ravintola <3 kesä';
		}
		unset( $info );
		$product['company']['businessName'] = 'Pito & Palvelu, a < b';
		sync_setup( array( $product ), array(), false );
		run_sync();
		assert_same( 'Kahvila & ravintola &lt;3 kesä', kohde( METSO )->post_title );
		assert_same( 'Pito & Palvelu, a &lt; b', field( kohde( METSO ), 'vfd_company_name' ) );
	}
);

/* ---------------------------------------------------------------- konekäännöksen tulos */

/** Text that shows a tag without being one, as the block editor and ACF store it. */
const SHOWN_TAG = '&lt;img src=x onerror=alert(1)&gt;';

/** @param string[] $values */
function assert_no_event_handler( array $values ): void {
	foreach ( $values as $name => $value ) {
		assert_true( ! str_contains( (string) $value, 'onerror' ), $name . ' holds markup: ' . $value );
	}
}

test(
	'konekäännös: markup a translation makes of escaped text is not stored in a käsin lisätty kohde',
	function () {
		sync_setup( array(), array( 'translate_names' => true ) );
		Fake_Translator::$decodes = true;
		$id                       = manual_kohde(
			'Saari ' . SHOWN_TAG,
			'fi',
			array(
				Vfd_Fields::EXTRA_INFO  => '<p>' . SHOWN_TAG . '</p>',
				Vfd_Fields::EXTRA_LINKS => array(
					array(
						'title' => SHOWN_TAG,
						'url'   => 'https://example.test/',
					),
				),
			),
			'<!-- wp:paragraph --><p>' . SHOWN_TAG . '</p><!-- /wp:paragraph -->'
		);
		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => SHOWN_TAG,
			)
		);
		run_sync();
		$en   = Vfd_Store::versions( $id )['en'];
		$post = get_post( $en );
		assert_no_event_handler(
			array(
				'title'      => $post->post_title,
				'excerpt'    => $post->post_excerpt,
				'content'    => $post->post_content,
				'lisätietoa' => field( $en, Vfd_Fields::EXTRA_INFO ),
				'link title' => field( $en, Vfd_Fields::EXTRA_LINKS )[0]['title'],
			)
		);
		assert_same( 'EN:Saari', $post->post_title, 'a name is plain text' );
		assert_same( 'EN:<p><img src=x></p>', field( $en, Vfd_Fields::EXTRA_INFO ) );
	}
);

test(
	'konekäännös: the plain text fields of a käsin lisätty kohde keep their characters',
	function () {
		sync_setup( array(), array( 'translate_names' => true ) );
		$id = manual_kohde( 'Sauna & palju "Ranta"' );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => "Sauna & palju\nRanta 'Itä'",
			)
		);
		run_sync();
		$en = get_post( Vfd_Store::versions( $id )['en'] );
		assert_same( 'EN:Sauna & palju "Ranta"', $en->post_title );
		assert_same( "EN:Sauna & palju\nRanta 'Itä'", $en->post_excerpt );
	}
);

test(
	'konekäännös: markup a translation makes of escaped text is not stored in the lisätietoa of a DataHub-kohde',
	function () {
		sync_setup( array( fixture( METSO ) ) );
		run_sync();
		Fake_Translator::$decodes = true;
		editor_saves( kohde( METSO )->ID, array( Vfd_Fields::EXTRA_INFO => '<p>' . SHOWN_TAG . '</p>' ) );
		run_sync( Vfd_Sync_Mode::Incremental );
		assert_same( 'UK:<p><img src=x></p>', field( kohde( METSO, 'uk' ), Vfd_Fields::EXTRA_INFO ) );
	}
);

/* ---------------------------------------------------------------- asetukset ja kuvien osoitteet */

test(
	'asetukset: the error DataHub gives for a refused API key is shown as text',
	function () {
		sync_setup( array() );
		$GLOBALS['vfd_test_http'] = array(
			array(
				'response' => array( 'code' => 401 ),
				'body'     => '<img src=x onerror=alert(1)>',
			),
		);
		Vfd_Admin::sanitize( array( 'api_key' => 'refused-key-with-markup' ) );
		$message = (string) end( $GLOBALS['wpt']['settings_errors'] )['message'];
		assert_contains( 'DataHub API 401: &lt;img src=x onerror=alert(1)&gt;', $message );
	}
);

test(
	'kuvat: only images on DataHub\'s image service over https are downloaded',
	function () {
		$bad = array(
			'http://169.254.169.254/latest/meta-data/image.jpg',
			'http://cdn-datahub.visitfinland.com/images/plain-http.jpeg',
			'https://cdn-datahub.visitfinland.com.example.net/images/look-alike.jpeg',
			'https://user@cdn-datahub.visitfinland.com:8443/images/port.jpeg',
		);
		foreach ( $bad as $url ) {
			$sup                                 = fixture( SUP );
			$sup['productImages'][0]['largeUrl'] = $url;
			sync_setup( array( $sup ) );
			run_sync();
			assert_same( array( $sup['productImages'][1]['largeUrl'] ), $GLOBALS['wpt']['downloads'], $url );
		}
	}
);

test(
	'kuvat: a site can allow another image host with a filter',
	function () {
		$sup                                 = fixture( SUP );
		$sup['productImages'][0]['largeUrl'] = 'https://kuvat.example.fi/sup.jpeg';
		sync_setup( array( $sup ) );
		add_filter( 'vfd_image_hosts', static fn( array $hosts ) => array_merge( $hosts, array( 'kuvat.example.fi' ) ) );
		run_sync();
		assert_same( 2, count( $GLOBALS['wpt']['downloads'] ) );
	}
);

test(
	'osoitteet: an editor\'s address field keeps only http and https addresses, also in repeater rows',
	function () {
		sync_setup( array() );
		$id = manual_kohde( 'Kesäkahvila' );
		log_in( 'author' );
		written_by( $id, get_current_user_id() );
		editor_saves(
			$id,
			array(
				'vfd_website_url'       => 'javascript://%0Aalert(document.cookie)',
				'vfd_webshop_url'       => 'https://kauppa.example.fi/',
				Vfd_Fields::EXTRA_LINKS => array(
					array(
						'title' => 'Paha',
						'url'   => 'JavaScript://x%0Aalert(1)',
					),
					array(
						'title' => 'Hyvä',
						'url'   => 'https://example.fi/',
					),
				),
			)
		);
		assert_same( '', field( $id, 'vfd_website_url' ) );
		assert_same( 'https://kauppa.example.fi/', field( $id, 'vfd_webshop_url' ) );
		assert_same( array( '', 'https://example.fi/' ), array_column( field( $id, Vfd_Fields::EXTRA_LINKS ), 'url' ) );
	}
);

test(
	'osoitteet: the form refuses an address that is not http or https, with a Finnish message',
	function () {
		sync_setup( array() );
		$field = array(
			'key'  => Vfd_Fields::key( 'vfd_website_url' ),
			'name' => 'vfd_website_url',
			'type' => 'url',
		);
		// phpcs:disable WordPress.NamingConventions.ValidHookName.UseUnderscores -- the hook belongs to ACF, which names it with a slash
		assert_true( is_string( apply_filters( 'acf/validate_value/type=url', true, 'javascript://x%0Aalert(1)', $field, 'acf[x]' ) ) );
		assert_same( true, apply_filters( 'acf/validate_value/type=url', true, 'https://example.fi/', $field, 'acf[x]' ) );
		assert_same( true, apply_filters( 'acf/validate_value/type=url', true, '', $field, 'acf[x]' ) );
		$other = array(
			'key'  => 'field_someone_else',
			'name' => 'oma',
			'type' => 'url',
		);
		assert_same( true, apply_filters( 'acf/validate_value/type=url', true, 'ftp://example.fi/', $other, 'acf[x]' ), 'another plugin\'s field is left alone' );
		// phpcs:enable
	}
);
