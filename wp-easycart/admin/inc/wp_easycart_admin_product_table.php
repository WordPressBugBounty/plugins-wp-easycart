<?php
/**
 * WP EasyCart Admin Product Table V2
 *
 * Extends wp_easycart_admin_table_v2 with product-specific features.
 *
 * @since 5.x.x
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* 6.0.4: the Product type filter reads the editor's types. */
include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_product_types.php' );

if ( ! class_exists( 'wp_easycart_admin_product_table' ) ) :

	class wp_easycart_admin_product_table extends wp_easycart_admin_table_v2 {

		/**
		 * Deprecated in 6.0.0: the Low stock stat, filters and badge now use the one
		 * store-wide setting ( wp_easycart_low_stock_threshold(), inc/classes/core/ec_stock.php ).
		 * Kept so any third-party reference keeps resolving.
		 *
		 * @deprecated 6.0.0 Use wp_easycart_low_stock_threshold().
		 */
		const LOW_STOCK_THRESHOLD = 10;

		/** The store-wide low stock number. @since 6.0.0 */
		private static function low_stock_threshold() {
			if ( function_exists( 'wp_easycart_store_low_stock_threshold' ) ) {
				return wp_easycart_store_low_stock_threshold();
			}
			return self::LOW_STOCK_THRESHOLD;
		}

		const SCORE_FIELDS = array(
			'title'             => array( 'label' => 'Product Title',      'check' => 'not_empty' ),
			'price'             => array( 'label' => 'Price set (> $0)',    'check' => 'greater_zero' ),
			'image1'            => array( 'label' => 'Product Image',      'check' => 'has_image' ),
			'description'       => array( 'label' => 'Full Description',   'check' => 'not_empty' ),
			'short_description' => array( 'label' => 'Short Description',  'check' => 'not_empty' ),
			'model_number'      => array( 'label' => 'SKU / Model Number', 'check' => 'not_empty' ),
			'category_count'    => array( 'label' => 'Category Assigned',  'check' => 'greater_zero' ),
		);

		/**
		 * The Product type filter's index ( its name in the address, filter_6 ): after the six older filters, so their
		 * links keep working. The drawer shows it before Category.
		 *
		 * @since 6.0.4
		 */
		const TYPE_FILTER = 6;

		private $health_data = array();
		private $view_url_cache = array();

		private function get_view_url( $product_id ) {
			$product_id = (int) $product_id;
			if ( $product_id <= 0 ) {
				return '';
			}
			if ( array_key_exists( $product_id, $this->view_url_cache ) ) {
				return $this->view_url_cache[ $product_id ];
			}
			$url = '';
			if ( function_exists( 'wp_easycart_admin_products' ) ) {
				$resolved = wp_easycart_admin_products()->get_product_link( $product_id );
				if ( ! empty( $resolved ) ) {
					$url = $resolved;
				}
			}
			$this->view_url_cache[ $product_id ] = $url;
			return $url;
		}

		public function __construct() {
			parent::__construct();
		}

		/**
		 * The products this list shows for the request's filters, search, health tile and option set / menu scope, in id
		 * order, for Export All ( 6.0.3: it exported every product whatever the list was filtered by ). Null when the request
		 * carries none of them, which means every product. Call after setup(): the filters and the scope come from it.
		 *
		 * @since 6.0.3
		 * @return int[]|null
		 */
		public function filtered_product_ids() {
			if ( ! $this->is_filtered_request() ) {
				return null;
			}
			$ids = array();
			$sql = 'SELECT ec_product.product_id' . $this->get_filter_select() . ' FROM ec_product ' . $this->join . $this->get_filter();
			foreach ( (array) $this->wpdb->get_results( $sql, ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built by get_filter(), which prepares every request value, as the list's own query.
				$ids[ (int) $row['product_id'] ] = true; /* a category filter joins one row per category */
			}
			$ids = array_keys( $ids );
			sort( $ids );
			return $ids;
		}

		/**
		 * Whether the request narrows the list: a filter, the search box, a health tile or an option set / menu scope.
		 *
		 * @since 6.0.3
		 * @return bool
		 */
		protected function is_filtered_request() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list state; the export checked its nonce first.
			if ( '' !== trim( (string) $this->custom_where ) ) {
				return true;
			}
			if ( isset( $_GET['health_filter'] ) && '' !== sanitize_key( wp_unslash( $_GET['health_filter'] ) ) ) {
				return true;
			}
			if ( isset( $_GET['s'] ) && '' !== trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) ) {
				return true;
			}
			$filter_count = count( $this->filters );
			for ( $i = 0; $i < $filter_count; $i++ ) {
				if ( isset( $_GET[ 'filter_' . $i ] ) && '' !== sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $i ] ) ) ) {
					return true;
				}
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			return false;
		}

		public function setup() {
			$this->set_table( 'ec_product', 'product_id' );
			$this->set_table_id( 'ec_admin_product_list_v2' );
			$this->set_default_sort( 'title', 'ASC' );
			$this->set_header( __( 'Manage Products', 'wp-easycart' ) );
			$this->set_importer( true, __( 'Import Products', 'wp-easycart' ) );
			$this->set_docs_link( 'products', 'products' );
			/* Add product opens the product builder ( 6.0.7, D5; Matt 2026-10-10: one Add product button, never the editor on a draft ). */
			$this->set_add_new( true, 'add-new', __( 'Add product', 'wp-easycart' ) );
			$this->set_add_new_href( wp_easycart_admin_product_new_url() );
			$this->set_add_new_css( 'ecv2-btn ecv2-btn-primary' );
			$this->set_label( __( 'Product', 'wp-easycart' ), __( 'Products', 'wp-easycart' ) );
			$this->set_view_modes( array( 'table', 'card', 'spreadsheet' ) );
			$this->apply_catalog_scope();
			$this->set_inline_editable_columns( array( 'title', 'model_number' ) );

			/**
			 * Products list columns. An extension adds one ( e.g. before 'product_id' ) with its own 'format' and prints its
			 * cells on wp_easycart_admin_product_list_cell_<format> ( $result, $col ). A column that is not an ec_product
			 * field needs a 'select' ( an SQL expression AS its name ), which brings its data into $result; the header sorts
			 * by that name.
			 *
			 * @since 6.0.2
			 * @param array $columns Column definitions ( name, label, format, select, width, tablet_hide, laptop_hide ... ).
			 */
			$this->set_list_columns( apply_filters( 'wp_easycart_admin_product_list_columns', array(
				array( 'name' => 'image1', 'label' => '', 'chooser_label' => __( 'Image', 'wp-easycart' ), 'format' => 'product_image', 'width' => 50 ),
				array( 'name' => 'title', 'label' => __( 'Product', 'wp-easycart' ), 'format' => 'product_title', 'linked' => true ),
				array( 'name' => 'model_number', 'label' => __( 'SKU', 'wp-easycart' ), 'format' => 'sku_chip', 'tablet_hide' => true ),
				array( 'name' => 'price', 'label' => __( 'Price', 'wp-easycart' ), 'format' => 'product_price' ),
				array( 'name' => 'stock_quantity', 'label' => __( 'Stock', 'wp-easycart' ), 'format' => 'stock_badge' ),
				array( 'select' => '(SELECT GROUP_CONCAT(ec_category.category_name ORDER BY ec_category.category_name SEPARATOR \', \') FROM ec_categoryitem LEFT JOIN ec_category ON ec_categoryitem.category_id = ec_category.category_id WHERE ec_categoryitem.product_id = ec_product.product_id) AS category_names', 'name' => 'category_names', 'label' => __( 'Category', 'wp-easycart' ), 'format' => 'category_tag', 'laptop_hide' => true ),
				array( 'select' => '(SELECT GROUP_CONCAT(ec_categoryitem.category_id ORDER BY ec_category.category_name SEPARATOR \',\') FROM ec_categoryitem LEFT JOIN ec_category ON ec_categoryitem.category_id = ec_category.category_id WHERE ec_categoryitem.product_id = ec_product.product_id) AS category_ids', 'name' => 'category_ids', 'format' => 'hidden', 'label' => '' ),
				array( 'select' => $this->get_completeness_select(), 'name' => 'completeness_score', 'label' => __( 'Score', 'wp-easycart' ), 'format' => 'completeness_ring', 'laptop_hide' => true ),
				array( 'select' => 'ec_product.activate_in_store as is_visible', 'name' => 'is_visible', 'label' => __( 'Status', 'wp-easycart' ), 'format' => 'status_toggle' ),
				array( 'name' => 'product_id', 'label' => __( 'ID', 'wp-easycart' ), 'format' => 'int', 'is_id' => true, 'laptop_hide' => true ),
				// Hidden data columns.
				array( 'name' => 'list_price', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'show_stock_quantity', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'use_optionitem_quantity_tracking', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'views', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'description', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'short_description', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'manufacturer_id', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'square_id', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'weight', 'format' => 'hidden', 'label' => '' ),
				array( 'select' => '(SELECT ec_manufacturer.name FROM ec_manufacturer WHERE ec_manufacturer.manufacturer_id = ec_product.manufacturer_id) AS manufacturer_name', 'name' => 'manufacturer_name', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'product_images', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'use_optionitem_images', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'image2', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'image3', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'image4', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'image5', 'format' => 'hidden', 'label' => '' ),
				array( 'select' => "(SELECT oii.product_images FROM ec_optionitemimage AS oii LEFT JOIN ec_optionitem AS oi ON oi.optionitem_id = oii.optionitem_id WHERE oii.product_id = ec_product.product_id AND oii.product_images IS NOT NULL AND oii.product_images != '' ORDER BY oi.optionitem_order ASC LIMIT 1) AS oi_first_product_images", 'name' => 'oi_first_product_images', 'format' => 'hidden', 'label' => '' ),
				array( 'select' => "(SELECT oii.image1 FROM ec_optionitemimage AS oii LEFT JOIN ec_optionitem AS oi ON oi.optionitem_id = oii.optionitem_id WHERE oii.product_id = ec_product.product_id AND oii.image1 IS NOT NULL AND oii.image1 != '' ORDER BY oi.optionitem_order ASC LIMIT 1) AS oi_first_image1", 'name' => 'oi_first_image1', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'login_for_pricing', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'login_for_pricing_user_level', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'login_for_pricing_label', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'enable_price_label', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'replace_price_label', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'custom_price_label', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'show_custom_price_range', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'price_range_low', 'format' => 'hidden', 'label' => '' ),
				array( 'name' => 'price_range_high', 'format' => 'hidden', 'label' => '' ),
				array( 'select' => '(SELECT COUNT(*) FROM ec_pricetier WHERE ec_pricetier.product_id = ec_product.product_id) AS tier_count', 'name' => 'tier_count', 'format' => 'hidden', 'label' => '' ),
				array( 'select' => '(SELECT COUNT(*) FROM ec_roleprice WHERE ec_roleprice.product_id = ec_product.product_id) AS roleprice_count', 'name' => 'roleprice_count', 'format' => 'hidden', 'label' => '' ),
			) ) );

			/* 6.0.7: the kind a product was made as in the product builder ( D19 ) and its variation count, shown under its title. */
			$kind_select = class_exists( 'wp_easycart_admin_product_builder' ) && wp_easycart_admin_product_builder::ready() ? ', ec_product.product_kind, ec_product.product_kind_label, CASE WHEN ec_product.option_id_1 > 0 OR ec_product.option_id_2 > 0 THEN (SELECT COUNT(*) FROM ec_optionitemquantity WHERE ec_optionitemquantity.product_id = ec_product.product_id) ELSE 0 END AS variation_count' : '';
			$this->set_custom_select(
				'(SELECT COUNT(*) FROM ec_categoryitem WHERE ec_categoryitem.product_id = ec_product.product_id) AS category_count' . $kind_select
			);

			$this->set_search_columns( array( 'ec_product.title', 'ec_product.short_description', 'ec_product.description', 'ec_product.model_number' ) );

			$this->set_bulk_actions( apply_filters( 'wp_easycart_admin_bulk_product_options', array(
				array( 'name' => 'delete-product', 'label' => __( 'Delete', 'wp-easycart' ) ),
				array( 'name' => 'activate-product', 'label' => __( 'Activate Selected', 'wp-easycart' ) ),
				array( 'name' => 'deactivate-product', 'label' => __( 'Deactivate Selected', 'wp-easycart' ) ),
				array( 'name' => 'export-products-csv', 'label' => __( 'Export Selected CSV', 'wp-easycart' ) ),
				array( 'name' => 'export-all-products-csv', 'label' => __( 'Export All CSV', 'wp-easycart' ) ),
			) ) );

			$this->set_row_menu_actions( array(
				array( 'label' => __( 'Edit Product', 'wp-easycart' ), 'name' => 'edit', 'icon' => 'edit', 'action' => 'edit' ),
				array( 'label' => __( 'Quick Edit', 'wp-easycart' ), 'name' => 'quick-edit', 'icon' => 'welcome-write-blog', 'href' => '#', 'onclick' => 'wp_easycart_open_quick_edit( \'product\', \'{id}\' ); return false;' ),
				array( 'label' => __( 'View on Site', 'wp-easycart' ), 'name' => 'view-on-site', 'icon' => 'visibility', 'href' => '#', 'target' => '_blank' ),
				array( 'label' => __( 'Duplicate', 'wp-easycart' ), 'name' => 'duplicate', 'icon' => 'admin-page', 'action' => 'duplicate-product' ),
				array( 'label' => __( 'Delete', 'wp-easycart' ), 'name' => 'delete', 'icon' => 'trash', 'action' => 'delete-product', 'danger' => true, 'confirm' => true, 'confirm_text' => __( 'The product, its store page, options, pricing and reviews are removed. Past orders keep what they recorded. You can put it back for 15 minutes afterwards.', 'wp-easycart' ), 'confirm_extra' => ( class_exists( 'wp_easycart_admin_store_links' ) && wp_easycart_admin_store_links::sends_on_delete() ) ? 'ecsl2_send_tpl' : '' ), /* 6.0.8: Send the old address to ( D5 ) */
			) );

			/**
			 * The products list's Bulk Edit fields ( 6.0.8 ). A select added here with 'extra' => true is posted by its name in
			 * changes, and saved through filter wp_easycart_admin_product_bulk_edit_handled ( WP EasyCart PRO's Product form ).
			 *
			 * @since 6.0.8
			 *
			 * @param array $fields Fields: name, label, type ( price | number | select ), options, hint, extra.
			 */
			$this->set_bulk_edit_fields( apply_filters( 'wp_easycart_admin_product_list_bulk_edit_fields', array(
				array( 'name' => 'price', 'label' => __( 'Price', 'wp-easycart' ), 'type' => 'price' ),
				array( 'name' => 'stock_quantity', 'label' => __( 'Stock Quantity', 'wp-easycart' ), 'type' => 'number' ),
				array( 'name' => 'activate_in_store', 'label' => __( 'Status', 'wp-easycart' ), 'type' => 'select', 'options' => array(
					array( 'value' => '1', 'label' => __( 'Active', 'wp-easycart' ) ),
					array( 'value' => '0', 'label' => __( 'Inactive', 'wp-easycart' ) ),
				) ),
				array( 'name' => 'manufacturer_id', 'label' => __( 'Manufacturer', 'wp-easycart' ), 'type' => 'select', 'options' => $this->get_manufacturer_options(), 'hint' => ( $this->manufacturers_truncated ? __( 'Showing the first 500 manufacturers by name. Use the Manufacturers page to assign products to one that is not listed.', 'wp-easycart' ) : '' ) ),
			) ) );

			$this->set_spreadsheet_columns( array(
				array( 'name' => 'title', 'label' => __( 'Title', 'wp-easycart' ), 'format' => 'string', 'ss_editable' => true ),
				array( 'name' => 'model_number', 'label' => __( 'SKU', 'wp-easycart' ), 'format' => 'string', 'ss_editable' => true ),
				array( 'name' => 'price', 'label' => __( 'Price', 'wp-easycart' ), 'format' => 'product_price_compact' ),
				array( 'name' => 'list_price', 'label' => __( 'List Price', 'wp-easycart' ), 'format' => 'currency', 'ss_default_hidden' => true ),
				array( 'name' => 'stock_quantity', 'label' => __( 'Stock', 'wp-easycart' ), 'format' => 'stock_badge' ),
				array( 'name' => 'weight', 'label' => __( 'Weight', 'wp-easycart' ), 'format' => 'string', 'ss_editable' => true, 'ss_default_hidden' => true ),
				array( 'name' => 'category_names', 'label' => __( 'Category', 'wp-easycart' ), 'format' => 'string', 'ss_default_hidden' => true ),
				array( 'name' => 'manufacturer_name', 'label' => __( 'Manufacturer', 'wp-easycart' ), 'format' => 'string', 'ss_default_hidden' => true ),
				array( 'select' => 'ec_product.activate_in_store as is_visible', 'name' => 'is_visible', 'label' => __( 'Active', 'wp-easycart' ), 'format' => 'status_toggle_sm' ),
				array( 'name' => 'product_id', 'label' => __( 'ID', 'wp-easycart' ), 'format' => 'int', 'is_id' => true ),
			) );

			// Filters.
			global $wpdb;
			/*
			 * 6.0.0: the category filter is a typeahead ( ecv2_category_search, 20 rows per lookup ) and only the
			 * currently selected category is printed; manufacturers are capped at the first 500 by name. Neither
			 * list is loaded in full on a product list page any more.
			 */
			$category_list = array();
			$selected_category = (int) $this->filter_value( 2 );
			if ( $selected_category > 0 ) {
				$category_name = $wpdb->get_var( $wpdb->prepare( 'SELECT category_name FROM ec_category WHERE category_id = %d', $selected_category ) );
				$category_list[] = (object) array( 'value' => (string) $selected_category, 'label' => ( null !== $category_name ) ? (string) $category_name : '#' . $selected_category );
			}
			$manufacturer_list = array();
			foreach ( $this->get_manufacturer_options( (int) $this->filter_value( 3 ) ) as $manufacturer_option ) {
				$manufacturer_list[] = (object) $manufacturer_option;
			}

			/* The type filter's pill counts are kept with the health tiles' ( one cached query ). */
			$this->compute_health_data();

			/*
			 * A filter's place in this list is its name in the address ( filter_N ), which links from the category,
			 * manufacturer and delete screens carry: add new filters at the end and place them in the drawer with
			 * set_filter_order(). 'key' names each one for get_filter_callback_where() and the drawer order ( 6.0.4: the
			 * callbacks went by the label, which a translated admin changes, so Stock, Price Range and Completeness did
			 * nothing in German, Spanish, Italian … ).
			 */
			$filters = array(
				array(
					'key'   => 'status',
					'data' => array(
						(object) array( 'value' => '1', 'label' => __( 'Active', 'wp-easycart' ), 'icon' => 'visibility' ),
						(object) array( 'value' => '0', 'label' => __( 'Inactive', 'wp-easycart' ), 'icon' => 'hidden' ),
					),
					'label' => __( 'Status', 'wp-easycart' ),
					'type'  => 'pills',
					'where' => 'ec_product.activate_in_store = %d',
				),
				array(
					'key'   => 'stock',
					'data' => array(
						(object) array( 'value' => 'instock', 'label' => __( 'In Stock', 'wp-easycart' ), 'icon' => 'yes-alt' ),
						(object) array( 'value' => 'low', 'label' => __( 'Low Stock', 'wp-easycart' ), 'icon' => 'warning' ),
						(object) array( 'value' => 'oos', 'label' => __( 'Out of Stock', 'wp-easycart' ), 'icon' => 'dismiss' ),
					),
					'label' => __( 'Stock', 'wp-easycart' ),
					'type'  => 'pills',
					'where_callback' => true,
				),
				array(
					'key'   => 'category',
					'data' => $category_list,
					'label' => __( 'Category', 'wp-easycart' ),
					'type'  => 'select',
					'ajax'  => array(
						'action'   => 'ecv2_category_search',
						'nonce'    => wp_create_nonce( 'wp-easycart-ecv2-category-search' ),
						'term_key' => 'search',
						'min'      => 1,
					),
					'select' => 'ec_categoryitem.category_id',
					'join' => 'LEFT JOIN ec_categoryitem ON (ec_categoryitem.product_id = ec_product.product_id)',
					'where' => 'ec_categoryitem.category_id = %d',
				),
				array(
					'key'   => 'manufacturer',
					'data' => $manufacturer_list,
					'label' => __( 'Manufacturer', 'wp-easycart' ),
					'type'  => 'select',
					'hint'  => ( $this->manufacturers_truncated ? __( 'Showing the first 500 manufacturers by name. Type to search within them.', 'wp-easycart' ) : '' ),
					'where' => 'ec_product.manufacturer_id = %d',
				),
				array(
					'key'   => 'price',
					'data' => array(),
					'label' => __( 'Price Range', 'wp-easycart' ),
					'type'  => 'range',
					'placeholder_min' => function_exists( 'wp_easycart_admin_money_text' ) ? wp_easycart_admin_money_text( 0, 0 ) : '$0',
					'placeholder_max' => __( 'No limit', 'wp-easycart' ),
					'where_callback' => true,
				),
				array(
					'key'   => 'completeness',
					'data' => array(
						(object) array( 'value' => 'complete', 'label' => __( 'Complete (85%+)', 'wp-easycart' ), 'icon' => 'yes-alt' ),
						(object) array( 'value' => 'needs_work', 'label' => __( 'Needs Work (50–84%)', 'wp-easycart' ), 'icon' => 'warning' ),
						(object) array( 'value' => 'incomplete', 'label' => __( 'Incomplete (<50%)', 'wp-easycart' ), 'icon' => 'dismiss' ),
					),
					'label' => __( 'Completeness', 'wp-easycart' ),
					'type'  => 'pills',
					'where_callback' => true,
				),
			);
			/* 6.0.4: Product type ( filter_6 ), shown before Category. */
			$filters[ self::TYPE_FILTER ] = array(
				'key'            => 'product_type',
				'data'           => $this->product_type_options( $this->filter_value( self::TYPE_FILTER ) ),
				'label'          => __( 'Product type', 'wp-easycart' ),
				'type'           => 'pills',
				'where_callback' => true,
			);
			$filters = apply_filters( 'wp_easycart_admin_product_list_filters', $filters );
			$this->set_filters( $filters );
			$this->set_filter_order( $this->drawer_filter_order( $filters ) );

			// Health dashboard.
			$health_stats = array(
				array( 'label' => __( 'All', 'wp-easycart' ), 'value' => $this->health_data['total'], 'filter_value' => '', 'color' => 'default', 'group' => 'catalog' ),
				array( 'label' => __( 'Active', 'wp-easycart' ), 'value' => $this->health_data['active'], 'filter_value' => 'active', 'color' => 'green', 'group' => 'catalog' ),
				array( 'label' => __( 'Inactive', 'wp-easycart' ), 'value' => $this->health_data['inactive'], 'filter_value' => 'inactive', 'color' => 'gray', 'group' => 'catalog' ),
				array( 'label' => __( 'On sale', 'wp-easycart' ), 'value' => $this->health_data['on_sale'], 'filter_value' => 'on_sale', 'color' => 'cyan', 'group' => 'catalog' ),
				array( 'label' => __( 'Out of stock', 'wp-easycart' ), 'value' => $this->health_data['out_of_stock'], 'filter_value' => 'out_of_stock', 'color' => 'red', 'group' => 'attention' ),
				array( 'label' => __( 'Low stock', 'wp-easycart' ), 'value' => $this->health_data['low_stock'], 'filter_value' => 'low_stock', 'color' => 'amber', 'group' => 'attention' ),
				array( 'label' => __( 'No image', 'wp-easycart' ), 'value' => $this->health_data['no_image'], 'filter_value' => 'no_image', 'color' => 'amber', 'group' => 'attention' ),
				/* translators: %s: zero in the store's currency, e.g. $0.00. */
				array( 'label' => sprintf( __( '%s price', 'wp-easycart' ), function_exists( 'wp_easycart_admin_money_text' ) ? wp_easycart_admin_money_text( 0, 0 ) : '$0' ), 'value' => $this->health_data['zero_price'], 'filter_value' => 'zero_price', 'color' => 'amber', 'group' => 'attention' ),
				array( 'label' => __( 'Incomplete', 'wp-easycart' ), 'value' => $this->health_data['incomplete'], 'filter_value' => 'incomplete', 'color' => 'amber', 'group' => 'attention' ),
			);
			/* 6.0.8: Page problems, before Incomplete, while there are some ( or the filter is on ) */
			$ec_page_filter = isset( $_GET['health_filter'] ) && 'page_problems' === sanitize_key( wp_unslash( $_GET['health_filter'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter in the address.
			if ( ! empty( $this->health_data['page_problems'] ) || $ec_page_filter ) {
				array_splice(
					$health_stats,
					count( $health_stats ) - 1,
					0,
					array(
						array(
							'label'        => __( 'Page problems', 'wp-easycart' ),
							'value'        => isset( $this->health_data['page_problems'] ) ? (int) $this->health_data['page_problems'] : 0,
							'filter_value' => 'page_problems',
							'color'        => 'red',
							'group'        => 'attention',
							'title'        => __( 'Switched-on products whose page shoppers can’t open: missing, not published, or sharing its address with another store item.', 'wp-easycart' ),
						),
					)
				);
			}
			/* 6.0.8 ( product photos ): Photo problems, after No image, while the photo scan found some ( or the filter is on ); counted
			   here, not in the cached counts, since a scan or a fix changes it */
			$ec_photo_filter = isset( $_GET['health_filter'] ) && 'photo_problems' === sanitize_key( wp_unslash( $_GET['health_filter'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter in the address.
			$ec_photo_count  = ( class_exists( 'wp_easycart_product_photo_scan' ) && wp_easycart_product_photo_scan::ready() && wp_easycart_product_photo_scan::state()['done'] ) ? (int) $this->wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE ' . wp_easycart_product_photo_scan::product_sql() . $this->base_where() ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL from product_sql() and base_where().
			if ( $ec_photo_count > 0 || $ec_photo_filter ) {
				foreach ( $health_stats as $ec_at => $ec_stat ) {
					if ( 'no_image' === $ec_stat['filter_value'] ) {
						array_splice(
							$health_stats,
							$ec_at + 1,
							0,
							array(
								array(
									'label'        => __( 'Photo problems', 'wp-easycart' ),
									'value'        => $ec_photo_count,
									'filter_value' => 'photo_problems',
									'color'        => 'amber',
									'group'        => 'attention',
									'title'        => __( 'Products with a photo that needs you: broken, too small, a small copy, a very large file, not in the media library or not your store’s shape.', 'wp-easycart' ),
								),
							)
						);
						break;
					}
				}
			}
			/* 6.0.5 ( admin review L6 ): the Incomplete tile says what most of them miss; its filter lists every reason. */
			$ec_reasons = isset( $this->health_data['reasons'] ) && is_array( $this->health_data['reasons'] ) ? $this->health_data['reasons'] : array();
			if ( $ec_reasons && (int) $this->health_data['incomplete'] > 0 ) {
				arsort( $ec_reasons );
				$ec_top = key( $ec_reasons );
				if ( (int) current( $ec_reasons ) > 0 ) {
					$health_stats[ count( $health_stats ) - 1 ]['sub']   = self::incomplete_reason_text( $ec_top, (int) current( $ec_reasons ) );
					$health_stats[ count( $health_stats ) - 1 ]['title'] = __( 'Products missing a name, price, picture, description, short description, SKU or category.', 'wp-easycart' );
				}
			}
			foreach ( array_keys( self::incomplete_reasons() ) as $ec_reason ) {
				$this->health_labels[ $ec_reason ] = self::incomplete_reason_text( $ec_reason );
			}
			/* 6.0.1: only shown while some downloadable product is missing its file. */
			$download_missing = (int) $this->wpdb->get_var( "SELECT COUNT(*) FROM ec_product WHERE is_download = 1 AND ( download_file_name IS NULL OR download_file_name = '' ) AND NOT ( is_amazon_download = 1 AND amazon_key IS NOT NULL AND amazon_key <> '' )" . $this->base_where() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- base_where() is a fixed SQL fragment.
			if ( $download_missing > 0 ) {
				$health_stats[] = array( 'label' => __( 'Missing download file', 'wp-easycart' ), 'value' => $download_missing, 'filter_value' => 'download_missing', 'color' => 'red', 'group' => 'attention' );
			}
			if ( $this->health_data['square_synced'] > 0 ) {
				array_splice( $health_stats, 4, 0, array(
					array( 'label' => __( 'Square synced', 'wp-easycart' ), 'value' => $this->health_data['square_synced'], 'filter_value' => 'square_synced', 'color' => 'blue', 'group' => 'catalog' ),
				) );
			}
			$this->set_health_stats( $health_stats );
		}

		/**
		 * The Product type filter's pills: the types the catalog has ( the editor's words and order, with how many
		 * products each ), and the chosen one even when no product has it any more, so its tag keeps its name.
		 *
		 * @since 6.0.4
		 * @param string $selected The chosen type.
		 * @return object[] { value, label, icon, count }
		 */
		private function product_type_options( $selected ) {
			$selected = sanitize_key( $selected );
			$types    = wp_easycart_admin_product_types::types();
			$counts   = isset( $this->health_data['types'] ) && is_array( $this->health_data['types'] ) ? $this->health_data['types'] : array();
			$options  = array();
			foreach ( wp_easycart_admin_product_types::filter_keys() as $key ) {
				$count = isset( $counts[ $key ] ) ? (int) $counts[ $key ] : 0;
				if ( $count <= 0 && $key !== $selected ) {
					continue;
				}
				$is_custom = ( 'custom' === $key );
				$options[] = (object) array(
					'value' => $key,
					'label' => $is_custom ? wp_easycart_admin_product_types::custom_label() : ( isset( $types[ $key ]['label'] ) ? (string) $types[ $key ]['label'] : $key ),
					'icon'  => $is_custom ? 'admin-generic' : ( isset( $types[ $key ]['icon'] ) ? (string) $types[ $key ]['icon'] : '' ),
					'count' => $count,
				);
			}
			return $options;
		}

		/**
		 * The drawer's order: the filters as declared, with Product type moved to just before Category.
		 *
		 * @since 6.0.4
		 * @param array $filters The list's filters, after wp_easycart_admin_product_list_filters.
		 * @return int[] Indices, or none to keep the declared order.
		 */
		private function drawer_filter_order( $filters ) {
			$order    = array();
			$type     = null;
			$category = null;
			$count    = is_array( $filters ) ? count( $filters ) : 0;
			for ( $i = 0; $i < $count; $i++ ) {
				$key = ( isset( $filters[ $i ] ) && is_array( $filters[ $i ] ) && isset( $filters[ $i ]['key'] ) ) ? $filters[ $i ]['key'] : '';
				if ( 'product_type' === $key ) {
					$type = $i;
				} elseif ( 'category' === $key ) {
					$category = $i;
				}
			}
			if ( null === $type || null === $category ) {
				return array();
			}
			for ( $i = 0; $i < $count; $i++ ) {
				if ( $i === $category ) {
					$order[] = $type;
				}
				if ( $i !== $type ) {
					$order[] = $i;
				}
			}
			return $order;
		}

		public static function get_has_image_sql() {
			return "( (ec_product.image1 IS NOT NULL AND ec_product.image1 != '') OR (ec_product.product_images IS NOT NULL AND ec_product.product_images != '') OR ( ec_product.use_optionitem_images = 1 AND EXISTS( SELECT 1 FROM ec_optionitemimage WHERE ec_optionitemimage.product_id = ec_product.product_id AND ( (ec_optionitemimage.product_images IS NOT NULL AND ec_optionitemimage.product_images != '') OR ec_optionitemimage.image1 != '' OR ec_optionitemimage.image2 != '' OR ec_optionitemimage.image3 != '' OR ec_optionitemimage.image4 != '' OR ec_optionitemimage.image5 != '' ) ) ) )";
		}

		/**
		 * Transient holding the health tile counts ( three full-table aggregates over ec_product ).
		 * Refreshed at most every 5 minutes; cleared by ecv2_product_health_cache_clear() whenever a
		 * product changes ( see the hooks at the end of this file ).
		 *
		 * @since 6.0.0
		 */
		const HEALTH_TRANSIENT = 'ecv2_product_health_data';

		/**
		 * 6.0.5 ( admin review L6 ): the rules that make a product Incomplete, one quick filter each ( health_filter = the key ).
		 * no_image and zero_price are the tiles' own filters.
		 *
		 * @return array key => SQL condition on ec_product.
		 */
		public static function incomplete_reasons() {
			return array(
				'no_short_description' => "( ec_product.short_description = '' OR ec_product.short_description IS NULL )",
				'no_description'       => "( ec_product.description = '' OR ec_product.description IS NULL )",
				'no_category'          => '( SELECT COUNT(*) FROM ec_categoryitem WHERE ec_categoryitem.product_id = ec_product.product_id ) = 0',
				'no_image'             => 'NOT ' . self::get_has_image_sql(),
				'no_sku'               => "( ec_product.model_number = '' OR ec_product.model_number IS NULL )",
				'zero_price'           => 'ec_product.price <= 0',
				'no_title'             => "( ec_product.title = '' OR ec_product.title IS NULL )",
			);
		}

		/**
		 * What a reason says: a count ( "14 need a short description" ) or the filter's own name.
		 *
		 * @param string   $reason Reason key.
		 * @param int|null $count  Products, or null for the name.
		 * @return string
		 */
		public static function incomplete_reason_text( $reason, $count = null ) {
			$n = (int) $count;
			switch ( $reason ) {
				case 'no_short_description':
					/* translators: %d: products. */
					return null === $count ? __( 'No short description', 'wp-easycart' ) : sprintf( _n( '%d needs a short description', '%d need a short description', $n, 'wp-easycart' ), $n );
				case 'no_description':
					/* translators: %d: products. */
					return null === $count ? __( 'No description', 'wp-easycart' ) : sprintf( _n( '%d needs a description', '%d need a description', $n, 'wp-easycart' ), $n );
				case 'no_category':
					/* translators: %d: products. */
					return null === $count ? __( 'In no category', 'wp-easycart' ) : sprintf( _n( '%d is in no category', '%d are in no category', $n, 'wp-easycart' ), $n );
				case 'no_image':
					/* translators: %d: products. */
					return null === $count ? __( 'No image', 'wp-easycart' ) : sprintf( _n( '%d has no picture', '%d have no picture', $n, 'wp-easycart' ), $n );
				case 'no_sku':
					/* translators: %d: products. */
					return null === $count ? __( 'No SKU', 'wp-easycart' ) : sprintf( _n( '%d has no SKU', '%d have no SKU', $n, 'wp-easycart' ), $n );
				case 'zero_price':
					/* translators: %d: products. */
					return null === $count ? __( 'No price', 'wp-easycart' ) : sprintf( _n( '%d has no price', '%d have no price', $n, 'wp-easycart' ), $n );
				case 'no_title':
					/* translators: %d: products. */
					return null === $count ? __( 'No name', 'wp-easycart' ) : sprintf( _n( '%d has no name', '%d have no name', $n, 'wp-easycart' ), $n );
			}
			return '';
		}

		/**
		 * 6.0.5 ( admin review L6 ): with the Incomplete tile or one of its reasons chosen, a bar that says what is missing, each
		 * reason a link to the products it holds back.
		 */
		/**
		 * Switched-on products whose page shoppers can't open: no page, a page that isn't a published store item page, or a page another
		 * store item hides by using the same address ( WordPress opens the newest one: wp_easycart_store_links::name_group() ). The item
		 * shoppers do see isn't counted ( 6.0.8, Store links ).
		 *
		 * @return string SQL condition on ec_product.
		 */
		public static function page_problem_sql() {
			global $wpdb;
			/* 6.0.8: what the store owner dismissed on Store links doesn't count here either */
			$off      = class_exists( 'wp_easycart_store_links' ) && method_exists( 'wp_easycart_store_links', 'dismissed' ) ? wp_easycart_store_links::dismissed() : array();
			$skip_own = '';
			$ids      = array_filter( array_map( 'intval', isset( $off['product_pages'] ) ? (array) $off['product_pages'] : array() ) );
			$posts    = array_filter( array_map( 'intval', isset( $off['unpublished'] ) ? (array) $off['unpublished'] : array() ) );
			if ( $ids ) {
				$skip_own .= ' AND ec_product.product_id NOT IN ( ' . implode( ',', $ids ) . ' )';
			}
			if ( $posts ) {
				$skip_own .= ' AND ec_product.post_id NOT IN ( ' . implode( ',', $posts ) . ' )';
			}
			$names     = array_values( array_filter( array_map( 'strval', isset( $off['duplicates'] ) ? (array) $off['duplicates'] : array() ) ) );
			$skip_name = $names ? $wpdb->prepare( ' AND wpl1.post_name NOT IN ( ' . implode( ',', array_fill( 0, count( $names ), '%s' ) ) . ' )', $names ) : ''; // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %s per name.
			return "( ec_product.activate_in_store = 1 AND ( ( ( ec_product.post_id = 0 OR NOT EXISTS ( SELECT 1 FROM {$wpdb->posts} wpl WHERE wpl.ID = ec_product.post_id AND wpl.post_type = 'ec_store' AND wpl.post_status = 'publish' ) )" . $skip_own . " ) OR EXISTS ( SELECT 1 FROM {$wpdb->posts} wpl1 INNER JOIN {$wpdb->posts} wpl2 ON wpl2.post_name = wpl1.post_name AND wpl2.ID <> wpl1.ID AND wpl2.post_type = 'ec_store' AND wpl2.post_status IN ( 'publish', 'private' ) AND ( wpl2.post_date > wpl1.post_date OR ( wpl2.post_date = wpl1.post_date AND wpl2.ID > wpl1.ID ) ) WHERE wpl1.ID = ec_product.post_id AND wpl1.post_name <> ''" . $skip_name . ' ) ) )';
		}

		/** With the Page problems filter on: what it means and where it is fixed ( 6.0.8 ). */
		protected function print_page_problems_bar() {
			$current = isset( $_GET['health_filter'] ) ? sanitize_key( wp_unslash( $_GET['health_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter in the address.
			if ( 'page_problems' !== $current || ! class_exists( 'wp_easycart_store_links' ) ) {
				return;
			}
			echo '<div class="ecv2-scope-bar ecv2-incomplete-reasons" role="note"><span class="ecv2-incomplete-reasons-lead"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span>' . esc_html__( 'Shoppers can’t open these products’ pages. Point at the icon beside one to see why, or click it to fix it.', 'wp-easycart' ) . '</span><a class="ecv2-incomplete-reason" href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-status&subpage=store-links' ) ) . '">' . esc_html__( 'Fix them all on Store links', 'wp-easycart' ) . '</a></div>';
		}

		/** With the Photo problems filter on: where they are fixed ( 6.0.8 ). */
		protected function print_photo_problems_bar() {
			$current = isset( $_GET['health_filter'] ) ? sanitize_key( wp_unslash( $_GET['health_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter in the address.
			if ( 'photo_problems' !== $current || ! class_exists( 'wp_easycart_admin_product_photos' ) ) {
				return;
			}
			echo '<div class="ecv2-scope-bar ecv2-incomplete-reasons" role="note"><span class="ecv2-incomplete-reasons-lead"><span class="dashicons dashicons-format-image" aria-hidden="true"></span>' . esc_html__( 'These products have a photo that needs you. Product photos shows what is wrong with each and fixes most in one click.', 'wp-easycart' ) . '</span><a class="ecv2-incomplete-reason" href="' . esc_url( wp_easycart_admin_product_photos::url() ) . '">' . esc_html__( 'Open Product photos', 'wp-easycart' ) . '</a></div>';
		}

		protected function print_incomplete_reasons() {
			$current = isset( $_GET['health_filter'] ) ? sanitize_key( wp_unslash( $_GET['health_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter in the address.
			$reasons = isset( $this->health_data['reasons'] ) && is_array( $this->health_data['reasons'] ) ? $this->health_data['reasons'] : array();
			if ( ! $reasons || ( 'incomplete' !== $current && ! isset( $reasons[ $current ] ) ) || in_array( $current, array( 'no_image', 'zero_price' ), true ) ) {
				return;
			}
			arsort( $reasons );
			$base  = remove_query_arg( array( 'health_filter', 'pagenum' ) );
			$links = array();
			foreach ( $reasons as $reason => $count ) {
				if ( $count <= 0 ) {
					continue;
				}
				$links[] = '<a class="ecv2-incomplete-reason' . ( $reason === $current ? ' is-on' : '' ) . '" href="' . esc_url( add_query_arg( 'health_filter', $reason, $base ) ) . '"' . ( $reason === $current ? ' aria-current="true"' : '' ) . '>' . esc_html( self::incomplete_reason_text( $reason, $count ) ) . '</a>';
			}
			if ( ! $links ) {
				return;
			}
			echo '<div class="ecv2-scope-bar ecv2-incomplete-reasons" role="navigation" aria-label="' . esc_attr__( 'Why products are incomplete', 'wp-easycart' ) . '"><span class="ecv2-incomplete-reasons-lead"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span>' . esc_html__( 'Why products are incomplete:', 'wp-easycart' ) . '</span>' . implode( '', $links ) . ( 'incomplete' !== $current ? '<a class="ecv2-incomplete-reason ecv2-incomplete-all" href="' . esc_url( add_query_arg( 'health_filter', 'incomplete', $base ) ) . '">' . esc_html__( 'All incomplete', 'wp-easycart' ) . '</a>' : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every link is built from escaped parts above.
		}

		/** Drop the cached health counts. @since 6.0.0 */
		public static function clear_health_cache() {
			delete_transient( self::HEALTH_TRANSIENT );
		}

		private function compute_health_data() {
			global $wpdb;
			$has_image_sql = self::get_has_image_sql();
			$low_stock_at  = (int) self::low_stock_threshold();
			$square_sync   = ( 'square' == get_option( 'ec_option_payment_process_method' ) && get_option( 'ec_option_square_auto_product_sync' ) ) ? 1 : 0;

			$types_sig     = wp_easycart_admin_product_types::signature();

			/* Serve the cached counts unless the inputs that shape them ( low stock number, Square sync, the product types )
			   changed. */
			$cached = get_transient( self::HEALTH_TRANSIENT );
			if ( is_array( $cached ) && isset( $cached['total'], $cached['_threshold'], $cached['_square'], $cached['types'], $cached['_types'], $cached['reasons'], $cached['page_problems'] ) && (int) $cached['_threshold'] === $low_stock_at && (int) $cached['_square'] === $square_sync && $cached['_types'] === $types_sig ) {
				$this->health_data = $cached;
				return;
			}
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- $low_stock_at is an int cast from a store setting and $has_image_sql is a static SQL fragment; no variable data.
			$row = $wpdb->get_row( "SELECT 
				COUNT(*) AS total,
				SUM(CASE WHEN activate_in_store = 1 THEN 1 ELSE 0 END) AS active,
				SUM(CASE WHEN activate_in_store = 0 THEN 1 ELSE 0 END) AS inactive,
				SUM(CASE WHEN show_stock_quantity = 1 AND stock_quantity <= 0 THEN 1 ELSE 0 END) AS out_of_stock,
				SUM(CASE WHEN show_stock_quantity = 1 AND stock_quantity > 0 AND stock_quantity <= " . $low_stock_at . " THEN 1 ELSE 0 END) AS low_stock,
				SUM(CASE WHEN NOT " . $has_image_sql . " THEN 1 ELSE 0 END) AS no_image,
				SUM(CASE WHEN price <= 0 THEN 1 ELSE 0 END) AS zero_price,
				SUM(CASE WHEN square_id IS NOT NULL AND square_id != '' THEN 1 ELSE 0 END) AS square_synced
			FROM ec_product WHERE 1 = 1" . $this->base_where() );
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

			$incomplete_sql = "SELECT COUNT(*) FROM ec_product WHERE 
				(title = '' OR title IS NULL OR price <= 0 OR NOT " . $has_image_sql . " OR 
				description = '' OR description IS NULL OR short_description = '' OR short_description IS NULL OR 
				model_number = '' OR model_number IS NULL OR 
				(SELECT COUNT(*) FROM ec_categoryitem WHERE ec_categoryitem.product_id = ec_product.product_id) = 0)" . $this->base_where();
 
			
			if ( $square_sync ) {
				$incomplete_sql .= ' AND (ec_product.square_id IS NULL OR ec_product.square_id = "")';
			}

			$incomplete = $wpdb->get_var( $incomplete_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $incomplete_sql is built only from literal SQL and the static get_has_image_sql() fragment.

			/* 6.0.5 ( admin review L6 ): what the Incomplete products are missing, one count per reason ( the same rules ). */
			$reason_sql = array();
			foreach ( self::incomplete_reasons() as $reason => $where ) {
				$reason_sql[] = 'SUM(CASE WHEN ' . $where . ' THEN 1 ELSE 0 END) AS ' . $reason;
			}
			$reasons_row = $wpdb->get_row( 'SELECT ' . implode( ', ', $reason_sql ) . ' FROM ec_product WHERE 1 = 1' . $this->base_where() . ( $square_sync ? ' AND (ec_product.square_id IS NULL OR ec_product.square_id = "")' : '' ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL from incomplete_reasons() and base_where().
			$reasons     = array();
			foreach ( array_keys( self::incomplete_reasons() ) as $reason ) {
				$reasons[ $reason ] = ( is_array( $reasons_row ) && isset( $reasons_row[ $reason ] ) ) ? (int) $reasons_row[ $reason ] : 0;
			}

			$this->health_data = array(
				'total'        => $row ? (int) $row->total : 0,
				'active'       => $row ? (int) $row->active : 0,
				'inactive'     => $row ? (int) $row->inactive : 0,
				'out_of_stock' => $row ? (int) $row->out_of_stock : 0,
				'low_stock'    => $row ? (int) $row->low_stock : 0,
				'no_image'     => $row ? (int) $row->no_image : 0,
				'zero_price'   => $row ? (int) $row->zero_price : 0,
				'incomplete'   => (int) $incomplete,
				'reasons'      => $reasons,
				'on_sale'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_product WHERE list_price > 0 AND list_price > price" . $this->base_where() ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- base_where() is a fixed SQL fragment.
				'square_synced' => $row ? (int) $row->square_synced : 0,
				/* 6.0.8: switched-on products whose page shoppers can't open ( Store links ) */
				'page_problems' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE ' . self::page_problem_sql() . $this->base_where() ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL from page_problem_sql() and base_where().
				/* 6.0.4: products per type, for the Product type filter's pills. */
				'types'        => wp_easycart_admin_product_types::counts( $this->base_where() ),
				'_threshold'   => $low_stock_at,
				'_square'      => $square_sync,
				'_types'       => $types_sig,
			);
			set_transient( self::HEALTH_TRANSIENT, $this->health_data, 5 * MINUTE_IN_SECONDS );
		}

		/* ------------------------------------------------------------------ */
		/* Per-page variant aggregates ( @since 6.0.0 )                         */
		/* ------------------------------------------------------------------ */

		/**
		 * ec_optionitemquantity aggregates for the products on this page, keyed by product id.
		 * Filled once per page by prime_variant_data(); null means "primed, no enabled rows".
		 *
		 * @var array
		 */
		private $variant_cache = array();

		/** Aggregate columns shared by the per-page and the single-product lookups. */
		private static function variant_aggregate_select() {
			return 'MIN( CASE WHEN price >= 0 THEN price END ) AS min_price, MAX( CASE WHEN price >= 0 THEN price END ) AS max_price, SUM( CASE WHEN price >= 0 THEN 1 ELSE 0 END ) AS price_count, COALESCE( SUM( CASE WHEN is_stock_tracking_enabled = 1 THEN quantity ELSE 0 END ), 0 ) AS stock_total';
		}

		/**
		 * Fetch the page, then load the variant price range / stock total for every option-tracked
		 * product on it in one grouped query instead of two queries per rendered row.
		 */
		protected function get_data() {
			parent::get_data();
			$this->prime_variant_data();
			$this->prime_page_problems();
			$this->prime_photo_needs(); /* 6.0.8: the thumbnails' dots */
		}

		/**
		 * 6.0.8: the products on this page whose page shoppers can't open ( page_problem_sql() ), product id => its store page, for the
		 * flag beside the title ( wp_easycart_admin_store_links::row_flag_html() ).
		 *
		 * @var array
		 */
		private $page_problem_posts = array();

		/**
		 * 6.0.8: this page's products whose photos need a look ( product id => problem codes ), for the thumbnails' dots.
		 *
		 * @var array
		 */
		private $photo_needs = array();

		/** One query for the page's rows ( 6.0.8, wp_easycart_admin_product_photo_check::needing() ). */
		private function prime_photo_needs() {
			$this->photo_needs = array();
			if ( ! class_exists( 'wp_easycart_admin_product_photo_check' ) ) {
				return;
			}
			$ids = array();
			foreach ( (array) $this->results as $row ) {
				if ( ! empty( $row->product_id ) ) {
					$ids[] = (int) $row->product_id;
				}
			}
			$this->photo_needs = wp_easycart_admin_product_photo_check::needing( $ids );
		}

		/** One query for the page's rows ( 6.0.8 ). */
		private function prime_page_problems() {
			$this->page_problem_posts = array();
			if ( ! class_exists( 'wp_easycart_admin_store_links' ) || ! method_exists( 'wp_easycart_admin_store_links', 'row_flag_html' ) || ! wp_easycart_admin_store_links::can_use_editor() ) {
				return;
			}
			$ids = array();
			foreach ( (array) $this->results as $row ) {
				if ( ! empty( $row->product_id ) ) { /* page_problem_sql() keeps only switched-on products */
					$ids[] = (int) $row->product_id;
				}
			}
			$ids = array_values( array_unique( array_filter( $ids ) ) );
			if ( empty( $ids ) ) {
				return;
			}
			$rows = $this->wpdb->get_results( 'SELECT product_id, post_id FROM ec_product WHERE product_id IN ( ' . implode( ',', $ids ) . ' ) AND ' . self::page_problem_sql() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int)-cast ids and the fixed SQL of page_problem_sql().
			foreach ( (array) $rows as $row ) {
				$this->page_problem_posts[ (int) $row->product_id ] = (int) $row->post_id;
			}
			/* Their pages and meta in two queries ( each flag reads its page, its backlink and its old addresses ). */
			$posts = array_values( array_filter( $this->page_problem_posts ) );
			if ( $posts && function_exists( '_prime_post_caches' ) ) {
				_prime_post_caches( $posts, false, true );
			}
		}

		/**
		 * 6.0.4: unsaved new-product drafts are never listed ( wp_easycart_product_drafts ).
		 *
		 * @return string
		 */
		protected function base_where() {
			return function_exists( 'wp_easycart_product_draft_sql' ) ? wp_easycart_product_draft_sql( 'ec_product' ) : '';
		}

		private function prime_variant_data() {
			$ids = array();
			foreach ( (array) $this->results as $row ) {
				if ( ! empty( $row->use_optionitem_quantity_tracking ) && ! empty( $row->product_id ) ) {
					$ids[] = (int) $row->product_id;
				}
			}
			$ids = array_values( array_unique( array_filter( $ids ) ) );
			if ( empty( $ids ) ) {
				return;
			}
			foreach ( $ids as $id ) {
				$this->variant_cache[ $id ] = null;
			}
			$rows = $this->wpdb->get_results( 'SELECT product_id, ' . self::variant_aggregate_select() . ' FROM ec_optionitemquantity WHERE is_enabled = 1 AND product_id IN ( ' . implode( ',', $ids ) . ' ) GROUP BY product_id' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- static aggregate SQL plus an implode of (int)-cast product ids.
			foreach ( (array) $rows as $r ) {
				$this->variant_cache[ (int) $r->product_id ] = $r;
			}
		}

		/**
		 * Variant price range and tracked stock for one product: from the per-page cache when the
		 * row came through get_data(), otherwise ( get_row_html() after a quick edit ) one lookup.
		 *
		 * @param int $product_id Product.
		 * @return array min_price, max_price ( float ), price_count, stock_total ( int ).
		 */
		private function variant_data( $product_id ) {
			$product_id = (int) $product_id;
			if ( ! array_key_exists( $product_id, $this->variant_cache ) ) {
				$this->variant_cache[ $product_id ] = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT ' . self::variant_aggregate_select() . ' FROM ec_optionitemquantity WHERE product_id = %d AND is_enabled = 1', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- variant_aggregate_select() is a static column list; the id goes through prepare().
			}
			$row = $this->variant_cache[ $product_id ];
			return array(
				'min_price'   => ( $row && null !== $row->min_price ) ? (float) $row->min_price : 0.0,
				'max_price'   => ( $row && null !== $row->max_price ) ? (float) $row->max_price : 0.0,
				'price_count' => $row ? (int) $row->price_count : 0,
				'stock_total' => $row ? (int) $row->stock_total : 0,
			);
		}

		protected function get_health_filter_where( $filter_key ) {
			switch ( $filter_key ) {
				case 'active':
					return 'ec_product.activate_in_store = 1';
				case 'inactive':
					return 'ec_product.activate_in_store = 0';
				case 'out_of_stock':
					return 'ec_product.show_stock_quantity = 1 AND ec_product.stock_quantity <= 0';
				case 'low_stock':
					return 'ec_product.show_stock_quantity = 1 AND ec_product.stock_quantity > 0 AND ec_product.stock_quantity <= ' . (int) self::low_stock_threshold();
				case 'no_image':
					return 'NOT ' . self::get_has_image_sql();
				case 'zero_price':
					return 'ec_product.price <= 0';
				case 'page_problems':
					return self::page_problem_sql();
				case 'photo_problems':
					return class_exists( 'wp_easycart_product_photo_scan' ) ? wp_easycart_product_photo_scan::product_sql() : '1 = 0'; /* 6.0.8: Diagnostics › Product photos */
				case 'incomplete':
					$where = "(ec_product.title = '' OR ec_product.title IS NULL OR ec_product.price <= 0 OR NOT " . self::get_has_image_sql() . " OR ec_product.description = '' OR ec_product.description IS NULL OR ec_product.short_description = '' OR ec_product.short_description IS NULL OR ec_product.model_number = '' OR ec_product.model_number IS NULL OR (SELECT COUNT(*) FROM ec_categoryitem WHERE ec_categoryitem.product_id = ec_product.product_id) = 0)";
					if ( 'square' == get_option( 'ec_option_payment_process_method' ) && get_option( 'ec_option_square_auto_product_sync' ) ) {
						$where .= ' AND (ec_product.square_id IS NULL OR ec_product.square_id = "")';
					}
					return $where;
				case 'no_short_description':
				case 'no_description':
				case 'no_category':
				case 'no_sku':
				case 'no_title':
					/* 6.0.5 ( admin review L6 ): one reason a product is Incomplete. */
					$ec_reasons = self::incomplete_reasons();
					$where      = $ec_reasons[ $filter_key ];
					if ( 'square' == get_option( 'ec_option_payment_process_method' ) && get_option( 'ec_option_square_auto_product_sync' ) ) {
						$where .= ' AND (ec_product.square_id IS NULL OR ec_product.square_id = "")';
					}
					return $where;
				case 'on_sale':
					return 'ec_product.list_price > 0 AND ec_product.list_price > ec_product.price';
				/* 6.0.1: downloadable products whose file name was lost ( the recovery notice links here ). */
				case 'download_missing':
					return "ec_product.is_download = 1 AND ( ec_product.download_file_name IS NULL OR ec_product.download_file_name = '' ) AND NOT ( ec_product.is_amazon_download = 1 AND ec_product.amazon_key IS NOT NULL AND ec_product.amazon_key <> '' )";
				case 'square_synced':
					return "ec_product.square_id IS NOT NULL AND ec_product.square_id != ''";
				/* 6.0.7 ( Payments and Taxes plan, D12 ): Settings › Taxes counts products by how they are taxed and links each count here. */
				case 'tax_taxable':
					return 'ec_product.is_taxable = 1';
				case 'tax_untaxed':
					return 'ec_product.is_taxable = 0';
				case 'tax_vat':
					return 'ec_product.vat_rate <> 0';
				case 'tax_novat':
					return 'ec_product.vat_rate = 0';
				case 'tax_vat_standard':
					$known = class_exists( 'wp_easycart_tax_classes' ) ? array_keys( wp_easycart_tax_classes::classes() ) : array();
					return 'ec_product.vat_rate <> 0' . ( $known ? " AND ec_product.tax_class NOT IN ( '" . implode( "', '", array_map( 'esc_sql', $known ) ) . "' )" : '' );
				case 'tax_tic':
					return "ec_product.TIC <> '' AND ec_product.TIC <> '00000'";
				default:
					if ( 0 === strpos( $filter_key, 'tax_vat_' ) && class_exists( 'wp_easycart_tax_classes' ) && array_key_exists( substr( $filter_key, 8 ), wp_easycart_tax_classes::classes() ) ) {
						return "ec_product.vat_rate <> 0 AND ec_product.tax_class = '" . esc_sql( substr( $filter_key, 8 ) ) . "'";
					}
					return '';
			}
		}

		/**
		 * Catalog cross-links: `option_set={id}` ( from Option Sets ) and `menu={level}:{id}`
		 * ( from Menus ) narrow the list and show a removable scope chip above the toolbar.
		 * The params ride along through search / sort / paging via get_vars + query_params.
		 */
		protected $catalog_scope = null;

		protected function apply_catalog_scope() {
			global $wpdb;
			$this->set_get_vars( array( 'option_set', 'menu' ) );
			if ( isset( $_GET['option_set'] ) && (int) $_GET['option_set'] > 0 ) {
				$id = (int) $_GET['option_set'];
				$name = $wpdb->get_var( $wpdb->prepare( 'SELECT option_name FROM ec_option WHERE option_id = %d', $id ) );
				$this->set_custom_where( $wpdb->prepare( ' AND ( ec_product.option_id_1 = %d OR ec_product.option_id_2 = %d OR ec_product.option_id_3 = %d OR ec_product.option_id_4 = %d OR ec_product.option_id_5 = %d OR EXISTS ( SELECT 1 FROM ec_option_to_product otp WHERE otp.product_id = ec_product.product_id AND otp.option_id = %d ) )', $id, $id, $id, $id, $id, $id ) );
				$this->catalog_scope = array(
					'param' => 'option_set',
					/* translators: %s: option set name */
					'label' => sprintf( __( 'Using option set “%s”', 'wp-easycart' ), $name ? wp_unslash( $name ) : '#' . $id ),
					'back'  => admin_url( 'admin.php?page=wp-easycart-products&subpage=option&ec_admin_form_action=edit&option_id=' . $id ),
					'back_label' => __( 'Open option set', 'wp-easycart' ),
				);
			} else if ( isset( $_GET['menu'] ) && preg_match( '/^([123]):(\d+)$/', (string) $_GET['menu'], $m ) ) {
				$level = (int) $m[1]; $id = (int) $m[2]; $k = 'menulevel' . $level . '_id';
				$name = $wpdb->get_var( $wpdb->prepare( "SELECT name FROM ec_menulevel{$level} WHERE {$k} = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $level is an int restricted to 1-3 by the preg_match above; $k is derived from it.
				/* Product columns are menulevel{PATH}_id_{LEVEL}: match this level's segment in any of the three paths */
				$this->set_custom_where( $wpdb->prepare( " AND ( ec_product.menulevel1_id_{$level} = %d OR ec_product.menulevel2_id_{$level} = %d OR ec_product.menulevel3_id_{$level} = %d )", $id, $id, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $level is an int restricted to 1-3 by the preg_match above.
				$this->catalog_scope = array(
					'param' => 'menu',
					/* translators: %s: menu name */
					'label' => sprintf( __( 'In menu “%s”', 'wp-easycart' ), $name ? wp_unslash( $name ) : '#' . $id ),
					'back'  => admin_url( 'admin.php?page=wp-easycart-products&subpage=menus&ec_admin_form_action=edit&level=' . $level . '&menu_id=' . $id ),
					'back_label' => __( 'Open menu', 'wp-easycart' ),
				);
			}
		}

		/**
		 * Text repair banner: older saves stacked backslashes on quotes ( no wp_unslash ) and copied the description into
		 * the post excerpt on every save. Shows once per admin until dismissed; the fix is a single AJAX call.
		 */
		protected function print_repair_banner() {
			global $wpdb;
			if ( get_user_meta( get_current_user_id(), 'ecv2_product_text_repair_dismissed', true ) ) { return; }
			$n = get_transient( 'ecv2_product_text_repair_count' );
			if ( false === $n ) {
				$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_product p LEFT JOIN {$wpdb->posts} po ON po.ID = p.post_id WHERE LOCATE( CHAR(92,34), p.description ) > 0 OR LOCATE( CHAR(92,39), p.description ) > 0 OR LOCATE( CHAR(92,34), p.short_description ) > 0 OR LOCATE( CHAR(92,39), p.short_description ) > 0 OR LOCATE( CHAR(92,34), p.specifications ) > 0 OR LOCATE( CHAR(92,39), p.specifications ) > 0 OR LOCATE( CHAR(92,34), COALESCE( po.post_excerpt, '' ) ) > 0 OR LOCATE( CHAR(92,39), COALESCE( po.post_excerpt, '' ) ) > 0 OR ( po.post_excerpt IS NOT NULL AND po.post_excerpt != '' AND CAST( po.post_excerpt AS BINARY ) = CAST( p.description AS BINARY ) )" ); /* CHAR(92,34) / CHAR(92,39) = a backslash followed by " or ' ( what the old save bug left ), avoids LIKE-escaping games. CAST AS BINARY: wp_posts and ec_product often use different collations ( "Illegal mix of collations" ), and an auto-copied excerpt is a byte-for-byte copy anyway. */
				set_transient( 'ecv2_product_text_repair_count', $n, 6 * HOUR_IN_SECONDS ); // Full-table scan: once every few hours, not on every list load.
			}
			$n = (int) $n;
			if ( ! $n ) { return; }
			echo '<div class="ecv2-repair-banner" id="ecv2-product-text-repair" data-nonce="' . esc_attr( wp_create_nonce( 'wp-easycart-ecv2-product-text-repair' ) ) . '"><span class="dashicons dashicons-tool"></span><div class="ecv2-repair-banner-text"><b>' . esc_html( sprintf( _n( '%d product has text that needs a one-time clean-up.', '%d products have text that needs a one-time clean-up.', $n, 'wp-easycart' ), $n ) ) . '</b> ' . esc_html__( 'An older version added a backslash to quotes on every save and copied the description into the post excerpt, which some themes print above the product. The fix removes the extra backslashes and clears excerpts that are just a copy of the description; excerpts you wrote yourself are kept.', 'wp-easycart' ) . '</div><div class="ecv2-repair-banner-actions"><button type="button" class="ecv2-btn ecv2-btn-primary ecv2-btn-sm" onclick="ecv2_product_text_repair( this );">' . esc_html__( 'Fix now', 'wp-easycart' ) . '</button><button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" onclick="ecv2_product_text_repair_dismiss( this );">' . esc_html__( 'Dismiss', 'wp-easycart' ) . '</button></div></div>';
		}

		protected function print_toolbar() {
			$this->print_repair_banner();
			$this->print_incomplete_reasons();
			$this->print_page_problems_bar();
			$this->print_photo_problems_bar();
			if ( $this->catalog_scope ) {
				$clear = remove_query_arg( array( $this->catalog_scope['param'], 'pagenum' ) );
				echo '<div class="ecv2-scope-bar"><span class="ecv2-scope-chip"><span class="dashicons dashicons-filter"></span>' . esc_html( $this->catalog_scope['label'] )
					. '<span class="ecv2-scope-count">' . esc_html( sprintf( _n( '%d product', '%d products', (int) $this->record_count, 'wp-easycart' ), (int) $this->record_count ) ) . '</span>'
					. '<a class="ecv2-scope-clear" href="' . esc_url( $clear ) . '" title="' . esc_attr__( 'Show all products', 'wp-easycart' ) . '"><span class="dashicons dashicons-no-alt"></span></a></span>'
					. '<a class="ecv2-scope-back" href="' . esc_url( $this->catalog_scope['back'] ) . '">' . esc_html( $this->catalog_scope['back_label'] ) . ' <span class="dashicons dashicons-arrow-right-alt2"></span></a></div>';
			}
			parent::print_toolbar();
		}

		protected function get_filter_callback_where( $filter_index, $value ) {
			$filter = isset( $this->filters[ $filter_index ] ) ? $this->filters[ $filter_index ] : null;
			if ( ! $filter ) {
				return '';
			}

			$filter_label = isset( $filter['label'] ) ? $filter['label'] : '';
			/* 6.0.4: by key ( the label is translated ); a filter without one still goes by its English label. */
			$filter_key = isset( $filter['key'] ) ? (string) $filter['key'] : '';
			if ( '' === $filter_key ) {
				$lower = strtolower( $filter_label );
				if ( false !== strpos( $lower, 'stock' ) && false === strpos( $lower, 'price' ) ) {
					$filter_key = 'stock';
				} elseif ( false !== strpos( $lower, 'price' ) ) {
					$filter_key = 'price';
				} elseif ( false !== strpos( $lower, 'completeness' ) ) {
					$filter_key = 'completeness';
				}
			}

			// Product type filter ( 6.0.4 ).
			if ( 'product_type' === $filter_key ) {
				return wp_easycart_admin_product_types::where_sql( sanitize_key( $value ) );
			}

			// Stock filter.
			if ( 'stock' === $filter_key ) {
				$value = sanitize_key( $value );
				switch ( $value ) {
					case 'instock':
						return 'ec_product.show_stock_quantity = 1 AND ec_product.stock_quantity > 0';
					case 'low':
						return 'ec_product.show_stock_quantity = 1 AND ec_product.stock_quantity > 0 AND ec_product.stock_quantity <= ' . (int) self::low_stock_threshold();
					case 'oos':
						return 'ec_product.show_stock_quantity = 1 AND ec_product.stock_quantity <= 0';
				}
			}

			// Price range filter (value format: "min-max").
			if ( 'price' === $filter_key ) {
				$value = sanitize_text_field( $value );
				$parts = explode( '-', $value, 2 );
				$min = isset( $parts[0] ) && is_numeric( $parts[0] ) ? floatval( $parts[0] ) : null;
				$max = isset( $parts[1] ) && is_numeric( $parts[1] ) ? floatval( $parts[1] ) : null;
				$clauses = array();
				if ( null !== $min ) {
					$clauses[] = $this->wpdb->prepare( 'ec_product.price >= %f', $min );
				}
				if ( null !== $max ) {
					$clauses[] = $this->wpdb->prepare( 'ec_product.price <= %f', $max );
				}
				return ! empty( $clauses ) ? implode( ' AND ', $clauses ) : '';
			}

			// Completeness filter.
			if ( 'completeness' === $filter_key ) {
				$value = sanitize_key( $value );
				// Build a scoring expression: count how many of the SCORE_FIELDS pass.
				$total_fields = count( self::SCORE_FIELDS );
				$case_parts = array();
				foreach ( self::SCORE_FIELDS as $field => $meta ) {
					if ( $meta['check'] === 'greater_zero' ) {
						if ( $field === 'category_count' ) {
							$case_parts[] = 'CASE WHEN (SELECT COUNT(*) FROM ec_categoryitem WHERE ec_categoryitem.product_id = ec_product.product_id) > 0 THEN 1 ELSE 0 END';
						} else {
							$case_parts[] = 'CASE WHEN ec_product.' . $field . ' > 0 THEN 1 ELSE 0 END';
						}
					} else if ( $meta['check'] === 'has_image' ) {
						$case_parts[] = 'CASE WHEN ' . self::get_has_image_sql() . ' THEN 1 ELSE 0 END';
					} else {
						$case_parts[] = "CASE WHEN ec_product." . $field . " IS NOT NULL AND ec_product." . $field . " != '' THEN 1 ELSE 0 END";
					}
				}
				$score_expr = '((' . implode( ' + ', $case_parts ) . ') * 100 / ' . $total_fields . ')';
				switch ( $value ) {
					case 'complete':
						return $score_expr . ' >= 85';
					case 'needs_work':
						return $score_expr . ' >= 50 AND ' . $score_expr . ' < 85';
					case 'incomplete':
						return $score_expr . ' < 50';
				}
			}

			return '';
		}

		private function get_completeness_select() {
			// SQL to calculate completeness on-the-fly is too complex; we calculate in PHP.
			return '0 AS completeness_score';
		}

		/** Largest manufacturer list printed into a select. @since 6.0.0 */
		const MANUFACTURER_OPTION_CAP = 500;

		/** True once get_manufacturer_options() found more manufacturers than the cap. @since 6.0.0 */
		private $manufacturers_truncated = false;

		/** One fetch per page: the first MANUFACTURER_OPTION_CAP manufacturers by name. */
		private $manufacturer_options = null;

		/**
		 * Manufacturer choices for the filter drawer and the bulk-edit modal, capped at
		 * MANUFACTURER_OPTION_CAP rows so a large brand list never prints in full. The
		 * selected manufacturer is always included so an active filter keeps its label.
		 *
		 * @param int $selected_id Manufacturer to keep even when it falls outside the cap.
		 * @return array[] { value, label }
		 */
		private function get_manufacturer_options( $selected_id = 0 ) {
			global $wpdb;
			if ( null === $this->manufacturer_options ) {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT manufacturer_id AS value, name AS label FROM ec_manufacturer ORDER BY name ASC LIMIT %d', self::MANUFACTURER_OPTION_CAP + 1 ) );
				$rows = is_array( $rows ) ? $rows : array();
				$this->manufacturers_truncated = ( count( $rows ) > self::MANUFACTURER_OPTION_CAP );
				if ( $this->manufacturers_truncated ) {
					array_pop( $rows );
				}
				$this->manufacturer_options = array();
				foreach ( $rows as $m ) {
					$this->manufacturer_options[] = array( 'value' => (string) $m->value, 'label' => (string) $m->label );
				}
			}
			$options = $this->manufacturer_options;
			$selected_id = (int) $selected_id;
			if ( $selected_id > 0 ) {
				$found = false;
				foreach ( $options as $option ) {
					if ( (int) $option['value'] === $selected_id ) {
						$found = true;
						break;
					}
				}
				if ( ! $found ) {
					$name = $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ec_manufacturer WHERE manufacturer_id = %d', $selected_id ) );
					array_unshift( $options, array( 'value' => (string) $selected_id, 'label' => ( null !== $name ) ? (string) $name : '#' . $selected_id ) );
				}
			}
			return $options;
		}

		public static function is_square_locked( $result ) {
			if ( 'square' !== get_option( 'ec_option_payment_process_method' ) ) {
				return false;
			}
			if ( ! get_option( 'ec_option_square_auto_product_sync' ) && ! get_option( 'ec_option_square_auto_sync' ) ) {
				return false;
			}
			return ( isset( $result->square_id ) && '' !== $result->square_id );
		}

		public static function square_inactive_reason_text() {
			return __( 'Hidden in Square. This product is hidden or unavailable in your Square dashboard, so it is not active in your store. Change its visibility in Square to activate it.', 'wp-easycart' );
		}

		private function print_status_toggle_locked( $result, $extra_cls = '' ) {
			$checked    = (bool) $result->is_visible;
			$lock_title = $checked
				? esc_attr__( 'Active status is managed by Square — change it in your Square dashboard.', 'wp-easycart' )
				: esc_attr( self::square_inactive_reason_text() );

			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $lock_title is built from esc_attr__() / esc_attr() above.
			echo '<span class="ecv2-toggle-locked-wrap" title="' . $lock_title . '" style="display:inline-flex;align-items:center;gap:6px;cursor:not-allowed !important;">';
			echo '<label class="ecv2-toggle ecv2-toggle-locked' . ( $extra_cls ? ' ' . esc_attr( $extra_cls ) : '' ) . '" title="' . $lock_title . '" style="opacity:.7;cursor:not-allowed !important;">';
			echo '<input type="checkbox"' . checked( $checked, true, false ) . ' disabled="disabled" tabindex="-1" title="' . $lock_title . '" style="cursor:not-allowed !important;pointer-events:none;" />';
			echo '<span class="ecv2-toggle-slider" title="' . $lock_title . '" style="cursor:not-allowed !important;"></span>';
			echo '</label>';
			if ( ! $checked ) {
				echo '<span class="ecv2-status-reason" title="' . $lock_title . '" style="display:inline-flex;align-items:center;gap:3px;font-size:11px;line-height:1;color:#b32d2e;white-space:nowrap;cursor:not-allowed !important;">';
				// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<span class="dashicons dashicons-hidden" style="font-size:14px;width:14px;height:14px;"></span>';
				echo esc_html__( 'Hidden in Square', 'wp-easycart' );
				echo '</span>';
			}
			echo '</span>';
		}

		public static function is_square_active_locked( $result ) {
			if ( ! self::is_square_locked( $result ) ) {
				return false;
			}
			if ( get_option( 'ec_option_square_sync_block_active_change' ) ) {
				return false;
			}
			return true;
		}

		/**
		 * Render a single list row for one product, using the exact SELECT and
		 * cell renderers the table uses. Used by the quick-edit slideout to swap
		 * the saved row in place so every badge and toggle matches the database.
		 *
		 * @param int $product_id Product to render.
		 * @return string <tr>…</tr> or '' when the product is missing.
		 */
		public function get_row_html( $product_id ) {
			$product_id = (int) $product_id;
			if ( $product_id <= 0 ) {
				return '';
			}
			if ( empty( $this->list_columns ) ) {
				$this->setup();
			}
			$this->set_custom_where( ' AND ec_product.product_id = ' . $product_id );
			$this->current_page = 1;
			$this->perpage      = 1;
			$result = $this->wpdb->get_row( $this->get_query() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- query is built by the base table builder from static columns, a whitelisted sort column and the int-cast product_id WHERE set above.
			if ( ! $result ) {
				return '';
			}
			ob_start();
			$this->print_table_row( $result );
			return ob_get_clean();
		}

		/**
		 * Override parent to add Square sync data attribute and lock class on table rows.
		 */
		protected function print_table_row( $result ) {
			$row_id = $result->{ $this->key };
			$is_square = self::is_square_locked( $result );
			$extra_class = $is_square ? ' ecv2-row-square-locked' : '';
			$is_visible = isset( $result->is_visible ) ? (bool) $result->is_visible : true;
			if ( ! $is_visible ) {
				$extra_class .= ' ecv2-row-inactive';
			}
			$square_attr = $is_square ? ' data-square-synced="1"' : '';
			/* 6.0.2: a product another service manages ( e.g. a fulfillment partner ): which fields it owns, for the row's editors. */
			$square_attr .= class_exists( 'wp_easycart_product_lock' ) ? wp_easycart_product_lock::row_attributes( (int) $row_id ) : '';

			echo '<tr class="ecv2-row' . esc_attr( $extra_class ) . '" data-id="' . esc_attr( $row_id ) . '"' . $square_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $square_attr is a static literal attribute, attributes escaped by row_attributes(), or ''.

			// Checkbox — always available for bulk actions (delete, activate, deactivate, export).
			echo '<td class="ecv2-col-check"><input type="checkbox" name="bulk[]" value="' . esc_attr( $row_id ) . '" class="ecv2-row-check" /></td>';
 
			// Data columns.
			foreach ( $this->list_columns as $col ) {
				if ( isset( $col['format'] ) && $col['format'] === 'hidden' ) {
					continue;
				}
				$extra_classes = '';
				if ( isset( $col['tablet_hide'] ) && $col['tablet_hide'] ) {
					$extra_classes .= ' ecv2-hide-tablet';
				}
				if ( isset( $col['laptop_hide'] ) && $col['laptop_hide'] ) {
					$extra_classes .= ' ecv2-hide-laptop';
				}
				// Disable inline editing for Square-locked products.
				$editable_attr = '';
				if ( ! $is_square && in_array( $col['name'], $this->inline_editable_columns ) ) {
					$editable_attr = ' data-editable="true" data-field="' . esc_attr( $col['name'] ) . '"';
				}
				echo '<td class="ecv2-cell ecv2-cell-' . esc_attr( $col['name'] ) . $extra_classes . '"' . $editable_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra_classes is only static literal class names.
				$this->print_cell_content( $result, $col );
				echo '</td>';
			}
 
			// Actions.
			echo '<td class="ecv2-col-actions">';
			$this->print_row_actions( $result );
			echo '</td>';
 
			echo '</tr>';
		}

		protected function print_cell_content( $result, $col ) {
			switch ( $col['format'] ) {
				case 'product_image':
					$this->print_product_image( $result );
					break;
				case 'product_title':
					$this->print_product_title( $result, $col );
					break;
				case 'sku_chip':
					$this->print_sku_chip( $result );
					break;
				case 'product_price':
					$this->print_product_price( $result );
					break;
				case 'stock_badge':
					$this->print_stock_badge( $result );
					break;
				case 'status_toggle':
					$this->print_status_toggle( $result );
					break;
				case 'completeness_ring':
					$this->print_completeness_ring( $result );
					break;
				case 'category_tag':
					$this->print_category_tag( $result );
					break;
				case 'product_price_compact':
					$this->print_product_price_compact( $result );
					break;
				case 'status_toggle_sm':
					$this->print_status_toggle_sm( $result );
					break;
				default:
					if ( isset( $col['format'] ) && '' !== (string) $col['format'] && has_action( 'wp_easycart_admin_product_list_cell_' . $col['format'] ) ) {
						/**
						 * Print the cell of a column added through wp_easycart_admin_product_list_columns ( escape the output ).
						 *
						 * @since 6.0.2
						 * @param object $result The product row ( the list's SELECT, including the column's own 'select' ).
						 * @param array  $col    The column definition.
						 */
						do_action( 'wp_easycart_admin_product_list_cell_' . $col['format'], $result, $col );
						break;
					}
					parent::print_cell_content( $result, $col );
					break;
			}
		}

		public static function resolve_thumbnail_url( $result ) {
			// 1. Optionitem images take priority when enabled.
			if ( ! empty( $result->use_optionitem_images ) ) {
				// Try optionitem product_images CSV first.
				if ( ! empty( $result->oi_first_product_images ) ) {
					$url = self::resolve_first_from_csv( $result->oi_first_product_images, (object) array( 'image1' => isset( $result->oi_first_image1 ) ? $result->oi_first_image1 : '' ) );
					if ( $url ) {
						return $url;
					}
				}
				// Try optionitem legacy image1.
				if ( ! empty( $result->oi_first_image1 ) ) {
					return self::get_image_url( $result->oi_first_image1 );
				}
			}

			// 2. Product-level product_images CSV (pro gallery).
			if ( ! empty( $result->product_images ) ) {
				$url = self::resolve_first_from_csv( $result->product_images, $result ); /* 6.0.3: its image1 to image5 entries too */
				if ( $url ) {
					return $url;
				}
			}

			// 3. Legacy image1.
			if ( ! empty( $result->image1 ) ) {
				return self::get_image_url( $result->image1 );
			}

			// 4. Fallback: image2-5.
			for ( $i = 2; $i <= 5; $i++ ) {
				$field = 'image' . $i;
				if ( isset( $result->$field ) && ! empty( $result->$field ) ) {
					$val = $result->$field;
					if ( substr( $val, 0, 7 ) === 'http://' || substr( $val, 0, 8 ) === 'https://' ) {
						return $val;
					}
					return plugins_url( '/wp-easycart-data/products/pics' . $i . '/' . $val, EC_PLUGIN_DATA_DIRECTORY );
				}
			}

			return '';
		}

		/**
		 * Given a product_images CSV string, resolve the first displayable image URL.
		 *
		 * 6.0.3: an image1 to image5 entry is the row's own picture column ( pass the row; without it they are skipped, as
		 * before ) and a video entry its poster, as the storefront shows them. A gallery of just image3 showed image1.
		 *
		 * @param string      $csv The gallery.
		 * @param object|null $row The row the gallery belongs to ( its image1 to image5 ).
		 * @return string
		 */
		public static function resolve_first_from_csv( $csv, $row = null ) {
			$row   = ( null !== $row ) ? (object) $row : null;
			$items = explode( ',', $csv );
			foreach ( $items as $item ) {
				$item = trim( $item );
				if ( empty( $item ) ) {
					continue;
				}

				// Videos: their poster when there is one.
				if ( substr( $item, 0, 6 ) === 'video:' || substr( $item, 0, 8 ) === 'youtube:' || substr( $item, 0, 6 ) === 'vimeo:' ) {
					$poster = class_exists( 'wp_easycart_product_image' ) ? wp_easycart_product_image::token_url( $item, (object) array(), 'medium' ) : '';
					if ( '' !== $poster ) {
						return $poster;
					}
					continue;
				}

				// WordPress media library attachment ID.
				if ( is_numeric( $item ) ) {
					$attachment = wp_get_attachment_image_src( (int) $item, 'medium' );
					if ( $attachment ) {
						return $attachment[0];
					}
					continue;
				}

				// image: prefixed URL.
				if ( substr( $item, 0, 6 ) === 'image:' ) {
					return substr( $item, 6 );
				}

				// Legacy image1-5 references: the row's own picture column.
				if ( preg_match( '/^image([1-5])$/', $item, $match ) ) {
					$field = 'image' . $match[1];
					if ( null !== $row && isset( $row->$field ) && '' !== trim( (string) $row->$field ) ) {
						return self::slot_image_url( (string) $row->$field, (int) $match[1] );
					}
					continue;
				}

				// External/full URL.
				if ( substr( $item, 0, 7 ) === 'http://' || substr( $item, 0, 8 ) === 'https://' ) {
					return $item;
				}
			}

			return '';
		}

		/**
		 * A picture column's address: a web address as it is, a file name in wp-easycart-data/products/picsN.
		 *
		 * @since 6.0.3
		 * @param string $value Stored value.
		 * @param int    $slot  1 to 5.
		 * @return string
		 */
		private static function slot_image_url( $value, $slot ) {
			if ( substr( $value, 0, 7 ) === 'http://' || substr( $value, 0, 8 ) === 'https://' ) {
				return $value;
			}
			return plugins_url( '/wp-easycart-data/products/pics' . $slot . '/' . $value, EC_PLUGIN_DATA_DIRECTORY );
		}

		private function print_product_image( $result ) {
			$image_url = self::resolve_thumbnail_url( $result );
			$product_id = (int) $result->product_id;
			$is_square = self::is_square_locked( $result );

			if ( $is_square ) {
				// Square-locked: show image but no click-to-edit, no camera overlay.
				echo '<div class="ecv2-image-wrap ecv2-image-wrap-locked" title="' . esc_attr__( 'Images managed by Square', 'wp-easycart' ) . '">';
				if ( $image_url ) {
					echo '<img src="' . esc_url( $image_url ) . '" alt="" class="ecv2-product-thumb" loading="lazy" onerror="ecv2_image_error(this);" />';
				} else {
					echo '<div class="ecv2-product-thumb-placeholder"><span class="dashicons dashicons-format-image"></span></div>';
				}
				echo '<span class="ecv2-image-lock-icon"><span class="dashicons dashicons-lock"></span></span>';
				echo '</div>';
				return;
			}

			$image_nonce = wp_create_nonce( 'wp-easycart-ecv2-image-manager-' . $product_id );
			/* 6.0.8: WP EasyCart PRO's camera button opens its Manage Images window; without one the thumbnail itself opens the
			   Photos panel ( product-photo-check-v2.js ), so it is a button then. The dot: a photo needs a look. */
			ob_start();
			do_action( 'wp_easycart_admin_ecv2_product_image_edit_trigger', $product_id, 'table' );
			$trigger = (string) ob_get_clean();
			$panel   = '' === trim( $trigger ) && class_exists( 'wp_easycart_admin_product_photo_check' ) && wp_easycart_admin_product_photo_check::can_use();
			/* translators: %s: product name */
			$panel_attrs = $panel ? ' role="button" tabindex="0" aria-label="' . esc_attr( sprintf( __( 'Photos of %s', 'wp-easycart' ), wp_strip_all_tags( wp_unslash( (string) $result->title ) ) ) ) . '"' : '';
			echo '<div class="ecv2-image-wrap' . ( $panel ? ' ecpc-opens' : '' ) . '" data-product-id="' . esc_attr( $product_id ) . '" data-image-nonce="' . esc_attr( $image_nonce ) . '"' . $panel_attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $panel_attrs is built from esc_attr().
			if ( $image_url ) {
				echo '<img src="' . esc_url( $image_url ) . '" alt="" class="ecv2-product-thumb" loading="lazy" onerror="ecv2_image_error(this);" />';
			} else {
				echo '<div class="ecv2-product-thumb-placeholder"><span class="dashicons dashicons-format-image"></span></div>';
			}
			echo $trigger; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the trigger's own markup ( WP EasyCart PRO escapes it ).
			if ( isset( $this->photo_needs[ $product_id ] ) && class_exists( 'wp_easycart_admin_product_photo_check' ) ) {
				echo wp_easycart_admin_product_photo_check::dot( $this->photo_needs[ $product_id ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dot() escapes its words.
			}
			echo '</div>';
		}

		private function print_product_title( $result, $col ) {
			$edit_url = $this->get_url( $this->key, $result->product_id, false, 'ec_admin_form_action', 'edit' );
			$duplicate_url = $this->get_url( $this->key, $result->product_id, false, 'ec_admin_form_action', 'duplicate-product' );
			$delete_url = $this->get_url( $this->key, $result->product_id, false, 'ec_admin_form_action', 'delete-product' );
			$is_square = self::is_square_locked( $result );

			echo '<div class="ecv2-product-title-wrap">';
			$page_flag = isset( $this->page_problem_posts[ (int) $result->product_id ] ); /* 6.0.8: the name and its page flag on one line */
			if ( $page_flag ) {
				echo '<span class="ecsl2-titleline">';
			}

			if ( $is_square ) {
				// Square logo inline with title + lock chip.
				echo '<span class="ecv2-square-title-badge">';
				echo '<img src="' . esc_url( plugins_url( 'wp-easycart/admin/images/square-logo.png' ) ) . '" alt="" class="ecv2-square-title-logo" />';
				echo '<span class="dashicons dashicons-lock ecv2-square-title-lock"></span>';
				echo esc_html( strip_tags( wp_unslash( $result->title ) ) );
				echo '</span>';
			} else {
				echo '<span class="ecv2-product-title-text">';
				echo esc_html( strip_tags( wp_unslash( $result->title ) ) );
				echo '</span>';
			}
			/* 6.0.8: shoppers can't open its page: a flag that says why on hover, and shows the fix on a click ( Store links ). */
			if ( $page_flag ) {
				echo wp_easycart_admin_store_links::row_flag_html( (int) $result->product_id, $this->page_problem_posts[ (int) $result->product_id ], $edit_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
				echo '</span>';
			}
			/* 6.0.7: the seller's word for it, "eBook · 3 variations" ( D19 ); only for products made in the product builder. */
			$kind = class_exists( 'wp_easycart_admin_product_builder' ) ? wp_easycart_admin_product_builder::kind_label( $result ) : '';
			if ( '' !== $kind ) {
				$count = isset( $result->variation_count ) ? (int) $result->variation_count : 0;
				/* translators: %d: how many variations. */
				echo '<span class="ecv2-product-kind">' . esc_html( $kind . ( $count > 0 ? ' · ' . sprintf( _n( '%d variation', '%d variations', $count, 'wp-easycart' ), $count ) : '' ) ) . '</span>';
			}

			echo '<div class="ecv2-product-row-actions">';
			echo '<a href="' . esc_url( $edit_url ) . '" class="ecv2-row-action-link">' . esc_html__( 'Edit', 'wp-easycart' ) . '</a>';
			echo '<span class="ecv2-row-action-sep">|</span>';

			if ( $is_square ) {
				// Quick Edit disabled for Square-synced products.
				echo '<span class="ecv2-row-action-link ecv2-row-action-disabled" title="' . esc_attr__( 'Quick edit disabled — this product is synced with Square', 'wp-easycart' ) . '">' . esc_html__( 'Quick Edit', 'wp-easycart' ) . '</span>';
			} else {
				echo '<a href="#" class="ecv2-row-action-link" onclick="wp_easycart_open_quick_edit( \'product\', ' . esc_attr( (int) $result->product_id ) . ' ); return false;">' . esc_html__( 'Quick Edit', 'wp-easycart' ) . '</a>';
			}

			$view_url = $this->get_view_url( $result->product_id );
			if ( ! empty( $view_url ) ) {
				echo '<span class="ecv2-row-action-sep">|</span>';
				echo '<a href="' . esc_url( $view_url ) . '" class="ecv2-row-action-link" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View', 'wp-easycart' ) . '</a>';
			}

			echo '<span class="ecv2-row-action-sep">|</span>';
			echo '<a href="' . esc_url( $duplicate_url ) . '" class="ecv2-row-action-link">' . esc_html__( 'Duplicate', 'wp-easycart' ) . '</a>';
			echo '<span class="ecv2-row-action-sep">|</span>';
			echo '<a href="' . esc_url( $delete_url ) . '" class="ecv2-row-action-link ecv2-row-action-link-danger" onclick="return confirm(\'' . esc_attr__( 'Are you sure you want to delete this product?', 'wp-easycart' ) . '\');">' . esc_html__( 'Delete', 'wp-easycart' ) . '</a>';
			echo '</div>';
			echo '</div>';
		}

		private function print_sku_chip( $result ) {
			if ( ! empty( $result->model_number ) ) {
				echo '<span class="ecv2-sku-chip">' . esc_html( $result->model_number ) . '</span>';
			} else {
				echo '<span class="ecv2-sku-empty">—</span>';
			}
		}

		private function print_product_price( $result ) {
			$product_id = (int) $result->product_id;
			$is_square = self::is_square_locked( $result );

			// Square-locked: read-only price display, no click handler, no dropdown.
			if ( $is_square ) {
				echo '<div class="ecv2-price-cell ecv2-price-cell-locked" title="' . esc_attr__( 'Price managed by Square', 'wp-easycart' ) . '">';
				echo '<div class="ecv2-price-wrap">';
				echo '<span class="ecv2-price-current">' . esc_html( $GLOBALS['currency']->get_currency_display( $result->price ) ) . '</span>';
				if ( isset( $result->list_price ) && $result->list_price > 0 && $result->list_price != $result->price && $result->list_price > $result->price ) {
					echo ' <span class="ecv2-price-list">' . esc_html( $GLOBALS['currency']->get_currency_display( $result->list_price ) ) . '</span>';
				}
				echo ' <span class="dashicons dashicons-lock ecv2-cell-lock-icon"></span>';
				echo '</div>';
				echo '</div>';
				return;
			}

			$nonce = wp_create_nonce( 'wp-easycart-ecv2-price-edit-' . $product_id );
			$has_variant_pricing = false;
			$variant_price_min = 0;
			$variant_price_max = 0;
			$variant_price_count = 0;

			// Check for variant-level pricing when option item tracking is enabled ( one grouped query per page, see variant_data() ).
			if ( $result->use_optionitem_quantity_tracking ) {
				$variant_prices = $this->variant_data( $product_id );
				if ( $variant_prices['price_count'] > 0 ) {
					$has_variant_pricing = true;
					$variant_price_min = $variant_prices['min_price'];
					$variant_price_max = $variant_prices['max_price'];
					$variant_price_count = $variant_prices['price_count'];
				}
			}

			$volume_nonce  = wp_create_nonce( 'wp-easycart-ecv2-volume-pricing-' . $product_id );
			$b2b_nonce     = wp_create_nonce( 'wp-easycart-ecv2-b2b-pricing-' . $product_id );

			// Snapshot of every advanced-pricing field for one-shot slideout hydration.
			// Picked up in JS via JSON.parse( $cell.attr('data-advanced') ).
			$advanced_payload = array(
				'product_name'                 => isset( $result->title ) ? wp_unslash( (string) $result->title ) : '',
				'show_custom_price_range'      => ( ! empty( $result->show_custom_price_range ) && (int) $result->show_custom_price_range === 1 ) ? 1 : 0,
				'price_range_low'              => ( isset( $result->price_range_low ) && (float) $result->price_range_low > 0 ) ? number_format( (float) $result->price_range_low, 2, '.', '' ) : '',
				'price_range_high'             => ( isset( $result->price_range_high ) && (float) $result->price_range_high > 0 ) ? number_format( (float) $result->price_range_high, 2, '.', '' ) : '',
				'enable_price_label'           => isset( $result->enable_price_label ) ? (int) $result->enable_price_label : 0,
				'replace_price_label'          => ( ! empty( $result->replace_price_label ) && (int) $result->replace_price_label === 1 ) ? 1 : 0,
				'custom_price_label'           => isset( $result->custom_price_label ) ? (string) $result->custom_price_label : '',
				'login_for_pricing'            => ( ! empty( $result->login_for_pricing ) && (int) $result->login_for_pricing === 1 ) ? 1 : 0,
				'login_for_pricing_label'      => isset( $result->login_for_pricing_label ) ? (string) $result->login_for_pricing_label : '',
				'login_for_pricing_user_level' => isset( $result->login_for_pricing_user_level ) ? (string) $result->login_for_pricing_user_level : '',
				'tier_count'                   => isset( $result->tier_count ) ? (int) $result->tier_count : 0,
				'roleprice_count'              => isset( $result->roleprice_count ) ? (int) $result->roleprice_count : 0,
				'use_optionitem_quantity_tracking' => ( ! empty( $result->use_optionitem_quantity_tracking ) && (int) $result->use_optionitem_quantity_tracking === 1 ) ? 1 : 0,

			);

			echo '<div class="ecv2-price-cell" data-product-id="' . esc_attr( $product_id ) . '" data-nonce="' . esc_attr( $nonce ) . '" data-volume-nonce="' . esc_attr( $volume_nonce ) . '" data-b2b-nonce="' . esc_attr( $b2b_nonce ) . '" data-price="' . esc_attr( (float) $result->price ) . '" data-list-price="' . esc_attr( (float) $result->list_price ) . '" data-has-variant-pricing="' . esc_attr( $has_variant_pricing ? 1 : 0 ) . '" data-advanced="' . esc_attr( wp_json_encode( $advanced_payload ) ) . '">';

			if ( $has_variant_pricing ) {
				$variant_gate = ecv2_get_variant_tracking_gate();
				$variant_tracking_enabled = ( 'enabled' === $variant_gate['state'] );
				$variant_badge_onclick    = $variant_tracking_enabled ? 'ecv2_open_variant_from_badge( this ); return false;' : 'show_pro_required(); return false;';

				echo '<div class="ecv2-price-cell-main">';
				echo '<button type="button" class="ecv2-price-badge-btn" onclick="ecv2_open_price_editor( this );">';
				echo '<div class="ecv2-price-wrap">';
				if ( $variant_price_min === $variant_price_max ) {
					echo '<span class="ecv2-price-current">' . esc_html( $GLOBALS['currency']->get_currency_display( $variant_price_min ) ) . '</span>';
				} else {
					echo '<span class="ecv2-price-current">' . esc_html( $GLOBALS['currency']->get_currency_display( $variant_price_min ) ) . '</span>';
					echo '<span class="ecv2-price-range-sep">&ndash;</span>';
					echo '<span class="ecv2-price-current">' . esc_html( $GLOBALS['currency']->get_currency_display( $variant_price_max ) ) . '</span>';
				}
				echo '</div>';
				if ( (float) $result->price > 0 ) {
					echo '<span class="ecv2-price-base-label">';
					echo esc_html__( 'Base:', 'wp-easycart' ) . ' <span class="ecv2-price-base-value">' . esc_html( $GLOBALS['currency']->get_currency_display( $result->price ) ) . '</span>';
					echo '</span>';
				}
				echo '</button>';
				// Variant badge — clickable shortcut directly into the variant manager.
				/* translators: %d is the number of variants that have a per-variant price set. */
				$variant_badge_aria = sprintf(
					_n(
						'%d variation priced — manage',
						'%d variations priced — manage',
						$variant_price_count,
						'wp-easycart'
					),
					$variant_price_count
				);
				echo '<button type="button" class="ecv2-price-variant-badge"';
				echo ' onclick="' . esc_attr( $variant_badge_onclick ) . '"';
				echo ' title="' . esc_attr__( 'Manage variation pricing', 'wp-easycart' ) . '"';
				echo ' aria-label="' . esc_attr( $variant_badge_aria ) . '">';
				echo '<span class="dashicons dashicons-admin-settings" aria-hidden="true"></span>';
				echo '<span class="ecv2-price-variant-count">' . esc_html( $variant_price_count ) . '</span>';
				echo '</button>';
				echo '</div>'; // .ecv2-price-cell-main
				$this->print_price_cell_badges( $result );
				$this->print_price_editor_menu( $result, true );
			} else {
				// Standard pricing — clickable to open price editor.
				echo '<div class="ecv2-price-cell-main">';
				echo '<button type="button" class="ecv2-price-badge-btn" onclick="ecv2_open_price_editor( this );">';
				echo '<div class="ecv2-price-wrap">';
				echo '<span class="ecv2-price-current">' . esc_html( $GLOBALS['currency']->get_currency_display( $result->price ) ) . '</span>';
				if ( isset( $result->list_price ) && $result->list_price > 0 && $result->list_price != $result->price ) {
					if ( $result->list_price > $result->price ) {
						echo ' <span class="ecv2-price-list">' . esc_html( $GLOBALS['currency']->get_currency_display( $result->list_price ) ) . '</span>';
						$pct = round( ( $result->list_price - $result->price ) / $result->list_price * 100 );
						/* translators: %d: percent off the compare-at price. */
						echo ' <span class="ecv2-sale-tag">' . esc_html( sprintf( __( '%d%% off', 'wp-easycart' ), $pct ) ) . '</span>';
					} else {
						echo ' <span class="ecv2-price-list">' . esc_html( $GLOBALS['currency']->get_currency_display( $result->list_price ) ) . '</span>';
					}
				}
				echo '</div>';
				echo '</button>';
				echo '</div>'; // .ecv2-price-cell-main
				$this->print_price_cell_badges( $result );
				$this->print_price_editor_menu( $result );
			}

			echo '</div>'; // .ecv2-price-cell
		}

		private function print_price_cell_badges( $result ) {
			$product_id = (int) $result->product_id;
			$advanced_pricing_enabled = (bool) apply_filters( 'wp_easycart_admin_ecv2_advanced_pricing_enabled', false );
			$badges = array();

			// Login required
			if ( ! empty( $result->login_for_pricing ) && (int) $result->login_for_pricing === 1 ) {
				$badges[] = array(
					'icon'  => 'lock',
					'label' => __( 'Login', 'wp-easycart' ),
					'title' => __( 'Login required to view price — click to manage', 'wp-easycart' ),
					'class' => 'ecv2-price-flag-login',
					'action' => $advanced_pricing_enabled ? 'ecv2_open_advanced_from_badge( this ); return false;' : 'show_pro_required(); return false;',
				);
			}

			// Custom price label
			if ( ! empty( $result->enable_price_label ) && (int) $result->enable_price_label > 0 ) {
				$label_text = ! empty( $result->custom_price_label ) ? $result->custom_price_label : __( 'Custom label', 'wp-easycart' );
				$badges[] = array(
					'icon'  => 'tag',
					'label' => $label_text,
					'title' => __( 'Custom price label is enabled — click to edit', 'wp-easycart' ),
					'class' => 'ecv2-price-flag-pricelabel',
					'action' => $advanced_pricing_enabled ? 'ecv2_open_advanced_from_badge( this ); return false;' : 'show_pro_required(); return false;',
				);
			}

			// Custom price range — clickable shortcut into the Advanced Pricing slideout (PRO).
			if ( ! empty( $result->show_custom_price_range ) && (int) $result->show_custom_price_range === 1 ) {
				$range_low  = (float) $result->price_range_low;
				$range_high = (float) $result->price_range_high;
				$badges[] = array(
					'icon'  => 'leftright',
					'label' => $GLOBALS['currency']->get_currency_display( $range_low ) . '–' . $GLOBALS['currency']->get_currency_display( $range_high ),
					'title' => __( 'Displayed as a price range on the storefront — click to edit', 'wp-easycart' ),
					'class' => 'ecv2-price-flag-range',
					'action' => $advanced_pricing_enabled ? 'ecv2_open_advanced_from_badge( this ); return false;' : 'show_pro_required(); return false;',
				);
			}

			// Volume / tiered pricing — clickable shortcut into the volume manager (PRO).
			$tier_count = isset( $result->tier_count ) ? (int) $result->tier_count : 0;
			if ( $tier_count > 0 ) {
				$badges[] = array(
					'icon'  => 'chart-bar',
					/* translators: %d is the number of volume pricing tiers configured */
					'label' => sprintf( _n( '%d tier', '%d tiers', $tier_count, 'wp-easycart' ), $tier_count ),
					'title' => __( 'Volume pricing — click to manage', 'wp-easycart' ),
					'class' => 'ecv2-price-flag-tier',
					// 'action' makes the flag render as a <button> with the given onclick. PRO-gated.
					'action' => $advanced_pricing_enabled ? 'ecv2_open_volume_from_badge( this ); return false;' : 'show_pro_required(); return false;',
				);
			}

			// B2B / role-based pricing — clickable shortcut into the B2B manager (PRO).
			$role_count = isset( $result->roleprice_count ) ? (int) $result->roleprice_count : 0;
			if ( $role_count > 0 ) {
				$badges[] = array(
					'icon'  => 'groups',
					/* translators: %d is the number of B2B role-based prices configured */
					'label' => sprintf( _n( '%d B2B role', '%d B2B roles', $role_count, 'wp-easycart' ), $role_count ),
					'title' => __( 'B2B role pricing — click to manage', 'wp-easycart' ),
					'class' => 'ecv2-price-flag-b2b',
					'action' => $advanced_pricing_enabled ? 'ecv2_open_b2b_from_badge( this ); return false;' : 'show_pro_required(); return false;',
				);
			}

			$badges = apply_filters( 'wp_easycart_admin_ecv2_price_cell_badges', $badges, $result );

			if ( empty( $badges ) || ! is_array( $badges ) ) {
				return;
			}

			echo '<div class="ecv2-price-flags">';
			foreach ( $badges as $badge ) {
				if ( ! is_array( $badge ) || empty( $badge['label'] ) ) {
					continue;
				}
				$icon  = isset( $badge['icon'] ) ? sanitize_html_class( $badge['icon'] ) : 'marker';
				$class = isset( $badge['class'] ) ? sanitize_html_class( $badge['class'] ) : '';
				$title = isset( $badge['title'] ) ? $badge['title'] : '';

				if ( ! empty( $badge['action'] ) ) {
					// Interactive flag — rendered as a button so it's keyboard-focusable and
					// announces correctly. The 'action' value comes from a fixed allowlist
					// inside this method (never user input), so the onclick attribute is safe.
					echo '<button type="button" class="ecv2-price-flag ecv2-price-flag-action ' . esc_attr( $class ) . '" onclick="' . esc_attr( $badge['action'] ) . '" title="' . esc_attr( $title ) . '">';
				} else {
					// Static informational flag.
					echo '<span class="ecv2-price-flag ' . esc_attr( $class ) . '" title="' . esc_attr( $title ) . '">';
				}
				echo '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
				echo '<span class="ecv2-price-flag-label">' . esc_html( $badge['label'] ) . '</span>';
				if ( ! empty( $badge['action'] ) ) {
					echo '</button>';
				} else {
					echo '</span>';
				}
			}
			echo '</div>';
		}

		private function print_price_editor_menu( $result, $has_variant_pricing = false ) {
			$product_id = (int) $result->product_id;

			$advanced_pricing_enabled = (bool) apply_filters( 'wp_easycart_admin_ecv2_advanced_pricing_enabled', false );

			$price_val      = number_format( (float) $result->price, 2, '.', '' );
			$list_price_val = ( (float) $result->list_price > 0 ) ? number_format( (float) $result->list_price, 2, '.', '' ) : '';

			// Determine whether any advanced-pricing flag is active so we can show the indicator pip.
			// The pip shows on FREE sites too: it tells the merchant something is configured even
			// when their license has lapsed and they can't currently edit it.
			$tier_count = isset( $result->tier_count ) ? (int) $result->tier_count : 0;
			$role_count = isset( $result->roleprice_count ) ? (int) $result->roleprice_count : 0;
			$has_advanced_active = (
				( ! empty( $result->show_custom_price_range ) && (int) $result->show_custom_price_range === 1 ) ||
				( isset( $result->enable_price_label ) && (int) $result->enable_price_label > 0 ) ||
				( ! empty( $result->login_for_pricing ) && (int) $result->login_for_pricing === 1 ) ||
				$tier_count > 0 ||
				$role_count > 0
			);

			echo '<div class="ecv2-price-menu ecv2-price-menu-expanded">';

			// --- Price (basic, always visible). -------------------------------
			// Variant-pricing products edit the BASE price here — variants whose per-variant
			// price is -1 fall back to this. The label is reframed for clarity in that case.
			echo '<div class="ecv2-price-menu-section">';
			if ( $has_variant_pricing ) {
				echo '<label class="ecv2-price-menu-label">' . esc_html__( 'Base Price', 'wp-easycart' ) . ' <span class="ecv2-price-menu-hint">' . esc_html__( '(used when variations don\'t override)', 'wp-easycart' ) . '</span></label>';
			} else {
				echo '<label class="ecv2-price-menu-label">' . esc_html__( 'Price', 'wp-easycart' ) . '</label>';
			}
			echo '<input type="text" class="ecv2-price-menu-input" data-field="price" value="' . esc_attr( $price_val ) . '" data-original="' . esc_attr( $price_val ) . '" />';
			echo '</div>';

			// --- List Price (basic, always visible). --------------------------
			echo '<div class="ecv2-price-menu-section">';
			echo '<label class="ecv2-price-menu-label">' . esc_html__( 'List Price', 'wp-easycart' ) . ' <span class="ecv2-price-menu-hint">' . esc_html__( '(original / compare-at)', 'wp-easycart' ) . '</span></label>';
			echo '<input type="text" class="ecv2-price-menu-input" data-field="list_price" value="' . esc_attr( $list_price_val ) . '" data-original="' . esc_attr( $list_price_val ) . '" placeholder="' . esc_attr__( 'None', 'wp-easycart' ) . '" />';
			echo '</div>';

			// --- Sale-percent live preview. -----------------------------------
			echo '<div id="ecv2-price-menu-preview-' . esc_attr( $product_id ) . '" class="ecv2-price-menu-preview" style="display:none;"></div>';

			// --- Advanced pricing entry point. --------------------------------
			// Click routes either to PRO slideout (licensed) or upsell (unlicensed). Pip shows
			// when ANY advanced field/manager is configured, regardless of license state.
			$advanced_onclick = $advanced_pricing_enabled
				? 'ecv2_open_advanced_pricing( this ); return false;'
				: 'show_pro_required(); return false;';
			echo '<button type="button" class="ecv2-price-menu-advanced-link" onclick="' . esc_attr( $advanced_onclick ) . '">';
			echo '<span class="ecv2-price-menu-advanced-label">' . esc_html__( 'Advanced pricing', 'wp-easycart' ) . '</span>';
			if ( ! $advanced_pricing_enabled ) {
				echo '<span class="ecv2-price-menu-pro-tag" title="' . esc_attr( wp_easycart_admin_edition::included_text( 'pro' ) ) . '">' . esc_html( wp_easycart_admin_edition::badge( 'pro' ) ) . '</span>';
			}
			if ( $has_advanced_active ) {
				echo '<span class="ecv2-price-menu-advanced-pip" aria-label="' . esc_attr__( 'Advanced pricing options are configured for this product', 'wp-easycart' ) . '" title="' . esc_attr__( 'Advanced pricing configured', 'wp-easycart' ) . '"></span>';
			}
			echo '<span class="dashicons dashicons-arrow-right-alt2 ecv2-price-menu-advanced-chev"></span>';
			echo '</button>';

			// PRO extension point — additional inline sections still hook here if anything needs
			// to live in the popover itself (vs. the slideout). Most extensions should target
			// the slideout's extras hook below instead.
			do_action( 'wp_easycart_admin_ecv2_price_editor_extra_sections', $result );

			// --- Footer actions. ----------------------------------------------
			echo '<div class="ecv2-price-menu-actions">';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" onclick="ecv2_close_price_editor( this );">' . esc_html__( 'Cancel', 'wp-easycart' ) . '</button>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-primary ecv2-btn-sm" onclick="ecv2_save_price_editor( this );">' . esc_html__( 'Save', 'wp-easycart' ) . '</button>';
			echo '</div>';

			echo '</div>'; // .ecv2-price-menu
		}

		private function get_pricing_user_roles() {
			global $wpdb;
			$roles = $wpdb->get_results( "SELECT ec_role.role_label AS id, ec_role.role_label AS value FROM ec_role ORDER BY role_label ASC" );
			if ( ! is_array( $roles ) ) {
				$roles = array();
			}
			$roles = apply_filters( 'wp_easycart_admin_product_details_user_roles', $roles );
			return is_array( $roles ) ? $roles : array();
		}

		private function print_category_tag( $result ) {
			$product_id = (int) $result->product_id;
			$nonce = wp_create_nonce( 'wp-easycart-ecv2-category-' . $product_id );

			// Build category data as JSON for JS.
			$cat_data = array();
			if ( ! empty( $result->category_names ) && ! empty( $result->category_ids ) ) {
				$names = explode( ', ', $result->category_names );
				$ids = explode( ',', $result->category_ids );
				for ( $i = 0; $i < count( $ids ); $i++ ) {
					if ( isset( $names[ $i ] ) ) {
						$cat_data[] = array( 'id' => (int) $ids[ $i ], 'name' => $names[ $i ] );
					}
				}
			}

			echo '<div class="ecv2-category-cell" data-product-id="' . esc_attr( $product_id ) . '" data-nonce="' . esc_attr( $nonce ) . '" data-categories="' . esc_attr( wp_json_encode( $cat_data ) ) . '">';
			echo '<div class="ecv2-category-display" onclick="ecv2_open_category_editor( this );">';
			if ( ! empty( $result->category_names ) ) {
				$categories = explode( ', ', $result->category_names );
				$first = $categories[0];
				echo '<span class="ecv2-category-tag">' . esc_html( $first ) . '</span>';
				if ( count( $categories ) > 1 ) {
					echo '<span class="ecv2-category-more" title="' . esc_attr( $result->category_names ) . '">+' . esc_html( count( $categories ) - 1 ) . '</span>';
				}
			} else {
				echo '<span class="ecv2-sku-empty">&mdash;</span>';
			}
			echo '<span class="ecv2-category-edit-icon"><span class="dashicons dashicons-edit-large"></span></span>';
			echo '</div>';
			echo '</div>';
		}

		private function print_stock_badge( $result ) {
			$product_id = (int) $result->product_id;
			$is_square = self::is_square_locked( $result );
			$variant_gate = ecv2_get_variant_tracking_gate();
			$variant_tracking_enabled = ( 'enabled' === $variant_gate['state'] );

			// Square-locked: read-only stock display — no dropdown, no tracking changes.
			if ( $is_square ) {
				echo '<div class="ecv2-stock-wrap ecv2-stock-wrap-locked" title="' . esc_attr__( 'Stock managed by Square', 'wp-easycart' ) . '">';
				if ( $result->use_optionitem_quantity_tracking ) {
					$variant = $this->variant_data( $product_id );
					$option_total = (int) $variant['stock_total'];
					echo '<span class="ecv2-stock-badge ecv2-stock-option">' . esc_html( $option_total ) . ' ' . esc_html__( 'in stock', 'wp-easycart' ) . '</span>';
				} else if ( ! $result->show_stock_quantity ) {
					echo '<span class="ecv2-stock-badge ecv2-stock-unlimited">&infin; ' . esc_html__( 'Unlimited', 'wp-easycart' ) . '</span>';
				} else if ( $result->stock_quantity <= 0 ) {
					echo '<span class="ecv2-stock-badge ecv2-stock-out">' . esc_html__( 'Out of Stock', 'wp-easycart' ) . '</span>';
				} else {
					echo '<span class="ecv2-stock-badge ecv2-stock-ok">' . esc_html( $result->stock_quantity ) . ' ' . esc_html__( 'in stock', 'wp-easycart' ) . '</span>';
				}
				echo ' <span class="dashicons dashicons-lock ecv2-cell-lock-icon"></span>';
				echo '</div>';
				return;
			}

			$nonce = wp_create_nonce( 'wp-easycart-ecv2-stock-action-' . $product_id );

			// Determine current tracking type for data attribute.
			$tracking_type = 'unlimited';
			if ( $result->use_optionitem_quantity_tracking ) {
				$tracking_type = 'option';
			} else if ( $result->show_stock_quantity ) {
				$tracking_type = 'basic';
			}

			// For option tracking, total variant stock comes from the per-page aggregate ( see variant_data() ).
			$option_total = 0;
			if ( $tracking_type === 'option' ) {
				$variant = $this->variant_data( $product_id );
				$option_total = (int) $variant['stock_total'];
			}

			echo '<div class="ecv2-stock-wrap" data-product-id="' . esc_attr( $product_id ) . '" data-nonce="' . esc_attr( $nonce ) . '" data-tracking="' . esc_attr( $tracking_type ) . '" data-stock-qty="' . esc_attr( (int) $result->stock_quantity ) . '" data-option-total="' . esc_attr( $option_total ) . '">';

			echo '<button type="button" class="ecv2-stock-badge-btn" onclick="ecv2_open_stock_menu( this );">';
			if ( $result->use_optionitem_quantity_tracking ) {
				echo '<span class="ecv2-stock-badge ecv2-stock-option"><span class="dashicons dashicons-admin-settings"></span> ' . esc_html( $option_total ) . ' ' . esc_html__( 'in stock', 'wp-easycart' ) . '</span>';
			} else if ( ! $result->show_stock_quantity ) {
				echo '<span class="ecv2-stock-badge ecv2-stock-unlimited">&infin; ' . esc_html__( 'Unlimited', 'wp-easycart' ) . '</span>';
			} else if ( $result->stock_quantity <= 0 ) {
				echo '<span class="ecv2-stock-badge ecv2-stock-out">' . esc_html__( 'Out of Stock', 'wp-easycart' ) . '</span>';
			} else if ( $result->stock_quantity <= self::low_stock_threshold() ) {
				echo '<span class="ecv2-stock-badge ecv2-stock-low">' . esc_html( $result->stock_quantity ) . ' ' . esc_html__( 'left', 'wp-easycart' ) . '</span>';
			} else {
				echo '<span class="ecv2-stock-badge ecv2-stock-ok">' . esc_html( $result->stock_quantity ) . ' ' . esc_html__( 'in stock', 'wp-easycart' ) . '</span>';
			}
			echo '</button>';

			// Stock action dropdown menu.
			echo '<div class="ecv2-stock-menu">';

			// Inline edit for basic tracking.

			if ( $tracking_type === 'basic' ) {
				echo '<div class="ecv2-stock-menu-section">';
				echo '<label class="ecv2-stock-menu-label">' . esc_html__( 'Stock Quantity', 'wp-easycart' ) . '</label>';
				echo '<div class="ecv2-stock-menu-inline">';
				echo '<input type="number" class="ecv2-stock-menu-input" value="' . esc_attr( (int) $result->stock_quantity ) . '" step="1" data-original="' . esc_attr( (int) $result->stock_quantity ) . '" />';
				echo '<button type="button" class="ecv2-btn ecv2-btn-primary ecv2-btn-sm" onclick="ecv2_save_stock_qty( this );">' . esc_html__( 'Save', 'wp-easycart' ) . '</button>';
				echo '</div>';
				echo '</div>';
				echo '<div class="ecv2-stock-menu-divider"></div>';
			}

			// Manage variants link for option tracking.
			if ( $tracking_type === 'option' ) {
				if ( $variant_tracking_enabled ) {
					echo '<a href="#" class="ecv2-stock-menu-item" onclick="ecv2_open_variant_popup( ' . esc_attr( $product_id ) . ' ); return false;">';
					echo '<span class="dashicons dashicons-list-view"></span> ' . esc_html__( 'Manage Variations', 'wp-easycart' );
					echo '</a>';
					echo '<div class="ecv2-stock-menu-divider"></div>';
				} else {
					$locked_onclick = "jQuery( this ).closest( '.ecv2-stock-menu' ).removeClass( 'ecv2-stock-menu-open ecv2-menu-fixed' ); return wpec_gate.locked_action( ecv2_lang.variant_gate );";
					echo '<a href="#" class="ecv2-stock-menu-item ecv2-stock-menu-item-locked" onclick="' . esc_attr( $locked_onclick ) . '">';
					echo '<span class="dashicons dashicons-list-view"></span> ' . esc_html__( 'Manage Variations', 'wp-easycart' );
					echo ' <span class="dashicons dashicons-lock ecv2-menu-lock-icon"></span>';
					echo '</a>';
				}
			}

			// Switch tracking type section.
			echo '<div class="ecv2-stock-menu-label ecv2-stock-menu-label-section">' . esc_html__( 'Change Tracking Type', 'wp-easycart' ) . '</div>';

			$types = array(
				'unlimited' => array( 'icon' => 'marker', 'label' => __( 'Not tracked', 'wp-easycart' ), 'desc' => __( 'Do not track stock', 'wp-easycart' ), 'pro' => false ),
				'basic'     => array( 'icon' => 'chart-bar', 'label' => __( 'Total', 'wp-easycart' ), 'desc' => __( 'Track overall quantity', 'wp-easycart' ), 'pro' => false ),
				'option'    => array( 'icon' => 'admin-settings', 'label' => __( 'Per variation', 'wp-easycart' ), 'desc' => __( 'Track per variation', 'wp-easycart' ), 'pro' => true ),
			);
			foreach ( $types as $type_key => $type_info ) {
				$is_current     = ( $type_key === $tracking_type );
				$is_locked_type = ( $type_info['pro'] && ! $variant_tracking_enabled );
				$classes = 'ecv2-stock-menu-type';
				if ( $is_current ) {
					$classes .= ' ecv2-stock-menu-type-active';
				}
				if ( $is_locked_type ) {
					$classes .= ' ecv2-stock-menu-type-locked';
				}
				if ( $is_locked_type ) {
					$onclick = "jQuery( this ).closest( '.ecv2-stock-menu' ).removeClass( 'ecv2-stock-menu-open ecv2-menu-fixed' ); return wpec_gate.locked_action( ecv2_lang.variant_gate );";
				} else {
					$onclick = 'ecv2_switch_tracking_type( this, \'' . esc_attr( $type_key ) . '\' ); return false;';
				}
				echo '<a href="#" class="' . esc_attr( $classes ) . '" data-type="' . esc_attr( $type_key ) . '" onclick="' . esc_attr( $onclick ) . '">';
				echo '<span class="ecv2-stock-menu-type-radio">' . ( $is_current ? '<span class="ecv2-stock-menu-type-dot"></span>' : '' ) . '</span>';
				echo '<span class="ecv2-stock-menu-type-info">';
				echo '<span class="ecv2-stock-menu-type-name">';
				echo esc_html( $type_info['label'] );
				if ( $is_locked_type ) {
					echo ' <span class="dashicons dashicons-lock ecv2-menu-lock-icon"></span>';
				}
				echo '</span>';
				if ( $is_locked_type && ! $is_current ) {
					echo '<span class="ecv2-stock-menu-type-desc">' . esc_html( $variant_gate['desc'] ) . '</span>';
				} else {
					echo '<span class="ecv2-stock-menu-type-desc">' . esc_html( $type_info['desc'] ) . '</span>';
				}
				echo '</span>';
				echo '</a>';
			}
			echo '</div>'; // .ecv2-stock-menu

			echo '</div>'; // .ecv2-stock-wrap
		}

		private function print_status_toggle( $result ) {
			if ( self::is_square_active_locked( $result ) ) {
				$this->print_status_toggle_locked( $result );
				return;
			}
			$checked = (bool) $result->is_visible;
			$nonce = wp_create_nonce( 'wp-easycart-ecv2-toggle-' . $result->product_id );
			echo '<label class="ecv2-toggle">';
			echo '<input type="checkbox"' . checked( $checked, true, false ) . ' aria-label="' . esc_attr( sprintf( /* translators: %s: a product's title. */ __( 'Active: %s', 'wp-easycart' ), isset( $result->title ) ? wp_strip_all_tags( (string) $result->title ) : '#' . $result->product_id ) ) . '" onchange="ecv2_toggle_product_status( ' . esc_attr( $result->product_id ) . ', this.checked, \'' . esc_attr( $nonce ) . '\' );" />';
			echo '<span class="ecv2-toggle-slider"></span>';
			echo '</label>';
		}

		/**
		 * Small toggle for spreadsheet view.
		 */
		private function print_status_toggle_sm( $result ) {
			if ( self::is_square_active_locked( $result ) ) {
				$this->print_status_toggle_locked( $result, 'ecv2-toggle-sm' );
				return;
			}
			$checked = (bool) $result->is_visible;
			$nonce = wp_create_nonce( 'wp-easycart-ecv2-toggle-' . $result->product_id );
			echo '<label class="ecv2-toggle ecv2-toggle-sm">';
			echo '<input type="checkbox"' . checked( $checked, true, false ) . ' aria-label="' . esc_attr( sprintf( /* translators: %s: a product's title. */ __( 'Active: %s', 'wp-easycart' ), isset( $result->title ) ? wp_strip_all_tags( (string) $result->title ) : '#' . $result->product_id ) ) . '" onchange="ecv2_toggle_product_status( ' . esc_attr( $result->product_id ) . ', this.checked, \'' . esc_attr( $nonce ) . '\' );" />';
			echo '<span class="ecv2-toggle-slider"></span>';
			echo '</label>';
		}

		/**
		 * Compact price cell for spreadsheet view — single column with click-to-edit popup.
		 */
		private function print_product_price_compact( $result ) {
			$product_id = (int) $result->product_id;
			$nonce = wp_create_nonce( 'wp-easycart-ecv2-price-edit-' . $product_id );
			$has_variant_pricing = false;
			$variant_price_min = 0;
			$variant_price_max = 0;

			if ( $result->use_optionitem_quantity_tracking ) {
				$variant_prices = $this->variant_data( $product_id );
				if ( $variant_prices['price_count'] > 0 ) {
					$has_variant_pricing = true;
					$variant_price_min = $variant_prices['min_price'];
					$variant_price_max = $variant_prices['max_price'];
				}
			}

			echo '<div class="ecv2-price-cell ecv2-price-cell-compact" data-product-id="' . esc_attr( $product_id ) . '" data-nonce="' . esc_attr( $nonce ) . '" data-price="' . esc_attr( (float) $result->price ) . '" data-list-price="' . esc_attr( (float) $result->list_price ) . '">';

			if ( $has_variant_pricing ) {
				echo '<button type="button" class="ecv2-price-badge-btn ecv2-price-badge-compact" onclick="ecv2_open_variant_popup( ' . esc_attr( $product_id ) . ' ); return false;">';
				if ( $variant_price_min === $variant_price_max ) {
					echo '<span class="ecv2-price-current">' . esc_html( $GLOBALS['currency']->get_currency_display( $variant_price_min ) ) . '</span>';
				} else {
					echo '<span class="ecv2-price-current">' . esc_html( $GLOBALS['currency']->get_currency_display( $variant_price_min ) ) . '&ndash;' . esc_html( $GLOBALS['currency']->get_currency_display( $variant_price_max ) ) . '</span>';
				}
				echo ' <span class="dashicons dashicons-admin-settings" style="font-size:12px;width:12px;height:12px;color:var(--ecv2-g400);vertical-align:middle;"></span>';
				echo '</button>';
			} else {
				echo '<button type="button" class="ecv2-price-badge-btn ecv2-price-badge-compact" onclick="ecv2_open_price_editor( this );">';
				echo '<span class="ecv2-price-current">' . esc_html( $GLOBALS['currency']->get_currency_display( $result->price ) ) . '</span>';
				if ( isset( $result->list_price ) && $result->list_price > 0 && $result->list_price != $result->price && $result->list_price > $result->price ) {
					echo ' <span class="ecv2-price-list">' . esc_html( $GLOBALS['currency']->get_currency_display( $result->list_price ) ) . '</span>';
				}
				echo '</button>';

				// Price editor dropdown (same as main table).
				echo '<div class="ecv2-price-menu">';
				echo '<div class="ecv2-price-menu-section">';
				echo '<label class="ecv2-price-menu-label">' . esc_html__( 'Price', 'wp-easycart' ) . '</label>';
				echo '<input type="text" class="ecv2-price-menu-input" data-field="price" value="' . esc_attr( number_format( (float) $result->price, 2, '.', '' ) ) . '" data-original="' . esc_attr( number_format( (float) $result->price, 2, '.', '' ) ) . '" />';
				echo '</div>';
				echo '<div class="ecv2-price-menu-section">';
				echo '<label class="ecv2-price-menu-label">' . esc_html__( 'List Price', 'wp-easycart' ) . ' <span class="ecv2-price-menu-hint">' . esc_html__( '(original / compare-at)', 'wp-easycart' ) . '</span></label>';
				echo '<input type="text" class="ecv2-price-menu-input" data-field="list_price" value="' . esc_attr( ( (float) $result->list_price > 0 ) ? number_format( (float) $result->list_price, 2, '.', '' ) : '' ) . '" data-original="' . esc_attr( ( (float) $result->list_price > 0 ) ? number_format( (float) $result->list_price, 2, '.', '' ) : '' ) . '" placeholder="' . esc_attr__( 'None', 'wp-easycart' ) . '" />';
				echo '</div>';
				echo '<div id="ecv2-price-menu-preview-' . esc_attr( $product_id ) . '" class="ecv2-price-menu-preview" style="display:none;"></div>';
				echo '<div class="ecv2-price-menu-actions">';
				echo '<button type="button" class="ecv2-btn ecv2-btn-primary ecv2-btn-sm" onclick="ecv2_save_price_editor( this );">' . esc_html__( 'Save', 'wp-easycart' ) . '</button>';
				echo '</div>';
				echo '</div>'; // .ecv2-price-menu
			}

			echo '</div>'; // .ecv2-price-cell
		}

		private function print_completeness_ring( $result ) {
			$score = $this->calculate_completeness( $result );
			$pct = round( $score['percent'] );
			$color = $pct >= 85 ? '#22c55e' : ( $pct >= 50 ? '#f59e0b' : '#ef4444' );
			$status_label = $pct >= 85 ? __( 'Complete', 'wp-easycart' ) : ( $pct >= 50 ? __( 'Needs work', 'wp-easycart' ) : __( 'Incomplete', 'wp-easycart' ) );

			// Build tooltip data.
			if ( ! empty( $score['is_square'] ) ) {
				$tooltip_text = esc_attr( __( 'Managed by Square — edit this product from your Square dashboard.', 'wp-easycart' ) );
			} else {
				$tooltip_items = array();
				foreach ( self::SCORE_FIELDS as $field_key => $field_info ) {
					$passed = isset( $score['fields'][ $field_key ] ) ? $score['fields'][ $field_key ] : false;
					$tooltip_items[] = ( $passed ? '✓' : '✗' ) . ' ' . $field_info['label'];
				}
				$tooltip_text = esc_attr( $pct . '% —” ' . $status_label . "\n" . implode( "\n", $tooltip_items ) );
			}

			// SVG ring.
			$radius = 14;
			$circumference = 2 * 3.14159 * $radius;
			$dash_offset = $circumference * ( 1 - $pct / 100 );

			echo '<div class="ecv2-score-ring" title="' . $tooltip_text . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $tooltip_text is built with esc_attr() above.
			echo '<svg width="36" height="36" viewBox="0 0 36 36">';
			echo '<circle cx="18" cy="18" r="' . $radius . '" fill="none" stroke="#e5e7eb" stroke-width="3" />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $radius is an integer literal.
			echo '<circle cx="18" cy="18" r="' . $radius . '" fill="none" stroke="' . esc_attr( $color ) . '" stroke-width="3" stroke-dasharray="' . $circumference . '" stroke-dashoffset="' . $dash_offset . '" stroke-linecap="round" transform="rotate(-90 18 18)" />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $radius is an integer literal; the other values are numeric.
			echo '<text x="18" y="18" text-anchor="middle" dominant-baseline="central" class="ecv2-score-text" fill="' . esc_attr( $color ) . '">' . esc_html( $pct ) . '</text>';
			echo '</svg>';
			echo '</div>';
		}

		private function calculate_completeness( $result ) {
			$total = count( self::SCORE_FIELDS );
			$field_results = array();

			if ( self::is_square_locked( $result ) ) {
				foreach ( self::SCORE_FIELDS as $field_key => $field_info ) {
					$field_results[ $field_key ] = true;
				}
				return array(
					'percent'   => 100,
					'passed'    => $total,
					'total'     => $total,
					'fields'    => $field_results,
					'is_square' => true,
				);
			}

			$passed = 0;

			foreach ( self::SCORE_FIELDS as $field_key => $field_info ) {
				$value = isset( $result->{ $field_key } ) ? $result->{ $field_key } : '';
				$check_passed = false;
				switch ( $field_info['check'] ) {
					case 'not_empty':
						$check_passed = ( $value !== '' && $value !== null );
						break;
					case 'greater_zero':
						$check_passed = ( (float) $value > 0 );
						break;
					case 'has_image':
						// A product "has an image" if any of its image sources are populated:
						// legacy image1, the pro gallery CSV, or (when enabled) any option item image set.
						$check_passed = ( ! empty( $result->image1 ) || ! empty( $result->product_images ) );
						if ( ! $check_passed && ! empty( $result->use_optionitem_images ) ) {
							$check_passed = ( ! empty( $result->oi_first_product_images ) || ! empty( $result->oi_first_image1 ) );
						}
						break;
				}
				if ( $check_passed ) {
					$passed++;
				}
				$field_results[ $field_key ] = $check_passed;
			}

			return array(
				'percent' => $total > 0 ? ( $passed / $total ) * 100 : 0,
				'passed'  => $passed,
				'total'   => $total,
				'fields'  => $field_results,
				'is_square' => false,
			);
		}

		protected function print_card( $result ) {
			$image_url = self::resolve_thumbnail_url( $result );
			$edit_url = $this->get_url( $this->key, $result->product_id, false, 'ec_admin_form_action', 'edit' );
			$checked = (bool) $result->is_visible;
			$nonce = wp_create_nonce( 'wp-easycart-ecv2-toggle-' . $result->product_id );
			$is_square = self::is_square_locked( $result );
			$square_class = $is_square ? ' ecv2-card-square-locked' : '';
			$square_attr = $is_square ? ' data-square-synced="1"' : '';
			$square_attr .= class_exists( 'wp_easycart_product_lock' ) ? wp_easycart_product_lock::row_attributes( (int) $result->product_id ) : ''; /* 6.0.2 */

			echo '<div class="ecv2-card' . ( ! $checked ? ' ecv2-card-inactive' : '' ) . $square_class . '" data-id="' . esc_attr( $result->product_id ) . '"' . $square_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $square_class and $square_attr are static literals, attributes escaped by row_attributes(), or ''.

			// Image area.
			echo '<div class="ecv2-card-image" data-product-id="' . esc_attr( $result->product_id ) . '">';
			if ( $is_square ) {
				echo '<div class="ecv2-card-image-click" title="' . esc_attr__( 'Images managed by Square', 'wp-easycart' ) . '">';
				if ( $image_url ) {
					echo '<img src="' . esc_url( $image_url ) . '" alt="" loading="lazy" onerror="ecv2_image_error(this);" data-ecv2-placeholder-class="ecv2-card-image-placeholder" />';
				} else {
					echo '<div class="ecv2-card-image-placeholder"><span class="dashicons dashicons-format-image"></span></div>';
				}
				echo '</div>';
			} else {
				$image_nonce = wp_create_nonce( 'wp-easycart-ecv2-image-manager-' . (int) $result->product_id );
				echo '<div class="ecv2-card-image-click" data-product-id="' . esc_attr( (int) $result->product_id ) . '" data-image-nonce="' . esc_attr( $image_nonce ) . '">';
				if ( $image_url ) {
					echo '<img src="' . esc_url( $image_url ) . '" alt="" loading="lazy" onerror="ecv2_image_error(this);" data-ecv2-placeholder-class="ecv2-card-image-placeholder" />';
				} else {
					echo '<div class="ecv2-card-image-placeholder"><span class="dashicons dashicons-format-image"></span></div>';
				}
				do_action( 'wp_easycart_admin_ecv2_product_image_edit_trigger', (int) $result->product_id, 'card' );
				echo '</div>';
			}

			// Status overlay.
			if ( self::is_square_active_locked( $result ) ) {
				$lock_title = $checked
					? esc_attr__( 'Active status is managed by Square — change it in your Square dashboard.', 'wp-easycart' )
					: esc_attr( self::square_inactive_reason_text() );
				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $lock_title is built from esc_attr__() / esc_attr() above.
				echo '<label class="ecv2-toggle ecv2-card-toggle ecv2-toggle-locked" title="' . $lock_title . '" style="opacity:.7;cursor:not-allowed !important;">';
				echo '<input type="checkbox"' . checked( $checked, true, false ) . ' disabled="disabled" tabindex="-1" title="' . $lock_title . '" style="cursor:not-allowed !important;pointer-events:none;" />';
				echo '<span class="ecv2-toggle-slider" title="' . $lock_title . '" style="cursor:not-allowed !important;"></span>';
				// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '</label>';
			} else {
				echo '<label class="ecv2-toggle ecv2-card-toggle">';
				echo '<input type="checkbox"' . checked( $checked, true, false ) . ' aria-label="' . esc_attr( sprintf( /* translators: %s: a product's title. */ __( 'Active: %s', 'wp-easycart' ), isset( $result->title ) ? wp_strip_all_tags( (string) $result->title ) : '#' . $result->product_id ) ) . '" onchange="ecv2_toggle_product_status( ' . esc_attr( $result->product_id ) . ', this.checked, \'' . esc_attr( $nonce ) . '\' );" />';
				echo '<span class="ecv2-toggle-slider"></span>';
				echo '</label>';
			}
			echo '</div>';

			// Body.
			echo '<div class="ecv2-card-body">';

			// Title line with Square badge.
			echo '<h3 class="ecv2-card-title">';
			echo '<a href="' . esc_url( $edit_url ) . '">' . esc_html( strip_tags( wp_unslash( $result->title ) ) ) . '</a>';
			if ( $is_square ) {
				echo ' <span class="ecv2-square-title-badge">';
				echo '<img src="' . esc_url( plugins_url( 'wp-easycart/admin/images/square-logo.png' ) ) . '" alt="" class="ecv2-square-title-logo" />';
				echo '<span class="dashicons dashicons-lock ecv2-square-title-lock"></span>';
				echo '</span>';
			}
			echo '</h3>';

			// Square lock banner on card.
			if ( $is_square ) {
				echo '<div class="ecv2-square-lock-banner">';
				echo '<span class="dashicons dashicons-lock"></span> ';
				echo esc_html__( 'Synced with Square — edit in Square dashboard', 'wp-easycart' );
				echo '</div>';
				if ( ! $checked && self::is_square_active_locked( $result ) ) {
					echo '<div class="ecv2-square-inactive-banner" title="' . esc_attr( self::square_inactive_reason_text() ) . '" style="margin-top:4px;display:flex;align-items:center;gap:4px;font-size:11px;color:#b32d2e;">';
					echo '<span class="dashicons dashicons-hidden" style="font-size:14px;width:14px;height:14px;"></span> ';
					echo esc_html__( 'Hidden in Square — not active in your store', 'wp-easycart' );
					echo '</div>';
				}
			}

			echo '<div class="ecv2-card-sku-wrap" data-product-id="' . esc_attr( $result->product_id ) . '" data-field="model_number">';
			if ( ! empty( $result->model_number ) ) {
				$this->print_sku_chip( $result );
			} else {
				echo '<span class="ecv2-sku-empty">&mdash;</span>';
			}
			echo '</div>';
			echo '<div class="ecv2-card-meta">';
			$this->print_product_price( $result );
			echo '</div>';
			$this->print_stock_badge( $result );

			// Completeness bar.
			$score = $this->calculate_completeness( $result );
			$pct = round( $score['percent'] );
			if ( $pct < 100 ) {
				$color = $pct >= 85 ? '#22c55e' : ( $pct >= 50 ? '#f59e0b' : '#ef4444' );
				$missing = array();
				foreach ( self::SCORE_FIELDS as $field_key => $field_info ) {
					if ( ! $score['fields'][ $field_key ] ) {
						$missing[] = $field_info['label'];
					}
				}
				echo '<div class="ecv2-card-completeness">';
				echo '<div class="ecv2-card-score-bar"><div style="width:' . esc_attr( $pct ) . '%;background:' . esc_attr( $color ) . ';"></div></div>';
				echo '<span class="ecv2-card-score-text">' . esc_html( $pct . '% —” ' . __( 'missing', 'wp-easycart' ) . ': ' . implode( ', ', $missing ) ) . '</span>';
				echo '</div>';
			}

			echo '</div>';

			// Footer.
			echo '<div class="ecv2-card-footer">';
			echo '<input type="checkbox" name="bulk[]" value="' . esc_attr( $result->product_id ) . '" class="ecv2-row-check" />';
			echo '<div class="ecv2-row-menu-wrap">';
			echo '<button type="button" class="ecv2-row-menu-trigger" onclick="ecv2_toggle_row_menu(this);">&#8943;</button>';
			echo '<div class="ecv2-row-menu">';
			foreach ( $this->row_menu_actions as $action ) {
				$this->print_row_menu_item( $result, $action );
			}
			echo '</div></div>';
			echo '</div>';

			echo '</div>'; // .ecv2-card
		}
		
		protected function print_row_menu_item( $result, $action ) {
			if ( isset( $action['name'] ) && 'quick-edit' === $action['name'] && self::is_square_locked( $result ) ) {
				$action['disabled']       = true;
				$action['disabled_title'] = __( 'Quick edit disabled — this product is synced with Square', 'wp-easycart' );
			}
			if ( isset( $action['name'] ) && 'view-on-site' === $action['name'] ) {
				$view_url = $this->get_view_url( $result->product_id );
				if ( ! empty( $view_url ) ) {
					$action['href']   = $view_url;
					$action['target'] = '_blank';
				} else {
					$action['disabled']       = true;
					$action['disabled_title'] = __( 'No public URL for this product yet.', 'wp-easycart' );
				}
			}
			parent::print_row_menu_item( $result, $action );
		}

		/**
		 * Page header with the Import / Export buttons of the V2 panel ( @since 6.0.0 ).
		 *
		 * The base class prints the legacy importer bar ( "Need Help? / Browse / Import File" ) when
		 * set_importer() is on; that bar is no longer shown here. CSV import, export and help live in the panel
		 * rendered by wp_easycart_admin_product_import ( admin/inc/wp_easycart_admin_product_import.php ). The
		 * legacy ec_admin_ajax_import_products route stays registered for anything still calling it.
		 */
		protected function print_page_header() {
			$this->importer = false;
			if ( ! class_exists( 'wp_easycart_admin_product_import' ) ) {
				parent::print_page_header();
				return;
			}

			echo '<div class="ecv2-page-header">';
			echo '<div class="ecv2-page-header-left">';
			if ( isset( $this->icon ) ) {
				echo '<span class="dashicons dashicons-' . esc_attr( $this->icon ) . ' ecv2-page-header-icon"></span>';
			}
			echo '<div class="ecv2-page-header-text">';
			echo '<h1 class="ecv2-page-title">' . esc_html( isset( $this->custom_header ) ? $this->custom_header : $this->item_label_plural ) . '</h1>';
			echo '<p class="ecv2-page-subline"><span class="ecv2-record-count">' . esc_html( $this->record_count ) . ' ' . esc_html( 1 == $this->record_count ? $this->item_label : $this->item_label_plural ) . '</span></p>';
			echo '</div>'; // .ecv2-page-header-text
			echo '</div>';

			echo '<div class="ecv2-page-header-right">';
			if ( ! empty( $this->inline_editable_columns ) ) {
				echo '<span class="ecv2-keyboard-hint"><span class="dashicons dashicons-info-outline"></span> ' . esc_html__( 'Double-click any cell to edit inline', 'wp-easycart' ) . '</span>';
			}
			if ( isset( $this->docs_guide ) ) {
				echo '<a href="' . esc_url( wp_easycart_admin()->helpsystem->print_docs_url( $this->docs_guide, $this->docs_link, 'master-record' ) ) . '" target="_blank" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm"><span class="dashicons dashicons-editor-help"></span> <span class="ecv2-btn-label">' . esc_html__( 'Help', 'wp-easycart' ) . '</span></a>';
			}
			/* 6.0.3: Import offers a CSV file ( the panel on this page ) or another store ( Products › Import ). 6.0.7: the start
			   screen's tiles, each source with its state ( wp_easycart_admin_import::print_header_menu() ); the older menu without it. */
			$tiles_menu = class_exists( 'wp_easycart_admin_import' ) && method_exists( 'wp_easycart_admin_import', 'print_header_menu' ) && wp_easycart_admin_import::can() && wp_easycart_admin_import::print_header_menu();
			if ( ! $tiles_menu ) {
				echo '<details class="ecv2-imp-menu"><summary class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" title="' . esc_attr__( 'Import products', 'wp-easycart' ) . '"><span class="dashicons dashicons-upload"></span> <span class="ecv2-btn-label">' . esc_html__( 'Import', 'wp-easycart' ) . '</span></summary>';
				echo '<div class="ecv2-imp-menu-list"><button type="button" data-ecv2pi-open="import">' . esc_html__( 'From a CSV file', 'wp-easycart' ) . '</button>';
				echo '<a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-products&subpage=import' ) ) . '">' . esc_html__( 'From WooCommerce or Square', 'wp-easycart' ) . '</a></div></details>';
			}
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" data-ecv2pi-open="export" title="' . esc_attr__( 'Export products to a CSV file', 'wp-easycart' ) . '"><span class="dashicons dashicons-download"></span> <span class="ecv2-btn-label">' . esc_html__( 'Export', 'wp-easycart' ) . '</span></button>';
			if ( $this->add_new ) {
				echo '<a href="' . esc_url( $this->add_new_url() ) . '" class="ecv2-btn ecv2-btn-primary" data-ecv2-add-new="1"' . ( $this->add_new_js ? ' onclick="' . esc_attr( $this->add_new_js ) . '"' : '' ) . '><span class="dashicons dashicons-plus-alt2"></span> <span class="ecv2-btn-label">' . esc_html( $this->add_new_label ) . '</span></a>';
			}
			echo '</div>';
			echo '</div>';
		}

		/**
		 * 6.0.3: a store with no products at all is offered the ways to fill it: add one, or bring the catalog over. 6.0.7: the
		 * second is a question, "Have a store to bring over?", whose list shows only what works here ( WooCommerce on this site,
		 * Square connected or to connect, a CSV file: wp_easycart_admin_import::print_start_menu() ). A search or filter that
		 * finds nothing keeps the usual line.
		 */
		protected function print_empty_state() {
			global $wpdb;
			if ( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE 1 = 1' . wp_easycart_product_draft_sql( 'ec_product' ) ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a fixed SQL fragment.
				parent::print_empty_state();
				return;
			}
			echo '<div class="ecv2-empty-start">';
			echo '<b>' . esc_html__( 'Your store has no products yet', 'wp-easycart' ) . '</b>';
			echo '<span>' . esc_html__( 'Add your first product, or bring your catalog in from the store you use now.', 'wp-easycart' ) . '</span>';
			echo '<div class="ecv2-empty-start-actions">';
			if ( $this->add_new ) {
				echo '<a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( $this->add_new_url() ) . '"' . ( $this->add_new_js ? ' onclick="' . esc_attr( $this->add_new_js ) . '"' : '' ) . '>' . esc_html__( 'Add a product', 'wp-easycart' ) . '</a>';
			}
			if ( class_exists( 'wp_easycart_admin_import' ) && method_exists( 'wp_easycart_admin_import', 'print_start_menu' ) && wp_easycart_admin_import::can() ) {
				wp_easycart_admin_import::print_start_menu();
			} else {
				echo '<button type="button" class="ecv2-btn ecv2-btn-ghost" data-ecv2pi-open="import">' . esc_html__( 'Import a CSV file', 'wp-easycart' ) . '</button>';
			}
			echo '</div></div>';
		}

		protected function print_custom_modals() {
			do_action( 'wp_easycart_admin_ecv2_render_variant_manager' );
			do_action( 'wp_easycart_admin_ecv2_render_image_manager' );
			do_action( 'wp_easycart_admin_ecv2_render_volume_pricing_manager' );
			do_action( 'wp_easycart_admin_ecv2_render_b2b_pricing_manager' );
			do_action( 'wp_easycart_admin_ecv2_render_advanced_pricing_slideout' );
		}

		private function print_image_manager_modal() {
			echo '<div class="ecv2-modal-overlay" id="ecv2-image-manager-modal" style="display:none;">';
			echo '<div class="ecv2-modal ecv2-modal-image-manager">';
			echo '<div class="ecv2-modal-header">';
			echo '<h2><span class="dashicons dashicons-format-gallery"></span> <span id="ecv2-imgmgr-title">' . esc_html__( 'Manage Images', 'wp-easycart' ) . '</span></h2>';
			echo '<button type="button" class="ecv2-modal-close" onclick="ecv2_close_image_manager();">&times;</button>';
			echo '</div>';
			echo '<div class="ecv2-modal-body">';

			echo '<input type="hidden" id="ecv2-imgmgr-product-id" value="" />';
			echo '<input type="hidden" id="ecv2-imgmgr-nonce" value="" />';

			// Loading indicator.
			echo '<div class="ecv2-imgmgr-loading" id="ecv2-imgmgr-loading"><span class="dashicons dashicons-update ecv2-spin"></span> ' . esc_html__( 'Loading images...', 'wp-easycart' ) . '</div>';

			// Image type switcher (Basic / Option Set / Modifier).
			echo '<div class="ecv2-imgmgr-type-switcher" id="ecv2-imgmgr-type-switcher" style="display:none;">';
			echo '<label class="ecv2-modal-label">' . esc_html__( 'Image Type', 'wp-easycart' ) . '</label>';
			echo '<div class="ecv2-imgmgr-type-pills">';
			echo '<button type="button" class="ecv2-imgmgr-type-pill active" data-type="basic" onclick="ecv2_imgmgr_switch_type(\'basic\');"><span class="dashicons dashicons-format-image"></span> ' . esc_html__( 'Basic', 'wp-easycart' ) . '</button>';
			echo '<button type="button" class="ecv2-imgmgr-type-pill" data-type="variant" onclick="ecv2_imgmgr_switch_type(\'variant\');"><span class="dashicons dashicons-networking"></span> ' . esc_html__( 'Option Set', 'wp-easycart' ) . '</button>';
			echo '<button type="button" class="ecv2-imgmgr-type-pill" data-type="modifier" onclick="ecv2_imgmgr_switch_type(\'modifier\');"><span class="dashicons dashicons-admin-settings"></span> ' . esc_html__( 'Modifier', 'wp-easycart' ) . '</button>';
			echo '</div>';
			echo '<p class="ecv2-imgmgr-type-desc" id="ecv2-imgmgr-type-desc"></p>';
			echo '</div>';

			// Image set selector (shows when optionitem images are active).
			echo '<div class="ecv2-imgmgr-set-selector" id="ecv2-imgmgr-set-selector" style="display:none;">';
			echo '<label class="ecv2-modal-label">' . esc_html__( 'Image Set', 'wp-easycart' ) . '</label>';
			echo '<select id="ecv2-imgmgr-set-select" onchange="ecv2_imgmgr_change_set();" class="ecv2-input"></select>';
			echo '</div>';

			// Gallery area.
			echo '<div class="ecv2-imgmgr-gallery-wrap" id="ecv2-imgmgr-gallery-wrap" style="display:none;">';
			echo '<div class="ecv2-imgmgr-gallery" id="ecv2-imgmgr-gallery"></div>';

			// Add media buttons.
			echo '<div class="ecv2-imgmgr-add-bar">';
			echo '<div class="ecv2-imgmgr-add-buttons">';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm ecv2-imgmgr-add-btn" data-add-type="media" onclick="ecv2_imgmgr_add_media_library();"><span class="dashicons dashicons-admin-media"></span> ' . esc_html__( 'Media Library', 'wp-easycart' ) . '<span class="ecv2-imgmgr-add-lock dashicons dashicons-lock" aria-hidden="true"></span></button>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm ecv2-imgmgr-add-btn" data-add-type="image" onclick="ecv2_imgmgr_toggle_url_panel(\'image\');"><span class="dashicons dashicons-format-image"></span> ' . esc_html__( 'Image URL', 'wp-easycart' ) . '<span class="ecv2-imgmgr-add-lock dashicons dashicons-lock" aria-hidden="true"></span></button>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm ecv2-imgmgr-add-btn" data-add-type="video" data-requires-pro="1" onclick="ecv2_imgmgr_toggle_url_panel(\'video\');"><span class="dashicons dashicons-video-alt3"></span> ' . esc_html__( 'Video URL', 'wp-easycart' ) . '<span class="ecv2-imgmgr-add-lock dashicons dashicons-lock" aria-hidden="true"></span></button>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm ecv2-imgmgr-add-btn" data-add-type="youtube" data-requires-pro="1" onclick="ecv2_imgmgr_toggle_url_panel(\'youtube\');"><span class="dashicons dashicons-youtube"></span> ' . esc_html__( 'YouTube', 'wp-easycart' ) . '<span class="ecv2-imgmgr-add-lock dashicons dashicons-lock" aria-hidden="true"></span></button>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm ecv2-imgmgr-add-btn" data-add-type="vimeo" data-requires-pro="1" onclick="ecv2_imgmgr_toggle_url_panel(\'vimeo\');"><span class="ecv2-icon ecv2-icon-vimeo" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" focusable="false"><path d="M23.977 6.416c-.105 2.338-1.739 5.543-4.894 9.609-3.268 4.247-6.026 6.37-8.29 6.37-1.409 0-2.578-1.294-3.553-3.881L5.322 11.4C4.603 8.816 3.834 7.522 3.01 7.522c-.179 0-.806.378-1.881 1.132L0 7.197c1.185-1.044 2.351-2.084 3.501-3.128C5.08 2.701 6.266 1.984 7.055 1.91c1.867-.18 3.016 1.1 3.447 3.838.465 2.953.789 4.789.971 5.507.539 2.45 1.131 3.674 1.776 3.674.502 0 1.256-.796 2.265-2.385 1.004-1.589 1.54-2.797 1.612-3.628.144-1.371-.395-2.061-1.614-2.061-.574 0-1.167.121-1.777.391 1.186-3.868 3.434-5.757 6.762-5.637 2.473.07 3.628 1.669 3.48 4.797z"/></svg></span> ' . esc_html__( 'Vimeo', 'wp-easycart' ) . '<span class="ecv2-imgmgr-add-lock dashicons dashicons-lock" aria-hidden="true"></span></button>';
			echo '</div>';
			echo '</div>';

			// URL input panels (toggled).
			echo '<div class="ecv2-imgmgr-url-panel" id="ecv2-imgmgr-url-panel" style="display:none;">';
			echo '<div class="ecv2-imgmgr-url-panel-inner">';
			echo '<label class="ecv2-modal-label" id="ecv2-imgmgr-url-label">' . esc_html__( 'Image URL', 'wp-easycart' ) . '</label>';
			echo '<input type="text" class="ecv2-input" id="ecv2-imgmgr-url-input" placeholder="https://" />';
			// Thumbnail row (for video/youtube/vimeo).
			echo '<div class="ecv2-imgmgr-thumb-row" id="ecv2-imgmgr-thumb-row" style="display:none;">';
			echo '<label class="ecv2-modal-label">' . esc_html__( 'Thumbnail URL', 'wp-easycart' ) . '</label>';
			echo '<div class="ecv2-imgmgr-thumb-input-wrap">';
			echo '<input type="text" class="ecv2-input" id="ecv2-imgmgr-thumb-input" placeholder="https://yoursite.com/thumb.jpg" />';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" onclick="ecv2_imgmgr_thumb_media_library();">' . esc_html__( 'Media Library', 'wp-easycart' ) . '</button>';
			echo '</div>';
			echo '</div>';
			echo '<div class="ecv2-imgmgr-url-actions">';
			echo '<button type="button" class="ecv2-btn ecv2-btn-primary ecv2-btn-sm" onclick="ecv2_imgmgr_add_url();">' . esc_html__( 'Add', 'wp-easycart' ) . '</button>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" onclick="ecv2_imgmgr_close_url_panel();">' . esc_html__( 'Cancel', 'wp-easycart' ) . '</button>';
			echo '</div>';
			echo '</div>';
			echo '</div>';

			// Empty state.
			echo '<div class="ecv2-imgmgr-empty" id="ecv2-imgmgr-empty" style="display:none;">';
			echo '<span class="dashicons dashicons-format-image"></span>';
			echo '<p>' . esc_html__( 'No images yet. Add images using the buttons below.', 'wp-easycart' ) . '</p>';
			echo '</div>';

			echo '</div>'; // .ecv2-imgmgr-gallery-wrap

			echo '</div>'; // .ecv2-modal-body
			echo '<div class="ecv2-modal-footer">';
			echo '<span class="ecv2-imgmgr-count" id="ecv2-imgmgr-count"></span>';
			echo '<div class="ecv2-modal-footer-right">';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost" onclick="ecv2_close_image_manager();">' . esc_html__( 'Cancel', 'wp-easycart' ) . '</button>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-primary" id="ecv2-imgmgr-save-btn" onclick="ecv2_imgmgr_save();">' . esc_html__( 'Save Images', 'wp-easycart' ) . '</button>';
			echo '</div>';
			echo '</div>';
			echo '</div>'; // .ecv2-modal
			echo '</div>'; // .ecv2-modal-overlay
		}
	}

endif;

/**
 * Server-side check: is this product locked from editing by Square sync?
 *
 * Uses the same three-part condition as the original admin list:
 * 1. Payment method is Square
 * 2. Auto product sync OR auto inventory sync is enabled
 * 3. The product has a square_id
 *
 * Since 6.0.2 a wrapper over wp_easycart_product_lock: the product is locked when its managing service is 'square'
 * ( wp_easycart_product_lock::managed_by(), whose default for Square is this same three-part rule; filter
 * wp_easycart_product_managed_by ).
 *
 * @param int    $product_id Product ID.
 * @param string $field      Optional field name. 'activate_in_store' and 'categories' are always allowed.
 * @return bool True if the edit should be blocked.
 */
function ecv2_is_square_locked( $product_id, $field = '' ) {
	$always_editable = array( 'activate_in_store', 'categories' );
	if ( $field && in_array( $field, $always_editable, true ) ) {
		return false;
	}
	if ( class_exists( 'wp_easycart_product_lock' ) ) {
		return 'square' === wp_easycart_product_lock::managed_by( (int) $product_id );
	}
	if ( 'square' !== get_option( 'ec_option_payment_process_method' ) ) {
		return false;
	}
	if ( ! get_option( 'ec_option_square_auto_product_sync' ) && ! get_option( 'ec_option_square_auto_sync' ) ) {
		return false;
	}
	global $wpdb;
	$square_id = $wpdb->get_var( $wpdb->prepare( "SELECT square_id FROM ec_product WHERE product_id = %d", $product_id ) );
	return ( null !== $square_id && '' !== $square_id );
}

function ecv2_is_square_active_locked( $product_id ) {
	if ( get_option( 'ec_option_square_sync_block_active_change' ) ) {
		return false;
	}
	if ( 'square' !== get_option( 'ec_option_payment_process_method' ) ) {
		return false;
	}
	if ( ! get_option( 'ec_option_square_auto_product_sync' ) && ! get_option( 'ec_option_square_auto_sync' ) ) {
		return false;
	}
	global $wpdb;
	$square_id = $wpdb->get_var( $wpdb->prepare( "SELECT square_id FROM ec_product WHERE product_id = %d", $product_id ) );
	return ( null !== $square_id && '' !== $square_id );
}

if ( ! function_exists( 'ecv2_product_weight_value' ) ) {
	/**
	 * A weight typed into the products list: a number of at least 0, a decimal comma read as a point ( "1,5" ) and a
	 * thousands comma dropped ( "1,250.5" ).
	 *
	 * @since 6.0.4
	 * @param string $value Typed value.
	 * @return string
	 */
	function ecv2_product_weight_value( $value ) {
		$value = preg_replace( '/[^0-9.,]/', '', (string) $value );
		if ( false !== strpos( $value, ',' ) && false === strpos( $value, '.' ) && 1 === substr_count( $value, ',' ) ) {
			$value = str_replace( ',', '.', $value );
		} else {
			$value = str_replace( ',', '', $value );
		}
		return (string) round( max( 0, (float) $value ), 3 );
	}
}

add_action( 'wp_ajax_ecv2_product_inline_update', 'ecv2_product_inline_update' );
function ecv2_product_inline_update() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-inline-update' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	$field = isset( $_POST['field'] ) ? sanitize_key( $_POST['field'] ) : '';
	$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';

	if ( ! $product_id || ! $field ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'wp-easycart' ) ) );
	}

	if ( ecv2_is_square_locked( $product_id, $field ) ) {
		wp_send_json_error( array( 'message' => __( 'This product is synced with Square. Please make changes in your Square dashboard.', 'wp-easycart' ) ) );
	}
	/* 6.0.2: a field the product's managing service owns ( e.g. a fulfillment partner ) is not edited here. */
	$wpec_lock_keys = array( 'title' => 'title', 'price' => 'price', 'list_price' => 'list_price', 'stock_quantity' => 'stock', 'model_number' => 'sku', 'weight' => 'weight' );
	if ( isset( $wpec_lock_keys[ $field ] ) && class_exists( 'wp_easycart_product_lock' ) ) {
		wp_easycart_product_lock::refuse( $product_id, $wpec_lock_keys[ $field ] );
	}

	/* 6.0.4: weight too ( the spreadsheet view lets it be edited, and was answered "Field not allowed." ). */
	$allowed_fields = array( 'title', 'price', 'list_price', 'stock_quantity', 'model_number', 'weight' );
	if ( ! in_array( $field, $allowed_fields, true ) ) {
		wp_send_json_error( array( 'message' => __( 'Field not allowed.', 'wp-easycart' ) ) );
	}

	global $wpdb;
	$old_value = $wpdb->get_var( $wpdb->prepare( "SELECT `$field` FROM ec_product WHERE product_id = %d", $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $field is strictly whitelisted against $allowed_fields above.

	/* 6.0.4: a product tracked per variation counts its variations' stock; its own total is never typed over. */
	if ( 'stock_quantity' === $field && (int) $wpdb->get_var( $wpdb->prepare( 'SELECT use_optionitem_quantity_tracking FROM ec_product WHERE product_id = %d', $product_id ) ) ) {
		wp_send_json_error( array( 'message' => __( 'This product tracks stock for each variation. Change the stock of its variations instead.', 'wp-easycart' ) ) );
	}
	/* 6.0.4: the product's own page, found while the row still names its SKU ( an older page is known by its shortcode ). */
	$own_post_id = 0;
	if ( in_array( $field, array( 'title', 'model_number' ), true ) && function_exists( 'wp_easycart_post_sync' ) ) {
		$own_post_id = (int) wp_easycart_post_sync()->find_own_post( 'product', $product_id, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM ec_product WHERE product_id = %d', $product_id ) ) );
	}

	$format = '%s';
	if ( $field === 'stock_quantity' ) {
		$value = (int) $value;
		$format = '%d';
	} else if ( in_array( $field, array( 'price', 'list_price' ), true ) ) {
		$value = wp_easycart_admin_verification()->filter_float( $value );
	} else if ( 'weight' === $field ) {
		$value = ecv2_product_weight_value( $value );
	} else {
		$value = wp_easycart_escape_html( $value );
	}

	// Field-specific validation for model_number: format + uniqueness.
	if ( $field === 'model_number' && $value !== '' ) {
		if ( ! preg_match( '/^[a-zA-Z0-9\-\/_]+$/', $value ) ) {
			wp_send_json_error( array( 'message' => __( 'SKU values must only include letters, numbers, forward slashes, underscores, and dashes.', 'wp-easycart' ) ) );
		}
		$duplicate_id = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT product_id FROM ec_product WHERE model_number = %s AND product_id != %d LIMIT 1",
			$value,
			$product_id
		) );
		if ( $duplicate_id > 0 ) {
			wp_send_json_error( array( 'message' => __( 'SKU is a duplicate and must be unique.', 'wp-easycart' ) ) );
		}
	}

	$updated = $wpdb->update( 'ec_product', array( $field => $value ), array( 'product_id' => $product_id ), array( $format ), array( '%d' ) );
	if ( false === $updated ) {
		wp_send_json_error( array( 'message' => __( 'Could not save the change. Please try again.', 'wp-easycart' ) ) );
	}
	if ( 'activate_in_store' === $field ) {
		if ( (int) $value ) {
			do_action( 'wpeasycart_product_activated', $product_id );
		} else {
			do_action( 'wpeasycart_product_deactivated', $product_id );
		}
	}
	/* 6.0.4: the product's own page takes a new title or SKU ( its shortcode ); the raw post_id of the row was written before,
	 * whatever post it named, and a new title never reached the page. */
	if ( in_array( $field, array( 'title', 'model_number' ), true ) && function_exists( 'wp_easycart_admin_products' ) ) {
		wp_easycart_admin_products()->sync_product_post( $product_id, $own_post_id );
	}
	/* 6.0.4: listeners hear of the change, as from the editor ( once per product and request ). */
	if ( class_exists( 'wp_easycart_product_writer' ) ) {
		wp_easycart_product_writer::updated( $product_id );
	} else {
		do_action( 'wpeasycart_product_updated', $product_id, (string) $wpdb->get_var( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) ) );
	}
	wp_cache_flush();

	$display_value = $value;
	if ( in_array( $field, array( 'price', 'list_price' ), true ) ) {
		$display_value = $GLOBALS['currency']->get_currency_display( $value );
	} else if ( in_array( $field, array( 'title', 'model_number' ), true ) ) {
		$display_value = wp_specialchars_decode( $value, ENT_QUOTES );
	} else if ( 'weight' === $field ) {
		$display_value = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT weight FROM ec_product WHERE product_id = %d', $product_id ) ); /* as the spreadsheet prints it */
	}

	wp_send_json_success( array(
		'product_id'    => $product_id,
		'field'         => $field,
		'value'         => $value,
		'display_value' => $display_value,
		'old_value'     => $old_value,
	) );
}

add_action( 'wp_ajax_ecv2_product_toggle_status', 'ecv2_product_toggle_status' );
function ecv2_product_toggle_status() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}

	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-toggle-' . $product_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	$status = isset( $_POST['status'] ) ? ( (int) $_POST['status'] ? 1 : 0 ) : 0;

	// Block toggling active state when Square controls it — the next sync would overwrite it anyway.
	if ( ecv2_is_square_active_locked( $product_id ) ) {
		wp_send_json_error( array(
			'message'        => __( 'This product is synced with Square. Its active status is controlled by the product visibility in your Square dashboard.', 'wp-easycart' ),
			'square_locked'  => true,
		) );
	}

	global $wpdb;
	$old_status = $wpdb->get_var( $wpdb->prepare( "SELECT activate_in_store FROM ec_product WHERE product_id = %d", $product_id ) );

	$wpdb->update( 'ec_product', array( 'activate_in_store' => $status ), array( 'product_id' => $product_id ), array( '%d' ), array( '%d' ) );
	wp_cache_flush();

	if ( 0 == $status ) {
		do_action( 'wpeasycart_product_deactivated', (int) $product_id );
	} else {
		do_action( 'wpeasycart_product_activated', (int) $product_id );
	}

	wp_send_json_success( array(
		'product_id' => $product_id,
		'status'     => $status,
		'old_status' => (int) $old_status,
	) );
}

add_action( 'wp_ajax_ecv2_product_bulk_edit', 'ecv2_product_bulk_edit' );
function ecv2_product_bulk_edit() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-bulk-edit' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	$product_ids = isset( $_POST['product_ids'] ) ? array_map( 'intval', (array) $_POST['product_ids'] ) : array();
	$changes = isset( $_POST['changes'] ) ? $_POST['changes'] : array();

	if ( empty( $product_ids ) || empty( $changes ) ) {
		wp_send_json_error( array( 'message' => __( 'No products or changes specified.', 'wp-easycart' ) ) );
	}

	/**
	 * Bulk Edit fields another plugin added ( wp_easycart_admin_product_list_bulk_edit_fields, 'extra' ) save here: the filter
	 * answers the products it changed ( 6.0.8; WP EasyCart PRO's Product form ).
	 *
	 * @since 6.0.8
	 *
	 * @param int[] $handled     Products changed.
	 * @param int[] $product_ids Products chosen.
	 * @param array $changes     What was posted ( raw: each listener cleans its own keys ).
	 */
	$wpec_handled = array_map( 'intval', (array) apply_filters( 'wp_easycart_admin_product_bulk_edit_handled', array(), $product_ids, $changes ) );

	$square_locked_fields = array( 'price', 'stock_quantity' );
	$requested_square_fields = array();
	if ( isset( $changes['price_mode'] ) && $changes['price_mode'] !== '' ) {
		$requested_square_fields[] = 'price';
	}
	if ( isset( $changes['stock_quantity_mode'] ) && $changes['stock_quantity_mode'] !== '' ) {
		$requested_square_fields[] = 'stock_quantity';
	}

	global $wpdb;
	$updated = 0;
	$square_skipped_count  = 0;
	$square_fully_skipped  = 0;
	$variant_stock_skipped = 0;


	foreach ( $product_ids as $pid ) {
		$update_data = array();
		$update_format = array();
		$pid_row = $wpdb->get_row( $wpdb->prepare( 'SELECT price, stock_quantity, use_optionitem_quantity_tracking FROM ec_product WHERE product_id = %d', $pid ) );
		if ( ! $pid_row ) {
			continue;
		}
		$pid_is_square = ecv2_is_square_locked( $pid );
		/* 6.0.2: price and stock the product's managing service owns ( e.g. a fulfillment partner ) are left as they are. */
		$pid_price_locked = class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::is_locked( $pid, 'price' );
		$pid_stock_locked = class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::is_locked( $pid, 'stock' );

		if ( isset( $changes['activate_in_store'] ) && $changes['activate_in_store'] !== '' && ! ecv2_is_square_active_locked( $pid ) ) {
			$update_data['activate_in_store'] = (int) $changes['activate_in_store'];
			$update_format[] = '%d';
		}
		if ( isset( $changes['manufacturer_id'] ) && $changes['manufacturer_id'] !== '' ) {
			$update_data['manufacturer_id'] = (int) $changes['manufacturer_id'];
			$update_format[] = '%d';
		}
		if ( ! $pid_is_square && ! $pid_price_locked && isset( $changes['price_mode'] ) && $changes['price_mode'] !== '' && isset( $changes['price_value'] ) ) {
			$price_val = (float) $changes['price_value'];
			$current_price = (float) $pid_row->price;
			switch ( sanitize_key( $changes['price_mode'] ) ) {
				case 'set':              $update_data['price'] = $price_val; break;
				case 'increase':         $update_data['price'] = $current_price + $price_val; break;
				case 'decrease':         $update_data['price'] = max( 0, $current_price - $price_val ); break;
				case 'percent_increase': $update_data['price'] = $current_price * ( 1 + $price_val / 100 ); break;
				case 'percent_decrease': $update_data['price'] = max( 0, $current_price * ( 1 - $price_val / 100 ) ); break;
			}
			if ( isset( $update_data['price'] ) ) {
				$update_data['price'] = round( $update_data['price'], 2 );
				$update_format[] = '%s';
			}
		}
		/* 6.0.4: a product tracked per variation counts its variations' stock: its total is left as it is and the product is
		 * reported as skipped ( the edit wrote it over the variations' sum ). */
		$pid_stock_asked = ! $pid_is_square && ! $pid_stock_locked && isset( $changes['stock_quantity_mode'] ) && '' !== $changes['stock_quantity_mode'] && isset( $changes['stock_quantity_value'] );
		if ( $pid_stock_asked && (int) $pid_row->use_optionitem_quantity_tracking ) {
			++$variant_stock_skipped;
			$pid_stock_asked = false;
		}
		if ( $pid_stock_asked ) {
			$stock_val = (int) $changes['stock_quantity_value'];
			$current_stock = (int) $pid_row->stock_quantity;
			switch ( sanitize_key( $changes['stock_quantity_mode'] ) ) {
				case 'set':      $update_data['stock_quantity'] = $stock_val; break;
				case 'increase': $update_data['stock_quantity'] = $current_stock + $stock_val; break;
				case 'decrease': $update_data['stock_quantity'] = max( 0, $current_stock - $stock_val ); break;
			}
			if ( isset( $update_data['stock_quantity'] ) ) {
				$update_format[] = '%d';
			}
		}

		if ( $pid_is_square && ! empty( $requested_square_fields ) ) {
			$square_skipped_count++;
			if ( empty( $update_data ) ) {
				$square_fully_skipped++;
			}
		}

		if ( ! empty( $update_data ) ) {
			$wpdb->update( 'ec_product', $update_data, array( 'product_id' => $pid ), $update_format, array( '%d' ) );
			$updated++;
			if ( isset( $update_data['activate_in_store'] ) ) {
				if ( $update_data['activate_in_store'] ) {
					do_action( 'wpeasycart_product_activated', $pid );
				} else {
					do_action( 'wpeasycart_product_deactivated', $pid );
				}
			}
			/* 6.0.4: listeners hear of each product changed, as from the editor ( once per product and request ). */
			if ( class_exists( 'wp_easycart_product_writer' ) ) {
				wp_easycart_product_writer::updated( $pid );
			} else {
				do_action( 'wpeasycart_product_updated', $pid, (string) $wpdb->get_var( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $pid ) ) );
			}
		} elseif ( in_array( (int) $pid, $wpec_handled, true ) ) {
			/* 6.0.8: changed only by a field another plugin added. */
			$updated++;
			if ( class_exists( 'wp_easycart_product_writer' ) ) {
				wp_easycart_product_writer::updated( $pid );
			}
		}
	}

	wp_cache_flush();

	wp_send_json_success( array(
		'updated'                 => $updated,
		'total_selected'          => count( $product_ids ),
		'square_skipped_count'    => $square_skipped_count,
		'square_fully_skipped'    => $square_fully_skipped,
		'square_skipped_fields'   => $requested_square_fields,
		'variant_stock_skipped'   => $variant_stock_skipped,
	) );
}

if ( ! defined( 'ECV2_BULK_MAX' ) ) {
	define( 'ECV2_BULK_MAX', 500 );
}

function ecv2_sanitize_bulk_product_ids( $raw ) {
	if ( is_array( $raw ) ) {
		$source = $raw;
	} elseif ( is_string( $raw ) && $raw !== '' ) {
		$trimmed = trim( $raw );
		if ( strlen( $trimmed ) > 1 && $trimmed[0] === '[' ) {
			$decoded = json_decode( $trimmed, true );
			$source  = is_array( $decoded ) ? $decoded : array();
		} elseif ( strpos( $trimmed, ',' ) !== false ) {
			$source = explode( ',', $trimmed );
		} else {
			$source = array( $trimmed );
		}
	} elseif ( is_numeric( $raw ) ) {
		$source = array( $raw );
	} else {
		return array();
	}

	$ids = array();
	foreach ( $source as $val ) {
		$id = (int) $val;
		if ( $id > 0 ) {
			$ids[ $id ] = $id; // using key to dedupe
		}
	}
	$ids = array_values( $ids );
	if ( count( $ids ) > ECV2_BULK_MAX ) {
		$ids = array_slice( $ids, 0, ECV2_BULK_MAX );
	}
	return $ids;
}

add_action( 'wp_ajax_ecv2_product_bulk_delete', 'ecv2_product_bulk_delete' );
function ecv2_product_bulk_delete() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}
	if ( ! isset( $_POST['wp_easycart_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-bulk-delete' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	$product_ids = ecv2_sanitize_bulk_product_ids( isset( $_POST['product_ids'] ) ? wp_unslash( $_POST['product_ids'] ) : array() );

	if ( empty( $product_ids ) ) {
		wp_send_json_error( array( 'message' => __( 'No products selected.', 'wp-easycart' ) ) );
	}

	global $wpdb;
	$deleted = 0;
	$failed  = array();

	foreach ( $product_ids as $pid ) {
		$post_id = $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM ec_product WHERE product_id = %d', $pid ) );

		if ( null === $post_id ) {
			continue;
		}

		do_action( 'wpeasycart_product_deleting', $pid );

		if ( $post_id ) {
			wp_easycart_post_sync()->delete( 'product', $pid, (int) $post_id, true );
		}

		$ok = true;
		$ok = $ok && ( false !== $wpdb->query( $wpdb->prepare( 'DELETE FROM ec_product WHERE product_id = %d', $pid ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemimage WHERE product_id = %d', $pid ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_pricetier WHERE product_id = %d', $pid ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_roleprice WHERE product_id = %d', $pid ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemquantity WHERE product_id = %d', $pid ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_option_to_product WHERE product_id = %d', $pid ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_review WHERE product_id = %d', $pid ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_affiliate_rule_to_product WHERE product_id = %d', $pid ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_categoryitem WHERE product_id = %d', $pid ) );

		if ( $ok ) {
			$deleted++;
			do_action( 'wpeasycart_product_deleted', $pid );
		} else {
			$failed[] = $pid;
		}
	}

	wp_easycart_cache::categories_changed(); /* 6.0.4: the store's cached category lookups ( the key before had no group and forgot nothing ) */
	wp_cache_flush();

	wp_send_json_success( array(
		'deleted'        => $deleted,
		'failed'         => $failed,
		'total_selected' => count( $product_ids ),
		/* translators: %d is the number of products deleted. */
		'message'        => sprintf( _n( '%d product deleted.', '%d products deleted.', $deleted, 'wp-easycart' ), $deleted ),
	) );
}

add_action( 'wp_ajax_ecv2_product_bulk_activate', 'ecv2_product_bulk_activate' );
function ecv2_product_bulk_activate() {
	ecv2_product_bulk_set_status( 1 );
}

add_action( 'wp_ajax_ecv2_product_bulk_deactivate', 'ecv2_product_bulk_deactivate' );
function ecv2_product_bulk_deactivate() {
	ecv2_product_bulk_set_status( 0 );
}

function ecv2_product_bulk_set_status( $new_status ) {
	$new_status = $new_status ? 1 : 0;

	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}
	$nonce_action = $new_status ? 'wp-easycart-ecv2-bulk-activate' : 'wp-easycart-ecv2-bulk-deactivate';
	if ( ! isset( $_POST['wp_easycart_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), $nonce_action ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	$product_ids = ecv2_sanitize_bulk_product_ids( isset( $_POST['product_ids'] ) ? wp_unslash( $_POST['product_ids'] ) : array() );

	if ( empty( $product_ids ) ) {
		wp_send_json_error( array( 'message' => __( 'No products selected.', 'wp-easycart' ) ) );
	}

	global $wpdb;

	$id_list_sql = implode( ',', array_map( 'intval', $product_ids ) );

	$rows = $wpdb->get_results(
		"SELECT product_id, post_id, model_number FROM ec_product WHERE product_id IN ( {$id_list_sql} )" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $id_list_sql is an implode of intval-cast ids.
	);

	if ( empty( $rows ) ) {
		wp_send_json_error( array( 'message' => __( 'No matching products found.', 'wp-easycart' ) ) );
	}

	$resolved_product_ids = array();
	$resolved_post_ids    = array();
	foreach ( $rows as $row ) {
		$resolved_product_ids[] = (int) $row->product_id;
		/* 6.0.4: only the product's own page, never a post a wrong link points at. */
		$own_post_id = empty( $row->post_id ) ? 0 : wp_easycart_post_sync()->own_post_id( 'product', (int) $row->product_id, (int) $row->post_id, true );
		if ( $own_post_id ) {
			$resolved_post_ids[] = $own_post_id;
		}
	}

	$resolved_id_list_sql = implode( ',', array_map( 'intval', $resolved_product_ids ) );

	$wpdb->query(
		$wpdb->prepare(
			"UPDATE ec_product SET activate_in_store = %d WHERE product_id IN ( {$resolved_id_list_sql} )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $resolved_id_list_sql is an implode of intval-cast ids.
			$new_status
		)
	);

	if ( ! empty( $resolved_post_ids ) ) {
		$post_id_list_sql = implode( ',', array_map( 'intval', $resolved_post_ids ) );
		$post_status      = $new_status ? 'publish' : 'private';
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}posts SET post_status = %s WHERE ID IN ( {$post_id_list_sql} )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $post_id_list_sql is an implode of intval-cast ids.
				$post_status
			)
		);
	}

	$updated_ids = array();
	foreach ( $rows as $row ) {
		$pid = (int) $row->product_id;
		if ( ! empty( $row->model_number ) ) {
			ec_db::product_cache_changed();
		}
		if ( $new_status ) {
			do_action( 'wpeasycart_product_activated', $pid );
		} else {
			do_action( 'wpeasycart_product_deactivated', $pid );
		}
		$updated_ids[] = $pid;
	}

	wp_cache_flush();

	wp_send_json_success( array(
		'updated'        => count( $updated_ids ),
		'updated_ids'    => $updated_ids,
		'new_status'     => $new_status,
		'total_selected' => count( $product_ids ),
		'message'        => $new_status
			/* translators: %d is the number of products activated. */
			? sprintf( _n( '%d product activated.', '%d products activated.', count( $updated_ids ), 'wp-easycart' ), count( $updated_ids ) )
			/* translators: %d is the number of products deactivated. */
			: sprintf( _n( '%d product deactivated.', '%d products deactivated.', count( $updated_ids ), 'wp-easycart' ), count( $updated_ids ) ),
	) );
}

add_action( 'wp_ajax_ecv2_product_bulk_export_prepare', 'ecv2_product_bulk_export_prepare' );
function ecv2_product_bulk_export_prepare() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}
	if ( ! isset( $_POST['wp_easycart_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-bulk-export' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	$product_ids = ecv2_sanitize_bulk_product_ids( isset( $_POST['product_ids'] ) ? wp_unslash( $_POST['product_ids'] ) : array() );

	if ( empty( $product_ids ) ) {
		wp_send_json_error( array( 'message' => __( 'No products selected.', 'wp-easycart' ) ) );
	}

	$token = strtolower( wp_generate_password( 32, false, false ) );

	set_transient( 'ecv2_export_' . $token, $product_ids, 10 * MINUTE_IN_SECONDS );

	$download_url = add_query_arg(
		array(
			'page'                 => 'wp-easycart-products',
			'subpage'              => 'products',
			'ec_admin_form_action' => 'ecv2-export-staged',
			'ecv2_export_token'    => $token,
			'_wpnonce'             => wp_create_nonce( 'ecv2-export-' . $token ),
		),
		admin_url( 'admin.php' )
	);

	wp_send_json_success( array(
		'download_url'   => $download_url,
		'token'          => $token,
		'count'          => count( $product_ids ),
		'expires_in'     => 10 * MINUTE_IN_SECONDS,
		/* translators: %d is the number of products staged for export. */
		'message'        => sprintf( _n( '%d product ready to export.', '%d products ready to export.', count( $product_ids ), 'wp-easycart' ), count( $product_ids ) ),
	) );
}

add_action( 'wp_ajax_ecv2_product_get_sale_data', 'ecv2_product_get_sale_data' );
function ecv2_product_get_sale_data() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-get-sale-data' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	global $wpdb;
	$product = $wpdb->get_row( $wpdb->prepare( "SELECT product_id, title, price, list_price FROM ec_product WHERE product_id = %d", $product_id ) );

	if ( ! $product ) {
		wp_send_json_error( array( 'message' => __( 'Product not found.', 'wp-easycart' ) ) );
	}

	wp_send_json_success( array(
		'product_id'      => $product->product_id,
		'title'           => wp_unslash( $product->title ),
		'price'           => $product->price,
		'price_formatted' => $GLOBALS['currency']->get_currency_display( $product->price ),
		'list_price'      => $product->list_price,
	) );
}

add_action( 'wp_ajax_ecv2_product_schedule_sale', 'ecv2_product_schedule_sale' );
function ecv2_product_schedule_sale() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-schedule-sale' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	$sale_price = isset( $_POST['sale_price'] ) ? wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['sale_price'] ) ) ) : 0;

	if ( ! $product_id || $sale_price <= 0 ) {
		wp_send_json_error( array( 'message' => __( 'Invalid sale price.', 'wp-easycart' ) ) );
	}

	if ( ecv2_is_square_locked( $product_id, 'price' ) ) {
		wp_send_json_error( array( 'message' => __( 'This product is synced with Square. Please make changes in your Square dashboard.', 'wp-easycart' ) ) );
	}
	if ( class_exists( 'wp_easycart_product_lock' ) ) {
		wp_easycart_product_lock::refuse( $product_id, array( 'price', 'list_price' ) ); /* 6.0.2 */
	}

	global $wpdb;
	$current_price = (float) $wpdb->get_var( $wpdb->prepare( "SELECT price FROM ec_product WHERE product_id = %d", $product_id ) );

	$wpdb->update(
		'ec_product',
		array( 'price' => $sale_price, 'list_price' => $current_price > $sale_price ? $current_price : 0 ),
		array( 'product_id' => $product_id ),
		array( '%s', '%s' ),
		array( '%d' )
	);
	wp_cache_flush();

	wp_send_json_success( array(
		'product_id'     => $product_id,
		'old_price'      => $current_price,
		'sale_price'     => $sale_price,
		'sale_formatted' => $GLOBALS['currency']->get_currency_display( $sale_price ),
	) );
}

add_action( 'wp_ajax_ecv2_product_remove_sale', 'ecv2_product_remove_sale' );
function ecv2_product_remove_sale() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-remove-sale' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	if ( class_exists( 'wp_easycart_product_lock' ) ) {
		wp_easycart_product_lock::refuse( $product_id, array( 'price', 'list_price' ) ); /* 6.0.2 */
	}

	global $wpdb;
	$product = $wpdb->get_row( $wpdb->prepare( "SELECT price, list_price FROM ec_product WHERE product_id = %d", $product_id ) );

	if ( $product && $product->list_price > 0 ) {
		$wpdb->update( 'ec_product', array( 'price' => $product->list_price, 'list_price' => 0 ), array( 'product_id' => $product_id ), array( '%s', '%s' ), array( '%d' ) );
	}
	wp_cache_flush();

	wp_send_json_success( array( 'product_id' => $product_id ) );
}

/* --- Stock Tracking Type Change --- */

add_action( 'wp_ajax_ecv2_product_change_tracking_type', 'ecv2_product_change_tracking_type' );
function ecv2_product_change_tracking_type() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}

	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-stock-action-' . $product_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	$new_type = isset( $_POST['tracking_type'] ) ? sanitize_key( $_POST['tracking_type'] ) : '';

	if ( ! in_array( $new_type, array( 'unlimited', 'basic', 'option' ), true ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid tracking type.', 'wp-easycart' ) ) );
	}

	if ( $new_type === 'option' && ! ecv2_is_variant_tracking_enabled() ) {
		$gate = ecv2_get_variant_tracking_gate();
		wp_send_json_error( array(
			'message' => wp_easycart_admin_pro_gate::message( $gate, __( 'Stock per variation', 'wp-easycart' ) ),
		) );
	}

	if ( ecv2_is_square_locked( $product_id, 'stock_quantity' ) ) {
		wp_send_json_error( array( 'message' => __( 'This product is synced with Square. Stock tracking is managed by Square.', 'wp-easycart' ) ) );
	}
	if ( class_exists( 'wp_easycart_product_lock' ) ) {
		wp_easycart_product_lock::refuse( $product_id, 'stock' ); /* 6.0.2 */
	}

	global $wpdb;

	$show_stock_quantity              = 0;
	$use_optionitem_quantity_tracking = 0;

	switch ( $new_type ) {
		case 'basic':
			$show_stock_quantity = 1;
			break;
		case 'option':
			$show_stock_quantity              = 1;
			$use_optionitem_quantity_tracking = 1;
			break;
	}

	$wpdb->update(
		'ec_product',
		array(
			'show_stock_quantity'              => $show_stock_quantity,
			'use_optionitem_quantity_tracking' => $use_optionitem_quantity_tracking,
		),
		array( 'product_id' => $product_id ),
		array( '%d', '%d' ),
		array( '%d' )
	);
	wp_cache_flush();

	$product = $wpdb->get_row( $wpdb->prepare( "SELECT stock_quantity FROM ec_product WHERE product_id = %d", $product_id ) );
	$stock_quantity = $product ? (int) $product->stock_quantity : 0;

	$option_total = 0;
	if ( $new_type === 'option' ) {
		$option_total = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE( SUM( quantity ), 0 ) FROM ec_optionitemquantity WHERE product_id = %d AND is_enabled = 1 AND is_stock_tracking_enabled = 1",
			$product_id
		) );
	}

	wp_send_json_success( array(
		'product_id'     => $product_id,
		'tracking_type'  => $new_type,
		'stock_quantity' => $stock_quantity,
		'option_total'   => $option_total,
	) );
}

/* --- Price Editor: Save Price + List Price --- */
add_action( 'wp_ajax_ecv2_product_save_prices', 'ecv2_product_save_prices' );
function ecv2_product_save_prices() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}

	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	if ( ! $product_id ) {
		wp_send_json_error( array( 'message' => __( 'Invalid product.', 'wp-easycart' ) ) );
	}

	if ( ! isset( $_POST['wp_easycart_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-price-edit-' . $product_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	if ( ecv2_is_square_locked( $product_id, 'price' ) ) {
		wp_send_json_error( array( 'message' => __( 'This product is synced with Square. Please make changes in your Square dashboard.', 'wp-easycart' ) ) );
	}

	global $wpdb;

	// --- Read-old snapshot (used for undo). --------------------------------
	$old = $wpdb->get_row( $wpdb->prepare(
		"SELECT price, list_price, login_for_pricing, login_for_pricing_user_level, login_for_pricing_label,
				enable_price_label, replace_price_label, custom_price_label,
				show_custom_price_range, price_range_low, price_range_high
		 FROM ec_product WHERE product_id = %d",
		$product_id
	) );

	// --- Required fields: price + list_price. -----------------------------
	$price_raw      = isset( $_POST['price'] ) ? sanitize_text_field( wp_unslash( $_POST['price'] ) ) : '';
	$list_price_raw = isset( $_POST['list_price'] ) ? sanitize_text_field( wp_unslash( $_POST['list_price'] ) ) : '';

	$price      = wp_easycart_admin_verification()->filter_float( $price_raw );
	$list_price = ( '' === trim( $list_price_raw ) ) ? 0 : wp_easycart_admin_verification()->filter_float( $list_price_raw );

	if ( $price < 0 ) {
		$price = 0;
	}
	if ( $list_price < 0 ) {
		$list_price = 0;
	}
	/* 6.0.2: a price the product's managing service owns ( e.g. a fulfillment partner ) keeps its stored value. */
	if ( $old && class_exists( 'wp_easycart_product_lock' ) ) {
		if ( wp_easycart_product_lock::is_locked( $product_id, 'price' ) ) {
			$price = $old->price;
		}
		if ( wp_easycart_product_lock::is_locked( $product_id, 'list_price' ) ) {
			$list_price = $old->list_price;
		}
	}

	$update_fields  = array( 'price' => $price, 'list_price' => $list_price );
	$update_formats = array( '%s', '%s' );

	// --- Optional core fields: only update if the field is in $_POST. ------
	// (Keeps the endpoint useful for partial saves and matches save_product_details_pricing in wp_easycart_admin_products.php.)

	// Custom price range.
	if ( isset( $_POST['show_custom_price_range'] ) ) {
		$update_fields['show_custom_price_range'] = ( '1' === (string) $_POST['show_custom_price_range'] ) ? 1 : 0;
		$update_formats[]                         = '%d';
	}
	if ( isset( $_POST['price_range_low'] ) ) {
		$update_fields['price_range_low'] = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['price_range_low'] ) ) );
		$update_formats[]                 = '%s';
	}
	if ( isset( $_POST['price_range_high'] ) ) {
		$update_fields['price_range_high'] = wp_easycart_admin_verification()->filter_float( sanitize_text_field( wp_unslash( $_POST['price_range_high'] ) ) );
		$update_formats[]                  = '%s';
	}

	// Custom price label — gated by PRO via the existing
	// wp_easycart_admin_product_custom_price_label_save filter (returns 0 on free, actual value on PRO).
	if ( isset( $_POST['enable_price_label'] ) ) {
		$enable_price_label_raw = (int) $_POST['enable_price_label'];
		// Range-clamp so the filter only ever sees an expected integer.
		if ( $enable_price_label_raw < 0 || $enable_price_label_raw > 7 ) {
			$enable_price_label_raw = 0;
		}
		$update_fields['enable_price_label'] = (int) apply_filters( 'wp_easycart_admin_product_custom_price_label_save', 0, $enable_price_label_raw );
		$update_formats[]                    = '%d';
	}
	if ( isset( $_POST['replace_price_label'] ) ) {
		$update_fields['replace_price_label'] = ( '1' === (string) $_POST['replace_price_label'] ) ? 1 : 0;
		$update_formats[]                     = '%d';
	}
	if ( isset( $_POST['custom_price_label'] ) ) {
		// wp_easycart_escape_html mirrors the save path used in wp_easycart_admin_products.php for this field.
		$update_fields['custom_price_label'] = wp_easycart_escape_html( wp_unslash( $_POST['custom_price_label'] ) );
		$update_formats[]                    = '%s';
	}

	// Login for pricing.
	if ( isset( $_POST['login_for_pricing'] ) ) {
		$update_fields['login_for_pricing'] = ( '1' === (string) $_POST['login_for_pricing'] ) ? 1 : 0;
		$update_formats[]                   = '%d';
	}
	if ( isset( $_POST['login_for_pricing_user_level'] ) ) {
		$valid_user_levels = array();
		$incoming_levels   = $_POST['login_for_pricing_user_level']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- each item is unslashed and validated below.
		if ( ! is_array( $incoming_levels ) ) {
			$incoming_levels = array( $incoming_levels );
		}
		foreach ( $incoming_levels as $user_role ) {
			$user_role = sanitize_text_field( wp_unslash( $user_role ) );
			if ( '' !== $user_role && wp_easycart_admin_verification()->valid_user_role( $user_role ) ) {
				$valid_user_levels[] = $user_role;
			}
		}
		$update_fields['login_for_pricing_user_level'] = wp_json_encode( $valid_user_levels );
		$update_formats[]                              = '%s';
	}
	if ( isset( $_POST['login_for_pricing_label'] ) ) {
		$update_fields['login_for_pricing_label'] = sanitize_text_field( wp_unslash( $_POST['login_for_pricing_label'] ) );
		$update_formats[]                         = '%s';
	}

	// --- Persist. ---------------------------------------------------------
	$wpdb->update(
		'ec_product',
		$update_fields,
		array( 'product_id' => $product_id ),
		$update_formats,
		array( '%d' )
	);

	// Bust the per-product cache that the storefront uses (mirrors save_product_details_pricing).
	$model_number = $wpdb->get_var( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $product_id ) );
	if ( ! empty( $model_number ) ) {
		ec_db::product_cache_changed();
	}
	wp_cache_flush();

	// PRO extension: lets PRO save its own POST data (e.g. extra advanced-pricing fields)
	// inside the same nonce-validated, capability-checked request — no second round-trip.
	do_action( 'wp_easycart_admin_ecv2_save_price_extras', $product_id );
	do_action( 'wpeasycart_product_updated', $product_id, $model_number );

	// --- Re-read the updated row so the response reflects whatever was actually written
	//     (including any changes the PRO save extras hook made). -------------
	$updated = $wpdb->get_row( $wpdb->prepare(
		"SELECT price, list_price, login_for_pricing, login_for_pricing_user_level, login_for_pricing_label,
				enable_price_label, replace_price_label, custom_price_label,
				show_custom_price_range, price_range_low, price_range_high,
				(SELECT COUNT(*) FROM ec_pricetier WHERE ec_pricetier.product_id = ec_product.product_id) AS tier_count,
				(SELECT COUNT(*) FROM ec_roleprice WHERE ec_roleprice.product_id = ec_product.product_id) AS roleprice_count
		 FROM ec_product WHERE product_id = %d",
		$product_id
	) );

	$is_on_sale   = ( $updated && $updated->list_price > 0 && $updated->list_price > $updated->price );
	$discount_pct = $is_on_sale ? round( ( $updated->list_price - $updated->price ) / $updated->list_price * 100 ) : 0;

	$response = array(
		'product_id'                   => $product_id,
		'price'                        => $updated ? (float) $updated->price : $price,
		'list_price'                   => $updated ? (float) $updated->list_price : $list_price,
		'price_formatted'              => $GLOBALS['currency']->get_currency_display( $updated ? $updated->price : $price ),
		'list_price_formatted'         => ( $updated && $updated->list_price > 0 ) ? $GLOBALS['currency']->get_currency_display( $updated->list_price ) : '',
		'is_on_sale'                   => $is_on_sale,
		'discount_pct'                 => $discount_pct,
		'old_price'                    => $old ? (float) $old->price : 0,
		'old_list_price'               => $old ? (float) $old->list_price : 0,

		// Echo new fields back so JS can refresh badges without a page reload.
		'login_for_pricing'            => $updated ? (int) $updated->login_for_pricing : 0,
		'login_for_pricing_user_level' => $updated ? (string) $updated->login_for_pricing_user_level : '',
		'login_for_pricing_label'      => $updated ? (string) $updated->login_for_pricing_label : '',
		'enable_price_label'           => $updated ? (int) $updated->enable_price_label : 0,
		'replace_price_label'          => $updated ? (int) $updated->replace_price_label : 0,
		'custom_price_label'           => $updated ? (string) $updated->custom_price_label : '',
		'show_custom_price_range'      => $updated ? (int) $updated->show_custom_price_range : 0,
		'price_range_low'              => $updated ? (float) $updated->price_range_low : 0,
		'price_range_high'             => $updated ? (float) $updated->price_range_high : 0,
		'tier_count'                   => $updated ? (int) $updated->tier_count : 0,
		'roleprice_count'              => $updated ? (int) $updated->roleprice_count : 0,
	);

	// Allow PRO to add response data (e.g. updated tier list, role list) for live UI refresh.
	$response = apply_filters( 'wp_easycart_admin_ecv2_save_price_response', $response, $product_id );

	wp_send_json_success( $response );
}

/* --- Category Editor: Search Categories (AJAX) --- */
add_action( 'wp_ajax_ecv2_category_search', 'ecv2_category_search' );
function ecv2_category_search() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-category-search' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	$search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;

	if ( strlen( $search ) < 1 ) {
		wp_send_json_success( array( 'results' => array() ) );
	}

	global $wpdb;

	$assigned_ids = array();
	if ( $product_id > 0 ) {
		$assigned_ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT category_id FROM ec_categoryitem WHERE product_id = %d",
			$product_id
		) );
		$assigned_ids = array_map( 'intval', $assigned_ids );
	}

	$results = $wpdb->get_results( $wpdb->prepare(
		"SELECT category_id, category_name FROM ec_category WHERE category_name LIKE %s ORDER BY category_name ASC LIMIT 20",
		'%' . $wpdb->esc_like( $search ) . '%'
	) );

	$formatted = array();
	foreach ( $results as $row ) {
		$cat_id = (int) $row->category_id;
		$formatted[] = array(
			'id'       => $cat_id,
			'name'     => $row->category_name,
			'assigned' => in_array( $cat_id, $assigned_ids, true ),
		);
	}

	wp_send_json_success( array( 'results' => $formatted ) );
}

/* --- Category Editor: Add Category to Product --- */

add_action( 'wp_ajax_ecv2_category_add', 'ecv2_category_add' );
function ecv2_category_add() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}

	$product_id  = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	$category_id = isset( $_POST['category_id'] ) ? (int) $_POST['category_id'] : 0;

	if ( ! $product_id || ! $category_id ) {
		wp_send_json_error( array( 'message' => __( 'Invalid parameters.', 'wp-easycart' ) ) );
	}

	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-category-' . $product_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}
	if ( class_exists( 'wp_easycart_product_lock' ) ) {
		wp_easycart_product_lock::refuse( $product_id, 'categories' ); /* 6.0.2 */
	}

	global $wpdb;

	$exists = $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM ec_categoryitem WHERE product_id = %d AND category_id = %d",
		$product_id,
		$category_id
	) );

	if ( $exists ) {
		wp_send_json_error( array( 'message' => __( 'Category already assigned.', 'wp-easycart' ) ) );
	}

	$wpdb->insert(
		'ec_categoryitem',
		array( 'product_id' => $product_id, 'category_id' => $category_id ),
		array( '%d', '%d' )
	);
	wp_cache_flush();

	$categories = $wpdb->get_results( $wpdb->prepare(
		"SELECT ec_category.category_id AS id, ec_category.category_name AS name FROM ec_categoryitem INNER JOIN ec_category ON ec_categoryitem.category_id = ec_category.category_id WHERE ec_categoryitem.product_id = %d ORDER BY ec_category.category_name ASC",
		$product_id
	) );

	$formatted = array();
	foreach ( $categories as $cat ) {
		$formatted[] = array( 'id' => (int) $cat->id, 'name' => $cat->name );
	}

	wp_send_json_success( array( 'categories' => $formatted ) );
}

if ( ! function_exists( 'ecv2_category_insert' ) ) {
	/**
	 * Make a category as the Categories screen makes one: the row, its store page ( tagged category ) and wpeasycart_category_added
	 * ( 6.0.6: shared by the Categories screen's create and the products list's category cell ).
	 *
	 * @since 6.0.6
	 * @param string $name   Name.
	 * @param int    $parent Parent category, 0 = none.
	 * @param int    $active 1 shown in the store, 0 not.
	 * @param string $image  Image address.
	 * @return array category_id ( 0 when the row could not be made ), post_id.
	 */
	function ecv2_category_insert( $name, $parent = 0, $active = 1, $image = '' ) {
		/* 6.0.7: one way to make a category ( wp_easycart_catalog_writer, which the WP EasyCart API uses too ). */
		$category_id = wp_easycart_catalog_writer::save_category(
			array(
				'name'      => $name,
				'parent_id' => (int) $parent,
				'is_active' => $active ? 1 : 0,
				'image'     => (string) $image,
			)
		);
		if ( is_wp_error( $category_id ) ) {
			return array( 'category_id' => 0, 'post_id' => 0 );
		}
		$row = wp_easycart_catalog_writer::category_row( $category_id );
		return array( 'category_id' => (int) $category_id, 'post_id' => $row ? (int) $row->post_id : 0 );
	}
}

/* --- Category Editor: Make a Category and Add it to the Product ( 6.0.6 ) --- */

/**
 * The products list's category cell: the category typed, made when the store has none called so ( any case: "sale" uses Sale ),
 * then added to the product ( 6.0.6, Matt: typing a new category there could not add it; only the Categories screen or the
 * product editor could ). Same checks as ecv2_category_add: the cell's nonce, the capability, the product's lock.
 */
add_action( 'wp_ajax_ecv2_category_create_add', 'ecv2_category_create_add' );
function ecv2_category_create_add() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}
	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	if ( ! $product_id || ! isset( $_POST['wp_easycart_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-category-' . $product_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}
	$name = isset( $_POST['name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['name'] ) ) ) : '';
	if ( '' === $name ) {
		wp_send_json_error( array( 'message' => __( 'Enter a category name.', 'wp-easycart' ) ) );
	}
	if ( class_exists( 'wp_easycart_product_lock' ) ) {
		wp_easycart_product_lock::refuse( $product_id, 'categories' );
	}

	global $wpdb;
	$category_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE LOWER( category_name ) = %s ORDER BY category_id ASC LIMIT 1', strtolower( $name ) ) );
	$created     = false;
	if ( ! $category_id ) {
		$made        = ecv2_category_insert( $name );
		$category_id = (int) $made['category_id'];
		if ( ! $category_id ) {
			wp_send_json_error( array( 'message' => __( 'Could not create the category.', 'wp-easycart' ) ) );
		}
		$created = true;
	}
	$assigned = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_categoryitem WHERE product_id = %d AND category_id = %d', $product_id, $category_id ) );
	if ( ! $assigned ) {
		$wpdb->insert( 'ec_categoryitem', array( 'product_id' => $product_id, 'category_id' => $category_id ), array( '%d', '%d' ) );
		do_action( 'wpeasycart_product_to_category_added', $category_id, $product_id );
	}
	wp_cache_flush();

	$categories = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_category.category_id AS id, ec_category.category_name AS name FROM ec_categoryitem INNER JOIN ec_category ON ec_categoryitem.category_id = ec_category.category_id WHERE ec_categoryitem.product_id = %d ORDER BY ec_category.category_name ASC', $product_id ) );
	$formatted  = array();
	foreach ( $categories as $cat ) {
		$formatted[] = array(
			'id'   => (int) $cat->id,
			'name' => $cat->name,
		);
	}
	wp_send_json_success(
		array(
			'categories'  => $formatted,
			'category_id' => $category_id,
			'created'     => $created,
			'assigned'    => (bool) $assigned,
		)
	);
}

add_action( 'wp_ajax_ecv2_category_remove', 'ecv2_category_remove' );
function ecv2_category_remove() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}

	$product_id  = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	$category_id = isset( $_POST['category_id'] ) ? (int) $_POST['category_id'] : 0;

	if ( ! $product_id || ! $category_id ) {
		wp_send_json_error( array( 'message' => __( 'Invalid parameters.', 'wp-easycart' ) ) );
	}

	// Verify per-product nonce.
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-category-' . $product_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}
	if ( class_exists( 'wp_easycart_product_lock' ) ) {
		wp_easycart_product_lock::refuse( $product_id, 'categories' ); /* 6.0.2 */
	}

	global $wpdb;
	$wpdb->delete(
		'ec_categoryitem',
		array( 'product_id' => $product_id, 'category_id' => $category_id ),
		array( '%d', '%d' )
	);
	wp_cache_flush();

	// Return updated category list.
	$categories = $wpdb->get_results( $wpdb->prepare(
		"SELECT ec_category.category_id AS id, ec_category.category_name AS name FROM ec_categoryitem INNER JOIN ec_category ON ec_categoryitem.category_id = ec_category.category_id WHERE ec_categoryitem.product_id = %d ORDER BY ec_category.category_name ASC",
		$product_id
	) );

	$formatted = array();
	foreach ( $categories as $cat ) {
		$formatted[] = array( 'id' => (int) $cat->id, 'name' => $cat->name );
	}

	wp_send_json_success( array( 'categories' => $formatted ) );
}

/* ===================================================================
   Image Manager - AJAX: Get Product Images
   =================================================================== */

add_action( 'wp_ajax_ecv2_get_product_images', 'ecv2_get_product_images' );
function ecv2_get_product_images() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}

	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	if ( ! $product_id ) {
		wp_send_json_error( array( 'message' => __( 'Invalid product ID.', 'wp-easycart' ) ) );
	}

	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-image-manager-' . $product_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	global $wpdb;
	$product = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
	if ( ! $product ) {
		wp_send_json_error( array( 'message' => __( 'Product not found.', 'wp-easycart' ) ) );
	}

	$is_licensed = false;
	if ( function_exists( 'wp_easycart_admin_license' ) && wp_easycart_admin_license()->is_licensed() ) {
		$is_licensed = true;
	}

	$optionitem_mode = ( ! empty( $product->use_optionitem_images ) && $is_licensed );
	$basic_images    = ecv2_build_default_image_set( $product, $optionitem_mode );

	// Determine which option types are available for this product.
	$has_basic_options = false;
	$has_advanced_options = false;
	for ( $i = 1; $i <= 5; $i++ ) {
		$field = 'option_id_' . $i;
		if ( ! empty( $product->$field ) && (int) $product->$field > 0 ) {
			$has_basic_options = true;
			break;
		}
	}
	$advanced_options_for_images = $wpdb->get_results( $wpdb->prepare(
		"SELECT ec_option.* FROM ec_option_to_product, ec_option WHERE ec_option_to_product.product_id = %d AND ec_option.option_id = ec_option_to_product.option_id ORDER BY ec_option_to_product.option_order ASC",
		$product_id
	) );
	foreach ( $advanced_options_for_images as $opt ) {
		if ( in_array( $opt->option_type, array( 'combo', 'swatch', 'radio' ), true ) ) {
			$has_advanced_options = true;
			break;
		}
	}

	$response = array(
		'product_id'              => $product_id,
		'title'                   => html_entity_decode( wp_unslash( $product->title ), ENT_QUOTES, 'UTF-8' ),
		'use_optionitem_images'   => (int) $product->use_optionitem_images,
		'use_advanced_optionset'  => (int) $product->use_advanced_optionset,
		'has_basic_options'       => $has_basic_options,
		'has_advanced_options'    => $has_advanced_options,
		'is_licensed'             => $is_licensed,
		'sets'                    => array(
			array(
				'id'     => 'basic',
				'label'  => __( 'Default Images', 'wp-easycart' ),
				'images' => $basic_images,
			),
		),
	);

	if ( $product->use_optionitem_images && $is_licensed ) {
		$option_items = ecv2_get_product_option_items( $product );
		$option_item_images = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM ec_optionitemimage WHERE product_id = %d",
			$product_id
		) );

		if ( $option_items ) {
			foreach ( $option_items as $oi ) {
				$oi_image_set = null;
				foreach ( $option_item_images as $oii ) {
					if ( (int) $oii->optionitem_id === (int) $oi->optionitem_id ) {
						$oi_image_set = $oii;
						break;
					}
				}
				$oi_images = ecv2_build_optionitem_image_list( $product, $oi_image_set );
				$response['sets'][] = array(
					'id'     => (int) $oi->optionitem_id,
					'label'  => esc_html( $oi->optionitem_name ),
					'images' => $oi_images,
				);
			}
		}
	}

	if ( isset( $_POST['preview_type'] ) && $is_licensed ) {
		$preview_type = sanitize_key( $_POST['preview_type'] );
		if ( in_array( $preview_type, array( 'basic', 'variant', 'modifier' ), true ) ) {
			$preview_optionitem_mode = in_array( $preview_type, array( 'variant', 'modifier' ), true );
			$preview_basic_images    = ecv2_build_default_image_set( $product, $preview_optionitem_mode );

			$response['sets'] = array(
				array(
					'id'     => 'basic',
					'label'  => __( 'Default Images', 'wp-easycart' ),
					'images' => $preview_basic_images,
				),
			);

			if ( $preview_type === 'variant' || $preview_type === 'modifier' ) {
				$preview_product = clone $product;
				$preview_product->use_advanced_optionset = ( $preview_type === 'modifier' ) ? 1 : 0;
				$preview_option_items = ecv2_get_product_option_items( $preview_product );
				$option_item_images = $wpdb->get_results( $wpdb->prepare(
					"SELECT * FROM ec_optionitemimage WHERE product_id = %d",
					$product_id
				) );

				if ( $preview_option_items ) {
					foreach ( $preview_option_items as $oi ) {
						$oi_image_set = null;
						foreach ( $option_item_images as $oii ) {
							if ( (int) $oii->optionitem_id === (int) $oi->optionitem_id ) {
								$oi_image_set = $oii;
								break;
							}
						}
						$oi_images = ecv2_build_optionitem_image_list( $product, $oi_image_set );
						$response['sets'][] = array(
							'id'     => (int) $oi->optionitem_id,
							'label'  => esc_html( $oi->optionitem_name ),
							'images' => $oi_images,
						);
					}
				}
			}
		}
	}

	wp_send_json_success( $response );
}

function ecv2_build_image_list( $product ) {
	$images = array();
	$product_images_str = ! empty( $product->product_images ) ? $product->product_images : '';

	if ( ! empty( $product_images_str ) ) {
		$items = explode( ',', $product_images_str );
		foreach ( $items as $item ) {
			$img = ecv2_parse_image_item( $item, $product );
			if ( $img ) {
				$images[] = $img;
			}
		}
	} else {
		for ( $i = 1; $i <= 5; $i++ ) {
			$field = 'image' . $i;
			if ( ! empty( $product->$field ) ) {
				$url = $product->$field;
				if ( substr( $url, 0, 7 ) !== 'http://' && substr( $url, 0, 8 ) !== 'https://' ) {
					$url = plugins_url( '/wp-easycart-data/products/pics' . $i . '/' . $url, EC_PLUGIN_DATA_DIRECTORY );
				}
				$images[] = array(
					'id'    => $field,
					'type'  => 'legacy',
					'url'   => $url,
					'thumb' => $url,
				);
			}
		}
	}

	return $images;
}

function ecv2_build_default_image_set( $product, $optionitem_mode ) {
	if ( ! $optionitem_mode ) {
		return ecv2_build_image_list( $product );
	}

	global $wpdb;
	$oi_image_set = $wpdb->get_row( $wpdb->prepare(
		"SELECT * FROM ec_optionitemimage WHERE product_id = %d AND optionitem_id = 0",
		(int) $product->product_id
	) );
	return ecv2_build_optionitem_image_list( $product, $oi_image_set );
}

function ecv2_build_optionitem_image_list( $product, $oi_image_set ) {
	$images = array();
	if ( ! $oi_image_set ) {
		return $images;
	}

	$product_images_str = ! empty( $oi_image_set->product_images ) ? $oi_image_set->product_images : '';

	if ( ! empty( $product_images_str ) ) {
		$items = explode( ',', $product_images_str );
		foreach ( $items as $item ) {
			$img = ecv2_parse_image_item( $item, $oi_image_set );
			if ( $img ) {
				$images[] = $img;
			}
		}
	} else {
		for ( $i = 1; $i <= 5; $i++ ) {
			$field = 'image' . $i;
			if ( ! empty( $oi_image_set->$field ) ) {
				$url = $oi_image_set->$field;
				if ( substr( $url, 0, 7 ) !== 'http://' && substr( $url, 0, 8 ) !== 'https://' ) {
					$url = plugins_url( '/wp-easycart-data/products/pics' . $i . '/' . $url, EC_PLUGIN_DATA_DIRECTORY );
				}
				$images[] = array(
					'id'    => $field,
					'type'  => 'legacy',
					'url'   => $url,
					'thumb' => $url,
				);
			}
		}
	}

	return $images;
}

function ecv2_parse_image_item( $item, $product ) {
	$item = trim( $item );
	if ( empty( $item ) ) {
		return null;
	}

	if ( preg_match( '/^image([1-5])$/', $item, $m ) ) {
		$field = $item;
		$val = isset( $product->$field ) ? $product->$field : '';
		if ( empty( $val ) ) {
			return null;
		}
		$url = $val;
		if ( substr( $url, 0, 7 ) !== 'http://' && substr( $url, 0, 8 ) !== 'https://' ) {
			$url = plugins_url( '/wp-easycart-data/products/pics' . $m[1] . '/' . $url, EC_PLUGIN_DATA_DIRECTORY );
		}
		return array( 'id' => $item, 'type' => 'legacy', 'url' => $url, 'thumb' => $url );
	}

	if ( substr( $item, 0, 6 ) === 'image:' ) {
		$url = substr( $item, 6 );
		return array( 'id' => $item, 'type' => 'image_url', 'url' => $url, 'thumb' => $url );
	}

	if ( substr( $item, 0, 6 ) === 'video:' ) {
		$rest = substr( $item, 6 );
		$parts = explode( ':::', $rest );
		return array( 'id' => $item, 'type' => 'video', 'url' => $parts[0], 'thumb' => isset( $parts[1] ) ? $parts[1] : '' );
	}

	if ( substr( $item, 0, 8 ) === 'youtube:' ) {
		$rest = substr( $item, 8 );
		$parts = explode( ':::', $rest );
		return array( 'id' => $item, 'type' => 'youtube', 'url' => $parts[0], 'thumb' => isset( $parts[1] ) ? $parts[1] : '' );
	}

	if ( substr( $item, 0, 6 ) === 'vimeo:' ) {
		$rest = substr( $item, 6 );
		$parts = explode( ':::', $rest );
		return array( 'id' => $item, 'type' => 'vimeo', 'url' => $parts[0], 'thumb' => isset( $parts[1] ) ? $parts[1] : '' );
	}

	if ( substr( $item, 0, 7 ) === 'http://' || substr( $item, 0, 8 ) === 'https://' ) {
		return array( 'id' => $item, 'type' => 'external', 'url' => $item, 'thumb' => $item );
	}

	if ( is_numeric( $item ) ) {
		$attachment = wp_get_attachment_image_src( (int) $item, 'large' );
		if ( $attachment ) {
			return array( 'id' => $item, 'type' => 'media', 'url' => $attachment[0], 'thumb' => $attachment[0] );
		}
		return null;
	}

	return null;
}

function ecv2_get_product_option_items( $product ) {
	global $wpdb;

	if ( $product->use_advanced_optionset ) {
		$advanced_options = $wpdb->get_results( $wpdb->prepare(
			"SELECT ec_option.* FROM ec_option_to_product, ec_option WHERE ec_option_to_product.product_id = %d AND ec_option.option_id = ec_option_to_product.option_id ORDER BY ec_option_to_product.option_order ASC",
			$product->product_id
		) );
		$advanced_option = null;
		foreach ( $advanced_options as $opt ) {
			if ( in_array( $opt->option_type, array( 'combo', 'swatch', 'radio' ), true ) ) {
				$advanced_option = $opt;
				break;
			}
		}
		if ( $advanced_option ) {
			return $wpdb->get_results( $wpdb->prepare(
				'SELECT * FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC',
				$advanced_option->option_id
			) );
		}
	} else {
		for ( $i = 1; $i <= 5; $i++ ) {
			$field = 'option_id_' . $i;
			if ( ! empty( $product->$field ) && (int) $product->$field > 0 ) {
				return $wpdb->get_results( $wpdb->prepare(
					'SELECT * FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC',
					(int) $product->$field
				) );
			}
		}
	}

	return array();
}

/* ===================================================================
   Image Manager - AJAX: Save Product Images
   =================================================================== */

add_action( 'wp_ajax_ecv2_save_product_images', 'ecv2_save_product_images' );
function ecv2_save_product_images() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}

	$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
	if ( ! $product_id ) {
		wp_send_json_error( array( 'message' => __( 'Invalid product ID.', 'wp-easycart' ) ) );
	}

	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-image-manager-' . $product_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}
	if ( class_exists( 'wp_easycart_product_lock' ) ) {
		wp_easycart_product_lock::refuse( $product_id, 'images' ); /* 6.0.2 */
	}

	global $wpdb;
	$product = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
	if ( ! $product ) {
		wp_send_json_error( array( 'message' => __( 'Product not found.', 'wp-easycart' ) ) );
	}

	$sets_raw = isset( $_POST['sets'] ) ? $_POST['sets'] : array();
	if ( is_string( $sets_raw ) ) {
		$sets_raw = json_decode( wp_unslash( $sets_raw ), true );
	}
	if ( ! is_array( $sets_raw ) ) {
		$sets_raw = array();
	}

	$is_licensed = false;
	if ( function_exists( 'wp_easycart_admin_license' ) && wp_easycart_admin_license()->is_licensed() ) {
		$is_licensed = true;
	}

	// Save image type flags if provided.
	$use_optionitem_images = (int) $product->use_optionitem_images;
	$switched_to_basic     = false;
	if ( isset( $_POST['use_optionitem_images'] ) ) {
		$use_optionitem_images = (int) sanitize_text_field( wp_unslash( $_POST['use_optionitem_images'] ) ) ? 1 : 0;
		$switched_to_basic     = ( ! $use_optionitem_images && (int) $product->use_optionitem_images );
		$update_fields = array( 'use_optionitem_images' => $use_optionitem_images );
		$update_formats = array( '%d' );

		if ( isset( $_POST['use_advanced_optionset'] ) && $is_licensed ) {
			$update_fields['use_advanced_optionset'] = (int) sanitize_text_field( wp_unslash( $_POST['use_advanced_optionset'] ) ) ? 1 : 0;
			$update_formats[] = '%d';
		}

		$wpdb->update(
			'ec_product',
			$update_fields,
			array( 'product_id' => $product_id ),
			$update_formats,
			array( '%d' )
		);
	}

	// Mirror the mode logic used in ecv2_get_product_images(): when option item images
	// are active, the "Default Images" (basic) set is stored in ec_optionitemimage with
	// optionitem_id = 0, NOT in ec_product. Saving must target the same location the
	// manager reads from, otherwise edits/removals never stick.
	$optionitem_mode = ( $use_optionitem_images && $is_licensed );

	$first_image_url    = '';
	$saved_optionitem_ids = array();
	$has_any_set        = false;

	foreach ( $sets_raw as $set ) {
		$set_id = isset( $set['id'] ) ? sanitize_text_field( $set['id'] ) : '';
		$image_ids = isset( $set['image_ids'] ) ? $set['image_ids'] : array();

		$sanitized_ids = array();
		if ( is_array( $image_ids ) ) {
			foreach ( $image_ids as $img_id ) {
				$clean = ecv2_sanitize_image_id( $img_id );
				if ( ! empty( $clean ) ) {
					$sanitized_ids[] = $clean;
				}
			}
		}
		$images_csv = implode( ',', $sanitized_ids );

		if ( $set_id === 'basic' ) {
			$has_any_set = true;

			if ( $optionitem_mode ) {
				// Default image set for option-image products lives in the optionitem_id = 0 row.
				$default_row = ecv2_save_optionitem_image_set( $product_id, 0, $sanitized_ids, $images_csv );
				$saved_optionitem_ids[] = 0;

				if ( '' === $first_image_url && ! empty( $sanitized_ids ) ) {
					$src = ( null !== $default_row ) ? $default_row : $product;
					$candidate = ecv2_get_first_displayable_image( $sanitized_ids, $src );
					if ( null !== $candidate && '' !== $candidate ) {
						$first_image_url = $candidate;
						if ( substr( $first_image_url, 0, 4 ) !== 'http' ) {
							$first_image_url = plugins_url( '/wp-easycart-data/products/pics1/' . $first_image_url, EC_PLUGIN_DATA_DIRECTORY );
						}
					}
				}
			} else {
				$wpdb->update(
					'ec_product',
					array( 'product_images' => $images_csv ),
					array( 'product_id' => $product_id ),
					array( '%s' ),
					array( '%d' )
				);

				$legacy_updates = array();
				$legacy_formats = array();

				// image1 drives the list thumbnail + completeness score. Only rewrite it
				// when the CSV no longer references the legacy 'image1' slot, otherwise
				// we would destroy the file the CSV entry points at.
				$new_image1 = ecv2_get_first_displayable_image( $sanitized_ids, $product );
				if ( ! in_array( 'image1', $sanitized_ids, true ) ) {
					$legacy_updates['image1'] = ( null !== $new_image1 ) ? $new_image1 : '';
					$legacy_formats[] = '%s';
				}

				// Clear legacy image2-5 slots that are no longer referenced by the CSV.
				// Without this, emptying the gallery leaves the old legacy columns in
				// place and the removed images resurface through the legacy fallback.
				for ( $i = 2; $i <= 5; $i++ ) {
					if ( ! in_array( 'image' . $i, $sanitized_ids, true ) ) {
						$legacy_updates[ 'image' . $i ] = '';
						$legacy_formats[] = '%s';
					}
				}

				if ( ! empty( $legacy_updates ) ) {
					$wpdb->update(
						'ec_product',
						$legacy_updates,
						array( 'product_id' => $product_id ),
						$legacy_formats,
						array( '%d' )
					);
				}

				if ( null !== $new_image1 && '' !== $new_image1 ) {
					$first_image_url = $new_image1;
					if ( substr( $first_image_url, 0, 4 ) !== 'http' ) {
						$first_image_url = plugins_url( '/wp-easycart-data/products/pics1/' . $first_image_url, EC_PLUGIN_DATA_DIRECTORY );
					}
				}
			}
		} else if ( is_numeric( $set_id ) && $is_licensed ) {
			$has_any_set = true;
			$optionitem_id = (int) $set_id;
			$oi_row = ecv2_save_optionitem_image_set( $product_id, $optionitem_id, $sanitized_ids, $images_csv );
			$saved_optionitem_ids[] = $optionitem_id;

			if ( $optionitem_mode && '' === $first_image_url && ! empty( $sanitized_ids ) ) {
				$src = ( null !== $oi_row ) ? $oi_row : $product;
				$candidate = ecv2_get_first_displayable_image( $sanitized_ids, $src );
				if ( null !== $candidate && '' !== $candidate ) {
					$first_image_url = $candidate;
					if ( substr( $first_image_url, 0, 4 ) !== 'http' ) {
						$first_image_url = plugins_url( '/wp-easycart-data/products/pics1/' . $first_image_url, EC_PLUGIN_DATA_DIRECTORY );
					}
				}
			}
		}
	}

	// Cleanup of ec_optionitemimage rows so stale/duplicated data cannot resurface:
	// 1. Option-image mode: remove rows for option items that are no longer part of this
	//    product's option set (e.g. rows carried over by product duplication or from a
	//    previously assigned option set). These rows are invisible in the manager and
	//    were previously impossible to remove.
	// 2. Switched back to basic images: the per-option image sets are no longer used, so
	//    remove them (matches the legacy admin behavior/warning when disabling the feature).
	if ( $has_any_set ) {
		if ( $optionitem_mode ) {
			$keep_ids = array_values( array_unique( array_map( 'intval', $saved_optionitem_ids ) ) );
			if ( ! in_array( 0, $keep_ids, true ) ) {
				$keep_ids[] = 0; // Always preserve the default set slot.
			}
			$placeholders = implode( ',', array_fill( 0, count( $keep_ids ), '%d' ) );
			$args = array_merge( array( $product_id ), $keep_ids );
			$wpdb->query( $wpdb->prepare(
				'DELETE FROM ec_optionitemimage WHERE product_id = %d AND optionitem_id NOT IN (' . $placeholders . ')', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $placeholders is a comma list of literal %d placeholders built with array_fill().
				$args
			) );
		} else if ( $switched_to_basic && $is_licensed ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemimage WHERE product_id = %d', $product_id ) );
		}
	}

	if ( empty( $first_image_url ) ) {
		$updated = $wpdb->get_row( $wpdb->prepare( 'SELECT image1 FROM ec_product WHERE product_id = %d', $product_id ) );
		if ( $updated && ! empty( $updated->image1 ) ) {
			$first_image_url = $updated->image1;
			if ( substr( $first_image_url, 0, 4 ) !== 'http' ) {
				$first_image_url = plugins_url( '/wp-easycart-data/products/pics1/' . $first_image_url, EC_PLUGIN_DATA_DIRECTORY );
			}
		}
	}

	wp_cache_flush();
	wp_send_json_success( array(
		'product_id' => $product_id,
		'image_url'  => $first_image_url,
	) );
}

/**
 * Persist a single option item image set (including the optionitem_id = 0 default set).
 *
 * - Empty set: the row is deleted entirely so removed images cannot resurface via
 *   the legacy image1-5 fallback in ecv2_build_optionitem_image_list().
 * - Non-empty set: product_images is updated and any legacy image1-5 columns that are
 *   no longer referenced by the CSV (as 'image1'..'image5' entries) are cleared.
 * - Duplicate rows for the same product/optionitem pair (possible after product
 *   duplication or legacy saves) are collapsed down to a single row.
 *
 * @param int    $product_id    Product ID.
 * @param int    $optionitem_id Option item ID (0 = default image set).
 * @param array  $sanitized_ids Sanitized image id list.
 * @param string $images_csv    CSV of the sanitized ids.
 * @return object|null The row the set was saved to (pre-update values), or null if deleted/none.
 */
function ecv2_save_optionitem_image_set( $product_id, $optionitem_id, $sanitized_ids, $images_csv ) {
	global $wpdb;

	$product_id    = (int) $product_id;
	$optionitem_id = (int) $optionitem_id;

	$rows = $wpdb->get_results( $wpdb->prepare(
		'SELECT * FROM ec_optionitemimage WHERE product_id = %d AND optionitem_id = %d ORDER BY optionitemimage_id ASC',
		$product_id,
		$optionitem_id
	) );
	$existing = ! empty( $rows ) ? $rows[0] : null;

	// Collapse duplicate rows for this product/optionitem pair.
	if ( count( $rows ) > 1 ) {
		$wpdb->query( $wpdb->prepare(
			'DELETE FROM ec_optionitemimage WHERE product_id = %d AND optionitem_id = %d AND optionitemimage_id != %d',
			$product_id,
			$optionitem_id,
			(int) $existing->optionitemimage_id
		) );
	}

	if ( '' === $images_csv ) {
		if ( $existing ) {
			$wpdb->delete(
				'ec_optionitemimage',
				array( 'optionitemimage_id' => (int) $existing->optionitemimage_id ),
				array( '%d' )
			);
		}
		return null;
	}

	$data = array( 'product_images' => $images_csv );
	$formats = array( '%s' );
	for ( $i = 1; $i <= 5; $i++ ) {
		if ( ! in_array( 'image' . $i, $sanitized_ids, true ) ) {
			$data[ 'image' . $i ] = '';
			$formats[] = '%s';
		}
	}

	if ( $existing ) {
		$wpdb->update(
			'ec_optionitemimage',
			$data,
			array( 'optionitemimage_id' => (int) $existing->optionitemimage_id ),
			$formats,
			array( '%d' )
		);
		return $existing;
	}

	// New row: make sure all legacy columns exist as empty strings.
	for ( $i = 1; $i <= 5; $i++ ) {
		if ( ! isset( $data[ 'image' . $i ] ) ) {
			$data[ 'image' . $i ] = '';
			$formats[] = '%s';
		}
	}
	$data['product_id'] = $product_id;
	$formats[] = '%d';
	$data['optionitem_id'] = $optionitem_id;
	$formats[] = '%d';

	$wpdb->insert( 'ec_optionitemimage', $data, $formats );

	return $wpdb->get_row( $wpdb->prepare(
		'SELECT * FROM ec_optionitemimage WHERE optionitemimage_id = %d',
		(int) $wpdb->insert_id
	) );
}

function ecv2_sanitize_image_id( $id ) {
	$id = sanitize_text_field( wp_unslash( $id ) );

	if ( is_numeric( $id ) ) {
		return (string) (int) $id;
	}

	$allowed_prefixes = array( 'image:', 'video:', 'youtube:', 'vimeo:' );
	foreach ( $allowed_prefixes as $prefix ) {
		if ( substr( $id, 0, strlen( $prefix ) ) === $prefix ) {
			return $id;
		}
	}

	if ( preg_match( '/^image[1-5]$/', $id ) ) {
		return $id;
	}

	if ( substr( $id, 0, 8 ) === 'https://' || substr( $id, 0, 7 ) === 'http://' ) {
		return esc_url_raw( $id );
	}

	return '';
}

function ecv2_get_first_displayable_image( $ids, $product ) {
	foreach ( $ids as $id ) {
		if ( substr( $id, 0, 6 ) === 'video:' || substr( $id, 0, 8 ) === 'youtube:' || substr( $id, 0, 6 ) === 'vimeo:' ) {
			continue;
		}

		if ( is_numeric( $id ) ) {
			$attachment = wp_get_attachment_image_src( (int) $id, 'large' );
			if ( $attachment ) {
				return $attachment[0];
			}
			continue;
		}

		if ( substr( $id, 0, 6 ) === 'image:' ) {
			return substr( $id, 6 );
		}

		if ( substr( $id, 0, 8 ) === 'https://' || substr( $id, 0, 7 ) === 'http://' ) {
			return $id;
		}

		if ( preg_match( '/^image([1-5])$/', $id ) ) {
			$field = $id;
			return isset( $product->$field ) ? $product->$field : '';
		}
	}

	return null;
}

function ecv2_is_variant_tracking_enabled() {
	$gate = ecv2_get_variant_tracking_gate();
	return ( isset( $gate['state'] ) && 'enabled' === $gate['state'] );
}

function ecv2_get_variant_tracking_gate() {
	return wp_easycart_admin_pro_gate::evaluate( array(
		'enabled_filter' => 'wp_easycart_admin_ecv2_variant_tracking_enabled',
		'min_version' => '5.8.15',
		'labels' => array(
			'enabled' => __( 'Track per variation', 'wp-easycart' ),
		),
	) );
}
/* ---- one-time text repair: doubled backslashes + auto-copied excerpts ---- */
function ecv2_product_text_unslash( $text ) {
	/* Saves without wp_unslash() added one more backslash in front of each quote every time: remove any run of backslashes directly before a quote, and nothing else. */
	$clean = preg_replace( '/\\\\+(["\'])/', '$1', (string) $text );
	return ( null === $clean ) ? (string) $text : $clean;
}
/**
 * Runs in batches of 200 products per request ( keyset: product_id > after ), so a catalog of any size is
 * repaired without loading every long-text column into memory. The JS loops on { done, next, processed }
 * and carries the running fixed / excerpts totals back so the final message stays server-translated.
 *
 * @since 6.0.0 Batched.
 */
add_action( 'wp_ajax_ecv2_product_text_repair', function() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) { wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) ); }
	check_ajax_referer( 'wp-easycart-ecv2-product-text-repair', 'nonce' );
	global $wpdb;
	$batch    = 200;
	$after    = isset( $_POST['after'] ) ? max( 0, (int) $_POST['after'] ) : 0;
	$fixed    = isset( $_POST['fixed'] ) ? max( 0, (int) $_POST['fixed'] ) : 0;
	$excerpts = isset( $_POST['excerpts'] ) ? max( 0, (int) $_POST['excerpts'] ) : 0;
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.product_id, p.post_id, p.description, p.short_description, p.specifications, po.post_excerpt FROM ec_product p LEFT JOIN {$wpdb->posts} po ON po.ID = p.post_id AND po.post_type = 'ec_store' WHERE p.product_id > %d ORDER BY p.product_id ASC LIMIT %d", $after, $batch ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$wpdb->posts} is the core posts table name; the cursor and limit go through prepare().
	$rows = is_array( $rows ) ? $rows : array();
	$last = $after;
	foreach ( $rows as $r ) {
		$last = (int) $r->product_id;
		$upd = array();
		foreach ( array( 'description', 'short_description', 'specifications' ) as $f ) { $clean = ecv2_product_text_unslash( $r->$f ); if ( $clean !== (string) $r->$f ) { $upd[ $f ] = $clean; } }
		if ( $upd ) { $wpdb->update( 'ec_product', $upd, array( 'product_id' => (int) $r->product_id ) ); $fixed++; }
		if ( $r->post_id && null !== $r->post_excerpt && '' !== $r->post_excerpt ) {
			$desc = isset( $upd['description'] ) ? $upd['description'] : (string) $r->description; $ex = ecv2_product_text_unslash( $r->post_excerpt );
			$norm = function( $t ) { return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( html_entity_decode( (string) $t ) ) ) ); };
			if ( $norm( $ex ) === $norm( $desc ) ) { $wpdb->update( $wpdb->posts, array( 'post_excerpt' => '' ), array( 'ID' => (int) $r->post_id ) ); $excerpts++; clean_post_cache( (int) $r->post_id ); }
			else if ( $ex !== (string) $r->post_excerpt ) { $wpdb->update( $wpdb->posts, array( 'post_excerpt' => $ex ), array( 'ID' => (int) $r->post_id ) ); clean_post_cache( (int) $r->post_id ); }
		}
	}
	$done = ( count( $rows ) < $batch );
	if ( $done ) {
		update_user_meta( get_current_user_id(), 'ecv2_product_text_repair_dismissed', 1 ); delete_transient( 'ecv2_product_text_repair_count' ); wp_cache_flush();
	}
	wp_send_json_success( array(
		'done'      => $done,
		'next'      => $last,
		'processed' => count( $rows ),
		'fixed'     => $fixed,
		'excerpts'  => $excerpts,
		'message'   => $done ? sprintf( __( 'Cleaned %1$d products and cleared %2$d auto-copied excerpts.', 'wp-easycart' ), $fixed, $excerpts ) : '',
	) );
} );
add_action( 'wp_ajax_ecv2_product_text_repair_dismiss', function() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) { wp_send_json_error(); }
	check_ajax_referer( 'wp-easycart-ecv2-product-text-repair', 'nonce' );
	update_user_meta( get_current_user_id(), 'ecv2_product_text_repair_dismissed', 1 ); wp_send_json_success();
} );

/* ---- health tile cache ( @since 6.0.0 ) ---- */
if ( ! function_exists( 'ecv2_product_health_cache_clear' ) ) {
	/** Drops the cached product health counts ( wp_easycart_admin_product_table::HEALTH_TRANSIENT ). Accepts any hook arguments. */
	function ecv2_product_health_cache_clear() {
		delete_transient( 'ecv2_product_health_data' );
	}
	/**
	 * Every path that changes a product clears the cache: the product-change actions fired by the editors,
	 * importer and PRO tools, plus ( at priority 1, before the handler runs ) the V2 list's own AJAX actions
	 * that write prices, stock, status, sale dates or text without firing one of those actions.
	 */
	function ecv2_product_health_cache_hooks() {
		$actions = array( 'wp_easycart_product_updated', 'wpeasycart_product_updated', 'wpeasycart_product_added', 'wpeasycart_product_deleting', 'wpeasycart_product_deleted', 'wpeasycart_product_activated', 'wpeasycart_product_deactivated', 'wpeasycart_product_to_category_added', 'wpeasycart_product_to_category_deleted', 'wp_easycart_store_links_fixed', 'wp_easycart_store_links_dismissed' /* 6.0.8: Page problems */ );
		foreach ( $actions as $action ) {
			add_action( $action, 'ecv2_product_health_cache_clear' );
		}
		$ajax = array( 'ecv2_product_inline_update', 'ecv2_product_toggle_status', 'ecv2_product_bulk_edit', 'ecv2_product_bulk_delete', 'ecv2_product_bulk_activate', 'ecv2_product_bulk_deactivate', 'ecv2_product_schedule_sale', 'ecv2_product_remove_sale', 'ecv2_product_change_tracking_type', 'ecv2_product_save_prices', 'ecv2_product_text_repair', 'ecv2_category_add', 'ecv2_category_create_add', 'ecv2_category_remove' );
		foreach ( $ajax as $action ) {
			add_action( 'wp_ajax_' . $action, 'ecv2_product_health_cache_clear', 1 );
		}
	}
	ecv2_product_health_cache_hooks();
}
