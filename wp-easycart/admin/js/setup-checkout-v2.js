/* WP EasyCart Admin — Settings › Checkout as a Store setup page ( 6.0.7 ): the phone and company questions, page links and the
   smallest order go to ecv2_setup_checkout ( noted for Recent changes ), which says what it did and draws the page again in place
   ( window.ecsu, setup-v2.js ); switches, chips and choice buttons save through setup-v2.js ( data-ecsu-set ). The smallest order is
   a switch first, then an amount in the store's money. Drafting a policy page makes a draft from the store's answers and links it;
   publishing asks first. The order statuses drawer is the settings page's own editor; closing it draws the chips again. */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', i18n: {} };
	var X = ( window.ecsu_chk_vars && window.ecsu_chk_vars.i18n ) || {};
	var T = V.i18n || {};

	if ( ! $( '#ecsu[data-area="checkout"]' ).length ) { return; }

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
		return $.post( V.ajax, $.extend( { action: 'ecv2_setup_checkout', nonce: V.nonce }, data ) ).then( function( r ) {
			if ( r && r.success ) { return r.data || {}; }
			return $.Deferred().reject( ( r && r.data && r.data.message ) ? r.data.message : ( T.failed || 'Request failed.' ) ).promise();
		}, function() {
			return $.Deferred().reject( T.failed || 'Request failed.' ).promise();
		} );
	}

	/* Say what was done and draw the page again in place. */
	function saved( $el ) {
		return function( d ) {
			return window.ecsu.saved( $.extend( { message: X.saved || 'Saved.' }, d ), $el );
		};
	}

	function run( $el, data ) {
		$el.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		send( data ).then( saved( $el ), function( msg ) {
			$el.prop( 'disabled', false ).removeAttr( 'aria-busy' );
			toast( msg, 'error' );
		} );
	}

	/* Pills ( set, ask ), Draft and Publish buttons, the smallest order's Save. */
	$( document ).on( 'click', 'button[data-ecsu-chk]', function() {
		var $btn = $( this );
		var what = String( $btn.data( 'ecsuChk' ) );
		if ( $btn.prop( 'disabled' ) || 'true' === $btn.attr( 'aria-pressed' ) ) { return; }
		var data = { do: what, key: String( $btn.data( 'key' ) || '' ), value: String( $btn.data( 'value' ) === undefined ? '' : $btn.data( 'value' ) ) };
		if ( 'set' === what || 'ask' === what ) {
			/* A pill shows chosen at once; quick changes of one question are saved in order. */
			window.ecsu.quick( $btn, what + ':' + data.key, function() { return send( data ); }, window.ecsu.pick( $btn ) );
			return;
		}
		if ( 'link_url' === what ) {
			data.value = String( $( '#co_url_' + data.key ).val() || '' ).trim();
		}
		if ( 'minimum' === what ) {
			data.value = String( $( '#ecsu_chk_minimum' ).val() || '' );
			data.key = 'on'; /* the amount box shows only while the switch is on: it needs an amount */
		}
		if ( 'publish' === what ) {
			confirmBox( X.publish_title || '', X.publish_text || '', X.publish_ok || '' ).then( function( ok ) {
				if ( ok ) { run( $btn, data ); }
			} );
			return;
		}
		run( $btn, data );
	} );

	/* Enter in an address box links it. */
	$( document ).on( 'keydown', '[data-policy-url] input', function( e ) {
		if ( 'Enter' === e.key ) {
			e.preventDefault();
			$( this ).siblings( 'button[data-ecsu-chk="link_url"]' ).trigger( 'click' );
		}
	} );

	/* Enter in the smallest order saves it. */
	$( document ).on( 'keydown', '#ecsu_chk_minimum', function( e ) {
		if ( 'Enter' === e.key ) {
			e.preventDefault();
			$( 'button[data-ecsu-chk="minimum"]' ).trigger( 'click' );
		}
	} );

	/* The smallest order: the switch shows the amount box ( saved with its own button ); turning it off with an amount saved saves none. */
	$( document ).on( 'change', '#ecsu_chk_min_on', function() {
		var $in = $( this ), on = $in.is( ':checked' ), $box = $( '#ecsu_chk_min_box' );
		$in.closest( '.ecst-toggle' ).toggleClass( 'is-on', on );
		$box.prop( 'hidden', ! on );
		if ( on ) {
			$( '#ecsu_chk_minimum' ).trigger( 'focus' );
			return;
		}
		if ( '1' !== String( $in.attr( 'data-saved' ) ) ) { return; }
		window.ecsu.quick( $in, 'minimum', function() { return send( { do: 'minimum', key: 'off', value: '' } ); }, function() {
			$in.prop( 'checked', true ).closest( '.ecst-toggle' ).addClass( 'is-on' );
			$box.prop( 'hidden', false );
		} );
	} );

	/* Switches save as they change. */
	$( document ).on( 'change', 'input[data-ecsu-chk="switch"]', function() {
		var $in = $( this ), on = $in.is( ':checked' ), key = String( $in.data( 'key' ) );
		window.ecsu.flip( $in, 'switch:' + key, function() { return send( { do: 'switch', key: key, value: on ? '1' : '0' } ); } );
	} );

	/* The order statuses drawer saved as it went: the chips follow once it closes. */
	document.addEventListener( 'close', function( e ) {
		if ( e.target && 'co_status_drawer' === e.target.id ) { window.ecsu.refresh( { focus: document.getElementById( 'co_status_open' ) } ); }
	}, true );

	/* Back from a Worth a look fix ( admin-post ): say so, and tidy the address. */
	$( function() {
		var done = /[?&]co_done=([a-z_]+)/.exec( window.location.search );
		if ( ! done ) { return; }
		if ( 'failed' === done[ 1 ] ) { toast( T.failed || 'The request failed.', 'error' ); } else { toast( X.done || 'Done.' ); }
		if ( window.history && window.history.replaceState ) {
			window.history.replaceState( null, '', window.location.href.replace( /([?&])co_done=[a-z_]+&?/, '$1' ).replace( /[?&]$/, '' ) );
		}
	} );

	/* A page picked to link instead. */
	$( document ).on( 'change', 'select[data-ecsu-chk="link"]', function() {
		var $sel = $( this ), id = String( $sel.val() || '' );
		if ( '' === id ) { return; }
		if ( 'url' === id ) { /* 6.0.7: an address instead of a page: the box under the tile */
			$sel.val( '' );
			$( '[data-policy-url="' + String( $sel.data( 'key' ) ) + '"]' ).prop( 'hidden', false ).find( 'input' ).trigger( 'focus' );
			return;
		}
		run( $sel, { do: 'link', key: String( $sel.data( 'key' ) ), value: id } );
	} );

	/* The way to pay picked first ( a radio group ): arrow keys move between the ways, Enter or Space picks ( setup-v2.js saves it ). */
	$( document ).on( 'keydown', '#ecsu .ecco-picks [role="radio"]', function( e ) {
		var step = ( 'ArrowRight' === e.key || 'ArrowDown' === e.key ) ? 1 : ( ( 'ArrowLeft' === e.key || 'ArrowUp' === e.key ) ? -1 : 0 );
		if ( ! step ) { return; }
		e.preventDefault();
		var $all = $( this ).closest( '[role="radiogroup"]' ).find( '[role="radio"]' ), i = $all.index( this );
		var $to = $all.eq( ( i + step + $all.length ) % $all.length );
		$all.attr( 'tabindex', '-1' );
		$to.attr( 'tabindex', '0' ).trigger( 'focus' );
	} );
}( jQuery ) );
