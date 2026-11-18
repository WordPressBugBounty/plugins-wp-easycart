/**
 * Product photos where merchants edit ( 6.0.8, the product photos plan's PR 4 ): window.wpecPhotoCheck.
 *
 * Every photo chosen in the product editor, the product builder, Quick edit or the products list's Photos panel is checked at once
 * ( admin-ajax.php ecv2_product_photo_check do=check ): its tile gets the size and a mark, a note says what it means for this store with
 * its fixes ( Fit to the cards' shape with each fit drawn, the full photo of a small copy, Move into your media library, Make a lighter
 * copy, Make the smaller copies, Choose another photo, Keep it ), and Photo details lists where it shows and how well, with its alt text
 * ( from the product name, Write with AI, saved to the media library ).
 *
 * Matt's review: in the product editor ( the Free plan's photo slots and WP EasyCart PRO's gallery, every image set included ) a line
 * above the note counts the photos that could be better with each one's picture, every mark is a button that shows its photo's note,
 * the note is one compact row ( the problem, a picture of it, the fix ), and a fix's note says what it improved ( the server's gains ).
 *
 * A screen registers a context: { choose( d ), replace( d, fresh ), redraw(), title(), productId(), number( d ), pick( which ),
 * savesAtOnce }. The markup carries data-ecpc-ctx and data-ecpc-key, so one delegated handler serves every screen. wp_localize_script()
 * hands values over as text: '1'.
 *
 * @since 6.0.8
 */
( function( $ ) {
	'use strict';

	var cfg = window.wpecPhotoCheck || {};
	var T = cfg.text || {};
	var cache = {};
	var waiting = {};
	var byKey = {};
	var kept = {};
	/* fixes made on this page: key => { fix, gains, was ( the photo's picture before ) } */
	var done = {};
	/* every photo fixed on this page ( the line above the note counts them, after Got it too ) */
	var fixedHere = {};
	var contexts = {};

	function post( data ) {
		data.action = 'ecv2_product_photo_check';
		data.nonce = cfg.nonce;
		return $.ajax( { url: cfg.ajax, type: 'POST', dataType: 'json', data: data } );
	}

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

	function icon( name ) {
		return cfg.icons && cfg.icons[ name ] ? cfg.icons[ name ] : '';
	}

	function isId( source ) {
		return /^\d+$/.test( String( source ) );
	}

	/* a gallery photo is checked against the shape of the photo leading its gallery: two places to keep it ( 0 = none ) */
	function galleryOf( ratio ) {
		var r = parseFloat( ratio );
		return r > 0 ? Math.round( r * 100 ) / 100 : 0;
	}

	/* the shape a gallery's other photos are checked against: its leading photo's, once that one fits the cards ( a main photo in
	   another shape is fitted first, so the others aren't told to match a shape about to change ) */
	function leadShape( d ) {
		return d && ! ( d.problems && d.problems.odd_shape ) ? galleryOf( d.ratio ) : 0;
	}

	function sourceKey( source, main, gallery ) {
		var g = main ? 0 : galleryOf( gallery );
		return ( isId( source ) ? 'a:' + parseInt( source, 10 ) : 'v:' + String( source ) ) + '|' + ( main ? '1' : '0' ) + ( g ? '|g' + g : '' );
	}

	/* the last check of a photo whatever its gallery's shape: shown while it is checked against a new one ( no flicker ) */
	var latest = {};

	/* ---- the check ---- */
	function check( source, opts ) {
		opts = opts || {};
		var main = false !== opts.main;
		var gallery = main ? 0 : galleryOf( opts.gallery );
		var key = sourceKey( source, main, gallery );
		if ( cache[ key ] ) {
			return $.Deferred().resolve( cache[ key ] ).promise();
		}
		if ( waiting[ key ] ) {
			return waiting[ key ];
		}
		var data = { 'do': 'check', slot: opts.slot || 1, main: main ? '1' : '0' };
		if ( gallery ) {
			data.gallery = gallery;
		}
		if ( isId( source ) ) {
			data.id = parseInt( source, 10 );
		} else {
			data.value = String( source );
		}
		var d = $.Deferred();
		post( data ).done( function( r ) {
			delete waiting[ key ];
			if ( r && r.success && r.data ) {
				cache[ key ] = r.data;
				latest[ sourceKey( source, main ) ] = r.data;
				byKey[ r.data.key ] = r.data;
				d.resolve( r.data );
			} else {
				d.reject( r && r.data && r.data.message ? r.data.message : T.failed );
			}
		} ).fail( function() {
			delete waiting[ key ];
			d.reject( T.failed );
		} );
		waiting[ key ] = d.promise();
		return waiting[ key ];
	}

	/* a check answered before ( the builder draws its page as text ), or null; starts it when it isn't */
	function known( source, opts, then ) {
		opts = opts || {};
		var main = false !== opts.main;
		var key = sourceKey( source, main, opts.gallery );
		if ( cache[ key ] ) {
			return cache[ key ];
		}
		if ( ! waiting[ key ] ) {
			check( source, opts ).done( function() {
				if ( then ) {
					then();
				}
			} );
		}
		return latest[ sourceKey( source, main ) ] || null;
	}

	/* a check is on its way ( a gallery's leading photo, which the others are checked against ) */
	function checking( source, opts ) {
		opts = opts || {};
		return !! waiting[ sourceKey( source, false !== opts.main, opts.gallery ) ];
	}

	function remember( d, main, gallery ) {
		byKey[ d.key ] = d;
		if ( d.id ) {
			cache[ sourceKey( d.id, false !== main, gallery ) ] = d;
			latest[ sourceKey( d.id, false !== main ) ] = d;
		}
		return d;
	}

	/* ---- markup ---- */
	function issueTitles( d ) {
		return $.map( d.issues || [], function( x ) {
			return x.title;
		} ).join( ', ' );
	}

	/* the mark: the photo's size with a tick or a !; a button that shows its photo's note where opts.pick names the screen */
	function markHtml( d, opts ) {
		if ( ! d || ! d.label ) {
			return '';
		}
		opts = opts || {};
		var state = 'ok' !== d.mark && kept[ d.key ] ? 'kept' : d.mark;
		var words = 'ok' === d.mark ? T.fits : issueTitles( d );
		var inner = '<span>' + esc( d.label ) + '</span><b aria-hidden="true">' + ( 'ok' === d.mark ? '✓' : '!' ) + '</b>';
		if ( opts.pick ) {
			return '<button type="button" class="ecpc-mark is-pick is-' + esc( state ) + ( opts.on ? ' is-on' : '' ) + '" data-ecpc-pick="' + esc( opts.pick ) + '"' + ( undefined !== opts.i ? ' data-ecpc-i="' + esc( opts.i ) + '"' : '' ) + ' aria-pressed="' + ( opts.on ? 'true' : 'false' ) + '" aria-label="' + esc( fill( T.mark_label, [ opts.name || T.photo, d.label, words ] ) ) + '" title="' + esc( words ) + '">' + inner + '</button>';
		}
		return '<span class="ecpc-mark is-' + esc( state ) + '" title="' + esc( d.size_text ) + '">' + inner + ( 'ok' !== d.mark ? '<span class="screen-reader-text">' + esc( words ) + '</span>' : '' ) + '</span>';
	}

	/* a shape drawn small, its words under it */
	function shapeBox( ratio, words, cls ) {
		ratio = parseFloat( ratio ) || 1;
		var w = ratio > 1 ? Math.round( 24 / ratio ) : 24;
		var h = ratio > 1 ? 24 : Math.round( 24 * ratio );
		return '<span class="ecpc-shape ' + cls + '"><i style="width:' + Math.max( 6, w ) + 'px;height:' + Math.max( 6, h ) + 'px"></i><small>' + esc( words ) + '</small></span>';
	}

	/* the problem as a picture: the photo's shape beside the cards', where the photo is, its file, its size */
	function pictureHtml( d, issue ) {
		var h = '';
		var frame = d.frame || {};
		if ( 'odd_shape' === issue.code && d.ratio && frame.ratio ) {
			h += '<span class="ecpc-vs" aria-hidden="true">' + shapeBox( d.ratio, d.shape, 'is-photo' ) + '<span class="ecpc-vs-to">' + icon( 'arrow' ) + '</span>' + shapeBox( frame.ratio, frame.shape, 'is-card' ) + '</span>';
		}
		if ( 'gallery_shape' === issue.code && d.ratio && d.gallery && d.gallery.ratio ) {
			h += '<span class="ecpc-vs" aria-hidden="true">' + shapeBox( d.ratio, d.shape, 'is-photo' ) + '<span class="ecpc-vs-to">' + icon( 'arrow' ) + '</span>' + shapeBox( d.gallery.ratio, d.gallery.shape, 'is-card' ) + '</span>';
		}
		if ( 'outside' === issue.code ) {
			h += '<span class="ecpc-fact is-warn">' + icon( 'external' ) + esc( d.host ? fill( T.on_host, [ d.host ] ) : T.old_folder ) + '</span>';
		}
		if ( ( 'outside' === issue.code || 'too_large' === issue.code ) && d.bytes > 0 ) {
			h += '<span class="ecpc-fact">' + icon( 'download' ) + esc( bytes( d.bytes ) ) + '</span>';
		}
		if ( ( 'too_small' === issue.code || 'small_copy' === issue.code ) && d.label ) {
			h += '<span class="ecpc-fact is-warn">' + icon( 'search' ) + esc( d.label ) + '</span>';
		}
		return h;
	}

	function bytes( n ) {
		var units = [ 'B', 'KB', 'MB', 'GB' ];
		var u = 0;
		n = parseInt( n, 10 ) || 0;
		while ( n >= 1024 && u < units.length - 1 ) {
			n = n / 1024;
			u++;
		}
		return ( u > 1 ? Math.round( n * 10 ) / 10 : Math.round( n ) ).toLocaleString() + ' ' + units[ u ];
	}

	var FIX_ACTS = { frame: 'fits', bigger: 'bigger', move_in: 'move_in', web_copy: 'web_copy', rebuild: 'rebuild' };
	/* the problems each fix answers: a note leads with the problem its first button fixes */
	var FIX_FOR = { frame: [ 'odd_shape', 'gallery_shape', 'small_in_frame' ], bigger: [ 'small_copy' ], move_in: [ 'outside' ], web_copy: [ 'too_large' ], rebuild: [ 'no_copies' ] };

	/* the problem a note or a Next leads with: the one its first fix answers, else the most serious */
	function leadIssue( d, ctx ) {
		var needs = $.grep( d && d.issues ? d.issues : [], function( x ) {
			return 'info' !== x.tone;
		} );
		var fix = firstFix( d, ctx );
		var lead = null;
		if ( fix ) {
			$.each( needs, function( i, x ) {
				if ( ! lead && -1 !== $.inArray( x.code, FIX_FOR[ fix.fix ] || [] ) ) {
					lead = x;
				}
			} );
		}
		return lead || needs[ 0 ] || null;
	}

	/* The note, one compact row: the photo, its main problem with a picture of it and why in a line, the other problems as chips, the
	   fixes. A photo fixed on this page shows what the fix improved instead, until Got it. */
	function noteHtml( d, ctx, opts ) {
		opts = opts || {};
		var can = contexts[ ctx ] || {};
		if ( d && done[ d.key ] ) {
			return doneHtml( d, ctx, opts );
		}
		/* the note speaks of what shoppers see ( alt text and the like are in Photo details ) */
		var needs = $.grep( d && d.issues ? d.issues : [], function( x ) {
			return 'info' !== x.tone;
		} );
		if ( ! d || kept[ d.key ] || ! needs.length ) {
			return '';
		}
		var first = leadIssue( d, ctx );
		var rest = $.grep( d.issues, function( x ) {
			return x !== first;
		} );
		var h = '<div class="ecpc-note is-' + esc( 'ok' === d.mark ? 'info' : d.mark ) + '" data-ecpc-ctx="' + esc( ctx ) + '" data-ecpc-key="' + esc( d.key ) + '" data-ecpc-main="' + ( false === opts.main ? '0' : '1' ) + '" data-ecpc-gallery="' + esc( false === opts.main ? galleryOf( opts.gallery ) : 0 ) + '" role="status" tabindex="-1">';
		h += '<span class="ecpc-note-pic">' + ( d.thumb ? '<img src="' + esc( d.thumb ) + '" alt="">' : icon( 'image' ) ) + '</span>';
		h += '<div class="ecpc-note-body"><div class="ecpc-note-head">';
		if ( opts.lead ) {
			h += '<span class="ecpc-note-lead">' + esc( String( opts.lead ).replace( /:$/, '' ) ) + '</span>';
		}
		h += '<b class="ecpc-note-title is-' + esc( first.tone ) + '">' + icon( first.icon ) + '<span>' + esc( first.title ) + '</span></b>';
		h += pictureHtml( d, first );
		$.each( rest.slice( 0, 2 ), function( i, x ) {
			h += '<span class="ecpc-fact is-' + esc( x.tone ) + '" title="' + esc( x.why ) + '">' + icon( x.icon ) + esc( x.title ) + '</span>';
		} );
		h += '</div><div class="ecpc-note-text">' + esc( first.why ) + '</div></div>';
		h += '<div class="ecpc-note-acts">';
		/* a fix only where the screen can put its photo in place */
		var shown = 0;
		$.each( can.replace ? d.fixes || [] : [], function( i, fix ) {
			if ( ! FIX_ACTS[ fix.fix ] || ( 'bigger' !== fix.fix && '1' !== String( cfg.canUpload ) ) ) {
				return;
			}
			h += '<button type="button" class="ecv2-btn ecv2-btn-sm' + ( 0 === shown ? ' ecv2-btn-primary' : '' ) + '" data-ecpc-act="' + FIX_ACTS[ fix.fix ] + '"' + ( 'frame' === fix.fix ? ' aria-expanded="false"' : '' ) + '>' + esc( fix.label ) + '</button>';
			shown++;
		} );
		if ( can.choose ) {
			h += '<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecpc-act="choose">' + esc( T.choose ) + '</button>';
		}
		h += '<button type="button" class="ecpc-link" data-ecpc-act="keep">' + esc( T.keep ) + '</button>';
		h += '</div><div class="ecpc-fits" hidden></div></div>';
		return h;
	}

	var GAIN_ICONS = { shape: 'grid', size: 'search', library: 'check-circle', speed: 'zap', weight: 'download', alt: 'type', fixed: 'check-circle' };

	/* a fix made on this page: the photo before and after, what it improved, saved or Save to keep it, Got it */
	function doneHtml( d, ctx, opts ) {
		var rec = done[ d.key ];
		var can = contexts[ ctx ] || {};
		var h = '<div class="ecpc-note is-done" data-ecpc-ctx="' + esc( ctx ) + '" data-ecpc-key="' + esc( d.key ) + '" data-ecpc-main="' + ( false === opts.main ? '0' : '1' ) + '" data-ecpc-gallery="' + esc( false === opts.main ? galleryOf( opts.gallery ) : 0 ) + '" role="status" tabindex="-1">';
		h += '<span class="ecpc-note-pic is-swap">' + ( rec.was && rec.was !== d.thumb ? '<img class="is-was" src="' + esc( rec.was ) + '" alt=""><span class="ecpc-swap-to">' + icon( 'arrow' ) + '</span>' : '' ) + '<span class="ecpc-swap-now">' + ( d.thumb ? '<img src="' + esc( d.thumb ) + '" alt="">' : icon( 'image' ) ) + '<i>' + icon( 'check' ) + '</i></span></span>';
		h += '<div class="ecpc-note-body"><div class="ecpc-note-head">';
		if ( opts.lead ) {
			h += '<span class="ecpc-note-lead">' + esc( String( opts.lead ).replace( /:$/, '' ) ) + '</span>';
		}
		var title = rec.gallery && T.done && T.done.gallery ? T.done.gallery : ( T.done && T.done[ rec.fix ] ? T.done[ rec.fix ] : T.done_any );
		h += '<b class="ecpc-note-title is-ok">' + icon( 'check-circle' ) + '<span>' + esc( title ) + '</span></b>';
		h += '<span class="ecpc-fact is-ok">' + esc( can.savesAtOnce || 'rebuild' === rec.fix ? T.saved_now : T.save_keep ) + '</span></div>';
		if ( rec.gains && rec.gains.length ) {
			h += '<ul class="ecpc-gains">';
			$.each( rec.gains, function( i, g ) {
				h += '<li class="is-' + esc( g.kind ) + '">' + icon( GAIN_ICONS[ g.kind ] || 'check-circle' ) + '<span>' + esc( g.text ) + '</span></li>';
			} );
			h += '</ul>';
		} else {
			h += '<div class="ecpc-note-text">' + esc( can.savesAtOnce ? T.fitted_saved : T.fitted ) + '</div>';
		}
		/* what this photo could still do better ( a fit leaves a small photo small ), so its mark keeping a ! makes sense */
		var still = $.grep( d.issues || [], function( x ) {
			return 'info' !== x.tone;
		} );
		if ( still.length ) {
			h += '<div class="ecpc-still"><span class="ecpc-still-label">' + esc( T.still ) + '</span>';
			$.each( still.slice( 0, 3 ), function( i, x ) {
				h += '<span class="ecpc-fact is-' + esc( x.tone ) + '" title="' + esc( x.why ) + '">' + icon( x.icon ) + esc( x.title ) + '</span>';
			} );
			h += '</div>';
		}
		h += '</div><div class="ecpc-note-acts">' + nextHtml( opts.next, ctx ) + '<button type="button" class="ecpc-link" data-ecpc-act="fitted-ok">' + esc( T.got_it ) + '</button></div></div>';
		return h;
	}

	/* the next photo that could be better on this screen: after this one in order ( then from the start ), one not fixed on this page
	   first, so a fix leads on to the photo still waiting; a photo fixed here already comes back only with a fix left to make.
	   items: [ { d, i, name } ] */
	function nextNeeding( items, key, ctx ) {
		var at = -1;
		var found = null;
		$.each( items, function( n, it ) {
			if ( it.d && it.d.key === key && at < 0 ) {
				at = n;
			}
		} );
		$.each( [ true, false ], function( p, fresh ) {
			for ( var s = 1; s <= items.length && ! found; s++ ) {
				var it = items[ ( at + s + items.length ) % items.length ];
				if ( it && it.d && it.d.key !== key && 'ok' !== it.d.mark && ! kept[ it.d.key ] && ! done[ it.d.key ] && ( fresh ? ! fixedHere[ it.d.key ] : !! firstFix( it.d, ctx ) ) ) {
					found = it;
				}
			}
		} );
		return found;
	}

	/* the first fix the note would offer a photo, as a button act and its words */
	function firstFix( d, ctx ) {
		var can = contexts[ ctx ] || {};
		var out = null;
		$.each( can.replace && d ? d.fixes || [] : [], function( i, fix ) {
			if ( ! out && FIX_ACTS[ fix.fix ] && ( 'bigger' === fix.fix || '1' === String( cfg.canUpload ) ) ) {
				out = { act: FIX_ACTS[ fix.fix ], label: fix.label, fix: fix.fix };
			}
		} );
		return out;
	}

	/* Next: the photo still waiting, with its picture, its problem and what its button does ( a fit opens its crop choices ) */
	function nextHtml( it, ctx ) {
		if ( ! it || ! it.d ) {
			return '';
		}
		var issue = leadIssue( it.d, ctx );
		var fix = firstFix( it.d, ctx );
		var go = fix ? fix.label : T.next_look;
		var h = '<button type="button" class="ecpc-next is-' + esc( it.d.mark ) + '" data-ecpc-act="next" data-ecpc-i="' + esc( it.i ) + '" data-ecpc-then="' + esc( fix && 'fits' === fix.act ? 'fits' : '' ) + '">';
		h += '<span class="ecpc-next-pic">' + ( it.d.thumb ? '<img src="' + esc( it.d.thumb ) + '" alt="">' : icon( 'image' ) ) + '<i aria-hidden="true">!</i></span>';
		h += '<span class="ecpc-next-words"><small>' + esc( T.next ) + ' · ' + esc( it.name ) + '</small>' + ( issue ? '<span>' + esc( issue.title ) + '</span>' : '' ) + '</span>';
		h += '<span class="ecpc-next-go">' + esc( go ) + icon( 'arrow' ) + '</span></button>';
		return h;
	}

	function detailsHtml( d, ctx ) {
		if ( ! d ) {
			return '';
		}
		var h = '<details class="ecpc-details" data-ecpc-ctx="' + esc( ctx ) + '" data-ecpc-key="' + esc( d.key ) + '">';
		h += '<summary class="ecpc-details-head"><b>' + esc( T.details ) + '</b> <span>' + esc( d.size_text ) + '</span></summary><div class="ecpc-details-body">';
		if ( d.places && d.places.length ) {
			h += '<div class="ecpc-where"><span class="ecpc-where-title">' + esc( T.where ) + '</span><ul>';
			$.each( d.places, function( i, p ) {
				h += '<li class="is-' + esc( p.state ) + '"><span>' + esc( p.label ) + '</span><b>' + esc( p.text ) + '</b></li>';
			} );
			h += '</ul></div>';
		}
		if ( d.id ) {
			var id = 'ecpc_alt_' + esc( ctx ) + '_' + d.id;
			h += '<div class="ecpc-alt"><label for="' + id + '">' + esc( T.alt ) + '</label>';
			h += '<input type="text" class="ecpc-alt-input" id="' + id + '" value="' + esc( d.alt ) + '" maxlength="250" aria-describedby="' + id + '_hint" data-ecdv2-sec="" data-ecdv2-nodirty>';
			h += '<span class="ecpc-alt-hint" id="' + id + '_hint">' + esc( T.alt_hint ) + '</span>';
			h += '<div class="ecpc-alt-acts"><button type="button" class="ecpc-link" data-ecpc-act="alt-name">' + esc( T.alt_name ) + '</button>';
			if ( '1' === String( cfg.ai ) ) {
				h += '<button type="button" class="ecpc-link" data-ecpc-act="alt-ai">' + esc( T.alt_ai ) + '</button>';
			}
			h += '<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecpc-act="alt-save">' + esc( T.alt_save ) + '</button><span class="ecpc-alt-said" role="status"></span></div></div>';
		}
		h += '</div></details>';
		return h;
	}

	function fitsHtml( options ) {
		var h = '<div class="ecpc-fits-list" role="group">';
		$.each( options || [], function( i, o ) {
			h += '<button type="button" class="ecpc-fit" data-ecpc-act="fit" data-fit="' + esc( o.fit ) + '">';
			h += o.image ? '<img src="' + esc( o.image ) + '" alt="">' : '<span class="ecpc-fit-empty">' + esc( o.error || '' ) + '</span>';
			h += '<span><b>' + esc( o.label ) + '</b>' + ( o.recommended ? ' <i class="ecpc-chip">' + esc( T.recommend ) + '</i>' : '' ) + '<small>' + esc( o.text || '' ) + '</small></span></button>';
		} );
		return h + '</div>';
	}

	/* The line above the note in the product editor: how many photos could be better ( every image set's too ), each one's picture to
	   show its note, what was fixed on this page; all well is said too. items: [ { d, name, on, i } ]. */
	function sumHtml( ctx, items, next ) {
		var checked = $.grep( items, function( it ) {
			return !! it.d;
		} );
		if ( ! checked.length ) {
			return '';
		}
		var needs = $.grep( checked, function( it ) {
			return 'ok' !== it.d.mark && ! kept[ it.d.key ];
		} );
		var fixed = $.grep( checked, function( it ) {
			return !! fixedHere[ it.d.key ];
		} ).length;
		var bad = $.grep( needs, function( it ) {
			return 'bad' === it.d.mark;
		} ).length;
		var state = needs.length ? ( bad ? 'bad' : 'warn' ) : 'ok';
		var h = '<div class="ecpc-sum is-' + state + '" data-ecpc-ctx="' + esc( ctx ) + '">';
		h += '<span class="ecpc-sum-ic" aria-hidden="true">' + icon( needs.length ? 'bang' : 'check-circle' ) + '</span>';
		/* what was fixed here leads, then what could still be better */
		h += '<span class="ecpc-sum-words">';
		if ( fixed ) {
			h += '<span class="ecpc-fact is-ok">' + icon( 'check' ) + esc( fill( T.sum_fixed, [ fixed ] ) ) + '</span> ';
		}
		h += '<b>' + esc( needs.length ? fill( 1 === checked.length ? ( fixed && T.sum_one_still ? T.sum_one_still : T.sum_one ) : ( fixed && T.sum_still ? T.sum_still : T.sum_some ), [ needs.length, checked.length ] ) : fill( 1 === checked.length ? T.sum_all_one : T.sum_all, [ checked.length ] ) ) + '</b>';
		h += '</span>';
		if ( needs.length ) {
			h += '<span class="ecpc-sum-thumbs" role="group" aria-label="' + esc( T.sum_pick ) + '">';
			$.each( needs.slice( 0, 8 ), function( n, it ) {
				h += '<button type="button" class="ecpc-sum-pick is-' + esc( it.d.mark ) + ( it.on ? ' is-on' : '' ) + ( next && next === it ? ' is-next' : '' ) + ( fixedHere[ it.d.key ] ? ' is-fixed' : '' ) + '" data-ecpc-pick="' + esc( ctx ) + '" data-ecpc-i="' + esc( it.i ) + '" aria-pressed="' + ( it.on ? 'true' : 'false' ) + '" aria-label="' + esc( it.name + ': ' + issueTitles( it.d ) ) + '" title="' + esc( it.name + ': ' + issueTitles( it.d ) ) + '">';
				h += ( it.d.thumb ? '<img src="' + esc( it.d.thumb ) + '" alt="">' : icon( 'image' ) ) + '<i aria-hidden="true">!</i></button>';
			} );
			if ( needs.length > 8 ) {
				h += '<span class="ecpc-sum-more">+' + esc( needs.length - 8 ) + '</span>';
			}
			h += '</span>';
		}
		/* this product's photos in Diagnostics ( 6.0.8, Matt: the link showed every product's ) */
		var tab = cfg.tab;
		var c = contexts[ ctx ];
		var pid = c && c.productId ? parseInt( c.productId(), 10 ) : 0;
		if ( tab && pid > 0 ) {
			tab += ( -1 === tab.indexOf( '?' ) ? '?' : '&' ) + 'product=' + pid;
		}
		if ( tab ) {
			h += '<a class="ecpc-sum-link" href="' + esc( tab ) + '">' + esc( T.all_photos ) + '</a>';
		}
		return h + '</div>';
	}

	/* ---- what the buttons do ---- */
	function ctxOf( el ) {
		var $host = $( el ).closest( '[data-ecpc-ctx]' );
		return { $host: $host, ctx: contexts[ $host.attr( 'data-ecpc-ctx' ) ], d: byKey[ $host.attr( 'data-ecpc-key' ) ], main: '0' !== String( $host.attr( 'data-ecpc-main' ) ), gallery: galleryOf( $host.attr( 'data-ecpc-gallery' ) ) };
	}

	/* a mark or a picture in the line above the note: that photo's note ( its image set shown first ) */
	$( document ).on( 'click', '[data-ecpc-pick]', function( e ) {
		var ctx = contexts[ $( this ).attr( 'data-ecpc-pick' ) ];
		if ( ! ctx || ! ctx.pick ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		ctx.pick( this );
	} );

	$( document ).on( 'click', '[data-ecpc-act="keep"]', function() {
		var c = ctxOf( this );
		if ( c.d ) {
			kept[ c.d.key ] = true;
		}
		c.$host.remove();
		if ( c.ctx && c.ctx.unpick ) {
			c.ctx.unpick();
		}
		if ( c.ctx && c.ctx.redraw ) {
			c.ctx.redraw();
		}
	} );
	$( document ).on( 'click', '[data-ecpc-act="choose"]', function() {
		var c = ctxOf( this );
		if ( c.ctx && c.ctx.choose ) {
			c.ctx.choose( c.d );
		}
	} );
	/* Next in a fix's note: that photo's note ( its image set shown first ); a photo that needs a fit opens its crop choices at once */
	$( document ).on( 'click', '[data-ecpc-act="next"]', function() {
		var c = ctxOf( this );
		var name = c.$host.attr( 'data-ecpc-ctx' );
		var then = $( this ).attr( 'data-ecpc-then' );
		if ( ! c.ctx || ! c.ctx.pick ) {
			return;
		}
		if ( c.d ) {
			delete done[ c.d.key ];
		}
		c.ctx.pick( this );
		var $note = $( '.ecpc-note[data-ecpc-ctx="' + name + '"]' ).first();
		if ( 'fits' === then ) {
			$note.find( '[data-ecpc-act="fits"]' ).first().trigger( 'click' );
		} else {
			$note.find( '.ecv2-btn-primary' ).first().trigger( 'focus' );
		}
	} );
	$( document ).on( 'click', '[data-ecpc-act="fitted-ok"]', function() {
		var c = ctxOf( this );
		if ( c.d ) {
			delete done[ c.d.key ];
		}
		c.$host.remove();
		if ( c.ctx && c.ctx.unpick ) {
			c.ctx.unpick();
		}
		if ( c.ctx && c.ctx.redraw ) {
			c.ctx.redraw();
		}
	} );

	/* A note at work: its buttons off, a spinner before the words ( a copy can take a few seconds ), the button or fit pressed marked;
	   answers a function that puts the note back with a message ( a refusal, a failure ). */
	function busy( c, $pressed, words ) {
		var $all = c.$host.find( '[data-ecpc-act]' ).prop( 'disabled', true );
		var $text = c.$host.find( '.ecpc-note-text' );
		var before = $text.html();
		c.$host.attr( 'aria-busy', 'true' );
		$pressed.addClass( 'is-busy' ).closest( '.ecpc-fits' ).addClass( 'is-working' );
		$text.addClass( 'is-busy' ).html( '<span class="ecpc-spin" aria-hidden="true"></span>' + esc( words ) );
		return function( message ) {
			$all.prop( 'disabled', false );
			c.$host.removeAttr( 'aria-busy' );
			$pressed.removeClass( 'is-busy' ).closest( '.ecpc-fits' ).removeClass( 'is-working' );
			$text.removeClass( 'is-busy' );
			if ( undefined === message ) {
				$text.html( before );
			} else {
				$text.addClass( 'is-bad' ).text( message );
			}
		};
	}

	/* the photo in place: the screen swaps it ( its replace() ), the note says what it improved until Got it */
	function swapped( c, fresh, fix, gains ) {
		done[ fresh.key ] = { fix: fix, gains: gains || fresh.gains || [], was: c.d ? c.d.thumb : '', gallery: 'frame' === fix && !! ( c.d && c.d.problems && c.d.problems.gallery_shape ) };
		fixedHere[ fresh.key ] = true;
		if ( 'rebuild' === fix ) {
			/* the same photo, now with its copies: only its check changes */
			remember( fresh, c.main, c.gallery );
			if ( c.ctx.redraw ) {
				c.ctx.redraw();
			}
			return;
		}
		c.ctx.replace( c.d, fresh );
	}

	/* after a fix the screen's note comes into view and takes the focus, so the result is seen and read */
	function showNote( $where ) {
		var $note = $where.find( '.ecpc-note' ).first();
		if ( $note.length ) {
			$note[ 0 ].scrollIntoView( { block: 'nearest' } );
			$note.trigger( 'focus' );
		}
	}

	$( document ).on( 'click', '[data-ecpc-act="bigger"]', function() {
		var c = ctxOf( this );
		var fix = c.d ? $.grep( c.d.fixes || [], function( f ) { return 'bigger' === f.fix; } )[ 0 ] : null;
		if ( ! fix || ! c.ctx || ! c.ctx.replace ) {
			return;
		}
		var undo = busy( c, $( this ), T.checking );
		check( c.d.id, { main: c.main, gallery: c.gallery } ).done( function( fresh ) {
			var gains = fresh.width > 0 ? [ { kind: 'size', text: fill( T.gain_full, [ fresh.width.toLocaleString() + ' × ' + fresh.height.toLocaleString() ] ) } ] : [];
			swapped( c, $.extend( {}, fresh, { url: fix.url } ), 'bigger', gains );
		} ).fail( function( message ) {
			undo( message || T.failed );
		} );
	} );
	$( document ).on( 'click', '[data-ecpc-act="fits"]', function() {
		var c = ctxOf( this );
		var $btn = $( this );
		var $fits = c.$host.find( '.ecpc-fits' );
		if ( ! c.d || ! c.d.id ) {
			return;
		}
		if ( ! $fits.prop( 'hidden' ) && $fits.children().length ) {
			$fits.prop( 'hidden', true );
			$btn.attr( 'aria-expanded', 'false' );
			return;
		}
		var undo = busy( c, $btn, T.drawing );
		post( { 'do': 'fits', id: c.d.id, main: c.main ? '1' : '0', gallery: c.main ? 0 : c.gallery } ).done( function( r ) {
			if ( r && r.success && r.data.options && r.data.options.length ) {
				undo();
				$fits.html( fitsHtml( r.data.options ) ).prop( 'hidden', false );
				$btn.attr( 'aria-expanded', 'true' );
				$fits.find( '.ecpc-fit' ).first().trigger( 'focus' );
			} else {
				undo( r && r.data && r.data.message ? r.data.message : T.failed );
			}
		} ).fail( function() {
			undo( T.failed );
		} );
	} );
	$( document ).on( 'click', '[data-ecpc-act="fit"]', function() {
		var c = ctxOf( this );
		if ( ! c.d || ! c.ctx || ! c.ctx.replace ) {
			return;
		}
		var undo = busy( c, $( this ), T.fitting );
		post( { 'do': 'fit', id: c.d.id, fit: $( this ).attr( 'data-fit' ), main: c.main ? '1' : '0', gallery: c.main ? 0 : c.gallery } ).done( function( r ) {
			if ( r && r.success ) {
				swapped( c, remember( r.data, c.main, c.gallery ), 'frame' );
			} else {
				undo( r && r.data && r.data.message ? r.data.message : T.failed );
			}
		} ).fail( function() {
			undo( T.failed );
		} );
	} );
	/* a photo from another site or an old folder into the media library, a lighter copy of a very large file, the smaller copies */
	$( document ).on( 'click', '[data-ecpc-act="move_in"], [data-ecpc-act="web_copy"], [data-ecpc-act="rebuild"]', function() {
		var c = ctxOf( this );
		var act = $( this ).attr( 'data-ecpc-act' );
		if ( ! c.d || ! c.ctx || ( 'rebuild' !== act && ! c.ctx.replace ) ) {
			return;
		}
		var undo = busy( c, $( this ), T.doing && T.doing[ act ] ? T.doing[ act ] : T.fitting );
		post( {
			'do': act,
			id: c.d.id || 0,
			value: c.d.id ? '' : c.d.url,
			main: c.main ? '1' : '0',
			gallery: c.main ? 0 : c.gallery,
			product_id: c.ctx.productId ? c.ctx.productId() : 0,
			title: c.ctx.title ? c.ctx.title() : ''
		} ).done( function( r ) {
			if ( r && r.success ) {
				swapped( c, remember( r.data, c.main, c.gallery ), act );
			} else {
				undo( r && r.data && r.data.message ? r.data.message : T.failed );
			}
		} ).fail( function() {
			undo( T.failed );
		} );
	} );
	$( document ).on( 'click', '[data-ecpc-act="alt-name"]', function() {
		var c = ctxOf( this );
		var title = c.ctx && c.ctx.title ? String( c.ctx.title() || '' ) : '';
		var n = c.ctx && c.ctx.number ? c.ctx.number( c.d ) : 1;
		if ( '' !== title ) {
			c.$host.find( '.ecpc-alt-input' ).val( n > 1 ? ( T.alt_photo_n || '%1$s, photo %2$d' ).replace( '%1$s', title ).replace( '%2$d', n ) : title ).trigger( 'focus' );
		}
	} );
	$( document ).on( 'click', '[data-ecpc-act="alt-ai"]', function() {
		var c = ctxOf( this );
		var $btn = $( this );
		var $said = c.$host.find( '.ecpc-alt-said' );
		$btn.prop( 'disabled', true );
		$said.text( T.writing );
		post( {
			'do': 'alt_ai',
			id: c.d ? c.d.id : 0,
			product_id: c.ctx && c.ctx.productId ? c.ctx.productId() : 0,
			title: c.ctx && c.ctx.title ? c.ctx.title() : '',
			number: c.ctx && c.ctx.number ? c.ctx.number( c.d ) : 1
		} ).done( function( r ) {
			$btn.prop( 'disabled', false );
			if ( r && r.success ) {
				c.$host.find( '.ecpc-alt-input' ).val( r.data.alt ).trigger( 'focus' );
				$said.text( '' );
			} else {
				$said.text( r && r.data && r.data.message ? r.data.message : T.failed );
			}
		} ).fail( function() {
			$btn.prop( 'disabled', false );
			$said.text( T.failed );
		} );
	} );
	$( document ).on( 'click', '[data-ecpc-act="alt-save"]', function() {
		var c = ctxOf( this );
		var $btn = $( this );
		var $said = c.$host.find( '.ecpc-alt-said' );
		if ( ! c.d ) {
			return;
		}
		$btn.prop( 'disabled', true );
		post( { 'do': 'alt', id: c.d.id, alt: c.$host.find( '.ecpc-alt-input' ).val() } ).done( function( r ) {
			$btn.prop( 'disabled', false );
			if ( r && r.success ) {
				c.d.alt = r.data.alt;
				$said.text( T.alt_saved );
			} else {
				$said.text( r && r.data && r.data.message ? r.data.message : T.failed );
			}
		} ).fail( function() {
			$btn.prop( 'disabled', false );
			$said.text( T.failed );
		} );
	} );
	$( document ).on( 'keydown', '.ecpc-alt-input', function( e ) {
		if ( 'Enter' === e.key ) {
			e.preventDefault();
			$( this ).closest( '.ecpc-details' ).find( '[data-ecpc-act="alt-save"]' ).trigger( 'click' );
		}
	} );

	/* the photo a screen shows the note for, when the merchant hasn't picked one: the first that could be better and is in sight, else
	   the first photo ( its Photo details: alt text, where it shows ) */
	function firstNeeding( items ) {
		var found = null;
		var waiting = null;
		var first = null;
		$.each( items, function( i, it ) {
			if ( ! it.d || ! it.visible ) {
				return;
			}
			/* a fix's note first; then a photo not fixed on this page yet, so Got it moves on to the one still waiting */
			if ( ! found && done[ it.d.key ] ) {
				found = it;
			}
			if ( 'ok' !== it.d.mark && ! kept[ it.d.key ] ) {
				if ( ! waiting || ( fixedHere[ waiting.d.key ] && ! fixedHere[ it.d.key ] ) ) {
					waiting = it;
				}
			}
			if ( ! first ) {
				first = it;
			}
		} );
		return found || waiting || first;
	}

	function shownSig( items, sel ) {
		/* each photo's problems too: a gallery photo checked against a new main photo can keep its mark and change its problems */
		return $.map( items, function( it ) {
			return it.d ? it.d.key + it.d.mark + ( kept[ it.d.key ] ? 'k' : '' ) + ( done[ it.d.key ] ? 'f' : '' ) + ':' + $.map( it.d.issues || [], function( x ) {
				return x.code;
			} ).join( '.' ) : '-';
		} ).join( ',' ) + '|' + ( sel ? sel.i : '' );
	}

	/* ---- the product editor's photo slots ( the Free plan ) ---- */
	var editorState = {};
	var editorSelected = 0;
	var editorPicked = false;
	var editorOk = null;

	function editorSlots() {
		return $( '.ecdv2-media-slot:not(.is-locked)' ).map( function() {
			return parseInt( $( this ).attr( 'data-slot' ), 10 );
		} ).get();
	}

	function editorName( n, first ) {
		return n === first ? T.main_photo : fill( T.photo_n, [ n ] );
	}

	function editorItems() {
		var slots = editorSlots();
		var first = 0;
		$.each( slots, function( i, n ) {
			if ( ! first && editorState[ n ] ) {
				first = n;
			}
		} );
		var lead = first ? leadShape( editorState[ first ] ) : 0;
		return $.map( slots, function( n ) {
			return { i: n, d: editorState[ n ] || null, name: editorName( n, first ), main: n === first, gallery: n === first ? 0 : lead, visible: true };
		} );
	}

	/* the slots' checks on their way, the slots waiting for the main photo's, the main photo's shape each slot was checked against */
	var editorBusy = {};
	var editorLater = {};
	var editorGallery = {};

	function editorPaint() {
		var items = editorItems();
		var ok = null;
		if ( editorSelected && ( ! editorState[ editorSelected ] || ( ! editorPicked && ! done[ editorState[ editorSelected ].key ] && 'ok' === editorState[ editorSelected ].mark ) ) ) {
			editorSelected = 0;
		}
		if ( ! editorSelected ) {
			var auto = firstNeeding( items );
			editorSelected = auto ? auto.i : 0;
			editorPicked = false;
		}
		$.each( items, function( i, it ) {
			var $thumb = $( '#image' + it.i + '_preview' );
			var $slot = $thumb.closest( '.ecdv2-media-slot' );
			it.on = it.i === editorSelected;
			/* beside the slot's button, not in it: its text would not be in the button's name */
			$slot.children( '.ecpc-mark' ).remove();
			$slot.find( '.ecpc-details-link' ).remove();
			$slot.toggleClass( 'ecpc-is-on', it.on );
			if ( ! it.d ) {
				return;
			}
			$thumb.after( markHtml( it.d, { pick: 'editor', i: it.i, on: it.on, name: it.name } ) );
			ok = ( null === ok ? true : ok ) && 'ok' === it.d.mark;
		} );
		var sel = null;
		$.each( items, function( i, it ) {
			if ( it.on && it.d ) {
				sel = it;
			}
		} );
		var sig = shownSig( items, sel );
		var $host = $( '#ecpc_editor' );
		if ( $host.attr( 'data-ecpc-shown' ) !== sig ) {
			var next = sel && done[ sel.d.key ] ? nextNeeding( items, sel.d.key, 'editor' ) : null;
			$host.html( sumHtml( 'editor', items, next ) + ( sel ? noteHtml( sel.d, 'editor', { lead: items.length > 1 ? sel.name : '', main: sel.main, gallery: sel.gallery, next: next } ) + detailsHtml( sel.d, 'editor' ) : '' ) ).attr( 'data-ecpc-shown', sig );
		}
		editorOk = ok;
		if ( window.ecdv2 && 'function' === typeof window.ecdv2.paint_health ) {
			window.ecdv2.paint_health();
		}
	}

	function editorRun( n ) {
		var value = $.trim( String( $( '#image' + n ).val() || '' ) );
		if ( '' === value ) {
			editorState[ n ] = null;
			editorPaint();
			return;
		}
		var first = 0;
		$.each( editorSlots(), function( i, s ) {
			if ( ! first && '' !== $.trim( String( $( '#image' + s ).val() || '' ) ) ) {
				first = s;
			}
		} );
		/* the other photos are checked against the main photo's shape ( the product page shows them in its frame ), so they wait for it */
		var gallery = 0;
		if ( n !== first ) {
			if ( editorBusy[ first ] ) {
				editorLater[ n ] = true;
				return;
			}
			gallery = leadShape( editorState[ first ] );
		}
		editorBusy[ n ] = true;
		check( value, { slot: n, main: n === first, gallery: gallery } ).done( function( d ) {
			editorState[ n ] = d;
			editorGallery[ n ] = gallery;
		} ).fail( function() {
			editorState[ n ] = null;
		} ).always( function() {
			delete editorBusy[ n ];
			if ( n === first ) {
				var lead = leadShape( editorState[ n ] );
				$.each( editorSlots(), function( i, s ) {
					if ( s !== n && ( editorLater[ s ] || ( editorState[ s ] && editorGallery[ s ] !== lead ) ) ) {
						delete editorLater[ s ];
						editorRun( s );
					}
				} );
			}
			editorPaint();
		} );
	}

	function editorSlotOf( d ) {
		var found = 0;
		if ( d && editorSelected && editorState[ editorSelected ] && editorState[ editorSelected ].key === d.key ) {
			return editorSelected;
		}
		$.each( editorState, function( n, s ) {
			if ( ! found && s && d && s.key === d.key ) {
				found = parseInt( n, 10 );
			}
		} );
		return found;
	}

	function editor() {
		var $slots = $( '.ecdv2-media-slots' );
		if ( ! $slots.length ) {
			return;
		}
		$slots.after( '<div class="ecpc-editor" id="ecpc_editor"></div>' );
		contexts.editor = {
			choose: function( d ) {
				var n = editorSlotOf( d );
				if ( n && window.ecdv2 && window.ecdv2.media_pick ) {
					window.ecdv2.media_pick( 'image' + n, false, 'image' );
				}
			},
			replace: function( d, fresh ) {
				var n = editorSlotOf( d );
				if ( ! n ) {
					return;
				}
				editorState[ n ] = fresh;
				editorSelected = n;
				editorPicked = true;
				$( '#image' + n + '_preview' ).css( 'background-image', 'url(' + fresh.thumb + ')' );
				$( '#image' + n ).val( fresh.url ).trigger( 'change' );
				editorPaint();
				showNote( $( '#ecpc_editor' ) );
			},
			redraw: editorPaint,
			recheck: function() {
				$.each( editorSlots(), function( i, n ) {
					editorRun( n );
				} );
			},
			pick: function( el ) {
				editorSelected = parseInt( $( el ).attr( 'data-ecpc-i' ), 10 ) || 0;
				editorPicked = true;
				$( '#ecpc_editor' ).attr( 'data-ecpc-shown', '' );
				editorPaint();
				var $note = $( '#ecpc_editor .ecpc-note' ).first();
				( $note.length ? $note : $( '#ecpc_editor .ecpc-details' ).first().attr( 'open', true ).find( 'summary' ) ).trigger( 'focus' );
			},
			unpick: function() {
				editorSelected = 0;
				editorPicked = false;
			},
			title: function() {
				return $( '#title' ).val() || '';
			},
			productId: function() {
				return window.wpeasycart_ecdv2_view && window.wpeasycart_ecdv2_view.product_id ? parseInt( window.wpeasycart_ecdv2_view.product_id, 10 ) : 0;
			},
			number: function( d ) {
				return editorSlotOf( d ) || 1;
			}
		};
		$.each( editorSlots(), function( i, n ) {
			$( document ).on( 'change', '#image' + n, function() {
				editorRun( n );
			} );
			editorRun( n );
		} );
	}

	/* ---- WP EasyCart PRO's gallery in the editor: every tile's mark ( a button that shows its note ), the line above the note, the note
	   and details of the photo picked ( by default the first that could be better in sight ) ----
	   Its tiles carry data-attachment_id ( a media id, an address, image: + address, imageN, a video ). A video is left alone. Galleries
	   are the product's ( basic ) or, with photos per option, one per choice ( Default first ); WP EasyCart PRO shows one at a time and
	   saves the one its "Editing the gallery for" list names, so a fix in another image set shows that set first. Tiles come and go
	   ( sorting, adding ), so a MutationObserver marks them again. */
	var proSelEl = null;
	var proPicked = false;
	var proList = [];
	var proTimer = null;
	var proPaints = 0;
	var proSwitching = false;

	function proSource( $tile ) {
		var raw = String( $tile.attr( 'data-attachment_id' ) || '' );
		if ( /^\d+$/.test( raw ) && '-1' !== raw ) {
			return raw;
		}
		if ( 0 === raw.indexOf( 'image:' ) ) {
			return raw.substr( 6 );
		}
		if ( /^https?:\/\//i.test( raw ) ) {
			return raw;
		}
		/* image1 … image5: the product's own photo columns, shown from its address */
		if ( /^image[1-5]$/.test( raw ) ) {
			return String( $tile.find( 'img' ).first().attr( 'src' ) || '' );
		}
		return '';
	}

	function proOptionImages() {
		return $( '#use_optionitem_images_pro' ).is( ':checked' );
	}

	/* the galleries the store shows: the per-option ones while photos follow the options, else the product's own */
	function proGroups() {
		var on = proOptionImages();
		var $groups = $( '.ec_admin_product_details_media' );
		var $live = $groups.filter( function() {
			var g = String( $( this ).attr( 'data-optionitem-id' ) || '' );
			return on ? 'basic' !== g : 'basic' === g;
		} );
		return $live.length ? $live : $groups.first();
	}

	function proGroupName( gid ) {
		var name = $.trim( $( '#ec_optionitem_images_options option[value="' + gid + '"]' ).first().text() );
		if ( '' === name ) {
			name = $.trim( $( '.ec_admin_product_details_media[data-optionitem-id="' + gid + '"] .ecdv2-pro-set-chip' ).first().text() );
		}
		return name;
	}

	function proCollect() {
		var list = [];
		var $live = proGroups();
		var $main = $live.filter( '[data-optionitem-id="0"]' );
		if ( ! $main.length ) {
			$main = $live.first();
		}
		var mainTile = $main.find( '.ec_admin_product_image-sortable[data-attachment_id]' ).first()[ 0 ] || null;
		var mainItem = null;
		$live.each( function() {
			var $g = $( this );
			var gid = String( $g.attr( 'data-optionitem-id' ) || '' );
			var gname = 'basic' === gid ? '' : proGroupName( gid );
			var n = 0;
			$g.find( '.ec_admin_product_image-sortable[data-attachment_id]' ).each( function() {
				var src = proSource( $( this ) );
				n++;
				if ( '' === src ) {
					return;
				}
				var main = this === mainTile;
				var item = {
					i: list.length,
					el: this,
					src: src,
					main: main,
					group: gid,
					name: main ? T.main_photo : ( gname ? fill( T.set_photo, [ gname, n ] ) : fill( T.photo_n, [ n ] ) ),
					visible: $( this ).is( ':visible' )
				};
				if ( main ) {
					mainItem = item;
				}
				list.push( item );
			} );
		} );
		/* the product page keeps one frame, its main photo's, and shows every other photo in it, each choice's photos too */
		$.each( list, function( i, it ) {
			it.lead = it.main ? null : mainItem;
		} );
		return list;
	}

	function proPaintSoon() {
		window.clearTimeout( proTimer );
		proTimer = window.setTimeout( proPaint, 60 );
	}

	function proPaint() {
		proList = proCollect();
		var ok = null;
		var paint = ++proPaints;
		$.each( proList, function( i, it ) {
			it.el.ecpcIndex = i;
			it.el.ecpcPaint = paint;
		} );
		/* marks on tiles the store doesn't show now ( a gallery switched off ) go */
		$( '.ec_admin_product_image-sortable' ).each( function() {
			if ( this.ecpcPaint !== paint ) {
				$( this ).find( '.ecpc-mark' ).remove();
				$( this ).removeAttr( 'data-ecpc-sig' ).removeClass( 'ecpc-is-on' );
			}
		} );
		var picked = null;
		$.each( proList, function( i, it ) {
			var opts = { main: it.main };
			if ( it.el === proSelEl ) {
				picked = it;
			}
			/* the others are checked against the shape of the photo leading their gallery, once its check is in */
			if ( it.lead && ! it.main ) {
				if ( ! it.lead.d && checking( it.lead.src, { main: it.lead.main } ) ) {
					it.d = latest[ sourceKey( it.src, false ) ] || null;
					it.gallery = 0;
					return;
				}
				opts.gallery = leadShape( it.lead.d );
			}
			it.gallery = opts.gallery || 0;
			it.d = known( it.src, opts, proPaintSoon );
		} );
		var sel = picked && picked.d ? picked : null;
		/* a photo just put in place is checked on its way: its pick stays */
		if ( ! picked || picked.d ) {
			if ( sel && ! proPicked && ! done[ sel.d.key ] && ( 'ok' === sel.d.mark || kept[ sel.d.key ] ) ) {
				sel = null;
			}
			if ( ! sel ) {
				sel = firstNeeding( proList );
				proPicked = false;
			}
			proSelEl = sel ? sel.el : null;
		}
		$.each( proList, function( i, it ) {
			var $tile = $( it.el );
			it.on = it === sel;
			if ( ! it.d ) {
				return;
			}
			$tile.attr( 'data-ecpc-key', it.d.key );
			var sig = it.src + '|' + ( it.main ? 1 : 0 ) + '|' + it.d.mark + '|' + issueTitles( it.d ) + '|' + ( kept[ it.d.key ] ? 'k' : '' ) + '|' + ( it.on ? 1 : 0 ) + '|' + i;
			if ( $tile.attr( 'data-ecpc-sig' ) !== sig ) {
				$tile.find( '.ecpc-mark' ).remove();
				$tile.append( markHtml( it.d, { pick: 'pro', i: i, on: it.on, name: it.name } ) ).attr( 'data-ecpc-sig', sig ).toggleClass( 'ecpc-is-on', it.on );
			}
			ok = ( null === ok ? true : ok ) && 'ok' === it.d.mark;
		} );
		var $host = $( '#ecpc_pro' );
		if ( ! $host.length ) {
			var $after = $( '.ec_admin_product_details_optiontiem_images_group' ).last();
			if ( ! $after.length ) {
				$after = $( '.ec_admin_product_details_media' ).first();
			}
			if ( $after.length ) {
				$host = $( '<div class="ecpc-editor" id="ecpc_pro"></div>' ).insertAfter( $after );
			}
		}
		var sig = shownSig( proList, sel );
		if ( $host.attr( 'data-ecpc-shown' ) !== sig ) {
			var next = sel && done[ sel.d.key ] ? nextNeeding( proList, sel.d.key, 'pro' ) : null;
			$host.html( sumHtml( 'pro', proList, next ) + ( sel ? noteHtml( sel.d, 'pro', { lead: sel.name, main: sel.main, gallery: sel.gallery, next: next } ) + detailsHtml( sel.d, 'pro' ) : '' ) ).attr( 'data-ecpc-shown', sig );
		}
		editorOk = ok;
		if ( window.ecdv2 && 'function' === typeof window.ecdv2.paint_health ) {
			window.ecdv2.paint_health();
		}
	}

	/* WP EasyCart PRO saves the gallery its list names: a tile in another image set shows that set first */
	function proShowGroup( gid ) {
		var $sel = $( '#ec_optionitem_images_options' );
		if ( 'basic' === gid || ! proOptionImages() || ! $sel.length || String( $sel.val() ) === gid ) {
			return;
		}
		proSwitching = true;
		$sel.val( gid ).trigger( 'change' );
		proSwitching = false;
	}

	function proGallery() {
		if ( ! $( '.ec_admin_product_details_media' ).length ) {
			return false;
		}
		contexts.pro = {
			/* WP EasyCart PRO's gallery saves itself as its list changes, so a fix is saved at once */
			savesAtOnce: true,
			redraw: function() {
				$( '#ecpc_pro' ).attr( 'data-ecpc-shown', '' );
				proPaint();
			},
			pick: function( el ) {
				var $el = $( el );
				var it = proList[ parseInt( $el.attr( 'data-ecpc-i' ), 10 ) ];
				if ( ! it && $el.closest( '.ec_admin_product_image-sortable' ).length ) {
					it = proList[ $el.closest( '.ec_admin_product_image-sortable' )[ 0 ].ecpcIndex ];
				}
				if ( ! it ) {
					return;
				}
				proSelEl = it.el;
				proPicked = true;
				proShowGroup( it.group );
				contexts.pro.redraw();
				var $note = $( '#ecpc_pro .ecpc-note' ).first();
				if ( $note.length ) {
					$note[ 0 ].scrollIntoView( { block: 'nearest' } );
					$note.trigger( 'focus' );
				} else {
					$( '#ecpc_pro .ecpc-details' ).first().attr( 'open', true ).find( 'summary' ).trigger( 'focus' );
				}
			},
			unpick: function() {
				proSelEl = null;
				proPicked = false;
			},
			/* the picked tile takes the new photo ( a fitted copy, the full photo, a copy in the media library, a lighter copy ), then its
			   gallery's list is written and saved as WP EasyCart PRO's own sorting writes it */
			replace: function( d, fresh ) {
				var tile = proSelEl && document.body.contains( proSelEl ) && $( proSelEl ).attr( 'data-ecpc-key' ) === d.key ? proSelEl : $( '.ec_admin_product_image-sortable[data-ecpc-key="' + d.key + '"]' )[ 0 ];
				if ( ! tile ) {
					return;
				}
				var $tile = $( tile );
				var $gallery = $tile.closest( '.wpeasycart_admin_product_gallery' );
				var vals = [];
				proShowGroup( String( $tile.closest( '.ec_admin_product_details_media' ).attr( 'data-optionitem-id' ) || '' ) );
				$tile.attr( 'data-attachment_id', fresh.id ? String( fresh.id ) : 'image:' + fresh.url ).removeAttr( 'data-ecpc-sig' );
				$tile.find( '.ecpc-mark' ).remove();
				$tile.find( 'img' ).first().removeAttr( 'srcset' ).attr( 'src', fresh.thumb || fresh.url );
				$gallery.find( '.ec_admin_product_image-sortable' ).each( function() {
					var v = $( this ).attr( 'data-attachment_id' );
					if ( v && '-1' !== v ) {
						vals.push( v );
					}
				} );
				$( document.getElementById( $gallery.attr( 'data-hidden-input' ) || '' ) ).val( vals.join( ',' ) ).trigger( 'change' );
				proSelEl = tile;
				proPicked = true;
				contexts.pro.redraw();
				showNote( $( '#ecpc_pro' ) );
			},
			title: function() {
				return $( '#title' ).val() || '';
			},
			productId: function() {
				return window.wpeasycart_ecdv2_view && window.wpeasycart_ecdv2_view.product_id ? parseInt( window.wpeasycart_ecdv2_view.product_id, 10 ) : 0;
			},
			number: function( d ) {
				var n = 1;
				$.each( proList, function( i, it ) {
					if ( it.el === proSelEl && it.d && d && it.d.key === d.key ) {
						n = $( it.el ).index() + 1;
					}
				} );
				return n;
			}
		};
		proPaint();
		var target = document.getElementById( 'ecdv2_media_pro_wrap' ) || $( '.ec_admin_product_details_media' ).first().parent()[ 0 ];
		if ( target && window.MutationObserver ) {
			new window.MutationObserver( function( list ) {
				var mine = true;
				$.each( list, function( i, m ) {
					if ( ! $( m.target ).closest( '.ecpc-mark, #ecpc_pro' ).length ) {
						mine = false;
					}
				} );
				if ( ! mine ) {
					window.clearTimeout( proTimer );
					proTimer = window.setTimeout( proPaint, 150 );
				}
			} ).observe( target, { childList: true, subtree: true } );
		}
		/* another image set shown, photos per option switched on or off */
		$( document ).on( 'change', '#ec_optionitem_images_options, #use_optionitem_images_pro', function() {
			/* a set this script showed is drawn by its own pick, which keeps the focus on the note */
			if ( ! proSwitching ) {
				window.setTimeout( contexts.pro.redraw, 80 );
			}
		} );
		return true;
	}

	/* ---- Quick edit's main image ---- */
	function quickEdit() {
		if ( 'function' !== typeof window.ecpsv2_set_image || window.ecpsv2_set_image.ecpc ) {
			return;
		}
		var original = window.ecpsv2_set_image;
		var current = null;
		var seq = 0;
		function paint() {
			var $host = $( '#ecpc_quick' );
			if ( ! $host.length ) {
				$host = $( '<div class="ecpc-quick" id="ecpc_quick"></div>' ).insertAfter( $( '#ecpsv2_img_actions' ) );
			}
			$host.html( current ? noteHtml( current, 'quick' ) : '' );
			$( '#ecpsv2_img_name .ecpc-mark' ).remove();
			if ( current ) {
				$( '#ecpsv2_img_name' ).append( ' ' + markHtml( current ) );
			}
		}
		contexts.quick = {
			choose: function() {
				if ( 'function' === typeof window.ecpsv2_pick_image ) {
					window.ecpsv2_pick_image();
				}
			},
			replace: function( d, fresh ) {
				window.ecpsv2_set_image( fresh.url );
			},
			redraw: paint
		};
		window.ecpsv2_set_image = function( value ) {
			var out = original.apply( this, arguments );
			var mine = ++seq;
			current = null;
			paint();
			if ( value && '' !== $.trim( String( value ) ) ) {
				check( String( value ), { slot: 1, main: true } ).done( function( d ) {
					if ( mine === seq ) {
						current = d;
						paint();
					}
				} );
			}
			return out;
		};
		window.ecpsv2_set_image.ecpc = true;
	}

	/* ---- the products list: a click on a thumbnail opens the product's photos ---- */
	var panel = { product: 0, data: null, slots: [], dirty: false, opener: null };
	var panelDialog = null;

	function panelPaint() {
		var d = panel.data;
		var $body = $( '#ecpc_panel_body' );
		if ( ! d ) {
			return;
		}
		$( '#ecpc_panel_title' ).text( T.photos + ' · ' + d.title );
		$( '#ecpc_panel_sub' ).text( d.sku ? d.sku : '' );
		$( '#ecpc_panel_edit' ).attr( 'href', d.edit_url );
		var readOnly = '' !== d.locked || '' !== d.gallery;
		var h = '';
		if ( readOnly ) {
			h += '<p class="ecpc-panel-note">' + esc( d.locked || d.gallery ) + '</p>';
		}
		h += '<div class="ecpc-tiles" role="list">';
		var notes = '';
		$.each( panel.slots, function( i, s ) {
			h += '<div class="ecpc-tile' + ( s.check ? '' : ' is-empty' ) + '" role="listitem" data-ecpc-i="' + i + '">';
			if ( s.check ) {
				h += '<span class="ecpc-tile-photo"><img src="' + esc( s.check.thumb ) + '" alt="">' + markHtml( s.check ) + ( 0 === i ? '<i class="ecpc-tile-main">' + esc( T.main ) + '</i>' : '' ) + '</span>';
				if ( ! readOnly ) {
					h += '<span class="ecpc-tile-acts"><button type="button" class="ecpc-link" data-ecpc-panel="replace">' + esc( T.replace ) + '</button>';
					if ( i > 0 ) {
						h += '<button type="button" class="ecpc-link" data-ecpc-panel="main">' + esc( T.make_main ) + '</button>';
					}
					h += '<button type="button" class="ecpc-link is-danger" data-ecpc-panel="remove">' + esc( T.remove ) + '</button></span>';
				}
				notes += readOnly ? '' : noteHtml( s.check, 'panel', { lead: panel.slots.length > 1 ? ( 0 === i ? T.main : fill( T.photo_n, [ i + 1 ] ) ) : '', main: 0 === i } );
			} else if ( ! readOnly ) {
				h += '<button type="button" class="ecpc-tile-add" data-ecpc-panel="replace"><span aria-hidden="true">+</span>' + esc( T.add ) + '</button>';
			}
			h += '</div>';
		} );
		h += '</div>' + notes;
		var first = $.grep( panel.slots, function( s ) { return !! s.check; } )[ 0 ];
		if ( first && ! readOnly ) {
			h += detailsHtml( first.check, 'panel' );
		}
		$body.html( h );
		$( '#ecpc_panel_save' ).prop( 'disabled', ! panel.dirty || readOnly );
	}

	function panelIndexOf( d ) {
		var at = -1;
		$.each( panel.slots, function( i, s ) {
			if ( s.check && d && s.check.key === d.key ) {
				at = i;
			}
		} );
		return at;
	}

	function panelPick( i ) {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		var frame = window.wp.media( { title: T.select, button: { text: T.use }, multiple: false, library: { type: 'image' } } );
		frame.on( 'select', function() {
			var a = frame.state().get( 'selection' ).first().toJSON();
			panel.slots[ i ].value = a.url;
			panel.slots[ i ].check = null;
			panel.dirty = true;
			panelPaint();
			check( a.id, { main: 0 === i } ).done( function( d ) {
				panel.slots[ i ].check = $.extend( {}, d, { url: a.url } );
				panelPaint();
			} );
		} );
		frame.on( 'close', function() {
			if ( panelDialog && ! panelDialog.open && panelDialog.showModal ) {
				panelDialog.showModal();
			}
		} );
		/* the media window opens above the page; a modal dialog would stay on top of it */
		if ( panelDialog && panelDialog.open ) {
			panelDialog.close();
		}
		frame.open();
	}

	function panelOpen( productId, opener ) {
		panelDialog = document.getElementById( 'ecpc_panel' );
		if ( ! panelDialog ) {
			return;
		}
		panel = { product: productId, data: null, slots: [], dirty: false, opener: opener };
		$( '#ecpc_panel_body' ).html( '<p class="ecpc-panel-note">' + esc( T.checking ) + '</p>' );
		$( '#ecpc_panel_title' ).text( T.photos );
		if ( panelDialog.showModal ) {
			panelDialog.showModal();
		} else {
			panelDialog.setAttribute( 'open', '' );
		}
		post( { 'do': 'panel', product_id: productId } ).done( function( r ) {
			if ( ! r || ! r.success ) {
				$( '#ecpc_panel_body' ).html( '<p class="ecpc-panel-note is-bad">' + esc( r && r.data && r.data.message ? r.data.message : T.failed ) + '</p>' );
				return;
			}
			panelLoad( r.data );
		} );
	}

	function panelLoad( data ) {
		panel.data = data;
		panel.slots = $.map( data.slots, function( s, i ) {
			if ( s.check ) {
				remember( s.check, 0 === i );
			}
			return { value: s.value, check: s.check };
		} );
		panel.dirty = false;
		panelPaint();
	}

	function panelClose( force ) {
		if ( ! force && panel.dirty && ! window.confirm( T.unsaved ) ) {
			return;
		}
		if ( panelDialog && panelDialog.open ) {
			panelDialog.close();
		}
		if ( panel.opener ) {
			$( panel.opener ).trigger( 'focus' );
		}
		panel.dirty = false;
	}

	function list() {
		contexts.panel = {
			choose: function( d ) {
				var i = panelIndexOf( d );
				if ( i >= 0 ) {
					panelPick( i );
				}
			},
			replace: function( d, fresh ) {
				var i = panelIndexOf( d );
				if ( i < 0 ) {
					return;
				}
				panel.slots[ i ] = { value: fresh.url, check: fresh };
				panel.dirty = true;
				panelPaint();
				showNote( $( '#ecpc_panel_body' ) );
			},
			redraw: panelPaint,
			title: function() {
				return panel.data ? panel.data.title : '';
			},
			productId: function() {
				return panel.product;
			},
			number: function( d ) {
				return panelIndexOf( d ) + 1;
			}
		};
		/* WP EasyCart PRO's camera button opens its own window; a thumbnail without one opens the Photos panel */
		$( document ).on( 'click', '.ecv2-image-wrap[data-product-id]', function( e ) {
			var $wrap = $( this );
			if ( $wrap.find( '.ecv2-image-edit-trigger' ).length || $( e.target ).closest( 'button, a' ).length ) {
				return;
			}
			e.preventDefault();
			panelOpen( parseInt( $wrap.attr( 'data-product-id' ), 10 ), this );
		} );
		$( document ).on( 'keydown', '.ecv2-image-wrap[data-product-id][role="button"]', function( e ) {
			if ( 'Enter' === e.key || ' ' === e.key ) {
				e.preventDefault();
				$( this ).trigger( 'click' );
			}
		} );
		$( document ).on( 'click', '[data-ecpc-panel]', function() {
			var i = parseInt( $( this ).closest( '[data-ecpc-i]' ).attr( 'data-ecpc-i' ), 10 );
			var act = $( this ).attr( 'data-ecpc-panel' );
			if ( 'replace' === act ) {
				panelPick( i );
				return;
			}
			if ( 'remove' === act ) {
				panel.slots[ i ] = { value: '', check: null };
			}
			if ( 'main' === act ) {
				var moved = panel.slots.splice( i, 1 )[ 0 ];
				panel.slots.unshift( moved );
			}
			panel.dirty = true;
			panelPaint();
		} );
		$( document ).on( 'click', '#ecpc_panel [data-ecpc-close]', function() {
			panelClose( false );
		} );
		$( document ).on( 'click', '#ecpc_panel_save', function() {
			var $btn = $( this ).prop( 'disabled', true ).text( T.saving );
			post( { 'do': 'panel_save', product_id: panel.product, slots: $.map( panel.slots, function( s ) { return s.value || ''; } ) } ).done( function( r ) {
				$btn.text( T.save );
				if ( ! r || ! r.success ) {
					$btn.prop( 'disabled', false );
					$( '#ecpc_panel_body' ).prepend( '<p class="ecpc-panel-note is-bad">' + esc( r && r.data && r.data.message ? r.data.message : T.failed ) + '</p>' );
					return;
				}
				var $wrap = $( '.ecv2-image-wrap[data-product-id="' + panel.product + '"]' );
				$wrap.find( '.ecv2-product-thumb-placeholder' ).replaceWith( '<img class="ecv2-product-thumb" alt="">' );
				if ( r.data.thumb ) {
					$wrap.find( 'img.ecv2-product-thumb' ).attr( 'src', r.data.thumb );
				}
				$wrap.find( '.ecpc-dot' ).toggle( !! r.data.needs );
				panelLoad( r.data.panel );
				$( '#ecpc_panel_body' ).prepend( '<p class="ecpc-panel-note is-ok" role="status">' + esc( r.data.message ) + '</p>' );
			} ).fail( function() {
				$btn.prop( 'disabled', false ).text( T.save );
			} );
		} );
		var dlg = document.getElementById( 'ecpc_panel' );
		if ( dlg ) {
			dlg.addEventListener( 'cancel', function( e ) {
				e.preventDefault();
				panelClose( false );
			} );
			dlg.addEventListener( 'click', function( e ) {
				if ( e.target === dlg ) {
					panelClose( false );
				}
			} );
		}
	}

	/* a photo on another site that won't load: the photo icon, not a broken image ( error doesn't bubble: capture ) */
	document.addEventListener( 'error', function( e ) {
		var img = e.target;
		if ( img && 'IMG' === img.tagName && $( img ).closest( '.ecpc-note, .ecpc-sum' ).length ) {
			$( img ).replaceWith( '<span class="ecpc-noimg">' + icon( 'image' ) + '</span>' );
		}
	}, true );

	/* The store's photo sizes, measured once when they aren't known yet ( or after a theme change ): the product page opened out of
	   sight ( product-photo-measure-v2.js ), kept ( do=measure ), and every photo on the page checked again when the numbers moved. */
	function recheckAll() {
		cache = {};
		waiting = {};
		$.each( contexts, function( name, c ) {
			if ( c && c.recheck ) {
				c.recheck();
			} else if ( c && c.redraw ) {
				c.redraw();
			}
		} );
	}

	function measureSizes() {
		var m = cfg.measure || {};
		if ( '1' !== String( m.stale ) || ! window.wpecPhotoMeasure || ! window.Promise ) {
			return;
		}
		window.wpecPhotoMeasure.run( m ).then( function( found ) {
			var data = $.extend( { 'do': 'measure' }, found );
			post( data ).done( function( r ) {
				if ( r && r.success && r.data && r.data.changed ) {
					recheckAll();
				}
			} );
		} );
	}

	var api = {
		check: check,
		known: known,
		remember: remember,
		markHtml: markHtml,
		noteHtml: noteHtml,
		detailsHtml: detailsHtml,
		register: function( name, ctx ) {
			contexts[ name ] = ctx;
		},
		kept: function( key ) {
			return !! kept[ key ];
		},
		/* the editor's listing health: true when every photo fits, null before they are checked */
		editorState: function() {
			return editorOk;
		},
		recheckAll: recheckAll,
		cfg: cfg
	};
	window.wpecPhotoCheck = $.extend( window.wpecPhotoCheck || {}, api );

	$( function() {
		if ( 'edit' === cfg.screen ) {
			editor();
			proGallery();
			/* after the page's own requests ( the photos' checks go first ) */
			window.setTimeout( measureSizes, 1500 );
		}
		if ( 'list' === cfg.screen ) {
			list();
			quickEdit();
		}
	} );
}( jQuery ) );
