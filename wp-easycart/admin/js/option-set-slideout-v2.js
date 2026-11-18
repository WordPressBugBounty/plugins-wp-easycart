/**
 * WP EasyCart — Create Option Set slideout ( V2 ).
 *
 * Entry points:
 *   ecosv2_open( { origin: 'product'|'standalone', type: 'basic-combo', after: 'edit'|'close' } )
 *     6.0.5: type 'combo' / 'swatch' opens Dropdown / Swatches as a modifier ( "What each choice does", Pro ).
 *     after: 'edit' sends the merchant to the full option editor for the new set once it is
 *     created ( default on the Option Sets screens ); 'close' just closes ( product editors,
 *     which pick the new set up from the ecosv2:created event ).
 *   ecosv2_close()
 *
 * Legacy routes that land here:
 *   wp_easycart_admin_open_slideout( 'new_option_box' )      → basic option set
 *   wp_easycart_admin_open_slideout( 'new_adv_option_box' )  → modifier ( PRO )
 *   Option Sets page: any "Add New" link with ec_admin_form_action=add-new-option
 *
 * After a successful save the panel does exactly what the legacy flow did so
 * every existing consumer keeps working: the new set is inserted into
 * #ec_new_product_option1..5 and #option1..5, the PRO callbacks
 * wp_easycart_pro_add_new_basic_option_insert / _advanced_option_insert fire,
 * and jQuery( document ).trigger( 'ecosv2:created', data ) is raised.
 *
 * Server: ec_admin_ajax_ecv2_save_option_set ( one request creates the set and
 * every choice; nonce 'wp-easycart-optionset-quick-edit' ).
 *
 * 6.0.7: the option builder window ( plan and D1–D9: https://claude.ai/artifact/PKnM67TKbwkAus7YGRfqcQ ). From a product
 * ( opts.product_id, else window.ecosv2_host.product_id() ) it has three modes ( data-mode on #ecosv2_box ):
 *   ecosv2_open( { origin: 'product', product_id, mode: 'pick', kind: 'all'|'variation'|'modifier' } )  use one the store has
 *   ecosv2_open( { origin: 'product', product_id, mode: 'new', type } )                                 make a new one; who uses it
 *   ecosv2_open( { origin: 'product', product_id, mode: 'edit', option_id } )                           change one; who it is for
 * Beside the form: the product page preview and what Add or Save does to the product ( paint_impact() ), from
 * ecv2_option_builder_product. A page that adds the set to the product itself sets window.ecosv2_host:
 *   { product_id(), attach( r, cb ) ( cb: message, done(), cancel(), fail( message ) ), refresh(), attach_now ( false: the page adds
 *     it on its own Save, so a set is made for every product ) }
 * Without one the window announces the set as before ( ecosv2:created and the PRO insert callbacks ).
 * Server: wp_easycart_admin_option_builder ( ecv2_option_builder_* ), the editor's ecv2_option_save for a change everywhere.
 */
( function( $ ) {
	'use strict';

	var V = window.ecosv2_vars || {};
	var L = V.lang || {};
	var B = V.builder || {};
	var AJAX = ( window.wpeasycart_admin_ajax_object && wpeasycart_admin_ajax_object.ajax_url ) || window.ajaxurl;

	/* 6.0.7: "%s" / "%d" / "%1$s" filled in order or by number. */
	function F( s ) {
		var a = arguments, i = 0;
		return String( s == null ? '' : s ).replace( /%(\d+)\$[sd]|%[sd]/g, function( m, n ) {
			var k = n ? parseInt( n, 10 ) : ++i;
			return a[ k ] == null ? '' : a[ k ];
		} );
	}
	function T( key, fallback ) { return L[ key ] || fallback; }
	function post( action, data, nonce ) {
		return $.ajax( { url: AJAX, type: 'POST', dataType: 'json', data: $.extend( { action: action, nonce: nonce || B.nonce }, data || {} ) } );
	}

	var VARIATION = { 'basic-combo': 1, 'basic-swatch': 1 };            // stock-creating, free
	var LISTED    = { 'radio': 1, 'checkbox': 1, 'grid': 1 };            // PRO types that still take a list of choices
	var NUMERIC   = { 'number': 1, 'dimensions1': 1, 'dimensions2': 1 };
	var SIZE      = { 'dimensions1': 1, 'dimensions2': 1 }; /* 6.0.5: a size has no price of its own ( its area scales the product price ) */
	var TEXTUAL   = { 'text': 1, 'textarea': 1 };

	var SWATCH    = { 'basic-swatch': 1, 'swatch': 1 };                  // types whose choices carry a color / image

	/* 6.0.5: Dropdown / Swatches made as modifiers save as these types ( "What each choice does" ). */
	var AS_MODIFIER = { 'basic-combo': 'combo', 'basic-swatch': 'swatch' };
	var AS_MODIFIER_OF = { 'combo': 'basic-combo', 'swatch': 'basic-swatch' }; /* 6.0.7: a saved modifier Dropdown / Swatches, opened in Edit */

	var state = { origin: 'standalone', type: 'basic-combo', kind: 'variation', after: 'close', label_touched: false, saving: false, hints: {}, ctx: null,
		/* 6.0.7 */
		mode: 'new', product_id: 0, product: null, scope: 'own', scope_set: false, edit: null, for_all: true, match: null, match_seq: 0,
		pick: { kind: 'all', q: '', offset: 0, items: [], sel: null, more: false, counts: {}, seq: 0, loaded: false },
		addto: { on: false, chosen: {}, items: [], seq: 0, timer: 0 } };

	function $box() { return $( '#ecosv2_box' ); }
	function $f( id ) { return $( '#' + id ); }
	function val( id ) { return $.trim( String( $f( id ).val() == null ? '' : $f( id ).val() ) ); }
	function esc( s ) { return $( '<span>' ).text( s == null ? '' : s ).html(); }
	/* 6.0.5: the store's own format ( symbol before or after, separators, decimals: ecosv2_vars.money ). */
	function fmt( n ) {
		var m = V.money || {}, d = parseInt( null == m.decimals ? V.decimals : m.decimals, 10 ), x = Number( n ) || 0;
		if ( isNaN( d ) ) { d = 2; }
		var p = Math.abs( x ).toFixed( d ).split( '.' ), s = null == m.symbol ? ( V.currency || '$' ) : m.symbol;
		var t = p[0].replace( /\B(?=(\d{3})+(?!\d))/g, null == m.group ? ',' : m.group ) + ( p[1] ? ( m.dec || '.' ) + p[1] : '' );
		var sp = m.space ? '\u00a0' : ''; /* 6.0.5: 93,00 € */
		return ( x < 0 ? '-' : '' ) + ( ( undefined === m.before || m.before ) ? s + sp + t : t + sp + s );
	}
	function toast( msg, type ) {
		if ( typeof window.ecv2_toast === 'function' ) { window.ecv2_toast( msg, type || 'success' ); return; }
		var $t = $( '<div class="ecosv2-toast">' ).toggleClass( 'is-error', type === 'error' ).text( msg ).appendTo( 'body' );
		setTimeout( function() { $t.fadeOut( 200, function() { $t.remove(); } ); }, 2600 );
	}
	function loader( on ) { $f( 'ecosv2_loader' ).toggleClass( 'is-on', !! on ); }
	function takes_list( t ) { return !! ( VARIATION[ t ] || LISTED[ t ] ); }
	function has_pro() { return $box().attr( 'data-pro' ) === '1'; }
	function is_swatch_type( t ) { return !! SWATCH[ t ]; }
	/* The type the set is saved as: the tile's, or its modifier type when a Dropdown / Swatches tile makes add-ons. */
	function etype() { return ( 'modifier' === state.kind && AS_MODIFIER[ state.type ] ) ? AS_MODIFIER[ state.type ] : state.type; }
	function paint_type() {
		$box().attr( 'data-type', etype() );
		$f( 'ecosv2_type_hint' ).text( state.hints[ etype() ] || '' );
		$( '#ecosv2_kind input[name="ecosv2_kind"]' ).each( function() {
			this.checked = ( this.value === state.kind );
			$( this ).closest( '.ecosv2-kind-opt' ).toggleClass( 'is-on', this.checked );
		} );
		paint_sub();
	}
	/* Opened from a product: where the new set goes. */
	function paint_sub() {
		var ctx = state.ctx;
		if ( ! ctx ) { return; }
		var who = ctx.title !== '' ? ctx.title : ( L.this_product || 'this product' );
		if ( VARIATION[ etype() ] ) {
			$f( 'ecosv2_sub_product' ).html( ( L.sub_product || 'It will be added to <strong>%1</strong> as slot %2. Reusable on any other product too.' ).replace( '%1', esc( who ) ).replace( '%2', ctx.slot ) );
		} else {
			$f( 'ecosv2_sub_product' ).html( ( L.sub_product_mod || 'It will be added to <strong>%1</strong> as a modifier. Reusable on any other product too.' ).replace( '%1', esc( who ) ) );
		}
	}

	/* Swatch value: "#rrggbb" or "#rrggbb,#rrggbb" ( color, every store ) or an image URL ( PRO ).
	 * Same format and rules as the full option editor ( option-editor-v2.js / sanitize_icon() ). */
	function swatch_colors( icon ) {
		icon = $.trim( String( icon || '' ) );
		if ( ! icon || icon.charAt( 0 ) !== '#' ) { return null; }
		var parts = $.map( icon.split( ',' ), function( x ) { return $.trim( x ); } );
		if ( parts.length > 2 ) { return null; }
		for ( var k = 0; k < parts.length; k++ ) { if ( ! /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test( parts[ k ] ) ) { return null; } }
		return parts;
	}
	function swatch_css( icon ) {
		var cols = swatch_colors( icon );
		if ( cols ) { return { 'background-image': cols.length === 2 ? 'linear-gradient(135deg,' + cols[0] + ' 50%,' + cols[1] + ' 50%)' : 'none', 'background-color': cols[0] }; }
		return icon ? { 'background-image': 'url("' + String( icon ).replace( /["\\]/g, '' ) + '")', 'background-color': '' } : { 'background-image': '', 'background-color': '' };
	}
	function set_swatch( btn, icon ) {
		var cols = swatch_colors( icon );
		$( btn ).attr( 'data-icon', icon || '' )
			.toggleClass( 'has-color', !! cols )
			.toggleClass( 'has-image', !! icon && ! cols )
			.css( swatch_css( icon ) );
		render();
	}

	/* ------------------------------------------------------------------ */
	/* Type                                                                */
	/* ------------------------------------------------------------------ */

	window.ecosv2_set_type = function( el ) {
		var t = $( el ).attr( 'data-type' );
		if ( ! t ) { return; }
		if ( ! VARIATION[ t ] && ! has_pro() ) {
			if ( typeof window.ecdv2_upsell === 'function' ) { window.ecdv2_upsell( { context: 'products', feature: 'modifiers' } ); }
			return;
		}
		state.type = t;
		$( '.ecosv2-tile' ).removeClass( 'is-on' );
		$( el ).addClass( 'is-on' );
		paint_type();
		default_scope();
		render();
	};

	/* 6.0.5: what each Dropdown / Swatches choice does. A modifier needs Pro ( a free store gets the upsell and stays on variations ). */
	function set_kind( kind ) {
		if ( 'modifier' === kind && ! has_pro() ) {
			state.kind = 'variation';
			paint_type();
			if ( typeof window.ecdv2_upsell === 'function' ) { window.ecdv2_upsell( { context: 'products', feature: 'modifiers' } ); }
			return;
		}
		state.kind = ( 'modifier' === kind ) ? 'modifier' : 'variation';
		paint_type();
		default_scope();
		render();
	}

	/* 6.0.7 ( D2 ): made from a product, a variation set starts as the product's own and a modifier as the store's, until the merchant
	   picks one. */
	function default_scope() {
		if ( ! state.scope_set ) {
			state.scope = VARIATION[ etype() ] ? 'own' : 'shared';
		}
	}

	/* 6.0.7 ( D5 ): "Size: S, M, L" typed in the name fills the choices ( the product editor's small form did this ). */
	function split_name() {
		var text = $f( 'ecosv2_name' ).val() || '', at = text.indexOf( ':' );
		if ( 'new' !== state.mode || -1 === at || ! takes_list( state.type ) ) { return; }
		var parts = $.grep( $.map( text.substr( at + 1 ).split( ',' ), function( x ) { return $.trim( x ); } ), function( x ) { return '' !== x; } );
		if ( ! parts.length ) { return; }
		$f( 'ecosv2_name' ).val( $.trim( text.substr( 0, at ) ) );
		$( '#ecosv2_rows .ecosv2-irow' ).each( function() { if ( '' === $.trim( $( this ).find( '.ecosv2-nm' ).val() ) ) { $( this ).remove(); } } );
		$.each( parts, function( i, p ) { ecosv2_add_row( p, '', false ); } );
		derive_label();
		check_name();
		render();
	}

	/* ------------------------------------------------------------------ */
	/* Naming                                                              */
	/* ------------------------------------------------------------------ */

	function derive_label() {
		var n = val( 'ecosv2_name' );
		if ( state.label_touched ) { return; }
		$f( 'ecosv2_label' ).val( n === '' ? '' : ( L.label_tpl || 'Choose a %s' ).replace( '%s', n.toLowerCase() ) );
	}

	/* ------------------------------------------------------------------ */
	/* Choices                                                             */
	/* ------------------------------------------------------------------ */

	/* model ( 6.0.7, Edit ): the choice as the option editor keeps it ( wp_easycart_admin_option_editor_v2::item_to_model() ); its other
	   fields go back unchanged, and a price or weight set another way than Add shows read only. */
	window.ecosv2_add_row = function( name, price, focus, model ) {
		var $r = $( '<div class="ecosv2-irow">' );
		if ( model ) {
			$r.attr( 'data-id', model.id ).data( 'model', model );
		} else if ( 'edit' === state.mode ) {
			$r.addClass( 'is-new' );
		}
		$r.append( '<span class="ecosv2-drag" title="' + esc( L.drag || 'Drag to reorder' ) + '" aria-hidden="true"><svg viewBox="0 0 10 16"><circle cx="3" cy="3" r="1.3"/><circle cx="7" cy="3" r="1.3"/><circle cx="3" cy="8" r="1.3"/><circle cx="7" cy="8" r="1.3"/><circle cx="3" cy="13" r="1.3"/><circle cx="7" cy="13" r="1.3"/></svg></span>' );
		$r.append( '<button type="button" class="ecosv2-swatch ecosv2-col-swatch" data-swatch-only data-icon="" title="' + esc( L.swatch_title || 'Set a color or image' ) + '" aria-label="' + esc( L.swatch_title || 'Set a color or image' ) + '"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M21 16l-5-5-9 9"/></svg></button>' );
		$r.append( $( '<input type="text" class="ecv2-input ecosv2-nm">' ).attr( 'placeholder', L.choice_name || 'Choice name' ).val( name || '' ) );
		$r.append( $( '<input type="text" class="ecv2-input ecosv2-sku">' ).attr( 'placeholder', '-sm' ) );
		$r.append( '<div class="ecosv2-prefix"><span>' + esc( V.currency || '$' ) + '</span><input type="number" step=".01" class="ecv2-input ecosv2-pr" placeholder="0.00" value="' + esc( price || '' ) + '"></div>' );
		$r.append( '<div class="ecosv2-prefix"><span>' + esc( V.weight_unit || 'lb' ) + '</span><input type="number" step=".01" class="ecv2-input ecosv2-wt" placeholder="0.0"></div>' );
		$r.append( '<button type="button" class="ecosv2-rm" aria-label="' + esc( L.remove || 'Remove' ) + '">×</button>' );
		if ( model ) {
			$r.find( '.ecosv2-sku' ).val( model.sku || '' );
			$r.find( '.ecosv2-pr' ).val( 'add' === model.price_type && ! Number( model.price ) ? '' : model.price ).prop( 'disabled', 'add' !== model.price_type ).attr( 'title', 'add' !== model.price_type ? T( 'price_elsewhere', 'Priced another way on the option set page.' ) : null );
			$r.find( '.ecosv2-wt' ).val( 'add' === model.weight_type && ! Number( model.weight ) ? '' : model.weight ).prop( 'disabled', 'add' !== model.weight_type );
			if ( model.icon ) {
				set_swatch( $r.find( '.ecosv2-swatch' )[ 0 ], model.icon );
			}
		}
		$f( 'ecosv2_rows' ).append( $r );
		if ( focus !== false && ! name ) { $r.find( '.ecosv2-nm' ).trigger( 'focus' ); }
		render();
		return $r;
	};

	window.ecosv2_toggle_paste = function() {
		var $p = $f( 'ecosv2_paste' );
		$p.prop( 'hidden', ! $p.is( '[hidden]' ) );
		if ( ! $p.is( '[hidden]' ) ) { $f( 'ecosv2_pastebox' ).trigger( 'focus' ); }
	};

	window.ecosv2_do_paste = function() {
		var lines = val( 'ecosv2_pastebox' ).split( /\r?\n/ );
		// Drop the empty seed row if the user pasted straight in.
		$( '#ecosv2_rows .ecosv2-irow' ).each( function() { if ( $.trim( $( this ).find( '.ecosv2-nm' ).val() ) === '' ) { $( this ).remove(); } } );
		$.each( lines, function( i, l ) {
			l = $.trim( l ); if ( l === '' ) { return; }
			var m = l.match( /^(.*?)\s*\+\s*([\d.]+)\s*$/ );
			ecosv2_add_row( m ? $.trim( m[ 1 ] ) : l, m ? m[ 2 ] : '', false );
		} );
		$f( 'ecosv2_pastebox' ).val( '' );
		$f( 'ecosv2_paste' ).prop( 'hidden', true );
		render();
	};

	/* Choices on show; a choice marked removed in Edit ( 6.0.7 ) is left out. */
	function rows() {
		return $( '#ecosv2_rows .ecosv2-irow' ).not( '.is-removed' ).map( function() {
			var $r = $( this );
			return {
				name:   $.trim( $r.find( '.ecosv2-nm' ).val() ),
				sku:    $.trim( $r.find( '.ecosv2-sku' ).val() ),
				price:  $.trim( $r.find( '.ecosv2-pr' ).val() ),
				weight: $.trim( $r.find( '.ecosv2-wt' ).val() ),
				icon:   is_swatch_type( etype() ) ? ( $r.find( '.ecosv2-swatch' ).attr( 'data-icon' ) || '' ) : ''
			};
		} ).get();
	}

	/* 6.0.5: the smallest copy at least 400px on its short side ( a 200px swatch on a sharp screen ), else the full image: the thumbnail
	   ( 150px, 80px on some sites ) showed small in large swatches. The storefront picks the copy each swatch size needs ( ec_optionitem::swatch_image_url() ). */
	function swatch_image( a ) {
		var best = null;
		$.each( a.sizes || {}, function( k, s ) {
			if ( s && s.url && Math.min( s.width, s.height ) >= 400 && ( ! best || s.width * s.height < best.width * best.height ) ) { best = s; }
		} );
		return best ? best.url : a.url;
	}
	function pick_image( btn ) {
		if ( ! window.wp || ! wp.media ) { toast( L.no_media || 'The media library is not available on this page.', 'error' ); return; }
		var frame = wp.media( { title: L.pick_photo || 'Choose a photo', button: { text: L.use_photo || 'Use this photo' }, multiple: false, library: { type: 'image' } } );
		frame.on( 'select', function() {
			var a = frame.state().get( 'selection' ).first().toJSON();
			set_swatch( btn, swatch_image( a ) );
		} );
		frame.open();
	}

	function close_swatch_popover() {
		$( '.ecosv2-swpop' ).remove();
		$( document ).off( 'mousedown.ecosv2swpop' );
	}

	/* Color ( every store ) or image ( PRO ) picker, anchored to the row's swatch button. */
	function open_swatch_popover( btn ) {
		close_swatch_popover();
		var $btn = $( btn ), icon = $btn.attr( 'data-icon' ) || '', cols = swatch_colors( icon ) || [];
		var c1 = cols[0] || '#3b82f6', c2 = cols[1] || '#ffffff', two = cols.length === 2, pro = has_pro();
		var lock = '<svg class="ecosv2-lock-icon" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3" y="7" width="10" height="7" rx="1.5"/><path d="M5 7V5a3 3 0 016 0v2"/></svg>';
		var $p = $( '<div class="ecosv2-swpop" role="dialog">' +
			'<div class="ecosv2-swpop-tabs"><button type="button" class="is-on" data-tab="color">' + esc( L.color || 'Color' ) + '</button><button type="button" data-tab="image">' + esc( L.image || 'Image' ) + ( pro ? '' : ' ' + lock ) + '</button></div>' +
			'<div class="ecosv2-swpop-body" data-tab="color">' +
				'<div class="ecosv2-swpop-row"><input type="color" class="ecosv2-swpop-c1"><input type="text" class="ecv2-input ecosv2-swpop-h1" maxlength="7" spellcheck="false"></div>' +
				'<label class="ecosv2-swpop-two"><input type="checkbox" class="ecosv2-swpop-toggle2"> ' + esc( L.two_tone || 'Two-tone' ) + '</label>' +
				'<div class="ecosv2-swpop-row ecosv2-swpop-row2"><input type="color" class="ecosv2-swpop-c2"><input type="text" class="ecv2-input ecosv2-swpop-h2" maxlength="7" spellcheck="false"></div>' +
				'<div class="ecosv2-swpop-presets"></div>' +
			'</div>' +
			'<div class="ecosv2-swpop-body" data-tab="image" hidden>' +
				( pro
					? '<p>' + esc( L.image_hint || 'Use a photo or pattern instead of a flat color.' ) + '</p><button type="button" class="ecv2-btn ecv2-btn-sm ecosv2-swpop-pick">' + esc( L.choose_image || 'Choose image…' ) + '</button>'
					: '<p><span class="ecosv2-pill">' + esc( ( window.wp_easycart_edition && window.wp_easycart_edition.badge_pro ) || 'Pro/Premium' ) + '</span> ' + esc( L.image_pro || 'Photo swatches are included with Pro and Premium licenses. Color swatches are included with every store.' ) + '</p><button type="button" class="ecv2-btn ecv2-btn-sm ecosv2-swpop-upsell">' + esc( L.unlock || 'Unlock' ) + '</button>' ) +
			'</div>' +
			'<div class="ecosv2-swpop-foot"><span class="ecosv2-swpop-prev"></span><span class="ecosv2-spacer"></span>' +
				( icon ? '<button type="button" class="ecosv2-link ecosv2-swpop-clear">' + esc( L.remove_swatch || 'Remove' ) + '</button>' : '' ) +
				'<button type="button" class="ecv2-btn ecv2-btn-sm ecosv2-swpop-cancel">' + esc( L.cancel || 'Cancel' ) + '</button><button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary ecosv2-swpop-ok">' + esc( L.apply || 'Apply' ) + '</button></div>' +
		'</div>' );
		$p.find( '.ecosv2-swpop-c1, .ecosv2-swpop-h1' ).val( c1 );
		$p.find( '.ecosv2-swpop-c2, .ecosv2-swpop-h2' ).val( c2 );
		$p.find( '.ecosv2-swpop-toggle2' ).prop( 'checked', two );
		$p.find( '.ecosv2-swpop-row2' ).toggle( two );
		$.each( [ '#000000', '#ffffff', '#6b7280', '#ef4444', '#f97316', '#eab308', '#22c55e', '#0ea5e9', '#3b82f6', '#8b5cf6', '#ec4899', '#78350f' ], function( k, hex ) {
			$p.find( '.ecosv2-swpop-presets' ).append( $( '<button type="button" class="ecosv2-swpop-preset">' ).attr( { 'data-hex': hex, title: hex } ).css( 'background', hex ) );
		} );
		$( 'body' ).append( $p );
		var off = $btn.offset();
		$p.css( { top: off.top + $btn.outerHeight() + 6, left: Math.max( 8, Math.min( off.left, $( window ).width() - $p.outerWidth() - 8 ) ) } );

		function cur() {
			var a = $.trim( $p.find( '.ecosv2-swpop-h1' ).val() ), b = $p.find( '.ecosv2-swpop-toggle2' ).is( ':checked' ) ? $.trim( $p.find( '.ecosv2-swpop-h2' ).val() ) : '';
			return b ? a + ',' + b : a;
		}
		function refresh() {
			var v = cur(), ok = !! swatch_colors( v );
			$p.find( '.ecosv2-swpop-prev' ).css( ok ? swatch_css( v ) : { 'background-image': '', 'background-color': '' } ).toggleClass( 'is-bad', ! ok );
			$p.find( '.ecosv2-swpop-ok' ).prop( 'disabled', ! ok );
		}
		$p.on( 'input', '.ecosv2-swpop-c1', function() { $p.find( '.ecosv2-swpop-h1' ).val( this.value ); refresh(); } );
		$p.on( 'input', '.ecosv2-swpop-c2', function() { $p.find( '.ecosv2-swpop-h2' ).val( this.value ); refresh(); } );
		$p.on( 'input', '.ecosv2-swpop-h1', function() { if ( /^#[0-9a-f]{6}$/i.test( this.value ) ) { $p.find( '.ecosv2-swpop-c1' ).val( this.value ); } refresh(); } );
		$p.on( 'input', '.ecosv2-swpop-h2', function() { if ( /^#[0-9a-f]{6}$/i.test( this.value ) ) { $p.find( '.ecosv2-swpop-c2' ).val( this.value ); } refresh(); } );
		$p.on( 'change', '.ecosv2-swpop-toggle2', function() { $p.find( '.ecosv2-swpop-row2' ).toggle( this.checked ); refresh(); } );
		$p.on( 'click', '.ecosv2-swpop-preset', function() { var hex = $( this ).attr( 'data-hex' ); $p.find( '.ecosv2-swpop-c1, .ecosv2-swpop-h1' ).val( hex ); refresh(); } );
		$p.on( 'click', '.ecosv2-swpop-tabs button', function() {
			var t = $( this ).attr( 'data-tab' );
			$p.find( '.ecosv2-swpop-tabs button' ).removeClass( 'is-on' ); $( this ).addClass( 'is-on' );
			$p.find( '.ecosv2-swpop-body' ).prop( 'hidden', true ).filter( '[data-tab="' + t + '"]' ).prop( 'hidden', false );
			$p.find( '.ecosv2-swpop-ok' ).toggle( t === 'color' );
		} );
		$p.on( 'click', '.ecosv2-swpop-pick', function() { close_swatch_popover(); pick_image( btn ); } );
		$p.on( 'click', '.ecosv2-swpop-upsell', function() { close_swatch_popover(); if ( typeof window.ecdv2_upsell === 'function' ) { window.ecdv2_upsell( { context: 'products', feature: 'images' } ); } } );
		$p.on( 'click', '.ecosv2-swpop-clear', function() { close_swatch_popover(); set_swatch( btn, '' ); } );
		$p.on( 'click', '.ecosv2-swpop-cancel', close_swatch_popover );
		$p.on( 'click', '.ecosv2-swpop-ok', function() {
			var c = swatch_colors( cur() );
			if ( ! c ) { return; }
			close_swatch_popover();
			set_swatch( btn, c.join( ',' ).toLowerCase() );
		} );
		$( document ).on( 'mousedown.ecosv2swpop', function( e ) {
			if ( ! $( e.target ).closest( '.ecosv2-swpop, .media-modal' ).length ) { close_swatch_popover(); }
		} );
		refresh();
		$p.find( '.ecosv2-swpop-h1' ).trigger( 'focus' );
	}

	/* ------------------------------------------------------------------ */
	/* Derived display                                                     */
	/* ------------------------------------------------------------------ */

	/* 6.0.7: what the cart and orders print while Name in the cart is empty ( wp_easycart_option_names::from_label() for English prompts ). */
	function cart_hint() {
		var label = $.trim( val( 'ecosv2_label' ) ) || $.trim( val( 'ecosv2_name' ) ).split( ':' )[0];
		var n = label.replace( /^\s*(?:please\s+)?(?:choose|select|pick|enter|add)(?:\s+(?:a|an|your|the))?\s+/i, '' ).replace( /\s*(?::|…|\.\.\.)\s*$/, '' );
		n = $.trim( n );
		return n ? n.charAt( 0 ).toUpperCase() + n.slice( 1 ) : label;
	}

	function render() {
		var t = etype(), pro = has_pro(), list = takes_list( state.type );
		$f( 'ecosv2_cart_label' ).attr( 'placeholder', cart_hint() || $f( 'ecosv2_cart_label' ).attr( 'data-placeholder' ) );
		$f( 'ecosv2_choices' ).prop( 'hidden', ! list );
		/* 6.0.5: "What each choice does" only for Dropdown and Swatches; every modifier shows Required ( a list modifier has no input price ). */
		$f( 'ecosv2_kind' ).prop( 'hidden', ! VARIATION[ state.type ] );
		$f( 'ecosv2_modifier' ).prop( 'hidden', !! VARIATION[ t ] || ! pro );
		$f( 'ecosv2_input_price_row' ).prop( 'hidden', list || !! SIZE[ t ] );
		var $pt = $f( 'ecosv2_input_price_t' );
		$pt.text( 'number' === t ? $pt.attr( 'data-each' ) : $pt.attr( 'data-input' ) ); /* 6.0.5: a number box charges it for each 1 entered */
		$f( 'ecosv2_meta_num' ).prop( 'hidden', ! NUMERIC[ t ] );
		$f( 'ecosv2_meta_text' ).prop( 'hidden', ! TEXTUAL[ t ] );
		$f( 'ecosv2_error_text' ).prop( 'hidden', ! $f( 'ecosv2_required' ).is( ':checked' ) );

		var name = val( 'ecosv2_name' );
		$f( 'ecosv2_title' ).text( name !== '' ? ( L.title_named || 'Create “%s”' ).replace( '%s', name ) : ( L.title || 'Create an option set' ) );
		$f( 'ecosv2_label_hint' ).text( state.label_touched ? ( L.label_custom || 'Custom label.' ) : ( L.label_generated || 'Generated from the name — edit to override.' ) );

		var all = rows(), named = $.grep( all, function( r ) { return r.name !== ''; } );
		var min = ( 'edit' === state.mode ) ? 1 : 2; /* 6.0.7: an edit may leave one choice, as the option set page saves it */
		var need_two = list && all.length > 0 && named.length < min;
		$f( 'ecosv2_count' )
			.text( ( named.length === 1 ? ( L.one_choice || '1 choice' ) : ( L.n_choices || '%d choices' ).replace( '%d', named.length ) ) + ( need_two ? ' — ' + ( L.need_two || 'add at least 2' ) : '' ) )
			.toggleClass( 'ecosv2-err', need_two );

		// Preview: the set being made or changed, or the one picked.
		var sel = ( 'pick' === state.mode ) ? state.pick.sel : null;
		if ( sel ) {
			paint_preview( sel.type, sel.label || sel.name, $.map( sel.choices, function( c ) { return { name: c.name, price: c.price, icon: c.icon }; } ) );
		} else {
			paint_preview( t, val( 'ecosv2_label' ) || $f( 'ecosv2_label' ).attr( 'placeholder' ), named );
		}

		var ok = name !== '' && ( ! list || named.length >= min );
		$( '.ecosv2-cta' ).prop( 'disabled', ! ok );
		paint_mode( ok, named );
	}

	function paint_preview( t, label, named ) {
		$f( 'ecosv2_preview_label' ).text( label );
		var kind_note = ( 'combo' === t || 'swatch' === t ) ? ' · ' + ( L.modifier || 'Modifier' ) : '';
		$f( 'ecosv2_preview_meta' ).text( ( t === 'basic-combo' || t === 'combo' ) ? ( L.dropdown || 'Dropdown' ) + kind_note : ( t === 'basic-swatch' || t === 'swatch' ) ? ( L.swatches || 'Swatches' ) + kind_note : '' );
		var $b = $f( 'ecosv2_preview_body' ).empty();
		var price = function( r ) { return parseFloat( r.price ) ? ' +' + fmt( r.price ) : ''; };
		/* 6.0.7: the inputs a typed modifier shows ( the old panel had no preview for them ). */
		if ( 'text' === t || 'number' === t || 'date' === t || 'textarea' === t ) {
			$b.append( $( '<div class="ecosv2-preview-input">' ).toggleClass( 'is-area', 'textarea' === t ).text( { text: T( 'pv_text', 'Type here…' ), number: '1', date: T( 'pv_date', 'Pick a date' ), textarea: T( 'pv_textarea', 'Write a note…' ) }[ t ] ) );
			return;
		}
		if ( 'file' === t ) {
			$b.append( $( '<div class="ecosv2-preview-input">' ).text( T( 'pv_file', 'Choose a file' ) ) );
			return;
		}
		if ( SIZE[ t ] ) {
			$b.append( $( '<div class="ecosv2-preview-input">' ).text( T( 'pv_size', 'Width × Height' ) ) );
			return;
		}
		if ( ! named.length ) {
			$b.append( $( '<span class="ecosv2-preview-empty">' ).text( L.preview_empty || 'Add a choice to see it here.' ) );
		} else if ( 'radio' === t || 'checkbox' === t ) {
			var $list = $( '<div class="ecosv2-preview-check">' ).toggleClass( 'is-radio', 'radio' === t );
			$.each( named, function( i, r ) { $list.append( $( '<span>' ).text( r.name + price( r ) ) ); } );
			$b.append( $list );
		} else if ( t === 'basic-combo' || t === 'combo' || t === 'grid' ) {
			var first = named[ 0 ];
			$b.append( $( '<div class="ecosv2-preview-dd">' ).append( $( '<span>' ).text( first.name + ( parseFloat( first.price ) ? ' (+' + fmt( first.price ) + ')' : '' ) ) ).append( '<span>▾</span>' ) );
			$b.append( $( '<div class="ecosv2-hint ecosv2-preview-list">' ).text( $.map( named, function( r ) { return r.name + price( r ); } ).join( ' · ' ) ) );
		} else {
			var $chips = $( '<div class="ecosv2-preview-chips">' );
			$.each( named, function( i, r ) {
				var $c = $( '<span class="ecosv2-preview-chip">' ).toggleClass( 'is-sel', i === 0 );
				if ( r.icon ) { $c.append( $( '<span class="ecosv2-preview-sw">' ).css( swatch_css( r.icon ) ) ); }
				$c.append( document.createTextNode( r.name + price( r ) ) );
				$chips.append( $c );
			} );
			$b.append( $chips );
		}
	}

	/* ------------------------------------------------------------------ */
	/* 6.0.7: modes, the product, what Add or Save does                     */
	/* ------------------------------------------------------------------ */

	function host() {
		var h = window.ecosv2_host;
		return ( state.product_id && h && 'function' === typeof h.attach ) ? h : null;
	}
	/* Who the set is for can be asked: a page that adds it to the product at once ( a page that adds it on its own Save makes it for
	   every product, as before ). */
	function asks_scope() {
		var h = host();
		return !! h && false !== h.attach_now;
	}
	/* A change for this product only makes its copy at once, so only a page that adds at once offers it ( the Free plan's card saves
	   its slots on its own Save, which would put the shared set back ). */
	function shared_edit() {
		var d = state.edit;
		return !! ( d && state.product_id && asks_scope() && ! d.own && d.used_by > 1 );
	}
	function product_name() {
		return ( state.product && state.product.name ) ? state.product.name : T( 'this_product', 'this product' );
	}
	function used_text( n ) {
		return n > 1 ? F( T( 'used_by_n', 'Used by %d products' ), n ) : ( 1 === n ? T( 'used_by_one', 'Used by 1 product' ) : T( 'not_used', 'Not used yet' ) );
	}
	function kind_text( kind, type_label ) {
		return F( 'variation' === kind ? T( 'kind_variation', 'Variation set · %s' ) : T( 'kind_modifier', 'Modifier · %s' ), type_label );
	}
	function tag( text, cls ) {
		return $( '<span class="ecosv2-tag">' ).addClass( cls || '' ).text( text );
	}

	window.ecosv2_set_mode = function( mode ) {
		if ( 'pick' === mode && ! state.product_id ) {
			mode = 'new';
		}
		state.mode = mode;
		$box().attr( 'data-mode', mode );
		$( '#ecosv2_paths .ecosv2-path' ).each( function() {
			var on = $( this ).attr( 'data-mode' ) === mode;
			$( this ).attr( 'aria-checked', on ? 'true' : 'false' ).attr( 'tabindex', on ? '0' : '-1' );
		} );
		if ( 'pick' === mode && ! state.pick.loaded ) {
			fetch_sets( true );
		}
		if ( 'new' === mode && ! $( '#ecosv2_rows .ecosv2-irow' ).length && takes_list( state.type ) ) {
			ecosv2_add_row( '', '', false );
			ecosv2_add_row( '', '', false );
		}
		render();
	};

	function paint_mode( ok, named ) {
		var mode = state.mode, product = !! state.product_id, d = state.edit, sel = state.pick.sel;
		$f( 'ecosv2_paths' ).prop( 'hidden', ! product || 'edit' === mode );
		$f( 'ecosv2_back' ).prop( 'hidden', ! product || 'new' !== mode );
		$f( 'ecosv2_back_product' ).prop( 'hidden', ! state.ctx );
		$f( 'ecosv2_another' ).prop( 'hidden', 'new' !== mode || 'standalone' !== state.origin );
		$f( 'ecosv2_scope' ).prop( 'hidden', 'new' !== mode || ! asks_scope() );
		$f( 'ecosv2_for' ).prop( 'hidden', 'edit' !== mode || ! shared_edit() );
		$( '#ecosv2_scope .ecosv2-path' ).each( function() {
			var on = $( this ).attr( 'data-scope' ) === state.scope;
			$( this ).attr( 'aria-checked', on ? 'true' : 'false' ).attr( 'tabindex', on ? '0' : '-1' );
		} );
		$( '#ecosv2_for .ecosv2-path' ).each( function() {
			var on = ( 'all' === $( this ).attr( 'data-for' ) ) === state.for_all;
			$( this ).attr( 'aria-checked', on ? 'true' : 'false' ).attr( 'tabindex', on ? '0' : '-1' );
		} );
		if ( product ) {
			$f( 'ecosv2_eyebrow' ).text( product_name() );
			$f( 'ecosv2_scope_own_t' ).text( F( T( 'only_named', 'Only %s' ), product_name() ) );
		}
		var $tags = $f( 'ecosv2_tags' ).empty();
		if ( 'edit' === mode && d ) {
			$f( 'ecosv2_title' ).text( F( T( 'title_edit', 'Edit %s' ), val( 'ecosv2_name' ) || d.set.name ) );
			$tags.append( tag( kind_text( d.kind, d.type_label ), 'variation' === d.kind ? 'is-var' : 'is-mod' ) );
			$tags.append( d.own ? tag( T( 'only_this', 'Only this product' ), 'is-own' ) : tag( d.used_by > 1 ? F( T( 'shared_n', 'Shared · %d products' ), d.used_by ) : used_text( d.used_by ), 'is-shared' ) );
		} else if ( product ) {
			$f( 'ecosv2_title' ).text( T( 'title_add', 'Add an option' ) );
		}
		if ( product && ! state.ctx ) {
			$f( 'ecosv2_sub_product' ).text( 'pick' === mode ? T( 'sub_pick', 'Pick one of your option sets or modifiers; it is added as it is.' ) : ( 'edit' === mode ? '' : T( 'sub_new', 'Make an option for this product.' ) ) );
		}

		var $cta = $f( 'ecosv2_cta' );
		if ( 'pick' === mode ) {
			$cta.text( sel ? F( T( 'add_named', 'Add %s' ), sel.name ) : T( 'add_pick', 'Pick one to add' ) ).prop( 'disabled', ! sel || state.saving );
		} else if ( 'edit' === mode ) {
			$cta.text( shared_edit() ? ( state.for_all ? F( T( 'save_all', 'Save for all %d products' ), d.used_by ) : F( T( 'save_one', 'Save for %s only' ), product_name() ) ) : T( 'save', 'Save changes' ) ).prop( 'disabled', ! ok || ! d || d.locked );
		} else if ( product && host() ) {
			$cta.text( F( T( 'add_to', 'Add to %s' ), product_name() ) );
		} else if ( 'product' === state.origin ) {
			$cta.text( T( 'create_add', 'Create & add to product' ) );
		} else if ( addto_on() && addto_ids().length ) {
			$cta.text( 1 === addto_ids().length ? T( 'create_add_one', 'Create and add to 1 product' ) : F( T( 'create_add_n', 'Create and add to %d products' ), addto_ids().length ) );
		} else {
			$cta.text( T( 'create', 'Create option set' ) );
		}
		paint_impact( named );
		$f( 'ecosv2_addto' ).prop( 'hidden', ! addto_on() );
		addto_impact( named );
	}

	/* What Add or Save does to the product ( D1: the window says it before the merchant commits ). */
	function paint_impact( named ) {
		var $box_i = $f( 'ecosv2_impact' ), $list = $f( 'ecosv2_impact_list' ).empty(), $share = $f( 'ecosv2_share_note' ).prop( 'hidden', true ).empty();
		var p = state.product, lines = [];
		var li = function( html, warn ) { lines.push( $( '<li>' ).toggleClass( 'is-warn', !! warn ).html( html ) ); };
		var b = function( s ) { return '<b>' + esc( s ) + '</b>'; };
		if ( ! state.product_id || ( 'edit' !== state.mode && ! p ) ) {
			$box_i.prop( 'hidden', true );
			return;
		}
		$f( 'ecosv2_impact_t' ).text( 'edit' === state.mode ? T( 'imp_title_save', 'What happens when you save' ) : F( T( 'imp_title', 'What this does to %s' ), product_name() ) );

		if ( 'edit' === state.mode ) {
			impact_edit( li, b );
		} else {
			var sel = state.pick.sel, is_var, count, name, prices = [], input_price = 0;
			if ( 'pick' === state.mode ) {
				if ( ! sel ) { $box_i.prop( 'hidden', true ); return; }
				is_var = 'variation' === sel.kind; count = sel.choice_count; name = sel.name;
				prices = $.map( sel.choices, function( c ) { return { name: c.name, price: c.price }; } );
			} else {
				is_var = !! VARIATION[ etype() ]; count = named.length; name = val( 'ecosv2_name' ) || T( 'this_option', 'this option' );
				prices = $.map( named, function( r ) { return { name: r.name, price: parseFloat( r.price ) || 0 }; } );
				input_price = parseFloat( val( 'ecosv2_input_price' ) ) || 0;
			}
			var top = null;
			$.each( prices, function( i, c ) { if ( Number( c.price ) > 0 && ( ! top || Number( c.price ) > Number( top.price ) ) ) { top = c; } } );
			if ( is_var ) {
				if ( p.sets.length >= p.limit ) {
					li( F( T( 'imp_full', '%1$s already has %2$d variation sets, the most it can have. Add a modifier instead.' ), esc( p.name ), p.limit ), true );
				} else if ( count ) {
					var now = p.variations, after = ( now || 1 ) * count;
					var parts = $.map( p.sets, function( s ) { return esc( s.name ) + ' ' + s.count; } ).concat( [ esc( name ) + ' ' + count ] ).join( ' × ' );
					li( now ? F( T( 'imp_var_count', '%1$s become %2$s ( %3$s ).' ), b( F( T( 'imp_variations', 'Variations: %d' ), now ) ), b( String( after ) ), parts ) : F( T( 'imp_var_first', '%1$s, one for each %2$s.' ), b( F( T( 'imp_n_variations', '%d variations' ), after ) ), esc( name ) ) );
					li( F( 'variant' === p.stock ? T( 'imp_var_new_stock', 'The %d new variations start on, with no stock: set their SKUs, prices and stock in Variations.' ) : T( 'imp_var_new', 'The %d new variations start on, at the product’s price: set their SKUs and prices in Variations.' ), after - now ) );
					if ( top ) {
						li( F( T( 'imp_var_price', '%1$s adds %2$s, so a variation with it sells for %3$s.' ), esc( top.name ), fmt( top.price ), fmt( Number( p.price ) + Number( top.price ) ) ) );
					}
					li( F( T( 'imp_var_limit', '%1$s will have %2$d of %3$d variation sets.' ), esc( p.name ), p.sets.length + 1, p.limit ) );
				} else {
					li( T( 'imp_var_none', 'Add its choices to see how many variations the product will have.' ) );
				}
			} else {
				li( p.variations ? F( T( 'imp_mod_stay', '%s. A modifier never changes stock.' ), b( F( T( 'imp_mod_stay_n', 'Variations stay %d' ), p.variations ) ) ) : T( 'imp_mod_none', 'A modifier never changes stock or variations.' ) );
				if ( top ) {
					li( F( T( 'imp_mod_price', '%1$s adds %2$s to the price.' ), esc( top.name ), fmt( top.price ) ) );
				} else if ( input_price > 0 ) {
					li( F( T( 'imp_mod_input', 'It adds %s to the price when answered.' ), fmt( input_price ) ) );
				}
				li( T( 'imp_mod_rules', 'Rules can show it only for some choices, such as when Size is Large.' ) );
			}
			var note = '';
			if ( 'pick' === state.mode ) {
				note = sel.own ? F( T( 'share_pick_own', 'It belongs to %s only.' ), esc( p.name ) ) : ( sel.used_by ? F( T( 'share_pick', 'Shared with %1$d products. Changing it later asks whether the change is for all of them or only %2$s.' ), sel.used_by, esc( p.name ) ) : T( 'share_pick_none', 'One of your option sets, not on any product yet.' ) );
			} else if ( asks_scope() ) {
				note = 'own' === state.scope ? F( T( 'share_own', '%s alone uses it. You can let other products use it later.' ), b( p.name ) ) : T( 'share_shared', 'Saved to your option sets as well, ready for other products. Once more than one uses it, a change asks whether it is for all of them or only one.' );
			}
			if ( note ) {
				$share.html( note ).prop( 'hidden', false );
			}
		}
		$list.append( lines );
		$box_i.prop( 'hidden', ! lines.length );
	}

	function impact_edit( li, b ) {
		var d = state.edit;
		if ( ! d ) { return; }
		if ( d.locked ) {
			li( esc( T( 'locked', 'Changing modifiers needs Pro.' ) ), true );
			return;
		}
		var added = [], removed = [], rows_here = 0, rows_all = 0, products_all = 0, is_var = 'variation' === d.kind, one = shared_edit() && ! state.for_all;
		$( '#ecosv2_rows .ecosv2-irow' ).each( function() {
			var $r = $( this ), m = $r.data( 'model' ), n = $.trim( $r.find( '.ecosv2-nm' ).val() );
			if ( $r.hasClass( 'is-removed' ) && m ) {
				removed.push( m.name );
				rows_here += m.rows || 0; rows_all += m.rows_all || 0; products_all = Math.max( products_all, m.products_all || 0 );
			} else if ( ! m && '' !== n ) {
				added.push( n );
			}
		} );
		var names = function( l ) { return $.map( l, function( x ) { return esc( x ); } ).join( ', ' ); };
		var others = Math.max( 0, d.used_by - 1 );
		if ( one ) {
			li( 1 === others ? F( T( 'imp_edit_copy_one', '%1$s gets its own copy of %2$s with these changes. The other product keeps it as it is.' ), b( product_name() ), esc( d.set.name ) ) : F( T( 'imp_edit_copy', '%1$s gets its own copy of %2$s with these changes. The other %3$d products keep it as it is.' ), b( product_name() ), esc( d.set.name ), others ) );
		}
		if ( added.length ) {
			if ( is_var ) {
				li( one || d.used_by <= 1 ? F( T( 'imp_edit_add_one', '%1$s: new variations are added to %2$s. They start on, with no stock.' ), b( names( added ) ), esc( product_name() ) ) : F( T( 'imp_edit_add_all', '%1$s is added on %2$d products: each gets new variations. They start on, with no stock.' ), b( names( added ) ), d.used_by ) );
			} else {
				li( F( T( 'imp_edit_add_mod', '%s becomes a new choice.' ), b( names( added ) ) ) );
			}
		}
		if ( removed.length ) {
			if ( is_var ) {
				li( one || d.used_by <= 1 ? F( T( 'imp_edit_rm_one', '%1$s is removed from %2$s: its %3$d variations go, with their SKUs and stock.' ), b( names( removed ) ), esc( product_name() ), rows_here ) : F( T( 'imp_edit_rm_all', '%1$s is removed from %2$d products: %3$d variations go, with their SKUs and stock. Past orders keep the name.' ), b( names( removed ) ), Math.max( products_all, d.used_by ), rows_all ), true );
			} else {
				li( F( T( 'imp_edit_rm_mod', '%s is removed as a choice. Past orders keep the name.' ), b( names( removed ) ) ), true );
			}
		}
		if ( ! one && d.used_by > 1 ) {
			li( F( T( 'imp_edit_everywhere', 'Names, prices and the label change on all %d products.' ), d.used_by ) );
		}
		if ( ! is_var && ! added.length && ! removed.length ) {
			li( T( 'imp_mod_none', 'A modifier never changes stock or variations.' ) );
		}
	}

	function load_product() {
		var id = state.product_id;
		post( 'ecv2_option_builder_product', { product_id: id } ).done( function( r ) {
			if ( id !== state.product_id || ! r || ! r.success ) { return; }
			state.product = r.data;
			if ( 'pick' === state.mode ) { paint_pick(); }
			render();
		} );
	}

	/* ------------------------------------------------------------------ */
	/* 6.0.7: use one you already have                                      */
	/* ------------------------------------------------------------------ */

	function fetch_sets( fresh ) {
		var p = state.pick, seq = ++p.seq;
		if ( fresh ) { p.offset = 0; }
		$f( 'ecosv2_pick_list' ).attr( 'aria-busy', 'true' );
		post( 'ecv2_option_builder_sets', { q: p.q, kind: p.kind, product_id: state.product_id, offset: p.offset } ).done( function( r ) {
			if ( seq !== p.seq ) { return; }
			$f( 'ecosv2_pick_list' ).removeAttr( 'aria-busy' );
			if ( ! r || ! r.success ) { toast( ( r && r.data && r.data.message ) || L.error || 'An error occurred. Please try again.', 'error' ); return; }
			p.loaded = true;
			p.counts = r.data.counts || {};
			p.more = !! r.data.more;
			p.items = fresh ? r.data.items : p.items.concat( r.data.items );
			if ( p.sel && ! $.grep( p.items, function( it ) { return it.id === p.sel.id; } ).length ) { p.sel = null; }
			if ( ! p.sel && p.want ) {
				p.sel = $.grep( p.items, function( it ) { return it.id === p.want; } )[ 0 ] || null;
				p.want = 0;
			}
			paint_pick();
			render();
		} ).fail( function() {
			$f( 'ecosv2_pick_list' ).removeAttr( 'aria-busy' );
			toast( L.network || 'Network error. Please check your connection and try again.', 'error' );
		} );
	}

	/* Why a set cannot be added here ( '' when it can ). 6.0.8 ( PRO #301 ): a modifier already on the product can be added again
	   ( a second copy, as before 6.0 ); a variation set only once. */
	function pick_block( it ) {
		var p = state.product;
		if ( it.on_product && 'variation' === it.kind ) { return T( 'on_product', 'On this product' ); }
		if ( it.locked ) { return T( 'needs_pro', 'Needs Pro' ); }
		if ( 'variation' === it.kind && p && p.sets.length >= p.limit ) { return T( 'sets_full', 'Variation sets full' ); }
		return '';
	}

	function paint_pick() {
		var p = state.pick, prod = state.product;
		$( '#ecosv2_pick_kinds button' ).each( function() {
			var k = $( this ).attr( 'data-kind' );
			$( this ).attr( 'aria-pressed', k === p.kind ? 'true' : 'false' ).find( 'span' ).text( null == p.counts[ k ] ? '' : p.counts[ k ] );
		} );
		$f( 'ecosv2_pick_hint' ).text( prod ? F( T( 'pick_hint', 'Used most first. %1$s has %2$d of %3$d variation sets and %4$d variations.' ), prod.name, prod.sets.length, prod.limit, prod.variations ) : '' );
		var $list = $f( 'ecosv2_pick_list' ).empty();
		if ( p.loaded && ! p.items.length ) {
			$list.append( $( '<div class="ecosv2-empty">' ).append( document.createTextNode( p.q ? T( 'pick_none_q', 'Nothing matches. ' ) : T( 'pick_none', 'No option sets yet. ' ) ) ).append( $( '<button type="button" class="ecosv2-link" data-go="new">' ).text( T( 'make_new', 'Make a new one' ) ) ) );
		}
		$.each( p.items, function( i, it ) {
			var block = pick_block( it ), again = ! block && !! it.on_product, on = !! ( p.sel && p.sel.id === it.id );
			var $b = $( '<button type="button" class="ecosv2-set">' ).attr( { 'data-id': it.id, 'aria-pressed': on ? 'true' : 'false' } ).prop( 'disabled', !! block && ! it.locked );
			var $top = $( '<span class="ecosv2-set-top">' ).append( $( '<b>' ).text( it.name ) ).append( tag( kind_text( it.kind, it.type_label ), 'variation' === it.kind ? 'is-var' : 'is-mod' ) );
			$top.append( block ? tag( block, 'is-on' ) : ( again ? tag( T( 'on_product_again', 'On this product, add it again' ), 'is-on' ) : ( it.own ? tag( T( 'only_this', 'Only this product' ), 'is-own' ) : tag( used_text( it.used_by ), 'is-shared' ) ) ) );
			var $chips = $( '<span class="ecosv2-chips">' );
			$.each( it.choices, function( j, c ) {
				var $c = $( '<span class="ecosv2-chip">' );
				if ( c.icon ) { $c.append( $( '<i aria-hidden="true">' ).css( swatch_css( c.icon ) ) ); }
				$c.append( document.createTextNode( c.name ) );
				if ( Number( c.price ) ) { $c.append( ' ' ).append( $( '<em>' ).text( ( c.price > 0 ? '+' : '' ) + fmt( c.price ) ) ); }
				$chips.append( $c );
			} );
			if ( it.choice_count > it.choices.length ) {
				$chips.append( $( '<span class="ecosv2-chip">' ).text( F( T( 'n_more', '+%d more' ), it.choice_count - it.choices.length ) ) );
			}
			$list.append( $b.append( $top ).append( $chips ) );
		} );
		$f( 'ecosv2_pick_more' ).prop( 'hidden', ! p.more );
	}

	function add_picked() {
		var s = state.pick.sel;
		if ( ! s ) { return; }
		attach( { option_id: s.id, option_name: s.name, option_type: s.type, item_count: s.choice_count, owner: s.own ? state.product_id : 0, picked: true }, false );
	}

	/* The host page adds the set to the product ( with its own question when variations change ); without one, ecosv2:created. */
	function attach( r, made_here ) {
		var h = host();
		if ( ! h ) {
			$( document ).trigger( 'ecosv2:created', [ r ] );
			toast( F( T( 'added', '%s added.' ), r.option_name ) );
			ecosv2_close();
			return;
		}
		state.saving = true; loader( true );
		var settle = function() { state.saving = false; loader( false ); render(); };
		h.attach( r, {
			message: F( T( 'added', '%s added.' ), r.option_name ),
			done: function() { settle(); ecosv2_close(); },
			cancel: function() { settle(); if ( made_here ) { discard( r ); } },
			fail: function( msg ) { settle(); if ( msg ) { toast( msg, 'error' ); } if ( made_here ) { discard( r ); } }
		} );
	}

	/* A set made here for the product whose adding was cancelled. */
	function discard( r ) {
		if ( r && r.owner ) {
			post( 'ecv2_option_builder_discard', { product_id: state.product_id, option_id: r.option_id } );
		}
	}

	/* ------------------------------------------------------------------ */
	/* 6.0.7: a set the store has by this name, before a copy is made       */
	/* ------------------------------------------------------------------ */

	function check_name() {
		var name = $.trim( ( $f( 'ecosv2_name' ).val() || '' ).split( ':' )[ 0 ] ), seq = ++state.match_seq;
		clearTimeout( state.match_timer );
		if ( 'new' !== state.mode || name.length < 2 || ! B.nonce ) {
			state.match = null; $f( 'ecosv2_match' ).prop( 'hidden', true );
			return;
		}
		state.match_timer = setTimeout( function() {
			post( 'ecv2_option_builder_sets', { exact: name, product_id: state.product_id, kind: 'all' } ).done( function( r ) {
				if ( seq !== state.match_seq || ! r || ! r.success ) { return; }
				var m = $.grep( r.data.items || [], function( it ) { return ! it.locked; } )[ 0 ] || null;
				state.match = m;
				if ( ! m ) { $f( 'ecosv2_match' ).prop( 'hidden', true ); return; }
				$f( 'ecosv2_match_text' ).html( F( T( 'match', 'You already have %1$s ( %2$s, %3$s ). Use it, so a change to it reaches every product.' ), '<b>' + esc( m.name ) + '</b>', esc( kind_text( m.kind, m.type_label ) ), esc( used_text( m.used_by ).toLowerCase() ) ) );
				var on_twice = !! ( state.product_id && m.on_product && 'variation' === m.kind ); /* 6.0.8: a modifier can be added again */
				$f( 'ecosv2_match_use' ).text( state.product_id ? ( on_twice ? T( 'match_on', 'It’s on this product' ) : ( m.on_product ? F( T( 'match_again', 'Add %s again' ), m.name ) : F( T( 'match_use', 'Use %s' ), m.name ) ) ) : F( T( 'match_open', 'Open %s' ), m.name ) ).prop( 'disabled', on_twice );
				$f( 'ecosv2_match' ).prop( 'hidden', false );
			} );
		}, 350 );
	}

	function use_match() {
		var m = state.match;
		if ( ! m ) { return; }
		if ( ! state.product_id ) {
			if ( m.edit_url ) { window.location.href = m.edit_url; }
			return;
		}
		state.pick.q = m.name; state.pick.kind = 'all'; state.pick.want = m.id; state.pick.sel = null;
		$f( 'ecosv2_pick_q' ).val( m.name );
		ecosv2_set_mode( 'pick' );
		fetch_sets( true );
	}

	/* ------------------------------------------------------------------ */
	/* 6.0.7: Edit                                                          */
	/* ------------------------------------------------------------------ */

	function open_edit( option_id ) {
		loader( true );
		post( 'ecv2_option_builder_load', { option_id: option_id, product_id: state.product_id } ).done( function( r ) {
			loader( false );
			if ( ! r || ! r.success ) { toast( ( r && r.data && r.data.message ) || L.error || 'An error occurred. Please try again.', 'error' ); ecosv2_close(); return; }
			var d = state.edit = r.data, s = d.set, meta = s.meta || {};
			var mod = AS_MODIFIER_OF[ s.type ];
			state.type = mod || s.type;
			state.kind = mod ? 'modifier' : ( VARIATION[ s.type ] ? 'variation' : 'modifier' );
			$( '.ecosv2-tile' ).removeClass( 'is-on' ).filter( '[data-type="' + state.type + '"]' ).addClass( 'is-on' );
			paint_type();
			state.label_touched = true;
			$f( 'ecosv2_name' ).val( s.name );
			$f( 'ecosv2_label' ).val( $( '<div>' ).html( s.label ).text() );
			$f( 'ecosv2_cart_label' ).val( s.cart_label );
			$f( 'ecosv2_required' ).prop( 'checked', !! s.required );
			$f( 'ecosv2_error_text' ).val( $( '<div>' ).html( s.error_text ).text() );
			$.each( [ 'min', 'max', 'step', 'min_length', 'max_length' ], function( i, k ) { $f( 'ecosv2_meta_' + k ).val( null == meta[ k ] ? '' : meta[ k ] ); } );
			$f( 'ecosv2_rows' ).empty();
			if ( takes_list( state.type ) ) {
				$.each( d.choices, function( i, m ) { ecosv2_add_row( m.name, m.price, false, m ); } );
				$f( 'ecosv2_preselect' ).prop( 'checked', !! ( d.choices[ 0 ] && d.choices[ 0 ].initially_selected ) );
			} else if ( d.choices[ 0 ] ) {
				$f( 'ecosv2_input_price' ).val( Number( d.choices[ 0 ].price ) ? d.choices[ 0 ].price : '' );
			}
			state.preselect_was = $f( 'ecosv2_preselect' ).is( ':checked' );
			$f( 'ecosv2_for_count' ).text( used_text( d.used_by ) );
			$f( 'ecosv2_for_all_t' ).text( F( T( 'for_all', 'All %d products' ), d.used_by ) );
			$f( 'ecosv2_for_one_t' ).text( F( T( 'only_named', 'Only %s' ), product_name() ) );
			$f( 'ecosv2_for_one_d' ).text( 2 === d.used_by ? F( T( 'for_one_d_one', '%s gets its own copy with these changes. The other product keeps it as it is.' ), product_name() ) : F( T( 'for_one_d', '%1$s gets its own copy with these changes. The other %2$d keep it as it is.' ), product_name(), Math.max( 0, d.used_by - 1 ) ) );
			$f( 'ecosv2_for_list_t' ).text( F( T( 'for_list', 'The %d products using it' ), d.used_by ) );
			var $names = $f( 'ecosv2_for_names' ).empty();
			$.each( d.products, function( i, n ) { $names.append( tag( n ) ); } );
			if ( d.used_by > d.products.length ) { $names.append( tag( F( T( 'and_more', 'and %d more' ), d.used_by - d.products.length ) ) ); }
			$( '#ecosv2_build' ).find( 'input, textarea, button' ).prop( 'disabled', !! d.locked );
			render();
			setTimeout( function() { $f( 'ecosv2_name' ).trigger( 'focus' ); }, 60 );
		} ).fail( function() {
			loader( false );
			toast( L.network || 'Network error. Please check your connection and try again.', 'error' );
		} );
	}

	function save_edit() {
		var d = state.edit;
		if ( ! d || d.locked ) { return; }
		var name = val( 'ecosv2_name' );
		if ( '' === name ) { mark( 'ecosv2_name', 'ecosv2_name_err', true ); return; }
		var t = etype(), list = takes_list( state.type ), swatch = is_swatch_type( t ), choices = [];
		var meta = $.extend( {}, d.set.meta || {}, { min: val( 'ecosv2_meta_min' ), max: val( 'ecosv2_meta_max' ), step: val( 'ecosv2_meta_step' ), min_length: val( 'ecosv2_meta_min_length' ), max_length: val( 'ecosv2_meta_max_length' ) } );
		var set = $.extend( {}, d.set, { type: t, name: name, label: val( 'ecosv2_label' ) || name, cart_label: val( 'ecosv2_cart_label' ), required: $f( 'ecosv2_required' ).is( ':checked' ), error_text: val( 'ecosv2_error_text' ), meta: meta } );
		var preselect = $f( 'ecosv2_preselect' ).is( ':checked' ), touched_preselect = preselect !== state.preselect_was;
		if ( list ) {
			$( '#ecosv2_rows .ecosv2-irow' ).not( '.is-removed' ).each( function() {
				var $r = $( this ), n = $.trim( $r.find( '.ecosv2-nm' ).val() );
				if ( '' === n ) { return; }
				var m = $.extend( { price_type: 'add', weight_type: 'add', allow_download: true }, $r.data( 'model' ) || {} );
				m.name = n;
				m.sku = $.trim( $r.find( '.ecosv2-sku' ).val() );
				if ( 'add' === m.price_type ) { m.price = $.trim( $r.find( '.ecosv2-pr' ).val() ) || 0; }
				if ( 'add' === m.weight_type ) { m.weight = $.trim( $r.find( '.ecosv2-wt' ).val() ) || 0; }
				if ( swatch ) { m.icon = $r.find( '.ecosv2-swatch' ).attr( 'data-icon' ) || ''; }
				delete m.rows; delete m.rows_all; delete m.products_all;
				choices.push( m );
			} );
			if ( touched_preselect ) {
				$.each( choices, function( i, m ) { m.initially_selected = preselect && 0 === i; } );
			}
		} else {
			var single = $.extend( {}, d.choices[ 0 ] || {} );
			single.price = val( 'ecosv2_input_price' ) || 0;
			delete single.rows; delete single.rows_all; delete single.products_all;
			choices.push( single );
		}
		var one = shared_edit() && ! state.for_all;
		state.saving = true; loader( true );
		var req = one
			? post( 'ecv2_option_builder_save_product', { product_id: state.product_id, option_id: d.option_id, set: JSON.stringify( set ), choices: JSON.stringify( choices ) } )
			: post( 'ecv2_option_save', { option_id: d.option_id, set: JSON.stringify( set ), choices: JSON.stringify( choices ), removed: '[]' }, B.editor_nonce );
		req.done( function( r ) {
			state.saving = false; loader( false );
			if ( ! r || ! r.success ) { toast( ( r && r.data && r.data.message ) || L.error || 'An error occurred. Please try again.', 'error' ); render(); return; }
			toast( one ? F( T( 'saved_one', '%1$s has its own %2$s now.' ), product_name(), name ) : T( 'saved', 'Saved.' ) );
			if ( r.data && r.data.rebuild_left ) { toast( F( T( 'rebuild_left', '%d more products get their new variations when each is next opened or saved.' ), r.data.rebuild_left ), 'info' ); }
			$( document ).trigger( 'ecosv2:saved', [ { option_id: one ? r.data.option_id : d.option_id, from_option_id: d.option_id, product_id: state.product_id, for_product: one } ] );
			var h = host();
			if ( h && 'function' === typeof h.refresh ) { h.refresh(); }
			ecosv2_close();
		} ).fail( function() {
			state.saving = false; loader( false ); render();
			toast( L.network || 'Network error. Please check your connection and try again.', 'error' );
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Open / close                                                        */
	/* ------------------------------------------------------------------ */

	function reset() {
		state.label_touched = false;
		state.kind = 'variation';
		$f( 'ecosv2_name' ).val( '' ); $f( 'ecosv2_label' ).val( '' );
		$f( 'ecosv2_rows' ).empty();
		$f( 'ecosv2_pastebox' ).val( '' ); $f( 'ecosv2_paste' ).prop( 'hidden', true );
		$( '#ecosv2_input_price, #ecosv2_meta_min, #ecosv2_meta_max, #ecosv2_meta_step, #ecosv2_meta_min_length, #ecosv2_meta_max_length, #ecosv2_error_text' ).val( '' );
		$( '#ecosv2_required, #ecosv2_preselect' ).prop( 'checked', false );
		$( '.ecosv2-err' ).prop( 'hidden', true ); $( '.is-invalid' ).removeClass( 'is-invalid' );
		/* 6.0.7 */
		$f( 'ecosv2_cart_label' ).val( '' );
		$f( 'ecosv2_pick_q' ).val( '' );
		$f( 'ecosv2_match' ).prop( 'hidden', true );
		$( '#ecosv2_build' ).find( 'input, textarea, button' ).prop( 'disabled', false );
		$f( 'ecosv2_title' ).text( L.title || 'Create an option set' );
		$f( 'ecosv2_eyebrow' ).text( T( 'eyebrow_new', 'New option set' ) );
		$f( 'ecosv2_tags' ).empty();
		$f( 'ecosv2_sub_product' ).text( '' );
		state.edit = null; state.for_all = true; state.match = null; state.scope_set = false;
		state.pick = { kind: 'all', q: '', offset: 0, items: [], sel: null, more: false, counts: {}, seq: state.pick.seq + 1, loaded: false, want: 0 };
	}

	function product_context() {
		var $p = $( '#ecpsv2_box' );
		if ( ! $p.length || ! $p.is( ':visible' ) ) { return null; }
		return {
			title: $.trim( $( '#ecpsv2_title_input' ).val() ),
			slot:  $( '#ecpsv2_opt_list .ecpsv2-opt-row' ).length + 1
		};
	}

	window.ecosv2_open = function( opts ) {
		opts = opts || {};
		var ctx = product_context();
		state.origin = opts.origin || ( ctx ? 'product' : 'standalone' );
		/* After "Create": open the full editor on the Option Sets screens; elsewhere ( product editors ) just close. */
		state.after = opts.after || ( ( state.origin === 'standalone' && V.edit_after_create ) ? 'edit' : 'close' );
		$box().attr( 'data-origin', state.origin );
		/* 6.0.7: the product the window works on ( the product editor's; never Quick add's unsaved product ). */
		var hosted = window.ecosv2_host && 'function' === typeof window.ecosv2_host.product_id ? parseInt( window.ecosv2_host.product_id(), 10 ) : 0;
		/* 6.0.7: from the Option sets list, the products the new set goes on ( D9 ). */
		state.addto = { on: !! opts.products && 'standalone' === state.origin && ! ctx, chosen: {}, items: [], seq: state.addto.seq + 1, timer: 0 };
		$f( 'ecosv2_addto_q' ).val( '' );
		if ( state.addto.on ) { addto_find(); }
		state.product_id = ctx ? 0 : ( parseInt( opts.product_id, 10 ) || ( 'product' === state.origin ? hosted : 0 ) || 0 );
		state.product = null;

		reset();
		if ( opts.kind && ( 'variation' === opts.kind || 'modifier' === opts.kind ) ) {
			state.pick.kind = opts.kind;
		}
		// Default type: what the caller asked for, else Dropdown ( a modifier request on free falls back too ).
		var t = opts.type || 'basic-combo';
		/* 6.0.5: a modifier Dropdown / Swatches opens its tile with "Adds to the item" chosen. */
		if ( ( 'combo' === t || 'swatch' === t ) ) {
			state.kind = has_pro() ? 'modifier' : 'variation';
			t = ( 'combo' === t ) ? 'basic-combo' : 'basic-swatch';
		}
		var $tile = $( '.ecosv2-tile[data-type="' + t + '"]' ).not( '.is-locked' );
		if ( ! $tile.length ) { $tile = $( '.ecosv2-tile[data-type="basic-combo"]' ); }
		state.type = $tile.attr( 'data-type' );
		$( '.ecosv2-tile' ).removeClass( 'is-on' ); $tile.addClass( 'is-on' );
		state.ctx = ctx;
		paint_type();

		if ( ctx ) {
			$( '#ecpsv2_box' ).addClass( 'is-receded' );
		}
		default_scope();

		/* 6.0.7: from a product, pick, new or edit ( opts.mode; an option_id means edit ). */
		var mode = opts.mode || ( opts.option_id ? 'edit' : 'new' );
		if ( ! state.product_id && 'pick' === mode ) {
			mode = 'new';
		}
		state.mode = mode;
		$box().attr( 'data-mode', mode );
		// Two empty rows to start: the minimum a variation needs.
		if ( 'new' === mode && takes_list( state.type ) ) { ecosv2_add_row( '', '', false ); ecosv2_add_row( '', '', false ); }
		ecosv2_set_mode( mode );
		loader( false );

		var box = $box();
		box.appendTo( document.body ); /* always last in <body>, so it stacks above the product panel at the same z-index */
		box.stop( true, true ).css( 'display', 'flex' ).hide().fadeIn( 120 );
		$( 'body' ).addClass( 'ecosv2-open' );
		if ( state.product_id ) {
			load_product();
		}
		if ( 'edit' === mode ) {
			open_edit( parseInt( opts.option_id, 10 ) || 0 );
		} else {
			setTimeout( function() { $f( 'pick' === mode ? 'ecosv2_pick_q' : 'ecosv2_name' ).trigger( 'focus' ); }, 180 );
		}
		return false;
	};

	window.ecosv2_close = function() {
		close_swatch_popover();
		$box().stop( true, true ).fadeOut( 120 );
		$( 'body' ).removeClass( 'ecosv2-open' );
		$( '#ecpsv2_box' ).removeClass( 'is-receded' );
		return false;
	};

	/* ------------------------------------------------------------------ */
	/* Save                                                                */
	/* ------------------------------------------------------------------ */

	function mark( id, err_id, bad ) { $f( id ).toggleClass( 'is-invalid', bad ); if ( err_id ) { $f( err_id ).prop( 'hidden', ! bad ); } }

	window.ecosv2_save = function( next ) {
		if ( state.saving ) { return false; }
		/* 6.0.7: Add the one picked, or save an Edit. */
		if ( 'pick' === state.mode ) { add_picked(); return false; }
		if ( 'edit' === state.mode ) { save_edit(); return false; }
		split_name();
		var name = val( 'ecosv2_name' ), list = takes_list( state.type );
		var items = $.grep( rows(), function( r ) { return r.name !== ''; } );
		var ok = true;
		if ( name === '' ) { mark( 'ecosv2_name', 'ecosv2_name_err', true ); ok = false; } else { mark( 'ecosv2_name', 'ecosv2_name_err', false ); }
		if ( list && items.length < 2 ) { ok = false; $f( 'ecosv2_count' ).addClass( 'ecosv2-err' ); $( '#ecosv2_rows .ecosv2-nm' ).filter( function() { return $.trim( this.value ) === ''; } ).first().trigger( 'focus' ); }
		if ( ! ok ) { return false; }

		state.saving = true; loader( true );
		var payload = {
			action:            'ec_admin_ajax_ecv2_save_option_set',
			wp_easycart_nonce: val( 'wp_easycart_optionset_quick_edit_nonce' ),
			option_type:       etype(),
			option_name:       name,
			option_label:      val( 'ecosv2_label' ) || $f( 'ecosv2_label' ).attr( 'placeholder' ),
			items:             JSON.stringify( list ? items : [] ),
			preselect_first:   $f( 'ecosv2_preselect' ).is( ':checked' ) ? 1 : 0,
			input_price:       val( 'ecosv2_input_price' ),
			option_required:   $f( 'ecosv2_required' ).is( ':checked' ) ? 1 : 0,
			option_error_text: val( 'ecosv2_error_text' ),
			meta_min:          val( 'ecosv2_meta_min' ),
			meta_max:          val( 'ecosv2_meta_max' ),
			meta_step:         val( 'ecosv2_meta_step' ),
			meta_min_length:   val( 'ecosv2_meta_min_length' ),
			meta_max_length:   val( 'ecosv2_meta_max_length' ),
			cart_label:        val( 'ecosv2_cart_label' )
		};
		/* 6.0.7: made from a product, for that product only or for the store ( D2 ). */
		var hosted = host();
		if ( hosted && asks_scope() ) {
			payload.product_id = state.product_id;
			payload.scope      = state.scope;
		}
		$.post( AJAX, payload, function( data ) {
			var r; try { r = JSON.parse( data ); } catch ( e ) { r = null; }
			state.saving = false; loader( false );
			if ( ! r || ! r.option_id ) { toast( ( r && r.error ) ? r.error : ( L.error || 'An error occurred. Please try again.' ), 'error' ); return; }
			if ( hosted ) {
				/* The page adds it ( asking first when variations change ); a set made for the product alone is removed if that is cancelled. */
				$( document ).trigger( 'ecosv2:created', [ r ] );
				attach( r, !! r.owner );
				return;
			}
			announce( r );
			toast( ( L.created || '“%s” created.' ).replace( '%s', r.option_name ) );
			/* 6.0.7: "Add it to products now" ( D9 ): the list's Add to products does it, then the window goes on as below. */
			var chosen = addto_on() ? addto_ids() : [];
			if ( chosen.length && B.editor_nonce ) {
				state.saving = true; loader( true );
				$.post( AJAX, { action: 'ecv2_option_assign', nonce: B.editor_nonce, option_id: r.option_id, product_ids: chosen }, null, 'json' ).always( function( a ) {
					state.saving = false; loader( false );
					var d = a && a.success ? a.data : null;
					if ( d ) {
						toast( F( T( 'addto_done', 'Added to %d products.' ), d.assigned ) + ( d.message ? ' ' + d.message : '' ), d.message ? 'info' : 'success' );
					} else {
						toast( ( a && a.data && a.data.message ) ? a.data.message : T( 'addto_failed', 'It was made, but could not be added to the products. Use Add to products in its menu.' ), 'error' );
					}
					state.addto.chosen = {};
					after_created( r, next );
				} );
				return;
			}
			after_created( r, next );
		} ).fail( function() { state.saving = false; loader( false ); toast( L.network || 'Network error. Please try again.', 'error' ); } );
		return false;
	};

	/* After a set is made without a host: Create & add another, the editor, or close ( and reload ). */
	function after_created( r, next ) {
		if ( state.origin === 'standalone' ) {
			if ( next === 'another' ) { var kept = state.kind; reset(); state.kind = kept; paint_type(); if ( takes_list( state.type ) ) { ecosv2_add_row( '', '', false ); ecosv2_add_row( '', '', false ); } render(); addto_paint(); $f( 'ecosv2_name' ).trigger( 'focus' ); return; }
			if ( state.after === 'edit' && r.edit_url ) {
				/* Keep the panel busy while the editor loads, so nothing can be double-submitted. */
				state.saving = true; loader( true );
				window.location.href = r.edit_url;
				return;
			}
			ecosv2_close();
			if ( V.reload_after_create ) { window.location.reload(); }
			return;
		}
		ecosv2_close();
	}

	/* ------------------------------------------------------------------ */
	/* 6.0.7: "Add it to products now" ( from the Option sets list, D9 )    */
	/* ------------------------------------------------------------------ */

	function addto_on() {
		return !! state.addto.on && 'new' === state.mode && 'standalone' === state.origin;
	}
	function addto_ids() {
		return Object.keys( state.addto.chosen );
	}
	function addto_find() {
		var seq = ++state.addto.seq;
		post( 'ecv2_option_builder_find_products', { q: $.trim( $f( 'ecosv2_addto_q' ).val() || '' ) } ).done( function( r ) {
			if ( seq !== state.addto.seq || ! r || ! r.success ) { return; }
			state.addto.items = r.data.items || [];
			addto_paint();
		} );
	}
	function addto_paint() {
		$f( 'ecosv2_addto' ).prop( 'hidden', ! addto_on() );
		if ( ! addto_on() ) { return; }
		var $list = $f( 'ecosv2_addto_list' ).empty(), $chips = $f( 'ecosv2_addto_chips' ).empty();
		$.each( state.addto.items, function( i, p ) {
			if ( state.addto.chosen[ p.id ] ) { return; }
			var sub = p.locked ? T( 'addto_locked', 'A service manages its options' ) : ( p.variations ? F( T( 'addto_vars', '%d variations' ), p.variations ) : T( 'addto_none', 'No options yet' ) );
			var $b = $( '<button type="button" class="ecosv2-addto-row">' ).attr( 'data-id', p.id ).prop( 'disabled', !! p.locked );
			$b.append( $( '<span class="ecosv2-addto-name">' ).text( p.title ) ).append( $( '<small>' ).text( sub ) ).append( $( '<span class="ecosv2-addto-add" aria-hidden="true">' ).text( T( 'addto_add', 'Add' ) ) );
			$list.append( $( '<li>' ).append( $b ) );
		} );
		$.each( state.addto.chosen, function( id, p ) {
			$chips.append( $( '<span class="ecosv2-chip">' ).text( p.title ).append( $( '<button type="button" class="ecosv2-addto-x">' ).attr( 'data-id', id ).attr( 'aria-label', F( T( 'addto_remove', 'Remove %s' ), p.title ) ).text( '×' ) ) );
		} );
		render();
	}
	/* What adding it does to each chosen product, as the set is typed ( paint_mode() calls it ). */
	function addto_impact( named ) {
		var $imp = $f( 'ecosv2_addto_imp' ).empty();
		if ( ! addto_on() ) { return; }
		var is_var = !! VARIATION[ etype() ], n = Math.max( 1, ( named && named.length ) || 0 ), limit = parseInt( B.limit, 10 ) || 5, any = false;
		$.each( state.addto.chosen, function( id, p ) {
			var line, warn = false;
			if ( ! is_var ) {
				line = F( T( 'addto_imp_mod', '%s gets the modifier; its variations stay as they are.' ), p.title );
			} else if ( ( p.sets || [] ).length >= limit ) {
				line = F( T( 'addto_imp_full', '%s has no room for another variation set, so it is left as it is.' ), p.title ); warn = true;
			} else if ( p.variations ) {
				line = F( T( 'addto_imp_more', '%1$s: %2$d variations become %3$d.' ), p.title, p.variations, p.variations * n ); any = true;
			} else {
				line = F( T( 'addto_imp_first', '%1$s: no options yet, so it gets %2$d variations.' ), p.title, n ); any = true;
			}
			$imp.append( $( '<li>' ).toggleClass( 'is-warn', warn ).text( line ) );
		} );
		if ( any ) {
			$imp.append( $( '<li>' ).text( T( 'addto_imp_note', 'The new variations start on, with no stock. Each product’s other options stay as they are.' ) ) );
		}
	}

	/* Mirror what the legacy slideouts did on success so every consumer keeps working. */
	function announce( r ) {
		var basic = !! VARIATION[ r.option_type ];
		if ( basic ) {
			for ( var i = 1; i <= 5; i++ ) {
				$( '#ec_new_product_option' + i + ' option:first, #option' + i + ' option:first' ).after( $( '<option />', { value: r.option_id, text: r.option_name } ) );
			}
			if ( typeof window.wp_easycart_pro_add_new_basic_option_insert === 'function' ) { window.wp_easycart_pro_add_new_basic_option_insert( r.option_id ); }
		} else if ( typeof window.wp_easycart_pro_add_new_advanced_option_insert === 'function' ) {
			window.wp_easycart_pro_add_new_advanced_option_insert( r.option_id );
		}
		$( document ).trigger( 'ecosv2:created', [ r ] );
	}

	/* ------------------------------------------------------------------ */
	/* Wiring                                                              */
	/* ------------------------------------------------------------------ */

	$( function() {
		var $b = $box();
		if ( ! $b.length ) { return; }
		try { state.hints = JSON.parse( $b.attr( 'data-type-hints' ) || '{}' ); } catch ( e ) { state.hints = {}; }

		// Route the legacy slideout ids here ( chains with any wrapper already installed ).
		var prev = window.wp_easycart_admin_open_slideout;
		window.wp_easycart_admin_open_slideout = function( id ) {
			if ( id === 'new_option_box' )     { return ecosv2_open( { type: 'basic-combo' } ); }
			if ( id === 'new_adv_option_box' ) { return ecosv2_open( { type: has_pro() ? 'text' : 'basic-combo' } ); }
			if ( id === 'new_optionitem_box' || id === 'new_adv_optionitem_box' ) { return false; } // items are created inline now
			return typeof prev === 'function' ? prev.apply( this, arguments ) : undefined;
		};
		// Option Sets page: the "Add New" link opens the panel instead of the form page.
		$( document ).on( 'click', 'a[href*="ec_admin_form_action=add-new-option"]', function( e ) {
			e.preventDefault();
			/* 6.0.7: the list's own button already opened it ( its onclick ); either way with Add it to products now ( D9 ). */
			if ( $box().is( ':visible' ) && 'new' === state.mode ) { return; }
			ecosv2_open( { origin: 'standalone', type: 'basic-combo', products: true } );
		} );

		$b.on( 'input', '#ecosv2_name', function() { mark( 'ecosv2_name', 'ecosv2_name_err', false ); derive_label(); check_name(); render(); } );
		$b.on( 'input', '#ecosv2_label', function() { state.label_touched = ( this.value !== '' ); render(); } );
		$b.on( 'input change', '#ecosv2_rows input, #ecosv2_required, #ecosv2_input_price', function() { render(); } );
		$b.on( 'change', '#ecosv2_kind input[name="ecosv2_kind"]', function() { if ( this.checked ) { set_kind( this.value ); } } );
		/* 6.0.7: in Edit a saved choice is marked removed ( with Undo ) until Save; a new one is just taken away. */
		$b.on( 'click', '#ecosv2_rows .ecosv2-rm', function() {
			var $row = $( this ).closest( '.ecosv2-irow' );
			if ( 'edit' === state.mode && $row.data( 'model' ) ) {
				var gone = ! $row.hasClass( 'is-removed' ), m = $row.data( 'model' );
				$row.toggleClass( 'is-removed', gone );
				$row.find( 'input' ).prop( 'disabled', gone );
				if ( ! gone ) {
					$row.find( '.ecosv2-pr' ).prop( 'disabled', 'add' !== m.price_type );
					$row.find( '.ecosv2-wt' ).prop( 'disabled', 'add' !== m.weight_type );
				}
				$( this ).text( gone ? T( 'undo', 'Undo' ) : '×' ).toggleClass( 'ecosv2-undo', gone ).attr( 'aria-label', gone ? F( T( 'undo_named', 'Keep %s' ), m.name ) : ( L.remove || 'Remove' ) );
			} else {
				$row.remove();
			}
			render();
		} );
		/* 6.0.7: the window's own parts. */
		$b.on( 'click', '#ecosv2_paths .ecosv2-path', function() { ecosv2_set_mode( $( this ).attr( 'data-mode' ) ); } );
		$b.on( 'click', '#ecosv2_back', function() { ecosv2_set_mode( 'pick' ); } );
		$b.on( 'click', '#ecosv2_scope .ecosv2-path', function() { state.scope = $( this ).attr( 'data-scope' ); state.scope_set = true; render(); } );
		$b.on( 'click', '#ecosv2_for .ecosv2-path', function() { state.for_all = 'all' === $( this ).attr( 'data-for' ); render(); } );
		$b.on( 'keydown', '.ecosv2-paths .ecosv2-path', function( e ) {
			if ( -1 === $.inArray( e.key, [ 'ArrowRight', 'ArrowLeft', 'ArrowDown', 'ArrowUp' ] ) ) { return; }
			e.preventDefault();
			var $all = $( this ).closest( '.ecosv2-paths' ).find( '.ecosv2-path' ), i = $all.index( this ), step = ( 'ArrowRight' === e.key || 'ArrowDown' === e.key ) ? 1 : -1;
			$all.eq( ( i + step + $all.length ) % $all.length ).trigger( 'click' ).trigger( 'focus' );
		} );
		$b.on( 'click', '#ecosv2_pick_kinds button', function() { state.pick.kind = $( this ).attr( 'data-kind' ); fetch_sets( true ); paint_pick(); } );
		/* 6.0.7: Add it to products now. */
		$b.on( 'input', '#ecosv2_addto_q', function() { clearTimeout( state.addto.timer ); state.addto.timer = setTimeout( addto_find, 250 ); } );
		$b.on( 'click', '.ecosv2-addto-row', function() {
			var id = parseInt( $( this ).attr( 'data-id' ), 10 ), p = $.grep( state.addto.items, function( x ) { return x.id === id; } )[ 0 ];
			if ( p && ! p.locked ) { state.addto.chosen[ id ] = p; addto_paint(); }
		} );
		$b.on( 'click', '.ecosv2-addto-x', function() { delete state.addto.chosen[ $( this ).attr( 'data-id' ) ]; addto_paint(); } );
		$b.on( 'input', '#ecosv2_pick_q', function() {
			var q = $.trim( this.value );
			clearTimeout( state.pick_timer );
			state.pick_timer = setTimeout( function() { state.pick.q = q; fetch_sets( true ); }, 250 );
		} );
		$b.on( 'keydown', '#ecosv2_pick_q', function( e ) { if ( 'Enter' === e.key ) { e.preventDefault(); clearTimeout( state.pick_timer ); state.pick.q = $.trim( this.value ); fetch_sets( true ); } } );
		$b.on( 'click', '#ecosv2_pick_more', function() { state.pick.offset = state.pick.items.length; fetch_sets( false ); } );
		$b.on( 'click', '#ecosv2_pick_list .ecosv2-set', function() {
			var id = parseInt( $( this ).attr( 'data-id' ), 10 ), it = $.grep( state.pick.items, function( x ) { return x.id === id; } )[ 0 ];
			if ( ! it ) { return; }
			if ( it.locked ) {
				if ( typeof window.ecdv2_upsell === 'function' ) { window.ecdv2_upsell( { context: 'products', feature: 'modifiers' } ); }
				return;
			}
			state.pick.sel = it;
			paint_pick();
			render();
			$f( 'ecosv2_pick_list' ).find( '[data-id="' + id + '"]' ).trigger( 'focus' );
		} );
		$b.on( 'dblclick', '#ecosv2_pick_list .ecosv2-set:not(:disabled)', function() { if ( state.pick.sel ) { add_picked(); } } );
		$b.on( 'click', '#ecosv2_pick_list [data-go="new"]', function() { ecosv2_set_mode( 'new' ); $f( 'ecosv2_name' ).trigger( 'focus' ); } );
		$b.on( 'click', '#ecosv2_match_use', use_match );
		/* D5: "Size: S, M, L" in the name fills the choices once the name is left or Enter is pressed. */
		$b.on( 'change', '#ecosv2_name', split_name );
		$b.on( 'keydown', '#ecosv2_name', function( e ) { if ( 'Enter' === e.key && -1 !== this.value.indexOf( ':' ) ) { e.preventDefault(); split_name(); $( '#ecosv2_rows .ecosv2-nm' ).last().trigger( 'focus' ); } } );
		$b.on( 'click', '#ecosv2_rows .ecosv2-swatch', function() { open_swatch_popover( this ); } );
		$b.find( '.ecosv2-body' ).on( 'scroll', close_swatch_popover );
		$b.on( 'keydown', '#ecosv2_rows .ecosv2-nm', function( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				var $row = $( this ).closest( '.ecosv2-irow' );
				if ( $row.is( ':last-child' ) ) { ecosv2_add_row(); } else { $row.next().find( '.ecosv2-nm' ).trigger( 'focus' ); }
			}
		} );
		if ( $.fn.sortable ) {
			$f( 'ecosv2_rows' ).sortable( { handle: '.ecosv2-drag', axis: 'y', containment: 'parent', tolerance: 'pointer', placeholder: 'ecosv2-irow ecosv2-irow-placeholder', update: render } );
		}
		$b.on( 'mousedown', function( e ) { if ( e.target === this ) { ecosv2_close(); } } );
		$( document ).on( 'keydown', function( e ) {
			if ( e.key === 'Escape' && $( '.ecosv2-swpop' ).length ) { e.stopImmediatePropagation(); close_swatch_popover(); return; }
			if ( e.key === 'Escape' && $b.is( ':visible' ) && ! $( '#ec_admin_upsell_popup' ).is( ':visible' ) ) { e.stopImmediatePropagation(); ecosv2_close(); }
		} );
		$b.on( 'keydown', function( e ) { if ( ( e.ctrlKey || e.metaKey ) && e.key === 'Enter' ) { e.preventDefault(); ecosv2_save( 'close' ); } } );
	} );

} )( jQuery );