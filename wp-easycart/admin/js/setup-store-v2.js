/* WP EasyCart Admin — Settings › Store details as a Store setup page ( 6.0.7 ): every choice goes to ecv2_setup_store ( noted for
   Recent changes ), which says what it did; the page is then drawn again in place ( window.ecsu, setup-v2.js ). Customize the
   format and Edit your business open in place; the store pages' Change searches pages; a field reached from the admin search
   ( &highlight= ) opens the part holding it and is pointed out. */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', i18n: {} };
	var X = ( window.ecsd_store_vars && window.ecsd_store_vars.i18n ) || {};
	var T = V.i18n || {};
	var OPEN_KEY = 'ecsd2_custom_open';

	if ( ! $( '#ecsu[data-area="store"]' ).length ) { return; }

	function toast( msg, kind ) {
		if ( window.ecsu && window.ecsu.toast ) { window.ecsu.toast( msg, kind ); return; }
		if ( typeof window.ecv2_toast === 'function' ) { window.ecv2_toast( msg, kind || 'success' ); }
	}

	function send( data ) {
		return $.post( V.ajax, $.extend( { action: 'ecv2_setup_store', nonce: V.nonce }, data ) ).then( function( r ) {
			if ( r && r.success ) { return r.data || {}; }
			return $.Deferred().reject( ( r && r.data && r.data.message ) ? r.data.message : ( T.failed || 'Request failed.' ) ).promise();
		}, function() {
			return $.Deferred().reject( T.failed || 'Request failed.' ).promise();
		} );
	}

	function run( $el, data ) {
		$el.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		return send( data ).then( function( d ) {
			if ( d.reload ) {
				try { window.sessionStorage.setItem( 'ecsu_toast', d.message || X.saved || 'Saved.' ); } catch ( e ) { /* private mode */ }
				window.location.reload();
				return d;
			}
			if ( d.warning ) { setTimeout( function() { toast( d.warning, 'error' ); }, 400 ); }
			window.ecsu.saved( $.extend( { message: X.saved || 'Saved.' }, d ), $el );
			return d;
		}, function( msg ) {
			$el.prop( 'disabled', false ).removeAttr( 'aria-busy' );
			toast( msg, 'error' );
			return $.Deferred().reject( msg ).promise();
		} );
	}

	/* Buttons that ask first fill the page's one dialog; Continue runs them. */
	var asked = null;
	function ask( $btn, go ) {
		var text = String( $btn.attr( 'data-sd-confirm' ) || '' );
		var dialog = document.getElementById( 'sd_confirm' );
		if ( '' === text || ! dialog || typeof dialog.showModal !== 'function' ) { go(); return; }
		$( '#sd_confirm_title' ).text( String( $btn.attr( 'data-sd-confirm-title' ) || '' ) );
		$( '#sd_confirm_text' ).text( text );
		asked = { go: go, back: $btn[ 0 ] };
		dialog.showModal();
		$( '#sd_confirm_ok' ).trigger( 'focus' );
	}
	$( document ).on( 'click', '#sd_confirm_ok', function() {
		var dialog = document.getElementById( 'sd_confirm' );
		var next = asked;
		asked = null;
		if ( dialog ) { dialog.close(); }
		if ( next ) { next.go(); }
	} );
	$( document ).on( 'close', '#sd_confirm', function() {
		if ( asked && asked.back && document.body.contains( asked.back ) ) { asked.back.focus(); }
		asked = null;
	} );

	function payload( $btn, what ) {
		var value = $btn.attr( 'data-sd-value' );
		var data = { do: what, value: undefined === value ? '' : String( value ) };
		if ( 'set' === what ) {
			data.key = String( $btn.attr( 'data-sd-set' ) || '' );
			if ( $btn.is( ':checkbox' ) ) { data.value = $btn.is( ':checked' ) ? '1' : '0'; }
		} else if ( 'suggest' === what ) {
			data.which = $( '.ecsd2-suggest-pick:checked' ).map( function() { return this.value; } ).get().join( ',' );
		} else if ( 'business' === what ) {
			data.name = String( $( '#sd_biz_name' ).val() || '' );
			data.address = String( $( '#sd_biz_address' ).val() || '' );
			data.tax_id = String( $( '#sd_biz_tax' ).val() || '' );
			data.tax_label = String( $( '#sd_biz_label' ).val() || '' );
			data.logo = String( $( '#sd_biz_logo' ).val() || '' );
		} else if ( 'goal' === what ) {
			data.amount = String( $( '#sd_goal_amount' ).val() || '' );
		}
		return data;
	}

	$( document ).on( 'click', 'button[data-sd-do]', function() {
		var $btn = $( this ), what = String( $btn.attr( 'data-sd-do' ) );
		if ( $btn.prop( 'disabled' ) || 'true' === $btn.attr( 'aria-pressed' ) || 'true' === $btn.attr( 'aria-checked' ) ) { return; }
		if ( 'suggest' === what && ! $( '.ecsd2-suggest-pick:checked' ).length ) { return; }
		var choice = null !== this.getAttribute( 'aria-pressed' ) || null !== this.getAttribute( 'aria-checked' );
		ask( $btn, function() {
			if ( ! choice ) { run( $btn, payload( $btn, what ) ); return; }
			/* A choice shows chosen at once; quick changes of one setting are saved in order. */
			var data = payload( $btn, what );
			window.ecsu.quick( $btn, what + ':' + ( data.key || '' ), function() { return send( data ); }, window.ecsu.pick( $btn ) );
		} );
	} );

	/* Selects and tick boxes save as they change; the symbol when its box is left. */
	$( document ).on( 'change', '#sd_currency, #sd_country, #sd_timezone', function() {
		var $sel = $( this );
		run( $sel, { do: String( $sel.attr( 'data-sd-do' ) ), value: String( $sel.val() || '' ) } );
	} );
	$( document ).on( 'change', 'input[type="checkbox"][data-sd-do="set"]', function() {
		var $in = $( this ), data = payload( $in, 'set' );
		window.ecsu.flip( $in, 'set:' + data.key, function() { return send( data ); } );
	} );
	$( document ).on( 'change', '#sd_symbol', function() {
		var $in = $( this );
		if ( '' === $.trim( String( $in.val() ) ) ) { $in.val( this.defaultValue ); return; }
		run( $in, { do: 'set', key: 'ec_option_currency', value: String( $in.val() ) } );
	} );
	$( document ).on( 'keydown', '#sd_symbol, #sd_goal_amount', function( e ) {
		if ( 'Enter' !== e.key ) { return; }
		e.preventDefault();
		if ( 'sd_goal_amount' === this.id ) { $( '#sd_goal_save' ).trigger( 'click' ); } else { $( this ).trigger( 'change' ); }
	} );

	/* Your own format: the last choice of the group opens every control under it; kept open across a redraw. */
	function setCustom( open ) {
		$( '#sd_custom_toggle' ).toggleClass( 'is-open', open );
		$( '#sd_custom' ).prop( 'hidden', ! open );
		try { window.sessionStorage.setItem( OPEN_KEY, open ? '1' : '' ); } catch ( e ) { /* private mode */ }
	}
	$( document ).on( 'click', '#sd_custom_toggle', function() {
		setCustom( $( '#sd_custom' ).prop( 'hidden' ) );
		if ( ! $( '#sd_custom' ).prop( 'hidden' ) ) { $( '#sd_symbol' ).trigger( 'focus' ); }
	} );

	/* Your business: Edit opens the form in place of the receipt's heading. */
	function setBusiness( open ) {
		$( '#sd_biz_toggle' ).attr( 'aria-expanded', open ? 'true' : 'false' ).prop( 'hidden', open );
		$( '#sd_biz_form' ).prop( 'hidden', ! open );
		$( '#sd_biz_view' ).prop( 'hidden', open );
		if ( open ) { $( '#sd_biz_name' ).trigger( 'focus' ); }
	}
	$( document ).on( 'click', '#sd_biz_toggle', function() { setBusiness( true ); } );
	$( document ).on( 'click', '#sd_biz_cancel', function() {
		$( '#sd_biz_form' ).find( 'input, textarea' ).each( function() { this.value = this.defaultValue; } );
		$( '#sd_biz_logo_name' ).text( '' );
		setBusiness( false );
		$( '#sd_biz_toggle' ).trigger( 'focus' );
	} );
	$( document ).on( 'click', '#sd_biz_logo_pick', function() {
		if ( ! window.wp || ! window.wp.media ) { return; }
		var frame = window.wp.media( { title: X.logo_title || 'Choose your logo', button: { text: X.logo_use || 'Use this logo' }, library: { type: 'image' }, multiple: false } );
		frame.on( 'select', function() {
			var pick = frame.state().get( 'selection' ).first();
			if ( ! pick ) { return; }
			$( '#sd_biz_logo' ).val( String( pick.get( 'url' ) || '' ) );
			$( '#sd_biz_logo_name' ).text( String( pick.get( 'filename' ) || pick.get( 'title' ) || '' ) );
		} );
		frame.open();
	} );
	$( document ).on( 'click', '#sd_biz_logo_remove', function() {
		$( '#sd_biz_logo' ).val( '' );
		$( '#sd_biz_logo_name' ).text( '' );
		$( this ).prop( 'hidden', true );
	} );

	/* Your business: an Add slot in the receipt's heading opens the form on that field ( the logo slot opens the media library ). */
	$( document ).on( 'click', '[data-sd-biz-add]', function() {
		var to = String( $( this ).attr( 'data-sd-biz-add' ) );
		setBusiness( true );
		if ( 'logo' === to ) { $( '#sd_biz_logo_pick' ).trigger( 'click' ); return; }
		$( '#' + to ).trigger( 'focus' );
	} );

	/* Store pages ( Matt: changing one confused people ): Change opens a dialog that says what the page does and when to change it,
	   lists your pages with whether each already shows the store, and offers a new page. */
	var timer = 0, seq = 0;
	function pd( el ) { return $( el ).closest( 'dialog.ecsd2-pd' ); }
	$( document ).on( 'click', 'button[data-sd-pick]', function() {
		var dialog = document.getElementById( 'sd_pd_' + $( this ).attr( 'data-sd-pick' ) );
		if ( ! dialog || typeof dialog.showModal !== 'function' ) { return; }
		var $d = $( dialog );
		tab( $d, 'pick', false );
		$d.find( '.ecsd2-pd-q' ).val( '' );
		chosen( $d, null );
		dialog.showModal();
		$d.find( '.ecsd2-pd-q' ).trigger( 'focus' );
		search( $d );
	} );
	function tab( $d, which, focus ) {
		$d.find( '[role="tab"]' ).each( function() {
			var on = $( this ).attr( 'data-sd-tab' ) === which;
			$( this ).attr( { 'aria-selected': on ? 'true' : 'false', tabindex: on ? '0' : '-1' } );
			$( '#' + $( this ).attr( 'aria-controls' ) ).prop( 'hidden', ! on );
			if ( on && focus ) { this.focus(); }
		} );
	}
	$( document ).on( 'click', '.ecsd2-pd-tab', function() {
		var $d = pd( this );
		tab( $d, String( $( this ).attr( 'data-sd-tab' ) ), true );
		if ( 'new' === $( this ).attr( 'data-sd-tab' ) ) { $d.find( '.ecsd2-pd-title' ).trigger( 'focus' ); }
	} );
	$( document ).on( 'keydown', '.ecsd2-pd-tab', function( e ) {
		if ( 'ArrowRight' !== e.key && 'ArrowLeft' !== e.key ) { return; }
		e.preventDefault();
		var $tabs = pd( this ).find( '.ecsd2-pd-tab' ), i = $tabs.index( this );
		var $to = $tabs.eq( ( i + ( 'ArrowRight' === e.key ? 1 : -1 ) + $tabs.length ) % $tabs.length );
		tab( pd( this ), String( $to.attr( 'data-sd-tab' ) ), true );
	} );
	function search( $d ) {
		var mine = ++seq, $list = $d.find( '.ecsd2-pd-list' );
		$list.attr( 'aria-busy', 'true' );
		send( { do: 'pages', key: String( $d.attr( 'data-sd-page' ) ), value: String( $d.find( '.ecsd2-pd-q' ).val() || '' ) } ).then( function( d ) {
			if ( mine !== seq ) { return; }
			$list.empty().removeAttr( 'aria-busy' );
			chosen( $d, null );
			if ( ! d.pages || ! d.pages.length ) {
				$( '<li class="is-empty"></li>' ).text( String( $d.attr( 'data-none' ) ) ).appendTo( $list );
				return;
			}
			$.each( d.pages, function( i, p ) {
				var $b = $( '<button type="button" role="option" aria-selected="false" class="ecsd2-pd-row"></button>' ).data( 'sdRow', p ).attr( 'id', $d.attr( 'id' ) + '_r' + i );
				var $t = $( '<span class="ecsd2-pd-row-text"></span>' ).appendTo( $b );
				$( '<b></b>' ).text( String( p.label ) ).appendTo( $t );
				if ( p.hint ) { $( '<small></small>' ).text( String( p.hint ) ).appendTo( $t ); }
				var state = p.current ? [ 'is-now', X.page_now || 'In use now' ] : ( p.has ? [ 'is-ok', X.page_has || 'Shows it' ] : ( p.elementor ? [ 'is-no', X.page_elementor || 'Elementor page' ] : [ 'is-no', X.page_lacks || 'Doesn’t show it yet' ] ) );
				$( '<span class="ecsd2-pd-badge"></span>' ).addClass( state[ 0 ] ).text( state[ 1 ] ).appendTo( $b );
				$( '<li></li>' ).append( $b ).appendTo( $list );
			} );
		}, function( msg ) { $list.removeAttr( 'aria-busy' ); toast( msg, 'error' ); } );
	}
	/* The chosen page: what using it means, with the shortcode added for you when it lacks it ( not on an Elementor page ). */
	function chosen( $d, $row ) {
		var $box = $d.find( '.ecsd2-pd-chosen' ).empty(), $use = $d.find( '.ecsd2-pd-use' );
		$d.find( '.ecsd2-pd-row' ).attr( 'aria-selected', 'false' );
		if ( ! $row ) { $box.prop( 'hidden', true ); $use.prop( 'disabled', true ); return; }
		var p = $row.data( 'sdRow' ) || {};
		$row.attr( 'aria-selected', 'true' );
		var fill = function( s ) { return String( s || '' ).replace( '%s', String( p.label ) ); };
		if ( p.current ) {
			$( '<p class="is-ok"></p>' ).text( String( $d.attr( 'data-current' ) ) ).appendTo( $box );
		} else if ( p.has ) {
			$( '<p class="is-ok"></p>' ).text( fill( $d.attr( 'data-has' ) ) ).appendTo( $box );
		} else {
			$( '<p class="is-no"></p>' ).text( fill( $d.attr( 'data-lacks' ) ) ).appendTo( $box );
			if ( p.elementor ) {
				var $p = $( '<p></p>' ).text( String( $d.attr( 'data-elementor' ) ) + ' ' ).appendTo( $box );
				if ( p.edit ) { $( '<a target="_blank" rel="noopener noreferrer"></a>' ).attr( 'href', String( p.edit ) ).text( String( $d.attr( 'data-editor' ) ) ).appendTo( $p ); }
			} else if ( p.edit ) {
				var $lab = $( '<label class="ecsd2-check"></label>' ).appendTo( $box );
				$( '<input type="checkbox" class="ecsd2-pd-add" checked />' ).appendTo( $lab );
				$( '<span></span>' ).text( fill( $d.attr( 'data-add' ) ) ).appendTo( $lab );
				$( '<p class="ecsd2-pd-noadd" hidden></p>' ).text( String( $d.attr( 'data-noadd' ) ) ).appendTo( $box );
			}
		}
		if ( p.used_as ) { $( '<p class="is-no"></p>' ).text( String( $d.attr( 'data-used' ) ).replace( '%s', String( p.used_as ) ) ).appendTo( $box ); }
		$box.prop( 'hidden', false );
		$use.prop( 'disabled', !! p.current );
	}
	$( document ).on( 'change', '.ecsd2-pd-add', function() {
		pd( this ).find( '.ecsd2-pd-noadd' ).prop( 'hidden', this.checked );
	} );
	$( document ).on( 'click', '.ecsd2-pd-row', function() { chosen( pd( this ), $( this ) ); } );
	$( document ).on( 'input', '.ecsd2-pd-q', function() {
		var $d = pd( this );
		clearTimeout( timer );
		timer = setTimeout( function() { search( $d ); }, 250 );
	} );
	$( document ).on( 'keydown', '.ecsd2-pd-q', function( e ) {
		if ( 'ArrowDown' === e.key ) { e.preventDefault(); pd( this ).find( '.ecsd2-pd-row' ).first().trigger( 'focus' ); }
		if ( 'Enter' === e.key ) { e.preventDefault(); }
	} );
	$( document ).on( 'keydown', '.ecsd2-pd-row', function( e ) {
		var $li = $( this ).closest( 'li' );
		if ( 'ArrowDown' === e.key ) { e.preventDefault(); $li.next().find( 'button' ).trigger( 'focus' ); }
		if ( 'ArrowUp' === e.key ) {
			e.preventDefault();
			var $prev = $li.prev().find( 'button' );
			if ( $prev.length ) { $prev.trigger( 'focus' ); } else { pd( this ).find( '.ecsd2-pd-q' ).trigger( 'focus' ); }
		}
	} );
	$( document ).on( 'click', '.ecsd2-pd-use', function() {
		var $btn = $( this ), $d = pd( this ), $row = $d.find( '.ecsd2-pd-row[aria-selected="true"]' );
		if ( ! $row.length ) { return; }
		var p = $row.data( 'sdRow' ) || {}, $add = $d.find( '.ecsd2-pd-add' );
		run( $btn, { do: 'page', key: String( $d.attr( 'data-sd-page' ) ), value: String( p.value ), add: ( $add.length && $add.is( ':checked' ) ) ? '1' : '' } ).then( function() { if ( $d[ 0 ].open ) { $d[ 0 ].close(); } } );
	} );
	function slug( s ) {
		s = String( s || '' ).toLowerCase();
		if ( s.normalize ) { s = s.normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ); }
		return s.replace( /[^a-z0-9\s-]/g, '' ).trim().replace( /[\s-]+/g, '-' );
	}
	$( document ).on( 'input', '.ecsd2-pd-title', function() {
		var $d = pd( this );
		$d.find( '.ecsd2-pd-slug' ).text( String( $d.attr( 'data-home' ) ) + '/' + slug( $( this ).val() ) );
	} );
	$( document ).on( 'click', '.ecsd2-pd-create', function() {
		var $btn = $( this ), $d = pd( this );
		run( $btn, { do: 'create', value: String( $btn.attr( 'data-sd-value' ) ), title: String( $d.find( '.ecsd2-pd-title' ).val() || '' ) } ).then( function() { if ( $d[ 0 ].open ) { $d[ 0 ].close(); } } );
	} );

	/* The price formats are one choice ( a radio group ): arrow keys move between them, Enter or Space picks. */
	$( document ).on( 'keydown', '.ecsd2-presets [role="radio"]', function( e ) {
		var step = ( 'ArrowRight' === e.key || 'ArrowDown' === e.key ) ? 1 : ( ( 'ArrowLeft' === e.key || 'ArrowUp' === e.key ) ? -1 : 0 );
		if ( ! step ) { return; }
		e.preventDefault();
		var $all = $( this ).closest( '[role="radiogroup"]' ).find( '[role="radio"]' ), i = $all.index( this );
		var $to = $all.eq( ( i + step + $all.length ) % $all.length );
		$all.attr( 'tabindex', '-1' );
		$to.attr( 'tabindex', '0' ).trigger( 'focus' );
	} );

	/* Reached from the admin search ( setup-v2.js points it out ): open the part that holds the field first. */
	$( document ).on( 'ecsu:point', function( e, el ) {
		if ( $( el ).closest( '#sd_custom' ).length ) { setCustom( true ); }
		if ( $( el ).closest( '#sd_biz_form' ).length ) { setBusiness( true ); }
	} );

	function restore() {
		var open = false;
		try { open = '1' === window.sessionStorage.getItem( OPEN_KEY ); } catch ( e ) { /* private mode */ }
		if ( open ) { setCustom( true ); }
	}
	$( document ).on( 'ecsu:redrawn', restore );

	/* ---- 6.0.7: prices in other currencies ( the exchange rates, saved whole as rows change: do=rates ) ---- */
	function rateRows() {
		return $( '#sd_rate_list .ecsd2-rate' ).map( function() {
			return { code: String( $( this ).find( '.ecsd2-rate-code' ).val() || '' ), rate: $.trim( String( $( this ).find( '.ecsd2-rate-in' ).val() || '' ) ) };
		} ).get();
	}
	function rateError( msg ) {
		$( '#sd_rate_error' ).text( msg || '' ).prop( 'hidden', ! msg );
	}
	function saveRates( $el ) {
		rateError( '' );
		var rows = rateRows();
		/* A row still being filled in ( a currency and no rate yet, or the other way round ) waits. */
		var waiting = rows.some( function( r ) { return ( '' === r.code ) !== ( '' === r.rate ); } );
		if ( waiting ) { return; }
		var data = { do: 'rates', rates: rows.filter( function( r ) { return '' !== r.code; } ) };
		window.ecsu.quick( $el, 'rates', function() {
			return send( data ).then( null, function( msg ) { rateError( msg ); return $.Deferred().reject( msg ).promise(); } );
		}, null );
	}
	function rateNumber( v ) {
		v = $.trim( String( v || '' ) );
		if ( v.indexOf( ',' ) > -1 && v.indexOf( '.' ) < 0 ) { v = v.replace( ',', '.' ); }
		return ( '' !== v && ! isNaN( v ) ) ? parseFloat( v ) : NaN;
	}
	function rateShown( $row ) {
		var fmt = {};
		try { fmt = JSON.parse( String( $row.attr( 'data-fmt' ) || '{}' ) ) || {}; } catch ( e ) { fmt = {}; }
		var rate = rateNumber( $row.find( '.ecsd2-rate-in' ).val() ), sample = parseFloat( $row.attr( 'data-sample' ) || '19.99' );
		if ( ! fmt.symbol || isNaN( rate ) || rate <= 0 ) { $row.find( '.ecsd2-rate-shown-v' ).text( '' ); return; }
		var places = parseInt( fmt.decimals, 10 ), amount = ( sample * rate ).toFixed( isNaN( places ) ? 2 : places );
		var parts = amount.split( '.' ), whole = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, String( fmt.thou || '' ) );
		var number = whole + ( parts[ 1 ] ? String( fmt.dec || '.' ) + parts[ 1 ] : '' ), gap = fmt.space ? ' ' : '';
		$row.find( '.ecsd2-rate-shown-v' ).text( fmt.before ? fmt.symbol + gap + number : number + gap + fmt.symbol );
	}
	$( document ).on( 'click', '#sd_rate_add', function() {
		var tpl = document.getElementById( 'sd_rate_new' ), list = document.getElementById( 'sd_rate_list' );
		if ( ! tpl || ! list ) { return; }
		var n = list.querySelectorAll( '.ecsd2-rate' ).length;
		var $row = $( $.parseHTML( $.trim( tpl.innerHTML.replace( /sd_rate_code_\d+/g, 'sd_rate_code_new' + n ) ) ) ).filter( '.ecsd2-rate' );
		$( list ).append( $row );
		$( '.ecsd2-rate-cols' ).prop( 'hidden', false );
		if ( window.ecsu && window.ecsu.combo ) { window.ecsu.combo( $row[ 0 ] ); }
		var $btn = $row.find( '.ecsu-combo-btn' );
		( $btn.length ? $btn : $row.find( 'select' ) ).trigger( 'focus' );
	} );
	$( document ).on( 'change', '#sd_rate_list .ecsd2-rate-code', function() {
		var $row = $( this ).closest( '.ecsd2-rate' ), code = String( $( this ).val() || '' );
		$row.attr( 'data-code', code ).find( '.ecsd2-rate-to' ).text( code );
		if ( '' === $.trim( String( $row.find( '.ecsd2-rate-in' ).val() || '' ) ) ) { $row.find( '.ecsd2-rate-in' ).trigger( 'focus' ); return; }
		saveRates( $( this ) );
	} );
	$( document ).on( 'input', '#sd_rate_list .ecsd2-rate-in', function() { rateShown( $( this ).closest( '.ecsd2-rate' ) ); } );
	$( document ).on( 'change', '#sd_rate_list .ecsd2-rate-in', function() {
		var $in = $( this ), v = $.trim( String( $in.val() || '' ) );
		if ( '' !== v && ( isNaN( rateNumber( v ) ) || rateNumber( v ) <= 0 ) ) { rateError( X.rate_number || 'Enter a rate above zero, such as 0.92.' ); return; }
		saveRates( $in );
	} );
	/* Enter leaves the box, so the browser's own change saves it once ( a change sent here as well saved it twice ). */
	$( document ).on( 'keydown', '#sd_rate_list .ecsd2-rate-in', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); this.blur(); }
	} );
	$( document ).on( 'click', '#sd_rate_list .ecsd2-rate-remove', function() {
		var $row = $( this ).closest( '.ecsd2-rate' ), filled = '' !== String( $row.find( '.ecsd2-rate-code' ).val() || '' );
		var $next = $row.next( '.ecsd2-rate' ).length ? $row.next( '.ecsd2-rate' ) : $row.prev( '.ecsd2-rate' );
		$row.remove();
		( $next.length ? $next.find( '.ecsd2-rate-remove' ) : $( '#sd_rate_add' ) ).trigger( 'focus' );
		if ( filled ) { saveRates( $( '#sd_rate_add' ) ); }
	} );

	$( function() {
		restore();
	} );
}( jQuery ) );
