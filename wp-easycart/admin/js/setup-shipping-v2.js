/* WP EasyCart Admin — Shipping ( 6.0.7 ): the way and the rate mode, starter rates, free shipping over an amount, the weights grid, the
   default weight, the handling fee and express surcharge, and the test bench ( D8: a cart and an address priced as checkout prices
   them, each rate with how it was worked out, saved test carts run again after every change ). Each save goes to ecv2_setup_shipping,
   says it saved and draws the page again in place ( window.ecsu, setup-v2.js ); the bench keeps its cart across the redraw. */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', i18n: {} };
	var SV = window.ecsu_ship_vars || {};
	var S = SV.i18n || {};
	var T = V.i18n || {};

	function toast( msg, kind ) {
		if ( typeof window.ecv2_toast === 'function' ) {
			if ( ! document.getElementById( 'ecv2-toast-container' ) ) { $( '<div id="ecv2-toast-container" role="status" aria-live="polite"></div>' ).appendTo( 'body' ); }
			window.ecv2_toast( msg, kind || 'success' );
		}
	}

	function send( data ) {
		return $.post( V.ajax, $.extend( { action: 'ecv2_setup_shipping', nonce: V.nonce }, data ) ).then( function( r ) {
			if ( r && r.success ) { return r.data || {}; }
			return $.Deferred().reject( ( r && r.data && r.data.message ) ? r.data.message : ( T.failed || 'Request failed.' ) ).promise();
		}, function() {
			return $.Deferred().reject( T.failed || 'Request failed.' ).promise();
		} );
	}

	/* A save: say so and draw the page again in place ( focus goes back to the control used ). */
	function saved( $el, focus ) {
		return function( d ) {
			return window.ecsu.saved( $.extend( { message: S.saved || 'Saved.' }, d ), $el, { focus: focus || ( $el && $el[ 0 ] ) } );
		};
	}

	function busy( $el, on ) {
		$el.prop( 'disabled', on ).attr( 'aria-busy', on ? 'true' : null );
	}

	function esc( s ) {
		return $( '<i>' ).text( null == s ? '' : String( s ) ).html();
	}

	$( document ).on( 'click', '[data-ecsu-ship]', function() {
		var $btn = $( this );
		var what = $btn.data( 'ecsuShip' );
		if ( 'mode' === what ) {
			if ( 'true' === $btn.attr( 'aria-checked' ) ) { return; }
			/* Drawn chosen at once; quick changes are saved in order. */
			window.ecsu.quick( $btn, 'mode', function() { return send( { do: 'mode', value: $btn.data( 'value' ) || '' } ); }, window.ecsu.pick( $btn ), { focus: $btn[ 0 ] } );
			return;
		}
		if ( $btn.prop( 'disabled' ) ) { return; }
		busy( $btn, true );
		send( { do: what, value: $btn.data( 'value' ) || '' } ).then( saved( $btn ), function( msg ) {
			busy( $btn, false );
			toast( msg, 'error' );
		} );
	} );

	/* Arrow keys move between the rate types ( cards on the page, pills in the steps ), as a radio group does. */
	$( document ).on( 'keydown', '.ecsu-pills [role="radio"], .ecsp-modes [role="radio"]', function( e ) {
		var keys = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 };
		if ( ! keys[ e.key ] ) { return; }
		e.preventDefault();
		var $all = $( this ).closest( '.ecsu-pills, .ecsp-modes' ).find( '[role="radio"]' );
		var i = ( $all.index( this ) + keys[ e.key ] + $all.length ) % $all.length;
		$all.eq( i ).trigger( 'focus' );
	} );

	$( document ).on( 'submit', '[data-ecsu-ship-form]', function( e ) {
		e.preventDefault();
		var $form = $( this );
		var data = { do: $form.data( 'ecsuShipForm' ) };
		$.each( $form.serializeArray(), function( i, field ) { data[ field.name ] = field.value; } );
		var $btn = $form.find( '[type="submit"]' );
		var was = $form[ 0 ].contains( document.activeElement ) ? document.activeElement : $btn[ 0 ];
		busy( $btn, true );
		send( data ).then( saved( $btn, was ), function( msg ) {
			busy( $btn, false );
			toast( msg, 'error' );
		} );
	} );

	/* The handling fee, the express surcharge and the backup rate ( 6.0.8 ) save when they're left ( Enter too ). */
	var MONEY = { ecsp_handling: 'shipping_handling_rate', ecsp_express: 'shipping_expedite_rate', ecsp_backup_rate: 'ec_option_live_rate_backup_rate' };
	$( document ).on( 'change', '#ecsp_handling, #ecsp_express, #ecsp_backup_rate', function() {
		var $in = $( this ), key = MONEY[ this.id ], value = String( $in.val() || '' );
		if ( value === String( this.defaultValue ) ) { return; }
		window.ecsu.quick( $in, 'set:' + key, function() { return send( { do: 'set', key: key, value: value } ); }, function() {}, { focus: this } );
	} );
	$( document ).on( 'keydown', '#ecsp_handling, #ecsp_express, #ecsp_backup_rate', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); $( this ).trigger( 'change' ); }
	} );

	/* A link to a section of the declared Shipping settings page this page doesn't draw ( carrier accounts, zones, Royal Mail … ) opens
	   that page itself, at the section: every older link still lands. */
	( function() {
		var hash = String( window.location.hash || '' );
		var go = function( url ) {
			window.ecsuLeaving = true; /* setup-v2.js leaves the link to this */
			window.location.replace( url );
		};
		if ( SV.rates && '#ecst-sec-zones' === hash ) {
			go( SV.rates ); /* places are edited on Rates */
			return;
		}
		/* 6.0.7: what Carriers & labels holds opens there. */
		var moved = { '#ecst-sec-carriers': '#ecsc_accounts', '#ecst-sec-royal-mail': '#ecsc_carrier_royalmail', '#ecst-sec-fraktjakt': '#ecsc_carrier_fraktjakt', '#ecst-sec-ship-from': '#ecsc_carrier_fraktjakt', '#ecst-sec-boxes': '#ecsc_boxes', '#ecst-sec-delivery': '#ecsc_delivery' };
		if ( SV.carriers && moved[ hash ] ) {
			go( SV.carriers + moved[ hash ] );
			return;
		}
		/* A link to one setting ( &highlight= ) is setup-v2.js's: it points to the card that draws it, else opens this list. */
		if ( SV.all && /^#ecst-sec-/.test( hash ) && ! document.getElementById( hash.slice( 1 ) ) ) {
			go( SV.all + hash );
		}
	}() );

	/* ---- The test bench ---- */

	var bench = { mode: 'describe', lines: [], total: null, weight: null, quantity: null, country: null, state: null, zip: null, ran: false };
	var testSeq = 0;
	var last = null;

	function remember() {
		var $f = $( '#ecsp_test' );
		if ( ! $f.length ) { return; }
		bench.total = $f.find( '[name="total"]' ).val();
		bench.weight = $f.find( '[name="weight"]' ).val();
		bench.quantity = $f.find( '[name="quantity"]' ).val();
		bench.country = $f.find( '[name="country"]' ).val();
		bench.state = $f.find( '[name="state"]' ).val();
		bench.zip = $f.find( '[name="zip"]' ).val();
	}

	function restore() {
		var $f = $( '#ecsp_test' );
		if ( ! $f.length ) { return; }
		$.each( [ 'total', 'weight', 'quantity', 'state', 'zip' ], function( i, k ) {
			if ( null !== bench[ k ] && undefined !== bench[ k ] ) { $f.find( '[name="' + k + '"]' ).val( bench[ k ] ); }
		} );
		if ( bench.country && $f.find( '[name="country"] option[value="' + bench.country + '"]' ).length ) { $f.find( '[name="country"]' ).val( bench.country ); }
		setMode( bench.mode );
		drawLines();
	}

	function setMode( mode ) {
		bench.mode = mode;
		$( '#ecsp_test [data-ecsp-cart]' ).each( function() {
			var on = $( this ).attr( 'data-ecsp-cart' ) === mode;
			$( this ).attr( { 'aria-checked': on ? 'true' : 'false', tabindex: on ? null : '-1' } );
		} );
		$( '#ecsp_test [data-ecsp-part]' ).each( function() {
			this.hidden = $( this ).attr( 'data-ecsp-part' ) !== mode;
		} );
	}

	function drawLines() {
		var $list = $( '#ecsp_test_lines' );
		if ( ! $list.length ) { return; }
		var html = '';
		$.each( bench.lines, function( i, line ) {
			var id = 'ecsp_qty_' + line.id;
			html += '<li data-id="' + line.id + '"><span class="ecsp-line-name">' + esc( line.title ) + '<small>' + esc( line.sub || '' ) + '</small></span>' +
				'<input type="text" inputmode="numeric" class="ecsu-in ecsp-qty" id="' + id + '" value="' + esc( line.qty ) + '" aria-label="' + esc( ( S.quantity || 'Quantity of %s' ).replace( '%s', line.title ) ) + '">' +
				'<button type="button" class="ecsu-link" data-ecsp-unline="' + line.id + '">' + esc( S.remove || 'Remove' ) + '</button></li>';
		} );
		$list.html( html );
		$( '#ecsp_test_lines_empty' ).prop( 'hidden', bench.lines.length > 0 );
	}

	function cartOf() {
		if ( 'products' === bench.mode ) {
			return { items: $.map( bench.lines, function( line ) { return { product_id: line.id, quantity: parseInt( line.qty, 10 ) || 1 }; } ) };
		}
		var $f = $( '#ecsp_test' );
		return { total: $f.find( '[name="total"]' ).val() || '0', weight: $f.find( '[name="weight"]' ).val() || '0', quantity: $f.find( '[name="quantity"]' ).val() || '1' };
	}

	function placeOf() {
		var $f = $( '#ecsp_test' );
		return { country: $f.find( '[name="country"]' ).val() || '', state: $f.find( '[name="state"]' ).val() || '', zip: $f.find( '[name="zip"]' ).val() || '' };
	}

	function draw( r ) {
		var html = '';
		if ( r.cart || r.place ) {
			html += '<p class="ecsp-for">' + esc( r.cart ) + ' → ' + esc( r.place ) + '</p>';
		}
		if ( r.blocked ) {
			html += '<p class="ecsp-blocked">' + esc( r.blocked ) + '</p>';
		}
		if ( r.rates && r.rates.length ) {
			html += '<h3 class="ecsp-out-title">' + esc( S.rates || 'Checkout offers' ) + '</h3><ul class="ecsp-rates">';
			$.each( r.rates, function( i, rate ) {
				html += '<li><span class="ecsp-rate-head"><b>' + esc( rate.label ) + '</b><b class="ecsp-rate-price">' + esc( rate.price ) + '</b></span>' + ( rate.how ? '<span class="ecsp-how">' + esc( rate.how ) + '</span>' : '' ) + '</li>';
			} );
			html += '</ul>';
		}
		if ( r.notes && r.notes.length ) {
			html += '<ul class="ecsp-notes">';
			$.each( r.notes, function( i, note ) { html += '<li>' + esc( note ) + '</li>'; } );
			html += '</ul>';
		}
		if ( r.left_out && r.left_out.length ) {
			html += '<h3 class="ecsp-out-title">' + esc( S.left_out || 'Left out' ) + '</h3><ul class="ecsp-left">';
			$.each( r.left_out, function( i, left ) { html += '<li><b>' + esc( left.label ) + '</b> ' + esc( left.why ) + '</li>'; } );
			html += '</ul>';
		}
		if ( r.quotes ) {
			html += '<p class="ecsp-quotes">' + esc( ( S.quotes || '%s live quotes asked for.' ).replace( '%s', r.quotes ) ) + '</p>';
		}
		return html;
	}

	function test( live ) {
		var $form = $( '#ecsp_test' );
		if ( ! $form.length ) { return; }
		var mine = ++testSeq;
		var $out = $( '#ecsp_test_out' );
		if ( 'products' === bench.mode && ! bench.lines.length ) {
			$out.html( '<p class="ecsp-empty">' + esc( S.nothing || '' ) + '</p>' );
			$( '#ecsp_test_save' ).prop( 'hidden', true );
			return;
		}
		$out.attr( 'aria-busy', 'true' ).html( '<p class="ecsp-empty">' + esc( S.checking || 'Working it out…' ) + '</p>' );
		var cart = cartOf(), place = placeOf();
		send( { do: 'test', cart: JSON.stringify( cart ), place: JSON.stringify( place ), live: live ? 1 : 0 } ).then( function( d ) {
			if ( mine !== testSeq ) { return; }
			last = { cart: cart, place: place };
			bench.ran = true;
			$out.removeAttr( 'aria-busy' ).html( draw( d.result || {} ) );
			$( '#ecsp_test_save' ).prop( 'hidden', false );
		}, function( msg ) {
			if ( mine !== testSeq ) { return; }
			$out.removeAttr( 'aria-busy' ).html( '<p class="ecsp-blocked">' + esc( msg ) + '</p>' );
		} );
	}

	/* Saved test carts: run again ( never live ) to flag a price that moved. */
	function runSaved() {
		if ( ! $( '#ecsp_saved .ecsp-saved-list' ).length ) { return; }
		send( { do: 'test_run' } ).then( function( d ) {
			if ( d.saved ) { $( '#ecsp_saved' ).html( d.saved ); }
		} );
	}

	$( document ).on( 'click', '#ecsp_test [data-ecsp-cart]', function() {
		setMode( $( this ).attr( 'data-ecsp-cart' ) );
		$( this ).trigger( 'focus' );
		test( false );
	} );
	$( document ).on( 'keydown', '#ecsp_test [data-ecsp-cart]', function( e ) {
		if ( 'ArrowRight' !== e.key && 'ArrowLeft' !== e.key ) { return; }
		e.preventDefault();
		var next = 'describe' === bench.mode ? 'products' : 'describe';
		setMode( next );
		$( '#ecsp_test [data-ecsp-cart="' + next + '"]' ).trigger( 'focus' );
	} );
	$( document ).on( 'submit', '#ecsp_test', function( e ) {
		e.preventDefault();
		remember();
		test( '1' === String( $( this ).attr( 'data-live' ) ) );
	} );
	$( document ).on( 'change', '#ecsp_test select, #ecsp_test input:not( #ecsp_test_q )', function() {
		var $li = $( this ).closest( 'li[data-id]' );
		if ( $li.length ) {
			var id = parseInt( $li.attr( 'data-id' ), 10 );
			$.each( bench.lines, function( i, line ) { if ( line.id === id ) { line.qty = Math.max( 1, parseInt( $li.find( '.ecsp-qty' ).val(), 10 ) || 1 ); } } );
		}
		remember();
		if ( '1' !== String( $( '#ecsp_test' ).attr( 'data-live' ) ) ) { test( false ); }
	} );

	/* Finding products for the cart. */
	var findTimer = 0, findSeq = 0;
	$( document ).on( 'input', '#ecsp_test_q', function() {
		var q = String( $( this ).val() || '' ).trim();
		clearTimeout( findTimer );
		if ( q.length < 2 ) { $( '#ecsp_test_found' ).prop( 'hidden', true ).empty(); return; }
		findTimer = setTimeout( function() {
			var mine = ++findSeq;
			send( { do: 'products', q: q } ).then( function( d ) {
				if ( mine !== findSeq ) { return; }
				var html = '';
				$.each( d.products || [], function( i, p ) {
					html += '<li><button type="button" class="ecsp-pick" data-ecsp-add="' + p.id + '" data-title="' + esc( p.title ) + '" data-sub="' + esc( p.price + ' · ' + p.weight ) + '"><b>' + esc( p.title ) + '</b><small>' + esc( ( p.sku ? p.sku + ' · ' : '' ) + p.price + ' · ' + p.weight ) + '</small></button></li>';
				} );
				$( '#ecsp_test_found' ).html( html || '<li class="ecsp-empty">' + esc( S.none_found || '' ) + '</li>' ).prop( 'hidden', false );
			} );
		}, 250 );
	} );
	$( document ).on( 'click', '#ecsp_test [data-ecsp-add]', function() {
		var id = parseInt( $( this ).attr( 'data-ecsp-add' ), 10 ), found = false;
		$.each( bench.lines, function( i, line ) { if ( line.id === id ) { line.qty = ( parseInt( line.qty, 10 ) || 1 ) + 1; found = true; } } );
		if ( ! found ) { bench.lines.push( { id: id, title: $( this ).attr( 'data-title' ), sub: $( this ).attr( 'data-sub' ), qty: 1 } ); }
		$( '#ecsp_test_q' ).val( '' ).trigger( 'focus' );
		$( '#ecsp_test_found' ).prop( 'hidden', true ).empty();
		drawLines();
		test( false );
	} );
	$( document ).on( 'click', '#ecsp_test [data-ecsp-unline]', function() {
		var id = parseInt( $( this ).attr( 'data-ecsp-unline' ), 10 );
		bench.lines = $.grep( bench.lines, function( line ) { return line.id !== id; } );
		drawLines();
		$( '#ecsp_test_q' ).trigger( 'focus' );
		test( false );
	} );

	$( document ).on( 'click', '[data-ecsp-save]', function() {
		if ( ! last ) { return; }
		var $btn = $( this );
		busy( $btn, true );
		send( { do: 'test_save', name: $( '#ecsp_test_name' ).val() || '', cart: JSON.stringify( last.cart ), place: JSON.stringify( last.place ) } ).then( function( d ) {
			busy( $btn, false );
			$( '#ecsp_test_name' ).val( '' );
			if ( d.saved ) { $( '#ecsp_saved' ).html( d.saved ); }
			toast( S.added || 'Saved.' );
		}, function( msg ) {
			busy( $btn, false );
			toast( msg, 'error' );
		} );
	} );
	$( document ).on( 'click', '[data-ecsp-remove]', function() {
		var $btn = $( this );
		busy( $btn, true );
		send( { do: 'test_remove', id: $btn.attr( 'data-ecsp-remove' ) } ).then( function( d ) {
			if ( d.saved ) { $( '#ecsp_saved' ).html( d.saved ); }
			$( '#ecsp_saved' ).find( 'button' ).first().trigger( 'focus' );
			toast( S.removed || 'Removed.' );
		}, function( msg ) {
			busy( $btn, false );
			toast( msg, 'error' );
		} );
	} );
	/* Open a saved test cart in the bench. */
	$( document ).on( 'click', '[data-ecsp-load]', function() {
		var cart = {}, place = {};
		try { cart = JSON.parse( $( this ).attr( 'data-cart' ) || '{}' ); place = JSON.parse( $( this ).attr( 'data-place' ) || '{}' ); } catch ( err ) { return; }
		var $f = $( '#ecsp_test' );
		if ( cart.items && cart.items.length ) {
			bench.lines = $.map( cart.items, function( item ) { return { id: item.product_id, title: '#' + item.product_id, sub: '', qty: item.quantity }; } );
			setMode( 'products' );
			drawLines();
		} else {
			bench.lines = [];
			setMode( 'describe' );
			$f.find( '[name="total"]' ).val( cart.total );
			$f.find( '[name="weight"]' ).val( cart.weight );
			$f.find( '[name="quantity"]' ).val( cart.quantity );
		}
		$f.find( '[name="country"]' ).val( place.country || '' );
		$f.find( '[name="state"]' ).val( place.state || '' );
		$f.find( '[name="zip"]' ).val( place.zip || '' );
		remember();
		$f.find( '[type="submit"]' ).trigger( 'focus' );
		test( '1' === String( $f.attr( 'data-live' ) ) );
	} );

	/* The bench runs when the page opens and each time the page is drawn again ( a change: the saved carts run too ). Live rates only on a press. */
	function benchNow( changed ) {
		if ( ! $( '#ecsp_test' ).length ) { return; }
		restore();
		if ( '1' !== String( $( '#ecsp_test' ).attr( 'data-live' ) ) ) { test( false ); }
		if ( changed ) { runSaved(); }
	}
	$( function() { benchNow( true ); } );
	$( document ).on( 'ecsu:redrawn', function() { benchNow( true ); } );
}( jQuery ) );
