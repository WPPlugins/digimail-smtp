/**
 * DigiMail SMTP Dashboard widget: fills in the numbers after the page loads.
 */
( function () {
	var cfg = window.digimailSmtpWidget;
	var box = document.getElementById( 'digimail_smtp_widget' );
	if ( ! cfg || ! box || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}
	var fmt = function ( n ) {
		try {
			return Number( n || 0 ).toLocaleString( cfg.locale );
		} catch ( e ) {
			return String( n || 0 );
		}
	};
	var el = function ( k ) {
		return box.querySelector( '[data-dms="' + k + '"]' );
	};
	var set = function ( k, v ) {
		var e = el( k );
		if ( e ) {
			e.textContent = v;
		}
	};
	var fail = function () {
		var e = el( 'error' );
		if ( e ) {
			e.textContent = cfg.error;
			e.hidden = false;
		}
	};

	window.wp
		.apiFetch( { path: '/digimail-smtp/v1/stats?days=7' } )
		.then( function ( r ) {
			var sent = 0;
			var delivered = 0;
			var failed = 0;
			( r.days || [] ).forEach( function ( d ) {
				sent += d.sent;
				delivered += d.delivered;
				failed += d.failed;
			} );
			set( 'sent', fmt( sent ) );
			set( 'rate', sent ? Math.round( ( delivered / sent ) * 100 ) + '%' : '–' );
			set( 'failed', fmt( failed ) );
		} )
		.catch( fail );

	window.wp
		.apiFetch( { path: '/digimail-smtp/v1/state' } )
		.then( function ( r ) {
			var a = r && r.status && r.status.account;
			if ( ! a || ! a.monthly_limit ) {
				return;
			}
			var used = a.sent_month || 0;
			var pct = Math.min( 100, ( used / a.monthly_limit ) * 100 );
			var q = el( 'quota' );
			set( 'used', cfg.used.replace( '%1$s', fmt( used ) ).replace( '%2$s', fmt( a.monthly_limit ) ) );
			q.querySelector( '.dms-w-bar i' ).style.width = pct + '%';
			if ( pct >= 80 ) {
				q.className += pct >= 100 ? ' is-full' : ' is-near';
				var n = el( 'note' );
				n.textContent = pct >= 100 ? cfg.full : cfg.near;
				n.hidden = false;
			}
			q.hidden = false;
		} )
		.catch( function () {} );
} )();
