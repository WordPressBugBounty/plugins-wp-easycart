/**
 * WP EasyCart — unified product slideout ( Create + Quick Edit ).
 *
 * Public entry points ( also wired to the legacy names so existing callers keep working ):
 *   ecpsv2_open_create()                 <- wp_easycart_admin_open_slideout( 'new_product_box' )
 *   ecpsv2_open_edit( product_id )       <- wp_easycart_open_product_quick_edit( id )
 *   ecpsv2_close()
 *
 * Server:
 *   ec_admin_ajax_save_new_quick_product   create
 *   ec_admin_ajax_get_product_quick_edit   load ( + ecv2 summary payload )
 *   ec_admin_ajax_product_quick_update     save
 *   ec_admin_ajax_ecv2_product_row         re-render one list row after save
 *
 * Everything shown is derived from the current field values, never from stale copy:
 * the header title, SKU hint, discount hint, stock/shipping sub-fields, option-set
 * counter and the dirty state all recompute on every input.
 */
( function( $ ) {
	'use strict';

	var V = window.ecpsv2_vars || {};
	/* Strings: the template's JSON block ( #ecpsv2_lang ) first, ecpsv2_vars.lang wins on overlap. */
	var L = $.extend( {}, tpl_lang(), V.lang || {} );
	var AJAX = ( window.wpeasycart_admin_ajax_object && wpeasycart_admin_ajax_object.ajax_url ) || window.ajaxurl;

	function tpl_lang() {
		var node = document.getElementById( 'ecpsv2_lang' );
		if ( ! node ) { return {}; }
		try { return JSON.parse( node.textContent || node.innerText || '{}' ) || {}; } catch ( err ) { return {}; }
	}

	var state = {
		mode: 'create',          // 'create' | 'edit'
		product_id: 0,
		snapshot: null,          // serialized fields at load ( dirty check + discard )
		sku_touched: false,
		ship_touched: false,
		saving: false,
		manager_open: false,
		preview: null            // 6.0.3: { value: the loaded image1, src: the picture the store shows }
	};

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	function $box()  { return $( '#ecpsv2_box' ); }
	function $f( id ) { return $( '#' + id ); }
	function val( id ) { return $.trim( String( $f( id ).val() == null ? '' : $f( id ).val() ) ); }
	function num( id ) { var n = parseFloat( val( id ) ); return isNaN( n ) ? null : n; }
	function checked( id ) { return $f( id ).is( ':checked' ); }
	function esc( s ) { return $( '<span>' ).text( s == null ? '' : s ).html(); }
	/* 6.0.5: the store's own format ( symbol before or after, separators, decimals: ecpsv2_vars.money ). */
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
		var $t = $( '<div class="ecpsv2-toast ecpsv2-toast-' + esc( type || 'success' ) + '">' ).text( msg ).appendTo( 'body' );
		setTimeout( function() { $t.fadeOut( 200, function() { $t.remove(); } ); }, 2600 );
	}
	function loader( on ) { $f( 'ecpsv2_loader' ).toggleClass( 'is-on', !! on ); }
	function slugify( s ) {
		return String( s || '' ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' ).slice( 0, 60 );
	}
	function full_editor_url( product_id, tab ) {
		var u = 'admin.php?page=wp-easycart-products&subpage=products&product_id=' + parseInt( product_id, 10 ) + '&ec_admin_form_action=edit';
		if ( tab ) { u += '&tab=' + encodeURIComponent( tab ); }
		return u;
	}
	var DIGITAL_TYPES = { '1': 1, '2': 1, '3': 1, '4': 1, '5': 1, '6': 1, '7': 1, '9': 1, '13': 1 };
	/* 6.0.4: on create the shipping fields follow Settings › Admin › Quick add panel; quick edit always shows them. */
	function ship_shown() { return state.mode === 'edit' || $box().attr( 'data-show-shipping' ) === '1'; }
	/* 6.0.4: a classic product ships unless the merchant says otherwise ( the server's rule when the switch is not shown ). */
	function ship_default() { return val( 'ecpsv2_type' ) === '0'; }
	function opt_max() { var n = parseInt( $box().attr( 'data-max-opts' ), 10 ); return ( n > 0 ) ? n : 5; }
	function opt_max_label() {
		return V.is_pro ? ( L.opt_max || 'Maximum of 5 — use modifiers for more' )
		                : ( L.opt_max_free || 'Free edition allows %d — ' + ( ( window.wp_easycart_edition && window.wp_easycart_edition.plan ) || 'Pro/Premium' ) + ' allows 5' ).replace( '%d', opt_max() );
	}

	/* ------------------------------------------------------------------ */
	/* Derived display — every hint recomputes from the fields             */
	/* ------------------------------------------------------------------ */

	function refresh_header() {
		if ( state.mode !== 'edit' ) { return; }
		var t = val( 'ecpsv2_title_input' );
		$f( 'ecpsv2_title_live' ).text( t !== '' ? t : ( L.untitled || 'Untitled product' ) );
	}

	function refresh_sku_hint() {
		var $h = $f( 'ecpsv2_sku_hint' );
		if ( state.mode === 'edit' ) { $h.text( L.sku_edit_hint || 'Changing the SKU changes the product URL.' ); return; }
		if ( val( 'ecpsv2_sku' ) === '' ) { $h.text( L.sku_blank || 'Leave blank to generate from the title.' ); }
		else if ( state.sku_touched ) { $h.text( L.sku_custom || 'Custom SKU.' ); }
		else { $h.text( L.sku_generated || 'Generated from the title — edit to override.' ); }
	}

	/* 6.0.9: the product editor's Price card's words and rule ( a store card's: 1–99% off, 100 only when free ). */
	function refresh_discount() {
		var p = num( 'ecpsv2_price' ), l = num( 'ecpsv2_list_price' ), $h = $f( 'ecpsv2_disc_hint' );
		$h.removeClass( 'ecpsv2-ok ecpsv2-err' );
		if ( p !== null && l !== null && l > 0 ) {
			if ( l - p >= 0.005 ) {
				var pct = p > 0 ? Math.min( 99, Math.max( 1, Math.round( 100 - ( p / l ) * 100 ) ) ) : 100;
				$h.addClass( 'ecpsv2-ok' ).text( ( L.sale_on || 'On sale · %1$s%% off · saves %2$s' ).replace( '%1$s', pct ).replace( '%2$s', fmt( l - p ) ).replace( '%%', '%' ) );
			} else {
				$h.addClass( 'ecpsv2-err' ).text( L.sale_never || 'The compare-at price isn’t above the price, so shoppers won’t see it' );
			}
		} else {
			$h.text( L.disc_default || 'Shows a strike-through price and "% off" badge.' );
		}
	}

	function refresh_stock() {
		var v = val( 'ecpsv2_stock' );
		$f( 'ecpsv2_qty_f' ).css( 'visibility', v === '1' ? 'visible' : 'hidden' );
		$f( 'ecpsv2_variant_hint' ).prop( 'hidden', v !== '2' );
	}

	function refresh_shipping() {
		$f( 'ecpsv2_dims' ).prop( 'hidden', ! checked( 'ecpsv2_ship' ) );
	}

	function refresh_type_hint() {
		if ( state.mode !== 'create' ) { return; }
		var t = val( 'ecpsv2_type' ), $h = $f( 'ecpsv2_type_hint' );
		if ( ! V.is_pro ) { $h.text( L.type_pro_hint || 'Downloads, subscriptions, gift cards and more are ' + ( ( window.wp_easycart_edition && window.wp_easycart_edition.plan ) || 'Pro/Premium' ) + ' types.' ); return; }
		if ( t === '5' || t === '6' ) { $h.text( L.type_stripe || 'Subscriptions and memberships bill through Stripe.' ); }
		else if ( DIGITAL_TYPES[ t ] ) { $h.text( L.type_digital || 'This type is delivered without shipping.' ); }
		else { $h.text( '' ); }
	}

	function refresh_opt_count() {
		if ( state.mode !== 'create' ) { return; }
		/* 6.0.3: variations and modifiers both show; there is no either / or choice any more. */
		var visible = $( '#ecpsv2_opt_list .ecpsv2-opt-row' ).length, left = opt_max() - visible;
		$f( 'ecpsv2_opt_count' ).text( left <= 0
			? opt_max_label()
			: ( left === 1 ? ( L.opt_one_left || '1 more option set available' ) : ( L.opt_left || '%d more option sets available' ).replace( '%d', left ) ) );
	}

	function refresh_dirty() {
		if ( state.mode !== 'edit' ) { return; }
		var dirty = ( state.snapshot !== null && serialize() !== state.snapshot );
		$f( 'ecpsv2_discard' ).prop( 'disabled', ! dirty );
		$box().toggleClass( 'is-dirty', dirty );
	}

	/* 6.0.3: Live / Draft follows the hidden #ecpsv2_status checkbox ( activate_in_store ); the create button says which. */
	function refresh_publish() {
		var live = checked( 'ecpsv2_status' );
		$( '#ecpsv2_publish .ecpsv2-publish-opt' ).each( function() {
			var on = ( $( this ).attr( 'data-live' ) === '1' ) === live;
			$( this ).toggleClass( 'is-on', on ).attr( { 'aria-checked': on ? 'true' : 'false', tabindex: on ? '0' : '-1' } );
		} );
		$f( 'ecpsv2_create_btn' ).text( live ? ( L.create_live || 'Create product' ) : ( L.create_draft || 'Save as draft' ) );
	}

	function refresh_all() {
		refresh_header(); refresh_sku_hint(); refresh_discount(); refresh_stock();
		refresh_shipping(); refresh_type_hint(); refresh_opt_count(); refresh_publish(); refresh_dirty();
	}

	/* ------------------------------------------------------------------ */
	/* Field <-> data                                                      */
	/* ------------------------------------------------------------------ */

	function serialize() {
		return JSON.stringify( collect() );
	}

	function collect() {
		var stock = val( 'ecpsv2_stock' );
		return {
			activate_in_store: checked( 'ecpsv2_status' ) ? 1 : 0,
			show_on_startup:   checked( 'ecpsv2_featured' ) ? 1 : 0,
			title:             val( 'ecpsv2_title_input' ),
			model_number:      val( 'ecpsv2_sku' ),
			manufacturer_id:   val( 'ecpsv2_manu_id' ) || '0',
			manufacturer_name: val( 'ecpsv2_manu_id' ) === '0' ? val( 'ecpsv2_manu_input' ) : '',
			price:             val( 'ecpsv2_price' ),
			list_price:        val( 'ecpsv2_list_price' ),
			image1:            val( 'ecpsv2_image' ),
			sort_position:     val( 'ecpsv2_sort' ) || '0',
			stock_option:      stock,
			stock_quantity:    stock === '1' ? ( val( 'ecpsv2_qty' ) || '0' ) : '0',
			is_shippable:      checked( 'ecpsv2_ship' ) ? 1 : 0,
			weight:            val( 'ecpsv2_weight' ),
			length:            val( 'ecpsv2_length' ),
			width:             val( 'ecpsv2_width' ),
			height:            val( 'ecpsv2_height' ),
			/* Tax is a hidden input when the Quick add panel setting is off; it still round-trips the loaded value. */
			is_taxable:        val( 'ecpsv2_tax' ) || String( V.default_tax || '0' ),
			product_type:      state.mode === 'create' ? val( 'ecpsv2_type' ) : '',
			/* Options card absent ( "Variant fields" off ) => no options, all slots 0. 6.0.3: 1 whenever a variation set is picked. */
			option_type:       state.mode === 'create' ? ( $.grep( opt_ids(), function( id ) { return id !== '0'; } ).length ? '1' : '0' ) : '',
			options:           state.mode === 'create' ? opt_ids() : [],
			modifiers:         state.mode === 'create' ? mod_ids() : [],
			categories:        state.mode === 'create' ? cat_ids() : []
		};
	}

	/* ------------------------------------------------------------------ */
	/* Categories ( create, 6.0.4 ): search existing ones, chips           */
	/* ------------------------------------------------------------------ */

	var cat_seq = 0, cat_timer = null;
	function cat_ids() {
		return $( '#ecpsv2_cats .ecpsv2-cat-chip' ).map( function() { return String( $( this ).data( 'id' ) ); } ).get();
	}
	function cat_add( id, name ) {
		id = parseInt( id, 10 );
		if ( ! id || $( '#ecpsv2_cats .ecpsv2-cat-chip[data-id="' + id + '"]' ).length ) { return; }
		var $chip = $( '<span class="ecpsv2-cat-chip" role="listitem">' ).attr( 'data-id', id ).append( $( '<span>' ).text( name ) );
		$( '<button type="button" class="ecpsv2-cat-x">' ).attr( 'aria-label', ( L.cat_remove || 'Remove %s' ).replace( '%s', name ) ).text( '×' ).appendTo( $chip );
		$f( 'ecpsv2_cats' ).append( $chip );
	}
	function cat_close() {
		$f( 'ecpsv2_cat_list' ).prop( 'hidden', true );
		$f( 'ecpsv2_cat_input' ).attr( 'aria-expanded', 'false' );
	}
	function cat_open() {
		var raw = val( 'ecpsv2_cat_input' ), my = ++cat_seq;
		clearTimeout( cat_timer );
		if ( '' === raw ) { cat_close(); return; }
		cat_timer = setTimeout( function() {
			$.post( AJAX, { action: 'ecv2_category_search', search: raw, wp_easycart_nonce: $f( 'ecpsv2_cat_combo' ).data( 'nonce' ) }, function( r ) {
				if ( my !== cat_seq || val( 'ecpsv2_cat_input' ) !== raw ) { return; }
				var list = ( r && r.success && r.data && r.data.results ) ? r.data.results : [];
				var $ul = $f( 'ecpsv2_cat_list' ).empty();
				$.each( list, function( i, c ) {
					if ( $ul.children().length >= 8 || $( '#ecpsv2_cats .ecpsv2-cat-chip[data-id="' + c.id + '"]' ).length ) { return; }
					$( '<li role="option">' ).attr( 'data-id', c.id ).text( c.name ).appendTo( $ul );
				} );
				if ( ! $ul.children().length ) {
					$( '<li class="ecpsv2-combo-none" aria-disabled="true">' ).text( L.cat_none || 'No matching categories.' ).appendTo( $ul );
				}
				$ul.prop( 'hidden', false );
				$f( 'ecpsv2_cat_input' ).attr( 'aria-expanded', 'true' );
			}, 'json' );
		}, 200 );
	}

	function reset_fields() {
		$f( 'ecpsv2_status' ).prop( 'checked', true );
		$f( 'ecpsv2_featured' ).prop( 'checked', true );
		$f( 'ecpsv2_title_input' ).val( '' );
		$f( 'ecpsv2_sku' ).val( '' );
		$f( 'ecpsv2_type' ).val( '0' );
		manu_set( 0, '' );
		$f( 'ecpsv2_sort' ).val( '0' );
		$f( 'ecpsv2_price' ).val( '' );
		$f( 'ecpsv2_list_price' ).val( '' );
		apply_picture( '', {} );
		$f( 'ecpsv2_stock' ).val( '0' );
		$f( 'ecpsv2_qty' ).val( '' );
		$f( 'ecpsv2_ship' ).prop( 'checked', ship_default() );
		$f( 'ecpsv2_tax' ).val( V.default_tax || '0' );
		$( '#ecpsv2_weight, #ecpsv2_length, #ecpsv2_width, #ecpsv2_height' ).val( '' );
		$f( 'ecpsv2_opt_list' ).empty();
		opt_refresh();
		opt_results_close();
		$f( 'ecpsv2_opt_search' ).val( '' );
		$f( 'ecpsv2_mod_list' ).empty();
		mod_refresh();
		mod_results_close();
		$f( 'ecpsv2_mod_search' ).val( '' );
		$f( 'ecpsv2_cats' ).empty();
		$f( 'ecpsv2_cat_input' ).val( '' );
		cat_close();
		$( '.ecpsv2-err' ).prop( 'hidden', true );
		$( '.ecv2-input.is-invalid, .ecpsv2-money.is-invalid' ).removeClass( 'is-invalid' );
		state.sku_touched = false;
		state.ship_touched = false;
		state.snapshot = null;
	}

	function populate( p ) {
		var e = p.ecv2 || {};
		$f( 'ecpsv2_product_id' ).val( p.product_id );
		$f( 'ecpsv2_eyebrow_id' ).text( '#' + p.product_id );
		$f( 'ecpsv2_full_editor_link' ).attr( 'href', full_editor_url( p.product_id ) );
		$( '.ecpsv2-full-editor' ).each( function() { $( this ).attr( 'href', full_editor_url( p.product_id, $( this ).data( 'tab' ) ) ); } );

		$f( 'ecpsv2_status' ).prop( 'checked', parseInt( p.activate_in_store, 10 ) === 1 );
		$f( 'ecpsv2_featured' ).prop( 'checked', parseInt( p.show_on_startup, 10 ) === 1 );
		$f( 'ecpsv2_title_input' ).val( p.title || '' );
		$f( 'ecpsv2_sku' ).val( p.model_number || '' );
		$f( 'ecpsv2_type_label' ).text( e.type_label || '' );
		manu_set( parseInt( p.manufacturer_id, 10 ) || 0, e.manufacturer_name || '' );
		$f( 'ecpsv2_sort' ).val( p.sort_position || '0' );
		$f( 'ecpsv2_price' ).val( p.price );
		$f( 'ecpsv2_list_price' ).val( parseFloat( p.list_price ) > 0 ? p.list_price : '' );
		apply_picture( p.image1 || '', e );

		var stock = parseInt( p.use_optionitem_quantity_tracking, 10 ) === 1 ? '2' : ( parseInt( p.show_stock_quantity, 10 ) === 1 ? '1' : '0' );
		$f( 'ecpsv2_stock' ).val( stock );
		$f( 'ecpsv2_qty' ).val( p.stock_quantity || '0' );
		$f( 'ecpsv2_ship' ).prop( 'checked', parseInt( p.is_shippable, 10 ) === 1 );
		$f( 'ecpsv2_weight' ).val( p.weight ); $f( 'ecpsv2_length' ).val( p.length );
		$f( 'ecpsv2_width' ).val( p.width );   $f( 'ecpsv2_height' ).val( p.height );
		var tax = ( parseInt( p.is_taxable, 10 ) === 1 ? 1 : 0 ) + ( parseInt( p.vat_rate, 10 ) === 1 ? 2 : 0 );
		$f( 'ecpsv2_tax' ).val( String( tax ) );

		// Option-set summary ( read-only in quick edit ).
		var $sum = $f( 'ecpsv2_opt_summary' ).empty();
		if ( e.option_sets && e.option_sets.length ) {
			$.each( e.option_sets, function( i, name ) { $sum.append( $( '<span class="ecpsv2-chip ecpsv2-chip-on">' ).text( name ) ); } );
		}
		if ( parseInt( e.modifier_count, 10 ) > 0 ) {
			$sum.append( $( '<span class="ecpsv2-chip ecpsv2-chip-on">' ).text( ( L.modifiers_n || '%d modifiers' ).replace( '%d', e.modifier_count ) ) );
		}
		if ( ! $sum.children().length ) {
			$sum.append( $( '<span class="ecpsv2-hint">' ).text( L.no_options || 'No option sets or modifiers.' ) );
		}

		apply_pro_summary( e );

		state.snapshot = serialize();
		refresh_all();
	}

	/* PRO controls: chips + nonces for the manager modals. */
	function apply_pro_summary( e ) {
		var $cell = $f( 'ecpsv2_price_cell' );
		if ( $cell.length ) {
			var a = e.advanced || {};
			$cell.attr( {
				'data-product-id': state.product_id,
				'data-nonce': e.nonces ? e.nonces.price : '',
				'data-volume-nonce': e.nonces ? e.nonces.volume : '',
				'data-b2b-nonce': e.nonces ? e.nonces.b2b : '',
				'data-price': val( 'ecpsv2_price' ),
				'data-list-price': val( 'ecpsv2_list_price' ),
				'data-advanced': JSON.stringify( a )
			} );
			chip( 'ecpsv2_chip_volume', parseInt( a.tier_count, 10 ) || 0, L.chip_volume_n || '%d volume tiers', L.chip_volume || '+ Volume tiers' );
			chip( 'ecpsv2_chip_b2b', parseInt( a.roleprice_count, 10 ) || 0, L.chip_b2b_n || '%d B2B roles', L.chip_b2b || '+ B2B pricing' );
			var adv_on = parseInt( a.show_custom_price_range, 10 ) === 1 || parseInt( a.enable_price_label, 10 ) > 0 || parseInt( a.login_for_pricing, 10 ) === 1;
			$f( 'ecpsv2_chip_advanced' ).toggleClass( 'ecpsv2-chip-on', adv_on ).text( adv_on ? ( L.chip_advanced_on || 'Price label / range set' ) : ( L.chip_advanced || '+ Price label, range, login-to-view' ) );
		}
		$f( 'ecpsv2_gallery_btn' ).data( 'nonce', e.nonces ? e.nonces.image : '' );
		var n = parseInt( e.image_count, 10 ) || 0;
		$f( 'ecpsv2_gallery_hint' ).text( n > 0 ? ( L.images_n || '%d images in gallery' ).replace( '%d', n ) : ( L.images_none || 'Gallery is empty.' ) );
	}
	function chip( id, count, on_tpl, off_label ) {
		$f( id ).toggleClass( 'ecpsv2-chip-on', count > 0 ).text( count > 0 ? on_tpl.replace( '%d', count ) : off_label );
	}
	function refetch_pro_summary() {
		if ( state.mode !== 'edit' || ! state.product_id ) { return; }
		$.post( AJAX, { action: 'ec_admin_ajax_get_product_quick_edit', product_id: state.product_id }, function( data ) {
			var p; try { p = JSON.parse( data ); } catch ( err ) { return; }
			if ( p && p.ecv2 ) {
				apply_pro_summary( p.ecv2 );
				/* 6.0.3: the gallery may have changed; an image picked and not saved yet stays. */
				if ( ! state.preview || val( 'ecpsv2_image' ) === state.preview.value ) { apply_picture( p.image1 || '', p.ecv2 ); }
			}
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Open / close                                                        */
	/* ------------------------------------------------------------------ */

	function set_mode( mode ) {
		state.mode = mode;
		$box().attr( 'data-mode', mode );
	}

	function show() {
		var box = $box();
		// Belt and braces against the page reflowing beside the panel: guarantee the
		// node is a <body> child and pinned to the viewport regardless of the cascade.
		if ( ! box.parent().is( 'body' ) ) { box.appendTo( document.body ); }
		box.css( { position: 'fixed', top: 0, right: 0, bottom: 0, left: 0, width: 'auto', height: 'auto', margin: 0, 'z-index': 99999, 'justify-content': 'flex-end' } );
		box.stop( true, true ).css( 'display', 'flex' ).hide().fadeIn( 120 );
		$( 'body' ).addClass( 'ecpsv2-open' );
		setTimeout( function() { $f( 'ecpsv2_title_input' ).trigger( 'focus' ); }, 180 );
	}

	window.ecpsv2_open_create = function() {
		set_mode( 'create' );
		state.product_id = 0;
		reset_fields();
		refresh_all();
		loader( false );
		show();
		return false;
	};

	window.ecpsv2_open_edit = function( product_id ) {
		set_mode( 'edit' );
		state.product_id = parseInt( product_id, 10 );
		reset_fields();
		$f( 'ecpsv2_title_live' ).text( L.loading || 'Loading…' );
		$f( 'ecpsv2_eyebrow_id' ).text( '#' + state.product_id );
		loader( true );
		show();
		$.post( AJAX, { action: 'ec_admin_ajax_get_product_quick_edit', product_id: state.product_id }, function( data ) {
			var p; try { p = JSON.parse( data ); } catch ( err ) { p = null; }
			loader( false );
			if ( ! p || ! p.product_id ) { toast( L.error || 'Could not load this product.', 'error' ); ecpsv2_close( true ); return; }
			populate( p );
		} ).fail( function() { loader( false ); toast( L.error || 'Could not load this product.', 'error' ); ecpsv2_close( true ); } );
		return false;
	};

	window.ecpsv2_close = function( force ) {
		if ( ! force && state.mode === 'edit' && state.snapshot !== null && serialize() !== state.snapshot ) {
			if ( ! window.confirm( L.confirm_discard || 'You have unsaved changes. Close without saving?' ) ) { return false; }
		}
		$box().stop( true, true ).fadeOut( 120 );
		$( 'body' ).removeClass( 'ecpsv2-open' );
		return false;
	};

	window.ecpsv2_discard = function() {
		if ( state.mode !== 'edit' || state.snapshot === null ) { return; }
		var p = JSON.parse( state.snapshot );
		$f( 'ecpsv2_status' ).prop( 'checked', p.activate_in_store === 1 );
		$f( 'ecpsv2_featured' ).prop( 'checked', p.show_on_startup === 1 );
		$f( 'ecpsv2_title_input' ).val( p.title );  $f( 'ecpsv2_sku' ).val( p.model_number );
		manu_set( parseInt( p.manufacturer_id, 10 ) || 0, p.manufacturer_name || manu_name_for( p.manufacturer_id ) ); $f( 'ecpsv2_sort' ).val( p.sort_position );
		$f( 'ecpsv2_price' ).val( p.price ); $f( 'ecpsv2_list_price' ).val( p.list_price );
		ecpsv2_set_image( p.image1 );
		$f( 'ecpsv2_stock' ).val( p.stock_option ); $f( 'ecpsv2_qty' ).val( p.stock_quantity );
		$f( 'ecpsv2_ship' ).prop( 'checked', p.is_shippable === 1 );
		$f( 'ecpsv2_weight' ).val( p.weight ); $f( 'ecpsv2_length' ).val( p.length ); $f( 'ecpsv2_width' ).val( p.width ); $f( 'ecpsv2_height' ).val( p.height );
		$f( 'ecpsv2_tax' ).val( p.is_taxable );
		$( '.ecpsv2-err' ).prop( 'hidden', true ); $( '.is-invalid' ).removeClass( 'is-invalid' );
		refresh_all();
	};

	/* Nested legacy slideouts ( new manufacturer / new option set ) must layer above us. */
	window.ecpsv2_open_nested = function( id ) {
		$( '#' + id ).css( 'z-index', 100001 );
		if ( typeof window.ecpsv2_legacy_open_slideout === 'function' ) { window.ecpsv2_legacy_open_slideout( id ); }
	};

	/* ------------------------------------------------------------------ */
	/* Image                                                               */
	/* ------------------------------------------------------------------ */

	window.ecpsv2_set_image = function( url ) {
		url = url || '';
		/* 6.0.3: the loaded value shows the picture the store shows ( a file name in products/pics1 is not an address ). */
		var src = ( state.preview && url === state.preview.value && state.preview.src ) ? state.preview.src : url;
		$f( 'ecpsv2_image' ).val( url );
		$f( 'ecpsv2_thumb_img' ).attr( 'src', src ).prop( 'hidden', src === '' );
		$f( 'ecpsv2_thumb_ph' ).prop( 'hidden', src !== '' );
		$f( 'ecpsv2_thumb' ).toggleClass( 'has-image', src !== '' );
		$f( 'ecpsv2_img_remove' ).prop( 'hidden', url === '' );
		$f( 'ecpsv2_img_name' ).text( src === '' ? ( L.no_image || 'No main image yet' ) : decodeURIComponent( src.split( '/' ).pop().split( '?' )[ 0 ] ) );
		refresh_dirty();
	};

	/*
	 * 6.0.3: a product with a gallery ( or pictures per option ) shows the gallery's first picture, never image1, so a main
	 * image chosen here would not show anywhere. The card then shows the store's picture and points to the Media tab;
	 * image1 is saved as it was. e = the quick edit summary: picture ( the store's main picture ), picture_from.
	 */
	function apply_picture( image1, e ) {
		var from = ( e && e.picture_from ) ? String( e.picture_from ) : '';
		state.preview = { value: image1 || '', src: ( e && e.picture ) ? String( e.picture ) : '' };
		$f( 'ecpsv2_img_actions' ).prop( 'hidden', from !== '' );
		$f( 'ecpsv2_img_hint' ).prop( 'hidden', from !== '' );
		$f( 'ecpsv2_img_managed' ).prop( 'hidden', from === '' );
		$f( 'ecpsv2_img_managed_text' ).text( from === 'options' ? ( L.img_options || 'This product shows a picture for each option, so its main image is the first option’s picture.' ) : ( from !== '' ? ( L.img_gallery || 'This product shows its gallery, so its main image is the gallery’s first picture.' ) : '' ) );
		ecpsv2_set_image( image1 || '' );
	}

	window.ecpsv2_pick_image = function() {
		if ( ! window.wp || ! wp.media ) { return; }
		var frame = wp.media( {
			title: L.select_image || 'Select image',
			button: { text: L.use_image || 'Use this image' },
			multiple: false,
			library: { type: 'image' }
		} );
		frame.on( 'select', function() {
			var a = frame.state().get( 'selection' ).first().toJSON();
			ecpsv2_set_image( a.url );
		} );
		frame.open();
	};

	/* ------------------------------------------------------------------ */
	/* Manufacturer combobox: pick an existing brand or type a new one     */
	/* ------------------------------------------------------------------ */

	/* Brands are searched on the server as you type ( ecv2_manufacturer_search, 40 per
	 * request ); manu_cache holds the matches for the last term plus any brand this
	 * session created or loaded, so exact-name checks and id → name lookups still work. */
	var manu_cache = [], manu_timer = null, manu_seq = 0;
	function manu_list() { return manu_cache; }
	function manu_name_for( id ) {
		id = parseInt( id, 10 ) || 0;
		var hit = $.grep( manu_list(), function( m ) { return m.id === id; } );
		return hit.length ? hit[ 0 ].name : '';
	}
	function manu_search( term, cb ) {
		var my = ++manu_seq;
		clearTimeout( manu_timer );
		manu_timer = setTimeout( function() {
			$.post( AJAX, { action: 'ecv2_manufacturer_search', q: term, page: 1, wp_easycart_nonce: $f( 'ecpsv2_manu_combo' ).data( 'nonce' ) }, function( r ) {
				if ( my !== manu_seq ) { return; }
				var out = [];
				$.each( ( r && r.success && r.data && r.data.results ) ? r.data.results : [], function( i, m ) { if ( parseInt( m.id, 10 ) > 0 ) { out.push( { id: parseInt( m.id, 10 ), name: String( m.text ) } ); } } );
				/* keep brands learned this session ( created on save ) visible to exact-match checks */
				$.each( manu_cache, function( i, m ) { if ( m.learned && ! $.grep( out, function( o ) { return o.id === m.id; } ).length ) { out.push( m ); } } );
				manu_cache = out;
				cb( out );
			}, 'json' ).fail( function() { if ( my === manu_seq ) { cb( manu_cache ); } } );
		}, 250 );
	}
	function manu_set( id, name ) {
		id = parseInt( id, 10 ) || 0;
		if ( id && ! name ) { name = manu_name_for( id ); }
		if ( id && name && ! manu_name_for( id ) ) { manu_cache.push( { id: id, name: name, learned: true } ); } /* loaded brand: keep it resolvable for discard / exact checks */
		$f( 'ecpsv2_manu_id' ).val( id );
		$f( 'ecpsv2_manu_input' ).val( name || '' );
		manu_hint();
		manu_close();
	}
	function manu_hint() {
		var id = parseInt( val( 'ecpsv2_manu_id' ), 10 ) || 0, txt = val( 'ecpsv2_manu_input' ), $h = $f( 'ecpsv2_manu_hint' );
		$f( 'ecpsv2_manu_clear' ).prop( 'hidden', txt === '' );
		if ( txt === '' ) { $h.text( '' ); return; }
		if ( id ) { $h.text( L.manu_existing || 'Existing brand.' ); return; }
		var exact = $.grep( manu_list(), function( m ) { return m.name.toLowerCase() === txt.toLowerCase(); } );
		if ( exact.length ) { $f( 'ecpsv2_manu_id' ).val( exact[ 0 ].id ); $h.text( L.manu_existing || 'Existing brand.' ); return; }
		$h.text( ( L.manu_new || '“%s” will be created as a new brand when you save.' ).replace( '%s', txt ) );
	}
	function manu_open() {
		var raw = val( 'ecpsv2_manu_input' ), txt = raw.toLowerCase();
		manu_search( raw, function( list ) {
			if ( val( 'ecpsv2_manu_input' ) !== raw ) { return; } /* the field moved on */
			var $ul = $f( 'ecpsv2_manu_list' ).empty();
			var matches = $.grep( list, function( m ) { return txt === '' || m.name.toLowerCase().indexOf( txt ) !== -1; } ).slice( 0, 8 );
			$.each( matches, function( i, m ) {
				$( '<li role="option">' ).attr( 'data-id', m.id ).text( m.name ).appendTo( $ul );
			} );
			var exact = $.grep( list, function( m ) { return m.name.toLowerCase() === txt; } ).length;
			if ( txt !== '' && ! exact ) {
				$( '<li role="option" class="ecpsv2-combo-create">' ).attr( 'data-id', 0 ).text( ( L.manu_create || 'Create “%s”' ).replace( '%s', raw ) ).appendTo( $ul );
			}
			var open = $ul.children().length > 0;
			$ul.prop( 'hidden', ! open );
			$f( 'ecpsv2_manu_input' ).attr( 'aria-expanded', open ? 'true' : 'false' );
			manu_hint(); /* the exact-name check can only run once matches are in */
		} );
	}
	function manu_close() {
		$f( 'ecpsv2_manu_list' ).prop( 'hidden', true );
		$f( 'ecpsv2_manu_input' ).attr( 'aria-expanded', 'false' );
	}
	/* After a save creates a brand, remember it so the next open recognises it. */
	function manu_learn( id, name ) {
		id = parseInt( id, 10 ) || 0;
		if ( ! id || ! name ) { return; }
		if ( ! manu_name_for( id ) ) { manu_cache.push( { id: id, name: name, learned: true } ); }
		manu_set( id, name );
	}

	/* ------------------------------------------------------------------ */
	/* Option sets ( create ): chips in slot order + search-as-you-type    */
	/* ------------------------------------------------------------------ */
	/* Chips keep the .ecpsv2-opt-row class: option-set-slideout-v2.js counts them to
	 * announce which slot a newly created set will take. The whole card is absent when
	 * Settings › Admin › Quick add panel › Variant fields is off; every helper below
	 * tolerates that ( empty jQuery sets, no observer ). */

	function opt_source() {
		var out = [];
		$( '#ec_new_product_option1 option' ).each( function() {
			var v = parseInt( this.value, 10 );
			if ( v > 0 ) { out.push( { id: v, name: $( this ).text() } ); }
		} );
		return out;
	}
	function opt_rows() { return $( '#ecpsv2_opt_list .ecpsv2-opt-row' ); }
	function opt_ids() {
		var ids = opt_rows().map( function() { return String( $( this ).data( 'id' ) ); } ).get();
		while ( ids.length < 5 ) { ids.push( '0' ); }
		return ids.slice( 0, 5 );
	}
	function opt_choices_label( count ) {
		count = parseInt( count, 10 ) || 0;
		if ( count <= 0 ) { return ''; }
		return count === 1 ? ( L.opt_choice_one || '1 choice' ) : ( L.opt_choices || '%d choices' ).replace( '%d', count );
	}
	function opt_add( id, name, count ) {
		id = parseInt( id, 10 );
		if ( ! id || $( '#ecpsv2_opt_list .ecpsv2-opt-row[data-id="' + id + '"]' ).length ) { return; }
		if ( opt_rows().length >= opt_max() ) {
			if ( ! V.is_pro && typeof window.ecdv2_upsell === 'function' ) { window.ecdv2_upsell( { context: 'products', feature: 'variants' } ); }
			return;
		}
		count = parseInt( count, 10 ) || 0;
		var $chip = $( '<span class="ecpsv2-opt-row ecpsv2-opt-chip" role="listitem">' ).attr( { 'data-id': id, 'data-count': count, title: L.drag || 'Drag to reorder' } );
		$chip.append( '<span class="ecpsv2-opt-n"></span>' );
		$chip.append( $( '<span class="ecpsv2-opt-name">' ).text( name ) );
		$chip.append( $( '<span class="ecpsv2-opt-c">' ).text( opt_choices_label( count ) ).prop( 'hidden', count <= 0 ) );
		$chip.append( '<button type="button" class="ecpsv2-opt-rm" aria-label="' + esc( L.remove || 'Remove' ) + '">×</button>' );
		$f( 'ecpsv2_opt_list' ).append( $chip );
		if ( count <= 0 ) { opt_lookup_count( id, name ); }
		opt_refresh();
		refresh_dirty();
	}
	/* "Size × Colour · 6 combinations" from the chips; the count is skipped while any set's choices are unknown. */
	function opt_summary() {
		var names = [], combos = 1, unknown = false;
		opt_rows().each( function() {
			names.push( $( this ).find( '.ecpsv2-opt-name' ).text() );
			var c = parseInt( $( this ).attr( 'data-count' ), 10 ) || 0;
			if ( c > 0 ) { combos *= c; } else { unknown = true; }
		} );
		var $line = $f( 'ecpsv2_opt_summary_line' );
		if ( ! names.length ) { $line.prop( 'hidden', true ); return; }
		var txt = ( L.opt_summary || 'Variations: %s' ).replace( '%s', names.join( ' × ' ) );
		if ( ! unknown ) { txt += ' · ' + ( combos === 1 ? ( L.opt_combo_one || '1 combination' ) : ( L.opt_combos || '%d combinations' ).replace( '%d', combos ) ); }
		$f( 'ecpsv2_opt_summary_text' ).text( txt );
		$line.prop( 'hidden', false );
	}
	function opt_refresh() {
		opt_rows().each( function( i ) { $( this ).find( '.ecpsv2-opt-n' ).text( i + 1 ); } );
		var n = opt_rows().length, at_max = n >= opt_max();
		$f( 'ecpsv2_opt_empty' ).prop( 'hidden', n > 0 );
		$f( 'ecpsv2_opt_search' ).prop( 'disabled', at_max ).attr( 'placeholder', at_max ? opt_max_label() : ( L.opt_search || 'Search option sets…' ) );
		if ( at_max ) { opt_results_close(); }
		$f( 'ecpsv2_opt_more' ).prop( 'hidden', ! ( at_max && ! V.is_pro ) );
		opt_summary();
		refresh_opt_count();
	}

	/* Search ( ecv2_option_set_search, 30 per request ): results list under the input, click or Enter to add. */
	var opt_timer = null, opt_seq = 0;
	function opt_search( term, cb ) {
		var my = ++opt_seq, nonce = $f( 'ecpsv2_opt_search_wrap' ).data( 'nonce' );
		clearTimeout( opt_timer );
		opt_timer = setTimeout( function() {
			$.post( AJAX, { action: 'ecv2_option_set_search', q: term, page: 1, wp_easycart_nonce: nonce }, function( r ) {
				if ( my !== opt_seq ) { return; }
				var out = [];
				$.each( ( r && r.success && r.data && r.data.results ) ? r.data.results : [], function( i, o ) {
					if ( parseInt( o.id, 10 ) > 0 ) { out.push( { id: parseInt( o.id, 10 ), name: String( o.option_name || o.text ), count: parseInt( o.item_count, 10 ) || 0 } ); }
				} );
				cb( out );
			}, 'json' ).fail( function() { if ( my === opt_seq ) { cb( [] ); } } );
		}, 250 );
	}
	function opt_results_open() {
		var $in = $f( 'ecpsv2_opt_search' );
		if ( ! $in.length || $in.prop( 'disabled' ) ) { return; }
		var raw = val( 'ecpsv2_opt_search' ), $ul = $f( 'ecpsv2_opt_results' );
		$ul.empty().append( $( '<li class="ecpsv2-combo-note" aria-disabled="true">' ).text( L.searching || 'Searching…' ) ).prop( 'hidden', false );
		$in.attr( 'aria-expanded', 'true' );
		opt_search( raw, function( list ) {
			if ( val( 'ecpsv2_opt_search' ) !== raw || $ul.is( '[hidden]' ) ) { return; }
			var chosen = {};
			opt_rows().each( function() { chosen[ $( this ).data( 'id' ) ] = 1; } );
			$ul.empty();
			$.each( list, function( i, o ) {
				if ( chosen[ o.id ] ) { return; }
				var $li = $( '<li role="option">' ).attr( { 'data-id': o.id, 'data-count': o.count } );
				$li.append( $( '<span class="ecpsv2-opt-res-name">' ).text( o.name ) );
				if ( o.count > 0 ) { $li.append( $( '<span class="ecpsv2-opt-res-count">' ).text( opt_choices_label( o.count ) ) ); }
				$ul.append( $li );
			} );
			if ( ! $ul.children().length ) {
				$ul.append( $( '<li class="ecpsv2-combo-note" aria-disabled="true">' ).text( L.opt_no_match || 'No option sets match' ) );
			}
		} );
	}
	function opt_results_close() {
		$f( 'ecpsv2_opt_results' ).prop( 'hidden', true ).empty();
		$f( 'ecpsv2_opt_search' ).attr( 'aria-expanded', 'false' );
	}
	function opt_pick_result( $li ) {
		var id = parseInt( $li.data( 'id' ), 10 ) || 0;
		if ( ! id ) { return; }
		opt_add( id, $li.find( '.ecpsv2-opt-res-name' ).text(), $li.data( 'count' ) );
		$f( 'ecpsv2_opt_search' ).val( '' );
		opt_results_close();
		if ( opt_rows().length < opt_max() ) { $f( 'ecpsv2_opt_search' ).trigger( 'focus' ); }
	}
	/* A set adopted from the new-option-set slideout arrives without its choice count; look it up by name. */
	function opt_lookup_count( id, name ) {
		var my_id = parseInt( id, 10 ), nonce = $f( 'ecpsv2_opt_search_wrap' ).data( 'nonce' );
		if ( ! my_id || ! nonce ) { return; }
		$.post( AJAX, { action: 'ecv2_option_set_search', q: name, page: 1, wp_easycart_nonce: nonce }, function( r ) {
			var hit = $.grep( ( r && r.success && r.data && r.data.results ) ? r.data.results : [], function( o ) { return parseInt( o.id, 10 ) === my_id; } );
			if ( ! hit.length ) { return; }
			var c = parseInt( hit[ 0 ].item_count, 10 ) || 0, $chip = $( '#ecpsv2_opt_list .ecpsv2-opt-row[data-id="' + my_id + '"]' );
			if ( ! $chip.length || c <= 0 ) { return; }
			$chip.attr( 'data-count', c ).find( '.ecpsv2-opt-c' ).text( opt_choices_label( c ) ).prop( 'hidden', false );
			opt_summary();
		}, 'json' );
	}
	function opt_init_sortable() {
		var $l = $f( 'ecpsv2_opt_list' );
		if ( ! $l.length || ! $.fn.sortable ) { return; }
		$l.sortable( {
			items: '.ecpsv2-opt-chip',
			cancel: '.ecpsv2-opt-rm',
			tolerance: 'pointer',
			placeholder: 'ecpsv2-opt-chip ecpsv2-opt-placeholder',
			forcePlaceholderSize: true,
			update: function() { opt_refresh(); refresh_dirty(); }
		} );
	}
	/* The new-option-set slideout inserts its option into #ec_new_product_option1; adopt it as a chip. */
	function opt_watch_source() {
		var node = document.getElementById( 'ec_new_product_option1' );
		if ( ! node || ! window.MutationObserver ) { return; }
		var known = {};
		$.each( opt_source(), function( i, o ) { known[ o.id ] = 1; } );
		new MutationObserver( function() {
			$.each( opt_source(), function( i, o ) {
				if ( ! known[ o.id ] ) { known[ o.id ] = 1; if ( state.mode === 'create' ) { opt_add( o.id, o.name, 0 ); } }
			} );
			opt_refresh();
		} ).observe( node, { childList: true } );
	}

	/* ------------------------------------------------------------------ */
	/* Modifiers ( create, Pro ): chips + search beside the variations     */
	/* ------------------------------------------------------------------ */
	/* 6.0.3: a product can have option sets and modifiers together ( use_both_option_types ). The panel used to ask for
	 * one or the other and never saved the modifiers. Chips use .ecpsv2-mod-row, never .ecpsv2-opt-row ( which
	 * option-set-slideout-v2.js counts as variation slots ). Search: ecv2_option_set_search with kind=modifier. The
	 * group is printed only when modifiers are unlocked, so every helper tolerates an empty set. */

	function mod_rows() { return $( '#ecpsv2_mod_list .ecpsv2-mod-row' ); }
	function mod_ids() { return mod_rows().map( function() { return String( $( this ).data( 'id' ) ); } ).get(); }
	function mod_add( id, name, type_label ) {
		id = parseInt( id, 10 );
		if ( ! id || ! $f( 'ecpsv2_mod_list' ).length || $( '#ecpsv2_mod_list .ecpsv2-mod-row[data-id="' + id + '"]' ).length ) { return; }
		var $chip = $( '<span class="ecpsv2-mod-row ecpsv2-opt-chip" role="listitem">' ).attr( { 'data-id': id, title: L.drag || 'Drag to reorder' } );
		$chip.append( $( '<span class="ecpsv2-opt-name">' ).text( name ) );
		$chip.append( $( '<span class="ecpsv2-opt-c">' ).text( type_label || '' ).prop( 'hidden', ! type_label ) );
		$chip.append( '<button type="button" class="ecpsv2-opt-rm" aria-label="' + esc( L.remove || 'Remove' ) + '">×</button>' );
		$f( 'ecpsv2_mod_list' ).append( $chip );
		mod_refresh();
		refresh_dirty();
	}
	function mod_refresh() {
		var n = mod_rows().length;
		$f( 'ecpsv2_mod_empty' ).prop( 'hidden', n > 0 );
		$f( 'ecpsv2_mod_count' ).text( n <= 0 ? '' : ( n === 1 ? ( L.mod_one || '1 modifier' ) : ( L.mod_many || '%d modifiers' ).replace( '%d', n ) ) );
	}
	var mod_timer = null, mod_seq = 0;
	function mod_search( term, cb ) {
		var my = ++mod_seq, nonce = $f( 'ecpsv2_mod_search_wrap' ).data( 'nonce' );
		clearTimeout( mod_timer );
		mod_timer = setTimeout( function() {
			$.post( AJAX, { action: 'ecv2_option_set_search', kind: 'modifier', q: term, page: 1, wp_easycart_nonce: nonce }, function( r ) {
				if ( my !== mod_seq ) { return; }
				var out = [];
				$.each( ( r && r.success && r.data && r.data.results ) ? r.data.results : [], function( i, o ) {
					if ( parseInt( o.id, 10 ) > 0 ) { out.push( { id: parseInt( o.id, 10 ), name: String( o.option_name || o.text ), type: String( o.type_label || '' ) } ); }
				} );
				cb( out );
			}, 'json' ).fail( function() { if ( my === mod_seq ) { cb( [] ); } } );
		}, 250 );
	}
	function mod_results_open() {
		var $in = $f( 'ecpsv2_mod_search' );
		if ( ! $in.length ) { return; }
		var raw = val( 'ecpsv2_mod_search' ), $ul = $f( 'ecpsv2_mod_results' );
		$ul.empty().append( $( '<li class="ecpsv2-combo-note" aria-disabled="true">' ).text( L.searching || 'Searching…' ) ).prop( 'hidden', false );
		$in.attr( 'aria-expanded', 'true' );
		mod_search( raw, function( list ) {
			if ( val( 'ecpsv2_mod_search' ) !== raw || $ul.is( '[hidden]' ) ) { return; }
			var chosen = {};
			mod_rows().each( function() { chosen[ $( this ).data( 'id' ) ] = 1; } );
			$ul.empty();
			$.each( list, function( i, o ) {
				if ( chosen[ o.id ] ) { return; }
				var $li = $( '<li role="option">' ).attr( { 'data-id': o.id, 'data-type': o.type } );
				$li.append( $( '<span class="ecpsv2-opt-res-name">' ).text( o.name ) );
				if ( o.type ) { $li.append( $( '<span class="ecpsv2-opt-res-count">' ).text( o.type ) ); }
				$ul.append( $li );
			} );
			if ( ! $ul.children().length ) {
				$ul.append( $( '<li class="ecpsv2-combo-note" aria-disabled="true">' ).text( L.mod_no_match || 'No modifiers match' ) );
			}
		} );
	}
	function mod_results_close() {
		$f( 'ecpsv2_mod_results' ).prop( 'hidden', true ).empty();
		$f( 'ecpsv2_mod_search' ).attr( 'aria-expanded', 'false' );
	}
	function mod_pick_result( $li ) {
		var id = parseInt( $li.data( 'id' ), 10 ) || 0;
		if ( ! id ) { return; }
		mod_add( id, $li.find( '.ecpsv2-opt-res-name' ).text(), String( $li.attr( 'data-type' ) || '' ) );
		$f( 'ecpsv2_mod_search' ).val( '' );
		mod_results_close();
		$f( 'ecpsv2_mod_search' ).trigger( 'focus' );
	}
	function mod_init_sortable() {
		var $l = $f( 'ecpsv2_mod_list' );
		if ( ! $l.length || ! $.fn.sortable ) { return; }
		$l.sortable( {
			items: '.ecpsv2-mod-row',
			cancel: '.ecpsv2-opt-rm',
			tolerance: 'pointer',
			placeholder: 'ecpsv2-opt-chip ecpsv2-opt-placeholder',
			forcePlaceholderSize: true,
			update: function() { refresh_dirty(); }
		} );
	}

	/* ------------------------------------------------------------------ */
	/* PRO managers                                                        */
	/* ------------------------------------------------------------------ */

	window.ecpsv2_open_manager = function( which, el ) {
		if ( ! state.product_id ) { return false; }
		state.manager_open = true;
		if ( which === 'volume'   && typeof window.ecv2_open_volume_from_badge === 'function' ) { window.ecv2_open_volume_from_badge( el ); }
		if ( which === 'b2b'      && typeof window.ecv2_open_b2b_from_badge === 'function' )    { window.ecv2_open_b2b_from_badge( el ); }
		if ( which === 'advanced' && typeof window.ecv2_open_advanced_pricing === 'function' )  { window.ecv2_open_advanced_pricing( el ); }
		if ( which === 'images'   && typeof window.ecv2_open_image_manager === 'function' )     { window.ecv2_open_image_manager( state.product_id, $( el ).data( 'nonce' ) ); }
		if ( which === 'variants' && typeof window.ecv2_open_variant_popup === 'function' )     { window.ecv2_open_variant_popup( state.product_id ); }
		return false;
	};

	/* When a manager modal closes, pull a fresh summary so the chips are never stale. */
	function watch_managers() {
		var ids = [ 'ecv2-variant-popup', 'ecv2-image-manager-modal', 'ecv2-volume-pricing-modal', 'ecv2-b2b-pricing-modal', 'ecv2-advanced-pricing-slideout' ];
		if ( ! window.MutationObserver ) { return; }
		var obs = new MutationObserver( function() {
			if ( ! state.manager_open ) { return; }
			var any_open = false;
			$.each( ids, function( i, id ) { if ( $( '#' + id ).is( ':visible' ) ) { any_open = true; } } );
			if ( ! any_open ) { state.manager_open = false; refetch_pro_summary(); }
		} );
		$.each( ids, function( i, id ) {
			var n = document.getElementById( id );
			if ( n ) { obs.observe( n, { attributes: true, attributeFilter: [ 'style', 'class' ] } ); }
		} );
	}

	/* Volume/B2B managers call this on save; mirror the count into our chips too. */
	function hook_count_refresh() {
		var orig = window.ecv2_refresh_price_cell_count;
		window.ecv2_refresh_price_cell_count = function( product_id, field, count ) {
			if ( typeof orig === 'function' ) { orig.apply( this, arguments ); }
			if ( parseInt( product_id, 10 ) !== state.product_id ) { return; }
			if ( field === 'tier_count' )      { chip( 'ecpsv2_chip_volume', parseInt( count, 10 ) || 0, L.chip_volume_n || '%d volume tiers', L.chip_volume || '+ Volume tiers' ); }
			if ( field === 'roleprice_count' ) { chip( 'ecpsv2_chip_b2b', parseInt( count, 10 ) || 0, L.chip_b2b_n || '%d B2B roles', L.chip_b2b || '+ B2B pricing' ); }
		};
	}

	/* ------------------------------------------------------------------ */
	/* Validate + save                                                     */
	/* ------------------------------------------------------------------ */

	function mark( id, err_id, bad, msg ) {
		$f( id ).toggleClass( 'is-invalid', bad ).closest( '.ecpsv2-money' ).toggleClass( 'is-invalid', bad );
		var $e = $f( err_id ).prop( 'hidden', ! bad );
		if ( bad && msg ) { $e.text( msg ); }
	}

	function validate() {
		var ok = true, d = collect();
		if ( d.title === '' ) { mark( 'ecpsv2_title_input', 'ecpsv2_title_err', true ); ok = false; } else { mark( 'ecpsv2_title_input', 'ecpsv2_title_err', false ); }
		if ( state.mode === 'create' && d.model_number === '' ) { d.model_number = slugify( d.title ); $f( 'ecpsv2_sku' ).val( d.model_number ); }
		if ( d.model_number === '' ) { mark( 'ecpsv2_sku', 'ecpsv2_sku_err', true, L.sku_required || 'A SKU is required.' ); ok = false; } else { mark( 'ecpsv2_sku', 'ecpsv2_sku_err', false ); }
		var p = parseFloat( d.price );
		if ( d.price === '' || isNaN( p ) || p < 0 ) { mark( 'ecpsv2_price', 'ecpsv2_price_err', true ); ok = false; } else { mark( 'ecpsv2_price', 'ecpsv2_price_err', false ); }
		if ( ! ok ) { $( '.is-invalid' ).first().trigger( 'focus' ); }
		return ok ? d : null;
	}

	window.ecpsv2_save = function( next ) {
		if ( state.saving ) { return false; }
		var d = validate();
		if ( ! d ) { return false; }
		state.saving = true; loader( true );
		var nonce = val( 'wp_easycart_product_quick_edit_nonce' );

		if ( state.mode === 'create' ) {
			var payload = {
				action: 'ec_admin_ajax_save_new_quick_product',
				wp_easycart_nonce: nonce,
				ec_new_product_status: d.activate_in_store,
				ec_new_product_featured: d.show_on_startup,
				ec_new_product_type: d.product_type,
				ec_new_product_title: d.title,
				ec_new_product_sku: d.model_number,
				ec_new_product_manufacturer: d.manufacturer_id,
				ec_new_product_manufacturer_name: d.manufacturer_name,
				ec_new_product_price: d.price,
				ec_new_product_list_price: d.list_price,
				ec_new_product_image: d.image1,
				ec_new_product_option_type: d.option_type,
				option1: d.options[ 0 ], option2: d.options[ 1 ], option3: d.options[ 2 ], option4: d.options[ 3 ], option5: d.options[ 4 ],
				ec_new_product_modifiers: d.modifiers.join( ',' ),
				ec_new_product_is_taxable: d.is_taxable,
				ec_new_product_stock_option: d.stock_option,
				ec_new_product_stock_quantity: d.stock_quantity,
				ec_new_product_categories: d.categories.join( ',' )
			};
			/* 6.0.4: only a switch the merchant could see is posted. Without it the server makes a classic product shippable
			 * ( 0.1 weight, 1 × 1 × 1 ) and every other type not; the hidden switch posted 0 for every product. */
			if ( ship_shown() ) {
				$.extend( payload, {
					ec_new_product_is_shippable: d.is_shippable,
					ec_new_product_weight: d.weight, ec_new_product_length: d.length, ec_new_product_width: d.width, ec_new_product_height: d.height
				} );
			}
			$.post( AJAX, payload, function( data ) {
				var r; try { r = JSON.parse( data ); } catch ( err ) { r = { error: 'parse' }; }
				state.saving = false; loader( false );
				if ( r.error ) {
					if ( r.error === 'model-number-error' ) { mark( 'ecpsv2_sku', 'ecpsv2_sku_err', true, L.sku_duplicate || 'That SKU is already in use — choose another.' ); $f( 'ecpsv2_sku' ).trigger( 'focus' ); }
					else { toast( L.error || 'An error occurred. Please try again.', 'error' ); }
					return;
				}
				if ( r.manufacturer_id && d.manufacturer_name ) { manu_learn( r.manufacturer_id, d.manufacturer_name ); }
				if ( next === 'edit' ) { window.location.href = full_editor_url( r.product_id ); return; }
				if ( next === 'another' ) {
					toast( ( d.activate_in_store ? ( L.created_named || '“%s” created.' ) : ( L.created_draft || '“%s” saved as a draft.' ) ).replace( '%s', d.title ) );
					reset_fields(); refresh_all(); $f( 'ecpsv2_title_input' ).trigger( 'focus' );
					return;
				}
				ecpsv2_close( true );
				window.location.reload();
			} ).fail( function() { state.saving = false; loader( false ); toast( L.network || 'Network error. Please try again.', 'error' ); } );
			return false;
		}

		// Edit.
		var upd = {
			action: 'ec_admin_ajax_product_quick_update',
			wp_easycart_nonce: nonce,
			product_id: state.product_id,
			activate_in_store: d.activate_in_store, show_on_startup: d.show_on_startup,
			title: d.title, model_number: d.model_number, manufacturer_id: d.manufacturer_id, manufacturer_name: d.manufacturer_name,
			price: d.price, list_price: d.list_price, image1: d.image1, sort_position: d.sort_position,
			stock_option: d.stock_option, stock_quantity: d.stock_quantity,
			is_shippable: d.is_shippable, weight: d.weight, length: d.length, width: d.width, height: d.height,
			is_taxable: d.is_taxable
		};
		$.post( AJAX, upd, function( data ) {
			var r; try { r = JSON.parse( data ); } catch ( err ) { r = null; }
			if ( ! r || ! r.product_id ) { state.saving = false; loader( false ); toast( L.error || 'An error occurred. Please try again.', 'error' ); return; }
			if ( r.error === 'model-number-error' ) { state.saving = false; loader( false ); mark( 'ecpsv2_sku', 'ecpsv2_sku_err', true, L.sku_duplicate || 'That SKU is already in use — choose another.' ); return; }
			if ( r.manufacturer_id && d.manufacturer_name ) { manu_learn( r.manufacturer_id, d.manufacturer_name ); }
			if ( next === 'edit' ) { window.location.href = full_editor_url( r.product_id ); return; }
			refresh_row( r.product_id, function( replaced ) {
				state.saving = false; loader( false );
				state.snapshot = serialize(); refresh_dirty();
				toast( L.saved || 'Product saved.' );
				ecpsv2_close( true );
				if ( ! replaced ) { window.location.reload(); }
			} );
		} ).fail( function() { state.saving = false; loader( false ); toast( L.network || 'Network error. Please try again.', 'error' ); } );
		return false;
	};

	/* Re-render the list row server-side so every badge/toggle matches what was saved. */
	function refresh_row( product_id, done ) {
		var $row = $( 'tr.ecv2-row[data-id="' + product_id + '"]' );
		if ( ! $row.length ) { done( false ); return; }
		$.post( AJAX, { action: 'ec_admin_ajax_ecv2_product_row', product_id: product_id, wp_easycart_nonce: val( 'wp_easycart_product_quick_edit_nonce' ) }, function( html ) {
			html = $.trim( html || '' );
			if ( html.indexOf( '<tr' ) === 0 ) {
				var $new = $( html );
				$row.replaceWith( $new );
				$new.addClass( 'ecpsv2-row-flash' );
				setTimeout( function() { $new.removeClass( 'ecpsv2-row-flash' ); }, 1200 );
				done( true );
			} else { done( false ); }
		} ).fail( function() { done( false ); } );
	}

	/* ------------------------------------------------------------------ */
	/* Wiring                                                              */
	/* ------------------------------------------------------------------ */

	$( function() {
		if ( ! $box().length ) { return; }
		L = $.extend( {}, tpl_lang(), V.lang || {} ); /* the template's JSON block is certainly parsed by now */

		// The panel must be a direct child of <body>; if the inline mover ran before jQuery
		// was ready ( or the shell re-parented it ), it ends up in the page flow and squeezes
		// the content beside it. Move it now and pin it.
		if ( ! $box().parent().is( 'body' ) ) { $box().appendTo( document.body ); }

		// Legacy entry points route here.
		window.wp_easycart_open_product_quick_edit = function( id ) { return ecpsv2_open_edit( id ); };
		if ( typeof window.wp_easycart_admin_open_slideout === 'function' && ! window.ecpsv2_legacy_open_slideout ) {
			window.ecpsv2_legacy_open_slideout = window.wp_easycart_admin_open_slideout;
			window.wp_easycart_admin_open_slideout = function( id ) {
				if ( id === 'new_product_box' ) { return ecpsv2_open_create(); }
				return window.ecpsv2_legacy_open_slideout( id );
			};
		}

		var $b = $box();

		$b.on( 'input', '#ecpsv2_title_input', function() {
			if ( state.mode === 'create' && ! state.sku_touched ) { $f( 'ecpsv2_sku' ).val( slugify( this.value ) ); }
			mark( 'ecpsv2_title_input', 'ecpsv2_title_err', false );
			refresh_header(); refresh_sku_hint(); refresh_dirty();
		} );
		$b.on( 'input', '#ecpsv2_sku', function() {
			state.sku_touched = ( this.value !== '' );
			this.value = this.value.replace( /[^A-Za-z0-9\-]/g, '-' );
			mark( 'ecpsv2_sku', 'ecpsv2_sku_err', false );
			refresh_sku_hint(); refresh_dirty();
		} );
		$b.on( 'input', '#ecpsv2_price, #ecpsv2_list_price', function() {
			mark( 'ecpsv2_price', 'ecpsv2_price_err', false );
			refresh_discount(); refresh_dirty();
			$f( 'ecpsv2_price_cell' ).attr( { 'data-price': val( 'ecpsv2_price' ), 'data-list-price': val( 'ecpsv2_list_price' ) } );
		} );
		$b.on( 'change', '#ecpsv2_stock', function() {
			var $o = $( this ).find( 'option:selected' );
			if ( $o.data( 'pro' ) && ! V.variants_pro ) {
				$( this ).val( state.snapshot ? JSON.parse( state.snapshot ).stock_option : '0' );
				if ( typeof window.ecdv2_upsell === 'function' ) { window.ecdv2_upsell( { context: 'products', feature: 'variants' } ); }
			}
			refresh_stock(); refresh_dirty();
		} );
		$b.on( 'change', '#ecpsv2_ship', function() { state.ship_touched = true; refresh_shipping(); refresh_dirty(); } );
		$b.on( 'change', '#ecpsv2_type', function() {
			var $o = $( this ).find( 'option:selected' );
			if ( $o.data( 'pro' ) && ! V.is_pro ) {
				$( this ).val( '0' );
				if ( typeof window.ecdv2_upsell === 'function' ) { window.ecdv2_upsell( { context: 'products' } ); }
			}
			if ( ! state.ship_touched ) { $f( 'ecpsv2_ship' ).prop( 'checked', ship_default() ); } /* 6.0.4: back on for a classic product */
			refresh_type_hint(); refresh_shipping();
		} );
		$b.on( 'click', '#ecpsv2_opt_list .ecpsv2-opt-rm', function() { $( this ).closest( '.ecpsv2-opt-row' ).remove(); opt_refresh(); refresh_dirty(); } );

		// 6.0.3: Live / Draft ( a radio group: click, or the arrow keys between the two ).
		$b.on( 'click', '#ecpsv2_publish .ecpsv2-publish-opt', function() {
			$f( 'ecpsv2_status' ).prop( 'checked', $( this ).attr( 'data-live' ) === '1' ).trigger( 'change' );
			refresh_publish();
		} );
		$b.on( 'keydown', '#ecpsv2_publish .ecpsv2-publish-opt', function( e ) {
			if ( [ 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown' ].indexOf( e.key ) === -1 ) { return; }
			e.preventDefault();
			var $other = $( '#ecpsv2_publish .ecpsv2-publish-opt' ).not( this ).first();
			$other.trigger( 'click' ).trigger( 'focus' );
		} );

		// 6.0.3: modifiers ( Pro ), the same combobox contract as the option sets.
		$b.on( 'click', '#ecpsv2_mod_list .ecpsv2-opt-rm', function() { $( this ).closest( '.ecpsv2-mod-row' ).remove(); mod_refresh(); refresh_dirty(); } );
		$b.on( 'focus input', '#ecpsv2_mod_search', function() { mod_results_open(); } );
		$b.on( 'mousedown', '#ecpsv2_mod_results li[data-id]', function( e ) { e.preventDefault(); mod_pick_result( $( this ) ); } );
		$b.on( 'keydown', '#ecpsv2_mod_search', function( e ) {
			var $ul = $f( 'ecpsv2_mod_results' ), $items = $ul.find( 'li[data-id]' ), $act = $items.filter( '.is-active' );
			if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
				e.preventDefault();
				if ( $ul.is( '[hidden]' ) ) { mod_results_open(); return; }
				var i = $items.index( $act );
				i = e.key === 'ArrowDown' ? Math.min( i + 1, $items.length - 1 ) : Math.max( i - 1, 0 );
				$items.removeClass( 'is-active' ).eq( i ).addClass( 'is-active' );
			} else if ( e.key === 'Enter' ) {
				e.preventDefault();
				if ( $act.length ) { mod_pick_result( $act ); }
				else if ( $items.length === 1 ) { mod_pick_result( $items.first() ); }
			} else if ( e.key === 'Escape' && ! $ul.is( '[hidden]' ) ) {
				e.stopPropagation(); mod_results_close();
			}
		} );
		$b.on( 'blur', '#ecpsv2_mod_search', function() { setTimeout( mod_results_close, 120 ); } );
		// A modifier made from "+ Create a new modifier" joins the list ( variation sets arrive through #ec_new_product_option1 ).
		$( document ).on( 'ecosv2:created', function( e, r ) {
			if ( ! r || ! r.option_id || state.mode !== 'create' || ! $b.is( ':visible' ) ) { return; }
			if ( r.option_type === 'basic-combo' || r.option_type === 'basic-swatch' ) { return; }
			mod_add( r.option_id, r.option_name, '' );
		} );

		// Option-set search: same combobox contract as the brand picker.
		$b.on( 'focus input', '#ecpsv2_opt_search', function() { opt_results_open(); } );
		$b.on( 'mousedown', '#ecpsv2_opt_results li[data-id]', function( e ) { e.preventDefault(); opt_pick_result( $( this ) ); } );
		$b.on( 'keydown', '#ecpsv2_opt_search', function( e ) {
			var $ul = $f( 'ecpsv2_opt_results' ), $items = $ul.find( 'li[data-id]' ), $act = $items.filter( '.is-active' );
			if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
				e.preventDefault();
				if ( $ul.is( '[hidden]' ) ) { opt_results_open(); return; }
				var i = $items.index( $act );
				i = e.key === 'ArrowDown' ? Math.min( i + 1, $items.length - 1 ) : Math.max( i - 1, 0 );
				$items.removeClass( 'is-active' ).eq( i ).addClass( 'is-active' );
			} else if ( e.key === 'Enter' ) {
				e.preventDefault();
				if ( $act.length ) { opt_pick_result( $act ); }
				else if ( $items.length === 1 ) { opt_pick_result( $items.first() ); }
			} else if ( e.key === 'Escape' && ! $ul.is( '[hidden]' ) ) {
				e.stopPropagation(); opt_results_close();
			}
		} );
		$b.on( 'blur', '#ecpsv2_opt_search', function() { setTimeout( opt_results_close, 120 ); } );

		// Manufacturer combobox.
		$b.on( 'focus input', '#ecpsv2_manu_input', function() { $f( 'ecpsv2_manu_id' ).val( '0' ); manu_hint(); manu_open(); refresh_dirty(); } );
		$b.on( 'mousedown', '#ecpsv2_manu_list li', function( e ) {
			e.preventDefault();
			var id = parseInt( $( this ).data( 'id' ), 10 ) || 0;
			manu_set( id, id ? $( this ).text() : val( 'ecpsv2_manu_input' ) );
			refresh_dirty();
		} );
		$b.on( 'keydown', '#ecpsv2_manu_input', function( e ) {
			var $ul = $f( 'ecpsv2_manu_list' ), $act = $ul.find( '.is-active' );
			if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
				e.preventDefault();
				if ( $ul.is( '[hidden]' ) ) { manu_open(); return; }
				var $items = $ul.children(), i = $items.index( $act );
				i = e.key === 'ArrowDown' ? Math.min( i + 1, $items.length - 1 ) : Math.max( i - 1, 0 );
				$items.removeClass( 'is-active' ).eq( i ).addClass( 'is-active' );
			} else if ( e.key === 'Enter' ) {
				if ( $act.length ) { e.preventDefault(); $act.trigger( 'mousedown' ); }
				else if ( ! $ul.is( '[hidden]' ) ) { e.preventDefault(); manu_close(); }
			} else if ( e.key === 'Escape' && ! $ul.is( '[hidden]' ) ) {
				e.stopPropagation(); manu_close();
			}
		} );
		$b.on( 'blur', '#ecpsv2_manu_input', function() { setTimeout( manu_close, 120 ); } );

		// Categories ( create, 6.0.4 ).
		$b.on( 'input', '#ecpsv2_cat_input', cat_open );
		$b.on( 'mousedown', '#ecpsv2_cat_list li[data-id]', function( e ) {
			e.preventDefault();
			cat_add( $( this ).data( 'id' ), $( this ).text() );
			$f( 'ecpsv2_cat_input' ).val( '' );
			cat_close();
			refresh_dirty();
		} );
		$b.on( 'keydown', '#ecpsv2_cat_input', function( e ) {
			var $ul = $f( 'ecpsv2_cat_list' ), $act = $ul.find( '.is-active' );
			if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
				e.preventDefault();
				var $items = $ul.children( '[data-id]' ), i = $items.index( $act );
				i = e.key === 'ArrowDown' ? Math.min( i + 1, $items.length - 1 ) : Math.max( i - 1, 0 );
				$items.removeClass( 'is-active' ).eq( i ).addClass( 'is-active' );
			} else if ( e.key === 'Enter' ) {
				e.preventDefault();
				( $act.length ? $act : $ul.children( '[data-id]' ).first() ).trigger( 'mousedown' );
			} else if ( e.key === 'Escape' && ! $ul.is( '[hidden]' ) ) {
				e.stopPropagation(); cat_close();
			}
		} );
		$b.on( 'blur', '#ecpsv2_cat_input', function() { setTimeout( cat_close, 120 ); } );
		$b.on( 'click', '.ecpsv2-cat-x', function() { $( this ).closest( '.ecpsv2-cat-chip' ).remove(); refresh_dirty(); $f( 'ecpsv2_cat_input' ).trigger( 'focus' ); } );
		$b.on( 'click', '#ecpsv2_manu_clear', function() { manu_set( 0, '' ); refresh_dirty(); $f( 'ecpsv2_manu_input' ).trigger( 'focus' ); } );

		opt_init_sortable();
		opt_watch_source();
		opt_refresh();
		mod_init_sortable();
		mod_refresh();
		refresh_publish();
		$b.on( 'change input', 'input, select', function() { refresh_dirty(); } );

		$b.on( 'click', '#ecpsv2_manage_variants', function( e ) { e.preventDefault(); ecpsv2_open_manager( 'variants', this ); } );

		// Overlay click + Escape close ( Escape yields to an open manager modal ).
		$b.on( 'mousedown', function( e ) { if ( e.target === this ) { ecpsv2_close(); } } );
		$( document ).on( 'keydown', function( e ) {
			if ( e.key !== 'Escape' || ! $b.is( ':visible' ) || state.manager_open ) { return; }
			if ( $( '#ec_admin_upsell_popup' ).is( ':visible' ) || $( '#ecosv2_box' ).is( ':visible' ) ) { return; }
			ecpsv2_close();
		} );
		// Ctrl/Cmd+Enter saves.
		$b.on( 'keydown', function( e ) {
			if ( ( e.ctrlKey || e.metaKey ) && e.key === 'Enter' ) { e.preventDefault(); ecpsv2_save( 'close' ); }
		} );

		hook_count_refresh();
		watch_managers();
	} );

} )( jQuery );