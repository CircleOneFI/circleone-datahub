<?php

/**
 * Konekäännös of kohteet: which language versions are machine translated,
 * when they are translated again and how the posts are written (ADR-0002).
 *
 * DataHub-kohde: every site language without a DataHub text is translated
 * from Finnish (or English when Finnish is missing, and for the Finnish
 * version itself). It is translated again whenever the source text changes,
 * field by field: the source hashes live in `_vfd_mt`.
 *
 * Käsin lisätty kohde: only missing language versions are created. After
 * that the editor maintains them. The source hashes let wp-admin say that
 * the Finnish version changed, and "Käännä uudelleen" overwrites on request.
 *
 * Addresses, phone numbers, emails and URLs are never sent: only texts are,
 * and the name of the kohde when the setting "Käännä myös kohteen nimi" is
 * on. Without it a machine translated version has the name of its source,
 * because most names are proper names.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Translations {

	public const CRON_MANUAL = 'vfd_translate_manual';

	/** Konekäännös of a version's lisätietoa: ['hash' => source hash, 'out' => md5 of the translation, 'at' => time]. */
	public const META_MT_EXTRA_INFO = '_vfd_mt_extra_info';

	public static function register(): void {
		add_action( self::CRON_MANUAL, array( self::class, 'run_manual_event' ) );
		add_action( 'transition_post_status', array( self::class, 'maybe_schedule_manual' ), 10, 3 );
		add_filter( 'the_content', array( self::class, 'prepend_notice' ), 5 );
	}

	/* ------------------------------------------------------------ DataHub-kohteet */

	/** Language a missing version of a DataHub product is translated from. */
	public static function source_language( array $product, string $target ): ?string {
		$texts = Vfd_Fields::text_languages( $product );
		foreach ( array( 'fi', 'en' ) as $lang ) {
			if ( $lang !== $target && in_array( $lang, $texts, true ) ) {
				return $lang;
			}
		}
		foreach ( $texts as $lang ) {
			if ( $lang !== $target ) {
				return $lang;
			}
		}
		return null;
	}

	/**
	 * Create or refresh the machine translated versions of a DataHub product.
	 *
	 * @param array<string, int> $group   lang => post id after the upsert
	 * @param string[]           $missing languages without a DataHub text
	 * @return array{posts: array<string, int>, translated: int}|WP_Error
	 */
	public static function translate_datahub( array $product, array $group, array $missing, Vfd_Translator $translator, string $run ): array|WP_Error {
		$translated = 0;
		foreach ( $missing as $lang ) {
			$job = self::datahub_job( $product, $group, $lang );
			if ( ! $job ) {
				continue;
			}
			['source' => $source, 'title' => $title, 'paragraphs' => $paragraphs, 'hashes' => $hashes, 'post_id' => $post_id, 'changed' => $changed, 'strings' => $strings] = $job;
			// DataHub texts are plain text and the DeepL client sends HTML: escape, then decode the result.
			$result = $translator->translate( array_map( static fn( $t ) => esc_html( $t ), $strings ), $source, $lang );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$result = array_map( static fn( $t ) => html_entity_decode( (string) $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $result );
			// A translated name is cleaned like the name it came from; an untranslated one is the source name.
			$name    = isset( $result['title'] ) ? Vfd_Fields::text( $result['title'] ) : $title;
			$content = null;
			if ( ! $post_id || in_array( 'content', $changed, true ) ) {
				$translated_paragraphs = array();
				foreach ( array_keys( $paragraphs ) as $i ) {
					$translated_paragraphs[] = (string) $result[ 'p' . $i ];
				}
				$content = Vfd_Store::paragraphs( implode( "\n\n", $translated_paragraphs ) );
			}

			Vfd_Store::$writing = true;
			try {
				if ( ! $post_id ) {
					$slug    = isset( $group[ $source ] ) ? (string) get_post( $group[ $source ] )->post_name : sanitize_title( $title );
					$post_id = Vfd_Store::create_version( $group, $lang, $name, (string) $content, $slug );
					if ( ! $post_id ) {
						continue;
					}
					Vfd_Fields::save( $post_id, Vfd_Fields::from_product( $product, $lang ) );
					update_post_meta( $post_id, Vfd_Fields::RAW_META, wp_slash( wp_json_encode( $product ) ) );
					Vfd_Store::mark_datahub( $post_id, strtolower( (string) $product['id'] ), $run );
					$group[ $lang ] = $post_id;
					Vfd_Lang::link( $group );
				} else {
					$update = array( 'ID' => $post_id );
					if ( in_array( 'title', $changed, true ) ) {
						$update['post_title'] = $name;
					}
					if ( $content !== null ) {
						$update['post_content'] = $content;
					}
					wp_update_post( $update );
				}
				update_post_meta(
					$post_id,
					Vfd_Store::META_MT,
					array(
						'source' => $source,
						'hashes' => $hashes,
						'at'     => time(),
					)
				);
				update_post_meta( $post_id, Vfd_Store::META_MACHINE_TRANSLATED, '1' );
			} finally {
				Vfd_Store::$writing = false;
			}
			if ( $strings ) {
				++$translated; // a name copied from the source is not a translation
			}
		}
		return array(
			'posts'      => $group,
			'translated' => $translated,
		);
	}

	/**
	 * What konekäännös would send for one language version of a DataHub
	 * product, or null when the version is up to date.
	 *
	 * @return array{source: string, title: string, paragraphs: string[], hashes: array, post_id: int, changed: string[], strings: array<string, string>}|null
	 */
	private static function datahub_job( array $product, array $group, string $lang ): ?array {
		$source = self::source_language( $product, $lang );
		$info   = $source ? Vfd_Fields::info( $product, $source ) : null;
		if ( ! $info ) {
			return null;
		}
		$title      = Vfd_Fields::text( $info['name'] );
		$paragraphs = self::split_paragraphs( (string) ( $info['description'] ?? '' ) );
		$translate  = Vfd_Settings::translate_names();
		$hashes     = array(
			// The setting is part of the hash: changing it renames the versions in the next sync.
			'title'   => md5( ( $translate ? '' : 'name|' ) . $source . '|' . $title ),
			'content' => md5( $source . '|' . implode( "\n\n", $paragraphs ) ),
		);
		$post_id    = (int) ( $group[ $lang ] ?? 0 );
		$old        = $post_id ? (array) get_post_meta( $post_id, Vfd_Store::META_MT, true ) : array();
		$changed    = array_keys( array_diff_assoc( $hashes, (array) ( $old['hashes'] ?? array() ) ) );
		if ( $post_id && ! $changed ) {
			return null; // muuttumaton lähdeteksti: no request
		}
		$strings = array();
		if ( $translate && ( ! $post_id || in_array( 'title', $changed, true ) ) ) {
			$strings['title'] = $title;
		}
		if ( ! $post_id || in_array( 'content', $changed, true ) ) {
			foreach ( $paragraphs as $i => $paragraph ) {
				$strings[ 'p' . $i ] = $paragraph;
			}
		}
		return compact( 'source', 'title', 'paragraphs', 'hashes', 'post_id', 'changed', 'strings' );
	}

	/**
	 * Characters konekäännös would send per language, for `wp vfd translate --dry-run`.
	 *
	 * @return array<string, int>
	 */
	public static function pending_datahub( array $product, array $group, array $missing ): array {
		$out = array();
		foreach ( $missing as $lang ) {
			$job = self::datahub_job( $product, $group, $lang );
			if ( $job && $job['strings'] ) {
				$out[ $lang ] = Vfd_Translator::cost( $job['strings'] );
			}
		}
		return $out;
	}

	/**
	 * Lisätietoa of a DataHub-kohde: the editor writes it in the default
	 * language version and konekäännös carries it to the other versions,
	 * again whenever it changes. A version whose lisätietoa the editor wrote
	 * (neither empty, a copy of the source nor the last translation) is left
	 * alone. The source hash and a hash of the translation live in
	 * META_MT_EXTRA_INFO.
	 *
	 * @param array<string, int> $group lang => post id
	 * @return array{translated: int}|WP_Error
	 */
	public static function translate_extra_info( array $group, Vfd_Translator $translator ): array|WP_Error {
		$translated = 0;
		foreach ( self::extra_info_jobs( $group ) as ['post_id' => $post_id, 'lang' => $lang, 'source' => $source, 'text' => $text, 'hash' => $hash] ) {
			$out = '';
			if ( $text !== '' ) {
				$result = $translator->translate( array( 'extra_info' => $text ), $source, $lang );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				$out = trim( wp_kses_post( (string) $result['extra_info'] ) ); // the service may give back markup that was not in the source
				++$translated;
			}
			Vfd_Store::$writing = true;
			try {
				update_field( Vfd_Fields::key( Vfd_Fields::EXTRA_INFO ), $out, $post_id );
				update_post_meta(
					$post_id,
					self::META_MT_EXTRA_INFO,
					array(
						'hash' => $hash,
						'out'  => md5( $out ),
						'at'   => time(),
					)
				);
			} finally {
				Vfd_Store::$writing = false;
			}
		}
		return array( 'translated' => $translated );
	}

	/** Characters translate_extra_info() would send per language, for `wp vfd translate --dry-run`. @return array<string, int> */
	public static function pending_extra_info( array $group ): array {
		$out = array();
		foreach ( self::extra_info_jobs( $group ) as $job ) {
			if ( $job['text'] !== '' ) {
				$out[ $job['lang'] ] = Vfd_Translator::cost( array( 'extra_info' => $job['text'] ) );
			}
		}
		return $out;
	}

	/** @return array<int, array{post_id: int, lang: string, source: string, text: string, hash: string}> */
	private static function extra_info_jobs( array $group ): array {
		$source    = Vfd_Lang::default_language();
		$source_id = (int) ( $group[ $source ] ?? 0 );
		if ( ! $source_id || ! Vfd_Lang::is_multilingual() || get_post_status( $source_id ) === 'trash' ) {
			return array();
		}
		$text = trim( (string) Vfd_Fields::get( $source_id, Vfd_Fields::EXTRA_INFO ) );
		$hash = md5( $source . '|' . $text );
		$jobs = array();
		foreach ( $group as $lang => $post_id ) {
			if ( (int) $post_id === $source_id || get_post_status( $post_id ) === 'trash' ) {
				continue;
			}
			$current = trim( (string) Vfd_Fields::get( (int) $post_id, Vfd_Fields::EXTRA_INFO ) );
			$mt      = get_post_meta( (int) $post_id, self::META_MT_EXTRA_INFO, true );
			$mt      = is_array( $mt ) ? $mt : array();
			$ours    = $current === '' || $current === $text || md5( $current ) === ( $mt['out'] ?? '' );
			if ( $ours && ( $mt['hash'] ?? '' ) !== $hash ) {
				$jobs[] = array(
					'post_id' => (int) $post_id,
					'lang'    => (string) $lang,
					'source'  => $source,
					'text'    => $text,
					'hash'    => $hash,
				);
			}
		}
		return $jobs;
	}

	/** @return string[] */
	private static function split_paragraphs( string $text ): array {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\R\s*\R/u', trim( $text ) ) ?: array() ), static fn( $p ) => $p !== '' ) );
	}

	/* ------------------------------------------------------------ käsin lisätyt kohteet */

	/**
	 * Texts of a käsin lisätty kohde that konekäännös translates, keyed by
	 * field. Block comments are kept out of the strings and put back after.
	 * The name is one of them only with the setting "Käännä myös kohteen nimi".
	 *
	 * @return array<string, string>
	 */
	public static function manual_texts( int $post_id ): array {
		$post  = get_post( $post_id );
		$texts = Vfd_Settings::translate_names() ? array( 'title' => (string) ( $post->post_title ?? '' ) ) : array();

		$texts['excerpt'] = (string) ( $post->post_excerpt ?? '' );
		foreach ( self::content_segments( (string) ( $post->post_content ?? '' ) ) as $i => $segment ) {
			if ( ! $segment['comment'] && trim( $segment['text'] ) !== '' ) {
				$texts[ 'content.' . $i ] = $segment['text'];
			}
		}
		$texts['extra_info'] = (string) Vfd_Fields::get( $post_id, Vfd_Fields::EXTRA_INFO );
		foreach ( (array) ( Vfd_Fields::get( $post_id, Vfd_Fields::EXTRA_LINKS ) ?: array() ) as $i => $row ) {
			$texts[ 'link.' . $i ] = (string) ( $row['title'] ?? $row[ Vfd_Fields::key( Vfd_Fields::EXTRA_LINKS . '_title' ) ] ?? '' );
		}
		return $texts;
	}

	/** @return array<int, array{comment: bool, text: string}> */
	private static function content_segments( string $content ): array {
		$parts = preg_split( '/(<!--.*?-->)/s', $content, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) ?: array();
		return array_map(
			static fn( $p ) => array(
				'comment' => str_starts_with( $p, '<!--' ),
				'text'    => $p,
			),
			$parts
		);
	}

	/** Per field source hashes of the texts of a käsin lisätty kohde. */
	public static function manual_hashes( int $post_id ): array {
		$texts = self::manual_texts( $post_id );
		return array(
			'title'      => md5( (string) ( get_post( $post_id )->post_title ?? '' ) ),
			'excerpt'    => md5( $texts['excerpt'] ),
			'content'    => md5( (string) ( get_post( $post_id )->post_content ?? '' ) ),
			'extra_info' => md5( $texts['extra_info'] ),
			'links'      => md5( wp_json_encode( array_filter( $texts, static fn( $k ) => str_starts_with( (string) $k, 'link.' ), ARRAY_FILTER_USE_KEY ) ) ),
		);
	}

	/**
	 * Translate the texts of a käsin lisätty kohde and clean the result like
	 * the source fields: the service may give back markup that was not in
	 * the source. The name, the excerpt and the link titles are plain text,
	 * escaped for the HTML client and decoded after, as DataHub texts are;
	 * the content and lisätietoa are HTML and go through wp_kses_post().
	 *
	 * @param array<string, string> $texts manual_texts()
	 * @return array<string, string>|WP_Error
	 */
	private static function translate_manual_texts( array $texts, string $source, string $lang, Vfd_Translator $translator ): array|WP_Error {
		$plain  = static fn( string $key ): bool => in_array( $key, array( 'title', 'excerpt' ), true ) || str_starts_with( $key, 'link.' );
		$send   = array();
		$result = array();
		foreach ( $texts as $key => $text ) {
			$send[ $key ] = $plain( (string) $key ) ? esc_html( $text ) : $text;
		}
		$translated = $translator->translate( $send, $source, $lang );
		if ( is_wp_error( $translated ) ) {
			return $translated;
		}
		foreach ( $translated as $key => $text ) {
			$key  = (string) $key;
			$text = (string) $text;
			if ( ! $plain( $key ) ) {
				$result[ $key ] = wp_kses_post( $text );
				continue;
			}
			$text           = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$result[ $key ] = $key === 'excerpt' ? Vfd_Fields::lines( $text ) : Vfd_Fields::text( $text );
		}
		return $result;
	}

	/**
	 * Create the missing language versions of a käsin lisätty kohde, or with
	 * $overwrite the given version again.
	 *
	 * @param string[]|null $languages null = every site language without a version
	 * @return array{posts: array<string, int>, translated: int}|WP_Error
	 */
	public static function translate_manual( int $source_id, Vfd_Translator $translator, ?array $languages = null, bool $overwrite = false ): array|WP_Error {
		$source   = Vfd_Lang::of_post( $source_id );
		$versions = Vfd_Store::versions( $source_id );
		if ( ! $overwrite && ! self::may_add_versions( $source_id ) ) {
			return array(
				'posts'      => $versions,
				'translated' => 0,
			); // withdrawn since it was queued: a sync's queue is built once per run
		}
		$targets = $languages ?? array_values( array_diff( Vfd_Lang::site_languages(), array_keys( $versions ) ) );
		$texts   = self::manual_texts( $source_id );
		$post    = get_post( $source_id );
		$done    = 0;

		foreach ( $targets as $lang ) {
			if ( $lang === $source || ( isset( $versions[ $lang ] ) && ! $overwrite ) ) {
				continue; // olemassa olevaa kieliversiota ei kosketa
			}
			if ( isset( $versions[ $lang ] ) && is_user_logged_in() && ! current_user_can( 'edit_post', $versions[ $lang ] ) ) {
				continue; // a logged-in user's translation reaches only the versions they may edit
			}
			$result = self::translate_manual_texts( $texts, $source, $lang, $translator );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( ! isset( $versions[ $lang ] ) && ! self::may_add_versions( $source_id ) ) {
				break; // withdrawn while its texts were translated
			}
			$segments = self::content_segments( (string) ( $post->post_content ?? '' ) );
			$content  = '';
			foreach ( $segments as $i => $segment ) {
				$content .= $result[ 'content.' . $i ] ?? $segment['text'];
			}
			$links = array();
			foreach ( (array) ( Vfd_Fields::get( $source_id, Vfd_Fields::EXTRA_LINKS ) ?: array() ) as $i => $row ) {
				$links[] = array(
					'title' => (string) ( $result[ 'link.' . $i ] ?? '' ),
					'url'   => (string) ( $row['url'] ?? $row[ Vfd_Fields::key( Vfd_Fields::EXTRA_LINKS . '_url' ) ] ?? '' ),
				);
			}

			Vfd_Store::$writing = true;
			try {
				$post_id = (int) ( $versions[ $lang ] ?? 0 );
				if ( ! $post_id ) {
					// The new version belongs to the source's author, who may then correct or hide it; cron has no user.
					$post_id = Vfd_Store::create_version( $versions, $lang, (string) ( $result['title'] ?? $post->post_title ?? '' ), $content, (string) ( $post->post_name ?? '' ), (int) ( $post->post_author ?? 0 ) );
					if ( ! $post_id ) {
						continue;
					}
					Vfd_Store::copy_shared( $source_id, $post_id );
					update_field( Vfd_Fields::key( Vfd_Fields::SOURCE ), Vfd_Source::Manual->value, $post_id );
					$versions[ $lang ] = $post_id;
					Vfd_Lang::link( $versions );
				} else {
					$update = array(
						'ID'           => $post_id,
						'post_content' => $content,
					);
					if ( isset( $result['title'] ) ) {
						$update['post_title'] = (string) $result['title']; // otherwise the name of the version is the editor's
					}
					wp_update_post( $update );
				}
				wp_update_post(
					array(
						'ID'           => $post_id,
						'post_excerpt' => (string) $result['excerpt'],
					)
				);
				update_field( Vfd_Fields::key( Vfd_Fields::EXTRA_INFO ), (string) $result['extra_info'], $post_id );
				update_field( Vfd_Fields::key( Vfd_Fields::EXTRA_LINKS ), $links, $post_id );
				update_post_meta(
					$post_id,
					Vfd_Store::META_MT,
					array(
						'source'    => $source,
						'source_id' => $source_id,
						'hashes'    => self::manual_hashes( $source_id ),
						'at'        => time(),
					)
				);
				update_post_meta( $post_id, Vfd_Store::META_MACHINE_TRANSLATED, '1' );
			} finally {
				Vfd_Store::$writing = false;
			}
			++$done;
		}
		return array(
			'posts'      => $versions,
			'translated' => $done,
		);
	}

	/** The Finnish (source) version changed after this version was machine translated. */
	public static function source_changed( int $post_id ): bool {
		$mt = get_post_meta( $post_id, Vfd_Store::META_MT, true );
		if ( ! is_array( $mt ) || empty( $mt['source_id'] ) || Vfd_Source::of_post( $post_id ) !== Vfd_Source::Manual ) {
			return false;
		}
		$source_id = (int) $mt['source_id'];
		if ( ! get_post( $source_id ) ) {
			return false;
		}
		return self::manual_hashes( $source_id ) !== (array) ( $mt['hashes'] ?? array() );
	}

	/**
	 * "Käännä uudelleen": overwrite one machine translated version of a
	 * käsin lisätty kohde. The user's right to edit this post was checked, so
	 * the translation is written only while this post is still the source's
	 * version in its language: the source's Polylang group may have been
	 * relinked to another user's kohde since. A version of a DataHub-kohde is
	 * refused.
	 */
	public static function retranslate( int $post_id, ?Vfd_Translator $translator = null ): true|WP_Error {
		// A DataHub-kohde is retranslated by the sync, field by field; the editor shows no button for it.
		if ( Vfd_Source::of_post( $post_id ) !== Vfd_Source::Manual ) {
			return new WP_Error( 'vfd_mt_datahub', __( 'DataHub-kohteen käännös uusitaan automaattisesti synkronoinnissa.', 'circleone-datahub' ) );
		}
		if ( ! self::user_may_translate() ) {
			return new WP_Error( 'vfd_mt_capability', __( 'Sinulla ei ole oikeutta käyttää konekäännöstä.', 'circleone-datahub' ) );
		}
		$mt     = get_post_meta( $post_id, Vfd_Store::META_MT, true );
		$source = is_array( $mt ) && ! empty( $mt['source_id'] ) ? (int) $mt['source_id'] : Vfd_Store::primary( Vfd_Store::versions( $post_id ) );
		if ( ! $source || $source === $post_id ) {
			return new WP_Error( 'vfd_mt_no_source', __( 'Kohteella ei ole suomenkielistä versiota, josta kääntää.', 'circleone-datahub' ) );
		}
		// The translation reads the source: its text must be public, or the user's own to read.
		$source_post = get_post( $source );
		$public      = $source_post && $source_post->post_status === 'publish' && (string) $source_post->post_password === '';
		if ( ! $source_post || $source_post->post_status === 'trash' || ( is_user_logged_in() && ! $public && ! current_user_can( 'edit_post', $source ) ) ) {
			return new WP_Error( 'vfd_mt_source_hidden', __( 'Suomenkielistä versiota ei ole julkaistu, joten sitä ei voi kääntää.', 'circleone-datahub' ) );
		}
		// The translation goes to the source's version in this language: it must be this post, whose edit right was checked.
		if ( (int) ( Vfd_Store::versions( $source )[ Vfd_Lang::of_post( $post_id ) ] ?? 0 ) !== $post_id ) {
			return new WP_Error( 'vfd_mt_not_linked', __( 'Tämä kieliversio ei ole enää linkitetty suomenkieliseen versioon, josta se käännettiin. Tarkista kohteen kieliversiot.', 'circleone-datahub' ) );
		}
		$translator ??= Vfd_Sync::make_translator( (int) Vfd_Settings::get( 'char_budget' ) );
		$result       = self::translate_manual( $source, $translator, array( Vfd_Lang::of_post( $post_id ) ), true );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * The logged-in user may use machine translation. Polylang Pro 3.8 and
	 * later restrict it by role when PLL_ENABLE_MACHINE_TRANSLATION_CAPABILITIES
	 * is set: its map_meta_cap filter answers machine_translate, yes for
	 * everyone without the constant and for administrators with it. An older
	 * Polylang Pro has no such capability, and no user (cron, WP-CLI) is the
	 * site itself, whose translations the settings allow.
	 */
	public static function user_may_translate(): bool {
		if ( ! is_user_logged_in() || ! class_exists( 'WP_Syntex\\Polylang_Pro\\Modules\\Capabilities\\Mapper\\Machine_Translation' ) ) {
			return true;
		}
		return current_user_can( 'machine_translate' );
	}

	/** @return int[] Published käsin lisätyt kohteet in the default language without a password that lack a site language. */
	public static function manual_queue(): array {
		if ( ! Vfd_Lang::is_multilingual() ) {
			return array();
		}
		$site    = Vfd_Lang::site_languages();
		$default = Vfd_Lang::default_language();
		$queue   = array();
		foreach ( Vfd_Store::query(
			array(
				'post_status' => 'publish',
				'meta_key'    => Vfd_Fields::SOURCE,
				'meta_value'  => Vfd_Source::Manual->value,
			)
		) as $post_id ) {
			if ( Vfd_Lang::of_post( $post_id ) === $default && (string) get_post( $post_id )->post_password === '' && array_diff( $site, array_keys( Vfd_Store::versions( $post_id ) ) ) ) {
				$queue[] = $post_id;
			}
		}
		return $queue;
	}

	/** A käsin lisätty kohde was published: translate its missing versions soon instead of waiting for the sync. */
	public static function maybe_schedule_manual( string $new_status, string $old_status, $post ): void {
		if ( $new_status !== 'publish' || Vfd_Store::$writing || ! is_object( $post ) || $post->post_type !== Vfd_Store::POST_TYPE ) {
			return;
		}
		if ( Vfd_Source::of_post( (int) $post->ID ) !== Vfd_Source::Manual || ! Vfd_Translator::is_available() ) {
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_MANUAL, array( (int) $post->ID ) ) ) {
			wp_schedule_single_event( time() + 30, self::CRON_MANUAL, array( (int) $post->ID ) );
		}
	}

	/**
	 * Missing versions are made only for a published käsin lisätty kohde of
	 * the default language without a password or piilotus: a new version is
	 * public and has no password. The post is read from the database again,
	 * because a sync may have cached it earlier in the same request.
	 */
	private static function may_add_versions( int $source_id ): bool {
		clean_post_cache( $source_id );
		$post = get_post( $source_id );
		return $post && $post->post_status === 'publish' && (string) $post->post_password === '' && Vfd_Lang::of_post( $source_id ) === Vfd_Lang::default_language() && ! Vfd_Store::is_hidden( $source_id );
	}

	public static function run_manual_event( int $post_id ): void {
		if ( ! self::may_add_versions( $post_id ) ) {
			return;
		}
		$result = self::translate_manual( $post_id, Vfd_Sync::make_translator( (int) Vfd_Settings::get( 'char_budget' ) ) );
		Vfd_Logger::log( is_wp_error( $result ) ? 'Manual translation failed: ' . $result->get_error_message() : sprintf( 'Manual translation: %d versions created.', $result['translated'] ), array( 'post' => $post_id ) );
	}

	/* ------------------------------------------------------------ nimet */

	/**
	 * Give every machine translated version the name of the version it was
	 * translated from, for a site whose names were translated before the
	 * setting existed. Texts are left alone. A version does not record who
	 * typed its name, so a name an editor corrected is replaced as well.
	 *
	 * @return array<int, array{post_id: int, lang: string, old: string, new: string}> the names that changed, or with $dry_run would
	 */
	public static function reset_names( bool $dry_run = false ): array {
		$rows = array();
		$mine = array(
			'meta_key'   => Vfd_Store::META_MACHINE_TRANSLATED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a one-off command
			'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a one-off command
		);
		foreach ( Vfd_Store::query( $mine ) as $post_id ) {
			$mt        = get_post_meta( $post_id, Vfd_Store::META_MT, true );
			$mt        = is_array( $mt ) ? $mt : array();
			$source_id = (int) ( $mt['source_id'] ?? Vfd_Store::versions( $post_id )[ (string) ( $mt['source'] ?? '' ) ] ?? 0 );
			$source    = $source_id && $source_id !== $post_id ? get_post( $source_id ) : null;
			$old       = (string) get_post( $post_id )->post_title;
			if ( ! $source || $source->post_status === 'trash' || get_post_status( $post_id ) === 'trash' || (string) $source->post_title === $old ) {
				continue;
			}
			$rows[] = array(
				'post_id' => $post_id,
				'lang'    => Vfd_Lang::of_post( $post_id ),
				'old'     => $old,
				'new'     => (string) $source->post_title,
			);
			if ( $dry_run ) {
				continue;
			}
			Vfd_Store::$writing = true;
			try {
				wp_update_post(
					array(
						'ID'         => $post_id,
						'post_title' => (string) $source->post_title,
					)
				);
			} finally {
				Vfd_Store::$writing = false;
			}
		}
		return $rows;
	}

	/* ------------------------------------------------------------ reader notice */

	/** Notice shown to readers above a machine translated text. */
	public static function notice_text( string $lang ): string {
		return match ( $lang ) {
			'fi'    => 'Tämä teksti on konekäännetty.',
			'uk'    => 'Цей текст перекладено машинним перекладом.',
			default => 'This text has been machine translated.',
		};
	}

	public static function prepend_notice( string $content ): string {
		$post_id = (int) get_the_ID();
		if ( ! $post_id || get_post_type( $post_id ) !== Vfd_Store::POST_TYPE || ! get_post_meta( $post_id, Vfd_Store::META_MACHINE_TRANSLATED, true ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$lang   = Vfd_Lang::of_post( $post_id );
		$notice = '<p class="vfd-machine-translated" lang="' . esc_attr( $lang ) . '">' . esc_html( self::notice_text( $lang ) ) . '</p>';
		/**
		 * Filter the konekäännös notice above a machine translated kohde. Return '' to hide it.
		 *
		 * @param string $notice  HTML.
		 * @param int    $post_id Kohde.
		 */
		$notice = (string) apply_filters( 'vfd_machine_translation_notice', $notice, $post_id );
		return $notice . $content;
	}
}
