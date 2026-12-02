<?php
/**
 * Booking waitlists ( 6.0.8, bookings PR 6b; the bookings plan ).
 *
 * A full session or time ( sessions, appointments, rentals by the minute or hour ) can take a waitlist: the product's booking setting
 * `waitlist` ( on, mode next | all, hold_hours, stop_hours, max ). Each shopper waiting is a row of ec_booking_waitlist ( EC_UPGRADE_DB
 * 155 ): the product, the session or the time ( UTC ), the places, the email and name, and a hash of the token their emails' links carry.
 * In mode next, when places open the next in line gets them held ( a held booking, booking_id, until expires_at ) and an email with a
 * link that puts the held place in their cart; in mode all everyone waiting is emailed and the first to book gets it. Offers stop
 * stop_hours before the start, and the list closes when the time starts.
 *
 * WP EasyCart reads the table, writes the words and sends the emails; WP EasyCart PRO's engine joins, offers, claims and closes ( D1 ).
 * Statuses: waiting, offered ( a place held ), notified ( mode all: told ), booked, expired ( an offer that ran out ), left ( the shopper
 * left ), closed ( the time started, or staff removed it ).
 *
 * @package WP EasyCart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_booking_waitlist' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.

	/**
	 * Waitlists, read back.
	 */
	class wp_easycart_booking_waitlist {

		/** Every status. */
		const STATUSES = array( 'waiting', 'offered', 'notified', 'booked', 'expired', 'left', 'closed' );

		/** Still waiting for a place. */
		const LIVE = array( 'waiting', 'offered', 'notified' );

		/** The query arguments of an email's links. */
		const ARG_TOKEN = 'wpec_waitlist';
		const ARG_DO    = 'wpec_wl';

		/** Hooks. */
		public static function init() {
			add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
			add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		}

		/**
		 * The table is there.
		 *
		 * @return bool
		 */
		public static function ready() {
			return class_exists( 'wp_easycart_bookings' ) && wp_easycart_bookings::waitlist_ready();
		}

		/**
		 * One entry.
		 *
		 * @param int $waitlist_id Entry.
		 * @return object|null
		 */
		public static function get( $waitlist_id ) {
			global $wpdb;
			if ( (int) $waitlist_id <= 0 || ! self::ready() ) {
				return null;
			}
			return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_booking_waitlist WHERE waitlist_id = %d', (int) $waitlist_id ) );
		}

		/**
		 * The entry an email's link names.
		 *
		 * @param string $token The link's token.
		 * @return object|null
		 */
		public static function by_token( $token ) {
			global $wpdb;
			$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
			if ( strlen( $token ) < 20 || ! self::ready() ) {
				return null;
			}
			return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_booking_waitlist WHERE token_hash = %s', self::hash_token( $token ) ) );
		}

		/**
		 * An entry's token: worked out from the entry with the site's salt, so every email can carry it and only its hash is kept
		 * ( token_hash, for finding the entry a link names ). New salts end every link.
		 *
		 * @param object $entry Entry ( waitlist_id, created_at ).
		 * @return string 64 hex characters.
		 */
		public static function token_for( $entry ) {
			return hash_hmac( 'sha256', 'wpec-waitlist|' . (int) $entry->waitlist_id . '|' . (string) $entry->created_at, wp_salt( 'auth' ) );
		}

		/**
		 * A token's hash, keyed with the site's salt.
		 *
		 * @param string $token Token.
		 * @return string
		 */
		public static function hash_token( $token ) {
			return hash_hmac( 'sha256', (string) $token, wp_salt( 'auth' ) );
		}

		/**
		 * An email's link: book ( the held place into the cart ) or leave.
		 *
		 * @param string $token Token.
		 * @param string $action book | leave.
		 * @return string
		 */
		public static function url( $token, $action = 'book' ) {
			return add_query_arg(
				array(
					self::ARG_TOKEN => rawurlencode( (string) $token ),
					self::ARG_DO    => 'leave' === $action ? 'leave' : 'book',
				),
				home_url( '/' )
			);
		}

		/**
		 * People still waiting for a session or a time.
		 *
		 * @param int    $product_id Product.
		 * @param int    $session_id Session ( 0 for a time ).
		 * @param string $starts_at  The time's start, UTC Y-m-d H:i:s ( a time ).
		 * @return int
		 */
		public static function live_count( $product_id, $session_id = 0, $starts_at = '' ) {
			global $wpdb;
			if ( ! self::ready() ) {
				return 0;
			}
			if ( (int) $session_id > 0 ) {
				return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_booking_waitlist WHERE product_id = %d AND session_id = %d AND status IN ( 'waiting', 'offered', 'notified' )", (int) $product_id, (int) $session_id ) );
			}
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_booking_waitlist WHERE product_id = %d AND session_id = 0 AND starts_at = %s AND status IN ( 'waiting', 'offered', 'notified' )", (int) $product_id, (string) $starts_at ) );
		}

		/**
		 * An entry read as a booking ( for when_text() and the emails ).
		 *
		 * @param object $entry Entry.
		 * @return object
		 */
		public static function as_booking( $entry ) {
			return (object) array(
				'booking_id' => 0,
				'product_id' => (int) $entry->product_id,
				'session_id' => (int) $entry->session_id,
				'starts_at'  => (string) $entry->starts_at,
				'ends_at'    => (string) $entry->ends_at,
				'places'     => (int) $entry->places,
				'people'     => (string) $entry->people,
				'details'    => '{}',
			);
		}

		/**
		 * When the entry's time is, in the store's words.
		 *
		 * @param object $entry Entry.
		 * @return string
		 */
		public static function when_text( $entry ) {
			return class_exists( 'wp_easycart_bookings' ) ? wp_strip_all_tags( wp_easycart_bookings::when_text( self::as_booking( $entry ) ) ) : '';
		}

		/**
		 * The product's name.
		 *
		 * @param object $entry Entry.
		 * @return string
		 */
		public static function title( $entry ) {
			$product = class_exists( 'wp_easycart_bookings' ) ? wp_easycart_bookings::product_row( (int) $entry->product_id ) : null;
			return $product ? wp_strip_all_tags( wp_easycart_language()->convert_text( (string) $product->title ) ) : '';
		}

		/**
		 * A status in words ( the admin ).
		 *
		 * @param string $status Status.
		 * @return string
		 */
		public static function status_text( $status ) {
			$words = array(
				'waiting'  => __( 'Waiting', 'wp-easycart' ),
				'offered'  => __( 'Place held', 'wp-easycart' ),
				'notified' => __( 'Told a place opened', 'wp-easycart' ),
				'booked'   => __( 'Booked', 'wp-easycart' ),
				'expired'  => __( 'Offer ended', 'wp-easycart' ),
				'left'     => __( 'Left the waitlist', 'wp-easycart' ),
				'closed'   => __( 'Closed', 'wp-easycart' ),
			);
			return isset( $words[ $status ] ) ? $words[ $status ] : (string) $status;
		}

		/* ---------------------------------------------------------------- Emails */

		/**
		 * Build an email: joined ( on the list ), offer ( a place held, mode next ) or open ( a place opened, mode all ).
		 *
		 * @param object $entry Entry.
		 * @param string $kind  joined | offer | open.
		 * @param array  $args  token ( the link's ), until ( an offer's end, UTC seconds ).
		 * @return array subject, html.
		 */
		public static function build( $entry, $kind, $args = array() ) {
			$kind  = in_array( $kind, array( 'joined', 'offer', 'open' ), true ) ? $kind : 'joined';
			$title = self::title( $entry );
			$when  = self::when_text( $entry );
			$token = isset( $args['token'] ) ? (string) $args['token'] : '';
			$text  = function ( $key, $swaps = array() ) {
				return wp_strip_all_tags( wp_easycart_booking_cart::text( $key, $swaps ) );
			};
			if ( 'joined' === $kind ) {
				$subject = $text( 'email_waitlist_joined_subject', array( 'title' => $title ) );
				$intro   = $text( 'email_waitlist_joined_intro', array( 'when' => $when ) );
			} elseif ( 'offer' === $kind ) {
				$until   = isset( $args['until'] ) ? (int) $args['until'] : 0;
				$subject = $text( 'email_waitlist_offer_subject', array( 'title' => $title ) );
				$intro   = $text(
					'email_waitlist_offer_intro',
					array(
						'when'  => $when,
						'until' => $until ? wp_date( get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' ), $until ) : '',
					)
				);
			} else {
				$subject = $text( 'email_waitlist_offer_subject', array( 'title' => $title ) );
				$intro   = $text( 'email_waitlist_open_intro', array( 'when' => $when ) );
			}
			$html = '';
			if ( class_exists( 'wp_easycart_email_design' ) ) {
				$html  = wp_easycart_email_design::get_open(
					array(
						'title'     => $subject,
						'preheader' => $intro,
					)
				);
				$html .= wp_easycart_email_design::get_section_start();
				$html .= wp_easycart_email_design::get_heading( esc_html( $subject ) );
				$name  = trim( (string) $entry->name );
				$html .= wp_easycart_email_design::get_paragraph( esc_html( '' !== $name ? $text( 'email_hello', array( 'name' => $name ) ) : $text( 'email_hello_anon' ) ) );
				$html .= wp_easycart_email_design::get_paragraph( esc_html( $intro ) );
				if ( '' !== $token && in_array( $kind, array( 'offer', 'open' ), true ) ) {
					$html .= wp_easycart_email_design::get_button_row( esc_url( 'offer' === $kind ? self::url( $token, 'book' ) : self::product_url( $entry ) ), esc_html( $text( 'email_waitlist_book' ) ) );
				}
				if ( '' !== $token ) {
					$html .= wp_easycart_email_design::get_paragraph( '<a href="' . esc_url( self::url( $token, 'leave' ) ) . '" style="' . esc_attr( wp_easycart_email_design::css( 'link' ) ) . '">' . esc_html( $text( 'email_waitlist_leave' ) ) . '</a>', array( 'tone' => 'muted' ) );
				}
				$html .= wp_easycart_email_design::get_section_end();
				$html .= wp_easycart_email_design::get_close();
			}
			/**
			 * A waitlist email ( PR 6b ).
			 *
			 * @since 6.0.8
			 * @param array  $built subject, html.
			 * @param object $entry The entry.
			 * @param string $kind  joined | offer | open.
			 * @param array  $args  token, until.
			 */
			return apply_filters(
				'wp_easycart_booking_waitlist_email',
				array(
					'subject' => $subject,
					'html'    => $html,
				),
				$entry,
				$kind,
				$args
			);
		}

		/**
		 * Send an email to the entry's address.
		 *
		 * @param object $entry Entry.
		 * @param string $kind  joined | offer | open.
		 * @param array  $args  token, until.
		 * @return bool
		 */
		public static function send( $entry, $kind, $args = array() ) {
			$to = sanitize_email( (string) $entry->email );
			if ( ! is_email( $to ) ) {
				return false;
			}
			$built = self::build( $entry, $kind, $args );
			if ( '' === $built['html'] ) {
				return false;
			}
			if ( class_exists( 'ec_email' ) && method_exists( 'ec_email', 'send' ) ) {
				return (bool) ec_email::send(
					$to,
					$built['subject'],
					$built['html'],
					array(
						'type'    => 'booking_waitlist_' . $kind,
						'channel' => 'order',
					)
				);
			}
			return (bool) wp_mail( $to, $built['subject'], $built['html'], array( 'Content-Type: text/html; charset=utf-8' ) );
		}

		/**
		 * The product's page ( mode all: the place is booked there ).
		 *
		 * @param object $entry Entry.
		 * @return string
		 */
		public static function product_url( $entry ) {
			$product = class_exists( 'wp_easycart_bookings' ) ? wp_easycart_bookings::product_row( (int) $entry->product_id ) : null;
			$url     = ( $product && function_exists( 'wp_easycart_store_post_link' ) && ! empty( $product->post_id ) ) ? wp_easycart_store_post_link( (int) $product->post_id ) : '';
			$url     = '' !== $url ? $url : home_url( '/' );
			return (int) $entry->session_id > 0 ? add_query_arg( 'wpec_session', (int) $entry->session_id, $url ) : $url;
		}

		/* ---------------------------------------------------------------- Privacy */

		/**
		 * Filter wp_privacy_personal_data_exporters.
		 *
		 * @param array $exporters Exporters.
		 * @return array
		 */
		public static function register_exporter( $exporters ) {
			$exporters['wp-easycart-booking-waitlists'] = array(
				'exporter_friendly_name' => __( 'WP EasyCart booking waitlists', 'wp-easycart' ),
				'callback'               => array( __CLASS__, 'export_personal_data' ),
			);
			return $exporters;
		}

		/**
		 * Filter wp_privacy_personal_data_erasers.
		 *
		 * @param array $erasers Erasers.
		 * @return array
		 */
		public static function register_eraser( $erasers ) {
			$erasers['wp-easycart-booking-waitlists'] = array(
				'eraser_friendly_name' => __( 'WP EasyCart booking waitlists', 'wp-easycart' ),
				'callback'             => array( __CLASS__, 'erase_personal_data' ),
			);
			return $erasers;
		}

		/**
		 * The waitlists an email joined.
		 *
		 * @param string $email Email.
		 * @param int    $page  Page ( 50 a page ).
		 * @return array data, done.
		 */
		public static function export_personal_data( $email, $page = 1 ) {
			global $wpdb;
			$data = array();
			if ( ! self::ready() || ! is_email( $email ) ) {
				return array(
					'data' => $data,
					'done' => true,
				);
			}
			$offset = max( 0, ( (int) $page - 1 ) * 50 );
			$rows   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_booking_waitlist WHERE email = %s ORDER BY waitlist_id LIMIT 51 OFFSET %d', $email, $offset ) );
			foreach ( array_slice( $rows, 0, 50 ) as $row ) {
				$data[] = array(
					'group_id'    => 'wp-easycart-booking-waitlists',
					'group_label' => __( 'Booking waitlists', 'wp-easycart' ),
					'item_id'     => 'booking-waitlist-' . (int) $row->waitlist_id,
					'data'        => array(
						array(
							'name'  => __( 'Waiting for', 'wp-easycart' ),
							'value' => self::title( $row ),
						),
						array(
							'name'  => __( 'When', 'wp-easycart' ),
							'value' => self::when_text( $row ),
						),
						array(
							'name'  => __( 'Name', 'wp-easycart' ),
							'value' => (string) $row->name,
						),
						array(
							'name'  => __( 'Status', 'wp-easycart' ),
							'value' => self::status_text( $row->status ),
						),
					),
				);
			}
			return array(
				'data' => $data,
				'done' => count( $rows ) <= 50,
			);
		}

		/**
		 * Remove an email's waitlist entries ( a place held for one is let go by WP EasyCart PRO's engine when its hold ends ).
		 *
		 * @param string $email Email.
		 * @param int    $page  Page.
		 * @return array items_removed, items_retained, messages, done.
		 */
		public static function erase_personal_data( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress's eraser signature.
			global $wpdb;
			$removed = 0;
			if ( self::ready() && is_email( $email ) ) {
				$removed = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ec_booking_waitlist WHERE email = %s', $email ) );
			}
			return array(
				'items_removed'  => $removed > 0,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}
	}

	wp_easycart_booking_waitlist::init();

endif;
