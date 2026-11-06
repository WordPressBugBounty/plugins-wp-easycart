<?php
/**
 * WP EasyCart Admin — Shipping › Rates ( 6.0.7, the shipping setup redesign's Rates board ).
 *
 * Drawn in place of the declared Rates page ( shipping-rates ) at its own address. One block per place you ship: Everywhere else, then
 * each place with prices of its own, edited where they are: flat rates as a table of shipping choices ( name, price, free over ), band
 * tables as bands ( from, pay ) with the checks that matter ( starts at nothing, every order has a band ), live rates as each carrier's
 * services, each a switch with the carrier's price or a fixed one and free over. Above them the zone rule, as a choice with what a
 * shopper in one of your places picks from under each rule; below them a place's drawer ( its name and the countries, states and
 * provinces it covers ) and the tables kept for other ways. Beside them who pays what, and a test cart priced for each place.
 *
 * Every write goes through wp_easycart_shipping_rates ( rows and places, each a Recent changes row with Undo ) or the settings engine
 * ( the zone rule ). The declared page itself, with the older rate editor, opens with &view=all.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_rates' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	/**
	 * Shipping › Rates.
	 */
	class wp_easycart_admin_setup_rates extends wp_easycart_admin_setup_area {

		/** The declared settings page this page is drawn in place of. */
		const PAGE = 'shipping-rates';

		/** Settings the page draws itself. */
		const DRAWN = array( 'ec_option_shipping_zone_rule', 'ecv2_shipping_rates_rule_example' );

		/** The test order priced for each place, when the store has no test cart. */
		const SAMPLE = array(
			'total'    => 40,
			'weight'   => 2,
			'quantity' => 1,
		);

		public function slug() {
			return 'rates';
		}

		public function title() {
			return __( 'Rates', 'wp-easycart' );
		}

		public function order() {
			return 21;
		}

		public function icon() {
			return 'list';
		}

		/** A part of Shipping: the overview and Store Status list Shipping only. */
		public function parent() {
			return 'shipping';
		}

		public function has_page() {
			return true;
		}

		public function page_slug() {
			return self::PAGE;
		}

		public function url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE );
		}

		public function nav_title() {
			return $this->title();
		}

		public function crumb() {
			return ( new wp_easycart_admin_setup_shipping() )->crumb();
		}

		public function draws_key( $key ) {
			return in_array( $key, self::DRAWN, true );
		}

		public function print_header_after() {
			echo wp_easycart_admin_setup_shipping::tabs_html( 'rates' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in tabs_html().
		}

		public function description() {
			return __( 'What each shipping choice costs in each of your shipping zones. Addresses outside your zones pay your Everywhere else prices.', 'wp-easycart' );
		}

		public function history_pages() {
			return array( self::PAGE );
		}

		/* ---- Reading ---- */

		/**
		 * The table in use: method | price | weight | quantity | percentage | live, '' when shipping is off or Fraktjakt prices orders.
		 *
		 * @return string
		 */
		public function kind() {
			return class_exists( 'wp_easycart_admin_shipping_places' ) ? wp_easycart_admin_shipping_places::kind() : '';
		}

		/**
		 * What a table is called.
		 *
		 * @param string $kind kind().
		 * @return string
		 */
		public static function table_name( $kind ) {
			$names = array(
				'method'     => __( 'Flat rates you name', 'wp-easycart' ),
				'price'      => __( 'Rates by order total', 'wp-easycart' ),
				'weight'     => __( 'Rates by weight', 'wp-easycart' ),
				'quantity'   => __( 'Rates by number of items', 'wp-easycart' ),
				'percentage' => __( 'A share of the order total', 'wp-easycart' ),
				'live'       => __( 'Live rates', 'wp-easycart' ),
			);
			return isset( $names[ $kind ] ) ? $names[ $kind ] : '';
		}

		/**
		 * The places of the table in use ( wp_easycart_admin_shipping_places::places() ).
		 *
		 * @return array
		 */
		public function places() {
			$kind = $this->kind();
			return ( '' === $kind || ! class_exists( 'wp_easycart_admin_shipping_places' ) ) ? array() : wp_easycart_admin_shipping_places::places( $kind );
		}

		/**
		 * The cart the page tests: the store's first test cart, else a sample order.
		 *
		 * @return array cart ( for wp_easycart_shipping_test::price() ), label, saved ( bool )
		 */
		public function test_cart() {
			$carts = class_exists( 'wp_easycart_shipping_test' ) ? wp_easycart_shipping_test::carts() : array();
			if ( $carts ) {
				$measure = wp_easycart_shipping_test::measure( $carts[0]['cart'] );
				return array(
					'cart'  => $carts[0]['cart'],
					'label' => ( '' !== $carts[0]['name'] ? $carts[0]['name'] . ' · ' : '' ) . $measure['label'],
					'saved' => true,
				);
			}
			$measure = wp_easycart_shipping_test::measure( self::SAMPLE );
			return array(
				'cart'  => self::SAMPLE,
				'label' => $measure['label'],
				'saved' => false,
			);
		}

		/**
		 * What checkout offers a place under one zone rule, for the sample order.
		 *
		 * @param array  $place A places() entry with a sample address.
		 * @param string $rule  only | both.
		 * @return array list ( the choices and prices, '' for none ), blocked ( why checkout offers nothing, '' )
		 */
		private function offers_under( $place, $rule ) {
			$force = function () use ( $rule ) {
				return $rule;
			};
			add_filter( 'wp_easycart_shipping_zone_rule', $force, 99 );
			$result = wp_easycart_shipping_test::price( self::SAMPLE, $place['place'] );
			remove_filter( 'wp_easycart_shipping_zone_rule', $force, 99 );
			if ( '' !== $result['blocked'] ) {
				return array(
					'list'    => '',
					'blocked' => $result['blocked'],
				);
			}
			$parts = array();
			foreach ( $result['rates'] as $rate ) {
				if ( 'free' !== $rate['id'] ) {
					/* translators: 1: a shipping choice, 2: its price */
					$parts[] = sprintf( __( '%1$s %2$s', 'wp-easycart' ), wp_strip_all_tags( $rate['label'] ), $rate['price'] );
				}
			}
			return array(
				'list'    => implode( ' · ', $parts ),
				'blocked' => $parts ? '' : __( 'Checkout has nothing to offer there.', 'wp-easycart' ),
			);
		}

		/* ---- Summary and Worth a look ---- */

		public function summary() {
			$state = class_exists( 'wp_easycart_shipping_test' ) ? wp_easycart_shipping_test::state() : array(
				'on'     => false,
				'method' => '',
			);
			$kind  = $this->kind();
			$out   = array(
				'status'   => 'ready',
				'sentence' => '',
				'lines'    => array(),
				'action'   => array(),
			);
			if ( ! $state['on'] ) {
				$out['status']   = 'off';
				$out['sentence'] = __( 'Shipping is off, so no rate is used.', 'wp-easycart' );
				return $out;
			}
			if ( '' === $kind ) {
				$out['status']   = 'own';
				$out['sentence'] = __( 'Fraktjakt prices each order, so these rate tables aren’t used.', 'wp-easycart' );
				return $out;
			}
			$places   = $this->places();
			$priced   = 0;
			$unpriced = wp_easycart_admin_shipping_places::unpriced( $places );
			foreach ( $places as $place ) {
				if ( $place['rows'] ) {
					++$priced;
				}
			}
			if ( 0 === $priced ) {
				$out['status'] = 'todo';
				/* translators: %s: how shoppers pay for shipping, such as Flat rates you name */
				$out['sentence'] = sprintf( __( 'Shoppers pay with %s, and nothing is priced yet.', 'wp-easycart' ), self::table_name( $kind ) );
				return $out;
			}
			/* 6.0.7 ( Matt: "Places" read as confusing ): Everywhere else and the shipping zones, counted apart. */
			$zones = $priced - ( $places[0]['rows'] ? 1 : 0 );
			if ( 0 === $zones ) {
				/* translators: %s: how shoppers pay for shipping, such as Flat rates you name */
				$out['sentence'] = sprintf( __( 'Shoppers pay with %s, priced for Everywhere else.', 'wp-easycart' ), self::table_name( $kind ) );
			} elseif ( $places[0]['rows'] ) {
				/* translators: 1: how shoppers pay for shipping, 2: number of shipping zones */
				$out['sentence'] = sprintf( _n( 'Shoppers pay with %1$s, priced for Everywhere else and %2$s shipping zone.', 'Shoppers pay with %1$s, priced for Everywhere else and %2$s shipping zones.', $zones, 'wp-easycart' ), self::table_name( $kind ), number_format_i18n( $zones ) );
			} else {
				/* translators: 1: how shoppers pay for shipping, 2: number of shipping zones */
				$out['sentence'] = sprintf( _n( 'Shoppers pay with %1$s, priced for %2$s shipping zone.', 'Shoppers pay with %1$s, priced for %2$s shipping zones.', $zones, 'wp-easycart' ), self::table_name( $kind ), number_format_i18n( $zones ) );
			}
			if ( $unpriced && ! in_array( $kind, array( 'price', 'weight', 'quantity', 'percentage' ), true ) ) {
				$out['status'] = 'attention';
				/* translators: 1: number of countries, 2: some of them */
				$out['lines'][] = sprintf( _n( '%1$s country you ship to has no price: %2$s.', '%1$s countries you ship to have no price, such as %2$s.', count( $unpriced ), 'wp-easycart' ), number_format_i18n( count( $unpriced ) ), $this->join( array_slice( array_values( $unpriced ), 0, 3 ) ) );
			} elseif ( $places[0]['rows'] ) {
				$out['lines'][] = __( 'Every country you ship to has a price.', 'wp-easycart' );
			}
			return $out;
		}

		public function worth() {
			$kind = $this->kind();
			if ( '' === $kind ) {
				return array();
			}
			$out    = array();
			$places = $this->places();
			if ( in_array( $kind, array( 'price', 'weight', 'quantity', 'percentage' ), true ) ) {
				foreach ( $places as $place ) {
					$low = null;
					foreach ( $place['rows'] as $row ) {
						$low = null === $low ? (float) $row->trigger_rate : min( $low, (float) $row->trigger_rate );
					}
					if ( null !== $low && $low > 0 ) {
						$out[] = array(
							'id'        => 'rates_band_gap_' . $place['zone_id'],
							'signature' => md5( $place['zone_id'] . ':' . $low ),
							'tone'      => 'warn',
							/* translators: %s: a shipping zone, or Everywhere else */
							'title'     => sprintf( __( 'Small orders to %s pay nothing for shipping', 'wp-easycart' ), $place['name'] ),
							/* translators: %s: where the first band starts */
							'text'      => sprintf( __( 'Its first band starts at %s, so orders below it get no band.', 'wp-easycart' ), $this->band_value( $kind, $low ) ),
							'fix_label' => __( 'Start a band at 0', 'wp-easycart' ),
							'fix_url'   => $this->url() . '#ecrt_place_' . (int) $place['zone_id'],
						);
					}
				}
			}
			foreach ( $places as $place ) {
				if ( $place['zone_id'] > 0 && $place['rows'] && ! $place['shipped'] ) {
					$out[] = array(
						'id'        => 'rates_not_shipped_' . $place['zone_id'],
						'signature' => md5( $place['zone_id'] . ':' . count( $place['rows'] ) ),
						'tone'      => 'info',
						/* translators: %s: a shipping zone, or Everywhere else */
						'title'     => sprintf( __( '%s has prices, but you don’t ship there', 'wp-easycart' ), $place['name'] ),
						'text'      => __( 'Shoppers can’t pick its countries at checkout, so its prices are never used.', 'wp-easycart' ),
						'fix_label' => __( 'Countries & Regions', 'wp-easycart' ),
						'fix_url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=country' ),
					);
				}
			}
			return $out;
		}

		/* ---- The page ---- */

		public function render_page() {
			$state = wp_easycart_shipping_test::state();
			$kind  = $this->kind();
			$this->print_way_line( $state, $kind );
			if ( '' === $kind ) {
				$this->print_unused( $kind );
				return;
			}
			$places = $this->places();
			$this->print_rule( $kind, $places );
			foreach ( $places as $place ) {
				if ( $place['zone_id'] > 0 && ! $place['rows'] ) {
					continue;
				}
				$this->print_place( $kind, $place );
			}
			?>
			<div class="ecrt-add">
				<button type="button" class="ecv2-btn" id="ecrt_add_place" data-ecrt-place="0"><?php esc_html_e( '+ Add a shipping zone', 'wp-easycart' ); ?></button>
			</div>
			<?php
			$this->print_place_drawer( $kind, $places );
			$this->print_unused( $kind );
		}

		/**
		 * "Shoppers pay with …", with the way's one-line note and a link to Shipping.
		 *
		 * @param array  $state wp_easycart_shipping_test::state().
		 * @param string $kind  kind().
		 */
		private function print_way_line( $state, $kind ) {
			$notes = array(
				'method'     => __( 'Each shipping zone lists the choices shoppers pick from.', 'wp-easycart' ),
				'price'      => __( 'Each shipping zone has bands by order total; an order pays the band it falls in.', 'wp-easycart' ),
				'weight'     => __( 'Each shipping zone has bands by weight; an order pays the band it falls in.', 'wp-easycart' ),
				'quantity'   => __( 'Each shipping zone has bands by number of items; an order pays the band it falls in.', 'wp-easycart' ),
				'percentage' => __( 'Each shipping zone has bands by order total, each a share of it.', 'wp-easycart' ),
				'live'       => __( 'Pick the services checkout offers in each shipping zone.', 'wp-easycart' ),
			);
			if ( ! $state['on'] ) {
				$name = __( 'no shipping', 'wp-easycart' );
				$note = __( 'Checkout doesn’t ask for an address, so these rates aren’t used.', 'wp-easycart' );
			} elseif ( '' === $kind ) {
				$name = 'Fraktjakt';
				$note = __( 'Fraktjakt prices each order, so these rates aren’t used.', 'wp-easycart' );
			} else {
				$name = self::table_name( $kind );
				$note = $notes[ $kind ];
			}
			?>
			<div class="ecrt-way" id="ecrt_way">
				<span><?php echo wp_kses( sprintf( /* translators: %s: how shoppers pay for shipping */ __( 'Shoppers pay with %s.', 'wp-easycart' ), '<b>' . esc_html( $name ) . '</b>' ), array( 'b' => array() ) ); ?> <span class="ecrt-way-note"><?php echo esc_html( $note ); ?></span></span>
				<a class="ecsu-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=shipping-settings' ) ); ?>"><?php esc_html_e( 'Change on Shipping', 'wp-easycart' ); ?></a>
			</div>
			<?php
		}

		/**
		 * The zone rule as a plain question with two answers ( 6.0.7 review, Matt: "What does this even mean?" ): which prices a shopper
		 * whose address is in one of the store's places sees. Each answer says when a store picks it and what a shopper in one of the
		 * store's own places sees under it, priced as checkout prices the sample order ( offers_under() ); with no place of its own, a
		 * neutral example and a plain "changes nothing yet".
		 *
		 * @param string $kind   kind().
		 * @param array  $places places().
		 */
		private function print_rule( $kind, $places ) {
			$rule    = wp_easycart_shipping_test::zone_rule();
			$type    = ( 'live' === $kind ) ? 'live' : ( 'method' === $kind ? 'flat' : 'bands' );
			$example = null;
			$priced  = 0;
			foreach ( $places as $place ) {
				if ( $place['zone_id'] > 0 && $place['rows'] ) {
					++$priced;
					if ( null === $example && $place['shipped'] && null !== $place['place'] ) {
						$example = $place;
					}
				}
			}
			$open    = ! empty( $places[0]['rows'] );
			$words   = array(
				'flat'  => array(
					'only' => __( 'Its prices replace your usual ones, such as dearer prices for another country.', 'wp-easycart' ),
					'both' => __( 'Its prices are extra choices beside your usual ones, such as local delivery.', 'wp-easycart' ),
				),
				'bands' => array(
					'only' => __( 'Its bands replace your usual ones, such as dearer bands for another country.', 'wp-easycart' ),
					'both' => __( 'Its bands and your Everywhere else bands are read as one list, and an order pays the highest band it reaches.', 'wp-easycart' ),
				),
				'live'  => array(
					'only' => __( 'Its services replace your usual ones, such as other services for another country.', 'wp-easycart' ),
					'both' => __( 'Its services are offered beside your Everywhere else services.', 'wp-easycart' ),
				),
			);
			$choices = array(
				'only' => __( 'Only that zone’s prices', 'wp-easycart' ),
				'both' => __( 'That zone’s prices and Everywhere else’s', 'wp-easycart' ),
			);
			$offers  = array();
			$where   = '';
			$for     = '';
			if ( null !== $example ) {
				$where = $this->place_words( $example['place'] );
				/* translators: 1: a shipping zone, such as Canada */
				$intro = sprintf( __( 'Some of your shipping zones, such as %1$s, have prices of their own. Choose what a shopper whose address is in one of them sees at checkout.', 'wp-easycart' ), $example['name'] );
				if ( 0 === strcasecmp( $where, $example['name'] ) ) {
					/* translators: 1: an order, such as a $40.00 order, 2: a shipping zone */
					$for = sprintf( __( 'For example, %1$s to your shipping zone %2$s:', 'wp-easycart' ), $this->order_words( $kind ), $example['name'] );
				} else {
					/* translators: 1: an order, such as a $40.00 order, 2: an address, such as Ontario, Canada, 3: a shipping zone */
					$for = sprintf( __( 'For example, %1$s to %2$s, which is in your shipping zone %3$s:', 'wp-easycart' ), $this->order_words( $kind ), $where, $example['name'] );
				}
				foreach ( array_keys( $choices ) as $value ) {
					$offers[ $value ] = ( 'live' === $type ) ? $this->live_offers( $example, $value, $places ) : $this->offers_under( $example, $value );
				}
			} elseif ( $priced > 0 ) {
				$intro = __( 'Your shipping zones with prices of their own only cover countries you don’t ship to yet, so this choice changes nothing for now.', 'wp-easycart' );
			} else {
				$intro = __( 'None of your shipping zones has prices of its own yet, so every shopper sees your prices for Everywhere else. This choice changes nothing until you add prices for a zone.', 'wp-easycart' );
			}
			$note = '';
			if ( null !== $example && ! $open ) {
				/* translators: %s: an address */
				$note = sprintf( __( 'You have no prices for Everywhere else, so both choices give a shopper in %s the same prices.', 'wp-easycart' ), $where );
			} elseif ( null !== $example && $offers['only'] === $offers['both'] ) {
				/* translators: %s: an address */
				$note = sprintf( __( 'Right now both choices give a shopper in %s the same prices.', 'wp-easycart' ), $where );
			}
			?>
			<section class="ecsu-card ecrt-rule" id="ecrt_rule" aria-labelledby="ecrt_rule_title" data-ecsu-key="ec_option_shipping_zone_rule">
				<div class="ecsu-card-head">
					<h2 id="ecrt_rule_title"><?php esc_html_e( 'Which prices does a shopper in one of your shipping zones see?', 'wp-easycart' ); ?></h2>
					<p id="ecrt_rule_intro"><?php echo esc_html( $intro ); ?></p>
				</div>
				<?php if ( null !== $example ) : ?>
					<p class="ecrt-rule-example" id="ecrt_rule_example"><?php echo esc_html( $for ); ?></p>
				<?php endif; ?>
				<div class="ecrt-rule-choices" role="radiogroup" aria-labelledby="ecrt_rule_title" aria-describedby="<?php echo esc_attr( null !== $example ? 'ecrt_rule_intro ecrt_rule_example' : 'ecrt_rule_intro' ); ?>">
					<?php foreach ( $choices as $value => $title ) : ?>
						<?php
						if ( null === $example ) {
							$offer = 'only' === $value
								? __( 'Say you give another country prices of its own: a shopper there sees only those.', 'wp-easycart' )
								: __( 'Say you give another country prices of its own: a shopper there sees those and your Everywhere else prices together.', 'wp-easycart' );
						} elseif ( '' !== $offers[ $value ]['blocked'] ) {
							$offer = $offers[ $value ]['blocked'];
						} elseif ( 'bands' === $type ) {
							/* translators: %s: what checkout charges there, such as Standard $8.00 */
							$offer = sprintf( __( 'They pay %s.', 'wp-easycart' ), $offers[ $value ]['list'] );
						} else {
							/* translators: %s: what checkout offers there, such as Standard $10.00 · Express $20.00 */
							$offer = sprintf( __( 'They pick from %s.', 'wp-easycart' ), $offers[ $value ]['list'] );
						}
						?>
						<button type="button" class="ecrt-rule-choice<?php echo $rule === $value ? ' is-on' : ''; ?>" role="radio" aria-checked="<?php echo $rule === $value ? 'true' : 'false'; ?>" data-ecsu-set="ec_option_shipping_zone_rule" data-ecsu-value="<?php echo esc_attr( $value ); ?>">
							<span class="ecrt-radio" aria-hidden="true"></span>
							<span class="ecrt-rule-text">
								<span class="ecrt-rule-head">
									<b><?php echo esc_html( $title ); ?></b>
									<?php if ( 'only' === $value ) : ?>
										<span class="ecrt-rule-tag"><?php esc_html_e( 'How most stores work', 'wp-easycart' ); ?></span>
									<?php endif; ?>
								</span>
								<span><?php echo esc_html( $words[ $type ][ $value ] ); ?></span>
								<span class="ecrt-rule-offer<?php echo null === $example ? ' is-generic' : ''; ?>"><?php echo esc_html( $offer ); ?></span>
							</span>
						</button>
					<?php endforeach; ?>
				</div>
				<?php if ( '' !== $note ) : ?>
					<p class="ecrt-rule-note" id="ecrt_rule_note"><?php echo esc_html( $note ); ?></p>
				<?php endif; ?>
			</section>
			<?php
		}

		/**
		 * An address in words for the zone rule's example: the region's name and the country ( Ontario, Canada ).
		 *
		 * @param array $place country, state.
		 * @return string
		 */
		private function place_words( $place ) {
			global $wpdb;
			$country = wp_easycart_shipping_test::country_name( (string) $place['country'] );
			if ( empty( $place['state'] ) ) {
				return $country;
			}
			$state = $wpdb->get_var( $wpdb->prepare( 'SELECT ec_state.name_sta FROM ec_state INNER JOIN ec_country ON ec_country.id_cnt = ec_state.idcnt_sta WHERE ec_country.iso2_cnt = %s AND ec_state.code_sta = %s LIMIT 1', (string) $place['country'], (string) $place['state'] ) );
			/* translators: 1: a state or province, 2: a country */
			return sprintf( __( '%1$s, %2$s', 'wp-easycart' ), $state ? wp_strip_all_tags( (string) $state ) : (string) $place['state'], $country );
		}

		/**
		 * The sample order in words, as the table in use reads it.
		 *
		 * @param string $kind kind().
		 * @return string
		 */
		private function order_words( $kind ) {
			if ( 'weight' === $kind ) {
				/* translators: %s: a weight with its unit */
				return sprintf( __( 'a %s order', 'wp-easycart' ), wp_easycart_shipping_test::weight_text( self::SAMPLE['weight'] ) );
			}
			if ( 'quantity' === $kind ) {
				return __( 'an order of one item', 'wp-easycart' );
			}
			if ( 'live' === $kind ) {
				return __( 'an order', 'wp-easycart' );
			}
			/* translators: %s: an order total */
			return sprintf( __( 'a %s order', 'wp-easycart' ), wp_easycart_shipping_test::money( self::SAMPLE['total'] ) );
		}

		/**
		 * The live services a place offers under one zone rule ( carriers price them at checkout, so no quote is asked for here ).
		 *
		 * @param array  $place  places() entry.
		 * @param string $rule   only | both.
		 * @param array  $places places().
		 * @return array as offers_under()
		 */
		private function live_offers( $place, $rule, $places ) {
			$rows = $place['rows'];
			if ( 'both' === $rule && ! empty( $places[0]['rows'] ) ) {
				$rows = array_merge( $rows, $places[0]['rows'] );
			}
			$names = array();
			foreach ( $rows as $row ) {
				$label = trim( wp_strip_all_tags( (string) $row->shipping_label ) );
				if ( '' !== $label ) {
					$names[ strtolower( $label ) ] = $label;
				}
			}
			return array(
				/* translators: %s: live services, such as UPS Ground · USPS Priority Mail */
				'list'    => $names ? sprintf( __( '%s, priced by the carrier', 'wp-easycart' ), implode( ' · ', $names ) ) : '',
				'blocked' => $names ? '' : __( 'Checkout has no live service to offer there.', 'wp-easycart' ),
			);
		}

		/**
		 * One place's block: its prices for the table in use.
		 *
		 * @param string $kind  kind().
		 * @param array  $place places() entry.
		 */
		private function print_place( $kind, $place ) {
			$id = (int) $place['zone_id'];
			?>
			<section class="ecsu-card ecrt-place" id="ecrt_place_<?php echo esc_attr( $id ); ?>" data-zone="<?php echo esc_attr( $id ); ?>" aria-labelledby="ecrt_place_<?php echo esc_attr( $id ); ?>_title">
				<div class="ecrt-place-head">
					<div class="ecsu-card-head">
						<h2 id="ecrt_place_<?php echo esc_attr( $id ); ?>_title"><?php echo esc_html( $place['name'] ); ?></h2>
						<p><?php echo esc_html( $place['covers'] ); ?><?php echo ( $id > 0 && ! $place['shipped'] ) ? ' · ' . esc_html__( 'You don’t ship there', 'wp-easycart' ) : ''; ?></p>
					</div>
					<?php if ( $id > 0 ) : ?>
						<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecrt-place="<?php echo esc_attr( $id ); ?>" data-name="<?php echo esc_attr( $place['name'] ); ?>" data-locations="<?php echo esc_attr( wp_json_encode( $this->zone_locations( $id ) ) ); ?>"><?php esc_html_e( 'Edit zone', 'wp-easycart' ); ?></button>
					<?php endif; ?>
				</div>
				<?php
				if ( 'method' === $kind ) {
					$this->print_flat( $place );
				} elseif ( 'live' === $kind ) {
					$this->print_live( $place );
				} else {
					$this->print_bands( $kind, $place );
				}
				?>
			</section>
			<?php
		}

		/**
		 * A place's locations as "CA" / "US-AK" codes.
		 *
		 * @param int $zone Zone id.
		 * @return array
		 */
		private function zone_locations( $zone ) {
			$out  = array();
			$data = wp_easycart_shipping_rates::zone( $zone );
			foreach ( $data ? $data['locations'] : array() as $loc ) {
				$out[] = '' !== $loc[1] ? $loc[0] . '-' . $loc[1] : $loc[0];
			}
			return $out;
		}

		/**
		 * Flat rates: shipping choice, price, free over, edited in place.
		 *
		 * @param array $place places() entry.
		 */
		private function print_flat( $place ) {
			$id = (int) $place['zone_id'];
			?>
			<div class="ecrt-table-wrap">
				<table class="ecrt-table">
					<thead><tr><th scope="col"><?php esc_html_e( 'Shipping choice', 'wp-easycart' ); ?></th><th scope="col"><?php esc_html_e( 'Price', 'wp-easycart' ); ?></th><th scope="col"><?php esc_html_e( 'Free over', 'wp-easycart' ); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'wp-easycart' ); ?></span></th></tr></thead>
					<tbody>
						<?php foreach ( $place['rows'] as $row ) : ?>
							<?php $rid = (int) $row->shippingrate_id; ?>
							<tr data-rate="<?php echo esc_attr( $rid ); ?>">
								<td><input type="text" class="ecv2-input ecrt-in" id="ecrt_label_<?php echo esc_attr( $rid ); ?>" value="<?php echo esc_attr( wp_strip_all_tags( (string) $row->shipping_label ) ); ?>" data-ecrt-set="label" aria-label="<?php esc_attr_e( 'Name of the shipping choice', 'wp-easycart' ); ?>" maxlength="200"></td>
								<td><?php echo $this->money_box( 'ecrt_price_' . $rid, (float) $row->shipping_rate, __( 'Price', 'wp-easycart' ), 'price' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in money_box(). ?></td>
								<td><?php echo $this->money_box( 'ecrt_free_' . $rid, (float) $row->free_shipping_at > 0 ? (float) $row->free_shipping_at : null, __( 'Free over', 'wp-easycart' ), 'free', __( 'Never free', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in money_box(). ?></td>
								<td class="ecrt-act"><?php $this->print_remove( $rid, wp_strip_all_tags( (string) $row->shipping_label ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						<tr class="ecrt-new" data-zone="<?php echo esc_attr( $id ); ?>" data-kind="method" hidden>
							<td><input type="text" class="ecv2-input" data-ecrt-new="label" aria-label="<?php esc_attr_e( 'Name of the new shipping choice', 'wp-easycart' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Standard', 'wp-easycart' ); ?>" maxlength="200"></td>
							<td><?php echo $this->money_box( 'ecrt_new_price_' . $id, null, __( 'Price of the new shipping choice', 'wp-easycart' ), '', '0.00', 'price' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in money_box(). ?></td>
							<td><?php echo $this->money_box( 'ecrt_new_free_' . $id, null, __( 'Free over, for the new shipping choice', 'wp-easycart' ), '', __( 'Never free', 'wp-easycart' ), 'free' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in money_box(). ?></td>
							<td class="ecrt-act"><button type="button" class="ecv2-btn ecv2-btn-primary ecv2-btn-sm" data-ecrt-add-save><?php esc_html_e( 'Add', 'wp-easycart' ); ?></button></td>
						</tr>
					</tbody>
				</table>
			</div>
			<?php if ( ! $place['rows'] ) : ?>
				<p class="ecrt-empty"><?php esc_html_e( 'No shipping choice yet, so checkout can’t offer shipping here.', 'wp-easycart' ); ?></p>
			<?php endif; ?>
			<button type="button" class="ecv2-btn ecv2-btn-sm ecrt-add-row" data-ecrt-add><?php esc_html_e( '+ Add a shipping choice', 'wp-easycart' ); ?></button>
			<?php
		}

		/**
		 * A band table: from, pay, with its checks.
		 *
		 * @param string $kind  price | weight | quantity | percentage.
		 * @param array  $place places() entry.
		 */
		private function print_bands( $kind, $place ) {
			$id   = (int) $place['zone_id'];
			$rows = $place['rows'];
			usort(
				$rows,
				function ( $a, $b ) {
					return ( (float) $a->trigger_rate < (float) $b->trigger_rate ) ? -1 : 1;
				}
			);
			$heads = array(
				'price'      => __( 'Orders totalling', 'wp-easycart' ),
				'weight'     => __( 'Orders weighing', 'wp-easycart' ),
				'quantity'   => __( 'Orders with', 'wp-easycart' ),
				'percentage' => __( 'Orders totalling', 'wp-easycart' ),
			);
			$pay   = 'percentage' === $kind ? __( 'Pay ( % of the order )', 'wp-easycart' ) : __( 'Pay', 'wp-easycart' );
			$low   = $rows ? (float) $rows[0]->trigger_rate : null;
			?>
			<div class="ecrt-table-wrap">
				<table class="ecrt-table ecrt-bands">
					<thead><tr><th scope="col"><?php echo esc_html( $heads[ $kind ] ); ?></th><th scope="col"><?php echo esc_html( $pay ); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'wp-easycart' ); ?></span></th></tr></thead>
					<tbody>
						<?php foreach ( $rows as $i => $row ) : ?>
							<?php
							$rid  = (int) $row->shippingrate_id;
							$next = isset( $rows[ $i + 1 ] ) ? (float) $rows[ $i + 1 ]->trigger_rate : null;
							/* translators: %s: where the next band starts */
							$to = null === $next ? __( 'and over', 'wp-easycart' ) : sprintf( __( 'up to %s', 'wp-easycart' ), $this->band_value( $kind, $next ) );
							?>
							<tr data-rate="<?php echo esc_attr( $rid ); ?>">
								<td><span class="ecrt-band"><span><?php esc_html_e( 'From', 'wp-easycart' ); ?></span><?php echo $this->band_box( $kind, 'ecrt_from_' . $rid, (float) $row->trigger_rate, __( 'Where this band starts', 'wp-easycart' ), 'from' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in band_box(). ?><span class="ecrt-band-to"><?php echo esc_html( $to ); ?></span></span></td>
								<td>
									<?php
									if ( 'percentage' === $kind ) {
										echo $this->number_box( 'ecrt_price_' . $rid, (float) $row->shipping_rate, __( 'Share of the order', 'wp-easycart' ), 'price', '%' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in number_box().
									} else {
										echo $this->money_box( 'ecrt_price_' . $rid, (float) $row->shipping_rate, __( 'Price', 'wp-easycart' ), 'price' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in money_box().
									}
									?>
								</td>
								<td class="ecrt-act"><?php $this->print_remove( $rid, sprintf( /* translators: %s: where a band starts */ __( 'the band from %s', 'wp-easycart' ), $this->band_value( $kind, (float) $row->trigger_rate ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						<tr class="ecrt-new" data-zone="<?php echo esc_attr( $id ); ?>" data-kind="<?php echo esc_attr( $kind ); ?>" hidden>
							<td><span class="ecrt-band"><span><?php esc_html_e( 'From', 'wp-easycart' ); ?></span><?php echo $this->band_box( $kind, 'ecrt_new_from_' . $id, null, __( 'Where the new band starts', 'wp-easycart' ), '', 'from' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in band_box(). ?></span></td>
							<td>
								<?php
								if ( 'percentage' === $kind ) {
									echo $this->number_box( 'ecrt_new_price_' . $id, null, __( 'Share of the order, for the new band', 'wp-easycart' ), '', '%', 'price' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in number_box().
								} else {
									echo $this->money_box( 'ecrt_new_price_' . $id, null, __( 'Price of the new band', 'wp-easycart' ), '', '0.00', 'price' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in money_box().
								}
								?>
							</td>
							<td class="ecrt-act"><button type="button" class="ecv2-btn ecv2-btn-primary ecv2-btn-sm" data-ecrt-add-save><?php esc_html_e( 'Add', 'wp-easycart' ); ?></button></td>
						</tr>
					</tbody>
				</table>
			</div>
			<div class="ecrt-checks">
				<?php if ( null === $low ) : ?>
					<span class="ecrt-check is-warn"><?php esc_html_e( 'No band yet: orders here pay nothing for shipping itself.', 'wp-easycart' ); ?></span>
				<?php elseif ( $low > 0 ) : ?>
					<?php /* translators: %s: where the first band starts */ ?>
					<span class="ecrt-check is-warn"><?php echo esc_html( sprintf( __( 'Orders below %s pay nothing for shipping itself. Start a band at 0.', 'wp-easycart' ), $this->band_value( $kind, $low ) ) ); ?></span>
				<?php else : ?>
					<?php /* translators: %s: nothing, in the table's unit, such as 0 lb */ ?>
					<span class="ecrt-check is-ok"><?php echo esc_html( sprintf( __( '✓ Starts at %s', 'wp-easycart' ), $this->band_value( $kind, 0 ) ) ); ?></span>
					<span class="ecrt-check is-ok"><?php echo esc_html( 'weight' === $kind ? __( '✓ Every weight has a price', 'wp-easycart' ) : ( 'quantity' === $kind ? __( '✓ Every number of items has a price', 'wp-easycart' ) : __( '✓ Every order total has a price', 'wp-easycart' ) ) ); ?></span>
				<?php endif; ?>
			</div>
			<button type="button" class="ecv2-btn ecv2-btn-sm ecrt-add-row" data-ecrt-add><?php esc_html_e( '+ Add a band', 'wp-easycart' ); ?></button>
			<?php
		}

		/**
		 * Live rates: each carrier's services at this place, each a switch, with the carrier's price or a fixed one and free over.
		 *
		 * @param array $place places() entry.
		 */
		private function print_live( $place ) {
			$catalog = wp_easycart_shipping_rates::live_catalog();
			$id      = (int) $place['zone_id'];
			$have    = array();
			foreach ( $place['rows'] as $row ) {
				foreach ( wp_easycart_shipping_rates::LIVE as $flag => $carrier ) {
					if ( ! empty( $row->{$flag} ) ) {
						$have[ $flag ][ (string) $row->shipping_code ] = $row;
					}
				}
			}
			$area   = new wp_easycart_admin_setup_shipping();
			$home   = array_keys( $area->carriers_for( $area->store_country() ) );
			$groups = array();
			foreach ( wp_easycart_shipping_rates::LIVE as $flag => $carrier ) {
				if ( in_array( $carrier, $home, true ) || isset( $have[ $flag ] ) ) {
					$groups[ $flag ] = $carrier;
				}
			}
			if ( ! $catalog ) {
				echo '<p class="ecrt-empty">' . esc_html__( 'Live rates come from WP EasyCart PRO, which isn’t active, so no service can be offered.', 'wp-easycart' ) . '</p>';
				return;
			}
			foreach ( $groups as $flag => $carrier ) :
				$ready = class_exists( 'ec_live_shipping' ) && method_exists( 'ec_live_shipping', 'carrier_is_set_up' ) && ec_live_shipping::carrier_is_set_up( $carrier );
				$name  = isset( wp_easycart_admin_setup_shipping::CARRIERS[ $carrier ] ) ? wp_easycart_admin_setup_shipping::CARRIERS[ $carrier ] : $carrier;
				$codes = isset( $catalog[ $flag ]['rates'] ) ? $catalog[ $flag ]['rates'] : array();
				foreach ( isset( $have[ $flag ] ) ? $have[ $flag ] : array() as $code => $row ) {
					if ( ! isset( $codes[ $code ] ) ) {
						$codes[ $code ] = wp_strip_all_tags( (string) $row->shipping_label );
					}
				}
				?>
				<div class="ecrt-carrier" data-flag="<?php echo esc_attr( $flag ); ?>">
					<div class="ecrt-carrier-head">
						<span class="ecsh-mark ecsh-mark-<?php echo esc_attr( $carrier ); ?>" aria-hidden="true"><?php echo esc_html( isset( wp_easycart_admin_setup_carriers::MARKS[ $carrier ] ) ? wp_easycart_admin_setup_carriers::MARKS[ $carrier ] : strtoupper( substr( $carrier, 0, 3 ) ) ); ?></span>
						<b><?php echo esc_html( $name ); ?></b>
						<span class="ecsu-chip <?php echo $ready ? 'is-ready' : 'is-attention'; ?>"><?php echo esc_html( $ready ? __( 'Connected', 'wp-easycart' ) : __( 'Not connected', 'wp-easycart' ) ); ?></span>
						<?php if ( ! $ready ) : ?>
							<?php /* translators: %s: a carrier */ ?>
							<a class="ecsu-link" href="<?php echo esc_url( wp_easycart_admin_setup_carriers::page_url() . '#ecsc_carrier_' . $carrier ); ?>"><?php echo esc_html( sprintf( __( 'Connect %s on Carriers & labels to offer it', 'wp-easycart' ), $name ) ); ?></a>
						<?php endif; ?>
					</div>
					<?php
					$on_codes  = array();
					$off_codes = array();
					foreach ( $codes as $code => $label ) {
						if ( isset( $have[ $flag ][ $code ] ) ) {
							$on_codes[ $code ] = $label;
						} else {
							$off_codes[ $code ] = $label;
						}
					}
					?>
					<?php if ( $on_codes ) : ?>
						<ul class="ecrt-services">
							<?php foreach ( $on_codes as $code => $label ) : ?>
								<?php $this->print_service( $flag, $code, $label, $have[ $flag ][ $code ], $id, $ready, $name ); ?>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<?php if ( $off_codes && $ready ) : ?>
						<details class="ecrt-more"<?php echo $on_codes ? '' : ' open'; ?>>
							<?php /* translators: 1: a carrier, 2: number of services */ ?>
							<summary><?php echo esc_html( sprintf( __( 'More %1$s services ( %2$s )', 'wp-easycart' ), $name, number_format_i18n( count( $off_codes ) ) ) ); ?></summary>
							<ul class="ecrt-services">
								<?php foreach ( $off_codes as $code => $label ) : ?>
									<?php $this->print_service( $flag, $code, $label, null, $id, $ready, $name ); ?>
								<?php endforeach; ?>
							</ul>
						</details>
					<?php endif; ?>
				</div>
				<?php
			endforeach;
		}

		/**
		 * One live service at a place: its switch, and while it is offered its price ( the carrier's or a fixed one ) and free over.
		 *
		 * @param string      $flag  LIVE flag.
		 * @param string      $code  Service code.
		 * @param string      $label Service name.
		 * @param object|null $row   Its rate row at this place, null when it isn't offered.
		 * @param int         $id    Zone id.
		 * @param bool        $ready The carrier is connected.
		 * @param string      $name  The carrier's name.
		 */
		private function print_service( $flag, $code, $label, $row, $id, $ready, $name ) {
			?>
							<?php
							$on   = null !== $row;
							$sid  = 'ecrt_svc_' . $id . '_' . substr( md5( $flag . '|' . $code ), 0, 8 );
							$lock = ! $on && ! $ready;
							?>
							<li class="ecrt-service<?php echo $on ? ' is-on' : ''; ?><?php echo $lock ? ' is-locked' : ''; ?>"<?php echo $on ? ' data-rate="' . esc_attr( (int) $row->shippingrate_id ) . '"' : ''; ?>>
								<label class="ecst-toggle<?php echo $on ? ' is-on' : ''; ?><?php echo $lock ? ' is-disabled' : ''; ?>"><input type="checkbox" role="switch" id="<?php echo esc_attr( $sid ); ?>" data-ecrt-svc data-flag="<?php echo esc_attr( $flag ); ?>" data-code="<?php echo esc_attr( $code ); ?>" data-zone="<?php echo esc_attr( $id ); ?>"<?php checked( $on ); ?><?php disabled( $lock ); ?>><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>
								<?php /* translators: %s: a carrier service */ ?>
								<label class="ecrt-service-name" for="<?php echo esc_attr( $sid ); ?>"><b><?php echo esc_html( $label ); ?></b><span class="screen-reader-text"> <?php echo esc_html( sprintf( __( 'Offer %s', 'wp-easycart' ), $label ) ); ?></span></label>
								<?php if ( $on ) : ?>
									<?php $fixed = null !== $row->shipping_override_rate && '' !== (string) $row->shipping_override_rate; ?>
									<span class="ecrt-service-price">
										<span class="ecrt-seg" role="group" aria-label="<?php esc_attr_e( 'Price', 'wp-easycart' ); ?>">
											<?php /* translators: %s: a carrier */ ?>
											<button type="button" aria-pressed="<?php echo $fixed ? 'false' : 'true'; ?>" data-ecrt-fixed="0"><?php echo esc_html( sprintf( __( '%s’s price', 'wp-easycart' ), $name ) ); ?></button>
											<button type="button" aria-pressed="<?php echo $fixed ? 'true' : 'false'; ?>" data-ecrt-fixed="1"><?php esc_html_e( 'Fixed price', 'wp-easycart' ); ?></button>
										</span>
										<span class="ecrt-fixed"<?php echo $fixed ? '' : ' hidden'; ?>><?php echo $this->money_box( 'ecrt_fixed_' . (int) $row->shippingrate_id, $fixed ? (float) $row->shipping_override_rate : null, __( 'Fixed price', 'wp-easycart' ), 'fixed', '0.00' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in money_box(). ?></span>
										<?php echo $this->money_box( 'ecrt_free_' . (int) $row->shippingrate_id, (float) $row->free_shipping_at > 0 ? (float) $row->free_shipping_at : null, __( 'Free over', 'wp-easycart' ), 'free', __( 'Never free', 'wp-easycart' ), '', __( 'Free over', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in money_box(). ?>
									</span>
								<?php endif; ?>
							</li>
			<?php
		}

		/**
		 * A row's ⋯ menu with Remove ( asked in place: a second press removes it ).
		 *
		 * @param int    $id   Row id.
		 * @param string $name What it is.
		 */
		private function print_remove( $id, $name ) {
			/* translators: %s: a shipping choice or band */
			echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecrt-remove" data-ecrt-remove="' . esc_attr( $id ) . '" aria-label="' . esc_attr( sprintf( __( 'Remove %s', 'wp-easycart' ), $name ) ) . '">' . esc_html__( 'Remove', 'wp-easycart' ) . '</button>';
		}

		/**
		 * A money box ( the store's symbol on its side ).
		 *
		 * @param string     $id          Element id.
		 * @param float|null $amount      Amount, or null for empty.
		 * @param string     $label       Accessible name.
		 * @param string     $set         data-ecrt-set field ( '' for none ).
		 * @param string     $placeholder Placeholder.
		 * @param string     $new         data-ecrt-new field ( '' for none ).
		 * @param string     $before      A word before the box.
		 * @return string
		 */
		private function money_box( $id, $amount, $label, $set, $placeholder = '', $new = '', $before = '' ) {
			$f     = self::money_format();
			$value = null === $amount ? '' : number_format( (float) $amount, (int) $f['decimals'], (string) $f['dec'], '' );
			$sym   = '<span class="ecsu-money-sym" aria-hidden="true">' . esc_html( (string) $f['symbol'] ) . '</span>';
			$html  = '<span class="ecsu-money ecrt-money' . ( $f['before'] ? '' : ' is-after' ) . '">' . ( '' !== $before ? '<span class="ecrt-money-word">' . esc_html( $before ) . '</span>' : '' ) . ( $f['before'] ? $sym : '' );
			$html .= '<input type="text" inputmode="decimal" autocomplete="off" class="ecsu-in ecsu-money-in ecrt-in" id="' . esc_attr( $id ) . '" value="' . esc_attr( $value ) . '" aria-label="' . esc_attr( $label ) . '"' . ( '' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '' ) . ( '' !== $set ? ' data-ecrt-set="' . esc_attr( $set ) . '"' : '' ) . ( '' !== $new ? ' data-ecrt-new="' . esc_attr( $new ) . '"' : '' ) . '>';
			return $html . ( $f['before'] ? '' : $sym ) . '</span>';
		}

		/**
		 * A number box with a unit after it ( % ).
		 *
		 * @param string     $id     Element id.
		 * @param float|null $value  Value.
		 * @param string     $label  Accessible name.
		 * @param string     $set    data-ecrt-set field.
		 * @param string     $unit   Unit.
		 * @param string     $new    data-ecrt-new field.
		 * @return string
		 */
		private function number_box( $id, $value, $label, $set, $unit, $new = '' ) {
			$shown = null === $value ? '' : rtrim( rtrim( number_format( (float) $value, 3, '.', '' ), '0' ), '.' );
			return '<span class="ecsu-money ecrt-money is-after"><input type="text" inputmode="decimal" autocomplete="off" class="ecsu-in ecsu-money-in ecrt-in" id="' . esc_attr( $id ) . '" value="' . esc_attr( $shown ) . '" aria-label="' . esc_attr( $label ) . '"' . ( '' !== $set ? ' data-ecrt-set="' . esc_attr( $set ) . '"' : '' ) . ( '' !== $new ? ' data-ecrt-new="' . esc_attr( $new ) . '"' : '' ) . ' placeholder="0"><span class="ecsu-money-sym" aria-hidden="true">' . esc_html( $unit ) . '</span></span>';
		}

		/**
		 * A band's start box, in the table's unit.
		 *
		 * @param string     $kind  Table.
		 * @param string     $id    Element id.
		 * @param float|null $value Value.
		 * @param string     $label Accessible name.
		 * @param string     $set   data-ecrt-set field.
		 * @param string     $new   data-ecrt-new field.
		 * @return string
		 */
		private function band_box( $kind, $id, $value, $label, $set, $new = '' ) {
			if ( in_array( $kind, array( 'price', 'percentage' ), true ) ) {
				return $this->money_box( $id, $value, $label, $set, '0.00', $new );
			}
			$unit = 'weight' === $kind ? $this->weight_unit() : __( 'items', 'wp-easycart' );
			return $this->number_box( $id, $value, $label, $set, $unit, $new );
		}

		/**
		 * A band's start, in words.
		 *
		 * @param string $kind  Table.
		 * @param float  $value Value.
		 * @return string
		 */
		private function band_value( $kind, $value ) {
			if ( 'weight' === $kind ) {
				return wp_easycart_shipping_test::weight_text( $value );
			}
			if ( 'quantity' === $kind ) {
				/* translators: %s: a number of items */
				return sprintf( _n( '%s item', '%s items', (int) $value, 'wp-easycart' ), number_format_i18n( (float) $value ) );
			}
			return wp_easycart_shipping_test::money( (float) $value );
		}

		/** The weight unit as products are entered ( lb, kg, oz, g ). */
		private function weight_unit() {
			return ( new wp_easycart_admin_setup_shipping() )->weight_unit();
		}

		/**
		 * The place drawer: a place's name, the countries, states and provinces it covers, and for a new place its first price.
		 *
		 * @param string $kind   kind().
		 * @param array  $places places().
		 */
		private function print_place_drawer( $kind, $places ) {
			$unpriced = array();
			foreach ( $places as $place ) {
				if ( $place['zone_id'] > 0 && ! $place['rows'] ) {
					$unpriced[ (int) $place['zone_id'] ] = $place['name'];
				}
			}
			?>
			<dialog class="ecsu-dialog ecco-drawer ecrt-drawer" id="ecrt_place_drawer" aria-labelledby="ecrt_place_drawer_title">
				<div class="ecsu-dialog-head"><h2 id="ecrt_place_drawer_title" data-new="<?php esc_attr_e( 'Add a shipping zone', 'wp-easycart' ); ?>" data-edit="<?php esc_attr_e( 'Edit a shipping zone', 'wp-easycart' ); ?>"><?php esc_html_e( 'Add a shipping zone', 'wp-easycart' ); ?></h2><button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>">×</button></div>
				<form class="ecsu-dialog-body ecrt-place-form" id="ecrt_place_form" novalidate>
					<p class="ecsu-dialog-intro"><?php esc_html_e( 'A shipping zone can be whole countries, or states and provinces. Addresses in it pay its prices.', 'wp-easycart' ); ?></p>
					<input type="hidden" id="ecrt_place_id" value="0">
					<?php if ( $unpriced ) : ?>
						<label class="ecrt-field ecrt-only-new" for="ecrt_place_pick"><span><?php esc_html_e( 'Shipping zone', 'wp-easycart' ); ?></span>
							<select class="ecv2-input" id="ecrt_place_pick">
								<option value="0"><?php esc_html_e( 'A new shipping zone', 'wp-easycart' ); ?></option>
								<?php foreach ( $unpriced as $zid => $name ) : ?>
									<option value="<?php echo esc_attr( $zid ); ?>" data-locations="<?php echo esc_attr( wp_json_encode( $this->zone_locations( $zid ) ) ); ?>"><?php echo esc_html( $name ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
					<?php endif; ?>
					<label class="ecrt-field" for="ecrt_place_name"><span><?php esc_html_e( 'Name', 'wp-easycart' ); ?></span><input type="text" class="ecv2-input" id="ecrt_place_name" maxlength="100" placeholder="<?php esc_attr_e( 'e.g. Canada', 'wp-easycart' ); ?>"><small><?php esc_html_e( 'Only you see it.', 'wp-easycart' ); ?></small></label>
					<div class="ecrt-field">
						<span id="ecrt_loc_label"><?php esc_html_e( 'Countries, states and provinces', 'wp-easycart' ); ?></span>
						<div class="ecrt-locs" id="ecrt_locs" aria-labelledby="ecrt_loc_label">
							<span class="ecrt-loc-chips" id="ecrt_loc_chips"></span>
							<span class="ecrt-loc-find">
								<input type="text" class="ecv2-input" id="ecrt_loc_q" role="combobox" aria-expanded="false" aria-controls="ecrt_loc_list" aria-autocomplete="list" autocomplete="off" placeholder="<?php esc_attr_e( 'Find a country or region', 'wp-easycart' ); ?>" aria-label="<?php esc_attr_e( 'Find a country or region', 'wp-easycart' ); ?>">
								<ul class="ecrt-loc-list" id="ecrt_loc_list" role="listbox" hidden></ul>
							</span>
						</div>
						<small class="ecrt-loc-note" id="ecrt_loc_note" hidden></small>
					</div>
					<?php if ( 'live' !== $kind ) : ?>
						<div class="ecrt-two ecrt-only-new" id="ecrt_place_first">
							<label class="ecrt-field" for="ecrt_place_first_label"<?php echo 'method' === $kind ? '' : ' hidden'; ?>><span><?php esc_html_e( 'First shipping choice', 'wp-easycart' ); ?></span><input type="text" class="ecv2-input" id="ecrt_place_first_label" maxlength="200" placeholder="<?php esc_attr_e( 'e.g. Standard', 'wp-easycart' ); ?>"></label>
							<label class="ecrt-field" for="ecrt_place_first_price"><span><?php echo esc_html( 'method' === $kind ? __( 'Price', 'wp-easycart' ) : ( 'percentage' === $kind ? __( 'Share of the order from 0 ( % )', 'wp-easycart' ) : __( 'Price from 0', 'wp-easycart' ) ) ); ?></span><input type="text" inputmode="decimal" class="ecv2-input" id="ecrt_place_first_price" placeholder="0.00"></label>
						</div>
					<?php else : ?>
						<p class="ecrt-only-new ecsu-note"><?php esc_html_e( 'Then switch on the services checkout offers there.', 'wp-easycart' ); ?></p>
					<?php endif; ?>
					<p class="ecrt-error" id="ecrt_place_error" role="alert" hidden></p>
					<div class="ecsu-dialog-foot">
						<button type="button" class="ecv2-btn ecrt-place-delete ecrt-only-edit" id="ecrt_place_delete" data-ask="<?php esc_attr_e( 'Delete the shipping zone and its prices?', 'wp-easycart' ); ?>"><?php esc_html_e( 'Delete this shipping zone', 'wp-easycart' ); ?></button>
						<span class="ecst-grow"></span>
						<button type="button" class="ecv2-btn" data-ecsu-dialog-close><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button>
						<button type="submit" class="ecv2-btn ecv2-btn-primary" id="ecrt_place_save"><?php esc_html_e( 'Save', 'wp-easycart' ); ?></button>
					</div>
				</form>
				<script type="application/json" id="ecrt_regions"><?php echo wp_json_encode( $this->regions() ); ?></script>
			</dialog>
			<?php
		}

		/**
		 * Every country with its regions, and whether the store ships there, for the place drawer's search.
		 *
		 * @return array list of array( c ( code ), n ( name ), s ( ships ), r ( list of array( code, name ) ) )
		 */
		private function regions() {
			global $wpdb;
			$states = array();
			foreach ( (array) $wpdb->get_results( 'SELECT ec_country.iso2_cnt, ec_state.code_sta, ec_state.name_sta FROM ec_state LEFT JOIN ec_country ON ec_country.id_cnt = ec_state.idcnt_sta ORDER BY ec_state.sort_order ASC, ec_state.name_sta ASC' ) as $row ) {
				if ( '' !== (string) $row->iso2_cnt && '' !== (string) $row->code_sta ) {
					$states[ (string) $row->iso2_cnt ][] = array( (string) $row->code_sta, (string) $row->name_sta );
				}
			}
			$out = array();
			foreach ( (array) $wpdb->get_results( 'SELECT iso2_cnt, name_cnt, ship_to_active FROM ec_country ORDER BY sort_order ASC, name_cnt ASC' ) as $row ) {
				$out[] = array(
					'c' => (string) $row->iso2_cnt,
					'n' => (string) $row->name_cnt,
					's' => (int) $row->ship_to_active,
					'r' => isset( $states[ (string) $row->iso2_cnt ] ) ? $states[ (string) $row->iso2_cnt ] : array(),
				);
			}
			return $out;
		}

		/**
		 * Tables kept for other ways, with how many rows each holds: Show ( the older editor ) and Delete.
		 *
		 * @param string $kind kind().
		 */
		private function print_unused( $kind ) {
			$state  = wp_easycart_shipping_test::state();
			$counts = array();
			foreach ( $state['rows'] as $row ) {
				$of = wp_easycart_shipping_test::kind_of( $row );
				if ( '' !== $of && $of !== $kind ) {
					$counts[ $of ] = isset( $counts[ $of ] ) ? $counts[ $of ] + 1 : 1;
				}
			}
			if ( ! $counts ) {
				return;
			}
			$sections = array(
				'method'     => 'flat',
				'price'      => 'price',
				'weight'     => 'weight',
				'quantity'   => 'quantity',
				'percentage' => 'percentage',
				'live'       => 'live',
			);
			?>
			<details class="ecsu-card ecrt-unused" id="ecrt_unused">
				<summary><?php esc_html_e( 'Saved for other ways, not used now', 'wp-easycart' ); ?> <span class="ecsu-chip is-off"><?php echo esc_html( number_format_i18n( array_sum( $counts ) ) ); ?></span></summary>
				<p class="ecsu-note"><?php esc_html_e( 'Kept so nothing is lost when you switch. Checkout reads only the way in use.', 'wp-easycart' ); ?></p>
				<ul class="ecrt-unused-list">
					<?php foreach ( $counts as $of => $count ) : ?>
						<li>
							<?php /* translators: %s: number of rates */ ?>
							<span><b><?php echo esc_html( self::table_name( $of ) ); ?></b> <span>· <?php echo esc_html( sprintf( _n( '%s rate', '%s rates', $count, 'wp-easycart' ), number_format_i18n( $count ) ) ); ?></span></span>
							<span class="ecrt-unused-act">
								<a class="ecv2-btn ecv2-btn-sm" href="<?php echo esc_url( $this->url() . '&view=all#ecst-sec-' . $sections[ $of ] ); ?>"><?php esc_html_e( 'Show', 'wp-easycart' ); ?></a>
								<button type="button" class="ecv2-btn ecv2-btn-sm ecrt-remove" data-ecrt-clear="<?php echo esc_attr( $of ); ?>"><?php esc_html_e( 'Delete', 'wp-easycart' ); ?></button>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			</details>
			<?php
		}

		/* ---- Beside the page: who pays what, and a test cart ---- */

		public function render_preview() {
			$kind = $this->kind();
			if ( '' === $kind ) {
				return;
			}
			$places   = $this->places();
			$unpriced = wp_easycart_admin_shipping_places::unpriced( $places );
			?>
			<section class="ecrt-who" aria-labelledby="ecrt_who_title">
				<h2 id="ecrt_who_title"><?php esc_html_e( 'Who pays what', 'wp-easycart' ); ?></h2>
				<p><?php esc_html_e( 'Each shipping zone, and the choices checkout offers there.', 'wp-easycart' ); ?></p>
				<ul class="ecrt-who-list">
					<?php foreach ( $places as $place ) : ?>
						<?php
						if ( $place['zone_id'] > 0 && ! $place['rows'] ) {
							continue;
						}
						if ( ! $place['shipped'] ) {
							$mark = $place['zone_id'] > 0 ? __( 'Not shipped to', 'wp-easycart' ) : __( 'Covered by your zones', 'wp-easycart' );
							$pays = $place['zone_id'] > 0 ? __( 'Priced, but you don’t ship there.', 'wp-easycart' ) : __( 'Every country you ship to is in one of your shipping zones.', 'wp-easycart' );
						} else {
							$mark = $place['zone_id'] > 0 ? __( 'Its own prices', 'wp-easycart' ) : '';
							$pays = wp_easycart_admin_shipping_places::pays( $place, $kind, $places );
						}
						?>
						<li><span class="ecrt-who-head"><b><?php echo esc_html( $place['name'] ); ?></b><?php echo '' !== $mark ? '<span class="ecrt-who-mark">' . esc_html( $mark ) . '</span>' : ''; ?></span><span><?php echo esc_html( $pays ); ?></span></li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $unpriced ) : ?>
					<?php /* translators: 1: number of countries, 2: some of them */ ?>
					<p class="ecrt-who-warn"><?php echo esc_html( sprintf( _n( '%1$s country you ship to has no price: %2$s.', '%1$s countries you ship to have no price, such as %2$s.', count( $unpriced ), 'wp-easycart' ), number_format_i18n( count( $unpriced ) ), $this->join( array_slice( array_values( $unpriced ), 0, 3 ) ) ) ); ?></p>
				<?php endif; ?>
			</section>
			<?php
			$this->print_test( $kind, $places );
		}

		/**
		 * A test cart priced for each place, the way checkout prices it ( live rates are quoted only on Shipping's test bench: a quote can
		 * cost money ).
		 *
		 * @param string $kind   kind().
		 * @param array  $places places().
		 */
		private function print_test( $kind, $places ) {
			$cart  = $this->test_cart();
			$dests = array();
			foreach ( $places as $place ) {
				if ( null !== $place['place'] && ( 0 === (int) $place['zone_id'] || $place['rows'] ) ) {
					$dests[] = $place;
				}
			}
			?>
			<section class="ecrt-test" aria-labelledby="ecrt_test_title">
				<h2 id="ecrt_test_title"><?php esc_html_e( 'Test a cart', 'wp-easycart' ); ?></h2>
				<p><?php echo esc_html( $cart['label'] ); ?></p>
				<?php if ( 'live' === $kind ) : ?>
					<p class="ecsu-note"><?php esc_html_e( 'Live rates are asked for each cart, and a quote can cost money, so they are tested on Shipping.', 'wp-easycart' ); ?></p>
				<?php elseif ( $dests ) : ?>
					<div class="ecrt-dests" role="group" aria-label="<?php esc_attr_e( 'Ship to', 'wp-easycart' ); ?>">
						<?php foreach ( $dests as $i => $place ) : ?>
							<button type="button" class="ecrt-dest" aria-pressed="<?php echo 0 === $i ? 'true' : 'false'; ?>" data-ecrt-dest="<?php echo esc_attr( (int) $place['zone_id'] ); ?>"><?php echo esc_html( wp_easycart_shipping_test::place_label( $place['place'] ) ); ?></button>
						<?php endforeach; ?>
					</div>
					<div class="ecrt-test-out" aria-live="polite">
						<?php foreach ( $dests as $i => $place ) : ?>
							<?php $result = wp_easycart_shipping_test::price( $cart['cart'], $place['place'] ); ?>
							<div class="ecrt-test-result" data-ecrt-result="<?php echo esc_attr( (int) $place['zone_id'] ); ?>"<?php echo 0 === $i ? '' : ' hidden'; ?>>
								<?php if ( '' !== $result['blocked'] ) : ?>
									<p class="ecrt-who-warn"><?php echo esc_html( $result['blocked'] ); ?></p>
								<?php elseif ( ! $result['rates'] ) : ?>
									<p class="ecrt-who-warn"><?php esc_html_e( 'Checkout offers nothing here.', 'wp-easycart' ); ?></p>
								<?php else : ?>
									<?php foreach ( $result['rates'] as $rate ) : ?>
										<div class="ecrt-test-rate"><span class="ecrt-test-top"><b><?php echo esc_html( wp_strip_all_tags( $rate['label'] ) ); ?></b><b><?php echo esc_html( $rate['price'] ); ?></b></span><span><?php echo esc_html( $rate['how'] ); ?></span></div>
									<?php endforeach; ?>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<a class="ecsu-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=shipping-settings' ) . '#ecsp_test' ); ?>"><?php echo esc_html( $cart['saved'] ? __( 'Your test carts and more on Shipping', 'wp-easycart' ) : __( 'Test your own carts on Shipping', 'wp-easycart' ) ); ?></a>
			</section>
			<?php
		}

		/* ---- Fine-tune, All settings, assets ---- */

		public function fine_tune() {
			return array(
				'page'  => '',
				'keys'  => array(),
				'empty' => '',
			);
		}

		public function all_settings() {
			return array(
				array(
					'label' => __( 'Every rate table', 'wp-easycart' ),
					'url'   => $this->url() . '&view=all',
					'desc'  => __( 'All five rate tables and live services, as before, with the older editor.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Countries & Regions', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=country' ),
					'desc'  => __( 'Where you ship, and the regions shoppers can pick.', 'wp-easycart' ),
				),
			);
		}

		public function enqueue() {
			$base = plugins_url( '/admin/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $base . 'css/setup-products-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_shipping_v2_css', $base . 'css/setup-shipping-v2.css', array( 'wp_easycart_admin_setup_products_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_rates_v2_js', $base . 'js/setup-rates-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			$f = self::money_format();
			wp_localize_script(
				'wp_easycart_admin_setup_rates_v2_js',
				'ecrt_vars',
				array(
					'i18n' => array(
						'saved'      => __( 'Saved.', 'wp-easycart' ),
						'removed'    => __( 'Removed. Undo is in Recent changes.', 'wp-easycart' ),
						'sure'       => __( 'Press again to remove', 'wp-easycart' ),
						'remove'     => __( 'Remove', 'wp-easycart' ),
						/* translators: %s: a country, state or province */
						'remove_loc' => __( 'Remove %s', 'wp-easycart' ),
						'none'       => __( 'Nothing matches.', 'wp-easycart' ),
						'all_of'     => __( 'all of it', 'wp-easycart' ),
						/* translators: %s: countries */
						'not_ship'   => __( 'You don’t ship to %s yet. Turn it on in Countries & Regions, or its shoppers can’t pick it.', 'wp-easycart' ),
						'need_name'  => __( 'Give the shipping zone a name.', 'wp-easycart' ),
						'need_loc'   => __( 'Add at least one country, state or province.', 'wp-easycart' ),
						'bad'        => __( 'Enter an amount, such as 8.00.', 'wp-easycart' ),
					),
					'dec'  => (string) $f['dec'],
				)
			);
		}

		/* ---- Saves ( AJAX ecv2_setup_rates ) ---- */

		/** Register the page's AJAX. */
		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_rates', array( __CLASS__, 'ajax' ) );
		}

		/**
		 * A number typed with either decimal mark ( a weight, a number of items, a share ).
		 *
		 * @param string $raw Typed.
		 * @return float|null Null for something that isn't a number, or below 0.
		 */
		public static function parse_number( $raw ) {
			$raw = trim( str_replace( array( ' ', "\xc2\xa0", '%' ), '', (string) $raw ) );
			if ( '' === $raw ) {
				return 0.0;
			}
			if ( false === strpos( $raw, '.' ) ) {
				$raw = str_replace( ',', '.', $raw );
			} else {
				$raw = str_replace( ',', '', $raw );
			}
			return ( is_numeric( $raw ) && (float) $raw >= 0 ) ? (float) $raw : null;
		}

		/**
		 * A row field from what was typed: the column and its value, or WP_Error.
		 *
		 * @param array  $row   ec_shippingrate row.
		 * @param string $field label | price | free | from | fixed.
		 * @param string $raw   Typed.
		 * @return array|WP_Error column => value
		 */
		public static function row_value( $row, $field, $raw ) {
			$kind = wp_easycart_shipping_test::kind_of( (object) $row );
			$bad  = new WP_Error( 'wp_easycart_rate_value', __( 'Enter an amount, such as 8.00.', 'wp-easycart' ) );
			switch ( $field ) {
				case 'label':
					$label = trim( function_exists( 'wp_easycart_escape_html' ) ? wp_easycart_escape_html( (string) $raw ) : sanitize_text_field( (string) $raw ) );
					if ( '' === $label ) {
						return new WP_Error( 'wp_easycart_rate_label', __( 'A shipping choice needs a name shoppers see.', 'wp-easycart' ) );
					}
					return array( 'shipping_label' => substr( $label, 0, 255 ) );
				case 'price':
					$value = 'percentage' === $kind ? self::parse_number( $raw ) : self::parse_money( $raw );
					return null === $value ? $bad : array( 'shipping_rate' => $value );
				case 'free':
					$value = self::parse_money( $raw );
					if ( null === $value ) {
						return $bad;
					}
					return array( 'free_shipping_at' => $value > 0 ? $value : ( 'live' === $kind ? -1.0 : 0.0 ) );
				case 'from':
					$value = in_array( $kind, array( 'weight', 'quantity' ), true ) ? self::parse_number( $raw ) : self::parse_money( $raw );
					return null === $value ? $bad : array( 'trigger_rate' => $value );
				case 'fixed':
					if ( 'carrier' === (string) $raw ) {
						return array( 'shipping_override_rate' => null );
					}
					$value = self::parse_money( $raw );
					return null === $value ? $bad : array( 'shipping_override_rate' => $value );
			}
			return new WP_Error( 'wp_easycart_rate_field', __( 'That can’t be changed here.', 'wp-easycart' ) );
		}

		/** Every change on the page. */
		public static function ajax() {
			ecv2_setup_guard();
			$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			switch ( $do ) {
				case 'set':
					$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
					if ( 'ec_option_shipping_zone_rule' !== $key ) {
						wp_send_json_error( array( 'message' => __( 'That setting can’t be changed here.', 'wp-easycart' ) ) );
					}
					$done = self::save_field( self::PAGE, $key, isset( $_POST['value'] ) ? sanitize_key( wp_unslash( $_POST['value'] ) ) : '' );
					if ( is_wp_error( $done ) ) {
						wp_send_json_error( array( 'message' => $done->get_error_message() ) );
					}
					break;
				case 'rate_set':
					$row = wp_easycart_shipping_rates::row( isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0 );
					if ( ! $row ) {
						wp_send_json_error( array( 'message' => __( 'That rate was removed. Reload the page.', 'wp-easycart' ) ) );
					}
					$set = self::row_value( $row, isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '', isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '' );
					if ( is_wp_error( $set ) ) {
						wp_send_json_error( array( 'message' => $set->get_error_message() ) );
					}
					wp_easycart_shipping_rates::update( (int) $row['shippingrate_id'], $set );
					break;
				case 'rate_add':
					$kind  = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
					$zone  = isset( $_POST['zone'] ) ? absint( wp_unslash( $_POST['zone'] ) ) : 0;
					$table = isset( wp_easycart_shipping_rates::TABLES[ $kind ] ) ? wp_easycart_shipping_rates::TABLES[ $kind ] : '';
					if ( '' === $table || ( $zone > 0 && ! wp_easycart_shipping_rates::zone( $zone ) ) ) {
						wp_send_json_error( array( 'message' => __( 'Reload the page and try again.', 'wp-easycart' ) ) );
					}
					$probe  = array( $table => 1 );
					$fields = array();
					foreach ( array( 'label', 'price', 'free', 'from' ) as $field ) {
						if ( ! isset( $_POST[ $field ] ) || ( 'label' === $field && 'method' !== $kind ) || ( 'from' === $field && 'method' === $kind ) ) {
							continue;
						}
						$set = self::row_value( $probe, $field, sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) );
						if ( is_wp_error( $set ) ) {
							wp_send_json_error( array( 'message' => $set->get_error_message() ) );
						}
						$fields = array_merge( $fields, $set );
					}
					if ( 'method' === $kind && empty( $fields['shipping_label'] ) ) {
						wp_send_json_error( array( 'message' => __( 'A shipping choice needs a name shoppers see.', 'wp-easycart' ) ) );
					}
					wp_easycart_shipping_rates::add( $kind, $zone, $fields );
					break;
				case 'rate_remove':
					if ( ! wp_easycart_shipping_rates::remove( isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0 ) ) {
						wp_send_json_error( array( 'message' => __( 'That rate was removed already. Reload the page.', 'wp-easycart' ) ) );
					}
					break;
				case 'table_clear':
					$kind    = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
					$current = ( new self() )->kind();
					if ( $kind === $current || ( ! isset( wp_easycart_shipping_rates::TABLES[ $kind ] ) && 'live' !== $kind ) ) {
						wp_send_json_error( array( 'message' => __( 'The rates in use can’t be deleted here.', 'wp-easycart' ) ) );
					}
					foreach ( wp_easycart_shipping_rates::rows( $kind ) as $row ) {
						wp_easycart_shipping_rates::remove( (int) $row->shippingrate_id );
					}
					break;
				case 'live_service':
					$flag = isset( $_POST['flag'] ) ? sanitize_key( wp_unslash( $_POST['flag'] ) ) : '';
					$zone = isset( $_POST['zone'] ) ? absint( wp_unslash( $_POST['zone'] ) ) : 0;
					$on   = ! empty( $_POST['on'] ) && '0' !== $_POST['on'];
					if ( ! isset( wp_easycart_shipping_rates::LIVE[ $flag ] ) || ( $zone > 0 && ! wp_easycart_shipping_rates::zone( $zone ) ) ) {
						wp_send_json_error( array( 'message' => __( 'Reload the page and try again.', 'wp-easycart' ) ) );
					}
					wp_easycart_shipping_rates::live_service( $flag, isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '', $zone, $on );
					break;
				case 'zone_save':
					$id        = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
					$name      = isset( $_POST['name'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 100 ) : '';
					$locations = isset( $_POST['locations'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['locations'] ) ), true ) : array();
					$locations = wp_easycart_shipping_rates::clean_locations( is_array( $locations ) ? $locations : array() );
					if ( '' === $name ) {
						wp_send_json_error( array( 'message' => __( 'Give the shipping zone a name.', 'wp-easycart' ) ) );
					}
					if ( ! $locations ) {
						wp_send_json_error( array( 'message' => __( 'Add at least one country, state or province.', 'wp-easycart' ) ) );
					}
					$kind = ( new self() )->kind();
					if ( $id > 0 ) {
						if ( ! wp_easycart_shipping_rates::zone( $id ) ) {
							wp_send_json_error( array( 'message' => __( 'That shipping zone was deleted. Reload the page.', 'wp-easycart' ) ) );
						}
						wp_easycart_shipping_rates::set_zone( $id, $name, $locations );
						$first = ! empty( $_POST['first'] );
					} else {
						$id    = wp_easycart_shipping_rates::add_zone( $name, $locations );
						$first = true;
					}
					if ( $first && isset( wp_easycart_shipping_rates::TABLES[ $kind ] ) && isset( $_POST['first_price'] ) ) {
						$probe = array( wp_easycart_shipping_rates::TABLES[ $kind ] => 1 );
						$price = self::row_value( $probe, 'price', sanitize_text_field( wp_unslash( $_POST['first_price'] ) ) );
						if ( is_wp_error( $price ) ) {
							wp_send_json_error( array( 'message' => $price->get_error_message() ) );
						}
						$fields = $price;
						if ( 'method' === $kind ) {
							$label                    = isset( $_POST['first_label'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['first_label'] ) ) ) : '';
							$fields['shipping_label'] = '' !== $label ? $label : $name;
						}
						wp_easycart_shipping_rates::add( $kind, $id, $fields );
					}
					break;
				case 'zone_delete':
					if ( ! wp_easycart_shipping_rates::delete_zone( isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0 ) ) {
						wp_send_json_error( array( 'message' => __( 'That shipping zone was deleted already. Reload the page.', 'wp-easycart' ) ) );
					}
					break;
				default:
					wp_send_json_error( array( 'message' => __( 'Unknown request.', 'wp-easycart' ) ) );
			}
			$batch = wp_easycart_settings_history::commit( 'setup-rates' );
			wp_easycart_admin_setup_shipping::forget();
			wp_send_json_success(
				array(
					'message' => 'rate_remove' === $do || 'zone_delete' === $do || 'table_clear' === $do ? __( 'Removed. Undo is in Recent changes.', 'wp-easycart' ) : __( 'Saved.', 'wp-easycart' ),
					'history' => $batch,
				)
			);
		}
	}

	wp_easycart_admin_setup_rates::init();

endif;
