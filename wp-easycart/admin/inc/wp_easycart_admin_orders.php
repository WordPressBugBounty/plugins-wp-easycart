<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_orders' ) ) :

	final class wp_easycart_admin_orders {

		protected static $_instance = null;

		public $order_details;

		public $orders_list_file;
		public $export_orders_csv;
		public $export_orders_stamps_csv;

		public static function instance() {
			if ( is_null( self::$_instance ) ) {
				self::$_instance = new self();
			}
			return self::$_instance;
		}

		public function __construct() { 
			$this->orders_list_file = EC_PLUGIN_DIRECTORY . '/admin/template/orders/orders/order-list.php';
			$this->export_orders_csv = apply_filters( 'wpeasycart_admin_order_export_file', EC_PLUGIN_DIRECTORY . '/admin/template/exporters/export-orders-csv.php' );
			$this->export_orders_stamps_csv = apply_filters( 'wpeasycart_admin_order_stamps_export_file', EC_PLUGIN_DIRECTORY . '/admin/template/exporters/export-orders-stamps-csv.php' );
			add_filter( 'wp_easycart_admin_success_messages', array( $this, 'add_success_messages' ) );
			add_filter( 'wp_easycart_admin_error_messages', array( $this, 'add_failure_messages' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_delete_order' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_bulk_delete_order' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_bulk_mark_viewed_order' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_bulk_mark_not_viewed_order' ) );	
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_mark_all_viewed_order' ) );	
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_mark_all_not_viewed_order' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_export_orders' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_export_orders_stamps' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_resend_email_receipt' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_resend_email_invoice' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_print_receipts' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_print_packing_slips' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_send_order_shipped_email' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_update_order_status' ) );
			add_action( 'wp_easycart_admin_order_details_left_content_end', array( $this, 'print_order_history' ) );
		}
		
		public function print_order_history( ){
			include( EC_PLUGIN_DIRECTORY . '/admin/template/orders/orders/order-history.php' );
		}

		public function process_delete_order() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'delete-order' == $_GET['ec_admin_form_action'] && isset( $_GET['order_id'] ) && ! isset( $_GET['bulk'] ) ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-action-delete-order' ) ) {
					$result = $this->delete_order();
					wp_easycart_admin()->redirect( 'wp-easycart-orders', 'orders', $result );
				}
			}
		}

		public function process_bulk_delete_order() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'delete-order' == $_GET['ec_admin_form_action'] && ! isset( $_GET['order_id'] ) && isset( $_GET['bulk'] ) ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'orders' : '' ) ) ) {
					$result = $this->bulk_delete_order();
					wp_easycart_admin()->redirect( 'wp-easycart-orders', 'orders', $result );
				}
			}
		}

		public function process_bulk_mark_viewed_order() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'mark-orders-viewed' == $_GET['ec_admin_form_action'] && isset( $_GET['bulk'] ) ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'orders' : '' ) ) ) {
					$result = $this->bulk_mark_order_viewed();
					wp_easycart_admin()->redirect( 'wp-easycart-orders', 'orders', $result );
				}
			}
		}

		public function process_bulk_mark_not_viewed_order() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'mark-orders-not-viewed' == $_GET['ec_admin_form_action'] && isset( $_GET['bulk'] ) ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'orders' : '' ) ) ) {
					$result = $this->bulk_mark_order_not_viewed();
					wp_easycart_admin()->redirect( 'wp-easycart-orders', 'orders', $result );
				}
			}
		}

		public function process_mark_all_viewed_order() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'mark-all-orders-viewed' == $_GET['ec_admin_form_action'] ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'orders' : '' ) ) ) {
					$result = $this->mark_all_order_viewed();
					wp_easycart_admin()->redirect( 'wp-easycart-orders', 'orders', $result );
				}
			}
		}

		public function process_mark_all_not_viewed_order() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'mark-all-orders-not-viewed' == $_GET['ec_admin_form_action'] ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'orders' : '' ) ) ) {
					$result = $this->mark_all_order_not_viewed();
					wp_easycart_admin()->redirect( 'wp-easycart-orders', 'orders', $result );
				}
			}
		}

		public function process_export_orders() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && ( 'export-orders-csv' == $_GET['ec_admin_form_action'] || 'export-orders-csv-all' == $_GET['ec_admin_form_action'] ) ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'orders' : '' ) ) ) {
					include( $this->export_orders_csv );
					die();
				}
			}
		}

		public function process_export_orders_stamps() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && ( 'export-orders-stamps-csv' == $_GET['ec_admin_form_action'] || 'export-orders-stamps-csv-all' == $_GET['ec_admin_form_action'] ) ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'orders' : '' ) ) ) {
					include( $this->export_orders_stamps_csv );
					die();
				}
			}
		}

		public function process_resend_email_receipt() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'resend-email' == $_GET['ec_admin_form_action'] ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'orders' : '' ) ) ) {
					$result = $this->resend_receipts();
					wp_easycart_admin()->redirect( 'wp-easycart-orders', 'orders', $result );
				}
			}
		}

		public function process_resend_email_invoice() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'resend-invoice' == $_GET['ec_admin_form_action'] ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'orders' : '' ) ) ) {
					$result = $this->resend_invoices();
					wp_easycart_admin()->redirect( 'wp-easycart-orders', 'orders', $result );
				}
			}
		}

		public function process_print_receipts() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'print-receipt' == $_GET['ec_admin_form_action'] ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'orders' : '' ) ) ) {
					$this->print_receipts();
					die();
				}
			}
		}

		public function process_print_packing_slips() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'print-packing-slip' == $_GET['ec_admin_form_action'] ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'orders' : '' ) ) ) {
					$this->print_packing_slips();
					die();
				}
			}
		}

		public function process_send_order_shipped_email() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'send-shipped-email' == $_GET['ec_admin_form_action'] ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'orders' : '' ) ) ) {
					$result = $this->send_order_shipped_emails();
					wp_easycart_admin()->redirect( 'wp-easycart-orders', 'orders', $result );
				}
			}
		}

		public function process_update_order_status() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
				return;
			}

			if ( isset( $_GET['ec_admin_form_action'] ) && 'change-order-status' == $_GET['ec_admin_form_action'] ) {
				if ( wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-' . ( ( isset( $_GET['subpage'] ) ) ? 'orders' : '' ) ) ) {
					$result = $this->bulk_update_order_status();
					wp_easycart_admin()->redirect( 'wp-easycart-orders', 'orders', $result );
				}
			}
		}

		public function add_success_messages( $messages ) {
			if ( isset( $_GET['success'] ) && 'order-updated' == $_GET['success'] ) {
				$messages[] = __( 'Order(s) successfully updated', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'order-deleted' == $_GET['success'] ) {
				$messages[] = __( 'Order(s) successfully deleted', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'order-viewed' == $_GET['success'] ) {
				$messages[] = __( 'Order(s) marked as viewed', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'order-not-viewed' == $_GET['success'] ) {
				$messages[] = __( 'Order(s) marked as NOT viewed', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'receipt-sent' == $_GET['success'] ) {
				$messages[] = __( 'Order(s) receipt was resent to the customer(s)', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'shipping-email-sent' == $_GET['success'] ) {
				$messages[] = __( 'Shipping email(s) were sent to the customer(s)', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'order-status-updated' === $_GET['success'] ) {
				/* 6.0.2: Change Order Status in bulk says what it did. */
				// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only counts for the notice after the bulk action's redirect.
				$changed   = isset( $_GET['status_changed'] ) ? absint( $_GET['status_changed'] ) : 0;
				$unchanged = isset( $_GET['status_unchanged'] ) ? absint( $_GET['status_unchanged'] ) : 0;
				// phpcs:enable WordPress.Security.NonceVerification.Recommended
				/* translators: %d: number of orders. */
				$message = sprintf( _n( '%d order moved to the new status.', '%d orders moved to the new status.', $changed, 'wp-easycart' ), $changed );
				if ( $unchanged > 0 ) {
					/* translators: %d: number of orders. */
					$message .= ' ' . sprintf( _n( '%d already had it and was left as is.', '%d already had it and were left as is.', $unchanged, 'wp-easycart' ), $unchanged );
				}
				$messages[] = $message;
			}
			return $messages;
		}

		public function add_failure_messages( $messages ) {
			if ( isset( $_GET['error'] ) && 'order-updated-error' == $_GET['error'] ) {
				$messages[] = __( 'Order failed to update', 'wp-easycart' );
			} else if ( isset( $_GET['error'] ) && 'order-deleted-error' == $_GET['error'] ) {
				$messages[] = __( 'Order failed to delete', 'wp-easycart' );
			} else if ( isset( $_GET['error'] ) && 'order-viewed-error' == $_GET['error'] ) {
				$messages[] = __( 'Order failed to mark as viewed', 'wp-easycart' );
			} else if ( isset( $_GET['error'] ) && 'order-duplicate' == $_GET['error'] ) {
				$messages[] = __( 'Order failed to create due to duplicate', 'wp-easycart' );
			}
			return $messages;
		}

		public function load_orders_list() {
			if ( isset( $_GET['ec_admin_form_action'] ) && ( ( isset( $_GET['order_id'] ) && 'edit' == $_GET['ec_admin_form_action'] ) || 'add-new' == $_GET['ec_admin_form_action'] ) ) {
				include( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_details_orders.php' );
				$this->order_details = new wp_easycart_admin_details_orders();
				$this->order_details->output( sanitize_key( $_GET['ec_admin_form_action'] ) );
			} else {
				include( $this->orders_list_file );
			}
		}

		public function update_notes() {
			global $wpdb;

			$order_id = (int) $_POST['order_id'];
			$order_customer_notes = sanitize_textarea_field( wp_unslash( $_POST['order_customer_notes'] ) );
			
			do_action( 'wpeasycart_admin_order_customer_notes_update', $order_id, $order_customer_notes );

			$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET order_customer_notes = %s, last_updated = NOW() WHERE order_id = %d', $order_customer_notes, $order_id ) );
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log( order_id, order_log_key ) VALUES( %d, "order-customer-notes-update" )', $order_id ) );
			$order_log_id = $wpdb->insert_id;
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, "order_customer_notes", %s )', $order_log_id, $order_id, $order_customer_notes ) );

			do_action( 'wpeasycart_order_updated', $order_id );
		}

		public function update_orderstatus() {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- the AJAX wrapper verified the order screen's nonce ( verify_access ).
			$order_id       = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
			$orderstatus_id = isset( $_POST['orderstatus_id'] ) ? (int) $_POST['orderstatus_id'] : 0;
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			return $this->set_order_status( $order_id, $orderstatus_id );
		}

		/**
		 * Move an order to another status: stock taken when it becomes approved, the order log, and the status hooks. Nothing
		 * happens when the order already has that status ( 6.0.2: choosing it again used to run every hook again, lowering the
		 * customer's lifetime spend twice for Refunded, or marking the order paid twice ), or when another request moved the
		 * order first.
		 *
		 * 6.0.4: wpeasycart_order_paid fires when the order moves from a status that does not count as paid to one that does,
		 * whatever the status ( it fired for 3, 6, 10 and 15 only, also when the order was paid already ).
		 *
		 * @since 6.0.2 ( the body of update_orderstatus() )
		 * @param int $order_id       Order.
		 * @param int $orderstatus_id Status.
		 * @return array|WP_Error changed ( bool ), previous ( status id ).
		 */
		public function set_order_status( $order_id, $orderstatus_id ) {
			global $wpdb;

			$order_id       = (int) $order_id;
			$orderstatus_id = (int) $orderstatus_id;

			/* Check for Applicable Stock Adjustments */
			$order = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_order.*, ec_orderstatus.is_approved FROM ec_order LEFT JOIN ec_orderstatus ON ec_orderstatus.status_id = ec_order.orderstatus_id WHERE ec_order.order_id = %d', $order_id ) );
			$orderstatus = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_orderstatus.* FROM ec_orderstatus WHERE ec_orderstatus.status_id = %d', $orderstatus_id ) );
			if ( ! $order ) {
				return new WP_Error( 'order', __( 'The order could not be found.', 'wp-easycart' ) );
			}
			if ( ! $orderstatus ) {
				return new WP_Error( 'status', __( 'That order status no longer exists. Reload the page and choose another.', 'wp-easycart' ) );
			}
			if ( (int) $order->orderstatus_id === $orderstatus_id ) {
				return array(
					'changed'  => false,
					'previous' => $orderstatus_id,
				);
			}
			/* 6.0.2: the move is made only from the status read above, so of two requests at once ( a double click, a pay link
			   paying while staff set a paid status ) only one moves the order, takes its stock and fires the hooks. */
			$moved = $wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET orderstatus_id = %d, last_updated = NOW() WHERE order_id = %d AND orderstatus_id = %d', $orderstatus_id, $order_id, (int) $order->orderstatus_id ) );
			if ( 1 !== (int) $moved ) {
				return array(
					'changed'  => false,
					'previous' => (int) $order->orderstatus_id,
				);
			}
			if ( ! $order->is_approved && $orderstatus->is_approved && class_exists( 'wp_easycart_order_pay' ) ) { // Take out of stock
				/* 6.0.2 bug round 14: one way to take an order's stock ( wp_easycart_order_pay::take_stock(): each line not yet
				   adjusted is claimed first, so only one request takes it ), shared with pay links, Mark as paid, New order and
				   the order screen's Take stock now. */
				/* translators: %d: order number. */
				wp_easycart_order_pay::take_stock( $order_id, sprintf( __( 'Order #%d approved', 'wp-easycart' ), $order_id ) );
			}
			/* END Stock Adjustment Check */
			do_action( 'wpeasycart_order_status_update', $order_id, $orderstatus_id, ( $order ? (int) $order->orderstatus_id : 0 ) ); /* 6.0.2: the status before */
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log( order_id, order_log_key ) VALUES( %d, "order-status-update" )', $order_id ) );
			$order_log_id = $wpdb->insert_id;
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, "orderstatus_id", %s )', $order_log_id, $order_id, $orderstatus_id ) );

			/* 6.0.4: paid is announced on the move that makes the order paid ( the one that takes its stock above ), for every
			   paid status: a bank transfer moved straight to Shipped, Ready for pickup or a custom paid status is announced
			   too, and a move from one paid status to another ( Card Approved to Order Confirmed ) no longer announces it again. */
			if ( ! $order->is_approved && $orderstatus->is_approved ) {
				do_action( 'wpeasycart_order_paid', $order_id );
			}
			if ( '2' == $orderstatus_id ) {
				do_action( 'wpeasycart_order_shipped', $order_id );
			} else if ( '16' == $orderstatus_id ) {
				do_action( 'wpeasycart_full_order_refund', $order_id );
			} else if ( '17' == $orderstatus_id ) {
				/* 6.0.2: every path passes three arguments. Only the status changed here, so nothing was refunded now ( 0 ). */
				do_action( 'wpeasycart_partial_order_refund', $order_id, 0, (float) $order->refund_total );
			}
			do_action( 'wpeasycart_order_updated', $order_id );
			return array(
				'changed'  => true,
				'previous' => (int) $order->orderstatus_id,
			);
		}

		/**
		 * Save the order's weight, gift card, coupon code and pinned note.
		 *
		 * @since 6.0.2 Saves only the fields posted: the order screen has no weight field, and posting its absent value
		 *              blanked the order's weight on every pinned note or shipping details save.
		 * @return int The order.
		 */
		public function update_order_info() {
			global $wpdb;

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ec_admin_ajax_edit_order_info() verified the request.
			$order_id = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
			$values   = array();
			foreach ( array( 'order_weight', 'giftcard_id', 'promo_code', 'order_notes' ) as $key ) {
				if ( isset( $_POST[ $key ] ) ) {
					$values[ $key ] = ( 'order_notes' === $key ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
				}
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( ! $order_id || ! $values ) {
				return $order_id;
			}

			$wpdb->update( 'ec_order', $values, array( 'order_id' => $order_id ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET last_updated = NOW() WHERE order_id = %d', $order_id ) );
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log( order_id, order_log_key ) VALUES( %d, "order-info-update" )', $order_id ) );
			$order_log_id = $wpdb->insert_id;
			foreach ( $values as $key => $value ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, %s, %s )', $order_log_id, $order_id, $key, $value ) );
			}

			do_action( 'wpeasycart_order_updated', $order_id );
			return $order_id;
		}

		public function update_shipping_method_info() {
			global $wpdb;

			$order_id = (int) $_POST['order_id'];
			$use_expedited_shipping = ( isset( $_POST['use_expedited_shipping'] ) && $_POST['use_expedited_shipping'] == '1' ) ? 1 : 0;
			$shipping_method = sanitize_text_field( wp_unslash( $_POST['shipping_method'] ) );
			$shipping_carrier = sanitize_text_field( wp_unslash( $_POST['shipping_carrier'] ) );
			$tracking_number = sanitize_text_field( wp_unslash( $_POST['tracking_number'] ) );

			/* 6.0.2: a changed tracking number or carrier goes through the order screen's set_tracking(), as Quick edit does: a
			   first number is recorded on the order's package, a correction also corrects the store's package that carried the
			   old one ( My Account and the shipped email list the packages' numbers ). It fires the hook and writes the log. */
			$current = $wpdb->get_row( $wpdb->prepare( 'SELECT shipping_carrier, tracking_number FROM ec_order WHERE order_id = %d', $order_id ) );
			if ( $current && class_exists( 'wp_easycart_admin_order_screen' ) && method_exists( 'wp_easycart_admin_order_screen', 'set_tracking' ) && ( trim( (string) $current->tracking_number ) !== trim( $tracking_number ) || trim( (string) $current->shipping_carrier ) !== trim( $shipping_carrier ) ) ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET use_expedited_shipping = %d, shipping_method = %s, last_updated = NOW() WHERE order_id = %d', $use_expedited_shipping, $shipping_method, $order_id ) );
				if ( wp_easycart_admin_order_screen::set_tracking( $order_id, $shipping_carrier, $tracking_number ) ) {
					return;
				}
			}

			do_action( 'wpeasycart_tracking_info_update', $order_id, $use_expedited_shipping, $shipping_method, $shipping_carrier, $tracking_number );

			$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET use_expedited_shipping = %d, shipping_method = %s, shipping_carrier = %s, tracking_number = %s, last_updated = NOW() WHERE order_id = %d', $use_expedited_shipping, $shipping_method, $shipping_carrier, $tracking_number, $order_id ) );
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log( order_id, order_log_key ) VALUES( %d, "order-shipping-method-update" )', $order_id ) );
			$order_log_id = $wpdb->insert_id;
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, "use_expedited_shipping", %s )', $order_log_id, $order_id, $use_expedited_shipping ) );
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, "shipping_method", %s )', $order_log_id, $order_id, $shipping_method ) );
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, "shipping_carrier", %s )', $order_log_id, $order_id, $shipping_carrier ) );
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, "tracking_number", %s )', $order_log_id, $order_id, $tracking_number ) );

			do_action( 'wpeasycart_order_updated', $order_id );
		}

		/**
		 * The order shipped email's HTML, without sending it ( the send, Settings › Documents previews, the send dialog ).
		 *
		 * @since 6.0.1
		 * @param int    $order_id       Order.
		 * @param string $trackingnumber Tracking number.
		 * @param string $shipcarrier    Carrier.
		 * @param array  $args           document_fields ( a resolved shipping profile; default = the store's default profile ),
		 *                               items ( orderdetail ids in this shipment; the rest are listed as to follow ).
		 * @return string '' when the order does not exist.
		 */
		public function render_shipping_email( $order_id, $trackingnumber, $shipcarrier, $args = array() ) {
			global $wpdb;

			$order = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_order.*, billing_country.name_cnt AS billing_country_name, shipping_country.name_cnt AS shipping_country_name FROM ec_order LEFT JOIN ec_country AS billing_country ON billing_country.iso2_cnt = ec_order.billing_country LEFT JOIN ec_country AS shipping_country ON shipping_country.iso2_cnt = ec_order.shipping_country WHERE order_id = %d', $order_id ) );
			if ( ! $order ) {
				return '';
			}
			$orderdetails = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_orderdetail.* FROM ec_orderdetail WHERE order_id = %d ORDER BY product_id', $order_id ) );
			$email_logo_url = get_option( 'ec_option_email_logo' );
			$orderfromemail = stripslashes( get_option( 'ec_option_order_from_email' ) );

			$args            = is_array( $args ) ? $args : array();
			$document_fields = ( isset( $args['document_fields'] ) && is_array( $args['document_fields'] ) ) ? $args['document_fields'] : ( class_exists( 'wp_easycart_documents' ) ? wp_easycart_documents::resolve( 'shipping', '', array(), (int) $order_id ) : null );
			$document_held_back = array();
			$ship_items = isset( $args['items'] ) ? array_filter( array_map( 'intval', (array) $args['items'] ) ) : array();
			if ( $ship_items ) {
				$in_box = array();
				foreach ( (array) $orderdetails as $detail ) {
					if ( in_array( (int) $detail->orderdetail_id, $ship_items, true ) ) {
						$in_box[] = $detail;
					} else {
						$document_held_back[] = $detail;
					}
				}
				if ( $in_box ) {
					$orderdetails = $in_box;
				} else {
					$document_held_back = array();
				}
			}

			$storepageid = get_option('ec_option_storepage');
			if ( function_exists( 'icl_object_id' ) ) {
				$storepageid = icl_object_id( $storepageid, 'page', true, ICL_LANGUAGE_CODE );
			}
			$store_page = get_permalink( $storepageid );
			if ( class_exists( "WordPressHTTPS" ) && isset( $_SERVER['HTTPS'] ) ) {
				$https_class = new WordPressHTTPS();
				$store_page = $https_class->makeUrlHttps( $store_page );
			}

			if ( substr_count( $store_page, '?' ) ) {
				$permalink_divider = "&";
			} else {
				$permalink_divider = "?";
			}

			ob_start();
			wp_easycart_order_currency::push( (int) $order_id ); /* 6.0.5: the order's currency */
			if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_shipping_email.php' ) ) {
				include EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_shipping_email.php';
			} else {
				include EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_shipping_email.php';
			}
			$html = (string) ob_get_clean();
			wp_easycart_order_currency::pop();
			return $html;
		}

		/**
		 * One recipient's attachments for the order shipped email, through ec_email so a queued retry can build them again.
		 *
		 * @since 6.0.1
		 * @param int    $order_id  Order.
		 * @param string $recipient customer | admin.
		 * @param array  $args      Per-send choices.
		 * @return array
		 */
		private static function shipping_attachments( $order_id, $recipient, $args ) {
			if ( class_exists( 'ec_email' ) && method_exists( 'ec_email', 'attachments' ) ) {
				return (array) ec_email::attachments( 'wp_easycart_shipping_email_attachments', array(), (int) $order_id, $recipient, $args );
			}
			return (array) apply_filters( 'wp_easycart_shipping_email_attachments', array(), (int) $order_id, $recipient, $args );
		}

		/**
		 * @since 6.0.0 $recipients: send to these addresses only ( order screen send dialog ), without the store copy.
		 * @since 6.0.1 $args: per-send choices ( see render_shipping_email(), plus what the send dialog passes on to the
		 *              wp_easycart_shipping_email_attachments filter ). Sends with the store's email method like the receipt
		 *              ( the wpeasycart_email_method filter and custom senders were skipped before ), and logs as a shipped email.
		 */
		public function send_customer_shipping_email( $order_id, $trackingnumber, $shipcarrier, $recipients = null, $args = array() ) {
			global $wpdb;
			$args    = is_array( $args ) ? $args : array();
			$message = $this->render_shipping_email( $order_id, $trackingnumber, $shipcarrier, $args );
			if ( '' === $message ) {
				return;
			}
			$order   = $wpdb->get_results( $wpdb->prepare( 'SELECT order_id, user_email, email_other FROM ec_order WHERE order_id = %d', $order_id ) );
			$subject = (string) apply_filters( 'wp_easycart_shipping_email_subject', wp_easycart_language()->get_text( 'ec_shipping_email', 'shipping_email_title' ) . ' ' . $order_id, (int) $order_id );
			$message = (string) apply_filters( 'wp_easycart_shipping_email_content', $message, (int) $order_id, $args );

			$headers = array( );
			$headers[] = 'MIME-Version: 1.0';
			$headers[] = 'Content-Type: text/html; charset=utf-8';
			$headers[] = 'From: ' . stripslashes( get_option( 'ec_option_order_from_email' ) );
			$headers[] = 'Reply-To: ' . stripslashes( get_option( 'ec_option_order_from_email' ) );
			$headers[] = 'X-Mailer: PHP/' . phpversion();

			$admin_email = stripslashes( get_option( 'ec_option_bcc_email_addresses' ) );

			/**
			 * Files attached to one recipient's copy of the order shipped email ( WP EasyCart PRO adds the packing slip PDF ).
			 *
			 * @since 6.0.1
			 * @param array  $files     Absolute file paths.
			 * @param int    $order_id  Order.
			 * @param string $recipient 'customer' | 'admin'.
			 * @param array  $args      Per-send choices from the admin send dialog.
			 */
			$customer_files = self::shipping_attachments( $order_id, 'customer', $args );
			if ( class_exists( 'ec_email' ) ) {
				ec_email::context( 'order_shipped', $order_id );
			}

			if ( is_array( $recipients ) ) {
				ec_orderdisplay::send_to_recipients( $recipients, $subject, $message, $headers, $customer_files );
				if ( class_exists( 'ec_email' ) ) {
					ec_email::context( null );
				}
				self::log_email_sent( $order_id, 'order-shipping-email', $recipients, $args );
				return;
			}

			$method = apply_filters( 'wpeasycart_email_method', get_option( 'ec_option_use_wp_mail' ) );
			if ( '1' == $method ) {
				wp_mail( $order[0]->user_email, $subject, $message, $headers, $customer_files );
				if ( '' != $order[0]->email_other ) {
					wp_mail( $order[0]->email_other, $subject, $message, $headers, $customer_files );
				}
				/* The store copy's files are asked for after the customer's copies went out ( the queue records each send's files as it happens ). */
				$admin_files = self::shipping_attachments( $order_id, 'admin', $args );
				wp_mail( $admin_email, $subject, $message, $headers, $admin_files );
			} else if ( '0' == $method ) {
				$mailer = new wpeasycart_mailer();
				$mailer->send_order_email( $order[0]->user_email, $subject, $message, $customer_files );
				if ( '' != $order[0]->email_other ) {
					$mailer->send_order_email( $order[0]->email_other, $subject, $message, $customer_files );
				}
				$admin_files = self::shipping_attachments( $order_id, 'admin', $args );
				$mailer->send_order_email( $admin_email, $subject, $message, $admin_files );
			} else {
				do_action( 'wpeasycart_custom_order_email', stripslashes( get_option( 'ec_option_order_from_email' ) ), $order[0]->user_email, $admin_email, $subject, $message, $customer_files );
				if ( '' != $order[0]->email_other ) {
					do_action( 'wpeasycart_custom_order_email', stripslashes( get_option( 'ec_option_order_from_email' ) ), $order[0]->email_other, $admin_email, $subject, $message, $customer_files );
				}
			}
			if ( class_exists( 'ec_email' ) ) {
				ec_email::context( null );
			}
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log( order_id, order_log_key ) VALUES( %d, "order-shipping-email" )', $order_id ) );
			$order_log_id = $wpdb->insert_id;
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, "email", %s )', $order_log_id, $order_id, $order[0]->user_email ) );
			if ( '' != $order[0]->email_other ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, "email_other", %s )', $order_log_id, $order_id, $order[0]->email_other ) );
			}
			self::log_email_extras( $order_log_id, $order_id, 'order-shipping-email', $args );
		}

		/**
		 * @since 6.0.1 The order, its lines and its downloads are kept for 15 minutes so the list can offer an Undo.
		 */
		public function delete_order() {
			global $wpdb;

			$order_id = (int) $_GET['order_id'];
			$snapshot = self::order_snapshot( array( $order_id ) );
			do_action( 'wpeasycart_order_deleting', $order_id );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_order WHERE order_id = %d', $order_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_orderdetail WHERE order_id = %d', $order_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_download WHERE order_id = %d', $order_id ) );
			self::delete_order_parts( $order_id );
			do_action( 'wpeasycart_order_deleted', $order_id );
			if ( function_exists( 'wp_easycart_refresh_user_history' ) && ! empty( $snapshot['orders'][0]['user_id'] ) ) {
				wp_easycart_refresh_user_history( $snapshot['orders'][0]['user_id'] );
			}

			$result = array( 'success' => 'order-deleted' );
			if ( $snapshot['orders'] && class_exists( 'wp_easycart_admin_undo' ) ) {
				$result['undo'] = wp_easycart_admin_undo::store( 'order', $snapshot );
			}
			return $result;
		}

		/**
		 * Every row these orders own, ready to be written back.
		 *
		 * @since 6.0.1
		 * @param array $order_ids Order ids.
		 * @return array
		 */
		public static function order_snapshot( $order_ids ) {
			global $wpdb;
			$snapshot = array( 'orders' => array(), 'details' => array(), 'downloads' => array() );
			$parts    = self::order_parts();
			foreach ( array_keys( $parts ) as $part ) {
				$snapshot[ $part ] = array();
			}
			foreach ( (array) $order_ids as $order_id ) {
				$order_id = (int) $order_id;
				if ( ! $order_id ) {
					continue;
				}
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_order WHERE order_id = %d', $order_id ), ARRAY_A );
				if ( ! $row ) {
					continue;
				}
				$snapshot['orders'][]    = $row;
				$snapshot['details']     = array_merge( $snapshot['details'], (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_orderdetail WHERE order_id = %d', $order_id ), ARRAY_A ) );
				$snapshot['downloads']   = array_merge( $snapshot['downloads'], (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_download WHERE order_id = %d', $order_id ), ARRAY_A ) );
				foreach ( $parts as $part => $table ) {
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table comes from order_parts(), a fixed list.
					$snapshot[ $part ] = array_merge( $snapshot[ $part ], (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE order_id = %d", $order_id ), ARRAY_A ) );
				}
			}
			return $snapshot;
		}

		/**
		 * The other tables that hold rows of an order and go with it when it is deleted: its packages and shipments, fees,
		 * checkout answers and tags. Only the tables this store's database has ( some arrive with a database update ). Before
		 * 6.0.2 they stayed behind, and a later order that took the same number ( MySQL can hand out a deleted order's number
		 * again after a restart ) showed them.
		 *
		 * @since 6.0.2
		 * @return array Snapshot key => table.
		 */
		public static function order_parts() {
			static $parts = null;
			global $wpdb;
			if ( null === $parts ) {
				$parts = array();
				foreach ( array(
					'shipments'    => 'ec_order_shipment',
					'fees'         => 'ec_order_fee',
					'fields'       => 'ec_order_field',
					'forms'        => 'ec_order_form', /* 6.0.8: each line's product form and entry ( its answers are fields ) */
					'tags'         => 'ec_order_tag_item',
					'transactions' => 'ec_order_transaction', /* 6.0.2: payments and refunds ( Reports ) */
				) as $part => $table ) {
					if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
						$parts[ $part ] = $table;
					}
				}
			}
			return $parts;
		}

		/**
		 * Delete an order's rows in the order_parts() tables.
		 *
		 * @since 6.0.2
		 * @param int $order_id Order.
		 */
		public static function delete_order_parts( $order_id ) {
			global $wpdb;
			foreach ( self::order_parts() as $table ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table comes from order_parts(), a fixed list.
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE order_id = %d", (int) $order_id ) );
			}
		}

		/**
		 * Filter: wp_easycart_admin_undo_restore_order. Writes the rows back exactly as they were, ids included.
		 *
		 * @since 6.0.1
		 * @param mixed $result   Null until something handles it.
		 * @param array $snapshot From order_snapshot().
		 * @return string|WP_Error
		 */
		public static function restore_orders( $result, $snapshot ) {
			global $wpdb;
			if ( empty( $snapshot['orders'] ) ) {
				return new WP_Error( 'empty', __( 'There is nothing to put back.', 'wp-easycart' ) );
			}
			$restored = 0;
			foreach ( $snapshot['orders'] as $row ) {
				if ( $wpdb->get_var( $wpdb->prepare( 'SELECT order_id FROM ec_order WHERE order_id = %d', (int) $row['order_id'] ) ) ) {
					continue; /* already back */
				}
				$wpdb->insert( 'ec_order', $row );
				$restored++;
				do_action( 'wpeasycart_order_restored', (int) $row['order_id'] );
			}
			/* 6.0.2: and the order's packages, fees, checkout answers and tags ( snapshots from 6.0.1 have none ). */
			foreach ( array_merge( array( 'details' => 'ec_orderdetail', 'downloads' => 'ec_download' ), self::order_parts() ) as $part => $table ) {
				foreach ( isset( $snapshot[ $part ] ) ? (array) $snapshot[ $part ] : array() as $row ) {
					$wpdb->insert( $table, $row );
				}
			}
			wp_cache_flush();
			if ( function_exists( 'wp_easycart_refresh_user_history' ) ) {
				wp_easycart_refresh_user_history( wp_list_pluck( $snapshot['orders'], 'user_id' ) );
			}
			/* translators: %d: number of orders put back. */
			return sprintf( _n( '%d order restored.', '%d orders restored.', $restored, 'wp-easycart' ), $restored );
		}

		/**
		 * @since 6.0.1 Snapshots every order first so the list can offer one Undo for the whole batch.
		 */
		public function bulk_delete_order() {
			global $wpdb;
			$bulk_ids = (array) $_GET['bulk']; // XSS OK. Forced array and each item sanitized.
			$snapshot = self::order_snapshot( $bulk_ids );

			foreach ( $bulk_ids as $bulk_id ) {
				do_action( 'wpeasycart_order_deleting', (int) $bulk_id );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_order WHERE order_id = %d', (int) $bulk_id ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_orderdetail WHERE order_id = %d', (int) $bulk_id ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_download WHERE order_id = %d', (int) $bulk_id ) );
				self::delete_order_parts( (int) $bulk_id );
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log( order_id, order_log_key ) VALUES( %d, "order-deleted" )', (int) $bulk_id ) );
				do_action( 'wpeasycart_order_deleted', (int) $bulk_id );
			}
			if ( function_exists( 'wp_easycart_refresh_user_history' ) ) {
				wp_easycart_refresh_user_history( wp_list_pluck( $snapshot['orders'], 'user_id' ) );
			}

			$result = array( 'success' => 'order-deleted' );
			if ( $snapshot['orders'] && class_exists( 'wp_easycart_admin_undo' ) ) {
				$result['undo'] = wp_easycart_admin_undo::store( 'order', $snapshot );
			}
			return $result;
		}

		/**
		 * Change Order Status in bulk.
		 *
		 * @since 6.0.2 Each order goes through set_order_status(), as on the order screen ( stock taken when an order becomes
		 *              paid; the paid, shipped and refund hooks ), and an order already in that status is left alone. The
		 *              redirect says how many changed ( status_changed, status_unchanged ).
		 */
		public function bulk_update_order_status() {
			$bulk_ids       = array_filter( array_map( 'intval', (array) $_GET['bulk'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- process_update_order_status() verified the bulk nonce; each id is cast to int.
			$orderstatus_id = isset( $_GET['bulk_order_status'] ) ? (int) $_GET['bulk_order_status'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- process_update_order_status() verified the bulk nonce.
			$changed        = 0;
			$unchanged      = 0;
			foreach ( array_unique( $bulk_ids ) as $bulk_id ) {
				$result = $this->set_order_status( $bulk_id, $orderstatus_id );
				if ( is_wp_error( $result ) || empty( $result['changed'] ) ) {
					++$unchanged;
				} else {
					++$changed;
				}
			}
			return array(
				'success'          => 'order-status-updated',
				'status_changed'   => $changed,
				'status_unchanged' => $unchanged,
			);
		}

		public function bulk_mark_order_viewed() {
			global $wpdb;
			$bulk_ids = (array) $_GET['bulk']; // XSS OK. Forced array and each item sanitized.

			foreach ( $bulk_ids as $bulk_id ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET order_viewed = 1, last_updated = NOW() WHERE order_id = %d', (int) $bulk_id ) );
			}

			return array( 'success' => 'order-viewed' );
		}

		public function bulk_mark_order_not_viewed() {
			global $wpdb;
			$bulk_ids = (array) $_GET['bulk']; // XSS OK. Forced array and each item sanitized.

			foreach ( $bulk_ids as $bulk_id ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET order_viewed = 0, last_updated = NOW() WHERE order_id = %d', (int) $bulk_id ) );
			}

			return array( 'success' => 'order-not-viewed' );
		}

		public function mark_all_order_viewed() {
			global $wpdb;
			$wpdb->query( 'UPDATE ec_order SET order_viewed = 1, last_updated = NOW()' );
			return array( 'success' => 'order-viewed' );
		}

		public function mark_all_order_not_viewed() {
			global $wpdb;
			$wpdb->query( 'UPDATE ec_order SET order_viewed = 0, last_updated = NOW()' );
			return array( 'success' => 'order-not-viewed' );
		}

		/**
		 * Resends one gift card email.
		 *
		 * @since 6.0.0 Returns the recipient and logs the send to the order timeline so the order
		 *              details screen can confirm it on screen.
		 *
		 * @return array|false array( order_id, orderdetail_id, email ), or false when the line has no gift card email.
		 */
		public function resendgiftcardemail() {
			global $wpdb;

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ec_admin_ajax_resend_giftcard_email() checks the wp-easycart-order-details nonce and capability before calling this.
			$order_id = ( isset( $_POST['order_id'] ) ) ? (int) $_POST['order_id'] : 0;
			$orderdetail_id = ( isset( $_POST['orderdetail_id'] ) ) ? (int) $_POST['orderdetail_id'] : 0;
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$cart_item = $wpdb->get_row( $wpdb->prepare( 'SELECT giftcard_id, gift_card_message, gift_card_from_name, gift_card_to_name, gift_card_email, title, unit_price, unit_price AS gift_card_value, is_deconetwork, deconetwork_image_link, image1, 0 AS image1_optionitem FROM ec_orderdetail WHERE orderdetail_id = %d', $orderdetail_id ) );
			if ( ! $cart_item || '' == trim( (string) $cart_item->gift_card_email ) || '' === trim( (string) $cart_item->giftcard_id ) ) { /* 6.0.4: a Square gift card not made yet has no number to send */
				return false;
			}

			$this->send_gift_card_email( $cart_item, $cart_item->giftcard_id );

			if ( $order_id ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log( order_id, order_log_key ) VALUES( %d, "order-giftcard-email" )', $order_id ) );
				$order_log_id = $wpdb->insert_id;
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, "gift_card_email", %s )', $order_log_id, $order_id, $cart_item->gift_card_email ) );
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, "giftcard_id", %s )', $order_log_id, $order_id, $cart_item->giftcard_id ) );
			}

			return array(
				'order_id'       => $order_id,
				'orderdetail_id' => $orderdetail_id,
				'email'          => $cart_item->gift_card_email,
			);
		}

		private function send_gift_card_email( $cart_item, $giftcard_id ) {
			global $wpdb;
			$cart_item->gift_card_value = function_exists( 'wp_easycart_gift_card_value' ) ? wp_easycart_gift_card_value( $cart_item->giftcard_id, isset( $cart_item->unit_price ) ? $cart_item->unit_price : 0 ) : $wpdb->get_var( $wpdb->prepare( "SELECT amount FROM ec_giftcard WHERE giftcard_id = %s", $cart_item->giftcard_id ) ); /* 6.0.4: a Square gift card has no ec_giftcard row */
			$email_logo_url = get_option( 'ec_option_email_logo' );
			$storepageid = get_option('ec_option_storepage');
			if ( function_exists( 'icl_object_id' ) ) {
				$storepageid = icl_object_id( $storepageid, 'page', true, ICL_LANGUAGE_CODE );
			}
			$store_page = get_permalink( $storepageid );
			if ( class_exists( "WordPressHTTPS" ) && isset( $_SERVER['HTTPS'] ) ) {
				$https_class = new WordPressHTTPS();
				$store_page = $https_class->makeUrlHttps( $store_page );
			}

			if ( substr_count( $store_page, '?' ) ) {
				$permalink_divider = "&";
			} else {
				$permalink_divider = "?";
			}

			$headers   = array();
			$headers[] = 'MIME-Version: 1.0';
			$headers[] = 'Content-Type: text/html; charset=utf-8';
			$headers[] = 'From: ' . stripslashes( get_option( 'ec_option_order_from_email' ) );
			$headers[] = 'Reply-To: ' . stripslashes( get_option( 'ec_option_order_from_email' ) );
			$headers[] = 'X-Mailer: PHP/' . phpversion();

			ob_start();
			wp_easycart_order_currency::push( ( is_object( $cart_item ) && isset( $cart_item->order_id ) ) ? (int) $cart_item->order_id : 0 ); /* 6.0.5: the order's currency */
			if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_email_giftcard.php' ) )	
				include EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_cart_email_giftcard.php';
			else
				include EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_cart_email_giftcard.php';
			wp_easycart_order_currency::pop();

			$message = ob_get_clean();

			$email_send_method = get_option( 'ec_option_use_wp_mail' );
			$email_send_method = apply_filters( 'wpeasycart_email_method', $email_send_method );

			if ( $email_send_method == '1' ) {
				wp_mail( $cart_item->gift_card_email, wp_easycart_language()->get_text( 'cart_success', 'cart_giftcard_receipt_title' ), $message, implode( "\r\n", $headers ) );
				wp_mail( stripslashes( get_option( 'ec_option_bcc_email_addresses' ) ), wp_easycart_language()->get_text( 'cart_success', 'cart_giftcard_receipt_title' ), $message, implode( "\r\n", $headers ) );

			} else if ( $email_send_method == '0' ) {
				$admin_email = stripslashes( get_option( 'ec_option_bcc_email_addresses' ) );
				$to = $cart_item->gift_card_email;
				$subject = wp_easycart_language()->get_text( 'cart_success', 'cart_giftcard_receipt_title' );
				$mailer = new wpeasycart_mailer();
				$mailer->send_order_email( $to, $subject, $message );
				$mailer->send_order_email( $admin_email, $subject, $message );

			} else {
				do_action( 'wpeasycart_custom_gift_card_email', stripslashes( get_option( 'ec_option_order_from_email' ) ), $cart_item->gift_card_email, stripslashes( get_option( 'ec_option_bcc_email_addresses' ) ), wp_easycart_language()->get_text( 'cart_success', 'cart_giftcard_receipt_title' ), $message );

			}

		}

		 public function resend_receipts() {
			 if ( isset( $_GET['bulk'] ) && is_array( $_GET['bulk'] ) ) {
				$bulk_count = count( $_GET['bulk'] );
				for ( $i = 0; $i < $bulk_count; $i++ ) {
					$this->resend_receipt( (int) $_GET['bulk'][ $i ] );
				}
				return array( 'success' => 'receipt-sent' );
			} else if ( isset( $_GET['bulk'] ) ) {
				$this->resend_receipt( (int) $_GET['bulk'] );
				return array( 'success' => 'receipt-sent' );
			} else {
				$this->resend_receipt( (int) $_GET['order_id'] );
				return array( 'success' => 'receipt-sent', 'order_id' => (int) $_GET['order_id'], 'ec_admin_form_action' => 'edit' );
			}
		 }

		 public function resend_invoices() {
			 if ( isset( $_GET['bulk'] ) && is_array( $_GET['bulk'] ) ) {
				$bulk_count = count( $_GET['bulk'] );
				for ( $i = 0; $i < $bulk_count; $i++ ) {
					if ( $i > 0 )
						echo '<div class="ec_admin_page_break"></div>';
					$this->resend_invoice( (int) $_GET['bulk'][ $i ] );
				}
				return array( 'success' => 'invoice-sent' );
			} else if ( isset( $_GET['bulk'] ) ) {
				$this->resend_invoice( (int) $_GET['bulk'] );
				return array( 'success' => 'invoice-sent' );
			} else {
				$this->resend_invoice( (int) $_GET['order_id'] );
				return array( 'success' => 'invoice-sent', 'order_id' => (int) $_GET['order_id'], 'ec_admin_form_action' => 'edit' );
			}
		 }

		/**
		 * Print stylesheet for a bulk run, emitted once before the first document.
		 *
		 * 6.0.1: the run used to separate documents with an empty <div class="ec_admin_page_break">. The rule
		 * behind that class only existed inside the packing slip layout, so receipts never broke at all, and an
		 * empty element is skipped by some print engines even when it is styled. Each document is wrapped
		 * instead, and the break is asked for on the wrapper, which always has content.
		 *
		 * @return void
		 */
		private function print_run_styles() {
			echo '<style type="text/css" media="print">'
				. '.ec_admin_print_doc + .ec_admin_print_doc { break-before: page; page-break-before: always; }'
				. '.ec_admin_print_doc { break-inside: auto; page-break-inside: auto; max-width: 100%; overflow: visible; }'
				. '.ec_admin_page_break { break-before: page; page-break-before: always; height: 0; }'
				. '</style>';
		}

		/** Wrap one printed document so the page break has something to attach to. @since 6.0.1 */
		private function print_run_doc( $callback, $order_id ) {
			echo '<div class="ec_admin_print_doc">';
			call_user_func( $callback, (int) $order_id );
			echo '</div>';
		}

		/**
		 * The orders a print run covers: ?bulk[]=, ?bulk= or ?order_id=, as positive integers in the order given.
		 * The nonce was checked by process_print_receipts() / process_print_packing_slips() through verify_access().
		 *
		 * @since 6.0.1
		 * @return int[]
		 */
		private function print_run_ids() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified in process_print_*() via wp_easycart_admin_verification()->verify_access().
			if ( isset( $_GET['bulk'] ) ) {
				$raw = is_array( $_GET['bulk'] ) ? array_map( 'absint', wp_unslash( $_GET['bulk'] ) ) : array( absint( wp_unslash( $_GET['bulk'] ) ) );
			} else {
				$raw = array( isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0 );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			return array_values( array_filter( $raw ) );
		}

		 public function print_receipts() {
			$this->print_run_styles();
			foreach ( $this->print_run_ids() as $order_id ) {
				$this->print_run_doc( array( $this, 'print_receipt' ), $order_id );
			}
		 }

		/**
		 * Order timeline entry for an email sent from the order screen send dialog ( 'email' = To, 'email_other' = Cc and Bcc ).
		 *
		 * @since 6.0.0
		 * @since 6.0.1 $args: the send's choices; the wp_easycart_order_email_log_meta filter adds what they were ( attachments, profile, items ).
		 * @param int    $order_id   Order.
		 * @param string $log_key    order-receipt-email | order-shipping-email | order-packing-slip-email.
		 * @param array  $recipients array( 'to' => [], 'cc' => [], 'bcc' => [] ).
		 * @param array  $args       Per-send choices ( wp_easycart_order_send_args ).
		 * @return int The timeline entry ( 6.0.8 ).
		 */
		public static function log_email_sent( $order_id, $log_key, $recipients, $args = array() ) {
			global $wpdb;
			$wpdb->insert( 'ec_order_log', array( 'order_id' => (int) $order_id, 'order_log_key' => $log_key ), array( '%d', '%s' ) );
			$order_log_id = (int) $wpdb->insert_id;
			$wpdb->insert( 'ec_order_log_meta', array( 'order_log_id' => $order_log_id, 'order_id' => (int) $order_id, 'order_log_meta_key' => 'email', 'order_log_meta_value' => implode( ', ', (array) $recipients['to'] ) ), array( '%d', '%d', '%s', '%s' ) );
			$others = array_merge( isset( $recipients['cc'] ) ? (array) $recipients['cc'] : array(), isset( $recipients['bcc'] ) ? (array) $recipients['bcc'] : array() );
			if ( $others ) {
				$wpdb->insert( 'ec_order_log_meta', array( 'order_log_id' => $order_log_id, 'order_id' => (int) $order_id, 'order_log_meta_key' => 'email_other', 'order_log_meta_value' => implode( ', ', $others ) ), array( '%d', '%d', '%s', '%s' ) );
			}
			self::log_email_extras( $order_log_id, $order_id, $log_key, $args );
			return $order_log_id; /* 6.0.8 */
		}

		/**
		 * Extra timeline meta for an email: what went with it ( WP EasyCart PRO adds attachments, profile and items ).
		 *
		 * @since 6.0.1
		 * @param int    $order_log_id Timeline entry.
		 * @param int    $order_id     Order.
		 * @param string $log_key      Entry key.
		 * @param array  $args         Per-send choices.
		 */
		public static function log_email_extras( $order_log_id, $order_id, $log_key, $args = array() ) {
			global $wpdb;
			/**
			 * Meta to store with an email's order timeline entry.
			 *
			 * @since 6.0.1
			 * @param array  $meta     key => text.
			 * @param int    $order_id Order.
			 * @param string $log_key  order-receipt-email | order-shipping-email | order-packing-slip-email.
			 * @param array  $args     Per-send choices.
			 */
			$meta = (array) apply_filters( 'wp_easycart_order_email_log_meta', array(), (int) $order_id, (string) $log_key, is_array( $args ) ? $args : array() );
			foreach ( $meta as $key => $value ) {
				$key = sanitize_key( $key );
				if ( '' === $key || 'email' === $key || 'email_other' === $key || ! is_scalar( $value ) ) {
					continue;
				}
				$wpdb->insert( 'ec_order_log_meta', array( 'order_log_id' => (int) $order_log_id, 'order_id' => (int) $order_id, 'order_log_meta_key' => $key, 'order_log_meta_value' => (string) $value ), array( '%d', '%d', '%s', '%s' ) );
			}
		}

		/**
		 * What a refund email's timeline entry ( order-refund-email, the newest one for the order ) adds: which refund it was
		 * about ( refund_log, its amount ) and the note to the customer.
		 *
		 * @since 6.0.8
		 * @param int        $order_id Order.
		 * @param array|null $entry    wp_easycart_refund_email::resolve().
		 * @param string     $note     Note to the customer.
		 * @param int        $log_id   The email's timeline entry ( 0 = the order's newest order-refund-email ).
		 */
		public static function log_refund_email_meta( $order_id, $entry, $note, $log_id = 0 ) {
			global $wpdb;
			$log_id = (int) $log_id;
			if ( $log_id <= 0 ) {
				$log_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT order_log_id FROM ec_order_log WHERE order_id = %d AND order_log_key = 'order-refund-email' ORDER BY order_log_id DESC LIMIT 1", (int) $order_id ) );
			}
			if ( $log_id <= 0 ) {
				return;
			}
			$meta = array(
				'refund_log'    => ( is_array( $entry ) && ! empty( $entry['id'] ) ) ? (string) (int) $entry['id'] : '',
				'refund_amount' => is_array( $entry ) ? (string) round( (float) $entry['amount'], 2 ) : '',
				'note'          => (string) $note,
			);
			foreach ( $meta as $key => $value ) {
				if ( '' === $value ) {
					continue;
				}
				$wpdb->insert( 'ec_order_log_meta', array( 'order_log_id' => $log_id, 'order_id' => (int) $order_id, 'order_log_meta_key' => $key, 'order_log_meta_value' => $value ), array( '%d', '%d', '%s', '%s' ) );
			}
		}

		/**
		 * The refund email for one of an order's refunds ( wp_easycart_refund_email ): its timeline entry, a note to the
		 * customer, a profile, the send dialog's recipients and choices.
		 *
		 * @since 6.0.8
		 * @param int   $order_id Order.
		 * @param array $args     refund ( timeline entry; 0 = the newest ), note, profile, document_fields, recipients, attachments.
		 * @return bool
		 */
		public function send_refund_email( $order_id, $args = array() ) {
			$mysqli    = new ec_db_admin();
			$order_row = $mysqli->get_order_row_admin( $order_id );
			if ( ! $order_row ) {
				return false;
			}
			$order_display = new ec_orderdisplay( $order_row, true, true );
			$sent          = $order_display->send_refund_email( false, is_array( $args ) ? $args : array() );
			return ( false !== $sent );
		}

		/**
		 * @since 6.0.0 $recipients: resend to these addresses only ( order screen send dialog ).
		 * @since 6.0.1 $args: the send dialog's choices ( see ec_orderdisplay::send_email_receipt() ).
		 */
		 public function resend_receipt( $order_id, $recipients = null, $args = array() ) {
			$mysqli = new ec_db_admin();
			$order_row = $mysqli->get_order_row_admin( $order_id );
			if ( $order_row ) {
				$order_display = new ec_orderdisplay( $order_row, true, true );
				$order_display->send_email_receipt( false, $recipients, $args );
				return true;
			} else {
				return false;
			}
		 }

		 public function resend_invoice( $order_id ) {
			$mysqli = new ec_db_admin();
			$order_row = $mysqli->get_order_row_admin( $order_id );
			if ( $order_row ) {
				$order_display = new ec_orderdisplay( $order_row, true, true );
				$order_display->send_invoice();
				return true;
			} else {
				return false;
			}
		 }

		 public function send_order_shipped_emails() {
			global $wpdb;
			if ( isset( $_GET['bulk'] ) && is_array( $_GET['bulk'] ) ) {
				$bulk_count = count( $_GET['bulk'] );
				for ( $i = 0; $i < $bulk_count; $i++ ) {
					$order = $wpdb->get_row( $wpdb->prepare( 'SELECT order_id, tracking_number, shipping_carrier FROM ec_order WHERE order_id = %d', (int) $_GET['bulk'][ $i ] ) );
					$this->send_customer_shipping_email( $order->order_id, $order->tracking_number, $order->shipping_carrier );
				}
				return array( 'success' => 'shipping-email-sent' );
			} else if ( isset( $_GET['bulk'] ) ) {
				$order = $wpdb->get_row( $wpdb->prepare( 'SELECT order_id, tracking_number, shipping_carrier FROM ec_order WHERE order_id = %d', (int) $_GET['bulk'] ) );
				$this->send_customer_shipping_email( $order->order_id, $order->tracking_number, $order->shipping_carrier );
				return array( 'success' => 'shipping-email-sent' );
			} else {
				$order = $wpdb->get_row( $wpdb->prepare( 'SELECT order_id, tracking_number, shipping_carrier FROM ec_order WHERE order_id = %d', (int) $_GET['order_id'] ) );
				$this->send_customer_shipping_email( $order->order_id, $order->tracking_number, $order->shipping_carrier );
				return array( 'success' => 'shipping-email-sent', 'order_id' => (int) $_GET['order_id'], 'ec_admin_form_action' => 'edit' );
			}
		 }

		 public function print_receipt( $order_id ) {
			$mysqli = new ec_db_admin();
			$order = $mysqli->get_order_row_admin( $order_id );
			$bill_country = $mysqli->get_country_name( $order->billing_country );
			$ship_country = $mysqli->get_country_name( $order->shipping_country );
			if ( $bill_country ) {
				$order->billing_country = $bill_country;
			}
			if ( $ship_country ) {
				$order->shipping_country = $ship_country;
			}
			$order_details = $mysqli->get_order_details_admin( $order_id );
			global $wpdb;
			$now_server = $wpdb->get_var( 'SELECT NOW() AS the_time' );
			$now_timestamp = strtotime( $now_server );
			$now_gmt_timestampt = time();
			$storage_offset = $now_timestamp - $now_gmt_timestampt;
			$local_offset = get_option( 'gmt_offset' ) * 60 * 60;
			$date_diff = $local_offset - $storage_offset;
			$date = $order->order_date;
			$date_timestamp = strtotime( $date );
			$date_timestamp = $date_timestamp + $date_diff;
			$order_timestamp = $date_timestamp;
			$country_list = $mysqli->get_countries();
			$tax_struct = new ec_tax( 0, 0, 0, '', '' );
			$total = $GLOBALS['currency']->get_currency_display( $order->grand_total );
			$subtotal = $GLOBALS['currency']->get_currency_display( $order->sub_total );
			$tip = $GLOBALS['currency']->get_currency_display( $order->tip_total );
			$tax = $GLOBALS['currency']->get_currency_display( $order->tax_total );
			if ( $order->duty_total > 0 ) {
				$has_duty = true;
			} else {
				$has_duty = false;
			}
			$duty = $GLOBALS['currency']->get_currency_display( $order->duty_total );
			$vat = $GLOBALS['currency']->get_currency_display( $order->vat_total );
			$shipping = $GLOBALS['currency']->get_currency_display( $order->shipping_total );
			$discount = $GLOBALS['currency']->get_currency_display( $order->discount_total );
			$refund = $GLOBALS['currency']->get_currency_display( $order->refund_total );

			if ( $order->vat_rate > 0 ) {
				$vat_rate = number_format( $order->vat_rate, 0, '', '' );
			} else if ( ( $order->grand_total - $order->vat_total ) > 0 ) {
				$vat_rate = number_format( ( $order->vat_total / ( $order->grand_total - $order->vat_total ) ) * 100, 0, '', '' );
			} else {
				$vat_rate = number_format( 0, 0, '', '' );
			}
			$gst = $order->gst_total;
			$pst = $order->pst_total;
			$hst = $order->hst_total;

			$gst_rate = $order->gst_rate;
			$pst_rate = $order->pst_rate;
			$hst_rate = $order->hst_rate;

			if ( floor( $gst_rate ) == $gst_rate ) {
				$gst_rate = number_format( $gst_rate, 0, '', '' );
			}
			if ( floor( $pst_rate ) == $pst_rate ) {
				$pst_rate = number_format( $pst_rate, 0, '', '' );
			}
			if ( floor( $hst_rate ) == $hst_rate ) {
				$hst_rate = number_format( $hst_rate, 0, '', '' );
			}
			$order_fees = $mysqli->get_order_fees( $order->order_id );

			$storepageid = get_option('ec_option_storepage');
			if ( function_exists( 'icl_object_id' ) ) {
				$storepageid = icl_object_id( $storepageid, 'page', true, ICL_LANGUAGE_CODE );
			}
			$store_page = get_permalink( $storepageid );
			if ( class_exists( "WordPressHTTPS" ) && isset( $_SERVER['HTTPS'] ) ) {
				$https_class = new WordPressHTTPS();
				$store_page = $https_class->makeUrlHttps( $store_page );
			}

			if ( substr_count( $store_page, '?' ) ) {
				$permalink_divider = "&";
			} else {
				$permalink_divider = "?";
			}
			$email_logo_url = get_option( 'ec_option_email_logo' );

			wp_easycart_order_currency::push( (int) $order_id ); /* 6.0.5: the order's currency */
			if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_account_print_receipt.php' ) ) {
				include EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_account_print_receipt.php';
			} else {
				include EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_account_print_receipt.php';
			}
			wp_easycart_order_currency::pop();
		 }

		 public function print_packing_slips() {
			$this->print_run_styles();
			foreach ( $this->print_run_ids() as $order_id ) {
				$this->print_run_doc( array( $this, 'print_packing_slip' ), $order_id );
			}
		 }

		 public function print_packing_slip( $order_id ) {
			/* 6.0.1: the packing slip comes from the document engine and the store's packing slip profile ( Settings ›
			   Documents ). A copy of the old template in the data folder still prints the way it always has, below. */
			if ( class_exists( 'wp_easycart_documents' ) && '' === wp_easycart_documents::override_path( 'ec_admin_packaging_slip.php' ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which profile to print with; the print route checks the bulk nonce.
				$profile = isset( $_GET['document_profile'] ) ? sanitize_key( wp_unslash( $_GET['document_profile'] ) ) : '';
				echo wp_easycart_documents::render( 'packing_slip', (int) $order_id, array( 'profile' => $profile, 'output' => 'print' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes everything it prints.
				return;
			}
			$db = new ec_db_admin();
			$mysqli = new ec_db_admin();
			$order = $db->get_order_row_admin( $order_id );
			$order_details = $db->get_order_details_admin( $order_id );

			global $wpdb;
			$now_server = $wpdb->get_var( 'SELECT NOW() AS the_time' );
			$now_timestamp = strtotime( $now_server );
			$now_gmt_timestampt = time();
			$storage_offset = $now_timestamp - $now_gmt_timestampt;
			$local_offset = get_option( 'gmt_offset' ) * 60 * 60;
			$date_diff = $local_offset - $storage_offset;
			$date = $order->order_date;
			$date_timestamp = strtotime( $date );
			$date_timestamp = $date_timestamp + $date_diff;
			$order_timestamp = $date_timestamp;

			$country_list = $db->get_countries();

			$total = $GLOBALS['currency']->get_currency_display( $order->grand_total );
			$subtotal = $GLOBALS['currency']->get_currency_display( $order->sub_total );
			$tax = $GLOBALS['currency']->get_currency_display( $order->tax_total );
			$tip = $GLOBALS['currency']->get_currency_display( $order->tip_total );
			if ( $order->duty_total > 0 ) { $has_duty = true; } else { $has_duty = false; }
			$duty = $GLOBALS['currency']->get_currency_display( $order->duty_total );
			$vat = $GLOBALS['currency']->get_currency_display( $order->vat_total );
			$vat_rate = number_format( $order->vat_rate, 0, '', '' );
			$shipping = $GLOBALS['currency']->get_currency_display( $order->shipping_total );
			$discount = $GLOBALS['currency']->get_currency_display( $order->discount_total );
			$gst_total = $GLOBALS['currency']->get_currency_display( $order->gst_total );
			$pst_total = $GLOBALS['currency']->get_currency_display( $order->pst_total );
			$hst_total = $GLOBALS['currency']->get_currency_display( $order->hst_total );
			$gst_rate = $order->gst_rate;
			$pst_rate = $order->pst_rate;
			$hst_rate = $order->hst_rate;

			$email_logo_url = get_option( 'ec_option_email_logo' );

			 $storepageid = get_option('ec_option_storepage');
			if ( function_exists( 'icl_object_id' ) ) {
				$storepageid = icl_object_id( $storepageid, 'page', true, ICL_LANGUAGE_CODE );
			}
			$store_page = get_permalink( $storepageid );
			if ( class_exists( "WordPressHTTPS" ) && isset( $_SERVER['HTTPS'] ) ) {
				$https_class = new WordPressHTTPS();
				$store_page = $https_class->makeUrlHttps( $store_page );
			}

			if ( substr_count( $store_page, '?' ) ) {
				$permalink_divider = "&";
			} else {
				$permalink_divider = "?";
			}

			wp_easycart_order_currency::push( (int) $order_id ); /* 6.0.5: the order's currency */
			if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_admin_packaging_slip.php' ) ) {
				include EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_admin_packaging_slip.php';
			} else {
				include EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_admin_packaging_slip.php';
			}
			wp_easycart_order_currency::pop();
		}
	}
endif; // End if class_exists check

function wp_easycart_admin_orders() {
	return wp_easycart_admin_orders::instance();
}
wp_easycart_admin_orders();
add_action( 'wp_ajax_ec_admin_ajax_edit_order_info', 'ec_admin_ajax_edit_order_info' );
/**
 * @since 6.0.2 Answers with JSON, so the order screen says "saved" only when it was.
 */
function ec_admin_ajax_edit_order_info() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-order-details' ) ) {
		wp_send_json_error( array( 'message' => __( 'The order was not saved: this page has expired or you do not have permission. Reload the page and try again.', 'wp-easycart' ) ) );
	}

	wp_easycart_admin_orders()->update_order_info();
	wp_send_json_success( array( 'message' => __( 'Order saved.', 'wp-easycart' ) ) );
}
add_action( 'wp_ajax_ec_admin_ajax_edit_shipping_method_info', 'ec_admin_ajax_edit_shipping_method_info' );
/**
 * @since 6.0.2 Answers with JSON, so the order screen says "saved" only when it was.
 */
function ec_admin_ajax_edit_shipping_method_info() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-order-details' ) ) {
		wp_send_json_error( array( 'message' => __( 'The shipping details were not saved: this page has expired or you do not have permission. Reload the page and try again.', 'wp-easycart' ) ) );
	}

	wp_easycart_admin_orders()->update_shipping_method_info();
	wp_send_json_success( array( 'message' => __( 'Shipping details saved.', 'wp-easycart' ) ) );
}
add_action( 'wp_ajax_ec_admin_ajax_edit_orderstatus', 'ec_admin_ajax_edit_orderstatus' );
/**
 * @since 6.0.2 Answers with JSON: the status saved ( or unchanged ), the header badge and the order's balance, so the order
 *              screen shows the result instead of guessing it before the save.
 */
function ec_admin_ajax_edit_orderstatus() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-order-details' ) ) {
		wp_send_json_error( array( 'message' => __( 'The status was not changed: this page has expired or you do not have permission. Reload the page and try again.', 'wp-easycart' ) ) );
	}

	$result = wp_easycart_admin_orders()->update_orderstatus();
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	global $wpdb;
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_access() above.
	$order_id = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
	$order    = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_order.*, ec_orderstatus.is_approved, ec_orderstatus.order_status AS status_label FROM ec_order LEFT JOIN ec_orderstatus ON ec_orderstatus.status_id = ec_order.orderstatus_id WHERE ec_order.order_id = %d', $order_id ) );
	$data     = array(
		'changed' => ! empty( $result['changed'] ),
		/* translators: %s: order status name. */
		'message' => $order ? ( ! empty( $result['changed'] ) ? sprintf( __( 'Status changed to %s.', 'wp-easycart' ), wp_unslash( $order->status_label ) ) : __( 'The order already has this status.', 'wp-easycart' ) ) : '',
	);
	if ( $order && class_exists( 'wp_easycart_admin_order_screen' ) ) {
		$data = array_merge( $data, wp_easycart_admin_order_screen::status_reply( $order ) );
	}
	wp_send_json_success( $data );
}
add_action( 'wp_ajax_ec_admin_ajax_edit_customer_notes', 'ec_admin_ajax_edit_customer_notes' );
/**
 * @since 6.0.2 Answers with JSON, so the order screen says "saved" only when it was.
 */
function ec_admin_ajax_edit_customer_notes() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-order-details' ) ) {
		wp_send_json_error( array( 'message' => __( 'The note was not saved: this page has expired or you do not have permission. Reload the page and try again.', 'wp-easycart' ) ) );
	}

	wp_easycart_admin_orders()->update_notes();
	wp_send_json_success( array( 'message' => __( 'Customer note saved.', 'wp-easycart' ) ) );
}
add_action( 'wp_ajax_ec_admin_ajax_resend_giftcard_email', 'ec_admin_ajax_resend_giftcard_email' );
/**
 * @since 6.0.0 Answers with JSON so the order details screen can confirm the send.
 */
function ec_admin_ajax_resend_giftcard_email() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-order-details' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to send this email.', 'wp-easycart' ) ), 403 );
	}

	$result = wp_easycart_admin_orders()->resendgiftcardemail();
	if ( ! $result ) {
		wp_send_json_error( array( 'message' => __( 'This gift card has no email address to send to.', 'wp-easycart' ) ) );
	}

	wp_send_json_success(
		array(
			'email'   => $result['email'],
			/* translators: %s: gift card recipient email address. */
			'message' => sprintf( __( 'Gift card email sent to %s.', 'wp-easycart' ), $result['email'] ),
		)
	);
}
add_action( 'wp_ajax_ec_admin_ajax_order_details_send_order_shipped_email', 'ec_admin_ajax_order_details_send_order_shipped_email' );
function ec_admin_ajax_order_details_send_order_shipped_email() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-order-details' ) ) {
		return false;
	}

	global $wpdb;
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_access() above checks the wp-easycart-order-details nonce and capability; WPCS cannot see through the method call.
	$order_id = ( isset( $_POST['order_id'] ) ) ? (int) $_POST['order_id'] : 0;
	$order = ( $order_id ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT order_id, user_email, email_other, tracking_number, shipping_carrier FROM ec_order WHERE order_id = %d', $order_id ) ) : null;
	if ( ! $order ) {
		wp_send_json_error( array( 'message' => __( 'The order could not be found.', 'wp-easycart' ) ) );
	}
	$recipients = ecv2_order_email_recipients();
	if ( null === $recipients && '' == trim( (string) $order->user_email ) ) {
		wp_send_json_error( array( 'message' => __( 'This order has no email address to send to. Add one in the Edit Order drawer first.', 'wp-easycart' ) ) );
	}

	wp_easycart_admin_orders()->send_customer_shipping_email( $order->order_id, $order->tracking_number, $order->shipping_carrier, $recipients, ecv2_order_send_args( $order_id, 'shipped' ) );

	if ( null !== $recipients ) {
		wp_send_json_success(
			array(
				'email'           => implode( ', ', $recipients['to'] ),
				'email_other'     => implode( ', ', array_merge( $recipients['cc'], $recipients['bcc'] ) ),
				'tracking_number' => (string) $order->tracking_number,
				/* translators: %s: email addresses the shipped email was sent to. */
				'message'         => sprintf( __( 'Order shipped email sent to %s.', 'wp-easycart' ), implode( ', ', $recipients['to'] ) ),
			)
		);
	}

	/* 6.0.0: JSON so the order details screen can confirm the send on screen. The
	   order-shipping-email timeline entry is written by send_customer_shipping_email(). */
	wp_send_json_success(
		array(
			'email'           => $order->user_email,
			'email_other'     => (string) $order->email_other,
			'tracking_number' => (string) $order->tracking_number,
			/* translators: %s: customer email address. */
			'message'         => sprintf( __( 'Order shipped email sent to %s.', 'wp-easycart' ), $order->user_email ),
		)
	);
}

add_action( 'wp_ajax_ec_admin_ajax_get_order_users', 'ec_admin_ajax_get_order_users' );
function ec_admin_ajax_get_order_users() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify_access() checks the wp-easycart-order-details nonce and capability; WPCS cannot see through the method call.
	/* 6.0.0: customer lookup now requires the order-details nonce + store capability, and also matches email. */
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-order-details' ) ) {
		wp_send_json( (object) array( 'items' => array() ) );
	}
	global $wpdb;
	$guest  = array(
		(object) array(
			'text' => esc_attr__( 'Guest', 'wp-easycart' ),
			'id'   => '0',
		),
	);
	$search = '%' . $wpdb->esc_like( ( isset( $_POST['q'] ) ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '' ) . '%';
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$users = $wpdb->get_results( $wpdb->prepare( 'SELECT CONCAT( ec_user.last_name, ", ", ec_user.first_name, " (", ec_user.user_id, ")" ) AS text, user_id AS id FROM ec_user WHERE last_name LIKE %s OR first_name LIKE %s OR email LIKE %s ORDER BY last_name ASC, first_name ASC LIMIT 100', $search, $search, $search ) );
	if ( $users ) {
		$results = (object) array(
			'items' => array_merge( $users, $guest ),
		);
	} else {
		$results = (object) array(
			'items' => $guest,
		);
	}
	echo wp_json_encode( $results );
	die();
}

/* 6.0.8 ( the restaurant orders plan's 0b ): wp_easycart_local_pickup_labels(), wp_easycart_local_pickup_key(), wp_easycart_order_is_local_pickup(),
   wp_easycart_order_pickup_kind() and wp_easycart_order_is_pickup() moved to inc/classes/core/class-wp-easycart-order-pickup.php, so emails,
   the storefront and the records ( the WP EasyCart API, the AI assistants ) read an order's pickup as the admin does. */

if ( ! function_exists( 'wp_easycart_admin_order_account_badge_html' ) ) {
	/**
	 * Account chip for the order details customer card: "#ID" plus a "View account"
	 * link for an account order, or "Guest" for a guest checkout. Shared by the
	 * order details template and the ec_admin_ajax_update_order_user response so
	 * the card repaints with exactly the markup a page load would print.
	 *
	 * @since 6.0.0
	 *
	 * @param int $user_id The order's user_id ( 0 = guest ).
	 * @return string Escaped HTML.
	 */
	function wp_easycart_admin_order_account_badge_html( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id ) {
			$account_url = 'admin.php?page=wp-easycart-users&subpage=accounts&user_id=' . $user_id . '&ec_admin_form_action=edit&wp_easycart_nonce=' . wp_create_nonce( 'wp-easycart-action-edit' );
			return '<span class="ecodv2-user-chip ecodv2-user-chip-account">#' . esc_html( $user_id ) . '</span>'
				. '<a class="ecodv2-user-link" href="' . esc_url( admin_url( $account_url ) ) . '" target="_blank">' . esc_html__( 'View account', 'wp-easycart' ) . ' <span class="dashicons dashicons-external"></span></a>';
		}
		return '<span class="ecodv2-user-chip ecodv2-user-chip-guest">' . esc_html__( 'Guest', 'wp-easycart' ) . '</span>';
	}
}

add_action( 'wp_ajax_ec_admin_ajax_update_order_user', 'ec_admin_ajax_update_order_user' );
/**
 * Assigns an order to a customer account ( or back to guest, user_id 0 ) from the
 * order details drawer, then returns everything on the page that depends on the
 * account so the screen repaints without a reload: the customer card chip + link,
 * the drawer select label, and the server-rendered output of the V2 header chips
 * and customer card hooks ( PRO insight chips and customer stats hang off them ).
 *
 * @since 6.0.0 Returns JSON ( was an empty response ) and rejects unknown users.
 */
function ec_admin_ajax_update_order_user() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify_access() checks the wp-easycart-order-details nonce and capability; WPCS cannot see through the method call.
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-order-details' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to update this order.', 'wp-easycart' ) ), 403 );
	}

	global $wpdb;
	$order_id = ( isset( $_POST['order_id'] ) ) ? (int) $_POST['order_id'] : 0;
	$user_id  = ( isset( $_POST['user_id'] ) ) ? max( 0, (int) $_POST['user_id'] ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	if ( ! $order_id || ! $wpdb->get_var( $wpdb->prepare( 'SELECT order_id FROM ec_order WHERE order_id = %d', $order_id ) ) ) {
		wp_send_json_error( array( 'message' => __( 'The order could not be found.', 'wp-easycart' ) ) );
	}
	if ( $user_id && ! $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM ec_user WHERE user_id = %d', $user_id ) ) ) {
		wp_send_json_error( array( 'message' => __( 'The selected customer account could not be found.', 'wp-easycart' ) ) );
	}

	/* 6.0.1: the customer list keeps Orders / Spend / Last order as stored columns, so the account losing
	   the order and the one gaining it both have to be recalculated. */
	$previous_user_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM ec_order WHERE order_id = %d', $order_id ) );
	$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET user_id = %d WHERE order_id = %d', $user_id, $order_id ) );
	if ( function_exists( 'wp_easycart_refresh_user_history' ) ) {
		wp_easycart_refresh_user_history( array( $previous_user_id, $user_id ) );
	}
	$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log( order_id, order_log_key ) VALUES( %d, "order-user-update" )', $order_id ) );
	$order_log_id = $wpdb->insert_id;
	$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, "user_id", %s )', $order_log_id, $order_id, $user_id ) );

	if ( $previous_user_id !== $user_id ) {
		/**
		 * An order was moved to another customer account.
		 *
		 * @since 6.0.2
		 * @param int $order_id         Order.
		 * @param int $user_id          The account it belongs to now ( 0: a guest checkout ).
		 * @param int $previous_user_id The account it belonged to ( 0: a guest checkout ).
		 */
		do_action( 'wp_easycart_admin_order_user_changed', $order_id, $user_id, $previous_user_id );
	}
	do_action( 'wpeasycart_order_updated', $order_id );

	/* Same record the details template renders from ( wp_easycart_admin_details_orders::init_data ). */
	$order = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_order.*, ec_user.first_name, ec_user.last_name, billing_country.name_cnt AS billing_country_name, shipping_country.name_cnt AS shipping_country_name, ec_orderstatus.is_approved, ec_orderstatus.order_status FROM ec_order LEFT JOIN ec_orderstatus ON ( ec_orderstatus.status_id = ec_order.orderstatus_id ) LEFT JOIN ec_country AS billing_country ON ( billing_country.iso2_cnt = ec_order.billing_country ) LEFT JOIN ec_country AS shipping_country ON ( shipping_country.iso2_cnt = ec_order.shipping_country ) LEFT JOIN ec_user ON ( ec_user.user_id = ec_order.user_id ) WHERE ec_order.order_id = %d', $order_id ) );
	foreach ( get_object_vars( $order ) as $key => $value ) {
		if ( null === $value ) {
			$order->$key = '';
		}
	}

	ob_start();
	do_action( 'wp_easycart_ecv2_order_details_header_chips', $order );
	$header_chips_html = ob_get_clean();

	ob_start();
	do_action( 'wp_easycart_ecv2_order_details_customer_card', $order );
	$customer_card_html = ob_get_clean();

	wp_send_json_success(
		array(
			'user_id'            => (int) $order->user_id,
			'is_guest'           => ! (int) $order->user_id,
			'account_html'       => wp_easycart_admin_order_account_badge_html( $order->user_id ),
			'select_label'       => ( (int) $order->user_id ) ? sprintf( '%s, %s (%d)', $order->last_name, $order->first_name, (int) $order->user_id ) : __( 'Guest', 'wp-easycart' ),
			'header_chips_html'  => $header_chips_html,
			'customer_card_html' => $customer_card_html,
			'message'            => ( (int) $order->user_id ) ? __( 'Order assigned to the customer account.', 'wp-easycart' ) : __( 'Order changed to a guest checkout.', 'wp-easycart' ),
		)
	);
}
add_action( 'wp_ajax_ec_admin_ajax_get_download_keys', 'ec_admin_ajax_get_download_keys' );
function ec_admin_ajax_get_download_keys() {
	global $wpdb;
	$users = $wpdb->get_results( $wpdb->prepare( 'SELECT download_id AS text, download_id AS id FROM ec_download WHERE download_id LIKE %s ORDER BY download_id ASC LIMIT 100', '%' . sanitize_text_field( wp_unslash( $_POST['q'] ) ) . '%', (int) $_POST['page'] - 1 ) );
	if ( $users ) {
		$results = (object) array(
			'items' => $users,
		);
	} else {
		$results = (object) array(
			'items' => array(),
		);
	}
	echo json_encode( $results );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_update_order_download_key', 'ec_admin_ajax_update_order_download_key' );
function ec_admin_ajax_update_order_download_key() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-order-details' ) ) {
		return false;
	}

	global $wpdb;
	$orderdetail_id = (int) $_POST['orderdetail_id'];
	$download_key = sanitize_text_field( wp_unslash( $_POST['download_key'] ) );
	$wpdb->query( $wpdb->prepare( 'UPDATE ec_orderdetail SET download_key = %s WHERE orderdetail_id = %d', $download_key, $orderdetail_id ) );
	die();
}
add_action( 'wp_ajax_ec_admin_ajax_enable_download_item', 'ec_admin_ajax_enable_download_item' );
function ec_admin_ajax_enable_download_item() {
	if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-order-details' ) ) {
		return false;
	}

	global $wpdb;
	$orderdetail_id = (int) $_POST['orderdetail_id'];
	$wpdb->query( $wpdb->prepare( 'UPDATE ec_order_option SET optionitem_allow_download = 1 WHERE orderdetail_id = %d', $orderdetail_id ) );
	die();
}

/**
 * To / Cc / Bcc from the order screen send dialog. Null when the request did not come from the dialog ( no 'to' posted:
 * the shipping-label flow and older callers keep sending to the order's addresses ). Sends a JSON error when the dialog's
 * addresses are unusable. Callers verify the nonce first.
 *
 * @since 6.0.0
 * @return array|null array( 'to' => [], 'cc' => [], 'bcc' => [] ).
 */
function ecv2_order_email_recipients() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- every caller verifies its nonce before calling.
	if ( ! isset( $_POST['to'] ) ) {
		return null;
	}
	$lists = array();
	foreach ( array( 'to', 'cc', 'bcc' ) as $field ) {
		$raw             = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
		$lists[ $field ] = ec_orderdisplay::clean_email_list( $raw );
		$typed           = array_filter( preg_split( '/[\s,;]+/', $raw ) );
		if ( count( $typed ) > count( $lists[ $field ] ) ) {
			wp_send_json_error( array( 'message' => __( 'One of the email addresses is not valid. Check the To, Cc and Bcc fields.', 'wp-easycart' ), 'field' => $field ) );
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ( ! $lists['to'] ) {
		wp_send_json_error( array( 'message' => __( 'Enter at least one email address to send to.', 'wp-easycart' ), 'field' => 'to' ) );
	}
	return $lists;
}

/**
 * The send dialog's choices for one send ( content profile, adjustments, items in this box, attachments ). Without
 * WP EasyCart PRO there are none and every email goes out with the store's defaults. Callers verify the nonce first.
 *
 * @since 6.0.1
 * @param int    $order_id Order.
 * @param string $email    receipt | shipped | packing_slip.
 * @return array Arguments for the senders ( document_fields, profile, overrides, items, attachments ).
 */
function ecv2_order_send_args( $order_id, $email ) {
	/**
	 * Per-send choices from the order screen's send dialog.
	 *
	 * @since 6.0.1
	 * @param array  $args     Empty.
	 * @param int    $order_id Order.
	 * @param string $email    receipt | shipped | packing_slip.
	 */
	$args = apply_filters( 'wp_easycart_order_send_args', array(), (int) $order_id, (string) $email );
	return is_array( $args ) ? $args : array();
}

add_action( 'wp_ajax_ecv2_order_email_preview', 'ecv2_order_email_preview' );
/**
 * The email the send dialog is about to send, rendered with its choices, for the dialog's Preview.
 *
 * @since 6.0.1
 */
function ecv2_order_email_preview() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- order_id only builds the nonce action; check_ajax_referer() verifies it on the next line.
	$order_id = ( isset( $_POST['order_id'] ) ) ? (int) $_POST['order_id'] : 0;
	check_ajax_referer( 'wp-easycart-ecv2-order-email-' . $order_id, 'wp_easycart_nonce' );
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to send order emails.', 'wp-easycart' ) ), 403 );
	}
	$email = isset( $_POST['email'] ) ? sanitize_key( wp_unslash( $_POST['email'] ) ) : 'receipt';
	$args  = ecv2_order_send_args( $order_id, $email );
	$html  = '';
	if ( 'receipt' === $email ) {
		$db  = new ec_db_admin();
		$row = $db->get_order_row_admin( $order_id );
		if ( $row ) {
			$display = new ec_orderdisplay( $row, true, true );
			$html    = $display->render_email_receipt( false, isset( $args['document_fields'] ) ? $args['document_fields'] : null );
		}
	} elseif ( 'shipped' === $email ) {
		global $wpdb;
		$order = $wpdb->get_row( $wpdb->prepare( 'SELECT tracking_number, shipping_carrier FROM ec_order WHERE order_id = %d', $order_id ) );
		if ( $order ) {
			$html = wp_easycart_admin_orders()->render_shipping_email( $order_id, $order->tracking_number, $order->shipping_carrier, $args );
		}
	} elseif ( 'refund' === $email ) {
		/* 6.0.8: the refund picked in the dialog, with the note typed there. */
		$pick = ecv2_order_refund_pick( $order_id );
		$db   = new ec_db_admin();
		$row  = $db->get_order_row_admin( $order_id );
		if ( $row && method_exists( 'ec_orderdisplay', 'render_refund_email' ) ) {
			$display = new ec_orderdisplay( $row, true, true );
			$html    = $display->render_refund_email(
				false,
				isset( $args['document_fields'] ) ? $args['document_fields'] : null,
				array(
					'refund' => $pick['refund'],
					'note'   => $pick['note'],
				)
			);
		}
	} elseif ( 'packing_slip' === $email && class_exists( 'wp_easycart_documents' ) ) {
		$html = wp_easycart_documents::render(
			'packing_slip',
			$order_id,
			array(
				'profile'   => isset( $args['profile'] ) ? $args['profile'] : '',
				'overrides' => isset( $args['overrides'] ) ? $args['overrides'] : array(),
				'items'     => isset( $args['items'] ) ? $args['items'] : array(),
				'output'    => 'email',
			)
		);
	}
	/**
	 * The preview of an email kind a plugin adds to the send dialog ( WP EasyCart PRO: the invoice and gift receipt ).
	 *
	 * @since 6.0.2
	 * @param string $html     Preview HTML so far ( '' for a kind WP EasyCart does not know ).
	 * @param string $email    Kind.
	 * @param int    $order_id Order.
	 * @param array  $args     Per-send choices ( ecv2_order_send_args() ).
	 */
	$html = (string) apply_filters( 'wp_easycart_order_email_preview', $html, $email, $order_id, $args );
	if ( '' === trim( (string) $html ) ) {
		wp_send_json_error( array( 'message' => __( 'The preview could not be loaded for this order.', 'wp-easycart' ) ) );
	}
	wp_send_json_success( array( 'html' => $html ) );
}

/**
 * The refund the send dialog picked and its note to the customer ( from its 'documents' JSON: refund, note ). Callers
 * verify the nonce first.
 *
 * @since 6.0.8
 * @param int $order_id Order ( the refund must be one of its own ).
 * @return array refund ( its timeline entry; 0 = the newest ), note.
 */
function ecv2_order_refund_pick( $order_id ) {
	$out = array(
		'refund' => 0,
		'note'   => '',
	);
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- every caller verifies its nonce before calling.
	if ( ! isset( $_POST['documents'] ) || ! is_string( $_POST['documents'] ) ) {
		return $out;
	}
	$raw = json_decode( wp_unslash( $_POST['documents'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; the refund id is checked against the order's refunds and the note sanitized below.
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ( ! is_array( $raw ) ) {
		return $out;
	}
	if ( ! empty( $raw['refund'] ) && class_exists( 'wp_easycart_refund_email' ) && wp_easycart_refund_email::entry( (int) $order_id, (int) $raw['refund'] ) ) {
		$out['refund'] = (int) $raw['refund'];
	}
	if ( isset( $raw['note'] ) && is_scalar( $raw['note'] ) ) {
		$out['note'] = trim( sanitize_textarea_field( (string) $raw['note'] ) );
		if ( function_exists( 'mb_substr' ) ) {
			$out['note'] = mb_substr( $out['note'], 0, 2000 );
		}
	}
	return $out;
}

add_action( 'wp_ajax_ecv2_order_send_refund', 'ecv2_order_send_refund' );
/**
 * Send Email › Refund ( 6.0.8 ): the refund email for the refund picked, with the note typed, to the dialog's addresses.
 * Free, as the receipt and shipped email are. Written to the order timeline ( order-refund-email: the refund, the note ).
 *
 * @since 6.0.8
 */
function ecv2_order_send_refund() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- order_id only builds the nonce action; check_ajax_referer() verifies it on the next line.
	$order_id = ( isset( $_POST['order_id'] ) ) ? (int) $_POST['order_id'] : 0;
	check_ajax_referer( 'wp-easycart-ecv2-order-email-' . $order_id, 'wp_easycart_nonce' );
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to send order emails.', 'wp-easycart' ) ), 403 );
	}
	global $wpdb;
	$order = ( $order_id ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT order_id, user_email, email_other, refund_total FROM ec_order WHERE order_id = %d', $order_id ) ) : null;
	if ( ! $order ) {
		wp_send_json_error( array( 'message' => __( 'The order could not be found.', 'wp-easycart' ) ) );
	}
	if ( ! class_exists( 'wp_easycart_refund_email' ) || ( ! wp_easycart_refund_email::entries( $order_id ) && (float) $order->refund_total < 0.005 ) ) {
		wp_send_json_error( array( 'message' => __( 'This order has no refund to tell the customer about.', 'wp-easycart' ) ) );
	}
	$recipients = ecv2_order_email_recipients();
	if ( null === $recipients ) {
		if ( '' === trim( (string) $order->user_email ) ) {
			wp_send_json_error( array( 'message' => __( 'This order has no email address to send to. Add one in the Edit Order drawer first.', 'wp-easycart' ) ) );
		}
		$recipients = array(
			'to'  => ec_orderdisplay::clean_email_list( (string) $order->user_email ),
			'cc'  => ec_orderdisplay::clean_email_list( (string) $order->email_other ),
			'bcc' => array(),
		);
	}
	$pick = ecv2_order_refund_pick( $order_id );
	$args = array_merge(
		ecv2_order_send_args( $order_id, 'refund' ),
		array(
			'refund'     => $pick['refund'],
			'note'       => $pick['note'],
			'recipients' => $recipients,
		)
	);
	if ( ! wp_easycart_admin_orders()->send_refund_email( $order_id, $args ) ) {
		wp_send_json_error( array( 'message' => __( 'The refund email could not be sent. Check Settings > Logs for the mail error.', 'wp-easycart' ) ) );
	}
	$entry  = wp_easycart_refund_email::resolve( $order_id, $pick['refund'] );
	$log_id = wp_easycart_admin_orders::log_email_sent( $order_id, 'order-refund-email', $recipients, $args );
	wp_easycart_admin_orders::log_refund_email_meta( $order_id, $entry, $pick['note'], (int) $log_id );
	wp_send_json_success(
		array(
			'email'   => implode( ', ', $recipients['to'] ),
			/* translators: %s: email addresses the refund email was sent to. */
			'message' => sprintf( __( 'Refund email sent to %s.', 'wp-easycart' ), implode( ', ', $recipients['to'] ) ),
		)
	);
}
/* 6.0.1: 15-minute undo for a deleted order ( wp_easycart_admin_undo ). */
add_filter( 'wp_easycart_admin_undo_restore_order', array( 'wp_easycart_admin_orders', 'restore_orders' ), 10, 2 );

add_action( 'wp_ajax_ecv2_order_resend_receipt', 'ecv2_order_resend_receipt' );
/**
 * Resends the order receipt from the V2 order details screen.
 *
 * Reuses wp_easycart_admin_orders()->resend_receipt(), which is the same sender the
 * Orders list "Resend Receipt" bulk action uses ( ec_orderdisplay::send_email_receipt ),
 * so the PDF attachment ( PRO, when PDF receipts are on ) and every email filter apply
 * exactly as they do on the original send. The send is written to the order timeline
 * the same way the order shipped email is.
 *
 * @since 6.0.0
 */
function ecv2_order_resend_receipt() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- order_id only builds the nonce action; check_ajax_referer() verifies it on the next line.
	$order_id = ( isset( $_POST['order_id'] ) ) ? (int) $_POST['order_id'] : 0;
	check_ajax_referer( 'wp-easycart-ecv2-order-email-' . $order_id, 'wp_easycart_nonce' );
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to send order emails.', 'wp-easycart' ) ), 403 );
	}

	global $wpdb;
	$order = ( $order_id ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT order_id, user_email, email_other FROM ec_order WHERE order_id = %d', $order_id ) ) : null;
	if ( ! $order ) {
		wp_send_json_error( array( 'message' => __( 'The order could not be found.', 'wp-easycart' ) ) );
	}
	$recipients = ecv2_order_email_recipients();
	if ( null === $recipients && '' == trim( (string) $order->user_email ) ) {
		wp_send_json_error( array( 'message' => __( 'This order has no email address to send to. Add one in the Edit Order drawer first.', 'wp-easycart' ) ) );
	}

	$args = ecv2_order_send_args( $order_id, 'receipt' );
	$sent = wp_easycart_admin_orders()->resend_receipt( $order_id, $recipients, $args );
	if ( ! $sent ) {
		wp_send_json_error( array( 'message' => __( 'The receipt could not be sent. Check Settings > Logs for the mail error.', 'wp-easycart' ) ) );
	}

	/* Sent from the send dialog: log and answer with the chosen addresses. */
	if ( null !== $recipients ) {
		wp_easycart_admin_orders::log_email_sent( $order_id, 'order-receipt-email', $recipients, $args );
		do_action( 'wp_easycart_order_receipt_resent', $order_id );
		wp_send_json_success(
			array(
				'email'   => implode( ', ', $recipients['to'] ),
				/* translators: %s: email addresses the receipt was sent to. */
				'message' => sprintf( __( 'Order receipt sent to %s.', 'wp-easycart' ), implode( ', ', $recipients['to'] ) ),
			)
		);
	}

	/* Timeline entry ( mirrors the order shipped email log ). */
	$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log( order_id, order_log_key ) VALUES( %d, "order-receipt-email" )', $order_id ) );
	$order_log_id = $wpdb->insert_id;
	$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, "email", %s )', $order_log_id, $order_id, $order->user_email ) );
	if ( '' != trim( (string) $order->email_other ) ) {
		$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_order_log_meta( order_log_id, order_id, order_log_meta_key, order_log_meta_value ) VALUES( %d, %d, "email_other", %s )', $order_log_id, $order_id, $order->email_other ) );
	}
	wp_easycart_admin_orders::log_email_extras( $order_log_id, $order_id, 'order-receipt-email', $args );

	do_action( 'wp_easycart_order_receipt_resent', $order_id );

	wp_send_json_success(
		array(
			'email'   => $order->user_email,
			/* translators: %s: customer email address. */
			'message' => sprintf( __( 'Order receipt sent to %s.', 'wp-easycart' ), $order->user_email ),
		)
	);
}
