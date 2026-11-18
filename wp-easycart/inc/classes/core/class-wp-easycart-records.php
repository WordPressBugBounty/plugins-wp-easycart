<?php
/**
 * The store's records as other systems read them: orders ( with their lines, fees and packages ), order statuses, customers,
 * newsletter subscribers, subscriptions, products ( with their variations ), abandoned carts, customer reviews, EU withdrawal
 * statements and downloads.
 *
 * One reading of each record for everything that hands store data to another system: WP EasyCart API's routes and webhooks
 * read these, and WP EasyCart for Zapier and the AI assistant tools can map their own shapes from them, so an order means the
 * same in each. Plain arrays only ( the API adds its links, Zapier flattens ).
 *
 * Rules: dates are ISO 8601 in UTC or null ( dates WP EasyCart writes with the database clock, NOW(), are moved by the
 * database's own offset: db_time(); dates written in UTC are read as such: utc_time() ); money is a number in the record's
 * currency ( an order's own, else the store's base currency ) rounded to that currency's decimals; text is unslashed and
 * decoded, HTML fields are unslashed only. Never in a record: passwords and their hashes, guest keys, session ids, card
 * numbers or digits, gateway ids and tokens ( Stripe, Square, PayPal ), admin notes, IP addresses.
 *
 * Lists build many records: prime_orders() reads every line, option, fee and package of a page of orders in four queries.
 * Every record passes the filter wp_easycart_record ( $record, $type, $row ).
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_records' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.
	/**
	 * Records.
	 *
	 * @since 6.0.7
	 */
	final class wp_easycart_records {

		/**
		 * Seconds the database clock is ahead of UTC ( this request ).
		 *
		 * @var int|null
		 */
		private static $offset = null;

		/**
		 * Lines, options, fees and packages read ahead for orders: order_id => array( lines, options, fees, shipments ).
		 *
		 * @var array
		 */
		private static $primed = array();

		/**
		 * Role and volume prices read ahead for a page of products: product_id => array( roles, tiers ), each taken once.
		 *
		 * @var array
		 */
		private static $price_rules = array();

		/**
		 * The currency a record's money is written in, while one is built.
		 *
		 * @var string
		 */
		private static $currency = '';

		// Formatting.

		/**
		 * Seconds the database server's NOW() is ahead of UTC, to the minute.
		 *
		 * @return int
		 */
		public static function db_offset() {
			if ( null === self::$offset ) {
				global $wpdb;
				$value        = $wpdb->get_var( 'SELECT TIMESTAMPDIFF( SECOND, UTC_TIMESTAMP(), NOW() )' );
				self::$offset = is_numeric( $value ) ? (int) round( (int) $value / 60 ) * 60 : 0;
			}
			return self::$offset;
		}

		/**
		 * A unix time from a UTC date ( or digits ), or 0.
		 *
		 * @param mixed $value Date.
		 * @return int
		 */
		public static function utc_time( $value ) {
			$value = trim( (string) $value );
			if ( '' === $value || 0 === strpos( $value, '0000-00-00' ) ) {
				return 0;
			}
			if ( ctype_digit( $value ) ) {
				return (int) $value;
			}
			$time = strtotime( $value . ' UTC' );
			return false === $time ? 0 : $time;
		}

		/**
		 * A unix time from a date written with the database clock, or 0.
		 *
		 * @param mixed $value Date.
		 * @return int
		 */
		public static function db_time( $value ) {
			$time = self::utc_time( $value );
			if ( $time <= 0 || ctype_digit( trim( (string) $value ) ) ) {
				return $time;
			}
			return $time - self::db_offset();
		}

		/**
		 * ISO 8601 in UTC, or null.
		 *
		 * @param int $time Unix time.
		 * @return string|null
		 */
		public static function iso( $time ) {
			return (int) $time > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', (int) $time ) : null;
		}

		/**
		 * The store's base currency ( ISO 4217 ).
		 *
		 * @return string
		 */
		public static function base_currency() {
			$code = strtoupper( trim( (string) get_option( 'ec_option_base_currency', 'USD' ) ) );
			return '' !== $code ? $code : 'USD';
		}

		/**
		 * Decimals a currency is written with.
		 *
		 * @param string $code ISO 4217.
		 * @return int
		 */
		public static function decimals( $code ) {
			$code = strtoupper( (string) $code );
			if ( in_array( $code, array( 'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' ), true ) ) {
				return 0;
			}
			if ( in_array( $code, array( 'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' ), true ) ) {
				return 3;
			}
			return 2;
		}

		/**
		 * Money as a number in the currency of the record being built ( else the base currency ).
		 *
		 * @param mixed $value Amount.
		 * @return float
		 */
		public static function money( $value ) {
			return round( (float) $value, self::decimals( '' !== self::$currency ? self::$currency : self::base_currency() ) );
		}

		/**
		 * Stored text as people read it.
		 *
		 * @param mixed $value Text.
		 * @return string
		 */
		public static function text( $value ) {
			return is_scalar( $value ) ? trim( wp_specialchars_decode( wp_unslash( (string) $value ), ENT_QUOTES ) ) : '';
		}

		/**
		 * Stored HTML, unslashed.
		 *
		 * @param mixed $value HTML.
		 * @return string
		 */
		private static function html( $value ) {
			return is_scalar( $value ) ? trim( wp_unslash( (string) $value ) ) : '';
		}

		/**
		 * A column's value, or a default when the row has no such column ( an older database ).
		 *
		 * @param object $row     Row.
		 * @param string $column  Column.
		 * @param mixed  $fallback Value when the column is missing.
		 * @return mixed
		 */
		private static function col( $row, $column, $fallback = '' ) {
			return ( is_object( $row ) && isset( $row->$column ) ) ? $row->$column : $fallback;
		}

		/**
		 * An address from an order's billing_* / shipping_* columns, or an ec_address row's.
		 *
		 * @param object|null $row    Row.
		 * @param string      $prefix billing | shipping, or '' for an ec_address row.
		 * @return array first_name, last_name, company, address_1, address_2, city, state, postcode, country, phone.
		 */
		public static function address( $row, $prefix = '' ) {
			$get = function ( $column ) use ( $row, $prefix ) {
				return self::text( self::col( $row, ( '' !== $prefix ? $prefix . '_' : '' ) . $column ) );
			};
			return array(
				'first_name' => $get( 'first_name' ),
				'last_name'  => $get( 'last_name' ),
				'company'    => $get( 'company_name' ),
				'address_1'  => $get( 'address_line_1' ),
				'address_2'  => $get( 'address_line_2' ),
				'city'       => $get( 'city' ),
				'state'      => $get( 'state' ),
				'postcode'   => $get( 'zip' ),
				'country'    => $get( 'country' ),
				'phone'      => $get( 'phone' ),
			);
		}

		/**
		 * The filter every record passes.
		 *
		 * @param array  $record Record.
		 * @param string $type   order | order_line | shipment | order_status | customer | subscriber | subscription | product | variation | abandoned_cart.
		 * @param mixed  $row    The row it was built from.
		 * @return array
		 */
		private static function done( $record, $type, $row ) {
			/**
			 * A record as other systems read it ( WP EasyCart API, its webhooks ). Add fields; never take one away or change
			 * one's meaning, since integrations rely on them.
			 *
			 * @since 6.0.7
			 * @param array  $record Record.
			 * @param string $type   order, order_line, shipment, order_status, customer, customer_role, subscriber,
			 *                       subscription, subscription_change, subscription_plan, product, variation, category,
			 *                       manufacturer, option_set, abandoned_cart, review, withdrawal, download, stock_change or booking.
			 * @param mixed  $row    The row it was built from.
			 */
			$record = apply_filters( 'wp_easycart_record', $record, $type, $row );
			return is_array( $record ) ? $record : array();
		}

		// Orders.

		/**
		 * An order row with its status name and paid flag, or null.
		 *
		 * @param int $order_id Order.
		 * @return object|null
		 */
		public static function order_row( $order_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT o.*, s.order_status AS wpec_status_name, s.is_approved AS wpec_status_paid FROM ec_order o LEFT JOIN ec_orderstatus s ON s.status_id = o.orderstatus_id WHERE o.order_id = %d', (int) $order_id ) );
			return $row ? $row : null;
		}

		/**
		 * The SELECT order_row() uses, for lists that build many records ( add WHERE, ORDER BY and LIMIT ).
		 *
		 * @return string
		 */
		public static function order_select() {
			return 'SELECT o.*, s.order_status AS wpec_status_name, s.is_approved AS wpec_status_paid FROM ec_order o LEFT JOIN ec_orderstatus s ON s.status_id = o.orderstatus_id';
		}

		/**
		 * The order counts as paid ( its status is a paid one; a fully refunded order was paid ).
		 *
		 * @param object $row Order row.
		 * @return bool
		 */
		public static function is_paid( $row ) {
			if ( 16 === (int) $row->orderstatus_id ) {
				return true;
			}
			if ( isset( $row->wpec_status_paid ) ) {
				return 1 === (int) $row->wpec_status_paid;
			}
			if ( isset( $row->is_approved ) ) {
				return 1 === (int) $row->is_approved;
			}
			global $wpdb;
			return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT is_approved FROM ec_orderstatus WHERE status_id = %d', (int) $row->orderstatus_id ) );
		}

		/**
		 * Read every line, option, fee and package of these orders at once, for the order() calls that follow.
		 *
		 * @param int[] $order_ids Orders.
		 */
		public static function prime_orders( $order_ids ) {
			global $wpdb;
			$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $order_ids ) ) ) );
			if ( ! $ids ) {
				return;
			}
			foreach ( $ids as $id ) {
				self::$primed[ $id ] = array(
					'lines'     => array(),
					'options'   => array(),
					'fees'      => array(),
					'shipments' => array(),
				);
			}
			$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is only %d placeholders.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM ec_orderdetail WHERE order_id IN ( $in ) ORDER BY orderdetail_id", $ids ) ) as $line ) {
				self::$primed[ (int) $line->order_id ]['lines'][] = $line;
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT oo.*, od.order_id AS wpec_order_id FROM ec_order_option oo JOIN ec_orderdetail od ON od.orderdetail_id = oo.orderdetail_id WHERE od.order_id IN ( $in ) ORDER BY oo.orderdetail_id, oo.option_order, oo.order_option_id", $ids ) ) as $option ) {
				self::$primed[ (int) $option->wpec_order_id ]['options'][ (int) $option->orderdetail_id ][] = $option;
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM ec_order_fee WHERE order_id IN ( $in ) ORDER BY order_fee_id", $ids ) ) as $fee ) {
				self::$primed[ (int) $fee->order_id ]['fees'][] = $fee;
			}
			// phpcs:enable
			if ( class_exists( 'wp_easycart_shipments' ) && wp_easycart_shipments::ready() ) {
				foreach ( $ids as $id ) {
					self::$primed[ $id ]['shipments'] = wp_easycart_shipments::for_order( $id, array( 'voided' => true ) );
				}
			}
		}

		/**
		 * Forget orders read ahead ( after a write, or between batches ).
		 *
		 * @param int|null $order_id One order, or null for all.
		 */
		public static function forget( $order_id = null ) {
			if ( null === $order_id ) {
				self::$primed = array();
			} else {
				unset( self::$primed[ (int) $order_id ] );
			}
		}

		/**
		 * An order's rows of one kind ( read ahead, else read now ).
		 *
		 * @param int    $order_id Order.
		 * @param string $kind     lines | options | fees | shipments.
		 * @return array
		 */
		private static function order_part( $order_id, $kind ) {
			if ( ! isset( self::$primed[ (int) $order_id ] ) ) {
				self::prime_orders( array( (int) $order_id ) );
				$part = self::$primed[ (int) $order_id ][ $kind ];
				unset( self::$primed[ (int) $order_id ] );
				return $part;
			}
			return self::$primed[ (int) $order_id ][ $kind ];
		}

		/**
		 * An order.
		 *
		 * @param int|object $order Order ID, or a row from order_row() / order_select().
		 * @param array      $args  lines, fees, shipments ( each true by default ).
		 * @return array|null
		 */
		public static function order( $order, $args = array() ) {
			$row = is_object( $order ) ? $order : self::order_row( (int) $order );
			if ( ! $row ) {
				return null;
			}
			$args           = wp_parse_args(
				$args,
				array(
					'lines'     => true,
					'fees'      => true,
					'shipments' => true,
				)
			);
			$order_id       = (int) $row->order_id;
			$code           = strtoupper( trim( (string) self::col( $row, 'currency_code' ) ) );
			$previous       = self::$currency;
			self::$currency = '' !== $code ? $code : self::base_currency();

			if ( ! isset( $row->wpec_status_name ) ) {
				global $wpdb;
				$status                = $wpdb->get_row( $wpdb->prepare( 'SELECT order_status, is_approved FROM ec_orderstatus WHERE status_id = %d', (int) $row->orderstatus_id ) );
				$row->wpec_status_name = $status ? $status->order_status : '';
				$row->wpec_status_paid = $status ? (int) $status->is_approved : 0;
			}
			$status_name = function_exists( 'wp_easycart_order_status_label' ) ? (string) wp_easycart_order_status_label( (int) $row->orderstatus_id, (string) $row->wpec_status_name ) : (string) $row->wpec_status_name;

			$lines = array();
			$count = 0;
			if ( $args['lines'] ) {
				$options = self::order_part( $order_id, 'options' );
				foreach ( self::order_part( $order_id, 'lines' ) as $line ) {
					$record  = self::order_line( $line, isset( $options[ (int) $line->orderdetail_id ] ) ? $options[ (int) $line->orderdetail_id ] : array() );
					$count  += $record['quantity'];
					$lines[] = $record;
				}
			}
			$fees     = array();
			$fees_sum = 0.0;
			foreach ( $args['fees'] ? self::order_part( $order_id, 'fees' ) : array() as $fee ) {
				$fees[]    = array(
					'label' => self::text( $fee->fee_label ),
					'rate'  => (float) $fee->fee_rate,
					'total' => self::money( $fee->fee_total ),
				);
				$fees_sum += (float) $fee->fee_total;
			}
			$shipments = array();
			foreach ( $args['shipments'] ? self::order_part( $order_id, 'shipments' ) : array() as $shipment ) {
				$shipments[] = self::shipment( $shipment );
			}

			$record = array(
				'id'               => $order_id,
				'number'           => (string) $order_id,
				'external_id'      => '' !== trim( (string) self::col( $row, 'external_id' ) ) ? self::text( self::col( $row, 'external_id' ) ) : null, /* 6.0.7: the order number another system gave it ( WP EasyCart API ) */
				'status'           => array(
					'id'      => (int) $row->orderstatus_id,
					'name'    => self::text( $status_name ),
					'is_paid' => self::is_paid( $row ),
				),
				'created_at'       => self::iso( self::db_time( $row->order_date ) ),
				'updated_at'       => self::iso( self::db_time( $row->last_updated ) ),
				'paid_at'          => self::iso( self::utc_time( self::col( $row, 'paid_at' ) ) ),
				'fulfilled_at'     => self::iso( self::utc_time( self::col( $row, 'fulfilled_at' ) ) ),
				'currency'         => self::$currency,
				'customer'         => array(
					'id'       => max( 0, (int) $row->user_id ),
					'email'    => self::text( $row->user_email ),
					'is_guest' => (int) $row->user_id <= 0,
				),
				'totals'           => array(
					'subtotal'  => self::money( $row->sub_total ),
					'discount'  => self::money( $row->discount_total ),
					'gift_card' => self::money( self::col( $row, 'giftcard_total', 0 ) ),
					'shipping'  => self::money( $row->shipping_total ),
					'tax'       => self::money( $row->tax_total ),
					'vat'       => self::money( $row->vat_total ),
					'gst'       => self::money( $row->gst_total ),
					'pst'       => self::money( $row->pst_total ),
					'hst'       => self::money( $row->hst_total ),
					'duty'      => self::money( $row->duty_total ),
					'tip'       => self::money( $row->tip_total ),
					'fees'      => self::money( $fees_sum ),
					'refunded'  => self::money( $row->refund_total ),
					'total'     => self::money( $row->grand_total ),
				),
				'payment'          => self::payment( $row ),
				'discounts'        => self::discounts( $row ),
				'shipping'         => array(
					'method'          => self::text( $row->shipping_method ),
					'carrier'         => self::text( $row->shipping_carrier ),
					'tracking_number' => self::text( $row->tracking_number ),
				),
				'pickup'           => self::pickup( $row ),
				'billing_address'  => self::address( $row, 'billing' ),
				'shipping_address' => self::address( $row, 'shipping' ),
				'vat_number'       => self::text( self::col( $row, 'vat_registration_number' ) ),
				'po_number'        => self::text( self::col( $row, 'po_number' ) ),
				'customer_note'    => self::text( $row->order_customer_notes ),
				'gift'             => array(
					'is_gift'         => 1 === (int) self::col( $row, 'is_gift', 0 ),
					'message'         => self::text( self::col( $row, 'gift_message' ) ),
					'recipient_email' => self::text( self::col( $row, 'gift_recipient_email' ) ),
				),
				'source'           => array(
					'first' => array(
						'type' => self::text( self::col( $row, 'source_type' ) ),
						'name' => self::text( self::col( $row, 'source_name' ) ),
					),
					'last'  => array(
						'type' => self::text( self::col( $row, 'last_source_type' ) ),
						'name' => self::text( self::col( $row, 'last_source_name' ) ),
					),
				),
				'item_count'       => $count,
			);
			if ( $args['lines'] ) {
				$record['lines'] = $lines;
			}
			if ( $args['fees'] ) {
				$record['fees'] = $fees;
			}
			if ( $args['shipments'] ) {
				$record['shipments'] = $shipments;
			}
			$record         = self::done( $record, 'order', $row );
			self::$currency = $previous;
			return $record;
		}

		/**
		 * When and where the customer collects a restaurant, preorder or Free Local Pickup order, or null for an order that ships.
		 * The time is the store's wall clock, written with its offset.
		 *
		 * 6.0.8 ( the restaurant orders plan's 0b ): Free Local Pickup orders are kind local ( they read as shipped before ), and
		 * location names the pickup location ( id, name, address, phone, email ) or is null.
		 *
		 * @param object $row Order row.
		 * @return array|null kind ( restaurant | preorder | local ), at ( ISO 8601 with the store's offset, or null ), asap, location_id,
		 *                    location.
		 */
		public static function pickup( $row ) {
			if ( class_exists( 'wp_easycart_order_pickup' ) ) {
				$details = wp_easycart_order_pickup::details( $row );
				if ( ! $details ) {
					return null;
				}
				/* asap as it always read ( the column ), local pickup none. */
				$details['asap'] = 'local' !== $details['kind'] && 1 === (int) self::col( $row, 'pickup_asap', 0 );
				return $details;
			}
			if ( ! empty( $row->includes_restaurant_type ) ) {
				$kind  = 'restaurant';
				$value = (string) self::col( $row, 'pickup_time' );
			} elseif ( ! empty( $row->includes_preorder_items ) ) {
				$kind  = 'preorder';
				$value = (string) self::col( $row, 'pickup_date' );
			} else {
				return null;
			}
			$at = null;
			if ( preg_match( '/^(\d{4})-\d{2}-\d{2}/', trim( $value ), $match ) && (int) $match[1] >= 2000 ) {
				try {
					$date = new DateTime( trim( $value ), function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );
					$at   = $date->format( 'c' );
				} catch ( Exception $e ) {
					$at = null;
				}
			}
			return array(
				'kind'        => $kind,
				'at'          => $at,
				'asap'        => 1 === (int) self::col( $row, 'pickup_asap', 0 ),
				'location_id' => (int) self::col( $row, 'location_id', 0 ),
			);
		}

		/**
		 * What was paid toward an order ( WP EasyCart's order payments: deposits, balances, orders edited after payment ).
		 *
		 * @param object $row Order row.
		 * @return array method, paid, due, state ( unpaid | partial | paid | overpaid | refunded | cancelled ).
		 */
		public static function payment( $row ) {
			$method = self::text( $row->payment_method );
			if ( class_exists( 'wp_easycart_order_payments' ) ) {
				$summary = wp_easycart_order_payments::summary( $row );
				if ( is_array( $summary ) && isset( $summary['paid'], $summary['due'], $summary['state'] ) ) {
					return array(
						'method' => $method,
						'paid'   => self::money( $summary['paid'] ),
						'due'    => self::money( $summary['due'] ),
						'state'  => (string) $summary['state'],
					);
				}
			}
			$paid = self::is_paid( $row );
			return array(
				'method' => $method,
				'paid'   => $paid ? self::money( $row->grand_total ) : 0.0,
				'due'    => $paid ? 0.0 : self::money( $row->grand_total ),
				'state'  => 16 === (int) $row->orderstatus_id ? 'refunded' : ( 19 === (int) $row->orderstatus_id ? 'cancelled' : ( $paid ? 'paid' : 'unpaid' ) ),
			);
		}

		/**
		 * The codes the shopper entered and the automatic offers that applied ( classic coupons and Offers ).
		 *
		 * @param object $row Order row.
		 * @return array codes, promotions ( each once, in any case ).
		 */
		public static function discounts( $row ) {
			$promo_code = wp_unslash( (string) self::col( $row, 'promo_code' ) );
			$offers     = self::col( $row, 'applied_offers' );
			$codes      = array( $promo_code );
			$promotions = array();
			if ( class_exists( 'wp_easycart_order_discounts' ) ) {
				$codes      = (array) wp_easycart_order_discounts::codes( $promo_code, $offers );
				$promotions = (array) wp_easycart_order_discounts::promotions( $offers );
			}
			return array(
				'codes'      => self::unique( $codes ),
				'promotions' => self::unique( $promotions ),
			);
		}

		/**
		 * Names or codes as people read them, each once ( any case ), empty ones left out.
		 *
		 * @param array $values Values.
		 * @return string[]
		 */
		private static function unique( $values ) {
			$out = array();
			foreach ( $values as $value ) {
				$value = self::text( $value );
				if ( '' === $value ) {
					continue;
				}
				foreach ( $out as $kept ) {
					if ( 0 === strcasecmp( $kept, $value ) ) {
						continue 2;
					}
				}
				$out[] = $value;
			}
			return $out;
		}

		/**
		 * One order line.
		 *
		 * @param object $line    ec_orderdetail row.
		 * @param array  $options Its ec_order_option rows ( modifiers ).
		 * @return array
		 */
		public static function order_line( $line, $options = array() ) {
			$choices = array();
			for ( $i = 1; $i <= 5; $i++ ) {
				$value = self::text( self::col( $line, 'optionitem_name_' . $i ) );
				if ( '' === $value ) {
					continue;
				}
				$name      = class_exists( 'wp_easycart_option_names' ) ? wp_easycart_option_names::order_label( $line, $i ) : self::text( self::col( $line, 'optionitem_label_' . $i ) );
				$choices[] = array(
					'name'  => self::text( $name ),
					'value' => $value,
				);
			}
			$modifiers = array();
			foreach ( (array) $options as $option ) {
				$label = (string) ( '' !== (string) self::col( $option, 'option_label' ) ? $option->option_label : self::col( $option, 'option_name' ) );
				if ( class_exists( 'wp_easycart_option_names' ) ) {
					$label = wp_easycart_option_names::recorded( $label, (int) self::col( $option, 'order_option_id', 0 ), 'order_option' );
				}
				$value       = '' !== (string) self::col( $option, 'option_value' ) ? self::col( $option, 'option_value' ) : self::col( $option, 'optionitem_name' );
				$modifiers[] = array(
					'name'  => self::text( $label ),
					'type'  => sanitize_key( (string) self::col( $option, 'option_type' ) ),
					'value' => self::text( $value ),
				);
			}
			$provider = (string) self::col( $line, 'fulfillment_provider' );
			$record   = array(
				'id'                => (int) $line->orderdetail_id,
				'product_id'        => (int) $line->product_id,
				'variation_id'      => (int) self::col( $line, 'optionitemquantity_id', 0 ),
				'sku'               => self::text( $line->model_number ),
				'title'             => self::text( $line->title ),
				'quantity'          => (int) $line->quantity,
				'refunded_quantity' => (int) self::col( $line, 'refunded_quantity', 0 ),
				'unit_price'        => self::money( $line->unit_price ),
				'total'             => self::money( $line->total_price ),
				'discounts'         => array(
					'promotion' => self::money( self::col( $line, 'total_discount_promotion', 0 ) ),
					'coupon'    => self::money( self::col( $line, 'total_discount_coupon', 0 ) ),
				),
				'vat_rate'          => (float) self::col( $line, 'vat_rate', 0 ),
				'choices'           => $choices,
				'modifiers'         => $modifiers,
				'is_shippable'      => 1 === (int) self::col( $line, 'is_shippable', 0 ),
				'is_download'       => 1 === (int) self::col( $line, 'is_download', 0 ),
				'is_gift_card'      => 1 === (int) self::col( $line, 'is_giftcard', 0 ),
				'is_taxable'        => 1 === (int) self::col( $line, 'is_taxable', 0 ),
				'is_free_gift'      => 1 === (int) self::col( $line, 'is_free_gift', 0 ),
				'fulfillment'       => '' !== $provider ? array(
					'provider' => sanitize_key( $provider ),
					'status'   => sanitize_key( (string) self::col( $line, 'fulfillment_status' ) ),
				) : null,
				'form'              => self::order_line_form( $line ),
			);
			return self::done( $record, 'order_line', $line );
		}

		/**
		 * An order line's product form ( 6.0.8 ): the form plugin, the form, its entry and the answers as the order keeps them
		 * ( a file by its name, never where it is kept ), or null.
		 *
		 * @param object $line ec_orderdetail row.
		 * @return array|null provider, form_id, title, entry_id, entry_state, price_each, price_once, answers ( label, value, type,
		 *                    is_file, customer: shown to the customer ).
		 */
		public static function order_line_form( $line ) {
			if ( ! class_exists( 'wp_easycart_product_forms' ) || ! method_exists( 'wp_easycart_product_forms', 'order_forms' ) || ! wp_easycart_product_forms::has_orders() ) {
				return null;
			}
			$order_id       = (int) self::col( $line, 'order_id', 0 );
			$orderdetail_id = (int) self::col( $line, 'orderdetail_id', 0 );
			$forms          = wp_easycart_product_forms::order_forms( $order_id );
			$rows           = wp_easycart_product_forms::order_rows( $order_id );
			$form           = isset( $forms[ $orderdetail_id ] ) ? $forms[ $orderdetail_id ] : null;
			$answers        = array();
			foreach ( isset( $rows[ $orderdetail_id ] ) ? $rows[ $orderdetail_id ] : array() as $row ) {
				$show_on   = array_filter( explode( ',', (string) $row->show_on ) );
				$answers[] = array(
					'label'    => self::text( $row->field_label ),
					'value'    => self::text( $row->display_value ),
					'type'     => sanitize_key( (string) $row->field_type ),
					'is_file'  => 'file' === (string) $row->field_type,
					'customer' => (bool) array_intersect( wp_easycart_product_forms::SURFACES['customer'], $show_on ),
				);
			}
			if ( ! $form && ! $answers ) {
				return null;
			}
			return array(
				'provider'    => $form ? sanitize_key( (string) $form->provider ) : '',
				'form_id'     => $form ? (string) $form->form_id : '',
				'title'       => $form ? self::text( $form->form_title ) : '',
				'entry_id'    => ( $form && '' !== (string) $form->entry_id ) ? (string) $form->entry_id : null,
				'entry_state' => $form ? sanitize_key( (string) $form->entry_state ) : '',
				'price_each'  => self::money( $form ? $form->price_each : 0 ),
				'price_once'  => self::money( $form ? $form->price_once : 0 ),
				'answers'     => $answers,
			);
		}

		/**
		 * One package ( a row from wp_easycart_shipments::for_order() ).
		 *
		 * @param object $row Package.
		 * @return array
		 */
		public static function shipment( $row ) {
			$items = array();
			foreach ( is_array( self::col( $row, 'items', array() ) ) ? $row->items : array() as $line_id => $quantity ) {
				$items[] = array(
					'line_id'  => (int) $line_id,
					'quantity' => (int) $quantity,
				);
			}
			$url    = class_exists( 'wp_easycart_shipments' ) ? (string) wp_easycart_shipments::tracking_url( $row ) : (string) self::col( $row, 'tracking_url' );
			$record = array(
				'id'              => (int) $row->shipment_id,
				'status'          => sanitize_key( (string) $row->status ),
				'is_return'       => ! empty( $row->is_return ),
				'carrier'         => self::text( $row->carrier ),
				'service'         => self::text( $row->service ),
				'tracking_number' => self::text( $row->tracking_number ),
				'tracking_url'    => '' !== $url ? esc_url_raw( $url ) : '',
				'tracking_status' => sanitize_key( (string) self::col( $row, 'tracking_status' ) ),
				'package'         => array(
					'name'   => self::text( self::col( $row, 'package_name' ) ),
					'length' => (float) self::col( $row, 'length', 0 ),
					'width'  => (float) self::col( $row, 'width', 0 ),
					'height' => (float) self::col( $row, 'height', 0 ),
					'weight' => (float) self::col( $row, 'weight', 0 ),
				),
				'items'           => $items,
				'provider'        => sanitize_key( (string) self::col( $row, 'provider' ) ),
				'created_at'      => self::iso( self::utc_time( self::col( $row, 'created_at' ) ) ),
				'shipped_at'      => self::iso( self::utc_time( self::col( $row, 'shipped_at' ) ) ),
				'delivered_at'    => self::iso( self::utc_time( self::col( $row, 'delivered_at' ) ) ),
			);
			return self::done( $record, 'shipment', $row );
		}

		/**
		 * The store's order statuses ( archived ones left out ), names as the admin shows them.
		 *
		 * @return array
		 */
		public static function order_statuses() {
			global $wpdb;
			$rows = $wpdb->get_results( 'SELECT status_id, order_status, is_approved FROM ec_orderstatus WHERE is_archieved = 0 OR is_archieved IS NULL ORDER BY status_id' );
			$out  = array();
			foreach ( (array) $rows as $row ) {
				$name  = function_exists( 'wp_easycart_order_status_label' ) ? (string) wp_easycart_order_status_label( (int) $row->status_id, (string) $row->order_status ) : (string) $row->order_status;
				$out[] = self::done(
					array(
						'id'      => (int) $row->status_id,
						'name'    => self::text( $name ),
						'is_paid' => 1 === (int) $row->is_approved,
					),
					'order_status',
					$row
				);
			}
			return $out;
		}

		// Customers.

		/**
		 * A customer account.
		 *
		 * @param int|object $user User ID or ec_user row.
		 * @return array|null
		 */
		public static function customer( $user ) {
			global $wpdb;
			$row = is_object( $user ) ? $user : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_user WHERE user_id = %d', (int) $user ) );
			if ( ! $row ) {
				return null;
			}
			$address = function ( $id ) use ( $wpdb ) {
				return (int) $id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_address WHERE address_id = %d', (int) $id ) ) : null;
			};
			$record  = array(
				'id'               => (int) $row->user_id,
				'email'            => self::text( $row->email ),
				'first_name'       => self::text( $row->first_name ),
				'last_name'        => self::text( $row->last_name ),
				'role'             => self::text( $row->user_level ),
				'is_subscriber'    => 1 === (int) $row->is_subscriber,
				'vat_number'       => self::text( self::col( $row, 'vat_registration_number' ) ),
				'email_other'      => self::text( self::col( $row, 'email_other' ) ),
				'tax_exempt'       => 1 === (int) self::col( $row, 'exclude_tax', 0 ),
				'free_shipping'    => 1 === (int) self::col( $row, 'exclude_shipping', 0 ),
				'created_at'       => self::iso( self::db_time( self::col( $row, 'date_created' ) ) ),
				'last_login_at'    => self::iso( self::db_time( self::col( $row, 'last_login' ) ) ),
				'billing_address'  => self::address( $address( $row->default_billing_address_id ) ),
				'shipping_address' => self::address( $address( $row->default_shipping_address_id ) ),
				'totals'           => array(
					'orders'        => (int) self::col( $row, 'completed_order_count', 0 ),
					'spent'         => self::money( self::col( $row, 'lifetime_spend', 0 ) ),
					'last_order_at' => self::iso( self::db_time( self::col( $row, 'last_order_date' ) ) ),
				),
			);
			return self::done( $record, 'customer', $row );
		}

		/**
		 * A customer role ( 6.0.7 ): its name ( what a customer's role field holds ), whether it is built in ( admin, shopper:
		 * never renamed or deleted ), whether it opens the store's admin ( WP EasyCart PRO's remote admin access ) and how many
		 * customers hold it ( the row's customer_count when a list counted them, else one query ).
		 *
		 * @param int|object $role Role ID or ec_role row.
		 * @return array|null
		 */
		public static function customer_role( $role ) {
			global $wpdb;
			$row = is_object( $role ) ? $role : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_role WHERE role_id = %d', (int) $role ) );
			if ( ! $row ) {
				return null;
			}
			$count  = isset( $row->customer_count ) ? (int) $row->customer_count : (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_user WHERE user_level = %s', (string) $row->role_label ) );
			$record = array(
				'id'           => (int) $row->role_id,
				'name'         => self::text( $row->role_label ),
				'built_in'     => in_array( (int) $row->role_id, array( 1, 2 ), true ),
				'admin_access' => 1 === (int) self::col( $row, 'admin_access', 0 ),
				'customers'    => $count,
			);
			return self::done( $record, 'customer_role', $row );
		}

		/**
		 * A newsletter subscriber.
		 *
		 * @param int|object $subscriber Subscriber ID or ec_subscriber row.
		 * @return array|null
		 */
		public static function subscriber( $subscriber ) {
			global $wpdb;
			$row = is_object( $subscriber ) ? $subscriber : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_subscriber WHERE subscriber_id = %d', (int) $subscriber ) );
			if ( ! $row ) {
				return null;
			}
			$record = array(
				'id'          => (int) $row->subscriber_id,
				'email'       => self::text( $row->email ),
				'first_name'  => self::text( $row->first_name ),
				'last_name'   => self::text( $row->last_name ),
				'source'      => sanitize_key( (string) self::col( $row, 'source' ) ),
				'customer_id' => (int) self::col( $row, 'user_id', 0 ),
				'created_at'  => self::iso( self::db_time( self::col( $row, 'date_added' ) ) ),
			);
			return self::done( $record, 'subscriber', $row );
		}

		// Subscriptions.

		/**
		 * A subscription.
		 *
		 * @param int|object $subscription Subscription ID or ec_subscription row.
		 * @return array|null
		 */
		public static function subscription( $subscription ) {
			global $wpdb;
			$row = is_object( $subscription ) ? $subscription : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_subscription WHERE subscription_id = %d', (int) $subscription ) );
			if ( ! $row ) {
				return null;
			}
			$periods = array(
				'd'      => 'day',
				'day'    => 'day',
				'days'   => 'day',
				'w'      => 'week',
				'week'   => 'week',
				'weeks'  => 'week',
				'm'      => 'month',
				'month'  => 'month',
				'months' => 'month',
				'y'      => 'year',
				'year'   => 'year',
				'years'  => 'year',
			);
			$period  = strtolower( trim( (string) $row->payment_period ) );
			$level   = self::text( self::col( $row, 'usage_level' ) );
			$status  = self::text( $row->subscription_status );
			$ended   = in_array( strtolower( $status ), array( 'canceled', 'cancelled', 'ended', 'expired' ), true );
			$record  = array(
				'id'              => (int) $row->subscription_id,
				'status'          => $status,
				'gateway'         => sanitize_key( (string) $row->subscription_type ),
				'product_id'      => (int) $row->product_id,
				'title'           => self::text( $row->title ),
				'sku'             => self::text( $row->model_number ),
				'price'           => self::money( $row->price ),
				'quantity'        => max( 1, (int) $row->quantity ),
				'currency'        => self::base_currency(),
				'interval'        => isset( $periods[ $period ] ) ? $periods[ $period ] : $period,
				'interval_count'  => max( 1, (int) $row->payment_length ),
				'payments_total'  => max( 0, (int) self::col( $row, 'payment_duration', 0 ) ),
				'payments_made'   => max( 0, (int) self::col( $row, 'number_payments_completed', 0 ) ),
				'customer'        => array(
					'id'         => (int) $row->user_id,
					'email'      => self::text( $row->email ),
					'first_name' => self::text( $row->first_name ),
					'last_name'  => self::text( $row->last_name ),
					'country'    => self::text( self::col( $row, 'user_country' ) ),
				),
				'usage'           => '' !== $level ? array(
					'level' => $level,
					'value' => (float) self::col( $row, 'usage_value', 0 ),
					'label' => self::text( self::col( $row, 'usage_label' ) ),
				) : null,
				'started_at'      => self::iso( self::db_time( $row->start_date ) ),
				'last_payment_at' => self::iso( self::db_time( self::col( $row, 'last_payment_date' ) ) ),
				'next_payment_at' => $ended ? null : self::iso( self::utc_time( $row->next_payment_date ) ),
				'canceled_at'     => self::iso( self::utc_time( self::col( $row, 'cancelled_at' ) ) ),
			);
			return self::done( $record, 'subscription', $row );
		}

		/**
		 * A plan change of a subscription ( ec_subscription_change, wp_easycart_subscription_changes ): what it moves from and to,
		 * when, and how it stands. Stripe's schedule, price and invoice ids are left out.
		 *
		 * @param int|object $change Change ID or row.
		 * @return array|null
		 */
		public static function subscription_change( $change ) {
			global $wpdb;
			$row = is_object( $change ) ? $change : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_subscription_change WHERE change_id = %d', (int) $change ) );
			if ( ! $row ) {
				return null;
			}
			$record = array(
				'id'              => (int) $row->change_id,
				'subscription_id' => (int) $row->subscription_id,
				'status'          => sanitize_key( (string) $row->change_status ),
				'when'            => sanitize_key( (string) $row->change_when ),
				'source'          => sanitize_key( (string) $row->change_source ),
				'from'            => array(
					'product_id' => (int) $row->from_product_id,
					'quantity'   => max( 1, (int) $row->from_quantity ),
					'level'      => self::text( self::col( $row, 'from_level' ) ),
				),
				'to'              => array(
					'product_id' => (int) $row->to_product_id,
					'quantity'   => max( 1, (int) $row->to_quantity ),
					'level'      => self::text( self::col( $row, 'to_level' ) ),
				),
				'amount'          => self::money( $row->amount ),
				'currency'        => self::base_currency(),
				'effective_at'    => self::iso( (int) $row->effective_at ),
				'created_at'      => self::iso( self::utc_time( self::col( $row, 'created_at' ) ) ),
				'updated_at'      => self::iso( self::utc_time( self::col( $row, 'updated_at' ) ) ),
			);
			return self::done( $record, 'subscription_change', $row );
		}

		/**
		 * A subscription plan ( ec_subscription_plan ): a Change plan list, or a pricing table with its tiers ( WP EasyCart PRO's
		 * plan groups ), and the products it sells. The table's look ( its layout, toggle and colours ) is left out.
		 *
		 * @param int|object $plan Plan ID or row.
		 * @return array|null
		 */
		public static function subscription_plan( $plan ) {
			global $wpdb;
			$row = is_object( $plan ) ? $plan : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_subscription_plan WHERE subscription_plan_id = %d', (int) $plan ) );
			if ( ! $row ) {
				return null;
			}
			$id       = (int) $row->subscription_plan_id;
			$kind     = ( 'table' === (string) self::col( $row, 'plan_kind', 'list' ) ) ? 'table' : 'list';
			$settings = json_decode( (string) self::col( $row, 'plan_settings' ), true );
			$settings = is_array( $settings ) ? $settings : array();
			$has_tier = self::has_column( 'ec_product', 'plan_tier_id' );
			$columns  = 'product_id, title, model_number, price, activate_in_store, subscription_bill_period, subscription_bill_length' . ( $has_tier ? ', plan_tier_id, plan_interval' : '' );
			$products = $wpdb->get_results( $wpdb->prepare( "SELECT $columns FROM ec_product WHERE subscription_plan_id = %d AND is_subscription_item = 1 ORDER BY price ASC, product_id ASC", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $columns is a fixed column list.
			$periods  = array(
				'D' => 'day',
				'W' => 'week',
				'M' => 'month',
				'Y' => 'year',
			);
			$list     = array();
			foreach ( (array) $products as $product ) {
				$period = strtoupper( substr( (string) $product->subscription_bill_period, 0, 1 ) );
				$list[] = array(
					'id'             => (int) $product->product_id,
					'title'          => self::text( $product->title ),
					'sku'            => self::text( $product->model_number ),
					'price'          => self::money( $product->price ),
					'interval'       => isset( $periods[ $period ] ) ? $periods[ $period ] : strtolower( $period ),
					'interval_count' => max( 1, (int) $product->subscription_bill_length ),
					'active'         => 1 === (int) $product->activate_in_store,
					'tier_id'        => $has_tier ? (int) $product->plan_tier_id : 0,
				);
			}
			$tiers = array();
			if ( 'table' === $kind && self::has_table( 'ec_subscription_plan_tier' ) ) {
				$names = array();
				foreach ( ( isset( $settings['features'] ) && is_array( $settings['features'] ) ) ? $settings['features'] : array() as $feature ) {
					if ( is_array( $feature ) && isset( $feature['id'], $feature['label'] ) ) {
						$names[ (string) $feature['id'] ] = self::text( $feature['label'] );
					}
				}
				$cards = ( isset( $settings['cards'] ) && is_array( $settings['cards'] ) ) ? $settings['cards'] : array();
				$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM ec_subscription_plan_tier WHERE subscription_plan_id = %d AND tier_status = 'active' ORDER BY tier_order ASC, tier_id ASC", $id ) );
				foreach ( (array) $rows as $tier ) {
					$values   = json_decode( (string) $tier->features, true );
					$features = array();
					foreach ( $names as $feature_id => $label ) {
						$value      = ( is_array( $values ) && array_key_exists( $feature_id, $values ) ) ? $values[ $feature_id ] : false;
						$features[] = array(
							'id'    => (string) $feature_id,
							'label' => $label,
							'value' => is_bool( $value ) ? $value : ( ( is_scalar( $value ) && '' !== trim( (string) $value ) ) ? self::text( $value ) : false ),
						);
					}
					$card    = ( isset( $cards[ (int) $tier->tier_id ] ) && is_array( $cards[ (int) $tier->tier_id ] ) ) ? $cards[ (int) $tier->tier_id ] : array();
					$is_link = isset( $card['kind'] ) && 'link' === $card['kind'];
					$tiers[] = array(
						'id'           => (int) $tier->tier_id,
						'order'        => (int) $tier->tier_order,
						'name'         => self::text( $tier->tier_name ),
						'description'  => self::text( $tier->tier_description ),
						'button_label' => self::text( $tier->button_label ),
						'popular'      => 1 === (int) $tier->is_popular,
						'trial_days'   => max( 0, (int) $tier->trial_days ),
						'signup_fee'   => self::money( $tier->signup_fee ),
						'kind'         => $is_link ? 'link' : 'subscription',
						'url'          => ( $is_link && isset( $card['url'] ) ) ? esc_url_raw( (string) $card['url'] ) : '',
						'features'     => $features,
					);
				}
			}
			$record = array(
				'id'            => $id,
				'name'          => self::text( $row->plan_title ),
				'kind'          => $kind,
				'can_downgrade' => 1 === (int) $row->can_downgrade,
				'multiple'      => ! empty( $settings['multiple'] ),
				'currency'      => self::base_currency(),
				'products'      => $list,
				'tiers'         => $tiers,
			);
			return self::done( $record, 'subscription_plan', $row );
		}

		/**
		 * A column exists ( asked once a request ).
		 *
		 * @param string $table  Table.
		 * @param string $column Column.
		 * @return bool
		 */
		private static function has_column( $table, $column ) {
			global $wpdb;
			static $known = array();
			$key = $table . '.' . $column;
			if ( ! isset( $known[ $key ] ) ) {
				$known[ $key ] = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM ' . esc_sql( $table ) . ' LIKE %s', $column ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a fixed table name of WP EasyCart's.
			}
			return $known[ $key ];
		}

		/**
		 * A table exists ( asked once a request ).
		 *
		 * @param string $table Table.
		 * @return bool
		 */
		private static function has_table( $table ) {
			global $wpdb;
			static $known = array();
			if ( ! isset( $known[ $table ] ) ) {
				$known[ $table ] = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			}
			return $known[ $table ];
		}

		// Products.

		/**
		 * A product row, or null.
		 *
		 * @param int $product_id Product.
		 * @return object|null
		 */
		public static function product_row( $product_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			return $row ? $row : null;
		}

		/**
		 * The product's page on the store.
		 *
		 * @param object $row Product row.
		 * @return string
		 */
		public static function product_url( $row ) {
			$store   = get_permalink( (int) get_option( 'ec_option_storepage' ) );
			$classic = $store ? $store . ( false === strpos( $store, '?' ) ? '?' : '&' ) . 'model_number=' . rawurlencode( (string) $row->model_number ) : '';
			if ( get_option( 'ec_option_use_old_linking_style' ) || (int) $row->post_id <= 0 ) {
				return esc_url_raw( $classic );
			}
			$url = function_exists( 'wp_easycart_store_post_link' ) ? wp_easycart_store_post_link( (int) $row->post_id, $classic ) : get_permalink( (int) $row->post_id );
			return esc_url_raw( is_string( $url ) && '' !== $url ? $url : $classic );
		}

		/**
		 * How a product counts stock.
		 *
		 * @param object $row Product row.
		 * @return string none | total | variation.
		 */
		public static function stock_tracking( $row ) {
			if ( 1 === (int) self::col( $row, 'use_optionitem_quantity_tracking', 0 ) ) {
				return 'variation';
			}
			return 1 === (int) self::col( $row, 'show_stock_quantity', 0 ) ? 'total' : 'none';
		}

		/**
		 * A product.
		 *
		 * @param int|object $product Product ID or ec_product row.
		 * @return array|null
		 */
		public static function product( $product ) {
			global $wpdb;
			$row = is_object( $product ) ? $product : self::product_row( (int) $product );
			if ( ! $row ) {
				return null;
			}
			$categories = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT category_id FROM ec_categoryitem WHERE product_id = %d ORDER BY categoryitem_id', (int) $row->product_id ) ) );
			$image      = class_exists( 'wp_easycart_product_image' ) ? (string) wp_easycart_product_image::main_url( $row ) : '';
			$list       = (float) self::col( $row, 'list_price', 0 );
			$tracking   = self::stock_tracking( $row );
			$kind       = sanitize_key( (string) self::col( $row, 'product_kind' ) );
			$record     = array(
				'id'                => (int) $row->product_id,
				'title'             => self::text( $row->title ),
				'sku'               => self::text( $row->model_number ),
				'kind'              => '' !== $kind ? $kind : null,
				'kind_label'        => self::text( self::col( $row, 'product_kind_label' ) ),
				'is_active'         => 1 === (int) $row->activate_in_store,
				'price'             => self::money( $row->price ),
				'compare_at_price'  => $list > 0 ? self::money( $list ) : null,
				'cost'              => self::money( self::col( $row, 'product_cost', 0 ) ),
				'stock'             => array(
					'tracking'          => $tracking,
					'quantity'          => 'none' === $tracking ? null : (int) $row->stock_quantity,
					'allows_backorders' => 1 === (int) self::col( $row, 'allow_backorders', 0 ),
				),
				'is_shippable'      => 1 === (int) self::col( $row, 'is_shippable', 0 ),
				'is_download'       => 1 === (int) self::col( $row, 'is_download', 0 ),
				'is_gift_card'      => 1 === (int) self::col( $row, 'is_giftcard', 0 ),
				'is_donation'       => 1 === (int) self::col( $row, 'is_donation', 0 ),
				'is_subscription'   => 1 === (int) self::col( $row, 'is_subscription_item', 0 ),
				'is_taxable'        => 1 === (int) self::col( $row, 'is_taxable', 0 ),
				'tax_class'         => sanitize_key( (string) self::col( $row, 'tax_class' ) ),
				'weight'            => (float) self::col( $row, 'weight', 0 ),
				'dimensions'        => array(
					'length' => (float) self::col( $row, 'length', 0 ),
					'width'  => (float) self::col( $row, 'width', 0 ),
					'height' => (float) self::col( $row, 'height', 0 ),
				),
				'manufacturer_id'   => (int) self::col( $row, 'manufacturer_id', 0 ),
				'category_ids'      => $categories,
				'image'             => '' !== $image ? esc_url_raw( $image ) : '',
				'url'               => self::product_url( $row ),
				'description'       => self::html( self::col( $row, 'description' ) ),
				'short_description' => self::html( self::col( $row, 'short_description' ) ),
				'created_at'        => self::iso( self::db_time( self::col( $row, 'added_to_db_date' ) ) ),
			);
			return self::done( array_merge( $record, self::product_details( $row ) ), 'product', $row );
		}

		/**
		 * The rest of a product's record ( 6.0.7, the WP EasyCart API's B9 ): its pictures, the texts and switches the product
		 * editor shows, how it sells ( download, subscription, donation, inquiry, catalog only, a price label ) and its role
		 * and volume prices. A type that is off is null.
		 *
		 * @since 6.0.7
		 * @param object $row ec_product row.
		 * @return array
		 */
		private static function product_details( $row ) {
			$id      = (int) $row->product_id;
			$flag    = function ( $column ) use ( $row ) {
				return 1 === (int) self::col( $row, $column, 0 );
			};
			$periods = array(
				'D' => 'day',
				'W' => 'week',
				'M' => 'month',
				'Y' => 'year',
			);
			$period  = strtoupper( (string) self::col( $row, 'subscription_bill_period', 'M' ) );
			if ( isset( self::$price_rules[ $id ] ) ) {
				$rules = self::$price_rules[ $id ];
				unset( self::$price_rules[ $id ] ); /* read once: a write later in the request reads its own rows */
			} else {
				$rules = self::read_price_rules( array( $id ) );
				$rules = $rules[ $id ];
			}
			$roles   = $rules['roles'];
			$tiers   = $rules['tiers'];
			$amazon  = $flag( 'is_amazon_download' );
			$file    = $amazon ? '' : str_replace( '\\', '/', trim( (string) self::col( $row, 'download_file_name' ) ) ); /* never an Amazon S3 key */
			$file    = '' !== $file ? trim( wp_specialchars_decode( basename( $file ), ENT_QUOTES ) ) : ''; /* the name only, never the folder */
			$seconds = (int) self::col( $row, 'download_timelimit_seconds', 0 );
			$plan    = (int) self::col( $row, 'subscription_plan_id', 0 );
			$max     = (int) self::col( $row, 'maximum_downloads_allowed', 0 );
			return array(
				'specifications'     => $flag( 'use_specifications' ) ? self::html( self::col( $row, 'specifications' ) ) : '',
				'seo_description'    => self::text( self::col( $row, 'seo_description' ) ),
				'slug'               => self::post_slug( (int) self::col( $row, 'post_id', 0 ) ),
				'show_on_store_page' => $flag( 'show_on_startup' ),
				'reviews_enabled'    => $flag( 'use_customer_reviews' ),
				'images'             => self::product_images( $row ),
				'download'           => $flag( 'is_download' ) ? array(
					'file_name'     => '' !== $file ? $file : null,
					'storage'       => $amazon ? 'amazon_s3' : 'local',
					'max_downloads' => $max > 0 ? $max : null,
					'expires_days'  => $seconds > 0 ? round( $seconds / DAY_IN_SECONDS, 2 ) : null,
				) : null,
				'subscription'       => $flag( 'is_subscription_item' ) ? array(
					'interval'          => isset( $periods[ $period ] ) ? $periods[ $period ] : 'month',
					'interval_count'    => max( 1, (int) self::col( $row, 'subscription_bill_length', 1 ) ),
					'payments'          => (int) self::col( $row, 'subscription_bill_duration', 0 ) > 0 ? (int) self::col( $row, 'subscription_bill_duration', 0 ) : null,
					'trial_days'        => (int) self::col( $row, 'trial_period_days', 0 ),
					'signup_fee'        => self::money( self::col( $row, 'subscription_signup_fee', 0 ) ),
					'ships_each_period' => $flag( 'subscription_shipping_recurring' ),
					'prorate'           => $flag( 'subscription_prorate' ),
					'allow_multiple'    => $flag( 'allow_multiple_subscription_purchases' ),
					'plan_id'           => $plan > 0 ? $plan : null,
				) : null,
				'donation'           => $flag( 'is_donation' ) ? array( 'minimum' => self::money( $row->price ) ) : null,
				'inquiry'            => $flag( 'inquiry_mode' ) ? array( 'url' => esc_url_raw( (string) self::col( $row, 'inquiry_url' ) ) ) : null,
				'catalog_only'       => $flag( 'catalog_mode' ) ? array( 'phrase' => self::text( self::col( $row, 'catalog_mode_phrase' ) ) ) : null,
				'price_label'        => $flag( 'enable_price_label' ) ? array(
					'text'           => self::text( self::col( $row, 'custom_price_label' ) ),
					'replaces_price' => $flag( 'replace_price_label' ),
				) : null,
				'role_prices'        => $roles,
				'volume_prices'      => $tiers,
			);
		}

		/**
		 * Read a page of products' role and volume prices in two queries ( a list's records then take them, each once ).
		 *
		 * @since 6.0.7
		 * @param int[] $product_ids Products.
		 */
		public static function prime_products( $product_ids ) {
			$product_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $product_ids ) ) ) );
			if ( $product_ids ) {
				self::$price_rules = self::read_price_rules( $product_ids ) + self::$price_rules;
			}
		}

		/**
		 * Products' role prices ( by role ) and volume prices ( smallest quantity first ).
		 *
		 * @since 6.0.7
		 * @param int[] $product_ids Products.
		 * @return array product_id => array( roles => [ { role, price } ], tiers => [ { quantity, price } ] ).
		 */
		private static function read_price_rules( $product_ids ) {
			global $wpdb;
			$out = array();
			foreach ( $product_ids as $id ) {
				$out[ (int) $id ] = array(
					'roles' => array(),
					'tiers' => array(),
				);
			}
			if ( ! $out ) {
				return $out;
			}
			$ids  = array_keys( $out );
			$list = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %d per product.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT product_id, role_label, role_price FROM ec_roleprice WHERE product_id IN ( $list ) ORDER BY product_id, role_label, roleprice_id", $ids ) ) as $price ) {
				$out[ (int) $price->product_id ]['roles'][] = array(
					'role'  => self::text( $price->role_label ),
					'price' => self::money( $price->role_price ),
				);
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT product_id, quantity, price FROM ec_pricetier WHERE product_id IN ( $list ) ORDER BY product_id, quantity, pricetier_id", $ids ) ) as $tier ) {
				$out[ (int) $tier->product_id ]['tiers'][] = array(
					'quantity' => (int) $tier->quantity,
					'price'    => self::money( $tier->price ),
				);
			}
			// phpcs:enable
			return $out;
		}

		/**
		 * A product's pictures in the order the store shows them: its gallery ( media items, addresses, videos with their poster ),
		 * else its five picture columns.
		 *
		 * @since 6.0.7
		 * @param object $row ec_product row.
		 * @return array[] id ( a media item, else null ), url, alt, kind ( image | video | youtube | vimeo ), video ( a video's address ).
		 */
		private static function product_images( $row ) {
			if ( ! class_exists( 'wp_easycart_product_image' ) ) {
				return array();
			}
			$tokens = wp_easycart_product_image::tokens( $row );
			if ( ! $tokens ) {
				for ( $slot = 1; $slot <= 5; $slot++ ) {
					if ( '' !== trim( (string) self::col( $row, 'image' . $slot ) ) ) {
						$tokens[] = 'image' . $slot;
					}
				}
			}
			$out = array();
			foreach ( $tokens as $token ) {
				$kind  = 'image';
				$video = '';
				foreach ( array( 'video', 'youtube', 'vimeo' ) as $prefix ) {
					if ( 0 === strpos( $token, $prefix . ':' ) ) {
						$kind  = $prefix;
						$parts = explode( ':::', substr( $token, strlen( $prefix ) + 1 ) );
						$video = trim( (string) $parts[0] );
					}
				}
				$url = (string) wp_easycart_product_image::token_url( $token, $row );
				if ( '' === $url && '' === $video ) {
					continue; /* a deleted media item */
				}
				$media = preg_match( '/^\d+$/', $token ) ? (int) $token : 0;
				$out[] = array(
					'id'    => $media > 0 ? $media : null,
					'url'   => '' !== $url ? esc_url_raw( $url ) : '',
					'alt'   => $media > 0 ? self::text( get_post_meta( $media, '_wp_attachment_image_alt', true ) ) : '',
					'kind'  => $kind,
					'video' => ( 'video' === $kind && '' !== $video ) ? esc_url_raw( $video ) : ( '' !== $video ? sanitize_text_field( $video ) : '' ),
				);
			}
			return $out;
		}

		/**
		 * A store page's slug, '' without one.
		 *
		 * @since 6.0.7
		 * @param int $post_id Store page.
		 * @return string
		 */
		private static function post_slug( $post_id ) {
			if ( (int) $post_id <= 0 || ! function_exists( 'get_post_field' ) ) {
				return '';
			}
			$slug = get_post_field( 'post_name', (int) $post_id );
			return is_string( $slug ) ? urldecode( $slug ) : '';
		}

		/**
		 * A stock change from the stock history ( ec_inventory_log: WP EasyCart PRO writes a row for every change, WP EasyCart the
		 * rows for orders ).
		 *
		 * @since 6.0.7
		 * @param object $row ec_inventory_log row.
		 * @return array
		 */
		public static function stock_change( $row ) {
			$variation = (int) self::col( $row, 'optionitemquantity_id', 0 );
			$location  = (int) self::col( $row, 'location_id', 0 );
			$user      = (int) self::col( $row, 'user_id', 0 );
			$record    = array(
				'id'             => (int) $row->log_id,
				'product_id'     => (int) $row->product_id,
				'variation_id'   => $variation > 0 ? $variation : null,
				'location_id'    => $location > 0 ? $location : null,
				'change'         => (int) $row->delta,
				'quantity_after' => (int) $row->new_quantity,
				'reason'         => sanitize_key( (string) $row->reason ),
				'source'         => sanitize_key( (string) $row->source ),
				'note'           => self::text( self::col( $row, 'note' ) ),
				'user_id'        => $user > 0 ? $user : null,
				'created_at'     => self::iso( self::db_time( self::col( $row, 'created' ) ) ),
			);
			return self::done( $record, 'stock_change', $row );
		}

		/**
		 * A product's variations ( one per combination of its variation sets' choices ).
		 *
		 * @param int  $product_id   Product.
		 * @param bool $enabled_only Only those switched on.
		 * @return array
		 */
		public static function product_variations( $product_id, $enabled_only = false ) {
			global $wpdb;
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitemquantity WHERE product_id = %d' . ( $enabled_only ? ' AND is_enabled = 1' : '' ) . ' ORDER BY optionitemquantity_id', (int) $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- one of two fixed pieces.
			$ids  = array();
			foreach ( (array) $rows as $row ) {
				for ( $i = 1; $i <= 5; $i++ ) {
					if ( (int) $row->{ 'optionitem_id_' . $i } > 0 ) {
						$ids[] = (int) $row->{ 'optionitem_id_' . $i };
					}
				}
			}
			$names = self::choice_names( $ids );
			$out   = array();
			foreach ( (array) $rows as $row ) {
				$out[] = self::variation( $row, $names );
			}
			return $out;
		}

		/**
		 * Choice names and their option sets, for a set of choice ids ( one query ).
		 *
		 * @param int[] $ids Choice ( ec_optionitem ) ids.
		 * @return array id => array( name, option_id, option_name ).
		 */
		private static function choice_names( $ids ) {
			global $wpdb;
			$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
			if ( ! $ids ) {
				return array();
			}
			$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT i.optionitem_id, i.optionitem_name, i.option_id, o.option_name FROM ec_optionitem i LEFT JOIN ec_option o ON o.option_id = i.option_id WHERE i.optionitem_id IN ( $in )", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is only %d placeholders.
			$out  = array();
			foreach ( (array) $rows as $row ) {
				$out[ (int) $row->optionitem_id ] = array(
					'name'        => self::text( $row->optionitem_name ),
					'option_id'   => (int) $row->option_id,
					'option_name' => self::text( $row->option_name ),
				);
			}
			return $out;
		}

		/**
		 * One variation.
		 *
		 * @param object $row   ec_optionitemquantity row.
		 * @param array  $names From choice_names() ( read here when not given ).
		 * @return array
		 */
		public static function variation( $row, $names = null ) {
			$ids = array();
			for ( $i = 1; $i <= 5; $i++ ) {
				if ( (int) $row->{ 'optionitem_id_' . $i } > 0 ) {
					$ids[] = (int) $row->{ 'optionitem_id_' . $i };
				}
			}
			if ( null === $names ) {
				$names = self::choice_names( $ids );
			}
			$choices = array();
			$label   = array();
			foreach ( $ids as $id ) {
				$choice    = isset( $names[ $id ] ) ? $names[ $id ] : array(
					'name'        => '',
					'option_id'   => 0,
					'option_name' => '',
				);
				$choices[] = array(
					'choice_id'   => $id,
					'name'        => $choice['name'],
					'option_id'   => $choice['option_id'],
					'option_name' => $choice['option_name'],
				);
				if ( '' !== $choice['name'] ) {
					$label[] = $choice['name'];
				}
			}
			$price  = (float) self::col( $row, 'price', -1 );
			$weight = (float) self::col( $row, 'weight', 0 );
			$record = array(
				'id'             => (int) $row->optionitemquantity_id,
				'product_id'     => (int) $row->product_id,
				'name'           => implode( ', ', $label ),
				'sku'            => self::text( self::col( $row, 'sku' ) ),
				'price'          => $price >= 0 ? self::money( $price ) : null,
				'weight'         => $weight > 0 ? $weight : null,
				'cost'           => self::money( self::col( $row, 'cost', 0 ) ),
				'stock_quantity' => (int) $row->quantity,
				'tracks_stock'   => 0 !== (int) self::col( $row, 'is_stock_tracking_enabled', 1 ),
				'is_enabled'     => 1 === (int) self::col( $row, 'is_enabled', 1 ),
				'choices'        => $choices,
			);
			return self::done( $record, 'variation', $row );
		}

		// Categories, manufacturers and option sets.

		/**
		 * A store page's address: its own page, else the classic store link ( ?group_id= / ?manufacturer= ).
		 *
		 * @param int    $post_id Store page.
		 * @param string $arg     Classic link argument.
		 * @param int    $id      Record.
		 * @return string
		 */
		private static function store_link( $post_id, $arg, $id ) {
			$store   = get_permalink( (int) get_option( 'ec_option_storepage' ) );
			$classic = $store ? $store . ( false === strpos( $store, '?' ) ? '?' : '&' ) . $arg . '=' . (int) $id : '';
			if ( get_option( 'ec_option_use_old_linking_style' ) || (int) $post_id <= 0 ) {
				return esc_url_raw( $classic );
			}
			$url = function_exists( 'wp_easycart_store_post_link' ) ? wp_easycart_store_post_link( (int) $post_id, $classic ) : get_permalink( (int) $post_id );
			return esc_url_raw( is_string( $url ) && '' !== $url ? $url : $classic );
		}

		/**
		 * A category.
		 *
		 * @param int|object $category Category ID or ec_category row ( a list may select product_count with it ).
		 * @return array|null
		 */
		public static function category( $category ) {
			global $wpdb;
			$row = is_object( $category ) ? $category : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_category WHERE category_id = %d', (int) $category ) );
			if ( ! $row ) {
				return null;
			}
			$count  = isset( $row->product_count ) ? (int) $row->product_count : (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_categoryitem ci INNER JOIN ec_product p ON p.product_id = ci.product_id WHERE ci.category_id = %d' . self::draft_sql(), (int) $row->category_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- draft_sql() is literal SQL.
			$record = array(
				'id'            => (int) $row->category_id,
				'name'          => self::text( $row->category_name ),
				'parent_id'     => (int) $row->parent_id,
				'is_active'     => 1 === (int) $row->is_active,
				'is_featured'   => 1 === (int) self::col( $row, 'featured_category', 0 ),
				'is_smart'      => (int) self::col( $row, 'smart_mode', 0 ) > 0,
				'priority'      => (int) self::col( $row, 'priority', 0 ),
				'image'         => esc_url_raw( (string) self::col( $row, 'image' ) ),
				'description'   => self::html( self::col( $row, 'short_description' ) ),
				'url'           => self::store_link( (int) self::col( $row, 'post_id', 0 ), 'group_id', (int) $row->category_id ),
				'slug'          => self::post_slug( (int) self::col( $row, 'post_id', 0 ) ),
				'product_count' => $count,
			);
			return self::done( $record, 'category', $row );
		}

		/**
		 * A manufacturer, with its EU product safety details.
		 *
		 * @param int|object $manufacturer Manufacturer ID or ec_manufacturer row ( a list may select product_count with it ).
		 * @return array|null
		 */
		public static function manufacturer( $manufacturer ) {
			global $wpdb;
			$row = is_object( $manufacturer ) ? $manufacturer : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_manufacturer WHERE manufacturer_id = %d', (int) $manufacturer ) );
			if ( ! $row ) {
				return null;
			}
			$count  = isset( $row->product_count ) ? (int) $row->product_count : (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_product p WHERE p.manufacturer_id = %d' . self::draft_sql(), (int) $row->manufacturer_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- draft_sql() is literal SQL.
			$record = array(
				'id'            => (int) $row->manufacturer_id,
				'name'          => self::text( $row->name ),
				'url'           => self::store_link( (int) self::col( $row, 'post_id', 0 ), 'manufacturer', (int) $row->manufacturer_id ),
				'slug'          => self::post_slug( (int) self::col( $row, 'post_id', 0 ) ),
				'product_count' => $count,
				'safety'        => array(
					'address'           => self::text( self::col( $row, 'contact_address' ) ),
					'country'           => self::text( self::col( $row, 'contact_country' ) ),
					'email'             => self::text( self::col( $row, 'contact_email' ) ),
					'website'           => esc_url_raw( (string) self::col( $row, 'website' ) ),
					'eu_representative' => array(
						'name'    => self::text( self::col( $row, 'eu_rep_name' ) ),
						'address' => self::text( self::col( $row, 'eu_rep_address' ) ),
						'email'   => self::text( self::col( $row, 'eu_rep_email' ) ),
					),
				),
			);
			return self::done( $record, 'manufacturer', $row );
		}

		/**
		 * An option set with its choices. A variation set ( Dropdown or Swatches that make variations ) only adds to the price
		 * and weight; a modifier can also add once a line, replace or multiply them.
		 *
		 * @param int|object $option Option set ID or ec_option row.
		 * @param array|null $items  Its ec_optionitem rows ( read here when not given ).
		 * @return array|null
		 */
		public static function option_set( $option, $items = null ) {
			global $wpdb;
			$row = is_object( $option ) ? $option : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_option WHERE option_id = %d', (int) $option ) );
			if ( ! $row ) {
				return null;
			}
			if ( null === $items ) {
				$items = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order, optionitem_id', (int) $row->option_id ) );
			}
			$type    = sanitize_key( (string) $row->option_type );
			$amounts = function ( $item, $kind ) {
				$replace  = (float) self::col( $item, 'optionitem_' . $kind . '_override', -1 );
				$multiply = (float) self::col( $item, 'optionitem_' . $kind . '_multiplier', 0 );
				return array(
					'add'      => (float) self::col( $item, 'optionitem_' . $kind, 0 ),
					'once'     => (float) self::col( $item, 'optionitem_' . $kind . '_onetime', 0 ),
					'replace'  => $replace >= 0 ? $replace : null,
					'multiply' => $multiply > 0 ? $multiply : null,
				);
			};
			$choices = array();
			foreach ( (array) $items as $item ) {
				$price     = $amounts( $item, 'price' );
				$choices[] = array(
					'id'             => (int) $item->optionitem_id,
					'name'           => self::text( $item->optionitem_name ),
					'sku_suffix'     => self::text( self::col( $item, 'optionitem_model_number' ) ),
					'sort'           => (int) self::col( $item, 'optionitem_order', 0 ),
					'is_default'     => 1 === (int) self::col( $item, 'optionitem_initially_selected', 0 ),
					'swatch'         => self::text( self::col( $item, 'optionitem_icon' ) ),
					'price'          => array(
						'add'           => self::money( $price['add'] ),
						'once'          => self::money( $price['once'] ),
						'replace'       => null === $price['replace'] ? null : self::money( $price['replace'] ),
						'multiply'      => $price['multiply'], /* a factor, never money */
						'per_character' => self::money( self::col( $item, 'optionitem_price_per_character', 0 ) ), /* 6.0.7 */
					),
					'weight'         => $amounts( $item, 'weight' ),
					/* 6.0.7 ( the API's option set writes ): what else a choice does. */
					'price_label'    => 1 === (int) self::col( $item, 'optionitem_enable_custom_price_label', 0 ) ? self::text( self::col( $item, 'optionitem_custom_price_label' ) ) : '',
					'default_value'  => self::text( self::col( $item, 'optionitem_initial_value' ) ),
					'ships'          => 1 !== (int) self::col( $item, 'optionitem_disallow_shipping', 0 ),
					'allow_download' => 1 === (int) self::col( $item, 'optionitem_allow_download', 1 ),
				);
			}
			$owner    = (int) self::col( $row, 'owner_product_id', 0 );
			$meta     = maybe_unserialize( self::col( $row, 'option_meta', '' ) );
			$meta     = is_array( $meta ) ? $meta : array();
			$setting  = function ( $key, $as ) use ( $meta ) {
				$value = isset( $meta[ $key ] ) && is_scalar( $meta[ $key ] ) ? trim( (string) $meta[ $key ] ) : '';
				if ( '' === $value || ! is_numeric( $value ) ) {
					return null;
				}
				return 'int' === $as ? (int) $value : (float) $value;
			};
			$record   = array(
				'id'          => (int) $row->option_id,
				'name'        => self::text( $row->option_name ),
				'label'       => self::text( self::col( $row, 'option_label' ) ),
				'cart_label'  => class_exists( 'wp_easycart_option_names' ) ? self::text( wp_easycart_option_names::raw( $row ) ) : self::text( self::col( $row, 'option_cart_label' ) ),
				'type'        => $type,
				'kind'        => in_array( $type, array( 'basic-combo', 'basic-swatch' ), true ) ? 'variation' : 'modifier',
				'is_required' => 1 === (int) self::col( $row, 'option_required', 0 ),
				/* 6.0.7: the message shown when a required choice is missing, and the input settings. */
				'error_text'  => self::text( self::col( $row, 'option_error_text' ) ),
				'settings'    => array(
					'min'                => $setting( 'min', 'float' ),
					'max'                => $setting( 'max', 'float' ),
					'step'               => $setting( 'step', 'float' ),
					'min_length'         => $setting( 'min_length', 'int' ),
					'max_length'         => $setting( 'max_length', 'int' ),
					'url_variable'       => isset( $meta['url_var'] ) ? self::text( $meta['url_var'] ) : '',
					'swatch_size'        => isset( $meta['swatch_size'] ) && (int) $meta['swatch_size'] > 0 ? (int) $meta['swatch_size'] : 30,
					'text_case'          => isset( $meta['text_case'] ) && '' !== (string) $meta['text_case'] ? sanitize_key( (string) $meta['text_case'] ) : 'none',
					'allowed_characters' => isset( $meta['text_allowed'] ) && '' !== (string) $meta['text_allowed'] ? sanitize_key( (string) $meta['text_allowed'] ) : 'any',
					'placeholder'        => isset( $meta['placeholder'] ) ? self::text( $meta['placeholder'] ) : '',
					'file_types'         => isset( $meta['file_types'] ) && is_array( $meta['file_types'] ) ? array_values( array_map( 'strval', $meta['file_types'] ) ) : array(),
				),
				'managed_by'  => '' !== (string) self::col( $row, 'square_id' ) ? 'square' : null,
				'product_id'  => $owner > 0 ? $owner : null,
				'choices'     => $choices,
			);
			return self::done( $record, 'option_set', $row );
		}

		/**
		 * Leave out the product editor's hidden drafts ( alias p ).
		 *
		 * @return string
		 */
		private static function draft_sql() {
			return function_exists( 'wp_easycart_product_draft_sql' ) ? (string) wp_easycart_product_draft_sql( 'p' ) : '';
		}

		// Abandoned carts.

		/**
		 * An abandoned cart.
		 *
		 * @param int|object $cart Cart ID or ec_abandoned_cart row.
		 * @return array|null
		 */
		public static function abandoned_cart( $cart ) {
			global $wpdb;
			$row = is_object( $cart ) ? $cart : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_abandoned_cart WHERE abandoned_cart_id = %d', (int) $cart ) );
			if ( ! $row ) {
				return null;
			}
			$lines = json_decode( (string) self::col( $row, 'items_json' ), true );
			$items = array();
			foreach ( is_array( $lines ) ? $lines : array() as $line ) {
				if ( ! is_array( $line ) ) {
					continue;
				}
				$quantity = isset( $line['qty'] ) ? (int) $line['qty'] : 1;
				$price    = isset( $line['price'] ) ? (float) $line['price'] : 0;
				$image    = isset( $line['image'] ) ? trim( (string) $line['image'] ) : '';
				if ( '' !== $image && 0 !== strpos( $image, 'http' ) && class_exists( 'wp_easycart_email_design' ) && method_exists( 'wp_easycart_email_design', 'product_image_url' ) ) {
					$image = (string) wp_easycart_email_design::product_image_url( $image );
				}
				$items[] = array(
					'product_id' => isset( $line['product_id'] ) ? (int) $line['product_id'] : 0,
					'sku'        => isset( $line['sku'] ) ? self::text( $line['sku'] ) : '',
					'title'      => isset( $line['title'] ) ? self::text( $line['title'] ) : '',
					'options'    => ( isset( $line['options'] ) && is_array( $line['options'] ) ) ? array_values( array_map( array( __CLASS__, 'text' ), $line['options'] ) ) : array(),
					'quantity'   => $quantity,
					'unit_price' => self::money( $price ),
					'total'      => self::money( isset( $line['total'] ) ? $line['total'] : $price * $quantity ),
					'image'      => 0 === strpos( $image, 'http' ) ? esc_url_raw( $image ) : '',
				);
			}
			/* No click tracking ( ec_acc ): a link another system sends is not one of WP EasyCart's reminder emails, so it never counts as their click. */
			$restore = ( class_exists( 'ec_abandoned_carts' ) && method_exists( 'ec_abandoned_carts', 'restore_url' ) ) ? (string) ec_abandoned_carts::restore_url( $row, '', false ) : '';
			$code    = strtoupper( trim( (string) self::col( $row, 'currency' ) ) );
			$record  = array(
				'id'           => (int) $row->abandoned_cart_id,
				'status'       => sanitize_key( (string) self::col( $row, 'status' ) ),
				'email'        => self::text( $row->email ),
				'first_name'   => self::text( $row->first_name ),
				'last_name'    => self::text( $row->last_name ),
				'customer_id'  => (int) $row->user_id,
				'currency'     => '' !== $code ? $code : self::base_currency(),
				'coupon_code'  => self::text( self::col( $row, 'coupon_code' ) ),
				'subtotal'     => self::money( $row->subtotal ),
				'item_count'   => (int) $row->item_count,
				'items'        => $items,
				'restore_url'  => esc_url_raw( $restore ),
				'updated_at'   => self::iso( self::db_time( $row->last_activity ) ),
				'abandoned_at' => self::iso( self::db_time( self::col( $row, 'abandoned_at' ) ) ),
			);
			return self::done( $record, 'abandoned_cart', $row );
		}

		// Reviews.

		/**
		 * A customer review. status: approved ( shown on the product page ), held ( hidden by a moderation rule: held_reason
		 * duplicate, links, blocked_word, unverified ) or pending ( waiting for the store ).
		 *
		 * @param int|object $review Review ID or ec_review row.
		 * @return array|null
		 */
		public static function review( $review ) {
			global $wpdb;
			$row = is_object( $review ) ? $review : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_review WHERE review_id = %d', (int) $review ) );
			if ( ! $row ) {
				return null;
			}
			$held   = sanitize_key( (string) self::col( $row, 'held_reason' ) );
			$reply  = self::html( self::col( $row, 'reply_text' ) );
			$when   = trim( (string) self::col( $row, 'reply_date' ) );
			/* ec_reviews::set_reply() writes the site's local time ( current_time( 'mysql' ) ); get_gmt_from_date( '' ) would be now. */
			$when   = ( '' === $when || 0 === strpos( $when, '0000-00-00' ) ) ? 0 : self::utc_time( get_gmt_from_date( $when ) );
			$status = (int) $row->approved ? 'approved' : ( '' !== $held ? 'held' : 'pending' );
			$record = array(
				'id'             => (int) $row->review_id,
				'product_id'     => (int) $row->product_id,
				'customer_id'    => (int) $row->user_id,
				'reviewer_name'  => self::text( $row->reviewer_name ),
				'reviewer_email' => self::text( self::col( $row, 'reviewer_email' ) ),
				'rating'         => max( 0, min( 5, (int) $row->rating ) ),
				'title'          => self::text( $row->title ),
				'text'           => self::html( $row->description ),
				'status'         => $status,
				'held_reason'    => 'approved' === $status ? '' : $held,
				'verified'       => (bool) (int) self::col( $row, 'verified', 0 ),
				'request_id'     => (int) self::col( $row, 'request_id', 0 ),
				'submitted_at'   => self::iso( self::db_time( $row->date_submitted ) ),
				'reply'          => '' === $reply ? null : array(
					'text'    => $reply,
					'date'    => self::iso( $when ),
					'user_id' => (int) self::col( $row, 'reply_user_id', 0 ),
				),
			);
			return self::done( $record, 'review', $row );
		}

		// EU withdrawals.

		/**
		 * An EU withdrawal statement ( wp_easycart_withdrawals ). order_id null = it matched no order yet; status received ( the
		 * store has not handled it ), handled or dismissed; lines = the order lines and units withdrawn ( whole = the whole order ).
		 *
		 * @param int|object $withdrawal Statement ID or ec_order_withdrawal row.
		 * @return array|null
		 */
		public static function withdrawal( $withdrawal ) {
			if ( ! class_exists( 'wp_easycart_withdrawals' ) ) {
				return null;
			}
			$row = is_object( $withdrawal ) ? $withdrawal : wp_easycart_withdrawals::get( (int) $withdrawal );
			if ( ! $row ) {
				return null;
			}
			$what  = wp_easycart_withdrawals::decode_lines( $row->withdrawn_lines );
			$lines = array();
			foreach ( $what['lines'] as $line_id => $units ) {
				$lines[] = array(
					'line_id'  => (int) $line_id,
					'quantity' => (int) $units,
				);
			}
			$record = array(
				'id'              => (int) $row->withdrawal_id,
				'order_id'        => (int) $row->order_id > 0 ? (int) $row->order_id : null,
				'order_reference' => self::text( $row->order_ref ),
				'customer_id'     => (int) $row->user_id,
				'name'            => self::text( $row->customer_name ),
				'email'           => self::text( $row->customer_email ),
				'reason'          => self::text( $row->reason ),
				'note'            => self::text( $row->note ),
				'whole_order'     => (bool) $what['whole'],
				'lines'           => $lines,
				'source'          => sanitize_key( (string) $row->withdrawal_source ),
				'status'          => sanitize_key( (string) $row->withdrawal_status ),
				'in_time'         => null === $row->in_time ? null : (bool) (int) $row->in_time,
				/* wp_easycart_withdrawals writes these in UTC ( gmdate() ). */
				'submitted_at'    => self::iso( self::utc_time( $row->submitted_at ) ),
				'deadline_at'     => self::iso( self::utc_time( $row->deadline_at ) ),
				'handled_at'      => self::iso( self::utc_time( $row->handled_at ) ),
				'handled_by'      => (int) $row->handled_by,
			);
			return self::done( $record, 'withdrawal', $row );
		}

		// Bookings.

		/**
		 * A booking as other systems read it ( 6.0.8, bookings PR 9d: the WP EasyCart API's /bookings and its booking events ). Times
		 * in UTC ( ec_booking keeps them so ), the price in the store's base currency, the people by type, who or what it is with, the
		 * guests named with their answers and check-in, a repeating appointment's place in its series, what paid for it ( a class pass,
		 * a member's price ). Never the hold's cart or checkout session, the calendar's uid, the staff note or the details' internals.
		 *
		 * @param int|object $booking Booking id or ec_booking row.
		 * @return array|null
		 */
		public static function booking( $booking ) {
			global $wpdb;
			if ( ! class_exists( 'wp_easycart_bookings' ) || ! wp_easycart_bookings::ready() ) {
				return null;
			}
			$row = is_object( $booking ) ? $booking : wp_easycart_bookings::get( (int) $booking );
			if ( ! $row || empty( $row->booking_id ) ) {
				return null;
			}
			$product  = wp_easycart_bookings::product_row( (int) $row->product_id );
			$settings = wp_easycart_bookings::settings( $product );
			$names    = array();
			foreach ( (array) $settings['people'] as $type ) {
				$names[ $type['key'] ] = wp_strip_all_tags( wp_easycart_language()->convert_text( (string) $type['name'] ) );
			}
			$people = array();
			foreach ( wp_easycart_bookings::people( $row ) as $key => $count ) {
				$people[] = array(
					'type'  => (string) $key,
					'name'  => isset( $names[ $key ] ) ? $names[ $key ] : (string) $key,
					'count' => (int) $count,
				);
			}
			$resources = array();
			$uses      = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT u.resource_id, r.name, r.kind FROM ec_booking_use u LEFT JOIN ec_booking_resource r ON r.resource_id = u.resource_id WHERE u.booking_id = %d AND u.resource_id > 0 ORDER BY u.use_id', (int) $row->booking_id ) );
			if ( (int) $row->session_id ) {
				/* A class's leader is the session's, not a use. */
				$uses = array_merge( $uses, (array) $wpdb->get_results( $wpdb->prepare( 'SELECT s.resource_id, r.name, r.kind FROM ec_booking_session s INNER JOIN ec_booking_resource r ON r.resource_id = s.resource_id WHERE s.session_id = %d AND s.resource_id > 0', (int) $row->session_id ) ) );
			}
			foreach ( $uses as $use ) {
				$resources[] = array(
					'id'   => (int) $use->resource_id,
					'name' => self::text( $use->name ),
					'kind' => sanitize_key( (string) $use->kind ),
				);
			}
			$checked = array();
			$first   = null;
			foreach ( wp_easycart_bookings::attendees( (int) $row->booking_id ) as $attendee ) {
				$checked[ (int) $attendee->attendee_id ] = $attendee->checked_in_at ? (string) $attendee->checked_in_at : '';
				if ( $attendee->checked_in_at && ( null === $first || (string) $attendee->checked_in_at < $first ) ) {
					$first = (string) $attendee->checked_in_at;
				}
			}
			$guests = array();
			foreach ( wp_easycart_bookings::guests( $row ) as $guest ) {
				$guests[] = array(
					'name'          => self::text( $guest['name'] ),
					'type'          => (string) $guest['type'],
					'answers'       => $guest['answers'],
					'waiver_signed' => '' !== (string) $guest['waiver_name'],
					'checked_in_at' => ! empty( $checked[ (int) $guest['id'] ] ) ? self::iso( self::utc_time( $checked[ (int) $guest['id'] ] ) ) : null,
				);
			}
			$details = json_decode( (string) $row->details, true );
			$details = is_array( $details ) ? $details : array();
			$series  = null;
			if ( '' !== (string) $row->series_key ) {
				$series = array(
					'id'    => (string) $row->series_key,
					'every' => isset( $details['repeat']['every'] ) ? (int) $details['repeat']['every'] : null,
					'index' => isset( $details['repeat']['index'] ) ? (int) $details['repeat']['index'] : null,
					'count' => isset( $details['repeat']['count'] ) ? (int) $details['repeat']['count'] : null,
				);
			}
			$all_day = 'stay' === $settings['model'] || ( 'rental' === $settings['model'] && in_array( $settings['unit'], array( 'day', 'week' ), true ) );
			$record  = array(
				'id'              => (int) $row->booking_id,
				'status'          => sanitize_key( (string) $row->status ),
				'product_id'      => (int) $row->product_id,
				'product_name'    => $product ? self::text( $product->title ) : '',
				'kind'            => (string) $settings['model'],
				'session_id'      => (int) $row->session_id > 0 ? (int) $row->session_id : null,
				'location_id'     => (int) $row->location_id,
				/* ec_booking keeps its times in UTC ( gmdate() ). */
				'starts_at'       => self::iso( self::utc_time( $row->starts_at ) ),
				'ends_at'         => self::iso( self::utc_time( $row->ends_at ) ),
				'all_day'         => $all_day,
				'when'            => wp_strip_all_tags( wp_easycart_bookings::when_text( $row, $settings ) ),
				'places'          => (int) $row->places,
				'people'          => $people,
				'price'           => self::money( $row->price ),
				'currency'        => self::base_currency(),
				'order_id'        => (int) $row->order_id > 0 ? (int) $row->order_id : null,
				'order_line_id'   => (int) $row->orderdetail_id > 0 ? (int) $row->orderdetail_id : null,
				'customer_id'     => (int) $row->user_id,
				'name'            => self::text( $row->name ),
				'email'           => self::text( $row->email ),
				'source'          => sanitize_key( (string) $row->source ),
				'resources'       => $resources,
				'guests'          => $guests,
				'checked_in_at'   => null !== $first ? self::iso( self::utc_time( $first ) ) : null,
				'series'          => $series,
				'paid_with'       => isset( $details['pay']['kind'] ) ? sanitize_key( (string) $details['pay']['kind'] ) : null,
				'hold_expires_at' => in_array( (string) $row->status, array( 'held', 'requested' ), true ) && $row->hold_expires_at ? self::iso( self::utc_time( $row->hold_expires_at ) ) : null,
				'created_at'      => self::iso( self::utc_time( $row->created_at ) ),
				'modified_at'     => self::iso( self::utc_time( $row->changed_at ? $row->changed_at : $row->created_at ) ),
			);
			return self::done( $record, 'booking', $row );
		}

		// Downloads.

		/**
		 * Downloads as other systems read them: one record a row of ec_download, tied to its order line the way My Account ties it
		 * ( ec_db::download_lines() ), with one query for the lines and one for the orders. The download's key
		 * ( ec_download.download_id, which with the order and line serves the file ) and its storage key are never in a record.
		 *
		 * status: available, expired ( the line's time limit passed ), used_up ( max_downloads reached ), not_paid ( the order's
		 * status does not count as paid ), switched_off ( a chosen option, or the filter wp_easycart_download_allowed, refuses it ),
		 * no_line ( no order line to download it from ) or no_order ( the order is gone ).
		 *
		 * @param array $rows ec_download rows.
		 * @return array Records, in the order of $rows.
		 */
		public static function downloads( $rows ) {
			global $wpdb;
			$rows = array_values(
				array_filter(
					(array) $rows,
					function ( $row ) {
						return is_object( $row ) && isset( $row->download_id, $row->order_id );
					}
				)
			);
			if ( ! $rows || ! class_exists( 'ec_db' ) || ! method_exists( 'ec_db', 'download_lines' ) ) {
				return array();
			}
			$order_ids = array();
			foreach ( $rows as $row ) {
				if ( (int) $row->order_id > 0 ) {
					$order_ids[ (int) $row->order_id ] = (int) $row->order_id;
				}
			}
			$orders = array();
			if ( $order_ids ) {
				$order_ids = array_values( $order_ids );
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT ec_order.order_id, ec_order.user_id, ec_orderstatus.is_approved FROM ec_order LEFT JOIN ec_orderstatus ON ec_orderstatus.status_id = ec_order.orderstatus_id WHERE ec_order.order_id IN ( ' . implode( ', ', array_fill( 0, count( $order_ids ), '%d' ) ) . ' )', $order_ids ) ) as $order ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one %d per order.
					$orders[ (int) $order->order_id ] = $order;
				}
			}
			$tied = ec_db::download_lines( $rows );
			$now  = time();
			$out  = array();
			foreach ( $rows as $index => $row ) {
				$order   = isset( $orders[ (int) $row->order_id ] ) ? $orders[ (int) $row->order_id ] : null;
				$line    = $tied[ $index ]['line'];
				$created = self::db_time( $row->date_created );
				$limit   = $line ? (int) $line->download_timelimit_seconds : 0;
				$max     = $line ? (int) $line->maximum_downloads_allowed : 0;
				$expires = ( $limit > 0 && $created > 0 ) ? $created + $limit : 0;
				$count   = (int) $row->download_count;
				$allowed = false;
				if ( $line ) {
					/** This filter is documented in inc/classes/core/class-wp-easycart-storefront-access.php */
					$allowed = (bool) apply_filters( 'wp_easycart_download_allowed', ! $tied[ $index ]['switched'], $line );
				}
				if ( ! $order ) {
					$status = 'no_order';
				} elseif ( 1 !== (int) $order->is_approved ) {
					$status = 'not_paid';
				} elseif ( ! $line ) {
					$status = 'no_line';
				} elseif ( ! $allowed ) {
					$status = 'switched_off';
				} elseif ( $expires > 0 && $expires < $now ) {
					$status = 'expired';
				} elseif ( $max > 0 && $count >= $max ) {
					$status = 'used_up';
				} else {
					$status = 'available';
				}
				/* The name only, never the folder: the stored value can be a path with / or \ ( read as stored: unslashing drops a \ ). */
				$file   = str_replace( '\\', '/', trim( (string) $row->download_file_name ) );
				$file   = '' !== $file ? trim( wp_specialchars_decode( basename( $file ), ENT_QUOTES ) ) : '';
				$record = array(
					'order_id'       => (int) $row->order_id,
					'line_id'        => $line ? (int) $line->orderdetail_id : null,
					'product_id'     => (int) $row->product_id,
					'customer_id'    => $order ? (int) $order->user_id : 0,
					'title'          => $line ? self::text( $line->title ) : '',
					'file'           => $file,
					'storage'        => (int) self::col( $row, 'is_amazon_download', 0 ) ? 'amazon_s3' : 'local',
					'download_count' => $count,
					'max_downloads'  => $max > 0 ? $max : null,
					'created_at'     => self::iso( $created ),
					'expires_at'     => self::iso( $expires ),
					'status'         => $status,
				);
				$out[] = self::done( $record, 'download', $row );
			}
			return $out;
		}
	}

endif;
