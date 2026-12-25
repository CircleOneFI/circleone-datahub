<?php

/**
 * Changes to stored data when the plugin is updated. WordPress runs no
 * activation hook on an update, so the stored version is compared on init.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Upgrade {

	/** Version of the stored data. 1: kohteet have no page of their own (0.9.0, ADR-0005). */
	public const VERSION = 1;

	public const OPTION = 'vfd_db_version';

	/** Options of versions before 0.9.0: the paths of the matkailusivu and the pending rewrite flush. */
	public const OLD_OPTIONS = array( 'vfd_travel_paths', 'vfd_flush_rewrite' );

	public static function run(): void {
		$stored = (int) get_option( self::OPTION, 0 );
		if ( $stored >= self::VERSION ) {
			return;
		}
		if ( $stored < 1 ) {
			self::no_own_pages();
		}
		update_option( self::OPTION, self::VERSION, true );
	}

	/**
	 * Until 0.8.2 a kohde was a child of the matkailusivu with an address
	 * under it (ADR-0003). The parents are cleared with one statement, not
	 * with wp_update_post(): this runs in whatever request comes first, and a
	 * visitor's request would filter the content of every kohde as that
	 * visitor's. The rewrite rules are deleted, so WordPress builds them
	 * again on the next request, after every plugin registered its own.
	 */
	private static function no_own_pages(): void {
		global $wpdb;
		$children = array_filter( Vfd_Store::query( array() ), static fn( $id ) => (int) get_post( $id )->post_parent !== 0 );
		if ( $children ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_parent = 0 WHERE post_type = %s AND post_parent <> 0", Vfd_Store::POST_TYPE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			array_map( 'clean_post_cache', $children );
		}
		foreach ( self::OLD_OPTIONS as $option ) {
			delete_option( $option );
		}
		$settings = get_option( Vfd_Settings::OPTION );
		if ( is_array( $settings ) && array_key_exists( 'tree_enabled', $settings ) ) {
			unset( $settings['tree_enabled'] );
			update_option( Vfd_Settings::OPTION, $settings, false );
		}
		delete_option( 'rewrite_rules' );
	}
}
