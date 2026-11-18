/**
 * 6.0.8: how wide this store really shows its product photos ( wp_easycart_product_photo_sizes ). Opens one of the store's product
 * pages, then its store page, out of sight in a frame as wide as a laptop screen ( as Cart fit does ), and reads how wide the theme
 * shows the product's main photo and a store card's photo: the photos WP EasyCart prints carry data-wpec-photo ( details | card ),
 * the Elementor widgets their own classes, and a store's copy of a template is found by the photo's file name.
 *
 * window.wpecPhotoMeasure.run( cfg ) answers a promise of { page, page_h, card, viewport, url, product_id, fail }: cfg is
 * wp_easycart_product_photo_sizes::config() ( url, stem, store, product_id, viewport ). fail = blocked ( the page won't open in a frame )
 * or none ( no product photo on it ). The page's own script posts the answer ( do=measure ).
 *
 * @since 6.0.8
 */
( function() {
	'use strict';

	/* how long a page may take to show its photo */
	var WAIT = 15000;

	function shown( el, win ) {
		var r = el.getBoundingClientRect();
		if ( r.width < 1 || r.height < 1 ) {
			return null;
		}
		var css = win.getComputedStyle ? win.getComputedStyle( el ) : null;
		if ( css && ( 'hidden' === css.visibility || 'none' === css.display ) ) {
			return null;
		}
		return r;
	}

	function each( list, fn ) {
		for ( var i = 0; i < list.length; i++ ) {
			fn( list[ i ] );
		}
	}

	/* the product page's main photo: the widest shown, as WP EasyCart prints it, else by its file name */
	function pagePhoto( doc, win, stem ) {
		var best = null;
		var take = function( img ) {
			var r = shown( img, win );
			if ( r && ( ! best || r.width > best.width ) ) {
				best = { width: r.width, height: r.height };
			}
		};
		each( doc.querySelectorAll( 'img[data-wpec-photo="details"], .wpec-gallery__img, .ec_details_main_image > img' ), take );
		if ( ! best && stem ) {
			each( doc.getElementsByTagName( 'img' ), function( img ) {
				var src = String( img.currentSrc || img.getAttribute( 'src' ) || '' ) + ' ' + String( img.getAttribute( 'srcset' ) || '' );
				if ( -1 !== src.indexOf( stem ) ) {
					take( img );
				}
			} );
		}
		/* a photo shown smaller than a store card's is a thumbnail or an icon, not the product page's photo */
		return best && best.width >= 100 ? best : null;
	}

	/* a store card's photo: the middle width of the first ones shown ( a card's hover photo left out ) */
	function cardPhoto( doc, win ) {
		var widths = [];
		each( doc.querySelectorAll( 'img[data-wpec-photo="card"], .wpec-card__image:not(.wpec-card__image--hover), [class*="ec_image_container"] > img' ), function( img ) {
			var r = widths.length < 9 ? shown( img, win ) : null;
			if ( r && r.width >= 40 ) {
				widths.push( r.width );
			}
		} );
		if ( ! widths.length ) {
			return 0;
		}
		widths.sort( function( a, b ) {
			return a - b;
		} );
		return widths[ Math.floor( widths.length / 2 ) ];
	}

	/* a page out of sight; read( doc, win ) answers what it found, or null to look again */
	function open( url, width, read ) {
		return new Promise( function( resolve ) {
			var frame = document.createElement( 'iframe' );
			var started = Date.now();
			var finished = false;
			frame.setAttribute( 'aria-hidden', 'true' );
			frame.setAttribute( 'tabindex', '-1' );
			frame.setAttribute( 'title', '' );
			frame.className = 'wpec-photo-measure-frame';
			frame.style.cssText = 'position:fixed;top:0;left:-30000px;width:' + width + 'px;height:900px;border:0;visibility:hidden;pointer-events:none;';
			frame.src = url;
			function done( answer ) {
				if ( finished ) {
					return;
				}
				finished = true;
				if ( frame.parentNode ) {
					frame.parentNode.removeChild( frame );
				}
				resolve( answer );
			}
			function look() {
				var doc = null;
				var win = null;
				var elapsed = Date.now() - started;
				try {
					doc = frame.contentDocument;
					win = frame.contentWindow;
				} catch ( e ) {
					done( { fail: 'blocked' } );
					return;
				}
				var ready = doc && doc.body && doc.location && 'about:blank' !== doc.location.href;
				if ( ! ready && elapsed > 6000 ) {
					done( { fail: 'blocked' } );
					return;
				}
				if ( ready ) {
					var found = read( doc, win );
					if ( found ) {
						found.viewport = doc.documentElement.clientWidth;
						done( found );
						return;
					}
					/* the page has loaded and shows no photo: give its scripts a moment, then stop */
					if ( 'complete' === doc.readyState && elapsed > 4000 ) {
						done( { fail: 'none' } );
						return;
					}
				}
				if ( elapsed > WAIT ) {
					done( { fail: ready ? 'none' : 'blocked' } );
					return;
				}
				setTimeout( look, 300 );
			}
			document.body.appendChild( frame );
			setTimeout( look, 300 );
		} );
	}

	function run( cfg ) {
		cfg = cfg || {};
		var width = parseInt( cfg.viewport, 10 ) || 1440;
		var out = { url: cfg.url || '', product_id: cfg.product_id || 0 };
		if ( ! cfg.url ) {
			out.fail = 'none';
			return Promise.resolve( out );
		}
		return open( cfg.url, width, function( doc, win ) {
			var photo = pagePhoto( doc, win, String( cfg.stem || '' ) );
			return photo ? { page: photo.width, page_h: photo.height } : null;
		} ).then( function( page ) {
			out.page = page.page || 0;
			out.page_h = page.page_h || 0;
			out.viewport = page.viewport || 0;
			if ( page.fail ) {
				out.fail = page.fail;
				return out;
			}
			if ( ! cfg.store ) {
				return out;
			}
			return open( cfg.store, width, function( doc, win ) {
				var card = cardPhoto( doc, win );
				return card ? { card: card } : null;
			} ).then( function( store ) {
				out.card = store.card || 0;
				return out;
			} );
		} );
	}

	window.wpecPhotoMeasure = { run: run };
}() );
