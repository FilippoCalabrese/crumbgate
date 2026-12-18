=== Crumbgate – Cookie Consent & Prior Blocking ===
Contributors: filippocalabrese
Tags: cookie consent, gdpr, cookie banner, consent mode, privacy
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

GDPR cookie banner that really blocks trackers before consent, logs proof of every choice and supports Google Consent Mode v2. No SaaS, no fees.

== Description ==

Crumbgate is a cookie consent plugin built for European rules (GDPR, ePrivacy, the Italian DPA cookie guidelines of 10 June 2021 and EDPB guidelines 03/2022 on deceptive design patterns) that runs entirely on your own site: no account, no external requests, no monthly fee.

**Real prior blocking.** Before the page leaves your server, Crumbgate rewrites it: scripts of known trackers become inert (`type="text/plain"`), YouTube/Vimeo/Maps iframes become a friendly placeholder, tracking pixels lose their address and resource hints to tracker hosts are disabled. Nothing non-essential runs before consent. When the visitor agrees, everything is unlocked instantly, without reloading. The rewritten page is identical for every visitor, so page caches keep working.

**A banner that follows the rules.**

* “Accept all” and “Reject all” always have the same size and style.
* The X closes the banner and means “continue without accepting”.
* Granular preferences per category and per service, nothing pre-ticked, no consent by scrolling.
* Preferences can be reopened at any time: floating button, shortcode, block or a link added to your footer menu without editing the theme.
* The request is shown again after 6 months (configurable), when you publish a new policy version or when you add services or categories.
* Accessible: WCAG 2.2 AA colours with an automatic contrast check, full keyboard support, focus trap and Escape in the preferences dialog, ARIA roles, reduced-motion support. The banner lives in a Shadow DOM, so your theme's CSS cannot break it.

**Proof of consent (art. 7(1) GDPR).** Every choice is stored in a dedicated table: random consent ID (also kept in the visitor's cookie), UTC timestamp, choices per category and service, action (accept all, reject all, custom, withdraw), source (banner, preferences, embed placeholder), policy version and configuration fingerprint, a snapshot of the exact text the visitor saw, page, IP address (anonymised, keyed hash or none) and user agent (full, reduced or none). Records are deleted automatically after the retention period you choose. Browse, filter and export the log to CSV, open a record to see what the visitor was shown, export or delete everything for a consent ID. Registered users are covered by WordPress' own export and erase personal data tools.

**Google Consent Mode v2.** Default “denied” for every storage type before any Google tag, update on every choice (ad_storage, ad_user_data, ad_personalization, analytics_storage, functionality_storage, personalization_storage), basic or advanced mode, ads data redaction and URL passthrough. Crumbgate also talks to the WP Consent API, so compatible plugins read the visitor's choice.

**Library of services** with their cookies: Google Analytics 4, Google Tag Manager, Google Ads, Meta Pixel, LinkedIn Insight Tag, TikTok Pixel, Hotjar, Microsoft Clarity, Matomo, Plausible (exempt), YouTube, Vimeo, Google Maps, reCAPTCHA and WordPress' own cookies. Add your own services with script, inline-code and iframe patterns, and your own categories.

**Make it yours, safely.** Settings with a live preview on your real home page, four ready-made styles, five layouts (box left/right, bar top/bottom, centre window), your logo, colours with contrast warnings, button style, corner radius, shadow, animation, your theme's font, a system font or a self-hosted .woff2 (never Google Fonts). Editable texts per language with Italian and English defaults written to the guidelines; the banner speaks the page language (works with WPML and Polylang). Three-step setup wizard, site scanner, JSON import/export and one-click reset.

**Automatic cookie table.** `[crumbgate_cookie_table]` (or the “Cookie table” block) lists categories, services and cookies, always in sync with your settings. `[crumbgate_preferences]` and the “Cookie preferences link” block reopen the preferences. `[crumbgate_consent_id]` shows visitors their consent ID.

**Light.** Vanilla JavaScript, about 8 KB gzipped, no dependencies, no third-party requests, no phone-home.

Crumbgate gives you the tools; it is not legal advice. Have your cookie policy reviewed by your privacy advisor.

= For developers =

Block your own code by hand:

`<script type="text/plain" data-consent-category="statistics">…</script>`
`<script type="text/plain" data-consent-category="marketing" data-src="https://example.com/pixel.js"></script>`
`<iframe data-consent-category="marketing" data-src="https://example.com/embed"></iframe>`

JavaScript: `Crumbgate.has('statistics')`, `Crumbgate.open()`, `Crumbgate.getConsent()`, `Crumbgate.onChange(fn)`, `document.addEventListener('crumbgate:consent', fn)`; a `crumbgate_consent` event is also pushed to the dataLayer.

PHP: `crumbgate_has_consent( 'marketing' )`, `crumbgate_get_consent()`, `crumbgate_script( 'statistics', $html )`.

Filters: `crumbgate_services_library`, `crumbgate_block_request`, `crumbgate_block_script`, `crumbgate_block_iframe`, `crumbgate_frontend_config`, `crumbgate_log_record`, `crumbgate_rate_limit`, `crumbgate_scan_urls`. Action: `crumbgate_consent_logged`.

Opt an element out of blocking with `data-crumbgate-skip`.

== Installation ==

1. Install and activate the plugin.
2. The setup wizard opens: pick a style, choose your cookie and privacy policy pages, scan your site and switch on the services you use.
3. Put `[crumbgate_cookie_table]` in your cookie policy. Done.

== Frequently Asked Questions ==

= Do I need a banner at all? =

Not if your site only uses technical cookies. In automatic mode (the default) Crumbgate stays silent until a service that needs consent is configured or a known tracker is found on a page. You can force it with “Always”.

= Does it work with page caching? =

Yes. The HTML is rewritten the same way for every visitor; the visitor's choice is read in the browser. The consent endpoint gets a fresh security token on demand, so cached pages never break logging.

= Will it break my page builder? =

The rewrite is skipped in the editors of Elementor, Beaver Builder, Divi, Brizy, Oxygen, Bricks, Thrive and Visual Composer, in the admin, REST, AJAX, feeds and cron.

= Where is the consent stored? =

In a first-party cookie (`crumbgate_consent`) on the visitor's browser and, as proof, in the `wp_crumbgate_log` table on your server. Nothing is sent anywhere else.

= What happens to the log when I delete the plugin? =

It is kept, because it is legal evidence. Switch on “Delete settings and the consent log when the plugin is deleted” first if you really want it gone.

= Is this legal advice? =

No. Crumbgate implements the technical requirements of the guidelines; your policies and the services you declare are your responsibility.

== Screenshots ==

1. Banner, box layout, on desktop.
2. Preferences with categories, services and cookies.
3. Mobile bottom sheet.
4. Settings with live preview.
5. Consent log with filters and statistics.
6. A consent record with the exact text the visitor saw.

== Changelog ==

= 1.0.1 =
* Tested with WordPress 7.2.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.1 =
Compatibility update for WordPress 7.2. No functional changes.

= 1.0.0 =
First release.
