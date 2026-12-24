<?php

/**
 * The fields of a kohde in the Markdown that CircleOne Markdown-vastaukset
 * serves to a request that asks for text/markdown.
 *
 * That plugin converts the content area only: the name and the description.
 * The theme prints the fields outside the content area, so they are added
 * here through the accept_markdown/output filter, as sections after the
 * description, with headings and labels in the language of the kohde.
 *
 * Field values are text typed by a company or an editor. They are escaped
 * so that a value is always read as text, never as Markdown or HTML, and a
 * web address is a link only when it is an http or https address.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Markdown {

	/**
	 * Headings and labels by language. A language that is not here gets the
	 * English ones. Weekdays, months, kohdetyypit and units are in the order
	 * of Vfd_Fields::WEEKDAYS, Vfd_Fields::MONTHS, TYPES and UNITS.
	 */
	private const LABELS = array(
		'fi' => array(
			'extra'           => 'Lisätietoa',
			'details'         => 'Tiedot',
			'type'            => 'Kohdetyyppi',
			'categories'      => 'Kategoriat',
			'price'           => 'Hinta',
			'free'            => 'maksuton',
			'chargeable'      => 'maksullinen',
			'duration'        => 'Kesto',
			'group'           => 'Ryhmäkoko',
			'at_least'        => 'vähintään %d',
			'at_most'         => 'enintään %d',
			'available'       => 'Saatavilla',
			'year_round'      => 'ympäri vuoden',
			'languages'       => 'Palvelukielet',
			'accessible'      => 'Esteetön',
			'yes'             => 'kyllä',
			'no'              => 'ei',
			'certificates'    => 'Sertifikaatit',
			'hours'           => 'Aukioloajat',
			'exceptions'      => 'Poikkeusaukiolot',
			'open'            => 'avoinna',
			'closed'          => 'suljettu',
			'contact'         => 'Yhteystiedot',
			'company'         => 'Yritys',
			'phone'           => 'Puhelin',
			'email'           => 'Sähköposti',
			'address'         => 'Osoite',
			'coordinates'     => 'Koordinaatit',
			'links'           => 'Linkit',
			'website'         => 'Verkkosivu',
			'webshop'         => 'Verkkokauppa tai varaus',
			'company_website' => 'Yrityksen verkkosivu',
			'video'           => 'Video',
			'decimal'         => ',',
			'weekdays'        => array( 'maanantai', 'tiistai', 'keskiviikko', 'torstai', 'perjantai', 'lauantai', 'sunnuntai' ),
			'months'          => array( 'tammikuu', 'helmikuu', 'maaliskuu', 'huhtikuu', 'toukokuu', 'kesäkuu', 'heinäkuu', 'elokuu', 'syyskuu', 'lokakuu', 'marraskuu', 'joulukuu' ),
			'types'           => array( 'Majoitus', 'Nähtävyys', 'Elämys', 'Ravintola', 'Kauppa', 'Vuokrauspalvelu', 'Tila', 'Liikenne' ),
			'units'           => array( 'henkilö', 'tunti', 'vuorokausi', 'viikko' ),
		),
		'en' => array(
			'extra'           => 'More information',
			'details'         => 'Details',
			'type'            => 'Type',
			'categories'      => 'Categories',
			'price'           => 'Price',
			'free'            => 'free of charge',
			'chargeable'      => 'chargeable',
			'duration'        => 'Duration',
			'group'           => 'Group size',
			'at_least'        => 'at least %d',
			'at_most'         => 'at most %d',
			'available'       => 'Available',
			'year_round'      => 'all year round',
			'languages'       => 'Service languages',
			'accessible'      => 'Accessible',
			'yes'             => 'yes',
			'no'              => 'no',
			'certificates'    => 'Certificates',
			'hours'           => 'Opening hours',
			'exceptions'      => 'Exceptions to the opening hours',
			'open'            => 'open',
			'closed'          => 'closed',
			'contact'         => 'Contact details',
			'company'         => 'Company',
			'phone'           => 'Phone',
			'email'           => 'Email',
			'address'         => 'Address',
			'coordinates'     => 'Coordinates',
			'links'           => 'Links',
			'website'         => 'Website',
			'webshop'         => 'Online shop or booking',
			'company_website' => 'Company website',
			'video'           => 'Video',
			'decimal'         => '.',
			'weekdays'        => array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ),
			'months'          => array( 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ),
			'types'           => array( 'Accommodation', 'Attraction', 'Experience', 'Restaurant', 'Shop', 'Rental service', 'Venue', 'Transportation' ),
			'units'           => array( 'person', 'hour', 'day', 'week' ),
		),
		'uk' => array(
			'extra'           => 'Додаткова інформація',
			'details'         => 'Відомості',
			'type'            => 'Тип',
			'categories'      => 'Категорії',
			'price'           => 'Ціна',
			'free'            => 'безкоштовно',
			'chargeable'      => 'платно',
			'duration'        => 'Тривалість',
			'group'           => 'Розмір групи',
			'at_least'        => 'щонайменше %d',
			'at_most'         => 'щонайбільше %d',
			'available'       => 'Доступно',
			'year_round'      => 'цілий рік',
			'languages'       => 'Мови обслуговування',
			'accessible'      => 'Безбар’єрність',
			'yes'             => 'так',
			'no'              => 'ні',
			'certificates'    => 'Сертифікати',
			'hours'           => 'Години роботи',
			'exceptions'      => 'Винятки в годинах роботи',
			'open'            => 'відчинено',
			'closed'          => 'зачинено',
			'contact'         => 'Контакти',
			'company'         => 'Компанія',
			'phone'           => 'Телефон',
			'email'           => 'Електронна пошта',
			'address'         => 'Адреса',
			'coordinates'     => 'Координати',
			'links'           => 'Посилання',
			'website'         => 'Вебсайт',
			'webshop'         => 'Інтернет-магазин або бронювання',
			'company_website' => 'Вебсайт компанії',
			'video'           => 'Відео',
			'decimal'         => ',',
			'weekdays'        => array( 'понеділок', 'вівторок', 'середа', 'четвер', 'п’ятниця', 'субота', 'неділя' ),
			'months'          => array( 'січень', 'лютий', 'березень', 'квітень', 'травень', 'червень', 'липень', 'серпень', 'вересень', 'жовтень', 'листопад', 'грудень' ),
			'types'           => array( 'Проживання', 'Пам’ятка', 'Враження', 'Ресторан', 'Магазин', 'Прокат', 'Приміщення', 'Транспорт' ),
			'units'           => array( 'особа', 'година', 'доба', 'тиждень' ),
		),
	);

	/** Kohdetyypit, as in Vfd_Fields::product_types(). */
	private const TYPES = array( 'accommodation', 'attraction', 'experience', 'restaurant', 'shop', 'rental_service', 'venue', 'transportation' );

	/** Units of a price. */
	private const UNITS = array( 'person', 'hour', 'day', 'week' );

	private const SOCIAL = array(
		'facebook'  => 'Facebook',
		'instagram' => 'Instagram',
		'youtube'   => 'YouTube',
		'tiktok'    => 'TikTok',
		'twitter'   => 'X',
		'linkedin'  => 'LinkedIn',
		'pinterest' => 'Pinterest',
		'vimeo'     => 'Vimeo',
	);

	/** Characters that start Markdown or HTML inside a line of text. */
	private const SPECIAL = '\\`*_~[]<>';

	public static function register(): void {
		add_filter( 'accept_markdown/output', array( self::class, 'append_fields' ), 10, 2 );
	}

	/** Filter callback: the Markdown of a kohde followed by its fields. Other posts pass through. */
	public static function append_fields( mixed $markdown, mixed $post = null ): mixed {
		if ( ! is_string( $markdown ) || ! $post instanceof WP_Post || $post->post_type !== Vfd_Store::POST_TYPE ) {
			return $markdown;
		}
		// Only a public kohde shows its fields, whatever the Markdown plugin decides to serve.
		if ( $post->post_status !== 'publish' || (string) $post->post_password !== '' || Vfd_Store::is_hidden( $post->ID ) ) {
			return $markdown;
		}
		$l = self::labels( Vfd_Lang::of_post( $post->ID ) );

		$extra    = self::prose( self::value( $post->ID, Vfd_Fields::EXTRA_INFO ) );
		$sections = array_filter(
			array(
				$extra === '' ? '' : '## ' . $l['extra'] . "\n\n" . $extra,
				self::section( $l['details'], self::details( $post->ID, $l ) ),
				self::hours_section( $post->ID, $l ),
				self::section( $l['contact'], self::contact( $post->ID, $l ) ),
				self::section( $l['links'], self::links( $post->ID, $l ) ),
			)
		);
		if ( ! $sections ) {
			return $markdown;
		}
		return rtrim( $markdown ) . "\n\n" . implode( "\n\n", $sections ) . "\n";
	}

	/** Labels of a language with the weekday, month, type and unit names keyed by their field value. */
	private static function labels( string $lang ): array {
		$l             = self::LABELS[ $lang ] ?? self::LABELS['en'];
		$l['weekdays'] = array_combine( Vfd_Fields::WEEKDAYS, $l['weekdays'] );
		$l['months']   = array_combine( Vfd_Fields::MONTHS, $l['months'] );
		$l['types']    = array_combine( self::TYPES, $l['types'] );
		$l['units']    = array_combine( self::UNITS, $l['units'] );
		return $l;
	}

	/* ------------------------------------------------------------ sections */

	/** @return string[] */
	private static function details( int $post_id, array $l ): array {
		$items = array(
			self::item( $l['type'], $l['types'][ self::value( $post_id, 'vfd_product_type' ) ] ?? '' ),
			self::item( $l['categories'], self::text( implode( ', ', self::categories( $post_id ) ) ) ),
		);
		foreach ( self::rows( $post_id, 'vfd_prices' ) as $row ) {
			$items[] = self::item( $l['price'], self::price( $row, $l ) );
		}
		$certificates = array();
		foreach ( self::rows( $post_id, 'vfd_certificates' ) as $row ) {
			$name           = self::sub( $row, 'vfd_certificates', 'name' );
			$certificates[] = self::link( $name, self::sub( $row, 'vfd_certificates', 'website_url' ) ) ?: self::text( $name );
		}
		$accessible = self::value( $post_id, 'vfd_accessible' );
		array_push(
			$items,
			self::item( $l['duration'], self::text( self::value( $post_id, 'vfd_duration' ) ) ),
			self::item( $l['group'], self::group_size( (int) self::value( $post_id, 'vfd_capacity_min' ), (int) self::value( $post_id, 'vfd_capacity_max' ), $l ) ),
			self::item( $l['available'], self::months( $post_id, $l ) ),
			self::item( $l['languages'], self::text( self::value( $post_id, 'vfd_service_languages' ) ) ),
			self::item( $l['accessible'], in_array( $accessible, array( 'yes', 'no' ), true ) ? $l[ $accessible ] : '' ),
			self::item( $l['certificates'], implode( ', ', array_filter( $certificates ) ) )
		);
		return array_values( array_filter( $items ) );
	}

	/** @return string[] Names of the kategoriat of a kohde. */
	private static function categories( int $post_id ): array {
		$ids   = wp_get_object_terms( $post_id, Vfd_Store::TAXONOMY, array( 'fields' => 'ids' ) );
		$names = array();
		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			$term = get_term( (int) $id, Vfd_Store::TAXONOMY );
			if ( $term instanceof WP_Term ) {
				$names[] = $term->name;
			}
		}
		return $names;
	}

	/** "180–290 € / vuorokausi", "15 € / henkilö", "maksuton", or '' when the row says nothing. */
	private static function price( array $row, array $l ): string {
		$amounts = array();
		foreach ( array( 'from', 'to' ) as $name ) {
			$amount = self::sub( $row, 'vfd_prices', $name );
			if ( is_numeric( $amount ) && (float) $amount > 0 ) {
				$amounts[] = str_replace( '.', $l['decimal'], $amount );
			}
		}
		if ( ! $amounts ) {
			$type = self::sub( $row, 'vfd_prices', 'type' );
			return in_array( $type, array( 'free', 'chargeable' ), true ) ? $l[ $type ] : '';
		}
		$unit = $l['units'][ self::sub( $row, 'vfd_prices', 'unit' ) ] ?? '';
		return implode( '–', array_unique( $amounts ) ) . ' €' . ( $unit === '' ? '' : ' / ' . $unit );
	}

	private static function group_size( int $min, int $max, array $l ): string {
		return match ( true ) {
			$min > 0 && $max > 0 => $min === $max ? (string) $max : $min . '–' . $max,
			$min > 0             => sprintf( $l['at_least'], $min ),
			$max > 0             => sprintf( $l['at_most'], $max ),
			default              => '',
		};
	}

	/** "toukokuu–elokuu", "tammikuu–helmikuu, kesäkuu", or "ympäri vuoden" for all twelve. */
	private static function months( int $post_id, array $l ): string {
		$chosen = Vfd_Fields::get( $post_id, 'vfd_available_months' );
		$chosen = array_intersect( Vfd_Fields::MONTHS, is_array( $chosen ) ? $chosen : array() );
		if ( count( $chosen ) === count( Vfd_Fields::MONTHS ) ) {
			return $l['year_round'];
		}
		$runs = self::runs( Vfd_Fields::MONTHS, array_fill_keys( $chosen, '' ) );
		return implode( ', ', array_map( static fn( $run ) => self::span( $run, $l['months'] ), $runs ) );
	}

	private static function hours_section( int $post_id, array $l ): string {
		$by_day = array();
		foreach ( self::rows( $post_id, 'vfd_opening_hours' ) as $row ) {
			$day = self::sub( $row, 'vfd_opening_hours', 'weekday' );
			if ( isset( $l['weekdays'][ $day ] ) ) {
				$by_day[ $day ][] = self::open_text( $row, 'vfd_opening_hours', $l );
			}
		}
		$by_day = array_map( static fn( $times ) => implode( ', ', array_unique( $times ) ), $by_day );
		$hours  = array_map( static fn( $run ) => self::span( $run, $l['weekdays'] ) . ': ' . $run[2], self::runs( Vfd_Fields::WEEKDAYS, $by_day ) );

		$exceptions = array();
		foreach ( self::rows( $post_id, 'vfd_hours_exceptions' ) as $row ) {
			$date  = self::date( self::sub( $row, 'vfd_hours_exceptions', 'date' ) );
			$start = self::date( self::sub( $row, 'vfd_hours_exceptions', 'start' ) );
			$end   = self::date( self::sub( $row, 'vfd_hours_exceptions', 'end' ) );
			$when  = $date;
			if ( $when === '' ) {
				$when = $start !== '' && $end !== '' && $start !== $end ? $start . ' – ' . $end : ( $start ?: $end );
				$day  = $l['weekdays'][ self::sub( $row, 'vfd_hours_exceptions', 'weekday' ) ] ?? '';
				$when = $when !== '' && $day !== '' ? $when . ', ' . $day : $when;
			}
			if ( $when !== '' ) {
				$exceptions[] = $when . ': ' . self::open_text( $row, 'vfd_hours_exceptions', $l );
			}
		}

		$parts = array_filter( array( self::list_of( $hours ), self::section( $l['exceptions'], $exceptions, 3 ) ) );
		return $parts ? '## ' . $l['hours'] . "\n\n" . implode( "\n\n", $parts ) : '';
	}

	/** "09:00–17:00", "avoinna" when open without times, "suljettu". */
	private static function open_text( array $row, string $field, array $l ): string {
		if ( ! (int) self::sub( $row, $field, 'open' ) ) {
			return $l['closed'];
		}
		$opens  = self::time( self::sub( $row, $field, 'opens' ) );
		$closes = self::time( self::sub( $row, $field, 'closes' ) );
		return $opens !== '' && $closes !== '' ? $opens . '–' . $closes : $l['open'];
	}

	/** @return string[] */
	private static function contact( int $post_id, array $l ): array {
		$address = array_filter(
			array(
				self::value( $post_id, 'vfd_street_address' ),
				trim( self::value( $post_id, 'vfd_postal_code' ) . ' ' . self::value( $post_id, 'vfd_city' ) ),
			)
		);
		$lat     = self::value( $post_id, 'vfd_latitude' );
		$lng     = self::value( $post_id, 'vfd_longitude' );
		return array_values(
			array_filter(
				array(
					self::item( $l['company'], self::text( self::value( $post_id, 'vfd_company_name' ) ) ),
					self::item( $l['phone'], self::text( self::value( $post_id, 'vfd_phone' ) ) ),
					self::item( $l['email'], self::text( self::value( $post_id, 'vfd_email' ) ) ),
					self::item( $l['address'], self::text( implode( ', ', $address ) ) ),
					self::item( $l['coordinates'], is_numeric( $lat ) && is_numeric( $lng ) ? $lat . ', ' . $lng : '' ),
				)
			)
		);
	}

	/** @return string[] */
	private static function links( int $post_id, array $l ): array {
		$website = self::value( $post_id, 'vfd_website_url' );
		$company = self::value( $post_id, 'vfd_company_website' );
		$links   = array(
			self::link( $l['website'], $website ),
			self::link( $l['webshop'], self::value( $post_id, 'vfd_webshop_url' ) ),
			$company === $website ? '' : self::link( $l['company_website'], $company ),
		);
		foreach ( self::rows( $post_id, 'vfd_social_links' ) as $row ) {
			$links[] = self::link( self::SOCIAL[ self::sub( $row, 'vfd_social_links', 'type' ) ] ?? '', self::sub( $row, 'vfd_social_links', 'url' ) );
		}
		foreach ( self::rows( $post_id, 'vfd_videos' ) as $row ) {
			$title   = self::sub( $row, 'vfd_videos', 'title' );
			$links[] = self::link( $title === '' ? $l['video'] : $l['video'] . ': ' . $title, self::sub( $row, 'vfd_videos', 'url' ) );
		}
		foreach ( self::rows( $post_id, Vfd_Fields::EXTRA_LINKS ) as $row ) {
			$links[] = self::link( self::sub( $row, Vfd_Fields::EXTRA_LINKS, 'title' ), self::sub( $row, Vfd_Fields::EXTRA_LINKS, 'url' ) );
		}
		return array_values( array_filter( $links ) );
	}

	/* ------------------------------------------------------------ field values */

	/** A one-value field as a trimmed string, '' when it has no value. */
	private static function value( int $post_id, string $name ): string {
		$value = Vfd_Fields::get( $post_id, $name );
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/** @return array<int, array<string, mixed>> Rows of a repeater field. */
	private static function rows( int $post_id, string $name ): array {
		$rows = Vfd_Fields::get( $post_id, $name );
		return is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
	}

	/** A sub field of a repeater row. The sync writes rows keyed by name, ACF returns raw rows keyed by field key. */
	private static function sub( array $row, string $field, string $name ): string {
		$value = $row[ $name ] ?? $row[ Vfd_Fields::key( $field . '_' . $name ) ] ?? '';
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/** "9:00:00" or "09.00" as "09:00", '' when the value is not a time. */
	private static function time( string $value ): string {
		return preg_match( '/^(\d{1,2})[:.](\d{2})/', $value, $m ) ? sprintf( '%02d:%02d', $m[1], $m[2] ) : '';
	}

	/** "20261224" (ACF) or "2026-12-24..." (DataHub) as "2026-12-24", '' when the value is not a date. */
	private static function date( string $value ): string {
		if ( preg_match( '/^(\d{4})-?(\d{2})-?(\d{2})/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		return '';
	}

	/**
	 * Consecutive keys that have the same value, as runs.
	 *
	 * @param string[]              $order  Every key in its natural order.
	 * @param array<string, string> $values Key => value. A key without a value ends a run.
	 * @return array<int, array{0: string, 1: string, 2: string}> First key, last key, value.
	 */
	private static function runs( array $order, array $values ): array {
		$runs = array();
		$open = false;
		foreach ( $order as $key ) {
			if ( ! isset( $values[ $key ] ) ) {
				$open = false;
				continue;
			}
			$last = count( $runs ) - 1;
			if ( $open && $runs[ $last ][2] === $values[ $key ] ) {
				$runs[ $last ][1] = $key;
			} else {
				$runs[] = array( $key, $key, $values[ $key ] );
			}
			$open = true;
		}
		return $runs;
	}

	/** "maanantai–perjantai", or "lauantai" for a run of one. */
	private static function span( array $run, array $names ): string {
		return $run[0] === $run[1] ? $names[ $run[0] ] : $names[ $run[0] ] . '–' . $names[ $run[1] ];
	}

	/* ------------------------------------------------------------ Markdown */

	/** @param string[] $items Lines that are already safe Markdown. */
	private static function list_of( array $items ): string {
		return $items ? '- ' . implode( "\n- ", $items ) : '';
	}

	/** @param string[] $items Lines that are already safe Markdown. */
	private static function section( string $heading, array $items, int $level = 2 ): string {
		return $items ? str_repeat( '#', $level ) . ' ' . $heading . "\n\n" . self::list_of( $items ) : '';
	}

	/** "Label: value" for a value that is already safe Markdown, '' without a value. */
	private static function item( string $label, string $value ): string {
		return $value !== '' ? $label . ': ' . $value : '';
	}

	/** A field value on one line, with the characters that would start Markdown or HTML escaped. */
	private static function text( string $value ): string {
		return addcslashes( trim( (string) preg_replace( '/\s+/u', ' ', $value ) ), self::SPECIAL );
	}

	/** Escape what would start a list, a heading or a heading underline at the start of a line of prose. A text() value never starts a line: it follows a label or sits in a link. */
	private static function line_starts( string $text ): string {
		$text = (string) preg_replace( '/^([-+=#])/m', '\\\\$1', $text );
		return (string) preg_replace( '/^(\d{1,9})([.)])/m', '$1\\\\$2', $text );
	}

	/** "[label](address)" for an http or https address, '' for anything else. Without a label the host is the label. */
	private static function link( string $label, string $url ): string {
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( $url === '' ) {
			return '';
		}
		$url   = strtr(
			$url,
			array(
				' ' => '%20',
				'(' => '%28',
				')' => '%29',
				'<' => '%3C',
				'>' => '%3E',
			)
		);
		$label = self::text( $label ) ?: self::text( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return '[' . $label . '](' . $url . ')';
	}

	/**
	 * The lisätietoa text (HTML from the editor) as Markdown text: paragraphs,
	 * line breaks, list items and links are kept, everything else is text.
	 */
	private static function prose( string $html ): string {
		if ( $html === '' ) {
			return '';
		}
		$links = array();
		$html  = str_replace( array( "\x02", "\x03", "\x04", "\r" ), '', $html );
		$html  = (string) preg_replace_callback(
			'#<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
			static function ( array $m ) use ( &$links ): string {
				$label   = self::plain( $m[3] );
				$links[] = self::link( $label, self::plain( $m[2] ) ) ?: self::text( $label );
				return "\x02" . ( count( $links ) - 1 ) . "\x03";
			},
			$html
		);
		$html  = (string) preg_replace( '#<br\s*/?>#i', "\n", $html );
		$html  = (string) preg_replace( '#<li\b[^>]*>#i', "\x04", $html );
		$html  = (string) preg_replace( '#</li>#i', "\n", $html );
		$html  = (string) preg_replace( '#</?(p|div|h[1-6]|ul|ol|blockquote)\b[^>]*>#i', "\n\n", $html );
		$text  = addcslashes( self::plain( $html ), self::SPECIAL );
		$text  = implode( "\n", array_map( 'trim', explode( "\n", $text ) ) );
		$text  = str_replace( "\x04", '- ', self::line_starts( $text ) );
		$text  = (string) preg_replace_callback( '/\x02(\d+)\x03/', static fn( array $m ) => $links[ (int) $m[1] ] ?? '', $text );
		return trim( (string) preg_replace( '/\n{3,}/', "\n\n", $text ) );
	}

	/** HTML as text: no tags, scripts or styles, entities as characters. */
	private static function plain( string $html ): string {
		return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}
