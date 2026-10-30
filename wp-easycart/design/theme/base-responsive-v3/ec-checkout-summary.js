/**
 * WP EasyCart: the checkout's order summary ( 6.0.6 ). Both checkouts load it ( the one-page checkout's summary column and the classic
 * checkout's details, shipping and payment steps, ec_checkout_summary.php ), in its own file so a store's copy of ec-store.js still gets it.
 *
 * - The summary beside the checkout stays in view while it fits the window ( moved from ec-checkout-onepage.js, which the classic
 *   checkout does not load ).
 * - The classic checkout ( Matt: on a phone the step's only Continue sat under the cart, the codes and the totals; research and D1–D8:
 *   https://claude.ai/artifact/KAHYLqtRzk9ZdWDZC11Ysy ): the summary's bar opens and closes it where the step shows one column, each code
 *   row opens its box ( and the summary opens by itself when a code says something is wrong ), "+ Add apartment, suite, etc." shows its
 *   field, and the first address heading follows "Ship to a different address". Everything is delegated: the cart can be drawn after
 *   the page loads ( cache prevention ).
 */

/*
 * 6.0.2: the order summary beside the checkout ( .ec_cart_right_v2 on the one-page checkout; 6.0.6 also .ec_checkout_summary on the
 * classic checkout's steps ).
 * An inline script in ec_checkout_v2.php used to push it down with padding on every scroll, with no limit: a summary taller
 * than the window made the page longer at each scroll, so it could be scrolled far past the checkout. The summary now stays
 * in view with position: sticky, which never changes the page's height and stops at the end of the checkout, and only while
 * it sits beside the checkout and fits in the window below any fixed header; otherwise it scrolls with the page. A theme's
 * copy of the template that still carries the old script has its padding cancelled on wide screens.
 */
var wpeasycart_onepage_summary = { frame: 0, styled: false, lists: null, observer: null, observed: [] };

function wpeasycart_onepage_summary_style() {
	if ( wpeasycart_onepage_summary.styled || ! document.head ) {
		return;
	}
	wpeasycart_onepage_summary.styled = true;
	var style = document.createElement( 'style' );
	style.id = 'wpeasycart-onepage-summary-css';
	style.appendChild( document.createTextNode(
		'@media only screen and ( min-width:990px ){ .ec_cart_right.ec_cart_right_v2{ padding-top:0 !important; } }' +
		'.ec_cart_right.ec_cart_right_sticky{ position:-webkit-sticky; position:sticky; }'
	) );
	document.head.appendChild( style );
}

/* How far down a fixed or sticky header ( and the admin bar ) reaches at the top of the window, plus a gap. */
function wpeasycart_onepage_summary_top( summary ) {
	var top = 0;
	var width = document.documentElement.clientWidth || window.innerWidth || 0;
	var limit = ( window.innerHeight || 0 ) * 0.4;
	if ( width && document.elementFromPoint && window.getComputedStyle ) {
		[ 0.15, 0.5, 0.85 ].forEach( function( share ) {
			var node = document.elementFromPoint( Math.round( width * share ), 1 );
			while ( node && 1 === node.nodeType && node !== document.body && node !== document.documentElement ) {
				if ( node === summary || summary.contains( node ) ) {
					break;
				}
				var position = window.getComputedStyle( node ).position;
				if ( 'fixed' === position || 'sticky' === position ) {
					var rect = node.getBoundingClientRect();
					if ( rect.top <= 1 && rect.bottom > top && rect.bottom <= limit ) {
						top = rect.bottom;
					}
					break;
				}
				node = node.parentNode;
			}
		} );
	}
	return Math.round( top ) + 20;
}

/* Every summary on the page ( live lists: the checkout is drawn after the page loads ). */
function wpeasycart_onepage_summary_list() {
	if ( ! wpeasycart_onepage_summary.lists ) {
		wpeasycart_onepage_summary.lists = [ document.getElementsByClassName( 'ec_cart_right_v2' ), document.getElementsByClassName( 'ec_checkout_summary' ) ];
	}
	var all = [];
	wpeasycart_onepage_summary.lists.forEach( function( list ) {
		for ( var i = 0; i < list.length; i++ ) {
			if ( -1 === all.indexOf( list[ i ] ) ) {
				all.push( list[ i ] );
			}
		}
	} );
	return all;
}

function wpeasycart_onepage_summary_layout() {
	var list = wpeasycart_onepage_summary_list();
	if ( ! list.length ) {
		return;
	}
	wpeasycart_onepage_summary_style();
	var watch = [];
	for ( var i = 0; i < list.length; i++ ) {
		var summary = list[ i ];
		var left = summary.parentNode ? summary.parentNode.querySelector( '.ec_cart_left' ) : null;
		var sticky = false;
		var top = 0;
		if ( left && null !== summary.offsetParent ) {
			var a = left.getBoundingClientRect();
			var b = summary.getBoundingClientRect();
			/* Beside the checkout ( two columns, either side ), not below or above it ( one column on phones and narrow screens ). */
			if ( a.width > 0 && b.width > 0 && ( b.left >= a.right - 2 || b.right <= a.left + 2 ) ) {
				top = wpeasycart_onepage_summary_top( summary );
				sticky = ( summary.offsetHeight + top + 16 <= ( window.innerHeight || document.documentElement.clientHeight || 0 ) );
			}
		}
		if ( sticky ) {
			summary.classList.add( 'ec_cart_right_sticky' );
			summary.style.top = top + 'px';
		} else if ( summary.classList.contains( 'ec_cart_right_sticky' ) ) {
			summary.classList.remove( 'ec_cart_right_sticky' );
			summary.style.top = '';
		}
		watch.push( summary );
		if ( left ) {
			watch.push( left );
		}
	}
	/* Heights change without a scroll ( a coupon, the totals, a section drawn again ): look again when they do. */
	var changed = ( watch.length !== wpeasycart_onepage_summary.observed.length ) || watch.some( function( node, n ) {
		return node !== wpeasycart_onepage_summary.observed[ n ];
	} );
	if ( window.ResizeObserver && changed ) {
		if ( ! wpeasycart_onepage_summary.observer ) {
			wpeasycart_onepage_summary.observer = new window.ResizeObserver( wpeasycart_onepage_summary_queue );
		}
		wpeasycart_onepage_summary.observer.disconnect();
		watch.forEach( function( node ) {
			wpeasycart_onepage_summary.observer.observe( node );
		} );
		wpeasycart_onepage_summary.observed = watch;
	}
}

function wpeasycart_onepage_summary_queue() {
	if ( wpeasycart_onepage_summary.frame ) {
		return;
	}
	var later = window.requestAnimationFrame || function( callback ) {
		return window.setTimeout( callback, 16 );
	};
	wpeasycart_onepage_summary.frame = later( function() {
		wpeasycart_onepage_summary.frame = 0;
		wpeasycart_onepage_summary_layout();
	} );
}

/*
 * 6.0.6: the classic checkout's summary ( ec_checkout_summary.php ) and its details step ( ec_checkout_details.php ).
 */
var wpeasycart_checkout_summary = { observer: null, watched: null };

/* Open or close the summary ( the bar shows where the step shows one column; beside the form the summary is always open ). */
function wpeasycart_checkout_summary_open( summary, open ) {
	if ( ! summary ) {
		return;
	}
	summary.classList.toggle( 'is-open', !! open );
	var bar = summary.querySelector( '.ec_checkout_summary_bar' );
	if ( bar ) {
		bar.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
	}
	wpeasycart_onepage_summary_queue();
}

/* Open or close a code row ( the coupon, the Offers code box, the gift card ). */
function wpeasycart_checkout_code_open( row, open, focus ) {
	if ( ! row ) {
		return;
	}
	row.classList.toggle( 'is-open', !! open );
	var toggle = row.querySelector( '.ec_checkout_code_toggle' );
	if ( toggle ) {
		toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
	}
	if ( open && focus ) {
		var field = row.querySelector( '.ec_checkout_code_body input[type="text"], .ec_checkout_code_body input:not([type])' );
		if ( field && field.focus ) {
			field.focus();
		}
	}
	wpeasycart_onepage_summary_queue();
}

/* The bar's total follows the summary's grand total ( a coupon, a gift card, a shipping method change it ). */
function wpeasycart_checkout_summary_total() {
	var bar = document.getElementById( 'ec_checkout_summary_total' );
	var total = document.querySelector( '.ec_checkout_summary #ec_cart_total' );
	if ( bar && total ) {
		var text = ( total.textContent || '' ).replace( /\s+/g, ' ' ).trim();
		if ( text && bar.textContent !== text ) {
			bar.textContent = text;
		}
	}
}

/* A code that says something is wrong opens its row and the summary, so the message is seen ( D2 ). */
function wpeasycart_checkout_summary_notices() {
	var summary = document.querySelector( '.ec_checkout_summary' );
	if ( ! summary ) {
		return;
	}
	var notes = summary.querySelectorAll( '.ec_checkout_code .ec_cart_error_message' );
	for ( var i = 0; i < notes.length; i++ ) {
		var note = notes[ i ];
		/* Its own display ( a closed summary or row hides it from view, which is what this undoes ). */
		var look = window.getComputedStyle ? window.getComputedStyle( note ) : { display: note.style.display, visibility: '' };
		var shown = 'none' !== look.display && 'hidden' !== look.visibility && '' !== ( note.textContent || '' ).trim();
		if ( shown && ! note.getAttribute( 'data-wpec-seen' ) ) {
			note.setAttribute( 'data-wpec-seen', '1' );
			var row = note.closest ? note.closest( '.ec_checkout_code' ) : null;
			if ( row && ! row.classList.contains( 'is-open' ) ) {
				wpeasycart_checkout_code_open( row, true, false );
			}
			if ( ! summary.classList.contains( 'is-open' ) ) {
				wpeasycart_checkout_summary_open( summary, true );
			}
		} else if ( ! shown && note.getAttribute( 'data-wpec-seen' ) ) {
			note.removeAttribute( 'data-wpec-seen' );
		}
	}
}

/* Watch the summary on the page ( drawn again by the dynamic cart: look for a new one each time ). */
function wpeasycart_checkout_summary_watch() {
	var summary = document.querySelector( '.ec_checkout_summary' );
	if ( ! summary || summary === wpeasycart_checkout_summary.watched || ! window.MutationObserver ) {
		return;
	}
	if ( wpeasycart_checkout_summary.observer ) {
		wpeasycart_checkout_summary.observer.disconnect();
	}
	wpeasycart_checkout_summary.watched = summary;
	wpeasycart_checkout_summary.observer = new window.MutationObserver( function() {
		wpeasycart_checkout_summary_total();
		wpeasycart_checkout_summary_notices();
	} );
	wpeasycart_checkout_summary.observer.observe( summary, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: [ 'style', 'class' ] } );
}

/* The payment step prints its payment choices only for an order that costs something ( data-wpec-paid ): a code applied there that takes
   the total to nothing, or a code taken off a free order, draws the step again ( the one-page checkout does the same in ec_update_cart() ). */
function wpeasycart_checkout_payment_total( response ) {
	var step = document.querySelector( '.ec_checkout_step_payment[data-wpec-paid]' );
	if ( ! step || ! response || ! response.order_totals || undefined === response.order_totals.grand_total_amt ) {
		return;
	}
	var paid = Number( response.order_totals.grand_total_amt ) > 0;
	if ( paid !== ( '1' === step.getAttribute( 'data-wpec-paid' ) ) ) {
		step.setAttribute( 'data-wpec-paid', paid ? '1' : '0' );
		if ( 'function' === typeof window.ec_reload_cart ) {
			window.ec_reload_cart();
		} else {
			window.location.reload();
		}
	}
}

/* "Ship to a different address": the first heading names the billing address alone once the box is ticked ( D8 ). */
function wpeasycart_checkout_address_title( box ) {
	var title = document.getElementById( 'ec_checkout_billing_title' );
	if ( ! title || ! box ) {
		return;
	}
	var text = title.getAttribute( box.checked ? 'data-title-billing' : 'data-title-both' );
	if ( text && title.textContent !== text ) {
		title.textContent = text;
	}
}

( function() {
	window.addEventListener( 'scroll', wpeasycart_onepage_summary_queue, { passive: true } );
	window.addEventListener( 'resize', wpeasycart_onepage_summary_queue );
	window.addEventListener( 'load', wpeasycart_onepage_summary_queue );

	function ready() {
		wpeasycart_onepage_summary_queue();
		wpeasycart_checkout_summary_watch();
		wpeasycart_checkout_summary_total();
		wpeasycart_checkout_summary_notices();
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', ready );
	} else {
		ready();
	}
	if ( window.jQuery ) {
		window.jQuery( document ).on( 'wpeasycart_cart_updated', function( event, response ) {
			wpeasycart_checkout_payment_total( response );
			wpeasycart_onepage_summary_queue();
			window.setTimeout( function() {
				wpeasycart_checkout_summary_watch();
				wpeasycart_checkout_summary_total();
				wpeasycart_checkout_summary_notices();
			}, 0 );
		} );
		/* The dynamic cart draws the step after the page loads. */
		window.jQuery( document ).ajaxComplete( function() {
			window.setTimeout( function() {
				wpeasycart_onepage_summary_queue();
				wpeasycart_checkout_summary_watch();
				wpeasycart_checkout_summary_total();
				wpeasycart_checkout_summary_notices();
			}, 0 );
		} );
	}

	document.addEventListener( 'click', function( event ) {
		var target = event.target;
		if ( ! target || ! target.closest ) {
			return;
		}
		var bar = target.closest( '.ec_checkout_summary_bar' );
		if ( bar ) {
			event.preventDefault();
			var summary = bar.closest( '.ec_checkout_summary' );
			wpeasycart_checkout_summary_open( summary, ! summary.classList.contains( 'is-open' ) );
			return;
		}
		var toggle = target.closest( '.ec_checkout_code_toggle' );
		if ( toggle ) {
			event.preventDefault();
			var row = toggle.closest( '.ec_checkout_code' );
			wpeasycart_checkout_code_open( row, ! row.classList.contains( 'is-open' ), true );
			return;
		}
		var add = target.closest( '.ec_checkout_add_field' );
		if ( add ) {
			event.preventDefault();
			var field_row = document.getElementById( add.getAttribute( 'aria-controls' ) || '' );
			if ( field_row ) {
				field_row.hidden = false;
				field_row.classList.remove( 'ec_checkout_fold' );
				var input = field_row.querySelector( 'input, select, textarea' );
				var link_row = add.closest( '.ec_checkout_add_row' );
				if ( link_row && link_row.parentNode ) {
					link_row.parentNode.removeChild( link_row );
				}
				if ( input && input.focus ) {
					input.focus();
				}
			}
		}
	} );

	document.addEventListener( 'change', function( event ) {
		if ( event.target && 'ec_shipping_selector' === event.target.id ) {
			wpeasycart_checkout_address_title( event.target );
		}
	} );
} )();
