<?php
/**
 * Booking emails ( 6.0.8, Settings › Documents › Booking emails, a Pro document ).
 *
 * One email per thing that happens to a booking after it is placed ( the placed order's receipt already carries the booking and its
 * calendar link ): a request accepted ( with the pay link and the time to pay by ) or confirmed, a request declined, a reminder before
 * the time, a booking moved, cancelled, or a request that lapsed. They share the template ec_booking_email.php and one document
 * ( booking_email: which parts show, per profile ). WP EasyCart PRO decides when each goes out ( Accept, Decline, Move, Cancel, the
 * reminder job ); this class draws and sends them, so a booking made before a license lapsed is still reminded ( D2 ).
 *
 * @package wp-easycart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_booking_emails' ) ) :

	/**
	 * Booking emails.
	 */
	class wp_easycart_booking_emails {

		/** The document type. */
		const TYPE = 'booking_email';

		/** What each email is about. approved = accepted, to pay; confirmed = accepted, nothing to pay. */
		const KINDS = array( 'approved', 'confirmed', 'declined', 'reminder', 'changed', 'cancelled', 'expired', 'balance', 'charge_failed', 'fee', 'returned' ); /* PR 7: the rest of a deposit, a card not charged, a no-show or late-cancel fee, a damage deposit returned */

		/**
		 * The tables and the documents are there.
		 *
		 * @return bool
		 */
		public static function ready() {
			return class_exists( 'wp_easycart_documents' ) && class_exists( 'wp_easycart_bookings' ) && wp_easycart_bookings::ready() && class_exists( 'wp_easycart_booking_cart' );
		}

		/**
		 * A booking phrase ( HTML ).
		 *
		 * @param string $key   Phrase key.
		 * @param array  $swaps [token] => text.
		 * @return string
		 */
		public static function text( $key, $swaps = array() ) {
			return wp_easycart_booking_cart::text( $key, $swaps );
		}

		/**
		 * A booking phrase as plain text ( a subject ).
		 *
		 * @param string $key   Phrase key.
		 * @param array  $swaps [token] => text.
		 * @return string
		 */
		public static function plain( $key, $swaps = array() ) {
			return trim( wp_strip_all_tags( html_entity_decode( self::text( $key, $swaps ), ENT_QUOTES, 'UTF-8' ) ) );
		}

		/**
		 * The kind an email key names, cleaned.
		 *
		 * @param string $kind A KINDS key.
		 * @return string
		 */
		public static function kind( $kind ) {
			return in_array( $kind, self::KINDS, true ) ? $kind : 'reminder';
		}

		/**
		 * What a booking email says, worked out once: the product, the time in the store's words, who, with whom, where, the price, the
		 * order, the pay link and its time, the time it had before ( moved ), the store's note.
		 *
		 * @param object $booking Booking.
		 * @param string $kind    A KINDS key.
		 * @param array  $args    note ( the store's message ), previous ( starts_at, ends_at: moved ), pay_by ( UTC seconds ), paid ( a declined
		 *                        request already paid ).
		 * @return array
		 */
		public static function facts( $booking, $kind, $args = array() ) {
			global $wpdb;
			$kind     = self::kind( $kind );
			$product  = wp_easycart_bookings::product_row( (int) $booking->product_id );
			$settings = wp_easycart_bookings::settings( $product );
			$order    = (int) $booking->order_id ? $wpdb->get_row( $wpdb->prepare( 'SELECT order_id, user_id, user_email, billing_first_name, guest_key FROM ec_order WHERE order_id = %d', (int) $booking->order_id ) ) : null;
			$name     = $order ? trim( (string) $order->billing_first_name ) : '';
			if ( '' === $name ) {
				$parts = preg_split( '/\s+/', trim( (string) $booking->name ) );
				$name  = $parts ? (string) $parts[0] : '';
			}
			$with = array();
			foreach ( wp_easycart_bookings::uses( (int) $booking->booking_id ) as $use ) {
				if ( (int) $use->resource_id ) {
					$row = $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ec_booking_resource WHERE resource_id = %d', (int) $use->resource_id ) );
					if ( $row ) {
						$with[] = (string) $row;
					}
				}
			}
			$where = '';
			if ( ! empty( $settings['location_id'] ) && class_exists( 'wp_easycart_locations' ) ) {
				$location = wp_easycart_locations::get( (int) $settings['location_id'] );
				if ( $location ) {
					$where = trim( (string) $location->location_label . ( '' !== wp_easycart_locations::address( $location ) ? ', ' . wp_easycart_locations::address( $location ) : '' ), ', ' );
				}
			}
			$was = '';
			if ( isset( $args['previous']['starts_at'] ) ) {
				$before            = clone $booking;
				$before->starts_at = (string) $args['previous']['starts_at'];
				$before->ends_at   = isset( $args['previous']['ends_at'] ) ? (string) $args['previous']['ends_at'] : (string) $booking->ends_at;
				$was               = wp_easycart_bookings::when_text( $before, $settings );
			}
			$pay_by  = isset( $args['pay_by'] ) ? (int) $args['pay_by'] : wp_easycart_bookings::pay_by( $booking );
			$pay_url = ( ( 'approved' === $kind || ( in_array( $kind, array( 'balance', 'charge_failed', 'fee' ), true ) && empty( $args['charged'] ) ) ) && $order && class_exists( 'wp_easycart_order_pay' ) ) ? (string) wp_easycart_order_pay::url( (int) $order->order_id ) : '';
			$view    = '';
			if ( $order && function_exists( 'wpeasycart_links' ) ) {
				$view = ( (int) $order->user_id > 0 ) ? (string) wpeasycart_links()->get_account_page( 'order_details', array( 'order_id' => (int) $order->order_id ) ) : ( class_exists( 'wp_easycart_order_lookup' ) ? (string) wp_easycart_order_lookup::order_url( $order ) : '' );
			}
			$facts = array(
				'kind'     => $kind,
				'booking'  => $booking,
				'title'    => $product ? wp_strip_all_tags( wp_easycart_language()->convert_text( (string) $product->title ) ) : '',
				'when'     => wp_easycart_bookings::when_text( $booking, $settings ),
				'date'     => wp_date( wp_easycart_bookings::day_format(), strtotime( $booking->starts_at . ' UTC' ) ),
				'who'      => wp_easycart_booking_cart::who_text( $booking ),
				'with'     => implode( ', ', array_unique( $with ) ),
				'where'    => $where,
				'price'    => (float) $booking->price,
				'order_id' => $order ? (int) $order->order_id : 0,
				'name'     => $name,
				'was'      => $was,
				'pay_by'   => $pay_by,
				'pay_url'  => $pay_url,
				'view'     => $view,
				'calendar' => in_array( $kind, array( 'approved', 'confirmed', 'reminder', 'changed' ), true ) && $order ? wp_easycart_booking_cart::ics_url( (int) $order->order_id ) : '',
				'tickets'  => ( in_array( $kind, array( 'confirmed', 'reminder', 'changed' ), true ) && $order && class_exists( 'wp_easycart_booking_tickets' ) ) ? wp_easycart_booking_tickets::email_html( (int) $order->order_id, (int) $booking->booking_id ) : '', /* PR 5: the booking's tickets, once booked */
				'note'     => isset( $args['note'] ) ? trim( (string) $args['note'] ) : '',
				'paid'     => ! empty( $args['paid'] ),
				'why'      => isset( $args['why'] ) ? sanitize_key( $args['why'] ) : '',
				'refund'   => isset( $args['refund'] ) ? wp_kses_post( (string) $args['refund'] ) : '', /* PR 4c: what a cancellation gives back, in words */
				'amount'   => isset( $args['amount'] ) ? round( (float) $args['amount'], 2 ) : 0.0, /* PR 7: the rest due, a fee, a deposit returned */
				'kept'     => isset( $args['kept'] ) ? round( (float) $args['kept'], 2 ) : 0.0, /* PR 7: what was kept of a damage deposit */
				'reason'   => isset( $args['reason'] ) ? sanitize_text_field( (string) $args['reason'] ) : '',
				'fee_kind' => isset( $args['fee_kind'] ) && 'late_cancel' === $args['fee_kind'] ? 'late_cancel' : 'no_show',
				'charged'  => ! empty( $args['charged'] ), /* PR 7: taken from the card on file ( no pay link ) */
				'due_on'   => isset( $args['due_on'] ) ? (string) $args['due_on'] : '', /* PR 7: the rest's due date ( UTC ) */
				'auto'     => ! empty( $args['auto'] ), /* PR 7: the rest will be charged to the card on file */
				'to'       => '' !== (string) $booking->email ? (string) $booking->email : ( $order ? (string) $order->user_email : '' ),
			);
			/**
			 * What a booking email says.
			 *
			 * @since 6.0.8
			 * @param array  $facts   Facts.
			 * @param object $booking Booking.
			 * @param string $kind    A KINDS key.
			 * @param array  $args    The send's arguments.
			 */
			return (array) apply_filters( 'wp_easycart_booking_email_facts', $facts, $booking, $kind, $args );
		}

		/**
		 * The first line of an email ( HTML ), by what happened.
		 *
		 * @param array $facts facts().
		 * @return string
		 */
		public static function intro( $facts ) {
			$time = $facts['pay_by'] ? wp_easycart_bookings::moment_text( $facts['pay_by'] ) : '';
			switch ( $facts['kind'] ) {
				case 'approved':
					return self::text( 'email_intro_approved', array( 'time' => $time ) );
				case 'confirmed':
					return self::text( 'email_intro_confirmed' );
				case 'declined':
					return self::text( $facts['paid'] ? 'email_intro_declined_paid' : 'email_intro_declined' );
				case 'changed':
					return self::text( 'email_intro_changed' );
				case 'cancelled':
					if ( 'customer' === $facts['why'] ) {
						return self::text( 'email_intro_cancelled_you' ); /* PR 4c */
					}
					return self::text( 'session' === $facts['why'] ? 'email_intro_cancelled_session' : 'email_intro_cancelled' );
				case 'expired':
					if ( 'deposit' === $facts['why'] && isset( $facts['due_on'] ) && '' !== $facts['due_on'] ) {
						return self::text( 'email_intro_expired_deposit', array( 'date' => wp_easycart_booking_deposits::date_text( $facts['due_on'] ) ) ); /* PR 7: the rest was not paid by its date */
					}
					return ( 'unpaid' === $facts['why'] && $time ) ? self::text( 'email_intro_expired_unpaid', array( 'time' => $time ) ) : self::text( 'email_intro_expired_request' );
				case 'balance':
				case 'charge_failed':
				case 'fee':
				case 'returned':
					return self::money_intro( $facts );
			}
			return self::text( 'email_intro_reminder' );
		}

		/**
		 * PR 7: the first line of an email about money ( the rest of a deposit, a card not charged, a fee, a damage deposit back ).
		 *
		 * @param array $facts facts().
		 * @return string HTML.
		 */
		private static function money_intro( $facts ) {
			$money = function ( $amount ) {
				return class_exists( 'wp_easycart_booking_deposits' ) ? wp_easycart_booking_deposits::money( $amount ) : number_format_i18n( $amount, 2 );
			};
			$date  = ( isset( $facts['due_on'] ) && '' !== $facts['due_on'] && class_exists( 'wp_easycart_booking_deposits' ) ) ? wp_easycart_booking_deposits::date_text( $facts['due_on'] ) : '';
			$swaps = array(
				'amount' => $money( $facts['amount'] ),
				'date'   => $date,
				'kept'   => $money( $facts['kept'] ),
				'reason' => $facts['reason'],
			);
			switch ( $facts['kind'] ) {
				case 'balance':
					return self::text( $facts['auto'] ? 'email_intro_balance_auto' : 'email_intro_balance', $swaps );
				case 'charge_failed':
					return self::text( 'email_intro_charge_failed', $swaps );
				case 'fee':
					return self::text( 'late_cancel' === $facts['fee_kind'] ? 'email_intro_fee_late' : 'email_intro_fee_no_show', $swaps ) . ' ' . self::text( $facts['charged'] ? 'email_fee_charged' : 'email_fee_pay', $swaps );
				case 'returned':
					if ( $facts['kept'] >= 0.005 ) {
						$line = self::text( $facts['amount'] >= 0.005 ? 'email_intro_returned_part' : 'email_intro_returned_none', $swaps );
						return '' !== $facts['reason'] ? $line . ' ' . self::text( 'email_returned_reason', $swaps ) : $line;
					}
					return self::text( 'email_intro_returned', $swaps );
			}
			return '';
		}

		/**
		 * The subject.
		 *
		 * @param array $facts facts().
		 * @return string
		 */
		public static function subject( $facts ) {
			$subject = self::plain(
				'email_subject_' . $facts['kind'],
				array(
					'title' => $facts['title'],
					'date'  => $facts['date'],
				)
			);
			/**
			 * A booking email's subject.
			 *
			 * @since 6.0.8
			 * @param string $subject Subject.
			 * @param array  $facts   facts().
			 */
			return (string) apply_filters( 'wp_easycart_booking_email_subject', $subject, $facts );
		}

		/**
		 * The email's HTML, through the document ( its profile's switches ).
		 *
		 * @param object $booking Booking.
		 * @param string $kind    A KINDS key.
		 * @param array  $args    As facts(), plus profile, overrides, output, fields ( resolved switches: the editor's preview ).
		 * @return string '' when the booking has no order.
		 */
		public static function render( $booking, $kind, $args = array() ) {
			if ( ! self::ready() || ! is_object( $booking ) || (int) $booking->order_id <= 0 ) {
				return '';
			}
			$facts  = self::facts( $booking, $kind, $args );
			$fields = isset( $args['fields'] ) && is_array( $args['fields'] ) ? $args['fields'] : wp_easycart_documents::resolve( self::TYPE, isset( $args['profile'] ) ? (string) $args['profile'] : '', isset( $args['overrides'] ) ? (array) $args['overrides'] : array(), (int) $booking->order_id );
			if ( class_exists( 'wp_easycart_order_currency' ) ) {
				wp_easycart_order_currency::push( (int) $booking->order_id );
			}
			$doc  = new wp_easycart_document(
				self::TYPE,
				(int) $booking->order_id,
				$fields,
				array(
					'output'  => isset( $args['output'] ) ? (string) $args['output'] : 'email',
					'booking' => $facts,
				)
			);
			$html = $doc->order ? $doc->capture( wp_easycart_documents::locate( wp_easycart_documents::template_file( self::TYPE ) ) ) : '';
			if ( class_exists( 'wp_easycart_order_currency' ) ) {
				wp_easycart_order_currency::pop();
			}
			return $html;
		}

		/**
		 * Send one to the customer.
		 *
		 * @param int|object $booking Booking or its id.
		 * @param string     $kind    A KINDS key.
		 * @param array      $args    As render(); to ( another address, a test ), test ( true: logged as a test ).
		 * @return bool
		 */
		public static function send( $booking, $kind, $args = array() ) {
			if ( ! self::ready() ) {
				return false;
			}
			$booking = is_object( $booking ) ? $booking : wp_easycart_bookings::get( (int) $booking, true );
			if ( ! $booking || (int) $booking->order_id <= 0 ) {
				return false;
			}
			$kind  = self::kind( $kind );
			$facts = self::facts( $booking, $kind, $args );
			$to    = isset( $args['to'] ) ? sanitize_email( (string) $args['to'] ) : $facts['to'];
			if ( ! is_email( $to ) || ! class_exists( 'ec_email' ) || ! method_exists( 'ec_email', 'send' ) ) {
				return false;
			}
			$html = self::render( $booking, $kind, $args );
			if ( '' === trim( $html ) ) {
				return false;
			}
			/**
			 * A booking email's HTML.
			 *
			 * @since 6.0.8
			 * @param string $html  HTML.
			 * @param array  $facts facts().
			 * @param array  $args  The send's arguments.
			 */
			$html    = (string) apply_filters( 'wp_easycart_booking_email_content', $html, $facts, $args );
			$subject = self::subject( $facts );
			if ( ! empty( $args['test'] ) ) {
				/* translators: %s: the email's subject */
				$subject = sprintf( __( '[Test] %s', 'wp-easycart' ), $subject );
			}
			$from = stripslashes( (string) get_option( 'ec_option_order_from_email' ) );
			$sent = ec_email::send(
				$to,
				$subject,
				$html,
				array(
					'type'     => ! empty( $args['test'] ) ? ( defined( 'ec_email::TEST_TYPE' ) ? ec_email::TEST_TYPE : 'test' ) : 'booking_' . $kind,
					'order_id' => (int) $booking->order_id,
					'channel'  => 'order',
					'headers'  => '' !== $from ? array( 'MIME-Version: 1.0', 'Content-Type: text/html; charset=utf-8', 'From: ' . $from, 'Reply-To: ' . $from ) : array(),
				)
			);
			if ( $sent && empty( $args['test'] ) ) {
				if ( function_exists( 'wp_easycart_order_log' ) ) {
					wp_easycart_order_log(
						(int) $booking->order_id,
						'booking-email',
						array(
							'booking_id' => (int) $booking->booking_id,
							'kind'       => $kind,
							'to'         => $to,
						)
					);
				}
				/**
				 * A booking email went out.
				 *
				 * @since 6.0.8
				 * @param int    $booking_id Booking.
				 * @param string $kind       A KINDS key.
				 * @param string $to         Address.
				 */
				do_action( 'wp_easycart_booking_email_sent', (int) $booking->booking_id, $kind, $to );
			}
			return (bool) $sent;
		}

		/**
		 * The kinds in the store's words ( the editor's preview menu, the order timeline ).
		 *
		 * @return array kind => label
		 */
		public static function kind_labels() {
			return array(
				'approved'      => __( 'Request accepted, to pay', 'wp-easycart' ),
				'confirmed'     => __( 'Request accepted, nothing to pay', 'wp-easycart' ),
				'declined'      => __( 'Request declined', 'wp-easycart' ),
				'reminder'      => __( 'Reminder', 'wp-easycart' ),
				'changed'       => __( 'Moved or changed', 'wp-easycart' ),
				'cancelled'     => __( 'Cancelled', 'wp-easycart' ),
				'expired'       => __( 'Not completed in time', 'wp-easycart' ),
				'balance'       => __( 'The rest of a deposit is due', 'wp-easycart' ),
				'charge_failed' => __( 'The card couldn’t be charged', 'wp-easycart' ),
				'fee'           => __( 'A no-show or late-cancel fee', 'wp-easycart' ),
				'returned'      => __( 'Refundable deposit returned', 'wp-easycart' ),
			);
		}

		/**
		 * The booking the editor's preview shows for an order: the order's own, else the store's newest with an order, else a sample on
		 * this order ( tomorrow at 10:00, its first line's title ).
		 *
		 * @param int $order_id Order.
		 * @return object|null
		 */
		public static function preview_booking( $order_id ) {
			global $wpdb;
			if ( ! self::ready() ) {
				return null;
			}
			$own = wp_easycart_bookings::for_order( (int) $order_id );
			if ( $own ) {
				return $own[0];
			}
			$id = (int) $wpdb->get_var( "SELECT booking_id FROM ec_booking WHERE order_id > 0 AND status IN ( 'requested', 'booked', 'done', 'cancelled' ) ORDER BY booking_id DESC LIMIT 1" );
			if ( $id ) {
				return wp_easycart_bookings::get( $id, true );
			}
			$line = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id FROM ec_orderdetail WHERE order_id = %d ORDER BY orderdetail_id LIMIT 1', (int) $order_id ) );
			if ( ! $line ) {
				return null;
			}
			$local = new DateTimeImmutable( wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ) . ' 10:00', wp_timezone() );
			$start = $local->getTimestamp();
			return (object) array(
				'booking_id'      => 0,
				'product_id'      => (int) $line->product_id,
				'session_id'      => 0,
				'starts_at'       => gmdate( 'Y-m-d H:i:s', $start ),
				'ends_at'         => gmdate( 'Y-m-d H:i:s', $start + HOUR_IN_SECONDS ),
				'places'          => 1,
				'people'          => '{}',
				'price'           => 45,
				'status'          => 'booked',
				'order_id'        => (int) $order_id,
				'orderdetail_id'  => 0,
				'email'           => '',
				'name'            => '',
				'details'         => '{}',
				'hold_expires_at' => null,
				'ics_uid'         => '',
				'ics_sequence'    => 0,
			);
		}

		/**
		 * The editor's preview ( and Send me a test ): an email of the kind chosen, for an order's booking.
		 *
		 * @param int    $order_id Order.
		 * @param array  $fields   Resolved switches.
		 * @param string $kind     A KINDS key ( '' = a reminder ).
		 * @return string
		 */
		public static function preview( $order_id, $fields, $kind = '' ) {
			$booking = self::preview_booking( (int) $order_id );
			if ( ! $booking ) {
				return '';
			}
			$kind = self::kind( '' !== $kind ? $kind : 'reminder' );
			$args = array(
				'fields' => $fields,
				'output' => 'preview',
				'note'   => __( 'Your message to the customer shows here when you write one.', 'wp-easycart' ),
			);
			if ( 'approved' === $kind ) {
				$args['pay_by'] = time() + DAY_IN_SECONDS;
			}
			if ( 'changed' === $kind ) {
				$args['previous'] = array(
					'starts_at' => gmdate( 'Y-m-d H:i:s', strtotime( $booking->starts_at . ' UTC' ) - DAY_IN_SECONDS ),
					'ends_at'   => gmdate( 'Y-m-d H:i:s', strtotime( $booking->ends_at . ' UTC' ) - DAY_IN_SECONDS ),
				);
			}
			if ( 'expired' === $kind ) {
				$args['why']    = 'unpaid';
				$args['pay_by'] = time() - HOUR_IN_SECONDS;
			}
			return self::render( $booking, $kind, $args );
		}

		/**
		 * The order a preview starts on: the newest with a booking, else the documents' own.
		 *
		 * @return int
		 */
		public static function preview_order_id() {
			global $wpdb;
			$id = self::ready() ? (int) $wpdb->get_var( 'SELECT order_id FROM ec_booking WHERE order_id > 0 ORDER BY booking_id DESC LIMIT 1' ) : 0;
			return $id ? $id : wp_easycart_documents::preview_order_id();
		}
	}

endif;
