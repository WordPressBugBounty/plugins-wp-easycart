<?php
/**
 * WP EasyCart — the set-up abilities for AI assistants ( 6.0.7 ): where set-up stands, the store's location and settings, tax,
 * shipping, products and policy pages. Each wraps the code the guided setup's pages run ( wp_easycart_admin_setup and its areas,
 * wp_easycart_tax_setup, wp_easycart_admin_setup_shipping, wp_easycart_admin_product_builder, the setup wizard, the settings
 * engine ); see wp_easycart_abilities for the rules every ability follows.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities_setup' ) ) :

	/**
	 * The set-up abilities.
	 */
	class wp_easycart_abilities_setup {

		/** Settings pages assistants never change ( payments, checkout protection, the admin's own settings ). */
		public static function blocked_pages() {
			/**
			 * Settings pages an AI assistant can read but never change.
			 *
			 * @since 6.0.7
			 * @param array $pages Page slugs.
			 */
			return (array) apply_filters( 'wp_easycart_abilities_blocked_pages', array( 'payment', 'checkout-protection', 'admin' ) );
		}

		/** Settings assistants never change, wherever they are declared. */
		public static function blocked_keys() {
			/**
			 * Settings an AI assistant can read but never change.
			 *
			 * @since 6.0.7
			 * @param array $keys Option keys.
			 */
			return (array) apply_filters( 'wp_easycart_abilities_blocked_keys', array( wp_easycart_abilities::READ_OPTION, wp_easycart_abilities::CHANGE_OPTION, 'ec_option_allow_tracking' ) );
		}

		/**
		 * The definitions ( see wp_easycart_abilities::definitions() ).
		 *
		 * @return array
		 */
		public static function definitions() {
			$settings = array( 'wpec_settings' );
			$products = array( 'wpec_products' );
			$any      = array( 'wpec_manager', 'wpec_settings', 'wpec_orders', 'wpec_products', 'wpec_reports' );
			$plan_id  = array(
				'plan_id' => array(
					'type'        => 'string',
					'description' => 'The plan_id the preview answered.',
				),
			);
			return array(
				'get-store-overview' => array(
					'label'       => __( 'Get store overview', 'wp-easycart' ),
					'description' => 'Start here. Where this WP EasyCart store\'s set-up stands: the store, plan, country, currency and units, each set-up area ( store details, products, shipping, tax, payments, checkout, emails, storefront ) with its status and a sentence, problems worth a look, whether AI assistants may make changes, and how many tools the store offers ( if your list of WP EasyCart tools is shorter, the store was updated since you connected: ask the store owner to start a new chat or reconnect ).',
					'category'    => 'wp-easycart-setup',
					'caps'        => $any,
					'callback'    => array( __CLASS__, 'store_overview' ),
				),
				'get-setup-steps'    => array(
					'label'       => __( 'Get set-up steps', 'wp-easycart' ),
					'description' => 'One set-up area\'s steps: what is done, what is missing and what needs WP EasyCart Pro, with the ways it can be set up and links to the store owner\'s screens. Use it for payments: you cannot connect payments, so give the store owner the links.',
					'category'    => 'wp-easycart-setup',
					'caps'        => $settings,
					'input'       => array(
						'area' => array(
							'type' => 'string',
							'enum' => array( 'store', 'products', 'accounts', 'shipping', 'tax', 'payments', 'checkout', 'protection', 'emails', 'storefront' ),
						),
					),
					'required'    => array( 'area' ),
					'callback'    => array( __CLASS__, 'setup_steps' ),
				),
				'get-settings'       => array(
					'label'       => __( 'Get settings', 'wp-easycart' ),
					'description' => 'Read WP EasyCart settings. With no page: the settings pages ( slug, title ). With a page: its settings ( key, label, type, current value and its words, choices, whether the plan locks it ). With search: settings whose label or key matches. Secret values ( keys, passwords ) are never shown.',
					'category'    => 'wp-easycart-setup',
					'caps'        => $settings,
					'input'       => array(
						'page'   => array(
							'type'        => 'string',
							'description' => 'A settings page slug from the list, such as checkout, shipping-settings, tax, account, initial-setup.',
						),
						'search' => array(
							'type'        => 'string',
							'description' => 'Words to find settings by, such as "guest checkout".',
						),
					),
					'callback'    => array( __CLASS__, 'get_settings' ),
				),
				'preview-settings'   => array(
					'label'       => __( 'Preview setting changes', 'wp-easycart' ),
					'description' => 'Preview changes before making them: the store\'s location ( country and currency, which also set how money is written and the units ), the store\'s clock ( time_zone: WordPress\'s time zone, which store hours, pickup times and order dates read; get-store-overview says when it looks wrong ) and any settings ( page, key, value as get-settings shows them ). Answers each change from and to, anything refused and why, and a plan_id. Show the store owner the changes, then apply with update-settings. Payment settings, checkout protection and secrets are refused.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'preview',
					'caps'        => $settings,
					'input'       => array(
						'country'   => array(
							'type'        => 'string',
							'description' => 'Where the business is, ISO 3166 code such as GB or US.',
						),
						'time_zone' => array(
							'type'        => 'string',
							'description' => 'A named time zone such as America/Los_Angeles, or a city in it ( "Los Angeles" ); never a fixed offset, which misses daylight saving time. It is WordPress\'s own setting, so the whole site follows it.',
						),
						'currency' => array(
							'type'        => 'string',
							'description' => 'What the store sells in, ISO 4217 code such as GBP. Leave out for the country\'s own.',
						),
						'settings' => array(
							'type'                 => array( 'array', 'object' ),
							'description'          => 'The settings to change: a list of { page, key, value }, or an object of key => value such as {"ec_option_use_order_notes": true}. A key\'s page is found when page is left out.',
							'items'                => array(
								'type'       => 'object',
								'properties' => array(
									'page'  => array( 'type' => 'string' ),
									'key'   => array( 'type' => 'string' ),
									'value' => array( 'type' => array( 'string', 'number', 'boolean' ) ),
								),
								'required'   => array( 'key', 'value' ),
							),
							'additionalProperties' => array( 'type' => array( 'string', 'number', 'boolean' ) ),
						),
					),
					'callback'    => array( __CLASS__, 'preview_settings' ),
				),
				'update-settings'    => array(
					'label'       => __( 'Apply setting changes', 'wp-easycart' ),
					'description' => 'Make the changes a preview-settings answer listed, by its plan_id ( 30 minutes ). Refused when something changed since: preview again. Answers the change\'s batch id for undo-change.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'change',
					'caps'        => $settings,
					'input'       => $plan_id,
					'required'    => array( 'plan_id' ),
					'callback'    => array( __CLASS__, 'update_settings' ),
				),
				'preview-tax-setup'  => array(
					'label'       => __( 'Preview tax setup', 'wp-easycart' ),
					'description' => 'The tax settings WP EasyCart recommends for a country ( sales tax by US state, GST / HST and PST by Canadian province, VAT or GST elsewhere ) with the store owner\'s answers, what applying them would change, notes, and a plan_id for apply-tax-setup. US and Canadian stores need state.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'preview',
					'caps'        => $settings,
					'input'       => array(
						'country'            => array(
							'type'        => 'string',
							'description' => 'ISO 3166 code; the store\'s country when left out.',
						),
						'state'              => array(
							'type'        => 'string',
							'description' => 'The US state or Canadian province the business is in, such as TX or ON.',
						),
						'prices_include_tax' => array(
							'type'        => 'boolean',
							'description' => 'VAT / GST countries: whether the prices typed include it.',
						),
						'eu_customers'       => array(
							'type'        => 'string',
							'enum'        => array( 'home', 'oss' ),
							'description' => 'EU stores: other EU consumers pay the store\'s rate ( home ) or their own country\'s ( oss ).',
						),
						'canada_pst'         => array(
							'type'        => 'string',
							'enum'        => array( 'home', 'all' ),
							'description' => 'Canadian stores: charge PST in the home province only, or every province the store is registered in.',
						),
					),
					'callback'    => array( __CLASS__, 'preview_tax' ),
				),
				'apply-tax-setup'    => array(
					'label'       => __( 'Apply tax setup', 'wp-easycart' ),
					'description' => 'Apply the recommendation a preview-tax-setup answer showed, by its plan_id. A snapshot is kept: undo-change puts the old tax settings back for a week. Or send keep true to keep the store\'s own tax settings instead ( a rate that includes city or county tax, say ): nothing changes and the recommendation stops showing until it changes.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'change',
					'caps'        => $settings,
					'input'       => array_merge(
						$plan_id,
						array(
							'keep' => array(
								'type'        => 'boolean',
								'description' => 'Keep the store\'s own tax settings instead of the recommendation.',
							),
						)
					),
					'required'    => array( 'plan_id' ),
					'callback'    => array( __CLASS__, 'apply_tax' ),
				),
				'preview-shipping'   => array(
					'label'       => __( 'Preview shipping', 'wp-easycart' ),
					'description' => 'How shoppers pay for shipping now and the ways that work in this store\'s country ( own rates, carriers\' live rates, Royal Mail … ) with what each needs ( Pro, an extension ). Ask for changes ( a way, how own rates are worked out, starter rates, free shipping over an amount, where the store ships ) to get them listed with a plan_id for set-shipping. Add check to see the rates a sample order gets now ( before the changes asked for; live quotes from carriers are never in it, see sample_note ).',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'preview',
					'caps'        => $settings,
					'input'       => array(
						'way'                => array(
							'type'        => 'string',
							'description' => 'A way key from ways, such as own or none.',
						),
						'own_rates_by'       => array(
							'type'        => 'string',
							'enum'        => array( 'method', 'price', 'weight', 'quantity', 'percentage' ),
							'description' => 'Own rates: flat rates you name ( method ), or by order total, weight, number of items or a percentage.',
						),
						'add_starter_rates'  => array(
							'type'        => 'boolean',
							'description' => 'Add WP EasyCart\'s starter rates for that way of working out rates, while it has none.',
						),
						'free_shipping_over' => array(
							'type'        => array( 'number', 'string' ),
							'description' => 'Free shipping over this order amount ( on the cheapest flat rate ); 0 takes it off.',
						),
						'ship_to'            => array(
							'type'        => 'string',
							'enum'        => array( 'country', 'region', 'world' ),
							'description' => 'Where the store ships: its own country, its region, or the world.',
						),
						'check'              => array(
							'type'       => 'object',
							'properties' => array(
								'country'  => array( 'type' => 'string' ),
								'state'    => array( 'type' => 'string' ),
								'zip'      => array( 'type' => 'string' ),
								'subtotal' => array( 'type' => 'number' ),
								'weight'   => array( 'type' => 'number' ),
								'quantity' => array( 'type' => 'integer' ),
							),
						),
					),
					'callback'    => array( __CLASS__, 'preview_shipping' ),
				),
				'set-shipping'       => array(
					'label'       => __( 'Apply shipping changes', 'wp-easycart' ),
					'description' => 'Make the shipping changes a preview-shipping answer listed, by its plan_id. Answers the batch id for undo-change.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'change',
					'caps'        => $settings,
					'input'       => $plan_id,
					'required'    => array( 'plan_id' ),
					'callback'    => array( __CLASS__, 'set_shipping' ),
				),
				'list-product-kinds' => array(
					'label'       => __( 'List product kinds', 'wp-easycart' ),
					'description' => 'What a WP EasyCart product can be ( clothing, food, an eBook, a class, a membership, a gift card … ): each kind\'s id for create-product, whether it ships, is a download, a subscription or needs Pro, and the store\'s categories, brands and plan limits. Pick the kind that matches what the store owner sells; when none does ( a coffee maker, a skillet ), use general ( Physical item: it ships to the customer ) or another general kind ( group general, such as x-service ) and give create-product made_as with what it is.',
					'category'    => 'wp-easycart-setup',
					'caps'        => $products,
					'callback'    => array( __CLASS__, 'product_kinds' ),
				),
				'create-product'     => array(
					'label'       => __( 'Create a product', 'wp-easycart' ),
					'description' => 'Create one product the way Products › Add product does. It starts as a draft, not shown on the store, for the store owner to check and switch on. Photos are media library ids ( find-media, or add-media-from-url for a web address ). Options make variations, such as Size with S, M and L, and a choice can add to the price ( a bigger size costs more ); a saved option set is used by its id ( list-option-sets ), as it is. Pro adds saved modifiers, modifiers made for the product ( gift wrap +$5 ), questions customers answer ( a name to engrave ), each variation\'s own SKU, price, weight and stock, and photos for each choice. Things that need Pro are refused on the Free plan with what it needs. The answer lists warnings to show the store owner. Change it later with preview-product-setup.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'change',
					'caps'        => $products,
					'input'       => self::product_input(),
					'required'    => array( 'kind', 'name' ),
					'callback'    => array( __CLASS__, 'create_product' ),
				),
				'draft-policy'       => array(
					'label'       => __( 'Draft a policy', 'wp-easycart' ),
					'description' => 'The text WP EasyCart drafts from the store\'s own answers for its terms and conditions, privacy policy or returns and refunds page. Nothing is saved; create-policy-page makes it a draft page.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'preview',
					'caps'        => $settings,
					'input'       => array(
						'type' => array(
							'type' => 'string',
							'enum' => array( 'terms', 'privacy', 'returns' ),
						),
					),
					'required'    => array( 'type' ),
					'callback'    => array( __CLASS__, 'draft_policy' ),
				),
				'create-policy-page' => array(
					'label'       => __( 'Create a policy page', 'wp-easycart' ),
					'description' => 'Make a draft WordPress page with WP EasyCart\'s terms, privacy or returns text, with a description for search engines ( the one given, else the page\'s opening words ). It is never published: the store owner reads it, edits it and publishes it.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'change',
					'caps'        => $settings,
					'input'       => array(
						'type'        => array(
							'type' => 'string',
							'enum' => array( 'terms', 'privacy', 'returns' ),
						),
						'description' => array(
							'type'        => 'string',
							'description' => 'The page\'s description for search engines ( one line, at most 155 characters ).',
						),
					),
					'required'    => array( 'type' ),
					'callback'    => array( __CLASS__, 'create_policy_page' ),
				),
			);
		}

		/* ---- Overview and steps ---- */

		/**
		 * Where set-up stands.
		 *
		 * @return array
		 */
		public static function store_overview() {
			global $wpdb;
			$areas = array();
			$ready = 0;
			$first = 0;
			foreach ( wp_easycart_admin_setup::areas() as $slug => $area ) {
				if ( method_exists( $area, 'parent' ) && '' !== $area->parent() ) {
					continue; /* a part of another area ( Rates, Carriers & labels: Shipping ) */
				}
				$summary = wp_easycart_admin_setup::summary_of( $area );
				$areas[] = array(
					'area'        => $slug,
					'title'       => $area->title(),
					'stage'       => $area->stage(),
					'status'      => $summary['status'],
					'status_text' => wp_easycart_admin_setup::status_label( $summary['status'] ),
					'sentence'    => self::text( $summary['sentence'] ),
					'more'        => array_values( array_filter( array_map( array( __CLASS__, 'text' ), (array) $summary['lines'] ) ) ),
					'url'         => $area->url(),
				);
				if ( 'first_sale' === $area->stage() ) {
					++$first;
					if ( in_array( $summary['status'], array( 'ready', 'own', 'off' ), true ) ) {
						++$ready;
					}
				}
			}
			$worth = array();
			foreach ( wp_easycart_admin_setup::worth() as $item ) {
				$worth[] = array(
					'area'  => $item['area'],
					'tone'  => $item['tone'],
					'title' => self::text( $item['title'] ),
					'text'  => self::text( $item['text'] ),
					'fix'   => self::text( $item['fix_label'] ),
					'url'   => (string) $item['fix_url'],
				);
			}
			$products = $wpdb->get_row( 'SELECT COUNT(*) AS total, SUM( activate_in_store = 1 ) AS active FROM ec_product' );
			$orders   = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_order LEFT JOIN ec_orderstatus ON ( ec_orderstatus.status_id = ec_order.orderstatus_id ) WHERE ec_orderstatus.is_approved = 1' );
			$store    = array(
				'name'                  => class_exists( 'wp_easycart_business' ) && '' !== trim( (string) wp_easycart_business::name() ) ? (string) wp_easycart_business::name() : get_bloginfo( 'name' ),
				'site'                  => home_url( '/' ),
				'wp_easycart'           => defined( 'EC_CURRENT_VERSION' ) ? str_replace( '_', '.', EC_CURRENT_VERSION ) : '',
				'wp_easycart_pro'       => defined( 'WP_EASYCART_ADMIN_PRO_VERSION' ) ? WP_EASYCART_ADMIN_PRO_VERSION : '',
				'plan'                  => class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::tier() : 'free',
				'plan_name'             => class_exists( 'wp_easycart_admin_edition' ) ? wp_strip_all_tags( wp_easycart_admin_edition::plan_name() ) : '',
				'country'               => class_exists( 'wp_easycart_carriers' ) ? wp_easycart_carriers::store_country() : '',
				'currency'              => (string) get_option( 'ec_option_base_currency', 'USD' ),
				'weight_unit'           => (string) get_option( 'ec_option_paypal_weight_unit', 'lbs' ),
				'size_unit'             => get_option( 'ec_option_enable_metric_unit_display' ) ? 'cm' : 'in',
				'products'              => (int) ( $products ? $products->total : 0 ),
				'products_on'           => (int) ( $products ? $products->active : 0 ),
				'paid_orders'           => $orders,
				'assistants_may_change' => wp_easycart_abilities::changes_on(),
				'assistant_tools'       => wp_easycart_abilities::tool_count(),
				'assistant_tools_note'  => wp_easycart_abilities::tool_list_note(),
			);
			/* 6.0.7 ( case study L13 ): the clock store hours and pickup times are read in, and when it can't be the store's. */
			if ( class_exists( 'wp_easycart_store_clock' ) ) {
				$clock               = wp_easycart_store_clock::current();
				$store['time_zone']  = '' !== $clock['zone'] ? $clock['zone'] : wp_easycart_store_clock::label( '', $clock['offset'] );
				$problem             = wp_easycart_store_clock::problem();
				if ( $problem ) {
					$store['time_zone_problem'] = $problem['text'] . ' ' . ( '' !== $problem['zone'] ? sprintf( /* translators: %s: zone id */ __( 'preview-settings with time_zone "%s" fixes it ( the owner confirms: it is the whole site’s clock ).', 'wp-easycart' ), $problem['zone'] ) : __( 'Ask the owner which zone the store is in, then preview-settings with time_zone.', 'wp-easycart' ) );
				}
			}
			/* 6.0.7 ( case study L24 ): product pages without a description for search engines, which update-products writes. An SEO
			   plugin keeps its own, so none is counted then. */
			if ( ! class_exists( 'wp_easycart_product_schema' ) || ! method_exists( 'wp_easycart_product_schema', 'seo_plugin' ) || '' === (string) wp_easycart_product_schema::seo_plugin() ) {
				$store['products_without_search_description'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_product WHERE activate_in_store = 1 AND ( seo_description IS NULL OR seo_description = '' )" );
				if ( $store['products_without_search_description'] > 0 ) {
					$store['products_without_search_description_how'] = __( 'update-products writes seo_description ( one line, at most 155 characters ) for up to 50 products a call.', 'wp-easycart' );
				}
			}
			/* translators: 1: areas ready, 2: areas needed before the first sale, 3: problems */
			$summary = sprintf( __( '%1$d of %2$d areas needed for a first sale are set up; %3$d things worth a look.', 'wp-easycart' ), $ready, $first, count( $worth ) );
			if ( ! $store['assistants_may_change'] ) {
				$summary .= ' ' . __( 'This store doesn’t let AI assistants make changes yet ( see the AI assistants link ).', 'wp-easycart' );
			}
			return wp_easycart_abilities::answer(
				$summary,
				array(
					'store' => $store,
					'areas' => $areas,
					'worth' => $worth,
				),
				array(
					__( 'Store setup', 'wp-easycart' )   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=home' ),
					__( 'AI assistants', 'wp-easycart' ) => wp_easycart_abilities::settings_url(),
				)
			);
		}

		/**
		 * One area's steps.
		 *
		 * @param array $in area.
		 * @return array|WP_Error
		 */
		public static function setup_steps( $in ) {
			$slug = isset( $in['area'] ) ? sanitize_key( (string) $in['area'] ) : '';
			$area = wp_easycart_admin_setup::area( $slug );
			if ( ! $area ) {
				return new WP_Error( 'wp_easycart_area', __( 'Unknown set-up area.', 'wp-easycart' ) );
			}
			$summary = wp_easycart_admin_setup::summary_of( $area );
			$way     = '';
			if ( method_exists( $area, 'current_way' ) ) {
				$way = (string) $area->current_way();
			} elseif ( method_exists( $area, 'current_ways' ) ) {
				$ways = (array) $area->current_ways();
				$way  = (string) reset( $ways );
			}
			$steps = array();
			if ( method_exists( $area, 'steps' ) ) {
				try {
					foreach ( (array) $area->steps( $way ) as $step ) {
						$steps[] = array(
							'key'   => isset( $step['key'] ) ? (string) $step['key'] : '',
							'state' => isset( $step['state'] ) ? (string) $step['state'] : '',
							'title' => self::text( isset( $step['title'] ) ? $step['title'] : '' ),
							'text'  => self::text( isset( $step['text'] ) ? $step['text'] : '' ),
						);
					}
				} catch ( Throwable $e ) {
					$steps = array();
				}
			}
			$ways = array();
			if ( method_exists( $area, 'ways' ) ) {
				foreach ( (array) $area->ways() as $key => $info ) {
					$info   = (array) $info;
					$lock   = method_exists( $area, 'way_lock' ) ? (string) $area->way_lock(
						array_merge(
							array(
								'key'       => $key,
								'plan'      => '',
								'extension' => '',
							),
							$info
						)
					) : '';
					$ways[] = array(
						'key'    => (string) $key,
						'title'  => self::text( isset( $info['title'] ) ? $info['title'] : $key ),
						'desc'   => self::text( isset( $info['desc'] ) ? $info['desc'] : '' ),
						'plan'   => isset( $info['plan'] ) ? (string) $info['plan'] : '',
						'needs'  => $lock,
						'in_use' => (string) $key === $way,
					);
				}
			}
			$worth = array();
			foreach ( wp_easycart_admin_setup::worth( $slug ) as $item ) {
				$worth[] = array(
					'title' => self::text( $item['title'] ),
					'text'  => self::text( $item['text'] ),
					'url'   => (string) $item['fix_url'],
				);
			}
			$out = array(
				'area'   => $slug,
				'status' => $summary['status'],
				'steps'  => $steps,
				'worth'  => $worth,
			);
			if ( $ways ) {
				$out['ways'] = $ways;
			}
			if ( 'payments' === $slug ) {
				$out['note'] = __( 'An AI assistant can’t connect payments or enter payment keys. The store owner connects Stripe, Square or PayPal on the Payments set-up page.', 'wp-easycart' );
			}
			return wp_easycart_abilities::answer(
				$area->title() . ': ' . self::text( $summary['sentence'] ),
				$out,
				array( $area->title() => $area->url() )
			);
		}

		/* ---- Settings ---- */

		/**
		 * Read settings.
		 *
		 * @param array $in page, search.
		 * @return array|WP_Error
		 */
		public static function get_settings( $in ) {
			$pages  = wp_easycart_admin_settings_registry::pages();
			$slug   = isset( $in['page'] ) ? sanitize_key( (string) $in['page'] ) : '';
			$search = isset( $in['search'] ) ? strtolower( trim( sanitize_text_field( (string) $in['search'] ) ) ) : '';
			if ( '' === $slug && '' === $search ) {
				$list = array();
				foreach ( $pages as $page_slug => $page ) {
					if ( isset( $page['host'] ) && 'settings' !== $page['host'] ) {
						continue;
					}
					$list[] = array(
						'page'       => $page_slug,
						'title'      => self::text( isset( $page['title'] ) ? $page['title'] : $page_slug ),
						'can_change' => ! in_array( $page_slug, self::blocked_pages(), true ),
					);
				}
				/* translators: %d: number of settings pages */
				return wp_easycart_abilities::answer( sprintf( __( '%d settings pages. Ask for one by its page slug.', 'wp-easycart' ), count( $list ) ), array( 'pages' => $list ) );
			}
			if ( '' !== $slug && ! isset( $pages[ $slug ] ) ) {
				return new WP_Error( 'wp_easycart_settings_page', __( 'Unknown settings page. Call get-settings with no page for the list.', 'wp-easycart' ) );
			}
			$fields = array();
			foreach ( $pages as $page_slug => $page ) {
				if ( '' !== $slug && $page_slug !== $slug ) {
					continue;
				}
				foreach ( (array) $page['sections'] as $section ) {
					foreach ( (array) ( isset( $section['fields'] ) ? $section['fields'] : array() ) as $key => $field ) {
						if ( in_array( $field['type'], array( 'html', 'action' ), true ) ) {
							continue;
						}
						if ( '' !== $search && false === strpos( strtolower( $key . ' ' . self::text( $field['label'] ) . ' ' . implode( ' ', (array) ( isset( $field['keywords'] ) ? $field['keywords'] : array() ) ) ), $search ) ) {
							continue;
						}
						$fields[] = self::describe_field( $page_slug, $page, $section, $key, $field );
						if ( count( $fields ) >= 120 ) {
							break 3;
						}
					}
				}
			}
			/* translators: %d: number of settings */
			return wp_easycart_abilities::answer( sprintf( __( '%d settings.', 'wp-easycart' ), count( $fields ) ), array( 'settings' => $fields ) );
		}

		/**
		 * One setting as an assistant reads it.
		 *
		 * @return array
		 */
		private static function describe_field( $page_slug, $page, $section, $key, $field ) {
			$field  = array_merge( $field, array( 'key' => $key ) );
			$secret = wp_easycart_settings_history::is_secret( $key, $field );
			$value  = wp_easycart_admin_settings_registry::value( $field );
			$out    = array(
				'page'    => $page_slug,
				'section' => self::text( isset( $section['title'] ) ? $section['title'] : '' ),
				'key'     => $key,
				'label'   => self::text( $field['label'] ),
				'type'    => (string) $field['type'],
				'value'   => $secret ? ( '' !== (string) $value ? '( set )' : '( not set )' ) : $value,
				'words'   => $secret ? '' : self::text( wp_easycart_admin_settings_registry::value_text( $field ) ),
			);
			if ( ! empty( $field['desc'] ) ) {
				$out['desc'] = self::text( $field['desc'] );
			}
			if ( isset( $field['options'] ) && is_array( $field['options'] ) && count( $field['options'] ) <= 40 ) {
				$out['choices'] = array();
				foreach ( $field['options'] as $choice => $label ) {
					$out['choices'][ (string) $choice ] = self::text( is_array( $label ) ? reset( $label ) : $label );
				}
			}
			$locked = wp_easycart_admin_settings_registry::is_locked( $page ) || wp_easycart_admin_settings_registry::is_locked( $section ) || wp_easycart_admin_settings_registry::is_locked( $field );
			if ( $locked ) {
				$out['locked'] = true;
			}
			if ( $secret || in_array( $page_slug, self::blocked_pages(), true ) || in_array( $key, self::blocked_keys(), true ) ) {
				$out['assistant_can_change'] = false;
			}
			return $out;
		}

		/**
		 * What a list of setting changes would do.
		 *
		 * @param array $in country, currency, settings.
		 * @return array changes, refused, apply ( what update_settings writes ).
		 */
		private static function settings_plan( $in ) {
			$changes  = array();
			$refused  = array();
			$apply    = array(
				'location'  => null,
				'settings'  => array(),
				'time_zone' => '',
			);
			/* 6.0.7 ( case study L13 ): the store's clock, WordPress's time zone. */
			if ( isset( $in['time_zone'] ) && '' !== trim( (string) $in['time_zone'] ) && class_exists( 'wp_easycart_store_clock' ) ) {
				$zone = wp_easycart_store_clock::zone_of( $in['time_zone'] );
				if ( '' === $zone ) {
					$refused[] = array(
						'key'    => 'time_zone',
						'reason' => __( 'That isn’t a named time zone. Use one such as America/Los_Angeles, or a city in it: a fixed offset such as UTC−8 misses daylight saving time.', 'wp-easycart' ),
					);
				} else {
					$clock = wp_easycart_store_clock::current();
					if ( $clock['zone'] !== $zone ) {
						$apply['time_zone'] = $zone;
						$changes[]          = array(
							'key'   => 'timezone_string',
							'label' => __( 'The store’s clock ( WordPress’s time zone, for the whole site: store hours, pickup times, order dates and reports )', 'wp-easycart' ),
							'from'  => wp_easycart_store_clock::label( $clock['zone'], $clock['offset'] ),
							'to'    => wp_easycart_store_clock::label( $zone ),
						);
					}
				}
			}
			$country  = isset( $in['country'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $in['country'] ) ) : '';
			$currency = isset( $in['currency'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $in['currency'] ) ) : '';
			if ( '' !== $country || '' !== $currency ) {
				$countries = wp_easycart_admin_setup_wizard::data( 'countries' );
				$symbols   = wp_easycart_admin_setup_wizard::data( 'currency_symbols' );
				$country   = '' !== $country ? $country : strtoupper( (string) get_option( 'ec_option_store_country', 'US' ) );
				if ( ! isset( $countries[ $country ] ) ) {
					$refused[] = array(
						'key'    => 'country',
						'reason' => __( 'Unknown country code.', 'wp-easycart' ),
					);
				} elseif ( '' !== $currency && ! isset( $symbols[ $currency ] ) ) {
					$refused[] = array(
						'key'    => 'currency',
						'reason' => __( 'Unknown currency code.', 'wp-easycart' ),
					);
				} else {
					$currency = '' !== $currency ? $currency : wp_easycart_admin_setup_wizard::currency_for( $country );
					foreach ( wp_easycart_admin_setup_wizard::location_values( $country, $currency ) as $key => $value ) {
						$now = get_option( $key, null );
						if ( null !== $now && (string) $now === (string) $value ) {
							continue;
						}
						$changes[] = array(
							'key'   => $key,
							'label' => self::location_label( $key ),
							'from'  => null === $now ? '' : (string) $now,
							'to'    => (string) $value,
						);
					}
					if ( $changes ) {
						$apply['location'] = array(
							'country'  => $country,
							'currency' => $currency,
						);
						$changes[]         = array(
							'key'   => 'country_lists',
							'label' => __( 'Country lists and checkout', 'wp-easycart' ),
							'from'  => '',
							/* translators: %s: country name */
							'to'    => sprintf( __( '%s first in country lists, and checkout starts on it', 'wp-easycart' ), wp_strip_all_tags( (string) $countries[ $country ] ) ),
						);
					}
				}
			}
			$settings = isset( $in['settings'] ) ? array_slice( self::settings_items( $in['settings'] ), 0, 20 ) : array();
			foreach ( $settings as $item ) {
				$page_slug = isset( $item['page'] ) ? sanitize_key( (string) $item['page'] ) : '';
				$key       = isset( $item['key'] ) ? sanitize_key( (string) $item['key'] ) : '';
				if ( '' === $page_slug && '' !== $key ) {
					$refused[] = array(
						'page'   => '',
						'key'    => $key,
						/* translators: %s: setting key */
						'reason' => sprintf( __( 'No settings page has %s; get-settings with search finds a setting’s key and page.', 'wp-easycart' ), $key ),
					);
					continue;
				}
				$raw       = isset( $item['value'] ) ? $item['value'] : '';
				$raw       = is_bool( $raw ) ? ( $raw ? '1' : '0' ) : ( is_scalar( $raw ) ? (string) $raw : '' );
				$why       = self::refuse_setting( $page_slug, $key );
				if ( '' !== $why ) {
					$refused[] = array(
						'page'   => $page_slug,
						'key'    => $key,
						'reason' => $why,
					);
					continue;
				}
				$field = array_merge( wp_easycart_admin_settings_registry::field( $page_slug, $key ), array( 'key' => $key ) );
				$clean = wp_easycart_admin_settings_registry::sanitize( $field, $raw );
				if ( is_wp_error( $clean ) ) {
					$refused[] = array(
						'page'   => $page_slug,
						'key'    => $key,
						'reason' => self::text( $clean->get_error_message() ),
					);
					continue;
				}
				$now = wp_easycart_admin_settings_registry::value( $field );
				if ( wp_easycart_settings_history::same( $now, $clean ) ) {
					continue;
				}
				$changes[]           = array(
					'page'  => $page_slug,
					'key'   => $key,
					'label' => self::text( $field['label'] ),
					'from'  => self::text( wp_easycart_admin_settings_registry::value_text( $field ) ),
					/* The words for the new value: a key no option has, so value_text() reads the default ( the new value ). */
					'to'    => self::text(
						wp_easycart_admin_settings_registry::value_text(
							array_merge(
								$field,
								array(
									'key'     => 'wpec_ai_preview_' . $key,
									'default' => $clean,
									'current' => null,
								)
							)
						)
					),
				);
				$apply['settings'][] = array(
					'page'  => $page_slug,
					'key'   => $key,
					'value' => $clean,
				);
			}
			return array(
				'changes' => $changes,
				'refused' => $refused,
				'apply'   => $apply,
			);
		}

		/**
		 * The settings asked for as a list of page, key, value: a list as given ( a missing page found from the key ), or an object of
		 * key => value.
		 *
		 * @param mixed $raw settings as the input gives it.
		 * @return array
		 */
		private static function settings_items( $raw ) {
			if ( ! is_array( $raw ) ) {
				return array();
			}
			$list = array();
			if ( array_values( $raw ) === $raw ) {
				foreach ( $raw as $item ) {
					if ( is_array( $item ) ) {
						$list[] = $item;
					}
				}
			} else {
				foreach ( $raw as $key => $value ) {
					$list[] = array(
						'key'   => (string) $key,
						'value' => $value,
					);
				}
			}
			foreach ( $list as $at => $item ) {
				if ( ( ! isset( $item['page'] ) || '' === (string) $item['page'] ) && isset( $item['key'] ) ) {
					$list[ $at ]['page'] = self::page_of_key( sanitize_key( (string) $item['key'] ) );
				}
			}
			return $list;
		}

		/**
		 * The settings page that declares a key, or ''.
		 *
		 * @param string $key Setting key.
		 * @return string
		 */
		private static function page_of_key( $key ) {
			foreach ( array_keys( (array) wp_easycart_admin_settings_registry::pages() ) as $slug ) {
				if ( wp_easycart_admin_settings_registry::field( $slug, $key ) ) {
					return (string) $slug;
				}
			}
			return '';
		}

		/**
		 * Why an assistant can't change a setting, or ''.
		 *
		 * @return string
		 */
		private static function refuse_setting( $page_slug, $key ) {
			$page = wp_easycart_admin_settings_registry::page( $page_slug );
			if ( ! $page ) {
				return __( 'Unknown settings page.', 'wp-easycart' );
			}
			$field = wp_easycart_admin_settings_registry::field( $page_slug, $key );
			if ( ! $field || in_array( $field['type'], array( 'html', 'action' ), true ) ) {
				return __( 'That page has no such setting.', 'wp-easycart' );
			}
			if ( in_array( $page_slug, self::blocked_pages(), true ) || in_array( $key, self::blocked_keys(), true ) ) {
				return __( 'AI assistants can’t change this setting; the store owner changes it in WP EasyCart.', 'wp-easycart' );
			}
			if ( wp_easycart_settings_history::is_secret( $key, $field ) ) {
				return __( 'Keys and passwords are entered by the store owner, never by an assistant.', 'wp-easycart' );
			}
			if ( wp_easycart_admin_settings_registry::is_locked( $page ) || wp_easycart_admin_settings_registry::is_locked( $field ) ) {
				return __( 'This store’s plan doesn’t include that setting.', 'wp-easycart' );
			}
			foreach ( (array) $page['sections'] as $section ) {
				if ( isset( $section['fields'][ $key ] ) && wp_easycart_admin_settings_registry::is_locked( $section ) ) {
					return __( 'This store’s plan doesn’t include that setting.', 'wp-easycart' );
				}
			}
			return '';
		}

		/** Words for a location option. */
		private static function location_label( $key ) {
			$labels = array(
				'ec_option_store_locale'                 => __( 'Store location', 'wp-easycart' ),
				'ec_option_store_country'                => __( 'Store country', 'wp-easycart' ),
				'ec_option_base_currency'                => __( 'Currency', 'wp-easycart' ),
				'ec_option_currency'                     => __( 'Currency symbol', 'wp-easycart' ),
				'ec_option_paypal_currency_code'         => __( 'PayPal currency', 'wp-easycart' ),
				'ec_option_currency_symbol_location'     => __( 'Symbol before the amount ( 1 ) or after ( 0 )', 'wp-easycart' ),
				'ec_option_currency_symbol_space'        => __( 'Space between symbol and amount', 'wp-easycart' ),
				'ec_option_currency_decimal_symbol'      => __( 'Decimal mark', 'wp-easycart' ),
				'ec_option_currency_thousands_seperator' => __( 'Thousands separator', 'wp-easycart' ),
				'ec_option_currency_decimal_places'      => __( 'Decimal places', 'wp-easycart' ),
				'ec_option_paypal_lc'                    => __( 'PayPal country', 'wp-easycart' ),
				'ec_option_paypal_weight_unit'           => __( 'Weight unit', 'wp-easycart' ),
				'ec_option_enable_metric_unit_display'   => __( 'Sizes in centimetres ( 1 ) or inches ( 0 )', 'wp-easycart' ),
			);
			return isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
		}

		/**
		 * Preview setting changes.
		 *
		 * @param array $in Input.
		 * @return array
		 */
		public static function preview_settings( $in ) {
			$plan = self::settings_plan( $in );
			$data = array(
				'changes' => $plan['changes'],
				'refused' => $plan['refused'],
			);
			if ( ! $plan['changes'] ) {
				return wp_easycart_abilities::answer( $plan['refused'] ? __( 'Nothing can be changed as asked; see refused.', 'wp-easycart' ) : __( 'Nothing would change: the store already has those values.', 'wp-easycart' ), $data );
			}
			$data['plan_id'] = wp_easycart_abilities::plan_save( 'settings', $in, wp_easycart_abilities::fingerprint( $plan['changes'] ) );
			/* translators: %d: number of changes */
			return wp_easycart_abilities::answer( sprintf( __( '%d changes. Show them to the store owner, then apply them with update-settings and this plan_id.', 'wp-easycart' ), count( $plan['changes'] ) ), $data );
		}

		/**
		 * Apply a settings preview.
		 *
		 * @param array $in plan_id.
		 * @return array|WP_Error
		 */
		public static function update_settings( $in ) {
			$saved = wp_easycart_abilities::plan_get( isset( $in['plan_id'] ) ? $in['plan_id'] : '', 'settings' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$plan = self::settings_plan( $saved['args'] );
			if ( ! $plan['changes'] || wp_easycart_abilities::fingerprint( $plan['changes'] ) !== $saved['fingerprint'] ) {
				return new WP_Error( 'wp_easycart_plan_moved', __( 'The settings changed since the preview. Run preview-settings again.', 'wp-easycart' ) );
			}
			$done     = array();
			$warnings = array();
			if ( $plan['apply']['location'] ) {
				$keys   = array_merge( array_keys( wp_easycart_admin_setup_wizard::location_values( $plan['apply']['location']['country'], $plan['apply']['location']['currency'] ) ), array( 'ec_option_default_country' ) );
				$before = array();
				foreach ( $keys as $key ) {
					$before[ $key ] = get_option( $key, null );
				}
				wp_easycart_admin_setup_wizard()->apply_location( $plan['apply']['location']['country'], $plan['apply']['location']['currency'] );
				foreach ( $keys as $key ) {
					$after = get_option( $key, null );
					wp_easycart_settings_history::note(
						array(
							'key'      => $key,
							'label'    => 'ec_option_default_country' === $key ? __( 'Checkout’s preselected country', 'wp-easycart' ) : self::location_label( $key ),
							'old'      => $before[ $key ],
							'new'      => $after,
							'old_text' => null === $before[ $key ] ? '' : (string) $before[ $key ],
							'new_text' => null === $after ? '' : (string) $after,
						)
					);
				}
				$done[] = __( 'Store location', 'wp-easycart' );
			}
			if ( ! empty( $plan['apply']['time_zone'] ) && class_exists( 'wp_easycart_store_clock' ) ) {
				$set = wp_easycart_store_clock::set( $plan['apply']['time_zone'] );
				if ( is_wp_error( $set ) ) {
					$warnings[] = self::text( $set->get_error_message() );
				} else {
					$done[] = __( 'The store’s clock', 'wp-easycart' );
				}
			}
			foreach ( $plan['apply']['settings'] as $item ) {
				$result = wp_easycart_admin_setup_area::write_setting( $item['page'], $item['key'], $item['value'] );
				if ( is_wp_error( $result ) ) {
					$warnings[] = $item['key'] . ': ' . self::text( $result->get_error_message() );
					continue;
				}
				$field  = wp_easycart_admin_settings_registry::field( $item['page'], $item['key'] );
				$done[] = self::text( $field['label'] );
				if ( isset( $field['validate'] ) && is_callable( $field['validate'] ) ) {
					$warning = call_user_func( $field['validate'], $item['value'], array_merge( $field, array( 'key' => $item['key'] ) ) );
					if ( is_string( $warning ) && '' !== $warning ) {
						$warnings[] = self::text( $warning );
					}
				}
			}
			$batch = wp_easycart_abilities::commit();
			wp_easycart_abilities::plan_drop( $saved['id'] );
						return wp_easycart_abilities::answer(
				/* translators: %s: what changed */
							sprintf( __( 'Changed: %s. It is listed in Recent changes; undo-change with this batch puts it back.', 'wp-easycart' ), implode( ', ', $done ) ),
							array(
								'batch'    => $batch,
								'changed'  => $done,
								'warnings' => $warnings,
							),
							array( __( 'Recent changes', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-settings&subpage=home' ) )
						);
		}

		/* ---- Tax ---- */

		/**
		 * The recommendation and its changes for an input.
		 *
		 * @param array $in Input.
		 * @return array country, choices, rec, changes
		 */
		private static function tax_plan( $in ) {
			$cc    = isset( $in['country'] ) && '' !== (string) $in['country'] ? strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $in['country'] ) ) : wp_easycart_tax_setup::store_country();
			$parts = array();
			if ( isset( $in['state'] ) && '' !== (string) $in['state'] ) {
				$parts[] = 'state:' . (string) $in['state'];
			}
			if ( isset( $in['prices_include_tax'] ) ) {
				$parts[] = 'included:' . ( $in['prices_include_tax'] ? '1' : '0' );
			}
			if ( isset( $in['eu_customers'] ) ) {
				$parts[] = 'eu:' . ( 'oss' === $in['eu_customers'] ? 'oss' : 'home' );
			}
			if ( isset( $in['canada_pst'] ) ) {
				$parts[] = 'pst:' . ( 'all' === $in['canada_pst'] ? 'all' : 'home' );
			}
			$choices = wp_easycart_tax_setup::choices_with( $cc, implode( '|', $parts ) );
			$rec     = wp_easycart_tax_setup::recommend( $cc, $choices );
			$changes = array();
			foreach ( wp_easycart_tax_setup::changes( $rec ) as $change ) {
				$changes[] = array(
					'label' => self::text( isset( $change['label'] ) ? $change['label'] : '' ),
					'from'  => self::text( isset( $change['from'] ) ? $change['from'] : '' ),
					'to'    => self::text( isset( $change['to'] ) ? $change['to'] : '' ),
					'why'   => self::text( isset( $change['why'] ) ? $change['why'] : '' ),
				);
			}
			return array(
				'country' => $cc,
				'choices' => $choices,
				'rec'     => $rec,
				'changes' => $changes,
			);
		}

		/**
		 * Preview the recommended tax settings.
		 *
		 * @param array $in Input.
		 * @return array
		 */
		public static function preview_tax( $in ) {
			$plan = self::tax_plan( $in );
			$rec  = $plan['rec'];
			/* The recommendation's lines are "recommendation", never "summary": answer()'s sentence ( with the plan_id step ) has that key. */
			$data = array(
				'country'        => $plan['country'],
				'supported'      => ! empty( $rec['supported'] ),
				'system'         => (string) $rec['system'],
				'state'          => (string) $rec['state'],
				'recommendation' => array_values( array_map( array( __CLASS__, 'text' ), (array) $rec['summary'] ) ),
				'notes'          => array_values( array_map( array( __CLASS__, 'text' ), (array) $rec['notes'] ) ),
				'changes'        => $plan['changes'],
				'checked'        => (string) $rec['checked'],
			);
			/* A tax service ( AvaTax, TaxJar, TaxCloud ) works out the tax where it covers the order: the store's own rates are only its backup. */
			$service = self::tax_service( $plan['country'] );
			if ( $service ) {
				$data['tax_service'] = $service;
				array_unshift( $data['notes'], $service['note'] );
			}
			$lead = $service ? $service['note'] . ' ' : '';
			if ( empty( $rec['supported'] ) ) {
				return wp_easycart_abilities::answer( $lead . __( 'WP EasyCart has no recommended tax settings for this country yet. The store owner sets tax up under Settings › Taxes.', 'wp-easycart' ), $data, array( __( 'Taxes', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-settings&subpage=tax' ) ) );
			}
			if ( in_array( $rec['system'], array( 'us', 'canada' ), true ) && '' === (string) $plan['choices']['state'] ) {
				$data['needs'] = 'state';
				return wp_easycart_abilities::answer( $lead . ( 'us' === $rec['system'] ? __( 'Ask which US state the business is in, then preview again with state.', 'wp-easycart' ) : __( 'Ask which province the business is in, then preview again with state.', 'wp-easycart' ) ), $data );
			}
			if ( ! $plan['changes'] ) {
				return wp_easycart_abilities::answer( $lead . __( 'The store already charges tax as recommended.', 'wp-easycart' ), $data );
			}
			$data['plan_id'] = wp_easycart_abilities::plan_save(
				'tax',
				array(
					'country' => $plan['country'],
					'in'      => $in,
				),
				wp_easycart_abilities::fingerprint( array( wp_easycart_tax_setup::signature( $rec ), $plan['changes'] ) )
			);
			/* 6.0.7 ( case study L7 ): a rate above the state's is usually the city or county's included. */
			$area = class_exists( 'wp_easycart_admin_setup' ) ? wp_easycart_admin_setup::area( 'tax' ) : null;
			$own  = $area && method_exists( $area, 'own_rate_above_state' ) ? $area->own_rate_above_state( $rec ) : null;
			if ( $own ) {
				/* translators: 1: the store's rate, 2: the state's rate, 3: state */
				$data['own_rate'] = sprintf( __( 'The store charges %1$s, above %3$s’s %2$s state rate: usually its city or county tax is included, which the state rate alone would undercharge. Ask the owner; apply-tax-setup with this plan_id and keep true keeps their rate.', 'wp-easycart' ), $own['now'], $own['state_rate'], $own['state'] );
			}
			/* translators: %d: number of changes */
			return wp_easycart_abilities::answer( $lead . sprintf( __( '%d tax changes recommended. Show the summary and changes to the store owner, then apply-tax-setup with this plan_id.', 'wp-easycart' ), count( $plan['changes'] ) ), $data );
		}

		/**
		 * The tax service that works out this store's tax, when one does: its name and what that means for the recommendation.
		 *
		 * @param string $country The country the preview is for.
		 * @return array|null id, name, covers ( the country ), note.
		 */
		private static function tax_service( $country ) {
			if ( ! class_exists( 'wp_easycart_tax_providers' ) || ! wp_easycart_tax_providers::automated_active() ) {
				return null;
			}
			$id       = wp_easycart_tax_providers::active_id();
			$provider = wp_easycart_tax_providers::active();
			$names    = array(
				'taxcloud' => 'TaxCloud',
				'taxjar'   => 'TaxJar',
			);
			$name     = isset( $names[ $id ] ) ? $names[ $id ] : ( $provider ? self::text( $provider->label() ) : $id );
			$covers   = $provider ? (bool) $provider->covers( $country ) : 'US' === $country;
			if ( $covers ) {
				/* translators: %s: tax service, such as AvaTax */
				$note = sprintf( __( '%s works out this store’s tax at checkout, so these rates are only its backup ( used where it doesn’t answer ). Applying them leaves it on; if the store should charge its own rates instead, the store owner picks that in Store setup › Tax.', 'wp-easycart' ), $name );
			} else {
				/* translators: 1: tax service, 2: country code */
				$note = sprintf( __( '%1$s works out this store’s tax, but not for %2$s: these rates are what orders there are charged.', 'wp-easycart' ), $name, $country );
			}
			return array(
				'id'     => $id,
				'name'   => $name,
				'covers' => $covers,
				'note'   => $note,
			);
		}

		/**
		 * Apply a tax preview.
		 *
		 * @param array $in plan_id.
		 * @return array|WP_Error
		 */
		public static function apply_tax( $in ) {
			$saved = wp_easycart_abilities::plan_get( isset( $in['plan_id'] ) ? $in['plan_id'] : '', 'tax' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$plan = self::tax_plan( $saved['args']['in'] );
			if ( ! $plan['changes'] || wp_easycart_abilities::fingerprint( array( wp_easycart_tax_setup::signature( $plan['rec'] ), $plan['changes'] ) ) !== $saved['fingerprint'] ) {
				return new WP_Error( 'wp_easycart_plan_moved', __( 'The tax settings changed since the preview. Run preview-tax-setup again.', 'wp-easycart' ) );
			}
			if ( ! empty( $in['keep'] ) ) {
				/* 6.0.7 ( case study L7 ): the owner's own rates are right ( city and county tax included ); the setup page's "Keep mine". */
				wp_easycart_tax_setup::keep( $plan['rec'] );
				wp_easycart_abilities::plan_drop( $saved['id'] );
				return wp_easycart_abilities::answer(
					__( 'The store keeps its own tax settings. The recommendation stops showing until it changes; nothing else changed.', 'wp-easycart' ),
					array( 'kept' => true ),
					array( __( 'Taxes', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-settings&subpage=tax' ) )
				);
			}
			wp_easycart_admin_setup::$tax_setup_source = wp_easycart_abilities::SOURCE;
			$count                                     = wp_easycart_tax_setup::apply( $plan['country'], $plan['choices'] );
			wp_easycart_admin_setup::$tax_setup_source = 'tax_setup';
			if ( is_wp_error( $count ) ) {
				return $count;
			}
			wp_easycart_abilities::plan_drop( $saved['id'] );
			$batches = wp_easycart_settings_history::batches(
				array(
					'limit'   => 1,
					'sources' => array( wp_easycart_abilities::SOURCE ),
				)
			);
						return wp_easycart_abilities::answer(
				/* translators: %d: number of changes */
							sprintf( __( '%d tax settings changed. The old ones are kept for a week: undo-change with this batch puts them back.', 'wp-easycart' ), (int) $count ),
							array( 'batch' => $batches ? $batches[0]['id'] : '' ),
							array( __( 'Taxes', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-settings&subpage=tax' ) )
						);
		}

		/* ---- Shipping ---- */

		/**
		 * What the shipping input would change.
		 *
		 * @param array $in Input.
		 * @return array changes, refused, apply.
		 */
		private static function shipping_plan( $in ) {
			$area    = new wp_easycart_admin_setup_shipping();
			$ways    = $area->ways();
			$current = $area->current_ways();
			$state   = $area->state();
			$changes = array();
			$refused = array();
			$apply   = array();
			$mode    = (string) $state['method'];
			if ( isset( $in['way'] ) && '' !== (string) $in['way'] ) {
				$way = sanitize_key( (string) $in['way'] );
				if ( ! isset( $ways[ $way ] ) ) {
					$refused[] = array(
						'key'    => 'way',
						'reason' => __( 'Unknown way; see ways.', 'wp-easycart' ),
					);
				} elseif ( '' !== $ways[ $way ]['extension'] ) {
					$refused[] = array(
						'key'    => 'way',
						'reason' => __( 'That way is set up in its extension’s own settings by the store owner.', 'wp-easycart' ),
					);
				} elseif ( '' !== $area->way_lock( $ways[ $way ] ) ) {
					$refused[] = array(
						'key'    => 'way',
						'reason' => self::lock_text( $area->way_lock( $ways[ $way ] ) ),
					);
				} elseif ( ! in_array( $way, $current, true ) || 1 < count( $current ) ) {
					$changes[]    = array(
						'key'   => 'way',
						'label' => __( 'How shoppers pay for shipping', 'wp-easycart' ),
						'from'  => self::way_titles( $ways, $current ),
						'to'    => self::text( $ways[ $way ]['title'] ),
					);
					$apply['way'] = $way;
					$mode         = ( 'own' === $way && ! in_array( $mode, wp_easycart_admin_setup_shipping::OWN_MODES, true ) ) ? 'method' : $mode;
				}
			}
			if ( isset( $in['own_rates_by'] ) && '' !== (string) $in['own_rates_by'] ) {
				$by = sanitize_key( (string) $in['own_rates_by'] );
				if ( ! in_array( $by, wp_easycart_admin_setup_shipping::OWN_MODES, true ) ) {
					$refused[] = array(
						'key'    => 'own_rates_by',
						'reason' => __( 'Unknown way to work out rates.', 'wp-easycart' ),
					);
				} elseif ( $by !== $state['method'] || isset( $apply['way'] ) ) {
					$changes[]     = array(
						'key'   => 'own_rates_by',
						'label' => __( 'Own rates worked out by', 'wp-easycart' ),
						'from'  => in_array( $state['method'], wp_easycart_admin_setup_shipping::OWN_MODES, true ) ? (string) $state['method'] : '',
						'to'    => $by,
					);
					$apply['mode'] = $by;
					$mode          = $by;
				}
			}
			if ( ! empty( $in['add_starter_rates'] ) ) {
				$map = array(
					'method' => 'static',
					'price'  => 'price',
					'weight' => 'weight',
				);
				if ( ! isset( $map[ $mode ] ) ) {
					$refused[] = array(
						'key'    => 'add_starter_rates',
						'reason' => __( 'Starter rates exist for flat rates, rates by order total and rates by weight.', 'wp-easycart' ),
					);
				} elseif ( $area->mode_rows( $mode ) ) {
					$refused[] = array(
						'key'    => 'add_starter_rates',
						'reason' => __( 'The store already has rates for that; starter rates are only added while there are none.', 'wp-easycart' ),
					);
				} else {
					$presets = wp_easycart_admin_setup_wizard()->get_shipping_presets();
					$names   = array();
					foreach ( (array) $presets[ $map[ $mode ] ]['rates'] as $rate ) {
						$names[] = ( isset( $rate['shipping_label'] ) ? $rate['shipping_label'] . ' ' : ( isset( $rate['trigger_rate'] ) ? '≥ ' . $rate['trigger_rate'] . ': ' : '' ) ) . wp_easycart_abilities::money( $rate['shipping_rate'] );
					}
					$changes[]        = array(
						'key'   => 'add_starter_rates',
						'label' => __( 'Starter rates', 'wp-easycart' ),
						'from'  => __( 'none', 'wp-easycart' ),
						'to'    => implode( ', ', $names ),
					);
					$apply['starter'] = true;
				}
			}
			if ( isset( $in['free_shipping_over'] ) && '' !== (string) $in['free_shipping_over'] ) {
				$amount = wp_easycart_admin_setup_area::parse_money( (string) $in['free_shipping_over'] );
				if ( null === $amount ) {
					$refused[] = array(
						'key'    => 'free_shipping_over',
						'reason' => __( 'Give an amount, such as 50.00, or 0 to take free shipping off.', 'wp-easycart' ),
					);
				} elseif ( 'method' !== $mode || ( ! $area->mode_rows( 'method' ) && empty( $apply['starter'] ) ) ) {
					$refused[] = array(
						'key'    => 'free_shipping_over',
						'reason' => __( 'Free shipping over an amount goes on a flat rate: use own rates by method with at least one rate.', 'wp-easycart' ),
					);
				} else {
					$changes[]          = array(
						'key'   => 'free_shipping_over',
						'label' => __( 'Free shipping over', 'wp-easycart' ),
						'from'  => '',
						'to'    => $amount > 0 ? wp_easycart_abilities::money( $amount ) : __( 'none', 'wp-easycart' ),
					);
					$apply['free_over'] = (float) $amount;
				}
			}
			if ( isset( $in['ship_to'] ) && '' !== (string) $in['ship_to'] ) {
				$choice = sanitize_key( (string) $in['ship_to'] );
				$labels = array(
					'country' => __( 'Only the store’s country', 'wp-easycart' ),
					'region'  => __( 'The store’s region', 'wp-easycart' ),
					'world'   => __( 'The whole world', 'wp-easycart' ),
				);
				if ( ! isset( $labels[ $choice ] ) ) {
					$refused[] = array(
						'key'    => 'ship_to',
						'reason' => __( 'Choose country, region or world.', 'wp-easycart' ),
					);
				} else {
					$ship_to = wp_easycart_admin_setup_wizard()->ship_to_state();
					$now     = is_array( $ship_to ) && isset( $ship_to['current'] ) ? (string) $ship_to['current'] : '';
				}
				if ( isset( $labels[ $choice ] ) && $now !== $choice ) {
					$changes[]        = array(
						'key'   => 'ship_to',
						'label' => __( 'Where the store ships', 'wp-easycart' ),
						'from'  => isset( $labels[ $now ] ) ? $labels[ $now ] : __( 'the store’s own list', 'wp-easycart' ),
						'to'    => $labels[ $choice ],
					);
					$apply['ship_to'] = $choice;
				}
			}
			return array(
				'changes' => $changes,
				'refused' => $refused,
				'apply'   => $apply,
				'area'    => $area,
				'ways'    => $ways,
				'current' => $current,
			);
		}

		/** A way lock in words. */
		private static function lock_text( $lock ) {
			$words = array(
				'pro'      => __( 'This way needs WP EasyCart Pro; the store owner can start a free trial in WP EasyCart.', 'wp-easycart' ),
				'update'   => __( 'This way needs a newer WP EasyCart PRO.', 'wp-easycart' ),
				'get'      => __( 'This way needs its extension installed.', 'wp-easycart' ),
				'activate' => __( 'This way’s extension is installed but switched off.', 'wp-easycart' ),
			);
			return isset( $words[ $lock ] ) ? $words[ $lock ] : __( 'This way can’t be chosen here.', 'wp-easycart' );
		}

		/** The titles of ways, joined. */
		private static function way_titles( $ways, $keys ) {
			$out = array();
			foreach ( (array) $keys as $key ) {
				$out[] = isset( $ways[ $key ] ) ? self::text( $ways[ $key ]['title'] ) : (string) $key;
			}
			return implode( ', ', $out );
		}

		/**
		 * Preview shipping.
		 *
		 * @param array $in Input.
		 * @return array
		 */
		public static function preview_shipping( $in ) {
			$plan = self::shipping_plan( $in );
			$area = $plan['area'];
			$ways = array();
			foreach ( $plan['ways'] as $key => $way ) {
				$lock   = $area->way_lock( $way );
				$ways[] = array(
					'key'    => (string) $key,
					'title'  => self::text( $way['title'] ),
					'desc'   => self::text( $way['desc'] ),
					'plan'   => (string) $way['plan'],
					'in_use' => in_array( $key, $plan['current'], true ),
					'usable' => '' === $lock && '' === $way['extension'],
					'needs'  => '' !== $lock ? self::lock_text( $lock ) : ( '' !== $way['extension'] ? __( 'Set up in its extension.', 'wp-easycart' ) : '' ),
				);
			}
			$data = array(
				'now'     => self::way_titles( $plan['ways'], $plan['current'] ),
				'ways'    => $ways,
				'changes' => $plan['changes'],
				'refused' => $plan['refused'],
			);
			$next = self::carrier_services_next( in_array( 'carriers', $plan['current'], true ) || ( isset( $plan['apply']['way'] ) && 'carriers' === $plan['apply']['way'] ) );
			if ( '' !== $next ) {
				$data['next'] = $next;
			}
			if ( isset( $in['check'] ) && is_array( $in['check'] ) ) {
				// The sample is the store as it is now. Carriers and shipping services quote from a real cart at checkout, so a live way's rates
				// are never in it: say so, or a sample that lists only local pickup reads as if pickup were all shoppers get.
				$notes = array();
				if ( array_diff( $plan['current'], array( 'own', 'none' ) ) ) {
					/* translators: %s: how shoppers pay for shipping now */
					$notes[] = sprintf( __( 'With “%s”, shoppers get their quotes at checkout, worked out from their cart, so those quotes can\'t be in this sample: it lists only the store\'s other rates, such as local pickup.', 'wp-easycart' ), $data['now'] );
				}
				if ( $plan['changes'] ) {
					$notes[] = __( 'The sample shows rates as they are now, before these changes. Run the check again after set-shipping to see the new rates.', 'wp-easycart' );
				}
				$data['sample_for'] = 'now';
				if ( $notes ) {
					$data['sample_note'] = implode( ' ', $notes );
				}
				$data['sample_rates'] = $area->preview(
					array(
						'country'  => isset( $in['check']['country'] ) ? strtoupper( sanitize_key( (string) $in['check']['country'] ) ) : '',
						'state'    => isset( $in['check']['state'] ) ? sanitize_text_field( (string) $in['check']['state'] ) : '',
						'zip'      => isset( $in['check']['zip'] ) ? sanitize_text_field( (string) $in['check']['zip'] ) : '',
						'subtotal' => isset( $in['check']['subtotal'] ) ? (float) $in['check']['subtotal'] : 0,
						'weight'   => isset( $in['check']['weight'] ) ? (float) $in['check']['weight'] : 0,
						'quantity' => isset( $in['check']['quantity'] ) ? (int) $in['check']['quantity'] : 1,
					)
				);
			}
			if ( ! $plan['changes'] ) {
				/* translators: %s: how shoppers pay for shipping now */
				return wp_easycart_abilities::answer( sprintf( __( 'Shipping now: %s.', 'wp-easycart' ), $data['now'] ), $data, array( __( 'Shipping', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-settings&subpage=shipping-settings' ) ) );
			}
			$data['plan_id'] = wp_easycart_abilities::plan_save( 'shipping', $in, wp_easycart_abilities::fingerprint( $plan['changes'] ) );
			/* translators: %d: number of changes */
			return wp_easycart_abilities::answer( sprintf( __( '%d shipping changes. Show them to the store owner, then set-shipping with this plan_id.', 'wp-easycart' ), count( $plan['changes'] ) ), $data );
		}

		/**
		 * Apply a shipping preview.
		 *
		 * @param array $in plan_id.
		 * @return array|WP_Error
		 */
		public static function set_shipping( $in ) {
			$saved = wp_easycart_abilities::plan_get( isset( $in['plan_id'] ) ? $in['plan_id'] : '', 'shipping' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$plan = self::shipping_plan( $saved['args'] );
			if ( ! $plan['changes'] || wp_easycart_abilities::fingerprint( $plan['changes'] ) !== $saved['fingerprint'] ) {
				return new WP_Error( 'wp_easycart_plan_moved', __( 'Shipping changed since the preview. Run preview-shipping again.', 'wp-easycart' ) );
			}
			$apply  = $plan['apply'];
			$errors = array();
			$steps  = array(
				'way'       => function () use ( $apply ) {
					return wp_easycart_admin_setup_shipping::apply_way( $apply['way'] );
				},
				'mode'      => function () use ( $apply ) {
					return wp_easycart_admin_setup_shipping::apply_mode( $apply['mode'] );
				},
				'starter'   => function () {
					return wp_easycart_admin_setup_shipping::add_starter();
				},
				'free_over' => function () use ( $apply ) {
					return wp_easycart_admin_setup_shipping::set_free_over( $apply['free_over'] );
				},
				'ship_to'   => function () use ( $apply ) {
					wp_easycart_admin_setup_wizard()->apply_ship_to( $apply['ship_to'] );
					wp_easycart_settings_history::note(
						array(
							'kind'     => 'note',
							'key'      => 'ship_to',
							'label'    => __( 'Where the store ships', 'wp-easycart' ),
							'old'      => '',
							'new'      => $apply['ship_to'],
							'new_text' => $apply['ship_to'],
						)
					);
					return true;
				},
			);
			foreach ( $steps as $key => $step ) {
				if ( ! isset( $apply[ $key ] ) ) {
					continue;
				}
				$result = $step();
				if ( is_wp_error( $result ) ) {
					$errors[] = self::text( $result->get_error_message() );
				}
			}
			$batch = wp_easycart_abilities::commit();
			wp_easycart_abilities::plan_drop( $saved['id'] );
			wp_easycart_admin_setup_shipping::forget();
			$summary = $errors ? __( 'Shipping changed, with problems; see errors.', 'wp-easycart' ) : __( 'Shipping changed. It is listed in Recent changes; undo-change with this batch puts it back.', 'wp-easycart' );
			$data    = array(
				'batch'  => $batch,
				'errors' => $errors,
			);
			$next    = self::carrier_services_next( isset( $apply['way'] ) && 'carriers' === $apply['way'] );
			if ( '' !== $next ) {
				$data['next'] = $next;
			}
			return wp_easycart_abilities::answer(
				$summary,
				$data,
				array( __( 'Shipping', 'wp-easycart' ) => admin_url( 'admin.php?page=wp-easycart-settings&subpage=shipping-settings' ) )
			);
		}

		/**
		 * Where an assistant picks the services carriers quote ( WP EasyCart PRO's carrier services tools, 6.0.7 ), or ''.
		 *
		 * @param bool $carriers Whether the store quotes carriers' live rates, now or after the change.
		 * @return string
		 */
		private static function carrier_services_next( $carriers ) {
			if ( ! $carriers || ! function_exists( 'wp_get_ability' ) || ! wp_get_ability( wp_easycart_abilities::NS . '/preview-carrier-services' ) ) {
				return '';
			}
			/* 6.0.7 ( case study L16 ): only while a carrier set up for quotes offers no service yet, when WP EasyCart PRO can tell. */
			if ( class_exists( 'wp_easycart_abilities_pro_store' ) && method_exists( 'wp_easycart_abilities_pro_store', 'carriers_waiting' ) && method_exists( 'wp_easycart_abilities_pro_store', 'carriers_set_up' ) ) {
				$waiting = wp_easycart_abilities_pro_store::carriers_waiting();
				if ( ! wp_easycart_abilities_pro_store::carriers_set_up() ) {
					return __( 'No carrier account is set up for quotes yet: the store owner connects USPS, UPS, FedEx or DHL under Settings › Shipping › Carrier accounts. Then get-carrier-services lists the services, and preview-carrier-services and update-carrier-services pick the ones checkout quotes.', 'wp-easycart' );
				}
				if ( ! $waiting ) {
					return '';
				}
				/* translators: %s: carriers, such as USPS and UPS */
				return sprintf( __( '%s can quote but no service is picked for checkout yet: get-carrier-services lists the services, preview-carrier-services and update-carrier-services pick them ( USPS Ground Advantage, Priority Mail … ).', 'wp-easycart' ), implode( ', ', $waiting ) );
			}
			return __( 'Checkout quotes only the carrier services picked for it: get-carrier-services lists them, preview-carrier-services and update-carrier-services pick them ( USPS Ground Advantage, Priority Mail … ).', 'wp-easycart' );
		}

		/* ---- Products ---- */

		/** The create-product ability's input. */
		private static function product_input() {
			return array(
				'kind'               => array(
					'type'        => 'string',
					'description' => 'A kind id from list-product-kinds.',
				),
				'made_as'            => array(
					'type'        => 'string',
					'description' => 'What it is in the store owner\'s words, such as Coffee maker ( shown as the product\'s kind in the products list and editor ). Give it with general ( Physical item ) or a general kind such as x-service; with another kind it replaces the kind\'s name.',
				),
				'name'               => array( 'type' => 'string' ),
				'price'              => array( 'type' => array( 'number', 'string' ) ),
				'compare_at_price'   => array(
					'type'        => array( 'number', 'string' ),
					'description' => 'The higher price shown struck through.',
				),
				'sku'                => array(
					'type'        => 'string',
					'description' => 'Leave out to make one from the name.',
				),
				'description'        => array(
					'type'        => 'string',
					'description' => 'Plain text: paragraphs separated by a blank line, list items starting with "- ".',
				),
				'ships'              => array(
					'type'        => 'boolean',
					'description' => 'Whether it is shipped ( the kind decides when left out ).',
				),
				'weight'             => array( 'type' => array( 'number', 'string' ) ),
				'length'             => array( 'type' => array( 'number', 'string' ) ),
				'width'              => array( 'type' => array( 'number', 'string' ) ),
				'height'             => array( 'type' => array( 'number', 'string' ) ),
				'ships_in_own_box'   => array( 'type' => 'boolean' ),
				'stock'              => array(
					'type'        => 'string',
					'enum'        => array( 'none', 'total', 'variation' ),
					'description' => 'Not tracked, a total count ( give quantity too ), or a count for each variation ( stock in variations; Pro ).',
				),
				'quantity'           => array(
					'type'        => 'integer',
					'description' => 'With stock total: units in stock ( 0 shows it sold out ).',
				),
				'options'            => array(
					'type'        => 'array',
					'description' => 'Up to two option sets on the Free plan ( five on Pro ); each combination becomes a variation, priced at the product\'s price plus what each of its choices adds. Each is a saved set by id, or a name with choices.',
					'items'       => wp_easycart_abilities_products::option_schema(),
				),
				'variations'         => array(
					'type'        => 'array',
					'description' => 'Each variation\'s own SKU, price, weight, stock or on and off, named by its choices ( Pro ). Variations left out keep the product\'s.',
					'items'       => wp_easycart_abilities_products::variation_schema(),
				),
				'modifiers'          => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => 'Saved modifiers by id ( list-option-sets; Pro ).',
				),
				'new_modifiers'      => array(
					'type'        => 'array',
					'description' => 'Modifiers made for this product, such as gift wrap, a message card or a delivery charge, with what each choice adds ( Pro ). Only what the kind can use: no delivery charge on something picked up or that doesn\'t ship.',
					'items'       => wp_easycart_abilities_products::addon_schema(),
				),
				'inputs'             => array(
					'type'        => 'array',
					'description' => 'Questions customers answer on the product page by typing, picking a date or uploading a file, such as a name to engrave or a photo to print ( Pro ).',
					'items'       => wp_easycart_abilities_products::input_schema(),
				),
				'option_photos'      => wp_easycart_abilities_products::option_photos_schema(),
				'brand'              => array(
					'type'        => 'string',
					'description' => 'The brand by name: found in any case, else made.',
				),
				'brand_id'           => array(
					'type'        => 'integer',
					'description' => 'The brand by id ( list-product-kinds ).',
				),
				'categories'         => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => 'Category ids from list-product-kinds.',
				),
				'new_categories'     => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => 'Names of categories to make.',
				),
				'images'             => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => 'Media library attachment ids, the first is the main photo.',
				),
				'taxable'            => array( 'type' => 'boolean' ),
				'show_on_store_page' => array( 'type' => 'boolean' ),
				'amounts'            => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'number' ),
					'description' => 'Gift cards: the amounts shoppers pick.',
				),
				'minimum'            => array(
					'type'        => array( 'number', 'string' ),
					'description' => 'Donations: the smallest amount.',
				),
				'pay'                => array(
					'type'        => 'string',
					'enum'        => array( 'once', 'month', 'year' ),
					'description' => 'Memberships: paid once, monthly or yearly.',
				),
				'trial_days'         => array( 'type' => 'integer' ),
				'when'               => array(
					'type'        => 'string',
					'description' => 'Events and classes: when.',
				),
				'where'              => array(
					'type'        => 'string',
					'description' => 'Events and classes: where.',
				),
				'ships_from'         => array(
					'type'        => 'string',
					'description' => 'Pre-orders: when it ships, such as 1 December.',
				),
			);
		}

		/**
		 * The kinds and what the store has.
		 *
		 * @return array
		 */
		public static function product_kinds() {
			$plan  = wp_easycart_admin_product_builder::plan();
			$kinds = array();
			foreach ( wp_easycart_admin_product_builder::kinds() as $kind ) {
				if ( ! empty( $kind['coming'] ) ) {
					continue;
				}
				$base    = isset( $kind['base'] ) ? (string) $kind['base'] : '';
				$needs   = ! empty( $kind['dl'] ) || ! empty( $kind['bills'] ) || '' !== $base;
				$kinds[] = array(
					'id'        => (string) $kind['id'],
					'name'      => self::text( $kind['name'] ),
					'group'     => isset( $kind['g'] ) ? (string) $kind['g'] : '',
					'example'   => isset( $kind['ex'] ) ? self::text( $kind['ex'] ) : '',
					'ships'     => ! empty( $kind['ships'] ),
					'download'  => ! empty( $kind['dl'] ),
					'members'   => ! empty( $kind['access'] ),
					'billed'    => ! empty( $kind['bills'] ),
					'event'     => ! empty( $kind['event'] ),
					'type'      => $base,
					'needs_pro' => $needs && empty( $plan['pro'] ),
					'gap'       => isset( $kind['gap'] ) ? self::text( $kind['gap'] ) : '',
				);
			}
			/* When nothing above fits ( a coffee maker, a skillet ): the product builder's own fallbacks, with the store owner's words in made_as. */
			foreach ( wp_easycart_admin_product_builder::closest() as $kind ) {
				$kinds[] = array(
					'id'        => (string) $kind['id'],
					'name'      => self::text( $kind['name'] ),
					'group'     => 'general',
					'example'   => '',
					'ships'     => ! empty( $kind['ships'] ),
					'download'  => ! empty( $kind['dl'] ),
					'members'   => ! empty( $kind['access'] ),
					'billed'    => ! empty( $kind['bills'] ),
					'event'     => ! empty( $kind['event'] ),
					'type'      => '',
					'needs_pro' => ( ! empty( $kind['dl'] ) || ! empty( $kind['bills'] ) ) && empty( $plan['pro'] ),
					'gap'       => '',
					'note'      => __( 'For when no other kind fits: give made_as with what it is, such as Coffee maker.', 'wp-easycart' ),
				);
			}
			global $wpdb;
			$cats = array();
			foreach ( (array) wp_easycart_admin_product_builder::top_categories( 100 ) as $cat ) {
				$cat = (array) $cat;
				$row = array(
					'id'       => isset( $cat['id'] ) ? (int) $cat['id'] : 0,
					'name'     => self::text( isset( $cat['name'] ) ? $cat['name'] : '' ),
					'products' => isset( $cat['count'] ) ? (int) $cat['count'] : 0,
				);
				if ( ! empty( $cat['parent'] ) ) {
					$row['parent'] = self::text( $cat['parent'] );
				}
				$cats[] = $row;
			}
			$total   = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_category' );
			$summary = sprintf(
				/* translators: 1: number of kinds, 2: number of categories */
				__( '%1$d kinds of product; the store has %2$d categories.', 'wp-easycart' ),
				count( $kinds ),
				$total
			);
			if ( $total > count( $cats ) ) {
				/* translators: %d: number of categories listed */
				$summary .= ' ' . sprintf( __( 'The %d used most are listed; find-records with scope catalog finds the others ( a category\'s id is the number after c ).', 'wp-easycart' ), count( $cats ) );
			}
			$brands = array();
			foreach ( (array) $wpdb->get_results( 'SELECT m.manufacturer_id, m.name, COUNT( p.product_id ) AS uses FROM ec_manufacturer m LEFT JOIN ec_product p ON p.manufacturer_id = m.manufacturer_id GROUP BY m.manufacturer_id, m.name ORDER BY uses DESC, m.name ASC LIMIT 100' ) as $brand ) {
				$brands[] = array(
					'id'       => (int) $brand->manufacturer_id,
					'name'     => self::text( $brand->name ),
					'products' => (int) $brand->uses,
				);
			}
			return wp_easycart_abilities::answer(
				$summary,
				array(
					'kinds'      => $kinds,
					'categories' => $cats,
					'brands'     => $brands,
					'plan'       => array(
						'pro'         => ! empty( $plan['pro'] ),
						'option_sets' => isset( $plan['limit'] ) ? (int) $plan['limit'] : 2,
						'photos'      => wp_easycart_admin_product_builder::image_limit() ? (int) wp_easycart_admin_product_builder::image_limit() : 'no limit',
					),
				)
			);
		}

		/**
		 * Create a product through the product builder, as a draft.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		public static function create_product( $in ) {
			$kind = wp_easycart_admin_product_builder::kind( isset( $in['kind'] ) ? (string) $in['kind'] : '' );
			if ( ! $kind ) {
				return new WP_Error( 'wp_easycart_builder_kind', __( 'Unknown kind; pick one from list-product-kinds.', 'wp-easycart' ) );
			}
			$map = array(
				'kind'             => 'kind',
				'made_as'          => 'label',
				'name'             => 'name',
				'price'            => 'price',
				'compare_at_price' => 'compare',
				'sku'              => 'sku',
				'description'      => 'desc',
				'weight'           => 'weight',
				'length'           => 'length',
				'width'            => 'width',
				'height'           => 'height',
				'quantity'         => 'qty',
				'categories'       => 'cats',
				'new_categories'   => 'new_cats',
				'images'           => 'images',
				'amounts'          => 'amounts',
				'minimum'          => 'min',
				'pay'              => 'pay',
				'trial_days'       => 'trial',
				'when'             => 'when',
				'where'            => 'where',
				'ships_from'       => 'release',
			);
			$b   = array();
			foreach ( $map as $from => $to ) {
				if ( isset( $in[ $from ] ) ) {
					$b[ $to ] = $in[ $from ];
				}
			}
			$b['ships']  = isset( $in['ships'] ) ? ( $in['ships'] ? 1 : 0 ) : ( ! empty( $kind['ships'] ) ? 1 : 0 );
			$b['dl']     = ! empty( $kind['dl'] ) ? 1 : 0;
			$b['access'] = ! empty( $kind['access'] ) ? 1 : 0;
			$b['bills']  = ! empty( $kind['bills'] ) ? 1 : 0;
			$b['own']    = ! empty( $in['ships_in_own_box'] ) ? 1 : 0;
			$b['stock']  = ( isset( $in['stock'] ) && in_array( $in['stock'], array( 'total', 'variation' ), true ) ) ? ( 'variation' === $in['stock'] ? 'variant' : 'total' ) : 'none';
			$warnings    = array();
			if ( 0 === strpos( (string) $kind['id'], 'x-' ) && ( ! isset( $in['made_as'] ) || '' === trim( (string) $in['made_as'] ) ) ) {
				$warnings[] = __( 'A general kind without made_as: the products list and editor show no kind for it. Give made_as with what it is, such as Coffee maker.', 'wp-easycart' );
			}
			if ( 'total' === $b['stock'] && ! isset( $in['quantity'] ) ) {
				return new WP_Error( 'wp_easycart_builder_stock', __( 'Give quantity with stock total: counting stock with nothing in stock shows the product sold out. Leave stock out to not count it.', 'wp-easycart' ) );
			}
			if ( 'total' === $b['stock'] && 0 === (int) $in['quantity'] ) {
				$warnings[] = __( 'Stock is 0, so shoppers see the product sold out.', 'wp-easycart' );
			}
			if ( ! empty( $in['brand_id'] ) ) {
				$b['brand_id'] = (int) $in['brand_id'];
			} elseif ( isset( $in['brand'] ) ) {
				$b['brand'] = (string) $in['brand'];
			}
			if ( ! empty( $in['modifiers'] ) ) {
				$b['mods'] = array_values( array_unique( array_map( 'intval', (array) $in['modifiers'] ) ) ); /* each once, as before 6.0.8 */
			}
			$picked_up   = ! empty( $kind['base'] ) && in_array( $kind['base'], array( 'preorder', 'restaurant' ), true );
			$not_ships   = $picked_up ? __( 'is picked up', 'wp-easycart' ) : ( $b['ships'] ? '' : __( 'doesn’t ship', 'wp-easycart' ) );
			$b['addons'] = array();
			foreach ( isset( $in['new_modifiers'] ) ? (array) $in['new_modifiers'] : array() as $addon ) {
				$set = wp_easycart_abilities_products::addon_set( $addon );
				if ( is_wp_error( $set ) ) {
					return $set; /* before anything is made */
				}
				$warnings = array_merge( $warnings, $set['merged'], wp_easycart_abilities_products::reuse_hints( $set ) );
				unset( $set['merged'] );
				if ( '' !== $not_ships && wp_easycart_abilities_products::sounds_like_delivery( $set ) ) {
					/* translators: 1: modifier name, 2: how it reaches the customer */
					$warnings[] = sprintf( __( '%1$s reads like delivery, but this product %2$s: shoppers would pay for something the store doesn’t do. Take it off, or switch shipping on for the product.', 'wp-easycart' ), $set['name'], $not_ships );
				}
				$b['addons'][] = $set;
			}
			if ( ! empty( $in['inputs'] ) ) {
				$b['inputs'] = wp_easycart_abilities_products::input_sets( $in['inputs'] );
				if ( count( $b['inputs'] ) < count( (array) $in['inputs'] ) ) {
					return new WP_Error( 'wp_easycart_builder_input', __( 'An input needs a type ( text, textarea, date or file ) and a label.', 'wp-easycart' ) );
				}
			}
			if ( ! empty( $in['variations'] ) ) {
				$b['vrows'] = wp_easycart_abilities_products::variation_rows( $in['variations'] );
			}
			if ( ! empty( $in['option_photos'] ) ) {
				$b['vimg'] = wp_easycart_abilities_products::option_photo_rows( $in['option_photos'] );
			}
			if ( isset( $in['taxable'] ) ) {
				$b['taxable'] = $in['taxable'] ? 1 : 0;
			}
			if ( isset( $in['show_on_store_page'] ) ) {
				$b['store'] = $in['show_on_store_page'] ? 1 : 0;
			}
			$b['opts'] = array();
			$shown     = array();
			foreach ( isset( $in['options'] ) ? (array) $in['options'] : array() as $option ) {
				$option = (array) $option;
				if ( ! empty( $option['set'] ) ) {
					/* One of the store's saved variation sets, as it is. */
					$saved = wp_easycart_admin_product_builder::saved_sets( array( (int) $option['set'] ) );
					if ( ! $saved['versions'] ) {
						/* translators: %d: option set id */
						return new WP_Error( 'wp_easycart_option_shared', sprintf( __( 'Option set %d is not one of the store’s saved variation sets ( list-option-sets ).', 'wp-easycart' ), (int) $option['set'] ) );
					}
					if ( ! empty( $option['prices'] ) ) {
						/* translators: %s: option set name */
						return new WP_Error( 'wp_easycart_option_shared_prices', sprintf( __( '%s is a saved option set: what its choices add is shared by every product using it, so prices can’t be given with set. Change them in Products › Option sets, or give the set’s name and choices ( with prices ) instead of set to make it this product’s own.', 'wp-easycart' ), self::text( $saved['versions'][0]['name'] ) ) );
					}
					$b['opts'][] = array( 'set' => (int) $option['set'] );
					$shown[]     = array(
						'name'    => self::text( $saved['versions'][0]['name'] ) . ' ' . __( '( saved set )', 'wp-easycart' ),
						'choices' => array_map( array( __CLASS__, 'text' ), wp_list_pluck( $saved['versions'][0]['vals'], 'n' ) ),
					);
					continue;
				}
				$name    = isset( $option['name'] ) ? (string) $option['name'] : '';
				$choices = wp_easycart_abilities_products::unique_choices( isset( $option['choices'] ) ? (array) $option['choices'] : array(), $name, $warnings );
				$prices  = wp_easycart_abilities_products::choice_prices( $name, $choices, isset( $option['prices'] ) ? (array) $option['prices'] : array() );
				if ( is_wp_error( $prices ) ) {
					return $prices; /* before anything is made */
				}
				$vals = array();
				$adds = array();
				foreach ( $choices as $choice ) {
					$add    = isset( $prices[ (string) $choice ] ) ? $prices[ (string) $choice ] : 0;
					$vals[] = array(
						'n' => (string) $choice,
						'p' => $add,
					);
					$adds[] = $add > 0 ? sprintf( '%s ( + %s )', (string) $choice, wp_easycart_abilities::money( $add ) ) : (string) $choice;
				}
				$b['opts'][] = array(
					'name'  => $name,
					'style' => isset( $option['style'] ) ? (string) $option['style'] : 'dropdown',
					'vals'  => $vals,
				);
				$shown[]     = array(
					'name'    => $name,
					'choices' => $adds,
				);
			}
			$b['active'] = 0; /* D4: a product an assistant made waits, off the store, for the store owner */
			$b['how']    = wp_easycart_abilities::SOURCE;
			$b['then']   = 'list';
			$made        = wp_easycart_admin_product_builder::create( $b );
			if ( is_wp_error( $made ) ) {
				return new WP_Error( $made->get_error_code(), self::text( $made->get_error_message() ) );
			}
			$product_id = (int) $made['product_id'];
			wp_easycart_settings_history::note(
				array(
					'kind'     => 'note',
					'key'      => 'product:' . $product_id,
					'label'    => __( 'Product made, waiting to be switched on', 'wp-easycart' ),
					'new'      => $product_id,
					'new_text' => self::text( isset( $made['title'] ) ? $made['title'] : '' ),
				)
			);
			$batch = wp_easycart_abilities::commit();
			$edit  = admin_url( 'admin.php?page=wp-easycart-products&subpage=products&product_id=' . $product_id . '&ec_admin_form_action=edit' );
			$data  = array(
				'product_id' => $product_id,
				'status'     => 'draft',
				'batch'      => $batch,
			);
			if ( $shown ) {
				$data['options'] = $shown;
			}
			/* What one costs as made: each variation's own price and what modifiers add ( worked out from the saved product ). */
			$range = wp_easycart_abilities_products::price_range( $product_id );
			if ( $range ) {
				$data['prices']      = $range['words'];
				$data['price_range'] = $range;
			}
			if ( ! empty( $made['problems'] ) ) {
				/* Parts the product was made without ( an add-on, a saved modifier … ): said, never hidden. */
				$data['problems'] = array_map( array( __CLASS__, 'text' ), (array) $made['problems'] );
			}
			$setup = wp_easycart_abilities_products::get_setup( array( 'product_id' => $product_id ) );
			if ( ! is_wp_error( $setup ) ) {
				$data['setup'] = array_intersect_key( $setup, array_flip( array( 'kind', 'options', 'variations_all', 'stock_tracking', 'quantity', 'modifiers', 'categories', 'brand', 'photos', 'option_photos' ) ) );
			}
			$warnings = array_values( array_unique( $warnings ) );
			if ( $warnings ) {
				$data['warnings'] = $warnings;
			}
			return wp_easycart_abilities::answer(
				/* translators: %s: product name */
				sprintf( __( '“%s” is made as a draft, not on the store yet. The store owner checks it and switches it on.', 'wp-easycart' ), self::text( isset( $made['title'] ) ? $made['title'] : '' ) ) . ( empty( $data['problems'] ) ? '' : ' ' . __( 'Some parts could not be made; see problems.', 'wp-easycart' ) ) . ( $warnings ? ' ' . __( 'Show the store owner the warnings too.', 'wp-easycart' ) : '' ),
				$data,
				array( __( 'Open the product', 'wp-easycart' ) => $edit )
			);
		}

		/* ---- Policies ---- */

		/**
		 * The drafted text of a policy.
		 *
		 * @param array $in type.
		 * @return array|WP_Error
		 */
		public static function draft_policy( $in ) {
			$draft = wp_easycart_admin_policy_drafts::draft( isset( $in['type'] ) ? sanitize_key( (string) $in['type'] ) : '' );
			if ( is_wp_error( $draft ) ) {
				return $draft;
			}
			$text = trim( preg_replace( "/\n{3,}/", "\n\n", wp_strip_all_tags( preg_replace( '/<\/(p|h[1-6]|li)>/i', "$0\n", (string) $draft['content'] ) ) ) );
			return wp_easycart_abilities::answer(
				/* translators: %s: page title */
				sprintf( __( 'The %s draft, from the store’s own answers. A starting point for the store owner to check, not legal advice.', 'wp-easycart' ), $draft['title'] ),
				array(
					'title' => $draft['title'],
					'text'  => $text,
				)
			);
		}

		/**
		 * Make a draft policy page.
		 *
		 * @param array $in type.
		 * @return array|WP_Error
		 */
		public static function create_policy_page( $in ) {
			$made = wp_easycart_admin_setup_wizard::create_policy_page( isset( $in['type'] ) ? sanitize_key( (string) $in['type'] ) : '' );
			if ( is_wp_error( $made ) ) {
				return $made;
			}
			/* 6.0.7 ( case study L34 ): a policy page gets a description for search engines too, as create-site-pages' pages do. */
			$description = '';
			if ( class_exists( 'wp_easycart_site_look' ) ) {
				$words = isset( $in['description'] ) ? trim( (string) $in['description'] ) : '';
				if ( '' === $words && preg_match_all( '#<p[^>]*>(.*?)</p>#s', (string) get_post_field( 'post_content', (int) $made['id'] ), $paragraphs ) ) {
					foreach ( $paragraphs[1] as $paragraph ) {
						if ( strlen( trim( wp_strip_all_tags( $paragraph ) ) ) >= 40 ) {
							$words = $paragraph;
							break;
						}
					}
				}
				$description = wp_easycart_site_look::description( $words );
				if ( '' !== $description ) {
					wp_easycart_site_look::put_description( (int) $made['id'], $description );
				}
			}
			wp_easycart_settings_history::note(
				array(
					'kind'     => 'note',
					'key'      => 'page:' . (int) $made['id'],
					'label'    => __( 'Policy page drafted', 'wp-easycart' ),
					'new'      => (int) $made['id'],
					'new_text' => self::text( $made['title'] ),
				)
			);
			$batch = wp_easycart_abilities::commit();
			$data  = array(
				'page_id' => (int) $made['id'],
				'batch'   => $batch,
			);
			if ( '' !== $description ) {
				$data['description'] = $description;
			}
			return wp_easycart_abilities::answer(
				/* translators: %s: page title */
				sprintf( __( '%s is made. It isn’t published: the store owner reads it, changes what doesn’t fit, and publishes it.', 'wp-easycart' ), self::text( $made['title'] ) ),
				$data,
				array( __( 'Edit the page', 'wp-easycart' ) => (string) $made['edit'] )
			);
		}

		/* ---- Helpers ---- */

		/**
		 * Plain words from a label or HTML.
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		public static function text( $value ) {
			if ( ! is_scalar( $value ) ) {
				return '';
			}
			/* 6.0.7 ( case study L10 ): an email in angle brackets ( "Store <orders@example.com>" ) is words, not a tag. */
			$value = preg_replace( '/<([^<>\s@]+@[^<>\s]+)>/', '&lt;$1&gt;', (string) $value );
			return trim( html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' ) );
		}
	}

endif;
