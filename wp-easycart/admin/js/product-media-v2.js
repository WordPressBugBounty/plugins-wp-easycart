/**
 * The product editor's Media section ( 6.0.9, the product media plan, D1–D14 ): window.wpecMediaGallery.
 *
 * One gallery for every plan ( wp_easycart_admin_product_media prints #ecmg and its data in #ecmg_data ). Photos and videos in one list,
 * the first the main photo. Files dropped anywhere on the section or chosen with Upload files go to the Media Library through the REST
 * API, each tile showing its progress; the Media Library window adds several at once; Add from a link asks the server what the link is
 * ( do=link ). A tile opens its details ( alt text, focus point, Replace, Edit image, Move earlier / later, Make main, Remove ); tiles
 * move by dragging or Alt + arrow keys, Space selects one ( Shift + click a range ) for the bulk bar. Everything waits for the editor's
 * Save ( register_section 'media' ): Remove has Undo, Discard puts the page back.
 *
 * Photos per option ( PR 2, Pro ): lists holds the product's one gallery ( main ) and a list per choice of the option the photos
 * follow ( '0' Default ). A photo shown for several choices is one object in several lists. The grid edits one list at a time
 * ( listKey: main, a choice, or all: every choice's photos together, read only for order ); items is the list on show.
 *
 * The photo check ( product-photo-check-v2.js, context gallery ) reads list() and calls replace() for a fix, and repaints on the
 * document's ecmg:drawn event.
 *
 * One gallery everywhere ( PR 3 ): the same markup ( print_panel() ) and this script in three hosts, one at a time on a page. editor:
 * the product editor's Media section, saved with the editor ( register_section ). dialog: the products list's Photos window
 * ( #ecmg_dialog, openDialog() ): the panel is asked for ( do=panel ) and mounted for each product, and saved by its own button
 * ( do=save ). builder: the product builder, for a product not made yet ( product 0 ): the builder moves #ecmg into its step and
 * sends payload() with Create. mount() starts a gallery; ecmg:mounted, ecmg:changed and ecmg:drawn say what happened.
 *
 * @since 6.0.9
 */
( function( $ ) {
	'use strict';

	var $root, cfg, T;
	var host = 'editor';
	var hostDlg = null;
	var opts = {};
	var dirty = false;
	var boundOnce = false;
	var items = [];
	var lists = { main: [] };
	var listKey = 'main';
	var per = null;
	var selected = {};
	var lastPick = null;
	var focusEdits = {};
	var uid = 0;
	var undo = null;
	var toastTimer = 0;
	var open = null;
	var opener = null;
	var dragUid = null;
	var uploads = 0;
	var frames = {};
	var edited = {};

	function esc( s ) {
		return String( null === s || undefined === s ? '' : s ).replace( /[&<>"']/g, function( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}

	/* "%s", "%d" and "%1$s" in order */
	function fill( text, args ) {
		var i = 0;
		return String( text || '' ).replace( /%(\d+\$)?[sd]/g, function( all, at ) {
			var n = at ? parseInt( at, 10 ) - 1 : i++;
			return undefined === args[ n ] ? '' : String( args[ n ] );
		} );
	}

	function say( text ) {
		var $live = $( '#ecmg_live' );
		$live.text( '' );
		window.setTimeout( function() {
			$live.text( text );
		}, 30 );
	}

	function post( data ) {
		data.action = 'ecv2_product_media';
		data.nonce = cfg.nonce;
		data.product_id = cfg.product;
		/* the builder's product isn't made yet: its name titles what is copied into the Media Library */
		if ( ! cfg.product ) {
			data.title = api.title();
		}
		return $.ajax( { url: cfg.ajax, type: 'POST', dataType: 'json', data: data } );
	}

	function make( item ) {
		var it = $.extend( {}, item );
		it.uid = ++uid;
		return it;
	}

	function isVideo( it ) {
		return 'photo' !== it.kind;
	}

	function find( u ) {
		u = parseInt( u, 10 );
		for ( var i = 0; i < items.length; i++ ) {
			if ( items[ i ].uid === u ) {
				return i;
			}
		}
		return -1;
	}

	function ready() {
		return $.grep( items, function( it ) {
			return ! it.uploading && ! it.error;
		} );
	}

	function full() {
		return cfg.limit > 0 && ready().length >= cfg.limit;
	}

	function isReady( it ) {
		return ! it.uploading && ! it.error;
	}

	/* ---------------------------------------------------------------- Photos per option ( PR 2 ) */

	function perOn() {
		return !! ( per && per.can && per.on );
	}

	function opt() {
		return per && per.options ? ( per.options[ per.follow ] || null ) : null;
	}

	/* the option named on the switch: the one the photos follow, else the first the product has */
	function anyOpt() {
		var o = opt();
		if ( ! o && per && per.options ) {
			o = per.options.basic || per.options.modifier || null;
		}
		return o;
	}

	function choices() {
		var o = opt();
		return o ? o.choices : [];
	}

	function setKeys() {
		var keys = [ '0' ];
		$.each( choices(), function( i, c ) {
			keys.push( String( c.id ) );
		} );
		return keys;
	}

	function choiceOf( key ) {
		var found = null;
		$.each( choices(), function( i, c ) {
			if ( String( c.id ) === String( key ) ) {
				found = c;
			}
		} );
		return found;
	}

	function setName( key ) {
		if ( '0' === String( key ) ) {
			return T.default_set;
		}
		var c = choiceOf( key );
		return c ? c.name : '';
	}

	function swatchHtml( key ) {
		var c = choiceOf( key );
		return c && c.swatch ? '<img class="ecmg-swatch" src="' + esc( c.swatch ) + '" alt="">' : '';
	}

	function listOf( key ) {
		key = String( key );
		if ( ! lists[ key ] ) {
			lists[ key ] = [];
		}
		return lists[ key ];
	}

	/* the same photo in two lists is one object: image1 to image5 name a row's own columns, so they are told apart by whose they are */
	function ident( it ) {
		return /^image[1-5]$/.test( it.token || '' ) ? ( it.origin || 'main' ) + ':' + it.token : it.token;
	}

	/* every photo of every choice, Default's first, each once */
	function union() {
		var out = [];
		$.each( setKeys(), function( i, k ) {
			$.each( listOf( k ), function( j, it ) {
				if ( -1 === $.inArray( it, out ) ) {
					out.push( it );
				}
			} );
		} );
		return out;
	}

	function memberOf( it ) {
		return $.grep( setKeys(), function( k ) {
			return -1 !== $.inArray( it, listOf( k ) );
		} );
	}

	/* the photos the product shows: its one gallery, or every choice's */
	function pool() {
		return perOn() ? union() : listOf( 'main' );
	}

	function firstReady( list ) {
		for ( var i = 0; i < list.length; i++ ) {
			if ( isReady( list[ i ] ) ) {
				return list[ i ];
			}
		}
		return null;
	}

	/* the product's main photo: the first in its gallery; with photos per option Default's first, else the first choice's with any */
	function mainItem() {
		if ( ! perOn() ) {
			return listOf( 'main' ).length && isReady( listOf( 'main' )[ 0 ] ) ? listOf( 'main' )[ 0 ] : null;
		}
		var keys = setKeys();
		for ( var i = 0; i < keys.length; i++ ) {
			var it = firstReady( listOf( keys[ i ] ) );
			if ( it ) {
				return it;
			}
		}
		return null;
	}

	function inAll() {
		return 'all' === listKey;
	}

	/* a choice's own tab ( not Default ): its first photo is the one shown first for it */
	function inChoice() {
		return perOn() && ! inAll() && '0' !== listKey;
	}

	/* the list on show */
	function view() {
		listKey = perOn() ? ( per.tab || 'all' ) : 'main';
		if ( perOn() && 'all' !== listKey && -1 === $.inArray( listKey, setKeys() ) ) {
			per.tab = 'all';
			listKey = 'all';
		}
		items = inAll() ? union() : listOf( listKey );
	}

	/* where added photos go: the list on show, or Default's from All photos */
	function target() {
		return inAll() ? listOf( '0' ) : items;
	}

	function each( fn ) {
		$.each( lists, function( k, list ) {
			$.each( list.slice(), function( i, it ) {
				fn( it, k );
			} );
		} );
	}

	function byUid( u ) {
		var found = null;
		u = parseInt( u, 10 );
		each( function( it ) {
			if ( ! found && it.uid === u ) {
				found = it;
			}
		} );
		return found;
	}

	/* a photo in place of another, wherever it shows */
	function swap( old, fresh ) {
		$.each( lists, function( k, list ) {
			var at = $.inArray( old, list );
			if ( -1 !== at ) {
				list[ at ] = fresh;
			}
		} );
	}

	/* off every list ( an upload that failed ), or off every choice ( Remove on All photos ) */
	function dropFrom( obj, sets ) {
		$.each( lists, function( k, list ) {
			var at = $.inArray( obj, list );
			if ( -1 !== at && ( ! sets || 'main' !== k ) ) {
				list.splice( at, 1 );
			}
		} );
	}

	function snapshot() {
		var s = {};
		$.each( lists, function( k, list ) {
			s[ k ] = list.slice();
		} );
		return s;
	}

	/* ---------------------------------------------------------------- Saving */

	/* a list's entries; image1 to image5 shown for another choice are written as their addresses there ( another row's columns differ ) */
	function tokensOf( key ) {
		var out = [];
		$.each( listOf( key ), function( i, it ) {
			if ( ! isReady( it ) || ! it.token ) {
				return;
			}
			var token = it.token;
			if ( /^image[1-5]$/.test( token ) && ( it.origin || 'main' ) !== String( key ) ) {
				var url = String( it.full || '' );
				if ( ! /^(https?:)?\/\//i.test( url ) ) {
					return;
				}
				token = 'image:' + ( 0 === url.indexOf( '//' ) ? window.location.protocol + url : url );
			}
			if ( -1 === $.inArray( token, out ) ) {
				out.push( token );
			}
		} );
		return out;
	}

	function payload() {
		var alts = {};
		each( function( it ) {
			if ( it.id && ! isVideo( it ) && isReady( it ) ) {
				alts[ it.id ] = it.alt || '';
			}
		} );
		var out = { tokens: tokensOf( 'main' ), alts: alts, focus: focusEdits };
		if ( per && per.can ) {
			out.per = { on: perOn() ? 1 : 0, follow: per.follow, sets: {} };
			if ( perOn() ) {
				$.each( setKeys(), function( i, k ) {
					out.per.sets[ k ] = tokensOf( k );
				} );
			}
		}
		return out;
	}

	/* something the host saves changed: the editor marks its section, the list's window and the builder hear ecmg:changed */
	function changed() {
		dirty = true;
		if ( 'editor' === host && window.ecdv2 && 'function' === typeof window.ecdv2.mark_dirty ) {
			window.ecdv2.mark_dirty( 'media' );
		}
		$( document ).trigger( 'ecmg:changed', [ host ] );
	}

	function register( tries ) {
		if ( window.ecdv2 && 'function' === typeof window.ecdv2.register_section ) {
			window.ecdv2.register_section( 'media', function() {
				return { media: JSON.stringify( payload() ) };
			} );
			askBeforeLosing();
			return;
		}
		if ( ( tries || 0 ) < 60 ) {
			window.setTimeout( function() {
				register( ( tries || 0 ) + 1 );
			}, 100 );
		}
	}

	/* A Free store saving a product that still has Pro media ( more photos, video, photos per option ) loses them: asked once, in
	   the page, before the editor's Save runs. */
	function askBeforeLosing() {
		var asked = false;
		var orig = window.ecdv2.save_all;
		if ( ! $( '#ecmg_legacy' ).length || 'function' !== typeof orig || 'function' !== typeof window.ecdv2_confirm ) {
			return;
		}
		window.ecdv2.save_all = function() {
			var args = arguments;
			var self = this;
			if ( asked || ! $root.hasClass( 'is-dirty' ) ) {
				return orig.apply( self, args );
			}
			window.ecdv2_confirm( { title: T.lossy_title, message: T.lossy, confirm_label: T.lossy_save, cancel_label: T.cancel, danger: true } ).then( function( ok ) {
				if ( ok ) {
					asked = true;
					orig.apply( self, args );
				}
			} );
			return false;
		};
	}

	/* ---------------------------------------------------------------- Drawing */

	function tileHtml( it, i, count ) {
		var main = isReady( it ) && ( inAll() ? it === mainItem() : 0 === i );
		var over = ! perOn() && cfg.limit > 0 && i >= cfg.limit;
		var kind = isVideo( it ) ? T.video : T.photo;
		var fors = inAll() ? $.map( memberOf( it ), setName ) : [];
		var name = fill( T.tile, [ kind, i + 1, count ] ) + ( main ? ', ' + ( inChoice() ? fill( T.is_first, [ setName( listKey ) ] ) : T.is_main ) : '' ) + ( fors.length ? ', ' + fill( T.shows_for, [ fors.join( ', ' ) ] ) : '' ) + ( over ? ', ' + T.not_kept : '' ) + ( it.alt ? ', ' + it.alt : '' );
		var h = '<div class="ecmg-tile' + ( main ? ' is-main' : '' ) + ( over ? ' is-over' : '' ) + ( fors.length ? ' has-for' : '' ) + ( selected[ it.uid ] ? ' is-selected' : '' ) + ( it.uploading ? ' is-uploading' : '' ) + ( it.error || it.missing ? ' is-error' : '' ) + '" role="listitem" data-uid="' + it.uid + '" data-token="' + esc( it.token ) + '"' + ( cfg.locked || it.uploading || inAll() ? '' : ' draggable="true"' ) + '>';
		var pic = it.thumb || it.src;
		if ( main && it.src ) {
			pic = it.src;
		}
		if ( it.uploading || it.error ) {
			h += '<div class="ecmg-up">' + ( it.preview ? '<img src="' + esc( it.preview ) + '" alt="">' : '' ) + '<span class="ecmg-up-name">' + esc( it.name ) + '</span>';
			if ( it.error ) {
				h += '<span class="ecmg-up-error" role="alert">' + esc( it.error ) + '</span><button type="button" class="ecmg-tool" data-ecmg-act="dismiss" aria-label="' + esc( T.remove ) + '">✕</button>';
			} else {
				h += '<span class="ecmg-progress" role="progressbar" aria-label="' + esc( T.uploading + ' ' + it.name ) + '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + ( it.progress || 0 ) + '"><span style="width:' + ( it.progress || 0 ) + '%"></span></span>';
			}
			return h + '</div></div>';
		}
		h += '<button type="button" class="ecmg-open" data-ecmg-act="details" aria-label="' + esc( name ) + '" aria-describedby="ecmg_help">';
		if ( pic ) {
			h += '<img src="' + esc( pic ) + '" alt="" loading="lazy" draggable="false">';
		} else {
			h += '<span class="ecmg-nopic" aria-hidden="true">' + ( isVideo( it ) ? '▶' : '?' ) + '</span>';
		}
		h += '</button>';
		if ( main ) {
			h += '<span class="ecmg-badge">' + esc( inChoice() ? T.first : T.main ) + '</span>';
		}
		if ( fors.length ) {
			/* All photos: the choices it shows for ( the first three, then +N ) */
			h += '<span class="ecmg-for" aria-hidden="true">' + $.map( fors.slice( 0, 3 ), function( n ) {
				return '<span>' + esc( n ) + '</span>';
			} ).join( '' ) + ( fors.length > 3 ? '<span>+' + ( fors.length - 3 ) + '</span>' : '' ) + '</span>';
		}
		if ( isVideo( it ) ) {
			h += '<span class="ecmg-play" aria-hidden="true"><span></span></span><span class="ecmg-kind">' + esc( 'youtube' === it.kind ? 'YouTube' : ( 'vimeo' === it.kind ? 'Vimeo' : T.video ) ) + '</span>';
		}
		if ( over ) {
			h += '<span class="ecmg-over" aria-hidden="true">' + esc( T.not_kept ) + '</span>';
		}
		if ( ! cfg.locked ) {
			h += '<label class="ecmg-pick"><input type="checkbox" data-ecmg-pick="' + it.uid + '"' + ( selected[ it.uid ] ? ' checked' : '' ) + '><span class="screen-reader-text">' + esc( T.select + ' ' + fill( T.tile, [ kind, i + 1, count ] ) ) + '</span></label>';
			h += '<span class="ecmg-tools">';
			if ( ! main && ! inAll() ) {
				var first = inChoice() ? fill( T.make_first, [ setName( listKey ) ] ) : T.make_main;
				h += '<button type="button" class="ecmg-tool" data-ecmg-act="main" title="' + esc( first ) + '" aria-label="' + esc( first + ': ' + fill( T.tile, [ kind, i + 1, count ] ) ) + '"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/></svg></button>';
			}
			var off = removeWords();
			h += '<button type="button" class="ecmg-tool" data-ecmg-act="remove" title="' + esc( off ) + '" aria-label="' + esc( off + ': ' + fill( T.tile, [ kind, i + 1, count ] ) ) + '"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2m-9 0 1 14h8l1-14"/></svg></button>';
			h += '</span>';
		}
		return h + '</div>';
	}

	/* Remove's words: off every choice on All photos, off the open choice on its tab */
	function removeWords() {
		if ( inAll() ) {
			return T.remove_all;
		}
		return perOn() ? fill( T.remove_from, [ setName( listKey ) ] ) : T.remove;
	}

	/* the switch, which option the photos follow, the tabs, what the tab means, the ⋯ menu */
	function paintPer() {
		var $per = $( '#ecmg_per' );
		if ( ! $per.length || $per.hasClass( 'is-locked' ) || ! per ) {
			return;
		}
		var on = perOn();
		var o = opt();
		var any = anyOpt();
		$( '#ecmg_per_switch' ).attr( 'aria-checked', on ? 'true' : 'false' );
		$( '#ecmg_per_words' ).text( fill( T.per_switch, [ any ? any.name : '' ] ) );
		var kinds = $.grep( [ 'basic', 'modifier' ], function( k ) {
			return !! per.options[ k ];
		} );
		var follow = on && per[ 'switch' ] && kinds.length > 0;
		$( '#ecmg_per_follow_wrap' ).prop( 'hidden', ! follow );
		if ( follow ) {
			var $sel = $( '#ecmg_per_follow' );
			var sig = kinds.join( ',' ) + '|' + per.follow;
			if ( $sel.attr( 'data-sig' ) !== sig ) {
				$sel.html( $.map( kinds, function( k ) {
					return '<option value="' + k + '"' + ( k === per.follow ? ' selected' : '' ) + '>' + esc( fill( T[ 'follow_' + k ], [ per.options[ k ].name ] ) ) + '</option>';
				} ).join( '' ) ).attr( 'data-sig', sig );
			}
		}
		$( '#ecmg_menu_wrap' ).prop( 'hidden', ! on );
		var $tabs = $( '#ecmg_tabs' ).prop( 'hidden', ! on );
		var words = '';
		var warn = false;
		if ( on ) {
			var tabs = [ { key: 'all', name: T.all_photos, n: $.grep( union(), isReady ).length } ];
			$.each( setKeys(), function( i, k ) {
				tabs.push( { key: k, name: setName( k ), n: $.grep( listOf( k ), isReady ).length } );
			} );
			var h = '';
			$.each( tabs, function( i, t ) {
				var sel = t.key === listKey;
				h += '<button type="button" role="tab" class="ecmg-tab' + ( t.n ? '' : ' is-empty' ) + '" id="ecmg_tab_' + esc( t.key ) + '" aria-selected="' + ( sel ? 'true' : 'false' ) + '" aria-controls="ecmg_grid" tabindex="' + ( sel ? '0' : '-1' ) + '" data-ecmg-tab="' + esc( t.key ) + '">' + ( 'all' === t.key ? '' : swatchHtml( t.key ) ) + '<span class="ecmg-tab-name">' + esc( t.name ) + '</span><span class="ecmg-tab-n" aria-label="' + esc( fill( T.tab_count, [ t.n ] ) ) + '">' + t.n + '</span></button>';
			} );
			var had = $tabs[ 0 ] && $tabs[ 0 ].contains( document.activeElement );
			$tabs.html( h );
			if ( had ) {
				$( '#ecmg_tab_' + listKey ).trigger( 'focus' );
			}
			if ( ! o ) {
				words = T.no_option;
				warn = true;
			} else if ( inAll() ) {
				words = fill( T.say_all, [ o.name ] );
			} else if ( '0' === listKey ) {
				words = fill( T.say_default, [ o.name ] );
			} else if ( ! $.grep( items, isReady ).length ) {
				words = fill( T.say_empty, [ setName( listKey ) ] );
				warn = true;
			} else {
				words = fill( T.say_choice, [ setName( listKey ) ] );
			}
		}
		$( '#ecmg_per_say' ).text( words ).prop( 'hidden', ! words ).toggleClass( 'is-warn', warn );
		$( '#ecmg_grid' ).attr( 'aria-label', on ? ( inAll() ? T.all_photos : setName( listKey ) ) : $( '#ecmg_grid' ).attr( 'data-label' ) );
		$( '#ecmg_bulk_for_wrap' ).prop( 'hidden', ! on || cfg.locked );
		$( '#ecmg_bulk [data-ecmg-bulk="first"]' ).prop( 'hidden', inAll() );
	}

	function picked() {
		return $.grep( items, function( it ) {
			return !! selected[ it.uid ] && isReady( it );
		} );
	}

	/* the bulk bar's Shows for…: each choice ticked when every selected photo shows for it, mixed when some do */
	function paintBulkFor() {
		var sel = picked();
		$( '#ecmg_bulk_for_menu' ).html( $.map( setKeys(), function( k ) {
			var n = $.grep( sel, function( it ) {
				return -1 !== $.inArray( it, listOf( k ) );
			} ).length;
			var state = 0 === n ? 'false' : ( n === sel.length ? 'true' : 'mixed' );
			return '<button type="button" role="menuitemcheckbox" aria-checked="' + state + '" data-ecmg-for="' + esc( k ) + '">' + swatchHtml( k ) + '<span>' + esc( setName( k ) ) + '</span></button>';
		} ).join( '' ) );
	}

	function menu( $btn, $menu, show ) {
		$menu.prop( 'hidden', ! show );
		$btn.attr( 'aria-expanded', show ? 'true' : 'false' );
		if ( show ) {
			$menu.find( '[role^="menuitem"]' ).first().trigger( 'focus' );
		}
	}

	function closeMenus() {
		menu( $( '#ecmg_menu_btn' ), $( '#ecmg_menu' ), false );
		menu( $( '#ecmg_bulk_for' ), $( '#ecmg_bulk_for_menu' ), false );
	}

	function setPer( on ) {
		if ( ! per || ! per.can || cfg.locked ) {
			return;
		}
		per.on = !! on;
		var seeded = false;
		if ( per.on ) {
			/* the first time: the photos the product shows now show for every choice until one gets its own */
			var empty = true;
			$.each( setKeys(), function( i, k ) {
				if ( listOf( k ).length ) {
					empty = false;
				}
			} );
			if ( empty ) {
				$.each( listOf( 'main' ), function( i, it ) {
					if ( isReady( it ) ) {
						listOf( '0' ).push( it );
					}
				} );
				seeded = listOf( '0' ).length > 0;
			}
			per.tab = 'all';
		}
		selected = {};
		draw();
		$( '#ecmg_per_switch' ).trigger( 'focus' );
		var o = anyOpt();
		say( per.on ? fill( seeded ? T.per_on_seeded : T.per_on, [ o ? o.name : '' ] ) : T.per_off );
		changed();
	}

	function setTab( key, focus ) {
		if ( ! perOn() ) {
			return;
		}
		per.tab = String( key );
		selected = {};
		draw();
		if ( focus ) {
			$( '#ecmg_tab_' + per.tab ).trigger( 'focus' );
		}
	}

	function draw( focusUid, focusWhat ) {
		view();
		var count = items.length;
		var h = '';
		$.each( items, function( i, it ) {
			h += tileHtml( it, i, count );
		} );
		if ( ! cfg.locked ) {
			if ( full() ) {
				if ( ! cfg.pro ) {
					h += '<div class="ecmg-addwrap" role="listitem"><button type="button" class="ecmg-add is-locked" id="ecmg_more"><span class="ecv2-chip ecv2-chip-plan">' + esc( $( '#ecmg_upsell .ecv2-chip' ).text() || 'Pro' ) + '</span><b>' + esc( T.more_locked ) + '</b></button></div>';
				}
			} else {
				h += '<div class="ecmg-addwrap" role="listitem"><button type="button" class="ecmg-add" id="ecmg_add"><span class="ecmg-plus" aria-hidden="true">+</span><b>' + esc( cfg.pro ? T.add : T.add_photo ) + '</b><span>' + esc( cfg.limit > 0 ? fill( T.left, [ cfg.limit - ready().length, cfg.limit ] ) : T.add_hint ) + '</span></button></div>';
			}
		}
		$( '#ecmg_grid' ).html( h );
		$( '#ecmg_drop_say' ).html( full() && ! cfg.pro ? esc( T.drop_full ) : '<b>' + esc( T.drop ) + '</b> · ' + esc( T.drop_types ) );
		paintPer();
		paintBulk();
		if ( focusUid ) {
			var $t = $( '#ecmg_grid .ecmg-tile[data-uid="' + focusUid + '"]' );
			var $f = 'pick' === focusWhat ? $t.find( '[data-ecmg-pick]' ) : $t.find( '.ecmg-open' );
			if ( ! $f.length ) {
				$f = $t.find( '.ecmg-open' );
			}
			$f.trigger( 'focus' );
		}
		$( document ).trigger( 'ecmg:drawn' );
	}

	function paintBulk() {
		var n = 0;
		var u;
		for ( u in selected ) {
			if ( selected.hasOwnProperty( u ) && selected[ u ] ) {
				if ( -1 === find( u ) ) {
					delete selected[ u ];
				} else {
					n++;
				}
			}
		}
		$( '#ecmg_bulk' ).prop( 'hidden', 0 === n );
		$( '#ecmg_bulk_count' ).text( fill( T.n_selected, [ n ] ) );
		$( '#ecmg' ).toggleClass( 'has-selected', n > 0 );
	}

	/* ---------------------------------------------------------------- Changes */

	function toast( text, canUndo ) {
		/* inside the details window, or the list's Photos window, while it is open: a modal dialog hides the page under it */
		var dlg = document.getElementById( 'ecmg_details' );
		$( '#ecmg_toast' ).appendTo( dlg && dlg.open ? dlg : ( hostDlg && hostDlg.open ? hostDlg : document.body ) );
		$( '#ecmg_toast_text' ).text( text );
		$( '#ecmg_toast_undo' ).prop( 'hidden', ! canUndo );
		$( '#ecmg_toast' ).prop( 'hidden', false );
		window.clearTimeout( toastTimer );
		toastTimer = window.setTimeout( function() {
			$( '#ecmg_toast' ).prop( 'hidden', true );
			undo = null;
		}, 7000 );
	}

	function move( u, to ) {
		var at = find( u );
		if ( -1 === at ) {
			return;
		}
		if ( inAll() ) {
			/* All photos has no order of its own: each choice's tab has */
			say( T.order_in_tab );
			return;
		}
		to = Math.max( 0, Math.min( items.length - 1, to ) );
		if ( to === at ) {
			return;
		}
		var it = items.splice( at, 1 )[ 0 ];
		items.splice( to, 0, it );
		draw( u );
		say( 0 === to ? ( inChoice() ? fill( T.is_first, [ setName( listKey ) ] ) : T.now_main ) : fill( T.moved, [ to + 1, items.length ] ) );
		changed();
	}

	function remove( uids ) {
		var objs = [];
		var first = -1;
		undo = snapshot();
		$.each( uids, function( i, u ) {
			var at = find( u );
			if ( -1 !== at ) {
				objs.push( items[ at ] );
				first = -1 === first ? at : Math.min( first, at );
			}
		} );
		if ( ! objs.length ) {
			undo = null;
			return;
		}
		$.each( objs, function( i, obj ) {
			delete selected[ obj.uid ];
			if ( inAll() ) {
				dropFrom( obj, true );
			} else {
				var at = $.inArray( obj, items );
				if ( -1 !== at ) {
					items.splice( at, 1 );
				}
			}
		} );
		view();
		var next = items[ Math.min( Math.max( 0, first ), items.length - 1 ) ];
		draw( next ? next.uid : null );
		if ( ! next ) {
			$( '#ecmg_add' ).trigger( 'focus' );
		}
		var gone = objs.length;
		var text;
		if ( perOn() && ! inAll() ) {
			text = 1 === gone ? fill( T.taken_off, [ setName( listKey ) ] ) : fill( T.taken_off_n, [ gone, setName( listKey ) ] );
		} else {
			text = 1 === gone ? T.removed : fill( T.removed_n, [ gone ] );
		}
		toast( text, true );
		say( text );
		changed();
	}

	/* Photos into the list on show ( Default's from All photos ). A photo the product already shows elsewhere is that same photo here
	   too, so it shows for this choice as well. */
	function add( list, at ) {
		var dest = target();
		var added = [];
		var known = pool();
		$.each( list, function( i, item ) {
			if ( cfg.limit > 0 && $.grep( dest, isReady ).length + added.length >= cfg.limit ) {
				return false;
			}
			var same = null;
			$.each( known, function( j, it ) {
				if ( ! same && isReady( it ) && ident( it ) === ident( item ) ) {
					same = it;
				}
			} );
			if ( same ) {
				if ( -1 === $.inArray( same, dest ) && -1 === $.inArray( same, added ) ) {
					added.push( same );
				}
				return;
			}
			added.push( make( item ) );
		} );
		if ( ! added.length ) {
			return [];
		}
		if ( 'number' === typeof at ) {
			Array.prototype.splice.apply( dest, [ at, 0 ].concat( added ) );
		} else {
			Array.prototype.push.apply( dest, added );
		}
		return added;
	}

	/* what Added says: which choice they went to, with photos per option */
	function addedWords( n ) {
		if ( perOn() ) {
			return fill( T.added_to, [ setName( inAll() ? '0' : listKey ) ] );
		}
		return 1 === n ? T.added : fill( T.added_n, [ n ] );
	}

	/* A video from the Media Library or an upload: the gallery keeps it as video:URL:::POSTER ( the product page plays video: entries;
	   a plain attachment id is read as a photo ). */
	function videoToken( item, poster ) {
		var it = $.extend( {}, item );
		it.kind = 'video';
		it.link = it.link || it.full;
		it.poster = poster || '';
		it.token = 'video:' + it.link + ':::' + it.poster;
		it.thumb = poster || '';
		it.src = poster || '';
		it.id = 0;
		return it;
	}

	/* the video's picture from about its first second ( a canvas of the local file or the same-site address ) */
	function grabFrame( source ) {
		var d = $.Deferred();
		var video = document.createElement( 'video' );
		var url = 'string' === typeof source ? source : window.URL.createObjectURL( source );
		var done = false;
		function finish( blob ) {
			if ( done ) {
				return;
			}
			done = true;
			if ( 'string' !== typeof source ) {
				window.URL.revokeObjectURL( url );
			}
			if ( blob ) {
				d.resolve( blob );
			} else {
				d.reject();
			}
		}
		video.muted = true;
		video.preload = 'metadata';
		video.crossOrigin = 'anonymous';
		video.addEventListener( 'loadedmetadata', function() {
			video.currentTime = Math.min( 1, ( video.duration || 2 ) / 10 );
		} );
		video.addEventListener( 'seeked', function() {
			try {
				var canvas = document.createElement( 'canvas' );
				canvas.width = video.videoWidth;
				canvas.height = video.videoHeight;
				canvas.getContext( '2d' ).drawImage( video, 0, 0 );
				canvas.toBlob( function( blob ) {
					finish( blob );
				}, 'image/jpeg', 0.86 );
			} catch ( e ) {
				finish( null );
			}
		} );
		video.addEventListener( 'error', function() {
			finish( null );
		} );
		window.setTimeout( function() {
			finish( null );
		}, 12000 );
		video.src = url;
		return d.promise();
	}

	/* ---------------------------------------------------------------- Uploads */

	function uploadFile( file, onProgress ) {
		var d = $.Deferred();
		var xhr = new window.XMLHttpRequest();
		var form = new window.FormData();
		form.append( 'file', file, file.name || 'upload' );
		if ( cfg.title ) {
			form.append( 'alt_text', '' );
		}
		xhr.open( 'POST', cfg.rest );
		xhr.setRequestHeader( 'X-WP-Nonce', cfg.restNonce );
		xhr.upload.onprogress = function( e ) {
			if ( e.lengthComputable && onProgress ) {
				onProgress( Math.round( e.loaded / e.total * 100 ) );
			}
		};
		xhr.onload = function() {
			var r = null;
			try {
				r = JSON.parse( xhr.responseText );
			} catch ( err ) {
				r = null;
			}
			if ( xhr.status >= 200 && xhr.status < 300 && r && r.id ) {
				d.resolve( r );
			} else {
				d.reject( r && r.message ? r.message : T.failed );
			}
		};
		xhr.onerror = function() {
			d.reject( T.failed );
		};
		xhr.send( form );
		return d.promise();
	}

	function itemsFor( ids ) {
		return post( { 'do': 'items', ids: ids } ).then( function( r ) {
			return r && r.success ? r.data.items : $.Deferred().reject( r && r.data ? r.data.message : T.failed );
		} );
	}

	function upload( files, at ) {
		var list = [];
		var notes = [];
		$.each( files, function( i, file ) {
			var type = String( file.type || '' );
			var video = 0 === type.indexOf( 'video/' );
			if ( 0 !== type.indexOf( 'image/' ) && ! video ) {
				notes.push( fill( T.not_media, [ file.name ] ) );
				return;
			}
			if ( video && ! cfg.pro ) {
				notes.push( fill( T.no_video, [ file.name ] ) );
				return;
			}
			if ( cfg.maxBytes && file.size > cfg.maxBytes ) {
				notes.push( fill( T.too_big, [ file.name ] ) );
				return;
			}
			if ( cfg.limit > 0 && ready().length + list.length >= cfg.limit ) {
				notes.push( fill( T.full, [ cfg.limit ] ) );
				return false;
			}
			list.push( file );
		} );
		if ( notes.length ) {
			toast( notes.join( ' ' ), false );
			say( notes.join( ' ' ) );
		}
		if ( ! list.length ) {
			return;
		}
		var made = [];
		var dest = target();
		$.each( list, function( i, file ) {
			var it = make( { token: '', kind: 0 === String( file.type ).indexOf( 'video/' ) ? 'video' : 'photo', name: file.name, uploading: true, progress: 0 } );
			if ( 'photo' === it.kind && window.URL && window.URL.createObjectURL ) {
				it.preview = window.URL.createObjectURL( file );
			}
			made.push( it );
		} );
		if ( 'number' === typeof at ) {
			Array.prototype.splice.apply( dest, [ at, 0 ].concat( made ) );
		} else {
			Array.prototype.push.apply( dest, made );
		}
		draw();
		say( T.uploading );
		$.each( list, function( i, file ) {
			var it = made[ i ];
			uploads++;
			uploadFile( file, function( pct ) {
				it.progress = pct;
				var $bar = $( '#ecmg_grid .ecmg-tile[data-uid="' + it.uid + '"] .ecmg-progress' );
				$bar.attr( 'aria-valuenow', pct ).children( 'span' ).css( 'width', pct + '%' );
			} ).then( function( r ) {
				return itemsFor( [ r.id ] ).then( function( got ) {
					if ( ! got.length ) {
						return $.Deferred().reject( T.failed );
					}
					if ( 'video' !== got[ 0 ].kind ) {
						return got[ 0 ];
					}
					/* a video: its picture from the file, uploaded too */
					return grabFrame( file ).then( function( blob ) {
						return uploadFile( new window.File( [ blob ], String( file.name ).replace( /\.[^.]+$/, '' ) + '-picture.jpg', { type: 'image/jpeg' } ) ).then( function( p ) {
							return videoToken( got[ 0 ], p.source_url );
						} );
					}, function() {
						return videoToken( got[ 0 ], '' );
					} );
				} );
			} ).done( function( item ) {
				if ( it.preview ) {
					window.URL.revokeObjectURL( it.preview );
				}
				if ( byUid( it.uid ) ) {
					swap( it, make( item ) );
					changed();
				}
			} ).fail( function( message ) {
				it.uploading = false;
				it.error = message || T.failed;
			} ).always( function() {
				uploads--;
				draw();
				if ( 0 === uploads ) {
					say( addedWords( list.length ) );
				}
			} );
		} );
	}

	/* ---------------------------------------------------------------- The Media Library */

	function frame( key, opts, onPick ) {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		if ( ! frames[ key ] ) {
			frames[ key ] = window.wp.media( {
				title: opts.title,
				button: { text: opts.button },
				multiple: !! opts.multiple,
				library: { type: opts.type }
			} );
		}
		var f = frames[ key ];
		/*
		 * The Media Library can't show above the details window ( a modal dialog is in the top layer ): the window steps aside while
		 * the library is open and comes back when it closes, chosen or not.
		 */
		var dlg = document.getElementById( 'ecmg_details' );
		var back = !! ( dlg && dlg.open && open );
		/* the products list's Photos window steps aside too, and comes back with the library */
		var hostBack = !! ( hostDlg && hostDlg.open );
		var hostFocus = hostBack ? document.activeElement : null;
		if ( back ) {
			keepDetails();
			dlg.close();
		}
		if ( hostBack ) {
			hostDlg.close();
		}
		if ( f.ecmgClose ) {
			f.off( 'close', f.ecmgClose );
		}
		f.ecmgClose = function() {
			if ( ! back && ! hostBack ) {
				return;
			}
			window.setTimeout( function() {
				if ( hostBack && hostDlg && ! hostDlg.open ) {
					hostDlg.showModal();
				}
				if ( back && dlg && ! dlg.open && open && byUid( open ) ) {
					details( open );
				} else if ( hostBack ) {
					$( hostFocus && document.body.contains( hostFocus ) ? hostFocus : '#ecmg_add' ).first().trigger( 'focus' );
				}
			}, 0 );
		};
		f.on( 'close', f.ecmgClose );
		f.off( 'select' ).on( 'select', function() {
			var ids = f.state().get( 'selection' ).map( function( a ) {
				return a.id;
			} );
			onPick( ids );
		} );
		f.open();
	}

	function fromLibrary() {
		frame( 'add', { title: T.library, button: T.library_btn, multiple: cfg.limit !== 1, type: cfg.pro ? [ 'image', 'video' ] : 'image' }, function( ids ) {
			itemsFor( ids ).done( function( got ) {
				var waits = [];
				var list = [];
				$.each( got, function( i, item ) {
					if ( 'photo' === item.kind ) {
						list.push( item );
						return;
					}
					if ( ! cfg.pro ) {
						return;
					}
					/* keep the place: the picture is worked out, then the video goes in */
					var slot = list.length;
					list.push( null );
					waits.push( grabFrame( item.full ).then( function( blob ) {
						return uploadFile( new window.File( [ blob ], ( item.name || 'video' ).replace( /\.[^.]+$/, '' ) + '-picture.jpg', { type: 'image/jpeg' } ) ).then( function( p ) {
							list[ slot ] = videoToken( item, p.source_url );
						} );
					}, function() {
						list[ slot ] = videoToken( item, '' );
					} ) );
				} );
				$.when.apply( $, waits ).always( function() {
					var added = add( $.grep( list, function( x ) {
						return !! x;
					} ) );
					if ( added.length ) {
						draw( added[ 0 ].uid );
						say( addedWords( added.length ) );
						changed();
					} else if ( full() ) {
						toast( fill( T.full, [ cfg.limit ] ), false );
					}
				} );
			} ).fail( function( message ) {
				toast( message || T.failed, false );
			} );
		} );
	}

	/* ---------------------------------------------------------------- Links */

	function linkKind( v ) {
		v = $.trim( v );
		if ( '' === v ) {
			return '';
		}
		if ( /(youtube\.com|youtu\.be|youtube-nocookie\.com)/i.test( v ) ) {
			return 'yt';
		}
		if ( /vimeo\.com/i.test( v ) ) {
			return 'vimeo';
		}
		if ( /\.(mp4|webm|mov|m4v)(\?|#|$)/i.test( v ) ) {
			return 'video';
		}
		return 'image';
	}

	/* the line under the link box: a hint, or why the link can't be added ( is-bad, and the box marked invalid ) */
	function linkTell( text, bad ) {
		$( '#ecmg_link_say' ).toggleClass( 'is-bad', !! bad ).text( text );
		$( '#ecmg_link' ).attr( 'aria-invalid', bad ? 'true' : 'false' );
	}

	function linkSay() {
		var kind = linkKind( $( '#ecmg_link' ).val() );
		var words = { yt: T.link_yt, vimeo: T.link_vimeo, video: T.link_video, image: T.link_image };
		linkTell( kind ? words[ kind ] : T.link_hint );
	}

	/* a link to a web page: the picture the page shares ( og:image ), offered in one click */
	function linkPage( url ) {
		var $say = $( '#ecmg_link_say' );
		linkTell( T.link_page, true );
		$say.append( '<span class="ecmg-link-page"><img src="' + esc( url ) + '" alt="" referrerpolicy="no-referrer" loading="lazy"><span class="ecmg-link-page-say">' + esc( T.link_page_pic ) + '</span><button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" data-ecmg-page-image="' + esc( url ) + '">' + esc( T.link_page_use ) + '</button></span>' );
		/* a picture the browser can't show ( a site that blocks it elsewhere ) may still be copied in: the button stays */
		$say.find( '.ecmg-link-page img' ).on( 'error', function() {
			$( this ).remove();
		} );
	}

	function addLink() {
		var url = $.trim( $( '#ecmg_link' ).val() );
		if ( '' === url ) {
			$( '#ecmg_link' ).trigger( 'focus' );
			return;
		}
		var $btn = $( '#ecmg_link_add' ).prop( 'disabled', true );
		linkTell( T.checking );
		post( { 'do': 'link', url: url } ).done( function( r ) {
			if ( r && r.success ) {
				var added = add( r.data.items );
				$( '#ecmg_link' ).val( '' );
				linkTell( r.data.note || T.added );
				if ( added.length ) {
					draw( added[ 0 ].uid );
					changed();
				}
				return;
			}
			var d = r && r.data ? r.data : {};
			if ( d.page_image ) {
				linkPage( d.page_image );
				return;
			}
			/* a plan refusal names the plan; its button is the plan line under the gallery */
			linkTell( d.message || T.failed, true );
		} ).fail( function() {
			linkTell( T.failed, true );
		} ).always( function() {
			$btn.prop( 'disabled', false );
		} );
	}

	/* ---------------------------------------------------------------- Edit image */

	/* photos sent to WordPress's image editor, read again when this page is back in view */
	function editedBack() {
		var ids = $.map( edited, function( on, id ) {
			return parseInt( id, 10 );
		} );
		if ( ! ids.length ) {
			return;
		}
		itemsFor( ids ).done( function( got ) {
			var moved = false;
			var save = false;
			$.each( got, function( i, fresh ) {
				each( function( it ) {
					if ( parseInt( it.id, 10 ) !== parseInt( fresh.id, 10 ) || ( it.full === fresh.full && it.w === fresh.w && it.h === fresh.h ) ) {
						return;
					}
					it.src = fresh.src;
					it.thumb = fresh.thumb;
					it.full = fresh.full;
					it.w = fresh.w;
					it.h = fresh.h;
					it.name = fresh.name;
					if ( String( it.id ) !== String( it.token ) ) {
						it.token = String( it.id );
						save = true;
					}
					moved = true;
				} );
			} );
			if ( ! moved ) {
				return;
			}
			draw();
			var dlg = document.getElementById( 'ecmg_details' );
			if ( open && dlg && dlg.open ) {
				details( open );
			}
			if ( save ) {
				changed();
			}
			if ( window.wpecPhotoCheck && 'function' === typeof window.wpecPhotoCheck.recheckAll ) {
				window.wpecPhotoCheck.recheckAll();
			}
			toast( save ? T.edited_save : T.edited, false );
		} );
	}

	/* ---------------------------------------------------------------- Details */

	/* Write with AI's words, in the details window itself ( nothing under a modal dialog can be seen ) */
	function aiSay( text, bad ) {
		$( '#ecmg_d_alt_say' ).text( text || '' ).toggleClass( 'is-bad', !! bad ).prop( 'hidden', ! text );
	}

	/* the photo the details window shows ( in any list: Shows for can take it off the one on show ) */
	function current() {
		return open ? byUid( open ) : null;
	}

	/* Shows for: a box per choice ( Default first ), ticked where the photo shows */
	function paintFor( it ) {
		var on = perOn() && !! it;
		$( '#ecmg_d_for' ).prop( 'hidden', ! on );
		if ( ! on ) {
			return;
		}
		$( '#ecmg_d_for_list' ).html( $.map( setKeys(), function( k ) {
			var id = 'ecmg_d_for_' + k;
			return '<label class="ecmg-d-for-item" for="' + esc( id ) + '"><input type="checkbox" id="' + esc( id ) + '" value="' + esc( k ) + '"' + ( -1 !== $.inArray( it, listOf( k ) ) ? ' checked' : '' ) + ( cfg.locked ? ' disabled' : '' ) + '>' + swatchHtml( k ) + '<span>' + esc( setName( k ) ) + '</span></label>';
		} ).join( '' ) );
		$( '#ecmg_d_for_help' ).text( T.for_help );
	}

	function focusOf( it ) {
		if ( it.id && focusEdits[ it.id ] ) {
			var p = focusEdits[ it.id ].split( ',' );
			return { x: parseFloat( p[ 0 ] ), y: parseFloat( p[ 1 ] ) };
		}
		return it.focus || { x: 50, y: 50 };
	}

	function paintFocus( it ) {
		var f = focusOf( it );
		$( '#ecmg_d_prev .ecmg-d-dot' ).css( { left: f.x + '%', top: f.y + '%' } );
	}

	function details( u ) {
		var at = find( u );
		var it = byUid( u );
		if ( ! it ) {
			return;
		}
		var dlg = document.getElementById( 'ecmg_details' );
		if ( open !== it.uid ) {
			aiSay( '' );
		}
		open = it.uid;
		opener = document.activeElement;
		var video = isVideo( it );
		$( '#ecmg_d_title' ).text( video ? T.video_d : T.photo_d );
		var pic = it.src || it.thumb;
		$( '#ecmg_d_prev' ).html( pic ? '<span class="ecmg-d-frame"><img src="' + esc( pic ) + '" alt="">' + ( video || ! it.id ? '' : '<span class="ecmg-d-dot" aria-hidden="true"></span>' ) + '</span>' : '<span class="ecmg-nopic">' + ( video ? '▶' : '?' ) + '</span>' ).toggleClass( 'can-focus', ! video && !! it.id && ! cfg.locked ).attr( 'tabindex', ! video && it.id && ! cfg.locked ? '0' : '-1' ).attr( 'aria-label', T.photo_d );
		$( '#ecmg_d_prev_help' ).prop( 'hidden', video || ! it.id || cfg.locked );
		if ( ! video && it.id ) {
			paintFocus( it );
		}
		$( '#ecmg_d_video' ).prop( 'hidden', ! video );
		$( '#ecmg_d_video_say' ).text( it.poster ? T.has_poster : T.no_poster );
		$( '#ecmg_d_alt_field' ).prop( 'hidden', video || ! it.id );
		$( '#ecmg_d_alt' ).val( it.alt || '' ).prop( 'readonly', !! cfg.locked );
		$( '#ecmg_d_alt_ai' ).prop( 'hidden', ! cfg.ai || ! window.wpecPhotoCheck || cfg.locked );
		$( '#ecmg_d_alt_name' ).prop( 'hidden', !! cfg.locked );
		var facts = '';
		if ( it.missing ) {
			facts += '<dt>' + esc( T.file ) + '</dt><dd class="is-bad">' + esc( T.missing ) + '</dd>';
		}
		if ( it.w && it.h ) {
			facts += '<dt>' + esc( T.size ) + '</dt><dd>' + esc( it.w + ' × ' + it.h + ' px' ) + '</dd>';
		}
		if ( it.name ) {
			facts += '<dt>' + esc( T.file ) + '</dt><dd>' + esc( it.name ) + '</dd>';
		}
		if ( video && it.link ) {
			facts += '<dt>' + esc( T.source ) + '</dt><dd><a href="' + esc( it.link ) + '" target="_blank" rel="noopener">' + esc( it.link ) + '</a></dd>';
		}
		$( '#ecmg_d_facts' ).html( facts );
		paintFor( it );
		/* order is a list's own: none on All photos, nor for a photo Shows for just took off the list on show */
		var ordered = -1 !== at && ! inAll();
		$( '#ecmg_d_main' ).prop( 'hidden', ! ordered || 0 === at || cfg.locked ).text( inChoice() ? fill( T.make_first, [ setName( listKey ) ] ) : T.make_main );
		$( '#ecmg_d_earlier' ).prop( 'disabled', 0 === at ).closest( '.ecmg-d-move' ).prop( 'hidden', ! ordered || cfg.locked || items.length < 2 );
		$( '#ecmg_d_later' ).prop( 'disabled', at === items.length - 1 );
		$( '#ecmg_d_replace' ).prop( 'hidden', video || cfg.locked );
		$( '#ecmg_d_edit' ).prop( 'hidden', ! it.edit || video ).attr( 'href', it.edit || '#' );
		$( '#ecmg_d_remove' ).prop( 'hidden', !! cfg.locked || ( -1 === at && ! inAll() ) ).text( removeWords() );
		$( '#ecmg_d_poster' ).prop( 'hidden', !! cfg.locked );
		if ( dlg && dlg.showModal && ! dlg.open ) {
			dlg.showModal();
		}
		/* after showModal(), which focuses the first button */
		var $first = $( '#ecmg_d_alt_field' ).prop( 'hidden' ) ? $( '#ecmg_d_done' ) : $( '#ecmg_d_alt' );
		$first.trigger( 'focus' );
	}

	function keepDetails() {
		var it = current();
		if ( ! it || cfg.locked ) {
			return;
		}
		if ( ! isVideo( it ) && it.id ) {
			var alt = $.trim( $( '#ecmg_d_alt' ).val() );
			if ( alt !== ( it.alt || '' ) ) {
				it.alt = alt;
				/* the same photo elsewhere in the gallery shares its alt text */
				each( function( other ) {
					if ( other.id === it.id ) {
						other.alt = alt;
					}
				} );
				changed();
			}
		}
	}

	function closeDetails( back ) {
		var dlg = document.getElementById( 'ecmg_details' );
		var u = open;
		keepDetails();
		open = null;
		if ( dlg && dlg.open ) {
			dlg.close();
		}
		draw();
		if ( back !== false ) {
			var $t = $( '#ecmg_grid .ecmg-tile[data-uid="' + u + '"] .ecmg-open' );
			if ( ! $t.length ) {
				/* Shows for took it off the list on show: the tab, else the first tile */
				$t = $( '#ecmg_tabs [aria-selected="true"]' );
				$t = $t.length ? $t : $( '#ecmg_grid .ecmg-open, #ecmg_add' ).first();
			}
			( $t.length ? $t : $( opener ) ).trigger( 'focus' );
		}
	}

	function setFocusPoint( x, y ) {
		var it = current();
		if ( ! it || ! it.id || isVideo( it ) || cfg.locked ) {
			return;
		}
		x = Math.max( 0, Math.min( 100, Math.round( x ) ) );
		y = Math.max( 0, Math.min( 100, Math.round( y ) ) );
		focusEdits[ it.id ] = x + ',' + y;
		paintFocus( it );
		changed();
	}

	/* ---------------------------------------------------------------- The photo check's view ( context gallery ) */

	var api = {
		/* what the product shows, in order: el ( the tile, while on show ), src, main, name, token, uid. With photos per option every
		   choice's photos, each once, the product's main photo marked ( the one the product page frames the others in ). */
		list: function() {
			var out = [];
			var all = pool();
			var main = mainItem();
			$.each( all, function( i, it ) {
				if ( it.uploading || it.error || isVideo( it ) ) {
					return;
				}
				var src = it.id ? String( it.id ) : ( it.full || it.src );
				if ( ! src ) {
					return;
				}
				var name = fill( T.tile, [ T.photo, i + 1, all.length ] );
				if ( it === main ) {
					name = T.main;
				} else if ( perOn() ) {
					var k = memberOf( it )[ 0 ];
					name = fill( T.set_photo, [ setName( k ), $.inArray( it, listOf( k ) ) + 1, listOf( k ).length ] );
				}
				out.push( {
					uid: it.uid,
					el: $( '#ecmg_grid .ecmg-tile[data-uid="' + it.uid + '"]' )[ 0 ] || null,
					src: src,
					main: it === main,
					name: name,
					token: it.token
				} );
			} );
			return out;
		},
		count: function() {
			return $.grep( pool(), isReady ).length;
		},
		/* a photo on show: its choice's tab when the one on show hasn't it */
		show: function( u ) {
			var it = byUid( u );
			if ( ! it || ! perOn() || -1 !== $.inArray( it, items ) ) {
				return;
			}
			var k = memberOf( it )[ 0 ];
			if ( k ) {
				setTab( k );
			}
		},
		/* the main photo's picture ( the storefront card's ) */
		mainSrc: function() {
			var it = mainItem();
			return it ? ( it.thumb || it.src || '' ) : '';
		},
		/* a fix's photo in place of the one it fixed ( a fitted copy, the full photo … ), for every choice it shows for: the product
		   changes on Save */
		replace: function( u, fresh ) {
			var it = byUid( u );
			if ( ! it || ! fresh ) {
				return;
			}
			var next = make( {
				token: fresh.id ? String( fresh.id ) : 'image:' + fresh.url,
				kind: 'photo',
				id: fresh.id ? parseInt( fresh.id, 10 ) : 0,
				src: fresh.url || '',
				thumb: fresh.thumb || fresh.url || '',
				full: fresh.url || '',
				alt: undefined !== fresh.alt ? fresh.alt : it.alt,
				name: fresh.name || '',
				w: fresh.width || 0,
				h: fresh.height || 0,
				edit: ''
			} );
			swap( it, next );
			draw();
			changed();
			return next.uid;
		},
		productId: function() {
			return cfg ? cfg.product : 0;
		},
		/* the product's name: the builder's name box ( configure( { title } ) ), the editor's, else the panel's */
		title: function() {
			if ( 'function' === typeof opts.title ) {
				return String( opts.title() || '' );
			}
			return ( 'editor' === host ? $( '#title' ).val() : '' ) || ( cfg ? cfg.title : '' );
		},
		/* PR 3: one gallery everywhere */
		mount: mount,
		host: function() {
			return host;
		},
		configure: function( o ) {
			$.extend( opts, o || {} );
		},
		/* what the host saves: the editor's section, the list window's Save, the builder's Create */
		payload: payload,
		dirty: function() {
			return dirty;
		},
		/* still uploading: the host waits before it saves */
		busy: function() {
			return uploads > 0;
		},
		/* the main photo, for the builder's preview ( null while there is none ) */
		main: function() {
			var it = mainItem();
			return it ? { id: it.id || 0, url: it.thumb || it.src || '', kind: it.kind } : null;
		},
		/* photos in order, for the builder's preview */
		photos: function() {
			return $.map( $.grep( listOf( 'main' ), isReady ), function( it ) {
				return isVideo( it ) && ! it.thumb ? null : { id: it.id || 0, url: it.thumb || it.src || '', kind: it.kind };
			} );
		},
		openDialog: openDialog
	};
	window.wpecMediaGallery = api;

	/* ---------------------------------------------------------------- Events */

	function bind() {
		var $grid = $( '#ecmg_grid' );

		/* the Add tile opens the Media Library, as WordPress's own image buttons do: its Upload files tab takes new files */
		$root.on( 'click', '#ecmg_add', fromLibrary );
		$root.on( 'click', '#ecmg_more', function() {
			var $b = $( '#ecmg_upsell .ecv2-btn' ).first();
			if ( $b.is( 'a' ) ) {
				window.location.href = $b.attr( 'href' );
			} else {
				$b.trigger( 'click' );
			}
		} );
		$root.on( 'click', '#ecmg_upload', function() {
			$( '#ecmg_file' ).trigger( 'click' );
		} );
		$root.on( 'change', '#ecmg_file', function() {
			var files = this.files ? Array.prototype.slice.call( this.files ) : [];
			this.value = '';
			upload( files );
		} );
		$root.on( 'click', '#ecmg_library', fromLibrary );
		$root.on( 'click', '#ecmg_link_btn', function() {
			var show = $( '#ecmg_link_row' ).prop( 'hidden' );
			$( '#ecmg_link_row' ).prop( 'hidden', ! show );
			$( this ).attr( 'aria-expanded', show ? 'true' : 'false' );
			if ( show ) {
				linkSay();
				$( '#ecmg_link' ).trigger( 'focus' );
			}
		} );
		$root.on( 'input', '#ecmg_link', linkSay );
		$root.on( 'keydown', '#ecmg_link', function( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				addLink();
			} else if ( 'Escape' === e.key ) {
				$( '#ecmg_link_btn' ).trigger( 'click' ).trigger( 'focus' );
			}
		} );
		$root.on( 'click', '#ecmg_link_add', addLink );
		$root.on( 'click', '[data-ecmg-page-image]', function() {
			$( '#ecmg_link' ).val( $( this ).attr( 'data-ecmg-page-image' ) );
			addLink();
		} );

		/*
		 * Edit image opens WordPress's image editor in a new tab. Back on this page, the photos sent there are read again: an edit
		 * saved there gives the photo a new file, which its tile shows. A photo kept by its address ( Free's photo slots, an image:
		 * address ) then takes the photo's id, so Save keeps the edited file.
		 */
		/* the page's own listeners, once: a gallery mounted again ( the list's window, each product ) uses the same ones */
		if ( ! boundOnce ) {
			$( document ).on( 'click', '#ecmg_d_edit', function() {
				var it = current();
				if ( it && it.id ) {
					edited[ it.id ] = true;
				}
			} );
			var backTimer = 0;
			$( window ).on( 'focus', function() {
				window.clearTimeout( backTimer );
				backTimer = window.setTimeout( editedBack, 250 );
			} );
			$( document ).on( 'visibilitychange', function() {
				if ( 'visible' === document.visibilityState ) {
					window.clearTimeout( backTimer );
					backTimer = window.setTimeout( editedBack, 250 );
				}
			} );
		}

		/* tiles */
		$grid.on( 'click', '[data-ecmg-act]', function( e ) {
			var act = $( this ).attr( 'data-ecmg-act' );
			var u = parseInt( $( this ).closest( '.ecmg-tile' ).attr( 'data-uid' ), 10 );
			e.preventDefault();
			if ( 'details' === act ) {
				if ( e.shiftKey || e.ctrlKey || e.metaKey ) {
					togglePick( u, e.shiftKey );
					return;
				}
				details( u );
			} else if ( 'main' === act ) {
				move( u, 0 );
			} else if ( 'remove' === act ) {
				remove( [ u ] );
			} else if ( 'dismiss' === act ) {
				dropFrom( byUid( u ), false );
				draw();
			}
		} );
		$grid.on( 'change', '[data-ecmg-pick]', function( e ) {
			var u = parseInt( $( this ).attr( 'data-ecmg-pick' ), 10 );
			pick( u, this.checked, !! ( e.originalEvent && e.originalEvent.shiftKey ) || !! window.ecmgShift );
		} );
		$grid.on( 'click', '[data-ecmg-pick]', function( e ) {
			window.ecmgShift = e.shiftKey;
		} );
		$grid.on( 'keydown', '.ecmg-open', function( e ) {
			var u = parseInt( $( this ).closest( '.ecmg-tile' ).attr( 'data-uid' ), 10 );
			var at = find( u );
			if ( cfg.locked ) {
				return;
			}
			if ( e.altKey && ( 'ArrowLeft' === e.key || 'ArrowUp' === e.key ) ) {
				e.preventDefault();
				move( u, at - 1 );
			} else if ( e.altKey && ( 'ArrowRight' === e.key || 'ArrowDown' === e.key ) ) {
				e.preventDefault();
				move( u, at + 1 );
			} else if ( e.altKey && 'Home' === e.key ) {
				e.preventDefault();
				move( u, 0 );
			} else if ( ' ' === e.key ) {
				e.preventDefault();
				togglePick( u, e.shiftKey );
			} else if ( 'Delete' === e.key || 'Backspace' === e.key ) {
				e.preventDefault();
				remove( [ u ] );
			} else if ( ! e.altKey && ( 'ArrowLeft' === e.key || 'ArrowRight' === e.key ) ) {
				var $tiles = $grid.find( '.ecmg-open' );
				var i = $tiles.index( this ) + ( 'ArrowLeft' === e.key ? -1 : 1 );
				if ( i >= 0 && i < $tiles.length ) {
					e.preventDefault();
					$tiles.eq( i ).trigger( 'focus' );
				}
			}
		} );

		/* bulk */
		$root.on( 'click', '[data-ecmg-bulk]', function() {
			var what = $( this ).attr( 'data-ecmg-bulk' );
			var uids = $.map( items, function( it ) {
				return selected[ it.uid ] ? it.uid : null;
			} );
			if ( 'clear' === what ) {
				selected = {};
				draw();
				return;
			}
			if ( ! uids.length ) {
				return;
			}
			if ( 'remove' === what ) {
				remove( uids );
			} else if ( 'first' === what && ! inAll() ) {
				var front = $.grep( items, function( it ) {
					return !! selected[ it.uid ];
				} );
				var rest = $.grep( items, function( it ) {
					return ! selected[ it.uid ];
				} );
				items.length = 0;
				Array.prototype.push.apply( items, front.concat( rest ) );
				draw( front[ 0 ].uid );
				say( inChoice() ? fill( T.is_first, [ setName( listKey ) ] ) : T.now_main );
				changed();
			}
		} );

		/* bulk: Shows for… ( photos per option ) */
		$root.on( 'click', '#ecmg_bulk_for', function() {
			var show = $( '#ecmg_bulk_for_menu' ).prop( 'hidden' );
			if ( show ) {
				paintBulkFor();
			}
			menu( $( this ), $( '#ecmg_bulk_for_menu' ), show );
		} );
		$root.on( 'click', '[data-ecmg-for]', function() {
			var key = $( this ).attr( 'data-ecmg-for' );
			var sel = picked();
			var list = listOf( key );
			if ( ! sel.length || cfg.locked ) {
				return;
			}
			var every = ! $.grep( sel, function( it ) {
				return -1 === $.inArray( it, list );
			} ).length;
			$.each( sel, function( i, it ) {
				var at = $.inArray( it, list );
				if ( every && -1 !== at ) {
					list.splice( at, 1 );
					if ( ! memberOf( it ).length ) {
						listOf( '0' ).push( it ); /* every photo shows at least before a choice is picked */
					}
				} else if ( ! every && -1 === at ) {
					list.push( it );
				}
			} );
			closeMenus();
			draw();
			$( '#ecmg_bulk_for' ).trigger( 'focus' );
			say( fill( every ? T.bulk_taken : T.bulk_added, [ sel.length, setName( key ) ] ) );
			changed();
		} );

		/* Photos per option: the switch, the option they follow, the tabs */
		$root.on( 'click', '#ecmg_per_switch', function() {
			setPer( ! perOn() );
		} );
		$root.on( 'change', '#ecmg_per_follow', function() {
			if ( ! per || cfg.locked || ! per.options[ this.value ] ) {
				return;
			}
			per.follow = this.value;
			per.tab = 'all';
			selected = {};
			draw();
			$( '#ecmg_per_follow' ).trigger( 'focus' );
			var o = opt();
			say( fill( T.per_on, [ o ? o.name : '' ] ) );
			changed();
		} );
		$root.on( 'click', '[data-ecmg-tab]', function() {
			setTab( $( this ).attr( 'data-ecmg-tab' ), true );
		} );
		$root.on( 'keydown', '[data-ecmg-tab]', function( e ) {
			var $tabs = $( '#ecmg_tabs [data-ecmg-tab]' );
			var at = $tabs.index( this );
			var to = -1;
			if ( 'ArrowRight' === e.key || 'ArrowDown' === e.key ) {
				to = ( at + 1 ) % $tabs.length;
			} else if ( 'ArrowLeft' === e.key || 'ArrowUp' === e.key ) {
				to = ( at - 1 + $tabs.length ) % $tabs.length;
			} else if ( 'Home' === e.key ) {
				to = 0;
			} else if ( 'End' === e.key ) {
				to = $tabs.length - 1;
			}
			if ( -1 !== to ) {
				e.preventDefault();
				setTab( $tabs.eq( to ).attr( 'data-ecmg-tab' ), true );
			}
		} );

		/* the ⋯ menu: the image sets CSV */
		$root.on( 'click', '#ecmg_menu_btn', function() {
			menu( $( this ), $( '#ecmg_menu' ), $( '#ecmg_menu' ).prop( 'hidden' ) );
		} );
		$root.on( 'click', '#ecmg_csv_export', function() {
			closeMenus();
		} );
		$root.on( 'click', '#ecmg_csv_import', function() {
			var dlg = document.getElementById( 'ecmg_import' );
			closeMenus();
			if ( ! dlg || ! dlg.showModal ) {
				return;
			}
			$( '#ecmg_import_unsaved' ).prop( 'hidden', ! $( '.ecdv2-card.is-dirty, #ecmg.is-dirty' ).length );
			dlg.showModal();
			$( '#ecmg_import_file' ).trigger( 'focus' );
		} );
		if ( ! boundOnce ) {
			$( document ).on( 'click', '#ecmg_import_cancel', function() {
				var dlg = document.getElementById( 'ecmg_import' );
				if ( dlg && dlg.open ) {
					dlg.close();
				}
				$( '#ecmg_menu_btn' ).trigger( 'focus' );
			} );
		}
		$root.on( 'keydown', '.ecmg-menu', function( e ) {
			var $items = $( this ).find( '[role^="menuitem"]' );
			var at = $items.index( document.activeElement );
			if ( 'Escape' === e.key ) {
				e.preventDefault();
				e.stopPropagation();
				var $btn = $( '#' + $( this ).attr( 'aria-labelledby' ) );
				closeMenus();
				$btn.trigger( 'focus' );
			} else if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
				e.preventDefault();
				$items.eq( ( at + ( 'ArrowDown' === e.key ? 1 : -1 ) + $items.length ) % $items.length ).trigger( 'focus' );
			}
		} );
		if ( ! boundOnce ) {
			$( document ).on( 'click', function( e ) {
				if ( $root && ! $( e.target ).closest( '.ecmg-menu, #ecmg_menu_btn, #ecmg_bulk_for' ).length ) {
					closeMenus();
				}
			} );
		}

		/* dragging tiles, and files from the desktop */
		$grid.on( 'dragstart', '.ecmg-tile', function( e ) {
			dragUid = parseInt( $( this ).attr( 'data-uid' ), 10 );
			$( this ).addClass( 'is-dragging' );
			if ( e.originalEvent.dataTransfer ) {
				e.originalEvent.dataTransfer.effectAllowed = 'move';
				e.originalEvent.dataTransfer.setData( 'text/plain', String( dragUid ) );
			}
		} );
		$grid.on( 'dragend', '.ecmg-tile', function() {
			dragUid = null;
			$grid.find( '.is-dragging, .is-drop-before, .is-drop-after' ).removeClass( 'is-dragging is-drop-before is-drop-after' );
		} );
		$grid.on( 'dragover', '.ecmg-tile', function( e ) {
			if ( null === dragUid ) {
				return;
			}
			e.preventDefault();
			var r = this.getBoundingClientRect();
			var after = e.originalEvent.clientX > r.left + r.width / 2;
			$grid.find( '.is-drop-before, .is-drop-after' ).not( this ).removeClass( 'is-drop-before is-drop-after' );
			$( this ).toggleClass( 'is-drop-before', ! after ).toggleClass( 'is-drop-after', after );
		} );
		$grid.on( 'drop', '.ecmg-tile', function( e ) {
			if ( null === dragUid ) {
				return;
			}
			e.preventDefault();
			var target = parseInt( $( this ).attr( 'data-uid' ), 10 );
			var after = $( this ).hasClass( 'is-drop-after' );
			var from = find( dragUid );
			var to = find( target ) + ( after ? 1 : 0 );
			if ( from < to ) {
				to--;
			}
			var u = dragUid;
			dragUid = null;
			move( u, to );
		} );
		var depth = 0;
		$root.on( 'dragenter', function( e ) {
			if ( null !== dragUid || cfg.locked || ! hasFiles( e ) ) {
				return;
			}
			depth++;
			$root.addClass( 'is-dropping' );
		} );
		$root.on( 'dragleave', function( e ) {
			if ( null !== dragUid || ! hasFiles( e ) ) {
				return;
			}
			depth = Math.max( 0, depth - 1 );
			if ( 0 === depth ) {
				$root.removeClass( 'is-dropping' );
			}
		} );
		$root.on( 'dragover', function( e ) {
			if ( null === dragUid && hasFiles( e ) && ! cfg.locked ) {
				e.preventDefault();
			}
		} );
		$root.on( 'drop', function( e ) {
			if ( null !== dragUid || ! hasFiles( e ) || cfg.locked ) {
				return;
			}
			e.preventDefault();
			depth = 0;
			$root.removeClass( 'is-dropping' );
			var files = Array.prototype.slice.call( e.originalEvent.dataTransfer.files || [] );
			var $tile = $( e.target ).closest( '.ecmg-tile' );
			/* a full Free gallery: a photo dropped on a tile takes its place */
			if ( full() && ! cfg.pro && $tile.length && files.length ) {
				var at = find( $tile.attr( 'data-uid' ) );
				undo = snapshot();
				items.splice( at, 1 );
				upload( files.slice( 0, 1 ), at );
				changed();
				return;
			}
			upload( files );
		} );

		/* details */
		var dlg = document.getElementById( 'ecmg_details' );
		if ( dlg ) {
			dlg.addEventListener( 'cancel', function( e ) {
				e.preventDefault();
				closeDetails();
			} );
			dlg.addEventListener( 'click', function( e ) {
				if ( e.target === dlg ) {
					closeDetails();
				}
			} );
		}
		$( '#ecmg_d_close, #ecmg_d_done' ).on( 'click', function() {
			closeDetails();
		} );
		$( '#ecmg_d_main' ).on( 'click', function() {
			var u = open;
			keepDetails();
			closeDetails( false );
			move( u, 0 );
		} );
		$( '#ecmg_d_remove' ).on( 'click', function() {
			var u = open;
			closeDetails( false );
			remove( [ u ] );
		} );
		$( '#ecmg_d_earlier, #ecmg_d_later' ).on( 'click', function() {
			var u = open;
			var at = find( u );
			keepDetails();
			move( u, at + ( 'ecmg_d_earlier' === this.id ? -1 : 1 ) );
			details( u );
		} );
		$( '#ecmg_d_for_list' ).on( 'change', 'input', function() {
			var it = current();
			if ( ! it || cfg.locked ) {
				return;
			}
			var list = listOf( this.value );
			var at = $.inArray( it, list );
			if ( this.checked && -1 === at ) {
				list.push( it );
				say( fill( T.added_to, [ setName( this.value ) ] ) );
			} else if ( ! this.checked && -1 !== at ) {
				list.splice( at, 1 );
				say( fill( T.taken_off, [ setName( this.value ) ] ) );
			}
			if ( ! memberOf( it ).length ) {
				/* every photo shows at least before a choice is picked */
				listOf( '0' ).push( it );
				$( '#ecmg_d_for_0' ).prop( 'checked', true );
				say( T.kept_default );
			}
			changed();
			draw();
		} );
		$( '#ecmg_d_alt_name' ).on( 'click', function() {
			$( '#ecmg_d_alt' ).val( api.title() ).trigger( 'focus' );
		} );
		$( '#ecmg_d_alt_ai' ).on( 'click', function() {
			var it = current();
			/*
			 * window.wpecPhotoCheck is the photo check's own settings ( wp_localize_script ), its functions added to it: its "cfg" is
			 * that same object, which $.extend() leaves out, so the settings are read from it directly.
			 */
			var pc = window.wpecPhotoCheck || {};
			var pcfg = pc.cfg || pc;
			var $btn = $( this );
			if ( ! it || 'true' === $btn.attr( 'aria-busy' ) ) {
				return;
			}
			if ( ! pcfg.ajax || ! pcfg.nonce ) {
				aiSay( T.ai_failed, true );
				return;
			}
			/* aria-busy, not disabled: the button keeps the focus while the AI writes */
			var was = $btn.text();
			$btn.attr( 'aria-busy', 'true' ).addClass( 'is-busy' ).text( T.writing );
			aiSay( T.ai_writing );
			$.ajax( { url: pcfg.ajax, type: 'POST', dataType: 'json', timeout: 150000, data: { action: 'ecv2_product_photo_check', nonce: pcfg.nonce, 'do': 'alt_ai', id: it.id, product_id: cfg.product, title: api.title(), number: find( it.uid ) + 1 } } ).done( function( r ) {
				if ( open !== it.uid ) {
					return;
				}
				if ( r && r.success && r.data && r.data.alt ) {
					$( '#ecmg_d_alt' ).val( r.data.alt ).trigger( 'focus' );
					aiSay( r.data.saw ? T.ai_saw : T.ai_unseen );
				} else {
					aiSay( r && r.data && r.data.message ? r.data.message : T.ai_failed, true );
				}
			} ).fail( function( xhr, status ) {
				var r = xhr && xhr.responseJSON;
				aiSay( r && r.data && r.data.message ? r.data.message : ( 'timeout' === status ? T.ai_slow : T.ai_failed ), true );
			} ).always( function() {
				$btn.removeAttr( 'aria-busy' ).removeClass( 'is-busy' ).text( was );
			} );
		} );
		$( '#ecmg_d_replace' ).on( 'click', function() {
			var u = open;
			frame( 'replace', { title: T.replace, button: T.replace_btn, multiple: false, type: 'image' }, function( ids ) {
				itemsFor( ids.slice( 0, 1 ) ).done( function( got ) {
					var old = byUid( u );
					if ( ! old || ! got.length ) {
						return;
					}
					/* the new photo shows wherever the old one did ( every choice ) */
					var fresh = make( got[ 0 ] );
					swap( old, fresh );
					open = fresh.uid;
					changed();
					draw();
					details( open );
				} );
			} );
		} );
		$( '#ecmg_d_poster' ).on( 'click', function() {
			var u = open;
			frame( 'poster', { title: T.poster, button: T.replace_btn, multiple: false, type: 'image' }, function( ids ) {
				itemsFor( ids.slice( 0, 1 ) ).done( function( got ) {
					var it = byUid( u );
					if ( ! it || ! got.length ) {
						return;
					}
					it.poster = got[ 0 ].full;
					it.thumb = got[ 0 ].thumb;
					it.src = got[ 0 ].src;
					it.token = it.kind + ':' + it.link + ':::' + it.poster;
					changed();
					draw();
					details( u );
				} );
			} );
		} );
		$( '#ecmg_d_prev' ).on( 'click', function( e ) {
			var $img = $( this ).find( 'img' );
			if ( ! $( this ).hasClass( 'can-focus' ) || ! $img.length ) {
				return;
			}
			var r = $img[ 0 ].getBoundingClientRect();
			if ( e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom ) {
				return;
			}
			setFocusPoint( ( e.clientX - r.left ) / r.width * 100, ( e.clientY - r.top ) / r.height * 100 );
		} );
		$( '#ecmg_d_prev' ).on( 'keydown', function( e ) {
			var it = current();
			var step = e.shiftKey ? 10 : 2;
			var f;
			var map = { ArrowLeft: [ -step, 0 ], ArrowRight: [ step, 0 ], ArrowUp: [ 0, -step ], ArrowDown: [ 0, step ] };
			if ( ! it || ! map[ e.key ] || ! $( this ).hasClass( 'can-focus' ) ) {
				return;
			}
			e.preventDefault();
			f = focusOf( it );
			setFocusPoint( f.x + map[ e.key ][ 0 ], f.y + map[ e.key ][ 1 ] );
		} );

		$( '#ecmg_toast_undo' ).on( 'click', function() {
			if ( ! undo ) {
				return;
			}
			lists = undo;
			undo = null;
			$( '#ecmg_toast' ).prop( 'hidden', true );
			view();
			draw( items.length ? items[ 0 ].uid : null );
			say( T.put_back );
			changed();
		} );

		if ( ! boundOnce ) {
			window.addEventListener( 'beforeunload', function( e ) {
				/* the list's window and the builder have no save bar of their own on the page: unsaved photos ask too */
				if ( uploads > 0 || ( dirty && 'dialog' === host && hostDlg && hostDlg.open ) ) {
					e.preventDefault();
					e.returnValue = T.leave;
					return T.leave;
				}
			} );
		}
		boundOnce = true;
	}

	function hasFiles( e ) {
		var dt = e.originalEvent && e.originalEvent.dataTransfer;
		return !! dt && !! dt.types && -1 !== Array.prototype.indexOf.call( dt.types, 'Files' );
	}

	function pick( u, on, range ) {
		if ( range && null !== lastPick ) {
			var a = find( lastPick );
			var b = find( u );
			var from = Math.min( a, b );
			var to = Math.max( a, b );
			for ( var i = from; i <= to; i++ ) {
				if ( -1 !== i && items[ i ] && ! items[ i ].uploading ) {
					selected[ items[ i ].uid ] = on;
				}
			}
		} else {
			selected[ u ] = on;
		}
		lastPick = u;
		window.ecmgShift = false;
		draw( u, 'pick' );
		say( ( on ? T.selected : '' ) + ' ' + fill( T.n_selected, [ $.grep( items, function( it ) {
			return !! selected[ it.uid ];
		} ).length ] ) );
	}

	function togglePick( u, range ) {
		pick( u, ! selected[ u ], range );
		$( '#ecmg_grid .ecmg-tile[data-uid="' + u + '"] .ecmg-open' ).trigger( 'focus' );
	}

	/* ---------------------------------------------------------------- Starting a gallery */

	/*
	 * Start the gallery inside root ( #ecmg, or what holds it ): its data, the state, the listeners. A gallery mounted again ( the list's
	 * window, product after product ) starts clean; the details window, toast and import window of the one before go.
	 */
	function mount( root, options ) {
		var $r = $( root );
		$r = $r.is( '#ecmg' ) ? $r : $r.find( '#ecmg' );
		if ( ! $r.length ) {
			return false;
		}
		var c;
		try {
			c = JSON.parse( $r.find( '#ecmg_data' ).first().text() );
		} catch ( e ) {
			return false;
		}
		options = options || {};
		var was = document.getElementById( 'ecmg_details' );
		if ( was && was.open && was.parentNode === document.body ) {
			was.close();
		}
		$( document.body ).children( '#ecmg_details, #ecmg_toast, #ecmg_import' ).remove();
		window.clearTimeout( toastTimer );
		$root = $r;
		cfg = c;
		host = options.host || c.host || 'editor';
		hostDlg = options.dialog || null;
		opts = options;
		items = [];
		listKey = 'main';
		selected = {};
		lastPick = null;
		focusEdits = {};
		undo = null;
		open = null;
		opener = null;
		dragUid = null;
		edited = {};
		dirty = false;
		cfg.product = parseInt( cfg.product, 10 ) || 0;
		cfg.pro = !! parseInt( cfg.pro, 10 );
		cfg.locked = !! parseInt( cfg.locked, 10 );
		cfg.upload = !! parseInt( cfg.upload, 10 );
		cfg.ai = !! parseInt( cfg.ai, 10 );
		cfg.limit = parseInt( cfg.limit, 10 ) || 0;
		cfg.maxBytes = parseInt( cfg.maxBytes, 10 ) || 0;
		T = cfg.text || {};
		lists = {
			main: $.map( cfg.items || [], function( it ) {
				return make( it );
			} )
		};
		/* photos per option: each choice's list; a photo several choices show is one object in each of their lists */
		var p = cfg.per || {};
		per = parseInt( p.can, 10 ) ? {
			can: true,
			on: !! parseInt( p.on, 10 ),
			follow: 'modifier' === p.follow ? 'modifier' : 'basic',
			'switch': !! parseInt( p[ 'switch' ], 10 ),
			options: p.options || {},
			tab: 'all'
		} : null;
		if ( per ) {
			var seen = {};
			$.each( p.sets || {}, function( key, list ) {
				lists[ String( key ) ] = $.map( list, function( item ) {
					var id = ident( item );
					if ( ! seen[ id ] ) {
						seen[ id ] = make( item );
					}
					return seen[ id ];
				} );
			} );
			/* the list's window opened on a choice ( a variation's picture in Manage variations ) */
			if ( options.tab && per.on && -1 !== $.inArray( String( options.tab ), setKeys() ) ) {
				per.tab = String( options.tab );
			}
		}
		$( '#ecmg_grid' ).attr( 'data-label', $( '#ecmg_grid' ).attr( 'aria-label' ) );
		/* the dialogs and toast sit on the page, above everything */
		$( '#ecmg_details, #ecmg_toast, #ecmg_import' ).appendTo( document.body );
		bind();
		draw();
		if ( 'editor' === host ) {
			register();
		}
		$( document ).trigger( 'ecmg:mounted', [ host ] );
		if ( 'editor' === host && ( 'imported' === p.note || 'refused' === p.note ) ) {
			toast( 'imported' === p.note ? T.imported : T.import_refused, false );
			say( 'imported' === p.note ? T.imported : T.import_refused );
			/* said once: a reload doesn't say it again */
			if ( window.history && window.history.replaceState && window.URL ) {
				try {
					var here = new window.URL( window.location.href );
					here.searchParams.delete( 'success' );
					here.searchParams.delete( 'error' );
					window.history.replaceState( window.history.state, '', here.toString() );
				} catch ( err ) {}
			}
		}
		return true;
	}

	/* ---------------------------------------------------------------- The products list's Photos window ( PR 3 ) */

	/*
	 * dialog#ecmg_dialog ( wp_easycart_admin_product_media::print_list_dialog() ): the thumbnail of a product on the list, WP EasyCart
	 * PRO's Manage images and a variation's picture in Manage variations open it. It asks for the product's gallery ( do=panel ),
	 * mounts it, and saves it with its own button ( do=save ); the row's picture follows. Closing with changes asks first, in the window.
	 */
	var win = { product: 0, opener: null, busy: false, asked: false, ask: null };

	function winEl() {
		return document.getElementById( 'ecmg_dialog' );
	}

	function winText( key ) {
		var d = winEl();
		return d ? String( d.getAttribute( 'data-' + key ) || '' ) : '';
	}

	function winState() {
		$( '#ecmg_dialog_save' ).prop( 'disabled', ! dirty || win.busy || ! cfg || cfg.locked );
		$( '#ecmg_dialog_state' ).text( win.busy ? winText( 'saving' ) : ( dirty ? winText( 'unsaved' ) : '' ) );
	}

	/* a question in the window itself ( a modal dialog hides anything on the page ): yes / no, the focus on the safe answer */
	function winAsk( text, yes, no, onYes ) {
		win.ask = onYes;
		$( '#ecmg_dialog_ask_text' ).text( text );
		$( '#ecmg_dialog_ask_yes' ).text( yes );
		$( '#ecmg_dialog_ask_no' ).text( no );
		$( '#ecmg_dialog_ask' ).prop( 'hidden', false );
		$( '#ecmg_dialog_ask_no' ).trigger( 'focus' );
	}

	function winUnask() {
		win.ask = null;
		$( '#ecmg_dialog_ask' ).prop( 'hidden', true );
	}

	function winClose( force ) {
		var d = winEl();
		if ( ! d ) {
			return;
		}
		if ( ! force && ( dirty || uploads > 0 ) ) {
			winAsk( uploads > 0 ? T.leave : winText( 'leave' ), winText( 'discard' ), winText( 'keep' ), function() {
				winClose( true );
			} );
			return;
		}
		var det = document.getElementById( 'ecmg_details' );
		if ( det && det.open ) {
			open = null;
			det.close();
		}
		winUnask();
		dirty = false;
		win.product = 0;
		if ( d.open ) {
			d.close();
		}
		$( '#ecmg_toast' ).prop( 'hidden', true ).appendTo( document.body );
		if ( win.opener && document.body.contains( win.opener ) ) {
			$( win.opener ).trigger( 'focus' );
		}
	}

	function openDialog( productId, o ) {
		var d = winEl();
		productId = parseInt( productId, 10 ) || 0;
		if ( ! d || ! productId ) {
			return false;
		}
		o = o || {};
		win.product = productId;
		win.opener = o.opener || document.activeElement;
		win.busy = false;
		win.asked = false;
		dirty = false;
		winUnask();
		$( '#ecmg_dialog_title' ).text( winText( 'title' ) );
		$( '#ecmg_dialog_sub' ).text( '' );
		$( '#ecmg_dialog_edit' ).attr( 'href', winText( 'edit' ) + productId );
		$( '#ecmg_dialog_body' ).html( '<p class="ecmg-dlg-wait" role="status"><span class="ecmg-spin" aria-hidden="true"></span>' + esc( winText( 'loading' ) ) + '</p>' );
		$( '#ecmg_dialog_save' ).prop( 'disabled', true );
		$( '#ecmg_dialog_state' ).text( '' );
		if ( ! d.open ) {
			if ( d.showModal ) {
				d.showModal();
			} else {
				d.setAttribute( 'open', '' );
			}
		}
		$.ajax( { url: winText( 'ajax' ), type: 'POST', dataType: 'json', data: { action: 'ecv2_product_media', 'do': 'panel', nonce: winText( 'nonce' ), product_id: productId } } ).done( function( r ) {
			if ( win.product !== productId ) {
				return;
			}
			if ( ! r || ! r.success || ! r.data || ! r.data.html ) {
				$( '#ecmg_dialog_body' ).html( '<p class="ecmg-dlg-wait is-bad" role="alert">' + esc( r && r.data && r.data.message ? r.data.message : winText( 'failed' ) ) + '</p>' );
				return;
			}
			$( '#ecmg_dialog_title' ).text( r.data.title ? fill( winText( 'titled' ), [ r.data.title ] ) : winText( 'title' ) );
			$( '#ecmg_dialog_sub' ).text( r.data.sku || '' );
			$( '#ecmg_dialog_body' ).html( r.data.html );
			mount( $( '#ecmg_dialog_body' ), { host: 'dialog', dialog: d, tab: o.tab || '' } );
			winState();
			$( '#ecmg_grid .ecmg-open, #ecmg_add, #ecmg_upload' ).first().trigger( 'focus' );
		} ).fail( function() {
			if ( win.product === productId ) {
				$( '#ecmg_dialog_body' ).html( '<p class="ecmg-dlg-wait is-bad" role="alert">' + esc( winText( 'failed' ) ) + '</p>' );
			}
		} );
		return true;
	}

	/* the row's picture and the photo check's dot, as the list draws them */
	function winPaintRow( productId, data ) {
		var $wraps = $( '.ecv2-image-wrap[data-product-id="' + productId + '"], .ecv2-card-image-click[data-product-id="' + productId + '"]' );
		$wraps.each( function() {
			var $w = $( this );
			var table = $w.hasClass( 'ecv2-image-wrap' );
			var $img = $w.children( 'img' ).first();
			if ( data.thumb ) {
				if ( ! $img.length ) {
					$img = $( '<img alt="" loading="lazy"' + ( table ? ' class="ecv2-product-thumb"' : '' ) + '>' );
					$w.children( '.ecv2-product-thumb-placeholder, .ecv2-card-image-placeholder' ).first().replaceWith( $img );
				}
				$img.attr( 'src', data.thumb );
			} else if ( $img.length ) {
				$img.replaceWith( table ? '<div class="ecv2-product-thumb-placeholder"><span class="dashicons dashicons-format-image"></span></div>' : '<div class="ecv2-card-image-placeholder"><span class="dashicons dashicons-format-image"></span></div>' );
			}
			$w.find( '.ecpc-dot' ).toggle( !! data.needs );
		} );
	}

	function winSave() {
		if ( win.busy || ! dirty || ! cfg ) {
			return;
		}
		if ( uploads > 0 ) {
			toast( T.leave, false );
			return;
		}
		/* a Free store saving a product that still has Pro media loses it: asked once, here */
		if ( $( '#ecmg_legacy' ).length && ! win.asked ) {
			winAsk( T.lossy, T.lossy_save, T.cancel, function() {
				win.asked = true;
				winSave();
			} );
			return;
		}
		var productId = win.product;
		win.busy = true;
		winState();
		$.ajax( { url: cfg.ajax, type: 'POST', dataType: 'json', data: { action: 'ecv2_product_media', 'do': 'save', nonce: cfg.nonce, product_id: productId, media: JSON.stringify( payload() ) } } ).done( function( r ) {
			win.busy = false;
			if ( ! r || ! r.success ) {
				winState();
				toast( r && r.data && r.data.message ? r.data.message : winText( 'failed' ), false );
				return;
			}
			winPaintRow( productId, r.data || {} );
			dirty = false;
			winClose( true );
			if ( 'function' === typeof window.ecv2_toast ) {
				window.ecv2_toast( r.data && r.data.message ? r.data.message : winText( 'saved' ), 'success' );
			}
			$( document ).trigger( 'ecmg:saved', [ productId, r.data || {} ] );
		} ).fail( function() {
			win.busy = false;
			winState();
			toast( winText( 'failed' ), false );
		} );
	}

	function winBind() {
		var d = winEl();
		if ( ! d || d.ecmgBound ) {
			return;
		}
		d.ecmgBound = true;
		d.addEventListener( 'cancel', function( e ) {
			e.preventDefault();
			if ( win.ask ) {
				winUnask();
				return;
			}
			winClose( false );
		} );
		d.addEventListener( 'click', function( e ) {
			if ( e.target === d ) {
				winClose( false );
			}
		} );
		$( d ).on( 'click', '[data-ecmg-dlg="close"]', function() {
			winClose( false );
		} );
		$( d ).on( 'click', '#ecmg_dialog_save', winSave );
		$( d ).on( 'click', '#ecmg_dialog_ask_yes', function() {
			var fn = win.ask;
			winUnask();
			if ( fn ) {
				fn();
			}
		} );
		$( d ).on( 'click', '#ecmg_dialog_ask_no', function() {
			winUnask();
			$( '#ecmg_dialog_save:not(:disabled), #ecmg_grid .ecmg-open, #ecmg_add' ).first().trigger( 'focus' );
		} );
		$( document ).on( 'ecmg:changed', function( e, h ) {
			if ( 'dialog' === h ) {
				winState();
			}
		} );
		/* the list's pictures: a product's thumbnail ( table and cards ) opens the window, unless WP EasyCart PRO 6.0.8's camera button
		   is there ( its own window ); a product another service manages has no product id on its picture */
		$( document ).on( 'click', '.ecv2-image-wrap[data-product-id], .ecv2-card-image-click[data-product-id]', function( e ) {
			var $w = $( this );
			if ( $w.find( '.ecv2-image-edit-trigger' ).length || $( e.target ).closest( 'button, a, input, label, .ecv2-card-toggle' ).length ) {
				return;
			}
			e.preventDefault();
			openDialog( $w.attr( 'data-product-id' ), { opener: this } );
		} );
		$( document ).on( 'keydown', '.ecv2-image-wrap[data-product-id][role="button"], .ecv2-card-image-click[data-product-id][role="button"]', function( e ) {
			if ( 'Enter' === e.key || ' ' === e.key ) {
				e.preventDefault();
				$( this ).trigger( 'click' );
			}
		} );
	}

	$( function() {
		winBind();
		var $r = $( '#ecmg' ).first();
		/* the editor's section, or the builder's ( it moves #ecmg into its step ) */
		if ( $r.length && ! $r.closest( '#ecmg_dialog' ).length ) {
			mount( $r );
		}
	} );
}( jQuery ) );
