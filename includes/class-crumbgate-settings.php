<?php
/**
 * Settings: defaults, default texts (IT/EN), style presets, sanitising, derived values.
 *
 * Everything lives in one autoloaded option, `crumbgate_settings`.
 *
 * @package Crumbgate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings store.
 */
class Crumbgate_Settings {

	const OPTION = 'crumbgate_settings';

	/**
	 * Request cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Saved settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function get() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = self::merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	/**
	 * Save already-sanitised settings.
	 *
	 * @param array $settings Settings.
	 */
	public static function save( $settings ) {
		update_option( self::OPTION, $settings, true );
		self::$cache = null;
		Crumbgate_Log::snapshot_all();
	}

	/**
	 * Forget the request cache (after an update).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Recursive merge: keys of $over replace those of $base, lists are replaced whole.
	 *
	 * @param array $base Base.
	 * @param array $over Override.
	 * @return array
	 */
	public static function merge( $base, $over ) {
		foreach ( $over as $k => $v ) {
			if ( is_array( $v ) && isset( $base[ $k ] ) && is_array( $base[ $k ] ) && ! wp_is_numeric_array( $base[ $k ] ) && ! wp_is_numeric_array( $v ) ) {
				$base[ $k ] = self::merge( $base[ $k ], $v );
			} else {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		$lang = self::site_lang();
		$langs = array_values( array_unique( array( $lang, 'en' ) ) );
		$texts = array_fill_keys( $langs, array() );
		return array(
			'policy_version'      => '1',
			'display_mode'        => 'auto',
			'layout'              => 'box-left',
			'overlay'             => false,
			'animation'           => 'slide',
			'preset'              => 'aurora',
			'logo_id'             => 0,
			'logo_height'         => 28,
			'colors'              => array(
				'primary'    => '#4f46e5',
				'background' => '#ffffff',
				'text'       => '#1f2430',
			),
			'button_style'        => 'solid',
			'font_mode'           => 'inherit',
			'font_family'         => '',
			'heading_font_family' => '',
			'font_id'             => 0,
			'font_size'           => 15,
			'radius'              => 18,
			'button_radius'       => 12,
			'shadow'              => 'soft',
			'floating_button'     => true,
			'floating_position'   => 'left',
			'footer_link'         => false,
			'footer_selector'     => '',
			'languages'           => $langs,
			'texts'               => $texts,
			'privacy_page'        => (int) get_option( 'wp_page_for_privacy_policy', 0 ),
			'cookie_page'         => 0,
			'privacy_url'         => '',
			'cookie_url'          => '',
			'renew_months'        => 6,
			'categories_custom'   => array(),
			'services'            => array(
				'wordpress' => array(
					'enabled'  => true,
					'category' => 'necessary',
				),
			),
			'custom_services'     => array(),
			'block_known'         => true,
			'block_embeds'        => true,
			'gcm'                 => array(
				'enabled'            => true,
				'mode'               => 'basic',
				'url_passthrough'    => false,
				'ads_data_redaction' => true,
			),
			'wp_consent_api'      => true,
			'log'                 => array(
				'enabled'      => true,
				'retention'    => 12,
				'ip_mode'      => 'anonymize',
				'ua_mode'      => 'full',
				'proxy_header' => '',
			),
			'show_consent_id'     => true,
			'delete_on_uninstall' => false,
			'wizard_done'         => false,
		);
	}

	/**
	 * Two-letter language of the current request (respects Polylang/WPML through determine_locale()).
	 *
	 * @return string
	 */
	public static function site_lang() {
		$loc = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		return strtolower( substr( (string) $loc, 0, 2 ) );
	}

	/**
	 * Language used for the current visitor: the request language if configured, else the first configured one.
	 *
	 * @param array|null $settings Settings.
	 * @return string
	 */
	public static function current_lang( $settings = null ) {
		$settings = $settings ? $settings : self::get();
		$lang     = self::site_lang();
		$langs    = (array) $settings['languages'];
		if ( in_array( $lang, $langs, true ) ) {
			return $lang;
		}
		return $langs ? (string) reset( $langs ) : 'en';
	}

	/**
	 * Keys of the editable texts with their type (line / html).
	 *
	 * @return array<string, string>
	 */
	public static function text_fields() {
		return array(
			'title'               => 'line',
			'message'             => 'html',
			'accept'              => 'line',
			'reject'              => 'line',
			'customize'           => 'line',
			'save'                => 'line',
			'close'               => 'line',
			'prefs_title'         => 'line',
			'prefs_intro'         => 'html',
			'always_on'           => 'line',
			'services'            => 'line',
			'cookies'             => 'line',
			'cookie_policy'       => 'line',
			'privacy_policy'      => 'line',
			'placeholder_title'   => 'line',
			'placeholder_text'    => 'html',
			'placeholder_button'  => 'line',
			'floating'            => 'line',
			'footer_link'         => 'line',
			'consent_id'          => 'line',
			'cat_necessary'       => 'line',
			'cat_necessary_desc'  => 'html',
			'cat_preferences'     => 'line',
			'cat_preferences_desc' => 'html',
			'cat_statistics'      => 'line',
			'cat_statistics_desc' => 'html',
			'cat_marketing'       => 'line',
			'cat_marketing_desc'  => 'html',
			'table_name'          => 'line',
			'table_provider'      => 'line',
			'table_purpose'       => 'line',
			'table_duration'      => 'line',
		);
	}

	/**
	 * Default texts for a language. Italian and English are written by hand (reviewed against the
	 * Italian DPA cookie guidelines); other languages translate the English set through gettext.
	 *
	 * @param string $lang Two-letter language.
	 * @return array<string, string>
	 */
	public static function default_texts( $lang ) {
		static $memo = array();
		if ( isset( $memo[ $lang ] ) ) {
			return $memo[ $lang ];
		}
		if ( 'it' === $lang ) {
			$memo[ $lang ] = array(
				'title'                => 'Rispettiamo la tua privacy',
				'message'              => 'Usiamo cookie tecnici necessari al funzionamento del sito e, solo con il tuo consenso, cookie e strumenti di terze parti per preferenze, statistiche e marketing. Puoi accettarli tutti, rifiutarli o scegliere quali abilitare: chiudendo il banner con la X continui senza cookie non necessari. Puoi cambiare idea in ogni momento dal link «Preferenze cookie». Maggiori informazioni nella {cookie_policy}.',
				'accept'               => 'Accetta tutto',
				'reject'               => 'Rifiuta tutto',
				'customize'            => 'Personalizza',
				'save'                 => 'Salva le mie scelte',
				'close'                => 'Chiudi e continua senza accettare',
				'prefs_title'          => 'Preferenze cookie',
				'prefs_intro'          => 'Scegli quali categorie di cookie e servizi abilitare. I cookie necessari sono sempre attivi perché servono al funzionamento del sito. Le altre categorie sono disattivate finché non le abiliti tu. Dettagli nella {cookie_policy} e nella {privacy_policy}.',
				'always_on'            => 'Sempre attivi',
				'services'             => 'Servizi',
				'cookies'              => 'Cookie',
				'cookie_policy'        => 'cookie policy',
				'privacy_policy'       => 'privacy policy',
				'placeholder_title'    => 'Contenuto di %s',
				'placeholder_text'     => 'Questo contenuto è fornito da %s, che può usare cookie e vedere che hai visitato questa pagina. Lo carichiamo solo se lo vuoi.',
				'placeholder_button'   => 'Carica il contenuto',
				'floating'             => 'Preferenze cookie',
				'footer_link'          => 'Preferenze cookie',
				'consent_id'           => 'ID del tuo consenso',
				'cat_necessary'        => 'Necessari',
				'cat_necessary_desc'   => 'Indispensabili per il funzionamento del sito e per ricordare le tue scelte sui cookie. Non richiedono consenso.',
				'cat_preferences'      => 'Preferenze',
				'cat_preferences_desc' => 'Ricordano le tue impostazioni e abilitano funzioni e contenuti incorporati come mappe e verifiche anti-spam.',
				'cat_statistics'       => 'Statistiche',
				'cat_statistics_desc'  => 'Ci aiutano a capire come viene usato il sito, misurando visite e interazioni.',
				'cat_marketing'        => 'Marketing',
				'cat_marketing_desc'   => 'Usati da noi e da terze parti per misurare le campagne e mostrarti annunci in linea con i tuoi interessi, anche su altri siti.',
				'table_name'           => 'Nome',
				'table_provider'       => 'Fornitore',
				'table_purpose'        => 'Finalità',
				'table_duration'       => 'Durata',
			);
			return $memo[ $lang ];
		}
		$switched = false;
		if ( self::site_lang() !== $lang && function_exists( 'switch_to_locale' ) ) {
			// English defaults must stay English on an Italian site, and vice versa.
			$switched = switch_to_locale( self::locale_for( $lang ) );
		}
		$texts = array(
			'title'                => __( 'We respect your privacy', 'crumbgate' ),
			'message'              => __( 'We use technical cookies that the site needs to work and, only with your consent, cookies and third-party tools for preferences, statistics and marketing. You can accept them all, reject them or choose which ones to enable: closing this banner with the X means you continue without non-essential cookies. You can change your mind at any time from the “Cookie preferences” link. More details in our {cookie_policy}.', 'crumbgate' ),
			'accept'               => __( 'Accept all', 'crumbgate' ),
			'reject'               => __( 'Reject all', 'crumbgate' ),
			'customize'            => __( 'Customise', 'crumbgate' ),
			'save'                 => __( 'Save my choices', 'crumbgate' ),
			'close'                => __( 'Close and continue without accepting', 'crumbgate' ),
			'prefs_title'          => __( 'Cookie preferences', 'crumbgate' ),
			'prefs_intro'          => __( 'Choose which cookie categories and services to enable. Necessary cookies are always on because the site needs them. Every other category stays off until you switch it on. Details in our {cookie_policy} and {privacy_policy}.', 'crumbgate' ),
			'always_on'            => __( 'Always on', 'crumbgate' ),
			'services'             => __( 'Services', 'crumbgate' ),
			'cookies'              => __( 'Cookies', 'crumbgate' ),
			'cookie_policy'        => __( 'cookie policy', 'crumbgate' ),
			'privacy_policy'       => __( 'privacy policy', 'crumbgate' ),
			/* translators: %s: service name, e.g. YouTube. */
			'placeholder_title'    => __( 'Content from %s', 'crumbgate' ),
			/* translators: %s: service name, e.g. YouTube. */
			'placeholder_text'     => __( 'This content is provided by %s, which may use cookies and see that you visited this page. We only load it if you want.', 'crumbgate' ),
			'placeholder_button'   => __( 'Load content', 'crumbgate' ),
			'floating'             => __( 'Cookie preferences', 'crumbgate' ),
			'footer_link'          => __( 'Cookie preferences', 'crumbgate' ),
			'consent_id'           => __( 'Your consent ID', 'crumbgate' ),
			'cat_necessary'        => __( 'Necessary', 'crumbgate' ),
			'cat_necessary_desc'   => __( 'Required for the site to work and to remember your cookie choices. They do not need consent.', 'crumbgate' ),
			'cat_preferences'      => __( 'Preferences', 'crumbgate' ),
			'cat_preferences_desc' => __( 'Remember your settings and enable features and embedded content such as maps and anti-spam checks.', 'crumbgate' ),
			'cat_statistics'       => __( 'Statistics', 'crumbgate' ),
			'cat_statistics_desc'  => __( 'Help us understand how the site is used by measuring visits and interactions.', 'crumbgate' ),
			'cat_marketing'        => __( 'Marketing', 'crumbgate' ),
			'cat_marketing_desc'   => __( 'Used by us and by third parties to measure campaigns and show you ads based on your interests, also on other sites.', 'crumbgate' ),
			'table_name'           => __( 'Name', 'crumbgate' ),
			'table_provider'       => __( 'Provider', 'crumbgate' ),
			'table_purpose'        => __( 'Purpose', 'crumbgate' ),
			'table_duration'       => __( 'Duration', 'crumbgate' ),
		);
		if ( $switched ) {
			restore_previous_locale();
		}
		$memo[ $lang ] = $texts;
		return $texts;
	}

	/**
	 * Best-guess WordPress locale for a two-letter language.
	 *
	 * @param string $lang Language.
	 * @return string
	 */
	private static function locale_for( $lang ) {
		$map = array(
			'en' => 'en_US',
			'de' => 'de_DE',
			'fr' => 'fr_FR',
			'es' => 'es_ES',
			'pt' => 'pt_PT',
			'nl' => 'nl_NL',
			'it' => 'it_IT',
		);
		return isset( $map[ $lang ] ) ? $map[ $lang ] : $lang . '_' . strtoupper( $lang );
	}

	/**
	 * Texts for a language, falling back key by key to the defaults.
	 *
	 * @param string     $lang     Language.
	 * @param array|null $settings Settings.
	 * @return array<string, string>
	 */
	public static function texts( $lang, $settings = null ) {
		$settings = $settings ? $settings : self::get();
		$saved    = isset( $settings['texts'][ $lang ] ) ? (array) $settings['texts'][ $lang ] : array();
		$def      = self::default_texts( $lang );
		$out      = array();
		foreach ( $def as $k => $v ) {
			$out[ $k ] = ( isset( $saved[ $k ] ) && '' !== trim( (string) $saved[ $k ] ) ) ? (string) $saved[ $k ] : $v;
		}
		return $out;
	}

	/**
	 * Style presets.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function presets() {
		return array(
			'aurora'   => array(
				'label'         => __( 'Aurora — light and friendly', 'crumbgate' ),
				'layout'        => 'box-left',
				'colors'        => array(
					'primary'    => '#4f46e5',
					'background' => '#ffffff',
					'text'       => '#1f2430',
				),
				'button_style'  => 'solid',
				'radius'        => 18,
				'button_radius' => 12,
				'shadow'        => 'soft',
				'animation'     => 'slide',
			),
			'midnight' => array(
				'label'         => __( 'Midnight — dark and elegant', 'crumbgate' ),
				'layout'        => 'box-right',
				'colors'        => array(
					'primary'    => '#5eead4',
					'background' => '#0f1720',
					'text'       => '#e6edf3',
				),
				'button_style'  => 'solid',
				'radius'        => 20,
				'button_radius' => 999,
				'shadow'        => 'strong',
				'animation'     => 'slide',
			),
			'paper'    => array(
				'label'         => __( 'Paper — warm editorial bar', 'crumbgate' ),
				'layout'        => 'bar-bottom',
				'colors'        => array(
					'primary'    => '#9a3412',
					'background' => '#fbf7f0',
					'text'       => '#292524',
				),
				'button_style'  => 'outline',
				'radius'        => 0,
				'button_radius' => 6,
				'shadow'        => 'soft',
				'animation'     => 'fade',
			),
			'mono'     => array(
				'label'         => __( 'Mono — sharp, high contrast', 'crumbgate' ),
				'layout'        => 'modal',
				'colors'        => array(
					'primary'    => '#111111',
					'background' => '#ffffff',
					'text'       => '#111111',
				),
				'button_style'  => 'solid',
				'radius'        => 0,
				'button_radius' => 0,
				'shadow'        => 'strong',
				'animation'     => 'fade',
			),
		);
	}

	/**
	 * Allowed tags in rich texts.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		return array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'br'     => array(),
		);
	}

	/**
	 * Sanitise a full settings array coming from the admin form, an import or the wizard.
	 * Unknown keys are dropped, every value is coerced to the expected type and range.
	 *
	 * @param array $in Raw input.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$d   = self::defaults();
		$in  = is_array( $in ) ? $in : array();
		$out = $d;

		$out['policy_version'] = isset( $in['policy_version'] ) ? substr( preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $in['policy_version'] ), 0, 32 ) : $d['policy_version'];
		if ( '' === $out['policy_version'] ) {
			$out['policy_version'] = '1';
		}
		$out['display_mode']      = self::pick( $in, 'display_mode', array( 'auto', 'always' ), $d['display_mode'] );
		$out['layout']            = self::pick( $in, 'layout', array( 'bar-bottom', 'bar-top', 'box-left', 'box-right', 'modal' ), $d['layout'] );
		$out['animation']         = self::pick( $in, 'animation', array( 'slide', 'fade', 'none' ), $d['animation'] );
		$out['preset']            = self::pick( $in, 'preset', array_merge( array_keys( self::presets() ), array( 'custom' ) ), $d['preset'] );
		$out['button_style']      = self::pick( $in, 'button_style', array( 'solid', 'outline', 'soft' ), $d['button_style'] );
		$out['font_mode']         = self::pick( $in, 'font_mode', array( 'inherit', 'system', 'theme', 'custom' ), $d['font_mode'] );
		$out['shadow']            = self::pick( $in, 'shadow', array( 'none', 'soft', 'strong' ), $d['shadow'] );
		$out['floating_position'] = self::pick( $in, 'floating_position', array( 'left', 'right' ), $d['floating_position'] );

		$out['overlay']             = ! empty( $in['overlay'] );
		$out['floating_button']     = ! empty( $in['floating_button'] );
		$out['footer_link']         = ! empty( $in['footer_link'] );
		$out['block_known']         = ! empty( $in['block_known'] );
		$out['block_embeds']        = ! empty( $in['block_embeds'] );
		$out['wp_consent_api']      = ! empty( $in['wp_consent_api'] );
		$out['show_consent_id']     = ! empty( $in['show_consent_id'] );
		$out['delete_on_uninstall'] = ! empty( $in['delete_on_uninstall'] );
		$out['wizard_done']         = ! empty( $in['wizard_done'] );

		$out['logo_id']       = isset( $in['logo_id'] ) ? absint( $in['logo_id'] ) : 0;
		$out['font_id']       = isset( $in['font_id'] ) ? absint( $in['font_id'] ) : 0;
		$out['logo_height']   = self::range( $in, 'logo_height', 16, 80, $d['logo_height'] );
		$out['font_size']     = self::range( $in, 'font_size', 12, 20, $d['font_size'] );
		$out['radius']        = self::range( $in, 'radius', 0, 40, $d['radius'] );
		$out['button_radius'] = self::range( $in, 'button_radius', 0, 999, $d['button_radius'] );
		$out['renew_months']  = self::range( $in, 'renew_months', 1, 12, $d['renew_months'] );

		$out['font_family']         = isset( $in['font_family'] ) ? self::font_family( $in['font_family'] ) : '';
		$out['heading_font_family'] = isset( $in['heading_font_family'] ) ? self::font_family( $in['heading_font_family'] ) : '';
		$out['footer_selector']     = isset( $in['footer_selector'] ) ? substr( preg_replace( '/[^A-Za-z0-9_\-\.#\s>:\[\]="\'()*,]/', '', (string) $in['footer_selector'] ), 0, 200 ) : '';

		foreach ( array( 'primary', 'background', 'text' ) as $c ) {
			$v                    = isset( $in['colors'][ $c ] ) ? sanitize_hex_color( (string) $in['colors'][ $c ] ) : '';
			$out['colors'][ $c ] = $v ? strtolower( $v ) : $d['colors'][ $c ];
		}

		$out['privacy_page'] = isset( $in['privacy_page'] ) ? absint( $in['privacy_page'] ) : 0;
		$out['cookie_page']  = isset( $in['cookie_page'] ) ? absint( $in['cookie_page'] ) : 0;
		$out['privacy_url']  = isset( $in['privacy_url'] ) ? esc_url_raw( (string) $in['privacy_url'] ) : '';
		$out['cookie_url']   = isset( $in['cookie_url'] ) ? esc_url_raw( (string) $in['cookie_url'] ) : '';

		// Languages and texts.
		$langs = array();
		if ( isset( $in['languages'] ) ) {
			$raw = is_array( $in['languages'] ) ? $in['languages'] : explode( ',', (string) $in['languages'] );
			foreach ( $raw as $l ) {
				$l = strtolower( preg_replace( '/[^a-z]/i', '', (string) $l ) );
				if ( 2 === strlen( $l ) && ! in_array( $l, $langs, true ) ) {
					$langs[] = $l;
				}
			}
		}
		$out['languages'] = $langs ? array_slice( $langs, 0, 12 ) : $d['languages'];
		$out['texts']     = array();
		$fields           = self::text_fields();
		foreach ( $out['languages'] as $l ) {
			$out['texts'][ $l ] = array();
			$src                = isset( $in['texts'][ $l ] ) && is_array( $in['texts'][ $l ] ) ? $in['texts'][ $l ] : array();
			foreach ( $fields as $k => $type ) {
				if ( ! isset( $src[ $k ] ) ) {
					continue;
				}
				$v = (string) $src[ $k ];
				$v = 'html' === $type ? wp_kses( $v, self::allowed_html() ) : sanitize_text_field( $v );
				$v = substr( trim( $v ), 0, 'html' === $type ? 2000 : 200 );
				if ( '' !== $v ) {
					$out['texts'][ $l ][ $k ] = $v;
				}
			}
		}

		// Custom categories.
		$out['categories_custom'] = array();
		if ( ! empty( $in['categories_custom'] ) && is_array( $in['categories_custom'] ) ) {
			foreach ( array_slice( $in['categories_custom'], 0, 10 ) as $cat ) {
				$id = isset( $cat['id'] ) ? sanitize_key( $cat['id'] ) : '';
				if ( '' === $id && ! empty( $cat['title'] ) ) {
					$first = is_array( $cat['title'] ) ? (string) reset( $cat['title'] ) : (string) $cat['title'];
					$id    = sanitize_key( sanitize_title( $first ) );
				}
				if ( '' === $id || in_array( $id, self::reserved_categories(), true ) ) {
					continue;
				}
				$row = array(
					'id'          => substr( $id, 0, 32 ),
					'title'       => array(),
					'description' => array(),
				);
				foreach ( $out['languages'] as $l ) {
					$row['title'][ $l ]       = isset( $cat['title'][ $l ] ) ? substr( sanitize_text_field( (string) $cat['title'][ $l ] ), 0, 80 ) : '';
					$row['description'][ $l ] = isset( $cat['description'][ $l ] ) ? substr( wp_kses( (string) $cat['description'][ $l ], self::allowed_html() ), 0, 600 ) : '';
				}
				$out['categories_custom'][] = $row;
			}
		}
		$cats = self::category_ids( $out );

		// Library services.
		$lib             = Crumbgate_Services::library();
		$out['services'] = array();
		if ( ! empty( $in['services'] ) && is_array( $in['services'] ) ) {
			foreach ( $in['services'] as $id => $conf ) {
				$id = sanitize_key( $id );
				if ( ! isset( $lib[ $id ] ) || ! is_array( $conf ) ) {
					continue;
				}
				$cat                    = isset( $conf['category'] ) ? sanitize_key( $conf['category'] ) : $lib[ $id ]['category'];
				$out['services'][ $id ] = array(
					'enabled'  => ! empty( $conf['enabled'] ),
					'category' => in_array( $cat, $cats, true ) ? $cat : $lib[ $id ]['category'],
				);
			}
		}

		// Custom services.
		$out['custom_services'] = array();
		if ( ! empty( $in['custom_services'] ) && is_array( $in['custom_services'] ) ) {
			foreach ( array_slice( $in['custom_services'], 0, 50 ) as $svc ) {
				if ( ! is_array( $svc ) || empty( $svc['name'] ) ) {
					continue;
				}
				$name = substr( sanitize_text_field( (string) $svc['name'] ), 0, 80 );
				$id   = ! empty( $svc['id'] ) ? sanitize_key( $svc['id'] ) : sanitize_key( sanitize_title( $name ) );
				$id   = substr( $id, 0, 40 );
				if ( '' === $id || isset( $lib[ $id ] ) ) {
					$id = 'custom-' . substr( md5( $name ), 0, 6 );
				}
				$cat                      = isset( $svc['category'] ) ? sanitize_key( $svc['category'] ) : 'marketing';
				$out['custom_services'][] = array(
					'id'       => $id,
					'name'     => $name,
					'provider' => isset( $svc['provider'] ) ? substr( sanitize_text_field( (string) $svc['provider'] ), 0, 120 ) : '',
					'category' => in_array( $cat, $cats, true ) ? $cat : 'marketing',
					'purpose'  => isset( $svc['purpose'] ) ? substr( sanitize_text_field( (string) $svc['purpose'] ), 0, 400 ) : '',
					'privacy'  => isset( $svc['privacy'] ) ? esc_url_raw( (string) $svc['privacy'] ) : '',
					'src'      => self::lines( isset( $svc['src'] ) ? $svc['src'] : '' ),
					'inline'   => self::lines( isset( $svc['inline'] ) ? $svc['inline'] : '' ),
					'embed'    => self::lines( isset( $svc['embed'] ) ? $svc['embed'] : '' ),
					'cookies'  => self::cookie_lines( isset( $svc['cookies'] ) ? $svc['cookies'] : '' ),
				);
			}
		}

		// Google Consent Mode.
		$g          = isset( $in['gcm'] ) && is_array( $in['gcm'] ) ? $in['gcm'] : array();
		$out['gcm'] = array(
			'enabled'            => ! empty( $g['enabled'] ),
			'mode'               => ( isset( $g['mode'] ) && 'advanced' === $g['mode'] ) ? 'advanced' : 'basic',
			'url_passthrough'    => ! empty( $g['url_passthrough'] ),
			'ads_data_redaction' => ! empty( $g['ads_data_redaction'] ),
		);

		// Consent log.
		$lg         = isset( $in['log'] ) && is_array( $in['log'] ) ? $in['log'] : array();
		$out['log'] = array(
			'enabled'      => ! empty( $lg['enabled'] ),
			'retention'    => self::range( $lg, 'retention', 1, 120, $d['log']['retention'] ),
			'ip_mode'      => self::pick( $lg, 'ip_mode', array( 'anonymize', 'hash', 'none' ), 'anonymize' ),
			'ua_mode'      => self::pick( $lg, 'ua_mode', array( 'full', 'reduced', 'none' ), 'full' ),
			'proxy_header' => self::pick( $lg, 'proxy_header', array( '', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP' ), '' ),
		);

		return $out;
	}

	/**
	 * Category ids reserved by the plugin.
	 *
	 * @return string[]
	 */
	public static function reserved_categories() {
		return Crumbgate_Services::builtin_categories();
	}

	/**
	 * All category ids (built-in + custom) of a settings array.
	 *
	 * @param array|null $settings Settings.
	 * @return string[]
	 */
	public static function category_ids( $settings = null ) {
		$settings = $settings ? $settings : self::get();
		$ids      = Crumbgate_Services::builtin_categories();
		foreach ( (array) $settings['categories_custom'] as $c ) {
			$ids[] = $c['id'];
		}
		return $ids;
	}

	/**
	 * Enumerated value.
	 *
	 * @param array  $in      Input.
	 * @param string $key     Key.
	 * @param array  $allowed Allowed values.
	 * @param string $def     Default.
	 * @return string
	 */
	private static function pick( $in, $key, $allowed, $def ) {
		return ( isset( $in[ $key ] ) && in_array( (string) $in[ $key ], $allowed, true ) ) ? (string) $in[ $key ] : $def;
	}

	/**
	 * Integer clamped to a range.
	 *
	 * @param array  $in  Input.
	 * @param string $key Key.
	 * @param int    $min Min.
	 * @param int    $max Max.
	 * @param int    $def Default.
	 * @return int
	 */
	private static function range( $in, $key, $min, $max, $def ) {
		if ( ! isset( $in[ $key ] ) || '' === $in[ $key ] || ! is_numeric( $in[ $key ] ) ) {
			return $def;
		}
		return max( $min, min( $max, (int) $in[ $key ] ) );
	}

	/**
	 * CSS font-family value: letters, digits, spaces, commas, quotes and dashes only.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	private static function font_family( $v ) {
		return substr( trim( preg_replace( '/[^A-Za-z0-9 ,"\'_-]/', '', (string) $v ) ), 0, 120 );
	}

	/**
	 * Pattern list from a textarea or array: one per line, trimmed, max 30.
	 *
	 * @param string|array $v Value.
	 * @return string[]
	 */
	private static function lines( $v ) {
		$rows = is_array( $v ) ? $v : preg_split( '/\r\n|\r|\n/', (string) $v );
		$out  = array();
		foreach ( $rows as $r ) {
			$r = trim( sanitize_text_field( (string) $r ) );
			if ( strlen( $r ) >= 4 && ! in_array( $r, $out, true ) ) {
				$out[] = substr( $r, 0, 200 );
			}
		}
		return array_slice( $out, 0, 30 );
	}

	/**
	 * Cookie list from "name | duration | purpose" lines or an array of triples.
	 *
	 * @param string|array $v Value.
	 * @return array
	 */
	private static function cookie_lines( $v ) {
		$rows = is_array( $v ) ? $v : preg_split( '/\r\n|\r|\n/', (string) $v );
		$out  = array();
		foreach ( $rows as $r ) {
			$parts = is_array( $r ) ? array_values( $r ) : array_map( 'trim', explode( '|', (string) $r ) );
			$name  = isset( $parts[0] ) ? substr( sanitize_text_field( (string) $parts[0] ), 0, 80 ) : '';
			if ( '' === $name ) {
				continue;
			}
			$out[] = array(
				$name,
				isset( $parts[1] ) ? substr( sanitize_text_field( (string) $parts[1] ), 0, 40 ) : '',
				isset( $parts[2] ) ? substr( sanitize_text_field( (string) $parts[2] ), 0, 200 ) : '',
			);
		}
		return array_slice( $out, 0, 30 );
	}

	/**
	 * Hash of the consent-relevant configuration (categories + services with their categories).
	 * When it changes, visitors are asked again.
	 *
	 * @param array|null $settings Settings.
	 * @return string
	 */
	public static function config_hash( $settings = null ) {
		$settings = $settings ? $settings : self::get();
		$svc      = array();
		foreach ( Crumbgate_Services::active( $settings ) as $id => $s ) {
			if ( 'necessary' !== $s['category'] && empty( $s['exempt'] ) ) {
				$svc[ $id ] = $s['category'];
			}
		}
		ksort( $svc );
		$cats = self::category_ids( $settings );
		return substr( md5( wp_json_encode( array( $cats, $svc ) ) ), 0, 10 );
	}

	/**
	 * Policy page URL ('privacy' or 'cookie').
	 *
	 * @param string     $which    Which page.
	 * @param array|null $settings Settings.
	 * @return string
	 */
	public static function policy_url( $which, $settings = null ) {
		$settings = $settings ? $settings : self::get();
		$id       = (int) $settings[ $which . '_page' ];
		if ( $id && 'publish' === get_post_status( $id ) ) {
			return (string) get_permalink( $id );
		}
		return (string) $settings[ $which . '_url' ];
	}

	/**
	 * Relative luminance of a hex colour.
	 *
	 * @param string $hex Colour.
	 * @return float
	 */
	public static function luminance( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$rgb = array();
		foreach ( array( 0, 2, 4 ) as $i ) {
			$c     = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$rgb[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
	}

	/**
	 * WCAG contrast ratio between two colours.
	 *
	 * @param string $a Colour.
	 * @param string $b Colour.
	 * @return float
	 */
	public static function contrast( $a, $b ) {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * Black or white, whichever reads better on a background.
	 *
	 * @param string $bg Background.
	 * @return string
	 */
	public static function on_color( $bg ) {
		return self::contrast( $bg, '#ffffff' ) >= self::contrast( $bg, '#111111' ) ? '#ffffff' : '#111111';
	}

	/**
	 * Contrast problems of a settings array, as human-readable warnings.
	 *
	 * @param array $settings Settings.
	 * @return string[]
	 */
	public static function contrast_warnings( $settings ) {
		$c   = $settings['colors'];
		$out = array();
		if ( self::contrast( $c['text'], $c['background'] ) < 4.5 ) {
			$out[] = __( 'Text and background colours do not have enough contrast (WCAG AA needs 4.5:1).', 'crumbgate' );
		}
		if ( 'solid' === $settings['button_style'] && self::contrast( $c['primary'], self::on_color( $c['primary'] ) ) < 4.5 ) {
			$out[] = __( 'Button labels will be hard to read on the primary colour.', 'crumbgate' );
		}
		if ( 'solid' !== $settings['button_style'] && self::contrast( $c['primary'], $c['background'] ) < 3 ) {
			$out[] = __( 'The primary colour is too close to the background: outline and soft buttons will be hard to see.', 'crumbgate' );
		}
		return $out;
	}
}
