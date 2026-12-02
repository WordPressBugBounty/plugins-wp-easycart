<?php
/**
 * WP EasyCart import: customers and past orders ( 6.0.9 ).
 *
 * The quiet history writer every import source hands its customers and orders to. A customer is made as staff make one
 * ( wp_easycart_customer_writer, no sign-in, no welcome email ), matched by email: an account the store already has only gets
 * what it is missing. No password comes across: the account gets a random one, and the report's next step emails each new
 * customer a link to choose their own ( D7 ). An order keeps its own date, status, totals and number ( ec_order.external_id ),
 * its source "Imported" with the platform's name; it sends no email, takes no stock and fires no checkout hook. Its payment
 * and refunds go into the Reports ledger on the days they happened, and each customer's totals are worked out again. A
 * download bought before opens in My Account with the limits it had ( D8 ). Undo removes what a run made: its orders, then
 * the accounts it made that have no orders since.
 *
 * @package WP EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_history' ) ) :

	/**
	 * Customers and past orders for every import source.
	 */
	class wp_easycart_import_history {

		/** How long a "choose your password" link lasts. */
		const PASSWORD_DAYS = 14;

		/** Option: run id => the store accounts emailed a password link. */
		const PASSWORDS_OPTION = 'wp_easycart_import_passwords';

		/** Password emails sent in one press. */
		const PASSWORD_BATCH = 100;

		/** Order kinds a source names and the status each becomes. */
		const KINDS = array( 'paid', 'fulfilled', 'unpaid', 'on_hold', 'failed', 'cancelled' );

		/**
		 * The columns this writer needs ( DB 139: ec_order.external_id; the Reports ledger ).
		 *
		 * @return bool
		 */
		public static function ready() {
			return self::has_column( 'ec_order', 'external_id' );
		}

		/**
		 * A table has a column ( kept for the request ).
		 *
		 * @param string $table  Table.
		 * @param string $column Column.
		 * @return bool
		 */
		private static function has_column( $table, $column ) {
			static $known = array();
			global $wpdb;
			$key = $table . '.' . $column;
			if ( ! isset( $known[ $key ] ) ) {
				$known[ $key ] = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM ' . $table . ' LIKE %s', $column ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a fixed table name.
			}
			return $known[ $key ];
		}

		// ---- Customers ----.

		/**
		 * Make a customer, or fill in what an account with that email is missing.
		 *
		 * Data: email, first_name, last_name, billing / shipping ( wp_easycart_customer_writer::ADDRESS_KEYS ), subscribed ( the
		 * shopper agreed to the newsletter ), registered ( Unix time, UTC ), notes ( staff notes ).
		 *
		 * @param array $data Customer.
		 * @return array|WP_Error id, created, filled ( keys an existing account got ).
		 */
		public static function customer( $data ) {
			global $wpdb;
			$data  = is_array( $data ) ? $data : array();
			$email = isset( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '';
			if ( '' === $email || ! is_email( $email ) ) {
				return new WP_Error( 'wp_easycart_import_customer_email', __( 'No email address, so no account was made.', 'wp-easycart' ) );
			}
			$owner = wp_easycart_customer_writer::email_owner( $email );
			if ( $owner ) {
				return self::fill_customer( $owner, $data );
			}
			$save = array(
				'email'         => $email,
				'first_name'    => self::text( $data, 'first_name' ),
				'last_name'     => self::text( $data, 'last_name' ),
				'is_subscriber' => empty( $data['subscribed'] ) ? 0 : 1,
				'password'      => wp_generate_password( 32, true, true ),
			);
			if ( '' !== self::text( $data, 'notes' ) ) {
				$save['user_notes'] = self::text( $data, 'notes' );
			}
			foreach ( array( 'billing', 'shipping' ) as $side ) {
				$address = self::address( isset( $data[ $side ] ) ? $data[ $side ] : array() );
				if ( $address ) {
					$save[ $side ] = $address;
				}
			}
			if ( empty( $save['shipping'] ) && ! empty( $save['billing'] ) ) {
				$save['shipping'] = $save['billing'];
			}
			$user_id = wp_easycart_customer_writer::save(
				$save,
				0,
				array(
					'context' => 'admin',
					'source'  => 'import',
				)
			);
			if ( is_wp_error( $user_id ) ) {
				return $user_id;
			}
			if ( ! empty( $data['registered'] ) && (int) $data['registered'] > 0 ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_user SET date_created = %s WHERE user_id = %d', self::db_time( (int) $data['registered'] ), (int) $user_id ) );
			}
			return array(
				'id'      => (int) $user_id,
				'created' => true,
				'filled'  => array(),
			);
		}

		/**
		 * An account the store has gets only what it is missing ( names, addresses ); its email, password, role and the
		 * newsletter stay as the store has them.
		 *
		 * @param int   $user_id Account.
		 * @param array $data    Customer.
		 * @return array id, created false, filled.
		 */
		private static function fill_customer( $user_id, $data ) {
			$row    = wp_easycart_customer_writer::row( $user_id );
			$save   = array();
			$filled = array();
			foreach ( array( 'first_name', 'last_name' ) as $key ) {
				if ( $row && '' === trim( (string) $row->$key ) && '' !== self::text( $data, $key ) ) {
					$save[ $key ] = self::text( $data, $key );
					$filled[]     = $key;
				}
			}
			foreach ( array( 'billing', 'shipping' ) as $side ) {
				$column  = 'default_' . $side . '_address_id';
				$address = self::address( isset( $data[ $side ] ) ? $data[ $side ] : array() );
				if ( $row && $address && ! self::has_address( (int) $row->$column ) ) {
					$save[ $side ] = $address;
					$filled[]      = $side;
				}
			}
			if ( $save ) {
				$saved = wp_easycart_customer_writer::save( $save, $user_id, array( 'context' => 'admin' ) );
				if ( is_wp_error( $saved ) ) {
					$filled = array();
				}
			}
			return array(
				'id'      => (int) $user_id,
				'created' => false,
				'filled'  => $filled,
			);
		}

		/**
		 * An address row with a street or a town.
		 *
		 * @param int $address_id Address.
		 * @return bool
		 */
		private static function has_address( $address_id ) {
			global $wpdb;
			if ( $address_id <= 0 ) {
				return false;
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT address_line_1, city FROM ec_address WHERE address_id = %d', $address_id ) );
			return $row && ( '' !== trim( (string) $row->address_line_1 ) || '' !== trim( (string) $row->city ) );
		}

		/**
		 * An address as the customer writer takes it ( empty when it has no street, town or name ).
		 *
		 * @param array $address Address.
		 * @return array
		 */
		private static function address( $address ) {
			$out = array();
			foreach ( wp_easycart_customer_writer::ADDRESS_KEYS as $key ) {
				$out[ $key ] = is_array( $address ) ? self::text( $address, $key ) : '';
			}
			if ( '' === $out['address_line_1'] && '' === $out['city'] && '' === $out['first_name'] && '' === $out['last_name'] ) {
				return array();
			}
			return $out;
		}

		/**
		 * A text value.
		 *
		 * @param array  $data Data.
		 * @param string $key  Key.
		 * @return string
		 */
		private static function text( $data, $key ) {
			return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? trim( sanitize_text_field( (string) $data[ $key ] ) ) : '';
		}

		/**
		 * Remove an account an import made, while it has no orders ( since or before ).
		 *
		 * @param int $user_id Account.
		 * @return bool Removed.
		 */
		public static function delete_customer( $user_id ) {
			global $wpdb;
			$user_id = (int) $user_id;
			if ( $user_id <= 0 || (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_order WHERE user_id = %d', $user_id ) ) ) {
				return false;
			}
			$row = wp_easycart_customer_writer::row( $user_id );
			if ( ! $row ) {
				return false;
			}
			if ( (int) $row->is_subscriber && class_exists( 'wp_easycart_subscribers' ) ) {
				wp_easycart_subscribers::remove( (string) $row->email );
			}
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_address WHERE user_id = %d', $user_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_user WHERE user_id = %d', $user_id ) );
			do_action( 'wpeasycart_account_deleted', $user_id );
			if ( class_exists( 'wp_easycart_cache' ) ) {
				wp_easycart_cache::forget_user( $user_id );
			}
			return true;
		}

		// ---- Orders ----.

		/**
		 * The order an import made for an old order ( by its external id ), or 0.
		 *
		 * @param string $external_id External id.
		 * @return int
		 */
		public static function order_for( $external_id ) {
			global $wpdb;
			if ( '' === (string) $external_id || ! self::has_column( 'ec_order', 'external_id' ) ) {
				return 0;
			}
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT order_id FROM ec_order WHERE external_id = %s LIMIT 1', (string) $external_id ) );
		}

		/**
		 * The status an old order becomes.
		 *
		 * @param string $kind     paid | fulfilled | unpaid | on_hold | failed | cancelled.
		 * @param float  $total    Grand total.
		 * @param float  $refunded Refunded.
		 * @param bool   $ships    It had something to ship.
		 * @return int
		 */
		public static function status_id( $kind, $total, $refunded, $ships ) {
			if ( 'cancelled' === $kind ) {
				return 19;
			}
			if ( 'failed' === $kind ) {
				return 7;
			}
			if ( $refunded >= 0.005 && in_array( $kind, array( 'paid', 'fulfilled' ), true ) ) {
				return ( $refunded >= (float) $total - 0.005 ) ? 16 : 17;
			}
			if ( 'fulfilled' === $kind ) {
				return $ships ? 2 : 3;
			}
			if ( 'paid' === $kind ) {
				return 3;
			}
			return 4; /* on hold, or waiting for payment */
		}

		/**
		 * Write an old order as it was.
		 *
		 * Data: external_id ( "<source>:<number>", unique ), number ( shown ), date ( Unix time, UTC ), kind ( KINDS ), paid ( Unix
		 * time it was paid, 0 = when placed ), fulfilled ( Unix time ), user_id, email, billing / shipping ( first_name, last_name,
		 * company_name, address_line_1, address_line_2, city, state, zip, country, phone ), sub_total, shipping_total, tax_total,
		 * discount_total, grand_total, fees ( label, total ), refunds ( list of amount, date, reason ), payment_method ( shown ), gateway, reference,
		 * shipping_method, tracking_number, shipping_carrier, customer_notes, promo_code, vat_registration_number, lines ( title,
		 * sku, product_id, quantity, unit_price, total_price, refunded_quantity, options ( label => value ), ships, download
		 * ( file, max, count, granted, expires: Unix times ) ).
		 * Args: platform ( the order source's name: WooCommerce ).
		 *
		 * @param array $data Order.
		 * @param array $args Args.
		 * @return array|WP_Error id, created.
		 */
		public static function order( $data, $args = array() ) {
			global $wpdb;
			$data     = is_array( $data ) ? $data : array();
			$platform = isset( $args['platform'] ) ? sanitize_text_field( (string) $args['platform'] ) : '';
			$external = class_exists( 'wp_easycart_order_writer' ) ? wp_easycart_order_writer::clean_external_id( isset( $data['external_id'] ) ? $data['external_id'] : '' ) : '';
			if ( '' === $external ) {
				return new WP_Error( 'wp_easycart_import_order_id', __( 'The order has no number.', 'wp-easycart' ) );
			}
			$have = self::order_for( $external );
			if ( $have ) {
				return array(
					'id'      => $have,
					'created' => false,
				);
			}
			$lines   = isset( $data['lines'] ) && is_array( $data['lines'] ) ? array_values( $data['lines'] ) : array();
			$kind    = isset( $data['kind'] ) && in_array( $data['kind'], self::KINDS, true ) ? $data['kind'] : 'paid';
			$date    = ! empty( $data['date'] ) ? (int) $data['date'] : time();
			$money   = function ( $key ) use ( $data ) {
				return isset( $data[ $key ] ) && is_numeric( $data[ $key ] ) ? round( (float) $data[ $key ], 3 ) : 0.0;
			};
			$refunds = array();
			$refund  = 0.0;
			foreach ( isset( $data['refunds'] ) && is_array( $data['refunds'] ) ? $data['refunds'] : array() as $item ) {
				$amount = isset( $item['amount'] ) && is_numeric( $item['amount'] ) ? round( abs( (float) $item['amount'] ), 3 ) : 0.0;
				if ( $amount >= 0.005 ) {
					$refunds[] = array(
						'amount' => $amount,
						'date'   => ! empty( $item['date'] ) ? (int) $item['date'] : $date,
						'reason' => isset( $item['reason'] ) ? substr( sanitize_text_field( (string) $item['reason'] ), 0, 255 ) : '',
					);
					$refund   += $amount;
				}
			}
			$grand = $money( 'grand_total' );
			$ships = false;
			foreach ( $lines as $line ) {
				if ( ! empty( $line['ships'] ) ) {
					$ships = true;
				}
			}
			$status  = self::status_id( $kind, $grand, $refund, $ships );
			$paid    = in_array( $kind, array( 'paid', 'fulfilled' ), true );
			$paid_at = $paid ? ( ! empty( $data['paid'] ) ? (int) $data['paid'] : $date ) : 0;
			$email   = isset( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '';
			$bill    = isset( $data['billing'] ) && is_array( $data['billing'] ) ? $data['billing'] : array();
			$ship    = isset( $data['shipping'] ) && is_array( $data['shipping'] ) ? $data['shipping'] : array();
			if ( ! array_filter( array_map( 'strval', $ship ) ) ) {
				$ship = $bill;
			}
			$row = array(
				'user_id'                 => isset( $data['user_id'] ) ? (int) $data['user_id'] : 0,
				'user_email'              => $email,
				'user_level'              => 'shopper',
				'order_date'              => self::db_time( $date ),
				'last_updated'            => self::db_time( $date ),
				'orderstatus_id'          => $status,
				'sub_total'               => $money( 'sub_total' ),
				'tax_total'               => $money( 'tax_total' ),
				'shipping_total'          => $money( 'shipping_total' ),
				'discount_total'          => $money( 'discount_total' ),
				'grand_total'             => $grand,
				'refund_total'            => round( $refund, 3 ),
				'promo_code'              => self::text( $data, 'promo_code' ),
				'shipping_method'         => self::text( $data, 'shipping_method' ),
				'shipping_carrier'        => self::text( $data, 'shipping_carrier' ),
				'tracking_number'         => self::text( $data, 'tracking_number' ),
				'payment_method'          => self::text( $data, 'payment_method' ),
				'order_gateway'           => substr( sanitize_key( self::text( $data, 'gateway' ) ), 0, 40 ),
				'gateway_transaction_id'  => self::text( $data, 'reference' ),
				'order_customer_notes'    => isset( $data['customer_notes'] ) ? sanitize_textarea_field( (string) $data['customer_notes'] ) : '',
				'vat_registration_number' => self::text( $data, 'vat_registration_number' ),
				'guest_key'               => wp_generate_password( 30, false ),
				'order_viewed'            => 1,
				'success_page_shown'      => 1,
				'agreed_to_terms'         => 1,
				'external_id'             => $external,
			);
			foreach ( array( 'first_name', 'last_name', 'company_name', 'address_line_1', 'address_line_2', 'city', 'state', 'zip', 'country', 'phone' ) as $key ) {
				$row[ 'billing_' . $key ]  = self::text( $bill, $key );
				$row[ 'shipping_' . $key ] = self::text( $ship, $key );
			}
			if ( class_exists( 'wp_easycart_address' ) ) {
				foreach ( array( 'billing', 'shipping' ) as $side ) {
					$row[ $side . '_country' ] = wp_easycart_address::country_code( $row[ $side . '_country' ] );
					$row[ $side . '_state' ]   = wp_easycart_address::region_code( $row[ $side . '_country' ], $row[ $side . '_state' ] );
				}
			}
			$extra = array(
				'amount_paid'             => $paid ? $grand : 0,
				'customer_key'            => class_exists( 'wp_easycart_order_ledger' ) ? wp_easycart_order_ledger::customer_key( $email ) : '',
				'paid_at'                 => $paid ? gmdate( 'Y-m-d H:i:s', $paid_at ) : null,
				'fulfilled_at'            => ( 'fulfilled' === $kind && ! empty( $data['fulfilled'] ) ) ? gmdate( 'Y-m-d H:i:s', (int) $data['fulfilled'] ) : ( 'fulfilled' === $kind ? gmdate( 'Y-m-d H:i:s', $date ) : null ),
				'fulfillment_released_at' => gmdate( 'Y-m-d H:i:s', $date ),
				'device'                  => '',
			);
			foreach ( $extra as $key => $value ) {
				if ( self::has_column( 'ec_order', $key ) ) {
					$row[ $key ] = $value;
				}
			}
			foreach ( array_keys( $row ) as $key ) {
				if ( ! self::has_column( 'ec_order', $key ) ) {
					unset( $row[ $key ] );
				}
			}
			if ( ! $wpdb->insert( 'ec_order', $row ) ) {
				return new WP_Error( 'wp_easycart_import_order', $wpdb->last_error ? $wpdb->last_error : __( 'The order could not be saved.', 'wp-easycart' ) );
			}
			$order_id = (int) $wpdb->insert_id;
			foreach ( $lines as $line ) {
				self::write_line( $order_id, $line, $row['order_date'] );
			}
			foreach ( isset( $data['fees'] ) && is_array( $data['fees'] ) ? $data['fees'] : array() as $fee ) {
				if ( is_array( $fee ) && isset( $fee['total'] ) && is_numeric( $fee['total'] ) && abs( (float) $fee['total'] ) >= 0.005 ) {
					$wpdb->insert(
						'ec_order_fee',
						array(
							'order_id'  => $order_id,
							'fee_label' => substr( self::text( $fee, 'label' ), 0, 512 ),
							'fee_total' => round( (float) $fee['total'], 3 ),
						)
					);
				}
			}
			self::write_ledger( $order_id, $paid ? $grand : 0, $paid_at, $refunds, $row );
			if ( class_exists( 'wp_easycart_order_source' ) ) {
				wp_easycart_order_source::stamp( $order_id, 'import', $platform );
			}
			if ( class_exists( 'wp_easycart_order_currency' ) ) {
				wp_easycart_order_currency::stamp( $order_id );
			}
			if ( function_exists( 'wp_easycart_order_log' ) ) {
				wp_easycart_order_log(
					$order_id,
					'order-imported',
					array(
						'platform' => $platform,
						'number'   => self::text( $data, 'number' ),
					)
				);
			}
			return array(
				'id'      => $order_id,
				'created' => true,
			);
		}

		/**
		 * One line of an old order ( its download too ).
		 *
		 * @param int    $order_id   Order.
		 * @param array  $line       Line.
		 * @param string $order_date The order's date ( the database's clock ).
		 * @return int Line.
		 */
		private static function write_line( $order_id, $line, $order_date ) {
			global $wpdb;
			$line       = is_array( $line ) ? $line : array();
			$product_id = isset( $line['product_id'] ) ? (int) $line['product_id'] : 0;
			$product    = $product_id ? $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, model_number, image1, is_download, download_file_name, is_taxable FROM ec_product WHERE product_id = %d', $product_id ) ) : null;
			if ( ! $product ) {
				$product_id = 0;
			}
			$quantity = isset( $line['quantity'] ) ? max( 1, (int) $line['quantity'] ) : 1;
			$unit     = isset( $line['unit_price'] ) && is_numeric( $line['unit_price'] ) ? round( (float) $line['unit_price'], 3 ) : 0.0;
			$total    = isset( $line['total_price'] ) && is_numeric( $line['total_price'] ) ? round( (float) $line['total_price'], 3 ) : round( $unit * $quantity, 3 );
			$sku      = self::text( $line, 'sku' );
			$row      = array(
				'order_id'          => (int) $order_id,
				'product_id'        => $product_id,
				'title'             => '' !== self::text( $line, 'title' ) ? self::text( $line, 'title' ) : __( 'Item', 'wp-easycart' ),
				'model_number'      => '' !== $sku ? $sku : ( $product ? (string) $product->model_number : '' ),
				'order_date'        => $order_date,
				'unit_price'        => $unit,
				'total_price'       => $total,
				'quantity'          => $quantity,
				'refunded_quantity' => isset( $line['refunded_quantity'] ) ? min( $quantity, max( 0, (int) $line['refunded_quantity'] ) ) : 0,
				'image1'            => $product ? (string) $product->image1 : '',
				'is_taxable'        => $product ? (int) $product->is_taxable : 0,
				'is_shippable'      => empty( $line['ships'] ) ? 0 : 1,
				'stock_adjusted'    => 1, /* the stock was taken where the order was placed */
			);
			$n        = 0;
			foreach ( isset( $line['options'] ) && is_array( $line['options'] ) ? $line['options'] : array() as $label => $value ) {
				if ( ++$n > 5 ) {
					break;
				}
				$row[ 'optionitem_label_' . $n ] = substr( sanitize_text_field( (string) $label ), 0, 255 );
				$row[ 'optionitem_name_' . $n ]  = substr( sanitize_text_field( (string) $value ), 0, 255 );
			}
			$download = isset( $line['download'] ) && is_array( $line['download'] ) ? $line['download'] : array();
			$file     = isset( $download['file'] ) ? (string) $download['file'] : '';
			if ( '' === $file && $product && (int) $product->is_download ) {
				$file = (string) $product->download_file_name;
			}
			if ( '' !== $file ) {
				$row['is_download']                = 1;
				$row['download_file_name']         = $file;
				$row['maximum_downloads_allowed']  = isset( $download['max'] ) ? max( 0, (int) $download['max'] ) : 0;
				$granted                           = ! empty( $download['granted'] ) ? (int) $download['granted'] : 0;
				$expires                           = ! empty( $download['expires'] ) ? (int) $download['expires'] : 0;
				$row['download_timelimit_seconds'] = ( $expires && $granted && $expires > $granted ) ? $expires - $granted : 0;
				$row['download_key']               = uniqid( md5( wp_generate_password( 12, false ) ) );
			}
			$wpdb->insert( 'ec_orderdetail', $row );
			$line_id = (int) $wpdb->insert_id;
			if ( $line_id && '' !== $file ) {
				$wpdb->insert(
					'ec_download',
					array(
						'download_id'        => $row['download_key'],
						'order_id'           => (int) $order_id,
						'product_id'         => $product_id,
						'download_file_name' => $file,
						'download_count'     => isset( $download['count'] ) ? max( 0, (int) $download['count'] ) : 0,
						'date_created'       => ! empty( $download['granted'] ) ? self::db_time( (int) $download['granted'] ) : $order_date,
					)
				);
			}
			return $line_id;
		}

		/**
		 * The Reports ledger's rows for an old order: its payment and each refund, on the days they happened.
		 *
		 * @param int   $order_id Order.
		 * @param float $paid     Paid.
		 * @param int   $paid_at  When ( Unix, UTC ).
		 * @param array $refunds  amount, date, reason.
		 * @param array $order    The order row.
		 */
		private static function write_ledger( $order_id, $paid, $paid_at, $refunds, $order ) {
			global $wpdb;
			if ( ! class_exists( 'wp_easycart_order_ledger' ) || ! wp_easycart_order_ledger::ready() ) {
				return;
			}
			if ( $paid >= 0.005 ) {
				$wpdb->insert(
					'ec_order_transaction',
					array(
						'order_id'   => (int) $order_id,
						'txn_type'   => 'payment',
						'amount'     => round( (float) $paid, 3 ),
						'created_at' => gmdate( 'Y-m-d H:i:s', (int) $paid_at ),
						'source'     => 'import',
						'gateway'    => isset( $order['order_gateway'] ) ? substr( (string) $order['order_gateway'], 0, 40 ) : '',
						'reference'  => isset( $order['gateway_transaction_id'] ) ? substr( (string) $order['gateway_transaction_id'], 0, 100 ) : '',
					)
				);
			}
			foreach ( $refunds as $refund ) {
				$wpdb->insert(
					'ec_order_transaction',
					array(
						'order_id'   => (int) $order_id,
						'txn_type'   => 'refund',
						'amount'     => (float) $refund['amount'],
						'created_at' => gmdate( 'Y-m-d H:i:s', (int) $refund['date'] ),
						'source'     => 'import',
						'reason'     => (string) $refund['reason'],
					)
				);
			}
		}

		/**
		 * Work each customer's order count, spend and last order out again ( after a slice of orders ).
		 *
		 * @param int[] $user_ids Accounts.
		 */
		public static function customers_changed( $user_ids ) {
			$user_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $user_ids ) ) ) );
			if ( $user_ids && class_exists( 'wp_easycart_order_ledger' ) && method_exists( 'wp_easycart_order_ledger', 'customer_totals' ) ) {
				wp_easycart_order_ledger::customer_totals( $user_ids );
			}
			if ( class_exists( 'wp_easycart_cache' ) ) {
				foreach ( $user_ids as $user_id ) {
					wp_easycart_cache::forget_user( $user_id );
				}
			}
		}

		/**
		 * Remove an order an import made, with its lines, downloads and ledger rows.
		 *
		 * @param int $order_id Order.
		 */
		public static function delete_order( $order_id ) {
			global $wpdb;
			$order_id = (int) $order_id;
			$user_id  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM ec_order WHERE order_id = %d', $order_id ) );
			foreach ( array( 'ec_orderdetail', 'ec_download', 'ec_order_option', 'ec_order_transaction', 'ec_order_shipment', 'ec_order_fee', 'ec_order_field', 'ec_order_log_meta', 'ec_order_log', 'ec_order' ) as $table ) {
				if ( 'ec_order' === $table || self::has_column( $table, 'order_id' ) ) {
					$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $table . ' WHERE order_id = %d', $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a fixed list of tables.
				}
			}
			if ( $user_id ) {
				self::customers_changed( array( $user_id ) );
			}
			if ( class_exists( 'wp_easycart_cache' ) ) {
				wp_easycart_cache::forget_order( $order_id );
			}
		}

		/**
		 * A UTC time on the database's clock ( order_date, the order log ).
		 *
		 * @param int $time Unix time.
		 * @return string
		 */
		public static function db_time( $time ) {
			$offset = class_exists( 'wp_easycart_order_ledger' ) ? wp_easycart_order_ledger::db_offset() : 0;
			return gmdate( 'Y-m-d H:i:s', (int) $time + $offset );
		}

		// ---- The report's next steps ----.

		/**
		 * The accounts a run made ( with the trial it followed ).
		 *
		 * @param array $job The run.
		 * @return int[]
		 */
		public static function made_customers( $job ) {
			global $wpdb;
			if ( ! is_array( $job ) || empty( $job['id'] ) || ! wp_easycart_import::ready() ) {
				return array();
			}
			$runs = array( (int) $job['id'] );
			if ( ! empty( $job['trial_run'] ) ) {
				$runs[] = (int) $job['trial_run'];
			}
			return array_map( 'intval', (array) $wpdb->get_col( "SELECT m.target_id FROM ec_import_map m INNER JOIN ec_user u ON u.user_id = m.target_id WHERE m.entity = 'customer' AND m.created = 1 AND m.target_id > 0 AND m.run_id IN ( " . implode( ',', array_map( 'intval', $runs ) ) . ' ) ORDER BY m.map_id' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- (int) run ids.
		}

		/**
		 * Live subscriptions a run listed ( D9: they stay with the old store ).
		 *
		 * @param array $job The run.
		 * @return int
		 */
		public static function subscribers( $job ) {
			global $wpdb;
			if ( ! is_array( $job ) || empty( $job['id'] ) || ! wp_easycart_import::ready() ) {
				return 0;
			}
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_import_map WHERE entity = 'subscription' AND run_id = %d", (int) $job['id'] ) );
		}

		/**
		 * The emailed accounts of a run.
		 *
		 * @param int $run_id Run.
		 * @return int[]
		 */
		private static function emailed( $run_id ) {
			$all = get_option( self::PASSWORDS_OPTION, array() );
			return is_array( $all ) && isset( $all[ (int) $run_id ] ) ? array_map( 'intval', (array) $all[ (int) $run_id ] ) : array();
		}

		/**
		 * The steps customers and orders add to a run's report.
		 *
		 * @param array|null $job The run.
		 * @return array
		 */
		public static function next_steps( $job ) {
			$steps = array();
			if ( ! is_array( $job ) || ! empty( $job['trial'] ) || ( isset( $job['status'] ) && 'done' !== $job['status'] ) ) {
				return $steps;
			}
			$made = self::made_customers( $job );
			if ( $made ) {
				$sent = array_intersect( $made, self::emailed( (int) $job['id'] ) );
				$left = count( $made ) - count( $sent );
				if ( $left > 0 ) {
					$steps[] = array(
						'key'     => 'passwords',
						'state'   => 'todo',
						/* translators: %s: number of customers. */
						'title'   => sprintf( _n( '%s customer needs a password', '%s customers need a password', $left, 'wp-easycart' ), number_format_i18n( $left ) ),
						/* translators: %d: days. */
						'text'    => sprintf( __( 'Passwords never come across. Email each new customer a link to choose their own ( it works for %d days ). They can also use Forgot your password at any time.', 'wp-easycart' ), self::PASSWORD_DAYS ),
						'actions' => array(
							array(
								/* translators: %s: number of customers. */
								'label'   => sprintf( _n( 'Email %s customer', 'Email %s customers', $left, 'wp-easycart' ), number_format_i18n( $left ) ),
								'do'      => 'history_passwords',
								'primary' => true,
								'confirm' => __( 'Send each new customer an email with a link to choose a password?', 'wp-easycart' ),
							),
						),
					);
				} else {
					$steps[] = array(
						'key'   => 'passwords',
						'state' => 'ok',
						/* translators: %s: number of customers. */
						'title' => sprintf( _n( '%s customer was emailed a password link', '%s customers were emailed a password link', count( $made ), 'wp-easycart' ), number_format_i18n( count( $made ) ) ),
						'text'  => __( 'Anyone who missed it can use Forgot your password.', 'wp-easycart' ),
					);
				}
			}
			$subs = self::subscribers( $job );
			if ( $subs ) {
				$steps[] = array(
					'key'   => 'subscribers',
					'state' => 'warn',
					/* translators: %s: number of subscriptions. */
					'title' => sprintf( _n( '%s live subscription stays where it is', '%s live subscriptions stay where they are', $subs, 'wp-easycart' ), number_format_i18n( $subs ) ),
					'text'  => __( 'Subscriptions and saved cards cannot move between stores. The report lists each subscriber: keep the old store billing them until they sign up again here.', 'wp-easycart' ),
				);
			}
			return $steps;
		}

		/**
		 * Do a step customers and orders added.
		 *
		 * @param string $action history_passwords.
		 * @param array  $job    The run.
		 * @return array|WP_Error message.
		 */
		public static function next_action( $action, $job ) {
			if ( 'history_passwords' !== $action || ! is_array( $job ) ) {
				return new WP_Error( 'wp_easycart_import_step', __( 'That step is not available.', 'wp-easycart' ) );
			}
			$run_id = (int) $job['id'];
			$sent   = self::emailed( $run_id );
			$todo   = array_values( array_diff( self::made_customers( $job ), $sent ) );
			$count  = 0;
			$failed = 0;
			$stop   = microtime( true ) + 20;
			foreach ( array_slice( $todo, 0, self::PASSWORD_BATCH ) as $user_id ) {
				if ( microtime( true ) > $stop ) {
					break;
				}
				if ( self::send_password_email( $user_id ) ) {
					++$count;
				} else {
					++$failed;
				}
				$sent[] = $user_id; /* a failure is in the email log; never sent twice */
			}
			$all            = get_option( self::PASSWORDS_OPTION, array() );
			$all            = is_array( $all ) ? $all : array();
			$all[ $run_id ] = array_values( array_unique( $sent ) );
			update_option( self::PASSWORDS_OPTION, array_slice( $all, -20, null, true ), false );
			$left = count( $todo ) - $count - $failed;
			/* translators: %s: number of emails. */
			$message = sprintf( _n( 'Sent %s email.', 'Sent %s emails.', $count, 'wp-easycart' ), number_format_i18n( $count ) );
			if ( $failed ) {
				/* translators: %s: number of emails. */
				$message .= ' ' . sprintf( _n( '%s could not be sent: see Settings › Email.', '%s could not be sent: see Settings › Email.', $failed, 'wp-easycart' ), number_format_i18n( $failed ) );
			}
			if ( $left > 0 ) {
				/* translators: %s: number of customers. */
				$message .= ' ' . sprintf( _n( '%s more to go: press the button again.', '%s more to go: press the button again.', $left, 'wp-easycart' ), number_format_i18n( $left ) );
			}
			return array( 'message' => $message );
		}

		/**
		 * Email an imported customer a link to choose a password.
		 *
		 * @param int $user_id Account.
		 * @return bool Sent.
		 */
		public static function send_password_email( $user_id ) {
			global $wpdb;
			$user = $wpdb->get_row( $wpdb->prepare( 'SELECT user_id, email, password, first_name, last_name FROM ec_user WHERE user_id = %d', (int) $user_id ) );
			if ( ! $user || ! is_email( $user->email ) || ! function_exists( 'wp_easycart_generate_password_reset_token' ) || ! class_exists( 'ec_email' ) ) {
				return false;
			}
			$lifetime = function () {
				return self::PASSWORD_DAYS * DAY_IN_SECONDS;
			};
			add_filter( 'wp_easycart_password_reset_token_lifetime', $lifetime );
			$token = wp_easycart_generate_password_reset_token( $user );
			remove_filter( 'wp_easycart_password_reset_token_lifetime', $lifetime );
			$url   = wpeasycart_links()->get_account_page( 'reset_password', array( 'ec_reset_key' => $token ) );
			$store = class_exists( 'wp_easycart_business' ) && '' !== wp_easycart_business::name() ? wp_easycart_business::name() : get_bloginfo( 'name' );
			$name  = trim( (string) $user->first_name );
			/* translators: %s: store name. */
			$subject = sprintf( __( 'Choose a password for %s', 'wp-easycart' ), $store );
			/* translators: %s: customer's first name. */
			$body = '<p>' . esc_html( '' !== $name ? sprintf( __( 'Hi %s,', 'wp-easycart' ), $name ) : __( 'Hello,', 'wp-easycart' ) ) . '</p>';
			/* translators: %s: store name. */
			$body .= '<p>' . esc_html( sprintf( __( '%s has a new online store. Your account and past orders came across, but your password could not: choose a new one to sign in.', 'wp-easycart' ), $store ) ) . '</p>';
			/* translators: %d: days. */
			$body .= '<p>' . esc_html( sprintf( __( 'The link works for %d days. After that, use Forgot your password on the sign-in page.', 'wp-easycart' ), self::PASSWORD_DAYS ) ) . '</p>';
			$html  = class_exists( 'wp_easycart_email_design' ) ? wp_easycart_email_design::wrap(
				$body,
				array(
					'heading'     => __( 'Choose your password', 'wp-easycart' ),
					'button_url'  => $url,
					'button_text' => __( 'Choose a password', 'wp-easycart' ),
				)
			) : $body . '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Choose a password', 'wp-easycart' ) . '</a></p>';
			/**
			 * Filters the email an imported customer gets to choose a password.
			 *
			 * @since 6.0.9
			 * @param array  $email subject, html.
			 * @param object $user  The account ( user_id, email, first_name, last_name ).
			 * @param string $url   The link.
			 */
			$email = apply_filters(
				'wp_easycart_import_password_email',
				array(
					'subject' => $subject,
					'html'    => $html,
				),
				$user,
				$url
			);
			return (bool) ec_email::send(
				(string) $user->email,
				(string) $email['subject'],
				(string) $email['html'],
				array(
					'type'    => 'import_password',
					'channel' => 'account',
				)
			);
		}
	}

endif;
