/**
 * The WP EasyCart Tabs window ( 6.0.9, wp_easycart_admin_tabs_offer ): any [data-ectb-open] opens #ectb_dialog, [data-ectb-close],
 * Escape or a click beside the window closes it, and the browser puts the focus back on the button. On a store that shares usage
 * data ( data-track holds a nonce ), an open and a press on the window's first button are counted as upsell context ext_tabs
 * ( wp_easycart_admin_tracking::ajax_upsell() ). Delegated, so buttons a setup page draws again keep working.
 */
( function() {
	'use strict';

	function dialog() {
		return document.getElementById( 'ectb_dialog' );
	}

	function track( what ) {
		var d = dialog();
		if ( ! d || ! d.getAttribute( 'data-track' ) || ! window.fetch || ! window.FormData ) {
			return;
		}
		try {
			var body = new window.FormData();
			body.append( 'action', 'ecv2_tracking_upsell' );
			body.append( 'nonce', d.getAttribute( 'data-track' ) );
			body.append( 'context', 'ext_tabs' );
			body.append( 'feature', d.getAttribute( 'data-where' ) || '' );
			body.append( 'what', what );
			window.fetch( d.getAttribute( 'data-ajax' ), { method: 'POST', body: body, credentials: 'same-origin' } ).catch( function() {} );
		} catch ( err ) { /* never in the way */ }
	}

	function open( from ) {
		var d = dialog();
		if ( ! d ) {
			return false;
		}
		if ( d.parentNode !== document.body ) {
			document.body.appendChild( d );
		}
		d.setAttribute( 'data-where', from.getAttribute( 'data-ectb-open' ) || '' );
		if ( 'function' === typeof d.showModal ) {
			if ( ! d.open ) {
				d.showModal();
			}
		} else {
			d.setAttribute( 'open', 'open' );
		}
		d.scrollTop = 0;
		var box = d.querySelector( '.ectb-box' );
		if ( box ) {
			box.scrollTop = 0;
		}
		var title = d.querySelector( '.ectb-title' );
		if ( title ) {
			title.setAttribute( 'tabindex', '-1' );
			title.focus();
		}
		track( 'open' );
		return true;
	}

	function close() {
		var d = dialog();
		if ( ! d ) {
			return;
		}
		if ( 'function' === typeof d.close ) {
			d.close();
		} else {
			d.removeAttribute( 'open' );
		}
	}

	document.addEventListener( 'click', function( e ) {
		var target = e.target;
		if ( ! target || ! target.closest ) {
			return;
		}
		var opener = target.closest( '[data-ectb-open]' );
		if ( opener ) {
			if ( open( opener ) ) {
				e.preventDefault();
			}
			return;
		}
		var d = dialog();
		if ( ! d ) {
			return;
		}
		if ( target.closest( '[data-ectb-close]' ) && d.contains( target ) ) {
			e.preventDefault();
			close();
			return;
		}
		if ( target === d ) {
			close(); /* the backdrop: the window's box fills the dialog, so only a click beside it lands on the dialog itself */
			return;
		}
		var go = target.closest( '[data-ectb-go]' );
		var state = go ? go.getAttribute( 'data-ectb-go' ) : '';
		if ( go && d.contains( go ) && ( 'upgrade' === state || 'renew' === state ) ) {
			track( 'premium' );
		}
	} );
}() );
