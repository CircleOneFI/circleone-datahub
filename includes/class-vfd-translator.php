<?php

/**
 * Konekäännös of strings through Polylang Pro's machine translation service
 * (DeepL). The plugin has no DeepL key of its own.
 *
 * The translator counts characters and requests and refuses a batch that
 * would exceed its budget. Tests replace machine_translate() through the
 * translator factory in Vfd_Sync; everything else here is the real logic.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Vfd_Translator {

	protected int $chars_used     = 0;
	protected int $chars_taken    = 0;
	protected int $requests       = 0;
	protected int $requests_taken = 0;

	/** Characters this translator may send, 0 = unlimited. */
	protected readonly int $budget;

	public function __construct( ?int $budget = null ) {
		$this->budget = max( 0, $budget ?? (int) Vfd_Settings::get( 'char_budget' ) );
	}

	/** Machine translation is on in the settings and Polylang Pro has an active service. */
	public static function is_available(): bool {
		return (bool) Vfd_Settings::get( 'translation_enabled' ) && Vfd_Lang::is_multilingual() && self::active_service() !== null;
	}

	/** @return object|null Polylang Pro Service_Interface (anything with get_client()). */
	protected static function active_service(): ?object {
		if ( ! function_exists( 'PLL' ) || ! class_exists( 'WP_Syntex\\Polylang_Pro\\Modules\\Machine_Translation\\Factory' ) ) {
			return null;
		}
		try {
			$factory = new \WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Factory( PLL()->model );
			if ( ! $factory->is_enabled() ) {
				return null;
			}
			return $factory->get_active_service() ?: null;
		} catch ( Throwable $e ) {
			return null;
		}
	}

	public function chars_used(): int {
		return $this->chars_used;
	}

	/** Characters sent since the last call. Resets the counter, not the budget. */
	public function take_chars(): int {
		$chars             = $this->chars_used - $this->chars_taken;
		$this->chars_taken = $this->chars_used;
		return $chars;
	}

	public function requests(): int {
		return $this->requests;
	}

	public function take_requests(): int {
		$n                    = $this->requests - $this->requests_taken;
		$this->requests_taken = $this->requests;
		return $n;
	}

	/** Characters a batch costs. */
	public static function cost( array $strings ): int {
		return array_sum( array_map( static fn( $s ) => mb_strlen( (string) $s ), $strings ) );
	}

	/**
	 * Translate strings, keeping their order and keys. Empty strings are not sent.
	 *
	 * @param array<string|int, string> $strings
	 * @return array<string|int, string>|WP_Error
	 */
	public function translate( array $strings, string $source, string $target ): array|WP_Error {
		$send = array_filter( $strings, static fn( $s ) => trim( (string) $s ) !== '' );
		if ( ! $send ) {
			return $strings;
		}
		$unique = array_values( array_unique( array_map( 'strval', $send ) ) );
		$cost   = self::cost( $unique );
		if ( $this->budget > 0 && $this->chars_used + $cost > $this->budget ) {
			return new WP_Error( 'vfd_mt_budget', sprintf( 'Translation budget exhausted (%d of %d characters used, %d more needed).', $this->chars_used, $this->budget, $cost ) );
		}
		$result = $this->machine_translate( $unique, $source, $target );
		++$this->requests;
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$this->chars_used += $cost;
		if ( count( $result ) !== count( $unique ) ) {
			return new WP_Error( 'vfd_mt_incomplete', 'Machine translation returned an incomplete result.' );
		}
		$by_text = array_combine( $unique, array_values( $result ) );
		$out     = array();
		foreach ( $strings as $key => $text ) {
			$out[ $key ] = isset( $send[ $key ] ) ? (string) $by_text[ (string) $text ] : (string) $text;
		}
		return $out;
	}

	/**
	 * Send distinct strings to the machine translation service.
	 *
	 * @param string[] $strings
	 * @return string[]|WP_Error Translations in the same order.
	 */
	protected function machine_translate( array $strings, string $source, string $target ): array|WP_Error {
		$service = self::active_service();
		if ( ! $service ) {
			return new WP_Error( 'vfd_mt_unavailable', 'Polylang Pro machine translation (DeepL) is not enabled.' );
		}
		$model       = PLL()->model;
		$target_lang = $model->get_language( $target );
		if ( ! $target_lang ) {
			return new WP_Error( 'vfd_mt_no_language', sprintf( 'Language "%s" is not configured in Polylang.', $target ) );
		}
		$source_lang  = $model->get_language( $source ) ?: null;
		$translations = new Translations();
		foreach ( $strings as $text ) {
			$translations->add_entry( new Translation_Entry( array( 'singular' => $text ) ) );
		}
		$result = $service->get_client()->translate( $translations, $target_lang, $source_lang );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$by_text = array();
		foreach ( $result->entries as $entry ) {
			$by_text[ (string) $entry->singular ] = (string) ( $entry->translations[0] ?? '' );
		}
		$out = array();
		foreach ( $strings as $text ) {
			if ( ! isset( $by_text[ $text ] ) ) {
				return new WP_Error( 'vfd_mt_incomplete', 'Machine translation returned an incomplete result.' );
			}
			$out[] = $by_text[ $text ];
		}
		return $out;
	}
}
