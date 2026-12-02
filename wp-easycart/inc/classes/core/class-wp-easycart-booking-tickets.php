<?php
/**
 * Booking tickets and check-in ( 6.0.8, bookings PR 5, D16; the bookings plan ).
 *
 * A product with tickets ( booking settings `tickets`, on for sessions ) gives each guest named at checkout a ticket with its own code,
 * else one ticket for the booking that admits all its places. The codes live on ec_booking_attendee ( a booking with no names gets one
 * row of people_type _booking ) and are made the first time a booked booking's tickets are asked for, under a lock, never for a
 * request or a cancelled booking. A ticket has its own page ( ?wpec_ticket=CODE: what, when, where, who, the code and, with WP EasyCart
 * PRO, its QR code; staff signed in can check it in there ), an order has one page with all its tickets ( ?wpec_tickets=ORDER&k=KEY ),
 * and the receipt carries them. Check-in is one write ( check_in() ): an atomic update that refuses a second scan of one ticket, the
 * booking's own time window, a series pass checked in for the date of its booking ( the booking of its series on that day ).
 *
 * WP EasyCart PRO draws the QR codes, the PDF of an order's tickets and the check-in screen; checking in a ticket already sold keeps
 * working without a license ( D2 ).
 *
 * @package WP EasyCart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_booking_tickets' ) ) :

	/**
	 * Tickets, made and checked in.
	 */
	class wp_easycart_booking_tickets {

		/** Characters of a code's random part: no 0 / O, 1 / I / L or U to misread. */
		const ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

		/** The people_type of a booking's one ticket when no guests are named: it admits every place. */
		const WHOLE = '_booking';

		/** How long before the time a ticket can be checked in, and how long after the end ( seconds ). */
		const EARLY = 4 * HOUR_IN_SECONDS;
		const LATE  = 2 * HOUR_IN_SECONDS;

		/**
		 * Tickets read this request, by booking id.
		 *
		 * @var array
		 */
		private static $cache = array();

		/**
		 * Hook in ( from inc/ec_config.php ).
		 */
		public static function init() {
			add_action( 'template_redirect', array( __CLASS__, 'serve' ), 1 );
			add_action( 'admin_post_wpec_ticket_checkin', array( __CLASS__, 'staff_check_in' ) );
		}

		/** Forget what this request read. */
		public static function forget() {
			self::$cache = array();
		}

		/* ---------------------------------------------------------------- Making tickets */

		/**
		 * Whether a booking's product gives tickets.
		 *
		 * @param object|array $source A booking, a product row, or booking settings.
		 * @return bool
		 */
		public static function enabled( $source ) {
			if ( is_object( $source ) && isset( $source->booking_id ) ) {
				$source = wp_easycart_bookings::product_row( (int) $source->product_id );
			}
			if ( ! $source ) {
				return false;
			}
			$settings = is_array( $source ) && isset( $source['model'] ) ? $source : wp_easycart_bookings::settings( $source );
			/**
			 * Whether a booking product gives tickets.
			 *
			 * @since 6.0.8
			 * @param bool  $on       Tickets.
			 * @param array $settings Booking settings.
			 */
			return (bool) apply_filters( 'wp_easycart_booking_tickets_enabled', ! empty( $settings['tickets'] ), $settings );
		}

		/**
		 * The three letters a product's codes start with ( the first letters of its words, else of its name ).
		 *
		 * @param string $title Product title.
		 * @return string
		 */
		public static function prefix( $title ) {
			$title = remove_accents( wp_strip_all_tags( (string) $title ) );
			$words = preg_split( '/[^A-Za-z]+/', $title, -1, PREG_SPLIT_NO_EMPTY );
			$out   = '';
			if ( count( $words ) >= 3 ) {
				foreach ( array_slice( $words, 0, 3 ) as $word ) {
					$out .= $word[0];
				}
			} else {
				$out = implode( '', $words );
			}
			return str_pad( substr( strtoupper( $out ), 0, 3 ), 3, 'X' );
		}

		/**
		 * A new code: the product's letters and eight random ones ( "WJN-7Q4K-2D9X" ).
		 *
		 * @param string $prefix prefix().
		 * @return string
		 */
		public static function new_code( $prefix ) {
			$chars = '';
			$max   = strlen( self::ALPHABET ) - 1;
			for ( $i = 0; $i < 8; $i++ ) {
				$chars .= self::ALPHABET[ random_int( 0, $max ) ];
			}
			return $prefix . '-' . substr( $chars, 0, 4 ) . '-' . substr( $chars, 4 );
		}

		/**
		 * A code as typed or scanned, written as stored: a ticket address's code, capitals, the dashes put back.
		 *
		 * @param string $raw Typed, or a scanned address.
		 * @return string '' for nothing usable.
		 */
		public static function normalize( $raw ) {
			$raw = trim( (string) $raw );
			if ( preg_match( '/[?&]wpec_ticket=([^&#\s]+)/', $raw, $m ) ) {
				$raw = rawurldecode( $m[1] );
			}
			$raw = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $raw ) );
			if ( 11 !== strlen( $raw ) ) {
				return '';
			}
			return substr( $raw, 0, 3 ) . '-' . substr( $raw, 3, 4 ) . '-' . substr( $raw, 7, 4 );
		}

		/**
		 * Make a booked booking's tickets: a code for each guest named, or one ticket for the whole booking. Nothing for a request, a
		 * cancelled booking or a product without tickets.
		 *
		 * @param object $booking Booking.
		 * @return bool Whether the booking has tickets now.
		 */
		public static function issue( $booking ) {
			global $wpdb;
			if ( ! is_object( $booking ) || ! in_array( $booking->status, array( 'booked', 'done' ), true ) || ! self::enabled( $booking ) ) {
				return false;
			}
			$id    = (int) $booking->booking_id;
			$need  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_booking_attendee WHERE booking_id = %d AND ( code IS NULL OR code = %s )', $id, '' ) );
			$exist = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_booking_attendee WHERE booking_id = %d', $id ) );
			if ( $exist && ! $need ) {
				return true;
			}
			$lock = 'wpec_tickets_' . $id;
			$got  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 5 )', $lock ) );
			if ( $exist ) {
				self::fill_guests( $booking );
			}
			if ( ! $exist && ! (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_booking_attendee WHERE booking_id = %d', $id ) ) ) {
				$wpdb->insert(
					'ec_booking_attendee',
					array(
						'booking_id'  => $id,
						'people_type' => self::WHOLE,
						'name'        => (string) $booking->name,
						'email'       => (string) $booking->email,
					),
					array( '%d', '%s', '%s', '%s' )
				);
			}
			$product = wp_easycart_bookings::product_row( (int) $booking->product_id );
			$prefix  = self::prefix( $product ? $product->title : '' );
			$rows    = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT attendee_id FROM ec_booking_attendee WHERE booking_id = %d AND ( code IS NULL OR code = %s ) ORDER BY attendee_id', $id, '' ) );
			foreach ( $rows as $attendee_id ) {
				for ( $try = 0; $try < 5; $try++ ) {
					$code = self::new_code( $prefix );
					$wpdb->suppress_errors( true );
					$done = $wpdb->query( $wpdb->prepare( "UPDATE ec_booking_attendee SET code = %s WHERE attendee_id = %d AND ( code IS NULL OR code = '' )", $code, (int) $attendee_id ) );
					$wpdb->suppress_errors( false );
					if ( false !== $done ) {
						break; /* 0 = another request gave it a code first; a duplicate code ( false ) tries again */
					}
				}
			}
			if ( $got ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
			}
			unset( self::$cache[ $id ] );
			return true;
		}

		/**
		 * Guests named at checkout get their people type in the picker's order ( 2 adults then 1 child ), and a guest left unnamed a ticket
		 * of their own, so every place has one ticket.
		 *
		 * @param object $booking Booking.
		 */
		private static function fill_guests( $booking ) {
			global $wpdb;
			$id   = (int) $booking->booking_id;
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT attendee_id, people_type FROM ec_booking_attendee WHERE booking_id = %d ORDER BY attendee_id', $id ) );
			if ( ! $rows || self::WHOLE === (string) $rows[0]->people_type ) {
				return;
			}
			$types = array();
			foreach ( wp_easycart_bookings::people( $booking ) as $key => $count ) {
				$types = array_merge( $types, array_fill( 0, min( (int) $count, 500 ), (string) $key ) );
			}
			$types  = array_slice( $types, 0, 500 );
			$places = min( 500, max( count( $types ), (int) $booking->places ) );
			$have   = count( $rows );
			for ( $i = $have; $i < $places; $i++ ) {
				$wpdb->insert(
					'ec_booking_attendee',
					array(
						'booking_id'  => $id,
						'people_type' => isset( $types[ $i ] ) ? $types[ $i ] : '',
					),
					array( '%d', '%s' )
				);
			}
			foreach ( $rows as $i => $row ) {
				if ( '' === (string) $row->people_type && isset( $types[ $i ] ) ) {
					$wpdb->update( 'ec_booking_attendee', array( 'people_type' => $types[ $i ] ), array( 'attendee_id' => (int) $row->attendee_id ), array( '%s' ), array( '%d' ) );
				}
			}
		}

		/**
		 * A booking's tickets, made first when needed.
		 *
		 * @param object $booking Booking.
		 * @param bool   $issue   Make missing codes.
		 * @return array Tickets: id, code, name, email, type ( the people type's name ), whole, admits, checked_in_at ( UTC ), checked_in_by,
		 *               checked_in ( local time in words ), url.
		 */
		public static function for_booking( $booking, $issue = true ) {
			global $wpdb;
			if ( ! is_object( $booking ) ) {
				return array();
			}
			$id = (int) $booking->booking_id;
			if ( isset( self::$cache[ $id ] ) ) {
				return self::$cache[ $id ];
			}
			if ( $issue && ! self::issue( $booking ) ) {
				return array();
			}
			if ( ! $issue && ! self::enabled( $booking ) ) {
				return array();
			}
			$settings = wp_easycart_bookings::settings( wp_easycart_bookings::product_row( (int) $booking->product_id ) );
			$types    = array();
			foreach ( (array) $settings['people'] as $type ) {
				$types[ $type['key'] ] = $type['name'];
			}
			$out = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM ec_booking_attendee WHERE booking_id = %d AND code IS NOT NULL AND code <> '' ORDER BY attendee_id", $id ) ) as $row ) {
				$whole = self::WHOLE === (string) $row->people_type;
				/* A guest left unnamed: no name ( shown as a guest of the booker ); the booking's own ticket: the booker. */
				$named = '' !== (string) $row->name ? (string) $row->name : ( $whole ? (string) $booking->name : '' );
				$at      = $row->checked_in_at ? wp_easycart_bookings::local( $row->checked_in_at ) : null;
				$answers = array(); /* PR 6a: the guest's answers, as the guest list and check-in show them */
				foreach ( (array) json_decode( (string) $row->answers, true ) as $answer ) {
					if ( is_array( $answer ) && isset( $answer['label'], $answer['text'] ) && '' !== (string) $answer['text'] ) {
						$answers[] = array(
							'label' => (string) $answer['label'],
							'text'  => (string) $answer['text'],
						);
					}
				}
				$out[] = array(
					'id'            => (int) $row->attendee_id,
					'booking_id'    => $id,
					'code'          => (string) $row->code,
					'name'          => $named,
					'customer'      => (string) $booking->name,
					'email'         => (string) $row->email,
					'type'          => ( ! $whole && isset( $types[ (string) $row->people_type ] ) ) ? wp_easycart_language()->convert_text( $types[ (string) $row->people_type ] ) : '',
					'whole'         => $whole,
					'admits'        => $whole ? max( 1, (int) $booking->places ) : 1,
					'checked_in_at' => (string) $row->checked_in_at,
					'checked_in_by' => (int) $row->checked_in_by,
					'checked_in'    => $at ? wp_date( (string) get_option( 'time_format', 'g:i a' ), $at->getTimestamp() ) : '',
					'url'           => self::url( (string) $row->code ),
					'answers'       => wp_easycart_bookings::answers_text( $answers ),
					'waiver'        => (string) $row->waiver_name,
					'waiver_needed' => ! empty( $settings['waiver']['on'] ) && '' === (string) $row->waiver_name,
				);
			}
			self::$cache[ $id ] = $out;
			return $out;
		}

		/**
		 * An order's tickets, booking by booking ( booked bookings with tickets only ).
		 *
		 * @param int $order_id Order.
		 * @return array list of array( booking, tickets ).
		 */
		public static function for_order( $order_id ) {
			$out = array();
			foreach ( wp_easycart_bookings::for_order( (int) $order_id ) as $booking ) {
				$tickets = self::for_booking( $booking );
				if ( $tickets ) {
					$out[] = array(
						'booking' => $booking,
						'tickets' => $tickets,
					);
				}
			}
			return $out;
		}

		/**
		 * A ticket by its code, with its booking.
		 *
		 * @param string $code A code as stored ( normalize() ).
		 * @return array|null ticket ( the attendee row ), booking.
		 */
		public static function find( $code ) {
			global $wpdb;
			$code = self::normalize( $code );
			if ( '' === $code ) {
				return null;
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_booking_attendee WHERE code = %s', $code ) );
			if ( ! $row ) {
				return null;
			}
			$booking = wp_easycart_bookings::get( (int) $row->booking_id, true );
			return $booking ? array(
				'ticket'  => $row,
				'booking' => $booking,
			) : null;
		}

		/* ---------------------------------------------------------------- Check-in */

		/**
		 * The local day a booking starts on ( Y-m-d ).
		 *
		 * @param object $booking Booking.
		 * @return string
		 */
		public static function day_of( $booking ) {
			$local = wp_easycart_bookings::local( $booking->starts_at );
			return $local ? $local->format( 'Y-m-d' ) : '';
		}

		/**
		 * Check a ticket in: the one write, refusing a second scan of one ticket.
		 *
		 * @param string|int $ticket A code ( or a scanned address ), or an attendee id.
		 * @param array      $args   by ( user id ), at ( UTC seconds the scan was made: an offline scan sent later; never in the future, at most
		 *                           a day back ), day ( Y-m-d: a series pass checks in the booking of its series on that day ), force ( outside
		 *                           the booking's time ).
		 * @return array state ( in | already | unknown | cancelled | not_booked | not_today ), ticket ( for_booking()'s ), booking ( id, product,
		 *               when ), at ( words ), by ( name ).
		 */
		public static function check_in( $ticket, $args = array() ) {
			global $wpdb;
			$args = wp_parse_args(
				$args,
				array(
					'by'    => get_current_user_id(),
					'at'    => 0,
					'day'   => '',
					'force' => false,
				)
			);
			$out  = array(
				'state'   => 'unknown',
				'ticket'  => null,
				'booking' => null,
				'at'      => '',
				'by'      => '',
			);
			$row  = is_numeric( $ticket ) && (int) $ticket > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_booking_attendee WHERE attendee_id = %d', (int) $ticket ) ) : null;
			if ( ! $row ) {
				$code = self::normalize( (string) $ticket );
				$row  = '' !== $code ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_booking_attendee WHERE code = %s', $code ) ) : null;
			}
			$booking = $row ? wp_easycart_bookings::get( (int) $row->booking_id, true ) : null;
			if ( ! $row || ! $booking || '' === (string) $row->code ) {
				return $out;
			}
			/* A series pass: the booking of its series on the day asked for, the guest in the same place. */
			if ( '' !== (string) $args['day'] && '' !== (string) $booking->series_key && self::day_of( $booking ) !== $args['day'] ) {
				$sibling = self::series_sibling( $booking, $row, (string) $args['day'] );
				if ( $sibling ) {
					list( $booking, $row ) = $sibling;
				}
			}
			$out['booking'] = self::booking_summary( $booking );
			if ( 'cancelled' === $booking->status ) {
				$out['state'] = 'cancelled';
				return self::with_ticket( $out, $booking, $row );
			}
			if ( ! in_array( $booking->status, array( 'booked', 'done' ), true ) ) {
				$out['state'] = 'not_booked';
				return self::with_ticket( $out, $booking, $row );
			}
			$now   = class_exists( 'wp_easycart_booking_policy' ) ? wp_easycart_booking_policy::now() : time();
			$start = strtotime( $booking->starts_at . ' UTC' );
			$end   = strtotime( ( $booking->ends_at ? $booking->ends_at : $booking->starts_at ) . ' UTC' );
			if ( empty( $args['force'] ) && ( $now < $start - self::EARLY || $now > $end + self::LATE ) ) {
				$out['state'] = 'not_today';
				return self::with_ticket( $out, $booking, $row );
			}
			$at   = (int) $args['at'];
			$at   = ( $at > $now - DAY_IN_SECONDS && $at <= $now ) ? $at : $now;
			$done = $wpdb->query( $wpdb->prepare( 'UPDATE ec_booking_attendee SET checked_in_at = %s, checked_in_by = %d WHERE attendee_id = %d AND checked_in_at IS NULL', gmdate( 'Y-m-d H:i:s', $at ), (int) $args['by'], (int) $row->attendee_id ) );
			unset( self::$cache[ (int) $booking->booking_id ] );
			$row          = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_booking_attendee WHERE attendee_id = %d', (int) $row->attendee_id ) );
			$out['state'] = $done ? 'in' : 'already';
			$out          = self::with_ticket( $out, $booking, $row );
			if ( $done ) {
				wp_easycart_bookings::fire(
					'checked_in',
					(int) $booking->booking_id,
					array(
						'attendee_id' => (int) $row->attendee_id,
						'by'          => (int) $args['by'],
						'at'          => $at,
					)
				);
			}
			return $out;
		}

		/**
		 * Take a check-in back.
		 *
		 * @param int $attendee_id Ticket.
		 * @return bool Whether it was checked in.
		 */
		public static function undo( $attendee_id ) {
			global $wpdb;
			$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT booking_id FROM ec_booking_attendee WHERE attendee_id = %d', (int) $attendee_id ) );
			$done = $wpdb->query( $wpdb->prepare( 'UPDATE ec_booking_attendee SET checked_in_at = NULL, checked_in_by = 0 WHERE attendee_id = %d AND checked_in_at IS NOT NULL', (int) $attendee_id ) );
			if ( $row ) {
				unset( self::$cache[ (int) $row->booking_id ] );
			}
			if ( $done ) {
				/**
				 * A check-in was taken back.
				 *
				 * @since 6.0.8
				 * @param int $attendee_id Ticket.
				 * @param int $booking_id  Booking.
				 */
				do_action( 'wp_easycart_booking_checkin_undone', (int) $attendee_id, $row ? (int) $row->booking_id : 0 );
			}
			return (bool) $done;
		}

		/**
		 * The booking of a series pass's series on a day, and the same guest's ticket on it.
		 *
		 * @param object $booking The pass's booking.
		 * @param object $row     Its ticket.
		 * @param string $day     Y-m-d.
		 * @return array|null array( booking, ticket row ).
		 */
		private static function series_sibling( $booking, $row, $day ) {
			global $wpdb;
			$siblings = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_booking WHERE series_key = %s AND order_id = %d AND product_id = %d ORDER BY starts_at', (string) $booking->series_key, (int) $booking->order_id, (int) $booking->product_id ) );
			$position = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_booking_attendee WHERE booking_id = %d AND attendee_id < %d', (int) $booking->booking_id, (int) $row->attendee_id ) );
			foreach ( $siblings as $other ) {
				if ( self::day_of( $other ) !== $day ) {
					continue;
				}
				self::issue( $other );
				$ticket = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_booking_attendee WHERE booking_id = %d ORDER BY attendee_id LIMIT %d, 1', (int) $other->booking_id, $position ) );
				if ( $ticket ) {
					return array( $other, $ticket );
				}
			}
			return null;
		}

		/**
		 * A check-in answer with its ticket and who checked it in.
		 *
		 * @param array  $out     Answer.
		 * @param object $booking Booking.
		 * @param object $row     Ticket row.
		 * @return array
		 */
		private static function with_ticket( $out, $booking, $row ) {
			foreach ( self::for_booking( $booking, false ) as $ticket ) {
				if ( (int) $ticket['id'] === (int) $row->attendee_id ) {
					$out['ticket'] = $ticket;
					$out['at']     = $ticket['checked_in'];
				}
			}
			if ( $row && (int) $row->checked_in_by ) {
				$user      = get_userdata( (int) $row->checked_in_by );
				$out['by'] = $user ? (string) $user->display_name : '';
			}
			return $out;
		}

		/**
		 * Where a booking is: its own location, else its product's ( '' for none ).
		 *
		 * @param object $booking Booking.
		 * @return string
		 */
		public static function where_text( $booking ) {
			if ( ! class_exists( 'wp_easycart_locations' ) ) {
				return '';
			}
			$location_id = (int) $booking->location_id;
			if ( ! $location_id ) {
				$settings    = wp_easycart_bookings::settings( wp_easycart_bookings::product_row( (int) $booking->product_id ) );
				$location_id = isset( $settings['location_id'] ) ? (int) $settings['location_id'] : 0;
			}
			$location = $location_id ? wp_easycart_locations::get( $location_id ) : null;
			if ( ! $location ) {
				return '';
			}
			$address = wp_easycart_locations::address( $location );
			return trim( (string) $location->location_label . ( '' !== $address ? ' · ' . $address : '' ), ' ·' );
		}

		/**
		 * A booking in a line or two.
		 *
		 * @param object $booking Booking.
		 * @return array id, product, when, places, where, order_id, status.
		 */
		public static function booking_summary( $booking ) {
			$product = wp_easycart_bookings::product_row( (int) $booking->product_id );
			return array(
				'id'       => (int) $booking->booking_id,
				'product'  => $product ? wp_easycart_language()->convert_text( $product->title ) : '',
				'when'     => wp_easycart_bookings::when_text( $booking ),
				'places'   => (int) $booking->places,
				'where'    => self::where_text( $booking ),
				'order_id' => (int) $booking->order_id,
				'status'   => (string) $booking->status,
			);
		}

		/**
		 * The tickets of a day ( or of one session, or one product's ): what the check-in screen and the manifest list.
		 *
		 * @param string $day        Y-m-d, the store's day.
		 * @param int    $session_id A session ( 0 = every booking of the day ).
		 * @param int    $product_id A product ( 0 = every product ).
		 * @return array tickets ( for_booking()'s with booking: summary, customer, phone, people ), sessions ( session_id, product, time, count ).
		 */
		public static function day( $day, $session_id = 0, $product_id = 0 ) {
			global $wpdb;
			$day = wp_easycart_bookings::date_key( $day );
			if ( '' === $day ) {
				return array(
					'tickets'  => array(),
					'sessions' => array(),
				);
			}
			$zone  = wp_timezone();
			$from  = new DateTimeImmutable( $day . ' 00:00:00', $zone );
			$to    = $from->modify( '+1 day' );
			$where = $wpdb->prepare( "WHERE b.status IN ( 'booked', 'done' ) AND b.starts_at >= %s AND b.starts_at < %s", wp_easycart_bookings::to_utc( $from ), wp_easycart_bookings::to_utc( $to ) );
			if ( $product_id ) {
				$where .= $wpdb->prepare( ' AND b.product_id = %d', (int) $product_id );
			}
			$rows     = (array) $wpdb->get_results( "SELECT b.* FROM ec_booking b {$where} ORDER BY b.starts_at, b.booking_id LIMIT 2000" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- built with prepare() above.
			$tickets  = array();
			$sessions = array();
			foreach ( $rows as $booking ) {
				if ( ! self::enabled( $booking ) ) {
					continue;
				}
				$key = (int) $booking->session_id ? 's' . (int) $booking->session_id : 'p' . (int) $booking->product_id . '-' . (string) $booking->starts_at;
				if ( ! isset( $sessions[ $key ] ) ) {
					$local            = wp_easycart_bookings::local( $booking->starts_at );
					$product          = wp_easycart_bookings::product_row( (int) $booking->product_id );
					$sessions[ $key ] = array(
						'key'        => $key,
						'session_id' => (int) $booking->session_id,
						'product_id' => (int) $booking->product_id,
						'product'    => $product ? wp_easycart_language()->convert_text( $product->title ) : '',
						'time'       => $local ? wp_date( (string) get_option( 'time_format', 'g:i a' ), $local->getTimestamp() ) : '',
						'starts_at'  => (string) $booking->starts_at,
						'tickets'    => 0,
						'admits'     => 0,
						'in'         => 0,
					);
				}
				if ( $session_id && (int) $booking->session_id !== (int) $session_id ) {
					continue;
				}
				$summary = self::booking_summary( $booking );
				foreach ( self::for_booking( $booking ) as $ticket ) {
					$ticket['session']  = $key;
					$ticket['booking']  = $summary;
					$ticket['customer'] = (string) $booking->name;
					$ticket['people']   = class_exists( 'wp_easycart_booking_cart' ) ? wp_strip_all_tags( wp_easycart_booking_cart::who_text( $booking ) ) : '';
					$tickets[]          = $ticket;
					++$sessions[ $key ]['tickets'];
					$sessions[ $key ]['admits'] += $ticket['admits'];
					if ( '' !== $ticket['checked_in_at'] ) {
						$sessions[ $key ]['in'] += $ticket['admits'];
					}
				}
			}
			return array(
				'tickets'  => $tickets,
				'sessions' => array_values( $sessions ),
			);
		}

		/* ---------------------------------------------------------------- Addresses */

		/**
		 * A ticket's page.
		 *
		 * @param string $code Code.
		 * @return string
		 */
		public static function url( $code ) {
			return add_query_arg( 'wpec_ticket', rawurlencode( (string) $code ), home_url( '/' ) );
		}

		/**
		 * The key of an order's tickets page ( an emailed link, no sign in ).
		 *
		 * @param int $order_id Order.
		 * @return string
		 */
		public static function order_key( $order_id ) {
			return substr( hash_hmac( 'sha256', 'wpec-booking-tickets|' . (int) $order_id, wp_salt( 'auth' ) ), 0, 24 );
		}

		/**
		 * An order's tickets page ( '' when it has none ).
		 *
		 * @param int  $order_id Order.
		 * @param bool $check    Only when the order has tickets.
		 * @return string
		 */
		public static function order_url( $order_id, $check = true ) {
			if ( (int) $order_id <= 0 || ( $check && ! self::for_order( (int) $order_id ) ) ) {
				return '';
			}
			return add_query_arg(
				array(
					'wpec_tickets' => (int) $order_id,
					'k'            => self::order_key( (int) $order_id ),
				),
				home_url( '/' )
			);
		}

		/**
		 * A ticket's QR code image ( WP EasyCart PRO draws them; '' without it: the code is typed at the door ).
		 *
		 * @param string $code Code.
		 * @return string
		 */
		public static function qr_url( $code ) {
			/**
			 * The address of a ticket's QR code image.
			 *
			 * @since 6.0.8
			 * @param string $url  ''.
			 * @param string $code Code.
			 */
			return (string) apply_filters( 'wp_easycart_booking_ticket_qr_url', '', (string) $code );
		}

		/**
		 * An order's tickets as a PDF ( WP EasyCart PRO; '' without it ).
		 *
		 * @param int $order_id Order.
		 * @return string
		 */
		public static function pdf_url( $order_id ) {
			/**
			 * The address of an order's tickets as a PDF.
			 *
			 * @since 6.0.8
			 * @param string $url      ''.
			 * @param int    $order_id Order.
			 */
			return (string) apply_filters( 'wp_easycart_booking_tickets_pdf_url', '', (int) $order_id );
		}

		/** Whether the person signed in may check tickets in. */
		public static function can_check_in() {
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_orders' ) || current_user_can( 'wpec_manager' );
		}

		/* ---------------------------------------------------------------- Showing tickets */

		/**
		 * One ticket, drawn ( the tickets page, the PDF ).
		 *
		 * @param array  $ticket  for_booking()'s.
		 * @param object $booking Booking.
		 * @param array  $args    qr ( the QR image's src, '' = none ), staff ( a Check in button ).
		 * @return string HTML.
		 */
		public static function ticket_html( $ticket, $booking, $args = array() ) {
			$args    = wp_parse_args(
				$args,
				array(
					'qr'    => self::qr_url( $ticket['code'] ),
					'staff' => false,
				)
			);
			$summary = self::booking_summary( $booking );
			$place   = self::where_text( $booking );
			$who     = array_filter( array( $ticket['type'], $ticket['whole'] && $ticket['admits'] > 1 ? wp_strip_all_tags( wp_easycart_booking_cart::text( 'ticket_admits', array( 'count' => (int) $ticket['admits'] ) ) ) : '', $ticket['name'] ) );
			$html    = '<article class="ec_ticket' . ( '' !== $ticket['checked_in_at'] ? ' is-in' : '' ) . ( 'cancelled' === $booking->status ? ' is-cancelled' : '' ) . '" data-ticket="' . esc_attr( $ticket['code'] ) . '">';
			$html   .= '<div class="ec_ticket_main"><h2 class="ec_ticket_title">' . esc_html( $summary['product'] ) . '</h2>';
			$html   .= '<p class="ec_ticket_when">' . esc_html( $summary['when'] ) . '</p>';
			if ( '' !== $place ) {
				$html .= '<p class="ec_ticket_where">' . esc_html( $place ) . '</p>';
			}
			if ( $who ) {
				$html .= '<p class="ec_ticket_who">' . esc_html( implode( ' · ', $who ) ) . '</p>';
			}
			$html .= '<p class="ec_ticket_code"><span>' . wp_kses_post( wp_easycart_booking_cart::text( 'ticket_label' ) ) . '</span> <code>' . esc_html( $ticket['code'] ) . '</code></p>';
			if ( 'cancelled' === $booking->status ) {
				$html .= '<p class="ec_ticket_state is-bad">' . wp_kses_post( wp_easycart_booking_cart::text( 'ticket_cancelled' ) ) . '</p>';
			} elseif ( '' !== $ticket['checked_in_at'] ) {
				$html .= '<p class="ec_ticket_state is-in">' . wp_kses_post( wp_easycart_booking_cart::text( 'ticket_checked_in', array( 'time' => $ticket['checked_in'] ) ) ) . '</p>';
			} else {
				$html .= '<p class="ec_ticket_show">' . wp_kses_post( wp_easycart_booking_cart::text( 'ticket_show' ) ) . '</p>';
			}
			if ( $args['staff'] && 'cancelled' !== $booking->status && '' === $ticket['checked_in_at'] ) {
				$html .= '<form class="ec_ticket_staff" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wpec_ticket_checkin" /><input type="hidden" name="code" value="' . esc_attr( $ticket['code'] ) . '" />' . wp_nonce_field( 'wpec-ticket-checkin-' . $ticket['code'], '_wpnonce', false, false ) . '<button type="submit" class="ec_ticket_checkin">' . esc_html__( 'Check in', 'wp-easycart' ) . '</button></form>';
			}
			$html .= '</div>';
			if ( '' !== (string) $args['qr'] && 'cancelled' !== $booking->status ) {
				$html .= '<div class="ec_ticket_qr"><img src="' . esc_attr( (string) $args['qr'] ) . '" width="160" height="160" alt="' . esc_attr( sprintf( /* translators: %s: ticket code */ __( 'QR code of ticket %s', 'wp-easycart' ), $ticket['code'] ) ) . '" /></div>';
			}
			return $html . '</article>';
		}

		/**
		 * A standalone page of tickets ( no theme: it prints and reads on a phone at the door ).
		 *
		 * @param array  $groups  for_order()'s ( or one booking's ).
		 * @param string $title   Page title.
		 * @param array  $args    pdf ( address ), staff, notice ( HTML ).
		 */
		private static function print_page( $groups, $title, $args = array() ) {
			$args = wp_parse_args(
				$args,
				array(
					'pdf'    => '',
					'staff'  => false,
					'notice' => '',
				)
			);
			nocache_headers();
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'X-Robots-Tag: noindex, nofollow', true );
			echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . esc_html( wp_strip_all_tags( $title ) . ' · ' . get_bloginfo( 'name' ) ) . '</title>';
			echo '<style>' . self::page_css() . '</style></head><body class="ec_tickets_page"><main class="ec_tickets"><header class="ec_tickets_head"><p class="ec_tickets_store">' . esc_html( get_bloginfo( 'name' ) ) . '</p><h1>' . esc_html( wp_strip_all_tags( $title ) ) . '</h1>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed CSS.
			echo '<p class="ec_tickets_tools"><button type="button" onclick="window.print()">' . esc_html__( 'Print', 'wp-easycart' ) . '</button>';
			if ( '' !== $args['pdf'] ) {
				echo ' <a href="' . esc_url( $args['pdf'] ) . '">' . wp_kses_post( wp_easycart_booking_cart::text( 'tickets_pdf' ) ) . '</a>';
			}
			echo '</p></header>';
			if ( '' !== $args['notice'] ) {
				echo '<p class="ec_tickets_notice" role="status">' . wp_kses_post( $args['notice'] ) . '</p>';
			}
			foreach ( $groups as $group ) {
				foreach ( $group['tickets'] as $ticket ) {
					echo self::ticket_html( $ticket, $group['booking'], array( 'staff' => $args['staff'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in ticket_html().
				}
			}
			echo '</main></body></html>';
		}

		/** The ticket page's styles ( printable, readable on a phone ). */
		private static function page_css() {
			return 'body{margin:0;background:#f4f6f9;color:#17202d;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}'
				. '.ec_tickets{max-width:640px;margin:0 auto;padding:24px 16px 48px}'
				. '.ec_tickets_head h1{margin:0 0 6px;font-size:24px;line-height:1.2}.ec_tickets_store{margin:0;color:#566275;font-size:14px}'
				. '.ec_tickets_tools{display:flex;gap:12px;align-items:center;margin:10px 0 18px}.ec_tickets_tools button,.ec_ticket_checkin{font:inherit;font-size:14px;font-weight:600;padding:8px 14px;border-radius:8px;border:1px solid #c5cdd8;background:#fff;color:#17202d;cursor:pointer}.ec_tickets_tools a{color:#2e6556;font-weight:600}'
				. '.ec_tickets_notice{padding:12px 14px;border-radius:10px;background:#e3f3eb;color:#134c36;font-weight:600}'
				. '.ec_ticket{display:flex;gap:16px;align-items:center;justify-content:space-between;margin:0 0 14px;padding:18px;border:2px dashed #c5cdd8;border-radius:14px;background:#fff;break-inside:avoid}'
				. '.ec_ticket.is-in{border-style:solid;border-color:#1e7a55}.ec_ticket.is-cancelled{opacity:.7}'
				. '.ec_ticket_title{margin:0 0 4px;font-size:19px;line-height:1.25}.ec_ticket p{margin:2px 0;font-size:14px;color:#3b4656}'
				. '.ec_ticket_code code{font:600 16px/1.3 ui-monospace,Consolas,monospace;letter-spacing:.06em;color:#17202d}'
				. '.ec_ticket_state.is-in{color:#1e7a55;font-weight:600}.ec_ticket_state.is-bad{color:#b3261e;font-weight:600}.ec_ticket_show{color:#566275}'
				. '.ec_ticket_staff{margin-top:10px}.ec_ticket_checkin{background:#1e7a55;border-color:#1e7a55;color:#fff}'
				. '.ec_ticket_qr img{display:block;width:140px;height:140px;image-rendering:pixelated}'
				. '@media (max-width:480px){.ec_ticket{flex-direction:column-reverse;align-items:flex-start}.ec_ticket_qr img{width:180px;height:180px}}'
				. '@media print{body{background:#fff}.ec_tickets_tools,.ec_ticket_staff{display:none}.ec_ticket{border-color:#888}}';
		}

		/**
		 * ?wpec_ticket=CODE ( one ticket; staff signed in can check it in ) and ?wpec_tickets=ORDER&k=KEY ( an order's tickets ).
		 */
		public static function serve() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only: a ticket's code or an order's key is the access.
			if ( isset( $_GET['wpec_ticket'] ) ) {
				$found  = self::find( sanitize_text_field( wp_unslash( $_GET['wpec_ticket'] ) ) );
				$notice = '';
				if ( isset( $_GET['wpec_checkin'] ) ) {
					$notice = 'in' === sanitize_key( wp_unslash( $_GET['wpec_checkin'] ) ) ? esc_html__( 'Checked in.', 'wp-easycart' ) : esc_html__( 'This ticket was checked in already.', 'wp-easycart' );
				}
				if ( ! $found ) {
					status_header( 404 );
					self::print_page( array(), wp_strip_all_tags( wp_easycart_booking_cart::text( 'ticket_not_found' ) ) );
					exit;
				}
				$tickets = array();
				foreach ( self::for_booking( $found['booking'], false ) as $ticket ) {
					if ( (int) $ticket['id'] === (int) $found['ticket']->attendee_id ) {
						$tickets[] = $ticket;
					}
				}
				self::print_page(
					array(
						array(
							'booking' => $found['booking'],
							'tickets' => $tickets,
						),
					),
					wp_easycart_booking_cart::text( 'tickets_title' ),
					array(
						'staff'  => self::can_check_in(),
						'notice' => $notice,
						'pdf'    => self::pdf_url( (int) $found['booking']->order_id ),
					)
				);
				exit;
			}
			if ( isset( $_GET['wpec_tickets'], $_GET['k'] ) ) {
				$order_id = absint( $_GET['wpec_tickets'] );
				$key      = sanitize_text_field( wp_unslash( $_GET['k'] ) );
				if ( ! $order_id || ! hash_equals( self::order_key( $order_id ), $key ) ) {
					status_header( 404 );
					self::print_page( array(), wp_strip_all_tags( wp_easycart_booking_cart::text( 'ticket_not_found' ) ) );
					exit;
				}
				self::print_page(
					self::for_order( $order_id ),
					wp_easycart_booking_cart::text( 'tickets_title' ),
					array(
						'staff' => self::can_check_in(),
						'pdf'   => self::pdf_url( $order_id ),
					)
				);
				exit;
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}

		/**
		 * The ticket page's Check in ( staff signed in, admin-post ).
		 */
		public static function staff_check_in() {
			$code = isset( $_POST['code'] ) ? self::normalize( sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) : '';
			check_admin_referer( 'wpec-ticket-checkin-' . $code );
			if ( ! self::can_check_in() ) {
				wp_die( esc_html__( 'You can’t check tickets in.', 'wp-easycart' ) );
			}
			$result = self::check_in( $code, array( 'force' => true ) );
			wp_safe_redirect( add_query_arg( 'wpec_checkin', 'in' === $result['state'] ? 'in' : 'already', self::url( $code ) ) );
			exit;
		}

		/* ---------------------------------------------------------------- Emails and pages */

		/**
		 * The tickets in an email ( the receipt, a booking email ): each ticket with its QR code and code, then View your tickets and the
		 * PDF. '' for an order with none.
		 *
		 * @param int $order_id   Order.
		 * @param int $booking_id One booking's only ( a booking email ), 0 = every booking of the order.
		 * @return string HTML for wp_easycart_email_design.
		 */
		public static function email_html( $order_id, $booking_id = 0 ) {
			if ( ! class_exists( 'wp_easycart_email_design' ) ) {
				return '';
			}
			$groups = self::for_order( (int) $order_id );
			if ( $booking_id ) {
				$groups = array_values(
					array_filter(
						$groups,
						function ( $group ) use ( $booking_id ) {
							return (int) $group['booking']->booking_id === (int) $booking_id;
						}
					)
				);
			}
			if ( ! $groups ) {
				return '';
			}
			$html = wp_easycart_email_design::get_label( wp_easycart_booking_cart::text( 'tickets_title' ) );
			foreach ( $groups as $group ) {
				$summary = self::booking_summary( $group['booking'] );
				foreach ( $group['tickets'] as $ticket ) {
					$qr    = self::qr_url( $ticket['code'] );
					$who   = array_filter( array( $ticket['type'], $ticket['whole'] && $ticket['admits'] > 1 ? wp_strip_all_tags( wp_easycart_booking_cart::text( 'ticket_admits', array( 'count' => (int) $ticket['admits'] ) ) ) : '', $ticket['name'] ) );
					$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:10px 0;border:1px dashed #c5cdd8;border-radius:10px;"><tr><td style="padding:12px 14px;vertical-align:middle;">';
					$html .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'strong' ) ) . '">' . esc_html( $summary['product'] ) . '</div>';
					$html .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'text' ) ) . '">' . esc_html( $summary['when'] ) . '</div>';
					if ( $who ) {
						$html .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'small' ) ) . '">' . esc_html( implode( ' · ', $who ) ) . '</div>';
					}
					$html .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'small' ) ) . 'font-family:Consolas,monospace;letter-spacing:.06em;"><a href="' . esc_url( $ticket['url'] ) . '">' . esc_html( $ticket['code'] ) . '</a></div>';
					$html .= '</td>';
					if ( '' !== $qr ) {
						$html .= '<td width="120" style="padding:10px;vertical-align:middle;text-align:right;"><a href="' . esc_url( $ticket['url'] ) . '"><img src="' . esc_url( $qr ) . '" width="110" height="110" alt="' . esc_attr( $ticket['code'] ) . '" style="display:block;border:0;" /></a></td>';
					}
					$html .= '</tr></table>';
				}
			}
			$html .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'small' ) ) . '">' . wp_kses_post( wp_easycart_booking_cart::text( 'ticket_show' ) ) . '</div>';
			$html .= wp_easycart_email_design::get_button(
				self::order_url( (int) $order_id, false ),
				wp_strip_all_tags( html_entity_decode( wp_easycart_booking_cart::text( 'tickets_view' ), ENT_QUOTES, 'UTF-8' ) ),
				array( 'margin' => '12px 0 0 0' )
			);
			$pdf   = self::pdf_url( (int) $order_id );
			if ( '' !== $pdf ) {
				$html .= '<div style="' . esc_attr( wp_easycart_email_design::css( 'small' ) ) . 'padding-top:8px;"><a href="' . esc_url( $pdf ) . '">' . wp_kses_post( wp_easycart_booking_cart::text( 'tickets_pdf' ) ) . '</a></div>';
			}
			return $html;
		}

		/**
		 * The link to an order's tickets ( the confirmation page, My Account ).
		 *
		 * @param int $order_id Order.
		 * @return string HTML ( '' for none ).
		 */
		public static function link_html( $order_id, $view = true ) {
			$url = self::order_url( (int) $order_id );
			if ( '' === $url ) {
				return '';
			}
			/* 6.0.8: My Account's booking cards each have View your tickets, so there only the PDF ( it showed twice ). */
			$html = $view ? '<a class="ec_order_bookings_tickets" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . wp_kses_post( wp_easycart_booking_cart::text( 'tickets_view' ) ) . '</a>' : '';
			$pdf  = self::pdf_url( (int) $order_id );
			if ( '' !== $pdf ) {
				$html .= '<a class="ec_order_bookings_tickets_pdf" href="' . esc_url( $pdf ) . '">' . wp_kses_post( wp_easycart_booking_cart::text( 'tickets_pdf' ) ) . '</a>';
			}
			return $html;
		}
	}

endif;
