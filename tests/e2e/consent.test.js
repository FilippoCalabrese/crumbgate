// Crumbgate end-to-end tests (Playwright, no test runner needed).
//   BASE=https://example.test WP="/path/to/wp-cli-wrapper" node tests/e2e/consent.test.js
// Needs the fixture mu-plugin (tests/e2e/fixture-mu.php + fixture.html) on the site: see run.sh.
// Third-party requests are intercepted: recorded, then answered locally (nothing leaves the machine).
const { chromium } = require( 'playwright-core' );
const { execSync } = require( 'child_process' );

const BASE = process.env.BASE;
const WP = process.env.WP;
const EXE = process.env.CHROME;
const URL = BASE + '/?crumbgate_fixture=1';
const host = new globalThis.URL( BASE ).host;
let failures = 0;

function ok( cond, msg ) {
	console.log( ( cond ? '  ✔ ' : '  ✘ ' ) + msg );
	if ( ! cond ) failures++;
}
function wp( args ) {
	return execSync( WP + ' ' + args, { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } ).trim();
}
function sql( q ) {
	return wp( 'db query ' + JSON.stringify( q ) + ' --skip-column-names' );
}

async function ctx( browser ) {
	const c = await browser.newContext( { viewport: { width: 1280, height: 900 }, locale: 'it-IT', userAgent: 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 CrumbgateE2E' } );
	const third = [];
	await c.route( '**/*', ( route ) => {
		const u = new globalThis.URL( route.request().url() );
		if ( u.host === host ) return route.continue();
		third.push( u.href );
		const js = u.href.includes( 'googletagmanager' ) ? 'window.__gtagLoaded=true;' : u.href.includes( 'fbevents' ) ? 'window.__fbLoaded=true;' : '';
		return route.fulfill( { status: 200, contentType: route.request().resourceType() === 'script' ? 'application/javascript' : 'text/html', body: js } );
	} );
	const page = await c.newPage();
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( e.message ) );
	return { c, page, third, errors };
}

const banner = ( p ) => p.locator( '#crumbgate-root .cg-banner' );
async function waitLog( page ) {
	return page.waitForResponse( ( r ) => r.url().includes( 'crumbgate/v1/consent' ) && r.request().method() === 'POST', { timeout: 8000 } );
}
async function cookie( c ) {
	const k = ( await c.cookies() ).find( ( x ) => x.name === 'crumbgate_consent' );
	return k ? JSON.parse( decodeURIComponent( k.value ) ) : null;
}

( async () => {
	const browser = await chromium.launch( { executablePath: EXE, args: [ '--no-sandbox' ] } );
	const v0 = wp( 'eval "echo Crumbgate_Settings::get()[\'policy_version\'];"' );

	console.log( '1. First visit: nothing non-essential before consent' );
	let { c, page, third, errors } = await ctx( browser );
	await page.goto( URL, { waitUntil: 'networkidle' } );
	await banner( page ).waitFor( { state: 'visible' } );
	ok( await banner( page ).isVisible(), 'banner is shown' );
	ok( third.every( ( u ) => u.includes( 'plausible.io' ) ), 'no third-party request except the exempt Plausible (' + third.length + ')' );
	ok( ( await page.locator( 'script[data-crumbgate-service="ga4"][type="text/plain"]' ).count() ) >= 1, 'GA4 script rewritten to type=text/plain' );
	ok( ( await page.locator( 'img[data-crumbgate-service="meta-pixel"]:not([src])' ).count() ) === 1, 'Meta pixel <img> has no src' );
	ok( ( await page.locator( '.crumbgate-embed[data-crumbgate-service="youtube"]' ).count() ) === 1, 'YouTube iframe replaced by a placeholder' );
	ok( ! ( await page.evaluate( () => window.__manualStats ) ), 'manual data-consent-category script did not run' );
	const dl = await page.evaluate( () => JSON.stringify( window.dataLayer.filter( ( x ) => x[ 0 ] === 'consent' ) ) );
	ok( dl.includes( '"default"' ) && dl.includes( '"analytics_storage":"denied"' ) && dl.includes( '"ad_user_data":"denied"' ), 'Consent Mode v2 default = denied' );
	const sizes = await page.evaluate( () => {
		const r = document.querySelector( '#crumbgate-root' ).shadowRoot;
		const a = r.querySelector( '[data-act=accept]' ).getBoundingClientRect();
		const b = r.querySelector( '[data-act=reject]' ).getBoundingClientRect();
		const sa = getComputedStyle( r.querySelector( '[data-act=accept]' ) );
		const sb = getComputedStyle( r.querySelector( '[data-act=reject]' ) );
		return [ Math.round( a.width ), Math.round( b.width ), Math.round( a.height ), Math.round( b.height ), sa.backgroundColor === sb.backgroundColor, sa.color === sb.color ];
	} );
	ok( sizes[ 0 ] === sizes[ 1 ] && sizes[ 2 ] === sizes[ 3 ] && sizes[ 4 ] && sizes[ 5 ], 'Accept and Reject have equal size and style ' + JSON.stringify( sizes ) );

	console.log( '2. The X closes the banner = reject, and the choice is logged' );
	const logged = waitLog( page );
	await page.locator( '#crumbgate-root [data-act=close]' ).click();
	const res = await logged;
	ok( res.status() === 201, 'consent recorded (HTTP ' + res.status() + ')' );
	const ck = await cookie( c );
	ok( ck && ck.c.length === 0, 'cookie stores no optional category' );
	await page.waitForTimeout( 600 );
	ok( third.every( ( u ) => u.includes( 'plausible.io' ) ), 'still no third-party request after rejecting' );
	const row = sql( "SELECT action, source, ip, user_agent, policy_version, texts_hash, page_url FROM wp_crumbgate_log WHERE consent_id='" + ck.id + "'" ).split( '\t' );
	ok( row[ 0 ] === 'reject_all' && row[ 1 ] === 'banner', 'log row: reject_all from banner' );
	ok( /\.0$|::$/.test( row[ 2 ] ) || /^h:/.test( row[ 2 ] ), 'IP stored anonymised (' + row[ 2 ] + ')' );
	ok( row[ 3 ].includes( 'CrumbgateE2E' ), 'user agent stored' );
	ok( row[ 4 ] === v0 && row[ 5 ].length === 16, 'policy version and text snapshot recorded' );
	ok( ! row[ 6 ].includes( '?' ), 'page URL stored without query string (' + row[ 6 ] + ')' );
	ok( await page.locator( '#crumbgate-root .cg-fab' ).isVisible(), 'floating button appears after the choice' );
	ok( errors.length === 0, 'no JS errors ' + errors.join( ' | ' ) );
	await c.close();

	console.log( '3. Preferences: allow only statistics → GA unlocked live, Meta stays blocked' );
	( { c, page, third, errors } = await ctx( browser ) );
	await page.goto( URL, { waitUntil: 'networkidle' } );
	await page.locator( '#crumbgate-root [data-act=customize]' ).click();
	const dialog = page.locator( '#crumbgate-root .cg-prefs' );
	await dialog.waitFor( { state: 'visible' } );
	ok( await page.waitForFunction( () => document.querySelector( '#crumbgate-root' ).shadowRoot.activeElement?.id === 'cg-ptitle', null, { timeout: 3000 } ).then( () => true, () => false ), 'focus moves into the dialog' );
	const unchecked = await page.locator( '#crumbgate-root .cg-switch[data-cat][aria-checked="false"]' ).count();
	const all = await page.locator( '#crumbgate-root .cg-switch[data-cat]' ).count();
	ok( all > 0 && unchecked === all, 'no category is pre-ticked (' + all + ')' );
	for ( let i = 0; i < 40; i++ ) await page.keyboard.press( 'Tab' );
	ok( await page.evaluate( () => !! document.querySelector( '#crumbgate-root' ).shadowRoot.activeElement?.closest( '.cg-prefs' ) ), 'Tab stays trapped inside the dialog' );
	await page.locator( '#crumbgate-root #cg-sw-statistics' ).click();
	const l3 = waitLog( page );
	await page.locator( '#crumbgate-root [data-act=save]' ).click();
	await l3;
	await page.waitForFunction( () => window.__gtagLoaded === true, null, { timeout: 5000 } ).catch( () => {} );
	ok( await page.evaluate( () => window.__gtagLoaded === true ), 'gtag.js loaded without reload' );
	ok( await page.evaluate( () => window.__manualStats === true ), 'manual statistics script ran' );
	ok( ! third.some( ( u ) => u.includes( 'facebook' ) ), 'Meta Pixel not loaded' );
	ok( ! third.some( ( u ) => u.includes( 'youtube' ) ), 'YouTube not loaded' );
	const upd = await page.evaluate( () => JSON.stringify( window.dataLayer.filter( ( x ) => x[ 0 ] === 'consent' && x[ 1 ] === 'update' ).pop() ) );
	ok( upd.includes( '"analytics_storage":"granted"' ) && upd.includes( '"ad_storage":"denied"' ), 'Consent Mode update: analytics granted, ads denied' );
	ok( ( await cookie( c ) ).c.join() === 'statistics', 'cookie stores statistics only' );

	console.log( '4. Embed placeholder loads one service only' );
	const l4 = waitLog( page );
	await page.locator( '[data-crumbgate-load="youtube"]' ).click();
	await l4;
	await page.waitForTimeout( 500 );
	ok( ( await page.locator( 'iframe[src*="youtube"]' ).count() ) === 1, 'YouTube iframe restored' );
	ok( ( await page.locator( '.crumbgate-embed[data-crumbgate-service="google-maps"]' ).count() ) === 1, 'Google Maps still blocked' );
	ok( ( await cookie( c ) ).s.youtube === true, 'service-level consent stored' );

	console.log( '5. Renewal when the policy version changes' );
	wp( 'eval "\\$s=Crumbgate_Settings::get(); \\$s[\'policy_version\']=\'' + v0 + '-e2e\'; Crumbgate_Settings::save(\\$s);"' );
	third.length = 0;
	await page.goto( URL, { waitUntil: 'networkidle' } );
	await banner( page ).waitFor( { state: 'visible', timeout: 5000 } ).catch( () => {} );
	ok( await banner( page ).isVisible(), 'banner shown again after the version change' );
	ok( ! third.some( ( u ) => u.includes( 'googletagmanager' ) ), 'previous consent no longer unlocks GA' );
	const idBefore = ( await cookie( c ) ).id;
	const l5 = waitLog( page );
	await page.locator( '#crumbgate-root [data-act=accept]' ).click();
	await l5;
	await page.waitForTimeout( 500 );
	ok( third.some( ( u ) => u.includes( 'facebook' ) ) && ( await page.locator( 'img[data-crumbgate-service="meta-pixel"][src]' ).count() ) === 1, 'Accept all unlocks Meta Pixel (script + img)' );
	ok( ( await cookie( c ) ).id === idBefore, 'consent ID is kept across renewals' );
	wp( 'eval "\\$s=Crumbgate_Settings::get(); \\$s[\'policy_version\']=\'' + v0 + '\'; Crumbgate_Settings::save(\\$s);"' );

	console.log( '6. Withdrawal from the floating button' );
	await page.goto( URL, { waitUntil: 'networkidle' } );
	await page.locator( '#crumbgate-root' ).evaluate( () => 0 );
	// Version restored → consent is stale again; accept once more then withdraw.
	if ( await banner( page ).isVisible() ) {
		const l = waitLog( page );
		await page.locator( '#crumbgate-root [data-act=accept]' ).click();
		await l;
	}
	await page.locator( '#crumbgate-root .cg-fab' ).click();
	await page.locator( '#crumbgate-root .cg-prefs' ).waitFor( { state: 'visible' } );
	ok( ( await page.locator( '#crumbgate-root .cg-id code' ).textContent() ) === idBefore, 'preferences show the consent ID' );
	const l6 = waitLog( page );
	await page.locator( '#crumbgate-root .cg-prefs [data-act=reject]' ).click();
	await l6;
	const last = sql( "SELECT action, source FROM wp_crumbgate_log WHERE consent_id='" + idBefore + "' ORDER BY id DESC LIMIT 1" );
	ok( last === 'withdraw\tpreferences', 'withdrawal logged (' + last.replace( '\t', '/' ) + ')' );
	await c.close();

	console.log( '7. REST endpoint rejects abuse' );
	const api = await ( await browser.newContext() ).request;
	const bad1 = await api.post( BASE + '/wp-json/crumbgate/v1/consent', { data: { consent_id: '11111111-1111-4111-8111-111111111111', action: 'accept_all', source: 'banner', categories: [], v: '1', h: 'a' } } );
	ok( bad1.status() === 403, 'no nonce → 403 (' + bad1.status() + ')' );
	const n = ( await ( await api.get( BASE + '/wp-json/crumbgate/v1/nonce' ) ).json() ).nonce;
	const bad2 = await api.post( BASE + '/wp-json/crumbgate/v1/consent', { headers: { 'X-Crumbgate-Nonce': n }, data: { consent_id: '<script>', action: 'accept_all', source: 'banner', categories: [ '<b>' ], v: '1', h: 'a' } } );
	ok( bad2.status() === 400, 'invalid payload → 400' );
	const big = await api.post( BASE + '/wp-json/crumbgate/v1/consent', { headers: { 'X-Crumbgate-Nonce': n, 'Content-Type': 'application/json' }, data: JSON.stringify( { pad: 'x'.repeat( 9000 ) } ) } );
	ok( big.status() === 413, 'oversized body → 413 (' + big.status() + ')' );
	const cross = await api.post( BASE + '/wp-json/crumbgate/v1/consent', { headers: { 'X-Crumbgate-Nonce': n, Origin: 'https://evil.example' }, data: { consent_id: '11111111-1111-4111-8111-111111111111', action: 'accept_all', source: 'banner', categories: [], v: '1', h: 'a' } } );
	ok( cross.status() === 403, 'foreign Origin → 403' );

	await browser.close();
	console.log( failures ? '\n' + failures + ' FAILED' : '\nALL PASSED' );
	process.exit( failures ? 1 : 0 );
} )();
