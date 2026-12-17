#!/usr/bin/env bash
# Run the Crumbgate e2e suite against a WordPress site where the plugin is active.
#   WP_CONTENT=/path/to/wp-content WP="/path/to/bin/wp" BASE=https://site.test tests/e2e/run.sh
# The fixture mu-plugin is installed for the run and always removed afterwards.
set -u
HERE="$(cd "$(dirname "$0")" && pwd)"
: "${WP_CONTENT:?set WP_CONTENT}" "${WP:?set WP}" "${BASE:?set BASE}"
CHROME="${CHROME:-$(ls -d /home/*/.cache/ms-playwright/chromium_headless_shell-*/chrome-headless-shell-linux64/chrome-headless-shell 2>/dev/null | head -1)}"
mkdir -p "$WP_CONTENT/mu-plugins"
cp "$HERE/fixture-mu.php" "$WP_CONTENT/mu-plugins/crumbgate-fixture.php"
cp "$HERE/fixture.html" "$WP_CONTENT/mu-plugins/crumbgate-fixture.html"
trap 'rm -f "$WP_CONTENT/mu-plugins/crumbgate-fixture.php" "$WP_CONTENT/mu-plugins/crumbgate-fixture.html"; rmdir "$WP_CONTENT/mu-plugins" 2>/dev/null' EXIT
# Reset the per-IP rate limit so repeated runs do not hit HTTP 429.
$WP eval 'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE \"%crumbgate_rl_%\"" );' >/dev/null
CHROME="$CHROME" WP="$WP" BASE="$BASE" node "$HERE/consent.test.js"
