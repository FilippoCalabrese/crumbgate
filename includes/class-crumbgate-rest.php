<?php
/**
 * REST endpoints: fresh nonce (pages may be cached for days) and consent recording.
 *
 * The consent endpoint is public by nature (anonymous visitors consent), so it is hardened instead:
 * nonce, same-origin check, body size limit, strict schema validation, per-IP rate limit.
 *
 * @package Crumbgate
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST API.
 */
class Crumbgate_Rest {

	const NS        = 'crumbgate/v1';
	const MAX_BODY  = 8192;
	const RATE      = 30;
	const RATE_SPAN = 600;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'size_guard' ), 10, 3 );
	}

	/**
	 * Refuse oversized bodies before WordPress parses and validates them.
	 *
	 * @param mixed           $result  Result.
	 * @param WP_REST_Server  $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function size_guard( $result, $server, $request ) {
		if ( 0 === strpos( (string) $request->get_route(), '/' . self::NS . '/' ) && strlen( (string) $request->get_body() ) > self::MAX_BODY ) {
			return new WP_Error( 'crumbgate_too_large', 'Payload too large.', array( 'status' => 413 ) );
		}
		return $result;
	}

	/**
	 * Routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/nonce',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'nonce' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/consent',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'save' ),
				'permission_callback' => array( __CLASS__, 'can_save' ),
				'args'                => array(
					'consent_id' => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
					),
					'action'     => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => Crumbgate_Log::$actions,
					),
					'source'     => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => Crumbgate_Log::$sources,
					),
					'categories' => array(
						'type'     => 'array',
						'required' => true,
						'maxItems' => 20,
						'items'    => array(
							'type'    => 'string',
							'pattern' => '^[a-z0-9_-]{1,32}$',
						),
					),
					'services'   => array(
						'type'                 => 'object',
						'required'             => false,
						'default'              => array(),
						'additionalProperties' => array( 'type' => 'boolean' ),
						'maxProperties'        => 80,
					),
					'v'          => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 32,
					),
					'h'          => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 16,
					),
					'th'         => array(
						'type'      => 'string',
						'required'  => false,
						'default'   => '',
						'maxLength' => 32,
					),
					'lang'       => array(
						'type'     => 'string',
						'required' => false,
						'default'  => '',
						'pattern'  => '^[a-z]{0,2}$',
					),
					'url'        => array(
						'type'      => 'string',
						'required'  => false,
						'default'   => '',
						'maxLength' => 2000,
					),
				),
			)
		);
	}

	/**
	 * Fresh nonce, never cached.
	 *
	 * @return WP_REST_Response
	 */
	public static function nonce() {
		$res = new WP_REST_Response( array( 'nonce' => wp_create_nonce( 'crumbgate_consent' ) ) );
		$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$res->header( 'X-Robots-Tag', 'noindex' );
		return $res;
	}

	/**
	 * Permission: nonce + same origin + size + rate limit.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return true|WP_Error
	 */
	public static function can_save( $req ) {
		if ( strlen( (string) $req->get_body() ) > self::MAX_BODY ) {
			return new WP_Error( 'crumbgate_too_large', 'Payload too large.', array( 'status' => 413 ) );
		}
		$nonce = (string) $req->get_header( 'x_crumbgate_nonce' );
		if ( ! wp_verify_nonce( $nonce, 'crumbgate_consent' ) ) {
			return new WP_Error( 'crumbgate_bad_nonce', 'Invalid nonce.', array( 'status' => 403 ) );
		}
		$origin = (string) $req->get_header( 'origin' );
		if ( '' !== $origin ) {
			$home = wp_parse_url( home_url() );
			$o    = wp_parse_url( $origin );
			if ( empty( $o['host'] ) || strtolower( $o['host'] ) !== strtolower( (string) $home['host'] ) ) {
				return new WP_Error( 'crumbgate_origin', 'Cross-origin request refused.', array( 'status' => 403 ) );
			}
		}
		if ( ! self::rate_ok() ) {
			return new WP_Error( 'crumbgate_rate', 'Too many requests.', array( 'status' => 429 ) );
		}
		return true;
	}

	/**
	 * Per-IP rate limit (fixed window, transient keyed by a hash of the IP: the raw IP is never stored).
	 *
	 * @return bool
	 */
	public static function rate_ok() {
		$ip  = Crumbgate_Log::client_ip();
		$key = 'crumbgate_rl_' . substr( md5( $ip . wp_salt( 'nonce' ) ), 0, 20 );
		$n   = (int) get_transient( $key );
		/**
		 * Filter the max number of consent records per IP in 10 minutes.
		 *
		 * @param int $max Default 30.
		 */
		$max = (int) apply_filters( 'crumbgate_rate_limit', self::RATE );
		if ( $n >= $max ) {
			return false;
		}
		set_transient( $key, $n + 1, self::RATE_SPAN );
		return true;
	}

	/**
	 * Save one consent.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save( $req ) {
		$s = Crumbgate_Settings::get();
		if ( ! $s['log']['enabled'] ) {
			return new WP_REST_Response( array( 'logged' => false ), 200 );
		}
		$valid_cats = Crumbgate_Settings::category_ids( $s );
		$cats       = array( 'necessary' );
		foreach ( (array) $req['categories'] as $c ) {
			if ( in_array( $c, $valid_cats, true ) && ! in_array( $c, $cats, true ) ) {
				$cats[] = $c;
			}
		}
		$known    = Crumbgate_Services::blocking( $s );
		$services = array();
		foreach ( (array) $req['services'] as $id => $on ) {
			$id = sanitize_key( $id );
			if ( isset( $known[ $id ] ) ) {
				$services[ $id ] = (bool) $on;
			}
		}
		$th  = preg_match( '/^[a-f0-9]{16}$/', (string) $req['th'] ) && Crumbgate_Log::snapshot_exists( $req['th'] ) ? $req['th'] : '';
		$url = esc_url_raw( (string) $req['url'] );
		if ( $url ) {
			$host = wp_parse_url( $url, PHP_URL_HOST );
			$url  = ( $host && strtolower( $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) )
				? strtok( $url, '?#' ) // Query strings may carry personal data: path only.
				: '';
		}
		$rec = array(
			'consent_id'     => strtolower( (string) $req['consent_id'] ),
			'action'         => $req['action'],
			'source'         => $req['source'],
			'choices'        => array(
				'categories' => $cats,
				'services'   => $services,
			),
			'policy_version' => substr( preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $req['v'] ), 0, 32 ),
			'config_hash'    => substr( preg_replace( '/[^a-f0-9]/', '', (string) $req['h'] ), 0, 16 ),
			'texts_hash'     => $th,
			'language'       => (string) $req['lang'],
			'page_url'       => substr( (string) $url, 0, 500 ),
			'ip'             => Crumbgate_Log::stored_ip( Crumbgate_Log::client_ip( $s ), $s ),
			'user_agent'     => Crumbgate_Log::stored_ua( $s ),
			'user_id'        => get_current_user_id(),
		);
		/**
		 * Filter a consent record before it is written. Return false to skip it.
		 *
		 * @param array|false $rec Record.
		 */
		$rec = apply_filters( 'crumbgate_log_record', $rec );
		if ( ! $rec ) {
			return new WP_REST_Response( array( 'logged' => false ), 200 );
		}
		$id = Crumbgate_Log::insert( $rec );
		if ( ! $id ) {
			return new WP_Error( 'crumbgate_db', 'Could not save.', array( 'status' => 500 ) );
		}
		/**
		 * Fires after a consent was recorded.
		 *
		 * @param int   $id  Row id.
		 * @param array $rec Record.
		 */
		do_action( 'crumbgate_consent_logged', $id, $rec );
		$res = new WP_REST_Response(
			array(
				'logged' => true,
				'id'     => $rec['consent_id'],
			),
			201
		);
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}
}
