<?php

/**
 * Site languages and Polylang post languages (ADR-0002).
 *
 * Without Polylang (or with Polylang but no languages) the site has one
 * language, the default one, and posts have no language links.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Lang {

	/** Languages the plugin knows how to label. Other site languages still work. */
	public const SUPPORTED = array( 'fi', 'en', 'uk' );

	public static function is_multilingual(): bool {
		return function_exists( 'pll_languages_list' ) && (bool) pll_languages_list( array( 'fields' => 'slug' ) );
	}

	/** @return string[] Site language slugs, default language first. */
	public static function site_languages(): array {
		if ( ! self::is_multilingual() ) {
			return array( self::default_language() );
		}
		$slugs   = array_values( array_map( 'strval', (array) pll_languages_list( array( 'fields' => 'slug' ) ) ) );
		$default = self::default_language();
		return array_values( array_unique( array_merge( in_array( $default, $slugs, true ) ? array( $default ) : array(), $slugs ) ) );
	}

	public static function default_language(): string {
		if ( function_exists( 'pll_default_language' ) ) {
			$slug = pll_default_language( 'slug' );
			if ( is_string( $slug ) && $slug !== '' ) {
				return $slug;
			}
		}
		$locale = function_exists( 'get_locale' ) ? (string) get_locale() : 'fi';
		return strtolower( substr( $locale, 0, 2 ) ) ?: 'fi';
	}

	/** Language of the current request, or the default language. */
	public static function current(): string {
		if ( self::is_multilingual() && function_exists( 'pll_current_language' ) ) {
			$slug = pll_current_language( 'slug' );
			if ( is_string( $slug ) && $slug !== '' ) {
				return $slug;
			}
		}
		return self::default_language();
	}

	/** Language of a post. Posts without one count as the default language. */
	public static function of_post( int $post_id ): string {
		if ( self::is_multilingual() ) {
			$slug = pll_get_post_language( $post_id, 'slug' );
			if ( is_string( $slug ) && $slug !== '' ) {
				return $slug;
			}
		}
		return self::default_language();
	}

	public static function set_post_language( int $post_id, string $lang ): void {
		if ( self::is_multilingual() ) {
			pll_set_post_language( $post_id, $lang );
		}
	}

	/** @return array<string, int> lang => post id, the post itself included. */
	public static function translations( int $post_id ): array {
		if ( ! self::is_multilingual() ) {
			return array( self::default_language() => $post_id );
		}
		$translations                              = array_map( 'intval', array_filter( (array) pll_get_post_translations( $post_id ) ) );
		$translations[ self::of_post( $post_id ) ] = $post_id;
		return $translations;
	}

	/** @param array<string, int> $translations lang => post id */
	public static function link( array $translations ): void {
		if ( self::is_multilingual() && count( $translations ) > 0 ) {
			pll_save_post_translations( array_map( 'intval', $translations ) );
		}
	}

	/** The translation of a post (any post type) in a language, 0 when there is none. */
	public static function post_in( int $post_id, string $lang ): int {
		if ( ! $post_id ) {
			return 0;
		}
		if ( ! self::is_multilingual() ) {
			return $post_id;
		}
		return (int) pll_get_post( $post_id, $lang );
	}

	/** Language of a term. Terms without one count as the default language. */
	public static function of_term( int $term_id ): string {
		if ( self::is_multilingual() && function_exists( 'pll_get_term_language' ) ) {
			$slug = pll_get_term_language( $term_id, 'slug' );
			if ( is_string( $slug ) && $slug !== '' ) {
				return $slug;
			}
		}
		return self::default_language();
	}

	public static function set_term_language( int $term_id, string $lang ): void {
		if ( self::is_multilingual() && function_exists( 'pll_set_term_language' ) ) {
			pll_set_term_language( $term_id, $lang );
		}
	}

	/** @param array<string, int> $translations lang => term id */
	public static function link_terms( array $translations ): void {
		if ( self::is_multilingual() && function_exists( 'pll_save_term_translations' ) && count( $translations ) > 1 ) {
			pll_save_term_translations( array_map( 'intval', $translations ) );
		}
	}

	/** The translation of a term in a language, 0 when there is none. */
	public static function term_in( int $term_id, string $lang ): int {
		if ( ! self::is_multilingual() || ! function_exists( 'pll_get_term' ) ) {
			return $term_id;
		}
		return (int) pll_get_term( $term_id, $lang );
	}
}
