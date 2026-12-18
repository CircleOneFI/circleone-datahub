<?php
declare(strict_types=1);

/* ---------------------------------------------------------------- osa 1 (#8) */

test(
	'kentät: contact details, address, location, links and company of a DataHub-kohde',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		$metso = kohde( METSO );
		assert_same( '+358 40 000 0001', field( $metso, 'vfd_phone' ) );
		assert_same( 'info@example.com', field( $metso, 'vfd_email' ) );
		assert_same( 'Säkyläntie 275', field( $metso, 'vfd_street_address' ) );
		assert_same( '27800', field( $metso, 'vfd_postal_code' ) );
		assert_same( 'Säkylä', field( $metso, 'vfd_city' ) );
		assert_same( '60.9439924', field( $metso, 'vfd_latitude' ) );
		assert_same( '22.4161958', field( $metso, 'vfd_longitude' ) );
		assert_same( 'https://www.kristalliranta.fi/majoitus', field( $metso, 'vfd_website_url' ) );
		assert_same( 'https://kristalliranta.johku.com/fi_FI/hirsihuvilat/metso', field( $metso, 'vfd_webshop_url' ) );
		assert_same( 'Kristalliranta', field( $metso, 'vfd_company_name' ) );
		assert_same( 'https://www.kristalliranta.fi', field( $metso, 'vfd_company_website' ) );
		assert_same(
			array(
				array(
					'type' => 'facebook',
					'url'  => 'https://www.facebook.com/kristalliranta',
				),
				array(
					'type' => 'instagram',
					'url'  => 'https://www.instagram.com/kristalliranta',
				),
				array(
					'type' => 'youtube',
					'url'  => 'https://www.youtube.com/watch?v=MS1qCi31wKk&t=9s',
				),
			),
			field( $metso, 'vfd_social_links' )
		);
	}
);

test(
	'kentät: prices, kohdetyyppi, DataHub tags, source and the raw data',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		$metso = kohde( METSO );
		assert_same(
			array(
				array(
					'type' => 'chargeable',
					'from' => '180',
					'to'   => '290',
					'unit' => 'day',
				),
			),
			field( $metso, 'vfd_prices' )
		);
		assert_same( 'accommodation', field( $metso, 'vfd_product_type' ) );
		assert_same( 'cottages_villas', field( $metso, 'vfd_datahub_tags' ) );
		assert_same( 'cottages_villas, pet_friendly', field( kohde( COTTAGE, 'fi' ) ?? kohde( COTTAGE, 'fi' ), 'vfd_datahub_tags' ) );
		assert_same( 'datahub', get_post_meta( $metso->ID, Vfd_Fields::SOURCE, true ), 'lähde is plain post meta, queryable' );
		assert_same( METSO, json_decode( get_post_meta( $metso->ID, Vfd_Fields::RAW_META, true ), true )['id'] );
	}
);

test(
	'kentät: lähde can be queried',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		manual_kohde( 'Katismaan saari' );
		assert_same(
			5,
			count(
				get_posts(
					array(
						'post_type'      => Vfd_Store::POST_TYPE,
						'posts_per_page' => -1,
						'meta_key'       => Vfd_Fields::SOURCE,
						'meta_value'     => 'datahub',
					)
				)
			)
		);
		assert_same(
			1,
			count(
				get_posts(
					array(
						'post_type'      => Vfd_Store::POST_TYPE,
						'posts_per_page' => -1,
						'meta_key'       => Vfd_Fields::SOURCE,
						'meta_value'     => 'manual',
					)
				)
			)
		);
	}
);

test(
	'kentät: the sync keeps the paikallinen lisätietoa',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		run_sync();
		update_field( Vfd_Fields::key( Vfd_Fields::EXTRA_INFO ), '<p>Pysäköinti pihalla.</p>', kohde( SUP )->ID );
		$client->products = array_map( static fn( $p ) => $p['id'] === SUP ? renamed( $p, 'fi', 'SUP' ) : $p, sakyla_products() );
		run_sync();
		assert_same( 'SUP', kohde( SUP )->post_title );
		assert_same( '<p>Pysäköinti pihalla.</p>', field( kohde( SUP ), Vfd_Fields::EXTRA_INFO ) );
	}
);

test(
	'kentät: deprecated DataHub fields are not queried',
	function () {
		// Product level names only: nested selections ({ ... }) are dropped first.
		$top = Vfd_Client::PRODUCT_FIELDS;
		while ( preg_match( '/\{[^{}]*\}/', $top ) ) {
			$top = preg_replace( '/\{[^{}]*\}/', '', $top );
		}
		$names = preg_split( '/\s+/', trim( $top ) );
		foreach ( array( 'urlPrimary', 'webshopUrlPrimary', 'openingHours', 'duration', 'durationType' ) as $deprecated ) {
			assert_same( false, in_array( $deprecated, $names, true ), $deprecated );
		}
		assert_true( in_array( 'businessHours', $names, true ) && in_array( 'productDuration', $names, true ) );
	}
);

/* ---------------------------------------------------------------- osa 2 (#9) */

test(
	'kentät: an elämys has opening hours, months, duration, group size and service languages',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		$sup   = kohde( SUP );
		$hours = field( $sup, 'vfd_opening_hours' );
		assert_same( 7, count( $hours ) );
		assert_same(
			array(
				'weekday' => 'monday',
				'open'    => 1,
				'opens'   => '',
				'closes'  => '',
			),
			$hours[0]
		);
		assert_same( array(), field( $sup, 'vfd_hours_exceptions' ) );
		assert_same( array( 'may', 'june', 'july', 'august' ), field( $sup, 'vfd_available_months' ) );
		assert_same( 60, field( $sup, 'vfd_duration_minutes' ) );
		assert_same( '1 t', field( $sup, 'vfd_duration' ) );
		assert_same( 1, field( $sup, 'vfd_capacity_min' ) );
		assert_same( 8, field( $sup, 'vfd_capacity_max' ) );
		assert_same( 'en, fi, sv', field( $sup, 'vfd_service_languages' ) );
		assert_same( '', field( $sup, 'vfd_accessible' ) );
	}
);

test(
	'kentät: a majoitus without duration or group size leaves those fields empty',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		$metso = kohde( METSO );
		assert_same( '', field( $metso, 'vfd_duration_minutes' ) );
		assert_same( '', field( $metso, 'vfd_duration' ) );
		assert_same( '', field( $metso, 'vfd_capacity_min' ) );
		assert_same( '', field( $metso, 'vfd_capacity_max' ) );
		assert_same( '', field( $metso, 'vfd_service_languages' ) );
		assert_same( 'no', field( $metso, 'vfd_accessible' ) );
		assert_same( array(), field( $metso, 'vfd_certificates' ) );
	}
);

test(
	'kentät: accessibility, videos, certificates and exception hours',
	function () {
		$church                                = fixture( CHURCH );
		$church['productCertificates']         = array(
			array(
				'certificate'        => 'stf',
				'certificateDetails' => array(
					'name'        => 'Sustainable Travel Finland',
					'description' => 'Vastuullisuusohjelma',
					'logoUrl'     => 'https://example.test/stf.png',
					'websiteUrl'  => 'https://www.visitfinland.fi/stf',
				),
			),
		);
		$church['businessHours']['exceptions'] = array(
			array(
				'start'        => '2026-12-24',
				'end'          => '2026-12-26',
				'openingHours' => array(),
			),
		);
		sync_setup( array( $church, fixture( COTTAGE ) ), array(), false );
		run_sync();
		assert_same( 'yes', field( kohde( CHURCH ), 'vfd_accessible' ) );
		assert_same(
			array(
				array(
					'name'        => 'Sustainable Travel Finland',
					'description' => 'Vastuullisuusohjelma',
					'logo_url'    => 'https://example.test/stf.png',
					'website_url' => 'https://www.visitfinland.fi/stf',
				),
			),
			field( kohde( CHURCH ), 'vfd_certificates' )
		);
		assert_same(
			array(
				array(
					'start'   => '2026-12-24',
					'end'     => '2026-12-26',
					'weekday' => '',
					'date'    => '',
					'open'    => 0,
					'opens'   => '',
					'closes'  => '',
				),
			),
			field( kohde( CHURCH ), 'vfd_hours_exceptions' )
		);
		assert_same(
			array(
				array(
					'title' => 'Kristalliranta area',
					'url'   => 'https://www.youtube.com/watch?v=MS1qCi31wKk',
				),
			),
			field( kohde( COTTAGE ), 'vfd_videos' )
		);
	}
);

test(
	'kentät: duration is written in the language of the version',
	function () {
		assert_same(
			'1 t 30 min',
			Vfd_Fields::format_duration(
				array(
					'hours'   => 1,
					'minutes' => 30,
				),
				'fi'
			)
		);
		assert_same(
			'2 d 1 h',
			Vfd_Fields::format_duration(
				array(
					'days'  => 2,
					'hours' => 1,
				),
				'en'
			)
		);
		assert_same( '1 год', Vfd_Fields::format_duration( array( 'hours' => 1 ), 'uk' ) );
	}
);

test(
	'kentät: one field set registered for both sources, every DataHub-kenttä has an ACF field',
	function () {
		wp_reset_world();
		Vfd_Fields::register();
		$names = array();
		foreach ( $GLOBALS['wpt']['acf_groups'] as $group ) {
			foreach ( $group['fields'] as $f ) {
				$names[] = $f['name'];
			}
		}
		foreach ( array_merge( Vfd_Fields::DATAHUB_FIELDS, Vfd_Fields::LOCAL_FIELDS, Vfd_Fields::MANUAL_ONLY_FIELDS, array( Vfd_Fields::SOURCE, Vfd_Fields::DATAHUB_ID ) ) as $name ) {
			assert_true( in_array( $name, $names, true ), $name );
		}
		$keys = array_keys( Vfd_Fields::from_product( fixture( SUP ), 'fi' ) );
		assert_same( array(), array_values( array_diff( $keys, Vfd_Fields::DATAHUB_FIELDS ) ), 'mapping writes only DataHub-kentät' );
	}
);
