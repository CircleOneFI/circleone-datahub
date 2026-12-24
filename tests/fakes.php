<?php
/**
 * Fakes for the two seams of Vfd_Sync: a DataHub client serving fixture
 * products and a translator that records texts and charges real costs.
 */

declare(strict_types=1);

/**
 * Serves products like DataHub would for selected_products(): municipality
 * or tuo aina -lista, changed since, events excluded, pages by offset.
 */
final class Fake_Client extends Vfd_Client {

	/** @var array[] Every product "in DataHub". */
	public array $products = array();
	/** @var array<int, WP_Error> Errors returned by the next calls, in order. */
	public array $errors = array();
	/** @var array<int, array> Arguments of each call. */
	public array $calls = array();
	/** Called on each request, to act like another worker or an admin in the middle of a tick. */
	public ?Closure $during = null;
	private int $count      = 0;

	public function __construct( array $products = array() ) {
		$this->products = $products;
	}

	public function request_count(): int {
		return $this->count;
	}

	public function selected_products( string $city_code, array $always_ids, string $since, string $after = '', int $limit = self::PAGE_SIZE ): array|WP_Error {
		++$this->count;
		$this->calls[] = compact( 'city_code', 'always_ids', 'since', 'after', 'limit' );
		if ( $this->during ) {
			( $this->during )( $this );
		}
		if ( $this->errors ) {
			return array_shift( $this->errors );
		}
		$out = array();
		foreach ( $this->products as $p ) {
			if ( $p['type'] === 'event' ) {
				continue;
			}
			$in_city = $city_code !== '' && in_array( $city_code, array_map( static fn( $a ) => $a['postalArea']['cityCode'] ?? '', $p['postalAddresses'] ), true );
			if ( ! $in_city && ! in_array( $p['id'], $always_ids, true ) ) {
				continue;
			}
			if ( $since !== '' && strtotime( $p['updatedAt'] ) <= strtotime( $since ) ) {
				continue;
			}
			if ( $after !== '' && strcmp( $p['id'], $after ) <= 0 ) {
				continue;
			}
			$out[] = $p;
		}
		usort( $out, static fn( $a, $b ) => strcmp( $a['id'], $b['id'] ) );
		return array_slice( $out, 0, $limit );
	}

	public function ping(): true|WP_Error {
		return true;
	}
}

/**
 * Translator fake: the real budget and counting logic of Vfd_Translator,
 * with the DeepL call replaced by "<TARGET>:<text>".
 */
final class Fake_Translator extends Vfd_Translator {

	public static bool $available = true;
	/** Like a service that gives back escaped markup as markup: the translation is entity-decoded. */
	public static bool $decodes = false;
	/** Called before each request to the service, to look at the site in the middle of a run. */
	public static ?Closure $before = null;
	/** @var array<int, array{source: string, target: string, text: string}> Every string sent. */
	public static array $sent = array();

	public static function reset(): void {
		self::$available = true;
		self::$decodes   = false;
		self::$before    = null;
		self::$sent      = array();
	}

	public static function is_available(): bool {
		return self::$available;
	}

	protected function machine_translate( array $strings, string $source, string $target ): array|WP_Error {
		if ( self::$before ) {
			( self::$before )();
		}
		foreach ( $strings as $text ) {
			self::$sent[] = array(
				'source' => $source,
				'target' => $target,
				'text'   => $text,
			);
		}
		return array_map( static fn( $t ) => strtoupper( $target ) . ':' . ( self::$decodes ? html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : $t ), $strings );
	}

	/** @return string[] Target languages of the strings sent, one per string. */
	public static function targets(): array {
		return array_map( static fn( $s ) => $s['target'], self::$sent );
	}
}

/** Fresh site, settings and fakes for a sync test. Returns the fake client. */
function sync_setup( array $products, array $settings = array(), bool $polylang = true ): Fake_Client {
	wp_reset_world();
	$GLOBALS['wpt']['pll']['active'] = $polylang;
	Fake_Translator::reset();
	Vfd_Sync::$clock = null;
	Vfd_Tree::flush_cache();
	add_filter( 'post_type_link', array( 'Vfd_Travel_Page', 'filter_link' ) );
	Vfd_Editor::register();
	Vfd_Markdown::register();
	Vfd_Lang::register();
	Vfd_Images::register();
	Vfd_Fields::register(); // as on acf/include_fields: field keys are known to ACF
	Vfd_Settings::update(
		array_merge(
			array(
				'api_key'     => 'test-key',
				'city_code'   => '783',
				'char_budget' => 0,
			),
			$settings
		)
	);
	$client                       = new Fake_Client( $products );
	Vfd_Sync::$retry_delay        = 0;
	Vfd_Sync::$client_factory     = static fn() => $client;
	Vfd_Sync::$translator_factory = static fn( ?int $budget ) => new Fake_Translator( $budget );
	return $client;
}

/** Run a whole sync of a mode synchronously and return the final state. */
function run_sync( Vfd_Sync_Mode $mode = Vfd_Sync_Mode::Full ): array {
	Vfd_Sync::start( $mode, false );
	return Vfd_Sync::run_to_completion();
}
