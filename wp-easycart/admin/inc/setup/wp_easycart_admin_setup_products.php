<?php
/**
 * WP EasyCart Admin — Store setup › Products, and Settings › Products as a Store setup page ( 6.0.7, Matt: "the product settings looks
 * good, lets build it", with what his Store details review asked for: searchable boxes, helpful tips, missing things made obvious ).
 *
 * Products are made and managed under Products, never here ( v3 of the guided setup plan ): the area counts them for the overview and
 * Store Status. Its page is drawn by the setup frame in place of the declared page, at its own address ( page_slug(): subpage=products ):
 * cards that show what shoppers see first and the controls beside it. Who can shop ( one question in place of catalog mode, its two texts
 * and the store's roles ), the product page ( a page that follows each part switched on or off ), the store page ( sorting, paging,
 * the filter sidebar with searchable category, manufacturer and option set pickers ), prices, stock, after Add to cart, reviews, search,
 * and inquiry form protection as three levels with every number under Customize. Every setting stays the declaration's
 * ( admin/template/settings/products.php: search, sanitizing, history labels ); this page writes through it ( save_field(), source
 * setup-products ) and the frame draws it again in place. What no card shows is drawn under Fine-tune by the settings engine.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_products' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_products extends wp_easycart_admin_setup_area {

		/** The declared page this page is drawn in place of. */
		const PAGE = 'products';

		/**
		 * What this request has read once ( counts, sample, prices, roles ); forget() reads them again.
		 *
		 * @var array
		 */
		private static $kept = array();

		/** Reads the store again on the next ask ( a test drawing the page in several states in one request ). */
		public static function forget() {
			self::$kept = array();
		}

		/** Share links shoppers still use ( option => network; Email is worded by email_word() ). */
		const SHARE = array(
			'ec_option_use_facebook_icon'  => 'Facebook',
			'ec_option_use_twitter_icon'   => 'X',
			'ec_option_use_pinterest_icon' => 'Pinterest',
			'ec_option_use_email_icon'     => '',
			'ec_option_use_linkedin_icon'  => 'LinkedIn',
		);

		/** Share links to services that closed: listed only while on, with a way to turn them off. */
		const RETIRED_SHARE = array(
			'ec_option_use_googleplus_icon' => 'Google+',
			'ec_option_use_myspace_icon'    => 'MySpace',
			'ec_option_use_delicious_icon'  => 'Delicious',
			'ec_option_use_digg_icon'       => 'Digg',
		);

		/** The sort choices shoppers get, in the sort menu's order ( option => the sort value it offers ). */
		const SORTS = array(
			'ec_option_product_filter_0' => '0',
			'ec_option_product_filter_1' => '1',
			'ec_option_product_filter_2' => '2',
			'ec_option_product_filter_3' => '3',
			'ec_option_product_filter_4' => '4',
			'ec_option_product_filter_5' => '5',
			'ec_option_product_filter_8' => '8',
			'ec_option_product_filter_6' => '6',
			'ec_option_product_filter_7' => '7',
		);

		/** What search looks at ( option ). */
		const SEARCH = array(
			'ec_option_search_title',
			'ec_option_search_model_number',
			'ec_option_search_manufacturer',
			'ec_option_search_description',
			'ec_option_search_short_description',
			'ec_option_search_menu',
		);

		/** The inquiry protection levels ( Standard = the declaration's defaults ); the blocked words stay as typed whatever the level. */
		const INQUIRY = array(
			'off'      => array(
				'ec_option_inquiry_honeypot'       => 0,
				'ec_option_inquiry_min_seconds'    => 0,
				'ec_option_inquiry_rate_limit'     => 0,
				'ec_option_inquiry_require_login'  => 0,
				'ec_option_inquiry_content_checks' => 0,
			),
			'standard' => array(
				'ec_option_inquiry_honeypot'        => 1,
				'ec_option_inquiry_min_seconds'     => 4,
				'ec_option_inquiry_rate_limit'      => 1,
				'ec_option_inquiry_max_per_ip'      => 10,
				'ec_option_inquiry_max_per_email'   => 5,
				'ec_option_inquiry_max_per_product' => 3,
				'ec_option_inquiry_require_login'   => 0,
				'ec_option_inquiry_content_checks'  => 1,
				'ec_option_inquiry_max_length'      => 4000,
				'ec_option_inquiry_max_links'       => 3,
			),
			'strict'   => array(
				'ec_option_inquiry_honeypot'        => 1,
				'ec_option_inquiry_min_seconds'     => 6,
				'ec_option_inquiry_rate_limit'      => 1,
				'ec_option_inquiry_max_per_ip'      => 5,
				'ec_option_inquiry_max_per_email'   => 3,
				'ec_option_inquiry_max_per_product' => 2,
				'ec_option_inquiry_require_login'   => 1,
				'ec_option_inquiry_content_checks'  => 1,
				'ec_option_inquiry_max_length'      => 2000,
				'ec_option_inquiry_max_links'       => 0,
			),
		);

		/** Pickers that search a store table ( option => kind ). */
		const PICKERS = array(
			'ec_option_store_sidebar_categories'     => 'categories',
			'ec_option_store_sidebar_manufacturers'  => 'manufacturers',
			'ec_option_store_sidebar_option_filters' => 'options',
			'ec_option_sidebar_category_filter_id'   => 'categories',
		);

		/** Every setting a card draws; the declaration's others go under Fine-tune. */
		const DRAWN = array(
			'ec_option_display_as_catalog', 'ec_option_vacation_mode_button_text', 'ec_option_vacation_mode_banner_text', 'ec_option_restrict_store',
			'ec_option_show_breadcrumbs', 'ec_option_show_model_number', 'ec_option_show_categories', 'ec_option_show_manufacturer', 'ec_option_show_magnification',
			'ec_option_show_large_popup', 'ec_option_product_safety', 'ec_option_product_image_default',
			'ec_option_product_sections_look', 'ec_option_product_sections_first_open', 'ec_option_product_sections', 'ec_option_product_sections_own', 'ec_option_product_sections_shipping_note',
			'ec_option_use_facebook_icon', 'ec_option_use_twitter_icon', 'ec_option_use_pinterest_icon', 'ec_option_use_email_icon', 'ec_option_use_linkedin_icon',
			'ec_option_use_delicious_icon', 'ec_option_use_myspace_icon', 'ec_option_use_digg_icon', 'ec_option_use_googleplus_icon',
			'ec_option_show_sort_box', 'ec_option_default_store_filter', 'ec_option_product_filter_0', 'ec_option_product_filter_1', 'ec_option_product_filter_2',
			'ec_option_product_filter_3', 'ec_option_product_filter_4', 'ec_option_product_filter_5', 'ec_option_product_filter_8', 'ec_option_product_filter_6',
			'ec_option_product_filter_7', 'ec_option_short_description_on_product', 'ec_option_show_featured_categories', 'ec_option_enable_product_paging',
			'ec_option_enable_product_paging_per_page', 'ec_option_show_store_sidebar', 'ec_option_store_sidebar_position', 'ec_option_store_sidebar_include_search',
			'ec_option_store_sidebar_include_categories', 'ec_option_store_sidebar_categories', 'ec_option_store_sidebar_include_manufacturers',
			'ec_option_store_sidebar_manufacturers', 'ec_option_store_sidebar_include_pricepoints', 'ec_option_sidebar_include_option_filters',
			'ec_option_store_sidebar_option_filters', 'ec_option_sidebar_include_category_filters', 'ec_option_sidebar_category_filter_id',
			'ec_option_sidebar_category_filter_method', 'ec_option_sidebar_category_filter_open', 'ec_option_store_sidebar_filter_clear', 'ec_option_store_filters_look', 'ec_option_store_filters_counts', 'ec_option_store_sidebar_include_in_stock',
			'ec_option_store_sidebar_include_location', 'ec_option_sidebar_include_categories_first', 'ec_option_show_card_savings', 'ec_option_show_prior_price', 'ec_option_show_promotion_discount_total',
			'ec_option_show_coupon_discount_total', 'ec_option_tiered_price_format', 'ec_option_hide_price_seasonal', 'ec_option_hide_price_inquiry',
			'ec_option_show_stock_quantity', 'ec_option_hide_out_of_stock', 'ec_option_cancel_restock', 'ec_option_stock_removed_in_cart',
			'ec_option_tempcart_stock_hours', 'ec_option_tempcart_stock_timeframe', 'ec_option_enable_inventory_notification',
			'ec_option_addtocart_return_to_product', 'ec_option_redirect_add_to_cart', 'ec_option_product_add_to_cart_enable_quantity', 'ec_option_subscription_one_only',
			'ec_option_customer_review_require_login', 'ec_option_customer_review_show_user_name', 'ec_option_customer_review_notification',
			'ec_option_use_live_search', 'ec_option_search_title', 'ec_option_search_model_number', 'ec_option_search_manufacturer', 'ec_option_search_description',
			'ec_option_search_short_description', 'ec_option_search_menu', 'ec_option_search_by_or',
			'ec_option_inquiry_honeypot', 'ec_option_inquiry_min_seconds', 'ec_option_inquiry_rate_limit', 'ec_option_inquiry_max_per_ip',
			'ec_option_inquiry_max_per_email', 'ec_option_inquiry_max_per_product', 'ec_option_inquiry_require_login', 'ec_option_inquiry_content_checks',
			'ec_option_inquiry_max_length', 'ec_option_inquiry_max_links', 'ec_option_inquiry_blocklist',
		);

		public function slug() {
			return 'products';
		}

		public function title() {
			return __( 'Products', 'wp-easycart' );
		}

		public function order() {
			return 10;
		}

		public function icon() {
			return 'box';
		}

		/** No sidebar entry of its own: the settings list already has Products. */
		public function group() {
			return '';
		}

		public function has_page() {
			return class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( self::PAGE );
		}

		public function page_slug() {
			return self::PAGE;
		}

		public function description() {
			return __( 'How products look, sell and stay in stock on your store.', 'wp-easycart' );
		}

		public function url() {
			return $this->has_page() ? admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE ) : self::list_url();
		}

		public function borrowed_keys() {
			return self::ELSEWHERE;
		}

		/** The products list. */
		public static function list_url() {
			return admin_url( 'admin.php?page=wp-easycart-products&subpage=products' );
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

		public function print_header_actions() {
			$add = function_exists( 'wp_easycart_admin_product_new_url' ) ? wp_easycart_admin_product_new_url() : self::list_url();
			echo '<a class="ecv2-btn" href="' . esc_url( self::list_url() ) . '">' . esc_html__( 'Product list', 'wp-easycart' ) . '</a>';
			echo '<a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( $add ) . '">' . esc_html__( 'Add product', 'wp-easycart' ) . '</a>';
		}

		public function history_pages() {
			return array( self::PAGE );
		}

		/** What no card draws: the settings engine's own rows. */
		public function fine_tune() {
			$keys = array();
			$page = class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::page( self::PAGE ) : null;
			if ( $page ) {
				foreach ( (array) $page['sections'] as $section ) {
					foreach ( (array) $section['fields'] as $key => $field ) {
						if ( ! in_array( $key, self::DRAWN, true ) && 'html' !== $field['type'] ) {
							$keys[] = $key;
						}
					}
				}
			}
			return array(
				'page'  => self::PAGE,
				'keys'  => $keys,
				'empty' => '',
			);
		}

		public function all_settings() {
			return array(
				array(
					'label' => __( 'Product reviews', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-products&subpage=reviews' ),
					'desc'  => __( 'Approve reviews, and ask buyers for one after delivery.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Manufacturers', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-products&subpage=manufacturers' ),
					'desc'  => __( 'Brands, and the product safety details shoppers in the EU see.', 'wp-easycart' ),
				),
			);
		}

		public function enqueue() {
			if ( function_exists( 'wp_enqueue_media' ) ) {
				wp_enqueue_media();
			}
			$base = plugins_url( '/admin/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			/* Store details' cards, fields and choice buttons are this page's too. */
			wp_enqueue_style( 'wp_easycart_admin_setup_store_v2_css', $base . 'css/setup-store-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $base . 'css/setup-products-v2.css', array( 'wp_easycart_admin_setup_store_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_products_v2_js', $base . 'js/setup-products-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_admin_setup_products_v2_js',
				'ecpr_vars',
				array(
					'i18n' => array(
						'saved'       => __( 'Saved.', 'wp-easycart' ),
						'done'        => __( 'Done. Undo is under Recent changes.', 'wp-easycart' ),
						'image_title' => __( 'Choose the picture for products without a photo', 'wp-easycart' ),
						'image_use'   => __( 'Use this picture', 'wp-easycart' ),
						'searching'   => __( 'Searching…', 'wp-easycart' ),
						/* translators: %s: what was typed */
						'no_match'    => __( 'Nothing matches “%s”.', 'wp-easycart' ),
						'all_picked'  => __( 'Everything that matches is already chosen.', 'wp-easycart' ),
						/* translators: %s: a category, manufacturer, option set or customer role */
						'remove'      => __( 'Remove %s', 'wp-easycart' ),
						/* translators: %s: a category */
						'remove_one'  => __( 'Remove %s', 'wp-easycart' ),
						'own_title'   => __( 'Give the section a name.', 'wp-easycart' ),
						'own_text'    => __( 'Write what the section says, or pick a page.', 'wp-easycart' ),
						'own_page'    => __( 'Pick a published page.', 'wp-easycart' ),
						'own_pick'    => __( 'Pick at least one category.', 'wp-easycart' ),
					),
				)
			);
			/* 6.0.7 ( D15 ): the page sizes and price ranges are edited here, in dialogs drawn by their list screens' own editors
			   ( settings-lists-v2.js ). Printed once in the footer, outside the parts the page draws again. */
			if ( self::lists_ready() ) {
				include_once EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_catalog_v2.php';
				wp_easycart_admin_catalog_v2_enqueue( 'perpage' );
				add_action( 'admin_footer', array( __CLASS__, 'print_list_dialogs' ) );
			}
		}

		/* ---- Page sizes and price ranges ( 6.0.7, D15: Per page options and Price points left the Settings menu ) ---- */

		/** The two dialogs: key => dialog id ( an address ending #<id> opens it ). */
		const LIST_DIALOGS = array(
			'sizes'  => 'ecpr_sizes_dialog',
			'prices' => 'ecpr_prices_dialog',
		);

		/** Whether the page sizes and price ranges editors are there. */
		private static function lists_ready() {
			foreach ( array( 'perpage', 'pricepoint' ) as $list ) {
				$file = EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_' . $list . '_v2.php';
				if ( ! class_exists( 'wp_easycart_admin_' . $list . '_v2' ) && file_exists( $file ) ) {
					include_once $file;
				}
			}
			return class_exists( 'wp_easycart_admin_perpage_v2' ) && class_exists( 'wp_easycart_admin_pricepoint_v2' ) && method_exists( 'wp_easycart_admin_perpage_v2', 'values' );
		}

		/** This page with one of its dialogs open ( sizes | prices ): the admin search, Elementor's settings links, Worth a look. */
		public static function dialog_url( $which ) {
			$url = admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE );
			return isset( self::LIST_DIALOGS[ $which ] ) ? $url . '#' . self::LIST_DIALOGS[ $which ] : $url;
		}

		/** "12, 24, 48 · shoppers start on 24" for the Store page card. */
		private static function sizes_text() {
			if ( ! self::lists_ready() ) {
				return '';
			}
			$vals = wp_easycart_admin_perpage_v2::values();
			if ( ! $vals ) {
				return __( 'None yet', 'wp-easycart' );
			}
			$nums = array();
			$def  = 0;
			foreach ( $vals as $v ) {
				$nums[] = number_format_i18n( $v['value'] );
				$def    = $v['is_default'] ? $v['value'] : $def;
			}
			/* translators: 1: page sizes, such as 12, 24, 48; 2: the one shoppers start on */
			return $def ? sprintf( __( '%1$s · shoppers start on %2$s', 'wp-easycart' ), implode( ', ', $nums ), number_format_i18n( $def ) ) : implode( ', ', $nums );
		}

		/** "Under $25 · $25 – $50 · …" for the filter sidebar's Price ranges. */
		private static function prices_text() {
			if ( ! self::lists_ready() ) {
				return '';
			}
			$labels = array();
			foreach ( wp_easycart_admin_pricepoint_v2::rows() as $row ) {
				$labels[] = wp_strip_all_tags( (string) wp_easycart_admin_pricepoint_v2::label( $row ) );
			}
			if ( count( $labels ) > 4 ) {
				/* translators: %s: number of other price ranges */
				$labels = array_merge( array_slice( $labels, 0, 3 ), array( sprintf( __( '%s more', 'wp-easycart' ), number_format_i18n( count( $labels ) - 3 ) ) ) );
			}
			return implode( ' · ', $labels );
		}

		/** A Change button that opens one of the dialogs. */
		private static function list_button( $which, $words ) {
			return '<button type="button" class="ecsd2-link ecpr-link-btn" data-ecsu-open="' . esc_attr( self::LIST_DIALOGS[ $which ] ) . '" aria-haspopup="dialog">' . esc_html( $words ) . '</button>';
		}

		/** The dialogs ( admin_footer ): each list screen's editor as it is drawn on its own page, without its page header. */
		public static function print_list_dialogs() {
			if ( ! self::lists_ready() || ( ! current_user_can( 'wpec_settings' ) && ! current_user_can( 'manage_options' ) ) ) {
				return;
			}
			$lists = array(
				'sizes'  => array( __( 'Page sizes shoppers pick from', 'wp-easycart' ), __( 'The store page shows this many products at a time. Shoppers start on the default ( the star ) and can pick another when Let shoppers pick a page size is on.', 'wp-easycart' ), 'wp_easycart_admin_perpage_v2' ),
				'prices' => array( __( 'Price ranges', 'wp-easycart' ), __( 'The ranges the filter sidebar’s Price group offers, with how many products are in each.', 'wp-easycart' ), 'wp_easycart_admin_pricepoint_v2' ),
			);
			echo '<div id="ecv2-toast-container" class="ecpr-list-toasts"></div>';
			foreach ( $lists as $which => $list ) {
				$id = self::LIST_DIALOGS[ $which ];
				echo '<dialog class="ecsu-dialog ecpr-list-dialog is-' . esc_attr( $which ) . '" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id ) . '_title">';
				echo '<div class="ecsu-dialog-head"><h2 id="' . esc_attr( $id ) . '_title">' . esc_html( $list[0] ) . '</h2><button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="' . esc_attr__( 'Close', 'wp-easycart' ) . '">&times;</button></div>';
				echo '<div class="ecsu-dialog-body"><p class="ecsu-dialog-intro">' . esc_html( $list[1] ) . '</p>';
				$editor = new $list[2]();
				$editor->output( true );
				echo '</div></dialog>';
			}
		}

		/* ---- What the store is set to ---- */
		/** Settings drawn here that another page declares ( D2 of the Checkout plan: stock alerts live on Checkout's declaration ). */
		const ELSEWHERE = array(
			'ec_option_low_stock_trigger_total'  => 'checkout',
			'ec_option_send_low_stock_emails'    => 'checkout',
			'ec_option_send_out_of_stock_emails' => 'checkout',
		);

		/** The declaration's helpers ( loaded with the declared page ). */
		private static function declaration() {
			if ( class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				wp_easycart_admin_settings_registry::page( self::PAGE );
			}
		}

		/** A declared field with its key, or null. */
		private static function field( $key ) {
			static $fields = array();
			if ( ! array_key_exists( $key, $fields ) ) {
				$page           = isset( self::ELSEWHERE[ $key ] ) ? self::ELSEWHERE[ $key ] : self::PAGE;
				$field          = class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::field( $page, $key ) : null;
				$fields[ $key ] = $field ? array_merge( $field, array( 'key' => $key ) ) : null;
			}
			return $fields[ $key ];
		}

		/** A setting's value as the store reads it ( the declaration's default while never saved ). */
		private static function val( $key ) {
			$field = self::field( $key );
			return $field ? wp_easycart_admin_settings_registry::value( $field ) : get_option( $key );
		}

		/** Whether a switch is on. */
		private static function on( $key ) {
			return (bool) (int) self::val( $key );
		}

		/** A select's or pills' choices from the declaration ( value => words ). */
		private static function choices( $key ) {
			$field = self::field( $key );
			return $field ? (array) wp_easycart_admin_settings_registry::options( $field ) : array();
		}

		/** '' ( usable ), pro ( a plan ) or update ( a newer WP EasyCart PRO ) for a declared Pro row. */
		private function lock_of( $key ) {
			$field = self::field( $key );
			if ( ! $field || ! wp_easycart_admin_settings_registry::is_locked( $field ) ) {
				return '';
			}
			return 'update' === $this->pro_lock() ? 'update' : 'pro';
		}

		/** The word Email in the share list. */
		private static function email_word() {
			return __( 'Email', 'wp-easycart' );
		}

		/**
		 * Products in the store ( drafts left out ): how many, shown, sold out but still listed, counting their stock, taking
		 * inquiries, seasonal, subscriptions, with reviews on.
		 *
		 * @return array
		 */
		public function counts() {
			if ( isset( self::$kept['counts'] ) ) {
				return self::$kept['counts'];
			}
			global $wpdb;
			$drafts = function_exists( 'wp_easycart_product_draft_sql' ) ? str_replace( '%%', '%', wp_easycart_product_draft_sql( '' ) ) : '';
			$row    = $wpdb->get_row( 'SELECT COUNT( product_id ) AS total, SUM( CASE WHEN activate_in_store = 1 THEN 1 ELSE 0 END ) AS active, SUM( CASE WHEN activate_in_store = 1 AND ( show_stock_quantity = 1 OR use_optionitem_quantity_tracking = 1 ) AND stock_quantity <= 0 AND allow_backorders = 0 THEN 1 ELSE 0 END ) AS sold_out, SUM( CASE WHEN activate_in_store = 1 AND ( show_stock_quantity = 1 OR use_optionitem_quantity_tracking = 1 ) THEN 1 ELSE 0 END ) AS tracked, SUM( CASE WHEN inquiry_mode = 1 THEN 1 ELSE 0 END ) AS inquiry, SUM( CASE WHEN catalog_mode = 1 THEN 1 ELSE 0 END ) AS seasonal, SUM( CASE WHEN is_subscription_item = 1 THEN 1 ELSE 0 END ) AS subscriptions, SUM( CASE WHEN use_customer_reviews = 1 THEN 1 ELSE 0 END ) AS reviews FROM ec_product WHERE 1 = 1' . $drafts ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL from wp_easycart_product_draft_sql().
			$counts = array();
			foreach ( array( 'total', 'active', 'sold_out', 'tracked', 'inquiry', 'seasonal', 'subscriptions', 'reviews' ) as $key ) {
				$counts[ $key ] = ( $row && isset( $row->$key ) ) ? (int) $row->$key : 0;
			}
			self::$kept['counts'] = $counts;
			return $counts;
		}

		/** The roles allowed to see the store ( none = everyone ). */
		private static function roles_now() {
			$roles = array();
			foreach ( explode( '***', (string) self::val( 'ec_option_restrict_store' ) ) as $role ) {
				$role = trim( $role );
				if ( '' !== $role && '0' !== $role ) {
					$roles[] = $role;
				}
			}
			return $roles;
		}

		/**
		 * The store's customer roles with how many customers have each, most used first ( the members only picker offers them
		 * that way, so a store with a hundred roles finds the ones it uses without a wall of choices ).
		 *
		 * @return array list of role, label, count
		 */
		public static function role_rows() {
			if ( isset( self::$kept['roles'] ) ) {
				return self::$kept['roles'];
			}
			self::declaration();
			global $wpdb;
			$options = function_exists( 'wp_easycart_settings_products_role_options' ) ? wp_easycart_settings_products_role_options() : array();
			unset( $options['0'] );
			/* Counted apart and matched in PHP: ec_user and ec_role can be in different collations on older stores. */
			$counts = array();
			foreach ( (array) $wpdb->get_results( 'SELECT user_level, COUNT( user_id ) AS n FROM ec_user GROUP BY user_level' ) as $row ) {
				$key            = strtolower( trim( (string) $row->user_level ) );
				$counts[ $key ] = ( isset( $counts[ $key ] ) ? $counts[ $key ] : 0 ) + (int) $row->n;
			}
			$rows = array();
			foreach ( $options as $role => $label ) {
				$key    = strtolower( trim( (string) $role ) );
				$rows[] = array(
					'role'  => (string) $role,
					'label' => (string) $label,
					'count' => isset( $counts[ $key ] ) ? $counts[ $key ] : 0,
				);
			}
			usort(
				$rows,
				function ( $a, $b ) {
					return ( $a['count'] !== $b['count'] ) ? $b['count'] - $a['count'] : strcasecmp( $a['label'], $b['label'] );
				}
			);
			self::$kept['roles'] = $rows;
			return $rows;
		}

		/** Who can shop: all | catalog | roles. */
		private static function who() {
			if ( self::on( 'ec_option_display_as_catalog' ) ) {
				return 'catalog';
			}
			return self::roles_now() ? 'roles' : 'all';
		}

		/** The inquiry level the saved values make: off | standard | strict | custom. */
		public static function inquiry_level() {
			foreach ( self::INQUIRY as $level => $values ) {
				$same = true;
				foreach ( $values as $key => $value ) {
					if ( (int) self::val( $key ) !== (int) $value ) {
						$same = false;
						break;
					}
				}
				if ( $same ) {
					return $level;
				}
			}
			return 'custom';
		}

		/** Short sort words for the chips and the list's menu ( value => words ). */
		private static function sort_short() {
			return array(
				'0' => __( 'Your order', 'wp-easycart' ),
				'1' => __( 'Price ↑', 'wp-easycart' ),
				'2' => __( 'Price ↓', 'wp-easycart' ),
				'3' => __( 'A–Z', 'wp-easycart' ),
				'4' => __( 'Z–A', 'wp-easycart' ),
				'5' => __( 'Newest', 'wp-easycart' ),
				'8' => __( 'Oldest', 'wp-easycart' ),
				'6' => __( 'Best rated', 'wp-easycart' ),
				'7' => __( 'Most viewed', 'wp-easycart' ),
			);
		}

		/** How lists open, as a sentence ( the default sort ). */
		private static function sort_sentence( $value ) {
			$words = array(
				'0' => __( 'Lists open in the order you set', 'wp-easycart' ),
				'1' => __( 'Lists open cheapest first', 'wp-easycart' ),
				'2' => __( 'Lists open dearest first', 'wp-easycart' ),
				'3' => __( 'Lists open by title, A to Z', 'wp-easycart' ),
				'4' => __( 'Lists open by title, Z to A', 'wp-easycart' ),
				'5' => __( 'Lists open newest first', 'wp-easycart' ),
				'8' => __( 'Lists open oldest first', 'wp-easycart' ),
				'6' => __( 'Lists open best rated first', 'wp-easycart' ),
				'7' => __( 'Lists open most viewed first', 'wp-easycart' ),
			);
			return isset( $words[ (string) $value ] ) ? $words[ (string) $value ] : $words['0'];
		}

		/** Price ranges set up for the price filter. */
		private static function price_points() {
			global $wpdb;
			return (int) $wpdb->get_var( 'SELECT COUNT( pricepoint_id ) FROM ec_pricepoint' );
		}

		/** A picker's chosen rows ( value, label, hint ) in the stored order. */
		private static function picked( $key ) {
			$kind = isset( self::PICKERS[ $key ] ) ? self::PICKERS[ $key ] : '';
			$raw  = trim( (string) self::val( $key ) );
			if ( '' === $kind || '' === $raw || '0' === $raw || ! function_exists( 'wp_easycart_settings_products_picker_lookup' ) ) {
				return array();
			}
			$ids  = array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ), 'strlen' ) );
			$rows = array();
			foreach ( (array) wp_easycart_settings_products_picker_lookup( $kind, $ids ) as $row ) {
				$rows[ (string) $row['value'] ] = $row;
			}
			$ordered = array();
			foreach ( $ids as $id ) {
				if ( isset( $rows[ $id ] ) ) {
					$ordered[] = $rows[ $id ];
				}
			}
			return $ordered;
		}

		/**
		 * Real products for the previews ( a reduced one first ), or a stand-in.
		 *
		 * The product page draws the first one large ( large: its picture, full: the large view's ), the lists small.
		 *
		 * @return array first ( title, model, price, list, picture, large, full, short, stock, cats, make ), items
		 */
		private static function sample() {
			if ( isset( self::$kept['sample'] ) ) {
				return self::$kept['sample'];
			}
			global $wpdb;
			$drafts = function_exists( 'wp_easycart_product_draft_sql' ) ? str_replace( '%%', '%', wp_easycart_product_draft_sql( '' ) ) : '';
			$rows   = $wpdb->get_results( 'SELECT * FROM ec_product WHERE activate_in_store = 1' . $drafts . ' ORDER BY ( list_price > price ) DESC, product_id ASC LIMIT 3' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL from wp_easycart_product_draft_sql().
			$items  = array();
			$pics   = class_exists( 'wp_easycart_product_image' );
			foreach ( (array) $rows as $row ) {
				$first   = ! $items;
				$items[] = array(
					'id'      => (int) $row->product_id,
					'title'   => wp_specialchars_decode( (string) $row->title, ENT_QUOTES ),
					'model'   => (string) $row->model_number,
					'price'   => (float) $row->price,
					'list'    => (float) $row->list_price,
					'picture' => $pics ? (string) wp_easycart_product_image::main_url( $row, 'medium' ) : '',
					'large'   => ( $pics && $first ) ? (string) wp_easycart_product_image::main_url( $row, 'large' ) : '',
					'full'    => ( $pics && $first ) ? (string) wp_easycart_product_image::main_url( $row, 'full' ) : '',
					'short'   => wp_trim_words( wp_strip_all_tags( stripslashes( (string) $row->short_description ) ), 6, '…' ),
					'stock'   => (int) $row->stock_quantity,
					'maker'   => (int) $row->manufacturer_id,
				);
			}
			if ( ! $items ) {
				$items[] = array(
					'id'      => 0,
					'title'   => __( 'Linen Apron', 'wp-easycart' ),
					'model'   => 'LA-201',
					'price'   => 39,
					'list'    => 59,
					'picture' => '',
					'large'   => '',
					'full'    => '',
					'short'   => __( 'Washed linen, two pockets', 'wp-easycart' ),
					'stock'   => 3,
					'maker'   => 0,
				);
			}
			$first         = $items[0];
			$first['cats'] = array();
			$first['make'] = '';
			if ( $first['id'] > 0 ) {
				$first['cats'] = array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT c.category_name FROM ec_categoryitem ci INNER JOIN ec_category c ON c.category_id = ci.category_id WHERE ci.product_id = %d ORDER BY c.category_name ASC LIMIT 2', $first['id'] ) ) );
				if ( $first['maker'] > 0 ) {
					$first['make'] = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT `name` FROM ec_manufacturer WHERE manufacturer_id = %d', $first['maker'] ) );
				}
			} else {
				$first['cats'] = array( __( 'Kitchen', 'wp-easycart' ), __( 'Gifts', 'wp-easycart' ) );
				$first['make'] = __( 'Hearth & Loom', 'wp-easycart' );
			}
			self::$kept['sample'] = array(
				'first' => $first,
				'items' => $items,
			);
			return self::$kept['sample'];
		}

		/**
		 * What the price switches act on in this store: volume-priced products ( one with its lowest price ), promotions and
		 * coupons that can show on a cart line ( one name each ). Shown products only; drafts left out.
		 *
		 * @return array tiers, tier ( title, price, low ) | null, promotions, promotion, coupons, coupon
		 */
		private static function price_facts() {
			if ( isset( self::$kept['prices'] ) ) {
				return self::$kept['prices'];
			}
			global $wpdb;
			$drafts = function_exists( 'wp_easycart_product_draft_sql' ) ? str_replace( '%%', '%', wp_easycart_product_draft_sql( 'p' ) ) : '';
			$facts  = array(
				'tiers'      => (int) $wpdb->get_var( 'SELECT COUNT( DISTINCT t.product_id ) FROM ec_pricetier t INNER JOIN ec_product p ON p.product_id = t.product_id WHERE p.activate_in_store = 1' . $drafts ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL from wp_easycart_product_draft_sql().
				'tier'       => null,
				'promotions' => (int) $wpdb->get_var( 'SELECT COUNT( promotion_id ) FROM ec_promotion' ),
				'promotion'  => (string) $wpdb->get_var( 'SELECT `name` FROM ec_promotion ORDER BY promotion_id DESC LIMIT 1' ),
				'coupons'    => (int) $wpdb->get_var( 'SELECT COUNT( promocode_id ) FROM ec_promocode' ),
				'coupon'     => (string) $wpdb->get_var( 'SELECT promocode_id FROM ec_promocode ORDER BY promocode_id ASC LIMIT 1' ),
			);
			if ( $facts['tiers'] > 0 ) {
				$tier = $wpdb->get_row( 'SELECT p.title, p.price, MIN( t.price ) AS low FROM ec_pricetier t INNER JOIN ec_product p ON p.product_id = t.product_id WHERE p.activate_in_store = 1' . $drafts . ' GROUP BY p.product_id, p.title, p.price ORDER BY p.product_id ASC LIMIT 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL from wp_easycart_product_draft_sql().
				if ( $tier ) {
					$facts['tier'] = array(
						'title' => wp_specialchars_decode( (string) $tier->title, ENT_QUOTES ),
						'price' => (float) $tier->price,
						'low'   => (float) $tier->low,
					);
				}
			}
			/* Offers ( WP EasyCart PRO ) run instead of the classic promotions and coupons once they are on. */
			if ( function_exists( 'wp_easycart_offers_active' ) && wp_easycart_offers_active() ) {
				$auto = (int) $wpdb->get_var( "SELECT COUNT( offer_id ) FROM ec_offer WHERE offer_status = 'active' AND trigger_type = 'automatic'" );
				$code = (int) $wpdb->get_var( "SELECT COUNT( offer_id ) FROM ec_offer WHERE offer_status = 'active' AND trigger_type = 'code'" );
				if ( $auto > 0 ) {
					$facts['promotions'] += $auto;
					$facts['promotion']   = (string) $wpdb->get_var( "SELECT IF( offer_label <> '', offer_label, offer_name ) FROM ec_offer WHERE offer_status = 'active' AND trigger_type = 'automatic' ORDER BY priority ASC, offer_id ASC LIMIT 1" );
				}
				if ( $code > 0 ) {
					$facts['coupons'] += $code;
					$facts['coupon']   = (string) $wpdb->get_var( "SELECT c.code FROM ec_offer_code c INNER JOIN ec_offer o ON o.offer_id = c.offer_id WHERE o.offer_status = 'active' AND o.trigger_type = 'code' AND c.is_active = 1 ORDER BY c.offer_code_id ASC LIMIT 1" );
				}
			}
			$facts['promotion'] = wp_specialchars_decode( trim( wp_strip_all_tags( $facts['promotion'] ) ), ENT_QUOTES );
			$facts['coupon']    = strtoupper( trim( $facts['coupon'] ) );
			/* A seasonal and an inquiry product for the examples. */
			$plain = function_exists( 'wp_easycart_product_draft_sql' ) ? str_replace( '%%', '%', wp_easycart_product_draft_sql( '' ) ) : '';
			$kinds = array(
				'seasonal' => 'catalog_mode',
				'inquiry'  => 'inquiry_mode',
			);
			foreach ( $kinds as $kind => $column ) {
				$row                       = $wpdb->get_row( 'SELECT title, price FROM ec_product WHERE ' . $column . ' = 1 AND activate_in_store = 1' . $plain . ' ORDER BY product_id ASC LIMIT 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a fixed column name and fixed SQL from wp_easycart_product_draft_sql().
				$facts[ $kind . '_title' ] = $row ? wp_specialchars_decode( (string) $row->title, ENT_QUOTES ) : '';
				$facts[ $kind . '_price' ] = $row ? (float) $row->price : 0;
			}
			self::$kept['prices'] = $facts;
			return $facts;
		}

		/** The newest approved review for the example ( title, text, rating, name ), or a stand-in. */
		private static function review_sample() {
			global $wpdb;
			$row = $wpdb->get_row( 'SELECT title, description, rating, reviewer_name FROM ec_review WHERE approved = 1 ORDER BY review_id DESC LIMIT 1' );
			if ( $row && '' !== trim( (string) $row->title . (string) $row->description ) ) {
				return array(
					'title'  => wp_specialchars_decode( wp_unslash( (string) $row->title ), ENT_QUOTES ),
					'text'   => wp_trim_words( wp_strip_all_tags( wp_unslash( (string) $row->description ) ), 18, '…' ),
					'rating' => max( 1, min( 5, (int) $row->rating ) ),
					'name'   => '' !== trim( (string) $row->reviewer_name ) ? wp_specialchars_decode( wp_unslash( (string) $row->reviewer_name ), ENT_QUOTES ) : __( 'Jamie L.', 'wp-easycart' ),
				);
			}
			return array(
				'title'  => __( 'Better than I hoped', 'wp-easycart' ),
				'text'   => __( 'Arrived quickly and the quality is lovely. I’ve ordered a second one as a gift.', 'wp-easycart' ),
				'rating' => 5,
				'name'   => __( 'Jamie L.', 'wp-easycart' ),
			);
		}

		/** A subscription product for the example ( title, price with its period ), or a stand-in. */
		private function subscription_sample() {
			global $wpdb;
			$drafts = function_exists( 'wp_easycart_product_draft_sql' ) ? str_replace( '%%', '%', wp_easycart_product_draft_sql( '' ) ) : '';
			$row    = $wpdb->get_row( 'SELECT title, price, subscription_bill_length, subscription_bill_period FROM ec_product WHERE is_subscription_item = 1 AND activate_in_store = 1' . $drafts . ' ORDER BY product_id ASC LIMIT 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL from wp_easycart_product_draft_sql().
			$every  = function_exists( 'wp_easycart_subscription_period_text' ) ? wp_easycart_subscription_period_text( $row ? (int) $row->subscription_bill_length : 1, $row ? strtoupper( substr( (string) $row->subscription_bill_period, 0, 1 ) ) : 'M' ) : '/mo';
			return array(
				'title' => $row ? wp_specialchars_decode( (string) $row->title, ENT_QUOTES ) : __( 'Coffee Club', 'wp-easycart' ),
				'price' => $this->money( $row ? (float) $row->price : 18 ) . wp_strip_all_tags( (string) $every ),
			);
		}

		/* ---- Summary and Worth a look ---- */

		public function summary() {
			$counts = $this->counts();
			$add    = function_exists( 'wp_easycart_admin_product_new_url' ) ? wp_easycart_admin_product_new_url() : self::list_url();
			if ( 0 === $counts['total'] ) {
				return array(
					'status'   => 'todo',
					'sentence' => __( 'No products yet. Add your first one under Products.', 'wp-easycart' ),
					'lines'    => array(),
					'action'   => array(
						'label' => __( 'Add product', 'wp-easycart' ),
						'url'   => $add,
					),
				);
			}
			self::declaration();
			$lines = array();
			if ( 'square' === get_option( 'ec_option_payment_process_method' ) && get_option( 'ec_option_square_auto_product_sync' ) ) {
				$lines[] = __( 'Items come from Square: add them there and they appear here.', 'wp-easycart' );
			}
			$who = self::who();
			if ( 'catalog' === $who ) {
				/* translators: %s: number of products */
				$sentence = sprintf( _n( 'Catalog only: shoppers browse your %s product and can’t buy it.', 'Catalog only: shoppers browse your %s products and can’t buy them.', $counts['active'], 'wp-easycart' ), number_format_i18n( $counts['active'] ) );
				$status   = 'attention';
			} else {
				/* translators: 1: number of products, 2: number on the store page */
				$sentence = sprintf( _n( '%1$s product, %2$s on the store page.', '%1$s products, %2$s on the store page.', $counts['total'], 'wp-easycart' ), number_format_i18n( $counts['total'] ), number_format_i18n( $counts['active'] ) );
				$status   = $counts['active'] > 0 ? 'ready' : 'attention';
				if ( 'roles' === $who ) {
					/* translators: %s: customer roles, such as Wholesaler and VIP */
					$lines[] = sprintf( __( 'Only %s see the store; everyone else is asked to sign in.', 'wp-easycart' ), $this->join( self::roles_now() ) );
				}
				$facts   = array(
					self::sort_sentence( self::val( 'ec_option_default_store_filter' ) ),
					self::on( 'ec_option_show_stock_quantity' ) ? __( 'shoppers see what’s left in stock', 'wp-easycart' ) : __( 'shoppers don’t see stock levels', 'wp-easycart' ),
					self::on( 'ec_option_customer_review_require_login' ) ? __( 'sign in to review', 'wp-easycart' ) : __( 'can review without signing in', 'wp-easycart' ),
				);
				$lines[] = $this->join( $facts ) . '.';
			}
			return array(
				'status'   => $status,
				'sentence' => $sentence,
				'lines'    => $lines,
				'action'   => array(
					'label' => __( 'Open', 'wp-easycart' ),
					'url'   => $this->url(),
				),
			);
		}

		/** A link that fixes one thing at once ( admin-post with a nonce ), then back on this page. */
		private static function fix_url( $fix ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=wp_easycart_setup_products_fix&fix=' . rawurlencode( $fix ) ), 'wp-easycart-setup-products-fix-' . $fix );
		}

		/** This page with a setting pointed out. */
		private function point_url( $key ) {
			return add_query_arg( 'highlight', rawurlencode( $key ), $this->url() );
		}

		public function worth() {
			$counts = $this->counts();
			$items  = array();
			if ( $counts['total'] > 0 && 0 === $counts['active'] ) {
				$items[] = array(
					'id'        => 'products_none_shown',
					'signature' => (string) $counts['total'],
					'tone'      => 'warn',
					'title'     => __( 'No product is shown in your store', 'wp-easycart' ),
					'text'      => __( 'Every product is switched off, so shoppers see an empty store.', 'wp-easycart' ),
					'fix_label' => __( 'Open Products', 'wp-easycart' ),
					'fix_url'   => self::list_url(),
				);
			}
			if ( ! $this->has_page() ) {
				return $items;
			}
			self::declaration();
			if ( $counts['sold_out'] > 0 && ! self::on( 'ec_option_hide_out_of_stock' ) ) {
				$items[] = array(
					'id'        => 'products_sold_out_listed',
					'signature' => (string) $counts['sold_out'],
					'tone'      => 'info',
					/* translators: %s: number of products */
					'title'     => sprintf( _n( '%s sold-out product is still listed', '%s sold-out products are still listed', $counts['sold_out'], 'wp-easycart' ), number_format_i18n( $counts['sold_out'] ) ),
					'text'      => __( 'Shoppers find them on the store page and can’t buy them. Their own pages still work.', 'wp-easycart' ),
					'fix_label' => __( 'Hide them from lists', 'wp-easycart' ),
					'fix_url'   => self::fix_url( 'sold_out' ),
				);
			}
			$retired = array();
			foreach ( self::RETIRED_SHARE as $key => $name ) {
				if ( self::on( $key ) ) {
					$retired[] = $name;
				}
			}
			if ( $retired ) {
				$items[] = array(
					'id'        => 'products_retired_share',
					'signature' => implode( ',', $retired ),
					'tone'      => 'warn',
					'title'     => __( 'Share links to services that closed are switched on', 'wp-easycart' ),
					/* translators: %s: services, such as Google+ and Digg */
					'text'      => sprintf( __( '%s links on your product pages lead nowhere.', 'wp-easycart' ), $this->join( $retired ) ),
					'fix_label' => __( 'Turn them off', 'wp-easycart' ),
					'fix_url'   => self::fix_url( 'retired_share' ),
				);
			}
			if ( self::on( 'ec_option_show_store_sidebar' ) && self::on( 'ec_option_store_sidebar_include_pricepoints' ) && 0 === self::price_points() ) {
				$items[] = array(
					'id'        => 'products_price_filter_empty',
					'signature' => '0',
					'tone'      => 'warn',
					'title'     => __( 'The price filter has no price ranges', 'wp-easycart' ),
					'text'      => __( 'The sidebar shows a Price heading with nothing under it until you add ranges such as Under 25.', 'wp-easycart' ),
					'fix_label' => __( 'Add price ranges', 'wp-easycart' ),
					'fix_url'   => self::dialog_url( 'prices' ),
				);
			}
			$search = false;
			foreach ( self::SEARCH as $key ) {
				$search = $search || self::on( $key );
			}
			if ( ! $search ) {
				$items[] = array(
					'id'        => 'products_search_nothing',
					'signature' => '0',
					'tone'      => 'bad',
					'title'     => __( 'Search finds nothing', 'wp-easycart' ),
					'text'      => __( 'Every search field is switched off, so a shopper’s search never matches a product.', 'wp-easycart' ),
					'fix_label' => __( 'Choose what search looks at', 'wp-easycart' ),
					'fix_url'   => $this->point_url( 'ec_option_search_title' ),
				);
			}
			return $items;
		}

		/* ---- Building blocks ---- */

		/** A card's heading: icon, title, one line. */
		private function card_head( $id, $icon, $title, $line ) {
			$svg = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $icon ) : '';
			echo '<div class="ecsd2-head"><span class="ecsd2-ic" aria-hidden="true">' . $svg . '</span><div class="ecsd2-head-text"><h2 id="' . esc_attr( $id ) . '_title">' . esc_html( $title ) . '</h2><p>' . esc_html( $line ) . '</p></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		}

		/** The Pro button ( the trial first on Free stores ), or Update when only a newer WP EasyCart PRO is missing. */
		private function pro_button( $lock, $context, $feature ) {
			if ( 'update' === $lock ) {
				return '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Update WP EasyCart PRO', 'wp-easycart' ) . '</a>';
			}
			$onclick = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( $context, $feature ) : '';
			return '<button type="button" class="ecv2-btn ecv2-btn-sm" onclick="' . esc_attr( $onclick ) . '">' . esc_html( $this->pro_button_words() ) . '</button>';
		}

		/** The plan chip beside a locked row. */
		private function pro_chip() {
			return '<span class="ecpr-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span>';
		}

		/**
		 * A labelled switch that writes one setting; a locked one shows the plan and its button instead.
		 *
		 * @param string $key   Option.
		 * @param string $label Words.
		 * @param string $tip   One line under it ( '' none ).
		 * @param array  $pro   context, feature for a Pro row.
		 * @param array  $flip  Two lines, the first while on, the second while off: what the switch does now, changed with it ( in place
		 *                      of $tip; a locked row says what the first one would give ).
		 */
		private function switch_row( $key, $label, $tip = '', $pro = array(), $flip = array() ) {
			$lock = $this->lock_of( $key );
			$on   = self::on( $key );
			$id   = 'pr_sw_' . $key;
			$flip = 2 === count( $flip ) ? array_values( $flip ) : array();
			if ( $flip && '' !== $lock ) {
				$tip  = $flip[0];
				$flip = array();
			} elseif ( $flip ) {
				$tip = $on ? $flip[0] : $flip[1];
			}
			echo '<div class="ecpr-sw' . ( '' !== $lock ? ' is-locked' : '' ) . '" data-pr-key="' . esc_attr( $key ) . '">';
			if ( '' === $lock ) {
				echo '<label class="ecst-toggle' . ( $on ? ' is-on' : '' ) . '"><input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" data-pr-switch="' . esc_attr( $key ) . '"' . ( '' !== $tip ? ' aria-describedby="' . esc_attr( $id . '_tip' ) . '"' : '' ) . checked( $on, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
				echo '<span class="ecpr-sw-text"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			} else {
				echo '<span class="ecst-toggle is-disabled" aria-hidden="true"></span><span class="ecpr-sw-text"><b>' . esc_html( $label ) . ' ' . $this->pro_chip() . '</b>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pro_chip() escapes.
			}
			if ( '' !== $tip ) {
				$flips = $flip ? ' data-pr-tip-on="' . esc_attr( $flip[0] ) . '" data-pr-tip-off="' . esc_attr( $flip[1] ) . '"' : '';
				echo '<span class="ecpr-tip" id="' . esc_attr( $id . '_tip' ) . '"' . $flips . '>' . esc_html( $tip ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $flips is escaped where it is built.
			}
			echo '</span>';
			if ( '' !== $lock ) {
				$pro = wp_parse_args(
					$pro,
					array(
						'context' => 'products',
						'feature' => '',
					)
				);
				echo '<span class="ecpr-sw-act">' . $this->pro_button( $lock, $pro['context'], $pro['feature'] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pro_button() escapes.
			}
			echo '</div>';
		}

		/**
		 * A chip that shows or hides one thing ( aria-pressed ).
		 *
		 * @param string $key   Option.
		 * @param string $label Words.
		 * @param string $note  A small warning in the chip ( '' none ).
		 * @param string $sub   A small plain note in the chip, such as where it doesn't apply ( '' none ).
		 */
		private function chip( $key, $label, $note = '', $sub = '' ) {
			$on = self::on( $key );
			echo '<button type="button" class="ecpr-chip' . ( $on ? ' is-on' : '' ) . ( '' !== $note ? ' is-warn' : '' ) . '" id="pr_chip_' . esc_attr( $key ) . '" data-pr-chip="' . esc_attr( $key ) . '" data-pr-key="' . esc_attr( $key ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '"><span class="ecpr-chip-mark" aria-hidden="true"></span>' . esc_html( $label ) . ( '' !== $note ? ' <em>' . esc_html( $note ) . '</em>' : '' ) . ( '' !== $sub ? ' <small class="ecpr-chip-sub">' . esc_html( $sub ) . '</small>' : '' ) . '</button>';
		}

		/**
		 * Whether the store's product page leaves out Zoom on hover for this visitor: the template's own test ( an iPhone or iPad
		 * by its user agent, ec_product_details_page.php ). The example also never magnifies for a finger ( setup-products-v2.js ).
		 */
		private static function zoom_skipped_here() {
			$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			return false !== strpos( $agent, 'iPad' ) || false !== strpos( $agent, 'iPhone' );
		}

		/** The small Example tag on a made-up name or product in an example ( the store has none of its own to show ). */
		private static function example_tag() {
			return ' <em class="ecpr-example-tag">' . esc_html__( 'Example', 'wp-easycart' ) . '</em>';
		}

		/**
		 * Whether a switch acts on anything in this store, under it ( 6.0.7, Matt's review: "say when it doesn't apply and why" ).
		 *
		 * @param string $key  The switch's option ( its note has the id pr_applies_<key> ).
		 * @param string $text What it applies to, or why it changes nothing yet.
		 * @param bool   $none Nothing to apply to.
		 * @param string $url  A link to those products ( '' none ).
		 * @param string $link The link's words.
		 */
		private function applies( $key, $text, $none, $url = '', $link = '' ) {
			echo '<p class="ecpr-applies' . ( $none ? ' is-none' : '' ) . '" id="pr_applies_' . esc_attr( $key ) . '"><span class="ecpr-applies-ic" aria-hidden="true"></span><span>' . esc_html( $text ) . ( '' !== $url ? ' <a class="ecsd2-link" href="' . esc_url( $url ) . '">' . esc_html( $link ) . '</a>' : '' ) . '</span></p>';
		}

		/**
		 * A row of choice buttons for one setting ( Store details' look ).
		 *
		 * @param string $key     Option ( '' for a do of its own ).
		 * @param array  $options value => words.
		 * @param string $current The value now.
		 * @param string $label   The group's name.
		 * @param string $do      set, or another do.
		 */
		private function seg( $key, $options, $current, $label, $do = 'set' ) {
			$name = '' !== $key ? $key : $do;
			echo '<div class="ecsd2-seg" role="group" aria-label="' . esc_attr( $label ) . '">';
			$i = 0;
			foreach ( $options as $value => $text ) {
				$on = (string) $value === (string) $current;
				++$i;
				echo '<button type="button" class="ecsd2-seg-btn' . ( $on ? ' is-on' : '' ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '" data-pr-do="' . esc_attr( $do ) . '" data-pr-set="' . esc_attr( $key ) . '" data-pr-value="' . esc_attr( (string) $value ) . '" id="pr_' . esc_attr( $name . '_' . $i ) . '">' . esc_html( $text ) . '</button>';
			}
			echo '</div>';
		}

		/**
		 * A searchable picker of store rows ( categories, manufacturers, option sets ): the chosen ones as chips, a search box that
		 * asks the store as you type ( lists can hold thousands ).
		 *
		 * @param string $key         Option.
		 * @param string $label       The picker's name.
		 * @param string $placeholder Search box words.
		 * @param string $empty       What an empty list means.
		 * @param bool   $multi       Several ( true ) or one.
		 */
		private function picker( $key, $label, $placeholder, $empty, $multi = true ) {
			$kind   = self::PICKERS[ $key ];
			$id     = 'pr_pk_' . substr( md5( $key ), 0, 6 );
			$picked = self::picked( $key );
			echo '<div class="ecpr-picker" data-pr-key="' . esc_attr( $key ) . '" data-pr-picker="' . esc_attr( $kind ) . '" data-pr-multi="' . ( $multi ? '1' : '0' ) . '" data-pr-ids="' . esc_attr( implode( ',', wp_list_pluck( $picked, 'value' ) ) ) . '">';
			echo '<span class="ecsd2-label" id="' . esc_attr( $id ) . '_label">' . esc_html( $label ) . '</span>';
			if ( $picked ) {
				echo '<ul class="ecpr-picked" aria-labelledby="' . esc_attr( $id ) . '_label">';
				foreach ( $picked as $row ) {
					/* translators: %s: a category, manufacturer or option set */
					$remove = sprintf( __( 'Remove %s', 'wp-easycart' ), $row['label'] );
					echo '<li><span>' . esc_html( $row['label'] ) . ( '' !== (string) $row['hint'] ? ' <em>' . esc_html( $row['hint'] ) . '</em>' : '' ) . '</span><button type="button" class="ecpr-unpick" id="' . esc_attr( $id . '_x' . $row['value'] ) . '" data-pr-unpick="' . esc_attr( $row['value'] ) . '" aria-label="' . esc_attr( $remove ) . '"><span aria-hidden="true">×</span></button></li>';
				}
				echo '</ul>';
			} else {
				echo '<p class="ecpr-picked-none">' . esc_html( $empty ) . '</p>';
			}
			echo '<div class="ecpr-find"><input type="text" class="ecsd2-input ecpr-find-q" id="' . esc_attr( $id ) . '_q" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="' . esc_attr( $id ) . '_list" aria-labelledby="' . esc_attr( $id ) . '_label" placeholder="' . esc_attr( $placeholder ) . '" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other" /><ul class="ecpr-find-list" id="' . esc_attr( $id ) . '_list" role="listbox" aria-labelledby="' . esc_attr( $id ) . '_label" hidden></ul></div>';
			echo '</div>';
		}

		/* ---- The page ---- */

		public function render_page() {
			self::declaration();
			echo '<div class="ecsd2 ecpr">';
			$this->print_who();
			$this->print_product_page();
			$this->print_details();
			$this->print_store_page();
			echo '<div class="ecsd2-grid">';
			$this->print_prices();
			$this->print_stock();
			echo '</div><div class="ecsd2-grid">';
			$this->print_after();
			$this->print_reviews();
			echo '</div>';
			$this->print_search();
			$this->print_inquiry();
			$this->print_confirm();
			echo '</div>';
		}

		/**
		 * 1 Who can shop: one question in place of catalog mode, its texts and the store's roles. 6.0.7 ( Matt's review ): a choice
		 * says what it does and is confirmed in a dialog before anything is saved; Members only picks its roles there ( a search
		 * over every role, the most used first ) and shows them inside its own box.
		 */
		private function print_who() {
			$who     = self::who();
			$roles   = self::roles_now();
			$sample  = self::sample();
			$first   = $sample['first'];
			$price   = $this->money( $first['price'] );
			$button  = (string) self::val( 'ec_option_vacation_mode_button_text' );
			$banner  = (string) self::val( 'ec_option_vacation_mode_banner_text' );
			$choices = array(
				'all'     => array( __( 'Everyone can buy', 'wp-easycart' ), __( 'The usual store: browse, add to cart, check out.', 'wp-easycart' ) ),
				'catalog' => array( __( 'Catalog only', 'wp-easycart' ), __( 'Show products and prices, no buying. Useful while you’re closed.', 'wp-easycart' ) ),
				'roles'   => array( __( 'Members only', 'wp-easycart' ), __( 'Shoppers sign in, and only the customer roles you pick see the store.', 'wp-easycart' ) ),
			);
			$limit   = ( class_exists( 'wp_easycart_admin_page_access' ) && method_exists( 'wp_easycart_admin_page_access', 'screen_url' ) ) ? wp_easycart_admin_page_access::screen_url() : '';
			?>
			<section class="ecsd2-card" id="pr_who" aria-labelledby="pr_who_title" data-pr-key="ec_option_display_as_catalog" data-pr-who-now="<?php echo esc_attr( $who ); ?>">
				<?php $this->card_head( 'pr_who', 'users', __( 'Who can shop', 'wp-easycart' ), __( 'Everything else on this page follows from this. Nothing changes until you confirm.', 'wp-easycart' ) ); ?>
				<div class="ecpr-tiles ecpr-who-tiles" role="radiogroup" aria-labelledby="pr_who_title">
					<?php foreach ( $choices as $value => $words ) : ?>
						<?php
						$is   = $value === $who;
						$show = ( 'roles' === $value && 'roles' === $who ) || ( 'catalog' === $value && 'catalog' === $who && $roles );
						?>
						<div class="ecpr-tile-box<?php echo $is ? ' is-on' : ''; ?>" id="pr_who_<?php echo esc_attr( $value ); ?>_box"<?php echo 'roles' === $value ? ' data-ecsu-key="ec_option_restrict_store"' : ''; ?>>
							<button type="button" role="radio" class="ecpr-tile<?php echo $is ? ' is-on' : ''; ?>" id="pr_who_<?php echo esc_attr( $value ); ?>" aria-checked="<?php echo $is ? 'true' : 'false'; ?>" tabindex="<?php echo $is ? '0' : '-1'; ?>" data-pr-who="<?php echo esc_attr( $value ); ?>">
								<span class="ecsd2-radio" aria-hidden="true"></span>
								<span class="ecpr-tile-body"><b><?php echo esc_html( $words[0] ); ?></b><span><?php echo esc_html( $words[1] ); ?></span>
									<span class="ecpr-who-demo" aria-hidden="true">
										<?php if ( 'all' === $value ) : ?>
											<i><?php echo esc_html( $first['title'] . ' · ' . $price ); ?></i><span class="ecpr-demo-btn"><?php esc_html_e( 'Add to cart', 'wp-easycart' ); ?></span>
										<?php elseif ( 'catalog' === $value ) : ?>
											<i><?php echo esc_html( $first['title'] . ' · ' . $price ); ?></i><span class="ecpr-demo-btn is-off"><?php echo esc_html( '' !== $button ? $button : __( 'No button', 'wp-easycart' ) ); ?></span>
										<?php else : ?>
											<i><?php esc_html_e( 'Sign in to see the store', 'wp-easycart' ); ?></i><span class="ecpr-demo-btn"><?php esc_html_e( 'Sign in', 'wp-easycart' ); ?></span>
										<?php endif; ?>
									</span>
								</span>
								<?php if ( $is ) : ?><em class="ecsd2-preset-on"><?php esc_html_e( 'Selected', 'wp-easycart' ); ?></em><?php endif; ?>
							</button>
							<?php if ( $show ) : ?>
								<?php $this->print_who_roles( $who, $roles ); ?>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
				<div class="ecpr-who-panel" id="pr_who_all_panel"<?php echo 'all' === $who ? '' : ' hidden'; ?>>
					<p class="ecpr-note"><?php esc_html_e( 'Nothing more to fill in.', 'wp-easycart' ); ?>
						<?php if ( '' !== $limit ) : ?><?php esc_html_e( 'Want only some pages for members?', 'wp-easycart' ); ?> <a class="ecsd2-link" href="<?php echo esc_url( $limit ); ?>"><?php esc_html_e( 'Limit single pages instead', 'wp-easycart' ); ?></a><?php endif; ?>
					</p>
				</div>
				<div class="ecpr-who-panel" id="pr_who_catalog_panel"<?php echo 'catalog' === $who ? '' : ' hidden'; ?>>
					<div class="ecsd2-two">
						<label class="ecsd2-field" data-pr-key="ec_option_vacation_mode_button_text"><span class="ecsd2-label"><?php esc_html_e( 'Where Add to cart was', 'wp-easycart' ); ?> <em class="ecsd2-opt"><?php esc_html_e( 'Optional', 'wp-easycart' ); ?></em></span><input type="text" class="ecsd2-input" id="pr_vac_button" data-pr-text="ec_option_vacation_mode_button_text" value="<?php echo esc_attr( $button ); ?>" placeholder="<?php esc_attr_e( 'Back on 1 June', 'wp-easycart' ); ?>" /><span class="ecsd2-help"><?php esc_html_e( 'Shown in the button’s place. Empty shows nothing there.', 'wp-easycart' ); ?></span></label>
						<label class="ecsd2-field" data-pr-key="ec_option_vacation_mode_banner_text"><span class="ecsd2-label"><?php esc_html_e( 'Banner above products and the cart', 'wp-easycart' ); ?> <em class="ecsd2-opt"><?php esc_html_e( 'Optional', 'wp-easycart' ); ?></em></span><input type="text" class="ecsd2-input" id="pr_vac_banner" data-pr-text="ec_option_vacation_mode_banner_text" value="<?php echo esc_attr( $banner ); ?>" placeholder="<?php esc_attr_e( 'We’re away until 1 June. Orders reopen then.', 'wp-easycart' ); ?>" /><span class="ecsd2-help"><?php esc_html_e( 'Each one saves when you leave the box.', 'wp-easycart' ); ?></span></label>
					</div>
					<p class="ecpr-note is-warn"><?php esc_html_e( 'The cart and checkout are gone while this is on, so no order can come in.', 'wp-easycart' ); ?></p>
				</div>
				<?php $this->print_who_dialog( $who, $roles ); ?>
			</section>
			<?php
		}

		/**
		 * The roles inside the Members only box ( or Catalog only's, when only some roles see the catalog ): the first few as
		 * chips, how many more, and Change roles ( the same dialog ).
		 *
		 * @param string   $who   all | catalog | roles.
		 * @param string[] $roles The roles saved.
		 */
		private function print_who_roles( $who, $roles ) {
			$labels = array();
			foreach ( self::role_rows() as $row ) {
				$labels[ $row['role'] ] = $row;
			}
			$shown = array_slice( $roles, 0, 6 );
			$more  = count( $roles ) - count( $shown );
			?>
			<div class="ecpr-tile-roles" id="pr_roles_box" data-pr-key="ec_option_restrict_store">
				<span class="ecpr-tile-roles-label" id="pr_roles_label"><?php echo 'catalog' === $who ? esc_html__( 'Only these roles see it', 'wp-easycart' ) : esc_html__( 'Who can shop', 'wp-easycart' ); ?></span>
				<ul class="ecpr-role-chips" aria-labelledby="pr_roles_label">
					<?php foreach ( $shown as $role ) : ?>
						<?php
						$row = isset( $labels[ $role ] ) ? $labels[ $role ] : array(
							'label' => $role,
							'count' => 0,
						);
						?>
						<?php /* translators: %s: number of customers */ ?>
						<li><?php echo esc_html( $row['label'] ); ?> <em><?php echo esc_html( sprintf( _n( '%s customer', '%s customers', $row['count'], 'wp-easycart' ), number_format_i18n( $row['count'] ) ) ); ?></em></li>
					<?php endforeach; ?>
					<?php if ( $more > 0 ) : ?>
						<?php /* translators: %s: number of roles */ ?>
						<li class="is-more"><?php echo esc_html( sprintf( _n( '+%s more', '+%s more', $more, 'wp-easycart' ), number_format_i18n( $more ) ) ); ?></li>
					<?php endif; ?>
				</ul>
				<button type="button" class="ecv2-btn ecv2-btn-sm" id="pr_roles_change" data-pr-roles-change="<?php echo esc_attr( $who ); ?>"><?php esc_html_e( 'Change roles', 'wp-easycart' ); ?></button>
			</div>
			<?php
		}

		/**
		 * The dialog a Who can shop choice opens: what it means for shoppers, and for Members only the roles to pick. Saved only
		 * from its button ( Members only needs a role first ).
		 *
		 * @param string   $who   all | catalog | roles.
		 * @param string[] $roles The roles saved.
		 */
		private function print_who_dialog( $who, $roles ) {
			$rows    = self::role_rows();
			$named   = array();
			$by_role = array();
			foreach ( $rows as $row ) {
				$by_role[ $row['role'] ] = $row['label'];
			}
			foreach ( $roles as $role ) {
				$named[] = isset( $by_role[ $role ] ) ? $by_role[ $role ] : $role;
			}
			$catalog    = 'catalog' === $who;
			$roles_text = $this->join( array_slice( $named, 0, 4 ) ) . ( count( $named ) > 4 ? ' …' : '' );
			$show       = 8;
			?>
			<dialog class="ecsu-dialog ecpr-who-dialog" id="pr_who_dialog" aria-labelledby="pr_who_dialog_title" data-roles-show="<?php echo esc_attr( (string) $show ); ?>" data-who="<?php echo esc_attr( $who ); ?>">
				<div class="ecsu-dialog-head"><h2 id="pr_who_dialog_title"></h2><button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>"><span aria-hidden="true">×</span></button></div>
				<div class="ecsu-dialog-body">
					<div class="ecpr-who-say" id="pr_who_say_all" data-pr-who-say="all" data-title="<?php esc_attr_e( 'Open the store to everyone?', 'wp-easycart' ); ?>" data-ok="<?php esc_attr_e( 'Open the store', 'wp-easycart' ); ?>" hidden>
						<p class="ecsu-dialog-intro"><?php esc_html_e( 'Anyone can browse, add to cart and check out.', 'wp-easycart' ); ?></p>
						<ul class="ecpr-who-list">
							<li class="is-yes"><?php esc_html_e( 'Products, prices and Add to cart show to every visitor, signed in or not.', 'wp-easycart' ); ?></li>
							<?php if ( $catalog ) : ?><li class="is-yes"><?php esc_html_e( 'The cart and checkout come back, so orders can come in again.', 'wp-easycart' ); ?></li><?php endif; ?>
							<?php /* translators: %s: customer roles */ ?>
							<?php if ( $roles ) : ?><li class="is-warn"><?php echo esc_html( sprintf( __( 'The roles you picked are cleared: %s.', 'wp-easycart' ), $roles_text ) ); ?></li><?php endif; ?>
						</ul>
					</div>
					<div class="ecpr-who-say" id="pr_who_say_catalog" data-pr-who-say="catalog" data-title="<?php esc_attr_e( 'Switch to Catalog only?', 'wp-easycart' ); ?>" data-ok="<?php esc_attr_e( 'Switch to Catalog only', 'wp-easycart' ); ?>" hidden>
						<p class="ecsu-dialog-intro"><?php esc_html_e( 'Shoppers can look, but no one can buy.', 'wp-easycart' ); ?></p>
						<ul class="ecpr-who-list">
							<li class="is-no"><?php esc_html_e( 'No purchases can happen: Add to cart, the cart and checkout are gone, so no order can come in.', 'wp-easycart' ); ?></li>
							<li class="is-yes"><?php esc_html_e( 'Products and prices still show. You can put a note where Add to cart was, and a banner.', 'wp-easycart' ); ?></li>
							<?php /* translators: %s: customer roles */ ?>
							<?php if ( $roles ) : ?><li><?php echo esc_html( sprintf( __( 'Only the roles you picked still see the store: %s.', 'wp-easycart' ), $roles_text ) ); ?></li><?php endif; ?>
						</ul>
					</div>
					<div class="ecpr-who-say" id="pr_who_say_roles" data-pr-who-say="roles" data-title="<?php esc_attr_e( 'Make the store members only?', 'wp-easycart' ); ?>" data-ok="<?php esc_attr_e( 'Make it members only', 'wp-easycart' ); ?>" data-title-change="<?php echo $catalog ? esc_attr__( 'Who sees the catalog', 'wp-easycart' ) : esc_attr__( 'Who can shop', 'wp-easycart' ); ?>" data-ok-change="<?php esc_attr_e( 'Save roles', 'wp-easycart' ); ?>" hidden>
						<p class="ecsu-dialog-intro" data-pr-who-new><?php esc_html_e( 'Shoppers must sign in, and their account must have one of the customer roles you pick below.', 'wp-easycart' ); ?></p>
						<ul class="ecpr-who-list" data-pr-who-new>
							<li class="is-no"><?php esc_html_e( 'Visitors who aren’t signed in, and customers without one of these roles, see a sign-in message instead of products.', 'wp-easycart' ); ?></li>
							<?php if ( $catalog ) : ?><li class="is-yes"><?php esc_html_e( 'Catalog only ends: members can buy.', 'wp-easycart' ); ?></li><?php endif; ?>
						</ul>
						<p class="ecsu-dialog-intro" data-pr-who-change hidden><?php echo $catalog ? esc_html__( 'Only these customer roles see the catalog. Pick none to show it to everyone.', 'wp-easycart' ) : esc_html__( 'Shoppers must sign in with one of these customer roles. Pick at least one.', 'wp-easycart' ); ?></p>
						<?php if ( $rows ) : ?>
							<div class="ecpr-rolepick" id="pr_rolepick">
								<span class="ecsd2-label" id="pr_rolepick_label"><?php esc_html_e( 'Customer roles', 'wp-easycart' ); ?></span>
								<ul class="ecpr-picked" id="pr_rolepick_chips" aria-labelledby="pr_rolepick_label" aria-live="polite"></ul>
								<p class="ecpr-picked-none" id="pr_rolepick_none"><?php esc_html_e( 'Pick at least one role.', 'wp-easycart' ); ?></p>
								<?php /* translators: %s: number of roles */ ?>
								<input type="search" class="ecsd2-input ecpr-role-q" id="pr_rolepick_q" aria-controls="pr_rolepick_list" aria-label="<?php esc_attr_e( 'Search customer roles', 'wp-easycart' ); ?>" placeholder="<?php echo esc_attr( sprintf( _n( 'Search your %s role', 'Search your %s roles', count( $rows ), 'wp-easycart' ), number_format_i18n( count( $rows ) ) ) ); ?>" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other"<?php echo count( $rows ) <= $show ? ' hidden' : ''; ?> />
								<fieldset class="ecpr-role-list" id="pr_rolepick_list">
									<legend class="screen-reader-text"><?php esc_html_e( 'Customer roles', 'wp-easycart' ); ?></legend>
									<?php foreach ( $rows as $i => $row ) : ?>
										<?php $on = in_array( $row['role'], $roles, true ); ?>
										<?php /* translators: %s: number of customers */ ?>
										<label class="ecpr-role-opt" data-words="<?php echo esc_attr( strtolower( $row['label'] . ' ' . $row['role'] ) ); ?>" data-order="<?php echo esc_attr( (string) $i ); ?>"><input type="checkbox" value="<?php echo esc_attr( $row['role'] ); ?>" data-label="<?php echo esc_attr( $row['label'] ); ?>"<?php checked( $on ); ?> /><b><?php echo esc_html( $row['label'] ); ?></b><small><?php echo esc_html( sprintf( _n( '%s customer', '%s customers', $row['count'], 'wp-easycart' ), number_format_i18n( $row['count'] ) ) ); ?></small></label>
									<?php endforeach; ?>
								</fieldset>
								<?php /* translators: 1: roles shown, 2: all roles */ ?>
								<p class="ecpr-note" id="pr_rolepick_more" data-more="<?php echo esc_attr( sprintf( __( 'Showing the %1$s most used of %2$s roles. Type to find the others.', 'wp-easycart' ), number_format_i18n( $show ), number_format_i18n( count( $rows ) ) ) ); ?>" data-none="<?php esc_attr_e( 'No role matches that.', 'wp-easycart' ); ?>" hidden></p>
								<p class="ecpr-note"><a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-users&subpage=user-roles' ) ); ?>"><?php esc_html_e( 'Manage customer roles', 'wp-easycart' ); ?></a></p>
							</div>
						<?php else : ?>
							<p class="ecpr-note is-warn" id="pr_rolepick_empty"><?php esc_html_e( 'Your store has no customer roles to pick yet, so the store can’t be members only.', 'wp-easycart' ); ?> <a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-users&subpage=user-roles' ) ); ?>"><?php esc_html_e( 'Add a role', 'wp-easycart' ); ?></a></p>
						<?php endif; ?>
					</div>
					<div class="ecsu-dialog-foot"><button type="button" class="ecv2-btn" id="pr_who_cancel" data-ecsu-dialog-close><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button><button type="button" class="ecv2-btn ecv2-btn-primary" id="pr_who_ok"><?php esc_html_e( 'Confirm', 'wp-easycart' ); ?></button></div>
				</div>
			</dialog>
			<?php
		}

		/** 2 The product page: a page that follows each part shown, the parts as chips, share links, product safety, the stand-in picture. */
		private function print_product_page() {
			$sample     = self::sample();
			$p          = $sample['first'];
			$catalog    = self::on( 'ec_option_display_as_catalog' );
			$button     = (string) self::val( 'ec_option_vacation_mode_button_text' );
			$reduced    = $p['list'] > $p['price'];
			$retired_on = array();
			foreach ( self::RETIRED_SHARE as $key => $name ) {
				if ( self::on( $key ) ) {
					$retired_on[ $key ] = $name;
				}
			}
			$placeholder = (string) self::val( 'ec_option_product_image_default' );
			$picture     = '' !== $p['picture'] ? $p['picture'] : $placeholder;
			$safety      = (string) self::val( 'ec_option_product_safety' );
			$shows       = class_exists( 'wp_easycart_product_safety' ) ? wp_easycart_product_safety::applies() : false;
			$parts       = array(
				'ec_option_show_breadcrumbs'    => __( 'Breadcrumbs', 'wp-easycart' ),
				'ec_option_show_model_number'   => __( 'Model number', 'wp-easycart' ),
				'ec_option_show_categories'     => __( 'Categories', 'wp-easycart' ),
				'ec_option_show_manufacturer'   => __( 'Manufacturer', 'wp-easycart' ),
				'ec_option_show_magnification'  => __( 'Zoom on hover', 'wp-easycart' ),
				'ec_option_show_large_popup'    => __( 'Opens large', 'wp-easycart' ),
			);
			?>
			<section class="ecsd2-card" id="pr_page" aria-labelledby="pr_page_title">
				<?php $this->card_head( 'pr_page', 'file-text', __( 'Product page', 'wp-easycart' ), __( 'Click a part to show or hide it. The page beside changes as you go.', 'wp-easycart' ) ); ?>
				<div class="ecpr-split">
					<figure class="ecpr-pp" aria-labelledby="pr_pp_cap">
						<figcaption class="screen-reader-text" id="pr_pp_cap"><?php esc_html_e( 'How a product page looks with these settings', 'wp-easycart' ); ?></figcaption>
						<div class="ecpr-pp-crumbs" data-pr-part="ec_option_show_breadcrumbs"<?php echo self::on( 'ec_option_show_breadcrumbs' ) ? '' : ' hidden'; ?>><?php echo esc_html( implode( ' › ', array_filter( array( __( 'Store', 'wp-easycart' ), isset( $p['cats'][0] ) ? $p['cats'][0] : '', $p['title'] ) ) ) ); ?></div>
						<div class="ecpr-pp-body">
							<?php if ( '' === $picture ) : ?>
								<div class="ecpr-pp-pic is-empty"></div>
							<?php else : ?>
								<?php
								// 6.0.7 ( Matt's review ): the photo at its own shape and at a size that stays sharp; Zoom on hover and
								// Opens large work here as they do on the store ( a magnified view over the details, the photo in a
								// large view ), each only while its part is on. As on the store, no zoom on a phone or tablet
								// ( Matt: match the real store ).
								$zoom  = self::on( 'ec_option_show_magnification' );
								$large = self::on( 'ec_option_show_large_popup' );
								$big   = '' !== $p['large'] ? $p['large'] : $picture;
								$full  = '' !== $p['full'] ? $p['full'] : $big;
								$touch = self::zoom_skipped_here();
								?>
								<button type="button" class="ecpr-pp-pic<?php echo $zoom ? ' can-zoom' : ''; ?><?php echo $large ? ' can-open' : ''; ?>" id="pr_pp_pic" data-zoom-src="<?php echo esc_url( $big ); ?>" data-full-src="<?php echo esc_url( $full ); ?>"<?php echo $touch ? ' data-no-zoom="1"' : ''; ?> aria-label="<?php esc_attr_e( 'Open the photo large', 'wp-easycart' ); ?>"<?php echo $large ? '' : ' tabindex="-1" aria-disabled="true"'; ?>>
									<img src="<?php echo esc_url( $big ); ?>" alt="" decoding="async" />
									<span class="ecpr-pp-tags" aria-hidden="true">
										<span data-pr-part="ec_option_show_magnification"<?php echo $zoom ? '' : ' hidden'; ?>><?php echo $touch ? esc_html__( 'No zoom on phones and tablets', 'wp-easycart' ) : esc_html__( 'Point to zoom', 'wp-easycart' ); ?></span>
										<span data-pr-part="ec_option_show_large_popup"<?php echo $large ? '' : ' hidden'; ?>><?php esc_html_e( 'Click to open large', 'wp-easycart' ); ?></span>
									</span>
								</button>
								<span class="ecpr-pp-mag" id="pr_pp_mag" aria-hidden="true" hidden></span>
							<?php endif; ?>
							<div class="ecpr-pp-info">
								<b class="ecpr-pp-title"><?php echo esc_html( $p['title'] ); ?></b>
								<?php /* translators: %s: model number ( SKU ) */ ?>
								<span class="ecpr-pp-model" data-pr-part="ec_option_show_model_number"<?php echo self::on( 'ec_option_show_model_number' ) ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( __( 'Model %s', 'wp-easycart' ), $p['model'] ) ); ?></span>
								<span class="ecpr-pp-price"><b><?php echo esc_html( $this->money( $p['price'] ) ); ?></b><?php echo $reduced ? ' <s>' . esc_html( $this->money( $p['list'] ) ) . '</s>' : ''; ?></span>
								<?php if ( $reduced ) : ?>
									<?php /* translators: %s: a price */ ?>
									<span class="ecpr-pp-small" data-pr-part="ec_option_show_prior_price"<?php echo self::on( 'ec_option_show_prior_price' ) ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( __( 'Lowest price in the last 30 days: %s', 'wp-easycart' ), $this->money( $p['price'] ) ) ); ?></span>
								<?php endif; ?>
								<?php /* translators: %s: number in stock */ ?>
								<span class="ecpr-pp-stock" data-pr-part="ec_option_show_stock_quantity"<?php echo self::on( 'ec_option_show_stock_quantity' ) ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( __( 'Only %s left', 'wp-easycart' ), number_format_i18n( max( 1, $p['stock'] ) ) ) ); ?></span>
								<?php if ( $catalog ) : ?>
									<span class="ecpr-pp-closed"><?php echo esc_html( '' !== $button ? $button : __( 'No Add to cart button in catalog mode', 'wp-easycart' ) ); ?></span>
								<?php else : ?>
									<span class="ecpr-pp-buy"><span class="ecpr-qty" aria-hidden="true"><i>−</i><b>1</b><i>+</i></span><span class="ecpr-pp-btn"><?php esc_html_e( 'Add to cart', 'wp-easycart' ); ?></span></span>
								<?php endif; ?>
								<?php /* translators: %s: category names */ ?>
								<span class="ecpr-pp-small" data-pr-part="ec_option_show_categories"<?php echo ( self::on( 'ec_option_show_categories' ) && $p['cats'] ) ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( __( 'Categories: %s', 'wp-easycart' ), implode( ', ', $p['cats'] ) ) ); ?></span>
								<?php /* translators: %s: manufacturer */ ?>
								<span class="ecpr-pp-small" data-pr-part="ec_option_show_manufacturer"<?php echo ( self::on( 'ec_option_show_manufacturer' ) && '' !== $p['make'] ) ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( __( 'By %s', 'wp-easycart' ), $p['make'] ) ); ?></span>
								<span class="ecpr-pp-share">
									<?php foreach ( self::SHARE as $key => $name ) : ?>
										<span data-pr-part="<?php echo esc_attr( $key ); ?>"<?php echo self::on( $key ) ? '' : ' hidden'; ?>><?php echo esc_html( '' !== $name ? $name : self::email_word() ); ?></span>
									<?php endforeach; ?>
								</span>
							</div>
						</div>
						<div class="ecpr-pp-tabs" aria-hidden="true"><span class="is-on"><?php esc_html_e( 'Description', 'wp-easycart' ); ?></span><?php if ( $shows ) : ?><span class="ecpr-pp-tab"><?php esc_html_e( 'Product safety', 'wp-easycart' ); ?></span><?php endif; ?></div>
					</figure>
					<?php if ( '' !== $picture ) : ?>
						<dialog class="ecsu-dialog ecpr-pp-large" id="pr_pp_large" aria-labelledby="pr_pp_large_title">
							<div class="ecsu-dialog-head"><h2 id="pr_pp_large_title"><?php echo esc_html( $p['title'] ); ?></h2><button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>"><span aria-hidden="true">×</span></button></div>
							<div class="ecpr-pp-large-stage"><img alt="" decoding="async" /></div>
						</dialog>
					<?php endif; ?>
					<div class="ecpr-controls">
						<div class="ecpr-group">
							<span class="ecsd2-label" id="pr_parts_label"><?php esc_html_e( 'What the page shows', 'wp-easycart' ); ?></span>
							<div class="ecpr-chips" role="group" aria-labelledby="pr_parts_label">
								<?php foreach ( $parts as $key => $label ) : ?>
									<?php $this->chip( $key, $label, '', 'ec_option_show_magnification' === $key ? __( 'off on phones and tablets', 'wp-easycart' ) : '' ); ?>
								<?php endforeach; ?>
							</div>
						</div>
						<div class="ecpr-group">
							<span class="ecsd2-label" id="pr_share_label" data-ecsu-key="<?php echo esc_attr( implode( ' ', array_keys( self::RETIRED_SHARE ) ) ); ?>"><?php esc_html_e( 'Share links', 'wp-easycart' ); ?></span>
							<div class="ecpr-chips" role="group" aria-labelledby="pr_share_label">
								<?php foreach ( self::SHARE as $key => $name ) : ?>
									<?php $this->chip( $key, '' !== $name ? $name : self::email_word() ); ?>
								<?php endforeach; ?>
								<?php foreach ( $retired_on as $key => $name ) : ?>
									<?php $this->chip( $key, $name, __( 'closed', 'wp-easycart' ) ); ?>
								<?php endforeach; ?>
							</div>
							<?php if ( $retired_on ) : ?>
								<?php /* translators: %s: services, such as Google+ and Digg */ ?>
								<p class="ecpr-note is-warn"><?php echo esc_html( sprintf( __( '%s closed, so their links lead nowhere.', 'wp-easycart' ), $this->join( array_values( $retired_on ) ) ) ); ?> <button type="button" class="ecsu-link" id="pr_retired_off" data-pr-do="retired_share" data-pr-set="" data-pr-value=""><?php esc_html_e( 'Turn them off', 'wp-easycart' ); ?></button></p>
							<?php endif; ?>
						</div>
						<div class="ecpr-group" data-pr-key="ec_option_product_safety">
							<span class="ecsd2-label"><?php esc_html_e( 'Product safety details ( EU )', 'wp-easycart' ); ?></span>
							<?php
							$this->seg(
								'ec_option_product_safety',
								array(
									''     => __( 'Automatic', 'wp-easycart' ),
									'show' => __( 'Always', 'wp-easycart' ),
									'hide' => __( 'Never', 'wp-easycart' ),
								),
								$safety,
								__( 'Product safety details ( EU )', 'wp-easycart' )
							);
							?>
							<span class="ecsd2-help"><?php echo esc_html( $this->safety_words( $safety, $shows ) ); ?> <a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-products&subpage=manufacturers' ) ); ?>"><?php esc_html_e( 'Manufacturers', 'wp-easycart' ); ?></a></span>
						</div>
						<div class="ecpr-group" data-pr-key="ec_option_product_image_default">
							<span class="ecsd2-label"><?php esc_html_e( 'Picture for products without a photo', 'wp-easycart' ); ?></span>
							<div class="ecpr-placeholder<?php echo '' === $placeholder ? ' is-missing' : ''; ?>">
								<span class="ecpr-placeholder-pic"><?php echo '' !== $placeholder ? '<img src="' . esc_url( $placeholder ) . '" alt="" />' : ''; ?></span>
								<span class="ecpr-placeholder-text">
									<span><?php echo '' === $placeholder ? esc_html__( 'None chosen: a grey box shows.', 'wp-easycart' ) : esc_html__( 'Shown wherever a product has no photo.', 'wp-easycart' ); ?></span>
									<span class="ecsd2-actions"><button type="button" class="ecv2-btn ecv2-btn-sm" id="pr_image_pick"><?php echo '' === $placeholder ? esc_html__( 'Choose a picture', 'wp-easycart' ) : esc_html__( 'Change', 'wp-easycart' ); ?></button><?php echo '' !== $placeholder ? '<button type="button" class="ecsu-link" id="pr_image_remove" data-pr-do="set" data-pr-set="ec_option_product_image_default" data-pr-value="">' . esc_html__( 'Remove', 'wp-easycart' ) . '</button>' : ''; ?></span>
								</span>
							</div>
						</div>
					</div>
				</div>
			</section>
			<?php
		}

		/**
		 * 1b Product details ( 6.0.9, wp_easycart_product_sections ): how the sections under the buy box show ( three drawn choices ),
		 * which sections, their names, icons and order, and the note under Shipping & returns. The page beside is drawn again after
		 * each save.
		 */
		private function print_details() {
			if ( ! class_exists( 'wp_easycart_product_sections' ) ) {
				return;
			}
			$look  = wp_easycart_product_sections::look();
			$list  = wp_easycart_product_sections::saved_list();
			$names = wp_easycart_product_sections::icon_names();
			$looks = array(
				'accordion' => array( __( 'Collapsible sections', 'wp-easycart' ), __( 'Shoppers open the ones they want.', 'wp-easycart' ) ),
				'tabs'      => array( __( 'Tabs', 'wp-easycart' ), __( 'One row of tabs. Sections on phones.', 'wp-easycart' ) ),
				'open'      => array( __( 'Open sections', 'wp-easycart' ), __( 'Everything shown, with links to each.', 'wp-easycart' ) ),
			);
			$facts = wp_easycart_product_sections::shipping_content(
				(object) array(
					'is_shippable' => 1,
					'is_download'  => 0,
					'is_giftcard'  => 0,
					'is_donation'  => 0,
				)
			);
			$shown = array();
			foreach ( $list as $row ) {
				if ( 0 === strpos( $row['key'], 'own-' ) ) {
					$section = wp_easycart_product_sections::own_section( $row['key'] );
					if ( $row['on'] && $section ) {
						$where = $this->own_where( $section );
						if ( $where['shows'] ) {
							$shown[] = $row;
						}
					}
					continue;
				}
				if ( $row['on'] && ( 'safety' !== $row['key'] || ( class_exists( 'wp_easycart_product_safety' ) && wp_easycart_product_safety::applies() ) ) && ( 'shipping' !== $row['key'] || $facts['rows'] || '' !== $facts['note'] ) ) {
					$shown[] = $row;
				}
			}
			?>
			<section class="ecsd2-card" id="pr_details" aria-labelledby="pr_details_title" data-ecsu-key="ec_option_product_sections_look ec_option_product_sections_first_open ec_option_product_sections ec_option_product_sections_own ec_option_product_sections_shipping_note">
				<?php $this->card_head( 'pr_details', 'layout', __( 'Product details', 'wp-easycart' ), __( 'The sections under the buy box: how they show, which ones and in what order.', 'wp-easycart' ) ); ?>
				<?php $this->print_tabs_takeover(); ?>
				<div class="ecpr-split">
					<figure class="ecpr-pd is-<?php echo esc_attr( $look ); ?>" aria-labelledby="pr_pd_cap">
						<figcaption class="screen-reader-text" id="pr_pd_cap"><?php esc_html_e( 'How the product details look with these settings', 'wp-easycart' ); ?></figcaption>
						<?php $this->details_preview( $look, $shown ); ?>
					</figure>
					<div class="ecpr-controls">
						<div class="ecpr-group" data-pr-key="ec_option_product_sections_look">
							<span class="ecsd2-label" id="pr_pd_look_label"><?php esc_html_e( 'Show them as', 'wp-easycart' ); ?></span>
							<div class="ecpr-pd-looks" role="radiogroup" aria-labelledby="pr_pd_look_label">
								<?php foreach ( $looks as $value => $words ) : ?>
									<?php $on = $value === $look; ?>
									<button type="button" class="ecpr-pd-look<?php echo $on ? ' is-on' : ''; ?>" role="radio" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" tabindex="<?php echo $on ? '0' : '-1'; ?>" id="pr_pd_look_<?php echo esc_attr( $value ); ?>" data-pr-do="set" data-pr-set="ec_option_product_sections_look" data-pr-value="<?php echo esc_attr( $value ); ?>" title="<?php echo esc_attr( $words[1] ); ?>">
										<?php echo $this->look_drawing( $value ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
										<span><?php echo esc_html( $words[0] ); ?></span>
									</button>
								<?php endforeach; ?>
							</div>
							<span class="ecsd2-help" id="pr_pd_look_help"><?php echo esc_html( $looks[ $look ][1] ); ?></span>
						</div>
						<?php if ( 'accordion' === $look ) : ?>
							<div class="ecpr-group">
								<?php $this->switch_row( 'ec_option_product_sections_first_open', __( 'Open the first section', 'wp-easycart' ), '', array(), array( __( 'The first section starts open.', 'wp-easycart' ), __( 'Every section starts closed.', 'wp-easycart' ) ) ); ?>
							</div>
						<?php endif; ?>
						<div class="ecpr-group" data-pr-key="ec_option_product_sections">
							<span class="ecsd2-label" id="pr_pd_rows_label"><?php esc_html_e( 'Sections', 'wp-easycart' ); ?></span>
							<ol class="ecpr-pd-rows" id="pr_pd_rows" aria-labelledby="pr_pd_rows_label">
								<?php foreach ( $list as $i => $row ) : ?>
									<?php $this->details_row( $row, $i, count( $list ), $names, $facts ); ?>
								<?php endforeach; ?>
							</ol>
							<?php $this->print_own_add(); ?>
						</div>
						<div class="ecpr-group" data-pr-key="ec_option_product_sections_shipping_note">
							<label class="ecsd2-label" for="pr_pd_note"><?php esc_html_e( 'A note under Shipping & returns', 'wp-easycart' ); ?></label>
							<textarea class="ecsd2-input ecpr-pd-note" id="pr_pd_note" rows="2" data-pr-text="ec_option_product_sections_shipping_note" placeholder="<?php esc_attr_e( 'Orders placed by 2pm ship the same day.', 'wp-easycart' ); ?>"><?php echo esc_textarea( wp_easycart_product_sections::note() ); ?></textarea>
						</div>
					</div>
				</div>
				<?php $this->print_tabs_offer(); ?>
				<?php $this->print_own_dialog(); ?>
			</section>
			<?php
		}

		/**
		 * 6.0.9: while WP EasyCart Tabs draws the product page's tabs in its own style ( any style but classic ), these settings don't
		 * show on the store: say so at the top of the card.
		 */
		private function print_tabs_takeover() {
			if ( ! class_exists( 'wp_easycart_admin_tabs_offer' ) || ! wp_easycart_admin_tabs_offer::takes_over() ) {
				return;
			}
			echo '<div class="ecpr-pd-takeover" role="note"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><p><b>' . esc_html__( 'WP EasyCart Tabs draws your product pages\' tabs.', 'wp-easycart' ) . '</b> ' . esc_html__( 'Its own style shows instead of these sections. Choose its Classic style to show them, with each product\'s tabs added.', 'wp-easycart' ) . ' <a href="' . esc_url( wp_easycart_admin_extensions::url( 'tabs' ) ) . '">' . esc_html__( 'Tabs settings', 'wp-easycart' ) . '</a></p></div>';
		}

		/**
		 * 6.0.9: under the sections, what WP EasyCart Tabs ( Premium ) adds: tabs of each product's own, from blocks and templates, in
		 * ten styles. The button opens the Tabs window ( wp_easycart_admin_tabs_offer ), which ends with this store's next step.
		 */
		private function print_tabs_offer() {
			if ( ! class_exists( 'wp_easycart_admin_tabs_offer' ) || ! wp_easycart_admin_tabs_offer::available() ) {
				return;
			}
			$ext    = wp_easycart_admin_extensions::get( 'tabs' );
			$active = wp_easycart_admin_extensions::is_active( 'tabs' );
			echo '<div class="ecpr-pd-tabs' . ( $active ? ' is-active' : '' ) . '">';
			echo wp_easycart_admin_extensions::logo_html( $ext, 'ecpr-pd-tabs-logo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in logo_html().
			echo '<div class="ecpr-pd-tabs-text">';
			if ( $active ) {
				echo '<b>' . esc_html__( 'WP EasyCart Tabs is active', 'wp-easycart' ) . '</b>';
				echo '<span>' . esc_html__( 'Each product can have tabs of its own beside these sections. Add them in the product\'s editor.', 'wp-easycart' ) . '</span>';
				echo '</div><div class="ecpr-pd-tabs-go"><a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( wp_easycart_admin_extensions::url( 'tabs' ) ) . '">' . esc_html__( 'Tabs settings', 'wp-easycart' ) . '</a></div>';
			} else {
				echo '<b>' . esc_html__( 'Different tabs on each product?', 'wp-easycart' ) . ' ' . wp_easycart_admin_tabs_offer::chip() . '</b>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in chip().
				echo '<span>' . esc_html__( 'These sections are the same on every product. WP EasyCart Tabs gives each product tabs of its own: size charts, nutrition labels, FAQs and video, from 14 ready-made templates, in ten styles.', 'wp-easycart' ) . '</span>';
				echo '</div><div class="ecpr-pd-tabs-go">' . wp_easycart_admin_tabs_offer::button( 'settings', __( 'See what Tabs adds', 'wp-easycart' ), 'ecv2-btn ecv2-btn-sm' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
			}
			echo '</div>';
		}

		/** A small drawing of a look ( decorative ). */
		private function look_drawing( $look ) {
			$a = 'var(--ecsu-accent)';
			$g = 'var(--ecv2-g300)';
			$l = 'var(--ecv2-g200)';
			if ( 'tabs' === $look ) {
				$shapes = '<rect x="2" y="3" width="13" height="3" rx="1" fill="' . $a . '"/><rect x="19" y="3" width="13" height="3" rx="1" fill="' . $g . '"/><rect x="36" y="3" width="13" height="3" rx="1" fill="' . $g . '"/><rect x="2" y="9" width="52" height="1" fill="' . $g . '"/><rect x="2" y="14" width="52" height="4" rx="1" fill="' . $l . '"/><rect x="2" y="21" width="40" height="4" rx="1" fill="' . $l . '"/><rect x="2" y="28" width="46" height="4" rx="1" fill="' . $l . '"/>';
			} elseif ( 'open' === $look ) {
				$shapes = '<rect x="2" y="2" width="20" height="3" rx="1" fill="' . $a . '"/><rect x="2" y="8" width="52" height="4" rx="1" fill="' . $l . '"/><rect x="2" y="13" width="44" height="4" rx="1" fill="' . $l . '"/><rect x="2" y="21" width="20" height="3" rx="1" fill="' . $a . '"/><rect x="2" y="27" width="52" height="4" rx="1" fill="' . $l . '"/>';
			} else {
				$shapes = '<rect x="2" y="2" width="52" height="6" rx="1.5" fill="' . $a . '"/><rect x="2" y="10" width="52" height="8" rx="1.5" fill="' . $l . '"/><rect x="2" y="21" width="52" height="5" rx="1.5" fill="' . $g . '"/><rect x="2" y="28" width="52" height="5" rx="1.5" fill="' . $g . '"/>';
			}
			return '<svg class="ecpr-pd-look-art" viewBox="0 0 56 35" width="56" height="35" aria-hidden="true" focusable="false">' . $shapes . '</svg>';
		}

		/**
		 * One section's row: move up and down, its icon, its name ( the default as the placeholder ), shown or not, and what it says.
		 *
		 * @param array $row   key, on, label, icon.
		 * @param int   $i     Position.
		 * @param int   $count How many rows.
		 * @param array $names Icon names.
		 * @param array $facts What Shipping & returns says ( shipping_content() ).
		 */
		private function details_row( $row, $i, $count, $names, $facts ) {
			$key     = $row['key'];
			$phrases = array(
				'description'    => __( 'Description', 'wp-easycart' ),
				'specifications' => __( 'Specifications', 'wp-easycart' ),
				'shipping'       => __( 'Shipping & returns', 'wp-easycart' ),
				'safety'         => __( 'Product safety', 'wp-easycart' ),
				'reviews'        => __( 'Customer reviews', 'wp-easycart' ),
			);
			$base = isset( $phrases[ $key ] ) ? $phrases[ $key ] : $key;
			$id   = 'pr_pd_' . sanitize_html_class( $key );
			$note = '';
			$own  = 0 === strpos( $key, 'own-' ) ? wp_easycart_product_sections::own_section( $key ) : null;
			$warn = false;
			if ( $own ) {
				$base  = '' !== $own['title'] ? $own['title'] : __( 'Your section', 'wp-easycart' );
				$where = $this->own_where( $own );
				$from  = $this->own_source_words( $own );
				$note  = $from['words'] . ' · ' . $where['words'];
				$warn  = ! $where['shows'] || $from['warn'];
			} elseif ( 'shipping' === $key ) {
				$note = ( $facts['rows'] || '' !== $facts['note'] ) ? $facts['summary'] : __( 'Nothing to say yet: add handling days or a return policy.', 'wp-easycart' );
			} elseif ( 'safety' === $key ) {
				$note = __( 'Shown by the Product safety setting above.', 'wp-easycart' );
			} elseif ( 'specifications' === $key ) {
				$note = __( 'On products with specifications.', 'wp-easycart' );
			} elseif ( 'reviews' === $key ) {
				$note = __( 'On products that take reviews.', 'wp-easycart' );
			}
			/* translators: %s: a section, such as Description */
			$up = sprintf( __( 'Move %s up', 'wp-easycart' ), $base );
			/* translators: %s: a section, such as Description */
			$down = sprintf( __( 'Move %s down', 'wp-easycart' ), $base );
			echo '<li class="ecpr-pd-row' . ( $row['on'] ? '' : ' is-off' ) . ( $own ? ' is-own' : '' ) . '" data-pd-key="' . esc_attr( $key ) . '" data-pd-icon="' . esc_attr( $row['icon'] ) . '" data-pd-on="' . ( $row['on'] ? '1' : '0' ) . '"' . ( $own ? ' data-pd-own="' . esc_attr( (string) wp_json_encode( $this->own_data( $own ) ) ) . '"' : '' ) . '>';
			echo '<span class="ecpr-pd-move"><button type="button" class="ecpr-pd-up" data-pd-move="-1" aria-label="' . esc_attr( $up ) . '"' . ( 0 === $i ? ' disabled' : '' ) . '><span aria-hidden="true">▲</span></button><button type="button" class="ecpr-pd-down" data-pd-move="1" aria-label="' . esc_attr( $down ) . '"' . ( $count - 1 === $i ? ' disabled' : '' ) . '><span aria-hidden="true">▼</span></button></span>';
			echo '<label class="ecpr-pd-icon"><span class="screen-reader-text">' . esc_html(
				/* translators: %s: a section, such as Description */
				sprintf( __( 'Icon for %s', 'wp-easycart' ), $base )
			) . '</span>';
			echo wp_easycart_product_sections::icon( $row['icon'], 'ecpr-pd-icon-art' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup from the class's own icon set.
			echo '<select data-pd-field="icon" id="' . esc_attr( $id . '_icon' ) . '">';
			foreach ( $names as $value => $word ) {
				echo '<option value="' . esc_attr( $value ) . '"' . selected( $row['icon'], $value, false ) . '>' . esc_html( $word ) . '</option>';
			}
			echo '</select></label>';
			if ( $own ) {
				/* translators: %s: a section's name, such as Size guide */
				$edit = sprintf( __( 'Edit %s', 'wp-easycart' ), $base );
				echo '<span class="ecpr-pd-name"><span class="ecpr-pd-own-head"><b class="ecpr-pd-own-title">' . esc_html( $base ) . '</b><button type="button" class="ecsd2-link ecpr-pd-own-edit" id="' . esc_attr( $id . '_edit' ) . '" data-pd-own-edit aria-label="' . esc_attr( $edit ) . '">' . esc_html__( 'Edit', 'wp-easycart' ) . '</button></span>';
				echo '<small class="ecpr-pd-says' . ( $warn ? ' is-warn' : '' ) . '">' . esc_html( $note ) . '</small></span>';
				/* translators: %s: a section's name, such as Size guide */
				$show = sprintf( __( 'Show %s', 'wp-easycart' ), $base );
				echo '<label class="ecst-toggle' . ( $row['on'] ? ' is-on' : '' ) . '"><input type="checkbox" role="switch" data-pd-field="on" id="' . esc_attr( $id . '_on' ) . '" aria-label="' . esc_attr( $show ) . '"' . checked( $row['on'], true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
				echo '</li>';
				return;
			}
			echo '<span class="ecpr-pd-name"><label class="screen-reader-text" for="' . esc_attr( $id . '_name' ) . '">' . esc_html(
				/* translators: %s: a section, such as Description */
				sprintf( __( 'Name of %s', 'wp-easycart' ), $base )
			) . '</label><input type="text" class="ecsd2-input" id="' . esc_attr( $id . '_name' ) . '" data-pd-field="label" maxlength="60" value="' . esc_attr( $row['label'] ) . '" placeholder="' . esc_attr( wp_easycart_product_sections::default_title( $key, $base ) ) . '" />';
			if ( '' !== $note ) {
				echo '<small class="ecpr-pd-says">' . esc_html( $note ) . ( 'shipping' === $key ? ' <a class="ecsd2-link" href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=search-ai' ) ) . '">' . esc_html__( 'Delivery and returns', 'wp-easycart' ) . '</a>' : '' ) . '</small>';
			}
			echo '</span>';
			if ( 'safety' === $key ) {
				echo '<span class="ecpr-pd-fixed">' . esc_html__( 'Automatic', 'wp-easycart' ) . '</span>';
			} else {
				/* translators: %s: a section, such as Description */
				$show = sprintf( __( 'Show %s', 'wp-easycart' ), $base );
				echo '<label class="ecst-toggle' . ( $row['on'] ? ' is-on' : '' ) . '"><input type="checkbox" role="switch" data-pd-field="on" id="' . esc_attr( $id . '_on' ) . '" aria-label="' . esc_attr( $show ) . '"' . checked( $row['on'], true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
			}
			echo '</li>';
		}

		/* ---- Sections of the store's own ( 6.0.9, P2 ) ---- */

		/**
		 * Where an own section shows, in words, and whether it shows at all. With WP EasyCart PRO's targeting: every product or its
		 * categories; else the one section Free shows ( the first with no categories ) and why the others don't.
		 *
		 * @param array $section wp_easycart_product_sections::own() row.
		 * @return array shows, words, names ( the categories' names )
		 */
		private function own_where( $section ) {
			$names = array();
			if ( $section['categories'] && function_exists( 'wp_easycart_settings_products_picker_lookup' ) ) {
				foreach ( (array) wp_easycart_settings_products_picker_lookup( 'categories', $section['categories'] ) as $cat ) {
					$names[] = array(
						'value' => (string) $cat['value'],
						'label' => (string) $cat['label'],
						'hint'  => (string) $cat['hint'],
					);
				}
			}
			if ( wp_easycart_product_sections::targeting() ) {
				if ( ! $section['categories'] ) {
					return array( 'shows' => true, 'words' => __( 'On every product', 'wp-easycart' ), 'names' => $names );
				}
				if ( ! $names ) {
					return array( 'shows' => false, 'words' => __( 'Not shown: its categories are gone', 'wp-easycart' ), 'names' => $names );
				}
				$list = wp_list_pluck( $names, 'label' );
				/* translators: %s: category names, such as Shirts, Hats */
				return array( 'shows' => true, 'words' => sprintf( __( 'On products in %s', 'wp-easycart' ), $this->join( array_slice( $list, 0, 3 ) ) . ( count( $list ) > 3 ? ' …' : '' ) ), 'names' => $names );
			}
			$first = '';
			foreach ( wp_easycart_product_sections::own() as $one ) {
				if ( empty( $one['categories'] ) ) {
					$first = $one['id'];
					break;
				}
			}
			if ( $first === $section['id'] ) {
				return array( 'shows' => true, 'words' => __( 'On every product', 'wp-easycart' ), 'names' => $names );
			}
			$plan = $this->plan_words( 'pro' );
			if ( $section['categories'] ) {
				/* translators: %s: the plan, such as Pro */
				return array( 'shows' => false, 'words' => sprintf( __( 'Not shown: a section for some categories needs %s', 'wp-easycart' ), $plan ), 'names' => $names );
			}
			/* translators: %s: the plan, such as Pro */
			return array( 'shows' => false, 'words' => sprintf( __( 'Not shown: more than one section of your own needs %s', 'wp-easycart' ), $plan ), 'names' => $names );
		}

		/** What an own section shows, in words ( its text, or a page and whether that page is published ). */
		private function own_source_words( $section ) {
			if ( 'page' !== $section['source'] ) {
				return array( 'words' => __( 'Your text', 'wp-easycart' ), 'warn' => false );
			}
			$post    = $section['page'] ? get_post( $section['page'] ) : null;
			$problem = wp_easycart_product_sections::own_problem( $section );
			if ( $problem ) {
				/* translators: 1: a page's title, 2: why, such as it isn't published */
				return array( 'words' => $post && 'missing' !== $problem['code'] ? sprintf( __( 'The page “%1$s” shows nothing: %2$s', 'wp-easycart' ), get_the_title( $post ), $problem['reason'] ) : $problem['text'], 'warn' => true );
			}
			/* translators: %s: a page's title */
			return array( 'words' => sprintf( __( 'The page “%s”', 'wp-easycart' ), get_the_title( $post ) ), 'warn' => false );
		}

		/** An own section as the dialog reads it ( data-pd-own ). */
		private function own_data( $section ) {
			$where = $this->own_where( $section );
			return array(
				'id'         => $section['id'],
				'title'      => $section['title'],
				'source'     => $section['source'],
				'text'       => $section['text'],
				'page'       => (int) $section['page'],
				'categories' => $where['names'],
			);
		}

		/** Add a section, or what stops it ( a plan, an older WP EasyCart PRO ). */
		private function print_own_add() {
			$count = count( wp_easycart_product_sections::own() );
			$limit = wp_easycart_product_sections::own_limit();
			echo '<div class="ecpr-pd-add" id="pr_pd_add">';
			if ( wp_easycart_product_sections::can_add() ) {
				echo '<button type="button" class="ecv2-btn ecv2-btn-sm" id="pr_pd_own_add" data-pd-own-add aria-haspopup="dialog">' . esc_html( $count ? __( '+ Add another section', 'wp-easycart' ) : __( '+ Add a section of your own', 'wp-easycart' ) ) . '</button>';
				echo '<small class="ecpr-pd-says">' . esc_html( 0 === $limit ? __( 'A size guide, care instructions or anything else, each on the products it fits.', 'wp-easycart' ) : __( 'A size guide, care instructions or anything else, on every product.', 'wp-easycart' ) ) . '</small>';
				echo '</div>';
				return;
			}
			if ( $count >= wp_easycart_product_sections::OWN_MAX ) {
				/* translators: %s: how many */
				echo '<small class="ecpr-pd-says">' . esc_html( sprintf( __( 'You have %s sections of your own, the most a store can have.', 'wp-easycart' ), number_format_i18n( $count ) ) ) . '</small></div>';
				return;
			}
			$lock = 'update' === $this->pro_lock( '6.0.9' ) ? 'update' : 'pro';
			echo '<span class="ecpr-pd-add-locked">' . esc_html__( 'Add another section', 'wp-easycart' ) . '</span>' . $this->pro_chip() . ' ' . $this->pro_button( $lock, 'product_sections', 'more' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pro_chip() and pro_button() escape.
			/* translators: %s: the plan, such as Pro */
			echo '<small class="ecpr-pd-says">' . esc_html( sprintf( __( 'Your plan has one section of your own, on every product. %s adds as many as you like, each on the categories it fits.', 'wp-easycart' ), $this->plan_words( 'pro' ) ) ) . '</small>';
			echo '</div>';
		}

		/** The dialog that adds or changes an own section ( setup-products-v2.js fills it from the row's data-pd-own ). */
		private function print_own_dialog() {
			$targeting = wp_easycart_product_sections::targeting();
			$pages     = get_pages(
				array(
					'post_status' => 'publish',
					'sort_column' => 'post_title',
					'number'      => 300,
				)
			);
			$lock      = $targeting ? '' : ( 'update' === $this->pro_lock( '6.0.9' ) ? 'update' : 'pro' );
			?>
			<dialog class="ecsu-dialog ecpr-own-dialog" id="pr_own_dialog" aria-labelledby="pr_own_dialog_title" data-title-new="<?php esc_attr_e( 'Add a section of your own', 'wp-easycart' ); ?>" data-title-edit="<?php esc_attr_e( 'Edit section', 'wp-easycart' ); ?>">
				<div class="ecsu-dialog-head"><h2 id="pr_own_dialog_title"><?php esc_html_e( 'Add a section of your own', 'wp-easycart' ); ?></h2><button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>"><span aria-hidden="true">×</span></button></div>
				<div class="ecsu-dialog-body">
					<input type="hidden" id="pr_own_id" value="" />
					<div class="ecpr-own-field">
						<label class="ecsd2-label" for="pr_own_title"><?php esc_html_e( 'Name', 'wp-easycart' ); ?></label>
						<input type="text" class="ecsd2-input" id="pr_own_title" maxlength="60" placeholder="<?php esc_attr_e( 'Size guide', 'wp-easycart' ); ?>" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other" />
					</div>
					<fieldset class="ecpr-own-field">
						<legend class="ecsd2-label"><?php esc_html_e( 'What it shows', 'wp-easycart' ); ?></legend>
						<div class="ecpr-own-choices">
							<label class="ecpr-own-choice"><input type="radio" name="pr_own_source" value="text" checked /><span><b><?php esc_html_e( 'Text you write', 'wp-easycart' ); ?></b><small><?php esc_html_e( 'A few lines, the same on every product.', 'wp-easycart' ); ?></small></span></label>
							<label class="ecpr-own-choice"><input type="radio" name="pr_own_source" value="page" /><span><b><?php esc_html_e( 'A page of your site', 'wp-easycart' ); ?></b><small><?php esc_html_e( 'Pictures, tables, a long guide. Change the page and every product follows.', 'wp-easycart' ); ?></small></span></label>
						</div>
					</fieldset>
					<div class="ecpr-own-field" data-pr-own-src="text">
						<label class="ecsd2-label" for="pr_own_text"><?php esc_html_e( 'Text', 'wp-easycart' ); ?></label>
						<textarea class="ecsd2-input" id="pr_own_text" rows="7" maxlength="<?php echo esc_attr( (string) wp_easycart_product_sections::OWN_TEXT_MAX ); ?>" aria-describedby="pr_own_text_help"></textarea>
						<small class="ecsd2-help" id="pr_own_text_help"><?php esc_html_e( 'A blank line starts a new paragraph. Links, bold, lists and shortcodes such as a contact form work.', 'wp-easycart' ); ?></small>
					</div>
					<div class="ecpr-own-field" data-pr-own-src="page" hidden>
						<label class="ecsd2-label" for="pr_own_page"><?php esc_html_e( 'Page', 'wp-easycart' ); ?></label>
						<select class="ecsd2-input" id="pr_own_page">
							<option value="0"><?php esc_html_e( 'Choose a page', 'wp-easycart' ); ?></option>
							<?php foreach ( (array) $pages as $page ) : ?>
								<option value="<?php echo esc_attr( (string) $page->ID ); ?>"><?php echo esc_html( '' !== $page->post_title ? $page->post_title : '#' . $page->ID ); ?></option>
							<?php endforeach; ?>
						</select>
						<small class="ecsd2-help"><?php esc_html_e( 'Only published pages show. Store pages ( the store, cart and account ) show nothing here.', 'wp-easycart' ); ?></small>
					</div>
					<fieldset class="ecpr-own-field">
						<legend class="ecsd2-label"><?php esc_html_e( 'Show it on', 'wp-easycart' ); ?></legend>
						<div class="ecpr-own-choices">
							<label class="ecpr-own-choice"><input type="radio" name="pr_own_where" value="all" checked /><span><b><?php esc_html_e( 'Every product', 'wp-easycart' ); ?></b></span></label>
							<label class="ecpr-own-choice<?php echo $targeting ? '' : ' is-locked'; ?>"><input type="radio" name="pr_own_where" value="some"<?php echo $targeting ? '' : ' disabled'; ?> /><span><b><?php esc_html_e( 'Products in some categories', 'wp-easycart' ); ?><?php echo $targeting ? '' : ' ' . $this->pro_chip(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pro_chip() escapes. ?></b><small><?php esc_html_e( 'A size guide for clothing, care instructions for wood.', 'wp-easycart' ); ?></small></span></label>
						</div>
						<?php if ( ! $targeting ) : ?>
							<p class="ecpr-own-locked"><?php echo $this->pro_button( $lock, 'product_sections', 'categories' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pro_button() escapes. ?></p>
						<?php endif; ?>
						<div class="ecpr-picker ecpr-own-cats" id="pr_own_cats" data-pr-local="1" data-pr-picker="categories" data-pr-multi="1" data-pr-ids="" hidden>
							<span class="ecsd2-label" id="pr_own_cats_label"><?php esc_html_e( 'Categories', 'wp-easycart' ); ?></span>
							<p class="ecpr-picked-none"><?php esc_html_e( 'Pick at least one category.', 'wp-easycart' ); ?></p>
							<div class="ecpr-find"><input type="text" class="ecsd2-input ecpr-find-q" id="pr_own_cats_q" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="pr_own_cats_list" aria-labelledby="pr_own_cats_label" placeholder="<?php esc_attr_e( 'Find a category', 'wp-easycart' ); ?>" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other" /><ul class="ecpr-find-list" id="pr_own_cats_list" role="listbox" aria-labelledby="pr_own_cats_label" hidden></ul></div>
							<small class="ecsd2-help"><?php esc_html_e( 'Products in a category under one of these count too.', 'wp-easycart' ); ?></small>
						</div>
					</fieldset>
					<p class="ecpr-note is-warn ecpr-own-err" id="pr_own_err" role="alert" hidden></p>
					<div class="ecsu-dialog-foot ecpr-own-foot">
						<span class="ecpr-own-remove-wrap">
							<button type="button" class="ecv2-btn ecpr-own-remove" id="pr_own_remove" hidden><?php esc_html_e( 'Remove section', 'wp-easycart' ); ?></button>
							<span class="ecpr-own-confirm" id="pr_own_confirm" hidden><span id="pr_own_confirm_text" data-words="<?php /* translators: %s: a section's name */ echo esc_attr( __( 'Remove “%s” from every product?', 'wp-easycart' ) ); ?>"></span> <button type="button" class="ecv2-btn ecpr-own-remove" id="pr_own_remove_yes"><?php esc_html_e( 'Remove', 'wp-easycart' ); ?></button> <button type="button" class="ecv2-btn" id="pr_own_remove_no"><?php esc_html_e( 'Keep it', 'wp-easycart' ); ?></button></span>
						</span>
						<button type="button" class="ecv2-btn" data-ecsu-dialog-close><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button>
						<button type="button" class="ecv2-btn ecv2-btn-primary" id="pr_own_save"><?php esc_html_e( 'Save section', 'wp-easycart' ); ?></button>
					</div>
				</div>
			</dialog>
			<?php
		}

		/**
		 * The preview beside the controls: the sections as the store's look draws them ( first open ).
		 *
		 * @param string $look  accordion | tabs | open.
		 * @param array  $shown The rows shown.
		 */
		private function details_preview( $look, $shown ) {
			if ( ! $shown ) {
				echo '<p class="ecpr-pd-empty">' . esc_html__( 'No sections are shown.', 'wp-easycart' ) . '</p>';
				return;
			}
			$sample  = self::sample();
			$p       = $sample['first'];
			$lines   = '<span class="ecpr-pd-lines" aria-hidden="true"><i></i><i></i><i class="is-short"></i></span>';
			$summary = array(
				'specifications' => __( '6 details', 'wp-easycart' ),
				'reviews'        => __( '★ 4.5 (2)', 'wp-easycart' ),
			);
			echo '<div class="ecpr-pd-product"><b>' . esc_html( $p['title'] ) . '</b></div>';
			if ( 'tabs' === $look ) {
				echo '<div class="ecpr-pd-tabrow">';
				foreach ( $shown as $i => $row ) {
					echo '<span class="' . ( 0 === $i ? 'is-on' : '' ) . '">' . esc_html( wp_easycart_product_sections::title( $row['key'], $row['key'] ) ) . ( 'reviews' === $row['key'] ? ' <em>2</em>' : '' ) . '</span>';
				}
				echo '</div>' . $lines; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
				return;
			}
			if ( 'open' === $look ) {
				echo '<div class="ecpr-pd-jump">';
				foreach ( $shown as $row ) {
					echo '<span>' . esc_html( wp_easycart_product_sections::title( $row['key'], $row['key'] ) ) . '</span>';
				}
				echo '</div>';
				foreach ( array_slice( $shown, 0, 3 ) as $row ) {
					echo '<div class="ecpr-pd-open-sec"><b>' . wp_easycart_product_sections::icon( $row['icon'], 'ecpr-pd-row-icon' ) . esc_html( wp_easycart_product_sections::title( $row['key'], $row['key'] ) ) . '</b>' . $lines . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon() is static SVG; $lines is static markup.
				}
				return;
			}
			$first = wp_easycart_product_sections::first_open();
			foreach ( $shown as $i => $row ) {
				$open = 0 === $i && $first;
				$say  = isset( $summary[ $row['key'] ] ) ? $summary[ $row['key'] ] : '';
				echo '<div class="ecpr-pd-acc' . ( $open ? ' is-open' : '' ) . '"><span class="ecpr-pd-acc-head">' . wp_easycart_product_sections::icon( $row['icon'], 'ecpr-pd-row-icon' ) . '<b>' . esc_html( wp_easycart_product_sections::title( $row['key'], $row['key'] ) ) . '</b>' . ( '' !== $say ? '<small>' . esc_html( $say ) . '</small>' : '' ) . '<span class="ecpr-pd-chev" aria-hidden="true">' . ( $open ? '⌃' : '⌄' ) . '</span></span>' . ( $open ? $lines : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon() is static SVG; $lines is static markup.
			}
		}

		/** What the product safety choice does, in words. */
		private function safety_words( $setting, $shows ) {
			if ( 'show' === $setting ) {
				return __( 'Every product page has a Product safety tab. Enter the details on each manufacturer.', 'wp-easycart' );
			}
			if ( 'hide' === $setting ) {
				return __( 'No product page shows it. Shops selling in the EU must.', 'wp-easycart' );
			}
			if ( ! $shows ) {
				return __( 'Automatic: hidden, because your store isn’t in the EU and doesn’t ship there.', 'wp-easycart' );
			}
			$in_eu = class_exists( 'wp_easycart_product_safety' ) && wp_easycart_product_safety::store_in_eu();
			return $in_eu ? __( 'Automatic: shown, because your store is in the EU. Enter the details on each manufacturer.', 'wp-easycart' ) : __( 'Automatic: shown, because you ship to the EU. Enter the details on each manufacturer.', 'wp-easycart' );
		}

		/** 3 The store page: a list that follows sorting, paging and the sidebar; the controls beside it. */
		/**
		 * A sidebar heading in the store's own words ( the language file's phrase, without the colon some have ).
		 *
		 * @param string $section Language section.
		 * @param string $key     Phrase.
		 * @param string $english When the phrase is empty.
		 * @return string
		 */
		private static function store_words( $section, $key, $english ) {
			$text = function_exists( 'wp_easycart_language' ) ? (string) wp_easycart_language()->get_text( $section, $key ) : '';
			$text = trim( rtrim( trim( wp_strip_all_tags( $text ) ), ':' ) );
			return '' !== $text ? $text : $english;
		}

		/**
		 * One group of the example sidebar: its heading and up to four lines, else the empty note, else two bars.
		 *
		 * @param string $title Heading.
		 * @param array  $lines Words.
		 * @param string $empty Words when there are none ( '' = two bars ).
		 * @param string $attrs data-pr-part and hidden, from part_attr().
		 */
		private static function side_group( $title, $lines, $empty, $attrs ) {
			echo '<span class="ecpr-sp-group"' . $attrs . '><b>' . esc_html( $title ) . '</b>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs comes from part_attr(), which escapes.
			if ( $lines ) {
				foreach ( array_slice( $lines, 0, 4 ) as $line ) {
					echo '<em class="ecpr-sp-line">' . esc_html( $line ) . '</em>';
				}
				if ( count( $lines ) > 4 ) {
					/* translators: %s: number of other entries */
					echo '<em class="ecpr-sp-line is-more">' . esc_html( sprintf( __( '+ %s more', 'wp-easycart' ), number_format_i18n( count( $lines ) - 4 ) ) ) . '</em>';
				}
			} elseif ( '' !== $empty ) {
				echo '<em class="ecpr-sp-line is-empty">' . esc_html( $empty ) . '</em>';
			} else {
				echo '<i></i><i></i>';
			}
			echo '</span>';
		}

		/** A part's data-pr-part, and hidden while it is off. */
		private static function part_attr( $key ) {
			return ' data-pr-part="' . esc_attr( $key ) . '"' . ( self::on( $key ) ? '' : ' hidden' );
		}

		/**
		 * 6.0.7 ( Matt: the sidebar's choices didn't show in the example, and Category links above the option filters did nothing ): the
		 * example sidebar in the store's own order ( ec_product_page.php: pickup location, search, Clear filters, categories when first,
		 * category groups, option filters, categories when last, price, manufacturers ), with what the store chose for each.
		 */
		private function side_preview() {
			global $wpdb;
			$names = function ( $rows ) {
				$out = array();
				foreach ( (array) $rows as $row ) {
					$out[] = wp_specialchars_decode( (string) $row['label'], ENT_QUOTES );
				}
				return $out;
			};
			$none = __( 'None picked yet', 'wp-easycart' );
			if ( '' === $this->lock_of( 'ec_option_store_sidebar_include_location' ) ) {
				echo '<span class="ecpr-sp-search ecpr-sp-pickup"' . self::part_attr( 'ec_option_store_sidebar_include_location' ) . '>' . esc_html__( 'Pickup location', 'wp-easycart' ) . ' ▾</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- part_attr() escapes.
			}
			echo '<span class="ecpr-sp-search"' . self::part_attr( 'ec_option_store_sidebar_include_search' ) . '>' . esc_html__( 'Search…', 'wp-easycart' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- part_attr() escapes.
			echo '<span class="ecpr-sp-clear"' . self::part_attr( 'ec_option_store_sidebar_filter_clear' ) . '>' . esc_html__( 'Clear filters', 'wp-easycart' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- part_attr() escapes.
			$cat_title = self::store_words( 'product_details', 'product_details_categories', __( 'Categories', 'wp-easycart' ) );
			$cats      = $names( self::picked( 'ec_option_store_sidebar_categories' ) );
			$first     = self::on( 'ec_option_sidebar_include_categories_first' );
			echo '<span class="ecpr-sp-order" data-pr-part="ec_option_sidebar_include_categories_first"' . ( $first ? '' : ' hidden' ) . '>';
			self::side_group( $cat_title, $cats, $none, self::part_attr( 'ec_option_store_sidebar_include_categories' ) );
			echo '</span>';
			/* Category groups: the chosen category's sub-categories, each with its own sub-categories as the tick boxes. */
			$top  = (int) self::val( 'ec_option_sidebar_category_filter_id' );
			$kids = $top ? (array) $wpdb->get_results( $wpdb->prepare( 'SELECT category_id, category_name FROM ec_category WHERE parent_id = %d ORDER BY priority DESC, category_name ASC LIMIT 2', $top ) ) : array();
			echo '<span class="ecpr-sp-groups"' . self::part_attr( 'ec_option_sidebar_include_category_filters' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- part_attr() escapes.
			if ( $kids ) {
				foreach ( $kids as $kid ) {
					$leaves = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT category_name FROM ec_category WHERE parent_id = %d ORDER BY priority DESC, category_name ASC LIMIT 5', (int) $kid->category_id ) );
					self::side_group( wp_specialchars_decode( (string) $kid->category_name, ENT_QUOTES ), array_map( 'wp_specialchars_decode', $leaves ), '', '' );
				}
			} else {
				self::side_group( __( 'Category groups', 'wp-easycart' ), array(), __( 'No category chosen', 'wp-easycart' ), '' );
			}
			echo '</span>';
			/* Option filters: each chosen option set's label and its first choices. */
			$sets = self::picked( 'ec_option_store_sidebar_option_filters' );
			echo '<span class="ecpr-sp-groups"' . self::part_attr( 'ec_option_sidebar_include_option_filters' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- part_attr() escapes.
			if ( $sets ) {
				foreach ( array_slice( $sets, 0, 3 ) as $set ) {
					$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT option_label, option_name FROM ec_option WHERE option_id = %d', (int) $set['value'] ) );
					$title   = $row ? wp_specialchars_decode( (string) ( '' !== trim( (string) $row->option_label ) ? $row->option_label : $row->option_name ), ENT_QUOTES ) : (string) $set['label'];
					$choices = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT optionitem_name FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC, optionitem_id ASC LIMIT 5', (int) $set['value'] ) );
					self::side_group( $title, array_map( 'wp_specialchars_decode', $choices ), '', '' );
				}
			} else {
				self::side_group( __( 'Options, such as size', 'wp-easycart' ), array(), $none, '' );
			}
			echo '</span>';
			echo '<span class="ecpr-sp-order" data-pr-part-off="ec_option_sidebar_include_categories_first"' . ( $first ? ' hidden' : '' ) . '>';
			self::side_group( $cat_title, $cats, $none, self::part_attr( 'ec_option_store_sidebar_include_categories' ) );
			echo '</span>';
			$ranges = array();
			if ( self::lists_ready() ) {
				foreach ( wp_easycart_admin_pricepoint_v2::rows() as $range ) {
					$ranges[] = wp_strip_all_tags( (string) wp_easycart_admin_pricepoint_v2::label( $range ) );
				}
			}
			self::side_group( self::store_words( 'ec_pricepoint_widget', 'sidebar_title', __( 'Price', 'wp-easycart' ) ), $ranges, self::lists_ready() ? __( 'No price ranges yet', 'wp-easycart' ) : '', self::part_attr( 'ec_option_store_sidebar_include_pricepoints' ) );
			self::side_group( self::store_words( 'product_details', 'product_details_manufacturer', __( 'Manufacturer', 'wp-easycart' ) ), $names( self::picked( 'ec_option_store_sidebar_manufacturers' ) ), $none, self::part_attr( 'ec_option_store_sidebar_include_manufacturers' ) );
		}

		private function print_store_page() {
			$sample   = self::sample();
			$counts   = $this->counts();
			$sort_on  = self::on( 'ec_option_show_sort_box' );
			$sort     = (string) self::val( 'ec_option_default_store_filter' );
			$sorts    = self::choices( 'ec_option_default_store_filter' );
			$short    = self::sort_short();
			$side_on  = self::on( 'ec_option_show_store_sidebar' );
			$position = (string) self::val( 'ec_option_store_sidebar_position' );
			$slides   = 0 === strpos( $position, 'slide' );
			$new_look = class_exists( 'wp_easycart_store_filters' ) && 'new' === wp_easycart_store_filters::look();
			$points   = self::price_points();
			$savings  = self::on( 'ec_option_show_card_savings' );
			$filters  = array(
				'ec_option_store_sidebar_include_search'        => __( 'Search box', 'wp-easycart' ),
				'ec_option_store_sidebar_include_categories'    => __( 'Category links', 'wp-easycart' ),
				'ec_option_store_sidebar_include_manufacturers' => __( 'Manufacturer links', 'wp-easycart' ),
				'ec_option_store_sidebar_include_pricepoints'   => __( 'Price', 'wp-easycart' ),
				'ec_option_sidebar_include_option_filters'      => __( 'Options, such as size', 'wp-easycart' ),
				'ec_option_sidebar_include_category_filters'    => __( 'Category groups', 'wp-easycart' ),
				'ec_option_store_sidebar_filter_clear'          => __( '“Clear filters” link', 'wp-easycart' ),
			);
			if ( $new_look ) {
				/* The filter engine: brands as tick boxes, and In stock ( 6.0.9 ). */
				$filters['ec_option_store_sidebar_include_manufacturers'] = __( 'Brands', 'wp-easycart' );
				$filters = array_slice( $filters, 0, 1, true ) + array( 'ec_option_store_sidebar_include_in_stock' => __( 'In stock switch', 'wp-easycart' ) ) + array_slice( $filters, 1, null, true );
			}
			$shown    = array();
			foreach ( $filters as $key => $label ) {
				if ( self::on( $key ) ) {
					$shown[] = $label;
				}
			}
			$active = max( 1, $counts['active'] );
			// Beside the list on the left or right; Slides in = a Filters button that slides the column in over the list ( 6.0.7,
			// Matt's review: the example works as the store's does ).
			$look = '';
			if ( $side_on ) {
				$look = $slides ? ' is-slides is-from-' . ( 'slide-right' === $position ? 'right' : 'left' ) : ' has-side is-' . $position;
			}
			?>
			<section class="ecsd2-card" id="pr_list" aria-labelledby="pr_list_title">
				<?php $this->card_head( 'pr_list', 'grid', __( 'Store page', 'wp-easycart' ), __( 'How lists of products are sorted, split and filtered.', 'wp-easycart' ) ); ?>
				<div class="ecpr-split">
					<figure class="ecpr-sp<?php echo esc_attr( $look ); ?>" aria-labelledby="pr_sp_cap">
						<figcaption class="screen-reader-text" id="pr_sp_cap"><?php esc_html_e( 'How the store page looks with these settings', 'wp-easycart' ); ?></figcaption>
						<div class="ecpr-sp-bar">
							<?php /* translators: %s: number of products */ ?>
							<span><?php echo esc_html( sprintf( _n( '%s product', '%s products', $active, 'wp-easycart' ), number_format_i18n( $active ) ) ); ?></span>
							<?php if ( $side_on && $slides ) : ?><button type="button" class="ecpr-sp-btn ecpr-sp-filters" id="pr_sp_filters" aria-expanded="false" aria-controls="pr_sp_side"><span class="ecpr-sp-filters-ic" aria-hidden="true"></span><?php esc_html_e( 'Filters', 'wp-easycart' ); ?></button><?php endif; ?>
							<?php /* translators: %s: sort order */ ?>
							<span class="ecpr-sp-sort" data-pr-part="ec_option_show_sort_box"<?php echo $sort_on ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( __( 'Sort: %s', 'wp-easycart' ), isset( $short[ $sort ] ) ? $short[ $sort ] : '' ) ); ?> ▾</span>
						</div>
						<div class="ecpr-sp-body">
							<?php if ( $side_on ) : ?>
								<div class="ecpr-sp-side" id="pr_sp_side"<?php echo $slides ? ' inert' : ''; ?>>
									<?php if ( $slides ) : ?>
										<span class="ecpr-sp-side-head"><b><?php esc_html_e( 'Filters', 'wp-easycart' ); ?></b><button type="button" class="ecpr-sp-x" id="pr_sp_side_x" aria-label="<?php esc_attr_e( 'Close the filters', 'wp-easycart' ); ?>"><span aria-hidden="true">×</span></button></span>
									<?php endif; ?>
									<?php $this->side_preview(); ?>
								</div>
								<?php if ( $slides ) : ?><span class="ecpr-sp-scrim" aria-hidden="true"></span><?php endif; ?>
							<?php endif; ?>
							<div class="ecpr-sp-tiles">
								<?php foreach ( $sample['items'] as $item ) : ?>
									<span class="ecpr-sp-tile">
										<span class="ecpr-sp-pic"><?php echo '' !== $item['picture'] ? '<img src="' . esc_url( $item['picture'] ) . '" alt="" loading="lazy" />' : ''; ?></span>
										<b><?php echo esc_html( $item['title'] ); ?></b>
										<span><?php echo esc_html( $this->money( $item['price'] ) ); ?></span>
										<?php if ( $item['list'] > $item['price'] ) : ?>
											<?php /* translators: %s: amount saved */ ?>
											<span class="ecpr-sp-save" data-pr-part="ec_option_show_card_savings"<?php echo $savings ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( __( 'You save %s', 'wp-easycart' ), $this->money( $item['list'] - $item['price'] ) ) ); ?></span>
										<?php endif; ?>
										<small data-pr-part="ec_option_short_description_on_product"<?php echo ( self::on( 'ec_option_short_description_on_product' ) && '' !== $item['short'] ) ? '' : ' hidden'; ?>><?php echo esc_html( $item['short'] ); ?></small>
									</span>
								<?php endforeach; ?>
							</div>
						</div>
						<div class="ecpr-sp-foot" data-pr-part="ec_option_enable_product_paging"<?php echo self::on( 'ec_option_enable_product_paging' ) ? '' : ' hidden'; ?>>‹ 1 2 ›<?php echo self::on( 'ec_option_enable_product_paging_per_page' ) ? ' · ' . esc_html__( 'Show 12 / 24 / 48', 'wp-easycart' ) : ''; ?></div>
					</figure>
					<div class="ecpr-controls">
						<div class="ecpr-group">
							<div class="ecpr-sub" data-pr-key="ec_option_default_store_filter">
								<label class="ecsd2-label" for="pr_default_sort"><?php esc_html_e( 'Lists open sorted by', 'wp-easycart' ); ?></label>
								<select class="ecsd2-select ecpr-select" id="pr_default_sort" data-pr-select="ec_option_default_store_filter">
									<?php foreach ( $sorts as $value => $words ) : ?>
										<option value="<?php echo esc_attr( (string) $value ); ?>"<?php selected( (string) $value, $sort ); ?>><?php echo esc_html( $words ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<?php $this->switch_row( 'ec_option_show_sort_box', __( 'Sort menu', 'wp-easycart' ), __( 'Shoppers can change the order themselves.', 'wp-easycart' ) ); ?>
							<?php if ( $sort_on ) : ?>
								<div class="ecpr-sub">
									<span class="ecsd2-label" id="pr_sorts_label"><?php esc_html_e( 'Sort choices shoppers get', 'wp-easycart' ); ?></span>
									<div class="ecpr-chips" role="group" aria-labelledby="pr_sorts_label">
										<?php foreach ( self::SORTS as $key => $value ) : ?>
											<?php $this->chip( $key, isset( $short[ $value ] ) ? $short[ $value ] : $value ); ?>
										<?php endforeach; ?>
									</div>
								</div>
							<?php endif; ?>
						</div>
						<div class="ecpr-group">
							<?php $this->switch_row( 'ec_option_short_description_on_product', __( 'Short description on product cards', 'wp-easycart' ) ); ?>
							<?php $this->switch_row( 'ec_option_show_featured_categories', __( 'Featured categories first', 'wp-easycart' ), __( 'Categories you mark as featured show above the products.', 'wp-easycart' ) ); ?>
							<?php $this->switch_row( 'ec_option_enable_product_paging', __( 'Split products into pages', 'wp-easycart' ) ); ?>
							<?php if ( self::on( 'ec_option_enable_product_paging' ) ) : ?>
								<div class="ecpr-sub">
									<?php $this->switch_row( 'ec_option_enable_product_paging_per_page', __( 'Let shoppers pick a page size', 'wp-easycart' ) ); ?>
									<?php if ( self::lists_ready() ) : ?>
										<?php /* translators: %s: page sizes, such as 12, 24, 48 · shoppers start on 24 */ ?>
										<p class="ecpr-note" id="ecpr_sizes_line"><?php echo esc_html( sprintf( __( 'Page sizes: %s', 'wp-easycart' ), self::sizes_text() ) ); ?> <?php echo self::list_button( 'sizes', __( 'Change', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?></p>
									<?php endif; ?>
								</div>
							<?php endif; ?>
						</div>
						<div class="ecpr-group" data-pr-key="ec_option_show_store_sidebar" data-ecsu-key="ec_option_store_sidebar_position ec_option_store_sidebar_filter_clear ec_option_store_sidebar_include_search ec_option_store_sidebar_include_categories ec_option_store_sidebar_categories ec_option_sidebar_include_categories_first ec_option_sidebar_include_category_filters ec_option_sidebar_category_filter_id ec_option_sidebar_category_filter_method ec_option_sidebar_category_filter_open ec_option_store_sidebar_include_manufacturers ec_option_store_sidebar_manufacturers ec_option_store_sidebar_include_pricepoints ec_option_sidebar_include_option_filters ec_option_store_sidebar_option_filters ec_option_store_sidebar_include_location ec_option_store_filters_look ec_option_store_filters_counts ec_option_store_sidebar_include_in_stock">
							<span class="ecsd2-label"><?php esc_html_e( 'Filter sidebar', 'wp-easycart' ); ?></span>
							<?php
							$this->seg(
								'',
								array(
									'off'        => __( 'Off', 'wp-easycart' ),
									'left'       => __( 'Left', 'wp-easycart' ),
									'right'      => __( 'Right', 'wp-easycart' ),
									'slide-left' => __( 'Slides in', 'wp-easycart' ),
								),
								$side_on ? ( $slides ? 'slide-left' : $position ) : 'off',
								__( 'Filter sidebar', 'wp-easycart' ),
								'sidebar'
							);
							?>
							<?php if ( $side_on ) : ?>
								<?php /* translators: %s: filters, such as Search box and Price */ ?>
								<span class="ecsd2-help"><?php echo esc_html( $shown ? sprintf( __( 'Shows: %s.', 'wp-easycart' ), $this->join( $shown ) ) : __( 'Nothing is picked to show yet.', 'wp-easycart' ) ); ?><?php echo $slides ? ' ' . esc_html__( 'Shoppers open it with a Filters button: try it in the page beside.', 'wp-easycart' ) : ''; ?></span>
							<?php else : ?>
								<span class="ecsd2-help"><?php esc_html_e( 'A column of filters beside the products: search, categories, brands, price ranges, sizes.', 'wp-easycart' ); ?></span>
							<?php endif; ?>
						</div>
					</div>
				</div>
				<?php if ( $side_on ) : ?>
					<div class="ecpr-filters" id="pr_filters">
						<div class="ecpr-group">
							<span class="ecsd2-label" id="pr_filters_label"><?php esc_html_e( 'What the sidebar offers', 'wp-easycart' ); ?></span>
							<div class="ecpr-chips" role="group" aria-labelledby="pr_filters_label">
								<?php foreach ( $filters as $key => $label ) : ?>
									<?php $this->chip( $key, $label ); ?>
								<?php endforeach; ?>
								<?php if ( '' !== $this->lock_of( 'ec_option_store_sidebar_include_location' ) ) : ?>
									<span class="ecpr-chip is-locked" data-pr-key="ec_option_store_sidebar_include_location"><?php esc_html_e( 'Pickup location', 'wp-easycart' ); ?> <?php echo $this->pro_chip(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by pro_chip(). ?></span>
									<?php echo $this->pro_button( $this->lock_of( 'ec_option_store_sidebar_include_location' ), 'locations', 'unlimited' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by pro_button(). ?>
								<?php else : ?>
									<?php $this->chip( 'ec_option_store_sidebar_include_location', __( 'Pickup location', 'wp-easycart' ) ); ?>
								<?php endif; ?>
							</div>
						</div>
						<div class="ecpr-sub" data-pr-key="ec_option_store_filters_look">
							<span class="ecsd2-label"><?php esc_html_e( 'Filters look', 'wp-easycart' ); ?></span>
							<?php $this->seg( 'ec_option_store_filters_look', self::choices( 'ec_option_store_filters_look' ), $new_look ? 'new' : 'classic', __( 'Filters look', 'wp-easycart' ) ); ?>
							<span class="ecsd2-help"><?php echo esc_html( $new_look ? __( 'Tick boxes, the filters applied shown above the products, and a drawer with Show results on phones.', 'wp-easycart' ) : __( 'The sidebar from before 6.0.9: links that reload the page.', 'wp-easycart' ) ); ?></span>
						</div>
						<?php if ( $new_look ) : ?>
							<?php $this->switch_row( 'ec_option_store_filters_counts', __( 'Show how many products each choice finds', 'wp-easycart' ), __( 'Choices that would find nothing are greyed out either way.', 'wp-easycart' ) ); ?>
						<?php endif; ?>
						<?php if ( self::on( 'ec_option_store_sidebar_include_categories' ) && self::on( 'ec_option_sidebar_include_option_filters' ) ) : ?>
							<?php $this->switch_row( 'ec_option_sidebar_include_categories_first', __( 'Category links above the option filters', 'wp-easycart' ) ); ?>
						<?php endif; ?>
						<?php if ( $slides ) : ?>
							<div class="ecpr-sub" data-pr-key="ec_option_store_sidebar_position">
								<span class="ecsd2-label"><?php esc_html_e( 'Slides in from the', 'wp-easycart' ); ?></span>
								<?php
								$this->seg(
									'ec_option_store_sidebar_position',
									array(
										'slide-left'  => __( 'Left', 'wp-easycart' ),
										'slide-right' => __( 'Right', 'wp-easycart' ),
									),
									$position,
									__( 'Slides in from the', 'wp-easycart' )
								);
								?>
							</div>
						<?php endif; ?>
						<div class="ecpr-pickers">
							<?php
							if ( self::on( 'ec_option_store_sidebar_include_categories' ) ) {
								$this->picker( 'ec_option_store_sidebar_categories', __( 'Categories to link', 'wp-easycart' ), __( 'Search categories to add', 'wp-easycart' ), $new_look ? __( 'None picked, so your top-level categories show.', 'wp-easycart' ) : __( 'None picked yet, so the list is empty.', 'wp-easycart' ) );
							}
							if ( self::on( 'ec_option_store_sidebar_include_manufacturers' ) ) {
								$this->picker( 'ec_option_store_sidebar_manufacturers', __( 'Manufacturers to link', 'wp-easycart' ), __( 'Search manufacturers to add', 'wp-easycart' ), __( 'None picked yet, so the list is empty.', 'wp-easycart' ) );
							}
							if ( self::on( 'ec_option_sidebar_include_option_filters' ) ) {
								$this->picker( 'ec_option_store_sidebar_option_filters', __( 'Option sets to filter by', 'wp-easycart' ), __( 'Search option sets, such as Size', 'wp-easycart' ), __( 'None picked yet, so no option filter shows.', 'wp-easycart' ) );
							}
							?>
							<?php if ( self::on( 'ec_option_sidebar_include_category_filters' ) ) : ?>
								<div class="ecpr-picker-group">
									<?php $this->picker( 'ec_option_sidebar_category_filter_id', __( 'Category groups come from', 'wp-easycart' ), __( 'Search for a top-level category', 'wp-easycart' ), __( 'No category chosen, so no groups show.', 'wp-easycart' ), false ); ?>
									<p class="ecpr-note"><?php esc_html_e( 'Its sub-categories become the groups, and theirs the tick boxes: Clothing › Size › Small, Medium, Large.', 'wp-easycart' ); ?></p>
									<div class="ecpr-sub" data-pr-key="ec_option_sidebar_category_filter_method">
										<span class="ecsd2-label"><?php esc_html_e( 'Boxes ticked in two groups find products that match', 'wp-easycart' ); ?></span>
										<?php $this->seg( 'ec_option_sidebar_category_filter_method', self::choices( 'ec_option_sidebar_category_filter_method' ), (string) self::val( 'ec_option_sidebar_category_filter_method' ), __( 'How selections combine across groups', 'wp-easycart' ) ); ?>
									</div>
									<div class="ecpr-sub" data-pr-key="ec_option_sidebar_category_filter_open">
										<span class="ecsd2-label"><?php esc_html_e( 'Groups start', 'wp-easycart' ); ?></span>
										<?php $this->seg( 'ec_option_sidebar_category_filter_open', self::choices( 'ec_option_sidebar_category_filter_open' ), (string) self::val( 'ec_option_sidebar_category_filter_open' ), __( 'Filter groups start', 'wp-easycart' ) ); ?>
									</div>
								</div>
							<?php endif; ?>
							<?php if ( self::on( 'ec_option_store_sidebar_include_pricepoints' ) ) : ?>
								<div class="ecpr-picker-group">
									<span class="ecsd2-label"><?php esc_html_e( 'Price ranges', 'wp-easycart' ); ?></span>
									<?php if ( ! self::lists_ready() ) : ?>
										<?php /* translators: %s: number of price ranges */ ?>
										<p class="ecpr-note"><?php echo esc_html( sprintf( _n( '%s range set up.', '%s ranges set up.', $points, 'wp-easycart' ), number_format_i18n( $points ) ) ); ?></p>
									<?php elseif ( $points > 0 ) : ?>
										<p class="ecpr-note" id="ecpr_prices_line"><?php echo esc_html( self::prices_text() ); ?> <?php echo self::list_button( 'prices', __( 'Change', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?></p>
									<?php else : ?>
										<p class="ecpr-note is-warn" id="ecpr_prices_line"><?php esc_html_e( 'No price ranges yet, so the Price filter is empty.', 'wp-easycart' ); ?> <?php echo self::list_button( 'prices', __( 'Add price ranges', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?></p>
									<?php endif; ?>
								</div>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>
			</section>
			<?php
		}

		/**
		 * 4 Prices: what shoppers see around a price. 6.0.7 ( Matt's review ): every switch beside an example that follows it, and
		 * whether the store has anything it acts on ( volume prices, seasonal and inquiry products, promotions, coupons ).
		 */
		private function print_prices() {
			$sample = self::sample();
			$p      = $sample['first'];
			$price  = $p['list'] > $p['price'] ? $p['price'] : 39;
			$list   = $p['list'] > $p['price'] ? $p['list'] : 59;
			$eu     = class_exists( 'wp_easycart_product_safety' ) && wp_easycart_product_safety::store_in_eu();
			$facts  = self::price_facts();
			$counts = $this->counts();
			$tier   = $facts['tier'] ? $facts['tier'] : array(
				'title' => __( 'Beeswax Candle', 'wp-easycart' ),
				'price' => 12,
				'low'   => 9,
			);
			$promo  = '' !== $facts['promotion'] ? $facts['promotion'] : __( 'Summer sale', 'wp-easycart' );
			$code   = '' !== $facts['coupon'] ? $facts['coupon'] : 'SAVE10';
			$season = '' !== $facts['seasonal_title'] ? $facts['seasonal_title'] : __( 'Holiday Wreath', 'wp-easycart' );
			$ask    = '' !== $facts['inquiry_title'] ? $facts['inquiry_title'] : __( 'Custom Table', 'wp-easycart' );
			$type   = function ( $key ) {
				return add_query_arg( 'filter_6', $key, self::list_url() );
			};
			?>
			<section class="ecsd2-card" id="pr_price" aria-labelledby="pr_price_title">
				<?php $this->card_head( 'pr_price', 'tag', __( 'Prices', 'wp-easycart' ), __( 'What shoppers see around a price. Each example follows its switch.', 'wp-easycart' ) ); ?>
				<div class="ecpr-group" id="pr_price_sale">
					<span class="ecsd2-label"><?php esc_html_e( 'A reduced price', 'wp-easycart' ); ?></span>
					<div class="ecpr-price-demo" aria-hidden="true">
						<span class="ecpr-pp-price"><b><?php echo esc_html( $this->money( $price ) ); ?></b> <s><?php echo esc_html( $this->money( $list ) ); ?></s></span>
						<?php /* translators: 1: amount saved, 2: percent */ ?>
						<span class="ecpr-sp-save" data-pr-part="ec_option_show_card_savings"<?php echo self::on( 'ec_option_show_card_savings' ) ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( __( 'You save %1$s (%2$s%%)', 'wp-easycart' ), $this->money( $list - $price ), number_format_i18n( round( 100 * ( $list - $price ) / $list ) ) ) ); ?></span>
						<?php /* translators: %s: a price */ ?>
						<span class="ecpr-pp-small" data-pr-part="ec_option_show_prior_price"<?php echo self::on( 'ec_option_show_prior_price' ) ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( __( 'Lowest price in the last 30 days: %s', 'wp-easycart' ), $this->money( $price ) ) ); ?></span>
					</div>
					<?php $this->switch_row( 'ec_option_show_card_savings', __( 'Show what shoppers save on store cards', 'wp-easycart' ) ); ?>
					<?php $this->switch_row( 'ec_option_show_prior_price', __( 'Lowest price of the last 30 days under a reduced price', 'wp-easycart' ), $eu ? __( 'EU law asks for it whenever you show a reduced price.', 'wp-easycart' ) : '' ); ?>
				</div>
				<div class="ecpr-group" id="pr_price_cart">
					<span class="ecsd2-label"><?php esc_html_e( 'A line in the cart', 'wp-easycart' ); ?></span>
					<div class="ecpr-cart-demo" aria-hidden="true">
						<span class="ecpr-cart-pic"><?php echo '' !== $p['picture'] ? '<img src="' . esc_url( $p['picture'] ) . '" alt="" loading="lazy" />' : ''; ?></span>
						<span class="ecpr-cart-text"><b><?php echo esc_html( $p['title'] ); ?></b>
							<span class="ecpr-cart-tag" data-pr-part="ec_option_show_promotion_discount_total"<?php echo self::on( 'ec_option_show_promotion_discount_total' ) ? '' : ' hidden'; ?>><?php echo esc_html( $promo ) . ( '' === $facts['promotion'] ? self::example_tag() : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- example_tag() escapes. ?></span>
							<span class="ecpr-cart-tag" data-pr-part="ec_option_show_coupon_discount_total"<?php echo self::on( 'ec_option_show_coupon_discount_total' ) ? '' : ' hidden'; ?>><?php echo esc_html( $code ) . ( '' === $facts['coupon'] ? self::example_tag() : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- example_tag() escapes. ?></span>
							<span class="ecpr-cart-none" data-pr-none="ec_option_show_promotion_discount_total ec_option_show_coupon_discount_total"<?php echo ( self::on( 'ec_option_show_promotion_discount_total' ) || self::on( 'ec_option_show_coupon_discount_total' ) ) ? ' hidden' : ''; ?>><?php esc_html_e( 'No savings shown on the line', 'wp-easycart' ); ?></span>
						</span>
						<span class="ecpr-cart-total"><?php echo esc_html( $this->money( $price ) ); ?></span>
					</div>
					<?php $this->switch_row( 'ec_option_show_promotion_discount_total', __( 'Promotion savings on each cart line', 'wp-easycart' ), '', array(), array( __( 'A line a promotion lowered names the promotion under it.', 'wp-easycart' ), __( 'Promotions still apply; the line doesn’t say which.', 'wp-easycart' ) ) ); ?>
					<?php /* translators: %s: number of promotions */ ?>
					<?php $this->applies( 'ec_option_show_promotion_discount_total', $facts['promotions'] > 0 ? sprintf( _n( 'You have %s promotion.', 'You have %s promotions.', $facts['promotions'], 'wp-easycart' ), number_format_i18n( $facts['promotions'] ) ) : __( 'You have no promotions running, so nothing shows yet.', 'wp-easycart' ), 0 === $facts['promotions'] ); ?>
					<?php $this->switch_row( 'ec_option_show_coupon_discount_total', __( 'Coupon savings on each cart line', 'wp-easycart' ), '', array(), array( __( 'A line a coupon lowered shows the code under it.', 'wp-easycart' ), __( 'Coupons still apply; the line doesn’t say which.', 'wp-easycart' ) ) ); ?>
					<?php /* translators: %s: number of coupons */ ?>
					<?php $this->applies( 'ec_option_show_coupon_discount_total', $facts['coupons'] > 0 ? sprintf( _n( 'You have %s coupon.', 'You have %s coupons.', $facts['coupons'], 'wp-easycart' ), number_format_i18n( $facts['coupons'] ) ) : __( 'You have no coupons, so nothing shows yet.', 'wp-easycart' ), 0 === $facts['coupons'] ); ?>
				</div>
				<div class="ecpr-group" id="pr_price_tiers">
					<span class="ecsd2-label"><?php esc_html_e( 'Volume prices', 'wp-easycart' ); ?></span>
					<div class="ecpr-mini-cards" aria-hidden="true">
						<span class="ecpr-mini-card"><b><?php echo esc_html( $tier['title'] ) . ( $facts['tier'] ? '' : self::example_tag() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- example_tag() escapes. ?></b>
							<?php /* translators: %s: a price */ ?>
							<span class="ecpr-mini-price" data-pr-part="ec_option_tiered_price_format"<?php echo self::on( 'ec_option_tiered_price_format' ) ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( __( 'As low as %s', 'wp-easycart' ), $this->money( $tier['low'] ) ) ); ?></span>
							<span class="ecpr-mini-price" data-pr-part-off="ec_option_tiered_price_format"<?php echo self::on( 'ec_option_tiered_price_format' ) ? ' hidden' : ''; ?>><?php echo esc_html( $this->money( $tier['price'] ) ); ?></span>
						</span>
					</div>
					<?php $this->switch_row( 'ec_option_tiered_price_format', __( '“As low as” for volume prices', 'wp-easycart' ), '', array(), array( __( 'Store cards show the lowest price a bigger quantity gets.', 'wp-easycart' ), __( 'Store cards show the price of one; the lower prices show on the product page.', 'wp-easycart' ) ) ); ?>
					<?php /* translators: %s: number of products */ ?>
					<?php $this->applies( 'ec_option_tiered_price_format', $facts['tiers'] > 0 ? sprintf( _n( '%s product has volume prices.', '%s products have volume prices.', $facts['tiers'], 'wp-easycart' ), number_format_i18n( $facts['tiers'] ) ) : __( 'You have no volume-priced products, so this changes nothing yet. Add them in a product’s Pricing.', 'wp-easycart' ), 0 === $facts['tiers'] ); ?>
				</div>
				<div class="ecpr-group" id="pr_price_hidden">
					<span class="ecsd2-label"><?php esc_html_e( 'Products that aren’t for sale now', 'wp-easycart' ); ?></span>
					<div class="ecpr-mini-cards" aria-hidden="true">
						<span class="ecpr-mini-card"><b><?php echo esc_html( $season ) . ( '' === $facts['seasonal_title'] ? self::example_tag() : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- example_tag() escapes. ?></b>
							<span class="ecpr-mini-price" data-pr-part-off="ec_option_hide_price_seasonal"<?php echo self::on( 'ec_option_hide_price_seasonal' ) ? ' hidden' : ''; ?>><?php echo esc_html( $this->money( '' !== $facts['seasonal_title'] ? $facts['seasonal_price'] : 45 ) ); ?></span>
							<span class="ecpr-mini-hidden" data-pr-part="ec_option_hide_price_seasonal"<?php echo self::on( 'ec_option_hide_price_seasonal' ) ? '' : ' hidden'; ?>><?php esc_html_e( 'No price shown', 'wp-easycart' ); ?></span>
							<span class="ecpr-mini-note"><?php esc_html_e( 'Back next season', 'wp-easycart' ); ?></span>
						</span>
						<span class="ecpr-mini-card"><b><?php echo esc_html( $ask ) . ( '' === $facts['inquiry_title'] ? self::example_tag() : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- example_tag() escapes. ?></b>
							<span class="ecpr-mini-price" data-pr-part-off="ec_option_hide_price_inquiry"<?php echo self::on( 'ec_option_hide_price_inquiry' ) ? ' hidden' : ''; ?>><?php echo esc_html( $this->money( '' !== $facts['inquiry_title'] ? $facts['inquiry_price'] : 250 ) ); ?></span>
							<span class="ecpr-mini-hidden" data-pr-part="ec_option_hide_price_inquiry"<?php echo self::on( 'ec_option_hide_price_inquiry' ) ? '' : ' hidden'; ?>><?php esc_html_e( 'No price shown', 'wp-easycart' ); ?></span>
							<span class="ecpr-demo-btn"><?php esc_html_e( 'Ask about this', 'wp-easycart' ); ?></span>
						</span>
					</div>
					<?php $this->switch_row( 'ec_option_hide_price_seasonal', __( 'Hide prices on seasonal products', 'wp-easycart' ), '', array(), array( __( 'A seasonal product shows its seasonal note without a price.', 'wp-easycart' ), __( 'A seasonal product shows its price beside its seasonal note.', 'wp-easycart' ) ) ); ?>
					<?php /* translators: %s: number of products */ ?>
					<?php $this->applies( 'ec_option_hide_price_seasonal', $counts['seasonal'] > 0 ? sprintf( _n( '%s product is seasonal.', '%s products are seasonal.', $counts['seasonal'], 'wp-easycart' ), number_format_i18n( $counts['seasonal'] ) ) : __( 'You have no seasonal products, so this changes nothing yet.', 'wp-easycart' ), 0 === $counts['seasonal'], $counts['seasonal'] > 0 ? $type( 'seasonal' ) : '', __( 'See them', 'wp-easycart' ) ); ?>
					<?php $this->switch_row( 'ec_option_hide_price_inquiry', __( 'Hide prices on inquiry products', 'wp-easycart' ), '', array(), array( __( 'An inquiry product shows its Ask button without a price.', 'wp-easycart' ), __( 'An inquiry product shows its price above its Ask button.', 'wp-easycart' ) ) ); ?>
					<?php /* translators: %s: number of products */ ?>
					<?php $this->applies( 'ec_option_hide_price_inquiry', $counts['inquiry'] > 0 ? sprintf( _n( '%s product takes inquiries.', '%s products take inquiries.', $counts['inquiry'], 'wp-easycart' ), number_format_i18n( $counts['inquiry'] ) ) : __( 'You have no inquiry products, so this changes nothing yet.', 'wp-easycart' ), 0 === $counts['inquiry'], $counts['inquiry'] > 0 ? $type( 'inquiry' ) : '', __( 'See them', 'wp-easycart' ) ); ?>
				</div>
			</section>
			<?php
		}

		/** 5 Stock. */
		private function print_stock() {
			$counts = $this->counts();
			$units  = self::choices( 'ec_option_tempcart_stock_timeframe' );
			$hide   = '';
			if ( $counts['sold_out'] > 0 ) {
				/* translators: %s: number of products */
				$hide = self::on( 'ec_option_hide_out_of_stock' ) ? sprintf( _n( '%s sold-out product is hidden now.', '%s sold-out products are hidden now.', $counts['sold_out'], 'wp-easycart' ), number_format_i18n( $counts['sold_out'] ) ) : sprintf( _n( '%s sold-out product is listed now.', '%s sold-out products are listed now.', $counts['sold_out'], 'wp-easycart' ), number_format_i18n( $counts['sold_out'] ) );
			}
			/* translators: %s: number of products */
			$line = $counts['tracked'] > 0 ? sprintf( _n( 'For the %s product that counts its stock.', 'For the %s products that count their stock.', $counts['tracked'], 'wp-easycart' ), number_format_i18n( $counts['tracked'] ) ) : __( 'For products that count their stock. None do yet.', 'wp-easycart' );
			?>
			<section class="ecsd2-card" id="pr_stock" aria-labelledby="pr_stock_title">
				<?php $this->card_head( 'pr_stock', 'package', __( 'Stock', 'wp-easycart' ), $line ); ?>
				<div class="ecpr-group">
					<?php $this->switch_row( 'ec_option_show_stock_quantity', __( 'Show how many are left', 'wp-easycart' ), self::on( 'ec_option_show_stock_quantity' ) ? '' : __( 'Off hides stock on every product, whatever its own setting says. Keep it on.', 'wp-easycart' ) ); ?>
					<?php $this->switch_row( 'ec_option_hide_out_of_stock', __( 'Hide sold-out products from lists', 'wp-easycart' ), $hide ); ?>
					<?php $this->switch_row( 'ec_option_cancel_restock', __( 'Put stock back when an order is cancelled', 'wp-easycart' ), __( 'Unless the order has shipped.', 'wp-easycart' ) ); ?>
					<div data-ecsu-key="ec_option_tempcart_stock_hours ec_option_tempcart_stock_timeframe"><?php $this->switch_row( 'ec_option_stock_removed_in_cart', __( 'Hold items while they sit in a cart', 'wp-easycart' ), __( 'For limited stock: the last one can’t be sold twice.', 'wp-easycart' ) ); ?></div>
					<?php if ( self::on( 'ec_option_stock_removed_in_cart' ) ) : ?>
						<div class="ecpr-sub ecpr-sentence" data-pr-key="ec_option_tempcart_stock_hours">
							<label for="pr_hold"><?php esc_html_e( 'Hold an item for', 'wp-easycart' ); ?></label>
							<input type="number" class="ecsd2-input ecpr-num" id="pr_hold" min="1" step="1" data-pr-text="ec_option_tempcart_stock_hours" value="<?php echo esc_attr( (string) self::val( 'ec_option_tempcart_stock_hours' ) ); ?>" />
							<span data-pr-key="ec_option_tempcart_stock_timeframe"><?php $this->seg( 'ec_option_tempcart_stock_timeframe', $units, (string) self::val( 'ec_option_tempcart_stock_timeframe' ), __( 'Reservation unit', 'wp-easycart' ) ); ?></span>
							<span><?php esc_html_e( 'once it’s in a cart.', 'wp-easycart' ); ?></span>
						</div>
					<?php endif; ?>
					<?php $this->switch_row( 'ec_option_enable_inventory_notification', __( 'Back-in-stock emails', 'wp-easycart' ), __( 'Sold-out products get a “Tell me when it’s back” box.', 'wp-easycart' ), array( 'feature' => 'stock_notify' ) ); ?>
				</div>
				<?php if ( null !== self::field( 'ec_option_low_stock_trigger_total' ) ) : ?>
					<div class="ecpr-group" id="pr_stock_alerts">
						<span class="ecsd2-label"><?php esc_html_e( 'Stock alerts', 'wp-easycart' ); ?></span>
						<div class="ecpr-sentence" data-pr-key="ec_option_low_stock_trigger_total">
							<label for="pr_low"><?php esc_html_e( 'An item is low at', 'wp-easycart' ); ?></label>
							<input type="number" class="ecsd2-input ecpr-num" id="pr_low" min="0" step="1" data-pr-text="ec_option_low_stock_trigger_total" value="<?php echo esc_attr( (string) self::val( 'ec_option_low_stock_trigger_total' ) ); ?>" />
							<span><?php esc_html_e( 'left, unless it has its own reorder point.', 'wp-easycart' ); ?></span>
						</div>
						<?php $this->switch_row( 'ec_option_send_low_stock_emails', __( 'Email me when stock runs low', 'wp-easycart' ), __( 'Once an item drops to that number, until it is restocked past it.', 'wp-easycart' ) ); ?>
						<?php $this->switch_row( 'ec_option_send_out_of_stock_emails', __( 'Email me when a product sells out', 'wp-easycart' ), __( 'A whole product or a single option combination.', 'wp-easycart' ) ); ?>
					</div>
				<?php endif; ?>
			</section>
			<?php
		}

		/**
		 * 6 After Add to cart. 6.0.7 ( Matt's review ): the two switches each show what they change ( a store card's button, the
		 * subscription page's quantity ) and say it in words that follow the switch.
		 */
		private function print_after() {
			$counts = $this->counts();
			$page   = self::on( 'ec_option_addtocart_return_to_product' ) ? '1' : '0';
			$list   = self::on( 'ec_option_redirect_add_to_cart' ) ? '1' : '0';
			$sample = self::sample();
			$first  = $sample['first'];
			$qty    = self::on( 'ec_option_product_add_to_cart_enable_quantity' );
			$one    = self::on( 'ec_option_subscription_one_only' );
			$sub    = $this->subscription_sample();
			?>
			<section class="ecsd2-card" id="pr_after" aria-labelledby="pr_after_title">
				<?php $this->card_head( 'pr_after', 'cart', __( 'After Add to cart', 'wp-easycart' ), __( 'Where shoppers land once something is in the cart.', 'wp-easycart' ) ); ?>
				<div class="ecpr-group" data-pr-key="ec_option_addtocart_return_to_product">
					<span class="ecsd2-label"><?php esc_html_e( 'From a product page', 'wp-easycart' ); ?></span>
					<?php
					$this->seg(
						'ec_option_addtocart_return_to_product',
						array(
							'0' => __( 'Go to the cart', 'wp-easycart' ),
							'1' => __( 'Stay on the page', 'wp-easycart' ),
						),
						$page,
						__( 'From a product page', 'wp-easycart' )
					);
					?>
					<span class="ecsd2-help"><?php echo '1' === $page ? esc_html__( 'The page says the item was added, with a link to the cart.', 'wp-easycart' ) : esc_html__( 'Shoppers see their cart at once and check out from there.', 'wp-easycart' ); ?></span>
				</div>
				<div class="ecpr-group" data-pr-key="ec_option_redirect_add_to_cart">
					<span class="ecsd2-label"><?php esc_html_e( 'From the store page', 'wp-easycart' ); ?></span>
					<?php
					$this->seg(
						'ec_option_redirect_add_to_cart',
						array(
							'0' => __( 'Stay on the list', 'wp-easycart' ),
							'1' => __( 'Go to the cart', 'wp-easycart' ),
						),
						$list,
						__( 'From the store page', 'wp-easycart' )
					);
					?>
					<span class="ecsd2-help"><?php echo '1' === $list ? esc_html__( 'Good when most orders are one item.', 'wp-easycart' ) : esc_html__( 'The button says Added and shoppers keep browsing.', 'wp-easycart' ); ?></span>
				</div>
				<div class="ecpr-group" id="pr_after_qty">
					<span class="ecsd2-label"><?php esc_html_e( 'Buying more than one', 'wp-easycart' ); ?></span>
					<div class="ecpr-example-row" aria-hidden="true">
						<span class="ecpr-mini-card"><b><?php echo esc_html( $first['title'] ); ?></b><span class="ecpr-mini-price"><?php echo esc_html( $this->money( $first['price'] ) ); ?></span>
							<span class="ecpr-mini-buy"><span class="ecpr-qty" data-pr-part="ec_option_product_add_to_cart_enable_quantity"<?php echo $qty ? '' : ' hidden'; ?>><i>−</i><b>2</b><i>+</i></span><span class="ecpr-demo-btn"><?php esc_html_e( 'Add to cart', 'wp-easycart' ); ?></span></span>
						</span>
					</div>
					<?php $this->switch_row( 'ec_option_product_add_to_cart_enable_quantity', __( 'A quantity box beside list buttons', 'wp-easycart' ), '', array(), array( __( 'Store cards have a quantity box, so shoppers add several at once without opening the product.', 'wp-easycart' ), __( 'Store cards add one at a time. Shoppers change the quantity on the product page or in the cart.', 'wp-easycart' ) ) ); ?>
					<div class="ecpr-example-row" aria-hidden="true">
						<span class="ecpr-mini-card is-wide"><b><?php echo esc_html( $sub['title'] ); ?></b><span class="ecpr-mini-price"><?php echo esc_html( $sub['price'] ); ?></span>
							<span class="ecpr-mini-line" data-pr-part-off="ec_option_subscription_one_only"<?php echo $one ? ' hidden' : ''; ?>><?php esc_html_e( 'Quantity', 'wp-easycart' ); ?> <span class="ecpr-qty"><i>−</i><b>3</b><i>+</i></span></span>
							<span class="ecpr-mini-line" data-pr-part="ec_option_subscription_one_only"<?php echo $one ? '' : ' hidden'; ?>><?php esc_html_e( 'One per checkout', 'wp-easycart' ); ?></span>
							<span class="ecpr-demo-btn"><?php esc_html_e( 'Sign up', 'wp-easycart' ); ?></span>
						</span>
					</div>
					<?php $this->switch_row( 'ec_option_subscription_one_only', __( 'One subscription per purchase', 'wp-easycart' ), '', array(), array( __( 'The subscription page has no quantity: each checkout starts one subscription. Plans priced per seat still ask how many.', 'wp-easycart' ), __( 'The subscription page has a quantity, so a shopper can buy several of one plan at once, such as three memberships.', 'wp-easycart' ) ) ); ?>
					<?php /* translators: %s: number of products */ ?>
					<?php $this->applies( 'ec_option_subscription_one_only', $counts['subscriptions'] > 0 ? sprintf( _n( 'You sell %s subscription product.', 'You sell %s subscription products.', $counts['subscriptions'], 'wp-easycart' ), number_format_i18n( $counts['subscriptions'] ) ) : __( 'You sell no subscriptions yet, so this changes nothing for now.', 'wp-easycart' ), 0 === $counts['subscriptions'] ); ?>
				</div>
			</section>
			<?php
		}

		/** 7 Reviews: an example review that follows the switches, and what a signed-out shopper sees in place of the form. */
		private function print_reviews() {
			$counts  = $this->counts();
			$review  = self::review_sample();
			$login   = self::on( 'ec_option_customer_review_require_login' );
			$name    = self::on( 'ec_option_customer_review_show_user_name' );
			$sign_in = function_exists( 'wp_easycart_language' ) ? trim( wp_strip_all_tags( (string) wp_easycart_language()->get_text( 'customer_review', 'product_details_review_log_in_first' ) ) ) : '';
			$write   = function_exists( 'wp_easycart_language' ) ? trim( wp_strip_all_tags( (string) wp_easycart_language()->get_text( 'customer_review', 'product_details_your_review_submit' ) ) ) : '';
			/* translators: %s: number of products */
			$line = $counts['reviews'] > 0 ? sprintf( _n( 'On for %s product. Each product turns them on or off in its editor.', 'On for %s products. Each product turns them on or off in its editor.', $counts['reviews'], 'wp-easycart' ), number_format_i18n( $counts['reviews'] ) ) : __( 'No product takes reviews yet. Turn them on in each product’s editor.', 'wp-easycart' );
			?>
			<section class="ecsd2-card" id="pr_reviews" aria-labelledby="pr_reviews_title">
				<?php $this->card_head( 'pr_reviews', 'star', __( 'Reviews', 'wp-easycart' ), $line ); ?>
				<div class="ecpr-review-demo" aria-hidden="true">
					<span class="ecpr-review">
						<span class="ecpr-review-top"><span class="ecpr-stars"><?php echo esc_html( str_repeat( '★', $review['rating'] ) . str_repeat( '☆', 5 - $review['rating'] ) ); ?></span><b><?php echo esc_html( $review['title'] ); ?></b></span>
						<span class="ecpr-review-name" data-pr-part="ec_option_customer_review_show_user_name"<?php echo $name ? '' : ' hidden'; ?>><?php echo esc_html( $review['name'] ); ?></span>
						<span class="ecpr-review-text"><?php echo esc_html( $review['text'] ); ?></span>
					</span>
					<span class="ecpr-review-form">
						<span class="ecpr-review-who"><?php esc_html_e( 'A signed-out shopper sees:', 'wp-easycart' ); ?></span>
						<span class="ecpr-review-signin" data-pr-part="ec_option_customer_review_require_login"<?php echo $login ? '' : ' hidden'; ?>><?php echo esc_html( '' !== $sign_in ? $sign_in : __( 'Please sign in or create an account to submit a review for this product.', 'wp-easycart' ) ); ?></span>
						<span class="ecpr-review-fields" data-pr-part-off="ec_option_customer_review_require_login"<?php echo $login ? ' hidden' : ''; ?>><i><?php esc_html_e( 'Title', 'wp-easycart' ); ?></i><i class="is-stars">☆☆☆☆☆</i><i class="is-text"><?php esc_html_e( 'Your review', 'wp-easycart' ); ?></i><span class="ecpr-demo-btn"><?php echo esc_html( '' !== $write ? $write : __( 'Submit Review', 'wp-easycart' ) ); ?></span></span>
					</span>
				</div>
				<div class="ecpr-group">
					<?php $this->switch_row( 'ec_option_customer_review_require_login', __( 'Only signed-in shoppers can review', 'wp-easycart' ), '', array(), array( __( 'Shoppers sign in before they can write one. Cuts spam; fewer reviews come in.', 'wp-easycart' ), __( 'Anyone can write one, signed in or not. More reviews, and more spam to turn away.', 'wp-easycart' ) ) ); ?>
					<?php $this->switch_row( 'ec_option_customer_review_show_user_name', __( 'Show the reviewer’s name', 'wp-easycart' ), '', array(), array( __( 'Each review shows the name its writer gave.', 'wp-easycart' ), __( 'Reviews show without a name.', 'wp-easycart' ) ) ); ?>
					<?php $this->switch_row( 'ec_option_customer_review_notification', __( 'Email me when a review comes in', 'wp-easycart' ), __( 'So you can approve it.', 'wp-easycart' ) ); ?>
				</div>
				<p class="ecpr-note"><?php esc_html_e( 'Ask buyers for a review after delivery:', 'wp-easycart' ); ?> <a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-products&subpage=reviews&tab=requests' ) ); ?>"><?php esc_html_e( 'Review requests', 'wp-easycart' ); ?></a></p>
			</section>
			<?php
		}

		/** 8 Search. */
		private function print_search() {
			$fields = array(
				'ec_option_search_title'             => __( 'Titles', 'wp-easycart' ),
				'ec_option_search_model_number'      => __( 'Model numbers', 'wp-easycart' ),
				'ec_option_search_manufacturer'      => __( 'Manufacturers', 'wp-easycart' ),
				'ec_option_search_description'       => __( 'Descriptions', 'wp-easycart' ),
				'ec_option_search_short_description' => __( 'Short descriptions', 'wp-easycart' ),
				'ec_option_search_menu'              => __( 'Store menu names', 'wp-easycart' ),
			);
			$on     = array();
			foreach ( $fields as $key => $label ) {
				if ( self::on( $key ) ) {
					$on[] = function_exists( 'mb_strtolower' ) ? mb_strtolower( $label ) : strtolower( $label );
				}
			}
			$any = self::on( 'ec_option_search_by_or' ) ? '1' : '0';
			if ( ! $on ) {
				$example = __( 'Every search field is off, so no search finds a product.', 'wp-easycart' );
			} else {
				/* translators: 1: fields, such as titles and model numbers, 2: "every word" or "any word" */
				$example = sprintf( __( 'A search for “linen apron” finds products whose %1$s have %2$s.', 'wp-easycart' ), $this->join( $on ), '1' === $any ? __( 'either word', 'wp-easycart' ) : __( 'both words', 'wp-easycart' ) );
			}
			?>
			<section class="ecsd2-card" id="pr_search" aria-labelledby="pr_search_title">
				<?php $this->card_head( 'pr_search', 'search', __( 'Search', 'wp-easycart' ), __( 'What a shopper’s search looks at.', 'wp-easycart' ) ); ?>
				<div class="ecpr-row">
					<div class="ecpr-group" data-pr-key="ec_option_search_title">
						<span class="ecsd2-label" id="pr_search_label"><?php esc_html_e( 'Search looks at', 'wp-easycart' ); ?></span>
						<div class="ecpr-chips" role="group" aria-labelledby="pr_search_label">
							<?php foreach ( $fields as $key => $label ) : ?>
								<?php $this->chip( $key, $label ); ?>
							<?php endforeach; ?>
						</div>
					</div>
					<div class="ecpr-group" data-pr-key="ec_option_search_by_or">
						<span class="ecsd2-label"><?php esc_html_e( 'With two words or more, a product needs', 'wp-easycart' ); ?></span>
						<?php
						$this->seg(
							'ec_option_search_by_or',
							array(
								'0' => __( 'Every word', 'wp-easycart' ),
								'1' => __( 'Any word', 'wp-easycart' ),
							),
							$any,
							__( 'Search words', 'wp-easycart' )
						);
						?>
					</div>
				</div>
				<p class="ecpr-example<?php echo $on ? '' : ' is-bad'; ?>"><?php echo esc_html( $example ); ?></p>
				<?php $this->switch_row( 'ec_option_use_live_search', __( 'Show results while typing', 'wp-easycart' ), __( 'In the search widget: matching products appear as the shopper types.', 'wp-easycart' ) ); ?>
			</section>
			<?php
		}

		/** 9 Inquiry form protection: three levels, every number under Customize. */
		private function print_inquiry() {
			$counts = $this->counts();
			$level  = self::inquiry_level();
			$levels = array(
				'off'      => array( __( 'Off', 'wp-easycart' ), __( 'Every inquiry is emailed to you.', 'wp-easycart' ) ),
				'standard' => array( __( 'Standard', 'wp-easycart' ), __( 'Stops bots and floods of messages. Recommended.', 'wp-easycart' ) ),
				'strict'   => array( __( 'Strict', 'wp-easycart' ), __( 'Signed-in shoppers only, no links in messages.', 'wp-easycart' ) ),
			);
			if ( 'custom' === $level ) {
				$levels['custom'] = array( __( 'Custom', 'wp-easycart' ), __( 'Your own limits, under Customize.', 'wp-easycart' ) );
			}
			$rows  = array(
				'ec_option_inquiry_honeypot'        => array( __( 'Hidden trap field for bots', 'wp-easycart' ), 'switch', '' ),
				'ec_option_inquiry_min_seconds'     => array( __( 'Fastest a person can send the form', 'wp-easycart' ), 'number', __( 'seconds', 'wp-easycart' ) ),
				'ec_option_inquiry_rate_limit'      => array( __( 'Limit how often one visitor sends', 'wp-easycart' ), 'switch', '' ),
				'ec_option_inquiry_max_per_ip'      => array( __( 'From one internet address, an hour', 'wp-easycart' ), 'number', '' ),
				'ec_option_inquiry_max_per_email'   => array( __( 'From one email address, an hour', 'wp-easycart' ), 'number', '' ),
				'ec_option_inquiry_max_per_product' => array( __( 'About one product, an hour', 'wp-easycart' ), 'number', '' ),
				'ec_option_inquiry_require_login'   => array( __( 'Shopper must be signed in', 'wp-easycart' ), 'switch', '' ),
				'ec_option_inquiry_content_checks'  => array( __( 'Check the message for spam', 'wp-easycart' ), 'switch', '' ),
				'ec_option_inquiry_max_length'      => array( __( 'Longest message', 'wp-easycart' ), 'number', __( 'characters', 'wp-easycart' ) ),
				'ec_option_inquiry_max_links'       => array( __( 'Links allowed in a message', 'wp-easycart' ), 'number', '' ),
			);
			$cell  = function ( $level_key, $key, $kind ) {
				if ( ! isset( self::INQUIRY[ $level_key ][ $key ] ) ) {
					return '—';
				}
				$value = self::INQUIRY[ $level_key ][ $key ];
				if ( 'switch' === $kind ) {
					return $value ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' );
				}
				return number_format_i18n( $value );
			};
			$quiet = 0 === $counts['inquiry'];
			?>
			<section class="ecsd2-card" id="pr_inquiry" aria-labelledby="pr_inquiry_title">
				<?php $this->card_head( 'pr_inquiry', 'shield', __( 'Inquiry form protection', 'wp-easycart' ), __( 'Keeps spam out of the “Ask about this product” form.', 'wp-easycart' ) ); ?>
				<?php if ( $quiet ) : ?>
					<p class="ecpr-note"><?php esc_html_e( 'No product asks for inquiries yet, so nothing here is in use. A product takes inquiries when its type is Inquiry.', 'wp-easycart' ); ?></p>
				<?php endif; ?>
				<details class="ecpr-fold" id="pr_inquiry_fold" data-pr-keep<?php echo $quiet ? '' : ' open'; ?>>
					<summary><?php echo $quiet ? esc_html__( 'Show the levels', 'wp-easycart' ) : esc_html__( 'Protection level', 'wp-easycart' ); ?></summary>
					<div class="ecpr-tiles ecpr-tiles-small" role="radiogroup" aria-label="<?php esc_attr_e( 'Protection level', 'wp-easycart' ); ?>">
						<?php foreach ( $levels as $value => $words ) : ?>
							<?php $is = $value === $level; ?>
							<button type="button" role="radio" class="ecpr-tile<?php echo $is ? ' is-on' : ''; ?>" id="pr_inq_<?php echo esc_attr( $value ); ?>" aria-checked="<?php echo $is ? 'true' : 'false'; ?>" tabindex="<?php echo $is ? '0' : '-1'; ?>"<?php echo 'custom' === $value ? ' data-pr-custom="1"' : ' data-pr-do="inquiry" data-pr-set="" data-pr-value="' . esc_attr( $value ) . '"'; ?>>
								<span class="ecsd2-radio" aria-hidden="true"></span><span class="ecpr-tile-body"><b><?php echo esc_html( $words[0] ); ?></b><span><?php echo esc_html( $words[1] ); ?></span></span>
								<?php if ( $is ) : ?><em class="ecsd2-preset-on"><?php esc_html_e( 'Selected', 'wp-easycart' ); ?></em><?php endif; ?>
							</button>
						<?php endforeach; ?>
					</div>
					<details class="ecpr-fold ecpr-custom" id="pr_inquiry_custom" data-pr-keep<?php echo 'custom' === $level ? ' open' : ''; ?>>
						<summary><?php esc_html_e( 'Customize the limits', 'wp-easycart' ); ?></summary>
						<p class="ecpr-note"><?php esc_html_e( 'Change one and the level reads Custom. 0 means no limit.', 'wp-easycart' ); ?></p>
						<div class="ecpr-table-wrap">
							<table class="ecpr-table">
								<thead><tr><th scope="col"><?php esc_html_e( 'Check', 'wp-easycart' ); ?></th><th scope="col"><?php esc_html_e( 'Standard', 'wp-easycart' ); ?></th><th scope="col"><?php esc_html_e( 'Strict', 'wp-easycart' ); ?></th><th scope="col"><?php esc_html_e( 'Your store', 'wp-easycart' ); ?></th></tr></thead>
								<tbody>
									<?php foreach ( $rows as $key => $row ) : ?>
										<tr data-pr-key="<?php echo esc_attr( $key ); ?>">
											<th scope="row"><?php echo esc_html( $row[0] ); ?></th>
											<td><?php echo esc_html( $cell( 'standard', $key, $row[1] ) ); ?></td>
											<td><?php echo esc_html( $cell( 'strict', $key, $row[1] ) ); ?></td>
											<td>
												<?php if ( 'switch' === $row[1] ) : ?>
													<?php $is = self::on( $key ); ?>
													<label class="ecst-toggle<?php echo $is ? ' is-on' : ''; ?>"><input type="checkbox" role="switch" id="pr_sw_<?php echo esc_attr( $key ); ?>" data-pr-switch="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $row[0] ); ?>"<?php checked( $is ); ?>><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>
												<?php else : ?>
													<?php $f = self::field( $key ); ?>
													<span class="ecpr-num-wrap"><input type="number" class="ecsd2-input ecpr-num" id="pr_num_<?php echo esc_attr( $key ); ?>" data-pr-text="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $row[0] ); ?>" min="<?php echo esc_attr( (string) ( ( $f && null !== $f['min'] ) ? $f['min'] : 0 ) ); ?>"<?php echo ( $f && null !== $f['max'] ) ? ' max="' . esc_attr( (string) $f['max'] ) . '"' : ''; ?> step="1" value="<?php echo esc_attr( (string) self::val( $key ) ); ?>" /><?php echo '' !== $row[2] ? ' <span>' . esc_html( $row[2] ) . '</span>' : ''; ?></span>
												<?php endif; ?>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						<label class="ecsd2-field" data-pr-key="ec_option_inquiry_blocklist"><span class="ecsd2-label"><?php esc_html_e( 'Blocked words and addresses', 'wp-easycart' ); ?> <em class="ecsd2-opt"><?php esc_html_e( 'Kept whatever the level', 'wp-easycart' ); ?></em></span><textarea class="ecsd2-input" id="pr_blocklist" rows="3" data-pr-text="ec_option_inquiry_blocklist" placeholder="<?php echo esc_attr( "casino\nseo-services\nexample-spam.ru" ); ?>"><?php echo esc_textarea( (string) self::val( 'ec_option_inquiry_blocklist' ) ); ?></textarea><span class="ecsd2-help"><?php esc_html_e( 'One a line. An inquiry whose name, email or message has one of them is refused.', 'wp-easycart' ); ?></span></label>
					</details>
				</details>
			</section>
			<?php
		}

		/** A question a choice asks first ( data-pr-confirm on a [data-pr-do] button ); Who can shop has its own dialog. */
		private function print_confirm() {
			?>
			<dialog class="ecsu-dialog ecpr-confirm" id="pr_confirm" aria-labelledby="pr_confirm_title" aria-describedby="pr_confirm_text">
				<div class="ecsu-dialog-head"><h2 id="pr_confirm_title"></h2><button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>"><span aria-hidden="true">×</span></button></div>
				<div class="ecsu-dialog-body">
					<p class="ecsu-dialog-intro" id="pr_confirm_text"></p>
					<div class="ecsu-dialog-foot"><button type="button" class="ecv2-btn" data-ecsu-dialog-close><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button><button type="button" class="ecv2-btn ecv2-btn-primary" id="pr_confirm_ok"><?php esc_html_e( 'Continue', 'wp-easycart' ); ?></button></div>
				</div>
			</dialog>
			<?php
		}

		/* ---- Saving ---- */

		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_products', array( __CLASS__, 'ajax' ) );
			add_action( 'admin_post_wp_easycart_setup_products_fix', array( __CLASS__, 'fix' ) );
		}

		/** Writes several settings; the first refusal stops ( '' or the warnings joined, or WP_Error ). */
		private static function save_many( $values ) {
			$warn = array();
			foreach ( $values as $key => $value ) {
				$done = self::save_field( self::PAGE, $key, $value );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				if ( '' !== $done ) {
					$warn[] = $done;
				}
			}
			return implode( ' ', array_unique( $warn ) );
		}

		/** The roles posted ( a JSON list ), only those the store has. */
		private static function posted_roles() {
			$raw   = isset( $_POST['roles'] ) ? json_decode( wp_unslash( $_POST['roles'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- a JSON list, each role checked against the store's roles below; ecv2_setup_guard() runs first.
			$known = function_exists( 'wp_easycart_settings_products_role_options' ) ? array_map( 'strval', array_keys( wp_easycart_settings_products_role_options() ) ) : array();
			$roles = array();
			foreach ( (array) $raw as $role ) {
				$role = sanitize_text_field( (string) $role );
				if ( '0' !== $role && in_array( $role, $known, true ) && ! in_array( $role, $roles, true ) ) {
					$roles[] = $role;
				}
			}
			return $roles;
		}

		/**
		 * One change from a card.
		 *
		 * @param string $do      What to do.
		 * @param string $value   Its value.
		 * @param string $message What the answer says ( changed in place ).
		 * @param array  $extra   More for the answer ( changed in place ).
		 * @return string|WP_Error
		 */
		private static function apply( $do, $value, &$message, &$extra ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() ( AJAX ) or check_admin_referer() ( fix ) runs first.
			switch ( $do ) {
				case 'set':
					$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
					if ( isset( self::ELSEWHERE[ $key ] ) ) {
						return self::save_field( self::ELSEWHERE[ $key ], $key, $value );
					}
					if ( ! in_array( $key, self::DRAWN, true ) ) {
						return new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
					}
					if ( 'ec_option_inquiry_blocklist' === $key || 'ec_option_product_sections_shipping_note' === $key ) {
						$value = isset( $_POST['value'] ) ? sanitize_textarea_field( wp_unslash( $_POST['value'] ) ) : '';
					} elseif ( 'ec_option_product_image_default' === $key ) {
						$value = isset( $_POST['value'] ) ? esc_url_raw( wp_unslash( $_POST['value'] ) ) : '';
					}
					return self::save_field( self::PAGE, $key, $value );
				case 'who':
					if ( 'all' === $value ) {
						return self::save_many(
							array(
								'ec_option_display_as_catalog' => '0',
								'ec_option_restrict_store'     => '0',
							)
						);
					}
					if ( 'catalog' === $value ) {
						$message = __( 'Catalog only: shoppers can browse but not buy.', 'wp-easycart' );
						return self::save_many( array( 'ec_option_display_as_catalog' => '1' ) );
					}
					if ( 'roles' === $value ) {
						$roles = self::posted_roles();
						if ( ! $roles ) {
							return new WP_Error( 'wp_easycart_setup_roles', __( 'Pick at least one role.', 'wp-easycart' ) );
						}
						return self::save_many(
							array(
								'ec_option_display_as_catalog' => '0',
								'ec_option_restrict_store'     => implode( '***', $roles ),
							)
						);
					}
					return new WP_Error( 'wp_easycart_setup_value', __( 'That isn’t one of the choices.', 'wp-easycart' ) );
				case 'roles':
					$roles = self::posted_roles();
					if ( ! $roles && ! self::on( 'ec_option_display_as_catalog' ) ) {
						return new WP_Error( 'wp_easycart_setup_roles', __( 'Pick at least one role, or choose Everyone can buy.', 'wp-easycart' ) );
					}
					return self::save_many( array( 'ec_option_restrict_store' => $roles ? implode( '***', $roles ) : '0' ) );
				case 'sidebar':
					if ( 'off' === $value ) {
						return self::save_many( array( 'ec_option_show_store_sidebar' => '0' ) );
					}
					if ( ! in_array( $value, array( 'left', 'right', 'slide-left', 'slide-right' ), true ) ) {
						return new WP_Error( 'wp_easycart_setup_value', __( 'That isn’t one of the choices.', 'wp-easycart' ) );
					}
					if ( 'slide-left' === $value && 'slide-right' === (string) self::val( 'ec_option_store_sidebar_position' ) ) {
						$value = 'slide-right';
					}
					return self::save_many(
						array(
							'ec_option_show_store_sidebar'     => '1',
							'ec_option_store_sidebar_position' => $value,
						)
					);
				case 'inquiry':
					if ( ! isset( self::INQUIRY[ $value ] ) ) {
						return new WP_Error( 'wp_easycart_setup_value', __( 'That isn’t one of the choices.', 'wp-easycart' ) );
					}
					$names = array(
						'off'      => __( 'Off', 'wp-easycart' ),
						'standard' => __( 'Standard', 'wp-easycart' ),
						'strict'   => __( 'Strict', 'wp-easycart' ),
					);
					/* translators: %s: Off, Standard or Strict */
					$message = sprintf( __( 'Inquiry protection: %s.', 'wp-easycart' ), $names[ $value ] );
					return self::save_many( array_map( 'strval', self::INQUIRY[ $value ] ) );
				case 'sections':
					// 6.0.9: the product sections in order ( a JSON list of key, on, label, icon; wp_easycart_product_sections::clean_list() keeps what is allowed ).
					$rows = isset( $_POST['sections'] ) ? json_decode( wp_unslash( $_POST['sections'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, cleaned field by field in clean_list().
					if ( ! is_array( $rows ) || ! class_exists( 'wp_easycart_product_sections' ) ) {
						return new WP_Error( 'wp_easycart_setup_value', __( 'That isn’t one of the choices.', 'wp-easycart' ) );
					}
					wp_easycart_product_sections::forget();
					return self::save_field( self::PAGE, 'ec_option_product_sections', wp_easycart_product_sections::clean_list( $rows ) );
				case 'own_save':
					// 6.0.9 ( P2 ): a section of the store's own, new or changed ( a JSON object; cleaned in save_own() ).
					$raw = isset( $_POST['own'] ) ? json_decode( wp_unslash( $_POST['own'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, cleaned field by field in wp_easycart_product_sections::clean_own().
					if ( ! is_array( $raw ) || ! class_exists( 'wp_easycart_product_sections' ) ) {
						return new WP_Error( 'wp_easycart_setup_value', __( 'That isn’t one of the choices.', 'wp-easycart' ) );
					}
					return self::save_own( $raw, $message, $extra );
				case 'own_remove':
					return class_exists( 'wp_easycart_product_sections' ) ? self::remove_own( $value, $message ) : new WP_Error( 'wp_easycart_setup_value', __( 'That isn’t one of the choices.', 'wp-easycart' ) );
				case 'retired_share':
					$message = __( 'Links to closed services are off.', 'wp-easycart' );
					return self::save_many( array_fill_keys( array_keys( self::RETIRED_SHARE ), '0' ) );
				case 'sold_out':
					$message = __( 'Sold-out products are hidden from lists.', 'wp-easycart' );
					return self::save_many( array( 'ec_option_hide_out_of_stock' => '1' ) );
				case 'find':
					$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
					if ( ! in_array( $kind, array( 'categories', 'manufacturers', 'options' ), true ) || ! function_exists( 'wp_easycart_settings_products_picker_search' ) ) {
						return new WP_Error( 'wp_easycart_setup_value', __( 'Nothing to search.', 'wp-easycart' ) );
					}
					$extra['rows'] = array_values( (array) wp_easycart_settings_products_picker_search( $kind, $value, 20 ) );
					$message       = '';
					return '';
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			return new WP_Error( 'wp_easycart_setup_do', __( 'Nothing to do.', 'wp-easycart' ) );
		}

		/**
		 * Saves a section of the store's own ( 6.0.9, P2 ): a new one only while wp_easycart_product_sections::can_add(), some
		 * categories only with WP EasyCart PRO's targeting ( a section that already had them keeps them ). A new section joins the
		 * list before Customer reviews. Both options are noted for Recent changes ( Undo puts them back together ).
		 *
		 * @param array  $raw     id ( '' = new ), title, source, text, page, categories.
		 * @param string $message What the answer says ( changed in place ).
		 * @param array  $extra   More for the answer ( changed in place ).
		 * @return string|WP_Error
		 */
		private static function save_own( $raw, &$message, &$extra ) {
			wp_easycart_product_sections::forget();
			$id  = isset( $raw['id'] ) ? sanitize_key( (string) $raw['id'] ) : '';
			$old = '' !== $id ? wp_easycart_product_sections::own_section( $id ) : null;
			if ( '' !== $id && ! $old ) {
				return new WP_Error( 'wp_easycart_setup_value', __( 'That section is gone. Reload the page.', 'wp-easycart' ) );
			}
			if ( ! $old && ! wp_easycart_product_sections::can_add() ) {
				$feature = __( 'More sections of your own', 'wp-easycart' );
				return new WP_Error( 'wp_easycart_setup_locked', class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::requires_text( $feature ) : __( 'Your plan has one section of your own.', 'wp-easycart' ) );
			}
			$raw['id'] = $old ? $old['id'] : wp_easycart_product_sections::next_own_id();
			$clean     = wp_easycart_product_sections::clean_own( array( $raw ) );
			$row       = isset( $clean[0] ) ? $clean[0] : null;
			if ( ! $row || '' === $row['title'] ) {
				return new WP_Error( 'wp_easycart_setup_title', __( 'Give the section a name.', 'wp-easycart' ) );
			}
			if ( 'page' === $row['source'] ) {
				$post = $row['page'] ? get_post( $row['page'] ) : null;
				if ( ! $post || 'publish' !== $post->post_status ) {
					return new WP_Error( 'wp_easycart_setup_page', __( 'Pick a published page.', 'wp-easycart' ) );
				}
			} elseif ( '' === trim( wp_strip_all_tags( $row['text'] ) ) && false === stripos( $row['text'], '<img' ) ) {
				return new WP_Error( 'wp_easycart_setup_text', __( 'Write what the section says, or pick a page.', 'wp-easycart' ) );
			}
			if ( $row['categories'] && function_exists( 'wp_easycart_settings_products_picker_lookup' ) ) {
				$row['categories'] = array_map( 'intval', wp_list_pluck( (array) wp_easycart_settings_products_picker_lookup( 'categories', $row['categories'] ), 'value' ) );
				if ( ! $row['categories'] ) {
					return new WP_Error( 'wp_easycart_setup_categories', __( 'Pick at least one category.', 'wp-easycart' ) );
				}
			}
			if ( $row['categories'] && ! wp_easycart_product_sections::targeting() ) {
				$before = $old ? $old['categories'] : array();
				$now    = $row['categories'];
				sort( $before );
				sort( $now );
				if ( $before !== $now ) {
					$feature = __( 'A section for some categories', 'wp-easycart' );
					return new WP_Error( 'wp_easycart_setup_locked', class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::requires_text( $feature ) : __( 'A section for some categories needs Pro.', 'wp-easycart' ) );
				}
			}
			$all  = array();
			$done = false;
			foreach ( wp_easycart_product_sections::own() as $one ) {
				if ( $one['id'] === $row['id'] ) {
					$all[] = $row;
					$done  = true;
				} else {
					$all[] = $one;
				}
			}
			if ( ! $done ) {
				$all[] = $row;
			}
			if ( false === get_option( wp_easycart_product_sections::OWN_OPTION, false ) ) {
				add_option( wp_easycart_product_sections::OWN_OPTION, '', '', false );
			}
			$saved = self::save_field( self::PAGE, wp_easycart_product_sections::OWN_OPTION, $all );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			wp_easycart_product_sections::forget();
			if ( ! $old ) {
				$list = self::save_field( self::PAGE, 'ec_option_product_sections', self::stored_list() );
				if ( is_wp_error( $list ) ) {
					return $list;
				}
			}
			wp_easycart_product_sections::forget();
			/* translators: %s: a section's name */
			$message       = sprintf( $old ? __( '“%s” saved.', 'wp-easycart' ) : __( '“%s” added.', 'wp-easycart' ), $row['title'] );
			$extra['own']  = $row['id'];
			$extra['focus'] = 'pr_pd_' . sanitize_html_class( $row['id'] ) . '_edit';
			return '';
		}

		/**
		 * Removes a section of the store's own, and its row from the list.
		 *
		 * @param string $id      own-<n>.
		 * @param string $message What the answer says ( changed in place ).
		 * @return string|WP_Error
		 */
		private static function remove_own( $id, &$message ) {
			wp_easycart_product_sections::forget();
			$old = wp_easycart_product_sections::own_section( sanitize_key( (string) $id ) );
			if ( ! $old ) {
				return new WP_Error( 'wp_easycart_setup_value', __( 'That section is gone. Reload the page.', 'wp-easycart' ) );
			}
			$all = array();
			foreach ( wp_easycart_product_sections::own() as $one ) {
				if ( $one['id'] !== $old['id'] ) {
					$all[] = $one;
				}
			}
			$saved = self::save_field( self::PAGE, wp_easycart_product_sections::OWN_OPTION, $all );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			wp_easycart_product_sections::forget();
			$list = self::save_field( self::PAGE, 'ec_option_product_sections', self::stored_list() );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			wp_easycart_product_sections::forget();
			/* translators: %s: a section's name */
			$message = sprintf( __( '“%s” removed.', 'wp-easycart' ), $old['title'] );
			return '';
		}

		/** The sections' list as stored, cleaned ( never what a filter adds ): the defaults while it was never saved. */
		private static function stored_list() {
			$saved = get_option( 'ec_option_product_sections', '' );
			return wp_easycart_product_sections::clean_list( ( '' === $saved || false === $saved || null === $saved ) ? wp_easycart_product_sections::defaults() : $saved );
		}

		/** AJAX ecv2_setup_products. */
		public static function ajax() {
			ecv2_setup_guard();
			self::declaration();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() checks the nonce and capability above.
			$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$message = __( 'Saved.', 'wp-easycart' );
			$extra   = array();
			$done    = self::apply( $do, $value, $message, $extra );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::commit( 'setup-products' );
			}
			if ( is_wp_error( $done ) ) {
				wp_send_json_error( array( 'message' => $done->get_error_message() ) );
			}
			if ( is_string( $done ) && '' !== $done ) {
				$extra['warning'] = $done;
			}
			wp_send_json_success( array_merge( array( 'message' => $message ), $extra ) );
		}

		/** A Worth a look fix ( admin-post with a nonce ): does it, then back to this page. */
		public static function fix() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_settings' ) ) {
				wp_die( esc_html__( 'Permission denied.', 'wp-easycart' ) );
			}
			$fix = isset( $_GET['fix'] ) ? sanitize_key( wp_unslash( $_GET['fix'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is named for the fix and checked on the next line.
			check_admin_referer( 'wp-easycart-setup-products-fix-' . $fix );
			self::declaration();
			$message = '';
			$extra   = array();
			$done    = in_array( $fix, array( 'sold_out', 'retired_share' ), true ) ? self::apply( $fix, '', $message, $extra ) : new WP_Error( 'wp_easycart_setup_do', __( 'Nothing to do.', 'wp-easycart' ) );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::commit( 'setup-products' );
			}
			wp_safe_redirect( add_query_arg( 'pr_done', is_wp_error( $done ) ? 'failed' : $fix, admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE ) ) );
			exit;
		}
	}

	wp_easycart_admin_setup_products::init();

endif;
