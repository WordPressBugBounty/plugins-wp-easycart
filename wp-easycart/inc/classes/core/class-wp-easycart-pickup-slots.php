<?php
/**
 * Orders per pickup slot ( 6.0.8, the restaurant orders plan's 3b, D12 ): a kitchen takes only so many restaurant orders, or items, for
 * each pickup time. Off by default ( no limit ).
 *
 * A slot is a pickup time of the restaurant's time list ( the step between times, counted from midnight ) and holds the pickups after the
 * time before it, up to its own time: an ASAP order ready at 6:52 is in the 7:00 slot of a 15 minute list. Orders are counted when asked,
 * never stored ( every status but Card Denied, Third Party Error, Refunded, Cancelled and drafts ). A shopper at Place order holds the slot
 * for HOLD_MINUTES ( ec_pickup_slot_hold, one row a cart session ), so two checkouts can't both take its last place; the order takes the
 * place over when it is made. ASAP moves to the next slot with room; a full time is greyed in the lists, and Place order checks again.
 *
 * The limits: the location's own ( ec_location.slot_orders / slot_items, NULL: the store's ), else the store's ( ec_option_restaurant_slot_orders /
 * _items, Settings › Checkout › Pickup scheduling; 0: no limit ). Items in the categories of ec_option_restaurant_slot_free_categories ( drinks )
 * never count toward the items limit.
 *
 * @package wp-easycart
 * @since   6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_pickup_slots' ) ) :

	/**
	 * Orders per pickup slot.
	 */
	class wp_easycart_pickup_slots {

		/** EC_UPGRADE_DB that added the columns and the hold table. */
		const DB = 149;

		/** How long Place order holds a slot for a shopper, in minutes. */
		const HOLD_MINUTES = 10;

		/** Statuses that never take a place: Card Denied, Third Party Error, Refunded, Cancelled. */
		const SKIP_STATUSES = array( 7, 9, 16, 19 );

		/** The largest limit. */
		const MAX = 9999;

		/**
		 * Slots counted this request: location|day|step => slot "Y-m-d H:i" => orders, items; plus holds.
		 *
		 * @var array
		 */
		private static $buckets = array();

		/**
		 * The categories whose items never count ( ints ), read once a request.
		 *
		 * @var int[]|null
		 */
		private static $free = null;

		/**
		 * Products found in those categories: product id => true.
		 *
		 * @var array
		 */
		private static $free_products = array();

		/** The database has the columns and the hold table ( the 6.0.8 step ran ). */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB;
		}

		/** Forget what this request counted ( an order or a hold changed ). */
		public static function forget() {
			self::$buckets       = array();
			self::$free          = null;
			self::$free_products = array();
		}

		/**
		 * The location whose slots apply: the one asked for, else the session's open pickup location ( 0: the store's ).
		 *
		 * @param int|null $location_id A location, or null.
		 * @return int
		 */
		public static function location_id( $location_id = null ) {
			return ( class_exists( 'wp_easycart_locations' ) && method_exists( 'wp_easycart_locations', 'settings_location_id' ) ) ? wp_easycart_locations::settings_location_id( $location_id ) : 0;
		}

		/**
		 * A location's limits: orders and items per slot ( 0: no limit ).
		 *
		 * @param int|null $location_id A location, or null ( the session's ).
		 * @return array orders, items.
		 */
		public static function limits( $location_id = null ) {
			$id  = self::location_id( $location_id );
			$out = array(
				'orders' => min( self::MAX, max( 0, (int) get_option( 'ec_option_restaurant_slot_orders', 0 ) ) ),
				'items'  => min( self::MAX, max( 0, (int) get_option( 'ec_option_restaurant_slot_items', 0 ) ) ),
			);
			if ( $id && self::ready() && class_exists( 'wp_easycart_locations' ) ) {
				$row = wp_easycart_locations::get( $id );
				foreach ( array(
					'orders' => 'slot_orders',
					'items'  => 'slot_items',
				) as $key => $column ) {
					if ( is_object( $row ) && isset( $row->{$column} ) && null !== $row->{$column} && '' !== trim( (string) $row->{$column} ) ) {
						$out[ $key ] = min( self::MAX, max( 0, (int) $row->{$column} ) );
					}
				}
			}
			/**
			 * A location's orders and items per pickup slot ( 0: no limit ).
			 *
			 * @since 6.0.8
			 * @param array $out         orders, items.
			 * @param int   $location_id The location ( 0: the store's ).
			 */
			$out = (array) apply_filters( 'wp_easycart_pickup_slot_limits', $out, $id );
			return array(
				'orders' => isset( $out['orders'] ) ? max( 0, (int) $out['orders'] ) : 0,
				'items'  => isset( $out['items'] ) ? max( 0, (int) $out['items'] ) : 0,
			);
		}

		/**
		 * Whether a location limits its slots.
		 *
		 * @param int|null $location_id A location, or null.
		 * @return bool
		 */
		public static function on( $location_id = null ) {
			if ( ! self::ready() ) {
				return false;
			}
			$limits = self::limits( $location_id );
			return $limits['orders'] > 0 || $limits['items'] > 0;
		}

		/**
		 * The categories whose items never count toward the items limit.
		 *
		 * @return int[]
		 */
		public static function free_categories() {
			if ( null === self::$free ) {
				self::$free = array_values( array_filter( array_map( 'intval', explode( ',', (string) get_option( 'ec_option_restaurant_slot_free_categories', '' ) ) ) ) );
			}
			return self::$free;
		}

		/**
		 * Which of these products are in a category that doesn't count.
		 *
		 * @param int[] $product_ids Products.
		 * @return array product id => true.
		 */
		private static function free_products( $product_ids ) {
			global $wpdb;
			$categories = self::free_categories();
			$ask        = array();
			foreach ( array_unique( array_map( 'intval', $product_ids ) ) as $id ) {
				if ( $id > 0 && ! isset( self::$free_products[ $id ] ) ) {
					$ask[]                      = $id;
					self::$free_products[ $id ] = false;
				}
			}
			if ( $ask && $categories ) {
				$found = $wpdb->get_col( 'SELECT DISTINCT product_id FROM ec_categoryitem WHERE product_id IN ( ' . implode( ',', $ask ) . ' ) AND category_id IN ( ' . implode( ',', $categories ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- whole numbers.
				foreach ( (array) $found as $id ) {
					self::$free_products[ (int) $id ] = true;
				}
			}
			$out = array();
			foreach ( $product_ids as $id ) {
				if ( ! empty( self::$free_products[ (int) $id ] ) ) {
					$out[ (int) $id ] = true;
				}
			}
			return $out;
		}

		/**
		 * How many items of a cart count toward the items limit: its restaurant lines, less the ones in a category that doesn't count.
		 *
		 * @param ec_cart|null $cart The cart.
		 * @return int
		 */
		public static function cart_items( $cart ) {
			$count = 0;
			if ( is_object( $cart ) && isset( $cart->cart ) && is_array( $cart->cart ) ) {
				$ids = array();
				foreach ( $cart->cart as $line ) {
					if ( ! empty( $line->is_restaurant_type ) ) {
						$ids[] = (int) $line->product_id;
					}
				}
				$free = $ids ? self::free_products( $ids ) : array();
				foreach ( $cart->cart as $line ) {
					if ( ! empty( $line->is_restaurant_type ) && empty( $free[ (int) $line->product_id ] ) ) {
						$count += max( 0, (int) $line->quantity );
					}
				}
			}
			/**
			 * How many items of a cart count toward a pickup slot's items limit.
			 *
			 * @since 6.0.8
			 * @param int          $count Items.
			 * @param ec_cart|null $cart  The cart.
			 */
			return max( 0, (int) apply_filters( 'wp_easycart_pickup_slot_cart_items', $count, $cart ) );
		}

		/**
		 * The slot a pickup moment falls in: the next pickup time of the list ( or the moment itself, when it is one ).
		 *
		 * @param DateTimeImmutable $at   The pickup moment.
		 * @param int               $step Minutes between pickup times.
		 * @return DateTimeImmutable
		 */
		public static function slot_of( $at, $step ) {
			$step    = max( 1, (int) $step );
			$minutes = (int) $at->format( 'G' ) * 60 + (int) $at->format( 'i' );
			$slot    = (int) ( ceil( $minutes / $step ) * $step );
			return class_exists( 'wp_easycart_store_hours' ) ? wp_easycart_store_hours::at( $at->setTime( 0, 0 ), $slot ) : $at->setTime( 0, 0 )->modify( '+' . $slot . ' minutes' );
		}

		/**
		 * The status filter of the orders that take a place.
		 *
		 * @return string SQL.
		 */
		private static function status_sql() {
			$skip  = self::SKIP_STATUSES;
			$draft = (int) get_option( 'ec_option_orderstatus_draft', 0 );
			if ( $draft > 0 ) {
				$skip[] = $draft;
			}
			return ' AND o.orderstatus_id NOT IN ( ' . implode( ',', array_map( 'intval', $skip ) ) . ' )';
		}

		/**
		 * The location filter of a location's orders ( every restaurant order while the store has no pickup locations ).
		 *
		 * @param int $id Location.
		 * @return string SQL.
		 */
		private static function location_sql( $id ) {
			global $wpdb;
			$on = class_exists( 'wp_easycart_locations' ) && wp_easycart_locations::enabled();
			return $on ? $wpdb->prepare( ' AND o.location_id = %d', (int) $id ) : '';
		}

		/**
		 * The items filter: restaurant lines not in a category that doesn't count.
		 *
		 * @return string SQL.
		 */
		private static function items_sql() {
			$categories = self::free_categories();
			return ' AND p.is_restaurant_type = 1' . ( $categories ? ' AND d.product_id NOT IN ( SELECT ci.product_id FROM ec_categoryitem ci WHERE ci.category_id IN ( ' . implode( ',', $categories ) . ' ) )' : '' );
		}

		/**
		 * Every slot of a day and the hours past midnight, counted in three queries: orders and items by slot, and the live holds.
		 *
		 * @param int               $id   Location.
		 * @param DateTimeImmutable $day  A moment that day.
		 * @param int               $step Minutes between pickup times.
		 * @return array slots ( "Y-m-d H:i" => orders, items ), holds ( rows: slot, session, items ).
		 */
		private static function buckets( $id, $day, $step ) {
			global $wpdb;
			$key = (int) $id . '|' . $day->format( 'Y-m-d' ) . '|' . (int) $step;
			if ( isset( self::$buckets[ $key ] ) ) {
				return self::$buckets[ $key ];
			}
			$from  = $day->setTime( 0, 0 )->modify( '-1 day' )->format( 'Y-m-d 12:00:00' );
			$to    = $day->setTime( 0, 0 )->modify( '+1 day' )->format( 'Y-m-d 12:00:00' );
			$out   = array(
				'slots' => array(),
				'holds' => array(),
			);
			$where = $wpdb->prepare( 'o.includes_restaurant_type = 1 AND o.pickup_time > %s AND o.pickup_time <= %s', $from, $to ) . self::status_sql() . self::location_sql( $id );
			$tz    = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
			$add   = function ( $time, $what, $count ) use ( &$out, $step, $tz ) {
				$at = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', (string) $time, $tz );
				if ( ! $at ) {
					return;
				}
				$slot = self::slot_of( $at, $step )->format( 'Y-m-d H:i' );
				if ( ! isset( $out['slots'][ $slot ] ) ) {
					$out['slots'][ $slot ] = array(
						'orders' => 0,
						'items'  => 0,
					);
				}
				$out['slots'][ $slot ][ $what ] += (int) $count;
			};
			foreach ( (array) $wpdb->get_results( 'SELECT o.pickup_time AS at, COUNT(*) AS n FROM ec_order o WHERE ' . $where . ' GROUP BY o.pickup_time' ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
				$add( $row->at, 'orders', $row->n );
			}
			foreach ( (array) $wpdb->get_results( 'SELECT o.pickup_time AS at, SUM( d.quantity ) AS n FROM ec_orderdetail d INNER JOIN ec_order o ON o.order_id = d.order_id INNER JOIN ec_product p ON p.product_id = d.product_id WHERE ' . $where . self::items_sql() . ' GROUP BY o.pickup_time' ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
				$add( $row->at, 'items', $row->n );
			}
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT slot_at, session_key, items FROM ec_pickup_slot_hold WHERE location_id = %d AND slot_at > %s AND slot_at <= %s AND expires_at > %s', (int) $id, $from, $to, gmdate( 'Y-m-d H:i:s' ) ) );
			foreach ( (array) $rows as $row ) {
				$out['holds'][] = array(
					'slot'    => substr( (string) $row->slot_at, 0, 16 ),
					'session' => (string) $row->session_key,
					'items'   => (int) $row->items,
				);
			}
			self::$buckets[ $key ] = $out;
			return $out;
		}

		/**
		 * What a slot has taken: its orders and their items, and the places other shoppers hold.
		 *
		 * @param int               $id      Location.
		 * @param DateTimeImmutable $slot    The slot ( slot_of() ).
		 * @param int               $step    Minutes between pickup times.
		 * @param string            $session A cart session whose own hold doesn't count ( session_key() ).
		 * @return array orders, items.
		 */
		public static function used( $id, $slot, $step, $session = '' ) {
			$buckets = self::buckets( (int) $id, $slot, $step );
			$key     = $slot->format( 'Y-m-d H:i' );
			$out     = isset( $buckets['slots'][ $key ] ) ? $buckets['slots'][ $key ] : array(
				'orders' => 0,
				'items'  => 0,
			);
			foreach ( $buckets['holds'] as $hold ) {
				if ( $hold['slot'] === $key && $hold['session'] !== $session ) {
					++$out['orders'];
					$out['items'] += $hold['items'];
				}
			}
			return $out;
		}

		/**
		 * Whether a slot has room for one more order of this many items.
		 *
		 * @param int|null          $location_id A location, or null.
		 * @param DateTimeImmutable $slot        The slot.
		 * @param int               $items       The order's items.
		 * @param string            $session     The shopper's cart session ( their own hold doesn't count ).
		 * @return bool
		 */
		public static function room( $location_id, $slot, $items, $session = '' ) {
			$id     = self::location_id( $location_id );
			$limits = self::limits( $id );
			$used   = self::used( $id, $slot, self::step( $id ), $session );
			return self::fits( $limits, $used, $items );
		}

		/**
		 * Whether one more order fits the limits after what is used.
		 *
		 * @param array $limits orders, items.
		 * @param array $used   orders, items.
		 * @param int   $items  The order's items.
		 * @return bool
		 */
		private static function fits( $limits, $used, $items ) {
			if ( $limits['orders'] > 0 && $used['orders'] + 1 > $limits['orders'] ) {
				return false;
			}
			if ( $limits['items'] > 0 && $items > 0 && $used['items'] + $items > $limits['items'] ) {
				return false;
			}
			return true;
		}

		/**
		 * A location's minutes between pickup times.
		 *
		 * @param int $id Location.
		 * @return int
		 */
		private static function step( $id ) {
			return ( class_exists( 'wp_easycart_locations' ) && method_exists( 'wp_easycart_locations', 'slot_minutes' ) ) ? wp_easycart_locations::slot_minutes( $id ) : max( 1, (int) get_option( 'ec_option_restaurant_schedule_range' ) );
		}

		/**
		 * The shopper's cart session, as a hold keeps it ( a hash ), or '' without one.
		 *
		 * @return string
		 */
		public static function session_key() {
			$id = isset( $GLOBALS['ec_cart_data'] ) && isset( $GLOBALS['ec_cart_data']->ec_cart_id ) ? (string) $GLOBALS['ec_cart_data']->ec_cart_id : '';
			return '' === $id ? '' : md5( 'wpec-pickup-slot|' . $id );
		}

		/**
		 * Whether a pickup time of the lists is full for this cart ( greyed there ).
		 *
		 * @param string       $value "HH:MM" or "Y-m-d HH:MM".
		 * @param ec_cart|null $cart  The cart.
		 * @return bool
		 */
		public static function full( $value, $cart = null ) {
			if ( ! self::on() || ! class_exists( 'wp_easycart_pickup' ) ) {
				return false;
			}
			$at = wp_easycart_pickup::time_moment( $value );
			if ( ! $at ) {
				return false;
			}
			return ! self::room( null, self::slot_of( $at, self::step( self::location_id() ) ), self::cart_items( $cart ), self::session_key() );
		}

		/**
		 * When an ASAP order is ready with the slots' limits: the moment it would be ready, when its slot has room, else the next slot with
		 * room, up to the restaurant's closing; null when none has room.
		 *
		 * @param ec_cart|null      $cart        The cart ( null: one order of no items, the location list's question ).
		 * @param DateTimeImmutable $ready       Now ( or the opening ) and the prep time.
		 * @param int|null          $location_id A location, or null.
		 * @return DateTimeImmutable|null
		 */
		public static function asap_at( $cart, $ready, $location_id = null ) {
			$id = self::location_id( $location_id );
			if ( ! self::on( $id ) ) {
				return $ready;
			}
			$step    = self::step( $id );
			$items   = self::cart_items( $cart );
			$session = self::session_key();
			$hours   = class_exists( 'wp_easycart_store_hours' ) ? wp_easycart_store_hours::covering( 'restaurant', $ready, $id ) : null;
			$closes  = $hours ? $hours['closes'] : $ready;
			$slot    = self::slot_of( $ready, $step );
			for ( $i = 0; $i < 300; $i++ ) {
				if ( $i > 0 && $slot > $closes ) {
					break;
				}
				if ( self::room( $id, $slot, $items, $session ) ) {
					return ( 0 === $i ) ? $ready : $slot;
				}
				$slot = $slot->modify( '+' . $step . ' minutes' );
			}
			return null;
		}

		/**
		 * Whether this server lets one connection hold several named locks ( MySQL 5.7, MariaDB 10.0.2 ): Square's completion asks for the
		 * slot inside its own payment lock, and on an older server a second GET_LOCK would let the first go.
		 *
		 * @return bool
		 */
		private static function several_locks() {
			static $answer = null;
			if ( null === $answer ) {
				global $wpdb;
				$version = (string) $wpdb->get_var( 'SELECT VERSION()' );
				if ( false !== stripos( $version, 'mariadb' ) ) {
					$answer = version_compare( preg_replace( '/^5\.5\.5-/', '', $version ), '10.0.2', '>=' );
				} else {
					$answer = version_compare( $version, '5.7.5', '>=' );
				}
				/**
				 * Whether the slot check may take a named lock while another is held.
				 *
				 * @since 6.0.8
				 * @param bool $answer From the server's version.
				 */
				$answer = (bool) apply_filters( 'wp_easycart_pickup_slot_named_locks', $answer );
			}
			return $answer;
		}

		/**
		 * Hold a place in the slot of this pickup moment for the shopper, if it has room ( Place order, before any payment ). Under a lock
		 * per location where the server allows it; else the hold made first wins ( holds made after it don't count against it ).
		 *
		 * @param ec_cart|null      $cart The cart.
		 * @param DateTimeImmutable $at   The pickup moment.
		 * @return bool Held.
		 */
		public static function claim( $cart, $at ) {
			global $wpdb;
			$session = self::session_key();
			$id      = self::location_id();
			if ( '' === $session || ! self::on( $id ) ) {
				return true;
			}
			$step  = self::step( $id );
			$slot  = self::slot_of( $at, $step );
			$items = self::cart_items( $cart );
			$key   = $slot->format( 'Y-m-d H:i:00' );
			$name  = 'wpec_pickup_slot_' . $id;
			$lock  = self::several_locks() ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 5 )', $name ) ) : 0;
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_pickup_slot_hold WHERE expires_at < %s', gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) );
			$mine    = $wpdb->get_row( $wpdb->prepare( 'SELECT hold_id, location_id, slot_at FROM ec_pickup_slot_hold WHERE session_key = %s', $session ) );
			$expires = gmdate( 'Y-m-d H:i:s', time() + self::HOLD_MINUTES * MINUTE_IN_SECONDS );
			if ( $mine && (int) $mine->location_id === $id && substr( (string) $mine->slot_at, 0, 16 ) === substr( $key, 0, 16 ) ) {
				$hold_id = (int) $mine->hold_id;
				$wpdb->update(
					'ec_pickup_slot_hold',
					array(
						'items'      => $items,
						'expires_at' => $expires,
					),
					array( 'hold_id' => $hold_id ),
					array( '%d', '%s' ),
					array( '%d' )
				);
			} else {
				$wpdb->delete( 'ec_pickup_slot_hold', array( 'session_key' => $session ), array( '%s' ) );
				$wpdb->insert(
					'ec_pickup_slot_hold',
					array(
						'location_id' => $id,
						'slot_at'     => $key,
						'session_key' => $session,
						'items'       => $items,
						'expires_at'  => $expires,
					),
					array( '%d', '%s', '%s', '%d', '%s' )
				);
				$hold_id = (int) $wpdb->insert_id;
			}
			/* Counted fresh: the orders now, and only the holds made before this one ( the first hold wins without a lock ). */
			$from  = $slot->modify( '-' . $step . ' minutes' )->format( 'Y-m-d H:i:s' );
			$where = $wpdb->prepare( 'o.includes_restaurant_type = 1 AND o.pickup_time > %s AND o.pickup_time <= %s', $from, $key ) . self::status_sql() . self::location_sql( $id );
			$used  = array(
				'orders' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_order o WHERE ' . $where ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
				'items'  => (int) $wpdb->get_var( 'SELECT COALESCE( SUM( d.quantity ), 0 ) FROM ec_orderdetail d INNER JOIN ec_order o ON o.order_id = d.order_id INNER JOIN ec_product p ON p.product_id = d.product_id WHERE ' . $where . self::items_sql() ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
			);
			$holds = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS n, COALESCE( SUM( items ), 0 ) AS i FROM ec_pickup_slot_hold WHERE location_id = %d AND slot_at = %s AND expires_at > %s AND session_key != %s AND hold_id < %d', $id, $key, gmdate( 'Y-m-d H:i:s' ), $session, $hold_id ) );
			if ( $holds ) {
				$used['orders'] += (int) $holds->n;
				$used['items']  += (int) $holds->i;
			}
			$held = $hold_id > 0 && self::fits( self::limits( $id ), $used, $items );
			if ( ! $held && $hold_id > 0 ) {
				$wpdb->delete( 'ec_pickup_slot_hold', array( 'hold_id' => $hold_id ), array( '%d' ) );
			}
			if ( 1 === $lock ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) );
			}
			self::$buckets = array();
			return $held;
		}

		/**
		 * Let the shopper's hold go ( the order was made, which now takes the place ).
		 *
		 * @param string|null $session A session key, or null ( the shopper's ).
		 */
		public static function release( $session = null ) {
			global $wpdb;
			$session = null === $session ? self::session_key() : (string) $session;
			if ( '' !== $session && self::ready() ) {
				$wpdb->delete( 'ec_pickup_slot_hold', array( 'session_key' => $session ), array( '%s' ) );
				self::$buckets = array();
			}
		}

		/** A new order takes the place its shopper held ( wpeasycart_order_inserted ). */
		public static function order_inserted() {
			self::release();
		}

		/**
		 * What stops a restaurant cart's pickup for the slots' limits, holding the place when it fits ( wp_easycart_pickup::error(), so
		 * every way to pay asks before any money is taken ): '' | restaurant_full ( ASAP finds no slot with room before closing, or the cart
		 * has more items than a slot takes ) | restaurant_slot_full ( the time chosen filled up ).
		 *
		 * @param ec_cart $cart The cart.
		 * @return string
		 */
		public static function check( $cart ) {
			if ( ! is_object( $cart ) || ! method_exists( $cart, 'has_restaurant_items' ) || ! $cart->has_restaurant_items() || ! class_exists( 'wp_easycart_pickup' ) || ! self::on() ) {
				return '';
			}
			$time = wp_easycart_pickup::chosen_restaurant_time();
			if ( '' !== $time ) {
				$at = wp_easycart_pickup::time_moment( $time );
				return ( ! $at || self::claim( $cart, $at ) ) ? '' : 'restaurant_slot_full';
			}
			for ( $try = 0; $try < 3; $try++ ) {
				$at = wp_easycart_pickup::order_moment( $cart );
				if ( ! $at ) {
					return 'restaurant_full';
				}
				if ( self::claim( $cart, $at ) ) {
					return '';
				}
				self::forget();
			}
			return 'restaurant_full';
		}

		/**
		 * The busiest pickup slots in a range, for Reports: a location's orders and items by pickup time, most first.
		 *
		 * @param string   $from        "Y-m-d" ( the store's days ).
		 * @param string   $to          "Y-m-d", included.
		 * @param int|null $location_id A location, or 0 ( every location ).
		 * @param int      $limit       Rows.
		 * @param string   $extra_sql   More conditions on ec_order o, already prepared ( Reports' filters: location, Works at ).
		 * @return array[] time ( "H:i" ), orders, items, days ( days with an order then ).
		 */
		public static function busiest( $from, $to, $location_id = 0, $limit = 10, $extra_sql = '' ) {
			global $wpdb;
			$where = $wpdb->prepare( 'o.includes_restaurant_type = 1 AND o.pickup_time >= %s AND o.pickup_time < %s', $from . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $to . ' +1 day' ) ) . ' 00:00:00' ) . self::status_sql() . ( $location_id ? $wpdb->prepare( ' AND o.location_id = %d', (int) $location_id ) : '' ) . (string) $extra_sql;
			$step  = self::step( (int) $location_id );
			$rows  = $wpdb->get_results( 'SELECT o.order_id, o.pickup_time AS at, ( SELECT COALESCE( SUM( d.quantity ), 0 ) FROM ec_orderdetail d WHERE d.order_id = o.order_id ) AS items FROM ec_order o WHERE ' . $where ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
			$tz    = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
			$out   = array();
			foreach ( (array) $rows as $row ) {
				$at = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', (string) $row->at, $tz );
				if ( ! $at ) {
					continue;
				}
				$slot = self::slot_of( $at, $step );
				$time = $slot->format( 'H:i' );
				if ( ! isset( $out[ $time ] ) ) {
					$out[ $time ] = array(
						'time'   => $time,
						'orders' => 0,
						'items'  => 0,
						'days'   => array(),
					);
				}
				++$out[ $time ]['orders'];
				$out[ $time ]['items']                           += (int) $row->items;
				$out[ $time ]['days'][ $slot->format( 'Y-m-d' ) ] = true;
			}
			foreach ( $out as $time => $row ) {
				$out[ $time ]['days'] = count( $row['days'] );
			}
			usort(
				$out,
				function ( $a, $b ) {
					return ( $b['orders'] !== $a['orders'] ) ? $b['orders'] - $a['orders'] : strcmp( $a['time'], $b['time'] );
				}
			);
			return array_slice( array_values( $out ), 0, max( 1, (int) $limit ) );
		}
	}

	add_action( 'wpeasycart_order_inserted', array( 'wp_easycart_pickup_slots', 'order_inserted' ), 40 );

endif;
