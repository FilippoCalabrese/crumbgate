<?php
/**
 * Admin: settings screen with live preview, setup wizard, import/export, reset, scanner.
 *
 * @package Crumbgate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings screens.
 */
class Crumbgate_Admin {

	const SLUG = 'crumbgate';
	const CAP  = 'manage_options';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'activation_redirect' ) );
		add_action( 'admin_post_crumbgate_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_crumbgate_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_crumbgate_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_crumbgate_reset', array( __CLASS__, 'handle_reset' ) );
		add_action( 'wp_ajax_crumbgate_preview', array( __CLASS__, 'ajax_preview' ) );
		add_action( 'wp_ajax_crumbgate_scan', array( __CLASS__, 'ajax_scan' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CRUMBGATE_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'upload_mimes', array( __CLASS__, 'mimes' ) );
		add_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'woff2_check' ), 10, 3 );
	}

	/**
	 * Allow admins to upload woff2 fonts (for the self-hosted font option).
	 *
	 * @param array $mimes Mimes.
	 * @return array
	 */
	public static function mimes( $mimes ) {
		if ( current_user_can( self::CAP ) ) {
			$mimes['woff2'] = 'font/woff2';
		}
		return $mimes;
	}

	/**
	 * The fileinfo extension reports woff2 inconsistently across servers: trust the extension for admins.
	 *
	 * @param array  $data     Data.
	 * @param string $file     Path.
	 * @param string $filename Name.
	 * @return array
	 */
	public static function woff2_check( $data, $file, $filename ) {
		if ( current_user_can( self::CAP ) && preg_match( '/\.woff2$/i', (string) $filename ) ) {
			$data['ext']  = 'woff2';
			$data['type'] = 'font/woff2';
		}
		return $data;
	}

	/**
	 * Settings link in the plugin list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'crumbgate' ) . '</a>' );
		return $links;
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 1.5a8.5 8.5 0 1 0 8.5 8.5 2.8 2.8 0 0 1-3.4-3.4 2.8 2.8 0 0 1-3.4-3.4A2.8 2.8 0 0 1 10 1.5zM6.6 8.4a1.1 1.1 0 1 1 0 2.2 1.1 1.1 0 0 1 0-2.2zm3.3 4.2a1.1 1.1 0 1 1 0 2.2 1.1 1.1 0 0 1 0-2.2zm3.6-2.2a.9.9 0 1 1 0 1.8.9.9 0 0 1 0-1.8z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon.
		add_menu_page( __( 'Crumbgate', 'crumbgate' ), __( 'Crumbgate', 'crumbgate' ), self::CAP, self::SLUG, array( __CLASS__, 'page' ), $icon, 81 );
		add_submenu_page( self::SLUG, __( 'Cookie banner settings', 'crumbgate' ), __( 'Settings', 'crumbgate' ), self::CAP, self::SLUG, array( __CLASS__, 'page' ) );
	}

	/**
	 * After the first activation, open the wizard once.
	 */
	public static function activation_redirect() {
		if ( ! get_transient( 'crumbgate_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'crumbgate_activation_redirect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check.
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&view=setup' ) );
		exit;
	}

	/**
	 * Admin assets (only on our screens).
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'crumbgate-admin', CRUMBGATE_URL . 'assets/css/admin.css', array(), CRUMBGATE_VERSION );
		wp_enqueue_script( 'crumbgate-admin', CRUMBGATE_URL . 'assets/js/admin.js', array(), CRUMBGATE_VERSION, true );
		$defaults = array();
		foreach ( array_unique( array_merge( array( 'it', 'en' ), (array) Crumbgate_Settings::get()['languages'] ) ) as $l ) {
			$defaults[ $l ] = Crumbgate_Settings::default_texts( $l );
		}
		wp_localize_script(
			'crumbgate-admin',
			'crumbgateAdmin',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'crumbgate_admin' ),
				'frame'    => add_query_arg( 'crumbgate_frame', '1', home_url( '/' ) ),
				'presets'  => Crumbgate_Settings::presets(),
				'defaults' => $defaults,
				'textKeys' => array_keys( Crumbgate_Settings::text_fields() ),
				'i18n'     => array(
					'chooseLogo'   => __( 'Choose a logo', 'crumbgate' ),
					'chooseFont'   => __( 'Choose a .woff2 font file', 'crumbgate' ),
					'use'          => __( 'Use this file', 'crumbgate' ),
					'contrastOk'   => __( 'Contrast OK', 'crumbgate' ),
					'contrastLow'  => __( 'Low contrast', 'crumbgate' ),
					'scanning'     => __( 'Scanning your public pages…', 'crumbgate' ),
					'scanFailed'   => __( 'The scan failed. Please try again.', 'crumbgate' ),
					'found'        => __( 'Known services found', 'crumbgate' ),
					'unknown'      => __( 'Other third-party hosts (add them as custom services if they set cookies or track visitors)', 'crumbgate' ),
					'cookiesSeen'  => __( 'Cookies set by the server', 'crumbgate' ),
					'nothing'      => __( 'Nothing that needs consent was found. You can keep the banner off (automatic mode) or show it anyway.', 'crumbgate' ),
					'enable'       => __( 'Enable', 'crumbgate' ),
					'enabled'      => __( 'Enabled', 'crumbgate' ),
					'pages'        => __( 'pages', 'crumbgate' ),
					'confirmReset' => __( 'Reset every setting to the defaults? The consent log is kept.', 'crumbgate' ),
					'unsaved'      => __( 'You have unsaved changes.', 'crumbgate' ),
					'langPrompt'   => __( 'Two-letter language code to add (e.g. de, fr, es):', 'crumbgate' ),
					'remove'       => __( 'Remove', 'crumbgate' ),
				),
			)
		);
	}

	/* ---------------------------------------------------------------- handlers */

	/**
	 * Guard for every handler.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'crumbgate' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Raw settings from the posted form.
	 *
	 * @return array
	 */
	private static function posted() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by the caller; sanitised by Crumbgate_Settings::sanitize().
		return isset( $_POST['crumbgate'] ) && is_array( $_POST['crumbgate'] ) ? wp_unslash( $_POST['crumbgate'] ) : array();
	}

	/**
	 * Save settings (full form or one wizard step).
	 */
	public static function handle_save() {
		self::guard( 'crumbgate_save' );
		$raw  = self::posted();
		$form = isset( $raw['_form'] ) ? sanitize_key( $raw['_form'] ) : 'full';
		unset( $raw['_form'] );
		$cur = Crumbgate_Settings::get();
		$new = 'full' === $form ? $raw : Crumbgate_Settings::merge( $cur, $raw );
		if ( 'full' === $form ) {
			$new['wizard_done'] = $cur['wizard_done'];
		}
		$clean = Crumbgate_Settings::sanitize( $new );
		Crumbgate_Settings::save( $clean );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$tab  = isset( $_POST['crumbgate_tab'] ) ? sanitize_key( wp_unslash( $_POST['crumbgate_tab'] ) ) : '';
		$step = isset( $_POST['crumbgate_step'] ) ? absint( $_POST['crumbgate_step'] ) : 0;
		// phpcs:enable
		if ( $step ) {
			$url = $step > 3
				? admin_url( 'admin.php?page=' . self::SLUG . '&done=1' )
				: admin_url( 'admin.php?page=' . self::SLUG . '&view=setup&step=' . $step );
		} else {
			$url = admin_url( 'admin.php?page=' . self::SLUG . '&saved=1' . ( $tab ? '#' . $tab : '' ) );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Download settings as JSON.
	 */
	public static function handle_export() {
		self::guard( 'crumbgate_export' );
		$data = array(
			'plugin'   => 'crumbgate',
			'version'  => CRUMBGATE_VERSION,
			'exported' => gmdate( 'c' ),
			'settings' => Crumbgate_Settings::get(),
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=crumbgate-settings-' . gmdate( 'Ymd' ) . '.json' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Import settings from a JSON file (same sanitiser as the form).
	 */
	public static function handle_import() {
		self::guard( 'crumbgate_import' );
		$ok = false;
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		if ( ! empty( $_FILES['crumbgate_file']['tmp_name'] ) && is_uploaded_file( $_FILES['crumbgate_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- temp path from PHP.
			$size = isset( $_FILES['crumbgate_file']['size'] ) ? (int) $_FILES['crumbgate_file']['size'] : 0;
			if ( $size > 0 && $size < 512000 ) {
				$json = json_decode( (string) file_get_contents( $_FILES['crumbgate_file']['tmp_name'] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.ValidatedSanitizedInput -- local uploaded temp file.
				if ( is_array( $json ) && isset( $json['settings'] ) && is_array( $json['settings'] ) ) {
					Crumbgate_Settings::save( Crumbgate_Settings::sanitize( $json['settings'] ) );
					$ok = true;
				}
			}
		}
		// phpcs:enable
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . ( $ok ? '&imported=1' : '&import_error=1' ) . '#tools' ) );
		exit;
	}

	/**
	 * Reset to defaults (keeps the log).
	 */
	public static function handle_reset() {
		self::guard( 'crumbgate_reset' );
		$d                = Crumbgate_Settings::defaults();
		$d['wizard_done'] = true;
		Crumbgate_Settings::save( $d );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&reset=1' ) );
		exit;
	}

	/**
	 * Live preview: sanitise the unsaved form and return the browser configuration.
	 */
	public static function ajax_preview() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'crumbgate_admin', 'nonce' );
		$raw  = self::posted();
		$form = isset( $raw['_form'] ) ? sanitize_key( $raw['_form'] ) : 'full';
		unset( $raw['_form'] );
		$s    = Crumbgate_Settings::sanitize( 'full' === $form ? $raw : Crumbgate_Settings::merge( Crumbgate_Settings::get(), $raw ) );
		$lang = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_ajax_referer() above.
		if ( ! in_array( $lang, $s['languages'], true ) ) {
			$lang = Crumbgate_Settings::current_lang( $s );
		}
		$cfg = Crumbgate_Frontend::config( $s, $lang, true );
		wp_send_json_success(
			array(
				'config'   => $cfg,
				'warnings' => Crumbgate_Settings::contrast_warnings( $s ),
				'font'     => Crumbgate_Frontend::font_face_css( $s ),
			)
		);
	}

	/**
	 * Run the scanner.
	 */
	public static function ajax_scan() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'crumbgate_admin', 'nonce' );
		$res = Crumbgate_Scanner::run();
		$lib = Crumbgate_Services::library();
		$out = array();
		foreach ( $res['services'] as $id => $pages ) {
			if ( isset( $lib[ $id ] ) ) {
				$out[] = array(
					'id'       => $id,
					'name'     => $lib[ $id ]['name'],
					'category' => $lib[ $id ]['category'],
					'exempt'   => ! empty( $lib[ $id ]['exempt'] ),
					'pages'    => count( array_unique( $pages ) ),
				);
			}
		}
		wp_send_json_success(
			array(
				'services' => $out,
				'hosts'    => array_map(
					function ( $p ) {
						return count( array_unique( $p ) );
					},
					$res['hosts']
				),
				'cookies'  => array_keys( $res['cookies'] ),
				'pages'    => $res['pages'],
			)
		);
	}

	/* ---------------------------------------------------------------- field helpers */

	/**
	 * Field name.
	 *
	 * @param string $path Path like "colors.primary".
	 * @return string
	 */
	private static function n( $path ) {
		return 'crumbgate[' . str_replace( '.', '][', $path ) . ']';
	}

	/**
	 * Toggle (checkbox with a hidden 0 so that "off" is posted too).
	 *
	 * @param string $path  Path.
	 * @param bool   $on    Value.
	 * @param string $label Label.
	 * @param string $help  Help text.
	 */
	private static function toggle( $path, $on, $label, $help = '' ) {
		$id = 'cg-' . str_replace( '.', '-', $path );
		echo '<div class="cga-toggle"><input type="hidden" name="' . esc_attr( self::n( $path ) ) . '" value="0">';
		echo '<input type="checkbox" class="cga-switch" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::n( $path ) ) . '" value="1" ' . checked( $on, true, false ) . '>';
		echo '<label for="' . esc_attr( $id ) . '"><strong>' . esc_html( $label ) . '</strong>';
		if ( $help ) {
			echo '<span class="cga-help">' . wp_kses( $help, Crumbgate_Settings::allowed_html() + array( 'code' => array() ) ) . '</span>';
		}
		echo '</label></div>';
	}

	/**
	 * Radio cards.
	 *
	 * @param string $path    Path.
	 * @param string $value   Current.
	 * @param array  $options value => label.
	 * @param string $extra   Extra class.
	 */
	private static function cards( $path, $value, $options, $extra = '' ) {
		echo '<div class="cga-cards ' . esc_attr( $extra ) . '" role="radiogroup">';
		foreach ( $options as $v => $label ) {
			$id = 'cg-' . str_replace( '.', '-', $path ) . '-' . $v;
			echo '<label class="cga-card" for="' . esc_attr( $id ) . '"><input type="radio" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::n( $path ) ) . '" value="' . esc_attr( $v ) . '" ' . checked( $value, $v, false ) . '>';
			echo '<span class="cga-card__vis cga-vis--' . esc_attr( $v ) . '" aria-hidden="true"><i></i></span><span class="cga-card__label">' . esc_html( $label ) . '</span></label>';
		}
		echo '</div>';
	}

	/**
	 * Select.
	 *
	 * @param string $path    Path.
	 * @param string $value   Current.
	 * @param array  $options value => label.
	 * @param string $id      Id.
	 */
	private static function select( $path, $value, $options, $id = '' ) {
		echo '<select name="' . esc_attr( self::n( $path ) ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>';
		foreach ( $options as $v => $label ) {
			echo '<option value="' . esc_attr( $v ) . '" ' . selected( (string) $value, (string) $v, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Range slider with live value.
	 *
	 * @param string $path  Path.
	 * @param int    $value Value.
	 * @param int    $min   Min.
	 * @param int    $max   Max.
	 * @param string $label Label.
	 * @param string $unit  Unit.
	 */
	private static function range( $path, $value, $min, $max, $label, $unit = 'px' ) {
		$id = 'cg-' . str_replace( '.', '-', $path );
		echo '<div class="cga-range"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<input type="range" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::n( $path ) ) . '" min="' . (int) $min . '" max="' . (int) $max . '" value="' . (int) $value . '">';
		echo '<output for="' . esc_attr( $id ) . '" data-unit="' . esc_attr( $unit ) . '">' . (int) $value . esc_html( $unit ) . '</output></div>';
	}

	/**
	 * Colour input (picker + hex) with contrast badge.
	 *
	 * @param string $key   Colour key.
	 * @param string $value Value.
	 * @param string $label Label.
	 */
	private static function color( $key, $value, $label ) {
		$id = 'cg-color-' . $key;
		echo '<div class="cga-color"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><div class="cga-color__row">';
		echo '<input type="color" value="' . esc_attr( $value ) . '" data-sync="' . esc_attr( $id ) . '" aria-label="' . esc_attr( $label ) . '">';
		echo '<input type="text" class="cga-hex" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::n( 'colors.' . $key ) ) . '" value="' . esc_attr( $value ) . '" pattern="#[0-9a-fA-F]{3,6}" maxlength="7" spellcheck="false">';
		echo '</div></div>';
	}

	/**
	 * Media picker.
	 *
	 * @param string $path  Path.
	 * @param int    $id    Attachment id.
	 * @param string $kind  image|font.
	 */
	private static function media( $path, $id, $kind ) {
		$url  = $id ? wp_get_attachment_url( $id ) : '';
		$name = $id ? basename( (string) get_attached_file( $id ) ) : '';
		echo '<div class="cga-media" data-kind="' . esc_attr( $kind ) . '">';
		echo '<input type="hidden" name="' . esc_attr( self::n( $path ) ) . '" value="' . (int) $id . '">';
		echo '<div class="cga-media__thumb">';
		if ( 'image' === $kind && $url ) {
			echo '<img src="' . esc_url( $url ) . '" alt="">';
		} elseif ( $name ) {
			echo '<span>' . esc_html( $name ) . '</span>';
		}
		echo '</div>';
		echo '<button type="button" class="button cga-media__pick">' . esc_html( 'image' === $kind ? __( 'Choose logo', 'crumbgate' ) : __( 'Upload / choose .woff2', 'crumbgate' ) ) . '</button> ';
		echo '<button type="button" class="button-link cga-media__clear"' . ( $id ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'crumbgate' ) . '</button>';
		echo '</div>';
	}

	/* ---------------------------------------------------------------- screens */

	/**
	 * Page router.
	 */
	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view switch only.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		if ( 'setup' === $view ) {
			self::wizard();
			return;
		}
		self::settings_page();
	}

	/**
	 * Notices for the settings page.
	 *
	 * @param array $s Settings.
	 */
	private static function notices( $s ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display flags only.
		$flags = array(
			'saved'        => array( 'success', __( 'Settings saved. Visitors with an older choice keep it unless you changed services, categories or the policy version.', 'crumbgate' ) ),
			'done'         => array( 'success', __( 'All set! Your banner is live. Fine-tune anything below, the preview updates as you type.', 'crumbgate' ) ),
			'imported'     => array( 'success', __( 'Settings imported.', 'crumbgate' ) ),
			'import_error' => array( 'error', __( 'That file is not a valid Crumbgate export.', 'crumbgate' ) ),
			'reset'        => array( 'success', __( 'Settings reset to the defaults.', 'crumbgate' ) ),
		);
		foreach ( $flags as $k => $n ) {
			if ( isset( $_GET[ $k ] ) ) {
				echo '<div class="notice notice-' . esc_attr( $n[0] ) . ' is-dismissible"><p>' . esc_html( $n[1] ) . '</p></div>';
			}
		}
		// phpcs:enable
		foreach ( Crumbgate_Settings::contrast_warnings( $s ) as $w ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Accessibility:', 'crumbgate' ) . '</strong> ' . esc_html( $w ) . '</p></div>';
		}
		if ( ! Crumbgate_Settings::policy_url( 'cookie', $s ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Choose your cookie policy page (Content tab): the banner must link to it.', 'crumbgate' ) . '</p></div>';
		}
	}

	/**
	 * Main settings page.
	 */
	private static function settings_page() {
		$s      = Crumbgate_Settings::get();
		$tabs   = array(
			'look'     => __( 'Look & feel', 'crumbgate' ),
			'content'  => __( 'Content', 'crumbgate' ),
			'services' => __( 'Services & categories', 'crumbgate' ),
			'blocking' => __( 'Blocking & integrations', 'crumbgate' ),
			'privacy'  => __( 'Consent log', 'crumbgate' ),
			'tools'    => __( 'Tools', 'crumbgate' ),
		);
		$status = Crumbgate_Frontend::needs_banner( $s );
		?>
		<div class="wrap cga">
			<header class="cga-top">
				<div class="cga-brand">
					<span class="cga-mark" aria-hidden="true"></span>
					<div>
						<h1><?php esc_html_e( 'Crumbgate', 'crumbgate' ); ?></h1>
						<p><?php esc_html_e( 'Cookie consent with real prior blocking and proof of consent.', 'crumbgate' ); ?></p>
					</div>
				</div>
				<div class="cga-status <?php echo $status ? 'is-on' : 'is-auto'; ?>">
					<span class="cga-dot" aria-hidden="true"></span>
					<?php
					echo $status
						? esc_html__( 'Banner active', 'crumbgate' )
						: esc_html__( 'Banner on stand-by: no service needs consent yet', 'crumbgate' );
					?>
				</div>
			</header>
			<hr class="wp-header-end">
			<?php self::notices( $s ); ?>

			<nav class="cga-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Settings sections', 'crumbgate' ); ?>">
				<?php foreach ( $tabs as $k => $label ) : ?>
					<button type="button" role="tab" class="cga-tab" id="tab-<?php echo esc_attr( $k ); ?>" aria-controls="panel-<?php echo esc_attr( $k ); ?>" aria-selected="false" data-tab="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></button>
				<?php endforeach; ?>
			</nav>

			<div class="cga-layout">
				<div class="cga-main">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="cga-form" class="cga-form">
						<?php wp_nonce_field( 'crumbgate_save' ); ?>
						<input type="hidden" name="action" value="crumbgate_save">
						<input type="hidden" name="crumbgate[_form]" value="full">
						<input type="hidden" name="crumbgate_tab" value="" id="cga-current-tab">
						<?php
						self::tab_look( $s );
						self::tab_content( $s );
						self::tab_services( $s );
						self::tab_blocking( $s );
						self::tab_privacy( $s );
						?>
						<div class="cga-savebar">
							<p class="cga-dirty" hidden><?php esc_html_e( 'Unsaved changes', 'crumbgate' ); ?></p>
							<?php submit_button( __( 'Save changes', 'crumbgate' ), 'primary large', 'submit', false ); ?>
						</div>
					</form>
					<?php self::tab_tools(); ?>
				</div>
				<aside class="cga-preview" aria-label="<?php esc_attr_e( 'Live preview', 'crumbgate' ); ?>">
					<div class="cga-preview__bar">
						<strong><?php esc_html_e( 'Live preview', 'crumbgate' ); ?></strong>
						<div class="cga-seg" role="group" aria-label="<?php esc_attr_e( 'View', 'crumbgate' ); ?>">
							<button type="button" data-view="banner" aria-pressed="true"><?php esc_html_e( 'Banner', 'crumbgate' ); ?></button>
							<button type="button" data-view="prefs" aria-pressed="false"><?php esc_html_e( 'Preferences', 'crumbgate' ); ?></button>
						</div>
						<div class="cga-seg" role="group" aria-label="<?php esc_attr_e( 'Device', 'crumbgate' ); ?>">
							<button type="button" data-device="desktop" aria-pressed="true"><?php esc_html_e( 'Desktop', 'crumbgate' ); ?></button>
							<button type="button" data-device="mobile" aria-pressed="false"><?php esc_html_e( 'Mobile', 'crumbgate' ); ?></button>
						</div>
					</div>
					<div class="cga-preview__stage" data-device="desktop">
						<iframe title="<?php esc_attr_e( 'Banner preview on your home page', 'crumbgate' ); ?>" src="about:blank" tabindex="-1"></iframe>
					</div>
					<ul class="cga-warnings" aria-live="polite"></ul>
					<p class="cga-preview__note">
						<?php esc_html_e( 'The preview uses your unsaved settings on your real home page. Nothing is stored and no consent is recorded.', 'crumbgate' ); ?>
						<a href="<?php echo esc_url( add_query_arg( 'crumbgate_preview', '1', home_url( '/' ) ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the saved banner on the site', 'crumbgate' ); ?></a>
					</p>
				</aside>
			</div>
		</div>
		<?php
	}

	/**
	 * Section wrapper start.
	 *
	 * @param string $id    Tab id.
	 */
	private static function panel_open( $id ) {
		echo '<section class="cga-panel" role="tabpanel" id="panel-' . esc_attr( $id ) . '" aria-labelledby="tab-' . esc_attr( $id ) . '" data-panel="' . esc_attr( $id ) . '">';
	}

	/**
	 * Card start.
	 *
	 * @param string $title Title.
	 * @param string $desc  Description.
	 */
	private static function box( $title, $desc = '' ) {
		echo '<div class="cga-box"><h2>' . esc_html( $title ) . '</h2>';
		if ( $desc ) {
			echo '<p class="cga-desc">' . wp_kses( $desc, Crumbgate_Settings::allowed_html() + array( 'code' => array() ) ) . '</p>';
		}
	}

	/**
	 * Look & feel tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_look( $s ) {
		self::panel_open( 'look' );

		self::box( __( 'Start from a style', 'crumbgate' ), __( 'One click sets layout, colours, corners and shadow. You can change everything afterwards.', 'crumbgate' ) );
		echo '<input type="hidden" name="' . esc_attr( self::n( 'preset' ) ) . '" value="' . esc_attr( $s['preset'] ) . '" id="cga-preset">';
		echo '<div class="cga-presets">';
		foreach ( Crumbgate_Settings::presets() as $k => $p ) {
			$c = $p['colors'];
			echo '<button type="button" class="cga-preset' . ( $s['preset'] === $k ? ' is-current' : '' ) . '" data-preset="' . esc_attr( $k ) . '" style="--p:' . esc_attr( $c['primary'] ) . ';--b:' . esc_attr( $c['background'] ) . ';--t:' . esc_attr( $c['text'] ) . ';--r:' . (int) min( 14, $p['radius'] ) . 'px;--br:' . (int) min( 10, $p['button_radius'] ) . 'px">';
			echo '<span class="cga-preset__vis" aria-hidden="true"><i class="l1"></i><i class="l2"></i><i class="b1"></i><i class="b2"></i></span>';
			echo '<span class="cga-preset__label">' . esc_html( $p['label'] ) . '</span></button>';
		}
		echo '</div></div>';

		self::box( __( 'Position', 'crumbgate' ) );
		self::cards(
			'layout',
			$s['layout'],
			array(
				'box-left'   => __( 'Box, bottom left', 'crumbgate' ),
				'box-right'  => __( 'Box, bottom right', 'crumbgate' ),
				'bar-bottom' => __( 'Bar, bottom', 'crumbgate' ),
				'bar-top'    => __( 'Bar, top', 'crumbgate' ),
				'modal'      => __( 'Centre window', 'crumbgate' ),
			),
			'cga-cards--layout'
		);
		echo '<div class="cga-grid2">';
		echo '<div class="cga-field"><label for="cg-animation">' . esc_html__( 'Animation', 'crumbgate' ) . '</label>';
		self::select(
			'animation',
			$s['animation'],
			array(
				'slide' => __( 'Slide in', 'crumbgate' ),
				'fade'  => __( 'Fade in', 'crumbgate' ),
				'none'  => __( 'None', 'crumbgate' ),
			),
			'cg-animation'
		);
		echo '<p class="cga-help">' . esc_html__( 'Visitors who prefer reduced motion never see animations.', 'crumbgate' ) . '</p></div>';
		echo '<div class="cga-field">';
		self::toggle( 'overlay', $s['overlay'], __( 'Dim the page behind the banner', 'crumbgate' ), __( 'Always on for the centre window. The page stays usable once a choice is made: no cookie wall.', 'crumbgate' ) );
		echo '</div></div></div>';

		self::box( __( 'Brand', 'crumbgate' ) );
		echo '<div class="cga-grid2"><div class="cga-field"><span class="cga-label">' . esc_html__( 'Logo', 'crumbgate' ) . '</span>';
		self::media( 'logo_id', (int) $s['logo_id'], 'image' );
		echo '</div><div class="cga-field">';
		self::range( 'logo_height', (int) $s['logo_height'], 16, 80, __( 'Logo height', 'crumbgate' ) );
		echo '</div></div>';
		echo '<div class="cga-colors">';
		self::color( 'primary', $s['colors']['primary'], __( 'Primary (buttons, switches, links)', 'crumbgate' ) );
		self::color( 'background', $s['colors']['background'], __( 'Background', 'crumbgate' ) );
		self::color( 'text', $s['colors']['text'], __( 'Text', 'crumbgate' ) );
		echo '</div><div class="cga-contrast" aria-live="polite"></div>';
		echo '<div class="cga-field"><span class="cga-label">' . esc_html__( 'Button style', 'crumbgate' ) . '</span>';
		self::cards(
			'button_style',
			$s['button_style'],
			array(
				'solid'   => __( 'Solid', 'crumbgate' ),
				'outline' => __( 'Outline', 'crumbgate' ),
				'soft'    => __( 'Soft', 'crumbgate' ),
			),
			'cga-cards--btn'
		);
		echo '<p class="cga-help">' . esc_html__( '“Accept all” and “Reject all” always look the same: European regulators require equal prominence.', 'crumbgate' ) . '</p></div></div>';

		self::box( __( 'Typography', 'crumbgate' ) );
		echo '<div class="cga-field">';
		self::cards(
			'font_mode',
			$s['font_mode'],
			array(
				'inherit' => __( 'Same as my theme', 'crumbgate' ),
				'system'  => __( 'System font', 'crumbgate' ),
				'theme'   => __( 'A font my theme loads', 'crumbgate' ),
				'custom'  => __( 'Upload a font', 'crumbgate' ),
			),
			'cga-cards--font'
		);
		echo '</div>';
		echo '<div class="cga-grid2" data-show-if="font_mode=theme"><div class="cga-field"><label for="cg-font-family">' . esc_html__( 'Font family name', 'crumbgate' ) . '</label>';
		echo '<input type="text" id="cg-font-family" name="' . esc_attr( self::n( 'font_family' ) ) . '" value="' . esc_attr( $s['font_family'] ) . '" placeholder="Inter"></div></div>';
		echo '<div class="cga-field" data-show-if="font_mode=custom">';
		self::media( 'font_id', (int) $s['font_id'], 'font' );
		echo '<p class="cga-help">' . esc_html__( 'Self-hosted .woff2 file from your media library. No Google Fonts or other remote requests.', 'crumbgate' ) . '</p></div>';
		echo '<div class="cga-grid2"><div class="cga-field"><label for="cg-heading-font">' . esc_html__( 'Heading font family (optional)', 'crumbgate' ) . '</label>';
		echo '<input type="text" id="cg-heading-font" name="' . esc_attr( self::n( 'heading_font_family' ) ) . '" value="' . esc_attr( $s['heading_font_family'] ) . '" placeholder="' . esc_attr__( 'Same as text', 'crumbgate' ) . '"></div><div class="cga-field">';
		self::range( 'font_size', (int) $s['font_size'], 12, 20, __( 'Text size', 'crumbgate' ) );
		echo '</div></div></div>';

		self::box( __( 'Shape', 'crumbgate' ) );
		echo '<div class="cga-grid2"><div class="cga-field">';
		self::range( 'radius', (int) $s['radius'], 0, 40, __( 'Corner radius', 'crumbgate' ) );
		echo '</div><div class="cga-field">';
		self::range( 'button_radius', min( 40, (int) $s['button_radius'] ), 0, 40, __( 'Button radius (40 = pill)', 'crumbgate' ) );
		echo '</div></div><div class="cga-field"><label for="cg-shadow">' . esc_html__( 'Shadow', 'crumbgate' ) . '</label>';
		self::select(
			'shadow',
			$s['shadow'],
			array(
				'none'   => __( 'None', 'crumbgate' ),
				'soft'   => __( 'Soft', 'crumbgate' ),
				'strong' => __( 'Strong', 'crumbgate' ),
			),
			'cg-shadow'
		);
		echo '</div></div>';

		self::box( __( 'Reopening the preferences', 'crumbgate' ), __( 'Visitors must be able to change their mind at any time. Use at least one of these, or put the <code>[crumbgate_preferences]</code> shortcode in your footer.', 'crumbgate' ) );
		self::toggle( 'floating_button', $s['floating_button'], __( 'Floating button', 'crumbgate' ), __( 'A small round button in a bottom corner, shown after the first choice.', 'crumbgate' ) );
		echo '<div class="cga-field" data-show-if="floating_button=1"><label for="cg-fpos">' . esc_html__( 'Corner', 'crumbgate' ) . '</label>';
		self::select(
			'floating_position',
			$s['floating_position'],
			array(
				'left'  => __( 'Bottom left', 'crumbgate' ),
				'right' => __( 'Bottom right', 'crumbgate' ),
			),
			'cg-fpos'
		);
		echo '</div>';
		self::toggle( 'footer_link', $s['footer_link'], __( 'Add a “Cookie preferences” link to an element of my theme', 'crumbgate' ), __( 'No theme editing needed: give the CSS selector of your footer menu (e.g. <code>.footer-menu</code>). Lists get a new list item.', 'crumbgate' ) );
		echo '<div class="cga-field" data-show-if="footer_link=1"><label for="cg-footer-sel">' . esc_html__( 'CSS selector', 'crumbgate' ) . '</label>';
		echo '<input type="text" id="cg-footer-sel" class="code" name="' . esc_attr( self::n( 'footer_selector' ) ) . '" value="' . esc_attr( $s['footer_selector'] ) . '" placeholder="footer ul.menu"></div>';
		echo '</div>';

		echo '</section>';
	}

	/**
	 * Content tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_content( $s ) {
		self::panel_open( 'content' );

		self::box( __( 'When to show the banner', 'crumbgate' ) );
		self::cards(
			'display_mode',
			$s['display_mode'],
			array(
				'auto'   => __( 'Automatic: only when something needs consent', 'crumbgate' ),
				'always' => __( 'Always', 'crumbgate' ),
			),
			'cga-cards--plain'
		);
		echo '<p class="cga-help">' . esc_html__( 'Automatic is what the law asks for: a site that only uses technical cookies needs no banner. Crumbgate also switches it on by itself on pages where it blocked something.', 'crumbgate' ) . '</p></div>';

		self::box( __( 'Policies', 'crumbgate' ), __( 'The banner links to your cookie policy; the preferences panel links to both.', 'crumbgate' ) );
		echo '<div class="cga-grid2">';
		foreach ( array(
			'cookie'  => __( 'Cookie policy page', 'crumbgate' ),
			'privacy' => __( 'Privacy policy page', 'crumbgate' ),
		) as $w => $label ) {
			echo '<div class="cga-field"><label for="cg-' . esc_attr( $w ) . '-page">' . esc_html( $label ) . '</label>';
			echo wp_dropdown_pages( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped by core.
				array(
					'name'              => esc_attr( self::n( $w . '_page' ) ),
					'id'                => 'cg-' . esc_attr( $w ) . '-page',
					'selected'          => (int) $s[ $w . '_page' ],
					'show_option_none'  => esc_html__( '— Choose a page —', 'crumbgate' ),
					'option_none_value' => '0',
					'echo'              => 0,
				)
			);
			echo '<input type="url" class="cga-mt" name="' . esc_attr( self::n( $w . '_url' ) ) . '" value="' . esc_attr( $s[ $w . '_url' ] ) . '" placeholder="' . esc_attr__( '…or an external URL', 'crumbgate' ) . '" aria-label="' . esc_attr( $label ) . ' URL"></div>';
		}
		echo '</div>';
		echo '<div class="cga-grid2"><div class="cga-field"><label for="cg-policy-version">' . esc_html__( 'Policy version', 'crumbgate' ) . '</label>';
		echo '<div class="cga-inline"><input type="text" id="cg-policy-version" name="' . esc_attr( self::n( 'policy_version' ) ) . '" value="' . esc_attr( $s['policy_version'] ) . '" class="small-text"> <button type="button" class="button" id="cga-bump">' . esc_html__( 'New version', 'crumbgate' ) . '</button></div>';
		echo '<p class="cga-help">' . esc_html__( 'Changing it asks every visitor again. Do it when your cookie policy changes substantially. Adding services or categories does it automatically.', 'crumbgate' ) . '</p></div>';
		echo '<div class="cga-field"><label for="cg-renew">' . esc_html__( 'Ask again after', 'crumbgate' ) . '</label>';
		$months = array();
		for ( $i = 1; $i <= 12; $i++ ) {
			/* translators: %d: number of months. */
			$months[ $i ] = sprintf( _n( '%d month', '%d months', $i, 'crumbgate' ), $i );
		}
		self::select( 'renew_months', (int) $s['renew_months'], $months, 'cg-renew' );
		echo '<p class="cga-help">' . esc_html__( 'The Italian DPA considers 6 months appropriate; the consent cookie lasts as long.', 'crumbgate' ) . '</p></div></div>';
		self::toggle( 'show_consent_id', $s['show_consent_id'], __( 'Show the visitor their consent ID in the preferences panel', 'crumbgate' ), __( 'Lets visitors quote it in privacy requests; you can then find, export or delete their records.', 'crumbgate' ) );
		echo '</div>';

		self::box( __( 'Texts', 'crumbgate' ), __( 'Empty fields use the default text, written to meet the Italian DPA and EDPB guidelines. Use {cookie_policy} and {privacy_policy} to insert links. Allowed formatting: links, bold, italic.', 'crumbgate' ) );
		$langs = (array) $s['languages'];
		echo '<div class="cga-langs"><div class="cga-seg" role="group" aria-label="' . esc_attr__( 'Language', 'crumbgate' ) . '">';
		foreach ( $langs as $i => $l ) {
			echo '<button type="button" data-lang="' . esc_attr( $l ) . '" aria-pressed="' . ( 0 === $i ? 'true' : 'false' ) . '">' . esc_html( strtoupper( $l ) ) . '</button>';
		}
		echo '</div> <button type="button" class="button" id="cga-add-lang">' . esc_html__( '+ Add language', 'crumbgate' ) . '</button>';
		echo '<p class="cga-help">' . esc_html__( 'The banner speaks the language of the page (works with WPML and Polylang); the first language is the fallback.', 'crumbgate' ) . '</p></div>';
		$labels = array(
			'title'                => __( 'Banner title', 'crumbgate' ),
			'message'              => __( 'Banner message', 'crumbgate' ),
			'accept'               => __( 'Accept button', 'crumbgate' ),
			'reject'               => __( 'Reject button', 'crumbgate' ),
			'customize'            => __( 'Customise link', 'crumbgate' ),
			'save'                 => __( 'Save choices button', 'crumbgate' ),
			'close'                => __( 'Close (X) label for screen readers', 'crumbgate' ),
			'prefs_title'          => __( 'Preferences title', 'crumbgate' ),
			'prefs_intro'          => __( 'Preferences introduction', 'crumbgate' ),
			'always_on'            => __( '“Always on” badge', 'crumbgate' ),
			'services'             => __( '“Services” heading', 'crumbgate' ),
			'cookies'              => __( '“Cookies” heading', 'crumbgate' ),
			'cookie_policy'        => __( 'Cookie policy link text', 'crumbgate' ),
			'privacy_policy'       => __( 'Privacy policy link text', 'crumbgate' ),
			/* translators: %s is a literal placeholder the user types, replaced by the service name. Keep it as is. */
			'placeholder_title'    => __( 'Blocked embed: title (%s = service)', 'crumbgate' ),
			/* translators: %s is a literal placeholder the user types, replaced by the service name. Keep it as is. */
			'placeholder_text'     => __( 'Blocked embed: text (%s = service)', 'crumbgate' ),
			'placeholder_button'   => __( 'Blocked embed: button', 'crumbgate' ),
			'floating'             => __( 'Floating button label', 'crumbgate' ),
			'footer_link'          => __( 'Preferences link text', 'crumbgate' ),
			'consent_id'           => __( 'Consent ID label', 'crumbgate' ),
			'cat_necessary'        => __( 'Necessary: name', 'crumbgate' ),
			'cat_necessary_desc'   => __( 'Necessary: description', 'crumbgate' ),
			'cat_preferences'      => __( 'Preferences: name', 'crumbgate' ),
			'cat_preferences_desc' => __( 'Preferences: description', 'crumbgate' ),
			'cat_statistics'       => __( 'Statistics: name', 'crumbgate' ),
			'cat_statistics_desc'  => __( 'Statistics: description', 'crumbgate' ),
			'cat_marketing'        => __( 'Marketing: name', 'crumbgate' ),
			'cat_marketing_desc'   => __( 'Marketing: description', 'crumbgate' ),
			'table_name'           => __( 'Cookie table: name column', 'crumbgate' ),
			'table_provider'       => __( 'Cookie table: provider column', 'crumbgate' ),
			'table_purpose'        => __( 'Cookie table: purpose column', 'crumbgate' ),
			'table_duration'       => __( 'Cookie table: duration column', 'crumbgate' ),
		);
		echo '<div id="cga-texts">';
		foreach ( $langs as $i => $l ) {
			self::text_fields( $l, $s, $labels, 0 !== $i );
		}
		echo '</div>';
		echo '<template id="cga-lang-tpl">';
		self::text_fields( '__LANG__', $s, $labels, true );
		echo '</template>';
		echo '</div>';

		echo '</section>';
	}

	/**
	 * Text fields for one language.
	 *
	 * @param string $l      Language.
	 * @param array  $s      Settings.
	 * @param array  $labels Labels.
	 * @param bool   $hidden Hidden.
	 */
	private static function text_fields( $l, $s, $labels, $hidden ) {
		$def   = '__LANG__' === $l ? Crumbgate_Settings::default_texts( 'en' ) : Crumbgate_Settings::default_texts( $l );
		$saved = isset( $s['texts'][ $l ] ) ? (array) $s['texts'][ $l ] : array();
		echo '<div class="cga-textset" data-lang="' . esc_attr( $l ) . '"' . ( $hidden ? ' hidden' : '' ) . '>';
		echo '<input type="hidden" name="' . esc_attr( self::n( 'languages' ) ) . '[]" value="' . esc_attr( $l ) . '">';
		$groups = array(
			__( 'Banner', 'crumbgate' )               => array( 'title', 'message', 'accept', 'reject', 'customize', 'close' ),
			__( 'Preferences panel', 'crumbgate' )    => array( 'prefs_title', 'prefs_intro', 'save', 'always_on', 'services', 'consent_id', 'cookie_policy', 'privacy_policy' ),
			__( 'Categories', 'crumbgate' )           => array( 'cat_necessary', 'cat_necessary_desc', 'cat_preferences', 'cat_preferences_desc', 'cat_statistics', 'cat_statistics_desc', 'cat_marketing', 'cat_marketing_desc' ),
			__( 'Embeds, links, table', 'crumbgate' ) => array( 'placeholder_title', 'placeholder_text', 'placeholder_button', 'floating', 'footer_link', 'cookies', 'table_name', 'table_provider', 'table_purpose', 'table_duration' ),
		);
		$types  = Crumbgate_Settings::text_fields();
		foreach ( $groups as $g => $keys ) {
			echo '<details class="cga-details"' . ( __( 'Banner', 'crumbgate' ) === $g ? ' open' : '' ) . '><summary>' . esc_html( $g ) . '</summary><div class="cga-details__body">';
			foreach ( $keys as $k ) {
				$id   = 'cg-t-' . $l . '-' . $k;
				$name = self::n( 'texts.' . $l . '.' . $k );
				$val  = isset( $saved[ $k ] ) ? $saved[ $k ] : '';
				echo '<div class="cga-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $labels[ $k ] ) . '</label>';
				if ( 'html' === $types[ $k ] ) {
					echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="4" data-key="' . esc_attr( $k ) . '" placeholder="' . esc_attr( $def[ $k ] ) . '">' . esc_textarea( $val ) . '</textarea>';
				} else {
					echo '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '" data-key="' . esc_attr( $k ) . '" placeholder="' . esc_attr( $def[ $k ] ) . '">';
				}
				echo '</div>';
			}
			echo '</div></details>';
		}
		if ( '__LANG__' === $l || count( (array) $s['languages'] ) > 1 ) {
			echo '<p><button type="button" class="button-link cga-remove-lang">' . esc_html__( 'Remove this language', 'crumbgate' ) . '</button></p>';
		}
		echo '</div>';
	}

	/**
	 * Category options for selects.
	 *
	 * @param array $s Settings.
	 * @return array
	 */
	private static function category_options( $s ) {
		$t    = Crumbgate_Settings::texts( Crumbgate_Settings::current_lang( $s ), $s );
		$opts = array(
			'necessary'   => $t['cat_necessary'],
			'preferences' => $t['cat_preferences'],
			'statistics'  => $t['cat_statistics'],
			'marketing'   => $t['cat_marketing'],
		);
		foreach ( (array) $s['categories_custom'] as $c ) {
			$opts[ $c['id'] ] = $c['title'] ? (string) reset( $c['title'] ) : $c['id'];
		}
		return $opts;
	}

	/**
	 * Services tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_services( $s ) {
		self::panel_open( 'services' );
		$opts = self::category_options( $s );

		self::box( __( 'Services you use', 'crumbgate' ), __( 'Switch on what your site really loads: it appears in the preferences panel and in the cookie table, and its scripts are blocked until consent. Not sure? Run the scanner in Tools.', 'crumbgate' ) );
		echo '<div class="cga-services">';
		foreach ( Crumbgate_Services::library() as $id => $svc ) {
			$conf = isset( $s['services'][ $id ] ) ? $s['services'][ $id ] : array(
				'enabled'  => false,
				'category' => $svc['category'],
			);
			$p    = 'services.' . $id;
			echo '<div class="cga-svc" data-svc="' . esc_attr( $id ) . '">';
			echo '<div class="cga-svc__main"><input type="hidden" name="' . esc_attr( self::n( $p . '.enabled' ) ) . '" value="0">';
			echo '<input type="checkbox" class="cga-switch" id="cg-svc-' . esc_attr( $id ) . '" name="' . esc_attr( self::n( $p . '.enabled' ) ) . '" value="1" ' . checked( ! empty( $conf['enabled'] ), true, false ) . '>';
			echo '<label for="cg-svc-' . esc_attr( $id ) . '"><strong>' . esc_html( $svc['name'] ) . '</strong><span class="cga-help">' . esc_html( $svc['purpose'] ) . '</span></label></div>';
			if ( ! empty( $svc['exempt'] ) ) {
				echo '<span class="cga-pill">' . esc_html__( 'No consent needed', 'crumbgate' ) . '</span><input type="hidden" name="' . esc_attr( self::n( $p . '.category' ) ) . '" value="necessary">';
			} else {
				echo '<label class="screen-reader-text" for="cg-svc-cat-' . esc_attr( $id ) . '">' . esc_html__( 'Category', 'crumbgate' ) . '</label>';
				self::select( $p . '.category', $conf['category'] ? $conf['category'] : $svc['category'], $opts, 'cg-svc-cat-' . $id );
			}
			echo '</div>';
		}
		echo '</div></div>';

		self::box( __( 'Your own services', 'crumbgate' ), __( 'For anything not in the list. Patterns are parts of the script or iframe address (e.g. <code>widget.example.com</code>) or of inline code: matching elements are blocked until consent.', 'crumbgate' ) );
		echo '<div class="cga-repeater" data-repeater="custom_services">';
		foreach ( (array) $s['custom_services'] as $i => $svc ) {
			self::custom_service_row( (string) $i, $svc, $opts );
		}
		echo '</div><template id="cga-tpl-custom_services">';
		self::custom_service_row( '__i__', array(), $opts );
		echo '</template><button type="button" class="button cga-add" data-add="custom_services">' . esc_html__( '+ Add a service', 'crumbgate' ) . '</button></div>';

		self::box( __( 'Extra categories', 'crumbgate' ), __( 'The four standard categories cover most sites. Add one only if you really need it.', 'crumbgate' ) );
		echo '<div class="cga-repeater" data-repeater="categories_custom">';
		foreach ( (array) $s['categories_custom'] as $i => $c ) {
			self::category_row( (string) $i, $c, $s );
		}
		echo '</div><template id="cga-tpl-categories_custom">';
		self::category_row( '__i__', array(), $s );
		echo '</template><button type="button" class="button cga-add" data-add="categories_custom">' . esc_html__( '+ Add a category', 'crumbgate' ) . '</button></div>';

		echo '</section>';
	}

	/**
	 * One custom service row.
	 *
	 * @param string $i    Index.
	 * @param array  $svc  Service.
	 * @param array  $opts Categories.
	 */
	private static function custom_service_row( $i, $svc, $opts ) {
		$svc  = wp_parse_args(
			$svc,
			array(
				'id'       => '',
				'name'     => '',
				'provider' => '',
				'category' => 'marketing',
				'purpose'  => '',
				'privacy'  => '',
				'src'      => array(),
				'inline'   => array(),
				'embed'    => array(),
				'cookies'  => array(),
			)
		);
		$p    = 'custom_services.' . $i;
		$cook = array();
		foreach ( $svc['cookies'] as $c ) {
			$cook[] = implode( ' | ', $c );
		}
		echo '<fieldset class="cga-row"><legend>' . esc_html( $svc['name'] ? $svc['name'] : __( 'New service', 'crumbgate' ) ) . '</legend>';
		echo '<input type="hidden" name="' . esc_attr( self::n( $p . '.id' ) ) . '" value="' . esc_attr( $svc['id'] ) . '">';
		echo '<div class="cga-grid2">';
		echo '<div class="cga-field"><label>' . esc_html__( 'Name', 'crumbgate' ) . '<input type="text" name="' . esc_attr( self::n( $p . '.name' ) ) . '" value="' . esc_attr( $svc['name'] ) . '" required></label></div>';
		echo '<div class="cga-field"><label>' . esc_html__( 'Provider', 'crumbgate' ) . '<input type="text" name="' . esc_attr( self::n( $p . '.provider' ) ) . '" value="' . esc_attr( $svc['provider'] ) . '"></label></div>';
		echo '<div class="cga-field"><label>' . esc_html__( 'Category', 'crumbgate' ) . '<select name="' . esc_attr( self::n( $p . '.category' ) ) . '">';
		foreach ( $opts as $v => $label ) {
			echo '<option value="' . esc_attr( $v ) . '" ' . selected( $svc['category'], $v, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></div>';
		echo '<div class="cga-field"><label>' . esc_html__( 'Privacy policy URL', 'crumbgate' ) . '<input type="url" name="' . esc_attr( self::n( $p . '.privacy' ) ) . '" value="' . esc_attr( $svc['privacy'] ) . '"></label></div>';
		echo '</div>';
		echo '<div class="cga-field"><label>' . esc_html__( 'Purpose', 'crumbgate' ) . '<input type="text" name="' . esc_attr( self::n( $p . '.purpose' ) ) . '" value="' . esc_attr( $svc['purpose'] ) . '"></label></div>';
		echo '<div class="cga-grid3">';
		echo '<div class="cga-field"><label>' . esc_html__( 'Script address patterns (one per line)', 'crumbgate' ) . '<textarea rows="3" class="code" name="' . esc_attr( self::n( $p . '.src' ) ) . '">' . esc_textarea( implode( "\n", $svc['src'] ) ) . '</textarea></label></div>';
		echo '<div class="cga-field"><label>' . esc_html__( 'Inline code patterns', 'crumbgate' ) . '<textarea rows="3" class="code" name="' . esc_attr( self::n( $p . '.inline' ) ) . '">' . esc_textarea( implode( "\n", $svc['inline'] ) ) . '</textarea></label></div>';
		echo '<div class="cga-field"><label>' . esc_html__( 'Iframe address patterns', 'crumbgate' ) . '<textarea rows="3" class="code" name="' . esc_attr( self::n( $p . '.embed' ) ) . '">' . esc_textarea( implode( "\n", $svc['embed'] ) ) . '</textarea></label></div>';
		echo '</div>';
		echo '<div class="cga-field"><label>' . esc_html__( 'Cookies: name | duration | purpose (one per line)', 'crumbgate' ) . '<textarea rows="3" class="code" name="' . esc_attr( self::n( $p . '.cookies' ) ) . '">' . esc_textarea( implode( "\n", $cook ) ) . '</textarea></label></div>';
		echo '<button type="button" class="button-link cga-del">' . esc_html__( 'Remove service', 'crumbgate' ) . '</button></fieldset>';
	}

	/**
	 * One custom category row.
	 *
	 * @param string $i Index.
	 * @param array  $c Category.
	 * @param array  $s Settings.
	 */
	private static function category_row( $i, $c, $s ) {
		$c = wp_parse_args(
			$c,
			array(
				'id'          => '',
				'title'       => array(),
				'description' => array(),
			)
		);
		$p = 'categories_custom.' . $i;
		echo '<fieldset class="cga-row"><legend>' . esc_html( $c['id'] ? $c['id'] : __( 'New category', 'crumbgate' ) ) . '</legend>';
		echo '<div class="cga-field"><label>' . esc_html__( 'ID (letters, numbers, dashes)', 'crumbgate' ) . '<input type="text" class="code" pattern="[a-z0-9_-]+" name="' . esc_attr( self::n( $p . '.id' ) ) . '" value="' . esc_attr( $c['id'] ) . '"></label></div>';
		echo '<div class="cga-grid2">';
		foreach ( (array) $s['languages'] as $l ) {
			$t = isset( $c['title'][ $l ] ) ? $c['title'][ $l ] : '';
			$d = isset( $c['description'][ $l ] ) ? $c['description'][ $l ] : '';
			echo '<div class="cga-field"><label>' . esc_html__( 'Name', 'crumbgate' ) . ' (' . esc_html( strtoupper( $l ) ) . ')<input type="text" name="' . esc_attr( self::n( $p . '.title.' . $l ) ) . '" value="' . esc_attr( $t ) . '"></label>';
			echo '<label>' . esc_html__( 'Description', 'crumbgate' ) . ' (' . esc_html( strtoupper( $l ) ) . ')<textarea rows="2" name="' . esc_attr( self::n( $p . '.description.' . $l ) ) . '">' . esc_textarea( $d ) . '</textarea></label></div>';
		}
		echo '</div><button type="button" class="button-link cga-del">' . esc_html__( 'Remove category', 'crumbgate' ) . '</button></fieldset>';
	}

	/**
	 * Blocking tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_blocking( $s ) {
		self::panel_open( 'blocking' );
		self::box( __( 'Prior blocking', 'crumbgate' ), __( 'Crumbgate rewrites the page before it leaves the server: matching scripts become inert (<code>type="text/plain"</code>), iframes become placeholders, pixels lose their address. Nothing runs before consent. The rewritten page is the same for everyone, so page caches keep working.', 'crumbgate' ) );
		self::toggle( 'block_known', $s['block_known'], __( 'Also block known trackers I have not switched on', 'crumbgate' ), __( 'Recommended. Catches Google Analytics, Meta Pixel and the others in the library even if a theme or plugin adds them without telling you.', 'crumbgate' ) );
		self::toggle( 'block_embeds', $s['block_embeds'], __( 'Replace YouTube, Vimeo, Maps and similar embeds with a placeholder', 'crumbgate' ), __( 'Visitors can load a single embed with one click; that choice is remembered and logged.', 'crumbgate' ) );
		echo '</div>';

		self::box( __( 'Google Consent Mode v2', 'crumbgate' ) );
		self::toggle( 'gcm.enabled', $s['gcm']['enabled'], __( 'Send Consent Mode signals', 'crumbgate' ), __( 'Sets every storage type to “denied” before any Google tag and updates it on each choice (analytics_storage, ad_storage, ad_user_data, ad_personalization, functionality_storage, personalization_storage; security_storage always granted).', 'crumbgate' ) );
		echo '<div class="cga-field" data-show-if="gcm.enabled=1"><span class="cga-label">' . esc_html__( 'Mode', 'crumbgate' ) . '</span>';
		self::cards(
			'gcm.mode',
			$s['gcm']['mode'],
			array(
				'basic'    => __( 'Basic: Google tags blocked until consent (safest)', 'crumbgate' ),
				'advanced' => __( 'Advanced: Google tags load and send cookieless pings', 'crumbgate' ),
			),
			'cga-cards--plain'
		);
		echo '<p class="cga-help">' . esc_html__( 'Advanced mode lets Google model conversions, but data still reaches Google before consent: check it with your privacy advisor.', 'crumbgate' ) . '</p>';
		self::toggle( 'gcm.ads_data_redaction', $s['gcm']['ads_data_redaction'], __( 'Redact ads data when ad storage is denied', 'crumbgate' ) );
		self::toggle( 'gcm.url_passthrough', $s['gcm']['url_passthrough'], __( 'URL passthrough', 'crumbgate' ), __( 'Passes click identifiers in links when cookies are denied.', 'crumbgate' ) );
		echo '</div></div>';

		self::box( __( 'Other plugins', 'crumbgate' ) );
		self::toggle( 'wp_consent_api', $s['wp_consent_api'], __( 'Share choices through the WP Consent API', 'crumbgate' ), __( 'Plugins that support it (WooCommerce, Site Kit, Burst…) read the visitor’s choice automatically.', 'crumbgate' ) );
		echo '</div>';

		self::box( __( 'For developers', 'crumbgate' ) );
		echo '<p class="cga-desc">' . esc_html__( 'Block your own code by hand with a category (and optionally a service):', 'crumbgate' ) . '</p>';
		echo '<pre class="cga-code">&lt;script type="text/plain" data-consent-category="statistics"&gt;\n  /* runs after consent */\n&lt;/script&gt;\n&lt;script type="text/plain" data-consent-category="marketing" data-src="https://example.com/pixel.js"&gt;&lt;/script&gt;\n&lt;iframe data-consent-category="marketing" data-src="https://example.com/embed"&gt;&lt;/iframe&gt;</pre>';
		echo '<p class="cga-desc">' . esc_html__( 'JavaScript:', 'crumbgate' ) . ' <code>Crumbgate.has("statistics")</code>, <code>Crumbgate.open()</code>, <code>Crumbgate.onChange(fn)</code>, <code>document.addEventListener("crumbgate:consent", fn)</code>. PHP: <code>crumbgate_has_consent( "marketing" )</code>, <code>crumbgate_script( "statistics", $html )</code>. ' . esc_html__( 'Opt an element out of blocking with', 'crumbgate' ) . ' <code>data-crumbgate-skip</code>.</p>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Consent log settings tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_privacy( $s ) {
		self::panel_open( 'privacy' );
		$lg = $s['log'];
		self::box( __( 'Proof of consent', 'crumbgate' ), __( 'Art. 7(1) GDPR: you must be able to demonstrate that a visitor consented. Every choice is stored with a random consent ID (also kept in the visitor’s cookie), date and time (UTC), choices per category and service, policy and configuration version, the exact text shown, page, IP address and user agent as configured below.', 'crumbgate' ) );
		self::toggle( 'log.enabled', $lg['enabled'], __( 'Keep a consent log', 'crumbgate' ) );
		echo '<div class="cga-grid2" data-show-if="log.enabled=1"><div class="cga-field"><label for="cg-ret">' . esc_html__( 'Keep records for', 'crumbgate' ) . '</label>';
		$opts = array();
		foreach ( array( 6, 12, 18, 24, 36, 60 ) as $m ) {
			/* translators: %d: number of months. */
			$opts[ $m ] = sprintf( _n( '%d month', '%d months', $m, 'crumbgate' ), $m );
		}
		if ( ! isset( $opts[ $lg['retention'] ] ) ) {
			/* translators: %d: number of months. */
			$opts[ $lg['retention'] ] = sprintf( _n( '%d month', '%d months', $lg['retention'], 'crumbgate' ), $lg['retention'] );
		}
		self::select( 'log.retention', (int) $lg['retention'], $opts, 'cg-ret' );
		echo '<p class="cga-help">' . esc_html__( 'Older records are deleted every day.', 'crumbgate' ) . '</p></div>';
		echo '<div class="cga-field"><label for="cg-ip">' . esc_html__( 'IP address', 'crumbgate' ) . '</label>';
		self::select(
			'log.ip_mode',
			$lg['ip_mode'],
			array(
				'anonymize' => __( 'Anonymised (last part removed) — recommended', 'crumbgate' ),
				'hash'      => __( 'Keyed hash (can be matched, not read)', 'crumbgate' ),
				'none'      => __( 'Do not store', 'crumbgate' ),
			),
			'cg-ip'
		);
		echo '</div><div class="cga-field"><label for="cg-ua">' . esc_html__( 'User agent', 'crumbgate' ) . '</label>';
		self::select(
			'log.ua_mode',
			$lg['ua_mode'],
			array(
				'full'    => __( 'Full string', 'crumbgate' ),
				'reduced' => __( 'Reduced (browser, version, system, device)', 'crumbgate' ),
				'none'    => __( 'Do not store', 'crumbgate' ),
			),
			'cg-ua'
		);
		echo '</div><div class="cga-field"><label for="cg-proxy">' . esc_html__( 'Site behind a proxy or CDN?', 'crumbgate' ) . '</label>';
		self::select(
			'log.proxy_header',
			$lg['proxy_header'],
			array(
				''                      => __( 'No — use the connection address', 'crumbgate' ),
				'HTTP_X_FORWARDED_FOR'  => 'X-Forwarded-For',
				'HTTP_X_REAL_IP'        => 'X-Real-IP',
				'HTTP_CF_CONNECTING_IP' => 'CF-Connecting-IP (Cloudflare)',
			),
			'cg-proxy'
		);
		echo '<p class="cga-help">' . esc_html__( 'Only pick a header your proxy sets: otherwise visitors could fake it.', 'crumbgate' ) . '</p></div></div>';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=crumbgate-log' ) ) . '">' . esc_html__( 'Open the consent log', 'crumbgate' ) . '</a></p></div>';

		self::box( __( 'Uninstall', 'crumbgate' ) );
		self::toggle( 'delete_on_uninstall', $s['delete_on_uninstall'], __( 'Delete settings and the consent log when the plugin is deleted', 'crumbgate' ), __( 'Off by default: the log is legal evidence, do not lose it by accident.', 'crumbgate' ) );
		echo '</div></section>';
	}

	/**
	 * Tools tab (outside the main form).
	 */
	private static function tab_tools() {
		self::panel_open( 'tools' );
		$last = get_option( Crumbgate_Scanner::OPTION );
		self::box( __( 'Scan my site', 'crumbgate' ), __( 'Reads your home page and latest pages and posts from the server and lists the services that need consent. It only suggests: you decide what to switch on.', 'crumbgate' ) );
		echo '<p><button type="button" class="button button-primary" id="cga-scan">' . esc_html__( 'Scan now', 'crumbgate' ) . '</button>';
		if ( is_array( $last ) && ! empty( $last['date'] ) ) {
			/* translators: %s: date. */
			echo ' <span class="cga-help">' . esc_html( sprintf( __( 'Last scan: %s UTC', 'crumbgate' ), $last['date'] ) ) . '</span>';
		}
		echo '</p><div id="cga-scan-out" aria-live="polite"></div></div>';

		self::box( __( 'Shortcodes and blocks', 'crumbgate' ) );
		echo '<ul class="cga-list"><li><code>[crumbgate_cookie_table]</code> — ' . esc_html__( 'cookie table generated from your services (also as the “Cookie table” block).', 'crumbgate' ) . '</li>';
		echo '<li><code>[crumbgate_preferences]</code> — ' . esc_html__( 'link that reopens the preferences (also as a block). Optional: text="…".', 'crumbgate' ) . '</li>';
		echo '<li><code>[crumbgate_consent_id]</code> — ' . esc_html__( 'shows visitors their consent ID.', 'crumbgate' ) . '</li></ul></div>';

		self::box( __( 'Backup and move', 'crumbgate' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cga-inline">';
		wp_nonce_field( 'crumbgate_export' );
		echo '<input type="hidden" name="action" value="crumbgate_export"><button class="button">' . esc_html__( 'Export settings (JSON)', 'crumbgate' ) . '</button></form>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cga-inline cga-mt">';
		wp_nonce_field( 'crumbgate_import' );
		echo '<input type="hidden" name="action" value="crumbgate_import"><label class="screen-reader-text" for="cga-import">' . esc_html__( 'Settings file', 'crumbgate' ) . '</label><input type="file" id="cga-import" name="crumbgate_file" accept="application/json,.json" required> <button class="button">' . esc_html__( 'Import', 'crumbgate' ) . '</button></form></div>';

		self::box( __( 'Start over', 'crumbgate' ) );
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&view=setup' ) ) . '">' . esc_html__( 'Run the setup wizard again', 'crumbgate' ) . '</a></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="cga-reset-form">';
		wp_nonce_field( 'crumbgate_reset' );
		echo '<input type="hidden" name="action" value="crumbgate_reset"><button class="button button-link-delete">' . esc_html__( 'Reset all settings to defaults', 'crumbgate' ) . '</button></form></div>';
		echo '</section>';
	}

	/**
	 * Setup wizard (3 steps).
	 */
	private static function wizard() {
		$s = Crumbgate_Settings::get();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- step number only.
		$step  = isset( $_GET['step'] ) ? max( 1, min( 3, absint( $_GET['step'] ) ) ) : 1;
		$steps = array(
			1 => __( 'Look', 'crumbgate' ),
			2 => __( 'Policies', 'crumbgate' ),
			3 => __( 'Services', 'crumbgate' ),
		);
		?>
		<div class="wrap cga cga-wizard">
			<header class="cga-top">
				<div class="cga-brand"><span class="cga-mark" aria-hidden="true"></span><div><h1><?php esc_html_e( 'Set up your cookie banner', 'crumbgate' ); ?></h1><p><?php esc_html_e( 'Three steps, about two minutes. Everything can be changed later.', 'crumbgate' ); ?></p></div></div>
				<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>"><?php esc_html_e( 'Skip the wizard', 'crumbgate' ); ?></a>
			</header>
			<hr class="wp-header-end">
			<ol class="cga-steps">
				<?php foreach ( $steps as $n => $label ) : ?>
					<li class="<?php echo esc_attr( $n < $step ? 'is-done' : ( $n === $step ? 'is-current' : '' ) ); ?>"<?php echo $n === $step ? ' aria-current="step"' : ''; ?>><span><?php echo (int) $n; ?></span> <?php echo esc_html( $label ); ?></li>
				<?php endforeach; ?>
			</ol>
			<div class="cga-layout">
				<div class="cga-main">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="cga-form" class="cga-form">
						<?php wp_nonce_field( 'crumbgate_save' ); ?>
						<input type="hidden" name="action" value="crumbgate_save">
						<input type="hidden" name="crumbgate[_form]" value="wizard">
						<input type="hidden" name="crumbgate_step" value="<?php echo (int) $step + 1; ?>">
						<?php
						if ( 1 === $step ) {
							self::box( __( 'Pick a style', 'crumbgate' ) );
							echo '<input type="hidden" name="' . esc_attr( self::n( 'preset' ) ) . '" value="' . esc_attr( $s['preset'] ) . '" id="cga-preset"><div class="cga-presets">';
							foreach ( Crumbgate_Settings::presets() as $k => $p ) {
								$c = $p['colors'];
								echo '<button type="button" class="cga-preset' . ( $s['preset'] === $k ? ' is-current' : '' ) . '" data-preset="' . esc_attr( $k ) . '" style="--p:' . esc_attr( $c['primary'] ) . ';--b:' . esc_attr( $c['background'] ) . ';--t:' . esc_attr( $c['text'] ) . ';--r:' . (int) min( 14, $p['radius'] ) . 'px;--br:' . (int) min( 10, $p['button_radius'] ) . 'px"><span class="cga-preset__vis" aria-hidden="true"><i class="l1"></i><i class="l2"></i><i class="b1"></i><i class="b2"></i></span><span class="cga-preset__label">' . esc_html( $p['label'] ) . '</span></button>';
							}
							echo '</div></div>';
							self::box( __( 'Make it yours', 'crumbgate' ) );
							echo '<div class="cga-field"><span class="cga-label">' . esc_html__( 'Logo (optional)', 'crumbgate' ) . '</span>';
							self::media( 'logo_id', (int) $s['logo_id'], 'image' );
							echo '</div><div class="cga-colors">';
							self::color( 'primary', $s['colors']['primary'], __( 'Brand colour', 'crumbgate' ) );
							self::color( 'background', $s['colors']['background'], __( 'Background', 'crumbgate' ) );
							self::color( 'text', $s['colors']['text'], __( 'Text', 'crumbgate' ) );
							echo '</div><div class="cga-contrast" aria-live="polite"></div>';
							echo '<input type="hidden" name="' . esc_attr( self::n( 'button_style' ) ) . '" value="' . esc_attr( $s['button_style'] ) . '">';
							echo '<input type="hidden" name="' . esc_attr( self::n( 'radius' ) ) . '" value="' . (int) $s['radius'] . '">';
							echo '<input type="hidden" name="' . esc_attr( self::n( 'button_radius' ) ) . '" value="' . (int) $s['button_radius'] . '">';
							echo '<input type="hidden" name="' . esc_attr( self::n( 'shadow' ) ) . '" value="' . esc_attr( $s['shadow'] ) . '">';
							echo '<input type="hidden" name="' . esc_attr( self::n( 'animation' ) ) . '" value="' . esc_attr( $s['animation'] ) . '">';
							echo '<span class="cga-label">' . esc_html__( 'Position', 'crumbgate' ) . '</span>';
							self::cards(
								'layout',
								$s['layout'],
								array(
									'box-left'   => __( 'Box, bottom left', 'crumbgate' ),
									'box-right'  => __( 'Box, bottom right', 'crumbgate' ),
									'bar-bottom' => __( 'Bar, bottom', 'crumbgate' ),
									'bar-top'    => __( 'Bar, top', 'crumbgate' ),
									'modal'      => __( 'Centre window', 'crumbgate' ),
								),
								'cga-cards--layout'
							);
							echo '</div>';
						} elseif ( 2 === $step ) {
							self::box( __( 'Where are your policies?', 'crumbgate' ), __( 'The banner must link to your cookie policy. Don’t have one yet? Create a page now and add the [crumbgate_cookie_table] shortcode: the table fills itself.', 'crumbgate' ) );
							echo '<div class="cga-grid2">';
							foreach ( array(
								'cookie'  => __( 'Cookie policy page', 'crumbgate' ),
								'privacy' => __( 'Privacy policy page', 'crumbgate' ),
							) as $w => $label ) {
								echo '<div class="cga-field"><label for="cg-' . esc_attr( $w ) . '-page">' . esc_html( $label ) . '</label>';
								echo wp_dropdown_pages( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped by core.
									array(
										'name'             => esc_attr( self::n( $w . '_page' ) ),
										'id'               => 'cg-' . esc_attr( $w ) . '-page',
										'selected'         => (int) $s[ $w . '_page' ],
										'show_option_none' => esc_html__( '— Choose a page —', 'crumbgate' ),
										'option_none_value' => '0',
										'echo'             => 0,
									)
								);
								echo '</div>';
							}
							echo '</div></div>';
							self::box( __( 'When should the banner appear?', 'crumbgate' ) );
							self::cards(
								'display_mode',
								$s['display_mode'],
								array(
									'auto'   => __( 'Only when something needs consent (recommended)', 'crumbgate' ),
									'always' => __( 'Always', 'crumbgate' ),
								),
								'cga-cards--plain'
							);
							echo '<input type="hidden" name="' . esc_attr( self::n( 'floating_button' ) ) . '" value="0">';
							self::toggle( 'floating_button', $s['floating_button'], __( 'Show a small floating button to reopen the preferences', 'crumbgate' ) );
							echo '</div>';
						} else {
							self::box( __( 'What does your site load?', 'crumbgate' ), __( 'Scan your pages, then switch on what you really use. Scripts of services you switch on are blocked until the visitor agrees.', 'crumbgate' ) );
							echo '<p><button type="button" class="button button-primary" id="cga-scan">' . esc_html__( 'Scan my site', 'crumbgate' ) . '</button></p><div id="cga-scan-out" aria-live="polite"></div>';
							echo '<div class="cga-services">';
							foreach ( Crumbgate_Services::library() as $id => $svc ) {
								$on = ! empty( $s['services'][ $id ]['enabled'] );
								$p  = 'services.' . $id;
								echo '<div class="cga-svc" data-svc="' . esc_attr( $id ) . '"><div class="cga-svc__main"><input type="hidden" name="' . esc_attr( self::n( $p . '.enabled' ) ) . '" value="0">';
								echo '<input type="checkbox" class="cga-switch" id="cg-svc-' . esc_attr( $id ) . '" name="' . esc_attr( self::n( $p . '.enabled' ) ) . '" value="1" ' . checked( $on, true, false ) . '>';
								echo '<label for="cg-svc-' . esc_attr( $id ) . '"><strong>' . esc_html( $svc['name'] ) . '</strong><span class="cga-help">' . esc_html( $svc['purpose'] ) . '</span></label></div></div>';
							}
							echo '</div>';
							echo '<input type="hidden" name="' . esc_attr( self::n( 'wizard_done' ) ) . '" value="1"></div>';
						}
						?>
						<div class="cga-savebar">
							<?php if ( $step > 1 ) : ?>
								<a class="button button-large" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&view=setup&step=' . ( $step - 1 ) ) ); ?>"><?php esc_html_e( 'Back', 'crumbgate' ); ?></a>
							<?php endif; ?>
							<?php submit_button( 3 === $step ? __( 'Finish and go live', 'crumbgate' ) : __( 'Continue', 'crumbgate' ), 'primary large', 'submit', false ); ?>
						</div>
					</form>
				</div>
				<aside class="cga-preview" aria-label="<?php esc_attr_e( 'Live preview', 'crumbgate' ); ?>">
					<div class="cga-preview__bar"><strong><?php esc_html_e( 'Live preview', 'crumbgate' ); ?></strong>
						<div class="cga-seg" role="group" aria-label="<?php esc_attr_e( 'View', 'crumbgate' ); ?>">
							<button type="button" data-view="banner" aria-pressed="true"><?php esc_html_e( 'Banner', 'crumbgate' ); ?></button>
							<button type="button" data-view="prefs" aria-pressed="false"><?php esc_html_e( 'Preferences', 'crumbgate' ); ?></button>
						</div>
						<div class="cga-seg" role="group" aria-label="<?php esc_attr_e( 'Device', 'crumbgate' ); ?>">
							<button type="button" data-device="desktop" aria-pressed="true"><?php esc_html_e( 'Desktop', 'crumbgate' ); ?></button>
							<button type="button" data-device="mobile" aria-pressed="false"><?php esc_html_e( 'Mobile', 'crumbgate' ); ?></button>
						</div>
					</div>
					<div class="cga-preview__stage" data-device="desktop"><iframe title="<?php esc_attr_e( 'Banner preview on your home page', 'crumbgate' ); ?>" src="about:blank" tabindex="-1"></iframe></div>
					<ul class="cga-warnings" aria-live="polite"></ul>
				</aside>
			</div>
		</div>
		<?php
	}
}
