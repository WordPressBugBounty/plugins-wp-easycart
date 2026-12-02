/**
 * Settings › Design › Product listings: Use on all products ( 6.0.9, the product design plan PR 2, D7 ).
 *
 * The row ( #eclk_all, wp_easycart_admin_product_badge::store_look_html() ) asks in place before anything changes, then shows what
 * was done with Undo ( AJAX ecv2_card_look, kept in Recent changes ). A saved hover effect or frame sends the row as it now stands
 * ( the save reply's card_look ).
 */
( function( $ ) {
	'use strict';

	function row() {
		return $( '#eclk_all' );
	}

	function busy( $btn, on ) {
		$btn.prop( 'disabled', on ).attr( 'aria-busy', on ? 'true' : null );
	}

	function swap( html, focus ) {
		var $old = row();
		if ( ! $old.length || 'string' !== typeof html ) {
			return;
		}
		var $new = $( html );
		$old.replaceWith( $new );
		var $f = focus ? $new.find( focus ).first() : $();
		if ( $f.length ) {
			$f.trigger( 'focus' );
		} else {
			$new.attr( 'tabindex', '-1' ).trigger( 'focus' );
		}
	}

	function post( data, $btn, focus ) {
		busy( $btn, true );
		data.action = 'ecv2_card_look';
		data.nonce = row().attr( 'data-nonce' ) || '';
		$.post( window.ajaxurl, data ).done( function( r ) {
			if ( r && r.success && r.data ) {
				swap( r.data.html, focus );
				return;
			}
			busy( $btn, false );
			var msg = r && r.data && r.data.message ? r.data.message : '';
			row().find( '.eclk-all-error' ).remove();
			row().find( '.ecst-action-text' ).append( $( '<span class="eclk-all-error" role="alert"></span>' ).text( msg ) );
		} ).fail( function() {
			busy( $btn, false );
		} );
	}

	$( document ).on( 'click', '#eclk_all [data-eclk-all="ask"]', function() {
		$( this ).closest( '.eclk-all-actions' ).prop( 'hidden', true );
		$( '#eclk_all_ask' ).prop( 'hidden', false ).find( '[data-eclk-all="apply"]' ).trigger( 'focus' );
	} );

	$( document ).on( 'click', '#eclk_all [data-eclk-all="cancel"]', function() {
		$( '#eclk_all_ask' ).prop( 'hidden', true );
		row().find( '.eclk-all-actions' ).prop( 'hidden', false ).find( '[data-eclk-all="ask"]' ).trigger( 'focus' );
	} );

	$( document ).on( 'click', '#eclk_all [data-eclk-all="apply"]', function() {
		post( { 'do': 'apply' }, $( this ), '[data-eclk-all="undo"]' );
	} );

	$( document ).on( 'click', '#eclk_all [data-eclk-all="undo"]', function() {
		post( { 'do': 'undo', batch: $( this ).attr( 'data-batch' ) || '' }, $( this ), '' );
	} );

	/* The store's hover effect or frame was saved: the row as it now stands. */
	$( document ).on( 'ecst:saved', function( e, d, keys ) {
		if ( d && 'string' === typeof d.card_look ) {
			var $old = row();
			if ( $old.length ) {
				$old.replaceWith( d.card_look );
			}
		}
	} );
}( jQuery ) );
