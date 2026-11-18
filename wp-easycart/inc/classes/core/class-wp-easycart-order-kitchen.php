<?php
/**
 * Where a pickup order stands in the kitchen ( 6.0.8, the restaurant orders plan's 2a–2c ): accepted ( someone took it on, or the
 * location accepts orders by itself ), ready, picked up. The order board ( WP EasyCart PRO ) moves orders along; this class keeps
 * the order's own record of it, whatever changed the status:
 *
 * - ec_order.accepted_at / ready_at ( UTC ), so an order paid at pickup moves along without being marked paid;
 * - the Preparing status ( made on first use, counts as paid; ec_option_orderstatus_preparing ), 11 Ready for Pickup and
 *   18 Picked Up for an order that is paid;
 * - a status set anywhere ( the order screen, the orders list, the app ) fills in the time it stands for.
 *
 * @package wp-easycart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_order_kitchen' ) ) :

	/**
	 * A pickup order in the kitchen.
	 */
	class wp_easycart_order_kitchen {

		/** The database step that added accepted_at, ready_at, board_alerted_at and ec_location.auto_accept. */
		const DB = 147;

		/** The kitchen display's switch ( WP EasyCart PRO's order board ): '1' on; never saved = off ( 6.0.8, Matt: most stores never need it ). */
		const DISPLAY_OPTION = 'ec_option_order_board_enabled';

		/** The option holding the Preparing status id. */
		const PREPARING_OPTION = 'ec_option_orderstatus_preparing';

		/** Ready for Pickup. */
		const STATUS_READY = 11;

		/** Order Picked Up. */
		const STATUS_PICKED_UP = 18;

		/** Statuses an order never leaves the board from: refunded, cancelled. */
		const CLOSED = array( 16, 19 );

		/** Unpaid statuses that never reach the kitchen: not found, on hold, started, denied, third party pending / error, pending approval. */
		const NOT_PLACED = array( 1, 4, 5, 7, 8, 9, 12 );

		/** Hook the status bookkeeping. */
		public static function init() {
			add_action( 'wpeasycart_order_status_update', array( __CLASS__, 'status_changed' ), 20, 3 );
		}

		/** The database has the kitchen columns. */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB;
		}

		/**
		 * Is the kitchen display switched on ( Settings › Checkout › Pickup scheduling › Use a kitchen display )? While it is off,
		 * WP EasyCart PRO's board, its emails, accepting orders automatically, kitchen tickets, cloud printers and I'm here stay out of
		 * the way; orders keep what they recorded.
		 *
		 * @since 6.0.8
		 * @return bool
		 */
		public static function display_on() {
			/**
			 * The kitchen display is on.
			 *
			 * @since 6.0.8
			 * @param bool $on The store switched it on.
			 */
			return (bool) apply_filters( 'wp_easycart_order_board_enabled', '1' === (string) get_option( self::DISPLAY_OPTION, '0' ) );
		}

		/**
		 * The Preparing status ( counts as paid ), made on first use.
		 *
		 * @param bool $make Make it when the store has none.
		 * @return int 0 when the store has none and $make is false.
		 */
		public static function preparing_status_id( $make = false ) {
			global $wpdb;
			$id = (int) get_option( self::PREPARING_OPTION, 0 );
			if ( $id > 0 && $wpdb->get_var( $wpdb->prepare( 'SELECT status_id FROM ec_orderstatus WHERE status_id = %d', $id ) ) ) {
				return $id;
			}
			if ( ! $make ) {
				return 0;
			}
			$wpdb->insert(
				'ec_orderstatus',
				array(
					'order_status' => 'Preparing',
					'is_approved'  => 1,
					'color_code'   => '#E0A100',
				)
			);
			$id = (int) $wpdb->insert_id;
			if ( $id > 0 ) {
				update_option( self::PREPARING_OPTION, $id );
			}
			return $id;
		}

		/**
		 * Is the order one the kitchen makes and the customer collects: a pickup ( restaurant, preorder, Local Pickup ) that was placed
		 * ( paid, or paid later by Bill later ), not a draft, a refund or a cancellation?
		 *
		 * @param object $order An ec_order row ( with is_approved when joined; else read ).
		 * @return bool
		 */
		public static function is_board_order( $order ) {
			if ( ! is_object( $order ) || ! function_exists( 'wp_easycart_order_pickup_kind' ) || '' === wp_easycart_order_pickup_kind( $order ) ) {
				return false;
			}
			$status = (int) $order->orderstatus_id;
			if ( in_array( $status, self::CLOSED, true ) ) {
				return false;
			}
			if ( self::is_paid( $order ) ) {
				return true;
			}
			return 'manual_bill' === (string) ( isset( $order->payment_method ) ? $order->payment_method : '' ) && ! in_array( $status, self::NOT_PLACED, true ) && (int) get_option( 'ec_option_orderstatus_draft', 0 ) !== $status;
		}

		/**
		 * Does the order's status count as paid?
		 *
		 * @param object $order An ec_order row.
		 * @return bool
		 */
		public static function is_paid( $order ) {
			if ( isset( $order->is_approved ) ) {
				return (bool) (int) $order->is_approved;
			}
			global $wpdb;
			return (bool) (int) $wpdb->get_var( $wpdb->prepare( 'SELECT is_approved FROM ec_orderstatus WHERE status_id = %d', (int) $order->orderstatus_id ) );
		}

		/**
		 * Where the order stands: picked_up | ready | preparing | new ( waiting to be accepted ) | closed ( refunded, cancelled, or not
		 * a kitchen order ).
		 *
		 * @param object $order An ec_order row.
		 * @return string
		 */
		public static function stage( $order ) {
			if ( ! is_object( $order ) ) {
				return 'closed';
			}
			$status = (int) $order->orderstatus_id;
			if ( self::STATUS_PICKED_UP === $status ) {
				return 'picked_up';
			}
			if ( ! self::is_board_order( $order ) ) {
				return 'closed';
			}
			if ( ! empty( $order->ready_at ) || self::STATUS_READY === $status ) {
				return 'ready';
			}
			$preparing = self::preparing_status_id();
			if ( ! empty( $order->accepted_at ) || ( $preparing > 0 && $preparing === $status ) ) {
				return 'preparing';
			}
			return 'new';
		}

		/**
		 * Action wpeasycart_order_status_update: a status set anywhere fills in the kitchen time it stands for ( Preparing = accepted,
		 * Ready for Pickup = ready, and accepted if it never was ), so the order board and the order screen agree with it. Picked Up
		 * leaves them as they are.
		 *
		 * @param int $order_id Order.
		 * @param int $status   New status.
		 * @param int $previous The status before, when known.
		 */
		public static function status_changed( $order_id, $status = 0, $previous = 0 ) {
			if ( ! self::ready() ) {
				return;
			}
			global $wpdb;
			$status    = (int) $status;
			$preparing = self::preparing_status_id();
			if ( $preparing > 0 && $preparing === $status ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET accepted_at = UTC_TIMESTAMP() WHERE order_id = %d AND accepted_at IS NULL', (int) $order_id ) );
			} elseif ( self::STATUS_READY === $status ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET accepted_at = COALESCE( accepted_at, UTC_TIMESTAMP() ), ready_at = COALESCE( ready_at, UTC_TIMESTAMP() ) WHERE order_id = %d', (int) $order_id ) );
			}
		}

		/**
		 * Mark an order accepted ( once: two screens tapping at the same moment accept it once ).
		 *
		 * @param int $order_id Order.
		 * @return bool Whether this call accepted it.
		 */
		public static function set_accepted( $order_id ) {
			global $wpdb;
			return self::ready() && 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET accepted_at = UTC_TIMESTAMP() WHERE order_id = %d AND accepted_at IS NULL', (int) $order_id ) );
		}

		/**
		 * Mark an order ready ( once ), accepted too when it never was.
		 *
		 * @param int $order_id Order.
		 * @return bool Whether this call marked it.
		 */
		public static function set_ready( $order_id ) {
			global $wpdb;
			return self::ready() && 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET accepted_at = COALESCE( accepted_at, UTC_TIMESTAMP() ), ready_at = UTC_TIMESTAMP() WHERE order_id = %d AND ready_at IS NULL', (int) $order_id ) );
		}

		/**
		 * A stored UTC time as a timestamp ( 0 none ).
		 *
		 * @param string|null $value "Y-m-d H:i:s" UTC.
		 * @return int
		 */
		public static function utc( $value ) {
			$value = is_string( $value ) ? trim( $value ) : '';
			if ( '' === $value || 0 === strpos( $value, '0000' ) ) {
				return 0;
			}
			$time = strtotime( $value . ' UTC' );
			return ( false === $time ) ? 0 : (int) $time;
		}

		/**
		 * When the order should be ready, as a timestamp ( 0 none ): the restaurant time ( the one promised for ASAP ), else the
		 * preorder pickup, both kept as the store's wall clock.
		 *
		 * @param object $order An ec_order row.
		 * @return int
		 */
		public static function due( $order ) {
			$value = '';
			if ( ! empty( $order->includes_restaurant_type ) && ! empty( $order->pickup_time ) ) {
				$value = (string) $order->pickup_time;
			} elseif ( ! empty( $order->pickup_date ) ) {
				$value = (string) $order->pickup_date;
			} elseif ( ! empty( $order->pickup_time ) ) {
				$value = (string) $order->pickup_time;
			}
			if ( ! preg_match( '/^(\d{4})-\d{2}-\d{2}/', trim( $value ), $m ) || (int) $m[1] < 2000 ) {
				return 0;
			}
			try {
				$date = new DateTimeImmutable( trim( $value ), function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );
				return $date->getTimestamp();
			} catch ( Exception $e ) {
				return 0;
			}
		}

		/**
		 * The order's kitchen times for the order screen and the records.
		 *
		 * @param object $order An ec_order row.
		 * @return array stage, accepted ( timestamp, 0 none ), ready ( timestamp ), due ( timestamp ).
		 */
		public static function times( $order ) {
			return array(
				'stage'    => self::stage( $order ),
				'accepted' => self::utc( isset( $order->accepted_at ) ? $order->accepted_at : '' ),
				'ready'    => self::utc( isset( $order->ready_at ) ? $order->ready_at : '' ),
				'due'      => self::due( $order ),
			);
		}

		/**
		 * Does the store use the kitchen display ( switched on, and an order accepted or a display opened )? The order screen then
		 * shows the kitchen step.
		 *
		 * @return bool
		 */
		public static function in_use() {
			if ( ! self::display_on() ) {
				return false;
			}
			$seen = get_option( 'wp_easycart_order_board_seen', array() );
			return ! empty( $seen ) || (int) get_option( self::PREPARING_OPTION, 0 ) > 0;
		}
	}

	wp_easycart_order_kitchen::init();

endif;
