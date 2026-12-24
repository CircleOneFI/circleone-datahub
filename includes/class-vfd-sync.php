<?php

/**
 * Synkronointi of DataHub products into kohteet.
 *
 *   full         täysi synkronointi: every selected product, then poistuneet
 *                kohteet are found by run id (weekly and from the button)
 *   incremental  muutossynkronointi: products changed since the start of the
 *                last successful run minus one hour (twice a day)
 *
 * The run is a resumable state machine so it survives PHP time limits: each
 * tick does a bounded number of requests and reschedules itself. Steps are
 * in Vfd_Sync_Step. Five errors or one 401/403 abort the run, and an aborted
 * run never marks or hides anything.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Sync {

	public const STATE_OPTION     = 'vfd_sync_state';
	public const LAST_SYNC_OPTION = 'vfd_last_sync';
	public const FAILING_OPTION   = 'vfd_sync_failing';
	public const CRON_INCREMENTAL = 'vfd_sync_incremental';
	public const CRON_FULL        = 'vfd_sync_full';
	public const CRON_TICK        = 'vfd_sync_tick';

	/** Option that marks a worker inside work(). Prevents two workers from sharing one run. */
	public const LOCK_OPTION  = 'vfd_sync_lock';
	public const LOCK_TIMEOUT = 10 * MINUTE_IN_SECONDS;

	public const REQUESTS_PER_TICK = 20;
	public const TICK_DELAY        = 5;
	public const MAX_ERRORS        = 5;

	/** A full run holds its cleanup once when at least this many DataHub-kohteet, and over half of them, would leave at once. */
	public const HOLD_MIN = 10;

	/** Slack subtracted from the last successful run start for muutossynkronointi. */
	public const SINCE_SLACK = HOUR_IN_SECONDS;

	/** A warning is shown when no run has succeeded for this long. */
	public const STALE_AFTER = 2 * DAY_IN_SECONDS;

	/** Seconds to wait before retrying a failed API call. Tests set this to 0. */
	public static int $retry_delay = 2;

	/** Returns a Vfd_Client. Tests inject a fake. */
	public static ?Closure $client_factory = null;

	/** Returns a Vfd_Translator for a budget. Tests inject a fake. */
	public static ?Closure $translator_factory = null;

	/** Image downloads done by the current worker, counted against the tick's request budget. */
	private static int $downloads = 0;

	public static function make_client(): Vfd_Client {
		return self::$client_factory ? ( self::$client_factory )() : new Vfd_Client();
	}

	public static function make_translator( ?int $budget ): Vfd_Translator {
		return self::$translator_factory ? ( self::$translator_factory )( $budget ) : new Vfd_Translator( $budget );
	}

	public static function register_hooks(): void {
		add_action( self::CRON_INCREMENTAL, array( self::class, 'start_incremental_from_cron' ) );
		add_action( self::CRON_FULL, array( self::class, 'start_full_from_cron' ) );
		add_action( self::CRON_TICK, array( self::class, 'tick' ) );
		if ( ! wp_next_scheduled( self::CRON_FULL ) || ! wp_next_scheduled( self::CRON_INCREMENTAL ) ) {
			self::activate();
		}
	}

	public static function activate(): void {
		if ( ! wp_next_scheduled( self::CRON_INCREMENTAL ) ) {
			wp_schedule_event( time() + 300, 'twicedaily', self::CRON_INCREMENTAL );
		}
		if ( ! wp_next_scheduled( self::CRON_FULL ) ) {
			wp_schedule_event( time() + 3 * HOUR_IN_SECONDS, 'weekly', self::CRON_FULL );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_INCREMENTAL );
		wp_clear_scheduled_hook( self::CRON_FULL );
		wp_clear_scheduled_hook( self::CRON_TICK );
		wp_unschedule_hook( Vfd_Translations::CRON_MANUAL ); // these events carry a post id, which wp_clear_scheduled_hook() without args would miss
	}

	/* ---------------------------------------------------------------- state */

	public static function state(): array {
		$state = get_option( self::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	private static function save_state( array $state ): void {
		update_option( self::STATE_OPTION, $state, false );
	}

	public static function is_running(): bool {
		return ( self::state()['status'] ?? '' ) === 'running';
	}

	public static function last_sync(): array {
		$last = get_option( self::LAST_SYNC_OPTION, array() );
		return is_array( $last ) ? $last : array();
	}

	public static function is_failing(): bool {
		return (bool) get_option( self::FAILING_OPTION, false );
	}

	/** No successful run for STALE_AFTER although the plugin is configured. */
	public static function is_stale(): bool {
		if ( ! Vfd_Settings::is_configured() || ! Vfd_Settings::get( 'sync_enabled' ) ) {
			return false;
		}
		$finished = (int) ( self::last_sync()['finished_at'] ?? 0 );
		if ( $finished === 0 ) {
			$since = (int) get_option( 'vfd_configured_at', 0 );
			return $since > 0 && time() - $since > self::STALE_AFTER;
		}
		return time() - $finished > self::STALE_AFTER;
	}

	public static function cancel(): void {
		$state           = self::state();
		$state['status'] = 'cancelled';
		self::log( $state, 'Sync cancelled by user.' );
		self::save_state( $state );
		wp_clear_scheduled_hook( self::CRON_TICK );
	}

	private static function log( array &$state, string $message ): void {
		$message        = Vfd_Logger::clean( $message ); // `wp vfd status` prints the short log in a terminal
		$state['log'][] = wp_date( 'Y-m-d H:i:s' ) . ' ' . $message;
		if ( count( $state['log'] ) > 200 ) {
			$state['log'] = array_slice( $state['log'], -200 );
		}
		Vfd_Logger::log(
			$message,
			array(
				'run'  => $state['run'] ?? '-',
				'mode' => $state['mode'] ?? '-',
			)
		);
	}

	/* ---------------------------------------------------------------- entry */

	public static function start_incremental_from_cron(): void {
		if ( Vfd_Settings::get( 'sync_enabled' ) ) {
			self::start( Vfd_Sync_Mode::Incremental );
		}
	}

	public static function start_full_from_cron(): void {
		if ( Vfd_Settings::get( 'sync_enabled' ) ) {
			self::start( Vfd_Sync_Mode::Full );
		}
	}

	/**
	 * Begin a run. Muutossynkronointi falls back to täysi synkronointi when no
	 * full run has succeeded yet. Returns false when a run is in progress.
	 *
	 * @param bool $schedule Schedule a cron tick to do the work. Callers that run
	 *                       the sync themselves (CLI) pass false so cron does not
	 *                       become a second worker on the same run.
	 */
	public static function start( Vfd_Sync_Mode $mode = Vfd_Sync_Mode::Full, bool $schedule = true ): bool {
		if ( self::is_running() && ( time() - (int) ( self::state()['updated_at'] ?? 0 ) ) < 2 * HOUR_IN_SECONDS ) {
			return false;
		}
		if ( ! Vfd_Settings::is_configured() ) {
			$state           = self::state();
			$state['status'] = 'error';
			self::log( $state, 'Sync not started: API key or municipality code is missing.' );
			self::save_state( $state );
			return false;
		}

		$last = self::last_sync();
		if ( $mode === Vfd_Sync_Mode::Incremental && empty( $last['full_started_at'] ) ) {
			$mode = Vfd_Sync_Mode::Full;
		}
		$since = '';
		if ( $mode === Vfd_Sync_Mode::Incremental ) {
			$since = gmdate( 'Y-m-d\TH:i:s\Z', (int) $last['started_at'] - self::SINCE_SLACK );
		}

		$state = array(
			'status'          => 'running',
			'mode'            => $mode->value,
			'since'           => $since,
			'run'             => wp_date( 'YmdHis' ) . '-' . wp_generate_password( 6, false ),
			'step'            => Vfd_Sync_Step::Products->value,
			'started_at'      => time(),
			'updated_at'      => time(),
			'finished_at'     => 0,
			'after'           => '',      // last DataHub id of the previous products page
			'seen'            => array(), // DataHub id => true
			'queue'           => array(), // DataHub ids written this run, for the images step
			'index'           => 0,
			'translate_queue' => null,    // built when the translate step starts
			'requests'        => 0,
			'mt_requests'     => 0,
			'mt_chars'        => 0,
			'mt_errors'       => 0,
			'counts'          => array(
				'products'     => 0,
				'skipped'      => 0,
				'images'       => 0,
				'image_errors' => 0,
				'translated'   => 0,
				'departed'     => 0,
			),
			'errors'          => 0,
			'log'             => array(),
		);
		self::log( $state, sprintf( '%s started (run %s, municipality %s, %d on tuo aina -lista%s).', ucfirst( $mode->value ) . ' sync', $state['run'], Vfd_Settings::city_code() ?: '-', count( Vfd_Settings::always_ids() ), $since ? ', since ' . $since : '' ) );
		self::save_state( $state );
		if ( $schedule ) {
			self::schedule_tick();
		}
		return true;
	}

	private static function schedule_tick(): void {
		if ( ! wp_next_scheduled( self::CRON_TICK ) ) {
			wp_schedule_single_event( time() + self::TICK_DELAY, self::CRON_TICK );
		}
	}

	public static function tick(): void {
		if ( ! self::is_running() ) {
			return;
		}
		self::work( self::REQUESTS_PER_TICK ); // false when another worker holds the lock: retry later
		if ( self::is_running() ) {
			self::schedule_tick();
		}
	}

	/** Run synchronously until done or until the time budget is spent. */
	public static function run_to_completion( int $time_budget = 0, ?callable $progress = null ): array {
		$deadline = $time_budget > 0 ? time() + $time_budget : PHP_INT_MAX;
		while ( self::is_running() && time() < $deadline ) {
			if ( ! self::work( 50 ) ) {
				break; // another worker owns the run; let cron continue it
			}
			if ( $progress ) {
				$progress( self::state() );
			}
		}
		if ( self::is_running() ) {
			self::schedule_tick();
		}
		return self::state();
	}

	/* ---------------------------------------------------------------- work */

	/** Token of the lock this process holds, so it never releases another worker's lock. */
	private static string $lock_token = '';

	/** Clock of the lock, a seam for tests: null = time(). */
	public static ?Closure $clock = null;

	private static function now(): int {
		return self::$clock ? (int) ( self::$clock )() : time();
	}

	/**
	 * Do a bounded amount of work under the run lock.
	 *
	 * @return bool False when another worker holds the lock and nothing was done.
	 */
	private static function work( int $max_requests ): bool {
		if ( ! self::acquire_lock() ) {
			return false;
		}
		try {
			self::work_locked( $max_requests );
		} finally {
			self::release_lock();
		}
		return true;
	}

	/**
	 * The lock is a row in the options table written with plain SQL:
	 * add_option() is INSERT ... ON DUPLICATE KEY UPDATE, so two workers could
	 * both "add" it. INSERT IGNORE succeeds for one worker only. The value is
	 * "<time>:<token>"; a lock older than LOCK_TIMEOUT belongs to a worker that
	 * died and is taken over with a compare-and-swap UPDATE, so of two workers
	 * taking over the same stale lock only one wins.
	 */
	private static function acquire_lock(): bool {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the lock needs atomic SQL, the option cache would hide other processes
		$token = self::now() . ':' . wp_generate_password( 12, false );
		$won   = 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::LOCK_OPTION, $token ) );
		if ( ! $won ) {
			$held = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
			if ( $held === '' || self::now() - (int) strtok( $held, ':' ) < self::LOCK_TIMEOUT ) {
				return false; // held, or released just now: try again on the next tick
			}
			$won = 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $token, self::LOCK_OPTION, $held ) );
			if ( ! $won ) {
				return false;
			}
		}
		// phpcs:enable
		self::$lock_token = $token;
		self::forget_cached( self::LOCK_OPTION );
		return true;
	}

	/** Delete the lock only if it is still ours: a stale lock may have been taken over. */
	private static function release_lock(): void {
		global $wpdb;
		if ( self::$lock_token === '' ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK_OPTION, self::$lock_token ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic release of our own lock
		self::$lock_token = '';
		self::forget_cached( self::LOCK_OPTION );
	}

	/**
	 * Move the time of our lock to now, so a long tick never looks stale to
	 * another worker. A compare-and-swap like the takeover: false when the
	 * lock is no longer ours.
	 */
	private static function refresh_lock(): bool {
		global $wpdb;
		if ( self::$lock_token === '' ) {
			return false;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic check and refresh of our own lock
		$token = self::now() . ':' . substr( self::$lock_token, strpos( self::$lock_token, ':' ) + 1 );
		if ( $token === self::$lock_token ) {
			// Same second: an UPDATE to the same value affects no row in MySQL, so read it.
			return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) ) === $token;
		}
		$moved = 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $token, self::LOCK_OPTION, self::$lock_token ) );
		// phpcs:enable
		self::forget_cached( self::LOCK_OPTION );
		if ( $moved ) {
			self::$lock_token = $token;
		}
		return $moved;
	}

	/**
	 * After each step: keep the lock and store the progress, so a tick that
	 * dies keeps what it did and spent. False when this worker must stop
	 * without saving: it lost the lock, or the stored run is another one (an
	 * admin cancelled and started again), or the run was cancelled.
	 */
	private static function checkpoint( array $state, bool &$owned ): bool {
		if ( ! self::refresh_lock() || ! self::is_current( $state ) ) {
			$owned = false;
			return false;
		}
		if ( self::stored_status() === 'cancelled' ) {
			return false;
		}
		self::save_state( $state );
		return true;
	}

	/** The stored state is still this run. */
	private static function is_current( array $state ): bool {
		self::forget_cached( self::STATE_OPTION );
		return (string) ( self::state()['run'] ?? '' ) === (string) ( $state['run'] ?? '' );
	}

	/** Drop an option from the object cache so the next get_option() reads the database. */
	private static function forget_cached( string $option ): void {
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/** Status as stored now, for example "cancelled" by an admin while this worker runs. */
	private static function stored_status(): string {
		self::forget_cached( self::STATE_OPTION );
		return (string) ( self::state()['status'] ?? '' );
	}

	private static function work_locked( int $max_requests ): void {
		$state = self::state();
		if ( ( $state['status'] ?? '' ) !== 'running' ) {
			return;
		}
		$client          = self::make_client();
		$translator      = null;
		$mode            = self::mode( $state );
		$owned           = true; // false once the lock or the run belongs to someone else
		self::$downloads = 0;

		try {
			while ( ( $state['status'] ?? '' ) === 'running' ) {
				if ( self::stored_status() === 'cancelled' ) {
					break;
				}
				$used = $client->request_count() + self::$downloads + ( $translator ? $translator->requests() : 0 );
				if ( $used >= $max_requests ) {
					break;
				}
				$step = Vfd_Sync_Step::from( (string) $state['step'] );
				if ( $step === Vfd_Sync_Step::Translate && ! $translator ) {
					// The character budget is per run: each tick gets what is left.
					$remaining = self::remaining_budget( $state );
					if ( $remaining === 0 ) {
						self::log( $state, 'Translate: character budget exhausted for this run.' );
						self::advance( $state, $step->next( $mode ) );
						continue;
					}
					$translator = self::make_translator( $remaining ?? 0 );
				}
				$done = match ( $step ) {
					Vfd_Sync_Step::Products  => self::step_products( $state, $client ),
					Vfd_Sync_Step::Images    => self::step_images( $state ),
					Vfd_Sync_Step::Translate => self::step_translate( $state, $translator ),
					Vfd_Sync_Step::Cleanup   => self::step_cleanup( $state ),
					Vfd_Sync_Step::Done      => true,
				};
				if ( $translator ) {
					$state['mt_chars'] += $translator->take_chars();
				}
				if ( $done ) {
					self::advance( $state, $step->next( $mode ) );
				}
				if ( ( $state['status'] ?? '' ) === 'running' && ! self::checkpoint( $state, $owned ) ) {
					break;
				}
			}
		} catch ( Throwable $e ) {
			++$state['errors'];
			self::log( $state, 'Fatal: ' . $e->getMessage() . ' in ' . basename( $e->getFile() ) . ':' . $e->getLine() );
			self::abort( $state );
		}

		if ( ! $owned || ! self::is_current( $state ) ) {
			Vfd_Logger::log( 'Tick stopped without saving: another worker or a new run owns the sync now.', array( 'run' => $state['run'] ?? '-' ) );
			return;
		}
		$state['requests']    += $client->request_count();
		$state['mt_chars']    += $translator ? $translator->take_chars() : 0;
		$state['mt_requests'] += $translator ? $translator->take_requests() : 0;
		$state['updated_at']   = time();
		if ( ( $state['status'] ?? '' ) === 'running' && self::stored_status() === 'cancelled' ) {
			// "Peru synkronointi" was pressed during this tick: keep the work done, not the status.
			$state['status'] = 'cancelled';
			self::log( $state, 'Sync cancelled by user; the tick in progress stopped.' );
			wp_clear_scheduled_hook( self::CRON_TICK );
		}
		self::save_state( $state );
	}

	/** Characters this run may still send: null = unlimited, 0 = nothing left. */
	private static function remaining_budget( array $state ): ?int {
		$budget = (int) Vfd_Settings::get( 'char_budget' );
		if ( $budget <= 0 ) {
			return null;
		}
		return max( 0, $budget - (int) ( $state['mt_chars'] ?? 0 ) );
	}

	private static function mode( array $state ): Vfd_Sync_Mode {
		return Vfd_Sync_Mode::from( (string) ( $state['mode'] ?? Vfd_Sync_Mode::Full->value ) );
	}

	private static function advance( array &$state, Vfd_Sync_Step $next ): void {
		$state['step']  = $next->value;
		$state['index'] = 0;
		if ( $next === Vfd_Sync_Step::Done ) {
			self::finish( $state );
		}
	}

	private static function finish( array &$state ): void {
		$state['status']      = 'finished';
		$state['finished_at'] = time();
		$c                    = $state['counts'];
		self::log(
			$state,
			sprintf(
				'%s sync finished: %d products, %d skipped (älä tuo), %d images downloaded (%d failed), %d versions machine translated (%d chars), %d poistunut, %d errors.',
				ucfirst( $state['mode'] ),
				$c['products'],
				$c['skipped'],
				$c['images'],
				$c['image_errors'],
				$c['translated'],
				$state['mt_chars'],
				$c['departed'],
				$state['errors']
			)
		);
		$state['seen']            = array();
		$state['queue']           = array();
		$state['translate_queue'] = null;

		$last                = self::last_sync();
		$last['run']         = $state['run'];
		$last['mode']        = $state['mode'];
		$last['started_at']  = $state['started_at'];
		$last['finished_at'] = $state['finished_at'];
		$last['counts']      = $c;
		if ( self::mode( $state ) === Vfd_Sync_Mode::Full ) {
			$last['full_started_at'] = $state['started_at'];
			$last['held_departures'] = (int) ( $state['held_departures'] ?? 0 );
		}
		update_option( self::LAST_SYNC_OPTION, $last, false );

		if ( self::is_failing() ) {
			delete_option( self::FAILING_OPTION );
			self::notify( 'recovered', $state );
		}
		do_action( 'vfd_sync_finished', $state );
	}

	private static function abort( array &$state ): void {
		$state['status'] = 'error';
		self::log( $state, 'Sync aborted. Nothing was hidden or marked poistunut.' );
		wp_clear_scheduled_hook( self::CRON_TICK );
		$was_failing = self::is_failing();
		update_option( self::FAILING_OPTION, time(), false );
		if ( ! $was_failing ) {
			self::notify( 'failed', $state );
		}
	}

	/**
	 * Record an API error. A few errors are retried, then the run is aborted
	 * so a partial sync never marks anything poistunut.
	 *
	 * @return bool True when the run was aborted.
	 */
	private static function fail( array &$state, string $what, WP_Error $error ): bool {
		++$state['errors'];
		self::log( $state, sprintf( 'Error (%s): %s', $what, $error->get_error_message() ) );
		$data   = (array) $error->get_error_data();
		$status = (int) ( $data['status'] ?? 0 );
		if ( $state['errors'] >= self::MAX_ERRORS || in_array( $status, array( 401, 403 ), true ) ) {
			self::abort( $state );
			return true;
		}
		if ( self::$retry_delay > 0 ) {
			sleep( self::$retry_delay );
		}
		return false;
	}

	/* ---------------------------------------------------------------- notifications */

	private static function notify( string $kind, array $state ): void {
		$to = Vfd_Settings::notify_email();
		if ( ! is_email( $to ) ) {
			return;
		}
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$url  = admin_url( 'edit.php?post_type=' . Vfd_Store::POST_TYPE . '&page=vfd-sync' );
		$last = self::last_sync();
		$log  = implode( "\n", array_slice( (array) ( $state['log'] ?? array() ), -15 ) );
		if ( $kind === 'failed' ) {
			$subject = sprintf( '[%s] DataHub-synkronointi epäonnistui', $site );
			$body    = sprintf(
				"DataHub-synkronointi epäonnistui sivustolla %s.\n\nViimeisin onnistunut synkronointi: %s\n\nSivusto näyttää edelleen viimeksi onnistuneesti haetut kohteet. Mitään ei piilotettu eikä merkitty poistuneeksi.\n\nLoki:\n%s\n\nSynkronoinnin tila: %s\n",
				$site,
				! empty( $last['finished_at'] ) ? wp_date( 'j.n.Y H:i', (int) $last['finished_at'] ) : 'ei koskaan',
				$log,
				$url
			);
		} else {
			$subject = sprintf( '[%s] DataHub-synkronointi toimii taas', $site );
			$body    = sprintf( "DataHub-synkronointi onnistui jälleen sivustolla %s.\n\nLoki:\n%s\n\nSynkronoinnin tila: %s\n", $site, $log, $url );
		}
		$sent = wp_mail( $to, $subject, $body );
		Vfd_Logger::log(
			'Notification ' . $kind . ' ' . ( $sent ? 'sent' : 'FAILED' ),
			array(
				'to'  => $to,
				'run' => $state['run'] ?? '-',
			)
		);
	}

	/* ---------------------------------------------------------------- steps */

	private static function step_products( array &$state, Vfd_Client $client ): bool {
		$after = (string) ( $state['after'] ?? '' );
		if ( $after === '' ) {
			Vfd_Categories::ensure(); // under the lock: two runs never create them twice
		}
		$page = $client->selected_products( Vfd_Settings::city_code(), Vfd_Settings::always_ids(), (string) $state['since'], $after, Vfd_Client::PAGE_SIZE );
		if ( is_wp_error( $page ) ) {
			self::fail( $state, 'products after ' . ( $after ?: '-' ), $page );
			return false;
		}
		$never = array_flip( Vfd_Settings::never_ids() );
		foreach ( $page as $product ) {
			$id = strtolower( (string) ( $product['id'] ?? '' ) );
			if ( $id === '' || ( $product['type'] ?? '' ) === 'event' || isset( $state['seen'][ $id ] ) ) {
				continue;
			}
			if ( isset( $never[ $id ] ) ) {
				// Älä tuo -lista: an already imported kohde is treated like a poistunut kohde.
				foreach ( Vfd_Store::group( $id ) as $post_id ) {
					Vfd_Store::mark_departed( $post_id );
				}
				++$state['counts']['skipped'];
				continue;
			}
			$result = Vfd_Store::upsert( $product, (string) $state['run'] );
			if ( $result['posts'] ) {
				Vfd_Categories::assign( $result['posts'], $product );
				$state['seen'][ $id ] = true;
				$state['queue'][]     = $id;
				++$state['counts']['products'];
			}
		}
		if ( count( $page ) < Vfd_Client::PAGE_SIZE ) {
			self::log( $state, sprintf( 'Products: %d %s, %d on älä tuo -lista.', $state['counts']['products'], self::mode( $state ) === Vfd_Sync_Mode::Incremental ? 'changed' : 'found', $state['counts']['skipped'] ) );
			return true;
		}
		$state['after'] = (string) ( end( $page )['id'] ?? '' );
		return false;
	}

	/** Raw DataHub product stored on a kohde's primary version. */
	private static function stored_product( array $group ): ?array {
		$primary = Vfd_Store::primary( $group );
		$raw     = $primary ? json_decode( (string) get_post_meta( $primary, Vfd_Fields::RAW_META, true ), true ) : null;
		return is_array( $raw ) ? $raw : null;
	}

	private static function step_images( array &$state ): bool {
		$id = $state['queue'][ $state['index'] ] ?? null;
		if ( $id === null ) {
			self::log( $state, sprintf( 'Images: %d downloaded, %d failed.', $state['counts']['images'], $state['counts']['image_errors'] ) );
			return true;
		}
		++$state['index'];
		$group   = Vfd_Store::group( (string) $id );
		$product = self::stored_product( $group );
		if ( ! $product ) {
			return false;
		}
		$result                           = Vfd_Images::sync( $group, $product );
		self::$downloads                 += $result['downloads'];
		$state['counts']['images']       += $result['downloads'] - $result['failed'];
		$state['counts']['image_errors'] += $result['failed'];
		return false;
	}

	private static function step_translate( array &$state, ?Vfd_Translator $translator ): bool {
		if ( ! $translator || ! $translator::is_available() ) {
			if ( Vfd_Lang::is_multilingual() && Vfd_Settings::get( 'translation_enabled' ) ) {
				self::log( $state, 'Translate: skipped, Polylang Pro machine translation is not enabled.' );
			}
			return true;
		}
		if ( ! is_array( $state['translate_queue'] ) ) {
			$queue = array();
			foreach ( Vfd_Store::datahub_primaries() as $post_id ) {
				$queue[] = array( 'datahub', strtolower( (string) get_post_meta( $post_id, Vfd_Fields::DATAHUB_ID, true ) ) );
			}
			foreach ( Vfd_Translations::manual_queue() as $post_id ) {
				$queue[] = array( 'manual', $post_id );
			}
			$state['translate_queue'] = $queue;
			$state['index']           = 0;
		}
		$item = $state['translate_queue'][ $state['index'] ] ?? null;
		if ( $item === null ) {
			self::log( $state, sprintf( 'Translate: %d versions translated, %d characters.', $state['counts']['translated'], $state['mt_chars'] + $translator->chars_used() ) );
			return true;
		}
		++$state['index'];
		[$kind, $id] = $item;

		if ( $kind === 'datahub' ) {
			$group   = Vfd_Store::group( (string) $id );
			$primary = Vfd_Store::primary( $group );
			$product = self::stored_product( $group );
			if ( ! $product || ! $primary || Vfd_Store::is_departed( $primary ) || Vfd_Store::is_hidden( $primary ) ) {
				return false;
			}
			$result = Vfd_Translations::translate_datahub( $product, $group, self::missing_languages( $product, $group ), $translator, (string) $state['run'] );
			if ( ! is_wp_error( $result ) ) {
				$extra  = Vfd_Translations::translate_extra_info( $result['posts'], $translator );
				$result = is_wp_error( $extra ) ? $extra : array( 'translated' => $result['translated'] + $extra['translated'] );
			}
		} else {
			$result = Vfd_Translations::translate_manual( (int) $id, $translator );
		}

		if ( is_wp_error( $result ) ) {
			self::log( $state, sprintf( 'Translate (%s %s): %s', $kind, $id, $result->get_error_message() ) );
			if ( in_array( $result->get_error_code(), array( 'vfd_mt_budget', 'vfd_mt_unavailable', 'pll_deepl_quota_exceeded', 'pll_deepl_authentication_failure' ), true ) ) {
				self::log( $state, 'Translate: stopped for this run.' );
				return true;
			}
			if ( ++$state['mt_errors'] >= self::MAX_ERRORS ) {
				self::log( $state, 'Translate: too many errors, stopped for this run.' );
				return true;
			}
			return false;
		}
		$state['counts']['translated'] += $result['translated'];
		return false;
	}

	/** Site languages a DataHub product has no text in and no trashed version of. @return string[] */
	public static function missing_languages( array $product, array $group ): array {
		if ( ! Vfd_Lang::is_multilingual() ) {
			return array();
		}
		$texts = Vfd_Fields::text_languages( $product );
		$out   = array();
		foreach ( Vfd_Lang::site_languages() as $lang ) {
			if ( ! in_array( $lang, $texts, true ) && ! ( isset( $group[ $lang ] ) && get_post_status( $group[ $lang ] ) === 'trash' ) ) {
				$out[] = $lang;
			}
		}
		return $out;
	}

	private static function step_cleanup( array &$state ): bool {
		if ( ! $state['seen'] && Vfd_Store::all_datahub_posts() ) {
			// DataHub answered but returned nothing: more likely a fault than every kohde leaving at once.
			self::log( $state, 'Cleanup: DataHub returned no products, nothing marked poistunut.' );
			return true;
		}
		// Most kohteet leaving at once is more likely a fault in DataHub's answer: hold once, and
		// let the next full run mark them if DataHub still lacks them.
		['leaving' => $leaving, 'active' => $active] = Vfd_Store::departing( (string) $state['run'] );
		if ( $leaving >= self::HOLD_MIN && 2 * $leaving > $active && empty( self::last_sync()['held_departures'] ) ) {
			$state['held_departures'] = $leaving;
			self::log( $state, sprintf( 'Cleanup held: %d of %d DataHub-kohteet would become poistunut. The next full run marks them if DataHub still lacks them.', $leaving, $active ) );
			return true;
		}
		$state['counts']['departed'] = Vfd_Store::mark_departed_except( (string) $state['run'] );
		self::log( $state, sprintf( 'Cleanup: %d kohde versions marked poistunut.', $state['counts']['departed'] ) );
		return true;
	}
}
