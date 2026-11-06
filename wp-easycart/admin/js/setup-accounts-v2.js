/* WP EasyCart Admin — Settings › Accounts as a Store setup page ( 6.0.7 ): every choice goes to ecv2_setup_accounts ( noted for Recent
   changes ) and the page is drawn again in place ( window.ecsu, setup-v2.js ). A part switched on or off shows or hides in the form or
   menu beside it at once; quick clicks on one control are saved in order ( window.ecsu.quick / flip ). reCAPTCHA is set up in three
   steps: save the keys, tick a real box ( Google's script loads only then; the server checks it with the saved secret key ), switch it
   on. A field reached from the admin search ( &highlight= ) is pointed out. */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', i18n: {} };
	var X = ( window.ecac_vars && window.ecac_vars.i18n ) || {};
	var T = V.i18n || {};
	var captchaOpen = null;

	if ( ! $( '#ecsu[data-area="accounts"]' ).length ) { return; }

	function toast( msg, kind ) {
		if ( window.ecsu && window.ecsu.toast ) { window.ecsu.toast( msg, kind ); return; }
		if ( typeof window.ecv2_toast === 'function' ) { window.ecv2_toast( msg, kind || 'success' ); }
	}

	function send( data ) {
		return $.post( V.ajax, $.extend( { action: 'ecv2_setup_accounts', nonce: V.nonce }, data ) ).then( function( r ) {
			if ( r && r.success ) { return r.data || {}; }
			return $.Deferred().reject( ( r && r.data && r.data.message ) ? r.data.message : ( T.failed || 'Request failed.' ) ).promise();
		}, function() {
			return $.Deferred().reject( T.failed || 'Request failed.' ).promise();
		} );
	}

	/* What a choice shows beside it before the page is drawn again: parts of the form and menu, and notes for one value. */
	function preview( key, value ) {
		$( '#ecsu [data-ac-part="' + key + '"]' ).prop( 'hidden', '1' !== String( value ) );
		$( '#ecsu [data-ac-when^="' + key + '="]' ).each( function() {
			this.hidden = String( this.getAttribute( 'data-ac-when' ) ) !== key + '=' + value;
		} );
	}

	/* Switches. */
	$( document ).on( 'change', '#ecsu [data-ac-switch]', function() {
		var $in = $( this ), key = String( $in.attr( 'data-ac-switch' ) ), on = this.checked;
		preview( key, on ? '1' : '0' );
		window.ecsu.flip( $in, 'set:' + key, function() { return send( { do: 'set', key: key, value: on ? '1' : '0' } ); } ).fail( function() {
			if ( ! window.ecsu.waiting( 'set:' + key ) ) { preview( key, on ? '0' : '1' ); }
		} );
	} );

	/* Chips that add or remove a part of the form. */
	$( document ).on( 'click', '#ecsu [data-ac-chip]', function() {
		var $b = $( this ), key = String( $b.attr( 'data-ac-chip' ) ), on = 'true' !== $b.attr( 'aria-pressed' );
		$b.attr( 'aria-pressed', on ? 'true' : 'false' ).toggleClass( 'is-on', on );
		preview( key, on ? '1' : '0' );
		window.ecsu.quick( $b, 'set:' + key, function() { return send( { do: 'set', key: key, value: on ? '1' : '0' } ); }, function() {
			$b.attr( 'aria-pressed', on ? 'false' : 'true' ).toggleClass( 'is-on', ! on );
			preview( key, on ? '0' : '1' );
		} );
	} );

	/* Choice buttons: chosen at once, saved in order. */
	$( document ).on( 'click', '#ecsu [data-ac-set]', function() {
		var $b = $( this ), key = String( $b.attr( 'data-ac-set' ) ), value = String( $b.attr( 'data-ac-value' ) );
		if ( 'true' === $b.attr( 'aria-pressed' ) ) { return; }
		var was = $b.closest( '.ecsd2-seg' ).find( '[aria-pressed="true"]' ).attr( 'data-ac-value' );
		var undo = window.ecsu.pick( $b );
		preview( key, value );
		window.ecsu.quick( $b, 'set:' + key, function() { return send( { do: 'set', key: key, value: value } ); }, function() {
			undo();
			if ( undefined !== was ) { preview( key, String( was ) ); }
		} );
	} );

	/* reCAPTCHA, step 1: the keys. A secret left empty keeps the saved one. */
	function keysUnsaved() {
		var $t = $( '#ac_recaptcha_test' );
		return String( $( '#ac_recaptcha_site' ).val() || '' ).trim() !== String( $t.attr( 'data-site-key' ) || '' ) || '' !== window.ecsu.secret( '#ac_recaptcha_secret' );
	}
	$( document ).on( 'click', '#ecsu [data-ac-do="keys"]', function() {
		var $b = $( this );
		if ( $b.attr( 'aria-busy' ) ) { return; }
		captchaOpen = true;
		$b.attr( 'aria-busy', 'true' ).prop( 'disabled', true );
		send( { do: 'keys', site: String( $( '#ac_recaptcha_site' ).val() || '' ), secret: window.ecsu.secret( '#ac_recaptcha_secret' ) } ).then( function( d ) {
			/* Saved: the page drawn again keeps typed text it did not draw, so the secret is cleared ( never shown again ) and the site key
			   is what the page now holds. */
			var secret = document.getElementById( 'ac_recaptcha_secret' ), site = document.getElementById( 'ac_recaptcha_site' );
			if ( secret ) { secret.value = ''; secret.defaultValue = ''; }
			if ( site ) { site.defaultValue = site.value; }
			window.ecsu.saved( d, $b, { focus: document.getElementById( 'ac_recaptcha_run' ) } );
		}, function( msg ) {
			$b.removeAttr( 'aria-busy' ).prop( 'disabled', false );
			toast( msg, 'error' );
		} );
	} );
	$( document ).on( 'input', '#ac_recaptcha_site, #ac_recaptcha_secret', function() {
		var held = keysUnsaved();
		$( '#ac_recaptcha_run' ).prop( 'disabled', held || ! String( $( '#ac_recaptcha_test' ).attr( 'data-site-key' ) || '' ) );
		result( held ? ( X.unsaved || '' ) : '', 'warn' );
	} );
	$( document ).on( 'keydown', '#ac_recaptcha_site, #ac_recaptcha_secret', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); $( '#ac_recaptcha_save' ).trigger( 'click' ); }
	} );

	/* reCAPTCHA, step 2: a real box with the saved site key; Google's script loads only on this click. */
	var scriptState = 'none', waiting = [];
	function result( text, tone ) {
		$( '#ac_recaptcha_result' ).attr( 'class', 'ecpr-note' + ( tone ? ' is-' + tone : '' ) ).text( text || '' ).prop( 'hidden', ! text );
	}
	function withScript( then ) {
		if ( 'ready' === scriptState && window.grecaptcha && window.grecaptcha.render ) { then(); return; }
		waiting.push( then );
		if ( 'loading' === scriptState ) { return; }
		scriptState = 'loading';
		window.ecac_recaptcha_loaded = function() {
			scriptState = 'ready';
			var list = waiting;
			waiting = [];
			$.each( list, function( i, fn ) { fn(); } );
		};
		var s = document.createElement( 'script' );
		s.src = 'https://www.google.com/recaptcha/api.js?onload=ecac_recaptcha_loaded&render=explicit';
		s.async = true;
		s.onerror = function() { scriptState = 'none'; waiting = []; result( X.no_load, 'bad' ); };
		document.head.appendChild( s );
		setTimeout( function() {
			if ( 'loading' === scriptState ) { scriptState = 'none'; waiting = []; result( X.no_load, 'bad' ); }
		}, 15000 );
	}
	function check( token ) {
		var $t = $( '#ac_recaptcha_test' );
		result( X.checking, '' );
		$.post( V.ajax, { action: 'ecv2_recaptcha_test', nonce: $t.attr( 'data-nonce' ), token: token }, null, 'json' ).then( function( r ) {
			if ( r && r.success ) {
				captchaOpen = true;
				window.ecsu.saved( { message: ( r.data && r.data.message ) || X.saved }, $( '#ac_recaptcha_run' ), { focus: document.getElementById( 'ac_sw_ec_option_enable_recaptcha' ) } );
				return;
			}
			result( ( r && r.data && r.data.message ) || X.error, 'bad' );
			if ( window.grecaptcha && window.grecaptcha.reset ) { try { window.grecaptcha.reset(); } catch ( e ) { /* box gone */ } }
		}, function() {
			result( X.error, 'bad' );
		} );
	}
	$( document ).on( 'click', '#ac_recaptcha_run', function( e ) {
		e.preventDefault();
		var key = String( $( '#ac_recaptcha_test' ).attr( 'data-site-key' ) || '' );
		if ( ! key || keysUnsaved() ) { result( X.unsaved, 'warn' ); return; }
		var $box = $( '#ac_recaptcha_box' ).prop( 'hidden', false ).empty();
		result( X.loading, '' );
		withScript( function() {
			/* A fresh element each time: grecaptcha draws a box only once per element, and the key may have changed. */
			var el = $( '<div>' ).appendTo( $box.empty() )[ 0 ];
			result( '', '' );
			try {
				window.grecaptcha.render( el, {
					sitekey: key,
					callback: check,
					'expired-callback': function() { result( X.expired, 'warn' ); },
					'error-callback': function() { result( X.no_load, 'bad' ); }
				} );
			} catch ( err ) {
				result( X.error, 'bad' );
			}
		} );
	} );

	/* The setup steps stay open across redraws once opened ( or closed ) by hand. */
	/* toggle does not bubble: listen in the capture phase. */
	document.addEventListener( 'toggle', function( e ) {
		if ( e.target && 'ac_captcha_setup' === e.target.id ) { captchaOpen = e.target.open; }
	}, true );
	function restore() {
		var el = document.getElementById( 'ac_captcha_setup' );
		if ( el && null !== captchaOpen && el.open !== captchaOpen ) { el.open = captchaOpen; }
	}
	$( document ).on( 'ecsu:redrawn', restore );

	/* Reached from the admin search ( setup-v2.js points it out ): the reCAPTCHA keys sit in the steps box. */
	$( function() {
		var m = /[?&]highlight=([^&#]+)/.exec( window.location.search );
		if ( m && /recaptcha/.test( m[ 1 ] ) ) { captchaOpen = true; restore(); }
		/* Back from a Worth a look fix ( admin-post ): say what it did, and tidy the address. */
		var done = /[?&]ac_done=([a-z_]+)/.exec( window.location.search );
		if ( done ) {
			if ( 'failed' === done[ 1 ] ) { toast( T.failed || 'The request failed.', 'error' ); } else { toast( ( window.ecac_vars && window.ecac_vars.done ) || X.done || 'Done.' ); }
			if ( window.history && window.history.replaceState ) {
				window.history.replaceState( null, '', window.location.href.replace( /([?&])ac_done=[a-z_]+&?/, '$1' ).replace( /[?&]$/, '' ) );
			}
		}
	} );
}( jQuery ) );
