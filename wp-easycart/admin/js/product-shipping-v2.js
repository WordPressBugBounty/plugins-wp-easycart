/**
 * The product editor's Shipping section ( 6.0.9, the product shipping plan, PR 1 ): wp_easycart_admin_product_shipping.
 *
 * Plan and D1–D12. Draws the store's boxes as tiles ( a drawing to scale, the
 * inside size, the most it holds, whether this product fits: D3 ) over the editor's own Packs in list, the packed size as a drawing
 * ( D4 ), the one warning the section and the summary column's card share ( D9: no weight where the rates read it, no size where
 * carriers read it, a box it doesn't fit ), how shipping is charged as one question with the handling fees behind a button ( D5 ),
 * and "+ Add a box", which saves to the box library through Settings › Shipping's own save. Every choice sets the editor's own
 * inputs and fires their change, so the shipping, packaging and customs saves are unchanged.
 *
 * PR 2 ( D2 ): "What a shopper pays to ship it" prices the product as typed ( price, weight, size, the zone limit, 1 to 99 items )
 * through AJAX ecv2_product_shipping_price once the panel has been in view, again 350 ms after a box changes ( the newest answer
 * wins ), and adds the product's handling fees to every rate that charges; live rates are asked only from "Ask the carriers", and
 * a change after that marks them "Changed since you asked".
 *
 * PR 3 ( D8 ): Customs. Its line follows what is set; the chapter the typed code is in shows under it ( too few digits once the box
 * is left ); "Suggest a code" asks the site's AI ( AJAX ecv2_product_customs_suggest, only when pressed ), fills the code and, when
 * empty, What it is, and says it is a suggestion to check, with the tariff search and Undo; changing the code takes the note away.
 *
 * window.wpecShipping: line(), warning(), summary() ( products-details-v2.js's summary column card and folded section ),
 * customs_summary() ( the Customs group's line ), paint().
 */
window.wpecShipping = ( function( $ ) {
	'use strict';

	var C = null;
	var T = {};

	function el( id ) {
		return document.getElementById( id );
	}

	function cfg() {
		if ( null !== C ) {
			return C;
		}
		var node = el( 'ecps_data' );
		if ( ! node ) {
			return null;
		}
		try {
			C = JSON.parse( node.textContent || '{}' );
		} catch ( e ) {
			C = null;
			return null;
		}
		C.boxes = Array.isArray( C.boxes ) ? C.boxes : [];
		C.units = C.units || { weight: 'lb', dim: 'in' };
		C['default'] = parseFloat( C['default'] ) || 0;
		T = C.text || {};
		return C;
	}

	/* %s / %1$s placeholders. */
	function sp( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( str || '' ).replace( /%(?:(\d+)\$)?s/g, function( m, pos ) {
			var v = pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
			return undefined === v ? '' : String( v );
		} );
	}

	function num( id ) {
		var node = el( id );
		if ( ! node ) {
			return 0;
		}
		var n = parseFloat( String( node.value ).replace( ',', '.' ) );
		return isFinite( n ) && n > 0 ? n : 0;
	}

	function clean( n ) {
		return String( Math.round( n * 1000 ) / 1000 );
	}

	function with_unit( n, unit ) {
		return clean( n ) + ' ' + unit;
	}

	function ships() {
		var node = el( 'is_shippable' );
		return ! node || !! node.checked;
	}

	function free() {
		var node = el( 'exclude_shippable_calculation' );
		return !! node && !! node.checked;
	}

	function size() {
		return [ num( 'length' ), num( 'width' ), num( 'height' ) ];
	}

	function has_size() {
		var s = size();
		return s[ 0 ] > 0 && s[ 1 ] > 0 && s[ 2 ] > 0;
	}

	function size_text( s ) {
		return clean( s[ 0 ] ) + ' × ' + clean( s[ 1 ] ) + ' × ' + clean( s[ 2 ] ) + ' ' + C.units.dim;
	}

	function packs_value() {
		var node = el( 'packs_in' );
		return node ? String( node.value ) : '';
	}

	function box( id ) {
		var key = parseInt( id, 10 );
		var found = null;
		if ( ! ( key > 0 ) ) {
			return null;
		}
		$.each( C.boxes, function( i, b ) {
			if ( parseInt( b.id, 10 ) === key ) {
				found = b;
				return false;
			}
		} );
		return found;
	}

	function ascending( list ) {
		return list.slice().sort( function( a, b ) {
			return a - b;
		} );
	}

	/* The packer's rule ( wp_easycart_packages::fits() ) for one unit: fits | small | heavy | unknown ( no size to check ). */
	function fit( b ) {
		var weight = num( 'weight' ) || C['default'];
		if ( b.max > 0 && weight > 0 && weight + ( parseFloat( b.empty ) || 0 ) > b.max ) {
			return 'heavy';
		}
		if ( ! has_size() ) {
			return 'unknown';
		}
		var d = ascending( size() );
		var inside = ascending( [ parseFloat( b.l ) || 0, parseFloat( b.w ) || 0, parseFloat( b.h ) || 0 ] );
		if ( 'soft' === b.type ) {
			return ( inside[ 0 ] > 0 && inside[ 1 ] > 0 && ( d[ 0 ] > inside[ 0 ] || d[ 1 ] > inside[ 1 ] ) ) ? 'small' : 'fits';
		}
		if ( ! ( inside[ 0 ] > 0 ) ) {
			return 'unknown';
		}
		return ( d[ 0 ] > inside[ 0 ] || d[ 1 ] > inside[ 1 ] || d[ 2 ] > inside[ 2 ] ) ? 'small' : 'fits';
	}

	function money( n ) {
		if ( window.ecdv2 && 'function' === typeof window.ecdv2.money ) {
			return window.ecdv2.money( n );
		}
		return ( Math.round( n * 100 ) / 100 ).toFixed( 2 );
	}

	/* ---------- What the section and the summary column say ( D9 ) ---------- */

	function warning() {
		if ( ! cfg() || ! ships() ) {
			return '';
		}
		if ( ! free() ) {
			if ( C.weight && ! ( num( 'weight' ) > 0 ) ) {
				if ( C['default'] > 0 ) {
					return sp( T.warn_default, with_unit( C['default'], C.units.weight ) );
				}
				return ( 'live' === C.way || 'fraktjakt' === C.way ) ? T.warn_weight_live : T.warn_weight;
			}
			if ( C.size && ! has_size() ) {
				return T.warn_size;
			}
		}
		var b = box( packs_value() );
		if ( b ) {
			var f = fit( b );
			if ( 'small' === f ) {
				return sp( T.warn_small, b.label, size_text( [ b.l, b.w, b.h ] ) );
			}
			if ( 'heavy' === f ) {
				return sp( T.warn_heavy, b.label, with_unit( b.max, C.units.weight ) );
			}
		}
		return '';
	}

	function line() {
		if ( ! cfg() ) {
			return '';
		}
		var parts = [];
		var w = num( 'weight' );
		parts.push( w > 0 ? with_unit( w, C.units.weight ) : T.no_weight );
		if ( has_size() ) {
			parts.push( size_text( size() ) );
		}
		var pv = packs_value();
		var b = box( pv );
		if ( '-1' === pv ) {
			parts.push( T.own );
		} else if ( b ) {
			parts.push( b.label );
		}
		parts.push( free() ? T.free_shipping : T.your_rates );
		var per_order = num( 'handling_price' );
		var per_item = num( 'handling_price_each' );
		if ( per_order > 0 ) {
			parts.push( sp( T.fee_order, money( per_order ) ) );
		}
		if ( per_item > 0 ) {
			parts.push( sp( T.fee_item, money( per_item ) ) );
		}
		return parts.join( ' · ' );
	}

	function summary() {
		if ( ! cfg() ) {
			return '';
		}
		return ships() ? T.ships + ' · ' + line() : T.no_ship;
	}

	/* ---------- Drawings ---------- */

	/* A box in cabinet projection, scaled by s ( px a unit ), centred in w × h. */
	function box_shape( l, wd, ht, s, w, h ) {
		var front_w = Math.max( 6, l * s );
		var front_h = Math.max( 4, ht * s );
		var depth = Math.max( 3, wd * s * 0.45 );
		var dx = depth * 0.87;
		var dy = depth * 0.5;
		var x = ( w - ( front_w + dx ) ) / 2;
		var y = ( h - ( front_h + dy ) ) / 2 + dy;
		var p = function( pts ) {
			return pts.map( function( pt ) {
				return ( Math.round( pt[ 0 ] * 10 ) / 10 ) + ',' + ( Math.round( pt[ 1 ] * 10 ) / 10 );
			} ).join( ' ' );
		};
		return '<polygon class="ecps-t" points="' + p( [ [ x, y ], [ x + dx, y - dy ], [ x + front_w + dx, y - dy ], [ x + front_w, y ] ] ) + '"/>' +
			'<polygon class="ecps-s" points="' + p( [ [ x + front_w, y ], [ x + front_w + dx, y - dy ], [ x + front_w + dx, y + front_h - dy ], [ x + front_w, y + front_h ] ] ) + '"/>' +
			'<rect class="ecps-f" x="' + ( Math.round( x * 10 ) / 10 ) + '" y="' + ( Math.round( y * 10 ) / 10 ) + '" width="' + ( Math.round( front_w * 10 ) / 10 ) + '" height="' + ( Math.round( front_h * 10 ) / 10 ) + '"/>';
	}

	/* The scale that fits l × w × h into the space ( room = a share of it, for drawings of several boxes ). */
	function fit_scale( l, wd, ht, w, h ) {
		var across = l + wd * 0.45 * 0.87;
		var up = ht + wd * 0.45 * 0.5;
		return Math.min( ( w - 8 ) / Math.max( across, 0.001 ), ( h - 8 ) / Math.max( up, 0.001 ) );
	}

	function paint_iso() {
		var svg = el( 'ecps_iso' );
		if ( ! svg ) {
			return;
		}
		var s = size();
		if ( ! has_size() ) {
			svg.innerHTML = '<rect class="ecps-iso-empty" x="34" y="20" width="52" height="44" rx="4"/><path class="ecps-iso-q" d="M54 37a6 6 0 1 1 8 5.6c-1.2.5-2 1.5-2 2.8V47M60 52h.01"/>';
			svg.setAttribute( 'aria-label', T.drawing_none || '' );
			return;
		}
		svg.innerHTML = box_shape( s[ 0 ], s[ 1 ], s[ 2 ], fit_scale( s[ 0 ], s[ 1 ], s[ 2 ], 120, 86 ), 120, 86 );
		svg.setAttribute( 'aria-label', sp( T.drawing, clean( s[ 0 ] ), clean( s[ 1 ] ), clean( s[ 2 ] ), C.units.dim ) );
	}

	/* ---------- Box tiles ( D3 ) ---------- */

	function esc( s ) {
		return String( null === s || undefined === s ? '' : s ).replace( /[&<>"']/g, function( ch ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ ch ];
		} );
	}

	function tile_icon( kind ) {
		if ( 'auto' === kind ) {
			return '<svg viewBox="0 0 64 52" aria-hidden="true" focusable="false"><g class="ecps-ico"><rect x="10" y="22" width="18" height="16" rx="2"/><rect x="34" y="14" width="22" height="24" rx="2"/><path d="M20 12l2 4 4 1-4 1-2 4-2-4-4-1 4-1z"/></g></svg>';
		}
		return '<svg viewBox="0 0 64 52" aria-hidden="true" focusable="false"><g class="ecps-ico"><rect x="16" y="16" width="32" height="24" rx="2"/><path d="M16 22h32M28 16v6M36 16v6"/></g></svg>';
	}

	function box_scale() {
		var most = 0;
		$.each( C.boxes, function( i, b ) {
			var across = ( parseFloat( b.l ) || 0 ) + ( parseFloat( b.w ) || 0 ) * 0.39;
			var up = ( parseFloat( b.h ) || 0 ) + ( parseFloat( b.w ) || 0 ) * 0.23;
			most = Math.max( most, across / 56, up / 44 );
		} );
		return most > 0 ? 1 / most : 1;
	}

	function tiles_html() {
		var pv = packs_value();
		var s = box_scale();
		var tiles = [];
		var known = '0' === pv || '' === pv || '-1' === pv || !! box( pv );
		var add = function( key, art, name, sub, extra, find, cls ) {
			var on = ( key === pv ) || ( '0' === key && ( '' === pv || ! known ) );
			tiles.push( '<button type="button" class="ecps-box' + ( on ? ' is-on' : '' ) + ( cls ? ' ' + cls : '' ) + '" role="radio" aria-checked="' + ( on ? 'true' : 'false' ) + '" tabindex="' + ( on ? '0' : '-1' ) + '" data-ecps-pack="' + esc( key ) + '"' + ( find ? ' data-ecps-find="' + esc( find ) + '"' : '' ) + '>' +
				'<span class="ecps-box-art">' + art + '</span>' +
				'<span class="ecps-box-name">' + esc( name ) + '</span>' +
				'<span class="ecps-box-sub">' + esc( sub ) + '</span>' + ( extra || '' ) + '</button>' );
		};
		add( '0', tile_icon( 'auto' ), T.auto, C.boxes.length ? T.auto_sub : T.auto_none, '', '', 'is-auto' );
		$.each( C.boxes, function( i, b ) {
			var f = fit( b );
			var sub = size_text( [ b.l, b.w, b.h ] ) + ( b.max > 0 ? ' · ' + sp( T.holds, with_unit( b.max, C.units.weight ) ) : '' );
			var type = 'envelope' === b.type ? T.envelope : ( 'soft' === b.type ? T.soft : '' );
			var chip = 'unknown' === f ? '<span class="ecps-fit is-unknown">' + esc( T.no_size ) + '</span>' : '<span class="ecps-fit is-' + f + '">' + esc( T[ f ] ) + '</span>';
			if ( parseInt( b.off, 10 ) ) {
				chip += '<span class="ecps-fit is-off">' + esc( T.off ) + '</span>';
			}
			var art = '<svg viewBox="0 0 64 52" aria-hidden="true" focusable="false">' + box_shape( parseFloat( b.l ) || 0, parseFloat( b.w ) || 0, parseFloat( b.h ) || 0, s, 64, 52 ) + '</svg>';
			add( String( b.id ), art, b.label, ( type ? type + ' · ' : '' ) + sub, chip, ( b.label + ' ' + sub ).toLowerCase(), 'is-' + f );
		} );
		add( '-1', tile_icon( 'own' ), T.own, T.own_sub, '', '', 'is-own' );
		return tiles.join( '' );
	}

	function paint_tiles( keep_focus ) {
		var $grid = $( '#ecps_boxes' );
		if ( ! $grid.length || ! el( 'packs_in' ) ) {
			return;
		}
		var focused = keep_focus && document.activeElement && $( document.activeElement ).closest( '#ecps_boxes' ).length ? $( document.activeElement ).attr( 'data-ecps-pack' ) : null;
		$grid.html( tiles_html() ).prop( 'hidden', false );
		$( '#ecps_packs_list' ).prop( 'hidden', true );
		$( '#ecps_packs_label' ).prop( 'hidden', false );
		$( '#ecps_boxfind' ).prop( 'hidden', C.boxes.length <= ( parseInt( C.search, 10 ) || 8 ) );
		filter_tiles();
		if ( null !== focused ) {
			$grid.find( '[data-ecps-pack="' + focused + '"]' ).trigger( 'focus' );
		}
	}

	function filter_tiles() {
		var q = $.trim( String( $( '#ecps_boxfind_input' ).val() || '' ) ).toLowerCase();
		var shown = 0;
		$( '#ecps_boxes .ecps-box[data-ecps-find]' ).each( function() {
			var hit = ! q || -1 !== String( $( this ).attr( 'data-ecps-find' ) ).indexOf( q );
			$( this ).prop( 'hidden', ! hit && ! $( this ).hasClass( 'is-on' ) );
			shown += hit ? 1 : 0;
		} );
		var $none = $( '#ecps_boxfind_none' );
		if ( ! $none.length ) {
			$none = $( '<p class="ecps-hint" id="ecps_boxfind_none" role="status"/>' ).insertAfter( '#ecps_boxfind' );
		}
		$none.text( q && ! shown ? T.no_box_found : '' ).prop( 'hidden', ! ( q && ! shown ) );
	}

	function pick_box( key, focus ) {
		var select = el( 'packs_in' );
		if ( ! select ) {
			return;
		}
		if ( ! $( select ).find( 'option[value="' + key + '"]' ).length ) {
			var b = box( key );
			$( select ).append( $( '<option/>' ).val( key ).text( b ? b.label : key ) );
		}
		if ( String( select.value ) !== String( key ) ) {
			$( select ).val( key ).trigger( 'change' );
		}
		paint_tiles( false );
		if ( focus ) {
			$( '#ecps_boxes [data-ecps-pack="' + key + '"]' ).trigger( 'focus' );
		}
		var b2 = box( key );
		$( '#ecps_said' ).text( sp( T.picked, '-1' === key ? T.own : ( b2 ? b2.label : T.auto ) ) );
	}

	/* ---------- How shipping is charged ( D5 ) ---------- */

	function paint_charges() {
		var is_free = free();
		$( 'input[data-ecps-charge]' ).each( function() {
			this.checked = ( 'free' === this.value ) === is_free;
			$( this ).closest( '.ecps-choice' ).toggleClass( 'is-on', this.checked );
		} );
		var fees = num( 'handling_price' ) > 0 || num( 'handling_price_each' ) > 0;
		$( '#ecps_free_fee' ).prop( 'hidden', ! ( is_free && fees ) );
	}

	function set_charge( value ) {
		var box_node = el( 'exclude_shippable_calculation' );
		if ( ! box_node ) {
			return;
		}
		var want = 'free' === value;
		if ( !! box_node.checked !== want ) {
			box_node.checked = want;
			$( box_node ).trigger( 'change' );
		}
		paint();
	}

	function show_fees( open, focus ) {
		$( '#ecps_fees' ).prop( 'hidden', ! open );
		$( '#ecps_addfee' ).prop( 'hidden', open ).attr( 'aria-expanded', open ? 'true' : 'false' );
		if ( focus ) {
			( open ? $( '#handling_price' ) : $( '#ecps_addfee' ) ).trigger( 'focus' );
		}
	}

	function clear_fees() {
		$.each( [ 'handling_price', 'handling_price_each' ], function( i, id ) {
			var node = el( id );
			if ( node && '' !== node.value ) {
				node.value = '';
				$( node ).trigger( 'input' ).trigger( 'change' );
			}
		} );
		show_fees( false, true );
		paint();
	}

	/* ---------- "+ Add a box" ---------- */

	function box_dialog() {
		return el( 'ecps_box_dialog' );
	}

	function open_box_dialog() {
		var d = box_dialog();
		if ( ! d ) {
			return;
		}
		$( '#ecps_box_label, #ecps_box_length, #ecps_box_width, #ecps_box_height, #ecps_box_weight, #ecps_box_max' ).val( '' );
		$( 'input[name="ecps_box_type"][value="box"]' ).prop( 'checked', true );
		/* A first guess: the product's own packed size, so a box made for it fits it. */
		if ( has_size() ) {
			var s = size();
			$( '#ecps_box_length' ).val( clean( s[ 0 ] ) );
			$( '#ecps_box_width' ).val( clean( s[ 1 ] ) );
			$( '#ecps_box_height' ).val( clean( s[ 2 ] ) );
		}
		$( '#ecps_box_error' ).prop( 'hidden', true ).text( '' );
		if ( 'function' === typeof d.showModal ) {
			d.showModal();
		} else {
			d.setAttribute( 'open', 'open' );
		}
		$( '#ecps_box_label' ).trigger( 'focus' );
	}

	function close_box_dialog() {
		var d = box_dialog();
		if ( d && d.open ) {
			if ( 'function' === typeof d.close ) {
				d.close();
			} else {
				d.removeAttribute( 'open' );
			}
		}
		$( '#ecps_add_box' ).trigger( 'focus' );
	}

	function save_box() {
		var type = String( $( 'input[name="ecps_box_type"]:checked' ).val() || 'box' );
		var dims = $.map( [ 'length', 'width', 'height' ], function( k ) {
			return parseFloat( String( $( '#ecps_box_' + k ).val() || '' ).replace( ',', '.' ) ) || 0;
		} );
		var needs = 'soft' === type ? 2 : 3;
		if ( dims.slice( 0, needs ).some( function( n ) { return ! ( n > 0 ); } ) ) {
			$( '#ecps_box_error' ).text( T.box_size_needed ).prop( 'hidden', false );
			$( '#ecps_box_' + ( dims[ 0 ] > 0 ? ( dims[ 1 ] > 0 ? 'height' : 'width' ) : 'length' ) ).trigger( 'focus' );
			return;
		}
		var $btn = $( '#ecps_box_save' );
		var label = $btn.text();
		$btn.prop( 'disabled', true ).text( T.saving );
		$.post( C.ajax, {
			action: 'ecv2_packages_box_save',
			nonce: C.boxNonce,
			box: JSON.stringify( {
				package_id: 0,
				label: $.trim( String( $( '#ecps_box_label' ).val() || '' ) ),
				package_type: type,
				length: dims[ 0 ],
				width: dims[ 1 ],
				height: dims[ 2 ],
				box_weight: parseFloat( String( $( '#ecps_box_weight' ).val() || '' ).replace( ',', '.' ) ) || 0,
				max_weight: parseFloat( String( $( '#ecps_box_max' ).val() || '' ).replace( ',', '.' ) ) || 0,
				is_active: 1
			} )
		} ).done( function( r ) {
			if ( ! r || ! r.success || ! r.data || ! Array.isArray( r.data.boxes ) ) {
				$( '#ecps_box_error' ).text( ( r && r.data && r.data.message ) ? r.data.message : T.box_error ).prop( 'hidden', false );
				return;
			}
			var newest = null;
			var chosen = packs_value();
			var list = [];
			$.each( r.data.boxes, function( i, b ) {
				var row = {
					id: parseInt( b.package_id, 10 ),
					label: String( b.label || '' ),
					type: String( b.package_type || 'box' ),
					l: parseFloat( b.length ) || 0,
					w: parseFloat( b.width ) || 0,
					h: parseFloat( b.height ) || 0,
					empty: parseFloat( b.box_weight ) || 0,
					max: parseFloat( b.max_weight ) || 0,
					off: parseInt( b.is_active, 10 ) ? 0 : 1
				};
				if ( ! newest || row.id > newest.id ) {
					newest = row;
				}
				if ( ! row.off || String( row.id ) === chosen ) {
					list.push( row );
				}
			} );
			C.boxes = list;
			close_box_dialog();
			if ( newest ) {
				pick_box( String( newest.id ), true );
			}
			if ( window.ecdv2 && 'function' === typeof window.ecdv2.toast ) {
				window.ecdv2.toast( T.box_saved, 'success' );
			}
		} ).fail( function() {
			$( '#ecps_box_error' ).text( T.box_error ).prop( 'hidden', false );
		} ).always( function() {
			$btn.prop( 'disabled', false ).text( label );
		} );
	}

	/* ---------- What a shopper pays ( PR 2, D2 ) ---------- */

	var cost = { seq: 0, timer: 0, xhr: null, seen: false, answer: null, sig: '', asked: '', asking: false, failed: false, announce: false };

	function qty() {
		var node = el( 'ecps_qty' );
		var max = parseInt( C.qtyMax, 10 ) || 99;
		var n = node ? parseInt( node.value, 10 ) : 1;
		return isFinite( n ) ? Math.max( 1, Math.min( max, n ) ) : 1;
	}

	/* The product as typed: what the price is worked out from. */
	function typed() {
		var zone = el( 'shipping_restriction' );
		return {
			price    : num( 'price' ),
			weight   : num( 'weight' ),
			length   : num( 'length' ),
			width    : num( 'width' ),
			height   : num( 'height' ),
			quantity : qty(),
			zone     : zone ? ( parseInt( zone.value, 10 ) || 0 ) : 0
		};
	}

	function signature( t ) {
		return [ t.price, t.weight, t.length, t.width, t.height, t.quantity, t.zone ].join( '|' );
	}

	/* The product's handling fees for this many ( ec_cart::get_handling_total(): once a product, plus each item's ). */
	function handling( q ) {
		return num( 'handling_price' ) + num( 'handling_price_each' ) * q;
	}

	/* none | off | partner | free | fraktjakt | noplaces | unready | live | own */
	function cost_mode() {
		if ( ! ships() ) {
			return 'none';
		}
		if ( 'none' === C.way ) {
			return 'off';
		}
		if ( C.partner ) {
			return 'partner';
		}
		if ( free() ) {
			return 'free';
		}
		if ( 'fraktjakt' === C.way ) {
			return 'fraktjakt';
		}
		if ( ! ( parseInt( C.places, 10 ) > 0 ) ) {
			return 'noplaces';
		}
		if ( 'live' === C.way ) {
			return C.liveOk ? 'live' : 'unready';
		}
		return 'own';
	}

	function cart_text( t ) {
		var parts = [ 1 === t.quantity ? T.item_one : sp( T.item_many, t.quantity ) ];
		var each = t.weight || C['default'];
		if ( each > 0 ) {
			var total = with_unit( each * t.quantity, C.units.weight );
			parts.push( t.weight ? total : sp( T.weight_default, total ) );
		}
		if ( t.price > 0 ) {
			parts.push( money( t.price * t.quantity ) );
		}
		return parts.join( ' · ' );
	}

	/* One place's rates, as a shopper sees them ( the product's handling added to every rate that charges ). */
	function rates_html( place, fee ) {
		if ( ! place ) {
			return '<li class="ecps-rate is-wait"><span class="ecps-rate-name">' + esc( T.working ) + '</span></li>';
		}
		if ( place.blocked && ! ( place.rates && place.rates.length ) ) {
			return '<li class="ecps-rate is-blocked"><span class="ecps-rate-name">' + esc( place.blocked ) + '</span></li>';
		}
		if ( ! place.rates || ! place.rates.length ) {
			return '<li class="ecps-rate is-blocked"><span class="ecps-rate-name">' + esc( T.no_rate ) + '</span></li>';
		}
		var html = '';
		$.each( place.rates, function( i, r ) {
			var amount = parseFloat( r.amount ) || 0;
			if ( amount > 0 && 'free' !== r.id ) {
				amount += fee;
			}
			html += '<li class="ecps-rate' + ( amount > 0 ? '' : ' is-free' ) + '"' + ( r.place ? ' title="' + esc( r.place ) + '"' : '' ) + '>' +
				'<span class="ecps-rate-name">' + esc( r.label ) + '</span>' +
				'<b class="ecps-rate-price">' + esc( amount > 0 ? money( amount ) : T.free ) + '</b></li>';
		} );
		return html;
	}

	function lowest( place, fee ) {
		var best = null;
		$.each( ( place && place.rates ) || [], function( i, r ) {
			var a = parseFloat( r.amount ) || 0;
			a = ( a > 0 && 'free' !== r.id ) ? a + fee : a;
			best = ( null === best || a < best ) ? a : best;
		} );
		return best;
	}

	/* The one refusal every place gave ( no rates anywhere ), '' when they differ or one is priced. */
	function shared_block() {
		var places = cost.answer && cost.answer.places ? cost.answer.places : [];
		var text = '';
		var same = places.length > 1;
		$.each( places, function( i, place ) {
			if ( ( place.rates && place.rates.length ) || ! place.blocked || ( '' !== text && text !== place.blocked ) || 'not_asked' === place.live ) {
				same = false;
				return false;
			}
			text = place.blocked;
		} );
		return same ? text : '';
	}

	function say( text ) {
		$( '#ecps_said' ).text( '' );
		setTimeout( function() {
			$( '#ecps_said' ).text( text );
		}, 60 );
	}

	/* Draws the panel from what is typed and the last answer ( no request ). */
	function paint_cost() {
		var $panel = $( '#ecps_cost' );
		if ( ! $panel.length ) {
			return;
		}
		var mode = cost_mode();
		var t = typed();
		var fee = handling( t.quantity );
		var note = '';
		$panel.attr( 'data-mode', mode );
		$( '#ecps_cart_text' ).text( cart_text( t ) );
		$( '#ecps_cost [data-ecps-qty="-1"]' ).prop( 'disabled', t.quantity <= 1 );
		$( '#ecps_cost [data-ecps-qty="1"]' ).prop( 'disabled', t.quantity >= ( parseInt( C.qtyMax, 10 ) || 99 ) );
		if ( 'off' === mode ) {
			note = T.off_note;
		} else if ( 'partner' === mode ) {
			note = sp( T.partner_note, C.partner );
		} else if ( 'free' === mode ) {
			note = fee > 0 ? sp( T.ships_free_fee, money( fee ) ) : T.ships_free_note;
		} else if ( 'fraktjakt' === mode ) {
			note = T.fraktjakt_note;
		} else if ( 'noplaces' === mode ) {
			note = T.no_places;
		} else if ( 'unready' === mode ) {
			note = T.live_unready;
		} else if ( cost.failed ) {
			note = T.error;
		} else if ( ! cost.asking && shared_block() ) {
			note = shared_block(); /* every place says the same ( no live source connected, shipping off ): once */
		}
		$( '#ecps_cost_note' ).text( note ).prop( 'hidden', ! note ).toggleClass( 'is-error', cost.failed && ( 'own' === mode || 'live' === mode ) ).toggleClass( 'is-warn', ! cost.failed && ! cost.asking && '' !== note && note === shared_block() );
		var shared = '' !== note && ! cost.failed && ! cost.asking && note === shared_block();
		var priced = ( 'own' === mode || 'live' === mode ) && ! shared;
		$( '#ecps_places' ).prop( 'hidden', ! priced );
		$( '#ecps_ask' ).prop( 'hidden', 'live' !== mode );
		$( '#ecps_cost_fee' ).text( priced && fee > 0 ? sp( T.with_handling, money( fee ) ) : '' ).prop( 'hidden', ! ( priced && fee > 0 ) );
		var live = 'live' === mode;
		var stale = live && '' !== cost.asked && cost.asked !== signature( t );
		if ( live ) {
			$( '#ecps_ask_btn' ).text( cost.asking ? T.asking : ( '' !== cost.asked ? T.ask_again : T.ask ) ).prop( 'disabled', cost.asking ).attr( 'aria-busy', cost.asking ? 'true' : 'false' );
			$( '#ecps_ask_stale' ).remove();
			if ( stale ) {
				$( '<span class="ecps-tag is-warn" id="ecps_ask_stale">' + esc( T.stale ) + '</span>' ).insertAfter( '#ecps_ask_btn' );
			}
		}
		$( '#ecps_places' ).toggleClass( 'is-stale', stale ).attr( 'aria-busy', cost.asking ? 'true' : 'false' );
		if ( ! priced ) {
			return;
		}
		$( '#ecps_places [data-ecps-place]' ).each( function() {
			var i = parseInt( $( this ).attr( 'data-ecps-place' ), 10 );
			var place = cost.answer && cost.answer.places ? cost.answer.places[ i ] : null;
			var html;
			if ( live && ( ! cost.answer || 'asked' !== cost.answer.live ) && ! ( place && place.blocked && 'not_asked' !== place.live ) ) {
				html = '<li class="ecps-rate is-wait"><span class="ecps-rate-name">' + esc( cost.asking ? T.asking : T.not_asked ) + '</span></li>';
			} else {
				html = rates_html( place, fee );
			}
			$( this ).find( '.ecps-rates' ).html( html );
		} );
	}

	function request( live ) {
		var t = typed();
		var seq = ++cost.seq;
		if ( cost.xhr && cost.xhr.abort ) {
			cost.xhr.abort();
		}
		cost.asking = !! live;
		cost.failed = false;
		$( '#ecps_cost' ).addClass( 'is-busy' );
		paint_cost();
		cost.xhr = $.post( C.ajax, {
			action     : 'ecv2_product_shipping_price',
			nonce      : C.nonce,
			product_id : C.product,
			price      : t.price,
			weight     : t.weight,
			length     : t.length,
			width      : t.width,
			height     : t.height,
			quantity   : t.quantity,
			zone       : t.zone,
			live       : live ? 1 : 0
		} ).done( function( r ) {
			if ( seq !== cost.seq ) {
				return;
			}
			if ( ! r || ! r.success || ! r.data ) {
				cost.failed = true;
				return;
			}
			cost.answer = r.data;
			cost.sig = signature( t );
			if ( live ) {
				cost.asked = cost.sig;
			}
			if ( live || cost.announce ) {
				var words = [];
				$.each( cost.answer.places || [], function( i, place ) {
					var best = lowest( place, handling( t.quantity ) );
					words.push( place.label + ': ' + ( null === best ? ( place.blocked || T.no_rate ) : ( best > 0 ? money( best ) : T.free ) ) );
				} );
				say( sp( T.rates_said, words.join( '; ' ) ) );
			}
		} ).fail( function( x, status ) {
			if ( 'abort' !== status && seq === cost.seq ) {
				cost.failed = true;
			}
		} ).always( function() {
			if ( seq !== cost.seq ) {
				return;
			}
			cost.asking = false;
			cost.announce = false;
			cost.xhr = null;
			$( '#ecps_cost' ).removeClass( 'is-busy' );
			paint_cost();
		} );
	}

	/* The store's own rates are worked out as the boxes change, once the panel has been in view; carriers wait for the button. */
	function schedule( wait ) {
		paint_cost();
		if ( ! cost.seen || 'own' !== cost_mode() ) {
			return;
		}
		var t = typed();
		if ( cost.answer && cost.sig === signature( t ) && ! cost.failed ) {
			return;
		}
		clearTimeout( cost.timer );
		cost.timer = setTimeout( function() {
			request( false );
		}, undefined === wait ? 350 : wait );
	}

	function watch_cost() {
		var node = el( 'ecps_cost' );
		if ( ! node ) {
			return;
		}
		var start = function() {
			if ( ! cost.seen ) {
				cost.seen = true;
				schedule( 0 );
			}
		};
		if ( 'IntersectionObserver' in window ) {
			var seen = new window.IntersectionObserver( function( entries ) {
				$.each( entries, function( i, entry ) {
					if ( entry.isIntersecting ) {
						seen.disconnect();
						start();
					}
				} );
			} );
			seen.observe( node );
		} else {
			start();
		}
	}

	function step_qty( by ) {
		var node = el( 'ecps_qty' );
		if ( ! node ) {
			return;
		}
		node.value = String( Math.max( 1, Math.min( parseInt( C.qtyMax, 10 ) || 99, qty() + by ) ) );
		cost.announce = true;
		schedule( 200 );
	}

	/* ---------- Customs ( PR 3, D8 ) ---------- */

	var cus = { busy: false, undo: null, shown: null, typing: false };

	function val( id ) {
		var node = el( id );
		return node ? $.trim( String( node.value || '' ) ) : '';
	}

	/* Sets one of the editor's own boxes as typing would, so the customs save sees it. */
	function set_val( id, value ) {
		var node = el( id );
		if ( ! node ) {
			return;
		}
		node.value = value;
		$( node ).trigger( 'input' ).trigger( 'change' );
	}

	function hs_digits( code ) {
		return String( code || '' ).replace( /\D/g, '' );
	}

	/* What the typed code says: the chapter it is in, too few digits, a national chapter, or no chapter at all. */
	function hs_check() {
		var K = C.customs || {};
		var chapters = K.chapters || {};
		var digits = hs_digits( val( 'hs_code' ) );
		if ( ! digits ) {
			return { tone: '', text: '' };
		}
		var ch = digits.substr( 0, 2 );
		if ( digits.length >= 2 && ( '98' === ch || '99' === ch ) ) {
			return { tone: 'warn', text: T.hs_national };
		}
		if ( digits.length >= 2 && ! Object.prototype.hasOwnProperty.call( chapters, ch ) ) {
			return { tone: 'warn', text: sp( T.hs_unknown, ch ) };
		}
		var named = digits.length >= 2 ? sp( T.hs_chapter, ch, chapters[ ch ] ) : '';
		if ( digits.length < 6 ) {
			return { tone: 'short', text: T.hs_short, chapter: named };
		}
		return { tone: 'ok', text: named };
	}

	/* The group's line: what is set, else whether any order needs it. */
	function customs_summary() {
		var K = C.customs || {};
		var hs = val( 'hs_code' );
		var desc = val( 'customs_description' );
		var node = el( 'country_of_origin' );
		var origin = node ? String( node.value || '' ) : '';
		if ( ! hs && ! desc && ! origin ) {
			return false === K.abroad ? T.cus_home : T.cus_empty;
		}
		var parts = [ hs ? sp( T.cus_hs, hs ) : T.cus_no_hs ];
		var made = origin && node ? $.trim( $( node ).find( 'option:selected' ).text() ) : String( K.origin || '' );
		if ( made ) {
			parts.push( sp( T.cus_made, made ) );
		}
		return parts.join( ' · ' );
	}

	function hide_ai() {
		$( '#ecps_hs_ai' ).prop( 'hidden', true ).removeClass( 'is-error' ).empty();
		cus.shown = null;
		cus.undo = null;
	}

	function paint_customs() {
		if ( ! el( 'ecdv2_ship_customs' ) ) {
			return;
		}
		$( '#ecdv2_customs_sum' ).text( customs_summary() );
		var check = hs_check();
		var text = check.text;
		var tone = check.tone;
		/* Too few digits is said once the box is left; while typing, the chapter so far. */
		if ( 'short' === tone ) {
			if ( cus.typing ) {
				text = check.chapter || '';
				tone = text ? 'ok' : '';
			} else {
				tone = 'warn';
			}
		}
		/* A suggestion's note goes once the code is no longer the one suggested; while it shows, it names the chapter itself. */
		if ( cus.shown && hs_digits( val( 'hs_code' ) ) !== hs_digits( cus.shown ) ) {
			hide_ai();
		}
		if ( cus.shown ) {
			text = '';
		}
		$( '#ecps_hs_check' ).text( text ).prop( 'hidden', ! text ).attr( 'class', 'ecps-hs-check' + ( tone ? ' is-' + tone : '' ) );
		$( '#hs_code' ).attr( 'aria-describedby', text ? 'ecps_hs_check' : null );
	}

	function show_ai( d, filled ) {
		var look = ( C.customs && C.customs.lookup ) || {};
		var html = '<div class="ecps-hs-ai-head"><span class="ecdv2-ai-spark" aria-hidden="true"></span><b class="ecps-hs-ai-code">' + esc( d.code ) + '</b>';
		if ( d.chapter_name ) {
			html += '<span class="ecps-hs-ai-ch">' + esc( sp( T.hs_chapter, d.chapter, d.chapter_name ) ) + '</span>';
		}
		html += '</div>';
		if ( d.covers ) {
			html += '<p class="ecps-hs-ai-covers">' + esc( sp( T.covers, d.covers ) ) + '</p>';
		}
		html += '<p class="ecps-hs-ai-note">' + esc( T.suggested ) + ( filled ? ' ' + esc( T.suggested_desc ) : '' ) + '</p>';
		html += '<div class="ecps-hs-ai-acts">';
		if ( look.url ) {
			html += '<a href="' + esc( look.url ) + '" target="_blank" rel="noopener">' + esc( sp( T.check_in, look.name ) ) + '</a>';
		}
		html += '<button type="button" class="ecps-hs-undo" id="ecps_hs_undo">' + esc( T.undo ) + '</button></div>';
		$( '#ecps_hs_ai' ).removeClass( 'is-error' ).html( html ).prop( 'hidden', false );
		cus.shown = d.code;
	}

	function show_ai_error( message ) {
		$( '#ecps_hs_ai' ).addClass( 'is-error' ).html( '<p class="ecps-hs-ai-note">' + esc( message ) + '</p>' ).prop( 'hidden', false );
		cus.shown = null;
		cus.undo = null;
		say( message );
	}

	function undo_ai() {
		var before = cus.undo;
		cus.shown = null;
		cus.undo = null;
		if ( before ) {
			set_val( 'hs_code', before.hs );
			set_val( 'customs_description', before.desc );
		}
		hide_ai();
		paint_customs();
		say( T.undone );
		$( el( 'ecps_hs_suggest' ) || el( 'hs_code' ) ).trigger( 'focus' );
	}

	/* "Suggest a code": the site's AI, only when pressed. It fills the code ( and What it is when empty ), marked to check. */
	function suggest() {
		if ( cus.busy || ! C.customs || ! C.customs.ai ) {
			return;
		}
		var $b = $( '#ecps_hs_suggest' );
		var before = {
			hs   : el( 'hs_code' ) ? String( el( 'hs_code' ).value || '' ) : '',
			desc : el( 'customs_description' ) ? String( el( 'customs_description' ).value || '' ) : ''
		};
		cus.busy = true;
		$b.addClass( 'is-busy' ).attr( 'aria-busy', 'true' ).find( '.ecps-hs-suggest-t' ).text( T.suggesting );
		$.post( C.ajax, {
			action     : 'ecv2_product_customs_suggest',
			nonce      : C.nonce,
			product_id : C.product,
			page       : JSON.stringify( { title: val( 'title' ), customs: $.trim( before.desc ) } )
		} ).done( function( r ) {
			if ( r && r.success && r.data && r.data.code ) {
				var filled = false;
				cus.shown = null;
				set_val( 'hs_code', r.data.code );
				if ( r.data.description && ! $.trim( before.desc ) ) {
					set_val( 'customs_description', r.data.description );
					filled = true;
				}
				show_ai( r.data, filled );
				cus.undo = before;
				say( sp( T.suggest_said, r.data.code ) );
			} else {
				show_ai_error( ( r && r.data && r.data.message ) ? r.data.message : T.suggest_failed );
			}
		} ).fail( function() {
			show_ai_error( T.suggest_failed );
		} ).always( function() {
			cus.busy = false;
			$b.removeClass( 'is-busy' ).removeAttr( 'aria-busy' ).find( '.ecps-hs-suggest-t' ).text( T.suggest );
			paint_customs();
		} );
	}

	/* ---------- Painting ---------- */

	function paint() {
		if ( ! cfg() ) {
			return;
		}
		var warn = warning();
		$( '#ecps_warn' ).text( warn ).prop( 'hidden', ! warn );
		$( '#ecps_size_tag' ).toggleClass( 'is-warn', !! C.size && ! has_size() && ships() && ! free() );
		paint_iso();
		paint_charges();
		paint_tiles( true );
		paint_cost();
		paint_customs();
	}

	function init() {
		if ( ! cfg() ) {
			return;
		}
		paint();
		var watched = '#weight, #length, #width, #height, #handling_price, #handling_price_each, #is_shippable, #exclude_shippable_calculation, #packs_in';
		var timer = 0;
		$( document ).on( 'input change', watched, function() {
			clearTimeout( timer );
			timer = setTimeout( paint, 120 );
		} );
		/* PR 2: what a shopper pays follows the boxes ( the price is in Pricing, the zone limit in Where it goes ). */
		$( document ).on( 'input change', watched + ', #price, #shipping_restriction', function() {
			schedule();
		} );
		$( document ).on( 'input', '#ecps_qty', function() {
			schedule( 250 );
		} );
		$( document ).on( 'change', '#ecps_qty', function() {
			this.value = String( qty() );
			cost.announce = true;
			schedule( 0 );
		} );
		$( document ).on( 'keydown', '#ecps_qty', function( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				$( this ).trigger( 'change' );
			}
		} );
		$( document ).on( 'click', '#ecps_cost [data-ecps-qty]', function() {
			step_qty( parseInt( $( this ).attr( 'data-ecps-qty' ), 10 ) || 0 );
		} );
		$( document ).on( 'click', '#ecps_ask_btn', function() {
			if ( 'live' === cost_mode() && ! cost.asking ) {
				request( true );
			}
		} );
		watch_cost();
		/* PR 3: customs. */
		$( document ).on( 'input change', '#hs_code, #customs_description, #country_of_origin', paint_customs );
		$( document ).on( 'focus', '#hs_code', function() {
			cus.typing = true;
			paint_customs();
		} );
		$( document ).on( 'blur', '#hs_code', function() {
			cus.typing = false;
			paint_customs();
		} );
		$( document ).on( 'click', '#ecps_hs_suggest', suggest );
		$( document ).on( 'click', '#ecps_hs_undo', undo_ai );
		$( document ).on( 'change', 'input[data-ecps-charge]', function() {
			if ( this.checked ) {
				set_charge( this.value );
			}
		} );
		$( document ).on( 'click', '#ecps_boxes [data-ecps-pack]', function() {
			pick_box( String( $( this ).attr( 'data-ecps-pack' ) ), true );
		} );
		/* Radios: arrows choose the next or the one before ( Home, End ), as native radio buttons do. */
		$( document ).on( 'keydown', '#ecps_boxes [data-ecps-pack]', function( e ) {
			var keys = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1, Home: 'first', End: 'last' };
			if ( ! keys.hasOwnProperty( e.key ) ) {
				return;
			}
			e.preventDefault();
			var $all = $( '#ecps_boxes [data-ecps-pack]' ).filter( ':visible' );
			var at = $all.index( this );
			var go = keys[ e.key ];
			var next = 'first' === go ? 0 : ( 'last' === go ? $all.length - 1 : ( at + go + $all.length ) % $all.length );
			pick_box( String( $all.eq( next ).attr( 'data-ecps-pack' ) ), true );
		} );
		$( document ).on( 'input', '#ecps_boxfind_input', filter_tiles );
		$( document ).on( 'click', '#ecps_addfee', function() {
			show_fees( true, true );
		} );
		$( document ).on( 'click', '#ecps_nofee', clear_fees );
		$( document ).on( 'click', '#ecps_add_box', open_box_dialog );
		$( document ).on( 'click', '[data-ecps-box-close]', close_box_dialog );
		$( document ).on( 'click', '#ecps_box_save', save_box );
		$( document ).on( 'keydown', '#ecps_box_dialog input', function( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				save_box();
			}
		} );
		$( document ).on( 'click', '#ecps_box_dialog', function( e ) {
			if ( e.target === this ) {
				close_box_dialog();
			}
		} );
		/* The add tile sits after the tiles, outside their radio group. */
		if ( C.canBoxes && el( 'ecps_boxes' ) && ! el( 'ecps_add_box' ) ) {
			$( '<button type="button" class="ecps-addbox" id="ecps_add_box" aria-haspopup="dialog"><span aria-hidden="true">+</span> ' + esc( T.add_box ) + '<span class="ecps-addbox-sub">' + esc( T.add_box_sub ) + '</span></button>' ).insertAfter( '#ecps_boxes' );
		}
		/* A Discard or a section saved again puts the boxes back: draw from them. */
		$( document ).on( 'ecdv2:saved', function() {
			paint();
		} );
	}

	$( init );

	return {
		line    : function() { return cfg() ? line() : ''; },
		warning : function() { return cfg() ? warning() : ''; },
		summary : function() { return cfg() ? summary() : ''; },
		customs_summary : function() { return ( cfg() && C.customs ) ? customs_summary() : ''; },
		paint   : paint,
		fit     : function( b ) { return cfg() ? fit( b ) : 'unknown'; }
	};
} )( window.jQuery );
