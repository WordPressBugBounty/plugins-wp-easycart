/**
 * Diagnostics › Product photos ( 6.0.8 ): the scan in batches with its progress, a fix's preview and the fix ( D4: every product that
 * shows the photo, or only this one ), Fix all, Show more, Undo, and the tooltips ( the Store links tab's: one box for every
 * [data-ecsl2-tip], on hover, keyboard focus or a tap on an ⓘ ).
 *
 * Every request posts to admin-ajax.php ecv2_product_photos with the page's nonce; an answer's parts ( status, display, needs, good,
 * history ) replace the page's own, and its tab count the Diagnostics tab's.
 *
 * PR 3: a framing fix shows each fit drawn ( the one offered first chosen ) and the photo to set its focus point on; the display card
 * draws cards in the chosen shape and fit as they're picked; Make the grid even and Fit new photos as they're added post to
 * WP EasyCart PRO's own action ( cfg.pro.ajax ) only while cfg.pro.state is enabled.
 *
 * Matt's review: one product's photos ( ?product=, the product editor's All photos link; the header's search finds one: do=products ),
 * every request posting it as filter so the parts are drawn for it; and how wide the store shows its photos, measured out of sight
 * ( product-photo-measure-v2.js ) when it isn't known yet and on Measure again ( do=measure ).
 *
 * @since 6.0.8
 */
( function( $ ) {
	'use strict';

	var cfg = window.wpecProductPhotos || {};
	var T = cfg.text || {};
	var busy = false;
	/* wp_localize_script() hands every value over as text: "0" is true in a script */
	var running = '1' === String( cfg.running );
	/* the last scan was made with older checks ( an update changed them ): checked again by itself, the product shown first */
	var outdated = '1' === String( cfg.outdated );
	var scanned = parseInt( cfg.scanned || 0, 10 ) > 0;
	var pro = cfg.pro || {};
	var leeway = parseFloat( cfg.leeway || 0.26 ) || 0.26;

	function post( data ) {
		data.action = 'ecv2_product_photos';
		data.nonce = cfg.nonce;
		/* one product's photos: the parts come back drawn for it */
		data.filter = cfg.filter || '';
		return $.ajax( { url: cfg.ajax, type: 'POST', dataType: 'json', data: data } );
	}

	/* WP EasyCart PRO's own action ( Make the grid even ) */
	function postPro( data ) {
		data.action = pro.ajax;
		data.nonce = pro.nonce;
		return $.ajax( { url: cfg.ajax, type: 'POST', dataType: 'json', data: data } );
	}

	function fill( text, args ) {
		var i = 0;
		return String( text || '' ).replace( /%(\d+\$)?s/g, function( all, at ) {
			var n = at ? parseInt( at, 10 ) - 1 : i++;
			return undefined === args[ n ] ? '' : args[ n ];
		} );
	}

	function number( n ) {
		try {
			return Number( n ).toLocaleString();
		} catch ( e ) {
			return String( n );
		}
	}

	/* ---- the page's parts ---- */
	function parts( p ) {
		if ( ! p ) {
			return;
		}
		if ( undefined !== p.status ) {
			$( '#ecph_status' ).html( p.status );
		}
		if ( undefined !== p.display ) {
			$( '#ecph_display_wrap' ).html( p.display );
			paintCards();
		}
		if ( undefined !== p.needs ) {
			$( '#ecph_needs_body' ).html( p.needs );
		}
		if ( undefined !== p.good ) {
			$( '#ecph_good_body' ).html( p.good );
			$( '#ecph_good' ).prop( 'hidden', '' === $.trim( p.good ) );
		}
		if ( undefined !== p.history ) {
			$( '#ecph_history_body' ).html( p.history );
		}
		$( '#ecph_needs, #ecph_history' ).prop( 'hidden', false );
		if ( p.tab ) {
			var $count = $( '#ecph_tab_count' );
			$count.prop( 'hidden', ! p.tab.count ).attr( 'class', 'ecsl2-tab-count is-' + p.tab.state );
			$count.children( '[aria-hidden]' ).text( number( p.tab.count ) );
		}
	}

	function flash( text, state, batch ) {
		var $f = $( '#ecph_flash' ).empty().attr( 'class', 'ecsl2-flash is-' + ( state || 'ok' ) );
		$f.append( $( '<span></span>' ).text( text ) );
		if ( batch ) {
			$f.append( ' ' ).append( $( '<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecph-undo></button>' ).attr( 'data-batch', batch ).text( T.undo || 'Undo' ) );
		}
		$f.prop( 'hidden', false );
	}

	function failed( xhr ) {
		var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : ( T.failed || '' );
		flash( msg, 'bad' );
	}

	function answer( r ) {
		if ( r && r.success ) {
			return r.data || {};
		}
		var msg = r && r.data && r.data.message ? r.data.message : ( T.failed || '' );
		flash( msg, 'bad' );
		return null;
	}

	/* ---- the scan ---- */
	function progress( on, text, share ) {
		$( '#ecph_progress' ).prop( 'hidden', ! on );
		if ( text ) {
			$( '#ecph_progress_text' ).text( text );
		}
		$( '#ecph_progress_bar' ).css( 'width', Math.max( 2, Math.min( 100, Math.round( ( share || 0 ) * 100 ) ) ) + '%' );
	}

	/* A fix at work ( 6.0.8, Matt: Fix all showed nothing while it ran ): the dialog stays open with a spinner, its words and a bar ( it
	   moves while no count is known yet ), and the page's progress floats at the foot of the window, so it shows wherever the page is
	   scrolled and after the dialog is closed. work( false ) puts it all back. */
	function work( on, text, share ) {
		var $p = $( '#ecph_dialog_progress' );
		var known = 'number' === typeof share;
		if ( ! on ) {
			$( '#ecph_progress' ).removeClass( 'is-floating' );
			$( '#ecph_progress_bar' ).parent().removeClass( 'is-waiting' );
			progress( false );
			$p.remove();
			btnBusy( $( '#ecph_dialog_go' ), false );
			$( '#ecph_dialog_go, #ecph_dialog_only' ).prop( 'disabled', false ).removeAttr( 'aria-busy' );
			$( '[data-ecph-close]' ).text( T.cancel );
			return;
		}
		$( '#ecph_progress' ).addClass( 'is-floating' );
		progress( true, text, known ? share : 0 );
		$( '#ecph_progress_bar' ).parent().toggleClass( 'is-waiting', ! known );
		if ( dialog && dialog.open ) {
			if ( ! $p.length ) {
				$p = $( '<div class="ecph-dialog-progress" id="ecph_dialog_progress" role="status" aria-live="polite"><span class="ecph-spin" aria-hidden="true"></span><span class="ecph-dialog-progress-text"></span><span class="ecph-progress-bar" aria-hidden="true"><i></i></span></div>' );
				$( '#ecph_dialog_body' ).append( $p );
			}
			$p.find( '.ecph-dialog-progress-text' ).text( text );
			$p.find( '.ecph-progress-bar' ).toggleClass( 'is-waiting', ! known ).find( 'i' ).css( 'width', known ? Math.max( 2, Math.min( 100, Math.round( share * 100 ) ) ) + '%' : '' );
			btnBusy( $( '#ecph_dialog_go' ), true );
			$( '#ecph_dialog_go, #ecph_dialog_only' ).prop( 'disabled', true ).attr( 'aria-busy', 'true' );
			$( '[data-ecph-close]' ).text( T.close_on || T.cancel );
		}
	}

	/* a button at work: a spinner in place of its icon */
	function btnBusy( $btn, on ) {
		if ( on && ! $btn.hasClass( 'is-busy' ) ) {
			$btn.addClass( 'is-busy' ).attr( 'aria-busy', 'true' ).prepend( '<span class="ecph-spin" aria-hidden="true"></span>' );
		} else if ( ! on ) {
			$btn.removeClass( 'is-busy' ).removeAttr( 'aria-busy' ).find( '.ecph-spin' ).remove();
		}
	}

	/* the result at the top of the page, brought into view ( a fix starts far down the page ) */
	function result( text, state, batch ) {
		flash( text, state, batch );
		var $undo = $( '#ecph_flash [data-ecph-undo]' );
		if ( $undo.length ) {
			$undo.trigger( 'focus' );
		} else {
			$( '#ecph_flash' ).attr( 'tabindex', '-1' ).trigger( 'focus' );
		}
	}

	function scan( first ) {
		busy = true;
		$( '[data-ecph-scan]' ).prop( 'disabled', true );
		progress( true, T.checking, 0 );
		post( { 'do': first ? 'start' : 'step' } ).done( function( r ) {
			var d = answer( r );
			if ( ! d ) {
				busy = false;
				progress( false );
				$( '[data-ecph-scan]' ).prop( 'disabled', false );
				return;
			}
			progress( true, fill( T.progress, [ number( d.at ), number( d.of ) ] ), d.of ? d.at / d.of : 1 );
			if ( d.done ) {
				busy = false;
				progress( false );
				parts( d.parts );
				$( '[data-ecph-scan]' ).prop( 'disabled', false );
				if ( ! scanned ) {
					/* the first scan: the header's buttons come with the page */
					window.location.reload();
				}
				return;
			}
			scan( false );
		} ).fail( function( xhr ) {
			busy = false;
			progress( false );
			$( '[data-ecph-scan]' ).prop( 'disabled', false );
			failed( xhr );
		} );
	}

	$( document ).on( 'click', '[data-ecph-scan]', function() {
		if ( ! busy ) {
			scan( true );
		}
	} );

	/* ---- a fix: the preview first ---- */
	var dialog = document.getElementById( 'ecph_dialog' );
	var pending = null;

	function openDialog() {
		if ( dialog && dialog.showModal && ! dialog.open ) {
			dialog.showModal();
		} else if ( dialog ) {
			dialog.setAttribute( 'open', '' );
		}
	}

	function closeDialog() {
		if ( dialog && dialog.open ) {
			if ( dialog.close ) {
				dialog.close();
			} else {
				dialog.removeAttribute( 'open' );
			}
		}
		if ( pending && pending.opener ) {
			pending.opener.focus();
		}
		pending = null;
	}

	/* an icon from the tab's set ( cfg.icons: static markup from the server ) */
	function icon( name ) {
		return cfg.icons && cfg.icons[ name ] ? cfg.icons[ name ] : '';
	}

	function chips( list ) {
		var $ul = $( '<ul class="ecph-ba-chips"></ul>' );
		$.each( list || [], function( i, c ) {
			$ul.append( $( '<li class="ecph-chip"></li>' ).addClass( 'is-' + ( c.tone || 'quiet' ) ).append( icon( c.icon ) ).append( $( '<span></span>' ).text( c.text ) ) );
		} );
		return $ul;
	}

	/* a photo as a card: its picture ( or the empty look ), its name, its facts */
	function photoCard( label, card, next ) {
		var $card = $( '<figure class="ecph-ba-card"></figure>' ).addClass( next ? 'is-next' : 'is-now' );
		$card.append( $( '<figcaption class="ecph-ba-label"></figcaption>' ).text( label ) );
		var $pic = $( '<span class="ecph-ba-pic"></span>' );
		if ( card && card.thumb ) {
			$pic.append( $( '<img alt="" decoding="async">' ).attr( 'src', card.thumb ) );
		} else {
			$pic.addClass( 'is-empty' ).append( icon( next ? 'check' : 'image' ) );
		}
		if ( next ) {
			$pic.append( $( '<i class="ecph-ba-badge" aria-hidden="true"></i>' ).append( icon( 'check' ) ) );
		}
		$card.append( $pic );
		if ( card && card.name ) {
			$card.append( $( '<span class="ecph-ba-name"></span>' ).text( card.name ) );
		}
		$card.append( chips( card ? card.chips : [] ) );
		return $card;
	}

	function previewBody( d, product ) {
		var $b = $( '<div class="ecph-preview"></div>' );
		if ( ! d.options || ! d.options.length ) {
			var $grid = $( '<div class="ecph-ba"></div>' );
			$grid.append( photoCard( T.before, d.now, false ) );
			$grid.append( $( '<span class="ecph-ba-arrow" aria-hidden="true"></span>' ).append( icon( 'arrow' ) ) );
			$grid.append( photoCard( T.after, d.next, true ) );
			$b.append( $grid );
			if ( d.after ) {
				$b.append( $( '<p class="ecph-ba-say"></p>' ).text( d.after ) );
			}
		}
		if ( d.products && d.products.length ) {
			var $wrap = $( '<div class="ecph-ba-products"></div>' );
			$wrap.append( $( '<p class="ecph-dialog-lead"></p>' ).text( d.products.length > 1 ? fill( T.products_n, [ number( d.products.length ) ] ) : T.products ) );
			var $ul = $( '<ul class="ecph-prods"></ul>' );
			$.each( d.products, function( i, p ) {
				var $li = $( '<li class="ecph-prod"></li>' );
				var $pic = $( '<span class="ecph-prod-pic"></span>' );
				if ( p.thumb ) {
					$pic.append( $( '<img alt="" loading="lazy" decoding="async">' ).attr( 'src', p.thumb ) );
				} else {
					$pic.addClass( 'is-empty' ).append( icon( 'box' ) );
				}
				var $words = $( '<span class="ecph-prod-words"></span>' ).append( $( '<b></b>' ).text( p.title ) );
				if ( p.sku ) {
					$words.append( $( '<small></small>' ).text( p.sku ) );
				}
				$li.append( $pic ).append( $words );
				if ( product && p.id === product ) {
					$li.addClass( 'is-this' );
				$words.append( $( '<span class="ecph-chip is-info"></span>' ).text( T.this_row ) );
				}
				if ( p.locked ) {
					$li.addClass( 'is-locked' ).append( $( '<span class="ecph-chip is-quiet"></span>' ).text( T.locked ) );
				}
				$ul.append( $li );
			} );
			$b.append( $wrap.append( $ul ) );
		}
		if ( d.locked_text ) {
			$b.append( $( '<p class="ecph-dialog-note"></p>' ).text( d.locked_text ) );
		}
		return $b;
	}

	/* ---- a result where the fix was asked for ( 6.0.8, Matt: show it working and what it improved, no reload ) ---- */
	/* a problem card's place and title before the page's parts are drawn again */
	function cardPlace( code ) {
		var $card = $( '#ecph_problem_' + code );
		if ( ! $card.length ) {
			return null;
		}
		var $h = $card.find( 'h3' ).first().clone();
		$h.find( '.ecsl2-count' ).remove();
		return { code: code, parent: $card.parent().attr( 'id' ), index: $card.index(), title: $.trim( $h.text() ) };
	}

	/* the card the result goes in: the problem's card when photos are left, else a card saying it's all fixed, in its old place */
	function resultCard( place ) {
		var $card = $( '#ecph_problem_' + place.code );
		if ( $card.length ) {
			return $card;
		}
		$card = $( '#ecph_done_' + place.code );
		if ( ! $card.length ) {
			$card = $( '<section class="ecph-problem is-done" tabindex="-1"></section>' ).attr( { id: 'ecph_done_' + place.code, 'data-code': place.code, 'aria-labelledby': 'ecph_done_title_' + place.code } );
			var $head = $( '<div class="ecph-problem-head"></div>' );
			$head.append( $( '<span class="ecph-problem-ic is-ok" aria-hidden="true"></span>' ).append( icon( 'check-circle' ) ) );
			$head.append( $( '<h3></h3>' ).attr( 'id', 'ecph_done_title_' + place.code ).text( fill( T.all_fixed, [ place.title ] ) ) );
			$head.append( $( '<button type="button" class="ecph-done-x" data-ecph-done-close></button>' ).attr( 'aria-label', T.dismiss ).text( '×' ) );
			$card.append( $head ).append( '<ul class="ecph-photos"></ul>' );
			var $parent = $( '#' + place.parent );
			var $at = $parent.children( '.ecph-problem' ).eq( place.index );
			if ( $at.length ) {
				$at.before( $card );
			} else if ( $parent.children( '.ecph-allgood' ).length ) {
				$parent.children( '.ecph-allgood' ).first().before( $card );
			} else {
				$parent.append( $card );
			}
			$parent.closest( '[hidden]' ).prop( 'hidden', false );
		}
		return $card;
	}

	/* one fixed photo's row ( the server's ), at the top of its card */
	function showFixed( place, html ) {
		if ( ! place || ! html ) {
			return false;
		}
		var $card = resultCard( place );
		var $row = $( html );
		$card.find( '.ecph-photos' ).first().prepend( $row );
		$row[ 0 ].scrollIntoView( { block: 'nearest' } );
		$row.trigger( 'focus' );
		return true;
	}

	/* a run's summary ( Fix all, Make the grid even ): how many, what the store cards load less, Undo */
	function showRun( place, fixed, notFixed, saved, batches ) {
		if ( ! place ) {
			return false;
		}
		var $card = resultCard( place );
		var $li = $( '<li class="ecph-photo is-fixed is-summary" tabindex="-1"></li>' );
		$li.append( $( '<span class="ecph-swap-ok is-big" aria-hidden="true"></span>' ).append( icon( 'check' ) ) );
		var $main = $( '<span class="ecph-photo-main"></span>' ).append( $( '<span class="ecph-photo-name"></span>' ).text( fill( T.fixed_all, [ number( fixed ) ] ) ) );
		var $gains = $( '<ul class="ecph-gains"></ul>' );
		if ( saved > 0 ) {
			$gains.append( $( '<li class="is-speed"></li>' ).append( icon( 'zap' ) ).append( $( '<span></span>' ).text( fill( T.cards_less, [ bytes( saved ) ] ) ) ) );
		}
		if ( notFixed ) {
			$gains.append( $( '<li class="is-warn"></li>' ).append( icon( 'bang' ) ).append( $( '<span></span>' ).text( fill( T.not_fixed, [ number( notFixed ) ] ) ) ) );
		}
		if ( $gains.children().length ) {
			$main.append( $gains );
		}
		$li.append( $main );
		var $act = $( '<span class="ecph-photo-act"></span>' );
		if ( batches.length ) {
			$act.append( $( '<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecph-undo></button>' ).attr( 'data-batch', batches.join( ',' ) ).append( icon( 'history' ) ).append( $( '<span></span>' ).text( T.undo_all || T.undo ) ) );
		}
		$card.find( '.ecph-photos' ).first().prepend( $li.append( $act ) );
		$li[ 0 ].scrollIntoView( { block: 'nearest' } );
		$li.trigger( 'focus' );
		return true;
	}

	function bytes( n ) {
		var units = [ 'B', 'KB', 'MB', 'GB' ];
		var u = 0;
		while ( n >= 1024 && u < units.length - 1 ) {
			n = n / 1024;
			u++;
		}
		return ( u > 1 ? Math.round( n * 10 ) / 10 : Math.round( n ) ).toLocaleString() + ' ' + units[ u ];
	}

	$( document ).on( 'click', '[data-ecph-done-close]', function() {
		$( this ).closest( '.ecph-problem' ).remove();
	} );

	/* the meter's move after a fix: +N% beside it, a quiet celebration at 100% */
	function meterMoved( before ) {
		var $h = $( '#ecph_status .ecph-health[data-score]' );
		var now = parseInt( $h.attr( 'data-score' ) || '0', 10 );
		if ( null === before || isNaN( before ) || now <= before ) {
			return;
		}
		$h.addClass( 'is-up' + ( 100 === now ? ' is-celebrate' : '' ) );
		$h.find( '.ecph-health-up' ).text( fill( T.up || '+%s%%', [ number( now - before ) ] ).replace( '%%', '%' ) );
		window.setTimeout( function() {
			$h.removeClass( 'is-up' );
		}, 4000 );
	}

	function meterNow() {
		var $h = $( '#ecph_status .ecph-health[data-score]' );
		return $h.length ? parseInt( $h.attr( 'data-score' ) || '0', 10 ) : null;
	}

	$( document ).on( 'click', '[data-ecph-fix]', function() {
		if ( busy ) {
			return;
		}
		var $btn = $( this );
		var $row = $btn.closest( '.ecph-photo' );
		var key = $btn.attr( 'data-key' );
		var fix = $btn.attr( 'data-ecph-fix' );
		var product = parseInt( $row.attr( 'data-product' ) || '0', 10 );
		var code = $row.closest( '.ecph-problem' ).attr( 'data-code' ) || '';
		busy = true;
		$btn.prop( 'disabled', true );
		btnBusy( $btn, true );
		post( { 'do': 'preview', fix: fix, key: key, problem: code } ).done( function( r ) {
			busy = false;
			$btn.prop( 'disabled', false );
			btnBusy( $btn, false );
			var d = answer( r );
			if ( ! d ) {
				return;
			}
			var many = d.products && d.products.length > 1;
			pending = { fix: fix, key: key, product: product, opener: $btn[ 0 ], fit: '', code: code };
			$( '#ecph_dialog_title' ).text( $btn.text() );
			$( '#ecph_dialog_body' ).empty();
			if ( d.options && d.options.length ) {
				pending.fit = d.options[ 0 ].fit;
				$( '#ecph_dialog_body' ).append( frameBody( d ) );
			}
			$( '#ecph_dialog_body' ).append( previewBody( d, product ) );
			$( '#ecph_dialog_only' ).prop( 'hidden', ! many || ! product );
			$( '#ecph_dialog_go' ).text( d.options && d.options.length ? ( T.use_photo || T.confirm ) : T.confirm );
			openDialog();
		} ).fail( function( xhr ) {
			busy = false;
			$btn.prop( 'disabled', false );
			btnBusy( $btn, false );
			failed( xhr );
		} );
	} );

	/* ---- a framing fix: each fit drawn, and the focus point ---- */
	function optionsList( options ) {
		var $list = $( '<div class="ecph-fits" role="radiogroup"></div>' ).attr( 'aria-label', T.use_photo || '' );
		$.each( options, function( i, o ) {
			var chosen = pending && pending.fit === o.fit;
			var $opt = $( '<button type="button" role="radio" class="ecph-fit"></button>' ).attr( { 'data-fit': o.fit, 'aria-checked': chosen ? 'true' : 'false', tabindex: chosen ? '0' : '-1' } );
			var $pic = $( '<span class="ecph-fit-photo"></span>' );
			if ( o.image ) {
				$pic.append( $( '<img alt="">' ).attr( 'src', o.image ) );
			} else {
				$pic.addClass( 'is-empty' ).text( o.error || '' );
			}
			$opt.append( $pic );
			var $words = $( '<span class="ecph-fit-words"></span>' ).append( $( '<b></b>' ).text( o.label ) );
			if ( o.recommended ) {
				$words.append( ' ' ).append( $( '<span class="ecph-chip is-ok"></span>' ).text( T.recommend || '' ) );
			}
			$words.append( $( '<span class="ecph-fit-text"></span>' ).text( o.text || '' ) );
			$opt.append( $words );
			$list.append( $opt );
		} );
		return $list;
	}

	function frameBody( d ) {
		var $b = $( '<div class="ecph-frame"></div>' );
		if ( d.focus && d.focus.image ) {
			var $focus = $( '<div class="ecph-focus"></div>' );
			var $pick = $( '<button type="button" class="ecph-focus-pick"></button>' ).attr( 'aria-label', T.focus || '' );
			$pick.append( $( '<img alt="">' ).attr( 'src', d.focus.image ) );
			$pick.append( $( '<span class="ecph-focus-dot" aria-hidden="true"></span>' ).css( { left: ( d.focus.x || 50 ) + '%', top: ( d.focus.y || 50 ) + '%' } ) );
			$pick.attr( { 'data-x': d.focus.x || 50, 'data-y': d.focus.y || 50 } );
			$focus.append( $pick ).append( $( '<p class="ecph-focus-note"></p>' ).text( T.focus || '' ) );
			$b.append( $focus );
		}
		$b.append( optionsList( d.options ) );
		return $b;
	}

	$( document ).on( 'click', '#ecph_dialog .ecph-fit', function() {
		if ( ! pending ) {
			return;
		}
		pending.fit = $( this ).attr( 'data-fit' );
		$( '#ecph_dialog .ecph-fit' ).attr( { 'aria-checked': 'false', tabindex: '-1' } );
		$( this ).attr( { 'aria-checked': 'true', tabindex: '0' } );
	} );
	$( document ).on( 'keydown', '#ecph_dialog .ecph-fit', function( e ) {
		var step = 'ArrowRight' === e.key || 'ArrowDown' === e.key ? 1 : ( 'ArrowLeft' === e.key || 'ArrowUp' === e.key ? -1 : 0 );
		if ( ! step ) {
			return;
		}
		e.preventDefault();
		var $all = $( '#ecph_dialog .ecph-fit' );
		var at = ( $all.index( this ) + step + $all.length ) % $all.length;
		$all.eq( at ).trigger( 'focus' ).trigger( 'click' );
	} );

	var focusTimer = null;
	function saveFocus( $pick ) {
		if ( ! pending || ! pending.key ) {
			return;
		}
		var job = pending;
		window.clearTimeout( focusTimer );
		focusTimer = window.setTimeout( function() {
			$( '#ecph_dialog .ecph-fits' ).attr( 'aria-busy', 'true' );
			post( { 'do': 'focus', key: job.key, problem: job.code || '', x: $pick.attr( 'data-x' ), y: $pick.attr( 'data-y' ) } ).done( function( r ) {
				$( '#ecph_dialog .ecph-fits' ).removeAttr( 'aria-busy' );
				var d = answer( r );
				if ( ! d || pending !== job || ! d.options ) {
					return;
				}
				$( '#ecph_dialog .ecph-fits' ).replaceWith( optionsList( d.options ) );
				$( '#ecph_dialog .ecph-focus-note' ).text( T.focus_set || '' );
			} ).fail( function( xhr ) {
				$( '#ecph_dialog .ecph-fits' ).removeAttr( 'aria-busy' );
				failed( xhr );
			} );
		}, 350 );
	}

	function moveDot( $pick, x, y ) {
		x = Math.max( 0, Math.min( 100, Math.round( x ) ) );
		y = Math.max( 0, Math.min( 100, Math.round( y ) ) );
		$pick.attr( { 'data-x': x, 'data-y': y } );
		$pick.find( '.ecph-focus-dot' ).css( { left: x + '%', top: y + '%' } );
	}

	$( document ).on( 'click', '#ecph_dialog .ecph-focus-pick', function( e ) {
		var $pick = $( this );
		var img = $pick.find( 'img' )[ 0 ];
		if ( ! img || ! e.clientX ) {
			return; /* the keyboard's Enter: the arrows move it */
		}
		var r = img.getBoundingClientRect();
		moveDot( $pick, ( ( e.clientX - r.left ) / r.width ) * 100, ( ( e.clientY - r.top ) / r.height ) * 100 );
		saveFocus( $pick );
	} );
	$( document ).on( 'keydown', '#ecph_dialog .ecph-focus-pick', function( e ) {
		var dx = 'ArrowRight' === e.key ? 5 : ( 'ArrowLeft' === e.key ? -5 : 0 );
		var dy = 'ArrowDown' === e.key ? 5 : ( 'ArrowUp' === e.key ? -5 : 0 );
		if ( ! dx && ! dy ) {
			return;
		}
		e.preventDefault();
		var $pick = $( this );
		moveDot( $pick, parseFloat( $pick.attr( 'data-x' ) ) + dx, parseFloat( $pick.attr( 'data-y' ) ) + dy );
		saveFocus( $pick );
	} );

	function runFix( only ) {
		if ( ! pending || busy ) {
			return;
		}
		var job = pending;
		busy = true;
		$( '#ecph_dialog .ecph-dialog-error' ).remove();
		work( true, slow( T.working_one || T.working, job.fix ) );
		post( { 'do': 'fix', fix: job.fix, key: job.key, product: only ? job.product : 0, fit: job.fit || '', problem: job.code || '' } ).done( function( r ) {
			busy = false;
			work( false );
			if ( ! r || ! r.success ) {
				dialogError( r && r.data && r.data.message ? r.data.message : T.failed );
				return;
			}
			var d = r.data || {};
			var place = cardPlace( job.code );
			var before = meterNow();
			pending = null;
			if ( dialog && dialog.open ) {
				dialog.close();
			}
			$( '#ecph_flash' ).prop( 'hidden', true );
			parts( d.parts );
			meterMoved( before );
			/* the result where the fix was asked for; the page's top line only when its card can't be found */
			if ( ! showFixed( place, d.done ) ) {
				result( d.message, 'ok', d.batch );
			}
		} ).fail( function( xhr ) {
			busy = false;
			work( false );
			dialogError( xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : T.failed );
		} );
	}

	/* a fix that didn't work says why in its window, which stays open ( the page's top line would be out of sight ) */
	function dialogError( message ) {
		if ( ! dialog || ! dialog.open ) {
			result( message, 'bad' );
			return;
		}
		$( '#ecph_dialog .ecph-dialog-error' ).remove();
		var $p = $( '<p class="ecph-dialog-error" role="alert"></p>' ).append( icon( 'bang' ) ).append( $( '<span></span>' ).text( message ) );
		$( '#ecph_dialog_body' ).prepend( $p );
		$p[ 0 ].scrollIntoView( { block: 'nearest' } );
	}

	/* Fix all and Make the grid even keep the dialog open while they run */
	$( '#ecph_dialog_go' ).on( 'click', function() {
		if ( busy ) {
			return;
		}
		if ( pending && pending.pro ) {
			gridEven( pending.pro, 0, 0, total( pending.pro ), startRun( pending.pro ) );
		} else if ( pending && pending.all ) {
			fixAll( pending.all, 0, 0, total( pending.all ), startRun( pending.all ), [] );
		} else {
			runFix( false );
		}
	} );
	$( '#ecph_dialog_only' ).on( 'click', function() {
		runFix( true );
	} );
	$( document ).on( 'click', '[data-ecph-close]', closeDialog );
	if ( dialog ) {
		dialog.addEventListener( 'cancel', function( e ) {
			e.preventDefault();
			closeDialog();
		} );
		dialog.addEventListener( 'click', function( e ) {
			if ( e.target === dialog ) {
				closeDialog();
			}
		} );
	}

	/* ---- Fix all ---- */
	$( document ).on( 'click', '[data-ecph-fix-all]', function() {
		if ( busy ) {
			return;
		}
		var $btn = $( this );
		var $card = $btn.closest( '.ecph-problem' );
		pending = { all: $btn.attr( 'data-ecph-fix-all' ), opener: $btn[ 0 ] };
		$( '#ecph_dialog_title' ).text( $btn.text() );
		var $first = $card.find( '[data-ecph-fix]' ).first();
		$( '#ecph_dialog_body' ).empty().append( $( '<p></p>' ).text( $card.find( '.ecsl2-info' ).attr( 'data-ecsl2-tip' ) || '' ) );
		$( '#ecph_dialog_only' ).prop( 'hidden', true );
		$( '#ecph_dialog_go' ).text( $first.length ? $first.text() : T.confirm );
		openDialog();
	} );

	/* a problem's photos, as its card counts them */
	function total( code ) {
		return parseInt( $( '#ecph_problem_' + code ).attr( 'data-count' ) || '0', 10 ) || 0;
	}

	/* what a run in batches says: how many it is fixing ( a spinner and a moving bar ), then how many are done */
	function runWords( fixed, left, all, code ) {
		var words = fixed ? fill( T.fixed_of, [ number( fixed ), number( fixed + left ) ] ) : ( all ? fill( T.fixing_all, [ number( all ) ] ) : T.working );
		return slow( words, code );
	}

	/* the words, and what takes a while for this fix ( photos from other sites, lighter or fitted copies ) */
	function slow( words, code ) {
		return T.slow && T.slow[ code ] ? words + ' ' + T.slow[ code ] : words;
	}

	/* a run in batches: where its result goes, its history batches ( Undo puts them all back ), what the cards load less */
	function startRun( code ) {
		$( '#ecph_flash' ).prop( 'hidden', true );
		return { place: cardPlace( code ), batches: [], saved: 0, before: meterNow() };
	}

	function runBatch( run, d ) {
		if ( d.batch ) {
			run.batches.push( d.batch );
		}
		run.saved += Math.max( 0, ( parseInt( d.card_before || 0, 10 ) || 0 ) - ( parseInt( d.card_after || 0, 10 ) || 0 ) );
	}

	/* a run is over: the dialog closes, the result shows where it was asked for ( the top of the page when its card is gone ) */
	function runDone( text, state, batch, run, fixed, notFixed ) {
		busy = false;
		work( false );
		$( '[data-ecph-fix], [data-ecph-fix-all], [data-ecph-pro-all], [data-ecph-scan]' ).prop( 'disabled', false );
		btnBusy( $( '[data-ecph-fix-all], [data-ecph-pro-all]' ), false );
		pending = null;
		if ( dialog && dialog.open ) {
			dialog.close();
		}
		if ( run ) {
			meterMoved( run.before );
		}
		if ( run && ( fixed || notFixed ) && showRun( run.place, fixed, notFixed, run.saved, run.batches ) ) {
			return;
		}
		if ( text ) {
			result( text, state, run && run.batches.length ? run.batches.join( ',' ) : batch );
		}
	}

	/* skip: the photos earlier batches tried that still have the problem, sent back so the run goes on after them ( 6.0.9 ) */
	function fixAll( code, fixed, notFixed, all, run, skip ) {
		busy = true;
		$( '[data-ecph-fix], [data-ecph-fix-all], [data-ecph-scan]' ).prop( 'disabled', true );
		if ( ! fixed ) {
			work( true, runWords( 0, 0, all, code ) );
		}
		btnBusy( $( '[data-ecph-fix-all="' + code + '"]' ), true );
		post( { 'do': 'fix_all', code: code, skip: ( skip || [] ).join( ',' ) } ).done( function( r ) {
			var d = answer( r );
			if ( ! d ) {
				runDone( '' );
				return;
			}
			fixed += d.fixed || 0;
			notFixed += d.failed_count || 0;
			skip = ( skip || [] ).concat( d.stuck || [] );
			runBatch( run, d );
			parts( d.parts );
			if ( ! d.done ) {
				/* parts() drew the cards again: their buttons stay off until the run is over */
				$( '[data-ecph-fix], [data-ecph-fix-all], [data-ecph-scan]' ).prop( 'disabled', true );
				work( true, runWords( fixed, d.left, all, code ), fixed + d.left > 0 ? fixed / ( fixed + d.left ) : 0 );
				fixAll( code, fixed, notFixed, all, run, skip );
				return;
			}
			var text = fill( T.fixed_all, [ number( fixed ) ] );
			if ( notFixed ) {
				text += ' ' + fill( T.not_fixed, [ number( notFixed ) ] );
			}
			runDone( text, notFixed ? 'warn' : 'ok', d.batch, run, fixed, notFixed );
		} ).fail( function( xhr ) {
			runDone( '' );
			failed( xhr );
		} );
	}

	/* ---- How your store page shows photos ---- */
	/* a CSS aspect-ratio ( '4 / 5', or '1' for a square ) as height / width */
	function frameRatio( css ) {
		var m = String( css || '' ).match( /([\d.]+)(?:\s*\/\s*([\d.]+))?/ );
		if ( ! m || ! parseFloat( m[ 1 ] ) ) {
			return 0;
		}
		return ( m[ 2 ] ? parseFloat( m[ 2 ] ) : 1 ) / parseFloat( m[ 1 ] );
	}

	function paintCards() {
		var $card = $( '#ecph_display' );
		if ( ! $card.length ) {
			return;
		}
		var frames = {};
		try {
			frames = JSON.parse( $card.attr( 'data-frames' ) || '{}' );
		} catch ( err ) {
			frames = {};
		}
		var shape = $card.find( '[data-ecph-shape][aria-checked="true"]' ).attr( 'data-ecph-shape' ) || 'original';
		var fit = $card.find( '[data-ecph-fit][aria-checked="true"]' ).attr( 'data-ecph-fit' ) || 'fill';
		var target = 'original' === shape ? 0 : frameRatio( frames[ shape ] );
		$( '#ecph_fit_choice' ).prop( 'hidden', 'original' === shape );
		$( '#ecph_upload_switch' ).prop( 'hidden', 'original' === shape );
		$card.find( '.ecph-card img' ).each( function() {
			var ratio = parseFloat( this.getAttribute( 'data-ratio' ) ) || 1;
			var box = this.parentNode;
			var whole = 'whole' === fit;
			if ( ! target ) {
				box.style.aspectRatio = '1 / ' + ratio;
				whole = false;
			} else {
				box.style.aspectRatio = '1 / ' + target;
				if ( 'best' === fit ) {
					whole = Math.abs( Math.log( ratio / target ) ) > Math.log( 1 + leeway );
				}
			}
			this.style.objectFit = whole ? 'contain' : 'cover';
			box.setAttribute( 'data-fit', whole ? 'whole' : 'fill' );
		} );
		var changed = shape !== $card.attr( 'data-shape' ) || ( 'original' !== shape && fit !== $card.attr( 'data-fit' ) );
		$( '#ecph_display_save' ).prop( 'disabled', ! changed );
	}

	$( document ).on( 'click', '#ecph_display [data-ecph-shape], #ecph_display [data-ecph-fit]', function() {
		var $btn = $( this );
		$btn.closest( '[role="radiogroup"]' ).find( '[role="radio"]' ).attr( 'aria-checked', 'false' );
		$btn.attr( 'aria-checked', 'true' );
		paintCards();
	} );
	$( document ).on( 'keydown', '#ecph_display [role="radio"]', function( e ) {
		var step = 'ArrowRight' === e.key || 'ArrowDown' === e.key ? 1 : ( 'ArrowLeft' === e.key || 'ArrowUp' === e.key ? -1 : 0 );
		if ( ! step ) {
			return;
		}
		e.preventDefault();
		var $all = $( this ).closest( '[role="radiogroup"]' ).find( '[role="radio"]' );
		var at = ( $all.index( this ) + step + $all.length ) % $all.length;
		$all.eq( at ).trigger( 'focus' ).trigger( 'click' );
	} );

	function saveDisplay( data, $btn ) {
		if ( busy ) {
			return;
		}
		busy = true;
		data[ 'do' ] = 'display';
		$btn.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		post( data ).done( function( r ) {
			busy = false;
			$btn.removeAttr( 'aria-busy' );
			var d = answer( r );
			if ( ! d ) {
				$btn.prop( 'disabled', false );
				return;
			}
			parts( d.parts );
			flash( T.saved || '', 'ok' );
		} ).fail( function( xhr ) {
			busy = false;
			$btn.prop( 'disabled', false ).removeAttr( 'aria-busy' );
			failed( xhr );
		} );
	}

	$( document ).on( 'click', '#ecph_display_save', function() {
		var $card = $( '#ecph_display' );
		saveDisplay( {
			shape: $card.find( '[data-ecph-shape][aria-checked="true"]' ).attr( 'data-ecph-shape' ),
			fit: $card.find( '[data-ecph-fit][aria-checked="true"]' ).attr( 'data-ecph-fit' )
		}, $( this ) );
	} );
	$( document ).on( 'change', '#ecph_frame_upload', function() {
		saveDisplay( { frame_upload: this.checked ? '1' : '0' }, $( this ) );
	} );

	/* ---- WP EasyCart PRO: Make the grid even ---- */
	function strip( label, items, key ) {
		var $row = $( '<div class="ecph-grid-row"></div>' ).append( $( '<b class="ecph-grid-label"></b>' ).text( label ) );
		var $cards = $( '<div class="ecph-grid-cards"></div>' );
		$.each( items || [], function( i, it ) {
			var $c = $( '<span class="ecph-grid-card"></span>' );
			if ( it.ratio ) {
				$c.css( 'aspect-ratio', '1 / ' + it.ratio );
			}
			$c.append( $( '<img alt="">' ).attr( 'src', it[ key ] ).css( 'object-fit', 'whole' === it.fit ? 'contain' : 'cover' ) );
			$cards.append( $c );
		} );
		return $row.append( $cards );
	}

	$( document ).on( 'click', '[data-ecph-pro-all]', function() {
		if ( busy || 'enabled' !== pro.state ) {
			return;
		}
		var $btn = $( this );
		var code = $btn.attr( 'data-ecph-pro-all' );
		busy = true;
		$btn.prop( 'disabled', true );
		btnBusy( $btn, true );
		postPro( { 'do': 'preview', problem: code } ).done( function( r ) {
			busy = false;
			$btn.prop( 'disabled', false );
			btnBusy( $btn, false );
			var d = answer( r );
			if ( ! d ) {
				return;
			}
			pending = { pro: code, opener: $btn[ 0 ] };
			$( '#ecph_dialog_title' ).text( $btn.text() );
			var $b = $( '<div class="ecph-grid"></div>' );
			$b.append( $( '<p class="ecph-dialog-lead"></p>' ).text( d.text || '' ) );
			$b.append( strip( T.before_l || '', d.before, 'url' ) );
			$b.append( strip( T.after_l || '', d.after, 'image' ) );
			if ( d.note ) {
				$b.append( $( '<p class="ecph-dialog-note"></p>' ).text( d.note ) );
			}
			$( '#ecph_dialog_body' ).empty().append( $b );
			$( '#ecph_dialog_only' ).prop( 'hidden', true );
			$( '#ecph_dialog_go' ).text( d.go || T.confirm );
			openDialog();
		} ).fail( function( xhr ) {
			busy = false;
			$btn.prop( 'disabled', false );
			btnBusy( $btn, false );
			failed( xhr );
		} );
	} );

	function gridEven( code, fixed, notFixed, all, run ) {
		busy = true;
		$( '[data-ecph-fix], [data-ecph-fix-all], [data-ecph-pro-all], [data-ecph-scan]' ).prop( 'disabled', true );
		if ( ! fixed ) {
			work( true, runWords( 0, 0, all, code ) );
		}
		btnBusy( $( '[data-ecph-pro-all="' + code + '"]' ), true );
		postPro( { 'do': 'run', problem: code } ).done( function( r ) {
			var d = answer( r );
			if ( ! d ) {
				runDone( '' );
				return;
			}
			fixed += d.fixed || 0;
			notFixed += d.failed_count || 0;
			runBatch( run, d );
			parts( d.parts );
			if ( ! d.done && d.fixed > 0 ) {
				$( '[data-ecph-fix], [data-ecph-fix-all], [data-ecph-pro-all], [data-ecph-scan]' ).prop( 'disabled', true );
				work( true, runWords( fixed, d.left, all, code ), fixed / ( fixed + d.left ) );
				gridEven( code, fixed, notFixed, all, run );
				return;
			}
			var text = fill( T.fixed_all, [ number( fixed ) ] );
			if ( notFixed ) {
				text += ' ' + fill( T.not_fixed, [ number( notFixed ) ] );
			}
			runDone( text, notFixed ? 'warn' : 'ok', d.batch, run, fixed, notFixed );
		} ).fail( function( xhr ) {
			runDone( '' );
			failed( xhr );
		} );
	}

	/* ---- Show more ---- */
	$( document ).on( 'click', '[data-ecph-more]', function() {
		var $btn = $( this );
		var code = $btn.attr( 'data-ecph-more' );
		$btn.prop( 'disabled', true );
		post( { 'do': 'list', code: code, offset: $btn.attr( 'data-offset' ) } ).done( function( r ) {
			var d = answer( r );
			$btn.prop( 'disabled', false );
			if ( ! d ) {
				return;
			}
			var $list = $btn.siblings( '.ecph-photos' );
			var $new = $( d.html );
			$list.append( $new );
			$new.first().find( 'a, button' ).first().trigger( 'focus' );
			if ( d.left > 0 ) {
				$btn.attr( 'data-offset', d.offset );
			} else {
				$btn.remove();
			}
		} ).fail( function( xhr ) {
			$btn.prop( 'disabled', false );
			failed( xhr );
		} );
	} );

	/* ---- Undo ( the flash's and Recent changes' ) ---- */
	$( document ).on( 'click', '[data-ecph-undo], #ecph_history [data-ecsu-undo]', function() {
		var $btn = $( this );
		var batch = $btn.attr( 'data-batch' ) || $btn.attr( 'data-ecsu-undo' );
		if ( ! batch || busy ) {
			return;
		}
		busy = true;
		$btn.prop( 'disabled', true );
		btnBusy( $btn, true );
		/* a run's batches, newest first */
		var list = String( batch ).split( ',' ).reverse();
		function next() {
			post( { 'do': 'undo', batch: list.shift() } ).done( function( r ) {
				var d = answer( r );
				if ( ! d ) {
					busy = false;
					btnBusy( $btn, false );
					$btn.prop( 'disabled', false );
					return;
				}
				if ( list.length ) {
					next();
					return;
				}
				busy = false;
				btnBusy( $btn, false );
				parts( d.parts );
				result( T.undone, 'ok' );
			} ).fail( function( xhr ) {
				busy = false;
				btnBusy( $btn, false );
				$btn.prop( 'disabled', false );
				failed( xhr );
			} );
		}
		next();
	} );

	/* ---- the tooltip ---- */
	var $tip = null;
	var tipFor = null;
	var tipTimer = null;
	var tipKeyboard = false;

	function tipBox() {
		if ( ! $tip ) {
			$tip = $( '<div class="ecsl2-tipbox" id="ecph_tipbox" role="tooltip" hidden></div>' );
			$tip.on( 'mouseenter', function() {
				window.clearTimeout( tipTimer );
			} ).on( 'mouseleave', tipHideSoon );
		}
		return $tip;
	}

	function tipShow( el ) {
		var text = el.getAttribute( 'data-ecsl2-tip' );
		if ( ! text ) {
			return;
		}
		window.clearTimeout( tipTimer );
		var $box = tipBox();
		var host = el.closest( 'dialog[open]' ) || document.body;
		if ( $box.parent()[ 0 ] !== host ) {
			$box.appendTo( host );
		}
		tipFor = el;
		$box.text( text ).prop( 'hidden', false ).removeClass( 'is-below' ).css( { left: 0, top: 0 } );
		var r = el.getBoundingClientRect();
		var w = $box.outerWidth();
		var h = $box.outerHeight();
		var left = Math.max( 8, Math.min( window.innerWidth - w - 8, r.left + ( r.width / 2 ) - ( w / 2 ) ) );
		var top = r.top - h - 8;
		if ( top < 8 ) {
			top = r.bottom + 8;
			$box.addClass( 'is-below' );
		}
		$box.css( { left: Math.round( left ) + 'px', top: Math.round( top ) + 'px' } );
		$box[ 0 ].style.setProperty( '--ecsl2-tip-x', Math.round( r.left + ( r.width / 2 ) - left ) + 'px' );
	}

	function tipHide() {
		window.clearTimeout( tipTimer );
		if ( $tip ) {
			$tip.prop( 'hidden', true );
		}
		tipFor = null;
	}

	function tipHideSoon() {
		window.clearTimeout( tipTimer );
		tipTimer = window.setTimeout( tipHide, 120 );
	}

	$( document ).on( 'keydown', function( e ) {
		tipKeyboard = 'Tab' === e.key || 0 === String( e.key || '' ).indexOf( 'Arrow' );
	} ).on( 'mousedown touchstart', function() {
		tipKeyboard = false;
	} );
	$( document ).on( 'mouseenter', '#ecph [data-ecsl2-tip]', function() {
		tipShow( this );
	} ).on( 'mouseleave', '#ecph [data-ecsl2-tip]', tipHideSoon );
	$( document ).on( 'focusin', '#ecph [data-ecsl2-tip]', function() {
		if ( tipKeyboard ) {
			tipShow( this );
		}
	} ).on( 'focusout', '#ecph [data-ecsl2-tip]', tipHide );
	$( document ).on( 'click', '#ecph .ecsl2-info', function( e ) {
		e.preventDefault();
		if ( tipFor === this && $tip && ! $tip.prop( 'hidden' ) ) {
			tipHide();
		} else {
			tipShow( this );
		}
	} );
	document.addEventListener( 'keydown', function( e ) {
		if ( 'Escape' === e.key && $tip && ! $tip.prop( 'hidden' ) ) {
			e.preventDefault();
			e.stopPropagation();
			tipHide();
		}
	}, true );
	$( window ).on( 'scroll resize', function() {
		if ( tipFor ) {
			tipHide();
		}
	} );

	/* a photo on another site that won't load: the empty photo's look, not a broken image ( error doesn't bubble: capture ) */
	document.addEventListener( 'error', function( e ) {
		var img = e.target;
		if ( img && 'IMG' === img.tagName && img.parentNode && $( img.parentNode ).is( '.ecph-thumb, .ecph-ba-pic, .ecph-prod-pic' ) ) {
			var $box = $( img.parentNode ).addClass( 'is-empty' );
			$( img ).remove();
			if ( ! $box.hasClass( 'ecph-thumb' ) || ! $box.children( 'svg' ).length ) {
				$box.prepend( icon( 'image' ) );
			}
		}
	}, true );

	/* ---- how wide the store shows its photos ---- */
	var measuring = false;

	function measure( asked ) {
		var m = cfg.measure || {};
		if ( measuring || ! window.wpecPhotoMeasure || ! window.Promise ) {
			return;
		}
		if ( ! m.url ) {
			if ( asked ) {
				flash( T.no_page || '', 'warn' );
			}
			return;
		}
		measuring = true;
		var $btn = $( '[data-ecph-measure]' );
		btnBusy( $btn, true );
		$btn.find( 'span' ).last().attr( 'data-label', $btn.find( 'span' ).last().text() ).text( T.measuring || '' );
		window.wpecPhotoMeasure.run( m ).then( function( found ) {
			post( $.extend( { 'do': 'measure' }, found ) ).done( function( r ) {
				measuring = false;
				var d = answer( r );
				if ( ! d ) {
					return;
				}
				parts( d.parts );
				if ( asked || found.fail ) {
					flash( found.fail ? T.no_measure : T.measured, found.fail ? 'warn' : 'ok' );
				}
			} ).fail( function( xhr ) {
				measuring = false;
				btnBusy( $btn, false );
				failed( xhr );
			} );
		} );
	}

	$( document ).on( 'click', '[data-ecph-measure]', function() {
		measure( true );
	} );

	/* ---- one product's photos: the header's search ---- */
	var findSeq = 0;
	var findTimer = null;
	var findItems = [];
	var findAt = -1;

	function findOpen( on ) {
		$( '#ecph_find_list' ).prop( 'hidden', ! on );
		$( '#ecph_find' ).attr( 'aria-expanded', on ? 'true' : 'false' );
		if ( ! on ) {
			findAt = -1;
			$( '#ecph_find' ).removeAttr( 'aria-activedescendant' );
		}
	}

	function findPaint() {
		var $list = $( '#ecph_find_list' ).empty();
		if ( ! findItems.length ) {
			$list.append( $( '<li class="ecph-find-none" role="option" aria-disabled="true"></li>' ).text( T.no_found || '' ) );
		}
		$.each( findItems, function( i, p ) {
			var $li = $( '<li class="ecph-find-opt" role="option"></li>' ).attr( { id: 'ecph_find_opt_' + i, 'aria-selected': i === findAt ? 'true' : 'false', 'data-url': p.url } );
			$li.append( $( '<b></b>' ).text( p.title ) );
			if ( p.sku ) {
				$li.append( ' ' ).append( $( '<span class="ecph-chip is-quiet"></span>' ).text( p.sku ) );
			}
			$li.append( $( '<small></small>' ).addClass( p.needs ? 'is-warn' : '' ).text( p.words || '' ) );
			$list.append( $li );
		} );
		if ( findAt >= 0 ) {
			$( '#ecph_find' ).attr( 'aria-activedescendant', 'ecph_find_opt_' + findAt );
			var opt = document.getElementById( 'ecph_find_opt_' + findAt );
			if ( opt && opt.scrollIntoView ) {
				opt.scrollIntoView( { block: 'nearest' } );
			}
		} else {
			$( '#ecph_find' ).removeAttr( 'aria-activedescendant' );
		}
		findOpen( true );
	}

	function findLoad() {
		var seq = ++findSeq;
		post( { 'do': 'products', q: $.trim( $( '#ecph_find' ).val() || '' ) } ).done( function( r ) {
			if ( seq !== findSeq || ! r || ! r.success || ! r.data ) {
				return;
			}
			findItems = r.data.products || [];
			findAt = findItems.length ? 0 : -1;
			if ( $( '#ecph_find' ).is( ':focus' ) ) {
				findPaint();
			}
		} );
	}

	$( document ).on( 'input', '#ecph_find', function() {
		window.clearTimeout( findTimer );
		findTimer = window.setTimeout( findLoad, 200 );
	} );
	$( document ).on( 'focus', '#ecph_find', function() {
		if ( findItems.length || '' !== $.trim( $( this ).val() || '' ) ) {
			findPaint();
		} else {
			findLoad();
		}
	} );
	$( document ).on( 'blur', '#ecph_find', function() {
		window.setTimeout( function() {
			findOpen( false );
		}, 150 );
	} );
	$( document ).on( 'keydown', '#ecph_find', function( e ) {
		if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
			e.preventDefault();
			if ( findItems.length ) {
				findAt = ( findAt + ( 'ArrowDown' === e.key ? 1 : -1 ) + findItems.length ) % findItems.length;
				findPaint();
			}
		} else if ( 'Enter' === e.key ) {
			e.preventDefault();
			var pick = findItems[ findAt >= 0 ? findAt : 0 ];
			if ( pick ) {
				window.location.href = pick.url;
			}
		} else if ( 'Escape' === e.key && ! $( '#ecph_find_list' ).prop( 'hidden' ) ) {
			e.preventDefault();
			e.stopPropagation();
			findOpen( false );
		}
	} );
	/* mousedown, so the field keeps its focus until the page changes */
	$( document ).on( 'mousedown', '#ecph_find_list .ecph-find-opt', function( e ) {
		e.preventDefault();
		window.location.href = $( this ).attr( 'data-url' );
	} );

	/* a scan left part way ( another tab, a closed window ) goes on by itself, and one made with older checks starts again ( one
	   product's page reads that product first, so the product editor's link shows what the editor does ); the store's photo sizes
	   measured when they aren't known */
	$( function() {
		paintCards();
		if ( outdated && ! busy && parseInt( cfg.filter || 0, 10 ) > 0 ) {
			busy = true;
			progress( true, T.checking, 0 );
			post( { 'do': 'product' } ).done( function( r ) {
				var d = answer( r );
				if ( d ) {
					parts( d.parts );
				}
			} ).always( function() {
				busy = false;
				scan( ! running );
			} );
		} else if ( ( running || outdated ) && ! busy ) {
			scan( ! running );
		}
		if ( '1' === String( ( cfg.measure || {} ).stale ) ) {
			window.setTimeout( function() {
				measure( false );
			}, 800 );
		}
	} );
}( jQuery ) );
