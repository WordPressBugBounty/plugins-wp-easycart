/*
 * WP EasyCart: the page design panel store managers see on store pages ( 6.0.9 ). Printed by wp_easycart_page_editor.
 *
 * The card style, quick view, photo height, column and photo height controls keep the ids the older panel had
 * ( ec_page_options_product_type … ), so live-editor.js previews them on the page as before. Saving goes through the
 * AJAX actions the older panel used; closing never saves ( it asks ). Everything is delegated: the cart's checkout steps
 * draw the panel again by AJAX.
 */
( function( $ ) {
	'use strict';

	var SIZES = [ 'desktop', 'laptop', 'tablet_wide', 'tablet', 'smartphone' ];
	var state = { dirty: false, busy: false, colors: '' };

	function panel() {
		return document.getElementById( 'wpec_pe' );
	}

	function launcher() {
		return document.getElementById( 'wpec_pe_launch' );
	}

	function word( key ) {
		var p = panel();
		var words = {};
		try {
			words = JSON.parse( ( p ? p.getAttribute( 'data-words' ) : '' ) || '{}' );
		} catch ( e ) {
			words = {};
		}
		return words[ key ] || '';
	}

	function val( id ) {
		var el = document.getElementById( id );
		return el ? String( el.value ) : '';
	}

	function find( selector ) {
		var p = panel();
		return p ? p.querySelector( selector ) : null;
	}

	/* The button and the panel live in <body> ( a theme's transformed or clipped container would hold a fixed panel
	   in place ). A cart drawn again by AJAX prints a new pair: the new one is kept. */
	function adopt() {
		[ 'wpec_pe_launch', 'wpec_pe', 'wpec_pc', 'wpec_po', 'wpec_pv' ].forEach( function( id ) {
			var all = Array.prototype.slice.call( document.querySelectorAll( '[id="' + id + '"]' ) );
			if ( ! all.length ) {
				return;
			}
			var fresh = all.filter( function( el ) {
				return el.parentNode !== document.body;
			} );
			var keep = fresh.length ? fresh[ fresh.length - 1 ] : all[ all.length - 1 ];
			all.forEach( function( el ) {
				if ( el !== keep && el.parentNode ) {
					el.parentNode.removeChild( el );
				}
			} );
			if ( keep.parentNode !== document.body ) {
				document.body.appendChild( keep );
				if ( 'wpec_pe' === id ) {
					state.dirty = false;
					state.colors = colors();
				}
			}
		} );
	}

	function colors() {
		return val( 'ec_option_details_main_color' ) + val( 'ec_option_details_second_color' );
	}

	function note( text, tone ) {
		var el = find( '.wpec-pe-note' );
		if ( ! el ) {
			return;
		}
		el.textContent = text || '';
		el.className = 'wpec-pe-note' + ( tone ? ' is-' + tone : '' );
	}

	function setDirty( on ) {
		state.dirty = !! on;
		var p = panel();
		if ( p ) {
			p.classList.toggle( 'is-dirty', state.dirty );
		}
		note( state.dirty ? word( 'unsaved' ) : '', state.dirty ? 'dirty' : '' );
	}

	function setBusy( on ) {
		state.busy = !! on;
		var p = panel();
		if ( ! p ) {
			return;
		}
		p.setAttribute( 'aria-busy', on ? 'true' : 'false' );
		Array.prototype.forEach.call( p.querySelectorAll( '.wpec-pe-foot button, .wpec-pe-status button' ), function( b ) {
			b.disabled = !! on;
		} );
	}

	/* The screen size the page is drawn at now ( head_content.php's breakpoints ). */
	function sizeNow() {
		var w = window.innerWidth || document.documentElement.clientWidth;
		if ( w >= 1140 ) {
			return 'desktop';
		}
		if ( w >= 990 ) {
			return 'laptop';
		}
		if ( w >= 768 ) {
			return 'tablet_wide';
		}
		if ( w >= 481 ) {
			return 'tablet';
		}
		return 'smartphone';
	}

	function markNow() {
		var p = panel();
		if ( ! p ) {
			return;
		}
		var now = sizeNow();
		Array.prototype.forEach.call( p.querySelectorAll( '.wpec-pe-size[data-size]' ), function( row ) {
			row.classList.toggle( 'is-now', row.getAttribute( 'data-size' ) === now );
		} );
	}

	function ask( on ) {
		var a = find( '.wpec-pe-ask' );
		var actions = find( '.wpec-pe-actions' );
		if ( a ) {
			a.hidden = ! on;
		}
		if ( actions ) {
			actions.hidden = !! on;
		}
		if ( on ) {
			note( '' );
			var first = a ? a.querySelector( 'button' ) : null;
			if ( first ) {
				first.focus();
			}
		} else if ( state.dirty ) {
			note( word( 'unsaved' ), 'dirty' );
		}
	}

	function open() {
		adopt();
		var p = panel();
		if ( ! p ) {
			return;
		}
		p.hidden = false;
		void p.offsetWidth; /* start the slide from the closed place */
		p.classList.add( 'is-open' );
		document.documentElement.classList.add( 'wpec-pe-open' );
		var l = launcher();
		if ( l ) {
			l.setAttribute( 'aria-expanded', 'true' );
		}
		if ( ! state.colors ) {
			state.colors = colors();
		}
		markNow();
		var title = document.getElementById( 'wpec_pe_title' );
		if ( title ) {
			try {
				title.focus( { preventScroll: true } );
			} catch ( e ) {
				title.focus();
			}
		}
	}

	function close( force ) {
		var p = panel();
		if ( ! p || p.hidden ) {
			return;
		}
		if ( state.dirty && ! force ) {
			ask( true );
			return;
		}
		ask( false );
		p.classList.remove( 'is-open' );
		document.documentElement.classList.remove( 'wpec-pe-open' );
		var l = launcher();
		if ( l ) {
			l.setAttribute( 'aria-expanded', 'false' );
			l.focus();
		}
		window.setTimeout( function() {
			if ( ! p.classList.contains( 'is-open' ) ) {
				p.hidden = true;
			}
		}, 220 );
	}

	/* A radio group of buttons: one is chosen, arrows move through them. */
	function choose( btn ) {
		var group = btn.closest( '[role="radiogroup"]' );
		if ( ! group ) {
			return;
		}
		Array.prototype.forEach.call( group.querySelectorAll( '[role="radio"]' ), function( b ) {
			var on = b === btn;
			b.setAttribute( 'aria-checked', on ? 'true' : 'false' );
			b.tabIndex = on ? 0 : -1;
			b.classList.toggle( 'is-on', on );
		} );
		if ( btn.hasAttribute( 'data-type' ) ) {
			var hint = document.getElementById( 'wpec_pe_type_hint' );
			if ( hint ) {
				hint.textContent = btn.getAttribute( 'title' ) || '';
			}
			$( '#ec_page_options_product_type' ).val( btn.getAttribute( 'data-type' ) ).trigger( 'change' );
		} else if ( btn.hasAttribute( 'data-fit' ) ) {
			var fit = btn.getAttribute( 'data-fit' );
			var sizes = find( '.wpec-pe-sizes' );
			if ( sizes ) {
				sizes.setAttribute( 'data-fit', fit );
			}
			$( '#ec_page_option_dynamic_image_sizing' ).val( fit ).trigger( 'change' );
		} else if ( btn.hasAttribute( 'data-dark' ) ) {
			$( '#ec_option_use_dark_bg' ).val( btn.getAttribute( 'data-dark' ) );
		}
		setDirty( true );
	}

	function post( data ) {
		var p = panel();
		return $.ajax( {
			url: p ? p.getAttribute( 'data-ajax' ) : '',
			type: 'post',
			data: data,
			cache: false
		} );
	}

	function height( size ) {
		var n = parseInt( val( 'ec_page_options_image_height_' + size ), 10 );
		return ( n > 0 && n < 10000 ) ? n + 'px' : '';
	}

	/* The store page's settings, as the page's own ( prefix '' ) or the store's ( Settings › Design's defaults ). */
	function storeData( forDefault ) {
		var data = {
			ec_option_details_main_color: val( 'ec_option_details_main_color' ),
			ec_option_details_second_color: val( 'ec_option_details_second_color' )
		};
		if ( forDefault ) {
			data.ec_option_default_product_type = val( 'ec_page_options_product_type' );
			data.ec_option_default_quick_view = val( 'ec_page_options_quick_view' );
			data.ec_option_default_dynamic_sizing = val( 'ec_page_option_dynamic_image_sizing' );
		} else {
			data.product_type = val( 'ec_page_options_product_type' );
			data.use_quickview = val( 'ec_page_options_quick_view' );
			data.dynamic_image_sizing = val( 'ec_page_option_dynamic_image_sizing' );
		}
		SIZES.forEach( function( size ) {
			var h = height( size );
			if ( forDefault ) {
				data[ 'ec_option_default_' + size + '_columns' ] = val( 'ec_page_options_columns_' + size );
				if ( h ) {
					data[ 'ec_option_default_' + size + '_image_height' ] = h;
				}
			} else {
				data[ 'columns_' + size ] = val( 'ec_page_options_columns_' + size );
				if ( h ) {
					data[ 'image_height_' + size ] = h;
				}
			}
		} );
		return data;
	}

	function save( after ) {
		var p = panel();
		if ( ! p || state.busy ) {
			return;
		}
		var kind = p.getAttribute( 'data-kind' );
		var data;
		if ( 'store' === kind ) {
			data = storeData( false );
			data.action = 'ec_ajax_save_page_options';
			data.post_id = p.getAttribute( 'data-post-id' );
		} else {
			var prefix = 'details' === kind ? 'ec_option_details_columns_' : 'ec_option_cart_columns_';
			data = { action: 'details' === kind ? 'ec_ajax_save_product_details_options' : 'ec_ajax_save_cart_options' };
			SIZES.forEach( function( size ) {
				data[ prefix + size ] = val( prefix + size );
			} );
			data.ec_option_use_dark_bg = val( 'ec_option_use_dark_bg' );
			if ( 'details' === kind ) {
				data.ec_option_details_main_color = val( 'ec_option_details_main_color' );
				data.ec_option_details_second_color = val( 'ec_option_details_second_color' );
			}
		}
		data.nonce = p.getAttribute( 'data-nonce-save' );
		send( data, function() {
			var status = document.getElementById( 'wpec_pe_status' );
			if ( 'store' === kind && status ) {
				status.classList.add( 'is-own' );
			}
			/* The colours, and a product page's or the cart's layout, are drawn by the server: show them. */
			if ( 'store' !== kind || colors() !== state.colors ) {
				reload();
				return;
			}
			setDirty( false );
			note( word( 'saved' ), 'ok' );
			if ( after ) {
				after();
			}
		} );
	}

	/* "Use on every store page": the store's defaults become these, and this page follows them again. */
	function saveDefault() {
		var p = panel();
		if ( ! p || state.busy ) {
			return;
		}
		var data = storeData( true );
		data.action = 'ec_ajax_save_page_default_options';
		data.post_id = p.getAttribute( 'data-post-id' ) || 0;
		data.clear_page = 1;
		data.nonce = p.getAttribute( 'data-nonce-default' );
		send( data, reload );
	}

	function send( data, done ) {
		setBusy( true );
		note( word( 'saving' ), 'busy' );
		post( data ).done( function() {
			setBusy( false );
			done();
		} ).fail( function() {
			setBusy( false );
			note( word( 'failed' ), 'error' );
		} );
	}

	function reload() {
		state.dirty = false;
		note( word( 'reloading' ), 'ok' );
		window.setTimeout( function() {
			window.location.reload();
		}, 350 );
	}

	function reset() {
		var p = panel();
		if ( ! p || state.busy ) {
			return;
		}
		var order = document.getElementById( 'wpec_pe_reset_order' );
		setBusy( true );
		note( word( 'resetting' ), 'busy' );
		post( {
			action: 'ec_ajax_reset_page_options',
			post_id: p.getAttribute( 'data-post-id' ),
			order: ( order && order.checked ) ? 1 : 0,
			nonce: p.getAttribute( 'data-nonce-reset' )
		} ).done( function( answer ) {
			if ( answer && answer.success ) {
				reload();
				return;
			}
			setBusy( false );
			note( word( 'failed' ), 'error' );
		} ).fail( function() {
			setBusy( false );
			note( word( 'failed' ), 'error' );
		} );
	}

	/* The hover effect and frame of every product on this page ( either alone ). */
	function apply() {
		var p = panel();
		var said = document.getElementById( 'wpec_pe_apply_said' );
		var hover = val( 'ec_product_image_hover_type' );
		var frame = val( 'ec_product_image_effect_type' );
		var products = [];
		try {
			products = JSON.parse( p.getAttribute( 'data-products' ) || '[]' );
		} catch ( e ) {
			products = [];
		}
		if ( ! hover && ! frame ) {
			if ( said ) {
				said.textContent = word( 'pickOne' );
				said.className = 'wpec-pe-said is-error';
			}
			return;
		}
		if ( said ) {
			said.textContent = word( 'applying' );
			said.className = 'wpec-pe-said';
		}
		post( {
			action: 'ec_ajax_mass_save_product_options',
			image_hover_type: hover,
			image_effect_type: frame,
			products: products,
			nonce: p.getAttribute( 'data-nonce-mass' )
		} ).done( function() {
			/* Each card shows its new look, and its design button opens with it. */
			Array.prototype.forEach.call( document.querySelectorAll( '.wpec-pc-gear' ), function( g ) {
				var d = null;
				try {
					d = JSON.parse( g.getAttribute( 'data-wpec-pc' ) || 'null' );
				} catch ( e ) {
					d = null;
				}
				if ( ! d || -1 === products.indexOf( String( d.model ) ) ) {
					return;
				}
				if ( hover ) {
					d.hover = parseInt( hover, 10 );
				}
				if ( frame ) {
					d.frame = frame;
				}
				g.setAttribute( 'data-wpec-pc', JSON.stringify( d ) );
				cardPreview( String( d.model ), pcValues( d ) );
			} );
			products.forEach( function( model ) {
				if ( hover && 'function' === typeof window.ec_admin_update_image_hover_effect && document.getElementById( 'ec_product_image_hover_type_' + model ) ) {
					$( document.getElementById( 'ec_product_image_hover_type_' + model ) ).val( hover );
					window.ec_admin_update_image_hover_effect( model );
				}
				if ( frame && 'function' === typeof window.ec_admin_update_image_effect_type && document.getElementById( 'ec_product_image_effect_type_' + model ) ) {
					$( document.getElementById( 'ec_product_image_effect_type_' + model ) ).val( frame );
					window.ec_admin_update_image_effect_type( model );
				}
			} );
			if ( said ) {
				said.textContent = word( 'applied' );
				said.className = 'wpec-pe-said is-ok';
			}
		} ).fail( function() {
			if ( said ) {
				said.textContent = word( 'failed' );
				said.className = 'wpec-pe-said is-error';
			}
		} );
	}

	function arrange() {
		close( true );
		/* 6.0.9: the arrange window; a store's copy of a template keeps the older list ( its button opens it ). */
		if ( document.getElementById( 'wpec_po' ) ) {
			window.setTimeout( poOpen, 0 );
			return;
		}
		var old = document.querySelector( '.ec_product_admin_reorder_button' );
		if ( old ) {
			$( old ).trigger( 'click' );
		}
	}

	$( document ).on( 'click', '#wpec_pe_launch', function( e ) {
		e.preventDefault();
		var p = panel();
		if ( p && ! p.hidden && p.classList.contains( 'is-open' ) ) {
			close();
		} else {
			open();
		}
	} );

	$( document ).on( 'click', '#wpec_pe [data-pe]', function( e ) {
		var act = this.getAttribute( 'data-pe' );
		e.preventDefault();
		if ( 'close' === act ) {
			close();
		} else if ( 'save' === act ) {
			save();
		} else if ( 'default' === act ) {
			saveDefault();
		} else if ( 'ask-save' === act ) {
			ask( false );
			save( function() {
				close( true );
			} );
		} else if ( 'discard' === act ) {
			reload();
		} else if ( 'keep' === act ) {
			ask( false );
		} else if ( 'reset-ask' === act ) {
			var box = document.getElementById( 'wpec_pe_confirm' );
			if ( box ) {
				box.hidden = false;
				var b = box.querySelector( '.is-primary' );
				if ( b ) {
					b.focus();
				}
			}
		} else if ( 'reset-cancel' === act ) {
			var confirmBox = document.getElementById( 'wpec_pe_confirm' );
			if ( confirmBox ) {
				confirmBox.hidden = true;
			}
			var opener = find( '[data-pe="reset-ask"]' );
			if ( opener ) {
				opener.focus();
			}
		} else if ( 'reset' === act ) {
			reset();
		} else if ( 'apply' === act ) {
			apply();
		} else if ( 'arrange' === act ) {
			arrange();
		} else if ( 'devices' === act ) {
			pvOpen( this );
		} else if ( 'quickview' === act ) {
			var on = 'true' !== this.getAttribute( 'aria-checked' );
			this.setAttribute( 'aria-checked', on ? 'true' : 'false' );
			$( '#ec_page_options_quick_view' ).val( on ? '1' : '0' ).trigger( 'change' );
			setDirty( true );
		}
	} );

	$( document ).on( 'click', '#wpec_pe [role="radio"]', function( e ) {
		e.preventDefault();
		choose( this );
	} );

	$( document ).on( 'keydown', '#wpec_pe [role="radio"]', function( e ) {
		var keys = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1, Home: 'first', End: 'last' };
		if ( ! Object.prototype.hasOwnProperty.call( keys, e.key ) ) {
			return;
		}
		var group = this.closest( '[role="radiogroup"]' );
		var all = group ? Array.prototype.slice.call( group.querySelectorAll( '[role="radio"]' ) ) : [];
		var at = all.indexOf( this );
		var to = 'first' === keys[ e.key ] ? 0 : ( 'last' === keys[ e.key ] ? all.length - 1 : ( at + keys[ e.key ] + all.length ) % all.length );
		e.preventDefault();
		if ( all[ to ] ) {
			all[ to ].focus();
			choose( all[ to ] );
		}
	} );

	$( document ).on( 'input change', '#wpec_pe input, #wpec_pe select', function() {
		if ( this.hasAttribute( 'data-pe-skip' ) || 'wpec_pe_reset_order' === this.id || this.classList.contains( 'wpec-pe-hidden' ) ) {
			return;
		}
		if ( 'color' === this.type ) {
			var code = this.parentNode ? this.parentNode.querySelector( 'code' ) : null;
			if ( code ) {
				code.textContent = String( this.value ).toUpperCase();
			}
		}
		setDirty( true );
	} );

	$( document ).on( 'keydown', function( e ) {
		var p = panel();
		if ( 'Escape' !== e.key || ! p || p.hidden || document.documentElement.classList.contains( 'wpec-po-shown' ) || document.documentElement.classList.contains( 'wpec-pv-shown' ) ) {
			return;
		}
		var box = document.getElementById( 'wpec_pe_confirm' );
		if ( box && ! box.hidden ) {
			box.hidden = true;
			return;
		}
		var a = find( '.wpec-pe-ask' );
		if ( a && ! a.hidden ) {
			ask( false );
			return;
		}
		close();
	} );

	$( window ).on( 'resize', function() {
		markNow();
	} );

	window.addEventListener( 'beforeunload', function( e ) {
		if ( state.dirty ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	$( function() {
		adopt();
		if ( window.MutationObserver ) {
			new MutationObserver( function() {
				var p = panel();
				var l = launcher();
				var c = pcPanel();
				var o = poDialog();
				var v = document.getElementById( 'wpec_pv' );
				if ( ( p && p.parentNode !== document.body ) || ( l && l.parentNode !== document.body ) || ( c && c.parentNode !== document.body ) || ( o && o.parentNode !== document.body ) || ( v && v.parentNode !== document.body ) ) {
					adopt();
				}
			} ).observe( document.body, { childList: true, subtree: true } );
		}
	} );

	/* ---------------------------------------------------------------------------------------------------------------
	 * 6.0.9: the card design panel ( #wpec_pc ), opened by a store card's design button ( .wpec-pc-gear ). It previews on
	 * the card itself and saves through ec_ajax_save_product_options, as the old per-card editor did.
	 * ------------------------------------------------------------------------------------------------------------- */
	var HOVER_CLASSES = [ '', 'ec_flip_container', 'ec_fade_container', 'ec_single_fade_container', 'ec_single_none_container', 'ec_single_grow_container', 'ec_single_shrink_container', 'ec_single_btw_container', 'ec_single_brighten_container', 'ec_slide_container', 'ec_flipbook' ];
	var SECOND = [ 1, 2, 9, 10 ];
	var pc = { model: '', start: null, cur: null, data: null, opener: null, lastShape: 0, busy: false, next: null };

	function pcPanel() {
		return document.getElementById( 'wpec_pc' );
	}

	function pcWord( key ) {
		var p = pcPanel();
		var words = {};
		try {
			words = JSON.parse( ( p ? p.getAttribute( 'data-words' ) : '' ) || '{}' );
		} catch ( e ) {
			words = {};
		}
		return words[ key ] || '';
	}

	function hex( value, fallback ) {
		var v = String( value || '' ).replace( /^#/, '' ).toUpperCase();
		if ( /^[0-9A-F]{3}$/.test( v ) ) {
			v = v.charAt( 0 ) + v.charAt( 0 ) + v.charAt( 1 ) + v.charAt( 1 ) + v.charAt( 2 ) + v.charAt( 2 );
		}
		return /^[0-9A-F]{6}$/.test( v ) ? '#' + v : fallback;
	}

	function luminance( color ) {
		var c = hex( color, '#000000' );
		var weights = [ 0.2126, 0.7152, 0.0722 ];
		var sum = 0;
		for ( var i = 0; i < 3; i++ ) {
			var v = parseInt( c.substr( 1 + i * 2, 2 ), 16 ) / 255;
			v = v <= 0.03928 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 );
			sum += v * weights[ i ];
		}
		return sum;
	}

	function ratio( a, b ) {
		var la = luminance( a );
		var lb = luminance( b );
		return ( Math.max( la, lb ) + 0.05 ) / ( Math.min( la, lb ) + 0.05 );
	}

	/* The words' colour that reads best on a badge ( wp_easycart_product_badge::colors()'s suggest ): black or white. */
	function readable( bg ) {
		return ratio( bg, '#000000' ) >= ratio( bg, '#FFFFFF' ) ? '#000000' : '#FFFFFF';
	}

	/* Draw a card as these settings would ( the same classes and styles ec_product.php prints ). */
	function cardPreview( model, v ) {
		var img = document.getElementById( 'ec_product_image_' + model );
		var display = img ? img.querySelector( '.ec_product_image_display_type' ) : null;
		if ( display ) {
			HOVER_CLASSES.forEach( function( name ) {
				if ( name ) {
					display.classList.remove( name );
				}
			} );
			display.classList.add( HOVER_CLASSES[ v.hover ] || HOVER_CLASSES[ 4 ] );
		}
		var frame = document.getElementById( 'ec_product_image_effect_' + model );
		if ( frame ) {
			[ 'none', 'border', 'shadow' ].forEach( function( name ) {
				frame.classList.remove( 'ec_image_container_' + name );
			} );
			frame.classList.add( 'ec_image_container_' + ( v.frame || 'none' ) );
		}
		var li = document.getElementById( 'ec_product_li_' + model );
		if ( ! li ) {
			return;
		}
		var fg = v.fg; /* the words in the colour chosen ( 6.0.9-card-design-effects ) */
		for ( var n = 1; n <= 4; n++ ) {
			var tag = li.querySelector( '.ec_tag' + n );
			if ( ! tag ) {
				continue;
			}
			var span = tag.querySelector( 'span' );
			tag.style.display = v.shape === n ? '' : 'none';
			if ( 1 === n ) {
				tag.textContent = v.text;
				tag.style.setProperty( 'background', v.bg, 'important' );
				tag.style.color = fg;
			} else if ( span ) {
				span.textContent = v.text;
				span.style.color = fg;
				if ( 4 !== n ) {
					span.style.backgroundColor = v.bg;
				}
				if ( 3 === n ) {
					tag.style.borderBottomColor = v.bg;
					tag.style.color = fg;
				}
			}
		}
	}

	function pcValues( data ) {
		return {
			hover: parseInt( data.hover, 10 ) || 4,
			frame: String( data.frame || 'none' ),
			shape: parseInt( data.shape, 10 ) || 0,
			text: String( data.text || '' ),
			bg: hex( data.bg, '#000000' ),
			fg: hex( data.fg, '#FFFFFF' )
		};
	}

	function pcSame( a, b ) {
		return a && b && a.hover === b.hover && a.frame === b.frame && a.shape === b.shape && a.text === b.text && a.bg === b.bg && a.fg === b.fg;
	}

	function pcFind( selector ) {
		var p = pcPanel();
		return p ? p.querySelector( selector ) : null;
	}

	function pcNote( text, tone ) {
		var el = pcFind( '.wpec-pe-note' );
		if ( el ) {
			el.textContent = text || '';
			el.className = 'wpec-pe-note' + ( tone ? ' is-' + tone : '' );
		}
	}

	function pcDirty() {
		return !! ( pc.start && pc.cur && ! pcSame( pc.start, pc.cur ) );
	}

	function pcRadio( group, attr, value ) {
		var g = pcFind( group );
		if ( ! g ) {
			return;
		}
		Array.prototype.forEach.call( g.querySelectorAll( '[role="radio"]' ), function( b ) {
			var on = String( b.getAttribute( attr ) ) === String( value );
			b.setAttribute( 'aria-checked', on ? 'true' : 'false' );
			b.tabIndex = on ? 0 : -1;
			b.classList.toggle( 'is-on', on );
		} );
	}

	/* Everything in the panel that follows the values ( the choices, the lines under them, the card ). */
	function pcPaint() {
		var v = pc.cur;
		var p = pcPanel();
		if ( ! v || ! p ) {
			return;
		}
		pcRadio( '.wpec-pc-shapes', 'data-shape', v.shape );
		pcRadio( '.wpec-pc-hovers', 'data-hover', v.hover );
		pcRadio( '[aria-labelledby="wpec_pc_h_frame"]', 'data-frame', v.frame );
		var text = document.getElementById( 'wpec_pc_text' );
		if ( text && text.value !== v.text ) {
			text.value = v.text;
		}
		[ [ 'wpec_pc_bg', v.bg ], [ 'wpec_pc_fg', v.fg ] ].forEach( function( pair ) {
			var input = document.getElementById( pair[ 0 ] );
			if ( input ) {
				if ( input.value.toUpperCase() !== pair[ 1 ] ) {
					input.value = pair[ 1 ].toLowerCase();
				}
				var code = input.parentNode ? input.parentNode.querySelector( 'code' ) : null;
				if ( code ) {
					code.textContent = pair[ 1 ];
				}
			}
		} );
		var count = document.getElementById( 'wpec_pc_count' );
		if ( count ) {
			var len = v.text.length;
			count.textContent = 0 === len ? pcWord( 'countNone' ) : ( len > 20 ? pcWord( 'countLong' ) : pcWord( 'count' ) ).replace( '%d', len );
			count.classList.toggle( 'is-warn', len > 20 );
		}
		var colors = pcFind( '[data-pc-colors]' );
		if ( colors ) {
			colors.hidden = 0 === v.shape;
		}
		var line = document.getElementById( 'wpec_pc_ratio' );
		var lineText = document.getElementById( 'wpec_pc_ratio_text' ) || line;
		var fix = document.getElementById( 'wpec_pc_fix' );
		if ( line && lineText ) {
			var r = ratio( v.bg, v.fg );
			var shown = Math.round( r * 10 ) / 10 + ':1';
			line.className = 'wpec-pc-ratio';
			if ( fix ) {
				fix.hidden = true;
			}
			if ( 0 === v.shape ) {
				lineText.textContent = pcWord( 'noBadge' );
			} else if ( 4 === v.shape ) {
				lineText.textContent = pcWord( 'classy' );
			} else if ( r < 4.5 ) {
				/* The words keep the colour chosen; one click puts black or white words on the badge. */
				lineText.textContent = pcWord( 'hard' ) + ' · ' + shown;
				line.className = 'wpec-pc-ratio is-warn';
				if ( fix ) {
					var best = readable( v.bg );
					fix.hidden = false;
					fix.setAttribute( 'data-color', best );
					fix.textContent = '#000000' === best ? pcWord( 'useBlack' ) : pcWord( 'useWhite' );
				}
			} else {
				lineText.textContent = pcWord( 'readable' ) + ' · ' + shown;
				line.className = 'wpec-pc-ratio is-ok';
			}
		}
		var second = document.getElementById( 'wpec_pc_second' );
		if ( second ) {
			var needs = -1 !== SECOND.indexOf( v.hover ) && pc.data && ! parseInt( pc.data.second, 10 );
			var chosen = pcFind( '.wpec-pc-hover[data-hover="' + v.hover + '"] span' );
			second.hidden = ! needs;
			second.textContent = needs ? pcWord( 'second' ).replace( '%s', chosen ? chosen.textContent : '' ) : '';
		}
		p.classList.toggle( 'is-dirty', pcDirty() );
		if ( ! pc.busy ) {
			pcNote( pcDirty() ? pcWord( 'unsaved' ) : '', pcDirty() ? 'dirty' : '' );
		}
		cardPreview( pc.model, v );
	}

	function pcGearData( gear ) {
		try {
			return gear ? JSON.parse( gear.getAttribute( 'data-wpec-pc' ) || 'null' ) : null;
		} catch ( e ) {
			return null;
		}
	}

	/* The card itself ( the store card's element in its list item, else the list item ). */
	function pcCard( model ) {
		var li = document.getElementById( 'ec_product_li_' + model );
		var el = document.getElementById( 'ec_product_image_effect_' + model );
		if ( li && el && li.contains( el ) ) {
			while ( el.parentNode && el.parentNode !== li ) {
				el = el.parentNode;
			}
			return el;
		}
		return li;
	}

	/* Ring one card ( wpec-pc-editing: the card the panel is for; wpec-pc-next: the card a switch waits for ), or none. */
	function pcMark( model, name ) {
		Array.prototype.forEach.call( document.querySelectorAll( '.' + name ), function( el ) {
			el.classList.remove( name );
		} );
		var card = model ? pcCard( model ) : null;
		if ( card ) {
			card.classList.add( name );
		}
	}

	/* The photo the card shows, for the panel's head. */
	function pcThumb( model ) {
		var frame = document.getElementById( 'ec_product_image_effect_' + model );
		var imgs = frame ? frame.querySelectorAll( 'img' ) : [];
		var first = '';
		for ( var i = 0; i < imgs.length; i++ ) {
			var src = imgs[ i ].currentSrc || imgs[ i ].getAttribute( 'src' ) || '';
			if ( ! src || 0 === src.indexOf( 'data:' ) ) {
				continue;
			}
			if ( imgs[ i ].offsetWidth > 0 ) {
				return src;
			}
			if ( ! first ) {
				first = src;
			}
		}
		return first;
	}

	/* The panel stays on the side it is on ( the right, the first time ) unless it would cover the card. */
	function pcLeft( p, rect, wide, wasOpen ) {
		if ( ! rect || ! wide ) {
			return false;
		}
		var w = window.innerWidth || 0;
		var pw = p.offsetWidth || 360;
		var coversRight = rect.right > w - pw;
		var coversLeft = rect.left < pw;
		var left = !! wasOpen && p.classList.contains( 'is-left' );
		if ( ! ( left ? coversLeft : coversRight ) ) {
			return left;
		}
		if ( ! ( left ? coversRight : coversLeft ) ) {
			return ! left;
		}
		/* Neither side leaves it in sight: the side away from the card's middle. */
		return ( rect.left + rect.width / 2 ) > w / 2;
	}

	function pcAsk( on ) {
		var a = pcFind( '.wpec-pe-ask' );
		var actions = pcFind( '.wpec-pe-actions' );
		if ( a ) {
			a.hidden = ! on;
		}
		if ( actions ) {
			actions.hidden = !! on;
		}
		if ( on ) {
			pcNote( '' );
			/* Name the card being left and the card asked for, ring the one asked for, and make the question show again. */
			var next = pcGearData( pc.next );
			var said = document.getElementById( 'wpec_pc_ask_text' );
			if ( said ) {
				var switching = next && pcWord( 'askSwitch' );
				said.textContent = switching ? pcWord( 'askSwitch' ).replace( '%1$s', ( pc.data && pc.data.title ) || pc.model ).replace( '%2$s', next.title || next.model ) : ( pcWord( 'askClose' ) || said.textContent );
			}
			pcMark( next && next.model ? String( next.model ) : '', 'wpec-pc-next' );
			if ( a ) {
				a.classList.remove( 'is-flash' );
				void a.offsetWidth;
				a.classList.add( 'is-flash' );
			}
			var first = a ? a.querySelector( 'button' ) : null;
			if ( first ) {
				first.focus();
			}
		} else {
			pcMark( '', 'wpec-pc-next' );
			pcPaint();
		}
	}

	function pcIsOpen() {
		var p = pcPanel();
		return !! ( p && ! p.hidden && p.classList.contains( 'is-open' ) );
	}

	function pcOpen( gear ) {
		adopt();
		var p = pcPanel();
		var data = null;
		try {
			data = JSON.parse( gear.getAttribute( 'data-wpec-pc' ) || 'null' );
		} catch ( e ) {
			data = null;
		}
		if ( ! p || ! data || ! data.model ) {
			return;
		}
		var wasOpen = pcIsOpen();
		if ( wasOpen && pcDirty() && data.model !== pc.model ) {
			pc.next = gear;
			pcAsk( true );
			return;
		}
		if ( wasOpen && data.model !== pc.model ) {
			cardPreview( pc.model, pc.start );
		}
		pc.model = String( data.model );
		pc.data = data;
		pc.start = pcValues( data );
		pc.cur = pcValues( data );
		pc.opener = gear;
		pc.lastShape = pc.start.shape || parseInt( p.getAttribute( 'data-shape' ), 10 ) || 1;
		pc.next = null;
		var name = document.getElementById( 'wpec_pc_product' );
		if ( name ) {
			name.textContent = data.title || data.model;
		}
		var edit = document.getElementById( 'wpec_pc_edit' );
		if ( edit && data.edit ) {
			edit.setAttribute( 'href', data.edit );
		}
		pcAsk( false );
		/* The product's photo in the head, and the card ringed on the page. */
		var thumb = pcFind( 'img.wpec-pc-thumb' );
		var titles = pcFind( '.wpec-pe-titles' );
		if ( ! thumb && titles ) {
			thumb = document.createElement( 'img' );
			thumb.className = 'wpec-pc-thumb skip-lazy no-lazyload';
			thumb.alt = '';
			thumb.setAttribute( 'decoding', 'async' );
			titles.parentNode.insertBefore( thumb, titles );
		}
		if ( thumb ) {
			var src = pcThumb( pc.model );
			thumb.hidden = ! src;
			if ( src ) {
				thumb.src = src;
			}
		}
		pcMark( pc.model, 'wpec-pc-editing' );
		/* The panel keeps its side, and moves only when it would cover the card it previews. */
		var card = pcCard( pc.model );
		var rect = card ? card.getBoundingClientRect() : null;
		var wide = ( window.innerWidth || 0 ) > 600;
		p.hidden = false;
		p.classList.toggle( 'is-left', pcLeft( p, rect, wide, wasOpen ) );
		void p.offsetWidth;
		p.classList.add( 'is-open' );
		document.documentElement.classList.add( 'wpec-pc-open' );
		Array.prototype.forEach.call( document.querySelectorAll( '.wpec-pc-gear' ), function( g ) {
			g.setAttribute( 'aria-expanded', g === gear ? 'true' : 'false' );
		} );
		if ( rect && ! wide ) {
			/* A phone: the panel is a sheet at the bottom, so the card goes to the top. */
			window.scrollBy( 0, rect.top - 56 );
		}
		var title = document.getElementById( 'wpec_pc_title' );
		if ( title ) {
			try {
				title.focus( { preventScroll: true } );
			} catch ( e ) {
				title.focus();
			}
		}
	}

	function pcClose( force ) {
		var p = pcPanel();
		if ( ! p || p.hidden ) {
			return;
		}
		if ( pcDirty() && ! force ) {
			pcAsk( true );
			return;
		}
		pcAsk( false );
		pcMark( '', 'wpec-pc-editing' );
		p.classList.remove( 'is-open' );
		document.documentElement.classList.remove( 'wpec-pc-open' );
		var opener = pc.opener;
		if ( opener ) {
			opener.setAttribute( 'aria-expanded', 'false' );
			if ( document.body.contains( opener ) ) {
				opener.focus();
			}
		}
		window.setTimeout( function() {
			if ( ! p.classList.contains( 'is-open' ) ) {
				p.hidden = true;
			}
		}, 220 );
	}

	/* Put the card back as it was saved and close, or go on to the card asked for while this one had changes. */
	function pcDiscard() {
		if ( pc.start ) {
			pc.cur = pcValues( pc.start );
			cardPreview( pc.model, pc.start );
		}
		var next = pc.next;
		pc.next = null;
		if ( next ) {
			pcOpen( next );
			return;
		}
		pcClose( true );
	}

	function pcSave( after ) {
		var p = pcPanel();
		if ( ! p || pc.busy || ! pc.cur ) {
			return;
		}
		var v = pc.cur;
		var model = pc.model;
		pc.busy = true;
		p.setAttribute( 'aria-busy', 'true' );
		pcNote( pcWord( 'saving' ), 'busy' );
		$.ajax( {
			url: p.getAttribute( 'data-ajax' ),
			type: 'post',
			cache: false,
			data: {
				action: 'ec_ajax_save_product_options',
				model_number: model,
				image_hover_type: v.hover,
				image_effect_type: v.frame,
				tag_type: v.shape,
				tag_text: v.text,
				tag_bg_color: v.bg,
				tag_text_color: v.fg,
				nonce: p.getAttribute( 'data-nonce' )
			}
		} ).done( function( answer ) {
			pc.busy = false;
			p.setAttribute( 'aria-busy', 'false' );
			if ( ! answer || ! answer.success ) {
				pcNote( pcWord( 'failed' ), 'error' );
				return;
			}
			/* Every design button of this product now opens with what was saved. */
			Array.prototype.forEach.call( document.querySelectorAll( '.wpec-pc-gear' ), function( g ) {
				var d = null;
				try {
					d = JSON.parse( g.getAttribute( 'data-wpec-pc' ) || 'null' );
				} catch ( e ) {
					d = null;
				}
				if ( d && String( d.model ) === model ) {
					d.hover = v.hover;
					d.frame = v.frame;
					d.shape = v.shape;
					d.text = v.text;
					d.bg = v.bg;
					d.fg = v.fg;
					g.setAttribute( 'data-wpec-pc', JSON.stringify( d ) );
				}
			} );
			pc.start = pcValues( v );
			if ( pc.data ) {
				pc.data.text = v.text;
			}
			pcPaint();
			pcNote( pcWord( 'saved' ), 'ok' );
			if ( after ) {
				after();
			}
		} ).fail( function() {
			pc.busy = false;
			p.setAttribute( 'aria-busy', 'false' );
			pcNote( pcWord( 'failed' ), 'error' );
		} );
	}

	function pcChoose( btn ) {
		if ( ! pc.cur ) {
			return;
		}
		if ( btn.hasAttribute( 'data-shape' ) ) {
			pc.cur.shape = parseInt( btn.getAttribute( 'data-shape' ), 10 ) || 0;
			if ( pc.cur.shape > 0 ) {
				pc.lastShape = pc.cur.shape;
			}
		} else if ( btn.hasAttribute( 'data-hover' ) ) {
			pc.cur.hover = parseInt( btn.getAttribute( 'data-hover' ), 10 ) || 4;
		} else if ( btn.hasAttribute( 'data-frame' ) ) {
			pc.cur.frame = btn.getAttribute( 'data-frame' );
		}
		pcPaint();
	}

	/* Words switch a badge on ( the product's last shape, else the store's ), and taking them away switches it off. */
	function pcText( value ) {
		if ( ! pc.cur ) {
			return;
		}
		var had = '' !== pc.cur.text;
		pc.cur.text = String( value );
		if ( '' !== pc.cur.text && ! had && 0 === pc.cur.shape ) {
			pc.cur.shape = pc.lastShape || 1;
		} else if ( '' === pc.cur.text && had ) {
			if ( pc.cur.shape > 0 ) {
				pc.lastShape = pc.cur.shape;
			}
			pc.cur.shape = 0;
		}
		pcPaint();
	}

	function radioMove( e, el, chooseFn ) {
		var keys = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1, Home: 'first', End: 'last' };
		if ( ! Object.prototype.hasOwnProperty.call( keys, e.key ) ) {
			return;
		}
		var group = el.closest( '[role="radiogroup"]' );
		var all = group ? Array.prototype.slice.call( group.querySelectorAll( '[role="radio"]' ) ) : [];
		var at = all.indexOf( el );
		var to = 'first' === keys[ e.key ] ? 0 : ( 'last' === keys[ e.key ] ? all.length - 1 : ( at + keys[ e.key ] + all.length ) % all.length );
		e.preventDefault();
		if ( all[ to ] ) {
			all[ to ].focus();
			chooseFn( all[ to ] );
		}
	}

	$( document ).on( 'click', '.wpec-pc-gear', function( e ) {
		e.preventDefault();
		e.stopPropagation();
		if ( pcIsOpen() && pc.opener === this ) {
			pcClose();
			return;
		}
		pcOpen( this );
	} );

	$( document ).on( 'click', '#wpec_pc [data-pc]', function( e ) {
		var act = this.getAttribute( 'data-pc' );
		e.preventDefault();
		if ( 'close' === act ) {
			pcClose();
		} else if ( 'cancel' === act ) {
			pcDiscard();
		} else if ( 'save' === act ) {
			pcSave( function() {
				window.setTimeout( function() {
					if ( ! pcDirty() ) {
						pcClose( true );
					}
				}, 650 );
			} );
		} else if ( 'ask-save' === act ) {
			var next = pc.next;
			pc.next = null;
			pcAsk( false );
			pcSave( function() {
				if ( next ) {
					pcOpen( next );
				} else {
					pcClose( true );
				}
			} );
		} else if ( 'discard' === act ) {
			pcDiscard();
		} else if ( 'keep' === act ) {
			pc.next = null;
			pcAsk( false );
		}
	} );

	$( document ).on( 'click', '#wpec_pc [data-pc-text]', function( e ) {
		e.preventDefault();
		var text = document.getElementById( 'wpec_pc_text' );
		if ( text ) {
			text.value = this.getAttribute( 'data-pc-text' );
		}
		pcText( this.getAttribute( 'data-pc-text' ) );
	} );

	$( document ).on( 'click', '#wpec_pc [role="radio"]', function( e ) {
		e.preventDefault();
		pcChoose( this );
	} );

	$( document ).on( 'keydown', '#wpec_pc [role="radio"]', function( e ) {
		radioMove( e, this, pcChoose );
	} );

	$( document ).on( 'input', '#wpec_pc_text', function() {
		pcText( this.value );
	} );

	$( document ).on( 'keydown', '#wpec_pc_text', function( e ) {
		if ( 'Enter' === e.key ) {
			e.preventDefault();
			pcSave();
		}
	} );

	$( document ).on( 'input change', '#wpec_pc_bg, #wpec_pc_fg', function() {
		if ( ! pc.cur ) {
			return;
		}
		pc.cur[ 'wpec_pc_bg' === this.id ? 'bg' : 'fg' ] = hex( this.value, 'wpec_pc_bg' === this.id ? '#000000' : '#FFFFFF' );
		pcPaint();
	} );

	/* Hard to read: black or white words in one click ( the words' colour then has the focus ). */
	$( document ).on( 'click', '#wpec_pc_fix', function( e ) {
		e.preventDefault();
		if ( ! pc.cur ) {
			return;
		}
		pc.cur.fg = hex( this.getAttribute( 'data-color' ), '#000000' );
		pcPaint();
		var input = document.getElementById( 'wpec_pc_fg' );
		if ( input ) {
			input.focus();
		}
	} );

	/* ---------------------------------------------------------------------------------------------------------------
	 * 6.0.9: the arrange window ( #wpec_po, a modal <dialog> ): drag, arrows, keys, find and "start from" sorts.
	 * ------------------------------------------------------------------------------------------------------------- */
	var po = { start: [], drag: null };

	function poDialog() {
		return document.getElementById( 'wpec_po' );
	}

	function poWord( key ) {
		var d = poDialog();
		var words = {};
		try {
			words = JSON.parse( ( d ? d.getAttribute( 'data-words' ) : '' ) || '{}' );
		} catch ( e ) {
			words = {};
		}
		return words[ key ] || '';
	}

	function poList() {
		return document.getElementById( 'wpec_po_list' );
	}

	function poRows() {
		var list = poList();
		return list ? Array.prototype.slice.call( list.querySelectorAll( '.wpec-po-row' ) ) : [];
	}

	function poOrder() {
		return poRows().map( function( row ) {
			return row.getAttribute( 'data-model' );
		} );
	}

	function poDirty() {
		return poOrder().join( '\n' ) !== po.start.join( '\n' );
	}

	function poNote( text, tone ) {
		var d = poDialog();
		var el = d ? d.querySelector( '.wpec-pe-foot .wpec-pe-note' ) : null;
		if ( el ) {
			el.textContent = text || '';
			el.className = 'wpec-pe-note' + ( tone ? ' is-' + tone : '' );
		}
	}

	function poRenumber() {
		var rows = poRows();
		rows.forEach( function( row, i ) {
			var pos = row.querySelector( '.wpec-po-pos' );
			if ( pos ) {
				pos.textContent = String( i + 1 );
			}
		} );
		var d = poDialog();
		if ( d ) {
			d.classList.toggle( 'is-dirty', poDirty() );
		}
		poNote( poDirty() ? poWord( 'unsaved' ) : '', poDirty() ? 'dirty' : '' );
	}

	function poSay( row ) {
		var live = document.getElementById( 'wpec_po_live' );
		var rows = poRows();
		if ( live && row ) {
			live.textContent = poWord( 'moved' ).replace( '%1$s', row.getAttribute( 'data-title' ) || '' ).replace( '%2$d', String( rows.indexOf( row ) + 1 ) ).replace( '%3$d', String( rows.length ) );
		}
	}

	function visible( row ) {
		return ! row.hidden;
	}

	/* Move a row: up / down past the next row shown ( a search hides others ), top / bottom of the whole list. */
	function poMove( row, how ) {
		var list = poList();
		if ( ! list || ! row ) {
			return;
		}
		var rows = poRows();
		var at = rows.indexOf( row );
		var i;
		if ( 'up' === how ) {
			for ( i = at - 1; i >= 0; i-- ) {
				if ( visible( rows[ i ] ) ) {
					list.insertBefore( row, rows[ i ] );
					break;
				}
			}
		} else if ( 'down' === how ) {
			for ( i = at + 1; i < rows.length; i++ ) {
				if ( visible( rows[ i ] ) ) {
					list.insertBefore( row, rows[ i ].nextSibling );
					break;
				}
			}
		} else if ( 'top' === how ) {
			list.insertBefore( row, list.firstChild );
		} else if ( 'bottom' === how ) {
			list.appendChild( row );
		}
		var start = document.getElementById( 'wpec_po_start' );
		if ( start ) {
			start.value = '';
		}
		poRenumber();
		poSay( row );
	}

	function poSort( how ) {
		var list = poList();
		if ( ! list || ! how ) {
			return;
		}
		var rows = poRows();
		var text = function( row ) {
			return ( row.getAttribute( 'data-title' ) || '' ).toLowerCase();
		};
		var num = function( row, attr ) {
			return parseFloat( row.getAttribute( attr ) ) || 0;
		};
		rows.sort( function( a, b ) {
			if ( 'az' === how || 'za' === how ) {
				var c = text( a ).localeCompare( text( b ) );
				return 'az' === how ? c : -c;
			}
			if ( 'low' === how || 'high' === how ) {
				var p = num( a, 'data-price' ) - num( b, 'data-price' );
				return 'low' === how ? p : -p;
			}
			var n = num( a, 'data-id' ) - num( b, 'data-id' );
			return 'old' === how ? n : -n;
		} );
		rows.forEach( function( row ) {
			list.appendChild( row );
		} );
		poRenumber();
	}

	function poFind( q ) {
		var query = String( q || '' ).trim().toLowerCase();
		var shown = 0;
		poRows().forEach( function( row ) {
			var hay = ( ( row.getAttribute( 'data-title' ) || '' ) + ' ' + ( row.getAttribute( 'data-model' ) || '' ) ).toLowerCase();
			row.hidden = '' !== query && -1 === hay.indexOf( query );
			if ( ! row.hidden ) {
				shown++;
			}
		} );
		var none = document.getElementById( 'wpec_po_none' );
		if ( none ) {
			none.hidden = shown > 0;
		}
		var found = document.getElementById( 'wpec_po_found' );
		if ( found ) {
			found.textContent = '' === query ? '' : poWord( 'found' ).replace( '%d', String( shown ) );
		}
	}

	function poAsk( id, on ) {
		var d = poDialog();
		if ( ! d ) {
			return;
		}
		[ 'wpec_po_clear_ask', 'wpec_po_close_ask' ].forEach( function( other ) {
			var box = document.getElementById( other );
			if ( box ) {
				box.hidden = ! ( on && other === id );
			}
		} );
		var actions = d.querySelector( '.wpec-pe-actions' );
		if ( actions ) {
			actions.hidden = !! on;
		}
		if ( on ) {
			poNote( '' );
			var box = document.getElementById( id );
			var first = box ? box.querySelector( 'button' ) : null;
			if ( first ) {
				first.focus();
			}
		} else {
			poRenumber();
		}
	}

	function poOpen() {
		adopt();
		var d = poDialog();
		if ( ! d ) {
			return false;
		}
		po.start = poOrder();
		var find = document.getElementById( 'wpec_po_find' );
		if ( find ) {
			find.value = '';
		}
		poFind( '' );
		poAsk( '', false );
		if ( 'function' === typeof d.showModal ) {
			if ( ! d.open ) {
				d.showModal();
			}
		} else {
			d.setAttribute( 'open', '' );
		}
		document.documentElement.classList.add( 'wpec-po-shown' );
		var title = document.getElementById( 'wpec_po_title' );
		if ( title ) {
			title.focus();
		}
		return true;
	}

	function poShut() {
		var d = poDialog();
		if ( ! d ) {
			return;
		}
		if ( 'function' === typeof d.close && d.open ) {
			d.close();
		} else {
			d.removeAttribute( 'open' );
		}
		document.documentElement.classList.remove( 'wpec-po-shown' );
		var opener = document.querySelector( '.wpec-po-open' );
		if ( opener ) {
			opener.focus();
		}
	}

	function poClose( force ) {
		if ( poDirty() && ! force ) {
			poAsk( 'wpec_po_close_ask', true );
			return;
		}
		poShut();
	}

	function poDiscard() {
		var list = poList();
		if ( list ) {
			var byModel = {};
			poRows().forEach( function( row ) {
				byModel[ row.getAttribute( 'data-model' ) ] = row;
			} );
			po.start.forEach( function( model ) {
				if ( byModel[ model ] ) {
					list.appendChild( byModel[ model ] );
				}
			} );
		}
		poRenumber();
		poShut();
	}

	/* Put the page's cards in the saved order when every product of the list is on the page; else load the page again. */
	function poApplyToPage( order ) {
		var cards = order.map( function( model ) {
			return document.getElementById( 'ec_product_li_' + model );
		} );
		var onPage = document.querySelectorAll( '[id^="ec_product_li_"]' ).length;
		var all = cards.every( function( card ) {
			return !! card;
		} );
		if ( ! all || onPage !== cards.length ) {
			return false;
		}
		cards.forEach( function( card ) {
			card.parentNode.appendChild( card );
		} );
		return true;
	}

	function poSave( after ) {
		var d = poDialog();
		if ( ! d || d.getAttribute( 'aria-busy' ) === 'true' ) {
			return;
		}
		var order = poOrder();
		d.setAttribute( 'aria-busy', 'true' );
		poNote( poWord( 'saving' ), 'busy' );
		$.ajax( {
			url: d.getAttribute( 'data-ajax' ),
			type: 'post',
			cache: false,
			data: {
				action: 'ec_ajax_save_product_order',
				post_id: d.getAttribute( 'data-post-id' ),
				product_order: JSON.stringify( order ),
				nonce: d.getAttribute( 'data-nonce' )
			}
		} ).done( function( answer ) {
			d.setAttribute( 'aria-busy', 'false' );
			if ( ! answer || ! answer.success ) {
				poNote( poWord( 'failed' ), 'error' );
				return;
			}
			po.start = order;
			d.setAttribute( 'data-has-order', '1' );
			if ( ! poApplyToPage( order ) ) {
				poNote( poWord( 'reload' ), 'ok' );
				window.setTimeout( function() {
					window.location.reload();
				}, 350 );
				return;
			}
			poRenumber();
			poShut();
			if ( after ) {
				after();
			}
		} ).fail( function() {
			d.setAttribute( 'aria-busy', 'false' );
			poNote( poWord( 'failed' ), 'error' );
		} );
	}

	function poClear() {
		var d = poDialog();
		if ( ! d ) {
			return;
		}
		d.setAttribute( 'aria-busy', 'true' );
		poNote( poWord( 'clearing' ), 'busy' );
		$.ajax( {
			url: d.getAttribute( 'data-ajax' ),
			type: 'post',
			cache: false,
			data: {
				action: 'ec_ajax_reset_page_options',
				post_id: d.getAttribute( 'data-post-id' ),
				order_only: 1,
				nonce: d.getAttribute( 'data-nonce-reset' )
			}
		} ).done( function( answer ) {
			if ( answer && answer.success ) {
				window.location.reload();
				return;
			}
			d.setAttribute( 'aria-busy', 'false' );
			poNote( poWord( 'failed' ), 'error' );
		} ).fail( function() {
			d.setAttribute( 'aria-busy', 'false' );
			poNote( poWord( 'failed' ), 'error' );
		} );
	}

	$( document ).on( 'click', '.wpec-po-open', function( e ) {
		e.preventDefault();
		poOpen();
	} );

	$( document ).on( 'click', '#wpec_po [data-po]', function( e ) {
		var act = this.getAttribute( 'data-po' );
		var row = this.closest( '.wpec-po-row' );
		e.preventDefault();
		if ( row ) {
			poMove( row, act );
			if ( document.body.contains( this ) ) {
				this.focus();
			}
			return;
		}
		if ( 'close' === act ) {
			poClose();
		} else if ( 'save' === act ) {
			poSave();
		} else if ( 'ask-save' === act ) {
			poAsk( '', false );
			poSave();
		} else if ( 'discard' === act ) {
			poDiscard();
		} else if ( 'keep' === act ) {
			poAsk( '', false );
		} else if ( 'clear-ask' === act ) {
			poAsk( 'wpec_po_clear_ask', true );
		} else if ( 'clear-cancel' === act ) {
			poAsk( '', false );
		} else if ( 'clear' === act ) {
			poClear();
		}
	} );

	$( document ).on( 'keydown', '#wpec_po .wpec-po-handle', function( e ) {
		var map = { ArrowUp: 'up', ArrowDown: 'down', Home: 'top', End: 'bottom' };
		if ( ! map[ e.key ] ) {
			return;
		}
		e.preventDefault();
		var handle = this;
		poMove( handle.closest( '.wpec-po-row' ), map[ e.key ] );
		handle.focus();
	} );

	$( document ).on( 'input', '#wpec_po_find', function() {
		poFind( this.value );
	} );

	$( document ).on( 'keydown', '#wpec_po_find', function( e ) {
		if ( 'Enter' === e.key ) {
			e.preventDefault();
		}
	} );

	$( document ).on( 'change', '#wpec_po_start', function() {
		poSort( this.value );
	} );

	/* Dragging by the handle ( a mouse, a pen or a finger ). */
	document.addEventListener( 'pointerdown', function( e ) {
		var handle = e.target && e.target.closest ? e.target.closest( '#wpec_po .wpec-po-handle' ) : null;
		if ( ! handle || ( 'mouse' === e.pointerType && 0 !== e.button ) ) {
			return;
		}
		var row = handle.closest( '.wpec-po-row' );
		po.drag = { row: row, handle: handle, id: e.pointerId, y: e.clientY, moved: false };
		try {
			handle.setPointerCapture( e.pointerId );
		} catch ( err ) {
			/* not every browser captures a button's pointer */
		}
	} );

	document.addEventListener( 'pointermove', function( e ) {
		var drag = po.drag;
		if ( ! drag || e.pointerId !== drag.id ) {
			return;
		}
		if ( ! drag.moved && Math.abs( e.clientY - drag.y ) < 4 ) {
			return;
		}
		e.preventDefault();
		drag.moved = true;
		drag.row.classList.add( 'is-dragging' );
		var list = poList();
		var box = list.getBoundingClientRect();
		if ( e.clientY < box.top + 24 ) {
			list.scrollTop -= 12;
		} else if ( e.clientY > box.bottom - 24 ) {
			list.scrollTop += 12;
		}
		var rows = poRows().filter( function( r ) {
			return r !== drag.row && visible( r );
		} );
		var before = null;
		for ( var i = 0; i < rows.length; i++ ) {
			var r = rows[ i ].getBoundingClientRect();
			if ( e.clientY < r.top + r.height / 2 ) {
				before = rows[ i ];
				break;
			}
		}
		if ( before ) {
			if ( drag.row.nextSibling !== before ) {
				list.insertBefore( drag.row, before );
			}
		} else if ( rows.length && drag.row !== list.lastElementChild ) {
			list.insertBefore( drag.row, rows[ rows.length - 1 ].nextSibling );
		}
	}, { passive: false } );

	function dragEnd( e ) {
		var drag = po.drag;
		if ( ! drag || e.pointerId !== drag.id ) {
			return;
		}
		po.drag = null;
		drag.row.classList.remove( 'is-dragging' );
		if ( drag.moved ) {
			var start = document.getElementById( 'wpec_po_start' );
			if ( start ) {
				start.value = '';
			}
			poRenumber();
			poSay( drag.row );
			drag.handle.focus();
		}
	}
	document.addEventListener( 'pointerup', dragEnd );
	document.addEventListener( 'pointercancel', dragEnd );

	/* Escape: the card panel ( asking first ), the arrange window ( its own cancel event ). */
	window.addEventListener( 'keydown', function( e ) {
		if ( 'Escape' !== e.key || ! pcIsOpen() ) {
			return;
		}
		var d = poDialog();
		if ( d && d.open ) {
			return;
		}
		e.stopPropagation();
		e.preventDefault();
		var a = pcFind( '.wpec-pe-ask' );
		if ( a && ! a.hidden ) {
			pc.next = null;
			pcAsk( false );
			return;
		}
		pcClose();
	}, true );

	document.addEventListener( 'cancel', function( e ) {
		if ( ! e.target || 'wpec_po' !== e.target.id ) {
			return;
		}
		e.preventDefault();
		var asks = [ 'wpec_po_close_ask', 'wpec_po_clear_ask' ].map( function( id ) {
			return document.getElementById( id );
		} );
		if ( asks.some( function( box ) {
			return box && ! box.hidden;
		} ) ) {
			poAsk( '', false );
			return;
		}
		poClose();
	}, true );

	document.addEventListener( 'close', function( e ) {
		if ( ! e.target || 'wpec_po' !== e.target.id ) {
			return;
		}
		if ( poDirty() ) {
			var list = poList();
			var byModel = {};
			poRows().forEach( function( row ) {
				byModel[ row.getAttribute( 'data-model' ) ] = row;
			} );
			po.start.forEach( function( model ) {
				if ( list && byModel[ model ] ) {
					list.appendChild( byModel[ model ] );
				}
			} );
			poRenumber();
		}
		document.documentElement.classList.remove( 'wpec-po-shown' );
	}, true );

	window.addEventListener( 'beforeunload', function( e ) {
		var d = poDialog();
		if ( pcDirty() || ( d && d.open && poDirty() ) ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	/* ---------------------------------------------------------------------------------------------------------------
	 * 6.0.9-card-design-effects: the device preview ( #wpec_pv, a modal <dialog> ): this page in a frame at a phone's or a
	 * tablet's size, scaled to fit the window. The frame's address is built from the browser's own address, so a permalink
	 * that differs from it ( another scheme or host, a page builder's template ) never decides it, and the script makes the
	 * frame, so nothing that rewrites a page's iframes ( a lazy loader ) holds it back. It replaces ?previewholder=true in a
	 * new tab, whose frame some sites drew blank.
	 * ------------------------------------------------------------------------------------------------------------- */
	var pv = { opener: null, timer: 0, seq: 0 };
	var PV_EDGE = 12;

	function pvDialog() {
		return document.getElementById( 'wpec_pv' );
	}

	function pvWord( key ) {
		var d = pvDialog();
		var words = {};
		try {
			words = JSON.parse( ( d ? d.getAttribute( 'data-words' ) : '' ) || '{}' );
		} catch ( e ) {
			words = {};
		}
		return words[ key ] || '';
	}

	function pvUrl() {
		var d = pvDialog();
		var fallback = d ? String( d.getAttribute( 'data-url' ) || '' ) : '';
		try {
			var u = new URL( window.location.href );
			[ 'previewholder', 'preview', 'wpec_device' ].forEach( function( key ) {
				u.searchParams.delete( key );
			} );
			u.searchParams.set( 'preview', 'true' );
			u.searchParams.set( 'wpec_device', '1' );
			u.hash = '';
			return u.href;
		} catch ( e ) {
			return fallback;
		}
	}

	function pvDevice() {
		var d = pvDialog();
		return d ? ( d.querySelector( '.wpec-pv-device[aria-checked="true"]' ) || d.querySelector( '.wpec-pv-device' ) ) : null;
	}

	function pvWait( key ) {
		var line = document.getElementById( 'wpec_pv_wait' );
		if ( ! line ) {
			return;
		}
		line.textContent = key ? pvWord( key ) : '';
		line.hidden = ! key;
		line.className = 'wpec-pv-wait' + ( 'slow' === key || 'blocked' === key ? ' is-warn' : '' );
	}

	/* The page, loaded again each time the window opens ( it shows the page as last saved ). */
	function pvLoad() {
		var screen = document.getElementById( 'wpec_pv_screen' );
		if ( ! screen ) {
			return;
		}
		var seq = ++pv.seq;
		var url = pvUrl();
		var tab = document.getElementById( 'wpec_pv_tab' );
		if ( tab && url ) {
			tab.href = url;
		}
		screen.innerHTML = '';
		var bezel = document.createElement( 'div' );
		bezel.className = 'wpec-pv-bezel';
		var frame = document.createElement( 'iframe' );
		var title = document.getElementById( 'wpec_pv_title' );
		frame.title = title ? title.textContent : '';
		frame.setAttribute( 'loading', 'eager' );
		frame.addEventListener( 'load', function() {
			if ( seq !== pv.seq ) {
				return;
			}
			window.clearTimeout( pv.timer );
			var shown = false;
			try {
				var doc = frame.contentDocument;
				shown = !! ( doc && doc.body && doc.body.children.length && 'about:blank' !== String( doc.location.href ) );
			} catch ( e ) {
				shown = false;
			}
			pvWait( shown ? '' : 'blocked' );
		} );
		frame.src = url;
		bezel.appendChild( frame );
		screen.appendChild( bezel );
		pvWait( 'loading' );
		window.clearTimeout( pv.timer );
		pv.timer = window.setTimeout( function() {
			if ( seq === pv.seq ) {
				pvWait( 'slow' );
			}
		}, 15000 );
		pvFit();
	}

	/* The chosen screen at its own size ( the page's media queries see its width ), scaled to fit the window. */
	function pvFit() {
		var stage = document.getElementById( 'wpec_pv_stage' );
		var screen = document.getElementById( 'wpec_pv_screen' );
		var btn = pvDevice();
		if ( ! stage || ! screen || ! btn ) {
			return;
		}
		var w = parseInt( btn.getAttribute( 'data-w' ), 10 ) || 390;
		var h = parseInt( btn.getAttribute( 'data-h' ), 10 ) || 844;
		var outerW = w + PV_EDGE * 2;
		var outerH = h + PV_EDGE * 2;
		var room = stage.getBoundingClientRect();
		var scale = Math.min( 1, ( room.width - 32 ) / outerW, ( room.height - 32 ) / outerH );
		scale = Math.max( 0.15, scale );
		screen.style.width = Math.floor( outerW * scale ) + 'px';
		screen.style.height = Math.floor( outerH * scale ) + 'px';
		var bezel = screen.querySelector( '.wpec-pv-bezel' );
		if ( bezel ) {
			bezel.style.width = outerW + 'px';
			bezel.style.height = outerH + 'px';
			bezel.style.transform = 1 === scale ? 'none' : 'scale(' + scale + ')';
			bezel.setAttribute( 'data-device', btn.getAttribute( 'data-device' ) || '' );
			var frame = bezel.querySelector( 'iframe' );
			if ( frame ) {
				frame.style.width = w + 'px';
				frame.style.height = h + 'px';
			}
		}
		var size = document.getElementById( 'wpec_pv_size' );
		if ( size ) {
			var text = pvWord( 'size' ).replace( '%1$d', w ).replace( '%2$d', h );
			if ( scale < 1 ) {
				text += ' · ' + pvWord( 'scaled' ).replace( '%d', Math.round( scale * 100 ) ).replace( '%%', '%' );
			}
			size.textContent = text;
		}
	}

	function pvOpen( opener ) {
		adopt();
		var d = pvDialog();
		if ( ! d ) {
			return false;
		}
		pv.opener = opener || null;
		var unsaved = document.getElementById( 'wpec_pv_unsaved' );
		if ( unsaved ) {
			unsaved.hidden = ! ( state.dirty || pcDirty() );
		}
		if ( 'function' === typeof d.showModal ) {
			if ( ! d.open ) {
				d.showModal();
			}
		} else {
			d.setAttribute( 'open', '' );
		}
		document.documentElement.classList.add( 'wpec-pv-shown' );
		pvLoad();
		var title = document.getElementById( 'wpec_pv_title' );
		if ( title ) {
			title.focus();
		}
		return true;
	}

	function pvClosed() {
		document.documentElement.classList.remove( 'wpec-pv-shown' );
		window.clearTimeout( pv.timer );
		pv.seq++;
		var screen = document.getElementById( 'wpec_pv_screen' );
		if ( screen ) {
			screen.innerHTML = '';
		}
		var opener = pv.opener;
		pv.opener = null;
		if ( opener && document.body.contains( opener ) ) {
			opener.focus();
		}
	}

	function pvShut() {
		var d = pvDialog();
		if ( ! d ) {
			return;
		}
		if ( 'function' === typeof d.close && d.open ) {
			d.close(); /* its close event cleans up */
		} else {
			d.removeAttribute( 'open' );
			pvClosed();
		}
	}

	function pvChoose( btn ) {
		var d = pvDialog();
		if ( ! d || ! btn ) {
			return;
		}
		Array.prototype.forEach.call( d.querySelectorAll( '.wpec-pv-device' ), function( b ) {
			var on = b === btn;
			b.setAttribute( 'aria-checked', on ? 'true' : 'false' );
			b.tabIndex = on ? 0 : -1;
		} );
		pvFit();
	}

	$( document ).on( 'click', '#wpec_pv [data-pv="close"]', function( e ) {
		e.preventDefault();
		pvShut();
	} );

	/* A click on the backdrop ( the dialog itself, outside its box ) closes it. */
	$( document ).on( 'click', '#wpec_pv', function( e ) {
		if ( e.target === this ) {
			pvShut();
		}
	} );

	$( document ).on( 'click', '#wpec_pv .wpec-pv-device', function( e ) {
		e.preventDefault();
		pvChoose( this );
	} );

	$( document ).on( 'keydown', '#wpec_pv .wpec-pv-device', function( e ) {
		var keys = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1, Home: 'first', End: 'last' };
		if ( ! Object.prototype.hasOwnProperty.call( keys, e.key ) ) {
			return;
		}
		var all = Array.prototype.slice.call( document.querySelectorAll( '#wpec_pv .wpec-pv-device' ) );
		var at = all.indexOf( this );
		var to = 'first' === keys[ e.key ] ? 0 : ( 'last' === keys[ e.key ] ? all.length - 1 : ( at + keys[ e.key ] + all.length ) % all.length );
		e.preventDefault();
		if ( all[ to ] ) {
			all[ to ].focus();
			pvChoose( all[ to ] );
		}
	} );

	document.addEventListener( 'close', function( e ) {
		if ( e.target && 'wpec_pv' === e.target.id ) {
			pvClosed();
		}
	}, true );

	$( window ).on( 'resize', function() {
		var d = pvDialog();
		if ( d && d.open ) {
			pvFit();
		}
	} );

	window.wpeasycartPageEditor = { open: open, close: close, card: pcOpen, arrange: poOpen, preview: cardPreview, devices: pvOpen };
}( jQuery ) );
