<?php
/**
 * WP EasyCart: My Account › Bookings and a booking's card ( 6.0.8, bookings PR 4c ).
 *
 * The customer's bookings, upcoming first or past newest first, ten a page ( `bookings_view` / `bookings_page` in the address ). Each
 * card says when, who, with whom, its status, and what the policy lets the customer do now and until when, in words
 * ( wp_easycart_booking_policy ). Move and Cancel are buttons WP EasyCart PRO adds ( filter wp_easycart_booking_customer_actions ):
 * WP EasyCart alone shows the bookings read only. The same card is drawn on My Account's order page, where a guest who opened their
 * order's link holds its key ( data-wpec-booking-key ).
 *
 * @package WP_EasyCart
 * @since   6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_booking_account' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.

	/**
	 * The static class wp_easycart_booking_account.
	 */
	class wp_easycart_booking_account {

		/** The statuses a customer's list shows ( a hold or a lapsed request is never theirs to see ). */
		const SHOWN = "'requested', 'booked', 'cancelled', 'done', 'no_show'";

		/**
		 * Answers kept this request ( user id => has bookings ).
		 *
		 * @var array
		 */
		private static $listed = array();

		/**
		 * The account has a Bookings page: the customer has a booking ( through their orders, one indexed query, kept this request ).
		 *
		 * @param int $user_id Account.
		 * @return bool
		 */
		public static function listed( $user_id ) {
			global $wpdb;
			$user_id = (int) $user_id;
			if ( $user_id <= 0 || ! wp_easycart_bookings::ready() ) {
				return false;
			}
			if ( ! isset( self::$listed[ $user_id ] ) ) {
				self::$listed[ $user_id ] = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT b.booking_id FROM ec_order o INNER JOIN ec_booking b ON b.order_id = o.order_id WHERE o.user_id = %d AND b.status IN ( ' . self::SHOWN . ' ) LIMIT 1', $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- SHOWN is a constant list; the user id is prepared.
			}
			/**
			 * My Account lists a Bookings page.
			 *
			 * @since 6.0.8
			 * @param bool $listed  The customer has a booking.
			 * @param int  $user_id Account.
			 */
			return (bool) apply_filters( 'wp_easycart_account_bookings_listed', self::$listed[ $user_id ], $user_id );
		}

		/**
		 * Forget the kept answers.
		 */
		public static function forget() {
			self::$listed = array();
		}

		/**
		 * The page of the customer's bookings asked for.
		 *
		 * @param int $user_id Account.
		 * @return object part ( upcoming | past ), upcoming, past ( counts ), items, and wp_easycart_account_lists::slice()'s keys.
		 */
		public static function view( $user_id ) {
			global $wpdb;
			$user_id = (int) $user_id;
			$now     = gmdate( 'Y-m-d H:i:s', wp_easycart_booking_policy::now() );
			$base    = $wpdb->prepare( 'FROM ec_order o INNER JOIN ec_booking b ON b.order_id = o.order_id WHERE o.user_id = %d AND b.status IN ( ' . self::SHOWN . ' )', $user_id ); // phpcs:ignore WordPress.DB.PreparedSQL -- SHOWN is a constant list; the user id is prepared.
			$counts  = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM( b.ends_at > %s ) AS upcoming, SUM( b.ends_at <= %s ) AS past ', $now, $now ) . $base ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
			$up      = $counts ? (int) $counts->upcoming : 0;
			$past    = $counts ? (int) $counts->past : 0;
			$part    = class_exists( 'wp_easycart_account_lists' ) ? wp_easycart_account_lists::view( 'bookings', array( 'upcoming', 'past' ), 'upcoming' ) : 'upcoming';
			if ( 'upcoming' === $part && ! $up && $past ) {
				$part = 'past';
			}
			$slice = wp_easycart_account_lists::slice( 'past' === $part ? $past : $up, wp_easycart_account_lists::page( 'bookings' ), wp_easycart_account_lists::per_page( 'bookings' ) );
			$where = 'past' === $part ? $wpdb->prepare( ' AND b.ends_at <= %s ORDER BY b.starts_at DESC, b.booking_id DESC', $now ) : $wpdb->prepare( ' AND b.ends_at > %s ORDER BY b.starts_at ASC, b.booking_id ASC', $now );
			$rows  = $slice['total'] ? (array) $wpdb->get_results( 'SELECT b.* ' . $base . $where . $wpdb->prepare( ' LIMIT %d OFFSET %d', $slice['per_page'], $slice['offset'] ) ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- each part prepared above.
			return (object) array_merge(
				$slice,
				array(
					'part'     => $part,
					'upcoming' => $up,
					'past'     => $past,
					'items'    => $rows,
				)
			);
		}

		/**
		 * The address of a part and page of the list.
		 *
		 * @param string $part upcoming | past.
		 * @param int    $page Page.
		 * @return string
		 */
		public static function url( $part = 'upcoming', $page = 1 ) {
			return wp_easycart_account_lists::url(
				wpeasycart_links()->get_account_page( 'bookings' ),
				array(
					'bookings_view' => 'past' === $part ? 'past' : '',
					'bookings_page' => (int) $page,
				)
			) . '#ec_account_bookings';
		}

		/**
		 * The Upcoming / Past pills ( with counts; none while there is only one part ).
		 *
		 * @param object $view view().
		 * @return string HTML.
		 */
		public static function pills_html( $view ) {
			if ( ! $view->past || ! $view->upcoming ) {
				return '';
			}
			$html = '<nav class="ec_account_list_pills" aria-label="' . esc_attr( wp_easycart_booking_policy::plain( wp_easycart_booking_cart::text( 'account_title' ) ) ) . '">';
			foreach ( array(
				'upcoming' => array( wp_easycart_booking_cart::text( 'account_upcoming' ), (int) $view->upcoming ),
				'past'     => array( wp_easycart_booking_cart::text( 'account_past' ), (int) $view->past ),
			) as $part => $pill ) {
				$current = ( $part === $view->part );
				$html   .= '<a class="ec_account_list_pill' . ( $current ? ' is-current' : '' ) . '" href="' . esc_url( self::url( $part ) ) . '"' . ( $current ? ' aria-current="page"' : '' ) . '>';
				$html   .= '<span class="ec_account_list_pill_text">' . wp_kses_post( $pill[0] ) . '</span> <span class="ec_account_list_pill_count">' . esc_html( number_format_i18n( $pill[1] ) ) . '</span></a>';
			}
			return $html . '</nav>';
		}

		/**
		 * What is shown and the page links ( nothing for one page ).
		 *
		 * @param object $view view().
		 * @return string HTML.
		 */
		public static function paging_html( $view ) {
			if ( (int) $view->pages < 2 ) {
				return '';
			}
			$part = $view->part;
			$html = wp_easycart_account_lists::paging_html(
				(array) $view,
				function ( $page ) use ( $part ) {
					return self::url( $part, $page );
				},
				wp_easycart_booking_policy::plain( wp_easycart_booking_cart::text( 'account_paging' ) )
			);
			return '<div class="ec_account_list_foot"><p class="ec_account_list_range">' . esc_html( wp_easycart_account_lists::range_text( (array) $view ) ) . '</p>' . $html . '</div>';
		}

		/* ---------------------------------------------------------------- A booking's card */

		/**
		 * The resources a booking takes, by name ( "with Ana" ).
		 *
		 * @param int $booking_id Booking.
		 * @return string
		 */
		public static function with_text( $booking_id ) {
			$names = array();
			foreach ( wp_easycart_bookings::uses( (int) $booking_id ) as $use ) {
				if ( (int) $use->resource_id > 0 && '' !== (string) $use->name ) {
					$names[] = (string) $use->name;
				}
			}
			return implode( ', ', array_unique( $names ) );
		}

		/**
		 * A booking's card.
		 *
		 * @param object $booking Booking.
		 * @param array  $args    context ( account | order ), key ( the order's guest key: a guest holding their order's link ).
		 * @return string HTML.
		 */
		public static function card_html( $booking, $args = array() ) {
			$context = isset( $args['context'] ) ? (string) $args['context'] : 'account';
			$product = wp_easycart_bookings::product_row( (int) $booking->product_id );
			$title   = $product ? wp_strip_all_tags( wp_easycart_language()->convert_text( (string) $product->title ) ) : '';
			$allows  = wp_easycart_booking_policy::allows( $booking );
			$people  = wp_easycart_booking_cart::who_text( $booking );
			$with    = self::with_text( (int) $booking->booking_id );
			$allowed = wp_easycart_booking_policy::allows_text( $allows );
			/**
			 * The buttons a customer has on a booking's card ( WP EasyCart PRO: Move, Cancel ).
			 *
			 * @since 6.0.8
			 * @param array  $actions Each array( key, label ( HTML ), primary ).
			 * @param object $booking Booking.
			 * @param array  $allows  wp_easycart_booking_policy::allows().
			 * @param array  $args    card_html()'s.
			 */
			$actions = (array) apply_filters( 'wp_easycart_booking_customer_actions', array(), $booking, $allows, $args );
			$attrs   = ' data-wpec-booking="' . esc_attr( (int) $booking->booking_id ) . '"';
			if ( ! empty( $args['key'] ) ) {
				$attrs .= ' data-wpec-booking-key="' . esc_attr( (string) $args['key'] ) . '"';
			}
			$html  = '<li class="ec_booking_card is-' . esc_attr( $booking->status ) . ( 'open' === $allows['state'] ? '' : ' is-over' ) . '"' . $attrs . '>';
			$html .= '<div class="ec_booking_card_head"><span class="ec_booking_card_title">' . esc_html( $title ) . '</span>';
			$html .= '<span class="ec_booking_card_status is-' . esc_attr( $booking->status ) . '">' . wp_kses_post( wp_easycart_booking_cart::status_words( $booking->status, $booking ) ) . '</span></div>';
			$html .= '<div class="ec_booking_card_when">' . esc_html( wp_easycart_bookings::when_text( $booking ) ) . '</div>';
			$series = wp_easycart_bookings::series_text( $booking ); /* PR 8b: Every week · 2 of 6 */
			if ( '' !== $series ) {
				$html .= '<div class="ec_booking_card_series">' . esc_html( $series ) . '</div>';
			}
			if ( '' !== $people || '' !== $with ) {
				$html .= '<div class="ec_booking_card_who">' . esc_html( trim( $people . ( '' !== $people && '' !== $with ? ' · ' : '' ) . ( '' !== $with ? str_replace( '[name]', $with, wp_easycart_booking_policy::plain( wp_easycart_booking_cart::text( 'with_name' ) ) ) : '' ) ) ) . '</div>';
			}
			$html .= wp_easycart_booking_cart::guests_html( $booking ); /* PR 6a: each guest's answers */
			$paid  = class_exists( 'wp_easycart_booking_passes' ) ? wp_easycart_booking_passes::pay_text( $booking ) : ''; /* PR 8: a pass's credits, or a member's price */
			if ( '' !== $paid ) {
				$html .= '<div class="ec_booking_card_paid_with">' . esc_html( $paid ) . '</div>';
			}
			if ( '' !== $allowed ) {
				$html .= '<div class="ec_booking_card_policy">' . wp_kses_post( $allowed ) . '</div>';
			}
			$html .= '<div class="ec_booking_card_actions">';
			foreach ( $actions as $action ) {
				if ( ! is_array( $action ) || empty( $action['key'] ) || empty( $action['label'] ) ) {
					continue;
				}
				$html .= '<button type="button" class="ec_booking_action' . ( ! empty( $action['primary'] ) ? ' is-primary' : '' ) . '" data-wpec-booking-action="' . esc_attr( sanitize_key( $action['key'] ) ) . '" aria-expanded="false">' . wp_kses_post( $action['label'] ) . '</button>';
			}
			if ( 'open' === $allows['state'] && (int) $booking->order_id > 0 ) {
				$html .= '<a class="ec_booking_link" href="' . esc_url( wp_easycart_booking_cart::ics_url( (int) $booking->order_id ) ) . '" download>' . wp_kses_post( wp_easycart_booking_cart::text( 'add_calendar' ) ) . '</a>';
			}
			if ( 'account' === $context && (int) $booking->order_id > 0 ) {
				$html .= '<a class="ec_booking_link" href="' . esc_url( wpeasycart_links()->get_account_page( 'order_details', array( 'order_id' => (int) $booking->order_id ) ) ) . '">' . wp_kses_post( wp_easycart_booking_cart::text( 'action_order' ) ) . '</a>';
			}
			if ( 'open' === $allows['state'] && 'booked' === $booking->status && class_exists( 'wp_easycart_booking_tickets' ) && wp_easycart_booking_tickets::for_booking( $booking ) ) {
				$html .= '<a class="ec_booking_link" href="' . esc_url( wp_easycart_booking_tickets::order_url( (int) $booking->order_id, false ) ) . '" target="_blank" rel="noopener">' . wp_kses_post( wp_easycart_booking_cart::text( 'tickets_view' ) ) . '</a>'; /* 6.0.8 PR 5 */
			}
			$html .= '</div>';
			if ( $actions ) {
				$html .= '<div class="ec_booking_panel" hidden></div>';
			}
			/* Every card keeps its note: a card drawn again after a cancel has no buttons left, and says what happened there. */
			$html .= '<div class="ec_booking_card_note" role="status" aria-live="polite"></div>';
			return $html . '</li>';
		}

		/**
		 * The bookings of an order as cards ( My Account's order page ).
		 *
		 * @param int $order_id Order.
		 * @return string HTML ( '' without bookings ).
		 */
		public static function order_cards( $order_id ) {
			global $wpdb;
			$bookings = wp_easycart_bookings::for_order( (int) $order_id );
			if ( ! $bookings ) {
				return '';
			}
			$order = $wpdb->get_row( $wpdb->prepare( 'SELECT user_id, guest_key FROM ec_order WHERE order_id = %d', (int) $order_id ) );
			$args  = array( 'context' => 'order' );
			if ( $order && (int) $order->user_id <= 0 && '' !== (string) $order->guest_key ) {
				$args['key'] = (string) $order->guest_key; /* the page is drawn only for someone holding the order's link */
			}
			$html = '';
			foreach ( $bookings as $booking ) {
				if ( in_array( $booking->status, array( 'held', 'expired' ), true ) ) {
					continue;
				}
				$html .= self::card_html( $booking, $args );
			}
			return '' === $html ? '' : '<ul class="ec_booking_cards">' . $html . '</ul>';
		}
	}

endif;
