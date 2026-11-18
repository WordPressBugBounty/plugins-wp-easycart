<?php
/**
 * EasyCart › Bookings ( 6.0.8, the bookings plan, PR 4: https://claude.ai/artifact/SKQngy3iRU9am2BeJZvQxj ).
 *
 * Bookings are worked every day, like orders, so they have their own item in the EasyCart menu ( D4 ): the calendar first, then
 * every booking as a list, then the staff, spaces and equipment they use. WP EasyCart PRO draws the screens
 * ( wp_easycart_admin_bookings_pro ): it answers wp_easycart_admin_bookings_screen_ready and draws
 * wp_easycart_admin_bookings_screen ( $subpage ). Without it the screen is the locked preview of the calendar with sample bookings
 * ( wp_easycart_admin_upsell::print_locked_page( 'bookings' ) ), or the Update screen for an older WP EasyCart PRO.
 *
 * Bookings already made stay readable without WP EasyCart PRO ( D1, D2 ): the order screen's Booking card lists each one ( when, who,
 * the staff or space, the status ), and the order's timeline reads the booking-* entries wp_easycart_bookings writes.
 *
 * @package WP EasyCart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_bookings' ) ) :

	/**
	 * The Bookings screen's place in the admin, and bookings on the order screen.
	 */
	class wp_easycart_admin_bookings {

		/** The admin page. */
		const PAGE = 'wp-easycart-bookings';

		/** Its screens, the first is the default. */
		const SUBPAGES = array( 'calendar', 'list', 'checkin', 'waitlist', 'passes', 'resources' );

		/**
		 * Hook in ( from admin/admin-init.php ).
		 */
		public static function init() {
			add_action( 'wp_easycart_ecv2_order_details_main_top', array( __CLASS__, 'print_order_card' ), 6 );
			add_filter( 'wp_easycart_admin_order_history_entry', array( __CLASS__, 'history_entry' ), 10, 3 );
			/* PR 4c ( D6 ): a cancelled booking's refund that waits for the store. */
			add_filter( 'wp_easycart_ecv2_order_flags', array( __CLASS__, 'order_flags' ), 10, 2 );
			add_filter( 'wp_easycart_ecv2_order_next_steps', array( __CLASS__, 'next_steps' ), 10, 2 );
			add_action( 'wp_ajax_ecv2_order_booking_refund_handled', array( __CLASS__, 'ajax_refund_handled' ) );
		}

		/**
		 * Whether WP EasyCart PRO draws the Bookings screens.
		 *
		 * @return bool
		 */
		public static function screen_ready() {
			if ( ! class_exists( 'wp_easycart_bookings' ) || ! wp_easycart_bookings::ready() ) {
				return false;
			}
			/**
			 * WP EasyCart PRO draws EasyCart › Bookings.
			 *
			 * @since 6.0.8
			 * @param bool $ready Drawn.
			 */
			return (bool) apply_filters( 'wp_easycart_admin_bookings_screen_ready', false );
		}

		/**
		 * The screen asked for.
		 *
		 * @return string A SUBPAGES key.
		 */
		public static function subpage() {
			$sub = isset( $_GET['subpage'] ) ? sanitize_key( wp_unslash( $_GET['subpage'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to draw.
			return in_array( $sub, self::SUBPAGES, true ) ? $sub : self::SUBPAGES[0];
		}

		/**
		 * A Bookings screen's address.
		 *
		 * @param string $subpage A SUBPAGES key.
		 * @param array  $args    More query arguments ( booking, date, view ).
		 * @return string
		 */
		public static function url( $subpage = 'calendar', $args = array() ) {
			return add_query_arg(
				array_merge(
					array(
						'page'    => self::PAGE,
						'subpage' => in_array( $subpage, self::SUBPAGES, true ) ? $subpage : self::SUBPAGES[0],
					),
					(array) $args
				),
				admin_url( 'admin.php' )
			);
		}

		/**
		 * The calendar with one booking open in its drawer.
		 *
		 * @param int $booking_id Booking.
		 * @return string
		 */
		public static function booking_url( $booking_id ) {
			return self::url( 'calendar', array( 'booking' => (int) $booking_id ) );
		}

		/**
		 * A screen's title.
		 *
		 * @param string $subpage A SUBPAGES key.
		 * @return string
		 */
		public static function title( $subpage ) {
			$titles = array(
				'calendar'  => __( 'Bookings', 'wp-easycart' ),
				'list'      => __( 'All bookings', 'wp-easycart' ),
				'checkin'   => __( 'Check-in', 'wp-easycart' ), /* 6.0.8 PR 5 */
				'waitlist'  => __( 'Waitlist', 'wp-easycart' ), /* 6.0.8 PR 6b */
				'passes'    => __( 'Passes', 'wp-easycart' ), /* 6.0.8 PR 8 */
				'resources' => __( 'Staff and resources', 'wp-easycart' ),
			);
			return isset( $titles[ $subpage ] ) ? $titles[ $subpage ] : $titles['calendar'];
		}

		/**
		 * Draw the screen ( inside the admin shell ).
		 */
		public static function load() {
			$sub = self::subpage();
			if ( class_exists( 'wp_easycart_bookings' ) && wp_easycart_bookings::ready() && ! wp_easycart_bookings::enabled() ) {
				self::print_off(); /* the bookings switch */
				return;
			}
			if ( self::screen_ready() ) {
				/**
				 * Draw a Bookings screen ( WP EasyCart PRO ).
				 *
				 * @since 6.0.8
				 * @param string $subpage calendar | list | resources.
				 */
				do_action( 'wp_easycart_admin_bookings_screen', $sub );
				return;
			}
			if ( class_exists( 'wp_easycart_admin_upsell' ) ) {
				wp_easycart_admin_upsell::print_locked_page( 'bookings' );
			}
		}

		/**
		 * Take Bookings out of WordPress's menu while the store takes no bookings ( admin_head, after WordPress checked the page's access ).
		 */
		public static function hide_menu_item() {
			remove_submenu_page( 'wp-easycart-dashboard', self::PAGE );
		}

		/**
		 * Bookings are off ( the bookings switch, 6.0.8 ): what they do, and Turn on bookings for the people who change settings.
		 */
		public static function print_off() {
			echo '<div class="ecv2-wrap"><div class="ecv2-page-header"><div class="ecv2-page-header-left"><h1 class="ecv2-page-title">' . esc_html__( 'Bookings', 'wp-easycart' ) . '</h1></div></div>';
			echo '<div class="ecv2-card ecbk-off" style="max-width:640px;padding:24px;">';
			echo '<h2 style="margin:0 0 8px;font-size:18px;">' . esc_html__( 'Bookings are off', 'wp-easycart' ) . '</h2>';
			echo '<p style="margin:0 0 16px;">' . esc_html__( 'Turn them on to sell appointments, classes, rentals, rooms, tables, tours and event tickets that customers book from your calendar.', 'wp-easycart' ) . '</p>';
			if ( class_exists( 'wp_easycart_admin_features' ) && wp_easycart_admin_features::can() ) {
				echo wp_easycart_admin_features::switch_button( 'bookings', true, 'bookings', __( 'Turn on bookings', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
			} else {
				echo '<p style="margin:0;">' . esc_html__( 'Ask a store manager to turn on bookings in Settings › Bookings.', 'wp-easycart' ) . '</p>';
			}
			echo '</div></div>';
		}

		/* ---------------------------------------------------------------- The order screen */

		/**
		 * The order screen's Booking card: each booking on the order, read only. WP EasyCart PRO adds its actions through
		 * wp_easycart_admin_order_booking_actions.
		 *
		 * @param object $order The order.
		 */
		public static function print_order_card( $order ) {
			if ( ! is_object( $order ) || empty( $order->order_id ) || ! class_exists( 'wp_easycart_bookings' ) || ! wp_easycart_bookings::ready() ) {
				return;
			}
			$bookings = wp_easycart_bookings::for_order( (int) $order->order_id );
			if ( ! $bookings ) {
				return;
			}
			$ready = self::screen_ready();
			echo '<div class="ecdv2-card ecodv2-card-bookings" id="ecodv2_bookings_card">';
			echo '<div class="ecdv2-card-header"><h3 class="ecdv2-card-title"><span class="ecodv2-bookings-mark" aria-hidden="true">' . self::icon() . '</span>' . esc_html( 1 === count( $bookings ) ? __( 'Booking', 'wp-easycart' ) : __( 'Bookings', 'wp-easycart' ) ) . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon() is fixed SVG markup.
			if ( $ready ) {
				echo '<div class="ecdv2-card-header-actions"><a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( self::url( 'calendar', array( 'date' => wp_easycart_bookings::local( $bookings[0]->starts_at ) ? wp_easycart_bookings::local( $bookings[0]->starts_at )->format( 'Y-m-d' ) : '' ) ) ) . '">' . esc_html__( 'Open the calendar', 'wp-easycart' ) . '</a></div>';
			}
			echo '</div><div class="ecdv2-card-body"><ul class="ecodv2-bookings-list">';
			foreach ( $bookings as $booking ) {
				self::print_order_booking( $booking, $order, $ready );
			}
			echo '</ul></div></div>';
		}

		/**
		 * One booking on the order screen.
		 *
		 * @param object $booking Booking.
		 * @param object $order   Order.
		 * @param bool   $ready   WP EasyCart PRO draws the Bookings screen.
		 */
		private static function print_order_booking( $booking, $order, $ready ) {
			$product  = wp_easycart_bookings::product_row( (int) $booking->product_id );
			$settings = wp_easycart_bookings::settings( $product );
			$people   = wp_easycart_bookings::people_text( $booking, $settings );
			$uses     = array();
			foreach ( wp_easycart_bookings::uses( (int) $booking->booking_id ) as $use ) {
				if ( (int) $use->resource_id && '' !== (string) $use->name ) {
					$uses[] = (string) $use->name;
				}
			}
			$names = array();
			foreach ( wp_easycart_bookings::attendees( (int) $booking->booking_id ) as $attendee ) {
				if ( '' !== (string) $attendee->name ) {
					$names[] = (string) $attendee->name;
				}
			}
			echo '<li class="ecodv2-booking is-' . esc_attr( $booking->status ) . '" data-booking="' . (int) $booking->booking_id . '">';
			echo '<div class="ecodv2-booking-top"><strong class="ecodv2-booking-title">' . esc_html( $product ? $product->title : __( 'Booking', 'wp-easycart' ) ) . '</strong>';
			$pay_by = wp_easycart_bookings::pay_by( $booking ); /* PR 4b: a request accepted and waiting for payment */
			/* translators: %s: a date and time. */
			$status = $pay_by ? sprintf( __( 'Accepted · to be paid by %s', 'wp-easycart' ), wp_easycart_bookings::moment_text( $pay_by ) ) : wp_easycart_bookings::status_text( $booking->status );
			echo ' <span class="ecodv2-booking-status is-' . esc_attr( $booking->status ) . ( $pay_by ? ' is-accepted' : '' ) . '">' . esc_html( $status ) . '</span></div>';
			echo '<div class="ecodv2-booking-when">' . esc_html( wp_easycart_bookings::when_text( $booking, $settings ) ) . '</div>';
			$facts = array();
			if ( '' !== $people ) {
				$facts[] = $people;
			}
			if ( $uses ) {
				/* translators: %s: the staff, space or equipment booked, e.g. "Ana". */
				$facts[] = sprintf( __( 'With %s', 'wp-easycart' ), implode( ', ', $uses ) );
			}
			if ( $facts ) {
				echo '<div class="ecodv2-booking-facts">' . esc_html( implode( ' · ', $facts ) ) . '</div>';
			}
			$details = array();
			foreach ( wp_easycart_bookings::guests( $booking ) as $guest ) {
				if ( $guest['answers'] || '' !== $guest['waiver_name'] ) {
					$details[] = wp_easycart_bookings::guest_line( $guest, true ); /* PR 6a: answers and who signed the waiver */
				}
			}
			if ( $details ) {
				echo '<ul class="ecodv2-booking-guests"><li>' . implode( '</li><li>', array_map( 'esc_html', $details ) ) . '</li></ul>';
			} elseif ( $names ) {
				/* translators: %s: the names of the people booked. */
				echo '<div class="ecodv2-booking-names">' . esc_html( sprintf( __( 'Guests: %s', 'wp-easycart' ), implode( ', ', $names ) ) ) . '</div>';
			}
			$missing = in_array( $booking->status, array( 'requested', 'booked' ), true ) ? wp_easycart_bookings::waivers_missing( $booking ) : 0;
			if ( $missing ) {
				/* translators: %d: guests who have not signed. */
				echo '<div class="ecodv2-booking-waiver">' . esc_html( sprintf( _n( '%d guest hasn’t signed the waiver.', '%d guests haven’t signed the waiver.', $missing, 'wp-easycart' ), $missing ) ) . '</div>';
			}
			if ( '' !== trim( (string) $booking->note ) ) {
				echo '<div class="ecodv2-booking-note">' . nl2br( esc_html( trim( (string) $booking->note ) ) ) . '</div>';
			}
			/**
			 * Buttons for one booking on the order screen ( WP EasyCart PRO: Move, Cancel ). Return escaped HTML.
			 *
			 * @since 6.0.8
			 * @param string $html    Buttons.
			 * @param object $booking Booking.
			 * @param object $order   Order.
			 */
			$actions = (string) apply_filters( 'wp_easycart_admin_order_booking_actions', '', $booking, $order );
			if ( '' === $actions && $ready ) {
				$actions = '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( self::booking_url( (int) $booking->booking_id ) ) . '">' . esc_html__( 'Open in Bookings', 'wp-easycart' ) . '</a>';
			}
			if ( '' !== $actions ) {
				echo '<div class="ecodv2-booking-actions">' . $actions . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the filter returns escaped HTML; the default is escaped above.
			}
			echo '</li>';
		}

		/* ---------------------------------------------------------------- A refund the store owes ( PR 4c, D6 ) */

		/**
		 * What opens the refund window filled in for an order's cancelled bookings.
		 *
		 * @param array $due wp_easycart_booking_policy::refund_due().
		 * @return string onclick.
		 */
		private static function refund_onclick( $due ) {
			return 'ecodv2_booking_refund( ' . wp_json_encode(
				array(
					'lines'  => (object) $due['lines'],
					'amount' => number_format( (float) $due['amount'], 2, '.', '' ),
				)
			) . ' ); return false;';
		}

		/**
		 * The order screen's notice while a cancelled booking's refund waits for the store.
		 *
		 * @param array  $flags Notices.
		 * @param object $order Order row.
		 * @return array
		 */
		public static function order_flags( $flags, $order ) {
			if ( ! is_object( $order ) || empty( $order->order_id ) || ! class_exists( 'wp_easycart_booking_policy' ) || ! wp_easycart_bookings::ready() ) {
				return $flags;
			}
			$due = wp_easycart_booking_policy::refund_due( (int) $order->order_id );
			if ( ! $due['bookings'] ) {
				return $flags;
			}
			$amount  = self::money( $due['amount'] );
			$actions = array();
			if ( class_exists( 'wp_easycart_admin_details_orders_pro_v2' ) ) {
				$actions[] = array(
					'label'   => __( 'Open the refund', 'wp-easycart' ),
					'onclick' => self::refund_onclick( $due ),
					'primary' => true,
				);
			}
			$actions[] = array(
				'label'   => __( 'Refunded another way', 'wp-easycart' ),
				'onclick' => 'ecodv2_booking_refund_handled( this ); return false;',
			);
			$flags[]   = array(
				'kind'    => 'booking_refund',
				'title'   => __( 'Booking refund due', 'wp-easycart' ),
				/* translators: %s: an amount of money. */
				'text'    => sprintf( _n( 'The customer cancelled a booking inside its policy: %s is due back. The refund window opens filled in for you to check.', 'The customer cancelled bookings inside their policy: %s is due back. The refund window opens filled in for you to check.', count( $due['bookings'] ), 'wp-easycart' ), $amount ),
				'tone'    => 'yellow',
				'icon'    => 'undo',
				'review'  => false,
				'actions' => $actions,
			);
			return $flags;
		}

		/**
		 * The next step while a cancelled booking's refund waits ( priority 20, as a refund due ).
		 *
		 * @param array  $steps Steps.
		 * @param object $order Order row.
		 * @return array
		 */
		public static function next_steps( $steps, $order ) {
			if ( ! is_object( $order ) || empty( $order->order_id ) || ! class_exists( 'wp_easycart_booking_policy' ) || ! class_exists( 'wp_easycart_admin_details_orders_pro_v2' ) || ! wp_easycart_bookings::ready() ) {
				return $steps;
			}
			$due = wp_easycart_booking_policy::refund_due( (int) $order->order_id );
			if ( ! $due['bookings'] ) {
				return $steps;
			}
			$steps[] = array(
				'key'      => 'booking_refund',
				'priority' => 20,
				'label'    => __( 'Refund the booking', 'wp-easycart' ),
				'title'    => __( 'A cancelled booking is waiting for its refund', 'wp-easycart' ),
				'text'     => __( 'Check the amount, then refund it to the way the customer paid.', 'wp-easycart' ),
				'onclick'  => self::refund_onclick( $due ),
				'icon'     => 'undo',
			);
			return $steps;
		}

		/**
		 * Refunded another way: the notice goes, nothing else on the order changes.
		 */
		public static function ajax_refund_handled() {
			global $wpdb;
			if ( function_exists( 'ecv2_order_screen_guard' ) ) {
				ecv2_order_screen_guard();
			} else {
				wp_send_json_error( array( 'message' => __( 'Reload the page and try again.', 'wp-easycart' ) ) );
			}
			$order_id = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_order_screen_guard() checked the nonce.
			$user     = wp_get_current_user();
			$settled  = ( $order_id > 0 && class_exists( 'wp_easycart_booking_policy' ) ) ? wp_easycart_booking_policy::settle( $order_id, 'handled', ( $user && $user->exists() ) ? $user->display_name : '' ) : 0;
			if ( ! $settled ) {
				wp_send_json_error( array( 'message' => __( 'Nothing is waiting for a refund on this order. Reload the page.', 'wp-easycart' ) ) );
			}
			$order = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_order.*, ec_orderstatus.is_approved FROM ec_order LEFT JOIN ec_orderstatus ON ec_orderstatus.status_id = ec_order.orderstatus_id WHERE ec_order.order_id = %d', $order_id ) );
			$reply = ( $order && class_exists( 'wp_easycart_admin_order_screen' ) ) ? wp_easycart_admin_order_screen::refresh_reply( $order ) : array();
			$reply['message'] = __( 'Marked as refunded.', 'wp-easycart' );
			wp_send_json_success( $reply );
		}

		/**
		 * A calendar mark.
		 *
		 * @return string SVG.
		 */
		public static function icon() {
			return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 15 2 2 4-4"/></svg>';
		}

		/**
		 * The order timeline's booking-* entries ( WP EasyCart PRO's timeline asks wp_easycart_admin_order_history_entry ).
		 *
		 * @param array|null $entry Already answered.
		 * @param string     $key   The log key.
		 * @param array      $meta  Its meta.
		 * @return array|null title, subtitle ( HTML ), icon, category.
		 */
		public static function history_entry( $entry, $key, $meta ) {
			if ( is_array( $entry ) || 0 !== strpos( (string) $key, 'booking-' ) ) {
				return $entry;
			}
			$get     = function ( $name ) use ( $meta ) {
				return isset( $meta[ $name ] ) ? (string) $meta[ $name ] : '';
			};
			$product = $get( 'product' );
			$by      = $get( 'by' );
			$lines   = array();
			switch ( $key ) {
				case 'booking-created':
					$title = __( 'Booking made', 'wp-easycart' );
					if ( '' !== $get( 'when' ) ) {
						$lines[] = esc_html( trim( $product . ' · ' . $get( 'when' ), ' ·' ) );
					}
					if ( 'requested' === $get( 'status' ) ) {
						$lines[] = esc_html__( 'Waiting for you to approve it.', 'wp-easycart' );
					}
					break;
				case 'booking-moved':
					$title = __( 'Booking moved', 'wp-easycart' );
					if ( '' !== $product ) {
						$lines[] = esc_html( $product );
					}
					if ( '' !== $get( 'from' ) || '' !== $get( 'to' ) ) {
						$lines[] = '<s>' . esc_html( $get( 'from' ) ) . '</s> → ' . esc_html( $get( 'to' ) );
					}
					break;
				case 'booking-cancelled':
					/* PR 4b: a declined request, one not paid in time, one never answered. */
					$titles = array(
						'declined'   => __( 'Booking request declined', 'wp-easycart' ),
						'unpaid'     => __( 'Booking request lapsed: not paid in time', 'wp-easycart' ),
						'unanswered' => __( 'Booking request lapsed: its time came before it was accepted', 'wp-easycart' ),
					);
					$titles['session']  = __( 'Booking cancelled with its session', 'wp-easycart' ); /* PR 4c */
					$titles['customer'] = __( 'Booking cancelled by the customer', 'wp-easycart' );
					$title              = isset( $titles[ $get( 'why' ) ] ) ? $titles[ $get( 'why' ) ] : __( 'Booking cancelled', 'wp-easycart' );
					if ( '' !== $get( 'when' ) ) {
						$lines[] = esc_html( trim( $product . ' · ' . $get( 'when' ), ' ·' ) );
					}
					if ( '' !== $get( 'reason' ) ) {
						$lines[] = esc_html( $get( 'reason' ) );
					}
					break;
				case 'booking-approved':
					$title = __( 'Booking request accepted', 'wp-easycart' );
					if ( '' !== $get( 'when' ) ) {
						$lines[] = esc_html( trim( $product . ' · ' . $get( 'when' ), ' ·' ) );
					}
					/* translators: %s: a date and time. */
					$lines[] = '' !== $get( 'pay_by' ) ? esc_html( sprintf( __( 'Pay link sent: to be paid by %s.', 'wp-easycart' ), $get( 'pay_by' ) ) ) : esc_html__( 'Booked: nothing left to pay.', 'wp-easycart' );
					break;
				case 'booking-email':
					$kinds = class_exists( 'wp_easycart_booking_emails' ) ? wp_easycart_booking_emails::kind_labels() : array();
					$title = __( 'Booking email sent', 'wp-easycart' );
					if ( isset( $kinds[ $get( 'kind' ) ] ) ) {
						$lines[] = esc_html( $kinds[ $get( 'kind' ) ] );
					}
					if ( '' !== $get( 'to' ) ) {
						/* translators: %s: an email address. */
						$lines[] = esc_html( sprintf( __( 'To %s', 'wp-easycart' ), $get( 'to' ) ) );
					}
					break;
				case 'booking-policy':
					/* PR 4c: the changes and cancellations policy the customer accepted at checkout, kept for disputes. */
					$title = __( 'Booking policy accepted at checkout', 'wp-easycart' );
					foreach ( explode( "\n", $get( 'policy' ) ) as $line ) {
						if ( '' !== trim( $line ) ) {
							$lines[] = esc_html( $line );
						}
					}
					break;
				case 'booking-refund-due':
					$title = __( 'Booking refund due', 'wp-easycart' );
					if ( '' !== $get( 'when' ) ) {
						$lines[] = esc_html( trim( $product . ' · ' . $get( 'when' ), ' ·' ) );
					}
					/* translators: 1: an amount of money, 2: a percentage. */
					$lines[] = esc_html( sprintf( __( '%1$s ( %2$s%% of what was paid, from its policy ) waits for you to refund it.', 'wp-easycart' ), self::money( $get( 'amount' ) ), (int) $get( 'percent' ) ) );
					break;
				case 'booking-refund-handled':
					$title = __( 'Booking refund marked as made another way', 'wp-easycart' );
					if ( '' !== $get( 'amount' ) ) {
						$lines[] = esc_html( self::money( $get( 'amount' ) ) );
					}
					break;
				case 'booking-refunded':
					$title = __( 'Booking refunded on its own', 'wp-easycart' );
					if ( '' !== $get( 'when' ) ) {
						$lines[] = esc_html( trim( $product . ' · ' . $get( 'when' ), ' ·' ) );
					}
					/* translators: %s: an amount of money. */
					$lines[] = esc_html( sprintf( __( '%s back to the way the customer paid.', 'wp-easycart' ), self::money( $get( 'amount' ) ) ) );
					break;
				case 'booking-credit':
					$title = __( 'Store credit given for a cancelled booking', 'wp-easycart' );
					/* translators: 1: an amount of money, 2: a gift card code. */
					$lines[] = esc_html( sprintf( __( '%1$s on gift card %2$s.', 'wp-easycart' ), self::money( $get( 'amount' ) ), $get( 'code' ) ) );
					break;
				default:
					return $entry;
			}
			if ( '' !== $by ) {
				/* translators: %s: who did it ( a person's name, or "The customer" ). */
				$lines[] = esc_html( sprintf( __( 'By %s', 'wp-easycart' ), $by ) );
			}
			$icons = array(
				'booking-cancelled'      => 'dashicons-dismiss',
				'booking-approved'       => 'dashicons-yes-alt',
				'booking-email'          => 'dashicons-email-alt',
				'booking-policy'         => 'dashicons-media-text',
				'booking-refund-due'     => 'dashicons-undo',
				'booking-refund-handled' => 'dashicons-undo',
				'booking-refunded'       => 'dashicons-undo',
				'booking-credit'         => 'dashicons-tickets-alt',
			);
			$payments = array( 'booking-refund-due', 'booking-refund-handled', 'booking-refunded', 'booking-credit' );
			return array(
				'title'    => $title,
				'subtitle' => implode( '<br>', $lines ),
				'icon'     => isset( $icons[ $key ] ) ? $icons[ $key ] : 'dashicons-calendar-alt',
				'category' => 'booking-email' === $key ? 'emails' : ( in_array( $key, $payments, true ) ? 'payments' : ( 'booking-policy' === $key ? 'notes' : 'fulfillment' ) ),
			);
		}

		/**
		 * An amount in the store's money.
		 *
		 * @param mixed $amount Amount.
		 * @return string
		 */
		private static function money( $amount ) {
			return isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) ? wp_strip_all_tags( $GLOBALS['currency']->get_currency_display( (float) $amount ) ) : number_format_i18n( (float) $amount, 2 );
		}
	}

	wp_easycart_admin_bookings::init();

endif;
