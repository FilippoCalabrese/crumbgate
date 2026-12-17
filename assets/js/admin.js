/* Crumbgate admin: tabs, live preview, presets, colour contrast, media, repeaters, scanner. */
( function () {
	'use strict';
	var A = window.crumbgateAdmin;
	var form = document.getElementById( 'cga-form' );
	if ( ! A || ! form ) {
		return;
	}
	var $ = function ( s, c ) {
		return ( c || document ).querySelector( s );
	};
	var $$ = function ( s, c ) {
		return Array.prototype.slice.call( ( c || document ).querySelectorAll( s ) );
	};
	var field = function ( path ) {
		return form.querySelector( '[name="crumbgate[' + path.split( '.' ).join( '][' ) + ']"]:not([type=hidden]), [name="crumbgate[' + path.split( '.' ).join( '][' ) + ']"]' );
	};
	var dirty = false;
	var view = 'banner';
	var device = 'desktop';
	var lang = null;

	function markDirty() {
		dirty = true;
		var d = $( '.cga-dirty' );
		if ( d ) {
			d.hidden = false;
		}
	}
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty ) {
			e.preventDefault();
			e.returnValue = A.i18n.unsaved;
		}
	} );
	form.addEventListener( 'submit', function () {
		dirty = false;
	} );

	/* ---------- tabs ---------- */
	var tabs = $$( '.cga-tab' );
	function openTab( id ) {
		if ( ! $( '[data-panel="' + id + '"]' ) ) {
			id = tabs.length ? tabs[ 0 ].getAttribute( 'data-tab' ) : '';
		}
		tabs.forEach( function ( t ) {
			var on = t.getAttribute( 'data-tab' ) === id;
			t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			t.tabIndex = on ? 0 : -1;
		} );
		$$( '.cga-panel' ).forEach( function ( p ) {
			p.hidden = p.getAttribute( 'data-panel' ) !== id;
		} );
		var cur = $( '#cga-current-tab' );
		if ( cur ) {
			cur.value = id;
		}
		var save = $( '.cga-savebar' );
		if ( save && tabs.length ) {
			save.hidden = id === 'tools';
		}
	}
	if ( tabs.length ) {
		tabs.forEach( function ( t, i ) {
			t.addEventListener( 'click', function () {
				openTab( t.getAttribute( 'data-tab' ) );
				history.replaceState( null, '', '#' + t.getAttribute( 'data-tab' ) );
			} );
			t.addEventListener( 'keydown', function ( e ) {
				var n = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
				if ( n ) {
					var next = tabs[ ( i + n + tabs.length ) % tabs.length ];
					next.focus();
					next.click();
				}
			} );
		} );
		openTab( location.hash.slice( 1 ) || 'look' );
		window.addEventListener( 'hashchange', function () {
			openTab( location.hash.slice( 1 ) );
		} );
	}

	/* ---------- conditional fields ---------- */
	function valueOf( path ) {
		var els = form.querySelectorAll( '[name="crumbgate[' + path.split( '.' ).join( '][' ) + ']"]' );
		var v = '';
		els.forEach( function ( e ) {
			if ( e.type === 'radio' ) {
				if ( e.checked ) {
					v = e.value;
				}
			} else if ( e.type === 'checkbox' ) {
				v = e.checked ? '1' : v || '0';
			} else if ( e.type !== 'hidden' || ! v ) {
				v = e.value;
			}
		} );
		return v;
	}
	function showIf() {
		$$( '[data-show-if]' ).forEach( function ( e ) {
			var p = e.getAttribute( 'data-show-if' ).split( '=' );
			e.hidden = valueOf( p[ 0 ] ) !== p[ 1 ];
		} );
	}

	/* ---------- colours & contrast ---------- */
	function lum( hex ) {
		hex = ( hex || '' ).replace( '#', '' );
		if ( hex.length === 3 ) {
			hex = hex.replace( /./g, '$&$&' );
		}
		if ( ! /^[0-9a-f]{6}$/i.test( hex ) ) {
			return null;
		}
		var c = [ 0, 2, 4 ].map( function ( i ) {
			var v = parseInt( hex.substr( i, 2 ), 16 ) / 255;
			return v <= 0.03928 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 );
		} );
		return 0.2126 * c[ 0 ] + 0.7152 * c[ 1 ] + 0.0722 * c[ 2 ];
	}
	function ratio( a, b ) {
		var x = lum( a );
		var y = lum( b );
		if ( x === null || y === null ) {
			return 0;
		}
		return ( Math.max( x, y ) + 0.05 ) / ( Math.min( x, y ) + 0.05 );
	}
	function contrast() {
		var box = $( '.cga-contrast' );
		if ( ! box ) {
			return;
		}
		var p = valueOf( 'colors.primary' );
		var b = valueOf( 'colors.background' );
		var t = valueOf( 'colors.text' );
		var on = ratio( p, '#ffffff' ) >= ratio( p, '#111111' ) ? '#ffffff' : '#111111';
		var rows = [
			[ 'Aa', t, b, ratio( t, b ), 4.5 ],
			[ 'Aa', on, p, ratio( p, on ), 4.5 ],
			[ '◐', p, b, ratio( p, b ), 3 ],
		];
		box.innerHTML = '';
		rows.forEach( function ( r ) {
			var ok = r[ 3 ] >= r[ 4 ];
			var chip = document.createElement( 'span' );
			chip.className = 'cga-chip ' + ( ok ? 'is-ok' : 'is-low' );
			var sw = document.createElement( 'b' );
			sw.style.color = r[ 1 ];
			sw.style.background = r[ 2 ];
			sw.textContent = r[ 0 ];
			chip.appendChild( sw );
			chip.appendChild( document.createTextNode( r[ 3 ].toFixed( 1 ) + ':1 · ' + ( ok ? A.i18n.contrastOk : A.i18n.contrastLow ) ) );
			box.appendChild( chip );
		} );
	}
	$$( 'input[type=color][data-sync]' ).forEach( function ( picker ) {
		var hex = document.getElementById( picker.getAttribute( 'data-sync' ) );
		picker.addEventListener( 'input', function () {
			hex.value = picker.value;
			hex.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		hex.addEventListener( 'input', function () {
			if ( /^#[0-9a-f]{6}$/i.test( hex.value ) ) {
				picker.value = hex.value;
			}
		} );
	} );

	/* ---------- ranges ---------- */
	$$( '.cga-range input[type=range]' ).forEach( function ( r ) {
		var out = r.parentNode.querySelector( 'output' );
		r.addEventListener( 'input', function () {
			out.textContent = r.value + out.getAttribute( 'data-unit' );
		} );
	} );

	/* ---------- presets ---------- */
	function setVal( path, v ) {
		var els = form.querySelectorAll( '[name="crumbgate[' + path.split( '.' ).join( '][' ) + ']"]' );
		els.forEach( function ( e ) {
			if ( e.type === 'radio' ) {
				e.checked = e.value === String( v );
			} else if ( e.type === 'checkbox' ) {
				e.checked = !! v;
			} else if ( e.type === 'hidden' && els.length > 1 ) {
				// hidden "0" companion of a checkbox
			} else {
				e.value = v;
				if ( e.type === 'range' ) {
					e.dispatchEvent( new Event( 'input', { bubbles: false } ) );
				}
				var picker = form.querySelector( '[data-sync="' + e.id + '"]' );
				if ( picker ) {
					picker.value = v;
				}
			}
		} );
	}
	$$( '.cga-preset' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var p = A.presets[ b.getAttribute( 'data-preset' ) ];
			[ 'layout', 'button_style', 'radius', 'button_radius', 'shadow', 'animation' ].forEach( function ( k ) {
				setVal( k, p[ k ] );
			} );
			Object.keys( p.colors ).forEach( function ( k ) {
				setVal( 'colors.' + k, p.colors[ k ] );
			} );
			$( '#cga-preset' ).value = b.getAttribute( 'data-preset' );
			$$( '.cga-preset' ).forEach( function ( x ) {
				x.classList.toggle( 'is-current', x === b );
			} );
			changed();
		} );
	} );

	/* ---------- media ---------- */
	$$( '.cga-media' ).forEach( function ( box ) {
		var input = box.querySelector( 'input[type=hidden]' );
		var thumb = box.querySelector( '.cga-media__thumb' );
		var clear = box.querySelector( '.cga-media__clear' );
		var kind = box.getAttribute( 'data-kind' );
		var frame;
		box.querySelector( '.cga-media__pick' ).addEventListener( 'click', function () {
			if ( ! window.wp || ! wp.media ) {
				return;
			}
			if ( ! frame ) {
				frame = wp.media( {
					title: kind === 'image' ? A.i18n.chooseLogo : A.i18n.chooseFont,
					button: { text: A.i18n.use },
					library: kind === 'image' ? { type: 'image' } : {},
					multiple: false,
				} );
				frame.on( 'select', function () {
					var a = frame.state().get( 'selection' ).first().toJSON();
					if ( kind === 'font' && ! /\.woff2$/i.test( a.url ) ) {
						return;
					}
					input.value = a.id;
					thumb.innerHTML = '';
					if ( kind === 'image' ) {
						var img = document.createElement( 'img' );
						img.src = ( a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url );
						img.alt = '';
						thumb.appendChild( img );
					} else {
						var s = document.createElement( 'span' );
						s.textContent = a.filename;
						thumb.appendChild( s );
					}
					clear.hidden = false;
					changed();
				} );
			}
			frame.open();
		} );
		clear.addEventListener( 'click', function () {
			input.value = 0;
			thumb.innerHTML = '';
			clear.hidden = true;
			changed();
		} );
	} );

	/* ---------- languages ---------- */
	function langButtons() {
		return $$( '.cga-langs [data-lang]' );
	}
	function showLang( l ) {
		lang = l;
		langButtons().forEach( function ( b ) {
			b.setAttribute( 'aria-pressed', b.getAttribute( 'data-lang' ) === l ? 'true' : 'false' );
		} );
		$$( '#cga-texts .cga-textset' ).forEach( function ( s ) {
			s.hidden = s.getAttribute( 'data-lang' ) !== l;
		} );
	}
	var seg = $( '.cga-langs .cga-seg' );
	if ( seg ) {
		seg.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '[data-lang]' );
			if ( b ) {
				showLang( b.getAttribute( 'data-lang' ) );
				changed();
			}
		} );
		lang = langButtons().length ? langButtons()[ 0 ].getAttribute( 'data-lang' ) : null;
	}
	var addLang = $( '#cga-add-lang' );
	if ( addLang ) {
		addLang.addEventListener( 'click', function () {
			var l = ( window.prompt( A.i18n.langPrompt ) || '' ).toLowerCase().replace( /[^a-z]/g, '' );
			if ( l.length !== 2 || $( '#cga-texts [data-lang="' + l + '"]' ) ) {
				return;
			}
			var html = $( '#cga-lang-tpl' ).innerHTML.replace( /__LANG__/g, l );
			var wrap = document.createElement( 'div' );
			wrap.innerHTML = html;
			var set = wrap.firstElementChild;
			var defs = A.defaults[ l ];
			if ( defs ) {
				$$( '[data-key]', set ).forEach( function ( f ) {
					f.placeholder = defs[ f.getAttribute( 'data-key' ) ] || f.placeholder;
				} );
			}
			$( '#cga-texts' ).appendChild( set );
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.setAttribute( 'data-lang', l );
			b.textContent = l.toUpperCase();
			seg.appendChild( b );
			showLang( l );
			changed();
		} );
	}
	document.addEventListener( 'click', function ( e ) {
		var rm = e.target.closest( '.cga-remove-lang' );
		if ( rm ) {
			var set = rm.closest( '.cga-textset' );
			var l = set.getAttribute( 'data-lang' );
			if ( langButtons().length < 2 ) {
				return;
			}
			set.remove();
			var b = $( '.cga-langs [data-lang="' + l + '"]' );
			if ( b ) {
				b.remove();
			}
			showLang( langButtons()[ 0 ].getAttribute( 'data-lang' ) );
			changed();
		}
	} );

	/* ---------- repeaters ---------- */
	$$( '[data-add]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var key = b.getAttribute( 'data-add' );
			var list = $( '[data-repeater="' + key + '"]' );
			var html = $( '#cga-tpl-' + key ).innerHTML.replace( /__i__/g, 'n' + Date.now() );
			var w = document.createElement( 'div' );
			w.innerHTML = html;
			var row = w.firstElementChild;
			list.appendChild( row );
			var first = row.querySelector( 'input:not([type=hidden])' );
			if ( first ) {
				first.focus();
			}
			changed();
		} );
	} );
	document.addEventListener( 'click', function ( e ) {
		var del = e.target.closest( '.cga-del' );
		if ( del ) {
			del.closest( '.cga-row' ).remove();
			changed();
		}
	} );

	/* ---------- policy version ---------- */
	var bump = $( '#cga-bump' );
	if ( bump ) {
		bump.addEventListener( 'click', function () {
			var f = $( '#cg-policy-version' );
			var m = f.value.match( /^(.*?)(\d+)$/ );
			f.value = m ? m[ 1 ] + ( parseInt( m[ 2 ], 10 ) + 1 ) : f.value + '.1';
			changed();
		} );
	}

	/* ---------- reset ---------- */
	var reset = $( '#cga-reset-form' );
	if ( reset ) {
		reset.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( A.i18n.confirmReset ) ) {
				e.preventDefault();
			}
		} );
	}

	/* ---------- live preview ---------- */
	var iframe = $( '.cga-preview iframe' );
	var stage = $( '.cga-preview__stage' );
	var ready = false;
	var timer;
	var seq = 0;

	function fit() {
		if ( ! stage || ! iframe ) {
			return;
		}
		var w = device === 'mobile' ? 390 : 1280;
		var h = device === 'mobile' ? 760 : 820;
		var avail = stage.clientWidth;
		var scale = Math.min( 1, avail / w );
		iframe.style.width = w + 'px';
		iframe.style.height = h + 'px';
		iframe.style.transform = 'scale(' + scale + ')';
		stage.style.height = Math.round( h * scale ) + 'px';
		stage.setAttribute( 'data-device', device );
	}

	function preview() {
		if ( ! ready || ! iframe.contentWindow || ! iframe.contentWindow.Crumbgate ) {
			return;
		}
		var fd = new FormData( form );
		fd.set( 'action', 'crumbgate_preview' );
		fd.set( 'nonce', A.nonce );
		if ( lang ) {
			fd.set( 'lang', lang );
		}
		var my = ++seq;
		fetch( A.ajax, { method: 'POST', body: fd, credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( res ) {
				if ( my !== seq || ! res || ! res.success ) {
					return;
				}
				var doc = iframe.contentDocument;
				var st = doc.getElementById( 'crumbgate-preview-font' );
				if ( ! st ) {
					st = doc.createElement( 'style' );
					st.id = 'crumbgate-preview-font';
					doc.head.appendChild( st );
				}
				st.textContent = res.data.font || '';
				iframe.contentWindow.Crumbgate.preview( res.data.config, view );
				var ul = $( '.cga-warnings' );
				ul.innerHTML = '';
				( res.data.warnings || [] ).forEach( function ( w ) {
					var li = document.createElement( 'li' );
					li.textContent = w;
					ul.appendChild( li );
				} );
			} )
			.catch( function () {} );
	}

	function changed() {
		markDirty();
		showIf();
		contrast();
		clearTimeout( timer );
		timer = setTimeout( preview, 250 );
	}

	if ( iframe ) {
		iframe.addEventListener( 'load', function () {
			if ( iframe.getAttribute( 'src' ) === 'about:blank' ) {
				return;
			}
			ready = true;
			try {
				// Keep the visitor's page inert inside the preview.
				iframe.contentDocument.addEventListener( 'click', function ( e ) {
					if ( e.target.closest( 'a' ) ) {
						e.preventDefault();
					}
				}, true );
			} catch ( e ) {}
			preview();
		} );
		iframe.src = A.frame;
		window.addEventListener( 'resize', fit );
		fit();
	}
	$$( '.cga-preview [data-view]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			view = b.getAttribute( 'data-view' );
			$$( '.cga-preview [data-view]' ).forEach( function ( x ) {
				x.setAttribute( 'aria-pressed', x === b ? 'true' : 'false' );
			} );
			preview();
		} );
	} );
	$$( '.cga-preview [data-device]' ).forEach( function ( b ) {
		if ( b.tagName !== 'BUTTON' ) {
			return;
		}
		b.addEventListener( 'click', function () {
			device = b.getAttribute( 'data-device' );
			$$( '.cga-preview button[data-device]' ).forEach( function ( x ) {
				x.setAttribute( 'aria-pressed', x === b ? 'true' : 'false' );
			} );
			fit();
			preview();
		} );
	} );

	form.addEventListener( 'input', function ( e ) {
		if ( e.target.closest( '.cga-preview' ) ) {
			return;
		}
		changed();
	} );
	form.addEventListener( 'change', changed );

	/* ---------- scanner ---------- */
	var scan = $( '#cga-scan' );
	if ( scan ) {
		scan.addEventListener( 'click', function () {
			var out = $( '#cga-scan-out' );
			out.innerHTML = '<p class="cga-scanning"><span class="spinner is-active"></span>' + A.i18n.scanning + '</p>';
			scan.disabled = true;
			var fd = new FormData();
			fd.set( 'action', 'crumbgate_scan' );
			fd.set( 'nonce', A.nonce );
			fetch( A.ajax, { method: 'POST', body: fd, credentials: 'same-origin' } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( res ) {
					scan.disabled = false;
					if ( ! res || ! res.success ) {
						throw new Error();
					}
					renderScan( out, res.data );
				} )
				.catch( function () {
					scan.disabled = false;
					out.innerHTML = '<p class="cga-error">' + A.i18n.scanFailed + '</p>';
				} );
		} );
	}

	function renderScan( out, data ) {
		out.innerHTML = '';
		var mk = function ( tag, cls, text ) {
			var e = document.createElement( tag );
			if ( cls ) {
				e.className = cls;
			}
			if ( text !== undefined ) {
				e.textContent = text;
			}
			return e;
		};
		var pages = mk( 'p', 'cga-help', data.pages.length + ' ' + A.i18n.pages + ': ' + data.pages.map( function ( p ) {
			return p.status;
		} ).join( ', ' ) );
		out.appendChild( pages );
		if ( ! data.services.length && ! Object.keys( data.hosts ).length ) {
			out.appendChild( mk( 'p', 'cga-ok', A.i18n.nothing ) );
		}
		if ( data.services.length ) {
			out.appendChild( mk( 'h3', '', A.i18n.found ) );
			var ul = mk( 'ul', 'cga-scanlist' );
			data.services.forEach( function ( s ) {
				var li = mk( 'li' );
				li.appendChild( mk( 'strong', '', s.name ) );
				li.appendChild( mk( 'span', 'cga-help', ' · ' + s.category + ' · ' + s.pages + ' ' + A.i18n.pages ) );
				var cb = document.getElementById( 'cg-svc-' + s.id );
				if ( cb ) {
					var b = mk( 'button', 'button button-small', cb.checked ? A.i18n.enabled : A.i18n.enable );
					b.type = 'button';
					b.disabled = cb.checked;
					b.addEventListener( 'click', function () {
						cb.checked = true;
						b.textContent = A.i18n.enabled;
						b.disabled = true;
						changed();
					} );
					li.appendChild( b );
				}
				ul.appendChild( li );
			} );
			out.appendChild( ul );
		}
		var hosts = Object.keys( data.hosts );
		if ( hosts.length ) {
			out.appendChild( mk( 'h3', '', A.i18n.unknown ) );
			var hl = mk( 'ul', 'cga-scanlist' );
			hosts.forEach( function ( h ) {
				var li = mk( 'li' );
				li.appendChild( mk( 'code', '', h ) );
				li.appendChild( mk( 'span', 'cga-help', ' · ' + data.hosts[ h ] + ' ' + A.i18n.pages ) );
				hl.appendChild( li );
			} );
			out.appendChild( hl );
		}
		if ( data.cookies.length ) {
			out.appendChild( mk( 'h3', '', A.i18n.cookiesSeen ) );
			out.appendChild( mk( 'p', '', data.cookies.join( ', ' ) ) );
		}
	}

	showIf();
	contrast();
} )();
