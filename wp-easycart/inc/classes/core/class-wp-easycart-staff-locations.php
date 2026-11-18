<?php
/**
 * Staff per location ( 6.0.8, the restaurant orders plan's 2d, D10 ): the store locations each person works at, and the Kitchen
 * staff role.
 *
 * A person with "Works at" locations ( user meta META, ",5,7," ) sees only those locations' orders: the orders list and its counts,
 * the order screen and every order request ( wp_easycart_admin_staff_locations::gate() ), exports, the order board, Reports, the
 * admin search and the AI assistant tools. Orders at no location are not theirs. Administrators ( manage_options ) always see
 * every location, and so does anyone with no locations chosen. WP EasyCart's admin opens only for administrators, store managers
 * ( wpec_manager ) and Kitchen staff, so a location's manager is a Store Manager with Works at chosen ( D10 said store managers
 * always see everything; that would have left the limit nobody to apply to ).
 *
 * The Kitchen staff role ( KITCHEN_ROLE ) has read and BOARD_CAP only: it reaches Orders › Kitchen display ( the order board ) and nothing else ( no
 * refunds, no settings ). Its people can be given Works at locations like anyone else.
 *
 * Choosing locations is Pro ( it is drawn only while WP EasyCart PRO's order board is here ); the limits, once saved, apply whatever
 * the plan, so a lapsed license never shows a person more than they had.
 *
 * @package wp-easycart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_staff_locations' ) ) :

	/**
	 * The locations each person works at.
	 */
	class wp_easycart_staff_locations {

		/** User meta: the location ids, as ",5,7," ( so a LIKE finds a location's staff ). */
		const META = 'wp_easycart_works_at';

		/** The Kitchen staff role. */
		const KITCHEN_ROLE = 'wpec_kitchen_staff';

		/** The capability that opens the order board. */
		const BOARD_CAP = 'wpec_order_board';

		/**
		 * This request's answers, user id => int[] | null.
		 *
		 * @var array
		 */
		private static $kept = array();

		/**
		 * The store's location ids, once a request.
		 *
		 * @var int[]|null
		 */
		private static $existing = null;

		/** Hook the sign-in redirect ( wp-login.php loads no admin files ). */
		public static function init() {
			add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 20, 3 );
		}

		/**
		 * After signing in, a kitchen person goes to the order board ( unless they asked for a page of their own ).
		 *
		 * @param string           $to        Where WordPress sends them.
		 * @param string           $requested What they asked for.
		 * @param WP_User|WP_Error $user      Who signed in.
		 * @return string
		 */
		public static function login_redirect( $to, $requested, $user ) {
			if ( ! ( $user instanceof WP_User ) || ! self::kitchen_only( (int) $user->ID ) ) {
				return $to;
			}
			$asked = (string) $requested;
			if ( '' !== $asked && false === strpos( $asked, 'wp-admin/profile.php' ) && untrailingslashit( $asked ) !== untrailingslashit( admin_url() ) ) {
				return $to;
			}
			return admin_url( 'admin.php?page=wp-easycart-orders&subpage=board' );
		}

		/** Forget this request's answers ( after a save ). */
		public static function forget() {
			self::$kept     = array();
			self::$existing = null;
		}

		/**
		 * The location ids saved for a person, as saved ( locations deleted since included ).
		 *
		 * @param int $user_id User.
		 * @return int[]
		 */
		public static function saved( $user_id ) {
			$raw = (string) get_user_meta( (int) $user_id, self::META, true );
			$ids = array();
			foreach ( explode( ',', $raw ) as $id ) {
				$id = (int) $id;
				if ( $id > 0 ) {
					$ids[] = $id;
				}
			}
			return array_values( array_unique( $ids ) );
		}

		/**
		 * Does the person always see every location ( an administrator )?
		 *
		 * @param int $user_id User.
		 * @return bool
		 */
		public static function exempt( $user_id ) {
			$user_id = (int) $user_id;
			$exempt  = $user_id <= 0 || user_can( $user_id, 'manage_options' );
			/**
			 * The person sees every location, whatever they work at.
			 *
			 * @since 6.0.8
			 * @param bool $exempt  An administrator.
			 * @param int  $user_id User.
			 */
			return (bool) apply_filters( 'wp_easycart_staff_locations_exempt', $exempt, $user_id );
		}

		/**
		 * The locations a person may see: null = every location ( exempt, no locations chosen, or no one signed in ), else the ids
		 * of the locations they work at that still exist ( empty when every one was deleted: they then see none ).
		 *
		 * @param int|null $user_id User; null = the signed-in person.
		 * @return int[]|null
		 */
		public static function for_user( $user_id = null ) {
			$user_id = ( null === $user_id ) ? get_current_user_id() : (int) $user_id;
			if ( array_key_exists( $user_id, self::$kept ) ) {
				return self::$kept[ $user_id ];
			}
			$ids = null;
			if ( $user_id > 0 && ! self::exempt( $user_id ) ) {
				$saved = self::saved( $user_id );
				if ( $saved ) {
					$ids = array_values( array_intersect( $saved, self::existing() ) );
				}
			}
			/**
			 * The locations a person may see ( null = every location ).
			 *
			 * @since 6.0.8
			 * @param int[]|null $ids     Location ids.
			 * @param int        $user_id User.
			 */
			$ids = apply_filters( 'wp_easycart_staff_locations', $ids, $user_id );
			$ids = is_array( $ids ) ? array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) ) : null;

			self::$kept[ $user_id ] = $ids;
			return $ids;
		}

		/**
		 * Is the person limited to some locations?
		 *
		 * @param int|null $user_id User; null = the signed-in person.
		 * @return bool
		 */
		public static function limited( $user_id = null ) {
			return null !== self::for_user( $user_id );
		}

		/**
		 * The orders condition for a person ( " AND alias.location_id IN ( … )", " AND 1 = 0" for none, '' for every location ).
		 *
		 * @param string   $alias   The ec_order table or alias.
		 * @param int|null $user_id User; null = the signed-in person.
		 * @param string   $column  The location column.
		 * @return string Fixed SQL and integers only.
		 */
		public static function sql( $alias = 'ec_order', $user_id = null, $column = 'location_id' ) {
			$ids = self::for_user( $user_id );
			if ( null === $ids ) {
				return '';
			}
			if ( ! $ids ) {
				return ' AND 1 = 0';
			}
			$alias  = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $alias );
			$column = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $column );
			return ' AND ' . ( '' !== $alias ? $alias . '.' : '' ) . $column . ' IN ( ' . implode( ', ', array_map( 'intval', $ids ) ) . ' )';
		}

		/**
		 * May the person see a location?
		 *
		 * @param int      $location_id Location.
		 * @param int|null $user_id     User; null = the signed-in person.
		 * @return bool
		 */
		public static function can_see_location( $location_id, $user_id = null ) {
			$ids = self::for_user( $user_id );
			return null === $ids || in_array( (int) $location_id, $ids, true );
		}

		/**
		 * May the person see an order ( its location is one of theirs )?
		 *
		 * @param int|object $order    An order id or an ec_order row with location_id.
		 * @param int|null   $user_id  User; null = the signed-in person.
		 * @return bool
		 */
		public static function can_see_order( $order, $user_id = null ) {
			if ( ! self::limited( $user_id ) ) {
				return true;
			}
			if ( is_object( $order ) && isset( $order->location_id ) ) {
				$location = (int) $order->location_id;
			} else {
				global $wpdb;
				$location = $wpdb->get_var( $wpdb->prepare( 'SELECT location_id FROM ec_order WHERE order_id = %d', is_object( $order ) && isset( $order->order_id ) ? (int) $order->order_id : (int) $order ) );
				if ( null === $location ) {
					return true; // No such order: whatever asked for it answers that itself.
				}
				$location = (int) $location;
			}
			return $location > 0 && self::can_see_location( $location, $user_id );
		}

		/**
		 * The locations the person may choose from ( every location for those who see all ), kept to those that exist.
		 *
		 * @param int[]    $ids     Location ids.
		 * @param int|null $user_id User; null = the signed-in person.
		 * @return int[]
		 */
		public static function keep( $ids, $user_id = null ) {
			$mine = self::for_user( $user_id );
			$ids  = array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
			return ( null === $mine ) ? $ids : array_values( array_intersect( $ids, $mine ) );
		}

		/**
		 * Save the locations a person works at ( empty = every location ).
		 *
		 * @param int   $user_id User.
		 * @param int[] $ids     Location ids; only locations that exist are kept.
		 * @return int[] What was saved.
		 */
		public static function set( $user_id, $ids ) {
			$ids = array_values( array_intersect( array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) ), self::existing() ) );
			sort( $ids );
			$before = self::saved( $user_id );
			if ( $ids ) {
				update_user_meta( (int) $user_id, self::META, ',' . implode( ',', $ids ) . ',' );
			} else {
				delete_user_meta( (int) $user_id, self::META );
			}
			self::forget();
			if ( $before !== $ids ) {
				/**
				 * The locations a person works at changed.
				 *
				 * @since 6.0.8
				 * @param int   $user_id User.
				 * @param int[] $ids     Location ids now ( empty = every location ).
				 * @param int[] $before  Location ids before.
				 */
				do_action( 'wp_easycart_staff_locations_saved', (int) $user_id, $ids, $before );
			}
			return $ids;
		}

		/**
		 * The people kept to a location ( Works at includes it; administrators, who see every location, are left out ).
		 *
		 * @param int $location_id Location.
		 * @return WP_User[]
		 */
		public static function staff_at( $location_id ) {
			$location_id = (int) $location_id;
			if ( $location_id <= 0 || ! function_exists( 'get_users' ) ) {
				return array();
			}
			$users = (array) get_users(
				array(
					'meta_key'     => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a few staff accounts.
					'meta_value'   => ',' . $location_id . ',', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
					'meta_compare' => 'LIKE',
					'orderby'      => 'display_name',
					'number'       => 200,
				)
			);
			return array_values(
				array_filter(
					$users,
					function ( $user ) {
						return ! self::exempt( (int) $user->ID );
					}
				)
			);
		}

		/**
		 * Does the person reach the order board only ( the board capability without orders, settings or a store manager's )?
		 *
		 * @param int|null $user_id User; null = the signed-in person.
		 * @return bool
		 */
		public static function kitchen_only( $user_id = null ) {
			$user_id = ( null === $user_id ) ? get_current_user_id() : (int) $user_id;
			return $user_id > 0 && user_can( $user_id, self::BOARD_CAP ) && ! user_can( $user_id, 'manage_options' ) && ! user_can( $user_id, 'wpec_orders' ) && ! user_can( $user_id, 'wpec_manager' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- EasyCart's own capabilities.
		}

		/**
		 * The store's location ids.
		 *
		 * @return int[]
		 */
		private static function existing() {
			if ( null === self::$existing ) {
				global $wpdb;
				self::$existing = array_map( 'intval', (array) $wpdb->get_col( 'SELECT location_id FROM ec_location' ) );
			}
			return self::$existing;
		}
	}

	wp_easycart_staff_locations::init();

endif;
