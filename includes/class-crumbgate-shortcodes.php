<?php
/**
 * Shortcodes and blocks: preferences link, automatic cookie table, visitor's consent ID.
 *
 * @package Crumbgate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shortcodes.
 */
class Crumbgate_Shortcodes {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'crumbgate_preferences', array( __CLASS__, 'preferences' ) );
		add_shortcode( 'crumbgate_cookie_table', array( __CLASS__, 'cookie_table' ) );
		add_shortcode( 'crumbgate_consent_id', array( __CLASS__, 'consent_id' ) );
		add_action( 'init', array( __CLASS__, 'blocks' ) );
	}

	/**
	 * Link (button semantics) that opens the preferences panel.
	 *
	 * @param array $atts Attributes: text, class.
	 * @return string
	 */
	public static function preferences( $atts ) {
		$texts = Crumbgate_Settings::texts( Crumbgate_Settings::current_lang() );
		$atts  = shortcode_atts(
			array(
				'text'  => $texts['footer_link'],
				'class' => '',
			),
			$atts,
			'crumbgate_preferences'
		);
		$class = trim( 'crumbgate-open-preferences ' . implode( ' ', array_map( 'sanitize_html_class', explode( ' ', (string) $atts['class'] ) ) ) );
		return '<a href="#crumbgate-preferences" class="' . esc_attr( $class ) . '" role="button" data-crumbgate-open>' . esc_html( $atts['text'] ) . '</a>';
	}

	/**
	 * Placeholder filled in by the browser with the visitor's consent ID.
	 *
	 * @return string
	 */
	public static function consent_id() {
		return '<code class="crumbgate-consent-id" data-crumbgate-consent-id>–</code>';
	}

	/**
	 * Cookie table generated from the configured services.
	 *
	 * @param array $atts Attributes: category (comma list), heading level.
	 * @return string
	 */
	public static function cookie_table( $atts ) {
		$atts  = shortcode_atts(
			array(
				'category' => '',
				'heading'  => '3',
			),
			$atts,
			'crumbgate_cookie_table'
		);
		$s     = Crumbgate_Settings::get();
		$lang  = Crumbgate_Settings::current_lang( $s );
		$texts = Crumbgate_Settings::texts( $lang, $s );
		$only  = array_filter( array_map( 'sanitize_key', explode( ',', (string) $atts['category'] ) ) );
		$h     = 'h' . min( 6, max( 2, (int) $atts['heading'] ) );
		$out   = '<div class="crumbgate-table">';
		foreach ( Crumbgate_Frontend::categories( $s, $lang, $texts ) as $cat ) {
			if ( ( $only && ! in_array( $cat['id'], $only, true ) ) || ! $cat['services'] ) {
				continue;
			}
			$out .= '<' . $h . ' class="crumbgate-table__cat">' . esc_html( $cat['title'] ) . '</' . $h . '>';
			if ( $cat['desc'] ) {
				$out .= '<p class="crumbgate-table__desc">' . wp_kses( $cat['desc'], Crumbgate_Settings::allowed_html() ) . '</p>';
			}
			$out .= '<div class="crumbgate-table__wrap"><table><thead><tr>';
			foreach ( array( 'table_name', 'table_provider', 'table_purpose', 'table_duration' ) as $k ) {
				$out .= '<th scope="col">' . esc_html( $texts[ $k ] ) . '</th>';
			}
			$out .= '</tr></thead><tbody>';
			foreach ( $cat['services'] as $svc ) {
				$provider = esc_html( $svc['provider'] );
				if ( $svc['privacy'] ) {
					$provider .= ' · <a href="' . esc_url( $svc['privacy'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $texts['privacy_policy'] ) . '</a>';
				}
				if ( ! $svc['cookies'] ) {
					$out .= '<tr><td><strong>' . esc_html( $svc['name'] ) . '</strong></td><td>' . $provider . '</td><td>' . esc_html( $svc['purpose'] ) . '</td><td>–</td></tr>';
					continue;
				}
				foreach ( $svc['cookies'] as $i => $ck ) {
					$out .= '<tr><td><code>' . esc_html( $ck['n'] ) . '</code>' . ( 0 === $i ? '<br><small>' . esc_html( $svc['name'] ) . '</small>' : '' ) . '</td>';
					$out .= '<td>' . $provider . '</td>';
					$out .= '<td>' . esc_html( '' !== $ck['p'] ? $ck['p'] : $svc['purpose'] ) . '</td>';
					$out .= '<td>' . esc_html( $ck['d'] ) . '</td></tr>';
				}
			}
			$out .= '</tbody></table></div>';
		}
		return $out . '</div>';
	}

	/**
	 * Render Crumbgate shortcodes left in the final page HTML. Some themes and builders print page
	 * content without running shortcodes: this keeps the cookie table and the preferences link working
	 * there too. Only our own shortcodes are touched, never inside script, style, textarea, pre or code.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function render_leftovers( $html ) {
		$parts = preg_split( '#(<(script|style|textarea|pre|code)\b.*?</\2>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $html;
		}
		$out  = '';
		$skip = false;
		foreach ( $parts as $i => $part ) {
			if ( $skip ) {
				$skip = false; // Tag name captured by the inner group.
				continue;
			}
			if ( preg_match( '#^<(script|style|textarea|pre|code)\b#i', $part ) ) {
				$out .= $part;
				$skip = true;
				continue;
			}
			$out .= preg_replace_callback(
				'#\[(crumbgate_(?:cookie_table|preferences|consent_id))((?:\s+[a-z_]+=(?:"[^"\]]*"|\'[^\'\]]*\'|[^\s\]]+))*)\s*/?\]#',
				function ( $m ) {
					return do_shortcode( '[' . $m[1] . $m[2] . ']' );
				},
				$part
			);
		}
		return $out;
	}

	/**
	 * Dynamic blocks rendering the shortcodes (no build step: plain editor script).
	 */
	public static function blocks() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'crumbgate-blocks',
			CRUMBGATE_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-block-editor', 'wp-i18n' ),
			CRUMBGATE_VERSION,
			true
		);
		wp_set_script_translations( 'crumbgate-blocks', 'crumbgate', CRUMBGATE_DIR . 'languages' );
		register_block_type(
			CRUMBGATE_DIR . 'blocks/cookie-table',
			array(
				'render_callback' => function () {
					return self::cookie_table( array() );
				},
			)
		);
		register_block_type(
			CRUMBGATE_DIR . 'blocks/preferences-link',
			array(
				'render_callback' => function ( $attrs ) {
					$a = array();
					if ( ! empty( $attrs['text'] ) ) {
						$a['text'] = $attrs['text'];
					}
					return '<p>' . self::preferences( $a ) . '</p>';
				},
			)
		);
	}
}
