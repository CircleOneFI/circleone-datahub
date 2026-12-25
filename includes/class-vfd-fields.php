<?php

/**
 * ACF fields of a kohde, registered in PHP, one field set for both sources
 * (ADR-0001), and the mapping of a DataHub product to those fields.
 *
 * Field names are the post meta keys, so GenerateBlocks dynamic tags and
 * meta queries can read them. Field keys are "field_" + name.
 *
 * DataHub-kentät are written by the sync and locked in wp-admin for DataHub
 * products. Paikalliset kentät (lisätietoa, piilota sivustolta, kohteen sivu, kategoriat)
 * belong to the editor and the sync never writes them.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Fields {

	public const GROUP_MAIN = 'group_vfd_product';
	public const GROUP_SIDE = 'group_vfd_product_side';

	public const SOURCE      = 'vfd_source';
	public const DATAHUB_ID  = 'vfd_datahub_id';
	public const HIDE        = 'vfd_hide';
	public const PAGE        = 'vfd_page';
	public const EXTRA_INFO  = 'vfd_extra_info';
	public const EXTRA_LINKS = 'vfd_extra_links';
	public const GALLERY     = 'vfd_gallery';

	/** Hidden post meta with the raw DataHub product as JSON. */
	public const RAW_META = '_vfd_raw_data';

	/** Bump when the mapping changes so unchanged products are rewritten once. */
	public const MAPPING_VERSION = 3;

	/** Fields the sync writes from DataHub. Same value in every language version unless listed in LANGUAGE_FIELDS. */
	public const DATAHUB_FIELDS = array(
		'vfd_phone',
		'vfd_email',
		'vfd_street_address',
		'vfd_postal_code',
		'vfd_city',
		'vfd_latitude',
		'vfd_longitude',
		'vfd_website_url',
		'vfd_webshop_url',
		'vfd_social_links',
		'vfd_company_name',
		'vfd_company_website',
		'vfd_prices',
		'vfd_product_type',
		'vfd_datahub_tags',
		'vfd_opening_hours',
		'vfd_hours_exceptions',
		'vfd_available_months',
		'vfd_duration_minutes',
		'vfd_duration',
		'vfd_capacity_min',
		'vfd_capacity_max',
		'vfd_service_languages',
		'vfd_certificates',
		'vfd_accessible',
		'vfd_videos',
		self::GALLERY,
	);

	/** DataHub-kentät whose value depends on the language version. */
	public const LANGUAGE_FIELDS = array( 'vfd_website_url', 'vfd_webshop_url', 'vfd_duration' );

	/**
	 * Paikalliset kentät shared by all language versions, never written by
	 * the sync. Lisätietoa is paikallinen too, but each version has its own:
	 * see Vfd_Translations::translate_extra_info(). Every version stores the
	 * same kohteen sivu: Vfd_Page::of() finds its version in the language.
	 */
	public const LOCAL_FIELDS = array( self::HIDE, self::PAGE );

	/** Fields the editor fills only for käsin lisätyt kohteet. */
	public const MANUAL_ONLY_FIELDS = array( self::EXTRA_LINKS );

	public const MONTHS = array( 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december' );

	public const WEEKDAYS = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );

	public static function key( string $name ): string {
		return 'field_' . $name;
	}

	/* ------------------------------------------------------------ read / write */

	/** Raw (unformatted) value. Falls back to post meta when ACF is not loaded, as in uninstall.php. */
	public static function get( int $post_id, string $name ): mixed {
		if ( ! function_exists( 'get_field' ) ) {
			$value = get_post_meta( $post_id, $name, true );
			return $value === '' ? null : $value;
		}
		return get_field( self::key( $name ), $post_id, false );
	}

	/** @param array<string, mixed> $values name => value */
	public static function save( int $post_id, array $values ): void {
		foreach ( $values as $name => $value ) {
			update_field( self::key( $name ), $value, $post_id );
		}
	}

	/** @return array<string, mixed> Every DataHub-kenttä of a post. */
	public static function datahub_values( int $post_id ): array {
		$values = array();
		foreach ( self::DATAHUB_FIELDS as $name ) {
			$values[ $name ] = self::get( $post_id, $name );
		}
		return $values;
	}

	/* ------------------------------------------------------------ DataHub mapping */

	/** productInformations entry of a language with a name, or null. */
	public static function info( array $product, string $lang ): ?array {
		foreach ( (array) ( $product['productInformations'] ?? array() ) as $info ) {
			if ( is_array( $info ) && ( $info['language'] ?? '' ) === $lang && self::text( $info['name'] ?? '' ) !== '' ) {
				return $info;
			}
		}
		return null;
	}

	/** @return string[] Languages the product has a text in, in DataHub order. */
	public static function text_languages( array $product ): array {
		$langs = array();
		foreach ( (array) ( $product['productInformations'] ?? array() ) as $info ) {
			if ( is_array( $info ) && self::text( $info['name'] ?? '' ) !== '' ) {
				$langs[] = (string) $info['language'];
			}
		}
		return array_values( array_unique( $langs ) );
	}

	/**
	 * DataHub-kentät of a product for one language version.
	 *
	 * @return array<string, mixed> field name => value (gallery excluded, Vfd_Images owns it)
	 */
	/**
	 * One line of DataHub text as plain text. Companies type the DataHub values
	 * themselves, so nothing from DataHub is saved before it is cleaned.
	 */
	public static function text( mixed $value ): string {
		return is_scalar( $value ) ? sanitize_text_field( self::without_controls( (string) $value ) ) : '';
	}

	/** Several lines of DataHub text as plain text. */
	public static function lines( mixed $value ): string {
		return is_scalar( $value ) ? sanitize_textarea_field( self::without_controls( (string) $value ) ) : '';
	}

	/**
	 * WordPress's text cleaning keeps C0 and C1 control characters (ESC, BEL,
	 * U+009B), and a terminal acts on them when `wp vfd` prints a name. No
	 * text needs them. They are dropped before the tags are stripped, never
	 * after: "<\x0Bimg ...>" is text to strip_tags(), and dropping the \x0B
	 * afterwards would make it a tag. A tab is a space and any line break \n.
	 */
	public static function without_controls( string $text ): string {
		$text = str_replace( array( "\r\n", "\r", "\t" ), array( "\n", "\n", ' ' ), $text );
		return (string) preg_replace( '/[\x00-\x09\x0B-\x1F\x7F\x{80}-\x{9F}]/u', '', $text );
	}

	/** A web address from DataHub, or '' when it is not an http or https address. */
	public static function url( mixed $value ): string {
		return is_scalar( $value ) ? esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) ) : '';
	}

	public static function from_product( array $product, string $lang ): array {
		$info        = self::info( $product, $lang ) ?? self::info( $product, 'fi' ) ?? self::info( $product, 'en' ) ?? (array) ( ( $product['productInformations'] ?? array() )[0] ?? array() );
		$contact     = (array) ( ( $product['contactDetails'] ?? array() )[0] ?? array() );
		$address     = (array) ( ( $product['postalAddresses'] ?? array() )[0] ?? array() );
		[$lat, $lng] = self::parse_point( (string) ( $address['location'] ?? '' ) );
		$company     = (array) ( $product['company'] ?? array() );
		$capacity    = (array) ( ( $product['productCapacities'] ?? array() )[0] ?? array() );
		$minutes     = self::duration_minutes( (array) ( ( $product['productDuration'] ?? array() )[0] ?? array() ) );

		return array(
			'vfd_phone'             => self::text( $contact['phone'] ?? '' ),
			'vfd_email'             => self::text( $contact['email'] ?? '' ),
			'vfd_street_address'    => self::text( $address['streetName'] ?? '' ),
			'vfd_postal_code'       => self::text( $address['postalCode'] ?? '' ),
			'vfd_city'              => self::text( $address['city'] ?? '' ),
			'vfd_latitude'          => $lat,
			'vfd_longitude'         => $lng,
			'vfd_website_url'       => self::url( $info['url'] ?? '' ),
			'vfd_webshop_url'       => self::url( $info['webshopUrl'] ?? '' ),
			'vfd_social_links'      => self::social_links( $product ),
			'vfd_company_name'      => self::text( ( $company['businessName'] ?? '' ) ?: ( $company['officialName'] ?? '' ) ),
			'vfd_company_website'   => self::url( $company['websiteUrl'] ?? '' ),
			'vfd_prices'            => self::prices( $product ),
			'vfd_product_type'      => self::text( $product['type'] ?? '' ),
			'vfd_datahub_tags'      => implode( ', ', array_map( static fn( $t ) => self::text( $t['tag'] ?? '' ), (array) ( $product['productTags'] ?? array() ) ) ),
			'vfd_opening_hours'     => self::opening_hours( $product ),
			'vfd_hours_exceptions'  => self::hours_exceptions( $product ),
			'vfd_available_months'  => self::months( $product ),
			'vfd_duration_minutes'  => $minutes > 0 ? $minutes : '',
			'vfd_duration'          => $minutes > 0 ? self::format_duration( (array) ( $product['productDuration'][0] ?? array() ), $lang ) : '',
			'vfd_capacity_min'      => isset( $capacity['min'] ) ? (int) $capacity['min'] : '',
			'vfd_capacity_max'      => isset( $capacity['max'] ) ? (int) $capacity['max'] : '',
			'vfd_service_languages' => implode( ', ', array_unique( array_map( static fn( $l ) => self::text( $l['language'] ?? '' ), (array) ( $product['productAvailabilityLanguages'] ?? array() ) ) ) ),
			'vfd_certificates'      => self::certificates( $product ),
			'vfd_accessible'        => match ( $product['accessible'] ?? null ) {
				true    => 'yes',
				false   => 'no',
				default => '',
			},
			'vfd_videos'            => self::videos( $product ),
		);
	}

	/** "(60.94,22.41)" => ['60.94', '22.41'] */
	private static function parse_point( string $point ): array {
		if ( preg_match( '/^\(?\s*(-?[0-9.]+)\s*,\s*(-?[0-9.]+)\s*\)?$/', $point, $m ) ) {
			return array( $m[1], $m[2] );
		}
		return array( '', '' );
	}

	private static function social_links( array $product ): array {
		$rows = array();
		foreach ( (array) ( $product['socialMedia']['socialMediaLinks'] ?? array() ) as $link ) {
			$url = self::url( $link['verifiedLink']['url'] ?? '' );
			if ( $url !== '' ) {
				$rows[] = array(
					'type' => self::text( $link['linkType'] ?? '' ),
					'url'  => $url,
				);
			}
		}
		return $rows;
	}

	private static function prices( array $product ): array {
		$rows = array();
		foreach ( (array) ( $product['productPricings'] ?? array() ) as $price ) {
			$rows[] = array(
				'type' => self::text( $price['pricingType'] ?? '' ),
				'from' => isset( $price['fromPrice'] ) ? self::number( (float) $price['fromPrice'] ) : '',
				'to'   => isset( $price['toPrice'] ) ? self::number( (float) $price['toPrice'] ) : '',
				'unit' => self::text( $price['pricingUnit'] ?? '' ),
			);
		}
		return $rows;
	}

	private static function number( float $value ): string {
		return rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' );
	}

	private static function time( mixed $value ): string {
		return substr( self::text( $value ), 0, 5 );
	}

	private static function opening_hours( array $product ): array {
		$rows = array();
		foreach ( (array) ( $product['businessHours']['default'] ?? array() ) as $day ) {
			$rows[] = array(
				'weekday' => self::text( $day['weekday'] ?? '' ),
				'open'    => ! empty( $day['open'] ) ? 1 : 0,
				'opens'   => self::time( $day['opens'] ?? null ),
				'closes'  => self::time( $day['closes'] ?? null ),
			);
		}
		usort( $rows, static fn( $a, $b ) => array_search( $a['weekday'], self::WEEKDAYS, true ) <=> array_search( $b['weekday'], self::WEEKDAYS, true ) );
		return $rows;
	}

	/** One row per day of an exception period, or one closed row when the period lists no days. */
	private static function hours_exceptions( array $product ): array {
		$rows = array();
		foreach ( (array) ( $product['businessHours']['exceptions'] ?? array() ) as $exception ) {
			$base  = array(
				'start' => self::text( $exception['start'] ?? '' ),
				'end'   => self::text( $exception['end'] ?? '' ),
			);
			$hours = (array) ( $exception['openingHours'] ?? array() );
			if ( ! $hours ) {
				$rows[] = $base + array(
					'weekday' => '',
					'date'    => '',
					'open'    => 0,
					'opens'   => '',
					'closes'  => '',
				);
				continue;
			}
			foreach ( $hours as $day ) {
				$rows[] = $base + array(
					'weekday' => self::text( $day['weekday'] ?? '' ),
					'date'    => self::text( $day['date'] ?? '' ),
					'open'    => ! empty( $day['open'] ) ? 1 : 0,
					'opens'   => self::time( $day['opens'] ?? null ),
					'closes'  => self::time( $day['closes'] ?? null ),
				);
			}
		}
		return $rows;
	}

	private static function months( array $product ): array {
		$months = array_map( static fn( $m ) => (string) ( $m['month'] ?? '' ), (array) ( $product['productAvailableMonths'] ?? array() ) );
		return array_values( array_intersect( self::MONTHS, $months ) );
	}

	private static function duration_minutes( array $d ): int {
		return (int) ( $d['weeks'] ?? 0 ) * 7 * 24 * 60 + (int) ( $d['days'] ?? 0 ) * 24 * 60 + (int) ( $d['hours'] ?? 0 ) * 60 + (int) ( $d['minutes'] ?? 0 );
	}

	public static function format_duration( array $d, string $lang ): string {
		$units = array(
			'fi' => array(
				'weeks'   => 'vk',
				'days'    => 'pv',
				'hours'   => 't',
				'minutes' => 'min',
			),
			'en' => array(
				'weeks'   => 'wk',
				'days'    => 'd',
				'hours'   => 'h',
				'minutes' => 'min',
			),
			'uk' => array(
				'weeks'   => 'тиж.',
				'days'    => 'дн.',
				'hours'   => 'год',
				'minutes' => 'хв',
			),
		);
		$unit  = $units[ $lang ] ?? $units['en'];
		$parts = array();
		foreach ( $unit as $key => $label ) {
			if ( (int) ( $d[ $key ] ?? 0 ) > 0 ) {
				$parts[] = (int) $d[ $key ] . ' ' . $label;
			}
		}
		return implode( ' ', $parts );
	}

	private static function certificates( array $product ): array {
		$rows = array();
		foreach ( (array) ( $product['productCertificates'] ?? array() ) as $cert ) {
			$details = (array) ( $cert['certificateDetails'] ?? array() );
			$rows[]  = array(
				'name'        => self::text( ( $details['name'] ?? '' ) ?: ( $cert['certificate'] ?? '' ) ),
				'description' => self::lines( $details['description'] ?? '' ),
				'logo_url'    => self::url( $details['logoUrl'] ?? '' ),
				'website_url' => self::url( $details['websiteUrl'] ?? '' ),
			);
		}
		return $rows;
	}

	private static function videos( array $product ): array {
		$rows = array();
		foreach ( (array) ( $product['productVideos'] ?? array() ) as $video ) {
			$url = self::url( $video['url'] ?? '' );
			if ( $url !== '' ) {
				$rows[] = array(
					'title' => self::text( $video['title'] ?? '' ),
					'url'   => $url,
				);
			}
		}
		return $rows;
	}

	/* ------------------------------------------------------------ ACF registration */

	public static function register(): void {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}
		$location = array(
			array(
				array(
					'param'    => 'post_type',
					'operator' => '==',
					'value'    => Vfd_Store::POST_TYPE,
				),
			),
		);
		acf_add_local_field_group(
			array(
				'key'        => self::GROUP_MAIN,
				'title'      => __( 'Kohteen tiedot', 'circleone-datahub' ),
				'fields'     => self::main_fields(),
				'location'   => $location,
				'position'   => 'normal',
				'style'      => 'default',
				'menu_order' => 0,
			)
		);
		acf_add_local_field_group(
			array(
				'key'        => self::GROUP_SIDE,
				'title'      => __( 'Kohde', 'circleone-datahub' ),
				'fields'     => self::side_fields(),
				'location'   => $location,
				'position'   => 'side',
				'style'      => 'default',
				'menu_order' => 0,
			)
		);
	}

	private static function field( string $name, string $label, string $type = 'text', array $extra = array() ): array {
		return array_merge(
			array(
				'key'   => self::key( $name ),
				'name'  => $name,
				'label' => $label,
				'type'  => $type,
			),
			$extra
		);
	}

	private static function sub( string $parent_name, string $name, string $label, string $type = 'text', array $extra = array() ): array {
		return array_merge(
			array(
				'key'   => self::key( $parent_name . '_' . $name ),
				'name'  => $name,
				'label' => $label,
				'type'  => $type,
			),
			$extra
		);
	}

	private static function tab( string $id, string $label ): array {
		return array(
			'key'       => self::key( 'vfd_tab_' . $id ),
			'label'     => $label,
			'name'      => '',
			'type'      => 'tab',
			'placement' => 'top',
		);
	}

	private static function repeater( string $name, string $label, array $sub_fields, array $extra = array() ): array {
		return self::field(
			$name,
			$label,
			'repeater',
			array_merge(
				array(
					'layout'       => 'table',
					'button_label' => __( 'Lisää rivi', 'circleone-datahub' ),
					'sub_fields'   => $sub_fields,
				),
				$extra
			)
		);
	}

	/** @return array<string, string> */
	public static function product_types(): array {
		return array(
			'accommodation'  => __( 'Majoitus', 'circleone-datahub' ),
			'attraction'     => __( 'Nähtävyys', 'circleone-datahub' ),
			'experience'     => __( 'Elämys', 'circleone-datahub' ),
			'restaurant'     => __( 'Ravintola', 'circleone-datahub' ),
			'shop'           => __( 'Kauppa', 'circleone-datahub' ),
			'rental_service' => __( 'Vuokrauspalvelu', 'circleone-datahub' ),
			'venue'          => __( 'Tila', 'circleone-datahub' ),
			'transportation' => __( 'Liikenne', 'circleone-datahub' ),
		);
	}

	private static function main_fields(): array {
		$weekdays  = array_combine( self::WEEKDAYS, array( __( 'maanantai', 'circleone-datahub' ), __( 'tiistai', 'circleone-datahub' ), __( 'keskiviikko', 'circleone-datahub' ), __( 'torstai', 'circleone-datahub' ), __( 'perjantai', 'circleone-datahub' ), __( 'lauantai', 'circleone-datahub' ), __( 'sunnuntai', 'circleone-datahub' ) ) );
		$months    = array_combine( self::MONTHS, array( __( 'tammikuu', 'circleone-datahub' ), __( 'helmikuu', 'circleone-datahub' ), __( 'maaliskuu', 'circleone-datahub' ), __( 'huhtikuu', 'circleone-datahub' ), __( 'toukokuu', 'circleone-datahub' ), __( 'kesäkuu', 'circleone-datahub' ), __( 'heinäkuu', 'circleone-datahub' ), __( 'elokuu', 'circleone-datahub' ), __( 'syyskuu', 'circleone-datahub' ), __( 'lokakuu', 'circleone-datahub' ), __( 'marraskuu', 'circleone-datahub' ), __( 'joulukuu', 'circleone-datahub' ) ) );
		$hours_sub = static fn( string $p ) => array(
			self::sub(
				$p,
				'weekday',
				__( 'Viikonpäivä', 'circleone-datahub' ),
				'select',
				array(
					'choices'    => $weekdays,
					'allow_null' => 1,
				)
			),
			self::sub( $p, 'open', __( 'Auki', 'circleone-datahub' ), 'true_false', array( 'ui' => 1 ) ),
			self::sub(
				$p,
				'opens',
				__( 'Avautuu', 'circleone-datahub' ),
				'time_picker',
				array(
					'display_format' => 'H:i',
					'return_format'  => 'H:i',
				)
			),
			self::sub(
				$p,
				'closes',
				__( 'Sulkeutuu', 'circleone-datahub' ),
				'time_picker',
				array(
					'display_format' => 'H:i',
					'return_format'  => 'H:i',
				)
			),
		);

		return array(
			self::tab( 'contact', __( 'Yhteystiedot', 'circleone-datahub' ) ),
			self::field( 'vfd_phone', __( 'Puhelin', 'circleone-datahub' ) ),
			self::field( 'vfd_email', __( 'Sähköposti', 'circleone-datahub' ), 'email' ),
			self::field( 'vfd_street_address', __( 'Katuosoite', 'circleone-datahub' ) ),
			self::field( 'vfd_postal_code', __( 'Postinumero', 'circleone-datahub' ), 'text', array( 'wrapper' => array( 'width' => '30' ) ) ),
			self::field( 'vfd_city', __( 'Postitoimipaikka', 'circleone-datahub' ), 'text', array( 'wrapper' => array( 'width' => '70' ) ) ),
			self::field(
				'vfd_latitude',
				__( 'Leveysaste', 'circleone-datahub' ),
				'text',
				array(
					'wrapper'      => array( 'width' => '50' ),
					'instructions' => __( 'Esim. 60.9439', 'circleone-datahub' ),
				)
			),
			self::field(
				'vfd_longitude',
				__( 'Pituusaste', 'circleone-datahub' ),
				'text',
				array(
					'wrapper'      => array( 'width' => '50' ),
					'instructions' => __( 'Esim. 22.4161', 'circleone-datahub' ),
				)
			),
			self::field( 'vfd_company_name', __( 'Yritys', 'circleone-datahub' ) ),
			self::field( 'vfd_company_website', __( 'Yrityksen verkkosivu', 'circleone-datahub' ), 'url' ),

			self::tab( 'links', __( 'Linkit', 'circleone-datahub' ) ),
			self::field( 'vfd_website_url', __( 'Verkkosivu', 'circleone-datahub' ), 'url' ),
			self::field( 'vfd_webshop_url', __( 'Verkkokauppa tai varaus', 'circleone-datahub' ), 'url' ),
			self::repeater(
				'vfd_social_links',
				__( 'Some-linkit', 'circleone-datahub' ),
				array(
					self::sub(
						'vfd_social_links',
						'type',
						__( 'Palvelu', 'circleone-datahub' ),
						'select',
						array(
							'choices' => array(
								'facebook'  => 'Facebook',
								'instagram' => 'Instagram',
								'youtube'   => 'YouTube',
								'tiktok'    => 'TikTok',
								'twitter'   => 'X',
								'linkedin'  => 'LinkedIn',
								'pinterest' => 'Pinterest',
								'vimeo'     => 'Vimeo',
								'other'     => __( 'Muu', 'circleone-datahub' ),
							),
						)
					),
					self::sub( 'vfd_social_links', 'url', __( 'Osoite', 'circleone-datahub' ), 'url' ),
				)
			),
			self::repeater(
				self::EXTRA_LINKS,
				__( 'Lisälinkit', 'circleone-datahub' ),
				array(
					self::sub( self::EXTRA_LINKS, 'title', __( 'Otsikko', 'circleone-datahub' ) ),
					self::sub( self::EXTRA_LINKS, 'url', __( 'Osoite', 'circleone-datahub' ), 'url' ),
				)
			),
			self::repeater(
				'vfd_videos',
				__( 'Videot', 'circleone-datahub' ),
				array(
					self::sub( 'vfd_videos', 'title', __( 'Otsikko', 'circleone-datahub' ) ),
					self::sub( 'vfd_videos', 'url', __( 'Osoite', 'circleone-datahub' ), 'url' ),
				)
			),

			self::tab( 'prices', __( 'Hinnat ja ajat', 'circleone-datahub' ) ),
			self::repeater(
				'vfd_prices',
				__( 'Hinnat', 'circleone-datahub' ),
				array(
					self::sub(
						'vfd_prices',
						'type',
						__( 'Hinnoittelu', 'circleone-datahub' ),
						'select',
						array(
							'choices' => array(
								'chargeable' => __( 'Maksullinen', 'circleone-datahub' ),
								'free'       => __( 'Maksuton', 'circleone-datahub' ),
								'unknown'    => __( 'Ei tiedossa', 'circleone-datahub' ),
							),
						)
					),
					self::sub( 'vfd_prices', 'from', __( 'Alkaen (€)', 'circleone-datahub' ), 'number' ),
					self::sub( 'vfd_prices', 'to', __( 'Enintään (€)', 'circleone-datahub' ), 'number' ),
					self::sub(
						'vfd_prices',
						'unit',
						__( 'Yksikkö', 'circleone-datahub' ),
						'select',
						array(
							'allow_null' => 1,
							'choices'    => array(
								'person' => __( 'henkilö', 'circleone-datahub' ),
								'hour'   => __( 'tunti', 'circleone-datahub' ),
								'day'    => __( 'vuorokausi', 'circleone-datahub' ),
								'week'   => __( 'viikko', 'circleone-datahub' ),
							),
						)
					),
				)
			),
			self::repeater( 'vfd_opening_hours', __( 'Aukioloajat', 'circleone-datahub' ), $hours_sub( 'vfd_opening_hours' ) ),
			self::repeater(
				'vfd_hours_exceptions',
				__( 'Poikkeusaukiolot', 'circleone-datahub' ),
				array_merge(
					array(
						self::sub(
							'vfd_hours_exceptions',
							'start',
							__( 'Alkaa', 'circleone-datahub' ),
							'date_picker',
							array(
								'display_format' => 'j.n.Y',
								'return_format'  => 'Y-m-d',
							)
						),
						self::sub(
							'vfd_hours_exceptions',
							'end',
							__( 'Päättyy', 'circleone-datahub' ),
							'date_picker',
							array(
								'display_format' => 'j.n.Y',
								'return_format'  => 'Y-m-d',
							)
						),
						self::sub(
							'vfd_hours_exceptions',
							'date',
							__( 'Päivä', 'circleone-datahub' ),
							'date_picker',
							array(
								'display_format' => 'j.n.Y',
								'return_format'  => 'Y-m-d',
							)
						),
					),
					$hours_sub( 'vfd_hours_exceptions' )
				)
			),
			self::field(
				'vfd_available_months',
				__( 'Saatavilla kuukausina', 'circleone-datahub' ),
				'checkbox',
				array(
					'choices' => $months,
					'layout'  => 'horizontal',
				)
			),
			self::field( 'vfd_duration', __( 'Kesto', 'circleone-datahub' ), 'text', array( 'wrapper' => array( 'width' => '50' ) ) ),
			self::field( 'vfd_duration_minutes', __( 'Kesto minuutteina', 'circleone-datahub' ), 'number', array( 'wrapper' => array( 'width' => '50' ) ) ),

			self::tab( 'features', __( 'Ominaisuudet', 'circleone-datahub' ) ),
			self::field(
				'vfd_product_type',
				__( 'Kohdetyyppi', 'circleone-datahub' ),
				'select',
				array(
					'choices'    => self::product_types(),
					'allow_null' => 1,
				)
			),
			self::field( 'vfd_capacity_min', __( 'Ryhmäkoko vähintään', 'circleone-datahub' ), 'number', array( 'wrapper' => array( 'width' => '50' ) ) ),
			self::field( 'vfd_capacity_max', __( 'Ryhmäkoko enintään', 'circleone-datahub' ), 'number', array( 'wrapper' => array( 'width' => '50' ) ) ),
			self::field( 'vfd_service_languages', __( 'Palvelun kielet', 'circleone-datahub' ), 'text', array( 'instructions' => __( 'Kielikoodit pilkulla eroteltuina, esim. fi, en, sv', 'circleone-datahub' ) ) ),
			self::field(
				'vfd_accessible',
				__( 'Esteetön', 'circleone-datahub' ),
				'select',
				array(
					'allow_null' => 1,
					'choices'    => array(
						'yes' => __( 'Kyllä', 'circleone-datahub' ),
						'no'  => __( 'Ei', 'circleone-datahub' ),
					),
				)
			),
			self::repeater(
				'vfd_certificates',
				__( 'Sertifikaatit', 'circleone-datahub' ),
				array(
					self::sub( 'vfd_certificates', 'name', __( 'Nimi', 'circleone-datahub' ) ),
					self::sub( 'vfd_certificates', 'description', __( 'Kuvaus', 'circleone-datahub' ), 'textarea', array( 'rows' => 2 ) ),
					self::sub( 'vfd_certificates', 'logo_url', __( 'Logo', 'circleone-datahub' ), 'url' ),
					self::sub( 'vfd_certificates', 'website_url', __( 'Verkkosivu', 'circleone-datahub' ), 'url' ),
				),
				array( 'layout' => 'block' )
			),
			self::field( 'vfd_datahub_tags', __( 'DataHubin tagit', 'circleone-datahub' ), 'text', array( 'instructions' => __( 'Yrityksen DataHubissa valitsemat tagit. Tieto näytetään vain tiedoksi.', 'circleone-datahub' ) ) ),

			self::tab( 'images', __( 'Kuvat', 'circleone-datahub' ) ),
			self::field(
				self::GALLERY,
				__( 'Galleria', 'circleone-datahub' ),
				'gallery',
				array(
					'return_format' => 'id',
					'preview_size'  => 'thumbnail',
					'instructions'  => __( 'Pääkuva on artikkelikuva. Galleriassa ovat muut kuvat.', 'circleone-datahub' ),
				)
			),

			self::tab( 'local', __( 'Lisätietoa', 'circleone-datahub' ) ),
			self::field(
				self::EXTRA_INFO,
				__( 'Lisätietoa', 'circleone-datahub' ),
				'wysiwyg',
				array(
					'tabs'         => 'all',
					'toolbar'      => 'basic',
					'media_upload' => 0,
					'instructions' => __( 'Sivuston oma lisäteksti tälle kieliversiolle. DataHub-kohteella suomenkielinen teksti konekäännetään muihin kieliversioihin, ellei niihin ole kirjoitettu omaa.', 'circleone-datahub' ),
				)
			),
		);
	}

	private static function side_fields(): array {
		return array(
			self::field(
				self::SOURCE,
				__( 'Lähde', 'circleone-datahub' ),
				'select',
				array(
					'choices'       => array(
						Vfd_Source::Datahub->value => Vfd_Source::Datahub->label(),
						Vfd_Source::Manual->value  => Vfd_Source::Manual->label(),
					),
					'default_value' => Vfd_Source::Manual->value,
					'readonly'      => 1,
					'disabled'      => 1,
				)
			),
			self::field( self::DATAHUB_ID, __( 'DataHub-id', 'circleone-datahub' ), 'text', array( 'instructions' => __( 'Kun yritys lisää kohteen DataHubiin, liitä sen tuote-id tähän. Seuraava synkronointi tekee tästä DataHub-kohteen.', 'circleone-datahub' ) ) ),
			self::field(
				self::HIDE,
				__( 'Piilota sivustolta', 'circleone-datahub' ),
				'true_false',
				array(
					'ui'           => 1,
					'instructions' => __( 'Piilottaa kohteen kaikilla kielillä. Synkronointi ei julkaise piilotettua kohdetta.', 'circleone-datahub' ),
				)
			),
			self::field(
				self::PAGE,
				__( 'Kohteen sivu', 'circleone-datahub' ),
				'post_object',
				array(
					'post_type'     => array( 'page' ),
					'allow_null'    => 1,
					'multiple'      => 0,
					'return_format' => 'id',
					'ui'            => 1,
					'instructions'  => __( 'Tavallinen sivu, jolle kohteen nimi linkittää. Valinta koskee kaikkia kieliversioita, ja kullakin kielellä käytetään sivun julkaistua käännöstä. Tyhjä = ei omaa sivua.', 'circleone-datahub' ),
				)
			),
		);
	}
}
