/* WP EasyCart 6.0.7 — Settings › AI assistants: the Copy buttons, the assistants' tabs, the client form and Remove. */
( function () {
	var words = window.wpecAiAssistants || { copied: 'Copied', copy: 'Copy', remove: 'Remove it? Its sign-ins end too.', yes: 'Remove', no: 'Keep it' };
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target && e.target.closest ? e.target.closest( '[data-ecai-copy]' ) : null;
		if ( ! btn ) {
			return;
		}
		var box = document.getElementById( btn.getAttribute( 'data-ecai-copy' ) );
		if ( ! box ) {
			return;
		}
		var done = function () {
			btn.textContent = words.copied;
			setTimeout( function () {
				btn.textContent = words.copy;
			}, 1600 );
		};
		var fallback = function () {
			box.focus();
			box.select();
			try {
				document.execCommand( 'copy' );
				done();
			} catch ( err ) {}
		};
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( box.value ).then( done, fallback );
		} else {
			fallback();
		}
	} );
	document.addEventListener( 'focusin', function ( e ) {
		if ( e.target && e.target.closest && e.target.closest( '.ecai-copy' ) && e.target.select ) {
			e.target.select();
		}
	} );

	/* 6.0.7: one assistant's steps at a time ( the ARIA tabs pattern ); without the script every panel shows. */
	var tabsOf = function ( wrap ) {
		return Array.prototype.slice.call( wrap.querySelectorAll( '[role="tab"]' ) );
	};
	var show = function ( tab, focus ) {
		var wrap = tab.closest( '[data-ecai-tabs]' );
		if ( ! wrap ) {
			return;
		}
		tabsOf( wrap ).forEach( function ( t ) {
			var on    = t === tab;
			var panel = document.getElementById( t.getAttribute( 'aria-controls' ) );
			t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			t.setAttribute( 'tabindex', on ? '0' : '-1' );
			if ( panel ) {
				panel.hidden = ! on;
			}
		} );
		if ( focus ) {
			tab.focus();
		}
	};
	var start = function () {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-ecai-tabs]' ), function ( wrap ) {
			if ( wrap.getAttribute( 'data-ecai-ready' ) ) {
				return;
			}
			wrap.setAttribute( 'data-ecai-ready', '1' );
			var tabs = tabsOf( wrap );
			var on   = tabs.filter( function ( t ) {
				return 'true' === t.getAttribute( 'aria-selected' );
			} )[0] || tabs[0];
			if ( on ) {
				show( on, false );
			}
		} );
	};
	document.addEventListener( 'click', function ( e ) {
		var tab = e.target && e.target.closest ? e.target.closest( '[data-ecai-tabs] [role="tab"]' ) : null;
		if ( tab ) {
			show( tab, false );
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		var tab = e.target && e.target.closest ? e.target.closest( '[data-ecai-tabs] [role="tab"]' ) : null;
		if ( ! tab ) {
			return;
		}
		var tabs = tabsOf( tab.closest( '[data-ecai-tabs]' ) );
		var at   = tabs.indexOf( tab );
		var to   = -1;
		if ( 'ArrowRight' === e.key ) {
			to = ( at + 1 ) % tabs.length;
		} else if ( 'ArrowLeft' === e.key ) {
			to = ( at - 1 + tabs.length ) % tabs.length;
		} else if ( 'Home' === e.key ) {
			to = 0;
		} else if ( 'End' === e.key ) {
			to = tabs.length - 1;
		}
		if ( to > -1 ) {
			e.preventDefault();
			show( tabs[ to ], true );
		}
	} );

	/* The client form: an app chosen from the list fills in its name and redirect address; Another app clears them. */
	document.addEventListener( 'change', function ( e ) {
		var pick = e.target && e.target.matches && e.target.matches( '[data-ecai-client-for]' ) ? e.target : null;
		if ( ! pick ) {
			return;
		}
		var form     = pick.closest( 'form' );
		var opt      = pick.options[ pick.selectedIndex ];
		var name     = form.querySelector( '#ecai_client_name' );
		var redirect = form.querySelector( '#ecai_client_redirect' );
		var known    = Array.prototype.map.call( pick.options, function ( o ) {
			return o.getAttribute( 'data-redirect' ) || '';
		} );
		var names    = Array.prototype.map.call( pick.options, function ( o ) {
			return o.textContent;
		} );
		var url      = opt.getAttribute( 'data-redirect' ) || '';
		if ( url ) {
			redirect.value = url;
			name.value     = opt.textContent;
		} else {
			if ( known.indexOf( redirect.value ) > -1 ) {
				redirect.value = '';
			}
			if ( names.indexOf( name.value ) > -1 ) {
				name.value = '';
			}
			name.focus();
		}
	} );

	/* Remove asks first, in the row. */
	document.addEventListener( 'click', function ( e ) {
		var link = e.target && e.target.closest ? e.target.closest( 'a.ecai-remove' ) : null;
		if ( ! link ) {
			return;
		}
		e.preventDefault();
		var cell = link.parentNode;
		var ask  = document.createElement( 'span' );
		ask.className = 'ecai-ask';
		ask.setAttribute( 'role', 'group' );
		var text = document.createElement( 'span' );
		text.className   = 'ecai-ask-text';
		text.textContent = words.remove;
		var yes = document.createElement( 'a' );
		yes.className   = 'ecst-link ecai-ask-yes';
		yes.href        = link.href;
		yes.textContent = words.yes;
		var no = document.createElement( 'button' );
		no.type        = 'button';
		no.className   = 'button-link ecai-ask-no';
		no.textContent = words.no;
		no.addEventListener( 'click', function () {
			cell.removeChild( ask );
			link.hidden = false;
			link.focus();
		} );
		ask.appendChild( text );
		ask.appendChild( document.createTextNode( ' ' ) );
		ask.appendChild( yes );
		ask.appendChild( document.createTextNode( ' ' ) );
		ask.appendChild( no );
		link.hidden = true;
		cell.appendChild( ask );
		yes.focus();
	} );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
	document.addEventListener( 'ecst:rows', start );
} )();
