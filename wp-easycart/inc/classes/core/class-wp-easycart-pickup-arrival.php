<?php
/**
 * I'm here ( 6.0.8, the restaurant orders plan's 4b ): a customer collecting a pickup order taps I'm here and says where they are
 * ( their car's colour, a parking spot ), and the order board shows they arrived; staff hand the order over.
 *
 * The link is signed for the order ( url(), key() ) and goes in the Ready for pickup and We're making your order emails, on the order
 * confirmation page and on the order's page in My Account. It opens a small page of its own ( ?wpec_here=<order>&k=<key>, drawn on
 * template_redirect with no theme, never cached or indexed ): the order's number, where to pick it up, how far along it is, and a box
 * for where they are. ec_order.arrived_at ( UTC, the first tap ) and ec_order.arrival_note keep it ( EC_UPGRADE_DB 152 ).
 *
 * A Pro feature: WP EasyCart PRO's order board answers wp_easycart_pickup_arrival_enabled while licensed, and Settings › Checkout ›
 * Pickup scheduling's "Let customers tell you they’re here" ( ec_option_pickup_arrival ) turns it off. Words are the documents
 * phrases pickup_here_*.
 *
 * @package wp-easycart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_pickup_arrival' ) ) :

	/**
	 * I'm here.
	 */
	final class wp_easycart_pickup_arrival {

		/** The database step that adds ec_order.arrived_at / arrival_note. */
		const DB = 152;

		/** Settings › Checkout › Pickup scheduling: '1' ( the default ) offers I'm here, '0' never. */
		const OPTION = 'ec_option_pickup_arrival';

		/** The page's query argument: the order id. */
		const QUERY = 'wpec_here';

		/** The order log entry. */
		const LOG = 'order-customer-arrived';

		/** The most characters a customer types about where they are. */
		const NOTE_MAX = 120;

		/** Taps an order takes in an hour. */
		const TRIES = 10;

		/** Hook the page, the buttons and the order screen. */
		public static function init() {
			add_action( 'template_redirect', array( __CLASS__, 'serve' ), 1 );
			add_action( 'wpeasycart_success_page_content_middle', array( __CLASS__, 'print_confirmation' ), 16, 2 );
			add_action( 'wpeasycart_order_detials_order_notes_after', array( __CLASS__, 'print_account' ), 6 );
			add_filter( 'wp_easycart_ecv2_order_flags', array( __CLASS__, 'order_flag' ), 20, 2 );
			add_filter( 'wp_easycart_admin_order_history_entry', array( __CLASS__, 'history_entry' ), 5, 3 );
		}

		/** The database has the columns. */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB && class_exists( 'wp_easycart_order_kitchen' );
		}

		/**
		 * Does the store offer I'm here?
		 *
		 * @param object|null $order The order, when asked about one.
		 * @return bool
		 */
		public static function enabled( $order = null ) {
			if ( ! self::ready() || '0' === (string) get_option( self::OPTION, '1' ) ) {
				return false;
			}
			/**
			 * I'm here works ( WP EasyCart PRO's order board answers it while licensed ).
			 *
			 * @since 6.0.8
			 * @param bool        $on    So far ( false ).
			 * @param object|null $order The order, when asked about one.
			 */
			return (bool) apply_filters( 'wp_easycart_pickup_arrival_enabled', false, $order );
		}

		/**
		 * The order, with is_approved, arrived_at and arrival_note.
		 *
		 * @param int $order_id Order.
		 * @return object|null
		 */
		public static function order( $order_id ) {
			global $wpdb;
			if ( (int) $order_id <= 0 ) {
				return null;
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ec_order.*, ec_orderstatus.is_approved FROM ec_order LEFT JOIN ec_orderstatus ON ( ec_orderstatus.status_id = ec_order.orderstatus_id ) WHERE ec_order.order_id = %d', (int) $order_id ) );
			return $row ? $row : null;
		}

		/**
		 * Where the order stands for the customer: waiting | preparing | ready | picked_up | closed.
		 *
		 * @param object $order An ec_order row.
		 * @return string
		 */
		public static function stage( $order ) {
			if ( ! is_object( $order ) || ! class_exists( 'wp_easycart_order_kitchen' ) ) {
				return 'closed';
			}
			$stage = wp_easycart_order_kitchen::stage( $order );
			return 'new' === $stage ? 'waiting' : $stage;
		}

		/**
		 * Is I'm here offered on the order now: on, a pickup order the kitchen makes, not yet picked up?
		 *
		 * @param object|int $order An ec_order row or id.
		 * @return bool
		 */
		public static function offered( $order ) {
			$row = is_object( $order ) ? $order : self::order( (int) $order );
			if ( ! $row || ! self::enabled( $row ) ) {
				return false;
			}
			return in_array( self::stage( $row ), array( 'waiting', 'preparing', 'ready' ), true );
		}

		/**
		 * The order's key: signed with the site's auth salt, so only the links the store sent open it.
		 *
		 * @param int $order_id Order.
		 * @return string 24 hex characters.
		 */
		public static function key( $order_id ) {
			return substr( hash_hmac( 'sha256', 'wpec-here|' . (int) $order_id, wp_salt( 'auth' ) ), 0, 24 );
		}

		/**
		 * The I'm here link for the order.
		 *
		 * @param int $order_id Order.
		 * @return string
		 */
		public static function url( $order_id ) {
			$url = add_query_arg(
				array(
					self::QUERY => (int) $order_id,
					'k'         => self::key( $order_id ),
				),
				home_url( '/' )
			);
			/**
			 * The I'm here link.
			 *
			 * @since 6.0.8
			 * @param string $url      Link.
			 * @param int    $order_id Order.
			 */
			return (string) apply_filters( 'wp_easycart_pickup_arrival_url', $url, (int) $order_id );
		}

		/**
		 * When the customer said they arrived ( 0 not yet ).
		 *
		 * @param object $order An ec_order row.
		 * @return int Timestamp.
		 */
		public static function arrived( $order ) {
			return ( is_object( $order ) && isset( $order->arrived_at ) && class_exists( 'wp_easycart_order_kitchen' ) ) ? wp_easycart_order_kitchen::utc( $order->arrived_at ) : 0;
		}

		/**
		 * Where they said they are ( '' none ).
		 *
		 * @param object $order An ec_order row.
		 * @return string
		 */
		public static function note( $order ) {
			return ( is_object( $order ) && isset( $order->arrival_note ) ) ? (string) $order->arrival_note : '';
		}

		/**
		 * What a customer typed, made safe to keep and show: one line of text, at most NOTE_MAX characters.
		 *
		 * @param string $note Typed.
		 * @return string
		 */
		public static function clean_note( $note ) {
			$note = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $note ) ) );
			return function_exists( 'mb_substr' ) ? mb_substr( $note, 0, self::NOTE_MAX ) : substr( $note, 0, self::NOTE_MAX );
		}

		/**
		 * The customer is here: keep when ( the first time ) and where they are.
		 *
		 * @param int    $order_id Order.
		 * @param string $note     Where they are.
		 * @param string $source   customer | staff.
		 * @return array|WP_Error first ( the first tap ), at, note.
		 */
		public static function mark( $order_id, $note = '', $source = 'customer' ) {
			global $wpdb;
			$row = self::order( $order_id );
			if ( ! $row || ! self::ready() ) {
				return new WP_Error( 'order', 'closed' );
			}
			$stage = self::stage( $row );
			if ( ! in_array( $stage, array( 'waiting', 'preparing', 'ready' ), true ) ) {
				return new WP_Error( 'stage', $stage );
			}
			$note  = self::clean_note( $note );
			$first = 0 === self::arrived( $row );
			if ( ! $first && self::note( $row ) === $note ) {
				return array(
					'first' => false,
					'at'    => self::arrived( $row ),
					'note'  => $note,
				);
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_order SET arrived_at = COALESCE( arrived_at, UTC_TIMESTAMP() ), arrival_note = %s WHERE order_id = %d', $note, (int) $order_id ) );
			$at = (int) wp_easycart_order_kitchen::utc( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT arrived_at FROM ec_order WHERE order_id = %d', (int) $order_id ) ) );
			if ( function_exists( 'wp_easycart_order_log' ) ) {
				wp_easycart_order_log(
					(int) $order_id,
					self::LOG,
					array(
						'note'   => $note,
						'first'  => $first ? 1 : 0,
						'source' => 'staff' === $source ? 'staff' : 'customer',
					)
				);
			}
			if ( class_exists( 'wp_easycart_cache' ) && method_exists( 'wp_easycart_cache', 'forget_order' ) ) {
				wp_easycart_cache::forget_order( (int) $order_id );
			}
			/**
			 * A customer said they are here to pick up their order.
			 *
			 * @since 6.0.8
			 * @param int    $order_id Order.
			 * @param string $note     Where they are ( '' none ).
			 * @param bool   $first    The first time ( else they changed where they are ).
			 * @param string $source   customer | staff.
			 */
			do_action( 'wp_easycart_pickup_arrived', (int) $order_id, $note, $first, $source );
			return array(
				'first' => $first,
				'at'    => $at,
				'note'  => $note,
			);
		}

		/*
		------------------------------------------------------------------ */
		/*
		Words                                                               */
		/* ------------------------------------------------------------------ */

		/**
		 * The English of every phrase, for a language file without it.
		 *
		 * @return array key => text.
		 */
		public static function phrases() {
			return array(
				'pickup_here_line'       => 'When you arrive, tap I’m here and tell us where you are.',
				'pickup_here_button'     => 'I’m here',
				'pickup_here_heading'    => 'Picking up order [order_id]',
				'pickup_here_waiting'    => 'We’ve got your order and will start on it soon.',
				'pickup_here_making'     => 'We’re making your order.',
				'pickup_here_ready'      => 'Your order is ready.',
				'pickup_here_where'      => 'Where are you?',
				'pickup_here_where_hint' => 'Your car’s colour and make, or your parking spot. You can leave this empty.',
				'pickup_here_update'     => 'Update where you are',
				'pickup_here_thanks'     => 'Thanks, we know you’re here. We’ll bring your order to you.',
				'pickup_here_since'      => 'You told us you arrived at [time].',
				'pickup_here_done'       => 'This order was picked up. Enjoy!',
				'pickup_here_closed'     => 'This order can’t be picked up.',
				'pickup_here_off'        => 'When you arrive, give your order number at the counter.',
				'pickup_here_busy'       => 'Too many tries. Wait a minute, then try again.',
				'pickup_here_link_bad'   => 'This link doesn’t work. Open the link in your order email again.',
			);
		}

		/**
		 * A phrase as HTML ( the store's words, else English ), tokens filled in ( escaped ).
		 *
		 * @param string $key     Phrase key.
		 * @param array  $replace token => plain text.
		 * @return string
		 */
		public static function text( $key, $replace = array() ) {
			$english = self::phrases();
			$default = isset( $english[ $key ] ) ? $english[ $key ] : $key;
			$text    = class_exists( 'wp_easycart_documents' ) ? wp_easycart_documents::text( $key, $default ) : esc_html( $default );
			foreach ( (array) $replace as $token => $value ) {
				$text = str_replace( '[' . $token . ']', esc_html( (string) $value ), $text );
			}
			return $text;
		}

		/*
		------------------------------------------------------------------ */
		/*
		The buttons                                                         */
		/* ------------------------------------------------------------------ */

		/**
		 * The I'm here line and button for the order confirmation page and My Account ( '' when not offered ).
		 *
		 * @param object|int $order An ec_order row, an order object with order_id, or an id.
		 * @return string
		 */
		public static function button_html( $order ) {
			$order_id = is_object( $order ) ? (int) ( isset( $order->order_id ) ? $order->order_id : 0 ) : (int) $order;
			$row      = $order_id > 0 ? self::order( $order_id ) : null;
			if ( ! $row || ! self::offered( $row ) ) {
				return '';
			}
			/* 6.0.8 ( Matt ): the page opens in a new tab, so this one stays; once the customer said they are here, the box says so, with
			   where they are and Update where you are. */
			$link = ' href="' . esc_url( self::url( $order_id ) ) . '" target="_blank" rel="noopener"';
			$at   = self::arrived( $row );
			if ( $at > 0 ) {
				$note  = self::note( $row );
				$html  = '<div class="ec_pickup_here is-here">';
				$html .= '<p class="ec_pickup_here_line">' . self::text( 'pickup_here_thanks' ) . '</p>';
				$html .= '<p class="ec_pickup_here_since">' . self::text( 'pickup_here_since', array( 'time' => wp_date( (string) get_option( 'time_format', 'g:i a' ), $at ) ) ) . '</p>';
				if ( '' !== $note ) {
					$html .= '<p class="ec_pickup_here_where"><span class="ec_pickup_here_where_text">' . esc_html( $note ) . '</span></p>';
				}
				$html .= '<a class="ec_pickup_here_button ec_pickup_here_change"' . $link . '>' . self::text( 'pickup_here_update' ) . '</a>';
				$html .= '</div>';
			} else {
				$html  = '<div class="ec_pickup_here">';
				$html .= '<p class="ec_pickup_here_line">' . self::text( 'pickup_here_line' ) . '</p>';
				$html .= '<a class="ec_pickup_here_button"' . $link . '>' . self::text( 'pickup_here_button' ) . '</a>';
				$html .= '</div>';
			}
			/**
			 * The I'm here button on the order confirmation page and in My Account.
			 *
			 * @since 6.0.8
			 * @param string $html     HTML.
			 * @param int    $order_id Order.
			 */
			return (string) apply_filters( 'wp_easycart_pickup_arrival_button', $html, $order_id );
		}

		/**
		 * Action wpeasycart_success_page_content_middle: the button on the order confirmation page.
		 *
		 * @param int    $order_id Order.
		 * @param object $order    The order display.
		 */
		public static function print_confirmation( $order_id = 0, $order = null ) {
			echo self::button_html( (int) $order_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
		}

		/**
		 * Action wpeasycart_order_detials_order_notes_after: the button on the order's page in My Account.
		 *
		 * @param object $order The order display.
		 */
		public static function print_account( $order = null ) {
			if ( is_object( $order ) && isset( $order->order_id ) ) {
				echo self::button_html( (int) $order->order_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
			}
		}

		/*
		------------------------------------------------------------------ */
		/*
		The order screen and its timeline                                   */
		/* ------------------------------------------------------------------ */

		/**
		 * Filter wp_easycart_ecv2_order_flags: "Customer is here" on an order not yet picked up.
		 *
		 * @param array  $flags Flags so far.
		 * @param object $order Order row.
		 * @return array
		 */
		public static function order_flag( $flags, $order ) {
			if ( ! self::ready() || ! is_object( $order ) || ! isset( $order->order_id ) ) {
				return $flags;
			}
			$row = ( isset( $order->arrived_at ) && property_exists( $order, 'is_approved' ) ) ? $order : self::order( (int) $order->order_id );
			$at  = self::arrived( $row );
			if ( $at <= 0 || ! in_array( self::stage( $row ), array( 'waiting', 'preparing', 'ready' ), true ) ) {
				return $flags;
			}
			$note = self::note( $row );
			/* translators: %s: time. */
			$when    = sprintf( __( 'They tapped I’m here at %s.', 'wp-easycart' ), wp_date( (string) get_option( 'time_format', 'g:i a' ), $at ) );
			$flags   = (array) $flags;
			$flags[] = array(
				'kind'   => 'arrived',
				'title'  => __( 'Customer is here', 'wp-easycart' ),
				'text'   => '' !== $note ? $note . ' · ' . $when : $when,
				'tone'   => 'yellow',
				'icon'   => 'location',
				'review' => false,
			);
			return $flags;
		}

		/**
		 * Filter wp_easycart_admin_order_history_entry ( WP EasyCart PRO's order timeline ): the customer arrived.
		 *
		 * @param array|null $entry Entry so far.
		 * @param string     $key   Order log key.
		 * @param array      $meta  Meta by key.
		 * @return array|null
		 */
		public static function history_entry( $entry, $key = '', $meta = array() ) {
			if ( null !== $entry || self::LOG !== (string) $key ) {
				return $entry;
			}
			$meta = is_array( $meta ) ? $meta : array();
			$note = isset( $meta['note'] ) ? trim( (string) $meta['note'] ) : '';
			return array(
				'title'    => ( isset( $meta['first'] ) && '0' === (string) $meta['first'] ) ? __( 'The customer changed where they are', 'wp-easycart' ) : __( 'The customer tapped I’m here', 'wp-easycart' ),
				'subtitle' => esc_html( $note ),
				'icon'     => 'dashicons-location',
				'category' => 'fulfillment',
			);
		}

		/*
		------------------------------------------------------------------ */
		/*
		The page                                                            */
		/* ------------------------------------------------------------------ */

		/**
		 * Action template_redirect: ?wpec_here=<order>&k=<key> draws the I'm here page, and its form posts here.
		 */
		public static function serve() {
			if ( ! isset( $_GET[ self::QUERY ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the signed key is checked below.
				return;
			}
			$order_id = absint( wp_unslash( $_GET[ self::QUERY ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the signed key is checked below.
			$key      = isset( $_GET['k'] ) ? sanitize_text_field( wp_unslash( $_GET['k'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the signed key.
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'Referrer-Policy: no-referrer' );
			$answer = self::request( $order_id, $key, isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get', $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- request() checks the nonce.
			if ( ! empty( $answer['redirect'] ) ) {
				wp_safe_redirect( $answer['redirect'], 303 );
				exit;
			}
			status_header( isset( $answer['status'] ) ? (int) $answer['status'] : 200 );
			header( 'Content-Type: text/html; charset=utf-8' );
			echo $answer['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- page_html() escapes.
			exit;
		}

		/**
		 * What a request to the page gets ( testable: no headers, no exit ).
		 *
		 * @param int    $order_id Order.
		 * @param string $key      The link's key.
		 * @param string $method   get | post.
		 * @param array  $post     Posted fields ( slashed ).
		 * @return array html, status, or redirect.
		 */
		public static function request( $order_id, $key, $method = 'get', $post = array() ) {
			$row = ( $order_id > 0 && '' !== $key && hash_equals( self::key( $order_id ), (string) $key ) ) ? self::order( $order_id ) : null;
			if ( ! $row ) {
				return array(
					'status' => 404,
					'html'   => self::page_html( null, 'link_bad' ),
				);
			}
			$state = 'form';
			if ( 'post' === $method && isset( $post['wpec_here_submit'] ) ) {
				$nonce = isset( $post['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $post['_wpnonce'] ) ) : '';
				if ( ! wp_verify_nonce( $nonce, 'wpec-here-' . (int) $order_id ) ) {
					return array( 'redirect' => self::url( $order_id ) );
				}
				if ( ! self::offered( $row ) ) {
					return array( 'redirect' => self::url( $order_id ) );
				}
				$tries = (int) get_transient( 'wpec_here_tries_' . (int) $order_id );
				if ( $tries >= self::TRIES ) {
					$state = 'busy';
				} else {
					set_transient( 'wpec_here_tries_' . (int) $order_id, $tries + 1, HOUR_IN_SECONDS );
					$mark = self::mark( (int) $order_id, isset( $post['wpec_here_note'] ) ? wp_unslash( $post['wpec_here_note'] ) : '' );
					if ( ! is_wp_error( $mark ) ) {
						return array( 'redirect' => self::url( $order_id ) );
					}
				}
				$row = self::order( $order_id );
			}
			return array(
				'status' => 200,
				'html'   => self::page_html( $row, $state ),
			);
		}

		/**
		 * The page's colour for buttons: the store's main colour, with words that read on it.
		 *
		 * @return array background, text.
		 */
		private static function colors() {
			$main = sanitize_hex_color( (string) get_option( 'ec_option_details_main_color', '#222222' ) );
			$main = $main ? $main : '#222222';
			$hex  = ltrim( $main, '#' );
			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}
			$lin = array();
			foreach ( array( 0, 2, 4 ) as $i ) {
				$c     = hexdec( substr( $hex, $i, 2 ) ) / 255;
				$lin[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			}
			$lum = 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
			return array( $main, $lum > 0.179 ? '#111111' : '#ffffff' );
		}

		/**
		 * The page's HTML.
		 *
		 * @param object|null $row   The order ( null: the link is wrong ).
		 * @param string      $state form | busy | link_bad.
		 * @return string
		 */
		public static function page_html( $row, $state = 'form' ) {
			$store           = class_exists( 'wp_easycart_business' ) && method_exists( 'wp_easycart_business', 'name' ) ? trim( (string) wp_easycart_business::name() ) : '';
			$store           = '' !== $store ? $store : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
			list( $bg, $fg ) = self::colors();
			$body            = '';
			$title           = $store;
			if ( ! $row ) {
				$body .= '<p class="note is-bad">' . self::text( 'pickup_here_link_bad' ) . '</p>';
			} else {
				$order_id = (int) $row->order_id;
				$title    = wp_strip_all_tags( self::text( 'pickup_here_heading', array( 'order_id' => '#' . $order_id ) ) );
				$stage    = self::stage( $row );
				$body    .= '<h1>' . self::text( 'pickup_here_heading', array( 'order_id' => '#' . $order_id ) ) . '</h1>';
				$status   = array(
					'waiting'   => 'pickup_here_waiting',
					'preparing' => 'pickup_here_making',
					'ready'     => 'pickup_here_ready',
				);
				if ( isset( $status[ $stage ] ) ) {
					$body .= '<p class="stage is-' . esc_attr( $stage ) . '"><span class="dot" aria-hidden="true"></span>' . self::text( $status[ $stage ] ) . '</p>';
				}
				$location = class_exists( 'wp_easycart_order_pickup' ) ? wp_easycart_order_pickup::location( $row ) : null;
				if ( $location ) {
					$body   .= '<div class="where">';
					$body   .= '<strong>' . esc_html( (string) $location->location_label ) . '</strong>';
					$address = wp_easycart_order_pickup::address_text( $location );
					if ( '' !== $address ) {
						$body .= '<br />' . esc_html( $address );
					}
					$phone = isset( $location->phone ) ? trim( (string) $location->phone ) : '';
					if ( '' !== $phone ) {
						$body .= '<br /><a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>';
					}
					$body .= '</div>';
				}
				if ( 'picked_up' === $stage ) {
					$body .= '<p class="note is-ok">' . self::text( 'pickup_here_done' ) . '</p>';
				} elseif ( 'closed' === $stage ) {
					$body .= '<p class="note">' . self::text( 'pickup_here_closed' ) . '</p>';
				} elseif ( ! self::enabled( $row ) ) {
					$body .= '<p class="note">' . self::text( 'pickup_here_off' ) . '</p>';
				} else {
					$at   = self::arrived( $row );
					$note = self::note( $row );
					/* 6.0.8 ( Matt ): once the customer said they are here, the page shows what they told us, with Update where you are
					   folding the form away ( open again after Too many tries ). */
					if ( $at > 0 ) {
						$body .= '<div class="note is-ok" role="status"><p>' . self::text( 'pickup_here_thanks' ) . '</p>';
						$body .= '<p class="small">' . self::text( 'pickup_here_since', array( 'time' => wp_date( (string) get_option( 'time_format', 'g:i a' ), $at ) ) ) . '</p>';
						if ( '' !== $note ) {
							$body .= '<p class="spot"><span class="pin" aria-hidden="true"></span><span class="spot-text">' . esc_html( $note ) . '</span></p>';
						}
						$body .= '</div>';
					}
					if ( 'busy' === $state ) {
						$body .= '<p class="note is-bad" role="alert">' . self::text( 'pickup_here_busy' ) . '</p>';
					}
					$form  = '<form method="post" action="' . esc_url( self::url( $order_id ) ) . '">';
					$form .= '<label for="wpec_here_note">' . self::text( 'pickup_here_where' ) . '</label>';
					$form .= '<input type="text" id="wpec_here_note" name="wpec_here_note" maxlength="' . (int) self::NOTE_MAX . '" autocomplete="off" value="' . esc_attr( $note ) . '" aria-describedby="wpec_here_hint" />';
					$form .= '<p class="hint" id="wpec_here_hint">' . self::text( 'pickup_here_where_hint' ) . '</p>';
					$form .= '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'wpec-here-' . $order_id ) ) . '" />';
					$form .= '<button type="submit" name="wpec_here_submit" value="1">' . ( $at > 0 ? self::text( 'pickup_here_update' ) : self::text( 'pickup_here_button' ) ) . '</button>';
					$form .= '</form>';
					$body .= $at > 0 ? '<details class="change"' . ( 'busy' === $state ? ' open' : '' ) . '><summary>' . self::text( 'pickup_here_update' ) . '</summary>' . $form . '</details>' : $form;
				}
			}
			$css   = 'html{background:#f4f5f7}body{margin:0;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1d2027}';
			$css  .= 'main{max-width:440px;margin:0 auto;padding:24px 16px 40px}.store{font-size:14px;color:#5b616e;margin:0 0 12px}';
			$css  .= '.card{background:#fff;border:1px solid #dfe2e8;border-radius:14px;padding:20px}h1{font-size:22px;line-height:1.25;margin:0 0 10px}';
			$css  .= '.stage{margin:0 0 14px;font-weight:600;display:flex;align-items:flex-start;gap:8px}.dot{width:10px;height:10px;margin-top:.45em;border-radius:50%;background:#9aa1ad;flex:none}';
			$css  .= '.stage.is-preparing .dot{background:#d99a06}.stage.is-ready .dot{background:#1f9d55}';
			$css  .= '.where{background:#f4f5f7;border-radius:10px;padding:12px 14px;margin:0 0 16px;font-size:15px}.where a{color:inherit}';
			$css  .= '.note{margin:0 0 16px;padding:12px 14px;border-radius:10px;background:#eef0f4}.note p{margin:0}.note.is-ok{background:#e3f5ea;color:#14532d}.note.is-bad{background:#fde8e8;color:#8a1c1c}.small{font-size:14px;margin-top:4px!important}';
			$css  .= 'label{display:block;font-weight:600;margin:0 0 6px}input[type=text]{box-sizing:border-box;width:100%;font:inherit;font-size:16px;padding:12px;border:1px solid #c5cad3;border-radius:10px;min-height:48px}';
			$css  .= 'input[type=text]:focus{outline:2px solid ' . esc_attr( $bg ) . ';outline-offset:1px}.hint{font-size:14px;color:#5b616e;margin:6px 0 16px}';
			$css  .= 'button{width:100%;min-height:52px;border:0;border-radius:12px;background:' . esc_attr( $bg ) . ';color:' . esc_attr( $fg ) . ';font:inherit;font-size:18px;font-weight:700;cursor:pointer}';
			$css  .= 'button:focus-visible{outline:3px solid #1d2027;outline-offset:2px}';
			$pin   = 'data:image/svg+xml,' . rawurlencode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>' );
			$css  .= '.spot{display:flex;align-items:center;gap:8px;width:fit-content;max-width:100%;box-sizing:border-box;margin:10px 0 0!important;padding:8px 14px;border-radius:999px;background:#fff;color:#14532d;font-weight:600}';
			$css  .= '.pin{flex:none;width:16px;height:16px;background:currentColor;-webkit-mask:url("' . $pin . '") center/contain no-repeat;mask:url("' . $pin . '") center/contain no-repeat}.spot-text{overflow-wrap:anywhere}';
			$css  .= 'details.change{margin:0}summary{display:flex;align-items:center;justify-content:center;min-height:48px;box-sizing:border-box;padding:0 16px;border:1px solid #c5cad3;border-radius:12px;background:#fff;font-weight:600;cursor:pointer;list-style:none}';
			$css  .= 'summary::-webkit-details-marker{display:none}details[open] summary{margin-bottom:16px}summary:focus-visible{outline:3px solid #1d2027;outline-offset:2px}';
			$html  = '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8" />';
			$html .= '<meta name="viewport" content="width=device-width, initial-scale=1" /><meta name="robots" content="noindex, nofollow" />';
			$html .= '<title>' . esc_html( $title ) . '</title><style>' . $css . '</style></head><body><main>';
			$html .= '<p class="store">' . esc_html( $store ) . '</p><div class="card">' . $body . '</div>';
			$html .= '</main></body></html>';
			/**
			 * The I'm here page.
			 *
			 * @since 6.0.8
			 * @param string      $html  HTML.
			 * @param object|null $row   The order ( null: a wrong link ).
			 * @param string      $state form | busy | link_bad.
			 */
			return (string) apply_filters( 'wp_easycart_pickup_arrival_page', $html, $row, $state );
		}
	}

	wp_easycart_pickup_arrival::init();

endif;
