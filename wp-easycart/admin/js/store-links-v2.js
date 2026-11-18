/**
 * Diagnostics › Store links ( 6.0.8 ): Test an address ( one: the trace, then the live test; up to 50, one a line: a table of results
 * with each one's details ), the fixes, the Not found list ( Send there, Choose…, Leave it ), the redirects ( Remove ), Check again.
 * Server words are put in with .text(), never as HTML; the parts drawn by PHP ( status, Needs you, Not found, Fixed on their own, Good
 * to know, Redirects, an editor's Page address line ) come back escaped. Repair jobs ( a.ecds-job ) are store-status-v2.js's.
 *
 * 6.0.8 polish: an editor's Page address line ( product, category, brand, store menu item: .ecsl2-addr ) runs its fix in place and
 * opens Test this page in a window ( #ecsl2_dlg ) with the whole test and its fixes. After a fix the line is drawn again and the
 * editor hears jQuery event ecsl2:fixed ( code, post, slug, renamed ): a renamed page's address field follows it.
 *
 * Dismiss ( a problem, or one of its rows ) and Show again: the counts, the Store links tab and the Diagnostics menu badge follow every
 * fix and dismissal at once ( menuBadge() ), so a badge never stays after what it counted is gone.
 *
 * Visual pass: icons come from the page ( cfg.icons, PHP's wp_easycart_admin_store_links::icon() ); every [data-ecsl2-tip] shows
 * its words in one tooltip ( hover, keyboard focus, a tap on an ⓘ; Escape hides it ), drawn inside an open dialog when the control is
 * in one; a test is a route of steps ( .ecsl2-trace ) with the steps that need you under it ( .ecsl2-issues ).
 */
( function( $ ) {
	'use strict';

	var cfg = window.wpecStoreLinks || {};
	var T = cfg.text || {};
	var lastTest = '';
	var findTimer = null;
	var findSeq = 0;
	var STATE_ICONS = { ok: 'check', bad: 'x', warn: 'bang', info: 'i', wait: 'spinner', skip: 'minus' };

	/* An icon from the page's set ( SVG markup PHP made ), as a jQuery node. */
	function icon( name ) {
		var svg = cfg.icons && cfg.icons[ name ];
		return svg ? $( svg ) : $();
	}

	function stateIcon( state ) {
		return $( '<span class="ecsl2-sic" aria-hidden="true"></span>' ).addClass( 'is-' + state ).append( icon( STATE_ICONS[ state ] || 'i' ) );
	}

	/* An ⓘ whose words show on hover, focus or a tap; the words are its description for screen readers too. */
	var tipSeq = 0;
	function tipButton( text, about ) {
		if ( ! text ) {
			return $();
		}
		var id = 'ecsl2_jt' + ( ++tipSeq );
		var $b = $( '<button type="button" class="ecsl2-info"></button>' ).attr( { 'data-ecsl2-tip': text, 'aria-describedby': id } );
		$b.append( $( '<span class="screen-reader-text"></span>' ).text( about || T.about || '' ) ).append( icon( 'info' ) );
		return $b.add( $( '<span class="screen-reader-text"></span>' ).attr( 'id', id ).text( text ) );
	}

	/* ---- The tooltip: one box, inside an open dialog when the control is in one ( a modal dialog sits above the page ). ---- */
	var $tip = null;
	var tipFor = null;
	var tipTimer = null;
	var tipKeyboard = false;

	function tipBox() {
		if ( ! $tip ) {
			$tip = $( '<div class="ecsl2-tipbox" id="ecsl2_tipbox" role="tooltip" hidden></div>' );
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
		$box.text( text ).prop( 'hidden', false ).removeClass( 'is-below is-side is-through' ).css( { left: 0, top: 0, visibility: 'hidden' } );
		var r = el.getBoundingClientRect();
		var w = $box.outerWidth();
		var h = $box.outerHeight();
		var mid = Math.max( 8, Math.min( window.innerWidth - w - 8, r.left + ( r.width / 2 ) - ( w / 2 ) ) );
		/* 6.0.8: above, else below, else beside: the first place that fits the window and covers no other button or link ( a tooltip
		 * kept open while hovered, over the control next to its own, stopped a click on it: the products list's panel ). */
		var spots = [
			{ left: mid, top: r.top - h - 8, css: '' },
			{ left: mid, top: r.bottom + 8, css: 'is-below' },
			{ left: r.right + 8, top: r.top + ( r.height / 2 ) - ( h / 2 ), css: 'is-side' },
			{ left: r.left - w - 8, top: r.top + ( r.height / 2 ) - ( h / 2 ), css: 'is-side' }
		];
		var spot = null;
		for ( var i = 0; i < spots.length && ! spot; i++ ) {
			if ( tipSpotFree( spots[ i ], w, h, el ) ) {
				spot = spots[ i ];
			}
		}
		if ( ! spot ) {
			/* Nowhere free: it lets clicks through to the control under it ( never kept open by the pointer there ). */
			spot = spots[ 0 ].top >= 8 ? spots[ 0 ] : spots[ 1 ];
			spot.css += ' is-through';
		}
		$box.addClass( spot.css ).css( { left: Math.round( spot.left ) + 'px', top: Math.round( spot.top ) + 'px', visibility: '' } );
		$box[ 0 ].style.setProperty( '--ecsl2-tip-x', Math.round( r.left + ( r.width / 2 ) - spot.left ) + 'px' );
	}

	/* A tooltip spot fits the window and covers no button, link or field but its own control. */
	function tipSpotFree( spot, w, h, el ) {
		if ( spot.left < 8 || spot.top < 8 || spot.left + w > window.innerWidth - 8 || spot.top + h > window.innerHeight - 8 ) {
			return false;
		}
		var points = [ [ 4, 4 ], [ w - 4, 4 ], [ 4, h - 4 ], [ w - 4, h - 4 ], [ w / 2, h / 2 ], [ w / 2, 4 ], [ w / 2, h - 4 ] ];
		for ( var i = 0; i < points.length; i++ ) {
			var hit = document.elementFromPoint( spot.left + points[ i ][ 0 ], spot.top + points[ i ][ 1 ] );
			var control = hit && hit.closest ? hit.closest( 'button, a, input, select, textarea, [role="button"], [tabindex="0"]' ) : null;
			if ( control && control !== el && ! control.contains( el ) && ! el.contains( control ) ) {
				return false;
			}
		}
		return true;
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
	/* 6.0.8: a tooltip is placed once, where its control was: anything scrolling hides it ( a list's panel follows its flag ). */
	window.addEventListener( 'scroll', function( e ) {
		if ( $tip && ! $tip.prop( 'hidden' ) && ! ( e.target && e.target.nodeType === 1 && $tip[ 0 ].contains( e.target ) ) ) {
			tipHide();
		}
	}, true );
	$( document ).on( 'mouseenter', '[data-ecsl2-tip]', function() {
		tipShow( this );
	} ).on( 'mouseleave', '[data-ecsl2-tip]', tipHideSoon );
	$( document ).on( 'focusin', '[data-ecsl2-tip]', function() {
		if ( tipKeyboard ) {
			tipShow( this );
		}
	} ).on( 'focusout', '[data-ecsl2-tip]', tipHide );
	$( document ).on( 'click', '.ecsl2-info', function( e ) {
		e.preventDefault();
		if ( tipFor === this && $tip && ! $tip.prop( 'hidden' ) ) {
			tipHide();
		} else {
			tipShow( this );
		}
	} );
	/* Escape hides a tooltip first ( in Test this page, a second Escape closes the window ). */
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
	document.addEventListener( 'scroll', function() {
		if ( tipFor ) {
			tipHide();
		}
	}, true );

	/* A status tile goes to its section, and opens it. */
	$( document ).on( 'click', '.ecsl2-stat', function( e ) {
		var id = ( $( this ).attr( 'href' ) || '' ).replace( /^#/, '' );
		var el = id ? document.getElementById( id ) : null;
		if ( ! el ) {
			return;
		}
		e.preventDefault();
		var $open = $( el ).is( 'details' ) ? $( el ) : $( el ).closest( 'details' );
		$open.prop( 'open', true );
		$( el ).attr( 'tabindex', '-1' );
		el.focus( { preventScroll: true } );
		el.scrollIntoView( { behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth', block: 'start' } );
	} );

	function post( data ) {
		return $.ajax( {
			url: cfg.ajax,
			type: 'POST',
			dataType: 'json',
			data: $.extend( { action: 'ecv2_store_links', nonce: cfg.nonce }, data )
		} );
	}

	function message( r ) {
		return r && r.data && r.data.message ? r.data.message : ( T.error || '' );
	}

	function flash( text, isError ) {
		var $f = $( '#ecsl2_flash' );
		$f.text( text ).toggleClass( 'is-error', !! isError ).prop( 'hidden', ! text );
	}

	function busy( $btn, on ) {
		$btn.toggleClass( 'ecv2-btn-busy', on ).prop( 'disabled', on ).attr( 'aria-busy', on ? 'true' : null );
	}

	/* A fix or link button from the trace's data: its icon, a short Move label with the whole sentence as its tooltip. */
	function fixButton( fix, primary ) {
		var label = fix.to ? String( T.move_to || '%s' ).replace( '%s', fix.to ) : fix.label;
		var $b;
		if ( fix.code ) {
			$b = $( '<button type="button" class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn"></button>' )
				.toggleClass( 'ecv2-btn-primary', !! primary )
				.attr( 'data-ecsl2-fix', fix.code )
				.attr( 'data-args', JSON.stringify( fix.args || {} ) );
			$b.append( icon( ( cfg.fixic || {} )[ fix.code ] ) );
		} else if ( fix.url ) {
			$b = $( '<a class="ecv2-btn ecv2-btn-sm ecsl2-fixbtn"></a>' ).attr( 'href', fix.url ).append( icon( 'arrow' ) );
		} else {
			return $();
		}
		$b.append( $( '<span></span>' ).text( label ) );
		if ( label !== fix.label ) {
			var id = 'ecsl2_jt' + ( ++tipSeq );
			$b.attr( { 'data-ecsl2-tip': fix.label, 'aria-describedby': id } );
			return $b.add( $( '<span class="screen-reader-text"></span>' ).attr( 'id', id ).text( fix.label ) );
		}
		return $b;
	}

	function fixList( fixes ) {
		var $actions = $( '<div class="ecsl2-actions"></div>' );
		$.each( fixes || [], function( i, fix ) {
			$actions.append( fixButton( fix, 0 === i ) ).append( ' ' );
		} );
		return $actions;
	}

	/* One step of the route: its state, its name; its words on hover or focus ( and for screen readers ). */
	function stepItem( step ) {
		var $li = $( '<li class="ecsl2-step"></li>' ).addClass( 'is-' + step.state ).attr( 'data-key', step.key );
		var $node = $( '<span class="ecsl2-node" tabindex="0"></span>' ).attr( 'data-ecsl2-tip', step.text || '' );
		$node.append( stateIcon( step.state ) ).append( $( '<span class="ecsl2-node-label"></span>' ).text( step.title ) );
		$li.append( $node ).append( $( '<span class="screen-reader-text ecsl2-why-text"></span>' ).text( step.text || '' ) );
		return $li;
	}

	/* A step that needs you, under the route: what is wrong and its fixes. */
	function issueCard( step ) {
		var $c = $( '<div class="ecsl2-issue"></div>' ).addClass( 'is-' + step.state ).attr( 'data-key', step.key );
		var $body = $( '<div class="ecsl2-issue-body"></div>' );
		$body.append( $( '<b></b>' ).text( step.title ) ).append( ' ' ).append( $( '<span class="ecsl2-issue-text"></span>' ).text( step.text || '' ) );
		if ( step.fixes && step.fixes.length ) {
			$body.append( fixList( step.fixes ) );
		}
		return $c.append( stateIcon( step.state ) ).append( $body );
	}

	function needsYou( step ) {
		return 'bad' === step.state || 'warn' === step.state || ( 'info' === step.state && step.fixes && step.fixes.length );
	}

	function verdictLabel( state ) {
		return { ok: T.ok, bad: T.bad, warn: T.warn, info: T.info }[ state ] || '';
	}

	function traceList( d ) {
		var $ol = $( '<ol class="ecsl2-trace"></ol>' ).attr( 'aria-label', ( T.result || '%s' ).replace( '%s', d.path ) );
		$.each( d.steps, function( i, step ) {
			$ol.append( stepItem( step ) );
		} );
		return $ol;
	}

	function issueList( d ) {
		var $is = $( '<div class="ecsl2-issues"></div>' );
		$.each( d.steps, function( i, step ) {
			if ( needsYou( step ) ) {
				$is.append( issueCard( step ) );
			}
		} );
		return $is;
	}

	function drawTrace( d, $into ) {
		var $r = ( $into || $( '#ecsl2_result' ) ).empty();
		var $v = $( '<div class="ecsl2-verdict"></div>' ).addClass( 'is-' + d.verdict.state );
		$v.append( stateIcon( 'info' === d.verdict.state ? 'info' : d.verdict.state ) ).append( $( '<b></b>' ).text( verdictLabel( d.verdict.state ) ) ).append( ' ' ).append( $( '<span></span>' ).text( d.verdict.text ) );
		$r.append( $v );
		var $ol = traceList( d );
		$r.append( $( '<div class="ecsl2-route"></div>' ).append( $ol ) ).append( issueList( d ) );
		return $ol;
	}

	/* A step's state and words change ( the live test, the server ). */
	function setStep( $ol, key, state, text, fixes ) {
		var $li = $ol.find( 'li[data-key="' + key + '"]' );
		$li.attr( 'class', 'ecsl2-step is-' + state );
		$li.find( '.ecsl2-sic' ).replaceWith( stateIcon( state ) );
		$li.find( '.ecsl2-node' ).attr( 'data-ecsl2-tip', text );
		$li.find( '.ecsl2-why-text' ).text( text );
		var $issues = $ol.closest( '.ecsl2-route' ).next( '.ecsl2-issues' );
		$issues.children( '[data-key="' + key + '"]' ).remove();
		var step = { key: key, state: state, title: $li.find( '.ecsl2-node-label' ).text(), text: text, fixes: fixes || [] };
		if ( needsYou( step ) ) {
			$issues.append( issueCard( step ) );
		}
	}

	/* The live test fills its own step and the server's ( which only the server's answer can settle ). */
	function drawLive( $ol, l ) {
		var state = 'redirect' === l.state ? 'ok' : ( 'error' === l.state ? 'warn' : l.state );
		var text = l.text + ( l.cache && l.cache.length ? ' ' + ( T.cache || '%s' ).replace( '%s', l.cache.join( ' · ' ) ) : '' );
		setStep( $ol, 'live', state, text, l.fixes );
		var $server = $ol.find( 'li[data-key="server"]' );
		if ( $server.length && $server.hasClass( 'is-wait' ) ) {
			if ( 'error' === l.state ) {
				return;
			}
			var reached = l.wordpress || 'ok' === l.state || 'redirect' === l.state;
			setStep( $ol, 'server', reached ? 'ok' : 'bad', reached ? ( T.reached || '' ) : ( T.not_wp || '' ), [] );
		}
	}

	function runLive( $ol, url, done ) {
		$ol.append( stepItem( { key: 'live', state: 'wait', title: T.live_t || '', text: T.live || '', fixes: [] } ) );
		post( { 'do': 'live', url: url } ).done( function( l ) {
			if ( l && l.success ) {
				drawLive( $ol, l.data );
			}
		} ).always( function() {
			if ( done ) {
				done();
			}
		} );
	}

	function lines( text ) {
		var seen = {};
		return $.grep( $.map( String( text || '' ).split( /[\r\n]+/ ), $.trim ), function( line ) {
			if ( ! line || seen[ line ] ) {
				return false;
			}
			seen[ line ] = true;
			return true;
		} );
	}

	function test( text ) {
		var list = lines( text );
		if ( ! list.length ) {
			$( '#ecsl2_url' ).trigger( 'focus' );
			return;
		}
		lastTest = list.join( '\n' );
		if ( list.length > 1 ) {
			testMany( list );
			return;
		}
		var url = list[ 0 ];
		var $btn = $( '#ecsl2_test_btn' );
		busy( $btn, true );
		$( '#ecsl2_result' ).empty().append( $( '<p class="ecsl2-wait"></p>' ).append( stateIcon( 'wait' ) ).append( $( '<span></span>' ).text( T.testing || '' ) ) );
		post( { 'do': 'trace', url: url } ).done( function( r ) {
			if ( ! r || ! r.success ) {
				$( '#ecsl2_result' ).empty().append( $( '<p class="ecsl2-verdict is-bad"></p>' ).text( message( r ) ) );
				busy( $btn, false );
				return;
			}
			var $ol = drawTrace( r.data );
			if ( 'info' === r.data.verdict.state ) {
				busy( $btn, false );
				return;
			}
			runLive( $ol, r.data.url, function() {
				busy( $btn, false );
			} );
		} ).fail( function() {
			$( '#ecsl2_result' ).empty().append( $( '<p class="ecsl2-verdict is-bad"></p>' ).text( T.error || '' ) );
			busy( $btn, false );
		} );
	}

	/* Several addresses: one row each ( the result, the first fix ), its whole trace and the live test under Details. */
	function testMany( list ) {
		var $btn = $( '#ecsl2_test_btn' );
		busy( $btn, true );
		$( '#ecsl2_result' ).empty().append( $( '<p class="ecsl2-wait"></p>' ).append( stateIcon( 'wait' ) ).append( $( '<span></span>' ).text( ( T.many || '%d' ).replace( '%d', Math.min( list.length, 50 ) ) ) ) );
		post( { 'do': 'trace_many', urls: list.join( '\n' ) } ).done( function( r ) {
			var $r = $( '#ecsl2_result' ).empty();
			if ( ! r || ! r.success ) {
				$r.append( $( '<p class="ecsl2-verdict is-bad"></p>' ).text( message( r ) ) );
				return;
			}
			if ( r.data.more ) {
				$r.append( $( '<p class="ecsl2-hint"></p>' ).text( T.too_many || '' ) );
			}
			var $table = $( '<table class="ecsl2-table ecsl2-many"></table>' );
			$table.append( $( '<thead><tr><th scope="col"></th><th scope="col"></th><th scope="col"></th><th scope="col"><span class="screen-reader-text"></span></th></tr></thead>' ) );
			$table.find( 'th' ).eq( 0 ).text( T.address || '' );
			$table.find( 'th' ).eq( 1 ).text( T.outcome || '' );
			$table.find( 'th' ).eq( 2 ).text( T.fix || '' );
			var $body = $( '<tbody></tbody>' );
			$.each( r.data.rows, function( i, row ) {
				var $tr = $( '<tr></tr>' );
				if ( row.error ) {
					$tr.addClass( 'is-bad' );
					$tr.append( $( '<td class="ecsl2-mono"></td>' ).text( row.url ) );
					$tr.append( $( '<td colspan="3"></td>' ).text( row.error ) );
					$body.append( $tr );
					return;
				}
				var state = row.verdict.state;
				var first = [];
				$.each( row.steps, function( j, step ) {
					if ( ! first.length && ( 'bad' === step.state || 'warn' === step.state ) && step.fixes && step.fixes.length ) {
						first = step.fixes.slice( 0, 2 );
					}
				} );
				$tr.addClass( 'is-' + state );
				$tr.append( $( '<td class="ecsl2-mono"></td>' ).text( row.path ) );
				$tr.append( $( '<td></td>' ).append( $( '<span class="ecsl2-outcome"></span>' ).attr( 'data-ecsl2-tip', row.verdict.text ).append( stateIcon( state ) ).append( $( '<b></b>' ).text( verdictLabel( state ) ) ) ).append( $( '<span class="screen-reader-text"></span>' ).text( row.verdict.text ) ) );
				$tr.append( $( '<td></td>' ).append( fixList( first ) ) );
				var $more = $( '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-ghost ecsl2-fixbtn ecsl2-more-btn" aria-expanded="false"></button>' ).append( icon( 'chevron' ) ).append( $( '<span></span>' ).text( T.details || '' ) );
				$tr.append( $( '<td class="ecsl2-cell-actions"></td>' ).append( $more ) );
				var $detail = $( '<tr class="ecsl2-detail" hidden></tr>' ).append( $( '<td colspan="4"></td>' ) );
				$more.on( 'click', function() {
					var open = 'true' === $more.attr( 'aria-expanded' );
					$more.attr( 'aria-expanded', open ? 'false' : 'true' ).find( 'span' ).text( open ? T.details : T.hide );
					$detail.prop( 'hidden', open );
					if ( ! open && ! $detail.data( 'drawn' ) ) {
						$detail.data( 'drawn', true );
						var $ol = traceList( row );
						$detail.children( 'td' ).append( $( '<div class="ecsl2-route"></div>' ).append( $ol ) ).append( issueList( row ) );
						if ( 'info' !== state ) {
							runLive( $ol, row.url );
						}
					}
				} );
				$body.append( $tr ).append( $detail );
			} );
			$table.append( $body );
			$r.append( $( '<div class="ecsl2-tablewrap"></div>' ).append( $table ) );
		} ).fail( function() {
			$( '#ecsl2_result' ).empty().append( $( '<p class="ecsl2-verdict is-bad"></p>' ).text( T.error || '' ) );
		} ).always( function() {
			busy( $btn, false );
		} );
	}

	function drawParts( d ) {
		if ( ! d ) {
			return;
		}
		if ( d.status ) {
			$( '#ecsl2_status_wrap' ).html( d.status );
		}
		if ( 'string' === typeof d.problems ) {
			$( '#ecsl2_problems' ).html( d.problems );
		}
		if ( 'string' === typeof d.fixed ) {
			$( '#ecsl2_fixed' ).html( d.fixed );
		}
		if ( 'string' === typeof d.info ) {
			$( '#ecsl2_info' ).html( d.info );
			$( '#ecsl2_info_card' ).prop( 'hidden', '' === $.trim( d.info ) );
		}
		if ( 'string' === typeof d.not_found ) {
			$( '#ecsl2_missing' ).html( d.not_found );
			$( '#ecsl2_missing_count' ).text( d.not_found_count );
		}
		if ( 'string' === typeof d.redirects ) {
			$( '#ecsl2_redirects' ).html( d.redirects );
			$( '#ecsl2_redirects_count' ).text( d.redirects_count );
		}
		if ( 'undefined' !== typeof d.count ) {
			$( '#ecsl2_needs_count' ).text( d.count );
			tabCount( d.count, d.state );
			menuBadge( d.count, d.state );
		}
	}

	/* The Diagnostics menu item's badge ( left_nav.php ) follows what needs the store owner now. */
	function menuBadge( count, state ) {
		var $a = $( 'a[data-ecsh-links]' );
		count = parseInt( count, 10 ) || 0;
		if ( ! $a.length ) {
			return;
		}
		$a.find( '.ecsh-links-badge' ).remove();
		if ( count > 0 ) {
			$a.append( $( '<span class="ecsh-badge ecsh-links-badge" aria-hidden="true"></span>' ).addClass( 'bad' === state ? 'ecsh-danger' : 'ecsh-warn' ).text( count > 99 ? '99+' : String( count ) ) );
			$a.append( $( '<span class="screen-reader-text ecsh-links-badge"></span>' ).text( String( 1 === count ? ( T.menu_1 || '%s' ) : ( T.menu_n || '%s' ) ).replace( '%s', count ) ) );
		}
	}

	/* The Store links tab's count follows a fix. */
	function tabCount( count, state ) {
		var $c = $( '#ecsl2_tab_count' );
		if ( ! $c.length ) {
			return;
		}
		$c.attr( 'class', 'ecsl2-tab-count is-' + ( state || 'warn' ) ).prop( 'hidden', ! count );
		$c.children( '[aria-hidden]' ).text( count );
		$c.children( '.screen-reader-text' ).text( String( 1 === parseInt( count, 10 ) ? ( T.tab_1 || '%s' ) : ( T.tab_n || '%s' ) ).replace( '%s', count ) );
	}

	/* The test box: one line, Enter tests; a pasted list grows it ( Shift+Enter adds a line ). */
	function fitBox() {
		var $box = $( '#ecsl2_url' );
		var count = String( $box.val() || '' ).split( /\n/ ).length;
		$box.attr( 'rows', Math.max( 1, Math.min( 8, count ) ) );
	}

	$( document ).on( 'input', '#ecsl2_url', fitBox );

	$( document ).on( 'keydown', '#ecsl2_url', function( e ) {
		if ( 'Enter' === e.key && ! e.shiftKey && 1 === lines( $( this ).val() ).length && -1 === String( $( this ).val() ).indexOf( '\n' ) ) {
			e.preventDefault();
			$( '#ecsl2_test_form' ).trigger( 'submit' );
		}
	} );

	$( document ).on( 'submit', '#ecsl2_test_form', function( e ) {
		e.preventDefault();
		test( $( '#ecsl2_url' ).val() );
	} );

	$( document ).on( 'click', '#ecsl2 [data-ecsl2-fix]', function( e ) {
		e.preventDefault();
		var $btn = $( this );
		if ( $btn.prop( 'disabled' ) ) {
			return;
		}
		busy( $btn, true );
		flash( T.fixing || '', false );
		post( { 'do': 'fix', code: $btn.attr( 'data-ecsl2-fix' ), args: $btn.attr( 'data-args' ) || '{}' } ).done( function( r ) {
			if ( ! r || ! r.success ) {
				flash( message( r ), true );
				busy( $btn, false );
				return;
			}
			flash( r.data.message, false );
			drawParts( r.data );
			busy( $btn, false );
			if ( lastTest && $btn.closest( '#ecsl2_result' ).length ) {
				test( lastTest );
			}
		} ).fail( function() {
			flash( T.error || '', true );
			busy( $btn, false );
		} );
	} );

	/* Leave it ( the Not found list ), Remove ( a redirect ). */
	$( document ).on( 'click', '[data-ecsl2-forget], [data-ecsl2-unredirect]', function( e ) {
		e.preventDefault();
		var $btn = $( this );
		var forget = $btn.is( '[data-ecsl2-forget]' );
		busy( $btn, true );
		post( forget ? { 'do': 'forget', path: $btn.attr( 'data-ecsl2-forget' ) } : { 'do': 'unredirect', key: $btn.attr( 'data-ecsl2-unredirect' ) } ).done( function( r ) {
			if ( r && r.success ) {
				flash( r.data.message, false );
				drawParts( r.data );
			} else {
				flash( message( r ), true );
				busy( $btn, false );
			}
		} ).fail( function() {
			flash( T.error || '', true );
			busy( $btn, false );
		} );
	} );

	/* Choose…: find a product, category or brand to send the address to. */
	$( document ).on( 'click', '[data-ecsl2-choose]', function( e ) {
		e.preventDefault();
		var $btn = $( this );
		var path = $btn.attr( 'data-ecsl2-choose' );
		var $tr = $btn.closest( 'tr' );
		var $open = $tr.next( '.ecsl2-choose-row' );
		if ( $open.length ) {
			$open.remove();
			$btn.attr( 'aria-expanded', 'false' );
			return;
		}
		var id = 'ecsl2_find_' + Math.random().toString( 36 ).slice( 2, 8 );
		var $cell = $( '<td colspan="6"></td>' );
		var $label = $( '<label class="ecsl2-find-label"></label>' ).attr( 'for', id ).text( T.find || '' );
		var $input = $( '<input type="search" class="ecv2-input ecsl2-find" autocomplete="off">' ).attr( 'id', id ).attr( 'data-path', path );
		var $hint = $( '<p class="ecsl2-hint ecsl2-find-hint" role="status" aria-live="polite"></p>' ).text( T.finding || '' );
		var $items = $( '<div class="ecsl2-find-items"></div>' );
		var $cancel = $( '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-ghost"></button>' ).text( T.cancel || '' ).on( 'click', function() {
			$row.remove();
			$btn.attr( 'aria-expanded', 'false' ).trigger( 'focus' );
		} );
		$cell.append( $label, $( '<div class="ecsl2-find-line"></div>' ).append( $input, $cancel ), $hint, $items );
		var $row = $( '<tr class="ecsl2-choose-row"></tr>' ).append( $cell );
		$tr.after( $row );
		$btn.attr( 'aria-expanded', 'true' );
		$input.trigger( 'focus' );
	} );

	$( document ).on( 'input', '.ecsl2-find', function() {
		var $input = $( this );
		var q = $.trim( $input.val() );
		var $row = $input.closest( '.ecsl2-choose-row' );
		var $items = $row.find( '.ecsl2-find-items' );
		var $hint = $row.find( '.ecsl2-find-hint' );
		clearTimeout( findTimer );
		if ( q.length < 2 ) {
			$items.empty();
			$hint.text( T.finding || '' );
			return;
		}
		var seq = ++findSeq;
		findTimer = setTimeout( function() {
			post( { 'do': 'find', q: q } ).done( function( r ) {
				if ( seq !== findSeq ) {
					return;
				}
				$items.empty();
				var found = r && r.success ? r.data.items : [];
				$hint.text( found.length ? '' : ( T.none || '' ) );
				$.each( found, function( i, item ) {
					var $b = $( '<button type="button" class="ecv2-btn ecv2-btn-sm"></button>' )
						.attr( 'data-ecsl2-fix', 'redirect' )
						.attr( 'data-args', JSON.stringify( { path: $input.attr( 'data-path' ), post: item.post } ) );
					$b.append( $( '<span></span>' ).text( item.words.charAt( 0 ).toUpperCase() + item.words.slice( 1 ) ) ).append( ' ' ).append( $( '<span class="ecsl2-mono ecsl2-sub"></span>' ).text( item.path ) );
					$items.append( $b ).append( ' ' );
				} );
			} );
		}, 250 );
	} );

	$( document ).on( 'keydown', '.ecsl2-find', function( e ) {
		if ( 'Escape' === e.key ) {
			e.preventDefault();
			$( this ).closest( '.ecsl2-choose-row' ).find( '.ecv2-btn-ghost' ).trigger( 'click' );
		}
	} );

	/* Dismiss ( a problem, or one row ), Show again ( a dismissed problem ). */
	$( document ).on( 'click', '#ecsl2 [data-ecsl2-dismiss], #ecsl2 [data-ecsl2-restore]', function( e ) {
		e.preventDefault();
		var $btn = $( this );
		var restore = $btn.is( '[data-ecsl2-restore]' );
		if ( $btn.prop( 'disabled' ) ) {
			return;
		}
		busy( $btn, true );
		post( restore ? { 'do': 'restore', problem: $btn.attr( 'data-ecsl2-restore' ) } : { 'do': 'dismiss', problem: $btn.attr( 'data-ecsl2-dismiss' ), key: $btn.attr( 'data-key' ) || '' } ).done( function( r ) {
			flash( message( r ), ! ( r && r.success ) );
			if ( r && r.data ) {
				drawParts( r.data );
			}
			if ( ! r || ! r.success ) {
				busy( $btn, false );
				return;
			}
			$( '#ecsl2_needs_h' ).attr( 'tabindex', '-1' ).trigger( 'focus' );
		} ).fail( function() {
			flash( T.error || '', true );
			busy( $btn, false );
		} );
	} );

	$( document ).on( 'click', '#ecsl2_rescan', function( e ) {
		e.preventDefault();
		var $btn = $( this );
		busy( $btn, true );
		flash( T.checking || '', false );
		post( { 'do': 'scan' } ).done( function( r ) {
			if ( r && r.success ) {
				drawParts( r.data );
				flash( '', false );
			} else {
				flash( message( r ), true );
			}
		} ).fail( function() {
			flash( T.error || '', true );
		} ).always( function() {
			busy( $btn, false );
		} );
	} );

	/* ------------------------------------------------------------------ */
	/* An editor's Page address line and Test this page ( 6.0.8 polish )    */
	/* ------------------------------------------------------------------ */

	var dlgPost = 0;

	function addrLine( postId ) {
		return $( '.ecsl2-addr[data-ecsl2-addr="' + postId + '"]' );
	}

	/* A link to the editor this line is on is no use in its window. */
	function isHere( url ) {
		try {
			var there = new URL( url, window.location.href );
			var here = new URL( window.location.href );
			if ( there.pathname !== here.pathname ) {
				return false;
			}
			return $.grep( [ 'product_id', 'category_id', 'manufacturer_id', 'menulevel1_id', 'menulevel2_id', 'menulevel3_id' ], function( key ) {
				return there.searchParams.get( key ) && there.searchParams.get( key ) === here.searchParams.get( key );
			} ).length > 0;
		} catch ( err ) {
			return false;
		}
	}

	function lineMessage( $line, text, isError ) {
		$line.find( '.ecsl2-addr-msg' ).text( text || '' ).toggleClass( 'is-error', !! isError ).prop( 'hidden', ! text );
	}

	/* Run a fix for the editor's page; the line is drawn again and the editor hears what changed. */
	function editorFix( $btn, postId, done ) {
		if ( $btn.prop( 'disabled' ) ) {
			return;
		}
		busy( $btn, true );
		fixRequest( $btn, postId ).done( function( r ) {
			if ( ! r || ! r.success ) {
				busy( $btn, false );
				done( false, message( r ) );
				return;
			}
			var d = r.data;
			var $line = addrLine( postId );
			if ( d.address ) {
				var $new = $( d.address );
				$line.replaceWith( $new );
				$line = $new;
			}
			lineMessage( $line, d.message, false );
			menuBadge( d.needs ? d.needs.count : 0, d.needs ? d.needs.state : '' );
			$( document ).trigger( 'ecsl2:fixed', [ { code: d.code, post: postId, slug: d.slug, renamed: !! d.renamed, url: d.url } ] );
			done( true, d.message, d );
		} ).fail( function() {
			busy( $btn, false );
			done( false, T.error || '' );
		} );
	}

	function fixRequest( $btn, postId ) {
		return post( { 'do': 'fix', code: $btn.attr( 'data-ecsl2-fix' ), args: $btn.attr( 'data-args' ) || '{}', addr: postId } );
	}

	/* The fix on the line itself. */
	$( document ).on( 'click', '.ecsl2-addr [data-ecsl2-fix]', function( e ) {
		e.preventDefault();
		var $btn = $( this );
		var postId = parseInt( $btn.closest( '.ecsl2-addr' ).attr( 'data-ecsl2-addr' ), 10 ) || 0;
		editorFix( $btn, postId, function( ok, text ) {
			if ( ! ok ) {
				lineMessage( addrLine( postId ), text, true );
			}
		} );
	} );

	function dlgFlash( text, isError ) {
		$( '#ecsl2_dlg_flash' ).text( text || '' ).toggleClass( 'is-error', !! isError ).prop( 'hidden', ! text );
	}

	/* The test in the window: the trace, then the live test; links to this same editor are left out. */
	function dlgTest( url ) {
		var $r = $( '#ecsl2_dlg_result' );
		$( '#ecsl2_dlg_url' ).attr( 'href', url ).text( url );
		$r.empty().append( $( '<p class="ecsl2-wait"></p>' ).append( stateIcon( 'wait' ) ).append( $( '<span></span>' ).text( T.testing || '' ) ) );
		post( { 'do': 'trace', url: url } ).done( function( r ) {
			if ( ! r || ! r.success ) {
				$r.empty().append( $( '<p class="ecsl2-verdict is-bad"></p>' ).text( message( r ) ) );
				return;
			}
			$.each( r.data.steps, function( i, step ) {
				step.fixes = $.grep( step.fixes || [], function( fix ) {
					return fix.code || ! fix.url || ! isHere( fix.url );
				} );
			} );
			var $ol = drawTrace( r.data, $r );
			if ( 'info' !== r.data.verdict.state ) {
				runLive( $ol, r.data.url );
			}
		} ).fail( function() {
			$r.empty().append( $( '<p class="ecsl2-verdict is-bad"></p>' ).text( T.error || '' ) );
		} );
	}

	function dlgOpen( $line ) {
		var dlg = document.getElementById( 'ecsl2_dlg' );
		if ( ! dlg ) {
			return;
		}
		if ( dlg.parentNode !== document.body ) {
			document.body.appendChild( dlg ); /* out of the editor's containers */
			/* Focus goes back to the line's Test this page ( a fix draws the line again, so not the button that opened it ); close
			 * doesn't bubble, so it is bound here, once. */
			dlg.addEventListener( 'close', function() {
				addrLine( dlgPost ).find( '[data-ecsl2-test]' ).trigger( 'focus' );
			} );
		}
		dlgPost = parseInt( $line.attr( 'data-ecsl2-addr' ), 10 ) || 0;
		$( '#ecsl2_dlg_full' ).attr( 'href', $line.attr( 'data-full' ) || '#' );
		dlgFlash( '', false );
		if ( 'function' === typeof dlg.showModal ) {
			dlg.showModal();
		} else {
			dlg.setAttribute( 'open', '' );
		}
		dlgTest( $line.attr( 'data-url' ) || '' );
	}

	function dlgClose() {
		var dlg = document.getElementById( 'ecsl2_dlg' );
		if ( dlg && dlg.open ) {
			if ( 'function' === typeof dlg.close ) {
				dlg.close();
			} else {
				dlg.removeAttribute( 'open' );
			}
		}
	}

	$( document ).on( 'click', '.ecsl2-addr [data-ecsl2-test]', function( e ) {
		e.preventDefault();
		dlgOpen( $( this ).closest( '.ecsl2-addr' ) );
	} );

	$( document ).on( 'click', '#ecsl2_dlg [data-ecsl2-close]', function( e ) {
		e.preventDefault();
		dlgClose();
	} );

	/* A click on the backdrop closes it. */
	$( document ).on( 'click', '#ecsl2_dlg', function( e ) {
		if ( e.target === this ) {
			dlgClose();
		}
	} );

	/* A fix in the window: the editor's line follows, the test runs again on the page's address now. */
	$( document ).on( 'click', '#ecsl2_dlg [data-ecsl2-fix]', function( e ) {
		e.preventDefault();
		var $btn = $( this );
		dlgFlash( T.fixing || '', false );
		editorFix( $btn, dlgPost, function( ok, text, d ) {
			dlgFlash( text, ! ok );
			if ( ok ) {
				dlgTest( ( d && d.url ) || addrLine( dlgPost ).attr( 'data-url' ) || '' );
			}
		} );
	} );

	/* ------------------------------------------------------------------ */
	/* The products list's Page problems flag ( 6.0.8 )                     */
	/* ------------------------------------------------------------------ */

	/* The flag's tooltip says what is wrong; a click opens its panel ( the editor's line: the fixes, Test this page, Edit the product ),
	 * placed beside the flag over the list ( moved to the body, so the table never clips it ). */
	function rowPops() {
		return $( '.ecsl2-rowpop' );
	}

	function rowFlag( pop ) {
		return $( '.ecsl2-rowflag[aria-controls="' + pop.id + '"]' );
	}

	function rowPopClose( focus ) {
		rowPops().each( function() {
			if ( ! this.hidden ) {
				this.hidden = true;
				var $flag = rowFlag( this ).attr( 'aria-expanded', 'false' );
				if ( focus ) {
					$flag.trigger( 'focus' );
				}
			}
		} );
	}

	function rowPopPlace( $flag, $pop ) {
		var r = $flag[ 0 ].getBoundingClientRect();
		var w = Math.min( 400, window.innerWidth - 24 );
		$pop.css( { position: 'fixed', width: w + 'px', left: Math.max( 12, Math.min( r.left - 8, window.innerWidth - w - 12 ) ) + 'px', top: '0px' } );
		var h = $pop[ 0 ].offsetHeight;
		var top = r.bottom + 6;
		if ( top + h > window.innerHeight - 12 && r.top - h - 6 > 12 ) {
			top = r.top - h - 6;
		}
		$pop.css( 'top', Math.max( 12, top ) + 'px' );
	}

	$( document ).on( 'click', '.ecsl2-rowflag', function( e ) {
		e.preventDefault();
		e.stopPropagation();
		tipHide();
		var $flag = $( this );
		var pop = document.getElementById( String( $flag.attr( 'aria-controls' ) ) );
		if ( ! pop ) {
			return;
		}
		var opening = pop.hidden;
		rowPopClose( false );
		if ( ! opening ) {
			return;
		}
		if ( pop.parentNode !== document.body ) {
			document.body.appendChild( pop );
			$( pop ).addClass( 'ecv2-layer' );
		}
		pop.hidden = false;
		$flag.attr( 'aria-expanded', 'true' );
		rowPopPlace( $flag, $( pop ) );
		$( pop ).find( 'button, a' ).filter( ':visible' ).first().trigger( 'focus' );
	} );

	/* A click outside the panel, the flag and the Test this page window closes it. Scrolling moves it with its flag ( closed once the
	 * flag leaves the window ). */
	$( document ).on( 'click', function( e ) {
		if ( ! $( e.target ).closest( '.ecsl2-rowpop, .ecsl2-rowflag, #ecsl2_dlg, #ecsl2_tipbox' ).length ) {
			rowPopClose( false );
		}
	} );
	function rowPopFollow( e ) {
		if ( e && e.target && $( e.target ).closest( '.ecsl2-rowpop' ).length ) {
			return;
		}
		rowPops().each( function() {
			if ( this.hidden ) {
				return;
			}
			var $flag = rowFlag( this );
			var r = $flag.length ? $flag[ 0 ].getBoundingClientRect() : null;
			if ( ! r || r.bottom < 0 || r.top > window.innerHeight || ! r.width ) {
				rowPopClose( false );
				return;
			}
			rowPopPlace( $flag, $( this ) );
		} );
	}
	$( window ).on( 'resize', rowPopFollow );
	window.addEventListener( 'scroll', rowPopFollow, true );
	$( document ).on( 'keydown', function( e ) {
		if ( 'Escape' !== e.key || document.querySelector( '#ecsl2_dlg[open]' ) ) {
			return;
		}
		if ( rowPops().filter( function() { return ! this.hidden; } ).length ) {
			rowPopClose( true );
		}
	} );

	/* A product with no store page of its own: Give it its own page. */
	$( document ).on( 'click', '[data-ecsl2-makepage]', function( e ) {
		e.preventDefault();
		var $btn = $( this );
		var product = parseInt( $btn.attr( 'data-ecsl2-makepage' ), 10 ) || 0;
		var $line = $btn.closest( '.ecsl2-addr' );
		if ( $btn.prop( 'disabled' ) || ! product ) {
			return;
		}
		busy( $btn, true );
		post( { 'do': 'fix', code: 'product_page', args: JSON.stringify( { product: product } ) } ).done( function( r ) {
			busy( $btn, false );
			if ( ! r || ! r.success ) {
				lineMessage( $line, message( r ), true );
				return;
			}
			$line.removeClass( 'is-bad' ).addClass( 'is-ok' );
			$line.find( '.ecsl2-addr-chip' ).empty().append( stateIcon( 'ok' ) ).append( document.createTextNode( T.fixed || '' ) );
			$line.find( '.ecsl2-addr-top .ecsl2-info' ).remove();
			$btn.remove();
			lineMessage( $line, r.data.message, false );
			if ( r.data.needs ) {
				menuBadge( r.data.needs.count, r.data.needs.state );
			}
			$( document ).trigger( 'ecsl2:fixed', [ { code: 'product_page', product: product } ] );
		} ).fail( function() {
			busy( $btn, false );
			lineMessage( $line, T.error || '', true );
		} );
	} );

	/* A fixed page: its flag turns green ( the tooltip says so ) and the Page problems tile counts one fewer. */
	$( document ).on( 'ecsl2:fixed', function( e, d ) {
		d = d || {};
		rowPops().each( function() {
			var $pop = $( this );
			var mine = ( d.product && String( d.product ) === String( $pop.attr( 'data-product' ) ) ) || ( d.post && String( d.post ) === String( $pop.attr( 'data-post' ) ) );
			if ( ! mine ) {
				return;
			}
			var ok = 'product_page' === d.code || $pop.find( '.ecsl2-addr' ).first().hasClass( 'is-ok' );
			var $flag = rowFlag( this );
			if ( ! ok || $flag.hasClass( 'is-ok' ) ) {
				return;
			}
			$flag.removeClass( 'is-bad is-warn' ).addClass( 'is-ok' ).attr( 'data-ecsl2-tip', T.row_fixed || T.fixed || '' ).html( icon( 'check' ) );
			$( document.getElementById( String( $flag.attr( 'aria-describedby' ) ) ) ).text( T.row_fixed || T.fixed || '' );
			var $count = $( '.ecv2-stat-card[data-filter="page_problems"] .ecv2-stat-value' ).first();
			var left = parseInt( $count.text(), 10 );
			if ( left > 0 ) {
				$count.text( String( left - 1 ) );
			}
		} );
	} );

	$( function() {
		if ( cfg.test ) {
			$( '#ecsl2_url' ).val( cfg.test );
			fitBox();
			test( cfg.test );
		}
	} );
} )( jQuery );
