<?php

/**
 * Thin GraphQL client for the Visit Finland DataHub API on top of the
 * WordPress HTTP API.
 *
 * Every product query excludes events (`type` is not `event`): events are
 * handled by another service. Results are arrays of products or a WP_Error
 * with code vfd_http_<status> (data: status), vfd_graphql or vfd_bad_json.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Vfd_Client {

	public const PAGE_SIZE = 50;

	/**
	 * Fields fetched for every product. Deprecated fields (urlPrimary,
	 * webshopUrlPrimary, openingHours, duration, durationType) are not used:
	 * productInformations.url/webshopUrl, businessHours and productDuration
	 * replace them.
	 */
	public const PRODUCT_FIELDS = <<<'GRAPHQL'
	id type updatedAt accessible
	company { businessName officialName websiteUrl }
	contactDetails { email phone }
	postalAddresses { streetName postalCode city location postalArea { cityCode } }
	productInformations { language name description url webshopUrl }
	productImages { id originalUrl largeUrl altText copyright coverPhoto orderIndex filename }
	productPricings { fromPrice toPrice pricingType pricingUnit }
	socialMedia { socialMediaLinks { linkType verifiedLink { url } } }
	businessHours { default { weekday open opens closes } exceptions { start end openingHours { weekday open opens closes date } } }
	productAvailableMonths { month }
	productDuration { weeks days hours minutes }
	productCapacities { min max }
	productAvailabilityLanguages { language }
	productCertificates { certificate certificateDetails { name description logoUrl websiteUrl } }
	productVideos { title url }
	productTags { tag }
	GRAPHQL;

	private readonly string $url;
	private readonly string $api_key;
	private readonly int $timeout;
	private int $request_count = 0;

	public function __construct( ?string $url = null, ?string $api_key = null, int $timeout = 30 ) {
		$this->url     = $url ?? Vfd_Settings::api_url();
		$this->api_key = $api_key ?? Vfd_Settings::api_key();
		$this->timeout = $timeout;
	}

	public function request_count(): int {
		return $this->request_count;
	}

	/**
	 * POST one GraphQL query.
	 *
	 * @return array|WP_Error The `data` member of the response.
	 */
	public function query( string $query, array $variables = array() ): array|WP_Error {
		if ( $this->api_key === '' ) {
			return new WP_Error( 'vfd_no_api_key', 'DataHub API key is not configured.' );
		}
		$body = array( 'query' => $query );
		if ( $variables ) {
			$body['variables'] = $variables;
		}

		++$this->request_count;
		$response = wp_remote_post(
			$this->url,
			array(
				'timeout' => $this->timeout,
				'headers' => array(
					'Content-Type'              => 'application/json',
					'Accept'                    => 'application/json',
					'ocp-apim-subscription-key' => $this->api_key,
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'vfd_http_0', 'DataHub request failed: ' . $response->get_error_message(), array( 'status' => 0 ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );
		if ( $code < 200 || $code >= 300 ) {
			$detail = is_array( $data ) ? (string) ( $data['message'] ?? '' ) : '';
			return new WP_Error( 'vfd_http_' . $code, sprintf( 'DataHub API %d: %s', $code, $detail !== '' ? $detail : substr( $raw, 0, 200 ) ), array( 'status' => $code ) );
		}
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'vfd_bad_json', 'DataHub API returned invalid JSON.' );
		}
		if ( ! empty( $data['errors'] ) ) {
			$messages = array_map( static fn( $e ) => is_array( $e ) ? (string) ( $e['message'] ?? '' ) : (string) $e, (array) $data['errors'] );
			return new WP_Error( 'vfd_graphql', 'DataHub GraphQL error: ' . implode( '; ', array_filter( $messages ) ), array( 'status' => $code ) );
		}
		return is_array( $data['data'] ?? null ) ? $data['data'] : array();
	}

	/**
	 * One page of products matching a where expression, events excluded, in
	 * id order. Pages are keyed by the last id of the previous page ($after),
	 * not by an offset: a product that leaves or arrives between two pages
	 * then moves no other product past a page boundary.
	 *
	 * @return array[]|WP_Error
	 */
	public function products( array $where, string $after = '', int $limit = self::PAGE_SIZE ): array|WP_Error {
		$query = 'query Products($where: hasuradb_product_bool_exp!, $limit: Int!) { product(where: $where, limit: $limit, order_by: {id: asc}) { ' . self::PRODUCT_FIELDS . ' } }';
		$and   = array( array( 'type' => array( '_neq' => 'event' ) ), $where );
		if ( $after !== '' ) {
			$and[] = array( 'id' => array( '_gt' => $after ) );
		}
		$data = $this->query(
			$query,
			array(
				'where' => array( '_and' => $and ),
				'limit' => $limit,
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return array_values( array_filter( (array) ( $data['product'] ?? array() ), 'is_array' ) );
	}

	/**
	 * Products of the municipality or on the tuo aina -lista.
	 *
	 * @param string   $city_code  Statistics Finland municipality code, '' for none.
	 * @param string[] $always_ids Tuo aina -lista.
	 * @param string   $since      ISO 8601 time: only products changed after it. '' for all.
	 * @param string   $after      Last id of the previous page, '' for the first page.
	 * @return array[]|WP_Error
	 */
	public function selected_products( string $city_code, array $always_ids, string $since, string $after = '', int $limit = self::PAGE_SIZE ): array|WP_Error {
		$selection = array();
		if ( $city_code !== '' ) {
			$selection[] = array( 'postalAddresses' => array( 'postalArea' => array( 'cityCode' => array( '_eq' => $city_code ) ) ) );
		}
		if ( $always_ids ) {
			$selection[] = array( 'id' => array( '_in' => array_values( $always_ids ) ) );
		}
		if ( ! $selection ) {
			return array();
		}
		$where = array( '_or' => $selection );
		if ( $since !== '' ) {
			$where = array( '_and' => array( $where, self::changed_since( $since ) ) );
		}
		return $this->products( $where, $after, $limit );
	}

	/**
	 * A product changed after $since. Price, address, month, tag and capacity
	 * changes bump the product's own updatedAt, but text (productInformations)
	 * and duration changes do not always do so (checked against 3000 products
	 * on 2026-11-02), so their own timestamps are included. Images have no
	 * timestamp: the weekly full sync picks up image-only changes.
	 */
	public static function changed_since( string $since ): array {
		$gt = array( 'updatedAt' => array( '_gt' => $since ) );
		return array(
			'_or' => array(
				$gt,
				array( 'productInformations' => $gt ),
				array( 'productDuration' => $gt ),
			),
		);
	}

	/** Quick connectivity and key check. */
	public function ping(): true|WP_Error {
		$result = $this->query( 'query { product(limit: 1) { id } }' );
		return is_wp_error( $result ) ? $result : true;
	}
}
