/* WP EasyCart Admin — Store setup › Emails and documents ( 6.0.7 ): the sender, the business details, the logo ( the media
   library ), switches and pills go to ecv2_setup_emails ( noted for Recent changes ), which says what it did and draws the page
   again in place ( window.ecsu, setup-v2.js ); the test receipt and Check again answer in place. Each email's and document's tile
   opens its preview in a wide dialog, drawn for the latest order, with tabs for the others and a phone width. 6.0.7: the card
   that leads the page ( setup guide, deliverability or troubleshooting ) opens the boxes under the page and sends its own test. */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', i18n: {} };
	var X = ( window.ecsu_mail_vars && window.ecsu_mail_vars.i18n ) || {};
	var T = V.i18n || {};

	/* 6.0.7: Settings › Documents draws the same preview dialog. */
	if ( ! $( '#ecsu[data-area="emails"], #ecsu[data-area="documents"]' ).length ) { return; }

	function toast( msg, kind ) {
		if ( typeof window.ecv2_toast === 'function' ) {
			if ( ! document.getElementById( 'ecv2-toast-container' ) ) { $( '<div id="ecv2-toast-container" role="status" aria-live="polite"></div>' ).appendTo( 'body' ); }
			window.ecv2_toast( msg, kind || 'success' );
		}
	}

	function send( data ) {
		return $.post( V.ajax, $.extend( { action: 'ecv2_setup_emails', nonce: V.nonce }, data ) ).then( function( r ) {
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

	function run( $el, data, reload ) {
		$el.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		return send( data ).then( function( d ) {
			if ( false === reload ) {
				$el.prop( 'disabled', false ).removeAttr( 'aria-busy' );
				toast( d.message || X.saved || 'Saved.' );
				return d;
			}
			saved( $el )( d );
			return d;
		}, function( msg ) {
			$el.prop( 'disabled', false ).removeAttr( 'aria-busy' );
			toast( msg, 'error' );
		} );
	}

	/* Account emails from the same address: the second box only when they are not. */
	$( document ).on( 'change', '#ecsu_mail_same', function() {
		$( '.ecsu-mail-account' ).prop( 'hidden', $( this ).is( ':checked' ) );
	} );

	$( document ).on( 'click', 'button[data-ecsu-mail]', function() {
		var $btn = $( this ), what = String( $btn.data( 'ecsuMail' ) );
		if ( $btn.prop( 'disabled' ) || 'true' === $btn.attr( 'aria-pressed' ) ) { return; }
		if ( 'sender' === what ) {
			run( $btn, {
				do: 'sender',
				from: String( $( '#ecsu_mail_from' ).val() || '' ),
				account: String( $( '#ecsu_mail_account' ).val() || '' ),
				same: $( '#ecsu_mail_same' ).is( ':checked' ) ? 1 : 0,
				copies: String( $( '#ecsu_mail_copies' ).val() || '' )
			} );
		} else if ( 'business' === what ) {
			var data = {
				do: 'business',
				name: String( $( '#ecsu_biz_name' ).val() || '' ),
				address: String( $( '#ecsu_biz_address' ).val() || '' ),
				tax: String( $( '#ecsu_biz_tax' ).val() || '' )
			};
			if ( $( '#ecsu_mail_signature' ).length ) { data.signature = String( $( '#ecsu_mail_signature' ).val() || '' ); }
			run( $btn, data );
		} else if ( 'test' === what ) {
			var label = $btn.text();
			$btn.text( X.sending || 'Sending…' );
			run( $btn, { do: 'test', value: String( $( String( $btn.data( 'to' ) || '#ecsu_mail_test_to' ) ).val() || '' ) } ).then( function( d ) {
				if ( ! d ) { $btn.text( label ); }
			} );
		} else if ( 'checks' === what ) {
			run( $btn, { do: 'checks' } );
		} else if ( 'logo' === what ) {
			if ( ! window.wp || ! window.wp.media ) { return; }
			var frame = window.wp.media( { title: X.logo_title || 'Choose your logo', button: { text: X.logo_use || 'Use this logo' }, library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function() {
				var pick = frame.state().get( 'selection' ).first();
				if ( pick ) { run( $btn, { do: 'logo', value: String( pick.get( 'id' ) ) } ); }
			} );
			frame.open();
		} else if ( 'logo_clear' === what ) {
			run( $btn, { do: 'logo', key: 'logo_clear', value: '0' } );
		} else if ( 'set' === what ) {
			var set = { do: 'set', key: String( $btn.data( 'key' ) || '' ), value: String( $btn.data( 'value' ) === undefined ? '' : $btn.data( 'value' ) ) };
			window.ecsu.quick( $btn, 'set:' + set.key, function() { return send( set ); }, window.ecsu.pick( $btn ) );
		}
	} );

	/* 6.0.7: a button or link to one of the boxes under the page ( details#ecst_group_<id>: the email log, the SMTP settings ) opens
	   it and goes there; so does an address ending in that id. */
	function openBox( id ) {
		var el = document.getElementById( 'ecst_group_' + id );
		if ( ! el ) { return false; }
		el.open = true;
		if ( window.ecst && window.ecst.scrollTo ) { window.ecst.scrollTo( el, 'start' ); } else { el.scrollIntoView( { behavior: 'smooth', block: 'start' } ); }
		var summary = el.querySelector( 'summary' );
		if ( summary ) { summary.focus( { preventScroll: true } ); }
		return true;
	}
	$( document ).on( 'click', '#ecsu [data-ecsu-mail-box]', function( e ) {
		if ( openBox( String( $( this ).attr( 'data-ecsu-mail-box' ) ) ) ) { e.preventDefault(); }
	} );
	if ( $( '#ecsu[data-area="emails"]' ).length ) {
		$( function() {
			var hash = String( window.location.hash || '' ).replace( /^#/, '' );
			if ( 0 === hash.indexOf( 'ecst_group_' ) ) { openBox( hash.substring( 11 ) ); }
		} );
	}

	/* The cart reminder's delay saves as it changes. */
	$( document ).on( 'change', 'select[data-ecsu-mail="days"]', function() {
		var $sel = $( this ), key = String( $sel.data( 'key' ) ), value = String( $sel.val() || '' );
		var was = $sel.find( 'option' ).filter( function() { return this.defaultSelected; } ).val();
		window.ecsu.quick( $sel, 'set:' + key, function() { return send( { do: 'set', key: key, value: value } ); }, function() {
			if ( undefined !== was ) { $sel.val( was ); }
		} );
	} );

	/* Switches save as they change. */
	$( document ).on( 'change', 'input[data-ecsu-mail="switch"]', function() {
		var $in = $( this ), on = $in.is( ':checked' ), key = String( $in.data( 'key' ) );
		window.ecsu.flip( $in, 'switch:' + key, function() { return send( { do: 'switch', key: key, value: on ? '1' : '0' } ); } );
	} );

	/* The preview: a tile opens the dialog on its email or document; the dialog's tabs draw the others, each for the latest order
	   ( kept once drawn, until the page is drawn again after a save ). */
	var drawn = {};
	$( document ).on( 'ecsu:redrawn', function() { drawn = {}; } );
	function show( type ) {
		var frame = document.getElementById( 'ecsu_mail_frame' ), $tab = $( '[data-ecsu-mail-pv="' + type + '"]' );
		if ( ! frame || ! $tab.length ) { return; }
		$tab.siblings().removeClass( 'is-on' ).attr( 'aria-pressed', 'false' );
		$tab.addClass( 'is-on' ).attr( 'aria-pressed', 'true' );
		$( '#ecsu_mail_dialog_title' ).text( $.trim( $tab.text() ) );
		if ( drawn[ type ] ) { frame.setAttribute( 'srcdoc', drawn[ type ] ); return; }
		$( frame ).attr( 'aria-busy', 'true' );
		send( { do: 'preview', key: type } ).then( function( d ) {
			drawn[ type ] = d.html || '';
			if ( 'true' === $tab.attr( 'aria-pressed' ) ) { frame.setAttribute( 'srcdoc', drawn[ type ] ); }
			$( frame ).removeAttr( 'aria-busy' );
		}, function( msg ) {
			$( frame ).removeAttr( 'aria-busy' );
			toast( msg, 'error' );
		} );
	}
	$( document ).on( 'click', '[data-ecsu-mail-open]', function() {
		var dialog = document.getElementById( 'ecsu_mail_dialog' );
		if ( ! dialog || 'function' !== typeof dialog.showModal ) { return; }
		dialog.showModal();
		show( String( $( this ).data( 'ecsuMailOpen' ) ) );
	} );
	$( document ).on( 'click', '[data-ecsu-mail-pv]', function() {
		if ( 'true' !== $( this ).attr( 'aria-pressed' ) ) { show( String( $( this ).data( 'ecsuMailPv' ) ) ); }
	} );
	$( document ).on( 'click', '[data-ecsu-mail-width]', function() {
		var width = String( $( this ).data( 'ecsuMailWidth' ) );
		$( this ).siblings().removeClass( 'is-on' ).attr( 'aria-pressed', 'false' );
		$( this ).addClass( 'is-on' ).attr( 'aria-pressed', 'true' );
		$( '#ecsu_mail_dialog' ).toggleClass( 'is-phone', 'phone' === width );
	} );

}( jQuery ) );
