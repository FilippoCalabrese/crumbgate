<?php
/**
 * Public PHP API for themes and plugins.
 *
 * @package Crumbgate
 */

defined( 'ABSPATH' ) || exit;

/**
 * The visitor's stored consent, or null when there is none or it is no longer valid
 * (other policy version, other configuration, expired).
 *
 * Note: with a page cache, PHP sees the visitor of the first request only. Prefer the browser
 * API (window.Crumbgate) or `type="text/plain" data-consent-category="..."` for anything rendered
 * in cached pages.
 *
 * @return array|null { id, v, h, t, c: string[], s: array<string,int> }
 */
function crumbgate_get_consent() {
	if ( empty( $_COOKIE[ Crumbgate_Frontend::COOKIE ] ) ) {
		return null;
	}
	$raw = json_decode( sanitize_text_field( wp_unslash( $_COOKIE[ Crumbgate_Frontend::COOKIE ] ) ), true );
	if ( ! is_array( $raw ) || empty( $raw['id'] ) || ! isset( $raw['v'], $raw['h'], $raw['t'] ) ) {
		return null;
	}
	$s = Crumbgate_Settings::get();
	if ( (string) $raw['v'] !== $s['policy_version'] || (string) $raw['h'] !== Crumbgate_Settings::config_hash( $s ) ) {
		return null;
	}
	if ( time() - (int) $raw['t'] > (int) $s['renew_months'] * 2629746 ) {
		return null;
	}
	$raw['c'] = isset( $raw['c'] ) && is_array( $raw['c'] ) ? array_map( 'sanitize_key', $raw['c'] ) : array();
	$raw['s'] = isset( $raw['s'] ) && is_array( $raw['s'] ) ? $raw['s'] : array();
	return $raw;
}

/**
 * Whether the visitor allowed a category (or a service, when $service is given).
 *
 * @param string $category Category id: necessary, preferences, statistics, marketing or a custom one.
 * @param string $service  Optional service id.
 * @return bool
 */
function crumbgate_has_consent( $category, $service = '' ) {
	if ( 'necessary' === $category ) {
		return true;
	}
	$c = crumbgate_get_consent();
	if ( ! $c ) {
		return false;
	}
	if ( $service && isset( $c['s'][ $service ] ) ) {
		return (bool) $c['s'][ $service ];
	}
	return in_array( $category, $c['c'], true );
}

/**
 * Wrap a third-party snippet so that it only runs after consent for a category.
 * Usage: echo crumbgate_script( 'statistics', '<script>...</script>' );
 *
 * @param string $category Category.
 * @param string $html     One or more script tags.
 * @param string $service  Optional service id.
 * @return string
 */
function crumbgate_script( $category, $html, $service = '' ) {
	$attrs = ' type="text/plain" data-crumbgate-category="' . esc_attr( sanitize_key( $category ) ) . '"';
	if ( $service ) {
		$attrs .= ' data-crumbgate-service="' . esc_attr( sanitize_key( $service ) ) . '"';
	}
	return preg_replace_callback(
		'#<script\b([^>]*)>#i',
		function ( $m ) use ( $attrs ) {
			$a = preg_replace( '/\stype\s*=\s*("[^"]*"|\'[^\']*\'|\S+)/i', '', $m[1] );
			$a = preg_replace( '/\ssrc\s*=/i', ' data-crumbgate-src=', $a );
			return '<script' . $attrs . $a . '>';
		},
		$html
	);
}
