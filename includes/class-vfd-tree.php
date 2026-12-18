<?php

/**
 * Kohteet as child pages of the matkailusivu in the page tree (ADR-0003).
 *
 * On the public side, get_pages() results that contain the matkailusivu (or
 * ask for its children) get the published, non-hidden kohteet of the same
 * language appended as its children in alphabetical order. That is what
 * the Page List block, wp_list_pages() and ancestor based breadcrumbs read.
 * Never in wp-admin or REST requests, so the parent page dropdown and the
 * editor never see kohteet as pages. A setting turns this off.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Tree {

	/** @var array<string, WP_Post[]> Per request cache, lang => kohteet. */
	private static array $cache = array();

	public static function register(): void {
		add_filter( 'get_pages', array( self::class, 'filter_pages' ), 10, 2 );
		add_filter( 'page_css_class', array( self::class, 'filter_css_class' ), 10, 5 );
		add_filter( 'page_menu_link_attributes', array( self::class, 'filter_link_attributes' ), 10, 5 );
		add_action( 'save_post_' . Vfd_Store::POST_TYPE, array( self::class, 'flush_cache' ) );
	}

	public static function flush_cache(): void {
		self::$cache = array();
	}

	public static function is_public_request(): bool {
		if ( is_admin() || ( function_exists( 'wp_is_serving_rest_request' ) && wp_is_serving_rest_request() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		return ! ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() );
	}

	/**
	 * Published, non-hidden kohteet under the matkailusivu of a language,
	 * alphabetically.
	 *
	 * @return WP_Post[]
	 */
	public static function products( ?string $lang = null ): array {
		$lang ??= Vfd_Lang::current();
		if ( isset( self::$cache[ $lang ] ) ) {
			return self::$cache[ $lang ];
		}
		$travel = Vfd_Travel_Page::page_id( $lang );
		if ( ! $travel ) {
			self::$cache[ $lang ] = array();
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'        => Vfd_Store::POST_TYPE,
				'post_status'      => 'publish',
				'post_parent'      => $travel,
				'posts_per_page'   => -1,
				'lang'             => Vfd_Lang::is_multilingual() ? $lang : '',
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
		self::$cache[ $lang ] = $posts;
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

	/** @param WP_Post[] $pages */
	public static function filter_pages( array $pages, array $args ): array {
		if ( ! Vfd_Settings::get( 'tree_enabled' ) || ! self::is_public_request() ) {
			return $pages;
		}
		if ( ! empty( $args['include'] ) || ( isset( $args['post_type'] ) && $args['post_type'] !== 'page' ) ) {
			return $pages;
		}
		$lang   = Vfd_Lang::current();
		$travel = Vfd_Travel_Page::page_id( $lang );
		if ( ! $travel ) {
			return $pages;
		}
		$parent = isset( $args['parent'] ) ? (int) $args['parent'] : -1;
		if ( $parent >= 0 && $parent !== $travel ) {
			return $pages; // only the children of some other page were asked for
		}
		$ids = array_map( static fn( $p ) => (int) $p->ID, $pages );
		if ( ! in_array( $travel, $ids, true ) && (int) ( $args['child_of'] ?? 0 ) !== $travel && $parent !== $travel ) {
			return $pages;
		}
		$exclude = array_map( 'intval', wp_parse_id_list( $args['exclude'] ?? array() ) );
		foreach ( self::products( $lang ) as $product ) {
			if ( ! in_array( (int) $product->ID, $ids, true ) && ! in_array( (int) $product->ID, $exclude, true ) ) {
				$pages[] = $product;
			}
		}
		return $pages;
	}

	/** wp_list_pages() marks only pages and hierarchical types as current: do it for kohteet. */
	public static function filter_css_class( array $classes, $page, $depth = 0, $args = array(), $current_page = 0 ): array {
		if ( ! is_singular( Vfd_Store::POST_TYPE ) || ! is_object( $page ) ) {
			return $classes;
		}
		$current = get_queried_object();
		if ( ! $current instanceof WP_Post ) {
			return $classes;
		}
		if ( (int) $page->ID === (int) $current->ID ) {
			$classes[] = 'current_page_item';
		} elseif ( in_array( (int) $page->ID, array_map( 'intval', get_post_ancestors( $current ) ), true ) ) {
			$classes[] = 'current_page_ancestor';
			if ( (int) $page->ID === (int) $current->post_parent ) {
				$classes[] = 'current_page_parent';
			}
		}
		return array_values( array_unique( $classes ) );
	}

	public static function filter_link_attributes( array $atts, $page, $depth = 0, $args = array(), $current_page = 0 ): array {
		if ( is_singular( Vfd_Store::POST_TYPE ) && is_object( $page ) && (int) $page->ID === (int) get_queried_object_id() ) {
			$atts['aria-current'] = 'page';
		}
		return $atts;
	}
}
