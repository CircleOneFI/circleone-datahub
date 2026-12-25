<?php

/**
 * Settings page, synkronointi status page and admin notices. Changing the
 * settings and running the sync require manage_options and a nonce.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Admin {

	public const SETTINGS_SLUG = 'vfd-settings';
	public const SYNC_SLUG     = 'vfd-sync';
	public const GROUP         = 'vfd_settings_group';

	/** @var array<string, true|WP_Error> Keys tested in this request, so the double sanitise of a first save pings once. */
	private static array $tested_keys = array();

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'register_menu' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		add_action( 'admin_post_vfd_sync_now', array( self::class, 'handle_sync_now' ) );
		add_action( 'admin_post_vfd_cancel_sync', array( self::class, 'handle_cancel_sync' ) );
	}

	public static function acf_missing_notice(): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Visit Finland DataHub tarvitsee Advanced Custom Fields Pro -lisäosan. Kohteita ei synkronoida ennen kuin ACF Pro on käytössä.', 'circleone-datahub' ) . '</p></div>';
		}
	}

	private static function page_url( string $slug, array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => Vfd_Store::POST_TYPE,
					'page'      => $slug,
				),
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	public static function register_menu(): void {
		$parent = 'edit.php?post_type=' . Vfd_Store::POST_TYPE;
		add_submenu_page( $parent, __( 'DataHub-synkronointi', 'circleone-datahub' ), __( 'Synkronointi', 'circleone-datahub' ), 'manage_options', self::SYNC_SLUG, array( self::class, 'render_sync_page' ) );
		add_submenu_page( $parent, __( 'DataHub-asetukset', 'circleone-datahub' ), __( 'Asetukset', 'circleone-datahub' ), 'manage_options', self::SETTINGS_SLUG, array( self::class, 'render_settings_page' ) );
	}

	public static function register_settings(): void {
		register_setting(
			self::GROUP,
			Vfd_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => Vfd_Settings::defaults(),
			)
		);
	}

	/** Sanitise the settings form. A new API key is tested before it is stored. */
	public static function sanitize( mixed $input ): array {
		$current = Vfd_Settings::all();
		$input   = is_array( $input ) ? $input : array();

		$key = isset( $input['api_key'] ) ? trim( (string) $input['api_key'] ) : '';
		if ( ! empty( $input['clear_api_key'] ) ) {
			$current['api_key'] = '';
		} elseif ( $key !== '' && ! Vfd_Settings::api_key_from_constant() ) {
			$first  = ! array_key_exists( $key, self::$tested_keys );
			$result = self::$tested_keys[ $key ] ??= ( new Vfd_Client( Vfd_Settings::api_url(), $key, 15 ) )->ping();
			if ( ! $first ) {
				$current['api_key'] = is_wp_error( $result ) ? $current['api_key'] : $key; // second pass of the same save
			} elseif ( is_wp_error( $result ) ) {
				// WordPress prints settings errors as HTML, and the error can carry text of DataHub's response.
				/* translators: %s: error message from DataHub */
				add_settings_error( Vfd_Settings::OPTION, 'vfd_key', sprintf( __( 'API-avainta ei tallennettu, koska DataHub ei hyväksynyt sitä: %s', 'circleone-datahub' ), esc_html( $result->get_error_message() ) ) );
			} else {
				$current['api_key'] = $key;
				add_settings_error( Vfd_Settings::OPTION, 'vfd_key', __( 'API-avain toimii ja tallennettiin.', 'circleone-datahub' ), 'success' );
			}
		}

		$city                 = preg_replace( '/\D/', '', (string) ( $input['city_code'] ?? '' ) );
		$current['city_code'] = $city !== '' ? str_pad( $city, 3, '0', STR_PAD_LEFT ) : '';
		// On the first save WordPress sanitises twice (update_option, then add_option),
		// so the second pass gets the arrays the first one returned.
		$current['always_ids']          = Vfd_Settings::id_list( $input['always_ids'] ?? '' );
		$current['never_ids']           = Vfd_Settings::id_list( $input['never_ids'] ?? '' );
		$current['travel_page']         = absint( $input['travel_page'] ?? 0 );
		$current['tree_enabled']        = ! empty( $input['tree_enabled'] );
		$current['sync_enabled']        = ! empty( $input['sync_enabled'] );
		$current['translation_enabled'] = ! empty( $input['translation_enabled'] );
		$current['translate_names']     = ! empty( $input['translate_names'] );
		$current['char_budget']         = max( 0, (int) ( $input['char_budget'] ?? 0 ) );
		$email                          = sanitize_email( (string) ( $input['notify_email'] ?? '' ) );
		$current['notify_email']        = is_email( $email ) ? $email : '';

		// Every save of the form takes the language versions of the matkailusivu again from Polylang.
		Vfd_Travel_Page::repin();

		if ( ! get_option( 'vfd_configured_at' ) && ( Vfd_Settings::api_key_from_constant() || $current['api_key'] !== '' ) && ( $current['city_code'] !== '' || $current['always_ids'] ) ) {
			update_option( 'vfd_configured_at', time(), false );
		}
		return $current;
	}

	/* ------------------------------------------------------------ notices */

	public static function notices(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$link = static fn( string $slug, string $label ) => sprintf( ' <a href="%s">%s</a>', esc_url( self::page_url( $slug ) ), esc_html( $label ) );
		if ( ! Vfd_Settings::is_configured() ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || ! str_contains( (string) $screen->id, self::SETTINGS_SLUG ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Visit Finland DataHub: API-avain tai kuntakoodi puuttuu.', 'circleone-datahub' ) . $link( self::SETTINGS_SLUG, __( 'Avaa asetukset', 'circleone-datahub' ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			return;
		}
		if ( Vfd_Sync::is_failing() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'DataHub-synkronointi epäonnistuu. Sivusto näyttää viimeksi onnistuneesti haetut kohteet.', 'circleone-datahub' ) . $link( self::SYNC_SLUG, __( 'Näytä loki', 'circleone-datahub' ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} elseif ( Vfd_Sync::is_stale() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'DataHub-synkronointi ei ole onnistunut yli kahteen päivään. WP-Cron voi olla pysähtynyt.', 'circleone-datahub' ) . $link( self::SYNC_SLUG, __( 'Synkronoinnin tila', 'circleone-datahub' ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/* ------------------------------------------------------------ actions */

	public static function handle_sync_now(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Ei oikeuksia.', 'circleone-datahub' ), 403 );
		}
		check_admin_referer( 'vfd_sync_now' );
		if ( ! Vfd_Settings::is_configured() ) {
			wp_safe_redirect( self::page_url( self::SYNC_SLUG, array( 'vfd_msg' => 'notconf' ) ) );
			exit;
		}
		if ( ! Vfd_Sync::start( Vfd_Sync_Mode::Full, false ) ) {
			wp_safe_redirect( self::page_url( self::SYNC_SLUG, array( 'vfd_msg' => 'running' ) ) );
			exit;
		}
		// Do as much as possible inside this request, then hand over to cron.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		Vfd_Sync::run_to_completion( 20 );
		wp_safe_redirect( self::page_url( self::SYNC_SLUG, array( 'vfd_msg' => 'started' ) ) );
		exit;
	}

	public static function handle_cancel_sync(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Ei oikeuksia.', 'circleone-datahub' ), 403 );
		}
		check_admin_referer( 'vfd_cancel_sync' );
		Vfd_Sync::cancel();
		wp_safe_redirect( self::page_url( self::SYNC_SLUG, array( 'vfd_msg' => 'cancelled' ) ) );
		exit;
	}

	/* ------------------------------------------------------------ pages */

	public static function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s           = Vfd_Settings::all();
		$name        = Vfd_Settings::OPTION;
		$multi       = Vfd_Lang::is_multilingual();
		$mt_possible = $multi && class_exists( 'WP_Syntex\\Polylang_Pro\\Modules\\Machine_Translation\\Factory' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'DataHub-asetukset', 'circleone-datahub' ); ?></h1>
			<?php settings_errors( $name ); ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<h2><?php esc_html_e( 'Rajapinta', 'circleone-datahub' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="vfd-api-key"><?php esc_html_e( 'API-avain', 'circleone-datahub' ); ?></label></th>
						<td>
							<?php if ( Vfd_Settings::api_key_from_constant() ) : ?>
								<p><?php esc_html_e( 'Avain on määritetty vakiolla VFD_API_KEY.', 'circleone-datahub' ); ?></p>
							<?php else : ?>
								<input type="password" id="vfd-api-key" name="<?php echo esc_attr( $name ); ?>[api_key]" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( $s['api_key'] !== '' ? __( 'Tallennettu. Kirjoita uusi avain vaihtaaksesi.', 'circleone-datahub' ) : '' ); ?>">
								<?php if ( $s['api_key'] !== '' ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[clear_api_key]" value="1"> <?php esc_html_e( 'Poista tallennettu avain', 'circleone-datahub' ); ?></label>
								<?php endif; ?>
								<p class="description"><?php esc_html_e( 'Business Finlandin DataHub-tilauksen avain (ocp-apim-subscription-key). Avain testataan tallennettaessa eikä sitä näytetä lomakkeella. Vaihtoehtoisesti define(\'VFD_API_KEY\', \'...\') wp-config.php:ssa.', 'circleone-datahub' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="vfd-city"><?php esc_html_e( 'Kuntakoodi', 'circleone-datahub' ); ?></label></th>
						<td>
							<input type="text" id="vfd-city" name="<?php echo esc_attr( $name ); ?>[city_code]" value="<?php echo esc_attr( $s['city_code'] ); ?>" class="small-text" inputmode="numeric">
							<p class="description"><?php esc_html_e( 'Tilastokeskuksen kuntakoodi, esimerkiksi 783 (Säkylä). Kunnan postinumeroalueiden kohteet tuodaan.', 'circleone-datahub' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="vfd-always"><?php esc_html_e( 'Tuo aina', 'circleone-datahub' ); ?></label></th>
						<td>
							<textarea id="vfd-always" name="<?php echo esc_attr( $name ); ?>[always_ids]" rows="4" class="large-text code"><?php echo esc_textarea( implode( "\n", Vfd_Settings::always_ids() ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'DataHubin tuote-id:t, yksi riville. Tuodaan kunnasta riippumatta, esimerkiksi väärälle postinumerolle merkitty kohde.', 'circleone-datahub' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="vfd-never"><?php esc_html_e( 'Älä tuo', 'circleone-datahub' ); ?></label></th>
						<td>
							<textarea id="vfd-never" name="<?php echo esc_attr( $name ); ?>[never_ids]" rows="4" class="large-text code"><?php echo esc_textarea( implode( "\n", Vfd_Settings::never_ids() ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'DataHubin tuote-id:t, joita ei koskaan tuoda. Jo tuotu kohde piilotetaan kuten poistunut kohde.', 'circleone-datahub' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Automaattinen synkronointi', 'circleone-datahub' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[sync_enabled]" value="1" <?php checked( $s['sync_enabled'] ); ?>> <?php esc_html_e( 'Muutossynkronointi kahdesti päivässä ja täysi synkronointi kerran viikossa', 'circleone-datahub' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="vfd-email"><?php esc_html_e( 'Ilmoitukset', 'circleone-datahub' ); ?></label></th>
						<td>
							<input type="email" id="vfd-email" name="<?php echo esc_attr( $name ); ?>[notify_email]" value="<?php echo esc_attr( $s['notify_email'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>">
							<p class="description"><?php esc_html_e( 'Sähköposti, kun synkronointi alkaa epäonnistua ja kun se taas toimii. Tyhjä = sivuston ylläpitäjän osoite.', 'circleone-datahub' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Matkailusivu', 'circleone-datahub' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="vfd-travel"><?php esc_html_e( 'Matkailusivu', 'circleone-datahub' ); ?></label></th>
						<td>
							<?php
							$dropdown = array(
								'name'              => $name . '[travel_page]',
								'id'                => 'vfd-travel',
								'selected'          => (int) $s['travel_page'],
								'show_option_none'  => __( '(ei valittu)', 'circleone-datahub' ),
								'option_none_value' => '0',
								'lang'              => $multi ? Vfd_Lang::default_language() : '',
							);
							wp_dropdown_pages( $dropdown ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_pages() escapes the name, id and titles itself
							?>
							<p class="description"><?php esc_html_e( 'Kohteet näkyvät tämän sivun alasivuina URL:ssa, osionavigaatiossa ja murupolussa. Valitse oletuskielen sivu; muilla kielillä käytetään sen Polylang-käännöstä. Käännös otetaan käyttöön vasta, kun tallennat asetukset: kun lisäät tai vaihdat matkailusivun käännöksen, tallenna asetukset uudelleen.', 'circleone-datahub' ); ?></p>
							<?php foreach ( Vfd_Travel_Page::paths() as $lang => $entry ) : ?>
								<p><code><?php echo esc_html( strtoupper( $lang ) ); ?></code> <a href="<?php echo esc_url( $entry['url'] ); ?>"><?php echo esc_html( $entry['url'] ); ?></a></p>
							<?php endforeach; ?>
							<?php foreach ( Vfd_Travel_Page::pending_pins() as $lang => $next ) : ?>
								<p class="notice notice-info inline">
									<code><?php echo esc_html( strtoupper( $lang ) ); ?></code>
									<?php if ( $next ) : ?>
										<?php
										/* translators: %s: page title, id and status */
										printf( esc_html__( 'Matkailusivun Polylang-käännös on nyt %s. Se otetaan käyttöön, kun tallennat asetukset.', 'circleone-datahub' ), '<a href="' . esc_url( (string) get_edit_post_link( $next ) ) . '">' . esc_html( sprintf( '%s (#%d, %s)', get_the_title( $next ), $next, get_post_status( $next ) ) ) . '</a>' );
										?>
									<?php else : ?>
										<?php esc_html_e( 'Matkailusivun Polylang-ryhmässä ei ole enää tämän kielen sivua. Kun tallennat asetukset, tämän kielen kohteilta poistuu yläsivu.', 'circleone-datahub' ); ?>
									<?php endif; ?>
								</p>
							<?php endforeach; ?>
							<?php if ( (int) $s['travel_page'] && $multi && count( Vfd_Travel_Page::page_ids() ) < count( Vfd_Lang::site_languages() ) ) : ?>
								<p class="notice notice-warning inline"><?php esc_html_e( 'Matkailusivulta puuttuu käännös joillakin kielillä. Niiden kielten kohteilla ei ole yläsivua.', 'circleone-datahub' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Sivupuu', 'circleone-datahub' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[tree_enabled]" value="1" <?php checked( $s['tree_enabled'] ); ?>> <?php esc_html_e( 'Näytä kohteet matkailusivun alasivuina sivulistoissa (Page List -lohko, wp_list_pages)', 'circleone-datahub' ); ?></label></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Konekäännös', 'circleone-datahub' ); ?></h2>
				<?php if ( ! $mt_possible ) : ?>
					<p><?php esc_html_e( 'Konekäännös vaatii Polylang Pron ja sen konekäännöspalvelun (DeepL). Ilman niitä kohteet näytetään vain kielillä, joilla DataHubissa on teksti.', 'circleone-datahub' ); ?></p>
				<?php endif; ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Konekäännös', 'circleone-datahub' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[translation_enabled]" value="1" <?php checked( $s['translation_enabled'] ); ?>> <?php esc_html_e( 'Käännä puuttuvat kieliversiot Polylang Pron konekäännöksellä', 'circleone-datahub' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Kohteen nimi', 'circleone-datahub' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[translate_names]" value="1" <?php checked( $s['translate_names'] ); ?>> <?php esc_html_e( 'Käännä myös kohteen nimi', 'circleone-datahub' ); ?></label>
							<p class="description"><?php esc_html_e( 'Oletuksena konekäännetty kieliversio saa lähdekielen nimen sellaisenaan, koska yritysten ja paikkojen nimet kääntyvät usein väärin. DataHubin oma nimi käytetään aina, kun kielellä on sellainen. Muutos tulee DataHub-kohteisiin voimaan seuraavassa synkronoinnissa.', 'circleone-datahub' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="vfd-budget"><?php esc_html_e( 'Merkkibudjetti', 'circleone-datahub' ); ?></label></th>
						<td>
							<input type="number" min="0" step="1000" id="vfd-budget" name="<?php echo esc_attr( $name ); ?>[char_budget]" value="<?php echo esc_attr( (string) $s['char_budget'] ); ?>" class="small-text" style="width:8em">
							<p class="description"><?php esc_html_e( 'Enimmäismäärä merkkejä yhtä synkronointia kohden. 0 = rajaton.', 'circleone-datahub' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public static function render_sync_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state    = Vfd_Sync::state();
		$last     = Vfd_Sync::last_sync();
		$msg      = isset( $_GET['vfd_msg'] ) ? sanitize_key( wp_unslash( $_GET['vfd_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$messages = array(
			'started'   => array( 'success', __( 'Täysi synkronointi käynnistettiin. Se jatkuu taustalla, jos se ei ehtinyt valmistua.', 'circleone-datahub' ) ),
			'running'   => array( 'warning', __( 'Synkronointi on jo käynnissä.', 'circleone-datahub' ) ),
			'notconf'   => array( 'error', __( 'Anna ensin API-avain ja kuntakoodi asetuksissa.', 'circleone-datahub' ) ),
			'cancelled' => array( 'warning', __( 'Synkronointi peruttiin.', 'circleone-datahub' ) ),
		);
		$running  = Vfd_Sync::is_running();
		$time     = static fn( $ts ) => $ts ? wp_date( 'j.n.Y H:i', (int) $ts ) : '–';
		$step     = Vfd_Sync_Step::tryFrom( (string) ( $state['step'] ?? '' ) );
		$mode     = Vfd_Sync_Mode::tryFrom( (string) ( $state['mode'] ?? '' ) );
		$statuses = array(
			'running'   => __( 'käynnissä', 'circleone-datahub' ),
			'finished'  => __( 'valmis', 'circleone-datahub' ),
			'error'     => __( 'keskeytyi virheeseen', 'circleone-datahub' ),
			'cancelled' => __( 'peruttu', 'circleone-datahub' ),
		);
		$c        = (array) ( $state['counts'] ?? array() );
		if ( $running ) {
			echo '<meta http-equiv="refresh" content="10">';
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'DataHub-synkronointi', 'circleone-datahub' ); ?></h1>
			<?php if ( isset( $messages[ $msg ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $messages[ $msg ][0] ); ?> is-dismissible"><p><?php echo esc_html( $messages[ $msg ][1] ); ?></p></div>
			<?php endif; ?>
			<table class="widefat striped" style="max-width:48em">
				<tbody>
					<tr><th><?php esc_html_e( 'Tila', 'circleone-datahub' ); ?></th><td><?php echo esc_html( $statuses[ $state['status'] ?? '' ] ?? __( 'ei ajettu', 'circleone-datahub' ) ); ?><?php echo $mode ? ' (' . esc_html( $mode->label() ) . ')' : ''; ?></td></tr>
					<?php if ( $running && $step ) : ?>
						<tr><th><?php esc_html_e( 'Vaihe', 'circleone-datahub' ); ?></th><td><?php echo esc_html( $step->label() ); ?></td></tr>
					<?php endif; ?>
					<tr><th><?php esc_html_e( 'Aloitettu', 'circleone-datahub' ); ?></th><td><?php echo esc_html( $time( $state['started_at'] ?? 0 ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Kohteita', 'circleone-datahub' ); ?></th><td><?php /* translators: 1: kohteet processed, 2: on älä tuo -lista, 3: poistunut */ echo esc_html( sprintf( __( '%1$d käsitelty, %2$d älä tuo -listalla, %3$d poistunut', 'circleone-datahub' ), (int) ( $c['products'] ?? 0 ), (int) ( $c['skipped'] ?? 0 ), (int) ( $c['departed'] ?? 0 ) ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Kuvia', 'circleone-datahub' ); ?></th><td><?php /* translators: 1: images downloaded, 2: failed */ echo esc_html( sprintf( __( '%1$d ladattu, %2$d epäonnistui', 'circleone-datahub' ), (int) ( $c['images'] ?? 0 ), (int) ( $c['image_errors'] ?? 0 ) ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Konekäännös', 'circleone-datahub' ); ?></th><td><?php /* translators: 1: language versions, 2: characters */ echo esc_html( sprintf( __( '%1$d kieliversiota, %2$d merkkiä', 'circleone-datahub' ), (int) ( $c['translated'] ?? 0 ), (int) ( $state['mt_chars'] ?? 0 ) ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Virheitä', 'circleone-datahub' ); ?></th><td><?php echo esc_html( (string) (int) ( $state['errors'] ?? 0 ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Viimeisin onnistunut', 'circleone-datahub' ); ?></th><td><?php echo esc_html( $time( $last['finished_at'] ?? 0 ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Seuraava muutossynkronointi', 'circleone-datahub' ); ?></th><td><?php echo esc_html( $time( wp_next_scheduled( Vfd_Sync::CRON_INCREMENTAL ) ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Seuraava täysi synkronointi', 'circleone-datahub' ); ?></th><td><?php echo esc_html( $time( wp_next_scheduled( Vfd_Sync::CRON_FULL ) ) ); ?></td></tr>
				</tbody>
			</table>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=vfd_sync_now' ), 'vfd_sync_now' ) ); ?>"><?php esc_html_e( 'Synkkaa nyt', 'circleone-datahub' ); ?></a>
				<?php if ( $running ) : ?>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=vfd_cancel_sync' ), 'vfd_cancel_sync' ) ); ?>"><?php esc_html_e( 'Peru synkronointi', 'circleone-datahub' ); ?></a>
				<?php endif; ?>
			</p>
			<h2><?php esc_html_e( 'Loki', 'circleone-datahub' ); ?></h2>
			<pre style="max-height:24em;overflow:auto;background:#fff;padding:1em;border:1px solid #ccd0d4"><?php echo esc_html( implode( "\n", array_slice( (array) ( $state['log'] ?? array() ), -50 ) ) ); ?></pre>
			<p class="description"><?php /* translators: %s: log file or destination */ echo esc_html( sprintf( __( 'Koko loki: %s', 'circleone-datahub' ), Vfd_Logger::destination_label() ) ); ?></p>
		</div>
		<?php
	}
}
