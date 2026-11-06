/* WP EasyCart Admin — Settings › Taxes ( 6.0.7 ): Apply or keep the recommendation ( its choices are redrawn by settings-tax-v2.js ),
   use a tax service, stop charging tax, the switches on the rates card ( setup-v2.js's data-ecsu-set ), Check a VAT number and Canada's
   new rates. Each save goes to ecv2_setup_tax, says it saved and draws the page again in place ( window.ecsu, setup-v2.js ). See what
   changes opens the recommendation in a dialog while the page holds no step for it ( a tax service or no tax in use ). */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', i18n: {} };
	var X = ( window.ecsu_tax_vars && window.ecsu_tax_vars.i18n ) || {};
	var T = V.i18n || {};

	function toast( msg, kind ) {
		if ( typeof window.ecv2_toast === 'function' ) {
			if ( ! document.getElementById( 'ecv2-toast-container' ) ) { $( '<div id="ecv2-toast-container" role="status" aria-live="polite"></div>' ).appendTo( 'body' ); }
			window.ecv2_toast( msg, kind || 'success' );
		}
	}

	/* The V2 confirm dialog ( catalog-v2.js ); okLabel names its primary button for this question. */
	function confirmBox( title, text, okLabel ) {
		if ( typeof window.ecv2_show_confirm === 'function' ) {
			var $ok = $( '#ecv2-confirm-ok' ), was = $ok.text();
			var p = window.ecv2_show_confirm( title, text );
			$ok = $( '#ecv2-confirm-ok' );
			if ( okLabel && $ok.length ) {
				was = was || $ok.text();
				$ok.text( okLabel );
				p = p.then( function( ok ) { $ok.text( was ); return ok; } );
			}
			return p;
		}
		return Promise.resolve( true );
	}

	function send( data ) {
		return $.post( V.ajax, $.extend( { action: 'ecv2_setup_tax', nonce: V.nonce }, data ) ).then( function( r ) {
			if ( r && r.success ) { return r.data || {}; }
			return $.Deferred().reject( ( r && r.data && r.data.message ) ? r.data.message : ( T.failed || 'Request failed.' ) ).promise();
		}, function() {
			return $.Deferred().reject( T.failed || 'Request failed.' ).promise();
		} );
	}

	function saved( $el ) {
		return function( d ) {
			var dialog = document.getElementById( 'ecsu_tax_rec_dialog' );
			if ( dialog && dialog.open ) { dialog.close(); }
			return window.ecsu.saved( $.extend( { message: X.saved || 'Saved.' }, d ), $el, { fallback: '#ecsu_tax_ways_title' } );
		};
	}

	/* See what changes: the recommendation's step on the page, else its dialog. */
	$( document ).on( 'click', '[data-ecsu-tax-open], a[href$="#ecsu_step_recommended"]', function( e ) {
		var dialog = document.getElementById( 'ecsu_tax_rec_dialog' ), $step = $( '#ecsu_step_recommended' );
		if ( $step.length ) {
			e.preventDefault();
			$step[ 0 ].scrollIntoView( { behavior: 'smooth', block: 'start' } );
			var $first = $step.find( 'select, input:not([type=hidden]), button' ).filter( ':visible' ).first();
			if ( $first.length ) { $first[ 0 ].focus( { preventScroll: true } ); }
			return;
		}
		if ( dialog && 'function' === typeof dialog.showModal ) {
			e.preventDefault();
			dialog.showModal();
		}
	} );

	/* 6.0.7 ( Payments and Taxes plan, D10 ): Check a VAT number answers under the box, as checkout would; nothing is saved. */
	function vatCheck() {
		var $btn = $( '#ecsu_tax_system [data-ecsu-tax="vat_check"]' ), $out = $( '#ecsu_tax_vat_out' );
		var number = $.trim( String( $( '#ecsu_tax_vat_number' ).val() || '' ) );
		$btn.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		$out.prop( 'hidden', false ).removeClass( 'is-ok is-bad' ).text( X.checking || 'Checking…' );
		send( { do: 'vat_check', input: number } ).then( function( d ) {
			$out.addClass( d.ok ? 'is-ok' : 'is-bad' ).text( d.message || '' );
		}, function( msg ) {
			$out.addClass( 'is-bad' ).text( msg );
		} ).always( function() {
			$btn.prop( 'disabled', false ).removeAttr( 'aria-busy' );
		} );
	}
	$( document ).on( 'keydown', '#ecsu_tax_vat_number', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); vatCheck(); }
	} );

	/* Canada's grid: Use today's rates ( an inline settings action on Settings › Taxes ) goes through this page here. */
	$( document ).on( 'click', '#ecsu_tax_system [data-action="canada_current_rates"]', function( e ) {
		var $btn = $( this );
		e.preventDefault();
		confirmBox( X.canada_title || '', X.canada_text || '', X.canada_ok || '' ).then( function( ok ) {
			if ( ! ok ) { return; }
			$btn.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
			send( { do: 'canada_rates' } ).then( saved( $btn ), function( msg ) {
				$btn.prop( 'disabled', false ).removeAttr( 'aria-busy' );
				toast( msg, 'error' );
			} );
		} );
	} );

	/* A rate saved in one of the editors ( settings-tax-v2.js ): the summary, Worth a look and what a shopper pays follow. The card
	   itself is left as it is, so a row being typed in keeps what was typed. */
	$( document ).on( 'ectx:saved', function() {
		if ( window.ecsu && $( '#ecsu[data-area="tax"]' ).length ) { window.ecsu.refresh( { restoreFocus: false, skip: [ 'main' ] } ); }
	} );

	/* D13: a link to one of Settings › Taxes' sections lands on this page's card for it, else on the declared list ( on load, and for a
	   link on this page ). */
	function sectionLink() {
		if ( ! $( '#ecsu[data-area="tax"]' ).length ) { return; }
		var hash = String( window.location.hash || '' );
		if ( 0 !== hash.indexOf( '#ecst-sec-' ) ) { return; }
		var kind = String( $( '#ecsu_tax_system' ).attr( 'data-kind' ) || '' ), sec = hash.slice( 10 );
		var here = { state: 'us', canada: 'canada', vat: 'vat', country: 'country' };
		/* 6.0.7: the card is pointed out ( setup-v2.css ) and the address names it. */
		var show = function( id ) {
			var $card = $( '#' + id );
			$card[ 0 ].scrollIntoView( { block: 'start' } );
			$card.removeClass( 'is-ecsu-flash' );
			setTimeout( function() { $card.addClass( 'is-ecsu-flash' ); }, 30 );
			setTimeout( function() { $card.removeClass( 'is-ecsu-flash' ); }, 2600 );
			if ( window.history && window.history.replaceState ) { window.history.replaceState( null, '', window.location.href.replace( /#.*$/, '' ) + '#' + id ); }
		};
		if ( here[ sec ] && here[ sec ] === kind ) {
			show( 'ecsu_tax_system' );
			return;
		}
		if ( 'setup' === sec || 'collect' === sec ) { return; }
		if ( 'automated' === sec && $( '#ecst_group_taxjar, #ecst_group_taxcloud' ).length ) {
			show( 'ecsu_tax_ways' );
			return;
		}
		var url = window.location.href.replace( /#.*$/, '' );
		window.ecsuLeaving = true; /* setup-v2.js leaves the link to this */
		window.location.replace( url + ( /[?&]view=all/.test( url ) ? '' : '&view=all' ) + hash );
	}
	$( sectionLink );
	$( window ).on( 'hashchange', sectionLink );

	$( document ).on( 'click', '[data-ecsu-tax]', function() {
		var $btn = $( this );
		var what = $btn.data( 'ecsuTax' );
		if ( 'vat_check' === what ) { vatCheck(); return; }
		var data = { do: what, value: $btn.data( 'value' ) || '' };
		var ask = Promise.resolve( true );
		if ( 'apply' === what ) {
			data.input = $( '#ectx_setup .ecst-action-input' ).val() || '';
			var service = String( $btn.attr( 'data-service' ) || '' );
			/* The dialog says what Apply does: it is the question ( a confirm box would open behind the modal dialog ). */
			ask = $btn.closest( 'dialog' ).length ? Promise.resolve( true ) : confirmBox( X.apply_title || '', service && X.apply_service ? X.apply_service.replace( '%s', service ) : ( X.apply_text || '' ), X.apply_ok || '' );
		} else if ( 'none' === what ) {
			ask = confirmBox( X.none_title || '', X.none_text || '', X.none_ok || '' );
		}
		ask.then( function( ok ) {
			if ( ! ok ) { return; }
			$btn.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
			send( data ).then( saved( $btn ), function( msg ) {
				$btn.prop( 'disabled', false ).removeAttr( 'aria-busy' );
				toast( msg, 'error' );
			} );
		} );
	} );

	/* ---- What a shopper pays: the test addresses ( 6.0.7, D11 ) ----
	   One address shows at a time ( the one chosen stays chosen when the page draws itself again ); looking at one marked Moved
	   remembers its new total. Adding, removing and the sample order draw the column again; Ask asks the tax service for one address. */
	var chosen = '';
	function choose( id, look ) {
		var $list = $( '#ecsu_tax_test .ecsu-tax-addr' );
		if ( ! $list.length ) { return; }
		var $btn = $list.filter( function() { return String( $( this ).attr( 'data-addr' ) ) === id; } );
		if ( ! $btn.length ) {
			$btn = $list.filter( '.is-moved' ).first();
			$btn = $btn.length ? $btn : $list.first();
		}
		chosen = String( $btn.attr( 'data-addr' ) );
		$list.attr( 'aria-pressed', 'false' ).removeClass( 'is-on' );
		$btn.attr( 'aria-pressed', 'true' ).addClass( 'is-on' );
		$( '#ecsu_tax_test .ecsu-tax-detail' ).each( function() { this.hidden = String( $( this ).attr( 'data-addr' ) ) !== chosen; } );
		if ( look && $btn.hasClass( 'is-moved' ) ) {
			$btn.removeClass( 'is-moved' ).find( '.ecsu-chip' ).remove();
			send( { do: 'test_seen', id: chosen } );
		}
	}
	function redrawColumn( msg ) {
		if ( msg ) { toast( msg ); }
		if ( window.ecsu ) { window.ecsu.refresh( { restoreFocus: false, skip: [ 'main' ] } ); }
	}
	$( function() { choose( '', false ); } );
	$( document ).on( 'ecsu:redrawn', function() { choose( chosen, false ); } );
	$( document ).on( 'click', '#ecsu_tax_test .ecsu-tax-addr', function() { choose( String( $( this ).attr( 'data-addr' ) ), true ); } );
	$( document ).on( 'click', '[data-ecsu-tax-addr]', function() {
		var $btn = $( this ), what = String( $btn.attr( 'data-ecsu-tax-addr' ) );
		var id = String( $btn.closest( '.ecsu-tax-detail' ).attr( 'data-addr' ) || '' );
		var data = { do: 'test_' + what, id: id };
		if ( 'save' === what ) {
			data.country = $( '#ecsu_tax_new_country' ).val() || '';
			data.state = $.trim( String( $( '#ecsu_tax_new_state' ).val() || '' ) );
			data.zip = $.trim( String( $( '#ecsu_tax_new_zip' ).val() || '' ) );
			data.city = $.trim( String( $( '#ecsu_tax_new_city' ).val() || '' ) );
			data.business = $( '#ecsu_tax_new_business' ).is( ':checked' ) ? 1 : '';
		} else if ( 'sample' === what ) {
			data.product_id = $( '#ecsu_tax_sample_product' ).val() || 0;
		}
		$btn.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		/* 6.0.7 ( Matt: Ask Avalara AvaTax waited without a word ): the button and the answer say it is asking. */
		var label = $btn.text();
		if ( 'ask' === what ) {
			var asking = String( $btn.attr( 'data-asking' ) || X.asking || 'Asking…' );
			$btn.addClass( 'is-asking' ).html( '<span class="ecsu-tax-spin" aria-hidden="true"></span>' ).append( document.createTextNode( asking ) );
			$btn.closest( '.ecsu-tax-detail' ).find( '.ecsu-tax-answer' ).html( $( '<p class="ecsu-tax-asked is-asking" role="status"></p>' ).text( asking ) );
		}
		send( data ).then( function( d ) {
			if ( 'ask' === what ) {
				$btn.removeClass( 'is-asking' ).text( label );
				var $detail = $btn.closest( '.ecsu-tax-detail' );
				$detail.find( '.ecsu-tax-answer' ).html( d.html || '' );
				$( '#ecsu_tax_test .ecsu-tax-addr[data-addr="' + id + '"] .ecsu-tax-addr-total' ).text( d.total || '—' );
				$btn.prop( 'disabled', false ).removeAttr( 'aria-busy' );
				return;
			}
			if ( 'save' === what && d.id ) { chosen = String( d.id ); }
			if ( 'remove' === what ) { chosen = ''; }
			var dialog = document.getElementById( 'ecsu_tax_sample_dialog' );
			if ( dialog && dialog.open ) { dialog.close(); }
			redrawColumn( d.message || X.saved || 'Saved.' );
		}, function( msg ) {
			$btn.prop( 'disabled', false ).removeAttr( 'aria-busy' );
			if ( 'ask' === what ) {
				$btn.removeClass( 'is-asking' ).text( label );
				$btn.closest( '.ecsu-tax-detail' ).find( '.ecsu-tax-answer' ).html( $( '<p class="ecsu-tax-asked is-bad" role="status"></p>' ).text( msg ) );
				return;
			}
			toast( msg, 'error' );
		} );
	} );
	$( document ).on( 'keydown', '#ecsu_tax_addform input', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); $( '#ecsu_tax_addform [data-ecsu-tax-addr="save"]' ).trigger( 'click' ); }
	} );
}( jQuery ) );
