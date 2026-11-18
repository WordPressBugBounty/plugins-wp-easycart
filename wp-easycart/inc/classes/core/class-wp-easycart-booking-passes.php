<?php
/**
 * WP EasyCart: class passes and members' prices for bookings ( 6.0.8, bookings PR 8, D18 ).
 *
 * A pass is a product ( ec_product.is_booking_pass ) that grants credits once its order is paid: "10 classes, use within 6 months".
 * Each credit pays for one place on the bookings the pass names ( or any booking ). WP EasyCart PRO grants the credits, spends them as
 * the time is held and gives them back when a booking is cancelled in time; this class holds the reading side every page needs, so a
 * pass bought keeps showing without WP EasyCart PRO ( D2 ):
 *
 * - ec_booking_credit: a customer's pass ( credits, the products it pays for, expires_at UTC, credit_status active | cancelled );
 * - ec_booking_credit_use: each booking it paid for. A use counts while its booking does ( use_status live: the booking requested,
 *   booked, done, a no-show, or a hold still running ), always once spent ( a late cancellation ), never once returned;
 * - a cart with a pass needs an account at checkout, as downloads do, so the credits have someone to belong to;
 * - My Account's Bookings page lists the passes with what is left, and the order, the cart line and the receipt say how a booking was
 *   paid ( a pass, or a member's price: booking details `pay` ).
 *
 * @package WP_EasyCart
 * @since   6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_booking_passes' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.

	/**
	 * The static class wp_easycart_booking_passes.
	 */
	class wp_easycart_booking_passes {

		/** The EC_UPGRADE_DB that made the tables. */
		const DB = 153;

		/** The tables. */
		const TABLES = array( 'ec_booking_credit', 'ec_booking_credit_use' );

		/**
		 * Products sold as passes, read once a request.
		 *
		 * @var int[]|null
		 */
		private static $pass_ids = null;

		/**
		 * A customer's passes read this request: "user|email|active" => rows.
		 *
		 * @var array
		 */
		private static $kept = array();

		/**
		 * Hooks.
		 */
		public static function init() {
			add_filter( 'wp_easycart_account_bookings_listed', array( __CLASS__, 'listed' ), 10, 2 );
			add_action( 'wpeasycart_success_page_content_middle', array( __CLASS__, 'print_confirmation' ), 16 );
			add_action( 'wpeasycart_order_detials_order_notes_after', array( __CLASS__, 'print_account' ), 5 );
			add_action( 'wp_easycart_document_email_links', array( __CLASS__, 'print_email' ), 6, 3 );
		}

		/**
		 * The tables exist ( the 6.0.8 step ran ).
		 *
		 * @return bool
		 */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB;
		}

		/**
		 * Forget what was read ( after a pass is granted or used ).
		 */
		public static function forget() {
			self::$pass_ids = null;
			self::$kept     = array();
		}

		/* ---------------------------------------------------------------- Pass products */

		/**
		 * The products sold as passes.
		 *
		 * @return int[]
		 */
		public static function pass_ids() {
			global $wpdb;
			if ( null === self::$pass_ids ) {
				self::$pass_ids = self::ready() ? array_map( 'intval', (array) $wpdb->get_col( 'SELECT product_id FROM ec_product WHERE is_booking_pass = 1' ) ) : array();
			}
			return self::$pass_ids;
		}

		/**
		 * Whether a product is sold as a pass.
		 *
		 * @param int $product_id Product.
		 * @return bool
		 */
		public static function is_pass( $product_id ) {
			return in_array( (int) $product_id, self::pass_ids(), true );
		}

		/**
		 * The defaults a pass starts with.
		 *
		 * @return array credits, days ( valid for, from payment; 0 = no end ), products ( the booking products it pays for; none = any ).
		 */
		public static function defaults() {
			return array(
				'credits'  => 10,
				'days'     => 180,
				'products' => array(),
			);
		}

		/**
		 * A pass product's settings ( booking_settings key `pass` ).
		 *
		 * @param int $product_id Product.
		 * @return array defaults()'s keys.
		 */
		public static function settings( $product_id ) {
			global $wpdb;
			$raw = self::ready() ? $wpdb->get_var( $wpdb->prepare( 'SELECT booking_settings FROM ec_product WHERE product_id = %d', (int) $product_id ) ) : '';
			$raw = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : array();
			return self::clean( is_array( $raw ) && isset( $raw['pass'] ) ? $raw['pass'] : array() );
		}

		/**
		 * Clean a pass's settings.
		 *
		 * @param mixed $raw Raw.
		 * @return array
		 */
		public static function clean( $raw ) {
			$out = self::defaults();
			if ( ! is_array( $raw ) ) {
				return $out;
			}
			if ( isset( $raw['credits'] ) && is_numeric( $raw['credits'] ) ) {
				$out['credits'] = max( 1, min( 1000, (int) $raw['credits'] ) );
			}
			if ( isset( $raw['days'] ) && is_numeric( $raw['days'] ) ) {
				$out['days'] = max( 0, min( 3650, (int) $raw['days'] ) );
			}
			if ( isset( $raw['products'] ) && is_array( $raw['products'] ) ) {
				$out['products'] = array_values( array_unique( array_filter( array_map( 'intval', array_slice( $raw['products'], 0, 200 ) ) ) ) );
			}
			/**
			 * A pass product's settings, cleaned.
			 *
			 * @since 6.0.8
			 * @param array $out Settings.
			 * @param array $raw As stored or posted.
			 */
			return (array) apply_filters( 'wp_easycart_booking_pass_settings', $out, $raw );
		}

		/**
		 * Whether cart lines hold a pass ( the checkout then needs an account, as downloads do ).
		 *
		 * @param array $items ec_cartitem objects.
		 * @return bool
		 */
		public static function cart_has_pass( $items ) {
			$ids = self::pass_ids();
			if ( ! $ids ) {
				return false;
			}
			foreach ( (array) $items as $item ) {
				if ( is_object( $item ) && isset( $item->product_id ) && in_array( (int) $item->product_id, $ids, true ) ) {
					return true;
				}
			}
			return false;
		}

		/* ---------------------------------------------------------------- A customer's passes */

		/**
		 * A customer's passes, soonest to end first, each with used, left, ended ( the end passed ), products ( int[] ).
		 *
		 * @param int    $user_id Account ( 0 for a guest ).
		 * @param string $email   Email ( a guest's passes, or ones bought before the account ).
		 * @param bool   $active  Only passes still active ( not cancelled ).
		 * @return object[]
		 */
		public static function for_customer( $user_id, $email = '', $active = true ) {
			global $wpdb;
			$user_id = (int) $user_id;
			$email   = sanitize_email( (string) $email );
			if ( ! self::ready() || ( $user_id <= 0 && '' === $email ) ) {
				return array();
			}
			$key = $user_id . '|' . strtolower( $email ) . '|' . ( $active ? 1 : 0 );
			if ( ! isset( self::$kept[ $key ] ) ) {
				$who                = $user_id > 0 ? ( '' !== $email ? $wpdb->prepare( '( user_id = %d OR ( user_id = 0 AND email = %s ) )', $user_id, $email ) : $wpdb->prepare( 'user_id = %d', $user_id ) ) : $wpdb->prepare( 'user_id = 0 AND email = %s', $email );
				$rows               = (array) $wpdb->get_results( 'SELECT * FROM ec_booking_credit WHERE ' . $who . ( $active ? " AND credit_status = 'active'" : '' ) . ' ORDER BY expires_at IS NULL, expires_at, credit_id' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $who prepared above.
				self::$kept[ $key ] = self::with_left( $rows );
			}
			return self::$kept[ $key ];
		}

		/**
		 * One pass.
		 *
		 * @param int $credit_id Pass.
		 * @return object|null
		 */
		public static function get( $credit_id ) {
			global $wpdb;
			if ( ! self::ready() ) {
				return null;
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_booking_credit WHERE credit_id = %d', (int) $credit_id ) );
			if ( ! $row ) {
				return null;
			}
			$rows = self::with_left( array( $row ) );
			return $rows[0];
		}

		/**
		 * Rows with what each has used and has left.
		 *
		 * @param object[] $rows ec_booking_credit rows.
		 * @return object[]
		 */
		public static function with_left( $rows ) {
			$ids = array();
			$now = self::now();
			foreach ( $rows as $row ) {
				$ids[] = (int) $row->credit_id;
			}
			$used = self::used( $ids );
			foreach ( $rows as $row ) {
				$row->used     = isset( $used[ (int) $row->credit_id ] ) ? (int) $used[ (int) $row->credit_id ] : 0;
				$row->left     = max( 0, (int) $row->credits - $row->used );
				$row->ended    = ! empty( $row->expires_at ) && strtotime( $row->expires_at . ' UTC' ) <= $now;
				$list          = '' !== (string) $row->products ? json_decode( (string) $row->products, true ) : array();
				$row->products = is_array( $list ) ? array_map( 'intval', $list ) : array();
			}
			return $rows;
		}

		/**
		 * Credits used of each pass: uses that count ( spent, or live while their booking counts ).
		 *
		 * @param int[] $credit_ids Passes.
		 * @return array credit_id => credits.
		 */
		public static function used( $credit_ids ) {
			global $wpdb;
			$credit_ids = array_filter( array_map( 'intval', (array) $credit_ids ) );
			if ( ! $credit_ids || ! self::ready() ) {
				return array();
			}
			$now  = gmdate( 'Y-m-d H:i:s', self::now() );
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT u.credit_id, SUM( u.credits ) AS used FROM ec_booking_credit_use u LEFT JOIN ec_booking b ON b.booking_id = u.booking_id WHERE u.credit_id IN ( ' . implode( ',', $credit_ids ) . " ) AND ( u.use_status = 'spent' OR ( u.use_status = 'live' AND ( b.status IN ( 'requested', 'booked', 'done', 'no_show' ) OR ( b.status = 'held' AND b.hold_expires_at > %s ) ) ) ) GROUP BY u.credit_id", $now ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the ids are integers.
			$out  = array();
			foreach ( (array) $rows as $row ) {
				$out[ (int) $row->credit_id ] = (int) $row->used;
			}
			return $out;
		}

		/**
		 * A customer's passes that can pay for a booking: active, with credits left, covering the product and lasting until the start.
		 *
		 * @param int    $user_id    Account.
		 * @param string $email      Email.
		 * @param int    $product_id The booking's product.
		 * @param string $starts_at  The booking's start, UTC Y-m-d H:i:s ( '' = now ).
		 * @return object[] Soonest to end first.
		 */
		public static function usable( $user_id, $email, $product_id, $starts_at = '' ) {
			$start = '' !== (string) $starts_at ? strtotime( $starts_at . ' UTC' ) : self::now();
			$out   = array();
			foreach ( self::for_customer( $user_id, $email ) as $row ) {
				if ( $row->left <= 0 || $row->ended || ! self::covers( $row, $product_id ) ) {
					continue;
				}
				if ( ! empty( $row->expires_at ) && strtotime( $row->expires_at . ' UTC' ) < $start ) {
					continue; /* the pass ends before the booking starts */
				}
				$out[] = $row;
			}
			return $out;
		}

		/**
		 * Whether a pass pays for a product's bookings.
		 *
		 * @param object $row        Pass.
		 * @param int    $product_id Product.
		 * @return bool
		 */
		public static function covers( $row, $product_id ) {
			$list = is_array( $row->products ) ? $row->products : array();
			return ! $list || in_array( (int) $product_id, $list, true );
		}

		/**
		 * The uses of a booking.
		 *
		 * @param int $booking_id Booking.
		 * @return object[]
		 */
		public static function uses( $booking_id ) {
			global $wpdb;
			return self::ready() ? (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_booking_credit_use WHERE booking_id = %d ORDER BY use_id', (int) $booking_id ) ) : array();
		}

		/**
		 * The bookings a pass paid for, newest first.
		 *
		 * @param int $credit_id Pass.
		 * @param int $limit     How many.
		 * @return object[] booking rows with credits and use_status.
		 */
		public static function bookings_of( $credit_id, $limit = 50 ) {
			global $wpdb;
			return self::ready() ? (array) $wpdb->get_results( $wpdb->prepare( 'SELECT b.*, u.credits AS used_credits, u.use_status FROM ec_booking_credit_use u INNER JOIN ec_booking b ON b.booking_id = u.booking_id WHERE u.credit_id = %d ORDER BY b.starts_at DESC LIMIT %d', (int) $credit_id, max( 1, (int) $limit ) ) ) : array();
		}

		/**
		 * The clock ( WP EasyCart PRO's tests set it through wp_easycart_booking_now ).
		 *
		 * @return int UTC seconds.
		 */
		public static function now() {
			return class_exists( 'wp_easycart_booking_policy' ) ? (int) wp_easycart_booking_policy::now() : time();
		}

		/* ---------------------------------------------------------------- How a booking was paid */

		/**
		 * How a booking was paid, from its details: kind credit | member, credits, title ( the pass ), plan ( the membership ), free.
		 *
		 * @param object $booking Booking.
		 * @return array|null
		 */
		public static function pay_of( $booking ) {
			$details = is_object( $booking ) && ! empty( $booking->details ) ? json_decode( (string) $booking->details, true ) : array();
			return is_array( $details ) && ! empty( $details['pay'] ) && is_array( $details['pay'] ) ? $details['pay'] : null;
		}

		/**
		 * A booking's usual price: before a pass or a member's price took something off ( a move to a time at the same price compares
		 * this ).
		 *
		 * @param object $booking Booking.
		 * @return float
		 */
		public static function list_price( $booking ) {
			$pay = self::pay_of( $booking );
			return ( $pay && isset( $pay['before'] ) && is_numeric( $pay['before'] ) ) ? (float) $pay['before'] : (float) $booking->price;
		}

		/**
		 * How a booking was paid, in words: "Paid with your pass: 10 classes, credits used: 1", "Free with your Studio membership".
		 *
		 * @param object $booking Booking.
		 * @return string Plain text ( '' when paid the usual way ).
		 */
		public static function pay_text( $booking ) {
			$pay = self::pay_of( $booking );
			if ( ! $pay ) {
				return '';
			}
			if ( 'credit' === $pay['kind'] ) {
				$text = wp_easycart_booking_cart::text(
					'pass_paid',
					array(
						'title' => isset( $pay['title'] ) ? $pay['title'] : '',
						'count' => isset( $pay['credits'] ) ? (int) $pay['credits'] : 1,
					)
				);
			} elseif ( 'member' === $pay['kind'] ) {
				$text = wp_easycart_booking_cart::text( ! empty( $pay['free'] ) ? 'member_free' : 'member_paid', array( 'plan' => isset( $pay['plan'] ) ? $pay['plan'] : '' ) );
			} else {
				return '';
			}
			return wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) );
		}

		/* ---------------------------------------------------------------- Words */

		/**
		 * What is left of a pass: "7 of 10 left · Use by Mon 1 Jun".
		 *
		 * @param object $row Pass ( with_left()'s ).
		 * @return string Plain text.
		 */
		public static function left_text( $row ) {
			$left = wp_easycart_booking_cart::text(
				'pass_left',
				array(
					'left'  => (int) $row->left,
					'total' => (int) $row->credits,
				)
			);
			$end  = ! empty( $row->expires_at ) ? wp_easycart_booking_cart::text( 'pass_until', array( 'date' => wp_easycart_booking_deposits::date_text( $row->expires_at ) ) ) : wp_easycart_booking_cart::text( 'pass_no_end' );
			return wp_strip_all_tags( html_entity_decode( $left . ' · ' . $end, ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * The bookings a pass pays for: "For Yoga, Pilates" or "For any booking".
		 *
		 * @param object $row Pass.
		 * @return string Plain text.
		 */
		public static function for_text( $row ) {
			global $wpdb;
			if ( ! $row->products ) {
				return wp_strip_all_tags( html_entity_decode( wp_easycart_booking_cart::text( 'pass_any' ), ENT_QUOTES, 'UTF-8' ) );
			}
			$titles = (array) $wpdb->get_col( 'SELECT title FROM ec_product WHERE product_id IN ( ' . implode( ',', array_map( 'intval', $row->products ) ) . ' ) ORDER BY title' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
			$titles = array_map(
				function ( $title ) {
					return function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->convert_text( $title ) : $title;
				},
				$titles
			);
			return wp_strip_all_tags( html_entity_decode( wp_easycart_booking_cart::text( 'pass_for', array( 'products' => implode( ', ', array_slice( $titles, 0, 6 ) ) . ( count( $titles ) > 6 ? ' …' : '' ) ) ), ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * A pass as a card ( My Account, the confirmation ).
		 *
		 * @param object $row Pass.
		 * @return string HTML.
		 */
		public static function card_html( $row ) {
			$state = $row->ended ? 'ended' : ( $row->left <= 0 ? 'used' : 'open' );
			$html  = '<li class="ec_booking_pass is-' . esc_attr( $state ) . '" data-wpec-pass="' . esc_attr( (int) $row->credit_id ) . '">';
			$html .= '<div class="ec_booking_pass_title">' . esc_html( function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->convert_text( (string) $row->title ) : (string) $row->title ) . '</div>';
			$html .= '<div class="ec_booking_pass_left">' . esc_html( self::left_text( $row ) ) . '</div>';
			$html .= '<div class="ec_booking_pass_for">' . esc_html( self::for_text( $row ) ) . '</div>';
			$html .= '<div class="ec_booking_pass_meter" aria-hidden="true"><span style="width:' . esc_attr( (int) round( 100 * min( 1, $row->credits > 0 ? $row->left / (int) $row->credits : 0 ) ) ) . '%"></span></div>';
			return $html . '</li>';
		}

		/**
		 * My Account's passes ( the Bookings page ): the passes with credits left and not ended.
		 *
		 * @param int    $user_id Account ( '' = the signed-in customer ).
		 * @param string $email   Email.
		 * @return string HTML ( '' with none ).
		 */
		public static function account_html( $user_id = 0, $email = '' ) {
			if ( ! $user_id && isset( $GLOBALS['ec_user'] ) && is_object( $GLOBALS['ec_user'] ) ) {
				$user_id = (int) $GLOBALS['ec_user']->user_id;
				$email   = (string) $GLOBALS['ec_user']->email;
			}
			$rows = array();
			foreach ( self::for_customer( (int) $user_id, (string) $email ) as $row ) {
				if ( $row->left > 0 && ! $row->ended ) {
					$rows[] = $row;
				}
			}
			if ( ! $rows ) {
				return '';
			}
			$html = '<div class="ec_booking_passes" id="ec_account_booking_passes"><h3 class="ec_booking_passes_title">' . wp_kses_post( wp_easycart_booking_cart::text( 'pass_title' ) ) . '</h3><ul class="ec_booking_passes_list">';
			foreach ( $rows as $row ) {
				$html .= self::card_html( $row );
			}
			return $html . '</ul></div>';
		}

		/**
		 * The passes an order bought ( the confirmation, My Account's order page, the receipt ): each with what is left, or that its
		 * credits come once the order is paid.
		 *
		 * @param int $order_id Order.
		 * @return string HTML ( '' when the order bought none ).
		 */
		public static function order_html( $order_id ) {
			global $wpdb;
			$ids = self::pass_ids();
			if ( ! $ids ) {
				return '';
			}
			$lines = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_orderdetail WHERE order_id = %d AND product_id IN ( ' . implode( ',', $ids ) . ' )', (int) $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
			if ( ! $lines ) {
				return '';
			}
			$rows = self::with_left( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_booking_credit WHERE order_id = %d ORDER BY credit_id', (int) $order_id ) ) );
			$html = '<div class="ec_booking_passes ec_booking_passes_order"><h3 class="ec_booking_passes_title">' . wp_kses_post( wp_easycart_booking_cart::text( 'pass_title' ) ) . '</h3>';
			if ( ! $rows ) {
				return $html . '<p class="ec_booking_passes_pending" role="status">' . wp_kses_post( wp_easycart_booking_cart::text( 'pass_pending' ) ) . '</p></div>';
			}
			$html .= '<ul class="ec_booking_passes_list">';
			foreach ( $rows as $row ) {
				$html .= self::card_html( $row );
			}
			return $html . '</ul></div>';
		}

		/**
		 * The confirmation page's passes.
		 *
		 * @param int $order_id Order.
		 */
		public static function print_confirmation( $order_id ) {
			echo self::order_html( (int) $order_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in order_html().
		}

		/**
		 * My Account's order page.
		 *
		 * @param object $order ec_orderdisplay.
		 */
		public static function print_account( $order ) {
			if ( is_object( $order ) && isset( $order->order_id ) ) {
				echo self::order_html( (int) $order->order_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in order_html().
			}
		}

		/**
		 * The receipt email: the passes the order bought, with what is left ( the credits come once the order is paid ).
		 *
		 * @param string $email     receipt | shipping.
		 * @param int    $order_id  Order.
		 * @param string $recipient customer | admin.
		 */
		public static function print_email( $email, $order_id = 0, $recipient = 'customer' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- action signature.
			global $wpdb;
			if ( 'receipt' !== $email || ! class_exists( 'wp_easycart_email_design' ) || ! (int) $order_id || ! self::pass_ids() ) {
				return;
			}
			$ids   = self::pass_ids();
			$lines = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_orderdetail WHERE order_id = %d AND product_id IN ( ' . implode( ',', $ids ) . ' )', (int) $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
			if ( ! $lines ) {
				return;
			}
			$rows = self::with_left( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_booking_credit WHERE order_id = %d ORDER BY credit_id', (int) $order_id ) ) );
			$html = wp_easycart_email_design::get_label( wp_easycart_booking_cart::text( 'pass_title' ) );
			if ( ! $rows ) {
				$html .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'text' ) ) . '">' . wp_kses_post( wp_easycart_booking_cart::text( 'pass_pending' ) ) . '</div>';
			}
			foreach ( $rows as $row ) {
				$html .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'strong' ) ) . 'padding-top:8px;">' . esc_html( (string) $row->title ) . '</div>';
				$html .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'text' ) ) . '">' . esc_html( self::left_text( $row ) ) . '</div>';
				$html .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'small' ) ) . '">' . esc_html( self::for_text( $row ) ) . '</div>';
			}
			wp_easycart_email_design::block( $html, array( 'top' => 16 ) );
		}

		/**
		 * Filter wp_easycart_account_bookings_listed: a customer with a pass has a Bookings page ( where the pass shows ).
		 *
		 * @param bool $listed  Listed so far.
		 * @param int  $user_id Account.
		 * @return bool
		 */
		public static function listed( $listed, $user_id ) {
			if ( $listed || $user_id <= 0 || ! self::ready() ) {
				return $listed;
			}
			$email = isset( $GLOBALS['ec_user'] ) && is_object( $GLOBALS['ec_user'] ) && (int) $GLOBALS['ec_user']->user_id === (int) $user_id ? (string) $GLOBALS['ec_user']->email : '';
			return (bool) self::for_customer( (int) $user_id, $email );
		}
	}

	wp_easycart_booking_passes::init();

endif;
