<?php
/**
 * Notes for buyers ( 6.0.7 ): a product's notes shown after it is bought.
 *
 * A product has three ( the product editor's Notes for buyers ): one on the order confirmation page ( ec_product.order_completed_note ),
 * one in the order emails ( order_completed_email_note ) and one with the order in My Account ( order_completed_details_note ). Each
 * ran do_shortcode() on whatever the store typed, so a customer who put [ec_account] in all three ( "You can access your files through
 * your account. [ec_account]" ) got the whole account page drawn inside the order's page in My Account: with cache prevention its
 * loading outline, which loads the order again, with the note again, so it never finished. The confirmation page drew an account page
 * inside the cart, and the email the account page of whoever sent it ( a store manager resending a receipt ).
 *
 * A note is text for one order, so WP EasyCart's shortcodes that draw a whole page ( the store, cart, account and its forms, the order
 * lookup and withdrawal pages ) never run in one: [ec_account] and its forms show as a link to My Account ( what the store meant ), the
 * others are left out. An email has none of the store's scripts or styles, so in an email the storefront shortcodes ( product grids, add
 * to cart, the cart icon, search ) are left out too. Every other shortcode still runs. They are taken out before do_shortcode() ( so
 * the same happens in a request where WP EasyCart registered no shortcodes, such as a receipt sent from wp-admin ), and once more for
 * any that another shortcode's output brings in ( a saved block or template drawn by its shortcode ), through pre_do_shortcode_tag.
 *
 * Several products of one order with the same note show it once. The product editor names what a note holds that will not run
 * ( wp_easycart_admin_details_products_v2::print_note_shortcodes() ).
 *
 * @since 6.0.7
 * @package wp-easycart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_buyer_notes' ) ) :

	/**
	 * A product's notes for buyers, printed for an order.
	 *
	 * @since 6.0.7
	 */
	final class wp_easycart_buyer_notes {

		/**
		 * Where each note shows => its ec_product column.
		 */
		const COLUMNS = array(
			'confirmation' => 'order_completed_note',
			'email'        => 'order_completed_email_note',
			'account'      => 'order_completed_details_note',
		);

		/**
		 * Shortcodes that draw a whole store page: never run in a note.
		 */
		const PAGES = array( 'ec_store', 'ec_cart', 'ec_account', 'ec_account_login', 'ec_account_forgot', 'ec_account_register', 'ec_order_lookup', 'ec_withdrawal' );

		/**
		 * The page shortcodes shown as a link to My Account.
		 */
		const ACCOUNT = array( 'ec_account', 'ec_account_login', 'ec_account_forgot', 'ec_account_register' );

		/**
		 * Storefront shortcodes that need the store page's scripts and styles: left out of an email's note.
		 */
		const STOREFRONT = array(
			'ec_product',
			'ec_addtocart',
			'ec_cartdisplay',
			'ec_cart_count',
			'ec_cart_icon',
			'ec_store_table',
			'ec_category_view',
			'ec_categories',
			'ec_search',
			'ec_plan_table',
			'ec_product_details_images',
			'ec_product_details_price',
			'ec_product_details_title',
			'ec_product_details_breadcrumbs',
			'ec_product_details_rating',
			'ec_product_details_stock',
			'ec_product_details_description',
			'ec_product_details_specifications',
			'ec_product_details_customer_reviews',
			'ec_product_details_short_description',
			'ec_product_details_social',
			'ec_product_details_manufacturer',
			'ec_product_details_category',
			'ec_product_details_meta',
			'ec_product_details_featured_products',
			'ec_product_details_addtocart',
			'ec_product_details_tabs',
			'ec_product_details_sku',
		);

		/**
		 * Storefront shortcodes that run in a product section of the store's own ( 6.0.9 ): they draw nothing of the product the page
		 * shows, so they can't draw the page inside itself. An email still leaves them out.
		 */
		const SECTION_RUNS = array( 'ec_plan_table', 'ec_search', 'ec_categories', 'ec_cart_count', 'ec_cart_icon' );

		/**
		 * The contexts of the notes being drawn ( the last one is drawing now ).
		 *
		 * @var string[]
		 */
		private static $drawing = array();

		/**
		 * The shortcodes that do not run in a note shown in this context. An email leaves out the storefront's too, and a product section
		 * of the store's own ( 6.0.9, wp_easycart_product_sections ) those that draw a product ( a product block there would draw the page
		 * inside itself ): every storefront shortcode but self::SECTION_RUNS.
		 *
		 * @param string $context confirmation | email | account | section.
		 * @return string[]
		 */
		public static function blocked( $context ) {
			if ( 'email' === $context ) {
				$tags = array_merge( self::PAGES, self::STOREFRONT );
			} elseif ( 'section' === $context ) {
				$tags = array_merge( self::PAGES, array_diff( self::STOREFRONT, self::SECTION_RUNS ) );
			} else {
				$tags = self::PAGES;
			}
			/**
			 * Filters the shortcodes that do not run in a product's note for buyers. One of self::ACCOUNT becomes a link to My Account,
			 * any other is left out.
			 *
			 * @since 6.0.7
			 *
			 * @param string[] $tags    Shortcode names.
			 * @param string   $context confirmation | email | account | section ( 6.0.9: a product section of the store's own ).
			 */
			$tags  = apply_filters( 'wp_easycart_buyer_note_blocked_shortcodes', $tags, $context );
			$clean = array();
			foreach ( (array) $tags as $tag ) {
				if ( is_string( $tag ) && preg_match( '/^[\w-]+$/', $tag ) ) {
					$clean[] = $tag;
				}
			}
			return array_values( array_unique( $clean ) );
		}

		/**
		 * The notes of an order's products, in the order's line order, each different note once.
		 *
		 * @param int    $order_id Order.
		 * @param string $context  confirmation | email | account.
		 * @return string[] The notes as saved ( slashes taken off ).
		 */
		public static function for_order( $order_id, $context ) {
			global $wpdb;
			$columns = self::COLUMNS;
			if ( ! isset( $columns[ $context ] ) || (int) $order_id <= 0 ) {
				return array();
			}
			$column = $columns[ $context ];
			$rows   = $wpdb->get_col( $wpdb->prepare( 'SELECT ec_product.' . $column . ' FROM ec_orderdetail INNER JOIN ec_product ON ec_product.product_id = ec_orderdetail.product_id WHERE ec_orderdetail.order_id = %d ORDER BY ec_orderdetail.orderdetail_id', (int) $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the column is one of self::COLUMNS.
			$notes  = array();
			foreach ( (array) $rows as $row ) {
				$note = stripslashes( (string) $row );
				if ( '' === trim( $note ) ) {
					continue;
				}
				$notes[ md5( trim( $note ) ) ] = $note;
			}
			return array_values( $notes );
		}

		/**
		 * Prints an order's notes for one place.
		 *
		 * @param int    $order_id Order.
		 * @param string $context  confirmation | email | account.
		 */
		public static function print_order( $order_id, $context ) {
			foreach ( self::for_order( $order_id, $context ) as $note ) {
				echo self::html( $note, $context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by wp_easycart_escape_html() in html().
			}
		}

		/**
		 * One note as HTML: shortcodes run, but not the ones blocked() names.
		 *
		 * @param string $note    The note as saved ( slashes taken off ).
		 * @param string $context confirmation | email | account.
		 * @return string Escaped HTML.
		 */
		public static function html( $note, $context ) {
			$content = self::run(
				$context,
				function () use ( $note, $context ) {
					return do_shortcode( self::strip( $note, $context ) );
				}
			);
			$content = str_replace( ']]>', ']]&gt;', $content );
			return wp_easycart_escape_html( $content );
		}

		/**
		 * Draws something for this context ( 6.0.9 ): while $draw runs, a shortcode blocked() names shows its stand-in, however deep it
		 * is run ( another shortcode's output, a block, an Elementor widget ). Call strip() on content drawn from text first: it also
		 * catches shortcodes WordPress has not registered here, such as the store's in an email sent from wp-admin.
		 *
		 * @param string   $context confirmation | email | account | section.
		 * @param callable $draw    Returns the HTML.
		 * @return string What $draw returned.
		 */
		public static function run( $context, $draw ) {
			self::$drawing[] = (string) $context;
			if ( 1 === count( self::$drawing ) ) {
				add_filter( 'pre_do_shortcode_tag', array( __CLASS__, 'stand_in' ), 1, 2 );
			}
			try {
				$content = (string) call_user_func( $draw );
			} finally {
				array_pop( self::$drawing );
				if ( empty( self::$drawing ) ) {
					remove_filter( 'pre_do_shortcode_tag', array( __CLASS__, 'stand_in' ), 1 );
				}
			}
			return $content;
		}

		/**
		 * Text with every shortcode blocked() names put in its stand-in's place ( 6.0.9, from html() ). An escaped one, [[ec_account]],
		 * stays for do_shortcode() to print as text. Call it inside run(), so the stand-in filter knows the context.
		 *
		 * @param string $note    The text.
		 * @param string $context confirmation | email | account | section.
		 * @return string
		 */
		public static function strip( $note, $context ) {
			$tags = self::blocked( $context );
			if ( empty( $tags ) ) {
				return (string) $note;
			}
			$replaced = preg_replace_callback( '/' . get_shortcode_regex( $tags ) . '/', array( __CLASS__, 'replace_match' ), (string) $note );
			return null === $replaced ? (string) $note : $replaced;
		}

		/**
		 * The blocked shortcodes a note holds ( for the product editor's notice ).
		 *
		 * @param string $note    A note.
		 * @param string $context confirmation | email | account.
		 * @return string[] Shortcode names, each once.
		 */
		public static function found( $note, $context ) {
			$tags = self::blocked( $context );
			if ( empty( $tags ) || ! preg_match_all( '/' . get_shortcode_regex( $tags ) . '/', (string) $note, $matches, PREG_SET_ORDER ) ) {
				return array();
			}
			$found = array();
			foreach ( $matches as $m ) {
				if ( '[' !== $m[1] || ']' !== $m[6] ) {
					$found[] = $m[2];
				}
			}
			return array_values( array_unique( $found ) );
		}

		/**
		 * What a blocked shortcode shows in place of itself: a link to My Account for the account page and its forms, else nothing.
		 *
		 * @param string $tag Shortcode name.
		 * @return string HTML.
		 */
		public static function stand_in_html( $tag ) {
			$html = '';
			if ( in_array( $tag, self::ACCOUNT, true ) && function_exists( 'wpeasycart_links' ) ) {
				$url = wpeasycart_links()->get_account_page();
				if ( is_string( $url ) && '' !== $url ) {
					$html = '<a href="' . esc_url( $url ) . '" class="ec_buyer_note_account_link">' . esc_html( wp_easycart_language()->get_text( 'account_navigation', 'account_navigation_home' ) ) . '</a>';
				}
			}
			/**
			 * Filters what a shortcode that does not run in a note for buyers shows in its place.
			 *
			 * @since 6.0.7
			 *
			 * @param string $html    HTML; '' leaves it out.
			 * @param string $tag     Shortcode name.
			 * @param string $context confirmation | email | account.
			 */
			return (string) apply_filters( 'wp_easycart_buyer_note_stand_in', $html, $tag, (string) end( self::$drawing ) );
		}

		/**
		 * Callback of preg_replace_callback(): one shortcode get_shortcode_regex() matched. An escaped one ( [[ec_account]] ) stays for
		 * do_shortcode() to print as text.
		 *
		 * @param array $m The match.
		 * @return string
		 */
		public static function replace_match( $m ) {
			if ( '[' === $m[1] && ']' === $m[6] ) {
				return $m[0];
			}
			return self::stand_in_html( $m[2] );
		}

		/**
		 * Filter pre_do_shortcode_tag, while a note is drawn: a blocked shortcode that another shortcode's output brought in.
		 *
		 * @param false|string $output What the shortcode prints ( false: run it ).
		 * @param string       $tag    Shortcode name.
		 * @return false|string
		 */
		public static function stand_in( $output, $tag ) {
			if ( empty( self::$drawing ) || ! in_array( $tag, self::blocked( (string) end( self::$drawing ) ), true ) ) {
				return $output;
			}
			return self::stand_in_html( $tag );
		}
	}

endif;
