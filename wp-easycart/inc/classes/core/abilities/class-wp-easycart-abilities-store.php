<?php
/**
 * WP EasyCart — the store abilities for AI assistants ( 6.0.7 ): find records, read an order, what changed since the last check,
 * sales, Recent changes and Undo, help articles and ideas to grow. Each wraps what the admin shows ( the admin search, the order
 * screen, Reports, the settings history, the help index, the Settings home's Grow list ); see wp_easycart_abilities.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities_store' ) ) :

	/**
	 * The store abilities.
	 */
	class wp_easycart_abilities_store {

		/**
		 * The definitions ( see wp_easycart_abilities::definitions() ).
		 *
		 * @return array
		 */
		public static function definitions() {
			$any = array( 'wpec_manager', 'wpec_settings', 'wpec_orders', 'wpec_products', 'wpec_reports' );
			return array(
				'find-records'        => array(
					'label'       => __( 'Find orders, customers and products', 'wp-easycart' ),
					'description' => 'Search the store as its admin search does: an order number ( #1234 ), an email, a SKU, a tracking number or words. Answers groups ( orders, customers, products, subscriptions, catalog ) with each record\'s title, a line about it and its admin link. Only what the signed-in user may see.',
					'category'    => 'wp-easycart-orders',
					'caps'        => $any,
					'input'       => array(
						'query' => array( 'type' => 'string' ),
						'scope' => array(
							'type'        => 'string',
							'description' => 'One group only: orders, customers, products, subscriptions or catalog.',
						),
					),
					'required'    => array( 'query' ),
					'callback'    => array( __CLASS__, 'find_records' ),
				),
				'get-order'           => array(
					'label'       => __( 'Get an order', 'wp-easycart' ),
					'description' => 'One order: status, payment, what it costs, its lines, where it ships, tracking and packages, and what to do next ( ship, mark picked up, wait for payment ).',
					'category'    => 'wp-easycart-orders',
					'caps'        => array( 'wpec_orders' ),
					'input'       => array(
						'order_id' => array( 'type' => 'integer' ),
					),
					'required'    => array( 'order_id' ),
					'callback'    => array( __CLASS__, 'get_order' ),
				),
				'get-changes-since'   => array(
					'label'       => __( 'Get what changed since the last check', 'wp-easycart' ),
					'description' => 'What happened in the store since a cursor ( the last 24 hours without one ): new orders and whether they are paid, how many orders wait to ship, EU withdrawal statements, products low on stock, emails that failed and new reviews. Keep the cursor it answers and pass it next time.',
					'category'    => 'wp-easycart-reports',
					'caps'        => $any,
					'input'       => array(
						'cursor' => array( 'type' => 'string' ),
					),
					'callback'    => array( __CLASS__, 'changes_since' ),
				),
				'get-sales-summary'   => array(
					'label'       => __( 'Get a sales summary', 'wp-easycart' ),
					'description' => 'Sales for a date range as Reports counts them ( sales, net, orders, average order, items, customers, refunds, shipping, tax, discounts ), compared with the range before when asked, and the insights Reports shows. Dates are Y-m-d in the store\'s time zone; the last 30 days when left out.',
					'category'    => 'wp-easycart-reports',
					'caps'        => array( 'wpec_reports' ),
					'input'       => array(
						'start'   => array( 'type' => 'string' ),
						'end'     => array( 'type' => 'string' ),
						'compare' => array(
							'type'        => 'boolean',
							'description' => 'Compare with the range just before.',
						),
					),
					'callback'    => array( __CLASS__, 'sales_summary' ),
				),
				'list-recent-changes' => array(
					'label'       => __( 'List recent changes', 'wp-easycart' ),
					'description' => 'The store\'s Recent changes: each batch of setting, tax and shipping changes, who made it and from where ( a settings page, Store setup, an AI assistant ), and whether undo-change can put it back.',
					'category'    => 'wp-easycart-reports',
					'caps'        => array( 'wpec_settings' ),
					'input'       => array(
						'limit'          => array( 'type' => 'integer' ),
						'assistant_only' => array( 'type' => 'boolean' ),
					),
					'callback'    => array( __CLASS__, 'recent_changes' ),
				),
				'undo-change'         => array(
					'label'       => __( 'Undo a change', 'wp-easycart' ),
					'description' => 'Put a batch from Recent changes back as it was ( by its batch id ). A value someone changed since is left as it is and named. Ask the store owner first.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'change',
					'caps'        => array( 'wpec_settings' ),
					'input'       => array(
						'batch' => array( 'type' => 'string' ),
					),
					'required'    => array( 'batch' ),
					'callback'    => array( __CLASS__, 'undo_change' ),
				),
				'search-help'         => array(
					'label'       => __( 'Search WP EasyCart help', 'wp-easycart' ),
					'description' => 'WP EasyCart help articles ( docs.wpeasycart.com ) that match a question, with their links. Nothing is sent anywhere: the list ships with the plugin.',
					'category'    => 'wp-easycart-setup',
					'caps'        => $any,
					'input'       => array(
						'query' => array( 'type' => 'string' ),
					),
					'required'    => array( 'query' ),
					'callback'    => array( __CLASS__, 'search_help' ),
				),
				'list-growth-ideas'   => array(
					'label'       => __( 'List ideas to grow', 'wp-easycart' ),
					'description' => 'The Settings home\'s ideas to grow sales ( cart reminders, review requests, offers, brands, the Google feed, AI crawler access, checkout protection, order sources ), each done or not, with what it needs and its link.',
					'category'    => 'wp-easycart-reports',
					'caps'        => array( 'wpec_settings' ),
					'callback'    => array( __CLASS__, 'growth_ideas' ),
				),
				/* 6.0.8 ( Store links, D12: read only; fixes stay on Diagnostics › Store links ) */
				'check-store-link'    => array(
					'label'       => __( 'Check a store link', 'wp-easycart' ),
					'description' => 'Why a product, category or brand page says Page not found. With a url ( or a path like /store/blue-mug/ ): each step WordPress takes ( the server, the store\'s address, WordPress\'s rule, the store item page, the product ), where it stops working, the closest item for a mistyped name, and what shoppers get when the page is opened ( live, on by default ). Without one: the store\'s link problems, the store addresses shoppers hit Page not found on with the item each most likely meant, and what WP EasyCart fixed on its own. Read only: the answer links Diagnostics › Store links, where the store owner fixes each in one click.',
					'category'    => 'wp-easycart-setup',
					'caps'        => array( 'wpec_diagnostics', 'wpec_manager', 'wpec_products', 'wpec_settings' ),
					'input'       => array(
						'url'  => array(
							'type'        => 'string',
							'description' => 'An address on this store, or a path such as /store/blue-mug/.',
						),
						'live' => array(
							'type'        => 'boolean',
							'description' => 'Open the address as a shopper would ( default true ).',
						),
					),
					'callback'    => array( __CLASS__, 'check_store_link' ),
				),
			);
		}

		/* ---- Store links ---- */

		/**
		 * Check one store link, or the whole store's ( Diagnostics › Store links, read only ).
		 *
		 * @param array $in url, live.
		 * @return array|WP_Error
		 */
		public static function check_store_link( $in ) {
			if ( ! class_exists( 'wp_easycart_store_links' ) ) {
				return new WP_Error( 'wp_easycart_store_links', __( 'Store links is not available.', 'wp-easycart' ) );
			}
			$page  = admin_url( 'admin.php?page=wp-easycart-status&subpage=store-links' );
			$words = function ( $fixes ) {
				$out = array();
				foreach ( (array) $fixes as $fix ) {
					$out[] = wp_strip_all_tags( (string) $fix['label'] );
				}
				return $out;
			};
			$raw = isset( $in['url'] ) ? trim( (string) $in['url'] ) : '';
			if ( '' !== $raw ) {
				$url = wp_easycart_store_links::clean_url( sanitize_text_field( $raw ) );
				if ( is_wp_error( $url ) ) {
					return $url;
				}
				$trace = wp_easycart_store_links::trace( $url );
				$steps = array();
				foreach ( $trace['steps'] as $step ) {
					$steps[] = array(
						'step'  => $step['title'],
						'state' => $step['state'],
						'text'  => $step['text'],
						'fixes' => $words( $step['fixes'] ),
					);
				}
				$live = ( ! isset( $in['live'] ) || ! empty( $in['live'] ) ) && 'info' !== $trace['verdict']['state'] ? wp_easycart_store_links::live( $url ) : null;
				return wp_easycart_abilities::answer(
					$trace['verdict']['text'],
					array(
						'address' => $trace['path'],
						'result'  => $trace['verdict']['state'],
						'steps'   => $steps,
						'item'    => $trace['item'] ? wp_easycart_store_links::item_words( $trace['item'] ) : '',
						'live'    => $live ? array(
							'code'   => (int) $live['code'],
							'text'   => $live['text'],
							'cached' => ! empty( $live['cached'] ),
						) : null,
					),
					array( __( 'Test it on Store links', 'wp-easycart' ) => wp_easycart_store_links::admin_url( $url ) )
				);
			}
			$scan     = wp_easycart_store_links::scan();
			$problems = array();
			foreach ( $scan['problems'] as $problem ) {
				$problems[] = array(
					'title' => $problem['title'],
					'state' => $problem['state'],
					'text'  => $problem['text'],
					'fixes' => $words( $problem['fixes'] ),
				);
			}
			$missing = array();
			foreach ( wp_easycart_store_links::not_found( wp_easycart_store_links::NOT_FOUND_DAYS, 20 ) as $row ) {
				$missing[] = array(
					'address'    => wp_easycart_store_links::shown_path( $row['path'] ),
					'hits'       => $row['hits'],
					'from'       => $row['from'],
					'best_match' => $row['match'] ? $row['match']['words'] . ' ' . $row['match']['path'] : '',
				);
			}
			return wp_easycart_abilities::answer(
				$problems ? sprintf( /* translators: %d: number of problems */ _n( '%d link problem needs the store owner.', '%d link problems need the store owner.', count( $problems ), 'wp-easycart' ), count( $problems ) ) : __( 'Every store link checks out.', 'wp-easycart' ),
				array(
					'checked'         => (int) $scan['items'],
					'problems'        => $problems,
					'dismissed'       => isset( $scan['dismissed'] ) ? wp_list_pluck( $scan['dismissed'], 'title' ) : array(), /* the store owner chose not to fix these */
					'not_found'       => $missing,
					'fixed_on_its_own' => array_slice( wp_list_pluck( wp_easycart_store_links::log_entries( 30 ), 'text' ), 0, 8 ),
				),
				array( __( 'Diagnostics › Store links', 'wp-easycart' ) => $page )
			);
		}

		/* ---- Find ---- */

		/**
		 * Find records as the admin search does.
		 *
		 * @param array $in query, scope.
		 * @return array|WP_Error
		 */
		public static function find_records( $in ) {
			if ( ! class_exists( 'wp_easycart_admin_search' ) ) {
				return new WP_Error( 'wp_easycart_search', __( 'The admin search is not available.', 'wp-easycart' ) );
			}
			$q     = isset( $in['query'] ) ? sanitize_text_field( (string) $in['query'] ) : '';
			$scope = isset( $in['scope'] ) ? sanitize_key( (string) $in['scope'] ) : '';
			$found = wp_easycart_admin_search::records( $q, $scope );
			$out   = array();
			$count = 0;
			foreach ( (array) $found['groups'] as $group ) {
				$items = array();
				foreach ( (array) $group['items'] as $item ) {
					$item    = (array) $item;
					$items[] = array(
						'id'    => isset( $item['id'] ) ? $item['id'] : '',
						'title' => wp_easycart_abilities_setup::text( isset( $item['title'] ) ? $item['title'] : '' ),
						'about' => wp_easycart_abilities_setup::text( isset( $item['sub'] ) ? $item['sub'] : '' ),
						'badge' => wp_easycart_abilities_setup::text( isset( $item['badge'] ) ? ( is_array( $item['badge'] ) ? reset( $item['badge'] ) : $item['badge'] ) : '' ),
						'exact' => ! empty( $item['hit'] ),
						'url'   => isset( $item['url'] ) ? esc_url_raw( (string) $item['url'] ) : '',
					);
					++$count;
				}
				$out[] = array(
					'group' => isset( $group['key'] ) ? (string) $group['key'] : '',
					'label' => wp_easycart_abilities_setup::text( isset( $group['label'] ) ? $group['label'] : '' ),
					'items' => $items,
					'more'  => ! empty( $group['more'] ),
				);
			}
			/* translators: 1: number of records, 2: what was searched */
			return wp_easycart_abilities::answer( sprintf( __( '%1$d records found for “%2$s”.', 'wp-easycart' ), $count, $q ), array( 'groups' => $out ) );
		}

		/* ---- An order ---- */

		/**
		 * An order row the order screen reads ( with is_approved ), or null.
		 *
		 * @param int $order_id Order.
		 * @return object|null
		 */
		public static function order_row( $order_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_order.*, ec_orderstatus.is_approved, ec_orderstatus.order_status FROM ec_order LEFT JOIN ec_orderstatus ON ec_orderstatus.status_id = ec_order.orderstatus_id WHERE ec_order.order_id = %d', (int) $order_id ) );
			/* 6.0.8: an order at a location the person does not work at is not found. */
			if ( $row && class_exists( 'wp_easycart_staff_locations' ) && ! wp_easycart_staff_locations::can_see_order( $row ) ) {
				return null;
			}
			return $row;
		}

		/** The order screen's address. */
		public static function order_url( $order_id ) {
			return admin_url( 'admin.php?page=wp-easycart-orders&subpage=orders&order_id=' . (int) $order_id . '&ec_admin_form_action=edit' );
		}

		/** An order's address in one line. */
		private static function address_line( $order, $side ) {
			if ( class_exists( 'wp_easycart_address' ) && method_exists( 'wp_easycart_address', 'one_line' ) ) {
				return wp_easycart_abilities_setup::text( wp_easycart_address::one_line( $order, $side, array( 'country' => 'always' ) ) );
			}
			$p = $side . '_';
			return trim( implode( ', ', array_filter( array( $order->{$p . 'first_name'} . ' ' . $order->{$p . 'last_name'}, $order->{$p . 'address_line_1'}, $order->{$p . 'city'}, $order->{$p . 'state'}, $order->{$p . 'zip'}, $order->{$p . 'country'} ) ) ) );
		}

		/**
		 * One order, as the order screen reads it.
		 *
		 * @param array $in order_id.
		 * @return array|WP_Error
		 */
		public static function get_order( $in ) {
			global $wpdb;
			$order_id = isset( $in['order_id'] ) ? absint( $in['order_id'] ) : 0;
			$order    = $order_id ? self::order_row( $order_id ) : null;
			if ( ! $order ) {
				return new WP_Error( 'wp_easycart_order', __( 'There is no order with that number.', 'wp-easycart' ) );
			}
			$lines = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT orderdetail_id, title, model_number, quantity, unit_price, total_price, optionitem_name_1, optionitem_name_2, optionitem_name_3, optionitem_name_4, optionitem_name_5, is_download, is_giftcard FROM ec_orderdetail WHERE order_id = %d ORDER BY orderdetail_id', $order_id ) ) as $line ) {
				$choices = array_values( array_filter( array( $line->optionitem_name_1, $line->optionitem_name_2, $line->optionitem_name_3, $line->optionitem_name_4, $line->optionitem_name_5 ) ) );
				$record  = array(
					'title'    => wp_easycart_abilities_setup::text( $line->title ),
					'sku'      => (string) $line->model_number,
					'quantity' => (int) $line->quantity,
					'choices'  => array_map( array( 'wp_easycart_abilities_setup', 'text' ), $choices ),
					'price'    => wp_easycart_abilities::money( $line->unit_price ),
					'total'    => wp_easycart_abilities::money( $line->total_price ),
				);
				/* 6.0.8: a product form's answers ( a file by its name ). */
				$form_rows = class_exists( 'wp_easycart_product_forms' ) ? wp_easycart_product_forms::line_rows(
					array(
						'orderdetail_id' => (int) $line->orderdetail_id,
						'order_id'       => $order_id,
					),
					'admin'
				) : array();
				if ( $form_rows ) {
					$record['form_answers'] = array();
					foreach ( $form_rows as $form_row ) {
						$record['form_answers'][] = array(
							'label' => wp_easycart_abilities_setup::text( $form_row['label'] ),
							'value' => wp_easycart_abilities_setup::text( $form_row['value'] ),
						);
					}
				}
				$lines[] = $record;
			}
			$ful      = class_exists( 'wp_easycart_admin_order_screen' ) ? wp_easycart_admin_order_screen::fulfillment( $order ) : array( 'state' => '' );
			$payments = class_exists( 'wp_easycart_order_payments' ) ? wp_easycart_order_payments::summary( $order ) : array( 'state' => '' );
			$next     = null;
			if ( class_exists( 'wp_easycart_admin_order_screen' ) ) {
				$next = wp_easycart_admin_order_screen::next_step(
					$order,
					array(
						'fulfillment'  => $ful['state'],
						'payment'      => isset( $payments['state'] ) ? $payments['state'] : '',
						'local_pickup' => ! empty( $ful['local_pickup'] ),
					)
				);
			}
			$tracking = array();
			if ( class_exists( 'wp_easycart_admin_order_screen' ) && method_exists( 'wp_easycart_admin_order_screen', 'tracking_list' ) ) {
				foreach ( (array) wp_easycart_admin_order_screen::tracking_list( $order ) as $row ) {
					$row        = (array) $row;
					$tracking[] = array(
						'carrier' => isset( $row['carrier'] ) ? wp_easycart_abilities_setup::text( $row['carrier'] ) : '',
						'number'  => isset( $row['tracking'] ) ? (string) $row['tracking'] : ( isset( $row['number'] ) ? (string) $row['number'] : '' ),
						'url'     => isset( $row['url'] ) ? esc_url_raw( (string) $row['url'] ) : '',
					);
				}
			}
			$status = function_exists( 'wp_easycart_order_status_label' ) ? wp_easycart_order_status_label( $order ) : ( isset( $order->order_status ) ? (string) $order->order_status : '' );
			if ( '' === trim( (string) $status ) ) {
				/* translators: %d: order status id */
				$status = sprintf( __( 'Status %d ( no longer in Settings › Order statuses )', 'wp-easycart' ), (int) $order->orderstatus_id );
			}
			$data = array(
				'order_id'    => (int) $order->order_id,
				'placed'      => (string) $order->order_date,
				'status'      => wp_easycart_abilities_setup::text( $status ),
				'paid'        => ! empty( $order->is_approved ),
				'payment'     => isset( $payments['state'] ) ? (string) $payments['state'] : '',
				'fulfillment' => (string) $ful['state'],
				'pickup'      => ! empty( $ful['local_pickup'] ),
				'customer'    => array(
					'name'  => wp_easycart_abilities_setup::text( trim( $order->billing_first_name . ' ' . $order->billing_last_name ) ),
					'email' => (string) $order->user_email,
				),
				'ship_to'     => self::address_line( $order, 'shipping' ),
				'shipping'    => wp_easycart_abilities_setup::text( $order->shipping_method ),
				'lines'       => $lines,
				'totals'      => array(
					'subtotal' => wp_easycart_abilities::money( $order->sub_total ),
					'shipping' => wp_easycart_abilities::money( $order->shipping_total ),
					'tax'      => wp_easycart_abilities::money( (float) $order->tax_total + (float) $order->vat_total + (float) $order->gst_total + (float) $order->pst_total + (float) $order->hst_total + (float) $order->duty_total ),
					'discount' => wp_easycart_abilities::money( $order->discount_total ),
					'total'    => wp_easycart_abilities::money( $order->grand_total ),
					'refunded' => wp_easycart_abilities::money( $order->refund_total ),
				),
				'tracking'    => $tracking,
				'next'        => $next ? wp_easycart_abilities_setup::text( isset( $next['title'] ) ? $next['title'] : ( isset( $next['label'] ) ? $next['label'] : '' ) ) : '',
			);
			/* 6.0.7 ( Batch 8 ): what the customer still owes and the link that pays it, so an assistant can say when to follow up. */
			if ( isset( $payments['state'] ) && in_array( $payments['state'], array( 'unpaid', 'partial' ), true ) ) {
				$data['owes'] = wp_easycart_abilities::money( isset( $payments['due'] ) ? $payments['due'] : $order->grand_total );
				if ( class_exists( 'wp_easycart_order_pay' ) && method_exists( 'wp_easycart_order_pay', 'available' ) && wp_easycart_order_pay::available() && method_exists( 'wp_easycart_order_pay', 'url' ) ) {
					$data['pay_link'] = (string) wp_easycart_order_pay::url( (int) $order->order_id );
				}
			}
			/* translators: 1: order number, 2: status, 3: total */
			return wp_easycart_abilities::answer( sprintf( __( 'Order %1$d: %2$s, %3$s.', 'wp-easycart' ), (int) $order->order_id, $data['status'], $data['totals']['total'] ), $data, array( __( 'Open the order', 'wp-easycart' ) => self::order_url( $order_id ) ) );
		}

		/* ---- What changed ---- */

		/**
		 * A cursor: the last order id seen, the database's clock and UTC.
		 *
		 * @param string $cursor Cursor.
		 * @return array|null order, db, gmt
		 */
		private static function read_cursor( $cursor ) {
			$raw   = base64_decode( strtr( (string) $cursor, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the cursor this ability handed out.
			$parts = false !== $raw ? explode( '|', $raw ) : array();
			if ( 3 !== count( $parts ) || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $parts[1] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $parts[2] ) ) {
				return null;
			}
			return array(
				'order' => (int) $parts[0],
				'db'    => $parts[1],
				'gmt'   => $parts[2],
			);
		}

		/**
		 * What changed since a cursor.
		 *
		 * @param array $in cursor.
		 * @return array
		 */
		public static function changes_since( $in ) {
			global $wpdb;
			$db_now = (string) $wpdb->get_var( 'SELECT NOW()' );
			$from   = self::read_cursor( isset( $in['cursor'] ) ? $in['cursor'] : '' );
			if ( ! $from ) {
				$from = array(
					'order' => 0,
					'db'    => (string) $wpdb->get_var( 'SELECT DATE_SUB( NOW(), INTERVAL 1 DAY )' ),
					'gmt'   => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
				);
			}
			if ( $from['order'] > 0 ) {
				$orders = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_order.order_id, ec_order.order_date, ec_order.grand_total, ec_order.billing_first_name, ec_order.billing_last_name, ec_orderstatus.is_approved FROM ec_order LEFT JOIN ec_orderstatus ON ec_orderstatus.status_id = ec_order.orderstatus_id WHERE ec_order.order_id > %d' . ( class_exists( 'wp_easycart_staff_locations' ) ? wp_easycart_staff_locations::sql( 'ec_order' ) : '' ) . ' ORDER BY ec_order.order_id DESC LIMIT 50', $from['order'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the staff limit is fixed SQL and integers.
			} else {
				$orders = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_order.order_id, ec_order.order_date, ec_order.grand_total, ec_order.billing_first_name, ec_order.billing_last_name, ec_orderstatus.is_approved FROM ec_order LEFT JOIN ec_orderstatus ON ec_orderstatus.status_id = ec_order.orderstatus_id WHERE ec_order.order_date >= %s' . ( class_exists( 'wp_easycart_staff_locations' ) ? wp_easycart_staff_locations::sql( 'ec_order' ) : '' ) . ' ORDER BY ec_order.order_id DESC LIMIT 50', $from['db'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- as above.
			}
			$last = (int) $wpdb->get_var( 'SELECT MAX( order_id ) FROM ec_order' );
			$new  = array();
			$paid = 0;
			foreach ( (array) $orders as $row ) {
				$new[] = array(
					'order_id' => (int) $row->order_id,
					'placed'   => (string) $row->order_date,
					'customer' => wp_easycart_abilities_setup::text( trim( $row->billing_first_name . ' ' . $row->billing_last_name ) ),
					'total'    => wp_easycart_abilities::money( $row->grand_total ),
					'paid'     => ! empty( $row->is_approved ),
				);
				$paid += empty( $row->is_approved ) ? 0 : 1;
			}
			$to_ship = 0;
			if ( class_exists( 'wp_easycart_admin_order_table' ) && method_exists( 'wp_easycart_admin_order_table', 'unfulfilled_where' ) ) {
				$where   = wp_easycart_admin_order_table::unfulfilled_where() . ( class_exists( 'wp_easycart_staff_locations' ) ? wp_easycart_staff_locations::sql( 'ec_order' ) : '' );
				$to_ship = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_order LEFT JOIN ec_orderstatus ON ( ec_orderstatus.status_id = ec_order.orderstatus_id ) WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- unfulfilled_where() is a fixed fragment.
			}
			$withdrawals = array();
			if ( $wpdb->get_var( "SHOW TABLES LIKE 'ec_order_withdrawal'" ) ) {
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT order_id, submitted_at, withdrawal_status FROM ec_order_withdrawal WHERE submitted_at > %s ORDER BY submitted_at DESC LIMIT 20', $from['gmt'] ) ) as $row ) {
					$withdrawals[] = array(
						'order_id' => (int) $row->order_id,
						'received' => (string) $row->submitted_at . ' UTC',
						'status'   => (string) $row->withdrawal_status,
					);
				}
			}
			$threshold = (int) get_option( 'ec_option_low_stock_trigger_total', 5 );
			$threshold = $threshold > 0 ? $threshold : 5;
			$low       = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, title, stock_quantity FROM ec_product WHERE activate_in_store = 1 AND show_stock_quantity = 1 AND use_optionitem_quantity_tracking = 0 AND stock_quantity <= %d ORDER BY stock_quantity ASC LIMIT 20', $threshold ) ) as $row ) {
				$low[] = array(
					'product_id' => (int) $row->product_id,
					'title'      => wp_easycart_abilities_setup::text( $row->title ),
					'stock'      => (int) $row->stock_quantity,
				);
			}
			$failed = 0;
			if ( class_exists( 'ec_email' ) && method_exists( 'ec_email', 'tables_exist' ) && ec_email::tables_exist() ) {
				$failed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_email_log WHERE status = 'failed' AND created_at > %s", $from['db'] ) );
			}
			$reviews = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_review WHERE date_submitted > %s', $from['db'] ) );
			$cursor  = rtrim( strtr( base64_encode( max( $last, $from['order'] ) . '|' . $db_now . '|' . gmdate( 'Y-m-d H:i:s' ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- an opaque cursor.
			$summary = sprintf(
				/* translators: 1: new orders, 2: paid, 3: waiting to ship, 4: withdrawals, 5: low stock, 6: failed emails, 7: reviews */
				__( '%1$d new orders ( %2$d paid ), %3$d waiting to ship, %4$d EU withdrawals, %5$d products low on stock, %6$d failed emails, %7$d new reviews.', 'wp-easycart' ),
				count( $new ),
				$paid,
				$to_ship,
				count( $withdrawals ),
				count( $low ),
				$failed,
				$reviews
			);
			return wp_easycart_abilities::answer(
				$summary,
				array(
					'since'         => $from['gmt'] . ' UTC',
					'new_orders'    => $new,
					'to_ship'       => $to_ship,
					'withdrawals'   => $withdrawals,
					'low_stock'     => $low,
					'failed_emails' => $failed,
					'new_reviews'   => $reviews,
					'cursor'        => $cursor,
				),
				array(
					__( 'Orders', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-orders&subpage=orders' ),
				)
			);
		}

		/* ---- Sales ---- */

		/**
		 * Sales for a date range, as Reports counts them.
		 *
		 * @param array $in start, end, compare.
		 * @return array|WP_Error
		 */
		public static function sales_summary( $in ) {
			if ( ! class_exists( 'wp_easycart_reports' ) ) {
				return new WP_Error( 'wp_easycart_reports', __( 'Reports are not available.', 'wp-easycart' ) );
			}
			$source = array(
				'tab'   => 'overview',
				'start' => isset( $in['start'] ) ? (string) $in['start'] : '',
				'end'   => isset( $in['end'] ) ? (string) $in['end'] : '',
			);
			$args   = wp_easycart_reports::args( $source );
			if ( ! empty( $in['compare'] ) ) {
				$days             = (int) round( ( strtotime( $args['end'] . ' 12:00:00 UTC' ) - strtotime( $args['start'] . ' 12:00:00 UTC' ) ) / DAY_IN_SECONDS ) + 1;
				$source['end2']   = gmdate( 'Y-m-d', strtotime( $args['start'] . ' 12:00:00 UTC' ) - DAY_IN_SECONDS );
				$source['start2'] = gmdate( 'Y-m-d', strtotime( $source['end2'] . ' 12:00:00 UTC' ) - ( $days - 1 ) * DAY_IN_SECONDS );
				$args             = wp_easycart_reports::args(
					array_merge(
						$source,
						array(
							'start' => $args['start'],
							'end'   => $args['end'],
						)
					)
				);
			}
			$overview = wp_easycart_reports::overview( $args );
			$kpis     = array();
			foreach ( (array) ( isset( $overview['kpis'] ) ? $overview['kpis'] : array() ) as $kpi ) {
				$kpi    = (array) $kpi;
				$kpis[] = array_filter(
					array(
						'key'      => isset( $kpi['key'] ) ? (string) $kpi['key'] : '',
						'label'    => wp_easycart_abilities_setup::text( isset( $kpi['label'] ) ? $kpi['label'] : '' ),
						'value'    => isset( $kpi['value'] ) ? $kpi['value'] : null,
						'shown'    => wp_easycart_abilities_setup::text( isset( $kpi['display'] ) ? $kpi['display'] : ( isset( $kpi['text'] ) ? $kpi['text'] : '' ) ),
						'previous' => isset( $kpi['prev'] ) ? $kpi['prev'] : null,
						'change'   => isset( $kpi['change'] ) ? $kpi['change'] : null,
						'note'     => wp_easycart_abilities_setup::text( isset( $kpi['hint'] ) ? $kpi['hint'] : '' ),
					),
					function ( $v ) {
						return null !== $v && '' !== $v;
					}
				);
			}
			$insights = array();
			foreach ( (array) ( isset( $overview['insights'] ) ? $overview['insights'] : array() ) as $item ) {
				$insights[] = wp_easycart_abilities_setup::text( is_array( $item ) ? ( isset( $item['text'] ) ? $item['text'] : ( isset( $item['title'] ) ? $item['title'] : '' ) ) : $item );
			}
						return wp_easycart_abilities::answer(
				/* translators: 1: start date, 2: end date */
							sprintf( __( 'Sales from %1$s to %2$s.', 'wp-easycart' ), $args['start'], $args['end'] ),
							array(
								'start'      => $args['start'],
								'end'        => $args['end'],
								'compare_to' => '' !== $args['start2'] ? $args['start2'] . ' – ' . $args['end2'] : '',
								'figures'    => $kpis,
								'insights'   => array_values( array_filter( $insights ) ),
							),
							array( __( 'Reports', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-dashboard' ) )
						);
		}

		/* ---- Recent changes and undo ---- */

		/**
		 * Recent changes from the settings history.
		 *
		 * @param array $in limit, assistant_only.
		 * @return array|WP_Error
		 */
		public static function recent_changes( $in ) {
			if ( ! class_exists( 'wp_easycart_settings_history' ) || ! wp_easycart_settings_history::ready() ) {
				return new WP_Error( 'wp_easycart_history', __( 'Recent changes are not set up yet.', 'wp-easycart' ) );
			}
			$args = array( 'limit' => isset( $in['limit'] ) ? max( 1, min( 30, (int) $in['limit'] ) ) : 10 );
			if ( ! empty( $in['assistant_only'] ) ) {
				$args['sources'] = array( wp_easycart_abilities::SOURCE );
			}
			$out = array();
			foreach ( wp_easycart_settings_history::batches( $args ) as $batch ) {
				$rows = array();
				foreach ( $batch['rows'] as $row ) {
					$rows[] = array(
						'label'  => wp_easycart_abilities_setup::text( $row['label'] ),
						'from'   => wp_easycart_abilities_setup::text( $row['old_text'] ),
						'to'     => wp_easycart_abilities_setup::text( $row['new_text'] ),
						'undone' => (bool) $row['undone'],
					);
				}
				$out[] = array(
					'batch'    => $batch['id'],
					'when'     => $batch['changed_at'] . ' UTC',
					'who'      => wp_easycart_abilities_setup::text( $batch['user'] ),
					'where'    => class_exists( 'wp_easycart_admin_setup' ) ? wp_easycart_abilities_setup::text( wp_easycart_admin_setup::source_label( $batch['source'], $batch['rows'] ) ) : $batch['source'],
					'can_undo' => (bool) $batch['can_undo'],
					'changes'  => $rows,
				);
			}
			/* translators: %d: number of batches */
			return wp_easycart_abilities::answer( sprintf( __( '%d recent changes.', 'wp-easycart' ), count( $out ) ), array( 'changes' => $out ), array( __( 'Store setup', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-settings&subpage=home' ) ) );
		}

		/**
		 * Undo a batch of Recent changes.
		 *
		 * @param array $in batch.
		 * @return array|WP_Error
		 */
		public static function undo_change( $in ) {
			if ( ! class_exists( 'wp_easycart_settings_history' ) ) {
				return new WP_Error( 'wp_easycart_history', __( 'Recent changes are not set up yet.', 'wp-easycart' ) );
			}
			$batch = isset( $in['batch'] ) ? preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $in['batch'] ) ) : '';
			$done  = wp_easycart_settings_history::undo( $batch );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			if ( class_exists( 'wp_easycart_admin_setup_shipping' ) ) {
				wp_easycart_admin_setup_shipping::forget();
			}
			$summary = $done['undone'] ? sprintf( /* translators: %s: what was put back */ __( 'Put back: %s.', 'wp-easycart' ), implode( ', ', array_map( array( 'wp_easycart_abilities_setup', 'text' ), $done['undone'] ) ) ) : __( 'Nothing was put back.', 'wp-easycart' );
			$skipped = array();
			$later   = isset( $done['later'] ) ? (array) $done['later'] : array();
			$whys    = array();
			foreach ( (array) $done['skipped'] as $label => $why ) {
				$entry = array(
					'label'  => wp_easycart_abilities_setup::text( $label ),
					'reason' => wp_easycart_abilities_setup::text( $why ),
				);
				$words = $entry['label'] . ': ' . rtrim( $entry['reason'], '.' );
				if ( isset( $later[ $label ] ) ) {
					$entry['changed_since'] = array(
						'batch' => $later[ $label ]['batch'],
						'when'  => $later[ $label ]['changed_at'] . ' UTC',
					);
					/* translators: 1: batch id, 2: when, in UTC */
					$words .= ' ' . sprintf( __( '( by batch %1$s at %2$s UTC: undo that first, then this )', 'wp-easycart' ), $later[ $label ]['batch'], $later[ $label ]['changed_at'] );
				}
				$skipped[] = $entry;
				$whys[]    = $words;
			}
			if ( $whys ) {
				/* translators: %s: what was not put back, and why */
				$summary .= ' ' . sprintf( __( 'Not put back: %s.', 'wp-easycart' ), implode( '; ', $whys ) );
			}
			return wp_easycart_abilities::answer(
				$summary,
				array(
					'undone'  => array_values( array_map( array( 'wp_easycart_abilities_setup', 'text' ), $done['undone'] ) ),
					'skipped' => $skipped,
					'batch'   => $done['batch'],
				)
			);
		}

		/* ---- Help and ideas ---- */

		/**
		 * Help articles for a question.
		 *
		 * @param array $in query.
		 * @return array|WP_Error
		 */
		public static function search_help( $in ) {
			if ( ! class_exists( 'wp_easycart_docs_index' ) ) {
				return new WP_Error( 'wp_easycart_docs', __( 'The help index is not available.', 'wp-easycart' ) );
			}
			$q     = isset( $in['query'] ) ? strtolower( sanitize_text_field( (string) $in['query'] ) ) : '';
			$words = array_filter( array_map( array( 'wp_easycart_docs_index', 'stem' ), wp_easycart_docs_index::words( $q ) ) );
			$index = wp_easycart_docs_index::get();
			$found = array();
			foreach ( (array) $index['items'] as $item ) {
				$item  = (array) $item;
				$score = 0;
				$title = wp_easycart_docs_index::words( isset( $item['t'] ) ? $item['t'] : '' );
				$heads = wp_easycart_docs_index::words( isset( $item['h'] ) ? implode( ' ', (array) $item['h'] ) : '' );
				$body  = wp_easycart_docs_index::words( ( isset( $item['e'] ) ? $item['e'] : '' ) . ' ' . ( isset( $item['c'] ) ? $item['c'] : '' ) );
				$keys  = isset( $item['w'] ) ? (array) $item['w'] : array();
				foreach ( $words as $word ) {
					if ( in_array( $word, array_map( array( 'wp_easycart_docs_index', 'stem' ), $title ), true ) ) {
						$score += 10;
					} elseif ( in_array( $word, array_map( array( 'wp_easycart_docs_index', 'stem' ), $heads ), true ) ) {
						$score += 6;
					} elseif ( in_array( $word, $keys, true ) ) {
						$score += 3;
					} elseif ( in_array( $word, array_map( array( 'wp_easycart_docs_index', 'stem' ), $body ), true ) ) {
						$score += 4;
					}
				}
				if ( $score > 0 ) {
					$found[] = array(
						'score'   => $score,
						'title'   => wp_easycart_abilities_setup::text( isset( $item['t'] ) ? $item['t'] : '' ),
						'summary' => wp_easycart_abilities_setup::text( isset( $item['e'] ) ? $item['e'] : '' ),
						'url'     => isset( $item['u'] ) ? esc_url_raw( (string) $item['u'] ) : '',
					);
				}
			}
			usort(
				$found,
				function ( $a, $b ) {
					return $b['score'] - $a['score'];
				}
			);
			$found = array_slice( $found, 0, 8 );
			foreach ( $found as $i => $row ) {
				unset( $found[ $i ]['score'] );
			}
			/* translators: %d: number of articles */
			return wp_easycart_abilities::answer( sprintf( __( '%d help articles.', 'wp-easycart' ), count( $found ) ), array( 'articles' => $found ) );
		}

		/**
		 * The Settings home's ideas to grow.
		 *
		 * @return array|WP_Error
		 */
		public static function growth_ideas() {
			if ( ! class_exists( 'wp_easycart_admin_setup_grow' ) ) {
				return new WP_Error( 'wp_easycart_grow', __( 'Ideas to grow are not available.', 'wp-easycart' ) );
			}
			$ideas = array();
			$done  = 0;
			foreach ( (array) wp_easycart_admin_setup_grow::items() as $id => $item ) {
				$item    = (array) $item;
				$ideas[] = array(
					'id'    => (string) $id,
					'group' => isset( $item['group'] ) ? (string) $item['group'] : '',
					'title' => wp_easycart_abilities_setup::text( isset( $item['title'] ) ? $item['title'] : '' ),
					'text'  => wp_easycart_abilities_setup::text( isset( $item['text'] ) ? $item['text'] : '' ),
					'done'  => ! empty( $item['done'] ),
					'plan'  => isset( $item['plan'] ) ? (string) $item['plan'] : '',
					'url'   => isset( $item['url'] ) ? esc_url_raw( (string) $item['url'] ) : '',
				);
				$done   += empty( $item['done'] ) ? 0 : 1;
			}
			/* translators: 1: done, 2: ideas */
			return wp_easycart_abilities::answer( sprintf( __( '%1$d of %2$d ideas done.', 'wp-easycart' ), $done, count( $ideas ) ), array( 'ideas' => $ideas ) );
		}
	}

endif;
