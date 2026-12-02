/* WP EasyCart Admin: a Pro trial's first-year offer ( 6.0.9, wp_easycart_trial_offer ).
 * Keeps every clock ( [data-wpec-toffer-ends] ) current each minute by Connect's time, never this computer's, copies the code and
 * closes the bar for this person. The end itself is checked on wpeasycart.com's checkout: this only shows it. */
( function() {
	'use strict';
	var C = window.wpecTrialOffer || {};

	function fill( s, args ) {
		var i = 0;
		return String( s ).replace( /%(?:(\d+)\$)?([sd%])/g, function( m, n, k ) {
			if ( '%' === k ) { return '%'; }
			var v = n ? args[ n - 1 ] : args[ i++ ];
			return ( undefined === v || null === v ) ? '' : String( v );
		} );
	}
	function t( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return window.ecv2_t ? window.ecv2_t.apply( null, [ text ].concat( args ) ) : fill( text, args );
	}
	function tn( one, many, n ) {
		return window.ecv2_tn ? window.ecv2_tn( one, many, n ) : fill( 1 === n ? one : many, [ n ] );
	}

	/* The same words as wp_easycart_trial_offer::left_text(). */
	function leftText( s ) {
		s = Math.max( 0, Math.floor( s ) );
		var d = Math.floor( s / 86400 ), h = Math.floor( ( s % 86400 ) / 3600 ), m = Math.floor( ( s % 3600 ) / 60 );
		if ( d > 0 ) {
			var day = tn( '%d day', '%d days', d );
			if ( 0 === h ) { return t( '%s left', day ); }
			return t( '%1$s %2$s left', day, tn( '%d hour', '%d hours', h ) );
		}
		if ( h > 0 ) { return t( '%1$d h %2$d min left', h, m ); }
		if ( m > 0 ) { return t( '%d min left', m ); }
		return t( 'Less than a minute left' );
	}

	function nowSeconds() {
		return Date.now() / 1000;
	}

	/* Seconds left on one clock: Connect's end less Connect's now, which is this page's drawing time plus what has passed since. */
	function secondsLeft( el ) {
		if ( undefined === el.wpecOffset ) {
			el.wpecOffset = Number( el.getAttribute( 'data-wpec-toffer-now' ) ) - nowSeconds();
		}
		return Number( el.getAttribute( 'data-wpec-toffer-ends' ) ) - ( nowSeconds() + el.wpecOffset );
	}

	function tick() {
		var clocks = document.querySelectorAll( '[data-wpec-toffer-ends]' );
		Array.prototype.forEach.call( clocks, function( el ) {
			var left = secondsLeft( el );
			if ( left <= 0 ) {
				el.removeAttribute( 'data-wpec-toffer-ends' );
				if ( el.classList.contains( 'ecto-card' ) ) {
					el.classList.add( 'is-ended' );
					el.innerHTML = '';
					var p = document.createElement( 'p' );
					p.className = 'ecto-ended';
					p.textContent = t( 'This offer has ended.' );
					el.appendChild( p );
				} else {
					el.hidden = true;
				}
				return;
			}
			Array.prototype.forEach.call( el.querySelectorAll( '[data-wpec-toffer-left]' ), function( span ) {
				var text = leftText( left );
				if ( span.textContent !== text ) { span.textContent = text; }
			} );
		} );
	}

	function copied( button ) {
		var was = button.getAttribute( 'data-label' ) || button.textContent;
		button.setAttribute( 'data-label', was );
		button.textContent = t( 'Copied' );
		window.setTimeout( function() { button.textContent = was; }, 1600 );
	}

	function selectCode( button ) {
		var holder = button.parentNode && button.parentNode.querySelector( '[data-wpec-toffer-code]' );
		if ( ! holder || ! window.getSelection ) { return; }
		var range = document.createRange();
		range.selectNodeContents( holder );
		var sel = window.getSelection();
		sel.removeAllRanges();
		sel.addRange( range );
	}

	document.addEventListener( 'click', function( e ) {
		var copy = e.target.closest ? e.target.closest( '[data-wpec-toffer-copy]' ) : null;
		if ( copy ) {
			e.preventDefault();
			var code = copy.getAttribute( 'data-wpec-toffer-copy' );
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( code ).then( function() { copied( copy ); }, function() { selectCode( copy ); } );
			} else {
				selectCode( copy );
			}
			return;
		}
		var hide = e.target.closest ? e.target.closest( '[data-wpec-toffer-hide]' ) : null;
		if ( hide ) {
			e.preventDefault();
			var bar = hide.closest( '.ecto-bar' );
			if ( bar ) { bar.hidden = true; }
			if ( C.ajax && window.FormData && window.fetch ) {
				var body = new window.FormData();
				body.append( 'action', 'wp_easycart_trial_offer_hide' );
				body.append( 'nonce', C.nonce || '' );
				body.append( 'code', hide.getAttribute( 'data-wpec-toffer-hide' ) );
				window.fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).catch( function() {} );
			}
		}
	} );

	document.addEventListener( 'wpec:deferred-check', tick );
	if ( 'loading' === document.readyState ) { document.addEventListener( 'DOMContentLoaded', tick ); } else { tick(); }
	window.setInterval( tick, 20000 );

	window.wpecTrialOfferLeftText = leftText; /* for tests */
} )();
