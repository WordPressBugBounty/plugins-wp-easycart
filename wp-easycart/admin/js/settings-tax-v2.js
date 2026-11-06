/* Settings › Taxes ( V2 ): rate tables ( state / country ), VAT rate per country and the Canada grid.
   Saved through the ecv2_tax_* handlers ( wp_easycart_admin_tax_v2 ).
   Nonce + ajax URL come from the engine's ecst_vars; wording from ectx_vars.

   Save model for editable rows: typing marks the row dirty ( amber input, ✓ button enabled ).
   The ✓ button or Enter saves the row, Escape reverts it. Leaving the row does NOT save; the
   row stays marked "Not saved" with the ✓ highlighted, and leaving the page warns. Toggles
   ( VAT "Apply to business", Canada "Collect" ) still save on change, without touching a
   pending rate edit. */
( function( $ ) {
	'use strict';
	var V = window.ecst_vars || { ajax: window.ajaxurl, nonce: '' };
	var T = ( window.ectx_vars && window.ectx_vars.i18n ) ? window.ectx_vars.i18n : {};
	var t = function( k, d ) { return T[ k ] || d; };

	function post( action, data, ok, fail ) {
		data = $.extend( { action: action, nonce: V.nonce }, data );
		return $.post( V.ajax, data ).done( function( r ) {
			/* 6.0.7: Settings › Taxes' setup page ( setup-tax-v2.js ) draws its summary and preview again after a rate is saved. */
			if ( r && r.success ) { ok( r.data || {} ); $( document ).trigger( 'ectx:saved', [ action ] ); } else { fail( ( r && r.data && r.data.message ) ? r.data.message : t( 'failed', 'Could not save.' ) ); }
		} ).fail( function() { fail( t( 'failed', 'Could not save.' ) ); } );
	}

	/* tiny per-row status: saving / saved ( fades ) / pending / error ( stays ) */
	function state( $el, kind, text ) {
		$el.removeClass( 'is-saved is-saving is-error is-pending' ).text( text || '' );
		if ( kind ) { $el.addClass( 'is-' + kind ); }
		if ( kind === 'saved' ) { setTimeout( function() { if ( $el.hasClass( 'is-saved' ) ) { $el.removeClass( 'is-saved' ).text( '' ); } }, 2200 ); }
	}
	function rateOf( $input ) {
		var v = String( $input.val() || '' ).trim();
		return ( v === '' || isNaN( Number( v ) ) ) ? null : Number( v );
	}
	function setToggle( $label, on ) {
		$label.toggleClass( 'is-on', on ).find( 'input' ).prop( 'checked', on );
	}
	/* one-at-a-time request queue: job( next ) must call next() when its request settles */
	function serial() {
		var queue = [], busy = false;
		function pump() {
			if ( busy || ! queue.length ) { return; }
			busy = true;
			queue.shift()( function() { busy = false; pump(); } );
		}
		return function( job ) { queue.push( job ); pump(); };
	}
	function refreshEmpty( $box ) {
		var n = $box.find( 'tbody .ectx-row' ).not( '.ectx-tpl' ).length;
		var adding = $box.find( '.ectx-addrow' ).length && ! $box.find( '.ectx-addrow' ).prop( 'hidden' );
		$box.find( '.ectx-empty' ).prop( 'hidden', n > 0 || adding );
		$box.find( '.ectx-frame' ).prop( 'hidden', n === 0 && ! adding );
	}

	/* ================================================================== */
	/* Row dirty tracking ( shared by every editable table )               */
	/* ================================================================== */
	var EDIT = '.ectx-geo, .ectx-rate, .ectx-crate';

	/* the last saved value of each editable control lives in data( 'ectxOrig' ) */
	function snapshot( $row ) {
		$row.find( EDIT ).each( function() { $( this ).data( 'ectxOrig', String( $( this ).val() || '' ) ); } );
	}
	function fieldDirty( el ) {
		var $el = $( el ), orig = $el.data( 'ectxOrig' ), cur = String( $el.val() || '' ).trim();
		orig = ( orig === undefined ) ? '' : String( orig ).trim();
		if ( cur === orig ) { return false; }
		if ( ! $el.is( 'select' ) && cur !== '' && orig !== '' && ! isNaN( Number( cur ) ) && Number( cur ) === Number( orig ) ) { return false; } /* 5 vs 5.000 */
		return true;
	}
	function dirtyFields( $row ) {
		return $row.find( EDIT ).filter( function() { return fieldDirty( this ); } );
	}
	/* repaints the row: amber on changed controls, ✓ enabled while anything is unsaved */
	function markRow( $row ) {
		var dirty = false;
		$row.find( EDIT ).each( function() {
			var d = fieldDirty( this );
			dirty = dirty || d;
			( $( this ).is( 'select' ) ? $( this ) : $( this ).closest( '.ectx-in' ) ).toggleClass( 'is-dirty', d );
		} );
		$row.toggleClass( 'is-dirty', dirty );
		if ( ! dirty ) { $row.removeClass( 'is-pending' ); }
		$row.find( '.ectx-save' ).prop( 'disabled', ( $row.find( '.ectx-save' ).hasClass( 'ectx-save-text' ) ? false : ! dirty ) || !! $row.data( 'ectxSaving' ) );
		var $st = $row.find( '.ecst-state' );
		if ( ! dirty && $st.hasClass( 'is-pending' ) ) { state( $st, null ); }
		return dirty;
	}
	function revertRow( $row ) {
		$row.find( EDIT ).each( function() {
			var orig = $( this ).data( 'ectxOrig' );
			if ( orig !== undefined ) { $( this ).val( orig ); }
		} );
		state( $row.find( '.ecst-state' ), null );
		markRow( $row );
	}
	/* focus left the row with unsaved changes: say so and highlight the ✓, never save silently */
	function flagPending( $row ) {
		if ( ! $row.hasClass( 'is-dirty' ) || $row.data( 'ectxSaving' ) ) { return; }
		var $st = $row.find( '.ecst-state' );
		$row.addClass( 'is-pending' );
		if ( ! $st.hasClass( 'is-error' ) ) { state( $st, 'pending', t( 'unsaved', 'Not saved' ) ); }
	}

	/**
	 * Wires the dirty model on one table box. saveRow( $row, done ) performs the save and must
	 * call done( true|false ) once; the row is locked ( ✓ disabled ) until then.
	 */
	function editable( $box, saveRow ) {
		$box.find( '.ectx-row' ).not( '.ectx-tpl' ).each( function() { snapshot( $( this ) ); markRow( $( this ) ); } );

		function run( $row ) {
			if ( $row.data( 'ectxSaving' ) || ! markRow( $row ) ) { return; }
			$row.data( 'ectxSaving', true ).addClass( 'is-saving' ).removeClass( 'is-pending' );
			$row.find( '.ectx-save' ).prop( 'disabled', true );
			saveRow( $row, function() {
				$row.removeData( 'ectxSaving' ).removeClass( 'is-saving' );
				markRow( $row );
			} );
		}

		$box.on( 'input change', '.ectx-row:not(.ectx-tpl) ' + EDIT.split( ', ' ).join( ', .ectx-row:not(.ectx-tpl) ' ), function() {
			var $row = $( this ).closest( '.ectx-row' );
			if ( markRow( $row ) ) {
				$row.removeClass( 'is-pending' );
				var $st = $row.find( '.ecst-state' );
				if ( $st.is( '.is-pending, .is-saved' ) ) { state( $st, null ); }
			}
		} );
		$box.on( 'click', '.ectx-save', function() { run( $( this ).closest( '.ectx-row' ) ); } );
		$box.on( 'keydown', '.ectx-row ' + EDIT.split( ', ' ).join( ', .ectx-row ' ), function( e ) {
			var $row = $( this ).closest( '.ectx-row' );
			if ( e.key === 'Enter' ) { e.preventDefault(); run( $row ); }
			else if ( e.key === 'Escape' && $row.hasClass( 'is-dirty' ) && ! $row.data( 'ectxSaving' ) ) { e.preventDefault(); revertRow( $row ); }
		} );
		$box.on( 'focusout', '.ectx-row', function( e ) {
			var $row = $( this );
			if ( e.relatedTarget && $.contains( this, e.relatedTarget ) ) { return; }
			setTimeout( function() { if ( ! $.contains( $row[ 0 ], document.activeElement ) ) { flagPending( $row ); } }, 0 );
		} );
		/* an error message retries the row. Stops the engine's own .ecst-state.is-error handler, which only knows declared rows. */
		$box.on( 'click', '.ectx-row .ecst-state', function( e ) {
			e.stopPropagation();
			if ( $( this ).hasClass( 'is-error' ) ) { run( $( this ).closest( '.ectx-row' ) ); }
		} );
		$box.on( 'click', '.ectx-add .ecst-state', function( e ) { e.stopPropagation(); } );
	}

	$( window ).on( 'beforeunload', function() {
		if ( $( '.ectx-rates, .ectx-canada' ).find( '.ectx-row.is-dirty' ).not( '.ectx-tpl' ).length ) { return t( 'leave', 'You have tax rates that are not saved.' ); }
	} );

	/* ================================================================== */
	/* Rates by state / by country ( ec_taxrate )                          */
	/* ================================================================== */
	function initRates( $box ) {
		var kind = $box.data( 'kind' );

		editable( $box, function( $row, done ) {
			var $st = $row.find( '.ecst-state' ), $geo = $row.find( '.ectx-geo' ), $rate = $row.find( '.ectx-rate' );
			var geo = $geo.val(), rateRaw = String( $rate.val() || '' ), rate = rateOf( $rate );
			if ( ! geo ) { state( $st, 'error', t( 'pick_geo', 'Choose one' ) ); done( false ); return; }
			if ( rate === null ) { state( $st, 'error', t( 'enter_rate', 'Enter a rate' ) ); done( false ); return; }
			state( $st, 'saving', t( 'saving', 'Saving…' ) );
			post( 'ecv2_tax_rate_update', { kind: kind, id: $row.data( 'id' ), geo: geo, rate: rate }, function( d ) {
				$row.find( '.ectx-group' ).text( d.group || '' );
				$geo.data( 'ectxOrig', String( geo ) );
				$rate.data( 'ectxOrig', rateRaw );
				paintView( $row );
				$row.removeClass( 'is-editing is-pending' );
				state( $st, 'saved', t( 'saved', 'Saved' ) );
				done( true );
			}, function( msg ) { state( $st, 'error', msg ); done( false ); } );
		} );

		/* ---- resting row <-> editing row ( 6.0.0 ) ---------------------------------------------------------- */
		/* A saved row reads as text. Edit swaps in the select and the rate field; Cancel, Esc or saving swaps back. */
		function paintView( $row ) {
			var label = $row.find( '.ectx-geo option:selected' ).text();
			var rate = rateOf( $row.find( '.ectx-rate' ) );
			$row.attr( 'data-label', label );
			$row.find( '.ectx-view-geo' ).text( label );
			$row.find( '.ectx-view-rate' ).empty()
				.append( document.createTextNode( rate === null ? '' : rate.toFixed( 3 ) ) )
				.append( $( '<span class="ectx-view-unit"></span>' ).text( '%' ) );
		}
		function leaveEdit( $row, revert ) {
			if ( revert && $row.hasClass( 'is-dirty' ) ) { revertRow( $row ); }
			$row.removeClass( 'is-editing is-pending' );
		}
		function enterEdit( $row ) {
			if ( $row.hasClass( 'is-editing' ) ) { return; }
			closeConfirm();
			$box.find( '.ectx-row.is-editing' ).each( function() { leaveEdit( $( this ), true ); } );
			$row.addClass( 'is-editing' );
			setTimeout( function() { $row.find( '.ectx-geo' ).trigger( 'focus' ); }, 0 );
		}
		$box.on( 'click', '.ectx-edit-btn', function() { enterEdit( $( this ).closest( '.ectx-row' ) ); } );
		/* Clicking the row itself opens it too, as long as the click was not on a button or a link. */
		$box.on( 'click', '.ectx-row:not(.ectx-tpl):not(.is-editing) .ectx-view', function() { enterEdit( $( this ).closest( '.ectx-row' ) ); } );
		$box.on( 'click', '.ectx-cancel', function() { leaveEdit( $( this ).closest( '.ectx-row' ), true ); } );
		/* Save from an untouched row is just "I am done here". */
		$box.on( 'click', '.ectx-save-text', function() {
			var $row = $( this ).closest( '.ectx-row' );
			if ( ! $row.hasClass( 'is-dirty' ) ) { leaveEdit( $row, false ); }
		} );
		$box.on( 'keydown', '.ectx-row .ectx-geo, .ectx-row .ectx-rate', function( e ) {
			if ( e.key === 'Escape' ) { leaveEdit( $( this ).closest( '.ectx-row' ), true ); }
		} );

		/* ---- delete asks inside the table, never through the browser ---------------------------------------- */
		function closeConfirm() {
			$box.find( '.ectx-confirm' ).each( function() {
				var $c = $( this );
				$c.prev( '.ectx-row' ).prop( 'hidden', false ).removeClass( 'is-confirming' );
				$c.remove();
			} );
		}
		$box.on( 'click', '.ectx-delete', function() {
			var $row = $( this ).closest( '.ectx-row' ), label = String( $row.attr( 'data-label' ) || '' );
			closeConfirm();
			leaveEdit( $row, true );
			var question = label ? t( 'confirm_named', 'Delete the %s rate?' ).replace( '%s', label ) : t( 'confirm_delete', 'Delete this rate?' );
			var $strip = $( '<tr class="ectx-confirm"><td><div class="ectx-confirm-in"><span class="ectx-confirm-ic"><span class="dashicons dashicons-trash" aria-hidden="true"></span></span><span class="ectx-confirm-text"><b></b> <span></span></span><button type="button" class="ecv2-btn ecv2-btn-sm ectx-confirm-keep"></button><button type="button" class="ecv2-btn ecv2-btn-sm ectx-confirm-go"></button></div></td></tr>' );
			$strip.find( 'td' ).attr( 'colspan', $row.children( 'td' ).length );
			$strip.find( '.ectx-confirm-text b' ).text( question );
			$strip.find( '.ectx-confirm-text span' ).text( t( 'confirm_note', '' ) );
			$strip.find( '.ectx-confirm-keep' ).text( t( 'confirm_keep', 'Keep it' ) );
			$strip.find( '.ectx-confirm-go' ).text( t( 'confirm_go', 'Delete rate' ) );
			$row.addClass( 'is-confirming' ).prop( 'hidden', true ).after( $strip );
			setTimeout( function() { $strip.find( '.ectx-confirm-go' ).trigger( 'focus' ); }, 0 );
		} );
		$box.on( 'click', '.ectx-confirm-keep', function() {
			var $row = $( this ).closest( '.ectx-confirm' ).prev( '.ectx-row' );
			closeConfirm();
			setTimeout( function() { $row.find( '.ectx-delete' ).trigger( 'focus' ); }, 0 );
		} );
		$box.on( 'keydown', '.ectx-confirm', function( e ) { if ( e.key === 'Escape' ) { closeConfirm(); } } );
		$box.on( 'click', '.ectx-confirm-go', function() {
			var $strip = $( this ).closest( '.ectx-confirm' ), $row = $strip.prev( '.ectx-row' ), $btn = $( this );
			$btn.prop( 'disabled', true ).text( t( 'deleting', 'Deleting…' ) );
			post( 'ecv2_tax_rate_delete', { kind: kind, id: $row.data( 'id' ) }, function() {
				$strip.remove();
				$row.remove();
				refreshEmpty( $box );
			}, function( msg ) {
				$btn.prop( 'disabled', false ).text( t( 'confirm_go', 'Delete rate' ) );
				$strip.find( '.ectx-confirm-text b' ).text( msg );
			} );
		} );

		/* ---- the add row lives in the table ------------------------------------------------------------------ */
		function openAdd() {
			closeConfirm();
			$box.find( '.ectx-frame' ).prop( 'hidden', false );
			$box.find( '.ectx-addrow' ).prop( 'hidden', false );
			$box.find( '.ectx-addopen-row' ).prop( 'hidden', true );
			refreshEmpty( $box );
			setTimeout( function() { $box.find( '.ectx-add-geo' ).trigger( 'focus' ); }, 0 );
		}
		function closeAdd() {
			var $add = $box.find( '.ectx-addrow' );
			$add.find( '.ectx-add-geo' ).val( '' );
			$add.find( '.ectx-add-rate' ).val( '' );
			state( $add.find( '.ecst-state' ), null );
			$add.prop( 'hidden', true );
			$box.find( '.ectx-addopen-row' ).prop( 'hidden', false );
			refreshEmpty( $box );
		}
		$box.on( 'click', '.ectx-addopen, .ectx-empty-add', function() { openAdd(); } );
		$box.on( 'click', '.ectx-add-cancel', function() { closeAdd(); } );
		$box.on( 'keydown', '.ectx-add-geo, .ectx-add-rate', function( e ) {
			if ( e.key === 'Enter' ) { e.preventDefault(); $box.find( '.ectx-add-btn' ).trigger( 'click' ); }
			else if ( e.key === 'Escape' ) { closeAdd(); }
		} );

		$box.on( 'click', '.ectx-add-btn', function() {
			var $add = $box.find( '.ectx-addrow' ), $st = $add.find( '.ecst-state' ), $btn = $( this );
			var geo = $add.find( '.ectx-add-geo' ).val(), rate = rateOf( $add.find( '.ectx-add-rate' ) );
			if ( $btn.prop( 'disabled' ) ) { return; }
			if ( ! geo ) { state( $st, 'error', t( 'pick_geo', 'Choose one' ) ); return; }
			if ( rate === null ) { state( $st, 'error', t( 'enter_rate', 'Enter a rate' ) ); return; }
			state( $st, 'saving', t( 'saving', 'Saving…' ) );
			$btn.prop( 'disabled', true );
			post( 'ecv2_tax_rate_add', { kind: kind, geo: geo, rate: rate }, function( d ) {
				var $row = $box.find( '.ectx-tpl' ).clone( true ).removeClass( 'ectx-tpl' ).removeAttr( 'hidden' ).attr( 'data-id', d.id ).data( 'id', d.id );
				$row.find( '.ectx-geo' ).val( geo );
				$row.find( '.ectx-group' ).text( d.group || '' );
				$row.find( '.ectx-rate' ).val( d.rate );
				$box.find( '.ectx-tpl' ).before( $row );
				snapshot( $row );
				markRow( $row );
				paintView( $row );
				state( $row.find( '.ecst-state' ), 'saved', t( 'added', 'Added' ) );
				closeAdd();
				state( $st, null );
			}, function( msg ) { state( $st, 'error', msg ); } ).always( function() { $btn.prop( 'disabled', false ); } );
		} );

		refreshEmpty( $box );
	}

	/* ================================================================== */
	/* VAT rate per country ( ec_country )                                 */
	/* ================================================================== */
	function initVatCountries( $box ) {
		/* rate and "Apply to business" share one UPDATE, so writes go out one at a time */
		var enqueue = serial();

		editable( $box, function( $row, done ) {
			var $st = $row.find( '.ecst-state' ), $rate = $row.find( '.ectx-rate' ), rateRaw = String( $rate.val() || '' ), rate = rateOf( $rate );
			if ( rate === null ) { state( $st, 'error', t( 'enter_rate', 'Enter a rate' ) ); done( false ); return; }
			state( $st, 'saving', t( 'saving', 'Saving…' ) );
			enqueue( function( next ) {
				post( 'ecv2_tax_vat_country_update', { country_id: $row.data( 'id' ), rate: rate, b2b: $row.find( '.ectx-b2b' ).is( ':checked' ) ? 1 : 0 }, function() {
					$rate.data( 'ectxOrig', rateRaw );
					state( $st, 'saved', t( 'saved', 'Saved' ) );
					done( true );
				}, function( msg ) { state( $st, 'error', msg ); done( false ); } ).always( next );
			} );
		} );

		/* the toggle saves at once with the last SAVED rate ( read when the request leaves ), so a pending rate edit stays pending */
		$box.on( 'change', '.ectx-row:not(.ectx-tpl) .ectx-b2b', function() {
			var $cb = $( this ), $row = $cb.closest( '.ectx-row' ), $st = $row.find( '.ecst-state' ), on = $cb.is( ':checked' );
			setToggle( $cb.closest( '.ectx-toggle' ), on );
			state( $st, 'saving', t( 'saving', 'Saving…' ) );
			enqueue( function( next ) {
				var orig = String( $row.find( '.ectx-rate' ).data( 'ectxOrig' ) || '' ).trim();
				var saved = ( orig === '' || isNaN( Number( orig ) ) ) ? 0 : Number( orig );
				post( 'ecv2_tax_vat_country_update', { country_id: $row.data( 'id' ), rate: saved, b2b: on ? 1 : 0 }, function() {
					state( $st, 'saved', t( 'saved', 'Saved' ) );
					if ( $row.hasClass( 'is-dirty' ) ) { flagPending( $row ); }
				}, function( msg ) { setToggle( $cb.closest( '.ectx-toggle' ), ! on ); state( $st, 'error', msg ); } ).always( next );
			} );
		} );
		$box.on( 'keydown', '.ectx-add-rate', function( e ) {
			if ( e.key === 'Enter' ) { e.preventDefault(); $box.find( '.ectx-add-btn' ).trigger( 'click' ); }
		} );

		$box.on( 'click', '.ectx-delete', function() {
			var $row = $( this ).closest( '.ectx-row' ), $st = $row.find( '.ecst-state' );
			if ( ! window.confirm( t( 'confirm_delete', 'Delete this rate?' ) ) ) { return; }
			state( $st, 'saving', t( 'deleting', 'Deleting…' ) );
			post( 'ecv2_tax_vat_country_delete', { country_id: $row.data( 'id' ) }, function() {
				$row.remove();
				refreshEmpty( $box );
			}, function( msg ) { state( $st, 'error', msg ); } );
		} );

		$box.on( 'click', '.ectx-add-btn', function() {
			var $add = $box.find( '.ectx-add' ), $st = $add.find( '.ecst-state' ), $btn = $( this );
			var $geo = $add.find( '.ectx-add-geo' ), id = $geo.val(), rate = rateOf( $add.find( '.ectx-add-rate' ) );
			if ( $btn.prop( 'disabled' ) ) { return; }
			if ( ! id ) { state( $st, 'error', t( 'pick_geo', 'Choose one' ) ); return; }
			if ( rate === null ) { state( $st, 'error', t( 'enter_rate', 'Enter a rate' ) ); return; }
			state( $st, 'saving', t( 'saving', 'Saving…' ) );
			$btn.prop( 'disabled', true );
			post( 'ecv2_tax_vat_country_update', { country_id: id, rate: rate, b2b: 0 }, function( d ) {
				var $row = $box.find( '.ectx-row[data-id="' + d.id + '"]' ).not( '.ectx-tpl' );
				if ( $row.length ) {
					$row.find( '.ectx-rate' ).val( d.rate );
					setToggle( $row.find( '.ectx-toggle' ), false );
					state( $row.find( '.ecst-state' ), null );
				} else {
					$row = $box.find( '.ectx-tpl' ).clone( true ).removeClass( 'ectx-tpl' ).removeAttr( 'hidden' ).attr( 'data-id', d.id ).data( 'id', d.id );
					$row.find( '.ectx-geo-name' ).text( d.name || $geo.find( 'option:selected' ).text() );
					$row.find( '.ectx-rate' ).val( d.rate );
					$box.find( '.ectx-tpl' ).before( $row );
				}
				snapshot( $row );
				markRow( $row );
				$geo.val( '' );
				$add.find( '.ectx-add-rate' ).val( '' );
				refreshEmpty( $box );
				state( $st, 'saved', t( 'added', 'Added' ) );
			}, function( msg ) { state( $st, 'error', msg ); } ).always( function() { $btn.prop( 'disabled', false ); } );
		} );

		/* only meaningful while VAT is on and varies by country */
		var $use = $( '#ecst_f_ec_option_use_vat_tax' ), $by = $( '#ecst_f_ec_vat_by_country' );
		function visible() { $box.prop( 'hidden', ! ( $use.is( ':checked' ) && $by.is( ':checked' ) ) ); }
		/* 6.0.7: on Settings › Taxes' setup page the switches are the page's own ( it draws the box only while both are on ). */
		if ( $use.length && $by.length && ! $box.closest( '#ecsu' ).length ) {
			$use.add( $by ).on( 'change', visible );
			visible();
		}
		refreshEmpty( $box );
	}

	/* ================================================================== */
	/* Canada grid ( ec_option_canada_tax_options )                        */
	/* ================================================================== */
	function initCanada( $box ) {
		var $roleSel = $box.find( '.ectx-role' );

		function showRole() {
			var role = $roleSel.val();
			$box.find( '.ectx-canada-frame' ).each( function() { $( this ).prop( 'hidden', String( $( this ).data( 'role' ) ) !== role ); } );
		}
		$roleSel.on( 'change', showRole );
		showRole();

		/* every write rewrites the whole option server side, so writes go out one at a time */
		var enqueue = serial();
		function send( $row, field, value, ok, fail ) {
			enqueue( function( next ) {
				post( 'ecv2_tax_canada_update', { province: $row.data( 'province' ), role: $row.closest( '.ectx-canada-table' ).data( 'role' ), field: field, value: value }, ok, fail ).always( next );
			} );
		}

		/* ✓ / Enter: the changed GST / PST / HST cells of the row, in order */
		editable( $box, function( $row, done ) {
			var $st = $row.find( '.ecst-state' ), jobs = [], bad = false;
			dirtyFields( $row ).each( function() {
				var $in = $( this ), raw = String( $in.val() || '' ), rate = rateOf( $in );
				if ( rate === null ) { bad = true; return false; }
				jobs.push( { $in: $in, field: $in.data( 'field' ), raw: raw, rate: rate } );
			} );
			if ( bad ) { state( $st, 'error', t( 'enter_rate', 'Enter a rate' ) ); done( false ); return; }
			state( $st, 'saving', t( 'saving', 'Saving…' ) );
			var i = 0;
			( function step() {
				if ( i >= jobs.length ) { state( $st, 'saved', t( 'saved', 'Saved' ) ); done( true ); return; }
				var job = jobs[ i++ ];
				send( $row, job.field, job.rate, function() { job.$in.data( 'ectxOrig', job.raw ); step(); }, function( msg ) { state( $st, 'error', msg ); done( false ); } );
			} )();
		} );

		$box.on( 'change', '.ectx-collect', function() {
			var $cb = $( this ), $row = $cb.closest( '.ectx-row' ), on = $cb.is( ':checked' ), $st = $row.find( '.ecst-state' );
			setToggle( $cb.closest( '.ectx-toggle' ), on );
			$row.toggleClass( 'is-off', ! on );
			state( $st, 'saving', t( 'saving', 'Saving…' ) );
			send( $row, 'collect', on ? 1 : 0, function() {
				state( $st, 'saved', t( 'saved', 'Saved' ) );
				if ( $row.hasClass( 'is-dirty' ) ) { flagPending( $row ); }
			}, function( msg ) {
				setToggle( $cb.closest( '.ectx-toggle' ), ! on );
				$row.toggleClass( 'is-off', on );
				state( $st, 'error', msg );
			} );
		} );

		/* follows the declared enable toggle: the server ticks / unticks every province on save; mirror that here */
		var $enable = $( '#ecst_f_ec_option_enable_easy_canada_tax' );
		$enable.off( 'change.ectxCanada' ).on( 'change.ectxCanada', function() {
			var on = $( this ).is( ':checked' );
			$box.prop( 'hidden', ! on );
			$box.find( '.ectx-row' ).each( function() {
				setToggle( $( this ).find( '.ectx-toggle' ), on );
				$( this ).toggleClass( 'is-off', ! on );
			} );
		} );
	}

	/* 6.0.7: each box once, and again for a box drawn later ( Settings › Taxes' setup page draws its rates card again in place ). */
	function startAll() {
		function once( sel, init ) {
			$( sel ).each( function() {
				if ( $( this ).data( 'ectxReady' ) ) { return; }
				$( this ).data( 'ectxReady', true );
				init( $( this ) );
			} );
		}
		once( '.ectx-rates[data-kind="state"], .ectx-rates[data-kind="country"]', initRates );
		once( '.ectx-rates[data-kind="vat"]', initVatCountries );
		once( '.ectx-canada', initCanada );
	}
	$( startAll );
	$( document ).on( 'ecsu:redrawn ecst:rows', startAll );
} )( jQuery );

/* 6.0.2: Automated tax services — each service row ( TaxCloud, TaxJar ) follows what its drawer just saved. */
( function( $ ) {
	'use strict';
	function value( key ) {
		var $row = $( '#ecst-' + key );
		if ( ! $row.length ) { return ''; }
		if ( 'toggle' === $row.data( 'type' ) ) { return $row.find( '.ecst-input' ).is( ':checked' ) ? '1' : ''; }
		return $.trim( String( $row.find( '.ecst-input' ).val() || '' ) );
	}
	function setUp( service ) {
		if ( 'taxcloud' === service ) {
			var id = value( 'ec_option_tax_cloud_api_id' ), key = value( 'ec_option_tax_cloud_api_key' );
			return ( id && key ) ? 'on' : ( ( id || key ) ? 'incomplete' : 'off' );
		}
		if ( 'taxjar' === service ) {
			if ( ! value( 'ec_option_tax_jar_enable' ) ) { return 'off'; }
			return value( value( 'ec_option_tax_jar_sandbox' ) ? 'ec_option_tax_jar_sandbox_token' : 'ec_option_tax_jar_live_token' ) ? 'on' : 'incomplete';
		}
		return '';
	}
	/* 6.0.2: the service Tax service in use points at ( automatic: TaxCloud when set up, then TaxJar ), as
	   wp_easycart_tax_providers::active_id() works it out. Without the select ( FREE only ) nothing is waiting. */
	function inUse() {
		if ( ! $( '#ecst-ec_option_tax_provider' ).length ) { return null; }
		var choice = value( 'ec_option_tax_provider' );
		if ( '' === choice ) { return 'on' === setUp( 'taxcloud' ) ? 'taxcloud' : ( 'on' === setUp( 'taxjar' ) ? 'taxjar' : 'other' ); }
		return 'none' === choice ? '' : choice;
	}
	function state( service ) {
		var s = setUp( service ), active = inUse();
		return ( 'on' === s && null !== active && active !== service ) ? 'standby' : s;
	}
	$( document ).on( 'ecst:saved', function() {
		$( '.ectx-svc[data-service]' ).each( function() {
			var $svc = $( this ), s = state( String( $svc.data( 'service' ) ) ), texts = $svc.data( 'texts' ) || {};
			if ( ! s || ! texts.chips || ! texts.chips[ s ] ) { return; }
			$svc.attr( 'data-state', s );
			$svc.find( '.ectx-svc-chip' ).attr( 'class', 'ecv2-chip ' + texts.chips[ s ][0] + ' ectx-svc-chip' ).text( texts.chips[ s ][1] );
			$svc.find( '.ectx-svc-line' ).text( texts.chips[ s ][2] );
			$svc.find( '[data-ecst-drawer-open]' ).text( 'off' === s ? texts.set_up : texts.edit );
		} );
	} );

	/* 6.0.5: the recommended tax settings card ( wp_easycart_admin_tax_setup ): a choice ( state, province, PST, EU customers ) redraws
	   what would change, and what Apply sends ( the action's .ecst-action-input, "state:TX|eu:oss" ). */
	$( document ).on( 'change', '#ectx_setup [data-ectx-choice]', function() {
		var $card = $( '#ectx_setup' ), $input = $card.find( '.ectx-setup-actions .ecst-action-input' ), parts = [];
		$card.find( '[data-ectx-choice]' ).each( function() { parts.push( this.getAttribute( 'data-ectx-choice' ) + ':' + this.value ); } );
		$.each( String( $input.val() || '' ).split( '|' ), function( i, part ) { if ( /^included:/.test( part ) ) { parts.push( part ); } } );
		var value = parts.join( '|' ), $list = $card.find( '[data-ectx-changes]' ).attr( 'aria-busy', 'true' );
		$input.val( value );
		var ajax = ( window.ecst_vars && window.ecst_vars.ajax ) ? window.ecst_vars.ajax : window.ajaxurl;
		$.post( ajax, { action: 'ecv2_tax_setup_preview', nonce: $card.attr( 'data-nonce' ), input: value, context: 'card' } ).done( function( r ) {
			if ( r && r.success && r.data ) {
				$list.html( r.data.html );
				/* 6.0.7: Store setup › Tax's dialog ( a tax service in use ) keeps Apply on with nothing to change: it turns the service off. */
				var $apply = $card.find( '[data-ectx-apply]' ), service = String( $apply.attr( 'data-service' ) || '' );
				if ( r.data.count || ! service ) { $apply.text( r.data.button ); }
				$apply.prop( 'disabled', ! r.data.count && ! service );
				$card.find( '.ectx-setup-notes, .ectx-setup-fine' ).remove();
				if ( $card.find( '.ectx-setup-card' ).length ) { $card.find( '.ectx-setup-card' ).append( r.data.notes ); } else { $card.find( '.ectx-setup-actions' ).before( r.data.notes ); }
			}
		} ).always( function() { $list.removeAttr( 'aria-busy' ); } );
	} );
} )( jQuery );
