<?php
/**
 * Pickup locations ( 6.0.8 ): which locations can take a cart's pickup, the location checkout keeps, and the one rule every
 * way to pay asks before an order is made.
 *
 * - Locations are on with Settings › Checkout › Multiple pickup locations ( ec_option_pickup_enable_locations ).
 * - A location is open unless its "Open for pickups" switch is off ( ec_location.is_active, EC_UPGRADE_DB 140 ). A closed
 *   location keeps its products and schedules; no shopper can choose it.
 * - The items a location must have: the preorder and restaurant items, which checkout's pickup asks the location for. A product
 *   with no pickup location at all, and an Offers gift, need none; a cart with restaurant items needs a location all the same
 *   ( any open one when none of them is linked to one: restaurant_needs_location() ). While shoppers choose a location as the store loads
 *   ( ec_option_pickup_location_select_enabled ), choosing another one also asks about every other item in the cart.
 * - A location fits a cart when it is open and has every one of those products ( ec_location_to_product ).
 * - Checkout: one fitting location is chosen for the shopper; with several the shopper chooses; a closed location, one
 *   without every item or no choice at all is refused ( error() ), as wp_easycart_pickup::error() asks for every order,
 *   PayPal's capture, Square's charge and Stripe's wallet included.
 * - Choosing a location that lacks items in the cart never takes them out unasked: the pickup list says which items it
 *   lacks and the shopper keeps their location, or takes those items out.
 *
 * Before 6.0.8 the checkout's list opened with every location when the browser's position was refused or a place was
 * searched, choosing one took out every item it lacked without a word, and nothing checked the location an order kept.
 *
 * @since 6.0.8
 * @package wp-easycart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_locations' ) ) :

	/**
	 * Pickup locations for carts and checkout ( see the file's comment ).
	 */
	class wp_easycart_locations {

		/** EC_UPGRADE_DB that added ec_location.is_active. */
		const DB = 140;

		/** EC_UPGRADE_DB that added each location's own prep time, slot step and order alerts ( the restaurant orders plan's 1a, 1d ). */
		const RESTAURANT_DB = 146;

		/** The location fields shoppers may see ( the location list's answer, the location cards ): never its staff alert addresses. */
		const PUBLIC_FIELDS = array( 'location_id', 'location_label', 'address_line_1', 'address_line_2', 'city', 'state', 'country', 'zip', 'phone', 'email', 'latitude', 'longitude', 'hours_note', 'is_active', 'distance_miles', 'distance_km' );

		/** Locations a list shows at most. */
		const LIMIT = 40;

		/**
		 * Location rows read this request.
		 *
		 * @var array location_id => row
		 */
		private static $rows = array();

		/**
		 * Each product's pickup locations, read this request.
		 *
		 * @var array product_id => location ids
		 */
		private static $product_locations = array();

		/** Multiple pickup locations is on. */
		public static function enabled() {
			return (bool) get_option( 'ec_option_pickup_enable_locations' );
		}

		/** The database has ec_location.is_active ( the 6.0.8 step ran ). */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB;
		}

		/** The database has each location's own restaurant settings ( the 6.0.8 location step ran ). */
		public static function restaurant_ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::RESTAURANT_DB;
		}

		/** Forget what this request read ( a location or a product's locations changed ). */
		public static function forget() {
			self::$rows              = array();
			self::$product_locations = array();
			self::$all_ids           = null;
			self::$sells_restaurant  = null;
		}

		/**
		 * Every location's id, read once a request.
		 *
		 * @var int[]|null
		 */
		private static $all_ids = null;

		/**
		 * Whether the store has a restaurant item on sale, read once a request.
		 *
		 * @var bool|null
		 */
		private static $sells_restaurant = null;

		/**
		 * The location whose own settings apply: the one asked for, else the session's open location while locations are on
		 * ( 0: the store's ).
		 *
		 * @since 6.0.8
		 * @param int|null $location_id A location, or null.
		 * @return int
		 */
		public static function settings_location_id( $location_id = null ) {
			if ( null !== $location_id ) {
				return max( 0, (int) $location_id );
			}
			return self::enabled() ? self::chosen_open_id() : 0;
		}

		/**
		 * A location's own value of a minutes column ( prep_minutes, slot_minutes ), or null when it keeps the store's.
		 *
		 * @param string   $column      The column.
		 * @param int|null $location_id A location, or null ( settings_location_id() ).
		 * @return int|null
		 */
		private static function own_minutes( $column, $location_id ) {
			$id = self::settings_location_id( $location_id );
			if ( ! $id || ! self::restaurant_ready() ) {
				return null;
			}
			$row = self::get( $id );
			if ( ! is_object( $row ) || ! isset( $row->{$column} ) || null === $row->{$column} || '' === trim( (string) $row->{$column} ) ) {
				return null;
			}
			return max( 'slot_minutes' === $column ? 1 : 0, (int) $row->{$column} );
		}

		/**
		 * How soon an ASAP restaurant order is ready, in minutes ( 6.0.8, the restaurant orders plan's 1a ): the location's own prep time,
		 * else the store's ( ec_option_restaurant_pickup_asap_length ).
		 *
		 * @since 6.0.8
		 * @param int|null $location_id A location, or null ( the session's open location ).
		 * @return int
		 */
		public static function prep_minutes( $location_id = null ) {
			$own     = self::own_minutes( 'prep_minutes', $location_id );
			$minutes = ( null === $own ) ? max( 0, (int) get_option( 'ec_option_restaurant_pickup_asap_length' ) ) : $own;
			/* 6.0.8 ( the restaurant orders plan's 3a ): a busy kitchen adds its minutes for as long as it is busy. */
			if ( class_exists( 'wp_easycart_kitchen_pace' ) ) {
				$minutes += wp_easycart_kitchen_pace::busy_extra( self::settings_location_id( $location_id ) );
			}
			/**
			 * How soon an ASAP restaurant order is ready at a location.
			 *
			 * @since 6.0.8
			 * @param int $minutes     Minutes.
			 * @param int $location_id The location ( 0: the store's ).
			 */
			return max( 0, (int) apply_filters( 'wp_easycart_location_prep_minutes', $minutes, self::settings_location_id( $location_id ) ) );
		}

		/**
		 * The step between the restaurant's scheduled pickup times, in minutes: the location's own, else the store's
		 * ( ec_option_restaurant_schedule_range ).
		 *
		 * @since 6.0.8
		 * @param int|null $location_id A location, or null ( the session's open location ).
		 * @return int At least 1.
		 */
		public static function slot_minutes( $location_id = null ) {
			$own     = self::own_minutes( 'slot_minutes', $location_id );
			$minutes = ( null === $own ) ? (int) get_option( 'ec_option_restaurant_schedule_range' ) : $own;
			/**
			 * The step between a location's scheduled restaurant pickup times.
			 *
			 * @since 6.0.8
			 * @param int $minutes     Minutes.
			 * @param int $location_id The location ( 0: the store's ).
			 */
			return max( 1, (int) apply_filters( 'wp_easycart_location_slot_minutes', $minutes, self::settings_location_id( $location_id ) ) );
		}

		/**
		 * The addresses that hear of a location's new orders ( 6.0.8, the restaurant orders plan's 1d ): its own alert addresses, each
		 * one that can take mail, once.
		 *
		 * @since 6.0.8
		 * @param object|int $location An ec_location row or id.
		 * @return string[]
		 */
		public static function alert_emails( $location ) {
			$location = is_object( $location ) ? $location : self::get( (int) $location );
			if ( ! is_object( $location ) || ! self::restaurant_ready() || ! isset( $location->alert_emails ) ) {
				return array();
			}
			$out = array();
			foreach ( preg_split( '/[\s,;]+/', (string) $location->alert_emails ) as $email ) {
				$email = sanitize_email( $email );
				if ( '' !== $email && is_email( $email ) && ! in_array( strtolower( $email ), array_map( 'strtolower', $out ), true ) ) {
					$out[] = $email;
				}
			}
			return $out;
		}

		/**
		 * Whether a location's new orders go only to its own alert addresses ( the store's list gets no copy ).
		 *
		 * @since 6.0.8
		 * @param object|int $location An ec_location row or id.
		 * @return bool
		 */
		public static function alert_only( $location ) {
			$location = is_object( $location ) ? $location : self::get( (int) $location );
			return is_object( $location ) && self::restaurant_ready() && ! empty( $location->alert_only ) && (bool) self::alert_emails( $location );
		}

		/**
		 * A location as shoppers may see it ( 6.0.8: the location list's answer sent the whole row ): PUBLIC_FIELDS only.
		 *
		 * @since 6.0.8
		 * @param object $location An ec_location row.
		 * @return object
		 */
		public static function public_row( $location ) {
			$out = new stdClass();
			foreach ( self::PUBLIC_FIELDS as $field ) {
				if ( is_object( $location ) && property_exists( $location, $field ) ) {
					$out->{$field} = $location->{$field};
				}
			}
			return $out;
		}

		/**
		 * Every location's id.
		 *
		 * @return int[]
		 */
		public static function all_ids() {
			if ( null === self::$all_ids ) {
				global $wpdb;
				self::$all_ids = array_map( 'intval', (array) $wpdb->get_col( 'SELECT location_id FROM ec_location ORDER BY location_label ASC' ) );
			}
			return self::$all_ids;
		}

		/**
		 * A location by its id or its label ( any case ), for shortcodes: 0 when none matches.
		 *
		 * @since 6.0.8
		 * @param mixed $value Id or label.
		 * @return int
		 */
		public static function find_id( $value ) {
			$value = trim( wp_strip_all_tags( (string) $value ) );
			if ( '' === $value ) {
				return 0;
			}
			if ( ctype_digit( $value ) ) {
				return is_object( self::get( (int) $value ) ) ? (int) $value : 0;
			}
			global $wpdb;
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT location_id FROM ec_location WHERE LOWER( location_label ) = LOWER( %s ) ORDER BY location_id ASC LIMIT 1', $value ) );
		}

		/**
		 * Whether a restaurant or preorder item can be picked up nowhere: it is linked to pickup locations and every one of them is closed
		 * for pickups ( 6.0.8, the restaurant orders plan's 1b: add to cart refuses it, wp_easycart_product_can_add_to_cart() code
		 * location_closed ). A product linked to no location fits every location, so it never counts.
		 *
		 * @since 6.0.8
		 * @param int $product_id The product.
		 * @return bool
		 */
		public static function closed_everywhere( $product_id ) {
			$product_id = (int) $product_id;
			if ( $product_id <= 0 || ! self::enabled() || ! self::ready() ) {
				return false;
			}
			$at = self::product_locations( array( $product_id ) );
			if ( empty( $at[ $product_id ] ) || self::open_ids( $at[ $product_id ] ) ) {
				return false;
			}
			global $wpdb;
			return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d AND ( is_restaurant_type = 1 OR is_preorder_type = 1 )', $product_id ) );
		}

		/**
		 * Whether the store has a restaurant item shoppers can buy ( the location list then says whether each location is open ).
		 *
		 * @since 6.0.8
		 * @return bool
		 */
		public static function sells_restaurant() {
			if ( null === self::$sells_restaurant ) {
				global $wpdb;
				self::$sells_restaurant = (bool) $wpdb->get_var( 'SELECT product_id FROM ec_product WHERE is_restaurant_type = 1 AND activate_in_store = 1 LIMIT 1' );
			}
			return self::$sells_restaurant;
		}

		/**
		 * Whether a cart's restaurant items need a pickup location ( 6.0.8, D3 of the restaurant orders plan: whenever locations are on, as
		 * preorder items do ). A restaurant item linked to no location fits every location, so any open location will do; before, a
		 * restaurant-only cart showed no location at checkout and its order kept location 0.
		 *
		 * @since 6.0.8
		 * @param ec_cart $cart The cart.
		 * @return bool
		 */
		public static function restaurant_needs_location( $cart ) {
			$needs = self::enabled() && is_object( $cart ) && method_exists( $cart, 'has_restaurant_items' ) && $cart->has_restaurant_items();
			/**
			 * Whether a cart's restaurant items need a pickup location.
			 *
			 * @since 6.0.8
			 * @param bool    $needs Locations are on and the cart has restaurant items.
			 * @param ec_cart $cart  The cart.
			 */
			return (bool) apply_filters( 'wp_easycart_restaurant_needs_location', $needs, $cart );
		}

		/**
		 * " AND <alias>.is_active = 1" once the database has the column, else nothing ( every location is open ).
		 *
		 * @param string $alias The ec_location alias.
		 * @return string
		 */
		public static function open_sql( $alias = 'ec_location' ) {
			return self::ready() ? ' AND ' . preg_replace( '/[^A-Za-z0-9_]/', '', $alias ) . '.is_active = 1' : '';
		}

		/**
		 * Whether a location takes pickups.
		 *
		 * @param object|null $location An ec_location row.
		 * @return bool
		 */
		public static function is_open( $location ) {
			if ( ! is_object( $location ) || empty( $location->location_id ) ) {
				return false;
			}
			return ! isset( $location->is_active ) || 1 === (int) $location->is_active;
		}

		/**
		 * One location, read once a request.
		 *
		 * @param int $location_id The id.
		 * @return object|null
		 */
		public static function get( $location_id ) {
			$location_id = (int) $location_id;
			if ( $location_id <= 0 ) {
				return null;
			}
			if ( ! array_key_exists( $location_id, self::$rows ) ) {
				global $wpdb;
				self::$rows[ $location_id ] = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_location WHERE location_id = %d', $location_id ) );
			}
			return self::$rows[ $location_id ];
		}

		/** The location the session keeps ( 0: none ). */
		public static function chosen_id() {
			return ( isset( $GLOBALS['ec_cart_data']->cart_data->pickup_location ) ) ? (int) $GLOBALS['ec_cart_data']->cart_data->pickup_location : 0;
		}

		/** The session's location row, or null ( none chosen, or one deleted since ). */
		public static function chosen() {
			return self::get( self::chosen_id() );
		}

		/** The session's location while it takes pickups, else 0 ( the store's own location picker asks again ). */
		public static function chosen_open_id() {
			$chosen = self::chosen();
			return self::is_open( $chosen ) ? (int) $chosen->location_id : 0;
		}

		/**
		 * Keep a location on the session.
		 *
		 * @param int $location_id The id ( 0: none ).
		 */
		public static function choose( $location_id ) {
			if ( ! isset( $GLOBALS['ec_cart_data']->cart_data ) ) {
				return;
			}
			$GLOBALS['ec_cart_data']->cart_data->pickup_location = (int) $location_id;
			if ( method_exists( $GLOBALS['ec_cart_data'], 'save_session_to_db' ) ) {
				$GLOBALS['ec_cart_data']->save_session_to_db();
			}
		}

		/**
		 * The locations each product can be picked up at.
		 *
		 * @param int[] $product_ids Product ids.
		 * @return array product_id => int[] location ids ( empty: none )
		 */
		public static function product_locations( $product_ids ) {
			$product_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $product_ids ) ) ) );
			$unknown     = array_values( array_diff( $product_ids, array_keys( self::$product_locations ) ) );
			if ( $unknown ) {
				global $wpdb;
				foreach ( $unknown as $product_id ) {
					self::$product_locations[ $product_id ] = array();
				}
				$rows = $wpdb->get_results( 'SELECT product_id, location_id FROM ec_location_to_product WHERE product_id IN (' . implode( ',', $unknown ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integers only ( intval above ).
				foreach ( (array) $rows as $row ) {
					self::$product_locations[ (int) $row->product_id ][] = (int) $row->location_id;
				}
			}
			$out = array();
			foreach ( $product_ids as $product_id ) {
				$out[ $product_id ] = array_values( array_unique( self::$product_locations[ $product_id ] ) );
			}
			return $out;
		}

		/**
		 * Write products' pickup_locations column from their links ( 6.0.8, the restaurant orders plan's 0b ). The links
		 * ( ec_location_to_product ) are the one source: the store's lists, the cart, checkout and the location picker read them, the
		 * product page and store copies of its templates the column. The products CSV import wrote only the links and a deleted location
		 * left its id in the column, so the product page said "not at this location" where the list showed it. Ids sorted, comma
		 * separated; '' for none.
		 *
		 * @since 6.0.8
		 * @param int[]|null $product_ids The products ( null: every product with a link or a value in the column ).
		 * @return int How many products changed.
		 */
		public static function sync_product_text( $product_ids = null ) {
			global $wpdb;
			if ( null === $product_ids ) {
				$product_ids = array_merge(
					array_map( 'intval', (array) $wpdb->get_col( "SELECT product_id FROM ec_product WHERE pickup_locations IS NOT NULL AND pickup_locations <> ''" ) ),
					array_map( 'intval', (array) $wpdb->get_col( 'SELECT DISTINCT product_id FROM ec_location_to_product' ) )
				);
			}
			$product_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $product_ids ) ) ) );
			$changed     = 0;
			foreach ( array_chunk( $product_ids, 500 ) as $chunk ) {
				foreach ( $chunk as $product_id ) {
					unset( self::$product_locations[ $product_id ] );
				}
				$links = self::product_locations( $chunk );
				$now   = array();
				foreach ( (array) $wpdb->get_results( 'SELECT product_id, pickup_locations FROM ec_product WHERE product_id IN (' . implode( ',', $chunk ) . ')' ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integers only ( intval above ).
					$now[ (int) $row->product_id ] = (string) $row->pickup_locations;
				}
				foreach ( $chunk as $product_id ) {
					if ( ! isset( $now[ $product_id ] ) ) {
						continue; /* a link to a product that is gone */
					}
					$ids = $links[ $product_id ];
					sort( $ids );
					$text = implode( ',', $ids );
					if ( $text !== $now[ $product_id ] ) {
						$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET pickup_locations = %s WHERE product_id = %d', $text, $product_id ) );
						$changed++;
					}
				}
			}
			if ( $changed && class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			return $changed;
		}

		/**
		 * The cart's lines a pickup location must have: the preorder lines ( $every: every line ) whose product has at least one
		 * pickup location; never an Offers gift.
		 *
		 * @param ec_cart $cart  The cart.
		 * @param bool    $every Every line, not only preorder lines ( a shopper switching the store's location ).
		 * @return ec_cartitem[]
		 */
		public static function tied_lines( $cart, $every = false ) {
			if ( ! self::enabled() || ! is_object( $cart ) || empty( $cart->cart ) || ! is_array( $cart->cart ) ) {
				return array();
			}
			$every = (bool) $every;
			$lines = array();
			foreach ( $cart->cart as $line ) {
				if ( ! is_object( $line ) || empty( $line->product_id ) ) {
					continue;
				}
				if ( ! empty( $line->free_gift_offer_id ) ) {
					continue;
				}
				/* 6.0.8 ( the restaurant orders plan's 1b ): restaurant items too, which a location must have as preorder items. */
				if ( $every || ! empty( $line->is_preorder_type ) || ! empty( $line->is_restaurant_type ) ) {
					$lines[] = $line;
				}
			}
			if ( ! $lines ) {
				return array();
			}
			$at  = self::product_locations( wp_list_pluck( $lines, 'product_id' ) );
			$out = array();
			foreach ( $lines as $line ) {
				if ( ! empty( $at[ (int) $line->product_id ] ) ) {
					$out[] = $line;
				}
			}
			/**
			 * The cart lines a pickup location must have.
			 *
			 * @since 6.0.8
			 * @param ec_cartitem[] $out   Lines.
			 * @param ec_cart       $cart  The cart.
			 * @param bool          $every Every line was asked for.
			 */
			return array_values( (array) apply_filters( 'wp_easycart_location_tied_lines', $out, $cart, $every ) );
		}

		/**
		 * The open locations that have every tied line's product, or null when nothing in the cart needs a location ( any open
		 * location will do ).
		 *
		 * @param ec_cart $cart The cart.
		 * @return int[]|null
		 */
		public static function fitting_ids( $cart ) {
			$lines = self::tied_lines( $cart );
			if ( ! $lines ) {
				/* 6.0.8: a cart with restaurant items needs a location even when none of them is linked to one: any open location. */
				return self::restaurant_needs_location( $cart ) ? self::open_ids( self::all_ids() ) : null;
			}
			$ids = null;
			foreach ( self::product_locations( wp_list_pluck( $lines, 'product_id' ) ) as $locations ) {
				$ids = ( null === $ids ) ? $locations : array_values( array_intersect( $ids, $locations ) );
			}
			$ids = array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
			return self::open_ids( $ids );
		}

		/**
		 * The ids of these locations that are there and take pickups.
		 *
		 * @param int[] $ids Location ids.
		 * @return int[]
		 */
		public static function open_ids( $ids ) {
			$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
			if ( ! $ids ) {
				return array();
			}
			global $wpdb;
			$open = $wpdb->get_col( 'SELECT ec_location.location_id FROM ec_location WHERE ec_location.location_id IN (' . implode( ',', $ids ) . ')' . self::open_sql() . ' ORDER BY ec_location.location_label ASC' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integers only.
			return array_map( 'intval', (array) $open );
		}

		/**
		 * The tied lines a location does not have.
		 *
		 * @param int     $location_id The location.
		 * @param ec_cart $cart        The cart.
		 * @param bool    $every       Every line, not only preorder lines.
		 * @return ec_cartitem[]
		 */
		public static function missing_lines( $location_id, $cart, $every = false ) {
			$location_id = (int) $location_id;
			$lines       = self::tied_lines( $cart, $every );
			if ( ! $lines ) {
				return array();
			}
			$at  = self::product_locations( wp_list_pluck( $lines, 'product_id' ) );
			$out = array();
			foreach ( $lines as $line ) {
				if ( ! in_array( $location_id, $at[ (int) $line->product_id ], true ) ) {
					$out[] = $line;
				}
			}
			return $out;
		}

		/**
		 * Choose the location for the shopper when only one fits and none ( or one that is closed or gone ) is chosen.
		 *
		 * @param ec_cart $cart The cart.
		 * @return bool Whether it chose one.
		 */
		public static function auto_choose( $cart ) {
			if ( ! self::enabled() ) {
				return false;
			}
			if ( self::is_open( self::chosen() ) ) {
				return false;
			}
			$fitting = self::fitting_ids( $cart );
			if ( is_array( $fitting ) && 1 === count( $fitting ) ) {
				self::choose( $fitting[0] );
				return true;
			}
			return false;
		}

		/**
		 * Where checkout stands with the pickup location.
		 *
		 * @param ec_cart $cart The cart.
		 * @return array state ( free | only | chosen | choose | missing | closed | none ), location ( row or null ), fitting
		 *               ( int[]|null ), missing ( ec_cartitem[] ).
		 */
		public static function state( $cart ) {
			$fitting = self::fitting_ids( $cart );
			$chosen  = self::chosen();
			$out     = array(
				'state'    => 'free',
				'location' => self::is_open( $chosen ) ? $chosen : null,
				'fitting'  => $fitting,
				'missing'  => array(),
			);
			if ( null === $fitting ) {
				/* Nothing in the cart needs a location: any open location may be chosen, or none, as before 6.0.8. */
				return $out;
			}
			if ( ! $fitting ) {
				$out['state'] = 'none';
				return $out;
			}
			if ( ! is_object( $chosen ) ) {
				$out['state'] = 'choose';
				return $out;
			}
			if ( ! self::is_open( $chosen ) ) {
				$out['state']    = 'closed';
				$out['location'] = $chosen;
				return $out;
			}
			if ( ! in_array( (int) $chosen->location_id, $fitting, true ) ) {
				$out['state']   = 'missing';
				$out['missing'] = self::missing_lines( $chosen->location_id, $cart );
				return $out;
			}
			$out['state'] = ( 1 === count( $fitting ) ) ? 'only' : 'chosen';
			return $out;
		}

		/**
		 * What stops the cart's pickup location: '' | pickup_location ( none chosen ) | pickup_location_missing ( the one chosen
		 * lacks items ) | pickup_location_closed ( it takes no pickups now ) | pickup_location_none ( no open location has
		 * every item ). Asked by wp_easycart_pickup::error(), so every way to pay asks it.
		 *
		 * @param ec_cart $cart The cart.
		 * @return string A code of ec_cartpage::cart_error_notes().
		 */
		public static function error( $cart ) {
			if ( ! self::enabled() ) {
				return '';
			}
			self::auto_choose( $cart );
			$state = self::state( $cart );
			$codes = array(
				'none'    => 'pickup_location_none',
				'choose'  => 'pickup_location',
				'closed'  => 'pickup_location_closed',
				'missing' => 'pickup_location_missing',
			);
			$error = isset( $codes[ $state['state'] ] ) ? $codes[ $state['state'] ] : '';
			/**
			 * What stops the cart's pickup location ( '' none ).
			 *
			 * @since 6.0.8
			 * @param string  $error A code, or ''.
			 * @param array   $state What state() answered.
			 * @param ec_cart $cart  The cart.
			 */
			return (string) apply_filters( 'wp_easycart_location_error', $error, $state, $cart );
		}

		/**
		 * What each code of error() says, for ec_cartpage::cart_error_notes(): the location and the items it lacks named.
		 *
		 * @param ec_cart|null $cart The cart ( null: the words without the items ).
		 * @return array code => text
		 */
		public static function notes( $cart = null ) {
			$chosen  = self::enabled() ? self::chosen() : null;
			$label   = is_object( $chosen ) ? wp_strip_all_tags( (string) $chosen->location_label ) : '';
			$missing = ( '' !== $label && is_object( $cart ) ) ? self::missing_lines( $chosen->location_id, $cart ) : array();
			return array(
				'pickup_location'         => self::text( 'ec_errors', 'pickup_location_choose' ),
				'pickup_location_missing' => $missing ? self::text( 'ec_errors', 'pickup_location_lacks', array( 'location' => $label, 'items' => self::line_names( $missing ) ) ) : self::text( 'ec_errors', 'pickup_location_choose' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- two tokens.
				'pickup_location_closed'  => self::text( 'ec_errors', 'pickup_location_closed', array( 'location' => $label ) ),
				'pickup_location_none'    => self::text( 'ec_errors', 'pickup_location_none' ),
			);
		}

		/**
		 * The locations a pickup list shows: open ones, nearest first when the shopper's place is known ( else by name ),
		 * for the context it was opened from: cart ( the locations that fit the cart ), a product ( those that have it ),
		 * or the whole store.
		 *
		 * @param float|null $lat        Latitude, or null.
		 * @param float|null $long       Longitude, or null.
		 * @param int        $product_id A product, or 0.
		 * @param string     $type       'cart' or ''.
		 * @return object[] ec_location rows ( + distance_miles / distance_km with a place ).
		 */
		public static function find( $lat = null, $long = null, $product_id = 0, $type = '' ) {
			global $wpdb;
			$ids = null;
			if ( 'cart' === $type ) {
				$cart = new ec_cart( isset( $GLOBALS['ec_cart_data']->ec_cart_id ) ? $GLOBALS['ec_cart_data']->ec_cart_id : '' );
				$ids  = self::fitting_ids( $cart );
			} elseif ( (int) $product_id > 0 ) {
				$at  = self::product_locations( array( (int) $product_id ) );
				$ids = $at[ (int) $product_id ];
			}
			if ( is_array( $ids ) && ! $ids ) {
				return array();
			}
			$where = '1 = 1' . self::open_sql();
			if ( is_array( $ids ) ) {
				$where .= ' AND ec_location.location_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')';
			}
			if ( null !== $lat && null !== $long ) {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						'SELECT ec_location.*, ( 3959 * 2 * ASIN( SQRT( POWER( SIN( ( RADIANS( ec_location.latitude ) - RADIANS( %f ) ) / 2 ), 2 ) + COS( RADIANS( %f ) ) * COS( RADIANS( ec_location.latitude ) ) * POWER( SIN( ( RADIANS( ec_location.longitude ) - RADIANS( %f ) ) / 2 ), 2 ) ) ) ) AS distance_miles, ( 6371 * 2 * ASIN( SQRT( POWER( SIN( ( RADIANS( ec_location.latitude ) - RADIANS( %f ) ) / 2 ), 2 ) + COS( RADIANS( %f ) ) * COS( RADIANS( ec_location.latitude ) ) * POWER( SIN( ( RADIANS( ec_location.longitude ) - RADIANS( %f ) ) / 2 ), 2 ) ) ) ) AS distance_km FROM ec_location WHERE ' . $where . ' ORDER BY ( ec_location.latitude IS NULL OR ec_location.longitude IS NULL ), distance_miles ASC, ec_location.location_label ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $where holds integers and fixed SQL only.
						(float) $lat,
						(float) $lat,
						(float) $long,
						(float) $lat,
						(float) $lat,
						(float) $long,
						self::LIMIT
					)
				);
				/* A location without coordinates has no distance to show. */
				foreach ( (array) $rows as $row ) {
					if ( null === $row->latitude || null === $row->longitude ) {
						unset( $row->distance_miles, $row->distance_km );
					}
				}
			} else {
				$rows = $wpdb->get_results( 'SELECT ec_location.* FROM ec_location WHERE ' . $where . ' ORDER BY ec_location.location_label ASC' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $where holds integers and fixed SQL only.
			}
			/**
			 * The locations a pickup list shows.
			 *
			 * @since 6.0.8
			 * @param object[] $rows       Rows.
			 * @param int      $product_id The product it was opened for, or 0.
			 * @param string   $type       'cart' or ''.
			 */
			return array_values( (array) apply_filters( 'wp_easycart_pickup_locations', (array) $rows, (int) $product_id, (string) $type ) );
		}

		/**
		 * Take lines out of the session's cart ( the shopper chose a location that lacks them, and said so ), as the cart's own
		 * Remove does: the line's hooks, then Offers again.
		 *
		 * @param ec_cartitem[] $lines Lines.
		 * @return int Lines taken out.
		 */
		public static function remove_lines( $lines ) {
			$session_id = isset( $GLOBALS['ec_cart_data']->ec_cart_id ) ? (string) $GLOBALS['ec_cart_data']->ec_cart_id : '';
			if ( '' === $session_id || ! $lines ) {
				return 0;
			}
			$db      = new ec_db();
			$removed = 0;
			foreach ( $lines as $line ) {
				if ( ! empty( $line->cartitem_id ) ) {
					$db->delete_cartitem( (int) $line->cartitem_id, $session_id );
					++$removed;
				}
			}
			if ( class_exists( 'wp_easycart_cache' ) ) {
				wp_easycart_cache::cart_changed();
			}
			if ( function_exists( 'wp_easycart_offers_active' ) && wp_easycart_offers_active() && class_exists( 'ec_offer_integration' ) ) {
				ec_offer_integration::reset();
				ec_offer_integration::evaluate_cart( new ec_cart( $session_id ) );
				ec_offer_integration::reset();
			}
			return $removed;
		}

		/**
		 * Item names for a sentence: "2 x Apple Pie, Cherry Pie".
		 *
		 * @param ec_cartitem[] $lines Lines.
		 * @return string
		 */
		public static function line_names( $lines ) {
			$names = array();
			foreach ( (array) $lines as $line ) {
				$title   = wp_strip_all_tags( (string) $line->title );
				$names[] = ( (int) $line->quantity > 1 ) ? (int) $line->quantity . ' x ' . $title : $title;
			}
			return implode( ', ', array_unique( $names ) );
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
		 * The address line a location shows.
		 *
		 * @param object $location An ec_location row.
		 * @return string
		 */
		public static function address( $location ) {
			$parts  = array();
			$street = trim( (string) $location->address_line_1 . ( '' !== trim( (string) $location->address_line_2 ) ? ' ' . $location->address_line_2 : '' ) );
			if ( '' !== $street ) {
				$parts[] = $street;
			}
			$place = trim( (string) $location->city . ( '' !== trim( (string) $location->state ) ? ' ' . $location->state : '' ) );
			if ( '' !== $place ) {
				$parts[] = $place;
			}
			if ( '' !== trim( (string) $location->zip ) ) {
				$parts[] = trim( (string) $location->zip );
			}
			/** This filter is documented in wpeasycart.php ( wp_easycart_get_locations_response() ). */
			return (string) apply_filters( 'wp_easycart_location_address', implode( ', ', $parts ), $location );
		}

		/**
		 * The checkout's pickup location row ( the classic payment step and the one-page checkout, inside the preorder pickup ):
		 * the location chosen for the shopper when only one fits, the shopper's choice with Change, Choose Location, or why
		 * the location chosen cannot take the order. data-wpec-location-state tells ec-store.js whether to open the list and
		 * whether Place order, PayPal and the wallets may go on.
		 *
		 * @param ec_cart $cart The cart.
		 */
		public static function print_checkout( $cart ) {
			if ( ! self::enabled() ) {
				return;
			}
			self::auto_choose( $cart );
			$state    = self::state( $cart );
			$location = $state['location'];
			$change   = wp_easycart_language()->get_text( 'cart_payment_information', 'change_location' );
			$choose   = wp_easycart_language()->get_text( 'cart_payment_information', 'choose_location' );
			wp_easycart_output_location_popup();
			/* 6.0.8 ( D4 of the restaurant orders plan ): a location the cart needs is confirmed with one tap once a visit, unless the shopper
			   chose it in the list this visit ( ec-store.js keeps that in sessionStorage ): a location chosen for them ( the only one that
			   fits, the nearest, an earlier visit's ) asks "Picking up at …?". */
			$shown   = ( is_object( $location ) && in_array( $state['state'], array( 'only', 'chosen', 'free' ), true ) );
			$confirm = $shown && null !== $state['fitting'];
			echo '<div class="ec_cart_pickup_group ec_cart_location_group" data-wpec-location-state="' . esc_attr( $state['state'] ) . '"' . ( $shown ? ' data-wpec-location-id="' . (int) $location->location_id . '"' : '' ) . ( $confirm ? ' data-wpec-location-confirm="1"' : '' ) . '>';
			echo '<div class="ec_cart_pickup_label">' . wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'preorder_location' ) ) . '</div>';
			echo '<div class="ec_cart_pickup_items">';
			$notice = '';
			if ( 'missing' === $state['state'] ) {
				$notice = self::text(
					'ec_errors',
					'pickup_location_lacks',
					array(
						'location' => $location->location_label,
						'items'    => self::line_names( $state['missing'] ),
					)
				);
			} elseif ( 'closed' === $state['state'] ) {
				$notice = self::text( 'ec_errors', 'pickup_location_closed', array( 'location' => $location->location_label ) );
			} elseif ( 'none' === $state['state'] ) {
				$notice = self::text( 'ec_errors', 'pickup_location_none' );
			} elseif ( $shown && class_exists( 'wp_easycart_sold_out' ) && '' !== wp_easycart_sold_out::check( $cart ) ) {
				/* 6.0.8 ( the restaurant orders plan's 3c ): an item the kitchen marked sold out at the location chosen. */
				$notice = wp_easycart_sold_out::notice( $cart );
			}
			if ( '' !== $notice ) {
				echo '<div class="ec_cart_error ec_cart_location_notice" role="alert"><div>' . esc_html( $notice ) . '</div></div>';
			}
			$ready = ( $shown && class_exists( 'wp_easycart_pickup' ) && method_exists( 'wp_easycart_pickup', 'ready_text' ) ) ? wp_easycart_pickup::ready_text( $cart ) : '';
			if ( 'only' === $state['state'] && is_object( $location ) ) {
				echo '<div class="ec_cart_location_only"><strong>' . esc_html( self::text( 'cart_payment_information', 'pickup_location_at', array( 'location' => $location->location_label ) ) ) . '</strong>';
				$address = self::address( $location );
				if ( '' !== $address ) {
					echo '<span class="ec_cart_location_address">' . esc_html( $address ) . '</span>';
				}
				if ( '' !== $ready ) {
					echo '<span class="ec_cart_location_ready">' . esc_html( $ready ) . '</span>';
				}
				echo '</div>';
			} elseif ( in_array( $state['state'], array( 'chosen', 'free' ), true ) && is_object( $location ) ) {
				echo '<button class="ec_product_select_location ec_product_select_location_product" type="button" data-type="cart"><p>' . esc_html( $location->location_label ) . ', ' . wp_kses_post( $change ) . '</p></button>';
				$address = self::address( $location );
				if ( '' !== $address ) {
					echo '<span class="ec_cart_location_address">' . esc_html( $address ) . '</span>';
				}
				if ( '' !== $ready ) {
					echo '<span class="ec_cart_location_ready">' . esc_html( $ready ) . '</span>';
				}
			} elseif ( 'none' !== $state['state'] ) {
				echo '<button class="ec_product_select_location ec_product_select_location_product" type="button" data-type="cart"><p>' . wp_kses_post( $choose ) . '</p></button>';
			}
			if ( $confirm ) {
				$label = wp_strip_all_tags( (string) $location->location_label );
				echo '<div class="ec_cart_location_confirm" role="group" aria-labelledby="ec_cart_location_confirm_text" hidden><span id="ec_cart_location_confirm_text">' . esc_html( self::text( 'cart_payment_information', 'pickup_location_confirm', array( 'location' => $label ) ) ) . '</span> <button type="button" class="ec_cart_location_confirm_yes" data-location-id="' . (int) $location->location_id . '">' . esc_html( self::text( 'cart_payment_information', 'pickup_location_confirm_yes', array( 'location' => $label ) ) ) . '</button></div>';
			}
			echo '<div class="ec_cart_error_row" id="ec_pickup_location_error">' . esc_html( self::text( 'ec_errors', 'pickup_location_choose' ) ) . '</div>';
			echo '</div></div>';
		}

		/**
		 * Where a pickup order is collected, on the cart page above Checkout and under Place order ( 6.0.8, D4 of the restaurant orders
		 * plan: the location named in the cart, the checkout summary and at the order button ): "Pickup at Easton", with Change on the cart
		 * page. Nothing while locations are off, the cart needs no location, or none is chosen.
		 *
		 * @since 6.0.8
		 * @param ec_cart $cart   The cart.
		 * @param string  $where  cart | order.
		 */
		public static function print_cart_line( $cart, $where = 'cart' ) {
			if ( ! self::enabled() || null === self::fitting_ids( $cart ) ) {
				return;
			}
			$location = self::chosen();
			if ( ! self::is_open( $location ) ) {
				return;
			}
			echo '<div class="ec_cart_place_location ec_cart_place_location_' . esc_attr( 'order' === $where ? 'order' : 'cart' ) . '"><span class="ec_cart_place_location_text">' . esc_html( self::text( 'cart_payment_information', 'pickup_location_at', array( 'location' => $location->location_label ) ) ) . '</span>';
			if ( 'order' !== $where ) {
				wp_easycart_output_location_popup();
				echo ' <button type="button" class="ec_product_select_location ec_cart_place_location_change" data-type="cart">' . wp_kses_post( wp_easycart_language()->get_text( 'cart_payment_information', 'change_location' ) ) . '</button>';
			}
			if ( 'order' !== $where && class_exists( 'wp_easycart_sold_out' ) && '' !== wp_easycart_sold_out::check( $cart ) ) {
				/* 6.0.8 ( 3c ): said on the cart page too, before checkout refuses it. */
				echo '<div class="ec_cart_error ec_cart_sold_out_notice" role="alert"><div>' . esc_html( wp_easycart_sold_out::notice( $cart ) ) . '</div></div>';
			}
			echo '</div>';
		}

		/**
		 * How soon an ASAP order placed now is ready at a location, in minutes: its prep time ( busy included ), or later while orders per
		 * slot move ASAP to a slot with room; null when no slot has room before closing ( 6.0.8, the restaurant orders plan's 3b ).
		 *
		 * @since 6.0.8
		 * @param int $location_id The location.
		 * @return int|null
		 */
		public static function asap_minutes( $location_id ) {
			$prep = self::prep_minutes( $location_id );
			if ( ! class_exists( 'wp_easycart_pickup_slots' ) || ! wp_easycart_pickup_slots::on( $location_id ) || ! class_exists( 'wp_easycart_pickup' ) ) {
				return $prep;
			}
			$now = wp_easycart_pickup::now();
			$at  = wp_easycart_pickup_slots::asap_at( null, $now->modify( '+' . $prep . ' minutes' ), $location_id );
			return $at ? max( $prep, (int) ceil( ( $at->getTimestamp() - $now->getTimestamp() ) / 60 ) ) : null;
		}

		/**
		 * A location's restaurant line for the location list and the location cards ( 6.0.8, the restaurant orders plan's 1c ): "Open · ready
		 * in about 25 min", "Opens tomorrow at 7:00 am" or "Closed", from the location's own hours ( else the store's ) and prep time.
		 *
		 * @since 6.0.8
		 * @param object $location An ec_location row.
		 * @return array state ( open | busy | paused | full | later | closed ), text; empty when the store sells no restaurant item.
		 */
		public static function status_line( $location ) {
			if ( ! is_object( $location ) || ! class_exists( 'wp_easycart_store_hours' ) || ! self::sells_restaurant() ) {
				return array();
			}
			$id     = (int) $location->location_id;
			$status = wp_easycart_store_hours::status( 'restaurant', $id );
			$paused = ( $status['open'] && class_exists( 'wp_easycart_kitchen_pace' ) ) ? wp_easycart_kitchen_pace::paused_until( $id ) : 0;
			$asap   = ( $status['open'] && $paused <= 0 ) ? self::asap_minutes( $id ) : 0;
			$busy   = class_exists( 'wp_easycart_kitchen_pace' ) && wp_easycart_kitchen_pace::busy_extra( $id ) > 0;
			if ( $paused > 0 ) {
				/* 6.0.8 ( 3a ): paused; with time left before closing, shoppers can choose a later time. */
				$format = (string) get_option( 'time_format' );
				$out    = array(
					'state' => 'paused',
					'text'  => self::text( 'product_details', ( $paused < $status['closes']->getTimestamp() && get_option( 'ec_option_restaurant_allow_scheduling' ) ) ? 'store_select_paused_later' : 'store_select_paused', array( 'time' => wp_date( '' !== $format ? $format : 'g:i a', $paused ) ) ),
				);
			} elseif ( $status['open'] && null !== $asap && ( $busy || $asap > self::prep_minutes( $id ) ) ) {
				/* 6.0.8 ( 3a / 3b ): busy, or its next pickup slot with room is later than the prep time. */
				$out = array(
					'state' => 'busy',
					'text'  => self::text( 'product_details', 'store_select_busy_ready', array( 'minutes' => $asap ) ),
				);
			} elseif ( $status['open'] && null === $asap ) {
				/* 6.0.8 ( 3b ): open, and every pickup slot until closing is full. */
				$out = array(
					'state' => 'full',
					'text'  => self::text( 'product_details', 'store_select_full' ),
				);
			} elseif ( $status['open'] ) {
				$out = array(
					'state' => 'open',
					'text'  => self::text( 'product_details', 'store_select_open_ready', array( 'minutes' => self::prep_minutes( $id ) ) ),
				);
			} elseif ( ! empty( $status['next'] ) && class_exists( 'wp_easycart_pickup' ) ) {
				$out = array(
					'state' => 'later',
					'text'  => self::text( 'product_details', 'store_select_opens', array( 'when' => wp_easycart_pickup::when_text( $status['next'] ) ) ),
				);
			} else {
				$out = array(
					'state' => 'closed',
					'text'  => self::text( 'product_details', 'store_select_closed_now' ),
				);
			}
			/**
			 * A location's restaurant line in the location list and the location cards.
			 *
			 * @since 6.0.8
			 * @param array  $out      state, text.
			 * @param object $location The ec_location row.
			 */
			return (array) apply_filters( 'wp_easycart_location_status_line', $out, $location );
		}
	}

endif;
