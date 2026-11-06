<?php
/**
 * WP EasyCart — the countries and regions the store ships to, from code ( WP EasyCart API ) ( 6.0.7 ).
 *
 * The static class wp_easycart_country_writer switches shipping to a country ( ec_country.ship_to_active ) or a region
 * ( ec_state.ship_to_active ) on or off, and sets whether checkout asks for a country's region ( ec_country.region_required:
 * automatic, required, optional ), the way Settings › Countries & Regions does. It fires the hooks that screen fires
 * ( wpeasycart_country_updated, wpeasycart_state_updated ) and forgets what checkout read ( the country and region lists, the
 * address formats ), never the whole object cache. The screen's Ship to switches go through it.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_country_writer' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.
	/**
	 * Countries and regions from code.
	 */
	class wp_easycart_country_writer {
		// phpcs:enable PEAR.NamingConventions.ValidClassName

		/**
		 * How checkout decides whether to ask for a country's region: the stored value of each ( NULL = WP EasyCart decides ).
		 */
		const REGION_RULES = array(
			'automatic' => null,
			'required'  => 1,
			'optional'  => 0,
		);

		/**
		 * A country row, or null.
		 *
		 * @param int $country_id ec_country.id_cnt.
		 * @return object|null
		 */
		public static function country( $country_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_country WHERE id_cnt = %d', (int) $country_id ) );
			return $row ? $row : null;
		}

		/**
		 * A region row, or null.
		 *
		 * @param int $state_id ec_state.id_sta.
		 * @return object|null
		 */
		public static function state( $state_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_state WHERE id_sta = %d', (int) $state_id ) );
			return $row ? $row : null;
		}

		/**
		 * Ship to a country, or stop. Its regions keep their own switches ( the screen's rule: a country switched back on ships to the
		 * regions it shipped to before ).
		 *
		 * @param int  $country_id ec_country.id_cnt.
		 * @param bool $on         Ship there.
		 * @return bool|WP_Error Whether it changed, or wp_easycart_country_not_found.
		 */
		public static function set_shipping( $country_id, $on ) {
			global $wpdb;
			$row = self::country( $country_id );
			if ( ! $row ) {
				return self::not_found();
			}
			$on = $on ? 1 : 0;
			if ( $on === (int) $row->ship_to_active ) {
				return false;
			}
			$wpdb->update( 'ec_country', array( 'ship_to_active' => $on ), array( 'id_cnt' => (int) $row->id_cnt ), array( '%d' ), array( '%d' ) );
			self::changed();
			/**
			 * A country was changed ( Settings › Countries & Regions, the WP EasyCart API ).
			 *
			 * @since 6.0.0
			 * @param int $country_id ec_country.id_cnt.
			 */
			do_action( 'wpeasycart_country_updated', (int) $row->id_cnt );
			return true;
		}

		/**
		 * Ship to a region, or stop.
		 *
		 * @param int  $state_id ec_state.id_sta.
		 * @param bool $on       Ship there.
		 * @return bool|WP_Error Whether it changed, or wp_easycart_state_not_found.
		 */
		public static function set_region_shipping( $state_id, $on ) {
			global $wpdb;
			$row = self::state( $state_id );
			if ( ! $row ) {
				return new WP_Error( 'wp_easycart_state_not_found', __( 'There is no region with that ID.', 'wp-easycart' ) );
			}
			$on = $on ? 1 : 0;
			if ( $on === (int) $row->ship_to_active ) {
				return false;
			}
			$wpdb->update( 'ec_state', array( 'ship_to_active' => $on ), array( 'id_sta' => (int) $row->id_sta ), array( '%d' ), array( '%d' ) );
			self::changed();
			/**
			 * A region was changed ( Settings › Countries & Regions, the WP EasyCart API ).
			 *
			 * @since 6.0.0
			 * @param int $state_id ec_state.id_sta.
			 */
			do_action( 'wpeasycart_state_updated', (int) $row->id_sta );
			return true;
		}

		/**
		 * Whether checkout asks for a country's region: automatic ( WP EasyCart decides: optional for the countries
		 * wp_easycart_regions::optional_by_default() names ), required or optional.
		 *
		 * @param int    $country_id ec_country.id_cnt.
		 * @param string $rule       A REGION_RULES key.
		 * @return bool|WP_Error Whether it changed, or wp_easycart_country_not_found / wp_easycart_region_rule ( not a rule, or the
		 *                       database update that adds the column has not run ).
		 */
		public static function set_region_rule( $country_id, $rule ) {
			global $wpdb;
			$rule = sanitize_key( (string) $rule );
			if ( ! array_key_exists( $rule, self::REGION_RULES ) ) {
				return new WP_Error( 'wp_easycart_region_rule', __( 'The region rule is automatic, required or optional.', 'wp-easycart' ) );
			}
			if ( class_exists( 'wp_easycart_regions' ) && ! wp_easycart_regions::ready() ) {
				return new WP_Error( 'wp_easycart_region_rule', __( 'The region rule needs the WP EasyCart database update to finish first.', 'wp-easycart' ) );
			}
			$row = self::country( $country_id );
			if ( ! $row ) {
				return self::not_found();
			}
			$want = self::REGION_RULES[ $rule ];
			$now  = ( isset( $row->region_required ) && null !== $row->region_required && '' !== (string) $row->region_required ) ? (int) $row->region_required : null;
			if ( $want === $now ) {
				return false;
			}
			if ( null === $want ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_country SET region_required = NULL WHERE id_cnt = %d', (int) $row->id_cnt ) );
			} else {
				$wpdb->update( 'ec_country', array( 'region_required' => $want ), array( 'id_cnt' => (int) $row->id_cnt ), array( '%d' ), array( '%d' ) );
			}
			self::changed();
			/** This action is documented in self::set_shipping(). */
			do_action( 'wpeasycart_country_updated', (int) $row->id_cnt );
			return true;
		}

		/**
		 * The rule a country row holds ( a REGION_RULES key ).
		 *
		 * @param object $row ec_country row.
		 * @return string
		 */
		public static function region_rule( $row ) {
			$stored = ( is_object( $row ) && isset( $row->region_required ) && null !== $row->region_required && '' !== (string) $row->region_required ) ? (int) $row->region_required : null;
			return null === $stored ? 'automatic' : ( 1 === $stored ? 'required' : 'optional' );
		}

		/**
		 * Countries or regions changed: checkout reads its country and region lists again ( never the whole object cache: with
		 * Redis or Memcached that empties every transient of the site ).
		 */
		public static function changed() {
			wp_cache_delete( 'wpeasycart-countries' );
			wp_cache_delete( 'wpeasycart-states' );
			if ( class_exists( 'ec_countries' ) && isset( $GLOBALS['ec_countries'] ) ) {
				$GLOBALS['ec_countries'] = new ec_countries(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WP EasyCart's own global country list, rebuilt.
			}
			if ( class_exists( 'wp_easycart_regions' ) ) {
				wp_easycart_regions::forget();
			}
			if ( class_exists( 'wp_easycart_address' ) ) {
				wp_easycart_address::forget();
			}
			if ( class_exists( 'wp_easycart_admin_setup_shipping' ) ) {
				wp_easycart_admin_setup_shipping::forget();
			}
		}

		/**
		 * The answer for a country that is not there.
		 *
		 * @return WP_Error
		 */
		private static function not_found() {
			return new WP_Error( 'wp_easycart_country_not_found', __( 'There is no country with that ID.', 'wp-easycart' ) );
		}
	}

endif;
