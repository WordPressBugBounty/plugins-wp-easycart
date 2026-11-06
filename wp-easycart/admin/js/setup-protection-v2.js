/* WP EasyCart Admin — Settings › Checkout protection as a Store setup page ( 6.0.7 ): levels, switches, choices and boxes save through
   setup-v2.js ( data-ecsu-set ); this file does the rest through ecv2_setup_protection ( noted for Recent changes ), then draws the page
   again in place ( window.ecsu.saved ): extra checks on / off / held, the test alert, Start again, unpausing, adding this address to
   Never limit, Turnstile's keys ( the secret key is never drawn back ) and their test ( the same check shoppers get, confirmed with the
   saved secret key ), and the activity drawer's filters and Show more. */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', i18n: {} };
	var P = window.ecpt2_vars || {};
	var X = P.i18n || {};

	if ( ! $( '#ecsu[data-area="protection"]' ).length ) { return; }

	function toast( msg, kind ) {
		if ( typeof window.ecv2_toast === 'function' ) {
			if ( ! document.getElementById( 'ecv2-toast-container' ) ) { $( '<div id="ecv2-toast-container" role="status" aria-live="polite"></div>' ).appendTo( 'body' ); }
			window.ecv2_toast( msg, kind || 'success' );
		}
	}

	/* The V2 confirm dialog where the page has it, else the browser's own question. */
	function confirmBox( text ) {
		if ( typeof window.ecv2_show_confirm === 'function' && $( '#ecv2-confirm-dialog' ).length ) {
			return window.ecv2_show_confirm( text, '' );
		}
		return Promise.resolve( window.confirm( text ) );
	}

	function send( data ) {
		return $.post( V.ajax, $.extend( { action: 'ecv2_setup_protection', nonce: V.nonce }, data ) ).then( function( r ) {
			if ( r && r.success ) { return r.data || {}; }
			return $.Deferred().reject( ( r && r.data && r.data.message ) ? r.data.message : ( X.error || 'Something went wrong.' ) ).promise();
		}, function() {
			return $.Deferred().reject( X.error || 'Something went wrong.' ).promise();
		} );
	}

	function run( $el, data ) {
		$el.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		return send( data ).then( function( d ) {
			return window.ecsu.saved( $.extend( { message: X.saved || 'Saved.' }, d ), $el );
		}, function( msg ) {
			$el.prop( 'disabled', false ).removeAttr( 'aria-busy' );
			toast( msg, 'error' );
		} );
	}

	/* Extra checks: on now, end now, keep on for 24 hours. */
	$( document ).on( 'click', '[data-pr-extra]', function() {
		run( $( this ), { do: 'extra', value: String( $( this ).attr( 'data-pr-extra' ) ) } );
	} );

	/* Send a test alert, Reset to recommended, Clear all pauses ( the last two ask first ). */
	$( document ).on( 'click', '[data-pr-action]', function() {
		var $btn = $( this ), ask = $btn.attr( 'data-pr-confirm' ), data = { do: 'action', value: String( $btn.attr( 'data-pr-action' ) ) };
		if ( ! ask ) { run( $btn, data ); return; }
		confirmBox( ask ).then( function( ok ) { if ( ok ) { run( $btn, data ); } } );
	} );

	/* Unpause one shopper, address, email or card. */
	$( document ).on( 'click', '[data-pr-unpause]', function() {
		run( $( this ), { do: 'unpause', value: String( $( this ).attr( 'data-pr-unpause' ) ) } );
	} );

	/* Never limit this address: added to the list, which saves as it changes. */
	$( document ).on( 'click', '[data-pr-add-ip]', function() {
		var ip = String( $( this ).attr( 'data-pr-add-ip' ) ), $list = $( '#pr_allow' );
		$list.closest( 'details' ).prop( 'open', true );
		var lines = String( $list.val() || '' ).split( /\r?\n/ ).filter( function( l ) { return '' !== l.trim(); } );
		if ( -1 === lines.indexOf( ip ) ) { lines.push( ip ); }
		$list.val( lines.join( '\n' ) ).trigger( 'change' );
	} );

	/* Turnstile's keys: both boxes saved together; a secret box left with its dots ( or empty ) keeps the saved secret. */
	function saveKeys() {
		var $btn = $( '#pr_keys_save' ), $secret = $( '#pr_ts_secret' );
		var data = { do: 'keys', site: String( $( '#pr_ts_site' ).val() || '' ), secret: window.ecsu.secret( $secret ) };
		$btn.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		send( data ).then( function( d ) {
			/* Never drawn back: setup-v2.js keeps typed text across the redraw, so empty the box first. */
			$secret.val( '' );
			if ( $secret[ 0 ] ) { $secret[ 0 ].defaultValue = ''; }
			window.ecsu.saved( $.extend( { message: X.saved || 'Saved.' }, d ), $btn, { focus: '#pr_test_run' } );
		}, function( msg ) {
			$btn.prop( 'disabled', false ).removeAttr( 'aria-busy' );
			toast( msg, 'error' );
		} );
	}
	$( document ).on( 'click', '#pr_keys_save', saveKeys );
	$( document ).on( 'keydown', '#pr_ts_site, #pr_ts_secret', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); saveKeys(); }
	} );

	/* Test the keys: the check shoppers get, drawn with the saved site key; the saved secret key confirms the pass. */
	$( document ).on( 'click', '#pr_test_run', function() {
		var $btn = $( this ), $wrap = $( '#pr_test' ), $result = $( '#pr_test_result' );
		var siteKey = String( $wrap.attr( 'data-site-key' ) || '' ), provider = String( $wrap.attr( 'data-provider' ) || 'turnstile' );
		var typed = String( $( '#pr_ts_site' ).val() || '' );
		$result.prop( 'hidden', false ).removeClass( 'is-ok is-bad' );
		if ( ! siteKey || ( 'turnstile' === provider && typed && typed !== siteKey ) || window.ecsu.secret( '#pr_ts_secret' ) ) {
			$result.addClass( 'is-bad' ).text( X.unsaved || '' );
			return;
		}
		$result.text( X.loading || '' );
		$btn.prop( 'disabled', true );
		var holder = document.getElementById( 'pr_test_widget' );
		holder.innerHTML = '';
		function fail( msg ) {
			$result.addClass( 'is-bad' ).text( msg );
			$btn.prop( 'disabled', false );
		}
		function render() {
			$result.text( '' );
			var options = {
				sitekey: siteKey,
				callback: function( token ) {
					$result.text( X.testing || '' );
					send( { do: 'test', value: token } ).then( function( d ) {
						window.ecsu.saved( $.extend( { message: X.test_ok || '' }, d ), $btn );
					}, fail );
				},
				'error-callback': function() { fail( X.error || '' ); }
			};
			if ( 'recaptcha' === provider ) {
				window.grecaptcha.render( holder, options );
			} else {
				window.turnstile.render( holder, options );
			}
		}
		function ready() {
			return 'recaptcha' === provider ? !! ( window.grecaptcha && window.grecaptcha.render ) : !! ( window.turnstile && window.turnstile.render );
		}
		if ( ready() ) { render(); return; }
		var s = document.createElement( 'script' );
		s.async = true;
		s.src = 'recaptcha' === provider ? 'https://www.google.com/recaptcha/api.js?render=explicit' : 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
		document.head.appendChild( s );
		var tries = 0;
		var wait = window.setInterval( function() {
			tries++;
			if ( ready() ) {
				window.clearInterval( wait );
				render();
			} else if ( tries > 100 ) {
				window.clearInterval( wait );
				fail( X.no_load || '' );
			}
		}, 100 );
	} );

	/* The activity drawer: a filter starts the list again, Show more adds the next page. */
	var filter = 'all', shown = 0;
	function count( d ) {
		shown = d.shown;
		$( '#pr_activity_count' ).text( String( X.showing || '%1$d / %2$d' ).replace( '%1$d', d.shown ).replace( '%2$d', d.total ) );
		$( '#pr_activity_more' ).prop( 'hidden', d.shown >= d.total ).prop( 'disabled', false );
	}
	$( document ).on( 'click', '[data-pr-filter]', function() {
		var $chip = $( this );
		if ( 'true' === $chip.attr( 'aria-pressed' ) ) { return; }
		filter = String( $chip.attr( 'data-pr-filter' ) );
		$chip.closest( '[role="group"]' ).find( '[data-pr-filter]' ).attr( 'aria-pressed', 'false' ).removeClass( 'is-on' );
		$chip.attr( 'aria-pressed', 'true' ).addClass( 'is-on' );
		var $body = $( '#pr_activity_all tbody' ).attr( 'aria-busy', 'true' );
		send( { do: 'activity', filter: filter, offset: 0 } ).then( function( d ) {
			$body.html( d.html || '' ).removeAttr( 'aria-busy' );
			count( d );
		}, function( msg ) {
			$body.removeAttr( 'aria-busy' );
			toast( msg, 'error' );
		} );
	} );
	$( document ).on( 'click', '#pr_activity_more', function() {
		var $btn = $( this ).prop( 'disabled', true ), $body = $( '#pr_activity_all tbody' );
		var before = shown || $body.children( 'tr' ).length;
		send( { do: 'activity', filter: filter, offset: before } ).then( function( d ) {
			$body.append( d.html || '' );
			count( d );
			var $first = $body.children( 'tr' ).eq( before );
			$first.attr( 'tabindex', '-1' ).trigger( 'focus' );
		}, function( msg ) {
			$btn.prop( 'disabled', false );
			toast( msg, 'error' );
		} );
	} );

	/* Unpause or block from an activity row. On the page the page is drawn again; in the drawer every row of that shopper says what
	   was done ( one address or card is on many rows ) and the page is drawn again once the drawer closes. */
	var drawerChanged = false;
	function rowAction( $btn, data, done ) {
		var inDrawer = $btn.closest( '#pr_activity_drawer' ).length > 0;
		if ( ! inDrawer ) { run( $btn, data ); return; }
		var attr = undefined !== $btn.attr( 'data-ecpt-unpause' ) ? 'data-ecpt-unpause' : 'data-ecpt-block';
		var value = String( $btn.attr( attr ) );
		$btn.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		send( data ).then( function( d ) {
			drawerChanged = true;
			var $same = $( '#pr_activity_drawer [' + attr + ']' ).filter( function() { return String( this.getAttribute( attr ) ) === value; } );
			$same.each( function() { $( this ).replaceWith( $( '<span class="ecpr-note"></span>' ).text( done ) ); } );
			toast( d.message || done );
		}, function( msg ) {
			$btn.prop( 'disabled', false ).removeAttr( 'aria-busy' );
			toast( msg, 'error' );
		} );
	}
	$( document ).on( 'click', '#ecsu [data-ecpt-unpause], #pr_activity_drawer [data-ecpt-unpause]', function() {
		rowAction( $( this ), { do: 'unpause', value: String( $( this ).attr( 'data-ecpt-unpause' ) ) }, X.unpaused || '' );
	} );
	$( document ).on( 'click', '#ecsu [data-ecpt-block], #pr_activity_drawer [data-ecpt-block]', function() {
		var $btn = $( this );
		confirmBox( X.block_ask || '' ).then( function( ok ) {
			if ( ok ) { rowAction( $btn, { do: 'block', value: String( $btn.attr( 'data-ecpt-block' ) ), display: String( $btn.attr( 'data-ecpt-display' ) || '' ) }, X.blocked || '' ); }
		} );
	} );
	document.addEventListener( 'close', function( e ) {
		if ( e.target && 'pr_activity_drawer' === e.target.id && drawerChanged ) {
			drawerChanged = false;
			window.ecsu.refresh( { restoreFocus: false } );
		}
	}, true );

	/* What a shopper sees at payment: one moment at a time ( tabs ); the moment chosen stays chosen when the page is drawn again. */
	var pvTab = 'first';
	function showPv( key, focus ) {
		var $tabs = $( '#pr_pv [data-pr-pv]' );
		if ( ! $tabs.filter( '[data-pr-pv="' + key + '"]' ).length ) { key = 'first'; }
		pvTab = key;
		$tabs.each( function() {
			var on = this.getAttribute( 'data-pr-pv' ) === key, pane = document.getElementById( String( this.getAttribute( 'aria-controls' ) ) );
			$( this ).toggleClass( 'is-on', on ).attr( { 'aria-selected': on ? 'true' : 'false', tabindex: on ? '0' : '-1' } );
			if ( pane ) { pane.hidden = ! on; }
			if ( on && focus ) { this.focus(); }
		} );
	}
	$( document ).on( 'click', '#pr_pv [data-pr-pv]', function() { showPv( String( this.getAttribute( 'data-pr-pv' ) ) ); } );
	$( document ).on( 'keydown', '#pr_pv [data-pr-pv]', function( e ) {
		var $tabs = $( '#pr_pv [data-pr-pv]' ), i = $tabs.index( this ), n = $tabs.length, to = -1;
		if ( 'ArrowRight' === e.key ) { to = ( i + 1 ) % n; } else if ( 'ArrowLeft' === e.key ) { to = ( i - 1 + n ) % n; } else if ( 'Home' === e.key ) { to = 0; } else if ( 'End' === e.key ) { to = n - 1; }
		if ( to < 0 ) { return; }
		e.preventDefault();
		showPv( String( $tabs.eq( to ).attr( 'data-pr-pv' ) ), true );
	} );
	$( document ).on( 'ecsu:redrawn', function() { if ( 'first' !== pvTab ) { showPv( pvTab ); } } );

	/* Back from a Worth a look fix ( admin-post ): say so, and tidy the address. */
	$( function() {
		if ( P.done ) { toast( P.done ); }
		if ( /[?&]pr_done=/.test( window.location.search ) ) {
			if ( /[?&]pr_done=failed/.test( window.location.search ) ) { toast( X.error || '', 'error' ); }
			if ( window.history && window.history.replaceState ) {
				window.history.replaceState( null, '', window.location.href.replace( /([?&])pr_done=[a-z_]+&?/, '$1' ).replace( /[?&]$/, '' ) );
			}
		}
	} );
}( jQuery ) );
