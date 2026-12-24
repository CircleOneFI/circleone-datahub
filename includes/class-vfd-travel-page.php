<?php

/**
 * Matkailusivu and the URLs of kohteet under it (ADR-0003).
 *
 * The settings name the matkailusivu in the default language; with Polylang
 * each language uses that page's translation, pinned in VERSIONS_OPTION when
 * it is first found and taken again only when an administrator saves the
 * settings. Any user who may edit a post can relink a Polylang group, so the
 * group alone never moves the kohteet of a language. A kohde's post_parent is the
 * matkailusivu of its language, so its ancestors are the matkailusivu and
 * the pages above it, and its URL is the matkailusivu URL plus its slug.
 *
 * The matkailusivu paths are kept in an option. Rewrite rules are built from
 * that option and flushed only when a path changes (settings saved, the
 * matkailusivu or one of its ancestors saved).
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Travel_Page {

	/** lang => ['id' => page id, 'path' => path relative to the site root, 'url' => permalink] */
	public const PATHS_OPTION = 'vfd_travel_paths';

	/** Set when the paths changed: the next request flushes after registering only the new rules. */
	public const FLUSH_OPTION = 'vfd_flush_rewrite';

	/** ['page' => default language matkailusivu, 'langs' => lang => its pinned language version] */
	public const VERSIONS_OPTION = 'vfd_travel_versions';

	public static function register(): void {
		foreach ( self::paths() as $lang => $entry ) {
			$path = trim( (string) $entry['path'], '/' );
			if ( $path === '' ) {
				continue;
			}
			$query = 'index.php?' . Vfd_Store::POST_TYPE . '=$matches[1]';
			if ( Vfd_Lang::is_multilingual() ) {
				$query .= '&lang=' . $lang;
			}
			add_rewrite_rule( '^' . preg_quote( $path, '#' ) . '/([^/]+)/?$', $query, 'top' );
		}
		if ( get_option( self::FLUSH_OPTION ) ) {
			delete_option( self::FLUSH_OPTION );
			flush_rewrite_rules( false );
		}
		add_filter( 'post_type_link', array( self::class, 'filter_link' ), 10, 2 );
		add_filter( 'request', array( self::class, 'prefer_real_child_page' ) );
		add_action( 'save_post_page', array( self::class, 'on_page_saved' ), 20 );
		add_action( 'update_option_' . Vfd_Settings::OPTION, array( self::class, 'on_settings_saved' ), 10, 2 );
		add_action( 'add_option_' . Vfd_Settings::OPTION, array( self::class, 'on_settings_added' ), 10, 2 );
	}

	/**
	 * Matkailusivu of a language, 0 when none is set or it has no translation.
	 * A language version is pinned the first time it is found, and stays the
	 * matkailusivu while it is a page in that language and not in the trash,
	 * whatever its Polylang group says later. repin() takes them again.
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
		if ( ! isset( $langs[ $lang ] ) ) {
			$found = Vfd_Lang::post_in( $page, $lang );
			if ( ! self::is_page_in( $found, $lang ) ) {
				return 0;
			}
			$langs[ $lang ] = $found;
			update_option(
				self::VERSIONS_OPTION,
				array(
					'page'  => $page,
					'langs' => $langs,
				),
				false
			);
		}
		$id = (int) $langs[ $lang ];
		return self::is_page_in( $id, $lang ) ? $id : 0;
	}

	private static function is_page_in( int $post_id, string $lang ): bool {
		$post = $post_id ? get_post( $post_id ) : null;
		return $post && $post->post_type === 'page' && $post->post_status !== 'trash' && Vfd_Lang::of_post( $post_id ) === $lang;
	}

	/**
	 * Take the language versions of the matkailusivu again from Polylang. The
	 * settings form calls this on every save, also when nothing in the
	 * settings changed, so an administrator can confirm a relinked version.
	 */
	public static function repin(): void {
		$before = self::page_ids();
		delete_option( self::VERSIONS_OPTION );
		if ( self::page_ids() !== $before ) {
			self::refresh_paths();
			self::update_parents();
		}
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

	/** @return array<string, array{id: int, path: string, url: string}> */
	public static function paths(): array {
		$paths = get_option( self::PATHS_OPTION, array() );
		return is_array( $paths ) ? $paths : array();
	}

	/** @return array<string, array{id: int, path: string, url: string}> Paths computed from the current pages. */
	public static function compute_paths(): array {
		$home  = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$paths = array();
		foreach ( self::page_ids() as $lang => $page_id ) {
			if ( get_post_status( $page_id ) !== 'publish' ) {
				continue;
			}
			$url  = (string) get_permalink( $page_id );
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			if ( $home !== '/' && str_starts_with( $path, $home ) ) {
				$path = substr( $path, strlen( $home ) );
			}
			$paths[ $lang ] = array(
				'id'   => $page_id,
				'path' => trim( $path, '/' ),
				'url'  => trailingslashit( $url ),
			);
		}
		return $paths;
	}

	/**
	 * Store the current matkailusivu paths and ask for a rewrite flush when
	 * they changed. The flush happens on the next request, after register()
	 * added only the new rules: flushing now would keep the old path's rule,
	 * which this request already registered, and shadow real pages there.
	 *
	 * @return bool True when the paths changed.
	 */
	public static function refresh_paths(): bool {
		$paths = self::compute_paths();
		if ( $paths === self::paths() ) {
			return false;
		}
		update_option( self::PATHS_OPTION, $paths, true );
		update_option( self::FLUSH_OPTION, 1, true );
		return true;
	}

	/** URL of a kohde under its matkailusivu, or '' when there is none. */
	public static function url( WP_Post|int $post ): string {
		$post = get_post( $post );
		if ( ! $post || $post->post_type !== Vfd_Store::POST_TYPE || (string) $post->post_name === '' ) {
			return '';
		}
		$entry = self::paths()[ Vfd_Lang::of_post( (int) $post->ID ) ] ?? null;
		if ( ! $entry || (int) $entry['id'] !== (int) $post->post_parent ) {
			return '';
		}
		return user_trailingslashit( trailingslashit( (string) $entry['url'] ) . $post->post_name );
	}

	public static function filter_link( string $link, WP_Post $post ): string {
		if ( $post->post_type !== Vfd_Store::POST_TYPE || in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft' ), true ) ) {
			return $link;
		}
		return self::url( $post ) ?: $link;
	}

	/**
	 * A real child page of the matkailusivu wins over a kohde rule that
	 * matched its path but finds no kohde.
	 */
	public static function prefer_real_child_page( array $vars ): array {
		$slug = (string) ( $vars[ Vfd_Store::POST_TYPE ] ?? '' );
		if ( $slug === '' ) {
			return $vars;
		}
		$found = get_posts(
			array(
				'post_type'      => Vfd_Store::POST_TYPE,
				'name'           => $slug,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'lang'           => '',
			)
		);
		if ( $found ) {
			return $vars;
		}
		foreach ( self::paths() as $entry ) {
			$page = get_page_by_path( trailingslashit( (string) $entry['path'] ) . $slug );
			if ( $page ) {
				unset( $vars[ Vfd_Store::POST_TYPE ], $vars['post_type'], $vars['name'] );
				$vars['page_id'] = $page->ID;
				return $vars;
			}
		}
		return $vars;
	}

	public static function on_page_saved( int $page_id ): void {
		$ids = array_map( 'intval', array_column( self::paths(), 'id' ) );
		foreach ( self::page_ids() as $travel ) {
			$ids[] = $travel;
			$ids   = array_merge( $ids, array_map( 'intval', get_post_ancestors( $travel ) ) );
		}
		if ( in_array( $page_id, $ids, true ) ) {
			self::refresh_paths();
		}
	}

	/** The first save of the settings creates the option instead of updating it. */
	public static function on_settings_added( string $option, mixed $value ): void {
		self::on_settings_saved( array(), $value );
	}

	public static function on_settings_saved( mixed $old_value, mixed $new_value ): void {
		self::refresh_paths();
		if ( (int) ( $old_value['travel_page'] ?? 0 ) !== (int) ( $new_value['travel_page'] ?? 0 ) ) {
			self::update_parents();
		}
	}

	/** Point every kohde at the matkailusivu of its language. @return int Posts changed. */
	public static function update_parents(): int {
		$changed            = 0;
		Vfd_Store::$writing = true;
		try {
			foreach ( Vfd_Store::query( array() ) as $post_id ) {
				$parent = self::page_id( Vfd_Lang::of_post( $post_id ) );
				$post   = get_post( $post_id );
				if ( $post && (int) $post->post_parent !== $parent ) {
					wp_update_post(
						array(
							'ID'          => $post_id,
							'post_parent' => $parent,
						)
					);
					++$changed;
				}
			}
		} finally {
			Vfd_Store::$writing = false;
		}
		return $changed;
	}
}
