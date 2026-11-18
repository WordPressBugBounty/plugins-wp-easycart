<?php
/**
 * WP EasyCart: a booking's changes and cancellations policy ( 6.0.8, bookings PR 4c ).
 *
 * A product's policy ( booking_settings['policy'] ) is refund tiers ( "48 hours or more before: full refund; 24 to 48 hours: half" ),
 * store credit in place of money, a move cut-off and whether refunds go back on their own. The policy a customer accepted is kept
 * on each booking ( details['policy'], written when its order is placed ) and on the order's timeline in words, so a later change
 * of the product's policy never changes what was agreed. This class reads it and says what a customer may do now; WP EasyCart PRO
 * moves and cancels ( D2: bookings already made keep working when a license lapses ).
 *
 * @package WP_EasyCart
 * @since   6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_booking_policy' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.

	/**
	 * The static class wp_easycart_booking_policy.
	 */
	class wp_easycart_booking_policy {

		/**
		 * Rows read this request ( order id => value parts ).
		 *
		 * @var array
		 */
		private static $orders = array();

		/**
		 * Hook in.
		 */
		public static function init() {
			add_action( 'wpeasycart_order_inserted', array( __CLASS__, 'record_order' ), 30, 1 );
			add_action( 'wpeasycart_partial_order_refund', array( __CLASS__, 'order_refunded' ), 20, 2 );
			add_action( 'wpeasycart_full_order_refund', array( __CLASS__, 'order_refunded' ), 20, 1 );
		}

		/**
		 * Now, UTC seconds ( WP EasyCart PRO's engine reads the same filter, so tests move both clocks ).
		 *
		 * @return int
		 */
		public static function now() {
			return (int) apply_filters( 'wp_easycart_booking_now', time() );
		}

		/**
		 * The policy that applies to a booking: the one kept when it was placed, else its product's now.
		 *
		 * @param object $booking Booking.
		 * @return array cancel ( tiers, most hours first ), credit, move_hours ( -1 = not online ), auto_refund.
		 */
		public static function of( $booking ) {
			$details = self::details( $booking );
			if ( isset( $details['policy'] ) && is_array( $details['policy'] ) ) {
				return self::clean( $details['policy'] );
			}
			return self::product_policy( (int) $booking->product_id );
		}

		/**
		 * A product's policy now.
		 *
		 * @param int $product_id Product.
		 * @return array
		 */
		public static function product_policy( $product_id ) {
			$settings = wp_easycart_bookings::settings( wp_easycart_bookings::product_row( (int) $product_id ) );
			return self::clean( isset( $settings['policy'] ) ? $settings['policy'] : array() );
		}

		/**
		 * A policy cleaned ( tiers sorted most hours first, each once ).
		 *
		 * @param mixed $policy Raw.
		 * @return array
		 */
		public static function clean( $policy ) {
			$policy = is_array( $policy ) ? $policy : array();
			$tiers  = array();
			if ( isset( $policy['cancel'] ) && is_array( $policy['cancel'] ) ) {
				foreach ( $policy['cancel'] as $tier ) {
					if ( is_array( $tier ) && isset( $tier['hours'], $tier['refund'] ) && is_numeric( $tier['hours'] ) && is_numeric( $tier['refund'] ) ) {
						$hours           = max( 0, (int) $tier['hours'] );
						$tiers[ $hours ] = array(
							'hours'  => $hours,
							'refund' => max( 0, min( 100, (int) $tier['refund'] ) ),
						);
					}
				}
			}
			krsort( $tiers );
			$charge = function ( $raw ) {
				$type = is_array( $raw ) && isset( $raw['type'] ) && 'amount' === $raw['type'] ? 'amount' : 'percent';
				$val  = is_array( $raw ) && isset( $raw['value'] ) && is_numeric( $raw['value'] ) ? max( 0, (float) $raw['value'] ) : 0;
				return array(
					'type'  => $type,
					'value' => 'percent' === $type ? min( 100, $val ) : $val,
				);
			};
			return array(
				'cancel'      => array_values( $tiers ),
				'credit'      => ! empty( $policy['credit'] ),
				'move_hours'  => isset( $policy['move_hours'] ) && is_numeric( $policy['move_hours'] ) ? max( -1, (int) $policy['move_hours'] ) : 12,
				'auto_refund' => ! empty( $policy['auto_refund'] ),
				'no_show'     => $charge( isset( $policy['no_show'] ) ? $policy['no_show'] : null ), /* PR 7 */
				'late_cancel' => $charge( isset( $policy['late_cancel'] ) ? $policy['late_cancel'] : null ),
			);
		}

		/**
		 * A fee in words: "50%" or "$20.00" ( PR 7 ).
		 *
		 * @param array $charge type, value.
		 * @return string
		 */
		public static function fee_words( $charge ) {
			if ( 'amount' === $charge['type'] ) {
				return class_exists( 'wp_easycart_booking_deposits' ) ? wp_easycart_booking_deposits::money( (float) $charge['value'] ) : number_format_i18n( (float) $charge['value'], 2 );
			}
			return rtrim( rtrim( number_format_i18n( (float) $charge['value'], 2 ), '0' ), '.,' ) . '%';
		}

		/**
		 * A booking's details, decoded.
		 *
		 * @param object $booking Booking.
		 * @return array
		 */
		public static function details( $booking ) {
			$details = isset( $booking->details ) ? json_decode( (string) $booking->details, true ) : array();
			return is_array( $details ) ? $details : array();
		}

		/**
		 * Write keys into a booking's details ( read again, so another writer's keys stay ).
		 *
		 * @param int   $booking_id Booking.
		 * @param array $keys       key => value ( null removes the key ).
		 * @return bool
		 */
		public static function set_details( $booking_id, $keys ) {
			global $wpdb;
			$booking = wp_easycart_bookings::get( (int) $booking_id, true );
			if ( ! $booking ) {
				return false;
			}
			$details = self::details( $booking );
			foreach ( (array) $keys as $key => $value ) {
				if ( null === $value ) {
					unset( $details[ $key ] );
				} else {
					$details[ $key ] = $value;
				}
			}
			$done = false !== $wpdb->update( 'ec_booking', array( 'details' => wp_json_encode( (object) $details ) ), array( 'booking_id' => (int) $booking_id ) );
			wp_easycart_bookings::forget( (int) $booking_id );
			return $done;
		}

		/* ---------------------------------------------------------------- Placing the order */

		/**
		 * An order placed: each booking keeps the policy it was sold with, and the order's timeline says it in words with the time
		 * ( for disputes, as subscription renewal consent is kept ).
		 *
		 * @param int $order_id Order.
		 */
		public static function record_order( $order_id ) {
			global $wpdb;
			if ( ! wp_easycart_bookings::ready() || (int) $order_id <= 0 ) {
				return;
			}
			$words = array();
			foreach ( wp_easycart_bookings::for_order( (int) $order_id ) as $booking ) {
				$details = self::details( $booking );
				if ( ! isset( $details['policy'] ) ) {
					$policy = self::product_policy( (int) $booking->product_id );
					self::set_details(
						(int) $booking->booking_id,
						array(
							'policy'    => $policy,
							'policy_at' => gmdate( 'Y-m-d H:i:s', self::now() ),
						)
					);
				} else {
					$policy = self::clean( $details['policy'] );
				}
				$title   = self::product_title( $booking );
				$words[] = ( '' !== $title ? $title . ': ' : '' ) . self::plain( self::text( $policy ) );
			}
			if ( ! $words || $wpdb->get_var( $wpdb->prepare( "SELECT order_log_id FROM ec_order_log WHERE order_id = %d AND order_log_key = 'booking-policy' LIMIT 1", (int) $order_id ) ) ) {
				return;
			}
			self::log(
				(int) $order_id,
				'booking-policy',
				array(
					'policy'    => implode( "\n", array_unique( $words ) ),
					'agreed_at' => gmdate( 'Y-m-d H:i:s', self::now() ),
				)
			);
		}

		/* ---------------------------------------------------------------- What is allowed now */

		/**
		 * What the customer may do with a booking now.
		 *
		 * @param object   $booking Booking.
		 * @param int|null $now     UTC seconds.
		 * @return array state open | started | closed, request ( a request not yet paid ), cancel { can, refund ( percent ), until, then
		 *               ( the next tier's percent, null = none ) }, move { can, until }, credit, auto_refund, policy.
		 */
		public static function allows( $booking, $now = null ) {
			$now    = null === $now ? self::now() : (int) $now;
			$policy = self::of( $booking );
			$start  = strtotime( (string) $booking->starts_at . ' UTC' );
			$out    = array(
				'state'       => 'open',
				'request'     => 'requested' === $booking->status,
				'cancel'      => array(
					'can'    => false,
					'refund' => 0,
					'until'  => 0,
					'then'   => null,
				),
				'move'        => array(
					'can'   => false,
					'until' => 0,
				),
				'credit'      => $policy['credit'],
				'auto_refund' => $policy['auto_refund'],
				'policy'      => $policy,
			);
			if ( ! in_array( $booking->status, array( 'requested', 'booked' ), true ) ) {
				$out['state'] = 'closed';
			} elseif ( ! $start || $start <= $now ) {
				$out['state'] = 'started';
			}
			if ( 'open' === $out['state'] ) {
				if ( $out['request'] ) {
					/* A request nothing was paid for may go any time before it starts. */
					$out['cancel'] = array(
						'can'    => true,
						'refund' => 0,
						'until'  => $start,
						'then'   => null,
					);
				} else {
					$tiers = $policy['cancel'];
					foreach ( $tiers as $i => $tier ) {
						$until = $start - $tier['hours'] * HOUR_IN_SECONDS;
						if ( $now < $until || ( 0 === $tier['hours'] && $now < $start ) ) {
							$out['cancel'] = array(
								'can'    => true,
								'refund' => (int) $tier['refund'],
								'until'  => $until,
								'then'   => isset( $tiers[ $i + 1 ] ) ? (int) $tiers[ $i + 1 ]['refund'] : null,
							);
							break;
						}
					}
				}
				if ( $policy['move_hours'] >= 0 ) {
					$until = $start - $policy['move_hours'] * HOUR_IN_SECONDS;
					if ( $now < $until ) {
						$out['move'] = array(
							'can'   => true,
							'until' => $until,
						);
					}
				}
			}
			/**
			 * What a customer may do with a booking now.
			 *
			 * @since 6.0.8
			 * @param array  $out     allows().
			 * @param object $booking Booking.
			 * @param int    $now     UTC seconds.
			 */
			return (array) apply_filters( 'wp_easycart_booking_customer_allows', $out, $booking, $now );
		}

		/**
		 * What a booking cost the customer: its line's share of what the order was paid ( less shipping, which a booking never
		 * carries ), never more than the order has left to refund. 0 for a booking nothing was paid for.
		 *
		 * @param object $booking Booking.
		 * @return float
		 */
		public static function value( $booking ) {
			global $wpdb;
			$order_id = (int) $booking->order_id;
			if ( $order_id <= 0 ) {
				return 0.0;
			}
			if ( ! isset( self::$orders[ $order_id ] ) ) {
				$order = $wpdb->get_row( $wpdb->prepare( 'SELECT o.*, s.is_approved FROM ec_order o LEFT JOIN ec_orderstatus s ON s.status_id = o.orderstatus_id WHERE o.order_id = %d', $order_id ) );
				if ( ! $order ) {
					return 0.0;
				}
				$paid = ( class_exists( 'wp_easycart_order_payments' ) && method_exists( 'wp_easycart_order_payments', 'summary' ) ) ? wp_easycart_order_payments::summary( $order ) : null;
				if ( is_array( $paid ) && isset( $paid['paid'], $paid['refunded'] ) ) {
					$received = (float) $paid['paid'];
					$refunded = (float) $paid['refunded'];
				} else {
					$received = ! empty( $order->is_approved ) ? (float) $order->grand_total : 0.0;
					$refunded = (float) $order->refund_total;
				}
				self::$orders[ $order_id ] = array(
					'received'  => $received,
					'refunded'  => $refunded,
					'shipping'  => (float) $order->shipping_total,
					'sub_total' => (float) $order->sub_total,
				);
			}
			$o    = self::$orders[ $order_id ];
			$line = (int) $booking->orderdetail_id ? (float) $wpdb->get_var( $wpdb->prepare( 'SELECT total_price FROM ec_orderdetail WHERE orderdetail_id = %d', (int) $booking->orderdetail_id ) ) : (float) $booking->price;
			$share = $o['sub_total'] > 0.004 ? min( 1, max( 0, $line / $o['sub_total'] ) ) : 1;
			$value = round( $share * max( 0, $o['received'] - $o['shipping'] ), 2 );
			return max( 0, min( $value, round( $o['received'] - $o['refunded'], 2 ) ) );
		}

		/**
		 * The amount a cancellation now gives back.
		 *
		 * @param object $booking Booking.
		 * @param int    $percent Refund tier's percent.
		 * @return float
		 */
		public static function refund_amount( $booking, $percent ) {
			return round( self::value( $booking ) * max( 0, min( 100, (int) $percent ) ) / 100, 2 );
		}

		/**
		 * Forget what was read ( a refund changed the order ).
		 *
		 * @param int $order_id Order ( 0 = all ).
		 */
		public static function forget( $order_id = 0 ) {
			if ( (int) $order_id > 0 ) {
				unset( self::$orders[ (int) $order_id ] );
			} else {
				self::$orders = array();
			}
		}

		/* ---------------------------------------------------------------- A refund the store owes ( D6 ) */

		/**
		 * A cancelled booking whose refund waits for the store: kept on the booking ( details refund_due ) and on the order's timeline;
		 * the order screen offers its refund window filled in until a refund of at least that much is made or the store marks it handled.
		 *
		 * @param int   $booking_id Booking.
		 * @param float $amount     Due.
		 * @param int   $percent    The tier's percent.
		 * @param array $args       by ( who cancelled, words ), why ( customer | session ).
		 */
		public static function mark_refund_due( $booking_id, $amount, $percent, $args = array() ) {
			global $wpdb;
			$booking = wp_easycart_bookings::get( (int) $booking_id, true );
			if ( ! $booking || round( (float) $amount, 2 ) < 0.005 ) {
				return;
			}
			self::set_details(
				(int) $booking_id,
				array(
					'refund_due'     => array(
						'amount'  => round( (float) $amount, 2 ),
						'percent' => (int) $percent,
						'at'      => gmdate( 'Y-m-d H:i:s', self::now() ),
						'why'     => isset( $args['why'] ) ? sanitize_key( $args['why'] ) : 'customer',
					),
					'refund_settled' => null,
				)
			);
			self::log(
				(int) $booking->order_id,
				'booking-refund-due',
				array(
					'booking_id' => (int) $booking_id,
					'amount'     => round( (float) $amount, 2 ),
					'percent'    => (int) $percent,
					'product'    => self::product_title( $booking ),
					'when'       => wp_easycart_bookings::when_text( $booking ),
					'by'         => isset( $args['by'] ) ? (string) $args['by'] : '',
				)
			);
		}

		/**
		 * The refund an order's cancelled bookings still wait for.
		 *
		 * @param int $order_id Order.
		 * @return array amount, lines ( orderdetail_id => 1 ), bookings ( ids ).
		 */
		public static function refund_due( $order_id ) {
			$out = array(
				'amount'   => 0.0,
				'lines'    => array(),
				'bookings' => array(),
			);
			foreach ( wp_easycart_bookings::for_order( (int) $order_id ) as $booking ) {
				$details = self::details( $booking );
				if ( 'cancelled' !== $booking->status || empty( $details['refund_due']['amount'] ) || ! empty( $details['refund_settled'] ) ) {
					continue;
				}
				$out['amount']    += (float) $details['refund_due']['amount'];
				$out['bookings'][] = (int) $booking->booking_id;
				if ( (int) $booking->orderdetail_id > 0 ) {
					$out['lines'][ (int) $booking->orderdetail_id ] = 1;
				}
			}
			$out['amount'] = round( $out['amount'], 2 );
			return $out;
		}

		/**
		 * The refunds an order waits for are settled ( refunded, or the store says it handled them another way ).
		 *
		 * @param int    $order_id Order.
		 * @param string $how      refunded | handled.
		 * @param string $by       Who.
		 * @return int Bookings settled.
		 */
		public static function settle( $order_id, $how = 'refunded', $by = '' ) {
			$due = self::refund_due( (int) $order_id );
			foreach ( $due['bookings'] as $booking_id ) {
				self::set_details(
					$booking_id,
					array(
						'refund_settled' => array(
							'how' => 'handled' === $how ? 'handled' : 'refunded',
							'at'  => gmdate( 'Y-m-d H:i:s', self::now() ),
							'by'  => (string) $by,
						),
					)
				);
			}
			if ( $due['bookings'] && 'handled' === $how ) {
				self::log(
					(int) $order_id,
					'booking-refund-handled',
					array(
						'amount' => $due['amount'],
						'by'     => (string) $by,
					)
				);
			}
			return count( $due['bookings'] );
		}

		/**
		 * A refund was made on an order ( the order screen's refund window, Stripe's dashboard, WP EasyCart PRO's automatic refund ):
		 * the cancelled bookings waiting for one are settled once the money given back covers them.
		 *
		 * @param int        $order_id Order.
		 * @param float|null $amount   Refunded now ( a full refund: everything ).
		 */
		public static function order_refunded( $order_id, $amount = null ) {
			if ( ! wp_easycart_bookings::ready() ) {
				return;
			}
			self::forget( (int) $order_id );
			$due = self::refund_due( (int) $order_id );
			if ( $due['bookings'] && ( null === $amount || (float) $amount >= $due['amount'] - 0.004 ) ) {
				self::settle( (int) $order_id, 'refunded' );
			}
		}

		/**
		 * A line on an order's timeline.
		 *
		 * @param int    $order_id Order.
		 * @param string $key      Log key.
		 * @param array  $meta     key => value.
		 * @return int The entry.
		 */
		public static function log( $order_id, $key, $meta = array() ) {
			global $wpdb;
			if ( (int) $order_id <= 0 ) {
				return 0;
			}
			$wpdb->insert(
				'ec_order_log',
				array(
					'order_id'      => (int) $order_id,
					'order_log_key' => sanitize_key( $key ),
				)
			);
			$log_id = (int) $wpdb->insert_id;
			foreach ( (array) $meta as $meta_key => $value ) {
				if ( $log_id && '' !== (string) $value ) {
					$wpdb->insert(
						'ec_order_log_meta',
						array(
							'order_log_id'         => $log_id,
							'order_id'             => (int) $order_id,
							'order_log_meta_key'   => sanitize_key( $meta_key ),
							'order_log_meta_value' => (string) $value,
						)
					);
				}
			}
			return $log_id;
		}

		/**
		 * A booking's product title, plain.
		 *
		 * @param object $booking Booking.
		 * @return string
		 */
		public static function product_title( $booking ) {
			$product = wp_easycart_bookings::product_row( (int) $booking->product_id );
			return $product ? wp_strip_all_tags( wp_easycart_language()->convert_text( (string) $product->title ) ) : '';
		}

		/* ---------------------------------------------------------------- Words */

		/**
		 * A length of time before the start, in words ( 48 → "2 days", 36 → "36 hours" ).
		 *
		 * @param int $hours Hours.
		 * @return string HTML.
		 */
		public static function hours_text( $hours ) {
			$hours = (int) $hours;
			if ( $hours > 0 && 0 === $hours % 168 ) {
				$count = $hours / 168;
				return wp_easycart_booking_cart::text( 1 === $count ? 'policy_week' : 'policy_weeks', array( 'count' => $count ) );
			}
			if ( $hours > 0 && 0 === $hours % 24 && $hours > 24 ) {
				return wp_easycart_booking_cart::text( 'policy_days', array( 'count' => $hours / 24 ) );
			}
			if ( 24 === $hours ) {
				return wp_easycart_booking_cart::text( 'policy_day' );
			}
			return wp_easycart_booking_cart::text( 1 === $hours ? 'policy_hour' : 'policy_hours', array( 'count' => $hours ) );
		}

		/**
		 * "Until 48 hours before" / "Until it starts".
		 *
		 * @param int $hours Hours.
		 * @return string HTML.
		 */
		private static function when_text( $hours ) {
			if ( (int) $hours <= 0 ) {
				return wp_easycart_booking_cart::text( 'policy_start' );
			}
			return str_replace( '[time]', self::hours_text( $hours ), wp_easycart_booking_cart::text( 'policy_before' ) );
		}

		/**
		 * What a tier gives back, in words.
		 *
		 * @param int  $percent Percent.
		 * @param bool $credit  Store credit.
		 * @return string HTML.
		 */
		private static function back_text( $percent, $credit ) {
			if ( $percent <= 0 ) {
				return wp_easycart_booking_cart::text( 'policy_none' );
			}
			if ( $percent >= 100 ) {
				return wp_easycart_booking_cart::text( $credit ? 'policy_full_credit' : 'policy_full' );
			}
			return wp_easycart_booking_cart::text( $credit ? 'policy_part_credit' : 'policy_part', array( 'percent' => (int) $percent ) );
		}

		/**
		 * A policy in words ( checkout, the receipt, My Account, the order's timeline ).
		 *
		 * @param array $policy clean().
		 * @return string HTML.
		 */
		public static function text( $policy ) {
			$policy = self::clean( $policy );
			$parts  = array();
			if ( ! $policy['cancel'] ) {
				$parts[] = wp_easycart_booking_cart::text( 'policy_no_cancel' );
			} else {
				foreach ( $policy['cancel'] as $tier ) {
					$parts[] = str_replace(
						array( '[when]', '[what]' ),
						array( self::when_text( $tier['hours'] ), self::back_text( $tier['refund'], $policy['credit'] ) ),
						wp_easycart_booking_cart::text( 'policy_until' )
					);
				}
				$last = end( $policy['cancel'] );
				if ( $last['hours'] > 0 ) {
					$parts[] = wp_easycart_booking_cart::text( 'policy_later' );
				}
			}
			if ( $policy['move_hours'] < 0 ) {
				$parts[] = wp_easycart_booking_cart::text( 'policy_no_move' );
			} else {
				$parts[] = str_replace( '[when]', self::when_text( $policy['move_hours'] ), wp_easycart_booking_cart::text( 'policy_move' ) );
			}
			foreach ( array( 'no_show', 'late_cancel' ) as $key ) {
				if ( $policy[ $key ]['value'] > 0 ) {
					$parts[] = str_replace( '[fee]', esc_html( self::fee_words( $policy[ $key ] ) ), wp_easycart_booking_cart::text( 'policy_' . $key ) ); /* PR 7 */
				}
			}
			$text = implode( ' ', $parts );
			/**
			 * A booking policy in words.
			 *
			 * @since 6.0.8
			 * @param string $text   HTML.
			 * @param array  $policy clean().
			 */
			return (string) apply_filters( 'wp_easycart_booking_policy_text', $text, $policy );
		}

		/**
		 * What the customer may do now, in words ( a booking's card ).
		 *
		 * @param array $allows allows().
		 * @return string HTML ( '' for a booking that has started or ended ).
		 */
		public static function allows_text( $allows ) {
			if ( 'open' !== $allows['state'] ) {
				return '';
			}
			$parts = array();
			if ( $allows['cancel']['can'] ) {
				$time = wp_easycart_bookings::moment_text( $allows['cancel']['until'] );
				if ( $allows['request'] ) {
					$parts[] = wp_easycart_booking_cart::text( 'allows_request' );
				} elseif ( $allows['cancel']['refund'] >= 100 && ! $allows['credit'] ) {
					$parts[] = wp_easycart_booking_cart::text( 'allows_cancel_full', array( 'time' => $time ) );
				} elseif ( $allows['cancel']['refund'] <= 0 ) {
					$parts[] = wp_easycart_booking_cart::text( 'allows_cancel_none', array( 'time' => $time ) );
				} else {
					$parts[] = wp_easycart_booking_cart::text(
						$allows['credit'] ? 'allows_cancel_credit' : 'allows_cancel_part',
						array(
							'time'    => $time,
							'percent' => (int) $allows['cancel']['refund'],
						)
					);
				}
			}
			if ( $allows['move']['can'] ) {
				$parts[] = wp_easycart_booking_cart::text( 'allows_move', array( 'time' => wp_easycart_bookings::moment_text( $allows['move']['until'] ) ) );
			}
			if ( ! $parts ) {
				$parts[] = wp_easycart_booking_cart::text( 'allows_closed' );
			}
			return implode( ' · ', $parts );
		}

		/**
		 * HTML words as plain text ( the timeline, emails' text part ).
		 *
		 * @param string $html HTML.
		 * @return string
		 */
		public static function plain( $html ) {
			return trim( wp_strip_all_tags( html_entity_decode( (string) $html, ENT_QUOTES, 'UTF-8' ) ) );
		}
	}

endif;
