# Crumbgate

**Cookie consent for WordPress that really blocks trackers before consent, keeps proof of every choice and speaks Google Consent Mode v2.** No SaaS, no account, no fees, no external requests.

Built for EU rules: GDPR, ePrivacy, the Italian DPA (Garante) cookie guidelines of 10 June 2021 and EDPB guidelines 03/2022 on deceptive design patterns.

| | |
|---|---|
| Prior blocking | Server-side rewrite of the page: tracker scripts become `type="text/plain"`, iframes become placeholders, pixels lose `src`, preconnects to trackers are disabled. Unlocked live after consent, no reload. Cache-friendly: same HTML for everyone. |
| Banner | Accept all / Reject all with identical style, X = reject, granular categories and services, nothing pre-ticked, no scroll consent, renewal after 6 months (configurable), on new policy versions and on new services. |
| Accessibility | WCAG 2.2 AA contrast check, keyboard, focus trap, Escape, ARIA, reduced motion, forced colours. Shadow DOM isolates the UI from theme CSS. |
| Proof of consent | Own table: consent ID (also in the cookie), UTC time, choices, action, source, policy version, configuration hash, snapshot of the exact text shown, page, anonymised/hashed IP, full/reduced user agent. Retention with daily purge, CSV export, per-ID export/erase, WordPress privacy exporter/eraser. |
| Integrations | Google Consent Mode v2 (basic/advanced), WP Consent API, dataLayer event, JS and PHP API. |
| Customisation | Live preview on your real home page, 4 presets, 5 layouts, logo, colours, fonts (theme, system or self-hosted woff2), radius, shadow, animation, texts per language (IT/EN defaults), 3-step wizard, scanner, JSON import/export. |
| Content | `[crumbgate_cookie_table]`, `[crumbgate_preferences]`, `[crumbgate_consent_id]`, two blocks, floating button, link injected into any footer menu by CSS selector. |
| Weight | ~8 KB gzipped vanilla JS, no dependencies. |

Not legal advice: have your cookie policy reviewed.

## Install

Download the zip from Releases (or `git clone` into `wp-content/plugins/crumbgate`), activate, follow the wizard.

## Develop

```bash
# Coding standards (WordPress + PHPCompatibilityWP 7.4+)
composer global require wp-coding-standards/wpcs:^3 phpcompatibility/phpcompatibility-wp
phpcs

# Integration tests inside a real WordPress (no saved settings are touched)
wp eval-file wp-content/plugins/crumbgate/tests/integration/test-crumbgate.php

# End-to-end tests (Playwright; third-party requests are intercepted locally)
WP_CONTENT=/path/to/wp-content WP="wp --path=/path/to/wp" BASE=https://site.test tests/e2e/run.sh

# Screenshots (banner, preferences, admin)
BASE=https://site.test OUT=shots AUTH=admin-cookies.json node tests/e2e/screenshots.js

# Translations
wp i18n make-pot . languages/crumbgate.pot --domain=crumbgate
wp i18n make-mo languages && wp i18n make-php languages

# Release zip (honours .distignore)
wp dist-archive .
```

## Architecture

| File | Role |
|---|---|
| `includes/class-crumbgate-services.php` | Library of known services: patterns, categories, cookies |
| `includes/class-crumbgate-settings.php` | Defaults, IT/EN texts, presets, sanitiser, contrast maths, config hash |
| `includes/class-crumbgate-blocker.php` | Output-buffer HTML rewrite (scripts, iframes, pixels, hints) |
| `includes/class-crumbgate-frontend.php` | Consent Mode defaults in `<head>`, assets, browser config |
| `includes/class-crumbgate-rest.php` | `GET /crumbgate/v1/nonce`, `POST /crumbgate/v1/consent` (nonce, origin, size, schema, rate limit) |
| `includes/class-crumbgate-log.php` | Log and snapshot tables, IP/UA handling, purge |
| `includes/class-crumbgate-privacy.php` | WordPress privacy exporter/eraser, policy text |
| `includes/class-crumbgate-scanner.php` | Server-side scan of public pages |
| `includes/class-crumbgate-admin*.php` | Settings with live preview, wizard, log browser |
| `assets/js/crumbgate.js` | Banner, preferences, unlocking, API |

## License

GPL-2.0-or-later. © Filippo Calabrese.
