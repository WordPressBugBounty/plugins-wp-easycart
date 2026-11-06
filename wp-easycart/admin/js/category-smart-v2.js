/**
 * WP EasyCart Admin — smart categories in the browser ( 6.0.7 ).
 *
 * window.ecv2_smart, shared by the new category window ( catalog-v2.js new_category() ) and the category editor
 * ( category-editor-v2.js ): the sentence a set of rules reads as ( the words of wp_easycart_admin_category_ideas::words() ),
 * a rule builder, the store's ideas ( AJAX ecv2_category_ideas, cached for the page ), the live count ( AJAX
 * ecv2_category_smart_preview, WP EasyCart PRO's engine ) and the upgrade prompt ( trial first, upsell context
 * smart_categories ). Data: window.wpeasycart_category_smart ( wp_easycart_admin_category_ideas::js_data() ).
 *
 * Rules are the engine's shape: { mode: 'all' | 'any', rules: [ { f, o, v } ], exclude: [ product ids ] }.
 */
( function( $ ) {
	'use strict';

	var D = window.wpeasycart_category_smart || null;
	if ( ! D ) {
		return;
	}
	var L = D.i18n || {};
	var ideas_cache = null;
	var ideas_wait = [];

	function esc( s ) { return $( '<span>' ).text( null == s ? '' : String( s ) ).html(); }
	function fields() { return D.fields || {}; }
	function type_of( f ) { return fields()[ f ] ? fields()[ f ].type : 'text'; }
	function ops_for( f ) { return ( D.ops || {} )[ type_of( f ) ] || {}; }
	function first_op( f ) { var o = ops_for( f ), k; for ( k in o ) { if ( o.hasOwnProperty( k ) ) { return k; } } return ''; }
	function source( f ) { var fl = fields()[ f ]; return ( fl && fl.source && D.sources ) ? ( D.sources[ fl.source ] || [] ) : []; }

	/* The store's money without cents for whole amounts ( $25, 19,90 € ). */
	function money( v ) {
		var m = D.money || {}, n = parseFloat( v );
		if ( isNaN( n ) ) { return String( v ); }
		var whole = Math.abs( n - Math.round( n ) ) < 0.005, dec = whole ? 0 : ( null != m.decimals ? m.decimals : 2 );
		var parts = n.toFixed( dec ).split( '.' ), group = null != m.group ? m.group : ',';
		parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, group );
		var num = parts.join( null != m.dec ? m.dec : '.' ), sym = null != m.symbol ? m.symbol : '$', sp = m.space ? ' ' : '';
		return ( null != m.before && ! +m.before ) ? num + sp + sym : sym + sp + num;
	}

	function default_value( f ) {
		var t = type_of( f ), src = source( f );
		if ( 'select' === t || 'kind' === t ) { return src.length ? src[ 0 ].value : ''; }
		if ( 'days' === t ) { return 30; }
		if ( 'sold' === t ) { return 1; }
		if ( 'number' === t ) { return 0; }
		return '';
	}

	/* "Products costing $25 or less and in stock." ( HTML: the rules in bold ). */
	function sentence( obj ) {
		var W = D.words || {}, list = ( obj && obj.rules ) ? obj.rules : [], parts = [];
		$.each( list, function( i, r ) {
			if ( ! r || ! fields()[ r.f ] ) { return; }
			if ( 'active' === r.f && 'yes' === r.o ) { return; }
			var fl = fields()[ r.f ], val = null == r.v ? '' : String( r.v ), key = r.f + ':' + r.o;
			if ( 'select' === fl.type || 'kind' === fl.type ) {
				$.each( source( r.f ), function( j, s ) { if ( String( s.value ) === val ) { val = s.label; return false; } } );
			} else if ( 'price' === r.f && '' !== val && ! isNaN( parseFloat( val ) ) ) {
				val = money( val );
			}
			var text;
			if ( W[ key ] ) {
				text = W[ key ].replace( '%s', val );
			} else {
				var op = ops_for( r.f )[ r.o ] || r.o;
				text = String( W.generic || '%1$s %2$s %3$s' ).replace( '%1$s', String( fl.label ).toLowerCase() ).replace( '%2$s', op ).replace( '%3$s', 'bool' === fl.type ? '' : val ).replace( /\s+$/, '' );
			}
			parts.push( '<b>' + esc( text ) + '</b>' );
		} );
		if ( ! parts.length ) { return esc( list.length ? W.all_products : W.none ); }
		var join = ' ' + esc( 'any' === obj.mode ? W.or : W[ 'and' ] ) + ' ', last = parts.pop();
		var body = parts.length ? parts.join( ', ' ) + join + last : last;
		return esc( W.products || 'Products %s.' ).replace( '%s', body );
	}

	function value_html( i, r, readonly ) {
		var t = type_of( r.f ), dis = readonly ? ' disabled' : '';
		if ( 'select' === t || 'kind' === t ) {
			var h = '';
			$.each( source( r.f ), function( j, s ) { h += '<option value="' + esc( s.value ) + '"' + ( String( s.value ) === String( r.v ) ? ' selected' : '' ) + '>' + esc( s.label ) + '</option>'; } );
			if ( ! h && '' !== String( r.v ) ) { h = '<option value="' + esc( r.v ) + '" selected>' + esc( r.v ) + '</option>'; }
			return '<select class="ecv2-select ecsm-v" data-i="' + i + '"' + dis + '>' + ( h || '<option value="">—</option>' ) + '</select>';
		}
		if ( 'bool' === t ) { return '<span class="ecos-hint"></span>'; }
		if ( 'days' === t ) { return '<div class="eccat-rule-days"><input type="number" min="1" class="ecv2-input ecsm-v" data-i="' + i + '" value="' + esc( r.v ) + '"' + dis + '><span>' + esc( L.days || 'days' ) + '</span></div>'; }
		if ( 'sold' === t ) { return '<input type="number" min="1" step="1" class="ecv2-input ecsm-v" data-i="' + i + '" value="' + esc( r.v ) + '"' + dis + '>'; }
		if ( 'number' === t ) { return '<input type="number" step="any" class="ecv2-input ecsm-v" data-i="' + i + '" value="' + esc( r.v ) + '"' + dis + '>'; }
		return '<input type="text" class="ecv2-input ecsm-v" data-i="' + i + '" value="' + esc( r.v ) + '" placeholder="…"' + dis + '>';
	}

	/**
	 * A rule builder in $mount. opts: readonly ( show only ), onchange( obj ).
	 * Returns { get(), set( obj ) }.
	 */
	function builder( $mount, obj, opts ) {
		opts = $.extend( { readonly: false, onchange: null }, opts || {} );
		var state = { mode: obj && 'any' === obj.mode ? 'any' : 'all', rules: ( obj && obj.rules ) ? $.map( obj.rules, function( r ) { return $.extend( {}, r ); } ) : [], exclude: ( obj && obj.exclude ) ? obj.exclude.slice() : [] };
		var dis = opts.readonly ? ' disabled' : '';
		function changed() { if ( 'function' === typeof opts.onchange ) { opts.onchange( get() ); } }
		function get() { return { mode: state.mode, rules: state.rules.slice(), exclude: state.exclude.slice() }; }
		function render() {
			var rows = '';
			$.each( state.rules, function( i, r ) {
				var fh = '';
				$.each( fields(), function( k, f ) { fh += '<option value="' + esc( k ) + '"' + ( k === r.f ? ' selected' : '' ) + '>' + esc( f.label ) + '</option>'; } );
				var oh = '';
				$.each( ops_for( r.f ), function( k, label ) { oh += '<option value="' + esc( k ) + '"' + ( k === r.o ? ' selected' : '' ) + '>' + esc( label ) + '</option>'; } );
				rows += '<div class="eccat-rule" data-i="' + i + '"><select class="ecv2-select ecsm-f" data-i="' + i + '" aria-label="' + esc( L.match || '' ) + '"' + dis + '>' + fh + '</select><select class="ecv2-select ecsm-o" data-i="' + i + '"' + dis + '>' + oh + '</select><div class="eccat-rule-vwrap">' + value_html( i, r, opts.readonly ) + '</div>' + ( opts.readonly ? '<span></span>' : '<button type="button" class="eccat-rule-x ecsm-x" data-i="' + i + '" aria-label="' + esc( L.remove_rule || 'Remove this rule' ) + '">&times;</button>' ) + '</div>';
			} );
			$mount.html(
				'<div class="eccat-rules-match">' + esc( L.match ) + ' <select class="ecv2-select ecos-select ecsm-mode"' + dis + '><option value="all"' + ( 'all' === state.mode ? ' selected' : '' ) + '>' + esc( L.all ) + '</option><option value="any"' + ( 'any' === state.mode ? ' selected' : '' ) + '>' + esc( L.any ) + '</option></select> ' + esc( L.of_these ) + '</div>' +
				'<div class="ecsm-list">' + ( rows || '<div class="ecos-hint ecsm-empty">' + esc( L.need_rule ) + '</div>' ) + '</div>' +
				( opts.readonly ? '' : '<div class="eccat-rules-foot"><button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-ghost ecsm-add">+ ' + esc( L.add_rule ) + '</button></div>' )
			);
		}
		$mount.off( '.ecsm' );
		$mount.on( 'change.ecsm', '.ecsm-mode', function() { state.mode = 'any' === this.value ? 'any' : 'all'; changed(); } );
		$mount.on( 'change.ecsm', '.ecsm-f', function() { var i = +$( this ).data( 'i' ); state.rules[ i ] = { f: this.value, o: first_op( this.value ), v: default_value( this.value ) }; render(); changed(); } );
		$mount.on( 'change.ecsm', '.ecsm-o', function() { state.rules[ +$( this ).data( 'i' ) ].o = this.value; changed(); } );
		$mount.on( 'input.ecsm change.ecsm', '.ecsm-v', function() { state.rules[ +$( this ).data( 'i' ) ].v = this.value; changed(); } );
		$mount.on( 'click.ecsm', '.ecsm-x', function() { state.rules.splice( +$( this ).data( 'i' ), 1 ); render(); changed(); } );
		$mount.on( 'click.ecsm', '.ecsm-add', function() {
			state.rules.push( { f: 'title', o: first_op( 'title' ), v: '' } );
			render(); changed();
			$mount.find( '.eccat-rule:last .ecsm-v' ).trigger( 'focus' );
		} );
		render();
		return {
			get: get,
			set: function( next ) { state = { mode: next && 'any' === next.mode ? 'any' : 'all', rules: ( next && next.rules ) ? $.map( next.rules, function( r ) { return $.extend( {}, r ); } ) : [], exclude: state.exclude }; render(); changed(); }
		};
	}

	/* The store's ideas ( once a page; fresh = work them out again ). */
	function ideas( cb, fresh ) {
		if ( ideas_cache && ! fresh ) { cb( ideas_cache ); return; }
		ideas_wait.push( cb );
		if ( ideas_wait.length > 1 ) { return; }
		$.post( D.ajax_url, { action: 'ecv2_category_ideas', wp_easycart_nonce: D.nonce, fresh: fresh ? 1 : 0 }, function( r ) {
			ideas_cache = ( r && r.success && r.data && r.data.ideas ) ? r.data.ideas : [];
			var waiting = ideas_wait; ideas_wait = [];
			$.each( waiting, function( i, fn ) { fn( ideas_cache ); } );
		}, 'json' ).fail( function() {
			var waiting = ideas_wait; ideas_wait = [];
			$.each( waiting, function( i, fn ) { fn( [] ); } );
		} );
	}

	/* An idea needs a newer WP EasyCart PRO than this store runs. */
	function needs_update( idea ) { return 'enabled' === D.state && idea && ( idea.needs || 1 ) > ( D.version || 1 ); }

	function thumbs_html( sample, n ) {
		var h = '';
		$.each( sample || [], function( i, p ) { h += '<span class="ecv2-thumb" title="' + esc( p.title ) + '">' + ( p.image ? '<img src="' + esc( p.image ) + '" alt="" loading="lazy">' : '<span class="dashicons dashicons-format-image"></span>' ) + '</span>'; } );
		if ( n && sample && n > sample.length ) { h += '<span class="eccat-preview-more">+' + ( n - sample.length ) + '</span>'; }
		return h;
	}

	function ideas_html( list, selected ) {
		if ( ! list || ! list.length ) { return '<div class="ecos-hint ecsm-ideas-none">' + esc( L.ideas_none ) + '</div>'; }
		var h = '';
		$.each( list, function( i, it ) {
			h += '<button type="button" class="ecsm-idea' + ( it.id === selected ? ' is-on' : '' ) + ( 'enabled' !== D.state ? ' is-locked' : '' ) + '" data-idea="' + esc( it.id ) + '" aria-pressed="' + ( it.id === selected ? 'true' : 'false' ) + '">' +
				'<span class="ecsm-idea-top"><b>' + esc( it.name ) + '</b><span class="ecsm-idea-n">' + esc( it.count ) + '</span></span>' +
				( it.season ? '<span class="ecsm-idea-season">' + esc( L.in_season ) + '</span>' : '' ) +
				'<span class="ecsm-idea-why">' + esc( it.why ) + '</span>' +
				'<span class="ecsm-idea-thumbs">' + thumbs_html( it.sample, 0 ) + '</span>' +
			'</button>';
		} );
		return h;
	}

	function find_idea( id ) { var out = null; $.each( ideas_cache || [], function( i, it ) { if ( it.id === id ) { out = it; return false; } } ); return out; }

	/* What the rules match now ( WP EasyCart PRO's engine ); cb( { count, sample, empty_rules } | null ). */
	var preview_xhr = null;
	function preview( obj, category_id, cb ) {
		if ( 'enabled' !== D.state ) { cb( null ); return; }
		if ( preview_xhr ) { preview_xhr.abort(); }
		preview_xhr = $.post( D.ajax_url, { action: 'ecv2_category_smart_preview', wp_easycart_nonce: D.nonce, category_id: category_id || 0, rules: JSON.stringify( obj ) }, function( r ) {
			preview_xhr = null;
			cb( r && r.success ? r.data : null );
		}, 'json' ).fail( function( x, s ) { if ( 'abort' !== s ) { preview_xhr = null; cb( null ); } } );
	}

	/* The upgrade prompt ( trial first ), or the Plugins screen for an older WP EasyCart PRO. */
	function upsell() {
		if ( 'update' === D.state ) { window.location.href = D.url || 'plugins.php'; return; }
		if ( window.ecdv2_upsell ) { window.ecdv2_upsell( { context: 'smart_categories', feature: 'rules' } ); return; }
		if ( D.url ) { window.open( D.url, '_blank', 'noopener' ); }
	}

	/* The locked note under a rule builder ( Free, an older PRO, a lapsed license ). */
	function locked_html() {
		var update = 'update' === D.state;
		return '<div class="ecsm-lock"><span class="dashicons dashicons-lock" aria-hidden="true"></span><div><b>' + esc( update ? L.update : L.locked ) + '</b>' + ( update ? '' : '<span>' + esc( L.locked_hint ) + '</span>' ) + '</div><button type="button" class="ecv2-btn ecv2-btn-sm ecsm-upsell ' + ( update ? '' : 'ecv2-btn-primary' ) + '">' + esc( update ? L.update_btn : ( D.trial ? L.trial : L.plans ) ) + '</button></div>';
	}
	$( document ).on( 'click', '.ecsm-upsell', function( e ) { e.preventDefault(); upsell(); } );

	window.ecv2_smart = {
		data: D,
		enabled: function() { return 'enabled' === D.state; },
		sentence: sentence,
		builder: builder,
		ideas: ideas,
		ideas_html: ideas_html,
		find_idea: find_idea,
		needs_update: needs_update,
		thumbs_html: thumbs_html,
		preview: preview,
		upsell: upsell,
		locked_html: locked_html,
		money: money,
		esc: esc
	};

	/* The ideas strip above the categories list: Not now. */
	$( document ).on( 'click', '#eccat_ideas_strip_hide', function() {
		$( '#eccat_ideas_strip' ).slideUp( 150 );
		$.post( D.ajax_url, { action: 'ecv2_category_ideas_hide', wp_easycart_nonce: D.nonce } );
	} );
} )( jQuery );
