<?php
/**
 * WP EasyCart Admin — the ship-from address every carrier starts from ( 6.0.7, the shipping setup redesign's part 3, D9 ).
 *
 * Shipping › Carriers & labels ( wp_easycart_admin_setup_carriers ) reads and saves it here. The ship-from address ( option SHIP_FROM ) is
 * written into each carrier's own origin fields that are empty or still hold the address saved before, so no carrier class changes and
 * a carrier that ships from somewhere else keeps its own.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_shipping_carriers' ) ) :

	/**
	 * The ship-from address.
	 */
	class wp_easycart_admin_shipping_carriers {

		/** The ship-from address every carrier starts from: street, city, state, zip, country. */
		const SHIP_FROM = 'wp_easycart_ship_from';

		/** Each carrier's origin fields on Shipping settings: part => field key. */
		const ORIGIN = array(
			'usps'       => array( 'zip' => 'usps_ship_from_zip' ),
			'ups'        => array(
				'zip'     => 'ups_ship_from_zip',
				'city'    => 'ups_ship_from_city',
				'state'   => 'ups_ship_from_state',
				'country' => 'ups_country_code',
			),
			'fedex'      => array(
				'zip'     => 'fedex_ship_from_zip',
				'country' => 'fedex_country_code',
			),
			'dhl'        => array(
				'zip'     => 'dhl_ship_from_zip',
				'city'    => 'ec_option_dhl_ship_from_city',
				'country' => 'dhl_ship_from_country',
			),
			'canadapost' => array( 'zip' => 'canadapost_ship_from_zip' ),
			'auspost'    => array( 'zip' => 'auspost_ship_from_zip' ),
			'fraktjakt'  => array(
				'street'  => 'fraktjakt_address',
				'city'    => 'fraktjakt_city',
				'state'   => 'fraktjakt_state',
				'zip'     => 'fraktjakt_zip',
				'country' => 'fraktjakt_country',
			),
		);

		/** Carrier names. */
		const NAMES = array(
			'usps'       => 'USPS',
			'ups'        => 'UPS',
			'fedex'      => 'FedEx',
			'dhl'        => 'DHL Express',
			'canadapost' => 'Canada Post',
			'auspost'    => 'Australia Post',
			'fraktjakt'  => 'Fraktjakt',
		);

		/* ---- Ship-from ---- */

		/**
		 * The ship-from address: saved, else the business address in Store details, else the store's country.
		 *
		 * @return array street, city, state, zip, country
		 */
		public static function ship_from() {
			$saved = get_option( self::SHIP_FROM, null );
			$out   = array(
				'street'  => '',
				'city'    => '',
				'state'   => '',
				'zip'     => '',
				'country' => class_exists( 'wp_easycart_carriers' ) ? strtoupper( (string) wp_easycart_carriers::store_country() ) : '',
			);
			if ( is_array( $saved ) ) {
				return array_merge( $out, array_intersect_key( array_map( 'strval', $saved ), $out ) );
			}
			/* Before it is saved: the carriers' own details ( the first that has each part ). */
			foreach ( self::ORIGIN as $carrier => $parts ) {
				foreach ( $parts as $part => $key ) {
					if ( '' === $out[ $part ] || ( 'country' === $part && '' === $out['zip'] ) ) {
						$value = self::value( $key );
						if ( '' !== $value ) {
							$out[ $part ] = 'country' === $part ? strtoupper( $value ) : $value;
						}
					}
				}
			}
			return $out;
		}

		/**
		 * A Shipping settings field's value now.
		 *
		 * @param string $key Field key.
		 * @return string
		 */
		public static function value( $key ) {
			if ( ! class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				return '';
			}
			$field = wp_easycart_admin_settings_registry::field( 'shipping-settings', $key );
			if ( ! $field ) {
				return '';
			}
			return trim( (string) wp_easycart_admin_settings_registry::value( array_merge( $field, array( 'key' => $key ) ) ) );
		}

		/**
		 * Which carriers use the ship-from address and which keep their own.
		 *
		 * @return array uses ( names ), own ( name => their postcode ), unused ( names not set up )
		 */
		public static function users() {
			$from = self::ship_from();
			$out  = array(
				'uses'   => array(),
				'own'    => array(),
				'unused' => array(),
			);
			foreach ( self::ORIGIN as $carrier => $parts ) {
				if ( ! self::in_use( $carrier ) ) {
					$out['unused'][] = self::NAMES[ $carrier ];
					continue;
				}
				$zip = self::value( $parts['zip'] );
				if ( '' === $zip || self::same_zip( $zip, $from['zip'] ) ) {
					$out['uses'][] = self::NAMES[ $carrier ];
				} else {
					$out['own'][ self::NAMES[ $carrier ] ] = $zip;
				}
			}
			return $out;
		}

		/**
		 * Whether a carrier is set up at all ( any detail filled ), as its Enable switch reads it.
		 *
		 * @param string $carrier ORIGIN key.
		 * @return bool
		 */
		public static function in_use( $carrier ) {
			if ( 'fraktjakt' === $carrier ) {
				return '' !== self::value( 'fraktjakt_customer_id' ) || ( class_exists( 'wp_easycart_shipping_test' ) && 'fraktjakt' === wp_easycart_shipping_test::state()['method'] );
			}
			/* USPS, UPS and FedEx are switched on by their own Enable row ( USPS quotes through WP EasyCart's app with no account details ). */
			$switches = array(
				'usps'  => 'ec_option_usps_v3_enable',
				'ups'   => 'ec_option_ups_use_oauth',
				'fedex' => 'ec_option_fedex_use_oauth',
			);
			if ( isset( $switches[ $carrier ] ) ) {
				return '1' === self::value( $switches[ $carrier ] ) || ( 'usps' === $carrier && '' !== self::value( 'usps_user_name' ) );
			}
			return function_exists( 'ecv2_shipping_carrier_in_use' ) && (bool) ecv2_shipping_carrier_in_use( $carrier );
		}

		/** Postcodes compared without spaces and case. */
		private static function same_zip( $a, $b ) {
			return strtoupper( str_replace( ' ', '', (string) $a ) ) === strtoupper( str_replace( ' ', '', (string) $b ) );
		}

		/**
		 * Save the ship-from address and write it into each carrier in use whose origin fields are empty or still hold the address saved
		 * before ( D9 ). Fields the store's plan locks are left alone.
		 *
		 * @param array $raw street, city, state, zip, country.
		 * @return array|WP_Error written ( carrier names ), kept ( name => postcode ), locked ( names )
		 */
		public static function save_ship_from( $raw ) {
			$raw  = (array) $raw;
			$new  = array();
			foreach ( array( 'street', 'city', 'state', 'zip', 'country' ) as $part ) {
				$new[ $part ] = isset( $raw[ $part ] ) && ! is_array( $raw[ $part ] ) ? trim( sanitize_text_field( (string) $raw[ $part ] ) ) : '';
			}
			$new['country'] = strtoupper( preg_replace( '/[^A-Za-z]/', '', $new['country'] ) );
			if ( '' === $new['zip'] || '' === $new['country'] ) {
				return new WP_Error( 'wp_easycart_ship_from', __( 'Enter the postcode and country parcels leave from.', 'wp-easycart' ) );
			}
			$old = self::ship_from();
			$out = array(
				'written' => array(),
				'kept'    => array(),
				'locked'  => array(),
			);
			foreach ( self::ORIGIN as $carrier => $parts ) {
				if ( ! self::in_use( $carrier ) ) {
					continue;
				}
				$zip = self::value( $parts['zip'] );
				if ( '' !== $zip && ! self::same_zip( $zip, $old['zip'] ) && ! self::same_zip( $zip, $new['zip'] ) ) {
					$out['kept'][ self::NAMES[ $carrier ] ] = $zip;
					continue;
				}
				$wrote = false;
				foreach ( $parts as $part => $key ) {
					if ( '' === $new[ $part ] || self::value( $key ) === $new[ $part ] ) {
						continue;
					}
					$done = class_exists( 'wp_easycart_admin_setup_area' ) ? wp_easycart_admin_setup_area::write_setting( 'shipping-settings', $key, $new[ $part ] ) : new WP_Error( 'none', '' );
					if ( is_wp_error( $done ) ) {
						$out['locked'][ self::NAMES[ $carrier ] ] = true;
						continue;
					}
					$wrote = true;
				}
				if ( $wrote ) {
					$out['written'][] = self::NAMES[ $carrier ];
				}
			}
			update_option( self::SHIP_FROM, $new, false );
			$out['locked'] = array_keys( $out['locked'] );
			return $out;
		}

		/** Every country, by name. */
		public static function countries() {
			global $wpdb;
			$out = array();
			foreach ( (array) $wpdb->get_results( 'SELECT iso2_cnt, name_cnt FROM ec_country ORDER BY sort_order ASC, name_cnt ASC' ) as $row ) {
				$out[ (string) $row->iso2_cnt ] = (string) $row->name_cnt;
			}
			return $out;
		}

	}

endif;
