<?php
/**
 * Integration tests run inside a real WordPress with WP-CLI:
 *   wp eval-file wp-content/plugins/crumbgate/tests/integration/test-crumbgate.php
 * Exits with status 1 on failure. Touches no saved settings (works on a copy).
 *
 * @package Crumbgate
 */

// phpcs:disable

$GLOBALS['crumbgate_fail'] = 0;
function crumbgate_t( $cond, $msg ) {
	echo ( $cond ? "  ok   " : "  FAIL " ) . $msg . "\n";
	if ( ! $cond ) {
		$GLOBALS['crumbgate_fail']++;
	}
}

echo "Settings sanitiser\n";
$s = Crumbgate_Settings::sanitize(
	array(
		'layout'         => 'evil',
		'colors'         => array( 'primary' => 'javascript:alert(1)', 'background' => '#FFF', 'text' => '#111111' ),
		'radius'         => 500,
		'policy_version' => '2<script>',
		'texts'          => array( 'it' => array( 'title' => '<b>Hi</b><script>x</script>', 'message' => '<a href="javascript:alert(1)" onclick="x">a</a><em>ok</em>' ) ),
		'languages'      => array( 'it', 'IT', 'xxx1', 'en' ),
		'block_known'    => '1',
		'block_embeds'   => '1',
		'gcm'            => array( 'enabled' => '1', 'mode' => 'basic' ),
		'services'       => array( 'ga4' => array( 'enabled' => '1', 'category' => 'nope' ), 'bogus' => array( 'enabled' => 1 ) ),
		'custom_services'=> array( array( 'name' => 'Widget <x>', 'src' => "widget.example.com\nab", 'cookies' => "wid | 1 year | id\n" ) ),
		'footer_selector'=> '.menu{}<script>',
	)
);
crumbgate_t( 'box-left' === $s['layout'], 'unknown layout falls back to default' );
crumbgate_t( '#4f46e5' === $s['colors']['primary'] && '#fff' === $s['colors']['background'], 'invalid colour rejected, valid kept' );
crumbgate_t( 40 === $s['radius'], 'radius clamped' );
crumbgate_t( '2script' === $s['policy_version'], 'policy version stripped to safe chars' );
crumbgate_t( false === strpos( $s['texts']['it']['title'], '<' ), 'line texts are plain text' );
crumbgate_t( false === strpos( $s['texts']['it']['message'], 'javascript:' ) && false === strpos( $s['texts']['it']['message'], 'onclick' ) && false !== strpos( $s['texts']['it']['message'], '<em>' ), 'rich texts keep safe tags only' );
crumbgate_t( array( 'it', 'en' ) === $s['languages'], 'languages deduplicated and validated' );
crumbgate_t( isset( $s['services']['ga4'] ) && 'statistics' === $s['services']['ga4']['category'] && ! isset( $s['services']['bogus'] ), 'service category validated, unknown service dropped' );
crumbgate_t( array( 'widget.example.com' ) === $s['custom_services'][0]['src'] && 'wid' === $s['custom_services'][0]['cookies'][0][0], 'custom service patterns and cookies parsed' );
crumbgate_t( false === strpos( $s['footer_selector'], '<' ), 'footer selector sanitised' );

echo "Prior blocking\n";
add_filter( 'pre_option_crumbgate_settings', function () use ( $s ) { return $s; } );
Crumbgate_Settings::flush();
Crumbgate_Blocker::reset();
$html = '<html><head><link rel="preconnect" href="https://connect.facebook.net"></head><body>'
	. '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>'
	. "<script>gtag('config', 'G-1');</script>"
	. '<script type="application/ld+json">{"x":"googletagmanager.com/gtag/js"}</script>'
	. '<script src="/wp-includes/js/jquery.js"></script>'
	. '<script data-crumbgate-skip src="https://connect.facebook.net/x.js"></script>'
	. '<script src="https://widget.example.com/w.js"></script>'
	. '<iframe width="640" height="360" src="https://www.youtube.com/embed/abc"></iframe>'
	. '<img src="https://www.facebook.com/tr?id=1&ev=PageView" alt="">'
	. '<script defer src="https://plausible.io/js/script.js"></script>'
	. '</body></html>';
$out = Crumbgate_Blocker::rewrite_html( $html );
crumbgate_t( false !== strpos( $out, 'type="text/plain" data-crumbgate-category="statistics" data-crumbgate-service="ga4" async data-crumbgate-src="https://www.googletagmanager.com/gtag/js?id=G-1"' ), 'external GA script neutralised' );
crumbgate_t( 1 === preg_match( '#<script type="text/plain"[^>]*data-crumbgate-service="ga4">gtag\(\'config\'#', $out ), 'inline gtag config neutralised' );
crumbgate_t( false !== strpos( $out, '<script type="application/ld+json">' ), 'JSON-LD untouched' );
crumbgate_t( false !== strpos( $out, '<script src="/wp-includes/js/jquery.js"></script>' ), 'first-party script untouched' );
crumbgate_t( false !== strpos( $out, '<script data-crumbgate-skip src="https://connect.facebook.net/x.js">' ), 'opt-out attribute respected' );
crumbgate_t( false !== strpos( $out, 'data-crumbgate-service="custom-' ) || false !== strpos( $out, 'data-crumbgate-service="widget' ), 'custom service pattern blocked' );
crumbgate_t( false !== strpos( $out, 'class="crumbgate-embed"' ) && false !== strpos( $out, 'aspect-ratio:640 / 360' ) && false !== strpos( $out, '<template class="crumbgate-embed__tpl"><iframe' ), 'YouTube iframe kept inert in a placeholder' );
crumbgate_t( 1 === preg_match( '#<img data-crumbgate-category="marketing" data-crumbgate-service="meta-pixel"[^>]*data-crumbgate-src="https://www.facebook.com/tr#', $out ) && false === strpos( $out, ' src="https://www.facebook.com/tr' ), 'pixel image loses src' );
crumbgate_t( false !== strpos( $out, 'data-crumbgate-href="https://connect.facebook.net"' ), 'preconnect to tracker host disabled' );
crumbgate_t( false !== strpos( $out, '<script defer src="https://plausible.io/js/script.js">' ), 'exempt service (Plausible) untouched' );
$s2                = $s;
$s2['gcm']['mode'] = 'advanced';
remove_all_filters( 'pre_option_crumbgate_settings' );
add_filter( 'pre_option_crumbgate_settings', function () use ( $s2 ) { return $s2; } );
Crumbgate_Settings::flush();
Crumbgate_Blocker::reset();
$out2 = Crumbgate_Blocker::rewrite_html( $html );
crumbgate_t( false !== strpos( $out2, '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1">' ), 'advanced Consent Mode lets Google tags load' );
crumbgate_t( false !== strpos( $out2, 'data-crumbgate-service="meta-pixel"' ), '...but still blocks non-Google trackers' );

echo "Consent log helpers\n";
crumbgate_t( '203.0.113.0' === Crumbgate_Log::anonymize_ip( '203.0.113.77' ), 'IPv4 last octet removed' );
crumbgate_t( '2001:db8:85a3::' === Crumbgate_Log::anonymize_ip( '2001:db8:85a3:8d3:1319:8a2e:370:7348' ), 'IPv6 last 80 bits removed' );
crumbgate_t( '' === Crumbgate_Log::anonymize_ip( 'not-an-ip' ), 'invalid IP rejected' );
$h = Crumbgate_Log::stored_ip( '203.0.113.77', array( 'log' => array( 'ip_mode' => 'hash' ) ) );
crumbgate_t( 0 === strpos( $h, 'h:' ) && false === strpos( $h, '203' ), 'keyed hash mode hides the IP' );
crumbgate_t( 'Chrome 131 / Windows / desktop' === Crumbgate_Log::reduce_ua( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36' ), 'UA reduced (Chrome/Windows)' );
crumbgate_t( 'Safari 17 / iOS / mobile' === Crumbgate_Log::reduce_ua( 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.1 Mobile/15E148 Safari/604.1' ), 'UA reduced (Safari/iOS)' );

echo "Renewal triggers\n";
$a = Crumbgate_Settings::config_hash( $s );
$b = $s;
$b['services']['meta-pixel'] = array( 'enabled' => true, 'category' => 'marketing' );
crumbgate_t( Crumbgate_Settings::config_hash( $b ) !== $a, 'adding a service changes the configuration hash' );
$c           = $s;
$c['colors'] = array( 'primary' => '#000000', 'background' => '#ffffff', 'text' => '#000000' );
crumbgate_t( Crumbgate_Settings::config_hash( $c ) === $a, 'changing colours does not ask visitors again' );

echo "Contrast\n";
crumbgate_t( abs( Crumbgate_Settings::contrast( '#000000', '#ffffff' ) - 21 ) < 0.01, 'black/white = 21:1' );
crumbgate_t( '#111111' === Crumbgate_Settings::on_color( '#3bc7c7' ) && '#ffffff' === Crumbgate_Settings::on_color( '#1a7d7d' ), 'button text colour picked by contrast' );
crumbgate_t( count( Crumbgate_Settings::contrast_warnings( array( 'colors' => array( 'primary' => '#eeeeee', 'background' => '#ffffff', 'text' => '#dddddd' ), 'button_style' => 'outline' ) ) ) === 2, 'low contrast produces warnings' );

echo "Cookie table\n";
$table = Crumbgate_Shortcodes::cookie_table( array() );
crumbgate_t( false !== strpos( $table, 'crumbgate_consent' ) && false !== strpos( $table, '<table>' ), 'table lists the consent cookie' );
crumbgate_t( false !== strpos( $table, '_ga' ), 'table lists cookies of enabled services' );

echo "Defaults per language\n";
crumbgate_t( 'Accetta tutto' === Crumbgate_Settings::default_texts( 'it' )['accept'] && 'Accept all' === Crumbgate_Settings::default_texts( 'en' )['accept'], 'Italian and English defaults' );
$it = Crumbgate_Settings::default_texts( 'it' );
crumbgate_t( $it['accept'] !== '' && $it['reject'] !== '' && false !== strpos( $it['message'], '{cookie_policy}' ) && false !== stripos( $it['message'], ' X ' ), 'default message links the policy and explains the X' );

remove_all_filters( 'pre_option_crumbgate_settings' );
Crumbgate_Settings::flush();
echo $GLOBALS['crumbgate_fail'] ? "\n{$GLOBALS['crumbgate_fail']} FAILED\n" : "\nALL PASSED\n";
if ( $GLOBALS['crumbgate_fail'] ) {
	exit( 1 );
}
