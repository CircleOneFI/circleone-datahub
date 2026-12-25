<?php

/**
 * Kohteet as posts of one public post type (ADR-0001), one post per language
 * version linked with Polylang (ADR-0002). A kohde has no page of its own:
 * see Vfd_Page (ADR-0005).
 *
 * A DataHub-kohde is found by its DataHub product id in the `vfd_datahub_id`
 * field of any of its language versions. The store writes DataHub-kentät
 * only; paikalliset kentät (kategoriat, piilota sivustolta, kohteen sivu, lisätietoa) and
 * the publication status of existing posts belong to the editor, with two
 * exceptions the editor asked for: a poistunut kohde is moved to draft (and
 * back when it returns), and piilotus drafts every language version.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Store {

	public const POST_TYPE = 'vfd_product';
	public const TAXONOMY  = 'vfd_category';

	/** Run id of the last full or incremental run that saw the product. */
	public const META_RUN = '_vfd_run';
	/** Time the full sync found the product gone from DataHub (poistunut kohde). */
	public const META_DEPARTED = '_vfd_departed';
	/** Status a post had before it was marked poistunut, restored when it returns. */
	public const META_DEPARTED_FROM = '_vfd_departed_from';
	/** Status a post had before piilotus drafted it. */
	public const META_HIDDEN_FROM = '_vfd_hidden_from';
	/** Hash of the product data the post was last written from. */
	public const META_HASH = '_vfd_hash';
	/** Machine translation record: source language, per field source hashes, time. */
	public const META_MT = '_vfd_mt';
	/** Public flag for templates: the text of this version is machine translated. */
	public const META_MACHINE_TRANSLATED = 'vfd_machine_translated';

	/** Statuses a kohde can have, trash included. */
	public const ALL_STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' );

	/** True while the plugin itself writes posts, so save hooks stay out of the way. */
	public static bool $writing = false;

	/* ------------------------------------------------------------ registration */

	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'               => __( 'Kohteet', 'circleone-datahub' ),
					'singular_name'      => __( 'Kohde', 'circleone-datahub' ),
					'add_new'            => __( 'Lisää kohde', 'circleone-datahub' ),
					'add_new_item'       => __( 'Lisää uusi kohde', 'circleone-datahub' ),
					'edit_item'          => __( 'Muokkaa kohdetta', 'circleone-datahub' ),
					'new_item'           => __( 'Uusi kohde', 'circleone-datahub' ),
					'view_item'          => __( 'Näytä kohde', 'circleone-datahub' ),
					'search_items'       => __( 'Hae kohteita', 'circleone-datahub' ),
					'not_found'          => __( 'Kohteita ei löytynyt', 'circleone-datahub' ),
					'not_found_in_trash' => __( 'Roskakorissa ei ole kohteita', 'circleone-datahub' ),
					'all_items'          => __( 'Kaikki kohteet', 'circleone-datahub' ),
					'menu_name'          => __( 'Matkailukohteet', 'circleone-datahub' ),
				),
				// Public and viewable although a kohde has no page of its own (ADR-0005): GenerateBlocks
				// offers only viewable post types to its query block and reads meta only of their posts.
				'public'          => true,
				'has_archive'     => false,
				'hierarchical'    => false,
				'show_in_rest'    => true,
				'rest_base'       => 'vfd-products',
				'menu_icon'       => 'dashicons-location-alt',
				'menu_position'   => 21,
				'supports'        => array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'rewrite'         => false, // a kohde has no page of its own: Vfd_Page gives its links and redirects its own address (ADR-0005)
				'query_var'       => self::POST_TYPE,
			)
		);

		register_taxonomy(
			self::TAXONOMY,
			array( self::POST_TYPE ),
			array(
				'labels'             => array(
					'name'          => __( 'Kategoriat', 'circleone-datahub' ),
					'singular_name' => __( 'Kategoria', 'circleone-datahub' ),
					'add_new_item'  => __( 'Lisää kategoria', 'circleone-datahub' ),
					'edit_item'     => __( 'Muokkaa kategoriaa', 'circleone-datahub' ),
					'search_items'  => __( 'Hae kategorioita', 'circleone-datahub' ),
					'all_items'     => __( 'Kaikki kategoriat', 'circleone-datahub' ),
					'menu_name'     => __( 'Kategoriat', 'circleone-datahub' ),
				),
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_rest'       => true,
				'show_admin_column'  => true,
				'hierarchical'       => true, // checkbox UI: a kohde has many kategoriat
				'rewrite'            => false,
				'query_var'          => false,
			)
		);

		foreach ( array( Vfd_Fields::SOURCE, Vfd_Fields::DATAHUB_ID, self::META_MACHINE_TRANSLATED ) as $key ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => array( self::class, 'may_write_meta' ),
				)
			);
		}
		add_filter( 'map_meta_cap', array( self::class, 'guard_custom_fields' ), 10, 4 );
	}

	/**
	 * WordPress's own custom field editing (the Custom Fields box, its Ajax
	 * and XML-RPC) never writes a field of a kohde: ACF saves them with its
	 * own checks, and the sync reads them. ACF Pro 6.8.11 and later deny the
	 * same for any ACF field; this does not depend on the ACF version. The
	 * registered keys keep their own auth_callback.
	 *
	 * A revision or autosave of a kohde counts as the kohde, because
	 * add_post_meta() and update_post_meta() write a revision's meta to its
	 * post. WordPress checks the revision's own type, so there the registered
	 * keys' auth_callback would not run: every vfd_ key is refused.
	 *
	 * @param string[] $caps
	 * @return string[]
	 */
	public static function guard_custom_fields( mixed $caps, mixed $cap, mixed $user_id, mixed $args ): mixed {
		if ( ! is_array( $caps ) || ! in_array( $cap, array( 'add_post_meta', 'edit_post_meta', 'delete_post_meta' ), true ) || ! is_array( $args ) || ! isset( $args[0], $args[1] ) || ! is_string( $args[1] ) || ! str_starts_with( $args[1], 'vfd_' ) ) {
			return $caps;
		}
		$parent  = wp_is_post_revision( (int) $args[0] );
		$post_id = $parent ? (int) $parent : (int) $args[0];
		if ( get_post_type( $post_id ) !== self::POST_TYPE || ( ! $parent && registered_meta_key_exists( 'post', $args[1], self::POST_TYPE ) ) ) {
			return $caps;
		}
		$caps[] = 'do_not_allow';
		return $caps;
	}

	/**
	 * REST and the Custom Fields box: the DataHub-id, the source and the
	 * konekäännös flag decide what the sync writes as the site, so only a
	 * toimittaja changes them. WordPress checks edit_post as well.
	 */
	public static function may_write_meta( mixed $allowed, mixed $meta_key = '', mixed $post_id = 0, mixed $user_id = 0 ): bool {
		return (int) $user_id > 0 && self::may_set_identity( (int) $user_id );
	}

	/**
	 * Whether a user may decide which DataHub product a kohde is (its
	 * DataHub-id and source): a toimittaja, or the site itself (user 0: the
	 * sync, cron and WP-CLI without --user).
	 */
	public static function may_set_identity( int $user_id ): bool {
		return ! $user_id || user_can( $user_id, 'edit_others_posts' );
	}

	/** Polylang: kohteet and kategoriat are translatable. */
	public static function polylang_post_types( array $types, bool $is_settings = false ): array {
		$types[ self::POST_TYPE ] = self::POST_TYPE;
		return $types;
	}

	public static function polylang_taxonomies( array $taxonomies, bool $is_settings = false ): array {
		$taxonomies[ self::TAXONOMY ] = self::TAXONOMY;
		return $taxonomies;
	}

	/* ------------------------------------------------------------ lookup */

	/** @return int[] */
	public static function query( array $args ): array {
		$ids = array_map(
			'intval',
			get_posts(
				array_merge(
					array(
						'post_type'        => self::POST_TYPE,
						'post_status'      => self::ALL_STATUSES,
						'posts_per_page'   => -1,
						'fields'           => 'ids',
						'lang'             => '',
						'suppress_filters' => false,
						'orderby'          => 'ID',
						'order'            => 'ASC',
					),
					$args
				)
			)
		);
		if ( isset( $args['meta_key'], $args['meta_value'] ) ) {
			// MySQL matches a meta key whatever its case (and accents): "VFD_DATAHUB_ID" from the Custom Fields box is not the field.
			$wanted = strtolower( trim( (string) $args['meta_value'] ) );
			$ids    = array_values( array_filter( $ids, static fn( $id ) => strtolower( trim( (string) get_post_meta( $id, (string) $args['meta_key'], true ) ) ) === $wanted ) );
		}
		return $ids;
	}

	/**
	 * Language versions of a DataHub product, trashed ones included.
	 *
	 * Only kohteet that carry the product id themselves are versions, and once
	 * the sync has written any of them (the protected run meta), only those.
	 * Any user who may edit a post can link it to others with Polylang or type
	 * an id into its field, and the sync writes to the group as the site.
	 * Polylang links therefore never add a version, and a kohde that only
	 * claims the id takes no trashed or missing version's place. Before the
	 * first import a käsin lisätty kohde with the id is adopted.
	 *
	 * @return array<string, int> lang => post id
	 */
	public static function group( string $datahub_id ): array {
		$datahub_id = strtolower( trim( $datahub_id ) );
		if ( $datahub_id === '' ) {
			return array();
		}
		$posts  = self::query(
			array(
				'meta_key'   => Vfd_Fields::DATAHUB_ID,
				'meta_value' => $datahub_id,
			)
		);
		$synced = array_filter( $posts, static fn( $id ) => (string) get_post_meta( $id, self::META_RUN, true ) !== '' );
		$group  = array();
		foreach ( $synced ?: $posts as $post_id ) {
			$lang = Vfd_Lang::of_post( $post_id );
			if ( ! isset( $group[ $lang ] ) || ( get_post_status( $group[ $lang ] ) === 'trash' && get_post_status( $post_id ) !== 'trash' ) ) {
				$group[ $lang ] = $post_id;
			}
		}
		return $group;
	}

	/** Language versions of any kohde. @return array<string, int> */
	public static function versions( int $post_id ): array {
		return array_filter( Vfd_Lang::translations( $post_id ), static fn( $id ) => get_post_type( $id ) === self::POST_TYPE );
	}

	/**
	 * The language versions an editor's save of a kohde may write to. Any
	 * user who may edit the saved post can put another user's post in its
	 * Polylang group, and the save runs with the saving user's rights, so the
	 * group alone is not enough. A DataHub-kohde's versions are its group().
	 * A käsin lisätty kohde's versions are käsin lisätyt kohteet of the same
	 * author, its source and the versions translated from that source. A
	 * version another user added by hand is left alone.
	 *
	 * @return array<string, int> lang => post id
	 */
	public static function own_versions( int $post_id ): array {
		$versions = self::versions( $post_id );
		if ( Vfd_Source::of_post( $post_id ) === Vfd_Source::Datahub ) {
			$group = self::group( (string) get_post_meta( $post_id, Vfd_Fields::DATAHUB_ID, true ) );
			return in_array( $post_id, $group, true ) ? $group : array( Vfd_Lang::of_post( $post_id ) => $post_id );
		}
		$author = (int) get_post( $post_id )->post_author;
		$source = self::mt_source( $post_id ) ?: $post_id;
		return array_filter(
			$versions,
			static fn( $id ) => $id === $post_id || ( Vfd_Source::of_post( $id ) === Vfd_Source::Manual && ( $id === $source || self::mt_source( $id ) === $source || (int) get_post( $id )->post_author === $author ) )
		);
	}

	/** The käsin lisätty kohde a version was machine translated from, 0 when none. */
	private static function mt_source( int $post_id ): int {
		$mt = get_post_meta( $post_id, self::META_MT, true );
		return is_array( $mt ) ? (int) ( $mt['source_id'] ?? 0 ) : 0;
	}

	/** The version the others copy shared fields from: default language first. */
	public static function primary( array $group ): int {
		$alive   = array_filter( $group, static fn( $id ) => get_post_status( $id ) !== 'trash' );
		$default = Vfd_Lang::default_language();
		if ( isset( $alive[ $default ] ) ) {
			return (int) $alive[ $default ];
		}
		foreach ( Vfd_Lang::site_languages() as $lang ) {
			if ( isset( $alive[ $lang ] ) ) {
				return (int) $alive[ $lang ];
			}
		}
		return (int) ( reset( $alive ) ?: 0 );
	}

	public static function is_hidden( int $post_id ): bool {
		return (bool) Vfd_Fields::get( $post_id, Vfd_Fields::HIDE );
	}

	public static function is_departed( int $post_id ): bool {
		return (bool) get_post_meta( $post_id, self::META_DEPARTED, true );
	}

	/* ------------------------------------------------------------ DataHub upsert */

	/**
	 * Create or update the language versions of a DataHub product.
	 *
	 * Every site language the product has a DataHub text in gets a post with
	 * that text. Other languages are left to machine translation (see
	 * Vfd_Sync::missing_languages()); existing versions of those languages get
	 * the shared DataHub-kentät now and their text from the translation step.
	 *
	 * @return array{posts: array<string, int>}
	 */
	public static function upsert( array $product, string $run ): array {
		$datahub_id = strtolower( (string) ( $product['id'] ?? '' ) );
		if ( $datahub_id === '' ) {
			return array( 'posts' => array() );
		}
		$site  = Vfd_Lang::site_languages();
		$texts = Vfd_Fields::text_languages( $product );
		$plan  = array(); // site language => DataHub text language
		if ( ! Vfd_Lang::is_multilingual() ) {
			$lang = $site[0];
			$from = in_array( $lang, $texts, true ) ? $lang : ( self::first_of( array( 'fi', 'en' ), $texts ) ?? ( $texts[0] ?? '' ) );
			if ( $from !== '' ) {
				$plan[ $lang ] = $from;
			}
		} else {
			foreach ( $site as $lang ) {
				if ( in_array( $lang, $texts, true ) ) {
					$plan[ $lang ] = $lang;
				}
			}
		}

		self::$writing = true;
		try {
			$group = self::group( $datahub_id );

			foreach ( $plan as $lang => $text_lang ) {
				$post_id = (int) ( $group[ $lang ] ?? 0 );
				if ( $post_id && get_post_status( $post_id ) === 'trash' ) {
					continue; // a kohde in the trash stays there
				}
				$info    = (array) Vfd_Fields::info( $product, $text_lang );
				$title   = Vfd_Fields::text( $info['name'] ?? '' );
				$content = self::paragraphs( (string) ( $info['description'] ?? '' ) );
				$hash    = md5( wp_json_encode( $product ) . '|' . Vfd_Fields::MAPPING_VERSION . '|' . $lang . '|' . $text_lang );

				if ( ! $post_id ) {
					$post_id = self::create_version( $group, $lang, $title, $content );
					if ( ! $post_id ) {
						continue;
					}
					$group[ $lang ] = $post_id;
				} elseif ( get_post_meta( $post_id, self::META_HASH, true ) !== $hash || Vfd_Source::of_post( $post_id ) !== Vfd_Source::Datahub ) {
					wp_update_post(
						array(
							'ID'           => $post_id,
							'post_title'   => $title,
							'post_content' => $content,
						)
					);
				}
				if ( get_post_meta( $post_id, self::META_HASH, true ) !== $hash || Vfd_Source::of_post( $post_id ) !== Vfd_Source::Datahub ) {
					Vfd_Fields::save( $post_id, Vfd_Fields::from_product( $product, $lang ) );
					update_post_meta( $post_id, Vfd_Fields::RAW_META, wp_slash( wp_json_encode( $product ) ) );
					update_post_meta( $post_id, self::META_HASH, $hash );
				}
				delete_post_meta( $post_id, self::META_MT );
				delete_post_meta( $post_id, self::META_MACHINE_TRANSLATED );
				self::mark_datahub( $post_id, $datahub_id, $run );
			}

			// Versions without a DataHub text: shared fields now, text from the translation step.
			foreach ( $group as $lang => $post_id ) {
				if ( isset( $plan[ $lang ] ) || get_post_status( $post_id ) === 'trash' ) {
					continue;
				}
				$hash = md5( wp_json_encode( $product ) . '|' . Vfd_Fields::MAPPING_VERSION . '|' . $lang . '|shared' );
				if ( get_post_meta( $post_id, self::META_HASH, true ) !== $hash ) {
					Vfd_Fields::save( $post_id, Vfd_Fields::from_product( $product, $lang ) );
					update_post_meta( $post_id, Vfd_Fields::RAW_META, wp_slash( wp_json_encode( $product ) ) );
					update_post_meta( $post_id, self::META_HASH, $hash );
				}
				self::mark_datahub( $post_id, $datahub_id, $run );
			}

			Vfd_Lang::link( $group );
		} finally {
			self::$writing = false;
		}

		return array( 'posts' => $group );
	}

	private static function first_of( array $wanted, array $available ): ?string {
		foreach ( $wanted as $lang ) {
			if ( in_array( $lang, $available, true ) ) {
				return $lang;
			}
		}
		return null;
	}

	/**
	 * A new language version of a kohde: status from the primary version,
	 * paikalliset kentät and kategoriat copied from it.
	 *
	 * @param array<string, int> $group existing versions, lang => post id
	 */
	public static function create_version( array $group, string $lang, string $title, string $content, string $slug = '', ?int $author = null ): int {
		$primary = self::primary( $group );
		$post_id = self::insert( $lang, $title, $content, self::new_status( $primary, $primary && self::is_hidden( $primary ) ), $slug, $author );
		if ( ! $post_id ) {
			return 0;
		}
		Vfd_Lang::set_post_language( $post_id, $lang );
		$slug = $slug !== '' ? $slug : sanitize_title( $title );
		if ( Vfd_Lang::is_multilingual() && $slug !== '' && get_post( $post_id )->post_name !== $slug ) {
			// Polylang Pro decides whether a slug may be shared by languages only once the post has its language.
			wp_update_post(
				array(
					'ID'        => $post_id,
					'post_name' => $slug,
				)
			);
		}
		if ( $primary ) {
			self::copy_local( $primary, $post_id );
			// Kuvat are shared by every language version, each using the media library row of its language.
			$thumb = (int) get_post_thumbnail_id( $primary );
			if ( $thumb ) {
				set_post_thumbnail( $post_id, Vfd_Images::in_language( $thumb, $lang, $post_id ) );
			}
			update_field( Vfd_Fields::key( Vfd_Fields::GALLERY ), Vfd_Images::all_in_language( Vfd_Fields::get( $primary, Vfd_Fields::GALLERY ), $lang, $post_id ), $post_id );
		}
		return $post_id;
	}

	/**
	 * Copy the kielestä riippumattomat kentät of a käsin lisätty kohde
	 * (contact details, links, images, ...) from one version to another.
	 */
	public static function copy_shared( int $from, int $to ): void {
		$lang = Vfd_Lang::of_post( $to );
		foreach ( Vfd_Fields::DATAHUB_FIELDS as $name ) {
			if ( ! in_array( $name, Vfd_Fields::LANGUAGE_FIELDS, true ) ) {
				$value = Vfd_Fields::get( $from, $name );
				update_field( Vfd_Fields::key( $name ), $name === Vfd_Fields::GALLERY ? Vfd_Images::all_in_language( $value, $lang ) : $value, $to );
			}
		}
		foreach ( Vfd_Fields::LANGUAGE_FIELDS as $name ) {
			if ( ! Vfd_Fields::get( $to, $name ) ) {
				update_field( Vfd_Fields::key( $name ), Vfd_Fields::get( $from, $name ), $to );
			}
		}
		$thumb = (int) get_post_thumbnail_id( $from );
		if ( $thumb ) {
			set_post_thumbnail( $to, Vfd_Images::in_language( $thumb, $lang ) );
		} else {
			delete_post_thumbnail( $to );
		}
	}

	/** Status of a new language version: the primary's, unless piilotus or a missing primary decides. */
	private static function new_status( int $primary, bool $hidden ): string {
		if ( $hidden ) {
			return 'draft';
		}
		if ( $primary && ! self::is_departed( $primary ) ) {
			$status = (string) get_post_status( $primary );
			return in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ? $status : 'publish';
		}
		return 'publish'; // uusi DataHub-kohde julkaistaan heti
	}

	/**
	 * Insert a kohde post without running the editor's save hooks.
	 *
	 * @param string $slug Slug to use instead of one from the title. Machine
	 *                     translated versions reuse the source version's slug, which
	 *                     is the id of the card of the kohde (Vfd_Page::anchor()), so
	 *                     Ukrainian links stay readable; Polylang Pro allows the
	 *                     same slug in different languages, otherwise WordPress
	 *                     adds a number.
	 */
	/**
	 * @param string   $lang   Not used since 0.9.0 (it chose the matkailusivu the kohde sat
	 *                         under). Kept because the method is public and import scripts
	 *                         outside the plugin call it; the caller sets the language.
	 * @param int|null $author null = WordPress's default, the current user (none in the sync)
	 */
	public static function insert( string $lang, string $title, string $content, string $status, string $slug = '', ?int $author = null ): int {
		$post = array(
			'post_type'    => self::POST_TYPE,
			'post_status'  => $status,
			'post_title'   => $title,
			'post_content' => $content,
			'post_name'    => $slug !== '' ? $slug : sanitize_title( $title ),
		);
		if ( null !== $author ) {
			$post['post_author'] = $author;
		}
		$post_id = wp_insert_post( $post, true );
		return is_wp_error( $post_id ) ? 0 : (int) $post_id;
	}

	/**
	 * Record that the run saw this DataHub product, and bring a poistunut
	 * kohde back unless it is piilotettu.
	 */
	public static function mark_datahub( int $post_id, string $datahub_id, string $run ): void {
		if ( Vfd_Source::of_post( $post_id ) !== Vfd_Source::Datahub ) {
			update_field( Vfd_Fields::key( Vfd_Fields::SOURCE ), Vfd_Source::Datahub->value, $post_id );
		}
		if ( (string) get_post_meta( $post_id, Vfd_Fields::DATAHUB_ID, true ) !== $datahub_id ) {
			update_field( Vfd_Fields::key( Vfd_Fields::DATAHUB_ID ), $datahub_id, $post_id );
		}
		update_post_meta( $post_id, self::META_RUN, $run );
		if ( self::is_departed( $post_id ) ) {
			$from = (string) get_post_meta( $post_id, self::META_DEPARTED_FROM, true );
			delete_post_meta( $post_id, self::META_DEPARTED );
			delete_post_meta( $post_id, self::META_DEPARTED_FROM );
			$from = in_array( $from, array( 'publish', 'private', 'pending', 'draft' ), true ) ? $from : 'publish';
			if ( ! self::is_hidden( $post_id ) && get_post_status( $post_id ) === 'draft' && $from !== 'draft' ) {
				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => $from,
					)
				);
			}
		}
	}

	/** DataHub description (plain text, blank lines between paragraphs) as paragraph blocks. */
	public static function paragraphs( string $text ): string {
		$blocks = array();
		$text   = Vfd_Fields::without_controls( $text );
		foreach ( preg_split( '/\R\s*\R/u', trim( $text ) ) ?: array() as $paragraph ) {
			$paragraph = trim( $paragraph );
			if ( $paragraph !== '' ) {
				$blocks[] = "<!-- wp:paragraph -->\n<p>" . preg_replace( '/\R/u', '<br>', esc_html( $paragraph ) ) . "</p>\n<!-- /wp:paragraph -->";
			}
		}
		return implode( "\n\n", $blocks );
	}

	/* ------------------------------------------------------------ local fields */

	/** Copy paikalliset kentät and kategoriat from one version to another. */
	public static function copy_local( int $from, int $to ): void {
		foreach ( Vfd_Fields::LOCAL_FIELDS as $name ) {
			update_field( Vfd_Fields::key( $name ), Vfd_Fields::get( $from, $name ), $to );
		}
		$lang  = Vfd_Lang::of_post( $to );
		$terms = array();
		foreach ( (array) wp_get_object_terms( $from, self::TAXONOMY, array( 'fields' => 'ids' ) ) as $term_id ) {
			$translated = Vfd_Lang::term_in( (int) $term_id, $lang );
			if ( $translated ) {
				$terms[] = $translated;
			}
		}
		wp_set_object_terms( $to, $terms, self::TAXONOMY );
	}

	/**
	 * Everything that follows an editor's save of a kohde: a new kohde is a
	 * käsin lisätty kohde, the DataHub-id is normalised and reaches the
	 * language versions of a käsin lisätty kohde, paikalliset kentät and
	 * piilotus reach every language version, and a käsin lisätty kohde
	 * shares its kielestä riippumattomat kentät from the default language
	 * version.
	 */
	public static function after_editor_save( int $post_id ): void {
		if ( self::$writing || get_post_type( $post_id ) !== self::POST_TYPE || in_array( get_post_status( $post_id ), array( 'auto-draft', 'trash', 'inherit' ), true ) ) {
			return;
		}
		$actor         = self::actor( $post_id );
		self::$writing = true;
		try {
			$source = (string) get_post_meta( $post_id, Vfd_Fields::SOURCE, true );
			if ( $source === '' ) {
				update_field( Vfd_Fields::key( Vfd_Fields::SOURCE ), Vfd_Source::Manual->value, $post_id );
			}
			$id         = (string) get_post_meta( $post_id, Vfd_Fields::DATAHUB_ID, true );
			$datahub_id = strtolower( trim( $id ) );
			if ( $id !== $datahub_id ) {
				update_field( Vfd_Fields::key( Vfd_Fields::DATAHUB_ID ), $datahub_id, $post_id );
			}
			if ( $datahub_id !== '' && Vfd_Source::of_post( $post_id ) === Vfd_Source::Manual && self::may_set_identity( $actor ) ) {
				// group() takes only kohteet that carry the id, so a käsin lisätty kohde brings the versions its toimittaja may edit.
				foreach ( self::own_versions( $post_id ) as $id ) {
					if ( $id !== $post_id && self::may_edit( $id, $actor ) && get_post_status( $id ) !== 'trash' && Vfd_Source::of_post( $id ) === Vfd_Source::Manual ) {
						update_field( Vfd_Fields::key( Vfd_Fields::DATAHUB_ID ), $datahub_id, $id );
					}
				}
			}
			if ( Vfd_Source::of_post( $post_id ) === Vfd_Source::Manual && Vfd_Lang::of_post( $post_id ) === Vfd_Lang::default_language() ) {
				foreach ( self::own_versions( $post_id ) as $id ) {
					if ( $id !== $post_id && self::may_edit( $id, $actor ) ) {
						self::copy_shared( $post_id, $id );
					}
				}
			}
		} finally {
			self::$writing = false;
		}
		self::propagate_local( $post_id, $actor );
	}

	/**
	 * The user a save of a kohde acts for: the logged-in user, or the author
	 * of a scheduled version cron publishes (WordPress runs that save without
	 * a user). 0 is the site itself: the sync, cron and WP-CLI without --user.
	 */
	private static function actor( int $post_id ): int {
		if ( is_user_logged_in() ) {
			return get_current_user_id();
		}
		return doing_action( 'publish_future_post' ) ? (int) get_post( $post_id )->post_author : 0;
	}

	/** Whether a save acting for a user may write to a kohde. The site may. */
	private static function may_edit( int $post_id, int $actor ): bool {
		return ! $actor || user_can( $actor, 'edit_post', $post_id );
	}

	/** Whether a save acting for a user may make a kohde public again. */
	private static function may_publish( int $post_id, int $actor ): bool {
		return ! $actor || user_can( $actor, 'publish_post', $post_id );
	}

	/**
	 * After an editor saved a version: share its paikalliset kentät with the
	 * other versions and apply piilotus to all of them.
	 */
	public static function propagate_local( int $post_id, ?int $actor = null ): void {
		// The save reaches only the versions its user may edit; the saved one was checked by WordPress.
		$actor       ??= self::actor( $post_id );
		$versions      = array_filter( self::own_versions( $post_id ), static fn( $id ) => $id === $post_id || self::may_edit( $id, $actor ) );
		self::$writing = true;
		try {
			foreach ( $versions as $id ) {
				if ( $id !== $post_id ) {
					self::copy_local( $post_id, $id );
				}
			}
			self::apply_hidden( $versions, self::is_hidden( $post_id ), $actor );
		} finally {
			self::$writing = false;
		}
	}

	/** Piilotus drafts every version; lifting it restores what piilotus changed. */
	public static function apply_hidden( array $post_ids, bool $hidden, int $actor = 0 ): void {
		foreach ( $post_ids as $id ) {
			$status = (string) get_post_status( $id );
			if ( $status === 'trash' ) {
				continue;
			}
			if ( $hidden && in_array( $status, array( 'publish', 'future', 'private', 'pending' ), true ) ) {
				update_post_meta( $id, self::META_HIDDEN_FROM, $status );
				wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => 'draft',
					)
				);
			} elseif ( ! $hidden && (string) get_post_meta( $id, self::META_HIDDEN_FROM, true ) !== '' ) {
				$from = (string) get_post_meta( $id, self::META_HIDDEN_FROM, true );
				delete_post_meta( $id, self::META_HIDDEN_FROM );
				if ( $status === 'draft' && ! self::is_departed( $id ) ) {
					$restored = $from === 'future' ? 'publish' : $from;
					if ( $restored !== 'pending' && ! self::may_publish( $id, $actor ) ) {
						$restored = 'pending'; // as WordPress does when a user without that right publishes
					}
					wp_update_post(
						array(
							'ID'          => $id,
							'post_status' => $restored,
						)
					);
				}
			}
		}
	}

	/* ------------------------------------------------------------ poistuneet kohteet */

	/**
	 * Full sync: every DataHub-kohde the run did not see is a poistunut
	 * kohde. It is drafted and marked, never deleted.
	 *
	 * @return int Number of posts newly marked.
	 */
	public static function mark_departed_except( string $run ): int {
		$count = 0;
		foreach ( self::query(
			array(
				'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'meta_key'    => Vfd_Fields::SOURCE,
				'meta_value'  => Vfd_Source::Datahub->value,
			)
		) as $post_id ) {
			if ( (string) get_post_meta( $post_id, self::META_RUN, true ) !== $run && self::mark_departed( $post_id ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * How many DataHub-kohteet mark_departed_except() would make poistunut,
	 * counted by DataHub-id, and how many are not poistunut now.
	 *
	 * @return array{leaving: int, active: int}
	 */
	public static function departing( string $run ): array {
		$active  = array();
		$leaving = array();
		foreach ( self::query(
			array(
				'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'meta_key'    => Vfd_Fields::SOURCE,
				'meta_value'  => Vfd_Source::Datahub->value,
			)
		) as $post_id ) {
			if ( self::is_departed( $post_id ) ) {
				continue;
			}
			$id            = strtolower( (string) get_post_meta( $post_id, Vfd_Fields::DATAHUB_ID, true ) );
			$active[ $id ] = true;
			if ( (string) get_post_meta( $post_id, self::META_RUN, true ) !== $run ) {
				$leaving[ $id ] = true;
			}
		}
		return array(
			'leaving' => count( $leaving ),
			'active'  => count( $active ),
		);
	}

	/** @return bool True when the post was not already marked. */
	public static function mark_departed( int $post_id ): bool {
		if ( self::is_departed( $post_id ) || get_post_status( $post_id ) === 'trash' ) {
			return false;
		}
		self::$writing = true;
		try {
			update_post_meta( $post_id, self::META_DEPARTED, time() );
			update_post_meta( $post_id, self::META_DEPARTED_FROM, (string) get_post_status( $post_id ) );
			if ( get_post_status( $post_id ) !== 'draft' ) {
				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => 'draft',
					)
				);
			}
		} finally {
			self::$writing = false;
		}
		return true;
	}

	/* ------------------------------------------------------------ lists */

	/** @return int[] Default language (or only) version of every DataHub-kohde, trash excluded. */
	public static function datahub_primaries(): array {
		$seen = array();
		$out  = array();
		foreach ( self::query(
			array(
				'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'meta_key'    => Vfd_Fields::SOURCE,
				'meta_value'  => Vfd_Source::Datahub->value,
			)
		) as $post_id ) {
			$id = strtolower( (string) get_post_meta( $post_id, Vfd_Fields::DATAHUB_ID, true ) );
			if ( $id !== '' && ! isset( $seen[ $id ] ) ) {
				$seen[ $id ] = true;
				$out[]       = self::primary( self::group( $id ) );
			}
		}
		return array_values( array_filter( $out ) );
	}

	/** @return int[] Every post with source DataHub, any status and language. */
	public static function all_datahub_posts(): array {
		return self::query(
			array(
				'meta_key'   => Vfd_Fields::SOURCE,
				'meta_value' => Vfd_Source::Datahub->value,
			)
		);
	}
}
