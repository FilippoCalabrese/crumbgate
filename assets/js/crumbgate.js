/*!
 * Crumbgate – cookie consent & prior blocking. GPL-2.0-or-later.
 * No dependencies, no third-party requests. The page HTML is the same for every visitor; this script
 * reads the stored choice and unlocks what the visitor allowed.
 */
( function ( w, d ) {
	'use strict';

	var C = w.crumbgateConfig;
	if ( ! C ) {
		return;
	}
	var T = C.texts;
	var CATS = C.categories;
	var state = null; // { id, v, h, t, c: [], s: {} }
	var listeners = [];
	var host, root, bannerEl, prefsEl, fabEl, lastFocus;
	var unlocked = {};

	/* ---------- helpers ---------- */

	function el( tag, attrs, kids ) {
		var e = d.createElement( tag );
		var k;
		for ( k in attrs || {} ) {
			if ( attrs[ k ] === null || attrs[ k ] === undefined || attrs[ k ] === false ) {
				continue;
			}
			if ( k === 'html' ) {
				e.innerHTML = attrs[ k ]; // Server-sanitised (wp_kses) texts only.
			} else if ( k === 'text' ) {
				e.textContent = attrs[ k ];
			} else if ( k.indexOf( 'on' ) === 0 ) {
				e.addEventListener( k.slice( 2 ), attrs[ k ] );
			} else {
				e.setAttribute( k, attrs[ k ] === true ? '' : attrs[ k ] );
			}
		}
		( kids || [] ).forEach( function ( c ) {
			if ( c ) {
				e.appendChild( typeof c === 'string' ? d.createTextNode( c ) : c );
			}
		} );
		return e;
	}

	function uuid() {
		if ( w.crypto && w.crypto.randomUUID ) {
			return w.crypto.randomUUID();
		}
		var b = new Uint8Array( 16 );
		w.crypto.getRandomValues( b );
		b[ 6 ] = ( b[ 6 ] & 15 ) | 64;
		b[ 8 ] = ( b[ 8 ] & 63 ) | 128;
		var h = Array.prototype.map.call( b, function ( x ) {
			return ( x + 256 ).toString( 16 ).slice( 1 );
		} ).join( '' );
		return h.slice( 0, 8 ) + '-' + h.slice( 8, 12 ) + '-' + h.slice( 12, 16 ) + '-' + h.slice( 16, 20 ) + '-' + h.slice( 20 );
	}

	function optional() {
		return CATS.filter( function ( c ) {
			return ! c.required;
		} ).map( function ( c ) {
			return c.id;
		} );
	}

	function catOf( svc ) {
		var found = null;
		CATS.forEach( function ( c ) {
			c.services.forEach( function ( s ) {
				if ( s.id === svc ) {
					found = c.id;
				}
			} );
		} );
		return found;
	}

	/* ---------- storage ---------- */

	function read() {
		var m = d.cookie.match( new RegExp( '(?:^|; )' + C.cookie + '=([^;]*)' ) );
		if ( ! m ) {
			return null;
		}
		try {
			var x = JSON.parse( decodeURIComponent( m[ 1 ] ) );
			if ( ! x || ! x.id ) {
				return null;
			}
			x.c = x.c || [];
			x.s = x.s || {};
			x.stale = x.v !== C.v || x.h !== C.h || Date.now() / 1e3 - x.t > C.renew * 2629746;
			return x;
		} catch ( e ) {
			return null;
		}
	}

	function write( x ) {
		var v = encodeURIComponent( JSON.stringify( { id: x.id, v: x.v, h: x.h, t: x.t, c: x.c, s: x.s } ) );
		var secure = location.protocol === 'https:' ? '; Secure' : '';
		d.cookie = C.cookie + '=' + v + '; Max-Age=' + Math.round( C.renew * 2629746 ) + '; Path=/; SameSite=Lax' + secure;
	}

	/* ---------- public queries ---------- */

	function hasCat( cat ) {
		if ( cat === 'necessary' ) {
			return true;
		}
		return !! ( state && ! state.stale && state.c.indexOf( cat ) > -1 );
	}

	function has( cat, svc ) {
		if ( cat === 'necessary' ) {
			return true;
		}
		if ( ! state || state.stale ) {
			return false;
		}
		if ( svc && Object.prototype.hasOwnProperty.call( state.s, svc ) ) {
			return !! state.s[ svc ];
		}
		return hasCat( cat );
	}

	/* ---------- unlocking ---------- */

	function attrCat( e ) {
		return e.getAttribute( 'data-crumbgate-category' ) || e.getAttribute( 'data-consent-category' );
	}

	function attrSvc( e ) {
		return e.getAttribute( 'data-crumbgate-service' ) || e.getAttribute( 'data-consent-service' ) || '';
	}

	function runScript( old ) {
		return new Promise( function ( done ) {
			var s = d.createElement( 'script' );
			var src = old.getAttribute( 'data-crumbgate-src' ) || old.getAttribute( 'data-src' );
			Array.prototype.forEach.call( old.attributes, function ( a ) {
				if ( [ 'type', 'data-crumbgate-src', 'data-src', 'data-crumbgate-type', 'data-crumbgate-category', 'data-consent-category' ].indexOf( a.name ) < 0 ) {
					s.setAttribute( a.name, a.value );
				}
			} );
			var type = old.getAttribute( 'data-crumbgate-type' );
			if ( type ) {
				s.type = type;
			}
			s.setAttribute( 'data-crumbgate-unlocked', '' );
			if ( src ) {
				s.async = old.hasAttribute( 'async' );
				s.src = src;
				s.onload = s.onerror = function () {
					done();
				};
			} else {
				s.text = old.text;
			}
			old.parentNode.replaceChild( s, old );
			if ( ! src || s.async ) {
				done();
			}
		} );
	}

	function unlock() {
		var queue = [];
		d.querySelectorAll( 'script[type="text/plain"][data-crumbgate-category],script[type="text/plain"][data-consent-category]' ).forEach( function ( e ) {
			if ( has( attrCat( e ), attrSvc( e ) ) ) {
				queue.push( e );
			}
		} );
		// Run in document order; external scripts finish loading before the next one runs.
		queue.reduce( function ( p, e ) {
			return p.then( function () {
				return runScript( e );
			} );
		}, Promise.resolve() );

		d.querySelectorAll( '.crumbgate-embed' ).forEach( function ( box ) {
			if ( has( attrCat( box ), attrSvc( box ) ) ) {
				var tpl = box.querySelector( 'template' );
				if ( tpl ) {
					box.parentNode.replaceChild( tpl.content.cloneNode( true ), box );
				}
			}
		} );
		d.querySelectorAll( '[data-crumbgate-src]:not(script),[data-crumbgate-href]' ).forEach( function ( e ) {
			if ( has( attrCat( e ), attrSvc( e ) ) ) {
				if ( e.hasAttribute( 'data-crumbgate-href' ) ) {
					e.setAttribute( 'href', e.getAttribute( 'data-crumbgate-href' ) );
					e.removeAttribute( 'data-crumbgate-href' );
				} else {
					e.setAttribute( 'src', e.getAttribute( 'data-crumbgate-src' ) );
					e.removeAttribute( 'data-crumbgate-src' );
				}
			}
		} );
		// Manual API: <iframe data-consent-category="marketing" data-src="..."></iframe>.
		d.querySelectorAll( 'iframe[data-src][data-consent-category],img[data-src][data-consent-category]' ).forEach( function ( e ) {
			if ( has( attrCat( e ), attrSvc( e ) ) ) {
				e.src = e.getAttribute( 'data-src' );
				e.removeAttribute( 'data-src' );
			}
		} );
		CATS.forEach( function ( c ) {
			if ( hasCat( c.id ) ) {
				unlocked[ c.id ] = true;
			}
		} );
	}

	/* ---------- integrations ---------- */

	function signal() {
		var g = function ( c ) {
			return hasCat( c ) ? 'granted' : 'denied';
		};
		if ( C.gcm && typeof w.gtag === 'function' ) {
			w.gtag( 'consent', 'update', {
				analytics_storage: g( 'statistics' ),
				ad_storage: g( 'marketing' ),
				ad_user_data: g( 'marketing' ),
				ad_personalization: g( 'marketing' ),
				functionality_storage: g( 'preferences' ),
				personalization_storage: g( 'preferences' ),
			} );
		}
		if ( C.wpca && typeof w.wp_set_consent === 'function' ) {
			w.wp_consent_type = 'optin';
			var map = { functional: 'necessary', preferences: 'preferences', statistics: 'statistics', 'statistics-anonymous': 'statistics', marketing: 'marketing' };
			Object.keys( map ).forEach( function ( k ) {
				w.wp_set_consent( k, hasCat( map[ k ] ) ? 'allow' : 'deny' );
			} );
		}
		w.dataLayer = w.dataLayer || [];
		w.dataLayer.push( { event: 'crumbgate_consent', crumbgate_categories: state ? state.c.slice() : [] } );
		var detail = api.getConsent();
		d.dispatchEvent( new CustomEvent( 'crumbgate:consent', { detail: detail } ) );
		listeners.forEach( function ( fn ) {
			try {
				fn( detail );
			} catch ( e ) {}
		} );
		d.querySelectorAll( '[data-crumbgate-consent-id]' ).forEach( function ( e ) {
			e.textContent = state ? state.id : '–';
		} );
	}

	function nonce() {
		var h = C.rest.wp ? { 'X-WP-Nonce': C.rest.wp } : {};
		return fetch( C.rest.nonce, { credentials: 'same-origin', cache: 'no-store', headers: h } ).then( function ( r ) {
			return r.json();
		} );
	}

	function log( action, source ) {
		if ( ! C.log || ! w.fetch ) {
			return;
		}
		var body = JSON.stringify( {
			consent_id: state.id,
			action: action,
			source: source,
			categories: state.c,
			services: state.s,
			v: C.v,
			h: C.h,
			th: C.th,
			lang: C.lang,
			url: location.href,
		} );
		nonce().then( function ( n ) {
			var h = { 'Content-Type': 'application/json', 'X-Crumbgate-Nonce': n.nonce };
			if ( C.rest.wp ) {
				h[ 'X-WP-Nonce' ] = C.rest.wp;
			}
			return fetch( C.rest.save, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: h, body: body } );
		} ).catch( function () {} );
	}

	function clearCookies( cats ) {
		// Best effort: remove first-party cookies declared by services of revoked categories.
		var names = [];
		CATS.forEach( function ( c ) {
			if ( cats.indexOf( c.id ) > -1 ) {
				c.services.forEach( function ( s ) {
					( s.cookies || [] ).forEach( function ( k ) {
						names.push( k[ 0 ] );
					} );
				} );
			}
		} );
		var parts = location.hostname.split( '.' );
		var doms = [ '' ];
		for ( var i = 0; i < parts.length - 1; i++ ) {
			doms.push( '; domain=.' + parts.slice( i ).join( '.' ) );
		}
		d.cookie.split( '; ' ).forEach( function ( kv ) {
			var n = kv.split( '=' )[ 0 ];
			var hit = names.some( function ( p ) {
				return p === n || ( p.slice( -1 ) === '*' && n.indexOf( p.slice( 0, -1 ) ) === 0 );
			} );
			if ( hit ) {
				doms.forEach( function ( dm ) {
					d.cookie = n + '=; Max-Age=0; Path=/' + dm;
				} );
			}
		} );
	}

	/* ---------- saving ---------- */

	function save( cats, services, source, forcedAction ) {
		var prev = state && ! state.stale ? state : null;
		var opt = optional();
		cats = cats.filter( function ( c ) {
			return opt.indexOf( c ) > -1;
		} );
		var action = forcedAction || ( cats.length === opt.length && opt.length ? 'accept_all' : ( cats.length ? 'custom' : 'reject_all' ) );
		var revoked = prev ? prev.c.filter( function ( c ) {
			return cats.indexOf( c ) < 0;
		} ) : [];
		if ( revoked.length && action === 'reject_all' ) {
			action = 'withdraw';
		}
		state = { id: ( state && state.id ) || uuid(), v: C.v, h: C.h, t: Math.floor( Date.now() / 1e3 ), c: cats, s: services || {}, stale: false };
		write( state );
		log( action, source );
		hideBanner();
		closePrefs( true );
		showFab();
		var wasRunning = revoked.some( function ( c ) {
			return unlocked[ c ];
		} );
		if ( revoked.length ) {
			clearCookies( revoked );
		}
		signal();
		unlock();
		if ( wasRunning ) {
			// Scripts that already ran cannot be stopped: reload so they are gone.
			setTimeout( function () {
				location.reload();
			}, 350 );
		}
	}

	function acceptAll( source ) {
		save( optional(), {}, source || 'banner' );
	}

	function rejectAll( source ) {
		save( [], {}, source || 'banner' );
	}

	/* ---------- UI ---------- */

	var ICON_X = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
	var ICON_CHEV = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M8 10l4 4 4-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	var ICON_FAB = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path d="M12 3a9 9 0 1 0 9 9 3 3 0 0 1-3.6-3.6A3 3 0 0 1 13.8 4.2 3 3 0 0 1 12 3z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="8.5" cy="11" r="1.2" fill="currentColor"/><circle cx="12" cy="15.5" r="1.2" fill="currentColor"/><circle cx="15.8" cy="13" r="1" fill="currentColor"/><circle cx="9" cy="16" r=".9" fill="currentColor"/></svg>';

	function mount( target ) {
		if ( root ) {
			return root;
		}
		host = el( 'div', { id: 'crumbgate-root', 'data-nosnippet': '' } );
		Object.keys( C.vars ).forEach( function ( k ) {
			host.style.setProperty( k, C.vars[ k ] );
		} );
		( target || d.body ).appendChild( host );
		root = host.attachShadow ? host.attachShadow( { mode: 'open' } ) : host;
		var box = el( 'div', {
			class: 'cg',
			'data-layout': C.layout,
			'data-anim': C.anim,
			'data-btn': C.btn,
			'data-float': C.floatPos,
			style: 'visibility:hidden',
		} );
		var reveal = function () {
			box.style.visibility = '';
		};
		// Shadow DOM: the site's CSS cannot break the banner, and the banner's CSS cannot leak out.
		root.appendChild( el( 'link', { rel: 'stylesheet', href: C.css, onload: reveal, onerror: reveal } ) );
		root.appendChild( box );
		setTimeout( reveal, 2000 );
		root.addEventListener( 'keydown', onKey );
		return root;
	}

	function wrap() {
		return root.querySelector( '.cg' );
	}

	function active() {
		return root && root.activeElement ? root.activeElement : d.activeElement;
	}

	function logoEl() {
		return C.logo ? el( 'img', { class: 'cg-logo', src: C.logo.url, alt: C.logo.alt } ) : null;
	}

	function buttons( source ) {
		return el( 'div', { class: 'cg-actions' }, [
			el( 'button', { type: 'button', class: 'cg-btn', 'data-act': 'reject', text: T.reject, onclick: function () {
				rejectAll( source );
			} } ),
			el( 'button', { type: 'button', class: 'cg-btn', 'data-act': 'accept', text: T.accept, onclick: function () {
				acceptAll( source );
			} } ),
		] );
	}

	function show( node ) {
		node.hidden = false;
		// Next frame: let the browser paint the start state so the transition runs.
		requestAnimationFrame( function () {
			requestAnimationFrame( function () {
				node.classList.add( 'is-in' );
			} );
		} );
	}

	function hide( node ) {
		if ( ! node || node.hidden ) {
			return;
		}
		node.classList.remove( 'is-in' );
		var reduce = C.anim === 'none' || ( w.matchMedia && w.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
		setTimeout( function () {
			node.hidden = true;
		}, reduce ? 0 : 260 );
	}

	function overlay( on ) {
		var o = wrap().querySelector( '.cg-overlay' );
		if ( ! o ) {
			o = el( 'div', { class: 'cg-overlay', hidden: true } );
			wrap().insertBefore( o, wrap().firstChild );
		}
		if ( on ) {
			show( o );
		} else {
			hide( o );
		}
	}

	function renderBanner() {
		mount();
		if ( bannerEl ) {
			bannerEl.remove();
		}
		var modal = C.layout === 'modal';
		bannerEl = el( 'section', {
			class: 'cg-banner',
			role: 'dialog',
			'aria-modal': modal ? 'true' : 'false',
			'aria-labelledby': 'cg-title',
			'aria-describedby': 'cg-msg',
			hidden: true,
		}, [
			el( 'div', { class: 'cg-banner__inner' }, [
				el( 'div', { class: 'cg-banner__text' }, [
					el( 'div', { class: 'cg-head' }, [
						logoEl(),
						el( 'h2', { class: 'cg-title', id: 'cg-title', text: T.title } ),
					] ),
					el( 'p', { class: 'cg-msg', id: 'cg-msg', html: T.message } ),
				] ),
				el( 'div', { class: 'cg-banner__cta' }, [
					buttons( 'banner' ),
					el( 'button', { type: 'button', class: 'cg-link', 'data-act': 'customize', text: T.customize, onclick: function () {
						openPrefs();
					} } ),
				] ),
			] ),
			el( 'button', { type: 'button', class: 'cg-x', 'data-act': 'close', 'aria-label': T.close, title: T.close, html: ICON_X, onclick: function () {
				rejectAll( 'banner' ); // Italian DPA: closing the banner = continuing without consent.
			} } ),
		] );
		wrap().appendChild( bannerEl );
		if ( C.overlay ) {
			overlay( true );
		}
		show( bannerEl );
		if ( modal ) {
			lastFocus = d.activeElement;
			setTimeout( function () {
				bannerEl.querySelector( '.cg-btn' ).focus();
			}, 60 );
		}
	}

	function hideBanner() {
		if ( bannerEl ) {
			hide( bannerEl );
		}
		if ( ! prefsEl || prefsEl.hidden ) {
			overlay( false );
		}
	}

	function sw( id, label, checked, disabled, onchange ) {
		return el( 'button', {
			type: 'button',
			role: 'switch',
			class: 'cg-switch',
			id: id,
			'aria-checked': checked ? 'true' : 'false',
			'aria-label': label,
			disabled: disabled,
			onclick: function () {
				var on = this.getAttribute( 'aria-checked' ) !== 'true';
				this.setAttribute( 'aria-checked', on ? 'true' : 'false' );
				if ( onchange ) {
					onchange( on );
				}
			},
		}, [ el( 'span', { class: 'cg-switch__knob', 'aria-hidden': 'true' } ) ] );
	}

	function cookieTable( s ) {
		if ( ! s.cookies || ! s.cookies.length ) {
			return null;
		}
		return el( 'table', { class: 'cg-cookies' }, [
			el( 'thead', {}, [ el( 'tr', {}, [ el( 'th', { scope: 'col', text: T.table_name } ), el( 'th', { scope: 'col', text: T.table_duration } ), el( 'th', { scope: 'col', text: T.table_purpose } ) ] ) ] ),
			el( 'tbody', {}, s.cookies.map( function ( k ) {
				return el( 'tr', {}, [ el( 'td', {}, [ el( 'code', { text: k[ 0 ] } ) ] ), el( 'td', { text: k[ 1 ] } ), el( 'td', { text: k[ 2 ] } ) ] );
			} ) ),
		] );
	}

	function renderPrefs() {
		mount();
		if ( prefsEl ) {
			prefsEl.remove();
		}
		var cur = state && ! state.stale ? state : null;
		var list = el( 'div', { class: 'cg-cats' } );
		CATS.forEach( function ( c, i ) {
			var on = c.required || ( cur ? cur.c.indexOf( c.id ) > -1 : false );
			var bodyId = 'cg-cat-' + i;
			var svcSwitches = [];
			var catSwitch = c.required ? el( 'span', { class: 'cg-always', text: T.always_on } ) : sw( 'cg-sw-' + c.id, c.title, on, false, function ( v ) {
				svcSwitches.forEach( function ( s ) {
					s.setAttribute( 'aria-checked', v ? 'true' : 'false' );
				} );
			} );
			if ( ! c.required ) {
				catSwitch.setAttribute( 'data-cat', c.id );
			}
			var services = c.services.map( function ( s ) {
				var son = c.required || ( cur ? has( c.id, s.id ) : false );
				var ssw = c.required ? null : sw( 'cg-ss-' + s.id, s.name, son, false, function () {
					var any = svcSwitches.some( function ( x ) {
						return x.getAttribute( 'aria-checked' ) === 'true';
					} );
					catSwitch.setAttribute( 'aria-checked', any ? 'true' : 'false' );
				} );
				if ( ssw ) {
					ssw.setAttribute( 'data-svc', s.id );
					svcSwitches.push( ssw );
				}
				return el( 'li', { class: 'cg-svc' }, [
					el( 'div', { class: 'cg-svc__head' }, [
						el( 'div', {}, [
							el( 'p', { class: 'cg-svc__name', text: s.name } ),
							el( 'p', { class: 'cg-svc__meta' }, [ s.provider, s.privacy ? ' · ' : '', s.privacy ? el( 'a', { href: s.privacy, target: '_blank', rel: 'noopener noreferrer', text: T.privacy_policy } ) : null ] ),
						] ),
						ssw,
					] ),
					s.purpose ? el( 'p', { class: 'cg-svc__purpose', text: s.purpose } ) : null,
					cookieTable( s ),
				] );
			} );
			var toggle = el( 'button', {
				type: 'button',
				class: 'cg-cat__toggle',
				'aria-expanded': 'false',
				'aria-controls': bodyId,
				onclick: function () {
					var open = this.getAttribute( 'aria-expanded' ) !== 'true';
					this.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
					list.querySelector( '#' + bodyId ).hidden = ! open;
				},
			}, [
				el( 'span', { class: 'cg-cat__title', text: c.title } ),
				el( 'span', { class: 'cg-cat__count', text: c.services.length ? String( c.services.length ) : '' } ),
				el( 'span', { class: 'cg-chev', html: ICON_CHEV } ),
			] );
			list.appendChild( el( 'div', { class: 'cg-cat', 'data-cat-row': c.id }, [
				el( 'div', { class: 'cg-cat__head' }, [ toggle, catSwitch ] ),
				el( 'div', { class: 'cg-cat__body', id: bodyId, hidden: true }, [
					c.desc ? el( 'p', { class: 'cg-cat__desc', html: c.desc } ) : null,
					services.length ? el( 'p', { class: 'cg-sub', text: T.services } ) : null,
					services.length ? el( 'ul', { class: 'cg-svcs' }, services ) : null,
				] ),
			] ) );
		} );

		function collect() {
			var cats = [];
			var svcs = {};
			list.querySelectorAll( '.cg-switch[data-cat]' ).forEach( function ( s ) {
				if ( s.getAttribute( 'aria-checked' ) === 'true' ) {
					cats.push( s.getAttribute( 'data-cat' ) );
				}
			} );
			list.querySelectorAll( '.cg-switch[data-svc]' ).forEach( function ( s ) {
				var id = s.getAttribute( 'data-svc' );
				var on = s.getAttribute( 'aria-checked' ) === 'true';
				var cat = catOf( id );
				if ( ( cats.indexOf( cat ) > -1 ) !== on ) {
					svcs[ id ] = on; // Only store exceptions to the category choice.
				}
			} );
			return { c: cats, s: svcs };
		}

		prefsEl = el( 'div', { class: 'cg-prefs', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'cg-ptitle', hidden: true }, [
			el( 'div', { class: 'cg-prefs__box' }, [
				el( 'header', { class: 'cg-prefs__head' }, [
					el( 'div', { class: 'cg-head' }, [ logoEl(), el( 'h2', { class: 'cg-title', id: 'cg-ptitle', tabindex: '-1', text: T.prefs_title } ) ] ),
					el( 'button', { type: 'button', class: 'cg-x cg-x--static', 'aria-label': T.close, title: T.close, html: ICON_X, onclick: function () {
						closePrefs(); // Back to the banner when no choice was made yet.
					} } ),
				] ),
				el( 'div', { class: 'cg-prefs__body' }, [
					el( 'p', { class: 'cg-msg', html: T.prefs_intro } ),
					list,
					C.showId && cur ? el( 'p', { class: 'cg-id' }, [ T.consent_id + ': ', el( 'code', { text: cur.id } ) ] ) : null,
				] ),
				el( 'footer', { class: 'cg-prefs__foot' }, [
					buttons( 'preferences' ),
					el( 'button', { type: 'button', class: 'cg-btn cg-btn--save', 'data-act': 'save', text: T.save, onclick: function () {
						var x = collect();
						save( x.c, x.s, 'preferences' );
					} } ),
				] ),
			] ),
		] );
		wrap().appendChild( prefsEl );
	}

	function openPrefs() {
		renderPrefs();
		lastFocus = lastFocus || d.activeElement;
		if ( bannerEl ) {
			bannerEl.hidden = true;
			bannerEl.classList.remove( 'is-in' );
		}
		overlay( true );
		show( prefsEl );
		setTimeout( function () {
			prefsEl.querySelector( '#cg-ptitle' ).focus();
		}, 30 );
	}

	function closePrefs( silent ) {
		if ( ! prefsEl || prefsEl.hidden ) {
			return;
		}
		hide( prefsEl );
		if ( ! state || state.stale ) {
			if ( bannerEl ) {
				show( bannerEl );
			}
		} else {
			overlay( false );
		}
		if ( ! silent && lastFocus && lastFocus.focus ) {
			lastFocus.focus();
		}
		lastFocus = null;
	}

	function trap( e, box ) {
		var f = Array.prototype.filter.call( box.querySelectorAll( 'button:not([disabled]),a[href],[tabindex]:not([tabindex="-1"])' ), function ( x ) {
			return x.offsetParent !== null;
		} );
		if ( ! f.length ) {
			return;
		}
		var first = f[ 0 ];
		var last = f[ f.length - 1 ];
		var a = active();
		if ( e.shiftKey && ( a === first || ! box.contains( a ) ) ) {
			e.preventDefault();
			last.focus();
		} else if ( ! e.shiftKey && ( a === last || ! box.contains( a ) ) ) {
			e.preventDefault();
			first.focus();
		}
	}

	function onKey( e ) {
		var prefsOpen = prefsEl && ! prefsEl.hidden;
		if ( e.key === 'Escape' && prefsOpen ) {
			e.preventDefault();
			closePrefs();
		} else if ( e.key === 'Tab' ) {
			if ( prefsOpen ) {
				trap( e, prefsEl );
			} else if ( C.layout === 'modal' && bannerEl && ! bannerEl.hidden ) {
				trap( e, bannerEl );
			}
		}
	}

	function showFab() {
		if ( ! C.floating || C.preview ) {
			return;
		}
		mount();
		if ( ! fabEl ) {
			fabEl = el( 'button', { type: 'button', class: 'cg-fab', 'aria-label': T.floating, title: T.floating, html: ICON_FAB, hidden: true, onclick: function () {
				lastFocus = fabEl;
				openPrefs();
			} } );
			wrap().appendChild( fabEl );
		}
		show( fabEl );
	}

	/* ---------- page integration ---------- */

	function bindPage() {
		d.addEventListener( 'click', function ( e ) {
			var t = e.target.closest && e.target.closest( '[data-crumbgate-open],.crumbgate-open-preferences,a[href$="#crumbgate-preferences"]' );
			if ( t ) {
				e.preventDefault();
				lastFocus = t;
				openPrefs();
				return;
			}
			var b = e.target.closest && e.target.closest( '[data-crumbgate-load]' );
			if ( b ) {
				e.preventDefault();
				var svc = b.getAttribute( 'data-crumbgate-load' );
				var s = state && ! state.stale ? Object.assign( {}, state.s ) : {};
				s[ svc ] = true;
				save( state && ! state.stale ? state.c.slice() : [], s, 'placeholder', 'custom' );
			}
		} );
		if ( C.footerSel ) {
			var target = d.querySelector( C.footerSel );
			if ( target ) {
				var a = el( 'a', { href: '#crumbgate-preferences', class: 'crumbgate-open-preferences', role: 'button', text: T.footer_link } );
				target.appendChild( /^(UL|OL)$/.test( target.tagName ) ? el( 'li', {}, [ a ] ) : a );
			}
		}
	}

	function pageHasBlocked() {
		return !! d.querySelector( '[data-crumbgate-category]:not([data-crumbgate-category="necessary"]),[data-consent-category]:not([data-consent-category="necessary"])' );
	}

	/* ---------- public API ---------- */

	var api = {
		version: C.v,
		open: openPrefs,
		show: renderBanner,
		acceptAll: function () {
			acceptAll( 'api' );
		},
		rejectAll: function () {
			rejectAll( 'api' );
		},
		allow: function ( cats, services ) {
			save( [].concat( cats || [] ), services || {}, 'api' );
		},
		has: has,
		getConsent: function () {
			return state && ! state.stale ? { id: state.id, categories: [ 'necessary' ].concat( state.c ), services: Object.assign( {}, state.s ), date: new Date( state.t * 1e3 ) } : null;
		},
		onChange: function ( fn ) {
			listeners.push( fn );
		},
		reset: function () {
			d.cookie = C.cookie + '=; Max-Age=0; Path=/';
			state = null;
			renderBanner();
		},
		/* Admin live preview: render a view with a given configuration, without saving anything. */
		preview: function ( cfg, view ) {
			C = cfg;
			C.preview = true;
			T = C.texts;
			CATS = C.categories;
			if ( host ) {
				host.remove();
			}
			host = root = bannerEl = prefsEl = fabEl = null;
			state = null;
			mount();
			save = function () {}; // eslint-disable-line no-func-assign
			if ( view === 'prefs' ) {
				renderBanner();
				openPrefs();
			} else {
				renderBanner();
			}
		},
	};
	w.Crumbgate = api;

	/* ---------- boot ---------- */

	function boot() {
		if ( C.preview ) {
			return;
		}
		state = read();
		bindPage();
		var valid = state && ! state.stale;
		if ( valid ) {
			signal();
			unlock();
			showFab();
			return;
		}
		if ( state && state.stale ) {
			// Renewal: keep the ID, ask again. Previously allowed scripts stay blocked until then.
			state = { id: state.id, c: [], s: {}, stale: true };
		}
		var forced = /[?&]crumbgate_preview=1/.test( location.search );
		if ( C.needed || ( C.auto && pageHasBlocked() ) || forced ) {
			renderBanner();
		} else {
			showFab();
		}
		signal();
	}

	if ( w.crumbgatePreviewMode ) {
		return;
	}
	if ( d.readyState === 'loading' ) {
		d.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )( window, document );
