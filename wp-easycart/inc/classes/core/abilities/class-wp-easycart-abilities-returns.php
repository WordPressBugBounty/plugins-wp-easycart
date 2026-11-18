<?php
/**
 * WP EasyCart — the returns abilities for AI assistants ( 6.0.7, Phase 2 ): EU withdrawal statements, a prepared refund and the
 * facts for a reply to a customer. Money never moves here ( D16 ): prepare-refund works out the lines, the restock and where the
 * money goes, and answers a link that opens WP EasyCart PRO's refund window filled in; the store owner presses Refund. Replies are
 * drafted by the assistant and sent by the store owner from the order screen ( D17 ).
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities_returns' ) ) :

	/**
	 * The returns abilities.
	 */
	class wp_easycart_abilities_returns {

		/**
		 * The definitions ( see wp_easycart_abilities::definitions() ).
		 *
		 * @return array
		 */
		public static function definitions() {
			$orders = array( 'wpec_orders' );
			return array(
				'list-withdrawals'        => array(
					'label'       => __( 'List EU withdrawal statements', 'wp-easycart' ),
					'description' => 'EU withdrawal statements customers sent through the store\'s withdrawal button that wait for the store owner: the order, who, what they withdraw from, whether it arrived in time, and links.',
					'category'    => 'wp-easycart-orders',
					'caps'        => $orders,
					'input'       => array(
						'include_handled' => array( 'type' => 'boolean' ),
					),
					'callback'    => array( __CLASS__, 'list_withdrawals' ),
				),
				'mark-withdrawal-handled' => array(
					'label'       => __( 'Mark a withdrawal handled', 'wp-easycart' ),
					'description' => 'Mark an EU withdrawal statement handled once the store owner has dealt with it ( the refund itself is made in the refund window ). It is noted on the order\'s timeline.',
					'category'    => 'wp-easycart-orders',
					'kind'        => 'change',
					'ask'         => true,
					'idempotent'  => true,
					'caps'        => $orders,
					'input'       => array(
						'withdrawal_id' => array( 'type' => 'integer' ),
					),
					'required'    => array( 'withdrawal_id' ),
					'callback'    => array( __CLASS__, 'mark_handled' ),
				),
				'prepare-refund'          => array(
					'label'       => __( 'Prepare a refund', 'wp-easycart' ),
					'description' => 'Work out a refund without making it: which lines and how many, whether to restock and refund shipping, what it comes to before tax and fees, and which payment the money goes back to. Answers a link that opens the order\'s refund window filled in; the store owner checks it and presses Refund. An assistant never refunds.',
					'category'    => 'wp-easycart-orders',
					'kind'        => 'preview',
					'caps'        => $orders,
					'input'       => array(
						'order_id'        => array( 'type' => 'integer' ),
						'items'           => array(
							'type'        => 'array',
							'description' => 'Lines to refund ( line_id from get-order or this answer, quantity ); leave out with all_items.',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'line_id'  => array( 'type' => 'integer' ),
									'quantity' => array( 'type' => 'integer' ),
								),
								'required'   => array( 'line_id' ),
							),
						),
						'all_items'       => array( 'type' => 'boolean' ),
						'refund_shipping' => array( 'type' => 'boolean' ),
						'restock'         => array( 'type' => 'boolean' ),
					),
					'required'    => array( 'order_id' ),
					'callback'    => array( __CLASS__, 'prepare_refund' ),
				),
				'draft-customer-reply'    => array(
					'label'       => __( 'Get the facts for a reply', 'wp-easycart' ),
					'description' => 'What an assistant needs to write a reply to a customer about an order: the store\'s name, the customer, what they bought, where the order stands, tracking, returns window and the store\'s returns page. Nothing is sent: the store owner sends the reply from the order screen\'s Send Email.',
					'category'    => 'wp-easycart-orders',
					'kind'        => 'preview',
					'caps'        => $orders,
					'input'       => array(
						'order_id' => array( 'type' => 'integer' ),
					),
					'required'    => array( 'order_id' ),
					'callback'    => array( __CLASS__, 'reply_facts' ),
				),
			);
		}

		/**
		 * The statements waiting ( or every one ).
		 *
		 * @param array $in include_handled.
		 * @return array|WP_Error
		 */
		public static function list_withdrawals( $in ) {
			global $wpdb;
			if ( ! class_exists( 'wp_easycart_withdrawals' ) || ! $wpdb->get_var( "SHOW TABLES LIKE 'ec_order_withdrawal'" ) ) {
				return new WP_Error( 'wp_easycart_withdrawals', __( 'EU withdrawal statements are not set up in this store.', 'wp-easycart' ) );
			}
			$where = empty( $in['include_handled'] ) ? "WHERE withdrawal_status = 'received'" : '';
			$rows  = $wpdb->get_results( "SELECT * FROM ec_order_withdrawal {$where} ORDER BY submitted_at DESC LIMIT 30" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a fixed condition.
			$out   = array();
			foreach ( (array) $rows as $row ) {
				$d     = wp_easycart_withdrawals::describe( $row );
				$lines = array();
				foreach ( $d['lines'] as $line_id => $units ) {
					$lines[] = array(
						'line_id'  => (int) $line_id,
						'title'    => wp_easycart_abilities_setup::text( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ec_orderdetail WHERE orderdetail_id = %d', (int) $line_id ) ) ),
						'quantity' => (int) $units,
					);
				}
				$out[] = array(
					'withdrawal_id' => (int) $d['withdrawal_id'],
					'order_id'      => (int) $d['order_id'],
					'customer'      => wp_easycart_abilities_setup::text( $d['name'] ),
					'email'         => (string) $d['email'],
					'whole_order'   => ! empty( $d['whole'] ),
					'lines'         => $lines,
					'reason'        => wp_easycart_abilities_setup::text( $d['reason'] ),
					'note'          => wp_easycart_abilities_setup::text( $d['note'] ),
					'received'      => (string) $d['submitted_at'] . ' UTC',
					'in_time'       => null === $d['in_time'] ? null : (bool) $d['in_time'],
					'status'        => (string) $d['status'],
					'order_url'     => $d['order_id'] ? wp_easycart_abilities_store::order_url( $d['order_id'] ) : '',
				);
			}
			/* translators: %d: number of statements */
			return wp_easycart_abilities::answer( sprintf( __( '%d EU withdrawal statements.', 'wp-easycart' ), count( $out ) ), array( 'withdrawals' => $out ) );
		}

		/**
		 * Mark a statement handled.
		 *
		 * @param array $in withdrawal_id.
		 * @return array|WP_Error
		 */
		public static function mark_handled( $in ) {
			if ( ! class_exists( 'wp_easycart_withdrawals' ) ) {
				return new WP_Error( 'wp_easycart_withdrawals', __( 'EU withdrawal statements are not set up in this store.', 'wp-easycart' ) );
			}
			$id      = isset( $in['withdrawal_id'] ) ? absint( $in['withdrawal_id'] ) : 0;
			$changed = $id ? wp_easycart_withdrawals::mark_handled( $id, get_current_user_id() ) : false;
			return wp_easycart_abilities::answer(
				$changed ? __( 'Marked handled; it is on the order’s timeline.', 'wp-easycart' ) : __( 'Nothing changed: that statement is already handled or doesn’t exist.', 'wp-easycart' ),
				array(
					'withdrawal_id' => $id,
					'changed'       => (bool) $changed,
				)
			);
		}

		/**
		 * Work out a refund and the link to make it.
		 *
		 * @param array $in order_id, items, all_items, refund_shipping, restock.
		 * @return array|WP_Error
		 */
		public static function prepare_refund( $in ) {
			global $wpdb;
			$order_id = isset( $in['order_id'] ) ? absint( $in['order_id'] ) : 0;
			$order    = $order_id ? wp_easycart_abilities_store::order_row( $order_id ) : null;
			if ( ! $order ) {
				return new WP_Error( 'wp_easycart_order', __( 'There is no order with that number.', 'wp-easycart' ) );
			}
			$lines = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_orderdetail WHERE order_id = %d ORDER BY orderdetail_id', $order_id ) ) as $line ) {
				$refunded                             = isset( $line->refunded_quantity ) ? (int) $line->refunded_quantity : 0;
				$lines[ (int) $line->orderdetail_id ] = array(
					'line_id'  => (int) $line->orderdetail_id,
					'title'    => wp_easycart_abilities_setup::text( $line->title ),
					'unit'     => (float) $line->unit_price,
					'left'     => max( 0, (int) $line->quantity - $refunded ),
					'refunded' => $refunded,
				);
			}
			$pick = array();
			if ( ! empty( $in['all_items'] ) ) {
				foreach ( $lines as $id => $line ) {
					if ( $line['left'] > 0 ) {
						$pick[ $id ] = $line['left'];
					}
				}
			} else {
				foreach ( isset( $in['items'] ) ? (array) $in['items'] : array() as $item ) {
					$id = isset( $item['line_id'] ) ? (int) $item['line_id'] : 0;
					if ( ! isset( $lines[ $id ] ) ) {
						return new WP_Error( 'wp_easycart_refund_line', __( 'That line isn’t on this order; see lines in this answer.', 'wp-easycart' ), array( 'lines' => array_values( $lines ) ) );
					}
					if ( $lines[ $id ]['left'] <= 0 ) {
						continue;
					}
					$pick[ $id ] = max( 1, min( $lines[ $id ]['left'], isset( $item['quantity'] ) ? (int) $item['quantity'] : $lines[ $id ]['left'] ) );
				}
			}
			$shipping = ! empty( $in['refund_shipping'] );
			if ( ! $pick && ! $shipping ) {
				return wp_easycart_abilities::answer(
					__( 'Say which lines to refund ( items or all_items ), or refund_shipping.', 'wp-easycart' ),
					array( 'lines' => array_values( $lines ) )
				);
			}
			$amount = 0.0;
			$chosen = array();
			foreach ( $pick as $id => $qty ) {
				$amount  += $lines[ $id ]['unit'] * $qty;
				$chosen[] = array(
					'line_id'  => $id,
					'title'    => $lines[ $id ]['title'],
					'quantity' => $qty,
					'amount'   => wp_easycart_abilities::money( $lines[ $id ]['unit'] * $qty ),
				);
			}
			if ( $shipping ) {
				$amount += (float) $order->shipping_total;
			}
			$payments = array();
			if ( class_exists( 'wp_easycart_order_refunds' ) ) {
				foreach ( (array) wp_easycart_order_refunds::payments( $order ) as $payment ) {
					$payment    = (array) $payment;
					$payments[] = array(
						'name'       => wp_easycart_abilities_setup::text( isset( $payment['name'] ) ? $payment['name'] : '' ),
						'refundable' => wp_easycart_abilities::money( isset( $payment['refundable'] ) ? $payment['refundable'] : 0 ),
						'goes_back'  => ! isset( $payment['route'] ) || 'record' !== $payment['route'],
					);
				}
			}
			/* The refund window is WP EasyCart PRO's; it fills itself in from the link since PRO 6.0.7 ( prefill_refund() ). */
			$pro    = class_exists( 'wp_easycart_admin_pro_gate' ) && wp_easycart_admin_pro_gate::is_enabled( array( 'min_version' => '6.0.0' ) );
			$filled = $pro && wp_easycart_admin_pro_gate::is_enabled( array( 'min_version' => '6.0.7' ) );
			$url    = wp_easycart_abilities_store::order_url( $order_id );
			if ( $pro ) {
				$spec = array();
				foreach ( $pick as $id => $qty ) {
					$spec[] = $id . ':' . $qty;
				}
				$url .= '&ecodv2_open=refund' . ( $spec ? '&ecodv2_refund=' . implode( ',', $spec ) : '' ) . ( isset( $in['restock'] ) ? '&ecodv2_refund_restock=' . ( $in['restock'] ? '1' : '0' ) : '' ) . ( $shipping ? '&ecodv2_refund_shipping=1' : '' );
			}
			$withdrawals = array();
			if ( class_exists( 'wp_easycart_withdrawals' ) && $wpdb->get_var( "SHOW TABLES LIKE 'ec_order_withdrawal'" ) ) {
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT withdrawal_id FROM ec_order_withdrawal WHERE order_id = %d AND withdrawal_status = 'received'", $order_id ) ) as $row ) {
					$withdrawals[] = (int) $row->withdrawal_id;
				}
			}
			if ( $filled ) {
				/* translators: %s: amount */
				$summary = sprintf( __( 'About %s before tax and fees. Open the link: the refund window is filled in, and the store owner checks it and presses Refund.', 'wp-easycart' ), wp_easycart_abilities::money( $amount ) );
			} elseif ( $pro ) {
				/* translators: %s: amount */
				$summary = sprintf( __( 'About %s before tax and fees. Open the link: the refund window opens, and the store owner ticks these lines and presses Refund ( WP EasyCart PRO 6.0.7 fills them in ).', 'wp-easycart' ), wp_easycart_abilities::money( $amount ) );
			} else {
				/* translators: %s: amount */
				$summary = sprintf( __( 'About %s before tax and fees. Refunds are made in WP EasyCart PRO’s refund window; without it, the store owner refunds in the payment provider and changes the order’s status.', 'wp-easycart' ), wp_easycart_abilities::money( $amount ) );
			}
			return wp_easycart_abilities::answer(
				$summary,
				array(
					'order_id'             => $order_id,
					'refund'               => $chosen,
					'refund_shipping'      => $shipping,
					'estimate'             => wp_easycart_abilities::money( $amount ),
					'payments'             => $payments,
					'lines'                => array_values( $lines ),
					'open_withdrawals'     => $withdrawals,
					'refund_window_filled' => $filled,
					/* 6.0.8: the refund email, about that refund ( the window's Email the customer box; send-order-email refund later ). */
					'refund_email'         => $pro ? ( get_option( 'ec_option_auto_send_refund_email' ) ? __( 'The refund window’s “Email the customer” box starts ticked: the customer gets the refund email about this refund, with a note the store owner can type there. send-order-email with kind refund sends it again later.', 'wp-easycart' ) : __( 'The refund window’s “Email the customer” box starts unticked: tick it to send the refund email about this refund, or use send-order-email with kind refund after.', 'wp-easycart' ) ) : '',
				),
				array( __( 'Open the refund', 'wp-easycart' ) => $url )
			);
		}

		/**
		 * The returns page a reply may link: a published page of its own, never the home page or one of the store's pages ( a
		 * returns setting left on the home page sent customers looking for the policy to the front page ).
		 *
		 * @param array $returns wp_easycart_checkout_policies::pages()['returns'].
		 * @return array url ( '' when none to link ), note ( why none, for the assistant ).
		 */
		private static function returns_page( $returns ) {
			$url     = isset( $returns['url'] ) ? (string) $returns['url'] : '';
			$post_id = isset( $returns['post_id'] ) ? (int) $returns['post_id'] : 0;
			$status  = isset( $returns['status'] ) ? (string) $returns['status'] : '';
			$fix     = __( 'Settings › Search & AI › Returns', 'wp-easycart' );
			if ( '' === $url ) {
				/* translators: %s: where the returns page is set */
				return array(
					'url'  => '',
					'note' => sprintf( __( 'The store has no returns page to link; leave a link out ( the store owner can choose one in %s ).', 'wp-easycart' ), $fix ),
				);
			}
			$store_pages = array_filter(
				array(
					(int) get_option( 'page_on_front' ),
					(int) get_option( 'page_for_posts' ),
					(int) get_option( 'ec_option_storepage' ),
					(int) get_option( 'ec_option_cartpage' ),
					(int) get_option( 'ec_option_accountpage' ),
				)
			);
			$is_home = untrailingslashit( $url ) === untrailingslashit( home_url( '/' ) );
			if ( $is_home || ( $post_id && in_array( $post_id, $store_pages, true ) ) ) {
				/* translators: %s: where the returns page is set */
				return array(
					'url'  => '',
					'note' => sprintf( __( 'The returns page setting points at the home page or a store page, not a returns policy, so leave a link out and tell the store owner to choose the right page in %s.', 'wp-easycart' ), $fix ),
				);
			}
			if ( 'publish' !== $status ) {
				return array(
					'url'  => '',
					'note' => __( 'The returns page isn’t published yet, so leave a link out.', 'wp-easycart' ),
				);
			}
			return array(
				'url'  => $url,
				'note' => '',
			);
		}

		/**
		 * The facts for a reply.
		 *
		 * @param array $in order_id.
		 * @return array|WP_Error
		 */
		public static function reply_facts( $in ) {
			$order = wp_easycart_abilities_store::get_order( $in );
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			$returns = class_exists( 'wp_easycart_checkout_policies' ) ? wp_easycart_checkout_policies::pages() : array();
			$days    = class_exists( 'wp_easycart_withdrawals' ) && method_exists( 'wp_easycart_withdrawals', 'settings' ) ? wp_easycart_withdrawals::settings() : array();
			$page    = self::returns_page( isset( $returns['returns'] ) ? (array) $returns['returns'] : array() );
			unset( $order['links'] );
			return wp_easycart_abilities::answer(
				__( 'Write the reply in the store’s voice; the store owner sends it from the order screen ( Send Email › Message ).', 'wp-easycart' ) . ( '' !== $page['note'] ? ' ' . $page['note'] : '' ),
				array(
					'store'             => class_exists( 'wp_easycart_business' ) && '' !== trim( (string) wp_easycart_business::name() ) ? (string) wp_easycart_business::name() : get_bloginfo( 'name' ),
					'order'             => $order,
					'returns_page'      => $page['url'],
					'returns_page_note' => $page['note'],
					'withdrawal_days'   => isset( $days['days'] ) ? (int) $days['days'] : null,
				),
				array( __( 'Open the order to send it', 'wp-easycart' ) => wp_easycart_abilities_store::order_url( $order['order_id'] ) )
			);
		}
	}

endif;
