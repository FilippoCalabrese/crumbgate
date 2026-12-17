<?php
/**
 * Admin: consent log browser, record detail with the exact text shown, CSV export, per-ID export/erase.
 *
 * @package Crumbgate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Consent log screen.
 */
class Crumbgate_Admin_Log {

	const SLUG = 'crumbgate-log';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_crumbgate_log_csv', array( __CLASS__, 'csv' ) );
		add_action( 'admin_post_crumbgate_log_id', array( __CLASS__, 'by_id_action' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_submenu_page( Crumbgate_Admin::SLUG, __( 'Consent log', 'crumbgate' ), __( 'Consent log', 'crumbgate' ), Crumbgate_Admin::CAP, self::SLUG, array( __CLASS__, 'page' ) );
	}

	/**
	 * Current filters from the query string.
	 *
	 * @return array
	 */
	private static function filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$f = array(
			'search' => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'action' => isset( $_GET['act'] ) ? sanitize_key( wp_unslash( $_GET['act'] ) ) : '',
			'source' => isset( $_GET['src'] ) ? sanitize_key( wp_unslash( $_GET['src'] ) ) : '',
			'from'   => isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '',
			'to'     => isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '',
			'page'   => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		);
		// phpcs:enable
		return $f;
	}

	/**
	 * Human labels.
	 *
	 * @return array
	 */
	private static function labels() {
		return array(
			'accept_all'  => __( 'Accepted all', 'crumbgate' ),
			'reject_all'  => __( 'Rejected all', 'crumbgate' ),
			'custom'      => __( 'Custom choice', 'crumbgate' ),
			'withdraw'    => __( 'Withdrawn', 'crumbgate' ),
			'banner'      => __( 'Banner', 'crumbgate' ),
			'preferences' => __( 'Preferences panel', 'crumbgate' ),
			'placeholder' => __( 'Embed placeholder', 'crumbgate' ),
			'api'         => __( 'JavaScript API', 'crumbgate' ),
		);
	}

	/**
	 * Page.
	 */
	public static function page() {
		if ( ! current_user_can( Crumbgate_Admin::CAP ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		$id = isset( $_GET['record'] ) ? absint( $_GET['record'] ) : 0;
		echo '<div class="wrap cga cga-log">';
		echo '<header class="cga-top"><div class="cga-brand"><span class="cga-mark" aria-hidden="true"></span><div><h1>' . esc_html__( 'Consent log', 'crumbgate' ) . '</h1><p>' . esc_html__( 'Every choice, with the proof needed under art. 7(1) GDPR.', 'crumbgate' ) . '</p></div></div></header><hr class="wp-header-end">';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag.
		if ( isset( $_GET['deleted'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( /* translators: %d: number of records. */ _n( '%d record deleted.', '%d records deleted.', absint( $_GET['deleted'] ), 'crumbgate' ), absint( $_GET['deleted'] ) ) ) . '</p></div>';
		}
		if ( $id ) {
			self::detail( $id );
		} else {
			self::listing();
		}
		echo '</div>';
	}

	/**
	 * Stats of the last 30 days.
	 */
	private static function stats() {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin only.
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT action, COUNT(*) n FROM %i WHERE created_at >= %s GROUP BY action', Crumbgate_Log::table(), $since ), ARRAY_A );
		$by    = array();
		$total = 0;
		foreach ( (array) $rows as $r ) {
			$by[ $r['action'] ] = (int) $r['n'];
			$total             += (int) $r['n'];
		}
		$l = self::labels();
		echo '<div class="cga-stats"><div class="cga-stat"><span>' . esc_html__( 'Choices, last 30 days', 'crumbgate' ) . '</span><strong>' . esc_html( number_format_i18n( $total ) ) . '</strong></div>';
		foreach ( array( 'accept_all', 'reject_all', 'custom', 'withdraw' ) as $a ) {
			$n   = isset( $by[ $a ] ) ? $by[ $a ] : 0;
			$pct = $total ? round( 100 * $n / $total ) : 0;
			echo '<div class="cga-stat cga-stat--' . esc_attr( $a ) . '"><span>' . esc_html( $l[ $a ] ) . '</span><strong>' . esc_html( $pct ) . '%</strong><em>' . esc_html( number_format_i18n( $n ) ) . '</em><i style="--w:' . (int) $pct . '%"></i></div>';
		}
		echo '</div>';
	}

	/**
	 * List view.
	 */
	private static function listing() {
		$f   = self::filters();
		$res = Crumbgate_Log::query( $f + array( 'per_page' => 30 ) );
		$l   = self::labels();
		self::stats();
		?>
		<form method="get" class="cga-filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
			<label class="screen-reader-text" for="cga-s"><?php esc_html_e( 'Search consent ID or IP', 'crumbgate' ); ?></label>
			<input type="search" id="cga-s" name="s" value="<?php echo esc_attr( $f['search'] ); ?>" placeholder="<?php esc_attr_e( 'Consent ID or IP…', 'crumbgate' ); ?>">
			<label class="screen-reader-text" for="cga-act"><?php esc_html_e( 'Action', 'crumbgate' ); ?></label>
			<select name="act" id="cga-act"><option value=""><?php esc_html_e( 'All actions', 'crumbgate' ); ?></option>
				<?php foreach ( Crumbgate_Log::$actions as $a ) : ?>
					<option value="<?php echo esc_attr( $a ); ?>" <?php selected( $f['action'], $a ); ?>><?php echo esc_html( $l[ $a ] ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="cga-src"><?php esc_html_e( 'Source', 'crumbgate' ); ?></label>
			<select name="src" id="cga-src"><option value=""><?php esc_html_e( 'All sources', 'crumbgate' ); ?></option>
				<?php foreach ( Crumbgate_Log::$sources as $a ) : ?>
					<option value="<?php echo esc_attr( $a ); ?>" <?php selected( $f['source'], $a ); ?>><?php echo esc_html( $l[ $a ] ); ?></option>
				<?php endforeach; ?>
			</select>
			<label><?php esc_html_e( 'From', 'crumbgate' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $f['from'] ); ?>"></label>
			<label><?php esc_html_e( 'To', 'crumbgate' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $f['to'] ); ?>"></label>
			<button class="button"><?php esc_html_e( 'Filter', 'crumbgate' ); ?></button>
			<a class="button" href="
			<?php
			echo esc_url(
				wp_nonce_url(
					add_query_arg(
						array_filter(
							array(
								'action' => 'crumbgate_log_csv',
								's'      => $f['search'],
								'act'    => $f['action'],
								'src'    => $f['source'],
								'from'   => $f['from'],
								'to'     => $f['to'],
							)
						),
						admin_url( 'admin-post.php' )
					),
					'crumbgate_log_csv'
				)
			);
			?>
									"><?php esc_html_e( 'Export CSV', 'crumbgate' ); ?></a>
		</form>
		<?php
		/* translators: %s: number of records. */
		echo '<p class="cga-count">' . esc_html( sprintf( _n( '%s record', '%s records', $res['total'], 'crumbgate' ), number_format_i18n( $res['total'] ) ) ) . '</p>';
		echo '<div class="cga-tablewrap"><table class="widefat striped cga-table"><thead><tr>';
		foreach ( array( __( 'Date (UTC)', 'crumbgate' ), __( 'Consent ID', 'crumbgate' ), __( 'Choice', 'crumbgate' ), __( 'Categories', 'crumbgate' ), __( 'Source', 'crumbgate' ), __( 'Policy', 'crumbgate' ), __( 'IP', 'crumbgate' ), __( 'Browser', 'crumbgate' ) ) as $h ) {
			echo '<th scope="col">' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( ! $res['rows'] ) {
			echo '<tr><td colspan="8">' . esc_html__( 'No records yet. They appear here as soon as visitors make a choice.', 'crumbgate' ) . '</td></tr>';
		}
		foreach ( $res['rows'] as $r ) {
			$ch   = json_decode( $r['choices'], true );
			$cats = isset( $ch['categories'] ) ? implode( ', ', (array) $ch['categories'] ) : '';
			$url  = add_query_arg(
				array(
					'page'   => self::SLUG,
					'record' => (int) $r['id'],
				),
				admin_url( 'admin.php' )
			);
			echo '<tr><td>' . esc_html( $r['created_at'] ) . '</td>';
			echo '<td><a href="' . esc_url( $url ) . '"><code>' . esc_html( $r['consent_id'] ) . '</code></a></td>';
			echo '<td><span class="cga-badge cga-badge--' . esc_attr( $r['action'] ) . '">' . esc_html( isset( $l[ $r['action'] ] ) ? $l[ $r['action'] ] : $r['action'] ) . '</span></td>';
			echo '<td>' . esc_html( $cats ) . '</td>';
			echo '<td>' . esc_html( isset( $l[ $r['source'] ] ) ? $l[ $r['source'] ] : $r['source'] ) . '</td>';
			echo '<td>v' . esc_html( $r['policy_version'] ) . '</td>';
			echo '<td><code>' . esc_html( $r['ip'] ) . '</code></td>';
			echo '<td>' . esc_html( Crumbgate_Log::reduce_ua( $r['user_agent'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		$pages = (int) ceil( $res['total'] / 30 );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $f['page'],
						'total'   => $pages,
					)
				)
			);
			echo '</div></div>';
		}
		?>
		<div class="cga-box cga-mt">
			<h2><?php esc_html_e( 'Privacy request for a consent ID', 'crumbgate' ); ?></h2>
			<p class="cga-desc"><?php esc_html_e( 'Visitors find their consent ID in the preferences panel. Registered users are also covered by Tools → Export / Erase Personal Data.', 'crumbgate' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cga-inline" id="cga-id-form">
				<?php wp_nonce_field( 'crumbgate_log_id' ); ?>
				<input type="hidden" name="action" value="crumbgate_log_id">
				<label class="screen-reader-text" for="cga-cid"><?php esc_html_e( 'Consent ID', 'crumbgate' ); ?></label>
				<input type="text" id="cga-cid" name="consent_id" class="regular-text code" placeholder="xxxxxxxx-xxxx-4xxx-xxxx-xxxxxxxxxxxx" required pattern="[0-9a-fA-F-]{36}">
				<button class="button" name="do" value="export"><?php esc_html_e( 'Export (JSON)', 'crumbgate' ); ?></button>
				<button class="button button-link-delete" name="do" value="delete" onclick="return confirm('<?php echo esc_js( __( 'Delete every record of this consent ID? This cannot be undone.', 'crumbgate' ) ); ?>')"><?php esc_html_e( 'Delete', 'crumbgate' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * Detail view, including the snapshot of what the visitor was shown.
	 *
	 * @param int $id Record id.
	 */
	private static function detail( $id ) {
		$r = Crumbgate_Log::get( $id );
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">&larr; ' . esc_html__( 'Back to the log', 'crumbgate' ) . '</a></p>';
		if ( ! $r ) {
			echo '<p>' . esc_html__( 'Record not found.', 'crumbgate' ) . '</p>';
			return;
		}
		$l    = self::labels();
		$ch   = json_decode( $r['choices'], true );
		$svcs = array();
		foreach ( isset( $ch['services'] ) ? (array) $ch['services'] : array() as $k => $v ) {
			$svcs[] = $k . ': ' . ( $v ? __( 'allowed', 'crumbgate' ) : __( 'denied', 'crumbgate' ) );
		}
		$rows = array(
			__( 'Consent ID', 'crumbgate' )             => '<code>' . esc_html( $r['consent_id'] ) . '</code>',
			__( 'Date and time (UTC)', 'crumbgate' )    => esc_html( $r['created_at'] ),
			__( 'Choice', 'crumbgate' )                 => esc_html( isset( $l[ $r['action'] ] ) ? $l[ $r['action'] ] : $r['action'] ),
			__( 'Categories allowed', 'crumbgate' )     => esc_html( implode( ', ', isset( $ch['categories'] ) ? (array) $ch['categories'] : array() ) ),
			__( 'Per-service choices', 'crumbgate' )    => esc_html( $svcs ? implode( ', ', $svcs ) : '—' ),
			__( 'Source', 'crumbgate' )                 => esc_html( isset( $l[ $r['source'] ] ) ? $l[ $r['source'] ] : $r['source'] ),
			__( 'Policy version', 'crumbgate' )         => esc_html( $r['policy_version'] ),
			__( 'Configuration hash', 'crumbgate' )     => '<code>' . esc_html( $r['config_hash'] ) . '</code>',
			__( 'Language', 'crumbgate' )               => esc_html( $r['language'] ),
			__( 'Page', 'crumbgate' )                   => esc_html( $r['page_url'] ),
			__( 'IP address (as stored)', 'crumbgate' ) => '<code>' . esc_html( $r['ip'] ) . '</code>',
			__( 'User agent', 'crumbgate' )             => esc_html( $r['user_agent'] ),
			__( 'WordPress user', 'crumbgate' )         => $r['user_id'] ? esc_html( (string) get_the_author_meta( 'user_login', (int) $r['user_id'] ) ) : '—',
		);
		echo '<div class="cga-box"><h2>' . esc_html__( 'Consent record', 'crumbgate' ) . ' #' . (int) $r['id'] . '</h2><table class="cga-kv">';
		foreach ( $rows as $k => $v ) {
			echo '<tr><th scope="row">' . esc_html( $k ) . '</th><td>' . $v . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}
		echo '</table></div>';

		$snap = $r['texts_hash'] ? Crumbgate_Log::get_snapshot( $r['texts_hash'] ) : null;
		echo '<div class="cga-box"><h2>' . esc_html__( 'What the visitor was shown', 'crumbgate' ) . '</h2>';
		if ( ! $snap ) {
			echo '<p class="cga-desc">' . esc_html__( 'No snapshot for this record.', 'crumbgate' ) . '</p></div>';
		} else {
			$c = $snap['content'];
			/* translators: 1: date, 2: hash. */
			echo '<p class="cga-desc">' . esc_html( sprintf( __( 'Snapshot saved on %1$s UTC (fingerprint %2$s).', 'crumbgate' ), $snap['created_at'], $snap['hash'] ) ) . '</p>';
			echo '<div class="cga-snapshot"><p><strong>' . esc_html( $c['texts']['title'] ) . '</strong></p><p>' . esc_html( $c['texts']['message'] ) . '</p>';
			echo '<p>[' . esc_html( $c['texts']['reject'] ) . '] [' . esc_html( $c['texts']['accept'] ) . '] ' . esc_html( $c['texts']['customize'] ) . '</p>';
			echo '<p>' . esc_html__( 'Cookie policy:', 'crumbgate' ) . ' ' . esc_html( $c['cookie_policy'] ) . '</p>';
			echo '<p>' . esc_html__( 'Services listed:', 'crumbgate' ) . ' ';
			$names = array();
			foreach ( (array) $c['services'] as $sv ) {
				$names[] = $sv['name'] . ' (' . $sv['category'] . ')';
			}
			echo esc_html( $names ? implode( ', ', $names ) : '—' ) . '</p></div>';
			echo '<details class="cga-details"><summary>' . esc_html__( 'Full snapshot (JSON)', 'crumbgate' ) . '</summary><pre class="cga-code">' . esc_html( (string) wp_json_encode( $c, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '</pre></details></div>';
		}
		$all = Crumbgate_Log::by_consent_id( $r['consent_id'] );
		if ( count( $all ) > 1 ) {
			echo '<div class="cga-box"><h2>' . esc_html__( 'History of this consent ID', 'crumbgate' ) . '</h2><ul class="cga-list">';
			foreach ( $all as $h ) {
				echo '<li><a href="' . esc_url( add_query_arg( 'record', (int) $h['id'] ) ) . '">' . esc_html( $h['created_at'] ) . '</a> — ' . esc_html( isset( $l[ $h['action'] ] ) ? $l[ $h['action'] ] : $h['action'] ) . '</li>';
			}
			echo '</ul></div>';
		}
	}

	/**
	 * CSV export with the current filters.
	 */
	public static function csv() {
		if ( ! current_user_can( Crumbgate_Admin::CAP ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'crumbgate_log_csv' );
		$f = self::filters();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=crumbgate-consent-log-' . gmdate( 'Ymd-His' ) . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming output.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM for Excel.
		fputcsv( $out, array( 'id', 'consent_id', 'created_at_utc', 'action', 'source', 'categories', 'services', 'policy_version', 'config_hash', 'texts_hash', 'language', 'page_url', 'ip', 'user_agent', 'user_id' ), ',', '"', '\\' );
		$page = 1;
		do {
			$res = Crumbgate_Log::query(
				array_merge(
					$f,
					array(
						'per_page' => 1000,
						'page'     => $page,
					)
				)
			);
			foreach ( $res['rows'] as $r ) {
				$ch = json_decode( $r['choices'], true );
				$sv = array();
				foreach ( isset( $ch['services'] ) ? (array) $ch['services'] : array() as $k => $v ) {
					$sv[] = $k . '=' . ( $v ? '1' : '0' );
				}
				$row = array( $r['id'], $r['consent_id'], $r['created_at'], $r['action'], $r['source'], implode( ' ', isset( $ch['categories'] ) ? (array) $ch['categories'] : array() ), implode( ' ', $sv ), $r['policy_version'], $r['config_hash'], $r['texts_hash'], $r['language'], $r['page_url'], $r['ip'], $r['user_agent'], $r['user_id'] );
				// Neutralise spreadsheet formulas (CSV injection).
				$row = array_map(
					function ( $v ) {
						$v = (string) $v;
						return preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
					},
					$row
				);
				fputcsv( $out, $row, ',', '"', '\\' );
			}
			++$page;
			$n = count( $res['rows'] );
		} while ( 1000 === $n );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming output.
		exit;
	}

	/**
	 * Export or delete every record of a consent ID.
	 */
	public static function by_id_action() {
		if ( ! current_user_can( Crumbgate_Admin::CAP ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'crumbgate_log_id' );
		$cid = isset( $_POST['consent_id'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['consent_id'] ) ) ) : '';
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $cid ) ) {
			wp_die( esc_html__( 'Invalid consent ID.', 'crumbgate' ) );
		}
		if ( 'delete' === $do ) {
			$n = Crumbgate_Log::delete_consent_id( $cid );
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&deleted=' . $n ) );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=crumbgate-' . $cid . '.json' );
		$rows = Crumbgate_Log::by_consent_id( $cid );
		foreach ( $rows as &$r ) {
			$r['choices'] = json_decode( $r['choices'], true );
		}
		echo wp_json_encode(
			array(
				'consent_id' => $cid,
				'records'    => $rows,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		exit;
	}
}
