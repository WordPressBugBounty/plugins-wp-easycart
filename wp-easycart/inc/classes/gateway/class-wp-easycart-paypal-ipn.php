<?php
/**
 * PayPal Standard's Instant Payment Notifications ( IPN ).
 *
 * PayPal Standard ( the PayPal third party with "PayPal Checkout buttons on your site" off ) sends the shopper to PayPal with the
 * order's id in `custom` and notify_url = ?wpeasycarthook=paypal-webhook. PayPal then posts an IPN there ( a form post, not a JSON
 * webhook event ). Before 6.0.6 that address only read JSON events, so an IPN was answered "No event type match" and every PayPal
 * Standard order stayed at Third Party Pending.
 *
 * An IPN is acted on only after PayPal confirms it ( the whole post sent back with cmd=_notify-validate answers VERIFIED ), for the
 * store's own PayPal email, for an order placed with PayPal, for the amount and currency the order was sent in. The order is then
 * marked paid once ( wp_easycart_third_party_payment::paid() ). Refunds, reversals, holds and refusals PayPal reports are recorded
 * once each ( by their transaction id ).
 *
 * @package WP EasyCart
 * @since   6.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_paypal_ipn' ) ) :

	/**
	 * Reads, confirms and applies PayPal Standard IPNs.
	 */
	class wp_easycart_paypal_ipn {

		/** PayPal's IPN check, live. */
		const LIVE = 'https://ipnpb.paypal.com/cgi-bin/webscr';

		/** PayPal's IPN check, sandbox. */
		const SANDBOX = 'https://ipnpb.sandbox.paypal.com/cgi-bin/webscr';

		/** The gateway log's label. */
		const LABEL = 'PayPal Standard IPN';

		/** The notification log ( wp_easycart_gateway_webhook_claim() ) that stops a status being applied twice. */
		const LOG = 'paypal_ipn';

		/** The txn_type values of a one-time payment ( a subscription, a dispute or money sent another way is not an order's ). */
		const PAYMENT_TYPES = array( 'cart', 'web_accept', 'express_checkout' );

		/**
		 * Is this request body an IPN ( a form post with PayPal Standard's fields ), not a JSON webhook event?
		 *
		 * @param string $body Raw request body.
		 * @return bool
		 */
		public static function is_ipn( $body ) {
			$body = ltrim( (string) $body );
			if ( '' === $body || '{' === $body[0] || '[' === $body[0] ) {
				return false;
			}
			$fields = self::fields( $body );
			return isset( $fields['verify_sign'] ) || isset( $fields['ipn_track_id'] ) || isset( $fields['txn_type'] ) || isset( $fields['payment_status'] );
		}

		/**
		 * The IPN's fields, as PayPal sent them ( the raw body: $_POST is slashed by WordPress ).
		 *
		 * @param string $body Raw request body.
		 * @return string[]
		 */
		public static function fields( $body ) {
			$fields = array();
			parse_str( (string) $body, $fields );
			$out = array();
			foreach ( $fields as $key => $value ) {
				if ( is_scalar( $value ) ) {
					$out[ (string) $key ] = trim( (string) $value );
				}
			}
			return $out;
		}

		/**
		 * Ask PayPal whether it sent this IPN.
		 *
		 * @param string $body Raw request body, exactly as received.
		 * @return string|WP_Error 'VERIFIED', 'INVALID', or why PayPal could not be asked.
		 */
		public static function verify( $body ) {
			$url = get_option( 'ec_option_paypal_use_sandbox' ) ? self::SANDBOX : self::LIVE;
			/**
			 * Where PayPal Standard IPNs are confirmed ( cmd=_notify-validate ).
			 *
			 * @since 6.0.6
			 * @param string $url PayPal's IPN check for the store's mode.
			 */
			$url      = (string) apply_filters( 'wp_easycart_paypal_ipn_verify_url', $url );
			$response = wp_remote_post(
				$url,
				array(
					'body'        => 'cmd=_notify-validate&' . (string) $body,
					'timeout'     => 30,
					'httpversion' => '1.1',
					'headers'     => array(
						'Content-Type' => 'application/x-www-form-urlencoded',
						'Connection'   => 'close',
					),
					'user-agent'  => 'WP EasyCart/' . ( defined( 'EC_CURRENT_VERSION' ) ? str_replace( '_', '.', EC_CURRENT_VERSION ) : '6' ),
				)
			);
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				return new WP_Error( 'wpec_paypal_ipn_http', 'PayPal answered ' . (int) wp_remote_retrieve_response_code( $response ) . '.' );
			}
			$answer = trim( (string) wp_remote_retrieve_body( $response ) );
			if ( 'VERIFIED' === $answer || 'INVALID' === $answer ) {
				return $answer;
			}
			return new WP_Error( 'wpec_paypal_ipn_answer', 'PayPal gave no answer to the IPN check.' );
		}

		/**
		 * Handle one IPN.
		 *
		 * @param string $body Raw request body.
		 * @return array status ( the HTTP status to answer: 503 asks PayPal to send it again ), result ( what was done, for logs and tests ),
		 *               order_id.
		 */
		public static function handle( $body ) {
			$fields   = self::fields( $body );
			$txn_id   = isset( $fields['txn_id'] ) ? preg_replace( '/[^A-Za-z0-9-]/', '', $fields['txn_id'] ) : '';
			$status   = isset( $fields['payment_status'] ) ? $fields['payment_status'] : '';
			$order_id = ( isset( $fields['custom'] ) && ctype_digit( $fields['custom'] ) ) ? (int) $fields['custom'] : 0;
			$summary  = sprintf( 'txn_id %s, txn_type %s, payment_status %s, mc_gross %s %s, custom %s', $txn_id, isset( $fields['txn_type'] ) ? $fields['txn_type'] : '', $status, isset( $fields['mc_gross'] ) ? $fields['mc_gross'] : '', isset( $fields['mc_currency'] ) ? $fields['mc_currency'] : '', isset( $fields['custom'] ) ? $fields['custom'] : '' );

			$verified = self::verify( $body );
			if ( is_wp_error( $verified ) ) {
				/* PayPal could not be asked: answer with an error, so PayPal sends the IPN again later. */
				wp_easycart_third_party_payment::log( $order_id, self::LABEL, 'Not checked with PayPal ( ' . $verified->get_error_message() . ' ): ' . $summary, true );
				return self::result( 503, 'unverified', $order_id );
			}
			if ( 'VERIFIED' !== $verified ) {
				wp_easycart_third_party_payment::log( $order_id, self::LABEL, 'PayPal did not confirm this IPN ( INVALID ), so it was ignored: ' . $summary, true );
				return self::result( 200, 'invalid', $order_id );
			}
			wp_easycart_third_party_payment::log( $order_id, self::LABEL, 'Confirmed by PayPal: ' . $summary, false );

			if ( ! self::for_this_store( $fields ) ) {
				wp_easycart_third_party_payment::log( $order_id, self::LABEL, 'The payment was sent to another PayPal account ( receiver_email ' . ( isset( $fields['receiver_email'] ) ? $fields['receiver_email'] : '' ) . ' ), so it was ignored.', true );
				return self::result( 200, 'receiver', $order_id );
			}

			$txn_type   = isset( $fields['txn_type'] ) ? $fields['txn_type'] : '';
			$money_back = in_array( $status, array( 'Refunded', 'Reversed', 'Canceled_Reversal' ), true );
			if ( ! in_array( $txn_type, self::PAYMENT_TYPES, true ) && ! ( '' === $txn_type && $money_back ) ) {
				/* PayPal Standard subscriptions, disputes, money sent to the account another way: not a checkout order's payment. */
				return self::result( 200, 'ignored', $order_id );
			}

			$order = wp_easycart_third_party_payment::order( $order_id );
			if ( ! $order ) {
				wp_easycart_third_party_payment::log( 0, self::LABEL, 'No order matches this IPN ( custom ' . ( isset( $fields['custom'] ) ? $fields['custom'] : '' ) . ' ).', true );
				return self::result( 200, 'no_order', 0 );
			}

			if ( 'Completed' === $status ) {
				return self::completed( $order, $fields, $txn_id );
			}
			/* Every other status is applied once ( PayPal may send an IPN again ). */
			if ( '' !== $txn_id && ! wp_easycart_gateway_webhook_claim( self::LOG, $txn_id . '-' . strtolower( $status ), $status ) ) {
				return self::result( 200, 'duplicate', $order_id );
			}
			if ( ! wp_easycart_third_party_payment::placed_with( $order, 'paypal' ) ) {
				wp_easycart_third_party_payment::log( $order_id, self::LABEL, 'This order was not placed with PayPal, so the IPN was ignored.', true );
				return self::result( 200, 'gateway', $order_id );
			}
			if ( 'Pending' === $status ) {
				if ( wp_easycart_third_party_payment::awaiting( $order ) ) {
					/* translators: 1: PayPal's payment id; 2: PayPal's reason, e.g. echeck, multi_currency, paymentreview. */
					wp_easycart_third_party_payment::note( $order_id, sprintf( __( 'PayPal is holding payment %1$s for this order ( %2$s ). The order is marked paid when PayPal completes it.', 'wp-easycart' ), $txn_id, isset( $fields['pending_reason'] ) ? $fields['pending_reason'] : '' ) );
				}
				return self::result( 200, 'pending', $order_id );
			}
			if ( in_array( $status, array( 'Denied', 'Failed', 'Expired', 'Voided' ), true ) ) {
				$changed = wp_easycart_third_party_payment::failed( $order_id, 'PayPal', strtolower( $status ) );
				return self::result( 200, $changed ? 'failed' : 'failed_ignored', $order_id );
			}
			if ( 'Refunded' === $status ) {
				return self::refunded( $order, $fields );
			}
			if ( 'Reversed' === $status ) {
				if ( ! in_array( (int) $order->orderstatus_id, array( 9, 16, 19 ), true ) ) {
					$db = new ec_db();
					$db->update_order_status( $order_id, 9 );
					/* translators: %s: PayPal's payment id. */
					wp_easycart_third_party_payment::note( $order_id, sprintf( __( 'PayPal reversed payment %s ( the buyer disputed it or their bank took it back ). Check the case in PayPal before shipping or refunding.', 'wp-easycart' ), isset( $fields['parent_txn_id'] ) ? $fields['parent_txn_id'] : $txn_id ) );
				}
				return self::result( 200, 'reversed', $order_id );
			}
			if ( 'Canceled_Reversal' === $status ) {
				/* translators: %s: PayPal's payment id. */
				wp_easycart_third_party_payment::note( $order_id, sprintf( __( 'PayPal cancelled the reversal of payment %s: the money is back in your account. Set the order’s status again if it should go ahead.', 'wp-easycart' ), isset( $fields['parent_txn_id'] ) ? $fields['parent_txn_id'] : $txn_id ) );
				return self::result( 200, 'reversal_cancelled', $order_id );
			}
			return self::result( 200, 'ignored', $order_id );
		}

		/**
		 * A completed payment: mark the order paid when it is the order's amount and currency.
		 *
		 * @param object $order  Order ( wp_easycart_third_party_payment::order() ).
		 * @param array  $fields IPN fields.
		 * @param string $txn_id PayPal's payment id.
		 * @return array handle()'s answer.
		 */
		private static function completed( $order, $fields, $txn_id ) {
			$expect = self::expected( $order );
			$args   = array(
				'gateway'         => 'paypal',
				'label'           => 'PayPal',
				'amount'          => isset( $fields['mc_gross'] ) ? $fields['mc_gross'] : null,
				'currency'        => isset( $fields['mc_currency'] ) ? strtoupper( $fields['mc_currency'] ) : '',
				'expect_currency' => $expect['currency'],
				'expected'        => $expect['amount'],
				'minimum'         => $expect['minimum'],
				'maximum'         => $expect['maximum'],
				'amount_in_store' => $expect['in_store'],
				'reference'       => $txn_id,
				'date'            => ( isset( $fields['payment_date'] ) && strtotime( $fields['payment_date'] ) ) ? gmdate( 'Y-m-d', (int) strtotime( $fields['payment_date'] ) ) : '',
			);
			$paid   = wp_easycart_third_party_payment::paid( (int) $order->order_id, $args );
			if ( is_wp_error( $paid ) && 'wpec_mark_paid_busy' === $paid->get_error_code() ) {
				return self::result( 503, 'busy', (int) $order->order_id ); /* PayPal sends it again */
			}
			if ( true === $paid ) {
				return self::result( 200, 'paid', (int) $order->order_id );
			}
			return self::result( 200, is_wp_error( $paid ) ? $paid->get_error_code() : 'paid_already', (int) $order->order_id );
		}

		/**
		 * What the order was sent to PayPal for: the currency and the range of totals PayPal can have charged for it.
		 *
		 * The checkout form sends each line's unit price rounded to the cent ( a cent a unit either way ), and no Flex-Fees ( it reads
		 * a fee total the order display does not have ) or tip ( PayPal's cart upload takes no order-level amount ), so anything from
		 * the grand total less those to the grand total counts. A shopper who browsed in another currency ( Use the selected currency )
		 * was charged in it at the rate the order recorded ( wp_easycart_order_currency ), within one per cent.
		 *
		 * @param object $order Order ( wp_easycart_third_party_payment::order() ).
		 * @return array currency, amount, minimum, maximum, in_store ( the amount is in the store's currency ).
		 */
		public static function expected( $order ) {
			$total    = (float) $order->grand_total;
			$extras   = max( 0.0, (float) $order->fee_total ) + max( 0.0, (float) $order->tip_total );
			$rounding = 0.01 * ( wp_easycart_third_party_payment::units( (int) $order->order_id ) + 2 );
			$currency = strtoupper( (string) get_option( 'ec_option_paypal_currency_code' ) );
			$format   = class_exists( 'wp_easycart_order_currency' ) ? wp_easycart_order_currency::format_of( (int) $order->order_id ) : null;
			if ( get_option( 'ec_option_paypal_use_selected_currency' ) && is_array( $format ) && ! empty( $format['shown'] ) && ! empty( $format['rate'] ) && (float) $format['rate'] > 0 ) {
				$rate  = (float) $format['rate'];
				$slack = max( $rounding + 0.02, 0.01 * $total * $rate );
				return array(
					'currency' => strtoupper( (string) $format['shown'] ),
					'amount'   => round( $total * $rate, 2 ),
					'minimum'  => ( $total - $extras ) * $rate - $slack,
					'maximum'  => $total * $rate + $slack,
					'in_store' => false,
				);
			}
			return array(
				'currency' => $currency,
				'amount'   => $total,
				'minimum'  => $total - $extras - $rounding,
				'maximum'  => $total + $rounding,
				'in_store' => true,
			);
		}

		/**
		 * A refund made in PayPal: the order's refund total and status, as the PayPal webhook records one. A refund made from the order
		 * screen has already set them ( Refunded or Partial Refund ), so the IPN that follows it changes nothing.
		 *
		 * @param object $order  Order.
		 * @param array  $fields IPN fields.
		 * @return array handle()'s answer.
		 */
		private static function refunded( $order, $fields ) {
			global $wpdb;
			$order_id = (int) $order->order_id;
			$amount   = isset( $fields['mc_gross'] ) && is_numeric( $fields['mc_gross'] ) ? abs( (float) $fields['mc_gross'] ) : 0.0;
			$status   = (int) $order->orderstatus_id;
			if ( $amount < 0.005 || ! (int) $order->is_approved || in_array( $status, array( 16, 17 ), true ) ) {
				return self::result( 200, 'refund_ignored', $order_id );
			}
			$row      = $wpdb->get_row( $wpdb->prepare( 'SELECT refund_total, grand_total FROM ec_order WHERE order_id = %d', $order_id ) );
			$original = class_exists( 'wp_easycart_order_payments' ) ? wp_easycart_order_payments::refund_basis( $order_id ) : (float) $row->grand_total;
			$total    = round( (float) $row->refund_total + $amount, 2 );
			$status   = ( $total < $original - 0.005 ) ? 17 : 16;
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET orderstatus_id = %d, refund_total = %s WHERE order_id = %d', $status, $total, $order_id ) );
			do_action( 'wpeasycart_order_status_update', $order_id, $status );
			if ( 16 === $status ) {
				do_action( 'wpeasycart_full_order_refund', $order_id );
			} else {
				do_action( 'wpeasycart_partial_order_refund', $order_id, $amount, $total );
			}
			return self::result( 200, 'refunded', $order_id );
		}

		/**
		 * Was the payment sent to this store's PayPal account ( the email in Settings › Payment )?
		 *
		 * @param array $fields IPN fields.
		 * @return bool
		 */
		public static function for_this_store( $fields ) {
			$email = strtolower( trim( (string) get_option( 'ec_option_paypal_email' ) ) );
			if ( '' === $email ) {
				return false;
			}
			foreach ( array( 'receiver_email', 'business' ) as $key ) {
				if ( isset( $fields[ $key ] ) && strtolower( $fields[ $key ] ) === $email ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Answer PayPal and end the request.
		 *
		 * @param array $result handle()'s answer.
		 * @return void
		 */
		public static function respond( $result ) {
			status_header( isset( $result['status'] ) ? (int) $result['status'] : 200 );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			exit;
		}

		/**
		 * The answer handle() gives.
		 *
		 * @param int    $status   HTTP status.
		 * @param string $result   What was done.
		 * @param int    $order_id Order.
		 * @return array
		 */
		private static function result( $status, $result, $order_id ) {
			return array(
				'status'   => (int) $status,
				'result'   => (string) $result,
				'order_id' => (int) $order_id,
			);
		}
	}

endif;
