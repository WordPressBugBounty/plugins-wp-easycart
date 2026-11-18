<?php
/**
 * A kitchen's pace ( 6.0.8, the restaurant orders plan's 3a, D11 ): Busy adds minutes to every ASAP time for a while, and Pause stops
 * ASAP orders until a time, while shoppers can still choose a later pickup time when the store takes scheduled orders. Both switch
 * themselves off: each has an end time, and nothing is ever left on by mistake ( a pause lasts until the location closes at most ).
 *
 * Kept per location ( ec_location.busy_minutes, busy_until, paused_until, UTC; EC_UPGRADE_DB 148 ), and for a store without locations
 * in the option OPTION. Read by checkout ( wp_easycart_locations::prep_minutes() adds the busy minutes; wp_easycart_pickup treats a
 * paused kitchen as closed until the pause ends ). WP EasyCart PRO's order board, Store locations and AI tools change it.
 *
 * @package wp-easycart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_kitchen_pace' ) ) :

	/**
	 * Busy and pause.
	 */
	class wp_easycart_kitchen_pace {

		/** The database step that added the busy and pause columns to ec_location. */
		const DB = 148;

		/** The store's own pace, without locations: busy_minutes, busy_until, paused_until ( timestamps ). */
		const OPTION = 'wp_easycart_kitchen_pace';

		/** The last changes ( newest first ): location, what, minutes, until, by, at. */
		const LOG = 'wp_easycart_kitchen_pace_log';

		/** Minutes Busy can add. */
		const BUSY_MINUTES = array( 10, 20, 30 );

		/** How long Busy lasts: minutes, or close ( until the location closes today ). */
		const BUSY_FOR = array( '30', '60', 'close' );

		/** How long a pause lasts: minutes, or close. */
		const PAUSE_FOR = array( '15', '30', '60', 'close' );

		/**
		 * Kept for the request: location id => state.
		 *
		 * @var array
		 */
		private static $kept = array();

		/**
		 * The database has the busy and pause columns.
		 *
		 * @return bool
		 */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB;
		}

		/** Read the pace again ( after a change ). */
		public static function forget() {
			self::$kept = array();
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
		 * A UTC "Y-m-d H:i:s" as a timestamp, 0 for none.
		 *
		 * @param mixed $value The column.
		 * @return int
		 */
		private static function ts( $value ) {
			$value = is_string( $value ) ? trim( $value ) : '';
			if ( '' === $value || 0 === strpos( $value, '0000' ) ) {
				return 0;
			}
			$time = strtotime( $value . ' UTC' );
			return false === $time ? 0 : (int) $time;
		}

		/**
		 * A location's pace now: what is still on ( an ended busy or pause reads as off ).
		 *
		 * @param int $location_id A location, 0 for the store's own ( no locations ).
		 * @return array busy_minutes ( 0 off ), busy_until, paused_until ( timestamps, 0 off ).
		 */
		public static function state( $location_id ) {
			$location_id = max( 0, (int) $location_id );
			if ( ! isset( self::$kept[ $location_id ] ) ) {
				$raw = array(
					'busy_minutes' => 0,
					'busy_until'   => 0,
					'paused_until' => 0,
				);
				if ( 0 === $location_id ) {
					$saved = get_option( self::OPTION, array() );
					if ( is_array( $saved ) ) {
						foreach ( $raw as $key => $value ) {
							$raw[ $key ] = isset( $saved[ $key ] ) ? (int) $saved[ $key ] : 0;
						}
					}
				} elseif ( self::ready() && class_exists( 'wp_easycart_locations' ) ) {
					$row = wp_easycart_locations::get( $location_id );
					if ( is_object( $row ) ) {
						$raw['busy_minutes'] = isset( $row->busy_minutes ) ? (int) $row->busy_minutes : 0;
						$raw['busy_until']   = isset( $row->busy_until ) ? self::ts( $row->busy_until ) : 0;
						$raw['paused_until'] = isset( $row->paused_until ) ? self::ts( $row->paused_until ) : 0;
					}
				}
				self::$kept[ $location_id ] = $raw;
			}
			$state = self::$kept[ $location_id ];
			$now   = self::now();
			if ( $state['busy_until'] <= $now || $state['busy_minutes'] <= 0 ) {
				$state['busy_minutes'] = 0;
				$state['busy_until']   = 0;
			}
			if ( $state['paused_until'] <= $now ) {
				$state['paused_until'] = 0;
			}
			/**
			 * A location's busy and pause now.
			 *
			 * @since 6.0.8
			 * @param array $state       busy_minutes, busy_until, paused_until.
			 * @param int   $location_id The location ( 0: the store's own ).
			 */
			return (array) apply_filters( 'wp_easycart_kitchen_pace', $state, $location_id );
		}

		/**
		 * The minutes Busy adds to a location's ASAP time now ( 0 when not busy ).
		 *
		 * @param int $location_id A location, 0 for the store's own.
		 * @return int
		 */
		public static function busy_extra( $location_id ) {
			$state = self::state( $location_id );
			return max( 0, (int) $state['busy_minutes'] );
		}

		/**
		 * When a location's pause ends ( a timestamp ), 0 when it is not paused.
		 *
		 * @param int $location_id A location, 0 for the store's own.
		 * @return int
		 */
		public static function paused_until( $location_id ) {
			$state = self::state( $location_id );
			return (int) $state['paused_until'];
		}

		/**
		 * When the location's restaurant hours open now end ( a timestamp ), 0 when it is closed now.
		 *
		 * @param int $location_id A location, 0 for the store's own.
		 * @return int
		 */
		public static function closes( $location_id ) {
			if ( ! class_exists( 'wp_easycart_store_hours' ) || ! class_exists( 'wp_easycart_pickup' ) ) {
				return 0;
			}
			$hours = wp_easycart_store_hours::covering( 'restaurant', wp_easycart_pickup::now(), $location_id > 0 ? (int) $location_id : null );
			return $hours ? $hours['closes']->getTimestamp() : 0;
		}

		/**
		 * When a busy or pause asked for "for" a while ends: now and the minutes, or close ( the location's closing time today ), never
		 * past the closing time.
		 *
		 * @param int    $location_id A location, 0 for the store's own.
		 * @param string $length         Minutes, or close.
		 * @return int|WP_Error A timestamp.
		 */
		public static function until( $location_id, $length ) {
			$closes = self::closes( $location_id );
			if ( $closes <= 0 ) {
				return new WP_Error( 'wp_easycart_kitchen_closed', __( 'This location is closed now, so there is nothing to pause or slow down.', 'wp-easycart' ) );
			}
			$length = (string) $length;
			if ( 'close' === $length ) {
				return $closes;
			}
			$minutes = (int) $length;
			if ( $minutes <= 0 ) {
				return new WP_Error( 'wp_easycart_kitchen_pace_for', __( 'Choose how long it lasts.', 'wp-easycart' ) );
			}
			return min( $closes, self::now() + $minutes * MINUTE_IN_SECONDS );
		}

		/**
		 * Busy: every ASAP time at the location moves on by some minutes for a while.
		 *
		 * @param int    $location_id A location, 0 for the store's own.
		 * @param int    $minutes     10, 20 or 30 ( BUSY_MINUTES ).
		 * @param string $length         30, 60 or close ( BUSY_FOR ).
		 * @param string $by          Who, for the log.
		 * @return array|WP_Error The state.
		 */
		public static function set_busy( $location_id, $minutes, $length, $by = '' ) {
			$minutes = (int) $minutes;
			if ( ! in_array( $minutes, self::BUSY_MINUTES, true ) ) {
				return new WP_Error( 'wp_easycart_kitchen_busy_minutes', __( 'Busy adds 10, 20 or 30 minutes.', 'wp-easycart' ) );
			}
			if ( ! in_array( (string) $length, self::BUSY_FOR, true ) ) {
				return new WP_Error( 'wp_easycart_kitchen_pace_for', __( 'Busy lasts 30 minutes, an hour or until you close.', 'wp-easycart' ) );
			}
			$until = self::until( $location_id, $length );
			if ( is_wp_error( $until ) ) {
				return $until;
			}
			return self::write(
				$location_id,
				array(
					'busy_minutes' => $minutes,
					'busy_until'   => $until,
				),
				'busy',
				$by
			);
		}

		/**
		 * End Busy now.
		 *
		 * @param int    $location_id A location, 0 for the store's own.
		 * @param string $by          Who.
		 * @return array|WP_Error The state.
		 */
		public static function end_busy( $location_id, $by = '' ) {
			return self::write(
				$location_id,
				array(
					'busy_minutes' => 0,
					'busy_until'   => 0,
				),
				'busy_end',
				$by
			);
		}

		/**
		 * Pause: no ASAP orders at the location until a time; shoppers can still choose a pickup time after it.
		 *
		 * @param int    $location_id A location, 0 for the store's own.
		 * @param string $length         15, 30, 60 or close ( PAUSE_FOR ).
		 * @param string $by          Who.
		 * @return array|WP_Error The state.
		 */
		public static function pause( $location_id, $length, $by = '' ) {
			if ( ! in_array( (string) $length, self::PAUSE_FOR, true ) ) {
				return new WP_Error( 'wp_easycart_kitchen_pace_for', __( 'A pause lasts 15, 30 or 60 minutes, or until you close.', 'wp-easycart' ) );
			}
			$until = self::until( $location_id, $length );
			if ( is_wp_error( $until ) ) {
				return $until;
			}
			return self::write( $location_id, array( 'paused_until' => $until ), 'pause', $by );
		}

		/**
		 * End a pause now.
		 *
		 * @param int    $location_id A location, 0 for the store's own.
		 * @param string $by          Who.
		 * @return array|WP_Error The state.
		 */
		public static function resume( $location_id, $by = '' ) {
			return self::write( $location_id, array( 'paused_until' => 0 ), 'resume', $by );
		}

		/**
		 * Write a location's pace.
		 *
		 * @param int    $location_id A location, 0 for the store's own.
		 * @param array  $fields      busy_minutes, busy_until, paused_until ( timestamps, 0 none ).
		 * @param string $what        busy | busy_end | pause | resume.
		 * @param string $by          Who.
		 * @return array|WP_Error The state.
		 */
		private static function write( $location_id, $fields, $what, $by ) {
			global $wpdb;
			$location_id = max( 0, (int) $location_id );
			if ( 0 === $location_id ) {
				$saved = get_option( self::OPTION, array() );
				$saved = is_array( $saved ) ? $saved : array();
				foreach ( $fields as $key => $value ) {
					$saved[ $key ] = (int) $value;
				}
				update_option( self::OPTION, $saved, false );
			} else {
				if ( ! self::ready() ) {
					return new WP_Error( 'wp_easycart_kitchen_pace_db', __( 'Update WP EasyCart’s database first: open any EasyCart screen.', 'wp-easycart' ) );
				}
				if ( ! class_exists( 'wp_easycart_locations' ) || ! wp_easycart_locations::get( $location_id ) ) {
					return new WP_Error( 'wp_easycart_kitchen_location', __( 'That location is not there.', 'wp-easycart' ) );
				}
				$data = array();
				foreach ( $fields as $key => $value ) {
					if ( 'busy_minutes' === $key ) {
						$data[ $key ] = (int) $value > 0 ? (int) $value : null;
					} else {
						$data[ $key ] = (int) $value > 0 ? gmdate( 'Y-m-d H:i:s', (int) $value ) : null;
					}
				}
				if ( false === $wpdb->update( 'ec_location', $data, array( 'location_id' => $location_id ) ) ) {
					return new WP_Error( 'wp_easycart_kitchen_pace_db', __( 'That didn’t save. Try again.', 'wp-easycart' ) );
				}
				wp_easycart_locations::forget();
			}
			self::forget();
			$state = self::state( $location_id );
			$log   = get_option( self::LOG, array() );
			$log   = is_array( $log ) ? $log : array();
			array_unshift(
				$log,
				array(
					'location' => $location_id,
					'what'     => $what,
					'minutes'  => (int) $state['busy_minutes'],
					'until'    => 'pause' === $what ? (int) $state['paused_until'] : (int) $state['busy_until'],
					'by'       => (string) $by,
					'at'       => time(),
				)
			);
			update_option( self::LOG, array_slice( $log, 0, 30 ), false );
			/**
			 * A kitchen's busy or pause changed.
			 *
			 * @since 6.0.8
			 * @param int    $location_id The location ( 0: the store's own ).
			 * @param string $what        busy | busy_end | pause | resume.
			 * @param array  $state       busy_minutes, busy_until, paused_until.
			 * @param string $by          Who.
			 */
			do_action( 'wp_easycart_kitchen_pace_changed', $location_id, $what, $state, $by );
			return $state;
		}

		/**
		 * The recent changes, newest first.
		 *
		 * @param int|null $location_id Only this location's, or every one.
		 * @return array[]
		 */
		public static function log( $location_id = null ) {
			$log = get_option( self::LOG, array() );
			$log = is_array( $log ) ? $log : array();
			if ( null === $location_id ) {
				return $log;
			}
			return array_values(
				array_filter(
					$log,
					function ( $entry ) use ( $location_id ) {
						return isset( $entry['location'] ) && (int) $entry['location'] === (int) $location_id;
					}
				)
			);
		}
	}

endif;
