<?php
/**
 * Store hours on any page ( 6.0.7, Batch 7 of the AI store makeover plan: the café's Monday hours changed and had to be typed again by
 * hand on Home, Visit us and the FAQ ).
 *
 * [ec_store_hours] draws the store schedule's hours ( ec_schedule, Settings › Schedule & Locations ) so a page follows every change:
 * card="restaurant | retail | preorder" ( default: the card the weekly rows use, the restaurant's first ), show="week | today"
 * ( default week ), title="…". The week lists every day in the site's start_of_week order with its times or Closed, the holidays of
 * the next 30 days, and a line saying "Open now · until 6:00 pm" or "Opens Tuesday at 5:00 am"; today is that line alone. The pages
 * an AI assistant drafts use it ( create-site-pages, contact.hours "store" ). The hours themselves are edited on the schedule screen.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_store_hours' ) ) :

	/**
	 * The store hours shortcode.
	 */
	class wp_easycart_store_hours {

		/** The cards and the columns each reads: open, close, closed. */
		const CARDS = array(
			'restaurant' => array( 'restaurant_start', 'restaurant_end', 'restaurant_closed', 'apply_to_restaurant' ),
			'retail'     => array( 'retail_start', 'retail_end', 'retail_closed', 'apply_to_retail' ),
			'preorder'   => array( 'preorder_open_time', 'preorder_close_time', 'preorder_closed', 'apply_to_preorder' ),
		);

		/** The weekday codes the schedule keeps. */
		const DAYS = array( 'SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT' );

		/**
		 * Hook in ( from inc/ec_config.php ).
		 */
		public static function init() {
			add_shortcode( 'ec_store_hours', array( __CLASS__, 'shortcode' ) );
		}

		/**
		 * Now, in the store's time zone.
		 *
		 * @return DateTimeImmutable
		 */
		public static function now() {
			return new DateTimeImmutable( 'now', wp_timezone() );
		}

		/**
		 * Minutes after midnight for "17:30", "5:30 pm" or "5pm", else null.
		 *
		 * @param string $value Time.
		 * @return int|null
		 */
		public static function minutes( $value ) {
			$value = strtolower( trim( (string) $value ) );
			if ( ! preg_match( '/^(\d{1,2})(?::(\d{2}))?(?::\d{2})?\s*(am|pm)?$/', $value, $m ) ) {
				return null;
			}
			$hour = (int) $m[1];
			$min  = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
			if ( ! empty( $m[3] ) ) {
				$hour = ( 12 === $hour ? 0 : $hour ) + ( 'pm' === $m[3] ? 12 : 0 );
			}
			return ( $hour <= 24 && $min < 60 ) ? $hour * 60 + $min : null;
		}

		/**
		 * The card the schedule uses: the one asked for, else the restaurant's, the retail, the preorder ( the first with a weekly row ).
		 *
		 * @param string $card Asked for.
		 * @return string
		 */
		public static function card( $card = '' ) {
			global $wpdb;
			$card = sanitize_key( (string) $card );
			if ( isset( self::CARDS[ $card ] ) ) {
				return $card;
			}
			foreach ( self::CARDS as $key => $columns ) {
				if ( $wpdb->get_var( 'SELECT schedule_id FROM ec_schedule WHERE is_holiday = 0 AND ' . $columns[3] . ' = 1 LIMIT 1' ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a column from CARDS.
					return $key;
				}
			}
			return 'retail';
		}

		/**
		 * One day's hours for a card: its holiday row, else its weekday's.
		 *
		 * @param string            $card A CARDS key.
		 * @param DateTimeImmutable $day  The day.
		 * @return array|null open, close ( minutes ), holiday ( its label ) ; null = closed or no hours.
		 */
		public static function day( $card, $day ) {
			global $wpdb;
			$columns = self::CARDS[ $card ];
			$holiday = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_schedule WHERE is_holiday = 1 AND holiday_date = %s AND ' . $columns[3] . ' = 1 LIMIT 1', $day->format( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a column from CARDS.
			$row     = $holiday ? $holiday : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_schedule WHERE is_holiday = 0 AND day_of_week = %s AND ' . $columns[3] . ' = 1 LIMIT 1', self::DAYS[ (int) $day->format( 'w' ) ] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a column from CARDS.
			if ( ! $row || ! empty( $row->{$columns[2]} ) ) {
				return null;
			}
			$open  = self::minutes( $row->{$columns[0]} );
			$close = self::minutes( $row->{$columns[1]} );
			if ( null === $open || null === $close || $close <= $open ) {
				return null;
			}
			return array(
				'open'    => $open,
				'close'   => $close,
				'holiday' => $holiday ? (string) $holiday->schedule_label : null,
			);
		}

		/**
		 * A schedule row's hours for a card ( open, close in minutes ), or null when that row is closed or has no hours.
		 *
		 * @param object|null $row     ec_schedule row.
		 * @param array       $columns CARDS entry.
		 * @return array|null
		 */
		private static function row_hours( $row, $columns ) {
			if ( ! $row || ! empty( $row->{$columns[2]} ) ) {
				return null;
			}
			$open  = self::minutes( $row->{$columns[0]} );
			$close = self::minutes( $row->{$columns[1]} );
			return ( null !== $open && null !== $close && $close > $open ) ? array(
				'open'  => $open,
				'close' => $close,
			) : null;
		}

		/**
		 * The next weeks of a card's hours, for the page script that keeps "Open now", today's row and the holidays right on a cached
		 * page ( 6.0.7: a page cache kept the line of the moment the page was cached, so a café read "Open now" after closing ). Two
		 * queries; each day as day() reads it ( its holiday row, else its weekday's ).
		 *
		 * @since 6.0.7
		 * @param string $card  A CARDS key.
		 * @param int    $count Days from today.
		 * @return array tz, off ( minutes from UTC now: for a browser that can't read the zone ), days ( d Y-m-d, w 0 = Sunday, o / c
		 *               minutes or null, ot / ct the times as the site writes them, n the weekday's name, l the weekday and date ).
		 */
		public static function calendar( $card, $count = 21 ) {
			global $wpdb;
			$card    = isset( self::CARDS[ $card ] ) ? $card : 'restaurant';
			$columns = self::CARDS[ $card ];
			$today   = self::now()->setTime( 0, 0 );
			$last    = $today->modify( '+' . max( 1, (int) $count - 1 ) . ' days' );
			$weekly  = array();
			foreach ( (array) $wpdb->get_results( 'SELECT * FROM ec_schedule WHERE is_holiday = 0 AND ' . $columns[3] . ' = 1 ORDER BY schedule_id ASC' ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a column from CARDS.
				$code = strtoupper( (string) $row->day_of_week );
				if ( ! isset( $weekly[ $code ] ) ) {
					$weekly[ $code ] = $row;
				}
			}
			$holidays = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_schedule WHERE is_holiday = 1 AND ' . $columns[3] . ' = 1 AND holiday_date >= %s AND holiday_date <= %s ORDER BY schedule_id ASC', $today->format( 'Y-m-d' ), $last->format( 'Y-m-d' ) ) ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a column from CARDS.
				$date = substr( (string) $row->holiday_date, 0, 10 );
				if ( ! isset( $holidays[ $date ] ) ) {
					$holidays[ $date ] = $row;
				}
			}
			$format = (string) get_option( 'date_format', 'F j' );
			$days   = array();
			for ( $i = 0; $i < (int) $count; $i++ ) {
				$day   = $today->modify( '+' . $i . ' days' );
				$date  = $day->format( 'Y-m-d' );
				$code  = self::DAYS[ (int) $day->format( 'w' ) ];
				$hours = self::row_hours( isset( $holidays[ $date ] ) ? $holidays[ $date ] : ( isset( $weekly[ $code ] ) ? $weekly[ $code ] : null ), $columns );
				$days[] = array(
					'd'  => $date,
					'w'  => (int) $day->format( 'w' ),
					'o'  => $hours ? $hours['open'] : null,
					'c'  => $hours ? $hours['close'] : null,
					'ot' => $hours ? self::clock( $hours['open'] ) : '',
					'ct' => $hours ? self::clock( $hours['close'] ) : '',
					'n'  => wp_date( 'l', $day->getTimestamp() ),
					'l'  => wp_date( 'l, ' . $format, $day->getTimestamp() ),
				);
			}
			return array(
				'tz'   => function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : 'UTC',
				'off'  => (int) round( wp_timezone()->getOffset( new DateTime( 'now', new DateTimeZone( 'UTC' ) ) ) / 60 ),
				'days' => $days,
			);
		}

		/**
		 * The words for "today at 5:00 am", "tomorrow at …", "Tuesday at …" ( the restaurant notices' own, wp_easycart_pickup::when_text() ).
		 *
		 * @since 6.0.7
		 * @return array today, tomorrow, day.
		 */
		public static function when_words() {
			if ( class_exists( 'wp_easycart_pickup' ) && method_exists( 'wp_easycart_pickup', 'when_words' ) ) {
				return wp_easycart_pickup::when_words();
			}
			return array(
				'today'    => 'today at [time]',
				'tomorrow' => 'tomorrow at [time]',
				'day'      => '[day] at [time]',
			);
		}

		/**
		 * Load the page script ( once, in the footer ).
		 *
		 * @since 6.0.7
		 */
		public static function enqueue() {
			if ( ! wp_script_is( 'wpeasycart_store_hours_js', 'enqueued' ) ) {
				wp_enqueue_script( 'wpeasycart_store_hours_js', plugins_url( 'wp-easycart/design/theme/base-responsive-v3/ec-store-hours.js', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION, true );
			}
		}

		/**
		 * A time of day as the site writes times.
		 *
		 * @param int $minutes Minutes after midnight.
		 * @return string
		 */
		public static function clock( $minutes ) {
			$format = (string) get_option( 'time_format' );
			$at     = self::now()->setTime( intdiv( (int) $minutes, 60 ) % 24, (int) $minutes % 60 );
			return wp_date( '' !== $format ? $format : 'g:i a', $at->getTimestamp() );
		}

		/**
		 * Whether a card is open now, and until when or when it next opens.
		 *
		 * @param string $card A CARDS key.
		 * @return array open ( bool ), until ( minutes ) or next ( DateTimeImmutable|null ).
		 */
		public static function status( $card ) {
			$now    = self::now();
			$minute = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
			for ( $i = 0; $i < 14; $i++ ) {
				$day   = $now->setTime( 0, 0 )->modify( '+' . $i . ' days' );
				$hours = self::day( $card, $day );
				if ( ! $hours || ( 0 === $i && $minute >= $hours['close'] ) ) {
					continue;
				}
				if ( 0 === $i && $minute >= $hours['open'] ) {
					return array(
						'open'  => true,
						'until' => $hours['close'],
					);
				}
				return array(
					'open' => false,
					'next' => $day->setTime( intdiv( $hours['open'], 60 ), $hours['open'] % 60 ),
				);
			}
			return array(
				'open' => false,
				'next' => null,
			);
		}

		/**
		 * The status line in words.
		 *
		 * @param string $card A CARDS key.
		 * @return string Plain text.
		 */
		public static function status_text( $card ) {
			$status = self::status( $card );
			if ( $status['open'] ) {
				/* translators: %s: closing time */
				return sprintf( __( 'Open now · until %s', 'wp-easycart' ), self::clock( $status['until'] ) );
			}
			if ( ! $status['next'] ) {
				return __( 'Closed', 'wp-easycart' );
			}
			$when = class_exists( 'wp_easycart_pickup' ) && method_exists( 'wp_easycart_pickup', 'when_text' ) ? wp_easycart_pickup::when_text( $status['next'] ) : wp_date( 'l g:i a', $status['next']->getTimestamp() );
			/* translators: %s: when, such as "Tuesday at 5:00 am" */
			return sprintf( __( 'Closed now · opens %s', 'wp-easycart' ), $when );
		}

		/**
		 * The week, in the site's start_of_week order: day name => hours text.
		 *
		 * @param string $card A CARDS key.
		 * @return array list of array( day, hours ).
		 */
		public static function week( $card ) {
			$start = (int) get_option( 'start_of_week', 0 );
			$today = self::now()->setTime( 0, 0 );
			$out   = array();
			for ( $i = 0; $i < 7; $i++ ) {
				$w     = ( $start + $i ) % 7;
				$shift = ( $w - (int) $today->format( 'w' ) + 7 ) % 7;
				$day   = $today->modify( '+' . $shift . ' days' );
				$hours = self::weekday( $card, $w );
				$out[] = array(
					'day'   => wp_date( 'l', $day->getTimestamp() ),
					'hours' => $hours ? self::clock( $hours['open'] ) . ' – ' . self::clock( $hours['close'] ) : __( 'Closed', 'wp-easycart' ),
					'today' => 0 === $shift,
					'w'     => $w,
				);
			}
			return $out;
		}

		/**
		 * A weekday's hours, holidays aside.
		 *
		 * @param string $card A CARDS key.
		 * @param int    $w    0 = Sunday.
		 * @return array|null
		 */
		private static function weekday( $card, $w ) {
			global $wpdb;
			$columns = self::CARDS[ $card ];
			$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_schedule WHERE is_holiday = 0 AND day_of_week = %s AND ' . $columns[3] . ' = 1 LIMIT 1', self::DAYS[ $w ] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a column from CARDS.
			if ( ! $row || ! empty( $row->{$columns[2]} ) ) {
				return null;
			}
			$open  = self::minutes( $row->{$columns[0]} );
			$close = self::minutes( $row->{$columns[1]} );
			return ( null !== $open && null !== $close && $close > $open ) ? array(
				'open'  => $open,
				'close' => $close,
			) : null;
		}

		/**
		 * The holidays of the next 30 days: list of array( date, label, hours ).
		 *
		 * @param string $card A CARDS key.
		 * @return array
		 */
		public static function holidays( $card ) {
			global $wpdb;
			$columns = self::CARDS[ $card ];
			$today   = self::now();
			$rows    = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_schedule WHERE is_holiday = 1 AND ' . $columns[3] . ' = 1 AND holiday_date >= %s AND holiday_date <= %s ORDER BY holiday_date ASC LIMIT 10', $today->format( 'Y-m-d' ), $today->modify( '+30 days' )->format( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a column from CARDS.
			$out     = array();
			foreach ( $rows as $row ) {
				$day   = new DateTimeImmutable( (string) $row->holiday_date, wp_timezone() );
				$hours = self::day( $card, $day );
				$out[] = array(
					'iso'   => $day->format( 'Y-m-d' ),
					'date'  => wp_date( (string) get_option( 'date_format', 'F j' ), $day->getTimestamp() ),
					'label' => (string) $row->schedule_label,
					'hours' => $hours ? self::clock( $hours['open'] ) . ' – ' . self::clock( $hours['close'] ) : __( 'Closed', 'wp-easycart' ),
				);
			}
			return $out;
		}

		/**
		 * [ec_store_hours card="" show="week|today" title=""].
		 *
		 * @param array $atts Attributes.
		 * @return string HTML.
		 */
		public static function shortcode( $atts ) {
			$atts = shortcode_atts(
				array(
					'card'  => '',
					'show'  => 'week',
					'title' => '',
				),
				(array) $atts,
				'ec_store_hours'
			);
			$card = self::card( $atts['card'] );
			/* 6.0.7: the next weeks' hours and the words, so ec-store-hours.js puts the line, today and the holidays right again on a
			   page a cache kept ( the server's own answer stays for a page drawn now and for a browser without scripts ). */
			$data = self::calendar( $card );
			$data['t'] = array_merge(
				self::when_words(),
				array(
					/* translators: %s: closing time */
					'open'   => __( 'Open now · until %s', 'wp-easycart' ),
					/* translators: %s: when, such as "Tuesday at 5:00 am" */
					'next'   => __( 'Closed now · opens %s', 'wp-easycart' ),
					'closed' => __( 'Closed', 'wp-easycart' ),
				)
			);
			self::enqueue();
			$html = '<div class="wpec-store-hours wpec-store-hours--' . esc_attr( $card ) . '" data-wpec-hours="' . esc_attr( wp_json_encode( $data ) ) . '">';
			if ( '' !== trim( (string) $atts['title'] ) ) {
				$html .= '<p class="wpec-store-hours__title"><strong>' . esc_html( $atts['title'] ) . '</strong></p>';
			}
			$html .= '<p class="wpec-store-hours__now">' . esc_html( self::status_text( $card ) ) . '</p>';
			if ( 'today' !== $atts['show'] ) {
				$html .= '<dl class="wpec-store-hours__week">';
				foreach ( self::week( $card ) as $row ) {
					$html .= '<div class="wpec-store-hours__day' . ( $row['today'] ? ' is-today' : '' ) . '" data-w="' . (int) $row['w'] . '"' . ( $row['today'] ? ' aria-current="date"' : '' ) . '><dt>' . esc_html( $row['day'] ) . '</dt><dd>' . esc_html( $row['hours'] ) . '</dd></div>';
				}
				$html .= '</dl>';
				$holidays = self::holidays( $card );
				if ( $holidays ) {
					$html .= '<ul class="wpec-store-hours__holidays">';
					foreach ( $holidays as $row ) {
						$html .= '<li data-date="' . esc_attr( $row['iso'] ) . '">' . esc_html( $row['date'] . ( '' !== $row['label'] ? ' ( ' . $row['label'] . ' )' : '' ) . ': ' . $row['hours'] ) . '</li>';
					}
					$html .= '</ul>';
				}
			}
			$html .= '</div>';
			if ( ! has_action( 'wp_footer', array( __CLASS__, 'print_style' ) ) ) {
				add_action( 'wp_footer', array( __CLASS__, 'print_style' ) );
			}
			/**
			 * The store hours as [ec_store_hours] draws them.
			 *
			 * @since 6.0.7
			 * @param string $html HTML.
			 * @param string $card The card.
			 * @param array  $atts Attributes.
			 */
			return (string) apply_filters( 'wp_easycart_store_hours_html', $html, $card, $atts );
		}

		/**
		 * The few lines of CSS the hours need ( printed once, where the shortcode was used ).
		 */
		public static function print_style() {
			echo '<style id="wpec-store-hours-css">.wpec-store-hours__week{display:grid;grid-template-columns:auto 1fr;gap:.25em 1.5em;margin:0}.wpec-store-hours__day{display:contents}.wpec-store-hours__day dt,.wpec-store-hours__day dd{margin:0}.wpec-store-hours__day.is-today{font-weight:600}.wpec-store-hours__holidays{margin:.75em 0 0;padding-left:1.2em}.wpec-store-hours [hidden]{display:none}</style>';
		}
	}

endif;
