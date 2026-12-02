/* WP EasyCart Admin — Settings › Products as a Store setup page ( 6.0.7 ): every choice goes to ecv2_setup_products ( noted for
   Recent changes ) and the page is drawn again in place ( window.ecsu, setup-v2.js ). A part switched on or off shows or hides in the
   page beside it at once; the sidebar's pickers search the store as you type; a field reached from the admin search ( &highlight= )
   is pointed out. */
( function( $ ) {
	'use strict';

	var V = window.ecsu_vars || { ajax: window.ajaxurl, nonce: '', i18n: {} };
	var X = ( window.ecpr_vars && window.ecpr_vars.i18n ) || {};
	var T = V.i18n || {};
	var KEEP = 'ecpr_open';

	if ( ! $( '#ecsu[data-area="products"]' ).length ) { return; }

	function toast( msg, kind ) {
		if ( window.ecsu && window.ecsu.toast ) { window.ecsu.toast( msg, kind ); return; }
		if ( typeof window.ecv2_toast === 'function' ) { window.ecv2_toast( msg, kind || 'success' ); }
	}

	function send( data ) {
		return $.post( V.ajax, $.extend( { action: 'ecv2_setup_products', nonce: V.nonce }, data ) ).then( function( r ) {
			if ( r && r.success ) { return r.data || {}; }
			return $.Deferred().reject( ( r && r.data && r.data.message ) ? r.data.message : ( T.failed || 'Request failed.' ) ).promise();
		}, function() {
			return $.Deferred().reject( T.failed || 'Request failed.' ).promise();
		} );
	}

	/* Saves, then the frame draws the page again ( focus goes back to the control used ); undo() puts the control back on a refusal.
	   With a line ( the setting's key ) quick clicks on one control are saved in order, the newest choice last ( window.ecsu.line ). */
	function run( $el, data, undo, opts, line ) {
		var go = function() { return send( data ); };
		$el.attr( 'aria-busy', 'true' );
		return ( line && window.ecsu.line ? window.ecsu.line( line, go ) : go() ).then( function( d ) {
			if ( d && d.replaced ) { return d; }
			if ( d.warning ) { setTimeout( function() { toast( d.warning, 'error' ); }, 400 ); }
			window.ecsu.saved( $.extend( { message: X.saved || 'Saved.' }, d ), $el, opts );
			return d;
		}, function( msg ) {
			$el.removeAttr( 'aria-busy' );
			if ( undo && ! ( line && window.ecsu.waiting && window.ecsu.waiting( line ) ) ) { undo(); }
			toast( msg, 'error' );
			return $.Deferred().reject( msg ).promise();
		} );
	}

	/* Whether a switch or chip is on now ( the control holds it until the page is drawn again ). */
	function isOn( key ) {
		var sw = document.getElementById( 'pr_sw_' + key );
		if ( sw ) { return !! sw.checked; }
		return 'true' === $( '#pr_chip_' + key ).attr( 'aria-pressed' );
	}

	/* What a part shows in the pages beside it, before the page is drawn again: a part shown while on ( data-pr-part ), one shown
	   while off ( data-pr-part-off ), a line shown while none of its switches is on ( data-pr-none ), the switch's own words
	   ( data-pr-tip-on / -off ), and what the product page's photo does. */
	function preview( key, on ) {
		$( '#ecsu [data-pr-part="' + key + '"]' ).prop( 'hidden', ! on );
		$( '#ecsu [data-pr-part-off="' + key + '"]' ).prop( 'hidden', on );
		$( '#ecsu [data-pr-none]' ).each( function() {
			var keys = String( $( this ).attr( 'data-pr-none' ) ).split( ' ' );
			$( this ).prop( 'hidden', keys.some( isOn ) );
		} );
		var tip = document.getElementById( 'pr_sw_' + key + '_tip' );
		if ( tip && tip.hasAttribute( 'data-pr-tip-on' ) ) { tip.textContent = String( tip.getAttribute( on ? 'data-pr-tip-on' : 'data-pr-tip-off' ) ); }
		var $pic = $( '#pr_pp_pic' );
		if ( 'ec_option_show_magnification' === key ) {
			$pic.toggleClass( 'can-zoom', on );
			if ( ! on ) { hideMag(); }
		} else if ( 'ec_option_show_large_popup' === key ) {
			$pic.toggleClass( 'can-open', on );
			if ( on ) { $pic.removeAttr( 'tabindex aria-disabled' ); } else { $pic.attr( { tabindex: '-1', 'aria-disabled': 'true' } ); }
		}
	}

	/* The product page's photo ( 6.0.7, Matt's review ): Zoom on hover magnifies the part pointed at, over the details beside it as
	   the store does ( over the photo itself when the details sit under it ); Opens large shows it in a large view. As on the store,
	   never on a phone or tablet: not where the page says the store leaves it out ( data-no-zoom, an iPhone or iPad ), nor for a
	   finger or pen; and not for a photo less than 1.5 times as wide as it is shown ( ec-store.js magHover ). */
	var ZOOM = 2.5;
	function hideMag() { $( '#pr_pp_mag' ).prop( 'hidden', true ); }
	function along( size, box, at ) {
		return size <= box ? ( box - size ) / 2 : Math.min( 0, Math.max( box - size, box / 2 - at * size ) );
	}
	var MOVE = window.PointerEvent ? 'pointermove' : 'mousemove';
	$( document ).on( MOVE, '#ecsu #pr_pp_pic', function( e ) {
		var img = this.querySelector( 'img' ), mag = document.getElementById( 'pr_pp_mag' );
		var pointer = e.originalEvent && e.originalEvent.pointerType;
		if ( ! isOn( 'ec_option_show_magnification' ) || '1' === this.getAttribute( 'data-no-zoom' ) || ( pointer && 'mouse' !== pointer ) || ! img || ! img.naturalWidth || img.naturalWidth < img.clientWidth * 1.5 || ! mag ) { hideMag(); return; }
		var r = img.getBoundingClientRect(), body = this.parentNode.getBoundingClientRect(), info = this.parentNode.querySelector( '.ecpr-pp-info' );
		/* The picture inside its box ( object-fit: contain ). */
		var scale = Math.min( r.width / img.naturalWidth, r.height / img.naturalHeight );
		var cw = img.naturalWidth * scale, ch = img.naturalHeight * scale, ox = r.left + ( r.width - cw ) / 2, oy = r.top + ( r.height - ch ) / 2;
		var px = ( e.clientX - ox ) / cw, py = ( e.clientY - oy ) / ch;
		if ( px < 0 || px > 1 || py < 0 || py > 1 ) { hideMag(); return; }
		var ir = info ? info.getBoundingClientRect() : null, beside = !! ir && ir.left >= r.right - 2;
		var box = beside ? { left: ir.left, top: r.top, width: ir.width, height: r.height } : { left: r.left, top: r.top, width: r.width, height: r.height };
		var bw = cw * ZOOM, bh = ch * ZOOM, src = String( $( this ).attr( 'data-zoom-src' ) || img.currentSrc || img.src ).replace( /"/g, '%22' );
		$( mag ).css( {
			left: ( box.left - body.left ) + 'px',
			top: ( box.top - body.top ) + 'px',
			width: box.width + 'px',
			height: box.height + 'px',
			backgroundImage: 'url("' + src + '")',
			backgroundSize: bw + 'px ' + bh + 'px',
			backgroundPosition: along( bw, box.width, px ) + 'px ' + along( bh, box.height, py ) + 'px'
		} ).prop( 'hidden', false );
	} );
	$( document ).on( 'mouseleave pointerleave pointercancel', '#ecsu #pr_pp_pic', hideMag );
	$( document ).on( 'click', '#ecsu #pr_pp_pic', function() {
		var d = document.getElementById( 'pr_pp_large' );
		if ( ! isOn( 'ec_option_show_large_popup' ) || ! d || 'function' !== typeof d.showModal ) { return; }
		var $img = $( d ).find( 'img' );
		if ( ! $img.attr( 'src' ) ) { $img.attr( 'src', String( $( this ).attr( 'data-full-src' ) || '' ) ); }
		hideMag();
		d.showModal();
		$( d ).find( '.ecsu-dialog-x' ).trigger( 'focus' );
	} );

	/* The store page's sidebar that slides in ( 6.0.7, Matt's review ): its Filters button slides the example column in from the
	   side chosen, × or a click on the list puts it away. Choosing Slides in ( or its side ) shows it once the page is drawn again. */
	var slideOpen = false, slideNext = false;
	function slide( open, instant ) {
		var $fig = $( '#ecsu .ecpr-sp.is-slides' );
		if ( ! $fig.length ) { slideOpen = false; return; }
		$fig.toggleClass( 'is-instant', !! instant ).toggleClass( 'is-open', open );
		$( '#pr_sp_side' ).prop( 'inert', ! open );
		$( '#pr_sp_filters' ).attr( 'aria-expanded', open ? 'true' : 'false' );
		slideOpen = open;
		if ( instant ) { setTimeout( function() { $fig.removeClass( 'is-instant' ); }, 50 ); }
	}
	$( document ).on( 'click', '#ecsu #pr_sp_filters', function() {
		slide( ! slideOpen );
		if ( slideOpen ) { setTimeout( function() { $( '#pr_sp_side_x' ).trigger( 'focus' ); }, 0 ); }
	} );
	$( document ).on( 'click', '#ecsu #pr_sp_side_x, #ecsu .ecpr-sp-scrim', function() {
		slide( false );
		$( '#pr_sp_filters' ).trigger( 'focus' );
	} );
	$( document ).on( 'keydown', '#ecsu #pr_sp_side', function( e ) {
		if ( 'Escape' === e.key && slideOpen ) { e.preventDefault(); slide( false ); $( '#pr_sp_filters' ).trigger( 'focus' ); }
	} );
	$( document ).on( 'ecsu:redrawn', function() {
		if ( slideNext ) {
			slideNext = false;
			setTimeout( function() { slide( true ); }, 60 );
		} else if ( slideOpen ) {
			slide( true, true );
		}
	} );

	/* Switches. */
	$( document ).on( 'change', '#ecsu [data-pr-switch]', function() {
		var $in = $( this ), key = String( $in.attr( 'data-pr-switch' ) ), on = this.checked;
		$in.closest( '.ecst-toggle' ).toggleClass( 'is-on', on );
		preview( key, on );
		run( $in, { do: 'set', key: key, value: on ? '1' : '0' }, function() {
			$in.prop( 'checked', ! on ).closest( '.ecst-toggle' ).toggleClass( 'is-on', ! on );
			preview( key, ! on );
		}, null, key );
	} );

	/* Chips that show or hide one thing. */
	$( document ).on( 'click', '#ecsu [data-pr-chip]', function() {
		var $b = $( this ), key = String( $b.attr( 'data-pr-chip' ) ), on = 'true' !== $b.attr( 'aria-pressed' );
		$b.attr( 'aria-pressed', on ? 'true' : 'false' ).toggleClass( 'is-on', on );
		preview( key, on );
		run( $b, { do: 'set', key: key, value: on ? '1' : '0' }, function() {
			$b.attr( 'aria-pressed', on ? 'false' : 'true' ).toggleClass( 'is-on', ! on );
			preview( key, ! on );
		}, null, key );
	} );

	/* A page question asked first ( a choice that clears something ). */
	var asked = null;
	function ask( $btn, go ) {
		var text = String( $btn.attr( 'data-pr-confirm' ) || '' );
		var dialog = document.getElementById( 'pr_confirm' );
		if ( '' === text || ! dialog || typeof dialog.showModal !== 'function' ) { go(); return; }
		$( '#pr_confirm_title' ).text( String( $btn.attr( 'data-pr-confirm-title' ) || '' ) );
		$( '#pr_confirm_text' ).text( text );
		asked = { go: go, back: $btn[ 0 ] };
		dialog.showModal();
		$( '#pr_confirm_ok' ).trigger( 'focus' );
	}
	$( document ).on( 'click', '#pr_confirm_ok', function() {
		var dialog = document.getElementById( 'pr_confirm' ), next = asked;
		asked = null;
		if ( dialog ) { dialog.close(); }
		if ( next ) { next.go(); }
	} );
	/* close does not bubble: listened for while it goes down. */
	document.addEventListener( 'close', function( e ) {
		if ( ! e.target || 'pr_confirm' !== e.target.id ) { return; }
		if ( asked && asked.back && document.body.contains( asked.back ) ) { asked.back.focus(); }
		asked = null;
	}, true );

	/* Choice buttons and level cards show the choice at once and save in order; one-off actions ( no pressed state ) run once. */
	$( document ).on( 'click', '#ecsu [data-pr-do]', function() {
		var $b = $( this ), choice = null !== this.getAttribute( 'aria-pressed' ) || null !== this.getAttribute( 'aria-checked' );
		if ( $b.prop( 'disabled' ) || 'true' === $b.attr( 'aria-pressed' ) || 'true' === $b.attr( 'aria-checked' ) || ( ! choice && $b.attr( 'aria-busy' ) ) ) { return; }
		var data = { do: String( $b.attr( 'data-pr-do' ) ), key: String( $b.attr( 'data-pr-set' ) || '' ), value: String( $b.attr( 'data-pr-value' ) || '' ) };
		if ( ( 'sidebar' === data.do || 'ec_option_store_sidebar_position' === data.key ) && 0 === data.value.indexOf( 'slide' ) ) { slideNext = true; }
		ask( $b, function() {
			if ( ! choice ) { run( $b, data ); return; }
			var undo = window.ecsu.pick ? window.ecsu.pick( $b ) : null;
			run( $b, data, undo, null, data.key || data.do );
		} );
	} );

	/* A select that writes one setting. */
	$( document ).on( 'change', '#ecsu [data-pr-select]', function() {
		var $s = $( this ), was = $s.find( 'option' ).filter( function() { return this.defaultSelected; } ).val(), key = String( $s.attr( 'data-pr-select' ) );
		run( $s, { do: 'set', key: key, value: String( $s.val() ) }, function() { $s.val( was ); }, null, key );
	} );

	/* Text and number boxes save when left with something changed. */
	$( document ).on( 'change', '#ecsu [data-pr-text]', function() {
		var el = this, $t = $( this );
		if ( el.value === el.defaultValue ) { return; }
		if ( el.validity && ! el.validity.valid ) { toast( el.validationMessage, 'error' ); return; }
		/* Saved as the box is left: the focus stays where it went. */
		run( $t, { do: 'set', key: String( $t.attr( 'data-pr-text' ) ), value: String( $t.val() ) }, null, document.activeElement === el ? null : { focus: null } );
	} );
	$( document ).on( 'keydown', '#ecsu input[data-pr-text]', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); $( this ).trigger( 'change' ); }
	} );

	/* Who can shop ( 6.0.7, Matt's review ): a choice opens #pr_who_dialog, which says what it means for shoppers; nothing changes
	   ( the radio, Selected, the store ) until it is confirmed there. Members only picks its roles in the dialog first: a search over
	   every role, the most used shown first, the chosen ones as chips. Change roles opens the same dialog on the roles saved. */
	var whoAsk = null;
	function roleBoxes() { return $( '#pr_rolepick_list input[type="checkbox"]' ); }
	function rolesChosen() { return roleBoxes().filter( ':checked' ).map( function() { return String( this.value ); } ).get(); }
	function filterRoles() {
		var show = parseInt( $( '#pr_who_dialog' ).attr( 'data-roles-show' ), 10 ) || 8;
		var term = String( $( '#pr_rolepick_q' ).val() || '' ).toLowerCase().trim(), total = 0, hits = 0, shown = 0;
		$( '#pr_rolepick_list .ecpr-role-opt' ).each( function() {
			var $o = $( this ), on = $o.find( 'input' ).prop( 'checked' ), hit = '' === term || String( $o.attr( 'data-words' ) ).indexOf( term ) >= 0;
			var visible = '' === term ? ( parseInt( $o.attr( 'data-order' ), 10 ) < show || on ) : ( hit && hits < 50 );
			total++;
			if ( hit ) { hits++; }
			if ( visible ) { shown++; }
			$o.prop( 'hidden', ! visible );
		} );
		var $more = $( '#pr_rolepick_more' );
		if ( '' !== term && ! hits ) {
			$more.text( String( $more.attr( 'data-none' ) ) ).prop( 'hidden', false );
		} else {
			$more.text( String( $more.attr( 'data-more' ) ) ).prop( 'hidden', '' !== term || total <= show );
		}
		return shown;
	}
	function whoReady() {
		var ok = !! whoAsk && ( 'roles' !== whoAsk.target || rolesChosen().length > 0 || whoAsk.emptyOk ) && ( 'roles' !== whoAsk.target || roleBoxes().length > 0 );
		$( '#pr_who_ok' ).prop( 'disabled', ! ok );
	}
	function drawRoles() {
		var $chips = $( '#pr_rolepick_chips' ).empty(), any = false;
		roleBoxes().filter( ':checked' ).each( function() {
			var label = String( $( this ).attr( 'data-label' ) || this.value ), $li = $( '<li></li>' );
			any = true;
			$( '<span></span>' ).text( label ).appendTo( $li );
			$( '<button type="button" class="ecpr-unpick"><span aria-hidden="true">×</span></button>' ).attr( 'data-pr-role-x', String( this.value ) ).attr( 'aria-label', String( X.remove || 'Remove %s' ).replace( '%s', label ) ).appendTo( $li );
			$li.appendTo( $chips );
		} );
		$chips.prop( 'hidden', ! any );
		$( '#pr_rolepick_none' ).prop( 'hidden', any || ( whoAsk && whoAsk.emptyOk ) );
		filterRoles();
		whoReady();
	}
	/* The tiles as the confirmed choice shows them, before the page is drawn again; the answer is a way back. */
	function whoPick( $b ) {
		var $was = $( '#ecsu [data-pr-who][aria-checked="true"]' ), $badge = $( '#pr_who .ecsd2-preset-on' ).first();
		var show = function( $to ) {
			$( '#ecsu [data-pr-who]' ).attr( { 'aria-checked': 'false', tabindex: '-1' } ).removeClass( 'is-on' ).closest( '.ecpr-tile-box' ).removeClass( 'is-on' );
			$to.attr( { 'aria-checked': 'true', tabindex: '0' } ).addClass( 'is-on' ).closest( '.ecpr-tile-box' ).addClass( 'is-on' );
			if ( $badge.length ) { $to.append( $badge ); }
		};
		show( $b );
		return function() { if ( $was.length ) { show( $was ); } };
	}
	function openWho( target, $from, change ) {
		var d = document.getElementById( 'pr_who_dialog' ), $say = $( '#pr_who_say_' + target );
		if ( ! d || 'function' !== typeof d.showModal || ! $say.length ) { return false; }
		$( '#pr_who_dialog [data-pr-who-say]' ).prop( 'hidden', true );
		$say.prop( 'hidden', false );
		$say.find( '[data-pr-who-new]' ).prop( 'hidden', !! change );
		$say.find( '[data-pr-who-change]' ).prop( 'hidden', ! change );
		$( '#pr_who_dialog_title' ).text( String( $say.attr( change ? 'data-title-change' : 'data-title' ) || '' ) );
		$( '#pr_who_ok' ).text( String( $say.attr( change ? 'data-ok-change' : 'data-ok' ) || '' ) );
		whoAsk = { target: target, change: !! change, back: $from[ 0 ], emptyOk: !! change && 'catalog' === String( $( '#pr_who' ).attr( 'data-pr-who-now' ) ) };
		roleBoxes().each( function() { this.checked = this.defaultChecked; } );
		$( '#pr_rolepick_q' ).val( '' );
		drawRoles();
		d.showModal();
		var focus = 'roles' === target ? ( $( '#pr_rolepick_q' ).not( '[hidden]' )[ 0 ] || roleBoxes().filter( ':visible' )[ 0 ] ) : document.getElementById( 'catalog' === target ? 'pr_who_cancel' : 'pr_who_ok' );
		if ( focus ) { focus.focus(); }
		return true;
	}
	$( document ).on( 'click', '#ecsu [data-pr-who]', function() {
		var $b = $( this );
		if ( 'true' === $b.attr( 'aria-checked' ) ) { return; }
		openWho( String( $b.attr( 'data-pr-who' ) ), $b, false );
	} );
	$( document ).on( 'click', '#ecsu [data-pr-roles-change]', function() {
		openWho( 'roles', $( this ), true );
	} );
	$( document ).on( 'change', '#pr_rolepick_list input[type="checkbox"]', drawRoles );
	$( document ).on( 'input', '#pr_rolepick_q', filterRoles );
	$( document ).on( 'keydown', '#pr_rolepick_q', function( e ) {
		if ( 'Enter' === e.key ) {
			/* Enter ticks the first role shown that isn't ticked yet. */
			e.preventDefault();
			var box = roleBoxes().filter( function() { return ! this.checked && ! $( this ).closest( '.ecpr-role-opt' ).prop( 'hidden' ); } )[ 0 ];
			if ( box ) { box.checked = true; drawRoles(); }
		} else if ( 'Escape' === e.key && '' !== String( this.value ) ) {
			e.preventDefault();
			this.value = '';
			filterRoles();
		}
	} );
	$( document ).on( 'click', '#pr_rolepick_chips [data-pr-role-x]', function() {
		var value = String( $( this ).attr( 'data-pr-role-x' ) );
		roleBoxes().filter( function() { return String( this.value ) === value; } ).prop( 'checked', false );
		drawRoles();
		var next = $( '#pr_rolepick_chips [data-pr-role-x]' )[ 0 ] || $( '#pr_rolepick_q' ).not( '[hidden]' )[ 0 ];
		if ( next ) { next.focus(); }
	} );
	$( document ).on( 'click', '#pr_who_ok', function() {
		if ( ! whoAsk || this.disabled ) { return; }
		var ask = whoAsk, roles = rolesChosen(), d = document.getElementById( 'pr_who_dialog' );
		if ( 'roles' === ask.target && ! roles.length && ! ask.emptyOk ) { $( '#pr_rolepick_none' ).prop( 'hidden', false ); return; }
		whoAsk = null;
		d.close();
		if ( ask.change ) {
			run( $( ask.back ), { do: 'roles', roles: JSON.stringify( roles ) }, null, null, 'who' );
			return;
		}
		var $tile = $( '#pr_who_' + ask.target ), undo = whoPick( $tile );
		$tile.trigger( 'focus' );
		run( $tile, { do: 'who', value: ask.target, roles: JSON.stringify( roles ) }, undo, null, 'who' );
	} );
	/* Closed without confirming ( Cancel, ×, Escape, a click outside ): nothing changed, the focus goes back. */
	document.addEventListener( 'close', function( e ) {
		if ( ! e.target || 'pr_who_dialog' !== e.target.id ) { return; }
		if ( whoAsk && whoAsk.back && document.body.contains( whoAsk.back ) ) { whoAsk.back.focus(); }
		whoAsk = null;
	}, true );

	/* Radio groups ( who, levels ): arrow keys move between them, Enter or Space picks. */
	$( document ).on( 'keydown', '#ecsu .ecpr-tiles [role="radio"], #ecsu .ecpr-pd-looks [role="radio"]', function( e ) {
		var step = ( 'ArrowRight' === e.key || 'ArrowDown' === e.key ) ? 1 : ( ( 'ArrowLeft' === e.key || 'ArrowUp' === e.key ) ? -1 : 0 );
		if ( ! step ) { return; }
		e.preventDefault();
		var $all = $( this ).closest( '[role="radiogroup"]' ).find( '[role="radio"]' ), i = $all.index( this );
		var $to = $all.eq( ( i + step + $all.length ) % $all.length );
		$all.attr( 'tabindex', '-1' );
		$to.attr( 'tabindex', '0' ).trigger( 'focus' );
	} );

	/* Product details ( 6.0.9 ): the sections' order, icons, names and switches save as one list ( do=sections ); the page is drawn
	   again after each save. A name saves as its box is left ( or Enter ). */
	function pdRows() {
		return $( '#pr_pd_rows > .ecpr-pd-row' ).map( function() {
			var $r = $( this ), $on = $r.find( '[data-pd-field="on"]' );
			return {
				key: String( $r.attr( 'data-pd-key' ) ),
				on: $on.length ? !! $on[ 0 ].checked : true,
				label: String( $r.find( '[data-pd-field="label"]' ).val() || '' ),
				icon: String( $r.find( '[data-pd-field="icon"]' ).val() || $r.attr( 'data-pd-icon' ) || '' )
			};
		} ).get();
	}
	function pdSave( $el, undo ) {
		return run( $el, { do: 'sections', sections: JSON.stringify( pdRows() ) }, undo, null, 'ec_option_product_sections' );
	}
	$( document ).on( 'change', '#pr_pd_rows [data-pd-field="on"]', function() {
		var $in = $( this ), on = this.checked;
		$in.closest( '.ecst-toggle' ).toggleClass( 'is-on', on );
		$in.closest( '.ecpr-pd-row' ).toggleClass( 'is-off', ! on );
		pdSave( $in, function() {
			$in.prop( 'checked', ! on ).closest( '.ecst-toggle' ).toggleClass( 'is-on', ! on );
			$in.closest( '.ecpr-pd-row' ).toggleClass( 'is-off', on );
		} );
	} );
	$( document ).on( 'change', '#pr_pd_rows [data-pd-field="icon"]', function() {
		pdSave( $( this ) );
	} );
	$( document ).on( 'change', '#pr_pd_rows [data-pd-field="label"]', function() {
		if ( this.value === this.defaultValue ) { return; }
		pdSave( $( this ) );
	} );
	$( document ).on( 'keydown', '#pr_pd_rows [data-pd-field="label"]', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); $( this ).trigger( 'change' ); }
	} );
	$( document ).on( 'click', '#pr_pd_rows [data-pd-move]', function() {
		var $b = $( this ), $row = $b.closest( '.ecpr-pd-row' ), step = parseInt( $b.attr( 'data-pd-move' ), 10 );
		var $other = step < 0 ? $row.prev( '.ecpr-pd-row' ) : $row.next( '.ecpr-pd-row' );
		if ( ! $other.length ) { return; }
		if ( step < 0 ) { $row.insertBefore( $other ); } else { $row.insertAfter( $other ); }
		pdSave( $b, function() {
			if ( step < 0 ) { $row.insertAfter( $other ); } else { $row.insertBefore( $other ); }
		} );
	} );

	/* Sections of the store's own ( 6.0.9, P2 ): one dialog adds or changes a section ( do=own_save ) and removes it after asking in
	   the dialog ( do=own_remove ); its categories picker keeps its choice until Save section ( data-pr-local ). Refusals show in the
	   dialog, which sits above the page's toasts. */
	var ownFrom = null;
	function ownDialog() { return document.getElementById( 'pr_own_dialog' ); }
	function ownSource() { return String( $( '#pr_own_dialog input[name="pr_own_source"]:checked' ).val() || 'text' ); }
	function ownWhere() { return String( $( '#pr_own_dialog input[name="pr_own_where"]:checked' ).val() || 'all' ); }
	function ownPaint() {
		var src = ownSource();
		$( '#pr_own_dialog [data-pr-own-src]' ).each( function() { this.hidden = $( this ).attr( 'data-pr-own-src' ) !== src; } );
		$( '#pr_own_cats' ).prop( 'hidden', 'some' !== ownWhere() );
	}
	function ownError( msg, focus ) {
		$( '#pr_own_err' ).text( msg || '' ).prop( 'hidden', ! msg );
		if ( focus ) { $( focus ).trigger( 'focus' ); }
	}
	function localRows( $p ) { return ( $p.data( 'rows' ) || [] ).slice(); }
	function drawLocal( $p, rows ) {
		$p.data( 'rows', rows ).attr( 'data-pr-ids', rows.map( function( r ) { return String( r.value ); } ).join( ',' ) );
		$p.children( '.ecpr-picked, .ecpr-picked-none' ).remove();
		var $find = $p.children( '.ecpr-find' );
		if ( ! rows.length ) {
			$( '<p class="ecpr-picked-none"></p>' ).text( X.own_pick || 'Pick at least one category.' ).insertBefore( $find );
			return;
		}
		var $ul = $( '<ul class="ecpr-picked"></ul>' ).attr( 'aria-labelledby', $p.find( '.ecsd2-label' ).first().attr( 'id' ) || '' );
		$.each( rows, function( i, r ) {
			var $span = $( '<span></span>' ).text( String( r.label ) );
			if ( r.hint ) { $span.append( ' ' ).append( $( '<em></em>' ).text( String( r.hint ) ) ); }
			var $x = $( '<button type="button" class="ecpr-unpick"><span aria-hidden="true">×</span></button>' )
				.attr( 'id', $p.attr( 'id' ) + '_x' + r.value ).attr( 'data-pr-unpick', String( r.value ) )
				.attr( 'aria-label', String( X.remove_one || 'Remove %s' ).replace( '%s', String( r.label ) ) );
			$( '<li></li>' ).append( $span ).append( $x ).appendTo( $ul );
		} );
		$ul.insertBefore( $find );
	}
	function ownOpen( data, $from ) {
		var d = ownDialog();
		if ( ! d || 'function' !== typeof d.showModal ) { return; }
		data = data || {};
		ownFrom = $from && $from.length ? $from.attr( 'id' ) : null;
		var isNew = ! data.id, cats = $.isArray( data.categories ) ? data.categories : [];
		$( '#pr_own_dialog_title' ).text( String( $( d ).attr( isNew ? 'data-title-new' : 'data-title-edit' ) ) );
		$( '#pr_own_id' ).val( data.id || '' );
		$( '#pr_own_title' ).val( data.title || '' );
		$( '#pr_own_text' ).val( data.text || '' );
		$( '#pr_own_page' ).val( String( data.page || 0 ) );
		if ( null === $( '#pr_own_page' ).val() ) { $( '#pr_own_page' ).val( '0' ); }
		$( '#pr_own_dialog input[name="pr_own_source"][value="' + ( 'page' === data.source ? 'page' : 'text' ) + '"]' ).prop( 'checked', true );
		$( '#pr_own_dialog input[name="pr_own_where"][value="' + ( cats.length ? 'some' : 'all' ) + '"]' ).prop( 'checked', true );
		drawLocal( $( '#pr_own_cats' ), cats.slice() );
		$( '#pr_own_remove' ).prop( 'hidden', isNew );
		$( '#pr_own_confirm' ).prop( 'hidden', true );
		$( '#pr_own_save, #pr_own_remove_yes' ).prop( 'disabled', false ).removeAttr( 'aria-busy' );
		ownError( '' );
		ownPaint();
		d.showModal();
		$( '#pr_own_title' ).trigger( 'focus' );
	}
	/* A save or a removal: the dialog closes and the page is drawn again, then the focus goes to the section's Edit ( or Add, else
	   the add area's button, else the list's name ): the frame would put it back on whatever closing the dialog focused. */
	function ownSend( $b, data, focusId ) {
		$( '#pr_own_save, #pr_own_remove_yes' ).prop( 'disabled', true );
		$b.attr( 'aria-busy', 'true' );
		ownError( '' );
		send( data ).then( function( d ) {
			var dlg = ownDialog();
			ownFrom = null;
			if ( dlg && dlg.open ) { dlg.close(); }
			var to = ( d && d.focus ) || focusId || 'pr_pd_own_add';
			window.ecsu.saved( d, $( '<button type="button"></button>' ).attr( 'id', to ), { restoreFocus: false } ).then( function() {
				var el = document.getElementById( to ) || document.getElementById( 'pr_pd_own_add' ) || $( '#pr_pd_add button' ).get( 0 );
				if ( ! el ) {
					el = document.getElementById( 'pr_pd_rows_label' );
					if ( el ) { el.setAttribute( 'tabindex', '-1' ); }
				}
				if ( el ) { el.focus(); }
			} );
		}, function( msg ) {
			$( '#pr_own_save, #pr_own_remove_yes' ).prop( 'disabled', false );
			$b.removeAttr( 'aria-busy' );
			ownError( msg );
		} );
	}
	$( document ).on( 'click', '#ecsu [data-pd-own-add]', function() { ownOpen( {}, $( this ) ); } );
	$( document ).on( 'click', '#ecsu [data-pd-own-edit]', function() {
		var data = {};
		try { data = JSON.parse( $( this ).closest( '.ecpr-pd-row' ).attr( 'data-pd-own' ) || '{}' ) || {}; } catch ( e ) { data = {}; }
		ownOpen( data, $( this ) );
	} );
	/* A refusal shown in the dialog goes as soon as something in it changes. */
	$( document ).on( 'input change', '#pr_own_dialog input, #pr_own_dialog textarea, #pr_own_dialog select', function() {
		if ( ! $( '#pr_own_err' ).prop( 'hidden' ) ) { ownError( '' ); }
	} );
	$( document ).on( 'change', '#pr_own_dialog input[name="pr_own_source"], #pr_own_dialog input[name="pr_own_where"]', function() {
		ownPaint();
		if ( 'pr_own_where' === this.name && 'some' === ownWhere() ) { $( '#pr_own_cats_q' ).trigger( 'focus' ); }
	} );
	/* Enter in the name saves; the text box keeps Enter for its lines. */
	$( document ).on( 'keydown', '#pr_own_title', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); $( '#pr_own_save' ).trigger( 'click' ); }
	} );
	$( document ).on( 'click', '#pr_own_save', function() {
		var title = String( $( '#pr_own_title' ).val() || '' ).trim(), src = ownSource(), page = parseInt( $( '#pr_own_page' ).val(), 10 ) || 0;
		var text = String( $( '#pr_own_text' ).val() || '' ), some = 'some' === ownWhere(), cats = some ? localRows( $( '#pr_own_cats' ) ) : [];
		if ( ! title ) { ownError( X.own_title || 'Give the section a name.', '#pr_own_title' ); return; }
		if ( 'text' === src && ! text.trim() ) { ownError( X.own_text || 'Write what the section says, or pick a page.', '#pr_own_text' ); return; }
		if ( 'page' === src && ! page ) { ownError( X.own_page || 'Pick a published page.', '#pr_own_page' ); return; }
		if ( some && ! cats.length ) { ownError( X.own_pick || 'Pick at least one category.', '#pr_own_cats_q' ); return; }
		var id = String( $( '#pr_own_id' ).val() || '' );
		ownSend( $( this ), {
			do: 'own_save',
			own: JSON.stringify( { id: id, title: title, source: src, text: text, page: page, categories: cats.map( function( r ) { return parseInt( r.value, 10 ); } ) } )
		}, id ? 'pr_pd_' + id + '_edit' : '' );
	} );
	$( document ).on( 'click', '#pr_own_remove', function() {
		var $t = $( '#pr_own_confirm_text' );
		$t.text( String( $t.attr( 'data-words' ) || '%s' ).replace( '%s', String( $( '#pr_own_title' ).val() || '' ).trim() ) );
		$( this ).prop( 'hidden', true );
		$( '#pr_own_confirm' ).prop( 'hidden', false );
		$( '#pr_own_remove_no' ).trigger( 'focus' );
	} );
	$( document ).on( 'click', '#pr_own_remove_no', function() {
		$( '#pr_own_confirm' ).prop( 'hidden', true );
		$( '#pr_own_remove' ).prop( 'hidden', false ).trigger( 'focus' );
	} );
	$( document ).on( 'click', '#pr_own_remove_yes', function() {
		ownSend( $( this ), { do: 'own_remove', value: String( $( '#pr_own_id' ).val() || '' ) }, 'pr_pd_own_add' );
	} );
	/* Closed without saving: the focus goes back to what opened it. */
	document.addEventListener( 'close', function( e ) {
		if ( ! e.target || 'pr_own_dialog' !== e.target.id || ! ownFrom ) { return; }
		var back = document.getElementById( ownFrom );
		ownFrom = null;
		if ( back ) { back.focus(); }
	}, true );

	/* Custom level: open Customize. */
	$( document ).on( 'click', '#ecsu [data-pr-custom]', function() {
		var fold = document.getElementById( 'pr_inquiry_custom' );
		if ( fold ) { fold.open = true; $( fold ).find( 'summary' ).trigger( 'focus' ); }
	} );

	/* Folds keep their state when the page is drawn again. */
	function kept() {
		try { return JSON.parse( window.sessionStorage.getItem( KEEP ) || '{}' ) || {}; } catch ( e ) { return {}; }
	}
	/* toggle does not bubble: listen while it goes down. */
	document.addEventListener( 'toggle', function( e ) {
		var el = e.target;
		if ( ! el || ! el.matches || ! el.matches( '#ecsu details[data-pr-keep]' ) || ! el.id ) { return; }
		var all = kept();
		all[ el.id ] = el.open ? 1 : 0;
		try { window.sessionStorage.setItem( KEEP, JSON.stringify( all ) ); } catch ( err ) { /* private mode */ }
	}, true );
	function restore() {
		var all = kept();
		$( '#ecsu details[data-pr-keep]' ).each( function() {
			if ( Object.prototype.hasOwnProperty.call( all, this.id ) ) { this.open = !! all[ this.id ]; }
		} );
	}

	/* The picture for products without a photo ( the media library ). */
	var frame = null;
	$( document ).on( 'click', '#pr_image_pick', function() {
		var $b = $( this );
		if ( ! window.wp || ! window.wp.media ) { return; }
		if ( ! frame ) {
			frame = window.wp.media( { title: X.image_title || 'Choose a picture', button: { text: X.image_use || 'Use this picture' }, library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function() {
				var a = frame.state().get( 'selection' ).first().toJSON();
				run( $( '#pr_image_pick' ), { do: 'set', key: 'ec_option_product_image_default', value: String( a.url || '' ) } );
			} );
		}
		frame.open();
		$b.blur();
	} );

	/* Pickers: chosen rows as chips, a search that asks the store as you type. */
	var findTimer = 0, findSeq = 0;
	function picker( el ) { return $( el ).closest( '.ecpr-picker' ); }
	function ids( $p ) { return String( $p.attr( 'data-pr-ids' ) || '' ).split( ',' ).filter( function( id ) { return '' !== id; } ); }
	/* The list is kept on the picker at once, so a second quick change starts from the first. */
	function savePicked( $p, list, $el ) {
		var key = String( $p.attr( 'data-pr-key' ) );
		$p.attr( 'data-pr-ids', list.join( ',' ) );
		run( $el, { do: 'set', key: key, value: list.join( ',' ) }, null, null, key );
	}
	function closeList( $p ) {
		$p.find( '.ecpr-find-list' ).prop( 'hidden', true ).empty();
		$p.find( '.ecpr-find-q' ).attr( 'aria-expanded', 'false' ).removeAttr( 'aria-activedescendant' );
	}
	function active( $p, $opt ) {
		$p.find( '.ecpr-find-opt' ).removeClass( 'is-active' ).attr( 'aria-selected', 'false' );
		if ( ! $opt || ! $opt.length ) { $p.find( '.ecpr-find-q' ).removeAttr( 'aria-activedescendant' ); return; }
		$opt.addClass( 'is-active' ).attr( 'aria-selected', 'true' );
		$p.find( '.ecpr-find-q' ).attr( 'aria-activedescendant', $opt.attr( 'id' ) );
		var list = $opt.parent()[ 0 ], o = $opt[ 0 ];
		if ( o.offsetTop < list.scrollTop ) { list.scrollTop = o.offsetTop; } else if ( o.offsetTop + o.offsetHeight > list.scrollTop + list.clientHeight ) { list.scrollTop = o.offsetTop + o.offsetHeight - list.clientHeight; }
	}
	function find( $p ) {
		var $q = $p.find( '.ecpr-find-q' ), $list = $p.find( '.ecpr-find-list' ), term = String( $q.val() || '' ), mine = ++findSeq;
		$list.prop( 'hidden', false ).html( '<li class="ecpr-find-none" role="presentation"></li>' ).find( 'li' ).text( X.searching || 'Searching…' );
		$q.attr( 'aria-expanded', 'true' );
		send( { do: 'find', kind: String( $p.attr( 'data-pr-picker' ) ), value: term } ).then( function( d ) {
			if ( mine !== findSeq ) { return; }
			var have = ids( $p ), multi = '1' === $p.attr( 'data-pr-multi' ), rows = ( d.rows || [] ).filter( function( r ) { return ! multi || have.indexOf( String( r.value ) ) < 0; } );
			$list.empty();
			if ( ! rows.length ) {
				var words = ( d.rows || [] ).length ? ( X.all_picked || 'Everything that matches is already chosen.' ) : String( X.no_match || 'Nothing matches “%s”.' ).replace( '%s', term );
				$( '<li class="ecpr-find-none" role="presentation"></li>' ).text( words ).appendTo( $list );
				return;
			}
			$.each( rows, function( i, r ) {
				var $li = $( '<li class="ecpr-find-opt" role="option" aria-selected="false"></li>' ).attr( 'id', $list.attr( 'id' ) + '_' + i ).attr( 'data-value', String( r.value ) );
				$( '<b></b>' ).text( String( r.label ) ).appendTo( $li );
				if ( r.hint ) { $( '<small></small>' ).text( String( r.hint ) ).appendTo( $li ); }
				$li.appendTo( $list );
			} );
			active( $p, $list.find( '.ecpr-find-opt' ).first() );
		}, function( msg ) { if ( mine === findSeq ) { closeList( $p ); toast( msg, 'error' ); } } );
	}
	function choose( $p, $opt ) {
		var value = String( $opt.attr( 'data-value' ) ), list = '1' === $p.attr( 'data-pr-multi' ) ? ids( $p ).concat( [ value ] ) : [ value ];
		closeList( $p );
		$p.find( '.ecpr-find-q' ).val( '' );
		if ( $p.is( '[data-pr-local]' ) ) {
			drawLocal( $p, localRows( $p ).concat( [ { value: value, label: $opt.children( 'b' ).text(), hint: $opt.children( 'small' ).text() } ] ) );
			if ( 'function' === typeof ownError && $p.closest( '#pr_own_dialog' ).length ) { ownError( '' ); }
			/* The focus stays in the search box for the next pick; the list opens again as they type or press Down. */
			$p.data( 'quiet', true );
			$p.find( '.ecpr-find-q' ).trigger( 'focus' );
			$p.data( 'quiet', false );
			return;
		}
		savePicked( $p, list, $p.find( '.ecpr-find-q' ) );
	}
	$( document ).on( 'focus', '#ecsu .ecpr-find-q', function() {
		var $p = picker( this );
		if ( $p.data( 'quiet' ) ) { return; }
		if ( $p.find( '.ecpr-find-list' ).prop( 'hidden' ) ) { find( $p ); }
	} );
	$( document ).on( 'input', '#ecsu .ecpr-find-q', function() {
		var $p = picker( this );
		clearTimeout( findTimer );
		findTimer = setTimeout( function() { find( $p ); }, 220 );
	} );
	$( document ).on( 'keydown', '#ecsu .ecpr-find-q', function( e ) {
		var $p = picker( this ), $opts = $p.find( '.ecpr-find-opt' ), $on = $opts.filter( '.is-active' ), i = $opts.index( $on );
		if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
			e.preventDefault();
			if ( $p.find( '.ecpr-find-list' ).prop( 'hidden' ) ) { find( $p ); return; }
			if ( ! $opts.length ) { return; }
			active( $p, $opts.eq( 'ArrowDown' === e.key ? Math.min( i + 1, $opts.length - 1 ) : Math.max( i - 1, 0 ) ) );
		} else if ( 'Enter' === e.key ) {
			e.preventDefault();
			if ( $on.length ) { choose( $p, $on ); }
		} else if ( 'Escape' === e.key ) {
			if ( ! $p.find( '.ecpr-find-list' ).prop( 'hidden' ) ) { e.preventDefault(); e.stopPropagation(); closeList( $p ); }
		} else if ( 'Tab' === e.key ) {
			closeList( $p );
		}
	} );
	$( document ).on( 'mousedown', '#ecsu .ecpr-find-opt', function( e ) {
		e.preventDefault();
		choose( picker( this ), $( this ) );
	} );
	$( document ).on( 'mousedown focusin', function( e ) {
		$( '#ecsu .ecpr-picker' ).each( function() {
			if ( ! this.contains( e.target ) ) { closeList( $( this ) ); }
		} );
	} );
	$( document ).on( 'click', '#ecsu [data-pr-unpick]', function() {
		var $b = $( this ), $p = picker( this ), gone = String( $b.attr( 'data-pr-unpick' ) );
		var $next = $b.closest( 'li' ).next( 'li' ).find( '[data-pr-unpick]' );
		if ( $p.is( '[data-pr-local]' ) ) {
			var nextId = $next.attr( 'id' );
			drawLocal( $p, localRows( $p ).filter( function( r ) { return String( r.value ) !== gone; } ) );
			if ( nextId && document.getElementById( nextId ) ) { $( document.getElementById( nextId ) ).trigger( 'focus' ); } else { $p.find( '.ecpr-find-q' ).trigger( 'focus' ); }
			return;
		}
		$b.closest( 'li' ).remove();
		if ( $next.length ) { $next.trigger( 'focus' ); } else { $p.find( '.ecpr-find-q' ).trigger( 'focus' ); }
		savePicked( $p, ids( $p ).filter( function( id ) { return id !== gone; } ), $p.find( '.ecpr-find-q' ) );
	} );

	/* 6.0.7 ( D15 ): Page sizes and Price ranges open in dialogs holding their list screens' own editors ( settings-lists-v2.js ),
	   printed once in the footer. Those editors show their toasts and their confirm box ( Suggest ranges ) on the page itself, which
	   sits under an open modal dialog, so both move into the dialog while it is open. A price range not saved keeps the dialog open
	   until it is saved or closed without saving; a change draws the page again when the dialog closes. */
	var LISTS = '#ecpr_sizes_dialog, #ecpr_prices_dialog', listChanged = false;
	function frontOf( dialog ) {
		[ 'ecv2-toast-container', 'ecv2-confirm-dialog' ].forEach( function( id ) {
			var el = document.getElementById( id );
			if ( el && el.parentNode !== dialog ) { dialog.appendChild( el ); }
		} );
	}
	function openDialog() {
		return $( LISTS ).filter( function() { return this.open; } )[ 0 ];
	}
	function keepConfirmInFront() {
		if ( keepConfirmInFront.done || 'function' !== typeof window.ecv2_show_confirm ) { return; }
		keepConfirmInFront.done = true;
		var shown = window.ecv2_show_confirm;
		window.ecv2_show_confirm = function() {
			var answer = shown.apply( this, arguments ), d = openDialog();
			if ( d ) { frontOf( d ); }
			return answer;
		};
	}
	function openList( id ) {
		var d = document.getElementById( id );
		if ( ! d || 'function' !== typeof d.showModal ) { return; }
		if ( ! d.open ) { d.showModal(); }
		keepConfirmInFront();
		frontOf( d );
	}
	function priceUnsaved() {
		return !! ( window.ecpp && 'function' === typeof window.ecpp.dirty && window.ecpp.dirty() );
	}
	function askPrices( e ) {
		if ( ! priceUnsaved() ) { return; }
		e.preventDefault();
		$( '#ecpp_unsaved' ).prop( 'hidden', false ).find( '[data-ecpp-discard]' ).trigger( 'focus' );
	}
	/* setup-v2.js opens a dialog from its button; this keeps the toasts and the confirm box in front of it. */
	$( document ).on( 'click', '#ecsu [data-ecsu-open="ecpr_sizes_dialog"], #ecsu [data-ecsu-open="ecpr_prices_dialog"]', function() {
		var id = String( $( this ).attr( 'data-ecsu-open' ) );
		setTimeout( function() { openList( id ); }, 0 );
	} );
	$( '#ecpr_prices_dialog' ).on( 'ecsu:dialog-closing', askPrices ).each( function() {
		this.addEventListener( 'cancel', askPrices ); /* Escape */
	} );
	$( document ).on( 'click', '#ecpr_prices_dialog [data-ecpp-discard]', function() {
		if ( window.ecpp && 'function' === typeof window.ecpp.reset ) { window.ecpp.reset(); }
		$( '#ecpp_unsaved' ).prop( 'hidden', true );
		document.getElementById( 'ecpr_prices_dialog' ).close();
	} );
	$( '#ecpp' ).on( 'ecpp:saved', function() { listChanged = true; $( '#ecpp_unsaved' ).prop( 'hidden', true ); } );
	$( '#ecperpage' ).on( 'ecperpage:changed', function() { listChanged = true; } );
	$( LISTS ).each( function() {
		var d = this;
		d.addEventListener( 'close', function() {
			[ 'ecv2-toast-container', 'ecv2-confirm-dialog' ].forEach( function( id ) {
				var el = document.getElementById( id );
				if ( el && el.parentNode === d ) { document.body.appendChild( el ); }
			} );
			/* The address no longer names the dialog, so the admin search ( or a link ) naming it again opens it again. */
			if ( '#' + d.id === window.location.hash && window.history && window.history.replaceState ) {
				window.history.replaceState( null, '', window.location.href.replace( /#.*$/, '' ) );
			}
			if ( listChanged && window.ecsu && 'function' === typeof window.ecsu.refresh ) {
				listChanged = false;
				window.ecsu.refresh( { restoreFocus: false } );
			}
		} );
	} );
	/* An address ending #ecpr_sizes_dialog or #ecpr_prices_dialog opens it ( the admin search, Worth a look, old links ). */
	function fromHash() {
		var h = String( window.location.hash || '' ).replace( /^#/, '' );
		if ( 'ecpr_sizes_dialog' === h || 'ecpr_prices_dialog' === h ) { openList( h ); }
	}
	$( window ).on( 'hashchange', fromHash );

	$( document ).on( 'ecsu:redrawn', restore );

	$( function() {
		restore();
		fromHash();
		/* Back from a Worth a look fix ( admin-post ): say so, and tidy the address. */
		var done = /[?&]pr_done=([a-z_]+)/.exec( window.location.search );
		if ( done ) {
			if ( 'failed' === done[ 1 ] ) { toast( T.failed || 'The request failed.', 'error' ); } else { toast( X.done || 'Done.' ); }
			if ( window.history && window.history.replaceState ) {
				window.history.replaceState( null, '', window.location.href.replace( /([?&])pr_done=[a-z_]+&?/, '$1' ).replace( /[?&]$/, '' ) );
			}
		}
	} );
}( jQuery ) );
