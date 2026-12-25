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
	 * Published, non-hidden kohteet of a language, alphabetically, for a
	 * theme that lists them itself.
	 *
	 * @param string|null $lang Polylang language slug, default the current language.
	 * @return WP_Post[]
	 */
	function vfd_get_travel_products( ?string $lang = null ): array {
		return Vfd_Travel_Page::products( $lang );
	}
}

if ( ! function_exists( 'vfd_product_anchor' ) ) {
	/**
	 * The id of the card of a kohde on the matkailusivu, "kohde-<slug>". The
	 * theme prints it as the id attribute of the card, and a link to a kohde
	 * without a kohteen sivu ends in the same value.
	 */
	function vfd_product_anchor( int $kohde_id ): string {
		return Vfd_Page::anchor( $kohde_id );
	}
}

if ( ! function_exists( 'vfd_get_travel_page_id' ) ) {
	/** Matkailusivu of a language (default: current), 0 when none is set. */
	function vfd_get_travel_page_id( ?string $lang = null ): int {
		return Vfd_Travel_Page::page_id( $lang ?? Vfd_Lang::current() );
	}
}
