<?php
/**
 * WP EasyCart — corrections to an order that was placed ( 6.0.7, for the WP EasyCart API ).
 *
 * The static class wp_easycart_order_writer changes what an order says about its customer the way the order screen's free edits
 * do: an address ( set_address() ), its email addresses and the card details kept on it ( set_contact() ), the customer's note, the
 * PO number, the VAT number and the gift details ( set_details() ). Each write fires the hooks the order screen fires
 * ( wpeasycart_admin_order_billing_update / _shipping_update, wpeasycart_order_updated ), writes the same order log entries, and
 * then wp_easycart_order_changed( $order_id, $what ). Never the lines, the totals or the status: those have writers of their own.
 * The order screen's saves call it, so a REST request ( which loads no admin files ) and the screen write the same way.
 *
 * Also: order_for_external_id() finds the order another system made ( ec_order.external_id, EC_UPGRADE_DB 139 ).
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_order_writer' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.
	/**
	 * Corrections to a placed order.
	 */
	class wp_easycart_order_writer {
		// phpcs:enable PEAR.NamingConventions.ValidClassName

		/** An address's columns, without the billing_ / shipping_ prefix, in the order the order screen's hook passes them. */
		const ADDRESS_KEYS = array( 'first_name', 'last_name', 'company_name', 'address_line_1', 'address_line_2', 'city', 'state', 'country', 'zip', 'phone' );

		/** The contact columns set_contact() writes. */
		const CONTACT_KEYS = array( 'user_email', 'email_other', 'card_holder_name', 'creditcard_digits', 'cc_exp_month', 'cc_exp_year' );

		/** The order log entry set_details() writes ( its timeline entry: history_entry() ). */
		const DETAILS_LOG = 'order-details-update';

		/**
		 * Hooks the order timeline's entry for the details log.
		 */
		public static function init() {
			add_filter( 'wp_easycart_admin_order_history_entry', array( __CLASS__, 'history_entry' ), 5, 3 );
		}

		/**
		 * Whether ec_order.external_id is there ( EC_UPGRADE_DB 139 ).
		 *
		 * @return bool
		 */
		public static function external_ready() {
			static $ready = null;
			if ( null === $ready ) {
				global $wpdb;
				$ready = (bool) $wpdb->get_var( "SHOW COLUMNS FROM ec_order LIKE 'external_id'" );
			}
			return $ready;
		}

		/**
		 * The order another system made with this number, or 0.
		 *
		 * @param string $external_id The other system's order number.
		 * @return int
		 */
		public static function order_for_external_id( $external_id ) {
			global $wpdb;
			$external_id = self::clean_external_id( $external_id );
			if ( '' === $external_id || ! self::external_ready() ) {
				return 0;
			}
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT order_id FROM ec_order WHERE external_id = %s ORDER BY order_id ASC LIMIT 1', $external_id ) );
		}

		/**
		 * An external order number as it is kept: plain text, at most 100 characters.
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		public static function clean_external_id( $value ) {
			if ( ! is_scalar( $value ) ) {
				return '';
			}
			$value = trim( sanitize_text_field( (string) $value ) );
			return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 100 ) : substr( $value, 0, 100 );
		}

		/**
		 * Text cut to a length without splitting a character.
		 *
		 * @param string $value Text.
		 * @param int    $max   Characters.
		 * @return string
		 */
		private static function cut( $value, $max ) {
			return function_exists( 'mb_substr' ) ? mb_substr( (string) $value, 0, $max ) : substr( (string) $value, 0, $max );
		}

		/**
		 * The order's row.
		 *
		 * @param int $order_id Order.
		 * @return object|null
		 */
		private static function row( $order_id ) {
			global $wpdb;
			return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_order WHERE order_id = %d', (int) $order_id ) );
		}

		/**
		 * Change one of the order's addresses: the keys given change, the others stay. The country is kept as its two-letter code
		 * and the region as its code ( wp_easycart_address::country_code() / region_code() ), as checkout keeps them.
		 *
		 * @param int    $order_id Order.
		 * @param string $type     billing | shipping.
		 * @param array  $values   ADDRESS_KEYS => value.
		 * @param array  $args     replace ( bool: every key, missing ones emptied: the order screen's form ), what ( the change's name ).
		 * @return true|WP_Error
		 */
		public static function set_address( $order_id, $type, $values, $args = array() ) {
			global $wpdb;
			$args = wp_parse_args(
				$args,
				array(
					'replace' => false,
					'what'    => '',
				)
			);
			if ( ! in_array( $type, array( 'billing', 'shipping' ), true ) ) {
				return new WP_Error( 'wp_easycart_order_address_type', __( 'An order has a billing and a shipping address.', 'wp-easycart' ) );
			}
			$row = self::row( $order_id );
			if ( ! $row ) {
				return new WP_Error( 'wp_easycart_order_not_found', __( 'There is no such order.', 'wp-easycart' ) );
			}
			$values = is_array( $values ) ? $values : array();
			$out    = array();
			foreach ( self::ADDRESS_KEYS as $key ) {
				if ( array_key_exists( $key, $values ) && is_scalar( $values[ $key ] ) ) {
					$out[ $key ] = self::cut( sanitize_text_field( (string) $values[ $key ] ), 255 );
				} elseif ( $args['replace'] ) {
					$out[ $key ] = '';
				} else {
					$column      = $type . '_' . $key;
					$out[ $key ] = isset( $row->{ $column } ) ? (string) $row->{ $column } : '';
				}
			}
			if ( class_exists( 'wp_easycart_address' ) ) {
				if ( '' !== $out['country'] && method_exists( 'wp_easycart_address', 'country_code' ) ) {
					$out['country'] = (string) wp_easycart_address::country_code( $out['country'] );
				}
				/* A country the store knows ( a name or code the store has, kept as its code ), never free text: tax and shipping read it. */
				if ( '' !== $out['country'] && ! $wpdb->get_var( $wpdb->prepare( 'SELECT id_cnt FROM ec_country WHERE iso2_cnt = %s', $out['country'] ) ) ) {
					return new WP_Error( 'wp_easycart_order_country', __( 'That is not a country the store knows ( send its two-letter code ).', 'wp-easycart' ), array( 'field' => 'country' ) );
				}
				if ( '' !== $out['state'] && '' !== $out['country'] && method_exists( 'wp_easycart_address', 'region_code' ) ) {
					$out['state'] = (string) wp_easycart_address::region_code( $out['country'], $out['state'] );
				}
			}
			$order_id = (int) $row->order_id;
			do_action( 'wpeasycart_admin_order_' . $type . '_update', $order_id, $out['first_name'], $out['last_name'], $out['company_name'], $out['address_line_1'], $out['address_line_2'], $out['city'], $out['state'], $out['country'], $out['zip'], $out['phone'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the order screen's own hooks.
			$columns = array();
			foreach ( $out as $key => $value ) {
				$columns[ $type . '_' . $key ] = $value;
			}
			$wpdb->update( 'ec_order', $columns, array( 'order_id' => $order_id ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET last_updated = NOW() WHERE order_id = %d', $order_id ) );
			$meta = array();
			foreach ( array( 'first_name', 'last_name', 'company_name', 'address_line_1', 'address_line_2', 'city', 'state', 'zip', 'country', 'phone' ) as $key ) {
				$meta[ $type . '_' . $key ] = $out[ $key ];
			}
			self::log( $order_id, 'order-' . $type . '-update', $meta );
			self::changed( $order_id, '' !== $args['what'] ? $args['what'] : $type . '_address' );
			return true;
		}

		/**
		 * Change the order's email addresses and the card details kept on it ( the order screen's customer details ). Only the
		 * keys given change.
		 *
		 * @param int   $order_id Order.
		 * @param array $values   CONTACT_KEYS => value.
		 * @param array $args     require_email ( bool: an empty user_email is refused; the order screen lets it be emptied ).
		 * @return true|WP_Error WP_Error wp_easycart_order_email ( data field ) for an address that is not one.
		 */
		public static function set_contact( $order_id, $values, $args = array() ) {
			global $wpdb;
			$args = wp_parse_args( $args, array( 'require_email' => false ) );
			$row  = self::row( $order_id );
			if ( ! $row ) {
				return new WP_Error( 'wp_easycart_order_not_found', __( 'There is no such order.', 'wp-easycart' ) );
			}
			$values = is_array( $values ) ? $values : array();
			$out    = array();
			foreach ( self::CONTACT_KEYS as $key ) {
				if ( ! array_key_exists( $key, $values ) || ! is_scalar( $values[ $key ] ) ) {
					continue;
				}
				$value = trim( (string) $values[ $key ] );
				if ( 'user_email' === $key || 'email_other' === $key ) {
					$clean = sanitize_email( $value );
					if ( '' !== $value && '' === $clean ) {
						return new WP_Error( 'wp_easycart_order_email', __( 'Enter a valid email address.', 'wp-easycart' ), array( 'field' => $key ) );
					}
					if ( 'user_email' === $key && '' === $clean && $args['require_email'] ) {
						return new WP_Error( 'wp_easycart_order_email', __( 'An order needs its customer\'s email address.', 'wp-easycart' ), array( 'field' => $key ) );
					}
					$value = $clean;
				} elseif ( 'creditcard_digits' === $key ) {
					$value = substr( preg_replace( '/[^0-9]/', '', $value ), -4 );
				} else {
					$value = self::cut( sanitize_text_field( $value ), 255 );
				}
				$out[ $key ] = $value;
			}
			if ( ! $out ) {
				return true;
			}
			$order_id = (int) $row->order_id;
			$wpdb->update( 'ec_order', $out, array( 'order_id' => $order_id ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET last_updated = NOW() WHERE order_id = %d', $order_id ) );
			self::log( $order_id, 'order-credit-card-update', $out );
			if ( isset( $out['user_email'] ) && (int) $row->user_id > 0 ) {
				wp_cache_delete( 'wpeasycart-order-list-' . (int) $row->user_id, 'wpeasycart-orders' );
			}
			self::changed( $order_id, 'contact' );
			return true;
		}

		/**
		 * Change the customer's note, the PO number, the VAT number or the gift details. Only the keys given change; the PO and
		 * gift columns are written once WP EasyCart's order documents update made them ( wp_easycart_documents::order_columns_ready() ).
		 *
		 * @param int   $order_id Order.
		 * @param array $values   customer_note, po_number, vat_number, gift ( is_gift, message, recipient_email ).
		 * @return true|WP_Error
		 */
		public static function set_details( $order_id, $values ) {
			global $wpdb;
			$row = self::row( $order_id );
			if ( ! $row ) {
				return new WP_Error( 'wp_easycart_order_not_found', __( 'There is no such order.', 'wp-easycart' ) );
			}
			$values  = is_array( $values ) ? $values : array();
			$extras  = class_exists( 'wp_easycart_documents' ) && method_exists( 'wp_easycart_documents', 'order_columns_ready' ) && wp_easycart_documents::order_columns_ready();
			$columns = array();
			if ( array_key_exists( 'customer_note', $values ) && is_scalar( $values['customer_note'] ) ) {
				$columns['order_customer_notes'] = self::cut( sanitize_textarea_field( (string) $values['customer_note'] ), 2000 );
			}
			if ( array_key_exists( 'vat_number', $values ) && is_scalar( $values['vat_number'] ) ) {
				$columns['vat_registration_number'] = self::cut( sanitize_text_field( (string) $values['vat_number'] ), 100 );
			}
			if ( array_key_exists( 'po_number', $values ) && is_scalar( $values['po_number'] ) ) {
				if ( ! $extras ) {
					return new WP_Error( 'wp_easycart_order_columns', __( 'PO numbers need WP EasyCart\'s database update to run first.', 'wp-easycart' ) );
				}
				$columns['po_number'] = self::cut( sanitize_text_field( (string) $values['po_number'] ), 100 );
			}
			if ( array_key_exists( 'gift', $values ) && is_array( $values['gift'] ) ) {
				if ( ! $extras ) {
					return new WP_Error( 'wp_easycart_order_columns', __( 'Gift details need WP EasyCart\'s database update to run first.', 'wp-easycart' ) );
				}
				$gift = $values['gift'];
				if ( array_key_exists( 'message', $gift ) && is_scalar( $gift['message'] ) ) {
					$columns['gift_message'] = self::cut( sanitize_textarea_field( (string) $gift['message'] ), 2000 );
				}
				if ( array_key_exists( 'recipient_email', $gift ) && is_scalar( $gift['recipient_email'] ) ) {
					$email = sanitize_email( (string) $gift['recipient_email'] );
					if ( '' !== trim( (string) $gift['recipient_email'] ) && '' === $email ) {
						return new WP_Error( 'wp_easycart_order_email', __( 'Enter a valid email address.', 'wp-easycart' ), array( 'field' => 'gift.recipient_email' ) );
					}
					$columns['gift_recipient_email'] = $email;
				}
				if ( array_key_exists( 'is_gift', $gift ) ) {
					$columns['is_gift'] = ! empty( $gift['is_gift'] ) ? 1 : 0;
				} elseif ( isset( $columns['gift_message'] ) || isset( $columns['gift_recipient_email'] ) ) {
					$current            = (string) ( isset( $columns['gift_message'] ) ? $columns['gift_message'] : $row->gift_message ) . ( isset( $columns['gift_recipient_email'] ) ? $columns['gift_recipient_email'] : $row->gift_recipient_email );
					$columns['is_gift'] = '' !== trim( $current ) ? 1 : 0;
				}
			}
			if ( ! $columns ) {
				return true;
			}
			$order_id = (int) $row->order_id;
			$wpdb->update( 'ec_order', $columns, array( 'order_id' => $order_id ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET last_updated = NOW() WHERE order_id = %d', $order_id ) );
			self::log( $order_id, self::DETAILS_LOG, array_map( 'strval', $columns ) );
			if ( class_exists( 'wp_easycart_documents' ) && method_exists( 'wp_easycart_documents', 'order_extras' ) ) {
				wp_easycart_documents::order_extras( $order_id, true ); /* forget the order's kept gift and PO details */
			}
			self::changed( $order_id, 'details' );
			return true;
		}

		/**
		 * An order log entry with its meta.
		 *
		 * @param int    $order_id Order.
		 * @param string $key      Log key.
		 * @param array  $meta     key => value.
		 */
		private static function log( $order_id, $key, $meta ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log( order_id, order_log_key ) VALUES( %d, %s )', (int) $order_id, $key ) );
			$log_id = (int) $wpdb->insert_id;
			$meta   = is_array( $meta ) ? $meta : array();
			if ( ! isset( $meta['user'] ) ) {
				$meta['user'] = (string) get_current_user_id();
			}
			foreach ( $meta as $meta_key => $value ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, %s, %s )', $log_id, (int) $order_id, (string) $meta_key, (string) $value ) );
			}
		}

		/**
		 * After a correction: the store's order hook, the records' copy forgotten, and wp_easycart_order_changed.
		 *
		 * @param int    $order_id Order.
		 * @param string $what     billing_address | shipping_address | contact | details | lines ( WP EasyCart PRO ).
		 */
		public static function changed( $order_id, $what ) {
			do_action( 'wpeasycart_order_updated', (int) $order_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP EasyCart's own hook.
			if ( class_exists( 'wp_easycart_records' ) ) {
				wp_easycart_records::forget( (int) $order_id );
			}
			/**
			 * A placed order was corrected: an address, its email addresses, its notes or details, or ( WP EasyCart PRO ) an unpaid
			 * order's lines.
			 *
			 * @since 6.0.7
			 * @param int    $order_id Order.
			 * @param string $what     billing_address | shipping_address | contact | details | lines.
			 */
			do_action( 'wp_easycart_order_changed', (int) $order_id, (string) $what );
		}

		/**
		 * Filter wp_easycart_admin_order_history_entry ( WP EasyCart PRO's order timeline ): the details entry.
		 *
		 * @param array|null $entry Entry so far.
		 * @param string     $key   Order log key.
		 * @param array      $meta  Meta by key.
		 * @return array|null
		 */
		public static function history_entry( $entry, $key = '', $meta = array() ) {
			if ( null !== $entry || self::DETAILS_LOG !== (string) $key ) {
				return $entry;
			}
			$names = array(
				'order_customer_notes'    => __( 'Customer note', 'wp-easycart' ),
				'po_number'               => __( 'PO number', 'wp-easycart' ),
				'vat_registration_number' => __( 'VAT number', 'wp-easycart' ),
				'gift_message'            => __( 'Gift message', 'wp-easycart' ),
				'gift_recipient_email'    => __( 'Gift recipient', 'wp-easycart' ),
			);
			$parts = array();
			foreach ( $names as $column => $name ) {
				if ( is_array( $meta ) && array_key_exists( $column, $meta ) ) {
					$parts[] = esc_html( $name );
				}
			}
			return array(
				'title'    => __( 'Order details updated', 'wp-easycart' ),
				'subtitle' => implode( ' · ', $parts ),
				'icon'     => 'dashicons-edit',
				'category' => 'edits',
			);
		}
	}

	wp_easycart_order_writer::init();

endif;
