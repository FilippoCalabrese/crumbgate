<?php
/**
 * Consent log (proof of consent, art. 7(1) GDPR): table, snapshots of the texts shown, writes, purge.
 *
 * @package Crumbgate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Consent log storage.
 */
class Crumbgate_Log {

	const CRON = 'crumbgate_purge_log';

	/**
	 * Actions accepted in the log.
	 *
	 * @var string[]
	 */
	public static $actions = array( 'accept_all', 'reject_all', 'custom', 'withdraw' );

	/**
	 * Sources accepted in the log.
	 *
	 * @var string[]
	 */
	public static $sources = array( 'banner', 'preferences', 'placeholder', 'api' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'purge' ) );
	}

	/**
	 * Log table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'crumbgate_log';
	}

	/**
	 * Snapshot table name.
	 *
	 * @return string
	 */
	public static function snapshot_table() {
		global $wpdb;
		return $wpdb->prefix . 'crumbgate_snapshots';
	}

	/**
	 * Activation: tables, cron, first-run redirect flag.
	 */
	public static function activate() {
		self::install();
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
		if ( false === get_option( Crumbgate_Settings::OPTION, false ) ) {
			add_option( 'crumbgate_salt', wp_generate_password( 48, true, true ), '', false );
			set_transient( 'crumbgate_activation_redirect', 1, 60 );
		}
	}

	/**
	 * Deactivation: stop the cron. Data stays until uninstall.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/**
	 * Create or update the tables when the schema version changes.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'crumbgate_db_version' ) !== CRUMBGATE_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Create the tables with dbDelta.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$log     = self::table();
		$snap    = self::snapshot_table();
		dbDelta(
			"CREATE TABLE {$log} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			consent_id char(36) NOT NULL,
			created_at datetime NOT NULL,
			action varchar(20) NOT NULL,
			source varchar(20) NOT NULL,
			choices text NOT NULL,
			policy_version varchar(32) NOT NULL DEFAULT '',
			config_hash varchar(16) NOT NULL DEFAULT '',
			texts_hash varchar(32) NOT NULL DEFAULT '',
			language varchar(12) NOT NULL DEFAULT '',
			page_url varchar(500) NOT NULL DEFAULT '',
			ip varchar(64) NOT NULL DEFAULT '',
			user_agent varchar(500) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY consent_id (consent_id),
			KEY created_at (created_at),
			KEY user_id (user_id)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$snap} (
			hash varchar(32) NOT NULL,
			language varchar(12) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			content longtext NOT NULL,
			PRIMARY KEY  (hash)
			) {$charset};"
		);
		update_option( 'crumbgate_db_version', CRUMBGATE_DB_VERSION, false );
		if ( ! get_option( 'crumbgate_salt' ) ) {
			add_option( 'crumbgate_salt', wp_generate_password( 48, true, true ), '', false );
		}
	}

	/**
	 * What a visitor sees in a language: texts, categories, services. Stored once per version so every
	 * log row can point to the exact wording it was given (proof of "informed" consent).
	 *
	 * @param string     $lang     Language.
	 * @param array|null $settings Settings.
	 * @return array{hash: string, content: array}
	 */
	public static function snapshot_for( $lang, $settings = null ) {
		$settings = $settings ? $settings : Crumbgate_Settings::get();
		$services = array();
		foreach ( Crumbgate_Services::active( $settings ) as $id => $s ) {
			$services[ $id ] = array(
				'name'     => $s['name'],
				'provider' => $s['provider'],
				'category' => $s['category'],
				'purpose'  => $s['purpose'],
				'cookies'  => $s['cookies'],
			);
		}
		$content = array(
			'language'       => $lang,
			'policy_version' => $settings['policy_version'],
			'config_hash'    => Crumbgate_Settings::config_hash( $settings ),
			'texts'          => Crumbgate_Settings::texts( $lang, $settings ),
			'categories'     => Crumbgate_Settings::category_ids( $settings ),
			'custom'         => $settings['categories_custom'],
			'services'       => $services,
			'cookie_policy'  => Crumbgate_Settings::policy_url( 'cookie', $settings ),
			'privacy_policy' => Crumbgate_Settings::policy_url( 'privacy', $settings ),
		);
		return array(
			'hash'    => substr( md5( (string) wp_json_encode( $content ) ), 0, 16 ),
			'content' => $content,
		);
	}

	/**
	 * Make sure the snapshot of a language exists; returns its hash.
	 *
	 * @param string     $lang     Language.
	 * @param array|null $settings Settings.
	 * @return string
	 */
	public static function ensure_snapshot( $lang, $settings = null ) {
		global $wpdb;
		$snap  = self::snapshot_for( $lang, $settings );
		$known = get_option( 'crumbgate_snapshots_known', array() );
		$known = is_array( $known ) ? $known : array();
		if ( in_array( $snap['hash'], $known, true ) ) {
			return $snap['hash'];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, write.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (hash, language, created_at, content) VALUES (%s, %s, %s, %s)',
				self::snapshot_table(),
				$snap['hash'],
				$lang,
				gmdate( 'Y-m-d H:i:s' ),
				wp_json_encode( $snap['content'] )
			)
		);
		$known[] = $snap['hash'];
		update_option( 'crumbgate_snapshots_known', array_slice( $known, -200 ), false );
		return $snap['hash'];
	}

	/**
	 * Snapshot every configured language (after a settings save).
	 */
	public static function snapshot_all() {
		$settings = Crumbgate_Settings::get();
		foreach ( (array) $settings['languages'] as $l ) {
			self::ensure_snapshot( $l, $settings );
		}
	}

	/**
	 * Snapshot by hash.
	 *
	 * @param string $hash Hash.
	 * @return array|null
	 */
	public static function get_snapshot( $hash ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE hash = %s', self::snapshot_table(), $hash ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$row['content'] = json_decode( $row['content'], true );
		return $row;
	}

	/**
	 * Whether a snapshot hash exists.
	 *
	 * @param string $hash Hash.
	 * @return bool
	 */
	public static function snapshot_exists( $hash ) {
		$known = get_option( 'crumbgate_snapshots_known', array() );
		if ( is_array( $known ) && in_array( $hash, $known, true ) ) {
			return true;
		}
		return null !== self::get_snapshot( $hash );
	}

	/**
	 * Write one record.
	 *
	 * @param array $rec Validated record.
	 * @return int|false Insert id.
	 */
	public static function insert( $rec ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table, write.
		$ok = $wpdb->insert(
			self::table(),
			array(
				'consent_id'     => $rec['consent_id'],
				'created_at'     => gmdate( 'Y-m-d H:i:s' ),
				'action'         => $rec['action'],
				'source'         => $rec['source'],
				'choices'        => wp_json_encode( $rec['choices'] ),
				'policy_version' => $rec['policy_version'],
				'config_hash'    => $rec['config_hash'],
				'texts_hash'     => $rec['texts_hash'],
				'language'       => $rec['language'],
				'page_url'       => $rec['page_url'],
				'ip'             => $rec['ip'],
				'user_agent'     => $rec['user_agent'],
				'user_id'        => (int) $rec['user_id'],
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' )
		);
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Delete records older than the retention period, then unreferenced snapshots.
	 *
	 * @return int Rows deleted.
	 */
	public static function purge() {
		global $wpdb;
		$settings = Crumbgate_Settings::get();
		$months   = max( 1, (int) $settings['log']['retention'] );
		$cutoff   = gmdate( 'Y-m-d H:i:s', strtotime( '-' . $months . ' months' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, maintenance.
		$n     = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table(), $cutoff ) );
		$known = get_option( 'crumbgate_snapshots_known', array() );
		$keep  = array();
		foreach ( (array) $settings['languages'] as $l ) {
			$keep[] = self::snapshot_for( $l, $settings )['hash'];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, maintenance.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE s FROM %i s LEFT JOIN %i l ON l.texts_hash = s.hash WHERE l.id IS NULL AND s.created_at < %s',
				self::snapshot_table(),
				self::table(),
				$cutoff
			)
		);
		if ( is_array( $known ) ) {
			update_option( 'crumbgate_snapshots_known', array_values( array_unique( array_merge( $keep, array_slice( $known, -50 ) ) ) ), false );
		}
		return $n;
	}

	/**
	 * Query the log.
	 *
	 * @param array $args { search, action, source, from, to, per_page, page }.
	 * @return array{rows: array, total: int}
	 */
	public static function query( $args ) {
		global $wpdb;
		$args   = wp_parse_args(
			$args,
			array(
				'search'   => '',
				'action'   => '',
				'source'   => '',
				'from'     => '',
				'to'       => '',
				'per_page' => 25,
				'page'     => 1,
			)
		);
		$search = (string) $args['search'];
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		$action = in_array( $args['action'], self::$actions, true ) ? $args['action'] : '';
		$source = in_array( $args['source'], self::$sources, true ) ? $args['source'] : '';
		$from   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args['from'] ) ? $args['from'] . ' 00:00:00' : '1000-01-01 00:00:00';
		$to     = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args['to'] ) ? $args['to'] . ' 23:59:59' : '9999-12-31 23:59:59';
		$limit  = max( 1, min( 5000, (int) $args['per_page'] ) );
		$off    = ( max( 1, (int) $args['page'] ) - 1 ) * $limit;
		// One fixed statement: empty filters match everything, so nothing is ever interpolated.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin screen.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE (%s = \'\' OR consent_id LIKE %s OR ip LIKE %s) AND (%s = \'\' OR action = %s) AND (%s = \'\' OR source = %s) AND created_at BETWEEN %s AND %s',
				self::table(),
				$search,
				$like,
				$like,
				$action,
				$action,
				$source,
				$source,
				$from,
				$to
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE (%s = \'\' OR consent_id LIKE %s OR ip LIKE %s) AND (%s = \'\' OR action = %s) AND (%s = \'\' OR source = %s) AND created_at BETWEEN %s AND %s ORDER BY id DESC LIMIT %d OFFSET %d',
				self::table(),
				$search,
				$like,
				$like,
				$action,
				$action,
				$source,
				$source,
				$from,
				$to,
				$limit,
				$off
			),
			ARRAY_A
		);
		// phpcs:enable
		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Records of one consent id.
	 *
	 * @param string $consent_id Consent id.
	 * @return array
	 */
	public static function by_consent_id( $consent_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE consent_id = %s ORDER BY id ASC', self::table(), $consent_id ), ARRAY_A );
		return $rows ? $rows : array();
	}

	/**
	 * Records of one WordPress user.
	 *
	 * @param int $user_id User id.
	 * @return array
	 */
	public static function by_user( $user_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id ASC', self::table(), $user_id ), ARRAY_A );
		return $rows ? $rows : array();
	}

	/**
	 * One record.
	 *
	 * @param int $id Row id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
	}

	/**
	 * Delete every record of a consent id (erasure request).
	 *
	 * @param string $consent_id Consent id.
	 * @return int
	 */
	public static function delete_consent_id( $consent_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE consent_id = %s', self::table(), $consent_id ) );
	}

	/**
	 * Delete every record of a user (erasure request).
	 *
	 * @param int $user_id User id.
	 * @return int
	 */
	public static function delete_user( $user_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d', self::table(), $user_id ) );
	}

	/**
	 * Visitor IP address as received (REMOTE_ADDR, or the configured proxy header).
	 *
	 * @param array|null $settings Settings.
	 * @return string
	 */
	public static function client_ip( $settings = null ) {
		$settings = $settings ? $settings : Crumbgate_Settings::get();
		$header   = $settings['log']['proxy_header'];
		$ip       = '';
		if ( $header && ! empty( $_SERVER[ $header ] ) ) {
			$list = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) );
			$ip   = trim( (string) reset( $list ) );
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		}
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Anonymise an IP: last octet for IPv4, last 80 bits for IPv6.
	 *
	 * @param string $ip IP.
	 * @return string
	 */
	public static function anonymize_ip( $ip ) {
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false.
		if ( false === $bin ) {
			return '';
		}
		if ( 4 === strlen( $bin ) ) {
			$bin[3] = "\0";
		} else {
			for ( $i = 6; $i < 16; $i++ ) {
				$bin[ $i ] = "\0";
			}
		}
		return (string) inet_ntop( $bin );
	}

	/**
	 * IP as stored, according to the setting.
	 *
	 * @param string     $ip       Raw IP.
	 * @param array|null $settings Settings.
	 * @return string
	 */
	public static function stored_ip( $ip, $settings = null ) {
		$settings = $settings ? $settings : Crumbgate_Settings::get();
		if ( '' === $ip ) {
			return '';
		}
		switch ( $settings['log']['ip_mode'] ) {
			case 'none':
				return '';
			case 'hash':
				return 'h:' . substr( hash_hmac( 'sha256', $ip, (string) get_option( 'crumbgate_salt' ) . wp_salt( 'auth' ) ), 0, 40 );
			default:
				return self::anonymize_ip( $ip );
		}
	}

	/**
	 * Reduce a user agent to browser + major version, OS and device type.
	 *
	 * @param string $ua User agent.
	 * @return string
	 */
	public static function reduce_ua( $ua ) {
		$browsers = array(
			'Edge'    => '/Edg(?:e|A|iOS)?\/(\d+)/',
			'Opera'   => '/(?:OPR|Opera)\/(\d+)/',
			'Samsung' => '/SamsungBrowser\/(\d+)/',
			'Firefox' => '/(?:Firefox|FxiOS)\/(\d+)/',
			'Chrome'  => '/(?:Chrome|CriOS)\/(\d+)/',
			'Safari'  => '/Version\/(\d+).*Safari/',
		);
		$b        = 'Other';
		foreach ( $browsers as $name => $re ) {
			if ( preg_match( $re, $ua, $m ) ) {
				$b = $name . ' ' . $m[1];
				break;
			}
		}
		$os = 'Other';
		foreach ( array(
			'iOS'      => '/iPhone|iPad|iPod/',
			'Android'  => '/Android/',
			'Windows'  => '/Windows/',
			'macOS'    => '/Mac OS X|Macintosh/',
			'ChromeOS' => '/CrOS/',
			'Linux'    => '/Linux/',
		) as $name => $re ) {
			if ( preg_match( $re, $ua ) ) {
				$os = $name;
				break;
			}
		}
		if ( preg_match( '/bot|crawl|spider|headless/i', $ua ) ) {
			$type = 'bot';
		} elseif ( preg_match( '/iPad|Tablet/i', $ua ) ) {
			$type = 'tablet';
		} elseif ( preg_match( '/Mobi|iPhone|Android/i', $ua ) ) {
			$type = 'mobile';
		} else {
			$type = 'desktop';
		}
		return $b . ' / ' . $os . ' / ' . $type;
	}

	/**
	 * User agent as stored, according to the setting.
	 *
	 * @param array|null $settings Settings.
	 * @return string
	 */
	public static function stored_ua( $settings = null ) {
		$settings = $settings ? $settings : Crumbgate_Settings::get();
		$ua       = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		switch ( $settings['log']['ua_mode'] ) {
			case 'none':
				return '';
			case 'reduced':
				return self::reduce_ua( $ua );
			default:
				return substr( $ua, 0, 500 );
		}
	}
}
