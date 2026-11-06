/**
 * WP EasyCart — Shipping › Carriers & labels ( 6.0.7 ).
 *
 * Delegated from the document, so the page keeps working after it draws itself again: the ship-from address saves for every carrier,
 * Test asks one carrier again, Check every carrier now asks them all; a carrier's details open in its drawer ( data-ecsu-open, the
 * settings engine's rows ). The switches and the Delivered status save through setup-v2.js ( data-ecsu-set ).
 *
 * Data: ecsc_vars ( wp_easycart_admin_setup_carriers::enqueue() ).
 */
( function( $ ) {
	'use strict';

	var V = window.ecsc_vars || { i18n: {} };
	var T = V.i18n || {};
	var ACTION = 'ecv2_setup_carriers';

	function E() { return window.ecsu; }

	$( document ).on( 'submit', '#ecsc_origin', function( e ) {
		e.preventDefault();
		var $form = $( this ), $btn = $( '#ecsc_origin_save' ), data = { do: 'origin' };
		$.each( [ 'street', 'city', 'state', 'zip', 'country' ], function( i, part ) {
			data[ part ] = String( $form.find( '[name="' + part + '"]' ).val() || '' );
		} );
		if ( ! data.zip.trim() || ! data.country ) {
			E().toast( T.need_zip || 'Enter the postcode and country parcels leave from.', 'error' );
			$form.find( '[name="zip"]' ).trigger( 'focus' );
			return;
		}
		E().busy( $btn, true );
		E().post( ACTION, data ).then( function( d ) {
			E().saved( d, $btn );
		}, function( msg ) {
			E().busy( $btn, false );
			E().toast( msg, 'error' );
		} );
	} );

	$( document ).on( 'click', '#ecsu [data-ecsc-test]', function() {
		var $btn = $( this ), carrier = String( $btn.attr( 'data-ecsc-test' ) );
		E().busy( $btn, true );
		$btn.text( T.testing || 'Asking…' );
		E().post( ACTION, { do: 'test', carrier: carrier } ).then( function( d ) {
			E().saved( d, $btn );
		}, function( msg ) {
			E().busy( $btn, false );
			E().toast( msg, 'error' );
		} );
	} );

	$( document ).on( 'click', '#ecsc_check_all', function() {
		var $btn = $( this );
		E().busy( $btn, true );
		$btn.text( T.checking || 'Checking every carrier…' );
		E().post( ACTION, { do: 'test_all' } ).then( function( d ) {
			E().saved( d, $btn );
		}, function( msg ) {
			E().busy( $btn, false );
			E().toast( msg, 'error' );
		} );
	} );

	/* A link to a carrier ( #ecsc_carrier_<key> ) opens its details when it isn't connected yet. */
	$( function() {
		var hash = String( window.location.hash || '' );
		var $row = /^#ecsc_carrier_[a-z]+$/.test( hash ) ? $( hash ) : $();
		if ( $row.length ) {
			$row[ 0 ].scrollIntoView( { block: 'center' } );
			$row.addClass( 'is-flash' );
			setTimeout( function() { $row.removeClass( 'is-flash' ); }, 2400 );
		}
	} );
}( jQuery ) );
