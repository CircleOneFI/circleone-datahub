<?php

/**
 * Plugin settings in one non-autoloaded option with defaults.
 *
 * Constants VFD_API_KEY and VFD_API_URL override the stored values so the key
 * can live in wp-config.php instead of the database.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Settings {

	public const OPTION = 'vfd_settings';

	public const API_URL = 'https://api.businessfinland.fi/traveldatahub';

	public static function defaults(): array {
		return array(
			'api_key'             => '',
			'city_code'           => '',
			'always_ids'          => array(), // Tuo aina -lista
			'never_ids'           => array(), // Älä tuo -lista
			'travel_page'         => 0,       // Matkailusivu in the default language
			'tree_enabled'        => true,
			'sync_enabled'        => true,
			'translation_enabled' => true,
			'translate_names'     => false,   // konekäännös leaves the name of a kohde as it is
			'char_budget'         => 50000,   // per run, 0 = unlimited
			'notify_email'        => '',
		);
	}

	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	public static function get( string $key ): mixed {
		return self::all()[ $key ] ?? null;
	}

	public static function update( array $values ): void {
		update_option( self::OPTION, array_merge( self::all(), $values ), false );
	}

	public static function api_key(): string {
		if ( self::api_key_from_constant() ) {
			return (string) VFD_API_KEY;
		}
		return (string) self::get( 'api_key' );
	}

	public static function api_key_from_constant(): bool {
		return defined( 'VFD_API_KEY' ) && VFD_API_KEY;
	}

	public static function api_url(): string {
		if ( defined( 'VFD_API_URL' ) && VFD_API_URL ) {
			return (string) VFD_API_URL;
		}
		return self::API_URL;
	}

	public static function city_code(): string {
		return trim( (string) self::get( 'city_code' ) );
	}

	/** @return string[] */
	public static function always_ids(): array {
		return self::id_list( self::get( 'always_ids' ) );
	}

	/** @return string[] */
	public static function never_ids(): array {
		return self::id_list( self::get( 'never_ids' ) );
	}

	/** Konekäännös translates the name of a kohde too. Off by default: most names are proper names. */
	public static function translate_names(): bool {
		return (bool) self::get( 'translate_names' );
	}

	public static function is_configured(): bool {
		return self::api_key() !== '' && ( self::city_code() !== '' || self::always_ids() !== array() );
	}

	public static function notify_email(): string {
		$email = trim( (string) self::get( 'notify_email' ) );
		return $email !== '' ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Normalise a textarea or array of DataHub product ids: lower case UUIDs,
	 * one per line, anything else dropped.
	 *
	 * @return string[]
	 */
	public static function id_list( mixed $value ): array {
		$items = is_array( $value ) ? $value : preg_split( '/[\s,]+/', (string) $value );
		$ids   = array();
		foreach ( (array) $items as $item ) {
			$item = strtolower( trim( (string) $item ) );
			if ( self::is_uuid( $item ) ) {
				$ids[ $item ] = true;
			}
		}
		return array_keys( $ids );
	}

	public static function is_uuid( string $value ): bool {
		return (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value );
	}
}
