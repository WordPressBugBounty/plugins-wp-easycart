/**
 * WP EasyCart: My Account › Payment methods ( 6.0.6 ).
 *
 * The list is drawn by ec_account_payment_methods_list.php ( [data-wpec-pm] ): each card's Use for subscriptions and Remove open a
 * panel in the card, Add a card opens the card form ( a Stripe card field made the first time it opens ), and every change posts
 * to ec_ajax_account_payment_methods, which answers with the list drawn again ( put in place here, its result line focused ).
 * A new card is checked by Stripe first: the store starts a SetupIntent ( do=setup, so checkout protection can hold it back ),
 * Stripe.js confirms it ( 3-D Secure when the bank asks ), then do=add saves it for the subscriptions chosen.
 * The account page can be drawn by AJAX and the Elementor editor redraws widgets, so every control uses delegated events.
 */
( function( $, window, document ) {
	'use strict';

	if ( ! $ ) {
		return;
	}

	var ACTION = 'ec_ajax_account_payment_methods';

	function root( el ) {
		return $( el ).closest( '[data-wpec-pm]' );
	}

	function panelFor( $root, $trigger, kind ) {
		if ( 'add' === kind ) {
			return $root.find( '[data-pm-panel="add"]' ).first();
		}
		return $trigger.closest( '.ec_account_pm_card' ).find( '[data-pm-panel="' + kind + '"]' ).first();
	}

	function closePanels( $root, $except ) {
		$root.find( '[data-pm-panel]' ).not( $except || [] ).attr( 'hidden', 'hidden' );
		$root.find( '[data-pm-open]' ).attr( 'aria-expanded', 'false' );
		$root.find( '.ec_account_pm_card' ).removeClass( 'is-open' );
		if ( ! $except || ! $except.is( '[data-pm-panel="add"]' ) ) {
			$root.find( '.ec_account_pm_add_button' ).removeAttr( 'hidden' );
		}
	}

	function cardStyle( $root ) {
		var color = '#222222';
		var font = 'inherit';
		try {
			var style = window.getComputedStyle( $root[0] );
			color = style.color || color;
			font = style.fontFamily || font;
		} catch ( e ) {}
		return {
			base: {
				color: color,
				fontFamily: font,
				fontSmoothing: 'antialiased',
				fontSize: '16px',
				'::placeholder': { color: '#8a8f98' }
			},
			invalid: { color: '#b91c1c', iconColor: '#b91c1c' }
		};
	}

	/* The Stripe card field, made the first time the form opens. */
	function stripeField( $root ) {
		var state = $root.data( 'wpecPm' );
		if ( state ) {
			return state;
		}
		state = { stripe: null, card: null, complete: false };
		$root.data( 'wpecPm', state );
		var $error = $root.find( '[data-pm-card-error]' );
		var $save = $root.find( '[data-pm-do="add"]' );
		if ( '1' === String( $root.attr( 'data-sample' ) ) ) {
			return state;
		}
		if ( 'function' !== typeof window.Stripe || ! $root.attr( 'data-pkey' ) ) {
			$error.text( $root.attr( 'data-failed' ) || '' );
			return state;
		}
		try {
			state.stripe = window.Stripe( $root.attr( 'data-pkey' ) );
			/* 6.0.9 ( issue #950 ): no postal box. Stripe formats it from the card number ( a US card asks a five-digit ZIP ), so a
			   customer living in another country than their card's could not save it; the account's billing address goes with the card
			   instead ( the setup answer's billing_details, wp_easycart_subscription_cards::billing_details() ). */
			state.card = state.stripe.elements().create( 'card', { style: cardStyle( $root ), hidePostalCode: true } );
			state.card.mount( $root.find( '[data-pm-card]' )[0] );
			state.card.on( 'change', function( event ) {
				state.complete = !! event.complete;
				$error.text( event.error ? event.error.message : '' );
				$root.find( '[data-pm-card]' ).toggleClass( 'is-invalid', !! event.error ).toggleClass( 'is-complete', !! event.complete );
				$save.prop( 'disabled', ! event.complete );
			} );
			state.card.on( 'focus', function() {
				$root.find( '[data-pm-card]' ).addClass( 'is-focused' );
			} );
			state.card.on( 'blur', function() {
				$root.find( '[data-pm-card]' ).removeClass( 'is-focused' );
			} );
		} catch ( err ) {
			state.stripe = null;
			$error.text( $root.attr( 'data-failed' ) || '' );
		}
		return state;
	}

	function openPanel( $root, $trigger, kind ) {
		var $panel = panelFor( $root, $trigger, kind );
		if ( ! $panel.length ) {
			return;
		}
		closePanels( $root, $panel );
		$panel.removeAttr( 'hidden' );
		$panel.data( 'wpecPmOpener', $trigger );
		$trigger.attr( 'aria-expanded', 'true' );
		$trigger.closest( '.ec_account_pm_card' ).addClass( 'is-open' );
		$panel.find( '[data-pm-choose], [data-pm-terms-error]' ).attr( 'hidden', 'hidden' );
		if ( 'add' === kind ) {
			$root.find( '.ec_account_pm_add_button' ).attr( 'hidden', 'hidden' );
			var preselect = String( $trigger.attr( 'data-pm-preselect' ) || '' );
			if ( '' !== preselect ) {
				var ids = preselect.split( ',' );
				$panel.find( 'input[name="subscription_ids[]"]' ).each( function() {
					this.checked = -1 !== $.inArray( String( this.value ), ids );
				} );
			}
			stripeField( $root );
			var $title = $panel.find( '.ec_account_pm_add_title' );
			if ( $panel[0].scrollIntoView ) {
				$panel[0].scrollIntoView( { block: 'nearest' } );
			}
			$title.trigger( 'focus' );
			return;
		}
		var $first = $panel.find( 'input, select, button' ).filter( ':visible' ).first();
		$first.trigger( 'focus' );
	}

	function closePanel( $panel ) {
		var $root = root( $panel );
		var $opener = $panel.data( 'wpecPmOpener' );
		closePanels( $root );
		if ( $opener && $opener.length && document.body.contains( $opener[0] ) && $opener.is( ':visible' ) ) {
			$opener.trigger( 'focus' );
		} else if ( $panel.is( '[data-pm-panel="add"]' ) ) {
			$root.find( '.ec_account_pm_add_button' ).trigger( 'focus' );
		}
	}

	function busy( $root, $button, on ) {
		if ( on ) {
			$root.attr( 'aria-busy', 'true' ).addClass( 'is-busy' );
			$root.find( 'button' ).prop( 'disabled', true );
			if ( $button && $button.length ) {
				$button.data( 'wpecPmLabel', $button.text() ).text( $root.attr( 'data-saving' ) || $button.text() );
			}
			return;
		}
		$root.removeAttr( 'aria-busy' ).removeClass( 'is-busy' );
		$root.find( 'button' ).prop( 'disabled', false );
		var state = $root.data( 'wpecPm' );
		$root.find( '[data-pm-do="add"]' ).prop( 'disabled', ! ( state && state.complete ) );
		if ( $button && $button.length && undefined !== $button.data( 'wpecPmLabel' ) ) {
			$button.text( $button.data( 'wpecPmLabel' ) );
		}
	}

	function say( $root, message, tone ) {
		var $notice = $root.children( '[data-pm-notice]' );
		if ( ! $notice.length ) {
			$notice = $( '<div class="ec_account_pm_notice" tabindex="-1" data-pm-notice></div>' );
			$root.prepend( $notice );
		}
		$notice.removeClass( 'is-success is-error' ).addClass( 'error' === tone ? 'is-error' : 'is-success' ).attr( 'role', 'error' === tone ? 'alert' : 'status' ).text( message );
		$notice.trigger( 'focus' );
	}

	function answer( text ) {
		if ( text && 'object' === typeof text ) {
			return text;
		}
		var body = String( text || '' );
		var at = body.lastIndexOf( '{"ok":' );
		try {
			return JSON.parse( at > 0 ? body.slice( at ) : body );
		} catch ( e ) {
			return null;
		}
	}

	function post( $root, data, $button, done ) {
		var ajax = $root.attr( 'data-ajax' ) || ( window.wpeasycart_ajax_object ? window.wpeasycart_ajax_object.ajax_url : '' );
		data = $.extend( {
			action: ACTION,
			nonce: $root.attr( 'data-nonce' ),
			context: $root.attr( 'data-context' ),
			show_uses: $root.attr( 'data-show-uses' ),
			action_style: $root.attr( 'data-action-style' ),
			none: $root.attr( 'data-none' ),
			uid: $root.attr( 'data-uid' ),
			language: window.wpeasycart_ajax_object ? window.wpeasycart_ajax_object.current_language : ''
		}, data );
		$.ajax( { url: ajax, type: 'post', data: data, dataType: 'text' } ).done( function( text ) {
			var json = answer( text );
			if ( done ) {
				done( json );
				return;
			}
			draw( $root, json, $button );
		} ).fail( function() {
			busy( $root, $button, false );
			say( $root, $root.attr( 'data-failed' ) || '', 'error' );
		} );
	}

	/* The list again, from the answer; its result line is read out and focused. */
	function draw( $root, json, $button ) {
		if ( ! json || ! json.html ) {
			busy( $root, $button, false );
			say( $root, ( json && json.message ) ? json.message : ( $root.attr( 'data-failed' ) || '' ), 'error' );
			return;
		}
		var $next = $( $.parseHTML( String( json.html ), document, false ) ).filter( '[data-wpec-pm]' ).first();
		if ( ! $next.length ) {
			busy( $root, $button, false );
			return;
		}
		$root.replaceWith( $next );
		var $notice = $next.children( '[data-pm-notice]' );
		if ( $notice.length ) {
			$notice.trigger( 'focus' );
		}
		$( document ).trigger( 'wpeasycart_payment_methods_changed', [ $next[0], json ] );
	}

	function chosen( $panel ) {
		var ids = [];
		$panel.find( 'input[name="subscription_ids[]"]:checked' ).each( function() {
			ids.push( this.value );
		} );
		return ids;
	}

	/* The card and, when the account has any, its billing details ( 6.0.9: name, email, phone, address; no postal box asks them ). */
	function cardData( state, json ) {
		var data = { card: state.card };
		var billing = json ? json.billing_details : null;
		if ( billing && 'object' === typeof billing && ! Array.isArray( billing ) && ! $.isEmptyObject( billing ) ) {
			data.billing_details = billing;
		}
		return data;
	}

	function addCard( $root, $button ) {
		var $panel = $root.find( '[data-pm-panel="add"]' );
		var state = stripeField( $root );
		var $terms = $panel.find( '[data-pm-terms]' );
		if ( $terms.length && ! $terms[0].checked ) {
			$panel.find( '[data-pm-terms-error]' ).removeAttr( 'hidden' );
			$terms.trigger( 'focus' );
			return;
		}
		if ( ! state.stripe || ! state.card || ! state.complete ) {
			return;
		}
		busy( $root, $button, true );
		post( $root, { do: 'setup' }, $button, function( json ) {
			if ( ! json || ! json.ok || ! json.client_secret ) {
				busy( $root, $button, false );
				say( $root, ( json && json.message ) ? json.message : ( $root.attr( 'data-failed' ) || '' ), 'error' );
				return;
			}
			state.stripe.confirmCardSetup( json.client_secret, { payment_method: cardData( state, json ) } ).then( function( result ) {
				if ( result.error || ! result.setupIntent ) {
					busy( $root, $button, false );
					$root.find( '[data-pm-card-error]' ).text( result.error ? result.error.message : ( $root.attr( 'data-failed' ) || '' ) );
					$root.find( '[data-pm-card]' ).addClass( 'is-invalid' );
					return;
				}
				post( $root, {
					do: 'add',
					setup_intent: result.setupIntent.id,
					subscription_ids: chosen( $panel ),
					make_default: $panel.find( 'input[name="make_default"]' ).is( ':checked' ) ? 1 : 0
				}, $button );
			}, function() {
				busy( $root, $button, false );
				say( $root, $root.attr( 'data-failed' ) || '', 'error' );
			} );
		} );
	}

	$( document ).on( 'click', '[data-wpec-pm] [data-pm-open]', function( event ) {
		event.preventDefault();
		var $trigger = $( this );
		var $root = root( this );
		var kind = String( $trigger.attr( 'data-pm-open' ) );
		var $panel = panelFor( $root, $trigger, kind );
		if ( 'add' !== kind && $panel.length && ! $panel.is( '[hidden]' ) ) {
			closePanel( $panel );
			return;
		}
		openPanel( $root, $trigger, kind );
	} );

	$( document ).on( 'click', '[data-wpec-pm] [data-pm-close]', function( event ) {
		event.preventDefault();
		closePanel( $( this ).closest( '[data-pm-panel]' ) );
	} );

	$( document ).on( 'keydown', '[data-wpec-pm] [data-pm-panel]', function( event ) {
		if ( 'Escape' === event.key || 27 === event.keyCode ) {
			event.preventDefault();
			closePanel( $( this ) );
		}
	} );

	$( document ).on( 'change', '[data-wpec-pm] input[name="subscription_ids[]"]', function() {
		$( this ).closest( '[data-pm-panel]' ).find( '[data-pm-choose]' ).attr( 'hidden', 'hidden' );
	} );

	$( document ).on( 'change', '[data-wpec-pm] [data-pm-terms]', function() {
		if ( this.checked ) {
			$( this ).closest( '[data-pm-panel]' ).find( '[data-pm-terms-error]' ).attr( 'hidden', 'hidden' );
		}
	} );

	$( document ).on( 'click', '[data-wpec-pm] [data-pm-do]', function( event ) {
		event.preventDefault();
		var $button = $( this );
		var $root = root( this );
		if ( '1' === String( $root.attr( 'data-sample' ) ) || $root.hasClass( 'is-busy' ) ) {
			return;
		}
		var kind = String( $button.attr( 'data-pm-do' ) );
		var $card = $button.closest( '.ec_account_pm_card' );
		var id = String( $card.attr( 'data-pm-id' ) || '' );
		if ( 'add' === kind ) {
			addCard( $root, $button );
			return;
		}
		if ( 'use' === kind ) {
			var $panel = $button.closest( '[data-pm-panel]' );
			var ids = chosen( $panel );
			if ( ! ids.length ) {
				$panel.find( '[data-pm-choose]' ).removeAttr( 'hidden' );
				return;
			}
			busy( $root, $button, true );
			post( $root, { do: 'use', payment_method: id, subscription_ids: ids }, $button );
			return;
		}
		if ( 'default' === kind ) {
			busy( $root, $button, true );
			post( $root, { do: 'default', payment_method: id }, $button );
			return;
		}
		if ( 'remove' === kind ) {
			busy( $root, $button, true );
			post( $root, { do: 'remove', payment_method: id, move_to: String( $button.closest( '[data-pm-panel]' ).find( 'select[name="move_to"]' ).val() || '' ) }, $button );
		}
	} );
} )( window.jQuery, window, document );
