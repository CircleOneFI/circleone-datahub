<?php

/**
 * Public functions for themes and custom blocks.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'vfd_get_travel_products' ) ) {
	/**
	 * Published, non-hidden kohteet under the matkailusivu, alphabetically,
	 * for navigations that do not read get_pages().
	 *
	 * @param string|null $lang Polylang language slug, default the current language.
	 * @return WP_Post[]
	 */
	function vfd_get_travel_products( ?string $lang = null ): array {
		return Vfd_Tree::products( $lang );
	}
}

if ( ! function_exists( 'vfd_get_travel_page_id' ) ) {
	/** Matkailusivu of a language (default: current), 0 when none is set. */
	function vfd_get_travel_page_id( ?string $lang = null ): int {
		return Vfd_Travel_Page::page_id( $lang ?? Vfd_Lang::current() );
	}
}
