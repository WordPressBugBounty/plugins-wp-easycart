<?php
/**
 * WP EasyCart Admin — Rates: places, the zone rule and who pays what ( 6.0.7, the shipping setup redesign's part 2, D5 and D6 ).
 *
 * The Rates page ( Settings › Shipping rates, declaration shipping-rates ) keeps its rate tables and adds: the zone rule ( a place with
 * prices of its own uses only those, or those and the prices for everywhere else, read by ec_shipping through
 * wp_easycart_shipping_test::zone_rule() ) with an example from the store's own rates; the places ( shipping zones ) edited where their
 * prices are, with the zone editor that was on Shipping settings; and who pays what for every place the store ships to, priced by
 * checkout's own rules ( wp_easycart_shipping_test ), with places that have no price and places priced that aren't shipped to.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_shipping_places' ) ) :

	/**
	 * Rates' places, zone rule and coverage.
	 */
	class wp_easycart_admin_shipping_places {

		/** The order the coverage table prices for each place. */
		const SAMPLE = array(
			'total'    => 40,
			'weight'   => 2,
			'quantity' => 1,
		);

		/**
		 * The store's table now, as wp_easycart_shipping_test names it: method | price | weight | quantity | percentage | live | ''.
		 *
		 * @return string
		 */
		public static function kind() {
			if ( ! class_exists( 'wp_easycart_shipping_test' ) ) {
				return '';
			}
			$state = wp_easycart_shipping_test::state();
			if ( ! $state['on'] ) {
				return '';
			}
			return ( 'live' === $state['method'] || isset( wp_easycart_shipping_test::MODES[ $state['method'] ] ) ) ? $state['method'] : '';
		}

		/**
		 * The store's rate rows of a table.
		 *
		 * @param string $kind kind().
		 * @return array
		 */
		public static function rows( $kind ) {
			$state = wp_easycart_shipping_test::state();
			$out   = array();
			foreach ( $state['rows'] as $row ) {
				if ( wp_easycart_shipping_test::kind_of( $row ) === $kind ) {
					$out[] = $row;
				}
			}
			return $out;
		}

		/**
		 * Every place: Everywhere else first, then each shipping zone, with what it covers and a sample address in it.
		 *
		 * @param string $kind kind().
		 * @return array list of array( zone_id, name, covers ( words ), shipped ( any of it is shipped to ), place ( a sample address ),
		 *               rows ( its rate rows of the table ) )
		 */
		public static function places( $kind ) {
			global $wpdb;
			$rows    = self::rows( $kind );
			$by      = array();
			foreach ( $rows as $row ) {
				$by[ (int) $row->zone_id ][] = $row;
			}
			$shipped = array_flip( (array) $wpdb->get_col( 'SELECT iso2_cnt FROM ec_country WHERE ship_to_active = 1 ORDER BY sort_order ASC, name_cnt ASC' ) );
			$zoned   = array();
			$out     = array();
			foreach ( (array) $wpdb->get_results( 'SELECT zone_id, zone_name FROM ec_zone ORDER BY zone_name ASC' ) as $zone ) {
				$locs  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT ec_zone_to_location.iso2_cnt, ec_zone_to_location.code_sta, ec_country.name_cnt, ( SELECT ec_state.name_sta FROM ec_state WHERE ec_state.idcnt_sta = ec_country.id_cnt AND ec_state.code_sta = ec_zone_to_location.code_sta LIMIT 1 ) AS name_sta FROM ec_zone_to_location LEFT JOIN ec_country ON ec_country.iso2_cnt = ec_zone_to_location.iso2_cnt WHERE ec_zone_to_location.zone_id = %d ORDER BY ec_country.name_cnt ASC', (int) $zone->zone_id ) );
				$words = array();
				$ship  = false;
				$place = null;
				foreach ( $locs as $loc ) {
					$name  = (string) ( $loc->name_cnt ? $loc->name_cnt : $loc->iso2_cnt );
					$state = ( '' !== (string) $loc->code_sta && '-1' !== (string) $loc->code_sta ) ? (string) $loc->code_sta : '';
					if ( '' === $state && ! empty( $by[ (int) $zone->zone_id ] ) ) {
						$zoned[ (string) $loc->iso2_cnt ] = true; /* a whole country priced on its own; a state leaves the rest of it to Everywhere else */
					}
					if ( count( $words ) < 4 ) {
						$words[] = '' !== $state ? ( ! empty( $loc->name_sta ) ? (string) $loc->name_sta : $state ) . ', ' . $name : $name;
					}
					if ( isset( $shipped[ (string) $loc->iso2_cnt ] ) ) {
						$ship = true;
						if ( null === $place ) {
							$place = array(
								'country' => (string) $loc->iso2_cnt,
								'state'   => $state,
							);
						}
					}
				}
				$covers = $words ? implode( ', ', $words ) : __( 'No countries or regions yet', 'wp-easycart' );
				if ( count( $locs ) > 4 ) {
					/* translators: 1: places, 2: number of others */
					$covers = sprintf( __( '%1$s and %2$s more', 'wp-easycart' ), $covers, number_format_i18n( count( $locs ) - 4 ) );
				}
				$out[] = array(
					'zone_id' => (int) $zone->zone_id,
					'name'    => wp_strip_all_tags( (string) $zone->zone_name ),
					'covers'  => $covers,
					'shipped' => $ship,
					'place'   => $place,
					'rows'    => isset( $by[ (int) $zone->zone_id ] ) ? $by[ (int) $zone->zone_id ] : array(),
				);
			}
			$open = null;
			$cc   = class_exists( 'wp_easycart_carriers' ) ? strtoupper( (string) wp_easycart_carriers::store_country() ) : '';
			if ( '' !== $cc && isset( $shipped[ $cc ] ) && ! isset( $zoned[ $cc ] ) ) {
				$open = $cc;
			} else {
				foreach ( array_keys( $shipped ) as $code ) {
					if ( ! isset( $zoned[ $code ] ) ) {
						$open = $code;
						break;
					}
				}
			}
			array_unshift(
				$out,
				array(
					'zone_id' => 0,
					'name'    => __( 'Everywhere else', 'wp-easycart' ),
					'covers'  => __( 'Every address you ship to that isn’t in a shipping zone below', 'wp-easycart' ),
					'shipped' => null !== $open,
					'place'   => null !== $open ? array( 'country' => $open, 'state' => '' ) : null,
					'rows'    => isset( $by[0] ) ? $by[0] : array(),
				)
			);
			return $out;
		}

		/**
		 * Countries the store ships to that no rate covers: in no zone with rates, while Everywhere else has none.
		 *
		 * @param array $places places().
		 * @return array code => name
		 */
		public static function unpriced( $places ) {
			global $wpdb;
			if ( $places && $places[0]['rows'] ) {
				return array();
			}
			$priced = array();
			foreach ( $places as $place ) {
				if ( $place['zone_id'] > 0 && $place['rows'] ) {
					foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT iso2_cnt FROM ec_zone_to_location WHERE zone_id = %d', $place['zone_id'] ) ) as $code ) {
						$priced[ (string) $code ] = true;
					}
				}
			}
			$out = array();
			foreach ( (array) $wpdb->get_results( 'SELECT iso2_cnt, name_cnt FROM ec_country WHERE ship_to_active = 1 ORDER BY sort_order ASC, name_cnt ASC' ) as $row ) {
				if ( ! isset( $priced[ (string) $row->iso2_cnt ] ) ) {
					$out[ (string) $row->iso2_cnt ] = (string) $row->name_cnt;
				}
			}
			return $out;
		}

		/**
		 * What checkout offers a place, in words ( the sample order for the store's own tables; the services for live rates ).
		 *
		 * @param array  $place places() entry.
		 * @param string $kind  kind().
		 * @param array  $all   places().
		 * @return string
		 */
		public static function pays( $place, $kind, $all ) {
			if ( null === $place['place'] ) {
				return '';
			}
			if ( 'live' === $kind ) {
				$rows = $place['rows'];
				if ( $place['zone_id'] > 0 && ( ! $rows || 'both' === wp_easycart_shipping_test::zone_rule() ) ) {
					$rows = array_merge( $rows, $all[0]['rows'] );
				}
				$names = array();
				foreach ( $rows as $row ) {
					$names[] = (string) $row->shipping_label;
				}
				return $names ? implode( ' · ', array_unique( $names ) ) : __( 'No live service', 'wp-easycart' );
			}
			$result = wp_easycart_shipping_test::price( self::SAMPLE, $place['place'] );
			if ( '' !== $result['blocked'] ) {
				return $result['blocked'];
			}
			$parts = array();
			foreach ( $result['rates'] as $rate ) {
				if ( 'free' === $rate['id'] ) {
					continue;
				}
				/* translators: 1: rate name, 2: price */
				$parts[] = sprintf( __( '%1$s %2$s', 'wp-easycart' ), $rate['label'], $rate['price'] );
			}
			return implode( ' · ', $parts );
		}

		/* ---- Rates page sections ---- */

		/**
		 * The zone rule's example ( html row under the choice ): a place the store prices on its own, and what a shopper there picks from
		 * under each rule.
		 *
		 * @param array $field Field.
		 * @param array $page  Page.
		 */
		public static function render_rule_example( $field, $page ) {
			$kind = self::kind();
			if ( '' === $kind ) {
				return;
			}
			$all     = self::places( $kind );
			$example = null;
			foreach ( $all as $place ) {
				if ( $place['zone_id'] > 0 && $place['rows'] && $place['shipped'] ) {
					$example = $place;
					break;
				}
			}
			echo '<div class="ecsh-note"><div class="ecsh-note-text">';
			if ( null === $example ) {
				echo '<b>' . esc_html__( 'No shipping zone has prices of its own yet', 'wp-easycart' ) . '</b><span>' . esc_html__( 'Every address pays your rates for everywhere else, so this choice changes nothing for now.', 'wp-easycart' ) . '</span>';
			} elseif ( ! $all[0]['rows'] ) {
				/* translators: %s: a shipping zone */
				echo '<b>' . esc_html( sprintf( __( 'A shopper in %s pays its own prices', 'wp-easycart' ), $example['name'] ) ) . '</b><span>' . esc_html__( 'You have no rates for everywhere else, so both choices charge the same.', 'wp-easycart' ) . '</span>';
			} else {
				/* translators: %s: a shipping zone */
				echo '<b>' . esc_html( sprintf( __( 'A shopper in %s now picks from', 'wp-easycart' ), $example['name'] ) ) . '</b><span>' . esc_html( self::pays( $example, $kind, $all ) ) . '</span>';
			}
			echo '</div></div>';
		}

		/**
		 * The places ( shipping zones ), edited where their prices are ( D6 ): the zone editor.
		 *
		 * @param array $page    Page.
		 * @param array $section Section.
		 */
		public static function render_places( $page, $section ) {
			if ( ! class_exists( 'wp_easycart_admin_shipping_settings_v2' ) ) {
				echo '<p>' . esc_html__( 'The shipping zones editor is not available on this install.', 'wp-easycart' ) . '</p>';
				return;
			}
			echo '<p class="ecsh-places-intro">' . esc_html__( 'A shipping zone can be whole countries, or states and provinces. Give a zone prices of its own by choosing it on a rate above.', 'wp-easycart' ) . '</p>';
			wp_easycart_admin_shipping_settings_v2::render_zones( $page, $section );
		}

		/** The places editor's script and styles ( the zone editor from Shipping settings ). */
		public static function enqueue_places() {
			if ( function_exists( 'ecv2_shipping_enqueue' ) ) {
				ecv2_shipping_enqueue( null );
				return;
			}
			if ( class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				wp_easycart_admin_settings_registry::page( 'shipping-settings' ); // loads the declaration that defines it
			}
			if ( function_exists( 'ecv2_shipping_enqueue' ) ) {
				ecv2_shipping_enqueue( null );
			}
		}

		/**
		 * Who pays what, for every place you ship ( D6 ): each place, what it covers and what checkout offers there, then the places you
		 * ship that no rate covers and the places priced you don't ship to.
		 *
		 * @param array $page    Page.
		 * @param array $section Section.
		 */
		public static function render_coverage( $page, $section ) {
			if ( ! class_exists( 'wp_easycart_shipping_test' ) ) {
				return;
			}
			$kind = self::kind();
			if ( '' === $kind ) {
				echo '<p class="ecsh-places-intro">' . esc_html__( 'Shipping is off or Fraktjakt prices each order, so these tables aren’t used.', 'wp-easycart' ) . '</p>';
				return;
			}
			$all      = self::places( $kind );
			$unpriced = self::unpriced( $all );
			if ( 'live' !== $kind ) {
				/* translators: 1: an order total, 2: a weight with its unit */
				echo '<p class="ecsh-places-intro">' . esc_html( sprintf( __( 'Priced for a %1$s order weighing %2$s. Test any cart to any address on Shipping.', 'wp-easycart' ), wp_easycart_shipping_test::money( self::SAMPLE['total'] ), wp_easycart_shipping_test::weight_text( self::SAMPLE['weight'] ) ) ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=shipping-settings#ecsp_test' ) ) . '">' . esc_html__( 'Open the test bench', 'wp-easycart' ) . '</a></p>';
			}
			echo '<div class="ecsh-cover-wrap"><table class="ecsh-cover"><thead><tr><th scope="col">' . esc_html__( 'Shipping zone', 'wp-easycart' ) . '</th><th scope="col">' . esc_html__( 'Covers', 'wp-easycart' ) . '</th><th scope="col">' . esc_html__( 'Checkout offers', 'wp-easycart' ) . '</th></tr></thead><tbody>';
			foreach ( $all as $place ) {
				if ( $place['zone_id'] > 0 && ! $place['rows'] ) {
					continue;
				}
				$mark = '';
				if ( ! $place['shipped'] ) {
					$mark = $place['zone_id'] > 0 ? __( 'Priced, but you don’t ship there', 'wp-easycart' ) : __( 'Every country you ship to is in a shipping zone below', 'wp-easycart' );
				}
				echo '<tr><th scope="row">' . esc_html( $place['name'] ) . ( $place['zone_id'] > 0 ? ' <span class="ecsh-cover-tag">' . esc_html__( 'Its own prices', 'wp-easycart' ) . '</span>' : '' ) . '</th><td>' . esc_html( $place['covers'] ) . '</td><td>' . esc_html( '' !== $mark ? $mark : self::pays( $place, $kind, $all ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
			if ( $unpriced && in_array( $kind, array( 'price', 'weight', 'quantity', 'percentage' ), true ) ) {
				/* A band table always offers one rate: with no band, it is 0 plus the handling fee. */
				$names = array_slice( array_values( $unpriced ), 0, 3 );
				/* translators: 1: number of countries, 2: some of them */
				echo '<div class="ecsr-notice is-warn">' . esc_html( sprintf( _n( '%1$s country you ship to has no band, so its shoppers pay nothing for shipping itself: %2$s.', '%1$s countries you ship to have no band, so their shoppers pay nothing for shipping itself, such as %2$s.', count( $unpriced ), 'wp-easycart' ), number_format_i18n( count( $unpriced ) ), wp_easycart_shipping_test::join( $names ) ) ) . ' ' . esc_html__( 'Add a band for everywhere else above.', 'wp-easycart' ) . '</div>';
			} elseif ( $unpriced ) {
				$names = array_slice( array_values( $unpriced ), 0, 3 );
				/* translators: 1: number of countries, 2: some of them */
				echo '<div class="ecsr-notice is-warn">' . esc_html( sprintf( _n( '%1$s country you ship to has no price, so checkout can’t offer shipping there: %2$s.', '%1$s countries you ship to have no price, so checkout can’t offer shipping there, such as %2$s.', count( $unpriced ), 'wp-easycart' ), number_format_i18n( count( $unpriced ) ), wp_easycart_shipping_test::join( $names ) ) ) . ' ' . esc_html__( 'Add a rate for everywhere else, or stop shipping there on Countries & Regions.', 'wp-easycart' ) . '</div>';
			} else {
				echo '<p class="ecsh-cover-ok">' . esc_html__( 'Every country you ship to has a price.', 'wp-easycart' ) . '</p>';
			}
		}

		/** A zone rule change: the stored live quotes are worked out again. */
		public static function rule_saved() {
			if ( function_exists( 'ecv2_shipping_flush_cache' ) ) {
				ecv2_shipping_flush_cache();
			}
		}
	}

endif;
