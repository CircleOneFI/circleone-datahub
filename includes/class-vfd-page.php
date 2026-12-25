<?php

/**
 * Where a kohde is on the site (ADR-0005).
 *
 * A kohde has no page of its own. It is a card on the matkailusivu, and a
 * few kohteet get a kohteen sivu: an ordinary page an editor attaches with
 * the field `vfd_page`. That field is a paikallinen kenttä shared by the
 * language versions: every version stores the chosen page as it is, and
 * of() finds the page's version in the language of the kohde version when
 * it is read.
 *
 * Every link to a published kohde (get_permalink(): the site search, a
 * theme's block, a menu) leads to its kohteen sivu, or to its card on the
 * matkailusivu of its language, or to the front page of the language when
 * there is neither. A request for the kohde's own address is redirected to
 * the same place. The post type stays viewable, because GenerateBlocks
 * lists and reads only viewable post types.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Page {

	public static function register(): void {
		add_filter( 'acf/update_value/key=' . Vfd_Fields::key( Vfd_Fields::PAGE ), array( self::class, 'clean_value' ), 10, 2 );
		add_filter( 'post_type_link', array( self::class, 'filter_link' ), 10, 2 );
		add_action( 'template_redirect', array( self::class, 'redirect' ) );
		add_filter( 'wp_sitemaps_post_types', array( self::class, 'without_kohteet' ) );
		add_filter( 'the_seo_framework_sitemap_supported_post_types', array( self::class, 'without_kohteet' ) );
	}

	/* ------------------------------------------------------------ kohteen sivu */

	/**
	 * Whatever a form sends, only the id of a page is stored, and a user
	 * chooses only a page they may know of (readable()): the list of kohteet
	 * and ACF's form show the name of the chosen page, and ACF's own picker
	 * offers a user only the pages they may read. A page that is already
	 * stored stays when the form sends it again.
	 */
	public static function clean_value( mixed $value, mixed $post_id = 0 ): int|string {
		$id = is_scalar( $value ) ? absint( $value ) : 0;
		if ( ! $id || get_post_type( $id ) !== 'page' ) {
			return '';
		}
		if ( self::readable( $id ) ) {
			return $id;
		}
		$stored = is_numeric( $post_id ) ? absint( get_post_meta( (int) $post_id, Vfd_Fields::PAGE, true ) ) : 0;
		return $stored ? $stored : '';
	}

	/**
	 * Whether the current user may know of a page: a published one is public,
	 * another one only for a user who may read it. No user (cron, WP-CLI) is
	 * the site itself and is not limited.
	 */
	public static function readable( int $page ): bool {
		return get_post_status( $page ) === 'publish' || ! get_current_user_id() || current_user_can( 'read_post', $page );
	}

	/**
	 * The published page of a kohde in the language of that version, 0 when
	 * it has none: nothing is chosen, the chosen page has no version in the
	 * language, or that version is not a published page.
	 *
	 * The theme calls this, so the name and the return value are a contract.
	 */
	public static function of( int $kohde_id ): int {
		$page = self::chosen( $kohde_id );
		if ( ! $page ) {
			return 0;
		}
		$lang = Vfd_Lang::of_post( $kohde_id );
		if ( Vfd_Lang::is_multilingual() && Vfd_Lang::of_post( $page ) !== $lang ) {
			$page = Vfd_Lang::post_in( $page, $lang );
		}
		return self::is_page( $page ) && get_post_status( $page ) === 'publish' ? $page : 0;
	}

	/** The page stored on a kohde, in whatever language and status: 0 when none, deleted, in the trash or not a page. */
	public static function chosen( int $kohde_id ): int {
		if ( get_post_type( $kohde_id ) !== Vfd_Store::POST_TYPE ) {
			return 0;
		}
		$value = Vfd_Fields::get( $kohde_id, Vfd_Fields::PAGE );
		$page  = is_scalar( $value ) ? absint( $value ) : 0;
		return self::is_page( $page ) && get_post_status( $page ) !== 'trash' ? $page : 0;
	}

	private static function is_page( int $post_id ): bool {
		return $post_id > 0 && get_post_type( $post_id ) === 'page';
	}

	/* ------------------------------------------------------------ the address of a kohde */

	/**
	 * The id of the card of a kohde on the matkailusivu, "kohde-<slug>". The
	 * theme prints it on the card with vfd_product_anchor() and the link to a
	 * kohde without a page ends in it, so the two cannot differ. '' for a
	 * post that is not a kohde.
	 */
	public static function anchor( int $kohde_id ): string {
		$post = get_post( $kohde_id );
		if ( ! $post || $post->post_type !== Vfd_Store::POST_TYPE ) {
			return '';
		}
		return 'kohde-' . ( (string) $post->post_name !== '' ? $post->post_name : $post->ID );
	}

	/**
	 * Where a link to a kohde leads: its kohteen sivu, otherwise its card on
	 * the published matkailusivu of its language, otherwise the front page of
	 * the language. '' for a post that is not a kohde.
	 */
	public static function url( int $kohde_id ): string {
		if ( get_post_type( $kohde_id ) !== Vfd_Store::POST_TYPE ) {
			return '';
		}
		$page = self::of( $kohde_id );
		if ( $page ) {
			return (string) get_permalink( $page );
		}
		$lang   = Vfd_Lang::of_post( $kohde_id );
		$travel = Vfd_Travel_Page::page_id( $lang );
		if ( $travel && get_post_status( $travel ) === 'publish' ) {
			return get_permalink( $travel ) . '#' . self::anchor( $kohde_id );
		}
		return Vfd_Lang::home_url( $lang );
	}

	/** Only a published kohde is on the site: any other status keeps the address WordPress gives it, for previews and editors. */
	public static function filter_link( mixed $link, mixed $post ): mixed {
		if ( ! $post instanceof WP_Post || $post->post_type !== Vfd_Store::POST_TYPE || $post->post_status !== 'publish' ) {
			return $link;
		}
		return self::url( (int) $post->ID ) ?: $link;
	}

	/**
	 * The own address of a published kohde (?vfd_product=<slug>) shows no
	 * page: the request goes for good to where the links to the kohde lead.
	 * A preview, and an unpublished kohde WordPress shows its editor, are
	 * served as WordPress serves them.
	 */
	public static function redirect(): void {
		if ( ! is_singular( Vfd_Store::POST_TYPE ) || is_preview() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || $post->post_status !== 'publish' ) {
			return;
		}
		$target = (string) get_permalink( $post );
		if ( $target !== '' && wp_safe_redirect( $target, 301, 'CircleOne DataHub' ) ) {
			exit;
		}
	}

	/**
	 * Kohteet are in no sitemap: they have no address of their own. WordPress
	 * gives its post types as name => object, The SEO Framework as a list of
	 * names.
	 */
	public static function without_kohteet( mixed $post_types ): mixed {
		if ( ! is_array( $post_types ) ) {
			return $post_types;
		}
		unset( $post_types[ Vfd_Store::POST_TYPE ] );
		return array_filter( $post_types, static fn( $type ) => $type !== Vfd_Store::POST_TYPE );
	}
}
