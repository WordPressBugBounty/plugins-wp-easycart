/**
 * WP EasyCart — Shipping › Rates ( 6.0.7 ).
 *
 * Every control is delegated from the document, so the page keeps working after it draws itself again ( window.ecsu.saved() ):
 * a rate's boxes save when they are left ( Enter too ); + Add opens a new row, Add saves it; Remove asks once more in place; a live
 * service's switch, its price ( the carrier's or a fixed one ) and free over; the place drawer ( name, countries, states and provinces,
 * a new place's first price ); the test cart's destinations.
 *
 * Data: ecrt_vars ( wp_easycart_admin_setup_rates::enqueue() ).
 */
( function( $ ) {
	'use strict';

	var V = window.ecrt_vars || { i18n: {} };
	var T = V.i18n || {};
	var ACTION = 'ecv2_setup_rates';

	function E() { return window.ecsu; }

	function send( data ) {
		return E().post( ACTION, data );
	}

	/* ---- A rate's boxes ---- */
	$( document ).on( 'change', '#ecsu [data-ecrt-set]', function() {
		var $in = $( this ), $row = $in.closest( '[data-rate]' ), id = String( $row.attr( 'data-rate' ) || '' );
		var field = String( $in.attr( 'data-ecrt-set' ) ), value = String( $in.val() || '' );
		if ( ! id || value === String( this.defaultValue ) ) { return; }
		var el = this;
		E().quick( $in, 'rate:' + id + ':' + field, function() {
			return send( { do: 'rate_set', id: id, field: field, value: value } );
		}, function() { el.value = el.defaultValue; }, document.activeElement === el ? null : { focus: null } );
	} );
	$( document ).on( 'keydown', '#ecsu [data-ecrt-set]', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); $( this ).trigger( 'change' ); }
	} );

	/* ---- A new row ---- */
	$( document ).on( 'click', '#ecsu [data-ecrt-add]', function() {
		var $btn = $( this ), $new = $btn.closest( '.ecrt-place' ).find( 'tr.ecrt-new' );
		$new.prop( 'hidden', false );
		$btn.prop( 'hidden', true );
		$new.find( 'input' ).first().trigger( 'focus' );
	} );
	function closeNew( $new ) {
		$new.prop( 'hidden', true ).find( 'input' ).val( '' );
		$new.closest( '.ecrt-place' ).find( '[data-ecrt-add]' ).prop( 'hidden', false ).trigger( 'focus' );
	}
	$( document ).on( 'click', '#ecsu [data-ecrt-add-save]', function() {
		var $btn = $( this ), $new = $btn.closest( 'tr.ecrt-new' );
		var data = { do: 'rate_add', zone: String( $new.attr( 'data-zone' ) || '0' ), kind: String( $new.attr( 'data-kind' ) || '' ) };
		$new.find( '[data-ecrt-new]' ).each( function() { data[ String( $( this ).attr( 'data-ecrt-new' ) ) ] = String( $( this ).val() || '' ); } );
		E().busy( $btn, true );
		send( data ).then( function( d ) {
			E().saved( d, $btn, { focus: null } );
		}, function( msg ) {
			E().busy( $btn, false );
			E().toast( msg, 'error' );
		} );
	} );
	$( document ).on( 'keydown', '#ecsu tr.ecrt-new input', function( e ) {
		var $new = $( this ).closest( 'tr.ecrt-new' );
		if ( 'Enter' === e.key ) { e.preventDefault(); $new.find( '[data-ecrt-add-save]' ).trigger( 'click' ); }
		if ( 'Escape' === e.key ) { e.preventDefault(); closeNew( $new ); }
	} );

	/* ---- Remove, asked once more in place ---- */
	function twice( $btn, go ) {
		if ( ! $btn.hasClass( 'is-sure' ) ) {
			$btn.addClass( 'is-sure' ).data( 'ecrtText', $btn.text() ).text( T.sure || 'Press again to remove' );
			setTimeout( function() {
				if ( document.body.contains( $btn[ 0 ] ) && $btn.hasClass( 'is-sure' ) ) { $btn.removeClass( 'is-sure' ).text( $btn.data( 'ecrtText' ) ); }
			}, 4000 );
			return;
		}
		$btn.removeClass( 'is-sure' );
		E().busy( $btn, true );
		go().then( function( d ) {
			E().saved( d, $btn, { focus: null } );
		}, function( msg ) {
			E().busy( $btn, false );
			E().toast( msg, 'error' );
		} );
	}
	$( document ).on( 'click', '#ecsu [data-ecrt-remove]', function() {
		var id = String( $( this ).attr( 'data-ecrt-remove' ) );
		twice( $( this ), function() { return send( { do: 'rate_remove', id: id } ); } );
	} );
	$( document ).on( 'click', '#ecsu [data-ecrt-clear]', function() {
		var kind = String( $( this ).attr( 'data-ecrt-clear' ) );
		twice( $( this ), function() { return send( { do: 'table_clear', kind: kind } ); } );
	} );

	/* ---- Live services ---- */
	$( document ).on( 'change', '#ecsu input[data-ecrt-svc]', function() {
		var $in = $( this ), on = $in.is( ':checked' );
		var data = { do: 'live_service', flag: String( $in.attr( 'data-flag' ) ), code: String( $in.attr( 'data-code' ) ), zone: String( $in.attr( 'data-zone' ) || '0' ), on: on ? '1' : '0' };
		E().flip( $in, 'svc:' + data.flag + ':' + data.code + ':' + data.zone, function() { return send( data ); } );
	} );
	$( document ).on( 'click', '#ecsu [data-ecrt-fixed]', function() {
		var $b = $( this ), fixed = '1' === String( $b.attr( 'data-ecrt-fixed' ) ), $svc = $b.closest( '[data-rate]' );
		if ( 'true' === $b.attr( 'aria-pressed' ) ) { return; }
		$b.closest( '.ecrt-seg' ).find( 'button' ).attr( 'aria-pressed', 'false' );
		$b.attr( 'aria-pressed', 'true' );
		var $box = $svc.find( '.ecrt-fixed' );
		if ( fixed ) {
			/* Saved once a price is typed. */
			$box.prop( 'hidden', false ).find( 'input' ).trigger( 'focus' );
			return;
		}
		$box.prop( 'hidden', true );
		var id = String( $svc.attr( 'data-rate' ) || '' );
		if ( '' === String( $box.find( 'input' ).prop( 'defaultValue' ) || '' ) ) { return; }
		E().quick( $b, 'rate:' + id + ':fixed', function() { return send( { do: 'rate_set', id: id, field: 'fixed', value: 'carrier' } ); } );
	} );

	/* ---- The test cart's destinations ( kept across redraws ) ---- */
	var dest = null;
	function showDest( id ) {
		var $btns = $( '#ecsu [data-ecrt-dest]' );
		if ( ! $btns.filter( '[data-ecrt-dest="' + id + '"]' ).length ) { return; }
		dest = id;
		$btns.each( function() { $( this ).attr( 'aria-pressed', String( $( this ).attr( 'data-ecrt-dest' ) ) === id ? 'true' : 'false' ); } );
		$( '#ecsu [data-ecrt-result]' ).each( function() { this.hidden = String( $( this ).attr( 'data-ecrt-result' ) ) !== id; } );
	}
	$( document ).on( 'click', '#ecsu [data-ecrt-dest]', function() { showDest( String( $( this ).attr( 'data-ecrt-dest' ) ) ); } );
	$( document ).on( 'ecsu:redrawn', function() { if ( null !== dest ) { showDest( dest ); } } );

	/* ---- The place drawer ---- */
	var P = { id: '0', locs: [], regions: null, active: -1, edit: false };
	function regions() {
		if ( null === P.regions ) {
			try { P.regions = JSON.parse( $( '#ecrt_regions' ).text() || '[]' ); } catch ( e ) { P.regions = []; }
		}
		return P.regions;
	}
	function nameOf( code ) {
		var parts = String( code ).split( '-' ), cc = parts[ 0 ], st = parts.slice( 1 ).join( '-' ), out = code;
		$.each( regions(), function( i, c ) {
			if ( c.c !== cc ) { return; }
			out = c.n;
			if ( st ) {
				$.each( c.r || [], function( j, r ) { if ( r[ 0 ] === st ) { out = r[ 1 ] + ', ' + c.n; } } );
				if ( out === c.n ) { out = st + ', ' + c.n; }
			}
		} );
		return out;
	}
	function ships( cc ) {
		var on = false;
		$.each( regions(), function( i, c ) { if ( c.c === cc ) { on = 1 === Number( c.s ); } } );
		return on;
	}
	function drawChips() {
		var $chips = $( '#ecrt_loc_chips' ).empty(), off = [];
		$.each( P.locs, function( i, code ) {
			var label = nameOf( code );
			var $x = $( '<button type="button" class="ecrt-chip-x"></button>' ).attr( 'aria-label', String( T.remove_loc || 'Remove %s' ).replace( '%s', label ) ).attr( 'data-loc', code ).text( '×' );
			$chips.append( $( '<span class="ecrt-chip"></span>' ).text( label ).append( $x ) );
			var cc = String( code ).split( '-' )[ 0 ];
			if ( ! ships( cc ) && off.indexOf( nameOf( cc ) ) < 0 ) { off.push( nameOf( cc ) ); }
		} );
		var $note = $( '#ecrt_loc_note' );
		if ( off.length ) {
			$note.text( String( T.not_ship || '%s' ).replace( '%s', off.join( ', ' ) ) ).prop( 'hidden', false );
		} else {
			$note.text( '' ).prop( 'hidden', true );
		}
	}
	function fold( s ) {
		s = String( s || '' ).toLowerCase();
		return s.normalize ? s.normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ) : s;
	}
	function matches( q ) {
		var out = [];
		q = fold( q ).trim();
		if ( ! q ) { return out; }
		$.each( regions(), function( i, c ) {
			var cn = fold( c.n );
			/* Countries before regions, a name that starts with what was typed before one that only holds it. */
			if ( 0 === cn.indexOf( q ) || fold( c.c ) === q ) {
				out.push( { code: c.c, label: c.n, sub: '', rank: 0 } );
			} else if ( q.length > 2 && cn.indexOf( q ) > -1 ) {
				out.push( { code: c.c, label: c.n, sub: '', rank: 2 } );
			}
			$.each( c.r || [], function( j, r ) {
				var rn = fold( r[ 1 ] );
				if ( 0 === rn.indexOf( q ) || ( q.length > 1 && fold( r[ 0 ] ) === q ) ) {
					out.push( { code: c.c + '-' + r[ 0 ], label: r[ 1 ], sub: c.n, rank: 1 } );
				} else if ( q.length > 2 && rn.indexOf( q ) > -1 ) {
					out.push( { code: c.c + '-' + r[ 0 ], label: r[ 1 ], sub: c.n, rank: 3 } );
				}
			} );
		} );
		out = out.filter( function( m ) { return P.locs.indexOf( m.code ) < 0; } );
		out.forEach( function( m, i ) { m.at = i; } );
		out.sort( function( a, b ) { return a.rank - b.rank || a.at - b.at; } );
		return out.slice( 0, 12 );
	}
	function drawList() {
		var $list = $( '#ecrt_loc_list' ).empty(), $q = $( '#ecrt_loc_q' ), list = matches( $q.val() );
		P.active = list.length ? 0 : -1;
		if ( ! String( $q.val() || '' ).trim() ) { $list.prop( 'hidden', true ); $q.attr( 'aria-expanded', 'false' ); return; }
		if ( ! list.length ) {
			$list.append( $( '<li class="ecrt-loc-none" role="presentation"></li>' ).text( T.none || 'Nothing matches.' ) );
		}
		$.each( list, function( i, m ) {
			var $li = $( '<li role="option"></li>' ).attr( 'id', 'ecrt_loc_opt_' + i ).attr( 'data-code', m.code ).attr( 'aria-selected', 0 === i ? 'true' : 'false' ).toggleClass( 'is-active', 0 === i ).text( m.label );
			if ( m.sub ) { $li.append( $( '<span></span>' ).text( m.sub ) ); }
			$list.append( $li );
		} );
		$list.prop( 'hidden', false );
		$q.attr( 'aria-expanded', 'true' ).attr( 'aria-activedescendant', list.length ? 'ecrt_loc_opt_0' : '' );
	}
	function pick( code ) {
		if ( code && P.locs.indexOf( code ) < 0 ) { P.locs.push( code ); }
		$( '#ecrt_loc_q' ).val( '' ).trigger( 'focus' );
		drawChips();
		drawList();
	}
	function modeFor( edit ) {
		P.edit = edit;
		var $d = $( '#ecrt_place_drawer' );
		$d.find( '.ecrt-only-new' ).prop( 'hidden', edit );
		$d.find( '.ecrt-only-edit' ).prop( 'hidden', ! edit );
		var $t = $( '#ecrt_place_drawer_title' );
		$t.text( edit ? $t.attr( 'data-edit' ) : $t.attr( 'data-new' ) );
	}
	function openPlace( $btn ) {
		var d = document.getElementById( 'ecrt_place_drawer' );
		if ( ! d ) { return; }
		var id = String( $btn.attr( 'data-ecrt-place' ) || '0' ), locs = [];
		try { locs = JSON.parse( $btn.attr( 'data-locations' ) || '[]' ); } catch ( e ) { locs = []; }
		P.id = id;
		P.locs = $.isArray( locs ) ? locs : [];
		$( '#ecrt_place_id' ).val( id );
		$( '#ecrt_place_name' ).val( '0' === id ? '' : String( $btn.attr( 'data-name' ) || '' ) );
		$( '#ecrt_place_pick' ).val( '0' );
		$( '#ecrt_place_first_label, #ecrt_place_first_price, #ecrt_loc_q' ).val( '' );
		$( '#ecrt_place_error' ).prop( 'hidden', true ).text( '' );
		var $del = $( '#ecrt_place_delete' );
		$del.removeClass( 'is-sure' ).text( $del.data( 'ecrtText' ) || $del.text() );
		modeFor( '0' !== id );
		drawChips();
		drawList();
		if ( 'function' === typeof d.showModal && ! d.open ) { d.showModal(); }
		var first = document.getElementById( '0' === id ? 'ecrt_place_name' : 'ecrt_loc_q' );
		if ( first ) { first.focus(); }
	}
	$( document ).on( 'click', '#ecsu [data-ecrt-place]', function() { openPlace( $( this ) ); } );
	$( document ).on( 'change', '#ecrt_place_pick', function() {
		var $o = $( this ).find( 'option:selected' ), id = String( $( this ).val() || '0' ), locs = [];
		try { locs = JSON.parse( $o.attr( 'data-locations' ) || '[]' ); } catch ( e ) { locs = []; }
		P.id = id;
		P.locs = '0' === id ? [] : locs;
		$( '#ecrt_place_id' ).val( id );
		$( '#ecrt_place_name' ).val( '0' === id ? '' : $o.text() );
		drawChips();
	} );
	$( document ).on( 'input', '#ecrt_loc_q', drawList );
	$( document ).on( 'keydown', '#ecrt_loc_q', function( e ) {
		var $opts = $( '#ecrt_loc_list [role="option"]' );
		if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
			if ( ! $opts.length ) { return; }
			e.preventDefault();
			P.active = Math.max( 0, Math.min( $opts.length - 1, P.active + ( 'ArrowDown' === e.key ? 1 : -1 ) ) );
			$opts.removeClass( 'is-active' ).attr( 'aria-selected', 'false' ).eq( P.active ).addClass( 'is-active' ).attr( 'aria-selected', 'true' );
			$( this ).attr( 'aria-activedescendant', 'ecrt_loc_opt_' + P.active );
		} else if ( 'Enter' === e.key ) {
			e.preventDefault();
			if ( P.active > -1 && $opts.eq( P.active ).length ) { pick( String( $opts.eq( P.active ).attr( 'data-code' ) ) ); }
		} else if ( 'Escape' === e.key && String( $( this ).val() || '' ) ) {
			e.preventDefault();
			e.stopPropagation();
			$( this ).val( '' );
			drawList();
		} else if ( 'Backspace' === e.key && '' === String( $( this ).val() || '' ) && P.locs.length ) {
			P.locs.pop();
			drawChips();
		}
	} );
	$( document ).on( 'mousedown', '#ecrt_loc_list [role="option"]', function( e ) { e.preventDefault(); pick( String( $( this ).attr( 'data-code' ) ) ); } );
	$( document ).on( 'click', '#ecrt_loc_chips .ecrt-chip-x', function() {
		var code = String( $( this ).attr( 'data-loc' ) );
		P.locs = P.locs.filter( function( c ) { return c !== code; } );
		drawChips();
		$( '#ecrt_loc_q' ).trigger( 'focus' );
	} );
	function placeError( msg ) {
		$( '#ecrt_place_error' ).text( msg ).prop( 'hidden', false );
	}
	$( document ).on( 'submit', '#ecrt_place_form', function( e ) {
		e.preventDefault();
		var $btn = $( '#ecrt_place_save' ), name = String( $( '#ecrt_place_name' ).val() || '' ).trim();
		if ( ! name ) { placeError( T.need_name || 'Give the place a name.' ); $( '#ecrt_place_name' ).trigger( 'focus' ); return; }
		if ( ! P.locs.length ) { placeError( T.need_loc || 'Add at least one country, state or province.' ); $( '#ecrt_loc_q' ).trigger( 'focus' ); return; }
		var data = { do: 'zone_save', id: P.id, name: name, locations: JSON.stringify( P.locs ) };
		if ( ! P.edit ) {
			data.first = '1';
			data.first_label = String( $( '#ecrt_place_first_label' ).val() || '' );
			data.first_price = String( $( '#ecrt_place_first_price' ).val() || '' );
		}
		E().busy( $btn, true );
		send( data ).then( function( d ) {
			E().busy( $btn, false );
			var dialog = document.getElementById( 'ecrt_place_drawer' );
			if ( dialog && dialog.open ) { dialog.close(); }
			E().saved( d, $btn, { focus: null } );
		}, function( msg ) {
			E().busy( $btn, false );
			placeError( msg );
		} );
	} );
	$( document ).on( 'click', '#ecrt_place_delete', function() {
		var $btn = $( this );
		if ( ! $btn.hasClass( 'is-sure' ) ) {
			$btn.addClass( 'is-sure' ).data( 'ecrtText', $btn.text() ).text( String( $btn.attr( 'data-ask' ) || T.sure ) );
			return;
		}
		E().busy( $btn, true );
		send( { do: 'zone_delete', id: P.id } ).then( function( d ) {
			E().busy( $btn, false );
			var dialog = document.getElementById( 'ecrt_place_drawer' );
			if ( dialog && dialog.open ) { dialog.close(); }
			E().saved( d, $btn, { focus: null } );
		}, function( msg ) {
			E().busy( $btn, false );
			placeError( msg );
		} );
	} );
}( jQuery ) );
