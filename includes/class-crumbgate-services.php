<?php
/**
 * Library of well-known services: what they load, which cookies they set, which category they belong to.
 *
 * Patterns are plain, case-insensitive substrings matched against the `src` of scripts/iframes/images
 * and against the body of inline scripts. Keep them specific: a too-generic pattern blocks too much.
 *
 * @package Crumbgate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Service library.
 */
class Crumbgate_Services {

	/**
	 * Built-in categories in display order.
	 *
	 * @return string[]
	 */
	public static function builtin_categories() {
		return array( 'necessary', 'preferences', 'statistics', 'marketing' );
	}

	/**
	 * Library of known services, filterable with `crumbgate_services_library`.
	 *
	 * Keys: name, provider, category, purpose, privacy, src (script/img src patterns), inline (inline
	 * script patterns), embed (iframe src patterns), cookies (list of [name, duration, purpose]),
	 * google (true = Google tag that honours Consent Mode), exempt (true = no consent needed).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function library() {
		$y     = __( '1 year', 'crumbgate' );
		$y2    = __( '2 years', 'crumbgate' );
		$m3    = __( '3 months', 'crumbgate' );
		$m6    = __( '6 months', 'crumbgate' );
		$d1    = __( '1 day', 'crumbgate' );
		$s     = __( 'Session', 'crumbgate' );
		$d30   = __( '30 days', 'crumbgate' );
		$m13   = __( '13 months', 'crumbgate' );
		$mi30  = __( '30 minutes', 'crumbgate' );
		$login = __( 'Session, or 14 days with “Remember me”', 'crumbgate' );

		$lib = array(
			'wordpress'   => array(
				'name'     => 'WordPress',
				'provider' => __( 'This website', 'crumbgate' ),
				'category' => 'necessary',
				'purpose'  => __( 'Technical cookies set by WordPress for logged-in users, comment authors and the login test.', 'crumbgate' ),
				'privacy'  => '',
				'src'      => array(),
				'inline'   => array(),
				'embed'    => array(),
				'cookies'  => array(
					array( 'wordpress_logged_in_*', $login, __( 'Keeps registered users logged in.', 'crumbgate' ) ),
					array( 'wordpress_sec_*', $login, __( 'Secures the login session.', 'crumbgate' ) ),
					array( 'wordpress_test_cookie', $s, __( 'Checks that the browser accepts cookies at login.', 'crumbgate' ) ),
					array( 'wp-settings-*', $y, __( 'Stores dashboard preferences of logged-in users.', 'crumbgate' ) ),
					array( 'wp-settings-time-*', $y, __( 'Stores dashboard preferences of logged-in users.', 'crumbgate' ) ),
					array( 'comment_author_*', $y, __( 'Remembers name and email of comment authors, only if they ask for it.', 'crumbgate' ) ),
				),
			),
			'ga4'         => array(
				'name'     => 'Google Analytics 4',
				'provider' => 'Google Ireland Ltd.',
				'category' => 'statistics',
				'purpose'  => __( 'Measures visits and how pages are used.', 'crumbgate' ),
				'privacy'  => 'https://policies.google.com/privacy',
				'src'      => array( 'googletagmanager.com/gtag/js', 'google-analytics.com/analytics.js', 'google-analytics.com/ga.js', 'google-analytics.com/g/collect' ),
				'inline'   => array( "gtag('config'", 'gtag("config"', "ga('create'", 'GoogleAnalyticsObject' ),
				'embed'    => array(),
				'google'   => true,
				'cookies'  => array(
					array( '_ga', $y2, __( 'Distinguishes visitors.', 'crumbgate' ) ),
					array( '_ga_*', $y2, __( 'Keeps the session state.', 'crumbgate' ) ),
				),
			),
			'gtm'         => array(
				'name'     => 'Google Tag Manager',
				'provider' => 'Google Ireland Ltd.',
				'category' => 'statistics',
				'purpose'  => __( 'Loads other tags. The tags it fires must be declared as their own services.', 'crumbgate' ),
				'privacy'  => 'https://policies.google.com/privacy',
				'src'      => array( 'googletagmanager.com/gtm.js', 'googletagmanager.com/ns.html' ),
				'inline'   => array( 'googletagmanager.com/gtm.js', "'gtm.start'", '"gtm.start"' ),
				'embed'    => array( 'googletagmanager.com/ns.html' ),
				'google'   => true,
				'cookies'  => array(),
			),
			'google-ads'  => array(
				'name'     => 'Google Ads',
				'provider' => 'Google Ireland Ltd.',
				'category' => 'marketing',
				'purpose'  => __( 'Measures conversions from ads and builds remarketing audiences.', 'crumbgate' ),
				'privacy'  => 'https://policies.google.com/privacy',
				'src'      => array( 'googleadservices.com', 'googlesyndication.com', 'doubleclick.net' ),
				'inline'   => array( "gtag('config', 'AW-", 'gtag("config", "AW-' ),
				'embed'    => array( 'doubleclick.net' ),
				'google'   => true,
				'cookies'  => array(
					array( '_gcl_au', $m3, __( 'Stores ad click information for conversions.', 'crumbgate' ) ),
					array( 'IDE', $y, __( 'Ad personalisation (doubleclick.net).', 'crumbgate' ) ),
				),
			),
			'meta-pixel'  => array(
				'name'     => 'Meta Pixel',
				'provider' => 'Meta Platforms Ireland Ltd.',
				'category' => 'marketing',
				'purpose'  => __( 'Measures ad conversions and builds audiences on Facebook and Instagram.', 'crumbgate' ),
				'privacy'  => 'https://www.facebook.com/privacy/policy/',
				'src'      => array( 'connect.facebook.net', 'facebook.com/tr' ),
				'inline'   => array( 'fbq(', 'connect.facebook.net' ),
				'embed'    => array(),
				'cookies'  => array(
					array( '_fbp', $m3, __( 'Identifies browsers for ad delivery and measurement.', 'crumbgate' ) ),
					array( 'fr', $m3, __( 'Ad delivery and measurement (facebook.com).', 'crumbgate' ) ),
				),
			),
			'linkedin'    => array(
				'name'     => 'LinkedIn Insight Tag',
				'provider' => 'LinkedIn Ireland Unlimited Company',
				'category' => 'marketing',
				'purpose'  => __( 'Measures conversions from LinkedIn campaigns and enables retargeting.', 'crumbgate' ),
				'privacy'  => 'https://www.linkedin.com/legal/privacy-policy',
				'src'      => array( 'snap.licdn.com', 'px.ads.linkedin.com' ),
				'inline'   => array( '_linkedin_partner_id', '_linkedin_data_partner_ids' ),
				'embed'    => array(),
				'cookies'  => array(
					array( 'li_sugr', $m3, __( 'Browser identifier.', 'crumbgate' ) ),
					array( 'bcookie', $y, __( 'Browser identifier (linkedin.com).', 'crumbgate' ) ),
					array( 'lidc', $d1, __( 'Routing (linkedin.com).', 'crumbgate' ) ),
					array( 'UserMatchHistory', $d30, __( 'Ad syncing (linkedin.com).', 'crumbgate' ) ),
				),
			),
			'tiktok'      => array(
				'name'     => 'TikTok Pixel',
				'provider' => 'TikTok Technology Ltd.',
				'category' => 'marketing',
				'purpose'  => __( 'Measures conversions from TikTok ads and builds audiences.', 'crumbgate' ),
				'privacy'  => 'https://www.tiktok.com/legal/privacy-policy-eea',
				'src'      => array( 'analytics.tiktok.com' ),
				'inline'   => array( 'ttq.load', 'analytics.tiktok.com' ),
				'embed'    => array(),
				'cookies'  => array(
					array( '_ttp', $m13, __( 'Identifies browsers for ad measurement.', 'crumbgate' ) ),
				),
			),
			'hotjar'      => array(
				'name'     => 'Hotjar',
				'provider' => 'Hotjar Ltd.',
				'category' => 'statistics',
				'purpose'  => __( 'Heatmaps and session recordings of how the site is used.', 'crumbgate' ),
				'privacy'  => 'https://www.hotjar.com/legal/policies/privacy/',
				'src'      => array( 'static.hotjar.com', 'script.hotjar.com' ),
				'inline'   => array( 'static.hotjar.com', '_hjSettings' ),
				'embed'    => array(),
				'cookies'  => array(
					array( '_hjSessionUser_*', $y, __( 'Unique visitor identifier.', 'crumbgate' ) ),
					array( '_hjSession_*', $mi30, __( 'Current session data.', 'crumbgate' ) ),
				),
			),
			'clarity'     => array(
				'name'     => 'Microsoft Clarity',
				'provider' => 'Microsoft Ireland Operations Ltd.',
				'category' => 'statistics',
				'purpose'  => __( 'Heatmaps and session recordings of how the site is used.', 'crumbgate' ),
				'privacy'  => 'https://privacy.microsoft.com/privacystatement',
				'src'      => array( 'clarity.ms' ),
				'inline'   => array( 'clarity.ms/tag', '"clarity"', "'clarity'" ),
				'embed'    => array(),
				'cookies'  => array(
					array( '_clck', $y, __( 'Visitor identifier.', 'crumbgate' ) ),
					array( '_clsk', $d1, __( 'Links page views into a session.', 'crumbgate' ) ),
					array( 'MUID', $y, __( 'Microsoft user identifier (clarity.ms).', 'crumbgate' ) ),
				),
			),
			'matomo'      => array(
				'name'     => 'Matomo',
				'provider' => __( 'This website (self-hosted)', 'crumbgate' ),
				'category' => 'statistics',
				'purpose'  => __( 'Measures visits. Can be exempt from consent only when configured cookieless, anonymised and not shared: in that case mark it exempt.', 'crumbgate' ),
				'privacy'  => 'https://matomo.org/privacy-policy/',
				'src'      => array( 'matomo.js', 'piwik.js', 'matomo.cloud' ),
				'inline'   => array( '_paq.push', 'var _paq' ),
				'embed'    => array(),
				'cookies'  => array(
					array( '_pk_id.*', $m13, __( 'Visitor identifier.', 'crumbgate' ) ),
					array( '_pk_ses.*', $mi30, __( 'Session.', 'crumbgate' ) ),
				),
			),
			'plausible'   => array(
				'name'     => 'Plausible Analytics',
				'provider' => 'Plausible Insights OÜ',
				'category' => 'necessary',
				'exempt'   => true,
				'purpose'  => __( 'Cookieless, aggregated statistics with no personal data: exempt from consent.', 'crumbgate' ),
				'privacy'  => 'https://plausible.io/privacy',
				'src'      => array( 'plausible.io/js/' ),
				'inline'   => array(),
				'embed'    => array(),
				'cookies'  => array(),
			),
			'youtube'     => array(
				'name'     => 'YouTube',
				'provider' => 'Google Ireland Ltd.',
				'category' => 'marketing',
				'purpose'  => __( 'Embedded videos. YouTube may set cookies and track viewing.', 'crumbgate' ),
				'privacy'  => 'https://policies.google.com/privacy',
				'src'      => array( 'youtube.com/iframe_api', 'youtube.com/player_api' ),
				'inline'   => array(),
				'embed'    => array( 'youtube.com/embed', 'youtube-nocookie.com/embed', 'youtube.com/watch', 'youtu.be/' ),
				'cookies'  => array(
					array( 'VISITOR_INFO1_LIVE', $m6, __( 'Estimates bandwidth and tracks viewing (youtube.com).', 'crumbgate' ) ),
					array( 'YSC', $s, __( 'Counts video views (youtube.com).', 'crumbgate' ) ),
				),
			),
			'vimeo'       => array(
				'name'     => 'Vimeo',
				'provider' => 'Vimeo.com, Inc.',
				'category' => 'marketing',
				'purpose'  => __( 'Embedded videos.', 'crumbgate' ),
				'privacy'  => 'https://vimeo.com/privacy',
				'src'      => array( 'player.vimeo.com/api' ),
				'inline'   => array(),
				'embed'    => array( 'player.vimeo.com/video', 'vimeo.com/' ),
				'cookies'  => array(
					array( 'vuid', $y2, __( 'Video analytics (vimeo.com).', 'crumbgate' ) ),
				),
			),
			'google-maps' => array(
				'name'     => 'Google Maps',
				'provider' => 'Google Ireland Ltd.',
				'category' => 'preferences',
				'purpose'  => __( 'Embedded maps. Google may set cookies and see your IP address.', 'crumbgate' ),
				'privacy'  => 'https://policies.google.com/privacy',
				'src'      => array( 'maps.googleapis.com/maps/api/js', 'maps.google.com/maps/api/js' ),
				'inline'   => array(),
				'embed'    => array( 'google.com/maps/embed', 'maps.google.com/maps', 'google.com/maps?' ),
				'cookies'  => array(
					array( 'NID', $m6, __( 'Stores preferences (google.com).', 'crumbgate' ) ),
				),
			),
			'recaptcha'   => array(
				'name'     => 'Google reCAPTCHA',
				'provider' => 'Google Ireland Ltd.',
				'category' => 'preferences',
				'purpose'  => __( 'Protects forms from spam. Forms using it may not work until it is allowed.', 'crumbgate' ),
				'privacy'  => 'https://policies.google.com/privacy',
				'src'      => array( 'google.com/recaptcha', 'recaptcha/releases/', 'recaptcha.net/recaptcha' ),
				'inline'   => array(),
				'embed'    => array( 'google.com/recaptcha' ),
				'cookies'  => array(
					array( '_GRECAPTCHA', $m6, __( 'Risk analysis.', 'crumbgate' ) ),
				),
			),
		);

		/**
		 * Filter the built-in service library. Add your own entries with the same keys.
		 *
		 * @param array $lib Library.
		 */
		$lib = apply_filters( 'crumbgate_services_library', $lib );
		foreach ( $lib as $id => $svc ) {
			$lib[ $id ] = self::normalize( $svc );
		}
		return $lib;
	}

	/**
	 * Fill missing keys.
	 *
	 * @param array $svc Service.
	 * @return array
	 */
	public static function normalize( $svc ) {
		return wp_parse_args(
			(array) $svc,
			array(
				'name'     => '',
				'provider' => '',
				'category' => 'marketing',
				'purpose'  => '',
				'privacy'  => '',
				'src'      => array(),
				'inline'   => array(),
				'embed'    => array(),
				'cookies'  => array(),
				'google'   => false,
				'exempt'   => false,
				'custom'   => false,
			)
		);
	}

	/**
	 * Services the site actually uses: enabled library entries (with category override) + custom services.
	 *
	 * @param array|null $settings Settings (defaults to the saved ones).
	 * @return array<string, array<string, mixed>>
	 */
	public static function active( $settings = null ) {
		$settings = $settings ? $settings : Crumbgate_Settings::get();
		$lib      = self::library();
		$out      = array();
		foreach ( (array) $settings['services'] as $id => $conf ) {
			if ( empty( $conf['enabled'] ) || ! isset( $lib[ $id ] ) ) {
				continue;
			}
			$svc = $lib[ $id ];
			if ( ! empty( $conf['category'] ) && empty( $svc['exempt'] ) ) {
				$svc['category'] = $conf['category'];
			}
			$out[ $id ] = $svc;
		}
		foreach ( (array) $settings['custom_services'] as $svc ) {
			if ( empty( $svc['id'] ) ) {
				continue;
			}
			$svc['custom']     = true;
			$out[ $svc['id'] ] = self::normalize( $svc );
		}
		return $out;
	}

	/**
	 * Services used for blocking: active ones plus, if enabled, every known library service
	 * (so a tracker added by a theme or another plugin is blocked even before it is configured).
	 *
	 * @param array|null $settings Settings.
	 * @return array<string, array<string, mixed>>
	 */
	public static function blocking( $settings = null ) {
		$settings = $settings ? $settings : Crumbgate_Settings::get();
		$active   = self::active( $settings );
		if ( empty( $settings['block_known'] ) ) {
			return $active;
		}
		return $active + self::library();
	}
}
