/* WP EasyCart Admin — Products › Add product, the product builder ( 6.0.7, guided setup Part 1, D5 / D6 / D7 / D19–D21 ).
   One question first, "What are you selling?", matched in the browser against the kinds and everyday things ( nothing typed is
   sent anywhere ), a short guide when nothing matches, then only the steps that kind needs, with the product page drawn beside them.
   Nothing is saved until Create, which posts everything to ecv2_product_builder in one request. Data: window.wpecBuilder
   ( wp_easycart_admin_product_builder::data() ). Versions can reuse the store's saved option sets, modifiers attach its saved ones
   ( Pro ), and both can be built in the option set builder ( the slideout, ecosv2_open(); its ecosv2:created adds the new set here ).
   Saved option sets, modifiers and categories are searchable lists ( comboboxes ): the page gets the most used ones and asks the
   server for the rest as the seller types, so a store with a thousand of each works the same.
   Quick start ( 6.0.7 review, Matt: existing users want to build a product without answering questions ): once the store has
   3 active products the page offers Like one of your products, Your usual and Start blank above the question ( B.quick ); a
   quick start goes straight to the name, price, photos and description, the rest a summary line whose parts each open their
   step, and Enter in a box creates. Each person's last start is kept ( D4 ). */
( function( $ ) {
	'use strict';

	var B = window.wpecBuilder;
	var app = document.getElementById( 'ecpb_app' );
	if ( ! B || ! app ) {
		return;
	}
	var T = B.i18n || {};
	var PLAN = B.plan || { pro: false, limit: 2 };
	var KINDS = B.kinds || [];
	var CLOSEST = B.closest || [];
	var GUIDE = [ 'ships', 'dl', 'access', 'attend', 'bills' ];

	/* Saved option sets, modifiers and categories seen so far, in the order first seen ( the page's most used ones lead ). */
	var SAVED = B.saved || {}, CATS = B.categories || {};
	var CACHE = { versions: {}, modifiers: {}, cats: {}, tax: {}, prods: {} }, ORDER = { versions: [], modifiers: [], cats: [], tax: [], prods: [] };
	var Q = B.quick || {};
	function remember( kind, list ) {
		( list || [] ).forEach( function( x ) {
			if ( ! x || ! x.id ) { return; }
			if ( ! CACHE[ kind ][ x.id ] ) { ORDER[ kind ].push( 'tax' === kind ? String( x.id ) : +x.id ); }
			CACHE[ kind ][ x.id ] = x;
		} );
	}
	remember( 'versions', SAVED.versions );
	remember( 'modifiers', SAVED.modifiers );
	remember( 'cats', ( CATS.popular || [] ).concat( CATS.chosen || [] ) );
	remember( 'prods', Q.recent );
	var POPULAR_CATS = ( CATS.popular || [] ).map( function( c ) { return +c.id; } );
	/* The store's brands for the brand box after a quick start ( a name not in the list is made with the product ). */
	var BRANDS = ( B.brands || [] ).slice();
	function brandByName( name ) {
		var n = String( name || '' ).trim().toLowerCase();
		for ( var i = 0; i < BRANDS.length; i++ ) { if ( String( BRANDS[ i ].name ).toLowerCase() === n ) { return BRANDS[ i ]; } }
		return null;
	}

	var S = blank();
	function blank() {
		return {
			kind: '', label: '', how: '', query: '', browse: false, guide: {}, guideOn: false,
			ships: false, dl: false, access: false, bills: false, pay: 'once', trial: '',
			name: '', price: '', compare: '', sku: '', images: [], vimgOn: false, vimgs: {}, slug: '', slugEdit: false, slugOpen: false, names: null,
			desc: '', aiBusy: false, aiError: '', reviews: !! ( B.reviews && B.reviews.on ),
			file: '', fileName: '', downloads: '', days: '',
			pages: {}, newPages: [], pageResults: null, pageQuery: '', pageBusy: false,
			when: '', where: '', release: '', weeks: '', inputs: {},
			bookModel: '', bookLength: '60', bookPlaces: '1', bookUnit: 'hour', bookNights: '1', bookDate: '', bookTime: '10:00', /* 6.0.8 */
			amounts: [ 25, 50, 100 ], min: '', phrase: '',
			opts: [], pick: {}, mods: [], vedit: '',
			stock: 'none', qty: '', stockSet: false, stockBack: 'none', vdata: {}, vfill: '', vfillVal: '',
			weight: '', length: '', width: '', height: '', sizeOn: false, own: false,
			taxable: true, vat: true, taxClass: 'standard', tic: '', ticDesc: '', ticSet: false,
			active: true, store: true, cats: {}, newCats: [],
			quick: '', from: null, usualWords: '', full: false, open: {}, left: [], notes: [], addons: [], copyInputs: [], brand: null, copying: '', copyError: '',
			dirty: false, busy: false, error: '', errorField: '',
			lockAt: null, showMissing: false, missSay: false
		};
	}

	/* ---- helpers ---- */
	/* Every option and choice has an id, so the data typed for a variation ( its SKU, price, weight, stock ) and a choice's photos
	   stay with it when options or choices are moved or renamed. */
	var SEQ = 0;
	function uid( p ) { SEQ++; return ( p || 'v' ) + SEQ; }
	function vkey( v ) { return v.map( function( x ) { return x.id; } ).sort().join( '|' ); }
	function names( v ) { return v.map( function( x ) { return x.n; } ); }
	/* What a box takes: whole numbers for counts, a number with one decimal mark for money and sizes. */
	function digits( s ) { return String( s || '' ).replace( /[^0-9]/g, '' ); }
	function decimal( s ) { var t = String( s || '' ).replace( /[^0-9.,]/g, '' ), at = t.search( /[.,]/ ); return at < 0 ? t : t.slice( 0, at + 1 ) + t.slice( at + 1 ).replace( /[.,]/g, '' ); }
	function esc( s ) {
		return String( null == s ? '' : s ).replace( /[&<>"']/g, function( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } );
	}
	/* A count in the admin's language ( 1,009 ). */
	function countText( n ) { try { return Number( n ).toLocaleString( document.documentElement.lang || undefined ); } catch ( e ) { return String( n ); } }
	function f( str ) {
		var args = Array.prototype.slice.call( arguments, 1 ), i = 0;
		return String( str || '' ).replace( /%(\d+\$)?[sd]/g, function( m, pos ) { var v = pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ]; return null == v ? '' : v; } );
	}
	function money( amount ) {
		var m = B.money || {}, dec = null == m.decimals ? 2 : m.decimals;
		var n = Math.abs( +amount || 0 ).toFixed( dec ).split( '.' );
		var whole = n[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, m.group || ',' );
		var num = whole + ( dec > 0 ? ( m.dec || '.' ) + n[ 1 ] : '' );
		var sym = m.symbol || '$', sp = m.space ? ' ' : '';
		var out = ( m.left || m.before ) ? sym + sp + num : num + sp + sym;
		if ( m.code ) { out += ' ' + m.code; }
		return ( +amount < 0 ? '-' : '' ) + out;
	}
	function num( v ) { var n = parseFloat( String( v || '' ).replace( ',', '.' ) ); return isNaN( n ) ? 0 : n; }
	function andJoin( list ) { if ( list.length < 2 ) { return list.join( '' ); } return list.slice( 0, -1 ).join( ', ' ) + ' ' + ( T.and || 'and' ) + ' ' + list[ list.length - 1 ]; }
	function kindById( id ) {
		for ( var i = 0; i < KINDS.length; i++ ) { if ( KINDS[ i ].id === id ) { return KINDS[ i ]; } }
		for ( var j = 0; j < CLOSEST.length; j++ ) { if ( CLOSEST[ j ].id === id ) { return CLOSEST[ j ]; } }
		return null;
	}
	function kind() { return S.kind ? kindById( S.kind ) : null; }
	function kindLabel() { var k = kind(); return S.label || ( k ? k.name : '' ); }
	function groupName( key ) { var g = ( B.groups || [] ).filter( function( x ) { return x[ 0 ] === key; } )[ 0 ]; return g ? g[ 1 ] : ''; }

	/* What needs Pro, in two parts ( #774: Every month on a membership hid every step behind a lock that blamed the kind, and only
	   Start over got out ). The kind itself ( its own type, or its own download or billing ): no steps, the "Selling …" note. A part the
	   seller turned on later ( a download, billing every month or year ): the steps stay, that step says it is part of the plan with
	   the trial or plans, it can be turned back, and only Create waits ( featPro(), missing() ). */
	function kindNeedsPro( k ) {
		return kindIsPro( k || kind() || {} );
	}
	function featPro() {
		var k = kind() || {}, out = [];
		if ( PLAN.pro || kindIsPro( k ) ) { return out; }
		if ( S.dl ) { out.push( { key: 'dl', what: T.mix_dl, upsell: 'downloads|', focus: 'lock_dl' } ); }
		if ( S.bills ) { out.push( { key: 'bills', what: T.mix_bills, upsell: 'subscriptions|', focus: 'lock_bills' } ); }
		return out;
	}
	function featLock( key ) {
		var x = featPro().filter( function( p ) { return p.key === key; } )[ 0 ];
		return x ? lockNote( x.what, x.upsell, x.focus ) : '';
	}
	function lockNote( what, upsell, focus ) {
		var update = 'update' === PLAN.state, fk = focus ? ' data-focus="' + esc( focus ) + '"' : '';
		var btn = update ? '<a class="ecv2-btn" href="' + esc( PLAN.url ) + '"' + fk + '>' + esc( PLAN.words ) + '</a>' : '<button type="button" class="ecv2-btn" data-act="upsell" data-v="' + esc( upsell || 'products|' ) + '" aria-haspopup="dialog"' + fk + '>' + esc( PLAN.words ) + '</button>';
		return '<div class="ecpb-note is-lock">' + planChip() + '<span>' + esc( f( update ? T.lock_update : T.lock, what, PLAN.plan || 'Pro' ) ) + '</span>' + btn + '</div>';
	}
	/* Every Pro marker is this chip ( 6.0.7 review, Matt: the grey tag on eBook, Gift card … read as a label ), in the plan's words
	   ( Pro/Premium with no license, Pro on a trial: wp_easycart_admin_edition::badge() ). */
	function planChip() { return '<span class="ecpb-chip-plan">' + esc( PLAN.plan || 'Pro' ) + '</span>'; }
	/* A control that needs Pro, on a store without it ( 6.0.7 review, Matt: a Pro kind, a locked switch, a guide answer or Per variation
	   looked like they worked ): a press opens the plans ( the upsell popup, the free trial first on a Free store ) and changes nothing.
	   Where only a newer WP EasyCart PRO is missing it never offers the plans: the press says so beside the control, with the Update
	   link, as lockNote() does ( lockHere() ). at = where that note goes, what = what needs it. */
	function proAct( upsell, at, what ) {
		if ( 'update' === PLAN.state ) { return ' data-act="proupd" data-v="' + esc( at ) + '" data-what="' + esc( what ) + '"'; }
		return ' data-act="upsell" data-v="' + esc( upsell ) + '" aria-haspopup="dialog"';
	}
	function lockHere( at ) { return S.lockAt && S.lockAt.at === at ? lockNote( S.lockAt.what, '', 'lockupd' ) : ''; }
	/* What each locked part opens in the plans. */
	var FEAT_UPSELL = { dl: 'downloads|', bills: 'subscriptions|' };
	function kindIsPro( k ) { return !! ( k && ( k.base || +k.dl || +k.bills || +k.book_only ) ); }
	/* 6.0.8: bookings ( WP EasyCart PRO 6.0.8, licensed ). A kind with book is a booking product while they are on; one with book_only needs them. */
	function bookingOn() { return '1' === String( ( B.bookings || {} ).on ); }
	function booking( k ) { return !! ( k && k.book && bookingOn() ); }
	/* The bookings switch ( 6.0.8 ): bookings are off on most stores. The booking-only kinds then leave the lists but search still finds
	   them, and every booking kind offers Turn on bookings ( a Free store then sees the plan, as before ). */
	function bookingOff() { return '0' === String( ( B.bookings || {} ).switched ); }
	function listed( k ) { return !! k && ! ( +k.book_only && bookingOff() ); }
	function bookDefaults( k ) {
		/* Places, the day and the time come from the calendar: no stock count, no boxes to type them in. */
		S.stock = 'none'; S.qty = ''; S.inputs = {};
		S.bookModel = k.book; S.bookPlaces = 'sessions' === k.book ? ( 'tickets' === k.id ? '40' : '10' ) : '1';
	}
	function bookNote( focus, only ) {
		var b = B.bookings || {};
		if ( bookingOff() ) {
			var act = '1' === String( b.can ) ? '<button type="button" class="ecv2-btn" data-act="bookon" data-focus="' + esc( focus || 'bookon' ) + '"' + ( S.bookBusy ? ' disabled aria-busy="true"' : '' ) + '>' + esc( S.bookBusy ? T.book_turning_on : T.book_turn_on ) + '</button>' : '<span class="ecpb-muted">' + esc( T.book_ask ) + '</span>';
			return '<div class="ecpb-note is-book"><span class="ecpb-book-ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span><span>' + esc( only ? T.book_off_only : T.book_off ) + '</span>' + act + ( S.bookErr ? '<span class="ecpb-book-err" role="alert">' + esc( S.bookErr ) + '</span>' : '' ) + '</div>';
		}
		if ( PLAN.pro && 'update' === b.state ) {
			return '<div class="ecpb-note is-lock">' + planChip() + '<span>' + esc( T.book_update ) + '</span><a class="ecv2-btn" href="' + esc( b.url || PLAN.url ) + '"' + ( focus ? ' data-focus="' + esc( focus ) + '"' : '' ) + '>' + esc( T.book_update_btn ) + '</a></div>';
		}
		return lockNote( T.book_what, 'bookings|models', focus );
	}
	function kindUpsellOf( k ) {
		if ( +k.book_only ) { return 'bookings|models'; }
		if ( 'giftcard' === k.base ) { return 'giftcards|'; }
		if ( 'preorder' === k.base || 'restaurant' === k.base ) { return 'locations|'; }
		if ( k.base ) { return 'products|advanced'; }
		return +k.dl ? 'downloads|' : 'subscriptions|';
	}
	var LOCK_SVG = '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>';
	/* The steps drawn, for the tracker at the top ( 6.0.7 review, Matt: visual cues, easy to follow ). */
	var STEPS = [];
	function step( state, n, title, hint, body, key ) {
		if ( key ) { STEPS.push( { key: key, n: n, title: title, state: state } ); }
		return '<li class="ecpb-step is-' + state + '"' + ( key ? ' data-step="' + esc( key ) + '" id="ecpb_step_' + esc( key ) + '"' : '' ) + '><span class="ecpb-step-n" aria-hidden="true">' + ( 'done' === state ? '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>' : n ) + '</span><div class="ecpb-step-b"><h2 class="ecpb-step-t">' + esc( title ) + '</h2>' + ( hint ? '<p class="ecpb-step-hint">' + hint + '</p>' : '' ) + ( body || '' ) + '</div></li>';
	}
	function check( key, on, label, attrs ) {
		return '<label class="ecpb-check"><input type="checkbox" data-chg="' + esc( key ) + '"' + ( on ? ' checked' : '' ) + ( attrs || '' ) + '> <span>' + esc( label ) + '</span></label>';
	}
	function field( key, value, label, attrs, cls ) {
		return '<input class="ecpb-input' + ( cls ? ' ' + cls : '' ) + '" data-f="' + esc( key ) + '" value="' + esc( value ) + '" aria-label="' + esc( label ) + '"' + ( attrs || '' ) + '>';
	}
	function moneyField( key, value, label, big, more ) {
		var m = B.money || {}, sym = esc( m.symbol || '$' ), input = field( key, value, label, ' inputmode="decimal" placeholder="0' + ( ( m.decimals || 0 ) > 0 ? esc( m.dec || '.' ) + '00' : '' ) + '"' + ( more || '' ), 'is-num' + ( big ? ' is-price' : '' ) );
		return '<span class="ecpb-money' + ( big ? ' is-price' : '' ) + '">' + ( ( m.left || m.before ) ? '<span class="ecpb-sym">' + sym + '</span>' + input : input + '<span class="ecpb-sym">' + sym + '</span>' ) + '</span>';
	}

	/* ---- searchable lists ( 6.0.7 review, Matt: "consider a store with 1k options" ) ----
	   An ARIA combobox: focus shows the most used, typing filters what the page knows and, while the store has more than that, asks
	   the server ( do=sets for option sets and modifiers, do=cats ); arrows move, Enter picks, Escape closes. The list is drawn on its
	   own, so typing never redraws the page. Categories add a new one from the same box. */
	var CB = {};
	function cbState( id ) { return CB[ id ] || ( CB[ id ] = { q: '', items: [], active: -1, moved: false, seq: 0, timer: null, busy: false, open: false, quiet: false, asked: {} } ); }
	function cbKind( id ) { return 'sets' === id ? 'versions' : ( 'mods' === id ? 'modifiers' : ( 'tax' === id ? 'tax' : ( 'prods' === id ? 'prods' : 'cats' ) ) ); }
	function cbTotal( id ) { var k = cbKind( id ); if ( 'tax' === k ) { return ( B.tax || {} ).search ? 1e9 : 0; } if ( 'prods' === k ) { return +( Q.total || 0 ); } return 'cats' === k ? +( CATS.total || 0 ) : +( ( SAVED.counts || {} )[ k ] || 0 ); }
	function cbTaken( id ) {
		if ( 'tax' === id || 'prods' === id ) { return []; }
		if ( 'sets' === id ) { return S.opts.filter( function( o ) { return o.set; } ).map( function( o ) { return +o.set; } ); }
		if ( 'mods' === id ) { return []; } /* 6.0.8: a modifier can go on twice, so the list keeps the ones added and marks them */
		return Object.keys( S.cats ).filter( function( c ) { return S.cats[ c ]; } ).map( Number );
	}
	function cbWords( x ) {
		return ( x.name + ' ' + ( x.sample || '' ) + ' ' + ( x.kind || '' ) + ' ' + ( x.parent || '' ) + ' ' + ( x.desc || '' ) + ' ' + ( x.vals ? x.vals.map( function( v ) { return v.n; } ).join( ' ' ) : '' ) ).toLowerCase();
	}
	function cbLocal( id ) {
		var st = cbState( id ), kind = cbKind( id ), q = st.q.trim().toLowerCase(), taken = cbTaken( id );
		var rank = function( x ) { var n = String( x.name || '' ).trim().toLowerCase(); return n === q ? 0 : ( 0 === n.indexOf( q ) ? 1 : 2 ); };
		var out = ORDER[ kind ].map( function( x ) { return CACHE[ kind ][ x ]; } ).filter( function( x ) { return x && taken.indexOf( +x.id ) < 0 && ( ! q || cbWords( x ).indexOf( q ) > -1 ); } );
		if ( ! q && 'tax' === kind ) { rank = function( x ) { return x.sug ? 0 : 1; }; } /* Avalara's suggestions for the product's name first */
		return q || 'tax' === kind ? out.map( function( x, i ) { return [ rank( x ), i, x ]; } ).sort( function( a, b ) { return a[ 0 ] - b[ 0 ] || a[ 1 ] - b[ 1 ]; } ).map( function( r ) { return r[ 2 ]; } ) : out;
	}
	function cbExact( q ) {
		q = q.trim().toLowerCase();
		var same = function( name ) { return String( name || '' ).trim().toLowerCase() === q; };
		return S.newCats.some( same ) || ORDER.cats.some( function( id ) { return CACHE.cats[ id ] && same( CACHE.cats[ id ].name ); } );
	}
	function cbOptions( id ) {
		var st = cbState( id ), q = st.q.trim();
		var out = st.items.map( function( x ) { return { v: String( x.id ), x: x }; } );
		if ( 'cats' === id && q && ! cbExact( q ) && ! st.busy ) { out.push( { v: 'new', x: null } ); }
		/* A tax code typed as it is ( any code the service knows, listed or not ). */
		if ( 'tax' === id && /^[A-Za-z0-9]{2,16}$/.test( q ) && ! st.busy && ! st.items.some( function( x ) { return String( x.name ).toUpperCase() === q.toUpperCase(); } ) ) { out.push( { v: 'code:' + q.toUpperCase(), x: null } ); }
		return out;
	}
	function cbItem( id, o ) {
		var x = o.x, q = cbState( id ).q.trim();
		if ( ! x ) { return '<b>' + esc( f( 'tax' === id ? T.tax_use_code : T.cat_create, 'tax' === id ? q.toUpperCase() : q ) ) + '</b>'; }
		if ( 'tax' === id ) { return '<b>' + esc( x.name ) + '</b><span>' + esc( x.desc || '' ) + '</span>' + ( x.sug ? '<small>' + esc( T.tax_suggested ) + '</small>' : '' ); }
		if ( 'prods' === id ) { return '<b>' + esc( x.name ) + '</b>' + ( x.desc ? '<span>' + esc( x.desc ) + '</span>' : '' ); }
		if ( 'cats' === id ) { return '<b>' + esc( x.name ) + '</b>' + ( x.parent ? '<span>' + esc( x.parent ) + '</span>' : '' ) + '<small>' + esc( f( 1 === +x.count ? T.cat_one : T.cat_many, +x.count || 0 ) ) + '</small>'; }
		if ( 'sets' === id ) { return '<b>' + esc( x.name ) + '</b><span>' + esc( ( x.vals || [] ).slice( 0, 6 ).map( function( v ) { return v.n; } ).join( ', ' ) + ( x.count > 6 ? '…' : '' ) ) + '</span>'; }
		return '<b>' + esc( x.name ) + '</b><span>' + esc( x.kind + ( x.sample ? ' · ' + x.sample : '' ) ) + '</span>' + ( S.mods.indexOf( +x.id ) > -1 ? '<small>' + esc( T.mods_again ) + '</small>' : '' );
	}
	function combo( id, label, placeholder ) {
		var st = cbState( id );
		return '<div class="ecpb-combo" data-combo="' + id + '"><label class="ecpb-combo-l" for="ecpb_cb_' + id + '">' + esc( label ) + '</label><div class="ecpb-combo-w"><svg class="ecpb-combo-ico" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input id="ecpb_cb_' + id + '" class="ecpb-input ecpb-combo-in" type="text" role="combobox" autocomplete="off" spellcheck="false" aria-autocomplete="list" aria-expanded="false" aria-controls="ecpb_cbl_' + id + '" data-cb="' + id + '" data-focus="cb_' + id + '" placeholder="' + esc( placeholder ) + '" value="' + esc( st.q ) + '"><ul class="ecpb-combo-list" id="ecpb_cbl_' + id + '" role="listbox" aria-label="' + esc( label ) + '" hidden></ul></div><span class="screen-reader-text" id="ecpb_cbs_' + id + '" aria-live="polite"></span></div>';
	}
	function cbFind( id ) {
		var st = cbState( id ), q = st.q.trim(), key = q.toLowerCase(), kind = cbKind( id );
		st.items = cbLocal( id ).slice( 0, q || 'tax' === id ? 30 : 8 );
		if ( ! st.moved ) { st.active = q ? 0 : -1; }
		if ( 'tax' === id && ! q && ( B.tax || {} ).search && S.name.trim() ) { key = '#' + S.name.trim().toLowerCase(); }
		var ask = ( q || '#' === key.charAt( 0 ) ) && cbTotal( id ) > ORDER[ kind ].length && ! st.asked[ key ];
		st.busy = !! ask;
		cbDraw( id );
		clearTimeout( st.timer );
		if ( ! ask ) { return; }
		st.timer = setTimeout( function() {
			var seq = ++st.seq;
			$.post( B.ajax, { action: 'ecv2_product_builder', nonce: B.nonce, do: 'cats' === kind ? 'cats' : ( 'tax' === kind ? 'taxcodes' : ( 'prods' === kind ? 'products' : 'sets' ) ), kind: kind, q: q, name: 'tax' === kind ? ( S.name + ' ' + kindLabel() ).trim() : '' } ).done( function( r ) {
				if ( seq !== st.seq ) { return; }
				var d = r && r.success && r.data ? r.data : {};
				remember( kind, 'cats' === kind ? d.cats : ( 'tax' === kind ? d.codes : ( 'prods' === kind ? d.products : d[ kind ] ) ) );
				st.asked[ key ] = true;
			} ).always( function() {
				if ( seq !== st.seq ) { return; }
				st.busy = false;
				st.items = cbLocal( id ).slice( 0, 30 );
				if ( ! st.moved ) { st.active = 0; }
				if ( st.enterWhenReady ) {
					st.enterWhenReady = false;
					var ready = cbEnter( id );
					if ( ready ) { cbPick( id, ready ); return; }
				}
				cbDraw( id );
			} );
		}, 220 );
	}
	function cbDraw( id ) {
		var list = document.getElementById( 'ecpb_cbl_' + id ), input = document.getElementById( 'ecpb_cb_' + id ), say = document.getElementById( 'ecpb_cbs_' + id );
		if ( ! list || ! input ) { return; }
		var st = cbState( id ), opts = cbOptions( id ), q = st.q.trim(), h = '';
		if ( st.active >= opts.length ) { st.active = opts.length - 1; }
		if ( ! q && opts.length && cbTotal( id ) > opts.length ) { h += '<li class="ecpb-combo-h" role="presentation">' + esc( T.cb_most ) + '</li>'; }
		h += opts.map( function( o, i ) { return '<li role="option" id="ecpb_cbo_' + id + '_' + i + '" class="ecpb-combo-o' + ( o.x ? '' : ' is-new' ) + ( i === st.active ? ' is-active' : '' ) + '" data-cbv="' + esc( o.v ) + '" aria-selected="' + ( i === st.active ) + '">' + cbItem( id, o ) + '</li>'; } ).join( '' );
		if ( st.busy ) { h += '<li class="ecpb-combo-h" role="presentation">' + esc( T.cb_searching ) + '</li>'; }
		else if ( ! opts.length ) { h += '<li class="ecpb-combo-h" role="presentation">' + esc( q ? f( T.cb_none, q ) : T.cb_empty ) + '</li>'; }
		list.innerHTML = h;
		var open = st.open;
		list.hidden = ! open;
		input.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		if ( open && st.active > -1 ) {
			input.setAttribute( 'aria-activedescendant', 'ecpb_cbo_' + id + '_' + st.active );
			var a = document.getElementById( 'ecpb_cbo_' + id + '_' + st.active );
			if ( a && a.scrollIntoView ) { a.scrollIntoView( { block: 'nearest' } ); }
		} else {
			input.removeAttribute( 'aria-activedescendant' );
		}
		if ( say ) { say.textContent = open && ! st.busy ? f( 1 === opts.length ? T.cb_one : T.cb_count, opts.length ) : ''; }
	}
	function cbPick( id, v ) {
		var st = cbState( id ), q = st.q.trim();
		if ( 'prods' === id ) {
			st.q = ''; st.active = -1; st.moved = false; st.items = []; st.open = false; st.quiet = true;
			copyFrom( +v );
			return;
		}
		if ( 'sets' === id ) { useSaved( +v ); }
		else if ( 'mods' === id ) { if ( CACHE.modifiers[ v ] ) { S.mods.push( +v ); } }
		else if ( 'tax' === id ) {
			var code = 0 === String( v ).indexOf( 'code:' ) ? String( v ).slice( 5 ) : ( CACHE.tax[ v ] ? CACHE.tax[ v ].name : '' );
			S.tic = 'none' === v ? '' : code; S.ticDesc = CACHE.tax[ v ] ? ( CACHE.tax[ v ].desc || '' ) : ''; S.ticSet = true;
		}
		else if ( 'new' === v ) { if ( q && ! cbExact( q ) ) { S.newCats.push( q ); } }
		else if ( CACHE.cats[ v ] ) { S.cats[ v ] = true; }
		st.q = ''; st.active = -1; st.moved = false; st.items = []; st.open = false; st.quiet = true;
		S.dirty = true;
		focusKey = 'cb_' + id;
		render();
	}
	function cbEnter( id ) {
		var st = cbState( id ), opts = cbOptions( id ), q = st.q.trim().toLowerCase();
		if ( st.active > -1 && opts[ st.active ] ) { return opts[ st.active ].v; }
		if ( ! q || st.busy ) { return ''; }
		var same = opts.filter( function( o ) { return o.x && String( o.x.name ).trim().toLowerCase() === q; } )[ 0 ];
		if ( same ) { return same.v; }
		if ( 'cats' === id ) { return opts.some( function( o ) { return 'new' === o.v; } ) ? 'new' : ''; }
		return 1 === opts.length ? opts[ 0 ].v : '';
	}

	/* ---- matching what the seller typed ( D20 ) ---- */
	function searchScored( q ) {
		q = String( q || '' ).toLowerCase().trim();
		if ( q.length < 2 ) { return []; }
		var toks = q.split( /[\s,]+/ ).filter( function( t ) { return t.length > 1; } );
		return KINDS.map( function( k, idx ) {
			var hay = ( String( k.words || '' ) + ' ' + String( k.name || '' ).toLowerCase() ), words = hay.split( /[\s,()]+/ ), score = hay.indexOf( q ) > -1 ? 3 : 0;
			toks.forEach( function( t ) { if ( words.some( function( w ) { return w.length > 2 && ( w === t || ( t.length >= 4 && 0 === w.indexOf( t ) ) || ( t.length > 4 && w.length > 3 && 0 === t.indexOf( w ) ) ); } ) ) { score += 1; } } );
			return { k: k, s: score, i: idx };
		} ).filter( function( r ) { return r.s > 0; } ).sort( function( a, b ) { return b.s - a.s || a.i - b.i; } ).slice( 0, 6 );
	}
	function thingShelf( q ) {
		var toks = String( q || '' ).toLowerCase().split( /[\s,]+/ ).filter( function( t ) { return t.length > 2; } ), best = null, things = B.things || {};
		Object.keys( things ).forEach( function( shelf ) {
			var words = String( things[ shelf ] ).split( ' ' ), hit = toks.filter( function( t ) { return words.some( function( w ) { return w === t || w === t.replace( /e?s$/, '' ); } ); } ).length;
			if ( hit && ( ! best || hit > best[ 1 ] ) ) { best = [ shelf, hit ]; }
		} );
		return best;
	}
	function topThing( q ) {
		var res = searchScored( q ), th = thingShelf( q );
		return th && ( ! res.length || th[ 1 ] >= res[ 0 ].s ) ? th[ 0 ] : '';
	}

	function setKind( id, label, how ) {
		var k = kindById( id );
		if ( ! k ) { return; }
		var keep = { name: S.name, price: S.price, compare: S.compare, sku: S.sku, slug: S.slug, slugEdit: S.slugEdit, names: S.names, images: S.images, desc: S.desc, cats: S.cats, newCats: S.newCats, active: S.active, store: S.store, reviews: S.reviews };
		S = $.extend( blank(), keep );
		S.kind = id; S.label = label || ''; S.how = how || 'pick';
		S.ships = !! +k.ships; S.dl = !! +k.dl; S.access = !! +k.access; S.bills = !! +k.bills;
		S.pay = k.pay || ( S.bills ? 'month' : 'once' );
		if ( S.access ) {
			if ( ! PLAN.pro ) { S.pay = 'once'; }
			S.bills = 'once' !== S.pay;
		}
		if ( +k.event ) { S.stock = 'total'; S.qty = '40'; }
		if ( +k.release ) { S.stock = 'total'; S.qty = '0'; }
		if ( +k.free ) { S.price = '0'; }
		if ( +k.appt ) { S.inputs = { date: true, time: true }; }
		if ( +k.custom ) { S.inputs = { engrave: true }; }
		if ( booking( k ) ) {
			bookDefaults( k );
		}
		S.vat = true; S.taxClass = defaultTaxClass();
		S.dirty = true;
	}

	/* ---- Quick start ( D1–D4 ) ---- */
	function quickMode() { return !! ( S.quick && ! S.full && kind() ); }
	/* The kind's own questions ( an appointment's date and time, a custom item's engraving ): a copied product's questions of the
	   same name turn them on, so they are never asked twice. */
	var INPUT_LABELS = { engrave: 'in_engrave', photo: 'in_photo', note: 'in_note', date: 'in_date', time: 'in_time', about: 'in_about' };
	/* A setup read from one of the store's products ( product_setup(): what it does, its variation sets and modifiers, categories,
	   brand, tax, weight, how stock is counted, where it shows, its price to start from; what the plan lacks already left out ).
	   Only Like one of your products brings variation sets and modifiers ( Matt's review: Your usual never preselects them; its
	   setup comes without them, and the kind's own questions stay as the kind sets them ). */
	function applySetup( setup, quick ) {
		if ( ! setup || ! kindById( setup.kind ) ) { return false; }
		var saved = setup.saved || {};
		remember( 'versions', saved.versions );
		remember( 'modifiers', saved.modifiers );
		remember( 'cats', setup.cats );
		setKind( setup.kind, setup.label || '', 'like' === quick ? 'copy' : quick );
		var k = kind() || {};
		S.ships = !! setup.ships; S.dl = !! setup.dl; S.access = !! setup.access; S.bills = !! setup.bills;
		S.pay = setup.pay || 'once'; S.trial = setup.trial || '';
		if ( setup.price && ! +k.free ) {
			if ( 'donation' === k.base ) { S.min = moneyNum( num( setup.price ) ); } else { S.price = moneyNum( num( setup.price ) ); }
		}
		if ( setup.phrase ) { S.phrase = setup.phrase; }
		var copy = 'like' === quick;
		S.opts = ( copy && setup.opts || [] ).map( function( o ) {
			if ( o.set ) {
				var known = CACHE.versions[ o.set ];
				return known ? { id: uid( 'o' ), key: 'set:' + o.set, set: +o.set, name: known.name, style: known.style, vals: known.vals.map( function( x ) { return { n: x.n, c: x.c, sid: x.id, id: uid() }; } ) } : null;
			}
			return { id: uid( 'o' ), key: '', name: o.name, style: 'swatches' === o.style ? 'swatches' : 'dropdown', vals: ( o.vals || [] ).map( function( v ) { return { n: v.n, c: v.c || '', p: +v.p || 0, id: uid() }; } ) };
		} ).filter( Boolean ).slice( 0, PLAN.limit );
		S.mods = ( copy && setup.mods || [] ).map( Number ).filter( function( id ) { return !! CACHE.modifiers[ id ]; } );
		S.addons = ( copy && setup.addons || [] ).slice();
		S.copyInputs = ( copy && setup.inputs || [] ).slice();
		if ( copy && ( +k.appt || +k.custom ) ) {
			S.inputs = {};
			S.copyInputs = S.copyInputs.filter( function( x ) {
				var key = Object.keys( INPUT_LABELS ).filter( function( id ) { return String( T[ INPUT_LABELS[ id ] ] || '' ).toLowerCase() === String( x.label || '' ).toLowerCase(); } )[ 0 ];
				if ( key ) { S.inputs[ key ] = true; return false; }
				return true;
			} );
		}
		S.cats = {}; S.newCats = [];
		( setup.cats || [] ).forEach( function( c ) { S.cats[ c.id ] = true; } );
		if ( +B.category ) { S.cats = {}; S.cats[ +B.category ] = true; } /* Add a product from a category: that category wins ( wp_localize_script() sends 0 as "0" ) */
		S.brand = setup.brand && setup.brand.name ? { id: +setup.brand.id || 0, name: setup.brand.name } : null;
		if ( S.brand && S.brand.id && ! brandByName( S.brand.name ) ) { BRANDS.push( S.brand ); }
		S.taxable = false !== setup.taxable; S.vat = false !== setup.vat; S.taxClass = setup.tax_class || defaultTaxClass();
		if ( setup.tic ) { S.tic = setup.tic; S.ticDesc = ''; S.ticSet = true; }
		S.weight = setup.weight || ''; S.length = setup.length || ''; S.width = setup.width || ''; S.height = setup.height || '';
		S.sizeOn = !! ( S.length || S.width || S.height ); S.own = !! setup.own;
		/* stock_auto: the product counted stock per variation and its variations stayed behind ( Your usual ): counted the same way
		   again once variations are added here ( autoStock() ), else in total. */
		S.stock = setup.stock || 'none'; S.stockBack = S.stock; S.stockSet = ! setup.stock_auto; S.qty = '';
		S.store = false !== setup.store; S.reviews = !! setup.reviews;
		S.quick = quick; S.from = { id: +setup.id, title: setup.title || '' }; S.left = setup.left || []; S.notes = setup.notes || [];
		S.full = false; S.open = {}; S.copying = ''; S.copyError = '';
		S.dirty = true;
		return true;
	}
	/* Start blank: the store's most common kind, the questions folded away. */
	function applyBlank() {
		setKind( kindById( Q.common ) ? Q.common : 'general', '', 'blank' );
		S.quick = 'blank'; S.from = null; S.left = []; S.notes = []; S.full = false; S.open = {};
		if ( +B.category ) { S.cats[ +B.category ] = true; }
	}
	/* Like one of your products: its setup asked from the server ( do=from ). */
	var copySeq = 0;
	function copyFrom( id ) {
		var hit = CACHE.prods[ id ], seq = ++copySeq, back = function( message ) {
			S.copying = ''; S.copyError = message || T.qs_copy_failed;
			cbState( 'prods' ).quiet = true; focusKey = 'cb_prods';
			render();
		};
		if ( ! id ) { return; }
		S.copying = hit ? hit.name : String( id ); S.copyError = '';
		render();
		$.post( B.ajax, { action: 'ecv2_product_builder', nonce: B.nonce, do: 'from', id: id } ).done( function( r ) {
			if ( seq !== copySeq ) { return; }
			if ( r && r.success && r.data && applySetup( r.data, 'like' ) ) { focusKey = 'name'; render(); return; }
			back( r && r.data && r.data.message );
		} ).fail( function() { if ( seq === copySeq ) { back(); } } );
	}
	/* Turn on bookings from the builder ( the bookings switch, 6.0.8 ): the kind being made then books, or shows the plan it needs. */
	function bookOn( at ) {
		var b = B.bookings || {};
		if ( S.bookBusy ) { return; }
		S.bookBusy = true; S.bookErr = '';
		focusKey = at; render();
		var done = function( r ) {
			S.bookBusy = false;
			var d = r && r.data ? r.data : {};
			if ( r && r.success && d.bookings ) {
				B.bookings = d.bookings;
				var k = kind();
				if ( booking( k ) ) { bookDefaults( k ); S.dirty = true; }
				S.notes.push( T.book_turned_on );
				focusKey = booking( k ) ? 'name' : 'planlock';
			} else {
				S.bookErr = d.message || T.book_failed;
				focusKey = at;
			}
			render();
		};
		$.post( B.ajax, { action: 'ecv2_features_set', nonce: b.nonce, feature: 'bookings', on: 1, from: 'builder' } ).done( done ).fail( function() { done( null ); } );
	}
	function quickSource() {
		if ( 'like' === S.quick && S.from ) { return f( T.qs_like_src, S.from.title ); }
		if ( 'usual' === S.quick ) { return f( T.qs_usual_src, S.usualWords ); }
		return T.qs_blank_src;
	}
	/* What was left out for the plan, and what could not be copied. */
	function leftNotes() {
		var h = '';
		if ( S.left.length ) {
			var update = 'update' === PLAN.state;
			var btn = update ? '<a class="ecv2-btn" href="' + esc( PLAN.url ) + '">' + esc( PLAN.words ) + '</a>' : '<button type="button" class="ecv2-btn" data-act="upsell" data-v="products|">' + esc( PLAN.words ) + '</button>';
			h += '<div class="ecpb-note is-lock ecpb-left" role="status"><span class="ecpb-chip-plan">' + esc( PLAN.plan || 'Pro' ) + '</span><span>' + esc( f( T.qs_left, PLAN.plan || 'Pro', S.left.join( ', ' ) ) ) + '</span>' + btn + '</div>';
		}
		S.notes.forEach( function( note ) { h += '<p class="ecpb-hint ecpb-qnote">' + esc( note ) + '</p>'; } );
		return h;
	}
	/* The Quick start row above the question ( D1 ): once the store has 3 active products. */
	function quickRow() {
		var h = '<section class="ecpb-card ecpb-quick" id="ecpb_quick" aria-labelledby="ecpb_quick_h"><h2 class="ecpb-quick-h" id="ecpb_quick_h"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg>' + esc( T.qs_head ) + '</h2><p class="ecpb-hint">' + esc( T.qs_hint ) + '</p><div class="ecpb-quick-grid">';
		h += '<div class="ecpb-quick-part ecpb-quick-like">' + combo( 'prods', T.qs_like, T.qs_like_ph );
		var last = Q.last && 'like' === Q.last.start ? Q.last.product : null;
		if ( last && last.id ) { h += '<button type="button" class="ecpb-chip ecpb-again" data-act="qlike" data-v="' + ( +last.id ) + '" data-focus="qagain">' + esc( f( T.qs_again, last.title ) ) + '</button>'; }
		if ( S.copying ) { h += '<p class="ecpb-hint ecpb-quick-busy" role="status">' + esc( f( T.qs_copying, S.copying ) ) + '</p>'; }
		if ( S.copyError ) { h += '<p class="ecpb-error" role="alert">' + esc( S.copyError ) + '</p>'; }
		h += '</div>';
		var usual = Q.usual || [];
		if ( usual.length ) {
			h += '<div class="ecpb-quick-part ecpb-quick-usual"><p class="ecpb-combo-l" id="ecpb_usual_h">' + esc( T.qs_usual ) + '</p><div class="ecpb-usual-l" role="group" aria-labelledby="ecpb_usual_h">' + usual.map( function( g, i ) {
				return '<button type="button" class="ecpb-usual" data-act="qusual" data-v="' + i + '" data-focus="qusual' + i + '"><b>' + esc( g.words ) + '</b><small>' + esc( f( 1 === +g.count ? T.qs_usual_one : T.qs_usual_many, countText( g.count ) ) ) + '</small></button>';
			} ).join( '' ) + '</div></div>';
		}
		h += '<div class="ecpb-quick-part ecpb-quick-blank"><button type="button" class="ecv2-btn" data-act="qblank" data-focus="qblank">' + esc( T.qs_blank ) + '</button><span class="ecpb-muted">' + esc( T.qs_blank_hint ) + '</span></div>';
		return h + '</div></section><p class="ecpb-quick-or">' + esc( T.qs_or ) + '</p>';
	}
	/* Everything else after a quick start ( 6.0.7 review, Matt: the weight, tax code, category and brand easy to see and change, never a
	   line of words with Change links ): a card for each with its own controls. Size, box and customs opens the whole Shipping step. */
	var RC_ICONS = {
		kind: '<path d="M4 6h9"/><path d="M17 6h3"/><circle cx="15" cy="6" r="2"/><path d="M4 12h3"/><path d="M11 12h9"/><circle cx="9" cy="12" r="2"/><path d="M4 18h11"/><circle cx="17" cy="18" r="2"/>',
		ship: '<path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/>',
		tax: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6"/><path d="M9 12h6"/>',
		brand: '<path d="M20 12 12 20l-8-8V4h8z"/><circle cx="8" cy="8" r="1.5"/>',
		cats: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
		shows: '<path d="M4 10v10h16V10"/><path d="M3 10l2-6h14l2 6"/><path d="M3 10a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/>'
	};
	function rcard( key, title, body, warn, wide ) {
		return '<section class="ecpb-rc' + ( warn ? ' is-warn' : '' ) + ( wide ? ' is-wide' : '' ) + '" data-part="' + key + '" aria-labelledby="ecpb_rc_' + key + '"><h3 class="ecpb-rc-h" id="ecpb_rc_' + key + '"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + RC_ICONS[ key ] + '</svg>' + esc( title ) + '</h3>' + body + '</section>';
	}
	/* A small switch: what it does, where it shows ( the same data-chg as the big cards, so the same change handler ). */
	function miniSwitch( chg, value, on, label, sub, tag ) {
		return '<label class="ecpb-mini' + ( on ? ' is-on' : '' ) + '"><span class="ecpb-switch is-small"><input type="checkbox" role="switch" data-chg="' + chg + '"' + ( value ? ' value="' + value + '"' : '' ) + ' data-focus="' + ( value ? chg + '_' + value : 'sw_' + chg ) + '"' + ( on ? ' checked' : '' ) + '><span class="ecpb-switch-ui" aria-hidden="true"></span></span><span class="ecpb-mini-t"><b>' + esc( label ) + ( tag || '' ) + '</b>' + ( sub ? '<small>' + esc( sub ) + '</small>' : '' ) + '</span></label>';
	}
	function featFacts( k ) {
		var facts = [];
		if ( booking( k ) ) { facts.push( T.set_book ); } else if ( +k.event ) { facts.push( T.set_places ); }
		if ( S.dl || S.access ) { facts.push( T.set_account ); }
		if ( S.bills ) { facts.push( 'year' === S.pay ? T.set_year : T.set_month ); }
		if ( ! S.ships && ! S.dl && ! S.access && ! S.bills && ! +k.event && ! booking( k ) ) { facts.push( T.set_nothing ); }
		return facts;
	}
	function featMini( k ) {
		if ( k.base ) { return '<p class="ecpb-hint">' + esc( T[ 'base_' + k.base ] || '' ) + '</p>'; }
		var h = '<div class="ecpb-minis" role="group" aria-labelledby="ecpb_rc_kind">' + FEATS.map( function( ft ) {
			var key = ft[ 0 ], pro = ( 'dl' === key || 'bills' === key ) && ! PLAN.pro;
			/* Locked ( 6.0.7 review ): a press opens the plans, the switch drawn as a lock. One already on can still be switched off. */
			if ( pro && ! S[ key ] ) {
				return '<button type="button" class="ecpb-mini is-locked"' + proAct( FEAT_UPSELL[ key ], 'mini', T[ 'mix_' + key ] ) + ' data-focus="mix_' + key + '"><span class="ecpb-feat-lock is-small" aria-hidden="true">' + LOCK_SVG + '</span><span class="ecpb-mini-t"><b>' + esc( T[ 'mix_' + key ] ) + ' ' + planChip() + '</b></span></button>';
			}
			return miniSwitch( 'mix', key, !! S[ key ], T[ 'mix_' + key ], '', pro ? ' ' + planChip() : '' );
		} ).join( '' ) + '</div>' + lockHere( 'mini' );
		var facts = featFacts( k );
		return h + ( facts.length ? '<p class="ecpb-hint">' + esc( facts.join( ' ' ) ) + '</p>' : '' );
	}
	function weightCard() {
		var sh = B.shipping || {}, unit = B.weight_unit || 'lb', size = B.size_unit || 'in', off = ! sh.on || 'none' === sh.way;
		var warn = ! off && sh.needs_weight && ! ( num( S.weight ) > 0 ) && ! ( sh.default_weight > 0 );
		var hint = off ? ( sh.on ? T.ship_off : T.ship_none ) : ( sh.needs_weight ? ( sh.default_weight > 0 ? f( T.ship_default, sh.default_weight + ' ' + unit ) : T.ship_needs ) : T.ship_optional );
		var h = '<div class="ecpb-row is-tight">' + field( 'weight', S.weight, T.weight + ' ( ' + unit + ' )', ' inputmode="decimal" data-focus="weight" placeholder="0"', 'is-num' ) + '<span>' + esc( unit ) + '</span></div>';
		h += '<p class="ecpb-hint' + ( warn ? ' is-warn' : '' ) + '">' + esc( hint ) + ( off && sh.url ? ' <a class="ecpb-link" href="' + esc( sh.url ) + '" target="_blank" rel="noopener">' + esc( T.ship_setup ) + '</a>' : '' ) + '</p>';
		var more = [];
		if ( S.sizeOn ) { more.push( [ S.length || '0', S.width || '0', S.height || '0' ].join( ' × ' ) + ' ' + size ); }
		if ( S.own ) { more.push( T.own_box ); }
		if ( more.length ) { h += '<p class="ecpb-muted ecpb-rc-facts">' + esc( more.join( ' · ' ) ) + '</p>'; }
		h += '<button type="button" class="ecpb-link ecpb-rc-more" data-act="qopen" data-v="ship" data-focus="qs_ship">' + esc( T.rc_size ) + '</button>';
		return { h: rcard( 'ship', T.weight, h, warn ), warn: warn };
	}
	function brandNote() { return S.brand && ! S.brand.id ? T.rc_brand_new : T.rc_brand_hint; }
	function brandCard() {
		var h = '<input class="ecpb-input" type="text" data-brand data-focus="brand" list="ecpb_brands" autocomplete="off" value="' + esc( S.brand ? S.brand.name : '' ) + '" placeholder="' + esc( T.rc_brand_ph ) + '" aria-labelledby="ecpb_rc_brand" aria-describedby="ecpb_brand_note">';
		h += '<datalist id="ecpb_brands">' + BRANDS.map( function( b ) { return '<option value="' + esc( b.name ) + '"></option>'; } ).join( '' ) + '</datalist>';
		return rcard( 'brand', T.rc_brand, h + '<p class="ecpb-hint" id="ecpb_brand_note">' + esc( brandNote() ) + '</p>' );
	}
	function showsMini() {
		return '<div class="ecpb-minis is-row" role="group" aria-labelledby="ecpb_rc_shows">' + miniSwitch( 'active', '', S.active, T.sw_active, S.active ? T.sw_active_on : T.sw_active_off ) + miniSwitch( 'store', '', S.store, T.sw_store, S.store ? T.sw_store_on : T.sw_store_off ) + miniSwitch( 'reviews', '', S.reviews, T.sw_reviews, S.reviews ? T.sw_reviews_on : T.sw_reviews_off ) + '</div>';
	}
	function restStep( n, k, rest ) {
		var has = function( key ) { return rest.indexOf( key ) > -1; }, h = '', warn = false;
		var hint = 'like' === S.quick && S.from ? f( T.qs_hint_like, S.from.title ) : ( 'usual' === S.quick ? T.qs_hint_usual : T.qs_hint_blank );
		if ( ! S.open.kind && ! +k.coming ) { h += rcard( 'kind', T.rc_what, featMini( k ) ); }
		if ( has( 'ship' ) ) { var wc = weightCard(); warn = wc.warn; h += wc.h; }
		if ( has( 'tax' ) ) { var tx = taxBody(); h += rcard( 'tax', T.tax_title, tx.h + '<p class="ecpb-hint">' + tx.hint + '</p>' ); }
		h += brandCard();
		if ( has( 'shows' ) ) { h += rcard( 'cats', T.cats_title, catsBody(), false, true ) + rcard( 'shows', T.shows_title, showsMini(), false, true ); }
		h = '<div class="ecpb-rest" role="group" aria-label="' + esc( T.qs_sum_label ) + '">' + h + '</div>';
		h += '<p class="ecpb-hint ecpb-qsum-more"><button type="button" class="ecpb-link" data-act="qfull" data-focus="qfull">' + esc( T.qs_full ) + '</button></p>';
		return step( warn ? 'warn' : 'done', n, T.qs_title, esc( hint ), h, 'quick' );
	}
	/* A step brought into view with its heading focused ( the tracker, a summary part's Change ). */
	function gotoStep( key ) {
		var el = document.getElementById( 'vt' === key ? 'ecpb_vt' : 'ecpb_step_' + key );
		if ( ! el ) { return false; }
		if ( el.scrollIntoView ) { el.scrollIntoView( { behavior: 'smooth', block: 'start' } ); }
		var head = 'vt' === key ? el : el.querySelector( '.ecpb-step-t' );
		if ( head ) { head.setAttribute( 'tabindex', '-1' ); try { head.focus( { preventScroll: true } ); } catch ( x ) { head.focus(); } }
		return true;
	}
	function guideNext( g ) {
		for ( var i = 0; i < GUIDE.length; i++ ) {
			var key = GUIDE[ i ];
			if ( 'dl' === key && g.ships ) { continue; }
			if ( 'access' === key && ( g.ships || g.dl ) ) { continue; }
			if ( 'attend' === key && ( g.ships || g.dl || g.access ) ) { continue; }
			if ( undefined === g[ key ] ) { return key; }
		}
		return '';
	}
	function guideApply( words ) {
		var g = S.guide || {}, id = g.attend ? 'x-attend' : ( g.ships ? 'x-ships' : ( g.dl ? 'x-dl' : ( g.access ? 'x-access' : 'x-service' ) ) );
		setKind( id, words, 'guide' );
		S.ships = !! g.ships; S.dl = !! g.dl; S.access = !! g.access; S.bills = !! g.bills;
		if ( S.access ) { S.pay = S.bills ? 'month' : 'once'; }
	}

	/* ---- the store's setup, read for the steps ( D6 ) ---- */
	function defaultTaxClass() {
		var tax = B.tax || {}, classes = tax.classes || {};
		if ( 'ebook' === S.kind ) {
			if ( 'GB' === tax.country && classes.zero ) { return 'zero'; }
			if ( 'DE' === tax.country && classes.reduced && null !== classes.reduced.rate ) { return 'reduced'; }
		}
		return 'standard';
	}
	function serviceCodes() {
		var tax = B.tax || {}, digital = S.dl && ! S.ships;
		var sets = {
			taxjar: digital ? [ [ '31000', 'Digital goods' ], [ '', 'General goods' ] ] : [ [ '', 'General goods' ], [ '20010', 'Clothing' ], [ '81100', 'Books' ] ],
			taxcloud: digital ? [ [ '31000', '31000 Digital products' ], [ '00000', '00000 General goods' ] ] : [ [ '00000', '00000 General goods' ], [ '20010', '20010 Clothing' ] ],
			avatax: digital ? [ [ 'D0000000', 'D0000000 Digital goods' ], [ 'P0000000', 'P0000000 Tangible goods' ] ] : [ [ 'P0000000', 'P0000000 Tangible goods' ], [ 'PC040100', 'PC040100 Clothing' ] ]
		};
		return sets[ tax.service ] || null;
	}

	/* ---- render ---- */
	var focusKey = '', gotoKey = '', focusAlt = '';
	/* The control that has the focus, as a selector that finds its copy after a redraw ( 6.0.7 review, Matt: Tab out of a new
	   variation set's name went to Remove, then the redraw threw the focus to the top of the page ): its data-focus, else what it
	   does ( data-act, data-v, data-i … ). Every redraw puts the focus back there unless the action named another place. */
	var SIG_ATTRS = [ 'data-act', 'data-v', 'data-i', 'data-j', 'data-chg', 'data-f', 'data-oname', 'data-addval', 'data-cb', 'data-vd', 'data-vrename', 'data-kq', 'data-pq', 'data-brand', 'data-vfill' ];
	function attrSel( name, value ) { return '[' + name + '="' + String( value ).replace( /["\\]/g, '\\$&' ) + '"]'; }
	function focusSig( el ) {
		if ( ! el || el === document.body || ! el.getAttribute || ! app.contains( el ) ) { return ''; }
		if ( el.getAttribute( 'data-focus' ) ) { return attrSel( 'data-focus', el.getAttribute( 'data-focus' ) ); }
		var sel = SIG_ATTRS.filter( function( a ) { return el.hasAttribute( a ); } ).map( function( a ) { return attrSel( a, el.getAttribute( a ) ); } ).join( '' );
		if ( sel && 'checkbox' === el.type && el.value ) { sel += attrSel( 'value', el.value ); }
		return sel ? el.tagName.toLowerCase() + sel : '';
	}
	function focusBack( el ) {
		var cb = el.getAttribute( 'data-cb' );
		if ( cb ) { cbState( cb ).quiet = true; } /* a searchable list given its focus back stays closed */
		try { el.focus( { preventScroll: true } ); } catch ( e ) { el.focus(); }
	}
	function render() {
		renders++;
		var keep = focusSig( document.activeElement );
		autoStock();
		var k = kind(), label = kindLabel(), h = '';
		var intro = document.getElementById( 'ecpb_intro' );
		if ( intro ) { intro.textContent = k ? f( T.intro_kind, label ) : T.intro; }
		if ( B.square && B.square.products ) { h += '<div class="ecpb-note is-info">' + esc( T.square ) + '</div>'; }
		if ( B.created ) { h += '<div class="ecv2-flash is-success ecpb-created" role="status"><span class="ecv2-flash-body"><span class="ecv2-flash-text">' + esc( B.created ) + '</span></span></div>'; }
		STEPS = [];
		h += '<div class="ecpb-grid"><div class="ecpb-main">' + ( ! k && Q.on ? quickRow() : '' ) + '<section class="ecpb-card"><ol class="ecpb-steps">' + kindStep();
		var blocked = ! k || +k.coming || ( kindNeedsPro( k ) && ! PLAN.pro );
		if ( ! blocked ) { h += steps( k ); }
		h += '</ol></section></div><aside class="ecpb-side" aria-label="' + esc( T.pv_head ) + '"><div id="ecpb_preview">' + preview() + '</div></aside></div>';
		h += '<div class="ecpb-bar" id="ecpb_bar">' + bar( blocked ) + '</div>';
		app.innerHTML = h;
		S.opts.forEach( function( o ) { o.note = ''; } );
		drawTrack();
		var el = focusKey ? app.querySelector( attrSel( 'data-focus', focusKey ) ) : null;
		if ( el ) {
			el.focus();
			if ( el.setSelectionRange && 'number' !== el.type ) { var l = el.value.length; try { el.setSelectionRange( l, l ); } catch ( e ) {} }
		} else {
			/* Back where it was; a control that went with the redraw ( a row removed ) hands it to focusAlt. */
			var back = ( keep ? app.querySelector( keep ) : null ) || ( focusAlt ? app.querySelector( attrSel( 'data-focus', focusAlt ) ) : null );
			if ( back ) { focusBack( back ); }
		}
		focusKey = ''; focusAlt = '';
		S.missSay = false;
		if ( gotoKey ) { gotoStep( gotoKey ); gotoKey = ''; }
		if ( S.access && null === S.pageResults && ! S.pageBusy ) { searchPages( '' ); }
	}

	/* The tracker in the page's head: each step with its state, done of all, a click goes to the step. */
	var TRACK_ICONS = {
		done: '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>',
		warn: '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M12 7v6"/><path d="M12 17h.01"/></svg>'
	};
	function drawTrack() {
		var box = document.getElementById( 'ecpb_track' ), bar = document.getElementById( 'ecpb_progress' );
		if ( ! box || ! bar ) { return; }
		var list = STEPS.slice(), done = list.filter( function( s ) { return 'done' === s.state; } ).length;
		if ( list.length < 2 ) { box.innerHTML = ''; box.hidden = true; bar.innerHTML = '<span class="ecpb-prog-t">' + esc( T.trk_start ) + '</span>'; return; }
		box.hidden = false;
		box.innerHTML = '<ol class="ecpb-trk-l">' + list.map( function( s ) {
			var short = T[ 'trk_' + s.key ] || s.title;
			return '<li><a class="ecpb-trk is-' + s.state + '" href="#ecpb_step_' + esc( s.key ) + '" data-goto="' + esc( s.key ) + '" aria-label="' + esc( f( T.trk_aria, short, T[ 'trk_state_' + s.state ] || '' ) ) + '"><span class="ecpb-trk-n" aria-hidden="true">' + ( TRACK_ICONS[ s.state ] || s.n ) + '</span><span class="ecpb-trk-t">' + esc( short ) + '</span></a></li>';
		} ).join( '' ) + '</ol>';
		var pct = Math.round( 100 * done / list.length );
		bar.innerHTML = '<span class="ecpb-prog-t"><b>' + esc( f( T.trk_done, done, list.length ) ) + '</b>' + esc( S.name.trim() && kind() ? T.trk_ready : T.trk_need ) + '</span><span class="ecpb-prog-bar" role="progressbar" aria-valuemin="0" aria-valuemax="' + list.length + '" aria-valuenow="' + done + '" aria-label="' + esc( T.trk_label ) + '"><span style="width:' + pct + '%"></span></span>';
	}
	function kindStep() {
		var k = kind(), h = '';
		if ( k ) {
			if ( quickMode() ) {
				/* After a quick start: where it started from, what it is, Start over; what it does folds away ( a summary part opens it ). */
				h += '<div class="ecpb-kindbar ecpb-quickbar"><span class="ecpb-qsrc">' + esc( quickSource() ) + '</span><span class="ecpb-kindpill">' + esc( kindLabel() ) + '</span><button type="button" class="ecpb-link" data-act="kindchange" data-focus="qrestart">' + esc( T.qs_restart ) + '</button></div>';
				if ( S.open.kind ) { h += features( k ); }
			} else {
				h += '<div class="ecpb-kindbar"><span class="ecpb-kindpill">' + esc( kindLabel() ) + '</span><button type="button" class="ecpb-link" data-act="kindchange" data-focus="kindchange">' + esc( T.change ) + '</button></div>';
				h += features( k );
			}
			h += leftNotes();
			if ( +k.coming ) { h += '<div class="ecpb-note is-warn">' + esc( T.coming_pod ) + '</div>'; }
			else if ( kindNeedsPro( k ) && ! PLAN.pro ) { h += lockNote( f( T.selling, kindLabel() ), kindUpsellOf( k ), 'planlock' ); }
			else if ( +k.book_only && ! bookingOn() ) { h += bookNote( 'planlock', true ); }
			else if ( k.book && ! bookingOn() ) { h += bookNote(); }
			if ( k.gap ) { h += '<div class="ecpb-note is-gap">' + esc( k.gap ) + '</div>'; }
			return step( 'done', 1, T.q, '', h, 'kind' );
		}
		var miss = missMark( 'kind' );
		h += '<input class="ecpb-input ecpb-kq" type="search" autocomplete="off" data-kq data-focus="kq" placeholder="' + esc( T.q_placeholder ) + '" aria-label="' + esc( T.q ) + '" aria-describedby="ecpb_kq_hint' + ( miss ? ' ecpb_miss_kind' : '' ) + '" aria-controls="ecpb_kres" value="' + esc( S.query ) + '"' + ( miss ? ' aria-invalid="true"' : '' ) + '>';
		h += miss + '<p class="ecpb-hint" id="ecpb_kq_hint">' + esc( T.q_hint ) + '</p>';
		h += '<p class="ecpb-hint ecpb-skip"><button type="button" class="ecpb-link" data-act="qblank" data-focus="qskip">' + esc( T.qs_skip ) + '</button> <span class="ecpb-muted">' + esc( T.qs_blank_hint ) + '</span></p>';
		h += '<div id="ecpb_kres" aria-live="polite">' + kindResults() + '</div>';
		return step( 'todo', 1, T.q, '', h, 'kind' );
	}
	function proTag( k ) {
		return kindLocked( k ) ? ' ' + planChip() : '';
	}
	/* What a kind's chip or search result does: chooses it, or on a store without Pro opens the plans for a Pro kind and chooses
	   nothing ( 6.0.7 review, Matt ). data-kind names the kind either way. */
	function kindLocked( k ) { return ( kindIsPro( k ) && ! PLAN.pro ) || ( !! k && +k.book_only && ! bookingOn() && ! bookingOff() ); }
	function kindAct( k, how ) {
		if ( kindLocked( k ) ) { return proAct( kindUpsellOf( k ), 'kinds', f( T.selling, k.name ) ) + ' data-kind="' + esc( k.id ) + '"'; }
		return ' data-act="kind" data-v="' + esc( k.id ) + '" data-kind="' + esc( k.id ) + '"' + ( how ? ' data-how="' + esc( how ) + '"' : '' );
	}
	function kindChip( k ) {
		return k ? '<button type="button" class="ecpb-chip ecpb-kind' + ( kindLocked( k ) ? ' is-pro' : '' ) + '"' + kindAct( k ) + '>' + esc( k.name ) + proTag( k ) + '</button>' : '';
	}
	function kindResults() {
		var q = S.query.trim(), h = '';
		if ( q.length >= 2 ) {
			var res = searchScored( q ), shelf = topThing( q );
			if ( shelf ) {
				h += '<div class="ecpb-kres" role="list"><button type="button" class="ecpb-kres-i is-top" role="listitem" data-act="thing"><b>' + esc( f( T.thing_top, q ) ) + '</b><span>' + esc( shelf ) + '</span></button></div>';
				if ( res.length ) { h += '<p class="ecpb-hint">' + esc( T.or_these ) + '</p>'; }
			}
			if ( res.length ) {
				h += '<div class="ecpb-kres" role="list">' + res.slice( 0, shelf ? 3 : 6 ).map( function( r ) { return '<button type="button" class="ecpb-kres-i' + ( kindLocked( r.k ) ? ' is-pro' : '' ) + '" role="listitem"' + kindAct( r.k, 'search' ) + '><b>' + esc( r.k.name ) + proTag( r.k ) + '</b><span>' + esc( groupName( r.k.g ) ) + '</span></button>'; } ).join( '' ) + '</div>' + lockHere( 'kinds' );
			}
			h += guideHtml( q, ! res.length && ! shelf );
			return h;
		}
		h += '<div class="ecpb-tier">' + esc( T.popular ) + '</div><div class="ecpb-row">' + ( B.popular || [] ).map( kindById ).filter( listed ).map( kindChip ).join( '' ) + '</div>';
		if ( ! S.browse ) { h += lockHere( 'kinds' ); }
		if ( S.browse ) {
			h += ( B.groups || [] ).map( function( g ) { return '<div class="ecpb-tier">' + esc( g[ 1 ] ) + '</div><div class="ecpb-row">' + KINDS.filter( function( k ) { return k.g === g[ 0 ] && listed( k ); } ).map( kindChip ).join( '' ) + '</div>'; } ).join( '' ) + lockHere( 'kinds' );
			h += '<p class="ecpb-hint"><button type="button" class="ecpb-link" data-act="browse" data-focus="browse">' + esc( T.fewer ) + '</button></p>';
		} else {
			h += '<p class="ecpb-hint"><button type="button" class="ecpb-link" data-act="browse" data-focus="browse">' + esc( f( T.see_all, KINDS.length ) ) + '</button> · <button type="button" class="ecpb-link" data-act="guide">' + esc( T.not_sure ) + '</button></p>';
		}
		if ( S.guideOn ) { h += guideHtml( '', true ); }
		return h;
	}
	function guideHtml( words, open ) {
		var g = S.guide || {}, h = '';
		if ( ! open && ! S.guideOn ) { return '<p class="ecpb-hint"><button type="button" class="ecpb-link" data-act="guide">' + esc( f( T.not_meant, words ) ) + '</button></p>'; }
		h += '<div class="ecpb-guide">';
		if ( words ) { h += '<p class="ecpb-guide-h">' + esc( f( open && ! S.guideOn ? T.guide_unknown : T.guide_tell, words ) ) + '</p>'; }
		h += '<ol class="ecpb-guide-qs">';
		GUIDE.forEach( function( key ) {
			if ( undefined === g[ key ] ) { return; }
			var q = T[ 'guide_' + key ] || [];
			h += '<li class="is-done"><span>' + esc( q[ 0 ] ) + '</span><b>' + esc( g[ key ] ? q[ 1 ] : q[ 2 ] ) + '</b><button type="button" class="ecpb-link" data-act="gundo" data-v="' + key + '">' + esc( T.guide_change ) + '</button></li>';
		} );
		var nx = guideNext( g );
		if ( nx ) {
			/* An answer that needs Pro ( a file to download, billed every month or year ) carries the plan chip; on a store without Pro
			   it opens the plans and the guide stays on its question ( 6.0.7 review, Matt: it built a kind the store can't create ). */
			var q = T[ 'guide_' + nx ] || [], proYes = !! FEAT_UPSELL[ nx ] && ! PLAN.pro;
			var yes = proYes ? '<button type="button" class="ecv2-btn ecpb-btn-pro"' + proAct( FEAT_UPSELL[ nx ], 'guide', T[ 'mix_' + nx ] ) + ' data-focus="gq">' + esc( q[ 1 ] ) + ' ' + planChip() + '</button>' : '<button type="button" class="ecv2-btn" data-act="gq" data-v="' + nx + ':1" data-focus="gq">' + esc( q[ 1 ] ) + '</button>';
			h += '<li class="is-now"><span>' + esc( q[ 0 ] ) + '</span><div class="ecpb-row">' + yes + '<button type="button" class="ecv2-btn" data-act="gq" data-v="' + nx + ':0">' + esc( q[ 2 ] ) + '</button></div></li>';
		}
		h += '</ol>' + lockHere( 'guide' );
		if ( ! nx ) {
			var so = [];
			if ( g.ships ) { so.push( T.so_ships ); }
			if ( g.dl ) { so.push( T.so_dl ); }
			if ( g.access ) { so.push( T.so_access ); }
			if ( g.attend ) { so.push( T.so_attend ); }
			if ( ! so.length ) { so.push( T.so_nothing ); }
			so.push( g.bills ? T.so_bills : T.so_once );
			h += '<div class="ecpb-row"><button type="button" class="ecv2-btn ecv2-btn-primary" data-act="guidego" data-focus="guidego">' + esc( f( T.guide_go, words || T.pv_product ) ) + '</button><span class="ecpb-muted">' + esc( f( T.guide_so, andJoin( so ) ) ) + '</span></div>';
		} else {
			h += '<p class="ecpb-hint ecpb-closest">' + esc( T.guide_closest ) + ' ' + CLOSEST.map( function( k ) {
				var words = esc( k.name.charAt( 0 ).toLowerCase() + k.name.slice( 1 ) );
				if ( kindLocked( k ) ) { return '<button type="button" class="ecpb-link is-pro"' + proAct( kindUpsellOf( k ), 'guide', f( T.selling, k.name ) ) + ' data-kind="' + esc( k.id ) + '">' + words + ' ' + planChip() + '</button>'; }
				return '<button type="button" class="ecpb-link" data-act="kindx" data-v="' + esc( k.id ) + '" data-kind="' + esc( k.id ) + '">' + words + '</button>';
			} ).join( ' · ' ) + '</p>';
		}
		return h + '</div>';
	}
	/* What the kind sets up ( 6.0.7 review, Matt: "a visual representation with a super obvious toggle" ): a card for each part, on or
	   off as the kind sets it, each a switch; what follows from them is said under the cards. A gift card, donation … is its own type. */
	var FEATS = [
		[ 'ships', '<path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/>' ],
		[ 'dl', '<path d="M12 4v11"/><path d="m7 10 5 5 5-5"/><path d="M5 20h14"/>' ],
		[ 'access', '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>' ],
		[ 'bills', '<path d="M4 12a8 8 0 0 1 14-5.3L20 9"/><path d="M20 4v5h-5"/><path d="M20 12a8 8 0 0 1-14 5.3L4 15"/><path d="M4 20v-5h5"/>' ]
	];
	function features( k ) {
		if ( k.base ) { return '<div class="ecpb-setup"><p>' + esc( T[ 'base_' + k.base ] || '' ) + '</p></div>'; }
		if ( +k.coming ) { return ''; }
		var h = '<p class="ecpb-feats-h" id="ecpb_feats_h">' + esc( T.feats_head ) + '</p><div class="ecpb-feats" role="group" aria-labelledby="ecpb_feats_h">';
		FEATS.forEach( function( ft ) {
			var key = ft[ 0 ], on = !! S[ key ], pro = !! FEAT_UPSELL[ key ] && ! PLAN.pro;
			var ico = '<span class="ecpb-feat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + ft[ 1 ] + '</svg></span>';
			var words = '<span class="ecpb-feat-t"><b>' + esc( T[ 'mix_' + key ] ) + ( pro ? ' ' + planChip() : '' ) + '</b><span>' + esc( T[ 'feat_' + key + ( on ? '_on' : '_off' ) ] ) + '</span></span>';
			if ( pro && ! on ) {
				/* Locked ( 6.0.7 review, Matt: the switch looked like it could be switched ): the card is a button to the plans, its switch a lock. */
				h += '<button type="button" class="ecpb-feat is-locked"' + proAct( FEAT_UPSELL[ key ], 'feat', T[ 'mix_' + key ] ) + ' data-focus="mix_' + key + '">' + ico + words + '<span class="ecpb-feat-lock" aria-hidden="true">' + LOCK_SVG + '</span></button>';
				return;
			}
			h += '<label class="ecpb-feat' + ( on ? ' is-on' : '' ) + '">' + ico + words;
			h += '<span class="ecpb-switch"><input type="checkbox" role="switch" data-chg="mix" value="' + key + '" data-focus="mix_' + key + '"' + ( on ? ' checked' : '' ) + '><span class="ecpb-switch-ui" aria-hidden="true"></span></span></label>';
		} );
		h += '</div>' + lockHere( 'feat' );
		var facts = [];
		if ( booking( k ) ) { facts.push( T.set_book ); } else if ( +k.event ) { facts.push( T.set_places ); }
		if ( S.dl || S.access ) { facts.push( T.set_account ); }
		if ( S.bills ) { facts.push( 'year' === S.pay ? T.set_year : T.set_month ); }
		if ( ! S.ships && ! S.dl && ! S.access && ! S.bills && ! +k.event && ! booking( k ) ) { facts.push( T.set_nothing ); }
		if ( facts.length ) { h += '<p class="ecpb-hint ecpb-feats-facts">' + esc( facts.join( ' ' ) ) + '</p>'; }
		return h;
	}
	function mix( v, on ) {
		S[ v ] = !! on;
		if ( 'access' === v && S.access ) { S.pay = S.bills ? 'month' : 'once'; }
		if ( 'bills' === v && S.access ) { S.pay = S.bills ? 'month' : 'once'; }
		if ( 'bills' === v && S.bills && 'once' === S.pay ) { S.pay = 'month'; }
		S.dirty = true;
	}

	/* The steps a kind needs, in order, each [ key, draw( n ) ]. */
	function stepList( k ) {
		var base = k.base || '', list = [];
		var priceless = 'giftcard' === base || 'donation' === base;
		var cover = S.dl && ! S.ships;
		var title = priceless ? T.step_name_only : ( cover ? T.step_name_cover : T.step_name );
		var price = '';
		if ( ! priceless ) {
			if ( +k.free ) { price = '<span class="ecpb-pill">' + esc( T.free ) + '</span>'; }
			else {
				price = '<label class="ecpb-field ecpb-price"><span>' + esc( 'inquiry' === base ? T.quote_price : T.price ) + '</span><span class="ecpb-row is-tight">' + moneyField( 'price', S.price, T.price, true ) + ( S.bills ? '<span class="ecpb-muted">' + esc( 'year' === S.pay ? T.per_year : T.per_month ) + '</span>' : '' ) + '</span></label>';
				if ( 'inquiry' !== base ) { price += '<label class="ecpb-field ecpb-compare"><span>' + esc( T.compare ) + '</span>' + moneyField( 'compare', S.compare, T.compare, true ) + '</label>'; }
			}
		}
		list.push( [ 'name', function( n ) { return nameStep( n, k, title, price, cover ); } ] );
		list.push( [ 'desc', function( n ) { return descStep( n, k ); } ] );
		if ( S.access ) { list.push( [ 'pay', function( n ) { return payStep( n ); } ], [ 'pages', function( n ) { return pagesStep( n, k ); } ] ); }
		if ( S.dl ) { list.push( [ 'file', function( n ) { return fileStep( n, k ); } ] ); }
		if ( booking( k ) ) { list.push( [ 'book', function( n ) { return bookStep( n ); } ] ); }
		if ( +k.event && ! booking( k ) ) { list.push( [ 'event', function( n ) { return eventStep( n ); } ] ); }
		if ( +k.appt && ! booking( k ) ) { list.push( [ 'inputs', function( n ) { return inputsStep( n, [ [ 'date', T.in_date ], [ 'time', T.in_time ], [ 'about', T.in_about ] ], T.appt_title, T.appt_note ); } ] ); }
		if ( +k.custom ) { list.push( [ 'inputs', function( n ) { return inputsStep( n, [ [ 'engrave', T.in_engrave ], [ 'photo', T.in_photo ], [ 'note', T.in_note ] ], T.inputs_title, T.inputs_hint, true ); } ] ); }
		if ( +k.release ) { list.push( [ 'release', function( n ) { return step( S.release ? 'done' : 'todo', n, T.release_title, esc( T.release_hint ), '<label class="ecpb-field"><span>' + esc( T.release_from ) + '</span>' + field( 'release', S.release, T.release_from, ' placeholder="' + esc( T.release_eg ) + '"' ) + '</label>', 'release' ); } ] ); }
		if ( base ) { list.push( [ 'base', function( n ) { return baseStep( n, base ); } ] ); }
		var versions = ( S.ships || +k.event || +k.appt || 'service' === k.id || 'x-service' === k.id ) && ! base;
		var copied = S.mods.length || S.addons.length || S.copyInputs.length; /* a copied product's modifiers show where it has no variations */
		if ( versions ) { list.push( [ 'opts', function( n ) { return optsStep( n, k ); } ] ); }
		if ( versions || copied ) { list.push( [ 'mods', function( n ) { return modsStep( n ); } ] ); }
		if ( S.bills && ! S.access ) { list.push( [ 'bill', function( n ) { return billStep( n ); } ] ); }
		if ( versions && ! booking( k ) ) { list.push( [ 'stock', function( n ) { return stockStep( n, k ); } ] ); }
		if ( S.ships ) { list.push( [ 'ship', function( n ) { return shipStep( n ); } ] ); }
		list.push( [ 'tax', function( n ) { return taxStep( n ); } ], [ 'shows', function( n ) { return showsStep( n ); } ] );
		return list;
	}
	/* After a quick start the page goes straight to the name, price, photos and description, with what this product needs of its
	   own ( a file, members' pages, when and where, amounts, billing ), its variations and modifiers always open ( 6.0.7 review,
	   Matt: always one of the key things to choose, copied ones visible to change or remove ) and how its stock is counted; the
	   rest is a block of cards ( restStep() ), each changed in place, or Show every step. */
	var QUICK_SHOWN = [ 'name', 'desc', 'pages', 'file', 'book', 'event', 'release', 'base', 'opts', 'mods', 'inputs', 'pay', 'bill', 'stock' ];
	function quickShown( key ) { return QUICK_SHOWN.indexOf( key ) > -1; }
	function steps( k ) {
		var list = stepList( k ), n = 2, h = '', rest = [];
		if ( ! quickMode() ) {
			list.forEach( function( s ) { h += s[ 1 ]( n++ ); } );
			return h;
		}
		list.forEach( function( s ) {
			if ( quickShown( s[ 0 ] ) ) { h += s[ 1 ]( n++ ); } else if ( ! S.open[ s[ 0 ] ] ) { rest.push( s[ 0 ] ); }
		} );
		h += restStep( n++, k, rest );
		list.forEach( function( s ) { if ( ! quickShown( s[ 0 ] ) && S.open[ s[ 0 ] ] ) { h += s[ 1 ]( n++ ); } } );
		return h;
	}
	/* Name, price and photo ( 6.0.7 review, Matt: the price and the photo were easy to overlook; the SKU from the title; the page address
	   under the name with a quick way to edit it ). A photo tile, the price in a row of its own, the SKU filled in from the name until
	   the seller types one, and the address the product's page will have ( the server's answer, ecv2_product_builder do=names, makes
	   both unique: what Create makes ). */
	function nameStep( n, k, title, price, cover ) {
		var ico = '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/></svg>';
		var photo = photos( ico, cover );
		var err = 'name' === S.errorField || 'sku' === S.errorField ? '<p class="ecpb-error" role="alert">' + esc( S.error ) + '</p>' : '';
		var miss = missMark( 'name' );
		var name = '<label class="ecpb-field ecpb-name"><span>' + esc( T.name ) + '</span>' + field( 'name', S.name, T.name, ' data-focus="name" placeholder="' + esc( k.ex ? f( T.eg, k.ex ) : T.name ) + '"' + ( 'name' === S.errorField || miss ? ' aria-invalid="true"' : '' ) + ( miss ? ' aria-describedby="ecpb_miss_name"' : '' ), 'is-name' ) + '</label>' + miss;
		var sku = '<label class="ecpb-field ecpb-sku"><span>' + esc( T.sku ) + '</span>' + field( 'sku', S.sku || autoSku(), T.sku, ' data-focus="sku" aria-describedby="ecpb_sku_note"' + ( 'sku' === S.errorField ? ' aria-invalid="true"' : '' ) ) + '<small class="ecpb-sku-note' + ( skuTaken() ? ' is-bad' : '' ) + '" id="ecpb_sku_note">' + esc( skuNote() ) + '</small></label>';
		var body = '<div class="ecpb-namegrid"><div class="ecpb-namegrid-photo">' + photo + '</div><div class="ecpb-namegrid-f">' + name + urlLine() + ( price ? '<div class="ecpb-row is-fields ecpb-prices">' + price + '</div>' + priceMore() : '' ) + sku + '</div></div>' + pcNote() + err;
		return step( S.name ? 'done' : 'todo', n, title, '', body, 'name' );
	}
	/* 6.0.8 ( product photos PR 4 ): each photo checked as it's added ( window.wpecPhotoCheck ): its size and mark, and the main photo's
	   note with its fixes. A check answers later and draws the page again. */
	function pc() {
		var PC = window.wpecPhotoCheck && window.wpecPhotoCheck.known ? window.wpecPhotoCheck : null;
		if ( PC && ! pc.ready ) {
			pc.ready = true;
			PC.register( 'builder', {
				choose: function( d ) {
					var at = pcIndex( d );
					media( T.media_title, false, function( a ) {
						if ( at >= 0 ) { S.images[ at ] = pic( a ); } else { S.images.push( pic( a ) ); }
						S.dirty = true; focusKey = 'photo'; render();
					}, false );
				},
				replace: function( d, fresh ) {
					var at = pcIndex( d );
					if ( at >= 0 ) { S.images[ at ] = { id: fresh.id, url: fresh.thumb || fresh.url }; S.dirty = true; focusKey = 'photo'; render(); }
				},
				redraw: function() { render(); },
				title: function() { return S.name || ''; },
				productId: function() { return 0; },
				number: function( d ) { return pcIndex( d ) + 1; }
			} );
		}
		return PC;
	}
	function pcIndex( d ) {
		var at = -1;
		S.images.forEach( function( im, i ) { if ( d && +im.id === +d.id ) { at = i; } } );
		return at;
	}
	function pcMark( im, i ) {
		var PC = pc();
		var d = PC ? PC.known( im.id, { main: 0 === i }, render ) : null;
		return d ? PC.markHtml( d ) : '';
	}
	function pcNote() {
		var PC = pc();
		var d = PC && S.images.length ? PC.known( S.images[ 0 ].id, { main: true }, render ) : null;
		return d ? PC.noteHtml( d, 'builder' ) : '';
	}
	/* Photos ( 6.0.7 review, Matt: easy to overlook, and room for more than one ): the main photo as a tile, the others beside it,
	   Add photos while the plan has room ( the free plan's two image slots ), a Pro chip after that. */
	function photos( ico, cover ) {
		var lim = +B.image_limit || 0, imgs = S.images, h = '';
		if ( imgs.length ) {
			h += '<div class="ecpb-ptile has-img"><img src="' + esc( imgs[ 0 ].url ) + '" alt=""><span class="ecpb-ptile-main">' + esc( T.photo_main ) + '</span>' + pcMark( imgs[ 0 ], 0 ) + '</div>';
		} else {
			h += '<button type="button" class="ecpb-ptile" data-act="photo" data-focus="photo">' + ico + '<b>' + esc( cover ? T.choose_cover : T.choose_photo ) + '</b><span>' + esc( lim ? f( T.photo_free, lim ) : T.photo_hint ) + '</span></button>';
		}
		if ( imgs.length ) {
			h += '<div class="ecpb-thumbs" role="list" aria-label="' + esc( T.photos ) + '">' + imgs.map( function( im, i ) {
				return '<div class="ecpb-thumb' + ( 0 === i ? ' is-main' : '' ) + '" role="listitem"><img src="' + esc( im.url ) + '" alt="">' + pcMark( im, i ) + ( i ? '<button type="button" class="ecpb-thumb-main" data-act="imgmain" data-v="' + i + '" aria-label="' + esc( f( T.photo_make_main, i + 1 ) ) + '" title="' + esc( T.photo_main_btn ) + '">★</button>' : '' ) + '<button type="button" class="x" data-act="imgoff" data-v="' + i + '" aria-label="' + esc( f( T.photo_remove, i + 1 ) ) + '">×</button></div>';
			} ).join( '' );
			if ( ! lim || imgs.length < lim ) {
				h += '<button type="button" class="ecpb-thumb is-add" data-act="photo" data-focus="photo" aria-label="' + esc( T.photo_add ) + '" title="' + esc( T.photo_add ) + '">+</button>';
			} else {
				h += '<button type="button" class="ecpb-thumb is-lock" data-act="upsell" data-v="products|images" aria-label="' + esc( f( T.photo_more_lock, PLAN.plan || 'Pro' ) ) + '" title="' + esc( f( T.photo_more_lock, PLAN.plan || 'Pro' ) ) + '"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></button>';
			}
			h += '</div>';
		}
		return h;
	}
	/* What more the full editor prices ( 6.0.7 review, Matt: basic pricing here, a visual cue for the rest; then: they looked clickable,
	   so each is words with a short note on hover or focus. On Free a Pro one is a button that opens the plans, as its tag says. ) */
	function priceMore() {
		var list = [
			[ 'cost', T.pm_cost, false, '', T.pm_cost_tip ], [ 'unit', T.pm_unit, false, '', T.pm_unit_tip ],
			[ 'volume', T.pm_volume, true, 'products|volume', T.pm_volume_tip ], [ 'roles', T.pm_roles, true, 'products|b2b', T.pm_roles_tip ], [ 'label', T.pm_label, true, 'products|advanced', T.pm_label_tip ]
		];
		var icons = {
			cost: '<path d="M12 2v20"/><path d="M17 6H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
			unit: '<path d="M4 20h16"/><path d="M6 20V9l6-5 6 5v11"/>',
			volume: '<path d="M4 20V12"/><path d="M10 20V8"/><path d="M16 20V4"/>',
			roles: '<circle cx="9" cy="8" r="3"/><path d="M3 20a6 6 0 0 1 12 0"/><path d="M16 4a3 3 0 0 1 0 6"/><path d="M21 20a6 6 0 0 0-4-5.6"/>',
			label: '<path d="M20 12 12 20l-8-8V4h8z"/><circle cx="8" cy="8" r="1.5"/>'
		};
		return '<div class="ecpb-pmore"><p class="ecpb-pmore-h">' + esc( T.pm_head ) + '</p><ul class="ecpb-pmore-l">' + list.map( function( p ) {
			var svg = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + icons[ p[ 0 ] ] + '</svg>';
			var pro = p[ 2 ] && ! PLAN.pro, tip = '<span class="ecpb-pm-tip" role="tooltip" id="ecpb_pmtip_' + p[ 0 ] + '">' + esc( pro ? p[ 4 ] + ' ' + f( T.pm_pro_tip, PLAN.plan || 'Pro' ) : p[ 4 ] ) + '</span>';
			if ( pro ) { return '<li><button type="button" class="ecpb-pm is-pro" data-act="upsell" data-v="' + p[ 3 ] + '" aria-describedby="ecpb_pmtip_' + p[ 0 ] + '">' + svg + '<span class="ecpb-pm-t">' + esc( p[ 1 ] ) + '</span><span class="ecpb-chip-plan">' + esc( PLAN.plan || 'Pro' ) + '</span></button>' + tip + '</li>'; }
			return '<li><span class="ecpb-pm" tabindex="0" aria-describedby="ecpb_pmtip_' + p[ 0 ] + '">' + svg + '<span class="ecpb-pm-t">' + esc( p[ 1 ] ) + '</span></span>' + tip + '</li>';
		} ).join( '' ) + '</ul></div>';
	}
	/* The description, typed or written by the site's AI ( WordPress 7.0's AI Client, a provider under Settings › Connectors ). */
	function descStep( n, k ) {
		var ai = B.ai || {}, row = '';
		var h = '<textarea class="ecpb-input ecpb-desc" data-f="desc" data-focus="desc" rows="5" aria-label="' + esc( T.desc_title ) + '" placeholder="' + esc( f( T.desc_ph, S.name.trim() || k.ex || T.pv_product ) ) + '">' + esc( S.desc ) + '</textarea>';
		if ( ai.ready ) {
			row = '<button type="button" class="ecv2-btn ecpb-ai" data-act="ai" data-focus="ai"' + ( S.aiBusy ? ' disabled aria-busy="true"' : '' ) + '><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg>' + esc( S.aiBusy ? T.ai_busy : ( S.desc.trim() ? T.ai_again : T.ai_write ) ) + '</button><span class="ecpb-muted">' + esc( T.ai_note ) + '</span>';
		} else if ( ai.client && ai.url ) {
			row = '<p class="ecpb-hint">' + esc( T.ai_setup ) + ' <a class="ecpb-link" href="' + esc( ai.url ) + '" target="_blank" rel="noopener">' + esc( T.ai_setup_link ) + '</a></p>';
		}
		if ( row ) { h += '<div class="ecpb-row is-tight ecpb-ai-row">' + row + '</div>'; }
		if ( S.aiError ) { h += '<p class="ecpb-error" role="alert">' + esc( S.aiError ) + '</p>'; }
		return step( S.desc.trim() ? 'done' : 'todo', n, T.desc_title, esc( T.desc_hint ), h, 'desc' );
	}
	function localSku( s ) {
		return String( s || '' ).toUpperCase().normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ).replace( /[^A-Z0-9]+/g, '-' ).replace( /^-|-$/g, '' ).slice( 0, 40 );
	}
	function slugOf( s ) {
		return String( s || '' ).toLowerCase().normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ).replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' ).slice( 0, 190 );
	}
	function namesFresh() { return S.names && S.names.name === S.name.trim() && S.names.sku_in === S.sku && S.names.slug_in === ( S.slugEdit ? S.slug : '' ); }
	function autoSku() { return namesFresh() && S.names.sku ? S.names.sku : localSku( S.name ); }
	function skuTaken() { return !! ( S.sku && namesFresh() && S.names.sku_taken ); }
	function skuNote() {
		if ( skuTaken() ) { return T.sku_taken; }
		return S.sku ? '' : ( S.name.trim() ? T.sku_auto : '' );
	}
	function pageSlug() {
		if ( namesFresh() && S.names.slug ) { return S.names.slug; }
		return slugOf( S.slugEdit && S.slug ? S.slug : S.name );
	}
	function urlText( slug ) {
		var parts = String( B.page_url || '' ).replace( /^https?:\/\//, '' ).split( '%s' );
		return slug ? esc( parts[ 0 ] ) + '<b>' + esc( slug ) + '</b>' + esc( parts[ 1 ] || '' ) : '<span class="ecpb-url-empty">' + esc( T.url_empty ) + '</span>';
	}
	function urlLine() {
		if ( ! B.page_url ) { return ''; }
		var slug = pageSlug();
		if ( S.slugOpen ) {
			var parts = String( B.page_url ).replace( /^https?:\/\//, '' ).split( '%s' );
			return '<div class="ecpb-url is-edit"><span class="ecpb-url-l">' + esc( T.url_label ) + '</span><span class="ecpb-url-base">' + esc( parts[ 0 ] ) + '</span>' + field( 'slug', S.slug || slug, T.url_slug, ' data-focus="slug" data-enter="slugdone" spellcheck="false"', 'ecpb-slug' ) + '<span class="ecpb-url-base">' + esc( parts[ 1 ] || '' ) + '</span><button type="button" class="ecv2-btn ecv2-btn-sm" data-act="slugdone">' + esc( T.url_done ) + '</button></div>';
		}
		return '<p class="ecpb-url"><span class="ecpb-url-l">' + esc( T.url_label ) + '</span> <span class="ecpb-url-v" id="ecpb_url_v">' + urlText( slug ) + '</span> <button type="button" class="ecpb-link" data-act="slugedit" data-focus="slugedit"' + ( slug ? '' : ' hidden' ) + '>' + esc( T.url_edit ) + '</button></p>';
	}
	/* The SKU and address the server would give ( unique ), asked 350 ms after typing stops; drawn without redrawing the page. */
	var namesTimer = null, namesSeq = 0;
	function askNames() {
		clearTimeout( namesTimer );
		namesTimer = setTimeout( function() {
			var sent = { name: S.name.trim(), sku_in: S.sku, slug_in: S.slugEdit ? S.slug : '' }, seq = ++namesSeq;
			if ( ! sent.name && ! sent.sku_in && ! sent.slug_in ) { S.names = null; paintNames(); return; }
			$.post( B.ajax, { action: 'ecv2_product_builder', nonce: B.nonce, do: 'names', name: sent.name, sku: sent.sku_in, slug: sent.slug_in } ).done( function( r ) {
				if ( seq !== namesSeq || ! r || ! r.success || ! r.data ) { return; }
				S.names = $.extend( sent, r.data );
				paintNames();
			} );
		}, 350 );
	}
	function paintNames() {
		var u = document.getElementById( 'ecpb_url_v' ), slug = pageSlug();
		if ( u ) { u.innerHTML = urlText( slug ); }
		var ed = app.querySelector( '[data-act="slugedit"]' );
		if ( ed ) { ed.hidden = ! slug; }
		var sk = app.querySelector( '[data-f="sku"]' );
		if ( sk && ! S.sku && document.activeElement !== sk ) { sk.value = autoSku(); }
		var note = document.getElementById( 'ecpb_sku_note' );
		if ( note ) { note.textContent = skuNote(); note.className = 'ecpb-sku-note' + ( skuTaken() ? ' is-bad' : '' ); }
		if ( sk ) { if ( skuTaken() ) { sk.setAttribute( 'aria-invalid', 'true' ); } else if ( 'sku' !== S.errorField ) { sk.removeAttribute( 'aria-invalid' ); } }
	}
	/* A row of choices. A choice given [ value, label, { upsell, at, what } ] needs Pro: on a store without it, it shows the plan chip and a
	   press opens the plans, never chooses it ( 6.0.7 review, Matt: Per variation was a greyed-out word ). One given { chip: true }
	   carries the chip and can still be chosen: its step then says it is part of the plan, as a membership's billing does ( #774 ). */
	function seg( act, current, list, label, disabledFn ) {
		return '<div class="ecpb-seg" role="group" aria-label="' + esc( label ) + '">' + list.map( function( o ) {
			var pro = o[ 2 ] && ! PLAN.pro;
			if ( pro && ! o[ 2 ].chip && current !== o[ 0 ] ) { return '<button type="button" class="is-pro"' + proAct( o[ 2 ].upsell, o[ 2 ].at, o[ 2 ].what ) + ' data-seg="' + act + ':' + esc( o[ 0 ] ) + '">' + esc( o[ 1 ] ) + ' ' + planChip() + '</button>'; }
			var dis = disabledFn && disabledFn( o[ 0 ] );
			return '<button type="button"' + ( pro ? ' class="is-pro"' : '' ) + ' data-act="' + act + '" data-v="' + esc( o[ 0 ] ) + '" aria-pressed="' + ( current === o[ 0 ] ) + '"' + ( dis ? ' disabled' : '' ) + '>' + esc( o[ 1 ] ) + ( pro ? ' ' + planChip() : '' ) + '</button>';
		} ).join( '' ) + '</div>';
	}
	function payStep( n ) {
		var rec = 'once' !== S.pay, lock = featLock( 'bills' );
		var h = seg( 'pay', S.pay, [ [ 'once', T.pay_once ], [ 'month', T.pay_month, { chip: true } ], [ 'year', T.pay_year, { chip: true } ] ], T.pay_title );
		if ( lock ) { h += lock; }
		else if ( rec && ! PLAN.pro ) { h += lockNote( T.mix_bills, 'subscriptions|' ); }
		else if ( rec ) {
			h += '<div class="ecpb-row is-tight ecpb-muted"><span>' + esc( T.trial ) + '</span>' + field( 'trial', S.trial, T.trial, ' inputmode="numeric" placeholder="0"', 'is-num is-small' ) + '<span>' + esc( T.days ) + '</span></div>';
			if ( ! B.subscriptions ) { h += '<div class="ecpb-note is-warn">' + esc( T.billed_connect ) + ' <a href="' + esc( B.payments_url ) + '" target="_blank" rel="noopener">' + esc( T.connect_stripe ) + '</a></div>'; }
			h += '<p class="ecpb-hint">' + esc( T.pay_both ) + '</p>';
		}
		return step( lock || ( rec && ! B.subscriptions ) ? 'warn' : 'done', n, S.access ? T.pay_title : T.pay_title_buy, esc( rec ? T.pay_rec_text : T.pay_once_text ), h, 'pay' );
	}
	function pagesStep( n, k ) {
		var lessons = +k.lessons, chosen = Object.keys( S.pages ), h = '';
		h += '<div class="ecpb-row ecpb-chosen">' + chosen.map( function( id ) { return '<span class="ecpb-val">' + esc( S.pages[ id ] ) + '<button type="button" class="x" data-act="pageoff" data-v="' + esc( id ) + '" aria-label="' + esc( T.remove + ' ' + S.pages[ id ] ) + '">×</button></span>'; } ).join( '' ) + S.newPages.map( function( t, i ) { return '<span class="ecpb-val is-new">' + esc( t ) + ' <small>' + esc( T.pages_made ) + '</small><button type="button" class="x" data-act="newpageoff" data-v="' + i + '" aria-label="' + esc( T.remove + ' ' + t ) + '">×</button></span>'; } ).join( '' ) + '</div>';
		h += '<input class="ecpb-input" type="search" data-pq data-focus="pq" value="' + esc( S.pageQuery ) + '" placeholder="' + esc( T.pages_search ) + '" aria-label="' + esc( T.pages_search ) + '" aria-controls="ecpb_pres">';
		h += '<div id="ecpb_pres" class="ecpb-pres">' + pageResults() + '</div>';
		h += '<div class="ecpb-row is-tight ecpb-newpage">' + field( 'newPage', S.newPage || '', T.pages_new, ' data-focus="newpage" placeholder="' + esc( T.pages_new ) + '" data-enter="newpage"' ) + '<button type="button" class="ecv2-btn" data-act="newpage">' + esc( lessons ? T.pages_new_lesson : T.pages_new_btn ) + '</button></div>';
		h += '<p class="ecpb-hint">' + esc( T.pages_note ) + '</p>';
		var count = chosen.length + S.newPages.length;
		return step( count ? 'done' : 'todo', n, lessons ? T.pages_lessons : T.pages_title, esc( lessons ? T.pages_hint_lessons : T.pages_hint ), h, 'pages' );
	}
	function pageResults() {
		if ( S.pageBusy && ! S.pageResults ) { return '<p class="ecpb-hint">…</p>'; }
		var list = S.pageResults || [];
		if ( ! list.length ) { return '<p class="ecpb-hint">' + esc( T.pages_none ) + '</p>'; }
		return '<ul>' + list.map( function( p ) {
			var on = !! S.pages[ p.id ];
			return '<li><label class="ecpb-check' + ( p.own ? ' is-off' : '' ) + '"><input type="checkbox" data-chg="page" data-v="' + p.id + '" data-title="' + esc( p.title ) + '"' + ( on ? ' checked' : '' ) + ( p.own ? ' disabled' : '' ) + '> <span>' + esc( p.title ) + ' <small>' + esc( p.type ) + ( 'publish' !== p.status ? ' · ' + esc( p.status ) : '' ) + '</small>' + ( p.own ? ' <small class="ecpb-muted">' + esc( T.pages_own ) + '</small>' : '' ) + '</span></label></li>';
		} ).join( '' ) + '</ul>';
	}
	function fileStep( n, k ) {
		var h = featLock( 'dl' ) + '<div class="ecpb-row">' + ( S.file ? '<span class="ecpb-file">' + esc( S.fileName || S.file ) + '</span><button type="button" class="ecpb-link" data-act="file">' + esc( T.change ) + '</button>' : '<button type="button" class="ecv2-btn" data-act="file">' + esc( T.file_choose ) + '</button>' ) + '<span class="ecpb-muted">' + esc( k.files || T.file_any ) + '</span></div>';
		h += '<div class="ecpb-row is-tight ecpb-muted"><span>' + esc( T.file_limit ) + '</span>' + field( 'downloads', S.downloads, T.file_limit, ' inputmode="numeric" placeholder="' + esc( T.no_limit ) + '"', 'is-num' ) + '<span>· ' + esc( T.file_days ) + '</span>' + field( 'days', S.days, T.file_days, ' inputmode="numeric" placeholder="' + esc( T.ever ) + '"', 'is-num is-small' ) + '<span>' + esc( T.days ) + '</span></div>';
		if ( 'ebook' === k.id && ! S.ships ) { h += '<p class="ecpb-hint">' + esc( T.file_paperback ) + '</p>'; }
		if ( +k.free ) { h += '<p class="ecpb-hint">' + esc( T.file_free ) + '</p>'; }
		return step( S.file ? 'done' : 'todo', n, 'ebook' === k.id ? T.file_title_ebook : T.file_title, esc( T.file_hint ), h, 'file' );
	}
	/* 6.0.8: how a booking product is booked: the model and the first facts. Its hours, people, prices and changes are set in the
	   product's Booking settings, where Create opens it. */
	function bookNum( key, value, label, after ) {
		return '<label class="ecpb-field"><span>' + esc( label ) + '</span><span class="ecpb-row is-tight">' + field( key, value, label, ' inputmode="numeric"', 'is-num is-small' ) + ( after ? '<span class="ecpb-muted">' + esc( after ) + '</span>' : '' ) + '</span></label>';
	}
	function bookStep( n ) {
		var model = S.bookModel || 'appointment';
		var places = { appointment: T.book_places_appt, rental: T.book_places_rental, stay: T.book_places_stay, sessions: T.book_places_sessions }[ model ];
		var h = seg( 'bookmodel', model, [ [ 'appointment', T.book_appointment ], [ 'rental', T.book_rental ], [ 'stay', T.book_stay ], [ 'sessions', T.book_sessions ] ], T.book_title );
		h += '<div class="ecpb-row is-fields">';
		if ( 'appointment' === model || 'sessions' === model ) { h += bookNum( 'bookLength', S.bookLength, T.book_length, T.book_minutes ); }
		if ( 'rental' === model ) { h += '<div class="ecpb-field"><span>' + esc( T.book_unit ) + '</span>' + seg( 'bookunit', S.bookUnit, [ [ 'hour', T.book_hour ], [ 'day', T.book_day ], [ 'week', T.book_week ] ], T.book_unit ) + '</div>'; }
		if ( 'stay' === model ) { h += bookNum( 'bookNights', S.bookNights, T.book_nights, T.book_nights_unit ); }
		h += bookNum( 'bookPlaces', S.bookPlaces, places, '' ) + '</div>';
		if ( 'sessions' === model ) {
			h += '<div class="ecpb-row is-fields"><label class="ecpb-field"><span>' + esc( T.book_first ) + '</span><input class="ecpb-input" type="date" data-f="bookDate" value="' + esc( S.bookDate ) + '"></label><label class="ecpb-field"><span>' + esc( T.book_first_time ) + '</span><input class="ecpb-input" type="time" data-f="bookTime" value="' + esc( S.bookTime ) + '"></label></div>';
		}
		h += '<p class="ecpb-hint">' + esc( T.book_hint ) + '</p>';
		return step( 'done', n, T.book_title, '', h, 'book' );
	}
	function eventStep( n ) {
		var h = '<div class="ecpb-row is-fields"><label class="ecpb-field is-grow"><span>' + esc( T.event_when ) + '</span>' + field( 'when', S.when, T.event_when, ' placeholder="' + esc( T.event_when_eg ) + '"' ) + '</label><label class="ecpb-field is-grow"><span>' + esc( T.event_where ) + '</span>' + field( 'where', S.where, T.event_where, ' placeholder="' + esc( T.event_where_eg ) + '"' ) + '</label></div><p class="ecpb-hint">' + esc( T.event_note ) + '</p>';
		return step( S.when ? 'done' : 'todo', n, T.event_title, '', h, 'event' );
	}
	function inputsStep( n, list, title, hint, weeks ) {
		var h = PLAN.pro ? '<div class="ecpb-row">' + list.map( function( x ) { return '<button type="button" class="ecpb-chip" data-act="input" data-v="' + x[ 0 ] + '" aria-pressed="' + !! S.inputs[ x[ 0 ] ] + '">' + esc( x[ 1 ] ) + '</button>'; } ).join( '' ) + '</div>' : lockNote( T.inputs_lock, 'products|modifiers' );
		if ( weeks ) { h += '<div class="ecpb-row is-tight ecpb-muted"><span>' + esc( T.made_weeks ) + '</span>' + field( 'weeks', S.weeks, T.weeks, ' inputmode="numeric" placeholder="2"', 'is-num is-small' ) + '<span>' + esc( T.weeks ) + '</span></div>'; }
		return step( 'done', n, title, esc( hint ), h, 'inputs' );
	}
	function baseStep( n, base ) {
		if ( 'giftcard' === base ) {
			var h = '<div class="ecpb-row">' + S.amounts.map( function( a, i ) { return '<span class="ecpb-val">' + esc( money( a ) ) + '<button type="button" class="x" data-act="amountoff" data-v="' + i + '" aria-label="' + esc( T.remove + ' ' + money( a ) ) + '">×</button></span>'; } ).join( '' ) + '</div><div class="ecpb-row is-tight">' + moneyField( 'newAmount', S.newAmount || '', T.gc_add, false, ' data-focus="newAmount" data-enter="amount"' + ( missingHas( 'amounts' ) && S.showMissing ? ' aria-invalid="true" aria-describedby="ecpb_miss_amounts"' : '' ) ) + '<button type="button" class="ecv2-btn" data-act="amount">' + esc( T.gc_add ) + '</button></div>';
			if ( 'amounts' === S.errorField ) { h += '<p class="ecpb-error" role="alert">' + esc( S.error ) + '</p>'; } else { h += missMark( 'amounts' ); }
			return step( S.amounts.length ? 'done' : 'todo', n, T.gc_title, esc( T.gc_hint ), h, 'amounts' );
		}
		if ( 'donation' === base ) { return step( 'done', n, T.don_title, esc( T.don_hint ), moneyField( 'min', S.min, T.don_title ), 'min' ); }
		if ( 'inquiry' === base ) { return step( 'done', n, T.quote_title, esc( T.quote_hint ), '', 'quote' ); }
		if ( 'seasonal' === base ) { return step( 'done', n, T.season_title, esc( T.season_hint ), field( 'phrase', S.phrase, T.season_title, ' placeholder="' + esc( T.season_eg ) + '"' ), 'phrase' ); }
		return step( 'done', n, T.pickup_title, esc( T.pickup_hint ), '<a class="ecpb-link" href="admin.php?page=wp-easycart-settings&subpage=schedule" target="_blank" rel="noopener">' + esc( T.pickup_link ) + '</a>', 'pickup' );
	}
	/* Variations ( 6.0.7 review, Matt ): a choice is added with Enter or Add ( a comma can be part of a choice ) and a pasted list adds a
	   choice a line; a choice is renamed by clicking it; options move up and down, choices move by dragging or Alt and the arrow keys;
	   the first option can have photos for each choice; Each variation sets a SKU, price, weight, stock and on / off for each variation
	   ( both Pro ). */
	function optsStep( n, k ) {
		var h = '', presets = B.presets || {}, savedCount = +( ( SAVED.counts || {} ).versions || 0 ), many = S.opts.length > 1;
		S.opts.forEach( function( o, i ) {
			var moves = many ? moveBtns( i, o ) : '';
			var vals;
			if ( o.set ) {
				/* One of the store's saved option sets ( 6.0.7 ): its choices as they are, shared with the products that use it. */
				vals = o.vals.slice( 0, 12 ).map( function( v ) { return '<span class="ecpb-val is-saved">' + ( 'swatches' === o.style && v.c ? '<span class="ecpb-dot" style="background:' + esc( v.c ) + '" aria-hidden="true"></span>' : '' ) + esc( v.n ) + '</span>'; } ).join( '' );
				if ( o.vals.length > 12 ) { vals += '<span class="ecpb-val is-more">' + esc( f( T.more, o.vals.length - 12 ) ) + '</span>'; }
				h += '<div class="ecpb-opt is-saved"><div class="ecpb-row ecpb-opt-top"><b class="ecpb-opt-saved">' + esc( o.name ) + '</b><span class="ecpb-tag">' + esc( T.opt_saved ) + '</span>' + moves + '<button type="button" class="ecpb-link" data-act="oremove" data-i="' + i + '" data-focus="orm' + i + '" aria-label="' + esc( T.remove + ' ' + o.name ) + '">' + esc( T.remove ) + '</button></div><div class="ecpb-vals">' + vals + '</div><p class="ecpb-hint">' + esc( T.opt_saved_note ) + '</p>' + valuePhotos( o, i ) + '</div>';
				return;
			}
			var colour = /colou?r|farbe|couleur|kleur|colore|farve/i.test( o.name ) || 'swatches' === o.style;
			var styles = colour ? '<span class="ecpb-muted">' + esc( T.shown_as ) + '</span>' + seg( 'ostyle', o.style, [ [ 'swatches', T.swatches ], [ 'dropdown', T.dropdown ] ], T.shown_as ).replace( /data-act="ostyle"/g, 'data-act="ostyle" data-i="' + i + '"' ) : '';
			vals = o.vals.map( function( v, j ) {
				var sw = 'swatches' === o.style ? '<label class="ecpb-swatch" style="background:' + esc( v.c || '#cccccc' ) + '"><input type="color" value="' + esc( v.c || '#cccccc' ) + '" data-swatch="' + i + ':' + j + '" aria-label="' + esc( f( T.color_of, v.n ) ) + '"></label>' : '';
				if ( S.vedit === i + ':' + j ) {
					return '<span class="ecpb-val is-edit">' + sw + '<input class="ecpb-input ecpb-val-in" data-vrename="' + i + ':' + j + '" data-focus="vrename" value="' + esc( v.n ) + '" size="' + Math.max( 4, v.n.length + 2 ) + '" aria-label="' + esc( f( T.val_rename, v.n ) ) + '"></span>';
				}
				return '<span class="ecpb-val" draggable="true" data-vchip="' + i + ':' + j + '">' + sw + '<span class="ecpb-val-t" role="button" tabindex="0" data-act="vedit" data-i="' + i + '" data-j="' + j + '" data-vmove="' + i + ':' + j + '" data-focus="vchip' + i + ':' + j + '" aria-label="' + esc( f( T.val_aria, v.n, j + 1, o.vals.length ) ) + '" title="' + esc( T.val_title ) + '">' + esc( v.n ) + '</span><button type="button" class="x" aria-label="' + esc( T.remove + ' ' + v.n ) + '" data-act="vx" data-i="' + i + '" data-j="' + j + '">×</button></span>';
			} ).join( '' );
			/* Focus order ( 6.0.7 review, Matt: Tab out of a new set's name went to Remove ): the name, its choices and Add a value box, then
			   the set's own controls ( Shown as, up and down, Remove ), which CSS still draws in the head row beside the name. */
			var tools = '<div class="ecpb-opt-tools">' + styles + moves + '<button type="button" class="ecpb-link" data-act="oremove" data-i="' + i + '" data-focus="orm' + i + '" aria-label="' + esc( T.remove + ' ' + ( o.name || T.opt_name ) ) + '">' + esc( T.remove ) + '</button></div>';
			h += '<div class="ecpb-opt is-list"><input class="ecpb-input ecpb-opt-name" value="' + esc( o.name ) + '" data-oname="' + i + '" data-focus="oname' + i + '" placeholder="' + esc( T.opt_name ) + '" aria-label="' + esc( T.opt_name ) + '">' + ( '' === o.name ? '<p class="ecpb-hint">' + esc( T.opt_custom_hint ) + '</p>' : '' );
			h += ( vals ? '<div class="ecpb-vals" data-vals="' + i + '">' + vals + '</div>' : '' );
			h += '<div class="ecpb-addrow"><input class="ecpb-input ecpb-addval" data-addval="' + i + '" data-focus="add' + i + '" placeholder="' + esc( 'swatches' === o.style ? T.add_color : T.add_value ) + '" aria-label="' + esc( T.add_value + ': ' + ( o.name || T.opt_name ) ) + '" aria-describedby="ecpb_addhint' + i + '"><button type="button" class="ecv2-btn ecv2-btn-sm" data-act="vadd" data-i="' + i + '" data-focus="vadd' + i + '">' + esc( T.add ) + '</button></div>';
			h += '<p class="ecpb-hint ecpb-addhint' + ( o.note ? ' is-warn' : '' ) + '" id="ecpb_addhint' + i + '"' + ( o.note ? ' role="alert"' : '' ) + '>' + esc( o.note || ( o.vals.length > 1 ? T.add_hint_move : ( o.vals.length ? T.add_hint_one : T.add_hint ) ) ) + '</p>' + valuePhotos( o, i ) + tools + '</div>';
		} );
		var used = S.opts.map( function( o ) { return o.key; } );
		/* Size, Color … for the kind; "+ Something else" ( Style ) gave way to "+ Your own list" ( Matt: unclear ). */
		var left = ( k.presets || [ 'size', 'color' ] ).filter( function( x ) { return 'other' !== x && presets[ x ] && used.indexOf( x ) < 0; } );
		if ( S.opts.length < PLAN.limit ) {
			/* 6.0.7 ( Matt: "Start from" over "+ Your own list" alone read as a bug ): with nothing left to start from, one button that says
			   what it does, no heading. */
			var own = left.length ? T.opt_custom : ( S.opts.length ? ( T.opt_new_more || T.opt_custom ) : ( T.opt_new || T.opt_custom ) );
			h += '<div class="ecpb-addopt">' + ( left.length ? '<p class="ecpb-addopt-h">' + esc( S.opts.length ? T.opt_add_head : T.opt_quick ) + '</p>' : '' ) + '<div class="ecpb-row">' + left.map( function( x ) { return '<button type="button" class="ecv2-btn" data-act="oadd" data-v="' + x + '" data-focus="oadd_' + x + '">' + esc( presets[ x ].label ) + '</button>'; } ).join( '' ) + '<button type="button" class="ecv2-btn" data-act="oadd" data-v="" data-focus="oadd_custom">' + esc( own ) + '</button></div>';
			if ( savedCount > cbTaken( 'sets' ).length ) {
				h += combo( 'sets', T.opt_reuse, savedCount > 8 ? f( T.opt_reuse_many, countText( savedCount ) ) : T.opt_reuse_pick );
			}
			if ( 'function' === typeof window.ecosv2_open ) {
				h += '<p class="ecpb-hint ecpb-builder-link"><button type="button" class="ecpb-link" data-act="obuild" data-focus="obuild">' + esc( T.opt_builder ) + '</button> ' + esc( T.opt_builder_hint ) + '</p>';
			}
			h += '</div>';
		} else if ( ! PLAN.pro ) {
			h += lockNote( T.opt_third, 'products|variants' );
		}
		var vars = variations();
		if ( vars.length ) {
			h += '<p class="ecpb-vcount"><b>' + esc( 1 === vars.length ? T.variation : f( T.variations, vars.length ) ) + '</b>' + ( PLAN.pro ? '' : ' · ' + esc( f( T.var_free, money( priceOf() ), PLAN.plan || 'Pro' ) ) ) + '</p>';
			if ( PLAN.pro ) {
				h += variantTable( vars );
			} else {
				h += '<div class="ecpb-varlist">' + vars.slice( 0, 8 ).map( function( v ) { return '<span>' + esc( names( v ).join( ' / ' ) ) + '</span>'; } ).join( '' ) + ( vars.length > 8 ? '<span>' + esc( f( T.more, vars.length - 8 ) ) + '</span>' : '' ) + '</div>' + lockNote( T.vt_lock, 'products|variants' );
			}
		}
		var named = { tickets: [ T.opts_tickets, T.hint_tickets ], workshop: [ T.opts_sessions, T.hint_sessions ], appointment: [ T.opts_lengths, T.hint_lengths ], service: [ T.opts_packages, T.hint_packages ], book: [ T.opts_formats, T.hint_formats ] }[ k.id ] || [ T.opts_title, T.opts_hint ];
		var ohint = S.opts.length ? ( 'like' === S.quick && S.from && quickMode() ? f( T.qs_opts_like, S.from.title ) : T.opts_done ) : named[ 1 ];
		return step( S.opts.length ? 'done' : 'todo', n, named[ 0 ], esc( ohint ), h, 'opts' );
	}
	/* Up and down ( 6.0.7 review, Matt: the arrows did nothing ). Photos for each choice follow the first option, so while they are on
	   that option says it stays first and the others move among themselves; no arrows where no move can happen. */
	function moveBtns( i, o ) {
		if ( S.vimgOn && 0 === i ) {
			return '<span class="ecpb-opin" tabindex="0" aria-describedby="ecpb_opin_tip"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 17v5"/><path d="M9 3h6l-1 6 3 3v2H7v-2l3-3z"/></svg>' + esc( T.opt_first ) + '<span class="ecpb-pm-tip" role="tooltip" id="ecpb_opin_tip">' + esc( f( T.opt_pinned, o.name || T.opt_name ) ) + '</span></span>';
		}
		var lo = S.vimgOn ? 1 : 0, hi = S.opts.length - 1;
		if ( hi - lo < 1 ) { return ''; }
		return '<span class="ecpb-omove">' + moveBtn( i, -1, o, i <= lo ) + moveBtn( i, 1, o, i >= hi ) + '</span>';
	}
	function moveBtn( i, dir, o, off ) {
		var svg = dir < 0 ? '<path d="m6 15 6-6 6 6"/>' : '<path d="m6 9 6 6 6-6"/>';
		return '<button type="button" class="ecpb-ibtn" data-act="omove" data-i="' + i + '" data-v="' + dir + '" data-focus="om' + dir + ':' + i + '"' + ( off ? ' disabled' : '' ) + ' aria-label="' + esc( f( dir < 0 ? T.opt_up : T.opt_down, o.name || T.opt_name ) ) + '" title="' + esc( dir < 0 ? T.move_up : T.move_down ) + '"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + svg + '</svg></button>';
	}
	/* Photos for each choice of the first option ( 6.0.7 review, Matt: a way to build variation images; Pro ). The store shows a
	   choice's photos when it is picked; per-option photos follow the first option, so turning them on moves the option first. */
	var CAM = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg>';
	function valuePhotos( o, i ) {
		if ( ! o.vals.length ) { return ''; }
		if ( ! ( S.vimgOn && 0 === i ) ) {
			if ( S.vimgOn ) { return ''; }
			if ( ! PLAN.pro ) { return '<button type="button" class="ecpb-vimg-on is-pro" data-act="upsell" data-v="products|images">' + CAM + esc( f( T.vimg_offer, o.name || T.opt_name ) ) + '<span class="ecpb-chip-plan">' + esc( PLAN.plan || 'Pro' ) + '</span></button>'; }
			return '<button type="button" class="ecpb-vimg-on" data-act="vimg" data-i="' + i + '" data-focus="vimg' + i + '">' + CAM + esc( f( T.vimg_offer, o.name || T.opt_name ) ) + '</button>';
		}
		var rows = o.vals.map( function( v ) {
			var list = S.vimgs[ v.id ] || [];
			return '<div class="ecpb-vimg-row"><span class="ecpb-vimg-n">' + ( v.c ? '<span class="ecpb-dot" style="background:' + esc( v.c ) + '" aria-hidden="true"></span>' : '' ) + esc( v.n ) + '</span><div class="ecpb-thumbs is-small" role="list" aria-label="' + esc( f( T.vimg_list, v.n ) ) + '">' + list.map( function( im, j ) {
				return '<div class="ecpb-thumb" role="listitem"><img src="' + esc( im.url ) + '" alt=""><button type="button" class="x" data-act="vimgoff" data-v="' + esc( v.id ) + ':' + j + '" aria-label="' + esc( f( T.vimg_remove, j + 1, v.n ) ) + '">×</button></div>';
			} ).join( '' ) + '<button type="button" class="ecpb-thumb is-add" data-act="vimgadd" data-v="' + esc( v.id ) + '" data-focus="vimgadd' + esc( v.id ) + '" aria-label="' + esc( f( T.vimg_add, v.n ) ) + '" title="' + esc( f( T.vimg_add, v.n ) ) + '">+</button></div></div>';
		} ).join( '' );
		return '<div class="ecpb-vimg"><div class="ecpb-row ecpb-vimg-top"><b>' + CAM + esc( f( T.vimg_title, o.name || T.opt_name ) ) + '</b><button type="button" class="ecpb-link" data-act="vimgx" data-focus="vimgx">' + esc( T.vimg_off ) + '</button></div><p class="ecpb-hint">' + esc( T.vimg_hint ) + '</p>' + rows + '</div>';
	}
	/* Each variation ( 6.0.7 review, Matt: a SKU, weight … for each, as the product editor offers; a value for all to start with ).
	   Empty boxes keep the product's own; counts are whole numbers. Pro. */
	function variantTable( vars ) {
		var per = 'variant' === S.stock, m = B.money || {};
		var cols = [ [ 'sku', T.vt_sku ], [ 'price', T.vt_price ] ], sym = esc( m.symbol || '$' ), unit = esc( B.weight_unit || 'lb' );
		if ( S.ships ) { cols.push( [ 'weight', T.vt_weight ] ); }
		if ( per ) { cols.push( [ 'q', T.vt_stock ] ); }
		var fills = cols.filter( function( c ) { return 'sku' !== c[ 0 ]; } );
		var fcol = fills.some( function( c ) { return c[ 0 ] === S.vfill; } ) ? S.vfill : ( per ? 'q' : 'price' );
		var h = '<div class="ecpb-vt" id="ecpb_vt" tabindex="-1"><div class="ecpb-vt-head"><b>' + esc( T.vt_title ) + '</b><span class="ecpb-muted">' + esc( T.vt_hint ) + '</span></div>';
		h += '<div class="ecpb-vt-fill" role="group" aria-label="' + esc( T.vt_fill ) + '"><span>' + esc( T.vt_fill ) + '</span><select class="ecpb-select is-small" data-chg="vfill" aria-label="' + esc( T.vt_fill_what ) + '">' + fills.map( function( c ) { return '<option value="' + c[ 0 ] + '"' + ( c[ 0 ] === fcol ? ' selected' : '' ) + '>' + esc( c[ 1 ] ) + '</option>'; } ).join( '' ) + '</select>';
		h += '<input class="ecpb-input is-num is-small" data-vfill data-focus="vfillval" inputmode="' + ( 'q' === fcol ? 'numeric' : 'decimal' ) + '" value="' + esc( S.vfillVal ) + '" placeholder="' + ( 'q' === fcol ? '10' : '0' ) + '" aria-label="' + esc( T.vt_fill_value ) + '">';
		h += '<button type="button" class="ecv2-btn ecv2-btn-sm" data-act="vfill" data-focus="vfill">' + esc( f( T.vt_apply, vars.length ) ) + '</button><button type="button" class="ecpb-link" data-act="vskus" data-focus="vskus">' + esc( T.vt_skus ) + '</button></div>';
		var shown = vars.slice( 0, 100 ), base = S.sku || autoSku();
		h += '<div class="ecpb-vt-wrap"><table class="ecpb-vt-t"><thead><tr><th scope="col">' + esc( T.vq_variation ) + '</th>' + cols.map( function( c ) { return '<th scope="col">' + esc( c[ 1 ] ) + '</th>'; } ).join( '' ) + '<th scope="col">' + esc( T.vt_on ) + '</th></tr></thead><tbody>';
		h += shown.map( function( v, i ) {
			var d = S.vdata[ vkey( v ) ] || {}, label = names( v ).join( ' / ' ), on = false !== d.on;
			var cells = cols.map( function( c ) {
				var col = c[ 0 ], ph = { sku: T.vt_sku_ph, price: moneyNum( priceOf() ), weight: S.weight || '0', q: '0' }[ col ];
				var box = '<input class="ecpb-input ' + ( 'sku' === col ? 'is-sku' : 'is-num' ) + '" data-vd="' + i + ':' + col + '" data-focus="vd' + i + ':' + col + '" inputmode="' + ( 'q' === col ? 'numeric' : ( 'sku' === col ? 'text' : 'decimal' ) ) + '" value="' + esc( null == d[ col ] ? '' : d[ col ] ) + '" placeholder="' + esc( ph ) + '"' + ( 'sku' === col && base ? ' title="' + esc( f( T.vt_sku_title, base ) ) + '"' : '' ) + ' aria-label="' + esc( f( T.vt_cell, c[ 1 ], label ) ) + '">';
				if ( 'price' === col ) { box = '<span class="ecpb-cell-unit">' + ( m.left || m.before ? '<span>' + sym + '</span>' + box : box + '<span>' + sym + '</span>' ) + '</span>'; }
				if ( 'weight' === col ) { box = '<span class="ecpb-cell-unit">' + box + '<span>' + unit + '</span></span>'; }
				return '<td>' + box + '</td>';
			} ).join( '' );
			return '<tr' + ( on ? '' : ' class="is-off"' ) + '><th scope="row">' + esc( label ) + '</th>' + cells + '<td><label class="ecpb-switch is-small"><input type="checkbox" role="switch" data-vd="' + i + ':on" data-focus="vd' + i + ':on"' + ( on ? ' checked' : '' ) + ' aria-label="' + esc( f( T.vt_on_aria, label ) ) + '"><span class="ecpb-switch-ui" aria-hidden="true"></span></label></td></tr>';
		} ).join( '' ) + '</tbody></table></div>';
		if ( vars.length > shown.length ) { h += '<p class="ecpb-hint">' + esc( f( T.vt_more, vars.length - shown.length ) ) + '</p>'; }
		return h + '</div>';
	}
	/* A price as the store writes it, without the symbol ( 69.00, 69,00 ). */
	function moneyNum( amount ) {
		var m = B.money || {}, dec = null == m.decimals ? 2 : +m.decimals, s = Math.max( 0, +amount || 0 ).toFixed( dec );
		return dec ? s.replace( '.', m.dec || '.' ) : s;
	}
	/* A SKU for each variation from the product's: TEE-SMALL-RED. */
	function skuPart( s ) { return String( s || '' ).toUpperCase().replace( /[^A-Z0-9]+/g, '' ).slice( 0, 8 ); }
	/* Modifiers ( 6.0.7, Pro ): the store's saved modifiers attached, or a new one from the option set builder. */
	function modById( id ) { return CACHE.modifiers[ id ] || null; }
	function modsStep( n ) {
		if ( ! PLAN.pro ) {
			return step( 'todo', n, T.mods_title, esc( T.mods_hint ), lockNote( T.mods_lock, 'products|modifiers' ), 'mods' );
		}
		var total = +( ( SAVED.counts || {} ).modifiers || 0 ), h = '';
		if ( S.mods.length ) {
			h += '<ul class="ecpb-mods" aria-label="' + esc( T.mods_added ) + '">' + S.mods.map( function( id, i ) {
				var m = modById( id );
				return m ? '<li><span class="ecpb-mod-text"><b>' + esc( m.name ) + '</b><span>' + esc( m.kind + ( m.sample ? ' · ' + m.sample : '' ) ) + '</span></span><button type="button" class="ecpb-link" data-act="moff" data-v="' + i + '">' + esc( T.remove ) + '</button></li>' : '';
			} ).join( '' ) + '</ul>';
		}
		var own = S.addons.map( function( a, i ) {
			return '<li><span class="ecpb-mod-text"><b>' + esc( a.name ) + '</b><span>' + esc( ( a.items || [] ).slice( 0, 4 ).map( function( it ) { return it.name; } ).join( ', ' ) ) + '</span></span><span class="ecpb-tag">' + esc( T.qs_copied ) + '</span><button type="button" class="ecpb-link" data-act="addonoff" data-v="' + i + '">' + esc( T.remove ) + '</button></li>';
		} ).concat( S.copyInputs.map( function( x, i ) {
			return '<li><span class="ecpb-mod-text"><b>' + esc( x.label ) + '</b></span><span class="ecpb-tag">' + esc( T.qs_copied ) + '</span><button type="button" class="ecpb-link" data-act="cinoff" data-v="' + i + '">' + esc( T.remove ) + '</button></li>';
		} ) );
		if ( own.length ) { h += '<ul class="ecpb-mods ecpb-mods-own" aria-label="' + esc( T.qs_copied ) + '">' + own.join( '' ) + '</ul>'; }
		h += '<div class="ecpb-row is-fields">';
		if ( total ) {
			h += combo( 'mods', T.mods_attach, total > 8 ? f( T.mods_pick_many, countText( total ) ) : T.mods_pick );
		}
		if ( 'function' === typeof window.ecosv2_open ) {
			h += '<button type="button" class="ecv2-btn ecpb-mods-new" data-act="mbuild" data-focus="mbuild">' + esc( T.mods_new ) + '</button>';
		}
		h += '</div>';
		if ( ! total ) { h += '<p class="ecpb-hint">' + esc( T.mods_none ) + '</p>'; }
		var mhint = ( S.mods.length || own.length ) && 'like' === S.quick && S.from && quickMode() ? f( T.qs_opts_like, S.from.title ) : T.mods_hint;
		return step( S.mods.length || own.length ? 'done' : 'todo', n, T.mods_title, esc( mhint ), h, 'mods' );
	}
	function variations() {
		var lists = S.opts.map( function( o ) { return o.vals; } ).filter( function( l ) { return l.length; } );
		if ( ! lists.length ) { return []; }
		return lists.reduce( function( acc, l ) { var out = []; acc.forEach( function( a ) { l.forEach( function( b ) { out.push( a.concat( [ b ] ) ); } ); } ); return out; }, [ [] ] );
	}
	function priceOf() { return num( S.price ); }
	function billStep( n ) {
		var h = seg( 'pay', 'year' === S.pay ? 'year' : 'month', [ [ 'month', T.bill_month ], [ 'year', T.bill_year ] ], T.billing ) + '<div class="ecpb-row is-tight ecpb-muted"><span>' + esc( T.trial ) + '</span>' + field( 'trial', S.trial, T.trial, ' inputmode="numeric" placeholder="0"', 'is-num is-small' ) + '<span>' + esc( T.days ) + '</span></div>';
		if ( S.ships ) { h += '<p class="ecpb-hint">' + esc( T.billed_ships ) + '</p>'; }
		var lock = featLock( 'bills' );
		if ( lock ) { h = lock + h; }
		else if ( ! B.subscriptions ) { h += '<div class="ecpb-note is-warn">' + esc( T.billed_connect ) + ' <a href="' + esc( B.payments_url ) + '" target="_blank" rel="noopener">' + esc( T.connect_stripe ) + '</a></div>'; }
		return step( B.subscriptions && ! lock ? 'done' : 'warn', n, T.billing, B.subscriptions ? esc( T.billed_stripe ) : '', h, 'bill' );
	}
	/* Stock follows the versions until the seller picks ( 6.0.7 review, Matt: a product that ships in versions is almost always counted
	   per variation ): Per variation ( Pro ) once it has versions, back when it has none. */
	function autoStock() {
		var k = kind();
		if ( ! k || S.stockSet || +k.event || +k.release ) { return; }
		if ( variations().length && S.ships && PLAN.pro ) { S.stock = 'variant'; }
		else if ( 'variant' === S.stock ) { S.stock = S.stockBack || 'none'; }
	}
	function stockStep( n, k ) {
		var event = +k.event, txt = B.square && B.square.stock ? T.stock_square : ( event ? T.stock_places : T.stock_hint );
		var vars = variations(), hasVars = vars.length > 0;
		if ( 'variant' === S.stock && ! S.stockSet && ! ( B.square && B.square.stock ) ) { txt = T.stock_auto; }
		var h = '<div class="ecpb-row">' + seg( 'stock', S.stock, [ [ 'none', event ? T.stock_nolimit : T.stock_none ], [ 'total', T.stock_total ], [ 'variant', T.stock_variant, { upsell: 'products|variants', at: 'stock', what: T.stock_variant_lock } ] ], event ? T.places : T.stock, function( v ) { return 'variant' === v && ! hasVars; } ) + ( 'total' === S.stock ? field( 'qty', S.qty, T.quantity, ' inputmode="numeric" pattern="[0-9]*" data-focus="qty" placeholder="0"', 'is-num' ) : '' ) + '</div>' + lockHere( 'stock' );
		if ( 'variant' === S.stock && hasVars ) {
			h += '<p class="ecpb-hint"><a class="ecpb-link" href="#ecpb_vt" data-goto="vt">' + esc( T.stock_in_table ) + '</a></p>';
		}
		return step( 'done', n, event ? T.places : T.stock, esc( txt ), h, 'stock' );
	}
	function shipStep( n ) {
		var sh = B.shipping || {}, unit = B.weight_unit || 'lb', size = B.size_unit || 'in';
		var body = '<div class="ecpb-row is-tight"><span>' + esc( T.weight ) + '</span>' + field( 'weight', S.weight, T.weight + ' ( ' + unit + ' )', ' inputmode="decimal" data-focus="weight" placeholder="0"', 'is-num' ) + '<span>' + esc( unit ) + '</span>' + ( S.sizeOn ? '' : '<button type="button" class="ecpb-link" data-act="size">' + esc( T.size ) + '</button>' ) + '</div>';
		if ( S.sizeOn ) {
			body += '<div class="ecpb-row is-tight ecpb-dims">' + [ [ 'length', T.length ], [ 'width', T.width ], [ 'height', T.height ] ].map( function( d ) { return '<label class="ecpb-field"><span>' + esc( d[ 1 ] ) + '</span><span class="ecpb-row is-tight">' + field( d[ 0 ], S[ d[ 0 ] ], d[ 1 ] + ' ( ' + size + ' )', ' inputmode="decimal" placeholder="0"', 'is-num is-small' ) + '<span>' + esc( size ) + '</span></span></label>'; } ).join( '' ) + '</div>';
		}
		body += '<div>' + check( 'own', S.own, T.own_box ) + '</div><p class="ecpb-hint">' + esc( T.customs ) + '</p>';
		if ( ! sh.on || 'none' === sh.way ) { return step( 'warn', n, T.ship_title, esc( sh.on ? T.ship_off : T.ship_none ) + ' <a class="ecpb-link" href="' + esc( sh.url ) + '" target="_blank" rel="noopener">' + esc( T.ship_setup ) + '</a>', body, 'ship' ); }
		var hint = sh.needs_weight ? ( sh.default_weight > 0 ? f( T.ship_default, sh.default_weight + ' ' + unit ) : T.ship_needs ) : T.ship_optional;
		var state = sh.needs_weight && ! ( num( S.weight ) > 0 ) && ! ( sh.default_weight > 0 ) ? 'warn' : 'done';
		return step( state, n, T.ship_title, esc( ( sh.sentence ? sh.sentence + ' ' : '' ) + hint ), body, 'ship' );
	}
	function taxStep( n ) {
		var tx = taxBody();
		return step( 'done', n, T.tax_title, tx.hint, tx.h, 'tax' );
	}
	/* The tax step's controls and its line ( HTML ), shared with the quick start's Tax card. */
	function taxBody() {
		var tax = B.tax || {}, h = '';
		if ( ! tax.way || 'none' === tax.way ) {
			return { h: '', hint: esc( T.tax_none ) + ( tax.url ? ' <a class="ecpb-link" href="' + esc( tax.url ) + '" target="_blank" rel="noopener">' + esc( T.tax_setup ) + '</a>' : '' ) };
		}
		var codes = serviceCodes();
		if ( codes ) {
			/* A searchable list ( 6.0.7 review, Matt: Avalara's box was not searchable ): the service's whole list when it can be
			   searched ( WP EasyCart for Avalara AvaTax ), its suggestions for the product's name first, or any code typed. */
			if ( ! ORDER.tax.length ) { remember( 'tax', codes.map( function( c ) { return { id: c[ 0 ] || 'none', name: c[ 0 ] || c[ 1 ], desc: c[ 0 ] ? String( c[ 1 ] ).replace( c[ 0 ] + ' ', '' ) : '' }; } ) ); }
			var cur = S.ticSet ? S.tic : codes[ 0 ][ 0 ], desc = S.ticSet ? S.ticDesc : String( codes[ 0 ][ 1 ] || '' ).replace( codes[ 0 ][ 0 ] + ' ', '' );
			h = '<p class="ecpb-taxcode"><span>' + esc( T.tax_chosen ) + '</span> <b>' + esc( cur || T.tax_general ) + '</b>' + ( cur && desc ? ' <span class="ecpb-muted">' + esc( desc ) + '</span>' : '' ) + '</p>';
			h += combo( 'tax', f( T.tax_code_find, tax.service_name ), tax.search ? f( T.tax_search_ph, tax.service_name ) : T.tax_type_ph );
			return { h: h, hint: esc( f( T.tax_code, tax.service_name ) + ( S.dl && ! S.ships ? ' ' + T.tax_digital : '' ) ) };
		}
		if ( 'vat' === tax.system ) {
			var classes = tax.classes || {}, keys = Object.keys( classes );
			h = '<div>' + check( 'vat', S.vat, f( T.vat_charge, tax.name ) ) + '</div>';
			if ( keys.length && S.vat ) {
				h += '<select class="ecpb-select" data-chg="taxClass" aria-label="' + esc( f( T.tax_rate, tax.name ) ) + '">' + keys.map( function( key ) { return '<option value="' + esc( key ) + '"' + ( S.taxClass === key ? ' selected' : '' ) + '>' + esc( classes[ key ].text ) + '</option>'; } ).join( '' ) + '</select>';
			}
			var note = 'ebook' === S.kind && 'GB' === tax.country ? ' ' + T.tax_ebook_gb : ( 'ebook' === S.kind && 'DE' === tax.country && 'reduced' === defaultTaxClass() ? ' ' + T.tax_ebook_de : '' );
			return { h: h, hint: esc( f( T.tax_rate, tax.name ) + note ) };
		}
		h = '<div>' + check( 'taxable', S.taxable, T.tax_charge ) + '</div>';
		return { h: h, hint: esc( 'canada' === tax.system ? T.tax_canada : T.tax_us ) };
	}
	/* Where it shows ( 6.0.7 review, Matt: the store page checkbox looked out of place; reviews as the store does them ): three switch
	   cards like the kind's. */
	var SW_ICONS = {
		active: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
		store: '<path d="M4 10v10h16V10"/><path d="M3 10l2-6h14l2 6"/><path d="M3 10a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/>',
		reviews: '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>'
	};
	function switchCard( key, on, title, onText, offText, extra ) {
		return '<label class="ecpb-feat ecpb-swc' + ( on ? ' is-on' : '' ) + '"><span class="ecpb-feat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + SW_ICONS[ key ] + '</svg></span><span class="ecpb-feat-t"><b>' + esc( title ) + '</b><span>' + esc( ( on ? onText : offText ) + ( extra ? ' ' + extra : '' ) ) + '</span></span><span class="ecpb-switch"><input type="checkbox" role="switch" data-chg="' + key + '" data-focus="sw_' + key + '"' + ( on ? ' checked' : '' ) + '><span class="ecpb-switch-ui" aria-hidden="true"></span></span></label>';
	}
	function showsStep( n ) {
		var rev = B.reviews || {};
		var why = rev.why && !! rev.on === !! S.reviews ? ( T[ 'rev_why_' + rev.why ] || '' ) : '';
		var h = '<div class="ecpb-feats ecpb-shows">' + switchCard( 'active', S.active, T.sw_active, T.sw_active_on, T.sw_active_off ) + switchCard( 'store', S.store, T.sw_store, T.sw_store_on, T.sw_store_off ) + switchCard( 'reviews', S.reviews, T.sw_reviews, T.sw_reviews_on, T.sw_reviews_off, why ) + '</div>';
		h += '<p class="ecpb-addopt-h ecpb-cats-h">' + esc( T.cats_title ) + '</p>' + catsBody();
		return step( 'done', n, T.shows_title, '', h, 'shows' );
	}
	/* The categories: chosen and most used as chips, a search for the rest ( shared with the quick start's Categories card ). */
	function catsBody() {
		var total = +( CATS.total || 0 ), h = '';
		var chosen = Object.keys( S.cats ).filter( function( id ) { return S.cats[ id ]; } ).map( Number );
		var shown = chosen.filter( function( id ) { return POPULAR_CATS.indexOf( id ) < 0; } ).concat( POPULAR_CATS );
		if ( shown.length || S.newCats.length ) {
			if ( total > POPULAR_CATS.length ) { h += '<p class="ecpb-tier">' + esc( T.cat_most ) + '</p>'; }
			h += '<div class="ecpb-row" id="ecpb_cats">' + shown.map( function( id ) {
				var c = CACHE.cats[ id ];
				return c ? '<button type="button" class="ecpb-chip" data-act="cat" data-v="' + id + '" aria-pressed="' + !! S.cats[ id ] + '">' + esc( c.name ) + ( c.parent ? ' <small>' + esc( c.parent ) + '</small>' : '' ) + '</button>' : '';
			} ).join( '' ) + S.newCats.map( function( c, i ) { return '<span class="ecpb-val is-new">' + esc( c ) + ' <small>' + esc( T.cat_new ) + '</small><button type="button" class="x" data-act="newcatoff" data-v="' + i + '" aria-label="' + esc( T.remove + ' ' + c ) + '">×</button></span>'; } ).join( '' ) + '</div>';
		}
		return h + combo( 'cats', T.cat_find, total > 0 ? f( T.cat_find_ph, countText( total ) ) : T.cat_new_ph );
	}

	/* What Create still needs ( 6.0.7 review, Matt: the greyed Create said nothing about why ), each with the field it points to: what
	   it is, then a kind on the plan, then the name, then a gift card's amounts. */
	function missing() {
		var k = kind(), out = [];
		if ( ! k ) { return [ { key: 'kind', sel: '[data-kq]', msg: T.need_kind } ]; }
		if ( +k.coming ) { return [ { key: 'coming', sel: '[data-focus="kindchange"]', msg: T.need_coming } ]; }
		if ( kindNeedsPro( k ) && ! PLAN.pro ) { return [ { key: 'plan', sel: '[data-focus="planlock"]', msg: 'update' === PLAN.state ? f( T.lock_update, f( T.selling, kindLabel() ) ) : T.need_plan } ]; }
		if ( +k.book_only && ! bookingOn() ) { return [ { key: 'plan', sel: '[data-focus="planlock"]', msg: bookingOff() ? T.book_need_on : T.book_update } ]; }
		if ( ! S.name.trim() ) { out.push( { key: 'name', sel: '[data-f="name"]', msg: T.need_name } ); }
		if ( 'giftcard' === k.base && ! S.amounts.length ) { out.push( { key: 'amounts', sel: '[data-f="newAmount"]', msg: T.need_amounts } ); }
		/* A part turned on that needs Pro ( #774 ): named, and a press goes to its step's note. */
		featPro().forEach( function( x ) { out.push( { key: 'feat_' + x.key, sel: '[data-focus="' + x.focus + '"]', msg: f( 'update' === PLAN.state ? T.lock_update : T.lock, x.what, PLAN.plan || 'Pro' ) } ); } );
		return out;
	}
	function missingHas( key ) { return missing().some( function( m ) { return m.key === key; } ); }
	/* A missing field's message under it, once Create was pressed ( and gone as soon as it is filled in: paintMissing() ). */
	function missMark( key ) {
		if ( ! S.showMissing ) { return ''; }
		var m = missing().filter( function( x ) { return x.key === key; } )[ 0 ];
		return m ? '<p class="ecpb-error ecpb-miss" id="ecpb_miss_' + key + '">' + esc( m.msg ) + '</p>' : '';
	}
	function paintMissing() {
		if ( ! S.showMissing ) { return; }
		var left = missing();
		if ( ! left.length ) { S.showMissing = false; }
		[ 'name', 'amounts' ].forEach( function( key ) {
			var mark = document.getElementById( 'ecpb_miss_' + key );
			if ( mark && ! missingHas( key ) ) {
				mark.parentNode.removeChild( mark );
				var box = app.querySelector( 'name' === key ? '[data-f="name"]' : '[data-f="newAmount"]' );
				if ( box && S.errorField !== key ) { box.removeAttribute( 'aria-invalid' ); box.removeAttribute( 'aria-describedby' ); }
			}
		} );
	}
	/* Create pressed with something missing: every missing field marked, the first one scrolled to and focused. */
	function showMissing( list ) {
		S.showMissing = true; S.missSay = true;
		render();
		var el = app.querySelector( list[ 0 ].sel );
		if ( ! el ) { return; }
		if ( el.scrollIntoView ) { el.scrollIntoView( { behavior: 'smooth', block: 'center' } ); }
		try { el.focus( { preventScroll: true } ); } catch ( e ) { el.focus(); }
	}
	function bar( blocked ) {
		var k = kind(), miss = missing(), ok = ! miss.length && ! S.busy;
		var note = miss.length ? miss[ 0 ].msg : '', alert = S.error && ! S.errorField;
		if ( alert ) { note = S.error; }
		/* Never disabled ( 6.0.7 review ): while something is missing the buttons say so on hover or focus, and a press shows where. */
		var off = miss.length ? ' aria-disabled="true" aria-describedby="ecpb_bar_tip"' : ( S.busy ? ' aria-disabled="true" aria-busy="true"' : '' );
		var tip = miss.length ? '<span class="ecpb-bar-tip" role="tooltip" id="ecpb_bar_tip"><b>' + esc( T.need_head ) + '</b>' + miss.map( function( m ) { return '<span>' + esc( m.msg ) + '</span>'; } ).join( '' ) + '</span>' : '';
		var say = alert || ( S.missSay && miss.length );
		return '<div class="ecpb-bar-in' + ( ok ? '' : ' is-blocked' ) + '"><div class="ecpb-bar-acts"><button type="button" class="ecv2-btn ecv2-btn-primary" data-act="create" data-v="list" data-focus="create_list"' + off + '>' + esc( S.busy ? T.creating : T.create ) + '</button><button type="button" class="ecv2-btn" data-act="create" data-v="another" data-focus="create_another"' + off + '>' + esc( T.create_another ) + '</button><button type="button" class="ecpb-link" data-act="create" data-v="edit" data-focus="create_edit"' + off + '>' + esc( T.create_edit ) + '</button>' + tip + '</div>' + ( note ? '<p class="ecpb-bar-note' + ( say || ( S.showMissing && miss.length ) ? ' is-alert' : '' ) + '"' + ( say ? ' role="alert"' : '' ) + '>' + esc( note ) + '</p>' : '' ) + '</div>';
	}

	function pvPhoto() {
		var im = S.images[ 0 ];
		if ( S.vimgOn && S.opts[ 0 ] ) {
			var o = S.opts[ 0 ], pick = S.pick[ 0 ], val;
			if ( null == pick || pick >= o.vals.length ) { pick = 0; }
			val = o.vals[ pick ];
			if ( val && S.vimgs[ val.id ] && S.vimgs[ val.id ].length ) { im = S.vimgs[ val.id ][ 0 ]; }
		}
		var h = im ? '<div class="ecpb-pv-photo has-img"><img src="' + esc( im.url ) + '" alt=""></div>' : '<div class="ecpb-pv-photo" aria-hidden="true"><svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/></svg></div>';
		if ( S.images.length > 1 ) { h += '<div class="ecpb-pv-thumbs" aria-hidden="true">' + S.images.slice( 0, 5 ).map( function( x ) { return '<img src="' + esc( x.url ) + '" alt="">'; } ).join( '' ) + '</div>'; }
		return h;
	}
	/* A modifier as the product page draws it ( 6.0.7 review, Matt: the preview did not match what was made ). */
	function pvMod( m ) {
		var items = m.items || [], t = m.type, h = '';
		var price = function( it ) {
			var parts = [];
			if ( it.p ) { parts.push( ( it.p > 0 ? '+' : '−' ) + money( Math.abs( it.p ) ) ); }
			if ( it.o ) { parts.push( f( T.pv_once, ( it.o > 0 ? '+' : '−' ) + money( Math.abs( it.o ) ) ) ); }
			return parts.length ? ' <span class="ecpb-pv-p">' + esc( parts.join( ' · ' ) ) + '</span>' : '';
		};
		var text = function( it ) { var p = price( it ).replace( /<[^>]+>/g, '' ).trim(); return esc( it.n ) + ( p ? ' ( ' + p + ' )' : '' ); };
		if ( 'combo' === t ) {
			h = '<select class="ecpb-select" tabindex="-1"><option>' + esc( T.pv_choose ) + '</option>' + items.map( function( it ) { return '<option>' + text( it ) + '</option>'; } ).join( '' ) + '</select>';
		} else if ( 'swatch' === t ) {
			h = '<div class="ecpb-pv-sw">' + items.map( function( it, j ) { return '<span class="ecpb-pv-swi' + ( 0 === j ? ' is-on' : '' ) + '" style="' + ( it.img ? 'background-image:url(' + esc( it.img ) + ')' : 'background:' + esc( it.c || '#cccccc' ) ) + '" title="' + esc( it.n ) + '"></span>'; } ).join( '' ) + '</div>';
		} else if ( 'radio' === t || 'checkbox' === t ) {
			h = '<div class="ecpb-pv-list">' + items.map( function( it, j ) { return '<span class="ecpb-pv-li"><span class="ecpb-pv-' + ( 'radio' === t ? 'radio' : 'box' ) + ( 'radio' === t && 0 === j ? ' is-on' : '' ) + '"></span>' + esc( it.n ) + price( it ) + '</span>'; } ).join( '' ) + '</div>';
		} else if ( 'grid' === t ) {
			h = '<div class="ecpb-pv-list">' + items.map( function( it ) { return '<span class="ecpb-pv-li is-grid">' + esc( it.n ) + price( it ) + '<span class="ecpb-pv-qty">0</span></span>'; } ).join( '' ) + '</div>';
		} else if ( 'textarea' === t ) {
			h = '<div class="ecpb-pv-input is-area"></div>';
		} else if ( 'file' === t ) {
			h = '<div class="ecpb-pv-file"><span>' + esc( T.pv_file ) + '</span>' + esc( T.pv_nofile ) + '</div>';
		} else if ( 'date' === t ) {
			h = '<div class="ecpb-pv-input is-date">' + esc( T.pv_date ) + '</div>';
		} else if ( 'dimensions1' === t || 'dimensions2' === t ) {
			h = '<div class="ecpb-pv-dims"><span class="ecpb-pv-input"></span>×<span class="ecpb-pv-input"></span></div>';
		} else if ( 'number' === t ) {
			h = '<div class="ecpb-pv-input is-num">0</div>';
		} else {
			h = '<div class="ecpb-pv-input"></div>';
		}
		return '<div class="ecpb-pv-opt ecpb-pv-mod" aria-hidden="true"><div class="l">' + esc( m.label || m.name ) + ( m.req ? ' <span class="ecpb-pv-req">*</span>' : '' ) + '</div>' + h + '</div>';
	}
	function preview() {
		var k = kind(), h = '<div class="ecpb-pv"><div class="ecpb-pv-h"><b>' + esc( T.pv_head ) + '</b><span>' + esc( T.pv_page ) + '</span></div><div class="ecpb-pv-b">';
		var photo = pvPhoto();
		if ( ! k ) { return h + photo + '<p class="ecpb-pv-why">' + esc( T.pv_empty ) + '</p></div></div>'; }
		var base = k.base || '', pr = priceOf(), cmp = num( S.compare );
		h += photo + '<div class="ecpb-pv-title">' + esc( S.name || k.ex || T.pv_product ) + '</div>';
		if ( S.reviews ) { h += '<p class="ecpb-pv-rev" aria-hidden="true"><span>★★★★★</span>' + esc( T.pv_reviews ) + '</p>'; }
		var per = S.bills ? ' ' + ( 'year' === S.pay ? T.per_year : T.per_month ) : '';
		if ( 'donation' === base ) { h += '<div class="ecpb-pv-price">' + esc( T.pv_amount ) + '</div>'; }
		else if ( 'giftcard' === base ) { h += '<div class="ecpb-pv-price">' + esc( S.amounts.length ? S.amounts.map( money ).join( ' · ' ) : T.pv_pick ) + '</div>'; }
		else if ( 'inquiry' === base ) { h += '<div class="ecpb-pv-price">' + esc( pr > 0 ? f( T.pv_from, money( pr ) ) : T.pv_request ) + '</div>'; }
		else if ( +k.free ) { h += '<div class="ecpb-pv-price">' + esc( T.free ) + '</div>'; }
		else { h += '<div class="ecpb-pv-price">' + esc( money( pvPrice( pr ) ) + per ) + ( cmp > pr ? ' <s>' + esc( money( cmp ) ) + '</s>' : '' ) + '</div>'; }
		var lines = [];
		if ( S.dl && ! S.ships ) { lines.push( T.pv_instant ); }
		if ( S.access ) {
			var titles = Object.keys( S.pages ).map( function( id ) { return S.pages[ id ]; } ).concat( S.newPages );
			if ( titles.length ) { lines.push( f( T.pv_members, titles.join( ', ' ) ) ); }
			lines.push( S.bills ? T.pv_cancel : T.pv_keep );
		}
		if ( +k.event && ( S.when || S.where ) ) { lines.push( [ S.when, S.where ].filter( Boolean ).join( ' · ' ) + ( 'total' === S.stock && parseInt( S.qty, 10 ) > 0 ? ' · ' + f( T.pv_places, parseInt( S.qty, 10 ) ) : '' ) ); }
		if ( +k.release && S.release ) { lines.push( f( T.pv_preorder, S.release ) ); }
		if ( +k.custom && parseInt( S.weeks, 10 ) > 0 ) { lines.push( f( T.pv_made, parseInt( S.weeks, 10 ) ) ); }
		if ( 'preorder' === base || 'restaurant' === base ) { lines.push( T.pv_pickup ); }
		if ( S.bills && parseInt( S.trial, 10 ) > 0 ) { lines.push( f( T.pv_trial, parseInt( S.trial, 10 ) ) ); }
		if ( lines.length ) { h += '<p class="ecpb-pv-small">' + esc( lines.join( ' ' ) ) + '</p>'; }
		var desc = S.desc.trim().replace( /\s+/g, ' ' );
		if ( desc ) { h += '<p class="ecpb-pv-desc">' + esc( desc.length > 180 ? desc.slice( 0, 177 ) + '…' : desc ) + '</p>'; }
		S.opts.forEach( function( o, i ) {
			if ( ! o.vals.length ) { return; }
			var pick = S.pick[ i ]; if ( null == pick || pick >= o.vals.length ) { pick = 0; }
			h += '<div class="ecpb-pv-opt"><div class="l">' + esc( o.name ) + ': <b>' + esc( o.vals[ pick ].n ) + '</b></div>';
			if ( 'swatches' === o.style ) { h += '<div class="ecpb-pv-sw" role="group" aria-label="' + esc( o.name ) + '">' + o.vals.map( function( v, j ) { return '<button type="button" style="background:' + esc( v.c || '#cccccc' ) + '" aria-label="' + esc( v.n ) + '" aria-pressed="' + ( j === pick ) + '" data-act="pick" data-i="' + i + '" data-j="' + j + '"></button>'; } ).join( '' ) + '</div>'; }
			else { h += '<select class="ecpb-select" aria-label="' + esc( o.name ) + '" data-chg="pick" data-i="' + i + '">' + o.vals.map( function( v, j ) { return '<option value="' + j + '"' + ( j === pick ? ' selected' : '' ) + '>' + esc( v.n ) + '</option>'; } ).join( '' ) + '</select>'; }
			h += '</div>';
		} );
		var inLabels = { engrave: T.in_engrave, photo: T.in_photo, note: T.in_note, date: T.in_date, time: T.in_time, about: T.in_about };
		if ( PLAN.pro ) { Object.keys( S.inputs ).forEach( function( key ) { if ( S.inputs[ key ] && inLabels[ key ] ) { h += '<div class="ecpb-pv-opt"><div class="l">' + esc( inLabels[ key ] ) + '</div><div class="ecpb-pv-input" aria-hidden="true"></div></div>'; } } ); }
		if ( PLAN.pro ) { S.mods.forEach( function( id ) { var m = modById( id ); if ( m ) { h += pvMod( m ); } } ); }
		if ( PLAN.pro ) {
			S.addons.forEach( function( a ) { h += pvMod( { name: a.name, label: a.name, type: a.type, req: !! +a.required, items: ( a.items || [] ).map( function( it ) { return { n: it.name, p: +it.price || 0, o: +it.onetime || 0 }; } ) } ); } );
			S.copyInputs.forEach( function( x ) { h += pvMod( { name: x.label, label: x.label, type: x.type, req: !! +x.required, items: [] } ); } );
		}
		var left = pvStock();
		if ( null !== left && ! +k.event ) { h += '<p class="ecpb-pv-small">' + esc( left > 0 ? f( T.pv_stock, left ) : T.pv_sold_out ) + '</p>'; }
		var btn = 'inquiry' === base ? T.btn_ask : ( 'seasonal' === base ? ( S.phrase || T.season_eg ) : ( +k.free ? T.btn_free : ( S.access && S.bills ? T.btn_join : ( S.bills ? T.btn_signup : ( +k.release ? T.btn_preorder : T.btn_add ) ) ) ) );
		h += '<div class="ecpb-pv-add' + ( 'seasonal' === base ? ' is-quiet' : '' ) + '" aria-hidden="true">' + esc( btn ) + '</div>';
		if ( ! S.active ) { h += '<p class="ecpb-pv-why">' + esc( T.pv_inactive ) + '</p>'; }
		return h + '</div></div>';
	}
	/* The picked variation's own price and count ( Each variation ), else the product's. */
	function pvPicked() {
		if ( ! S.opts.length || S.opts.some( function( o ) { return ! o.vals.length; } ) ) { return null; }
		var v = S.opts.map( function( o, i ) { var p = S.pick[ i ]; if ( null == p || p >= o.vals.length ) { p = 0; } return o.vals[ p ]; } );
		return S.vdata[ vkey( v ) ] || {};
	}
	function pvPrice( pr ) {
		var d = PLAN.pro ? pvPicked() : null;
		return d && '' !== String( d.price || '' ) ? num( d.price ) : pr;
	}
	function pvStock() {
		if ( 'total' === S.stock ) { return parseInt( S.qty, 10 ) > 0 ? parseInt( S.qty, 10 ) : null; }
		if ( 'variant' === S.stock ) { var d = pvPicked(); return d ? parseInt( d.q || '0', 10 ) || 0 : null; }
		return null;
	}
	function refresh() {
		var pv = document.getElementById( 'ecpb_preview' ), br = document.getElementById( 'ecpb_bar' ), k = kind();
		var blocked = ! k || +k.coming || ( kindNeedsPro( k ) && ! PLAN.pro );
		var a = document.activeElement, keep = ( pv && pv.contains( a ) ) || ( br && br.contains( a ) ) ? focusSig( a ) : '';
		if ( pv ) { pv.innerHTML = preview(); }
		if ( br ) { br.innerHTML = bar( blocked ); }
		if ( keep ) { var back = app.querySelector( keep ); if ( back ) { focusBack( back ); } } /* a swatch picked, a Create pressed */
		paintMissing();
		/* The tracker follows what is typed ( a step turns done ). */
		STEPS = [];
		kindStep();
		if ( ! blocked ) { steps( k ); }
		drawTrack();
	}

	/* ---- members-only pages ---- */
	var pageTimer = null, pageSeq = 0;
	function searchPages( q ) {
		var seq = ++pageSeq;
		S.pageBusy = true;
		$.post( B.ajax, { action: 'ecv2_product_builder', nonce: B.nonce, do: 'pages', q: q } ).done( function( r ) {
			if ( seq !== pageSeq ) { return; }
			S.pageResults = r && r.success && r.data ? r.data.pages || [] : [];
		} ).fail( function() { if ( seq === pageSeq ) { S.pageResults = []; } } ).always( function() {
			if ( seq !== pageSeq ) { return; }
			S.pageBusy = false;
			var box = document.getElementById( 'ecpb_pres' );
			if ( box ) { box.innerHTML = pageResults(); }
		} );
	}

	/* ---- the media library ---- */
	function media( title, isFile, done, many ) {
		if ( ! window.wp || ! window.wp.media ) { return; }
		var frame = window.wp.media( { title: title, button: { text: T.media_use }, multiple: !! many, library: isFile ? {} : { type: 'image' } } );
		if ( isFile ) {
			frame.on( 'ready', function() { try { frame.uploader.options.uploader.params.is_wpec_download = '1'; } catch ( e ) {} } );
		}
		frame.on( 'select', function() {
			var sel = frame.state().get( 'selection' );
			done( many ? sel.toJSON() : sel.first().toJSON() );
		} );
		frame.open();
	}
	function pic( a ) { return { id: a.id, url: a.sizes && ( a.sizes.medium || a.sizes.thumbnail ) ? ( a.sizes.medium || a.sizes.thumbnail ).url : a.url }; }

	/* ---- Create ---- */
	function payload( then ) {
		var k = kind() || {}, tax = B.tax || {}, vars = variations(), out = {
			kind: S.kind, label: S.label, how: S.how, then: then, start: S.quick || 'guide', from: S.from ? S.from.id : 0, brand_id: S.brand && S.brand.id ? S.brand.id : 0, brand: S.brand && ! S.brand.id ? S.brand.name : '',
			ships: S.ships, dl: S.dl, access: S.access, bills: S.bills, pay: S.bills ? ( 'year' === S.pay ? 'year' : 'month' ) : 'once', trial: S.trial,
			name: S.name, price: S.price, compare: S.compare, sku: S.sku, slug: S.slugEdit ? S.slug : '',
			images: S.images.map( function( im ) { return im.id; } ), desc: S.desc, reviews: S.reviews,
			file: S.file, downloads: S.downloads, days: S.days,
			pages: Object.keys( S.pages ), new_pages: S.newPages,
			when: S.when, where: S.where, release: S.release, weeks: S.weeks,
			amounts: S.amounts, min: S.min, phrase: S.phrase,
			opts: S.opts.map( function( o ) { return o.set ? { set: o.set } : { name: o.name, style: o.style, vals: o.vals.map( function( v ) { return { n: v.n, c: v.c, p: v.p || 0 }; } ) }; } ),
			mods: PLAN.pro ? S.mods.slice() : [],
			stock: S.stock, qty: S.qty,
			vrows: PLAN.pro ? vars.slice( 0, 200 ).map( function( v ) {
				var d = S.vdata[ vkey( v ) ] || {};
				return { v: names( v ), sku: d.sku || '', price: d.price || '', weight: S.ships ? ( d.weight || '' ) : '', q: 'variant' === S.stock && null != d.q ? d.q : '', on: false !== d.on };
			} ).filter( function( r ) { return r.sku || r.price || r.weight || '' !== String( r.q ) || ! r.on; } ) : [],
			vimg: PLAN.pro && S.vimgOn && S.opts[ 0 ] ? S.opts[ 0 ].vals.map( function( v ) { return { n: v.n, images: ( S.vimgs[ v.id ] || [] ).map( function( im ) { return im.id; } ) }; } ).filter( function( x ) { return x.images.length; } ) : [],
			weight: S.weight, length: S.length, width: S.width, height: S.height, own: S.own,
			taxable: S.taxable, active: S.active, store: S.store,
			cats: Object.keys( S.cats ).filter( function( id ) { return S.cats[ id ]; } ), new_cats: S.newCats
		};
		if ( booking( k ) ) {
			out.booking = { model: S.bookModel || k.book, length: S.bookLength, places: S.bookPlaces, unit: S.bookUnit, nights: S.bookNights, date: S.bookDate, time: S.bookTime };
			out.stock = 'none';
		}
		if ( 'vat' === tax.system ) { out.vat = S.vat; if ( S.vat ) { out.tax_class = S.taxClass; } }
		var codes = serviceCodes();
		if ( codes ) { out.tic = S.ticSet ? S.tic : codes[ 0 ][ 0 ]; }
		if ( PLAN.pro ) {
			var map = { engrave: [ 'text', T.in_engrave, 20 ], photo: [ 'file', T.in_photo, 0 ], note: [ 'textarea', T.in_note, 0 ], date: [ 'date', T.in_date, 0 ], time: [ 'text', T.in_time, 0 ], about: [ 'textarea', T.in_about, 0 ] };
			out.inputs = Object.keys( S.inputs ).filter( function( key ) { return S.inputs[ key ] && map[ key ] && ( +k.appt || +k.custom ); } ).map( function( key ) { return { type: map[ key ][ 0 ], label: map[ key ][ 1 ], max: map[ key ][ 2 ] }; } ).concat( S.copyInputs.map( function( x ) { return { type: x.type, label: x.label, max: +x.max || 0, required: x.required ? 1 : 0 }; } ) );
			out.addons = S.addons.slice();
		}
		return out;
	}
	function create( then ) {
		if ( S.busy ) { return; }
		var miss = missing();
		if ( miss.length ) { showMissing( miss ); return; }
		S.busy = true; S.error = ''; S.errorField = '';
		refresh();
		$.post( B.ajax, { action: 'ecv2_product_builder', nonce: B.nonce, do: 'create', product: JSON.stringify( payload( then ) ) } ).done( function( r ) {
			if ( r && r.success && r.data && r.data.redirect ) {
				S.dirty = false;
				window.location.href = r.data.redirect;
				return;
			}
			S.busy = false;
			S.error = r && r.data && r.data.message ? r.data.message : T.failed;
			S.errorField = r && r.data && r.data.field ? r.data.field : '';
			render();
		} ).fail( function() {
			S.busy = false; S.error = T.failed; S.errorField = '';
			render();
		} );
	}

	/* ---- events ---- */
	$( app ).on( 'click', '[data-act]', function( e ) {
		var $b = $( this ), act = $b.data( 'act' ), v = $b.attr( 'data-v' ), i = parseInt( $b.attr( 'data-i' ), 10 ), j = parseInt( $b.attr( 'data-j' ), 10 );
		var presets = B.presets || {}, redraw = true;
		if ( 'A' === this.tagName && ! $b.attr( 'href' ) ) { e.preventDefault(); }
		if ( 'proupd' !== act && 'upsell' !== act ) { S.lockAt = null; }
		switch ( act ) {
			case 'proupd': S.lockAt = { at: v, what: $b.attr( 'data-what' ) || '' }; focusKey = 'lockupd'; break;
			case 'kind': setKind( v, '', $b.attr( 'data-how' ) || ( S.query ? 'search' : 'pick' ) ); focusKey = 'name'; break;
			case 'kindx': setKind( v, S.query.trim(), 'closest' ); focusKey = 'name'; break;
			case 'thing': setKind( 'x-ships', S.query.trim(), 'thing' ); focusKey = 'name'; break;
			case 'kindchange': S.kind = ''; S.label = ''; S.guide = {}; S.guideOn = false; S.quick = ''; S.from = null; S.left = []; S.notes = []; S.copying = ''; S.copyError = ''; focusKey = 'kq'; break;
			case 'qlike': copyFrom( parseInt( v, 10 ) ); redraw = false; break;
			case 'qusual':
				var usual = ( Q.usual || [] )[ parseInt( v, 10 ) ];
				if ( usual && applySetup( usual.setup, 'usual' ) ) { S.usualWords = usual.words; focusKey = 'name'; }
				break;
			case 'qblank': applyBlank(); focusKey = 'name'; break;
			case 'qopen': S.open[ v ] = true; gotoKey = v; break;
			case 'qfull': S.full = true; gotoKey = 'kind'; break;
			case 'addonoff': S.addons.splice( parseInt( v, 10 ), 1 ); S.dirty = true; focusAlt = 'cb_mods'; break;
			case 'cinoff': S.copyInputs.splice( parseInt( v, 10 ), 1 ); S.dirty = true; focusAlt = 'cb_mods'; break;
			case 'browse': S.browse = ! S.browse; break;
			case 'bookon': bookOn( $b.attr( 'data-focus' ) || 'bookon' ); redraw = false; break;
			case 'guide': S.guideOn = true; focusKey = 'gq'; break;
			case 'gq': var parts = String( v ).split( ':' ); S.guide[ parts[ 0 ] ] = '1' === parts[ 1 ]; focusKey = guideNext( S.guide ) ? 'gq' : 'guidego'; break;
			case 'gundo':
				var at = GUIDE.indexOf( v );
				GUIDE.slice( at ).forEach( function( key ) { delete S.guide[ key ]; } );
				focusKey = 'gq';
				break;
			case 'guidego': guideApply( S.query.trim() ); focusKey = 'name'; break;
			case 'slugedit':
				if ( ! S.slugEdit ) { S.slug = pageSlug(); S.slugEdit = true; }
				S.slugOpen = true;
				focusKey = 'slug';
				break;
			case 'slugdone':
				S.slug = slugOf( S.slug );
				S.slugEdit = !! S.slug;
				S.slugOpen = false;
				focusKey = 'slugedit';
				askNames();
				break;
			case 'pay': S.pay = v; if ( S.access ) { S.bills = 'once' !== v; } S.dirty = true; break;
			case 'bookmodel': S.bookModel = v; S.dirty = true; break;
			case 'bookunit': S.bookUnit = v; S.dirty = true; break;
			case 'upsell':
				var up = String( v || 'products|' ).split( '|' );
				if ( typeof window.ecdv2_upsell === 'function' ) { window.ecdv2_upsell( { context: up[ 0 ], feature: up[ 1 ] || '' } ); }
				redraw = false;
				break;
			case 'photo':
				media( T.media_title, false, function( list ) {
					var lim = +B.image_limit || 0;
					list.forEach( function( a ) { if ( ( ! lim || S.images.length < lim ) && ! S.images.some( function( x ) { return +x.id === +a.id; } ) ) { S.images.push( pic( a ) ); } } );
					S.dirty = true; focusKey = 'photo'; render();
				}, true );
				redraw = false;
				break;
			case 'imgoff': S.images.splice( parseInt( v, 10 ), 1 ); S.dirty = true; focusKey = 'photo'; break;
			case 'imgmain': var moved = S.images.splice( parseInt( v, 10 ), 1 )[ 0 ]; if ( moved ) { S.images.unshift( moved ); } S.dirty = true; break;
			case 'vimg':
				/* Photos for each choice follow the first option: this option moves first. */
				if ( S.opts[ i ] ) { S.opts.unshift( S.opts.splice( i, 1 )[ 0 ] ); S.vimgOn = true; S.pick = {}; focusKey = S.opts[ 0 ].vals[ 0 ] ? 'vimgadd' + S.opts[ 0 ].vals[ 0 ].id : 'vimgx'; S.dirty = true; }
				break;
			case 'vimgx': S.vimgOn = false; focusKey = 'vimg0'; S.dirty = true; break;
			case 'vimgadd':
				media( T.media_title, false, function( list ) {
					var have = S.vimgs[ v ] || ( S.vimgs[ v ] = [] );
					list.forEach( function( a ) { if ( ! have.some( function( x ) { return +x.id === +a.id; } ) ) { have.push( pic( a ) ); } } );
					S.dirty = true; focusKey = 'vimgadd' + v; render();
				}, true );
				redraw = false;
				break;
			case 'vimgoff':
				var vat = String( v ).split( ':' );
				if ( S.vimgs[ vat[ 0 ] ] ) { S.vimgs[ vat[ 0 ] ].splice( parseInt( vat[ 1 ], 10 ), 1 ); }
				focusKey = 'vimgadd' + vat[ 0 ]; S.dirty = true;
				break;
			case 'ai': describe(); redraw = false; break;
			case 'file':
				media( T.media_file, true, function( a ) { S.file = a.url; S.fileName = a.filename || a.title || a.url; S.dirty = true; render(); } );
				redraw = false;
				break;
			case 'pageoff': delete S.pages[ v ]; break;
			case 'newpage':
				var title = String( S.newPage || '' ).trim();
				if ( title ) { S.newPages.push( title ); S.newPage = ''; S.dirty = true; }
				focusKey = 'newpage';
				break;
			case 'newpageoff': S.newPages.splice( parseInt( v, 10 ), 1 ); break;
			case 'input': S.inputs[ v ] = ! S.inputs[ v ]; S.dirty = true; break;
			case 'amount':
				var amt = num( S.newAmount );
				if ( amt > 0 && S.amounts.indexOf( amt ) < 0 ) { S.amounts.push( amt ); S.amounts.sort( function( a, b ) { return a - b; } ); S.newAmount = ''; S.dirty = true; }
				break;
			case 'amountoff': S.amounts.splice( parseInt( v, 10 ), 1 ); break;
			case 'oadd':
				if ( v && presets[ v ] ) {
					var pr = presets[ v ];
					S.opts.push( { id: uid( 'o' ), key: v, name: pr.name, style: pr.style, vals: ( pr.vals || [] ).map( function( x ) { return Array.isArray( x ) ? { n: x[ 0 ], c: x[ 1 ], id: uid() } : { n: x, c: '', id: uid() }; } ) } );
				} else {
					S.opts.push( { id: uid( 'o' ), key: '', name: '', style: 'dropdown', vals: [] } );
				}
				focusKey = ( v && presets[ v ] ? 'add' : 'oname' ) + ( S.opts.length - 1 );
				S.dirty = true;
				break;
			case 'oremove': if ( 0 === i ) { S.vimgOn = false; } S.opts.splice( i, 1 ); S.pick = {}; if ( ! S.opts.length && 'variant' === S.stock && S.stockSet ) { S.stock = 'none'; S.stockSet = false; } focusAlt = 'oadd_custom'; break;
			case 'omove':
				var to = i + parseInt( v, 10 ), lo = S.vimgOn ? 1 : 0;
				if ( S.opts[ i ] && S.opts[ to ] && i >= lo && to >= lo ) { var held = S.opts[ to ]; S.opts[ to ] = S.opts[ i ]; S.opts[ i ] = held; S.pick = {}; S.dirty = true; } else { to = i; }
				focusKey = ( to <= lo || to >= S.opts.length - 1 ? 'om' + ( -parseInt( v, 10 ) ) : 'om' + v ) + ':' + to;
				break;
			case 'vadd':
				var box = app.querySelector( '[data-addval="' + i + '"]' );
				if ( box && addValues( i, [ box.value ] ) ) { focusKey = 'add' + i; } else { focusKey = 'add' + i; redraw = !! box && ! box.value.trim(); }
				break;
			case 'vfill':
				var fcol = S.vfill || ( 'variant' === S.stock ? 'q' : 'price' ), val = 'q' === fcol ? digits( S.vfillVal ) : decimal( S.vfillVal );
				if ( '' !== val ) { variations().forEach( function( x ) { var key = vkey( x ); S.vdata[ key ] = S.vdata[ key ] || {}; S.vdata[ key ][ fcol ] = val; } ); S.dirty = true; }
				focusKey = 'vfill';
				break;
			case 'vskus':
				var root = S.sku || autoSku();
				variations().forEach( function( x ) { var key = vkey( x ); S.vdata[ key ] = S.vdata[ key ] || {}; S.vdata[ key ].sku = [ root ].concat( names( x ).map( skuPart ) ).filter( Boolean ).join( '-' ).slice( 0, 255 ); } );
				S.dirty = true; focusKey = 'vskus';
				break;
			case 'ostyle': if ( S.opts[ i ] ) { S.opts[ i ].style = v; } break;
			case 'vedit': S.vedit = i + ':' + j; focusKey = 'vrename'; break;
			case 'vx': if ( S.opts[ i ] ) { var gone = S.opts[ i ].vals.splice( j, 1 )[ 0 ]; if ( gone ) { delete S.vimgs[ gone.id ]; } } focusKey = 'add' + i; break;
			case 'pick': S.pick[ i ] = j; refresh(); redraw = false; break;
			case 'stock': S.stock = v; S.stockSet = true; if ( 'total' === v ) { focusKey = ''; } break;
			case 'size': S.sizeOn = true; break;
			case 'cat': S.cats[ v ] = ! S.cats[ v ]; break;
			case 'newcatoff': S.newCats.splice( parseInt( v, 10 ), 1 ); break;
			case 'obuild':
			case 'mbuild':
				/* The option set builder: a variation set ( Dropdown ), or a modifier ( Dropdown that adds to the item ); its tiles offer the rest. */
				if ( 'function' === typeof window.ecosv2_open ) { window.ecosv2_open( { type: 'mbuild' === act ? 'combo' : 'basic-combo', origin: 'standalone', after: 'close' } ); }
				builtFor = act;
				redraw = false;
				break;
			case 'moff': S.mods.splice( parseInt( v, 10 ), 1 ); cbState( 'mods' ).quiet = true; focusKey = 'cb_mods'; focusAlt = 'mbuild'; break;
			case 'create': create( v || 'list' ); redraw = false; break;
			default: redraw = false;
		}
		if ( redraw ) { render(); }
	} );

	$( app ).on( 'input', '[data-kq]', function() {
		S.query = this.value;
		S.guide = {}; S.guideOn = false; S.lockAt = null;
		var box = document.getElementById( 'ecpb_kres' );
		if ( box ) { box.innerHTML = kindResults(); }
	} );
	$( app ).on( 'keydown', '[data-kq]', function( e ) {
		if ( 'Enter' !== e.key ) { return; }
		e.preventDefault();
		var first = app.querySelector( '#ecpb_kres .ecpb-kres-i' ); /* a Pro kind on a store without Pro opens the plans */
		if ( first && S.query.trim().length >= 2 ) { first.click(); }
	} );
	$( app ).on( 'input', '[data-pq]', function() {
		var q = this.value;
		S.pageQuery = q;
		clearTimeout( pageTimer );
		pageTimer = setTimeout( function() { searchPages( q ); }, 250 );
	} );
	$( app ).on( 'focus', '[data-cb]', function() {
		var id = this.getAttribute( 'data-cb' ), st = cbState( id );
		if ( st.quiet ) { st.quiet = false; return; }
		st.open = true;
		cbFind( id );
	} );
	$( app ).on( 'click', '[data-cb]', function() {
		var id = this.getAttribute( 'data-cb' ), st = cbState( id );
		if ( ! st.open ) { st.open = true; cbFind( id ); }
	} );
	$( app ).on( 'input', '[data-cb]', function() {
		var id = this.getAttribute( 'data-cb' ), st = cbState( id );
		st.q = this.value; st.active = -1; st.moved = false; st.enterWhenReady = false; st.open = true;
		cbFind( id );
	} );
	$( app ).on( 'keydown', '[data-cb]', function( e ) {
		var id = this.getAttribute( 'data-cb' ), st = cbState( id ), n;
		if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
			e.preventDefault();
			if ( ! st.open ) { st.open = true; cbFind( id ); return; }
			n = cbOptions( id ).length;
			if ( ! n ) { return; }
			st.active = 'ArrowDown' === e.key ? ( st.active + 1 ) % n : ( st.active <= 0 ? n - 1 : st.active - 1 );
			st.moved = true;
			cbDraw( id );
		} else if ( 'Enter' === e.key ) {
			e.preventDefault();
			var v = st.open ? cbEnter( id ) : '';
			if ( v ) { cbPick( id, v ); }
			else if ( st.busy ) { st.enterWhenReady = true; } /* Enter before the search answered: its best match is picked when it does */
		} else if ( 'Escape' === e.key && st.open ) {
			e.preventDefault();
			e.stopPropagation();
			st.open = false; st.active = -1;
			cbDraw( id );
		} else if ( 'Tab' === e.key && st.open ) {
			st.open = false;
			cbDraw( id );
		}
	} );
	$( app ).on( 'blur', '[data-cb]', function() {
		var id = this.getAttribute( 'data-cb' );
		setTimeout( function() {
			var a = document.activeElement, st = cbState( id );
			if ( a && a.getAttribute && a.getAttribute( 'data-cb' ) === id ) { return; }
			if ( st.open ) { st.open = false; st.active = -1; cbDraw( id ); }
		}, 120 );
	} );
	$( app ).on( 'mousedown', '[data-cbv]', function( e ) { e.preventDefault(); } );
	$( app ).on( 'click', '[data-cbv]', function() {
		cbPick( $( this ).closest( '[data-combo]' ).attr( 'data-combo' ), this.getAttribute( 'data-cbv' ) );
	} );
	/* Each variation's boxes: counts take whole numbers, prices and weights a number ( 6.0.7 review, Matt: no "1a" ). */
	function tidy( input, clean ) {
		if ( input.value !== clean ) { var at = input.selectionStart, cut = input.value.length - clean.length; input.value = clean; try { input.setSelectionRange( Math.max( 0, at - cut ), Math.max( 0, at - cut ) ); } catch ( e ) {} }
		return clean;
	}
	$( app ).on( 'input change', '[data-vd]', function( e ) {
		var at = String( this.getAttribute( 'data-vd' ) ).split( ':' ), v = variations()[ parseInt( at[ 0 ], 10 ) ], col = at[ 1 ];
		if ( ! v ) { return; }
		var key = vkey( v ), d = S.vdata[ key ] || ( S.vdata[ key ] = {} );
		if ( 'on' === col ) {
			if ( 'change' !== e.type ) { return; }
			d.on = this.checked; S.dirty = true;
			$( this ).closest( 'tr' ).toggleClass( 'is-off', ! this.checked );
			refresh();
			return;
		}
		d[ col ] = 'q' === col ? tidy( this, digits( this.value ) ) : ( 'sku' === col ? this.value : tidy( this, decimal( this.value ) ) );
		/* A price typed is written as money once the box is left ( 6.0.7 review, Matt ): 69 becomes 69.00 ( 69,00 where the store writes it so ). */
		if ( 'change' === e.type && 'price' === col && '' !== d.price ) { d.price = this.value = moneyNum( num( d.price ) ); }
		S.dirty = true;
		refresh();
	} );
	$( app ).on( 'input', '[data-vfill]', function() {
		var fcol = S.vfill || ( 'variant' === S.stock ? 'q' : 'price' );
		S.vfillVal = tidy( this, 'q' === fcol ? digits( this.value ) : decimal( this.value ) );
	} );
	$( app ).on( 'keydown', '[data-vfill]', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); $( app ).find( '[data-act="vfill"]' ).trigger( 'click' ); }
	} );
	var WHOLE = [ 'qty', 'trial', 'downloads', 'days', 'weeks', 'bookLength', 'bookPlaces', 'bookNights' ], DECIMAL = [ 'price', 'compare', 'weight', 'length', 'width', 'height', 'min', 'newAmount' ];
	$( app ).on( 'input', '[data-f]', function() {
		var key = $( this ).attr( 'data-f' );
		if ( WHOLE.indexOf( key ) > -1 ) { tidy( this, digits( this.value ) ); }
		else if ( DECIMAL.indexOf( key ) > -1 ) { tidy( this, decimal( this.value ) ); }
		S[ key ] = this.value;
		if ( 'newPage' !== key && 'newAmount' !== key ) { S.dirty = true; }
		if ( S.errorField === key ) { S.errorField = ''; S.error = ''; this.removeAttribute( 'aria-invalid' ); }
		if ( 'sku' === key && this.value.trim() === localSku( S.name ) ) { S.sku = ''; }
		if ( 'name' === key || 'sku' === key || 'slug' === key ) { paintNames(); askNames(); }
		refresh();
	} );
	$( app ).on( 'input', '[data-brand]', function() {
		var name = this.value.trim(), hit = brandByName( name );
		S.brand = hit ? { id: +hit.id, name: hit.name } : ( name ? { id: 0, name: name } : null );
		S.dirty = true;
		var note = document.getElementById( 'ecpb_brand_note' );
		if ( note ) { note.textContent = brandNote(); }
	} );
	/* An SKU cleared goes back to the one from the name. */
	$( app ).on( 'blur', '[data-f="sku"]', function() {
		if ( ! S.sku ) { this.value = autoSku(); paintNames(); }
	} );
	$( app ).on( 'keydown', '[data-enter]', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); $( app ).find( '[data-act="' + $( this ).attr( 'data-enter' ) + '"]' ).trigger( 'click' ); }
	} );
	/* After a quick start ( D1 ): Tab goes from the name to the price, and Enter in a box creates the product, never while a
	   list is open or in a box with an Enter of its own. */
	$( app ).on( 'keydown', 'input[data-f="name"]', function( e ) {
		if ( 'Tab' !== e.key || e.shiftKey || ! quickMode() ) { return; }
		var price = app.querySelector( '[data-f="price"]' ) || app.querySelector( '[data-f="min"]' );
		if ( price ) { e.preventDefault(); price.focus(); if ( price.select ) { price.select(); } }
	} );
	$( app ).on( 'keydown', 'input[data-f]', function( e ) {
		if ( 'Enter' !== e.key || e.isComposing || ! quickMode() || this.hasAttribute( 'data-enter' ) || [ 'newAmount', 'newPage', 'slug' ].indexOf( this.getAttribute( 'data-f' ) ) > -1 ) { return; }
		if ( Object.keys( CB ).some( function( id ) { return CB[ id ].open; } ) ) { return; }
		e.preventDefault();
		create( 'list' ); /* anything still missing is marked and the first one focused */
	} );
	var SHADES = { red: '#c0392b', blue: '#2563eb', green: '#15803d', yellow: '#facc15', pink: '#f472b6', orange: '#f97316', purple: '#7c3aed', brown: '#7c4a2d', grey: '#9ca3af', gray: '#9ca3af', black: '#1f1f1f', white: '#ffffff', navy: '#1e3a5f' };
	function addValues( i, list ) {
		var o = S.opts[ i ], added = 0;
		if ( ! o || o.set ) { return 0; }
		list.forEach( function( raw ) {
			var val = String( raw || '' ).trim();
			if ( ! val || o.vals.some( function( x ) { return x.n.toLowerCase() === val.toLowerCase(); } ) ) { return; }
			o.vals.push( { n: val, c: 'swatches' === o.style ? ( SHADES[ val.toLowerCase() ] || '#cccccc' ) : '', id: uid() } );
			added++;
		} );
		if ( added ) { S.dirty = true; }
		return added;
	}
	$( app ).on( 'keydown', '[data-addval]', function( e ) {
		if ( 'Enter' !== e.key ) { return; }
		e.preventDefault();
		var i = parseInt( $( this ).attr( 'data-addval' ), 10 );
		if ( addValues( i, [ this.value ] ) ) { focusKey = 'add' + i; render(); }
	} );
	$( app ).on( 'paste', '[data-addval]', function( e ) {
		var data = e.originalEvent && e.originalEvent.clipboardData ? e.originalEvent.clipboardData.getData( 'text' ) : '';
		if ( ! /[\r\n\t]/.test( data ) ) { return; }
		e.preventDefault();
		var i = parseInt( $( this ).attr( 'data-addval' ), 10 );
		if ( addValues( i, data.split( /[\r\n\t]+/ ) ) ) { focusKey = 'add' + i; render(); }
	} );
	function moveValue( i, j, to ) {
		var o = S.opts[ i ];
		if ( ! o || o.set || to < 0 || to >= o.vals.length || to === j ) { return false; }
		o.vals.splice( to, 0, o.vals.splice( j, 1 )[ 0 ] );
		S.pick = {}; S.dirty = true;
		return true;
	}
	/* Renaming a choice ( 6.0.7 review, Matt: a typo meant removing it and adding it again ). Enter or leaving the box keeps the new
	   name, Escape the old; a name another choice of the option has is refused and said. Leaving by a click waits for the click, so
	   redrawing never swallows it. */
	var pressed = false, renders = 0;
	document.addEventListener( 'pointerdown', function() { pressed = true; }, true );
	document.addEventListener( 'pointerup', function() { setTimeout( function() { pressed = false; }, 0 ); }, true );
	function renameValue( input, keep, later ) {
		var at = String( input.getAttribute( 'data-vrename' ) ).split( ':' ), i = +at[ 0 ], j = +at[ 1 ], o = S.opts[ i ], val = input.value.trim();
		if ( ! o || ! o.vals[ j ] || S.vedit !== i + ':' + j ) { return; }
		S.vedit = '';
		if ( keep && val && val !== o.vals[ j ].n ) {
			if ( o.vals.some( function( x, k ) { return k !== j && x.n.toLowerCase() === val.toLowerCase(); } ) ) { o.note = f( T.val_taken, val ); }
			else { o.vals[ j ].n = val; S.dirty = true; }
		}
		if ( later ) { renderSoon(); return; }
		focusKey = 'vchip' + i + ':' + j;
		render();
	}
	/* A redraw when a box is left waits for a press to end, then puts the focus back where the press or Tab put it ( render() finds
	   the control again, data-focus or not ), so the click that left the box still lands ( a new option's name, then its Add a value
	   box, lost the click ) and Tab goes on from there ( 6.0.7 review, Matt: Tab out of a new set's name lost the focus ). */
	function renderSoon() {
		var seen = renders, go = function() {
			if ( renders !== seen ) { return; }
			focusKey = '';
			render();
		};
		if ( pressed ) { $( document ).one( 'pointerup', function() { setTimeout( go, 0 ); } ); } else { setTimeout( go, 0 ); }
	}
	$( app ).on( 'keydown', '[data-vrename]', function( e ) {
		if ( 'Enter' === e.key ) { e.preventDefault(); renameValue( this, true ); }
		else if ( 'Escape' === e.key ) { e.preventDefault(); e.stopPropagation(); renameValue( this, false ); }
	} );
	$( app ).on( 'blur', '[data-vrename]', function() { renameValue( this, true, true ); } );
	$( app ).on( 'input', '[data-vrename]', function() { this.size = Math.max( 4, this.value.length + 2 ); } );
	$( app ).on( 'keydown', '.ecpb-val-t', function( e ) {
		if ( ( 'Enter' === e.key || ' ' === e.key ) && ! e.altKey ) { e.preventDefault(); $( this ).trigger( 'click' ); }
	} );
	$( app ).on( 'keydown', '[data-vmove]', function( e ) {
		if ( ! e.altKey || ( 'ArrowLeft' !== e.key && 'ArrowRight' !== e.key && 'ArrowUp' !== e.key && 'ArrowDown' !== e.key ) ) { return; }
		e.preventDefault();
		var at = String( this.getAttribute( 'data-vmove' ) ).split( ':' ), i = +at[ 0 ], j = +at[ 1 ], to = j + ( 'ArrowLeft' === e.key || 'ArrowUp' === e.key ? -1 : 1 );
		if ( moveValue( i, j, to ) ) { focusKey = 'vchip' + i + ':' + to; render(); }
	} );
	var dragging = null;
	$( app ).on( 'dragstart', '[data-vchip]', function( e ) {
		dragging = String( this.getAttribute( 'data-vchip' ) ).split( ':' ).map( Number );
		if ( e.originalEvent && e.originalEvent.dataTransfer ) { e.originalEvent.dataTransfer.effectAllowed = 'move'; try { e.originalEvent.dataTransfer.setData( 'text/plain', '' ); } catch ( x ) {} }
		$( this ).addClass( 'is-dragging' );
	} );
	$( app ).on( 'dragover', '[data-vchip]', function( e ) {
		var at = String( this.getAttribute( 'data-vchip' ) ).split( ':' ).map( Number );
		if ( dragging && at[ 0 ] === dragging[ 0 ] ) { e.preventDefault(); $( this ).addClass( 'is-over' ); }
	} );
	$( app ).on( 'dragleave dragend', '[data-vchip]', function() { $( this ).removeClass( 'is-over is-dragging' ); } );
	$( app ).on( 'drop', '[data-vchip]', function( e ) {
		var at = String( this.getAttribute( 'data-vchip' ) ).split( ':' ).map( Number );
		e.preventDefault();
		if ( dragging && at[ 0 ] === dragging[ 0 ] && moveValue( at[ 0 ], dragging[ 1 ], at[ 1 ] ) ) { focusKey = 'vchip' + at[ 0 ] + ':' + at[ 1 ]; render(); }
		dragging = null;
	} );
	$( app ).on( 'input', '[data-oname]', function() {
		var o = S.opts[ parseInt( $( this ).attr( 'data-oname' ), 10 ) ];
		if ( o ) { o.name = this.value; o.key = o.key && this.value ? o.key : ''; refresh(); }
	} );
	$( app ).on( 'change', '[data-oname]', function() { renderSoon(); } );
	$( app ).on( 'input change', '[data-swatch]', function() {
		var at = String( $( this ).attr( 'data-swatch' ) ).split( ':' ), o = S.opts[ +at[ 0 ] ];
		if ( o && o.vals[ +at[ 1 ] ] ) { o.vals[ +at[ 1 ] ].c = this.value; $( this ).parent().css( 'background', this.value ); refresh(); }
	} );
	$( app ).on( 'change', '[data-chg]', function() {
		var key = $( this ).attr( 'data-chg' );
		if ( 'page' === key ) {
			var id = $( this ).attr( 'data-v' );
			if ( this.checked ) { S.pages[ id ] = $( this ).attr( 'data-title' ); } else { delete S.pages[ id ]; }
			S.dirty = true;
			render();
			return;
		}
		if ( 'mix' === key ) {
			mix( this.value, this.checked );
			focusKey = 'mix_' + this.value;
			render();
			return;
		}
		if ( 'pick' === key ) { S.pick[ parseInt( $( this ).attr( 'data-i' ), 10 ) ] = parseInt( this.value, 10 ); refresh(); return; }
		if ( 'vfill' === key ) { S.vfill = this.value; S.vfillVal = ''; focusKey = 'vfillval'; render(); return; }
		S[ key ] = 'checkbox' === this.type ? this.checked : this.value;
		S.dirty = true;
		if ( 'active' === key || 'store' === key || 'reviews' === key ) { focusKey = 'sw_' + key; render(); return; }
		if ( 'vat' === key ) { render(); return; }
		refresh();
	} );
	/* A saved option set used as a version option ( its choices as they are ). */
	function useSaved( id ) {
		var s = CACHE.versions[ id ];
		if ( ! s || S.opts.some( function( o ) { return +o.set === +id; } ) || S.opts.length >= PLAN.limit ) { return false; }
		S.opts.push( { id: uid( 'o' ), key: 'set:' + id, set: +id, name: s.name, style: s.style, vals: s.vals.map( function( x ) { return { n: x.n, c: x.c, sid: x.id, id: uid() }; } ) } );
		return true;
	}
	/* The option set builder made a set: a variation set becomes a version option, a modifier an extra ( read back as the lists list it ). */
	var builtFor = '';
	$( document ).on( 'ecosv2:created', function( e, r ) {
		if ( ! r || ! r.option_id || ! builtFor ) { return; }
		builtFor = '';
		$.post( B.ajax, { action: 'ecv2_product_builder', nonce: B.nonce, do: 'set', id: r.option_id } ).done( function( res ) {
			var d = res && res.success && res.data ? res.data : {}, made = ( d.versions || [] )[ 0 ], mod = ( d.modifiers || [] )[ 0 ];
			SAVED.counts = SAVED.counts || {};
			if ( made ) {
				remember( 'versions', [ made ] );
				SAVED.counts.versions = ( +SAVED.counts.versions || 0 ) + 1;
				useSaved( made.id );
				focusKey = 'obuild';
			} else if ( mod ) {
				remember( 'modifiers', [ mod ] );
				SAVED.counts.modifiers = ( +SAVED.counts.modifiers || 0 ) + 1;
				if ( PLAN.pro && S.mods.indexOf( +mod.id ) < 0 ) { S.mods.push( +mod.id ); }
				focusKey = 'mbuild';
			}
			S.dirty = true;
			render();
		} );
	} );
	$( document ).on( 'click', '#ecpb_track [data-goto], #ecpb_app [data-goto]', function( e ) {
		if ( gotoStep( this.getAttribute( 'data-goto' ) ) ) { e.preventDefault(); }
	} );
	/* Write with AI ( the site's AI Client; the server builds the request from these facts ). */
	function describe() {
		if ( S.aiBusy ) { return; }
		if ( ! S.name.trim() ) { S.aiError = T.ai_need_name; focusKey = 'name'; render(); return; }
		var k = kind() || {};
		S.aiBusy = true; S.aiError = ''; focusKey = 'ai'; render();
		var facts = { name: S.name, kind: k.name || '', label: S.label, ships: S.ships, dl: S.dl, access: S.access, bills: S.bills, options: S.opts.map( function( o ) { return { name: o.name, vals: names( o.vals ) }; } ), modifiers: PLAN.pro ? S.mods.map( function( id ) { var m = modById( id ); return m ? m.name : ''; } ).filter( Boolean ) : [], notes: S.desc };
		$.ajax( { url: B.ajax, method: 'POST', timeout: 90000, data: { action: 'ecv2_product_builder', nonce: B.nonce, do: 'describe', facts: JSON.stringify( facts ) } } ).done( function( r ) {
			if ( r && r.success && r.data && r.data.text ) { S.desc = r.data.text; S.dirty = true; }
			else { S.aiError = r && r.data && r.data.message ? r.data.message : T.ai_failed; }
		} ).fail( function() { S.aiError = T.ai_failed; } ).always( function() {
			S.aiBusy = false; focusKey = S.aiError ? 'ai' : 'desc'; render();
		} );
	}
	window.addEventListener( 'beforeunload', function( e ) {
		if ( S.dirty && S.kind && ! S.busy ) { e.preventDefault(); e.returnValue = T.leave; return T.leave; }
	} );

	if ( +B.category ) { S.cats[ +B.category ] = true; }
	/* The page opens where this person last started ( D4 ); a store under 3 products always on the question. */
	var lastStart = Q.on && Q.last ? Q.last.start : '';
	if ( 'blank' === lastStart ) { applyBlank(); S.dirty = false; focusKey = 'name'; }
	else if ( 'like' === lastStart ) { cbState( 'prods' ).quiet = true; focusKey = 'cb_prods'; }
	else if ( 'usual' === lastStart && ( Q.usual || [] ).length ) { focusKey = 'qusual0'; }
	else if ( 'guide' === lastStart ) { focusKey = 'kq'; }
	render();
}( jQuery ) );
