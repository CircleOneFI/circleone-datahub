<?php
declare(strict_types=1);

test(
	'poisto: uninstall.php loads every class it needs',
	function () {
		// A fresh process: WordPress runs uninstall.php without the plugin's main file.
		$code = 'set_error_handler( static function ( $severity, $message ) { throw new ErrorException( $message, 0, $severity ); } );'
			. 'define( "VFD_TEST_WORDPRESS_ONLY", true ); require ' . var_export( __DIR__ . '/bootstrap.php', true ) . ';'
			. 'define( "WP_UNINSTALL_PLUGIN", "circleone-datahub/circleone-datahub.php" ); require ' . var_export( dirname( __DIR__ ) . '/uninstall.php', true ) . ';'
			. 'echo "uninstalled";';
		exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' 2>&1', $output, $status );
		assert_same( 'uninstalled', implode( "\n", $output ) );
		assert_same( 0, $status );
	}
);

test(
	'poisto: only käsin lisätyt kohteet and kategoriat are left',
	function () {
		sync_setup( sakyla_products(), array( 'notify_email' => 'a@example.test' ) );
		travel_pages();
		$term   = wpt_add_term( Vfd_Store::TAXONOMY, 'Luonto', 'fi' );
		$manual = manual_kohde( 'Katismaan saari' );
		wp_set_object_terms( $manual, array( $term ), Vfd_Store::TAXONOMY );
		run_sync();
		set_transient( 'vfd_example', 1 );
		assert_true( count( kohteet() ) > 10 );
		assert_true( count( Vfd_Images::all_ours() ) > 0 );

		$result = Vfd_Uninstaller::run();

		$left = kohteet( null, Vfd_Store::ALL_STATUSES );
		assert_same( array( 'EN:Katismaan saari', 'Katismaan saari', 'UK:Katismaan saari' ), titles( $left ), 'käsin lisätty kohde in every language' );
		assert_same( array( $term ), wp_get_object_terms( $manual, Vfd_Store::TAXONOMY ) );
		assert_true( isset( $GLOBALS['wpt']['terms'][ $term ] ), 'kategoria kept' );
		assert_same( array(), Vfd_Images::all_ours(), 'downloaded images deleted' );
		assert_true( $result['images'] > 0 );
		foreach ( Vfd_Uninstaller::OPTIONS as $option ) {
			assert_same( false, get_option( $option ), $option );
		}
		assert_same( false, wp_next_scheduled( Vfd_Sync::CRON_FULL ) );
		assert_same( false, wp_next_scheduled( Vfd_Sync::CRON_INCREMENTAL ) );
	}
);

test(
	'poisto: a downloaded image an editor reused on a käsin lisätty kohde stays',
	function () {
		sync_setup( array( fixture( SUP ) ), array(), false );
		run_sync();
		$cover  = get_post_thumbnail_id( kohde( SUP )->ID );
		$manual = manual_kohde( 'Uimaranta' );
		set_post_thumbnail( $manual, $cover );
		Vfd_Uninstaller::run();
		assert_true( get_post( $cover ) !== null );
	}
);

test(
	'poisto: an image in a käsin lisätty kohde\'s gallery stays although the ACF field group is not loaded',
	function () {
		sync_setup( array( fixture( SUP ) ), array(), false );
		run_sync();
		$other  = Vfd_Images::find( 'https://cdn-datahub.visitfinland.com/images/17e146b0-8aa5-11ed-966e-1d832acf86e6.jpeg' );
		$manual = manual_kohde( 'Uimaranta' );
		update_field( Vfd_Fields::key( Vfd_Fields::GALLERY ), array( (string) $other ), $manual ); // ACF stores ids as strings
		$GLOBALS['wpt']['acf_groups'] = array(); // uninstall.php runs without the plugin's acf/include_fields
		Vfd_Uninstaller::run();
		assert_true( get_post( $other ) !== null, 'gallery image kept' );
		assert_same( null, get_post( Vfd_Images::find( SUP_COVER ) ), 'the DataHub-kohde\'s own cover is deleted' );
	}
);

test(
	'poisto: the kategoriat stay, and installing again creates no duplicates',
	function () {
		sync_setup( array( fixture( METSO ) ) );
		run_sync();
		Vfd_Uninstaller::run();
		assert_same( false, get_option( Vfd_Categories::OPTION ) );
		assert_same(
			15,
			count(
				get_terms(
					array(
						'taxonomy'   => Vfd_Store::TAXONOMY,
						'hide_empty' => false,
						'lang'       => '',
					)
				)
			)
		);
		Vfd_Settings::update(
			array(
				'api_key'   => 'test-key',
				'city_code' => '783',
			)
		);
		run_sync();
		assert_same(
			15,
			count(
				get_terms(
					array(
						'taxonomy'   => Vfd_Store::TAXONOMY,
						'hide_empty' => false,
						'lang'       => '',
					)
				)
			)
		);
		assert_same( array( 'Majoitus' ), array_map( static fn( $id ) => get_term( $id )->name, wp_get_object_terms( kohde( METSO )->ID, Vfd_Store::TAXONOMY ) ) );
	}
);
