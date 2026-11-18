<?php
/**
 * WP EasyCart Admin — Store setup › Shipping ( 6.0.7, guided setup Part 1 ).
 *
 * Two questions people mix up, asked apart: how shoppers pay for shipping at checkout ( the ways, filtered by the store's country and
 * plan ) and how the store buys labels; then where it ships. The way in use is worked out from the settings each time ( D3 ): shipping
 * off, the store's own rate tables, live carrier rates, Royal Mail, Fraktjakt, or a Premium extension's live rates ( Shippo,
 * ShipStation ). Each way has its steps, each a live check with its fix in place: rates, free shipping over an amount, carrier
 * accounts, product weights ( a grid, and a default weight for products without one: D8 ). The preview prices a sample order through
 * checkout's own ec_shipping for the store's own rates; live rates are quoted per order, so their steps check the setup instead.
 *
 * Every write goes through the settings engine ( apply_value() ) or is recorded in the settings history with its own undo, so the
 * page's Recent changes can put it back. Extensions add or replace a way through filter wp_easycart_setup_shipping_paths.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_shipping' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	/**
	 * Store setup › Shipping.
	 */
	class wp_easycart_admin_setup_shipping extends wp_easycart_admin_setup_area {

		/** Carrier flags on ec_shippingrate, and the carrier each names. */
		const CARRIER_FLAGS = array(
			'is_usps_based'       => 'USPS',
			'is_ups_based'        => 'UPS',
			'is_fedex_based'      => 'FedEx',
			'is_dhl_based'        => 'DHL Express',
			'is_canadapost_based' => 'Canada Post',
			'is_auspost_based'    => 'Australia Post',
		);

		/** Carrier keys ( as PRO's ec_live_shipping names them ) and their names. */
		const CARRIERS = array(
			'usps'       => 'USPS',
			'ups'        => 'UPS',
			'fedex'      => 'FedEx',
			'dhl'        => 'DHL Express',
			'canadapost' => 'Canada Post',
			'auspost'    => 'Australia Post',
		);

		/** The store's own rate tables ( ec_setting.shipping_method ). */
		const OWN_MODES = array( 'method', 'price', 'weight', 'quantity', 'percentage' );

		/** The shipping state, read once a request ( forget() after a write ). */
		private static $state = null;

		/** Products shown that ship and have no weight ( forget() after a write ). */
		private static $missing = null;

		public function slug() {
			return 'shipping';
		}

		public function title() {
			return __( 'Shipping', 'wp-easycart' );
		}

		public function order() {
			return 20;
		}

		public function icon() {
			return 'truck';
		}

		/** The declared settings page this page is drawn in place of ( 6.0.7 D1: Shipping, at Shipping settings' address ). */
		const PAGE = 'shipping-settings';

		/** Settings the page draws itself ( the rest of the declared page opens with &view=all until Carriers & labels holds them ). */
		const DRAWN = array(
			'ec_option_use_shipping',
			'ec_option_shipping_method',
			'shipping_handling_rate',
			'shipping_expedite_rate',
			'ec_option_default_product_weight',
			'ecv2_shipping_units_note',
			'ec_option_hide_shipping_rate_page1',
			'ec_option_add_local_pickup',
			'ec_option_ship_to_billing_global',
			'ec_option_collect_shipping_for_subscriptions',
			'ec_option_show_delivery_days_live_shipping',
			'ec_option_live_rate_missing',
			'ec_option_live_rate_backup_rate',
			'ec_option_live_rate_backup_label',
			'ec_option_royalmail_enable',
			'ecv2_shipping_ship_to_note',
		);

		/** Settings in the page's Fine-tune. */
		const FINE = array(
			'ec_option_static_ship_items_seperately',
			'ec_option_ship_items_seperately',
			'ec_option_live_override_always',
			'ec_option_free_shipping_covers_partners',
		);

		/** Settings the page's At checkout and Weights cards save ( do=set ): key => yes | money | choice ( one of LIVE_RATE_MISSING ) | text. */
		const SET_KEYS = array(
			'ec_option_add_local_pickup'                   => 'yes',
			'ec_option_hide_shipping_rate_page1'           => 'yes',
			'ec_option_ship_to_billing_global'             => 'yes',
			'ec_option_collect_shipping_for_subscriptions' => 'yes',
			'ec_option_show_delivery_days_live_shipping'   => 'yes',
			'ec_option_royalmail_enable'                   => 'yes',
			'shipping_handling_rate'                       => 'money',
			'shipping_expedite_rate'                       => 'money',
			'ec_option_live_rate_missing'                  => 'choice',
			'ec_option_live_rate_backup_rate'              => 'money',
			'ec_option_live_rate_backup_label'             => 'text',
		);

		/** 6.0.8 ( #841 ): what checkout does when no carrier prices an address ( ec_shipping::live_rate_fallback() ). */
		const LIVE_RATE_MISSING = array( 'stop', 'backup', 'free' );

		public function group() {
			return '';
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

		/** The carrier accounts, Royal Mail, Fraktjakt and where parcels leave from are drawn on Carriers & labels. */
		public function lent_keys() {
			return array_keys( wp_easycart_admin_setup_carriers::declared_keys() );
		}

		public function crumb() {
			$group = ( class_exists( 'wp_easycart_admin_settings_home' ) && method_exists( 'wp_easycart_admin_settings_home', 'group_of' ) ) ? wp_easycart_admin_settings_home::group_of( self::PAGE ) : array();
			if ( empty( $group['label'] ) ) {
				return null;
			}
			return array(
				'label' => $group['label'],
				'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=home' ) . '#ecst-group-' . $group['slug'],
			);
		}

		public function draws_key( $key ) {
			return in_array( $key, self::DRAWN, true ) || in_array( $key, self::FINE, true );
		}

		/** Its name in Recent changes ( the page is Shipping, no longer Shipping setup ). */
		public function nav_title() {
			return $this->title();
		}

		public function print_header_after() {
			echo self::tabs_html( 'shipping' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in tabs_html().
		}

		public function description() {
			return __( 'How shoppers pay for shipping, where you ship and what checkout offers. Test a cart to see exactly what a shopper pays.', 'wp-easycart' );
		}

		/**
		 * Where a section of the declared Shipping settings page is now: what Carriers & labels holds ( carrier accounts, Royal Mail,
		 * Fraktjakt, boxes, delivery ) opens there, anything else the declared page itself ( &view=all ).
		 *
		 * @param string $section A section ( its key on Shipping settings ), or '' for Carriers & labels.
		 * @return string
		 */
		public static function all_url( $section = '' ) {
			$moved = array(
				''           => '',
				'carriers'   => '#ecsc_accounts',
				'royal-mail' => '#ecsc_carrier_royalmail',
				'fraktjakt'  => '#ecsc_carrier_fraktjakt',
				'ship-from'  => '#ecsc_carrier_fraktjakt',
				'boxes'      => '#ecsc_boxes',
				'delivery'   => '#ecsc_delivery',
			);
			if ( isset( $moved[ $section ] ) && class_exists( 'wp_easycart_admin_setup_carriers' ) ) {
				return wp_easycart_admin_setup_carriers::page_url() . $moved[ $section ];
			}
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE . '&view=all' ) . ( '' !== $section ? '#ecst-sec-' . $section : '' );
		}

		/** Rates ( the rate tables by place ). */
		public static function rates_url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=shipping-rates' );
		}

		/**
		 * The three shipping pages as tabs ( D1 ): Shipping, Rates, Carriers & labels.
		 *
		 * @param string $current shipping | rates | carriers.
		 * @return string
		 */
		public static function tabs_html( $current ) {
			$tabs = array(
				'shipping' => array( __( 'Shipping', 'wp-easycart' ), admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE ) ),
				'rates'    => array( __( 'Rates', 'wp-easycart' ), self::rates_url() ),
				'carriers' => array( __( 'Carriers & labels', 'wp-easycart' ), self::all_url() ),
			);
			/**
			 * The shipping pages' tabs ( a later page replaces its address ).
			 *
			 * @since 6.0.7
			 * @param array $tabs key => array( label, url ).
			 */
			$tabs = (array) apply_filters( 'wp_easycart_shipping_tabs', $tabs );
			$html = '<nav class="ecsp-tabs" aria-label="' . esc_attr__( 'Shipping pages', 'wp-easycart' ) . '">';
			foreach ( $tabs as $key => $tab ) {
				$html .= '<a class="ecsp-tab' . ( $key === $current ? ' is-current' : '' ) . '" href="' . esc_url( $tab[1] ) . '"' . ( $key === $current ? ' aria-current="page"' : '' ) . '>' . esc_html( $tab[0] ) . '</a>';
			}
			return $html . '</nav>';
		}

		/** Forget what was read ( after a write in the same request ). */
		public static function forget() {
			self::$state   = null;
			self::$missing = null;
		}

		/**
		 * The shipping state as checkout reads it.
		 *
		 * @return array on, method, handling, pickup, rows ( ec_shippingrate rows ), providers ( ready live rate providers: slug => name )
		 */
		public function state() {
			if ( null !== self::$state ) {
				return self::$state;
			}
			global $wpdb;
			$setting   = $wpdb->get_row( 'SELECT shipping_method, shipping_handling_rate FROM ec_setting LIMIT 1' );
			$method    = $setting ? (string) $setting->shipping_method : 'method';
			$method    = (string) apply_filters( 'wp_easycart_shipping_method', '' !== $method ? $method : 'method' );
			$providers = array();
			if ( 'live' === $method && class_exists( 'ec_live_shipping' ) && method_exists( 'ec_live_shipping', 'providers' ) ) {
				foreach ( ec_live_shipping::providers() as $slug => $provider ) {
					$providers[ $slug ] = (string) $provider['name'];
				}
			}
			self::$state = array(
				'on'        => (bool) get_option( 'ec_option_use_shipping' ),
				'method'    => $method,
				'handling'  => $setting ? (float) $setting->shipping_handling_rate : 0.0,
				'pickup'    => (bool) get_option( 'ec_option_add_local_pickup' ),
				'rows'      => (array) $wpdb->get_results( 'SELECT * FROM ec_shippingrate ORDER BY shipping_order ASC, shippingrate_id ASC' ),
				'providers' => $providers,
			);
			return self::$state;
		}

		/**
		 * Rate rows of one kind.
		 *
		 * @param string $flag Column such as is_method_based.
		 * @return array
		 */
		public function rows_of( $flag ) {
			$state = $this->state();
			return array_values(
				array_filter(
					$state['rows'],
					function ( $row ) use ( $flag ) {
						return ! empty( $row->{$flag} );
					}
				)
			);
		}

		/**
		 * The rate rows of an own-rates mode.
		 *
		 * @param string $mode method | price | weight | quantity | percentage.
		 * @return array
		 */
		public function mode_rows( $mode ) {
			$flags = array(
				'method'     => 'is_method_based',
				'price'      => 'is_price_based',
				'weight'     => 'is_weight_based',
				'quantity'   => 'is_quantity_based',
				'percentage' => 'is_percentage_based',
			);
			return isset( $flags[ $mode ] ) ? $this->rows_of( $flags[ $mode ] ) : array();
		}

		/**
		 * Carriers with a live rate row.
		 *
		 * @return array Carrier names.
		 */
		public function live_carriers() {
			$out = array();
			foreach ( self::CARRIER_FLAGS as $flag => $name ) {
				if ( $this->rows_of( $flag ) ) {
					$out[] = $name;
				}
			}
			return $out;
		}

		/**
		 * Whether the store's rates read product weights.
		 *
		 * @return bool
		 */
		public function needs_weights() {
			$state = $this->state();
			return $state['on'] && in_array( $state['method'], array( 'weight', 'live', 'fraktjakt' ), true );
		}

		/**
		 * Products shown in the store that ship, count their weight and have none.
		 *
		 * @return int
		 */
		public function products_without_weight() {
			if ( null === self::$missing ) {
				global $wpdb;
				self::$missing = (int) $wpdb->get_var( 'SELECT COUNT( product_id ) FROM ec_product WHERE activate_in_store = 1 AND is_shippable = 1 AND exclude_shippable_calculation = 0 AND weight <= 0' . self::drafts_sql() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL.
			}
			return self::$missing;
		}

		/**
		 * Whether weights are a problem: rates read them, products that ship have none, and no default weight stands in.
		 *
		 * @return bool
		 */
		public function weights_missing() {
			return $this->needs_weights() && $this->products_without_weight() > 0 && ( ! class_exists( 'wp_easycart_packages' ) || ! method_exists( 'wp_easycart_packages', 'default_weight' ) || wp_easycart_packages::default_weight() <= 0 );
		}

		/**
		 * The products without a weight, for the weights grid.
		 *
		 * @param int $limit Most rows.
		 * @return array product_id, title, model_number
		 */
		public function weightless_products( $limit = 8 ) {
			global $wpdb;
			return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, title, model_number FROM ec_product WHERE activate_in_store = 1 AND is_shippable = 1 AND exclude_shippable_calculation = 0 AND weight <= 0' . self::drafts_sql() . ' ORDER BY product_id DESC LIMIT %d', max( 1, (int) $limit ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL; the limit is prepared.
		}

		/** Product drafts left out of a query ( fixed SQL ). */
		private static function drafts_sql() {
			return function_exists( 'wp_easycart_product_draft_sql' ) ? str_replace( '%%', '%', wp_easycart_product_draft_sql( '' ) ) : '';
		}

		/** The store's country ( ISO ), or ''. */
		public function store_country() {
			return class_exists( 'wp_easycart_carriers' ) ? strtoupper( (string) wp_easycart_carriers::store_country() ) : '';
		}

		/**
		 * The carriers live rates quote for a store in this country, its own postal service first.
		 *
		 * @param string $cc Country.
		 * @return array key => name
		 */
		public function carriers_for( $cc ) {
			if ( in_array( $cc, array( 'US', 'PR', 'GU', 'VI', 'AS', 'MP' ), true ) ) {
				$keys = array( 'usps', 'ups', 'fedex', 'dhl' );
			} elseif ( 'CA' === $cc ) {
				$keys = array( 'canadapost', 'ups', 'fedex', 'dhl' );
			} elseif ( 'AU' === $cc ) {
				$keys = array( 'auspost', 'dhl', 'ups', 'fedex' );
			} else {
				$keys = array( 'dhl', 'ups', 'fedex' );
			}
			return array_intersect_key( self::CARRIERS, array_flip( $keys ) );
		}

		/** The weight unit's short name, as products are entered ( lb, kg, oz, g ). */
		public function weight_unit() {
			return ( class_exists( 'wp_easycart_packages' ) && method_exists( 'wp_easycart_packages', 'units' ) ) ? (string) wp_easycart_packages::units()['weight'] : 'lb';
		}

		/* ---- Ways ---- */

		/**
		 * How shoppers can pay for shipping, for this store's country: key => array( title, desc, plan ( '' | pro | premium ),
		 * countries ( empty = everywhere ), labels ( the way also buys labels ), extension ( an Extensions catalog slug ), upsell
		 * ( context ) ).
		 *
		 * @return array
		 */
		public function ways() {
			$cc       = $this->store_country();
			$carriers = array_values( $this->carriers_for( $cc ) );
			$ways     = array(
				'own'         => array(
					'title' => __( 'My own rates', 'wp-easycart' ),
					'desc'  => __( 'Flat rates you name, free shipping over an amount, or rates by order total, weight or number of items. Local pickup too.', 'wp-easycart' ),
				),
				'carriers'    => array(
					'title'  => __( 'Live rates from my carrier accounts', 'wp-easycart' ),
					/* translators: %s: carriers, such as "USPS, UPS, FedEx and DHL Express" */
					'desc'   => sprintf( __( 'Each order is quoted by %s from your own accounts.', 'wp-easycart' ), $this->join( $carriers ) ),
					'plan'   => 'pro',
					'upsell' => 'shipping_' . str_replace( array( 'canadapost', 'auspost' ), array( 'canada_post', 'australia_post' ), (string) key( $this->carriers_for( $cc ) ) ),
				),
				'royalmail'   => array(
					'title'     => __( 'Royal Mail', 'wp-easycart' ),
					'desc'      => __( 'Royal Mail’s published prices for each parcel. No account needed.', 'wp-easycart' ),
					'plan'      => 'pro',
					'countries' => array( 'GB', 'IM', 'JE', 'GG' ),
				),
				'fraktjakt'   => array(
					'title'     => __( 'Fraktjakt', 'wp-easycart' ),
					'desc'      => __( 'Fraktjakt’s quotes for each order, and bookings.', 'wp-easycart' ),
					'plan'      => 'pro',
					'countries' => array( 'SE' ),
				),
				'shippo'      => array(
					'title'     => 'Shippo',
					'desc'      => __( 'Shippo quotes each order, and you buy labels from the order screen. Tracking comes back on its own.', 'wp-easycart' ),
					'plan'      => 'premium',
					'labels'    => true,
					'extension' => 'shippo',
					'countries' => array( 'US', 'CA', 'AU', 'GB' ),
				),
				'shipstation' => array(
					'title'     => 'ShipStation',
					'desc'      => __( 'Rates from your ShipStation carriers at checkout; paid orders go to ShipStation and shipments come back.', 'wp-easycart' ),
					'plan'      => 'premium',
					'labels'    => true,
					'extension' => 'shipstation',
					'countries' => array( 'US', 'CA', 'GB', 'AU', 'NZ', 'FR', 'DE' ),
				),
				'none'        => array(
					'title' => __( 'I don’t charge for shipping', 'wp-easycart' ),
					'desc'  => __( 'Nothing I sell ships, or the price includes it. Checkout doesn’t ask for an address.', 'wp-easycart' ),
				),
			);
			/**
			 * The ways shoppers can pay for shipping on Store setup › Shipping. An extension adds its own or replaces a built-in one.
			 *
			 * @since 6.0.7
			 * @param array  $ways Ways ( see ways() ).
			 * @param string $cc   The store's country.
			 */
			$ways = (array) apply_filters( 'wp_easycart_setup_shipping_paths', $ways, $cc );
			$out  = array();
			foreach ( $ways as $key => $way ) {
				$way = wp_parse_args(
					(array) $way,
					array(
						'title'     => (string) $key,
						'desc'      => '',
						'plan'      => '',
						'countries' => array(),
						'labels'    => false,
						'extension' => '',
						'upsell'    => 'shipping_ups',
					)
				);
				if ( $way['countries'] && '' !== $cc && ! in_array( $cc, (array) $way['countries'], true ) && ! in_array( $key, $this->current_ways(), true ) ) {
					continue; // only what works here, unless the store uses it already
				}
				$way['key']  = sanitize_key( $key );
				$out[ $key ] = $way;
			}
			return $out;
		}

		/**
		 * The ways the store uses now, worked out from its settings ( D3 ). Several when live rates mix carriers and a provider.
		 *
		 * @return array Way keys.
		 */
		public function current_ways() {
			$state = $this->state();
			if ( ! $state['on'] ) {
				return array( 'none' );
			}
			if ( in_array( $state['method'], self::OWN_MODES, true ) ) {
				return array( 'own' );
			}
			if ( 'fraktjakt' === $state['method'] ) {
				return array( 'fraktjakt' );
			}
			if ( 'live' !== $state['method'] ) {
				return array( 'own' );
			}
			$ways = array();
			foreach ( array( 'shippo', 'shipstation', 'royalmail' ) as $provider ) {
				if ( isset( $state['providers'][ $provider ] ) ) {
					$ways[] = $provider;
				}
			}
			if ( $this->live_carriers() || ! $ways ) {
				$ways[] = 'carriers';
			}
			return $ways;
		}

		/**
		 * The way shoppers pay for shipping now, for the check-in ( D16 ): the first of current_ways().
		 *
		 * @return string
		 */
		public function snapshot_way() {
			$ways = $this->current_ways();
			return (string) reset( $ways );
		}

		/**
		 * What stops a way being chosen here: '' ( nothing ), pro ( a plan: the trial first on Free ), update ( a newer WP EasyCart PRO ),
		 * get ( the extension is not installed ), activate ( installed, switched off ).
		 *
		 * @param array $way Way.
		 * @return string
		 */
		public function way_lock( $way ) {
			if ( '' !== $way['extension'] ) {
				if ( ! class_exists( 'wp_easycart_admin_extensions' ) ) {
					return 'get';
				}
				if ( wp_easycart_admin_extensions::is_active( $way['extension'] ) ) {
					return '';
				}
				return '' !== wp_easycart_admin_extensions::installed( $way['extension'] ) ? 'activate' : 'get';
			}
			if ( 'pro' !== $way['plan'] ) {
				return '';
			}
			$gate = class_exists( 'wp_easycart_admin_pro_gate' ) ? wp_easycart_admin_pro_gate::evaluate() : array( 'state' => 'upsell' );
			if ( 'enabled' !== $gate['state'] ) {
				return ( 'update' === $gate['state'] ) ? 'update' : 'pro';
			}
			if ( 'royalmail' === $way['key'] && ! class_exists( 'ec_royalmail' ) ) {
				return 'update';
			}
			/* inc/ec_config.php includes ec_live_shipping only once the store uses live rates, so its file is what says PRO has it. */
			if ( 'carriers' === $way['key'] && ! class_exists( 'ec_live_shipping' ) && ! file_exists( WP_PLUGIN_DIR . '/wp-easycart-pro/inc/classes/shipping/ec_live_shipping.php' ) && ! file_exists( EC_PLUGIN_DIRECTORY . '-pro/inc/classes/shipping/ec_live_shipping.php' ) ) {
				return 'update';
			}
			return '';
		}

		/* ---- Summary and worth a look ---- */

		public function summary() {
			$state = $this->state();
			if ( ! $state['on'] ) {
				return array(
					'status'   => 'off',
					'sentence' => __( 'Shipping is off: checkout doesn’t ask for an address, and orders aren’t shipped.', 'wp-easycart' ),
					'lines'    => array(),
					'action'   => array(
						'label' => __( 'Open', 'wp-easycart' ),
						'url'   => $this->url(),
					),
				);
			}
			$status   = 'ready';
			$sentence = '';
			$lines    = array();
			switch ( $state['method'] ) {
				case 'method':
					$rows = $this->mode_rows( 'method' );
					if ( ! $rows ) {
						$status   = 'todo';
						$sentence = __( 'No shipping rates yet, so checkout can’t offer shipping.', 'wp-easycart' );
						break;
					}
					$names = array();
					$free  = array();
					foreach ( $rows as $row ) {
						$label = $this->rate_label( $row );
						/* translators: 1: rate name, 2: its price */
						$names[ $label ] = sprintf( __( '%1$s ( %2$s )', 'wp-easycart' ), $label, ( (float) $row->shipping_rate > 0 ) ? $this->money( $row->shipping_rate ) : __( 'free', 'wp-easycart' ) );
						if ( (float) $row->free_shipping_at > 0 ) {
							/* translators: 1: rate name, 2: an order total */
							$free[ $label ] = sprintf( __( '%1$s is free over %2$s.', 'wp-easycart' ), $label, $this->money( $row->free_shipping_at ) );
						}
					}
					$names = array_slice( array_values( $names ), 0, 4 );
					if ( 1 === count( $rows ) ) {
						/* translators: %s: the rate and its price */
						$sentence = sprintf( __( 'Shoppers pay one rate: %s.', 'wp-easycart' ), $this->join( $names ) );
					} else {
						/* translators: 1: number of rates, 2: list of rates with prices */
						$sentence = sprintf( _n( 'Shoppers pick from %1$s rate: %2$s.', 'Shoppers pick from %1$s rates: %2$s.', count( $rows ), 'wp-easycart' ), number_format_i18n( count( $rows ) ), $this->join( $names ) );
					}
					$lines = array_values( $free );
					break;
				case 'price':
				case 'weight':
				case 'quantity':
				case 'percentage':
					$rows = $this->mode_rows( $state['method'] );
					if ( ! $rows ) {
						$status   = 'todo';
						$sentence = ( $state['handling'] > 0 )
							/* translators: %s: the handling fee */
							? sprintf( __( 'No rate bands yet, so every order pays only the %s handling fee for shipping.', 'wp-easycart' ), $this->money( $state['handling'] ) )
							: __( 'No rate bands yet, so checkout charges nothing for shipping.', 'wp-easycart' );
						break;
					}
					$count = number_format_i18n( count( $rows ) );
					if ( 'price' === $state['method'] ) {
						/* translators: %s: number of price bands */
						$sentence = sprintf( _n( 'Shipping is worked out from the order total, in %s band.', 'Shipping is worked out from the order total, in %s bands.', count( $rows ), 'wp-easycart' ), $count );
					} elseif ( 'weight' === $state['method'] ) {
						/* translators: %s: number of weight bands */
						$sentence = sprintf( _n( 'Shipping is worked out from the order’s weight, in %s band.', 'Shipping is worked out from the order’s weight, in %s bands.', count( $rows ), 'wp-easycart' ), $count );
					} elseif ( 'quantity' === $state['method'] ) {
						/* translators: %s: number of quantity bands */
						$sentence = sprintf( _n( 'Shipping is worked out from the number of items, in %s band.', 'Shipping is worked out from the number of items, in %s bands.', count( $rows ), 'wp-easycart' ), $count );
					} else {
						/* translators: %s: number of bands */
						$sentence = sprintf( _n( 'Shipping is a share of the order total, in %s band.', 'Shipping is a share of the order total, in %s bands.', count( $rows ), 'wp-easycart' ), $count );
					}
					break;
				case 'live':
					$carriers = array_merge( $this->live_carriers(), array_values( $state['providers'] ) );
					if ( ! $carriers ) {
						$status   = 'todo';
						$sentence = __( 'Live rates are chosen, but no carrier service is picked yet, so checkout can’t offer shipping.', 'wp-easycart' );
						break;
					}
					/* translators: %s: carriers, such as "USPS and UPS" */
					$sentence = sprintf( __( 'Shoppers see live rates from %s.', 'wp-easycart' ), $this->join( $carriers ) );
					break;
				case 'fraktjakt':
					$sentence = __( 'Shoppers see Fraktjakt’s quotes for each order.', 'wp-easycart' );
					break;
				default:
					$status   = 'own';
					$sentence = __( 'Your own shipping setup.', 'wp-easycart' );
			}
			if ( 'todo' !== $status ) {
				if ( $state['pickup'] ) {
					$lines[] = __( 'Local pickup is offered too.', 'wp-easycart' );
				}
				if ( $state['handling'] > 0 ) {
					/* translators: %s: amount */
					$lines[] = sprintf( __( 'A %s handling fee is added to every rate.', 'wp-easycart' ), $this->money( $state['handling'] ) );
				}
				if ( $this->weights_missing() ) {
					$status = 'attention';
				}
			}
			return array(
				'status'   => $status,
				'sentence' => $sentence,
				'lines'    => $lines,
				'action'   => array(
					'label' => 'todo' === $status ? __( 'Set up shipping', 'wp-easycart' ) : __( 'Open', 'wp-easycart' ),
					'url'   => $this->url(),
				),
			);
		}

		/**
		 * A method rate's name for people.
		 *
		 * @param object $row Rate row.
		 * @return string
		 */
		private function rate_label( $row ) {
			$label = trim( (string) $row->shipping_label );
			if ( '' !== $label && function_exists( 'wp_easycart_language' ) ) {
				$label = wp_strip_all_tags( wp_easycart_language()->convert_text( $label ) );
			}
			return '' !== $label ? $label : __( 'Shipping', 'wp-easycart' );
		}

		public function worth() {
			$items = array();
			$both  = $this->zone_rule_both();
			if ( '' !== $both ) {
				$items[] = array(
					'id'        => 'shipping_zone_rule',
					'signature' => $both,
					'tone'      => 'info',
					/* translators: %s: a place with rates of its own */
					'title'     => sprintf( __( 'Shoppers in %s see its prices and your prices for everywhere else together', 'wp-easycart' ), $both ),
					'text'      => __( 'Most stores charge a place with prices of its own only those. Your store adds the rates for everywhere else, as stores set up before 6.0.7 do.', 'wp-easycart' ),
					'fix_label' => __( 'Choose on Rates', 'wp-easycart' ),
					'fix_url'   => self::rates_url() . '#ecrt_rule',
				);
			}
			if ( $this->weights_missing() ) {
				$missing = $this->products_without_weight();
				if ( $missing > 0 ) {
					$items[] = array(
						'id'        => 'shipping_weights',
						'signature' => (string) $missing,
						'tone'      => 'warn',
						/* translators: %s: number of products */
						'title'     => sprintf( _n( '%s product has no weight', '%s products have no weight', $missing, 'wp-easycart' ), number_format_i18n( $missing ) ),
						'text'      => __( 'Your shipping rates are worked out from weight, so these products are quoted as weighing nothing.', 'wp-easycart' ),
						'fix_label' => __( 'Add weights', 'wp-easycart' ),
						'fix_url'   => $this->url() . '#ecsu_step_weights',
					);
				}
			}
			/* 6.0.8: live rates and the box library ( Carriers & labels › Boxes and packing ), and FedEx's older Web Services details. */
			if ( class_exists( 'wp_easycart_admin_setup_carriers' ) ) {
				$carriers = new wp_easycart_admin_setup_carriers();
				$boxes    = $carriers->live_boxes_advice();
				if ( $boxes ) {
					$items[] = $boxes;
				}
				$fedex = $carriers->fedex_web_services_advice();
				if ( $fedex ) {
					$items[] = $fedex;
				}
			}
			return $items;
		}

		/**
		 * The first place shoppers ship to that has rates of the store's table of its own while the zone rule adds everywhere else's ( D5 ),
		 * '' when none.
		 *
		 * @return string The place's name.
		 */
		public function zone_rule_both() {
			if ( ! class_exists( 'wp_easycart_shipping_test' ) || 'both' !== wp_easycart_shipping_test::zone_rule() || ! class_exists( 'wp_easycart_admin_shipping_places' ) ) {
				return '';
			}
			$kind = wp_easycart_admin_shipping_places::kind();
			if ( '' === $kind ) {
				return '';
			}
			$places = wp_easycart_admin_shipping_places::places( $kind );
			if ( ! $places[0]['rows'] ) {
				return '';
			}
			foreach ( $places as $place ) {
				if ( $place['zone_id'] > 0 && $place['rows'] && $place['shipped'] ) {
					return $place['name'];
				}
			}
			return '';
		}

		/* ---- The page ---- */

		/**
		 * The page ( 6.0.7 D1–D3 ): how shoppers pay ( your own rates, live rates and their sources, Fraktjakt in Sweden, no shipping ),
		 * where you ship, what checkout offers, weights; the test bench beside it ( render_preview() ).
		 */
		public function render_page() {
			$ways    = $this->ways();
			$current = $this->current_ways();
			$state   = $this->state();
			$main    = $this->main_way();
			?>
			<section class="ecsu-card" id="ecsu_ship_ways" aria-labelledby="ecsu_ship_ways_title" data-ecsu-key="ec_option_shipping_method">
				<div class="ecsu-card-head">
					<h2 id="ecsu_ship_ways_title"><?php esc_html_e( 'How do shoppers pay for shipping?', 'wp-easycart' ); ?></h2>
					<p><?php esc_html_e( 'One way for the whole store. Choose it here, then set the prices on Rates.', 'wp-easycart' ); ?></p>
				</div>
				<div class="ecsu-ways ecsp-ways" role="list">
					<?php foreach ( $this->main_ways() as $key => $way ) : ?>
						<?php $this->print_main_way( $way, $key === $main ); ?>
					<?php endforeach; ?>
				</div>
				<?php if ( 'own' === $main ) : ?>
					<?php
					$own_mode  = in_array( $state['method'], self::OWN_MODES, true ) ? $state['method'] : 'method';
					$own_modes = $this->own_modes();
					?>
					<p class="ecsp-ways-next" id="ecsp_ways_next">
						<span class="ecsp-ways-next-arrow" aria-hidden="true"></span>
						<span>
							<?php
							echo wp_kses(
								sprintf(
									/* translators: %s: how the store's own rates are worked out, such as by weight */
									__( 'Your own rates are worked out %s.', 'wp-easycart' ),
									'<b>' . esc_html( $own_modes[ $own_mode ]['how'] ) . '</b>'
								),
								array( 'b' => array() )
							);
							?>
							<a class="ecsu-link" href="#ecsu_ship_own"><?php esc_html_e( 'Choose the rate type below', 'wp-easycart' ); ?></a>
						</span>
					</p>
				<?php endif; ?>
				<?php if ( 'GB' !== $this->store_country() && 'SE' !== $this->store_country() ) : ?>
					<p class="ecsu-note"><?php esc_html_e( 'Stores in the UK also get Royal Mail as a live source, and stores in Sweden see Fraktjakt here.', 'wp-easycart' ); ?></p>
				<?php endif; ?>
			</section>

			<?php if ( 'own' === $main ) : ?>
				<?php $this->print_own( $state ); ?>
			<?php elseif ( 'live' === $main ) : ?>
				<?php $this->print_sources( $ways, $current ); ?>
			<?php elseif ( 'fraktjakt' === $main ) : ?>
				<?php $this->print_steps_card( 'ecsu_ship_steps', __( 'Fraktjakt', 'wp-easycart' ), $this->page_steps( 'fraktjakt' ) ); ?>
			<?php endif; ?>

			<?php if ( $state['on'] ) : ?>
				<?php $this->print_ship_to(); ?>
				<?php $this->print_checkout_card( $main ); ?>
				<?php $this->print_weights_card(); ?>
			<?php endif; ?>

			<?php
		}

		/**
		 * The page's ways ( D3 ): your own rates, live rates ( carriers, Royal Mail, Shippo and ShipStation are its sources ), Fraktjakt
		 * where it works, no shipping.
		 *
		 * @return array key => title, desc, plan, lock, action ( a ways() key "Use this" applies )
		 */
		public function main_ways() {
			$ways    = $this->ways();
			$sources = array();
			foreach ( array_values( $this->carriers_for( $this->store_country() ) ) as $name ) {
				$sources[] = $name;
			}
			foreach ( array( 'royalmail', 'shippo', 'shipstation' ) as $key ) {
				if ( isset( $ways[ $key ] ) ) {
					$sources[] = $ways[ $key ]['title'];
				}
			}
			$out = array(
				'own' => array(
					'title'  => __( 'Your own rates', 'wp-easycart' ),
					'desc'   => __( 'You set the prices: flat rates you name, or by order total, weight or number of items.', 'wp-easycart' ),
					'plan'   => '',
					'lock'   => '',
					'action' => 'own',
				),
			);
			if ( isset( $ways['carriers'] ) ) {
				$out['live'] = array(
					'title'  => __( 'Live rates', 'wp-easycart' ),
					/* translators: %s: where live prices come from, such as "USPS, UPS, FedEx, DHL Express, Shippo and ShipStation" */
					'desc'   => sprintf( __( 'Each cart priced when the shopper gives an address, from %s.', 'wp-easycart' ), $this->join( $sources ) ),
					'plan'   => 'pro',
					'lock'   => $this->way_lock( $ways['carriers'] ),
					'action' => 'carriers',
					'upsell' => $ways['carriers']['upsell'],
				);
			}
			if ( isset( $ways['fraktjakt'] ) ) {
				$out['fraktjakt'] = array(
					'title'  => $ways['fraktjakt']['title'],
					'desc'   => $ways['fraktjakt']['desc'],
					'plan'   => 'pro',
					'lock'   => $this->way_lock( $ways['fraktjakt'] ),
					'action' => 'fraktjakt',
					'upsell' => $ways['fraktjakt']['upsell'],
				);
			}
			$out['none'] = array(
				'title'  => __( 'No shipping', 'wp-easycart' ),
				'desc'   => __( 'Nothing you sell ships, or the price includes it. Checkout doesn’t ask for an address.', 'wp-easycart' ),
				'plan'   => '',
				'lock'   => '',
				'action' => 'none',
			);
			return $out;
		}

		/**
		 * The page's way in use: own | live | fraktjakt | none.
		 *
		 * @return string
		 */
		public function main_way() {
			$current = $this->current_ways();
			if ( in_array( $current[0], array( 'own', 'none', 'fraktjakt' ), true ) ) {
				return $current[0];
			}
			return 'live';
		}

		/**
		 * One of the page's ways.
		 *
		 * @param array $way    main_ways() entry.
		 * @param bool  $in_use The store uses it now.
		 */
		private function print_main_way( $way, $in_use ) {
			$lock = $in_use ? '' : $way['lock'];
			?>
			<div class="ecsu-way<?php echo $in_use ? ' is-current' : ''; ?><?php echo '' !== $lock ? ' is-locked' : ''; ?>" role="listitem" data-way="<?php echo esc_attr( $way['action'] ); ?>">
				<div class="ecsu-way-head">
					<b class="ecsu-way-title"><?php echo esc_html( $way['title'] ); ?></b>
					<span class="ecsu-plan<?php echo '' === $way['plan'] ? ' is-free' : ''; ?>"><?php echo esc_html( $this->plan_words( $way['plan'] ) ); ?></span>
				</div>
				<p class="ecsu-way-desc"><?php echo esc_html( $way['desc'] ); ?></p>
				<div class="ecsu-way-foot">
					<?php if ( $in_use ) : ?>
						<span class="ecsu-chip is-ready"><?php esc_html_e( 'In use', 'wp-easycart' ); ?></span>
					<?php elseif ( 'pro' === $lock ) : ?>
						<button type="button" class="ecv2-btn" onclick="<?php echo esc_attr( class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( $way['upsell'], 'live' ) : '' ); ?>"><?php echo esc_html( $this->pro_button_words() ); ?></button>
					<?php elseif ( 'update' === $lock ) : ?>
						<a class="ecv2-btn" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Update WP EasyCart PRO', 'wp-easycart' ); ?></a>
					<?php else : ?>
						<button type="button" class="ecv2-btn ecv2-btn-primary" data-ecsu-ship="way" data-value="<?php echo esc_attr( $way['action'] ); ?>"><?php esc_html_e( 'Use this', 'wp-easycart' ); ?></button>
					<?php endif; ?>
				</div>
			</div>
			<?php
		}

		/**
		 * A way's steps for the page: the weights step has a card of its own there.
		 *
		 * @param string $way ways() key.
		 * @return array
		 */
		private function page_steps( $way ) {
			return array_values(
				array_filter(
					$this->steps( $way ),
					function ( $step ) {
						return ! isset( $step['key'] ) || 'weights' !== $step['key'];
					}
				)
			);
		}

		/**
		 * Your own rates: how they're worked out, the rates by place, starter rates and free shipping over an amount.
		 *
		 * @param array $state state().
		 */
		private function print_own( $state ) {
			$mode   = in_array( $state['method'], self::OWN_MODES, true ) ? $state['method'] : 'method';
			$places = $this->rates_by_place( $mode );
			$steps  = $this->page_steps( 'own' );
			?>
			<section class="ecsu-card" id="ecsu_ship_own" aria-labelledby="ecsu_ship_own_title">
				<div class="ecsu-card-head">
					<h2 id="ecsu_ship_own_title"><?php esc_html_e( 'How are your rates worked out?', 'wp-easycart' ); ?></h2>
					<p><?php esc_html_e( 'Pick one type. Each keeps its own prices for every place, so the others stay saved for when you switch back.', 'wp-easycart' ); ?></p>
				</div>
				<?php echo $this->mode_cards( $mode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mode_cards(). ?>
				<?php if ( $places ) : ?>
					<ul class="ecsp-places">
						<?php foreach ( $places as $place ) : ?>
							<li><b><?php echo esc_html( $place['name'] ); ?></b><span><?php echo esc_html( $place['text'] ); ?></span></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<p class="ecsu-row-line"><a class="ecv2-btn" href="<?php echo esc_url( self::rates_url() ); ?>"><?php esc_html_e( 'Set prices on Rates', 'wp-easycart' ); ?></a></p>
			</section>
			<?php
			$rest = array_values(
				array_filter(
					$steps,
					function ( $step ) {
						return ! isset( $step['key'] ) || 'mode' !== $step['key'];
					}
				)
			);
			if ( $rest ) {
				$this->print_steps_card( 'ecsu_ship_steps', __( 'Your rates', 'wp-easycart' ), $rest );
			}
		}

		/**
		 * The rates of an own-rates mode by place, in words: Everywhere else first, then each shipping zone with rates of its own.
		 *
		 * @param string $mode OWN_MODES value.
		 * @return array list of array( name, text )
		 */
		public function rates_by_place( $mode ) {
			$names = class_exists( 'wp_easycart_shipping_test' ) ? wp_easycart_shipping_test::zone_names() : array();
			$by    = array();
			foreach ( $this->mode_rows( $mode ) as $row ) {
				$by[ (int) $row->zone_id ][] = $row;
			}
			ksort( $by );
			$out = array();
			foreach ( $by as $zone => $rows ) {
				$parts = array();
				if ( 'method' === $mode ) {
					foreach ( $rows as $row ) {
						$text = $this->rate_label( $row ) . ' ' . ( ( (float) $row->shipping_rate > 0 ) ? $this->money( $row->shipping_rate ) : __( 'free', 'wp-easycart' ) );
						if ( (float) $row->free_shipping_at > 0 ) {
							/* translators: %s: an order total */
							$text .= ', ' . sprintf( __( 'free over %s', 'wp-easycart' ), $this->money( $row->free_shipping_at ) );
						}
						$parts[] = $text;
					}
				} else {
					usort(
						$rows,
						function ( $a, $b ) {
							return ( (float) $a->trigger_rate < (float) $b->trigger_rate ) ? -1 : 1;
						}
					);
					foreach ( $rows as $row ) {
						$from    = ( 'weight' === $mode ) ? wp_easycart_shipping_test::weight_text( $row->trigger_rate ) : ( 'quantity' === $mode ? number_format_i18n( (float) $row->trigger_rate ) : $this->money( $row->trigger_rate ) );
						$price   = ( 'percentage' === $mode ) ? number_format_i18n( (float) $row->shipping_rate, 2 ) . '%' : $this->money( $row->shipping_rate );
						/* translators: 1: where a band starts, 2: its price */
						$parts[] = sprintf( __( 'from %1$s: %2$s', 'wp-easycart' ), $from, $price );
					}
				}
				$out[] = array(
					'name' => ( $zone > 0 && isset( $names[ $zone ] ) ) ? $names[ $zone ] : __( 'Everywhere else', 'wp-easycart' ),
					'text' => implode( ' · ', $parts ),
				);
			}
			return $out;
		}

		/**
		 * Live rates' sources ( D3 ): the carriers for the store's country, Royal Mail, Shippo and ShipStation, each with what it needs.
		 *
		 * @param array $ways    ways().
		 * @param array $current current_ways().
		 */
		private function print_sources( $ways, $current ) {
			$state = $this->state();
			$flags = array_flip( self::CARRIER_FLAGS );
			?>
			<section class="ecsu-card" id="ecsu_ship_sources" aria-labelledby="ecsu_ship_sources_title">
				<div class="ecsu-card-head">
					<h2 id="ecsu_ship_sources_title"><?php esc_html_e( 'Where do live prices come from?', 'wp-easycart' ); ?></h2>
					<p><?php esc_html_e( 'Checkout shows every source’s rates together, each cart priced when the shopper gives an address.', 'wp-easycart' ); ?></p>
				</div>
				<ul class="ecsp-sources">
					<?php foreach ( $this->carriers_for( $this->store_country() ) as $key => $name ) : ?>
						<?php
						$ready    = class_exists( 'ec_live_shipping' ) && method_exists( 'ec_live_shipping', 'carrier_is_set_up' ) && ec_live_shipping::carrier_is_set_up( $key );
						$services = isset( $flags[ $name ] ) ? count( $this->rows_of( $flags[ $name ] ) ) : 0;
						?>
						<li class="ecsp-source">
							<span class="ecsp-source-text"><b><?php echo esc_html( $name ); ?></b>
								<span>
								<?php
								if ( ! $ready ) {
									esc_html_e( 'Not connected, so it isn’t asked for prices.', 'wp-easycart' );
								} elseif ( $services ) {
									/* translators: %s: number of services */
									echo esc_html( sprintf( _n( 'Connected. %s service offered at checkout.', 'Connected. %s services offered at checkout.', $services, 'wp-easycart' ), number_format_i18n( $services ) ) );
								} else {
									esc_html_e( 'Connected. Pick the services checkout offers on Rates.', 'wp-easycart' );
								}
								?>
								</span>
							</span>
							<span class="ecsu-chip <?php echo $ready ? 'is-ready' : 'is-off'; ?>"><?php echo esc_html( $ready ? __( 'Connected', 'wp-easycart' ) : __( 'Not connected', 'wp-easycart' ) ); ?></span>
							<?php if ( $ready ) : ?>
								<a class="ecv2-btn" href="<?php echo esc_url( self::rates_url() ); ?>"><?php esc_html_e( 'Pick services', 'wp-easycart' ); ?></a>
							<?php else : ?>
								<?php /* translators: %s: carrier */ ?>
								<a class="ecv2-btn" href="<?php echo esc_url( ( class_exists( 'wp_easycart_admin_setup_carriers' ) ? wp_easycart_admin_setup_carriers::page_url() . '#ecsc_carrier_' . $key : self::all_url( 'carriers' ) ) ); ?>"><?php echo esc_html( sprintf( __( 'Connect %s', 'wp-easycart' ), $name ) ); ?></a>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
					<?php if ( isset( $ways['royalmail'] ) ) : ?>
						<?php $rm_lock = $this->way_lock( $ways['royalmail'] ); ?>
						<li class="ecsp-source">
							<?php $this->switch_row( 'ec_option_royalmail_enable', __( 'Royal Mail', 'wp-easycart' ), __( 'Royal Mail’s published prices for each parcel. No account needed.', 'wp-easycart' ), '' !== $rm_lock ? __( 'Needs a newer WP EasyCart PRO.', 'wp-easycart' ) : '' ); ?>
							<a class="ecsu-link" href="<?php echo esc_url( self::all_url( 'royal-mail' ) ); ?>"><?php esc_html_e( 'Royal Mail settings', 'wp-easycart' ); ?></a>
						</li>
					<?php endif; ?>
					<?php foreach ( array( 'shippo', 'shipstation' ) as $key ) : ?>
						<?php
						if ( ! isset( $ways[ $key ] ) ) {
							continue;
						}
						$way    = $ways[ $key ];
						$lock   = $this->way_lock( $way );
						$quotes = isset( $state['providers'][ $key ] );
						?>
						<li class="ecsp-source">
							<span class="ecsp-source-text"><b><?php echo esc_html( $way['title'] ); ?></b> <span class="ecsu-plan"><?php echo esc_html( $this->plan_words( 'premium' ) ); ?></span>
								<span>
								<?php
								if ( '' !== $lock ) {
									echo esc_html( $way['desc'] );
								} elseif ( $quotes ) {
									/* translators: %s: extension name */
									echo esc_html( sprintf( __( 'Quoting at checkout. Its services are picked on %s’s page.', 'wp-easycart' ), $way['title'] ) );
								} else {
									/* translators: %s: extension name */
									echo esc_html( sprintf( __( 'Installed, not quoting at checkout yet. Switch its rates on in %s.', 'wp-easycart' ), $way['title'] ) );
								}
								?>
								</span>
							</span>
							<?php if ( '' === $lock ) : ?>
								<span class="ecsu-chip <?php echo $quotes ? 'is-ready' : 'is-off'; ?>"><?php echo esc_html( $quotes ? __( 'Quoting', 'wp-easycart' ) : __( 'Not quoting', 'wp-easycart' ) ); ?></span>
								<?php /* translators: %s: extension name */ ?>
								<a class="ecv2-btn" href="<?php echo esc_url( wp_easycart_admin_extensions::url( $way['extension'] ) ); ?>"><?php echo esc_html( sprintf( __( 'Open %s', 'wp-easycart' ), $way['title'] ) ); ?></a>
							<?php else : ?>
								<?php /* translators: %s: extension name */ ?>
								<a class="ecsu-link" href="<?php echo esc_url( class_exists( 'wp_easycart_admin_extensions' ) ? wp_easycart_admin_extensions::url() . '#ecext-' . $way['extension'] : admin_url( 'admin.php?page=wp-easycart-extensions' ) ); ?>"><?php echo esc_html( 'activate' === $lock ? sprintf( __( 'Turn on %s', 'wp-easycart' ), $way['title'] ) : sprintf( __( 'Get %s', 'wp-easycart' ), $way['title'] ) ); ?></a>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="ecsu-row-line"><a class="ecsu-link" href="<?php echo esc_url( self::all_url( 'carriers' ) ); ?>"><?php esc_html_e( 'Carrier accounts', 'wp-easycart' ); ?></a> · <a class="ecsu-link" href="<?php echo esc_url( self::rates_url() ); ?>"><?php esc_html_e( 'Services on Rates', 'wp-easycart' ); ?></a></p>
			</section>
			<?php
		}

		/**
		 * What checkout offers beside the rates: pickup, the estimate, billing address only, subscriptions, delivery days, the
		 * handling fee and the express surcharge ( each only for the way that uses it ).
		 *
		 * @param string $main main_way().
		 */
		private function print_checkout_card( $main ) {
			$state = $this->state();
			?>
			<section class="ecsu-card" id="ecsu_ship_checkout" aria-labelledby="ecsu_ship_checkout_title">
				<div class="ecsu-card-head">
					<h2 id="ecsu_ship_checkout_title"><?php esc_html_e( 'At checkout', 'wp-easycart' ); ?></h2>
				</div>
				<div class="ecsp-switches">
					<?php $this->switch_row( 'ec_option_add_local_pickup', __( 'Offer free local pickup', 'wp-easycart' ), __( 'A no-cost pickup choice next to your shipping rates.', 'wp-easycart' ) ); ?>
					<?php $this->switch_row( 'ec_option_hide_shipping_rate_page1', __( 'Hide rates until an address is entered', 'wp-easycart' ), __( 'The cart page and the first checkout step leave shipping out of the total until a rate is chosen.', 'wp-easycart' ) ); ?>
					<?php $this->switch_row( 'ec_option_ship_to_billing_global', __( 'Ship to the billing address only', 'wp-easycart' ), __( 'No separate shipping address form.', 'wp-easycart' ) ); ?>
					<?php $this->switch_row( 'ec_option_collect_shipping_for_subscriptions', __( 'Charge shipping on subscriptions', 'wp-easycart' ), __( 'For subscription products that ship.', 'wp-easycart' ) ); ?>
					<?php if ( 'live' === $main ) : ?>
						<?php $this->switch_row( 'ec_option_show_delivery_days_live_shipping', __( 'Show estimated delivery days', 'wp-easycart' ), __( 'Beside each live rate, when the carrier gives them.', 'wp-easycart' ) ); ?>
					<?php endif; ?>
				</div>
				<?php
				if ( 'live' === $main ) {
					$this->print_live_rate_missing();
				}
				?>
				<div class="ecsp-amounts">
					<label class="ecsp-amount" for="ecsp_handling" data-ecsu-key="shipping_handling_rate"><span><?php esc_html_e( 'Handling fee', 'wp-easycart' ); ?></span>
						<?php echo $this->money_field( 'ecsp_handling', $state['handling'] > 0 ? $state['handling'] : '', __( 'Handling fee', 'wp-easycart' ), '0.00', '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in money_field(). ?>
						<small><?php esc_html_e( 'Added to every shipping rate, free ones too. Leave empty for none.', 'wp-easycart' ); ?></small>
					</label>
					<?php if ( 'own' === $main && in_array( $state['method'], array( 'price', 'weight', 'quantity', 'percentage' ), true ) ) : ?>
						<?php $express = class_exists( 'ec_setting' ) && isset( $GLOBALS['ec_setting'] ) && is_object( $GLOBALS['ec_setting'] ) ? (float) $GLOBALS['ec_setting']->get_setting( 'shipping_expedite_rate' ) : 0.0; ?>
						<label class="ecsp-amount" for="ecsp_express" data-ecsu-key="shipping_expedite_rate"><span><?php esc_html_e( 'Express surcharge', 'wp-easycart' ); ?></span>
							<?php echo $this->money_field( 'ecsp_express', $express > 0 ? $express : '', __( 'Express surcharge', 'wp-easycart' ), '0.00', '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in money_field(). ?>
							<small><?php esc_html_e( 'Offers Express at the standard rate plus this. Leave empty for no Express choice.', 'wp-easycart' ); ?></small>
						</label>
					<?php endif; ?>
				</div>
			</section>
			<?php
		}

		/**
		 * What checkout does when no carrier prices an address ( 6.0.8, #841 ): ask the shopper to check it, charge a backup rate, or let
		 * the order through with free shipping ( what checkout did before 6.0.8 ). Saved through do=set ( SET_KEYS ).
		 */
		private function print_live_rate_missing() {
			$mode    = (string) get_option( 'ec_option_live_rate_missing', 'stop' );
			$mode    = in_array( $mode, self::LIVE_RATE_MISSING, true ) ? $mode : 'stop';
			$amount  = max( 0, (float) get_option( 'ec_option_live_rate_backup_rate', 0 ) );
			$label   = (string) get_option( 'ec_option_live_rate_backup_label', '' );
			$choices = array(
				'stop'   => array( __( 'Ask the shopper to check the address', 'wp-easycart' ), __( 'Checkout says something is wrong with the address and takes no order until a carrier prices it.', 'wp-easycart' ) ),
				'backup' => array( __( 'Charge a backup rate', 'wp-easycart' ), __( 'Shoppers see one shipping choice at an amount you set, so orders keep coming in while a carrier is down.', 'wp-easycart' ) ),
				'free'   => array( __( 'Let the order through with free shipping', 'wp-easycart' ), __( 'The order is placed with no shipping charge. You pay the postage.', 'wp-easycart' ) ),
			);
			?>
			<div class="ecsp-fallback" id="ecsp_fallback" data-ecsu-key="ec_option_live_rate_missing ec_option_live_rate_backup_rate ec_option_live_rate_backup_label">
				<p class="ecsp-fallback-title" id="ecsp_fallback_title"><b><?php esc_html_e( 'When no carrier can price an address', 'wp-easycart' ); ?></b>
					<span id="ecsp_fallback_hint"><?php esc_html_e( 'For example a missing or wrong ZIP code, or a carrier that is down.', 'wp-easycart' ); ?></span>
				</p>
				<div class="ecrt-rule-choices" role="radiogroup" aria-labelledby="ecsp_fallback_title">
					<?php foreach ( $choices as $value => $words ) : ?>
						<button type="button" class="ecrt-rule-choice<?php echo $mode === $value ? ' is-on' : ''; ?>" role="radio" aria-checked="<?php echo $mode === $value ? 'true' : 'false'; ?>" tabindex="<?php echo $mode === $value ? '0' : '-1'; ?>" data-ecsu-set="ec_option_live_rate_missing" data-ecsu-value="<?php echo esc_attr( $value ); ?>">
							<span class="ecrt-radio" aria-hidden="true"></span>
							<span class="ecrt-rule-text">
								<b><?php echo esc_html( $words[0] ); ?></b>
								<span><?php echo esc_html( $words[1] ); ?></span>
							</span>
						</button>
					<?php endforeach; ?>
				</div>
				<div class="ecsp-amounts ecsp-fallback-backup" data-ecsu-when="ec_option_live_rate_missing=backup"<?php echo 'backup' === $mode ? '' : ' hidden'; ?>>
					<label class="ecsp-amount" for="ecsp_backup_rate" data-ecsu-key="ec_option_live_rate_backup_rate"><span><?php esc_html_e( 'Backup rate', 'wp-easycart' ); ?></span>
						<?php echo $this->money_field( 'ecsp_backup_rate', $amount, __( 'Backup rate', 'wp-easycart' ), '0.00', '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in money_field(). ?>
						<small><?php esc_html_e( 'Your handling fee is added to it.', 'wp-easycart' ); ?></small>
					</label>
					<label class="ecsp-amount" for="ecsp_backup_label" data-ecsu-key="ec_option_live_rate_backup_label"><span><?php esc_html_e( 'Name at checkout', 'wp-easycart' ); ?></span>
						<input type="text" class="ecsu-in" id="ecsp_backup_label" data-ecsu-set="ec_option_live_rate_backup_label" value="<?php echo esc_attr( $label ); ?>" placeholder="<?php echo esc_attr( wp_easycart_language()->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_standard' ) ); ?>" autocomplete="off">
						<small><?php esc_html_e( 'Leave empty for your store’s Standard Shipping wording.', 'wp-easycart' ); ?></small>
					</label>
				</div>
			</div>
			<?php
		}

		/** Weights and sizes: the units, the default weight, and products that ship without a weight. */
		private function print_weights_card() {
			$needs   = $this->needs_weights();
			$missing = $this->products_without_weight();
			$units   = ( class_exists( 'wp_easycart_packages' ) && method_exists( 'wp_easycart_packages', 'units' ) ) ? wp_easycart_packages::units() : array( 'weight' => 'lb' );
			$size    = get_option( 'ec_option_enable_metric_unit_display' ) ? __( 'centimetres', 'wp-easycart' ) : __( 'inches', 'wp-easycart' );
			$unit    = array(
				'lb' => __( 'pounds', 'wp-easycart' ),
				'kg' => __( 'kilograms', 'wp-easycart' ),
				'oz' => __( 'ounces', 'wp-easycart' ),
				'g'  => __( 'grams', 'wp-easycart' ),
			);
			?>
			<section class="ecsu-card" id="ecsu_ship_weights" aria-labelledby="ecsu_ship_weights_title">
				<div class="ecsu-card-head">
					<h2 id="ecsu_ship_weights_title"><?php esc_html_e( 'Weights and sizes', 'wp-easycart' ); ?></h2>
					<p>
						<?php
						/* translators: 1: a weight unit, such as pounds, 2: a size unit, such as inches */
						echo esc_html( sprintf( __( 'Weights in %1$s, sizes in %2$s.', 'wp-easycart' ), isset( $unit[ $units['weight'] ] ) ? $unit[ $units['weight'] ] : $units['weight'], $size ) );
						?>
						<a class="ecsu-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=initial-setup' ) ); ?>"><?php esc_html_e( 'Change on Store details', 'wp-easycart' ); ?></a>
					</p>
				</div>
				<?php $step = $this->weights_step(); ?>
				<p class="ecsu-row-line ecsp-weights-line<?php echo ( 'warn' === $step['state'] && $needs ) ? ' is-warn' : ''; ?>" id="ecsu_step_weights">
					<?php echo esc_html( $step['text'] ); ?>
					<?php if ( ! $needs && $missing > 0 ) : ?>
						<?php esc_html_e( 'Your rates don’t read weights now, so this matters only for live rates and packing.', 'wp-easycart' ); ?>
					<?php endif; ?>
				</p>
				<?php echo $step['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in weights_step(). ?>
			</section>
			<?php
		}

		/**
		 * A switch that saves one Shipping settings field ( data-ecsu-set ).
		 *
		 * @param string $key      Field key.
		 * @param string $label    Label.
		 * @param string $tip      One line under it.
		 * @param string $disabled Why it can't be changed, '' when it can.
		 * @param bool   $default  Whether it is on before it is saved.
		 * @param bool   $shown    The state drawn, null for the saved one ( 6.0.7: a switch that can't apply yet is drawn off, its saved
		 *                         value kept ).
		 */
		public static function switch_row( $key, $label, $tip = '', $disabled = '', $default = false, $shown = null ) {
			$on = null === $shown ? (bool) get_option( $key, $default ? 1 : 0 ) : (bool) $shown;
			$id = 'ecsp_sw_' . $key;
			echo '<div class="ecpr-sw' . ( '' !== $disabled ? ' is-locked' : '' ) . '">';
			echo '<label class="ecst-toggle' . ( $on ? ' is-on' : '' ) . ( '' !== $disabled ? ' is-disabled' : '' ) . '"><input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" data-ecsu-set="' . esc_attr( $key ) . '"' . ( '' !== $tip || '' !== $disabled ? ' aria-describedby="' . esc_attr( $id . '_tip' ) . '"' : '' ) . checked( $on, true, false ) . disabled( '' !== $disabled, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
			echo '<span class="ecpr-sw-text"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			if ( '' !== $tip || '' !== $disabled ) {
				echo '<span class="ecpr-tip" id="' . esc_attr( $id . '_tip' ) . '">' . esc_html( '' !== $disabled ? $disabled : $tip ) . '</span>';
			}
			echo '</span></div>';
		}

		/**
		 * One way's card.
		 *
		 * @param array $way    Way.
		 * @param bool  $in_use The store uses it now.
		 */
		private function print_way( $way, $in_use ) {
			$lock  = $in_use ? '' : $this->way_lock( $way );
			$class = 'ecsu-way' . ( $in_use ? ' is-current' : '' ) . ( '' !== $lock ? ' is-locked' : '' );
			?>
			<div class="<?php echo esc_attr( $class ); ?>" role="listitem" data-way="<?php echo esc_attr( $way['key'] ); ?>">
				<div class="ecsu-way-head">
					<b class="ecsu-way-title"><?php echo esc_html( $way['title'] ); ?></b>
					<span class="ecsu-plan<?php echo '' === $way['plan'] ? ' is-free' : ''; ?>"><?php echo esc_html( $this->plan_words( $way['plan'] ) ); ?></span>
				</div>
				<p class="ecsu-way-desc"><?php echo esc_html( $way['desc'] ); ?></p>
				<div class="ecsu-way-foot">
					<?php if ( $in_use ) : ?>
						<span class="ecsu-chip is-ready"><?php esc_html_e( 'In use', 'wp-easycart' ); ?></span>
						<?php if ( '' !== $way['extension'] && class_exists( 'wp_easycart_admin_extensions' ) ) : ?>
							<a class="ecsu-link" href="<?php echo esc_url( wp_easycart_admin_extensions::url( $way['extension'] ) ); ?>"><?php /* translators: %s: extension name */ echo esc_html( sprintf( __( 'Open %s', 'wp-easycart' ), $way['title'] ) ); ?></a>
						<?php endif; ?>
					<?php elseif ( 'pro' === $lock ) : ?>
						<button type="button" class="ecv2-btn" onclick="<?php echo esc_attr( class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( $way['upsell'], 'live' ) : '' ); ?>"><?php echo esc_html( $this->pro_button_words() ); ?></button>
					<?php elseif ( 'update' === $lock ) : ?>
						<a class="ecv2-btn" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Update WP EasyCart PRO', 'wp-easycart' ); ?></a>
					<?php elseif ( 'get' === $lock || 'activate' === $lock ) : ?>
						<a class="ecv2-btn" href="<?php echo esc_url( class_exists( 'wp_easycart_admin_extensions' ) ? wp_easycart_admin_extensions::url() . '#ecext-' . $way['extension'] : admin_url( 'admin.php?page=wp-easycart-extensions' ) ); ?>"><?php /* translators: %s: extension name */ echo esc_html( 'get' === $lock ? sprintf( __( 'Get %s', 'wp-easycart' ), $way['title'] ) : sprintf( __( 'Turn on %s', 'wp-easycart' ), $way['title'] ) ); ?></a>
					<?php elseif ( '' !== $way['extension'] ) : ?>
						<a class="ecv2-btn ecv2-btn-primary" href="<?php echo esc_url( wp_easycart_admin_extensions::url( $way['extension'] ) ); ?>"><?php /* translators: %s: extension name */ echo esc_html( sprintf( __( 'Set up %s', 'wp-easycart' ), $way['title'] ) ); ?></a>
					<?php else : ?>
						<button type="button" class="ecv2-btn ecv2-btn-primary" data-ecsu-ship="way" data-value="<?php echo esc_attr( $way['key'] ); ?>"><?php esc_html_e( 'Use this', 'wp-easycart' ); ?></button>
					<?php endif; ?>
				</div>
			</div>
			<?php
		}

		/**
		 * The steps of a way, each a live check.
		 *
		 * @param string $way Way key.
		 * @return array
		 */
		public function steps( $way ) {
			$state = $this->state();
			$steps = array();
			switch ( $way ) {
				case 'none':
					return array();
				case 'own':
					$mode    = in_array( $state['method'], self::OWN_MODES, true ) ? $state['method'] : 'method';
					$steps[] = $this->step( 'mode', 'done', __( 'How rates are worked out', 'wp-easycart' ), '', $this->mode_pills( $mode ) );
					$rows    = $this->mode_rows( $mode );
					if ( 'method' === $mode ) {
						$text = $rows ? __( 'Shoppers pick one of these at checkout.', 'wp-easycart' ) : __( 'Checkout can’t offer shipping until there is a rate.', 'wp-easycart' );
					} else {
						$text = $rows ? __( 'The band an order falls in sets what it pays for shipping.', 'wp-easycart' ) : __( 'Checkout charges nothing for shipping until there is a band.', 'wp-easycart' );
					}
					$steps[] = $this->step( 'rates', $rows ? 'done' : 'todo', 'method' === $mode ? __( 'Rates shoppers pick from', 'wp-easycart' ) : __( 'Your price bands', 'wp-easycart' ), $text, $this->rates_html( $mode, $rows ) );
					if ( 'method' === $mode && $rows ) {
						$steps[] = $this->free_over_step( $rows );
					}
					if ( 'weight' === $mode ) {
						$steps[] = $this->weights_step();
					}
					break;
				case 'carriers':
					$cc     = $this->store_country();
					$set_up = array();
					$list   = '<ul class="ecsu-list">';
					foreach ( $this->carriers_for( $cc ) as $key => $name ) {
						$ready = class_exists( 'ec_live_shipping' ) && method_exists( 'ec_live_shipping', 'carrier_is_set_up' ) && ec_live_shipping::carrier_is_set_up( $key );
						if ( $ready ) {
							$set_up[] = $name;
						}
						$list .= '<li><b>' . esc_html( $name ) . '</b> <span class="ecsu-chip ' . ( $ready ? 'is-ready' : 'is-off' ) . '">' . esc_html( $ready ? __( 'Connected', 'wp-easycart' ) : __( 'Not connected', 'wp-easycart' ) ) . '</span></li>';
					}
					$list   .= '</ul><a class="ecv2-btn" href="' . esc_url( $this->settings_url( 'shipping-settings' ) . '#ecst-sec-carriers' ) . '">' . esc_html__( 'Open carrier accounts', 'wp-easycart' ) . '</a>';
					$steps[] = $this->step( 'connect', $set_up ? 'done' : 'todo', __( 'Connect a carrier account', 'wp-easycart' ), __( 'Only the carriers you use. With Shippo or ShipStation you need none of these.', 'wp-easycart' ), $list );
					$live    = $this->live_carriers();
					/* translators: %s: carriers */
					$steps[] = $this->step( 'services', $live ? 'done' : 'todo', __( 'Pick the services checkout offers', 'wp-easycart' ), $live ? sprintf( __( 'Services picked from %s.', 'wp-easycart' ), $this->join( $live ) ) : __( 'Pick Ground, Priority or the services you sell with.', 'wp-easycart' ), '<a class="ecv2-btn" href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=shipping-rates' ) ) . '">' . esc_html__( 'Open Shipping rates', 'wp-easycart' ) . '</a>' );
					$steps[] = $this->weights_step();
					break;
				case 'royalmail':
					$on      = (bool) get_option( 'ec_option_royalmail_enable' );
					$steps[] = $this->step( 'royalmail', $on ? 'done' : 'todo', __( 'Royal Mail prices at checkout', 'wp-easycart' ), $on ? __( 'On. Pick the services and the price list in its settings.', 'wp-easycart' ) : __( 'Switch Royal Mail on, then pick its services.', 'wp-easycart' ), '<a class="ecv2-btn" href="' . esc_url( $this->settings_url( 'shipping-settings' ) . '#ecst-sec-royal-mail' ) . '">' . esc_html__( 'Open Royal Mail settings', 'wp-easycart' ) . '</a>' );
					$steps[] = $this->weights_step();
					break;
				case 'fraktjakt':
					$steps[] = $this->step( 'fraktjakt', 'done', __( 'Your Fraktjakt account', 'wp-easycart' ), __( 'Its consignor ID and key, and where you ship from.', 'wp-easycart' ), '<a class="ecv2-btn" href="' . esc_url( $this->settings_url( 'shipping-settings' ) . '#ecst-sec-fraktjakt' ) . '">' . esc_html__( 'Open Fraktjakt settings', 'wp-easycart' ) . '</a>' );
					$steps[] = $this->weights_step();
					break;
				default:
					$ways = $this->ways();
					if ( isset( $ways[ $way ] ) && '' !== $ways[ $way ]['extension'] && class_exists( 'wp_easycart_admin_extensions' ) ) {
						$name   = $ways[ $way ]['title'];
						$active = wp_easycart_admin_extensions::is_active( $ways[ $way ]['extension'] );
						$live   = isset( $state['providers'][ $way ] );
						/* translators: %s: extension name */
						$steps[] = $this->step( 'extension', $active ? 'done' : 'todo', sprintf( __( '%s is installed and on', 'wp-easycart' ), $name ), '', '' );
						/* translators: %s: extension name */
						$steps[] = $this->step( 'connected', $live ? 'done' : 'todo', sprintf( __( 'Connect %s and pick the services checkout shows', 'wp-easycart' ), $name ), '', '<a class="ecv2-btn" href="' . esc_url( wp_easycart_admin_extensions::url( $ways[ $way ]['extension'] ) ) . '">' . esc_html( sprintf( /* translators: %s: extension name */ __( 'Open %s', 'wp-easycart' ), $name ) ) . '</a>' );
						$steps[] = $this->weights_step();
					}
			}
			/**
			 * The steps of a shipping way on Store setup › Shipping ( an extension answers its own way's ).
			 *
			 * @since 6.0.7
			 * @param array  $steps Steps: key, state ( done | todo | warn | optional ), title, text, html ( escaped ).
			 * @param string $way   Way key.
			 */
			return (array) apply_filters( 'wp_easycart_setup_shipping_steps', $steps, $way );
		}

		/**
		 * The own-rates mode as pills.
		 *
		 * @param string $mode Current mode.
		 * @return string
		 */
		private function mode_pills( $mode ) {
			$html = '<div class="ecsu-pills" role="radiogroup" aria-label="' . esc_attr__( 'How rates are worked out', 'wp-easycart' ) . '">';
			foreach ( $this->own_modes() as $key => $info ) {
				$html .= '<button type="button" role="radio" aria-checked="' . ( $key === $mode ? 'true' : 'false' ) . '" class="ecsu-pill' . ( $key === $mode ? ' is-on' : '' ) . '" data-ecsu-ship="mode" data-value="' . esc_attr( $key ) . '">' . esc_html( $info['title'] ) . '</button>';
			}
			return $html . '</div>';
		}

		/**
		 * The own-rates types: what each is called and an example in the store's money and weight unit ( 6.0.7, Matt: the types shown
		 * as cards with a drawing, not plain pills ).
		 *
		 * @return array mode => title, how ( for "Your own rates are worked out …" ), example
		 */
		public function own_modes() {
			$weight = class_exists( 'wp_easycart_shipping_test' ) ? wp_easycart_shipping_test::weight_text( 2 ) : '2';
			return array(
				'method'     => array(
					'title'   => __( 'Flat rates you name', 'wp-easycart' ),
					'how'     => __( 'as flat rates you name', 'wp-easycart' ),
					/* translators: 1: a price, 2: a price */
					'example' => sprintf( __( 'Shoppers pick one, such as Standard %1$s or Express %2$s.', 'wp-easycart' ), $this->money( 7.99 ), $this->money( 14.99 ) ),
				),
				'price'      => array(
					'title'   => __( 'By order total', 'wp-easycart' ),
					'how'     => __( 'by order total', 'wp-easycart' ),
					/* translators: 1: an order total, 2: a price, 3: a price */
					'example' => sprintf( __( 'Orders under %1$s pay %2$s, bigger orders pay %3$s.', 'wp-easycart' ), $this->money( 50 ), $this->money( 8 ), $this->money( 4 ) ),
				),
				'weight'     => array(
					'title'   => __( 'By weight', 'wp-easycart' ),
					'how'     => __( 'by weight', 'wp-easycart' ),
					/* translators: 1: a weight, such as 2 lb, 2: a price, 3: a price */
					'example' => sprintf( __( 'Up to %1$s pays %2$s, heavier orders pay %3$s.', 'wp-easycart' ), $weight, $this->money( 6 ), $this->money( 12 ) ),
				),
				'quantity'   => array(
					'title'   => __( 'By number of items', 'wp-easycart' ),
					'how'     => __( 'by number of items', 'wp-easycart' ),
					/* translators: 1: a price, 2: a price */
					'example' => sprintf( __( '1 or 2 items pay %1$s, 3 or more pay %2$s.', 'wp-easycart' ), $this->money( 5 ), $this->money( 9 ) ),
				),
				'percentage' => array(
					'title'   => __( 'A share of the total', 'wp-easycart' ),
					'how'     => __( 'as a share of the order total', 'wp-easycart' ),
					/* translators: %s: a share, such as 10% */
					'example' => sprintf( __( 'Shipping is a share of the order total, such as %s.', 'wp-easycart' ), number_format_i18n( 10 ) . '%' ),
				),
			);
		}

		/**
		 * The own-rates types as cards ( a radio group the page's quick clicks save, data-ecsu-ship="mode" ): a drawing, the title, an
		 * example, and whether its table has prices saved.
		 *
		 * @param string $mode Current mode.
		 * @return string
		 */
		private function mode_cards( $mode ) {
			$art  = array(
				'method'     => '<rect x="3" y="4" width="50" height="12" rx="3"/><path d="M9 10h20M41 10h6"/><rect x="3" y="20" width="50" height="12" rx="3"/><path d="M9 26h14M41 26h6"/>',
				'price'      => '<path d="M3 33h50"/><rect x="7" y="22" width="11" height="11" rx="1.5"/><rect x="22.5" y="14" width="11" height="19" rx="1.5"/><rect x="38" y="6" width="11" height="27" rx="1.5"/>',
				'weight'     => '<circle cx="28" cy="7.5" r="4"/><path d="M17 13h22l5 20H12z"/><path d="M23 24h10"/>',
				'quantity'   => '<rect x="9" y="19" width="14" height="14" rx="2"/><rect x="25" y="19" width="14" height="14" rx="2"/><rect x="17" y="4" width="14" height="14" rx="2"/><path d="M45 22v8M41 26h8"/>',
				'percentage' => '<circle cx="28" cy="18" r="14"/><path class="ecsp-mode-fill" d="M28 18V4a14 14 0 0 1 13.3 9.7z"/>',
			);
			$html = '<div class="ecsp-modes" role="radiogroup" aria-labelledby="ecsu_ship_own_title">';
			foreach ( $this->own_modes() as $key => $info ) {
				$on    = $key === $mode;
				$rows  = count( $this->mode_rows( $key ) );
				$bands = 'method' !== $key;
				if ( $on ) {
					/* translators: %s: number of prices */
					$state = $rows ? sprintf( $bands ? _n( 'In use · %s band', 'In use · %s bands', $rows, 'wp-easycart' ) : _n( 'In use · %s rate', 'In use · %s rates', $rows, 'wp-easycart' ), number_format_i18n( $rows ) ) : __( 'In use · no prices yet', 'wp-easycart' );
				} elseif ( $rows ) {
					/* translators: %s: number of prices */
					$state = sprintf( $bands ? _n( '%s band saved', '%s bands saved', $rows, 'wp-easycart' ) : _n( '%s rate saved', '%s rates saved', $rows, 'wp-easycart' ), number_format_i18n( $rows ) );
				} else {
					$state = __( 'No prices yet', 'wp-easycart' );
				}
				$html .= '<button type="button" role="radio" aria-checked="' . ( $on ? 'true' : 'false' ) . '" tabindex="' . ( $on ? '0' : '-1' ) . '" class="ecsp-mode' . ( $on ? ' is-on' : '' ) . '" data-ecsu-ship="mode" data-value="' . esc_attr( $key ) . '" aria-describedby="ecsp_mode_' . esc_attr( $key ) . '_ex">';
				$html .= '<span class="ecsp-mode-art" aria-hidden="true"><svg viewBox="0 0 56 36" width="56" height="36" focusable="false">' . $art[ $key ] . '</svg></span>';
				$html .= '<span class="ecsp-mode-text"><b>' . esc_html( $info['title'] ) . '</b><span id="ecsp_mode_' . esc_attr( $key ) . '_ex">' . esc_html( $info['example'] ) . '</span></span>';
				$html .= '<span class="ecsp-mode-state' . ( $on ? ' is-on' : '' ) . '">' . esc_html( $state ) . '</span>';
				$html .= '</button>';
			}
			return $html . '</div>';
		}

		/**
		 * The rates of a mode, or a way to start.
		 *
		 * @param string $mode Mode.
		 * @param array  $rows Its rows.
		 * @return string
		 */
		private function rates_html( $mode, $rows ) {
			$edit = '<a class="ecv2-btn' . ( $rows ? '' : ' ecsu-btn-quiet' ) . '" href="' . esc_url( self::rates_url() ) . '">' . esc_html( $rows ? __( 'Edit rates', 'wp-easycart' ) : __( 'Add rates', 'wp-easycart' ) ) . '</a>';
			if ( ! $rows ) {
				$starter = in_array( $mode, array( 'method', 'price', 'weight' ), true ) ? '<button type="button" class="ecv2-btn ecv2-btn-primary" data-ecsu-ship="starter">' . esc_html__( 'Add starter rates', 'wp-easycart' ) . '</button> ' : '';
				return '<div class="ecsu-actions">' . $starter . $edit . '</div>';
			}
			/* 6.0.7 ( Matt's review ): a small table by place, Everywhere else first, each rate's price in its own column and its free over line under its name. */
			$names = class_exists( 'wp_easycart_shipping_test' ) ? wp_easycart_shipping_test::zone_names() : array();
			$by    = array();
			foreach ( $rows as $row ) {
				$by[ (int) $row->zone_id ][] = $row;
			}
			ksort( $by );
			$bands = 'method' !== $mode;
			if ( $bands ) {
				foreach ( $by as $zone => $list ) {
					usort(
						$list,
						function ( $a, $b ) {
							return ( (float) $a->trigger_rate < (float) $b->trigger_rate ) ? -1 : 1;
						}
					);
					$by[ $zone ] = $list;
				}
			}
			$unit   = $this->weight_unit();
			$places = count( $by ) > 1;
			$shown  = 0;
			$html   = '<table class="ecsu-table ecsu-rates-table' . ( $places ? ' has-places' : '' ) . '"><thead><tr><th scope="col">' . esc_html( $bands ? __( 'Band', 'wp-easycart' ) : __( 'Rate', 'wp-easycart' ) ) . '</th><th scope="col" class="ecsu-rates-price">' . esc_html__( 'Shopper pays', 'wp-easycart' ) . '</th></tr></thead>';
			foreach ( $by as $zone => $list ) {
				$html .= '<tbody>';
				if ( $places ) {
					$place = ( $zone > 0 && isset( $names[ $zone ] ) ) ? $names[ $zone ] : ( $zone > 0 ? __( 'A shipping zone', 'wp-easycart' ) : __( 'Everywhere else', 'wp-easycart' ) );
					$html .= '<tr class="ecsu-rates-place"><th scope="rowgroup" colspan="2">' . esc_html( $place ) . '</th></tr>';
				}
				foreach ( $list as $row ) {
					if ( $shown >= 8 ) {
						break 2;
					}
					++$shown;
					$hint = '';
					if ( ! $bands ) {
						$left = $this->rate_label( $row );
						if ( (float) $row->free_shipping_at > 0 ) {
							/* translators: %s: an order total */
							$hint = sprintf( __( 'Free over %s', 'wp-easycart' ), $this->money( $row->free_shipping_at ) );
						}
					} elseif ( 'weight' === $mode ) {
						/* translators: 1: a weight, 2: weight unit */
						$left = sprintf( __( 'From %1$s %2$s', 'wp-easycart' ), number_format_i18n( (float) $row->trigger_rate, 2 ), $unit );
					} elseif ( 'quantity' === $mode ) {
						/* translators: %s: number of items */
						$left = sprintf( __( 'From %s items', 'wp-easycart' ), number_format_i18n( (float) $row->trigger_rate ) );
					} else {
						/* translators: %s: an order total */
						$left = sprintf( __( 'Orders from %s', 'wp-easycart' ), $this->money( $row->trigger_rate ) );
					}
					$right = ( 'percentage' === $mode ) ? number_format_i18n( (float) $row->shipping_rate, 2 ) . '%' : ( (float) $row->shipping_rate > 0 ? $this->money( $row->shipping_rate ) : __( 'Free', 'wp-easycart' ) );
					$html .= '<tr><td><span class="ecsu-rates-name">' . esc_html( $left ) . '</span>' . ( '' !== $hint ? '<span class="ecsu-rates-hint">' . esc_html( $hint ) . '</span>' : '' ) . '</td><td class="ecsu-rates-price">' . esc_html( $right ) . '</td></tr>';
				}
				$html .= '</tbody>';
			}
			$html .= '</table>';
			if ( ! $places ) {
				$zones = array_keys( $by );
				$zone  = (int) $zones[0];
				$place = ( $zone > 0 && isset( $names[ $zone ] ) ) ? $names[ $zone ] : '';
				/* translators: %s: a shipping zone */
				$where = '' !== $place ? sprintf( __( 'These rates are for %s only.', 'wp-easycart' ), $place ) : __( 'These rates are for everywhere you ship.', 'wp-easycart' );
			} elseif ( class_exists( 'wp_easycart_shipping_test' ) && 'only' === wp_easycart_shipping_test::zone_rule() ) {
				$where = __( 'A shopper in a place with rates of its own sees only those.', 'wp-easycart' );
			} else {
				$where = __( 'A shopper in a place with rates of its own sees those and the rates for everywhere else.', 'wp-easycart' );
			}
			$more = '';
			if ( count( $rows ) > $shown ) {
				/* translators: %s: number of rates */
				$more = '<span class="ecsu-more">' . esc_html( sprintf( _n( 'and %s more', 'and %s more', count( $rows ) - $shown, 'wp-easycart' ), number_format_i18n( count( $rows ) - $shown ) ) ) . '</span>';
			}
			return $html . '<div class="ecsu-actions">' . $edit . $more . '<span class="ecsu-more">' . esc_html( $where ) . '</span></div>';
		}

		/**
		 * The cheapest flat rate ( free shipping over an amount goes on it ).
		 *
		 * @param array $rows Method rows.
		 * @return object|null
		 */
		public function cheapest_rate( $rows ) {
			$best = null;
			foreach ( $rows as $row ) {
				if ( null === $best || (float) $row->shipping_rate < (float) $best->shipping_rate ) {
					$best = $row;
				}
			}
			return $best;
		}

		/**
		 * Free shipping over an amount: one box, on the cheapest rate.
		 *
		 * @param array $rows Method rows.
		 * @return array Step.
		 */
		private function free_over_step( $rows ) {
			$cheapest = $this->cheapest_rate( $rows );
			$amount   = $cheapest ? (float) $cheapest->free_shipping_at : 0;
			$label    = $cheapest ? $this->rate_label( $cheapest ) : '';
			/* translators: 1: rate name, 2: an order total */
			$text = $amount > 0 ? sprintf( __( '%1$s is free over %2$s.', 'wp-easycart' ), $label, $this->money( $amount ) ) : sprintf( __( 'Make %s free on orders over an amount.', 'wp-easycart' ), $label );
			$html = '<form class="ecsu-inline ecsu-field-line" data-ecsu-ship-form="free_over"><label for="ecsu_free_over">' . esc_html__( 'Free on orders over', 'wp-easycart' ) . '</label><span class="ecsu-field-line-in">' . $this->money_field( 'ecsu_free_over', $amount, __( 'Free on orders over', 'wp-easycart' ), __( 'No free shipping', 'wp-easycart' ), 'value' ) . '<button type="submit" class="ecv2-btn">' . esc_html__( 'Save', 'wp-easycart' ) . '</button></span></form>';
			if ( $amount > 0 ) {
				$html .= '<p class="ecsu-step-note ecsu-field-line-note">' . esc_html__( 'Leave it empty and save to stop free shipping.', 'wp-easycart' ) . '</p>';
			}
			return $this->step( 'free_over', $amount > 0 ? 'done' : 'optional', __( 'Free shipping over an amount', 'wp-easycart' ), $text, $html );
		}

		/**
		 * Product weights: the grid of products without one, and the default weight ( D8 ).
		 *
		 * @return array Step.
		 */
		private function weights_step() {
			$missing = $this->products_without_weight();
			$unit    = $this->weight_unit();
			$default = (float) get_option( 'ec_option_default_product_weight', 0 );
			$html    = '';
			if ( $missing > 0 ) {
				$html .= '<form class="ecsu-weights" data-ecsu-ship-form="weights"><table class="ecsu-table"><thead><tr><th scope="col">' . esc_html__( 'Product', 'wp-easycart' ) . '</th><th scope="col">' . esc_html__( 'Weight', 'wp-easycart' ) . '</th></tr></thead><tbody>';
				foreach ( $this->weightless_products( 8 ) as $product ) {
					$id    = (int) $product->product_id;
					$html .= '<tr><td><label for="ecsu_w_' . $id . '">' . esc_html( $product->title ) . '</label>' . ( '' !== (string) $product->model_number ? ' <small>' . esc_html( $product->model_number ) . '</small>' : '' ) . '</td><td><span class="ecsu-unit"><input type="text" inputmode="decimal" class="ecsu-in" id="ecsu_w_' . $id . '" name="w[' . $id . ']" placeholder="0"><span>' . esc_html( $unit ) . '</span></span></td></tr>';
				}
				$html .= '</tbody></table><div class="ecsu-actions"><button type="submit" class="ecv2-btn ecv2-btn-primary">' . esc_html__( 'Save weights', 'wp-easycart' ) . '</button>';
				if ( $missing > 8 ) {
					/* translators: %s: number of products */
					$html .= ' <span class="ecsu-more">' . esc_html( sprintf( __( 'Then the next ones. %s in all.', 'wp-easycart' ), number_format_i18n( $missing ) ) ) . '</span>';
				}
				$html .= '</div></form>';
			}
			/* translators: %s: weight unit */
			$html .= '<form class="ecsu-inline ecsu-default-weight" data-ecsu-ship-form="default_weight" data-ecsu-key="ec_option_default_product_weight"><label for="ecsu_default_weight">' . esc_html__( 'Products without a weight count as', 'wp-easycart' ) . '</label><span class="ecsu-unit"><input type="text" inputmode="decimal" class="ecsu-in" id="ecsu_default_weight" name="value" value="' . esc_attr( $default > 0 ? (string) $default : '' ) . '" placeholder="' . esc_attr__( 'Nothing', 'wp-easycart' ) . '"><span>' . esc_html( $unit ) . '</span></span><button type="submit" class="ecv2-btn">' . esc_html__( 'Save', 'wp-easycart' ) . '</button></form>';
			if ( 0 === $missing ) {
				$text = __( 'Every product that ships has a weight.', 'wp-easycart' );
			} elseif ( $default > 0 ) {
				/* translators: 1: number of products, 2: a weight with its unit */
				$text = sprintf( _n( '%1$s product has no weight of its own and counts as %2$s.', '%1$s products have no weight of their own and count as %2$s.', $missing, 'wp-easycart' ), number_format_i18n( $missing ), number_format_i18n( $default, 2 ) . ' ' . $unit );
			} else {
				/* translators: %s: number of products */
				$text = sprintf( _n( '%s product has no weight, so it is quoted as weighing nothing.', '%s products have no weight, so they are quoted as weighing nothing.', $missing, 'wp-easycart' ), number_format_i18n( $missing ) );
			}
			return $this->step( 'weights', ( 0 === $missing || $default > 0 ) ? 'done' : 'warn', __( 'Product weights', 'wp-easycart' ), $text, $html );
		}

		/**
		 * How the store buys labels ( 6.0.7 D11: on Carriers & labels, apart from what checkout charges ): each way with where it is
		 * set up.
		 */
		public function print_labels_list() {
			$cc      = $this->store_country();
			$options = array(
				'carrier'     => array(
					'title' => __( 'On the carrier’s website', 'wp-easycart' ),
					'desc'  => __( 'Works with any rates. Add the tracking number to the order when you ship it.', 'wp-easycart' ),
					'ext'   => '',
				),
				'shippo'      => array(
					'title' => 'Shippo',
					'desc'  => __( 'Labels for USPS, UPS, FedEx, DHL and more from the order screen. Its rates can show at checkout too.', 'wp-easycart' ),
					'ext'   => 'shippo',
				),
				'shipstation' => array(
					'title' => 'ShipStation',
					'desc'  => __( 'Paid orders go to ShipStation, and shipments and tracking come back.', 'wp-easycart' ),
					'ext'   => 'shipstation',
				),
				'stamps'      => array(
					'title' => 'Stamps.com',
					'desc'  => __( 'USPS, UPS, FedEx and DHL Express labels from your Stamps.com account, on the order screen. Works with any checkout rates.', 'wp-easycart' ),
					'ext'   => 'stamps',
					'only'  => array( 'US' ),
				),
			);
			?>
				<ul class="ecsu-label-list">
					<?php foreach ( $options as $key => $option ) : ?>
						<?php
						if ( ! empty( $option['only'] ) && '' !== $cc && ! in_array( $cc, $option['only'], true ) ) {
							continue;
						}
						$active = '' !== $option['ext'] && class_exists( 'wp_easycart_admin_extensions' ) && wp_easycart_admin_extensions::is_active( $option['ext'] );
						?>
						<li class="ecsu-label-item<?php echo $active ? ' is-current' : ''; ?>">
							<span class="ecsu-label-text"><b><?php echo esc_html( $option['title'] ); ?></b> 
							<?php
							if ( '' !== $option['ext'] ) :
								?>
								<span class="ecsu-plan"><?php echo esc_html( class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::badge( 'premium' ) : 'Premium' ); ?></span><?php endif; ?><span><?php echo esc_html( $option['desc'] ); ?></span></span>
							<?php if ( $active ) : ?>
								<a class="ecv2-btn" href="<?php echo esc_url( wp_easycart_admin_extensions::url( $option['ext'] ) ); ?>"><?php esc_html_e( 'Open', 'wp-easycart' ); ?></a>
							<?php elseif ( '' !== $option['ext'] ) : ?>
								<a class="ecsu-link" href="<?php echo esc_url( class_exists( 'wp_easycart_admin_extensions' ) ? wp_easycart_admin_extensions::url() . '#ecext-' . $option['ext'] : admin_url( 'admin.php?page=wp-easycart-extensions' ) ); ?>"><?php esc_html_e( 'Learn more', 'wp-easycart' ); ?></a>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php
		}

		/** Where the store ships, with Countries & Regions one click away. */
		private function print_ship_to() {
			global $wpdb;
			$count = (int) $wpdb->get_var( 'SELECT COUNT( id_cnt ) FROM ec_country WHERE ship_to_active = 1' );
			$names = 3 >= $count ? (array) $wpdb->get_col( 'SELECT name_cnt FROM ec_country WHERE ship_to_active = 1 ORDER BY sort_order ASC, name_cnt ASC LIMIT 3' ) : array();
			?>
			<section class="ecsu-card" id="ecsu_ship_to" aria-labelledby="ecsu_ship_to_title">
				<div class="ecsu-card-head">
					<h2 id="ecsu_ship_to_title"><?php esc_html_e( 'Where do you ship?', 'wp-easycart' ); ?></h2>
				</div>
				<p class="ecsu-row-line">
					<?php
					if ( 0 === $count ) {
						esc_html_e( 'No country is open for shipping, so nobody can check out with something that ships.', 'wp-easycart' );
					} elseif ( $names ) {
						/* translators: %s: countries */
						echo esc_html( sprintf( _n( 'You ship to %s.', 'You ship to %s.', $count, 'wp-easycart' ), $this->join( $names ) ) );
					} else {
						/* translators: %s: number of countries */
						echo esc_html( sprintf( _n( 'You ship to %s country.', 'You ship to %s countries.', $count, 'wp-easycart' ), number_format_i18n( $count ) ) );
					}
					?>
					<a class="ecsu-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=country' ) ); ?>"><?php esc_html_e( 'Change where you ship', 'wp-easycart' ); ?></a>
				</p>
			</section>
			<?php
		}

		/* ---- Preview ---- */

		/**
		 * Sample places to ship to, for the store's country.
		 *
		 * @return array list of array( label, country, state, zip )
		 */
		public function sample_places() {
			$cc     = $this->store_country();
			$places = array(
				'US' => array( array( 'New York, US', 'US', 'NY', '10001' ), array( 'Los Angeles, US', 'US', 'CA', '90001' ), array( 'Toronto, Canada', 'CA', 'ON', 'M5V 2T6' ) ),
				'CA' => array( array( 'Toronto, Canada', 'CA', 'ON', 'M5V 2T6' ), array( 'Vancouver, Canada', 'CA', 'BC', 'V6B 1A1' ), array( 'New York, US', 'US', 'NY', '10001' ) ),
				'GB' => array( array( 'Leeds, UK', 'GB', '', 'LS1 4AP' ), array( 'Belfast, UK', 'GB', '', 'BT1 5GS' ), array( 'Dublin, Ireland', 'IE', '', 'D02 X285' ) ),
				'AU' => array( array( 'Sydney, Australia', 'AU', 'NSW', '2000' ), array( 'Perth, Australia', 'AU', 'WA', '6000' ), array( 'Auckland, New Zealand', 'NZ', '', '1010' ) ),
				'DE' => array( array( 'Berlin, Germany', 'DE', '', '10115' ), array( 'Munich, Germany', 'DE', '', '80331' ), array( 'Vienna, Austria', 'AT', '', '1010' ) ),
			);
			if ( isset( $places[ $cc ] ) ) {
				$list = $places[ $cc ];
			} elseif ( '' !== $cc ) {
				$name = class_exists( 'wp_easycart_tax_setup' ) ? wp_easycart_tax_setup::country_name( $cc ) : $cc;
				$list = array( array( $name, $cc, '', '' ), array( 'New York, US', 'US', 'NY', '10001' ) );
			} else {
				$list = $places['US'];
			}
			$out = array();
			foreach ( $list as $place ) {
				$out[] = array(
					'label'   => $place[0],
					'country' => $place[1],
					'state'   => $place[2],
					'zip'     => $place[3],
				);
			}
			return $out;
		}

		/**
		 * The test bench ( D8 ): a cart ( products, or a total, weight and items ) and an address, priced as checkout prices them, each
		 * rate with how it was worked out; then the store's saved test carts, run again after every change.
		 */
		public function render_preview() {
			$state = $this->state();
			if ( ! $state['on'] ) {
				return;
			}
			$places = $this->sample_places();
			$first  = $places ? $places[0] : array( 'country' => $this->store_country(), 'state' => '', 'zip' => '' );
			$unit   = $this->weight_unit();
			$live   = 'live' === $state['method'];
			?>
			<div class="ecsu-preview-head">
				<h2><?php esc_html_e( 'Test a cart', 'wp-easycart' ); ?></h2>
				<p class="ecsu-preview-note"><?php esc_html_e( 'Priced the way checkout prices it.', 'wp-easycart' ); ?></p>
			</div>
			<form class="ecsp-test" id="ecsp_test" data-live="<?php echo $live ? '1' : '0'; ?>" novalidate>
				<fieldset class="ecsp-test-cart">
					<legend><?php esc_html_e( 'The cart', 'wp-easycart' ); ?></legend>
					<div class="ecsp-seg" role="radiogroup" aria-label="<?php esc_attr_e( 'How to make the cart', 'wp-easycart' ); ?>">
						<button type="button" role="radio" aria-checked="true" data-ecsp-cart="describe"><?php esc_html_e( 'Describe it', 'wp-easycart' ); ?></button>
						<button type="button" role="radio" aria-checked="false" tabindex="-1" data-ecsp-cart="products"><?php esc_html_e( 'Pick products', 'wp-easycart' ); ?></button>
					</div>
					<div class="ecsp-test-describe" data-ecsp-part="describe">
						<label for="ecsp_test_total"><span><?php esc_html_e( 'Order total', 'wp-easycart' ); ?></span><?php echo $this->money_field( 'ecsp_test_total', 40, __( 'Order total', 'wp-easycart' ), '0.00', 'total' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in money_field(). ?></label>
						<label for="ecsp_test_weight"><span><?php esc_html_e( 'Weight', 'wp-easycart' ); ?></span><span class="ecsu-unit"><input type="text" inputmode="decimal" class="ecsu-in" id="ecsp_test_weight" name="weight" value="2"><span><?php echo esc_html( $unit ); ?></span></span></label>
						<label for="ecsp_test_items"><span><?php esc_html_e( 'Items', 'wp-easycart' ); ?></span><input type="text" inputmode="numeric" class="ecsu-in" id="ecsp_test_items" name="quantity" value="1"></label>
					</div>
					<div class="ecsp-test-products" data-ecsp-part="products" hidden>
						<label for="ecsp_test_q" class="ecsp-sr"><?php esc_html_e( 'Find a product', 'wp-easycart' ); ?></label>
						<input type="search" class="ecsu-in" id="ecsp_test_q" placeholder="<?php esc_attr_e( 'Find a product by name or SKU', 'wp-easycart' ); ?>" autocomplete="off" aria-controls="ecsp_test_found">
						<ul class="ecsp-found" id="ecsp_test_found" aria-label="<?php esc_attr_e( 'Products found', 'wp-easycart' ); ?>" hidden></ul>
						<ul class="ecsp-lines" id="ecsp_test_lines" aria-label="<?php esc_attr_e( 'In the cart', 'wp-easycart' ); ?>"></ul>
						<p class="ecsp-empty" id="ecsp_test_lines_empty"><?php esc_html_e( 'Nothing in the cart yet.', 'wp-easycart' ); ?></p>
					</div>
				</fieldset>
				<fieldset class="ecsp-test-place">
					<legend><?php esc_html_e( 'Ship to', 'wp-easycart' ); ?></legend>
					<label for="ecsp_test_country"><span><?php esc_html_e( 'Country', 'wp-easycart' ); ?></span>
						<select class="ecsu-in" id="ecsp_test_country" name="country">
							<?php foreach ( $this->ship_to_countries() as $code => $name ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>"<?php selected( $code, $first['country'] ); ?>><?php echo esc_html( $name ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label for="ecsp_test_state"><span><?php esc_html_e( 'State or region', 'wp-easycart' ); ?></span><input type="text" class="ecsu-in" id="ecsp_test_state" name="state" value="<?php echo esc_attr( $first['state'] ); ?>" autocomplete="off"></label>
					<label for="ecsp_test_zip"><span><?php esc_html_e( 'Postcode', 'wp-easycart' ); ?></span><input type="text" class="ecsu-in" id="ecsp_test_zip" name="zip" value="<?php echo esc_attr( $first['zip'] ); ?>" autocomplete="off"></label>
				</fieldset>
				<div class="ecsp-test-go">
					<button type="submit" class="ecv2-btn ecv2-btn-primary"><?php echo esc_html( $live ? __( 'Ask for live rates', 'wp-easycart' ) : __( 'Show rates', 'wp-easycart' ) ); ?></button>
					<?php if ( $live ) : ?>
						<small><?php esc_html_e( 'Asks each live source now. Shippo charges about 1¢ a quote.', 'wp-easycart' ); ?></small>
					<?php endif; ?>
				</div>
			</form>
			<div class="ecsp-test-out" id="ecsp_test_out" aria-live="polite"></div>
			<div class="ecsp-test-save" id="ecsp_test_save" hidden>
				<label for="ecsp_test_name" class="ecsp-sr"><?php esc_html_e( 'Name this test cart', 'wp-easycart' ); ?></label>
				<input type="text" class="ecsu-in" id="ecsp_test_name" placeholder="<?php esc_attr_e( 'Name it, or leave it to us', 'wp-easycart' ); ?>" maxlength="120">
				<button type="button" class="ecv2-btn" data-ecsp-save><?php esc_html_e( 'Save as a test cart', 'wp-easycart' ); ?></button>
			</div>
			<div class="ecsp-saved" id="ecsp_saved">
				<?php echo $this->saved_html( null ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in saved_html(). ?>
			</div>
			<?php
		}

		/**
		 * The saved test carts, with their last prices or a run's ( moved prices flagged ).
		 *
		 * @param array|null $runs wp_easycart_shipping_test::run_all(), or null for the prices last seen.
		 * @return string
		 */
		public function saved_html( $runs ) {
			if ( ! class_exists( 'wp_easycart_shipping_test' ) ) {
				return '';
			}
			$carts = wp_easycart_shipping_test::carts();
			$by    = array();
			foreach ( (array) $runs as $run ) {
				$by[ $run['id'] ] = $run;
			}
			$html = '<h3 class="ecsp-saved-title">' . esc_html__( 'Your test carts', 'wp-easycart' ) . '</h3>';
			if ( ! $carts ) {
				return $html . '<p class="ecsp-empty">' . esc_html__( 'Save a cart you test often. Your test carts run again after every change, and a price that moved is flagged.', 'wp-easycart' ) . '</p>';
			}
			$moved = 0;
			$html .= '<ul class="ecsp-saved-list">';
			foreach ( $carts as $cart ) {
				$run    = isset( $by[ $cart['id'] ] ) ? $by[ $cart['id'] ] : null;
				$text   = $run ? $run['after'] : ( isset( $cart['last']['text'] ) ? (string) $cart['last']['text'] : '' );
				$moves  = $run && $run['moved'];
				$moved += $moves ? 1 : 0;
				$html  .= '<li class="ecsp-saved-item' . ( $moves ? ' is-moved' : '' ) . '" data-id="' . esc_attr( $cart['id'] ) . '">';
				$html  .= '<span class="ecsp-saved-text"><b>' . esc_html( $cart['name'] ) . '</b><span>' . esc_html( $text ) . '</span>';
				if ( $moves ) {
					/* translators: %s: prices before the change */
					$html .= '<span class="ecsp-moved">' . esc_html( sprintf( __( 'Moved. It was %s', 'wp-easycart' ), $run['before'] ) ) . '</span>';
				}
				$html .= '</span><span class="ecsp-saved-act"><button type="button" class="ecsu-link" data-ecsp-load="' . esc_attr( $cart['id'] ) . '" data-cart="' . esc_attr( (string) wp_json_encode( $cart['cart'] ) ) . '" data-place="' . esc_attr( (string) wp_json_encode( $cart['place'] ) ) . '">' . esc_html__( 'Open', 'wp-easycart' ) . '</button>';
				/* translators: %s: a test cart's name */
				$html .= '<button type="button" class="ecsu-link" data-ecsp-remove="' . esc_attr( $cart['id'] ) . '" aria-label="' . esc_attr( sprintf( __( 'Remove %s', 'wp-easycart' ), $cart['name'] ) ) . '">' . esc_html__( 'Remove', 'wp-easycart' ) . '</button></span></li>';
			}
			$html .= '</ul>';
			if ( $moved > 0 ) {
				/* translators: %s: number of test carts */
				$html = '<p class="ecsp-moved-note" role="status">' . esc_html( sprintf( _n( 'A price moved for %s test cart.', 'Prices moved for %s test carts.', $moved, 'wp-easycart' ), number_format_i18n( $moved ) ) ) . '</p>' . $html;
			}
			return $html;
		}

		/**
		 * The countries shoppers can ship to, the store's own first.
		 *
		 * @return array code => name
		 */
		public function ship_to_countries() {
			global $wpdb;
			$rows = (array) $wpdb->get_results( 'SELECT iso2_cnt, name_cnt FROM ec_country WHERE ship_to_active = 1 ORDER BY sort_order ASC, name_cnt ASC' );
			$out  = array();
			$cc   = $this->store_country();
			foreach ( $rows as $row ) {
				if ( $row->iso2_cnt === $cc ) {
					$out = array( $row->iso2_cnt => $row->name_cnt ) + $out;
				} else {
					$out[ $row->iso2_cnt ] = $row->name_cnt;
				}
			}
			return $out;
		}

		/**
		 * What checkout offers for a sample order: ec_shipping's own rates, with the session's address put back after.
		 *
		 * @param array $args country, state, zip, subtotal, weight, quantity.
		 * @return array list of array( label, amount ( text ), id )
		 */
		public function preview( $args ) {
			if ( ! class_exists( 'ec_shipping' ) || ! isset( $GLOBALS['ec_cart_data'] ) || ! is_object( $GLOBALS['ec_cart_data'] ) ) {
				return array();
			}
			$args   = wp_parse_args(
				(array) $args,
				array(
					'country'  => '',
					'state'    => '',
					'zip'      => '',
					'subtotal' => 0,
					'weight'   => 0,
					'quantity' => 1,
				)
			);
			$data   = $GLOBALS['ec_cart_data']->cart_data;
			$fields = array( 'shipping_country', 'shipping_state', 'shipping_zip', 'estimate_shipping_country', 'estimate_shipping_state', 'estimate_shipping_zip', 'shipping_method', 'expedited_shipping' );
			$keep   = array();
			foreach ( $fields as $field ) {
				$keep[ $field ] = isset( $data->{$field} ) ? $data->{$field} : null;
			}
			$keep_discount                                 = isset( $GLOBALS['wpeasycart_current_coupon_discount'] ) ? $GLOBALS['wpeasycart_current_coupon_discount'] : null;
			$data->shipping_country                        = (string) $args['country'];
			$data->shipping_state                          = (string) $args['state'];
			$data->shipping_zip                            = (string) $args['zip'];
			$data->estimate_shipping_country               = (string) $args['country'];
			$data->estimate_shipping_state                 = (string) $args['state'];
			$data->estimate_shipping_zip                   = (string) $args['zip'];
			$data->shipping_method                         = '';
			$data->expedited_shipping                      = '';
			$GLOBALS['wpeasycart_current_coupon_discount'] = 0; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the storefront's own global, put back below.
			$out = array();
			try {
				$language = wp_easycart_language();
				$shipping = new ec_shipping( (float) $args['subtotal'], (float) $args['weight'], max( 1, (int) $args['quantity'] ), 'RADIO', false, 1, 1, 1, array() );
				foreach ( (array) $shipping->get_shipping_rate_data( $language->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_standard' ), $language->get_text( 'cart_estimate_shipping', 'cart_estimate_shipping_express' ), 1 ) as $rate ) {
					$out[] = array(
						'label'  => wp_strip_all_tags( (string) $rate->label ),
						'amount' => ( (float) $rate->amount > 0 ) ? $this->money( (float) $rate->amount ) : __( 'Free', 'wp-easycart' ),
						'id'     => (string) $rate->id,
					);
				}
			} catch ( Throwable $e ) {
				$out = array();
			}
			foreach ( $keep as $field => $value ) {
				$data->{$field} = $value;
			}
			$GLOBALS['wpeasycart_current_coupon_discount'] = $keep_discount; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back.
			return $out;
		}

		/* ---- Fine-tune, All settings, assets ---- */

		public function fine_tune() {
			$main = $this->main_way();
			$keys = array();
			if ( 'none' !== $main ) {
				$keys[] = ( 'own' === $main ) ? 'ec_option_static_ship_items_seperately' : 'ec_option_ship_items_seperately';
				if ( 'live' === $main ) {
					$keys[] = 'ec_option_live_override_always';
				}
				$keys[] = 'ec_option_free_shipping_covers_partners';
			}
			return array(
				'page'  => self::PAGE,
				'keys'  => $keys,
				'empty' => __( 'Nothing to fine-tune while shipping is off.', 'wp-easycart' ),
			);
		}

		public function all_settings() {
			return array(
				array(
					'label' => __( 'Carriers & labels', 'wp-easycart' ),
					'url'   => self::all_url(),
					'desc'  => __( 'Where parcels leave from, carrier accounts, Royal Mail, Fraktjakt, labels, boxes and delivery.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Rates', 'wp-easycart' ),
					'url'   => self::rates_url(),
					'desc'  => __( 'What each shipping choice costs, by place.', 'wp-easycart' ),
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
			/* Products' switches are this page's too. */
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $base . 'css/setup-products-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_shipping_v2_css', $base . 'css/setup-shipping-v2.css', array( 'wp_easycart_admin_setup_products_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_shipping_v2_js', $base . 'js/setup-shipping-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_admin_setup_shipping_v2_js',
				'ecsu_ship_vars',
				array(
					'unit' => $this->weight_unit(),
					'all'  => admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE . '&view=all' ),
					'carriers' => self::all_url(),
					'rates' => self::rates_url(),
					'i18n' => array(
						'saved'      => __( 'Saved.', 'wp-easycart' ),
						'checking'   => __( 'Working it out…', 'wp-easycart' ),
						'rates'      => __( 'Checkout offers', 'wp-easycart' ),
						'left_out'   => __( 'Left out', 'wp-easycart' ),
						'nothing'    => __( 'Nothing in the cart yet.', 'wp-easycart' ),
						'add'        => __( 'Add', 'wp-easycart' ),
						'remove'     => __( 'Remove', 'wp-easycart' ),
						/* translators: %s: product name */
						'quantity'   => __( 'Quantity of %s', 'wp-easycart' ),
						'none_found' => __( 'No product found.', 'wp-easycart' ),
						/* translators: %s: number of live quotes asked for */
						'quotes'     => __( '%s live quotes asked for.', 'wp-easycart' ),
						'removed'    => __( 'Test cart removed.', 'wp-easycart' ),
						'added'      => __( 'Test cart saved. It runs again after every change.', 'wp-easycart' ),
					),
				)
			);
		}

		/* ---- Saves ( AJAX ecv2_setup_shipping ) ---- */

		/** Register the page's AJAX and its history undo. */
		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_shipping', array( __CLASS__, 'ajax' ) );
			add_filter( 'wp_easycart_settings_history_undo_shipping_rates_added', array( __CLASS__, 'undo_rates_added' ), 10, 2 );
			add_filter( 'wp_easycart_settings_history_undo_shipping_rate', array( __CLASS__, 'undo_rate_field' ), 10, 2 );
			add_filter( 'wp_easycart_settings_history_undo_product_weight', array( __CLASS__, 'undo_product_weight' ), 10, 2 );
		}

		/**
		 * Set a declared Shipping settings field through the settings engine, noting it for the history.
		 *
		 * @param string $key   Field key.
		 * @param mixed  $value Clean value.
		 */
		private static function set_field( $key, $value ) {
			$field = wp_easycart_admin_settings_registry::field( 'shipping-settings', $key );
			if ( ! $field ) {
				return;
			}
			$field  = array_merge( $field, array( 'key' => $key ) );
			$before = wp_easycart_admin_settings_registry::value( $field );
			$text   = wp_easycart_admin_settings_registry::value_text( $field );
			wp_easycart_admin_settings_page_v2::apply_value( 'shipping-settings', $key, $value );
			wp_easycart_settings_history::note(
				array(
					'page'     => 'shipping-settings',
					'key'      => $key,
					'label'    => $field['label'],
					'old'      => $before,
					'new'      => $value,
					'old_text' => $text,
					'new_text' => wp_easycart_admin_settings_registry::value_text(
						array_merge(
							$field,
							array(
								'default' => $value,
								'current' => null,
							)
						)
					),
				)
			);
		}

		/* ---- The writes the page and the setup wizard share ( D14: one component, so they never disagree ) ---- */

		/**
		 * Use a way: what its "Use this" does. Ways an extension sets up, and ways the store's plan does not include, are refused. The caller
		 * commits the history batch with its own source ( setup-shipping, wizard ).
		 *
		 * @since 6.0.7
		 * @param string $way A ways() key.
		 * @return true|WP_Error
		 */
		public static function apply_way( $way ) {
			$area = new self();
			$ways = $area->ways();
			if ( ! isset( $ways[ $way ] ) || '' !== $ways[ $way ]['extension'] || '' !== $area->way_lock( $ways[ $way ] ) ) {
				return new WP_Error( 'wp_easycart_setup_way', __( 'That way can’t be chosen here.', 'wp-easycart' ) );
			}
			if ( 'none' === $way ) {
				self::set_field( 'ec_option_use_shipping', '0' );
			} else {
				self::set_field( 'ec_option_use_shipping', '1' );
				if ( 'own' === $way ) {
					$state = $area->state();
					$mode  = 'method';
					if ( in_array( $state['method'], self::OWN_MODES, true ) ) {
						$mode = $state['method'];
					} else {
						foreach ( self::OWN_MODES as $candidate ) {
							if ( $area->mode_rows( $candidate ) ) {
								$mode = $candidate; // the own rates the store set up before
								break;
							}
						}
					}
					self::set_field( 'ec_option_shipping_method', $mode );
				} elseif ( 'carriers' === $way ) {
					self::set_field( 'ec_option_shipping_method', 'live' );
				} elseif ( 'royalmail' === $way ) {
					self::set_field( 'ec_option_shipping_method', 'live' );
					self::set_field( 'ec_option_royalmail_enable', '1' );
				} elseif ( 'fraktjakt' === $way ) {
					self::set_field( 'ec_option_shipping_method', 'fraktjakt' );
				}
			}
			self::forget();
			return true;
		}

		/**
		 * How the store's own rates are worked out: method ( flat rates ), price ( order total ), weight, quantity, percentage.
		 *
		 * @since 6.0.7
		 * @param string $mode An OWN_MODES value.
		 * @return true|WP_Error
		 */
		public static function apply_mode( $mode ) {
			if ( ! in_array( $mode, self::OWN_MODES, true ) ) {
				return new WP_Error( 'wp_easycart_setup_mode', __( 'Unknown way to work out rates.', 'wp-easycart' ) );
			}
			self::set_field( 'ec_option_use_shipping', '1' );
			self::set_field( 'ec_option_shipping_method', $mode );
			self::forget();
			return true;
		}

		/**
		 * The starter rates of the mode in use ( the setup wizard's presets: three flat rates, or bands by total or weight ), only while it
		 * has none.
		 *
		 * @since 6.0.7
		 * @return true|WP_Error
		 */
		public static function add_starter() {
			global $wpdb;
			$area  = new self();
			$state = $area->state();
			$mode  = $state['method'];
			$map   = array(
				'method' => 'static',
				'price'  => 'price',
				'weight' => 'weight',
			);
			if ( ! isset( $map[ $mode ] ) || $area->mode_rows( $mode ) || ! function_exists( 'wp_easycart_admin_setup_wizard' ) ) {
				return new WP_Error( 'wp_easycart_setup_starter', __( 'Starter rates can only be added while there are none.', 'wp-easycart' ) );
			}
			$presets = wp_easycart_admin_setup_wizard()->get_shipping_presets();
			$ids     = array();
			$names   = array();
			foreach ( $presets[ $map[ $mode ] ]['rates'] as $rate ) {
				if ( 'method' === $mode ) {
					$wpdb->insert(
						'ec_shippingrate',
						array(
							'is_method_based' => 1,
							'shipping_label'  => $rate['shipping_label'],
							'shipping_rate'   => $rate['shipping_rate'],
							'shipping_order'  => $rate['shipping_order'],
						),
						array( '%d', '%s', '%s', '%d' )
					);
					$names[] = $rate['shipping_label'] . ' ' . $area->money( $rate['shipping_rate'] );
				} else {
					$wpdb->insert(
						'ec_shippingrate',
						array(
							'is_' . $mode . '_based' => 1,
							'trigger_rate'  => $rate['trigger_rate'],
							'shipping_rate' => $rate['shipping_rate'],
						),
						array( '%d', '%s', '%s' )
					);
					$names[] = $area->money( $rate['shipping_rate'] );
				}
				$ids[] = (int) $wpdb->insert_id;
			}
			self::rates_changed();
			wp_easycart_settings_history::note(
				array(
					'kind'     => 'shipping_rates_added',
					'key'      => 'rates:' . implode( ',', $ids ),
					'label'    => __( 'Starter shipping rates', 'wp-easycart' ),
					'old'      => '',
					'new'      => implode( ',', $ids ),
					'old_text' => __( 'none', 'wp-easycart' ),
					'new_text' => implode( ', ', $names ),
				)
			);
			self::forget();
			return true;
		}

		/**
		 * Free shipping over an amount, on the cheapest flat rate ( 0 takes it off ). The caller commits the history batch.
		 *
		 * @since 6.0.7
		 * @param float $value Amount, already parsed ( parse_money() ).
		 * @return true|WP_Error
		 */
		public static function set_free_over( $value ) {
			global $wpdb;
			$area     = new self();
			$cheapest = $area->cheapest_rate( $area->mode_rows( 'method' ) );
			if ( ! $cheapest ) {
				return new WP_Error( 'wp_easycart_setup_free_over', __( 'There is no flat rate to make free.', 'wp-easycart' ) );
			}
			$new = (float) $value > 0 ? round( (float) $value, 3 ) : -1;
			$wpdb->update( 'ec_shippingrate', array( 'free_shipping_at' => $new ), array( 'shippingrate_id' => (int) $cheapest->shippingrate_id ), array( '%f' ), array( '%d' ) );
			self::rates_changed();
			wp_easycart_settings_history::note(
				array(
					'kind'     => 'shipping_rate',
					'key'      => 'rate:' . (int) $cheapest->shippingrate_id . ':free_shipping_at',
					/* translators: %s: rate name */
					'label'    => sprintf( __( 'Free shipping over ( %s )', 'wp-easycart' ), $area->rate_label( $cheapest ) ),
					'old'      => (string) (float) $cheapest->free_shipping_at,
					'new'      => (string) (float) $new,
					'old_text' => (float) $cheapest->free_shipping_at > 0 ? $area->money( $cheapest->free_shipping_at ) : __( 'none', 'wp-easycart' ),
					'new_text' => $new > 0 ? $area->money( $new ) : __( 'none', 'wp-easycart' ),
				)
			);
			self::forget();
			return true;
		}

		/** Every write on the page ( do = way | mode | starter | free_over | weights | default_weight | preview ). */
		public static function ajax() {
			ecv2_setup_guard();
			$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$area = new self();
			global $wpdb;
			switch ( $do ) {
				case 'preview':
					$rates = $area->preview(
						array(
							'country'  => isset( $_POST['country'] ) ? strtoupper( sanitize_key( wp_unslash( $_POST['country'] ) ) ) : '',
							'state'    => isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '',
							'zip'      => isset( $_POST['zip'] ) ? sanitize_text_field( wp_unslash( $_POST['zip'] ) ) : '',
							'subtotal' => isset( $_POST['subtotal'] ) ? (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['subtotal'] ) ) ) : 0,
							'weight'   => isset( $_POST['weight'] ) ? (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['weight'] ) ) ) : 0,
							'quantity' => isset( $_POST['quantity'] ) ? (int) $_POST['quantity'] : 1,
						)
					);
					wp_send_json_success( array( 'rates' => $rates ) );
					break;
				case 'way':
					$done = self::apply_way( isset( $_POST['value'] ) ? sanitize_key( wp_unslash( $_POST['value'] ) ) : '' );
					if ( is_wp_error( $done ) ) {
						wp_send_json_error( array( 'message' => $done->get_error_message() ) );
					}
					break;
				case 'mode':
					$done = self::apply_mode( isset( $_POST['value'] ) ? sanitize_key( wp_unslash( $_POST['value'] ) ) : '' );
					if ( is_wp_error( $done ) ) {
						wp_send_json_error( array( 'message' => $done->get_error_message() ) );
					}
					break;
				case 'starter':
					$done = self::add_starter();
					if ( is_wp_error( $done ) ) {
						wp_send_json_error( array( 'message' => $done->get_error_message() ) );
					}
					break;
				case 'free_over':
					$value = isset( $_POST['value'] ) ? self::parse_money( sanitize_text_field( wp_unslash( $_POST['value'] ) ) ) : 0.0;
					if ( null === $value ) {
						wp_send_json_error( array( 'message' => __( 'Enter an amount, such as 50.00, or leave it empty.', 'wp-easycart' ) ) );
					}
					$done = self::set_free_over( $value );
					if ( is_wp_error( $done ) ) {
						wp_send_json_error( array( 'message' => $done->get_error_message() ) );
					}
					break;
				case 'weights':
					$weights = isset( $_POST['w'] ) && is_array( $_POST['w'] ) ? wp_unslash( $_POST['w'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each key is cast to int and each value cleaned below.
					$count   = 0;
					foreach ( $weights as $id => $raw ) {
						$id    = (int) $id;
						$value = function_exists( 'ecv2_product_weight_value' ) ? (float) ecv2_product_weight_value( $raw ) : max( 0, (float) $raw );
						if ( $id <= 0 || $value <= 0 ) {
							continue;
						}
						if ( class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::is_locked( $id, 'weight' ) ) {
							continue; // a weight Square or a fulfillment partner manages
						}
						$row = $wpdb->get_row( $wpdb->prepare( 'SELECT title, weight, model_number FROM ec_product WHERE product_id = %d', $id ) );
						if ( ! $row ) {
							continue;
						}
						$wpdb->update( 'ec_product', array( 'weight' => $value ), array( 'product_id' => $id ), array( '%f' ), array( '%d' ) );
						if ( class_exists( 'wp_easycart_product_writer' ) ) {
							wp_easycart_product_writer::updated( $id );
						} else {
							do_action( 'wpeasycart_product_updated', $id, (string) $row->model_number );
						}
						wp_easycart_settings_history::note(
							array(
								'kind'     => 'product_weight',
								'key'      => 'product:' . $id,
								/* translators: %s: product name */
								'label'    => sprintf( __( 'Weight of %s', 'wp-easycart' ), $row->title ),
								'old'      => (string) (float) $row->weight,
								'new'      => (string) $value,
								'old_text' => number_format_i18n( (float) $row->weight, 2 ),
								'new_text' => number_format_i18n( $value, 2 ) . ' ' . $area->weight_unit(),
							)
						);
						++$count;
					}
					if ( class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
						ec_db::product_cache_changed();
					}
					if ( 0 === $count ) {
						wp_send_json_error( array( 'message' => __( 'Type a weight above 0 for at least one product.', 'wp-easycart' ) ) );
					}
					break;
				case 'default_weight':
					$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
					$value = ( '' === trim( $value ) ) ? '' : ( function_exists( 'ecv2_product_weight_value' ) ? ecv2_product_weight_value( $value ) : (string) max( 0, (float) $value ) );
					self::set_field( 'ec_option_default_product_weight', ( '' === $value || (float) $value <= 0 ) ? '' : $value );
					break;
				case 'set':
					$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
					$raw = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
					if ( ! isset( self::SET_KEYS[ $key ] ) ) {
						wp_send_json_error( array( 'message' => __( 'That setting can’t be changed here.', 'wp-easycart' ) ) );
					}
					if ( 'money' === self::SET_KEYS[ $key ] ) {
						$money = self::parse_money( $raw );
						if ( null === $money ) {
							wp_send_json_error( array( 'message' => __( 'Enter an amount, such as 5.00, or leave it empty.', 'wp-easycart' ) ) );
						}
						$raw = (string) $money;
					} elseif ( 'choice' === self::SET_KEYS[ $key ] ) {
						if ( ! in_array( $raw, self::LIVE_RATE_MISSING, true ) ) {
							wp_send_json_error( array( 'message' => __( 'That choice isn’t one of these.', 'wp-easycart' ) ) );
						}
					} elseif ( 'text' === self::SET_KEYS[ $key ] ) {
						$raw = trim( $raw );
					} else {
						$raw = '1' === $raw ? '1' : '0';
					}
					$done = self::save_field( self::PAGE, $key, $raw );
					if ( is_wp_error( $done ) ) {
						wp_send_json_error( array( 'message' => $done->get_error_message() ) );
					}
					break;
				case 'products':
					$q    = isset( $_POST['q'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['q'] ) ) ) : '';
					$like = '%' . $wpdb->esc_like( $q ) . '%';
					$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, title, model_number, price, weight, is_shippable FROM ec_product WHERE activate_in_store = 1 AND ( title LIKE %s OR model_number LIKE %s )' . self::drafts_sql() . ' ORDER BY title ASC LIMIT 8', $like, $like ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL.
					$out  = array();
					foreach ( $rows as $row ) {
						$out[] = array(
							'id'     => (int) $row->product_id,
							'title'  => wp_strip_all_tags( (string) $row->title ),
							'sku'    => (string) $row->model_number,
							'price'  => $area->money( $row->price ),
							'weight' => ( (float) $row->weight > 0 ) ? wp_easycart_shipping_test::weight_text( $row->weight ) : __( 'no weight', 'wp-easycart' ),
							'ships'  => ! empty( $row->is_shippable ),
						);
					}
					wp_send_json_success( array( 'products' => $out ) );
					break;
				case 'test':
				case 'test_save':
					$cart  = isset( $_POST['cart'] ) ? json_decode( wp_unslash( $_POST['cart'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every field is cleaned by wp_easycart_shipping_test::clean_cart().
					$place = isset( $_POST['place'] ) ? json_decode( wp_unslash( $_POST['place'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every field is cleaned by wp_easycart_shipping_test::clean_place().
					if ( 'test_save' === $do ) {
						$id = wp_easycart_shipping_test::save( isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '', (array) $cart, (array) $place );
						if ( is_wp_error( $id ) ) {
							wp_send_json_error( array( 'message' => $id->get_error_message() ) );
						}
						wp_send_json_success( array( 'saved' => $area->saved_html( null ) ) );
					}
					wp_send_json_success( array( 'result' => wp_easycart_shipping_test::price( (array) $cart, (array) $place, array( 'live' => ! empty( $_POST['live'] ) ) ) ) );
					break;
				case 'test_remove':
					wp_easycart_shipping_test::remove( isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '' );
					wp_send_json_success( array( 'saved' => $area->saved_html( null ) ) );
					break;
				case 'test_run':
					wp_send_json_success( array( 'saved' => $area->saved_html( wp_easycart_shipping_test::run_all() ) ) );
					break;
				default:
					wp_send_json_error( array( 'message' => __( 'Unknown request.', 'wp-easycart' ) ) );
			}
			$batch = wp_easycart_settings_history::commit( 'setup-shipping' );
			self::forget();
			wp_send_json_success(
				array(
					'message' => __( 'Saved.', 'wp-easycart' ),
					'history' => $batch,
				)
			);
		}

		/** Rate rows changed: checkout reads them again ( the cached rows and the stored quotes ). */
		public static function rates_changed() {
			wp_cache_delete( 'wpeasycart-shipping-data', 'wpeasycart-shipping' );
			if ( function_exists( 'ecv2_shipping_flush_cache' ) ) {
				ecv2_shipping_flush_cache();
			}
		}

		/**
		 * Undo starter rates: the rows they added go, if they are still there.
		 *
		 * @param mixed  $result Default.
		 * @param object $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_rates_added( $result, $row ) {
			global $wpdb;
			$ids = array_filter( array_map( 'intval', explode( ',', (string) substr( (string) $row->setting_key, 6 ) ) ) );
			if ( ! $ids ) {
				return new WP_Error( 'none', __( 'Nothing to remove.', 'wp-easycart' ) );
			}
			$wpdb->query( 'DELETE FROM ec_shippingrate WHERE shippingrate_id IN ( ' . implode( ',', $ids ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a list of integers.
			self::rates_changed();
			return true;
		}

		/**
		 * Undo a rate's field ( free shipping over ), unless it changed since.
		 *
		 * @param mixed  $result Default.
		 * @param object $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_rate_field( $result, $row ) {
			global $wpdb;
			$parts = explode( ':', (string) $row->setting_key );
			if ( 3 !== count( $parts ) || 'free_shipping_at' !== $parts[2] ) {
				return new WP_Error( 'unknown', __( 'This change cannot be undone here.', 'wp-easycart' ) );
			}
			$id  = (int) $parts[1];
			$now = $wpdb->get_var( $wpdb->prepare( 'SELECT free_shipping_at FROM ec_shippingrate WHERE shippingrate_id = %d', $id ) );
			if ( null === $now ) {
				return new WP_Error( 'gone', __( 'The rate was removed since.', 'wp-easycart' ) );
			}
			$new = json_decode( (string) $row->new_value, true );
			$old = json_decode( (string) $row->old_value, true );
			if ( ! isset( $new['v'], $old['v'] ) || ! wp_easycart_settings_history::same( $now, $new['v'] ) ) {
				return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
			}
			$wpdb->update( 'ec_shippingrate', array( 'free_shipping_at' => (float) $old['v'] ), array( 'shippingrate_id' => $id ), array( '%f' ), array( '%d' ) );
			self::rates_changed();
			return true;
		}

		/**
		 * Undo a product weight saved here, unless it changed since.
		 *
		 * @param mixed  $result Default.
		 * @param object $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_product_weight( $result, $row ) {
			global $wpdb;
			$id  = (int) substr( (string) $row->setting_key, 8 );
			$now = $wpdb->get_var( $wpdb->prepare( 'SELECT weight FROM ec_product WHERE product_id = %d', $id ) );
			$new = json_decode( (string) $row->new_value, true );
			$old = json_decode( (string) $row->old_value, true );
			if ( null === $now ) {
				return new WP_Error( 'gone', __( 'The product was deleted since.', 'wp-easycart' ) );
			}
			if ( ! isset( $new['v'], $old['v'] ) || ! wp_easycart_settings_history::same( $now, $new['v'] ) ) {
				return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
			}
			$wpdb->update( 'ec_product', array( 'weight' => (float) $old['v'] ), array( 'product_id' => $id ), array( '%f' ), array( '%d' ) );
			if ( class_exists( 'wp_easycart_product_writer' ) ) {
				wp_easycart_product_writer::updated( $id );
			}
			if ( class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			return true;
		}
	}

	wp_easycart_admin_setup_shipping::init();

endif;
