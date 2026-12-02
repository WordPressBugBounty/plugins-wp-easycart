<?php
/**
 * WP EasyCart — My Account › Payment methods ( 6.0.6, Matt: "an industry standard payment method management page" for stores
 * with Stripe subscriptions ).
 *
 * Every card the customer keeps in Stripe, the subscriptions each one pays for, and what a customer expects to do with them
 * ( Stripe's own customer portal, Shopify, WooCommerce Subscriptions ): add a card and choose the subscriptions it pays for,
 * move subscriptions to a card already on file, make a card the default ( what a subscription with no card of its own bills ),
 * and remove a card nothing uses, or one that expired ( its subscriptions move to another card first ). Expired cards and
 * cards that expire this month or next are marked, and a banner says when a subscription depends on one.
 *
 * Stripe is the record of the cards ( one GET of the customer, its card payment methods and its subscriptions when the page
 * draws ); ec_subscription's card columns ( wp_easycart_subscription_cards ) are kept in step with what Stripe says, so each
 * subscription's own page shows the same card. When Stripe does not answer the page lists the cards the subscriptions last
 * recorded and says so.
 *
 * Drawn by [ec_account] ( ec_page=payment_methods, ec_account_payment_methods.php around ec_account_payment_methods_list.php )
 * and by the Elementor Payment methods widget and My Account's Payment methods view, which render the same list. One AJAX
 * action, ec_ajax_account_payment_methods ( do = setup | add | use | default | remove ), answers each change with the list drawn
 * again. Checkout protection holds a new card back like every other card form ( card_update_allowed(), map_setup_intent() ).
 *
 * @package WP_EasyCart
 * @since   6.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_payment_methods' ) ) :

	/**
	 * My Account's Payment methods.
	 */
	class wp_easycart_payment_methods {

		/** The AJAX action. */
		const ACTION = 'ec_ajax_account_payment_methods';

		/** Cards listed from Stripe at most ( one page of Stripe's list ). */
		const LIMIT = 100;

		/**
		 * Views worked out this request, by customer.
		 *
		 * @var array
		 */
		private static $views = array();

		/**
		 * Hooks.
		 */
		public static function init() {
			add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
			add_action( 'wp_ajax_nopriv_' . self::ACTION, array( __CLASS__, 'ajax' ) );
		}

		/* ------------------------------------------------------------------ when */

		/**
		 * The store keeps cards for subscriptions in Stripe and shows customers their subscriptions: Stripe or Stripe Connect,
		 * Subscriptions in My Account switched on, the subscription card columns ( DB 131 ) and a Stripe class that can ask Stripe
		 * anything ( api(): WP EasyCart PRO 6.0.3 and newer for Stripe's own keys ).
		 *
		 * @return bool
		 */
		public static function enabled() {
			$method  = (string) get_option( 'ec_option_payment_process_method' );
			$enabled = ( 'stripe' === $method || 'stripe_connect' === $method ) && (bool) get_option( 'ec_option_show_account_subscriptions_link' ) && class_exists( 'wp_easycart_subscription_cards' ) && wp_easycart_subscription_cards::ready();
			if ( $enabled ) {
				$gateway = self::gateway();
				$enabled = ( $gateway && method_exists( $gateway, 'api' ) );
			}
			/**
			 * Whether My Account can have a Payment methods page.
			 *
			 * @since 6.0.6
			 * @param bool $enabled Stripe subscriptions, shown in My Account.
			 */
			return (bool) apply_filters( 'wp_easycart_account_payment_methods_enabled', $enabled );
		}

		/**
		 * This customer's account lists the page: enabled(), a Stripe customer and at least one Stripe subscription ( any status: a
		 * customer whose subscriptions ended can still remove the cards left on file ).
		 *
		 * @param object     $user          ec_user.
		 * @param array|null $subscriptions ec_subscription objects or rows already read ( the account page's list ), else read.
		 * @return bool
		 */
		public static function listed( $user, $subscriptions = null ) {
			$listed = false;
			if ( self::enabled() && is_object( $user ) && ! empty( $user->user_id ) && '' !== self::customer_id( $user ) ) {
				if ( null === $subscriptions ) {
					$ec_db         = new ec_db();
					$subscriptions = (array) $ec_db->get_subscriptions( (int) $user->user_id );
				}
				foreach ( (array) $subscriptions as $subscription ) {
					if ( is_object( $subscription ) && '' !== (string) ( isset( $subscription->stripe_subscription_id ) ? $subscription->stripe_subscription_id : '' ) && 'paypal' !== (string) ( isset( $subscription->subscription_type ) ? $subscription->subscription_type : '' ) ) {
						$listed = true;
						break;
					}
				}
			}
			/**
			 * Whether My Account lists the Payment methods page for a customer.
			 *
			 * @since 6.0.6
			 * @param bool   $listed Stripe subscriptions on this store and this customer has one.
			 * @param object $user   ec_user.
			 */
			return (bool) apply_filters( 'wp_easycart_account_payment_methods_listed', $listed, $user );
		}

		/**
		 * The store's Stripe class ( tests hand in a fake through wp_easycart_subscription_prices_gateway ).
		 *
		 * @return object|false
		 */
		public static function gateway() {
			return class_exists( 'wp_easycart_subscription_cards' ) ? wp_easycart_subscription_cards::gateway() : false;
		}

		/**
		 * The customer's Stripe customer id.
		 *
		 * @param object $user ec_user.
		 * @return string
		 */
		public static function customer_id( $user ) {
			return ( is_object( $user ) && isset( $user->stripe_customer_id ) ) ? trim( (string) $user->stripe_customer_id ) : '';
		}

		/**
		 * Stripe's publishable key for the store's mode ( as the subscription page's card form picks it ).
		 *
		 * @return string
		 */
		public static function publishable_key() {
			if ( 'stripe' === get_option( 'ec_option_payment_process_method' ) ) {
				$key = get_option( 'ec_option_stripe_public_api_key' );
			} elseif ( get_option( 'ec_option_stripe_connect_use_sandbox' ) ) {
				$key = get_option( 'ec_option_stripe_connect_sandbox_publishable_key' );
			} else {
				$key = get_option( 'ec_option_stripe_connect_production_publishable_key' );
			}
			return (string) apply_filters( 'wp_easycart_stripe_connect_publishable_key', $key );
		}

		/**
		 * The nonce action of this browser's session.
		 *
		 * @return string
		 */
		public static function nonce_action() {
			$session = ( isset( $GLOBALS['ec_cart_data'] ) && is_object( $GLOBALS['ec_cart_data'] ) && isset( $GLOBALS['ec_cart_data']->ec_cart_id ) ) ? (string) $GLOBALS['ec_cart_data']->ec_cart_id : '';
			return 'wp-easycart-payment-methods-' . $session;
		}

		/* ------------------------------------------------------------------ the subscriptions */

		/**
		 * The customer's Stripe subscriptions that are still running ( not canceled or ended ), in the account's order.
		 *
		 * @param object $user ec_user.
		 * @return array subscription id => array( id, title, row, status, failing, can_change, url, card ).
		 */
		public static function subscriptions( $user ) {
			$out = array();
			if ( ! is_object( $user ) || empty( $user->user_id ) ) {
				return $out;
			}
			$ec_db = new ec_db();
			foreach ( (array) $ec_db->get_subscriptions( (int) $user->user_id ) as $row ) {
				if ( ! is_object( $row ) || (int) $row->user_id !== (int) $user->user_id || '' === (string) $row->stripe_subscription_id || 'paypal' === (string) ( isset( $row->subscription_type ) ? $row->subscription_type : '' ) ) {
					continue;
				}
				$subscription = new ec_subscription( $row );
				if ( $subscription->is_canceled() ) {
					continue;
				}
				$status                             = $subscription->get_status_key();
				$out[ (int) $row->subscription_id ] = array(
					'id'         => (int) $row->subscription_id,
					'title'      => wp_strip_all_tags( function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->convert_text( (string) $row->title ) : (string) $row->title ),
					'row'        => $row,
					'status'     => $status,
					'failing'    => in_array( $status, array( 'past_due', 'incomplete' ), true ),
					'can_change' => $subscription->can_update_payment_method(),
					'url'        => function_exists( 'wpeasycart_links' ) ? wpeasycart_links()->get_account_page( 'subscription_details', array( 'subscription_id' => (int) $row->subscription_id ) ) : '',
					'card'       => null,
					'details'    => self::subscription_details( $subscription ),
				);
			}
			foreach ( wp_easycart_subscription_cards::many( array_keys( $out ) ) as $id => $card ) {
				$out[ $id ]['card'] = $card;
			}
			return $out;
		}

		/**
		 * What tells one subscription from another in the choices ( 6.0.6: a customer can have several of one product ): its price for
		 * each period and, while it bills, its next bill date ( when a free trial ends, when a subscription that cancels ends ), worded as
		 * My Account's subscription cards word them ( ec_account_subscription_line.php ).
		 *
		 * @param ec_subscription $subscription Subscription.
		 * @return string Plain text ( "$25.00/month · Next Bill Date: March 3, 2027" ), '' when there is nothing to say.
		 */
		private static function subscription_details( $subscription ) {
			$parts = array();
			$price = $subscription->get_price_parts();
			if ( '' !== trim( (string) $price['amount'] ) ) {
				$parts[] = trim( wp_strip_all_tags( $price['amount'] . $price['period'] ) );
			}
			$next   = $subscription->get_next_payment_timestamp();
			$status = $subscription->get_display_status_key();
			$label  = '';
			if ( $next && in_array( $status, array( 'active', 'trialing', 'past_due', 'incomplete' ), true ) ) {
				$label = $subscription->in_trial() ? ec_subscription::get_text( 'subscription_details_trial_ends', 'Trial ends' ) : wp_easycart_language()->get_text( 'account_subscriptions', 'account_subscriptions_header_2' );
			} elseif ( $next && 'canceling' === $status ) {
				$label = ec_subscription::get_text( 'subscription_details_ends', 'Ends' );
			}
			$label = trim( wp_strip_all_tags( (string) $label ) );
			if ( '' !== $label ) {
				$parts[] = $label . ': ' . ec_subscription::format_date( $next );
			}
			return implode( ' · ', $parts );
		}

		/* ------------------------------------------------------------------ the cards */

		/**
		 * What the page shows for a customer.
		 *
		 * @param object $user  ec_user.
		 * @param bool   $fresh Ask Stripe again ( a change was just made ).
		 * @return array methods ( id => method ), subscriptions ( subscriptions() ), default ( id ), offline ( Stripe did not answer ),
		 *               attention ( expired, soon, failing: subscriptions affected ).
		 */
		public static function view( $user, $fresh = false ) {
			$customer = self::customer_id( $user );
			$key      = $customer . '|' . ( is_object( $user ) && isset( $user->user_id ) ? (int) $user->user_id : 0 );
			if ( ! $fresh && isset( self::$views[ $key ] ) ) {
				return self::$views[ $key ];
			}
			$view = array(
				'methods'       => array(),
				'subscriptions' => self::subscriptions( $user ),
				'default'       => '',
				'offline'       => false,
				'attention'     => array(
					'expired' => array(),
					'soon'    => array(),
					'failing' => array(),
				),
			);
			$read = ( '' !== $customer ) ? self::read_stripe( $customer, $view['subscriptions'] ) : new WP_Error( 'no_customer', '' );
			if ( is_wp_error( $read ) ) {
				$view['offline'] = ( '' !== $customer );
				$read            = self::read_recorded( $user, $view['subscriptions'] );
			}
			$view['methods'] = $read['methods'];
			$view['default'] = $read['default'];
			foreach ( $view['subscriptions'] as $id => $subscription ) {
				$own                                        = isset( $read['own'][ $id ] ) ? (string) $read['own'][ $id ] : '';
				$uses                                       = ( '' !== $own ) ? $own : (string) $view['default'];
				$view['subscriptions'][ $id ]['method']     = ( '' !== $uses && isset( $view['methods'][ $uses ] ) ) ? $uses : '';
				$view['subscriptions'][ $id ]['on_default'] = ( '' === $own );
				if ( '' !== $view['subscriptions'][ $id ]['method'] ) {
					$view['methods'][ $uses ]['uses'][] = $id;
				}
				if ( ! $view['offline'] && '' !== $view['subscriptions'][ $id ]['method'] ) {
					self::keep_record( $id, $view['methods'][ $uses ], '' === $own, $subscription['card'] );
				}
				if ( $subscription['failing'] ) {
					$view['attention']['failing'][] = $id;
				}
			}
			foreach ( $view['methods'] as $id => $method ) {
				if ( ! empty( $method['uses'] ) ) {
					if ( $method['expired'] ) {
						$view['attention']['expired'] = array_merge( $view['attention']['expired'], $method['uses'] );
					} elseif ( $method['soon'] ) {
						$view['attention']['soon'] = array_merge( $view['attention']['soon'], $method['uses'] );
					}
				}
			}
			uasort( $view['methods'], array( __CLASS__, 'sort_methods' ) );
			/**
			 * The Payment methods page of a customer.
			 *
			 * @since 6.0.6
			 * @param array  $view view()'s answer.
			 * @param object $user ec_user.
			 */
			$view                = (array) apply_filters( 'wp_easycart_account_payment_methods_view', $view, $user );
			self::$views[ $key ] = $view;
			return $view;
		}

		/**
		 * The default first, then cards in use, then the newest.
		 *
		 * @param array $a A method.
		 * @param array $b A method.
		 * @return int
		 */
		public static function sort_methods( $a, $b ) {
			if ( $a['is_default'] !== $b['is_default'] ) {
				return $a['is_default'] ? -1 : 1;
			}
			$a_used = ! empty( $a['uses'] );
			$b_used = ! empty( $b['uses'] );
			if ( $a_used !== $b_used ) {
				return $a_used ? -1 : 1;
			}
			return ( (int) $b['created'] === (int) $a['created'] ) ? strcmp( (string) $a['id'], (string) $b['id'] ) : ( (int) $b['created'] - (int) $a['created'] );
		}

		/**
		 * A card as the page uses it.
		 *
		 * @param array $card    wp_easycart_subscription_cards::normalize()'s card.
		 * @param int   $created When it was saved ( Stripe's time, 0 = unknown ).
		 * @param int   $now     Time ( tests ).
		 * @return array card + label, expiry, expired, soon, created, is_default, uses.
		 */
		public static function method( $card, $created = 0, $now = 0 ) {
			$card               = wp_parse_args(
				(array) $card,
				array(
					'id'        => '',
					'brand'     => 'card',
					'last4'     => '',
					'exp_month' => 0,
					'exp_year'  => 0,
				)
			);
			$card['label']      = wp_easycart_subscription_cards::label( $card );
			$card['expiry']     = wp_easycart_subscription_cards::expiry( $card );
			$card['expired']    = wp_easycart_subscription_cards::is_expired( $card, $now );
			$card['soon']       = ! $card['expired'] && self::expires_soon( $card, $now );
			$card['created']    = (int) $created;
			$card['is_default'] = false;
			$card['uses']       = array();
			return $card;
		}

		/**
		 * The card's last month is this month or next ( cards run to the end of their month ).
		 *
		 * @param array $card A card.
		 * @param int   $now  Time ( tests ).
		 * @return bool
		 */
		public static function expires_soon( $card, $now = 0 ) {
			if ( '' === wp_easycart_subscription_cards::expiry( $card ) || wp_easycart_subscription_cards::is_expired( $card, $now ) ) {
				return false;
			}
			$now  = $now ? (int) $now : time();
			$year = (int) $card['exp_year'];
			$year = ( $year < 100 ) ? 2000 + $year : $year;
			return ( ( $year * 12 + (int) $card['exp_month'] ) - ( (int) gmdate( 'Y', $now ) * 12 + (int) gmdate( 'n', $now ) ) ) <= 1;
		}

		/**
		 * The customer's cards as Stripe has them.
		 *
		 * @param string $customer      Stripe customer id.
		 * @param array  $subscriptions subscriptions().
		 * @return array|WP_Error methods, default, own ( subscription id => its own payment method id, '' = the customer's default ).
		 */
		private static function read_stripe( $customer, $subscriptions ) {
			$gateway = self::gateway();
			if ( ! $gateway || ! method_exists( $gateway, 'api' ) ) {
				return new WP_Error( 'no_gateway', '' );
			}
			/* The customer with its card sources ( card_: cards saved before Stripe's payment methods, which its card list leaves out ). */
			$stripe_customer = $gateway->api( 'GET', 'customers/' . rawurlencode( $customer ), array( 'expand' => array( 'sources' ) ) );
			if ( is_wp_error( $stripe_customer ) ) {
				return $stripe_customer;
			}
			if ( ! empty( $stripe_customer->deleted ) ) {
				return array(
					'methods' => array(),
					'default' => '',
					'own'     => array(),
				);
			}
			$listed = $gateway->api(
				'GET',
				'payment_methods',
				array(
					'customer' => $customer,
					'type'     => 'card',
					'limit'    => self::LIMIT,
				)
			);
			if ( is_wp_error( $listed ) ) {
				return $listed;
			}
			$methods = array();
			foreach ( ( isset( $listed->data ) && is_array( $listed->data ) ) ? $listed->data : array() as $object ) {
				$card = wp_easycart_subscription_cards::normalize( $object );
				if ( $card ) {
					$methods[ $card['id'] ] = self::method( $card, isset( $object->created ) ? (int) $object->created : 0 );
				}
			}
			if ( isset( $stripe_customer->sources->data ) && is_array( $stripe_customer->sources->data ) ) {
				foreach ( $stripe_customer->sources->data as $object ) {
					$card = wp_easycart_subscription_cards::normalize( $object );
					if ( $card && ! isset( $methods[ $card['id'] ] ) ) {
						$methods[ $card['id'] ] = self::method( $card, isset( $object->created ) ? (int) $object->created : 0 );
					}
				}
			}
			$default = '';
			if ( isset( $stripe_customer->invoice_settings ) && is_object( $stripe_customer->invoice_settings ) && ! empty( $stripe_customer->invoice_settings->default_payment_method ) ) {
				$default = self::object_id( $stripe_customer->invoice_settings->default_payment_method );
			} elseif ( ! empty( $stripe_customer->default_source ) ) {
				$default = self::object_id( $stripe_customer->default_source );
			}

			/* Each subscription's own payment method: Stripe's list of the customer's subscriptions ( one request ). */
			$own   = array();
			$known = array();
			$subs  = $gateway->api(
				'GET',
				'subscriptions',
				array(
					'customer' => $customer,
					'status'   => 'all',
					'limit'    => self::LIMIT,
				)
			);
			if ( ! is_wp_error( $subs ) && isset( $subs->data ) && is_array( $subs->data ) ) {
				foreach ( $subs->data as $object ) {
					if ( ! is_object( $object ) || empty( $object->id ) ) {
						continue;
					}
					$pm                            = ! empty( $object->default_payment_method ) ? self::object_id( $object->default_payment_method ) : ( ! empty( $object->default_source ) ? self::object_id( $object->default_source ) : '' );
					$known[ (string) $object->id ] = $pm;
				}
			}
			foreach ( $subscriptions as $id => $subscription ) {
				$stripe_id = (string) $subscription['row']->stripe_subscription_id;
				if ( array_key_exists( $stripe_id, $known ) ) {
					$own[ $id ] = $known[ $stripe_id ];
				} elseif ( $subscription['card'] && '' !== (string) $subscription['card']['id'] && 0 !== strpos( (string) $subscription['card']['id'], wp_easycart_subscription_cards::CUSTOMER ) ) {
					$own[ $id ] = (string) $subscription['card']['id']; /* not in Stripe's first page: what was recorded */
				} else {
					$own[ $id ] = '';
				}
			}

			/* A payment method of another type a subscription bills ( SEPA, Link ): its card list holds only cards. */
			foreach ( array_unique( array_merge( array( $default ), array_values( $own ) ) ) as $id ) {
				if ( '' === $id || isset( $methods[ $id ] ) || 0 !== strpos( $id, 'pm_' ) ) {
					continue;
				}
				$object = $gateway->api( 'GET', 'payment_methods/' . rawurlencode( $id ) );
				$card   = is_wp_error( $object ) ? null : wp_easycart_subscription_cards::normalize( $object );
				if ( $card && is_object( $object ) && isset( $object->customer ) && self::object_id( $object->customer ) === $customer ) {
					$methods[ $card['id'] ] = self::method( $card, isset( $object->created ) ? (int) $object->created : 0 );
				}
			}
			if ( '' !== $default && isset( $methods[ $default ] ) ) {
				$methods[ $default ]['is_default'] = true;
			} else {
				$default = '';
			}
			return array(
				'methods' => $methods,
				'default' => $default,
				'own'     => $own,
			);
		}

		/**
		 * The cards the subscriptions last recorded ( Stripe did not answer ).
		 *
		 * @param object $user          ec_user.
		 * @param array  $subscriptions subscriptions().
		 * @return array methods, default, own.
		 */
		private static function read_recorded( $user, $subscriptions ) {
			$methods = array();
			$own     = array();
			$default = '';
			foreach ( $subscriptions as $id => $subscription ) {
				$card = $subscription['card'];
				if ( ! $card || ( '' === (string) $card['last4'] && '' === (string) $card['id'] ) ) {
					continue;
				}
				$pm = (string) $card['id'];
				if ( 0 === strpos( $pm, wp_easycart_subscription_cards::CUSTOMER ) ) {
					$pm         = substr( $pm, strlen( wp_easycart_subscription_cards::CUSTOMER ) );
					$default    = $pm;
					$own[ $id ] = '';
				} else {
					$own[ $id ] = $pm;
				}
				if ( '' === $pm ) {
					$pm         = 'recorded:' . strtolower( (string) $card['brand'] ) . ':' . (string) $card['last4'];
					$own[ $id ] = $pm;
				}
				if ( ! isset( $methods[ $pm ] ) ) {
					$card['id']     = $pm;
					$methods[ $pm ] = self::method( $card );
				}
			}
			if ( '' !== $default && isset( $methods[ $default ] ) ) {
				$methods[ $default ]['is_default'] = true;
			}
			return array(
				'methods' => $methods,
				'default' => $default,
				'own'     => $own,
			);
		}

		/**
		 * Keep the subscription's recorded card as Stripe has it ( its own page shows the same card ).
		 *
		 * @param int        $subscription_id Subscription.
		 * @param array      $method          The card it bills.
		 * @param bool       $on_default      It bills the customer's default.
		 * @param array|null $recorded        What is recorded now.
		 */
		private static function keep_record( $subscription_id, $method, $on_default, $recorded ) {
			$card = array(
				'id'        => ( $on_default ? wp_easycart_subscription_cards::CUSTOMER : '' ) . $method['id'],
				'brand'     => $method['brand'],
				'last4'     => $method['last4'],
				'exp_month' => (int) $method['exp_month'],
				'exp_year'  => (int) $method['exp_year'],
			);
			if ( is_array( $recorded ) && (string) $recorded['id'] === $card['id'] && (string) $recorded['brand'] === $card['brand'] && (string) $recorded['last4'] === $card['last4'] && (int) $recorded['exp_month'] === $card['exp_month'] && (int) $recorded['exp_year'] === $card['exp_year'] ) {
				return;
			}
			wp_easycart_subscription_cards::record( (int) $subscription_id, $card );
		}

		/**
		 * A Stripe id from an id or an expanded object.
		 *
		 * @param mixed $value Id or object.
		 * @return string
		 */
		private static function object_id( $value ) {
			if ( is_object( $value ) ) {
				return isset( $value->id ) ? (string) $value->id : '';
			}
			return is_string( $value ) ? $value : '';
		}

		/* ------------------------------------------------------------------ changes */

		/**
		 * Start a card check for a new card ( a Stripe SetupIntent for the customer ).
		 *
		 * @param object $user ec_user.
		 * @return string|WP_Error The client secret.
		 */
		public static function setup( $user ) {
			if ( class_exists( 'wp_easycart_checkout_guard' ) && ! wp_easycart_checkout_guard::card_update_allowed() ) {
				/* Paused: when to try again and the store's email; a human check owed: reload, and the protection script asks for it. */
				$state = wp_easycart_checkout_guard::state();
				if ( isset( $state['state'] ) && 'paused' === $state['state'] ) {
					return new WP_Error( 'protection', wp_easycart_checkout_guard::paused_message( isset( $state['until'] ) ? (int) $state['until'] : 0 ) );
				}
				return new WP_Error( 'protection', wp_easycart_checkout_guard::text( 'reload' ) );
			}
			$customer = self::customer_id( $user );
			$gateway  = self::gateway();
			if ( '' === $customer || ! $gateway || ! method_exists( $gateway, 'api' ) ) {
				return new WP_Error( 'no_customer', self::text( 'payment_methods_failed' ) );
			}
			$intent = $gateway->api(
				'POST',
				'setup_intents',
				array(
					'customer'             => $customer,
					'payment_method_types' => array( 'card' ),
					'usage'                => 'off_session',
				)
			);
			if ( is_wp_error( $intent ) || empty( $intent->client_secret ) ) {
				return new WP_Error( 'stripe', self::text( 'payment_methods_failed' ) );
			}
			if ( class_exists( 'wp_easycart_checkout_guard' ) && ! empty( $intent->id ) ) {
				wp_easycart_checkout_guard::map_setup_intent( (string) $intent->id );
			}
			return (string) $intent->client_secret;
		}

		/**
		 * A card the customer just entered ( Stripe confirmed the card check ): it pays for the subscriptions chosen and, when asked
		 * or when it is the customer's only card, becomes the default.
		 *
		 * @param object $user            ec_user.
		 * @param string $setup_intent_id The card check.
		 * @param array  $subscription_ids Subscriptions it pays for.
		 * @param bool   $make_default    Make it the default.
		 * @return array|WP_Error moved, failed ( subscription ids ), default ( bool ).
		 */
		public static function add( $user, $setup_intent_id, $subscription_ids, $make_default ) {
			$customer = self::customer_id( $user );
			$gateway  = self::gateway();
			if ( '' === $customer || ! $gateway || ! method_exists( $gateway, 'api' ) || ! preg_match( '/^seti_[A-Za-z0-9_]+$/', (string) $setup_intent_id ) ) {
				return new WP_Error( 'invalid', self::text( 'payment_methods_failed' ) );
			}
			$intent = $gateway->api( 'GET', 'setup_intents/' . rawurlencode( (string) $setup_intent_id ) );
			if ( is_wp_error( $intent ) || 'succeeded' !== ( isset( $intent->status ) ? (string) $intent->status : '' ) || self::object_id( isset( $intent->customer ) ? $intent->customer : '' ) !== $customer ) {
				return new WP_Error( 'invalid', self::text( 'payment_methods_failed' ) );
			}
			$pm     = self::object_id( isset( $intent->payment_method ) ? $intent->payment_method : '' );
			$object = ( '' !== $pm ) ? $gateway->api( 'GET', 'payment_methods/' . rawurlencode( $pm ) ) : new WP_Error( 'invalid', '' );
			if ( is_wp_error( $object ) ) {
				return new WP_Error( 'stripe', self::text( 'payment_methods_failed' ) );
			}
			$owner = self::object_id( isset( $object->customer ) ? $object->customer : '' );
			if ( '' === $owner ) {
				$object = $gateway->api( 'POST', 'payment_methods/' . rawurlencode( $pm ) . '/attach', array( 'customer' => $customer ) );
				if ( is_wp_error( $object ) ) {
					return new WP_Error( 'stripe', $object->get_error_message() );
				}
			} elseif ( $owner !== $customer ) {
				return new WP_Error( 'invalid', self::text( 'payment_methods_failed' ) );
			}
			$card = wp_easycart_subscription_cards::normalize( $object );
			self::forget_view();
			$view = self::view( $user, true );
			if ( ! $make_default && ( '' === $view['default'] || 1 === count( $view['methods'] ) ) ) {
				$make_default = true; /* the customer's only card, or nothing was the default */
			}

			/*
			 * The default first: set_default() records the card on the subscriptions that bill the default, and move() then records it
			 * as their own on the ones chosen.
			 */
			$defaulted         = $make_default && ! is_wp_error( self::set_default( $user, $pm, $card, $view ) );
			$result            = self::move( $user, $view, $pm, $card, $subscription_ids );
			$result['default'] = $defaulted;
			if ( $card && '' !== $card['last4'] && ( $result['default'] || ! empty( $result['moved'] ) ) ) {
				self::account_card( $user, $card );
			}
			/**
			 * A customer added a card on My Account's Payment methods page.
			 *
			 * @since 6.0.6
			 * @param object $user   ec_user.
			 * @param string $pm     Stripe payment method id.
			 * @param array  $result moved, failed, default.
			 */
			do_action( 'wp_easycart_payment_method_added', $user, $pm, $result );
			self::forget_view();
			return $result;
		}

		/**
		 * Move some subscriptions to a card already on file.
		 *
		 * @param object $user             ec_user.
		 * @param string $payment_method   Stripe id of one of the customer's cards.
		 * @param array  $subscription_ids Subscriptions.
		 * @return array|WP_Error moved, failed.
		 */
		public static function use_for( $user, $payment_method, $subscription_ids ) {
			$view = self::view( $user, true );
			if ( $view['offline'] || ! isset( $view['methods'][ (string) $payment_method ] ) ) {
				return new WP_Error( 'invalid', self::text( 'payment_methods_failed' ) );
			}
			$method = $view['methods'][ (string) $payment_method ];
			if ( $method['expired'] ) {
				return new WP_Error( 'expired', self::text( 'payment_methods_use_expired' ) );
			}
			$result = self::move( $user, $view, (string) $payment_method, $method, $subscription_ids );
			if ( empty( $result['moved'] ) && empty( $result['failed'] ) ) {
				return new WP_Error( 'none', wp_easycart_subscription_cards::text( 'subscription_details_card_apply_none' ) );
			}
			self::forget_view();
			return $result;
		}

		/**
		 * Make one of the customer's cards the default.
		 *
		 * @param object $user           ec_user.
		 * @param string $payment_method Stripe id.
		 * @return true|WP_Error
		 */
		public static function make_default( $user, $payment_method ) {
			$view = self::view( $user, true );
			if ( $view['offline'] || ! isset( $view['methods'][ (string) $payment_method ] ) ) {
				return new WP_Error( 'invalid', self::text( 'payment_methods_failed' ) );
			}
			$method = $view['methods'][ (string) $payment_method ];
			if ( $method['expired'] ) {
				return new WP_Error( 'expired', self::text( 'payment_methods_use_expired' ) );
			}
			$set = self::set_default( $user, (string) $payment_method, $method, $view );
			if ( ! is_wp_error( $set ) ) {
				self::account_card( $user, $method );
			}
			self::forget_view();
			return $set;
		}

		/**
		 * Remove a card from the customer's Stripe customer: one no subscription uses, or one that expired ( its subscriptions move to
		 * $move_to first ).
		 *
		 * @param object $user           ec_user.
		 * @param string $payment_method Stripe id.
		 * @param string $move_to        Another of the customer's cards, for the subscriptions an expired card pays for.
		 * @return array|WP_Error moved ( subscription ids ).
		 */
		public static function remove( $user, $payment_method, $move_to = '' ) {
			$view           = self::view( $user, true );
			$payment_method = (string) $payment_method;
			if ( $view['offline'] || ! isset( $view['methods'][ $payment_method ] ) ) {
				return new WP_Error( 'invalid', self::text( 'payment_methods_failed' ) );
			}
			$method = $view['methods'][ $payment_method ];
			$moved  = array();
			if ( ! empty( $method['uses'] ) ) {
				if ( ! $method['expired'] ) {
					return new WP_Error( 'in_use', self::text( 'payment_methods_remove_in_use' ) );
				}
				$move_to = (string) $move_to;
				if ( '' === $move_to || $move_to === $payment_method || ! isset( $view['methods'][ $move_to ] ) || $view['methods'][ $move_to ]['expired'] ) {
					return new WP_Error( 'move_to', self::text( 'payment_methods_remove_need_card' ) );
				}
				if ( $method['is_default'] ) {
					self::set_default( $user, $move_to, $view['methods'][ $move_to ], $view ); /* before move(), which records the card as their own */
				}
				$result = self::move( $user, $view, $move_to, $view['methods'][ $move_to ], $method['uses'], true );
				if ( ! empty( $result['failed'] ) ) {
					self::forget_view();
					return new WP_Error( 'stripe', self::text( 'payment_methods_failed' ) );
				}
				$moved = $result['moved'];
			}
			$gateway = self::gateway();
			if ( 0 === strpos( $payment_method, 'pm_' ) ) {
				$answer = $gateway->api( 'POST', 'payment_methods/' . rawurlencode( $payment_method ) . '/detach' );
			} else {
				$answer = $gateway->api( 'DELETE', 'customers/' . rawurlencode( self::customer_id( $user ) ) . '/sources/' . rawurlencode( $payment_method ) );
			}
			if ( is_wp_error( $answer ) ) {
				self::forget_view();
				return new WP_Error( 'stripe', $answer->get_error_message() );
			}
			/**
			 * A customer removed a card on My Account's Payment methods page.
			 *
			 * @since 6.0.6
			 * @param object $user  ec_user.
			 * @param string $pm    Stripe id.
			 * @param array  $moved Subscriptions moved to another card first.
			 */
			do_action( 'wp_easycart_payment_method_removed', $user, $payment_method, $moved );
			self::forget_view();
			return array( 'moved' => $moved );
		}

		/**
		 * Bill some of the customer's subscriptions to a card ( only the ones the customer may change and that bill another card ).
		 *
		 * @param object     $user             ec_user.
		 * @param array      $view             view().
		 * @param string     $payment_method   Stripe id.
		 * @param array|null $card             Its card.
		 * @param array      $subscription_ids Subscriptions.
		 * @param bool       $all              Every one given, also one that bills this card through the default.
		 * @return array moved, failed.
		 */
		private static function move( $user, $view, $payment_method, $card, $subscription_ids, $all = false ) {
			$rows = array();
			foreach ( array_unique( array_map( 'intval', (array) $subscription_ids ) ) as $id ) {
				if ( ! isset( $view['subscriptions'][ $id ] ) || ! $view['subscriptions'][ $id ]['can_change'] ) {
					continue;
				}
				if ( ! $all && $view['subscriptions'][ $id ]['method'] === $payment_method && ! $view['subscriptions'][ $id ]['on_default'] ) {
					continue; /* it already bills this card */
				}
				$rows[] = $view['subscriptions'][ $id ]['row'];
			}
			if ( empty( $rows ) ) {
				return array(
					'moved'  => array(),
					'failed' => array(),
				);
			}
			$card   = is_array( $card ) ? array_intersect_key( $card, array_flip( array( 'id', 'brand', 'last4', 'exp_month', 'exp_year' ) ) ) : null;
			$result = wp_easycart_subscription_cards::apply( self::gateway(), $rows, $payment_method, $card, $user );
			return array(
				'moved'  => $result['updated'],
				'failed' => $result['failed'],
			);
		}

		/**
		 * Make a card the Stripe customer's default ( invoice_settings.default_payment_method ) and record it on the subscriptions that
		 * bill the default.
		 *
		 * @param object     $user           ec_user.
		 * @param string     $payment_method Stripe id.
		 * @param array|null $card           Its card.
		 * @param array      $view           view() before the change.
		 * @return true|WP_Error
		 */
		private static function set_default( $user, $payment_method, $card, $view ) {
			$answer = self::gateway()->api( 'POST', 'customers/' . rawurlencode( self::customer_id( $user ) ), array( 'invoice_settings' => array( 'default_payment_method' => (string) $payment_method ) ) );
			if ( is_wp_error( $answer ) ) {
				return new WP_Error( 'stripe', $answer->get_error_message() );
			}
			if ( is_array( $card ) ) {
				foreach ( $view['subscriptions'] as $id => $subscription ) {
					if ( ! empty( $subscription['on_default'] ) ) {
						wp_easycart_subscription_cards::record(
							$id,
							array(
								'id'        => wp_easycart_subscription_cards::CUSTOMER . $payment_method,
								'brand'     => $card['brand'],
								'last4'     => $card['last4'],
								'exp_month' => (int) $card['exp_month'],
								'exp_year'  => (int) $card['exp_year'],
							)
						);
					}
				}
			}
			/**
			 * A customer's default card changed on My Account's Payment methods page.
			 *
			 * @since 6.0.6
			 * @param object $user ec_user.
			 * @param string $pm   Stripe id.
			 */
			do_action( 'wp_easycart_payment_method_default_changed', $user, (string) $payment_method );
			return true;
		}

		/**
		 * The account's last card ( ec_user.default_card_* ), which older pages and receipts read.
		 *
		 * @param object $user ec_user.
		 * @param array  $card A card.
		 */
		private static function account_card( $user, $card ) {
			if ( ! is_object( $user ) || empty( $user->user_id ) || ! class_exists( 'ec_credit_card' ) ) {
				return;
			}
			$ec_db = new ec_db();
			$ec_db->update_user_default_card( $user, new ec_credit_card( $card['brand'], '', $card['last4'], $card['exp_month'], $card['exp_year'], '' ) );
		}

		/**
		 * Forget the views worked out this request.
		 */
		public static function forget_view() {
			self::$views = array();
		}

		/* ------------------------------------------------------------------ drawing */

		/**
		 * The list ( ec_account_payment_methods_list.php, a store's copy first ).
		 *
		 * @param object $user ec_user.
		 * @param array  $args notice ( a result: array( text, tone ) ), context ( account | elementor ), show_uses ( list the
		 *                     subscriptions each card pays for ), action_style ( button | link ), none ( the empty text ), sample
		 *                     ( the Elementor editor's cards ), uid ( the ids' prefix, kept when a change draws the list again ).
		 * @return string HTML.
		 */
		public static function render( $user, $args = array() ) {
			static $count = 0;
			$args         = wp_parse_args(
				$args,
				array(
					'notice'       => null,
					'context'      => 'account',
					'show_uses'    => true,
					'action_style' => 'button',
					'none'         => '',
					'sample'       => false,
					'uid'          => '',
				)
			);
			if ( '' === (string) $args['uid'] ) {
				++$count;
				$args['uid'] = 'ec_account_pm_' . $count;
			}
			$view = $args['sample'] ? self::sample_view() : self::view( $user );
			$file = '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_account_payment_methods_list.php';
			if ( ! file_exists( EC_PLUGIN_DATA_DIRECTORY . $file ) ) {
				$file = '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_account_payment_methods_list.php';
				$file = file_exists( EC_PLUGIN_DIRECTORY . $file ) ? EC_PLUGIN_DIRECTORY . $file : EC_PLUGIN_DIRECTORY . '/design/layout/base-responsive-v3/ec_account_payment_methods_list.php';
			} else {
				$file = EC_PLUGIN_DATA_DIRECTORY . $file;
			}
			$ec_pm_view = $view;
			$ec_pm_args = $args;
			$ec_pm_user = $user;
			ob_start();
			include $file;
			return (string) ob_get_clean();
		}

		/**
		 * Cards for the Elementor editor's sample customer.
		 *
		 * @return array view()'s shape.
		 */
		public static function sample_view() {
			$year               = (int) gmdate( 'Y' );
			$visa               = self::method(
				array(
					'id'        => 'pm_sample_visa',
					'brand'     => 'visa',
					'last4'     => '4242',
					'exp_month' => 4,
					'exp_year'  => $year + 2,
				),
				2
			);
			$mc                 = self::method(
				array(
					'id'        => 'pm_sample_mastercard',
					'brand'     => 'mastercard',
					'last4'     => '4444',
					'exp_month' => 1,
					'exp_year'  => $year - 1,
				),
				1
			);
			$visa['is_default'] = true;
			$visa['uses']       = array( 1 );
			$mc['uses']         = array( 2 );
			$subscriptions      = array();
			$money = isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) ? array( $GLOBALS['currency']->get_currency_display( 18 ), $GLOBALS['currency']->get_currency_display( 12 ) ) : array( '$18.00', '$12.00' );
			$every = function_exists( 'wp_easycart_subscription_period_text' ) ? wp_easycart_subscription_period_text( 1, 'M' ) : '/mo';
			foreach ( array(
				1 => array( 'Monthly Coffee Club', 'pm_sample_visa', true, $money[0] ),
				2 => array( 'Tea of the Month', 'pm_sample_mastercard', false, $money[1] ),
			) as $id => $sample ) {
				$subscriptions[ $id ] = array(
					'id'         => $id,
					'title'      => $sample[0],
					'row'        => null,
					'status'     => 'active',
					'failing'    => false,
					'can_change' => true,
					'url'        => '#',
					'card'       => null,
					'method'     => $sample[1],
					'on_default' => $sample[2],
					'details'    => trim( wp_strip_all_tags( $sample[3] . $every ) ),
				);
			}
			return array(
				'methods'       => array(
					'pm_sample_visa'       => $visa,
					'pm_sample_mastercard' => $mc,
				),
				'subscriptions' => $subscriptions,
				'default'       => 'pm_sample_visa',
				'offline'       => false,
				'attention'     => array(
					'expired' => array( 2 ),
					'soon'    => array(),
					'failing' => array(),
				),
			);
		}

		/**
		 * The short mark on a card's tile ( VISA, MC … ).
		 *
		 * @param string $brand Brand key.
		 * @return string
		 */
		public static function brand_mark( $brand ) {
			$marks = array(
				'visa'             => 'VISA',
				'mastercard'       => 'MC',
				'amex'             => 'AMEX',
				'discover'         => 'DISC',
				'diners'           => 'DC',
				'jcb'              => 'JCB',
				'unionpay'         => 'UP',
				'cartes_bancaires' => 'CB',
				'eftpos_au'        => 'EFT',
				'interac'          => 'INT',
				'link'             => 'LINK',
				'sepa_debit'       => 'SEPA',
				'us_bank_account'  => 'ACH',
				'bacs_debit'       => 'BACS',
				'au_becs_debit'    => 'BECS',
				'acss_debit'       => 'PAD',
			);
			$brand = strtolower( (string) $brand );
			return isset( $marks[ $brand ] ) ? $marks[ $brand ] : strtoupper( substr( preg_replace( '/[^a-z]/', '', $brand ), 0, 4 ) );
		}

		/* ------------------------------------------------------------------ AJAX */

		/**
		 * The AJAX action ec_ajax_account_payment_methods: one change ( do = setup | add | use | default | remove ), answered with the list again.
		 */
		public static function ajax() {
			if ( function_exists( 'wpeasycart_session' ) ) {
				wpeasycart_session()->handle_session();
			}
			if ( ! wp_easycart_payment_methods_guard() ) {
				wp_send_json(
					array(
						'ok'      => false,
						'code'    => 'expired',
						'message' => self::text( 'payment_methods_expired' ),
					)
				);
			}
			$user = isset( $GLOBALS['ec_user'] ) ? $GLOBALS['ec_user'] : null;
			if ( ! is_object( $user ) || empty( $user->user_id ) || (int) $user->user_id !== (int) $GLOBALS['ec_cart_data']->cart_data->user_id || ! self::listed( $user ) ) {
				wp_send_json(
					array(
						'ok'      => false,
						'code'    => 'signed_out',
						'message' => self::text( 'payment_methods_expired' ),
					)
				);
			}
			$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by wp_easycart_payment_methods_guard() above.
			$pm      = isset( $_POST['payment_method'] ) ? preg_replace( '/[^A-Za-z0-9_:]/', '', sanitize_text_field( wp_unslash( $_POST['payment_method'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by wp_easycart_payment_methods_guard() above.
			$move_to = isset( $_POST['move_to'] ) ? preg_replace( '/[^A-Za-z0-9_:]/', '', sanitize_text_field( wp_unslash( $_POST['move_to'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by wp_easycart_payment_methods_guard() above.
			$ids     = ( isset( $_POST['subscription_ids'] ) && is_array( $_POST['subscription_ids'] ) ) ? array_map( 'intval', wp_unslash( $_POST['subscription_ids'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by wp_easycart_payment_methods_guard() above; every id is cast to an integer and kept only when it is one of the customer's own subscriptions.
			$args    = self::posted_args();

			if ( 'setup' === $do ) {
				$secret = self::setup( $user );
				if ( is_wp_error( $secret ) ) {
					wp_send_json(
						array(
							'ok'      => false,
							'code'    => $secret->get_error_code(),
							'message' => $secret->get_error_message(),
						)
					);
				}
				// 6.0.9 ( issue #950 ): the card field has no postal box ( Stripe formats it from the card number, so a US card refused
				// a Canadian postal code ); the account's billing address goes with the card instead.
				wp_send_json(
					array(
						'ok'              => true,
						'client_secret'   => $secret,
						'billing_details' => (object) ( method_exists( 'wp_easycart_subscription_cards', 'billing_details' ) ? wp_easycart_subscription_cards::billing_details( $user ) : array() ),
					)
				);
			}

			if ( 'add' === $do ) {
				$setup  = isset( $_POST['setup_intent'] ) ? sanitize_text_field( wp_unslash( $_POST['setup_intent'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by wp_easycart_payment_methods_guard() above.
				$result = self::add( $user, $setup, $ids, ! empty( $_POST['make_default'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by wp_easycart_payment_methods_guard() above.
				$notice = is_wp_error( $result ) ? array( $result->get_error_message(), 'error' ) : self::moved_notice( array( 'payment_methods_added', 'payment_methods_moved_one', 'payment_methods_moved_many' ), $result, $user );
			} elseif ( 'use' === $do ) {
				$result = self::use_for( $user, $pm, $ids );
				$notice = is_wp_error( $result ) ? array( $result->get_error_message(), 'error' ) : self::moved_notice( array( 'payment_methods_applied', 'payment_methods_applied_one', 'payment_methods_applied' ), $result, $user );
			} elseif ( 'default' === $do ) {
				$result = self::make_default( $user, $pm );
				$notice = is_wp_error( $result ) ? array( $result->get_error_message(), 'error' ) : array( self::text( 'payment_methods_defaulted' ), 'success' );
			} elseif ( 'remove' === $do ) {
				$result = self::remove( $user, $pm, $move_to );
				$notice = is_wp_error( $result ) ? array( $result->get_error_message(), 'error' ) : array( self::text( 'payment_methods_removed' ), 'success' );
			} else {
				$result = new WP_Error( 'invalid', '' );
				$notice = array( self::text( 'payment_methods_failed' ), 'error' );
			}
			self::forget_view();
			$args['notice'] = $notice;
			wp_send_json(
				array(
					'ok'      => ! is_wp_error( $result ),
					'code'    => is_wp_error( $result ) ? $result->get_error_code() : 'ok',
					'message' => $notice[0],
					'html'    => self::render( $user, $args ),
				)
			);
		}

		/**
		 * The drawing choices the page sent back ( the Elementor widget's ).
		 *
		 * @return array render()'s args.
		 */
		private static function posted_args() {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- display choices only, read after wp_easycart_payment_methods_guard().
			$context = isset( $_POST['context'] ) ? sanitize_key( wp_unslash( $_POST['context'] ) ) : 'account';
			$style   = isset( $_POST['action_style'] ) ? sanitize_key( wp_unslash( $_POST['action_style'] ) ) : 'button';
			$args    = array(
				'context'      => ( 'elementor' === $context ) ? 'elementor' : 'account',
				'show_uses'    => ! isset( $_POST['show_uses'] ) || '0' !== (string) sanitize_text_field( wp_unslash( $_POST['show_uses'] ) ),
				'action_style' => ( 'link' === $style ) ? 'link' : 'button',
				'none'         => isset( $_POST['none'] ) ? sanitize_text_field( wp_unslash( $_POST['none'] ) ) : '',
				'uid'          => isset( $_POST['uid'] ) ? preg_replace( '/[^a-z0-9_]/', '', sanitize_key( wp_unslash( $_POST['uid'] ) ) ) : '',
			);
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			return $args;
		}

		/**
		 * The words after a card was added or used: how many subscriptions moved, and the ones that did not.
		 *
		 * @param array  $keys   Phrases: none moved, one moved, [count] moved.
		 * @param array  $result moved, failed.
		 * @param object $user   ec_user.
		 * @return array text, tone.
		 */
		private static function moved_notice( $keys, $result, $user ) {
			if ( ! empty( $result['failed'] ) ) {
				$titles = array();
				$subs   = self::subscriptions( $user );
				foreach ( $result['failed'] as $id ) {
					$titles[] = isset( $subs[ $id ] ) ? $subs[ $id ]['title'] : '#' . (int) $id;
				}
				return array( wp_easycart_subscription_cards::text( 'subscription_details_card_failed', array( 'titles' => implode( ', ', $titles ) ) ), 'error' );
			}
			$count = count( $result['moved'] );
			if ( $count > 0 ) {
				return array( self::text( ( 1 === $count ) ? $keys[1] : $keys[2], array( 'count' => $count ) ), 'success' );
			}
			return array( self::text( $keys[0] ), 'success' );
		}

		/* ------------------------------------------------------------------ words */

		/**
		 * A phrase ( language sections account_subscriptions and account_navigation ), English when the store's file has none.
		 *
		 * @param string $key  Phrase key.
		 * @param array  $fill token => text.
		 * @return string Plain text.
		 */
		public static function text( $key, $fill = array() ) {
			$english = array(
				'account_navigation_payment_methods_page' => 'Payment methods',
				'payment_methods_intro'                   => 'The cards your subscriptions are billed to.',
				'payment_methods_none'                    => 'You have no saved cards.',
				'payment_methods_default'                 => 'Default',
				'payment_methods_default_hint'            => 'Pays for any subscription without a card of its own.',
				'payment_methods_expired_badge'           => 'Expired',
				'payment_methods_soon_badge'              => 'Expires soon',
				'payment_methods_pays_for'                => 'Pays for',
				'payment_methods_unused'                  => 'Not used by a subscription.',
				'payment_methods_payment_failed'          => 'Payment failed',
				'payment_methods_use'                     => 'Use for subscriptions',
				'payment_methods_use_hint'                => 'Choose the subscriptions this card pays for.',
				'payment_methods_use_save'                => 'Use this card',
				'payment_methods_use_expired'             => 'This card has expired. Add a new card instead.',
				'payment_methods_make_default'            => 'Make default',
				'payment_methods_remove'                  => 'Remove',
				'payment_methods_remove_confirm'          => 'Remove [card]?',
				'payment_methods_remove_move'             => 'Move its subscriptions to',
				'payment_methods_remove_need_card'        => 'Add a new card for the subscriptions this card pays for, then remove it.',
				'payment_methods_remove_in_use'           => 'Move the subscriptions this card pays for to another card before removing it.',
				'payment_methods_remove_button'           => 'Remove card',
				'payment_methods_add'                     => 'Add a card',
				'payment_methods_add_default'             => 'Make this my default card',
				'payment_methods_save'                    => 'Save card',
				'payment_methods_cancel'                  => 'Cancel',
				'payment_methods_added'                   => 'Your card was added.',
				'payment_methods_applied'                 => 'Your subscriptions now use this card.',
				'payment_methods_applied_one'             => 'Your subscription now uses this card.',
				'payment_methods_moved_one'               => 'Your card was saved and 1 subscription now uses it.',
				'payment_methods_moved_many'              => 'Your card was saved and [count] subscriptions now use it.',
				'payment_methods_defaulted'               => 'This card is now your default.',
				'payment_methods_removed'                 => 'The card was removed.',
				'payment_methods_failed'                  => 'That did not work. Please try again.',
				'payment_methods_expired'                 => 'Your session has ended. Please reload the page and try again.',
				'payment_methods_offline'                 => 'We could not reach the payment service, so these are the cards your subscriptions last used. Please try again in a few minutes to make changes.',
				'payment_methods_attention_expired'       => 'A card your subscriptions use has expired. Add a new card to keep them going.',
				'payment_methods_attention_soon'          => 'A card your subscriptions use expires soon. Add a new card to keep them going.',
				'payment_methods_attention_failing'       => 'A subscription payment did not go through. Add a new card, or choose another card for it.',
			);
			$section = ( 0 === strpos( $key, 'account_navigation_' ) ) ? 'account_navigation' : 'account_subscriptions';
			$text    = function_exists( 'wp_easycart_language' ) ? trim( (string) wp_easycart_language()->get_text( $section, $key ) ) : '';
			if ( '' === $text ) {
				$text = isset( $english[ $key ] ) ? $english[ $key ] : '';
			}
			foreach ( (array) $fill as $token => $value ) {
				$text = str_replace( '[' . $token . ']', (string) $value, $text );
			}
			return wp_strip_all_tags( $text );
		}
	}

	wp_easycart_payment_methods::init();

endif;

if ( ! function_exists( 'wp_easycart_payment_methods_guard' ) ) {
	/**
	 * The Payment methods page's nonce ( a plain function, so the coding standard's nonce check sees it ).
	 *
	 * @return bool
	 */
	function wp_easycart_payment_methods_guard() {
		return isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), wp_easycart_payment_methods::nonce_action() );
	}
}
