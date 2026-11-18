<?php
/**
 * Sold out here ( 6.0.8, the restaurant orders plan's 3c, D13 ): staff mark an item sold out at one location, for today ( it ends at
 * the location's next opening ) or until they turn it back on. The store page greys it as "Sold out at Easton", add to cart refuses it
 * and checkout refuses a cart that still has it for that location. It never changes the product's stock count: a sold-out mark is a row
 * of its own ( ec_sold_out, EC_UPGRADE_DB 150 ), one a product and location ( location 0: a store without locations ).
 *
 * WP EasyCart PRO's order board ( its Menu ) and product editor mark items; this class keeps the marks and answers the storefront and
 * checkout. Items first; choices ( oat milk ) come later.
 *
 * @package wp-easycart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_sold_out' ) ) :

	/**
	 * Sold out here.
	 */
	class wp_easycart_sold_out {

		/** The database step that made ec_sold_out. */
		const DB = 150;

		/** Whether any mark may be live: '' none, 'on' a mark that lasts until turned back on, else the last mark's end ( a timestamp ). */
		const IN_USE = 'wp_easycart_sold_out_in_use';

		/** The last changes ( newest first ): product, location, length, until, by, at. */
		const LOG = 'wp_easycart_sold_out_log';

		/** How long a mark lasts: today ( until the location's next opening ) or off ( until someone turns it back on ). */
		const LENGTHS = array( 'today', 'off' );

		/**
		 * The live marks, kept for the request: product_id => location_id => mark ( until: a timestamp, 0 until turned back on; by; at ).
		 *
		 * @var array|null
		 */
		private static $rows = null;

		/**
		 * Labels kept for the request: product_id => text.
		 *
		 * @var array
		 */
		private static $labels = array();

		/**
		 * The database has ec_sold_out.
		 *
		 * @return bool
		 */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB;
		}

		/** Read the marks again ( after a change ). */
		public static function forget() {
			self::$rows   = null;
			self::$labels = array();
		}

		/**
		 * Now, as a timestamp ( wp_easycart_pickup::now(), which tests can move ).
		 *
		 * @return int
		 */
		public static function now() {
			return class_exists( 'wp_easycart_pickup' ) ? wp_easycart_pickup::now()->getTimestamp() : time();
		}

		/**
		 * Whether a mark may be live, without a query ( a store that never marks an item reads nothing ).
		 *
		 * @return bool
		 */
		public static function in_use() {
			if ( ! self::ready() ) {
				return false;
			}
			$value = (string) get_option( self::IN_USE, '' );
			if ( '' === $value ) {
				return false;
			}
			return 'on' === $value || (int) $value > self::now();
		}

		/**
		 * The live marks.
		 *
		 * @return array product_id => location_id => array( until, by, at )
		 */
		public static function rows() {
			if ( null !== self::$rows ) {
				return self::$rows;
			}
			self::$rows = array();
			if ( ! self::in_use() ) {
				return self::$rows;
			}
			global $wpdb;
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, location_id, until_at, set_by, set_at FROM ec_sold_out WHERE until_at IS NULL OR until_at > %s', gmdate( 'Y-m-d H:i:s', self::now() ) ) );
			foreach ( (array) $rows as $row ) {
				self::$rows[ (int) $row->product_id ][ (int) $row->location_id ] = array(
					'until' => ( null === $row->until_at || '' === (string) $row->until_at ) ? 0 : (int) strtotime( $row->until_at . ' UTC' ),
					'by'    => (string) $row->set_by,
					'at'    => ( null === $row->set_at || '' === (string) $row->set_at ) ? 0 : (int) strtotime( $row->set_at . ' UTC' ),
				);
			}
			return self::$rows;
		}

		/**
		 * Whether locations are on ( marks are per location ) or off ( one mark for the store, location 0 ).
		 *
		 * @return bool
		 */
		public static function per_location() {
			return class_exists( 'wp_easycart_locations' ) && wp_easycart_locations::enabled();
		}

		/**
		 * A product's live mark at a location, or null.
		 *
		 * @param int $product_id  The product.
		 * @param int $location_id The location ( 0: the store without locations ).
		 * @return array|null until ( 0: until turned back on ), by, at.
		 */
		public static function mark_of( $product_id, $location_id ) {
			$rows = self::rows();
			return isset( $rows[ (int) $product_id ][ (int) $location_id ] ) ? $rows[ (int) $product_id ][ (int) $location_id ] : null;
		}

		/**
		 * A product's live marks.
		 *
		 * @param int $product_id The product.
		 * @return array location_id => mark
		 */
		public static function for_product( $product_id ) {
			$rows = self::rows();
			return isset( $rows[ (int) $product_id ] ) ? $rows[ (int) $product_id ] : array();
		}

		/**
		 * The products sold out at a location now.
		 *
		 * @param int $location_id The location ( 0: the store without locations ).
		 * @return array product_id => mark
		 */
		public static function for_location( $location_id ) {
			$out = array();
			foreach ( self::rows() as $product_id => $marks ) {
				if ( isset( $marks[ (int) $location_id ] ) ) {
					$out[ (int) $product_id ] = $marks[ (int) $location_id ];
				}
			}
			return $out;
		}

		/**
		 * The locations a product can be picked up at: the locations it is linked to, else every open location ( a product linked to
		 * no location fits every location ).
		 *
		 * @param int $product_id The product.
		 * @return int[]
		 */
		public static function product_location_ids( $product_id ) {
			if ( ! self::per_location() ) {
				return array( 0 );
			}
			$at = wp_easycart_locations::product_locations( array( (int) $product_id ) );
			$at = isset( $at[ (int) $product_id ] ) ? $at[ (int) $product_id ] : array();
			return $at ? wp_easycart_locations::open_ids( $at ) : wp_easycart_locations::open_ids( wp_easycart_locations::all_ids() );
		}

		/**
		 * Is the product sold out where this shopper picks up? Without locations, the store's mark; with them, the chosen location's,
		 * else ( none chosen ) every location it can be picked up at.
		 *
		 * @param int $product_id The product.
		 * @return array|null location_id ( 0 when none is named ), name, until ( 0: until turned back on; for every location, the soonest ).
		 */
		public static function here( $product_id ) {
			$product_id = (int) $product_id;
			if ( $product_id <= 0 || ! self::in_use() ) {
				return null;
			}
			$marks = self::for_product( $product_id );
			if ( ! $marks ) {
				return null;
			}
			if ( ! self::per_location() ) {
				return isset( $marks[0] ) ? array(
					'location_id' => 0,
					'name'        => '',
					'until'       => $marks[0]['until'],
				) : null;
			}
			$chosen = wp_easycart_locations::chosen_open_id();
			if ( $chosen > 0 ) {
				if ( ! isset( $marks[ $chosen ] ) ) {
					return null;
				}
				$row = wp_easycart_locations::get( $chosen );
				return array(
					'location_id' => $chosen,
					'name'        => is_object( $row ) ? wp_strip_all_tags( wp_unslash( (string) $row->location_label ) ) : '',
					'until'       => $marks[ $chosen ]['until'],
				);
			}
			$ids = self::product_location_ids( $product_id );
			if ( ! $ids ) {
				return null;
			}
			$until = null;
			foreach ( $ids as $id ) {
				if ( ! isset( $marks[ $id ] ) ) {
					return null;
				}
				$end   = (int) $marks[ $id ]['until'];
				$until = ( null === $until ) ? $end : ( ( 0 === $end || 0 === $until ) ? max( $until, $end ) : min( $until, $end ) );
			}
			return array(
				'location_id' => 1 === count( $ids ) ? (int) $ids[0] : 0,
				'name'        => '',
				'until'       => (int) $until,
			);
		}

		/**
		 * What the store page and the product page say for a product sold out here: "Sold out at Easton", "Sold out today", "Sold out";
		 * '' when it is not.
		 *
		 * @param int|object $product A product id, or an ec_product.
		 * @return string Plain text.
		 */
		public static function label( $product ) {
			$product_id = is_object( $product ) ? (int) $product->product_id : (int) $product;
			if ( isset( self::$labels[ $product_id ] ) ) {
				return self::$labels[ $product_id ];
			}
			$here = self::here( $product_id );
			$text = '';
			if ( $here ) {
				$name = $here['name'];
				if ( '' === $name && $here['location_id'] > 0 && class_exists( 'wp_easycart_locations' ) ) {
					$row  = wp_easycart_locations::get( $here['location_id'] );
					$name = is_object( $row ) ? wp_strip_all_tags( wp_unslash( (string) $row->location_label ) ) : '';
				}
				if ( '' !== $name ) {
					$text = self::text( 'product_details', 'sold_out_at', array( 'location' => $name ) );
				} else {
					$text = self::text( 'product_details', $here['until'] > 0 ? 'sold_out_today' : 'sold_out_now' );
				}
			}
			/**
			 * What a product sold out here says on the store page and the product page ( '' when it is not sold out here ).
			 *
			 * @since 6.0.8
			 * @param string     $text       Plain text.
			 * @param int        $product_id The product.
			 * @param array|null $here       here().
			 */
			self::$labels[ $product_id ] = (string) apply_filters( 'wp_easycart_sold_out_label', $text, $product_id, $here );
			return self::$labels[ $product_id ];
		}

		/**
		 * The hours card a product's mark follows: the restaurant's for a restaurant item, preorder pickup's for a preorder item, else the
		 * retail hours.
		 *
		 * @param int $product_id The product.
		 * @return string
		 */
		private static function card_for( $product_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT is_restaurant_type, is_preorder_type FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			if ( is_object( $row ) && ! empty( $row->is_preorder_type ) && empty( $row->is_restaurant_type ) ) {
				return 'preorder';
			}
			return ( is_object( $row ) && empty( $row->is_restaurant_type ) ) ? 'retail' : 'restaurant';
		}

		/**
		 * When "today" ends at a location: its next opening after today's hours ( the hours open now, else the hours still to come today,
		 * else now ). Without hours, the next midnight.
		 *
		 * @param int    $location_id The location ( 0: the store's own ).
		 * @param string $card        restaurant | retail | preorder.
		 * @return int A timestamp.
		 */
		public static function today_ends( $location_id, $card = 'restaurant' ) {
			$now = class_exists( 'wp_easycart_pickup' ) ? wp_easycart_pickup::now() : new DateTimeImmutable( 'now', wp_timezone() );
			if ( ! class_exists( 'wp_easycart_store_hours' ) ) {
				return $now->setTime( 0, 0 )->modify( '+1 day' )->getTimestamp();
			}
			$location = $location_id > 0 ? (int) $location_id : null;
			$end      = $now;
			$hours    = wp_easycart_store_hours::covering( $card, $now, $location );
			if ( $hours ) {
				$end = $hours['closes'];
			} else {
				$today = wp_easycart_store_hours::day( $card, $now->setTime( 0, 0 ), $location );
				if ( $today && $today['opens'] > $now ) {
					$end = $today['closes'];
				}
			}
			for ( $i = 0; $i < 15; $i++ ) {
				$day = wp_easycart_store_hours::day( $card, $end->setTime( 0, 0 )->modify( '+' . $i . ' days' ), $location );
				if ( $day && $day['opens'] >= $end && $day['opens'] > $now ) {
					return $day['opens']->getTimestamp();
				}
			}
			return $end->setTime( 0, 0 )->modify( '+1 day' )->getTimestamp();
		}

		/**
		 * Mark a product sold out at a location, or available again.
		 *
		 * @param int    $product_id  The product.
		 * @param int    $location_id The location ( 0: the store without locations ).
		 * @param string $length      today | off ( until turned back on ) | '' ( available again ).
		 * @param string $by          Who, for the log.
		 * @return array|WP_Error state ( '' | today | off ), until ( a timestamp, 0 ).
		 */
		public static function mark( $product_id, $location_id, $length, $by = '' ) {
			global $wpdb;
			$product_id  = (int) $product_id;
			$location_id = max( 0, (int) $location_id );
			$length      = (string) $length;
			if ( ! self::ready() ) {
				return new WP_Error( 'wp_easycart_sold_out_db', __( 'Update WP EasyCart’s database first: open any EasyCart screen.', 'wp-easycart' ) );
			}
			if ( '' !== $length && ! in_array( $length, self::LENGTHS, true ) ) {
				return new WP_Error( 'wp_easycart_sold_out_length', __( 'Choose sold out today, or until you turn it back on.', 'wp-easycart' ) );
			}
			if ( $product_id <= 0 || ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $product_id ) ) ) {
				return new WP_Error( 'wp_easycart_sold_out_product', __( 'That product is not there.', 'wp-easycart' ) );
			}
			if ( $location_id > 0 && ( ! class_exists( 'wp_easycart_locations' ) || ! wp_easycart_locations::get( $location_id ) ) ) {
				return new WP_Error( 'wp_easycart_sold_out_location', __( 'That location is not there.', 'wp-easycart' ) );
			}
			$until = 0;
			if ( '' === $length ) {
				$wpdb->delete(
					'ec_sold_out',
					array(
						'product_id'  => $product_id,
						'location_id' => $location_id,
					),
					array( '%d', '%d' )
				);
			} else {
				$until = ( 'today' === $length ) ? self::today_ends( $location_id, self::card_for( $product_id ) ) : 0;
				$by    = substr( (string) $by, 0, 255 );
				$at    = gmdate( 'Y-m-d H:i:s', self::now() );
				if ( $until > 0 ) {
					$done = $wpdb->query( $wpdb->prepare( 'INSERT INTO ec_sold_out ( product_id, location_id, until_at, set_by, set_at ) VALUES ( %d, %d, %s, %s, %s ) ON DUPLICATE KEY UPDATE until_at = VALUES( until_at ), set_by = VALUES( set_by ), set_at = VALUES( set_at )', $product_id, $location_id, gmdate( 'Y-m-d H:i:s', $until ), $by, $at ) );
				} else {
					$done = $wpdb->query( $wpdb->prepare( 'INSERT INTO ec_sold_out ( product_id, location_id, until_at, set_by, set_at ) VALUES ( %d, %d, NULL, %s, %s ) ON DUPLICATE KEY UPDATE until_at = NULL, set_by = VALUES( set_by ), set_at = VALUES( set_at )', $product_id, $location_id, $by, $at ) );
				}
				if ( false === $done ) {
					return new WP_Error( 'wp_easycart_sold_out_db', __( 'That didn’t save. Try again.', 'wp-easycart' ) );
				}
			}
			self::tidy();
			$log = get_option( self::LOG, array() );
			$log = is_array( $log ) ? $log : array();
			array_unshift(
				$log,
				array(
					'product'  => $product_id,
					'location' => $location_id,
					'length'   => $length,
					'until'    => $until,
					'by'       => (string) $by,
					'at'       => time(),
				)
			);
			update_option( self::LOG, array_slice( $log, 0, 50 ), false );
			if ( class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			/**
			 * A product was marked sold out at a location, or available again.
			 *
			 * @since 6.0.8
			 * @param int    $product_id  The product.
			 * @param int    $location_id The location ( 0: the store without locations ).
			 * @param string $length      today | off | '' ( available ).
			 * @param int    $until       When the mark ends ( a timestamp; 0: until turned back on, or none ).
			 * @param string $by          Who.
			 */
			do_action( 'wp_easycart_sold_out_changed', $product_id, $location_id, $length, $until, (string) $by );
			return array(
				'state' => $length,
				'until' => $until,
			);
		}

		/** Remove marks that ended, and write what IN_USE says from the rest. */
		public static function tidy() {
			global $wpdb;
			$now = gmdate( 'Y-m-d H:i:s', self::now() );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_sold_out WHERE until_at IS NOT NULL AND until_at <= %s', $now ) );
			$open = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_sold_out WHERE until_at IS NULL' );
			$last = $wpdb->get_var( 'SELECT MAX( until_at ) FROM ec_sold_out' );
			$use  = $open > 0 ? 'on' : ( $last ? (string) (int) strtotime( $last . ' UTC' ) : '' );
			update_option( self::IN_USE, $use, true );
			self::forget();
		}

		/**
		 * The cart's lines sold out where the order is picked up ( never an Offers gift ): without locations, the store's marks; with them,
		 * the chosen location's ( none chosen: nothing, since checkout asks for a location first ).
		 *
		 * @param ec_cart $cart The cart.
		 * @return array location_id, name, lines ( ec_cartitem[] ).
		 */
		public static function cart_lines( $cart ) {
			$out = array(
				'location_id' => 0,
				'name'        => '',
				'lines'       => array(),
			);
			if ( ! self::in_use() || ! is_object( $cart ) || empty( $cart->cart ) || ! is_array( $cart->cart ) ) {
				return $out;
			}
			$location_id = 0;
			if ( self::per_location() ) {
				$location_id = wp_easycart_locations::chosen_open_id();
				if ( $location_id <= 0 ) {
					return $out;
				}
				$row         = wp_easycart_locations::get( $location_id );
				$out['name'] = is_object( $row ) ? wp_strip_all_tags( wp_unslash( (string) $row->location_label ) ) : '';
			}
			$out['location_id'] = $location_id;
			foreach ( $cart->cart as $line ) {
				if ( ! is_object( $line ) || empty( $line->product_id ) || ! empty( $line->free_gift_offer_id ) ) {
					continue;
				}
				if ( null !== self::mark_of( (int) $line->product_id, $location_id ) ) {
					$out['lines'][] = $line;
				}
			}
			/**
			 * The cart lines sold out where the order is picked up.
			 *
			 * @since 6.0.8
			 * @param array   $out  location_id, name, lines.
			 * @param ec_cart $cart The cart.
			 */
			return (array) apply_filters( 'wp_easycart_sold_out_cart_lines', $out, $cart );
		}

		/**
		 * What stops the cart: '' | sold_out_here. Asked by wp_easycart_pickup::error(), so every way to pay asks before money is taken.
		 *
		 * @param ec_cart $cart The cart.
		 * @return string
		 */
		public static function check( $cart ) {
			$found = self::cart_lines( $cart );
			return empty( $found['lines'] ) ? '' : 'sold_out_here';
		}

		/**
		 * What the sold_out_here code says, the items and the location named ( ec_cartpage::cart_error_notes() ).
		 *
		 * @param ec_cart|null $cart The cart.
		 * @return string Plain text.
		 */
		public static function notice( $cart = null ) {
			$found = self::cart_lines( $cart );
			$items = ( ! empty( $found['lines'] ) && class_exists( 'wp_easycart_locations' ) ) ? wp_easycart_locations::line_names( $found['lines'] ) : '';
			if ( '' !== $found['name'] ) {
				return self::text(
					'ec_errors',
					'sold_out_here',
					array(
						'location' => $found['name'],
						'items'    => $items,
					)
				);
			}
			return self::text( 'ec_errors', 'sold_out_cart', array( 'items' => $items ) );
		}

		/**
		 * The products a location's menu lists, for WP EasyCart PRO's order board and AI tools: restaurant items it sells ( linked to it,
		 * or to no location ), preorder items linked to it, and anything sold out there now; sold out first, then by name.
		 *
		 * @param int    $location_id The location ( 0: the store without locations ).
		 * @param string $search      Words in the name or SKU.
		 * @param int    $limit       Rows.
		 * @return array[] id, title, sku, kind ( restaurant | preorder | other ), state ( '' | today | off ), until, by.
		 */
		public static function menu( $location_id, $search = '', $limit = 300 ) {
			global $wpdb;
			$location_id = max( 0, (int) $location_id );
			$sold        = self::for_location( $location_id );
			$where       = '( p.is_restaurant_type = 1 OR p.is_preorder_type = 1 )';
			if ( $location_id > 0 ) {
				$where = $wpdb->prepare(
					'( ( p.is_restaurant_type = 1 AND ( NOT EXISTS ( SELECT 1 FROM ec_location_to_product l WHERE l.product_id = p.product_id ) OR EXISTS ( SELECT 1 FROM ec_location_to_product l2 WHERE l2.product_id = p.product_id AND l2.location_id = %d ) ) ) OR ( p.is_preorder_type = 1 AND EXISTS ( SELECT 1 FROM ec_location_to_product l3 WHERE l3.product_id = p.product_id AND l3.location_id = %d ) ) )',
					$location_id,
					$location_id
				);
			}
			if ( $sold ) {
				$where = '( ' . $where . ' OR p.product_id IN (' . implode( ',', array_map( 'intval', array_keys( $sold ) ) ) . ') )';
			}
			$where .= ' AND p.activate_in_store = 1';
			$search = trim( (string) $search );
			if ( '' !== $search ) {
				$like   = '%' . $wpdb->esc_like( $search ) . '%';
				$where .= $wpdb->prepare( ' AND ( p.title LIKE %s OR p.model_number LIKE %s )', $like, $like );
			}
			$rows = $wpdb->get_results( 'SELECT p.product_id, p.title, p.model_number, p.is_restaurant_type, p.is_preorder_type FROM ec_product p WHERE ' . $where . ' ORDER BY p.title ASC LIMIT ' . max( 1, (int) $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above; integers only.
			$out  = array();
			foreach ( (array) $rows as $row ) {
				$id    = (int) $row->product_id;
				$mark  = isset( $sold[ $id ] ) ? $sold[ $id ] : null;
				$out[] = array(
					'id'    => $id,
					'title' => wp_strip_all_tags( wp_unslash( (string) $row->title ) ),
					'sku'   => (string) $row->model_number,
					'kind'  => ! empty( $row->is_restaurant_type ) ? 'restaurant' : ( ! empty( $row->is_preorder_type ) ? 'preorder' : 'other' ),
					'state' => $mark ? ( $mark['until'] > 0 ? 'today' : 'off' ) : '',
					'until' => $mark ? (int) $mark['until'] : 0,
					'by'    => $mark ? (string) $mark['by'] : '',
				);
			}
			usort(
				$out,
				function ( $a, $b ) {
					if ( ( '' === $a['state'] ) !== ( '' === $b['state'] ) ) {
						return '' === $a['state'] ? 1 : -1;
					}
					return strcasecmp( $a['title'], $b['title'] );
				}
			);
			return $out;
		}

		/**
		 * When a mark ends, in words ( "until tomorrow at 7:00 am" ), '' for a mark that lasts until turned back on.
		 *
		 * @param int $until A timestamp.
		 * @return string
		 */
		public static function until_text( $until ) {
			if ( (int) $until <= 0 || ! class_exists( 'wp_easycart_pickup' ) ) {
				return '';
			}
			return wp_easycart_pickup::when_text( ( new DateTimeImmutable( '@' . (int) $until ) )->setTimezone( wp_timezone() ) );
		}

		/**
		 * The recent changes, newest first.
		 *
		 * @return array[]
		 */
		public static function log() {
			$log = get_option( self::LOG, array() );
			return is_array( $log ) ? $log : array();
		}

		/**
		 * A phrase with its [tokens] filled in ( plain text ).
		 *
		 * @param string $section Language section.
		 * @param string $key     Key.
		 * @param array  $tokens  token => value.
		 * @return string
		 */
		public static function text( $section, $key, $tokens = array() ) {
			$text = wp_strip_all_tags( (string) wp_easycart_language()->get_text( $section, $key ) );
			foreach ( $tokens as $token => $value ) {
				$text = str_replace( '[' . $token . ']', (string) $value, $text );
			}
			return $text;
		}

		/**
		 * Forget the marks a deleted product had.
		 *
		 * @param int $product_id The product.
		 */
		public static function product_deleted( $product_id ) {
			if ( ! self::ready() ) {
				return;
			}
			global $wpdb;
			$wpdb->delete( 'ec_sold_out', array( 'product_id' => (int) $product_id ), array( '%d' ) );
			self::tidy();
		}

		/**
		 * Forget the marks at a deleted location.
		 *
		 * @param int $location_id The location.
		 */
		public static function location_deleted( $location_id ) {
			if ( ! self::ready() || (int) $location_id <= 0 ) {
				return;
			}
			global $wpdb;
			$wpdb->delete( 'ec_sold_out', array( 'location_id' => (int) $location_id ), array( '%d' ) );
			self::tidy();
		}
	}

	add_action( 'wpeasycart_product_deleted', array( 'wp_easycart_sold_out', 'product_deleted' ) );
	add_action( 'wpeasycart_location_deleted', array( 'wp_easycart_sold_out', 'location_deleted' ) );

endif;
