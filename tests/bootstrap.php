<?php
/**
 * In-memory stand-ins for WordPress, ACF Pro, Polylang and the media
 * library, so the plugin's own classes run unchanged without installing
 * anything. Only what the plugin calls is here.
 */

declare(strict_types=1);

define( 'ABSPATH', '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'ACF_PRO', true );

/* ------------------------------------------------------------ test world */

/** Reset everything to an empty site with Polylang languages fi, en, uk. */
function wp_reset_world(): void {
	$GLOBALS['wpt'] = array(
		'options'   => array(),
		'posts'     => array(),      // id => WP_Post
		'meta'      => array(),      // id => key => value
		'terms'     => array(),      // term id => ['taxonomy', 'name', 'lang']
		'term_meta' => array(),      // term id => key => value
		'relations' => array(),      // post id => taxonomy => term ids
		'next_id'   => 1,
		'cron'      => array(),      // hook => ['ts' => int, 'args' => array][]
		'mail'      => array(),
		'filters'   => array(),      // hook => priority => callable[]
		'actions'   => array(),      // fired action names
		'is_admin'  => false,
		'is_rest'   => false,
		'queried'   => 0,            // queried object id
		'preview'   => false,        // the request is a preview
		'redirects' => array(),      // ['location' => string, 'status' => int][] of wp_safe_redirect()
		'user'      => null,         // logged-in user ['id' => int, 'caps' => string[]]; null as in cron and WP-CLI
		'pll'       => array(
			'active'      => true,
			'languages'   => array( 'fi', 'en', 'uk' ),
			'default'     => 'fi',
			'current'     => 'fi',
			'post_lang'   => array(), // post id => slug
			'groups'      => array(), // post id => group id
			'term_groups' => array(), // term id => lang => term id
			'media'       => false,   // Polylang's "media translation": images have languages
		),
		'downloads' => array(),      // urls passed to media_sideload_image
		'fail_urls' => array(),      // urls that fail to download
	);
	add_filter( 'vfd_log_file', static fn() => '/dev/null' );
}

/* ------------------------------------------------------------ basics */

function __( $text, $domain = null ) {
	return $text;
}
function esc_html__( $text, $domain = null ) {
	return esc_html( $text );
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}
function esc_attr( $text ) {
	return esc_html( $text );
}
function esc_url( $url ) {
	return (string) $url;
}
/** Like WordPress: script and style blocks go with their content, other tags without it. */
function wp_strip_all_tags( $text, $remove_breaks = false ) {
	$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
	$text = strip_tags( (string) $text );
	if ( $remove_breaks ) {
		$text = preg_replace( '/[\r\n\t ]+/', ' ', $text );
	}
	return trim( (string) $text );
}
/**
 * Like WordPress: a less-than sign that opens no tag becomes &lt;, tags are
 * stripped, white space collapses to one space unless line breaks are kept,
 * and percent-encoded octets are removed.
 */
function _sanitize_text_fields( $str, $keep_newlines = false ) {
	$filtered = (string) $str;
	if ( str_contains( $filtered, '<' ) ) {
		$filtered = (string) preg_replace_callback( '%<[^>]*?((?=<)|>|$)%', static fn( $m ) => str_contains( $m[0], '>' ) ? $m[0] : esc_html( $m[0] ), $filtered );
		$filtered = wp_strip_all_tags( $filtered, false );
		$filtered = str_replace( "<\n", "&lt;\n", $filtered );
	}
	if ( ! $keep_newlines ) {
		$filtered = (string) preg_replace( '/[\r\n\t ]+/', ' ', $filtered );
	}
	$filtered = trim( $filtered );
	$found    = false;
	while ( preg_match( '/%[a-f0-9]{2}/i', $filtered, $match ) ) {
		$filtered = str_replace( $match[0], '', $filtered );
		$found    = true;
	}
	return $found ? trim( (string) preg_replace( '/ +/', ' ', $filtered ) ) : $filtered;
}
/**
 * Enough of wp_kses_post() for the tests: script-like elements, event
 * handler attributes and javascript: addresses go. Real kses is checked on
 * the Local site.
 */
function wp_kses_post( $data ) {
	$data = preg_replace( '#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1\s*>#is', '', (string) $data );
	$data = preg_replace( '#</?(script|style|iframe|object|embed)\b[^>]*>#i', '', $data );
	$data = preg_replace( '#\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $data );
	return preg_replace( '#\b(href|src)\s*=\s*(["\']?)\s*javascript:[^"\'\s>]*\2#i', '$1=""', $data );
}
function sanitize_key( $key ) {
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function sanitize_text_field( $str ) {
	return _sanitize_text_fields( $str, false );
}
function sanitize_textarea_field( $str ) {
	return _sanitize_text_fields( $str, true );
}
/**
 * Like WordPress's esc_url(): a space becomes %20 (only leading ones are
 * trimmed), an address without a scheme gets http://, and an address whose
 * scheme is not allowed comes back empty.
 */
function esc_url_raw( $url, $protocols = null ) {
	$url = (string) $url;
	if ( $url === '' ) {
		return '';
	}
	$url = str_replace( ' ', '%20', ltrim( $url ) );
	$url = (string) preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\x80-\xff]|i', '', $url );
	if ( ! str_contains( $url, ':' ) && ! in_array( $url[0] ?? '', array( '/', '#', '?' ), true ) ) {
		$url = 'http://' . $url;
	}
	$allowed = $protocols ?? array( 'http', 'https', 'ftp', 'mailto', 'tel' );
	if ( preg_match( '/^([a-z][a-z0-9+.-]*):/i', $url, $m ) && ! in_array( strtolower( $m[1] ), $allowed, true ) ) {
		return '';
	}
	return $url;
}
function is_user_logged_in() {
	return $GLOBALS['wpt']['user'] !== null;
}
function get_current_user_id() {
	return (int) ( $GLOBALS['wpt']['user']['id'] ?? 0 );
}
/**
 * Like WordPress for posts of capability type "post": the meta capabilities
 * edit_post and publish_post map to the primitive ones by author and status.
 */
function current_user_can( $capability, ...$args ) {
	return wpt_user_can( $GLOBALS['wpt']['user'], $capability, ...$args );
}
/** Any user log_in() created, logged in or not. */
function user_can( $user, $capability, ...$args ) {
	$id = is_object( $user ) ? (int) $user->ID : (int) $user;
	return wpt_user_can(
		isset( $GLOBALS['wpt']['users'][ $id ] ) ? array(
			'id'   => $id,
			'caps' => $GLOBALS['wpt']['users'][ $id ],
		) : null,
		$capability,
		...$args
	);
}
function wpt_user_can( ?array $user, $capability, ...$args ) {
	if ( $user === null ) {
		return false;
	}
	// Polylang Pro's machine translation mapper: everyone may, unless
	// PLL_ENABLE_MACHINE_TRANSLATION_CAPABILITIES is set; administrators always may.
	if ( $capability === 'machine_translate' && ( empty( $GLOBALS['wpt']['pll']['mt_capabilities'] ) || in_array( 'manage_options', (array) $user['caps'], true ) ) ) {
		return true;
	}
	$needed = array( $capability );
	$post   = isset( $args[0] ) ? get_post( (int) $args[0] ) : null;
	if ( $capability === 'read_post' ) {
		if ( $post && $post->post_status === 'publish' ) {
			return true; // every role has "read"
		}
		// Like map_meta_cap(): an unpublished post is read by those who may edit it. A private
		// one needs read_private_posts, which the test roles have together with edit_private_posts.
		$capability = 'edit_post';
	}
	if ( $capability === 'publish_post' ) {
		$needed = array( 'publish_posts' );
	} elseif ( $capability === 'edit_post' ) {
		if ( $post && $post->post_type === 'revision' ) {
			$post = get_post( (int) $post->post_parent ); // like map_meta_cap(): a revision is edited as its post
		}
		if ( ! $post ) {
			return false;
		}
		$published = in_array( $post->post_status, array( 'publish', 'future' ), true );
		if ( $post->post_author === (int) $user['id'] ) {
			$needed = array( $published ? 'edit_published_posts' : 'edit_posts' );
		} else {
			$needed = array( 'edit_others_posts' );
			if ( $published ) {
				$needed[] = 'edit_published_posts';
			} elseif ( $post->post_status === 'private' ) {
				$needed[] = 'edit_private_posts';
			}
		}
	}
	return ! array_diff( $needed, (array) $user['caps'] );
}
function sanitize_email( $email ) {
	return trim( (string) $email );
}
function add_settings_error( $setting, $code, $message, $type = 'error' ) {
	$GLOBALS['wpt']['settings_errors'][] = compact( 'code', 'message', 'type' );
}
function is_email( $email ) {
	return (bool) filter_var( $email, FILTER_VALIDATE_EMAIL );
}
function wp_json_encode( $data, $flags = 0 ) {
	return json_encode( $data, $flags | JSON_UNESCAPED_UNICODE );
}
function wp_slash( $v ) {
	return $v;
}
function wp_date( $format, $ts = null ) {
	return date( $format, $ts ?? time() );
}
function wp_generate_password( $len = 12, $special = true ) {
	return substr( md5( (string) mt_rand() ), 0, $len );
}
function get_bloginfo( $show = '' ) {
	return 'version' === $show ? $GLOBALS['vfd_test_wp_version'] : 'Säkylän kunta';
}
function wp_specialchars_decode( $text, $quote = 0 ) {
	return html_entity_decode( (string) $text, ENT_QUOTES );
}
function wp_nonce_url( $url, $action = -1 ) {
	return $url . ( str_contains( (string) $url, '?' ) ? '&' : '?' ) . '_wpnonce=nonce';
}
/** Like WordPress: null when the user may not edit the post. */
function get_edit_post_link( $post = 0, $context = 'display' ) {
	$post = get_post( $post );
	if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
		return null;
	}
	return admin_url( 'post.php?post=' . $post->ID . ( 'display' === $context ? '&amp;' : '&' ) . 'action=edit' );
}
function admin_url( $path = '' ) {
	return 'http://example.test/wp-admin/' . $path;
}
function home_url( $path = '' ) {
	return 'http://example.test/' . ltrim( (string) $path, '/' );
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( (string) $url, $component );
}
function wp_mkdir_p( $dir ) {
	return true;
}
function get_locale() {
	return 'fi';
}
function absint( $v ) {
	return abs( (int) $v );
}
function wp_unslash( $v ) {
	return is_string( $v ) ? stripslashes( $v ) : $v;
}
function remove_accents( $s ) {
	return strtr(
		(string) $s,
		array(
			'ä' => 'a',
			'ö' => 'o',
			'å' => 'a',
			'Ä' => 'A',
			'Ö' => 'O',
			'Å' => 'A',
			'é' => 'e',
		)
	);
}
function sanitize_title( $title ) {
	return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( (string) $title ) ) ), '-' );
}
function is_admin() {
	return $GLOBALS['wpt']['is_admin'];
}
function wp_is_serving_rest_request() {
	return $GLOBALS['wpt']['is_rest'];
}
function wp_doing_cron() {
	return false;
}
function did_action( $hook ) {
	return 1;
}
function get_the_ID() {
	return $GLOBALS['wpt']['queried'] ?: false;
}
function is_singular( $type = '' ) {
	$p = get_post( $GLOBALS['wpt']['queried'] );
	return $p && ( $type === '' || $p->post_type === $type );
}
function get_queried_object() {
	return get_post( $GLOBALS['wpt']['queried'] );
}
function is_preview() {
	return $GLOBALS['wpt']['preview'];
}
/** Recorded, and false as when a filter cancels the redirect, so the caller does not exit. */
function wp_safe_redirect( $location, $status = 302, $x_redirect_by = 'WordPress' ) {
	$GLOBALS['wpt']['redirects'][] = array(
		'location' => (string) $location,
		'status'   => (int) $status,
	);
	return false;
}

/* ------------------------------------------------------------ hooks */

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['wpt']['filters'][ $hook ][ $priority ][] = $callback;
	ksort( $GLOBALS['wpt']['filters'][ $hook ] );
	return true;
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	return add_filter( $hook, $callback, $priority );
}
function remove_action( $hook, $callback, $priority = 10 ) {
	$callbacks                                       = $GLOBALS['wpt']['filters'][ $hook ][ $priority ] ?? array();
	$GLOBALS['wpt']['filters'][ $hook ][ $priority ] = array_values( array_filter( $callbacks, static fn( $cb ) => $cb !== $callback ) );
	return count( $callbacks ) !== count( $GLOBALS['wpt']['filters'][ $hook ][ $priority ] );
}
/** Callbacks of a hook in priority order, like WP_Hook. */
function wpt_callbacks( string $hook ): array {
	return array_merge( ...array_values( $GLOBALS['wpt']['filters'][ $hook ] ?? array() ) );
}
function apply_filters( $hook, $value, ...$args ) {
	$GLOBALS['wpt_current_filter'][] = $hook;
	try {
		foreach ( wpt_callbacks( $hook ) as $cb ) {
			$value = $cb( $value, ...$args );
		}
	} finally {
		array_pop( $GLOBALS['wpt_current_filter'] );
	}
	return $value;
}
function do_action( $hook, ...$args ) {
	$GLOBALS['wpt']['actions'][]     = $hook;
	$GLOBALS['wpt_current_filter'][] = $hook;
	try {
		foreach ( wpt_callbacks( $hook ) as $cb ) {
			$cb( ...$args );
		}
	} finally {
		array_pop( $GLOBALS['wpt_current_filter'] );
	}
}
/** Like WordPress: whether a hook is running, or any hook when none is named. */
function doing_action( $hook = null ) {
	$stack = $GLOBALS['wpt_current_filter'] ?? array();
	return $hook === null ? (bool) $stack : in_array( $hook, $stack, true );
}
function wp_cache_delete( $key, $group = '' ) {
	return true;
}
/** The stub keeps no post cache, so there is nothing to clear. */
function clean_post_cache( $post ) {
}

/* ------------------------------------------------------------ options, cron, mail */

function get_option( $key, $default_value = false ) {
	return array_key_exists( $key, $GLOBALS['wpt']['options'] ) ? $GLOBALS['wpt']['options'][ $key ] : $default_value;
}
/** Like WordPress: sanitize_option_{$key}, an unchanged value is not written, a missing option goes through add_option() (sanitised again). */
function update_option( $key, $value, $autoload = null ) {
	$value = apply_filters( 'sanitize_option_' . $key, $value, $key );
	if ( ! array_key_exists( $key, $GLOBALS['wpt']['options'] ) ) {
		return add_option( $key, $value, '', $autoload );
	}
	$old = $GLOBALS['wpt']['options'][ $key ];
	if ( $old === $value ) {
		return false;
	}
	$GLOBALS['wpt']['options'][ $key ] = $value;
	do_action( 'update_option_' . $key, $old, $value, $key );
	return true;
}
function add_option( $key, $value = '', $deprecated = '', $autoload = null ) {
	$value = apply_filters( 'sanitize_option_' . $key, $value, $key );
	if ( array_key_exists( $key, $GLOBALS['wpt']['options'] ) ) {
		return false;
	}
	$GLOBALS['wpt']['options'][ $key ] = $value;
	do_action( 'add_option_' . $key, $key, $value );
	return true;
}
function delete_option( $key ) {
	unset( $GLOBALS['wpt']['options'][ $key ] );
	return true;
}
function get_transient( $key ) {
	return get_option( '_transient_' . $key );
}
function set_transient( $key, $value, $ttl = 0 ) {
	return update_option( '_transient_' . $key, $value );
}
function delete_transient( $key ) {
	return delete_option( '_transient_' . $key );
}
function wp_next_scheduled( $hook, $args = array() ) {
	foreach ( $GLOBALS['wpt']['cron'][ $hook ] ?? array() as $e ) {
		if ( $e['args'] === $args ) {
			return $e['ts'];
		}
	} return false;
}
function wp_schedule_single_event( $ts, $hook, $args = array() ) {
	$GLOBALS['wpt']['cron'][ $hook ][] = array(
		'ts'   => $ts,
		'args' => $args,
	);
	return true;
}
function wp_schedule_event( $ts, $recurrence, $hook, $args = array() ) {
	$GLOBALS['wpt']['cron'][ $hook ][] = array(
		'ts'         => $ts,
		'args'       => $args,
		'recurrence' => $recurrence,
	);
	return true;
}
/** Like WordPress: only events with exactly these args. */
function wp_clear_scheduled_hook( $hook, $args = array() ) {
	$events                          = $GLOBALS['wpt']['cron'][ $hook ] ?? array();
	$GLOBALS['wpt']['cron'][ $hook ] = array_values( array_filter( $events, static fn( $e ) => $e['args'] !== $args ) );
	if ( ! $GLOBALS['wpt']['cron'][ $hook ] ) {
		unset( $GLOBALS['wpt']['cron'][ $hook ] );
	}
	return count( $events ) - count( $GLOBALS['wpt']['cron'][ $hook ] ?? array() );
}
function wp_unschedule_hook( $hook ) {
	$n = count( $GLOBALS['wpt']['cron'][ $hook ] ?? array() );
	unset( $GLOBALS['wpt']['cron'][ $hook ] );
	return $n;
}
function wp_mail( $to, $subject, $body ) {
	$GLOBALS['wpt']['mail'][] = compact( 'to', 'subject', 'body' );
	return true;
}

/* ------------------------------------------------------------ $wpdb */

/** Statements the plugin writes with plain SQL: the sync lock, transient cleanup and the upgrade that clears the parents of kohteet. */
final class Wpt_Wpdb {

	public string $options = 'wp_options';
	public string $posts   = 'wp_posts';

	public function prepare( $query, ...$args ) {
		return preg_replace_callback(
			'/%[sd]/',
			static function () use ( &$args ) {
				$arg = array_shift( $args );
				return is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'";
			},
			$query
		);
	}

	public function query( $sql ) {
		$o = &$GLOBALS['wpt']['options'];
		if ( preg_match( "/^INSERT IGNORE INTO wp_options .* VALUES \('([^']*)', '([^']*)'/", $sql, $m ) ) {
			if ( array_key_exists( $m[1], $o ) ) {
				return 0;
			}
			$o[ $m[1] ] = $m[2];
			return 1;
		}
		if ( preg_match( "/^UPDATE wp_options SET option_value = '([^']*)' WHERE option_name = '([^']*)' AND option_value = '([^']*)'/", $sql, $m ) ) {
			if ( array_key_exists( $m[2], $o ) && (string) $o[ $m[2] ] === $m[3] ) {
				$o[ $m[2] ] = $m[1];
				return 1;
			}
			return 0;
		}
		if ( preg_match( "/^DELETE FROM wp_options WHERE option_name = '([^']*)' AND option_value = '([^']*)'/", $sql, $m ) ) {
			if ( array_key_exists( $m[1], $o ) && (string) $o[ $m[1] ] === $m[2] ) {
				unset( $o[ $m[1] ] );
				return 1;
			}
			return 0;
		}
		if ( preg_match( "/^UPDATE wp_posts SET post_parent = 0 WHERE post_type = '([^']*)' AND post_parent <> 0$/", $sql, $m ) ) {
			$n = 0;
			foreach ( $GLOBALS['wpt']['posts'] as $post ) {
				if ( $post->post_type === $m[1] && $post->post_parent !== 0 ) {
					$post->post_parent = 0;
					++$n;
				}
			}
			return $n;
		}
		if ( str_contains( $sql, "LIKE '\\_transient\\_vfd\\_%'" ) ) {
			$n = 0;
			foreach ( array_keys( $o ) as $k ) {
				if ( str_starts_with( $k, '_transient_vfd_' ) || str_starts_with( $k, '_transient_timeout_vfd_' ) ) {
					unset( $o[ $k ] );
					++$n;
				}
			}
			return $n;
		}
		throw new RuntimeException( 'Unexpected SQL in test: ' . $sql );
	}

	public function get_var( $sql ) {
		if ( preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '([^']*)'/", $sql, $m ) ) {
			$v = $GLOBALS['wpt']['options'][ $m[1] ] ?? null;
			return $v === null ? null : (string) $v;
		}
		throw new RuntimeException( 'Unexpected SQL in test: ' . $sql );
	}
}
$GLOBALS['wpdb'] = new Wpt_Wpdb();

/* ------------------------------------------------------------ errors */

class WP_Error {

	public function __construct( private string $code = '', private string $message = '', private $data = null ) {
	}
	public function get_error_code(): string {
		return $this->code;
	}
	public function get_error_message(): string {
		return $this->message;
	}
	public function get_error_data() {
		return $this->data;
	}
}
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

/* ------------------------------------------------------------ posts */

#[AllowDynamicProperties]
final class WP_Post {

	public int $ID               = 0;
	public string $post_type     = 'post';
	public string $post_status   = 'publish';
	public string $post_title    = '';
	public string $post_content  = '';
	public string $post_excerpt  = '';
	public string $post_name     = '';
	public string $post_password = '';
	public int $post_parent      = 0;
	public int $menu_order       = 0;
	public int $post_author      = 0;

	public function __construct( array $fields = array() ) {
		foreach ( $fields as $k => $v ) {
			$this->$k = $v;
		}
	}

	public function __get( $name ) {
		return $name === 'ancestors' ? get_post_ancestors( $this ) : null;
	}
}

function get_post( $post = null ) {
	if ( $post instanceof WP_Post ) {
		return $GLOBALS['wpt']['posts'][ $post->ID ] ?? null;
	}
	return $GLOBALS['wpt']['posts'][ (int) $post ] ?? null;
}
function get_post_status( $post ) {
	$p = get_post( $post );
	return $p ? $p->post_status : false;
}
function register_post_type( $post_type, $args = array() ) {
	$GLOBALS['wpt']['post_types'][ $post_type ] = $args;
	return new stdClass();
}
/** Like WordPress for a custom post type: publicly_queryable, which defaults to public. */
function is_post_type_viewable( $post_type ) {
	$args = $GLOBALS['wpt']['post_types'][ $post_type ] ?? null;
	return null !== $args && (bool) ( $args['publicly_queryable'] ?? $args['public'] ?? false );
}
function post_type_supports( $post_type, $feature ) {
	return in_array( $feature, (array) ( $GLOBALS['wpt']['post_types'][ $post_type ]['supports'] ?? array() ), true );
}
function register_taxonomy( $taxonomy, $object_type, $args = array() ) {
	return true;
}
function register_post_meta( $post_type, $meta_key, $args ) {
	$GLOBALS['wpt']['registered_meta'][ $post_type ][ $meta_key ] = $args;
	return true;
}
/**
 * Like map_meta_cap() for edit_post_meta, which REST and the Custom Fields box
 * check: edit_post, and the auth_callback of the registered key.
 */
function wpt_may_edit_post_meta( int $user_id, int $post_id, string $meta_key ): bool {
	$args = $GLOBALS['wpt']['registered_meta'][ get_post_type( $post_id ) ][ $meta_key ] ?? array();
	$auth = $args['auth_callback'] ?? static fn() => true;
	$caps = apply_filters( 'map_meta_cap', array( 'edit_posts' ), 'edit_post_meta', $user_id, array( $post_id, $meta_key ) );
	return ! in_array( 'do_not_allow', (array) $caps, true ) && user_can( $user_id, 'edit_post', $post_id ) && (bool) call_user_func( $auth, true, $meta_key, $post_id, $user_id, 'edit_post_meta', array() );
}
function registered_meta_key_exists( $object_type, $meta_key, $object_subtype = '' ) {
	return 'post' === $object_type && isset( $GLOBALS['wpt']['registered_meta'][ $object_subtype ][ $meta_key ] );
}
/** Like WordPress: the parent of a revision or autosave, otherwise false. */
function wp_is_post_revision( $post ) {
	$p = get_post( $post );
	return $p && $p->post_type === 'revision' ? (int) $p->post_parent : false;
}
/** Like WordPress: the_title filters run, and they leave control characters alone. */
function get_the_title( $post = 0 ) {
	$p = get_post( $post );
	return $p ? (string) apply_filters( 'the_title', $p->post_title, $p->ID ) : '';
}
function get_post_type( $post = null ) {
	$p = get_post( $post );
	return $p ? $p->post_type : false;
}

/** Unique per post type and language, like Polylang Pro with shared slugs. */
function wp_unique_post_slug_test( string $slug, int $id, string $type ): string {
	$candidate = $slug;
	$n         = 2;
	while ( true ) {
		$taken = false;
		foreach ( $GLOBALS['wpt']['posts'] as $p ) {
			if ( $p->ID !== $id && $p->post_type === $type && $p->post_name === $candidate && ( $GLOBALS['wpt']['pll']['post_lang'][ $p->ID ] ?? '' ) === ( $GLOBALS['wpt']['pll']['post_lang'][ $id ] ?? '' ) ) {
				$taken = true;
				break;
			}
		}
		if ( ! $taken ) {
			return $candidate;
		}
		$candidate = $slug . '-' . $n++;
	}
}

function wp_insert_post( $args, $wp_error = false ) {
	$id                             = $GLOBALS['wpt']['next_id']++;
	$args                           = array_merge(
		array(
			'post_type'    => 'post',
			'post_status'  => 'draft',
			'post_title'   => '',
			'post_content' => '',
			'post_excerpt' => '',
			'post_parent'  => 0,
			'menu_order'   => 0,
			'post_author'  => get_current_user_id(),
		),
		$args
	);
	$name                           = sanitize_title( $args['post_name'] ?? '' ?: $args['post_title'] );
	$post                           = new WP_Post(
		array(
			'ID'            => $id,
			'post_type'     => (string) $args['post_type'],
			'post_status'   => (string) $args['post_status'],
			'post_title'    => (string) $args['post_title'],
			'post_content'  => (string) $args['post_content'],
			'post_excerpt'  => (string) $args['post_excerpt'],
			'post_password' => (string) ( $args['post_password'] ?? '' ),
			'post_parent'   => (int) $args['post_parent'],
			'menu_order'    => (int) $args['menu_order'],
			'post_author'   => (int) $args['post_author'],
			'post_name'     => $name === '' ? '' : wp_unique_post_slug_test( $name, $id, (string) $args['post_type'] ),
		)
	);
	$GLOBALS['wpt']['posts'][ $id ] = $post;
	foreach ( (array) ( $args['meta_input'] ?? array() ) as $k => $v ) {
		update_post_meta( $id, $k, $v );
	}
	return $id;
}

function wp_update_post( $args, $wp_error = false ) {
	$post = get_post( (int) ( $args['ID'] ?? 0 ) );
	if ( ! $post ) {
		return 0;
	}
	foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_name', 'post_password' ) as $k ) {
		if ( array_key_exists( $k, $args ) ) {
			$post->$k = (string) $args[ $k ];
		}
	}
	foreach ( array( 'post_parent', 'menu_order' ) as $k ) {
		if ( array_key_exists( $k, $args ) ) {
			$post->$k = (int) $args[ $k ];
		}
	}
	return $post->ID;
}

function wp_delete_post( $id, $force = false ) {
	$post = get_post( $id );
	if ( ! $post ) {
		return false;
	}
	unset( $GLOBALS['wpt']['posts'][ $post->ID ], $GLOBALS['wpt']['meta'][ $post->ID ], $GLOBALS['wpt']['relations'][ $post->ID ], $GLOBALS['wpt']['pll']['post_lang'][ $post->ID ], $GLOBALS['wpt']['pll']['groups'][ $post->ID ] );
	return $post;
}
function wp_delete_attachment( $id, $force = false ) {
	return wp_delete_post( $id, $force );
}
function wp_trash_post( $id ) {
	return wp_update_post(
		array(
			'ID'          => $id,
			'post_status' => 'trash',
		)
	);
}

function get_post_ancestors( $post ) {
	$post = get_post( $post );
	$out  = array();
	while ( $post && $post->post_parent && ! in_array( $post->post_parent, $out, true ) ) {
		$out[] = $post->post_parent;
		$post  = get_post( $post->post_parent );
	}
	return $out;
}

function get_page_uri( $page ) {
	$page = get_post( $page );
	$uri  = $page->post_name;
	foreach ( get_post_ancestors( $page ) as $parent ) {
		$uri = get_post( $parent )->post_name . '/' . $uri;
	}
	return $uri;
}

function get_permalink( $post = 0 ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return false;
	}
	$lang   = $GLOBALS['wpt']['pll']['post_lang'][ $post->ID ] ?? $GLOBALS['wpt']['pll']['default'];
	$prefix = ( $GLOBALS['wpt']['pll']['active'] && $lang !== $GLOBALS['wpt']['pll']['default'] ) ? $lang . '/' : '';
	if ( $post->post_type === 'page' ) {
		return home_url( $prefix . get_page_uri( $post ) . '/' );
	}
	return apply_filters( 'post_type_link', home_url( '?' . $post->post_type . '=' . $post->post_name ), $post, false, false );
}

function get_post_meta( $id, $key = '', $single = false ) {
	if ( $key === '' ) {
		return $GLOBALS['wpt']['meta'][ (int) $id ] ?? array();
	}
	// As WordPress: a filter may answer instead of the database.
	$check = apply_filters( 'get_post_metadata', null, (int) $id, $key, $single );
	if ( $check !== null ) {
		return $single && is_array( $check ) ? $check[0] : $check;
	}
	$v = $GLOBALS['wpt']['meta'][ (int) $id ][ $key ] ?? null;
	return $v === null ? ( $single ? '' : array() ) : ( $single ? $v : array( $v ) );
}
function update_post_meta( $id, $key, $value ) {
	return update_metadata( 'post', $id, $key, $value );
}
function add_post_meta( $id, $key, $value, $unique = false ) {
	return add_metadata( 'post', $id, $key, $value, $unique );
}
/** Like WordPress: update_{$type}_metadata may answer instead of the database, and a new key is added. The stub stores values as given. */
function update_metadata( $type, $id, $key, $value, $prev_value = '' ) {
	$check = apply_filters( "update_{$type}_metadata", null, (int) $id, $key, $value, $prev_value );
	if ( null !== $check ) {
		return (bool) $check;
	}
	if ( ! metadata_exists( $type, $id, $key ) ) {
		return add_metadata( $type, $id, $key, $value );
	}
	$GLOBALS['wpt']['meta'][ (int) $id ][ $key ] = $value;
	return true;
}
function add_metadata( $type, $id, $key, $value, $unique = false ) {
	$check = apply_filters( "add_{$type}_metadata", null, (int) $id, $key, $value, $unique );
	if ( null !== $check ) {
		return $check;
	}
	$GLOBALS['wpt']['meta'][ (int) $id ][ $key ] = $value;
	return true;
}
function delete_post_meta( $id, $key, $value = '' ) {
	unset( $GLOBALS['wpt']['meta'][ (int) $id ][ $key ] );
	return true;
}
function metadata_exists( $type, $id, $key ) {
	return isset( $GLOBALS['wpt']['meta'][ (int) $id ][ $key ] );
}

function set_post_thumbnail( $post, $thumbnail_id ) {
	update_post_meta( is_object( $post ) ? $post->ID : $post, '_thumbnail_id', (int) $thumbnail_id );
	return true;
}
function get_post_thumbnail_id( $post = null ) {
	return (int) get_post_meta( is_object( $post ) ? $post->ID : $post, '_thumbnail_id', true );
}
function delete_post_thumbnail( $post ) {
	delete_post_meta( is_object( $post ) ? $post->ID : $post, '_thumbnail_id' );
	return true;
}

/** Clause match for meta queries: '=', '!=', 'IN', 'EXISTS', 'NOT EXISTS'. */
/** Like MySQL's default collation, a meta key matches whatever its case: "VFD_SOURCE" is "vfd_source". */
function wpt_meta_clause( int $id, array $clause ): bool {
	foreach ( $GLOBALS['wpt']['meta'][ $id ] ?? array() as $key => $value ) {
		if ( strtolower( (string) $key ) === strtolower( (string) $clause['key'] ) && wpt_meta_row( $value, $clause ) ) {
			return true;
		}
	}
	return strtoupper( $clause['compare'] ?? '' ) === 'NOT EXISTS' && ! wpt_meta_row_exists( $id, (string) $clause['key'] );
}

function wpt_meta_row_exists( int $id, string $key ): bool {
	foreach ( $GLOBALS['wpt']['meta'][ $id ] ?? array() as $stored => $value ) {
		if ( $value !== null && strtolower( (string) $stored ) === strtolower( $key ) ) {
			return true;
		}
	}
	return false;
}

function wpt_meta_row( mixed $value, array $clause ): bool {
	$exists  = $value !== null;
	$compare = strtoupper( $clause['compare'] ?? ( isset( $clause['value'] ) ? '=' : 'EXISTS' ) );
	return match ( $compare ) {
		'EXISTS'     => $exists,
		'NOT EXISTS' => false, // decided by wpt_meta_clause() over every row
		'='          => $exists && strtolower( (string) $value ) === strtolower( (string) $clause['value'] ),
		'!='         => $exists && strtolower( (string) $value ) !== strtolower( (string) $clause['value'] ),
		'IN'         => $exists && in_array( (string) $value, array_map( 'strval', (array) $clause['value'] ), true ),
	};
}

function wpt_meta_query( int $id, array $query ): bool {
	$relation = strtoupper( $query['relation'] ?? 'AND' );
	$clauses  = array_filter( $query, 'is_array' );
	if ( ! $clauses ) {
		return true;
	}
	$results = array_map( static fn( $c ) => isset( $c['key'] ) ? wpt_meta_clause( $id, $c ) : wpt_meta_query( $id, $c ), $clauses );
	return $relation === 'OR' ? in_array( true, $results, true ) : ! in_array( false, $results, true );
}

function get_posts( $args = array() ) {
	$types    = (array) ( $args['post_type'] ?? 'post' );
	$statuses = $args['post_status'] ?? 'publish';
	if ( $statuses === 'any' ) {
		$statuses = array( 'publish', 'future', 'draft', 'pending', 'private', 'inherit' );
	}
	$statuses = (array) $statuses;
	$out      = array();
	foreach ( $GLOBALS['wpt']['posts'] as $p ) {
		if ( ! in_array( $p->post_type, $types, true ) || ! in_array( $p->post_status, $statuses, true ) ) {
			continue;
		}
		if ( isset( $args['meta_key'] ) && ! wpt_meta_clause(
			$p->ID,
			array(
				'key'     => $args['meta_key'],
				'value'   => $args['meta_value'] ?? null,
				'compare' => isset( $args['meta_value'] ) ? '=' : 'EXISTS',
			)
		) ) {
			continue;
		}
		if ( isset( $args['meta_query'] ) && ! wpt_meta_query( $p->ID, $args['meta_query'] ) ) {
			continue;
		}
		if ( isset( $args['post_parent'] ) && $p->post_parent !== (int) $args['post_parent'] ) {
			continue;
		}
		if ( isset( $args['name'] ) && $p->post_name !== $args['name'] ) {
			continue;
		}
		if ( ! empty( $args['lang'] ) && ( pll_get_post_language( $p->ID ) ?: '' ) !== $args['lang'] ) {
			continue;
		}
		$out[] = $p;
	}
	if ( ( $args['orderby'] ?? '' ) === 'title' ) {
		usort( $out, static fn( $a, $b ) => strcmp( $a->post_title, $b->post_title ) );
	}
	$limit = (int) ( $args['posts_per_page'] ?? $args['numberposts'] ?? 5 );
	if ( $limit > 0 ) {
		$out = array_slice( $out, 0, $limit );
	}
	return ( $args['fields'] ?? '' ) === 'ids' ? array_map( static fn( $p ) => $p->ID, $out ) : $out;
}

/* ------------------------------------------------------------ terms */

function wpt_add_term( string $taxonomy, string $name, ?string $lang = null ): int {
	$id                             = $GLOBALS['wpt']['next_id']++;
	$GLOBALS['wpt']['terms'][ $id ] = array(
		'taxonomy' => $taxonomy,
		'name'     => $name,
		'lang'     => $lang,
	);
	return $id;
}
final class WP_Term {

	public int $term_id;
	public string $name;
	public string $taxonomy;
	public function __construct( int $id, array $term ) {
		$this->term_id  = $id;
		$this->name     = (string) $term['name'];
		$this->taxonomy = (string) $term['taxonomy'];
	}
}
function get_term( $id, $taxonomy = '' ) {
	$t = $GLOBALS['wpt']['terms'][ (int) $id ] ?? null;
	return $t ? new WP_Term( (int) $id, $t ) : null;
}
/** Like WordPress with Polylang: 'lang' => '' (or no Polylang) means every language, hide_empty defaults to true. */
function get_terms( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['wpt']['terms'] as $id => $t ) {
		if ( isset( $args['taxonomy'] ) && $t['taxonomy'] !== $args['taxonomy'] ) {
			continue;
		}
		if ( ! empty( $args['lang'] ) && $GLOBALS['wpt']['pll']['active'] && $t['lang'] !== $args['lang'] ) {
			continue;
		}
		if ( isset( $args['name'] ) && $t['name'] !== $args['name'] ) {
			continue;
		}
		if ( isset( $args['meta_key'] ) && ( ! array_key_exists( $args['meta_key'], $GLOBALS['wpt']['term_meta'][ $id ] ?? array() ) || ( isset( $args['meta_value'] ) && (string) $GLOBALS['wpt']['term_meta'][ $id ][ $args['meta_key'] ] !== (string) $args['meta_value'] ) ) ) {
			continue;
		}
		if ( $args['hide_empty'] ?? true ) {
			$used = false;
			foreach ( $GLOBALS['wpt']['relations'] as $tax_terms ) {
				$used = $used || in_array( $id, $tax_terms[ $t['taxonomy'] ] ?? array(), true );
			}
			if ( ! $used ) {
				continue;
			}
		}
		$out[] = ( $args['fields'] ?? '' ) === 'ids' ? $id : new WP_Term( $id, $t );
	}
	return $out;
}
/**
 * A name is used once per taxonomy and language, like WordPress with
 * Polylang: plain wp_insert_term() puts the term in the default language,
 * pll_insert_term() in the given one. The error data is the existing term.
 */
function wp_insert_term( $name, $taxonomy, $args = array() ) {
	return wpt_insert_term( (string) $name, $taxonomy, $GLOBALS['wpt']['pll']['active'] ? $GLOBALS['wpt']['pll']['default'] : null );
}
function pll_insert_term( $name, $taxonomy, $language, $args = array() ) {
	return wpt_insert_term( (string) $name, $taxonomy, $language );
}
function wpt_insert_term( string $name, string $taxonomy, ?string $lang ) {
	foreach ( $GLOBALS['wpt']['terms'] as $id => $t ) {
		if ( $t['taxonomy'] === $taxonomy && $t['name'] === $name && $t['lang'] === $lang ) {
			return new WP_Error( 'term_exists', 'A term with the name provided already exists.', $id );
		}
	}
	$id = wpt_add_term( $taxonomy, $name, $lang );
	return array(
		'term_id'          => $id,
		'term_taxonomy_id' => $id,
	);
}
function wp_update_term( $id, $taxonomy, $args = array() ) {
	if ( isset( $args['name'] ) ) {
		$GLOBALS['wpt']['terms'][ (int) $id ]['name'] = $args['name'];
	} return array( 'term_id' => (int) $id );
}
function wp_delete_term( $id, $taxonomy ) {
	$id = (int) $id;
	unset( $GLOBALS['wpt']['terms'][ $id ], $GLOBALS['wpt']['term_meta'][ $id ], $GLOBALS['wpt']['pll']['term_groups'][ $id ] );
	foreach ( $GLOBALS['wpt']['relations'] as $post_id => $taxes ) {
		if ( isset( $taxes[ $taxonomy ] ) ) {
			$GLOBALS['wpt']['relations'][ $post_id ][ $taxonomy ] = array_values( array_diff( $taxes[ $taxonomy ], array( $id ) ) );
		}
	}
	foreach ( $GLOBALS['wpt']['pll']['term_groups'] as $other => $group ) {
		$GLOBALS['wpt']['pll']['term_groups'][ $other ] = array_filter( $group, static fn( $t ) => $t !== $id );
	}
	return true;
}
function add_term_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['wpt']['term_meta'][ (int) $id ][ $key ] = $value;
	return true;
}
function update_term_meta( $id, $key, $value ) {
	$GLOBALS['wpt']['term_meta'][ (int) $id ][ $key ] = $value;
	return true;
}
function get_term_meta( $id, $key = '', $single = false ) {
	return $GLOBALS['wpt']['term_meta'][ (int) $id ][ $key ] ?? ( $single ? '' : array() );
}
function delete_term_meta( $id, $key ) {
	unset( $GLOBALS['wpt']['term_meta'][ (int) $id ][ $key ] );
	return true;
}
function wp_get_object_terms( $post_id, $taxonomy, $args = array() ) {
	return array_values( $GLOBALS['wpt']['relations'][ (int) $post_id ][ $taxonomy ] ?? array() );
}
function wp_set_object_terms( $post_id, $terms, $taxonomy, $append = false ) {
	$GLOBALS['wpt']['relations'][ (int) $post_id ][ $taxonomy ] = array_values( array_map( 'intval', (array) $terms ) );
	return $terms;
}

/* ------------------------------------------------------------ ACF Pro */

function wpt_field_name( string $selector ): string {
	return str_starts_with( $selector, 'field_' ) ? substr( $selector, 6 ) : $selector;
}
/**
 * Like ACF: a field key is only known once its field group is registered.
 * get_field() of an unknown key returns null; update_field() of an unknown
 * key stores the value under the key itself. Names always work.
 */
function wpt_field_known( string $selector ): bool {
	if ( ! str_starts_with( $selector, 'field_' ) ) {
		return true;
	}
	foreach ( $GLOBALS['wpt']['acf_groups'] ?? array() as $group ) {
		foreach ( $group['fields'] as $field ) {
			if ( $field['key'] === $selector ) {
				return true;
			}
		}
	}
	return false;
}
function get_field( $selector, $post_id = false, $format = true ) {
	if ( ! wpt_field_known( (string) $selector ) ) {
		return null;
	}
	$name = wpt_field_name( (string) $selector );
	return metadata_exists( 'post', (int) $post_id, $name ) ? get_post_meta( (int) $post_id, $name, true ) : null;
}
/** The registered field of a key (sub fields too) or of a top level name. */
function wpt_acf_field( string $selector, ?array $fields = null ): ?array {
	foreach ( $fields ?? array_merge( ...array_values( array_map( static fn( $g ) => $g['fields'], $GLOBALS['wpt']['acf_groups'] ?? array() ) ) ) as $field ) {
		if ( ( $field['key'] ?? '' ) === $selector || ( null === $fields && ( $field['name'] ?? '' ) === $selector ) ) {
			return $field;
		}
		$sub = wpt_acf_field( $selector, $field['sub_fields'] ?? array() );
		if ( $sub ) {
			return $sub;
		}
	}
	return null;
}
/**
 * Like acf_update_value(): acf/update_value and its type, name and key
 * variations, run for every sub field of a repeater row as ACF writes them.
 */
function wpt_acf_update_value( mixed $value, int|string $post_id, array $field ): mixed {
	if ( ( $field['type'] ?? '' ) === 'repeater' && is_array( $value ) ) {
		foreach ( $value as $i => $row ) {
			foreach ( $field['sub_fields'] ?? array() as $sub ) {
				foreach ( array( $sub['key'], $sub['name'] ) as $k ) {
					if ( is_array( $row ) && array_key_exists( $k, $row ) ) {
						$value[ $i ][ $k ] = wpt_acf_update_value( $row[ $k ], $post_id, $sub );
					}
				}
			}
		}
	}
	// phpcs:disable WordPress.NamingConventions.ValidHookName.UseUnderscores -- the hooks belong to ACF, which names them with a slash
	$value = apply_filters( 'acf/update_value', $value, $post_id, $field, $value );
	foreach ( array( 'type', 'name', 'key' ) as $variation ) {
		if ( isset( $field[ $variation ] ) ) {
			$value = apply_filters( "acf/update_value/{$variation}={$field[ $variation ]}", $value, $post_id, $field, $value );
		}
	}
	// phpcs:enable
	return $value;
}
/** Like acf_update_value(): acf/pre_update_value may short-circuit the write. */
function update_field( $selector, $value, $post_id = false ) {
	$name  = wpt_field_known( (string) $selector ) ? wpt_field_name( (string) $selector ) : (string) $selector;
	$field = ( wpt_field_known( (string) $selector ) ? wpt_acf_field( (string) $selector ) : null ) ?? array(
		'name' => $name,
		'key'  => (string) $selector,
	);
	$check = apply_filters( 'acf/pre_update_value', null, $value, $post_id, $field ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- the hook belongs to ACF, which names it with a slash
	if ( $check !== null ) {
		return (bool) $check;
	}
	update_post_meta( (int) $post_id, $name, wpt_acf_update_value( $value, $post_id, $field ) );
	return true;
}
function delete_field( $selector, $post_id = false ) {
	delete_post_meta( (int) $post_id, wpt_field_name( (string) $selector ) );
	return true;
}
function acf_add_local_field_group( $group ) {
	$GLOBALS['wpt']['acf_groups'][ $group['key'] ] = $group;
	return true;
}

/* ------------------------------------------------------------ Polylang */

/** Polylang Pro 3.8+ has the machine_translate capability; wpt_user_can() maps it. */
final class Wpt_Machine_Translation_Mapper {
	public const CAPABILITY = 'machine_translate';
}
class_alias( 'Wpt_Machine_Translation_Mapper', 'WP_Syntex\\Polylang_Pro\\Modules\\Capabilities\\Mapper\\Machine_Translation' );

function pll_languages_list( $args = array() ) {
	return $GLOBALS['wpt']['pll']['active'] ? $GLOBALS['wpt']['pll']['languages'] : array();
}
function pll_default_language( $field = 'slug' ) {
	return $GLOBALS['wpt']['pll']['active'] ? $GLOBALS['wpt']['pll']['default'] : false;
}
function pll_current_language( $field = 'slug' ) {
	return $GLOBALS['wpt']['pll']['active'] ? $GLOBALS['wpt']['pll']['current'] : false;
}
function pll_get_post_language( $id, $field = 'slug' ) {
	return $GLOBALS['wpt']['pll']['post_lang'][ (int) $id ] ?? false;
}
function pll_set_post_language( $id, $lang ) {
	$GLOBALS['wpt']['pll']['post_lang'][ (int) $id ] = $lang;
}
function pll_save_post_translations( $translations ) {
	$group = min( array_map( 'intval', $translations ) );
	foreach ( $GLOBALS['wpt']['pll']['groups'] as $id => $g ) {
		if ( in_array( $id, $translations, true ) ) {
			unset( $GLOBALS['wpt']['pll']['groups'][ $id ] );
		}
	}
	foreach ( $translations as $id ) {
		$GLOBALS['wpt']['pll']['groups'][ (int) $id ] = $group;
	}
	return $translations;
}
function pll_get_post_translations( $id ) {
	$group = $GLOBALS['wpt']['pll']['groups'][ (int) $id ] ?? null;
	$out   = array();
	if ( $group === null ) {
		$lang = pll_get_post_language( $id );
		return $lang ? array( $lang => (int) $id ) : array();
	}
	foreach ( $GLOBALS['wpt']['pll']['groups'] as $pid => $g ) {
		$lang = $g === $group ? pll_get_post_language( $pid ) : false;
		if ( $lang ) {
			$out[ $lang ] = $pid;
		}
	}
	return $out;
}
function pll_get_post( $id, $lang = '' ) {
	return pll_get_post_translations( $id )[ $lang ] ?? false;
}
function pll_home_url( $lang = '' ) {
	$lang = $lang ?: $GLOBALS['wpt']['pll']['current'];
	return home_url( $lang === $GLOBALS['wpt']['pll']['default'] ? '/' : $lang . '/' );
}
function pll_is_translated_post_type( $post_type ) {
	return $GLOBALS['wpt']['pll']['active'] && ( $post_type !== 'attachment' || $GLOBALS['wpt']['pll']['media'] );
}

/**
 * PLL()->model->post->create_media_translation() as in Polylang: a new
 * attachment row for the same file with the parent's translation as its
 * parent. It copies the file, its metadata and the alt text, nothing else.
 */
final class Wpt_Pll_Posts {
	public function create_media_translation( $post_id, $lang ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || ! in_array( $lang, $GLOBALS['wpt']['pll']['languages'], true ) ) {
			return 0;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'attachment',
				'post_status'  => 'inherit',
				'post_title'   => $post->post_title,
				'post_excerpt' => $post->post_excerpt,
				'post_parent'  => $post->post_parent ? (int) pll_get_post( $post->post_parent, $lang ) : 0,
			)
		);
		foreach ( array( '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_image_alt' ) as $key ) {
			if ( metadata_exists( 'post', $post->ID, $key ) ) {
				update_post_meta( $id, $key, get_post_meta( $post->ID, $key, true ) );
			}
		}
		pll_set_post_language( $id, $lang );
		$translations          = pll_get_post_translations( $post->ID );
		$translations[ $lang ] = $id;
		pll_save_post_translations( $translations );
		return $id;
	}
}
function PLL() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid -- Polylang's name
	static $pll = null;
	$pll      ??= (object) array( 'model' => (object) array( 'post' => new Wpt_Pll_Posts() ) );
	return $pll;
}

function pll_set_term_language( $id, $lang ) {
	$GLOBALS['wpt']['terms'][ (int) $id ]['lang'] = $lang;
}
function pll_get_term_language( $id, $field = 'slug' ) {
	return $GLOBALS['wpt']['terms'][ (int) $id ]['lang'] ?? false;
}
function pll_save_term_translations( $translations ) {
	$translations = array_map( 'intval', $translations );
	foreach ( $translations as $id ) {
		$GLOBALS['wpt']['pll']['term_groups'][ $id ] = $translations;
	}
}
function pll_get_term( $id, $lang = '' ) {
	return $GLOBALS['wpt']['pll']['term_groups'][ (int) $id ][ $lang ] ?? ( ( $GLOBALS['wpt']['terms'][ (int) $id ]['lang'] ?? null ) === $lang ? (int) $id : false );
}

/* ------------------------------------------------------------ media */

/** Downloads are recorded; URLs in fail_urls return an error. */
function media_sideload_image( $file, $post_id = 0, $desc = null, $return_type = 'html' ) {
	$GLOBALS['wpt']['downloads'][] = $file;
	if ( in_array( $file, $GLOBALS['wpt']['fail_urls'], true ) ) {
		return new WP_Error( 'http_404', 'Not Found' );
	}
	$id = wp_insert_post(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'inherit',
			'post_title'  => basename( (string) parse_url( $file, PHP_URL_PATH ) ),
			'post_parent' => (int) $post_id,
		)
	);
	update_post_meta( $id, '_wp_attached_file', '2026/12/' . basename( (string) parse_url( $file, PHP_URL_PATH ) ) );
	return $id;
}

/* ---- site transients, HTTP and plugin headers for Vfd_Updater ---- */
$GLOBALS['vfd_test_http']            = array(); // responses wp_remote_get() returns, in order
$GLOBALS['vfd_test_http_requests']   = array(); // addresses it was asked for
$GLOBALS['vfd_test_site_transients'] = array();
function get_site_transient( $key ) {
	return $GLOBALS['vfd_test_site_transients'][ $key ] ?? false;
}
function set_site_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['vfd_test_site_transients'][ $key ] = $value;
	return true;
}
function delete_site_transient( $key ) {
	unset( $GLOBALS['vfd_test_site_transients'][ $key ] );
	return true;
}
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['vfd_test_http_requests'][] = $url;
	return array_shift( $GLOBALS['vfd_test_http'] ) ?? new WP_Error( 'http_request_failed', 'no response queued' );
}
/** The same queue as wp_remote_get(): the DataHub client posts its GraphQL queries. */
function wp_remote_post( $url, $args = array() ) {
	return wp_remote_get( $url, $args );
}
$GLOBALS['vfd_test_downloads'] = array(); // url => body that download_url() saves
/** Like WordPress: the body of the address in a temporary file, or a WP_Error. */
function download_url( $url, $timeout = 300 ) {
	if ( 1 !== preg_match( '#^https?://#i', (string) $url ) ) {
		return new WP_Error( 'http_request_failed', 'A valid URL was not provided.' ); // as wp_safe_remote_get()
	}
	if ( ! isset( $GLOBALS['vfd_test_downloads'][ $url ] ) ) {
		return new WP_Error( 'http_404', 'Not Found' );
	}
	$file = sys_get_temp_dir() . '/vfd-download-' . bin2hex( random_bytes( 6 ) ) . '.tmp';
	file_put_contents( $file, $GLOBALS['vfd_test_downloads'][ $url ] );
	return $file;
}
function wp_delete_file( $file ) {
	if ( is_file( $file ) ) {
		unlink( $file );
	}
}
function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) ? ( $response['response']['code'] ?? '' ) : '';
}
function wp_remote_retrieve_body( $response ) {
	return is_array( $response ) ? ( $response['body'] ?? '' ) : '';
}
function plugin_basename( $file ) {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}
$GLOBALS['vfd_test_wp_version'] = '7.2'; // the WordPress the site runs
function get_file_data( $file, $headers ) {
	$top  = (string) file_get_contents( $file, false, null, 0, 8192 );
	$data = array();
	foreach ( $headers as $key => $header ) {
		$found        = preg_match( '/^[ \t\/*#@]*' . preg_quote( $header, '/' ) . ':(.*)$/mi', $top, $match );
		$data[ $key ] = $found ? trim( $match[1] ) : '';
	}
	return $data;
}
function get_plugin_data( $file, $markup = true, $translate = true ) {
	return array(
		'Name'        => 'CircleOne DataHub-matkailukohteet',
		'Author'      => 'CircleOne',
		'Description' => 'Tuo <DataHubin> kohteet.',
		'RequiresWP'  => '7.2',
		'RequiresPHP' => '8.4',
	);
}
function wpautop( $text ) {
	return '<p>' . $text . '</p>';
}

/* ------------------------------------------------------------ plugin */

wp_reset_world();

if ( defined( 'VFD_TEST_WORDPRESS_ONLY' ) ) {
	return; // a test that loads the plugin's files itself, like uninstall.php does
}

require_once __DIR__ . '/../includes/class-vfd-logger.php';
require_once __DIR__ . '/../includes/class-vfd-settings.php';
require_once __DIR__ . '/../includes/class-vfd-client.php';
require_once __DIR__ . '/../includes/class-vfd-lang.php';
require_once __DIR__ . '/../includes/enum-vfd-source.php';
require_once __DIR__ . '/../includes/class-vfd-fields.php';
require_once __DIR__ . '/../includes/class-vfd-store.php';
require_once __DIR__ . '/../includes/class-vfd-categories.php';
require_once __DIR__ . '/../includes/class-vfd-images.php';
require_once __DIR__ . '/../includes/class-vfd-translator.php';
require_once __DIR__ . '/../includes/class-vfd-translations.php';
require_once __DIR__ . '/../includes/enum-vfd-sync-mode.php';
require_once __DIR__ . '/../includes/enum-vfd-sync-step.php';
require_once __DIR__ . '/../includes/class-vfd-sync.php';
require_once __DIR__ . '/../includes/class-vfd-travel-page.php';
require_once __DIR__ . '/../includes/class-vfd-page.php';
require_once __DIR__ . '/../includes/class-vfd-upgrade.php';
require_once __DIR__ . '/../includes/class-vfd-editor.php';
require_once __DIR__ . '/../includes/class-vfd-uninstaller.php';
require_once __DIR__ . '/../includes/class-vfd-admin.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/class-vfd-updater.php';
require_once __DIR__ . '/../includes/class-vfd-cli.php';
require_once __DIR__ . '/wp-cli.php';
require_once __DIR__ . '/fakes.php';
require_once __DIR__ . '/fixtures.php';

/* ------------------------------------------------------------ tiny runner */

$GLOBALS['vfd_tests'] = array(
	'passed' => 0,
	'failed' => 0,
);

function test( string $name, callable $callback ): void {
	try {
		$callback();
		++$GLOBALS['vfd_tests']['passed'];
		echo "  ok   $name\n";
	} catch ( Throwable $e ) {
		++$GLOBALS['vfd_tests']['failed'];
		echo "  FAIL $name\n       " . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
	}
}

function assert_same( $expected, $actual, string $message = '' ): void {
	if ( $expected !== $actual ) {
		throw new RuntimeException( ( $message ? $message . ': ' : '' ) . 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
	}
}

function assert_true( $actual, string $message = '' ): void {
	assert_same( true, $actual, $message );
}

function assert_contains( string $needle, string $haystack, string $message = '' ): void {
	if ( ! str_contains( $haystack, $needle ) ) {
		throw new RuntimeException( ( $message ? $message . ': ' : '' ) . "'$needle' not found in:\n$haystack" );
	}
}
