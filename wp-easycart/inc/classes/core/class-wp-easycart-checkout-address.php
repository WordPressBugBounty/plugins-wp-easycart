<?php
/**
 * The checkout address, checked on the server ( 6.0.8, #841 ).
 *
 * A store's report: a guest order came in with a US address that had no state and no ZIP. The address was only checked in the
 * browser ( ec-store.js ec_validate_address_block() ), the server kept whatever it was sent, and without a ZIP no live rate was asked
 * for, so the order was charged $0.00 shipping. The places that take an order now check the address the session holds before it is
 * placed: the classic checkout's details step and its Place order, and the one-page checkout's Place order check, the bank transfer
 * and free completions and Amazon Pay ( ec_cartpage::order_errors() ). What the shopper types while the one-page checkout saves as they
 * go is never refused.
 *
 * The rules are the browser's, never stricter, so nothing the checkout's own form accepts is turned away:
 *
 * - every address: a country, the first address line and the town;
 * - WP EasyCart's own form ( classic, and the one-page checkout without Stripe's address box ): the region where the form lists the
 *   country's regions and the region is not optional ( Settings › Countries & Regions ), one of those regions; the postcode where the
 *   country has postcodes ( wp_easycart_address::no_postcode() ), a 5 or 9 digit ZIP in the US;
 * - an address another box filled in ( Stripe's address box, Amazon Pay ), which asks by its own rules: only the US, Canada and Australia
 *   ( FULL ), where it always asks for both, need the region and the postcode.
 *
 * @package wp-easycart
 * @since   6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_checkout_address' ) ) :

	/**
	 * What is missing from the session's checkout address.
	 */
	class wp_easycart_checkout_address {

		/**
		 * Countries every address needs a region and a postcode in, whoever's box filled it in.
		 */
		const FULL = array( 'US', 'CA', 'AU' );

		/**
		 * The regions of each country: lower-case code and name => code, and the codes the checkout lists ( ship_to_active ).
		 *
		 * @var array|null
		 */
		private static $regions = null;

		/**
		 * What is missing or wrong in one side of an address.
		 *
		 * @param object $cart_data The session ( ec_cart_data::$cart_data ) or any object with billing_* / shipping_* properties.
		 * @param string $side      billing | shipping.
		 * @param bool   $own_form  The address came from WP EasyCart's own form ( null = decide: own_form() ).
		 * @return string[] Field keys: country, address, city, state, zip.
		 */
		public static function problems( $cart_data, $side = 'billing', $own_form = null ) {
			$side     = ( 'shipping' === $side ) ? 'shipping' : 'billing';
			$own_form = ( null === $own_form ) ? self::own_form( $cart_data ) : (bool) $own_form;
			$get      = function ( $key ) use ( $cart_data, $side ) {
				$property = $side . '_' . $key;
				return ( is_object( $cart_data ) && isset( $cart_data->{ $property } ) && is_scalar( $cart_data->{ $property } ) ) ? trim( (string) $cart_data->{ $property } ) : '';
			};
			$country  = strtoupper( $get( 'country' ) );
			$out      = array();
			if ( '' === $country || '0' === $country ) {
				$out[] = 'country';
			}
			if ( '' === $get( 'address_line_1' ) ) {
				$out[] = 'address';
			}
			if ( '' === $get( 'city' ) ) {
				$out[] = 'city';
			}
			if ( ! in_array( 'country', $out, true ) ) {
				if ( self::region_needed( $country, $own_form ) ) {
					$state = $get( 'state' );
					if ( '' === $state || '0' === $state || ( self::region_checked( $own_form ) && ! self::region_known( $country, $state ) ) ) {
						$out[] = 'state';
					}
				}
				if ( self::postcode_needed( $country, $own_form ) && ! self::postcode_fits( $country, $get( 'zip' ) ) ) {
					$out[] = 'zip';
				}
			}
			/**
			 * What is missing or wrong in a checkout address before the order is placed.
			 *
			 * @since 6.0.8
			 * @param string[] $out       Field keys ( country, address, city, state, zip ); none = the address can be used.
			 * @param string   $side      billing | shipping.
			 * @param object   $cart_data The session.
			 * @param bool     $own_form  The address came from WP EasyCart's own form.
			 */
			return array_values( array_unique( (array) apply_filters( 'wp_easycart_checkout_address_problems', $out, $side, $cart_data, $own_form ) ) );
		}

		/**
		 * The session's address: the billing address, and the shipping address too when the order ships to another one.
		 *
		 * @param object $cart_data   The session.
		 * @param bool   $ships_apart The order ships, to an address of its own.
		 * @return array side => field keys, only the sides with a problem.
		 */
		public static function session_problems( $cart_data, $ships_apart ) {
			$out = array();
			foreach ( ( $ships_apart ? array( 'billing', 'shipping' ) : array( 'billing' ) ) as $side ) {
				$found = self::problems( $cart_data, $side );
				if ( ! empty( $found ) ) {
					$out[ $side ] = $found;
				}
			}
			return $out;
		}

		/**
		 * Whether the order ships to an address of its own ( the shopper ticked a different shipping address ).
		 *
		 * @param object $cart_data The session.
		 * @return bool
		 */
		public static function ships_apart( $cart_data ) {
			$choice = ( is_object( $cart_data ) && isset( $cart_data->shipping_selector ) ) ? (string) $cart_data->shipping_selector : '';
			return in_array( $choice, array( 'true', '1' ), true );
		}

		/**
		 * Whether WP EasyCart's own form took the address: never on the one-page checkout while Stripe's address box replaces it, nor
		 * for an Amazon Pay checkout ( Amazon's addresses ).
		 *
		 * @param object $cart_data The session.
		 * @return bool
		 */
		public static function own_form( $cart_data = null ) {
			if ( is_object( $cart_data ) && ! empty( $cart_data->amazon_session_id ) ) {
				return false;
			}
			$gateway = (string) get_option( 'ec_option_payment_process_method' );
			$onepage = function_exists( 'wp_easycart_onepage_active' ) && wp_easycart_onepage_active();
			return ! ( $onepage && in_array( $gateway, array( 'stripe', 'stripe_connect' ), true ) && get_option( 'ec_option_stripe_address_autocomplete' ) );
		}

		/**
		 * Whether the checkout's forms list each country's regions ( else the region is a text box ), as ec_cartpage's address fields decide.
		 *
		 * @return bool
		 */
		public static function lists_regions() {
			$gateway = (string) get_option( 'ec_option_payment_process_method' );
			if ( get_option( 'ec_option_use_country_dropdown' ) || in_array( $gateway, array( 'square', 'stripe', 'stripe_connect', 'intuit' ), true ) ) {
				return true;
			}
			return isset( $GLOBALS['ec_setting'] ) && is_object( $GLOBALS['ec_setting'] ) && method_exists( $GLOBALS['ec_setting'], 'get_shipping_method' ) && 'live' === (string) $GLOBALS['ec_setting']->get_shipping_method();
		}

		/**
		 * Must this address have a region: the country's regions are listed at checkout, its region is not optional, and the form
		 * that took the address asks for one.
		 *
		 * @param string $iso2     Country.
		 * @param bool   $own_form WP EasyCart's own form.
		 * @return bool
		 */
		public static function region_needed( $iso2, $own_form ) {
			$iso2    = strtoupper( (string) $iso2 );
			$regions = self::regions();
			if ( empty( $regions[ $iso2 ]['listed'] ) ) {
				return false;
			}
			if ( class_exists( 'wp_easycart_regions' ) && ! wp_easycart_regions::required( $iso2 ) ) {
				return false;
			}
			return in_array( $iso2, self::FULL, true ) || ( $own_form && self::lists_regions() );
		}

		/**
		 * Whether the region must be one of the country's: where the form lists them, or another box filled the address in ( it sends a
		 * region's code ). A region typed in a text box only has to be there.
		 *
		 * @param bool $own_form WP EasyCart's own form.
		 * @return bool
		 */
		public static function region_checked( $own_form ) {
			return ! $own_form || self::lists_regions();
		}

		/**
		 * Whether a region is one of the country's, by code or name in any case.
		 *
		 * @param string $iso2  Country.
		 * @param string $value Region.
		 * @return bool
		 */
		public static function region_known( $iso2, $value ) {
			$regions = self::regions();
			$iso2    = strtoupper( (string) $iso2 );
			$key     = strtolower( trim( (string) $value ) );
			return '' !== $key && isset( $regions[ $iso2 ]['names'][ $key ] );
		}

		/**
		 * Must this address have a postcode: the country has postcodes, and the form that took the address asks for one.
		 *
		 * @param string $iso2     Country.
		 * @param bool   $own_form WP EasyCart's own form.
		 * @return bool
		 */
		public static function postcode_needed( $iso2, $own_form ) {
			$iso2 = strtoupper( (string) $iso2 );
			if ( class_exists( 'wp_easycart_address' ) && in_array( $iso2, wp_easycart_address::no_postcode(), true ) ) {
				return false;
			}
			return $own_form || in_array( $iso2, self::FULL, true );
		}

		/**
		 * Whether a postcode will do: any for most countries, a 5 or 9 digit ZIP in the US ( the browser's rule, with a space too ).
		 *
		 * @param string $iso2 Country.
		 * @param string $zip  Postcode.
		 * @return bool
		 */
		public static function postcode_fits( $iso2, $zip ) {
			$zip = trim( (string) $zip );
			if ( '' === $zip ) {
				return false;
			}
			if ( 'US' === strtoupper( (string) $iso2 ) ) {
				return (bool) preg_match( '/^\d{5}(?:[ -]?\d{4})?$/', $zip );
			}
			return true;
		}

		/**
		 * Every country's regions, once a request.
		 *
		 * @return array iso2 => array( 'names' => lower-case code and name => code, 'listed' => regions the checkout lists ).
		 */
		private static function regions() {
			global $wpdb;
			if ( null === self::$regions ) {
				self::$regions = array();
				if ( isset( $wpdb ) ) {
					$rows = $wpdb->get_results( 'SELECT c.iso2_cnt, s.code_sta, s.name_sta, s.ship_to_active FROM ec_state s INNER JOIN ec_country c ON c.id_cnt = s.idcnt_sta' );
					foreach ( (array) $rows as $row ) {
						$iso2 = strtoupper( trim( (string) $row->iso2_cnt ) );
						$code = trim( (string) $row->code_sta );
						if ( '' === $iso2 || '' === $code ) {
							continue;
						}
						if ( ! isset( self::$regions[ $iso2 ] ) ) {
							self::$regions[ $iso2 ] = array(
								'names'  => array(),
								'listed' => 0,
							);
						}
						foreach ( array( $code, (string) $row->name_sta ) as $name ) {
							$name = strtolower( trim( $name ) );
							if ( '' !== $name ) {
								self::$regions[ $iso2 ]['names'][ $name ] = $code;
							}
						}
						if ( (int) $row->ship_to_active ) {
							++self::$regions[ $iso2 ]['listed'];
						}
					}
				}
			}
			return self::$regions;
		}

		/**
		 * Forget the regions read this request ( after a change to them ).
		 */
		public static function forget() {
			self::$regions = null;
		}
	}

endif;
