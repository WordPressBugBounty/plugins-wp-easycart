<?php
/**
 * Payments finished on a third party's own page ( PayPal Standard, Skrill, CashFree, Realex, Payment Express PxPay, Nets, 2Checkout,
 * Dwolla, PayFast, Redsys, Netcash Pay Now … ).
 *
 * Checkout saves a third-party order unpaid ( Third Party Pending, no stock taken ) and sends the shopper away. What the third party
 * says afterwards ( a notification, or the shopper's return ) marks it paid here, and only here: the order must still be waiting, must
 * have been placed with that third party, and the amount and currency must be the order's. It is then marked paid once, under the
 * order's lock, by wp_easycart_order_pay::mark_paid() ( stock for the lines still waiting, a paid status, the paid hooks, the
 * timeline, the receipt and the gift cards ), so a notification and a return that arrive together, or a notification sent again,
 * never take stock or send the receipt twice. Anything that does not fit is left as it is, with a note on the order for the merchant.
 *
 * A third party whose signed answer does not cover the order it names ( 2Checkout's sale, Dwolla's checkout ) claims its payment id
 * ( paid() claim ): one payment pays one order. A posted return to the order confirmation, which carries no cart cookie, is opened again
 * as a plain visit ( return_post() ).
 *
 * @package WP EasyCart
 * @since   6.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_third_party_payment' ) ) :

	/**
	 * Marks third-party orders paid ( or refused ) from what the third party said.
	 */
	class wp_easycart_third_party_payment {

		/**
		 * The statuses a third-party order waits for its payment in: Order Started, Card Denied ( a refused try ), Third Party
		 * Pending, Third Party Error.
		 *
		 * @var int[]
		 */
		const AWAITING = array( 5, 7, 8, 9 );

		/**
		 * Third-party gateways that can no longer take a payment ( 6.0.6, Matt 2026-10-23 ): key => name.
		 *
		 * Checkout treats a store still set to one as having no third-party gateway ( gateway() ), so shoppers see the store's other
		 * ways to pay instead of a payment page that cannot take their money; Settings › Payments, Store Status and a notice on
		 * WP EasyCart screens tell the store ( wp_easycart_admin_payment_v2::retired_gateways() ). The saved choice is kept ( saved() ),
		 * their classes stay and Dwolla's return ( wp_easycart_dwolla_return() ) still answers, so nothing breaks on a store set to one.
		 *
		 * Dwolla: the off-site gateway this connection posts to ( Dwolla's v1 API ) was switched off on 2019-01-07.
		 * PayPal Advanced: its Payflow Link form was made from the cart before any order existed, in PayPal's test mode, and nothing read
		 * PayPal's answer, so it could never make or pay an order ( while chosen it was also the classic payment step's only choice ).
		 *
		 * @since 6.0.6
		 * @return array gateway key => name.
		 */
		public static function retired() {
			$retired = array(
				'dwolla_thirdparty' => 'Dwolla',
				'paypal_advanced'   => 'PayPal Advanced',
			);
			/**
			 * Third-party gateways checkout no longer offers ( key => name ).
			 *
			 * @since 6.0.6
			 * @param array $retired
			 */
			$retired = apply_filters( 'wp_easycart_third_party_retired', $retired );
			$clean   = array();
			foreach ( (array) $retired as $key => $name ) {
				$key = strtolower( trim( (string) $key ) );
				if ( '' !== $key && '0' !== $key ) {
					$clean[ $key ] = (string) $name;
				}
			}
			return $clean;
		}

		/**
		 * Whether a third-party gateway key is retired ( retired() ).
		 *
		 * @since 6.0.6
		 * @param string $key Gateway key ( ec_option_payment_third_party ).
		 * @return bool
		 */
		public static function is_retired( $key ) {
			$key = (string) $key;
			return '' !== $key && '0' !== $key && array_key_exists( $key, self::retired() );
		}

		/**
		 * The third-party gateway the store saved ( ec_option_payment_third_party as stored, a retired one too ).
		 *
		 * @since 6.0.6
		 * @return string
		 */
		public static function saved() {
			return (string) get_option( 'ec_option_payment_third_party' );
		}

		/**
		 * The third-party gateway checkout uses: the saved one, or '0' ( none ) while that is retired. Read this, never the option,
		 * wherever checkout decides what to offer or what to build ( ec_cartpage::use_third_party(), ec_payment ).
		 *
		 * @since 6.0.6
		 * @return string
		 */
		public static function gateway() {
			$saved = self::saved();
			return self::is_retired( $saved ) ? '0' : $saved;
		}

		/**
		 * The order as these checks read it ( with whether its status counts as paid ).
		 *
		 * @param int $order_id Order.
		 * @return object|null order_id, user_id, orderstatus_id, payment_method, grand_total, tip_total, fee_total ( its Flex-Fees,
		 *                     ec_order_fee ), is_approved.
		 */
		public static function order( $order_id ) {
			global $wpdb;
			$order_id = (int) $order_id;
			if ( $order_id <= 0 ) {
				return null;
			}
			$order = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_order.order_id, ec_order.user_id, ec_order.orderstatus_id, ec_order.payment_method, ec_order.grand_total, ec_order.tip_total, ec_orderstatus.is_approved FROM ec_order LEFT JOIN ec_orderstatus ON ec_orderstatus.status_id = ec_order.orderstatus_id WHERE ec_order.order_id = %d', $order_id ) );
			if ( ! $order ) {
				return null;
			}
			$order->fee_total = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM( fee_total ) FROM ec_order_fee WHERE order_id = %d', $order_id ) );
			return $order;
		}

		/**
		 * Is the order still waiting for its payment?
		 *
		 * @param object|null $order Order ( order() ).
		 * @return bool
		 */
		public static function awaiting( $order ) {
			return is_object( $order ) && ! (int) $order->is_approved && in_array( (int) $order->orderstatus_id, self::AWAITING, true );
		}

		/**
		 * Was the order placed with one of these third parties ( ec_order.payment_method holds the third party's key )?
		 *
		 * @param object|null     $order    Order ( order() ).
		 * @param string|string[] $gateways Third party keys, e.g. 'paypal', 'skrill'.
		 * @return bool
		 */
		public static function placed_with( $order, $gateways ) {
			return is_object( $order ) && in_array( (string) $order->payment_method, array_map( 'strval', (array) $gateways ), true );
		}

		/**
		 * Units on the order's lines ( a third party's line prices are rounded per unit, so totals can differ by a cent a unit ).
		 *
		 * @param int $order_id Order.
		 * @return int
		 */
		public static function units( $order_id ) {
			global $wpdb;
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM( quantity ) FROM ec_orderdetail WHERE order_id = %d', (int) $order_id ) );
		}

		/**
		 * Mark a third-party order paid, once, from what the third party said was paid.
		 *
		 * @param int   $order_id Order.
		 * @param array $args {
		 *     What the third party said.
		 *
		 *     @type string|string[] $gateway       Required. The third party key(s) the order must have been placed with ( payment_method ).
		 *     @type string          $label         Its name for the merchant, e.g. 'PayPal'. Default: the gateway.
		 *     @type float|string    $amount        Required. The amount the third party says was paid.
		 *     @type string          $currency      The currency it was paid in ( '' = the third party did not say ).
		 *     @type string          $expect_currency The currency the order was sent in ( '' = not checked ).
		 *     @type float           $expected      The amount the order was sent for. Default: the order's grand total.
		 *     @type float           $minimum       The least that counts as paid. Default: expected less tolerance.
		 *     @type float           $maximum       The most that counts as paid. Default: expected plus tolerance.
		 *     @type float           $tolerance     Default 0.005 ( to the cent ).
		 *     @type bool            $amount_in_store Whether the amount is in the store's currency ( it is then shown on the timeline ). Default true.
		 *     @type string          $reference     The third party's payment id ( timeline ).
		 *     @type bool            $claim         The reference names one payment, which pays one order: it is kept as the order's
		 *                                          gateway_transaction_id, and refused when another order of that third party holds it
		 *                                          ( for a signed answer that does not cover the order it names: 2Checkout's sale,
		 *                                          Dwolla's checkout ). Default false.
		 *     @type string          $date          The date it was paid ( Y-m-d ), for the timeline.
		 * }
		 * @return bool|WP_Error True when marked paid now; false when it was paid already ( nothing changed ); a WP_Error saying why it
		 *                       was not ( code wpec_mark_paid_busy: another request holds the order, so the third party should try again ).
		 */
		public static function paid( $order_id, $args = array() ) {
			$args     = wp_parse_args(
				(array) $args,
				array(
					'gateway'         => '',
					'label'           => '',
					'amount'          => null,
					'currency'        => '',
					'expect_currency' => '',
					'expected'        => null,
					'minimum'         => null,
					'maximum'         => null,
					'tolerance'       => 0.005,
					'amount_in_store' => true,
					'reference'       => '',
					'claim'           => false,
					'date'            => '',
				)
			);
			$order_id = (int) $order_id;
			$gateways = array_filter( array_map( 'strval', (array) $args['gateway'] ) );
			$label    = ( '' !== (string) $args['label'] ) ? (string) $args['label'] : (string) reset( $gateways );
			$order    = self::order( $order_id );

			if ( ! $order ) {
				return self::refuse( 0, $label, 'wpec_third_party_order', __( 'No order matches this payment.', 'wp-easycart' ), false );
			}
			if ( ! $gateways || ! self::placed_with( $order, $gateways ) ) {
				/* translators: 1: the third party, e.g. PayPal; 2: the order's payment method. */
				return self::refuse( $order_id, $label, 'wpec_third_party_gateway', sprintf( __( '%1$s said a payment for this order went through, but the order was placed with another payment method ( %2$s ), so it was not marked paid.', 'wp-easycart' ), $label, (string) $order->payment_method ), true );
			}
			if ( (int) $order->is_approved ) {
				return false; /* paid already: a notification sent again, or the shopper's return after it */
			}
			if ( in_array( (int) $order->orderstatus_id, array( 16, 19 ), true ) ) {
				/* translators: %s: the third party, e.g. PayPal. */
				return self::refuse( $order_id, $label, 'wpec_third_party_closed', sprintf( __( '%s says this order was paid, but it was refunded or cancelled first, so it was not marked paid. Check the payment and refund it there if it should not have been taken.', 'wp-easycart' ), $label ), true );
			}
			if ( ! self::awaiting( $order ) ) {
				/* translators: %s: the third party, e.g. PayPal. */
				return self::refuse( $order_id, $label, 'wpec_third_party_status', sprintf( __( '%s says this order was paid, but its status was changed while it waited, so it was not marked paid. Check the payment and mark the order paid if it is right.', 'wp-easycart' ), $label ), true );
			}
			if ( '' !== (string) $args['expect_currency'] && '' !== (string) $args['currency'] && strtoupper( (string) $args['currency'] ) !== strtoupper( (string) $args['expect_currency'] ) ) {
				/* translators: 1: the third party; 2: the currency it was paid in; 3: the currency the order was sent in. */
				return self::refuse( $order_id, $label, 'wpec_third_party_currency', sprintf( __( '%1$s says this order was paid in %2$s, but it was sent in %3$s, so it was not marked paid. Check the payment and mark the order paid if it is right.', 'wp-easycart' ), $label, strtoupper( (string) $args['currency'] ), strtoupper( (string) $args['expect_currency'] ) ), true );
			}
			if ( null === $args['amount'] || '' === (string) $args['amount'] || ! is_numeric( $args['amount'] ) ) {
				/* translators: %s: the third party, e.g. PayPal. */
				return self::refuse( $order_id, $label, 'wpec_third_party_amount', sprintf( __( '%s did not say how much was paid, so the order was not marked paid.', 'wp-easycart' ), $label ), true );
			}
			$amount    = round( (float) $args['amount'], 2 );
			$expected  = ( null !== $args['expected'] ) ? (float) $args['expected'] : (float) $order->grand_total;
			$tolerance = max( 0.0, (float) $args['tolerance'] );
			$minimum   = ( null !== $args['minimum'] ) ? (float) $args['minimum'] : $expected - $tolerance;
			$maximum   = ( null !== $args['maximum'] ) ? (float) $args['maximum'] : $expected + $tolerance;
			if ( $amount < round( $minimum, 2 ) - 0.0001 || $amount > round( $maximum, 2 ) + 0.0001 ) {
				/* translators: 1: the third party; 2: the amount paid; 3: the amount the order was sent for. */
				return self::refuse( $order_id, $label, 'wpec_third_party_amount', sprintf( __( '%1$s says %2$s was paid for this order, but it was sent for %3$s, so it was not marked paid. Check the payment and mark the order paid if it is right.', 'wp-easycart' ), $label, self::money( $amount, $args['currency'] ), self::money( $expected, $args['expect_currency'] ) ), true );
			}
			if ( ! class_exists( 'wp_easycart_order_pay' ) || ! method_exists( 'wp_easycart_order_pay', 'mark_paid' ) ) {
				return new WP_Error( 'wpec_third_party_unavailable', 'wp_easycart_order_pay::mark_paid() is not loaded.' );
			}
			$claimed = false;
			if ( $args['claim'] ) {
				$claimed = self::claim( $order_id, $gateways, (string) $args['reference'] );
				if ( is_wp_error( $claimed ) ) {
					/* translators: %s: the third party, e.g. 2Checkout. */
					return self::refuse( $order_id, $label, $claimed->get_error_code(), ( 'wpec_third_party_claimed' === $claimed->get_error_code() ) ? sprintf( __( '%s says this order was paid, but that payment already paid another order of this store, so this order was not marked paid. Check the payment and mark the order paid if it is right.', 'wp-easycart' ), $label ) : $claimed->get_error_message(), 'wpec_third_party_claimed' === $claimed->get_error_code() );
				}
			}
			$marked = wp_easycart_order_pay::mark_paid(
				$order_id,
				array(
					'source'       => sanitize_key( (string) reset( $gateways ) ),
					'source_label' => $label,
					'status'       => 10, /* Third Party Approved */
					'reference'    => (string) $args['reference'],
					'amount'       => $args['amount_in_store'] ? $amount : '',
					'date'         => (string) $args['date'],
				)
			);
			if ( true === $marked ) {
				/**
				 * A third-party order was marked paid from what its third party said ( wp_easycart_third_party_payment::paid() ).
				 *
				 * @since 6.0.6
				 * @param int   $order_id Order.
				 * @param array $args     gateway, label, amount, currency, reference …
				 */
				do_action( 'wp_easycart_third_party_paid', $order_id, $args );
			} elseif ( is_wp_error( $marked ) ) {
				self::log( $order_id, $label, $marked->get_error_message(), true );
				if ( is_string( $claimed ) ) {
					self::unclaim( $order_id, (string) $args['reference'], $claimed ); /* not paid now: the payment is free for the order it belongs to */
				}
			}
			return $marked;
		}

		/**
		 * Keep a third party's payment id on the order it pays ( ec_order.gateway_transaction_id ), unless another order of that third
		 * party holds it: one payment pays one order, however often its answer is sent, and with whatever order number.
		 *
		 * @param int      $order_id  Order.
		 * @param string[] $gateways  The third party keys ( payment_method ).
		 * @param string   $reference Its payment id ( a sale, a checkout ).
		 * @return string|WP_Error The order's gateway_transaction_id before ( to put back if it is not marked paid ); why not.
		 */
		private static function claim( $order_id, $gateways, $reference ) {
			global $wpdb;
			$reference = substr( trim( (string) $reference ), 0, 255 );
			if ( '' === $reference ) {
				return new WP_Error( 'wpec_third_party_reference', __( 'The payment did not say which payment it was, so the order was not marked paid.', 'wp-easycart' ) );
			}
			$lock   = 'wpec_tp_ref_' . md5( implode( ',', (array) $gateways ) . '|' . $reference );
			$locked = ( '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 10 )', $lock ) ) );
			if ( ! $locked ) {
				return new WP_Error( 'wpec_mark_paid_busy', __( 'The order is being updated. Try again in a moment.', 'wp-easycart' ) );
			}
			$in    = implode( ', ', array_fill( 0, count( $gateways ), '%s' ) );
			$other = (int) $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM ec_order WHERE gateway_transaction_id = %s AND order_id <> %d AND payment_method IN ( {$in} ) LIMIT 1", array_merge( array( $reference, (int) $order_id ), array_values( (array) $gateways ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in is placeholders only; the values go as one array.
			if ( $other ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
				return new WP_Error( 'wpec_third_party_claimed', sprintf( 'The payment %1$s already paid order %2$d.', $reference, $other ) );
			}
			$before = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT gateway_transaction_id FROM ec_order WHERE order_id = %d', (int) $order_id ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET gateway_transaction_id = %s WHERE order_id = %d', $reference, (int) $order_id ) );
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
			return $before;
		}

		/**
		 * Put back the order's gateway_transaction_id after a claim that did not mark it paid.
		 *
		 * @param int    $order_id  Order.
		 * @param string $reference The payment id claim() kept.
		 * @param string $before    What it held before.
		 * @return void
		 */
		private static function unclaim( $order_id, $reference, $before ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET gateway_transaction_id = %s WHERE order_id = %d AND gateway_transaction_id = %s', (string) $before, (int) $order_id, substr( trim( (string) $reference ), 0, 255 ) ) );
		}

		/**
		 * The order a third party's payment id was kept on by paid() ( its claim ), for a later notice about that payment ( a refund ).
		 *
		 * @param string|string[] $gateways  The third party keys ( payment_method ).
		 * @param string          $reference Its payment id.
		 * @return int Order, 0 for none.
		 */
		public static function order_for_reference( $gateways, $reference ) {
			global $wpdb;
			$gateways  = array_values( array_filter( array_map( 'strval', (array) $gateways ) ) );
			$reference = substr( trim( (string) $reference ), 0, 255 );
			if ( ! $gateways || '' === $reference ) {
				return 0;
			}
			$in = implode( ', ', array_fill( 0, count( $gateways ), '%s' ) );
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM ec_order WHERE gateway_transaction_id = %s AND payment_method IN ( {$in} ) ORDER BY order_id LIMIT 1", array_merge( array( $reference ), $gateways ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in is placeholders only; the values go as one array.
		}

		/**
		 * The third party refused the payment ( declined, failed, expired ): a waiting order goes to Card Denied with a note. A paid
		 * or closed order is left alone.
		 *
		 * @param int    $order_id Order.
		 * @param string $label    The third party's name, e.g. 'PayPal'.
		 * @param string $reason   What it said, for the note ( '' for none ).
		 * @param int    $status   The status to set. Default 7 ( Card Denied ).
		 * @return bool Whether the order was changed.
		 */
		public static function failed( $order_id, $label, $reason = '', $status = 7 ) {
			$order = self::order( $order_id );
			if ( ! self::awaiting( $order ) ) {
				return false;
			}
			if ( (int) $status !== (int) $order->orderstatus_id ) {
				$db = new ec_db();
				$db->update_order_status( (int) $order_id, (int) $status );
			}
			/* translators: 1: the third party, e.g. PayPal; 2: what it said. */
			self::note( $order_id, ( '' !== (string) $reason ) ? sprintf( __( '%1$s did not take the payment for this order ( %2$s ). No payment was taken.', 'wp-easycart' ), $label, $reason ) : sprintf( __( '%s did not take the payment for this order. No payment was taken.', 'wp-easycart' ), $label ) );
			return true;
		}

		/**
		 * A third party's posted return to the order confirmation ( PayPal Standard's auto-return, CashFree, Pay Now ) is opened again as a
		 * plain visit: the post comes from the third party's site, so the browser sends no SameSite=Lax cart cookie with it, and the
		 * confirmation could not find the shopper's order ( it drew the cart ). A 303 to the same address makes the browser come back with
		 * a GET, which carries the cookie. Runs first on init, before anything reads the request or starts a session ( a request with no
		 * cookie that reached the session would be given a new one, replacing the shopper's ). The payment is marked paid by the third
		 * party's notification ( paid() ), never by this.
		 *
		 * @since 6.0.6
		 * @return void
		 */
		public static function return_post() {
			if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
				return;
			}
			$url = self::return_post_target();
			if ( '' === $url ) {
				return;
			}
			nocache_headers();
			wp_safe_redirect( $url, 303 );
			exit;
		}

		/**
		 * Where return_post() sends this request again: '' to let it through ( not a cookie-less post to the order confirmation ).
		 *
		 * @since 6.0.6
		 * @return string The same address on this site, or ''.
		 */
		public static function return_post_target() {
			// phpcs:disable WordPress.Security.NonceVerification -- read-only routing: nothing is saved, the shopper's browser opens the same address again.
			$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
			$page   = isset( $_GET['ec_page'] ) ? sanitize_key( wp_unslash( $_GET['ec_page'] ) ) : '';
			$cookie = class_exists( 'wpeasycart_session' ) ? wpeasycart_session::COOKIE_NAME : 'ec_cart_id';
			$own    = isset( $_POST['ec_cart_form_action'] ) || isset( $_POST['ec_account_form_action'] ) || isset( $_POST['ec_form_action'] );
			$rest   = isset( $_GET['rest_route'] );
			$uri    = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification
			if ( 'POST' !== $method || 'checkout_success' !== $page || isset( $_COOKIE[ $cookie ] ) || $own || $rest || '' === $uri || '/' !== substr( $uri, 0, 1 ) || false !== strpos( $uri, '/wp-json/' ) ) {
				return '';
			}
			/**
			 * Whether a third party's cookie-less post to the order confirmation is opened again as a plain visit.
			 *
			 * @since 6.0.6
			 * @param bool $bounce Default true.
			 */
			if ( ! apply_filters( 'wp_easycart_third_party_return_post_bounce', true ) ) {
				return '';
			}
			$home = wp_parse_url( home_url() );
			if ( empty( $home['host'] ) ) {
				return '';
			}
			return ( empty( $home['scheme'] ) ? 'http' : $home['scheme'] ) . '://' . $home['host'] . ( empty( $home['port'] ) ? '' : ':' . $home['port'] ) . $uri;
		}

		/**
		 * Leave the merchant a note on the order ( a staff comment on the order screen ).
		 *
		 * @param int    $order_id Order.
		 * @param string $text     Note.
		 * @return void
		 */
		public static function note( $order_id, $text ) {
			if ( (int) $order_id > 0 && function_exists( 'wp_easycart_order_note' ) ) {
				wp_easycart_order_note( (int) $order_id, $text, 'WP EasyCart' );
			}
		}

		/**
		 * A line in the gateway log ( Settings › Payment's log, kept while the gateway log is on ).
		 *
		 * @param int    $order_id Order ( 0 for none ).
		 * @param string $label    The third party's name.
		 * @param string $text     What happened.
		 * @param bool   $error    Logged as an error.
		 * @return void
		 */
		public static function log( $order_id, $label, $text, $error = false ) {
			if ( class_exists( 'ec_db_admin' ) ) {
				$db = new ec_db_admin();
				$db->insert_response( (int) $order_id, $error ? 1 : 0, (string) $label, (string) $text );
			}
		}

		/**
		 * Refuse: the gateway log and ( with an order ) a note for the merchant.
		 *
		 * @param int    $order_id Order ( 0 for none ).
		 * @param string $label    The third party's name.
		 * @param string $code     WP_Error code.
		 * @param string $text     Why.
		 * @param bool   $note     Leave the note on the order.
		 * @return WP_Error
		 */
		private static function refuse( $order_id, $label, $code, $text, $note ) {
			self::log( $order_id, $label, $text, true );
			if ( $note ) {
				self::note( $order_id, $text );
			}
			return new WP_Error( $code, $text );
		}

		/**
		 * An amount for a note: the store's money, or the number and the currency code it was paid in.
		 *
		 * @param float  $amount   Amount.
		 * @param string $currency Currency code ( '' = the store's ).
		 * @return string
		 */
		private static function money( $amount, $currency ) {
			if ( '' !== (string) $currency ) {
				return number_format( (float) $amount, 2, '.', '' ) . ' ' . strtoupper( (string) $currency );
			}
			if ( isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) && method_exists( $GLOBALS['currency'], 'get_currency_display' ) ) {
				return wp_strip_all_tags( html_entity_decode( (string) $GLOBALS['currency']->get_currency_display( (float) $amount ), ENT_QUOTES, 'UTF-8' ) );
			}
			return number_format( (float) $amount, 2, '.', '' );
		}
	}

	add_action( 'init', array( 'wp_easycart_third_party_payment', 'return_post' ), 0 );

endif;
