<?php
/**
 * WP EasyCart: a booking's deposit ( 6.0.8, bookings PR 7, D17 ).
 *
 * A booking product can take part of its price at checkout and the rest by a due date. WP EasyCart PRO decides the parts as it holds
 * the time and keeps them on the booking ( details `deposit`: now, later, due_at UTC, autocharge, let_go ). This class is the seam
 * every order needs, so it works without WP EasyCart PRO for bookings already made ( D2 ):
 *
 * - the cart's totals take the rest off what checkout charges ( filter wp_easycart_order_totals_due_later ), so every gateway, the
 *   wallets and Bill later ask for the deposit only;
 * - the order placed keeps the plan in its log ( booking-deposit: amount, due, autocharge, let_go, bookings, state waiting );
 * - once the order counts as paid ( what was charged recorded as paid ), its total takes the rest back ( raise(): state raised ), so
 *   the order screen, documents, My Account and the pay link show and collect the balance due;
 * - a booking cancelled lets its part of the balance go ( release() ), and so does WP EasyCart PRO's let-go of an unpaid balance;
 * - the cart line, the totals, the confirmation, the receipt and My Account say what is due and by when.
 *
 * @package WP_EasyCart
 * @since   6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_booking_deposits' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.

	/**
	 * The static class wp_easycart_booking_deposits.
	 */
	class wp_easycart_booking_deposits {

		/** The order log key of an order's deposit plan. */
		const LOG = 'booking-deposit';

		/** Orders read this request: order_id => plan or null. @var array */
		private static $plans = array();

		/**
		 * Hooks.
		 */
		public static function init() {
			add_filter( 'wp_easycart_order_totals_due_later', array( __CLASS__, 'cart_due_later' ), 10, 3 );
			add_action( 'wpeasycart_order_inserted', array( __CLASS__, 'inserted' ), 2, 5 );
			add_action( 'wpeasycart_order_paid', array( __CLASS__, 'raise' ), 50, 1 );
			add_action( 'wpeasycart_order_status_update', array( __CLASS__, 'status_changed' ), 50, 2 );
			add_action( 'wp_easycart_booking_cancelled', array( __CLASS__, 'cancelled' ), 20, 3 );
			add_filter( 'wp_easycart_stripe_payment_intent_data', array( __CLASS__, 'stripe_intent_data' ), 10, 2 );
		}

		/**
		 * Filter wp_easycart_stripe_payment_intent_data: a checkout holding a booking whose rest is charged to the card later keeps the
		 * card for it ( setup_future_usage off_session; the shopper's Stripe customer when signed in ). WP EasyCart PRO charges it on the
		 * due date and, for a guest, makes the customer then.
		 *
		 * @param array  $data   PaymentIntent data.
		 * @param object $totals Totals.
		 * @return array
		 */
		public static function stripe_intent_data( $data, $totals = null ) {
			global $wpdb;
			if ( ! is_array( $data ) || ! empty( $data['setup_future_usage'] ) || ! class_exists( 'wp_easycart_bookings' ) || ! wp_easycart_bookings::ready() ) {
				return $data;
			}
			$session = isset( $GLOBALS['ec_cart_data']->ec_cart_id ) ? (string) $GLOBALS['ec_cart_data']->ec_cart_id : '';
			if ( '' === $session ) {
				return $data;
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT booking_id, product_id, details FROM ec_booking WHERE session_key = %s AND status = 'held'", $session ) ) as $row ) {
				$plan     = self::plan( $row );
				$settings = wp_easycart_bookings::settings( wp_easycart_bookings::product_row( (int) $row->product_id ) );
				$fees     = ! empty( $settings['policy']['no_show']['value'] ) || ! empty( $settings['policy']['late_cancel']['value'] ); /* a no-show or late-cancel fee is charged to the same card */
				if ( ( $plan && $plan['autocharge'] ) || $fees ) {
					$data['setup_future_usage'] = 'off_session';
					$user                       = isset( $GLOBALS['ec_user'] ) ? $GLOBALS['ec_user'] : null;
					if ( empty( $data['customer'] ) && is_object( $user ) && ! empty( $user->user_id ) && ! empty( $user->stripe_customer_id ) ) {
						$data['customer'] = (string) $user->stripe_customer_id;
					}
					break;
				}
			}
			return $data;
		}

		/**
		 * A booking's deposit plan, from its details ( WP EasyCart PRO wrote it as it held the time ).
		 *
		 * @param object $booking Booking.
		 * @return array|null now, later, due_at ( UTC Y-m-d H:i:s ), autocharge, let_go; null for none.
		 */
		public static function plan( $booking ) {
			if ( ! is_object( $booking ) || ! isset( $booking->details ) ) {
				return null;
			}
			$details = json_decode( (string) $booking->details, true );
			$plan    = is_array( $details ) && isset( $details['deposit'] ) && is_array( $details['deposit'] ) ? $details['deposit'] : null;
			if ( ! $plan || ! isset( $plan['later'] ) || (float) $plan['later'] < 0.005 ) {
				return null;
			}
			return array(
				'now'        => round( (float) ( isset( $plan['now'] ) ? $plan['now'] : 0 ), 2 ),
				'later'      => round( (float) $plan['later'], 2 ),
				'due_at'     => isset( $plan['due_at'] ) ? (string) $plan['due_at'] : '',
				'autocharge' => ! empty( $plan['autocharge'] ),
				'let_go'     => ! empty( $plan['let_go'] ),
			);
		}

		/**
		 * The cart's bookings held with a deposit: tempcart id => [ booking, plan ].
		 *
		 * @param ec_cart $cart Cart.
		 * @return array
		 */
		public static function cart_plans( $cart ) {
			$out = array();
			if ( ! class_exists( 'wp_easycart_booking_cart' ) ) {
				return $out;
			}
			foreach ( wp_easycart_booking_cart::cart_lines( $cart ) as $tempcart_id => $booking ) {
				if ( $booking && 'held' === $booking->status ) {
					$plan = self::plan( $booking );
					if ( $plan ) {
						$out[ (int) $tempcart_id ] = array( $booking, $plan );
					}
				}
			}
			return $out;
		}

		/**
		 * Filter wp_easycart_order_totals_due_later: the rest of every booking held with a deposit.
		 *
		 * @param float   $later  So far.
		 * @param ec_cart $cart   Cart.
		 * @param object  $totals Totals.
		 * @return float
		 */
		public static function cart_due_later( $later, $cart, $totals = null ) {
			foreach ( self::cart_plans( $cart ) as $pair ) {
				$later += $pair[1]['later'];
			}
			return $later;
		}

		/**
		 * Action wpeasycart_order_inserted ( 2 ): an order placed with a part due later keeps the plan in its log. The rest is charged
		 * to the card on the due date only when a Stripe card paid the order; anything else pays it by the pay link.
		 *
		 * @param int             $order_id     Order.
		 * @param ec_cart         $cart         Cart.
		 * @param ec_order_totals $totals       Totals.
		 * @param object          $user         Customer.
		 * @param string          $payment_type How it was paid.
		 */
		public static function inserted( $order_id, $cart = null, $totals = null, $user = null, $payment_type = '' ) {
			if ( ! is_object( $totals ) || empty( $totals->due_later_total ) || (float) $totals->due_later_total < 0.005 || ! function_exists( 'wp_easycart_order_log' ) ) {
				return;
			}
			$due        = '';
			$autocharge = true;
			$let_go     = false;
			$ids        = array();
			foreach ( self::cart_plans( $cart ) as $pair ) {
				$ids[] = (int) $pair[0]->booking_id;
				if ( '' !== $pair[1]['due_at'] && ( '' === $due || strcmp( $pair[1]['due_at'], $due ) < 0 ) ) {
					$due = $pair[1]['due_at'];
				}
				$autocharge = $autocharge && $pair[1]['autocharge'];
				$let_go     = $let_go || $pair[1]['let_go'];
			}
			wp_easycart_order_log(
				(int) $order_id,
				self::LOG,
				array(
					'amount'     => round( (float) $totals->due_later_total, 2 ),
					'due'        => $due,
					'autocharge' => $autocharge && $ids && self::card_kept( $payment_type ),
					'let_go'     => $let_go,
					'bookings'   => wp_json_encode( $ids ),
					'state'      => 'waiting',
				)
			);
			unset( self::$plans[ (int) $order_id ] );
		}

		/**
		 * The order was paid by a card Stripe keeps for later ( Bill later, PayPal, a hosted page or Amazon Pay pay the rest by the pay link ).
		 *
		 * @param string $payment_type The order's payment type.
		 * @return bool
		 */
		public static function card_kept( $payment_type ) {
			return 'credit_card' === (string) $payment_type && in_array( (string) get_option( 'ec_option_payment_process_method' ), array( 'stripe', 'stripe_connect' ), true );
		}

		/**
		 * An order's deposit plan, from its log.
		 *
		 * @param int  $order_id Order.
		 * @param bool $fresh    Read it again.
		 * @return array|null log_id, amount ( the rest ), due ( UTC ), autocharge, let_go, bookings ( ids ), state ( waiting: not on the
		 *                    order's total yet | raised | released ), reminded, charged ( WP EasyCart PRO's marks ).
		 */
		public static function for_order( $order_id, $fresh = false ) {
			global $wpdb;
			$order_id = (int) $order_id;
			if ( $order_id <= 0 ) {
				return null;
			}
			if ( ! $fresh && array_key_exists( $order_id, self::$plans ) ) {
				return self::$plans[ $order_id ];
			}
			$log_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT order_log_id FROM ec_order_log WHERE order_id = %d AND order_log_key = %s ORDER BY order_log_id DESC LIMIT 1', $order_id, self::LOG ) );
			if ( $log_id <= 0 ) {
				self::$plans[ $order_id ] = null;
				return null;
			}
			$meta = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT order_log_meta_key AS k, order_log_meta_value AS v FROM ec_order_log_meta WHERE order_log_id = %d', $log_id ) ) as $row ) {
				$meta[ (string) $row->k ] = (string) $row->v;
			}
			$ids                      = json_decode( isset( $meta['bookings'] ) ? $meta['bookings'] : '[]', true );
			self::$plans[ $order_id ] = array(
				'log_id'     => $log_id,
				'amount'     => round( (float) ( isset( $meta['amount'] ) ? $meta['amount'] : 0 ), 2 ),
				'due'        => isset( $meta['due'] ) ? $meta['due'] : '',
				'autocharge' => ! empty( $meta['autocharge'] ),
				'let_go'     => ! empty( $meta['let_go'] ),
				'bookings'   => is_array( $ids ) ? array_map( 'intval', $ids ) : array(),
				'state'      => isset( $meta['state'] ) ? $meta['state'] : 'waiting',
				'reminded'   => isset( $meta['reminded'] ) ? $meta['reminded'] : '',
				'charged'    => isset( $meta['charged'] ) ? $meta['charged'] : '',
			);
			return self::$plans[ $order_id ];
		}

		/**
		 * Set one of a plan's marks ( reminded, charged, state ). With $from, only while it still reads $from ( a claim: true when this
		 * call changed it ).
		 *
		 * @param int         $order_id Order.
		 * @param string      $key      Mark.
		 * @param string      $value    Value.
		 * @param string|null $from     The value it must have now.
		 * @return bool
		 */
		public static function mark( $order_id, $key, $value, $from = null ) {
			global $wpdb;
			$plan = self::for_order( (int) $order_id, true );
			if ( ! $plan ) {
				return false;
			}
			$exists = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_order_log_meta WHERE order_log_id = %d AND order_log_meta_key = %s', $plan['log_id'], $key ) );
			if ( ! $exists ) {
				if ( null !== $from && '' !== $from ) {
					return false;
				}
				$done = (bool) $wpdb->insert(
					'ec_order_log_meta',
					array(
						'order_log_id'         => $plan['log_id'],
						'order_id'             => (int) $order_id,
						'order_log_meta_key'   => $key,
						'order_log_meta_value' => (string) $value,
					)
				);
			} elseif ( null === $from ) {
				$done = false !== $wpdb->query( $wpdb->prepare( 'UPDATE ec_order_log_meta SET order_log_meta_value = %s WHERE order_log_id = %d AND order_log_meta_key = %s', (string) $value, $plan['log_id'], $key ) );
			} else {
				$done = 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE ec_order_log_meta SET order_log_meta_value = %s WHERE order_log_id = %d AND order_log_meta_key = %s AND order_log_meta_value = %s', (string) $value, $plan['log_id'], $key, (string) $from ) );
			}
			unset( self::$plans[ (int) $order_id ] );
			return $done;
		}

		/**
		 * Action wpeasycart_order_paid ( 50, after what was charged is recorded as paid ): the order takes the rest back into its total,
		 * once, so its balance is what is still due.
		 *
		 * @param int $order_id Order.
		 * @return bool Whether this call raised it.
		 */
		public static function raise( $order_id ) {
			global $wpdb;
			$plan = self::for_order( (int) $order_id, true );
			if ( ! $plan || 'waiting' !== $plan['state'] || $plan['amount'] < 0.005 ) {
				return false;
			}
			if ( class_exists( 'wp_easycart_order_payments' ) ) {
				wp_easycart_order_payments::stamp( (int) $order_id ); /* what checkout charged is on record before the total moves */
			}
			if ( ! self::mark( (int) $order_id, 'state', 'raised', 'waiting' ) ) {
				return false;
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET grand_total = grand_total + %s, last_updated = NOW() WHERE order_id = %d', (string) $plan['amount'], (int) $order_id ) );
			self::forget_order( (int) $order_id );
			/**
			 * An order with a deposit took the rest of its bookings' price into its total ( its balance due ).
			 *
			 * @since 6.0.8
			 * @param int   $order_id Order.
			 * @param array $plan     for_order().
			 */
			do_action( 'wp_easycart_booking_deposit_raised', (int) $order_id, $plan );
			return true;
		}

		/**
		 * Action wpeasycart_order_status_update: a status that counts as paid raises it too ( a path that sets the status without
		 * firing wpeasycart_order_paid ).
		 *
		 * @param int $order_id  Order.
		 * @param int $status_id Status.
		 */
		public static function status_changed( $order_id, $status_id = 0 ) {
			global $wpdb;
			$plan = self::for_order( (int) $order_id );
			if ( ! $plan || 'waiting' !== $plan['state'] ) {
				return;
			}
			if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT is_approved FROM ec_orderstatus WHERE status_id = %d', (int) $status_id ) ) ) {
				self::raise( (int) $order_id );
			}
		}

		/**
		 * What an order still owes of its deposit plan ( 0 once paid, released, or never raised ).
		 *
		 * @param int $order_id Order.
		 * @return float
		 */
		public static function due( $order_id ) {
			$plan = self::for_order( (int) $order_id );
			if ( ! $plan || ! in_array( $plan['state'], array( 'raised', 'letting_go' ), true ) || ! class_exists( 'wp_easycart_order_payments' ) ) {
				return 0.0;
			}
			$sum = wp_easycart_order_payments::summary( (int) $order_id );
			return round( max( 0, min( (float) $sum['due'], $plan['amount'] ) ), 2 );
		}

		/**
		 * Let part of the balance go ( a booking cancelled, or WP EasyCart PRO's let-go of a balance not paid in time ): the order's
		 * total comes down by it, never below what was paid.
		 *
		 * @param int    $order_id Order.
		 * @param float  $amount   Amount ( at most what is due ).
		 * @param string $why      cancelled | unpaid | staff.
		 * @return float What was let go.
		 */
		public static function release( $order_id, $amount, $why = 'cancelled' ) {
			global $wpdb;
			$amount = round( min( (float) $amount, self::due( (int) $order_id ) ), 2 );
			if ( $amount < 0.005 ) {
				return 0.0;
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET grand_total = GREATEST( COALESCE( amount_paid, 0 ), grand_total - %s ), last_updated = NOW() WHERE order_id = %d', (string) $amount, (int) $order_id ) );
			$plan = self::for_order( (int) $order_id, true );
			if ( $plan && self::due( (int) $order_id ) < 0.005 ) {
				self::mark( (int) $order_id, 'state', 'released' );
			}
			if ( function_exists( 'wp_easycart_order_log' ) ) {
				wp_easycart_order_log(
					(int) $order_id,
					'booking-deposit-released',
					array(
						'amount' => $amount,
						'why'    => sanitize_key( $why ),
					)
				);
			}
			self::forget_order( (int) $order_id );
			/**
			 * Part of an order's balance was let go.
			 *
			 * @since 6.0.8
			 * @param int    $order_id Order.
			 * @param float  $amount   Amount.
			 * @param string $why      cancelled | unpaid | staff.
			 */
			do_action( 'wp_easycart_booking_deposit_released', (int) $order_id, $amount, $why );
			return $amount;
		}

		/**
		 * Action wp_easycart_booking_cancelled: a cancelled booking's rest is no longer owed.
		 *
		 * @param int    $booking_id Booking.
		 * @param object $booking    Booking.
		 * @param array  $context    The event's.
		 */
		public static function cancelled( $booking_id, $booking = null, $context = array() ) {
			$booking = is_object( $booking ) ? $booking : wp_easycart_bookings::get( (int) $booking_id, true );
			if ( ! $booking || (int) $booking->order_id <= 0 ) {
				return;
			}
			$plan = self::plan( $booking );
			if ( $plan && self::due( (int) $booking->order_id ) >= 0.005 ) {
				self::release( (int) $booking->order_id, $plan['later'], 'cancelled' );
			}
		}

		/**
		 * Forget what was read about an order ( its plan, the order caches ).
		 *
		 * @param int $order_id Order.
		 */
		private static function forget_order( $order_id ) {
			unset( self::$plans[ (int) $order_id ] );
			if ( class_exists( 'wp_easycart_cache' ) && method_exists( 'wp_easycart_cache', 'forget_order' ) ) {
				wp_easycart_cache::forget_order( (int) $order_id );
			}
			if ( class_exists( 'wp_easycart_booking_policy' ) && method_exists( 'wp_easycart_booking_policy', 'forget' ) ) {
				wp_easycart_booking_policy::forget( (int) $order_id );
			}
		}

		/* ---------------------------------------------------------------- Words */

		/**
		 * Money in the store's format, as text.
		 *
		 * @param float $amount Amount.
		 * @return string
		 */
		public static function money( $amount ) {
			return isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) ? wp_strip_all_tags( $GLOBALS['currency']->get_currency_display( (float) $amount ) ) : number_format_i18n( (float) $amount, 2 );
		}

		/**
		 * A due date in the store's words ( "Mon 1 Dec" ).
		 *
		 * @param string $utc UTC Y-m-d H:i:s.
		 * @return string
		 */
		public static function date_text( $utc ) {
			if ( '' === (string) $utc ) {
				return '';
			}
			return wp_date( wp_easycart_bookings::day_format(), strtotime( $utc . ' UTC' ) );
		}

		/**
		 * The cart line's words: "Pay $30.00 now and $90.00 by Mon 1 Dec" ( + "charged to your card" ).
		 *
		 * @param object $booking Booking.
		 * @return string Plain text ( '' without a deposit ).
		 */
		public static function line_text( $booking ) {
			$plan = self::plan( $booking );
			if ( ! $plan ) {
				return '';
			}
			$text = wp_easycart_booking_cart::text(
				$plan['autocharge'] ? 'deposit_line_auto' : 'deposit_line',
				array(
					'now'   => self::money( $plan['now'] ),
					'later' => self::money( $plan['later'] ),
					'date'  => self::date_text( $plan['due_at'] ),
				)
			);
			return wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * What an order still owes and by when, in words ( the confirmation, the receipt, My Account ): '' when nothing is due.
		 *
		 * @param int $order_id Order.
		 * @return string Plain text.
		 */
		public static function due_text( $order_id ) {
			$plan = self::for_order( (int) $order_id );
			if ( ! $plan ) {
				return '';
			}
			$amount = 'waiting' === $plan['state'] ? $plan['amount'] : self::due( (int) $order_id );
			if ( $amount < 0.005 || 'released' === $plan['state'] ) {
				return '';
			}
			$text = wp_easycart_booking_cart::text(
				$plan['autocharge'] ? 'deposit_due_auto' : 'deposit_due',
				array(
					'amount' => self::money( $amount ),
					'date'   => self::date_text( $plan['due'] ),
				)
			);
			return wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * The cart's and checkout's totals rows ( ec_cart_totals.php, before the grand total ): the order's whole total and the part
		 * due later; the grand total that follows is what is paid today.
		 *
		 * @param ec_cartpage $cartpage The page.
		 */
		public static function print_totals_rows( $cartpage ) {
			$totals = is_object( $cartpage ) && isset( $cartpage->order_totals ) ? $cartpage->order_totals : null;
			$later  = is_object( $totals ) && ! empty( $totals->due_later_total ) ? (float) $totals->due_later_total : 0.0;
			$style  = $later < 0.005 ? ' style="display:none;"' : '';
			$money  = function ( $amount ) {
				return isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) ? $GLOBALS['currency']->get_currency_display( $amount, false ) : number_format_i18n( $amount, 2 );
			};
			echo '<div class="ec_cart_price_row ec_cart_due_later_row ec_cart_order_whole_row"' . $style . '><div class="ec_cart_price_row_label">' . wp_kses_post( wp_easycart_booking_cart::text( 'deposit_order_total' ) ) . '</div><div class="ec_cart_price_row_total" id="ec_cart_order_whole">' . esc_html( $money( $later + ( is_object( $totals ) ? (float) $totals->grand_total : 0 ) ) ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $style is fixed markup.
			echo '<div class="ec_cart_price_row ec_cart_due_later_row"' . $style . '><div class="ec_cart_price_row_label">' . wp_kses_post( wp_easycart_booking_cart::text( 'deposit_due_later' ) ) . '</div><div class="ec_cart_price_row_total" id="ec_cart_due_later">' . esc_html( $money( -1 * $later ) ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $style is fixed markup.
		}

		/**
		 * The cart AJAX answer's keys ( ec_get_cart_data() ): what is due later and the whole total.
		 *
		 * @param object $totals ec_order_totals.
		 * @return array due_later, due_later_amt, order_whole.
		 */
		public static function answer( $totals ) {
			$later = is_object( $totals ) && ! empty( $totals->due_later_total ) ? (float) $totals->due_later_total : 0.0;
			$whole = $later + ( is_object( $totals ) ? (float) $totals->grand_total : 0 );
			$money = function ( $amount ) {
				return isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) ? $GLOBALS['currency']->get_currency_display( $amount, false ) : number_format_i18n( $amount, 2 );
			};
			return array(
				'due_later'     => $money( -1 * $later ),
				'due_later_amt' => round( $later, 2 ),
				'order_whole'   => $money( $whole ),
			);
		}
	}

	wp_easycart_booking_deposits::init();

endif;
