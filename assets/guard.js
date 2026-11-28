/**
 * DigiMail SMTP spam guard: adds hidden fields to supported forms.
 *
 * - _digimail_smtp_js: the browser ran this script (bots that post directly do not).
 * - a trap field people never see (its name differs per site, cfg.trap); bots
 *   that fill every field fill it too.
 * - _digimail_smtp_t: a signed token fetched after the page loads, with the answer to a
 *   small proof-of-work the browser finds while the visitor types ("p" and
 *   the milliseconds since the page opened while it is not ready yet, "e"
 *   and the same if the token could not be fetched).
 * - _digimail_smtp_i: how many real key presses, clicks or touches happened in the form.
 *
 * Nothing is shown to visitors and nothing is stored in the browser. Logged-in
 * admins (cfg.badge) see a short note under each form: protected, token
 * failed, or (for forms with an email field this script does not cover) not
 * protected.
 */
( function () {
	'use strict';
	var cfg = window.digimailSmtpGuard || window.dmsGuard;
	if ( ! cfg || ! cfg.url || ! window.fetch || ! document.querySelectorAll ) {
		return;
	}
	var SELECTOR = [
		'form.wpcf7-form',
		'form.wpforms-form',
		'form.elementor-form',
		'form.frm-fluent-form',
		'.gform_wrapper form',
		'form.frm-show-form',
		'form.brxe-form',
		'form.woocommerce-checkout',
		'form[data-dms-guard]',
	]
		.concat( cfg.core ? [ '#registerform', '#lostpasswordform', 'form.woocommerce-form-register', 'form.woocommerce-ResetPassword', '#commentform', 'form.comment-form' ] : [] )
		.join( ',' );
	var badges = [];
	var forms = [];
	var token = '';
	var issuedAt = 0;
	var loading = null;
	var failed = false;
	var started = Date.now();

	function hex( buf ) {
		var b = new Uint8Array( buf );
		var s = '';
		for ( var i = 0; i < b.length; i++ ) {
			s += ( b[ i ] < 16 ? '0' : '' ) + b[ i ].toString( 16 );
		}
		return s;
	}

	function solve( c ) {
		var subtle = window.crypto && window.crypto.subtle;
		if ( ! subtle || ! window.TextEncoder ) {
			c.num = -1;
			return Promise.resolve( c );
		}
		var enc = new TextEncoder();
		var n = 0;
		var max = Math.min( c.max || 0, 1000000 );
		function step() {
			// A batch at a time, so the page never freezes.
			var batch = [];
			for ( var k = 0; k < 500 && n + k <= max; k++ ) {
				batch.push( subtle.digest( 'SHA-256', enc.encode( c.salt + ( n + k ) ) ) );
			}
			return Promise.all( batch ).then( function ( hashes ) {
				for ( var j = 0; j < hashes.length; j++ ) {
					if ( hex( hashes[ j ] ) === c.challenge ) {
						c.num = n + j;
						return c;
					}
				}
				n += hashes.length;
				if ( n > max || ! hashes.length ) {
					c.num = -1;
					return c;
				}
				return step();
			} );
		}
		return step();
	}

	function fill() {
		for ( var i = 0; i < forms.length; i++ ) {
			var f = forms[ i ];
			if ( f.__dms && f.__dms.t ) {
				f.__dms.t.value = token;
			}
		}
	}

	function load() {
		if ( loading ) {
			return loading;
		}
		loading = window
			.fetch( cfg.url, { method: 'POST', credentials: 'omit', cache: 'no-store', headers: { Accept: 'application/json' } } )
			.then( function ( r ) {
				return r.ok ? r.json() : Promise.reject( r.status );
			} )
			.then( solve )
			.then( function ( c ) {
				token = JSON.stringify( c );
				issuedAt = Date.now();
				failed = false;
				fill();
				mark( 'ok' );
			} )
			[ 'catch' ]( function () {
				failed = true;
				mark( 'failed' );
			} )
			.then( function () {
				loading = null;
			} );
		return loading;
	}

	function field( form, name, value ) {
		var el = document.createElement( 'input' );
		el.type = 'hidden';
		el.name = name;
		el.value = value;
		form.appendChild( el );
		return el;
	}

	function prepare( form ) {
		if ( form.__dms || ( form.method && form.method.toLowerCase() === 'get' ) ) {
			return;
		}
		var trap = document.createElement( 'div' );
		trap.setAttribute( 'aria-hidden', 'true' );
		trap.style.cssText = 'position:absolute!important;left:-10000px!important;top:auto!important;width:1px!important;height:1px!important;overflow:hidden!important;';
		var hp = document.createElement( 'input' );
		hp.type = 'text';
		hp.name = cfg.trap || '_digimail_smtp_url';
		hp.value = '';
		hp.tabIndex = -1;
		hp.autocomplete = 'off';
		hp.setAttribute( 'autocomplete', 'off' );
		trap.appendChild( hp );
		form.appendChild( trap );
		var state = {
			js: field( form, '_digimail_smtp_js', '1' ),
			t: field( form, '_digimail_smtp_t', token || 'p0' ),
			i: field( form, '_digimail_smtp_i', '0' ),
			moves: 0,
		};
		form.__dms = state;
		forms.push( form );
		if ( ! form.hasAttribute( 'data-dms-guard' ) ) {
			badge( form, token ? 'ok' : failed ? 'failed' : 'checking' );
		}
		function move( e ) {
			if ( e.isTrusted === false ) {
				return;
			}
			state.moves++;
			state.i.value = String( state.moves );
		}
		[ 'keydown', 'pointerdown', 'touchstart', 'mousedown' ].forEach( function ( type ) {
			form.addEventListener( type, move, { capture: true, passive: true } );
		} );
		form.addEventListener(
			'submit',
			function () {
				if ( ! token ) {
					// Token not ready yet: tell the site how long the page was open.
					state.t.value = ( failed ? 'e' : 'p' ) + ( Date.now() - started );
				}
				// The form plugin has read the fields by now: get a fresh token
				// for a possible second attempt.
				window.setTimeout( function () {
					load();
				}, 1500 );
			},
			true
		);
	}

	// ---------- admin note ----------

	function badge( form, state ) {
		if ( ! cfg.badge || form.__dmsBadge ) {
			return;
		}
		var el = document.createElement( 'div' );
		el.className = 'dms-guard-note';
		el.setAttribute( 'role', 'note' );
		el.style.cssText = 'margin:6px 0 0;padding:6px 10px;border-radius:6px;font:12px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;max-width:100%;box-sizing:border-box;';
		form.__dmsBadge = el;
		badges.push( el );
		paint( el, state );
		if ( form.parentNode ) {
			form.parentNode.insertBefore( el, form.nextSibling );
		}
	}

	function paint( el, state ) {
		var look = {
			checking: [ '#f4f4f5', '#3f3f46', '\u23F3' ],
			ok: [ '#ecfdf3', '#05603a', '\u2713' ],
			failed: [ '#fef3f2', '#b42318', '!' ],
			none: [ '#fffaeb', '#93370d', '!' ],
		}[ state ];
		el.style.background = look[ 0 ];
		el.style.color = look[ 1 ];
		el.textContent = look[ 2 ] + ' ' + ( cfg.badge[ state ] || '' );
	}

	function mark( state ) {
		for ( var i = 0; i < badges.length; i++ ) {
			if ( ! badges[ i ].__none ) {
				paint( badges[ i ], state );
			}
		}
	}

	// Forms with an email field that no supported plugin made: tell the admin.
	function unguarded( root ) {
		if ( ! cfg.badge ) {
			return;
		}
		var list = ( root || document ).querySelectorAll( 'form' );
		for ( var i = 0; i < list.length; i++ ) {
			var f = list[ i ];
			if ( f.__dms || f.__dmsBadge || ( f.method && f.method.toLowerCase() === 'get' ) || f.id === 'loginform' || f.closest( '#wpadminbar, .woocommerce-MyAccount-content' ) ) {
				continue;
			}
			if ( ! f.querySelector( 'input[type="email"], input[name*="email" i]' ) ) {
				continue;
			}
			badge( f, 'none' );
			f.__dmsBadge.__none = true;
		}
	}

	function scan( root ) {
		var list = ( root || document ).querySelectorAll( SELECTOR );
		for ( var i = 0; i < list.length; i++ ) {
			prepare( list[ i ].tagName === 'FORM' ? list[ i ] : list[ i ].closest( 'form' ) || list[ i ] );
		}
		if ( forms.length && ! token && ! loading ) {
			load();
		}
		unguarded( root );
	}

	function start() {
		scan( document );
		if ( window.MutationObserver ) {
			var pending = false;
			new window.MutationObserver( function () {
				// Popups and forms loaded later.
				if ( pending ) {
					return;
				}
				pending = true;
				window.setTimeout( function () {
					pending = false;
					scan( document );
				}, 300 );
			} ).observe( document.documentElement, { childList: true, subtree: true } );
		}
		document.addEventListener( 'visibilitychange', function () {
			// A tab left open for hours gets a new token when it comes back.
			if ( document.visibilityState === 'visible' && forms.length && Date.now() - issuedAt > 3600000 ) {
				load();
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
