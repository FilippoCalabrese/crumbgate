<?php
/**
 * Prior blocking: rewrites the page HTML before it is sent so that no non-essential script, iframe,
 * pixel or preconnect runs before consent.
 *
 * The rewrite never depends on the visitor's consent: the same HTML is served to everyone (so page
 * caches stay valid) and the browser unlocks what the visitor allowed.
 *
 * @package Crumbgate
 */

defined( 'ABSPATH' ) || exit;

/**
 * HTML rewriter.
 */
class Crumbgate_Blocker {

	/**
	 * Services used for matching, prepared once.
	 *
	 * @var array|null
	 */
	private static $services = null;

	/**
	 * Settings for this request.
	 *
	 * @var array|null
	 */
	private static $settings = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'start' ), 1 );
	}

	/**
	 * Whether the current request must be rewritten.
	 *
	 * @return bool
	 */
	public static function should_run() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_robots() || is_trackback() || is_embed() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return false;
		}
		// Page builders render their editor on the front end: never break them.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only checks.
		foreach ( array( 'elementor-preview', 'fl_builder', 'et_fb', 'brizy-edit-iframe', 'vcv-action', 'ct_builder', 'bricks', 'tve' ) as $q ) {
			if ( isset( $_GET[ $q ] ) ) {
				return false;
			}
		}
		// phpcs:enable
		/**
		 * Filter whether Crumbgate rewrites the HTML of the current request.
		 *
		 * @param bool $run Default true.
		 */
		return (bool) apply_filters( 'crumbgate_block_request', true );
	}

	/**
	 * Start the output buffer.
	 */
	public static function start() {
		if ( self::should_run() ) {
			ob_start( array( __CLASS__, 'rewrite' ) );
		}
	}

	/**
	 * Matching table: id => service, with lowercase patterns.
	 *
	 * @return array
	 */
	private static function services() {
		if ( null === self::$services ) {
			self::$settings = Crumbgate_Settings::get();
			self::$services = array();
			foreach ( Crumbgate_Services::blocking( self::$settings ) as $id => $s ) {
				if ( 'necessary' === $s['category'] || ! empty( $s['exempt'] ) ) {
					continue;
				}
				if ( ! empty( $s['google'] ) && self::$settings['gcm']['enabled'] && 'advanced' === self::$settings['gcm']['mode'] ) {
					continue; // Advanced Consent Mode: Google tags load and respect the "denied" defaults.
				}
				foreach ( array( 'src', 'inline', 'embed' ) as $k ) {
					$s[ $k ] = array_map( 'strtolower', (array) $s[ $k ] );
				}
				self::$services[ $id ] = $s;
			}
		}
		return self::$services;
	}

	/**
	 * Reset the matching cache (tests, settings change in the same request).
	 */
	public static function reset() {
		self::$services = null;
		self::$settings = null;
	}

	/**
	 * Find the service a string belongs to.
	 *
	 * @param string $haystack String (URL or script body).
	 * @param array  $keys     Pattern groups to test.
	 * @return string|null Service id.
	 */
	public static function match( $haystack, $keys ) {
		if ( '' === $haystack ) {
			return null;
		}
		$h = strtolower( $haystack );
		foreach ( self::services() as $id => $s ) {
			foreach ( $keys as $k ) {
				foreach ( $s[ $k ] as $p ) {
					if ( '' !== $p && false !== strpos( $h, $p ) ) {
						return $id;
					}
				}
			}
		}
		return null;
	}

	/**
	 * Output buffer callback.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function rewrite( $html ) {
		if ( ! is_string( $html ) || '' === $html || false === stripos( $html, '<html' ) ) {
			return $html;
		}
		foreach ( headers_list() as $h ) {
			if ( 0 === stripos( $h, 'content-type:' ) && false === stripos( $h, 'html' ) ) {
				return $html;
			}
		}
		if ( false !== strpos( $html, '[crumbgate_' ) ) {
			$html = Crumbgate_Shortcodes::render_leftovers( $html );
		}
		return self::rewrite_html( $html );
	}

	/**
	 * Rewrite scripts, iframes, pixels and resource hints. Public for tests.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function rewrite_html( $html ) {
		if ( ! self::services() ) {
			return $html;
		}
		$out = preg_replace_callback( '#<script\b([^>]*)>(.*?)</script>#is', array( __CLASS__, 'script_cb' ), $html );
		$out = null === $out ? $html : $out;
		if ( ! empty( self::$settings['block_embeds'] ) ) {
			$tmp = preg_replace_callback( '#<iframe\b([^>]*)>(.*?)</iframe>#is', array( __CLASS__, 'iframe_cb' ), $out );
			$out = null === $tmp ? $out : $tmp;
		}
		$tmp = preg_replace_callback( '#<img\b([^>]*?)/?>#i', array( __CLASS__, 'img_cb' ), $out );
		$out = null === $tmp ? $out : $tmp;
		$tmp = preg_replace_callback( '#<link\b([^>]*?)/?>#i', array( __CLASS__, 'link_cb' ), $out );
		return null === $tmp ? $out : $tmp;
	}

	/**
	 * Parse an attribute string.
	 *
	 * @param string $attrs Attributes.
	 * @return array<string, string|true>
	 */
	public static function parse_attrs( $attrs ) {
		$out = array();
		if ( preg_match_all( '/([^\s=\/>"\']+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?/', $attrs, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $a ) {
				$name = strtolower( $a[1] );
				if ( isset( $a[4] ) && '' !== $a[4] ) {
					$val = $a[4];
				} elseif ( isset( $a[3] ) && '' !== $a[3] ) {
					$val = $a[3];
				} elseif ( isset( $a[2] ) ) {
					$val = $a[2];
				} else {
					$val = true;
				}
				$out[ $name ] = $val;
			}
		}
		return $out;
	}

	/**
	 * Build an attribute string. Values are already HTML-encoded (they come from the page).
	 *
	 * @param array $attrs Attributes.
	 * @return string
	 */
	private static function build_attrs( $attrs ) {
		$s = '';
		foreach ( $attrs as $k => $v ) {
			$s .= true === $v ? ' ' . $k : ' ' . $k . '="' . str_replace( '"', '&quot;', (string) $v ) . '"';
		}
		return $s;
	}

	/**
	 * Category of a service id.
	 *
	 * @param string $id Service id.
	 * @return string
	 */
	private static function category_of( $id ) {
		$s = self::services();
		return isset( $s[ $id ] ) ? $s[ $id ]['category'] : 'marketing';
	}

	/**
	 * Whether an element opted out of blocking.
	 *
	 * @param array $a Attributes.
	 * @return bool
	 */
	private static function skipped( $a ) {
		return isset( $a['data-crumbgate-skip'] ) || isset( $a['data-no-consent'] ) || isset( $a['data-crumbgate-category'] ) || isset( $a['data-consent-category'] )
			|| ( isset( $a['id'] ) && is_string( $a['id'] ) && 0 === strpos( $a['id'], 'crumbgate' ) );
	}

	/**
	 * Script callback.
	 *
	 * @param array $m Match.
	 * @return string
	 */
	public static function script_cb( $m ) {
		$a = self::parse_attrs( $m[1] );
		if ( self::skipped( $a ) ) {
			return $m[0];
		}
		$type = isset( $a['type'] ) && is_string( $a['type'] ) ? strtolower( trim( $a['type'] ) ) : '';
		if ( '' !== $type && ! in_array( $type, array( 'text/javascript', 'application/javascript', 'module', 'text/ecmascript', 'application/ecmascript' ), true ) ) {
			return $m[0]; // JSON-LD, templates, already blocked scripts.
		}
		$src = isset( $a['src'] ) && is_string( $a['src'] ) ? $a['src'] : '';
		$id  = '' !== $src ? self::match( $src, array( 'src' ) ) : self::match( $m[2], array( 'inline', 'src' ) );
		if ( null === $id ) {
			return $m[0];
		}
		/**
		 * Filter the decision to block one script.
		 *
		 * @param bool   $block   True.
		 * @param string $service Service id.
		 * @param string $tag     Original tag.
		 */
		if ( ! apply_filters( 'crumbgate_block_script', true, $id, $m[0] ) ) {
			return $m[0];
		}
		if ( '' !== $type ) {
			$a['data-crumbgate-type'] = $type;
		}
		unset( $a['type'] );
		if ( '' !== $src ) {
			$a['data-crumbgate-src'] = $src;
			unset( $a['src'] );
		}
		$a = array(
			'type'                    => 'text/plain',
			'data-crumbgate-category' => self::category_of( $id ),
			'data-crumbgate-service'  => $id,
		) + $a;
		return '<script' . self::build_attrs( $a ) . '>' . $m[2] . '</script>';
	}

	/**
	 * Iframe callback: placeholder with the original embed kept inert in a <template>.
	 *
	 * @param array $m Match.
	 * @return string
	 */
	public static function iframe_cb( $m ) {
		$a = self::parse_attrs( $m[1] );
		if ( self::skipped( $a ) ) {
			return $m[0];
		}
		$src = isset( $a['src'] ) && is_string( $a['src'] ) ? $a['src'] : '';
		$id  = self::match( $src, array( 'embed', 'src' ) );
		if ( null === $id || ! apply_filters( 'crumbgate_block_iframe', true, $id, $m[0] ) ) {
			return $m[0];
		}
		return self::placeholder( $id, $m[0], $a );
	}

	/**
	 * Placeholder markup for a blocked embed.
	 *
	 * @param string $id    Service id.
	 * @param string $html  Original HTML.
	 * @param array  $attrs Iframe attributes (for the aspect ratio).
	 * @return string
	 */
	public static function placeholder( $id, $html, $attrs = array() ) {
		$svcs  = self::services();
		$svc   = isset( $svcs[ $id ] ) ? $svcs[ $id ] : Crumbgate_Services::normalize( array( 'name' => $id ) );
		$texts = Crumbgate_Settings::texts( Crumbgate_Settings::current_lang( self::$settings ), self::$settings );
		$w     = isset( $attrs['width'] ) ? absint( $attrs['width'] ) : 0;
		$h     = isset( $attrs['height'] ) ? absint( $attrs['height'] ) : 0;
		$ratio = ( $w > 50 && $h > 50 ) ? $w . ' / ' . $h : '16 / 9';
		$name  = $svc['name'];
		$text  = wp_kses( sprintf( $texts['placeholder_text'], esc_html( $name ) ), Crumbgate_Settings::allowed_html() );
		if ( $svc['privacy'] ) {
			$text .= ' <a href="' . esc_url( $svc['privacy'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( ucfirst( $texts['privacy_policy'] ) ) . '</a>';
		}
		$o  = '<div class="crumbgate-embed" data-crumbgate-category="' . esc_attr( $svc['category'] ) . '" data-crumbgate-service="' . esc_attr( $id ) . '" style="aspect-ratio:' . esc_attr( $ratio ) . '">';
		$o .= '<template class="crumbgate-embed__tpl">' . $html . '</template>';
		$o .= '<div class="crumbgate-embed__ph" role="group" aria-label="' . esc_attr( sprintf( $texts['placeholder_title'], $name ) ) . '">';
		$o .= '<p class="crumbgate-embed__title">' . esc_html( sprintf( $texts['placeholder_title'], $name ) ) . '</p>';
		$o .= '<p class="crumbgate-embed__text">' . $text . '</p>';
		$o .= '<button type="button" class="crumbgate-embed__btn" data-crumbgate-load="' . esc_attr( $id ) . '">' . esc_html( $texts['placeholder_button'] ) . '</button>';
		$o .= '</div></div>';
		return $o;
	}

	/**
	 * Tracking pixel callback.
	 *
	 * @param array $m Match.
	 * @return string
	 */
	public static function img_cb( $m ) {
		$a = self::parse_attrs( $m[1] );
		if ( self::skipped( $a ) || empty( $a['src'] ) || ! is_string( $a['src'] ) ) {
			return $m[0];
		}
		$id = self::match( $a['src'], array( 'src' ) );
		if ( null === $id ) {
			return $m[0];
		}
		$a['data-crumbgate-src'] = $a['src'];
		unset( $a['src'] );
		$a = array(
			'data-crumbgate-category' => self::category_of( $id ),
			'data-crumbgate-service'  => $id,
		) + $a;
		return '<img' . self::build_attrs( $a ) . '>';
	}

	/**
	 * Resource hints and preloads to tracker hosts (they would open a connection before consent).
	 *
	 * @param array $m Match.
	 * @return string
	 */
	public static function link_cb( $m ) {
		$a   = self::parse_attrs( $m[1] );
		$rel = isset( $a['rel'] ) && is_string( $a['rel'] ) ? strtolower( $a['rel'] ) : '';
		if ( self::skipped( $a ) || empty( $a['href'] ) || ! is_string( $a['href'] ) || ! preg_match( '/preconnect|dns-prefetch|preload|prefetch|modulepreload/', $rel ) ) {
			return $m[0];
		}
		$id = self::match( $a['href'], array( 'src', 'embed' ) );
		if ( null === $id ) {
			// Bare host hints (https://connect.facebook.net): compare hosts.
			$host = (string) wp_parse_url( $a['href'], PHP_URL_HOST );
			$id   = '' !== $host ? self::match_host( $host ) : null;
		}
		if ( null === $id ) {
			return $m[0];
		}
		$a['data-crumbgate-href'] = $a['href'];
		unset( $a['href'] );
		$a = array(
			'data-crumbgate-category' => self::category_of( $id ),
			'data-crumbgate-service'  => $id,
		) + $a;
		return '<link' . self::build_attrs( $a ) . '>';
	}

	/**
	 * Service whose patterns start with a host.
	 *
	 * @param string $host Host.
	 * @return string|null
	 */
	private static function match_host( $host ) {
		$host = strtolower( $host );
		foreach ( self::services() as $id => $s ) {
			foreach ( array_merge( $s['src'], $s['embed'] ) as $p ) {
				$ph = strtolower( (string) strtok( $p, '/' ) );
				if ( '' !== $ph && false !== strpos( $ph, '.' ) && ( $host === $ph || substr( $host, -strlen( '.' . $ph ) ) === '.' . $ph ) ) {
					return $id;
				}
			}
		}
		return null;
	}
}
