/* WP EasyCart Admin — Settings › Bookings ( 6.0.8, bookings PR 4d ). The cards' switches, choices and selects save through setup-v2.js
   ( data-ecsu-set → ecv2_setup_bookings, do=set ). This adds the cancellation steps ( a row each: hours before → % back; any change
   saves the whole list, do=tiers ), "Use on every booking product" ( asked in place first, do=apply ) and "Mark them exempt"
   ( do=exempt ); each answer draws the page again ( window.ecsu.saved ). */
( function( $ ) {
	'use strict';

	var T = window.ecbs_text || {};

	if ( ! $( '#ecsu[data-area="bookings"]' ).length ) { return; }

	function send( data ) {
		return window.ecsu.post( 'ecv2_setup_bookings', data );
	}

	/* ---- The cancellation steps ---- */

	function tiers() {
		var out = [];
		$( '#bk_tiers .ecbs-tier' ).each( function() {
			var h = $( this ).find( '[data-bk-tier="hours"]' ).val(), r = $( this ).find( '[data-bk-tier="refund"]' ).val();
			if ( '' !== String( h ) && '' !== String( r ) && ! isNaN( h ) && ! isNaN( r ) ) {
				out.push( { hours: Math.max( 0, parseInt( h, 10 ) || 0 ), refund: Math.max( 0, Math.min( 100, parseInt( r, 10 ) || 0 ) ) } );
			}
		} );
		return out;
	}

	function saveTiers( $from ) {
		var list = tiers();
		if ( ! list.length ) { return; }
		window.ecsu.quick( $from, 'tiers', function() { return send( { do: 'tiers', tiers: JSON.stringify( list ) } ); }, null, { focus: null } );
	}

	$( document ).on( 'change', '#ecsu #bk_tiers [data-bk-tier]', function() {
		saveTiers( $( this ) );
	} );
	$( document ).on( 'keydown', '#ecsu #bk_tiers [data-bk-tier]', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); $( this ).trigger( 'change' ); }
	} );

	$( document ).on( 'click', '#ecsu [data-bk-tier-add]', function() {
		var $list = $( '#bk_tiers' ), $last = $list.find( '.ecbs-tier' ).last();
		var hours = parseInt( $last.find( '[data-bk-tier="hours"]' ).val(), 10 ) || 24;
		var $row  = $last.clone();
		var n     = $list.find( '.ecbs-tier' ).length;
		$row.find( 'input' ).each( function() {
			this.id = String( this.id ).replace( /_\d+_/, '_' + n + '_' );
		} );
		$row.find( '[data-bk-tier="hours"]' ).val( Math.max( 0, Math.floor( hours / 2 ) ) );
		$row.find( '[data-bk-tier="refund"]' ).val( 50 );
		$list.append( $row );
		$row.find( '[data-bk-tier="hours"]' ).trigger( 'focus' );
		saveTiers( $row.find( '[data-bk-tier="hours"]' ) );
	} );

	$( document ).on( 'click', '#ecsu [data-bk-tier-remove]', function() {
		var $list = $( '#bk_tiers' );
		if ( $list.find( '.ecbs-tier' ).length < 2 ) {
			window.ecsu.toast( T.keep || 'Keep at least one step, or switch off online cancellation.', 'error' );
			return;
		}
		var $add = $( '#ecsu [data-bk-tier-add]' );
		$( this ).closest( '.ecbs-tier' ).remove();
		saveTiers( $add );
	} );

	/* ---- Use on every booking product, asked in place ---- */

	function ask( $btn, words, run ) {
		var $wrap = $btn.closest( '.ecbs-apply' );
		if ( $wrap.find( '.ecbs-ask' ).length ) { return; }
		var $ask = $( '<span class="ecbs-ask" role="group"></span>' );
		$ask.append( $( '<span class="ecbs-ask-text"></span>' ).text( words ) );
		var $yes = $( '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary"></button>' ).text( T.yes || 'Yes, do it' );
		var $no  = $( '<button type="button" class="ecv2-btn ecv2-btn-sm"></button>' ).text( T.no || 'Cancel' );
		$ask.append( $yes, $no );
		$btn.prop( 'hidden', true ).after( $ask );
		$yes.trigger( 'focus' );
		$no.on( 'click', function() { $ask.remove(); $btn.prop( 'hidden', false ).trigger( 'focus' ); } );
		$yes.on( 'click', function() {
			window.ecsu.busy( $yes, true );
			run().then( function( d ) { window.ecsu.saved( d, $btn ); }, function( msg ) {
				window.ecsu.busy( $yes, false );
				window.ecsu.toast( msg, 'error' );
			} );
		} );
	}

	$( document ).on( 'click', '#ecsu [data-bk-apply]', function() {
		var $btn = $( this ), part = String( $btn.attr( 'data-bk-apply' ) );
		ask( $btn, ( $btn.closest( '[data-bk-follow]' ).length && T.confirm_follow ) || T.confirm || 'Put this on every booking product?', function() { return send( { do: 'apply', part: part } ); } );
	} );

	$( document ).on( 'click', '#ecsu [data-bk-exempt]', function() {
		var $btn = $( this );
		window.ecsu.busy( $btn, true );
		send( { do: 'exempt' } ).then( function( d ) { window.ecsu.saved( d, $btn ); }, function( msg ) {
			window.ecsu.busy( $btn, false );
			window.ecsu.toast( msg, 'error' );
		} );
	} );
}( jQuery ) );
