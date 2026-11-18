<?php
/**
 * WP EasyCart — what a refund email tells the customer ( 6.0.8 ).
 *
 * The refund email ( document type refund, template ec_cart_email_refund.php, sent by ec_orderdisplay::send_refund_email() )
 * is about one refund: what it covered, how much went back and where. Each refund is already an order timeline entry:
 *
 * - order-refund-full / order-refund-partial ( WP EasyCart PRO's refund window, the Stripe webhook for a refund made in
 *   Stripe's dashboard: wp_easycart_stripe_refund_log() ): meta refunded_amount, refund_items ( JSON: id ( orderdetail ), title,
 *   qty, amount, restocked ), refund_shipping, refund_tax, refund_fees, refund_fee_<id>, refund_reason ( the words ), refund_note
 *   ( the store's own note, never shown to the customer ), refund_by, refund_manual ( recorded only ), refund_source ( stripe ),
 *   refund_payments ( JSON: payment ( ec_order_transaction id ), amount, reference, route, gateway );
 * - order-giftcard-returned with meta via refund ( a refund back to the gift card the order was paid with:
 *   wp_easycart_order_returns::return_giftcard() ): amount, giftcard_id and the refund window's meta.
 *
 * entry() reads one ( the newest by default ) as the email's data; destinations() says where its money went, each with the
 * words for the email ( where(), when() ). An order refunded before these entries existed, or a store's own code that sends
 * the email without one, gets fallback(): the order's refund total, back to the way it was paid.
 *
 * @since 6.0.8
 * @package wp-easycart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_refund_email' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.
	/**
	 * One refund, as its email tells it.
	 *
	 * @since 6.0.8
	 */
	final class wp_easycart_refund_email {
		// phpcs:enable PEAR.NamingConventions.ValidClassName

		/** The timeline entries that are refunds. */
		const KEYS = array( 'order-refund-full', 'order-refund-partial', 'order-giftcard-returned' );

		/**
		 * The email's phrases ( language section documents ) and their English, for a store whose language data does not have
		 * them yet ( wp_easycart_documents::text() ).
		 *
		 * @return array key => English
		 */
		public static function phrases() {
			return array(
				'refund_email_subject_full'    => 'Your refund for order [order_id]',
				'refund_email_subject_partial' => 'A partial refund for order [order_id]',
				'refund_email_heading_full'    => 'We’ve refunded your order',
				'refund_email_heading_partial' => 'We’ve refunded part of your order',
				'refund_email_intro'           => 'Hello [name], here are the details of your refund for order [order_id].',
				'refund_email_intro_no_name'   => 'Here are the details of your refund for order [order_id].',
				'refund_to_card'               => 'Back to your card [card]',
				'refund_to_payment'            => 'Back to the way you paid',
				'refund_to_paypal'             => 'Back to your PayPal account',
				'refund_to_giftcard'           => 'Back on your gift card',
				'refund_time_card'             => 'It usually shows within 5–10 business days, depending on your bank.',
				'refund_time_paypal'           => 'PayPal usually shows it within a few days.',
				'refund_time_giftcard'         => 'You can use it again right away.',
				'refund_items_title'           => 'What was refunded',
				'refund_line_items'            => 'Items',
				'refund_line_shipping'         => 'Shipping',
				'refund_line_tax'              => 'Tax',
				'refund_line_fees'             => 'Fees',
				'refund_total_label'           => 'Refund total',
				'refund_so_far'                => 'Refunded on this order so far: [amount]',
				'refund_reason_label'          => 'Reason',
				'refund_note_title'            => 'A note from [store]',
				'refund_returns_days'          => 'Returning something else? You have [days] days from delivery.',
				'refund_returns_any'           => 'Returning something else? You can send items back at any time.',
				'refund_returns_link'          => 'Our return policy',
				'refund_view_order'            => 'View your order',
				'refund_closing'               => 'Questions about this refund? Reply to this email and we’ll help.',
				'refund_order_title'           => 'Your order',
			);
		}

		/**
		 * A phrase, as safe HTML, with its tokens replaced ( values escaped here ).
		 *
		 * @param string $key     Phrase key.
		 * @param array  $replace token ( without brackets ) => plain text, or => array( 'html' => safe HTML ).
		 * @return string
		 */
		public static function text( $key, $replace = array() ) {
			$english = self::phrases();
			$text    = class_exists( 'wp_easycart_documents' ) ? wp_easycart_documents::text( $key, isset( $english[ $key ] ) ? $english[ $key ] : $key ) : esc_html( isset( $english[ $key ] ) ? $english[ $key ] : $key );
			foreach ( (array) $replace as $token => $value ) {
				$text = str_replace( '[' . $token . ']', is_array( $value ) && isset( $value['html'] ) ? (string) $value['html'] : esc_html( (string) $value ), $text );
			}
			return $text;
		}

		/**
		 * A phrase as plain text ( subjects, preheaders ).
		 *
		 * @param string $key     Phrase key.
		 * @param array  $replace token => plain text.
		 * @return string
		 */
		public static function plain( $key, $replace = array() ) {
			return trim( html_entity_decode( wp_strip_all_tags( self::text( $key, $replace ) ), ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * The order's refunds, newest first ( a refund back to a gift card only when it was a refund, not a cancellation ).
		 *
		 * @param int $order_id Order.
		 * @return array[] entry() for each.
		 */
		public static function entries( $order_id ) {
			global $wpdb;
			$order_id = (int) $order_id;
			if ( $order_id <= 0 ) {
				return array();
			}
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT order_log_id, order_log_key, order_log_timestamp FROM ec_order_log WHERE order_id = %d AND order_log_key IN ( 'order-refund-full', 'order-refund-partial', 'order-giftcard-returned' ) ORDER BY order_log_id DESC LIMIT 50", $order_id ) );
			if ( ! $rows ) {
				return array();
			}
			$ids  = array_map( 'intval', wp_list_pluck( $rows, 'order_log_id' ) );
			$meta = array();
			foreach ( (array) $wpdb->get_results( 'SELECT order_log_id, order_log_meta_key, order_log_meta_value FROM ec_order_log_meta WHERE order_log_id IN ( ' . implode( ',', $ids ) . ' )' ) as $m ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the ids are integers.
				$meta[ (int) $m->order_log_id ][ (string) $m->order_log_meta_key ] = (string) $m->order_log_meta_value;
			}
			$order = self::order_row( $order_id );
			$out   = array();
			foreach ( $rows as $row ) {
				$m = isset( $meta[ (int) $row->order_log_id ] ) ? $meta[ (int) $row->order_log_id ] : array();
				if ( 'order-giftcard-returned' === $row->order_log_key && ( ! isset( $m['via'] ) || 'refund' !== $m['via'] ) ) {
					continue;
				}
				$out[] = self::build( $order, $row, $m );
			}
			return $out;
		}

		/**
		 * One refund.
		 *
		 * @param int $order_id Order.
		 * @param int $log_id   Its timeline entry ( 0 = the newest ).
		 * @return array|null id, order_id, date ( the database's local time ), full, amount, items ( id, title, qty, amount,
		 *                    restocked ), shipping, tax, fees, reason, note ( the store's own ), by, manual, source, to
		 *                    ( destinations() ), giftcard.
		 */
		public static function entry( $order_id, $log_id = 0 ) {
			foreach ( self::entries( $order_id ) as $entry ) {
				if ( 0 === (int) $log_id || (int) $entry['id'] === (int) $log_id ) {
					return $entry;
				}
			}
			return null;
		}

		/**
		 * The order's refunds as choices ( the order screen's Send Email › Refund, newest first ): id ( 0 for an order refunded
		 * before refunds were recorded one by one ), label ( "Nov 9 · $24.00" ), kind ( full | partial | giftcard ).
		 *
		 * @since 6.0.8
		 * @param int $order_id Order.
		 * @return array[]
		 */
		public static function choices( $order_id ) {
			$out = array();
			foreach ( self::entries( $order_id ) as $entry ) {
				$time  = '' !== $entry['date'] ? strtotime( $entry['date'] ) : 0;
				$day   = ( $time && function_exists( 'wp_easycart_admin_date' ) ) ? wp_easycart_admin_date( $time, 'day' ) : ( $time ? date_i18n( 'M j', $time ) : '' );
				$money = html_entity_decode( wp_strip_all_tags( wp_easycart_order_currency::money( (int) $order_id, $entry['amount'] ) ), ENT_QUOTES, 'UTF-8' );
				$kind  = $entry['giftcard'] ? 'giftcard' : ( $entry['full'] ? 'full' : 'partial' );
				$words = array(
					'full'     => __( 'Whole order', 'wp-easycart' ),
					'partial'  => __( 'Part of the order', 'wp-easycart' ),
					'giftcard' => __( 'Back to the gift card', 'wp-easycart' ),
				);
				$out[] = array(
					'id'    => (int) $entry['id'],
					'label' => implode( ' · ', array_filter( array( $day, $money, $words[ $kind ] ) ) ),
					'kind'  => $kind,
				);
			}
			if ( ! $out ) {
				$order = self::order_row( $order_id );
				if ( $order && (float) $order->refund_total >= 0.005 ) {
					$out[] = array(
						'id'    => 0,
						/* translators: %s: amount refunded */
						'label' => sprintf( __( 'Refunds so far: %s', 'wp-easycart' ), html_entity_decode( wp_strip_all_tags( wp_easycart_order_currency::money( (int) $order_id, (float) $order->refund_total ) ), ENT_QUOTES, 'UTF-8' ) ),
						'kind'  => 16 === (int) $order->orderstatus_id ? 'full' : 'partial',
					);
				}
			}
			return $out;
		}

		/**
		 * The email's data when the order has no refund entry ( refunded before 6.0.2, or sent by a store's own code ): the
		 * order's refund total, back to the way it was paid.
		 *
		 * @param int $order_id Order.
		 * @return array|null As entry(), id 0.
		 */
		public static function fallback( $order_id ) {
			$order = self::order_row( $order_id );
			if ( ! $order ) {
				return null;
			}
			$amount = round( (float) $order->refund_total, 2 );
			return array(
				'id'       => 0,
				'order_id' => (int) $order->order_id,
				'date'     => '',
				'full'     => 16 === (int) $order->orderstatus_id,
				'amount'   => $amount,
				'items'    => array(),
				'shipping' => 0.0,
				'tax'      => 0.0,
				'fees'     => 0.0,
				'reason'   => '',
				'note'     => '',
				'by'       => '',
				'manual'   => false,
				'source'   => '',
				'giftcard' => false,
				'to'       => array( self::order_destination( $order, $amount ) ),
			);
		}

		/**
		 * The refund an email is about: the entry asked for, else the newest, else fallback().
		 *
		 * @param int $order_id Order.
		 * @param int $log_id   Its timeline entry ( 0 = the newest ).
		 * @return array|null
		 */
		public static function resolve( $order_id, $log_id = 0 ) {
			$entry = self::entry( $order_id, $log_id );
			if ( ! $entry && $log_id ) {
				$entry = self::entry( $order_id );
			}
			return $entry ? $entry : self::fallback( $order_id );
		}

		/**
		 * One entry, from its row and meta.
		 *
		 * @param object|null $order Order row.
		 * @param object      $row   ec_order_log row.
		 * @param array       $m     Its meta.
		 * @return array
		 */
		private static function build( $order, $row, $m ) {
			$giftcard = ( 'order-giftcard-returned' === $row->order_log_key );
			$amount   = $giftcard ? ( isset( $m['amount'] ) ? (float) $m['amount'] : 0.0 ) : ( isset( $m['refunded_amount'] ) ? (float) $m['refunded_amount'] : 0.0 );
			$items    = array();
			$decoded  = isset( $m['refund_items'] ) ? json_decode( $m['refund_items'], true ) : null;
			foreach ( is_array( $decoded ) ? $decoded : array() as $item ) {
				if ( ! is_array( $item ) || empty( $item['qty'] ) ) {
					continue;
				}
				$items[] = array(
					'id'        => isset( $item['id'] ) ? (int) $item['id'] : 0,
					'title'     => isset( $item['title'] ) ? (string) $item['title'] : '',
					'qty'       => (int) $item['qty'],
					'amount'    => isset( $item['amount'] ) ? round( (float) $item['amount'], 2 ) : 0.0,
					'restocked' => ! empty( $item['restocked'] ),
				);
			}
			$fees = isset( $m['refund_fees'] ) ? (float) $m['refund_fees'] : 0.0;
			if ( ! isset( $m['refund_fees'] ) ) {
				foreach ( $m as $key => $value ) {
					if ( 0 === strpos( $key, 'refund_fee_' ) ) {
						$fees += (float) $value;
					}
				}
			}
			$entry       = array(
				'id'       => (int) $row->order_log_id,
				'order_id' => $order ? (int) $order->order_id : 0,
				'date'     => (string) $row->order_log_timestamp,
				'full'     => $giftcard ? ( $order && 16 === (int) $order->orderstatus_id ) : ( 'order-refund-full' === $row->order_log_key ),
				'amount'   => round( $amount, 2 ),
				'items'    => $items,
				'shipping' => isset( $m['refund_shipping'] ) ? round( (float) $m['refund_shipping'], 2 ) : 0.0,
				'tax'      => isset( $m['refund_tax'] ) ? round( (float) $m['refund_tax'], 2 ) : 0.0,
				'fees'     => round( $fees, 2 ),
				'reason'   => isset( $m['refund_reason'] ) ? (string) $m['refund_reason'] : '',
				'note'     => isset( $m['refund_note'] ) ? (string) $m['refund_note'] : '',
				'by'       => isset( $m['refund_by'] ) ? (string) $m['refund_by'] : '',
				'manual'   => ! empty( $m['refund_manual'] ),
				'source'   => isset( $m['refund_source'] ) ? (string) $m['refund_source'] : '',
				'giftcard' => $giftcard,
				'to'       => array(),
			);
			$entry['to'] = self::destinations( $order, $entry, $m );
			return $entry;
		}

		/**
		 * Where the refund's money went: one destination per payment it came from.
		 *
		 * @param object|null $order Order row.
		 * @param array       $entry The entry being built.
		 * @param array       $m     Its meta.
		 * @return array[] kind ( card | payment | paypal | giftcard | record ), card ( such as "Visa •••• 4242", for card ), amount.
		 */
		public static function destinations( $order, $entry, $m = array() ) {
			if ( ! empty( $entry['giftcard'] ) ) {
				return array(
					array(
						'kind'   => 'giftcard',
						'card'   => '',
						'amount' => (float) $entry['amount'],
					),
				);
			}
			if ( ! empty( $entry['manual'] ) ) {
				return array(
					array(
						'kind'   => 'record',
						'card'   => '',
						'amount' => (float) $entry['amount'],
					),
				);
			}
			$parts = isset( $m['refund_payments'] ) ? json_decode( $m['refund_payments'], true ) : null;
			if ( ! is_array( $parts ) || ! $parts || ! $order ) {
				return $order ? array( self::order_destination( $order, (float) $entry['amount'] ) ) : array();
			}
			$payments = array();
			if ( class_exists( 'wp_easycart_order_refunds' ) && wp_easycart_order_refunds::ready() ) {
				foreach ( wp_easycart_order_refunds::payments( $order ) as $payment ) {
					$payments[ (int) $payment['id'] ] = $payment;
				}
			}
			$out = array();
			foreach ( $parts as $part ) {
				if ( ! is_array( $part ) ) {
					continue;
				}
				$amount  = isset( $part['amount'] ) ? round( (float) $part['amount'], 2 ) : 0.0;
				$payment = ( isset( $part['payment'] ) && isset( $payments[ (int) $part['payment'] ] ) ) ? $payments[ (int) $part['payment'] ] : null;
				$route   = isset( $part['route'] ) ? (string) $part['route'] : ( $payment ? (string) $payment['route'] : 'order' );
				$gateway = strtolower( isset( $part['gateway'] ) ? (string) $part['gateway'] : ( $payment ? (string) $payment['gateway'] : '' ) );
				if ( 'record' === $route ) {
					$kind = 'record';
					$card = '';
				} elseif ( 'paypal' === $route || false !== strpos( $gateway, 'paypal' ) ) {
					$kind = 'paypal';
					$card = '';
				} elseif ( 'order' === $route ) {
					$dest = self::order_destination( $order, $amount );
					$kind = $dest['kind'];
					$card = $dest['card'];
				} else {
					$card = ( $payment && '' !== (string) $payment['card'] ) ? (string) $payment['card'] : '';
					$kind = ( '' !== $card ) ? 'card' : 'payment';
				}
				$out[] = array(
					'kind'   => $kind,
					'card'   => $card,
					'amount' => $amount,
				);
			}
			return $out ? $out : array( self::order_destination( $order, (float) $entry['amount'] ) );
		}

		/**
		 * The way the order itself was paid, as a destination.
		 *
		 * @param object $order  Order row.
		 * @param float  $amount Amount.
		 * @return array
		 */
		private static function order_destination( $order, $amount ) {
			$method  = strtolower( isset( $order->payment_method ) ? (string) $order->payment_method : '' );
			$gateway = strtolower( isset( $order->order_gateway ) ? (string) $order->order_gateway : '' );
			$digits  = isset( $order->creditcard_digits ) ? preg_replace( '/[^0-9]/', '', (string) $order->creditcard_digits ) : '';
			if ( '' !== $digits ) {
				$kind = 'card';
				$card = trim( self::card_brand( $method ) . ' •••• ' . substr( $digits, -4 ) );
			} elseif ( false !== strpos( $method, 'paypal' ) || false !== strpos( $gateway, 'paypal' ) ) {
				$kind = 'paypal';
				$card = '';
			} elseif ( in_array( $method, array( 'manual_bill', 'direct_deposit' ), true ) ) {
				$kind = 'record';
				$card = '';
			} else {
				$kind = 'payment';
				$card = '';
			}
			return array(
				'kind'   => $kind,
				'card'   => $card,
				'amount' => round( (float) $amount, 2 ),
			);
		}

		/**
		 * A card brand's name from the order's payment method ( visa, mastercard … ), '' when it is not one.
		 *
		 * @param string $method ec_order.payment_method.
		 * @return string
		 */
		private static function card_brand( $method ) {
			$brands = array(
				'visa'       => 'Visa',
				'mastercard' => 'Mastercard',
				'amex'       => 'American Express',
				'discover'   => 'Discover',
				'diners'     => 'Diners Club',
				'jcb'        => 'JCB',
				'maestro'    => 'Maestro',
				'unionpay'   => 'UnionPay',
			);
			return isset( $brands[ $method ] ) ? $brands[ $method ] : '';
		}

		/**
		 * Where a destination's money went, as safe HTML ( '' for a refund the store recorded itself: it says nothing ).
		 *
		 * @param array $dest A destination.
		 * @return string
		 */
		public static function where( $dest ) {
			switch ( isset( $dest['kind'] ) ? $dest['kind'] : '' ) {
				case 'card':
					return self::text( 'refund_to_card', array( 'card' => (string) $dest['card'] ) );
				case 'paypal':
					return self::text( 'refund_to_paypal' );
				case 'giftcard':
					return self::text( 'refund_to_giftcard' );
				case 'payment':
					return self::text( 'refund_to_payment' );
			}
			return '';
		}

		/**
		 * When it should show, as safe HTML ( '' when the email says nothing about it ).
		 *
		 * @param array $dest A destination.
		 * @return string
		 */
		public static function when( $dest ) {
			switch ( isset( $dest['kind'] ) ? $dest['kind'] : '' ) {
				case 'card':
				case 'payment':
					return self::text( 'refund_time_card' );
				case 'paypal':
					return self::text( 'refund_time_paypal' );
				case 'giftcard':
					return self::text( 'refund_time_giftcard' );
			}
			return '';
		}

		/**
		 * The returns line from Settings › Search & AI › Returns, null when the store shares no return policy or takes no
		 * returns.
		 *
		 * @return array|null text ( safe HTML ), url ( the published returns page, or '' ), link ( safe HTML ).
		 */
		public static function returns_line() {
			$policy = (string) get_option( 'ec_option_returns_policy', '' );
			$url    = '';
			if ( class_exists( 'wp_easycart_checkout_policies' ) ) {
				$pages = wp_easycart_checkout_policies::pages();
				if ( isset( $pages['returns'] ) && ! empty( $pages['returns']['url'] ) && ( ! isset( $pages['returns']['status'] ) || 'publish' === $pages['returns']['status'] ) ) {
					$url = (string) $pages['returns']['url'];
				}
			}
			if ( 'none' === $policy || ( '' === $policy && '' === $url ) ) {
				return null;
			}
			if ( 'finite' === $policy ) {
				$text = self::text( 'refund_returns_days', array( 'days' => (string) max( 1, (int) get_option( 'ec_option_returns_days', 30 ) ) ) );
			} elseif ( 'unlimited' === $policy ) {
				$text = self::text( 'refund_returns_any' );
			} else {
				$text = '';
			}
			return array(
				'text' => $text,
				'url'  => $url,
				'link' => self::text( 'refund_returns_link' ),
			);
		}

		/**
		 * The store's name for "A note from [store]": Settings › Store details › Business details, else the site's title.
		 *
		 * @return string
		 */
		public static function store_name() {
			$name = class_exists( 'wp_easycart_business' ) ? trim( (string) wp_easycart_business::name() ) : '';
			return '' !== $name ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		}

		/**
		 * The order previews draw the refund email for: the newest refunded order, else the newest order
		 * ( wp_easycart_documents::preview_order_id() ).
		 *
		 * @return int
		 */
		public static function preview_order_id() {
			global $wpdb;
			$id = (int) $wpdb->get_var( "SELECT l.order_id FROM ec_order_log l INNER JOIN ec_order o ON o.order_id = l.order_id WHERE l.order_log_key IN ( 'order-refund-full', 'order-refund-partial' ) AND o.is_demo_item = 0 ORDER BY l.order_log_id DESC LIMIT 1" );
			return $id > 0 ? $id : ( class_exists( 'wp_easycart_documents' ) ? (int) wp_easycart_documents::preview_order_id() : 0 );
		}

		/**
		 * A refund for a preview: the order's newest, else a sample made from its first item ( nothing is saved ).
		 *
		 * @param int $order_id Order.
		 * @return array|null As entry().
		 */
		public static function preview_entry( $order_id ) {
			global $wpdb;
			$entry = self::entry( $order_id );
			if ( $entry ) {
				return $entry;
			}
			$line  = $wpdb->get_row( $wpdb->prepare( 'SELECT orderdetail_id, title, quantity, total_price FROM ec_orderdetail WHERE order_id = %d ORDER BY orderdetail_id ASC LIMIT 1', (int) $order_id ) );
			$order = self::order_row( $order_id );
			if ( ! $line || ! $order ) {
				return self::fallback( $order_id );
			}
			$amount = round( (float) $line->total_price, 2 );
			$entry  = self::fallback( $order_id );
			return array_merge(
				$entry,
				array(
					'full'   => false,
					'amount' => $amount,
					'items'  => array(
						array(
							'id'        => (int) $line->orderdetail_id,
							'title'     => (string) $line->title,
							'qty'       => max( 1, (int) $line->quantity ),
							'amount'    => $amount,
							'restocked' => true,
						),
					),
					'reason' => __( 'Damaged or defective', 'wp-easycart' ),
					'by'     => __( 'Preview', 'wp-easycart' ),
					'to'     => array( self::order_destination( $order, $amount ) ),
				)
			);
		}

		/**
		 * The email's subject.
		 *
		 * @param array $entry    entry().
		 * @param int   $order_id Order.
		 * @return string
		 */
		public static function subject( $entry, $order_id ) {
			return self::plain( ! empty( $entry['full'] ) ? 'refund_email_subject_full' : 'refund_email_subject_partial', array( 'order_id' => (string) (int) $order_id ) );
		}

		/**
		 * An order row ( the columns the email reads ).
		 *
		 * @param int $order_id Order.
		 * @return object|null
		 */
		private static function order_row( $order_id ) {
			global $wpdb;
			return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_order WHERE order_id = %d', (int) $order_id ) );
		}
	}

endif;
