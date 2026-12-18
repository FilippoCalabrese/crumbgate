<?php
/**
 * Plugin Name:       Crumbgate – Cookie Consent & Prior Blocking
 * Plugin URI:        https://github.com/FilippoCalabrese/crumbgate
 * Description:       GDPR / ePrivacy cookie consent with real prior blocking of scripts, iframes and pixels, a consent log that proves every choice, Google Consent Mode v2 and a fully customisable, accessible banner. No external requests, no phone-home.
 * Version:           1.0.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Filippo Calabrese
 * Author URI:        https://filippocalabrese.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       crumbgate
 * Domain Path:       /languages
 *
 * @package Crumbgate
 */

defined( 'ABSPATH' ) || exit;

define( 'CRUMBGATE_VERSION', '1.0.1' );
define( 'CRUMBGATE_DB_VERSION', '1' );
define( 'CRUMBGATE_FILE', __FILE__ );
define( 'CRUMBGATE_DIR', plugin_dir_path( __FILE__ ) );
define( 'CRUMBGATE_URL', plugin_dir_url( __FILE__ ) );

require_once CRUMBGATE_DIR . 'includes/class-crumbgate-services.php';
require_once CRUMBGATE_DIR . 'includes/class-crumbgate-settings.php';
require_once CRUMBGATE_DIR . 'includes/class-crumbgate-log.php';
require_once CRUMBGATE_DIR . 'includes/class-crumbgate-blocker.php';
require_once CRUMBGATE_DIR . 'includes/class-crumbgate-frontend.php';
require_once CRUMBGATE_DIR . 'includes/class-crumbgate-rest.php';
require_once CRUMBGATE_DIR . 'includes/class-crumbgate-shortcodes.php';
require_once CRUMBGATE_DIR . 'includes/class-crumbgate-privacy.php';
require_once CRUMBGATE_DIR . 'includes/class-crumbgate-scanner.php';
require_once CRUMBGATE_DIR . 'includes/functions.php';

if ( is_admin() ) {
	require_once CRUMBGATE_DIR . 'includes/class-crumbgate-admin.php';
	require_once CRUMBGATE_DIR . 'includes/class-crumbgate-admin-log.php';
}

register_activation_hook( __FILE__, array( 'Crumbgate_Log', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Crumbgate_Log', 'deactivate' ) );

add_action( 'plugins_loaded', 'crumbgate_boot' );

/**
 * Wire every component.
 */
function crumbgate_boot() {
	Crumbgate_Log::maybe_upgrade();
	Crumbgate_Frontend::init();
	Crumbgate_Blocker::init();
	Crumbgate_Rest::init();
	Crumbgate_Shortcodes::init();
	Crumbgate_Privacy::init();
	Crumbgate_Log::init();
	if ( is_admin() ) {
		Crumbgate_Admin::init();
		Crumbgate_Admin_Log::init();
	}
}
