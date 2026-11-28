/**
 * DigiMail SMTP signup forms: opens popups, slide-ins and bars at the right
 * moment, sends signups, and remembers (in this browser only) who closed a
 * form or already signed up so it does not come back.
 */
( function () {
	'use strict';
	var cfg = window.digimailForms || {};
	var preview = !! cfg.preview;
	var mobile = window.matchMedia && window.matchMedia( '(max-width: 768px)' ).matches;
	var popupOpen = false;
	var lastFocus = null;

	function store( key, value ) {
		try {
			if ( value === undefined ) {
				return window.localStorage.getItem( key );
			}
			window.localStorage.setItem( key, value );
		} catch ( e ) {}
		return null;
	}
	function once( key ) {
		try {
			if ( window.sessionStorage.getItem( key ) ) {
				return false;
			}
			window.sessionStorage.setItem( key, '1' );
		} catch ( e ) {}
		return true;
	}
	function hidden( el ) {
		var id = el.getAttribute( 'data-dmf' );
		var v = store( 'dmf_' + id );
		if ( v === 'done' ) {
			return true;
		}
		var again = parseInt( el.getAttribute( 'data-again' ), 10 ) || 0;
		return !! v && Date.now() - parseInt( v, 10 ) < again * 86400000;
	}
	function counted( el ) {
		var id = el.getAttribute( 'data-dmf' );
		if ( preview || ! cfg.view || ! once( 'dmf_v_' + id ) ) {
			return;
		}
		var body = new FormData();
		body.append( 'f', id );
		if ( navigator.sendBeacon ) {
			navigator.sendBeacon( cfg.view, body );
		} else {
			window.fetch( cfg.view, { method: 'POST', body: body, credentials: 'omit' } );
		}
	}

	function open( el ) {
		var type = el.getAttribute( 'data-type' );
		if ( el.classList.contains( 'dmf-open' ) || ( type === 'popup' && popupOpen ) ) {
			return;
		}
		if ( type === 'popup' ) {
			popupOpen = true;
			lastFocus = document.activeElement;
		}
		el.classList.add( 'dmf-open' );
		counted( el );
		if ( type === 'popup' ) {
			var input = el.querySelector( '.dmf-input' );
			if ( input ) {
				input.focus( { preventScroll: true } );
			}
		}
	}
	function close( el, done ) {
		el.classList.remove( 'dmf-open' );
		if ( ! preview ) {
			store( 'dmf_' + el.getAttribute( 'data-dmf' ), done ? 'done' : String( Date.now() ) );
		}
		if ( el.getAttribute( 'data-type' ) === 'popup' ) {
			popupOpen = false;
			if ( lastFocus && lastFocus.focus ) {
				lastFocus.focus();
			}
		}
	}

	function place( el ) {
		if ( el.classList.contains( 'dmf-bar' ) && ! el.classList.contains( 'dmf-pos-bottom' ) && document.body.firstChild !== el ) {
			// A top bar pushes the page down instead of covering its menu.
			document.body.insertBefore( el, document.body.firstChild );
		}
	}

	function arm( el ) {
		var devices = el.getAttribute( 'data-devices' );
		// Someone who signed up with any form is not asked again.
		if ( ( devices === 'desktop' && mobile ) || ( devices === 'mobile' && ! mobile ) || hidden( el ) || store( 'dmf_subscribed' ) ) {
			return;
		}
		place( el );
		var trigger = el.getAttribute( 'data-trigger' );
		if ( el.getAttribute( 'data-type' ) === 'bar' ) {
			// A bar is quiet: it shows straight away unless told to wait.
			trigger = trigger === 'exit' ? 'delay' : trigger;
		}
		if ( trigger === 'scroll' ) {
			var pct = parseInt( el.getAttribute( 'data-scroll' ), 10 ) || 40;
			var onScroll = function () {
				var h = document.documentElement.scrollHeight - window.innerHeight;
				if ( h <= 0 || ( window.scrollY / h ) * 100 >= pct ) {
					window.removeEventListener( 'scroll', onScroll );
					open( el );
				}
			};
			window.addEventListener( 'scroll', onScroll, { passive: true } );
			onScroll();
		} else if ( trigger === 'exit' && ! mobile ) {
			var onLeave = function ( e ) {
				if ( e.clientY <= 0 && ! e.relatedTarget ) {
					document.removeEventListener( 'mouseout', onLeave );
					open( el );
				}
			};
			document.addEventListener( 'mouseout', onLeave );
		} else {
			// Exit intent has no mouse on phones: wait a while instead.
			var s = trigger === 'exit' ? 20 : parseInt( el.getAttribute( 'data-delay' ), 10 ) || 0;
			window.setTimeout( function () {
				open( el );
			}, s * 1000 );
		}
	}

	function message( form, text, error ) {
		var msg = form.querySelector( '.dmf-msg' );
		msg.textContent = text;
		msg.classList.toggle( 'dmf-error', !! error );
	}

	function submit( e ) {
		var form = e.target;
		if ( ! form.classList || ! form.classList.contains( 'dmf-form' ) ) {
			return;
		}
		e.preventDefault();
		var email = form.querySelector( 'input[type="email"]' );
		var root = form.closest( '.dmf' );
		var ok = form.querySelector( '.dmf-msg' ).getAttribute( 'data-ok' );
		if ( ! /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test( email.value.trim() ) ) {
			email.setAttribute( 'aria-invalid', 'true' );
			email.focus();
			message( form, cfg.email || 'Email?', true );
			return;
		}
		email.removeAttribute( 'aria-invalid' );
		var done = function ( text ) {
			form.classList.add( 'dmf-done' );
			message( form, text || ok, false );
			if ( ! preview ) {
				store( 'dmf_' + root.getAttribute( 'data-dmf' ), 'done' );
				store( 'dmf_subscribed', String( Date.now() ) );
				// Other forms on this page have done their job too.
				var others = document.querySelectorAll( '.dmf-open[data-dmf]' );
				for ( var k = 0; k < others.length; k++ ) {
					if ( others[ k ] !== root ) {
						others[ k ].classList.remove( 'dmf-open' );
					}
				}
			}
			if ( root.getAttribute( 'data-type' ) !== 'inline' ) {
				window.setTimeout( function () {
					root.classList.remove( 'dmf-open' );
					popupOpen = false;
				}, 4500 );
			}
		};
		if ( preview ) {
			done();
			return;
		}
		var btn = form.querySelector( '.dmf-btn' );
		btn.disabled = true;
		var body = new FormData( form );
		body.append( 'page', window.location.href.split( '#' )[ 0 ] );
		window
			.fetch( cfg.url, { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json' } } )
			.then( function ( r ) {
				return r.json().then( function ( d ) {
					return { ok: r.ok && d && d.ok, d: d || {} };
				} );
			} )
			.then( function ( r ) {
				if ( r.ok ) {
					done( r.d.message );
				} else {
					message( form, r.d.message || cfg.error, true );
				}
			} )
			[ 'catch' ]( function () {
				message( form, cfg.error || 'Error', true );
			} )
			.then( function () {
				btn.disabled = false;
			} );
	}

	function start() {
		var all = document.querySelectorAll( '.dmf[data-dmf]' );
		for ( var i = 0; i < all.length; i++ ) {
			var el = all[ i ];
			if ( el.getAttribute( 'data-type' ) === 'inline' ) {
				if ( window.IntersectionObserver && ! preview ) {
					var io = new window.IntersectionObserver( function ( entries, obs ) {
						entries.forEach( function ( en ) {
							if ( en.isIntersecting ) {
								obs.unobserve( en.target );
								counted( en.target );
							}
						} );
					} );
					io.observe( el );
				}
			} else if ( preview ) {
				place( el );
				el.classList.add( 'dmf-open' );
			} else {
				arm( el );
			}
		}
		document.addEventListener( 'submit', submit );
		document.addEventListener( 'click', function ( e ) {
			var t = e.target.closest && e.target.closest( '[data-dmf-close]' );
			if ( t ) {
				close( t.closest( '.dmf' ), false );
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && popupOpen ) {
				var p = document.querySelector( '.dmf-popup.dmf-open' );
				if ( p ) {
					close( p, false );
				}
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
