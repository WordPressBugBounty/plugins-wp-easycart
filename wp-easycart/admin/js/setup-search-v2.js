/* WP EasyCart Admin — Settings › Search & AI ( 6.0.7 ): the product data switch saves through ecv2_setup_search ( noted for Recent
   changes ) and the page is drawn again in place ( window.ecsu, setup-v2.js ); Check again reads robots.txt again. A Change button opens
   its part's box under the page ( details#ecst_group_search_<id> ), at a setting when it names one. */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', i18n: {} };
	var T = V.i18n || {};

	if ( ! $( '#ecsu[data-area="search"]' ).length ) { return; }

	function send( data ) {
		return $.post( V.ajax, $.extend( { action: 'ecv2_setup_search', nonce: V.nonce }, data ) ).then( function( r ) {
			if ( r && r.success ) { return r.data || {}; }
			return $.Deferred().reject( ( r && r.data && r.data.message ) ? r.data.message : ( T.failed || 'Request failed.' ) ).promise();
		}, function() {
			return $.Deferred().reject( T.failed || 'Request failed.' ).promise();
		} );
	}

	$( document ).on( 'change', '#ecsu [data-se-switch]', function() {
		var $in = $( this ), key = String( $in.attr( 'data-se-switch' ) ), on = this.checked;
		window.ecsu.flip( $in, 'set:' + key, function() { return send( { do: 'set', key: key, value: on ? '1' : '0' } ); } );
	} );

	$( document ).on( 'click', '#ecsu [data-se-check]', function() {
		var $b = $( this );
		window.ecsu.quick( $b, 'check', function() { return send( { do: 'check' } ); } );
	} );

	function openGroup( id, key ) {
		var el = document.getElementById( 'ecst_group_' + id );
		if ( ! el ) { return false; }
		el.open = true;
		var row = key ? el.querySelector( '[data-key="' + key + '"]' ) : null;
		var target = row || el;
		if ( window.ecst && window.ecst.scrollTo ) { window.ecst.scrollTo( target, row ? 'center' : 'start' ); } else { target.scrollIntoView( { behavior: 'smooth', block: row ? 'center' : 'start' } ); }
		var field = row ? row.querySelector( 'input:not([type="hidden"]), select, textarea, button' ) : null;
		if ( field ) { field.focus( { preventScroll: true } ); } else {
			var summary = el.querySelector( 'summary' );
			if ( summary ) { summary.focus( { preventScroll: true } ); }
		}
		return true;
	}
	$( document ).on( 'click', '#ecsu [data-se-open]', function( e ) {
		if ( openGroup( String( $( this ).attr( 'data-se-open' ) ), String( $( this ).attr( 'data-se-key' ) || '' ) ) ) { e.preventDefault(); }
	} );

	$( function() {
		var hash = String( window.location.hash || '' ).replace( /^#/, '' );
		if ( 0 === hash.indexOf( 'ecst_group_' ) ) { openGroup( hash.substring( 11 ), '' ); }
	} );
}( jQuery ) );
