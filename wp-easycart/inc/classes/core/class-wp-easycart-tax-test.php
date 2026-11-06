<?php
/**
 * WP EasyCart — tax test addresses ( 6.0.7, D11 of the Payments and Taxes plan ).
 *
 * What a shopper pays for a sample order ( $100 of goods and $10 shipping, or one of the store's products ) at a few addresses, worked
 * out the way checkout does ( ec_tax, with the cart session's address swapped in and put back ), each tax line with its rate and why.
 * A business with a VAT number is priced as if VIES or HMRC had confirmed the number, so the page shows what checkout does for a real
 * one without asking either. While a tax service works out tax ( TaxCloud, TaxJar, Avalara AvaTax … ) the built-in rates are not what
 * checkout charges, so each address is asked of the service only on request ( ask(): one request each ).
 *
 * The store keeps up to MAX addresses and the sample in option OPTION; until it saves its own, four for its country are used
 * ( defaults() ). Each address remembers the total it last showed, so Settings › Taxes marks one that moved after a change until it is
 * looked at. Settings › Taxes and the AI assistant's tax tools use this class.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_tax_test' ) ) :

	/**
	 * Tax test addresses.
	 */
	class wp_easycart_tax_test {

		/** The saved addresses, the sample order and what each showed last. */
		const OPTION = 'wp_easycart_tax_test';

		/** Most addresses kept. */
		const MAX = 10;

		/** A US state's sample place: its capital and a ZIP there. */
		const US_PLACES = array(
			'AL' => array( 'Montgomery', '36104' ),
			'AK' => array( 'Juneau', '99801' ),
			'AZ' => array( 'Phoenix', '85003' ),
			'AR' => array( 'Little Rock', '72201' ),
			'CA' => array( 'Sacramento', '95814' ),
			'CO' => array( 'Denver', '80202' ),
			'CT' => array( 'Hartford', '06103' ),
			'DE' => array( 'Dover', '19901' ),
			'DC' => array( 'Washington', '20001' ),
			'FL' => array( 'Tallahassee', '32301' ),
			'GA' => array( 'Atlanta', '30303' ),
			'HI' => array( 'Honolulu', '96813' ),
			'ID' => array( 'Boise', '83702' ),
			'IL' => array( 'Springfield', '62701' ),
			'IN' => array( 'Indianapolis', '46204' ),
			'IA' => array( 'Des Moines', '50309' ),
			'KS' => array( 'Topeka', '66603' ),
			'KY' => array( 'Frankfort', '40601' ),
			'LA' => array( 'Baton Rouge', '70802' ),
			'ME' => array( 'Augusta', '04330' ),
			'MD' => array( 'Annapolis', '21401' ),
			'MA' => array( 'Boston', '02108' ),
			'MI' => array( 'Lansing', '48933' ),
			'MN' => array( 'Saint Paul', '55102' ),
			'MS' => array( 'Jackson', '39201' ),
			'MO' => array( 'Jefferson City', '65101' ),
			'MT' => array( 'Helena', '59601' ),
			'NE' => array( 'Lincoln', '68508' ),
			'NV' => array( 'Carson City', '89701' ),
			'NH' => array( 'Concord', '03301' ),
			'NJ' => array( 'Trenton', '08608' ),
			'NM' => array( 'Santa Fe', '87501' ),
			'NY' => array( 'Albany', '12207' ),
			'NC' => array( 'Raleigh', '27601' ),
			'ND' => array( 'Bismarck', '58501' ),
			'OH' => array( 'Columbus', '43215' ),
			'OK' => array( 'Oklahoma City', '73102' ),
			'OR' => array( 'Salem', '97301' ),
			'PA' => array( 'Harrisburg', '17101' ),
			'RI' => array( 'Providence', '02903' ),
			'SC' => array( 'Columbia', '29201' ),
			'SD' => array( 'Pierre', '57501' ),
			'TN' => array( 'Nashville', '37219' ),
			'TX' => array( 'Austin', '78701' ),
			'UT' => array( 'Salt Lake City', '84111' ),
			'VT' => array( 'Montpelier', '05602' ),
			'VA' => array( 'Richmond', '23219' ),
			'WA' => array( 'Olympia', '98501' ),
			'WV' => array( 'Charleston', '25301' ),
			'WI' => array( 'Madison', '53703' ),
			'WY' => array( 'Cheyenne', '82001' ),
		);

		/** A Canadian province's sample place. */
		const CA_PLACES = array(
			'ON' => array( 'Toronto', 'M5H 2N2' ),
			'BC' => array( 'Vancouver', 'V6B 1A1' ),
			'QC' => array( 'Montréal', 'H2Y 1C6' ),
			'AB' => array( 'Calgary', 'T2P 1J9' ),
			'MB' => array( 'Winnipeg', 'R3C 0A5' ),
			'SK' => array( 'Regina', 'S4P 3C3' ),
			'NS' => array( 'Halifax', 'B3J 1A1' ),
			'NB' => array( 'Fredericton', 'E3B 1A1' ),
			'NL' => array( 'St. John’s', 'A1C 1A1' ),
			'PE' => array( 'Charlottetown', 'C1A 1A1' ),
		);

		/**
		 * Kept for the rest of the request.
		 *
		 * @var array|null
		 */
		private static $state = null;

		/**
		 * The VAT number being priced as confirmed ( price() ).
		 *
		 * @var string
		 */
		private static $test_number = '';

		/**
		 * The saved state: list ( '' = the store hasn't saved its own ), sample ( product_id ), last ( id => array( total, tax ) ).
		 *
		 * @return array
		 */
		public static function state() {
			if ( null === self::$state ) {
				$saved       = get_option( self::OPTION, array() );
				$saved       = is_array( $saved ) ? $saved : array();
				self::$state = array(
					'list'   => isset( $saved['list'] ) && is_array( $saved['list'] ) ? array_values( array_filter( array_map( array( __CLASS__, 'clean_address' ), $saved['list'] ) ) ) : null,
					'sample' => isset( $saved['sample'] ) && is_array( $saved['sample'] ) ? $saved['sample'] : array( 'product_id' => 0 ),
					'last'   => isset( $saved['last'] ) && is_array( $saved['last'] ) ? $saved['last'] : array(),
				);
			}
			return self::$state;
		}

		/** Save the state. */
		private static function store() {
			$state = self::state();
			update_option( self::OPTION, $state, false );
			self::$state = $state;
		}

		/** Forget what was read ( after a write in the same request ). */
		public static function forget() {
			self::$state = null;
		}

		/**
		 * The test addresses: the store's own, else four for its country.
		 *
		 * @return array list of clean_address()
		 */
		public static function addresses() {
			$state = self::state();
			return null === $state['list'] ? self::defaults() : $state['list'];
		}

		/**
		 * One test address by its id, or null.
		 *
		 * @param string $id Id.
		 * @return array|null
		 */
		public static function address( $id ) {
			foreach ( self::addresses() as $address ) {
				if ( $address['id'] === $id ) {
					return $address;
				}
			}
			return null;
		}

		/**
		 * A test address with every key: id, label, country, state, zip, city, business ( priced with a confirmed VAT number ).
		 *
		 * @param mixed $address Raw.
		 * @return array|null
		 */
		public static function clean_address( $address ) {
			if ( ! is_array( $address ) ) {
				return null;
			}
			$country = isset( $address['country'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $address['country'] ) ) : '';
			if ( 2 !== strlen( $country ) ) {
				return null;
			}
			$clean = array(
				'id'       => isset( $address['id'] ) ? sanitize_key( (string) $address['id'] ) : '',
				'label'    => isset( $address['label'] ) ? sanitize_text_field( (string) $address['label'] ) : '',
				'country'  => $country,
				'state'    => isset( $address['state'] ) ? strtoupper( sanitize_text_field( (string) $address['state'] ) ) : '',
				'zip'      => isset( $address['zip'] ) ? strtoupper( sanitize_text_field( (string) $address['zip'] ) ) : '',
				'city'     => isset( $address['city'] ) ? sanitize_text_field( (string) $address['city'] ) : '',
				'business' => ! empty( $address['business'] ),
			);
			if ( '' === $clean['id'] ) {
				$clean['id'] = 'a' . substr( md5( wp_json_encode( $clean ) . wp_rand() ), 0, 8 );
			}
			if ( '' === $clean['label'] ) {
				$clean['label'] = self::place_name( $clean );
			}
			return $clean;
		}

		/**
		 * An address in words: "Austin, Texas", "Paris, France, a business with a VAT number".
		 *
		 * @param array $address Address.
		 * @return string
		 */
		public static function place_name( $address ) {
			$region  = ( '' !== $address['state'] && class_exists( 'wp_easycart_tax_setup' ) ) ? (string) wp_easycart_tax_setup::state_name( $address['country'], $address['state'] ) : '';
			$country = class_exists( 'wp_easycart_tax_setup' ) ? (string) wp_easycart_tax_setup::country_name( $address['country'] ) : $address['country'];
			$parts   = array_filter( array( $address['city'], '' !== $region ? $region : $country ) );
			$name    = implode( ', ', $parts );
			if ( '' !== $region && ! in_array( $address['country'], array( 'US', 'CA' ), true ) ) {
				$name .= ', ' . $country;
			}
			/* translators: %s: a place */
			return $address['business'] ? sprintf( __( '%s, a business with a VAT number', 'wp-easycart' ), $name ) : $name;
		}

		/**
		 * Four test addresses for the store's country ( D11 ): home, a neighbour, abroad, and a business with a VAT number where VAT
		 * applies ( a US or Canadian store gets another state or province instead ).
		 *
		 * @param string $cc The store's country ( '' = its own ).
		 * @return array
		 */
		public static function defaults( $cc = '' ) {
			$cc     = '' !== $cc ? strtoupper( $cc ) : ( class_exists( 'wp_easycart_tax_setup' ) ? (string) wp_easycart_tax_setup::store_country() : 'US' );
			$system = class_exists( 'wp_easycart_tax_setup' ) ? (string) wp_easycart_tax_setup::system( $cc ) : '';
			$home   = '';
			if ( class_exists( 'wp_easycart_tax_setup' ) && in_array( $system, array( 'us', 'canada' ), true ) ) {
				$choices = wp_easycart_tax_setup::choices( $cc );
				$home    = isset( $choices['state'] ) ? strtoupper( (string) $choices['state'] ) : '';
			}
			$list = array();
			if ( 'us' === $system ) {
				$home   = isset( self::US_PLACES[ $home ] ) ? $home : 'NY';
				$near   = 'IL' === $home ? 'NY' : 'IL';
				$far    = 'WA' === $home ? 'OR' : 'WA';
				$list[] = self::us( 'home', $home );
				$list[] = self::us( 'near', $near );
				$list[] = self::us( 'far', $far );
				$list[] = array(
					'id'      => 'abroad',
					'country' => 'CA',
					'state'   => 'ON',
					'city'    => 'Toronto',
					'zip'     => 'M5H 2N2',
				);
			} elseif ( 'canada' === $system ) {
				$home   = isset( self::CA_PLACES[ $home ] ) ? $home : 'ON';
				$near   = 'BC' === $home ? 'AB' : 'BC';
				$far    = 'QC' === $home ? 'NS' : 'QC';
				$list[] = self::ca( 'home', $home );
				$list[] = self::ca( 'near', $near );
				$list[] = self::ca( 'far', $far );
				$list[] = array(
					'id'      => 'abroad',
					'country' => 'US',
					'state'   => 'NY',
					'city'    => 'Buffalo',
					'zip'     => '14202',
				);
			} else {
				$neighbours = array(
					'GB' => 'IE',
					'IE' => 'GB',
					'DE' => 'FR',
					'FR' => 'DE',
					'AT' => 'DE',
					'NL' => 'BE',
					'BE' => 'NL',
					'ES' => 'PT',
					'PT' => 'ES',
					'IT' => 'FR',
					'AU' => 'NZ',
					'NZ' => 'AU',
					'NO' => 'SE',
					'SE' => 'DK',
					'DK' => 'SE',
					'CH' => 'DE',
				);
				$in_eu      = class_exists( 'wp_easycart_vat' ) && wp_easycart_vat::in_eu( $cc );
				$near       = isset( $neighbours[ $cc ] ) ? $neighbours[ $cc ] : ( $in_eu ? ( 'DE' === $cc ? 'FR' : 'DE' ) : 'US' );
				$list[]     = array(
					'id'      => 'home',
					'country' => $cc,
				);
				$list[]     = array(
					'id'      => 'near',
					'country' => $near,
				);
				if ( 'vat' === $system ) {
					/* An EU store sells to a business in another EU country ( reverse charge ); any other a business at home. */
					$list[] = array(
						'id'       => 'business',
						'country'  => ( $in_eu && class_exists( 'wp_easycart_vat' ) && wp_easycart_vat::in_eu( $near ) ) ? $near : $cc,
						'business' => true,
					);
				}
				$list[] = array(
					'id'      => 'abroad',
					'country' => 'US',
					'state'   => 'NY',
					'city'    => 'New York',
					'zip'     => '10007',
				);
			}
			return array_values( array_filter( array_map( array( __CLASS__, 'clean_address' ), $list ) ) );
		}

		/**
		 * A US test address.
		 *
		 * @param string $id    Id.
		 * @param string $state State.
		 * @return array
		 */
		private static function us( $id, $state ) {
			return array(
				'id'      => $id,
				'country' => 'US',
				'state'   => $state,
				'city'    => self::US_PLACES[ $state ][0],
				'zip'     => self::US_PLACES[ $state ][1],
			);
		}

		/**
		 * A Canadian test address.
		 *
		 * @param string $id       Id.
		 * @param string $province Province.
		 * @return array
		 */
		private static function ca( $id, $province ) {
			return array(
				'id'      => $id,
				'country' => 'CA',
				'state'   => $province,
				'city'    => self::CA_PLACES[ $province ][0],
				'zip'     => self::CA_PLACES[ $province ][1],
			);
		}

		/**
		 * Add or change a test address ( the store's own list starts from the four for its country ).
		 *
		 * @param array $raw Address ( id = the one to change ).
		 * @return array|WP_Error The saved address.
		 */
		public static function save( $raw ) {
			$address = self::clean_address( $raw );
			if ( ! $address ) {
				return new WP_Error( 'wp_easycart_tax_test_address', __( 'Choose a country for the test address.', 'wp-easycart' ) );
			}
			$list  = self::addresses();
			$found = false;
			foreach ( $list as $i => $row ) {
				if ( $row['id'] === $address['id'] ) {
					$list[ $i ] = $address;
					$found      = true;
				}
			}
			if ( ! $found ) {
				if ( count( $list ) >= self::MAX ) {
					/* translators: %d: most test addresses */
					return new WP_Error( 'wp_easycart_tax_test_full', sprintf( __( 'Keep %d test addresses at most: remove one first.', 'wp-easycart' ), self::MAX ) );
				}
				$list[] = $address;
			}
			$state         = self::state();
			$state['list'] = $list;
			unset( $state['last'][ $address['id'] ] );
			self::$state = $state;
			self::store();
			return $address;
		}

		/**
		 * Remove a test address.
		 *
		 * @param string $id Id.
		 * @return bool
		 */
		public static function remove( $id ) {
			$list = self::addresses();
			$kept = array_values(
				array_filter(
					$list,
					function ( $row ) use ( $id ) {
						return $row['id'] !== $id;
					}
				)
			);
			if ( count( $kept ) === count( $list ) ) {
				return false;
			}
			$state         = self::state();
			$state['list'] = $kept;
			unset( $state['last'][ $id ] );
			self::$state = $state;
			self::store();
			return true;
		}

		/**
		 * The sample order: one of the store's products, else $100 of taxable goods; $10 shipping when it ships.
		 *
		 * @return array product_id, title, amount, shipping, taxable, vat, tax_class, tic, manufacturer_id
		 */
		public static function sample() {
			$state = self::state();
			$id    = isset( $state['sample']['product_id'] ) ? (int) $state['sample']['product_id'] : 0;
			$out   = array(
				'product_id'      => 0,
				'title'           => '',
				'amount'          => 100.0,
				'shipping'        => 10.0,
				'taxable'         => true,
				'vat'             => true,
				'tax_class'       => '',
				'tic'             => '',
				'manufacturer_id' => 0,
			);
			if ( $id > 0 ) {
				global $wpdb;
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, title, price, is_shippable, is_taxable, vat_rate, tax_class, TIC, manufacturer_id FROM ec_product WHERE product_id = %d', $id ) );
				if ( $row ) {
					$out = array(
						'product_id'      => (int) $row->product_id,
						'title'           => wp_strip_all_tags( (string) $row->title ),
						'amount'          => round( (float) $row->price, 2 ),
						'shipping'        => (int) $row->is_shippable ? 10.0 : 0.0,
						'taxable'         => (bool) $row->is_taxable,
						'vat'             => 0 != $row->vat_rate, // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- a float column.
						'tax_class'       => (string) $row->tax_class,
						'tic'             => ( '00000' === (string) $row->TIC ) ? '' : (string) $row->TIC,
						'manufacturer_id' => (int) $row->manufacturer_id,
					);
				}
			}
			return $out;
		}

		/**
		 * Price the sample with one of the store's products, or the plain $100 order ( 0 ).
		 *
		 * @param int $product_id Product.
		 * @return bool
		 */
		public static function set_sample( $product_id ) {
			$state           = self::state();
			$state['sample'] = array( 'product_id' => max( 0, (int) $product_id ) );
			$state['last']   = array(); // A new sample is a new start: nothing moved.
			self::$state     = $state;
			self::store();
			return true;
		}

		/**
		 * The sample in words.
		 *
		 * @return string
		 */
		public static function sample_text() {
			$sample = self::sample();
			if ( $sample['product_id'] ) {
				return $sample['shipping'] > 0
					/* translators: 1: product, 2: its price, 3: shipping */
					? sprintf( __( 'One %1$s at %2$s with %3$s shipping.', 'wp-easycart' ), $sample['title'], self::money( $sample['amount'] ), self::money( $sample['shipping'] ) )
					/* translators: 1: product, 2: its price */
					: sprintf( __( 'One %1$s at %2$s, nothing shipped.', 'wp-easycart' ), $sample['title'], self::money( $sample['amount'] ) );
			}
			/* translators: 1: goods, 2: shipping */
			return sprintf( __( 'An order of %1$s in goods and %2$s shipping, prices as you enter them.', 'wp-easycart' ), self::money( $sample['amount'] ), self::money( $sample['shipping'] ) );
		}

		/**
		 * The sample to an address as a tax service's request.
		 *
		 * @param array $address Test address.
		 * @return wp_easycart_tax_request|null
		 */
		public static function request( $address ) {
			if ( ! class_exists( 'wp_easycart_tax_request' ) ) {
				return null;
			}
			$sample = self::sample();
			$place  = array(
				'line1'   => '',
				'line2'   => '',
				'city'    => $address['city'],
				'state'   => $address['state'],
				'zip'     => $address['zip'],
				'country' => $address['country'],
			);
			return wp_easycart_tax_request::from_array(
				array(
					'context'  => 'test',
					'lines'    => array(
						array(
							'id'         => '1',
							'product_id' => $sample['product_id'],
							'title'      => '' !== $sample['title'] ? $sample['title'] : __( 'Sample item', 'wp-easycart' ),
							'quantity'   => 1,
							'amount'     => $sample['amount'],
							'taxable'    => $sample['taxable'],
							'tax_code'   => $sample['tic'],
							'shippable'  => $sample['shipping'] > 0,
						),
					),
					'shipping' => $sample['shipping'],
					'address'  => $place,
					'billing'  => $place,
					'customer' => array( 'vat_number' => $address['business'] ? self::business_number( $address['country'] ) : '' ),
				)
			);
		}

		/**
		 * The made-up VAT number a business test address is priced with ( confirmed through the number check's filter ).
		 *
		 * @param string $country Country.
		 * @return string
		 */
		public static function business_number( $country ) {
			return ( 'GR' === $country ? 'EL' : $country ) . '000000000';
		}

		/**
		 * Filter wp_easycart_vat_number_status while a test address is priced: its made-up number is confirmed.
		 *
		 * @param string|null $status Status.
		 * @param string      $number Number.
		 * @return string|null
		 */
		public static function confirm_test_number( $status, $number ) {
			return ( '' !== self::$test_number && $number === self::$test_number ) ? 'valid' : $status;
		}

		/**
		 * What checkout charges the sample at an address with the store's own rates.
		 *
		 * @param array $address Test address.
		 * @return array rows ( label, amount, strong ), why ( lines ), tax, total, included ( VAT inside the prices )
		 */
		public static function price( $address ) {
			$sample = self::sample();
			$out    = array(
				'rows'     => array(),
				'why'      => array(),
				'tax'      => 0.0,
				'total'    => round( $sample['amount'] + $sample['shipping'], 2 ),
				'included' => false,
			);
			if ( ! class_exists( 'ec_tax' ) || ! isset( $GLOBALS['ec_cart_data'] ) || ! is_object( $GLOBALS['ec_cart_data'] ) ) {
				return $out;
			}
			$data   = $GLOBALS['ec_cart_data']->cart_data;
			$fields = array( 'shipping_country', 'shipping_state', 'shipping_zip', 'shipping_city', 'billing_country', 'billing_state', 'vat_registration_number' );
			$keep   = array();
			foreach ( $fields as $field ) {
				$keep[ $field ] = isset( $data->$field ) ? $data->$field : null;
			}
			$user        = ( isset( $GLOBALS['ec_user'] ) && is_object( $GLOBALS['ec_user'] ) ) ? $GLOBALS['ec_user'] : null;
			$user_number = $user && isset( $user->vat_registration_number ) ? $user->vat_registration_number : null;
			$number      = $address['business'] ? self::business_number( $address['country'] ) : '';

			$data->shipping_country        = $address['country'];
			$data->shipping_state          = $address['state'];
			$data->shipping_zip            = $address['zip'];
			$data->shipping_city           = $address['city'];
			$data->billing_country         = $address['country'];
			$data->billing_state           = $address['state'];
			$data->vat_registration_number = $number;
			if ( $user ) {
				$user->vat_registration_number = '';
			}
			self::$test_number = class_exists( 'wp_easycart_vat' ) ? wp_easycart_vat::clean( $number ) : $number;
			add_filter( 'wp_easycart_vat_number_status', array( __CLASS__, 'confirm_test_number' ), 1, 2 );
			wp_cache_delete( 'wpeasycart-tax-rates' );
			try {
				$cart    = (object) array(
					'cart' => array(
						(object) array(
							'product_id'      => $sample['product_id'] ? $sample['product_id'] : 1,
							'total_price'     => $sample['amount'],
							'manufacturer_id' => $sample['manufacturer_id'],
							'is_taxable'      => $sample['taxable'] ? 1 : 0,
							'vat_enabled'     => $sample['vat'] ? 1 : 0,
							'tax_class'       => $sample['tax_class'],
						),
					),
				);
				$taxable = $sample['taxable'] ? $sample['amount'] : 0.0;
				$vatable = ( $sample['vat'] ? $sample['amount'] : 0.0 ) + ( get_option( 'ec_option_no_vat_on_shipping' ) ? 0 : $sample['shipping'] );
				$tax     = new ec_tax( $sample['amount'], $taxable, $vatable, $address['state'], $address['country'], false, $sample['shipping'], $cart );
				$out     = self::read( $tax, $address, $sample );
			} catch ( Throwable $e ) {
				$out['why'][] = $e->getMessage();
			}
			remove_filter( 'wp_easycart_vat_number_status', array( __CLASS__, 'confirm_test_number' ), 1 );
			self::$test_number = '';
			foreach ( $keep as $field => $value ) {
				$data->$field = $value;
			}
			if ( $user ) {
				$user->vat_registration_number = $user_number;
			}
			wp_cache_delete( 'wpeasycart-tax-rates' );
			return $out;
		}

		/**
		 * The tax lines and their reasons from a priced ec_tax.
		 *
		 * @param ec_tax $tax     Priced.
		 * @param array  $address Test address.
		 * @param array  $sample  Sample.
		 * @return array
		 */
		private static function read( $tax, $address, $sample ) {
			$store    = class_exists( 'wp_easycart_tax_setup' ) ? (string) wp_easycart_tax_setup::store_country() : '';
			$vat_name = class_exists( 'wp_easycart_vat' ) ? wp_easycart_vat::name() : __( 'VAT', 'wp-easycart' );
			$region   = ( '' !== $address['state'] && class_exists( 'wp_easycart_tax_setup' ) ) ? (string) wp_easycart_tax_setup::state_name( $address['country'], $address['state'] ) : '';
			$country  = class_exists( 'wp_easycart_tax_setup' ) ? (string) wp_easycart_tax_setup::country_name( $address['country'] ) : $address['country'];
			$place    = '' !== $region ? $region : $country;
			$rows     = array();
			$why      = array();
			$add      = 0.0;
			$included = false;
			$money    = function ( $amount ) {
				return self::money( $amount );
			};
			$pct      = function ( $rate ) {
				return rtrim( rtrim( number_format_i18n( (float) $rate, 3 ), '0' ), '.,' ) . '%';
			};
			if ( $sample['shipping'] > 0 ) {
				$rows[] = array( __( 'Items', 'wp-easycart' ), $money( $sample['amount'] ), false );
				$rows[] = array( __( 'Shipping', 'wp-easycart' ), $money( $sample['shipping'] ), false );
			} else {
				$rows[] = array( __( 'Items', 'wp-easycart' ), $money( $sample['amount'] ), false );
			}
			$sales = round( (float) $tax->tax_total, 2 );
			if ( $sales > 0 ) {
				$parts = array();
				foreach ( array(
					'state_tax'   => 'state_tax_rate',
					'country_tax' => 'country_tax_rate',
					'all_tax'     => 'all_tax_rate',
				) as $amount_key => $rate_key ) {
					if ( (float) $tax->$amount_key > 0 ) {
						$parts[] = $pct( $tax->$rate_key );
					}
				}
				/* translators: %s: rate, such as 7.25% */
				$rows[] = array( $parts ? sprintf( __( 'Sales tax %s', 'wp-easycart' ), implode( ' + ', $parts ) ) : __( 'Sales tax', 'wp-easycart' ), $money( $sales ), false );
				$add   += $sales;
				/* translators: 1: rate, 2: a state or country */
				$why[] = $tax->tax_shipping && $sample['shipping'] > 0 ? sprintf( __( 'Your %1$s rate for %2$s, on the items and shipping.', 'wp-easycart' ), implode( ' + ', $parts ), $place ) : sprintf( __( 'Your %1$s rate for %2$s, on the items. Shipping isn’t taxed.', 'wp-easycart' ), implode( ' + ', $parts ), $place );
			}
			foreach ( array(
				'gst' => 'GST',
				'hst' => 'HST',
				'pst' => ( 'QC' === $address['state'] ? 'QST' : 'PST' ),
			) as $key => $name ) {
				$amount = round( (float) $tax->$key, 2 );
				if ( $amount > 0 ) {
					$rate_key = $key . '_rate';
					/* translators: 1: GST, HST, PST or QST, 2: rate */
					$rows[] = array( sprintf( __( '%1$s %2$s', 'wp-easycart' ), $name, $pct( (float) $tax->$rate_key * ( (float) $tax->$rate_key < 1 ? 100 : 1 ) ) ), $money( $amount ), false );
					$add   += $amount;
				}
			}
			if ( round( (float) $tax->gst + (float) $tax->hst + (float) $tax->pst, 2 ) > 0 ) {
				/* translators: %s: a province */
				$why[] = sprintf( __( 'What you collect in %s.', 'wp-easycart' ), $place );
			}
			$vat = round( (float) $tax->vat_total, 2 );
			if ( $vat > 0 ) {
				$included = (bool) $tax->vat_included;
				$rows[]   = $included
					/* translators: 1: VAT or GST, 2: rate */
					? array( sprintf( __( 'Includes %1$s %2$s', 'wp-easycart' ), $vat_name, $pct( $tax->vat_rate ) ), $money( $vat ), false )
					/* translators: 1: VAT or GST, 2: rate */
					: array( sprintf( __( '%1$s %2$s', 'wp-easycart' ), $vat_name, $pct( $tax->vat_rate ) ), $money( $vat ), false );
				if ( ! $included ) {
					$add += $vat;
				}
				/* translators: 1: VAT or GST, 2: rate, 3: a country */
				$why[] = $included ? sprintf( __( '%1$s at %2$s for %3$s, included in your prices.', 'wp-easycart' ), $vat_name, $pct( $tax->vat_rate ), $country ) : sprintf( __( '%1$s at %2$s for %3$s, added at checkout.', 'wp-easycart' ), $vat_name, $pct( $tax->vat_rate ), $country );
				if ( $sample['shipping'] > 0 && get_option( 'ec_option_no_vat_on_shipping' ) ) {
					/* translators: %s: VAT or GST */
					$why[] = sprintf( __( 'Shipping carries no %s.', 'wp-easycart' ), $vat_name );
				}
			}
			$duty = round( (float) $tax->duty_total, 2 );
			if ( $duty > 0 ) {
				/* translators: %s: rate */
				$rows[] = array( sprintf( __( 'Duty %s', 'wp-easycart' ), $pct( $tax->duty_rate ) ), $money( $duty ), false );
				$add   += $duty;
				$why[]  = __( 'Duty on an order shipped abroad.', 'wp-easycart' );
			}
			if ( $address['business'] ) {
				$b2b = false;
				foreach ( ( isset( $GLOBALS['ec_countries'] ) && is_object( $GLOBALS['ec_countries'] ) ) ? (array) $GLOBALS['ec_countries']->countries : array() as $row ) {
					if ( isset( $row->iso2_cnt ) && $address['country'] === $row->iso2_cnt ) {
						$b2b = ! empty( $row->vat_b2b_enabled );
					}
				}
				if ( ! get_option( 'ec_option_collect_vat_registration_number' ) ) {
					$why[] = __( 'Checkout doesn’t ask for VAT numbers ( Settings › Checkout ), so a business pays as anyone does.', 'wp-easycart' );
				} elseif ( $vat > 0 && $b2b && ( '' === $store || $address['country'] !== $store ) ) {
					/* translators: %s: a country */
					$why[] = sprintf( __( '“Apply to business” is on for %s, so a business with a VAT number pays this rate too. Switch it off in the country list for the business rate ( 0%% is a reverse charge ).', 'wp-easycart' ), $country );
				} elseif ( $vat <= 0 ) {
					$why[] = __( 'A VAT number, taken as confirmed here: the business accounts for the VAT ( reverse charge ).', 'wp-easycart' );
				} elseif ( $tax->vat_business ) {
					$why[] = __( 'A VAT number, taken as confirmed here: the business rate applies.', 'wp-easycart' );
				} elseif ( '' !== $store && $address['country'] === $store ) {
					$why[] = __( 'A business in your own country pays your VAT and claims it back.', 'wp-easycart' );
				}
			}
			$tax_total = round( $sales + (float) $tax->gst + (float) $tax->hst + (float) $tax->pst + $vat + $duty, 2 );
			if ( $tax_total <= 0 ) {
				$rows[] = array( __( 'Tax', 'wp-easycart' ), $money( 0 ), false );
				if ( ! $why ) {
					/* translators: %s: a state, province or country */
					$why[] = ( '' !== $store && $address['country'] !== $store ) ? sprintf( __( 'Nothing is charged to %s: you collect no tax there.', 'wp-easycart' ), $country ) : sprintf( __( 'You don’t collect tax in %s.', 'wp-easycart' ), $place );
				}
			}
			$total  = round( $sample['amount'] + $sample['shipping'] + $add, 2 );
			$rows[] = array( __( 'Total', 'wp-easycart' ), $money( $total ), true );
			return array(
				'rows'     => array_map(
					function ( $row ) {
						return array(
							'label'  => $row[0],
							'amount' => $row[1],
							'strong' => $row[2],
						);
					},
					$rows
				),
				'why'      => $why,
				'tax'      => $tax_total,
				'total'    => $total,
				'included' => $included,
			);
		}

		/**
		 * The tax service that works out tax at checkout, if any: id ( taxcloud, taxjar, a registered one ) and name.
		 *
		 * @return array|null
		 */
		public static function service() {
			$id = class_exists( 'wp_easycart_tax_providers' ) ? (string) wp_easycart_tax_providers::active_id() : '';
			if ( '' === $id ) {
				return null;
			}
			$name = 'taxcloud' === $id ? 'TaxCloud' : ( 'taxjar' === $id ? 'TaxJar' : '' );
			if ( '' === $name ) {
				$provider = wp_easycart_tax_providers::get( $id );
				$name     = $provider ? wp_strip_all_tags( (string) $provider->label() ) : $id;
			}
			return array(
				'id'   => $id,
				'name' => $name,
			);
		}

		/**
		 * Ask the tax service in use what it charges the sample at an address ( one request to it ).
		 *
		 * @param array $address Test address.
		 * @return array|WP_Error rows, why, tax, total; or why it could not ( code update = WP EasyCart PRO is older than this ).
		 */
		public static function ask( $address ) {
			$service = self::service();
			$request = self::request( $address );
			if ( ! $service || ! $request ) {
				return new WP_Error( 'wp_easycart_tax_test_service', __( 'No tax service works out your tax.', 'wp-easycart' ) );
			}
			/**
			 * A tax service's answer for a test address, before WP EasyCart asks it ( WP EasyCart PRO answers TaxJar ).
			 *
			 * @since 6.0.7
			 * @param wp_easycart_tax_quote|WP_Error|null $quote   Null to let WP EasyCart ask.
			 * @param string                              $service Service id.
			 * @param wp_easycart_tax_request             $request The sample to the address.
			 */
			$quote = apply_filters( 'wp_easycart_tax_test_quote', null, $service['id'], $request );
			if ( null === $quote ) {
				if ( 'taxcloud' === $service['id'] ) {
					$quote = ( function_exists( 'wpeasycart_taxcloud' ) && method_exists( wpeasycart_taxcloud(), 'quote_for' ) ) ? wpeasycart_taxcloud()->quote_for( $request ) : null;
				} elseif ( 'taxjar' === $service['id'] ) {
					$quote = ( function_exists( 'wpeasycart_taxjar' ) && method_exists( wpeasycart_taxjar(), 'quote_for' ) ) ? wpeasycart_taxjar()->quote_for( $request ) : new WP_Error( 'update', __( 'Update WP EasyCart PRO to ask TaxJar from here.', 'wp-easycart' ) );
				} else {
					$provider = wp_easycart_tax_providers::get( $service['id'] );
					if ( $provider && $provider->is_ready() ) {
						$quote = $provider->covers( $address['country'], $request ) ? $provider->quote( $request ) : wp_easycart_tax_quote::make( 0.0, 0.0, 'none' );
					}
				}
			}
			if ( is_wp_error( $quote ) ) {
				return $quote;
			}
			if ( ! ( $quote instanceof wp_easycart_tax_quote ) ) {
				/* translators: %s: tax service */
				return new WP_Error( 'wp_easycart_tax_test_answer', sprintf( __( '%s didn’t answer. Check its connection and try again.', 'wp-easycart' ), $service['name'] ) );
			}
			$sample = self::sample();
			$tax    = round( (float) $quote->tax_total, 2 );
			$rows   = array(
				array(
					'label'  => __( 'Items', 'wp-easycart' ),
					'amount' => self::money( $sample['amount'] ),
					'strong' => false,
				),
			);
			if ( $sample['shipping'] > 0 ) {
				$rows[] = array(
					'label'  => __( 'Shipping', 'wp-easycart' ),
					'amount' => self::money( $sample['shipping'] ),
					'strong' => false,
				);
			}
			$rows[] = array(
				/* translators: %s: tax service */
				'label'  => sprintf( __( 'Tax from %s', 'wp-easycart' ), $service['name'] ),
				'amount' => self::money( $tax ),
				'strong' => false,
			);
			$total  = round( $sample['amount'] + $sample['shipping'] + $tax, 2 );
			$rows[] = array(
				'label'  => __( 'Total', 'wp-easycart' ),
				'amount' => self::money( $total ),
				'strong' => true,
			);
			$why    = array();
			if ( $tax > 0 && $quote->rate > 0 ) {
				/* translators: 1: tax service, 2: rate */
				$why[] = sprintf( __( '%1$s answered: %2$s here.', 'wp-easycart' ), $service['name'], rtrim( rtrim( number_format_i18n( (float) $quote->rate, 3 ), '0' ), '.,' ) . '%' );
			} elseif ( $tax <= 0 ) {
				/* translators: %s: tax service */
				$why[] = sprintf( __( '%s answered: no tax due here.', 'wp-easycart' ), $service['name'] );
			}
			if ( ! empty( $quote->summary ) && is_array( $quote->summary ) ) {
				/* The service's jurisdictions: name, type, rate ( percent ), tax. */
				foreach ( array_slice( $quote->summary, 0, 5 ) as $line ) {
					if ( is_array( $line ) && isset( $line['name'] ) ) {
						$why[] = wp_strip_all_tags( (string) $line['name'] ) . ( ! empty( $line['rate'] ) ? ' ' . rtrim( rtrim( number_format_i18n( (float) $line['rate'], 3 ), '0' ), '.,' ) . '%' : '' ) . ( isset( $line['tax'] ) ? ': ' . self::money( (float) $line['tax'] ) : '' );
					}
				}
			}
			return array(
				'rows'  => $rows,
				'why'   => $why,
				'tax'   => $tax,
				'total' => $total,
			);
		}

		/**
		 * Every test address priced with the store's own rates, each marked when its total moved since it was last looked at ( a
		 * first run remembers what it found ).
		 *
		 * @return array list of address + price() + moved ( bool ), before ( the total remembered, or null )
		 */
		public static function run_all() {
			$state  = self::state();
			$out    = array();
			$learnt = false;
			foreach ( self::addresses() as $address ) {
				$price = self::price( $address );
				$last  = isset( $state['last'][ $address['id'] ] ) ? $state['last'][ $address['id'] ] : null;
				if ( null === $last ) {
					$state['last'][ $address['id'] ] = array( $price['total'], $price['tax'] );
					$learnt                          = true;
				}
				$moved = null !== $last && ( abs( (float) $last[0] - $price['total'] ) >= 0.005 || abs( (float) $last[1] - $price['tax'] ) >= 0.005 );
				$out[] = array_merge(
					$address,
					$price,
					array(
						'moved'  => $moved,
						'before' => $moved ? (float) $last[0] : null,
					)
				);
			}
			if ( $learnt ) {
				self::$state = $state;
				self::store();
			}
			return $out;
		}

		/**
		 * The person looked at an address: its total now is the one remembered.
		 *
		 * @param string $id Id.
		 * @return bool
		 */
		public static function seen( $id ) {
			$address = self::address( $id );
			if ( ! $address ) {
				return false;
			}
			$price                           = self::price( $address );
			$state                           = self::state();
			$state['last'][ $address['id'] ] = array( $price['total'], $price['tax'] );
			self::$state                     = $state;
			self::store();
			return true;
		}

		/**
		 * An amount in the store's money.
		 *
		 * @param float $amount Amount.
		 * @return string
		 */
		public static function money( $amount ) {
			if ( class_exists( 'wp_easycart_shipping_test' ) ) {
				return wp_easycart_shipping_test::money( $amount );
			}
			return number_format_i18n( (float) $amount, 2 );
		}
	}

endif;
