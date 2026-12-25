<?php

/**
 * Kohteet in wp-admin: DataHub-kentät locked for DataHub-kohteet, the source
 * and page columns, the "Ilman kategoriaa" list and "Käännä uudelleen" for
 * machine translated versions of käsin lisätyt kohteet.
 *
 * Editors create and edit kohteet with the same capabilities as posts.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Editor {

	public const RETRANSLATE_ACTION = 'vfd_retranslate';
	public const UNCATEGORIZED_VAR  = 'vfd_uncategorized';

	public static function register(): void {
		// save_post, not save_post_{$post_type}: ACF writes the form's fields on save_post at
		// priority 10, after save_post_{$post_type}, and piilotus and propagation read them.
		add_action( 'save_post', array( self::class, 'on_save' ), 20 );
		add_filter( 'wp_insert_post_data', array( self::class, 'protect_datahub_text' ), 10, 2 );
		add_filter( 'acf/prepare_field', array( self::class, 'prepare_field' ) );
		add_filter( 'acf/pre_update_value', array( self::class, 'guard_datahub_value' ), 10, 4 );
		add_filter( 'add_post_metadata', array( self::class, 'guard_restored_meta' ), 10, 3 );
		add_filter( 'update_post_metadata', array( self::class, 'guard_restored_meta' ), 10, 3 );
		add_filter( 'acf/update_value/type=url', array( self::class, 'clean_url_value' ), 10, 3 );
		add_filter( 'acf/validate_value/type=url', array( self::class, 'validate_url_value' ), 10, 3 );
		add_action( 'add_meta_boxes_' . Vfd_Store::POST_TYPE, array( self::class, 'add_meta_boxes' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue_editor_lock' ) );
		add_action( 'admin_head-post.php', array( self::class, 'locked_field_styles' ) );
		add_action( 'admin_post_' . self::RETRANSLATE_ACTION, array( self::class, 'handle_retranslate' ) );
		add_action( 'admin_notices', array( self::class, 'retranslate_notice' ) );

		add_filter( 'manage_' . Vfd_Store::POST_TYPE . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . Vfd_Store::POST_TYPE . '_posts_custom_column', array( self::class, 'column_value' ), 10, 2 );
		add_filter( 'views_edit-' . Vfd_Store::POST_TYPE, array( self::class, 'views' ) );
		add_action( 'pre_get_posts', array( self::class, 'filter_uncategorized' ) );
	}

	private static function is_datahub( int $post_id ): bool {
		return $post_id > 0 && Vfd_Source::of_post( $post_id ) === Vfd_Source::Datahub;
	}

	public static function on_save( int $post_id ): void {
		if ( get_post_type( $post_id ) !== Vfd_Store::POST_TYPE || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		Vfd_Store::after_editor_save( $post_id );
	}

	/** Title and description of a DataHub-kohde come from DataHub: an editor's save keeps them. */
	public static function protect_datahub_text( array $data, array $postarr ): array {
		$post_id = (int) ( $postarr['ID'] ?? 0 );
		if ( Vfd_Store::$writing || ( $data['post_type'] ?? '' ) !== Vfd_Store::POST_TYPE || ! self::is_datahub( $post_id ) ) {
			return $data;
		}
		$current = get_post( $post_id );
		if ( $current ) {
			$data['post_title']   = wp_slash( $current->post_title );
			$data['post_content'] = wp_slash( $current->post_content );
		}
		return $data;
	}

	/** Lock DataHub-kentät of a DataHub-kohde; hide the lisälinkit that only käsin lisätyt kohteet have. */
	public static function prepare_field( array|false $field ): array|false {
		if ( ! is_array( $field ) ) {
			return $field;
		}
		$post_id = (int) ( get_the_ID() ?: absint( wp_unslash( $_GET['post'] ?? 0 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which post is being edited
		$name    = (string) ( $field['_name'] ?? $field['name'] ?? '' );
		if ( get_post_type( $post_id ) !== Vfd_Store::POST_TYPE ) {
			return $field;
		}
		if ( $name === Vfd_Fields::SOURCE ) {
			$field['value'] = Vfd_Source::of_post( $post_id )->value;
			return $field;
		}
		if ( $name === Vfd_Fields::DATAHUB_ID && ! self::is_datahub( $post_id ) && ! Vfd_Store::may_set_identity( get_current_user_id() ) ) {
			$field['readonly']     = 1; // guard_datahub_value() keeps the stored value
			$field['instructions'] = __( 'Vain toimittaja voi liittää kohteeseen DataHub-id:n.', 'circleone-datahub' );
			return $field;
		}
		if ( ! self::is_datahub( $post_id ) ) {
			return $field;
		}
		if ( in_array( $name, Vfd_Fields::MANUAL_ONLY_FIELDS, true ) ) {
			return false;
		}
		if ( in_array( $name, Vfd_Fields::DATAHUB_FIELDS, true ) || $name === Vfd_Fields::DATAHUB_ID ) {
			// readonly/disabled only where ACF treats them as input attributes (a checkbox reads
			// 'disabled' as a list of choices); everything else is locked by CSS and guard_datahub_value().
			if ( in_array( $field['type'] ?? '', array( 'text', 'email', 'url', 'number', 'textarea' ), true ) ) {
				$field['readonly'] = 1;
			}
			$field['wrapper']['class'] = trim( ( $field['wrapper']['class'] ?? '' ) . ' vfd-locked' );
			$field['instructions']     = __( 'Tieto tulee DataHubista. Korjaa se DataHubissa.', 'circleone-datahub' );
		}
		return $field;
	}

	/**
	 * Only a toimittaja changes the DataHub-id or the source of a kohde,
	 * through any ACF write. A form save never changes a DataHub-kenttä of a
	 * DataHub-kohde. The sync still can.
	 */
	public static function guard_datahub_value( mixed $check, mixed $value, int|string $post_id, array $field ): mixed {
		if ( Vfd_Store::$writing || ! is_numeric( $post_id ) ) {
			return $check;
		}
		$name = (string) ( $field['name'] ?? '' );
		if ( in_array( $name, array( Vfd_Fields::SOURCE, Vfd_Fields::DATAHUB_ID ), true ) && ! Vfd_Store::may_set_identity( get_current_user_id() ) ) {
			return true; // short-circuit: keep the stored value
		}
		if ( ! doing_action( 'acf/save_post' ) || ! self::is_datahub( (int) $post_id ) ) {
			return $check;
		}
		if ( in_array( $name, Vfd_Fields::DATAHUB_FIELDS, true ) || in_array( $name, array( Vfd_Fields::SOURCE, Vfd_Fields::DATAHUB_ID ), true ) ) {
			return true; // short-circuit: keep the stored value
		}
		return $check;
	}

	/**
	 * Restoring an autosave (wp-admin/revision.php) copies its ACF fields onto
	 * the kohde with update_metadata() (ACF's wp_restore_post_revision), past
	 * guard_datahub_value(). The autosave holds whatever its user's preview
	 * save sent, so the copy keeps the rules of a form save: a DataHub-kohde
	 * keeps its DataHub-kentät, and only a toimittaja changes the identity.
	 */
	public static function guard_restored_meta( mixed $check, int $object_id, string $meta_key ): mixed {
		if ( null !== $check || Vfd_Store::$writing || ! doing_action( 'wp_restore_post_revision' ) || get_post_type( $object_id ) !== Vfd_Store::POST_TYPE ) {
			return $check;
		}
		$name     = ltrim( $meta_key, '_' ); // ACF's reference key of a field is its name with "_"
		$identity = array( Vfd_Fields::SOURCE, Vfd_Fields::DATAHUB_ID );
		if ( in_array( $name, $identity, true ) && ! Vfd_Store::may_set_identity( get_current_user_id() ) ) {
			return false;
		}
		if ( ! self::is_datahub( $object_id ) ) {
			return $check;
		}
		foreach ( array_merge( Vfd_Fields::DATAHUB_FIELDS, $identity ) as $field ) {
			if ( $name === $field || str_starts_with( $name, $field . '_' ) ) { // a repeater row is "<name>_<n>_<sub>"
				return false;
			}
		}
		return $check;
	}

	/**
	 * An address field of a kohde keeps only an http or https address, as the
	 * sync stores DataHub's (Vfd_Fields::url()): ACF's own URL field takes
	 * anything with "://", javascript:// included. Repeater sub fields are
	 * written one by one through the same filter.
	 */
	public static function clean_url_value( mixed $value, int|string $post_id, array $field ): mixed {
		return self::is_own_field( $field ) ? Vfd_Fields::url( $value ) : $value;
	}

	/** The form tells the editor why an address is refused instead of emptying it. */
	public static function validate_url_value( mixed $valid, mixed $value, array $field ): mixed {
		if ( true !== $valid || ! self::is_own_field( $field ) || ! is_scalar( $value ) || trim( (string) $value ) === '' || Vfd_Fields::url( $value ) !== '' ) {
			return $valid;
		}
		return __( 'Anna verkko-osoite, joka alkaa http:// tai https://.', 'circleone-datahub' );
	}

	private static function is_own_field( array $field ): bool {
		return str_starts_with( (string) ( $field['key'] ?? '' ), Vfd_Fields::key( 'vfd_' ) );
	}

	public static function locked_field_styles(): void {
		echo '<style>.vfd-locked .acf-input{pointer-events:none;opacity:.75}.vfd-locked .acf-actions,.vfd-locked .acf-row-handle .acf-icon{display:none}</style>';
	}

	/** The block editor shows a DataHub-kohde's title and text read-only. */
	public static function enqueue_editor_lock(): void {
		$post_id = absint( wp_unslash( $_GET['post'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which post is being edited
		if ( get_post_type( $post_id ) !== Vfd_Store::POST_TYPE || ! self::is_datahub( $post_id ) ) {
			return;
		}
		$message = __( 'Tämä kohde tulee Visit Finland DataHubista. Nimi, kuvaus ja DataHub-kentät päivittyvät synkronoinnissa, joten korjaa ne DataHubissa. Voit muuttaa kategorioita, lisätietoa, kohteen sivua ja piilotusta.', 'circleone-datahub' );
		wp_register_style( 'vfd-editor-lock', false, array(), VFD_VERSION );
		wp_enqueue_style( 'vfd-editor-lock' );
		wp_add_inline_style( 'vfd-editor-lock', '.editor-styles-wrapper .wp-block-post-title,.editor-styles-wrapper .is-root-container{pointer-events:none;opacity:.8}' );
		wp_register_script( 'vfd-editor-lock', false, array( 'wp-data', 'wp-notices', 'wp-dom-ready' ), VFD_VERSION, true );
		wp_enqueue_script( 'vfd-editor-lock' );
		wp_add_inline_script( 'vfd-editor-lock', 'wp.domReady(function(){wp.data.dispatch("core/notices").createNotice("info",' . wp_json_encode( $message ) . ',{isDismissible:false,id:"vfd-datahub"});});' );
	}

	/* ------------------------------------------------------------ meta boxes */

	public static function add_meta_boxes( WP_Post $post ): void {
		$mt = get_post_meta( $post->ID, Vfd_Store::META_MT, true );
		if ( is_array( $mt ) && $mt ) {
			add_meta_box( 'vfd-machine-translation', __( 'Konekäännös', 'circleone-datahub' ), array( self::class, 'render_mt_box' ), Vfd_Store::POST_TYPE, 'side', 'high' );
		}
		if ( self::is_datahub( $post->ID ) ) {
			add_meta_box( 'vfd-datahub', __( 'DataHub', 'circleone-datahub' ), array( self::class, 'render_datahub_box' ), Vfd_Store::POST_TYPE, 'side', 'high' );
		}
	}

	public static function render_datahub_box( WP_Post $post ): void {
		echo '<p>' . esc_html__( 'Tämä kohde tulee DataHubista. Virheet korjataan DataHubissa, ja asiaton kohde piilotetaan.', 'circleone-datahub' ) . '</p>';
		if ( Vfd_Store::is_departed( $post->ID ) ) {
			echo '<p><strong>' . esc_html__( 'Kohde ei enää löydy DataHubista, joten se on piilotettu. Se palaa näkyviin, jos se palaa DataHubiin.', 'circleone-datahub' ) . '</strong></p>';
		}
		$run = (string) get_post_meta( $post->ID, Vfd_Store::META_RUN, true );
		if ( $run !== '' ) {
			/* translators: %s: date and time of the last sync */
			echo '<p class="description">' . esc_html( sprintf( __( 'Viimeksi synkronoitu: %s', 'circleone-datahub' ), substr( $run, 6, 2 ) . '.' . substr( $run, 4, 2 ) . '.' . substr( $run, 0, 4 ) . ' ' . substr( $run, 8, 2 ) . ':' . substr( $run, 10, 2 ) ) ) . '</p>';
		}
	}

	public static function render_mt_box( WP_Post $post ): void {
		$mt = (array) get_post_meta( $post->ID, Vfd_Store::META_MT, true );
		/* translators: 1: source language code, 2: date and time */
		echo '<p>' . esc_html( sprintf( __( 'Teksti on konekäännetty kielestä %1$s %2$s.', 'circleone-datahub' ), strtoupper( (string) ( $mt['source'] ?? '' ) ), wp_date( 'j.n.Y H:i', (int) ( $mt['at'] ?? 0 ) ) ) ) . '</p>';
		if ( self::is_datahub( $post->ID ) ) {
			echo '<p class="description">' . esc_html__( 'Käännös uusitaan automaattisesti, kun DataHubin teksti muuttuu.', 'circleone-datahub' ) . '</p>';
			return;
		}
		if ( Vfd_Translations::source_changed( $post->ID ) ) {
			echo '<p><strong>' . esc_html__( 'Suomenkielinen versio on muuttunut käännöksen jälkeen.', 'circleone-datahub' ) . '</strong></p>';
		}
		if ( ! Vfd_Translations::user_may_translate() ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::RETRANSLATE_ACTION . '&post=' . $post->ID ), self::RETRANSLATE_ACTION . '_' . $post->ID );
		echo '<p><a class="button" href="' . esc_url( $url ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Käännös korvaa tämän kieliversion nimen, kuvauksen, lisätietoa ja lisälinkkien otsikot. Jatketaanko?', 'circleone-datahub' ) ) ) . ')">' . esc_html__( 'Käännä uudelleen', 'circleone-datahub' ) . '</a></p>';
	}

	public static function handle_retranslate(): void {
		$post_id = absint( wp_unslash( $_GET['post'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- check_admin_referer() on the next line
		check_admin_referer( self::RETRANSLATE_ACTION . '_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) || get_post_type( $post_id ) !== Vfd_Store::POST_TYPE ) {
			wp_die( esc_html__( 'Sinulla ei ole oikeutta muokata tätä kohdetta.', 'circleone-datahub' ), 403 );
		}
		$result = Vfd_Translations::retranslate( $post_id );
		if ( is_wp_error( $result ) ) {
			self::remember_retranslate_error( $result );
		}
		wp_safe_redirect( add_query_arg( 'vfd_retranslated', is_wp_error( $result ) ? 'error' : 'ok', get_edit_post_link( $post_id, 'url' ) ) );
		exit;
	}

	/**
	 * The error of a failed "Käännä uudelleen" waits for the user's next
	 * screen. It travels in a transient, not in the address, so a link cannot
	 * put a text of its own in an admin notice.
	 */
	public static function remember_retranslate_error( WP_Error $error ): void {
		set_transient( self::retranslate_error_key(), $error->get_error_message(), MINUTE_IN_SECONDS );
	}

	private static function retranslate_error_key(): string {
		return 'vfd_retranslate_error_' . get_current_user_id();
	}

	public static function retranslate_notice(): void {
		$status = isset( $_GET['vfd_retranslated'] ) ? sanitize_key( wp_unslash( $_GET['vfd_retranslated'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $status === 'ok' ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Kieliversio käännettiin uudelleen.', 'circleone-datahub' ) . '</p></div>';
			return;
		}
		if ( $status !== 'error' ) {
			return;
		}
		$message = (string) get_transient( self::retranslate_error_key() );
		delete_transient( self::retranslate_error_key() );
		if ( $message === '' ) {
			return;
		}
		/* translators: %s: error message */
		echo '<div class="notice notice-error"><p>' . esc_html( sprintf( __( 'Käännös epäonnistui: %s', 'circleone-datahub' ), $message ) ) . '</p></div>';
	}

	/* ------------------------------------------------------------ list table */

	public static function columns( array $columns ): array {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( $key === 'title' ) {
				$out['vfd_source'] = __( 'Lähde', 'circleone-datahub' );
				$out['vfd_page']   = __( 'Sivu', 'circleone-datahub' );
			}
		}
		return $out;
	}

	public static function column_value( string $column, int $post_id ): void {
		if ( $column === 'vfd_page' ) {
			self::page_column( $post_id );
		}
		if ( $column !== 'vfd_source' ) {
			return;
		}
		$labels = array( Vfd_Source::of_post( $post_id )->label() );
		if ( Vfd_Store::is_departed( $post_id ) ) {
			$labels[] = __( 'poistunut DataHubista', 'circleone-datahub' );
		}
		if ( Vfd_Store::is_hidden( $post_id ) ) {
			$labels[] = __( 'piilotettu', 'circleone-datahub' );
		}
		if ( get_post_meta( $post_id, Vfd_Store::META_MACHINE_TRANSLATED, true ) ) {
			$labels[] = Vfd_Translations::source_changed( $post_id ) ? __( 'konekäännetty, suomenkielinen muuttunut', 'circleone-datahub' ) : __( 'konekäännetty', 'circleone-datahub' );
		}
		echo esc_html( implode( ', ', $labels ) );
	}

	/**
	 * Kohteen sivu of a version: the page readers get in its language, or the
	 * chosen page with a note when that language has no published one.
	 */
	private static function page_column( int $post_id ): void {
		$public = Vfd_Page::of( $post_id );
		$page   = $public ?: Vfd_Page::chosen( $post_id );
		if ( ! $page ) {
			return;
		}
		// A page that is not published is named only to a user who may read it.
		$title = esc_html( Vfd_Page::readable( $page ) ? get_the_title( $page ) : __( 'julkaisematon sivu', 'circleone-datahub' ) );
		$link  = (string) get_edit_post_link( $page );
		echo $link !== '' ? '<a href="' . esc_url( $link ) . '">' . $title . '</a>' : $title; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the title is escaped above
		if ( ! $public ) {
			echo ' ' . esc_html__( '(ei julkaistua sivua tällä kielellä)', 'circleone-datahub' );
		}
	}

	/** "Ilman kategoriaa (n)" above the list of kohteet. */
	public static function views( array $views ): array {
		$count                      = (int) ( new WP_Query(
			array(
				'post_type'              => Vfd_Store::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'tax_query'              => array(
					array(
						'taxonomy' => Vfd_Store::TAXONOMY,
						'operator' => 'NOT EXISTS',
					),
				), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			)
		) )->found_posts;
		$current                    = ! empty( $_GET[ self::UNCATEGORIZED_VAR ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$url                        = add_query_arg(
			array(
				'post_type'             => Vfd_Store::POST_TYPE,
				self::UNCATEGORIZED_VAR => 1,
			),
			admin_url( 'edit.php' )
		);
		$views['vfd_uncategorized'] = sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( $url ), $current ? ' class="current" aria-current="page"' : '', esc_html__( 'Ilman kategoriaa', 'circleone-datahub' ), $count );
		return $views;
	}

	public static function filter_uncategorized( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || $query->get( 'post_type' ) !== Vfd_Store::POST_TYPE || empty( $_GET[ self::UNCATEGORIZED_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$query->set(
			'tax_query',
			array(
				array(
					'taxonomy' => Vfd_Store::TAXONOMY,
					'operator' => 'NOT EXISTS',
				),
			)
		);
	}
}
