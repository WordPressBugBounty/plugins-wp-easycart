<?php
/**
 * WP EasyCart admin: the product editor's Price card and its preview ( 6.0.9, the Pricing section plan, PR 1 ).
 *
 * Plan and D1–D14 ( as recommended, Matt 2026-11-21 ). The Price card leads
 * Pricing: the price ( large ), the compare-at price and the cost in one row ( D2 ), chips that say what the numbers mean ( on
 * sale, % off, what it saves; profit and margin from the cost, on the price without its VAT where the store's prices include
 * it: D3, D4 ), Put it on sale ( D5: the boxes only, so Save, Discard and the 30-day rule work as before ), what else changes the
 * price ( D11 ), and beside them How shoppers see it ( D6 ): the store card, the product page and a cart line, drawn in the
 * browser ( admin/js/product-pricing-v2.js ) from the store's own settings and words, with the lowest price of the last 30 days
 * as the line shoppers read ( D12: wp_easycart_admin_price_history's form opens from it ).
 *
 * PR 2 ( D7, D8, D13 ): How the price shows ( print_display() ), four tiles over the pricing section's fields: a price range, the price
 * label ( Pro; its places as chips ), sign in to see it, the price per unit.
 *
 * The fields keep their ids and save sections: the price and the compare-at price save with Basics ( the card is the basic
 * section's ), the cost with Pricing ( its input carries data-ecdv2-sec="pricing"; the card names both in data-ecdv2-also, so
 * it shows unsaved for either ). No database change.
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_product_pricing' ) ) :

	/**
	 * The Price card.
	 */
	class wp_easycart_admin_product_pricing {

		/**
		 * The sale picks ( % off ).
		 */
		const SALE_PICKS = array( 10, 20, 25, 50 );

		/**
		 * How the price shows ( PR 2, D7 ): each tile and the pricing section's fields it holds. The fields keep their ids, so the
		 * pricing save posts them as before.
		 */
		const TILES = array(
			'range'  => array( 'show_custom_price_range', 'price_range_low', 'price_range_high' ),
			'label'  => array( 'enable_price_label', 'replace_price_label', 'custom_price_label' ),
			'signin' => array( 'login_for_pricing', 'login_for_pricing_user_level', 'login_for_pricing_label' ),
			'unit'   => array( 'unit_measure', 'unit_measure_unit', 'unit_base' ),
		);

		/**
		 * The fields a tile or its chips set ( their own boxes would only repeat them ): kept on the page, hidden.
		 */
		const DRIVEN = array( 'show_custom_price_range', 'enable_price_label', 'replace_price_label', 'login_for_pricing' );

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
			add_action( 'wp_ajax_ecv2_product_pricing_state', array( __CLASS__, 'ajax_state' ) );
		}

		/**
		 * AJAX ecv2_product_pricing_state ( product_id; the editor's nonce ): after a Save, what the saved price now shows: the lowest
		 * price of the last 30 days ( its line and its form ) and whether an offer applies.
		 */
		public static function ajax_state() {
			ecv2_product_editor_guard();
			global $wpdb;
			$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_product_editor_guard() checked it.
			$row        = ( $product_id > 0 ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, manufacturer_id, price, list_price FROM ec_product WHERE product_id = %d', $product_id ) ) : null;
			if ( ! $row ) {
				wp_send_json_error( array( 'message' => __( 'This product no longer exists.', 'wp-easycart' ) ) );
			}
			$prior = self::prior( $row );
			$out   = array(
				'prior' => $prior,
				'offer' => self::offer_applies( $row ),
			);
			if ( $prior['on'] ) {
				$state        = wp_easycart_admin_price_history::state( $product_id );
				$missing      = $state['reduced'] && null === $state['prior'] && ! wp_easycart_admin_price_history::is_aside( $product_id, $state );
				$out['body']  = wp_easycart_admin_price_history::body_html( $product_id );
				$out['state'] = array( 'warn' => $missing ); /* the script words the state from the form ( paint_prior_state() ) */
			}
			wp_send_json_success( $out );
		}

		/**
		 * The script and styles on the product editor ( an existing product: a new one shows its price in Basics ).
		 */
		public static function enqueue() {
			if ( ! class_exists( 'wp_easycart_admin_product_photo_check' ) || 'edit' !== wp_easycart_admin_product_photo_check::screen() ) {
				return;
			}
			wp_enqueue_style( 'wp-easycart-product-pricing-v2', plugins_url( 'wp-easycart/admin/css/product-pricing-v2.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp-easycart-product-pricing-v2', plugins_url( 'wp-easycart/admin/js/product-pricing-v2.js', EC_PLUGIN_DIRECTORY ), array( 'jquery' ), EC_CURRENT_VERSION, true );
		}

		/**
		 * A phrase of the store's language file, as plain text ( the English when the file lacks it ).
		 *
		 * @param string $section  Language section.
		 * @param string $key      Phrase key.
		 * @param string $fallback English.
		 * @return string
		 */
		public static function phrase( $section, $key, $fallback ) {
			$text = function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->get_text( $section, $key ) : '';
			$text = is_string( $text ) ? trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) : '';
			return ( '' === $text || $key === $text ) ? $fallback : $text;
		}

		/**
		 * How many of the product's variations set their own price ( ec_optionitemquantity.price of -1 = the product's ).
		 *
		 * @param object $product Product row.
		 * @return array total, priced, low, high ( the lowest and highest own price ).
		 */
		public static function variations( $product ) {
			global $wpdb;
			$out = array(
				'total'  => 0,
				'priced' => 0,
				'low'    => null,
				'high'   => null,
			);
			if ( empty( $product->product_id ) || ! ( $product->option_id_1 || $product->option_id_2 || $product->option_id_3 || $product->option_id_4 || $product->option_id_5 ) ) {
				return $out;
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total, SUM( price > -1 ) AS priced, MIN( CASE WHEN price > -1 THEN price END ) AS low, MAX( CASE WHEN price > -1 THEN price END ) AS high FROM ec_optionitemquantity WHERE product_id = %d', (int) $product->product_id ) );
			if ( ! $row ) {
				return $out;
			}
			$out['total']  = (int) $row->total;
			$out['priced'] = (int) $row->priced;
			$out['low']    = ( null === $row->low ) ? null : (float) $row->low;
			$out['high']   = ( null === $row->high ) ? null : (float) $row->high;
			return $out;
		}

		/**
		 * What the store does with VAT on this product's price ( the margin works on the price without it, D4 ).
		 *
		 * @param wp_easycart_admin_details_products_v2 $editor The editor.
		 * @return array included ( the store's prices include VAT ), charges ( the product is charged VAT ), name ( VAT, GST ).
		 */
		public static function vat( $editor ) {
			$facts = method_exists( $editor, 'tax_config_v2' ) ? $editor->tax_config_v2() : array();
			$p     = $editor->product;
			$rates = array();
			if ( ! empty( $facts['classes'] ) && is_array( $facts['classes'] ) ) {
				foreach ( $facts['classes'] as $key => $class ) {
					$rates[ (string) $key ] = ( isset( $class['rate'] ) && null !== $class['rate'] ) ? (float) $class['rate'] : null;
				}
			}
			return array(
				'included' => ! empty( $facts['vat'] ) && ! empty( $facts['vat_included'] ),
				'charges'  => ! empty( $p->vat_rate ),
				'name'     => ! empty( $facts['vat_name'] ) ? (string) $facts['vat_name'] : __( 'VAT', 'wp-easycart' ),
				'class'    => isset( $p->tax_class ) ? (string) $p->tax_class : '',
				'rates'    => (object) $rates, /* tax class => the rate a shopper in the store's country pays ( the Tax section's own list ) */
			);
		}

		/**
		 * The lowest price of the last 30 days, as the preview shows it ( D12 ).
		 *
		 * @param object $product Product row.
		 * @return array on ( the store shows it ), reduced, known ( the note while the saved sale is reduced ), now ( the figure a
		 *               sale started today would show: the lowest price of the last 30 days, counting today's ), price, list.
		 */
		public static function prior( $product ) {
			$out = array(
				'on'      => false,
				'reduced' => false,
				'known'   => '',
				'now'     => null,
				'price'   => (float) $product->price,
				'list'    => (float) $product->list_price,
				'words'   => '',
			);
			if ( ! class_exists( 'wp_easycart_admin_price_history' ) || ! wp_easycart_admin_price_history::available() ) {
				return $out;
			}
			$state          = wp_easycart_admin_price_history::state( (int) $product->product_id );
			$now            = wp_easycart_price_history::prior_price( (int) $product->product_id, true );
			$out['on']      = true;
			$out['reduced'] = ! empty( $state['reduced'] );
			$out['known']   = ( ! empty( $state['reduced'] ) && '' !== $state['text'] ) ? $state['text'] : '';
			$out['now']     = ( null === $now ) ? null : (float) $now;
			$out['words']   = wp_easycart_admin_price_history::note_words();
			return $out;
		}

		/**
		 * Whether a running offer lowers the product's price on its page ( WP EasyCart PRO's Offers ).
		 *
		 * @param object $product Product row.
		 * @return bool
		 */
		public static function offer_applies( $product ) {
			if ( ! class_exists( 'wp_easycart_admin_price_history' ) ) {
				return false;
			}
			return false !== wp_easycart_admin_price_history::offer_price( $product );
		}

		/**
		 * Where the short description shows on this store ( D1 ): the product page ( beside the price, or under Add to cart ), store
		 * cards ( grid tiles, Settings › Products ), quick view.
		 *
		 * @return array key => array( label, on, url ).
		 */
		public static function short_where() {
			$url   = function ( $key ) {
				return class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::page_url( 'products', $key ) : admin_url( 'admin.php?page=wp-easycart-settings&subpage=products&highlight=' . $key );
			};
			$below = (bool) get_option( 'ec_option_short_description_below' );
			return array(
				'page'  => array(
					'label' => $below ? __( 'Product page, under Add to cart', 'wp-easycart' ) : __( 'Product page, beside the price', 'wp-easycart' ),
					'on'    => true,
					'url'   => $url( 'ec_option_short_description_below' ),
				),
				'cards' => array(
					'label' => get_option( 'ec_option_short_description_on_product' ) ? __( 'Store cards', 'wp-easycart' ) : __( 'Store cards: off in Settings', 'wp-easycart' ),
					'on'    => (bool) get_option( 'ec_option_short_description_on_product' ),
					'url'   => $url( 'ec_option_short_description_on_product' ),
				),
				'quick' => array(
					'label' => get_option( 'ec_option_default_quick_view' ) ? __( 'Quick view', 'wp-easycart' ) : __( 'Quick view: off in Settings', 'wp-easycart' ),
					'on'    => (bool) get_option( 'ec_option_default_quick_view' ),
					'url'   => $url( 'ec_option_default_quick_view' ),
				),
			);
		}

		/**
		 * How the price shows ( PR 2, D7 ): the tiles this store offers, each with its words. The price per unit needs 6.0.5's unit
		 * price columns ( wp_easycart_unit_price::ready() ).
		 *
		 * @return array key => array( title, tip, about, fields ).
		 */
		public static function tiles() {
			$tiles = array(
				'range'  => array(
					'title' => __( 'Price range', 'wp-easycart' ),
					'tip'   => __( 'A low and a high price in place of one price, on store cards and the product page: for a product whose price depends on what is chosen. The cart charges the price of what is chosen.', 'wp-easycart' ),
					'about' => __( 'About the price range', 'wp-easycart' ),
				),
				'label'  => array(
					'title' => __( 'Price label', 'wp-easycart' ),
					'tip'   => __( 'A few words beside the price, or in place of it: Made to order, From, Call for price. You choose where it shows.', 'wp-easycart' ),
					'about' => __( 'About the price label', 'wp-easycart' ),
				),
				'signin' => array(
					'title' => __( 'Sign in to see it', 'wp-easycart' ),
					'tip'   => __( 'Only signed-in customers see the price and can buy it; everyone else sees a sign-in button. Useful for wholesale catalogs.', 'wp-easycart' ),
					'about' => __( 'About signing in to see the price', 'wp-easycart' ),
				),
				'unit'   => array(
					'title' => __( 'Price per unit', 'wp-easycart' ),
					'tip'   => __( 'For goods sold by weight, volume, length or in packs: the price per kg, litre, metre or item beside the price, as EU and UK price rules ask.', 'wp-easycart' ),
					'about' => __( 'About the price per unit', 'wp-easycart' ),
				),
			);
			if ( ! class_exists( 'wp_easycart_unit_price' ) || ! wp_easycart_unit_price::ready() ) {
				unset( $tiles['unit'] );
			}
			foreach ( $tiles as $key => $tile ) {
				$tiles[ $key ]['fields'] = self::TILES[ $key ];
			}
			return $tiles;
		}

		/**
		 * The price label is Pro ( D8 ): null while this store can set it, else what the locked tile says and does. The field's
		 * own gate decides ( WP EasyCart PRO answers wp_easycart_admin_product_custom_price_label_change while licensed ); the
		 * words follow the PRO gate: the trial first on the Free plan, Activate, Update or Renew.
		 *
		 * @return array|null state ( upsell, inactive, update, license ), onclick, url, words, chip.
		 */
		public static function label_lock() {
			if ( 'show_pro_required' !== apply_filters( 'wp_easycart_admin_product_custom_price_label_change', 'show_pro_required' ) ) {
				return null;
			}
			$gate = class_exists( 'wp_easycart_admin_pro_gate' ) ? wp_easycart_admin_pro_gate::evaluate( array() ) : array( 'state' => 'upsell' );
			return self::lock_words( $gate, 'advanced' );
		}

		/**
		 * Price breaks and role prices are Pro ( PR 3, D9 / D10 ): null while this store can add them, else what the lock says and
		 * does ( the same PRO versions their saves accept, wp_easycart_admin_pro_gate::MIN_PRO_VERSION ).
		 *
		 * @return array|null As label_lock().
		 */
		public static function price_rules_lock() {
			if ( ! class_exists( 'wp_easycart_admin_pro_gate' ) ) {
				return self::lock_words( array( 'state' => 'upsell' ), 'volume' );
			}
			$gate = wp_easycart_admin_pro_gate::evaluate( array( 'min_version' => wp_easycart_admin_pro_gate::MIN_PRO_VERSION ) );
			return ( isset( $gate['state'] ) && 'enabled' === $gate['state'] ) ? null : self::lock_words( $gate, 'volume' );
		}

		/**
		 * 6.0.9: the lock of another Pro part of the product editor ( the Shipping section's zone limit ), in the same words as the
		 * Price section's: the trial first on the Free plan, else WP EasyCart PRO's own step.
		 *
		 * @param string $feature Upsell feature of the products context.
		 * @return array As lock_words().
		 */
		public static function feature_lock( $feature ) {
			$gate = class_exists( 'wp_easycart_admin_pro_gate' ) ? wp_easycart_admin_pro_gate::evaluate( array() ) : array( 'state' => 'upsell' );
			return self::lock_words( $gate, $feature );
		}

		/**
		 * What a locked Pro part of the Price section says and does: the Free plan the upgrade window ( the trial first, upsell
		 * products › $feature ), an inactive, older or unlicensed WP EasyCart PRO its own step ( the gate's link and words ).
		 *
		 * @param array  $gate    wp_easycart_admin_pro_gate::evaluate().
		 * @param string $feature Upsell feature of the products context.
		 * @return array state, onclick, url, words, chip.
		 */
		private static function lock_words( $gate, $feature ) {
			$state = ( isset( $gate['state'] ) && in_array( $gate['state'], array( 'inactive', 'update', 'license' ), true ) ) ? $gate['state'] : 'upsell';
			if ( 'upsell' === $state ) {
				$trial = class_exists( 'wp_easycart_admin_edition' ) && method_exists( 'wp_easycart_admin_edition', 'offers_trial' ) && wp_easycart_admin_edition::offers_trial();
				return array(
					'state'   => 'upsell',
					'onclick' => class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'products', $feature ) : '',
					'url'     => '',
					/* translators: %s: plan name ( Pro/Premium, Pro or Premium ). */
					'words'   => $trial ? __( 'Try Pro free', 'wp-easycart' ) : sprintf( __( 'Available with %s', 'wp-easycart' ), class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::plan_name() : 'Pro' ),
					'chip'    => class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::badge( 'pro' ) : 'Pro',
				);
			}
			/* An unlicensed WP EasyCart PRO may never have had a license: the plan's chip, and the gate's own words ( Activate your … ). */
			$chips = array(
				'inactive' => __( 'Activate', 'wp-easycart' ),
				'update'   => __( 'Update', 'wp-easycart' ),
				'license'  => class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::badge( 'pro' ) : 'Pro',
			);
			return array(
				'state'   => $state,
				'onclick' => '',
				'url'     => isset( $gate['url'] ) ? (string) $gate['url'] : '',
				'words'   => isset( $gate['desc'] ) ? (string) $gate['desc'] : $chips[ $state ],
				'chip'    => $chips[ $state ],
			);
		}

		/**
		 * The settings and words the script draws with.
		 *
		 * @param wp_easycart_admin_details_products_v2 $editor     The editor.
		 * @param string                                $card_image The product's picture.
		 * @return array
		 */
		public static function config( $editor, $card_image ) {
			global $wpdb;
			$p          = $editor->product;
			$variations = self::variations( $p );
			$locked     = class_exists( 'wp_easycart_product_lock' ) ? wp_easycart_product_lock::locked_fields( $p ) : array();
			$chips      = array();
			/* An extension's own ( the filter the "Also affects pricing" strip read since 6.0.0 ): label, tab, card. */
			foreach ( (array) apply_filters( 'wp_easycart_admin_v2_price_context_chips', array(), $p ) as $chip ) {
				if ( is_array( $chip ) && ! empty( $chip['label'] ) && ! empty( $chip['tab'] ) ) {
					$chips[] = array(
						'label' => wp_strip_all_tags( (string) $chip['label'] ),
						'tab'   => sanitize_key( $chip['tab'] ),
						'card'  => isset( $chip['card'] ) ? (string) $chip['card'] : '',
					);
				}
			}
			return array(
				'product'    => (int) $p->product_id,
				'nonce'      => wp_create_nonce( 'wp-easycart-ecv2-product-editor' ),
				'image'      => (string) $card_image,
				'decimals'   => (int) $editor->currency_decimals(),
				'picks'      => self::SALE_PICKS,
				'locked'     => array(
					'price' => in_array( 'price', $locked, true ),
					'list'  => in_array( 'list_price', $locked, true ),
				),
				'vat'        => self::vat( $editor ),
				'prior'      => self::prior( $p ),
				'offer'      => self::offer_applies( $p ),
				'variations' => $variations,
				'tiers'      => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_pricetier WHERE product_id = %d', (int) $p->product_id ) ),
				'roles'      => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_roleprice WHERE product_id = %d', (int) $p->product_id ) ),
				'chips'      => $chips,
				/* How the price shows ( PR 2 ): which tiles show, and the price label's lock ( null = it can be set ). */
				'display'    => array(
					'tiles' => array_keys( self::tiles() ),
					'lock'  => self::label_lock(),
				),
				/* Price breaks and role prices ( PR 3 ): null = they can be added here. */
				'rules'      => array( 'lock' => self::price_rules_lock() ),
				'store'      => array(
					'you_save'     => function_exists( 'wp_easycart_card_savings_enabled' ) ? wp_easycart_card_savings_enabled() : true,
					'multi_vat'    => (bool) get_option( 'ec_option_show_multiple_vat_pricing' ),
					'short_card'   => (bool) get_option( 'ec_option_short_description_on_product' ),
					'short_below'  => (bool) get_option( 'ec_option_short_description_below' ),
					'metric'       => (bool) get_option( 'ec_option_enable_metric_unit_display' ),
					'subscription' => ! empty( $p->is_subscription_item ),
					'donation'     => ! empty( $p->is_donation ),
					'sq_foot'      => ! empty( $p->pricing_per_sq_foot ),
				),
				/* What shoppers read, in the store's own words. */
				'words'      => array(
					'add_to_cart' => self::phrase( 'product_details', 'product_details_add_to_cart', __( 'Add to cart', 'wp-easycart' ) ),
					'sign_in'     => self::phrase( 'product_page', 'product_page_login_for_price', __( 'Sign in for pricing', 'wp-easycart' ) ),
					'starting_at' => self::phrase( 'product_details', 'product_details_starting_at', __( 'Starting at', 'wp-easycart' ) ),
					'you_save'    => self::phrase( 'product_page', 'product_page_you_save', 'You save [amount] ([percent]%)' ),
					'inc_vat'     => self::phrase( 'product_page', 'product_inc_vat_text', __( 'Inc VAT', 'wp-easycart' ) ),
					'ex_vat'      => self::phrase( 'product_page', 'product_excluding_vat_text', __( 'Excluding VAT', 'wp-easycart' ) ),
					'subtotal'    => self::phrase( 'cart_totals', 'cart_totals_subtotal', __( 'Subtotal', 'wp-easycart' ) ),
					'each'        => self::phrase( 'cart', 'cart_item_each', __( 'each', 'wp-easycart' ) ),
				),
				'text'       => self::text(),
			);
		}

		/**
		 * The script's own words ( the admin's ).
		 *
		 * @return array
		 */
		public static function text() {
			return array(
				/* translators: 1: a percent, e.g. 20, 2: an amount, e.g. $5.20. */
				'on_sale'        => __( 'On sale · %1$s%% off · saves %2$s', 'wp-easycart' ),
				'never_shows'    => __( 'The compare-at price isn’t above the price, so shoppers won’t see it', 'wp-easycart' ),
				/* translators: 1: an amount, e.g. $9.10, 2: a percent, e.g. 44. */
				'profit'         => __( 'Profit %1$s · margin %2$s%%', 'wp-easycart' ),
				/* translators: 1: an amount, e.g. $2.10, 2: a percent, e.g. -12. */
				'loss'           => __( 'Loss %1$s · margin %2$s%%', 'wp-easycart' ),
				'add_cost'       => __( 'Add the cost to see profit and margin', 'wp-easycart' ),
				/* translators: 1: the tax's name, VAT or GST, 2: a percent, e.g. 20, 3: the price without it, e.g. $17.33. */
				'margin_vat'     => __( 'Worked out on the price without its %2$s%% %1$s ( %3$s ), since the %1$s isn’t yours.', 'wp-easycart' ),
				'margin_how'     => __( 'Margin is the profit as a share of the price: ( price − cost ) ÷ price.', 'wp-easycart' ),
				/* translators: %s: a percent, e.g. 20. */
				'pick'           => __( '%s%% off', 'wp-easycart' ),
				/* translators: %s: a percent, e.g. 20. */
				'pick_label'     => __( 'Put it on sale at %s%% off: the price now becomes the compare-at price', 'wp-easycart' ),
				/* translators: %s: a percent, e.g. 20. */
				'pick_again'     => __( 'Make it %s%% off the compare-at price', 'wp-easycart' ),
				/* translators: 1: a percent, e.g. 20, 2: the price it goes back to, e.g. $195.99. */
				'pick_off'       => __( '%1$s%% off is on. Take the sale off: back to %2$s', 'wp-easycart' ),
				/* translators: %s: the price it goes back to, e.g. $195.99. */
				'pick_off_tip'   => __( 'Click again to take the sale off: back to %s', 'wp-easycart' ),
				/* translators: %s: the price, e.g. $195.99. */
				'sale_undone'    => __( 'Sale taken off: back to %s.', 'wp-easycart' ),
				'other_invalid'  => __( 'Enter a percent between 1 and 99.', 'wp-easycart' ),
				/* translators: 1: a percent, e.g. 20, 2: the new price. */
				'sale_done'      => __( 'Now %1$s%% off: %2$s. Save to keep it.', 'wp-easycart' ),
				/* translators: %s: the price. */
				'sale_ended'     => __( 'Sale ended: back to %s. Save to keep it.', 'wp-easycart' ),
				/* translators: 1: variations with a price of their own, 2: every variation. */
				'variation_one'  => __( '%1$d of %2$d variations has its own price', 'wp-easycart' ),
				/* translators: 1: variations with a price of their own, 2: every variation. */
				'variation_many' => __( '%1$d of %2$d variations have their own price', 'wp-easycart' ),
				/* translators: 1: variations with a price of their own, 2: every variation, 3: their prices, e.g. $22.00 – $30.00. */
				'variation_one_range'  => __( '%1$d of %2$d variations sets its own price: %3$s', 'wp-easycart' ),
				/* translators: 1: variations with a price of their own, 2: every variation, 3: their prices, e.g. $22.00 – $30.00. */
				'variation_many_range' => __( '%1$d of %2$d variations set their own price: %3$s', 'wp-easycart' ),
				/* How the price shows ( PR 2 ): what each tile draws. */
				'tile_range_on'        => __( 'in place of one price', 'wp-easycart' ),
				'tile_range_low'       => __( 'Enter the lowest price', 'wp-easycart' ),
				'tile_label_sample'    => __( 'Made to order', 'wp-easycart' ),
				'tile_label_empty'     => __( 'Type the words below', 'wp-easycart' ),
				'tile_label_beside'    => __( 'beside the price', 'wp-easycart' ),
				'tile_label_instead'   => __( 'in place of the price', 'wp-easycart' ),
				'tile_label_nowhere'   => __( 'Choose where it shows', 'wp-easycart' ),
				'tile_label_locked'    => __( 'to add a label', 'wp-easycart' ),
				'tile_signin_any'      => __( 'any signed-in customer', 'wp-easycart' ),
				/* translators: %s: customer roles, e.g. Wholesale, Retail. */
				'tile_signin_roles'    => __( 'for %s', 'wp-easycart' ),
				'tile_signin_off'      => __( 'the price stays hidden until then', 'wp-easycart' ),
				'tile_unit_sample'     => __( 'per kg, litre or metre', 'wp-easycart' ),
				'tile_unit_empty'      => __( 'Enter what one item holds', 'wp-easycart' ),
				'tile_unit_on'         => __( 'beside the price', 'wp-easycart' ),
				'where_card'           => __( 'Store cards', 'wp-easycart' ),
				'where_page'           => __( 'Product page', 'wp-easycart' ),
				'where_cart'           => __( 'Cart', 'wp-easycart' ),
				/* translators: %s: a tile's name, e.g. Price range. */
				'tile_on_said'         => __( '%s: on. Save to keep it.', 'wp-easycart' ),
				/* translators: %s: a tile's name, e.g. Price range. */
				'tile_off_said'        => __( '%s: off. Save to keep it.', 'wp-easycart' ),
				/* Price breaks and role prices ( PR 3 ): the ladder. */
				'ladder_one'           => __( '1 item', 'wp-easycart' ),
				/* translators: 1: a quantity, e.g. 10, 2: a larger one, e.g. 49. */
				'ladder_range'         => __( '%1$d–%2$d items', 'wp-easycart' ),
				/* translators: %d: a quantity, e.g. 50. */
				'ladder_plus'          => __( '%d+ items', 'wp-easycart' ),
				/* translators: %d: a quantity, e.g. 5. */
				'ladder_exactly'       => __( '%d items', 'wp-easycart' ),
				'ladder_base'          => __( 'the price', 'wp-easycart' ),
				'ladder_above'         => __( 'above the price', 'wp-easycart' ),
				/* translators: 1: a quantity, e.g. 12, 2: the price each, 3: the total, 4: what it saves. */
				'ladder_example'       => __( 'Buying %1$d: %1$d × %2$s = %3$s, saves %4$s', 'wp-easycart' ),
				/* translators: 1: a quantity, e.g. 12, 2: the price each, 3: the total, 4: how much more. */
				'ladder_example_more'  => __( 'Buying %1$d: %1$d × %2$s = %3$s, %4$s more than at the price', 'wp-easycart' ),
				'ladder_warn'          => __( 'A break at or above the price charges bulk buyers more each than buying one: the cart takes the break a quantity reaches.', 'wp-easycart' ),
				/* translators: %s: a percent, e.g. 20. */
				'ladder_lower'         => __( 'Lower the breaks by %s%% too', 'wp-easycart' ),
				/* translators: %s: a percent, e.g. 20. */
				'ladder_lowered'       => __( 'Price breaks lowered by %s%%. Save to keep them.', 'wp-easycart' ),
				'tier_each'            => __( 'Price each', 'wp-easycart' ),
				'tier_pct'             => __( 'Percent off the price', 'wp-easycart' ),
				'tier_pct_invalid'     => __( 'Enter a percent between 1 and 99.', 'wp-easycart' ),
				'tier_no_price'        => __( 'Set the price first: a percent off is taken from it.', 'wp-easycart' ),
				'roles_all_priced'     => __( 'Every role has a price for this product.', 'wp-easycart' ),
				'offer'          => __( 'An offer applies', 'wp-easycart' ),
				'tier_one'       => __( '1 price break', 'wp-easycart' ),
				/* translators: %d: how many. */
				'tier_many'      => __( '%d price breaks', 'wp-easycart' ),
				'role_one'       => __( '1 role price', 'wp-easycart' ),
				/* translators: %d: how many. */
				'role_many'      => __( '%d role prices', 'wp-easycart' ),
				/* translators: 1: a percent, e.g. 20, 2: the tax's name, VAT or GST. */
				'includes_vat'   => __( 'Includes %1$s%% %2$s', 'wp-easycart' ),
				'card'           => __( 'Card', 'wp-easycart' ),
				'page'           => __( 'Page', 'wp-easycart' ),
				'cart'           => __( 'Cart', 'wp-easycart' ),
				'no_title'       => __( 'No title yet', 'wp-easycart' ),
				'offer_note'     => __( 'An offer applies on top: see Offers', 'wp-easycart' ),
				'after_save'     => __( 'after you save', 'wp-easycart' ),
				'hidden_label'   => __( 'Shoppers see the label in place of the price here.', 'wp-easycart' ),
				'signin_note'    => __( 'Shoppers who aren’t signed in see a sign-in button in place of the price.', 'wp-easycart' ),
				'sale_lock'      => __( 'The price comes from the service that manages this product, so the sale is set there.', 'wp-easycart' ),
				/* translators: %s: a percent, e.g. 20. */
				'pct_off'        => __( '%s%% off', 'wp-easycart' ),
				/* translators: %s: a percent, e.g. 44. */
				'margin_short'   => __( 'margin %s%%', 'wp-easycart' ),
				'qty'            => __( 'Qty', 'wp-easycart' ),
				'about_margin'   => __( 'About profit and margin', 'wp-easycart' ),
				'prior_after'    => __( 'Shown on this sale after you save', 'wp-easycart' ),
				'prior_reduced'  => __( 'Shown under a reduced price', 'wp-easycart' ),
				'prior_shown'    => __( 'Shown on this sale', 'wp-easycart' ),
				'prior_missing'  => __( 'Missing on this sale', 'wp-easycart' ),
				'prior_aside'    => __( 'Not shown on this sale', 'wp-easycart' ),
				'no_picture'     => __( 'No photo yet', 'wp-easycart' ),
			);
		}

		/**
		 * The Price card, first in Pricing.
		 *
		 * @param wp_easycart_admin_details_products_v2 $editor     The editor.
		 * @param string                                $card_image The product's picture ( the summary column's card has it ).
		 */
		public static function print_card( $editor, $card_image ) {
			$p                  = $editor->product;
			$config             = self::config( $editor, $card_image );
			$text               = $config['text'];
			$editor->price_card = true;
			/* The basic section's card ( price and compare-at price save with Basics ); the cost carries the pricing section. */
			$editor->section_open(
				'basic',
				__( 'Price', 'wp-easycart' ),
				'',
				array(
					'only'    => array( 'price', 'list_price' ),
					'hidden'  => false,
					'heading' => false,
					'class'   => 'ecpp-card',
					'id'      => 'ecpp_card',
					'also'    => 'pricing',
				)
			);
			do_action( 'wp_easycart_admin_product_details_basic_start', $p ); /* a cover over the card ( WP EasyCart PRO: Square's product sync ) */
			echo '<div class="ecpp-layout" id="ecpp_layout">';
			echo '<div class="ecpp-main">';
			echo '<div class="ecpp-row" id="ecpp_row">';
			do_action( 'wp_easycart_admin_product_details_basic_fields' );
			/* The cost ( D2 ): the pricing section's field, here beside the price. */
			$editor->print_cost_v2();
			echo '</div>';

			/* What the numbers say ( D3, D4 ), drawn by the script; the words here are the page's until it runs. */
			echo '<div class="ecpp-says" id="ecpp_says" aria-live="polite"></div>';

			/* Put it on sale ( D5 ). */
			echo '<div class="ecpp-sale" id="ecpp_sale" role="group" aria-labelledby="ecpp_sale_label"' . ( ( $config['locked']['price'] || $config['locked']['list'] ) ? ' hidden' : '' ) . '>';
			echo '<span class="ecpp-sale-label" id="ecpp_sale_label">' . esc_html__( 'Put it on sale', 'wp-easycart' ) . '</span>';
			echo '<span class="ecpp-sale-picks">';
			foreach ( self::SALE_PICKS as $pct ) {
				echo '<button type="button" class="ecpp-pick" data-ecpp-pick="' . esc_attr( $pct ) . '" aria-pressed="false" aria-label="' . esc_attr( sprintf( $text['pick_label'], $pct ) ) . '">' . esc_html( sprintf( $text['pick'], $pct ) ) . '</button>';
			}
			echo '<button type="button" class="ecpp-pick ecpp-pick-other" id="ecpp_other_btn" aria-expanded="false" aria-controls="ecpp_other">' . esc_html__( 'Other…', 'wp-easycart' ) . '</button>';
			echo '</span>';
			echo '<span class="ecpp-other" id="ecpp_other" hidden>';
			echo '<label class="screen-reader-text" for="ecpp_other_pct">' . esc_html__( 'Percent off', 'wp-easycart' ) . '</label>';
			echo '<input type="number" id="ecpp_other_pct" min="1" max="99" step="1" inputmode="numeric" placeholder="15" data-ecdv2-nodirty /><span class="ecpp-other-unit" aria-hidden="true">%</span>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-sm" id="ecpp_other_apply">' . esc_html__( 'Apply', 'wp-easycart' ) . '</button>';
			echo '</span>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-ghost ecpp-end" id="ecpp_end" hidden>' . esc_html__( 'End the sale', 'wp-easycart' ) . '</button>';
			echo '<span class="screen-reader-text" id="ecpp_sale_said" role="status" aria-live="polite"></span>';
			echo '</div>';

			/* Also changes the price ( D11 ). */
			echo '<div class="ecpp-also" id="ecpp_also" hidden><span class="ecpp-also-label">' . esc_html__( 'Also changes the price:', 'wp-easycart' ) . '</span><span class="ecpp-also-chips" id="ecpp_also_chips"></span></div>';
			echo '</div>'; /* .ecpp-main */

			self::print_preview( $editor, $config );
			echo '</div>'; /* .ecpp-layout */
			echo '<script type="application/json" id="ecpp_data">' . wp_json_encode( $config ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON for the script, wp_json_encode() escapes < and >.
			$editor->section_close();
			$editor->price_card = false;
		}

		/**
		 * How shoppers see it ( D6 ): a store card, the product page and a cart line, drawn by the script.
		 *
		 * @param wp_easycart_admin_details_products_v2 $editor The editor.
		 * @param array                                 $config config().
		 */
		public static function print_preview( $editor, $config ) {
			$text = $config['text'];
			echo '<aside class="ecpp-preview" id="ecpp_preview" aria-labelledby="ecpp_preview_title" data-ecdv2-nodirty>';
			echo '<div class="ecpp-preview-head"><h4 class="ecpp-preview-title" id="ecpp_preview_title">' . esc_html__( 'How shoppers see it', 'wp-easycart' ) . '</h4>';
			echo '<span class="ecpp-views" role="group" aria-label="' . esc_attr__( 'Where', 'wp-easycart' ) . '">';
			foreach ( array( 'card', 'page', 'cart' ) as $i => $view ) {
				echo '<button type="button" class="ecpp-view" data-ecpp-view="' . esc_attr( $view ) . '" aria-pressed="' . ( 0 === $i ? 'true' : 'false' ) . '">' . esc_html( $text[ $view ] ) . '</button>';
			}
			echo '</span></div>';
			echo '<div class="ecpp-stage" id="ecpp_stage" data-view="card" aria-live="polite"></div>';
			echo '<div class="ecpp-preview-foot" id="ecpp_preview_foot"></div>';
			/* 6.0.5's lowest price of the last 30 days ( D12 ): the line is drawn in the stage; its form opens from here. */
			if ( class_exists( 'wp_easycart_admin_price_history' ) && method_exists( 'wp_easycart_admin_price_history', 'print_inline' ) ) {
				wp_easycart_admin_price_history::print_inline( $editor->product );
			}
			echo '</aside>';
		}

		/**
		 * A tile's drawing mark ( decorative ).
		 *
		 * @param string $key Tile.
		 * @return string SVG.
		 */
		private static function tile_icon( $key ) {
			$paths = array(
				'range'  => '<path d="M3 12h18M7 8l-4 4 4 4M17 8l4 4-4 4"/>',
				'label'  => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
				'signin' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
				'unit'   => '<path d="M12 3v18M5 7h14M5 7l-3 7a3 3 0 0 0 6 0zM19 7l-3 7a3 3 0 0 0 6 0z"/>',
			);
			return '<svg class="ecpp-tile-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ( isset( $paths[ $key ] ) ? $paths[ $key ] : '' ) . '</svg>';
		}

		/**
		 * How the price shows ( PR 2, D7, D8 ): four tiles over the pricing section's fields ( the card that was Cost and price
		 * display ). A tile switches its setting on or off and opens its boxes under the tiles; the preview beside the price
		 * follows. The price label's places are chips ( saved as enable_price_label 1–7, as before ). Fields the tiles don't know
		 * ( an extension's, from wp_easycart_admin_product_details_pricing_fields_list ) and what hooks the section's action still
		 * print, under the tiles.
		 *
		 * @param wp_easycart_admin_details_products_v2 $editor The editor.
		 */
		public static function print_display( $editor ) {
			$p     = $editor->product;
			$tiles = self::tiles();
			$lock  = self::label_lock();
			$on    = array(
				'range'  => ! empty( $p->show_custom_price_range ),
				'label'  => ! $lock && (int) $p->enable_price_label > 0,
				'signin' => ! empty( $p->login_for_pricing ),
				'unit'   => isset( $p->unit_measure ) && (float) $p->unit_measure > 0,
			);
			$known = array( 'product_cost' );
			foreach ( self::TILES as $fields ) {
				$known = array_merge( $known, $fields );
			}
			/* The sign-in tile's boxes in its own words ( its ⓘ says what it does, so no paragraph under the roles ). */
			$sign_in = self::phrase( 'product_page', 'product_page_login_for_price', __( 'Sign in for pricing', 'wp-easycart' ) );
			$reword  = function ( $fields ) use ( $sign_in ) {
				foreach ( $fields as $i => $field ) {
					if ( ! is_array( $field ) || ! isset( $field['name'] ) ) {
						continue;
					}
					if ( 'login_for_pricing_user_level' === $field['name'] ) {
						$fields[ $i ]['label']      = __( 'Who can see it', 'wp-easycart' );
						$fields[ $i ]['data_label'] = __( 'Any signed-in customer', 'wp-easycart' );
						unset( $fields[ $i ]['message'] );
					} elseif ( 'login_for_pricing_label' === $field['name'] ) {
						$fields[ $i ]['label'] = __( 'Button words', 'wp-easycart' );
						/* translators: %s: the store's own words for the button, e.g. Sign in for pricing. */
						$fields[ $i ]['placeholder'] = sprintf( __( 'Empty: “%s”', 'wp-easycart' ), $sign_in );
					}
				}
				return $fields;
			};
			add_filter( 'wp_easycart_admin_product_details_pricing_fields_list', $reword, 200 );
			$editor->section_open(
				'pricing',
				__( 'How the price shows', 'wp-easycart' ),
				__( 'Each one changes what shoppers see; the preview follows.', 'wp-easycart' ),
				array(
					'except' => $known,
					'class'  => 'ecpp-shows',
					'id'     => 'ecpp_shows',
				)
			);
			echo '<ul class="ecpp-tiles" id="ecpp_tiles">';
			foreach ( $tiles as $key => $tile ) {
				$locked = ( 'label' === $key && $lock );
				echo '<li class="ecpp-tile' . ( $on[ $key ] ? ' is-on' : '' ) . ( $locked ? ' is-locked' : '' ) . '" data-ecpp-tile="' . esc_attr( $key ) . '">';
				echo '<span class="ecpp-tile-head">';
				if ( $locked ) {
					/* The Free plan: the upgrade ( the trial first ); an inactive, older or unlicensed WP EasyCart PRO: its own step. */
					$chip_class = 'ecv2-chip ecv2-chip-plan ecpp-tile-chip' . ( class_exists( 'wp_easycart_admin_upsell' ) ? ' ' . wp_easycart_admin_upsell::chip_state( $lock['chip'] ) : '' );
					$inner      = self::tile_icon( $key ) . '<span class="ecpp-tile-title">' . esc_html( $tile['title'] ) . '</span><span class="' . esc_attr( trim( $chip_class ) ) . '">' . esc_html( $lock['chip'] ) . '</span>';
					if ( '' !== $lock['url'] ) {
						echo '<a class="ecpp-tile-btn ecpp-tile-lock" id="ecpp_tile_' . esc_attr( $key ) . '" href="' . esc_url( $lock['url'] ) . '" aria-describedby="ecpp_draw_' . esc_attr( $key ) . '">' . $inner . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner is built from esc_html() / esc_attr() and a static SVG.
					} else {
						echo '<button type="button" class="ecpp-tile-btn ecpp-tile-lock" id="ecpp_tile_' . esc_attr( $key ) . '" onclick="' . esc_attr( $lock['onclick'] ) . '" aria-describedby="ecpp_draw_' . esc_attr( $key ) . '">' . $inner . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner is built from esc_html() / esc_attr() and a static SVG.
					}
				} else {
					echo '<button type="button" class="ecpp-tile-btn" id="ecpp_tile_' . esc_attr( $key ) . '" role="switch" aria-checked="' . ( $on[ $key ] ? 'true' : 'false' ) . '" aria-controls="ecpp_set_' . esc_attr( $key ) . '" aria-describedby="ecpp_draw_' . esc_attr( $key ) . '" data-ecpp-tile-switch="' . esc_attr( $key ) . '">';
					echo self::tile_icon( $key ) . '<span class="ecpp-tile-title">' . esc_html( $tile['title'] ) . '</span><span class="ecpp-tile-track" aria-hidden="true"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
					echo '</button>';
				}
				echo $editor->tip_v2( $tile['tip'], $tile['about'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tip_v2() escapes its parts.
				echo '</span>';
				/* What it shows: the script draws it from the boxes ( the words here are for a page without it ). */
				echo '<span class="ecpp-tile-draw" id="ecpp_draw_' . esc_attr( $key ) . '">' . esc_html( $locked ? $lock['words'] : $tile['tip'] ) . '</span>';
				echo '</li>';
			}
			echo '</ul>';

			echo '<div class="ecpp-sets" id="ecpp_sets">';
			foreach ( $tiles as $key => $tile ) {
				$locked = ( 'label' === $key && $lock );
				echo '<div class="ecpp-set" id="ecpp_set_' . esc_attr( $key ) . '" data-ecpp-set="' . esc_attr( $key ) . '" role="group" aria-labelledby="ecpp_set_' . esc_attr( $key ) . '_title"' . ( ( $on[ $key ] && ! $locked ) ? '' : ' hidden' ) . '>';
				echo '<h4 class="ecpp-set-title" id="ecpp_set_' . esc_attr( $key ) . '_title">' . self::tile_icon( $key ) . esc_html( $tile['title'] ) . '</h4>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
				$driven = array_values( array_intersect( $tile['fields'], self::DRIVEN ) );
				$boxes  = array_values( array_diff( $tile['fields'], self::DRIVEN ) );
				if ( $driven ) {
					/* The switch ( and the label's places ) the tile and its chips set: on the page for the save, never shown. */
					echo '<div class="ecpp-driven" hidden>';
					$editor->print_pricing_group_v2( $driven, true );
					echo '</div>';
				}
				if ( 'label' === $key && ! $locked ) {
					/* D8: where the label shows, as three chips ( enable_price_label 1–7 ), and "Instead of the price". */
					echo '<div class="ecpp-where" role="group" aria-labelledby="ecpp_where_label"><span class="ecpp-where-label" id="ecpp_where_label">' . esc_html__( 'Show it on', 'wp-easycart' ) . '</span>';
					foreach ( array( 'card', 'page', 'cart' ) as $place ) {
						echo '<button type="button" class="ecpp-pick" data-ecpp-where="' . esc_attr( $place ) . '" aria-pressed="false">' . esc_html( self::text()[ 'where_' . $place ] ) . '</button>';
					}
					echo '<span class="ecpp-where-sep" aria-hidden="true"></span><button type="button" class="ecpp-pick" data-ecpp-instead aria-pressed="' . ( ! empty( $p->replace_price_label ) ? 'true' : 'false' ) . '">' . esc_html__( 'Instead of the price', 'wp-easycart' ) . '</button>';
					echo '</div>';
				}
				$labels = array();
				if ( 'range' === $key ) {
					$labels = array(
						'price_range_low'  => __( 'From', 'wp-easycart' ),
						'price_range_high' => __( 'To', 'wp-easycart' ),
					);
				} elseif ( 'label' === $key ) {
					$labels = array( 'custom_price_label' => __( 'The words', 'wp-easycart' ) );
				}
				echo '<div class="ecpp-set-boxes">';
				$editor->print_pricing_group_v2( $boxes, true, $labels );
				echo '</div>';
				echo '</div>';
			}
			echo '</div>';
			echo '<span class="screen-reader-text" id="ecpp_tile_said" role="status" aria-live="polite"></span>';

			/* Fields the tiles don't know and whatever else hooks the section ( a cover over it: WP EasyCart PRO's Square sync ). */
			ob_start();
			do_action( 'wp_easycart_admin_product_details_pricing_fields', $p );
			$more = ob_get_clean();
			if ( '' !== trim( preg_replace( '#<div class="ecdv2-grid">\s*</div>#', '', $more ) ) ) {
				echo '<div class="ecpp-more">' . $more . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the editor's own field printers escape what they print.
			}
			remove_filter( 'wp_easycart_admin_product_details_pricing_fields_list', $reword, 200 );
			$editor->section_close();
		}
	}

	wp_easycart_admin_product_pricing::init();

endif;
