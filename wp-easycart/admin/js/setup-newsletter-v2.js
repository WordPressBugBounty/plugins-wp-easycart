/* WP EasyCart Admin — Settings › Email marketing ( 6.0.7 ): the sign-up switches write their setting through the page that declares it
   ( ecv2_setup_newsletter, noted for Recent changes ) and the page is drawn again in place ( window.ecsu, setup-v2.js ); the preview follows
   at once. A service's tile opens its box of settings under the page ( details#ecst_group_svc_<id> ), as does an address ending in that id. */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', i18n: {} };
	var T = V.i18n || {};

	if ( ! $( '#ecsu[data-area="newsletter"]' ).length ) { return; }

	function send( data ) {
		return $.post( V.ajax, $.extend( { action: 'ecv2_setup_newsletter', nonce: V.nonce }, data ) ).then( function( r ) {
			if ( r && r.success ) { return r.data || {}; }
			return $.Deferred().reject( ( r && r.data && r.data.message ) ? r.data.message : ( T.failed || 'Request failed.' ) ).promise();
		}, function() {
			return $.Deferred().reject( T.failed || 'Request failed.' ).promise();
		} );
	}

	/* What a switch shows before the page is drawn again: its part of the preview, and "no way to sign up". */
	function preview( key, on ) {
		$( '#ecsu [data-nl-part="' + key + '"]' ).prop( 'hidden', ! on );
		var any = $( '#ecsu [data-nl-switch]' ).filter( function() { return this.checked; } ).length > 0;
		$( '#ecsu [data-nl-none]' ).prop( 'hidden', any );
	}

	$( document ).on( 'change', '#ecsu [data-nl-switch]', function() {
		var $in = $( this ), key = String( $in.attr( 'data-nl-switch' ) ), on = this.checked;
		preview( key, on );
		window.ecsu.flip( $in, 'set:' + key, function() { return send( { do: 'set', key: key, value: on ? '1' : '0' } ); } ).fail( function() {
			if ( ! window.ecsu.waiting( 'set:' + key ) ) { preview( key, ! on ); }
		} );
	} );

	/* Open a service's box and bring it into view. */
	function openGroup( id, focus ) {
		var el = document.getElementById( 'ecst_group_' + id );
		if ( ! el ) { return false; }
		el.open = true;
		if ( window.ecst && window.ecst.scrollTo ) { window.ecst.scrollTo( el, 'start' ); } else { el.scrollIntoView( { behavior: 'smooth', block: 'start' } ); }
		if ( focus ) {
			var summary = el.querySelector( 'summary' );
			if ( summary ) { summary.focus( { preventScroll: true } ); }
		}
		return true;
	}

	$( document ).on( 'click', '#ecsu [data-nl-open]', function( e ) {
		if ( openGroup( String( $( this ).attr( 'data-nl-open' ) ), true ) ) { e.preventDefault(); }
	} );

	$( function() {
		var hash = String( window.location.hash || '' ).replace( /^#/, '' );
		if ( 0 === hash.indexOf( 'ecst_group_' ) ) { openGroup( hash.substring( 11 ), false ); }
	} );
}( jQuery ) );
