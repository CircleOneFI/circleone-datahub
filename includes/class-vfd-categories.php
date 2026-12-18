<?php

/**
 * The five kategoriat the sync knows (ADR-0004).
 *
 * A new DataHub-kohde gets the kategoriat of its DataHub tags, or of its
 * kohdetyyppi when no tag has one. That happens once per kohde: afterwards
 * kategoriat are a paikallinen kenttä the editor owns, and a kohde that
 * already has kategoriat is left as it is.
 *
 * They are created by the first products page of a sync, under the sync
 * lock, in every site language and linked as Polylang translations. Each
 * term carries a fixed key in term meta, so an editor may rename it; an
 * editor's own term with the same name is taken into use. A kategoria the
 * editor deleted is not created again; a new site language gets
 * translations of the others.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Categories {

	public const META_CATEGORY_KEY = 'vfd_category_key';

	/** ['langs' => site languages, 'keys' => kategoriat created] at the last ensure(). */
	public const OPTION = 'vfd_categories';

	/** key => lang => name. Languages without a name use the English one. */
	public const NAMES = array(
		'accommodation' => array(
			'fi' => 'Majoitus',
			'en' => 'Accommodation',
			'uk' => 'Проживання',
		),
		'nature'        => array(
			'fi' => 'Luonto ja ulkoilu',
			'en' => 'Nature and outdoors',
			'uk' => 'Природа та активний відпочинок',
		),
		'culture'       => array(
			'fi' => 'Kulttuuri ja nähtävyydet',
			'en' => 'Culture and sights',
			'uk' => 'Культура та пам’ятки',
		),
		'food_shopping' => array(
			'fi' => 'Ruoka ja ostokset',
			'en' => 'Food and shopping',
			'uk' => 'Їжа та покупки',
		),
		'experiences'   => array(
			'fi' => 'Elämykset ja hyvinvointi',
			'en' => 'Experiences and wellbeing',
			'uk' => 'Враження та оздоровлення',
		),
	);

	/** Set on every version of a kohde once its kategoriat were assigned. */
	public const META_ASSIGNED = '_vfd_categorized';

	/**
	 * key => DataHub tags (tags table of 2026-11-02). Tags of the groups
	 * other, venues and transportation describe or serve a kohde and give
	 * no kategoria.
	 */
	public const TAGS = array(
		'accommodation' => array(
			// accommodation
			'bed_breakfast_apartments_guest_house',
			'camping',
			'cottages_villas',
			'guest_harbour',
			'hotels_hostels',
			'luxury_accommodation',
			'northern_lights_accommodation',
			'specialty_accommodation',
		),
		'nature'        => array(
			// outdoor_activities
			'berry_mushroom_picking',
			'boating_sailing',
			'climbing',
			'cycling_mountain_biking',
			'disc_golf',
			'fishing_hunting',
			'golf',
			'hiking_walking_trekking',
			'horseback_riding',
			'minigolf',
			'nature_excursion',
			'orienteering',
			'other_outdoor_activities',
			'paddling_rafting',
			'running_trailrunning',
			'water_activities',
			'wildlife_bird_watching',
			// winter_activities
			'cross_country_skiing',
			'ice_climbing',
			'ice_fishing',
			'ice_skating',
			'ice_swimming',
			'other_winter_activity',
			'skiing_snowboarding',
			'ski_resort',
			'ski_school',
			'snowmobiling',
			'snowshoeing',
			'winter_biking',
			// activities_attractions
			'autumn_colours_ruska',
			'coast_archipelago',
			'forests',
			'lakes',
			'midnight_sun',
			'national_park',
			'natural_site',
			'northern_lights',
			'parks_gardens',
			'scenic_point',
			'swimming',
		),
		'culture'       => array(
			// culture
			'architecture',
			'christmas_santa',
			'creative_arts',
			'cultural_heritage',
			'events_festivals',
			'finnish_design_fashion',
			'history',
			'local_lifestyle',
			'moomin',
			'museums_galleries',
			'music',
			'other_performance_arts',
			'theater',
			// activities_attractions
			'amusement_park',
			'animal_parks_farms',
			'childrens_attraction',
			'handicraft',
			'historical_sites',
			'other_attraction',
			'sightseeing_tours',
			'virtual_reality',
		),
		'food_shopping' => array(
			// food_and_drink
			'bars_nightlife',
			'breweries_distilleries',
			'cafe',
			'culinary_experience',
			'fast_food',
			'fine_dining',
			'food_experience',
			'local_food',
			'lunch_and_brunch',
			'restaurant',
			'vegetarian_vegan',
			// shopping
			'artisan',
			'boutique',
			'local_products',
			'market',
			'other_shop',
			'outlet',
			'shopping_center',
			'souvenirs',
			'supermarket',
		),
		'experiences'   => array(
			// wellbeing_health
			'medical_service',
			'private_sauna',
			'rehabilitation',
			'sauna_experience',
			'silence_program',
			'spa_recreational_spa',
			'wellbeing_from_nature',
			'wellness_treatments',
			'yoga_meditation',
			// indoor_activities
			'billiards',
			'bowling',
			'indoor_playground',
			'other_indoor_activities',
			'virtual_arcade',
			// activities_attractions
			'family_activity',
			'guided_service',
			'horses',
			'huskies',
			'motorsports',
			'private_experience',
			'reindeer',
			'safari',
			'sports',
		),
	);

	/** Kohdetyyppi => key, used when no tag gives a kategoria. */
	public const TYPES = array(
		'accommodation' => 'accommodation',
		'attraction'    => 'culture',
		'experience'    => 'experiences',
		'restaurant'    => 'food_shopping',
		'shop'          => 'food_shopping',
	);

	/** @return string[] Keys of the kategoriat a DataHub product belongs to. */
	private static function keys_for( array $product ): array {
		$tags = array();
		foreach ( (array) ( $product['productTags'] ?? array() ) as $tag ) {
			$tags[] = is_array( $tag ) ? (string) ( $tag['tag'] ?? '' ) : '';
		}
		$keys = array();
		foreach ( self::TAGS as $key => $key_tags ) {
			if ( array_intersect( $tags, $key_tags ) ) {
				$keys[] = $key;
			}
		}
		$type = self::TYPES[ (string) ( $product['type'] ?? '' ) ] ?? null;
		return $keys ?: ( $type ? array( $type ) : array() );
	}

	/**
	 * Give a DataHub-kohde the kategoriat of its product, once.
	 *
	 * @param array<string, int> $group lang => post id
	 */
	public static function assign( array $group, array $product ): void {
		$posts          = array_filter( $group, static fn( $id ) => get_post_status( $id ) !== 'trash' );
		$has_kategoriat = false;
		foreach ( $posts as $post_id ) {
			if ( get_post_meta( $post_id, self::META_ASSIGNED, true ) ) {
				return;
			}
			$has_kategoriat = $has_kategoriat || (bool) wp_get_object_terms( $post_id, Vfd_Store::TAXONOMY, array( 'fields' => 'ids' ) );
		}
		if ( ! $has_kategoriat ) {
			$kategoriat = array_map( array( self::class, 'terms' ), self::keys_for( $product ) ); // lang => term id, per kategoria
			foreach ( $posts as $post_id ) {
				$lang  = Vfd_Lang::of_post( $post_id );
				$terms = array_values( array_filter( array_map( static fn( $terms ) => $terms[ $lang ] ?? 0, $kategoriat ) ) );
				if ( $terms ) {
					wp_set_object_terms( $post_id, $terms, Vfd_Store::TAXONOMY );
				}
			}
		}
		foreach ( $posts as $post_id ) {
			update_post_meta( $post_id, self::META_ASSIGNED, '1' );
		}
	}

	/**
	 * Create the kategoriat missing from a site language. Cheap when nothing
	 * changed. A kategoria created earlier only gets the site languages added
	 * since, so one the editor deleted in some language stays deleted there.
	 */
	public static function ensure(): void {
		$langs   = Vfd_Lang::site_languages();
		$created = get_option( self::OPTION, array() );
		$created = is_array( $created ) ? $created : array();
		if ( ( $created['langs'] ?? null ) === $langs && array_values( (array) ( $created['keys'] ?? array() ) ) === array_keys( self::NAMES ) ) {
			return;
		}
		$known     = (array) ( $created['keys'] ?? array() );
		$new_langs = array_diff( $langs, (array) ( $created['langs'] ?? array() ) );
		$keys      = array();
		foreach ( self::NAMES as $key => $names ) {
			$terms    = self::terms( $key );
			$is_known = in_array( $key, $known, true );
			if ( ! $terms && $is_known ) {
				$keys[] = $key; // deleted by the editor in every language
				continue;
			}
			foreach ( $is_known ? $new_langs : $langs as $lang ) {
				if ( ! isset( $terms[ $lang ] ) ) {
					$term_id = self::create( $key, $names[ $lang ] ?? $names['en'], $lang );
					if ( $term_id ) {
						$terms[ $lang ] = $term_id;
					}
				}
			}
			if ( $terms ) {
				Vfd_Lang::link_terms( $terms );
				$keys[] = $key;
			}
		}
		update_option(
			self::OPTION,
			array(
				'langs' => $langs,
				'keys'  => $keys,
			),
			false
		);
	}

	/** @return array<string, int> lang => term id of a kategoria. */
	private static function terms( string $key ): array {
		$found = get_terms(
			array(
				'taxonomy'   => Vfd_Store::TAXONOMY,
				'hide_empty' => false,
				'lang'       => '',
				'fields'     => 'ids',
				'meta_key'   => self::META_CATEGORY_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$terms = array();
		foreach ( is_array( $found ) ? $found : array() as $term_id ) {
			$terms[ Vfd_Lang::of_term( (int) $term_id ) ] ??= (int) $term_id;
		}
		return $terms;
	}

	/** A new term in a language, or an editor's own term of the same name there. 0 on failure. */
	private static function create( string $key, string $name, string $lang ): int {
		$result = Vfd_Lang::is_multilingual() && function_exists( 'pll_insert_term' )
			? pll_insert_term( $name, Vfd_Store::TAXONOMY, $lang )
			: wp_insert_term( $name, Vfd_Store::TAXONOMY );
		if ( is_wp_error( $result ) ) {
			$existing = $result->get_error_code() === 'term_exists' ? (int) $result->get_error_data() : 0;
			if ( ! $existing || (string) get_term_meta( $existing, self::META_CATEGORY_KEY, true ) !== '' || Vfd_Lang::of_term( $existing ) !== $lang ) {
				Vfd_Logger::log(
					'Kategoria not created: ' . $result->get_error_message(),
					array(
						'key'  => $key,
						'lang' => $lang,
					)
				);
				return 0;
			}
			$term_id = $existing;
		} else {
			$term_id = (int) $result['term_id'];
		}
		add_term_meta( $term_id, self::META_CATEGORY_KEY, $key, true );
		Vfd_Lang::set_term_language( $term_id, $lang );
		return $term_id;
	}
}
