/* WP EasyCart Admin — Store setup ( 6.0.7 ): Worth a look ( Not now, Bring back ) and Recent changes ( Undo ), on the Settings
   home and every setup page. A setup page's own script adds its questions and preview.

   Saves redraw in place ( Matt: "changes should save dynamically, not with a page reload" ): after a save, window.ecsu.saved()
   says what was done and asks ecv2_setup_parts for the parts a change can alter ( the summary, Worth a look, the questions, the
   preview, Recent changes; on the Settings home the overview and Grow ), then swaps each into place. What was typed and not saved
   stays, focus goes back to the control that was used ( or its step ), and 'ecsu:redrawn' tells the page's scripts. Fine-tune keeps
   its rows unless the area now shows others ( settings-page-v2.js reads them again on 'ecst:rows' ). If the redraw fails, the page
   reloads as before and says what was saved once it is back. */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', area: '', i18n: {} };
	var T = V.i18n || {};

	/* The same words said again within a moment are said once ( quick changes each answer Saved. ). */
	var lastToast = { msg: '', at: 0 };
	function toast( msg, kind ) {
		if ( ! msg ) { return; }
		if ( msg === lastToast.msg && Date.now() - lastToast.at < 2500 ) { lastToast.at = Date.now(); return; }
		lastToast = { msg: msg, at: Date.now() };
		if ( typeof window.ecv2_toast === 'function' ) {
			if ( ! document.getElementById( 'ecv2-toast-container' ) ) { $( '<div id="ecv2-toast-container" role="status" aria-live="polite"></div>' ).appendTo( 'body' ); }
			return window.ecv2_toast( msg, kind || 'success' );
		}
		window.console && window.console.log( msg );
	}

	function post( action, data ) {
		return $.post( V.ajax, $.extend( { action: action, nonce: V.nonce }, data ) ).then( function( r ) {
			if ( r && r.success ) { return r.data || {}; }
			return $.Deferred().reject( ( r && r.data && r.data.message ) ? r.data.message : ( T.failed || 'Request failed.' ) ).promise();
		}, function() {
			return $.Deferred().reject( T.failed || 'Request failed.' ).promise();
		} );
	}

	/* What was saved, said once a reloaded page is back ( the fallback when a redraw fails ). */
	$( function() {
		var said = '';
		try { said = window.sessionStorage.getItem( 'ecsu_toast' ) || ''; window.sessionStorage.removeItem( 'ecsu_toast' ); } catch ( e ) { said = ''; }
		if ( said ) { toast( said ); }
	} );

	function busy( $btn, on ) {
		if ( on ) {
			$btn.data( 'ecsuText', $btn.text() ).prop( 'disabled', true ).attr( 'aria-busy', 'true' ).text( T.working || 'Working…' );
		} else {
			$btn.prop( 'disabled', false ).removeAttr( 'aria-busy' ).text( $btn.data( 'ecsuText' ) || $btn.text() );
		}
	}

	/* ---- Redraw in place ---- */

	function cssEscape( s ) {
		s = String( s );
		return ( window.CSS && window.CSS.escape ) ? window.CSS.escape( s ) : s.replace( /["\\\]\[#.:]/g, '\\$&' );
	}

	/* A way to find a control again once its part is drawn anew: its id, else its tag and the attributes that name it. */
	var KEY_ATTRS = [ 'data-ecsu-ship', 'data-ecsu-ship-form', 'data-ecsu-tax', 'data-ecsu-pay', 'data-ecsu-chk', 'data-ecsu-mail', 'data-ecsu-mail-pv', 'data-ecsu-notnow', 'data-ecsu-restore', 'data-ecsu-grow', 'data-ecpay-open', 'data-gateway', 'data-key', 'data-value', 'data-way', 'data-id', 'name' ];
	function keyOf( el ) {
		if ( ! el || el === document.body || ! el.tagName ) { return null; }
		var $el = $( el ), key = { sel: '', step: '' };
		var $step = $el.closest( '.ecsu-step[id], .ecsu-card[id], section[id]' );
		key.step = $step.length ? $step.attr( 'id' ) : '';
		if ( el.id ) { key.sel = '#' + cssEscape( el.id ); return key; }
		var sel = el.tagName.toLowerCase(), named = false;
		KEY_ATTRS.forEach( function( a ) {
			var v = el.getAttribute( a );
			if ( null !== v ) { sel += '[' + a + '="' + String( v ).replace( /\\/g, '\\\\' ).replace( /"/g, '\\"' ) + '"]'; named = true; }
		} );
		key.sel = named ? sel : '';
		return key;
	}
	function focusable( $el ) {
		return $el.length && $el.is( ':visible' ) && ! $el.prop( 'disabled' );
	}
	function restoreFocus( key, fallback ) {
		var $to = $();
		if ( key && key.sel ) { try { $to = $( key.sel ).first(); } catch ( e ) { $to = $(); } }
		if ( ! focusable( $to ) && key && key.step ) {
			var $step = $( '#' + cssEscape( key.step ) );
			$to = $step.find( 'button, a[href], input, select, textarea, summary' ).filter( ':visible:not(:disabled)' ).first();
			if ( ! $to.length && $step.length ) { $to = $step.find( '.ecsu-step-title, h2' ).first().attr( 'tabindex', '-1' ); }
		}
		if ( ! focusable( $to ) && ! ( $to.length && $to.attr( 'tabindex' ) === '-1' ) ) {
			$to = $( fallback || ( $( '#ecsu_summary' ).length ? '#ecsu_summary' : '#ecsu_overview_title' ) ).first();
			if ( $to.length && ! $to.is( 'a[href], button, input, select, textarea, summary, [tabindex]' ) ) { $to.attr( 'tabindex', '-1' ); }
		}
		if ( $to.length ) { try { $to[ 0 ].focus( { preventScroll: true } ); } catch ( e ) { $to.trigger( 'focus' ); } }
	}

	/* Text typed and not saved stays: a field the server drew with the same value as before keeps what is in it now. */
	function typedIn( $box ) {
		var kept = {};
		$box.find( 'input, textarea, select' ).each( function() {
			if ( ! this.id || 'hidden' === this.type || 'button' === this.type || 'submit' === this.type ) { return; }
			if ( 'checkbox' === this.type || 'radio' === this.type ) {
				if ( this.checked !== this.defaultChecked ) { kept[ this.id ] = { check: true, now: this.checked, was: this.defaultChecked }; }
				return;
			}
			if ( 'SELECT' === this.tagName ) {
				var def = $( this ).find( 'option' ).filter( function() { return this.defaultSelected; } ).val();
				if ( undefined === def ) { def = $( this ).find( 'option' ).first().val(); }
				if ( String( $( this ).val() ) !== String( def ) ) { kept[ this.id ] = { now: $( this ).val(), was: def, select: true }; }
				return;
			}
			if ( this.value !== this.defaultValue ) { kept[ this.id ] = { now: this.value, was: this.defaultValue }; }
		} );
		return kept;
	}
	function typedBack( kept ) {
		$.each( kept, function( id, k ) {
			var el = document.getElementById( id );
			if ( ! el ) { return; }
			if ( k.check ) { if ( el.defaultChecked === k.was ) { el.checked = k.now; } return; }
			if ( k.select ) {
				var def = $( el ).find( 'option' ).filter( function() { return this.defaultSelected; } ).val();
				if ( undefined === def ) { def = $( el ).find( 'option' ).first().val(); }
				if ( String( def ) === String( k.was ) && $( el ).find( 'option[value="' + String( k.now ).replace( /"/g, '\\"' ) + '"]' ).length ) { $( el ).val( k.now ); }
				return;
			}
			if ( el.defaultValue === k.was ) { el.value = k.now; }
		} );
	}

	/* Fine-tune: the rows go into the settings engine's own box, which keeps its listeners. */
	function applyFine( html ) {
		var $fine = $( '#ecsu_fine' );
		if ( ! $fine.length ) { return; }
		var $new = $( $.parseHTML( String( html || '' ) ) ).filter( '#ecsu_fine' );
		if ( ! $new.length ) { $fine.prop( 'hidden', true ); return; }
		$fine.attr( 'data-keys', $new.attr( 'data-keys' ) || '' ).prop( 'hidden', !! $new.prop( 'hidden' ) );
		var $box = $fine.find( '.ecst-embed' );
		var $body = $box.children( '.ecst-embed-body' ), $newBody = $new.find( '.ecst-embed-body' ).first();
		if ( $body.length && $newBody.length ) {
			/* 6.0.7: groups and rows together; a box opened by hand stays open, one closed by hand stays closed. */
			var opened = {};
			$body.find( 'details.ecst-embed-group' ).each( function() { opened[ this.id ] = this.open; } );
			$fine.toggleClass( 'has-groups', $new.hasClass( 'has-groups' ) );
			$fine.children( '.ecsu-section-head' ).remove();
			$fine.prepend( $new.children( '.ecsu-section-head' ) );
			$body.html( $newBody.html() || '' );
			$body.find( 'details.ecst-embed-group' ).each( function() { if ( undefined !== opened[ this.id ] ) { this.open = opened[ this.id ]; } } );
			$( document ).trigger( 'ecst:rows', [ $box ] );
			return;
		}
		$box.find( '.ecst-rows' ).html( $new.find( '.ecst-rows' ).html() || '' );
		$box.children( 'p.ecst-desc' ).remove();
		var $note = $new.find( '.ecst-embed' ).children( 'p.ecst-desc' );
		if ( $note.length ) { $box.find( '.ecst-rows' ).before( $note ); }
		$( document ).trigger( 'ecst:rows', [ $box ] );
	}

	function swap( sel, html, outer ) {
		var $old = $( sel );
		if ( ! $old.length || 'string' !== typeof html ) { return; }
		$old.find( 'dialog[open]' ).each( function() { try { this.close(); } catch ( e ) { /* not a dialog */ } } );
		if ( outer ) {
			var $new = $( $.parseHTML( html, document, true ) ).filter( function() { return 1 === this.nodeType; } );
			if ( $new.length ) { $old.replaceWith( $new ); } else { $old.remove(); }
		} else {
			$old.html( html );
		}
	}

	function apply( parts, opts ) {
		opts = opts || {};
		parts = $.extend( {}, parts );
		( opts.skip || [] ).forEach( function( k ) { delete parts[ k ]; } );
		var key = keyOf( opts.focus || document.activeElement );
		var kept = typedIn( $( '#ecsu_main, #ecsu_preview' ) );
		if ( undefined !== parts.summary ) { swap( '#ecsu_summary', parts.summary, true ); }
		if ( undefined !== parts.overview ) { swap( '#ecsu_overview', parts.overview, true ); }
		if ( undefined !== parts.worth ) { swap( '#ecsu_worth_wrap', parts.worth ); }
		if ( undefined !== parts.grow ) {
			if ( $( '#ecsu_grow' ).length ) { swap( '#ecsu_grow', parts.grow, true ); } else if ( parts.grow ) { $( '#ecsu_worth_wrap' ).after( parts.grow ); }
		}
		if ( undefined !== parts.main ) { swap( '#ecsu_main', parts.main ); }
		if ( undefined !== parts.preview ) {
			swap( '#ecsu_preview', parts.preview );
			$( '#ecsu_preview' ).prop( 'hidden', '' === parts.preview );
			$( '#ecsu_layout' ).toggleClass( 'has-preview', '' !== parts.preview );
		}
		if ( undefined !== parts.fine ) { applyFine( parts.fine ); }
		if ( undefined !== parts.history ) { swap( '#ecsu_history_body', parts.history ); }
		typedBack( kept );
		$( document ).trigger( 'ecsu:redrawn', [ parts ] );
		if ( false !== opts.restoreFocus ) { restoreFocus( key, opts.fallback ); }
	}

	/* ---- Quick clicks ( Matt: toggling a few things on or off quickly glitched ) ----
	   Every save is counted while it runs ( each admin-ajax POST but the redraw itself and calls that only read ). A redraw waits
	   until no save is running and a moment has passed, so several quick changes are drawn once, from what the server holds after
	   all of them; an answer to a redraw asked before a newer save began is not drawn ( the server rendered it without that save )
	   and is asked again. Nothing is drawn while a pointer or the space bar is down, so a click never lands on a control that was
	   just replaced. Saves of one control go one after another, the newest waiting choice replacing older ones: line(). */
	var running = 0, started = 0, pressed = false, pressedAt = 0;
	var READS = /^(heartbeat|ecv2_setup_parts|ecv2_search_|ecv2_deferred_check|ecv2_tracking_|ecv2_tax_setup_preview|wp-remove-post-lock)/;
	function actionOf( settings ) {
		var data = settings && settings.data, m;
		if ( 'string' === typeof data ) {
			m = /(?:^|&)action=([^&]*)/.exec( data );
			return m ? decodeURIComponent( m[ 1 ].replace( /\+/g, ' ' ) ) : '';
		}
		if ( window.FormData && data instanceof window.FormData ) { return String( data.get( 'action' ) || '' ); }
		return ( data && 'object' === typeof data ) ? String( data.action || '' ) : '';
	}
	function isSave( settings ) {
		if ( ! settings || 'GET' === String( settings.type || settings.method || 'GET' ).toUpperCase() ) { return false; }
		if ( String( settings.url || '' ).indexOf( 'admin-ajax.php' ) < 0 ) { return false; }
		var action = actionOf( settings );
		return '' !== action && ! READS.test( action );
	}
	$( document ).on( 'ajaxSend', function( e, xhr, settings ) {
		if ( ! isSave( settings ) ) { return; }
		xhr.ecsuSave = true;
		running++;
		started++;
	} ).on( 'ajaxComplete', function( e, xhr ) {
		if ( ! xhr || ! xhr.ecsuSave ) { return; }
		xhr.ecsuSave = false;
		running = Math.max( 0, running - 1 );
		later();
	} );
	function press() { pressed = true; pressedAt = Date.now(); }
	function release() {
		if ( ! pressed ) { return; }
		pressed = false;
		/* After the click this release makes: it may start a save, which the redraw then waits for. */
		setTimeout( function() { drawHeld(); later(); }, 30 );
	}
	document.addEventListener( 'pointerdown', press, true );
	document.addEventListener( 'pointerup', release, true );
	document.addEventListener( 'pointercancel', release, true );
	document.addEventListener( 'keydown', function( e ) { if ( ' ' === e.key && ! e.repeat ) { press(); } }, true );
	document.addEventListener( 'keyup', function( e ) { if ( ' ' === e.key ) { release(); } }, true );
	window.addEventListener( 'blur', release );
	function isPressed() {
		if ( pressed && Date.now() - pressedAt > 4000 ) { pressed = false; } /* a release the page never heard */
		return pressed;
	}

	/* One control's saves, one after another: request() runs at once when nothing of that control is saving, else it waits and
	   replaces whatever waited before it ( that one resolves with { replaced: true } and should do nothing ). */
	var lines = {};
	function lineRun( l, request ) {
		var p;
		l.busy = true;
		try { p = request(); } catch ( err ) { p = $.Deferred().reject( String( err ) ).promise(); }
		if ( ! p || 'function' !== typeof p.always ) { p = $.Deferred().resolve( p ).promise(); }
		p.always( function() {
			var next = l.next;
			l.busy = false;
			l.next = null;
			if ( next ) { lineRun( l, next.request ).then( next.dfd.resolve, next.dfd.reject ); }
		} );
		return p;
	}
	function line( id, request ) {
		var l = lines[ id ] || ( lines[ id ] = { busy: false, next: null } );
		if ( ! l.busy ) { return lineRun( l, request ); }
		if ( l.next ) { l.next.dfd.resolve( { replaced: true } ); }
		var dfd = $.Deferred();
		l.next = { request: request, dfd: dfd };
		return dfd.promise();
	}
	/* Whether a newer save of this control is on its way, asked from a settled save's own answer ( then a refused save leaves the
	   control alone: the newer one decides ). The line has already started the next one by then, so busy counts too. */
	function waiting( id ) {
		return !! ( lines[ id ] && ( lines[ id ].busy || lines[ id ].next ) );
	}

	/* A choice button pressed at once: its group's buttons let go and it shows chosen ( radios too ); returns what puts them back. */
	var GROUP = '[role="group"], [role="radiogroup"], .ecsd2-seg, .ecsu-pills';
	function pick( $btn ) {
		var $group = $btn.closest( GROUP );
		var $all = $group.length ? $group.find( 'button' ).filter( function() { return $( this ).closest( GROUP )[ 0 ] === $group[ 0 ]; } ) : $btn;
		var before = $all.map( function() {
			return { el: this, pressed: this.getAttribute( 'aria-pressed' ), checked: this.getAttribute( 'aria-checked' ), on: $( this ).hasClass( 'is-on' ) };
		} ).get();
		$all.each( function() {
			var $b = $( this ), me = this === $btn[ 0 ];
			if ( null !== this.getAttribute( 'aria-pressed' ) ) { $b.attr( 'aria-pressed', me ? 'true' : 'false' ); }
			if ( null !== this.getAttribute( 'aria-checked' ) ) { $b.attr( 'aria-checked', me ? 'true' : 'false' ).attr( 'tabindex', me ? '0' : '-1' ); }
			$b.toggleClass( 'is-on', me );
		} );
		return function() {
			before.forEach( function( b ) {
				var $b = $( b.el );
				if ( null !== b.pressed ) { $b.attr( 'aria-pressed', b.pressed ); }
				if ( null !== b.checked ) { $b.attr( 'aria-checked', b.checked ).attr( 'tabindex', 'true' === b.checked ? '0' : '-1' ); }
				$b.toggleClass( 'is-on', b.on );
			} );
		};
	}

	/* A quick control's save ( a switch, a chip, a choice button ): in line with the control's other saves; Saved. and the redraw
	   once it lands; undo() when it is refused and no newer choice of that control follows. */
	function quick( $el, id, request, undo, opts ) {
		$el.attr( 'aria-busy', 'true' );
		return line( id, request ).then( function( d ) {
			if ( d && d.replaced ) { return d; }
			if ( d && d.warning ) { setTimeout( function() { toast( d.warning, 'error' ); }, 400 ); }
			saved( d, $el, opts );
			return d;
		}, function( msg ) {
			$el.removeAttr( 'aria-busy' );
			if ( undo && ! waiting( id ) ) { undo(); }
			toast( msg, 'error' );
			return $.Deferred().reject( msg ).promise();
		} );
	}
	/* A switch flipped: drawn at once, saved in line; a refusal flips it back. */
	function flip( $in, id, request ) {
		var on = $in.is( ':checked' );
		$in.closest( '.ecst-toggle' ).toggleClass( 'is-on', on );
		return quick( $in, id, request, function() {
			$in.prop( 'checked', ! on ).closest( '.ecst-toggle' ).toggleClass( 'is-on', ! on );
		} );
	}

	/* Redraws asked close together are one redraw; its options are the newest ( a skip only when every request asked it ). */
	var want = null, wantSince = 0, waiters = [], timer = null, asking = false, held = null;
	function merge( a, b ) {
		var m = $.extend( {}, a, b );
		if ( a.skip && b.skip ) { m.skip = a.skip.filter( function( k ) { return b.skip.indexOf( k ) > -1; } ); } else { delete m.skip; }
		return m;
	}
	function later( wait ) {
		if ( ! want ) { return; }
		clearTimeout( timer );
		timer = setTimeout( ask, undefined === wait ? 160 : wait );
	}
	function ask() {
		timer = null;
		if ( ! want || asking || held ) { return; }
		var overdue = Date.now() - wantSince > 20000; /* a save that never says it ended doesn't hold the page for ever */
		if ( ( running > 0 && ! overdue ) || isPressed() ) { later( 400 ); return; }
		var opts = want, mine = waiters, at = started;
		want = null;
		waiters = [];
		asking = true;
		var $root = $( '#ecsu, #ecsu_home' ).attr( 'aria-busy', 'true' );
		var data = { area: V.area || '', history: JSON.stringify( $( '#ecsu_history' ).data( 'args' ) || {} ) };
		if ( $( '#ecsu_fine' ).length ) { data.fine = String( $( '#ecsu_fine' ).attr( 'data-keys' ) || '' ); }
		post( 'ecv2_setup_parts', data ).then( function( d ) {
			asking = false;
			held = { d: d, opts: opts, mine: mine, at: at };
			drawHeld();
		}, function( msg ) {
			asking = false;
			if ( ! want ) { $root.removeAttr( 'aria-busy' ); }
			mine.forEach( function( w ) { w.reject( msg ); } );
			later();
		} );
	}
	function drawHeld() {
		if ( ! held ) { return; }
		var h = held;
		if ( started !== h.at ) {
			/* A save began after this was asked: ask again once it ends. */
			held = null;
			if ( ! want ) { wantSince = Date.now(); }
			want = want ? merge( h.opts, want ) : h.opts;
			waiters = h.mine.concat( waiters );
			later();
			return;
		}
		if ( isPressed() ) { return; } /* drawn on release */
		held = null;
		var opts = want ? merge( h.opts, want ) : h.opts, mine = h.mine.concat( waiters );
		/* Focus goes back to the control used last, which is the one holding it now when several were used. */
		var active = document.activeElement;
		if ( active && active !== document.body && $( active ).closest( '#ecsu, #ecsu_home' ).length ) { opts.focus = active; }
		want = null;
		waiters = [];
		$( '#ecsu, #ecsu_home' ).removeAttr( 'aria-busy' );
		apply( h.d.parts || {}, opts );
		mine.forEach( function( w ) { w.resolve( h.d ); } );
	}
	function refresh( opts ) {
		opts = $.extend( {}, opts || {} );
		if ( ! want ) { wantSince = Date.now(); }
		want = want ? merge( want, opts ) : opts;
		var dfd = $.Deferred();
		waiters.push( dfd );
		later();
		return dfd.promise();
	}

	/* After a save: say it, then redraw ( a failed redraw reloads the page, which says it once it is back ). */
	function saved( d, $el, opts ) {
		d = d || {};
		opts = $.extend( { focus: $el && $el.length ? $el[ 0 ] : null }, opts || {} );
		var msg = d.message || T.saved || 'Saved.';
		toast( msg );
		return refresh( opts ).then( function( r ) {
			if ( $el && $el.length && document.body.contains( $el[ 0 ] ) ) { $el.prop( 'disabled', false ).removeAttr( 'aria-busy' ); }
			return r;
		}, function() {
			try { window.sessionStorage.setItem( 'ecsu_toast', msg ); } catch ( e ) { /* private mode */ }
			window.location.reload();
		} );
	}

	/* ---- Searchable choices ( Matt: a list of 170 currencies or 250 countries should be searchable ) ----
	   A select marked data-ecsu-combo becomes a button that opens a search box over its options. The select stays in the page and
	   keeps the value: a pick sets it and fires its change, so the page's own handler saves as before. Options may carry data-mark
	   ( a short tile: a symbol or a code ), data-sub ( shown beside the name ) and data-words ( more words to find it by ); optgroups
	   head their options ( Suggested first ). Without the script the select works as it is. */
	var comboSeq = 0;
	function fold( s ) {
		s = String( s || '' ).toLowerCase();
		return s.normalize ? s.normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ) : s;
	}
	function comboItems( sel ) {
		var items = [];
		$( sel ).find( 'option' ).each( function( i ) {
			if ( '' === this.value ) { return; }
			var $o = $( this ), group = $o.parent( 'optgroup' );
			items.push( {
				value: this.value,
				label: $.trim( String( $o.attr( 'data-label' ) || $o.text() ) ),
				sub: String( $o.attr( 'data-sub' ) || '' ),
				mark: String( $o.attr( 'data-mark' ) || '' ),
				group: group.length ? String( group.attr( 'label' ) || '' ) : '',
				hay: fold( [ $o.attr( 'data-label' ) || $o.text(), $o.attr( 'data-sub' ), $o.attr( 'data-mark' ), $o.attr( 'data-words' ) ].join( ' ' ) ),
				order: i
			} );
		} );
		return items;
	}
	function comboRank( item, q ) {
		if ( '' === q ) { return 0; }
		var label = fold( item.label ), sub = fold( item.sub );
		if ( sub === q || label === q ) { return 0; }
		if ( 0 === label.indexOf( q ) || 0 === sub.indexOf( q ) ) { return 1; }
		if ( ( ' ' + label ).indexOf( ' ' + q ) >= 0 ) { return 2; }
		/* every word typed starts a word of the option ( "yen" finds the Japanese yen, not Jan Mayen's krone ); a symbol matches anywhere */
		var all = true;
		q.split( /\s+/ ).forEach( function( w ) {
			if ( ! w || ! all ) { return; }
			all = /[a-z0-9]/.test( w ) ? new RegExp( '(^|[^a-z0-9])' + w.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) ).test( item.hay ) : item.hay.indexOf( w ) >= 0;
		} );
		return all ? 3 : -1;
	}
	function comboRow( item, id, chosen ) {
		var $li = $( '<li role="option" class="ecsu-combo-opt"></li>' ).attr( { id: id, 'aria-selected': chosen ? 'true' : 'false', 'data-value': item.value } );
		if ( item.mark ) { $( '<span class="ecsu-combo-mark" aria-hidden="true"></span>' ).text( item.mark ).appendTo( $li ); }
		var $t = $( '<span class="ecsu-combo-text"></span>' ).appendTo( $li );
		$( '<span class="ecsu-combo-name"></span>' ).text( item.label ).appendTo( $t );
		if ( item.sub ) { $( '<span class="ecsu-combo-sub"></span>' ).text( item.sub ).appendTo( $t ); }
		if ( chosen ) { $( '<span class="ecsu-combo-tick" aria-hidden="true">✓</span>' ).appendTo( $li ); }
		return $li;
	}
	function comboActive( c, $opt, center ) {
		c.$list.find( '.is-active' ).removeClass( 'is-active' );
		if ( ! $opt || ! $opt.length ) { c.$q.removeAttr( 'aria-activedescendant' ); return; }
		$opt.addClass( 'is-active' );
		c.$q.attr( 'aria-activedescendant', $opt.attr( 'id' ) );
		var list = c.$list[ 0 ], el = $opt[ 0 ];
		if ( center ) {
			list.scrollTop = Math.max( 0, el.offsetTop - list.clientHeight / 2 + el.offsetHeight / 2 );
		} else if ( el.offsetTop < list.scrollTop ) {
			list.scrollTop = el.offsetTop;
		} else if ( el.offsetTop + el.offsetHeight > list.scrollTop + list.clientHeight ) {
			list.scrollTop = el.offsetTop + el.offsetHeight - list.clientHeight;
		}
	}
	function comboFill( c ) {
		var typed = $.trim( c.$q.val() ), q = fold( typed ), now = String( $( c.sel ).val() ), $list = c.$list.empty(), n = 0, rows = [], group = null;
		c.items.forEach( function( item ) {
			var r = comboRank( item, q );
			if ( r >= 0 ) { rows.push( { item: item, rank: r } ); }
		} );
		if ( '' !== q ) { rows.sort( function( a, b ) { return a.rank - b.rank || a.item.order - b.item.order; } ); }
		rows.forEach( function( row ) {
			if ( '' === q && row.item.group !== group ) {
				group = row.item.group;
				if ( group ) { $( '<li role="presentation" class="ecsu-combo-group"></li>' ).text( group ).appendTo( $list ); }
			}
			comboRow( row.item, c.id + '_o' + ( n++ ), row.item.value === now ).appendTo( $list );
		} );
		var none = String( c.empty ).replace( '%s', typed );
		if ( ! n ) { $( '<li role="presentation" class="ecsu-combo-none"></li>' ).text( none ).appendTo( $list ); }
		c.$count.text( n ? '' : none );
		var $now = $list.find( '[aria-selected="true"]' ).first();
		comboActive( c, ( '' === q && $now.length ) ? $now : $list.find( '.ecsu-combo-opt' ).first(), '' === q );
	}
	function comboClose( c, focusBtn ) {
		c.$wrap.removeClass( 'is-open' );
		c.$btn.attr( 'aria-expanded', 'false' );
		c.$q.attr( 'aria-expanded', 'false' );
		c.$pop.prop( 'hidden', true );
		if ( focusBtn ) { c.$btn.trigger( 'focus' ); }
	}
	function comboOpen( c, typed ) {
		$( '.ecsu-combo.is-open' ).not( c.$wrap ).each( function() { var o = $( this ).data( 'ecsuCombo' ); if ( o ) { comboClose( o, false ); } } );
		c.items = comboItems( c.sel );
		c.$wrap.addClass( 'is-open' );
		c.$btn.attr( 'aria-expanded', 'true' );
		c.$pop.prop( 'hidden', false );
		c.$q.attr( 'aria-expanded', 'true' ).val( typed || '' );
		comboFill( c );
		c.$q.trigger( 'focus' );
	}
	function comboShow( c ) {
		var $o = $( c.sel ).find( 'option:selected' );
		c.$btn.find( '.ecsu-combo-mark' ).text( String( $o.attr( 'data-mark' ) || '' ) ).prop( 'hidden', ! $o.attr( 'data-mark' ) );
		c.$btn.find( '.ecsu-combo-name' ).text( $.trim( String( $o.attr( 'data-label' ) || $o.text() ) ) );
		c.$btn.find( '.ecsu-combo-sub' ).text( String( $o.attr( 'data-sub' ) || '' ) );
	}
	function comboPick( c, value ) {
		var $sel = $( c.sel );
		comboClose( c, true );
		if ( String( $sel.val() ) === String( value ) ) { return; }
		$sel.val( value );
		comboShow( c );
		$sel.trigger( 'change' );
	}
	function combo( root ) {
		$( root || document ).find( 'select[data-ecsu-combo]' ).each( function() {
			if ( $( this ).data( 'ecsuComboDone' ) ) { return; }
			$( this ).data( 'ecsuComboDone', true );
			var sel = this, id = 'ecsu_combo_' + ( ++comboSeq ), labelled = String( $( sel ).attr( 'aria-labelledby' ) || '' );
			var words = String( $( sel ).attr( 'data-ecsu-combo' ) || T.combo_search || 'Search…' );
			var c = { sel: sel, id: id, empty: String( $( sel ).attr( 'data-ecsu-combo-empty' ) || T.combo_none || 'Nothing matches “%s”.' ) };
			c.$wrap = $( '<div class="ecsu-combo"></div>' ).insertBefore( sel );
			c.$btn = $( '<button type="button" class="ecsu-combo-btn" aria-haspopup="listbox" aria-expanded="false"></button>' ).attr( { id: ( sel.id ? sel.id + '_btn' : id + '_btn' ), 'aria-labelledby': ( labelled ? labelled + ' ' : '' ) + ( sel.id ? sel.id + '_btn' : id + '_btn' ) } ).appendTo( c.$wrap );
			c.$btn.append( '<span class="ecsu-combo-mark" aria-hidden="true"></span><span class="ecsu-combo-text"><span class="ecsu-combo-name"></span><span class="ecsu-combo-sub"></span></span><span class="ecsu-combo-chev" aria-hidden="true"></span>' );
			c.$pop = $( '<div class="ecsu-combo-pop" hidden></div>' ).appendTo( c.$wrap );
			c.$q = $( '<input type="text" class="ecsu-combo-q" role="combobox" aria-autocomplete="list" aria-expanded="false" autocomplete="off" spellcheck="false" />' ).attr( {
				id: ( sel.id ? sel.id + '_q' : id + '_q' ),
				'aria-controls': id + '_list',
				placeholder: words,
				'aria-label': words,
				'data-lpignore': 'true',
				'data-1p-ignore': 'true',
				'data-bwignore': 'true',
				'data-form-type': 'other'
			} ).appendTo( $( '<div class="ecsu-combo-search"></div>' ).appendTo( c.$pop ) );
			c.$list = $( '<ul class="ecsu-combo-list" role="listbox"></ul>' ).attr( { id: id + '_list', 'aria-labelledby': labelled || c.$btn.attr( 'id' ) } ).appendTo( c.$pop );
			c.$count = $( '<span class="screen-reader-text" role="status" aria-live="polite"></span>' ).appendTo( c.$pop );
			$( sel ).addClass( 'ecsu-combo-src' ).attr( { tabindex: '-1', 'aria-hidden': 'true' } ).appendTo( c.$wrap );
			c.$wrap.data( 'ecsuCombo', c );
			comboShow( c );

			c.$btn.on( 'click', function() { if ( c.$wrap.hasClass( 'is-open' ) ) { comboClose( c, true ); } else { comboOpen( c, '' ); } } );
			c.$btn.on( 'keydown', function( e ) {
				if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) { e.preventDefault(); comboOpen( c, '' ); return; }
				if ( 1 === String( e.key ).length && ' ' !== e.key && ! e.ctrlKey && ! e.metaKey && ! e.altKey ) { e.preventDefault(); comboOpen( c, e.key ); }
			} );
			c.$q.on( 'input', function() { comboFill( c ); } );
			c.$q.on( 'keydown', function( e ) {
				var $opts = c.$list.find( '.ecsu-combo-opt' ), $on = $opts.filter( '.is-active' ), i = $opts.index( $on );
				if ( 'ArrowDown' === e.key ) { e.preventDefault(); comboActive( c, $opts.eq( Math.min( $opts.length - 1, i + 1 ) ) ); }
				else if ( 'ArrowUp' === e.key ) { e.preventDefault(); comboActive( c, $opts.eq( Math.max( 0, i - 1 ) ) ); }
				else if ( 'PageDown' === e.key ) { e.preventDefault(); comboActive( c, $opts.eq( Math.min( $opts.length - 1, i + 8 ) ) ); }
				else if ( 'PageUp' === e.key ) { e.preventDefault(); comboActive( c, $opts.eq( Math.max( 0, i - 8 ) ) ); }
				else if ( 'Enter' === e.key ) { e.preventDefault(); if ( $on.length ) { comboPick( c, $on.attr( 'data-value' ) ); } }
				else if ( 'Escape' === e.key ) { e.preventDefault(); e.stopPropagation(); comboClose( c, true ); }
				else if ( 'Tab' === e.key ) { comboClose( c, false ); }
			} );
			c.$list.on( 'mousedown', function( e ) { e.preventDefault(); } );
			c.$list.on( 'click', '.ecsu-combo-opt', function() { comboPick( c, $( this ).attr( 'data-value' ) ); } );
			c.$list.on( 'mousemove', '.ecsu-combo-opt', function() { if ( ! $( this ).hasClass( 'is-active' ) ) { comboActive( c, $( this ) ); } } );
		} );
	}
	$( document ).on( 'mousedown focusin', function( e ) {
		$( '.ecsu-combo.is-open' ).each( function() {
			if ( this !== e.target && ! $.contains( this, e.target ) ) { var c = $( this ).data( 'ecsuCombo' ); if ( c ) { comboClose( c, false ); } }
		} );
	} );
	$( function() { combo( document ); } );
	$( document ).on( 'ecsu:redrawn', function() { combo( document ); } );

	/* A saved secret key's box ( 6.0.7 ): dots while it holds the saved one; a click empties it to type a new one, leaving it empty puts the
	   dots back. secret() reads what to send: '' for the dots ( the saved key is kept ). */
	var SECRET = 'input[data-ecsu-secret]';
	$( document ).on( 'focus', SECRET, function() {
		var mask = this.getAttribute( 'data-ecsu-secret' ) || '';
		if ( mask && this.value === mask ) { this.value = ''; }
	} ).on( 'blur', SECRET, function() {
		var mask = this.getAttribute( 'data-ecsu-secret' ) || '';
		if ( mask && '' === this.value ) { this.value = mask; }
	} );
	function secret( el ) {
		el = $( el )[ 0 ];
		if ( ! el ) { return ''; }
		var mask = el.getAttribute( 'data-ecsu-secret' ) || '', value = String( el.value || '' ).trim();
		return ( mask && value === mask ) ? '' : value;
	}

	/* ---- A link to one setting ( 6.0.7: the admin search's &highlight=<key> ) ----
	   The setup page points it out where it draws it: an element naming it in data-ecsu-key ( space separated, so a card can name the
	   settings it holds while they are hidden ), data-ecsu-set or the page's own data-pr-key / data-ac-key / data-sd-key / data-co-key.
	   What holds it opens ( a closed box; 'ecsu:point' lets the page open its own parts ), and a setting hidden until another is on is
	   pointed out by the card around it. A Fine-tune row ( #ecst-<key> ) is the settings engine's. A setting the page doesn't draw opens
	   the full list of the page that declares it ( #ecsu data-highlight-page, &view=all ), where the engine shows the row; so does a link
	   to a section ( #ecst-sec-<id> ) the page has no part for ( #ecsu data-all-url; Tax and Shipping send their own ). */
	/* Its own name: a second var KEY_ATTRS in this scope replaced the list keyOf() reads, so a redraw lost the control used
	   ( focus went to the first button of its card ). */
	var POINT_ATTRS = [ 'data-ecsu-set', 'data-pr-key', 'data-ac-key', 'data-sd-key', 'data-co-key' ];
	var HOLDERS = '[data-ecsu-key], .ecsd2-card, .ecsu-card, .ecsu-step, section';
	function keyTarget( key ) {
		var k = String( key || '' ).replace( /[^A-Za-z0-9_\-]/g, '' );
		if ( '' === k ) { return $(); }
		var $own = $( '#ecsu' ).find( POINT_ATTRS.map( function( a ) { return '[' + a + '="' + k + '"]'; } ).join( ', ' ) ).not( '#ecst *' );
		/* The setting's own control first; else what names it among the settings it holds ( a card while its switch is off ). */
		return $own.length ? $own.first() : $( '#ecsu' ).find( '[data-ecsu-key~="' + k + '"]' ).not( '#ecst *' ).first();
	}
	function point( key ) {
		var $el = keyTarget( key );
		if ( ! $el.length ) { return false; }
		$el.parents( 'details' ).each( function() { this.open = true; } );
		$( document ).trigger( 'ecsu:point', [ $el[ 0 ], key ] );
		if ( ! $el.is( ':visible' ) ) {
			var $card = $el.parents( HOLDERS ).filter( ':visible' ).first();
			$el = $card.length ? $card : $el.parents().filter( ':visible' ).first();
		}
		if ( ! $el.length ) { return false; }
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		$el[ 0 ].scrollIntoView( { block: 'center', behavior: reduce ? 'auto' : 'smooth' } );
		$el.removeClass( 'is-ecsu-flash' );
		setTimeout( function() { $el.addClass( 'is-ecsu-flash' ); }, 30 );
		setTimeout( function() { $el.removeClass( 'is-ecsu-flash' ); }, 2600 );
		var $focus = $el.is( 'input, select, textarea, button' ) ? $el : $el.find( 'input, select, textarea, button' ).filter( ':visible' ).first();
		if ( $focus.length ) { $focus[ 0 ].focus( { preventScroll: true } ); }
		return true;
	}
	function leave( url ) {
		window.ecsuLeaving = true;
		window.location.replace( url );
	}
	function land() {
		var $w = $( '#ecsu' );
		if ( ! $w.length || window.ecsuLeaving ) { return; }
		var m = /[?&]highlight=([^&#]+)/.exec( window.location.search ), hash = String( window.location.hash || '' );
		if ( m ) {
			var key = decodeURIComponent( m[ 1 ] ).replace( /[^A-Za-z0-9_\-]/g, '' );
			if ( '' === key || document.getElementById( 'ecst-' + key ) || point( key ) ) { return; }
			var page = String( $w.attr( 'data-highlight-page' ) || '' );
			if ( page ) {
				leave( window.location.href.split( '?' )[ 0 ] + '?page=wp-easycart-settings&subpage=' + encodeURIComponent( page ) + '&view=all&highlight=' + encodeURIComponent( key ) + '#ecst-' + key );
			}
			return;
		}
		var area = String( $w.attr( 'data-area' ) || '' ), all = String( $w.attr( 'data-all-url' ) || '' );
		if ( all && 'tax' !== area && 'shipping' !== area && 0 === hash.indexOf( '#ecst-sec-' ) && ! document.getElementById( hash.slice( 1 ) ) ) {
			leave( all + hash );
		}
	}
	$( function() { setTimeout( land, 60 ); } ); /* after each page's own ready code ( Tax and Shipping send their own section links ) */

	window.ecsu = { post: post, toast: toast, busy: busy, refresh: refresh, apply: apply, saved: saved, combo: combo, line: line, waiting: waiting, pick: pick, quick: quick, flip: flip, secret: secret, point: point };

	/* ---- One way for a setup page's own controls to save ( 6.0.7: Checkout, Checkout protection ) ----
	   A control names its setting with data-ecsu-set="<key>" and saves through the page's own handler ( ecv2_setup_<area>, do=set ):
	   a choice button ( data-ecsu-value, in a group ) shows chosen at once; a chip ( aria-pressed ) adds or removes; a switch flips;
	   a box, list or text area saves when it is left ( Enter in a box too ). What a choice shows beside it changes before the answer:
	   [data-ecsu-part="<key>"] shows while the setting is on, [data-ecsu-when="<key>=<value>"] while it has that value ( when-not: any other ). Quick changes
	   of one setting are saved in order ( window.ecsu.line ). */
	function pageAction() { return 'ecv2_setup_' + String( $( '#ecsu' ).data( 'area' ) || V.area || '' ); }
	function sendSet( key, value ) {
		return post( pageAction(), { do: 'set', key: key, value: value } );
	}
	function showFor( key, value ) {
		$( '#ecsu [data-ecsu-part="' + key + '"]' ).prop( 'hidden', '1' !== String( value ) );
		$( '#ecsu [data-ecsu-part-off="' + key + '"]' ).prop( 'hidden', '1' === String( value ) );
		$( '#ecsu [data-ecsu-when^="' + key + '="]' ).each( function() {
			this.hidden = String( this.getAttribute( 'data-ecsu-when' ) ) !== key + '=' + value;
		} );
		$( '#ecsu [data-ecsu-when-not^="' + key + '="]' ).each( function() {
			this.hidden = String( this.getAttribute( 'data-ecsu-when-not' ) ) === key + '=' + value;
		} );
	}
	function pressedValue( $b ) {
		return String( $b.attr( 'data-ecsu-value' ) );
	}
	$( document ).on( 'click', '#ecsu button[data-ecsu-set]', function() {
		var $b = $( this ), key = String( $b.attr( 'data-ecsu-set' ) );
		if ( $b.prop( 'disabled' ) ) { return; }
		if ( undefined !== $b.attr( 'data-ecsu-value' ) ) {
			if ( 'true' === $b.attr( 'aria-pressed' ) || 'true' === $b.attr( 'aria-checked' ) ) { return; }
			var value = pressedValue( $b ), was = $b.closest( '[role="group"], [role="radiogroup"]' ).find( '[aria-pressed="true"], [aria-checked="true"]' ).attr( 'data-ecsu-value' );
			var undo = pick( $b );
			showFor( key, value );
			quick( $b, 'set:' + key, function() { return sendSet( key, value ); }, function() {
				undo();
				if ( undefined !== was ) { showFor( key, String( was ) ); }
			} );
			return;
		}
		var on = 'true' !== $b.attr( 'aria-pressed' );
		$b.attr( 'aria-pressed', on ? 'true' : 'false' ).toggleClass( 'is-on', on );
		showFor( key, on ? '1' : '0' );
		quick( $b, 'set:' + key, function() { return sendSet( key, on ? '1' : '0' ); }, function() {
			$b.attr( 'aria-pressed', on ? 'false' : 'true' ).toggleClass( 'is-on', ! on );
			showFor( key, on ? '0' : '1' );
		} );
	} );
	$( document ).on( 'change', '#ecsu input[type="checkbox"][data-ecsu-set]', function() {
		var $in = $( this ), key = String( $in.attr( 'data-ecsu-set' ) ), on = this.checked;
		showFor( key, on ? '1' : '0' );
		flip( $in, 'set:' + key, function() { return sendSet( key, on ? '1' : '0' ); } ).fail( function() {
			if ( ! waiting( 'set:' + key ) ) { showFor( key, on ? '0' : '1' ); }
		} );
	} );
	$( document ).on( 'change', '#ecsu select[data-ecsu-set], #ecsu input[data-ecsu-set]:not([type="checkbox"]), #ecsu textarea[data-ecsu-set]', function() {
		var $f = $( this ), key = String( $f.attr( 'data-ecsu-set' ) ), value = String( $f.val() === null ? '' : $f.val() );
		if ( $f.is( 'input, textarea' ) && value === String( this.defaultValue ) ) { return; }
		var el = this, was = $f.is( 'select' ) ? $f.find( 'option' ).filter( function() { return this.defaultSelected; } ).val() : this.defaultValue;
		showFor( key, value );
		quick( $f, 'set:' + key, function() { return sendSet( key, value ); }, function() {
			if ( $f.is( 'select' ) && undefined !== was ) { $f.val( was ); }
		}, document.activeElement === el ? null : { focus: null } );
	} );
	$( document ).on( 'keydown', '#ecsu input[data-ecsu-set]:not([type="checkbox"])', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); $( this ).trigger( 'change' ); }
	} );
	/* A drawer ( dialog ) opened by a button: data-ecsu-open="<dialog id>". */
	$( document ).on( 'click', '#ecsu [data-ecsu-open]', function() {
		var d = document.getElementById( String( $( this ).attr( 'data-ecsu-open' ) ) );
		if ( d && 'function' === typeof d.showModal && ! d.open ) { d.showModal(); }
	} );

	/* Dialogs on setup pages ( the tax recommendation, the email preview ): × and Cancel close them, as does a click on the backdrop.
	   6.0.7: a page can keep one open ( changes not saved yet ): it stops ecsu:dialog-closing on the dialog. */
	function closeDialog( dialog ) {
		var ev = $.Event( 'ecsu:dialog-closing' );
		$( dialog ).trigger( ev );
		if ( ! ev.isDefaultPrevented() ) { dialog.close(); }
	}
	$( document ).on( 'click', '.ecsu-dialog [data-ecsu-dialog-close]', function() {
		var dialog = $( this ).closest( 'dialog' )[ 0 ];
		if ( dialog ) { closeDialog( dialog ); }
	} );
	/* Only a click outside the dialog's box: a drawer's own padding and empty space are the dialog element too ( Matt: a click there
	   closed the order statuses drawer, with a color picker open ). A click the keyboard made has no position and is never one. */
	$( document ).on( 'click', 'dialog.ecsu-dialog', function( e ) {
		if ( e.target !== this || ( ! e.clientX && ! e.clientY ) ) { return; }
		var r = this.getBoundingClientRect();
		if ( e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom ) { closeDialog( this ); }
	} );

	/* A Fine-tune row saved: the summary, steps and preview follow it. */
	var fineTimer = 0;
	$( document ).on( 'ecst:saved', function() {
		if ( ! $( '#ecsu' ).length ) { return; }
		clearTimeout( fineTimer );
		fineTimer = setTimeout( function() { refresh( { restoreFocus: false } ); }, 250 );
	} );
	/* 6.0.7: an action in a box that does not reload the page ( a connection check that failed ) draws it again too, so its state
	   follows: the action's result stays in place unless its box is drawn anew, and the focus goes back to its button. */
	$( document ).on( 'ecst:action', function( e, info ) {
		if ( ! $( '#ecsu' ).length || ( info && info.reload ) ) { return; }
		clearTimeout( fineTimer );
		fineTimer = setTimeout( function() { refresh( { focus: info && info.button ? info.button : null } ); }, 250 );
	} );

	/* Worth a look: Not now puts a problem aside ( it comes back if it changes ); Bring back shows it again. */
	function worth( $btn, data ) {
		var $wrap = $btn.closest( '#ecsu_worth_wrap' );
		var area = $btn.closest( '#ecsu_worth' ).data( 'area' ) || '';
		busy( $btn, true );
		post( 'ecv2_setup_not_now', $.extend( { area: area }, data ) ).then( function( d ) {
			$wrap.html( d.html || '' );
			var $focus = $wrap.find( 'button, a' ).first();
			if ( $focus.length ) { $focus.trigger( 'focus' ); } else { restoreFocus( null ); }
			/* The summary and the overview's rows count what is left. */
			refresh( { restoreFocus: false, skip: [ 'worth' ] } );
		}, function( msg ) {
			busy( $btn, false );
			toast( msg, 'error' );
		} );
	}
	$( document ).on( 'click', '[data-ecsu-notnow]', function() {
		worth( $( this ), { id: $( this ).data( 'ecsuNotnow' ), do: 'hide' } );
	} );
	$( document ).on( 'click', '[data-ecsu-restore]', function() {
		worth( $( this ), { id: $( this ).data( 'ecsuRestore' ), do: 'restore' } );
	} );

	/* Grow ( 6.0.7 ): Not now puts an idea aside, Bring back shows it again; the section is drawn again. */
	$( document ).on( 'click', '[data-ecsu-grow]', function() {
		var $btn = $( this ), $grow = $btn.closest( '#ecsu_grow' );
		busy( $btn, true );
		post( 'ecv2_setup_grow', { id: String( $btn.data( 'id' ) || '' ), do: String( $btn.data( 'ecsuGrow' ) || 'hide' ) } ).then( function( d ) {
			var $new = $( d.html || '' );
			$grow.replaceWith( $new );
			var $focus = $new.find( 'button, a, summary' ).first();
			if ( $focus.length ) { $focus.trigger( 'focus' ); }
		}, function( msg ) {
			busy( $btn, false );
			toast( msg, 'error' );
		} );
	} );

	/* Recent changes: Undo puts each value back unless it was changed since; every summary and control then shows the values from
	   before, drawn again in place. */
	$( document ).on( 'click', '[data-ecsu-undo]', function() {
		var $btn = $( this );
		var $card = $btn.closest( '#ecsu_history' );
		busy( $btn, true );
		post( 'ecv2_setup_undo', { batch: $btn.data( 'ecsuUndo' ), args: JSON.stringify( $card.data( 'args' ) || {} ) } ).then( function( d ) {
			$card.find( '#ecsu_history_body' ).html( d.html || '' );
			saved( { message: d.message || T.undone || 'Undone.' }, null, { fallback: '#ecsu_history_title' } );
		}, function( msg ) {
			busy( $btn, false );
			toast( msg, 'error' );
		} );
	} );
}( jQuery ) );
