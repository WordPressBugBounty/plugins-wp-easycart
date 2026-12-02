/**
 * The product editor's Design section ( 6.0.9, the product design plan PR 1, D1–D3, D5, D6, D8 ): window.wpecBadge.
 *
 * The section's own inputs keep the ids the editor's save reads ( #tag_text, #tag_type, #tag_bg_color, #tag_text_color,
 * #image_hover_type, #image_effect_type ), so the save, the snapshot and Discard work as before. This script only sets them
 * ( firing change, so the section shows unsaved ) and draws what they mean: the badge's state, the readability of its colors,
 * the Classic card look's tiles and a live card.
 */
( function( $ ) {
	'use strict';

	var cfg = null;
	var T = {};
	var lastShape = 1;
	var lastWords = '';

	function node( id ) {
		return document.getElementById( id );
	}

	function val( id ) {
		var n = node( id );
		return n ? String( $( n ).val() || '' ) : '';
	}

	/* An input's value, firing change so the editor marks the section unsaved ( nothing when it already holds it ). */
	function setVal( id, value ) {
		var n = node( id );
		if ( ! n || String( $( n ).val() ) === String( value ) ) {
			return;
		}
		$( n ).val( value ).trigger( 'change' );
	}

	function fill( text, value ) {
		return String( text || '' ).replace( '%s', value ).replace( '%d', value );
	}

	function words() {
		return $.trim( val( 'tag_text' ) );
	}

	function shape() {
		var s = parseInt( val( 'tag_type' ), 10 ) || 0;
		return s >= 1 && s <= 4 ? s : 0;
	}

	function hover() {
		var h = parseInt( val( 'image_hover_type' ), 10 );
		return cfg && cfg.hovers && cfg.hovers[ h ] ? h : 4;
	}

	function frame() {
		var f = val( 'image_effect_type' );
		return 'border' === f || 'shadow' === f ? f : 'none';
	}

	/* ---------------------------------------------------------------- Colors */

	function cleanColor( value ) {
		var v = $.trim( String( value || '' ) ).replace( /^#/, '' ).toUpperCase();
		if ( /^[0-9A-F]{3}$/.test( v ) ) {
			v = v.charAt( 0 ) + v.charAt( 0 ) + v.charAt( 1 ) + v.charAt( 1 ) + v.charAt( 2 ) + v.charAt( 2 );
		}
		return /^[0-9A-F]{6}$/.test( v ) ? '#' + v : '';
	}

	function luminance( hex ) {
		var sum = 0;
		var weights = [ 0.2126, 0.7152, 0.0722 ];
		var i;
		var c;
		for ( i = 0; i < 3; i++ ) {
			c = parseInt( hex.substr( 1 + i * 2, 2 ), 16 ) / 255;
			c = c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
			sum += c * weights[ i ];
		}
		return sum;
	}

	function ratio( a, b ) {
		var la = luminance( a );
		var lb = luminance( b );
		return ( Math.max( la, lb ) + 0.05 ) / ( Math.min( la, lb ) + 0.05 );
	}

	/* wp_easycart_product_badge::colors(): an empty color is the Classic card's, the words in the color chosen; under 4.5:1 the line
	   says so and offers black or white ( suggest ), whichever reads better. */
	function colors() {
		var bgIn = cleanColor( val( 'tag_bg_color' ) );
		var fgIn = cleanColor( val( 'tag_text_color' ) );
		var bg = bgIn || cfg.classic_bg;
		var fg = fgIn || cfg.classic_fg;
		/* PR 3: the Modern storefront draws the design's colors until the badge has its own ( a badge color ). */
		if ( cfg.modern && ! bgIn ) {
			bg = cfg.modern.bg;
			fg = cfg.modern.fg;
		}
		var r = ratio( bg, fg );
		return {
			bg: bg,
			fg: fg,
			own: !! ( bgIn || fgIn ),
			ratio: r,
			readable: r >= cfg.target,
			suggest: ratio( bg, '#000000' ) >= ratio( bg, '#FFFFFF' ) ? '#000000' : '#FFFFFF',
			bad: ( '' !== $.trim( val( 'tag_bg_color' ) ) && ! bgIn ) || ( '' !== $.trim( val( 'tag_text_color' ) ) && ! fgIn )
		};
	}

	function ownColors() {
		return ! $( '#eclk_colors' ).prop( 'hidden' );
	}

	/* ---------------------------------------------------------------- Photos */

	/* The product's photos in order ( the Media section's gallery ), else the summary card's picture. */
	function photos() {
		var g = window.wpecMediaGallery;
		var list = [];
		if ( g && 'function' === typeof g.photos ) {
			$.each( g.photos() || [], function( i, p ) {
				if ( p && p.url && 'video' !== p.kind ) {
					list.push( p.url );
				}
			} );
			if ( list.length ) {
				return list;
			}
		}
		var src = $( '#ecdv2_pv_img img' ).attr( 'src' );
		return src ? [ src ] : [];
	}

	function needsPhoto( h ) {
		return -1 !== $.inArray( h, cfg.second_photo );
	}

	/* ---------------------------------------------------------------- Drawing */

	function badgeHtml( text, s, c ) {
		var span = $( '<span class="eclk-b"></span>' ).addClass( cfg.modern ? 'eclk-bm' : 'eclk-b' + s ).text( text );
		if ( 4 === s && ! cfg.modern ) {
			span.css( 'color', c.fg );
		} else {
			span.css( { background: c.bg, color: c.fg } );
		}
		return span;
	}

	function paintTiles( kind, current ) {
		var tiles = $( '[data-eclk-tile="' + kind + '"]' );
		var any = false;
		tiles.each( function() {
			var on = String( $( this ).attr( 'data-value' ) ) === String( current );
			any = any || on;
			$( this ).attr( { 'aria-checked': on ? 'true' : 'false', tabindex: on ? '0' : '-1' } );
		} );
		if ( ! any ) {
			tiles.first().attr( 'tabindex', '0' );
		}
	}

	function summaryLine() {
		var s = shape() || lastShape;
		var h = hover();
		var f = frame();
		var hname = cfg.hover_names[ h ] || '';
		return [
			fill( T.shape_sum, cfg.shape_names[ s ] || '' ),
			h === cfg.store_hover ? fill( T.as_store, hname ) : hname,
			'none' === f ? T.no_frame : fill( T.frame_sum, cfg.frame_names[ f ] || '' )
		].join( ' · ' );
	}

	function paint() {
		if ( ! cfg ) {
			return;
		}
		var w = words();
		var s = shape();
		var len = w.length;
		var c = colors();
		var shows = '' !== w && s > 0;
		var pics = photos();
		var h = hover();

		/* The words. */
		$( '#eclk_count' ).text( 0 === len ? T.count_none : fill( len > cfg.short ? T.count_long : T.count, len ) ).toggleClass( 'is-long', len > cfg.short );
		$( '#eclk_clear' ).prop( 'hidden', '' === val( 'tag_text' ) );
		$( '#eclk_hidden' ).prop( 'hidden', ! ( '' !== w && 0 === s ) );
		$( '[data-eclk-word]' ).each( function() {
			$( this ).attr( 'aria-pressed', $( this ).attr( 'data-eclk-word' ) === w ? 'true' : 'false' );
		} );

		/* The colors. */
		var own = ownColors();
		$( '#eclk_col_store' ).attr( 'aria-pressed', own ? 'false' : 'true' );
		$( '#eclk_col_own' ).attr( 'aria-pressed', own ? 'true' : 'false' );
		$( '[data-eclk-swatch]' ).each( function() {
			var hex = cleanColor( val( $( this ).attr( 'data-eclk-swatch' ) ) );
			if ( hex ) {
				this.value = hex.toLowerCase();
			}
		} );
		var line = $( '#eclk_contrast' ).empty().removeClass( 'is-ok is-hard is-bad' );
		if ( 4 === ( s || lastShape ) && ! cfg.modern ) {
			line.text( T.classy ).addClass( 'is-ok' );
		} else if ( own && c.bad ) {
			line.text( T.not_color ).addClass( 'is-bad' );
		} else if ( ! own ) {
			line.text( cfg.modern ? T.store_modern : T.store_look ).addClass( 'is-ok' );
		} else if ( ! c.readable ) {
			/* The words keep the color chosen; one click puts black or white words on the badge. */
			line.addClass( 'is-hard' ).append( $( '<span class="eclk-ratio"></span>' ).text( c.ratio.toFixed( 1 ) + ':1' ) ).append( document.createTextNode( ' ' + T.hard + ' ' ) ).append(
				$( '<button type="button" class="eclk-fix"></button>' ).attr( 'data-eclk-fix', c.suggest ).text( '#000000' === c.suggest ? T.use_black : T.use_white )
			);
		} else {
			line.addClass( 'is-ok' ).append( $( '<span class="eclk-ratio"></span>' ).text( c.ratio.toFixed( 1 ) + ':1' ) ).append( document.createTextNode( ' ' + T.readable ) );
		}

		/* The Classic card look. */
		paintTiles( 'shape', s || lastShape );
		paintTiles( 'hover', h );
		paintTiles( 'frame', frame() );
		$( '.eclk-tile-need' ).prop( 'hidden', pics.length > 1 );
		$( '[data-eclk-needs-photo]' ).toggleClass( 'is-dim', pics.length < 2 );
		var still = ( cfg.modern ? 'crossfade' === cfg.modern.hover : needsPhoto( h ) ) && pics.length < 2;
		$( '#eclk_photo_note' ).prop( 'hidden', ! still );
		if ( still ) {
			$( '#eclk_photo_note_text' ).text( fill( T.needs_photo, cfg.hover_names[ h ] || '' ) );
		}
		$( '#eclk_classic_sum' ).text( summaryLine() );

		/* The card. */
		var card = $( '#eclk_card' );
		var look = cfg.modern ? 'is-modern eclk-h-' + cfg.modern.hover + ' eclk-f-' + cfg.modern.frame : 'eclk-h-' + ( cfg.hovers[ h ] || 'none' ) + ' eclk-f-' + frame();
		card.attr( 'class', 'eclk-card ' + look + ( pics.length < 2 ? ' is-one-photo' : '' ) + ( pics.length ? '' : ' is-no-photo' ) );
		$( '#eclk_ph1' ).css( 'background-image', pics[ 0 ] ? 'url("' + pics[ 0 ].replace( /"/g, '%22' ) + '")' : '' );
		$( '#eclk_ph2' ).css( 'background-image', pics[ 1 ] ? 'url("' + pics[ 1 ].replace( /"/g, '%22' ) + '")' : '' );
		var badge = $( '#eclk_pv_badge' ).empty().prop( 'hidden', ! shows );
		if ( shows ) {
			badge.append( badgeHtml( w, s, c ) );
		}
		$( '#eclk_pv_name' ).text( $.trim( val( 'title' ) ) || T.no_title );
		$( '#eclk_pv_price' ).text( $.trim( $( '#ecdv2_pv_price' ).text() ) );
		$( '#eclk_pv_note' ).text( still ? T.pv_still : T.pv_hint );
		/* The summary column's card ( the editor drew it before this section's fields changed ). */
		window.wpecBadge.paintSmall( $( '#ecdv2_pv_badge' ) );
	}

	/* ---------------------------------------------------------------- Changes */

	function wordsChanged() {
		var w = words();
		var s = shape();
		if ( '' === lastWords && '' !== w && 0 === s ) {
			setVal( 'tag_type', lastShape ); /* words switch the badge on */
		} else if ( '' === w && s > 0 ) {
			lastShape = s;
			setVal( 'tag_type', 0 );
		}
		lastWords = w;
		paint();
	}

	function chooseTile( tile ) {
		var kind = $( tile ).attr( 'data-eclk-tile' );
		var value = $( tile ).attr( 'data-value' );
		if ( 'shape' === kind ) {
			lastShape = parseInt( value, 10 ) || 1;
			if ( '' !== words() ) {
				setVal( 'tag_type', lastShape );
			}
		} else if ( 'hover' === kind ) {
			setVal( 'image_hover_type', value );
		} else if ( 'frame' === kind ) {
			setVal( 'image_effect_type', value );
		}
		paint();
	}

	function bind() {
		$( document ).on( 'input change', '#tag_text', wordsChanged );

		$( document ).on( 'click', '[data-eclk-word]', function() {
			$( '#tag_text' ).val( $( this ).attr( 'data-eclk-word' ) ).trigger( 'input' ).trigger( 'change' );
		} );

		$( document ).on( 'click', '#eclk_clear', function() {
			$( '#tag_text' ).val( '' ).trigger( 'input' ).trigger( 'change' );
			$( '#tag_text' ).trigger( 'focus' );
		} );

		$( document ).on( 'click', '#eclk_show', function() {
			setVal( 'tag_type', lastShape );
			paint();
			$( '#tag_text' ).trigger( 'focus' );
		} );

		$( document ).on( 'click', '[data-eclk-colors]', function() {
			if ( 'own' === $( this ).attr( 'data-eclk-colors' ) ) {
				if ( '' === val( 'tag_bg_color' ) && '' === val( 'tag_text_color' ) ) {
					setVal( 'tag_bg_color', cfg.main );
					setVal( 'tag_text_color', cfg.main_fg );
				}
				$( '#eclk_colors' ).prop( 'hidden', false );
			} else {
				setVal( 'tag_bg_color', '' );
				setVal( 'tag_text_color', '' );
				$( '#eclk_colors' ).prop( 'hidden', true );
			}
			paint();
		} );

		$( document ).on( 'input change', '[data-eclk-swatch]', function() {
			setVal( $( this ).attr( 'data-eclk-swatch' ), String( this.value ).toUpperCase() );
			paint();
		} );

		$( document ).on( 'input change', '#tag_bg_color, #tag_text_color', paint );

		/* Hard to read: black or white words in one click ( the words' swatch then has the focus: the line is drawn again ). */
		$( document ).on( 'click', '[data-eclk-fix]', function() {
			setVal( 'tag_text_color', String( $( this ).attr( 'data-eclk-fix' ) ) );
			paint();
			$( '[data-eclk-swatch="tag_text_color"]' ).trigger( 'focus' );
		} );

		$( document ).on( 'click', '[data-eclk-tile]', function() {
			chooseTile( this );
		} );

		/* A radio group: the arrows move the choice ( and choose ), Home and End go to the ends. */
		$( document ).on( 'keydown', '[data-eclk-tile]', function( e ) {
			var keys = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1, Home: 'first', End: 'last' };
			var step = keys[ e.key ];
			if ( undefined === step ) {
				return;
			}
			e.preventDefault();
			var all = $( this ).closest( '[data-eclk-tiles]' ).find( '[data-eclk-tile]' );
			var at = all.index( this );
			var next = 'first' === step ? 0 : ( 'last' === step ? all.length - 1 : ( at + step + all.length ) % all.length );
			var tile = all.get( next );
			chooseTile( tile );
			tile.focus();
		} );

		$( document ).on( 'click', '#eclk_add_photo', function() {
			if ( window.ecdv2 && 'function' === typeof window.ecdv2.go_tab ) {
				window.ecdv2.go_tab( 'media' );
			}
		} );

		$( document ).on( 'input change', '#title', paint );
		/* After the editor has drawn the summary card's price. */
		$( document ).on( 'input change', '#price, #list_price', function() {
			window.setTimeout( paint, 0 );
		} );
		$( document ).on( 'ecmg:changed ecmg:drawn ecdv2:saved', function() {
			window.setTimeout( paint, 0 );
		} );
	}

	/* ---------------------------------------------------------------- Public */

	window.wpecBadge = {
		/* the folded section's line ( products-details-v2.js summaries.design ) */
		summary: function() {
			if ( ! cfg ) {
				return '';
			}
			var w = words();
			var h = hover();
			var first = '' === w ? T.summary_none : fill( shape() > 0 ? T.summary_badge : T.summary_off, w );
			if ( cfg.modern ) {
				return first; /* every card's hover is the design's */
			}
			var hname = cfg.hover_names[ h ] || '';
			return first + ' · ' + ( h === cfg.store_hover ? fill( T.as_store, hname ) : hname );
		},
		/* the summary column's card: the badge as the store draws it */
		paintSmall: function( $badge ) {
			if ( ! cfg || ! $badge || ! $badge.length ) {
				return false;
			}
			var w = words();
			if ( '' === w || 0 === shape() ) {
				$badge.prop( 'hidden', true );
				return true;
			}
			var c = colors();
			$badge.text( w ).css( 4 === shape() && ! cfg.modern ? { background: 'transparent', color: c.fg } : { background: c.bg, color: c.fg } ).prop( 'hidden', false );
			return true;
		},
		colors: function() {
			return cfg ? colors() : null;
		},
		ratio: ratio,
		paint: paint
	};

	$( function() {
		var data = node( 'eclk_data' );
		if ( ! data ) {
			return;
		}
		try {
			cfg = JSON.parse( data.textContent || '{}' );
		} catch ( err ) {
			cfg = null;
		}
		if ( ! cfg ) {
			return;
		}
		/* wp_localize_script() would send every number as text; this is JSON, but keep the ids numbers either way. */
		cfg.store_hover = parseInt( cfg.store_hover, 10 ) || 3;
		cfg.second_photo = $.map( cfg.second_photo || [], function( n ) {
			return parseInt( n, 10 );
		} );
		cfg.short = parseInt( cfg.short, 10 ) || 20;
		cfg.target = parseFloat( cfg.target ) || 4.5;
		T = cfg.text || {};
		lastShape = parseInt( cfg.shape, 10 ) || 1;
		if ( shape() > 0 ) {
			lastShape = shape();
		}
		lastWords = words();
		bind();
		paint();
	} );
}( jQuery ) );
