<?php
/**
 * Fixtures from real DataHub responses (fetched 2026-11-02): the five
 * products of Säkylä (cityCode 783) and Harjureitti, whose postal code
 * belongs to Huittinen (102).
 */

declare(strict_types=1);

const SUP     = '2035f433-1e6c-4a61-9350-6654f25aaba4'; // experience, fi + en, duration 1 h, 1-8 persons
const METSO   = '2d0f8081-237c-46cd-9244-de58bf6b7682'; // accommodation, fi + en, webshop
const FISHING = '6c5d74e6-7838-4c87-9622-4ee7163505f9'; // experience, en + fi, cover photo second
const COTTAGE = 'c6900dcc-0ae7-436b-9dc7-18c086a118b2'; // accommodation, en only, video
const CHURCH  = 'ef77d7bb-4deb-457c-9b41-255d845f48b4'; // attraction, fi only, accessible
const HARJU   = '98fe6ef7-57df-43ba-ba54-94792e524129'; // attraction, Huittinen

/** @return array[] */
function sakyla_products(): array {
	static $products = null;
	$products      ??= json_decode( (string) file_get_contents( __DIR__ . '/fixtures/sakyla-783.json' ), true );
	return $products;
}

function harjureitti(): array {
	return json_decode( (string) file_get_contents( __DIR__ . '/fixtures/harjureitti.json' ), true );
}

function fixture( string $id ): array {
	foreach ( array_merge( sakyla_products(), array( harjureitti() ) ) as $p ) {
		if ( $p['id'] === $id ) {
			return $p;
		}
	}
	throw new RuntimeException( 'No fixture ' . $id );
}

/** A product changed in DataHub now: a new name in one language. */
function renamed( array $product, string $lang, string $name ): array {
	foreach ( $product['productInformations'] as &$info ) {
		if ( $info['language'] === $lang ) {
			$info['name'] = $name;
		}
	}
	$product['updatedAt'] = gmdate( 'Y-m-d\TH:i:s+00:00', time() + 60 );
	return $product;
}

function an_event(): array {
	$event                                   = fixture( CHURCH );
	$event['id']                             = '11111111-2222-3333-4444-555555555555';
	$event['type']                           = 'event';
	$event['productInformations'][0]['name'] = 'Kirkkokonsertti';
	return $event;
}

/* ------------------------------------------------------------ site helpers */

/** @return WP_Post[] Kohteet of a language (default: every language), any status but trash. */
function kohteet( ?string $lang = null, array $statuses = array( 'publish', 'draft', 'pending', 'private', 'future' ) ): array {
	$out = array();
	foreach ( $GLOBALS['wpt']['posts'] as $p ) {
		if ( $p->post_type === Vfd_Store::POST_TYPE && in_array( $p->post_status, $statuses, true ) && ( $lang === null || Vfd_Lang::of_post( $p->ID ) === $lang ) ) {
			$out[] = $p;
		}
	}
	return $out;
}

/** @return string[] Sorted titles of kohteet. */
function titles( array $posts ): array {
	$t = array_map( static fn( $p ) => $p->post_title, $posts );
	sort( $t );
	return $t;
}

function kohde( string $datahub_id, string $lang = 'fi' ): ?WP_Post {
	$id = Vfd_Store::group( $datahub_id )[ $lang ] ?? 0;
	return $id ? get_post( $id ) : null;
}

function field( WP_Post|int $post, string $name ): mixed {
	return Vfd_Fields::get( is_object( $post ) ? $post->ID : $post, $name );
}

/** A käsin lisätty kohde as an editor would save it. */
function manual_kohde( string $title, string $lang = 'fi', array $fields = array(), string $content = '<!-- wp:paragraph --><p>Kuvaus</p><!-- /wp:paragraph -->' ): int {
	$id = wp_insert_post(
		array(
			'post_type'    => Vfd_Store::POST_TYPE,
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => $content,
		)
	);
	pll_set_post_language( $id, $lang );
	update_field( Vfd_Fields::key( Vfd_Fields::SOURCE ), Vfd_Source::Manual->value, $id );
	foreach ( $fields as $name => $value ) {
		update_field( Vfd_Fields::key( $name ), $value, $id );
	}
	return $id;
}

/** Polylang's media translation on: every image has a language and may have language versions. */
function media_languages_on(): void {
	$GLOBALS['wpt']['pll']['media'] = true;
}

/** An image an editor uploaded, with language versions in the given other languages. @return array<string, int> lang => attachment id */
function an_image( string $file, string $lang = 'fi', array $versions = array() ): array {
	$id = wp_insert_post(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'inherit',
			'post_title'  => $file,
		)
	);
	update_post_meta( $id, '_wp_attached_file', '2026/12/' . $file );
	pll_set_post_language( $id, $lang );
	$out = array( $lang => $id );
	foreach ( $versions as $other ) {
		$out[ $other ] = PLL()->model->post->create_media_translation( $id, $other );
	}
	return $out;
}

/** @return array<string, int> lang => attachment id of the language versions of an image. */
function image_versions( int $attachment_id ): array {
	$versions = pll_get_post_translations( $attachment_id );
	ksort( $versions );
	return $versions;
}

/** @return int[] Every attachment in the media library. */
function library(): array {
	return array_map(
		'intval',
		get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'lang'           => '',
			)
		)
	);
}

/** A page of the site in one language. */
function a_page( string $title, string $lang = 'fi', string $status = 'publish' ): int {
	$id = wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_status' => $status,
			'post_title'  => $title,
		)
	);
	pll_set_post_language( $id, $lang );
	return $id;
}

/**
 * A published page with a language version per title, linked with Polylang.
 *
 * @param array<string, string> $titles lang => title
 * @return array<string, int> lang => page id
 */
function page_versions( array $titles ): array {
	$pages = array();
	foreach ( $titles as $lang => $title ) {
		$pages[ $lang ] = a_page( $title, $lang );
	}
	pll_save_post_translations( $pages );
	return $pages;
}

/** What a column of the list of kohteet prints for a kohde. */
function column_of( string $column, WP_Post|int $post ): string {
	ob_start();
	Vfd_Editor::column_value( $column, is_object( $post ) ? $post->ID : $post );
	return (string) ob_get_clean();
}

/** Kulttuuri ja vapaa-aika > Matkailu in fi, en and uk, set as the matkailusivu. */
function travel_pages(): array {
	$pages = array();
	$names = array(
		'fi' => array( 'Kulttuuri ja vapaa-aika', 'Matkailu' ),
		'en' => array( 'Culture and leisure', 'Tourism' ),
		'uk' => array( 'Kultura', 'Turyzm' ),
	);
	foreach ( $names as $lang => [$section, $travel] ) {
		$s = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => $section,
			)
		);
		$t = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => $travel,
				'post_parent' => $s,
			)
		);
		pll_set_post_language( $s, $lang );
		pll_set_post_language( $t, $lang );
		$pages[ $lang ] = array(
			'section' => $s,
			'travel'  => $t,
		);
	}
	pll_save_post_translations( array_map( static fn( $p ) => $p['section'], $pages ) );
	pll_save_post_translations( array_map( static fn( $p ) => $p['travel'], $pages ) );
	Vfd_Settings::update( array( 'travel_page' => $pages['fi']['travel'] ) );
	Vfd_Travel_Page::repin(); // as the settings form does
	return $pages;
}

/** Log a user of a WordPress role in for the rest of the test. Returns the user id. */
function log_in( string $role ): int {
	static $next                      = 100;
	$caps                             = array(
		'contributor' => array( 'edit_posts' ),
		'author'      => array( 'edit_posts', 'edit_published_posts', 'publish_posts' ),
		'editor'      => array( 'edit_posts', 'edit_published_posts', 'publish_posts', 'edit_others_posts', 'edit_private_posts' ),
	);
	$GLOBALS['wpt']['user']           = array(
		'id'   => ++$next,
		'caps' => $caps[ $role ],
	);
	$GLOBALS['wpt']['users'][ $next ] = $caps[ $role ];
	return $next;
}

/** No user from here on: cron, or WP-CLI without --user. */
function log_out(): void {
	$GLOBALS['wpt']['user'] = null;
}

/**
 * Cron publishes a scheduled post, as wp_publish_post() does from the
 * publish_future_post event: no user, then the save hooks.
 */
function cron_publishes( int $post_id ): void {
	log_out();
	$publish = static function ( int $id ): void {
		$GLOBALS['wpt']['posts'][ $id ]->post_status = 'publish';
		do_action( 'save_post_' . get_post_type( $id ), $id, get_post( $id ), true );
		do_action( 'save_post', $id, get_post( $id ), true );
	};
	add_action( 'publish_future_post', $publish );
	do_action( 'publish_future_post', $post_id );
	remove_action( 'publish_future_post', $publish );
}

/** Make a user the author of a post, as when they wrote it. */
function written_by( int $post_id, int $user_id, ?string $status = null ): void {
	$GLOBALS['wpt']['posts'][ $post_id ]->post_author = $user_id;
	if ( $status !== null ) {
		$GLOBALS['wpt']['posts'][ $post_id ]->post_status = $status;
	}
}

/**
 * The editor saves a kohde in wp-admin with some fields changed, in WordPress's
 * order: core writes the post and fires save_post_{$post_type}, then save_post,
 * where ACF writes the form's fields at priority 10 (ACF_Form_Post::save_post()).
 */
function editor_saves( int $post_id, array $fields = array(), array $post = array() ): void {
	if ( $post ) {
		wp_update_post( array( 'ID' => $post_id ) + $post );
	}
	$acf_form = static function ( int $id ) use ( $post_id, $fields ): void {
		if ( $id !== $post_id ) {
			return;
		}
		foreach ( $fields as $name => $value ) {
			update_field( Vfd_Fields::key( $name ), $value, $post_id );
		}
	};
	add_action( 'save_post', $acf_form, 10 );
	do_action( 'save_post_' . get_post_type( $post_id ), $post_id, get_post( $post_id ), true );
	do_action( 'save_post', $post_id, get_post( $post_id ), true );
	remove_action( 'save_post', $acf_form, 10 );
}
