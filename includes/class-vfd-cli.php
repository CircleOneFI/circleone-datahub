<?php

/**
 * WP-CLI commands for the DataHub sync.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Cli {

	/**
	 * A table as the terminal gets it: companies and editors type the names
	 * in it, and a terminal acts on control characters.
	 */
	private static function table( array $rows, array $fields ): void {
		$rows = array_map( static fn( array $row ): array => array_map( static fn( $value ) => is_string( $value ) ? Vfd_Logger::clean( $value ) : $value, $row ), $rows );
		WP_CLI\Utils\format_items( 'table', $rows, $fields );
	}

	/** A warning about a kohde, cleaned like table(). */
	private static function warn( int $post_id, WP_Error $error ): void {
		WP_CLI::warning( Vfd_Logger::clean( get_the_title( $post_id ) . ': ' . $error->get_error_message() ) );
	}

	/**
	 * Run a sync now, synchronously.
	 *
	 * ## OPTIONS
	 *
	 * [--incremental]
	 * : Muutossynkronointi instead of täysi synkronointi.
	 *
	 * [--async]
	 * : Only start the run and let WP-Cron do the work.
	 *
	 * ## EXAMPLES
	 *
	 *     wp vfd sync
	 *     wp vfd sync --incremental
	 */
	public function sync( array $args, array $assoc ): void {
		$mode  = ! empty( $assoc['incremental'] ) ? Vfd_Sync_Mode::Incremental : Vfd_Sync_Mode::Full;
		$async = ! empty( $assoc['async'] );
		if ( ! Vfd_Sync::start( $mode, $async ) ) {
			$state = Vfd_Sync::state();
			WP_CLI::error( ( $state['status'] ?? '' ) === 'running' ? 'A sync is already running.' : 'Sync not started: ' . (string) end( $state['log'] ) );
		}
		if ( $async ) {
			WP_CLI::success( 'Sync started; WP-Cron continues it.' );
			return;
		}
		$last  = '';
		$state = Vfd_Sync::run_to_completion(
			0,
			static function ( array $state ) use ( &$last ): void {
				$line = (string) end( $state['log'] );
				if ( $line !== $last ) {
					WP_CLI::log( $line );
					$last = $line;
				}
			}
		);
		foreach ( array_slice( (array) $state['log'], -1 ) as $line ) {
			if ( $line !== $last ) {
				WP_CLI::log( $line );
			}
		}
		if ( ( $state['status'] ?? '' ) !== 'finished' ) {
			WP_CLI::error( 'Sync ended with status ' . ( $state['status'] ?? '?' ) . '.' );
		}
		WP_CLI::success( sprintf( '%s sync finished in %d s.', ucfirst( (string) $state['mode'] ), (int) $state['finished_at'] - (int) $state['started_at'] ) );
	}

	/**
	 * Show the state of the current or last sync.
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * ---
	 */
	public function status( array $args, array $assoc ): void {
		$state            = Vfd_Sync::state();
		$last             = Vfd_Sync::last_sync();
		$next_incremental = wp_next_scheduled( Vfd_Sync::CRON_INCREMENTAL );
		$next_full        = wp_next_scheduled( Vfd_Sync::CRON_FULL );
		$row              = array(
			'status'           => $state['status'] ?? '-',
			'mode'             => $state['mode'] ?? '-',
			'step'             => $state['step'] ?? '-',
			'started'          => ! empty( $state['started_at'] ) ? wp_date( 'Y-m-d H:i:s', (int) $state['started_at'] ) : '-',
			'products'         => $state['counts']['products'] ?? 0,
			'departed'         => $state['counts']['departed'] ?? 0,
			'images'           => $state['counts']['images'] ?? 0,
			'translated'       => $state['counts']['translated'] ?? 0,
			'mt_chars'         => $state['mt_chars'] ?? 0,
			'errors'           => $state['errors'] ?? 0,
			'last_success'     => ! empty( $last['finished_at'] ) ? wp_date( 'Y-m-d H:i:s', (int) $last['finished_at'] ) : 'never',
			'failing'          => Vfd_Sync::is_failing() ? 'yes' : 'no',
			'next_incremental' => $next_incremental ? wp_date( 'Y-m-d H:i:s', (int) $next_incremental ) : '-',
			'next_full'        => $next_full ? wp_date( 'Y-m-d H:i:s', (int) $next_full ) : '-',
			'kohteet'          => count( Vfd_Store::query( array( 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ) ) ) ),
		);
		if ( ( $assoc['format'] ?? 'table' ) === 'json' ) {
			WP_CLI::line( (string) wp_json_encode( $row + array( 'log' => $state['log'] ?? array() ) ) );
			return;
		}
		foreach ( $row as $key => $value ) {
			WP_CLI::line( sprintf( '%-17s %s', $key, (string) $value ) );
		}
		WP_CLI::line( '' );
		foreach ( array_slice( (array) ( $state['log'] ?? array() ), -15 ) as $line ) {
			WP_CLI::line( $line );
		}
	}

	/**
	 * Test the API key and the connection to DataHub.
	 */
	public function ping( array $args, array $assoc ): void {
		$result = ( new Vfd_Client() )->ping();
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( Vfd_Logger::clean( $result->get_error_message() ) );
		}
		WP_CLI::success( 'DataHub answered at ' . Vfd_Settings::api_url() . '.' );
	}

	/**
	 * Konekäännös of missing language versions without a full sync.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Show the queue and the characters it would cost; translate nothing.
	 *
	 * [--budget=<chars>]
	 * : Character budget for this command. Default: the setting.
	 */
	public function translate( array $args, array $assoc ): void {
		$dry    = ! empty( $assoc['dry-run'] );
		$budget = isset( $assoc['budget'] ) ? max( 0, (int) $assoc['budget'] ) : (int) Vfd_Settings::get( 'char_budget' );
		if ( ! $dry && ! Vfd_Translator::is_available() ) {
			WP_CLI::error( 'Machine translation is not available: enable it in the settings and in Polylang Pro (DeepL).' );
		}
		$rows       = array();
		$translator = $dry ? null : Vfd_Sync::make_translator( $budget );
		foreach ( Vfd_Store::datahub_primaries() as $post_id ) {
			$id      = strtolower( (string) get_post_meta( $post_id, Vfd_Fields::DATAHUB_ID, true ) );
			$group   = Vfd_Store::group( $id );
			$product = json_decode( (string) get_post_meta( $post_id, Vfd_Fields::RAW_META, true ), true );
			if ( ! is_array( $product ) || Vfd_Store::is_departed( $post_id ) || Vfd_Store::is_hidden( $post_id ) ) {
				continue;
			}
			$missing = Vfd_Sync::missing_languages( $product, $group );
			foreach ( Vfd_Translations::pending_datahub( $product, $group, $missing ) as $lang => $chars ) {
				$rows[] = array(
					'kohde'  => get_the_title( $post_id ),
					'source' => 'datahub',
					'lang'   => $lang,
					'chars'  => $chars,
				);
			}
			foreach ( Vfd_Translations::pending_extra_info( $group ) as $lang => $chars ) {
				$rows[] = array(
					'kohde'  => get_the_title( $post_id ),
					'source' => 'lisätietoa',
					'lang'   => $lang,
					'chars'  => $chars,
				);
			}
			if ( $translator ) {
				$result = $missing ? Vfd_Translations::translate_datahub( $product, $group, $missing, $translator, (string) get_post_meta( $post_id, Vfd_Store::META_RUN, true ) ) : array( 'posts' => $group );
				if ( ! is_wp_error( $result ) ) {
					$result = Vfd_Translations::translate_extra_info( $result['posts'], $translator );
				}
				if ( is_wp_error( $result ) ) {
					self::warn( $post_id, $result );
					if ( $result->get_error_code() === 'vfd_mt_budget' ) {
						break;
					}
				}
			}
		}
		foreach ( Vfd_Translations::manual_queue() as $post_id ) {
			$missing = array_values( array_diff( Vfd_Lang::site_languages(), array_keys( Vfd_Store::versions( $post_id ) ) ) );
			foreach ( $missing as $lang ) {
				$rows[] = array(
					'kohde'  => get_the_title( $post_id ),
					'source' => 'manual',
					'lang'   => $lang,
					'chars'  => Vfd_Translator::cost( Vfd_Translations::manual_texts( $post_id ) ),
				);
			}
			if ( $translator ) {
				$result = Vfd_Translations::translate_manual( $post_id, $translator );
				if ( is_wp_error( $result ) ) {
					self::warn( $post_id, $result );
				}
			}
		}
		if ( ! $rows ) {
			WP_CLI::success( 'Nothing to translate.' );
			return;
		}
		self::table( $rows, array( 'kohde', 'source', 'lang', 'chars' ) );
		$total = array_sum( array_column( $rows, 'chars' ) );
		if ( $dry ) {
			WP_CLI::success( sprintf( 'Dry run: %d versions, %d characters. Budget %s.', count( $rows ), $total, $budget > 0 ? (string) $budget : 'unlimited' ) );
			return;
		}
		WP_CLI::success( sprintf( 'Translated %d characters in %d requests.', $translator->chars_used(), $translator->requests() ) );
	}

	/**
	 * Give machine translated language versions the name of their source version.
	 *
	 * For a site whose names were machine translated before the setting
	 * "Käännä myös kohteen nimi" existed. Texts are left alone. A name an
	 * editor typed into a machine translated version is replaced as well:
	 * look at the list with --dry-run first.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : List the names that would change; change nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp vfd reset-names --dry-run
	 *     wp vfd reset-names
	 *
	 * @subcommand reset-names
	 */
	public function reset_names( array $args, array $assoc ): void {
		$dry  = ! empty( $assoc['dry-run'] );
		$rows = Vfd_Translations::reset_names( $dry );
		if ( ! $rows ) {
			WP_CLI::success( 'Every machine translated version already has the name of its source.' );
			return;
		}
		self::table( $rows, array( 'post_id', 'lang', 'old', 'new' ) );
		WP_CLI::success( sprintf( $dry ? 'Dry run: %d names would change.' : '%d names changed.', count( $rows ) ) );
	}

	/**
	 * Point every language version of every kohde to the images of its own language.
	 *
	 * For a site where Polylang's media translation was turned on after the
	 * kohteet were made. With media translation an image has one media
	 * library row per language, and this makes the featured image and the
	 * gallery of each language version use the row of its language. An image
	 * without a row in a language is left as it is; for an image downloaded
	 * from DataHub the missing row is created.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : List the language versions that would change; change nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp vfd relink-images --dry-run
	 *     wp vfd relink-images
	 *
	 * @subcommand relink-images
	 */
	public function relink_images( array $args, array $assoc ): void {
		if ( ! Vfd_Lang::translates_media() ) {
			WP_CLI::error( 'Media translation is not on in Polylang: every language version uses the same image.' );
		}
		$dry  = ! empty( $assoc['dry-run'] );
		$rows = Vfd_Images::relink( $dry );
		if ( ! $rows ) {
			WP_CLI::success( 'Every language version already uses the images of its own language.' );
			return;
		}
		self::table( $rows, array( 'post_id', 'lang', 'kohde', 'images' ) );
		WP_CLI::success( sprintf( $dry ? 'Dry run: %d language versions would change.' : '%d language versions changed.', count( $rows ) ) );
	}

	/**
	 * Show the end of the sync log file.
	 *
	 * [--lines=<n>]
	 * : Number of lines.
	 * ---
	 * default: 50
	 * ---
	 */
	public function log( array $args, array $assoc ): void {
		$lines = Vfd_Logger::tail( max( 1, (int) ( $assoc['lines'] ?? 50 ) ) );
		if ( ! $lines ) {
			WP_CLI::warning( 'No log file (' . Vfd_Logger::destination_label() . '). Showing the last run instead.' );
			$lines = (array) ( Vfd_Sync::state()['log'] ?? array() );
		}
		foreach ( $lines as $line ) {
			WP_CLI::line( $line );
		}
	}
}
