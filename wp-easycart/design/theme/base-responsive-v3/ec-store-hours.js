/*
 * WP EasyCart 6.0.7: store hours and the restaurant's closed notices that follow the clock on a cached page.
 *
 * [ec_store_hours] ( data-wpec-hours ) and the restaurant notices on the store page and a restaurant item's page
 * ( data-wpec-restaurant ) carry the next weeks of the schedule ( wp_easycart_store_hours::calendar() ) and their words. A page cache
 * kept the line of the moment the page was cached ( "Open now" after closing, a closed notice while open ), so this works the line out
 * again from the visitor's clock in the store's time zone, on load and every minute ( 6.0.8: the weeks start with yesterday, whose
 * hours may run past midnight ). The server's own answer stays for a page drawn
 * now and for a browser without scripts; a page older than the weeks it carries is left as it is.
 */
( function () {
	'use strict';

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	/* The store's date ( Y-m-d ) and minute of the day now. */
	function now( cal ) {
		var p = {};
		try {
			new Intl.DateTimeFormat( 'en-CA', { timeZone: cal.tz, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' } ).formatToParts( new Date() ).forEach( function ( x ) {
				p[ x.type ] = x.value;
			} );
		} catch ( e ) {
			p = {};
		}
		if ( ! p.year || ! p.hour ) {
			/* A zone the browser does not know ( an offset such as +05:30 on an older browser ): the offset the page was drawn with. */
			var d = new Date( Date.now() + ( parseInt( cal.off, 10 ) || 0 ) * 60000 );
			p = { year: String( d.getUTCFullYear() ), month: pad( d.getUTCMonth() + 1 ), day: pad( d.getUTCDate() ), hour: String( d.getUTCHours() ), minute: String( d.getUTCMinutes() ) };
		}
		return {
			date: p.year + '-' + p.month + '-' + p.day,
			minute: ( parseInt( p.hour, 10 ) % 24 ) * 60 + parseInt( p.minute, 10 )
		};
	}

	/* Open now ( until ), or when it next opens; null when the page's weeks no longer reach today. As wp_easycart_store_hours::status(). */
	function status( cal, at ) {
		var i;
		var idx = -1;
		var day;
		for ( i = 0; i < cal.days.length; i++ ) {
			if ( cal.days[ i ].d === at.date ) {
				idx = i;
				break;
			}
		}
		if ( -1 === idx ) {
			return null;
		}
		/* 6.0.8: yesterday's hours that run past midnight ( c past 1440: 17:00 – 02:00 ) are open into today. */
		day = idx > 0 ? cal.days[ idx - 1 ] : null;
		if ( day && null !== day.o && null !== day.c && day.c > 1440 && at.minute + 1440 < day.c ) {
			return { open: true, until: day.ct, idx: idx };
		}
		for ( i = idx; i < cal.days.length && i < idx + 14; i++ ) {
			day = cal.days[ i ];
			if ( null === day.o || null === day.c || ( i === idx && at.minute >= day.c ) ) {
				continue;
			}
			if ( i === idx && at.minute >= day.o ) {
				return { open: true, until: day.ct, idx: idx };
			}
			return { open: false, next: day, gap: i - idx, idx: idx };
		}
		return { open: false, next: null, idx: idx };
	}

	/* "today at 5:00 am", "tomorrow at …", "Tuesday at …", a date a week or more ahead ( wp_easycart_pickup::when_text() ). */
	function when( cal, s ) {
		var t = cal.t;
		var words = 0 === s.gap ? t.today : ( 1 === s.gap ? t.tomorrow : t.day );
		return String( words ).replace( '[time]', s.next.ot ).replace( '[day]', s.gap < 7 ? s.next.n : s.next.l );
	}

	function read( el, attr ) {
		try {
			var cal = JSON.parse( el.getAttribute( attr ) );
			return ( cal && cal.days && cal.days.length && cal.t ) ? cal : null;
		} catch ( e ) {
			return null;
		}
	}

	function hours( el ) {
		var cal = read( el, 'data-wpec-hours' );
		var at;
		var s;
		var i;
		if ( ! cal ) {
			return;
		}
		at = now( cal );
		s = status( cal, at );
		if ( ! s ) {
			return;
		}
		var line = el.querySelector( '.wpec-store-hours__now' );
		if ( line ) {
			line.textContent = s.open ? String( cal.t.open ).replace( '%s', s.until ) : ( s.next ? String( cal.t.next ).replace( '%s', when( cal, s ) ) : cal.t.closed );
		}
		var w = String( cal.days[ s.idx ].w );
		var rows = el.querySelectorAll( '.wpec-store-hours__day[data-w]' );
		for ( i = 0; i < rows.length; i++ ) {
			var today = w === rows[ i ].getAttribute( 'data-w' );
			rows[ i ].classList.toggle( 'is-today', today );
			if ( today ) {
				rows[ i ].setAttribute( 'aria-current', 'date' );
			} else {
				rows[ i ].removeAttribute( 'aria-current' );
			}
		}
		var list = el.querySelector( '.wpec-store-hours__holidays' );
		if ( list ) {
			var items = list.querySelectorAll( 'li[data-date]' );
			var left = 0;
			for ( i = 0; i < items.length; i++ ) {
				items[ i ].hidden = items[ i ].getAttribute( 'data-date' ) < at.date;
				left += items[ i ].hidden ? 0 : 1;
			}
			list.hidden = 0 === left;
		}
	}

	function restaurant( el ) {
		var cal = read( el, 'data-wpec-restaurant' );
		var s;
		if ( ! cal ) {
			return;
		}
		/* 6.0.8 ( the restaurant orders plan's 3a ): paused, the words the page was drawn with until the pause ends ( UTC seconds );
		   after it the schedule decides again. */
		if ( cal.paused && cal.pt && Date.now() < cal.paused * 1000 ) {
			el.textContent = cal.pt;
			el.hidden = false;
			return;
		}
		s = status( cal, now( cal ) );
		if ( ! s ) {
			return;
		}
		if ( s.open || ! s.next ) {
			/* Open now, or no opening in the next two weeks: the server prints no notice then either. */
			el.hidden = true;
			return;
		}
		var words = 'product' === cal.mode ? cal.t.opens : cal.t.closed_opens;
		el.textContent = String( words ).replace( '[when]', when( cal, s ) ) + ( cal.t.ahead ? ' ' + cal.t.ahead : '' );
		el.hidden = false;
	}

	function run() {
		var i;
		var els = document.querySelectorAll( '[data-wpec-hours]' );
		for ( i = 0; i < els.length; i++ ) {
			hours( els[ i ] );
		}
		els = document.querySelectorAll( '[data-wpec-restaurant]' );
		for ( i = 0; i < els.length; i++ ) {
			restaurant( els[ i ] );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', run );
	} else {
		run();
	}
	window.addEventListener( 'pageshow', run );
	window.setInterval( run, 60000 );
	window.wpeasycart_store_hours = { run: run, status: status, now: now };
}() );
