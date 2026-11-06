<?php
/**
 * Pickup at checkout ( 6.0.7 ): the preorder pickup day and hour, and the restaurant pickup time.
 *
 * A customer's report ( 2026-11-02 ): shoppers were "occasionally unable to choose a pick up date", and their orders then read
 * December 31, 1969. What happened:
 *
 * - the order was saved with whatever the checkout session held: no day became strtotime( '' ), Unix time 0, which is the evening of
 *   December 31, 1969 in a US store's time zone. Only the one-page checkout's check refused an order without a day; the classic
 *   Place order, PayPal's button and the Apple Pay / Google Pay buttons on the payment step never asked, and the page's own check
 *   threw ( and let the form post ) wherever the jQuery UI datepicker was not loaded;
 * - the calendar read each weekday's rule by its position in the schedule ( Object.keys( rules )[ day ] ), so a store whose weekly
 *   rows were not Sunday to Saturday in that order, or that took one day off preorders, offered the wrong days ( a Sunday the store
 *   is closed, never a Saturday );
 * - a day that opens or closes off the hour ( 08:30 ) offered no hour at all, a holiday read the last weekday's Closed switch, and
 *   the calendar used the shopper's own clock and time zone, not the store's.
 *
 * Now the store works out the days and hours it offers ( preorder_days(), in the store's time zone, the same rules the calendar always
 * meant: a day opens for orders its "Opens" time before the day starts and closes its "Closes" time before ), the page draws only those,
 * and every way to place an order asks error() first ( order_errors(), the classic Place order, PayPal's capture, Square's charge,
 * Stripe's wallet ). An order keeps a day and hour only when it has both, else none ( NULL ), never 1969; text() prints nothing for a
 * date that is not one, so orders saved before read nothing rather than 1969.
 *
 * @package wp-easycart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_pickup' ) ) :

	/**
	 * The pickup day, hour and restaurant time a shopper may choose, and what an order keeps.
	 */
	class wp_easycart_pickup {

		/** Weekdays as ec_schedule.day_of_week writes them, Sunday first ( a JavaScript Date's getDay() ). */
		const DAYS = array( 'SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT' );

		/** The rule names get_preorder_schedule() gives each weekday. */
		const NAMES = array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' );

		/** How far ahead the days are listed at most. */
		const MAX_DAYS = 400;

		/**
		 * The days worked out this request, by location.
		 *
		 * @var array
		 */
		private static $days = array();

		/**
		 * Whether this page printed the pickup's nonce.
		 *
		 * @var bool
		 */
		private static $nonce_printed = false;

		/**
		 * The store's time zone.
		 *
		 * @return DateTimeZone
		 */
		public static function timezone() {
			return function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		}

		/**
		 * Now, in the store's time zone.
		 *
		 * @return DateTimeImmutable
		 */
		public static function now() {
			$now = new DateTimeImmutable( 'now', self::timezone() );
			/**
			 * The moment the pickup days are worked out from ( tests ).
			 *
			 * @since 6.0.7
			 * @param DateTimeImmutable $now Now, in the store's time zone.
			 */
			$filtered = apply_filters( 'wp_easycart_pickup_now', $now );
			return ( $filtered instanceof DateTimeImmutable ) ? $filtered->setTimezone( self::timezone() ) : $now;
		}

		/**
		 * The pickup location whose schedule applies ( 0: the store's ), as get_preorder_schedule() reads it.
		 *
		 * @return int
		 */
		public static function location_id() {
			if ( ! get_option( 'ec_option_multiple_location_schedules_enabled' ) || ! get_option( 'ec_option_pickup_enable_locations' ) ) {
				return 0;
			}
			return ( isset( $GLOBALS['ec_cart_data']->cart_data->pickup_location ) ) ? (int) $GLOBALS['ec_cart_data']->cart_data->pickup_location : 0;
		}

		/**
		 * The preorder rows of the schedule: weekly ( $holiday false ) or holidays.
		 *
		 * @param bool $holiday Holidays.
		 * @return array
		 */
		public static function rows( $holiday ) {
			global $wpdb;
			$location = self::location_id();
			if ( $location ) {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_schedule.* FROM ec_schedule INNER JOIN ec_location_to_schedule ON ec_location_to_schedule.schedule_id = ec_schedule.schedule_id WHERE ec_schedule.apply_to_preorder = 1 AND ec_schedule.is_holiday = %d AND ec_location_to_schedule.location_id = %d ORDER BY ec_schedule.schedule_id ASC', $holiday ? 1 : 0, $location ) );
			} else {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_schedule WHERE apply_to_preorder = 1 AND is_holiday = %d ORDER BY schedule_id ASC', $holiday ? 1 : 0 ) );
			}
			return is_array( $rows ) ? $rows : array();
		}

		/**
		 * A clock time as minutes after midnight: "8:00", "08:00", "08:00:00", "8:00 PM"; "24:00" is the end of the day.
		 *
		 * @param mixed $value The time.
		 * @return int|null Null when it is not one.
		 */
		public static function minutes( $value ) {
			if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
				return null;
			}
			if ( ! preg_match( '/^\s*(\d{1,2})(?::(\d{1,2}))?(?::\d{1,2})?\s*([AaPp]\.?[Mm]\.?)?\s*$/', (string) $value, $m ) ) {
				return null;
			}
			$hour   = (int) $m[1];
			$minute = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
			if ( ! empty( $m[3] ) ) {
				if ( $hour < 1 || $hour > 12 ) {
					return null;
				}
				$hour = ( 12 === $hour ) ? 0 : $hour;
				if ( 'p' === strtolower( substr( $m[3], 0, 1 ) ) ) {
					$hour += 12;
				}
			}
			if ( $minute > 59 || $hour > 24 || ( 24 === $hour && $minute > 0 ) ) {
				return null;
			}
			return $hour * 60 + $minute;
		}

		/**
		 * A time as the checkout keeps it ( "HH:MM" ), or '' when it is not one ( "9:0" is 09:00, as the restaurant list wrote it ).
		 *
		 * @param mixed $value The time.
		 * @return string
		 */
		public static function clean_time( $value ) {
			$minutes = self::minutes( $value );
			if ( null === $minutes || $minutes >= 1440 ) {
				return '';
			}
			return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
		}

		/**
		 * A day as the checkout keeps it ( "Y-m-d" ), or ''. Takes the day the page sends ( "2026-11-05" ), and what WP EasyCart 6.0.6
		 * and older sent ( a JavaScript Date as text: "Thu Nov 05 2026 00:00:00 GMT-0600 (Central Standard Time)" ) or printed
		 * ( "November 05, 2026" ).
		 *
		 * @param mixed $value The day.
		 * @return string
		 */
		public static function clean_day( $value ) {
			if ( ! is_string( $value ) ) {
				return '';
			}
			$value  = trim( $value );
			$months = array(
				'jan' => 1,
				'feb' => 2,
				'mar' => 3,
				'apr' => 4,
				'may' => 5,
				'jun' => 6,
				'jul' => 7,
				'aug' => 8,
				'sep' => 9,
				'oct' => 10,
				'nov' => 11,
				'dec' => 12,
			);
			$year   = 0;
			$month  = 0;
			$day    = 0;
			if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T]|$)/', $value, $m ) ) {
				$year  = (int) $m[1];
				$month = (int) $m[2];
				$day   = (int) $m[3];
			} elseif ( preg_match( '/^(?:[A-Za-z]{3},?\s+)?([A-Za-z]{3})[a-z]*\.?\s+(\d{1,2}),?\s+(\d{4})\b/', $value, $m ) && isset( $months[ strtolower( $m[1] ) ] ) ) {
				$year  = (int) $m[3];
				$month = $months[ strtolower( $m[1] ) ];
				$day   = (int) $m[2];
			}
			if ( $year < 2000 || $year > 2200 || ! checkdate( $month, $day, $year ) ) {
				return '';
			}
			return sprintf( '%04d-%02d-%02d', $year, $month, $day );
		}

		/**
		 * The window of a rule ( "months:days:hours:minutes", as the schedule screen saves it ) as a modify() string back from a day.
		 *
		 * @param string $value The rule's preorder_start or preorder_end.
		 * @return string
		 */
		private static function before( $value ) {
			$parts = array_map( 'intval', explode( ':', (string) $value ) );
			$parts = array_pad( array_map( 'abs', $parts ), 4, 0 );
			return sprintf( '-%d month -%d day -%d hour -%d minute', $parts[0], $parts[1], $parts[2], $parts[3] );
		}

		/**
		 * How many days ahead a rule can open ( its "Opens" time, rounded up ).
		 *
		 * @param string $value The rule's preorder_start.
		 * @return int
		 */
		private static function reach( $value ) {
			$parts = array_pad( array_map( 'abs', array_map( 'intval', explode( ':', (string) $value ) ) ), 4, 0 );
			return (int) ( $parts[0] * 31 + $parts[1] + ceil( ( $parts[2] * 60 + $parts[3] ) / 1440 ) + 1 );
		}

		/**
		 * The hours a rule offers: one-hour blocks ( "HH:00", as the list always was ) that start at or after it opens and end by the
		 * time it closes. No open time is midnight, no close time ( or one not after the open time ) the end of the day.
		 *
		 * @param object $row A schedule row.
		 * @return string[]
		 */
		public static function hours( $row ) {
			$open  = self::minutes( isset( $row->preorder_open_time ) ? $row->preorder_open_time : '' );
			$close = self::minutes( isset( $row->preorder_close_time ) ? $row->preorder_close_time : '' );
			$open  = ( null === $open ) ? 0 : $open;
			$close = ( null === $close || $close <= $open ) ? 1440 : $close;
			$out   = array();
			for ( $start = (int) ceil( $open / 60 ) * 60; $start + 60 <= $close; $start += 60 ) {
				$out[] = sprintf( '%02d:00', $start / 60 );
			}
			/**
			 * The hours offered for pickup on a day of the schedule.
			 *
			 * @since 6.0.7
			 * @param string[] $out "HH:MM", the start of each hour.
			 * @param object   $row The schedule row.
			 */
			return array_values( (array) apply_filters( 'wp_easycart_pickup_hours', $out, $row ) );
		}

		/**
		 * The days a shopper may pick up preorder items, in the store's time zone: day ( "Y-m-d" ) => the hours offered.
		 *
		 * A day's rule is its holiday row, else its weekday's row; a day without one, a closed one or one with no hour is not offered.
		 * A day is offered while now is between its "Opens" and its "Closes" time before the day starts ( the rules the calendar always
		 * applied, now read by weekday name and in the store's time zone ).
		 *
		 * @return array
		 */
		public static function preorder_days() {
			$location = self::location_id();
			if ( isset( self::$days[ $location ] ) ) {
				return self::$days[ $location ];
			}
			$week = array();
			foreach ( self::rows( false ) as $row ) {
				$code = strtoupper( (string) $row->day_of_week );
				if ( in_array( $code, self::DAYS, true ) ) {
					$week[ $code ] = $row; /* a second row for a day wins, as get_preorder_schedule() keeps it */
				}
			}
			$holidays = array();
			foreach ( self::rows( true ) as $row ) {
				$date = self::clean_day( (string) $row->holiday_date );
				if ( '' !== $date ) {
					$holidays[ $date ] = $row;
				}
			}
			$reach = 0;
			foreach ( array_merge( array_values( $week ), array_values( $holidays ) ) as $row ) {
				$reach = max( $reach, self::reach( $row->preorder_start ) );
			}
			$now   = self::now();
			$today = new DateTimeImmutable( $now->format( 'Y-m-d' ), self::timezone() );
			$out   = array();
			$reach = min( $reach, self::MAX_DAYS );
			for ( $i = 0; $i <= $reach; $i++ ) {
				$day  = $today->modify( '+' . $i . ' day' )->setTime( 0, 0 );
				$date = $day->format( 'Y-m-d' );
				$row  = isset( $holidays[ $date ] ) ? $holidays[ $date ] : ( isset( $week[ self::DAYS[ (int) $day->format( 'w' ) ] ] ) ? $week[ self::DAYS[ (int) $day->format( 'w' ) ] ] : null );
				if ( ! $row || ! empty( $row->preorder_closed ) ) {
					continue;
				}
				if ( $now < $day->modify( self::before( $row->preorder_start ) ) || $now > $day->modify( self::before( $row->preorder_end ) ) ) {
					continue;
				}
				$hours = self::hours( $row );
				if ( $hours ) {
					$out[ $date ] = $hours;
				}
			}
			/**
			 * The days a shopper may pick up preorder items.
			 *
			 * @since 6.0.7
			 * @param array $out      "Y-m-d" => the hours offered ( "HH:MM" ).
			 * @param int   $location The pickup location whose schedule applies ( 0: the store's ).
			 */
			self::$days[ $location ] = (array) apply_filters( 'wp_easycart_pickup_preorder_days', $out, $location );
			return self::$days[ $location ];
		}

		/**
		 * The nonce action of the pickup save ( ec_ajax_save_pickup_info ) for this checkout session.
		 *
		 * @return string
		 */
		public static function nonce_action() {
			return 'wp-easycart-pickup-' . ( isset( $GLOBALS['ec_cart_data']->ec_cart_id ) ? $GLOBALS['ec_cart_data']->ec_cart_id : '' );
		}

		/**
		 * The pickup's own nonce, once a page ( #wpec_pickup_nonce, read by ec-store.js ): the one-page checkout can print a sign-in form's
		 * nonce first, which the save refused.
		 */
		public static function print_nonce() {
			if ( self::$nonce_printed ) {
				return;
			}
			self::$nonce_printed = true;
			echo '<input type="hidden" id="wpec_pickup_nonce" value="' . esc_attr( wp_create_nonce( self::nonce_action() ) ) . '" />';
		}

		/**
		 * Forget the days worked out ( the schedule or the location changed ).
		 */
		public static function forget() {
			self::$days = array();
		}

		/**
		 * The preorder pickup the session holds: array( day, time ) ( time '' when only the day was chosen ), or null.
		 *
		 * @return array|null
		 */
		public static function choice() {
			$value = isset( $GLOBALS['ec_cart_data']->cart_data->pickup_date ) ? (string) $GLOBALS['ec_cart_data']->cart_data->pickup_date : '';
			$day   = self::clean_day( $value );
			if ( '' === $day ) {
				return null;
			}
			$time = preg_match( '/^\d{4}-\d{1,2}-\d{1,2}[ T](\d{1,2}:\d{2})/', $value, $m ) ? self::clean_time( $m[1] ) : '';
			return array(
				'day'  => $day,
				'time' => $time,
			);
		}

		/**
		 * Whether a day and hour are offered now.
		 *
		 * @param string $day  "Y-m-d".
		 * @param string $time "HH:MM".
		 * @return bool
		 */
		public static function offered( $day, $time ) {
			$days = self::preorder_days();
			return '' !== $day && '' !== $time && isset( $days[ $day ] ) && in_array( $time, $days[ $day ], true );
		}

		/**
		 * Keep the shopper's pickup choice in the checkout session ( the caller saves the session ).
		 *
		 * @param string      $day             "Y-m-d" or ''.
		 * @param string      $time            "HH:MM" or ''.
		 * @param bool|null   $asap            The restaurant's ASAP; null leaves the restaurant choice.
		 * @param string|null $restaurant_time "HH:MM" ( a scheduled restaurant pickup ).
		 */
		public static function remember( $day, $time, $asap = null, $restaurant_time = null ) {
			$data = $GLOBALS['ec_cart_data']->cart_data;
			$day  = self::clean_day( $day );
			$time = ( '' !== $day ) ? self::clean_time( $time ) : '';
			/* A day alone is kept ( the page is drawn again before the hour is chosen ); an order needs both ( error() ). */
			$data->pickup_date = ( '' === $day ) ? '' : trim( $day . ' ' . $time );
			if ( null !== $asap ) {
				$restaurant_time   = self::clean_restaurant_time( (string) $restaurant_time );
				$data->pickup_asap = ( $asap || '' === $restaurant_time ) ? 1 : 0;
				$data->pickup_time = $data->pickup_asap ? '' : $restaurant_time;
			}
		}

		/**
		 * Take the pickup the classic Place order form posts ( the day list and hour list WP EasyCart 6.0.7 prints ), so the order uses
		 * what the page shows even when the last save had not finished. A form without them ( a store's copy of an older template )
		 * leaves the session as it is.
		 *
		 * @return bool Whether it was taken.
		 */
		public static function take_posted() {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- read by process_submit_order(), which checked the form's nonce.
			if ( ! isset( $_POST['preorder_pickup_day'], $_POST['preorder_pickup_time'] ) ) {
				return false;
			}
			$day  = self::clean_day( sanitize_text_field( wp_unslash( $_POST['preorder_pickup_day'] ) ) );
			$time = self::clean_time( sanitize_text_field( wp_unslash( $_POST['preorder_pickup_time'] ) ) );
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( '' === $day ) {
				return false;
			}
			self::remember( $day, $time );
			return true;
		}

		/**
		 * What stops a cart's pickup: '' | preorder_pickup ( no day and hour, or one no longer offered ) | restaurant_closed.
		 *
		 * @param ec_cart $cart The cart.
		 * @return string A code of ec_cartpage::cart_error_notes().
		 */
		public static function error( $cart ) {
			$error = '';
			if ( is_object( $cart ) && method_exists( $cart, 'has_preorder_items' ) && $cart->has_preorder_items() ) {
				$choice = self::choice();
				if ( ! $choice || ! self::offered( $choice['day'], $choice['time'] ) ) {
					$error = 'preorder_pickup';
				}
			}
			if ( '' === $error && is_object( $cart ) && method_exists( $cart, 'has_restaurant_items' ) && $cart->has_restaurant_items() && ! $cart->is_restaurant_open() && ! self::ahead_choice_ok( $cart ) ) {
				$error = 'restaurant_closed';
			}
			/**
			 * What stops this cart's pickup ( '' none ).
			 *
			 * @since 6.0.7
			 * @param string  $error preorder_pickup | restaurant_closed | ''.
			 * @param ec_cart $cart  The cart.
			 */
			return (string) apply_filters( 'wp_easycart_pickup_error', $error, $cart );
		}

		/**
		 * What stops the session's cart's pickup ( error() ): the payment calls that never ask order_errors() ( PayPal's capture,
		 * Square's charge, Stripe's wallet ) ask before they take any money.
		 *
		 * @return string
		 */
		public static function session_error() {
			if ( ! isset( $GLOBALS['ec_cart_data'] ) || ! class_exists( 'ec_cart' ) ) {
				return '';
			}
			return self::error( new ec_cart( $GLOBALS['ec_cart_data']->ec_cart_id ) );
		}

		/**
		 * The preorder pickup an order keeps: "Y-m-d H:i:00", or null without a day and hour ( never Unix time 0, which read as
		 * December 31, 1969 ).
		 *
		 * @param ec_cart $cart The cart.
		 * @return string|null
		 */
		public static function order_date( $cart ) {
			if ( ! is_object( $cart ) || ! $cart->has_preorder_items() ) {
				return null;
			}
			$choice = self::choice();
			return ( $choice && '' !== $choice['time'] ) ? $choice['day'] . ' ' . $choice['time'] . ':00' : null;
		}

		/**
		 * The restaurant pickup an order keeps: today at the hour chosen, else ASAP ( now and the store's ASAP minutes ); null without
		 * restaurant items.
		 *
		 * @param ec_cart $cart The cart.
		 * @return string|null "Y-m-d H:i".
		 */
		public static function order_time( $cart ) {
			if ( ! is_object( $cart ) || ! $cart->has_restaurant_items() ) {
				return null;
			}
			$data = $GLOBALS['ec_cart_data']->cart_data;
			$now  = self::now();
			$time = ( empty( $data->pickup_asap ) && isset( $data->pickup_time ) ) ? self::clean_restaurant_time( (string) $data->pickup_time ) : '';
			if ( '' !== $time ) {
				return 5 === strlen( $time ) ? $now->format( 'Y-m-d' ) . ' ' . $time : $time;
			}
			/* 6.0.7 ( case study L37 ): an order taken while the restaurant is closed is ready as soon as it opens. */
			$opens = ( method_exists( $cart, 'is_restaurant_open' ) && ! $cart->is_restaurant_open() && self::order_ahead() ) ? self::restaurant_next_open() : null;
			$from  = $opens ? $opens : $now;
			return $from->modify( '+' . (int) get_option( 'ec_option_restaurant_pickup_asap_length' ) . ' minutes' )->format( 'Y-m-d H:i' );
		}

		/**
		 * Whether an order's ASAP flag: on unless a restaurant time was chosen.
		 *
		 * @return int
		 */
		public static function order_asap() {
			$data = $GLOBALS['ec_cart_data']->cart_data;
			return ( empty( $data->pickup_asap ) && isset( $data->pickup_time ) && '' !== self::clean_restaurant_time( (string) $data->pickup_time ) ) ? 0 : 1;
		}

		/**
		 * A stored pickup date or time as text, or '' when it is not one ( none, a zero date, or the 1969 / 1970 dates orders kept before
		 * 6.0.7 when no day was chosen ).
		 *
		 * @param string|null $value  The order's pickup_date or pickup_time.
		 * @param string      $format A date() format.
		 * @param string      $later  Moved by this ( ' +1 hour': the end of the pickup hour ).
		 * @return string
		 */
		public static function text( $value, $format, $later = '' ) {
			$value = is_string( $value ) ? trim( $value ) : '';
			if ( '' === $value || ! preg_match( '/^(\d{4})-\d{2}-\d{2}/', $value, $m ) || (int) $m[1] < 2000 ) {
				return '';
			}
			$timestamp = strtotime( $value . $later );
			return ( false === $timestamp ) ? '' : date( $format, $timestamp ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- a stored wall-clock time, formatted as the pickup notices always were.
		}

		/**
		 * An hour's words in the list ( "8:00 am - 9:00 am" in the store's time format, as the list always read ).
		 *
		 * @param string $time "HH:MM".
		 * @return string
		 */
		public static function hour_label( $time ) {
			$minutes = self::minutes( $time );
			$format  = (string) get_option( 'time_format' );
			$format  = ( '' === $format ) ? 'g:i a' : $format;
			return gmdate( $format, (int) $minutes * 60 ) . ' - ' . gmdate( $format, ( (int) $minutes + 60 ) * 60 );
		}

		/**
		 * A day's words in the list ( "Thursday, November 5, 2026" in the store's date format and language ).
		 *
		 * @param string $day "Y-m-d".
		 * @return string
		 */
		public static function day_label( $day ) {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $day, new DateTimeZone( 'UTC' ) );
			if ( ! $date ) {
				return $day;
			}
			$format = (string) get_option( 'date_format' );
			$format = ( '' === $format ) ? 'F j, Y' : $format;
			/**
			 * A pickup day's words in the day list.
			 *
			 * @since 6.0.7
			 * @param string $label The words.
			 * @param string $day   "Y-m-d".
			 */
			return (string) apply_filters( 'wp_easycart_pickup_day_label', date_i18n( 'l, ' . $format, $date->getTimestamp() ), $day );
		}

		/**
		 * The restaurant's scheduled pickup times for today ( "HH:MM" ): from now plus the ASAP minutes ( or the opening time, if later ),
		 * rounded up to the store's step, to the closing time. Before 6.0.7 the rounding wrapped to the start of the hour ( at 12:52 the
		 * list began 12:00 ) and the values were written "9:0".
		 *
		 * @param ec_cart $cart The cart.
		 * @return string[]
		 */
		public static function restaurant_times( $cart ) {
			$hours = $cart->get_restaurant_hours();
			if ( ! empty( $hours->closed ) ) {
				return array();
			}
			$step  = max( 1, (int) get_option( 'ec_option_restaurant_schedule_range' ) );
			$open  = (int) $hours->start_hour * 60 + (int) $hours->start_minute;
			$close = (int) $hours->end_hour * 60 + (int) $hours->end_minute;
			$now   = (int) $hours->now_hour * 60 + (int) $hours->now_minute;
			$first = (int) ( ceil( ( max( $open, $now ) + (int) get_option( 'ec_option_restaurant_pickup_asap_length' ) ) / $step ) * $step );
			$out   = array();
			for ( $minute = $first; $minute <= $close && $minute < 1440; $minute += $step ) {
				$out[] = sprintf( '%02d:%02d', intdiv( $minute, 60 ), $minute % 60 );
			}
			return $out;
		}

		/* ---- The restaurant while it is closed ( 6.0.7, the AI store makeover's Batch 3, case study L37: "The restaurant is currently
		   closed!" showed only in the cart, after items were added, with no word on when it opens and no way to order for then ) ---- */

		/**
		 * Whether the store takes restaurant orders while it is closed, for pickup when it next opens ( Settings › Checkout ).
		 *
		 * @return bool
		 */
		public static function order_ahead() {
			/**
			 * Whether restaurant orders are taken while the restaurant is closed.
			 *
			 * @since 6.0.7
			 * @param bool $on The setting.
			 */
			return (bool) apply_filters( 'wp_easycart_restaurant_order_ahead', (bool) get_option( 'ec_option_restaurant_order_ahead', 0 ) );
		}

		/**
		 * A restaurant pickup time as kept in the session: "HH:MM" today, "Y-m-d HH:MM" on the day the restaurant next opens, or ''.
		 *
		 * @param string $value Posted or saved.
		 * @return string
		 */
		public static function clean_restaurant_time( $value ) {
			$value = trim( (string) $value );
			if ( preg_match( '/^(\d{4}-\d{1,2}-\d{1,2})[ T](\d{1,2}:\d{2})$/', $value, $m ) ) {
				$day  = self::clean_day( $m[1] );
				$time = self::clean_time( $m[2] );
				return ( '' !== $day && '' !== $time ) ? $day . ' ' . $time : '';
			}
			return self::clean_time( $value );
		}

		/**
		 * A day's restaurant hours ( its holiday row, else its weekday's ), as ec_cart::get_restaurant_hours() reads them, or null when the
		 * restaurant is closed that day.
		 *
		 * @param DateTimeImmutable $day The day, in the store's time zone.
		 * @return array|null open, close ( minutes after midnight ).
		 */
		public static function restaurant_day( $day ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_schedule WHERE apply_to_restaurant = 1 AND is_holiday = 1 AND holiday_date = %s LIMIT 1', $day->format( 'Y-m-d' ) ) );
			if ( ! $row ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_schedule WHERE apply_to_restaurant = 1 AND is_holiday = 0 AND day_of_week = %s LIMIT 1', strtoupper( substr( $day->format( 'D' ), 0, 3 ) ) ) );
			}
			if ( ! $row || ! empty( $row->restaurant_closed ) ) {
				return null;
			}
			$open  = self::minutes( $row->restaurant_start );
			$close = self::minutes( $row->restaurant_end );
			if ( null === $open || null === $close || $close <= $open ) {
				return null;
			}
			return array(
				'open'  => $open,
				'close' => $close,
			);
		}

		/**
		 * Whether the restaurant is open now by its schedule ( today's holiday or weekday row ).
		 *
		 * @return bool
		 */
		public static function restaurant_open_now() {
			$now   = self::now();
			$hours = self::restaurant_day( $now );
			if ( ! $hours ) {
				return false;
			}
			$minute = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
			return $minute >= $hours['open'] && $minute < $hours['close'];
		}

		/**
		 * When the restaurant next opens, after now ( two weeks ahead at most ), or null when it is open now or no day opens.
		 *
		 * @return DateTimeImmutable|null
		 */
		public static function restaurant_next_open() {
			$now    = self::now();
			$minute = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
			for ( $i = 0; $i < 14; $i++ ) {
				$day   = $now->setTime( 0, 0 )->modify( '+' . $i . ' days' );
				$hours = self::restaurant_day( $day );
				if ( ! $hours ) {
					continue;
				}
				if ( 0 === $i ) {
					if ( $minute >= $hours['open'] && $minute < $hours['close'] ) {
						return null;
					}
					if ( $minute >= $hours['close'] ) {
						continue;
					}
				}
				return $day->setTime( intdiv( $hours['open'], 60 ), $hours['open'] % 60 );
			}
			return null;
		}

		/**
		 * When, in words: "today at 5:00 am", "tomorrow at 5:00 am", "Tuesday at 5:00 am", or a date a week or more ahead.
		 *
		 * @param DateTimeImmutable $at The moment.
		 * @return string
		 */
		public static function when_text( $at ) {
			$format = (string) get_option( 'time_format' );
			$time   = wp_date( '' !== $format ? $format : 'g:i a', $at->getTimestamp() );
			$days   = (int) self::now()->setTime( 0, 0 )->diff( $at->setTime( 0, 0 ) )->format( '%r%a' );
			if ( 0 === $days ) {
				return str_replace( '[time]', $time, self::words( 'restaurant_when_today', 'today at [time]' ) );
			}
			if ( 1 === $days ) {
				return str_replace( '[time]', $time, self::words( 'restaurant_when_tomorrow', 'tomorrow at [time]' ) );
			}
			$day = $days < 7 ? wp_date( 'l', $at->getTimestamp() ) : wp_date( 'l, ' . (string) get_option( 'date_format', 'F j' ), $at->getTimestamp() );
			return str_replace( array( '[day]', '[time]' ), array( $day, $time ), self::words( 'restaurant_when_day', '[day] at [time]' ) );
		}

		/**
		 * The words when_text() builds from, for the page script ( wp_easycart_store_hours::calendar() ).
		 *
		 * @since 6.0.7
		 * @return array today, tomorrow, day.
		 */
		public static function when_words() {
			return array(
				'today'    => self::words( 'restaurant_when_today', 'today at [time]' ),
				'tomorrow' => self::words( 'restaurant_when_tomorrow', 'tomorrow at [time]' ),
				'day'      => self::words( 'restaurant_when_day', '[day] at [time]' ),
			);
		}

		/**
		 * A restaurant notice's data for the page script: the restaurant's next weeks and its words ( 6.0.7: a notice a page cache kept
		 * said "closed" while the café was open, or nothing while it was closed ).
		 *
		 * @since 6.0.7
		 * @param string $mode store ( the store page's line ) | product ( above a restaurant item's Add to cart ).
		 * @return string The data-wpec-restaurant attribute, escaped.
		 */
		private static function notice_data( $mode ) {
			if ( ! class_exists( 'wp_easycart_store_hours' ) || ! method_exists( 'wp_easycart_store_hours', 'calendar' ) ) {
				return '';
			}
			$data         = wp_easycart_store_hours::calendar( 'restaurant' );
			$data['mode'] = $mode;
			$data['t']    = array_merge(
				self::when_words(),
				array(
					'closed_opens' => self::words( 'restaurant_closed_opens', 'We’re closed right now. Ordering opens [when].' ),
					'opens'        => self::words( 'restaurant_opens', 'Ordering opens [when]' ),
					'ahead'        => self::order_ahead() ? self::words( 'restaurant_order_ahead', 'You can order now and pick it up when we open.' ) : '',
				)
			);
			wp_easycart_store_hours::enqueue();
			return ' data-wpec-restaurant="' . esc_attr( wp_json_encode( $data ) ) . '"';
		}

		/**
		 * A storefront phrase ( language section cart_payment_information ) as plain words, else its English.
		 *
		 * @param string $key      Key.
		 * @param string $fallback English.
		 * @return string
		 */
		private static function words( $key, $fallback ) {
			$text = function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->get_text( 'cart_payment_information', $key ) : '';
			return ( is_string( $text ) && '' !== $text ) ? html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) : $fallback;
		}

		/**
		 * A sentence with [when] filled in, as HTML.
		 *
		 * @param string            $key      Key.
		 * @param string            $fallback English.
		 * @param DateTimeImmutable $at       When.
		 * @return string
		 */
		private static function when_html( $key, $fallback, $at ) {
			return esc_html( str_replace( '[when]', self::when_text( $at ), self::words( $key, $fallback ) ) );
		}

		/**
		 * "Ordering opens Tuesday at 5:00 am" while the restaurant is closed, else ''.
		 *
		 * @return string HTML.
		 */
		public static function opens_text() {
			$at = self::restaurant_next_open();
			return $at ? self::when_html( 'restaurant_opens', 'Ordering opens [when]', $at ) : '';
		}

		/**
		 * The notice while the restaurant is closed: when it opens ( and, with ordering ahead, that the order can be placed now ), else
		 * the store's older "The restaurant is currently closed!".
		 *
		 * @return string HTML.
		 */
		public static function closed_text() {
			$at = self::restaurant_next_open();
			if ( ! $at ) {
				return function_exists( 'wp_easycart_language' ) ? (string) wp_easycart_language()->get_text( 'cart_payment_information', 'restaurant_closed' ) : '';
			}
			$text = self::when_html( 'restaurant_closed_opens', 'We’re closed right now. Ordering opens [when].', $at );
			if ( self::order_ahead() ) {
				$text .= ' ' . esc_html( self::words( 'restaurant_order_ahead', 'You can order now and pick it up when we open.' ) );
			}
			return $text;
		}

		/**
		 * The pickup times on the day the restaurant next opens ( "Y-m-d HH:MM" ), from its opening and the ASAP minutes, rounded up to
		 * the store's step, to its closing; none while it is open or when no day opens.
		 *
		 * @return array day, times.
		 */
		public static function ahead_times() {
			$at  = self::restaurant_next_open();
			$out = array(
				'day'   => '',
				'times' => array(),
			);
			if ( ! $at ) {
				return $out;
			}
			$hours      = self::restaurant_day( $at );
			$step       = max( 1, (int) get_option( 'ec_option_restaurant_schedule_range' ) );
			$first      = (int) ( ceil( ( $hours['open'] + (int) get_option( 'ec_option_restaurant_pickup_asap_length' ) ) / $step ) * $step );
			$out['day'] = $at->format( 'Y-m-d' );
			for ( $minute = $first; $minute <= $hours['close'] && $minute < 1440; $minute += $step ) {
				$out['times'][] = $out['day'] . ' ' . sprintf( '%02d:%02d', intdiv( $minute, 60 ), $minute % 60 );
			}
			return $out;
		}

		/**
		 * Whether a closed restaurant can take this cart's order now: ordering ahead is on, it opens again within two weeks, and the
		 * pickup chosen is "as soon as we open" or one of that day's times.
		 *
		 * @param ec_cart $cart The cart.
		 * @return bool
		 */
		public static function ahead_choice_ok( $cart ) {
			if ( ! self::order_ahead() || ! self::restaurant_next_open() ) {
				return false;
			}
			$data = $GLOBALS['ec_cart_data']->cart_data;
			if ( ! empty( $data->pickup_asap ) || ! isset( $data->pickup_time ) || '' === (string) $data->pickup_time ) {
				return true;
			}
			$ahead = self::ahead_times();
			return in_array( self::clean_restaurant_time( (string) $data->pickup_time ), $ahead['times'], true );
		}

		/**
		 * Whether checkout takes restaurant orders now: open, or closed with ordering ahead.
		 *
		 * @param ec_cart $cart The cart.
		 * @return bool
		 */
		public static function takes_restaurant_orders( $cart ) {
			return $cart->is_restaurant_open() || ( self::order_ahead() && null !== self::restaurant_next_open() );
		}

		/**
		 * The payment step's restaurant pickup while it is closed ( both checkouts ): when it opens, and with ordering ahead "As soon as we
		 * open ( Tuesday at 5:00 am )" and that day's times. The ids are the ones ec-store.js saves.
		 */
		public static function print_restaurant_closed() {
			echo '<div class="ec_cart_pickup_closed">' . wp_kses_post( self::closed_text() ) . '</div>';
			$at = self::order_ahead() ? self::restaurant_next_open() : null;
			if ( ! $at ) {
				return;
			}
			$data   = $GLOBALS['ec_cart_data']->cart_data;
			$chosen = isset( $data->pickup_time ) ? self::clean_restaurant_time( (string) $data->pickup_time ) : '';
			$ahead  = self::ahead_times();
			$asap   = ! empty( $data->pickup_asap ) || '' === $chosen || ! in_array( $chosen, $ahead['times'], true );
			$format = (string) get_option( 'time_format' );
			echo '<ul class="ec_cart_pickup_ahead">';
			echo '<li><input type="radio" value="ASAP" name="restaurant_pickup_time" id="restaurant_pickup_time_asap"' . ( $asap ? ' checked="checked"' : '' ) . ' /> <label for="restaurant_pickup_time_asap">' . self::when_html( 'restaurant_pickup_opening', 'As soon as we open ( [when] )', $at ) . '</label></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- when_html() escapes.
			if ( get_option( 'ec_option_restaurant_allow_scheduling' ) && $ahead['times'] ) {
				echo '<li><input type="radio" value="schedule" name="restaurant_pickup_time" id="restaurant_pickup_time_schedule"' . ( $asap ? '' : ' checked="checked"' ) . ' /> ';
				echo '<label for="restaurant_pickup_time_schedule">' . wp_kses_post( wp_easycart_language()->get_text( 'cart_onepage', 'pickup_schedule' ) ) . '</label>';
				echo '<select name="restaurant_pickup_time" id="restaurant_pickup_time" aria-label="' . esc_attr( wp_strip_all_tags( wp_easycart_language()->get_text( 'cart_payment_information', 'restaurant_time' ) ) ) . '">';
				foreach ( $ahead['times'] as $value ) {
					echo '<option value="' . esc_attr( $value ) . '"' . selected( $value, $chosen, false ) . '>' . esc_html( gmdate( '' !== $format ? $format : 'g:i a', (int) self::minutes( substr( $value, 11 ) ) * 60 ) ) . '</option>';
				}
				echo '</select></li>';
			}
			echo '</ul>';
		}

		/**
		 * "Ordering opens Tuesday at 5:00 am" above a restaurant item's Add to cart while it is closed ( action
		 * wp_easycart_product_details_pre_add_to_cart ).
		 *
		 * @param int $product_id Product.
		 */
		public static function product_notice( $product_id ) {
			global $wpdb;
			if ( ! (int) $wpdb->get_var( $wpdb->prepare( 'SELECT is_restaurant_type FROM ec_product WHERE product_id = %d', (int) $product_id ) ) ) {
				return;
			}
			$text = self::opens_text();
			if ( '' !== $text && self::order_ahead() ) {
				$text .= ' ' . esc_html( self::words( 'restaurant_order_ahead', 'You can order now and pick it up when we open.' ) );
			}
			/* 6.0.7: printed while open too ( hidden ), so the page script shows it when a cached page outlives the opening hours. */
			echo '<div class="ec_details_restaurant_closed" role="status"' . self::notice_data( 'product' ) . ( '' === $text ? ' hidden' : '' ) . '>' . wp_kses_post( $text ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- notice_data() escapes the attribute.
		}

		/**
		 * The store page's line while a store selling restaurant items is closed ( once, above the products ).
		 */
		public static function print_store_notice() {
			global $wpdb;
			if ( ! (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE is_restaurant_type = 1 AND activate_in_store = 1' ) ) {
				return;
			}
			/* 6.0.7: printed while open too ( hidden ), so the page script shows it when a cached page outlives the opening hours. */
			$closed = (bool) self::restaurant_next_open();
			echo '<div class="ec_product_page_restaurant_closed" role="status"' . self::notice_data( 'store' ) . ( $closed ? '' : ' hidden' ) . '>' . ( $closed ? wp_kses_post( self::closed_text() ) : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- notice_data() escapes the attribute.
		}

		/**
		 * The preorder day and hour fields of the payment step ( both checkouts ): a list of the days offered, which the page turns into
		 * the store's calendar when jQuery UI's datepicker is loaded, and the hours of the day chosen. With no day offered, a note says so
		 * ( and the order cannot be placed until one is ).
		 */
		public static function print_preorder_fields() {
			$days   = self::preorder_days();
			$choice = self::choice();
			$day    = ( $choice && isset( $days[ $choice['day'] ] ) ) ? $choice['day'] : '';
			$time   = ( '' !== $day && in_array( $choice['time'], $days[ $day ], true ) ) ? $choice['time'] : '';
			$lang   = wp_easycart_language();
			self::print_nonce();
			if ( ! $days ) {
				?>
			<div class="ec_cart_pickup_closed ec_cart_pickup_none"><?php echo wp_kses_post( $lang->get_text( 'cart_payment_information', 'preorder_no_dates' ) ); ?></div>
				<?php
				return;
			}
			$labels = array();
			for ( $hour = 0; $hour < 24; $hour++ ) {
				$labels[ sprintf( '%02d:00', $hour ) ] = self::hour_label( sprintf( '%02d:00', $hour ) );
			}
			foreach ( $days as $hours ) {
				foreach ( $hours as $hour ) {
					if ( ! isset( $labels[ $hour ] ) ) {
						$labels[ $hour ] = self::hour_label( $hour );
					}
				}
			}
			$data = array(
				'days'   => $days,
				'labels' => $labels,
				'format' => (string) apply_filters( 'wp_easycart_pickup_date_jquery_format', 'MM d, yy' ),
			);
			?>
			<select name="preorder_pickup_day" id="preorder_pickup_day" class="ec_cart_pickup_day" aria-label="<?php echo esc_attr( wp_strip_all_tags( $lang->get_text( 'cart_payment_information', 'preorder_date' ) ) ); ?>" aria-describedby="ec_preorder_pickup_error">
				<option value=""><?php echo esc_html( wp_strip_all_tags( $lang->get_text( 'cart_payment_information', 'preorder_pickup_date_label' ) ) ); ?></option>
				<?php foreach ( array_keys( $days ) as $option ) { ?>
				<option value="<?php echo esc_attr( $option ); ?>"<?php selected( $option, $day ); ?>><?php echo esc_html( self::day_label( $option ) ); ?></option>
				<?php } ?>
			</select>
			<input type="text" id="preorder_pickup_date" class="ec_cart_pickup_calendar" autocomplete="off" readonly="readonly" style="display:none;" placeholder="<?php echo esc_attr( wp_strip_all_tags( $lang->get_text( 'cart_payment_information', 'preorder_pickup_date_label' ) ) ); ?>" aria-label="<?php echo esc_attr( wp_strip_all_tags( $lang->get_text( 'cart_payment_information', 'preorder_date' ) ) ); ?>" aria-describedby="ec_preorder_pickup_error" />
			<select name="preorder_pickup_time" id="preorder_pickup_time" class="ec_cart_pickup_hour" aria-label="<?php echo esc_attr( wp_strip_all_tags( $lang->get_text( 'cart_payment_information', 'preorder_pickup_time_label' ) ) ); ?>" aria-describedby="ec_preorder_pickup_error">
				<option value=""><?php echo esc_html( wp_strip_all_tags( $lang->get_text( 'cart_payment_information', 'preorder_pickup_time_label' ) ) ); ?></option>
				<?php if ( '' !== $day ) { ?>
					<?php foreach ( $days[ $day ] as $option ) { ?>
				<option value="<?php echo esc_attr( $option ); ?>"<?php selected( $option, $time ); ?>><?php echo esc_html( $labels[ $option ] ); ?></option>
					<?php } ?>
				<?php } ?>
			</select>
			<script>
			( function() {
				/* 6.0.7: the days and hours the store offers, worked out by the store in its own time zone ( wp_easycart_pickup ). */
				var data = <?php echo wp_json_encode( $data ); ?>;
				var day = document.getElementById( 'preorder_pickup_day' );
				var time = document.getElementById( 'preorder_pickup_time' );
				var view = document.getElementById( 'preorder_pickup_date' );
				if ( ! day || ! time || ! window.jQuery ) {
					return;
				}
				var fill = function() {
					var hours = data.days[ day.value ] || [];
					var keep = time.value;
					while ( time.options.length > 1 ) {
						time.remove( 1 );
					}
					for ( var i = 0; i < hours.length; i++ ) {
						time.add( new Option( data.labels[ hours[ i ] ] || hours[ i ], hours[ i ] ) );
					}
					time.value = ( -1 !== hours.indexOf( keep ) ) ? keep : '';
				};
				jQuery( day ).on( 'change', fill );
				var keys = Object.keys( data.days );
				if ( ! view || ! keys.length || ! jQuery.fn.datepicker || ! jQuery.datepicker ) {
					return; /* the day list stays: the store skips the datepicker script, or a theme took it away */
				}
				var toDate = function( iso ) {
					var p = String( iso ).split( '-' );
					return new Date( Number( p[0] ), Number( p[1] ) - 1, Number( p[2] ) );
				};
				var toIso = function( date ) {
					return jQuery.datepicker.formatDate( 'yy-mm-dd', date );
				};
				try {
					jQuery( view ).datepicker( {
						dateFormat: data.format,
						minDate: toDate( keys[0] ),
						maxDate: toDate( keys[ keys.length - 1 ] ),
						defaultDate: toDate( day.value || keys[0] ),
						beforeShowDay: function( date ) {
							return [ Object.prototype.hasOwnProperty.call( data.days, toIso( date ) ), '' ];
						},
						onSelect: function() {
							var picked = jQuery( view ).datepicker( 'getDate' );
							day.value = picked ? toIso( picked ) : '';
							jQuery( day ).trigger( 'change' );
						}
					} );
					if ( day.value ) {
						jQuery( view ).datepicker( 'setDate', toDate( day.value ) );
					}
					jQuery( view ).show();
					jQuery( day ).hide();
					var label = document.querySelector( 'label[for="preorder_pickup_day"]' );
					if ( label ) {
						label.setAttribute( 'for', 'preorder_pickup_date' );
					}
				} catch ( e ) {
					jQuery( view ).hide();
					jQuery( day ).show();
				}
			} )();
			</script>
			<?php
		}
	}

	add_action( 'wp_easycart_product_details_pre_add_to_cart', array( 'wp_easycart_pickup', 'product_notice' ) );

endif;
