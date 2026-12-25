<?php

/**
 * Matkailusivu: the page where the kohteet are listed as cards, one per
 * language. A link to a kohde without a kohteen sivu leads to its card
 * there (Vfd_Page::url()).
 *
 * The settings name the matkailusivu in the default language; with Polylang
 * each language uses that page's translation, pinned in VERSIONS_OPTION when
 * an administrator saves the settings, and only then. Any user who may edit
 * a post can relink a Polylang group, so the group alone never gives or
 * moves the matkailusivu of a language.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Travel_Page {

	/** ['page' => default language matkailusivu, 'langs' => lang => its pinned language version] */
	public const VERSIONS_OPTION = 'vfd_travel_versions';

	public static function register(): void {
		add_action( 'update_option_' . Vfd_Settings::OPTION, array( self::class, 'on_settings_saved' ), 10, 2 );
		add_action( 'add_option_' . Vfd_Settings::OPTION, array( self::class, 'on_settings_added' ), 10, 2 );
	}

	/**
	 * Matkailusivu of a language, 0 when none is set or no version of it is
	 * pinned. The version of another language is the one pinned when an
	 * administrator last saved the settings (repin()), while it is a page in
	 * that language and not in the trash, whatever its Polylang group says
	 * now: any user who may edit a post can relink the group.
	 */
	public static function page_id( string $lang ): int {
		$page = (int) Vfd_Settings::get( 'travel_page' );
		if ( ! $page ) {
			return 0;
		}
		if ( ! Vfd_Lang::is_multilingual() || Vfd_Lang::of_post( $page ) === $lang ) {
			return $page;
		}
		$pinned = get_option( self::VERSIONS_OPTION );
		$langs  = is_array( $pinned ) && (int) ( $pinned['page'] ?? 0 ) === $page ? (array) ( $pinned['langs'] ?? array() ) : array();
		$id     = (int) ( $langs[ $lang ] ?? 0 );
		return self::is_page_in( $id, $lang ) ? $id : 0;
	}

	private static function is_page_in( int $post_id, string $lang ): bool {
		$post = $post_id ? get_post( $post_id ) : null;
		return $post && $post->post_type === 'page' && $post->post_status !== 'trash' && Vfd_Lang::of_post( $post_id ) === $lang;
	}

	/**
	 * The language versions the Polylang group of the matkailusivu has now:
	 * what the next save of the settings pins. The settings page shows those
	 * that differ from the pinned ones.
	 *
	 * @return int[] lang => page id, other languages than the matkailusivu's own.
	 */
	public static function proposed(): array {
		$page  = (int) Vfd_Settings::get( 'travel_page' );
		$langs = array();
		if ( ! $page || ! Vfd_Lang::is_multilingual() ) {
			return $langs;
		}
		foreach ( Vfd_Lang::site_languages() as $lang ) {
			$found = Vfd_Lang::post_in( $page, $lang );
			if ( $lang !== Vfd_Lang::of_post( $page ) && self::is_page_in( $found, $lang ) ) {
				$langs[ $lang ] = $found;
			}
		}
		return $langs;
	}

	/**
	 * What the next save of the settings changes, for the settings page.
	 *
	 * @return int[] lang => page id the save pins, 0 when it unpins the language.
	 */
	public static function pending_pins(): array {
		$proposed = self::proposed();
		$changes  = array();
		foreach ( Vfd_Lang::is_multilingual() ? Vfd_Lang::site_languages() : array() as $lang ) {
			$next = $proposed[ $lang ] ?? 0;
			if ( $lang !== Vfd_Lang::of_post( (int) Vfd_Settings::get( 'travel_page' ) ) && $next !== self::page_id( $lang ) ) {
				$changes[ $lang ] = $next;
			}
		}
		return $changes;
	}

	/**
	 * Pin the language versions of the matkailusivu again from Polylang. The
	 * settings form calls this on every save, also when nothing in the
	 * settings changed, so an administrator confirms a new or relinked
	 * version. Nothing else pins: a request, a sync or an editor's save only
	 * reads the pins.
	 */
	public static function repin(): void {
		update_option(
			self::VERSIONS_OPTION,
			array(
				'page'  => (int) Vfd_Settings::get( 'travel_page' ),
				'langs' => self::proposed(),
			),
			false
		);
	}

	/** @return int[] Matkailusivu of every site language. */
	public static function page_ids(): array {
		$ids = array();
		foreach ( Vfd_Lang::site_languages() as $lang ) {
			$id = self::page_id( $lang );
			if ( $id ) {
				$ids[ $lang ] = $id;
			}
		}
		return $ids;
	}

	/** The first save of the settings creates the option instead of updating it. */
	public static function on_settings_added( string $option, mixed $value ): void {
		self::on_settings_saved( array(), $value );
	}

	public static function on_settings_saved( mixed $old_value, mixed $new_value ): void {
		// The form pinned before the save (repin(), in the sanitize callback), for the page that was set then.
		if ( (int) ( $old_value['travel_page'] ?? 0 ) !== (int) ( $new_value['travel_page'] ?? 0 ) ) {
			self::repin();
		}
	}

	/**
	 * Published, non-hidden kohteet of a language (default: the current one)
	 * in alphabetical order, for a theme that lists them itself.
	 *
	 * @return WP_Post[]
	 */
	public static function products( ?string $lang = null ): array {
		$posts = get_posts(
			array(
				'post_type'        => Vfd_Store::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'lang'             => Vfd_Lang::is_multilingual() ? ( $lang ?? Vfd_Lang::current() ) : '',
				'suppress_filters' => false,
				'meta_query'       => array(
					'relation' => 'OR',
					array(
						'key'     => Vfd_Fields::HIDE,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => Vfd_Fields::HIDE,
						'value'   => '1',
						'compare' => '!=',
					),
				),
			)
		);
		$posts = array_values( array_filter( $posts, static fn( $p ) => $p instanceof WP_Post ) );
		usort( $posts, static fn( $a, $b ) => self::compare_titles( (string) $a->post_title, (string) $b->post_title ) );
		return $posts;
	}

	/** Alphabetical order with å, ä and ö after z as in Finnish. */
	public static function compare_titles( string $a, string $b ): int {
		static $collator = null;
		if ( $collator === null && class_exists( 'Collator' ) ) {
			$collator = new Collator( 'fi_FI' );
		}
		if ( $collator ) {
			return (int) $collator->compare( $a, $b );
		}
		$key = static fn( string $s ) => strtr(
			mb_strtolower( $s ),
			array(
				'å' => 'z~1',
				'ä' => 'z~2',
				'ö' => 'z~3',
			)
		);
		return strcmp( $key( $a ), $key( $b ) );
	}
}
