<?php
/**
 * WP EasyCart admin: the product editor's Shipping section ( 6.0.9, the product shipping plan, PR 1 ).
 *
 * Plan, research, mockup and D1–D12 ( as recommended, Matt 2026-11-22 ). The
 * section reads the store's way of charging for shipping and says what this product's fields do there ( D1: "Your rates read the
 * weight" on weight bands, "Live rates read the weight and size", "Used for labels and packing" on flat rates ), and leads with what
 * matters for it ( the package first where the rates read it, how shipping is charged first where they don't ). The weight and the
 * packed size are one row with the store's units, blank where nothing is measured ( D4 ); the store's boxes are tiles drawn to
 * scale with a fit check and "+ Add a box" in a window ( D3 ); how shipping is charged is one question, with the handling fees
 * behind "+ Add a handling fee" ( D5 ); the zone limit stays Pro with the trial first ( D6 ); the folded section and the summary
 * column's card share one line and one warning ( D9 ). Fields an extension adds still print, at the end of their group ( D11 ).
 *
 * PR 2 ( D2, D7 ): "What a shopper pays to ship it" beside the fields ( after them below 760px of the section, D12 ): the store's own
 * test bench ( wp_easycart_shipping_test::price() ) prices the product as typed, nothing saved, for 1 to 99 items in the store's
 * country and one place elsewhere, with the product's handling fees; live rates only when "Ask the carriers" is pressed, never on
 * load ( AJAX ecv2_product_shipping_price ). Under it the chips for what else changes shipping ( also() ): variations that weigh
 * their own, choices that change the weight, a fulfillment partner that ships it, a managing service that sets its weight, each
 * going where it is changed.
 *
 * PR 3 ( D8 ): Customs, still folded, says whether any order needs it ( the store ships abroad or not ) and which label services put
 * it on the form; What it is first, then the HS code with "Suggest a code" ( the site's AI, as Write with AI, only when pressed:
 * it fills the code, and What it is when empty, marked as a suggestion to check, with Undo; AJAX ecv2_product_customs_suggest ),
 * "Look it up" ( the official tariff search for the country it ships from, tariff_lookup() ) and the chapter the typed code is in;
 * then "Made in", whose first choice names the country labels use ( origin_default() ).
 *
 * Every field keeps its id, its save section ( shipping, packaging, customs ) and how it saves: the tiles, the charge choice and
 * the fee button set the editor's own inputs and fire their change ( admin/js/product-shipping-v2.js ), so Save, Discard, locks
 * and WP EasyCart PRO's zone field work as before. No database change.
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_product_shipping' ) ) :

	/**
	 * The Shipping section.
	 */
	class wp_easycart_admin_product_shipping {

		/**
		 * The shipping section's fields the section draws itself ( the rest, an extension's, print at the end of Where it goes ).
		 */
		const SHIPPING_KNOWN = array( 'is_shippable', 'exclude_shippable_calculation', 'ship_to_billing', 'allow_backorders', 'backorder_fill_date', 'handling_price', 'handling_price_each', 'shipping_restriction' );

		/**
		 * The packaging section's fields the section draws itself.
		 */
		const PACKAGING_KNOWN = array( 'weight', 'width', 'height', 'length' );

		/**
		 * The store's ways of charging that read a product's weight, and those that read its size too.
		 */
		const READS_WEIGHT = array( 'weight', 'live', 'fraktjakt' );
		const READS_SIZE   = array( 'live', 'fraktjakt' );

		/**
		 * More boxes than this get a search box over the tiles.
		 */
		const BOX_SEARCH_AT = 8;

		/**
		 * What a shopper pays is priced at this many places ( D2: the store's country and one place elsewhere ).
		 */
		const COST_PLACES = 2;

		/**
		 * The cost panel's items: 1 to this.
		 */
		const QTY_MAX = 99;

		/**
		 * The customs section's fields the section draws itself ( PR 3; packs_in is the box tiles' ).
		 */
		const CUSTOMS_KNOWN = array( 'packs_in', 'hs_code', 'country_of_origin', 'customs_description' );

		/**
		 * The store's facts, once a request.
		 *
		 * @var array|null
		 */
		private static $facts = null;

		/**
		 * What the customs group reads, once a request.
		 *
		 * @var array|null
		 */
		private static $customs = null;

		/**
		 * Hooks, once.
		 */
		public static function init() {
			static $done = false;
			if ( $done ) {
				return;
			}
			$done = true;
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
			add_action( 'wp_ajax_ecv2_product_shipping_price', array( __CLASS__, 'ajax_price' ) );
			add_action( 'wp_ajax_ecv2_product_customs_suggest', array( __CLASS__, 'ajax_suggest' ) );
		}

		/**
		 * The script and styles on the product editor.
		 */
		public static function enqueue() {
			if ( ! class_exists( 'wp_easycart_admin_product_photo_check' ) || 'edit' !== wp_easycart_admin_product_photo_check::screen() ) {
				return;
			}
			wp_enqueue_style( 'wp-easycart-product-shipping-v2', plugins_url( 'wp-easycart/admin/css/product-shipping-v2.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp-easycart-product-shipping-v2', plugins_url( 'wp-easycart/admin/js/product-shipping-v2.js', EC_PLUGIN_DIRECTORY ), array( 'jquery' ), EC_CURRENT_VERSION, true );
		}

		/**
		 * Forget what was read ( tests ).
		 */
		public static function forget() {
			self::$facts   = null;
			self::$customs = null;
		}

		/**
		 * How the store charges for shipping, as Settings › Shipping reads it.
		 *
		 * @return array on ( shipping is on ), way ( none | flat | total | weight | items | share | live | fraktjakt ), reads_weight,
		 *               reads_size, units ( weight, dim ), default_weight, url ( Settings › Shipping ), boxes_url, packs ( boxes ready ),
		 *               can_boxes ( the person may add a box ).
		 */
		public static function facts() {
			if ( null !== self::$facts ) {
				return self::$facts;
			}
			$on     = (bool) get_option( 'ec_option_use_shipping' );
			$method = '';
			$url    = admin_url( 'admin.php?page=wp-easycart-settings&subpage=shipping-settings' );
			$area   = class_exists( 'wp_easycart_admin_setup' ) ? wp_easycart_admin_setup::area( 'shipping' ) : null;
			if ( $area && method_exists( $area, 'state' ) ) {
				$state  = $area->state();
				$on     = ! empty( $state['on'] );
				$method = (string) $state['method'];
				$url    = $area->url();
			} elseif ( isset( $GLOBALS['ec_setting'] ) && is_object( $GLOBALS['ec_setting'] ) && method_exists( $GLOBALS['ec_setting'], 'get_shipping_method' ) ) {
				$method = (string) $GLOBALS['ec_setting']->get_shipping_method();
			}
			$ways = array(
				'method'     => 'flat',
				'price'      => 'total',
				'weight'     => 'weight',
				'quantity'   => 'items',
				'percentage' => 'share',
				'live'       => 'live',
				'fraktjakt'  => 'fraktjakt',
			);
			$way  = ! $on ? 'none' : ( isset( $ways[ $method ] ) ? $ways[ $method ] : 'flat' );
			/**
			 * The store's way of charging for shipping, as the product editor's Shipping section words it.
			 *
			 * @since 6.0.9
			 * @param string $way    none | flat | total | weight | items | share | live | fraktjakt.
			 * @param string $method ec_setting.shipping_method.
			 */
			$way         = (string) apply_filters( 'wp_easycart_admin_product_shipping_way', $way, $method );
			$packs       = class_exists( 'wp_easycart_packages' ) && wp_easycart_packages::ready();
			$units       = class_exists( 'wp_easycart_packages' ) ? wp_easycart_packages::units() : array(
				'weight' => 'lb',
				'dim'    => 'in',
			);
			self::$facts = array(
				'on'             => $on,
				'way'            => $way,
				'reads_weight'   => in_array( $way, self::READS_WEIGHT, true ),
				'reads_size'     => in_array( $way, self::READS_SIZE, true ),
				'units'          => array(
					'weight' => (string) $units['weight'],
					'dim'    => (string) $units['dim'],
				),
				'default_weight' => ( class_exists( 'wp_easycart_packages' ) && method_exists( 'wp_easycart_packages', 'default_weight' ) ) ? (float) wp_easycart_packages::default_weight() : 0.0,
				'url'            => $url,
				'boxes_url'      => class_exists( 'wp_easycart_admin_setup_shipping' ) ? wp_easycart_admin_setup_shipping::all_url( 'boxes' ) : $url,
				'packs'          => $packs,
				'can_boxes'      => $packs && ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_settings' ) ),
			);
			return self::$facts;
		}

		/**
		 * A number as the boxes show it: no trailing zeros, '' for nothing.
		 *
		 * @param mixed $value A stored number.
		 * @return string
		 */
		public static function clean_number( $value ) {
			$number = (float) str_replace( ',', '.', (string) $value );
			if ( $number <= 0 ) {
				return '';
			}
			$text = rtrim( rtrim( number_format( $number, 3, '.', '' ), '0' ), '.' );
			return '' === $text ? '' : $text;
		}

		/**
		 * The store's boxes as the tiles draw them ( every box used for packing, and the product's own even when switched off ).
		 *
		 * @param int $chosen The product's box ( ec_product.package_id ).
		 * @return array id, label, type ( box | envelope | soft ), l, w, h, empty ( the empty box's weight ), max ( 0 = no limit ), off.
		 */
		public static function boxes( $chosen = 0 ) {
			$out = array();
			if ( ! class_exists( 'wp_easycart_packages' ) || ! wp_easycart_packages::ready() ) {
				return $out;
			}
			foreach ( wp_easycart_packages::boxes( false ) as $box ) {
				$off = empty( $box->is_active );
				if ( $off && (int) $box->package_id !== (int) $chosen ) {
					continue;
				}
				$out[] = self::box_row( $box );
			}
			return $out;
		}

		/**
		 * One box for the tiles.
		 *
		 * @param object $box ec_package row.
		 * @return array
		 */
		public static function box_row( $box ) {
			return array(
				'id'    => (int) $box->package_id,
				'label' => (string) $box->label,
				'type'  => in_array( (string) $box->package_type, array( 'box', 'envelope', 'soft' ), true ) ? (string) $box->package_type : 'box',
				'l'     => (float) $box->length,
				'w'     => (float) $box->width,
				'h'     => (float) $box->height,
				'empty' => (float) $box->box_weight,
				'max'   => (float) $box->max_weight,
				'off'   => empty( $box->is_active ) ? 1 : 0,
			);
		}

		/**
		 * The store's way in words: the line above the groups ( D1 ), the tag over Package, what "Your shipping rates" means here.
		 *
		 * @param string $way facts()['way'].
		 * @return array reads, tag, rates.
		 */
		public static function way_words( $way ) {
			$weight = __( 'Weight and size don’t change what shoppers pay; labels and packing use them.', 'wp-easycart' );
			$words  = array(
				'none'      => array(
					'reads' => __( 'Your store’s shipping is switched off, so checkout adds no shipping for anything.', 'wp-easycart' ),
					'tag'   => __( 'Kept for labels', 'wp-easycart' ),
					'rates' => __( 'Your store charges no shipping', 'wp-easycart' ),
				),
				'flat'      => array(
					/* translators: %s: Weight and size don't change what shoppers pay … */
					'reads' => sprintf( __( 'Your store charges flat rates you name. %s', 'wp-easycart' ), $weight ),
					'tag'   => __( 'Used for labels and packing', 'wp-easycart' ),
					'rates' => __( 'Shoppers pick one of your flat rates', 'wp-easycart' ),
				),
				'total'     => array(
					/* translators: %s: Weight and size don't change what shoppers pay … */
					'reads' => sprintf( __( 'Your store charges by order total. %s', 'wp-easycart' ), $weight ),
					'tag'   => __( 'Used for labels and packing', 'wp-easycart' ),
					'rates' => __( 'Priced by the order total at checkout', 'wp-easycart' ),
				),
				'items'     => array(
					/* translators: %s: Weight and size don't change what shoppers pay … */
					'reads' => sprintf( __( 'Your store charges by the number of items. %s', 'wp-easycart' ), $weight ),
					'tag'   => __( 'Used for labels and packing', 'wp-easycart' ),
					'rates' => __( 'Priced by the number of items at checkout', 'wp-easycart' ),
				),
				'share'     => array(
					/* translators: %s: Weight and size don't change what shoppers pay … */
					'reads' => sprintf( __( 'Your store charges a share of the order total. %s', 'wp-easycart' ), $weight ),
					'tag'   => __( 'Used for labels and packing', 'wp-easycart' ),
					'rates' => __( 'A share of the order total at checkout', 'wp-easycart' ),
				),
				'weight'    => array(
					'reads' => __( 'Your store charges by weight: what this product weighs decides what shoppers pay.', 'wp-easycart' ),
					'tag'   => __( 'Your rates read the weight', 'wp-easycart' ),
					'rates' => __( 'Priced by weight band at checkout', 'wp-easycart' ),
				),
				'live'      => array(
					'reads' => __( 'Live carrier rates price each cart from its weight and packed size.', 'wp-easycart' ),
					'tag'   => __( 'Live rates read the weight and size', 'wp-easycart' ),
					'rates' => __( 'Carriers price it at checkout', 'wp-easycart' ),
				),
				'fraktjakt' => array(
					'reads' => __( 'Fraktjakt prices each cart from its weight and packed size.', 'wp-easycart' ),
					'tag'   => __( 'Fraktjakt reads the weight and size', 'wp-easycart' ),
					'rates' => __( 'Fraktjakt prices it at checkout', 'wp-easycart' ),
				),
			);
			return isset( $words[ $way ] ) ? $words[ $way ] : $words['flat'];
		}

		/**
		 * The zone limit's lock ( D6 ): null while WP EasyCart PRO's zone list is here ( it turned the field into a select ), else
		 * what the row says and does ( the Free plan: the trial first; an inactive, older or unlicensed WP EasyCart PRO: its step ).
		 *
		 * @param string $type The shipping_restriction field's type after every filter.
		 * @return array|null As wp_easycart_admin_product_pricing::feature_lock().
		 */
		public static function zone_lock( $type ) {
			if ( 'select' === $type ) {
				return null;
			}
			if ( class_exists( 'wp_easycart_admin_product_pricing' ) && method_exists( 'wp_easycart_admin_product_pricing', 'feature_lock' ) ) {
				return wp_easycart_admin_product_pricing::feature_lock( 'ship_zones' );
			}
			return array(
				'state'   => 'upsell',
				'onclick' => '',
				'url'     => '',
				'words'   => '',
				'chip'    => 'Pro',
			);
		}

		/**
		 * The name of a shipping zone ( the zone a product kept from Pro ).
		 *
		 * @param int $zone_id ec_zone.zone_id.
		 * @return string
		 */
		public static function zone_name( $zone_id ) {
			global $wpdb;
			if ( (int) $zone_id <= 0 ) {
				return '';
			}
			return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT zone_name FROM ec_zone WHERE zone_id = %d', (int) $zone_id ) );
		}

		/**
		 * The summary column card's line ( D9 ): weight · size · box · charges.
		 *
		 * @param object $product ec_product row.
		 * @return string
		 */
		public static function line( $product ) {
			$facts = self::facts();
			$parts = array();
			$w     = self::clean_number( $product->weight );
			/* translators: 1: a number, 2: its unit ( lb, kg, in, cm ). */
			$parts[] = '' !== $w ? sprintf( __( '%1$s %2$s', 'wp-easycart' ), $w, $facts['units']['weight'] ) : __( 'No weight', 'wp-easycart' );
			$l       = self::clean_number( $product->length );
			$wd      = self::clean_number( $product->width );
			$h       = self::clean_number( $product->height );
			if ( '' !== $l && '' !== $wd && '' !== $h ) {
				$parts[] = $l . ' × ' . $wd . ' × ' . $h . ' ' . $facts['units']['dim'];
			}
			if ( ! empty( $product->ships_separately ) ) {
				$parts[] = __( 'Its own box', 'wp-easycart' );
			} elseif ( ! empty( $product->package_id ) && class_exists( 'wp_easycart_packages' ) ) {
				$box = wp_easycart_packages::box( (int) $product->package_id );
				if ( $box ) {
					$parts[] = (string) $box->label;
				}
			}
			$parts[] = ! empty( $product->exclude_shippable_calculation ) ? __( 'Free shipping', 'wp-easycart' ) : __( 'Your rates', 'wp-easycart' );
			return implode( ' · ', $parts );
		}

		/**
		 * The one warning ( D9 ), as the page first shows it: no weight where the rates read it, no size where carriers read it.
		 * The script also checks the chosen box.
		 *
		 * @param object $product ec_product row.
		 * @return string '' for none.
		 */
		public static function warning( $product ) {
			$facts = self::facts();
			if ( empty( $product->is_shippable ) || ! empty( $product->exclude_shippable_calculation ) ) {
				return '';
			}
			if ( $facts['reads_weight'] && (float) $product->weight <= 0 ) {
				$text = self::text();
				return $facts['default_weight'] > 0 ? sprintf( $text['warn_default'], self::clean_number( $facts['default_weight'] ) . ' ' . $facts['units']['weight'] ) : $text[ 'live' === $facts['way'] || 'fraktjakt' === $facts['way'] ? 'warn_weight_live' : 'warn_weight' ];
			}
			if ( $facts['reads_size'] && ( (float) $product->length <= 0 || (float) $product->width <= 0 || (float) $product->height <= 0 ) ) {
				return self::text()['warn_size'];
			}
			return '';
		}

		/**
		 * The words the script draws with.
		 *
		 * @return array
		 */
		public static function text() {
			return array(
				/* translators: %s: a weight with its unit, such as 1 lb. */
				'warn_default'     => __( 'No weight: your rates count it as %s, your default.', 'wp-easycart' ),
				'warn_weight'      => __( 'Add a weight: your weight bands read it as nothing.', 'wp-easycart' ),
				'warn_weight_live' => __( 'Add a weight: live rates need it to price this product.', 'wp-easycart' ),
				'warn_size'        => __( 'Add the packed size: carriers price large, light parcels by size.', 'wp-easycart' ),
				/* translators: 1: a box name, 2: its inside size, such as 12 × 10 × 6 in. */
				'warn_small'       => __( 'Too big for %1$s ( %2$s inside ).', 'wp-easycart' ),
				/* translators: 1: a box name, 2: the most it holds, such as 25 lb. */
				'warn_heavy'       => __( 'Too heavy for %1$s ( holds %2$s ).', 'wp-easycart' ),
				'fits'             => __( 'Fits', 'wp-easycart' ),
				'small'            => __( 'Too small', 'wp-easycart' ),
				'heavy'            => __( 'Too heavy', 'wp-easycart' ),
				'no_size'          => __( 'Add a size to check', 'wp-easycart' ),
				'auto'             => __( 'Best box for the order', 'wp-easycart' ),
				'auto_sub'         => __( 'Packing picks from your boxes', 'wp-easycart' ),
				'auto_none'        => __( 'No boxes yet: each order is one package', 'wp-easycart' ),
				'own'              => __( 'Its own box', 'wp-easycart' ),
				'own_sub'          => __( 'One per item, at its own size', 'wp-easycart' ),
				'add_box'          => __( 'Add a box', 'wp-easycart' ),
				'add_box_sub'      => __( 'To your box library', 'wp-easycart' ),
				/* translators: %s: a weight with its unit, such as 25 lb. */
				'holds'            => __( 'holds %s', 'wp-easycart' ),
				'off'              => __( 'Not used for packing', 'wp-easycart' ),
				'envelope'         => __( 'Envelope', 'wp-easycart' ),
				'soft'             => __( 'Soft pack', 'wp-easycart' ),
				'find_box'         => __( 'Find a box', 'wp-easycart' ),
				'no_box_found'     => __( 'No box matches.', 'wp-easycart' ),
				/* translators: %s: a box name. */
				'picked'           => __( 'Packs in: %s', 'wp-easycart' ),
				'no_weight'        => __( 'No weight', 'wp-easycart' ),
				'ships'            => __( 'Ships', 'wp-easycart' ),
				'ships_free'       => __( 'Ships free', 'wp-easycart' ),
				'no_ship'          => __( 'Doesn’t ship', 'wp-easycart' ),
				'your_rates'       => __( 'Your rates', 'wp-easycart' ),
				'free_shipping'    => __( 'Free shipping', 'wp-easycart' ),
				/* translators: %s: a price. */
				'fee_order'        => __( '%s handling', 'wp-easycart' ),
				/* translators: %s: a price. */
				'fee_item'         => __( '%s handling each', 'wp-easycart' ),
				'free_fee'         => __( 'Its handling fee is still added.', 'wp-easycart' ),
				/* translators: 1: length, 2: width, 3: height, 4: their unit. */
				'drawing'          => __( 'Drawing of the packed size: %1$s × %2$s × %3$s %4$s', 'wp-easycart' ),
				'drawing_none'     => __( 'Drawing of the packed size: not measured yet', 'wp-easycart' ),
				'box_saved'        => __( 'Box added. This product packs in it now; save to keep it.', 'wp-easycart' ),
				'box_error'        => __( 'That box could not be saved. Please try again.', 'wp-easycart' ),
				'box_size_needed'  => __( 'Give the box its inside size.', 'wp-easycart' ),
				'saving'           => __( 'Saving…', 'wp-easycart' ),
				/* PR 2: what a shopper pays ( D2 ). */
				'item_one'         => __( '1 item', 'wp-easycart' ),
				/* translators: %s: a number of items. */
				'item_many'        => __( '%s items', 'wp-easycart' ),
				/* translators: %s: a weight with its unit, such as 1 lb. */
				'weight_default'   => __( '%s at your default weight', 'wp-easycart' ),
				'working'          => __( 'Working it out…', 'wp-easycart' ),
				'free'             => __( 'Free', 'wp-easycart' ),
				/* translators: %s: a price. */
				'with_handling'    => __( 'Prices include its %s handling fee.', 'wp-easycart' ),
				'no_rate'          => __( 'No rate covers it here, so checkout can’t offer shipping.', 'wp-easycart' ),
				'ask'              => __( 'Ask the carriers', 'wp-easycart' ),
				'ask_again'        => __( 'Ask again', 'wp-easycart' ),
				'asking'           => __( 'Asking…', 'wp-easycart' ),
				'ask_hint'         => __( 'Carriers are asked only when you press it, since some charge per quote.', 'wp-easycart' ),
				'not_asked'        => __( 'Not asked yet', 'wp-easycart' ),
				'stale'            => __( 'Changed since you asked', 'wp-easycart' ),
				'ships_free_note'  => __( 'Shoppers pay nothing to ship it: your rates leave it out.', 'wp-easycart' ),
				/* translators: %s: a price. */
				'ships_free_fee'   => __( 'Shoppers pay only its %s handling fee: your rates leave it out.', 'wp-easycart' ),
				'off_note'         => __( 'Shipping is off in your store, so shoppers pay nothing to ship it.', 'wp-easycart' ),
				'fraktjakt_note'   => __( 'Fraktjakt quotes each order itself; place a test order to see its prices.', 'wp-easycart' ),
				'error'            => __( 'The price could not be worked out. Please try again.', 'wp-easycart' ),
				/* translators: %s: each place with its lowest price, such as New York, US: $8.00. */
				'rates_said'       => __( 'Shipping worked out again: %s', 'wp-easycart' ),
				'fewer'            => __( 'One item fewer', 'wp-easycart' ),
				'more'             => __( 'One item more', 'wp-easycart' ),
				/* translators: %s: a fulfillment partner, such as Printful. */
				'partner_note'     => __( '%s quotes its shipping at checkout, so your rates don’t price it.', 'wp-easycart' ),
				'no_places'        => __( 'Your store ships to no country yet.', 'wp-easycart' ),
				'live_unready'     => __( 'Testing live rates needs WP EasyCart PRO 6.0.7 or newer.', 'wp-easycart' ),
				/* PR 3: customs ( D8 ). */
				'cus_empty'        => __( 'Not set · for international labels', 'wp-easycart' ),
				'cus_home'         => __( 'Only for orders going abroad', 'wp-easycart' ),
				/* translators: %s: an HS code, such as 6109.10. */
				'cus_hs'           => __( 'HS %s', 'wp-easycart' ),
				'cus_no_hs'        => __( 'No HS code', 'wp-easycart' ),
				/* translators: %s: a country. */
				'cus_made'         => __( 'Made in %s', 'wp-easycart' ),
				/* translators: 1: a chapter number such as 61, 2: what it holds, such as Clothing, knitted or crocheted. */
				'hs_chapter'       => __( 'Chapter %1$s · %2$s', 'wp-easycart' ),
				'hs_short'         => __( 'An HS code has at least 6 digits, such as 6109.10.', 'wp-easycart' ),
				/* translators: %s: two digits. */
				'hs_unknown'       => __( 'No HS chapter starts with %s: check the code.', 'wp-easycart' ),
				'hs_national'      => __( 'Chapters 98 and 99 are national codes: customs forms abroad need the 6-digit HS code.', 'wp-easycart' ),
				'suggest'          => __( 'Suggest a code', 'wp-easycart' ),
				'suggesting'       => __( 'Finding a code…', 'wp-easycart' ),
				'suggested'        => __( 'Suggested by AI. Check it before you ship: it sets the duty your customer pays.', 'wp-easycart' ),
				'suggested_desc'   => __( 'It filled in What it is too.', 'wp-easycart' ),
				/* translators: %s: what an HS code covers. */
				'covers'           => __( 'Covers %s', 'wp-easycart' ),
				/* translators: %s: a tariff search, such as USITC tariff search. */
				'check_in'         => __( 'Check it in the %s', 'wp-easycart' ),
				'suggest_failed'   => __( 'No code was suggested. Try again, or look the code up.', 'wp-easycart' ),
				'undo'             => __( 'Undo', 'wp-easycart' ),
				'undone'           => __( 'Put back what you had.', 'wp-easycart' ),
				/* translators: %s: an HS code. */
				'suggest_said'     => __( 'Suggested HS code %s. Check it before you ship.', 'wp-easycart' ),
			);
		}

		/**
		 * Where the product is priced ( D2 ): the store's country, then one place elsewhere, both places the store ships to.
		 *
		 * @return array list of array( label, country, state, zip, home ).
		 */
		public static function places() {
			if ( ! class_exists( 'wp_easycart_shipping_test' ) || ! class_exists( 'wp_easycart_admin_setup' ) ) {
				return array();
			}
			$area = wp_easycart_admin_setup::area( 'shipping' );
			$list = ( $area && method_exists( $area, 'sample_places' ) ) ? (array) $area->sample_places() : array();
			/**
			 * Where the product editor's Shipping section prices the product ( the store's country first, then elsewhere ).
			 *
			 * @since 6.0.9
			 * @param array $list list of array( label, country, state, zip ): the test bench's sample places.
			 */
			$list  = (array) apply_filters( 'wp_easycart_admin_product_shipping_places', $list );
			$home  = '';
			$first = '';
			$out   = array();
			foreach ( $list as $place ) {
				if ( ! is_array( $place ) || empty( $place['country'] ) ) {
					continue;
				}
				$cc = strtoupper( (string) $place['country'] );
				if ( '' === $home ) {
					$home = $cc; /* the sample places start with the store's own country */
				}
				if ( ( '' !== $first && $cc === $first ) || ! wp_easycart_shipping_test::ships_to( $cc ) ) {
					continue;
				}
				$out[] = array(
					'label'   => isset( $place['label'] ) ? wp_strip_all_tags( (string) $place['label'] ) : $cc,
					'country' => $cc,
					'state'   => isset( $place['state'] ) ? (string) $place['state'] : '',
					'zip'     => isset( $place['zip'] ) ? (string) $place['zip'] : '',
					'home'    => $cc === $home,
				);
				$first = '' === $first ? $cc : $first;
				if ( count( $out ) >= self::COST_PLACES ) {
					break;
				}
			}
			return $out;
		}

		/**
		 * A typed number from the page ( either decimal mark ), 0 for nothing.
		 *
		 * @param mixed $value Posted value.
		 * @return float
		 */
		private static function posted_number( $value ) {
			$number = is_scalar( $value ) ? (float) str_replace( ',', '.', sanitize_text_field( (string) $value ) ) : 0.0;
			return ( is_finite( $number ) && $number > 0 ) ? min( $number, 10000000.0 ) : 0.0;
		}

		/**
		 * What a shopper pays to ship the product as typed, at each of places(): checkout's own pricing through the test bench,
		 * nothing saved.
		 *
		 * @param int   $product_id The product ( 0 for one not saved yet ).
		 * @param array $typed      price, weight, length, width, height ( the editor's boxes as typed ).
		 * @param int   $quantity   Items, 1 to QTY_MAX.
		 * @param array $args       zone ( the product's zone limit, 0 none ), live ( ask live sources ).
		 * @return array places ( label, home, rates ( id, label, amount, place ), blocked, live ), live ( asked | not_asked |
		 *               unavailable | '' ), quotes ( live requests made ).
		 */
		public static function price( $product_id, $typed, $quantity, $args = array() ) {
			$args     = wp_parse_args(
				(array) $args,
				array(
					'zone' => 0,
					'live' => false,
				)
			);
			$typed    = wp_parse_args(
				(array) $typed,
				array(
					'price'  => 0.0,
					'weight' => 0.0,
					'length' => 0.0,
					'width'  => 0.0,
					'height' => 0.0,
				)
			);
			$quantity = max( 1, min( self::QTY_MAX, (int) $quantity ) );
			$facts    = self::facts();
			$weight   = (float) $typed['weight'] > 0 ? (float) $typed['weight'] : (float) $facts['default_weight'];
			$measure  = array(
				'total'    => round( (float) $typed['price'] * $quantity, 2 ),
				'weight'   => round( $weight * $quantity, 3 ),
				'quantity' => $quantity,
				'label'    => '',
				'notes'    => array(),
				'lines'    => array(
					array(
						'product_id' => (int) $product_id,
						'title'      => '',
						'quantity'   => $quantity,
						'price'      => (float) $typed['price'],
						'weight'     => $weight,
						'ships'      => true,
						'counts'     => true,
						'defaulted'  => (float) $typed['weight'] <= 0 && $weight > 0,
						/* PRO's live quote reads a line's own size ( 6.0.9 ), so carriers see the size as typed. */
						'length'     => (float) $typed['length'],
						'width'      => (float) $typed['width'],
						'height'     => (float) $typed['height'],
					),
				),
			);
			$out      = array(
				'places' => array(),
				'live'   => '',
				'quotes' => 0,
			);
			if ( ! class_exists( 'wp_easycart_shipping_test' ) ) {
				return $out;
			}
			$zone = (int) $args['zone'];
			foreach ( self::places() as $place ) {
				$row = array(
					'label'   => $place['label'],
					'home'    => $place['home'],
					'rates'   => array(),
					'blocked' => '',
					'live'    => '',
				);
				if ( $zone > 0 ) {
					$zones = wp_easycart_shipping_test::zones_for( wp_easycart_shipping_test::clean_place( $place ) );
					if ( ! isset( $zones[ $zone ] ) ) {
						/* translators: %s: a shipping zone, such as Lower 48 States. */
						$row['blocked']  = sprintf( __( 'Not shipped here: it ships only to %s.', 'wp-easycart' ), self::zone_name( $zone ) );
						$out['places'][] = $row;
						continue;
					}
				}
				$answer = wp_easycart_shipping_test::price(
					array(),
					$place,
					array(
						'live'    => ! empty( $args['live'] ),
						'measure' => $measure,
					)
				);
				foreach ( (array) $answer['rates'] as $rate ) {
					$row['rates'][] = array(
						'id'     => (string) $rate['id'],
						'label'  => (string) $rate['label'],
						'amount' => round( (float) $rate['amount'], 2 ),
						'place'  => (string) $rate['place'],
					);
				}
				$row['blocked']  = (string) $answer['blocked'];
				$row['live']     = (string) $answer['live'];
				$out['live']     = '' !== $row['live'] ? $row['live'] : $out['live'];
				$out['quotes']  += (int) $answer['quotes'];
				$out['places'][] = $row;
			}
			return $out;
		}

		/**
		 * AJAX ecv2_product_shipping_price ( the editor's nonce ): product_id, price, weight, length, width, height, quantity,
		 * zone, live ( 1 = ask the carriers ). Answers price().
		 */
		public static function ajax_price() {
			ecv2_product_editor_guard();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_product_editor_guard() checked the nonce above.
			$typed = array();
			foreach ( array( 'price', 'weight', 'length', 'width', 'height' ) as $key ) {
				$typed[ $key ] = isset( $_POST[ $key ] ) ? self::posted_number( wp_unslash( $_POST[ $key ] ) ) : 0.0; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- posted_number() sanitizes.
			}
			$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
			$quantity   = isset( $_POST['quantity'] ) ? absint( $_POST['quantity'] ) : 1;
			$args       = array(
				'zone' => isset( $_POST['zone'] ) ? absint( $_POST['zone'] ) : 0,
				'live' => ! empty( $_POST['live'] ),
			);
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			wp_send_json_success( self::price( $product_id, $typed, $quantity, $args ) );
		}

		/**
		 * What else changes what a shopper pays to ship it ( D7 ), each going where it is changed.
		 *
		 * @param object $product ec_product row.
		 * @return array list of array( key, text, title, go ( a section of the editor ), card ( a card's save section ), url ).
		 */
		public static function also( $product ) {
			global $wpdb;
			$out = array();
			$id  = ( is_object( $product ) && isset( $product->product_id ) ) ? (int) $product->product_id : 0;
			if ( $id <= 0 ) {
				return $out;
			}
			$add   = function ( $key, $text, $title, $go = '', $card = '', $url = '' ) use ( &$out ) {
				$out[] = array(
					'key'   => $key,
					'text'  => $text,
					'title' => $title,
					'go'    => $go,
					'card'  => $card,
					'url'   => $url,
				);
			};
			$ready = class_exists( 'wp_easycart_fulfillment' ) && wp_easycart_fulfillment::ready(); /* DB 117: variations' weights, partners */

			/* Variations whose own weight replaces the product's ( WP EasyCart PRO's variation table sets it ). */
			if ( $ready ) {
				$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT( optionitemquantity_id ) FROM ec_optionitemquantity WHERE product_id = %d AND is_enabled = 1 AND weight > 0', $id ) );
				if ( $count > 0 ) {
					/* translators: %s: a number of variations. */
					$add( 'variations', sprintf( _n( '%s variation weighs its own', '%s variations weigh their own', $count, 'wp-easycart' ), number_format_i18n( $count ) ), __( 'A variation’s own weight replaces this one in the cart.', 'wp-easycart' ), 'options', 'pro_variants' );
				}
			}

			/* Choices that add weight, set it or multiply it ( the option sets the product uses ). */
			$advanced = ! empty( $product->use_advanced_optionset );
			$both     = ! empty( $product->use_both_option_types );
			$sets     = array();
			if ( ! $advanced || $both ) {
				for ( $i = 1; $i <= 5; $i++ ) {
					$key = 'option_id_' . $i;
					if ( ! empty( $product->{$key} ) ) {
						$sets[] = (int) $product->{$key};
					}
				}
			}
			if ( $advanced || $both ) {
				$sets = array_merge( $sets, array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT option_id FROM ec_option_to_product WHERE product_id = %d', $id ) ) ) );
			}
			$sets = array_values( array_unique( array_filter( $sets ) ) );
			if ( $sets ) {
				$rows  = (array) $wpdb->get_results( 'SELECT o.option_name, COUNT( i.optionitem_id ) AS n FROM ec_optionitem i JOIN ec_option o ON o.option_id = i.option_id WHERE i.option_id IN ( ' . implode( ',', $sets ) . ' ) AND ( i.optionitem_weight <> 0 OR i.optionitem_weight_onetime <> 0 OR i.optionitem_weight_override >= 0 OR ( i.optionitem_weight_multiplier > 0 AND i.optionitem_weight_multiplier <> 1 ) ) GROUP BY o.option_id, o.option_name ORDER BY o.option_name' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integers only.
				$count = 0;
				$names = array();
				foreach ( $rows as $row ) {
					$count  += (int) $row->n;
					$names[] = wp_strip_all_tags( (string) $row->option_name );
				}
				if ( $count > 0 ) {
					$list = class_exists( 'wp_easycart_shipping_test' ) ? wp_easycart_shipping_test::join( $names ) : implode( ', ', $names );
					/* translators: 1: a number of choices. */
					$text = sprintf( _n( '%s choice changes the weight', '%s choices change the weight', $count, 'wp-easycart' ), number_format_i18n( $count ) );
					/* translators: %s: option set names, such as Size and Frame. */
					$add( 'choices', $text, sprintf( __( 'In %s: a choice the shopper picks adds weight or sets it.', 'wp-easycart' ), $list ), 'options' );
				}
			}

			/* A fulfillment partner that makes and ships it: the partner quotes its shipping at checkout. */
			$partner = '';
			if ( $ready ) {
				$slug = wp_easycart_fulfillment::product_provider( $product );
				if ( '' !== $slug && wp_easycart_fulfillment::is_active( $slug ) ) {
					$partner  = $slug;
					$label    = wp_easycart_fulfillment::label( $slug );
					$provider = wp_easycart_fulfillment::provider( $slug );
					/* translators: %s: a fulfillment partner, such as Printful. */
					$add( 'partner', sprintf( __( '%s ships it', 'wp-easycart' ), $label ), sprintf( __( '%s makes it and quotes its shipping at checkout, so your rates don’t price it.', 'wp-easycart' ), $label ), '', '', ( is_array( $provider ) && ! empty( $provider['url'] ) ) ? esc_url_raw( (string) $provider['url'] ) : '' );
				}
			}

			/* A service that manages the product and sets its weight or size ( Square ). */
			if ( class_exists( 'wp_easycart_product_lock' ) ) {
				$by     = wp_easycart_product_lock::managed_by( $product );
				$locked = array_intersect( array( 'weight', 'dimensions', 'shipping' ), wp_easycart_product_lock::locked_fields( $product ) );
				if ( '' !== $by && $by !== $partner && $locked ) {
					$label = wp_easycart_product_lock::label( $by );
					/* translators: %s: a service, such as Square. */
					$text = in_array( 'weight', $locked, true ) ? __( '%s sets its weight', 'wp-easycart' ) : ( in_array( 'dimensions', $locked, true ) ? __( '%s sets its size', 'wp-easycart' ) : __( '%s sets its shipping', 'wp-easycart' ) );
					/* translators: %s: a service, such as Square. */
					$add( 'service', sprintf( $text, $label ), sprintf( __( 'Change it in %s: it updates this product.', 'wp-easycart' ), $label ), '', '', wp_easycart_product_lock::url( $by ) );
				}
			}
			/**
			 * What else changes what a shopper pays to ship a product, as the product editor's Shipping section lists it.
			 *
			 * @since 6.0.9
			 * @param array  $out     list of array( key, text, title, go, card, url ).
			 * @param object $product ec_product row.
			 */
			return (array) apply_filters( 'wp_easycart_admin_product_shipping_also', $out, $product );
		}

		/**
		 * The fulfillment partner that ships the product, '' for the store.
		 *
		 * @param object $product ec_product row.
		 * @return string The partner's name.
		 */
		public static function partner( $product ) {
			if ( ! class_exists( 'wp_easycart_fulfillment' ) || ! wp_easycart_fulfillment::ready() || ! is_object( $product ) || empty( $product->product_id ) ) {
				return '';
			}
			$slug = wp_easycart_fulfillment::product_provider( $product );
			return ( '' !== $slug && wp_easycart_fulfillment::is_active( $slug ) ) ? wp_easycart_fulfillment::label( $slug ) : '';
		}

		/* ---- Customs ( PR 3, D8 ) ---- */

		/**
		 * What the customs group reads: where the store ships from, whether it ships abroad, the country labels use when a product has
		 * none ( "Made in" ), the official tariff search for that country, whether the site's AI can suggest a code, the label services
		 * that put these on customs forms, and the HS chapters for the check under the code.
		 *
		 * @return array home, home_name, abroad, origin ( origin_default() ), lookup ( url, name ), ai, ai_setup, labels, chapters.
		 */
		public static function customs() {
			if ( null !== self::$customs ) {
				return self::$customs;
			}
			global $wpdb;
			$origin = self::origin_default();
			$home   = $origin['home'];
			$abroad = true;
			if ( '' !== $home ) {
				$abroad = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_country WHERE ship_to_active = 1 AND iso2_cnt <> %s', $home ) ) > 0;
			}
			$ai            = class_exists( 'wp_easycart_admin_ai' ) ? wp_easycart_admin_ai::state() : array(
				'client' => false,
				'ready'  => false,
				'url'    => '',
			);
			self::$customs = array(
				'home'      => $home,
				'home_name' => self::country_name( $home ),
				'abroad'    => $abroad,
				'origin'    => $origin,
				'lookup'    => self::tariff_lookup( $home ),
				'ai'        => ! empty( $ai['ready'] ),
				'ai_setup'  => ( empty( $ai['ready'] ) && ! empty( $ai['client'] ) ) ? (string) $ai['url'] : '',
				'labels'    => self::label_services(),
				'chapters'  => self::chapters(),
			);
			return self::$customs;
		}

		/**
		 * A country's name from its code ( '' for none ).
		 *
		 * @param string $code ISO 3166-1 alpha-2.
		 * @return string
		 */
		public static function country_name( $code ) {
			global $wpdb;
			$code = strtoupper( trim( (string) $code ) );
			if ( ! preg_match( '/^[A-Z]{2}$/', $code ) ) {
				return '';
			}
			$name = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name_cnt FROM ec_country WHERE iso2_cnt = %s', $code ) );
			return '' !== $name ? $name : $code;
		}

		/**
		 * The country labels put on the customs form when a product has none of its own: Shippo's or Stamps.com's default when one
		 * is set, else where the store ships from ( the ship-from address, else the store's country ). ShipStation always uses where
		 * the parcel ships from.
		 *
		 * @return array code, name, from ( label | ship_from | '' ), service, label ( the "Made in" list's first choice ), home ( the
		 *               ship-from country ).
		 */
		public static function origin_default() {
			$home = '';
			if ( class_exists( 'wp_easycart_admin_shipping_carriers' ) && method_exists( 'wp_easycart_admin_shipping_carriers', 'ship_from' ) ) {
				$from = wp_easycart_admin_shipping_carriers::ship_from();
				$home = isset( $from['country'] ) ? strtoupper( trim( (string) $from['country'] ) ) : '';
			}
			if ( ! preg_match( '/^[A-Z]{2}$/', $home ) && class_exists( 'wp_easycart_carriers' ) ) {
				$home = (string) wp_easycart_carriers::store_country();
			}
			$home    = preg_match( '/^[A-Z]{2}$/', $home ) ? $home : '';
			$code    = $home;
			$from    = '' !== $home ? 'ship_from' : '';
			$service = '';
			foreach ( array(
				'wp_easycart_shippo' => 'Shippo',
				'wp_easycart_stamps' => 'Stamps.com',
			) as $class => $label ) {
				if ( ! class_exists( $class ) || ! method_exists( $class, 'setting' ) ) {
					continue;
				}
				$set = strtoupper( trim( (string) call_user_func( array( $class, 'setting' ), 'customs_origin' ) ) );
				if ( preg_match( '/^[A-Z]{2}$/', $set ) ) {
					$code    = $set;
					$from    = 'label';
					$service = $label;
					break;
				}
			}
			$name = self::country_name( $code );
			if ( 'label' === $from ) {
				/* translators: 1: a country, 2: a label service such as Shippo. */
				$words = sprintf( __( '%1$s ( the %2$s default )', 'wp-easycart' ), $name, $service );
			} elseif ( 'ship_from' === $from ) {
				/* translators: %s: a country. */
				$words = sprintf( __( '%s ( where you ship from )', 'wp-easycart' ), $name );
			} else {
				$words = __( 'Not set', 'wp-easycart' );
			}
			/**
			 * The country the product editor's "Made in" names as the default ( what labels use for a product without its own ).
			 *
			 * @since 6.0.9
			 * @param array $origin code, name, from ( label | ship_from | '' ), service, label, home.
			 */
			return (array) apply_filters(
				'wp_easycart_admin_product_customs_origin',
				array(
					'code'    => $code,
					'name'    => $name,
					'from'    => $from,
					'service' => $service,
					'label'   => $words,
					'home'    => $home,
				)
			);
		}

		/**
		 * The official tariff search for the country the store ships from ( "Look it up" ). Its first 6 digits are the same
		 * everywhere, so a store elsewhere gets the EU's Access2Markets, which searches the HS codes by words.
		 *
		 * @param string $country ISO 3166-1 alpha-2.
		 * @return array url, name.
		 */
		public static function tariff_lookup( $country ) {
			$cc   = strtoupper( trim( (string) $country ) );
			$lang = strtolower( substr( (string) get_locale(), 0, 2 ) );
			$eu   = array( 'bg', 'cs', 'da', 'de', 'el', 'en', 'es', 'et', 'fi', 'fr', 'ga', 'hr', 'hu', 'it', 'lt', 'lv', 'mt', 'nl', 'pl', 'pt', 'ro', 'sk', 'sl', 'sv' );
			if ( 'US' === $cc ) {
				$out = array(
					'url'  => 'https://hts.usitc.gov/',
					'name' => __( 'USITC tariff search', 'wp-easycart' ),
				);
			} elseif ( 'CA' === $cc ) {
				$out = array(
					'url'  => 'https://www.cbsa-asfc.gc.ca/trade-commerce/tariff-tarif/menu-' . ( 'fr' === $lang ? 'fra' : 'eng' ) . '.html',
					'name' => __( 'Canada’s customs tariff', 'wp-easycart' ),
				);
			} elseif ( in_array( $cc, array( 'GB', 'IM' ), true ) ) {
				$out = array(
					'url'  => 'https://www.trade-tariff.service.gov.uk/find_commodity',
					'name' => __( 'UK Trade Tariff', 'wp-easycart' ),
				);
			} elseif ( class_exists( 'wp_easycart_vat' ) && '' !== $cc && wp_easycart_vat::in_eu( $cc ) ) {
				$out = array(
					'url'  => 'https://ec.europa.eu/taxation_customs/dds2/taric/taric_consultation.jsp?Lang=' . ( in_array( $lang, $eu, true ) ? $lang : 'en' ),
					'name' => __( 'EU tariff ( TARIC )', 'wp-easycart' ),
				);
			} elseif ( 'AU' === $cc ) {
				$out = array(
					'url'  => 'https://www.abf.gov.au/importing-exporting-and-manufacturing/tariff-classification/current-tariff',
					'name' => __( 'Australian tariff', 'wp-easycart' ),
				);
			} elseif ( 'NZ' === $cc ) {
				$out = array(
					'url'  => 'https://www.customs.govt.nz/business/tariffs/working-tariff-document/',
					'name' => __( 'NZ working tariff', 'wp-easycart' ),
				);
			} else {
				$out = array(
					'url'  => 'https://trade.ec.europa.eu/access-to-markets/en/home',
					'name' => __( 'Access2Markets', 'wp-easycart' ),
				);
			}
			/**
			 * The tariff search the product editor's "Look it up" opens.
			 *
			 * @since 6.0.9
			 * @param array  $lookup  url, name.
			 * @param string $country The country the store ships from.
			 */
			return (array) apply_filters( 'wp_easycart_admin_product_tariff_lookup', $out, $cc );
		}

		/**
		 * The label services active here that put these fields on customs forms.
		 *
		 * @return array Names.
		 */
		public static function label_services() {
			$out = array();
			foreach ( array(
				'wp_easycart_shippo'      => 'Shippo',
				'wp_easycart_stamps'      => 'Stamps.com',
				'wp_easycart_shipstation' => 'ShipStation',
			) as $class => $label ) {
				if ( class_exists( $class ) ) {
					$out[] = $label;
				}
			}
			/**
			 * The label services the customs group says read its fields.
			 *
			 * @since 6.0.9
			 * @param array $names Names.
			 */
			return array_values( (array) apply_filters( 'wp_easycart_admin_product_customs_labels', $out ) );
		}

		/**
		 * The Harmonized System's chapters ( the first 2 digits of a code ), in short words, for the check under the code.
		 *
		 * @return array '01' => words; 77 is kept for future use and 98 / 99 are national, so neither is listed.
		 */
		public static function chapters() {
			return array(
				'01' => __( 'Live animals', 'wp-easycart' ),
				'02' => __( 'Meat', 'wp-easycart' ),
				'03' => __( 'Fish and seafood', 'wp-easycart' ),
				'04' => __( 'Dairy, eggs and honey', 'wp-easycart' ),
				'05' => __( 'Other animal products', 'wp-easycart' ),
				'06' => __( 'Live plants and cut flowers', 'wp-easycart' ),
				'07' => __( 'Vegetables', 'wp-easycart' ),
				'08' => __( 'Fruit and nuts', 'wp-easycart' ),
				'09' => __( 'Coffee, tea and spices', 'wp-easycart' ),
				'10' => __( 'Cereals', 'wp-easycart' ),
				'11' => __( 'Flour, malt and starches', 'wp-easycart' ),
				'12' => __( 'Oil seeds, seeds and plants for industry or medicine', 'wp-easycart' ),
				'13' => __( 'Gums, resins and plant extracts', 'wp-easycart' ),
				'14' => __( 'Plant materials for plaiting', 'wp-easycart' ),
				'15' => __( 'Fats and oils', 'wp-easycart' ),
				'16' => __( 'Prepared meat and fish', 'wp-easycart' ),
				'17' => __( 'Sugars and sweets', 'wp-easycart' ),
				'18' => __( 'Cocoa and chocolate', 'wp-easycart' ),
				'19' => __( 'Bread, pastry, pasta and cereal foods', 'wp-easycart' ),
				'20' => __( 'Prepared vegetables and fruit', 'wp-easycart' ),
				'21' => __( 'Other food preparations', 'wp-easycart' ),
				'22' => __( 'Drinks, spirits and vinegar', 'wp-easycart' ),
				'23' => __( 'Animal feed', 'wp-easycart' ),
				'24' => __( 'Tobacco and nicotine products', 'wp-easycart' ),
				'25' => __( 'Salt, stone, lime and cement', 'wp-easycart' ),
				'26' => __( 'Ores, slag and ash', 'wp-easycart' ),
				'27' => __( 'Fuels and mineral oils', 'wp-easycart' ),
				'28' => __( 'Inorganic chemicals', 'wp-easycart' ),
				'29' => __( 'Organic chemicals', 'wp-easycart' ),
				'30' => __( 'Medicines', 'wp-easycart' ),
				'31' => __( 'Fertilisers', 'wp-easycart' ),
				'32' => __( 'Dyes, paints and inks', 'wp-easycart' ),
				'33' => __( 'Essential oils, perfume and cosmetics', 'wp-easycart' ),
				'34' => __( 'Soap, cleaning products, waxes and candles', 'wp-easycart' ),
				'35' => __( 'Glues and enzymes', 'wp-easycart' ),
				'36' => __( 'Explosives, fireworks and matches', 'wp-easycart' ),
				'37' => __( 'Photographic film and supplies', 'wp-easycart' ),
				'38' => __( 'Other chemical products', 'wp-easycart' ),
				'39' => __( 'Plastics and plastic goods', 'wp-easycart' ),
				'40' => __( 'Rubber and rubber goods', 'wp-easycart' ),
				'41' => __( 'Hides, skins and leather', 'wp-easycart' ),
				'42' => __( 'Leather goods, bags and travel goods', 'wp-easycart' ),
				'43' => __( 'Fur and faux fur', 'wp-easycart' ),
				'44' => __( 'Wood and wooden goods', 'wp-easycart' ),
				'45' => __( 'Cork', 'wp-easycart' ),
				'46' => __( 'Basketware and wickerwork', 'wp-easycart' ),
				'47' => __( 'Wood pulp and paper for recycling', 'wp-easycart' ),
				'48' => __( 'Paper and cardboard goods', 'wp-easycart' ),
				'49' => __( 'Books, newspapers, pictures and other printed matter', 'wp-easycart' ),
				'50' => __( 'Silk', 'wp-easycart' ),
				'51' => __( 'Wool and animal hair', 'wp-easycart' ),
				'52' => __( 'Cotton', 'wp-easycart' ),
				'53' => __( 'Other plant fibres', 'wp-easycart' ),
				'54' => __( 'Man-made filaments', 'wp-easycart' ),
				'55' => __( 'Man-made staple fibres', 'wp-easycart' ),
				'56' => __( 'Wadding, felt, twine and rope', 'wp-easycart' ),
				'57' => __( 'Carpets and rugs', 'wp-easycart' ),
				'58' => __( 'Special fabrics, lace and embroidery', 'wp-easycart' ),
				'59' => __( 'Coated fabrics and industrial textiles', 'wp-easycart' ),
				'60' => __( 'Knitted fabrics', 'wp-easycart' ),
				'61' => __( 'Clothing, knitted or crocheted', 'wp-easycart' ),
				'62' => __( 'Clothing, not knitted', 'wp-easycart' ),
				'63' => __( 'Other textile goods, such as bedding and towels', 'wp-easycart' ),
				'64' => __( 'Footwear', 'wp-easycart' ),
				'65' => __( 'Hats and headwear', 'wp-easycart' ),
				'66' => __( 'Umbrellas and walking sticks', 'wp-easycart' ),
				'67' => __( 'Feathers, artificial flowers and hair', 'wp-easycart' ),
				'68' => __( 'Stone, plaster and cement goods', 'wp-easycart' ),
				'69' => __( 'Ceramics', 'wp-easycart' ),
				'70' => __( 'Glass and glassware', 'wp-easycart' ),
				'71' => __( 'Jewellery, gems and precious metals', 'wp-easycart' ),
				'72' => __( 'Iron and steel', 'wp-easycart' ),
				'73' => __( 'Iron and steel goods', 'wp-easycart' ),
				'74' => __( 'Copper', 'wp-easycart' ),
				'75' => __( 'Nickel', 'wp-easycart' ),
				'76' => __( 'Aluminium', 'wp-easycart' ),
				'78' => __( 'Lead', 'wp-easycart' ),
				'79' => __( 'Zinc', 'wp-easycart' ),
				'80' => __( 'Tin', 'wp-easycart' ),
				'81' => __( 'Other base metals', 'wp-easycart' ),
				'82' => __( 'Tools, knives and cutlery', 'wp-easycart' ),
				'83' => __( 'Other metal goods', 'wp-easycart' ),
				'84' => __( 'Machinery, appliances and computers', 'wp-easycart' ),
				'85' => __( 'Electrical and electronic equipment', 'wp-easycart' ),
				'86' => __( 'Railway equipment', 'wp-easycart' ),
				'87' => __( 'Vehicles, bicycles and their parts', 'wp-easycart' ),
				'88' => __( 'Aircraft and spacecraft', 'wp-easycart' ),
				'89' => __( 'Ships and boats', 'wp-easycart' ),
				'90' => __( 'Optical, medical and measuring instruments', 'wp-easycart' ),
				'91' => __( 'Clocks and watches', 'wp-easycart' ),
				'92' => __( 'Musical instruments', 'wp-easycart' ),
				'93' => __( 'Arms and ammunition', 'wp-easycart' ),
				'94' => __( 'Furniture, bedding and lamps', 'wp-easycart' ),
				'95' => __( 'Toys, games and sports equipment', 'wp-easycart' ),
				'96' => __( 'Other manufactured goods, such as pens and brushes', 'wp-easycart' ),
				'97' => __( 'Art, collectors’ pieces and antiques', 'wp-easycart' ),
			);
		}

		/**
		 * An HS code written as customs forms show it: 4 digits, a dot, 2 digits, then any national digits after a dot.
		 *
		 * @param string $code Digits, with or without dots and spaces.
		 * @return string
		 */
		public static function format_hs( $code ) {
			$digits = preg_replace( '/\D/', '', (string) $code );
			if ( strlen( $digits ) <= 4 ) {
				return $digits;
			}
			$out = substr( $digits, 0, 4 ) . '.' . substr( $digits, 4, 2 );
			return strlen( $digits ) > 6 ? $out . '.' . substr( $digits, 6 ) : $out;
		}

		/**
		 * The AI's answer to "Suggest a code", read: the 6-digit code ( a national code is cut to its first 6 digits ), what it covers
		 * and a customs description. null when there is no code in a chapter that exists.
		 *
		 * @param string $text The answer.
		 * @return array|null code, covers, description, chapter, chapter_name.
		 */
		public static function parse_suggestion( $text ) {
			$text = (string) $text;
			$code = '';
			if ( preg_match( '/^\s*code\s*:\s*([0-9][0-9.\s]*)/im', $text, $m ) ) {
				$code = $m[1];
			} elseif ( preg_match( '/\b\d{4}\.?\d{2}\b/', $text, $m ) ) {
				$code = $m[0];
			}
			$digits = preg_replace( '/\D/', '', $code );
			if ( strlen( $digits ) < 6 ) {
				return null;
			}
			$digits   = substr( $digits, 0, 6 );
			$chapter  = substr( $digits, 0, 2 );
			$chapters = self::chapters();
			if ( ! isset( $chapters[ $chapter ] ) ) {
				return null;
			}
			$line = function ( $label ) use ( $text ) {
				if ( ! preg_match( '/^\s*' . $label . '\s*:\s*(.+)$/im', $text, $m ) ) {
					return '';
				}
				return trim( preg_replace( '/\s+/u', ' ', $m[1] ), " \t\"'“”‘’«»." );
			};
			$clip = function ( $words, $length ) {
				return class_exists( 'wp_easycart_admin_ai' ) ? wp_easycart_admin_ai::clip_words( $words, $length ) : substr( $words, 0, $length );
			};
			return array(
				'code'         => self::format_hs( $digits ),
				'covers'       => $clip( sanitize_text_field( $line( 'covers' ) ), 140 ),
				'description'  => $clip( sanitize_text_field( $line( 'description' ) ), 80 ),
				'chapter'      => $chapter,
				'chapter_name' => $chapters[ $chapter ],
			);
		}

		/**
		 * "Suggest a code" ( D8 ): the site's AI is asked for the product's HS code from its name, description and the customs words
		 * typed; nothing is saved. The description it suggests comes back only when none was typed.
		 *
		 * @param int   $product_id Product id ( 0 for one not saved yet ).
		 * @param array $page       title, customs ( What it is ), as the page holds them.
		 * @return array|WP_Error parse_suggestion() with description, or why not.
		 */
		public static function suggest_code( $product_id, $page = array() ) {
			if ( ! class_exists( 'wp_easycart_admin_ai' ) ) {
				return new WP_Error( 'wp_easycart_ai', __( 'No AI service is set up on this site yet.', 'wp-easycart' ) );
			}
			$page  = is_array( $page ) ? $page : array();
			$title = isset( $page['title'] ) ? sanitize_text_field( (string) $page['title'] ) : '';
			$facts = $product_id ? wp_easycart_admin_ai::product_facts( (int) $product_id, array( 'title' => $title ) ) : null;
			if ( ! $facts ) {
				$facts = array(
					'name'       => wp_easycart_admin_ai::clip( $title, 200 ),
					'kind'       => '',
					'how'        => array(),
					'brand'      => '',
					'categories' => array(),
					'options'    => array(),
					'modifiers'  => array(),
					'size'       => '',
					'weight'     => '',
					'texts'      => array(),
				);
			}
			if ( '' === trim( (string) $facts['name'] ) ) {
				return new WP_Error( 'wp_easycart_customs_name', __( 'Give the product a name first, so the AI knows what it is.', 'wp-easycart' ) );
			}
			$words  = isset( $page['customs'] ) ? wp_easycart_admin_ai::clip( sanitize_text_field( (string) $page['customs'] ), 255 ) : '';
			$prompt = wp_easycart_admin_ai::product_prompt( 'hs_code', $facts );
			if ( '' !== $words ) {
				$prompt .= "\nWhat it is, in the seller's words for customs: " . $words;
			}
			$text = wp_easycart_admin_ai::generate( $prompt, 'hs_code', $facts );
			if ( is_wp_error( $text ) ) {
				return $text;
			}
			$answer = self::parse_suggestion( $text );
			if ( ! $answer ) {
				return new WP_Error( 'wp_easycart_customs_code', __( 'The AI service didn’t answer with an HS code. Try again, or look the code up.', 'wp-easycart' ) );
			}
			if ( '' !== $words ) {
				$answer['description'] = '';
			}
			return $answer;
		}

		/**
		 * AJAX ecv2_product_customs_suggest ( the product editor's guard ): "Suggest a code". Posts product_id and page ( JSON: title,
		 * customs ). Answers suggest_code().
		 */
		public static function ajax_suggest() {
			ecv2_product_editor_guard();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_product_editor_guard() checked the nonce above.
			$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
			$page       = isset( $_POST['page'] ) ? json_decode( (string) wp_unslash( $_POST['page'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; suggest_code() cleans every value it reads.
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$answer = self::suggest_code( $product_id, is_array( $page ) ? $page : array() );
			if ( is_wp_error( $answer ) ) {
				$message = $answer->get_error_message();
				if ( 'wp_easycart_ai' === $answer->get_error_code() ) {
					/* translators: %s: the AI service's own message. */
					$message = sprintf( __( 'The AI service didn’t suggest a code: %s', 'wp-easycart' ), $message );
				}
				wp_send_json_error( array( 'message' => $message ) );
			}
			/** This action is documented in admin/inc/wp_easycart_admin_ai.php */
			do_action( 'wp_easycart_admin_ai_written', 'hs_code', $product_id );
			wp_send_json_success( $answer );
		}

		/**
		 * The customs group's line in its heading: what is set, else whether any order needs it.
		 *
		 * @param object $product The product.
		 * @param array  $cus     customs().
		 * @return string
		 */
		public static function customs_summary( $product, $cus ) {
			$hs     = isset( $product->hs_code ) ? trim( (string) $product->hs_code ) : '';
			$desc   = isset( $product->customs_description ) ? trim( (string) $product->customs_description ) : '';
			$origin = isset( $product->country_of_origin ) ? trim( (string) $product->country_of_origin ) : '';
			$t      = self::text();
			if ( '' === $hs && '' === $desc && '' === $origin ) {
				return $cus['abroad'] ? $t['cus_empty'] : $t['cus_home'];
			}
			$parts = array( '' !== $hs ? sprintf( $t['cus_hs'], $hs ) : $t['cus_no_hs'] );
			$made  = '' !== $origin ? self::country_name( $origin ) : $cus['origin']['name'];
			if ( '' !== $made ) {
				$parts[] = sprintf( $t['cus_made'], $made );
			}
			return implode( ' · ', $parts );
		}

		/**
		 * Prints the section under its switch ( the template's #ecdv2_ship_body ).
		 *
		 * @param wp_easycart_admin_details_products_v2 $editor The editor.
		 * @param bool                                  $is_new A product not saved yet.
		 */
		public static function print_body( $editor, $is_new ) {
			$p     = $editor->product;
			$facts = self::facts();
			$words = self::way_words( $facts['way'] );
			$boxes = self::boxes( isset( $p->package_id ) ? (int) $p->package_id : 0 );
			$data  = array(
				'way'      => $facts['way'],
				'on'       => $facts['on'],
				'weight'   => $facts['reads_weight'],
				'size'     => $facts['reads_size'],
				'units'    => $facts['units'],
				'default'  => $facts['default_weight'],
				'boxes'    => $boxes,
				'packs'    => $facts['packs'],
				'canBoxes' => $facts['can_boxes'],
				'boxNonce' => $facts['can_boxes'] ? wp_create_nonce( 'wp-easycart-ecv2-packages' ) : '',
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'search'   => self::BOX_SEARCH_AT,
				'rates'    => $words['rates'],
				'text'     => self::text(),
				/* PR 2: what a shopper pays ( D2 ). */
				'product'  => (int) $p->product_id,
				'nonce'    => wp_create_nonce( 'wp-easycart-ecv2-product-editor' ),
				'places'   => count( self::places() ),
				'partner'  => self::partner( $p ),
				'qtyMax'   => self::QTY_MAX,
				'liveOk'   => 'live' === $facts['way'] && class_exists( 'wp_easycart_shipping_test' ) && wp_easycart_shipping_test::live_ready(),
			);
			if ( $facts['packs'] ) {
				/* PR 3: customs ( D8 ). */
				$cus             = self::customs();
				$data['customs'] = array(
					'abroad'   => $cus['abroad'],
					'origin'   => $cus['origin']['name'],
					'lookup'   => $cus['lookup'],
					'ai'       => $cus['ai'],
					'chapters' => $cus['chapters'],
				);
			}
			echo '<div class="ecps" id="ecps" data-way="' . esc_attr( $facts['way'] ) . '">';
			echo '<script type="application/json" id="ecps_data">' . wp_json_encode( $data ) . '</script>';

			/* D1: what the store's shipping reads, and where it is set. */
			echo '<p class="ecps-reads' . ( $facts['on'] ? '' : ' is-off' ) . '" id="ecps_reads">';
			echo '<span class="ecps-reads-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg></span>';
			echo '<span class="ecps-reads-text">' . esc_html( $words['reads'] ) . '</span>';
			echo '<a class="ecps-reads-link" href="' . esc_url( $facts['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Shipping settings', 'wp-easycart' ) . '<span class="screen-reader-text"> ' . esc_html__( '( opens in a new tab )', 'wp-easycart' ) . '</span></a>';
			echo '</p>';

			/* PR 2 ( D12 ): the fields, and beside them ( after them below 760px of the section ) what a shopper pays. */
			echo '<div class="ecps-cols"><div class="ecps-main">';
			$groups = $facts['reads_weight'] ? array( 'package', 'charges', 'where' ) : array( 'charges', 'package', 'where' );
			foreach ( $groups as $group ) {
				if ( 'package' === $group ) {
					self::print_package( $editor, $facts, $words );
				} elseif ( 'charges' === $group ) {
					self::print_charges( $editor, $words );
				} else {
					self::print_where( $editor, $is_new );
				}
			}

			if ( $facts['packs'] ) {
				self::print_customs( $editor );
			}

			if ( $facts['can_boxes'] ) {
				self::print_box_dialog( $facts );
			}
			echo '</div>';
			self::print_cost( $p, $facts );
			echo '</div>';
			echo '<span class="screen-reader-text" id="ecps_said" role="status" aria-live="polite"></span>';
			echo '</div>';
		}

		/**
		 * A group's heading.
		 *
		 * @param string $id    Its id.
		 * @param string $title The title.
		 * @param string $tag   A chip beside it ( '' none ).
		 * @param string $tag_id The chip's id.
		 */
		private static function group_head( $id, $title, $tag = '', $tag_id = '' ) {
			echo '<div class="ecdv2-group ecps-group" id="' . esc_attr( $id ) . '">';
			echo '<div class="ecdv2-group-head"><h4 class="ecdv2-group-title">' . esc_html( $title ) . '</h4>';
			if ( '' !== $tag ) {
				echo '<span class="ecps-tag"' . ( '' !== $tag_id ? ' id="' . esc_attr( $tag_id ) . '"' : '' ) . '>' . esc_html( $tag ) . '</span>';
			}
			echo '</div>';
		}

		/**
		 * Runs one of the editor's field printers for some fields of a section, with their words and values for the place.
		 *
		 * @param wp_easycart_admin_details_products_v2 $editor  The editor.
		 * @param string                                $section The save section.
		 * @param string                                $method  The editor's printer ( packaging_fields, shipping_fields, customs_fields ).
		 * @param string                                $filter  Its fields list filter.
		 * @param array                                 $names   Field names to print.
		 * @param callable|null                         $change  Changes the fields list before it prints.
		 */
		private static function print_fields( $editor, $section, $method, $filter, $names, $change = null ) {
			$keep                    = array( $editor->current_section, $editor->print_only, $editor->print_except, $editor->print_hidden );
			$editor->current_section = $section;
			$editor->print_only      = array_values( $names );
			$editor->print_except    = array();
			$editor->print_hidden    = false;
			if ( $change ) {
				add_filter( $filter, $change, 200 );
			}
			$editor->$method();
			if ( $change ) {
				remove_filter( $filter, $change, 200 );
			}
			list( $editor->current_section, $editor->print_only, $editor->print_except, $editor->print_hidden ) = $keep;
		}

		/**
		 * Package ( D3, D4 ): the weight and the packed size in one row with a drawing, then the box tiles.
		 *
		 * @param wp_easycart_admin_details_products_v2 $editor The editor.
		 * @param array                                 $facts  facts().
		 * @param array                                 $words  way_words().
		 */
		private static function print_package( $editor, $facts, $words ) {
			self::group_head( 'ecdv2_ship_package', __( 'Package', 'wp-easycart' ), $words['tag'], 'ecps_pack_tag' );
			$default = $facts['default_weight'];
			/* The numbers as the boxes show them ( 1.5, never 1.500; blank, never 0.000 ), and the places' words. */
			$change = function ( $fields ) use ( $default ) {
				$shown = array(
					'weight' => '' !== self::clean_number( $default ) ? self::clean_number( $default ) : '0',
					'length' => __( 'L', 'wp-easycart' ),
					'width'  => __( 'W', 'wp-easycart' ),
					'height' => __( 'H', 'wp-easycart' ),
				);
				foreach ( $fields as $i => $field ) {
					if ( ! is_array( $field ) || ! isset( $field['name'] ) || ! isset( $shown[ $field['name'] ] ) ) {
						continue;
					}
					$fields[ $i ]['value']       = isset( $field['value'] ) ? self::clean_number( $field['value'] ) : '';
					$fields[ $i ]['placeholder'] = $shown[ $field['name'] ];
					unset( $fields[ $i ]['default'] );
				}
				return $fields;
			};
			$editor->section_open(
				'packaging',
				__( 'Weight and size', 'wp-easycart' ),
				'',
				array(
					'heading' => false,
					'class'   => 'ecps-pack-card',
				)
			);
			echo '<div class="ecps-pack">';
			echo '<div class="ecps-weight">';
			echo '<div class="ecps-unitbox">';
			self::print_fields( $editor, 'packaging', 'packaging_fields', 'wp_easycart_admin_product_details_packaging_fields_list', array( 'weight' ), $change );
			echo '<span class="ecps-unit" aria-hidden="true">' . esc_html( $facts['units']['weight'] ) . '</span></div>';
			echo '<p class="ecps-hint">' . esc_html__( 'Packed, as it leaves you', 'wp-easycart' ) . '</p>';
			echo '</div>';

			echo '<div class="ecps-size" role="group" aria-labelledby="ecps_size_label">';
			echo '<div class="ecps-size-head"><span class="ecdv2-label" id="ecps_size_label">' . esc_html__( 'Packed size', 'wp-easycart' ) . '</span><span class="ecps-tag is-quiet" id="ecps_size_tag">' . esc_html( $facts['reads_size'] ? __( 'Needed', 'wp-easycart' ) : __( 'Optional', 'wp-easycart' ) ) . '</span></div>';
			echo '<div class="ecps-dims">';
			foreach ( array( 'length', 'width', 'height' ) as $i => $name ) {
				if ( $i > 0 ) {
					echo '<span class="ecps-x" aria-hidden="true">×</span>';
				}
				echo '<div class="ecps-dim">';
				self::print_fields( $editor, 'packaging', 'packaging_fields', 'wp_easycart_admin_product_details_packaging_fields_list', array( $name ), $change );
				echo '</div>';
			}
			echo '<span class="ecps-unit-after" aria-hidden="true">' . esc_html( $facts['units']['dim'] ) . '</span>';
			echo '</div>';
			echo '<p class="ecps-hint">' . esc_html__( 'Length × width × height, packed', 'wp-easycart' ) . '</p>';
			echo '</div>';
			echo '<svg class="ecps-iso" id="ecps_iso" viewBox="0 0 120 86" role="img" aria-label="' . esc_attr( self::text()['drawing_none'] ) . '"></svg>';
			echo '</div>';
			echo '<p class="ecps-warn" id="ecps_warn" role="status"' . ( '' === self::warning( $editor->product ) ? ' hidden' : '' ) . '>' . esc_html( self::warning( $editor->product ) ) . '</p>';
			/* An extension's packaging fields. */
			ob_start();
			$keep                 = array( $editor->print_only, $editor->print_except );
			$editor->print_only   = false;
			$editor->print_except = self::PACKAGING_KNOWN;
			do_action( 'wp_easycart_admin_product_details_packaging_fields' );
			list( $editor->print_only, $editor->print_except ) = $keep;
			self::print_more( ob_get_clean() );
			$editor->section_close();

			if ( $facts['packs'] ) {
				$editor->section_open(
					'customs',
					__( 'Packs in', 'wp-easycart' ),
					'',
					array(
						'only'    => array( 'packs_in' ),
						'heading' => false,
						'class'   => 'ecps-packs-card',
					)
				);
				echo '<div class="ecps-packs" id="ecps_packs">';
				echo '<span class="ecdv2-label" id="ecps_packs_label">' . esc_html__( 'Packs in', 'wp-easycart' ) . '</span>';
				/* The box list itself ( the tiles set it ): shown as it is while the script has not drawn the tiles. */
				echo '<div class="ecps-packs-list" id="ecps_packs_list">';
				do_action( 'wp_easycart_admin_product_details_customs_fields' );
				echo '</div>';
				echo '<div class="ecps-boxfind" id="ecps_boxfind" hidden><input type="search" id="ecps_boxfind_input" class="ecps-boxfind-input" placeholder="' . esc_attr__( 'Find a box', 'wp-easycart' ) . '" aria-label="' . esc_attr__( 'Find a box', 'wp-easycart' ) . '" data-ecdv2-nodirty /></div>';
				echo '<div class="ecps-boxes" id="ecps_boxes" role="radiogroup" aria-labelledby="ecps_packs_label" hidden></div>';
				echo '</div>';
				$editor->section_close();
			}
			echo '</div>';
		}

		/**
		 * How shipping is charged ( D5 ): one question, the handling fees behind a button.
		 *
		 * @param wp_easycart_admin_details_products_v2 $editor The editor.
		 * @param array                                 $words  way_words().
		 */
		private static function print_charges( $editor, $words ) {
			$p    = $editor->product;
			$free = ! empty( $p->exclude_shippable_calculation );
			$fees = (float) $p->handling_price > 0 || (float) $p->handling_price_each > 0;
			self::group_head( 'ecdv2_ship_charges', __( 'How shipping is charged', 'wp-easycart' ) );
			$editor->section_open(
				'shipping',
				__( 'Charges', 'wp-easycart' ),
				'',
				array(
					'only'    => array( 'exclude_shippable_calculation', 'handling_price', 'handling_price_each' ),
					'hidden'  => false,
					'heading' => false,
					'class'   => 'ecps-charges-card',
				)
			);
			echo '<div class="ecps-charge" role="radiogroup" aria-labelledby="ecdv2_ship_charges_title">';
			echo '<span class="screen-reader-text" id="ecdv2_ship_charges_title">' . esc_html__( 'How shipping is charged', 'wp-easycart' ) . '</span>';
			echo '<label class="ecps-choice' . ( $free ? '' : ' is-on' ) . '"><input type="radio" name="ecps_charge" value="rates"' . checked( ! $free, true, false ) . ' data-ecps-charge /><span class="ecps-choice-text"><b>' . esc_html__( 'Your shipping rates', 'wp-easycart' ) . '</b><span id="ecps_rates_desc">' . esc_html( $words['rates'] ) . '</span></span></label>';
			echo '<label class="ecps-choice' . ( $free ? ' is-on' : '' ) . '"><input type="radio" name="ecps_charge" value="free"' . checked( $free, true, false ) . ' data-ecps-charge /><span class="ecps-choice-text"><b>' . esc_html__( 'Free shipping on it', 'wp-easycart' ) . '</b><span id="ecps_free_desc">' . esc_html__( 'Left out of your rates; other items in the cart still pay theirs. Checkout still asks where to send it.', 'wp-easycart' ) . '</span></span></label>';
			echo '</div>';
			$change = function ( $fields ) {
				foreach ( $fields as $i => $field ) {
					if ( ! is_array( $field ) || ! isset( $field['name'] ) ) {
						continue;
					}
					if ( in_array( $field['name'], array( 'handling_price', 'handling_price_each' ), true ) ) {
						$fields[ $i ]['label']       = 'handling_price' === $field['name'] ? __( 'Per order', 'wp-easycart' ) : __( 'Per item', 'wp-easycart' );
						$fields[ $i ]['value']       = ( isset( $field['value'] ) && (float) $field['value'] > 0 ) ? $field['value'] : '';
						$fields[ $i ]['placeholder'] = '0.00';
						$fields[ $i ]['tip']         = 'handling_price' === $field['name'] ? __( 'Added once to an order with this product in it, whatever the quantity.', 'wp-easycart' ) : __( 'Added for every one in the cart.', 'wp-easycart' );
						unset( $fields[ $i ]['default'] );
					}
				}
				return $fields;
			};
			/* The switch the choice sets: on the page for the save, never shown. */
			echo '<div class="ecps-driven" hidden>';
			self::print_fields( $editor, 'shipping', 'shipping_fields', 'wp_easycart_admin_product_details_shipping_fields_list', array( 'exclude_shippable_calculation' ) );
			echo '</div>';
			echo '<button type="button" class="ecps-addfee" id="ecps_addfee" aria-expanded="' . ( $fees ? 'true' : 'false' ) . '" aria-controls="ecps_fees"' . ( $fees ? ' hidden' : '' ) . '><span aria-hidden="true">+</span> ' . esc_html__( 'Add a handling fee', 'wp-easycart' ) . '</button>';
			echo '<div class="ecps-fees" id="ecps_fees" role="group" aria-labelledby="ecps_fees_title"' . ( $fees ? '' : ' hidden' ) . '>';
			echo '<div class="ecps-fees-head"><span class="ecdv2-label" id="ecps_fees_title">' . esc_html__( 'Handling fee', 'wp-easycart' ) . '</span><button type="button" class="ecps-link" id="ecps_nofee">' . esc_html__( 'Remove the fee', 'wp-easycart' ) . '</button></div>';
			self::print_fields( $editor, 'shipping', 'shipping_fields', 'wp_easycart_admin_product_details_shipping_fields_list', array( 'handling_price', 'handling_price_each' ), $change );
			echo '<p class="ecps-hint" id="ecps_free_fee"' . ( $free && $fees ? '' : ' hidden' ) . '>' . esc_html( self::text()['free_fee'] ) . '</p>';
			echo '</div>';
			$editor->section_close();
			echo '</div>';
		}

		/**
		 * Where it goes: the billing address switch, the zone limit ( D6 ), then an extension's fields ( D11 ).
		 *
		 * @param wp_easycart_admin_details_products_v2 $editor The editor.
		 * @param bool                                  $is_new A product not saved yet.
		 */
		private static function print_where( $editor, $is_new ) {
			$p = $editor->product;
			self::group_head( 'ecdv2_ship_where', __( 'Where it goes', 'wp-easycart' ) );
			$editor->section_open(
				'shipping',
				__( 'Where it goes', 'wp-easycart' ),
				'',
				array(
					'except'  => array( 'is_shippable', 'exclude_shippable_calculation', 'handling_price', 'handling_price_each' ),
					'hidden'  => false,
					'heading' => false,
					'class'   => 'ecps-where-card',
				)
			);
			$editor->label_overrides['ship_to_billing'] = __( 'Send to the billing address', 'wp-easycart' );
			$editor->desc_overrides['ship_to_billing']  = __( 'Checkout asks for no separate shipping address while it is in the cart.', 'wp-easycart' );
			self::print_fields( $editor, 'shipping', 'shipping_fields', 'wp_easycart_admin_product_details_shipping_fields_list', array( 'ship_to_billing' ) );
			unset( $editor->label_overrides['ship_to_billing'], $editor->desc_overrides['ship_to_billing'] );

			/* The zone limit: WP EasyCart PRO's zone list while it is here, else the lock with the zone the product kept. */
			$type   = '';
			$value  = isset( $p->shipping_restriction ) ? (int) $p->shipping_restriction : 0;
			$change = function ( $fields ) use ( &$type ) {
				foreach ( $fields as $i => $field ) {
					if ( ! is_array( $field ) || ! isset( $field['name'] ) || 'shipping_restriction' !== $field['name'] ) {
						continue;
					}
					$type = isset( $field['type'] ) ? (string) $field['type'] : '';
					if ( 'select' === $type ) {
						$fields[ $i ]['label']      = __( 'Ships to', 'wp-easycart' );
						$fields[ $i ]['data_label'] = __( 'Everywhere your store ships', 'wp-easycart' );
						if ( isset( $field['data'] ) && is_array( $field['data'] ) ) {
							$data = array();
							foreach ( $field['data'] as $zone ) {
								if ( is_object( $zone ) && isset( $zone->value ) ) {
									$zone = clone $zone;
									/* translators: %s: a shipping zone, such as Lower 48 States. */
									$zone->value = sprintf( __( 'Only %s', 'wp-easycart' ), $zone->value );
								}
								$data[] = $zone;
							}
							$fields[ $i ]['data'] = $data;
						}
					}
				}
				return $fields;
			};
			ob_start();
			self::print_fields( $editor, 'shipping', 'shipping_fields', 'wp_easycart_admin_product_details_shipping_fields_list', array( 'shipping_restriction' ), $change );
			$zone_html = ob_get_clean();
			$lock      = self::zone_lock( $type );
			if ( null === $lock ) {
				echo '<div class="ecps-zone is-pro" id="ecps_zone">' . $zone_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the editor's own field printer escapes what it prints.
			} elseif ( '' !== $type ) {
				$kept = self::zone_name( $value );
				echo '<div class="ecps-zone is-locked" id="ecps_zone">';
				/* Kept as saved, so a zone set with Pro stays while the store has no license. */
				echo '<input type="hidden" name="shipping_restriction" id="shipping_restriction" value="' . esc_attr( $value > 0 ? (string) $value : '' ) . '" data-ecdv2-sec="shipping" />';
				echo '<span class="ecps-zone-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg></span>';
				/* translators: %s: a shipping zone, such as Lower 48 States. */
				echo '<span class="ecps-zone-text"><b>' . esc_html__( 'Ships to', 'wp-easycart' ) . '</b><span>' . esc_html( '' !== $kept ? sprintf( __( 'Only %s', 'wp-easycart' ), $kept ) : __( 'Everywhere your store ships', 'wp-easycart' ) ) . '</span></span>';
				$chip_class = 'ecv2-chip ecv2-chip-plan ecps-zone-chip' . ( class_exists( 'wp_easycart_admin_upsell' ) ? ' ' . wp_easycart_admin_upsell::chip_state( $lock['chip'] ) : '' );
				$words      = '' !== $lock['words'] ? $lock['words'] : __( 'Limit to some zones', 'wp-easycart' );
				$inner      = '<span class="' . esc_attr( trim( $chip_class ) ) . '">' . esc_html( $lock['chip'] ) . '</span><span>' . esc_html( $words ) . '</span>';
				$about      = __( 'Limit it to some of your shipping zones, such as Lower 48 States.', 'wp-easycart' );
				if ( '' !== $lock['url'] ) {
					echo '<a class="ecps-zone-lock" id="ecps_zone_lock" href="' . esc_url( $lock['url'] ) . '" title="' . esc_attr( $about ) . '">' . $inner . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner is built from esc_attr() / esc_html().
				} else {
					echo '<button type="button" class="ecps-zone-lock" id="ecps_zone_lock" onclick="' . esc_attr( $lock['onclick'] ) . '" title="' . esc_attr( $about ) . '">' . $inner . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner is built from esc_attr() / esc_html().
				}
				echo '</div>';
			}

			/* D11: an extension's fields ( and a new product's backorders ), once, at the end of the group. */
			ob_start();
			$keep                 = array( $editor->print_only, $editor->print_except );
			$editor->print_only   = false;
			$editor->print_except = array_merge( array( 'is_shippable', 'exclude_shippable_calculation', 'ship_to_billing', 'handling_price', 'handling_price_each', 'shipping_restriction' ), $is_new ? array() : array( 'allow_backorders', 'backorder_fill_date' ) );
			do_action( 'wp_easycart_admin_product_details_shipping_fields' );
			list( $editor->print_only, $editor->print_except ) = $keep;
			self::print_more( ob_get_clean() );
			$editor->section_close();
			echo '</div>';
		}

		/**
		 * What a shopper pays to ship it ( D2 ), filled by the script as the fields change, then what else changes it ( D7 ).
		 *
		 * @param object $product ec_product row.
		 * @param array  $facts   facts().
		 */
		private static function print_cost( $product, $facts ) {
			$text   = self::text();
			$places = self::places();
			$also   = self::also( $product );
			$home   = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/></svg>';
			$globe  = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>';
			echo '<aside class="ecps-cost" id="ecps_cost" aria-labelledby="ecps_cost_title" data-way="' . esc_attr( $facts['way'] ) . '">';
			echo '<h4 class="ecps-cost-title" id="ecps_cost_title">' . esc_html__( 'What a shopper pays to ship it', 'wp-easycart' ) . '</h4>';

			echo '<div class="ecps-cart">';
			echo '<div class="ecps-qty" role="group" aria-labelledby="ecps_qty_label">';
			echo '<span class="screen-reader-text" id="ecps_qty_label">' . esc_html__( 'Items in the cart', 'wp-easycart' ) . '</span>';
			echo '<button type="button" class="ecps-qty-btn" data-ecps-qty="-1" aria-label="' . esc_attr( $text['fewer'] ) . '" aria-controls="ecps_qty" disabled>&minus;</button>';
			echo '<input type="number" class="ecps-qty-in" id="ecps_qty" value="1" min="1" max="' . esc_attr( (string) self::QTY_MAX ) . '" step="1" inputmode="numeric" aria-labelledby="ecps_qty_label" data-ecdv2-nodirty />';
			echo '<button type="button" class="ecps-qty-btn" data-ecps-qty="1" aria-label="' . esc_attr( $text['more'] ) . '" aria-controls="ecps_qty">+</button>';
			echo '</div>';
			echo '<span class="ecps-cart-text" id="ecps_cart_text">' . esc_html( $text['item_one'] ) . '</span>';
			echo '</div>';

			echo '<p class="ecps-cost-note" id="ecps_cost_note" hidden></p>';
			echo '<ol class="ecps-places" id="ecps_places">';
			foreach ( $places as $i => $place ) {
				echo '<li class="ecps-place" data-ecps-place="' . esc_attr( (string) $i ) . '">';
				echo '<div class="ecps-place-head"><span class="ecps-place-icon">' . ( $place['home'] ? $home : $globe ) . '</span><span class="ecps-place-name">' . esc_html( $place['label'] ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed icon markup.
				echo '<ul class="ecps-rates"><li class="ecps-rate is-wait"><span class="ecps-rate-name">' . esc_html( 'live' === $facts['way'] ? $text['not_asked'] : $text['working'] ) . '</span></li></ul>';
				echo '</li>';
			}
			echo '</ol>';
			echo '<p class="ecps-cost-fee" id="ecps_cost_fee" hidden></p>';
			if ( 'live' === $facts['way'] ) {
				echo '<div class="ecps-ask" id="ecps_ask"><button type="button" class="ecv2-btn ecps-ask-btn" id="ecps_ask_btn" aria-describedby="ecps_ask_hint">' . esc_html( $text['ask'] ) . '</button>';
				echo '<span class="ecps-ask-hint" id="ecps_ask_hint">' . esc_html( $text['ask_hint'] ) . '</span></div>';
			}
			echo '<a class="ecps-bench" href="' . esc_url( $facts['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Test a whole cart in Shipping settings', 'wp-easycart' ) . '<span class="screen-reader-text"> ' . esc_html__( '( opens in a new tab )', 'wp-easycart' ) . '</span></a>';

			if ( $also ) {
				echo '<div class="ecps-also" id="ecps_also"><p class="ecps-also-title" id="ecps_also_title">' . esc_html__( 'Also changes what shoppers pay', 'wp-easycart' ) . '</p>';
				echo '<ul class="ecps-chips" aria-labelledby="ecps_also_title">';
				foreach ( $also as $chip ) {
					$inner = '<span class="ecps-chip-text">' . esc_html( $chip['text'] ) . '</span><span class="screen-reader-text">: ' . esc_html( $chip['title'] ) . '</span>';
					echo '<li>';
					if ( '' !== $chip['url'] ) {
						echo '<a class="ecps-chip is-' . esc_attr( $chip['key'] ) . '" href="' . esc_url( $chip['url'] ) . '" target="_blank" rel="noopener" title="' . esc_attr( $chip['title'] ) . '">' . $inner . '<span class="screen-reader-text"> ' . esc_html__( '( opens in a new tab )', 'wp-easycart' ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner is built from esc_html().
					} elseif ( '' !== $chip['go'] ) {
						echo '<button type="button" class="ecps-chip is-' . esc_attr( $chip['key'] ) . '" data-ecdv2-go="' . esc_attr( $chip['go'] ) . '"' . ( '' !== $chip['card'] ? ' data-ecdv2-go-section="' . esc_attr( $chip['card'] ) . '"' : '' ) . ' title="' . esc_attr( $chip['title'] ) . '">' . $inner . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner is built from esc_html().
					} else {
						echo '<span class="ecps-chip is-' . esc_attr( $chip['key'] ) . '" title="' . esc_attr( $chip['title'] ) . '">' . $inner . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner is built from esc_html().
					}
					echo '</li>';
				}
				echo '</ul></div>';
			}
			echo '</aside>';
		}

		/**
		 * Customs ( PR 3, D8 ): what customs forms say about it, folded as before with the same fields and save. What it is, then the
		 * HS code with "Suggest a code" ( the site's AI, only when pressed ), "Look it up" ( the tariff search for the country it
		 * ships from ) and the chapter the code is in, then "Made in", whose first choice names the country labels use. A line says
		 * whether any order needs them and which label services put them on the form.
		 *
		 * @param wp_easycart_admin_details_products_v2 $editor The editor.
		 */
		private static function print_customs( $editor ) {
			$p      = $editor->product;
			$cus    = self::customs();
			$t      = self::text();
			$origin = $cus['origin'];
			echo '<details class="ecdv2-group ecdv2-disclosure ecps-customs" id="ecdv2_ship_customs">';
			echo '<summary class="ecdv2-group-head"><span class="ecdv2-group-title">' . esc_html__( 'Customs', 'wp-easycart' ) . '</span><span class="ecdv2-group-hint ecps-cus-sum" id="ecdv2_customs_sum">' . esc_html( self::customs_summary( $p, $cus ) ) . '</span></summary>';
			$editor->section_open(
				'customs',
				__( 'Customs', 'wp-easycart' ),
				'',
				array(
					'except'  => array( 'packs_in' ),
					'hidden'  => false,
					'heading' => false,
					'class'   => 'ecps-cus-card',
				)
			);
			if ( ! $cus['abroad'] && '' !== $cus['home_name'] ) {
				/* translators: %s: a country. */
				$uses = sprintf( __( 'You ship only to %s, so no order needs these yet; labels use them once you ship abroad.', 'wp-easycart' ), $cus['home_name'] );
			} elseif ( $cus['labels'] ) {
				/* translators: %s: label services, such as Shippo and ShipStation. */
				$uses = sprintf( _n( 'For orders going abroad: %s puts these on the customs form.', 'For orders going abroad: %s put these on the customs form.', count( $cus['labels'] ), 'wp-easycart' ), wp_sprintf_l( '%l', $cus['labels'] ) );
			} else {
				$uses = __( 'For orders going abroad: label services and carriers put these on the customs form.', 'wp-easycart' );
			}
			echo '<p class="ecps-cus-uses' . ( $cus['abroad'] ? '' : ' is-home' ) . '" id="ecps_cus_uses"><svg class="ecps-cus-globe" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/></svg><span>' . esc_html( $uses ) . '</span></p>';

			/* The fields' words for the place ( an extension's own changes to them still apply first ). */
			$change = function ( $fields ) use ( $origin ) {
				foreach ( $fields as $i => $field ) {
					if ( ! is_array( $field ) || empty( $field['name'] ) ) {
						continue;
					}
					if ( 'customs_description' === $field['name'] ) {
						$fields[ $i ]['label']       = __( 'What it is', 'wp-easycart' );
						$fields[ $i ]['placeholder'] = __( 'e.g. Cotton t-shirt', 'wp-easycart' );
						$fields[ $i ]['tip']         = __( 'What customs officers read: what the item is and what it is made of, in a few words, such as Cotton t-shirt or Ceramic mug. Labels use the product’s name while it is empty.', 'wp-easycart' );
						$fields[ $i ]['tip_about']   = __( 'About What it is', 'wp-easycart' );
					} elseif ( 'hs_code' === $field['name'] ) {
						$fields[ $i ]['tip']       = __( 'The Harmonized System code customs use to set the duty your customer pays. Its first 6 digits are the same in every country; some carriers ask for 8 or 10 digits for some countries.', 'wp-easycart' );
						$fields[ $i ]['tip_about'] = __( 'About the HS tariff code', 'wp-easycart' );
					} elseif ( 'country_of_origin' === $field['name'] ) {
						$fields[ $i ]['label']      = __( 'Made in', 'wp-easycart' );
						$fields[ $i ]['data_label'] = $origin['label'];
						$fields[ $i ]['tip']        = __( 'Where the item was made or grown, not where it ships from: customs read it for the duty and trade rules. Labels use the first choice while you leave it there.', 'wp-easycart' );
						$fields[ $i ]['tip_about']  = __( 'About Made in', 'wp-easycart' );
					}
				}
				return $fields;
			};
			$filter = 'wp_easycart_admin_product_details_customs_fields_list';
			echo '<div class="ecps-cus">';
			echo '<div class="ecps-cus-row is-what">';
			self::print_fields( $editor, 'customs', 'customs_fields', $filter, array( 'customs_description' ), $change );
			echo '</div>';
			echo '<div class="ecps-cus-row is-hs">';
			self::print_fields( $editor, 'customs', 'customs_fields', $filter, array( 'hs_code' ), $change );
			echo '<div class="ecps-hs-tools" id="ecps_hs_tools">';
			if ( $cus['ai'] ) {
				echo '<button type="button" class="ecps-hs-suggest" id="ecps_hs_suggest"><span class="ecdv2-ai-spark" aria-hidden="true"></span><span class="ecps-hs-suggest-t">' . esc_html( $t['suggest'] ) . '</span></button>';
			} elseif ( '' !== $cus['ai_setup'] ) {
				echo '<a class="ecps-hs-setup" href="' . esc_url( $cus['ai_setup'] ) . '" target="_blank" rel="noopener"><span class="ecdv2-ai-spark" aria-hidden="true"></span>' . esc_html__( 'Set up AI to suggest a code', 'wp-easycart' ) . '<span class="screen-reader-text"> ' . esc_html__( '( opens in a new tab )', 'wp-easycart' ) . '</span></a>';
			}
			/* translators: %s: a tariff search, such as USITC tariff search. */
			echo '<a class="ecps-hs-look" id="ecps_hs_look" href="' . esc_url( $cus['lookup']['url'] ) . '" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>' . esc_html( sprintf( __( 'Look it up ( %s )', 'wp-easycart' ), $cus['lookup']['name'] ) ) . '<span class="screen-reader-text"> ' . esc_html__( '( opens in a new tab )', 'wp-easycart' ) . '</span></a>';
			echo '</div>';
			echo '<p class="ecps-hs-check" id="ecps_hs_check" hidden></p>';
			echo '<div class="ecps-hs-ai" id="ecps_hs_ai" hidden></div>';
			echo '</div>';
			echo '<div class="ecps-cus-row is-origin">';
			self::print_fields( $editor, 'customs', 'customs_fields', $filter, array( 'country_of_origin' ), $change );
			echo '</div>';
			echo '</div>';
			/* An extension's customs fields ( D11 ). */
			ob_start();
			$keep                 = array( $editor->print_only, $editor->print_except );
			$editor->print_only   = false;
			$editor->print_except = self::CUSTOMS_KNOWN;
			do_action( 'wp_easycart_admin_product_details_customs_fields' );
			list( $editor->print_only, $editor->print_except ) = $keep;
			self::print_more( ob_get_clean() );
			$editor->section_close();
			echo '</details>';
		}

		/**
		 * Prints what an extension added ( leaves out an empty field grid ).
		 *
		 * @param string $html Printed fields.
		 */
		private static function print_more( $html ) {
			if ( '' !== trim( preg_replace( '#<div class="ecdv2-grid">\s*</div>#', '', (string) $html ) ) ) {
				echo '<div class="ecps-more">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the editor's own field printers escape what they print.
			}
		}

		/**
		 * "+ Add a box": the box library's form in a window ( it saves through Settings › Shipping's own box save ).
		 *
		 * @param array $facts facts().
		 */
		private static function print_box_dialog( $facts ) {
			$dim    = $facts['units']['dim'];
			$weight = $facts['units']['weight'];
			echo '<dialog class="ecps-dialog" id="ecps_box_dialog" aria-labelledby="ecps_box_title" data-ecdv2-nodirty>';
			echo '<div class="ecps-dialog-form" id="ecps_box_form">';
			echo '<div class="ecps-dialog-head"><h3 id="ecps_box_title">' . esc_html__( 'Add a box', 'wp-easycart' ) . '</h3><button type="button" class="ecps-x" data-ecps-box-close aria-label="' . esc_attr__( 'Close', 'wp-easycart' ) . '">&times;</button></div>';
			echo '<div class="ecps-dialog-body">';
			echo '<label class="ecps-dfield"><span>' . esc_html__( 'Name', 'wp-easycart' ) . ' <em>' . esc_html__( '( optional )', 'wp-easycart' ) . '</em></span><input type="text" id="ecps_box_label" maxlength="100" placeholder="' . esc_attr__( 'e.g. Medium box', 'wp-easycart' ) . '" /></label>';
			echo '<div class="ecps-dfield" role="group" aria-labelledby="ecps_box_type_label"><span id="ecps_box_type_label">' . esc_html__( 'Type', 'wp-easycart' ) . '</span><div class="ecps-seg">';
			foreach ( array(
				'box'      => __( 'Box', 'wp-easycart' ),
				'envelope' => __( 'Envelope or mailer', 'wp-easycart' ),
				'soft'     => __( 'Poly bag', 'wp-easycart' ),
			) as $key => $label ) {
				echo '<label><input type="radio" name="ecps_box_type" value="' . esc_attr( $key ) . '"' . checked( 'box', $key, false ) . ' /><span>' . esc_html( $label ) . '</span></label>';
			}
			echo '</div></div>';
			/* translators: %s: in or cm. */
			echo '<div class="ecps-dfield" role="group" aria-labelledby="ecps_box_size_label"><span id="ecps_box_size_label">' . esc_html( sprintf( __( 'Inside size ( %s )', 'wp-easycart' ), $dim ) ) . '</span><div class="ecps-dims is-dialog">';
			foreach ( array(
				'length' => array( __( 'Length', 'wp-easycart' ), __( 'L', 'wp-easycart' ) ),
				'width'  => array( __( 'Width', 'wp-easycart' ), __( 'W', 'wp-easycart' ) ),
				'height' => array( __( 'Height', 'wp-easycart' ), __( 'H', 'wp-easycart' ) ),
			) as $key => $label ) {
				echo ( 'length' !== $key ? '<span class="ecps-x" aria-hidden="true">×</span>' : '' ) . '<input type="number" id="ecps_box_' . esc_attr( $key ) . '" min="0" step="any" inputmode="decimal" aria-label="' . esc_attr( $label[0] ) . '" placeholder="' . esc_attr( $label[1] ) . '" />';
			}
			echo '</div></div>';
			echo '<div class="ecps-dtwo">';
			/* translators: %s: lb or kg. */
			echo '<label class="ecps-dfield"><span>' . esc_html( sprintf( __( 'Empty box weight ( %s )', 'wp-easycart' ), $weight ) ) . '</span><input type="number" id="ecps_box_weight" min="0" step="any" inputmode="decimal" placeholder="0" /></label>';
			/* translators: %s: lb or kg. */
			echo '<label class="ecps-dfield"><span>' . esc_html( sprintf( __( 'Most it holds ( %s )', 'wp-easycart' ), $weight ) ) . '</span><input type="number" id="ecps_box_max" min="0" step="any" inputmode="decimal" placeholder="' . esc_attr__( 'No limit', 'wp-easycart' ) . '" /></label>';
			echo '</div>';
			echo '<p class="ecps-dnote">' . esc_html__( 'It joins your box library ( Shipping settings › Boxes ), so every product and order can use it.', 'wp-easycart' ) . '</p>';
			echo '<p class="ecps-derror" id="ecps_box_error" role="alert" hidden></p>';
			echo '</div>';
			echo '<div class="ecps-dialog-foot"><button type="button" class="ecv2-btn" data-ecps-box-close>' . esc_html__( 'Cancel', 'wp-easycart' ) . '</button><button type="button" class="ecv2-btn ecv2-btn-primary" id="ecps_box_save">' . esc_html__( 'Add the box', 'wp-easycart' ) . '</button></div>';
			echo '</div></dialog>';
		}
	}

	wp_easycart_admin_product_shipping::init();

endif;
