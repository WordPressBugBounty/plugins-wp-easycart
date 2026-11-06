/* WP EasyCart Admin — Settings › Documents ( 6.0.7 ): a document's or part's Edit opens its box under the page
   ( details#ecst_group_<id> ), and an address ending in that id does the same. Preview is the Email page's dialog ( setup-emails-v2.js ). */
( function( $ ) {
	'use strict';

	if ( ! $( '#ecsu[data-area="documents"]' ).length ) { return; }

	function openGroup( id ) {
		var el = document.getElementById( 'ecst_group_' + id );
		if ( ! el ) { return false; }
		el.open = true;
		if ( window.ecst && window.ecst.scrollTo ) { window.ecst.scrollTo( el, 'start' ); } else { el.scrollIntoView( { behavior: 'smooth', block: 'start' } ); }
		var summary = el.querySelector( 'summary' );
		if ( summary ) { summary.focus( { preventScroll: true } ); }
		return true;
	}

	$( document ).on( 'click', '#ecsu [data-dc-open]', function( e ) {
		if ( openGroup( String( $( this ).attr( 'data-dc-open' ) ) ) ) { e.preventDefault(); }
	} );

	$( function() {
		var hash = String( window.location.hash || '' ).replace( /^#/, '' );
		if ( 0 === hash.indexOf( 'ecst_group_' ) ) { openGroup( hash.substring( 11 ) ); }
	} );
}( jQuery ) );
