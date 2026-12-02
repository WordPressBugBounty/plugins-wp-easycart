<?php
/**
 * Checkout events of the subscription page ( 6.0.9, Matt: www's begin_checkout and add_to_cart fell to almost nothing the day it
 * moved to subscriptions ).
 *
 * The subscription page ( ec_page=subscription_info, ec_cart_subscription.php ) is a checkout of its own. A pricing table or a buy
 * link opens it with no product page and no cart before it, and it sent Google Analytics nothing but its page view and Meta nothing
 * at all: the cart's view_cart, begin_checkout and add_payment_info are printed by the cart's templates, and Meta's InitiateCheckout
 * and AddPaymentInfo need cart lines ( wp_easycart_meta_initiate_checkout() ). Only the order confirmation's purchase reached either.
 *
 * Now the page sends, once per checkout session:
 * - begin_checkout ( Google Analytics 4, through gtag() or, with "Send events through Google Tag Manager", the dataLayer ) and
 *   InitiateCheckout ( Meta ) when it opens with its form;
 * - add_payment_info and AddPaymentInfo when its payment form shows: at once for a signed-in customer or an email already locked
 *   for the purchase, else when the email step opens the form ( the data-locked mark of #ec_subscription_after_account goes ), or
 *   on the shopper's first touch of the payment form on a store's copy of the template without that step.
 *
 * The item is the subscription at the price and quantity the page shows ( recurring options included ), the value the page's first
 * payment, as the confirmation's purchase counts it. A sign in keeps what was sent ( wpeasycart_session_rotated ). Meta's server
 * events go through wp_easycart_meta::track() ( WP EasyCart PRO's Conversions API answers wp_easycart_meta_event ) with the
 * browser's event ID.
 *
 * @package wp-easycart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_subscription_events' ) ) :

	/**
	 * Google Analytics 4 and Meta checkout events of the subscription page.
	 */
	final class wp_easycart_subscription_events {

		/**
		 * How long an event counts as sent for a checkout session ( Meta's checkout events use the same 12 hours ).
		 */
		const FLAG_TTL = 43200;

		/**
		 * The events kept per checkout session.
		 */
		const EVENTS = array( 'ga4_begin_checkout', 'ga4_add_payment_info', 'meta_initiate_checkout', 'meta_add_payment_info', 'meta_data' );

		/**
		 * Hooks.
		 */
		public static function init() {
			add_action( 'wp_ajax_ec_ajax_subscription_payment_reached', array( __CLASS__, 'ajax_payment_reached' ) );
			add_action( 'wp_ajax_nopriv_ec_ajax_subscription_payment_reached', array( __CLASS__, 'ajax_payment_reached' ) );
			add_action( 'wpeasycart_session_rotated', array( __CLASS__, 'session_rotated' ), 10, 2 );
		}

		/**
		 * The checkout session's id, or '' ( none, or the shared placeholders ).
		 *
		 * @return string
		 */
		private static function session_id() {
			$id = ( isset( $GLOBALS['ec_cart_data'] ) && is_object( $GLOBALS['ec_cart_data'] ) && isset( $GLOBALS['ec_cart_data']->ec_cart_id ) ) ? (string) $GLOBALS['ec_cart_data']->ec_cart_id : '';
			return in_array( $id, array( 'not-set', 'deleted' ), true ) ? '' : $id;
		}

		/**
		 * Transient of an event for a session.
		 *
		 * @param string      $event One of EVENTS.
		 * @param string|null $id    A session id, else this request's.
		 * @return string '' without a session.
		 */
		private static function key( $event, $id = null ) {
			$id = ( null === $id ) ? self::session_id() : (string) $id;
			return ( '' === $id ) ? '' : 'wpec_sub_ev_' . substr( md5( $event ), 0, 8 ) . '_' . md5( 'wpec-sub-events|' . $id );
		}

		/**
		 * Has this checkout session sent the event? Without a session nothing is sent ( nothing could stop it repeating ).
		 *
		 * @param string $event One of EVENTS.
		 * @return bool
		 */
		public static function sent( $event ) {
			$key = self::key( $event );
			return '' === $key || false !== get_transient( $key );
		}

		/**
		 * Mark the event sent for this checkout session.
		 *
		 * @param string $event One of EVENTS.
		 * @param mixed  $value What to keep ( 1, or Meta's custom data for a payment form not shown yet ).
		 * @return void
		 */
		private static function mark( $event, $value = 1 ) {
			$key = self::key( $event );
			if ( '' !== $key ) {
				set_transient( $key, $value, self::FLAG_TTL );
			}
		}

		/**
		 * A sign in gives the shopper a new session id: what was sent stays sent.
		 *
		 * @param string $old_id The session before.
		 * @param string $new_id The session after.
		 * @return void
		 */
		public static function session_rotated( $old_id, $new_id ) {
			if ( '' === (string) $old_id || '' === (string) $new_id || (string) $old_id === (string) $new_id ) {
				return;
			}
			foreach ( self::EVENTS as $event ) {
				$value = get_transient( self::key( $event, $old_id ) );
				if ( false !== $value ) {
					set_transient( self::key( $event, $new_id ), $value, self::FLAG_TTL );
				}
			}
		}

		/**
		 * Is a storefront visitor's page being drawn ( not the admin, the Elementor editor, cron or WP-CLI )?
		 *
		 * @return bool
		 */
		private static function storefront() {
			if ( function_exists( 'wp_easycart_elementor_is_editor' ) && wp_easycart_elementor_is_editor() ) {
				return false;
			}
			if ( class_exists( 'wp_easycart_meta' ) && method_exists( 'wp_easycart_meta', 'is_storefront' ) ) {
				return wp_easycart_meta::is_storefront();
			}
			return ! is_admin() || wp_doing_ajax();
		}

		/**
		 * Google Analytics 4 is set up ( Settings › Analytics & ads ).
		 *
		 * @return bool
		 */
		public static function ga4_on() {
			return '' !== trim( (string) get_option( 'ec_option_google_ga4_property_id' ) );
		}

		/**
		 * The Meta Pixel is set up.
		 *
		 * @return bool
		 */
		public static function meta_on() {
			return function_exists( 'wp_easycart_meta_pixel_id' ) && '' !== wp_easycart_meta_pixel_id() && class_exists( 'wp_easycart_meta' );
		}

		/**
		 * The page's subscription, cleaned.
		 *
		 * @param array $args product_id, model_number, title, brand, price ( one unit, recurring options included ), quantity,
		 *                    value ( the first payment ), coupon, payment_open ( the payment form shows now ).
		 * @return array
		 */
		public static function clean( $args ) {
			$args     = wp_parse_args(
				(array) $args,
				array(
					'product_id'   => 0,
					'model_number' => '',
					'title'        => '',
					'brand'        => '',
					'price'        => 0,
					'quantity'     => 1,
					'value'        => 0,
					'coupon'       => '',
					'payment_open' => false,
				)
			);
			$quantity = (int) $args['quantity'];
			return array(
				'product_id'   => (int) $args['product_id'],
				'model_number' => trim( wp_strip_all_tags( (string) $args['model_number'] ) ),
				'title'        => trim( wp_strip_all_tags( wp_specialchars_decode( (string) $args['title'], ENT_QUOTES ) ) ),
				'brand'        => trim( wp_strip_all_tags( wp_specialchars_decode( (string) $args['brand'], ENT_QUOTES ) ) ),
				'price'        => round( max( 0, (float) $args['price'] ), 2 ),
				'quantity'     => ( $quantity > 0 ) ? $quantity : 1,
				'value'        => round( max( 0, (float) $args['value'] ), 2 ),
				'coupon'       => trim( wp_strip_all_tags( (string) $args['coupon'] ) ),
				'payment_open' => (bool) $args['payment_open'],
			);
		}

		/**
		 * Google Analytics 4 parameters of the page's checkout events ( the cart's begin_checkout and the confirmation's purchase
		 * name items the same way ).
		 *
		 * @param array $sub From clean().
		 * @return array
		 */
		public static function ga4_data( $sub ) {
			$item = array(
				'item_id'   => $sub['model_number'],
				'item_name' => $sub['title'],
				'index'     => 0,
				'price'     => $sub['price'],
				'quantity'  => $sub['quantity'],
			);
			if ( '' !== $sub['brand'] ) {
				$item['item_brand'] = $sub['brand'];
			}
			$data = array(
				'currency' => function_exists( 'wp_easycart_base_currency_code' ) ? wp_easycart_base_currency_code() : 'USD',
				'value'    => $sub['value'],
				'items'    => array( $item ),
			);
			if ( '' !== $sub['coupon'] ) {
				$data['coupon'] = $sub['coupon'];
			}
			/**
			 * The Google Analytics 4 parameters of the subscription page's begin_checkout and add_payment_info.
			 *
			 * @since 6.0.9
			 * @param array $data currency, value, items, coupon.
			 * @param array $sub  The subscription: product_id, model_number, title, brand, price, quantity, value, coupon.
			 */
			return (array) apply_filters( 'wp_easycart_subscription_ga4_checkout_data', $data, $sub );
		}

		/**
		 * Meta custom data of the page's checkout events ( content IDs as the catalog's ).
		 *
		 * @param array $sub From clean().
		 * @return array
		 */
		public static function meta_data( $sub ) {
			$contents = wp_easycart_meta::contents(
				array(
					array(
						'product_id' => $sub['product_id'],
						'variant_id' => 0,
						'quantity'   => $sub['quantity'],
						'price'      => $sub['price'],
					),
				)
			);
			return array(
				'value'        => $sub['value'],
				'currency'     => function_exists( 'wp_easycart_meta_currency' ) ? wp_easycart_meta_currency() : ( function_exists( 'wp_easycart_base_currency_code' ) ? wp_easycart_base_currency_code() : 'USD' ),
				'content_type' => 'product',
				'content_ids'  => $contents['content_ids'],
				'contents'     => $contents['contents'],
				'num_items'    => $contents['num_items'],
			);
		}

		/**
		 * JSON safe inside a script element.
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		private static function json( $value ) {
			return (string) wp_json_encode( $value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		}

		/**
		 * Print the page's events, after the page ( ec_cartpage::display_subscription_page() ). Nothing without Google Analytics 4
		 * or a Meta Pixel, or once each was sent for this checkout session.
		 *
		 * @param array $args See clean().
		 * @return void
		 */
		public static function print_page( $args ) {
			$ga4  = self::ga4_on();
			$meta = self::meta_on();
			if ( ( ! $ga4 && ! $meta ) || ! self::storefront() || '' === self::session_id() ) {
				return;
			}
			$sub = self::clean( $args );
			if ( $sub['product_id'] <= 0 ) {
				return;
			}
			$config = array(
				'ga'    => false,
				'tm'    => (bool) get_option( 'ec_option_google_ga4_tag_manager' ),
				'now'   => array(),
				'meta'  => array(),
				'wait'  => false,
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => '',
			);
			if ( $ga4 ) {
				$config['ga'] = self::ga4_data( $sub );
				if ( ! self::sent( 'ga4_begin_checkout' ) ) {
					self::mark( 'ga4_begin_checkout' );
					$config['now'][] = 'begin_checkout';
				}
			}
			$meta_data = $meta ? self::meta_data( $sub ) : array();
			if ( $meta && ! self::sent( 'meta_initiate_checkout' ) ) {
				$event_id = wp_easycart_meta::track( 'InitiateCheckout', $meta_data, array( 'browser' => true ) );
				if ( '' !== $event_id ) {
					self::mark( 'meta_initiate_checkout' );
					$config['meta'][] = array( 'InitiateCheckout', $meta_data, $event_id, time() );
				}
			}
			$ga4_payment  = $ga4 && ! self::sent( 'ga4_add_payment_info' );
			$meta_payment = $meta && ! self::sent( 'meta_add_payment_info' );
			if ( $sub['payment_open'] ) {
				if ( $ga4_payment ) {
					self::mark( 'ga4_add_payment_info' );
					$config['now'][] = 'add_payment_info';
				}
				if ( $meta_payment ) {
					$event_id = wp_easycart_meta::track( 'AddPaymentInfo', $meta_data, array( 'browser' => true ) );
					if ( '' !== $event_id ) {
						self::mark( 'meta_add_payment_info' );
						$config['meta'][] = array( 'AddPaymentInfo', $meta_data, $event_id, time() );
					}
				}
			} elseif ( $ga4_payment || $meta_payment ) {
				// The payment form waits for the email step: the browser sends these when it opens and tells the server, which marks
				// them sent and sends Meta's server event with the browser's ID ( ajax_payment_reached() ).
				if ( $meta_payment ) {
					self::mark( 'meta_data', $meta_data );
				}
				$config['wait']  = array(
					'ga'   => $ga4_payment,
					'meta' => $meta_payment ? $meta_data : false,
				);
				$config['nonce'] = wp_create_nonce( 'wp-easycart-subscription-events-' . self::session_id() );
			}
			if ( empty( $config['now'] ) && empty( $config['meta'] ) && false === $config['wait'] ) {
				return;
			}
			/**
			 * What the subscription page sends ( before it is printed ).
			 *
			 * @since 6.0.9
			 * @param array $config ga ( the Google Analytics 4 parameters, or false ), tm, now ( GA4 events sent at once ), meta ( Meta
			 *                      calls: name, data, event ID, time ), wait ( what waits for the payment form ), ajax, nonce.
			 * @param array $sub    The subscription.
			 */
			$config = (array) apply_filters( 'wp_easycart_subscription_checkout_events', $config, $sub );
			echo '<script>' . self::script( $config ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static JavaScript plus JSON encoded with JSON_HEX_TAG / _AMP / _APOS / _QUOT.
		}

		/**
		 * The page's script. No less-than sign and no double ampersand: a block theme's wptexturize() of the page would change them.
		 *
		 * @param array $config See print_page().
		 * @return string
		 */
		public static function script( $config ) {
			return '(function(w,d,c){'
				. 'if(w.wpeasycart_sub_events_done){return;}w.wpeasycart_sub_events_done=true;'
				. 'w.dataLayer=w.dataLayer||[];'
				. 'function g(){if("function"===typeof w.gtag){w.gtag.apply(w,arguments);}else{w.dataLayer.push(arguments);}}'
				. 'function ga(n){if(!c.ga){return;}if(c.tm){w.dataLayer.push({ecommerce:null});w.dataLayer.push({event:n,ecommerce:c.ga});}else{g("event",n,c.ga);}}'
				. 'function fb(n,data,eid,t){if("function"===typeof w.wpeasycart_meta_fbq){return w.wpeasycart_meta_fbq(n,data,eid,t)||"";}return "";}'
				. 'var i;for(i=0;i!==c.now.length;i++){ga(c.now[i]);}'
				. 'for(i=0;i!==c.meta.length;i++){fb(c.meta[i][0],c.meta[i][1],c.meta[i][2],c.meta[i][3]);}'
				. 'if(!c.wait){return;}'
				. 'var sent=false,watch=null;'
				. 'function reached(){if(sent){return;}sent=true;if(watch){watch.disconnect();}var eid="";'
				. 'if(c.wait.ga){ga("add_payment_info");}'
				. 'if(c.wait.meta){eid=fb("AddPaymentInfo",c.wait.meta,"",0);}'
				. 'var body="action=ec_ajax_subscription_payment_reached&nonce="+encodeURIComponent(c.nonce)+"&event_id="+encodeURIComponent(eid);'
				. 'try{if(w.navigator.sendBeacon(c.ajax,new Blob([body],{type:"application/x-www-form-urlencoded"}))){return;}}catch(e){}'
				. 'try{var x=new XMLHttpRequest();x.open("POST",c.ajax,true);x.setRequestHeader("Content-Type","application/x-www-form-urlencoded");x.send(body);}catch(e){}}'
				. 'function unlocked(el){return !el.hasAttribute("data-locked");}'
				. 'function start(){var wrap=d.getElementById("ec_subscription_after_account");'
				. 'if(wrap){if(unlocked(wrap)){reached();return;}if(w.MutationObserver){watch=new MutationObserver(function(){if(unlocked(wrap)){reached();}});watch.observe(wrap,{attributes:true,attributeFilter:["data-locked"]});}return;}'
				. 'var form=d.getElementById("ec_cart_subscription_end_form")||d.getElementById("ec_cart_billing_form");'
				. 'if(form){form.addEventListener("focusin",reached);form.addEventListener("click",reached);}}'
				. 'if("loading"===d.readyState){d.addEventListener("DOMContentLoaded",start);}else{start();}'
				. '})(window,document,' . self::json( $config ) . ');';
		}

		/**
		 * AJAX ec_ajax_subscription_payment_reached: the subscription page's payment form showed and the browser sent its events.
		 * Marks them sent for the session and sends Meta's AddPaymentInfo from the server with the browser's event ID.
		 *
		 * @return void
		 */
		public static function ajax_payment_reached() {
			if ( function_exists( 'wpeasycart_session' ) ) {
				wpeasycart_session()->handle_session();
			}
			$session = self::session_id();
			if ( '' === $session || ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wp-easycart-subscription-events-' . $session ) ) {
				wp_send_json_error();
			}
			$event_id = isset( $_POST['event_id'] ) ? substr( sanitize_key( wp_unslash( $_POST['event_id'] ) ), 0, 64 ) : '';
			$meta     = false;
			if ( self::ga4_on() && ! self::sent( 'ga4_add_payment_info' ) ) {
				self::mark( 'ga4_add_payment_info' );
			}
			if ( self::meta_on() && ! self::sent( 'meta_add_payment_info' ) ) {
				$data = get_transient( self::key( 'meta_data' ) );
				if ( is_array( $data ) ) {
					$meta = ( '' !== wp_easycart_meta::track(
						'AddPaymentInfo',
						$data,
						array(
							'event_id' => $event_id,
							'browser'  => '' !== $event_id,
						)
					) );
					if ( $meta ) {
						self::mark( 'meta_add_payment_info' );
						delete_transient( self::key( 'meta_data' ) );
					}
				}
			}
			wp_send_json_success( array( 'meta' => $meta ) );
		}
	}

	wp_easycart_subscription_events::init();

endif;
