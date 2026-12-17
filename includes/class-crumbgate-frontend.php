<?php
/**
 * Front end: assets, Google Consent Mode defaults, the configuration handed to the browser.
 *
 * @package Crumbgate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front-end output.
 */
class Crumbgate_Frontend {

	const COOKIE = 'crumbgate_consent';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );
		add_action( 'wp_head', array( __CLASS__, 'head' ), -1000 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'wp_get_consent_type', array( __CLASS__, 'consent_type' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ) );
		$plugin = plugin_basename( CRUMBGATE_FILE );
		add_filter( "wp_consent_api_registered_{$plugin}", '__return_true' );
	}

	/**
	 * Bundled translations (translate.wordpress.org ones win when present).
	 */
	public static function load_textdomain() {
		load_plugin_textdomain( 'crumbgate', false, dirname( plugin_basename( CRUMBGATE_FILE ) ) . '/languages' );
	}

	/**
	 * WP Consent API: this site needs opt-in consent.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	public static function consent_type( $type ) {
		$s = Crumbgate_Settings::get();
		return $s['wp_consent_api'] ? 'optin' : $type;
	}

	/**
	 * Whether the banner is needed: "always", or at least one active service needs consent.
	 * In "auto" mode the browser also switches the banner on when the page contains blocked content.
	 *
	 * @param array|null $settings Settings.
	 * @return bool
	 */
	public static function needs_banner( $settings = null ) {
		$settings = $settings ? $settings : Crumbgate_Settings::get();
		if ( 'always' === $settings['display_mode'] ) {
			return true;
		}
		foreach ( Crumbgate_Services::active( $settings ) as $s ) {
			if ( 'necessary' !== $s['category'] && empty( $s['exempt'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * First thing in <head>: Consent Mode v2 defaults and, for returning visitors, their stored choice.
	 * Runs before any Google tag so the first hit already carries the right consent state.
	 */
	public static function head() {
		if ( ! Crumbgate_Blocker::should_run() ) {
			return;
		}
		$s = Crumbgate_Settings::get();
		if ( ! $s['gcm']['enabled'] ) {
			return;
		}
		$conf = array(
			'v'   => $s['policy_version'],
			'h'   => Crumbgate_Settings::config_hash( $s ),
			'r'   => (int) $s['renew_months'],
			'up'  => (bool) $s['gcm']['url_passthrough'],
			'adr' => (bool) $s['gcm']['ads_data_redaction'],
		);
		$js   = '(function(c){window.dataLayer=window.dataLayer||[];function g(){dataLayer.push(arguments);}window.gtag=window.gtag||g;'
			. 'var d="denied";gtag("consent","default",{ad_storage:d,ad_user_data:d,ad_personalization:d,analytics_storage:d,functionality_storage:d,personalization_storage:d,security_storage:"granted",wait_for_update:500});'
			. 'if(c.adr)gtag("set","ads_data_redaction",true);if(c.up)gtag("set","url_passthrough",true);'
			. 'try{var m=document.cookie.match(/(?:^|; )' . self::COOKIE . '=([^;]*)/);if(!m)return;var x=JSON.parse(decodeURIComponent(m[1]));'
			. 'if(x.v!==c.v||x.h!==c.h||(Date.now()/1e3-x.t)>c.r*2629746)return;var k=x.c||[],f=function(n){return k.indexOf(n)>-1?"granted":d;};'
			. 'gtag("consent","update",{analytics_storage:f("statistics"),ad_storage:f("marketing"),ad_user_data:f("marketing"),ad_personalization:f("marketing"),functionality_storage:f("preferences"),personalization_storage:f("preferences")});}catch(e){}'
			. '})(' . wp_json_encode( $conf ) . ');';
		wp_print_inline_script_tag( $js, array( 'id' => 'crumbgate-consent-mode' ) );
	}

	/**
	 * Assets and configuration.
	 */
	public static function enqueue() {
		if ( ! Crumbgate_Blocker::should_run() ) {
			return;
		}
		$s = Crumbgate_Settings::get();
		wp_enqueue_style( 'crumbgate', CRUMBGATE_URL . 'assets/css/crumbgate.css', array(), CRUMBGATE_VERSION );
		$font = self::font_face_css( $s );
		if ( $font ) {
			wp_add_inline_style( 'crumbgate', $font );
		}
		wp_enqueue_script(
			'crumbgate',
			CRUMBGATE_URL . 'assets/js/crumbgate.js',
			array(),
			CRUMBGATE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		$js = 'window.crumbgateConfig=' . wp_json_encode( self::config( $s ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';';
		if ( self::is_frame() ) {
			$js .= 'window.crumbgatePreviewMode=true;';
		}
		wp_add_inline_script( 'crumbgate', $js, 'before' );
	}

	/**
	 * Whether this request is the admin live-preview frame.
	 *
	 * @return bool
	 */
	public static function is_frame() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, admins only.
		return isset( $_GET['crumbgate_frame'] ) && current_user_can( 'manage_options' );
	}

	/**
	 * Preview frame: no admin bar.
	 *
	 * @param bool $show Show.
	 * @return bool
	 */
	public static function admin_bar( $show ) {
		return self::is_frame() ? false : $show;
	}

	/**
	 * The @font-face rule for a self-hosted font uploaded to the media library (must live in the document scope).
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	public static function font_face_css( $s ) {
		if ( 'custom' !== $s['font_mode'] || ! $s['font_id'] ) {
			return '';
		}
		$url = wp_get_attachment_url( $s['font_id'] );
		if ( ! $url ) {
			return '';
		}
		return '@font-face{font-family:"Crumbgate Custom";src:url("' . esc_url_raw( $url ) . '") format("woff2");font-weight:100 900;font-style:normal;font-display:swap;}';
	}

	/**
	 * CSS custom properties for the UI.
	 *
	 * @param array $s Settings.
	 * @return array<string, string>
	 */
	public static function style_vars( $s ) {
		$c      = $s['colors'];
		$shadow = array(
			'none'   => 'none',
			'soft'   => '0 18px 50px -12px rgba(15,23,42,.28), 0 2px 8px rgba(15,23,42,.06)',
			'strong' => '0 28px 80px -16px rgba(0,0,0,.55), 0 4px 14px rgba(0,0,0,.12)',
		);
		$stacks = array(
			'inherit' => 'inherit',
			'system'  => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
			'theme'   => $s['font_family'] ? $s['font_family'] . ', system-ui, sans-serif' : 'inherit',
			'custom'  => '"Crumbgate Custom", system-ui, sans-serif',
		);
		$font   = $stacks[ $s['font_mode'] ];
		$on     = Crumbgate_Settings::on_color( $c['primary'] );
		$focus  = Crumbgate_Settings::contrast( $c['primary'], $c['background'] ) >= 3 ? $c['primary'] : $c['text'];
		$ink    = Crumbgate_Settings::contrast( $c['primary'], $c['background'] ) >= 4.5 ? $c['primary'] : $c['text'];
		return array(
			'--cg-primary'    => $c['primary'],
			'--cg-on-primary' => $on,
			'--cg-bg'         => $c['background'],
			'--cg-text'       => $c['text'],
			'--cg-focus'      => $focus,
			'--cg-ink'        => $ink,
			'--cg-radius'     => (int) $s['radius'] . 'px',
			'--cg-btn-radius' => (int) $s['button_radius'] . 'px',
			'--cg-shadow'     => $shadow[ $s['shadow'] ],
			'--cg-font'       => $font,
			'--cg-head-font'  => $s['heading_font_family'] ? $s['heading_font_family'] . ', ' . $font : $font,
			'--cg-size'       => (int) $s['font_size'] . 'px',
			'--cg-logo-h'     => (int) $s['logo_height'] . 'px',
		);
	}

	/**
	 * Replace {cookie_policy} / {privacy_policy} with links.
	 *
	 * @param string $html  Text.
	 * @param array  $texts Texts.
	 * @param array  $s     Settings.
	 * @return string
	 */
	public static function link_placeholders( $html, $texts, $s ) {
		foreach ( array( 'cookie', 'privacy' ) as $w ) {
			$url   = Crumbgate_Settings::policy_url( $w, $s );
			$label = esc_html( $texts[ $w . '_policy' ] );
			$rep   = $url ? '<a href="' . esc_url( $url ) . '">' . $label . '</a>' : $label;
			$html  = str_replace( '{' . $w . '_policy}', $rep, $html );
		}
		return wp_kses( $html, Crumbgate_Settings::allowed_html() );
	}

	/**
	 * Categories with their services, as shown in the preferences panel.
	 *
	 * @param array  $s     Settings.
	 * @param string $lang  Language.
	 * @param array  $texts Texts.
	 * @return array
	 */
	public static function categories( $s, $lang, $texts ) {
		$active = Crumbgate_Services::active( $s );
		$cats   = array();
		foreach ( Crumbgate_Services::builtin_categories() as $id ) {
			$cats[ $id ] = array(
				'id'       => $id,
				'title'    => $texts[ 'cat_' . $id ],
				'desc'     => wp_kses( $texts[ 'cat_' . $id . '_desc' ], Crumbgate_Settings::allowed_html() ),
				'required' => 'necessary' === $id,
				'services' => array(),
			);
		}
		foreach ( (array) $s['categories_custom'] as $c ) {
			$cats[ $c['id'] ] = array(
				'id'       => $c['id'],
				'title'    => ! empty( $c['title'][ $lang ] ) ? $c['title'][ $lang ] : $c['id'],
				'desc'     => ! empty( $c['description'][ $lang ] ) ? wp_kses( $c['description'][ $lang ], Crumbgate_Settings::allowed_html() ) : '',
				'required' => false,
				'services' => array(),
			);
		}
		$self                            = array(
			'id'       => 'crumbgate',
			'name'     => __( 'Cookie consent', 'crumbgate' ),
			'provider' => __( 'This website', 'crumbgate' ),
			'purpose'  => __( 'Remembers your cookie choices.', 'crumbgate' ),
			'privacy'  => '',
			'cookies'  => array(
				array(
					'n' => self::COOKIE,
					/* translators: %d: number of months. */
					'd' => sprintf( _n( '%d month', '%d months', (int) $s['renew_months'], 'crumbgate' ), (int) $s['renew_months'] ),
					'p' => __( 'Stores a random consent ID, your choices per category and service, the date and the policy version.', 'crumbgate' ),
				),
			),
		);
		$cats['necessary']['services'][] = $self;
		foreach ( $active as $id => $svc ) {
			$cat = isset( $cats[ $svc['category'] ] ) ? $svc['category'] : 'marketing';
			if ( ! empty( $svc['exempt'] ) ) {
				$cat = 'necessary';
			}
			$cats[ $cat ]['services'][] = array(
				'id'       => $id,
				'name'     => $svc['name'],
				'provider' => $svc['provider'],
				'purpose'  => $svc['purpose'],
				'privacy'  => $svc['privacy'],
				'cookies'  => self::cookie_objects( $svc['cookies'] ),
			);
		}
		return array_values( $cats );
	}

	/**
	 * Cookies as { n: name, d: duration, p: purpose } objects (no nested arrays in the page JSON).
	 *
	 * @param array $cookies List of [name, duration, purpose].
	 * @return array
	 */
	private static function cookie_objects( $cookies ) {
		$out = array();
		foreach ( (array) $cookies as $c ) {
			$c     = array_values( (array) $c );
			$out[] = array(
				'n' => isset( $c[0] ) ? (string) $c[0] : '',
				'd' => isset( $c[1] ) ? (string) $c[1] : '',
				'p' => isset( $c[2] ) ? (string) $c[2] : '',
			);
		}
		return $out;
	}

	/**
	 * Logo data.
	 *
	 * @param array $s Settings.
	 * @return array|null
	 */
	public static function logo( $s ) {
		if ( ! $s['logo_id'] ) {
			return null;
		}
		$url = wp_get_attachment_image_url( $s['logo_id'], 'medium' );
		if ( ! $url ) {
			$url = wp_get_attachment_url( $s['logo_id'] );
		}
		if ( ! $url ) {
			return null;
		}
		$alt = (string) get_post_meta( $s['logo_id'], '_wp_attachment_image_alt', true );
		return array(
			'url' => $url,
			'alt' => '' !== $alt ? $alt : get_bloginfo( 'name' ),
		);
	}

	/**
	 * Configuration handed to the browser (no secrets, same for every visitor: cache friendly).
	 *
	 * @param array|null  $s       Settings.
	 * @param string|null $lang    Language.
	 * @param bool        $preview Admin preview (unsaved settings: no snapshot).
	 * @return array
	 */
	public static function config( $s = null, $lang = null, $preview = false ) {
		$s     = $s ? $s : Crumbgate_Settings::get();
		$lang  = $lang ? $lang : Crumbgate_Settings::current_lang( $s );
		$texts = Crumbgate_Settings::texts( $lang, $s );
		$t     = $texts;
		foreach ( Crumbgate_Settings::text_fields() as $k => $type ) {
			$t[ $k ] = 'html' === $type ? self::link_placeholders( $texts[ $k ], $texts, $s ) : $texts[ $k ];
		}
		$cfg = array(
			'v'          => $s['policy_version'],
			'h'          => Crumbgate_Settings::config_hash( $s ),
			'th'         => $preview ? '' : Crumbgate_Log::ensure_snapshot( $lang, $s ),
			'lang'       => $lang,
			'renew'      => (int) $s['renew_months'],
			'cookie'     => self::COOKIE,
			'needed'     => self::needs_banner( $s ),
			'auto'       => 'auto' === $s['display_mode'],
			'layout'     => $s['layout'],
			'overlay'    => (bool) ( $s['overlay'] || 'modal' === $s['layout'] ),
			'anim'       => $s['animation'],
			'btn'        => $s['button_style'],
			'floating'   => (bool) $s['floating_button'],
			'floatPos'   => $s['floating_position'],
			'footerSel'  => $s['footer_link'] ? $s['footer_selector'] : '',
			'showId'     => (bool) $s['show_consent_id'],
			'logo'       => self::logo( $s ),
			'vars'       => self::style_vars( $s ),
			'css'        => CRUMBGATE_URL . 'assets/css/crumbgate-ui.css?ver=' . CRUMBGATE_VERSION,
			'texts'      => $t,
			'categories' => self::categories( $s, $lang, $texts ),
			'gcm'        => (bool) $s['gcm']['enabled'],
			'wpca'       => (bool) $s['wp_consent_api'],
			'log'        => (bool) $s['log']['enabled'],
			'rest'       => array(
				'save'  => esc_url_raw( rest_url( 'crumbgate/v1/consent' ) ),
				'nonce' => esc_url_raw( rest_url( 'crumbgate/v1/nonce' ) ),
				// Only logged-in pages (never cached) carry a REST nonce, so the log can record the user id.
				'wp'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			),
		);
		/**
		 * Filter the configuration printed for the browser.
		 *
		 * @param array $cfg Config.
		 * @param array $s   Settings.
		 */
		return apply_filters( 'crumbgate_frontend_config', $cfg, $s );
	}
}
