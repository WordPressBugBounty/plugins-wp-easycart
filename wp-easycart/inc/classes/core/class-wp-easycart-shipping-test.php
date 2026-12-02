<?php
/**
 * WP EasyCart — shipping test carts ( 6.0.7, D8 of the shipping setup plan ).
 *
 * Prices a cart to an address the way checkout does ( ec_shipping, with the cart session's address swapped in and put back ) and says
 * why: each rate with how it was worked out ( its place, flat or the band it fell in, free over an amount, the handling fee ), each
 * place's rates that were left out and why, and what stops shipping altogether ( shipping off, a place the store doesn't ship to, no
 * rates ). A cart is products and quantities ( their price and weight, the default weight for one without ) or a total, weight and
 * number of items. Live rates are quoted through WP EasyCart PRO's ec_live_shipping::quote_for() when it has one ( 6.0.7 ).
 *
 * The store keeps up to MAX test carts ( option OPTION ), each with the prices it got last, so Shipping can run them all after a
 * change and say which price moved. Store setup › Shipping and the AI assistant's shipping tools use this class.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_shipping_test' ) ) :

	/**
	 * Shipping test carts.
	 */
	class wp_easycart_shipping_test {

		/** The saved test carts. */
		const OPTION = 'wp_easycart_shipping_test_carts';

		/** Most test carts kept. */
		const MAX = 10;

		/** Most products in one test cart. */
		const MAX_ITEMS = 20;

		/** The store's own rate tables and their ec_shippingrate flags. */
		const MODES = array(
			'method'     => 'is_method_based',
			'price'      => 'is_price_based',
			'weight'     => 'is_weight_based',
			'quantity'   => 'is_quantity_based',
			'percentage' => 'is_percentage_based',
		);

		/** Live rate flags and the carrier each names. */
		const LIVE_FLAGS = array(
			'is_usps_based'       => 'USPS',
			'is_ups_based'        => 'UPS',
			'is_fedex_based'      => 'FedEx',
			'is_dhl_based'        => 'DHL Express',
			'is_canadapost_based' => 'Canada Post',
			'is_auspost_based'    => 'Australia Post',
		);

		/** Whether a place with prices of its own also gets the prices for everywhere else ( D5 ): only | both. */
		const ZONE_RULE = 'ec_option_shipping_zone_rule';

		/* ---- The zone rule ---- */

		/**
		 * The zone rule checkout prices with ( D5 ): 'only' = an address in a shipping zone with rates of the store's table gets only
		 * that zone's; 'both' = those and the rates for everywhere else, as every store set up before 6.0.7 ( never saved = both ).
		 *
		 * @return string only | both
		 */
		public static function zone_rule() {
			$rule = ( 'only' === get_option( self::ZONE_RULE, 'both' ) ) ? 'only' : 'both';
			/**
			 * Whether a place with prices of its own also gets the prices for everywhere else.
			 *
			 * @since 6.0.7
			 * @param string $rule only | both.
			 */
			return ( 'only' === apply_filters( 'wp_easycart_shipping_zone_rule', $rule ) ) ? 'only' : 'both';
		}

		/** A new store starts with the zone rule most stores expect ( ec_db_manager::seed_new_store_options() ). */
		public static function seed_new_store() {
			add_option( self::ZONE_RULE, 'only' );
		}

		/**
		 * Which table a rate row belongs to: method | price | weight | quantity | percentage | live, '' for none.
		 *
		 * @param object $row ec_shippingrate row.
		 * @return string
		 */
		public static function kind_of( $row ) {
			foreach ( self::MODES as $mode => $flag ) {
				if ( ! empty( $row->{$flag} ) ) {
					return $mode;
				}
			}
			foreach ( array_keys( self::LIVE_FLAGS ) as $flag ) {
				if ( ! empty( $row->{$flag} ) ) {
					return 'live';
				}
			}
			return '';
		}

		/**
		 * The tables a place's shipping zones have rows of ( the zone rule then leaves out those tables' rows for everywhere else ).
		 *
		 * @param array $rows     ec_shippingrate rows.
		 * @param array $zone_ids The place's zone ids.
		 * @return array kind => true, empty while the rule is both
		 */
		public static function zoned_kinds( $rows, $zone_ids ) {
			if ( 'only' !== self::zone_rule() ) {
				return array();
			}
			$ids = array_map( 'intval', (array) $zone_ids );
			$out = array();
			foreach ( (array) $rows as $row ) {
				if ( (int) $row->zone_id > 0 && in_array( (int) $row->zone_id, $ids, true ) ) {
					$kind = self::kind_of( $row );
					if ( '' !== $kind ) {
						$out[ $kind ] = true;
					}
				}
			}
			return $out;
		}

		/* ---- Carts and places ---- */

		/**
		 * A cart from what was posted or saved: items ( product_id, quantity ) or a description ( total, weight, quantity ).
		 *
		 * @param array $raw items, total, weight, quantity.
		 * @return array items, total, weight, quantity ( the description; 0 when items are given )
		 */
		public static function clean_cart( $raw ) {
			$raw   = (array) $raw;
			$items = array();
			if ( ! empty( $raw['items'] ) && is_array( $raw['items'] ) ) {
				foreach ( $raw['items'] as $item ) {
					$item = (array) $item;
					$id   = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;
					$qty  = isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
					if ( $id <= 0 || $qty <= 0 ) {
						continue;
					}
					$items[ $id ] = array(
						'product_id' => $id,
						'quantity'   => min( 999, ( isset( $items[ $id ] ) ? $items[ $id ]['quantity'] : 0 ) + $qty ),
					);
					if ( count( $items ) >= self::MAX_ITEMS ) {
						break;
					}
				}
			}
			$number = function ( $key ) use ( $raw ) {
				if ( ! isset( $raw[ $key ] ) || is_array( $raw[ $key ] ) ) {
					return 0.0;
				}
				$value = str_replace( array( ' ', ',' ), array( '', '.' ), (string) $raw[ $key ] );
				return is_numeric( $value ) ? max( 0.0, (float) $value ) : 0.0;
			};
			return array(
				'items'    => array_values( $items ),
				'total'    => $items ? 0.0 : round( $number( 'total' ), 2 ),
				'weight'   => $items ? 0.0 : round( $number( 'weight' ), 3 ),
				'quantity' => $items ? 0 : max( 1, (int) $number( 'quantity' ) ),
			);
		}

		/**
		 * A place from what was posted or saved.
		 *
		 * @param array $raw country, state, zip, city.
		 * @return array country, state, zip, city
		 */
		public static function clean_place( $raw ) {
			$raw     = (array) $raw;
			$get     = function ( $key, $max ) use ( $raw ) {
				return isset( $raw[ $key ] ) && ! is_array( $raw[ $key ] ) ? substr( trim( sanitize_text_field( (string) $raw[ $key ] ) ), 0, $max ) : '';
			};
			$country = strtoupper( preg_replace( '/[^A-Za-z]/', '', $get( 'country', 2 ) ) );
			$state   = $get( 'state', 40 );
			if ( '' !== $country && '' !== $state && class_exists( 'wp_easycart_address' ) && method_exists( 'wp_easycart_address', 'region_code' ) ) {
				$state = (string) wp_easycart_address::region_code( $country, $state );
			}
			return array(
				'country' => $country,
				'state'   => $state,
				'zip'     => $get( 'zip', 20 ),
				'city'    => $get( 'city', 60 ),
			);
		}

		/**
		 * What a cart holds, as checkout weighs it: the products' prices, weights ( the default weight for one that ships without its
		 * own ) and the lines that ship.
		 *
		 * @param array $cart A clean_cart() cart.
		 * @return array total, weight, quantity, label, lines ( product_id, title, quantity, price, weight, ships, defaulted ), notes
		 */
		public static function measure( $cart ) {
			$cart = self::clean_cart( $cart );
			$out  = array(
				'total'    => (float) $cart['total'],
				'weight'   => (float) $cart['weight'],
				'quantity' => (int) $cart['quantity'],
				'label'    => '',
				'lines'    => array(),
				'notes'    => array(),
			);
			if ( ! $cart['items'] ) {
				$out['label'] = self::describe_label( $out['total'], $out['weight'], $out['quantity'] );
				return $out;
			}
			global $wpdb;
			$ids             = wp_list_pluck( $cart['items'], 'product_id' );
			$rows            = (array) $wpdb->get_results( 'SELECT product_id, title, model_number, price, weight, is_shippable, exclude_shippable_calculation FROM ec_product WHERE product_id IN ( ' . implode( ',', array_map( 'intval', $ids ) ) . ' )', OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integers only.
			$default         = ( class_exists( 'wp_easycart_packages' ) && method_exists( 'wp_easycart_packages', 'default_weight' ) ) ? (float) wp_easycart_packages::default_weight() : 0.0;
			$names           = array();
			$nothing         = 0;
			$out['quantity'] = 0;
			foreach ( $cart['items'] as $item ) {
				if ( ! isset( $rows[ $item['product_id'] ] ) ) {
					continue;
				}
				$row       = $rows[ $item['product_id'] ];
				$qty       = (int) $item['quantity'];
				$ships     = ! empty( $row->is_shippable );
				$counts    = $ships && empty( $row->exclude_shippable_calculation );
				$weight    = (float) $row->weight;
				$defaulted = $counts && $weight <= 0 && $default > 0;
				if ( $defaulted ) {
					$weight = $default;
				} elseif ( $counts && $weight <= 0 ) {
					++$nothing;
				}
				$out['total'] += (float) $row->price * $qty;
				if ( $counts ) {
					$out['weight']   += $weight * $qty;
					$out['quantity'] += $qty;
				}
				$out['lines'][] = array(
					'product_id' => (int) $row->product_id,
					'title'      => wp_strip_all_tags( (string) $row->title ),
					'quantity'   => $qty,
					'price'      => (float) $row->price,
					'weight'     => $weight,
					'ships'      => $ships,
					'counts'     => $counts,
					'defaulted'  => $defaulted,
				);
				/* translators: 1: quantity, 2: product name */
				$names[] = sprintf( __( '%1$s × %2$s', 'wp-easycart' ), number_format_i18n( $qty ), wp_strip_all_tags( (string) $row->title ) );
			}
			$out['total']  = round( $out['total'], 2 );
			$out['weight'] = round( $out['weight'], 3 );
			$out['label']  = self::join( $names );
			if ( $nothing > 0 ) {
				/* translators: %s: number of products */
				$out['notes'][] = sprintf( _n( '%s product in this cart ships with no weight, so it counts as weighing nothing.', '%s products in this cart ship with no weight, so they count as weighing nothing.', $nothing, 'wp-easycart' ), number_format_i18n( $nothing ) );
			}
			foreach ( $out['lines'] as $line ) {
				if ( $line['defaulted'] ) {
					/* translators: 1: product name, 2: a weight with its unit */
					$out['notes'][] = sprintf( __( '%1$s has no weight, so it counts as %2$s.', 'wp-easycart' ), $line['title'], self::weight_text( $default ) );
				}
			}
			return $out;
		}

		/**
		 * A described cart in words.
		 *
		 * @param float $total    Order total.
		 * @param float $weight   Weight.
		 * @param int   $quantity Items.
		 * @return string
		 */
		private static function describe_label( $total, $weight, $quantity ) {
			/* translators: 1: an order total, 2: a weight with its unit, 3: number of items */
			return sprintf( _n( '%1$s order, %2$s, %3$s item', '%1$s order, %2$s, %3$s items', max( 1, $quantity ), 'wp-easycart' ), self::money( $total ), self::weight_text( $weight ), number_format_i18n( max( 1, $quantity ) ) );
		}

		/**
		 * A place in words: the city or postcode, the region and the country.
		 *
		 * @param array $place A clean_place() place.
		 * @return string
		 */
		public static function place_label( $place ) {
			$place = self::clean_place( $place );
			$parts = array();
			if ( '' !== $place['city'] ) {
				$parts[] = $place['city'];
			} elseif ( '' !== $place['zip'] ) {
				$parts[] = $place['zip'];
			}
			if ( '' !== $place['state'] ) {
				$parts[] = $place['state'];
			}
			$parts[] = self::country_name( $place['country'] );
			return implode( ', ', array_filter( $parts, 'strlen' ) );
		}

		/**
		 * A country's name ( its code when unknown ).
		 *
		 * @param string $cc ISO code.
		 * @return string
		 */
		public static function country_name( $cc ) {
			global $wpdb;
			if ( '' === $cc ) {
				return __( 'No country', 'wp-easycart' );
			}
			$name = $wpdb->get_var( $wpdb->prepare( 'SELECT name_cnt FROM ec_country WHERE iso2_cnt = %s LIMIT 1', $cc ) );
			return $name ? (string) $name : $cc;
		}

		/* ---- Pricing ---- */

		/**
		 * What checkout offers a cart at a place, and why.
		 *
		 * @param array $cart  A cart ( clean_cart() keys ).
		 * @param array $place A place ( clean_place() keys ).
		 * @param array $args  live ( ask live sources: true | false ), measure ( 6.0.9: a measure() answer to price in place of the cart's:
		 *                     the product editor's Shipping section prices one product with its weight and size as typed, nothing saved ).
		 * @return array cart ( label ), place ( label ), way, rates ( id, label, amount, price, how, place ), left_out ( label, why ),
		 *               blocked ( '' or why nothing ships ), notes, live ( asked | not_asked | unavailable | '' ), quotes ( live requests made )
		 */
		public static function price( $cart, $place, $args = array() ) {
			$args    = wp_parse_args( (array) $args, array( 'live' => false ) );
			$measure = ( isset( $args['measure'] ) && is_array( $args['measure'] ) ) ? wp_parse_args(
				$args['measure'],
				array(
					'total'    => 0.0,
					'weight'   => 0.0,
					'quantity' => 1,
					'label'    => '',
					'lines'    => array(),
					'notes'    => array(),
				)
			) : self::measure( $cart );
			$place   = self::clean_place( $place );
			$state   = self::state();
			$out     = array(
				'cart'     => $measure['label'],
				'measure'  => array(
					'total'    => $measure['total'],
					'weight'   => $measure['weight'],
					'quantity' => $measure['quantity'],
				),
				'place'    => self::place_label( $place ),
				'way'      => $state['on'] ? $state['method'] : 'none',
				'rates'    => array(),
				'left_out' => array(),
				'blocked'  => '',
				'notes'    => $measure['notes'],
				'live'     => '',
				'quotes'   => 0,
			);
			if ( ! $state['on'] ) {
				$out['blocked'] = __( 'Shipping is off, so checkout doesn’t ask for an address and charges nothing for shipping.', 'wp-easycart' );
				return $out;
			}
			if ( '' === $place['country'] ) {
				$out['blocked'] = __( 'Pick a country to ship to.', 'wp-easycart' );
				return $out;
			}
			if ( ! self::ships_to( $place['country'] ) ) {
				/* translators: %s: country */
				$out['blocked'] = sprintf( __( '%s isn’t a place you ship to, so checkout refuses this address.', 'wp-easycart' ), self::country_name( $place['country'] ) );
				return $out;
			}
			if ( $measure['lines'] && 0 === $measure['quantity'] ) {
				$out['blocked'] = __( 'Nothing in this cart ships, so checkout charges no shipping.', 'wp-easycart' );
				return $out;
			}
			$zones = self::zones_for( $place );
			if ( isset( self::MODES[ $state['method'] ] ) ) {
				self::own_rates( $state, $measure, $place, $zones, $out );
			} elseif ( 'live' === $state['method'] ) {
				self::live_rates( $state, $measure, $place, $zones, $out, ! empty( $args['live'] ) );
			} else {
				$out['live']    = 'unavailable';
				$out['blocked'] = __( 'Fraktjakt quotes each order itself; place a test order to see its prices.', 'wp-easycart' );
			}
			foreach ( $out['rates'] as $i => $rate ) {
				if ( 'free' === $rate['id'] ) { // checkout's local pickup choice
					$out['rates'][ $i ]['how']   = __( 'Local pickup, offered beside every rate.', 'wp-easycart' );
					$out['rates'][ $i ]['place'] = '';
				}
			}
			return $out;
		}

		/**
		 * Prices for the store's own rate tables.
		 *
		 * @param array $state   state().
		 * @param array $measure measure().
		 * @param array $place   Place.
		 * @param array $zones   zone_id => name the place is in.
		 * @param array $out     Answer, filled.
		 */
		private static function own_rates( $state, $measure, $place, $zones, &$out ) {
			$mode   = $state['method'];
			$flag   = self::MODES[ $mode ];
			$rows   = array();
			$names  = self::zone_names();
			$others = array();
			foreach ( $state['rows'] as $row ) {
				if ( empty( $row->{$flag} ) ) {
					continue;
				}
				$zone = (int) $row->zone_id;
				if ( $zone > 0 && ! isset( $zones[ $zone ] ) ) {
					$others[ $zone ] = isset( $names[ $zone ] ) ? $names[ $zone ] : '#' . $zone;
					continue;
				}
				$rows[] = $row;
			}
			foreach ( $others as $zone => $name ) {
				$out['left_out'][] = array(
					/* translators: %s: a shipping zone */
					'label' => sprintf( __( '%s’s rates', 'wp-easycart' ), $name ),
					/* translators: 1: a place, 2: a shipping zone */
					'why'   => sprintf( __( '%1$s isn’t in %2$s.', 'wp-easycart' ), $out['place'], $name ),
				);
			}
			$zoned = array();
			$open  = false;
			foreach ( $rows as $row ) {
				if ( (int) $row->zone_id > 0 ) {
					$zoned[ (int) $row->zone_id ] = $names[ (int) $row->zone_id ];
				} else {
					$open = true;
				}
			}
			if ( $zoned && $open && 'only' === self::zone_rule() ) {
				/* D5: a place with prices of its own uses only those, as ec_shipping does. */
				$rows              = array_values(
					array_filter(
						$rows,
						function ( $row ) {
							return (int) $row->zone_id > 0;
						}
					)
				);
				$open              = false;
				$out['left_out'][] = array(
					'label' => __( 'Your rates for everywhere else', 'wp-easycart' ),
					/* translators: 1: a place, 2: shipping zones */
					'why'   => sprintf( __( '%1$s is in %2$s, which has prices of its own.', 'wp-easycart' ), $out['place'], self::join( array_values( $zoned ) ) ),
				);
			}
			if ( $zoned && $open ) {
				/* translators: 1: a place, 2: shipping zones */
				$out['notes'][] = sprintf( __( '%1$s is in %2$s, so it gets those rates and your rates for everywhere else together.', 'wp-easycart' ), $out['place'], self::join( array_values( $zoned ) ) );
			}
			$found = self::checkout_rates( $measure, $place );
			if ( null === $found ) {
				$out['blocked'] = __( 'Checkout couldn’t price this cart.', 'wp-easycart' );
				return;
			}
			if ( ! $found ) {
				$out['blocked'] = $rows
					? __( 'No band covers this cart, so checkout can’t offer shipping here.', 'wp-easycart' )
					: __( 'No rate applies here, so checkout can’t offer shipping to this address.', 'wp-easycart' );
				return;
			}
			$handling = self::handling_note( $state );
			if ( 'method' === $mode ) {
				$by_id = array();
				foreach ( $rows as $row ) {
					$by_id[ (string) $row->shippingrate_id ] = $row;
				}
				foreach ( $found as $rate ) {
					$row = isset( $by_id[ $rate['id'] ] ) ? $by_id[ $rate['id'] ] : null;
					$how = array();
					if ( $row ) {
						$how[] = self::where( $row, $names );
						/* translators: %s: a price */
						$how[] = sprintf( __( '%s flat', 'wp-easycart' ), self::money( $row->shipping_rate ) );
						if ( (float) $row->free_shipping_at > 0 ) {
							/* translators: %s: an order total */
							$how[] = ( $measure['total'] >= (float) $row->free_shipping_at ) ? sprintf( __( 'free because the order is over %s', 'wp-easycart' ), self::money( $row->free_shipping_at ) ) : sprintf( __( 'free over %s', 'wp-easycart' ), self::money( $row->free_shipping_at ) );
						}
					}
					if ( '' !== $handling ) {
						$how[] = $handling;
					}
					$out['rates'][] = self::rate( $rate, implode( ' · ', $how ), $row ? self::where( $row, $names ) : '' );
				}
				return;
			}
			$value = ( 'weight' === $mode ) ? $measure['weight'] : ( 'quantity' === $mode ? $measure['quantity'] : $measure['total'] );
			$band  = null;
			foreach ( $rows as $row ) {
				if ( $value >= (float) $row->trigger_rate && ( null === $band || (float) $row->trigger_rate > (float) $band->trigger_rate ) ) {
					$band = $row;
				}
			}
			$how = array();
			if ( $band ) {
				$how[] = self::where( $band, $names );
				$from  = ( 'weight' === $mode ) ? self::weight_text( $band->trigger_rate ) : ( 'quantity' === $mode ? number_format_i18n( (float) $band->trigger_rate ) : self::money( $band->trigger_rate ) );
				$size  = ( 'weight' === $mode ) ? self::weight_text( $value ) : ( 'quantity' === $mode ? sprintf( /* translators: %s: number of items */ _n( '%s item', '%s items', (int) $value, 'wp-easycart' ), number_format_i18n( $value ) ) : self::money( $value ) );
				/* translators: 1: the cart's weight, total or items, 2: where the band starts */
				$how[] = sprintf( __( '%1$s is in the band from %2$s', 'wp-easycart' ), $size, $from );
				if ( 'percentage' === $mode ) {
					/* translators: 1: a percentage, 2: an order total */
					$how[] = sprintf( __( '%1$s%% of %2$s', 'wp-easycart' ), number_format_i18n( (float) $band->shipping_rate, 2 ), self::money( $measure['total'] ) );
				}
				if ( $zoned && $open ) {
					$how[] = __( 'bands from every place that applies are read together', 'wp-easycart' );
				}
			}
			if ( ! $band ) {
				$how[] = $rows ? __( 'below your first band, so no rate is added', 'wp-easycart' ) : __( 'no bands yet, so nothing is added for shipping itself', 'wp-easycart' );
			}
			if ( '' !== $handling ) {
				$how[] = $handling;
			}
			foreach ( $found as $rate ) {
				$out['rates'][] = self::rate( $rate, implode( ' · ', $how ), $band ? self::where( $band, $names ) : '' );
			}
		}

		/**
		 * Live prices: quoted only when asked ( a carrier quote can cost money ), through WP EasyCart PRO 6.0.7.
		 *
		 * @param array $state   state().
		 * @param array $measure measure().
		 * @param array $place   Place.
		 * @param array $zones   zone_id => name.
		 * @param array $out     Answer, filled.
		 * @param bool  $ask     Ask the live sources.
		 */
		private static function live_rates( $state, $measure, $place, $zones, &$out, $ask ) {
			if ( ! self::live_ready() ) {
				$out['live']    = 'unavailable';
				$out['blocked'] = __( 'Testing live rates needs WP EasyCart PRO 6.0.7 or newer.', 'wp-easycart' );
				return;
			}
			if ( ! $ask ) {
				$out['live']    = 'not_asked';
				$out['blocked'] = __( 'Live rates are asked for only when you run this cart, since some services charge per quote.', 'wp-easycart' );
				return;
			}
			$answer        = (array) call_user_func( array( 'ec_live_shipping', 'quote_for' ), $measure, $place, array( 'zones' => array_keys( $zones ) ) );
			$out['live']   = 'asked';
			$out['quotes'] = isset( $answer['quotes'] ) ? (int) $answer['quotes'] : 0;
			foreach ( isset( $answer['rates'] ) ? (array) $answer['rates'] : array() as $rate ) {
				$rate           = wp_parse_args(
					(array) $rate,
					array(
						'id'     => '',
						'label'  => '',
						'amount' => 0,
						'how'    => '',
						'place'  => '',
					)
				);
				$rate['amount'] = (float) $rate['amount'];
				$rate['price']  = $rate['amount'] > 0 ? self::money( $rate['amount'] ) : __( 'Free', 'wp-easycart' );
				$out['rates'][] = $rate;
			}
			foreach ( isset( $answer['left_out'] ) ? (array) $answer['left_out'] : array() as $left ) {
				$out['left_out'][] = wp_parse_args(
					(array) $left,
					array(
						'label' => '',
						'why'   => '',
					)
				);
			}
			if ( ! $out['rates'] ) {
				$out['blocked'] = ! empty( $answer['blocked'] ) ? (string) $answer['blocked'] : __( 'No live rate came back for this cart, so checkout can’t offer shipping here.', 'wp-easycart' );
			}
		}

		/** Whether live rates can be tested ( WP EasyCart PRO 6.0.7 ). */
		public static function live_ready() {
			/* inc/ec_config.php loads the live rate classes only while the store uses live rates. */
			if ( ! class_exists( 'ec_live_shipping' ) && defined( 'WP_EASYCART_ADMIN_PRO_VERSION' ) ) {
				foreach ( array( WP_PLUGIN_DIR . '/wp-easycart-pro/inc/classes/shipping/', EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/' ) as $dir ) {
					if ( file_exists( $dir . 'ec_live_shipping.php' ) ) {
						include_once $dir . 'ec_live_shipping.php';
						if ( ! class_exists( 'ec_shipper' ) && file_exists( $dir . 'ec_shipper.php' ) ) {
							include_once $dir . 'ec_shipper.php';
						}
						break;
					}
				}
			}
			return class_exists( 'ec_live_shipping' ) && method_exists( 'ec_live_shipping', 'quote_for' );
		}

		/**
		 * Checkout's own rates for the cart at the place: ec_shipping with the cart session's address swapped in and put back.
		 *
		 * @param array $measure measure().
		 * @param array $place   Place.
		 * @return array|null list of array( id, label, amount ), null when checkout could not be asked
		 */
		public static function checkout_rates( $measure, $place ) {
			if ( ! class_exists( 'ec_shipping' ) || ! isset( $GLOBALS['ec_cart_data'] ) || ! is_object( $GLOBALS['ec_cart_data'] ) || ! isset( $GLOBALS['ec_cart_data']->cart_data ) ) {
				return null;
			}
			$data   = $GLOBALS['ec_cart_data']->cart_data;
			$fields = array( 'shipping_country', 'shipping_state', 'shipping_zip', 'shipping_city', 'estimate_shipping_country', 'estimate_shipping_state', 'estimate_shipping_zip', 'shipping_method', 'expedited_shipping' );
			$keep   = array();
			$absent = array(); /* 6.0.7: fields the session never had ( a store without that column ) go again afterwards: ec_db::save_cart_data() writes every property as a column. */
			foreach ( $fields as $field ) {
				if ( ! property_exists( $data, $field ) ) {
					$absent[] = $field;
				}
				$keep[ $field ] = isset( $data->{$field} ) ? $data->{$field} : null;
			}
			$keep_discount                                 = isset( $GLOBALS['wpeasycart_current_coupon_discount'] ) ? $GLOBALS['wpeasycart_current_coupon_discount'] : null;
			$data->shipping_country                        = $place['country'];
			$data->shipping_state                          = $place['state'];
			$data->shipping_zip                            = $place['zip'];
			$data->shipping_city                           = $place['city'];
			$data->estimate_shipping_country               = $place['country'];
			$data->estimate_shipping_state                 = $place['state'];
			$data->estimate_shipping_zip                   = $place['zip'];
			$data->shipping_method                         = '';
			$data->expedited_shipping                      = '';
			$GLOBALS['wpeasycart_current_coupon_discount'] = 0; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the storefront's own global, put back below.
			$out = array();
			try {
				$language = wp_easycart_language();
				$shipping = new ec_shipping( (float) $measure['total'], (float) $measure['weight'], max( 1, (int) $measure['quantity'] ), 'RADIO', false, 1, 1, 1, array() );
				foreach ( (array) $shipping->get_shipping_rate_data( $language->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_standard' ), $language->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_express' ), 1 ) as $rate ) {
					$out[] = array(
						'id'     => (string) $rate->id,
						'label'  => wp_strip_all_tags( (string) $rate->label ),
						'amount' => (float) $rate->amount,
					);
				}
			} catch ( Throwable $e ) {
				$out = null;
			}
			foreach ( $keep as $field => $value ) {
				if ( in_array( $field, $absent, true ) ) {
					unset( $data->{$field} );
				} else {
					$data->{$field} = $value;
				}
			}
			$GLOBALS['wpeasycart_current_coupon_discount'] = $keep_discount; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back.
			return $out;
		}

		/**
		 * A rate for the answer.
		 *
		 * @param array  $rate  id, label, amount.
		 * @param string $how   How it was worked out.
		 * @param string $where Its place.
		 * @return array
		 */
		private static function rate( $rate, $how, $where ) {
			return array(
				'id'     => (string) $rate['id'],
				'label'  => (string) $rate['label'],
				'amount' => round( (float) $rate['amount'], 2 ),
				'price'  => ( (float) $rate['amount'] > 0 ) ? self::money( $rate['amount'] ) : __( 'Free', 'wp-easycart' ),
				'how'    => $how,
				'place'  => $where,
			);
		}

		/**
		 * A rate row's place.
		 *
		 * @param object $row   ec_shippingrate row.
		 * @param array  $names zone_id => name.
		 * @return string
		 */
		private static function where( $row, $names ) {
			$zone = (int) $row->zone_id;
			return ( $zone > 0 && isset( $names[ $zone ] ) ) ? $names[ $zone ] : __( 'Everywhere else', 'wp-easycart' );
		}

		/**
		 * The handling fee in words, '' for none.
		 *
		 * @param array $state state().
		 * @return string
		 */
		private static function handling_note( $state ) {
			/* translators: %s: a handling fee */
			return ( $state['handling'] > 0 ) ? sprintf( __( 'includes your %s handling fee', 'wp-easycart' ), self::money( $state['handling'] ) ) : '';
		}

		/* ---- The store ---- */

		/**
		 * Shipping as checkout reads it: on, method, handling, pickup, rows.
		 *
		 * @return array
		 */
		public static function state() {
			global $wpdb;
			$setting = $wpdb->get_row( 'SELECT shipping_method, shipping_handling_rate FROM ec_setting LIMIT 1' );
			$method  = $setting ? (string) $setting->shipping_method : 'method';
			$method  = (string) apply_filters( 'wp_easycart_shipping_method', '' !== $method ? $method : 'method' );
			return array(
				'on'       => (bool) get_option( 'ec_option_use_shipping' ),
				'method'   => $method,
				'handling' => $setting ? (float) $setting->shipping_handling_rate : 0.0,
				'pickup'   => (bool) get_option( 'ec_option_add_local_pickup' ),
				'rows'     => (array) $wpdb->get_results( 'SELECT * FROM ec_shippingrate ORDER BY shipping_order ASC, shippingrate_id ASC' ),
			);
		}

		/**
		 * Whether shoppers can pick this country to ship to.
		 *
		 * @param string $cc ISO code.
		 * @return bool
		 */
		public static function ships_to( $cc ) {
			global $wpdb;
			return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT( id_cnt ) FROM ec_country WHERE iso2_cnt = %s AND ship_to_active = 1', $cc ) );
		}

		/**
		 * The shipping zones a place is in, as checkout finds them.
		 *
		 * @param array $place Place.
		 * @return array zone_id => name
		 */
		public static function zones_for( $place ) {
			global $wpdb;
			$ids   = (array) $wpdb->get_col( $wpdb->prepare( "SELECT zone_id FROM ec_zone_to_location WHERE ( iso2_cnt = %s AND ( code_sta = '-1' OR code_sta = '' ) ) OR ( iso2_cnt = %s AND code_sta = %s )", $place['country'], $place['country'], $place['state'] ) );
			$names = self::zone_names();
			$out   = array();
			foreach ( $ids as $id ) {
				$out[ (int) $id ] = isset( $names[ (int) $id ] ) ? $names[ (int) $id ] : '#' . (int) $id;
			}
			return $out;
		}

		/**
		 * Every shipping zone's name.
		 *
		 * @return array zone_id => name
		 */
		public static function zone_names() {
			global $wpdb;
			$out = array();
			foreach ( (array) $wpdb->get_results( 'SELECT zone_id, zone_name FROM ec_zone' ) as $row ) {
				$out[ (int) $row->zone_id ] = wp_strip_all_tags( (string) $row->zone_name );
			}
			return $out;
		}

		/* ---- Saved test carts ---- */

		/**
		 * The store's test carts.
		 *
		 * @return array list of array( id, name, cart, place, last ( signature, rates, at ) )
		 */
		public static function carts() {
			$saved = get_option( self::OPTION, array() );
			$out   = array();
			foreach ( is_array( $saved ) ? $saved : array() as $cart ) {
				if ( ! is_array( $cart ) || empty( $cart['id'] ) ) {
					continue;
				}
				$out[] = array(
					'id'    => sanitize_key( $cart['id'] ),
					'name'  => isset( $cart['name'] ) ? (string) $cart['name'] : '',
					'cart'  => self::clean_cart( isset( $cart['cart'] ) ? $cart['cart'] : array() ),
					'place' => self::clean_place( isset( $cart['place'] ) ? $cart['place'] : array() ),
					'last'  => isset( $cart['last'] ) && is_array( $cart['last'] ) ? $cart['last'] : array(),
				);
			}
			return array_slice( $out, 0, self::MAX );
		}

		/**
		 * Save a test cart ( its prices now become the ones later runs compare with ).
		 *
		 * @param string $name  Name ( a description is made when empty ).
		 * @param array  $cart  Cart.
		 * @param array  $place Place.
		 * @return string|WP_Error The test cart's id.
		 */
		public static function save( $name, $cart, $place ) {
			$carts = self::carts();
			if ( count( $carts ) >= self::MAX ) {
				/* translators: %s: most test carts */
				return new WP_Error( 'wp_easycart_test_carts_full', sprintf( __( 'You can keep %s test carts. Remove one first.', 'wp-easycart' ), number_format_i18n( self::MAX ) ) );
			}
			$cart  = self::clean_cart( $cart );
			$place = self::clean_place( $place );
			if ( '' === $place['country'] ) {
				return new WP_Error( 'wp_easycart_test_cart_place', __( 'Pick a country to ship to.', 'wp-easycart' ) );
			}
			$result = self::price( $cart, $place );
			$name   = trim( sanitize_text_field( (string) $name ) );
			if ( '' === $name ) {
				/* translators: 1: what the cart holds, 2: a place */
				$name = sprintf( __( '%1$s to %2$s', 'wp-easycart' ), $result['cart'], $result['place'] );
			}
			$id      = substr( md5( wp_json_encode( array( $cart, $place, microtime() ) ) ), 0, 10 );
			$carts[] = array(
				'id'    => $id,
				'name'  => substr( $name, 0, 120 ),
				'cart'  => $cart,
				'place' => $place,
				'last'  => self::last_of( $result ),
			);
			update_option( self::OPTION, $carts, false );
			return $id;
		}

		/**
		 * Remove a test cart.
		 *
		 * @param string $id Test cart id.
		 * @return bool Whether one was removed.
		 */
		public static function remove( $id ) {
			$carts = self::carts();
			$keep  = array();
			foreach ( $carts as $cart ) {
				if ( $cart['id'] !== $id ) {
					$keep[] = $cart;
				}
			}
			if ( count( $keep ) === count( $carts ) ) {
				return false;
			}
			update_option( self::OPTION, $keep, false );
			return true;
		}

		/**
		 * Run every test cart: today's prices, and what moved since they were last seen ( then remembered ).
		 *
		 * @param array $args live ( ask live sources ), remember ( keep today's prices as the ones to compare with ).
		 * @return array list of array( id, name, result ( price() ), moved ( bool ), before ( text ), after ( text ) )
		 */
		public static function run_all( $args = array() ) {
			$args  = wp_parse_args(
				(array) $args,
				array(
					'live'     => false,
					'remember' => true,
				)
			);
			$carts = self::carts();
			$out   = array();
			$save  = false;
			foreach ( $carts as $i => $cart ) {
				$result = self::price( $cart['cart'], $cart['place'], array( 'live' => $args['live'] ) );
				$last   = self::last_of( $result );
				$asked  = 'not_asked' !== $result['live'];
				$moved  = $asked && ! empty( $cart['last']['signature'] ) && $cart['last']['signature'] !== $last['signature'];
				$out[]  = array(
					'id'     => $cart['id'],
					'name'   => $cart['name'],
					'result' => $result,
					'moved'  => $moved,
					'before' => isset( $cart['last']['text'] ) ? (string) $cart['last']['text'] : '',
					'after'  => $last['text'],
				);
				if ( $asked && $args['remember'] && ( empty( $cart['last']['signature'] ) || $moved ) ) {
					$carts[ $i ]['last'] = $last;
					$save                = true;
				}
			}
			if ( $save ) {
				update_option( self::OPTION, $carts, false );
			}
			return $out;
		}

		/**
		 * What a run is remembered by: its rates in words and their signature.
		 *
		 * @param array $result price().
		 * @return array signature, text, at
		 */
		private static function last_of( $result ) {
			$parts = array();
			foreach ( $result['rates'] as $rate ) {
				/* translators: 1: rate name, 2: price */
				$parts[] = sprintf( __( '%1$s %2$s', 'wp-easycart' ), $rate['label'], $rate['price'] );
			}
			$text = $parts ? implode( ' · ', $parts ) : ( '' !== $result['blocked'] ? $result['blocked'] : __( 'No rates', 'wp-easycart' ) );
			return array(
				'signature' => md5( $text ),
				'text'      => $text,
				'at'        => gmdate( 'Y-m-d H:i:s' ),
			);
		}

		/* ---- Words ---- */

		/**
		 * An amount in the store's money.
		 *
		 * @param float $amount Amount.
		 * @return string
		 */
		public static function money( $amount ) {
			if ( function_exists( 'wp_easycart_admin_money_text' ) ) {
				return wp_strip_all_tags( wp_easycart_admin_money_text( (float) $amount ) );
			}
			if ( isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) && method_exists( $GLOBALS['currency'], 'get_currency_display' ) ) {
				return wp_strip_all_tags( html_entity_decode( $GLOBALS['currency']->get_currency_display( (float) $amount ), ENT_QUOTES, 'UTF-8' ) );
			}
			return number_format_i18n( (float) $amount, 2 );
		}

		/**
		 * A weight with the store's unit.
		 *
		 * @param float $weight Weight.
		 * @return string
		 */
		public static function weight_text( $weight ) {
			$unit = ( class_exists( 'wp_easycart_packages' ) && method_exists( 'wp_easycart_packages', 'units' ) ) ? (string) wp_easycart_packages::units()['weight'] : 'lb';
			$text = rtrim( rtrim( number_format_i18n( (float) $weight, 3 ), '0' ), self::decimal_point() );
			return $text . ' ' . $unit;
		}

		/** The site's decimal point, for trimming a weight's zeros. */
		private static function decimal_point() {
			global $wp_locale;
			return ( isset( $wp_locale ) && is_object( $wp_locale ) && ! empty( $wp_locale->number_format['decimal_point'] ) ) ? $wp_locale->number_format['decimal_point'] : '.';
		}

		/**
		 * A list in words.
		 *
		 * @param array $items Words.
		 * @return string
		 */
		public static function join( $items ) {
			$items = array_values( array_filter( array_map( 'strval', (array) $items ), 'strlen' ) );
			if ( count( $items ) < 2 ) {
				return implode( '', $items );
			}
			$last = array_pop( $items );
			/* translators: 1: a list, 2: its last item */
			return sprintf( __( '%1$s and %2$s', 'wp-easycart' ), implode( __( ', ', 'wp-easycart' ), $items ), $last );
		}
	}

endif;
