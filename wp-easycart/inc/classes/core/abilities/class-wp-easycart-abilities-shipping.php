<?php
/**
 * WP EasyCart — shipping setup for AI assistants ( 6.0.7, the shipping setup redesign's part 4, D13 ).
 *
 * The owner's view of shipping in one answer ( get-shipping-setup ), a test cart priced as checkout prices it ( test-shipping-cart:
 * wp_easycart_shipping_test, live rates only when asked ), the store's saved test carts ( save-test-cart ), a carrier's connection check
 * ( check-carrier ), and changes to a place's rates previewed first ( preview-shipping-rates → update-shipping-rates: the store's test
 * carts are run after, a price that moved said; every row change is one settings history row with Undo ). The way itself, live sources,
 * the zone rule, checkout options and the default weight go through preview-shipping / set-shipping and preview-settings /
 * update-settings, which get-shipping-setup names. Carrier keys and passwords are never set here.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities_shipping' ) ) :

	/**
	 * The shipping setup abilities.
	 */
	class wp_easycart_abilities_shipping {

		/** Flags and the tables they mark. */
		const TABLES = array(
			'method'     => 'is_method_based',
			'price'      => 'is_price_based',
			'weight'     => 'is_weight_based',
			'quantity'   => 'is_quantity_based',
			'percentage' => 'is_percentage_based',
		);

		/** Most rate changes in one plan. */
		const MAX_CHANGES = 40;

		/** Rate rows and places are written and undone by wp_easycart_shipping_rates. */
		public static function init() {
		}

		/**
		 * The definitions ( see wp_easycart_abilities::definitions() ).
		 *
		 * @return array
		 */
		public static function definitions() {
			$caps  = array( 'wpec_settings' );
			$place = array(
				'type'       => 'object',
				'properties' => array(
					'country' => array( 'type' => 'string', 'description' => 'Two-letter country code, such as US, CA, GB.' ),
					'state'   => array( 'type' => 'string', 'description' => 'State, province or region code or name.' ),
					'zip'     => array( 'type' => 'string' ),
					'city'    => array( 'type' => 'string' ),
				),
			);
			$cart  = array(
				'type'        => 'object',
				'description' => 'Either items ( product_id and quantity ) or a description of the cart: total, weight and quantity.',
				'properties'  => array(
					'items'    => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'product_id' => array( 'type' => 'integer' ),
								'quantity'   => array( 'type' => 'integer' ),
							),
						),
					),
					'total'    => array( 'type' => 'number' ),
					'weight'   => array( 'type' => 'number' ),
					'quantity' => array( 'type' => 'integer' ),
				),
			);
			return array(
				'get-shipping-setup'     => array(
					'label'       => __( 'Get the shipping setup', 'wp-easycart' ),
					'description' => 'Everything about how the store charges for shipping, as facts: the way in use ( own rate table, live rates, Fraktjakt or none ) and its table, the live sources ( carriers connected, Royal Mail, Shippo, ShipStation ), every place ( shipping zone ) with what it covers and what checkout offers there, the zone rule ( only: a place with prices of its own uses only those; both: those and the rates for everywhere else ), places shipped to with no price, checkout options, weights and products without one, the ship-from address, label services, the saved test carts and the page\'s warnings. Read this first: one way applies to the whole store, so a place cannot use flat rates while another uses live rates. how_to_change names the tool for each part.',
					'category'    => 'wp-easycart-setup',
					'caps'        => $caps,
					'callback'    => array( __CLASS__, 'setup' ),
				),
				'test-shipping-cart'     => array(
					'label'       => __( 'Test a cart', 'wp-easycart' ),
					'description' => 'Price a cart to an address exactly as checkout would: each rate with how it was worked out ( its place, flat price or band, free over, handling fee ) and the rates left out with why ( another place, not shipped there, no band ). Give a cart and a place, or several places, or nothing to run the store\'s saved test carts. Live rates are asked only with live true ( Shippo charges about 1 cent a quote ); the answer says how many sources were asked.',
					'category'    => 'wp-easycart-setup',
					'caps'        => $caps,
					'input'       => array(
						'cart'   => $cart,
						'place'  => $place,
						'places' => array(
							'type'  => 'array',
							'items' => $place,
						),
						'live'   => array( 'type' => 'boolean' ),
					),
					'callback'    => array( __CLASS__, 'test' ),
				),
				'save-test-cart'         => array(
					'label'       => __( 'Save or remove a test cart', 'wp-easycart' ),
					'description' => 'Keep a cart and address as one of the store\'s test carts ( 10 at most; Shipping runs them after every change and flags a price that moved ), or remove one with remove_id.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'change',
					'caps'        => $caps,
					'input'       => array(
						'name'      => array( 'type' => 'string' ),
						'cart'      => $cart,
						'place'     => $place,
						'remove_id' => array( 'type' => 'string' ),
					),
					'callback'    => array( __CLASS__, 'save_cart' ),
				),
				'check-carrier'          => array(
					'label'       => __( 'Check a carrier', 'wp-easycart' ),
					'description' => 'Run a connected carrier\'s connection check ( usps, ups, fedex, dhl, canadapost, auspost ) and answer whether it can quote, or what it needs. Carrier keys and passwords are entered by the store owner on Carriers & labels, never through this tool.',
					'category'    => 'wp-easycart-setup',
					'caps'        => $caps,
					'input'       => array(
						'carrier' => array(
							'type' => 'string',
							'enum' => array( 'usps', 'ups', 'fedex', 'dhl', 'canadapost', 'auspost' ),
						),
					),
					'required'    => array( 'carrier' ),
					'callback'    => array( __CLASS__, 'check_carrier' ),
				),
				'preview-shipping-rates' => array(
					'label'       => __( 'Preview rate changes', 'wp-easycart' ),
					'description' => 'Describe changes to one place\'s rates and get them listed with a plan_id for update-shipping-rates. place is a zone name or zone_id, or "everywhere" for the rates for everywhere else; new_place makes a place first ( name and countries: codes such as CA, or country-region such as US-AK ). For flat rates: add { label, price, free_over }; for bands ( price, weight, quantity, percentage tables ): add { from, price }; change { rate_id, label, price, free_over, from }; remove [ rate_id ]. For live services: change { rate_id, fixed_price ( null = the carrier\'s price ), free_over }. Only the table in use unless table is given. The answer lists the store\'s test carts and what they pay now; update-shipping-rates runs them again.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'preview',
					'caps'        => $caps,
					'input'       => array(
						'place'     => array( 'type' => 'string' ),
						'new_place' => array(
							'type'       => 'object',
							'properties' => array(
								'name'      => array( 'type' => 'string' ),
								'countries' => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
							),
						),
						'table'     => array(
							'type' => 'string',
							'enum' => array( 'method', 'price', 'weight', 'quantity', 'percentage', 'live' ),
						),
						'add'       => array(
							'type'  => 'array',
							'items' => array( 'type' => 'object' ),
						),
						'change'    => array(
							'type'  => 'array',
							'items' => array( 'type' => 'object' ),
						),
						'remove'    => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
					),
					'callback'    => array( __CLASS__, 'preview_rates' ),
				),
				'update-shipping-rates'  => array(
					'label'       => __( 'Change rates', 'wp-easycart' ),
					'description' => 'Apply a preview-shipping-rates plan by its plan_id. Refused if the rates changed since the preview. Each change is in Recent changes with Undo. The answer runs the store\'s test carts and says which prices moved.',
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

		/** The Shipping page's area. */
		private static function area() {
			return class_exists( 'wp_easycart_admin_setup_shipping' ) ? new wp_easycart_admin_setup_shipping() : null;
		}

		/* ---- get-shipping-setup ---- */

		/**
		 * The shipping setup as facts.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		public static function setup( $in ) {
			$area = self::area();
			if ( ! $area || ! class_exists( 'wp_easycart_shipping_test' ) ) {
				return new WP_Error( 'wp_easycart_shipping', __( 'Shipping setup is not available on this install.', 'wp-easycart' ) );
			}
			$state   = wp_easycart_shipping_test::state();
			$main    = $area->main_way();
			$kind    = class_exists( 'wp_easycart_admin_shipping_places' ) ? wp_easycart_admin_shipping_places::kind() : '';
			$places  = array();
			$unpaid  = array();
			if ( '' !== $kind ) {
				$all = wp_easycart_admin_shipping_places::places( $kind );
				foreach ( array_slice( $all, 0, 20 ) as $place ) {
					$rows = array();
					foreach ( $place['rows'] as $row ) {
						$rows[] = self::row_facts( $row, $kind );
					}
					$places[] = array(
						'zone_id'         => $place['zone_id'],
						'name'            => $place['name'],
						'covers'          => $place['covers'],
						'shipped_to'      => $place['shipped'],
						'rates'           => $rows,
						'checkout_offers' => wp_easycart_admin_shipping_places::pays( $place, $kind, $all ),
					);
				}
				$unpaid = array_values( array_slice( wp_easycart_admin_shipping_places::unpriced( $all ), 0, 10 ) );
			}
			$sources = array();
			if ( 'live' === $main ) {
				foreach ( $area->carriers_for( $area->store_country() ) as $key => $name ) {
					$sources[] = array(
						'source'    => $key,
						'name'      => $name,
						'connected' => class_exists( 'ec_live_shipping' ) && method_exists( 'ec_live_shipping', 'carrier_is_set_up' ) && ec_live_shipping::carrier_is_set_up( $key ),
					);
				}
				foreach ( array( 'shippo', 'shipstation', 'royalmail' ) as $key ) {
					$ways = $area->ways();
					if ( isset( $ways[ $key ] ) ) {
						$sources[] = array(
							'source'    => $key,
							'name'      => $ways[ $key ]['title'],
							'connected' => in_array( $key, $area->current_ways(), true ),
							'plan'      => $ways[ $key ]['plan'],
						);
					}
				}
			}
			$ship_from = class_exists( 'wp_easycart_admin_shipping_carriers' ) ? wp_easycart_admin_shipping_carriers::ship_from() : array();
			$carts     = array();
			foreach ( wp_easycart_shipping_test::carts() as $cart ) {
				$carts[] = array(
					'id'          => $cart['id'],
					'name'        => $cart['name'],
					'last_prices' => isset( $cart['last']['text'] ) ? $cart['last']['text'] : '',
				);
			}
			$worth = array();
			foreach ( $area->worth() as $item ) {
				$worth[] = $item['title'] . ': ' . $item['text'];
			}
			$summary = $area->summary();
			return wp_easycart_abilities::answer(
				isset( $summary['sentence'] ) ? $summary['sentence'] : '',
				array(
					'way'              => $main,
					'table'            => isset( self::TABLES[ $state['method'] ] ) ? $state['method'] : ( 'live' === $state['method'] ? 'live' : '' ),
					'shipping_on'      => $state['on'],
					'sources'          => $sources,
					'zone_rule'        => wp_easycart_shipping_test::zone_rule(),
					'places'           => $places,
					'places_no_price'  => $unpaid,
					'ships_to_count'   => count( $area->ship_to_countries() ),
					'checkout'         => array(
						'local_pickup'        => (bool) get_option( 'ec_option_add_local_pickup' ),
						'hide_cart_estimate'  => (bool) get_option( 'ec_option_hide_shipping_rate_page1' ),
						'billing_address_only'=> (bool) get_option( 'ec_option_ship_to_billing_global' ),
						'subscriptions_ship'  => (bool) get_option( 'ec_option_collect_shipping_for_subscriptions' ),
						'delivery_days'       => (bool) get_option( 'ec_option_show_delivery_days_live_shipping' ),
						'handling_fee'        => $state['handling'],
						'no_live_rate'        => ec_shipping::live_rate_fallback(), /* 6.0.8: stop | backup ( amount, label ) | free */
					),
					'weights'          => array(
						'unit'                 => $area->weight_unit(),
						'default_weight'       => class_exists( 'wp_easycart_packages' ) && method_exists( 'wp_easycart_packages', 'default_weight' ) ? (float) wp_easycart_packages::default_weight() : 0,
						'products_no_weight'   => $area->products_without_weight(),
						'rates_read_weights'   => $area->needs_weights(),
					),
					'ship_from'        => $ship_from,
					'test_carts'       => $carts,
					'worth_a_look'     => $worth,
					'how_to_change'    => array(
						'way, own table, starter rates, free shipping over, where you ship' => 'preview-shipping, then set-shipping',
						'a place\'s rates or a new place'                                    => 'preview-shipping-rates, then update-shipping-rates',
						'zone rule'                                                          => 'preview-settings / update-settings: ec_option_shipping_zone_rule ( only | both )',
						'checkout options'                                                   => 'preview-settings / update-settings: ec_option_add_local_pickup, ec_option_hide_shipping_rate_page1, ec_option_ship_to_billing_global, ec_option_collect_shipping_for_subscriptions, ec_option_show_delivery_days_live_shipping, shipping_handling_rate, ec_option_live_rate_missing ( stop | backup | free ), ec_option_live_rate_backup_rate, ec_option_live_rate_backup_label',
						'default weight'                                                     => 'preview-settings / update-settings: ec_option_default_product_weight',
						'product weights'                                                    => 'list-products, then preview-product-changes / update-products ( weight )',
						'carrier accounts'                                                   => 'the store owner, on Carriers & labels ( keys are never set through tools ); check-carrier checks one',
					),
				),
				array(
					__( 'Shipping', 'wp-easycart' )          => admin_url( 'admin.php?page=wp-easycart-settings&subpage=shipping-settings' ),
					__( 'Rates', 'wp-easycart' )             => admin_url( 'admin.php?page=wp-easycart-settings&subpage=shipping-rates' ),
					__( 'Carriers & labels', 'wp-easycart' ) => ( class_exists( 'wp_easycart_admin_setup_carriers' ) ? wp_easycart_admin_setup_carriers::page_url() : admin_url( 'admin.php?page=wp-easycart-settings&subpage=setup-carriers' ) ),
				)
			);
		}

		/**
		 * A rate row as facts.
		 *
		 * @param object $row  ec_shippingrate row.
		 * @param string $kind Table.
		 * @return array
		 */
		private static function row_facts( $row, $kind ) {
			$out = array( 'rate_id' => (int) $row->shippingrate_id );
			if ( 'method' === $kind ) {
				$out['label']     = wp_strip_all_tags( (string) $row->shipping_label );
				$out['price']     = (float) $row->shipping_rate;
				$out['free_over'] = (float) $row->free_shipping_at > 0 ? (float) $row->free_shipping_at : null;
			} elseif ( 'live' === $kind ) {
				$out['label']       = wp_strip_all_tags( (string) $row->shipping_label );
				$out['code']        = (string) $row->shipping_code;
				$out['fixed_price'] = ( null !== $row->shipping_override_rate && '' !== (string) $row->shipping_override_rate ) ? (float) $row->shipping_override_rate : null;
				$out['free_over']   = (float) $row->free_shipping_at > 0 ? (float) $row->free_shipping_at : null;
			} else {
				$out['from']  = (float) $row->trigger_rate;
				$out['price'] = (float) $row->shipping_rate;
			}
			return $out;
		}

		/* ---- test-shipping-cart, save-test-cart, check-carrier ---- */

		/**
		 * Price a cart, or the saved test carts.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		public static function test( $in ) {
			$live = ! empty( $in['live'] );
			if ( empty( $in['cart'] ) ) {
				$runs = wp_easycart_shipping_test::run_all( array( 'live' => $live, 'remember' => false ) );
				if ( ! $runs ) {
					return new WP_Error( 'wp_easycart_test_cart', __( 'Give a cart and a place: the store has no saved test carts yet.', 'wp-easycart' ) );
				}
				$out = array();
				foreach ( $runs as $run ) {
					$out[] = array(
						'name'   => $run['name'],
						'result' => self::trim_result( $run['result'] ),
					);
				}
				/* translators: %s: number of test carts */
				return wp_easycart_abilities::answer( sprintf( _n( 'Ran %s test cart.', 'Ran %s test carts.', count( $out ), 'wp-easycart' ), number_format_i18n( count( $out ) ) ), array( 'test_carts' => $out ) );
			}
			$places = ! empty( $in['places'] ) && is_array( $in['places'] ) ? array_slice( $in['places'], 0, 10 ) : array( isset( $in['place'] ) ? (array) $in['place'] : array() );
			$out    = array();
			$quotes = 0;
			foreach ( $places as $place ) {
				$result  = wp_easycart_shipping_test::price( (array) $in['cart'], (array) $place, array( 'live' => $live ) );
				$quotes += (int) $result['quotes'];
				$out[]   = self::trim_result( $result );
			}
			$first = $out[0];
			$text  = '' !== $first['blocked'] ? $first['blocked'] : implode( ' · ', wp_list_pluck( $first['rates'], 'text' ) );
			return wp_easycart_abilities::answer( $first['cart'] . ' → ' . $first['place'] . ': ' . $text, array( 'results' => $out, 'live_quotes_asked' => $quotes ) );
		}

		/**
		 * A price() result for an answer.
		 *
		 * @param array $result wp_easycart_shipping_test::price().
		 * @return array
		 */
		private static function trim_result( $result ) {
			$rates = array();
			foreach ( $result['rates'] as $rate ) {
				$rates[] = array(
					'label'  => $rate['label'],
					'amount' => $rate['amount'],
					'how'    => $rate['how'],
					'text'   => $rate['label'] . ' ' . $rate['price'],
				);
			}
			return array(
				'cart'     => $result['cart'],
				'place'    => $result['place'],
				'rates'    => $rates,
				'left_out' => $result['left_out'],
				'blocked'  => $result['blocked'],
				'notes'    => $result['notes'],
				'live'     => $result['live'],
			);
		}

		/**
		 * Save or remove a test cart.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		public static function save_cart( $in ) {
			if ( ! empty( $in['remove_id'] ) ) {
				$gone = wp_easycart_shipping_test::remove( sanitize_key( (string) $in['remove_id'] ) );
				return $gone ? wp_easycart_abilities::answer( __( 'Test cart removed.', 'wp-easycart' ) ) : new WP_Error( 'wp_easycart_test_cart', __( 'No test cart has that id.', 'wp-easycart' ) );
			}
			$id = wp_easycart_shipping_test::save( isset( $in['name'] ) ? (string) $in['name'] : '', isset( $in['cart'] ) ? (array) $in['cart'] : array(), isset( $in['place'] ) ? (array) $in['place'] : array() );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			return wp_easycart_abilities::answer( __( 'Test cart saved. Shipping runs it after every change.', 'wp-easycart' ), array( 'id' => $id ) );
		}

		/**
		 * A carrier's connection check.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		public static function check_carrier( $in ) {
			$carrier = isset( $in['carrier'] ) ? sanitize_key( (string) $in['carrier'] ) : '';
			if ( ! function_exists( 'ecv2_shipping_carrier_status_detail' ) && class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				wp_easycart_admin_settings_registry::page( 'shipping-settings' ); // the declaration defines it
			}
			if ( ! function_exists( 'ecv2_shipping_carrier_status_detail' ) ) {
				return new WP_Error( 'wp_easycart_carrier', __( 'Carrier checks are not available on this install.', 'wp-easycart' ) );
			}
			$detail = (array) ecv2_shipping_carrier_status_detail( $carrier, true );
			$status = isset( $detail['status'] ) ? (string) $detail['status'] : '';
			$words  = array(
				'connected'  => __( 'Connected: it can quote at checkout.', 'wp-easycart' ),
				'error'      => __( 'The carrier refused the connection.', 'wp-easycart' ),
				'incomplete' => __( 'Some account details are missing.', 'wp-easycart' ),
				'disabled'   => __( 'Switched off.', 'wp-easycart' ),
				''           => __( 'Not set up: its account details are entered on Carriers & labels.', 'wp-easycart' ),
			);
			return wp_easycart_abilities::answer(
				( isset( $words[ $status ] ) ? $words[ $status ] : $status ) . ( ! empty( $detail['note'] ) ? ' ' . $detail['note'] : '' ),
				array(
					'carrier' => $carrier,
					'status'  => '' !== $status ? $status : 'not_set_up',
					'note'    => isset( $detail['note'] ) ? (string) $detail['note'] : '',
				),
				array( __( 'Carriers & labels', 'wp-easycart' ) => ( class_exists( 'wp_easycart_admin_setup_carriers' ) ? wp_easycart_admin_setup_carriers::page_url() : admin_url( 'admin.php?page=wp-easycart-settings&subpage=setup-carriers' ) ) )
			);
		}

		/* ---- preview-shipping-rates → update-shipping-rates ---- */

		/**
		 * The plan for a place's rates ( checked, described, nothing written ).
		 *
		 * @param array $in Input.
		 * @return array plan ( zone_id, new_place, table, ops ), changes ( words ), refused ( words ), rows ( the place's rows now )
		 */
		private static function plan( $in ) {
			global $wpdb;
			$state = wp_easycart_shipping_test::state();
			$table = isset( $in['table'] ) ? sanitize_key( (string) $in['table'] ) : '';
			if ( '' === $table ) {
				$table = isset( self::TABLES[ $state['method'] ] ) ? $state['method'] : ( 'live' === $state['method'] ? 'live' : 'method' );
			}
			$out = array(
				'plan'    => array( 'table' => $table, 'zone_id' => 0, 'new_place' => null, 'ops' => array() ),
				'changes' => array(),
				'refused' => array(),
				'rows'    => array(),
			);
			if ( ! isset( self::TABLES[ $table ] ) && 'live' !== $table ) {
				$out['refused'][] = __( 'Unknown table: method, price, weight, quantity, percentage or live.', 'wp-easycart' );
				return $out;
			}
			$names = wp_easycart_shipping_test::zone_names();
			if ( ! empty( $in['new_place'] ) && is_array( $in['new_place'] ) ) {
				$name = isset( $in['new_place']['name'] ) ? trim( sanitize_text_field( (string) $in['new_place']['name'] ) ) : '';
				$locs = array();
				foreach ( isset( $in['new_place']['countries'] ) ? (array) $in['new_place']['countries'] : array() as $code ) {
					$parts = explode( '-', strtoupper( preg_replace( '/[^A-Za-z\-]/', '', (string) $code ) ), 2 );
					if ( 2 === strlen( $parts[0] ) && $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT( id_cnt ) FROM ec_country WHERE iso2_cnt = %s', $parts[0] ) ) ) {
						$locs[] = array( $parts[0], isset( $parts[1] ) ? $parts[1] : '' );
					} else {
						/* translators: %s: what was given */
						$out['refused'][] = sprintf( __( '%s isn’t a country code.', 'wp-easycart' ), (string) $code );
					}
				}
				if ( '' === $name || ! $locs ) {
					$out['refused'][] = __( 'A new place needs a name and at least one country.', 'wp-easycart' );
				} elseif ( in_array( strtolower( $name ), array_map( 'strtolower', $names ), true ) ) {
					/* translators: %s: a place */
					$out['refused'][] = sprintf( __( 'A place named %s already exists: give its name as place.', 'wp-easycart' ), $name );
				} else {
					$out['plan']['new_place'] = array( 'name' => $name, 'locations' => $locs );
					/* translators: 1: a place, 2: countries */
					$out['changes'][] = sprintf( __( 'Make the place %1$s: %2$s.', 'wp-easycart' ), $name, implode( ', ', array_map( function ( $loc ) { return '' !== $loc[1] ? $loc[0] . '-' . $loc[1] : $loc[0]; }, $locs ) ) );
				}
			} else {
				$want = isset( $in['place'] ) ? trim( (string) $in['place'] ) : 'everywhere';
				if ( '' === $want || in_array( strtolower( $want ), array( 'everywhere', 'everywhere else', '0' ), true ) ) {
					$out['plan']['zone_id'] = 0;
				} elseif ( ctype_digit( $want ) && isset( $names[ (int) $want ] ) ) {
					$out['plan']['zone_id'] = (int) $want;
				} else {
					$found = array_search( strtolower( $want ), array_map( 'strtolower', $names ), true );
					if ( false === $found ) {
						/* translators: %s: a place */
						$out['refused'][] = sprintf( __( 'No place is named %s. Give new_place to make it.', 'wp-easycart' ), $want );
						return $out;
					}
					$out['plan']['zone_id'] = (int) $found;
				}
			}
			$zone     = (int) $out['plan']['zone_id'];
			$where    = 0 === $zone && empty( $out['plan']['new_place'] ) ? __( 'everywhere else', 'wp-easycart' ) : ( $out['plan']['new_place'] ? $out['plan']['new_place']['name'] : $names[ $zone ] );
			$existing = array();
			foreach ( $state['rows'] as $row ) {
				if ( (int) $row->zone_id === $zone && empty( $out['plan']['new_place'] ) && self::row_is( $row, $table ) ) {
					$existing[ (int) $row->shippingrate_id ] = $row;
					$out['rows'][]                           = self::row_facts( $row, $table );
				}
			}
			$money = function ( $v ) {
				return is_numeric( $v ) && (float) $v >= 0;
			};
			$count = 0;
			foreach ( isset( $in['add'] ) ? (array) $in['add'] : array() as $add ) {
				$add = (array) $add;
				if ( ++$count > self::MAX_CHANGES ) {
					break;
				}
				if ( 'live' === $table ) {
					$out['refused'][] = __( 'Live services are picked on Rates ( WP EasyCart PRO\'s carrier services tools pick them too ); here they can only change.', 'wp-easycart' );
					continue;
				}
				if ( 'method' === $table ) {
					$label = isset( $add['label'] ) ? trim( sanitize_text_field( (string) $add['label'] ) ) : '';
					if ( '' === $label || ! isset( $add['price'] ) || ! $money( $add['price'] ) || ( isset( $add['free_over'] ) && null !== $add['free_over'] && ! $money( $add['free_over'] ) ) ) {
						$out['refused'][] = __( 'A flat rate needs a label and a price of 0 or more.', 'wp-easycart' );
						continue;
					}
					$op = array( 'do' => 'add', 'label' => $label, 'price' => (float) $add['price'], 'free_over' => isset( $add['free_over'] ) && null !== $add['free_over'] ? (float) $add['free_over'] : 0 );
					/* translators: 1: rate name, 2: price, 3: a place */
					$out['changes'][] = sprintf( __( 'Add %1$s at %2$s for %3$s.', 'wp-easycart' ), $label, wp_easycart_abilities::money( $op['price'] ), $where ) . ( $op['free_over'] > 0 ? ' ' . sprintf( /* translators: %s: an order total */ __( 'Free over %s.', 'wp-easycart' ), wp_easycart_abilities::money( $op['free_over'] ) ) : '' );
				} else {
					if ( ! isset( $add['from'], $add['price'] ) || ! $money( $add['from'] ) || ! $money( $add['price'] ) ) {
						$out['refused'][] = __( 'A band needs from and price, each 0 or more.', 'wp-easycart' );
						continue;
					}
					$op = array( 'do' => 'add', 'from' => (float) $add['from'], 'price' => (float) $add['price'] );
					/* translators: 1: where the band starts, 2: price, 3: a place */
					$out['changes'][] = sprintf( __( 'Add a band from %1$s: %2$s, for %3$s.', 'wp-easycart' ), 'weight' === $table ? wp_easycart_shipping_test::weight_text( $op['from'] ) : ( 'quantity' === $table ? number_format_i18n( $op['from'] ) : wp_easycart_abilities::money( $op['from'] ) ), 'percentage' === $table ? number_format_i18n( $op['price'], 2 ) . '%' : wp_easycart_abilities::money( $op['price'] ), $where );
				}
				$out['plan']['ops'][] = $op;
			}
			foreach ( isset( $in['change'] ) ? (array) $in['change'] : array() as $change ) {
				$change = (array) $change;
				$id     = isset( $change['rate_id'] ) ? (int) $change['rate_id'] : 0;
				if ( ++$count > self::MAX_CHANGES ) {
					break;
				}
				if ( ! isset( $existing[ $id ] ) ) {
					/* translators: %s: a rate id */
					$out['refused'][] = sprintf( __( 'Rate %s isn’t one of this place’s rates in this table.', 'wp-easycart' ), (string) $id );
					continue;
				}
				$set = array();
				if ( isset( $change['label'] ) && 'method' === $table ) {
					$set['shipping_label'] = trim( sanitize_text_field( (string) $change['label'] ) );
				}
				if ( isset( $change['price'] ) && 'live' !== $table && $money( $change['price'] ) ) {
					$set['shipping_rate'] = (float) $change['price'];
				}
				if ( isset( $change['from'] ) && ! in_array( $table, array( 'method', 'live' ), true ) && $money( $change['from'] ) ) {
					$set['trigger_rate'] = (float) $change['from'];
				}
				if ( array_key_exists( 'free_over', $change ) && in_array( $table, array( 'method', 'live' ), true ) ) {
					$set['free_shipping_at'] = ( null === $change['free_over'] || ! $money( $change['free_over'] ) ) ? 0 : (float) $change['free_over'];
				}
				if ( array_key_exists( 'fixed_price', $change ) && 'live' === $table ) {
					$set['shipping_override_rate'] = ( null === $change['fixed_price'] || '' === $change['fixed_price'] ) ? null : ( $money( $change['fixed_price'] ) ? (float) $change['fixed_price'] : null );
				}
				if ( ! $set ) {
					/* translators: %s: a rate id */
					$out['refused'][] = sprintf( __( 'Nothing to change on rate %s for this table.', 'wp-easycart' ), (string) $id );
					continue;
				}
				$out['plan']['ops'][] = array( 'do' => 'change', 'id' => $id, 'set' => $set );
				/* translators: 1: rate, 2: what changes */
				$out['changes'][] = sprintf( __( 'Change %1$s: %2$s.', 'wp-easycart' ), self::row_name( $existing[ $id ], $table ), self::set_words( $set ) );
			}
			foreach ( isset( $in['remove'] ) ? (array) $in['remove'] : array() as $id ) {
				$id = (int) $id;
				if ( ++$count > self::MAX_CHANGES ) {
					break;
				}
				if ( ! isset( $existing[ $id ] ) ) {
					/* translators: %s: a rate id */
					$out['refused'][] = sprintf( __( 'Rate %s isn’t one of this place’s rates in this table.', 'wp-easycart' ), (string) $id );
					continue;
				}
				$out['plan']['ops'][] = array( 'do' => 'remove', 'id' => $id );
				/* translators: %s: rate */
				$out['changes'][] = sprintf( __( 'Remove %s.', 'wp-easycart' ), self::row_name( $existing[ $id ], $table ) );
			}
			return $out;
		}

		/** Whether a rate row belongs to a table. */
		private static function row_is( $row, $table ) {
			return 'live' === $table ? 'live' === wp_easycart_shipping_test::kind_of( $row ) : ! empty( $row->{ self::TABLES[ $table ] } );
		}

		/** A rate row in words. */
		private static function row_name( $row, $table ) {
			if ( in_array( $table, array( 'method', 'live' ), true ) ) {
				return wp_strip_all_tags( (string) $row->shipping_label );
			}
			/* translators: %s: where a band starts */
			return sprintf( __( 'the band from %s', 'wp-easycart' ), 'weight' === $table ? wp_easycart_shipping_test::weight_text( $row->trigger_rate ) : number_format_i18n( (float) $row->trigger_rate, 2 ) );
		}

		/** What a change sets, in words. */
		private static function set_words( $set ) {
			$words = array();
			foreach ( $set as $key => $value ) {
				if ( 'shipping_label' === $key ) {
					/* translators: %s: a name */
					$words[] = sprintf( __( 'named %s', 'wp-easycart' ), $value );
				} elseif ( 'shipping_rate' === $key ) {
					/* translators: %s: a price */
					$words[] = sprintf( __( 'price %s', 'wp-easycart' ), wp_easycart_abilities::money( $value ) );
				} elseif ( 'trigger_rate' === $key ) {
					/* translators: %s: where a band starts */
					$words[] = sprintf( __( 'from %s', 'wp-easycart' ), number_format_i18n( (float) $value, 2 ) );
				} elseif ( 'free_shipping_at' === $key ) {
					/* translators: %s: an order total */
					$words[] = (float) $value > 0 ? sprintf( __( 'free over %s', 'wp-easycart' ), wp_easycart_abilities::money( $value ) ) : __( 'no free shipping over an amount', 'wp-easycart' );
				} elseif ( 'shipping_override_rate' === $key ) {
					/* translators: %s: a price */
					$words[] = null === $value ? __( 'the carrier’s price', 'wp-easycart' ) : sprintf( __( 'a fixed price of %s', 'wp-easycart' ), wp_easycart_abilities::money( $value ) );
				}
			}
			return implode( ', ', $words );
		}

		/**
		 * Preview a place's rate changes.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		public static function preview_rates( $in ) {
			$plan = self::plan( $in );
			$data = array(
				'table'      => $plan['plan']['table'],
				'rates_now'  => $plan['rows'],
				'changes'    => $plan['changes'],
				'refused'    => $plan['refused'],
				'test_carts' => array(),
			);
			foreach ( wp_easycart_shipping_test::carts() as $cart ) {
				$data['test_carts'][] = array(
					'name'       => $cart['name'],
					'prices_now' => isset( $cart['last']['text'] ) ? $cart['last']['text'] : '',
				);
			}
			if ( ! $plan['plan']['ops'] && empty( $plan['plan']['new_place'] ) ) {
				return wp_easycart_abilities::answer( $plan['refused'] ? __( 'Nothing to change: see refused.', 'wp-easycart' ) : __( 'Nothing to change.', 'wp-easycart' ), $data );
			}
			$data['plan_id'] = wp_easycart_abilities::plan_save( 'shiprates', $in, wp_easycart_abilities::fingerprint( array( $plan['plan'], $plan['rows'] ) ) );
			/* translators: %s: number of changes */
			return wp_easycart_abilities::answer( sprintf( _n( '%s change, ready for update-shipping-rates.', '%s changes, ready for update-shipping-rates.', count( $plan['changes'] ), 'wp-easycart' ), number_format_i18n( count( $plan['changes'] ) ) ), $data );
		}

		/**
		 * Apply a plan: the place, the rows, each in the settings history with Undo; then the test carts.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		public static function update_rates( $in ) {
			global $wpdb;
			$saved = wp_easycart_abilities::plan_get( isset( $in['plan_id'] ) ? $in['plan_id'] : '', 'shiprates' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$plan = self::plan( (array) $saved['args'] );
			if ( ( ! $plan['plan']['ops'] && empty( $plan['plan']['new_place'] ) ) || wp_easycart_abilities::fingerprint( array( $plan['plan'], $plan['rows'] ) ) !== $saved['fingerprint'] ) {
				return new WP_Error( 'wp_easycart_plan_moved', __( 'The rates changed since the preview. Run preview-shipping-rates again.', 'wp-easycart' ) );
			}
			$table = $plan['plan']['table'];
			$zone  = (int) $plan['plan']['zone_id'];
			if ( ! empty( $plan['plan']['new_place'] ) ) {
				$zone = wp_easycart_shipping_rates::add_zone( $plan['plan']['new_place']['name'], $plan['plan']['new_place']['locations'] );
			}
			foreach ( $plan['plan']['ops'] as $op ) {
				if ( 'add' === $op['do'] ) {
					wp_easycart_shipping_rates::add(
						$table,
						$zone,
						array(
							'shipping_rate'    => $op['price'],
							'trigger_rate'     => isset( $op['from'] ) ? $op['from'] : 0,
							'shipping_label'   => isset( $op['label'] ) ? $op['label'] : '',
							'free_shipping_at' => isset( $op['free_over'] ) ? $op['free_over'] : 0,
						)
					);
					continue;
				}
				$before = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_shippingrate WHERE shippingrate_id = %d', $op['id'] ) );
				if ( ! $before ) {
					continue;
				}
				/* translators: %s: a rate */
				$label = sprintf( __( 'Shipping rate %s', 'wp-easycart' ), self::row_name( $before, $table ) );
				if ( 'remove' === $op['do'] ) {
					wp_easycart_shipping_rates::remove( $op['id'], $label );
				} else {
					wp_easycart_shipping_rates::update( $op['id'], $op['set'], $label );
				}
			}
			$batch = wp_easycart_abilities::commit();
			wp_easycart_abilities::plan_drop( $saved['id'] );
			$runs  = array();
			foreach ( wp_easycart_shipping_test::run_all() as $run ) {
				$runs[] = array(
					'name'   => $run['name'],
					'moved'  => $run['moved'],
					'before' => $run['before'],
					'after'  => $run['after'],
				);
			}
			/* translators: %s: number of changes */
			return wp_easycart_abilities::answer( sprintf( _n( '%s change made. Undo is in Recent changes.', '%s changes made. Undo is in Recent changes.', count( $plan['changes'] ), 'wp-easycart' ), number_format_i18n( count( $plan['changes'] ) ) ), array( 'changes' => $plan['changes'], 'history_batch' => $batch, 'test_carts' => $runs ), array( __( 'Rates', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-settings&subpage=shipping-rates' ) ) );
		}
	}

endif;
