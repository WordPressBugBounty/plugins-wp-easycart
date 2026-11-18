<?php
/**
 * WP EasyCart — the shipping abilities for AI assistants ( 6.0.7 ): the orders waiting to ship, tracking numbers, delivered, the
 * packing slip. They run the order screen's own actions ( wp_easycart_admin_order_screen::ship(), wp_easycart_shipments::
 * mark_order_delivered() ), so an order is never marked shipped unpaid and a partner's items are left to the partner. Buying a
 * label costs postage, so it stays with the store owner ( D15 ); the answers link it. The changes here ask the store owner
 * every time in Claude ( D19 ).
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities_orders' ) ) :

	/**
	 * The shipping abilities.
	 */
	class wp_easycart_abilities_orders {

		/**
		 * The definitions ( see wp_easycart_abilities::definitions() ).
		 *
		 * @return array
		 */
		public static function definitions() {
			$orders   = array( 'wpec_orders' );
			$order_id = array(
				'order_id' => array( 'type' => 'integer' ),
			);
			return array(
				'list-orders-to-ship' => array(
					'label'       => __( 'List orders to ship', 'wp-easycart' ),
					'description' => 'Paid orders waiting to ship, oldest first, with who they go to, the shipping chosen, what to pack and each order\'s links ( open it, print its packing slip, buy its label ). Orders the customer collects are listed apart.',
					'category'    => 'wp-easycart-orders',
					'caps'        => $orders,
					'input'       => array(
						'limit' => array( 'type' => 'integer' ),
					),
					'callback'    => array( __CLASS__, 'orders_to_ship' ),
				),
				'add-tracking'        => array(
					'label'       => __( 'Add tracking and mark shipped', 'wp-easycart' ),
					'description' => 'Give an order its tracking number and carrier and mark it shipped, as the order screen\'s Ship order does; email_customer sends the store\'s shipped email. Refused for an unpaid order. An order with more than one package waiting takes a number per package on the order screen: the answer links it.',
					'category'    => 'wp-easycart-orders',
					'kind'        => 'change',
					'ask'         => true,
					'caps'        => $orders,
					'input'       => array(
						'order_id'        => array( 'type' => 'integer' ),
						'tracking_number' => array( 'type' => 'string' ),
						'carrier'         => array(
							'type'        => 'string',
							'description' => 'Such as USPS, UPS, Royal Mail, Canada Post.',
						),
						'email_customer'  => array( 'type' => 'boolean' ),
					),
					'required'    => array( 'order_id', 'tracking_number' ),
					'callback'    => array( __CLASS__, 'add_tracking' ),
				),
				'mark-delivered'      => array(
					'label'       => __( 'Mark an order delivered', 'wp-easycart' ),
					'description' => 'Mark a shipped order delivered, for stores whose carrier tracking doesn\'t say so on its own. Refused for an unpaid, refunded, cancelled or collected order.',
					'category'    => 'wp-easycart-orders',
					'kind'        => 'change',
					'ask'         => true,
					'idempotent'  => true,
					'caps'        => $orders,
					'input'       => $order_id,
					'required'    => array( 'order_id' ),
					'callback'    => array( __CLASS__, 'mark_delivered' ),
				),
				'get-packing-slip'    => array(
					'label'       => __( 'Get a packing slip link', 'wp-easycart' ),
					'description' => 'The link that prints an order\'s packing slip, for the store owner to open while signed in.',
					'category'    => 'wp-easycart-orders',
					'caps'        => $orders,
					'input'       => $order_id,
					'required'    => array( 'order_id' ),
					'callback'    => array( __CLASS__, 'packing_slip' ),
				),
			);
		}

		/**
		 * The orders waiting to ship.
		 *
		 * @param array $in limit.
		 * @return array|WP_Error
		 */
		public static function orders_to_ship( $in ) {
			global $wpdb;
			if ( ! class_exists( 'wp_easycart_admin_order_table' ) || ! method_exists( 'wp_easycart_admin_order_table', 'unfulfilled_where' ) ) {
				return new WP_Error( 'wp_easycart_orders', __( 'The orders list is not available.', 'wp-easycart' ) );
			}
			$limit = isset( $in['limit'] ) ? max( 1, min( 50, (int) $in['limit'] ) ) : 20;
			$where = wp_easycart_admin_order_table::unfulfilled_where() . ( class_exists( 'wp_easycart_staff_locations' ) ? wp_easycart_staff_locations::sql( 'ec_order' ) : '' ); // 6.0.8: only the locations the person works at.
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_order LEFT JOIN ec_orderstatus ON ( ec_orderstatus.status_id = ec_order.orderstatus_id ) WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- unfulfilled_where() is a fixed fragment.
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ec_order.*, ec_orderstatus.is_approved FROM ec_order LEFT JOIN ec_orderstatus ON ( ec_orderstatus.status_id = ec_order.orderstatus_id ) WHERE {$where} ORDER BY ec_order.order_date ASC LIMIT %d", $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
			$ship  = array();
			$pick  = array();
			foreach ( (array) $rows as $order ) {
				$lines = array();
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT title, model_number, quantity, optionitem_name_1, optionitem_name_2, optionitem_name_3, is_download, is_giftcard FROM ec_orderdetail WHERE order_id = %d ORDER BY orderdetail_id', (int) $order->order_id ) ) as $line ) {
					if ( ! empty( $line->is_download ) ) {
						continue;
					}
					$choices = array_filter( array( $line->optionitem_name_1, $line->optionitem_name_2, $line->optionitem_name_3 ) );
					$lines[] = (int) $line->quantity . ' × ' . wp_easycart_abilities_setup::text( $line->title ) . ( $choices ? ' ( ' . wp_easycart_abilities_setup::text( implode( ', ', $choices ) ) . ' )' : '' ) . ( '' !== (string) $line->model_number ? ' [' . $line->model_number . ']' : '' );
				}
				$pickup = function_exists( 'wp_easycart_order_pickup_kind' ) ? (string) wp_easycart_order_pickup_kind( $order ) : '';
				$entry  = array(
					'order_id' => (int) $order->order_id,
					'placed'   => (string) $order->order_date,
					'customer' => wp_easycart_abilities_setup::text( trim( $order->shipping_first_name . ' ' . $order->shipping_last_name ) ),
					'ship_to'  => class_exists( 'wp_easycart_address' ) ? wp_easycart_abilities_setup::text( wp_easycart_address::one_line( $order, 'shipping', array( 'country' => 'always' ) ) ) : '',
					'shipping' => wp_easycart_abilities_setup::text( $order->shipping_method ),
					'pack'     => $lines,
					'links'    => array(
						'order'        => wp_easycart_abilities_store::order_url( $order->order_id ),
						'packing_slip' => class_exists( 'wp_easycart_admin_order_screen' ) ? wp_easycart_admin_order_screen::packing_slip_url( $order->order_id ) : '',
						'buy_label'    => wp_easycart_abilities_store::order_url( $order->order_id ) . '&ecodv2_open=tracking',
					),
				);
				if ( '' !== $pickup ) {
					$entry['pickup'] = $pickup;
					$pick[]          = $entry;
				} else {
					$ship[] = $entry;
				}
			}
			/* translators: 1: orders to ship, 2: orders to collect */
			$summary = sprintf( __( '%1$d orders to ship, %2$d to be collected.', 'wp-easycart' ), count( $ship ), count( $pick ) );
			if ( $total > count( $rows ) ) {
				/* translators: %d: orders waiting in all */
				$summary .= ' ' . sprintf( __( '%d are waiting in all; ask for more with limit.', 'wp-easycart' ), $total );
			}
			return wp_easycart_abilities::answer(
				$summary,
				array(
					'to_ship'    => $ship,
					'to_collect' => $pick,
					'waiting'    => $total,
				),
				array( __( 'Orders to ship', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-orders&subpage=orders' ) )
			);
		}

		/**
		 * Tracking and Shipped.
		 *
		 * @param array $in order_id, tracking_number, carrier, email_customer.
		 * @return array|WP_Error
		 */
		public static function add_tracking( $in ) {
			$order_id = isset( $in['order_id'] ) ? absint( $in['order_id'] ) : 0;
			$tracking = isset( $in['tracking_number'] ) ? trim( sanitize_text_field( (string) $in['tracking_number'] ) ) : '';
			if ( ! $order_id || ! wp_easycart_abilities_store::order_row( $order_id ) ) {
				return new WP_Error( 'wp_easycart_order', __( 'There is no order with that number.', 'wp-easycart' ) );
			}
			if ( '' === $tracking ) {
				return new WP_Error( 'wp_easycart_tracking', __( 'Give the tracking number.', 'wp-easycart' ) );
			}
			$done = wp_easycart_admin_order_screen::ship(
				$order_id,
				array(
					'carrier'  => isset( $in['carrier'] ) ? sanitize_text_field( (string) $in['carrier'] ) : '',
					'tracking' => $tracking,
					'mark'     => true,
					'notify'   => ! empty( $in['email_customer'] ),
				)
			);
			if ( is_wp_error( $done ) ) {
				$data = $done->get_error_data();
				if ( 'packages' === $done->get_error_code() ) {
					return new WP_Error(
						'packages',
						/* translators: %s: the order screen's address */
						sprintf( __( 'This order has more than one package waiting, and each takes its own tracking number. The store owner adds them here: %s', 'wp-easycart' ), is_array( $data ) && ! empty( $data['url'] ) ? $data['url'] : wp_easycart_abilities_store::order_url( $order_id ) . '&ecodv2_open=tracking' )
					);
				}
				return new WP_Error( $done->get_error_code(), wp_easycart_abilities_setup::text( $done->get_error_message() ) );
			}
			$notes = array();
			if ( ! empty( $done['unpaid'] ) ) {
				$notes[] = __( 'The order isn’t paid yet, so it was not marked shipped.', 'wp-easycart' );
			}
			if ( ! empty( $done['partners'] ) ) {
				/* translators: %s: fulfillment partners */
				$notes[] = sprintf( __( 'Still shipping from %s, so the order stays partly shipped.', 'wp-easycart' ), implode( ', ', array_map( 'strval', (array) $done['partners'] ) ) );
			}
			return wp_easycart_abilities::answer(
				wp_easycart_abilities_setup::text( isset( $done['message'] ) ? $done['message'] : __( 'Shipped.', 'wp-easycart' ) ),
				array(
					'order_id' => $order_id,
					'shipped'  => ! empty( $done['status_changed'] ),
					'emailed'  => ! empty( $done['emailed'] ),
					'notes'    => $notes,
				),
				array( __( 'Open the order', 'wp-easycart' ) => wp_easycart_abilities_store::order_url( $order_id ) )
			);
		}

		/**
		 * Delivered.
		 *
		 * @param array $in order_id.
		 * @return array|WP_Error
		 */
		public static function mark_delivered( $in ) {
			$order_id = isset( $in['order_id'] ) ? absint( $in['order_id'] ) : 0;
			if ( ! $order_id || ! wp_easycart_abilities_store::order_row( $order_id ) ) {
				return new WP_Error( 'wp_easycart_order', __( 'There is no order with that number.', 'wp-easycart' ) );
			}
			if ( ! class_exists( 'wp_easycart_shipments' ) || ! method_exists( 'wp_easycart_shipments', 'mark_order_delivered' ) ) {
				return new WP_Error( 'wp_easycart_shipments', __( 'Deliveries are not recorded in this version.', 'wp-easycart' ) );
			}
			$done = wp_easycart_shipments::mark_order_delivered( $order_id );
			if ( is_wp_error( $done ) ) {
				return new WP_Error( $done->get_error_code(), wp_easycart_abilities_setup::text( $done->get_error_message() ) );
			}
			return wp_easycart_abilities::answer(
				/* translators: %d: order number */
				sprintf( __( 'Order %d is marked delivered.', 'wp-easycart' ), $order_id ),
				array(
					'order_id'  => $order_id,
					'delivered' => ! empty( $done['delivered'] ),
				),
				array( __( 'Open the order', 'wp-easycart' ) => wp_easycart_abilities_store::order_url( $order_id ) )
			);
		}

		/**
		 * The packing slip link.
		 *
		 * @param array $in order_id.
		 * @return array|WP_Error
		 */
		public static function packing_slip( $in ) {
			$order_id = isset( $in['order_id'] ) ? absint( $in['order_id'] ) : 0;
			if ( ! $order_id || ! wp_easycart_abilities_store::order_row( $order_id ) ) {
				return new WP_Error( 'wp_easycart_order', __( 'There is no order with that number.', 'wp-easycart' ) );
			}
			return wp_easycart_abilities::answer(
				/* translators: %d: order number */
				sprintf( __( 'Order %d’s packing slip. The link works for the store owner signed in to WordPress.', 'wp-easycart' ), $order_id ),
				array( 'order_id' => $order_id ),
				array( __( 'Print the packing slip', 'wp-easycart' ) => wp_easycart_admin_order_screen::packing_slip_url( $order_id ) )
			);
		}
	}

endif;
