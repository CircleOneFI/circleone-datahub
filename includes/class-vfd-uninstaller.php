<?php

/**
 * Plugin data removal on uninstall: DataHub-kohteet in every language, the
 * images the plugin downloaded, options, cron events and transients.
 * Käsin lisätyt kohteet and kategoriat stay, since they are editors' work;
 * the kategoriat keep their key, so installing again finds them.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Uninstaller {

	public const OPTIONS = array(
		Vfd_Settings::OPTION,
		Vfd_Sync::STATE_OPTION,
		Vfd_Sync::LAST_SYNC_OPTION,
		Vfd_Sync::FAILING_OPTION,
		Vfd_Sync::LOCK_OPTION,
		Vfd_Travel_Page::VERSIONS_OPTION,
		Vfd_Categories::OPTION,
		Vfd_Upgrade::OPTION,
		'vfd_configured_at',
		...Vfd_Upgrade::OLD_OPTIONS, // a site that never loaded 0.9.0 with ACF Pro active still has them
	);

	/** @return array{posts: int, images: int} */
	public static function run(): array {
		Vfd_Sync::deactivate();
		Vfd_Store::$writing = true;

		$posts = 0;
		foreach ( Vfd_Store::all_datahub_posts() as $post_id ) {
			if ( wp_delete_post( $post_id, true ) ) {
				++$posts;
			}
		}

		// Images of the deleted kohteet; one an editor put on a käsin lisätty kohde stays.
		$images = 0;
		$in_use = Vfd_Images::used_ids();
		foreach ( Vfd_Images::all_ours() as $attachment_id ) {
			if ( ! isset( $in_use[ $attachment_id ] ) && Vfd_Images::delete( $attachment_id ) ) {
				++$images;
			}
		}

		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}
		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->options ) ) {
			$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_vfd\\_%' OR option_name LIKE '\\_transient\\_timeout\\_vfd\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		Vfd_Store::$writing = false;
		return array(
			'posts'  => $posts,
			'images' => $images,
		);
	}
}
