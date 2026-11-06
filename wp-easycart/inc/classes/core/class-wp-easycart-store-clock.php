<?php
/**
 * The store's clock ( 6.0.7, the AI store makeover's Batch 2: https://claude.ai/artifact/NyZiEAqhEEpsZVQ3UkhztK ).
 *
 * WordPress's time zone decides when a restaurant opens, which pickup days are offered, order dates and reports. A new WordPress site is on
 * UTC, so a coffee shop in Washington set to open at 5am took orders from 9pm Pacific ( case study L13, L36 ), and nothing said why.
 * This class says when the time zone can't be the store's ( problem() ), which zone fits the store's country and state ( suggested() ),
 * and changes it with a settings history row ( set() ). It writes only WordPress's own timezone_string option, so the whole site follows.
 *
 * @package WP EasyCart
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_store_clock' ) ) :

	/**
	 * The store's time zone: the one it is on, the one that fits its place, and the change between them.
	 */
	class wp_easycart_store_clock {

		/** US states: the zone most of each state's people are in. */
		const US = array(
			'AL' => 'America/Chicago',
			'AK' => 'America/Anchorage',
			'AZ' => 'America/Phoenix',
			'AR' => 'America/Chicago',
			'CA' => 'America/Los_Angeles',
			'CO' => 'America/Denver',
			'CT' => 'America/New_York',
			'DE' => 'America/New_York',
			'DC' => 'America/New_York',
			'FL' => 'America/New_York',
			'GA' => 'America/New_York',
			'HI' => 'Pacific/Honolulu',
			'ID' => 'America/Boise',
			'IL' => 'America/Chicago',
			'IN' => 'America/Indiana/Indianapolis',
			'IA' => 'America/Chicago',
			'KS' => 'America/Chicago',
			'KY' => 'America/Kentucky/Louisville',
			'LA' => 'America/Chicago',
			'ME' => 'America/New_York',
			'MD' => 'America/New_York',
			'MA' => 'America/New_York',
			'MI' => 'America/Detroit',
			'MN' => 'America/Chicago',
			'MS' => 'America/Chicago',
			'MO' => 'America/Chicago',
			'MT' => 'America/Denver',
			'NE' => 'America/Chicago',
			'NV' => 'America/Los_Angeles',
			'NH' => 'America/New_York',
			'NJ' => 'America/New_York',
			'NM' => 'America/Denver',
			'NY' => 'America/New_York',
			'NC' => 'America/New_York',
			'ND' => 'America/Chicago',
			'OH' => 'America/New_York',
			'OK' => 'America/Chicago',
			'OR' => 'America/Los_Angeles',
			'PA' => 'America/New_York',
			'RI' => 'America/New_York',
			'SC' => 'America/New_York',
			'SD' => 'America/Chicago',
			'TN' => 'America/Chicago',
			'TX' => 'America/Chicago',
			'UT' => 'America/Denver',
			'VT' => 'America/New_York',
			'VA' => 'America/New_York',
			'WA' => 'America/Los_Angeles',
			'WV' => 'America/New_York',
			'WI' => 'America/Chicago',
			'WY' => 'America/Denver',
			'PR' => 'America/Puerto_Rico',
			'VI' => 'America/St_Thomas',
			'GU' => 'Pacific/Guam',
		);

		/** Canadian provinces and territories. */
		const CA = array(
			'AB' => 'America/Edmonton',
			'BC' => 'America/Vancouver',
			'MB' => 'America/Winnipeg',
			'NB' => 'America/Moncton',
			'NL' => 'America/St_Johns',
			'NS' => 'America/Halifax',
			'NT' => 'America/Edmonton',
			'NU' => 'America/Iqaluit',
			'ON' => 'America/Toronto',
			'PE' => 'America/Halifax',
			'QC' => 'America/Toronto',
			'SK' => 'America/Regina',
			'YT' => 'America/Whitehorse',
		);

		/** Australian states and territories. */
		const AU = array(
			'ACT' => 'Australia/Sydney',
			'NSW' => 'Australia/Sydney',
			'NT'  => 'Australia/Darwin',
			'QLD' => 'Australia/Brisbane',
			'SA'  => 'Australia/Adelaide',
			'TAS' => 'Australia/Hobart',
			'VIC' => 'Australia/Melbourne',
			'WA'  => 'Australia/Perth',
		);

		/** Countries with several zones where most people share one ( their capital's ). */
		const MAIN = array(
			'AR' => 'America/Argentina/Buenos_Aires',
			'BR' => 'America/Sao_Paulo',
			'CD' => 'Africa/Kinshasa',
			'CL' => 'America/Santiago',
			'CN' => 'Asia/Shanghai',
			'DE' => 'Europe/Berlin',
			'EC' => 'America/Guayaquil',
			'ES' => 'Europe/Madrid',
			'ID' => 'Asia/Jakarta',
			'KZ' => 'Asia/Almaty',
			'MN' => 'Asia/Ulaanbaatar',
			'MX' => 'America/Mexico_City',
			'MY' => 'Asia/Kuala_Lumpur',
			'NZ' => 'Pacific/Auckland',
			'PT' => 'Europe/Lisbon',
			'RU' => 'Europe/Moscow',
			'UA' => 'Europe/Kyiv',
		);

		/**
		 * The zone WordPress is on: a named zone ( America/Los_Angeles ), or '' with an offset in hours for UTC or a manual offset.
		 *
		 * @return array zone, offset ( hours ).
		 */
		public static function current() {
			$zone = (string) get_option( 'timezone_string', '' );
			if ( '' !== $zone && ! in_array( $zone, timezone_identifiers_list(), true ) ) {
				$zone = '';
			}
			return array(
				'zone'   => 'UTC' === $zone ? '' : $zone,
				'offset' => '' === $zone || 'UTC' === $zone ? (float) get_option( 'gmt_offset', 0 ) : null,
			);
		}

		/**
		 * The zones of a country.
		 *
		 * @param string $cc Country.
		 * @return array
		 */
		public static function zones_for( $cc ) {
			$cc = strtoupper( (string) $cc );
			if ( 2 !== strlen( $cc ) ) {
				return array();
			}
			$zones = DateTimeZone::listIdentifiers( DateTimeZone::PER_COUNTRY, $cc );
			return is_array( $zones ) ? $zones : array();
		}

		/**
		 * The zone that fits a store's country and state, or '' when it can't be told ( a US store with no state ).
		 *
		 * @param string $cc    Country ( default: the store's ).
		 * @param string $state State or province code ( default: the tax setup's, which the setup wizard asks ).
		 * @return string
		 */
		public static function suggested( $cc = null, $state = null ) {
			$cc    = strtoupper( null === $cc ? self::store_country() : (string) $cc );
			$state = strtoupper( null === $state ? self::store_state( $cc ) : (string) $state );
			$known = timezone_identifiers_list();
			$zone  = '';
			if ( 'US' === $cc || 'CA' === $cc || 'AU' === $cc ) {
				$map  = constant( __CLASS__ . '::' . $cc );
				$zone = isset( $map[ $state ] ) ? $map[ $state ] : '';
			} elseif ( isset( self::MAIN[ $cc ] ) ) {
				$zone = self::MAIN[ $cc ];
				if ( 'Europe/Kyiv' === $zone && ! in_array( $zone, $known, true ) ) {
					$zone = 'Europe/Kiev';
				}
			} else {
				$zones = self::zones_for( $cc );
				$zone  = 1 === count( $zones ) ? $zones[0] : '';
			}
			/**
			 * The time zone suggested for a store.
			 *
			 * @since 6.0.7
			 * @param string $zone  Zone, or ''.
			 * @param string $cc    Country.
			 * @param string $state State or province.
			 */
			$zone = (string) apply_filters( 'wp_easycart_store_clock_suggested', $zone, $cc, $state );
			return in_array( $zone, $known, true ) ? $zone : '';
		}

		/**
		 * Why the clock can't be the store's, or null: utc ( a new WordPress site's UTC, for a store whose zone is not UTC all year ),
		 * offset ( a manual offset where the store's zone changes for daylight saving time or differs ), foreign ( a named zone outside
		 * the store's country ).
		 *
		 * @return array|null code, zone ( suggested ), now ( words ), text.
		 */
		public static function problem() {
			$cc = self::store_country();
			if ( '' === $cc ) {
				return null;
			}
			$now       = self::current();
			$suggested = self::suggested( $cc );
			$code      = '';
			if ( '' === $now['zone'] ) {
				if ( '' !== $suggested && self::always_offset( $suggested, (float) $now['offset'] ) ) {
					return null;
				}
				if ( '' === $suggested && ! in_array( $cc, array( 'US', 'CA', 'AU' ), true ) ) {
					return null;
				}
				$code = 0.0 === (float) $now['offset'] ? 'utc' : 'offset';
			} elseif ( ! in_array( $now['zone'], self::zones_for( $cc ), true ) && ! self::same_rules( $now['zone'], $suggested ) ) {
				$code = 'foreign';
			}
			if ( '' === $code ) {
				return null;
			}
			$here = self::label( $now['zone'], $now['offset'] );
			$name = self::country_name( $cc );
			if ( 'foreign' === $code ) {
				/* translators: 1: zone, 2: country */
				$text = sprintf( __( 'The store is in %2$s but its clock is %1$s time, so store hours, pickup times and order dates follow that clock.', 'wp-easycart' ), $here, $name );
			} elseif ( 'offset' === $code ) {
				/* translators: %s: offset, such as UTC−8 */
				$text = sprintf( __( 'The clock is a fixed %s, which doesn’t change for daylight saving time: store hours and pickup times are an hour out for part of the year.', 'wp-easycart' ), $here );
			} else {
				$text = __( 'The clock is on UTC, a new WordPress site’s setting: store hours, pickup times and order dates are read in it, not in the store’s own time.', 'wp-easycart' );
			}
			if ( '' !== $suggested ) {
				/* translators: %s: zone, such as Los Angeles ( UTC−8 ) */
				$text .= ' ' . sprintf( __( 'The store’s place is on %s time.', 'wp-easycart' ), self::label( $suggested ) );
			} else {
				$text .= ' ' . __( 'Choose the zone the store is in.', 'wp-easycart' );
			}
			return array(
				'code' => $code,
				'zone' => $suggested,
				'now'  => $here,
				'text' => $text,
			);
		}

		/**
		 * A zone in words: "Los Angeles ( UTC−8 )", or "UTC" / "UTC+5:30" for an offset.
		 *
		 * @param string     $zone   Zone, or ''.
		 * @param float|null $offset Hours, for an offset.
		 * @return string
		 */
		public static function label( $zone, $offset = null ) {
			if ( '' === (string) $zone ) {
				return self::offset_text( (float) $offset );
			}
			try {
				$tz    = new DateTimeZone( (string) $zone );
				$hours = $tz->getOffset( new DateTime( 'now', $tz ) ) / 3600;
			} catch ( Exception $e ) {
				return (string) $zone;
			}
			$city = str_replace( '_', ' ', preg_replace( '#^.*/#', '', (string) $zone ) );
			return $city . ' ( ' . self::offset_text( $hours ) . ' )';
		}

		/**
		 * The zones offered for a store: the country's, the suggested one first, then the one in use.
		 *
		 * @param string $cc Country.
		 * @return array zone => words.
		 */
		public static function choices( $cc = null ) {
			$cc        = null === $cc ? self::store_country() : strtoupper( (string) $cc );
			$suggested = self::suggested( $cc );
			$zones     = self::zones_for( $cc );
			$out       = array();
			if ( '' !== $suggested ) {
				$out[ $suggested ] = self::label( $suggested );
			}
			foreach ( $zones as $zone ) {
				$out[ $zone ] = self::label( $zone );
			}
			$now = self::current();
			if ( '' !== $now['zone'] && ! isset( $out[ $now['zone'] ] ) ) {
				$out[ $now['zone'] ] = self::label( $now['zone'] );
			}
			return $out;
		}

		/**
		 * A zone named by an assistant or a person: a zone id ( America/Los_Angeles ), or a city in it ( "Los Angeles" ), or ''.
		 *
		 * @param string $value Words.
		 * @return string
		 */
		public static function zone_of( $value ) {
			$value = trim( (string) $value );
			$known = timezone_identifiers_list();
			if ( in_array( $value, $known, true ) ) {
				return 'UTC' === $value ? '' : $value;
			}
			$key = strtolower( str_replace( ' ', '_', $value ) );
			foreach ( $known as $zone ) {
				if ( strtolower( $zone ) === $key || strtolower( preg_replace( '#^.*/#', '', $zone ) ) === $key ) {
					return 'UTC' === $zone ? '' : $zone;
				}
			}
			return '';
		}

		/**
		 * Change WordPress's time zone, with a settings history row ( Undo puts the old one back ).
		 *
		 * @param string $zone A named zone.
		 * @return true|WP_Error
		 */
		public static function set( $zone ) {
			$zone = (string) $zone;
			if ( 'UTC' === $zone || ! in_array( $zone, timezone_identifiers_list(), true ) ) {
				return new WP_Error( 'wp_easycart_store_clock_zone', __( 'Choose a named time zone, such as America/Los_Angeles: one that follows daylight saving time.', 'wp-easycart' ) );
			}
			$before = get_option( 'timezone_string', null );
			$now    = self::current();
			if ( (string) $before === $zone ) {
				return true;
			}
			update_option( 'timezone_string', $zone );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::note(
					array(
						'key'      => 'timezone_string',
						'label'    => __( 'Time zone ( WordPress’s, for the whole site )', 'wp-easycart' ),
						'old'      => $before,
						'new'      => $zone,
						'old_text' => self::label( $now['zone'], $now['offset'] ),
						'new_text' => self::label( $zone ),
					)
				);
			}
			/**
			 * WP EasyCart changed WordPress's time zone.
			 *
			 * @since 6.0.7
			 * @param string $zone   The new zone.
			 * @param mixed  $before The old timezone_string.
			 */
			do_action( 'wp_easycart_store_clock_set', $zone, $before );
			return true;
		}

		/**
		 * The setup wizard's location step: a site still on UTC or a manual offset takes the zone that fits the country and state. A zone
		 * the owner chose is never changed.
		 *
		 * @param string $cc    Country.
		 * @param string $state State or province.
		 * @return string The zone set, or ''.
		 */
		public static function follow_place( $cc, $state = '' ) {
			$now = self::current();
			if ( '' !== $now['zone'] ) {
				return '';
			}
			$zone = self::suggested( $cc, $state );
			if ( '' === $zone || self::always_offset( $zone, (float) $now['offset'] ) ) {
				return '';
			}
			return true === self::set( $zone ) ? $zone : '';
		}

		/* ---- Helpers ---- */

		/** The store's country ( Store details ), or ''. */
		private static function store_country() {
			return class_exists( 'wp_easycart_carriers' ) ? strtoupper( (string) wp_easycart_carriers::store_country() ) : strtoupper( (string) get_option( 'ec_option_store_country', '' ) );
		}

		/**
		 * The store's state or province, from the tax setup's choices ( the setup wizard and Store setup › Tax ask it ).
		 *
		 * @param string $cc Country.
		 * @return string
		 */
		private static function store_state( $cc ) {
			if ( class_exists( 'wp_easycart_tax_setup' ) && method_exists( 'wp_easycart_tax_setup', 'choices' ) ) {
				$choices = wp_easycart_tax_setup::choices( $cc );
				if ( ! empty( $choices['state'] ) ) {
					return strtoupper( (string) $choices['state'] );
				}
			}
			return '';
		}

		/**
		 * A country's name.
		 *
		 * @param string $cc Country.
		 * @return string
		 */
		private static function country_name( $cc ) {
			global $wpdb;
			$name = $wpdb->get_var( $wpdb->prepare( 'SELECT name_cnt FROM ec_country WHERE iso2_cnt = %s LIMIT 1', $cc ) );
			return $name ? (string) $name : (string) $cc;
		}

		/**
		 * Whether a zone is a fixed offset all year ( no daylight saving time ) equal to the offset given.
		 *
		 * @param string $zone   Zone.
		 * @param float  $offset Hours.
		 * @return bool
		 */
		private static function always_offset( $zone, $offset ) {
			try {
				$tz    = new DateTimeZone( $zone );
				$start = new DateTime( gmdate( 'Y' ) . '-01-01', new DateTimeZone( 'UTC' ) );
				$end   = new DateTime( ( (int) gmdate( 'Y' ) + 1 ) . '-01-01', new DateTimeZone( 'UTC' ) );
				$list  = $tz->getTransitions( $start->getTimestamp(), $end->getTimestamp() );
			} catch ( Exception $e ) {
				return false;
			}
			foreach ( (array) $list as $transition ) {
				if ( abs( $transition['offset'] / 3600 - $offset ) > 0.01 ) {
					return false;
				}
			}
			return true;
		}

		/**
		 * Whether two zones keep the same time all year ( a zone of another country with the same rules, such as Europe/Paris and
		 * Europe/Berlin ).
		 *
		 * @param string $a Zone.
		 * @param string $b Zone.
		 * @return bool
		 */
		private static function same_rules( $a, $b ) {
			if ( '' === (string) $a || '' === (string) $b ) {
				return false;
			}
			try {
				$year = (int) gmdate( 'Y' );
				foreach ( array( '-01-15', '-04-15', '-07-15', '-10-15' ) as $day ) {
					$at = new DateTime( $year . $day . ' 12:00', new DateTimeZone( 'UTC' ) );
					if ( ( new DateTimeZone( $a ) )->getOffset( $at ) !== ( new DateTimeZone( $b ) )->getOffset( $at ) ) {
						return false;
					}
				}
			} catch ( Exception $e ) {
				return false;
			}
			return true;
		}

		/**
		 * An offset in words: UTC, UTC−8, UTC+5:30.
		 *
		 * @param float $hours Hours.
		 * @return string
		 */
		private static function offset_text( $hours ) {
			if ( abs( $hours ) < 0.01 ) {
				return 'UTC';
			}
			$sign    = $hours < 0 ? '−' : '+';
			$hours   = abs( $hours );
			$whole   = (int) floor( $hours );
			$minutes = (int) round( ( $hours - $whole ) * 60 );
			return 'UTC' . $sign . $whole . ( $minutes ? ':' . sprintf( '%02d', $minutes ) : '' );
		}
	}

endif;
