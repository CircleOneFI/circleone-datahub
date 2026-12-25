<?php

/**
 * Site languages and Polylang post languages (ADR-0002).
 *
 * Without Polylang (or with Polylang but no languages) the site has one
 * language, the default one, and posts have no language links.
 *
 * With Polylang's media translation an image is one file and one media
 * library row per language, so that its alt text can be translated:
 * media_in() gives the row of a language.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Lang {

	/** Languages the plugin knows how to label. Other site languages still work. */
	public const SUPPORTED = array( 'fi', 'en', 'uk' );

	/** Keep Polylang's own synchronisation away from what the plugin keeps in step itself. */
	public static function register(): void {
		add_filter( 'pll_acf_default_translation_setting', array( self::class, 'acf_translation_setting' ), 10, 2 );
		add_filter( 'pll_copy_post_metas', array( self::class, 'copied_metas' ) );
		add_filter( 'circleone_polylang_retranslate_supports_post_type', array( self::class, 'retranslate_supports' ), 10, 2 );
	}

	/**
	 * Polylang Pro synchronises every ACF field that is not text between the
	 * language versions when its setting "Custom fields" is on. Kohde fields
	 * are copied by the plugin, and some differ by language (the links of a
	 * DataHub-kohde), so for them the answer stays "copy once".
	 */
	public static function acf_translation_setting( mixed $setting, mixed $field = null ): mixed {
		$ours = is_array( $field ) && str_starts_with( (string) ( $field['key'] ?? '' ), 'field_vfd_' );
		return $ours && $setting === 'sync' ? 'copy_once' : $setting;
	}

	/**
	 * The konekäännös flag belongs to one language version: Polylang must not
	 * copy it to the others. The DataHub-id and the source are copied only
	 * when a toimittaja makes the translation, the only user who may set them.
	 */
	public static function copied_metas( mixed $keys ): mixed {
		if ( ! is_array( $keys ) ) {
			return $keys;
		}
		$dropped = array( Vfd_Store::META_MACHINE_TRANSLATED );
		if ( ! Vfd_Store::may_set_identity( get_current_user_id() ) ) {
			array_push( $dropped, Vfd_Fields::SOURCE, Vfd_Fields::DATAHUB_ID );
		}
		return array_values( array_diff( $keys, $dropped ) );
	}

	/**
	 * CircleOne Polylang-uudelleenkäännös translates a page again straight
	 * through Polylang. For a kohde that would go past the plugin's own rules
	 * (names kept, DataHub's own language versions first, contact details
	 * never sent) and the next sync could replace the result, so kohteet are
	 * left out. A changed käsin lisätty kohde has its own "Käännä uudelleen".
	 */
	public static function retranslate_supports( mixed $supported, mixed $post_type = '' ): mixed {
		return Vfd_Store::POST_TYPE === $post_type ? false : $supported;
	}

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

	/** Front page of a language. */
	public static function home_url( string $lang ): string {
		if ( self::is_multilingual() && function_exists( 'pll_home_url' ) ) {
			$url = pll_home_url( $lang );
			if ( is_string( $url ) && $url !== '' ) {
				return $url;
			}
		}
		return home_url( '/' );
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

	/** Polylang's media translation is on: images have languages. */
	public static function translates_media(): bool {
		return self::is_multilingual() && function_exists( 'pll_is_translated_post_type' ) && pll_is_translated_post_type( 'attachment' );
	}

	/** Whether Polylang knows the language of a post. */
	public static function has_language( int $post_id ): bool {
		return self::is_multilingual() && (bool) pll_get_post_language( $post_id, 'slug' );
	}

	/**
	 * The media library row of an image in a language. Without media
	 * translation, or when the image has no row in the language, the image
	 * itself; with $create the missing row is made the way Polylang makes it
	 * (same file, parent in the same language, alt text copied).
	 */
	public static function media_in( int $attachment_id, string $lang, bool $create = false ): int {
		if ( ! $attachment_id || ! self::translates_media() ) {
			return $attachment_id;
		}
		$existing = (int) pll_get_post( $attachment_id, $lang );
		if ( $existing ) {
			return $existing;
		}
		if ( ! $create || ! self::has_language( $attachment_id ) || ! in_array( $lang, self::site_languages(), true ) ) {
			return $attachment_id;
		}
		$posts = function_exists( 'PLL' ) ? ( PLL()->model->post ?? null ) : null;
		if ( ! is_object( $posts ) || ! method_exists( $posts, 'create_media_translation' ) ) {
			return $attachment_id;
		}
		return (int) $posts->create_media_translation( $attachment_id, $lang ) ?: $attachment_id;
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
