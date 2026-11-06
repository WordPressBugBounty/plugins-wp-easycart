<?php
/**
 * WP EasyCart — taxes for AI assistants ( 6.0.7, D14 of the Payments and Taxes plan ).
 *
 * Settings › Taxes in one answer ( get-tax-setup ), what a shopper pays at an address ( test-tax-address, with the store's own rates as
 * checkout works them out, and the tax service's own answer when asked ), the store's test addresses ( save-test-address ), and the
 * rates themselves: by state, by country and the VAT rate per country with its Apply to business switch ( preview-tax-rates →
 * update-tax-rates, written through wp_easycart_tax_rates with Undo; the answer says which test addresses now pay something else ).
 * Tax services' keys and the recommended settings ( preview-tax-setup / apply-tax-setup ) stay where they are.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities_tax' ) ) :

	/**
	 * The tax abilities.
	 */
	class wp_easycart_abilities_tax {

		/** Changes one preview may hold. */
		const MAX_CHANGES = 60;

		/** Test addresses one call asks the tax service about. */
		const MAX_ASKS = 5;

		/** Register the definitions with the others ( before WP EasyCart PRO's ). */
		public static function init() {
			add_filter( 'wp_easycart_abilities', array( __CLASS__, 'add' ), 5 );
		}

		/**
		 * Filter wp_easycart_abilities.
		 *
		 * @param array $defs Definitions.
		 * @return array
		 */
		public static function add( $defs ) {
			return array_merge( (array) $defs, self::definitions() );
		}

		/**
		 * The definitions ( see wp_easycart_abilities::definitions() ).
		 *
		 * @return array
		 */
		public static function definitions() {
			$caps    = array( 'wpec_settings' );
			$address = array(
				'type'       => 'object',
				'properties' => array(
					'label'    => array( 'type' => 'string' ),
					'country'  => array(
						'type'        => 'string',
						'description' => 'Two-letter country code, such as US, CA, GB, DE.',
					),
					'state'    => array(
						'type'        => 'string',
						'description' => 'State or province code, such as TX or ON.',
					),
					'zip'      => array( 'type' => 'string' ),
					'city'     => array( 'type' => 'string' ),
					'business' => array(
						'type'        => 'boolean',
						'description' => 'A business with a VAT number, taken as confirmed.',
					),
				),
			);
			$rate    = array(
				'type'        => 'number',
				'description' => 'Percent, 0 to 100, such as 8.25.',
			);
			return array(
				'get-tax-setup'     => array(
					'label'       => __( 'Get the tax setup', 'wp-easycart' ),
					'description' => 'How the store charges tax, as facts: its country and tax system, the way in use ( WP EasyCart\'s recommended settings, the store\'s own rates, a tax service such as TaxCloud, TaxJar or AvaTax, or none ), the rates by state, by country and every order, VAT ( the rate, whether prices include it, VAT by country with each country\'s rate and Apply to business, the business rate, whether checkout asks for VAT numbers ), tax on shipping, how many products are taxed, every test address with what a shopper pays there, and the page\'s warnings. how_to_change names the tool for each part.',
					'category'    => 'wp-easycart-setup',
					'caps'        => $caps,
					'callback'    => array( __CLASS__, 'setup' ),
				),
				'test-tax-address'  => array(
					'label'       => __( 'Test what a shopper pays', 'wp-easycart' ),
					'description' => 'What checkout charges the test order at an address, with the store\'s own rates and why ( the rate that applied, VAT numbers, reverse charge, places the store collects nothing ): give address, or ids of saved test addresses, or nothing for every saved one. service true also asks the tax service in use what it charges ( one request each, ' . self::MAX_ASKS . ' addresses at most a call ). The test order is one of the store\'s products ( save-test-address sample_product_id ) or $100 of taxable goods, with $10 shipping when it ships. Changes nothing.',
					'category'    => 'wp-easycart-setup',
					'caps'        => $caps,
					'input'       => array(
						'address' => $address,
						'ids'     => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'service' => array( 'type' => 'boolean' ),
					),
					'callback'    => array( __CLASS__, 'test' ),
				),
				'save-test-address' => array(
					'label'       => __( 'Save or remove a test address', 'wp-easycart' ),
					'description' => 'Keep an address as one of the store\'s test addresses ( 10 at most; Settings › Taxes prices them after every change and flags a total that moved ), change one by its id, remove one with remove_id, or price them with one of the store\'s products ( sample_product_id; 0 = $100 of taxable goods ).',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'change',
					'caps'        => $caps,
					'input'       => array(
						'address'           => array_merge(
							$address,
							array(
								'properties' => array_merge(
									$address['properties'],
									array(
										'id' => array(
											'type'        => 'string',
											'description' => 'A saved address to change.',
										),
									)
								),
							)
						),
						'remove_id'         => array( 'type' => 'string' ),
						'sample_product_id' => array( 'type' => 'integer' ),
					),
					'callback'    => array( __CLASS__, 'save_address' ),
				),
				'preview-tax-rates' => array(
					'label'       => __( 'Preview tax rate changes', 'wp-easycart' ),
					'description' => 'Describe changes to the store\'s own tax rates and get them listed with a plan_id for update-tax-rates. state_rates: { state ( code or name ), country ( default US ), rate } adds or changes that state\'s rate, { rate_id, rate } changes one row, remove true takes it off. country_rates: the same with country. vat_rates: { country, rate, apply_to_business } sets a country\'s VAT rate ( used while VAT by country is on ); apply_to_business false gives VAT-registered businesses there the business rate ( 0% is a reverse charge ), remove true takes the country out. A part with anything refused changes nothing, and says why. The answer lists the test addresses and what they pay now; update-tax-rates prices them again. Tax services, Canada\'s provinces and tax classes are not changed here.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'preview',
					'caps'        => $caps,
					'input'       => array(
						'state_rates'   => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'state'   => array( 'type' => 'string' ),
									'country' => array( 'type' => 'string' ),
									'rate_id' => array( 'type' => 'integer' ),
									'rate'    => $rate,
									'remove'  => array( 'type' => 'boolean' ),
								),
							),
						),
						'country_rates' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'country' => array( 'type' => 'string' ),
									'rate_id' => array( 'type' => 'integer' ),
									'rate'    => $rate,
									'remove'  => array( 'type' => 'boolean' ),
								),
							),
						),
						'vat_rates'     => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'country'           => array( 'type' => 'string' ),
									'rate'              => $rate,
									'apply_to_business' => array( 'type' => 'boolean' ),
									'remove'            => array( 'type' => 'boolean' ),
								),
							),
						),
					),
					'callback'    => array( __CLASS__, 'preview_rates' ),
				),
				'update-tax-rates'  => array(
					'label'       => __( 'Change tax rates', 'wp-easycart' ),
					'description' => 'Apply the changes preview-tax-rates listed, by its plan_id ( 30 minutes ). Refused when the rates changed since the preview. Answers the batch id for undo-change, and which test addresses now pay something else.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'change',
					'ask'         => true,
					'caps'        => $caps,
					'input'       => array(
						'plan_id' => array( 'type' => 'string' ),
					),
					'required'    => array( 'plan_id' ),
					'callback'    => array( __CLASS__, 'update_rates' ),
				),
			);
		}

		/** Settings › Taxes. */
		private static function url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=tax' );
		}

		/** The Taxes page's area, or null. */
		private static function area() {
			return class_exists( 'wp_easycart_admin_setup_tax' ) && class_exists( 'wp_easycart_tax_setup' ) ? new wp_easycart_admin_setup_tax() : null;
		}

		/**
		 * Plain text.
		 *
		 * @param mixed $text Text.
		 * @return string
		 */
		private static function text( $text ) {
			return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
		}

		/* ---- get-tax-setup ---- */

		/**
		 * The get-tax-setup tool.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		public static function setup( $in ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- the ability's contract.
			$area = self::area();
			if ( ! $area || ! class_exists( 'wp_easycart_tax_rates' ) ) {
				return new WP_Error( 'wp_easycart_tax', __( 'Tax setup is not available on this install.', 'wp-easycart' ) );
			}
			$cc      = $area->country();
			$now     = $area->current();
			$summary = $area->summary();
			$state   = $area->recommendation();
			$rec     = $state['rec'];
			$ways    = array();
			$current = $area->current_way();
			foreach ( $area->ways() as $key => $way ) {
				$ways[] = array(
					'key'    => $key,
					'title'  => self::text( $way['title'] ),
					'plan'   => isset( $way['plan'] ) ? (string) $way['plan'] : '',
					'lock'   => $area->way_lock(
						array_merge(
							array(
								'soon'      => false,
								'extension' => '',
								'plan'      => '',
							),
							$way
						)
					),
					'in_use' => $key === $current,
				);
			}
			$vat_row = $now && $now['vat_row'] ? $now['vat_row'] : null;
			$classes = array();
			if ( class_exists( 'wp_easycart_tax_classes' ) ) {
				foreach ( wp_easycart_tax_classes::classes() as $key => $label ) {
					$default   = wp_easycart_tax_classes::default_rate( $key );
					$classes[] = array(
						'class' => '' === (string) $key ? 'standard' : (string) $key,
						'name'  => self::text( is_array( $label ) && isset( $label['label'] ) ? $label['label'] : $label ),
						'rate'  => null === $default ? null : round( (float) $default, 3 ),
					);
				}
			}
			$counts = $area->product_counts();
			unset( $counts['classes'] );
			$worth = array();
			foreach ( $area->worth() as $item ) {
				$worth[] = array(
					'title' => self::text( $item['title'] ),
					'text'  => self::text( $item['text'] ),
				);
			}
			$service = class_exists( 'wp_easycart_tax_test' ) ? wp_easycart_tax_test::service() : null;
			return wp_easycart_abilities::answer(
				$summary['sentence'],
				array(
					'country'         => $cc,
					'country_name'    => wp_easycart_tax_setup::country_name( $cc ),
					'system'          => $area->system(),
					'tax_name'        => wp_easycart_tax_setup::own_tax_name( $cc ),
					'way'             => $current,
					'ways'            => $ways,
					'tax_service'     => $service,
					'recommendation'  => $rec && ! empty( $rec['supported'] ) ? array(
						'lines'         => array_values( array_map( array( __CLASS__, 'text' ), (array) $rec['summary'] ) ),
						'changes_count' => count( (array) $state['changes'] ),
						'apply_with'    => 'preview-tax-setup, then apply-tax-setup',
					) : null,
					'state_rates'     => wp_easycart_tax_rates::rows( 'state' ),
					'country_rates'   => wp_easycart_tax_rates::rows( 'country' ),
					'every_order'     => ( $now && $now['all_row'] ) ? round( (float) $now['all_row']->all_rate, 3 ) : null,
					'canada'          => ( $now && $now['canada'] ) ? __( 'GST, HST and PST by province are on ( Settings › Taxes ).', 'wp-easycart' ) : null,
					'vat'             => array(
						'charged'            => (bool) $vat_row,
						'name'               => class_exists( 'wp_easycart_vat' ) ? wp_easycart_vat::name() : 'VAT',
						'rate'               => $vat_row ? round( (float) $vat_row->vat_rate, 3 ) : null,
						'included_in_prices' => $vat_row ? (bool) (int) $vat_row->vat_included : null,
						'by_country'         => (bool) get_option( 'ec_vat_by_country' ),
						'countries'          => wp_easycart_tax_rates::vat_countries(),
						'business_rate'      => round( (float) get_option( 'ec_option_vat_custom_rate', 0 ), 3 ),
						'vat_numbers_asked'  => (bool) get_option( 'ec_option_collect_vat_registration_number' ),
						'on_shipping'        => $now ? (bool) $now['vat_shipping'] : null,
						'classes'            => $classes,
					),
					'tax_on_shipping' => $now ? (bool) $now['tax_shipping'] : false,
					'products'        => $counts,
					'test_order'      => class_exists( 'wp_easycart_tax_test' ) ? wp_easycart_tax_test::sample_text() : '',
					'test_addresses'  => self::priced( class_exists( 'wp_easycart_tax_test' ) ? wp_easycart_tax_test::run_all() : array() ),
					'worth_a_look'    => $worth,
					'how_to_change'   => array(
						'recommended_settings' => 'preview-tax-setup, then apply-tax-setup',
						'rates'                => 'preview-tax-rates, then update-tax-rates',
						'switches'             => 'preview-settings / update-settings on the tax page ( ec_option_collect_tax_on_shipping, ec_vat_pricing_method, ec_vat_by_country, ec_option_no_vat_on_shipping, ec_option_enable_easy_canada_tax )',
						'a_test'               => 'test-tax-address, save-test-address',
						'tax_services_keys'    => __( 'The store owner, on Settings › Taxes. No tool changes them.', 'wp-easycart' ),
						'products'             => 'update-products ( taxable )',
					),
				),
				array( __( 'Taxes', 'wp-easycart' ) => self::url() )
			);
		}

		/**
		 * Priced test addresses, for an answer.
		 *
		 * @param array $rows run_all() rows, or address + price() rows.
		 * @return array
		 */
		private static function priced( $rows ) {
			$out = array();
			foreach ( (array) $rows as $row ) {
				$lines = array();
				foreach ( (array) $row['rows'] as $line ) {
					$lines[] = self::text( $line['label'] ) . ': ' . self::text( $line['amount'] );
				}
				$item = array(
					'id'       => isset( $row['id'] ) ? $row['id'] : '',
					'label'    => $row['label'],
					'country'  => $row['country'],
					'state'    => $row['state'],
					'zip'      => $row['zip'],
					'business' => (bool) $row['business'],
					'tax'      => round( (float) $row['tax'], 2 ),
					'total'    => round( (float) $row['total'], 2 ),
					'lines'    => $lines,
					'why'      => array_values( array_map( array( __CLASS__, 'text' ), (array) $row['why'] ) ),
				);
				if ( ! empty( $row['moved'] ) ) {
					$item['moved']  = true;
					$item['before'] = $row['before'];
				}
				$out[] = $item;
			}
			return $out;
		}

		/* ---- test-tax-address ---- */

		/**
		 * The test-tax-address tool.
		 *
		 * @param array $in address, ids, service.
		 * @return array|WP_Error
		 */
		public static function test( $in ) {
			if ( ! class_exists( 'wp_easycart_tax_test' ) ) {
				return new WP_Error( 'wp_easycart_tax', __( 'Tax tests are not available on this install.', 'wp-easycart' ) );
			}
			$list = array();
			if ( ! empty( $in['address'] ) && is_array( $in['address'] ) ) {
				$address = wp_easycart_tax_test::clean_address( array_merge( $in['address'], array( 'id' => 'test' ) ) );
				if ( ! $address ) {
					return new WP_Error( 'wp_easycart_tax_test_address', __( 'Give the address a two-letter country code, such as US or DE.', 'wp-easycart' ) );
				}
				$list[] = $address;
			} elseif ( ! empty( $in['ids'] ) && is_array( $in['ids'] ) ) {
				foreach ( $in['ids'] as $id ) {
					$address = wp_easycart_tax_test::address( sanitize_key( (string) $id ) );
					if ( ! $address ) {
						/* translators: %s: an id */
						return new WP_Error( 'wp_easycart_tax_test_address', sprintf( __( 'The store has no test address %s. get-tax-setup lists them.', 'wp-easycart' ), sanitize_key( (string) $id ) ) );
					}
					$list[] = $address;
				}
			} else {
				$list = wp_easycart_tax_test::addresses();
			}
			$rows = array();
			foreach ( $list as $address ) {
				$rows[] = array_merge( $address, wp_easycart_tax_test::price( $address ) );
			}
			$out     = self::priced( $rows );
			$service = wp_easycart_tax_test::service();
			$notes   = array();
			if ( ! empty( $in['service'] ) ) {
				if ( ! $service ) {
					$notes[] = __( 'No tax service works out this store\'s tax, so these are what checkout charges.', 'wp-easycart' );
				} else {
					foreach ( $list as $i => $address ) {
						if ( $i >= self::MAX_ASKS ) {
							/* translators: 1: tax service, 2: how many */
							$notes[] = sprintf( __( '%1$s was asked about the first %2$d addresses only: ask again with ids for the rest.', 'wp-easycart' ), $service['name'], self::MAX_ASKS );
							break;
						}
						$asked = wp_easycart_tax_test::ask( $address );
						if ( is_wp_error( $asked ) ) {
							$out[ $i ]['service'] = array( 'error' => $asked->get_error_message() );
							continue;
						}
						$lines = array();
						foreach ( $asked['rows'] as $line ) {
							$lines[] = self::text( $line['label'] ) . ': ' . self::text( $line['amount'] );
						}
						$out[ $i ]['service'] = array(
							'name'  => $service['name'],
							'tax'   => round( (float) $asked['tax'], 2 ),
							'total' => round( (float) $asked['total'], 2 ),
							'lines' => $lines,
							'why'   => array_values( array_map( array( __CLASS__, 'text' ), $asked['why'] ) ),
						);
					}
				}
			} elseif ( $service ) {
				/* translators: %s: tax service */
				$notes[] = sprintf( __( '%s works out tax at checkout where it covers the order; these are the store\'s own rates. Ask again with service true for its answer.', 'wp-easycart' ), $service['name'] );
			}
			$sentence = 1 === count( $out )
				/* translators: 1: a place, 2: tax, 3: total */
				? sprintf( __( '%1$s: %2$s tax, %3$s in all.', 'wp-easycart' ), $out[0]['label'], wp_easycart_tax_test::money( $out[0]['tax'] ), wp_easycart_tax_test::money( $out[0]['total'] ) )
				/* translators: %d: how many addresses */
				: sprintf( _n( '%d address priced.', '%d addresses priced.', count( $out ), 'wp-easycart' ), count( $out ) );
			return wp_easycart_abilities::answer(
				$sentence,
				array(
					'test_order' => wp_easycart_tax_test::sample_text(),
					'addresses'  => $out,
					'notes'      => $notes,
				),
				array( __( 'Taxes', 'wp-easycart' ) => self::url() )
			);
		}

		/* ---- save-test-address ---- */

		/**
		 * The save-test-address tool.
		 *
		 * @param array $in address, remove_id, sample_product_id.
		 * @return array|WP_Error
		 */
		public static function save_address( $in ) {
			if ( ! class_exists( 'wp_easycart_tax_test' ) ) {
				return new WP_Error( 'wp_easycart_tax', __( 'Tax tests are not available on this install.', 'wp-easycart' ) );
			}
			$said = array();
			if ( isset( $in['sample_product_id'] ) ) {
				global $wpdb;
				$product_id = max( 0, (int) $in['sample_product_id'] );
				if ( $product_id && ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $product_id ) ) ) {
					/* translators: %d: a product id */
					return new WP_Error( 'wp_easycart_tax_test_product', sprintf( __( 'The store has no product %d.', 'wp-easycart' ), $product_id ) );
				}
				wp_easycart_tax_test::set_sample( $product_id );
				$said[] = wp_easycart_tax_test::sample_text();
			}
			if ( ! empty( $in['remove_id'] ) ) {
				$id = sanitize_key( (string) $in['remove_id'] );
				if ( ! wp_easycart_tax_test::remove( $id ) ) {
					/* translators: %s: an id */
					return new WP_Error( 'wp_easycart_tax_test_address', sprintf( __( 'The store has no test address %s. get-tax-setup lists them.', 'wp-easycart' ), $id ) );
				}
				/* translators: %s: an id */
				$said[] = sprintf( __( 'Test address %s removed.', 'wp-easycart' ), $id );
			}
			$saved = null;
			if ( ! empty( $in['address'] ) && is_array( $in['address'] ) ) {
				if ( ! empty( $in['address']['id'] ) && ! wp_easycart_tax_test::address( sanitize_key( (string) $in['address']['id'] ) ) ) {
					/* translators: %s: an id */
					return new WP_Error( 'wp_easycart_tax_test_address', sprintf( __( 'The store has no test address %s. Leave id out to add one.', 'wp-easycart' ), sanitize_key( (string) $in['address']['id'] ) ) );
				}
				$saved = wp_easycart_tax_test::save( $in['address'] );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				/* translators: %s: a place */
				$said[] = sprintf( __( 'Test address saved: %s.', 'wp-easycart' ), $saved['label'] );
			}
			if ( ! $said ) {
				return new WP_Error( 'wp_easycart_tax_test_nothing', __( 'Give address, remove_id or sample_product_id.', 'wp-easycart' ) );
			}
			wp_easycart_tax_test::forget();
			return wp_easycart_abilities::answer(
				implode( ' ', $said ),
				array(
					'saved'          => $saved,
					'test_order'     => wp_easycart_tax_test::sample_text(),
					'test_addresses' => self::priced( wp_easycart_tax_test::run_all() ),
				),
				array( __( 'Taxes', 'wp-easycart' ) => self::url() )
			);
		}

		/* ---- preview-tax-rates / update-tax-rates ---- */

		/**
		 * The changes asked for, as they would be made now.
		 *
		 * @param array $in state_rates, country_rates, vat_rates.
		 * @return array changes, refused, warnings, unchanged
		 */
		private static function rates_plan( $in ) {
			$out = array(
				'changes'   => array(),
				'refused'   => array(),
				'warnings'  => array(),
				'unchanged' => array(),
			);
			foreach ( array( 'state_rates', 'country_rates', 'vat_rates' ) as $part ) {
				$items = isset( $in[ $part ] ) && is_array( $in[ $part ] ) ? array_values( $in[ $part ] ) : array();
				$made  = array();
				$bad   = array();
				$seen  = array();
				foreach ( $items as $i => $item ) {
					$item   = is_array( $item ) ? $item : array();
					$change = 'vat_rates' === $part ? self::vat_change( $item ) : self::row_change( 'state_rates' === $part ? 'state' : 'country', $item );
					if ( is_wp_error( $change ) ) {
						$bad[] = array(
							'part' => $part,
							'item' => $i,
							'why'  => $change->get_error_message(),
						);
						continue;
					}
					if ( isset( $seen[ $change['target'] ] ) ) {
						$bad[] = array(
							'part' => $part,
							'item' => $i,
							/* translators: %s: a place */
							'why'  => sprintf( __( '%s is asked for twice: give it once.', 'wp-easycart' ), $change['place'] ),
						);
						continue;
					}
					$seen[ $change['target'] ] = true;
					if ( 'none' === $change['op'] ) {
						$out['unchanged'][] = $change['words'];
						continue;
					}
					$made[] = $change;
				}
				if ( $bad ) {
					$out['refused'] = array_merge( $out['refused'], $bad );
					if ( $made ) {
						/* translators: %s: state_rates, country_rates or vat_rates */
						$out['warnings'][] = sprintf( __( 'Nothing in %s is changed until every item in it can be: fix the refused ones and preview again.', 'wp-easycart' ), $part );
					}
					continue;
				}
				$out['changes'] = array_merge( $out['changes'], $made );
			}
			if ( count( $out['changes'] ) > self::MAX_CHANGES ) {
				$out['refused'][] = array(
					'part' => '',
					'item' => null,
					/* translators: %d: most changes */
					'why'  => sprintf( __( 'At most %d changes a preview: split them.', 'wp-easycart' ), self::MAX_CHANGES ),
				);
				$out['changes']   = array();
			}
			$vat_parts = wp_list_filter( $out['changes'], array( 'kind' => 'vat' ) );
			if ( $vat_parts ) {
				$now = class_exists( 'wp_easycart_tax_setup' ) ? wp_easycart_tax_setup::current() : null;
				if ( $now && ! $now['vat_row'] ) {
					$out['warnings'][] = __( 'The store charges no VAT now, so these country rates are kept for when it does ( preview-tax-setup sets VAT up ).', 'wp-easycart' );
				} elseif ( ! get_option( 'ec_vat_by_country' ) ) {
					$out['warnings'][] = __( 'VAT by country is off, so checkout charges one VAT rate everywhere and these rates wait until it is on ( update-settings ec_vat_by_country on the tax page ).', 'wp-easycart' );
				}
				foreach ( $vat_parts as $change ) {
					if ( $change['to_business'] && ! get_option( 'ec_option_collect_vat_registration_number' ) ) {
						$out['warnings'][] = __( 'Checkout doesn’t ask for VAT numbers, so Apply to business changes nothing a shopper sees until it does ( Settings › Checkout ).', 'wp-easycart' );
						break;
					}
				}
			}
			return $out;
		}

		/**
		 * One rate by state or by country, as it would change.
		 *
		 * @param string $kind state | country.
		 * @param array  $item state, country, rate_id, rate, remove.
		 * @return array|WP_Error op ( add | update | remove | none ), kind, id, country, state, place, from, to, target, words
		 */
		private static function row_change( $kind, $item ) {
			$remove = ! empty( $item['remove'] );
			$rate   = isset( $item['rate'] ) && '' !== (string) $item['rate'] ? $item['rate'] : null;
			if ( ! $remove && ( null === $rate || ! is_numeric( $rate ) ) ) {
				return new WP_Error( 'rate', __( 'Give a rate, or remove true.', 'wp-easycart' ) );
			}
			if ( null !== $rate && ( (float) $rate < 0 || (float) $rate > 100 ) ) {
				return new WP_Error( 'rate', __( 'A rate is between 0 and 100.', 'wp-easycart' ) );
			}
			$rows  = wp_easycart_tax_rates::rows( $kind );
			$found = array();
			if ( ! empty( $item['rate_id'] ) ) {
				foreach ( $rows as $row ) {
					if ( (int) $item['rate_id'] === $row['id'] ) {
						$found[] = $row;
					}
				}
				if ( ! $found ) {
					/* translators: %d: a rate id */
					return new WP_Error( 'rate_id', sprintf( 'state' === $kind ? __( 'The store has no state rate %d. get-tax-setup lists them.', 'wp-easycart' ) : __( 'The store has no country rate %d. get-tax-setup lists them.', 'wp-easycart' ), (int) $item['rate_id'] ) );
				}
				$cc    = $found[0]['country'];
				$state = $found[0]['state'];
			} else {
				$default = '';
				if ( 'state' === $kind ) {
					$default = 'CA' === wp_easycart_tax_setup::store_country() ? 'CA' : 'US'; // A state is a US state unless the store is Canadian.
				}
				$cc = wp_easycart_tax_rates::find_country( isset( $item['country'] ) && '' !== (string) $item['country'] ? (string) $item['country'] : $default );
				if ( '' === $cc ) {
					return new WP_Error( 'country', __( 'Give a country the store knows ( a two-letter code such as US ).', 'wp-easycart' ) );
				}
				$state = '';
				if ( 'state' === $kind ) {
					$state = wp_easycart_tax_rates::find_state( $cc, isset( $item['state'] ) ? (string) $item['state'] : '' );
					if ( '' === $state ) {
						/* translators: %s: a country */
						return new WP_Error( 'state', sprintf( __( 'Give a state or province of %s the store knows ( a code such as TX, or its name ).', 'wp-easycart' ), wp_easycart_tax_setup::country_name( $cc ) ) );
					}
				}
				foreach ( $rows as $row ) {
					if ( $row['country'] === $cc && $row['state'] === $state ) {
						$found[] = $row;
					}
				}
			}
			$place = '' !== $state ? wp_easycart_tax_setup::state_name( $cc, $state ) : wp_easycart_tax_setup::country_name( $cc );
			if ( count( $found ) > 1 ) {
				/* translators: 1: a place, 2: rate ids */
				return new WP_Error( 'rate_id', sprintf( __( '%1$s has more than one rate ( %2$s ): name the rate_id to change.', 'wp-easycart' ), $place, implode( ', ', wp_list_pluck( $found, 'id' ) ) ) );
			}
			$row    = $found ? $found[0] : null;
			$change = array(
				'kind'    => $kind,
				'id'      => $row ? $row['id'] : 0,
				'country' => $cc,
				'state'   => $state,
				'place'   => $place,
				'from'    => $row ? $row['rate'] : null,
				'to'      => $remove ? null : wp_easycart_tax_rates::clean_rate( $rate ),
				'target'  => $kind . ':' . $cc . ':' . $state,
			);
			if ( $remove ) {
				if ( ! $row ) {
					/* translators: %s: a place */
					return new WP_Error( 'remove', sprintf( __( 'The store has no rate for %s to remove.', 'wp-easycart' ), $place ) );
				}
				$change['op'] = 'remove';
				/* translators: 1: a place, 2: a rate */
				$change['words'] = sprintf( __( '%1$s: %2$s, removed', 'wp-easycart' ), $place, wp_easycart_tax_setup::pct( $row['rate'] ) );
			} elseif ( ! $row ) {
				$change['op'] = 'add';
				/* translators: 1: a place, 2: a rate */
				$change['words'] = sprintf( __( '%1$s: %2$s, added', 'wp-easycart' ), $place, wp_easycart_tax_setup::pct( $change['to'] ) );
			} elseif ( abs( $row['rate'] - $change['to'] ) < 0.0005 ) {
				$change['op'] = 'none';
				/* translators: 1: a place, 2: a rate */
				$change['words'] = sprintf( __( '%1$s: %2$s already', 'wp-easycart' ), $place, wp_easycart_tax_setup::pct( $row['rate'] ) );
			} else {
				$change['op'] = 'update';
				/* translators: 1: a place, 2: the rate now, 3: the new rate */
				$change['words'] = sprintf( __( '%1$s: %2$s → %3$s', 'wp-easycart' ), $place, wp_easycart_tax_setup::pct( $row['rate'] ), wp_easycart_tax_setup::pct( $change['to'] ) );
			}
			return $change;
		}

		/**
		 * One country's VAT rate, as it would change.
		 *
		 * @param array $item country, rate, apply_to_business, remove.
		 * @return array|WP_Error op ( vat | none ), kind vat, country, place, from, to, from_business, to_business, target, words
		 */
		private static function vat_change( $item ) {
			$cc = wp_easycart_tax_rates::find_country( isset( $item['country'] ) ? (string) $item['country'] : '' );
			if ( '' === $cc ) {
				return new WP_Error( 'country', __( 'Give a country the store knows ( a two-letter code such as DE ).', 'wp-easycart' ) );
			}
			$now    = wp_easycart_tax_rates::vat_country( $cc );
			$remove = ! empty( $item['remove'] );
			$rate   = isset( $item['rate'] ) && '' !== (string) $item['rate'] ? $item['rate'] : null;
			if ( null !== $rate && ( ! is_numeric( $rate ) || (float) $rate < 0 || (float) $rate > 100 ) ) {
				return new WP_Error( 'rate', __( 'A rate is between 0 and 100.', 'wp-easycart' ) );
			}
			$place = wp_easycart_tax_setup::country_name( $cc );
			if ( $remove ) {
				$to = 0.0;
			} elseif ( null !== $rate ) {
				$to = wp_easycart_tax_rates::clean_rate( $rate );
			} elseif ( $now['rate'] > 0 ) {
				$to = $now['rate'];
			} else {
				/* translators: %s: a country */
				return new WP_Error( 'rate', sprintf( __( '%s has no VAT rate yet: give one.', 'wp-easycart' ), $place ) );
			}
			$business = $to <= 0 ? false : ( isset( $item['apply_to_business'] ) ? (bool) $item['apply_to_business'] : ( $now['rate'] > 0 ? $now['apply_to_business'] : false ) );
			$change   = array(
				'kind'          => 'vat',
				'id'            => 0,
				'country'       => $cc,
				'state'         => '',
				'place'         => $place,
				'from'          => $now['rate'],
				'to'            => $to,
				'from_business' => $now['apply_to_business'],
				'to_business'   => $business,
				'target'        => 'vat:' . $cc,
			);
			$words    = function ( $rate, $business ) {
				if ( $rate <= 0 ) {
					return __( 'none', 'wp-easycart' );
				}
				/* translators: %s: a rate */
				return $business ? sprintf( __( '%s, businesses too', 'wp-easycart' ), wp_easycart_tax_setup::pct( $rate ) ) : wp_easycart_tax_setup::pct( $rate );
			};
			if ( abs( $now['rate'] - $to ) < 0.0005 && $now['apply_to_business'] === $business ) {
				$change['op'] = 'none';
				/* translators: 1: a country, 2: its rate */
				$change['words'] = sprintf( __( '%1$s: %2$s already', 'wp-easycart' ), $place, $words( $to, $business ) );
				return $change;
			}
			$change['op'] = 'vat';
			/* translators: 1: a country, 2: the rate now, 3: the new rate */
			$change['words'] = sprintf( __( '%1$s: %2$s → %3$s', 'wp-easycart' ), $place, $words( $now['rate'], $now['apply_to_business'] ), $words( $to, $business ) );
			return $change;
		}

		/**
		 * The preview-tax-rates tool.
		 *
		 * @param array $in state_rates, country_rates, vat_rates.
		 * @return array|WP_Error
		 */
		public static function preview_rates( $in ) {
			if ( ! class_exists( 'wp_easycart_tax_rates' ) || ! class_exists( 'wp_easycart_tax_setup' ) ) {
				return new WP_Error( 'wp_easycart_tax', __( 'Tax rates are not available on this install.', 'wp-easycart' ) );
			}
			$args = array_intersect_key( (array) $in, array_flip( array( 'state_rates', 'country_rates', 'vat_rates' ) ) );
			if ( ! array_filter( $args ) ) {
				return new WP_Error( 'wp_easycart_tax_rates_nothing', __( 'Give state_rates, country_rates or vat_rates.', 'wp-easycart' ) );
			}
			$plan    = self::rates_plan( $args );
			$data    = array(
				'changes'        => wp_list_pluck( $plan['changes'], 'words' ),
				'unchanged'      => $plan['unchanged'],
				'refused'        => $plan['refused'],
				'warnings'       => array_values( array_unique( $plan['warnings'] ) ),
				'test_addresses' => self::priced( class_exists( 'wp_easycart_tax_test' ) ? wp_easycart_tax_test::run_all() : array() ),
			);
			$service = class_exists( 'wp_easycart_tax_test' ) ? wp_easycart_tax_test::service() : null;
			if ( $service ) {
				/* translators: %s: tax service */
				$data['warnings'][] = sprintf( __( '%s works out tax at checkout where it covers the order: these rates are for the orders it doesn\'t cover.', 'wp-easycart' ), $service['name'] );
			}
			if ( ! $plan['changes'] ) {
				return wp_easycart_abilities::answer( $plan['refused'] ? __( 'Nothing can be changed as asked: see refused.', 'wp-easycart' ) : __( 'The rates are already as asked.', 'wp-easycart' ), $data );
			}
			$data['plan_id'] = wp_easycart_abilities::plan_save( 'taxrates', $args, wp_easycart_abilities::fingerprint( $plan['changes'] ) );
			return wp_easycart_abilities::answer(
				/* translators: %d: number of changes */
				sprintf( _n( '%d tax rate change. Show it to the store owner, then update-tax-rates with this plan_id.', '%d tax rate changes. Show them to the store owner, then update-tax-rates with this plan_id.', count( $plan['changes'] ), 'wp-easycart' ), count( $plan['changes'] ) ),
				$data
			);
		}

		/**
		 * The update-tax-rates tool.
		 *
		 * @param array $in plan_id.
		 * @return array|WP_Error
		 */
		public static function update_rates( $in ) {
			if ( ! class_exists( 'wp_easycart_tax_rates' ) || ! class_exists( 'wp_easycart_tax_setup' ) ) {
				return new WP_Error( 'wp_easycart_tax', __( 'Tax rates are not available on this install.', 'wp-easycart' ) );
			}
			$saved = wp_easycart_abilities::plan_get( isset( $in['plan_id'] ) ? (string) $in['plan_id'] : '', 'taxrates' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$plan = self::rates_plan( (array) $saved['args'] );
			if ( ! $plan['changes'] || $plan['refused'] || wp_easycart_abilities::fingerprint( $plan['changes'] ) !== $saved['fingerprint'] ) {
				return new WP_Error( 'wp_easycart_plan_moved', __( 'The tax rates changed since the preview. Run preview-tax-rates again and apply its new plan_id.', 'wp-easycart' ) );
			}
			$before = array();
			if ( class_exists( 'wp_easycart_tax_test' ) ) {
				foreach ( wp_easycart_tax_test::addresses() as $address ) {
					$before[ $address['id'] ] = wp_easycart_tax_test::price( $address );
				}
			}
			$done = array();
			foreach ( $plan['changes'] as $change ) {
				$ok = false;
				if ( 'add' === $change['op'] ) {
					$ok = (bool) wp_easycart_tax_rates::add( $change['kind'], $change['country'], $change['state'], $change['to'] );
				} elseif ( 'update' === $change['op'] ) {
					$ok = wp_easycart_tax_rates::update( $change['id'], $change['to'] );
				} elseif ( 'remove' === $change['op'] ) {
					$ok = wp_easycart_tax_rates::remove( $change['id'] );
				} elseif ( 'vat' === $change['op'] ) {
					$ok = wp_easycart_tax_rates::set_vat_country( $change['country'], $change['to'], $change['to_business'] );
				}
				if ( $ok ) {
					$done[] = $change['words'];
				}
			}
			wp_easycart_abilities::plan_drop( $saved['id'] );
			$batch = wp_easycart_abilities::commit();
			$moved = array();
			if ( class_exists( 'wp_easycart_tax_test' ) ) {
				foreach ( wp_easycart_tax_test::addresses() as $address ) {
					$after = wp_easycart_tax_test::price( $address );
					$was   = isset( $before[ $address['id'] ] ) ? $before[ $address['id'] ] : null;
					if ( $was && ( abs( $was['total'] - $after['total'] ) >= 0.005 || abs( $was['tax'] - $after['tax'] ) >= 0.005 ) ) {
						/* translators: 1: a place, 2: tax before, 3: tax now, 4: total now */
						$moved[] = sprintf( __( '%1$s: tax %2$s → %3$s, %4$s in all', 'wp-easycart' ), $address['label'], wp_easycart_tax_test::money( $was['tax'] ), wp_easycart_tax_test::money( $after['tax'] ), wp_easycart_tax_test::money( $after['total'] ) );
					}
				}
			}
			return wp_easycart_abilities::answer(
				/* translators: %d: number of changes */
				sprintf( _n( '%d tax rate changed. It is listed in Recent changes; undo-change with this batch puts it back.', '%d tax rates changed. They are listed in Recent changes; undo-change with this batch puts them back.', count( $done ), 'wp-easycart' ), count( $done ) ) . ( $moved ? ' ' . __( 'Some test addresses now pay something else.', 'wp-easycart' ) : '' ),
				array(
					'changed'        => $done,
					'batch'          => $batch,
					'test_addresses' => $moved,
				),
				array( __( 'Taxes', 'wp-easycart' ) => self::url() )
			);
		}
	}

endif;
