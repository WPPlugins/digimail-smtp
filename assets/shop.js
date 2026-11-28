/**
 * DigiMail SMTP: remembers the cart of a shopper who typed their email at
 * checkout, so the shop can send one reminder if they leave. Works on the
 * classic and the block checkout.
 */
( function () {
	'use strict';
	var cfg = window.digimailShop;
	if ( ! cfg ) {
		return;
	}
	var sent = '';
	var timer = null;
	var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

	function field( sel ) {
		var el = document.querySelector( sel );
		return el ? el.value.trim() : '';
	}
	function optedIn() {
		var box = document.querySelector( '#digimail_optin, input[type="checkbox"][id*="digimail"]' );
		return box && box.checked ? '1' : '';
	}
	function report() {
		var email = field( '#billing_email, #email, input[type="email"][autocomplete="email"]' );
		if ( ! EMAIL.test( email ) ) {
			return;
		}
		var opt = optedIn();
		var key = email + '|' + opt;
		if ( key === sent ) {
			return;
		}
		sent = key;
		var body = new URLSearchParams();
		body.append( 'action', 'digimail_cart' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'email', email );
		body.append( 'optin', opt );
		body.append( 'first_name', field( '#billing_first_name, #billing-first_name, #shipping-first_name' ) );
		fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).catch( function () {
			sent = '';
		} );
	}
	function later() {
		clearTimeout( timer );
		timer = setTimeout( report, 800 );
	}
	function notice() {
		var input = document.querySelector( '#billing_email, #email' );
		if ( ! input || ! cfg.notice || document.querySelector( '.digimail-cart-notice' ) ) {
			return;
		}
		var p = document.createElement( 'small' );
		p.className = 'digimail-cart-notice';
		p.style.cssText = 'display:block;margin-top:6px;opacity:.7;font-size:.8em;line-height:1.4;';
		p.textContent = cfg.notice;
		// Block checkout: the input box has a fixed height, so the note goes below it.
		var block = input.closest( '.wc-block-components-text-input' );
		if ( block ) {
			block.insertAdjacentElement( 'afterend', p );
		} else {
			( input.closest( '.form-row' ) || input.parentNode ).appendChild( p );
		}
	}

	document.addEventListener( 'change', function ( e ) {
		var t = e.target;
		if ( t && ( t.type === 'email' || t.id === 'billing_email' || t.type === 'checkbox' ) ) {
			later();
		}
	}, true );
	document.addEventListener( 'focusout', function ( e ) {
		if ( e.target && ( e.target.type === 'email' || e.target.id === 'billing_email' ) ) {
			later();
		}
	}, true );

	// The block checkout draws its fields after load.
	var tries = 0;
	var wait = setInterval( function () {
		notice();
		if ( document.querySelector( '.digimail-cart-notice' ) || ++tries > 40 ) {
			clearInterval( wait );
			later();
		}
	}, 250 );
} )();
