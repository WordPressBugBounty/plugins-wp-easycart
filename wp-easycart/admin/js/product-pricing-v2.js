/**
 * The product editor's Price card ( 6.0.9, the Pricing plan, PR 1 ): window.wpecPricing.
 *
 * Reads the Price card's settings ( #ecpp_data, wp_easycart_admin_product_pricing::config() ) and the editor's own fields, and
 * draws: what the numbers say ( on sale, % off, what it saves; profit and margin from the cost, on the price without its VAT where
 * the store's prices include it ), Put it on sale ( it only fills in the price and the compare-at price, so Save, Discard and the
 * lowest price of the last 30 days work as before ), what else changes the price, and How shoppers see it: a store card, the
 * product page and a cart line, in the store's own money format and words. Nothing here saves; the fields keep their ids and
 * their save sections.
 *
 * @since 6.0.9
 */
( function( $ ) {
	'use strict';

	var cfg = null;
	var T = {};
	var W = {};
	var view = 'card';
	var picture = '';
	var saved = { price: 0, list: 0 };
	var timer = null;

	function el( id ) {
		return document.getElementById( id );
	}

	function val( id ) {
		var node = el( id );
		return node ? String( $( node ).val() || '' ) : '';
	}

	function num( id ) {
		var n = parseFloat( val( id ).replace( ',', '.' ) );
		return isNaN( n ) ? 0 : n;
	}

	function on( id, fallback ) {
		var node = el( id );
		if ( ! node ) {
			return !! fallback;
		}
		if ( 'checkbox' === node.type ) {
			return node.checked;
		}
		var raw = String( $( node ).val() || '' );
		return '' !== raw && '0' !== raw;
	}

	function esc( raw ) {
		return $( '<span/>' ).text( null === raw || undefined === raw ? '' : String( raw ) ).html();
	}

	function money( n ) {
		if ( window.ecdv2 && 'function' === typeof window.ecdv2.money ) {
			return window.ecdv2.money( n );
		}
		return '$' + Number( n || 0 ).toFixed( 2 );
	}

	/* sprintf's %s, %d, %1$s … and %% ( the words come from __() ). */
	function fill( text, args ) {
		var i = 0;
		return String( text || '' ).replace( /%(\d+\$)?([sd%])/g, function( all, pos, kind ) {
			if ( '%' === kind ) {
				return '%';
			}
			var at = pos ? parseInt( pos, 10 ) - 1 : i++;
			return ( undefined === args[ at ] ) ? '' : String( args[ at ] );
		} );
	}

	function decimals() {
		var d = cfg ? parseInt( cfg.decimals, 10 ) : 2;
		return ( isNaN( d ) || d < 0 ) ? 2 : d;
	}

	function round( n ) {
		var f = Math.pow( 10, decimals() );
		return Math.round( n * f + ( n >= 0 ? 1e-7 : -1e-7 ) ) / f;
	}

	/* A number for a box ( a number input reads a dot ). */
	function box( n ) {
		return round( n ).toFixed( decimals() );
	}

	function pct_text( n ) {
		var r = Math.round( n * 10 ) / 10;
		return ( Math.abs( r - Math.round( r ) ) < 0.05 ) ? String( Math.round( r ) ) : String( r );
	}

	/* ---------------------------------------------------------------- The numbers */

	/* The tax rate checkout charges on this price, where the store's prices include it ( the Tax section's own fields ), else 0. */
	function vat() {
		var v = cfg && cfg.vat ? cfg.vat : {};
		if ( ! v.included || ! on( 'vat_rate', v.charges ) ) {
			return { on: false, rate: 0, name: v.name || 'VAT' };
		}
		var key = el( 'tax_class' ) ? val( 'tax_class' ) : ( v['class'] || '' );
		var rates = v.rates || {};
		var rate = ( undefined !== rates[ key ] && null !== rates[ key ] ) ? parseFloat( rates[ key ] ) : ( ( undefined !== rates[''] && null !== rates[''] ) ? parseFloat( rates[''] ) : 0 );
		return { on: rate > 0, rate: rate > 0 ? rate : 0, name: v.name || 'VAT' };
	}

	/* What the price and the compare-at price say, as a store card works it out ( wp_easycart_card_savings() ). */
	function numbers() {
		var price = num( 'price' );
		var list = num( 'list_price' );
		var cost = num( 'product_cost' );
		var out = {
			price: price,
			list: list,
			cost: cost,
			reduced: price >= 0 && list > 0 && list - price >= 0.005,
			never: list > 0 && price > 0 && list - price < 0.005,
			percent: 0,
			saves: 0,
			vat: vat(),
			net: price,
			profit: null,
			margin: null
		};
		if ( out.reduced ) {
			var p = Math.round( 100 - ( price / list ) * 100 );
			out.percent = price > 0 ? Math.min( 99, Math.max( 1, p ) ) : 100;
			out.saves = round( list - price );
		}
		if ( out.vat.on ) {
			out.net = price / ( 1 + out.vat.rate / 100 );
		}
		if ( cost > 0 && price > 0 ) {
			out.profit = out.net - cost;
			out.margin = out.net > 0 ? ( out.profit / out.net ) * 100 : null;
		}
		return out;
	}

	/* ---------------------------------------------------------------- What the numbers say */

	function paint_says( n ) {
		var html = [];
		if ( n.reduced ) {
			html.push( '<span class="ecpp-chip is-sale">' + esc( fill( T.on_sale, [ n.percent, money( n.saves ) ] ) ) + '</span>' );
		} else if ( n.never ) {
			html.push( '<span class="ecpp-chip is-warn"><span class="ecpp-chip-mark" aria-hidden="true">!</span>' + esc( T.never_shows ) + '</span>' );
		}
		if ( null !== n.profit ) {
			var tip = T.margin_how + ( n.vat.on ? ' ' + fill( T.margin_vat, [ n.vat.name, pct_text( n.vat.rate ), money( n.net ) ] ) : '' );
			var words = fill( n.profit >= 0 ? T.profit : T.loss, [ money( Math.abs( n.profit ) ), null === n.margin ? '0' : pct_text( n.margin ) ] );
			html.push( '<span class="ecpp-chip ' + ( n.profit >= 0 ? 'is-ok' : 'is-warn' ) + '">' + esc( words ) + '<button type="button" class="ecdv2-tip ecpp-chip-tip" data-ecdv2-tip="' + esc( tip ) + '"><span class="screen-reader-text">' + esc( T.about_margin ) + '</span><span aria-hidden="true">i</span></button></span>' );
		} else if ( n.price > 0 ) {
			html.push( '<button type="button" class="ecpp-chip is-quiet" data-ecpp-focus="product_cost">' + esc( T.add_cost ) + '</button>' );
		}
		$( '#ecpp_says' ).html( html.join( '' ) );
	}

	/* ---------------------------------------------------------------- Put it on sale */

	function locked() {
		var price = el( 'price' );
		var list = el( 'list_price' );
		return ! price || ! list || price.disabled || list.disabled;
	}

	function paint_sale( n ) {
		var $sale = $( '#ecpp_sale' );
		if ( ! $sale.length ) {
			return;
		}
		if ( locked() ) {
			$sale.prop( 'hidden', true );
			return;
		}
		$sale.prop( 'hidden', false );
		var base = n.reduced ? n.list : n.price;
		var back = off_price( n );
		$sale.find( '[data-ecpp-pick]' ).each( function() {
			var pct = parseFloat( this.getAttribute( 'data-ecpp-pick' ) );
			var pressed = n.reduced && Math.abs( round( n.list * ( 100 - pct ) / 100 ) - n.price ) < 0.005;
			this.setAttribute( 'aria-pressed', pressed ? 'true' : 'false' );
			this.disabled = ! ( base > 0 );
			/* A pressed chip takes its sale off again ( Matt: as easy to undo as to put on ). */
			this.setAttribute( 'aria-label', pressed ? fill( T.pick_off, [ pct, money( back ) ] ) : fill( n.reduced ? T.pick_again : T.pick_label, [ pct ] ) );
			if ( pressed ) {
				this.setAttribute( 'title', fill( T.pick_off_tip, [ money( back ) ] ) );
			} else {
				this.removeAttribute( 'title' );
			}
		} );
		$( '#ecpp_other_btn' ).prop( 'disabled', ! ( base > 0 ) );
		$( '#ecpp_end' ).prop( 'hidden', ! ( n.list > 0 && ( n.reduced || n.never ) ) );
	}

	/* The boxes change as typing would: the editor's own handlers mark the section unsaved and redraw what follows them. */
	function set_box( id, value ) {
		var node = el( id );
		if ( ! node ) {
			return;
		}
		$( node ).val( value );
		$( node ).trigger( 'input' ).trigger( 'change' );
	}

	function say( text ) {
		var node = el( 'ecpp_sale_said' );
		if ( node ) {
			node.textContent = '';
			setTimeout( function() {
				node.textContent = text;
			}, 30 );
		}
		if ( window.ecdv2 && 'function' === typeof window.ecdv2.toast ) {
			window.ecdv2.toast( text, 'success' );
		}
	}

	/* What the boxes held before the first pick of this visit, so taking the sale off puts them back exactly ( an earlier sale
	 * included ). It holds while the boxes still show what the last pick put in them; typing in them starts a new "before". */
	var before = null;

	function ours() {
		if ( ! before || ! before.made ) {
			return false;
		}
		return Math.abs( num( 'price' ) - before.made.price ) < 0.005 && Math.abs( num( 'list_price' ) - before.made.list ) < 0.005;
	}

	/* The price a sale goes back to: the price before the pick, else the compare-at price. */
	function off_price( n ) {
		if ( ours() ) {
			return parseFloat( String( before.price ).replace( ',', '.' ) ) || 0;
		}
		return n.reduced ? n.list : n.price;
	}

	function put_on_sale( pct ) {
		if ( locked() ) {
			return;
		}
		var n = numbers();
		var base = n.reduced ? n.list : n.price;
		if ( ! ( base > 0 ) || ! ( pct > 0 ) || pct >= 100 ) {
			return;
		}
		if ( ! ours() ) {
			before = { price: val( 'price' ), list: val( 'list_price' ) };
		}
		var price = round( base * ( 100 - pct ) / 100 );
		set_box( 'list_price', box( base ) );
		set_box( 'price', box( price ) );
		before.made = { price: price, list: round( base ) };
		say( fill( T.sale_done, [ pct_text( pct ), money( price ) ] ) );
	}

	/* A pressed chip again: the boxes go back to what they held before the pick, else the sale ends. */
	function take_off_sale( btn ) {
		if ( locked() ) {
			return;
		}
		if ( ! ours() ) {
			end_sale( true );
		} else {
			var was = before;
			before = null;
			set_box( 'price', was.price );
			set_box( 'list_price', was.list );
			say( fill( T.sale_undone, [ money( num( 'price' ) ) ] ) );
		}
		if ( btn ) {
			btn.focus();
		}
	}

	function end_sale( keep_focus ) {
		if ( locked() ) {
			return;
		}
		var n = numbers();
		var price = n.reduced ? n.list : n.price;
		before = null;
		set_box( 'price', box( price ) );
		set_box( 'list_price', box( 0 ) );
		say( fill( T.sale_ended, [ money( price ) ] ) );
		if ( true !== keep_focus ) {
			$( '#price' ).trigger( 'focus' );
		}
	}

	function other( open ) {
		var $btn = $( '#ecpp_other_btn' );
		var $box = $( '#ecpp_other' );
		$box.prop( 'hidden', ! open );
		$btn.attr( 'aria-expanded', open ? 'true' : 'false' );
		$( '#ecpp_other_pct' ).removeAttr( 'aria-invalid' );
		if ( open ) {
			$( '#ecpp_other_pct' ).trigger( 'focus' );
		}
	}

	function apply_other() {
		var input = el( 'ecpp_other_pct' );
		var pct = parseFloat( String( input ? input.value : '' ).replace( ',', '.' ) );
		if ( isNaN( pct ) || pct <= 0 || pct >= 100 ) {
			$( input ).attr( 'aria-invalid', 'true' ).trigger( 'focus' );
			say( T.other_invalid );
			return;
		}
		other( false );
		put_on_sale( pct );
		$( '#ecpp_other_btn' ).trigger( 'focus' );
	}

	/* ---------------------------------------------------------------- Also changes the price */

	var icons = {
		variations: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>',
		offer: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>',
		tiers: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 20h4v-5H3zM10 20h4V10h-4zM17 20h4V4h-4z"/></svg>',
		roles: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.6a3.5 3.5 0 0 1 0 6.8M21.5 20a6.5 6.5 0 0 0-4-6"/></svg>',
		vat: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M19 5 5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/></svg>',
		other: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7"/></svg>'
	};

	/* Variations with their own price: the counts and prices the page was drawn with, and the variation table's own rows once it
	 * shows ( D13: "3 of 8 variations set their own price: $22.00 – $30.00" ). */
	function variation_counts() {
		var total = parseInt( cfg.variations.total, 10 ) || 0;
		var priced = parseInt( cfg.variations.priced, 10 ) || 0;
		var low = ( null === cfg.variations.low || undefined === cfg.variations.low ) ? null : parseFloat( cfg.variations.low );
		var high = ( null === cfg.variations.high || undefined === cfg.variations.high ) ? null : parseFloat( cfg.variations.high );
		var card = el( 'wpeasycart_product_variants' );
		if ( card ) {
			if ( 'none' === card.style.display ) {
				return { total: 0, priced: 0, low: null, high: null };
			}
			var typed = [];
			$( card ).find( 'input[id^="wpec_variant_price_"]' ).each( function() {
				var n = parseFloat( String( this.value || '' ).replace( ',', '.' ) );
				if ( '' !== $.trim( this.value ) && ! isNaN( n ) && n >= 0 ) {
					typed.push( n );
				}
			} );
			/* The table shows one page of variations: its prices widen what the page was drawn with, never narrow it. */
			if ( typed.length ) {
				priced = Math.max( priced, typed.length );
				low = Math.min.apply( null, typed.concat( null === low ? [] : [ low ] ) );
				high = Math.max.apply( null, typed.concat( null === high ? [] : [ high ] ) );
			}
		}
		return { total: total, priced: priced, low: low, high: high };
	}

	function variation_label( vc ) {
		if ( null !== vc.low && null !== vc.high && ! isNaN( vc.low ) && ! isNaN( vc.high ) ) {
			var range = ( Math.abs( vc.high - vc.low ) < 0.005 ) ? money( vc.low ) : money( vc.low ) + ' – ' + money( vc.high );
			return fill( 1 === vc.priced ? T.variation_one_range : T.variation_many_range, [ vc.priced, vc.total, range ] );
		}
		return fill( 1 === vc.priced ? T.variation_one : T.variation_many, [ vc.priced, vc.total ] );
	}

	function rows( holder, row, fallback ) {
		return el( holder ) ? $( '#' + holder + ' .' + row ).length : ( parseInt( fallback, 10 ) || 0 );
	}

	function paint_also( n ) {
		var chips = [];
		var vc = variation_counts();
		if ( vc.priced > 0 ) {
			chips.push( { icon: 'variations', label: variation_label( vc ), tab: 'options' } );
		}
		if ( cfg.offer ) {
			chips.push( { icon: 'offer', label: T.offer, tab: 'offers' } );
		}
		var tiers = rows( 'price_tiers_holder', 'ec_admin_price_tier_row', cfg.tiers );
		if ( tiers > 0 ) {
			chips.push( { icon: 'tiers', label: 1 === tiers ? T.tier_one : fill( T.tier_many, [ tiers ] ), card: '#ecdv2_advanced_pricing' } );
		}
		var roles = rows( 'role_prices_holder', 'ec_admin_role_price_row', cfg.roles );
		if ( roles > 0 ) {
			chips.push( { icon: 'roles', label: 1 === roles ? T.role_one : fill( T.role_many, [ roles ] ), card: '#ecdv2_advanced_pricing' } );
		}
		if ( n.vat.on ) {
			chips.push( { icon: 'vat', label: fill( T.includes_vat, [ pct_text( n.vat.rate ), n.vat.name ] ), tab: 'tax' } );
		}
		$.each( cfg.chips || [], function( i, chip ) {
			chips.push( { icon: 'other', label: chip.label, tab: chip.tab, card: chip.card || '' } );
		} );
		var html = $.map( chips, function( chip ) {
			return '<button type="button" class="ecpp-also-chip" data-ecpp-tab="' + esc( chip.tab || '' ) + '" data-ecpp-card="' + esc( chip.card || '' ) + '">' + icons[ chip.icon ] + '<span>' + esc( chip.label ) + '</span></button>';
		} ).join( '' );
		$( '#ecpp_also_chips' ).html( html );
		$( '#ecpp_also' ).prop( 'hidden', ! chips.length );
	}

	/* ---------------------------------------------------------------- How shoppers see it */

	/* Where the price label shows ( ec_product.enable_price_label 1–7 ): store cards, the product page, the cart. */
	var LABEL_IN = { card: [ 1, 4, 5, 7 ], page: [ 2, 4, 6, 7 ], cart: [ 3, 5, 6, 7 ] };

	function look() {
		var where = parseInt( val( 'enable_price_label' ), 10 ) || 0;
		return {
			title: $.trim( val( 'title' ) ),
			short: $.trim( val( 'short_description' ) ),
			label_where: where,
			label: $.trim( val( 'custom_price_label' ) ),
			replace: on( 'replace_price_label' ),
			range: on( 'show_custom_price_range' ),
			low: num( 'price_range_low' ),
			high: num( 'price_range_high' ),
			login: on( 'login_for_pricing' ),
			login_label: $.trim( val( 'login_for_pricing_label' ) )
		};
	}

	function label_in( l, where ) {
		return l.label_where > 0 && '' !== l.label && -1 !== $.inArray( l.label_where, LABEL_IN[ where ] );
	}

	/* The lowest price of the last 30 days, as shoppers read it under a reduced price ( '' for none ). After a change that is
	 * not saved yet, the figure the store will show once it is: the lowest price of the last 30 days counting today's. */
	function prior_line( n ) {
		var p = cfg.prior || {};
		if ( ! p.on || ! n.reduced ) {
			return { text: '', after: false };
		}
		var unchanged = Math.abs( n.price - parseFloat( p.price || 0 ) ) < 0.005 && Math.abs( n.list - parseFloat( p.list || 0 ) ) < 0.005;
		if ( unchanged && p.reduced ) {
			var live = $( '#ecdv2_prior_status b' ).first();
			return { text: live.length ? live.text() : ( p.known || '' ), after: false };
		}
		var figure = ( null !== p.now && undefined !== p.now ) ? parseFloat( p.now ) : parseFloat( p.price || 0 );
		if ( ! ( figure > 0 ) ) {
			return { text: '', after: false };
		}
		return { text: String( p.words || '[price]' ).split( '[price]' ).join( money( figure ) ), after: true };
	}

	function paint_prior_state( n ) {
		var node = el( 'ecpp_prior_state' );
		if ( ! node ) {
			return;
		}
		var p = cfg.prior || {};
		var unchanged = Math.abs( n.price - parseFloat( p.price || 0 ) ) < 0.005 && Math.abs( n.list - parseFloat( p.list || 0 ) ) < 0.005;
		var warn = false;
		var words = n.reduced ? T.prior_after : T.prior_reduced;
		if ( unchanged ) {
			/* As the form says it ( its own AJAX draws it again: saved, Not now, brought back ). */
			var $body = $( '#ecdv2_prior_price_body' );
			if ( $body.find( '.ecdv2-prior-aside' ).length ) {
				words = T.prior_aside;
			} else if ( $body.find( '.ecdv2-prior-missing' ).length ) {
				words = T.prior_missing;
				warn = true;
			} else if ( $body.find( '#ecdv2_prior_status b' ).length ) {
				words = T.prior_shown;
			} else {
				words = T.prior_reduced;
			}
		}
		node.textContent = words;
		$( node ).toggleClass( 'is-warn', warn );
	}

	function picture_html( size ) {
		var src = picture || cfg.image || '';
		if ( src ) {
			return '<span class="ecpp-pv-img ecpp-pv-img-' + size + '"><img src="' + esc( src ) + '" alt="" /></span>';
		}
		return '<span class="ecpp-pv-img ecpp-pv-img-' + size + ' is-empty"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M21 16l-5-5-9 9"/></svg><span class="screen-reader-text">' + esc( T.no_picture ) + '</span></span>';
	}

	/* The price as one place prints it ( ec_product.php, ec_product_details_page.php, ec_cartitem ). */
	function price_html( n, l, where ) {
		if ( l.login && 'cart' !== where ) {
			return '';
		}
		var s = cfg.store || {};
		var vat_text = ( s.multi_vat && n.vat.on && 'cart' !== where ) ? ' <span class="ecpp-pv-vat">' + esc( W.inc_vat ) + '</span>' : '';
		if ( l.range && 'cart' !== where ) {
			var range = ( l.high > 0 ) ? money( l.low ) + ' - ' + money( l.high ) : W.starting_at + ' ' + money( l.low );
			return ( n.list > 0 ? '<s class="ecpp-pv-was">' + esc( money( n.list ) ) + '</s> ' : '' ) + '<span class="ecpp-pv-now">' + esc( range ) + '</span>';
		}
		var labelled = label_in( l, where );
		if ( labelled && l.replace ) {
			return '<span class="ecpp-pv-now ecpp-pv-label-only">' + esc( l.label ) + '</span>';
		}
		var unit = ( s.sq_foot && 'cart' !== where ) ? ( s.metric ? '/sq m' : '/sq ft' ) : '';
		var html = '';
		if ( n.reduced && 'cart' !== where ) {
			html += '<s class="ecpp-pv-was">' + esc( money( n.list ) ) + '</s> ';
		}
		html += '<span class="ecpp-pv-now' + ( n.reduced && 'cart' !== where ? ' is-sale' : '' ) + '">' + esc( money( n.price ) + unit ) + '</span>';
		if ( labelled ) {
			html += ' <span class="ecpp-pv-label">' + esc( l.label ) + '</span>';
		}
		return html + vat_text;
	}

	function notes_html( n, l, where ) {
		var s = cfg.store || {};
		var out = '';
		var shows = ! l.login && ! l.range && ! ( label_in( l, where ) && l.replace );
		if ( 'card' === where && shows && n.reduced && s.you_save && ! s.subscription && ! s.donation && ! s.sq_foot ) {
			out += '<span class="ecpp-pv-save">' + esc( String( W.you_save || '' ).split( '[amount]' ).join( money( n.saves ) ).split( '[percent]' ).join( n.percent ) ) + '</span>';
		}
		if ( shows && window.ecdv2 && 'function' === typeof window.ecdv2.unit_note ) {
			var unit = window.ecdv2.unit_note( n.price );
			if ( unit ) {
				out += '<span class="ecpp-pv-unit">' + esc( unit ) + '</span>';
			}
		}
		var prior = shows ? prior_line( n ) : { text: '' };
		if ( prior.text ) {
			out += '<span class="ecpp-pv-prior">' + esc( prior.text ) + ( prior.after ? ' <em>( ' + esc( T.after_save ) + ' )</em>' : '' ) + '</span>';
		}
		return out;
	}

	function button_html( l ) {
		return '<span class="ecpp-pv-btn">' + esc( l.login ? ( l.login_label || W.sign_in ) : W.add_to_cart ) + '</span>';
	}

	function paint_preview( n ) {
		var stage = el( 'ecpp_stage' );
		if ( ! stage ) {
			return;
		}
		var l = look();
		var s = cfg.store || {};
		var title = '<span class="ecpp-pv-title">' + esc( l.title || T.no_title ) + '</span>';
		var short_text = l.short ? '<span class="ecpp-pv-short">' + esc( l.short ) + '</span>' : '';
		var html = '';
		if ( 'page' === view ) {
			html = '<div class="ecpp-pv-page">' + picture_html( 'page' ) + '<div class="ecpp-pv-info">' + title +
				'<span class="ecpp-pv-price">' + price_html( n, l, 'page' ) + '</span>' + notes_html( n, l, 'page' ) +
				( s.short_below ? '' : short_text ) + button_html( l ) + ( s.short_below ? short_text : '' ) + '</div></div>';
		} else if ( 'cart' === view ) {
			html = '<div class="ecpp-pv-cart"><div class="ecpp-pv-line">' + picture_html( 'line' ) + '<span class="ecpp-pv-line-text">' + title +
				'<span class="ecpp-pv-qty">' + esc( T.qty ) + ' 1</span></span><span class="ecpp-pv-price">' + price_html( n, l, 'cart' ) + '</span></div>' +
				( l.login ? '<p class="ecpp-pv-note">' + esc( T.signin_note ) + '</p>' : '<div class="ecpp-pv-sub"><span>' + esc( W.subtotal ) + '</span><b>' + esc( label_in( l, 'cart' ) && l.replace ? l.label : money( n.price ) ) + '</b></div>' ) + '</div>';
		} else {
			html = '<div class="ecpp-pv-card">' + picture_html( 'card' ) + '<div class="ecpp-pv-info">' + title +
				( s.short_card ? short_text : '' ) + '<span class="ecpp-pv-price">' + price_html( n, l, 'card' ) + '</span>' + notes_html( n, l, 'card' ) + button_html( l ) + '</div></div>';
		}
		stage.innerHTML = html;
		stage.setAttribute( 'data-view', view );
		/* An offer that applies is named, not priced: Offers previews its own price ( D6 ). */
		$( '#ecpp_preview_foot' ).html( cfg.offer ? '<button type="button" class="button-link ecpp-foot-link" data-ecpp-tab="offers">' + esc( T.offer_note ) + '</button>' : '' );
	}

	/* ---------------------------------------------------------------- How the price shows ( PR 2 ) */

	/* The price label's places ( enable_price_label ) by the chips that are on: store cards, the product page, the cart. */
	var LABEL_CODE = { '': 0, card: 1, page: 2, cart: 3, 'card,page': 4, 'card,cart': 5, 'page,cart': 6, 'card,page,cart': 7 };
	var open_unit = false; /* the price per unit's boxes, opened before anything is typed in them */
	var last_label = 4; /* the places a label turned off had ( store cards and the product page for a new one ) */

	function label_locked() {
		return !! ( cfg && cfg.display && cfg.display.lock );
	}

	function label_code() {
		return parseInt( val( 'enable_price_label' ), 10 ) || 0;
	}

	function tile_on( key ) {
		if ( 'range' === key ) {
			return on( 'show_custom_price_range' );
		}
		if ( 'label' === key ) {
			return ! label_locked() && label_code() > 0;
		}
		if ( 'signin' === key ) {
			return on( 'login_for_pricing' );
		}
		if ( 'unit' === key ) {
			return num( 'unit_measure' ) > 0 || open_unit;
		}
		return false;
	}

	function tile_title( key ) {
		return $.trim( $( '#ecpp_tile_' + key + ' .ecpp-tile-title' ).text() );
	}

	function set_check( id, state ) {
		var node = el( id );
		if ( ! node ) {
			return;
		}
		node.checked = !! state;
		$( node ).trigger( 'change' );
	}

	function tile_said( text ) {
		var node = el( 'ecpp_tile_said' );
		if ( node ) {
			node.textContent = '';
			setTimeout( function() {
				node.textContent = text;
			}, 30 );
		}
	}

	function toggle_tile( key ) {
		var was = tile_on( key );
		if ( 'range' === key ) {
			set_check( 'show_custom_price_range', ! was );
		} else if ( 'signin' === key ) {
			set_check( 'login_for_pricing', ! was );
		} else if ( 'label' === key ) {
			if ( label_locked() ) {
				return;
			}
			if ( was ) {
				last_label = label_code();
				set_box( 'enable_price_label', '0' );
			} else {
				set_box( 'enable_price_label', String( last_label || 4 ) );
			}
		} else if ( 'unit' === key ) {
			if ( was ) {
				open_unit = false;
				set_box( 'unit_measure', '' );
			} else {
				open_unit = true;
			}
		}
		tile_said( fill( was ? T.tile_off_said : T.tile_on_said, [ tile_title( key ) ] ) );
		paint();
		if ( ! was && tile_on( key ) ) {
			show_set( key );
		}
	}

	/* A tile just switched on: its boxes below light up for a moment and come into view, so the extra details get filled in
	 * ( Matt ). The focus stays on the switch. */
	var set_timer = {};
	function show_set( key ) {
		var set = el( 'ecpp_set_' + key );
		if ( ! set || set.hidden ) {
			return;
		}
		set.classList.remove( 'is-new' );
		void set.offsetWidth; /* restart the animation when switched off and on again quickly */
		set.classList.add( 'is-new' );
		clearTimeout( set_timer[ key ] );
		set_timer[ key ] = setTimeout( function() {
			set.classList.remove( 'is-new' );
		}, 1800 );
		var r = set.getBoundingClientRect();
		var vh = window.innerHeight || document.documentElement.clientHeight;
		if ( r.top < 0 || r.bottom > vh ) {
			var calm = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
			set.scrollIntoView( { block: 'nearest', behavior: calm ? 'auto' : 'smooth' } );
		}
	}

	function places() {
		var code = label_code();
		return {
			card: -1 !== $.inArray( code, LABEL_IN.card ),
			page: -1 !== $.inArray( code, LABEL_IN.page ),
			cart: -1 !== $.inArray( code, LABEL_IN.cart )
		};
	}

	function toggle_place( where ) {
		var p = places();
		p[ where ] = ! p[ where ];
		var key = $.grep( [ 'card', 'page', 'cart' ], function( k ) {
			return p[ k ];
		} ).join( ',' );
		var code = LABEL_CODE[ key ] || 0;
		if ( ! code ) {
			last_label = label_code(); /* the last place taken off: the label is off, ready to come back where it was */
		}
		set_box( 'enable_price_label', String( code ) );
		if ( ! code ) {
			tile_said( fill( T.tile_off_said, [ tile_title( 'label' ) ] ) );
		}
		paint();
	}

	function role_names() {
		return $( '#login_for_pricing_user_level option:selected' ).filter( function() {
			return '' !== String( this.value );
		} ).map( function() {
			return $.trim( $( this ).text() );
		} ).get();
	}

	/* What a tile draws: its setting as shoppers will see it, or a sample of it ( is-sample ) while it is off. */
	function draw( key, n, live ) {
		var big = '';
		var small = '';
		var sample = ! live;
		if ( 'range' === key ) {
			var low = num( 'price_range_low' );
			var high = num( 'price_range_high' );
			if ( live && low > 0 ) {
				big = ( high > 0 ) ? money( low ) + ' – ' + money( high ) : W.starting_at + ' ' + money( low );
			} else if ( live ) {
				big = T.tile_range_low;
			} else {
				var base = n.price > 0 ? n.price : 10;
				big = money( base ) + ' – ' + money( round( base * 1.25 ) );
			}
			small = T.tile_range_on;
		} else if ( 'label' === key ) {
			if ( label_locked() ) {
				var lock = cfg.display.lock;
				return '<span class="ecpp-draw-big is-lock">' + esc( lock.words ) + '</span><span class="ecpp-draw-small">' + esc( 'upsell' === lock.state ? T.tile_label_locked : '' ) + '</span>';
			}
			var words = $.trim( val( 'custom_price_label' ) );
			big = live ? ( words || T.tile_label_empty ) : T.tile_label_sample;
			if ( live ) {
				var p = places();
				var where = $.grep( [ 'card', 'page', 'cart' ], function( k ) {
					return p[ k ];
				} ).map( function( k ) {
					return T[ 'where_' + k ];
				} );
				small = ( on( 'replace_price_label' ) ? T.tile_label_instead : T.tile_label_beside ) + ( where.length ? ' · ' + where.join( ', ' ) : ' · ' + T.tile_label_nowhere );
			} else {
				small = T.tile_label_beside;
			}
			return '<span class="ecpp-draw-big is-label' + ( sample ? ' is-sample' : '' ) + '">' + esc( big ) + '</span><span class="ecpp-draw-small">' + esc( small ) + '</span>';
		} else if ( 'signin' === key ) {
			var label = $.trim( val( 'login_for_pricing_label' ) );
			var roles = role_names();
			big = '<span class="ecpp-draw-btn">' + esc( ( live && label ) ? label : W.sign_in ) + '</span>';
			small = live ? ( roles.length ? fill( T.tile_signin_roles, [ roles.join( ', ' ) ] ) : T.tile_signin_any ) : T.tile_signin_off;
			return '<span class="ecpp-draw-big' + ( sample ? ' is-sample' : '' ) + '">' + big + '</span><span class="ecpp-draw-small">' + esc( small ) + '</span>';
		} else if ( 'unit' === key ) {
			var note = ( window.ecdv2 && 'function' === typeof window.ecdv2.unit_note ) ? window.ecdv2.unit_note( n.price ) : '';
			big = live ? ( note || T.tile_unit_empty ) : T.tile_unit_sample;
			small = T.tile_unit_on;
		}
		return '<span class="ecpp-draw-big' + ( sample ? ' is-sample' : '' ) + '">' + esc( big ) + '</span><span class="ecpp-draw-small">' + esc( small ) + '</span>';
	}

	function paint_tiles( n ) {
		if ( ! el( 'ecpp_tiles' ) ) {
			return;
		}
		$( '#ecpp_tiles [data-ecpp-tile]' ).each( function() {
			var key = this.getAttribute( 'data-ecpp-tile' );
			var live = tile_on( key );
			$( this ).toggleClass( 'is-on', live );
			$( this ).find( '[data-ecpp-tile-switch]' ).attr( 'aria-checked', live ? 'true' : 'false' );
			$( '#ecpp_draw_' + key ).html( draw( key, n, live ) );
			var set = el( 'ecpp_set_' + key );
			if ( set ) {
				set.hidden = ! live || ( 'label' === key && label_locked() );
			}
		} );
		var p = places();
		$( '#ecpp_set_label [data-ecpp-where]' ).each( function() {
			this.setAttribute( 'aria-pressed', p[ this.getAttribute( 'data-ecpp-where' ) ] ? 'true' : 'false' );
		} );
		$( '#ecpp_set_label [data-ecpp-instead]' ).attr( 'aria-pressed', on( 'replace_price_label' ) ? 'true' : 'false' );
		/* select2's search box for the roles has no label of its own: give it the field's ( it is drawn again as roles change ). */
		var roles_label = $.trim( $( 'label[for="login_for_pricing_user_level"]' ).first().text() );
		if ( roles_label ) {
			$( '#login_for_pricing_user_level' ).next( '.select2' ).find( '.select2-search__field' ).attr( 'aria-label', roles_label );
		}
	}

	/* ---------------------------------------------------------------- Price breaks and role prices ( PR 3, D9 / D10 ) */

	var tier_mode = 'each';
	var lowered_at = null;

	function amount( raw ) {
		var n = parseFloat( String( null === raw || undefined === raw ? '' : raw ).replace( ',', '.' ) );
		return isNaN( n ) ? null : n;
	}

	/* The breaks as their rows hold them, in the page's order. */
	function rungs() {
		var out = [];
		$( '#price_tiers_holder > .ec_admin_price_tier_row' ).each( function() {
			var $in = $( this ).find( 'input[type=number]' );
			var qty = parseInt( $in.eq( 0 ).val(), 10 );
			out.push( { row: this, qty: isNaN( qty ) ? null : qty, price: amount( $in.eq( 1 ).val() ) } );
		} );
		return out;
	}

	function range_text( from, next ) {
		if ( null === next ) {
			return fill( T.ladder_plus, [ from ] );
		}
		var to = next - 1;
		if ( to <= from ) {
			return 1 === from ? T.ladder_one : fill( T.ladder_exactly, [ from ] );
		}
		return fill( T.ladder_range, [ from, to ] );
	}

	/* A rung's bar and what it takes off the price ( shared by breaks and role prices ). */
	function paint_rung( $row, price, base ) {
		var $bar = $row.find( '.ecpp-rung-bar > i' );
		var $off = $row.find( '.ecpp-rung-off' );
		var above = false;
		if ( null === price || ! ( base > 0 ) ) {
			$bar.css( 'width', '0' );
			$off.empty();
		} else if ( price >= base - 0.005 ) {
			above = price > base + 0.005;
			$bar.css( 'width', '100%' );
			$off.html( above ? '<span class="ecpp-chip is-warn"><span class="ecpp-chip-mark" aria-hidden="true">!</span>' + esc( T.ladder_above ) + '</span>' : '<span class="ecpp-chip">' + esc( T.ladder_base ) + '</span>' );
		} else {
			$bar.css( 'width', Math.max( 3, Math.min( 100, price / base * 100 ) ) + '%' );
			$off.html( '<span class="ecpp-chip is-sale">' + esc( fill( T.pct_off, [ pct_text( ( 1 - price / base ) * 100 ) ] ) ) + '</span>' );
		}
		$row.toggleClass( 'is-above', price !== null && base > 0 && price >= base - 0.005 );
		return price !== null && base > 0 && price >= base - 0.005;
	}

	function paint_ladder( n ) {
		var base = n.price;
		var list = rungs();
		var valid = $.grep( list, function( r ) {
			return null !== r.qty && r.qty > 0;
		} ).sort( function( a, b ) {
			return a.qty - b.qty;
		} );
		var qtys = [];
		$.each( valid, function( i, r ) {
			if ( -1 === $.inArray( r.qty, qtys ) ) {
				qtys.push( r.qty );
			}
		} );
		var next_of = function( qty ) {
			for ( var i = 0; i < qtys.length; i++ ) {
				if ( qtys[ i ] > qty ) {
					return qtys[ i ];
				}
			}
			return null;
		};
		var any_above = false;
		$.each( list, function( i, r ) {
			var $row = $( r.row );
			$row.find( '.ecpp-rung-range' ).text( null === r.qty || r.qty < 1 ? '' : range_text( r.qty, next_of( r.qty ) ) );
			if ( paint_rung( $row, r.price, base ) ) {
				any_above = true;
			}
		} );

		/* The price's own rung: up to the first break ( none while no break is set, or one starts at 1 ). */
		var $base = $( '#ecpp_rung_base' );
		$( '#ecpp_rung_base_price' ).text( money( base ) );
		if ( ! qtys.length || qtys[0] <= 1 ) {
			$base.prop( 'hidden', true );
		} else {
			$base.prop( 'hidden', false );
			$( '#ecpp_rung_base_range' ).text( range_text( 1, qtys[0] ) );
		}

		/* An example with the first break. */
		var first = null;
		$.each( valid, function( i, r ) {
			if ( null === first && null !== r.price ) {
				first = r;
			}
		} );
		var $ex = $( '#ecpp_ladder_example' );
		if ( first && base > 0 ) {
			var total = round( first.qty * first.price );
			var diff = round( first.qty * Math.abs( base - first.price ) );
			var words = ( first.price < base - 0.005 ) ? T.ladder_example : T.ladder_example_more;
			$ex.text( fill( words, [ first.qty, money( first.price ), money( total ), money( diff ) ] ) ).prop( 'hidden', first.price >= base - 0.005 && diff < 0.005 );
		} else {
			$ex.prop( 'hidden', true ).text( '' );
		}

		/* A break at or above the price ( D9 ), and the fix after the price was lowered on this page. */
		var cut = ( saved.price > 0 && base > 0 && base < saved.price - 0.005 ) ? ( 1 - base / saved.price ) * 100 : 0;
		var can_lower = cut > 0 && list.length > 0 && ! $( '#ecpp_ladder' ).hasClass( 'is-locked' ) && ( null === lowered_at || Math.abs( lowered_at - base ) >= 0.005 );
		$( '#ecpp_ladder_warn' ).prop( 'hidden', ! any_above );
		$( '#ecpp_ladder_warn_text' ).text( T.ladder_warn || '' );
		$( '#ecpp_ladder_lower' ).prop( 'hidden', ! ( any_above && can_lower ) ).text( fill( T.ladder_lower, [ pct_text( cut ) ] ) ).attr( 'data-ecpp-cut', String( cut ) );

		/* Role prices: the same bar and chip against the price. */
		$( '#role_prices_holder > .ec_admin_role_price_row' ).each( function() {
			paint_rung( $( this ), amount( this.getAttribute( 'data-price' ) ), base );
		} );
		paint_role_picker();
	}

	/* D10: the picker lists only the roles without a price. */
	function paint_role_picker() {
		var $sel = $( '#add_new_role_price_role' );
		if ( ! $sel.length ) {
			return;
		}
		var used = {};
		$( '#role_prices_holder > .ec_admin_role_price_row' ).each( function() {
			used[ String( this.getAttribute( 'data-role' ) || '' ).toLowerCase() ] = true;
		} );
		var left = 0;
		$sel.find( 'option' ).each( function() {
			var v = String( $( this ).val() || '' );
			if ( '' === v ) {
				return;
			}
			var is_used = !! used[ v.toLowerCase() ];
			this.hidden = is_used;
			this.disabled = is_used;
			if ( ! is_used ) {
				left++;
			}
		} );
		if ( used[ String( $sel.val() || '' ).toLowerCase() ] ) {
			$sel.val( '' );
		}
		var $add = $sel.closest( '.ecdv2-role-add' );
		$add.toggleClass( 'is-full', 0 === left );
		$add.find( 'select, input, button' ).prop( 'disabled', 0 === left );
		var $note = $( '#ecpp_roles_full' );
		if ( 0 === left && ! $note.length ) {
			$add.after( $( '<p class="ecpp-roles-full" id="ecpp_roles_full"></p>' ).text( T.roles_all_priced || '' ) );
		} else if ( left > 0 ) {
			$note.remove();
		}
	}

	function set_tier_mode( mode ) {
		tier_mode = ( 'pct' === mode ) ? 'pct' : 'each';
		var pct = 'pct' === tier_mode;
		$( '[data-ecpp-tier-mode]' ).each( function() {
			this.setAttribute( 'aria-pressed', this.getAttribute( 'data-ecpp-tier-mode' ) === tier_mode ? 'true' : 'false' );
		} );
		$( '#ecpp_tier_cur' ).prop( 'hidden', pct );
		$( '#ecpp_tier_value_label' ).text( pct ? T.tier_pct : T.tier_each );
		var input = el( 'ec_admin_new_price_tier_price' );
		if ( input ) {
			input.value = '';
			input.setAttribute( 'step', pct ? '1' : ( decimals() > 0 ? '0.' + new Array( decimals() ).join( '0' ) + '1' : '1' ) );
			input.setAttribute( 'placeholder', pct ? '10' : box( 0 ) );
			if ( pct ) {
				input.setAttribute( 'max', '99' );
			} else {
				input.removeAttribute( 'max' );
			}
		}
	}

	function warn( text ) {
		if ( window.ecdv2 && 'function' === typeof window.ecdv2.toast ) {
			window.ecdv2.toast( text, 'error' );
		}
	}

	/* Add a break: a price each as typed, or a percent off the price worked out to the price each ec_pricetier keeps. */
	function add_break() {
		var add = window.ec_admin_product_details_add_price_tier;
		if ( 'function' !== typeof add ) {
			return false;
		}
		if ( ! cfg || 'pct' !== tier_mode ) {
			return add();
		}
		var input = el( 'ec_admin_new_price_tier_price' );
		var pct = amount( input ? input.value : '' );
		var base = num( 'price' );
		if ( ! ( base > 0 ) ) {
			warn( T.tier_no_price );
			return false;
		}
		if ( null === pct || pct < 1 || pct > 99 ) {
			warn( T.tier_pct_invalid );
			return false;
		}
		input.value = box( base * ( 100 - pct ) / 100 );
		add();
		if ( '' !== input.value ) {
			input.value = String( pct ); /* not added ( a quantity to fix ): the percent stays as typed */
		}
		return false;
	}

	/* "Lower the breaks by 20% too": each break as much lower as the price, as typing would ( the rows mark the save section ). */
	function lower_breaks() {
		var cut = parseFloat( $( '#ecpp_ladder_lower' ).attr( 'data-ecpp-cut' ) || '0' );
		if ( ! ( cut > 0 ) || ! ( saved.price > 0 ) ) {
			return;
		}
		var factor = num( 'price' ) / saved.price;
		$( '#price_tiers_holder > .ec_admin_price_tier_row' ).each( function() {
			var input = $( this ).find( 'input[type=number]' ).get( 1 );
			var p = amount( input ? input.value : '' );
			if ( input && ! input.disabled && null !== p ) {
				$( input ).val( box( p * factor ) ).trigger( 'input' ).trigger( 'change' );
			}
		} );
		lowered_at = num( 'price' );
		var node = el( 'ecpp_ladder_said' );
		var text = fill( T.ladder_lowered, [ pct_text( cut ) ] );
		if ( node ) {
			node.textContent = '';
			setTimeout( function() {
				node.textContent = text;
			}, 30 );
		}
		if ( window.ecdv2 && 'function' === typeof window.ecdv2.toast ) {
			window.ecdv2.toast( text, 'success' );
		}
		paint();
		/* The button is gone now: the focus goes to the first break's price. */
		$( '#price_tiers_holder input[type=number]' ).eq( 1 ).trigger( 'focus' );
	}

	/* ---------------------------------------------------------------- Together */

	function paint() {
		if ( ! cfg ) {
			return;
		}
		var n = numbers();
		paint_says( n );
		paint_sale( n );
		paint_also( n );
		paint_tiles( n );
		paint_ladder( n );
		paint_preview( n );
		paint_prior_state( n );
		if ( window.ecdv2 && 'function' === typeof window.ecdv2.paint_summary ) {
			window.ecdv2.paint_summary( 'pricing' );
		}
	}

	function soon() {
		clearTimeout( timer );
		timer = setTimeout( paint, 60 );
	}

	/* The folded section's line ( D14 ): the price, "20% off" while on sale, the margin. */
	function summary() {
		var n = numbers();
		var parts = [ money( n.price ) ];
		if ( n.reduced ) {
			parts.push( fill( T.pct_off, [ n.percent ] ) );
		}
		if ( null !== n.margin ) {
			parts.push( fill( T.margin_short, [ pct_text( n.margin ) ] ) );
		}
		return parts.join( ' · ' );
	}

	function go( tab, card ) {
		if ( ! window.ecdv2 ) {
			return;
		}
		if ( card && 'function' === typeof window.ecdv2.go_card ) {
			window.ecdv2.go_card( card );
		} else if ( tab && 'function' === typeof window.ecdv2.go_tab ) {
			window.ecdv2.go_tab( tab );
		}
	}

	/* After a Save: what the saved price shows now ( the lowest price of the last 30 days, its form, an offer ). */
	function refresh_state() {
		if ( ! cfg || ! window.ajaxurl ) {
			return;
		}
		$.post( window.ajaxurl, { action: 'ecv2_product_pricing_state', nonce: cfg.nonce, product_id: cfg.product } ).done( function( r ) {
			if ( ! r || ! r.success || ! r.data ) {
				return;
			}
			cfg.prior = r.data.prior || cfg.prior;
			cfg.offer = !! r.data.offer;
			if ( undefined !== r.data.body ) {
				var body = el( 'ecdv2_prior_price_body' );
				if ( body && ! $.contains( body, document.activeElement ) ) {
					$( body ).html( r.data.body );
				}
			}
			if ( r.data.state && r.data.state.warn ) {
				$( '#ecdv2_prior_price_card' ).prop( 'open', true ); /* a sale whose note is missing asks for the price before it */
			}
			paint();
		} );
	}

	function first_picture() {
		if ( window.wpecMediaGallery && 'function' === typeof window.wpecMediaGallery.mainSrc ) {
			return window.wpecMediaGallery.mainSrc();
		}
		var img = $( '#ecmg_grid .ecmg-tile img' ).filter( function() {
			return !! this.getAttribute( 'src' );
		} ).first();
		return img.length ? img.attr( 'src' ) : '';
	}

	function boot() {
		var data = el( 'ecpp_data' );
		if ( ! data ) {
			return;
		}
		try {
			cfg = JSON.parse( data.textContent || '{}' );
		} catch ( err ) {
			cfg = null;
			return;
		}
		T = cfg.text || {};
		W = cfg.words || {};
		saved.price = num( 'price' );
		saved.list = num( 'list_price' );
		picture = first_picture();

		var watch = '#price, #list_price, #product_cost, #title, #short_description, #enable_price_label, #replace_price_label, #custom_price_label, #show_custom_price_range, #price_range_low, #price_range_high, #login_for_pricing, #login_for_pricing_user_level, #login_for_pricing_label, #unit_measure, #unit_measure_unit, #unit_base, #vat_rate, #tax_class';
		$( document ).on( 'input change', watch, soon );
		/* How the price shows ( PR 2 ): a tile's switch, a click anywhere on the tile, the label's places. */
		$( document ).on( 'click', '#ecpp_tiles [data-ecpp-tile-switch]', function() {
			toggle_tile( this.getAttribute( 'data-ecpp-tile-switch' ) );
		} );
		$( document ).on( 'click', '#ecpp_tiles .ecpp-tile', function( e ) {
			if ( $( e.target ).closest( 'button, a, input, select, textarea, label' ).length ) {
				return;
			}
			var btn = $( this ).find( '.ecpp-tile-btn' ).get( 0 );
			if ( btn ) {
				btn.click(); /* a native click: a locked tile's link is followed too */
			}
		} );
		$( document ).on( 'click', '#ecpp_set_label [data-ecpp-where]', function() {
			toggle_place( this.getAttribute( 'data-ecpp-where' ) );
		} );
		$( document ).on( 'click', '#ecpp_set_label [data-ecpp-instead]', function() {
			set_check( 'replace_price_label', ! on( 'replace_price_label' ) );
			paint();
		} );
		if ( label_code() > 0 ) {
			last_label = label_code();
		}
		$( document ).on( 'click', '#ecpp_sale [data-ecpp-pick]', function() {
			other( false );
			if ( 'true' === this.getAttribute( 'aria-pressed' ) ) {
				take_off_sale( this );
				return;
			}
			put_on_sale( parseFloat( this.getAttribute( 'data-ecpp-pick' ) ) );
		} );
		$( document ).on( 'click', '#ecpp_other_btn', function() {
			other( $( '#ecpp_other' ).prop( 'hidden' ) );
		} );
		$( document ).on( 'click', '#ecpp_other_apply', apply_other );
		$( document ).on( 'keydown', '#ecpp_other_pct', function( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				apply_other();
			} else if ( 'Escape' === e.key ) {
				e.preventDefault();
				e.stopPropagation();
				other( false );
				$( '#ecpp_other_btn' ).trigger( 'focus' );
			}
		} );
		$( document ).on( 'click', '#ecpp_end', end_sale );
		/* Price breaks and role prices ( PR 3 ). */
		$( document ).on( 'input change', '#price_tiers_holder input', soon );
		$( document ).on( 'click', '[data-ecpp-tier-mode]', function() {
			set_tier_mode( this.getAttribute( 'data-ecpp-tier-mode' ) );
			var input = el( 'ec_admin_new_price_tier_price' );
			if ( input ) {
				input.focus();
			}
		} );
		$( document ).on( 'keydown', '#ec_admin_new_price_tier_quantity, #ec_admin_new_price_tier_price', function( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				add_break();
			}
		} );
		$( document ).on( 'click', '#ecpp_ladder_lower', lower_breaks );
		$( document ).on( 'click', '[data-ecpp-focus]', function() {
			var target = el( this.getAttribute( 'data-ecpp-focus' ) );
			if ( target ) {
				target.focus();
			}
		} );
		$( document ).on( 'click', '.ecpp-also-chip, .ecpp-foot-link', function() {
			go( this.getAttribute( 'data-ecpp-tab' ), this.getAttribute( 'data-ecpp-card' ) );
		} );
		$( document ).on( 'click', '#ecpp_preview [data-ecpp-view]', function() {
			view = this.getAttribute( 'data-ecpp-view' );
			$( '#ecpp_preview [data-ecpp-view]' ).attr( 'aria-pressed', 'false' );
			this.setAttribute( 'aria-pressed', 'true' );
			paint();
		} );
		$( document ).on( 'ecmg:drawn', function() {
			picture = first_picture();
			soon();
		} );
		$( document ).on( 'ecdv2:saved', function( e, endpoints ) {
			if ( -1 !== $.inArray( 'basic', endpoints || [] ) || -1 !== $.inArray( 'pricing', endpoints || [] ) ) {
				saved.price = num( 'price' ); /* the price saved now is what a later cut is measured from */
				saved.list = num( 'list_price' );
				lowered_at = null;
				refresh_state();
			}
		} );
		/* Rows of price breaks and role prices, the variation table and the 30-day form drawn again after their own saves. */
		if ( window.MutationObserver ) {
			var mo = new MutationObserver( soon );
			$.each( [ 'price_tiers_holder', 'role_prices_holder', 'ecdv2_prior_price_body', 'wpeasycart_product_variants' ], function( i, id ) {
				var node = el( id );
				if ( node ) {
					mo.observe( node, ( 'wpeasycart_product_variants' === id ) ? { childList: true, subtree: true, attributes: true, attributeFilter: [ 'style' ] } : { childList: true, subtree: true } );
				}
			} );
		}
		paint();
	}

	window.wpecPricing = {
		summary: function() {
			return cfg ? summary() : '';
		},
		numbers: function() {
			return cfg ? numbers() : null;
		},
		paint: paint,
		add_break: add_break,
		lower_breaks: lower_breaks,
		tier_mode: set_tier_mode,
		sale: put_on_sale,
		end: end_sale,
		view: function( name ) {
			$( '#ecpp_preview [data-ecpp-view="' + name + '"]' ).trigger( 'click' );
		}
	};

	$( boot );
} )( jQuery );
