/* WP EasyCart Admin — Store setup › Payments ( 6.0.7 ): use a card processor, switch live and test, turn PayPal, Amazon Pay and bank
   transfer on or off, the wallet switches and the subscriptions answer. Each goes to ecv2_setup_payments ( noted for Recent changes ),
   says what it did and draws the page again in place ( window.ecsu, setup-v2.js ). Gateway settings open in Settings › Payment's drawer ( settings-payment-v2.js
   binds to this page too ), and Connect links leave for the provider and come back here. */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', i18n: {} };
	var X = ( window.ecsu_pay_vars && window.ecsu_pay_vars.i18n ) || {};
	var T = V.i18n || {};

	if ( ! $( '#ecsu[data-area="payments"]' ).length ) { return; }

	function toast( msg, kind ) {
		if ( typeof window.ecv2_toast === 'function' ) {
			if ( ! document.getElementById( 'ecv2-toast-container' ) ) { $( '<div id="ecv2-toast-container" role="status" aria-live="polite"></div>' ).appendTo( 'body' ); }
			window.ecv2_toast( msg, kind || 'success' );
		}
	}

	/* The V2 confirm dialog where the page has it, else the browser's own question. */
	function confirmBox( title, text, okLabel ) {
		if ( typeof window.ecv2_show_confirm === 'function' && $( '#ecv2-confirm-dialog' ).length ) {
			var $ok = $( '#ecv2-confirm-ok' ), was = $ok.text();
			var p = window.ecv2_show_confirm( title, text || '' );
			if ( okLabel && $ok.length ) {
				$ok.text( okLabel );
				p = p.then( function( ok ) { $ok.text( was ); return ok; } );
			}
			return p;
		}
		return Promise.resolve( window.confirm( title + ( text ? '\n\n' + text : '' ) ) );
	}

	function send( data ) {
		return $.post( V.ajax, $.extend( { action: 'ecv2_setup_payments', nonce: V.nonce }, data ) ).then( function( r ) {
			if ( r && r.success ) { return r.data || {}; }
			return $.Deferred().reject( ( r && r.data && r.data.message ) ? r.data.message : ( T.failed || 'Request failed.' ) ).promise();
		}, function() {
			return $.Deferred().reject( T.failed || 'Request failed.' ).promise();
		} );
	}

	function saved( $el ) {
		return function( d ) {
			return window.ecsu.saved( $.extend( { message: X.saved || 'Saved.' }, d ), $el );
		};
	}

	/* A card processor in use is replaced only after a question. */
	function question( what, gateway, value ) {
		var live = String( $( '#ecsu_pay_ways' ).data( 'live' ) || '' );
		if ( 'use' === what && live && live !== gateway && ( 'stripe_connect' === gateway || 'square' === gateway ) ) {
			return confirmBox( X.use_title || '', X.use_text || '', X.use_ok || '' );
		}
		if ( 'mode' === what && 'live' === value ) {
			return confirmBox( X.live || '', '', X.live_ok || '' );
		}
		if ( 'off' === what ) {
			return confirmBox( X.off || '', '', X.off_ok || '' );
		}
		return Promise.resolve( true );
	}

	$( document ).on( 'click', 'button[data-ecsu-pay]:not(.ecsu-way-seg-btn)', function() {
		var $btn = $( this );
		var what = String( $btn.data( 'ecsuPay' ) );
		var data = { do: what, gateway: String( $btn.data( 'gateway' ) || '' ), value: String( $btn.data( 'value' ) || '' ) };
		if ( $btn.prop( 'disabled' ) ) { return; }
		question( what, data.gateway, data.value ).then( function( ok ) {
			if ( ! ok ) { return; }
			$btn.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
			send( data ).then( saved( $btn ), function( msg ) {
				$btn.prop( 'disabled', false ).removeAttr( 'aria-busy' );
				toast( msg, 'error' );
			} );
		} );
	} );

	/* The wallet and button switches save as they change. */
	$( document ).on( 'change', 'input[data-ecsu-pay="switch"]', function() {
		var $in = $( this ), on = $in.is( ':checked' ), key = String( $in.data( 'key' ) );
		window.ecsu.flip( $in, 'switch:' + key, function() { return send( { do: 'switch', key: key, value: on ? '1' : '0' } ); } );
	} );
	/* 6.0.7 ( #788 ): bank transfer's switch turns the gateway on or off as its buttons did ( do use | off ). */
	$( document ).on( 'change', 'input[data-ecsu-pay="gateway"]', function() {
		var $in = $( this ), on = $in.is( ':checked' ), gateway = String( $in.data( 'gateway' ) );
		window.ecsu.flip( $in, 'gateway:' + gateway, function() { return send( { do: on ? 'use' : 'off', gateway: gateway } ); } );
	} );

	/* 6.0.7 ( Matt's review ): the card in use switches between live and test mode where both have an account. The choice shows at
	   once ( the button pressed, the card's banner: is-live / is-test ), going live asks first, and quick clicks are saved in order,
	   the last one winning ( window.ecsu.quick ); the page is then drawn again in place. */
	function paintMode( $card, value ) {
		$card.toggleClass( 'is-test', 'test' === value ).toggleClass( 'is-live', 'live' === value );
	}
	$( document ).on( 'click', '.ecsu-way-seg-btn[data-ecsu-pay="mode"]', function() {
		var $btn = $( this ), gateway = String( $btn.data( 'gateway' ) || '' ), value = String( $btn.data( 'value' ) || '' );
		if ( $btn.prop( 'disabled' ) || 'true' === $btn.attr( 'aria-pressed' ) || ! window.ecsu ) { return; }
		var $card = $btn.closest( '.ecsu-way' );
		question( 'mode', gateway, value ).then( function( ok ) {
			if ( ! ok ) { return; }
			var was = $card.hasClass( 'is-test' ) ? 'test' : 'live';
			var undo = window.ecsu.pick( $btn );
			paintMode( $card, value );
			window.ecsu.quick( $btn, 'mode:' + gateway, function() { return send( { do: 'mode', gateway: gateway, value: value } ); }, function() {
				undo();
				paintMode( $card, was );
			} );
		} );
	} );

	/* Change payment gateway ( 6.0.7, Matt's review ): with a card processor in use only its card shows; the button opens the others
	   under it ( Stripe, Square, Another gateway ) and Cancel or Escape closes them again, the focus back on the button. The panel
	   stays open across the page being drawn again ( a connection that failed, a switch ) until another processor is in use. */
	var changing = false, changeLive = '';
	function showChange( on, focus ) {
		var $panel = $( '#ecsu_pay_change' );
		if ( ! $panel.length ) { changing = false; return; }
		changing = on;
		changeLive = on ? String( $( '#ecsu_pay_ways' ).data( 'live' ) || '' ) : '';
		$panel.prop( 'hidden', ! on );
		$( '.ecsu-pay-change-btn' ).attr( 'aria-expanded', on ? 'true' : 'false' );
		if ( focus ) {
			( on ? $( '#ecsu_pay_change_title' ) : $( '.ecsu-pay-change-btn' ).first() ).trigger( 'focus' );
		}
	}
	$( document ).on( 'click', '.ecsu-pay-change-btn', function() {
		showChange( 'true' !== $( this ).attr( 'aria-expanded' ), true );
	} );
	$( document ).on( 'click', '#ecsu_pay_change .ecsu-pay-change-close', function() {
		showChange( false, true );
	} );
	$( document ).on( 'keydown', '#ecsu_pay_change', function( e ) {
		/* Another gateway's list closes itself first ( its own Escape ), and an open search box keeps Escape. */
		if ( 'Escape' !== e.key || e.isDefaultPrevented() || $( e.target ).closest( '.ecsu-combo.is-open, #ecsu_gw_pick' ).length ) { return; }
		e.preventDefault();
		showChange( false, true );
	} );
	$( document ).on( 'ecsu:redrawn', function() {
		var live = String( $( '#ecsu_pay_ways' ).data( 'live' ) || '' );
		if ( changing && live === changeLive ) {
			showChange( true, false );
		} else {
			changing = false;
			changeLive = '';
		}
	} );
	$( function() {
		if ( '#ecsu_pay_change' === window.location.hash ) { showChange( true, true ); }
		if ( $( '#ecsu_pay_change' ).length && ! $( '#ecsu_pay_change' ).prop( 'hidden' ) ) {
			changing = true;
			changeLive = String( $( '#ecsu_pay_ways' ).data( 'live' ) || '' );
		}
	} );

	/* Another gateway ( 6.0.7, Matt's review: "change to another gateway", then the list ): Use / Change to another gateway shows the
	   list with nothing chosen; Set it up waits for a choice and opens that gateway's drawer, whose "Save and turn on" makes it the card
	   processor. The list stays open across the page being drawn again, until the gateway chosen is the one in use. */
	var picking = false, picked = '';
	function syncPick() {
		var $sel = $( '#ecsu_pay_gateway' ), key = String( $sel.val() || '' );
		picked = key;
		$( '#ecsu_gw_pick .ecsu-gw-open' ).attr( 'data-ecpay-open', key ).data( 'ecpay-open', key ).prop( 'disabled', '' === key );
	}
	function showPick( on, focus ) {
		var $pick = $( '#ecsu_gw_pick' );
		if ( ! $pick.length ) { picking = false; return; }
		if ( on && $pick.closest( '#ecsu_pay_change' ).prop( 'hidden' ) ) { showChange( true, false ); }
		picking = on;
		$pick.prop( 'hidden', ! on );
		$pick.closest( '.ecsu-way' ).toggleClass( 'is-picking', on );
		$( '.ecsu-gw-reveal' ).attr( 'aria-expanded', on ? 'true' : 'false' ).prop( 'hidden', on ); /* the list has its own Cancel */
		if ( focus ) {
			var $to = on ? $( '#ecsu_pay_gateway_btn' ) : $( '.ecsu-gw-reveal' ).first();
			if ( on && ! $to.length ) { $to = $( '#ecsu_pay_gateway' ); }
			$to.trigger( 'focus' );
		}
	}
	$( document ).on( 'click', '.ecsu-gw-reveal', function() {
		showPick( 'true' !== $( this ).attr( 'aria-expanded' ), true );
	} );
	$( document ).on( 'click', '#ecsu_gw_pick .ecsu-gw-cancel', function() {
		showPick( false, true );
	} );
	$( document ).on( 'keydown', '#ecsu_gw_pick', function( e ) {
		if ( 'Escape' === e.key && ! $( e.target ).closest( '.ecsu-combo.is-open' ).length ) {
			e.preventDefault();
			showPick( false, true );
		}
	} );
	$( document ).on( 'change', '[data-ecsu-pay-pick]', syncPick );
	$( document ).on( 'ecsu:redrawn', function() {
		var was = picked;
		syncPick();
		if ( picking && String( $( '#ecsu_pay_ways' ).data( 'live' ) || '' ) !== was ) {
			showPick( true, false );
		} else {
			picking = false;
		}
	} );

	/* 6.0.7 ( D5 ): Every gateway is a dialog; a gateway chosen in it opens its own drawer ( or the plans ), so the dialog closes
	   first ( a modal dialog sits above everything ). settings-payment-v2.js opens the drawer from the same click. */
	$( document ).on( 'click', '#ecsu_pay_catalog .ecpay-tile, #ecsu_pay_catalog [data-ecpay-open], #ecsu_pay_catalog [data-ecpay-choose]', function() {
		var dlg = document.getElementById( 'ecsu_pay_catalog' );
		if ( dlg && dlg.open && 'function' === typeof dlg.close ) {
			dlg.close();
		}
	} );

	/* D13: a link with ?gateway=<key> ( Settings search, the older Payment page's links ) opens that gateway's drawer. */
	$( function() {
		var m = /[?&]gateway=([a-z0-9_\-]+)/i.exec( window.location.search );
		if ( ! m || ! window.ecpay || 'function' !== typeof window.ecpay.open ) { return; }
		var key = m[1].toLowerCase();
		if ( 'manual' === key ) {
			window.ecpay.openManual();
			return;
		}
		var $tile = $( '#ecsu_pay_catalog .ecpay-tile[data-gateway="' + key + '"]' ).first();
		var title = $.trim( $tile.find( '.ecpay-tile-text > b' ).first().clone().find( '.ecpay-rec' ).remove().end().text() ) || key;
		setTimeout( function() { window.ecpay.open( key, title ); }, 60 );
	} );
}( jQuery ) );
