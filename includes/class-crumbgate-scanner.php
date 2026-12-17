<?php
/**
 * Scanner: fetches public pages of the site server-side and reports known services, unknown
 * third-party hosts and cookies set by the server. It only suggests: nothing is enabled automatically.
 *
 * @package Crumbgate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site scanner.
 */
class Crumbgate_Scanner {

	const OPTION = 'crumbgate_last_scan';

	/**
	 * Public URLs to scan: home plus the latest pages and posts.
	 *
	 * @param int $limit Max URLs.
	 * @return string[]
	 */
	public static function urls( $limit = 12 ) {
		$urls  = array( home_url( '/' ) );
		$types = array_values( array_intersect( array( 'page', 'post', 'product' ), get_post_types( array( 'public' => true ) ) ) );
		$posts = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'orderby'        => 'modified',
				'has_password'   => false,
				'fields'         => 'ids',
			)
		);
		foreach ( $posts as $id ) {
			$urls[] = get_permalink( $id );
		}
		/**
		 * Filter the URLs scanned.
		 *
		 * @param string[] $urls URLs.
		 */
		$urls = apply_filters( 'crumbgate_scan_urls', array_values( array_unique( array_filter( $urls ) ) ) );
		return array_slice( $urls, 0, $limit + 1 );
	}

	/**
	 * Fetch one URL; falls back to the local web server when the public address is not reachable
	 * from the server itself (containers, preview environments behind authentication).
	 *
	 * @param string $url URL.
	 * @return array|WP_Error
	 */
	public static function fetch( $url ) {
		$args = array(
			'timeout'     => 15,
			'redirection' => 3,
			'user-agent'  => 'Crumbgate-Scanner/' . CRUMBGATE_VERSION . '; ' . home_url( '/' ),
			'headers'     => array( 'Accept' => 'text/html' ),
		);
		$res  = wp_remote_get( $url, $args );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			$parts = wp_parse_url( $url );
			if ( ! empty( $parts['host'] ) ) {
				$local                                = 'http://127.0.0.1' . ( isset( $parts['path'] ) ? $parts['path'] : '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
				$args['headers']['Host']              = $parts['host'];
				$args['headers']['X-Forwarded-Proto'] = isset( $parts['scheme'] ) ? $parts['scheme'] : 'https';
				$args['redirection']                  = 0;
				$alt                                  = wp_remote_get( $local, $args );
				if ( ! is_wp_error( $alt ) && 200 === (int) wp_remote_retrieve_response_code( $alt ) ) {
					return $alt;
				}
			}
		}
		return $res;
	}

	/**
	 * Library service matching a URL or inline script (including exempt/necessary ones).
	 *
	 * @param string $s    String.
	 * @param array  $keys Pattern groups.
	 * @return string|null
	 */
	private static function match( $s, $keys ) {
		$h = strtolower( $s );
		foreach ( Crumbgate_Services::library() as $id => $svc ) {
			foreach ( $keys as $k ) {
				foreach ( (array) $svc[ $k ] as $p ) {
					if ( '' !== $p && false !== strpos( $h, strtolower( $p ) ) ) {
						return $id;
					}
				}
			}
		}
		return null;
	}

	/**
	 * Analyse one HTML document.
	 *
	 * @param string $html HTML.
	 * @param string $site Site host.
	 * @return array{services: string[], hosts: string[]}
	 */
	public static function analyse( $html, $site ) {
		$services = array();
		$hosts    = array();
		if ( preg_match_all( '/data-crumbgate-service="([a-z0-9_-]+)"/', $html, $m ) ) {
			$services = array_merge( $services, $m[1] );
		}
		if ( preg_match_all( '#<script\b([^>]*)>(.*?)</script>#is', $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $tag ) {
				$a   = Crumbgate_Blocker::parse_attrs( $tag[1] );
				$src = isset( $a['src'] ) ? $a['src'] : ( isset( $a['data-crumbgate-src'] ) ? $a['data-crumbgate-src'] : '' );
				$id  = is_string( $src ) && '' !== $src ? self::match( $src, array( 'src' ) ) : self::match( $tag[2], array( 'inline' ) );
				if ( $id ) {
					$services[] = $id;
				} elseif ( is_string( $src ) && '' !== $src ) {
					$hosts[] = (string) wp_parse_url( $src, PHP_URL_HOST );
				}
			}
		}
		if ( preg_match_all( '#<(?:iframe|img|link)\b[^>]*?\s(?:data-crumbgate-)?(?:src|href)\s*=\s*["\']([^"\']+)#i', $html, $m ) ) {
			foreach ( $m[1] as $src ) {
				$id = self::match( $src, array( 'embed', 'src' ) );
				if ( $id ) {
					$services[] = $id;
				} else {
					$hosts[] = (string) wp_parse_url( $src, PHP_URL_HOST );
				}
			}
		}
		$hosts = array_filter(
			array_unique( array_map( 'strtolower', $hosts ) ),
			function ( $h ) use ( $site ) {
				return '' !== $h && $h !== $site && substr( $h, -strlen( '.' . $site ) ) !== '.' . $site;
			}
		);
		return array(
			'services' => array_values( array_unique( $services ) ),
			'hosts'    => array_values( $hosts ),
		);
	}

	/**
	 * Run a scan and store the result.
	 *
	 * @return array
	 */
	public static function run() {
		$site   = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$result = array(
			'date'     => gmdate( 'Y-m-d H:i:s' ),
			'pages'    => array(),
			'services' => array(),
			'hosts'    => array(),
			'cookies'  => array(),
		);
		foreach ( self::urls() as $url ) {
			$res = self::fetch( $url );
			if ( is_wp_error( $res ) ) {
				$result['pages'][] = array(
					'url'    => $url,
					'status' => $res->get_error_message(),
				);
				continue;
			}
			$code              = (int) wp_remote_retrieve_response_code( $res );
			$result['pages'][] = array(
				'url'    => $url,
				'status' => $code,
			);
			foreach ( (array) wp_remote_retrieve_cookies( $res ) as $c ) {
				$result['cookies'][ $c->name ] = $url;
			}
			$found = self::analyse( (string) wp_remote_retrieve_body( $res ), $site );
			foreach ( $found['services'] as $id ) {
				$result['services'][ $id ][] = $url;
			}
			foreach ( $found['hosts'] as $h ) {
				$result['hosts'][ $h ][] = $url;
			}
		}
		update_option( self::OPTION, $result, false );
		return $result;
	}
}
