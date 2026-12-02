<?php
/**
 * Event markup for sessions ( 6.0.8, bookings PR 4d; the bookings plan ).
 *
 * A product sold as sessions ( classes, workshops, tours, ticketed events ) is described to search engines as one schema.org Event
 * per upcoming session instead of a Product, so its dates can show in Google's event results: name, start and end in the store's
 * time zone, where it happens ( the session's location, else the product's, else the store's business address; an online class a
 * VirtualLocation ), the organizer, and an offer with the price and how many places are left ( InStock, LimitedAvailability,
 * SoldOut ). The sessions come from WP EasyCart PRO's engine through filter wp_easycart_booking_schema_sessions: without it ( a
 * lapsed license: new bookings are closed, D2 ) the product keeps its Product markup. Only the page's markup changes: the Google
 * product feed still builds from wp_easycart_product_schema::build().
 *
 * @package WP EasyCart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_booking_schema' ) ) :

	/**
	 * Sessions as events.
	 */
	class wp_easycart_booking_schema {

		/** At most this many upcoming sessions are described. */
		const EVENTS_MAX = 20;

		/** How far ahead, in days. */
		const DAYS_AHEAD = 180;

		/**
		 * Hook in ( from inc/ec_config.php ).
		 */
		public static function init() {
			add_filter( 'wp_easycart_product_schema_page', array( __CLASS__, 'page_markup' ), 10, 2 );
		}

		/**
		 * The product page's markup: a sessions product's upcoming sessions as events, anything else as it was.
		 *
		 * @param array|null $data    wp_easycart_product_schema::build().
		 * @param object     $product ec_product.
		 * @return array|null
		 */
		public static function page_markup( $data, $product ) {
			if ( ! is_object( $product ) || empty( $product->is_booking_type ) || ! class_exists( 'wp_easycart_bookings' ) || ! wp_easycart_bookings::ready() ) {
				return $data;
			}
			$settings = wp_easycart_bookings::settings( $product );
			if ( 'sessions' !== $settings['model'] ) {
				return $data;
			}
			$events = self::events( $product, $settings, is_array( $data ) ? $data : array() );
			if ( ! $events ) {
				return $data;
			}
			return array(
				'@context' => 'https://schema.org',
				'@graph'   => $events,
			);
		}

		/**
		 * A sessions product's upcoming sessions as schema.org Events.
		 *
		 * @param object $product  ec_product.
		 * @param array  $settings wp_easycart_bookings::settings().
		 * @param array  $data     The product's own markup ( its image and description are reused ).
		 * @return array Events ( none without WP EasyCart PRO's engine, or with no session ahead ).
		 */
		public static function events( $product, $settings, $data = array() ) {
			$now = ( class_exists( 'wp_easycart_booking_policy' ) && method_exists( 'wp_easycart_booking_policy', 'now' ) ) ? wp_easycart_booking_policy::now() : time(); /* the bookings' clock ( filter wp_easycart_booking_now ) */
			/**
			 * A sessions product's sessions on sale between two times ( WP EasyCart PRO's engine answers ).
			 *
			 * @since 6.0.8
			 * @param array|null $sessions null ( no engine ), else session rows with session_id, starts_at, ends_at ( UTC ), price ( null =
			 *                             the product's ), places, left, closed, location_id, note.
			 * @param int        $product_id Product.
			 * @param int        $from       UTC seconds.
			 * @param int        $to         UTC seconds.
			 */
			$sessions = apply_filters( 'wp_easycart_booking_schema_sessions', null, (int) $product->product_id, $now, $now + self::DAYS_AHEAD * DAY_IN_SECONDS );
			if ( ! is_array( $sessions ) || ! $sessions ) {
				return array();
			}
			/**
			 * At most how many upcoming sessions the page describes as events.
			 *
			 * @since 6.0.8
			 * @param int    $max     Sessions.
			 * @param object $product ec_product.
			 */
			$max     = max( 1, (int) apply_filters( 'wp_easycart_booking_schema_events_max', self::EVENTS_MAX, $product ) );
			$url     = wp_easycart_product_schema::url( $product );
			$pricing = wp_easycart_product_schema::pricing( $product );
			$lowest  = self::lowest_price( $product, $settings );
			$base    = $pricing['price'] > 0 ? (float) $pricing['price'] : (float) $product->price;
			$name    = wp_easycart_product_schema::plain( $product->title, 150 );
			$out     = array();
			foreach ( $sessions as $session ) {
				if ( count( $out ) >= $max ) {
					break;
				}
				$session = (object) $session;
				$start   = isset( $session->starts_at ) ? wp_easycart_bookings::local( $session->starts_at ) : null;
				if ( ! $start ) {
					continue;
				}
				$end   = ! empty( $session->ends_at ) ? wp_easycart_bookings::local( $session->ends_at ) : null;
				$link  = add_query_arg( 'wpec_session', (int) $session->session_id, $url );
				$event = array(
					'@type'               => 'Event',
					'@id'                 => $url . '#session-' . (int) $session->session_id,
					'name'                => $name,
					'startDate'           => $start->format( 'c' ),
					'eventStatus'         => 'https://schema.org/EventScheduled',
					'eventAttendanceMode' => ! empty( $settings['virtual'] ) ? 'https://schema.org/OnlineEventAttendanceMode' : 'https://schema.org/OfflineEventAttendanceMode',
					'location'            => self::location( $session, $settings, $link ),
					'url'                 => $link,
					'organizer'           => self::organizer(),
				);
				if ( $end ) {
					$event['endDate'] = $end->format( 'c' );
				}
				if ( ! empty( $data['description'] ) ) {
					$event['description'] = $data['description'];
				}
				if ( ! empty( $data['image'] ) ) {
					$event['image'] = $data['image'];
				}
				if ( ! $pricing['hidden'] ) {
					$event['offers'] = self::offer( $session, null !== $lowest ? $lowest : $base, $link, $settings );
				}
				$out[] = $event;
			}
			/**
			 * A sessions product's events, as the page prints them.
			 *
			 * @since 6.0.8
			 * @param array  $out     Events.
			 * @param object $product ec_product.
			 */
			return (array) apply_filters( 'wp_easycart_booking_schema_events', $out, $product );
		}

		/**
		 * The lowest price a place costs: the product's, or its cheapest ticket type's.
		 *
		 * @param object $product  ec_product.
		 * @param array  $settings Booking settings.
		 * @return float|null Null when every ticket type takes the product's price.
		 */
		private static function lowest_price( $product, $settings ) {
			$prices = array();
			foreach ( (array) $settings['people'] as $type ) {
				if ( null !== $type['price'] && (int) $type['places'] > 0 ) {
					$prices[] = (float) $type['price'];
				}
			}
			return $prices ? min( $prices ) : null;
		}

		/**
		 * One session's offer: its price ( the session's own, else the cheapest ticket type's, else the product's ), the places left.
		 *
		 * @param object $session  Session row.
		 * @param float  $fallback The price when the session has none of its own.
		 * @param string $link     The session's address.
		 * @param array  $settings Booking settings.
		 * @return array
		 */
		private static function offer( $session, $fallback, $link, $settings ) {
			$price  = ( isset( $session->price ) && null !== $session->price && '' !== $session->price ) ? (float) $session->price : (float) $fallback;
			$places = isset( $session->places ) ? (int) $session->places : (int) $settings['places'];
			$left   = isset( $session->left ) ? (int) $session->left : $places;
			if ( ! empty( $session->closed ) || $left <= 0 ) {
				$availability = 'https://schema.org/SoldOut';
			} elseif ( $places > 0 && $left <= max( 2, (int) ceil( $places * 0.2 ) ) ) {
				$availability = 'https://schema.org/LimitedAvailability';
			} else {
				$availability = 'https://schema.org/InStock';
			}
			$offer = array(
				'@type'         => 'Offer',
				'url'           => $link,
				'price'         => number_format( max( 0, (float) $price ), 2, '.', '' ),
				'priceCurrency' => wp_easycart_product_schema::currency(),
				'availability'  => $availability,
				'seller'        => wp_easycart_product_schema::seller(),
			);
			if ( ! empty( $session->created_at ) ) {
				$from = wp_easycart_bookings::local( $session->created_at );
				if ( $from ) {
					$offer['validFrom'] = $from->format( 'c' );
				}
			}
			return $offer;
		}

		/**
		 * Where a session happens: online, its location, the product's location, else the store's business address.
		 *
		 * @param object $session  Session row.
		 * @param array  $settings Booking settings.
		 * @param string $link     The session's address ( an online class's place ).
		 * @return array
		 */
		private static function location( $session, $settings, $link ) {
			if ( ! empty( $settings['virtual'] ) ) {
				return array(
					'@type' => 'VirtualLocation',
					'url'   => $link,
				);
			}
			$location_id = ! empty( $session->location_id ) ? (int) $session->location_id : (int) $settings['location_id'];
			$row         = ( $location_id > 0 && class_exists( 'wp_easycart_locations' ) ) ? wp_easycart_locations::get( $location_id ) : null;
			if ( $row ) {
				$address = array( '@type' => 'PostalAddress' );
				foreach ( array(
					'streetAddress'   => trim( (string) $row->address_line_1 . ( '' !== trim( (string) $row->address_line_2 ) ? ' ' . $row->address_line_2 : '' ) ),
					'addressLocality' => trim( (string) $row->city ),
					'addressRegion'   => trim( (string) $row->state ),
					'postalCode'      => trim( (string) $row->zip ),
					'addressCountry'  => trim( (string) $row->country ),
				) as $key => $value ) {
					if ( '' !== $value ) {
						$address[ $key ] = $value;
					}
				}
				return array(
					'@type'   => 'Place',
					'name'    => '' !== trim( (string) $row->location_label ) ? wp_easycart_product_schema::plain( $row->location_label, 150 ) : self::store_name(),
					'address' => $address,
				);
			}
			$business = class_exists( 'wp_easycart_business' ) ? trim( preg_replace( '/\s*[\r\n]+\s*/', ', ', (string) wp_easycart_business::address() ) ) : '';
			$place    = array(
				'@type' => 'Place',
				'name'  => self::store_name(),
			);
			if ( '' !== $business ) {
				$place['address'] = $business;
			}
			return $place;
		}

		/**
		 * The store as the organizer.
		 *
		 * @return array
		 */
		private static function organizer() {
			return array(
				'@type' => 'Organization',
				'name'  => self::store_name(),
				'url'   => home_url( '/' ),
			);
		}

		/**
		 * The business name, else the site's.
		 *
		 * @return string
		 */
		private static function store_name() {
			$name = class_exists( 'wp_easycart_business' ) ? trim( (string) wp_easycart_business::name() ) : '';
			return '' !== $name ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		}
	}

endif;
