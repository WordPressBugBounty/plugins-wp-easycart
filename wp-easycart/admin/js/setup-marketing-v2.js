/* WP EasyCart Admin — Settings › Marketing ( 6.0.7 ): a switch writes its setting through the page that declares it ( ecv2_setup_marketing,
   noted for Recent changes ) and the page is drawn again in place ( window.ecsu, setup-v2.js ). What a switch shows to shoppers follows it
   at once in the card's preview; quick clicks on one control are saved in order ( window.ecsu.flip / quick ). "Who sends the reminders?"
   picks WP EasyCart or one connected email service. */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', i18n: {} };
	var M = window.ecmk_vars || {};
	var T = V.i18n || {};

	if ( ! $( '#ecsu[data-area="marketing"]' ).length ) { return; }

	function toast( msg, kind ) {
		if ( window.ecsu && window.ecsu.toast ) { window.ecsu.toast( msg, kind ); return; }
		if ( typeof window.ecv2_toast === 'function' ) { window.ecv2_toast( msg, kind || 'success' ); }
	}

	function send( data ) {
		return $.post( V.ajax, $.extend( { action: 'ecv2_setup_marketing', nonce: V.nonce }, data ) ).then( function( r ) {
			if ( r && r.success ) { return r.data || {}; }
			return $.Deferred().reject( ( r && r.data && r.data.message ) ? r.data.message : ( T.failed || 'Request failed.' ) ).promise();
		}, function() {
			return $.Deferred().reject( T.failed || 'Request failed.' ).promise();
		} );
	}

	/* What a switch shows before the page is drawn again: its part of the preview, and the list card's "no way to sign up". */
	function preview( key, on ) {
		$( '#ecsu [data-mk-part="' + key + '"]' ).prop( 'hidden', ! on );
		var $list = $( '#mk_list' );
		if ( $list.length ) {
			var any = $list.find( '[data-mk-switch]' ).filter( function() { return this.checked; } ).length > 0;
			$list.find( '[data-mk-when-none]' ).prop( 'hidden', any );
		}
	}

	$( document ).on( 'change', '#ecsu [data-mk-switch]', function() {
		var $in = $( this ), key = String( $in.attr( 'data-mk-switch' ) ), on = this.checked;
		preview( key, on );
		window.ecsu.flip( $in, 'set:' + key, function() { return send( { do: 'set', key: key, value: on ? '1' : '0' } ); } ).fail( function() {
			if ( ! window.ecsu.waiting( 'set:' + key ) ) { preview( key, ! on ); }
		} );
	} );

	$( document ).on( 'click', '#ecsu [data-mk-sender]', function() {
		var $b = $( this ), value = String( $b.attr( 'data-mk-sender' ) );
		if ( 'true' === $b.attr( 'aria-pressed' ) ) { return; }
		var undo = window.ecsu.pick( $b );
		window.ecsu.quick( $b, 'sender', function() { return send( { do: 'sender', value: value } ); }, undo );
	} );

	/* A Worth a look fix that went to the server and back says what it did once. */
	if ( M.done ) { toast( M.done, 'success' ); }
}( jQuery ) );
