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
 * 6.0.8 ( the restaurant orders plan's 0a ): this class is the one reader of the schedule's hours. Checkout's restaurant hours
 * ( ec_cart::get_restaurant_hours(), wp_easycart_pickup ), the preorder rows and this shortcode each read the schedule their own way
 * before: the restaurant any row for the day ( no location, no order ), the shortcode the first by id, preorder pickups the last, and
 * each parsed times and closed in its own way. Now pool() picks the rows ( a location's own, else the store's ), day() a day's hours
 * ( past midnight too ), covering() the hours open at a moment, and every reader asks them.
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
		 * The cards where the newest of two rows for one day wins ( the oldest wins elsewhere ): each card keeps the row checkout has
		 * always read for it ( preorder pickups the last, since get_preorder_schedule(); the restaurant the first ), so a store with one
		 * schedule keeps exactly the hours it has.
		 */
		const NEWEST_WINS = array( 'preorder' );

		/**
		 * The rows each card and location read this request ( pool() ).
		 *
		 * @var array
		 */
		private static $pools = array();

		/**
		 * The schedule's links to locations this request: schedule id => location ids.
		 *
		 * @var array|null
		 */
		private static $links = null;

		/**
		 * Hook in ( from inc/ec_config.php ).
		 */
		public static function init() {
			add_shortcode( 'ec_store_hours', array( __CLASS__, 'shortcode' ) );
			add_shortcode( 'ec_locations', array( __CLASS__, 'locations_shortcode' ) ); /* 6.0.8 */
			add_action( 'template_redirect', array( __CLASS__, 'choose_from_link' ), 1 ); /* 6.0.8 */
		}

		/**
		 * A location card's Order here link ( ?wpec_location=<id> ) chooses that pickup location for the shopper ( 6.0.8, the restaurant
		 * orders plan's 1c ): open locations only, and the page is never cached. ec-store.js counts it as the shopper's own choice, so
		 * checkout asks no "Picking up at …?".
		 *
		 * @since 6.0.8
		 */
		public static function choose_from_link() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a store link that only picks the pickup location, as add to cart links add items.
			if ( ! isset( $_GET['wpec_location'] ) || ! class_exists( 'wp_easycart_locations' ) || ! wp_easycart_locations::enabled() ) {
				return;
			}
			$location = wp_easycart_locations::get( (int) $_GET['wpec_location'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- as above.
			if ( ! wp_easycart_locations::is_open( $location ) ) {
				return;
			}
			if ( function_exists( 'wpeasycart_session' ) ) {
				wpeasycart_session()->handle_session();
			}
			nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			if ( (int) wp_easycart_locations::chosen_id() !== (int) $location->location_id ) {
				wp_easycart_locations::choose( (int) $location->location_id );
				do_action( 'wpeasycart_cart_updated' );
			}
		}

		/**
		 * [ec_locations card="restaurant" show="today|week" order="1|0" link=""] ( 6.0.8, the restaurant orders plan's 1c ): a card for each
		 * open pickup location: its name, address, phone, its own hours ( else the store's ) as [ec_store_hours] draws them, and Order
		 * here ( the store page, or link="…", with the location chosen ).
		 *
		 * @since 6.0.8
		 * @param array $atts Attributes.
		 * @return string HTML.
		 */
		public static function locations_shortcode( $atts ) {
			$atts = shortcode_atts(
				array(
					'card'  => 'restaurant',
					'show'  => 'today',
					'order' => '1',
					'link'  => '',
				),
				(array) $atts,
				'ec_locations'
			);
			if ( ! class_exists( 'wp_easycart_locations' ) || ! wp_easycart_locations::enabled() ) {
				return '';
			}
			$ids = wp_easycart_locations::open_ids( wp_easycart_locations::all_ids() );
			if ( ! $ids ) {
				return '';
			}
			$link = trim( (string) $atts['link'] );
			if ( '' !== $link ) {
				$link = esc_url_raw( $link );
			} else {
				$store = get_option( 'ec_option_storepage' ) ? get_permalink( (int) get_option( 'ec_option_storepage' ) ) : '';
				$link  = $store ? $store : home_url( '/' );
			}
			$html = '<div class="wpec-locations">';
			foreach ( $ids as $id ) {
				$location = wp_easycart_locations::get( $id );
				if ( ! is_object( $location ) ) {
					continue;
				}
				$address = wp_easycart_locations::address( $location );
				$html   .= '<div class="wpec-location-card" data-location-id="' . (int) $id . '">';
				$html   .= '<h3 class="wpec-location-card__name">' . esc_html( wp_unslash( (string) $location->location_label ) ) . '</h3>';
				if ( '' !== $address ) {
					$html .= '<p class="wpec-location-card__address">' . esc_html( $address ) . '</p>';
				}
				if ( '' !== trim( (string) $location->phone ) ) {
					$html .= '<p class="wpec-location-card__phone"><a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', (string) $location->phone ) ) . '">' . esc_html( (string) $location->phone ) . '</a></p>';
				}
				$html .= self::shortcode(
					array(
						'card'     => $atts['card'],
						'show'     => $atts['show'],
						'location' => (string) $id,
					)
				);
				if ( '0' !== (string) $atts['order'] ) {
					$html .= '<p class="wpec-location-card__order"><a class="wpec-location-card__button" href="' . esc_url( add_query_arg( 'wpec_location', (int) $id, $link ) ) . '">' . esc_html( wp_strip_all_tags( (string) wp_easycart_language()->get_text( 'product_details', 'store_select_order_here' ) ) ) . '</a></p>';
				}
				$html .= '</div>';
			}
			$html .= '</div>';
			if ( ! has_action( 'wp_footer', array( __CLASS__, 'print_style' ) ) ) {
				add_action( 'wp_footer', array( __CLASS__, 'print_style' ) );
			}
			/**
			 * The location cards as [ec_locations] draws them.
			 *
			 * @since 6.0.8
			 * @param string $html HTML.
			 * @param array  $atts Attributes.
			 */
			return (string) apply_filters( 'wp_easycart_locations_html', $html, $atts );
		}

		/**
		 * Now, in the store's time zone ( 6.0.8: wp_easycart_pickup::now(), so the moment tests set reaches every reader ).
		 *
		 * @return DateTimeImmutable
		 */
		public static function now() {
			if ( class_exists( 'wp_easycart_pickup' ) ) {
				return wp_easycart_pickup::now();
			}
			return new DateTimeImmutable( 'now', wp_timezone() );
		}

		/**
		 * Minutes after midnight for "17:30", "5:30 pm", "5pm" or "17:30:00", else null ( 6.0.8: one parser for every reader,
		 * wp_easycart_pickup::minutes(); the restaurant read "8:00 PM" as 8:00 am, and "08:00:00" not at all ).
		 *
		 * @param string $value Time.
		 * @return int|null
		 */
		public static function minutes( $value ) {
			if ( class_exists( 'wp_easycart_pickup' ) ) {
				return wp_easycart_pickup::minutes( $value );
			}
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
		 * Whether each pickup location keeps its own schedule ( Settings › Schedule & Locations ).
		 *
		 * @since 6.0.8
		 * @return bool
		 */
		public static function per_location() {
			return (bool) get_option( 'ec_option_multiple_location_schedules_enabled' ) && (bool) get_option( 'ec_option_pickup_enable_locations' );
		}

		/**
		 * The location whose hours checkout reads: the pickup location the checkout session holds ( 0: the store's ).
		 *
		 * @since 6.0.8
		 * @return int
		 */
		public static function location() {
			return class_exists( 'wp_easycart_pickup' ) ? (int) wp_easycart_pickup::location_id() : 0;
		}

		/**
		 * Forget the rows read this request ( the schedule or its locations changed ).
		 *
		 * @since 6.0.8
		 */
		public static function forget() {
			self::$pools = array();
			self::$links = null;
		}

		/**
		 * Filter query: a write to the schedule or its locations forgets what this request read, so a writer that reads the hours
		 * back in the same request ( the schedule screen's save, the AI assistants' update-store-hours ) gets the new ones. Hooked only
		 * once a request has read the schedule.
		 *
		 * @since 6.0.8
		 * @param string $query SQL.
		 * @return string
		 */
		public static function watch_writes( $query ) {
			if ( ( self::$pools || null !== self::$links ) && is_string( $query ) && false !== stripos( $query, '_schedule' ) && ( false !== stripos( $query, 'ec_schedule' ) || false !== stripos( $query, 'ec_location_to_schedule' ) ) && preg_match( '/^\s*(?:INSERT|UPDATE|DELETE|REPLACE|TRUNCATE|ALTER|DROP)\b/i', $query ) ) {
				if ( class_exists( 'wp_easycart_pickup' ) ) {
					wp_easycart_pickup::forget(); /* the preorder days too; it forgets these rows */
				} else {
					self::forget();
				}
			}
			return $query;
		}

		/**
		 * The locations each schedule row is linked to.
		 *
		 * @return array schedule id => location ids.
		 */
		private static function links() {
			global $wpdb;
			if ( null === self::$links ) {
				self::$links = array();
				foreach ( (array) $wpdb->get_results( 'SELECT schedule_id, location_id FROM ec_location_to_schedule' ) as $link ) {
					if ( (int) $link->location_id > 0 ) {
						self::$links[ (int) $link->schedule_id ][] = (int) $link->location_id;
					}
				}
			}
			return self::$links;
		}

		/* ---- A location's own week ( 6.0.8, the restaurant orders plan's 1a: WP EasyCart PRO's location drawer and the AI assistants'
		   hours tools write it here ) ----
		   A location's own week for a card is the weekly rows linked to that location and no other that apply to the card, one a day.
		   Writing one fills all seven days ( pool() reads a location's own week whole: a day missing from it is closed ), and "the same
		   as the store" takes the card off those rows again ( a row no card uses any more is deleted ). Rows a location shares with others,
		   picked on the schedule screen, are never changed here. */

		/**
		 * A location's own weekly rows: linked to this location and no other, the oldest a day.
		 *
		 * @since 6.0.8
		 * @param int $location_id The location.
		 * @return array SUN..SAT => ec_schedule row.
		 */
		public static function own_rows( $location_id ) {
			global $wpdb;
			$location_id = (int) $location_id;
			$out         = array();
			if ( $location_id <= 0 ) {
				return $out;
			}
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT s.* FROM ec_schedule s INNER JOIN ec_location_to_schedule l ON l.schedule_id = s.schedule_id WHERE l.location_id = %d AND s.is_holiday = 0 AND NOT EXISTS ( SELECT 1 FROM ec_location_to_schedule o WHERE o.schedule_id = s.schedule_id AND o.location_id <> %d ) ORDER BY s.schedule_id ASC', $location_id, $location_id ) );
			foreach ( (array) $rows as $row ) {
				$day = strtoupper( trim( (string) $row->day_of_week ) );
				if ( in_array( $day, self::DAYS, true ) && ! isset( $out[ $day ] ) ) {
					$out[ $day ] = $row;
				}
			}
			return $out;
		}

		/**
		 * Where a location's week for a card comes from: own ( its own rows ), shared ( weekly rows it shares with other locations ) or
		 * store ( none linked to it: the store's ).
		 *
		 * @since 6.0.8
		 * @param string $card        A CARDS key.
		 * @param int    $location_id The location.
		 * @return string own | shared | store
		 */
		public static function week_source( $card, $location_id ) {
			global $wpdb;
			$card   = isset( self::CARDS[ $card ] ) ? $card : 'restaurant';
			$column = self::CARDS[ $card ][3];
			$linked = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT s.schedule_id FROM ec_schedule s INNER JOIN ec_location_to_schedule l ON l.schedule_id = s.schedule_id WHERE l.location_id = %d AND s.is_holiday = 0 AND s.' . $column . ' = 1', (int) $location_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- a column from CARDS.
			if ( ! $linked ) {
				return 'store';
			}
			$own = array();
			foreach ( self::own_rows( $location_id ) as $row ) {
				$own[] = (int) $row->schedule_id;
			}
			return array_diff( $linked, $own ) ? 'shared' : 'own';
		}

		/**
		 * A week in the drawer's shape from schedule rows: SUN..SAT => open, opens, closes ( "HH:MM" ).
		 *
		 * @param array  $rows SUN..SAT => row.
		 * @param string $card A CARDS key.
		 * @return array
		 */
		private static function week_of_rows( $rows, $card ) {
			$columns = self::CARDS[ $card ];
			$out     = array();
			foreach ( self::DAYS as $day ) {
				$row     = isset( $rows[ $day ] ) && ! empty( $rows[ $day ]->{$columns[3]} ) ? $rows[ $day ] : null;
				$open    = $row ? self::minutes( (string) $row->{$columns[0]} ) : null;
				$close   = $row ? self::minutes( (string) $row->{$columns[1]} ) : null;
				$out[ $day ] = array(
					'open'   => $row && empty( $row->{$columns[2]} ),
					'opens'  => null !== $open ? sprintf( '%02d:%02d', intdiv( $open, 60 ) % 24, $open % 60 ) : '',
					'closes' => null !== $close ? sprintf( '%02d:%02d', intdiv( $close, 60 ) % 24, $close % 60 ) : '',
				);
			}
			return $out;
		}

		/**
		 * A location's own week for a card, or null when it has none ( it follows the store's, or rows it shares with other locations ).
		 *
		 * @since 6.0.8
		 * @param string $card        A CARDS key.
		 * @param int    $location_id The location.
		 * @return array|null SUN..SAT => open ( bool ), opens, closes ( "HH:MM" ).
		 */
		public static function own_week( $card, $location_id ) {
			$card   = isset( self::CARDS[ $card ] ) ? $card : 'restaurant';
			$column = self::CARDS[ $card ][3];
			$rows   = self::own_rows( $location_id );
			foreach ( $rows as $row ) {
				if ( ! empty( $row->{$column} ) ) {
					return self::week_of_rows( $rows, $card );
				}
			}
			return null;
		}

		/**
		 * A card's week as the store keeps it ( rows linked to no location, else every row ), in own_week()'s shape: what a location's
		 * own week starts from.
		 *
		 * @since 6.0.8
		 * @param string $card A CARDS key.
		 * @return array
		 */
		public static function store_week( $card ) {
			$card = isset( self::CARDS[ $card ] ) ? $card : 'restaurant';
			$pool = self::pool( $card, 0 );
			return self::week_of_rows( $pool['weekly'], $card );
		}

		/**
		 * The days' names, SUN..SAT.
		 *
		 * @since 6.0.8
		 * @return array
		 */
		public static function day_names() {
			return array(
				'SUN' => __( 'Sunday', 'wp-easycart' ),
				'MON' => __( 'Monday', 'wp-easycart' ),
				'TUE' => __( 'Tuesday', 'wp-easycart' ),
				'WED' => __( 'Wednesday', 'wp-easycart' ),
				'THU' => __( 'Thursday', 'wp-easycart' ),
				'FRI' => __( 'Friday', 'wp-easycart' ),
				'SAT' => __( 'Saturday', 'wp-easycart' ),
			);
		}

		/**
		 * Check a week before it is saved: every open day needs an opening and a closing time ( a preorder day's closing after its
		 * opening; restaurant and retail hours may run past midnight ). Writers that save several cards check them all first.
		 *
		 * @since 6.0.8
		 * @param string $card A CARDS key.
		 * @param array  $week SUN..SAT => open, opens, closes ( "HH:MM", "5:30 pm" … ); a day left out is closed.
		 * @return array|WP_Error The week with times as "HH:MM", or why not ( data: day ).
		 */
		public static function clean_week( $card, $week ) {
			$names = self::day_names();
			$clean = array();
			foreach ( self::DAYS as $day ) {
				$entry = ( is_array( $week ) && isset( $week[ $day ] ) && is_array( $week[ $day ] ) ) ? $week[ $day ] : array();
				$open  = ! empty( $entry['open'] );
				$from  = $open ? self::minutes( isset( $entry['opens'] ) ? (string) $entry['opens'] : '' ) : null;
				$to    = $open ? self::minutes( isset( $entry['closes'] ) ? (string) $entry['closes'] : '' ) : null;
				if ( $open && ( null === $from || null === $to ) ) {
					/* translators: %s: day name */
					return new WP_Error( 'wp_easycart_hours_time', sprintf( __( '%s: enter an opening and a closing time.', 'wp-easycart' ), $names[ $day ] ), array( 'day' => $day ) );
				}
				if ( $open && ( $from === $to || ( 'preorder' === $card && $to <= $from ) ) ) {
					/* translators: %s: day name */
					return new WP_Error( 'wp_easycart_hours_time', sprintf( __( '%s: the closing time must come after the opening time.', 'wp-easycart' ), $names[ $day ] ), array( 'day' => $day ) );
				}
				$clean[ $day ] = array(
					'open'   => $open,
					'opens'  => null !== $from ? sprintf( '%02d:%02d', intdiv( $from, 60 ) % 24, $from % 60 ) : '',
					'closes' => null !== $to ? sprintf( '%02d:%02d', intdiv( $to, 60 ) % 24, $to % 60 ) : '',
				);
			}
			return $clean;
		}

		/**
		 * Give a location its own week for a card, or null to follow the store's again.
		 *
		 * @since 6.0.8
		 * @param string     $card        A CARDS key.
		 * @param int        $location_id The location.
		 * @param array|null $week        SUN..SAT => open, opens, closes ( "HH:MM", "5:30 pm" … ); a day left out is closed.
		 * @return true|WP_Error
		 */
		public static function save_own_week( $card, $location_id, $week ) {
			global $wpdb;
			if ( ! isset( self::CARDS[ $card ] ) ) {
				return new WP_Error( 'wp_easycart_hours_card', __( 'Choose restaurant, preorder or retail hours.', 'wp-easycart' ) );
			}
			$location_id = (int) $location_id;
			$location    = class_exists( 'wp_easycart_locations' ) ? wp_easycart_locations::get( $location_id ) : null;
			if ( ! is_object( $location ) ) {
				return new WP_Error( 'wp_easycart_hours_location', __( 'That location could not be found.', 'wp-easycart' ) );
			}
			$columns = self::CARDS[ $card ];
			$clean   = ( null === $week ) ? null : self::clean_week( $card, $week );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			$rows = self::own_rows( $location_id );
			if ( null === $week ) {
				foreach ( $rows as $row ) {
					if ( empty( $row->{$columns[3]} ) ) {
						continue;
					}
					$left = 0;
					foreach ( self::CARDS as $other => $other_columns ) {
						if ( $other !== $card && ! empty( $row->{$other_columns[3]} ) ) {
							++$left;
						}
					}
					if ( $left ) {
						$wpdb->update( 'ec_schedule', array( $columns[3] => 0 ), array( 'schedule_id' => (int) $row->schedule_id ) );
						do_action( 'wpeasycart_schedule_updated', (int) $row->schedule_id );
					} else {
						$wpdb->delete( 'ec_location_to_schedule', array( 'schedule_id' => (int) $row->schedule_id ) );
						$wpdb->delete( 'ec_schedule', array( 'schedule_id' => (int) $row->schedule_id ) );
						do_action( 'wpeasycart_schedule_deleted', (int) $row->schedule_id );
					}
				}
				self::forget();
				return true;
			}
			$names = self::day_names();
			$store = self::pool( $card, 0 );
			foreach ( self::DAYS as $day ) {
				$set = array(
					$columns[3] => 1,
					$columns[0] => $clean[ $day ]['opens'],
					$columns[1] => $clean[ $day ]['closes'],
					$columns[2] => $clean[ $day ]['open'] ? 0 : 1,
				);
				if ( isset( $rows[ $day ] ) ) {
					$wpdb->update( 'ec_schedule', $set, array( 'schedule_id' => (int) $rows[ $day ]->schedule_id ) );
					do_action( 'wpeasycart_schedule_updated', (int) $rows[ $day ]->schedule_id );
					continue;
				}
				$insert = array_merge(
					array(
						/* translators: 1: location name, 2: day name */
						'schedule_label' => sprintf( __( '%1$s · %2$s', 'wp-easycart' ), wp_unslash( (string) $location->location_label ), $names[ $day ] ),
						'day_of_week'    => $day,
						'is_holiday'     => 0,
					),
					$set
				);
				if ( 'preorder' === $card ) {
					/* How soon and how far ahead preorder pickups are offered: the store's for that day. */
					$base                     = isset( $store['weekly'][ $day ] ) ? $store['weekly'][ $day ] : null;
					$insert['preorder_start'] = $base ? (string) $base->preorder_start : '';
					$insert['preorder_end']   = $base ? (string) $base->preorder_end : '';
				}
				$wpdb->insert( 'ec_schedule', $insert );
				$schedule_id = (int) $wpdb->insert_id;
				if ( ! $schedule_id ) {
					return new WP_Error( 'wp_easycart_hours_save', __( 'The hours could not be saved. Please try again.', 'wp-easycart' ) );
				}
				$wpdb->insert(
					'ec_location_to_schedule',
					array(
						'location_id' => $location_id,
						'schedule_id' => $schedule_id,
					),
					array( '%d', '%d' )
				);
				do_action( 'wpeasycart_schedule_added', $schedule_id );
			}
			self::forget();
			/**
			 * A location's own week was saved.
			 *
			 * @since 6.0.8
			 * @param int    $location_id The location.
			 * @param string $card        The card.
			 * @param array  $week        SUN..SAT => open, opens, closes.
			 */
			do_action( 'wp_easycart_location_week_saved', $location_id, $card, $clean );
			return true;
		}

		/**
		 * The rows a card reads for a location ( 6.0.8, D2 of the restaurant orders plan ).
		 *
		 * Without schedules per location every row of the card counts, as it always did. With them, a location reads its own weekly rows,
		 * else the store's ( rows linked to no location ), and on each date its own holiday, else the store's; with no location ( none
		 * chosen yet ), the store's rows, or every row when none is linked to no location ( as before 6.0.8 ). Of two rows for one day
		 * the oldest wins ( the newest for preorder pickups: NEWEST_WINS ).
		 *
		 * @since 6.0.8
		 * @param string   $card     A CARDS key.
		 * @param int|null $location A location ( null: location() ).
		 * @return array weekly ( SUN..SAT => row ), holidays ( Y-m-d => row ).
		 */
		public static function pool( $card, $location = null ) {
			global $wpdb;
			$card     = isset( self::CARDS[ $card ] ) ? $card : 'restaurant';
			$split    = self::per_location();
			$location = $split ? max( 0, (int) ( null === $location ? self::location() : $location ) ) : 0;
			$key      = $card . ':' . $location . ':' . ( $split ? 1 : 0 );
			if ( isset( self::$pools[ $key ] ) ) {
				return self::$pools[ $key ];
			}
			$newest = in_array( $card, self::NEWEST_WINS, true );
			$links  = $split ? self::links() : array();
			$empty  = array(
				'weekly'   => array(),
				'holidays' => array(),
			);
			$sets   = array(
				'own'   => $empty,
				'store' => $empty,
				'all'   => $empty,
			);
			$rows   = $wpdb->get_results( 'SELECT * FROM ec_schedule WHERE ' . self::CARDS[ $card ][3] . ' = 1 ORDER BY schedule_id ASC' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a column from CARDS.
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				if ( ! empty( $row->is_holiday ) ) {
					$slot = 'holidays';
					$day  = substr( (string) $row->holiday_date, 0, 10 );
					if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) || '0000-00-00' === $day ) {
						continue;
					}
				} else {
					$slot = 'weekly';
					$day  = strtoupper( trim( (string) $row->day_of_week ) );
					if ( ! in_array( $day, self::DAYS, true ) ) {
						continue;
					}
				}
				$groups = array( 'all' );
				if ( $split && empty( $links[ (int) $row->schedule_id ] ) ) {
					$groups[] = 'store';
				} elseif ( $split && $location && in_array( $location, $links[ (int) $row->schedule_id ], true ) ) {
					$groups[] = 'own';
				}
				foreach ( $groups as $group ) {
					if ( $newest || ! isset( $sets[ $group ][ $slot ][ $day ] ) ) {
						$sets[ $group ][ $slot ][ $day ] = $row;
					}
				}
			}
			if ( ! $split ) {
				$pool = $sets['all'];
			} elseif ( $location ) {
				$pool = array(
					'weekly'   => $sets['own']['weekly'] ? $sets['own']['weekly'] : $sets['store']['weekly'],
					'holidays' => $sets['own']['holidays'] + $sets['store']['holidays'],
				);
			} else {
				$pool = ( $sets['store']['weekly'] || $sets['store']['holidays'] ) ? $sets['store'] : $sets['all'];
			}
			/**
			 * The schedule rows a card reads for a location.
			 *
			 * @since 6.0.8
			 * @param array  $pool     weekly ( SUN..SAT => ec_schedule row ), holidays ( Y-m-d => row ).
			 * @param string $card     restaurant | retail | preorder.
			 * @param int    $location The location ( 0: the store's ).
			 */
			$pool = apply_filters( 'wp_easycart_schedule_rows', $pool, $card, $location );
			if ( ! has_filter( 'query', array( __CLASS__, 'watch_writes' ) ) ) {
				add_filter( 'query', array( __CLASS__, 'watch_writes' ) );
			}
			self::$pools[ $key ] = array(
				'weekly'   => isset( $pool['weekly'] ) ? (array) $pool['weekly'] : array(),
				'holidays' => isset( $pool['holidays'] ) ? (array) $pool['holidays'] : array(),
			);
			return self::$pools[ $key ];
		}

		/**
		 * The card the schedule uses: the one asked for, else the restaurant's, the retail, the preorder ( the first with a weekly row ).
		 *
		 * @param string $card Asked for.
		 * @return string
		 */
		public static function card( $card = '' ) {
			$card = sanitize_key( (string) $card );
			if ( isset( self::CARDS[ $card ] ) ) {
				return $card;
			}
			foreach ( array_keys( self::CARDS ) as $key ) {
				$pool = self::pool( $key, 0 );
				if ( $pool['weekly'] ) {
					return $key;
				}
			}
			return 'retail';
		}

		/**
		 * A schedule row's hours for a card, in minutes after the day's midnight, or null when the row is closed or keeps no hours
		 * ( 6.0.8 ). A closing time before the opening runs past midnight ( 17:00 – 02:00 closes at 26:00, 1560 ); the same time twice is
		 * no hours. Preorder pickups keep checkout's own rule ( wp_easycart_pickup::hours(): no opening is midnight, no closing, or one
		 * not after the opening, the end of the day, and a day that offers no whole hour is closed ).
		 *
		 * @since 6.0.8
		 * @param object|null $row  ec_schedule row.
		 * @param string      $card A CARDS key.
		 * @return array|null open, close.
		 */
		public static function row_hours( $row, $card ) {
			$columns = isset( self::CARDS[ $card ] ) ? self::CARDS[ $card ] : self::CARDS['restaurant'];
			if ( ! is_object( $row ) || ! empty( $row->{$columns[2]} ) ) {
				return null;
			}
			$open  = self::minutes( isset( $row->{$columns[0]} ) ? $row->{$columns[0]} : '' );
			$close = self::minutes( isset( $row->{$columns[1]} ) ? $row->{$columns[1]} : '' );
			if ( 'preorder' === $card ) {
				$open  = ( null === $open ) ? 0 : $open;
				$close = ( null === $close || $close <= $open ) ? 1440 : $close;
				if ( class_exists( 'wp_easycart_pickup' ) && ! wp_easycart_pickup::hours( $row ) ) {
					return null;
				}
			} elseif ( null === $open || null === $close || $close === $open || $open >= 1440 ) {
				return null;
			} elseif ( $close < $open ) {
				$close += 1440;
			}
			return array(
				'open'  => $open,
				'close' => $close,
			);
		}

		/**
		 * A wall-clock time on a day: minutes after its midnight ( 1440 and more fall on the days after ).
		 *
		 * @since 6.0.8
		 * @param DateTimeImmutable $day     The day.
		 * @param int               $minutes Minutes after its midnight.
		 * @return DateTimeImmutable
		 */
		public static function at( $day, $minutes ) {
			$minutes = max( 0, (int) $minutes );
			$base    = $day->setTime( 0, 0 );
			if ( $minutes >= 1440 ) {
				$base     = $base->modify( '+' . intdiv( $minutes, 1440 ) . ' days' );
				$minutes %= 1440;
			}
			return $base->setTime( intdiv( $minutes, 60 ), $minutes % 60 );
		}

		/**
		 * One day's hours for a card: its holiday row, else its weekday's ( pool() ).
		 *
		 * @param string            $card     A CARDS key.
		 * @param DateTimeImmutable $day      The day, in the store's time zone.
		 * @param int|null          $location A location ( null: location() ).
		 * @return array|null open, close ( minutes after the day's midnight; past 1440 when it runs past midnight ), opens, closes
		 *                    ( DateTimeImmutable, 6.0.8 ), holiday ( its label ); null = closed or no hours.
		 */
		public static function day( $card, $day, $location = null ) {
			$card    = isset( self::CARDS[ $card ] ) ? $card : 'restaurant';
			$pool    = self::pool( $card, $location );
			$date    = $day->format( 'Y-m-d' );
			$code    = self::DAYS[ (int) $day->format( 'w' ) ];
			$holiday = isset( $pool['holidays'][ $date ] ) ? $pool['holidays'][ $date ] : null;
			$hours   = self::row_hours( $holiday ? $holiday : ( isset( $pool['weekly'][ $code ] ) ? $pool['weekly'][ $code ] : null ), $card );
			if ( ! $hours ) {
				return null;
			}
			return array(
				'open'    => $hours['open'],
				'close'   => $hours['close'],
				'opens'   => self::at( $day, $hours['open'] ),
				'closes'  => self::at( $day, $hours['close'] ),
				'holiday' => $holiday ? (string) $holiday->schedule_label : null,
			);
		}

		/**
		 * The hours open at a moment: today's, or yesterday's while they run past midnight; null when closed then ( 6.0.8 ). Open from
		 * the opening time up to, not including, the closing time, for every reader ( the restaurant's checkout also took orders in the
		 * closing minute ).
		 *
		 * @since 6.0.8
		 * @param string                 $card     A CARDS key.
		 * @param DateTimeImmutable|null $at       The moment ( null: now ).
		 * @param int|null               $location A location ( null: location() ).
		 * @return array|null As day().
		 */
		public static function covering( $card, $at = null, $location = null ) {
			$at    = ( $at instanceof DateTimeImmutable ) ? $at->setTimezone( wp_timezone() ) : self::now();
			$today = $at->setTime( 0, 0 );
			foreach ( array( $today->modify( '-1 day' ), $today ) as $day ) {
				$hours = self::day( $card, $day, $location );
				if ( $hours && $at >= $hours['opens'] && $at < $hours['closes'] ) {
					return $hours;
				}
			}
			return null;
		}

		/**
		 * The next weeks of a card's hours, for the page script that keeps "Open now", today's row and the holidays right on a cached
		 * page ( 6.0.7: a page cache kept the line of the moment the page was cached, so a café read "Open now" after closing ). Each day
		 * as day() reads it ( its holiday row, else its weekday's ). 6.0.8: the list starts with yesterday, whose hours may run past
		 * midnight into today ( c past 1440 ).
		 *
		 * @since 6.0.7
		 * @param string   $card     A CARDS key.
		 * @param int      $count    Days from today.
		 * @param int|null $location A location ( null: location() ).
		 * @return array tz, off ( minutes from UTC now: for a browser that can't read the zone ), days ( d Y-m-d, w 0 = Sunday, o / c
		 *               minutes or null, ot / ct the times as the site writes them, n the weekday's name, l the weekday and date ).
		 */
		public static function calendar( $card, $count = 21, $location = null ) {
			$card   = isset( self::CARDS[ $card ] ) ? $card : 'restaurant';
			$today  = self::now()->setTime( 0, 0 );
			$format = (string) get_option( 'date_format', 'F j' );
			$days   = array();
			for ( $i = -1; $i < (int) $count; $i++ ) {
				$day    = $today->modify( ( $i < 0 ? '-' : '+' ) . abs( $i ) . ' days' );
				$date   = $day->format( 'Y-m-d' );
				$hours  = self::day( $card, $day, $location );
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
		 * Whether a card is open now, and until when or when it next opens ( two weeks ahead at most ).
		 *
		 * @param string   $card     A CARDS key.
		 * @param int|null $location A location ( null: location(); 6.0.8 ).
		 * @return array open ( bool ), until ( minutes ) and closes ( DateTimeImmutable ), or next ( DateTimeImmutable|null ).
		 */
		public static function status( $card, $location = null ) {
			$now   = self::now();
			$hours = self::covering( $card, $now, $location );
			if ( $hours ) {
				return array(
					'open'   => true,
					'until'  => $hours['close'],
					'closes' => $hours['closes'],
				);
			}
			for ( $i = 0; $i < 14; $i++ ) {
				$hours = self::day( $card, $now->setTime( 0, 0 )->modify( '+' . $i . ' days' ), $location );
				if ( $hours && $hours['opens'] > $now ) {
					return array(
						'open' => false,
						'next' => $hours['opens'],
					);
				}
			}
			return array(
				'open' => false,
				'next' => null,
			);
		}

		/**
		 * The status line in words.
		 *
		 * @param string   $card     A CARDS key.
		 * @param int|null $location A location ( null: location(); 6.0.8 ).
		 * @return string Plain text.
		 */
		public static function status_text( $card, $location = null ) {
			$status = self::status( $card, $location );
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
		 * @param string   $card     A CARDS key.
		 * @param int|null $location A location ( null: location(); 6.0.8 ).
		 * @return array list of array( day, hours ).
		 */
		public static function week( $card, $location = null ) {
			$start = (int) get_option( 'start_of_week', 0 );
			$today = self::now()->setTime( 0, 0 );
			$out   = array();
			for ( $i = 0; $i < 7; $i++ ) {
				$w     = ( $start + $i ) % 7;
				$shift = ( $w - (int) $today->format( 'w' ) + 7 ) % 7;
				$day   = $today->modify( '+' . $shift . ' days' );
				$hours = self::weekday( $card, $w, $location );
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
		 * @param string   $card     A CARDS key.
		 * @param int      $w        0 = Sunday.
		 * @param int|null $location A location ( null: location() ).
		 * @return array|null
		 */
		private static function weekday( $card, $w, $location = null ) {
			$pool = self::pool( $card, $location );
			return self::row_hours( isset( $pool['weekly'][ self::DAYS[ $w ] ] ) ? $pool['weekly'][ self::DAYS[ $w ] ] : null, $card );
		}

		/**
		 * The holidays of the next 30 days: list of array( date, label, hours ).
		 *
		 * @param string   $card     A CARDS key.
		 * @param int|null $location A location ( null: location(); 6.0.8 ).
		 * @return array
		 */
		public static function holidays( $card, $location = null ) {
			$pool  = self::pool( $card, $location );
			$today = self::now();
			$first = $today->format( 'Y-m-d' );
			$last  = $today->modify( '+30 days' )->format( 'Y-m-d' );
			$dates = array();
			foreach ( array_keys( $pool['holidays'] ) as $date ) {
				if ( $date >= $first && $date <= $last ) {
					$dates[] = $date;
				}
			}
			sort( $dates );
			$out = array();
			foreach ( array_slice( $dates, 0, 10 ) as $date ) {
				$row   = $pool['holidays'][ $date ];
				$day   = new DateTimeImmutable( $date, wp_timezone() );
				$hours = self::day( $card, $day, $location );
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
					'card'     => '',
					'show'     => 'week',
					'title'    => '',
					'location' => '',
				),
				(array) $atts,
				'ec_store_hours'
			);
			$card = self::card( $atts['card'] );
			/* 6.0.7: the next weeks' hours and the words, so ec-store-hours.js puts the line, today and the holidays right again on a
			   page a cache kept ( the server's own answer stays for a page drawn now and for a browser without scripts ). */
			/* 6.0.8: the store's hours ( rows linked to no location ): a page cache keeps one copy for every shopper. location="…" ( an id
			   or a location's name; the restaurant orders plan's 1c ): that location's own hours, else the store's. */
			$loc  = ( '' !== trim( (string) $atts['location'] ) && class_exists( 'wp_easycart_locations' ) ) ? wp_easycart_locations::find_id( $atts['location'] ) : 0;
			$data = self::calendar( $card, 21, $loc );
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
			$html .= '<p class="wpec-store-hours__now">' . esc_html( self::status_text( $card, $loc ) ) . '</p>';
			if ( 'today' !== $atts['show'] ) {
				$html .= '<dl class="wpec-store-hours__week">';
				foreach ( self::week( $card, $loc ) as $row ) {
					$html .= '<div class="wpec-store-hours__day' . ( $row['today'] ? ' is-today' : '' ) . '" data-w="' . (int) $row['w'] . '"' . ( $row['today'] ? ' aria-current="date"' : '' ) . '><dt>' . esc_html( $row['day'] ) . '</dt><dd>' . esc_html( $row['hours'] ) . '</dd></div>';
				}
				$html .= '</dl>';
				$holidays = self::holidays( $card, $loc );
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
			echo '<style id="wpec-store-hours-css">.wpec-store-hours__week{display:grid;grid-template-columns:auto 1fr;gap:.25em 1.5em;margin:0}.wpec-store-hours__day{display:contents}.wpec-store-hours__day dt,.wpec-store-hours__day dd{margin:0}.wpec-store-hours__day.is-today{font-weight:600}.wpec-store-hours__holidays{margin:.75em 0 0;padding-left:1.2em}.wpec-store-hours [hidden]{display:none}'
				/* 6.0.8: the location cards ( [ec_locations] ). */
				. '.wpec-locations{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:1em}.wpec-location-card{border:1px solid rgba(0,0,0,.15);border-radius:8px;padding:1em 1.1em}.wpec-location-card__name{margin:0 0 .35em;font-size:1.15em}.wpec-location-card p{margin:0 0 .5em}.wpec-location-card .wpec-store-hours{margin:0 0 .75em}.wpec-location-card__order{margin:0}.wpec-location-card__button{display:inline-block;padding:.55em 1.1em;border-radius:6px;background:var(--wpec-main-color,#222);color:#fff;text-decoration:none}</style>';
		}
	}

endif;
