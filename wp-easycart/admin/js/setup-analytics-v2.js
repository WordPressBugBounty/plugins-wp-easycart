/* WP EasyCart Admin — Settings › Analytics & ads ( 6.0.7 ): the consent choice, the order sources and store activity switches and the
   older Google fields' buttons save through ecv2_setup_analytics ( noted for Recent changes ) and the page is drawn again in place
   ( window.ecsu, setup-v2.js ). A Change button opens its tag's box under the page at the setting ( details#ecst_group_<id> ). The
   preview shows what one order sends, with the shopper's yes and without it. */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', i18n: {} };
	var A = window.ecan_vars || {};
	var T = V.i18n || {};

	if ( ! $( '#ecsu[data-area="analytics"]' ).length ) { return; }

	function toast( msg, kind ) {
		if ( window.ecsu && window.ecsu.toast ) { window.ecsu.toast( msg, kind ); return; }
		if ( typeof window.ecv2_toast === 'function' ) { window.ecv2_toast( msg, kind || 'success' ); }
	}

	function send( data ) {
		return $.post( V.ajax, $.extend( { action: 'ecv2_setup_analytics', nonce: V.nonce }, data ) ).then( function( r ) {
			if ( r && r.success ) { return r.data || {}; }
			return $.Deferred().reject( ( r && r.data && r.data.message ) ? r.data.message : ( T.failed || 'Request failed.' ) ).promise();
		}, function() {
			return $.Deferred().reject( T.failed || 'Request failed.' ).promise();
		} );
	}

	/* Do shoppers have to agree: a way ( radio ), the banner list, or a note's suggestion. */
	$( document ).on( 'click', '#ecsu [data-an-consent]', function() {
		var $b = $( this ), value = String( $b.attr( 'data-an-consent' ) );
		if ( 'true' === $b.attr( 'aria-checked' ) ) { return; }
		var undo = $b.is( '[role="radio"]' ) ? window.ecsu.pick( $b ) : null;
		window.ecsu.quick( $b, 'consent', function() { return send( { do: 'set', key: 'ec_option_marketing_consent', value: value } ); }, undo );
	} );
	/* Arrow keys move between the ways, Enter or Space picks. */
	$( document ).on( 'keydown', '#ecsu .ecan-ways [role="radio"]', function( e ) {
		var step = ( 'ArrowRight' === e.key || 'ArrowDown' === e.key ) ? 1 : ( ( 'ArrowLeft' === e.key || 'ArrowUp' === e.key ) ? -1 : 0 );
		if ( ! step ) { return; }
		e.preventDefault();
		var $all = $( this ).closest( '[role="radiogroup"]' ).find( '[role="radio"]' ), i = $all.index( this );
		var $to = $all.eq( ( i + step + $all.length ) % $all.length );
		$all.attr( 'tabindex', '-1' );
		$to.attr( 'tabindex', '0' ).trigger( 'focus' );
	} );
	$( document ).on( 'change', '#ecsu [data-an-banner]', function() {
		var $s = $( this ), value = String( $s.val() );
		window.ecsu.quick( $s, 'consent', function() { return send( { do: 'set', key: 'ec_option_marketing_consent', value: value } ); } );
	} );

	$( document ).on( 'change', '#ecsu [data-an-switch]', function() {
		var $in = $( this ), key = String( $in.attr( 'data-an-switch' ) ), on = this.checked;
		window.ecsu.flip( $in, 'set:' + key, function() { return send( { do: 'set', key: key, value: on ? '1' : '0' } ); } );
	} );

	$( document ).on( 'click', '#ecsu [data-an-do]', function() {
		var $b = $( this ), what = String( $b.attr( 'data-an-do' ) );
		window.ecsu.quick( $b, what, function() { return send( { do: what } ); } );
	} );

	/* The store page check takes a few seconds ( WordPress opens the page as a shopper would ). */
	$( document ).on( 'click', '#ecsu [data-an-check]', function() {
		var $b = $( this );
		if ( $b.prop( 'disabled' ) ) { return; }
		$b.prop( 'disabled', true ).attr( 'aria-busy', 'true' ).text( A.checking || 'Checking…' );
		send( { do: 'check' } ).then( function( d ) {
			window.ecsu.saved( d, $b );
		}, function( msg ) {
			$b.prop( 'disabled', false ).removeAttr( 'aria-busy' );
			toast( msg, 'error' );
		} );
	} );

	/* Open a tag's box and bring a setting in it into view. */
	function openGroup( id, key ) {
		var el = document.getElementById( 'ecst_group_' + id );
		if ( ! el ) { return false; }
		el.open = true;
		var row = key ? el.querySelector( '[data-key="' + key + '"]' ) : null;
		var target = row || el;
		if ( window.ecst && window.ecst.scrollTo ) { window.ecst.scrollTo( target, row ? 'center' : 'start' ); } else { target.scrollIntoView( { behavior: 'smooth', block: row ? 'center' : 'start' } ); }
		var field = row ? row.querySelector( 'input:not([type="hidden"]), select, textarea' ) : null;
		if ( field ) { field.focus( { preventScroll: true } ); } else {
			var summary = el.querySelector( 'summary' );
			if ( summary ) { summary.focus( { preventScroll: true } ); }
		}
		return true;
	}
	$( document ).on( 'click', '#ecsu [data-an-open]', function( e ) {
		if ( openGroup( String( $( this ).attr( 'data-an-open' ) ), String( $( this ).attr( 'data-an-key' ) || '' ) ) ) { e.preventDefault(); }
	} );

	/* What one order sends: with the shopper's yes, or before they answer. */
	$( document ).on( 'click', '#ecsu [data-an-answer-set]', function() {
		var $b = $( this ), answer = String( $b.attr( 'data-an-answer-set' ) ), $show = $b.closest( '[data-an-answer]' );
		$show.attr( 'data-an-answer', answer );
		$b.closest( '[role="group"]' ).find( '[data-an-answer-set]' ).attr( 'aria-pressed', 'false' );
		$b.attr( 'aria-pressed', 'true' );
		$show.find( '[data-an-when]' ).each( function() { this.hidden = $( this ).attr( 'data-an-when' ) !== answer; } );
	} );

	$( function() {
		var hash = String( window.location.hash || '' ).replace( /^#/, '' );
		if ( 0 === hash.indexOf( 'ecst_group_' ) ) { openGroup( hash.substring( 11 ), '' ); }
		if ( A.done ) { toast( A.done, 'success' ); }
	} );
}( jQuery ) );
