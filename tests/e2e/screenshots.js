// Screenshots of the banner, the preferences panel, the admin screens (also used for wp.org assets).
//   BASE=https://site.test OUT=dir [AUTH=cookies.json] node tests/e2e/screenshots.js
// AUTH: JSON array of Playwright cookies for an administrator (optional; admin shots are skipped without it).
const { chromium } = require( 'playwright-core' );
const fs = require( 'fs' );
const path = require( 'path' );
const BASE = process.env.BASE;
const OUT = process.env.OUT || 'shots';
const EXE = process.env.CHROME;
const PATHS = ( process.env.PAGES || '/' ).split( ',' );

( async () => {
	fs.mkdirSync( OUT, { recursive: true } );
	const browser = await chromium.launch( { executablePath: EXE, args: [ '--no-sandbox', '--hide-scrollbars' ] } );
	const views = [
		{ tag: 'desktop', viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 },
		{ tag: 'mobile', viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true },
	];
	for ( const v of views ) {
		const ctx = await browser.newContext( { ...v, locale: 'it-IT' } );
		const page = await ctx.newPage();
		const errs = [];
		page.on( 'pageerror', ( e ) => errs.push( e.message ) );
		await page.goto( BASE + PATHS[ 0 ], { waitUntil: 'networkidle' } );
		await page.evaluate( () => document.fonts.ready );
		await page.locator( '#crumbgate-root .cg-banner' ).waitFor( { state: 'visible' } );
		await page.waitForTimeout( 700 );
		await page.screenshot( { path: path.join( OUT, `banner-${ v.tag }.png` ) } );
		await page.locator( '#crumbgate-root [data-act=customize]' ).click();
		await page.waitForTimeout( 600 );
		await page.screenshot( { path: path.join( OUT, `preferences-${ v.tag }.png` ) } );
		// Expand the first optional category to show services and cookies.
		await page.locator( '#crumbgate-root .cg-cat__toggle' ).first().click();
		await page.waitForTimeout( 400 );
		await page.screenshot( { path: path.join( OUT, `preferences-open-${ v.tag }.png` ) } );
		await page.keyboard.press( 'Escape' );
		await page.waitForTimeout( 400 );
		await page.locator( '#crumbgate-root [data-act=reject]' ).first().click();
		await page.waitForTimeout( 800 );
		await page.evaluate( () => window.scrollTo( 0, document.body.scrollHeight ) );
		await page.waitForTimeout( 900 );
		await page.screenshot( { path: path.join( OUT, `after-choice-${ v.tag }.png` ) } );
		console.log( v.tag, 'ok', errs.join( ' | ' ) );
		await ctx.close();
	}
	if ( process.env.AUTH ) {
		const cookies = JSON.parse( fs.readFileSync( process.env.AUTH, 'utf8' ) );
		const ctx = await browser.newContext( { viewport: { width: 1440, height: 1000 }, locale: 'it-IT' } );
		await ctx.addCookies( cookies );
		const page = await ctx.newPage();
		const shots = [
			[ 'admin-settings', '/wp-admin/admin.php?page=crumbgate#look' ],
			[ 'admin-services', '/wp-admin/admin.php?page=crumbgate#services' ],
			[ 'admin-content', '/wp-admin/admin.php?page=crumbgate#content' ],
			[ 'admin-log', '/wp-admin/admin.php?page=crumbgate-log' ],
			[ 'admin-wizard', '/wp-admin/admin.php?page=crumbgate&view=setup&step=1' ],
		];
		for ( const [ name, url ] of shots ) {
			await page.goto( BASE + url, { waitUntil: 'networkidle' } );
			await page.waitForTimeout( 2500 );
			await page.screenshot( { path: path.join( OUT, `${ name }.png` ) } );
		}
		// Detail of the latest record.
		const first = page.locator( '.cga-table tbody a' ).first();
		await page.goto( BASE + '/wp-admin/admin.php?page=crumbgate-log', { waitUntil: 'networkidle' } );
		if ( await first.count() ) {
			await first.click();
			await page.waitForLoadState( 'networkidle' );
			await page.screenshot( { path: path.join( OUT, 'admin-log-detail.png' ), fullPage: true } );
		}
		console.log( 'admin ok' );
		await ctx.close();
	}
	await browser.close();
} )();
