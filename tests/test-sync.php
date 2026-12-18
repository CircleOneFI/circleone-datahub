<?php
declare(strict_types=1);

test(
	'sync: the five Säkylä products become published kohteet with their names',
	function () {
		sync_setup( sakyla_products(), array(), false );
		$state = run_sync();
		assert_same( 'finished', $state['status'] );
		assert_same(
			array( 'Family Cottage', 'Hirsihuvila Metso', 'Kalastuspäivä oppaan kanssa', 'SUP-lautojen vuokraus', 'Säkylän kirkko' ),
			titles( kohteet( null, array( 'publish' ) ) )
		);
		$church = kohde( CHURCH );
		assert_same( CHURCH, field( $church, Vfd_Fields::DATAHUB_ID ) );
		assert_same( 'datahub', field( $church, Vfd_Fields::SOURCE ) );
		assert_contains( '<!-- wp:paragraph -->', $church->post_content );
	}
);

test(
	'sync: a second run updates the kohteet instead of creating duplicates',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		run_sync();
		assert_same( 5, count( kohteet() ) );
	}
);

test(
	'sync: a synchronous runner does not also schedule a cron tick',
	function () {
		sync_setup( sakyla_products() );
		Vfd_Sync::start( Vfd_Sync_Mode::Full, false );
		assert_same( false, wp_next_scheduled( Vfd_Sync::CRON_TICK ), 'no tick while the caller runs the sync itself' );
		Vfd_Sync::run_to_completion();
		assert_same( 'finished', Vfd_Sync::state()['status'] );
		assert_same( false, wp_next_scheduled( Vfd_Sync::CRON_TICK ), 'nothing left to schedule' );
	}
);

test(
	'sync: muutossynkronointi asks for products changed since the last run start minus an hour and updates only those',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		run_sync();
		$last   = Vfd_Sync::last_sync();
		$before = array_map( static fn( $p ) => $p->post_title, kohteet() );

		// SUP is renamed in DataHub; the others are untouched.
		$client->products = array_map( static fn( $p ) => $p['id'] === SUP ? renamed( $p, 'fi', 'SUP-lautailu' ) : $p, sakyla_products() );
		$client->calls    = array();
		$state            = run_sync( Vfd_Sync_Mode::Incremental );

		assert_same( 'incremental', $state['mode'] );
		assert_same( gmdate( 'Y-m-d\TH:i:s\Z', $last['started_at'] - HOUR_IN_SECONDS ), $client->calls[0]['since'] );
		assert_same( 1, $state['counts']['products'], 'only the changed product' );
		assert_same( 'SUP-lautailu', kohde( SUP )->post_title );
		assert_same( 5, count( kohteet() ) );
		assert_same( count( $before ), count( kohteet( null, array( 'publish' ) ) ) );
	}
);

test(
	'sync: muutossynkronointi falls back to täysi synkronointi before the first full run',
	function () {
		sync_setup( sakyla_products(), array(), false );
		$state = run_sync( Vfd_Sync_Mode::Incremental );
		assert_same( 'full', $state['mode'] );
		assert_same( 5, count( kohteet() ) );
	}
);

test(
	'sync: a tick does not work while another worker holds the lock',
	function () {
		$client = sync_setup( sakyla_products() );
		Vfd_Sync::start( Vfd_Sync_Mode::Full );
		update_option( Vfd_Sync::LOCK_OPTION, time() ); // another worker is inside work()
		Vfd_Sync::tick();
		assert_same( 'products', Vfd_Sync::state()['step'], 'state untouched' );
		assert_same( 0, $client->request_count(), 'no API calls made' );
		assert_true( (bool) wp_next_scheduled( Vfd_Sync::CRON_TICK ), 'tick is retried later' );
		assert_same( 0, count( kohteet() ) );
	}
);

test(
	'sync: a stale lock is taken over',
	function () {
		sync_setup( sakyla_products() );
		Vfd_Sync::start( Vfd_Sync_Mode::Full, false );
		update_option( Vfd_Sync::LOCK_OPTION, time() - 2 * Vfd_Sync::LOCK_TIMEOUT );
		Vfd_Sync::run_to_completion();
		assert_same( 'finished', Vfd_Sync::state()['status'] );
		assert_same( false, get_option( Vfd_Sync::LOCK_OPTION, false ), 'lock released after work' );
	}
);

test(
	'sync: a second run cannot start while one is running',
	function () {
		sync_setup( sakyla_products() );
		assert_true( Vfd_Sync::start( Vfd_Sync_Mode::Full, false ) );
		assert_same( false, Vfd_Sync::start( Vfd_Sync_Mode::Full, false ) );
	}
);

test(
	'sync: cron schedules muutossynkronointi twice a day and täysi synkronointi weekly',
	function () {
		sync_setup( array() );
		Vfd_Sync::activate();
		assert_same( 'twicedaily', $GLOBALS['wpt']['cron'][ Vfd_Sync::CRON_INCREMENTAL ][0]['recurrence'] );
		assert_same( 'weekly', $GLOBALS['wpt']['cron'][ Vfd_Sync::CRON_FULL ][0]['recurrence'] );
	}
);

test(
	'sync: ticks are bounded and a run resumes across ticks',
	function () {
		$products = array();
		for ( $i = 0; $i < 120; $i++ ) {
			$p                                   = fixture( CHURCH );
			$p['id']                             = sprintf( '00000000-0000-0000-0000-%012d', $i );
			$p['productInformations'][0]['name'] = 'Kohde ' . $i;
			$p['productImages']                  = array();
			$products[]                          = $p;
		}
		sync_setup( $products, array(), false );
		Vfd_Sync::start( Vfd_Sync_Mode::Full );
		for ( $tick = 0; $tick < 20 && Vfd_Sync::is_running(); $tick++ ) {
			Vfd_Sync::tick();
		}
		assert_same( 'finished', Vfd_Sync::state()['status'] );
		assert_same( 120, count( kohteet() ) );
		assert_same( 3, Vfd_Sync::state()['requests'], 'three pages of 50' );
	}
);

/* ---------------------------------------------------------------- errors (#5) */

test(
	'sync: a 401 aborts the run at once and nothing is marked poistunut',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		run_sync();
		$client->errors = array( new WP_Error( 'vfd_http_401', 'DataHub API 401: Access denied', array( 'status' => 401 ) ) );
		$state          = run_sync();
		assert_same( 'error', $state['status'] );
		assert_same( 1, $state['errors'] );
		assert_same( 5, count( kohteet( null, array( 'publish' ) ) ), 'every kohde still published' );
		assert_true( Vfd_Sync::is_failing() );
	}
);

test(
	'sync: errors are retried and the fifth error aborts the run',
	function () {
		$client         = sync_setup( sakyla_products(), array(), false );
		$error          = new WP_Error( 'vfd_http_503', 'DataHub API 503', array( 'status' => 503 ) );
		$client->errors = array( $error, $error, $error, $error );
		$state          = run_sync();
		assert_same( 'finished', $state['status'], 'four errors are retried' );
		assert_same( 5, count( kohteet() ) );

		$client->errors = array( $error, $error, $error, $error, $error );
		$state          = run_sync();
		assert_same( 'error', $state['status'] );
		assert_same( 5, $state['errors'] );
	}
);

test(
	'sync: an aborted täysi synkronointi hides nothing',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		run_sync();
		// DataHub fails half way: the page that would have the products never arrives.
		$client->errors = array_fill( 0, 5, new WP_Error( 'vfd_http_500', 'DataHub API 500', array( 'status' => 500 ) ) );
		run_sync();
		assert_same( 5, count( kohteet( null, array( 'publish' ) ) ) );
		foreach ( kohteet() as $post ) {
			assert_same( false, Vfd_Store::is_departed( $post->ID ) );
		}
	}
);

test(
	'sync: failure and recovery each send one email in Finnish',
	function () {
		$client         = sync_setup( sakyla_products(), array( 'notify_email' => 'admin@example.test' ), false );
		$client->errors = array( new WP_Error( 'vfd_http_403', 'DataHub API 403', array( 'status' => 403 ) ) );
		run_sync();
		$client->errors = array( new WP_Error( 'vfd_http_403', 'DataHub API 403', array( 'status' => 403 ) ) );
		run_sync();
		assert_same( 1, count( $GLOBALS['wpt']['mail'] ), 'one email for a failure streak' );
		assert_contains( 'epäonnistui', $GLOBALS['wpt']['mail'][0]['subject'] );

		run_sync();
		assert_same( 2, count( $GLOBALS['wpt']['mail'] ) );
		assert_contains( 'toimii taas', $GLOBALS['wpt']['mail'][1]['subject'] );
		assert_same( false, Vfd_Sync::is_failing() );
	}
);

test(
	'sync: a run that never succeeded for two days is stale',
	function () {
		sync_setup( sakyla_products(), array(), false );
		update_option( 'vfd_configured_at', time() - 3 * DAY_IN_SECONDS );
		assert_true( Vfd_Sync::is_stale() );
		run_sync();
		assert_same( false, Vfd_Sync::is_stale() );
		$last                = Vfd_Sync::last_sync();
		$last['finished_at'] = time() - 2 * DAY_IN_SECONDS - 60;
		update_option( Vfd_Sync::LAST_SYNC_OPTION, $last );
		assert_true( Vfd_Sync::is_stale() );
	}
);

test(
	'sync: the run finishes with an action hook',
	function () {
		sync_setup( sakyla_products(), array(), false );
		run_sync();
		assert_true( in_array( 'vfd_sync_finished', $GLOBALS['wpt']['actions'], true ) );
	}
);

/* ---------------------------------------------------------------- valinta (#6) */

test(
	'valinta: a product on the tuo aina -lista is imported from another municipality',
	function () {
		sync_setup( array_merge( sakyla_products(), array( harjureitti() ) ), array( 'always_ids' => array( HARJU ) ), false );
		run_sync();
		assert_same( 'Harjureitti', kohde( HARJU )->post_title );
		assert_same( 6, count( kohteet() ) );
	}
);

test(
	'valinta: without the tuo aina -lista a product of another municipality is not imported',
	function () {
		sync_setup( array_merge( sakyla_products(), array( harjureitti() ) ), array(), false );
		run_sync();
		assert_same( null, kohde( HARJU ) );
	}
);

test(
	'valinta: a product on the älä tuo -lista is never imported, and an imported one becomes poistunut',
	function () {
		sync_setup( sakyla_products(), array( 'never_ids' => array( METSO ) ), false );
		run_sync();
		assert_same( null, kohde( METSO ) );
		assert_same( 4, count( kohteet() ) );

		sync_setup( sakyla_products(), array(), false );
		run_sync();
		Vfd_Settings::update( array( 'never_ids' => array( METSO ) ) );
		run_sync();
		assert_same( 'draft', kohde( METSO )->post_status );
		assert_true( Vfd_Store::is_departed( kohde( METSO )->ID ) );
	}
);

test(
	'valinta: events are not imported',
	function () {
		sync_setup( array_merge( sakyla_products(), array( an_event() ) ), array(), false );
		run_sync();
		assert_same( 5, count( kohteet() ) );
		assert_same( false, in_array( 'Kirkkokonsertti', titles( kohteet() ), true ) );
	}
);

test(
	'valinta: the DataHub query excludes events and selects the municipality or the tuo aina -lista',
	function () {
		$client = new class(null, 'key') extends Vfd_Client {
			public array $sent = array();
			public function query( string $query, array $variables = array() ): array|WP_Error {
				$this->sent = $variables;
				return array( 'product' => array() );
			}
		};
		$client->selected_products( '783', array( HARJU ), '2026-11-01T00:00:00Z' );
		$where = $client->sent['where']['_and'];
		assert_same( array( 'type' => array( '_neq' => 'event' ) ), $where[0] );
		assert_same( '783', $where[1]['_and'][0]['_or'][0]['postalAddresses']['postalArea']['cityCode']['_eq'] );
		assert_same( array( HARJU ), $where[1]['_and'][0]['_or'][1]['id']['_in'] );
		assert_same( '2026-11-01T00:00:00Z', $where[1]['_and'][1]['_or'][1]['productInformations']['updatedAt']['_gt'], 'text changes do not always bump the product updatedAt' );
	}
);

test(
	'sync: a worker never releases a lock another worker took over',
	function () {
		$client = sync_setup( sakyla_products(), array(), false );
		Vfd_Sync::start( Vfd_Sync_Mode::Full, false );
		// While this worker runs, its lock looks stale to another one, which takes it over.
		$client->during = static function () {
			$GLOBALS['wpt']['options'][ Vfd_Sync::LOCK_OPTION ] = time() . ':other-worker';
		};
		Vfd_Sync::run_to_completion();
		assert_same( time() . ':other-worker', get_option( Vfd_Sync::LOCK_OPTION ), 'the other worker keeps its lock' );
	}
);

test(
	'sync: only one of two workers gets the lock',
	function () {
		sync_setup( sakyla_products(), array(), false );
		Vfd_Sync::start( Vfd_Sync_Mode::Full, false );
		$GLOBALS['wpt']['options'][ Vfd_Sync::LOCK_OPTION ] = time() . ':first-worker'; // INSERT IGNORE of the first worker won
		Vfd_Sync::run_to_completion();
		assert_same( 'running', Vfd_Sync::state()['status'], 'the second worker did nothing' );
		assert_same( 0, count( kohteet() ) );
		assert_same( time() . ':first-worker', get_option( Vfd_Sync::LOCK_OPTION ) );
	}
);

test(
	'sync: "Peru synkronointi" during a tick stops the run',
	function () {
		$products = array();
		for ( $i = 0; $i < 120; $i++ ) {
			$p                  = fixture( CHURCH );
			$p['id']            = sprintf( '00000000-0000-0000-0000-%012d', $i );
			$p['productImages'] = array();
			$products[]         = $p;
		}
		$client = sync_setup( $products, array(), false );
		Vfd_Sync::start( Vfd_Sync_Mode::Full );
		$client->during = static function ( Fake_Client $c ) {
			if ( count( $c->calls ) === 1 ) {
				Vfd_Sync::cancel(); // an admin presses the button while the tick fetches
			}
		};
		Vfd_Sync::tick();
		Vfd_Sync::tick();
		assert_same( 'cancelled', Vfd_Sync::state()['status'] );
		assert_same( 1, count( $client->calls ), 'no more pages after the cancel' );
		assert_same( false, wp_next_scheduled( Vfd_Sync::CRON_TICK ) );
	}
);

test(
	'sync: deactivation removes the per kohde translation events too',
	function () {
		sync_setup( array() );
		Vfd_Sync::activate();
		wp_schedule_single_event( time() + 30, Vfd_Translations::CRON_MANUAL, array( 123 ) );
		Vfd_Sync::deactivate();
		assert_same( false, wp_next_scheduled( Vfd_Translations::CRON_MANUAL, array( 123 ) ) );
		assert_same( false, wp_next_scheduled( Vfd_Sync::CRON_FULL ) );
	}
);
