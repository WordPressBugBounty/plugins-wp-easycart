<?php
/**
 * Store-wide notes for buyers ( 6.0.7 ): one note the whole store prints once per order.
 *
 * A product has its own notes for buyers ( the product editor's Notes for buyers: ec_product.order_completed_note,
 * order_completed_email_note, order_completed_details_note ), printed by each product in the order. A store whose every product carries
 * the same note ( "Your downloads are in My Account" ) had to type it into each product, and an order of ten products printed it ten
 * times. These are the same three places for the whole store ( Settings › Documents › Notes for buyers ), each printed once, above the
 * products' own notes, on the orders its "Show on" choice picks: every order, orders with a download, orders that open a members-only
 * page, or orders that ship.
 *
 * Places: confirmation ( the order confirmation page, on wpeasycart_success_page_content_middle at 30, after the gift, checkout answers,
 * withdrawal button and the pages an order opens ), email ( the receipt email, before the products' notes ) and account ( the order's
 * page in My Account, under Your order ). The receipt and My Account templates call print_email() / print_account(); a store's copy of
 * those templates from before 6.0.7 gets the note from the hooks the templates already fire ( wp_easycart_document_email_links,
 * wpeasycart_order_detials_order_notes_after ), so it shows there too, once.
 *
 * Options: ec_option_store_note_<place> ( HTML, cleaned as the product notes are ) and ec_option_store_note_<place>_when
 * ( all | downloads | members | ships ). Shortcodes run as in a product note: through wp_easycart_buyer_notes::html() ( a store page such
 * as [ec_account] shows as a link to My Account, never the page itself ), with a small stand-in when that class is not loaded.
 *
 * @since 6.0.7
 * @package wp-easycart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_store_notes' ) ) :

	/**
	 * Store-wide notes for buyers.
	 *
	 * @since 6.0.7
	 */
	final class wp_easycart_store_notes {

		/**
		 * Where a note shows.
		 */
		const PLACES = array( 'confirmation', 'email', 'account' );

		/**
		 * Which orders a note shows on.
		 */
		const WHEN = array( 'all', 'downloads', 'members', 'ships' );

		/**
		 * Store pages a note never draws ( the account ones become a link ), for the stand-in.
		 */
		const PAGES = array( 'ec_store', 'ec_cart', 'ec_account', 'ec_account_login', 'ec_account_forgot', 'ec_account_register', 'ec_order_lookup', 'ec_withdrawal' );

		/**
		 * What each order holds, read once a request: order id => { downloads, ships, products }.
		 *
		 * @var array
		 */
		private static $facts = array();

		/**
		 * Notes printed by a template call and not yet claimed by the hook after it: "place:order" => true.
		 *
		 * @var array
		 */
		private static $printed = array();

		/**
		 * Hooks.
		 */
		public static function init() {
			add_action( 'wpeasycart_success_page_content_middle', array( __CLASS__, 'print_confirmation' ), 30, 2 );
			add_action( 'wpeasycart_order_detials_order_notes_after', array( __CLASS__, 'account_fallback' ), 10, 1 );
			add_action( 'wp_easycart_document_email_links', array( __CLASS__, 'email_fallback' ), 10, 2 );
		}

		/**
		 * A place's note option.
		 *
		 * @param string $place confirmation | email | account.
		 * @return string
		 */
		public static function option( $place ) {
			return 'ec_option_store_note_' . $place;
		}

		/**
		 * A place's "Show on" option.
		 *
		 * @param string $place confirmation | email | account.
		 * @return string
		 */
		public static function when_option( $place ) {
			return 'ec_option_store_note_' . $place . '_when';
		}

		/**
		 * The "Show on" choices, for the settings.
		 *
		 * @return array when => label.
		 */
		public static function choices() {
			return array(
				'all'       => __( 'Every order', 'wp-easycart' ),
				'downloads' => __( 'Orders with a download', 'wp-easycart' ),
				'members'   => __( 'Orders that open a members-only page', 'wp-easycart' ),
				'ships'     => __( 'Orders that ship', 'wp-easycart' ),
			);
		}

		/**
		 * A place's note as saved ( '' for none ).
		 *
		 * @param string $place confirmation | email | account.
		 * @return string
		 */
		public static function note( $place ) {
			if ( ! in_array( $place, self::PLACES, true ) ) {
				return '';
			}
			$note = (string) get_option( self::option( $place ), '' );
			/**
			 * Filters a store-wide note for buyers before it is printed.
			 *
			 * @since 6.0.7
			 * @param string $note  The note's HTML as saved.
			 * @param string $place confirmation | email | account.
			 */
			$note = (string) apply_filters( 'wp_easycart_store_note', $note, $place );
			return ( '' === trim( wp_strip_all_tags( $note, true ) ) && false === strpos( $note, '[' ) && false === stripos( $note, '<img' ) ) ? '' : $note;
		}

		/**
		 * Which orders a place's note shows on.
		 *
		 * @param string $place confirmation | email | account.
		 * @return string all | downloads | members | ships.
		 */
		public static function when( $place ) {
			$when = (string) get_option( self::when_option( $place ), 'all' );
			return in_array( $when, self::WHEN, true ) ? $when : 'all';
		}

		/**
		 * What an order holds: downloads, lines that ship, its products. One query an order and request.
		 *
		 * @param int $order_id Order.
		 * @return array { downloads: int, ships: int, products: int[] }
		 */
		public static function facts( $order_id ) {
			global $wpdb;
			$order_id = (int) $order_id;
			if ( ! isset( self::$facts[ $order_id ] ) ) {
				$rows = $order_id ? $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, is_download, is_shippable FROM ec_orderdetail WHERE order_id = %d', $order_id ) ) : array();
				$out  = array(
					'downloads' => 0,
					'ships'     => 0,
					'products'  => array(),
				);
				foreach ( (array) $rows as $row ) {
					$out['downloads'] += ! empty( $row->is_download ) ? 1 : 0;
					$out['ships']     += ! empty( $row->is_shippable ) ? 1 : 0;
					if ( (int) $row->product_id > 0 ) {
						$out['products'][] = (int) $row->product_id;
					}
				}
				$out['products']          = array_values( array_unique( $out['products'] ) );
				self::$facts[ $order_id ] = $out;
			}
			return self::$facts[ $order_id ];
		}

		/**
		 * Forgets what was read about orders ( tests ).
		 */
		public static function forget() {
			self::$facts   = array();
			self::$printed = array();
		}

		/**
		 * The order's id, from an ec_orderdisplay or a number.
		 *
		 * @param object|int $order Order.
		 * @return int
		 */
		private static function order_id( $order ) {
			if ( is_object( $order ) ) {
				return isset( $order->order_id ) ? (int) $order->order_id : 0;
			}
			return (int) $order;
		}

		/**
		 * Does the order open a members-only page: a Limit Access page one of its products unlocks, or its subscription's membership page.
		 *
		 * @param object|int $order Order.
		 * @param array      $facts facts().
		 * @return bool
		 */
		private static function opens_members_page( $order, $facts ) {
			if ( is_object( $order ) && method_exists( $order, 'has_membership_page' ) && $order->has_membership_page() ) {
				return true;
			}
			if ( ! empty( $facts['products'] ) && class_exists( 'wp_easycart_page_access' ) && method_exists( 'wp_easycart_page_access', 'pages_opened_by' ) ) {
				$pages = wp_easycart_page_access::pages_opened_by( $facts['products'] );
				return ! empty( $pages );
			}
			return false;
		}

		/**
		 * Does a place's note show for this order?
		 *
		 * @param object|int $order Order ( ec_orderdisplay or id ).
		 * @param string     $place confirmation | email | account.
		 * @return bool
		 */
		public static function applies( $order, $place ) {
			$order_id = self::order_id( $order );
			if ( ! $order_id || '' === self::note( $place ) ) {
				return false;
			}
			$when  = self::when( $place );
			$facts = self::facts( $order_id );
			if ( 'downloads' === $when ) {
				$show = $facts['downloads'] > 0;
			} elseif ( 'ships' === $when ) {
				$show = get_option( 'ec_option_use_shipping' ) && $facts['ships'] > 0;
			} elseif ( 'members' === $when ) {
				$show = self::opens_members_page( $order, $facts );
			} else {
				$show = true;
			}
			/**
			 * Filters whether a store-wide note for buyers shows for an order.
			 *
			 * @since 6.0.7
			 * @param bool   $show     Shown.
			 * @param int    $order_id Order.
			 * @param string $place    confirmation | email | account.
			 * @param string $when     all | downloads | members | ships.
			 */
			return (bool) apply_filters( 'wp_easycart_store_note_applies', $show, $order_id, $place, $when );
		}

		/**
		 * A place's note for an order as safe HTML, or '' when it does not show.
		 *
		 * @param object|int $order Order.
		 * @param string     $place confirmation | email | account.
		 * @return string
		 */
		public static function html( $order, $place ) {
			if ( ! self::applies( $order, $place ) ) {
				return '';
			}
			$note = self::note( $place );
			if ( class_exists( 'wp_easycart_buyer_notes' ) && method_exists( 'wp_easycart_buyer_notes', 'html' ) ) {
				$html = (string) wp_easycart_buyer_notes::html( $note, $place );
			} else {
				$html = self::stand_in( $note );
			}
			/**
			 * Filters a store-wide note for buyers as printed ( safe HTML ).
			 *
			 * @since 6.0.7
			 * @param string $html     The note.
			 * @param int    $order_id Order.
			 * @param string $place    confirmation | email | account.
			 */
			return trim( (string) apply_filters( 'wp_easycart_store_note_html', $html, self::order_id( $order ), $place ) );
		}

		/**
		 * The note's shortcodes run without WP EasyCart's buyer note rules: store pages never drawn ( the account ones a link to My
		 * Account ), the rest run.
		 *
		 * @param string $note Note.
		 * @return string Safe HTML.
		 */
		private static function stand_in( $note ) {
			$link = function_exists( 'wpeasycart_links' ) ? wpeasycart_links()->get_account_page() : '';
			$re   = '/' . get_shortcode_regex( self::PAGES ) . '/';
			$note = preg_replace_callback(
				$re,
				function ( $m ) use ( $link ) {
					if ( isset( $m[1], $m[6] ) && ( '[' === $m[1] && ']' === $m[6] ) ) {
						return substr( $m[0], 1, -1 ); // [[ec_account]] shows the shortcode itself.
					}
					return ( 0 === strpos( $m[2], 'ec_account' ) && '' !== $link ) ? '<a href="' . esc_url( $link ) . '">' . esc_html( wp_easycart_language()->get_text( 'account_navigation', 'account_navigation_home' ) ) . '</a>' : '';
				},
				$note
			);
			$html = do_shortcode( (string) $note );
			$html = str_replace( ']]>', ']]&gt;', $html );
			return function_exists( 'wp_easycart_escape_html' ) ? wp_easycart_escape_html( $html ) : wp_kses_post( $html );
		}

		/**
		 * The confirmation page's note ( wpeasycart_success_page_content_middle ).
		 *
		 * @param int    $order_id Order.
		 * @param object $order    ec_orderdisplay.
		 */
		public static function print_confirmation( $order_id, $order = null ) {
			$html = self::html( is_object( $order ) ? $order : (int) $order_id, 'confirmation' );
			if ( '' !== $html ) {
				echo '<div class="ec_store_note ec_store_note_confirmation">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() is escaped.
			}
		}

		/**
		 * The My Account order page's note, called by ec_account_order_details.php under Your order.
		 *
		 * @param object $order ec_orderdisplay.
		 */
		public static function print_account( $order ) {
			$order_id                                = self::order_id( $order );
			self::$printed[ 'account:' . $order_id ] = true;
			$html                                    = self::html( $order, 'account' );
			if ( '' !== $html ) {
				echo '<div class="ec_store_note ec_store_note_account">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() is escaped.
			}
		}

		/**
		 * For a store's copy of ec_account_order_details.php without print_account(): the note after the order's items, once.
		 *
		 * @param object $order ec_orderdisplay.
		 */
		public static function account_fallback( $order ) {
			$key = 'account:' . self::order_id( $order );
			if ( isset( self::$printed[ $key ] ) ) {
				unset( self::$printed[ $key ] );
				return;
			}
			self::print_account( $order );
			unset( self::$printed[ $key ] );
		}

		/**
		 * The receipt email's note, called by ec_cart_email_receipt.php before the products' notes, in the email's text style.
		 *
		 * @param int $order_id Order.
		 */
		public static function print_email( $order_id ) {
			$order_id                              = (int) $order_id;
			self::$printed[ 'email:' . $order_id ] = true;
			$html                                  = self::html( $order_id, 'email' );
			if ( '' !== $html && class_exists( 'wp_easycart_email_design' ) ) {
				wp_easycart_email_design::block( '<div style="' . esc_attr( wp_easycart_email_design::css( 'text' ) ) . '">' . $html . '</div>', array( 'top' => 16 ) );
			}
		}

		/**
		 * For a store's copy of ec_cart_email_receipt.php without print_email(): the note in the document links' place, once a receipt.
		 *
		 * @param string $email    receipt | shipping.
		 * @param int    $order_id Order.
		 */
		public static function email_fallback( $email, $order_id = 0 ) {
			if ( 'receipt' !== $email ) {
				return;
			}
			$key = 'email:' . (int) $order_id;
			if ( isset( self::$printed[ $key ] ) ) {
				unset( self::$printed[ $key ] );
				return;
			}
			self::print_email( $order_id );
			unset( self::$printed[ $key ] );
		}
	}

	wp_easycart_store_notes::init();

endif;
